<?php
/**
 * Emails to the admin (Settings > Emails > "Tell me when"):
 *   - someone used their TroopPress invite (made a sign-in or linked one);
 *   - a scout opened their meeting planner link for the first time;
 *   - a scout saved their online patrol choices (0.4.30, on by default).
 * Each says who it was and which roster person and positions it is
 * connected to. Wording: Settings > Emails ("Admin: …").
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who gets the notifications: Settings, else the site admin address.
 *
 * @return string[]
 */
function trp_notify_recipients() {
	$to = array_filter( array_map( 'trim', explode( ',', (string) trp_get_setting( 'notify_to' ) ) ), 'is_email' );
	if ( ! $to && is_email( get_option( 'admin_email' ) ) ) {
		$to = array( get_option( 'admin_email' ) );
	}
	return array_values( $to );
}

/**
 * The words about a roster person every notification can use.
 *
 * @param int $roster_id Roster ID.
 * @return array name, positions, profile_url
 */
function trp_notify_person_vars( $roster_id ) {
	global $wpdb;
	$p = $wpdb->get_row( $wpdb->prepare( "SELECT first_name, last_name, goes_by FROM {$wpdb->prefix}trp_roster WHERE id = %d", $roster_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$positions = function_exists( 'trp_invite_positions_text' ) ? trp_invite_positions_text( (int) $roster_id ) : '';
	return array(
		'name'        => $p ? trim( ( $p['goes_by'] ? $p['goes_by'] : $p['first_name'] ) . ' ' . $p['last_name'] ) : __( '(not on the roster any more)', 'troop_press' ),
		'positions'   => '' !== $positions ? $positions : __( 'no position right now', 'troop_press' ),
		'profile_url' => admin_url( 'admin.php?page=trp-roster&action=view&id=' . (int) $roster_id ),
		'when'        => date_i18n( 'D, M j, Y g:i a' ),
	);
}

/**
 * An invite was used.
 *
 * @param array $invite   Invite row.
 * @param int   $user_id  The sign-in it made or linked.
 * @param bool  $existing They linked a sign-in they already had.
 */
function trp_notify_invite_used( $invite, $user_id, $existing ) {
	if ( empty( trp_get_setting( 'notify_signins' ) ) ) {
		return;
	}
	$user = get_userdata( (int) $user_id );
	$by   = ! empty( $invite['invited_by'] ) ? get_userdata( (int) $invite['invited_by'] ) : null;
	trp_email_send(
		'admin_signin',
		trp_notify_recipients(),
		trp_notify_person_vars( (int) $invite['roster_id'] ) + array(
			'how'        => $existing ? __( 'linked the sign-in they already had', 'troop_press' ) : __( 'made a new sign-in', 'troop_press' ),
			'user'       => $user ? $user->display_name . ' (' . $user->user_login . ')' : '',
			'email'      => $user ? $user->user_email : '',
			'invited_by' => $by ? $by->display_name : __( 'unknown', 'troop_press' ),
			'invited_to' => (string) $invite['sent_to'],
		)
	);
}
add_action( 'trp_invite_accepted', 'trp_notify_invite_used', 10, 3 );

/**
 * A planner link was opened for the first time.
 *
 * @param array $link Planner link row.
 */
function trp_notify_planner_opened( $link ) {
	if ( empty( trp_get_setting( 'notify_planner' ) ) ) {
		return;
	}
	trp_email_send(
		'admin_planner',
		trp_notify_recipients(),
		trp_notify_person_vars( (int) $link['roster_id'] ) + array(
			'sent_to'     => (string) $link['sent_to'],
			'planner_url' => function_exists( 'trp_planner_page_url' ) ? trp_planner_page_url() : home_url( '/' ),
		)
	);
}
add_action( 'trp_planner_link_first_open', 'trp_notify_planner_opened' );

/** Minutes to wait after a scout's last save before telling the admin (0.4.45). */
define( 'TRP_NOTIFY_PICK_WAIT', 10 );

/**
 * A scout saved their online patrol choices (0.4.30). Before 0.4.45 the email
 * went straight away, one per save; now it waits TRP_NOTIFY_PICK_WAIT minutes
 * after the last save, so a scout trying a few orders sends one email with
 * where they ended up.
 *
 * @param array $pick    Pick row (includes/patrol-picks.php), submitted_at as before this save.
 * @param int[] $choices Patrol IDs in order; TRP_PICK_OSP = Move to OSP.
 */
function trp_notify_pick_saved( $pick, $choices ) {
	if ( empty( trp_get_setting( 'notify_picks' ) ) ) {
		return;
	}
	$id  = (int) $pick['id'];
	$key = 'trp_pick_notify_' . $id;
	// The first save of the wait decides "made" or "changed".
	if ( false === get_option( $key ) ) {
		add_option( $key, empty( $pick['submitted_at'] ) ? 'made' : 'changed', '', 'no' );
	}
	wp_clear_scheduled_hook( 'trp_notify_pick_send', array( $id ) );
	wp_schedule_single_event( time() + TRP_NOTIFY_PICK_WAIT * MINUTE_IN_SECONDS, 'trp_notify_pick_send', array( $id ) );
}
add_action( 'trp_pick_submitted', 'trp_notify_pick_saved', 10, 2 );

/**
 * The email for trp_notify_pick_saved(), with the scout's choices as they are now.
 *
 * @param int $id Pick row ID.
 */
function trp_notify_pick_send( $id ) {
	global $wpdb;
	$key  = 'trp_pick_notify_' . (int) $id;
	$made = 'made' === get_option( $key );
	// delete_option( $key );
	// Only the request that removes the waiting flag sends (two at once send one email).
	if ( ! delete_option( $key ) ) {
		return;
	}
	if ( empty( trp_get_setting( 'notify_picks' ) ) || ! function_exists( 'trp_pick_table' ) ) {
		return;
	}
	$pick = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . trp_pick_table( 'scouts' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $pick || '' === (string) $pick['choices'] ) {
		return;
	}
	$choices = array_map( 'intval', explode( ',', $pick['choices'] ) );
	$round   = function_exists( 'trp_pick_round_by_id' ) ? trp_pick_round_by_id( (int) $pick['round_id'] ) : null;
	$ids   = array_filter(
		array_map( 'intval', (array) $choices ),
		function ( $id ) {
			return $id > 0;
		}
	);
	$names = $ids ? wp_list_pluck( $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}trp_patrols WHERE id IN (" . implode( ',', $ids ) . ')', ARRAY_A ), 'name', 'id' ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- integers.
	$lines = array();
	foreach ( array_values( (array) $choices ) as $i => $id ) {
		$label   = defined( 'TRP_PICK_OSP' ) && TRP_PICK_OSP === (int) $id ? __( 'Move to OSP', 'troop_press' ) : ( isset( $names[ $id ] ) ? $names[ $id ] : '#' . $id );
		$lines[] = trp_pick_ordinal( $i + 1 ) . ' ' . $label;
	}
	$term = $round ? $round['term_start'] : '';
	trp_email_send(
		'admin_patrol_pick',
		trp_notify_recipients(),
		// 'when' is when they last saved, not when the email went (first, so it wins over the person vars).
		array( 'when' => date_i18n( 'D, M j, Y g:i a', strtotime( get_date_from_gmt( $pick['submitted_at'] ) ) ) )
		+ trp_notify_person_vars( (int) $pick['roster_id'] ) + array(
			'term'          => $term ? trp_term_label( $term ) : '',
			'choices'       => implode( "\n", $lines ),
			// 'changed'       => ! empty( $pick['submitted_at'] ) ? __( 'changed their choices', 'troop_press' ) : __( 'made their choices', 'troop_press' ),
			'changed'       => $made ? __( 'made their choices', 'troop_press' ) : __( 'changed their choices', 'troop_press' ),
			'dashboard_url' => admin_url( 'admin.php?page=trp-patrol-picks' . ( $term ? '&term=' . rawurlencode( $term ) : '' ) ),
		)
	);
}
// add_action( 'trp_pick_submitted', 'trp_notify_pick_saved', 10, 2 ); (now above: it schedules trp_notify_pick_send)
add_action( 'trp_notify_pick_send', 'trp_notify_pick_send' );

/**
 * The scout left their patrol page (admin-ajax: trp_pick_done, sent by their
 * browser): send a waiting email now rather than when the site's scheduler
 * next runs, which on a quiet site can be much later. The link value is the
 * key; it only sends an email that was already waiting.
 */
function trp_notify_pick_done() {
	$value = isset( $_POST['trp_pick'] ) ? sanitize_text_field( wp_unslash( $_POST['trp_pick'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the link code is the key, as on the page.
	$pick  = function_exists( 'trp_pick_find' ) ? trp_pick_find( $value ) : null;
	if ( $pick && false !== get_option( 'trp_pick_notify_' . (int) $pick['id'] ) ) {
		wp_clear_scheduled_hook( 'trp_notify_pick_send', array( (int) $pick['id'] ) );
		trp_notify_pick_send( (int) $pick['id'] );
	}
	wp_die( '', '', array( 'response' => 204 ) );
}
add_action( 'wp_ajax_nopriv_trp_pick_done', 'trp_notify_pick_done' );
add_action( 'wp_ajax_trp_pick_done', 'trp_notify_pick_done' );

/**
 * The wording, editable in Settings > Emails.
 *
 * @param array $templates Templates.
 * @return array
 */
function trp_notify_email_templates( $templates ) {
	$common                     = array(
		'name'        => __( 'The roster person it is connected to', 'troop_press' ),
		'positions'   => __( 'Their positions now', 'troop_press' ),
		'profile_url' => __( 'Their TroopPress profile', 'troop_press' ),
		'when'        => __( 'Date and time', 'troop_press' ),
		'unit'        => __( 'Your unit, e.g. Troop 55', 'troop_press' ),
	);
	$templates['admin_signin']  = array(
		'label'       => __( 'Admin: someone used their TroopPress invite', 'troop_press' ),
		'description' => __( 'Sent when someone uses their invite link to make a sign-in or link one they had (turn on under "Tell me when" above).', 'troop_press' ),
		'to'          => __( 'The notification addresses above.', 'troop_press' ),
		'subject'     => __( 'TroopPress: {name} has signed up', 'troop_press' ),
		'body'        => __( "{name} has {how}.\n\nConnected to: {name} on the roster ({positions})\nSign-in: {user}, {email}\nInvite sent to: {invited_to}, by {invited_by}\nWhen: {when}\n\nProfile: {profile_url}\n\nWhat they can see comes from their positions (TroopPress > Permissions).", 'troop_press' ),
		'tags'        => $common + array(
			'how'        => __( '"made a new sign-in" or "linked the sign-in they already had"', 'troop_press' ),
			'user'       => __( 'Their WordPress name and username', 'troop_press' ),
			'email'      => __( 'The email address on their sign-in', 'troop_press' ),
			'invited_to' => __( 'Where the invite was sent', 'troop_press' ),
			'invited_by' => __( 'Who sent the invite', 'troop_press' ),
		),
	);
	$templates['admin_planner'] = array(
		'label'       => __( 'Admin: a planner link was opened', 'troop_press' ),
		'description' => __( 'Sent the first time a scout opens their meeting planner link (turn on under "Tell me when" above).', 'troop_press' ),
		'to'          => __( 'The notification addresses above.', 'troop_press' ),
		'subject'     => __( 'TroopPress: {name} opened their planner link', 'troop_press' ),
		'body'        => __( "{name} ({positions}) opened their meeting planner link for the first time.\n\nThe link was sent to: {sent_to}\nWhen: {when}\n\nPlanner: {planner_url}\nProfile: {profile_url}", 'troop_press' ),
		'tags'        => $common + array(
			'sent_to'     => __( 'Where the link was sent', 'troop_press' ),
			'planner_url' => __( 'The meeting planner page', 'troop_press' ),
		),
	);
	$templates['admin_patrol_pick'] = array(
		'label'       => __( 'Admin: a scout saved their patrol choices', 'troop_press' ),
		'description' => __( 'Sent when a scout saves their choices in online patrol selection, 10 minutes after their last save, with where they ended up (turn on under "Tell me when" above).', 'troop_press' ),
		'to'          => __( 'The notification addresses above.', 'troop_press' ),
		'subject'     => __( 'TroopPress: {name} chose patrols for {term}', 'troop_press' ),
		'body'        => __( "{name} {changed} for {term}:\n\n{choices}\n\nWhen: {when}\n\nOnline patrol selection: {dashboard_url}\nProfile: {profile_url}", 'troop_press' ),
		'tags'        => $common + array(
			'term'          => __( 'The term, e.g. Spring 2027', 'troop_press' ),
			'choices'       => __( 'Their choices in order, one per line', 'troop_press' ),
			'changed'       => __( '"made their choices" or "changed their choices"', 'troop_press' ),
			'dashboard_url' => __( 'The online patrol selection page for the term', 'troop_press' ),
		),
	);
	return $templates;
}
add_filter( 'trp_email_templates', 'trp_notify_email_templates' );
