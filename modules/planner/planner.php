<?php
/**
 * [trp_meeting_planner]: the troop meeting planner page (includes/planner.php).
 * The page sends what it needs as JSON; assets/planner.js builds the planner.
 * Never cached: who is looking decides what they see.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function trp_planner_register_assets() {
	wp_register_style( 'trp-planner-fonts', 'https://fonts.googleapis.com/css2?family=Bitter:wght@600;800&family=Inter:wght@400;600;700&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	wp_register_style( 'trp-planner', TRP_URL . 'modules/planner/assets/planner.css', array( 'trp-planner-fonts' ), TRP_VERSION );
	wp_register_script( 'trp-planner', TRP_URL . 'modules/planner/assets/planner.js', array(), TRP_VERSION, true );
}
add_action( 'wp_enqueue_scripts', 'trp_planner_register_assets' );

/** On the planner page: styles in the head, and no caching. */
function trp_planner_page_setup() {
	$post = get_post();
	if ( ! is_singular() || ! $post || ! has_shortcode( (string) $post->post_content, 'trp_meeting_planner' ) ) {
		return;
	}
	nocache_headers();
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	if ( (int) get_option( 'trp_planner_page', 0 ) !== (int) $post->ID ) {
		update_option( 'trp_planner_page', (int) $post->ID, false ); // Where planner links point.
	}
}
add_action( 'template_redirect', 'trp_planner_page_setup', 1 );

function trp_planner_enqueue_early() {
	$post = get_post();
	if ( is_singular() && $post && has_shortcode( (string) $post->post_content, 'trp_meeting_planner' ) ) {
		wp_enqueue_style( 'trp-planner' );
	}
}
add_action( 'wp_enqueue_scripts', 'trp_planner_enqueue_early', 20 );

/**
 * Everything the page needs.
 *
 * @param array|null $editor From trp_planner_editor().
 * @return array
 */
function trp_planner_page_data( $editor ) {
	$s     = trp_planner_settings();
	$join  = function_exists( 'trp_join_settings' ) ? trp_join_settings() : array();
	$place = isset( $join['meeting_place'] ) ? trim( trp_join_text( $join['meeting_place'] ) . ( '' !== trim( (string) $join['meeting_room'] ) ? ', ' . trp_join_text( $join['meeting_room'] ) : '' ), ', ' ) : '';
	$days  = array( __( 'Sunday', 'troop_press' ), __( 'Monday', 'troop_press' ), __( 'Tuesday', 'troop_press' ), __( 'Wednesday', 'troop_press' ), __( 'Thursday', 'troop_press' ), __( 'Friday', 'troop_press' ), __( 'Saturday', 'troop_press' ) );
	$data  = array(
		'ajax'     => admin_url( 'admin-ajax.php' ),
		'unit'     => trp_unit_name(),
		'place'    => $place,
		/* translators: %s: day of the week */
		'listNote' => ! empty( $join['gcal_url'] ) ? __( 'From the troop Google Calendar', 'troop_press' ) : sprintf( __( 'Every %s', 'troop_press' ), $days[ (int) $s['weekday'] ] ),
		'start'    => $s['start'],
		'minutes'  => (int) $s['minutes'],
		'meetings' => trp_planner_meetings(),
		'modules'  => trp_planner_modules( true ),
		'runSets'  => array(), // Run by lists; each meeting's runSet picks the one for its date.
		'edit'     => null !== $editor,
		'manage'   => $editor && $editor['manage'],
		'who'      => $editor ? $editor['name'] : '',
		'byLink'   => $editor && $editor['link'],
		'csrf'     => $editor ? trp_planner_csrf( $editor ) : '',
	);
	// People in each position on each meeting's date (so next term's meetings
	// list next term's holders). Meetings with the same people share a list.
	$seen = array();
	$set  = function ( $groups ) use ( &$data, &$seen ) {
		$key = md5( wp_json_encode( $groups ) );
		if ( ! isset( $seen[ $key ] ) ) {
			$seen[ $key ]      = count( $data['runSets'] );
			$data['runSets'][] = $groups;
		}
		return $seen[ $key ];
	};
	$data['runNow'] = $set( trp_planner_run_groups() ); // Module library and editor.
	foreach ( $data['meetings'] as $i => $m ) {
		$data['meetings'][ $i ]['runSet'] = $set( trp_planner_run_groups( $m['date'] ) );
	}
	if ( $data['manage'] ) {
		$data['people']    = trp_planner_link_people();
		$data['settings']  = $s;
		$data['positions'] = array();
		global $wpdb;
		foreach ( (array) $wpdb->get_results( "SELECT id, title, parent_id FROM {$wpdb->prefix}trp_positions WHERE is_active = 1 AND category <> 'adult' ORDER BY sort_order, title", ARRAY_A ) as $p ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$data['positions'][] = array(
				'id'    => (int) $p['id'],
				'title' => $p['title'],
				'sub'   => (bool) $p['parent_id'],
			);
		}
		$data['linkDefault'] = ! $s['link_positions'];
		$data['linkIds']     = trp_planner_link_position_ids();
	}
	return $data;
}

/**
 * The shortcode.
 *
 * @return string
 */
function trp_planner_shortcode() {
	wp_enqueue_style( 'trp-planner' );
	$bad = ! empty( $_GET['trp_planner_bad'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! trp_planner_can_view() ) {
		$here = remove_query_arg( 'trp_planner_bad' );
		$h    = '<div class="tp-planner tp-gate"><div class="tp-gate-card">';
		$h   .= '<h2>' . esc_html__( 'Troop meeting planner', 'troop_press' ) . '</h2>';
		if ( $bad ) {
			$h .= '<p class="tp-warn">' . esc_html__( 'That planner link doesn\'t work any more. It may have been replaced by a newer one, or the term it was for has ended. Ask a leader to send you a new one.', 'troop_press' ) . '</p>';
		}
		$h .= '<p>' . esc_html__( 'Sign in to see meeting plans. SPLs and ASPLs: open the planner link from your unit email.', 'troop_press' ) . '</p>';
		$h .= '<p><a class="tp-btn tp-btn-primary" href="' . esc_url( wp_login_url( $here ) ) . '">' . esc_html__( 'Sign in', 'troop_press' ) . '</a></p>';
		return $h . '</div></div>';
	}
	wp_enqueue_script( 'trp-planner' );
	$editor = trp_planner_editor();
	$json   = wp_json_encode( trp_planner_page_data( $editor ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	$h      = '<div class="tp-planner" data-tp-planner>';
	if ( $bad ) {
		$h .= '<p class="tp-warn">' . esc_html__( 'That planner link doesn\'t work any more, so you can look but not change plans.', 'troop_press' ) . '</p>';
	}
	$h .= '<noscript><p>' . esc_html__( 'The planner needs JavaScript.', 'troop_press' ) . '</p></noscript>';
	$h .= '<script type="application/json" data-tp-data>' . $json . '</script>';
	return $h . '</div>';
}
add_shortcode( 'trp_meeting_planner', 'trp_planner_shortcode' );
