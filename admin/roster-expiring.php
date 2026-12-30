<?php
/**
 * Roster > Expiring: active members whose registration (or, for adults,
 * Safeguarding Youth Training) runs out soon or already has. People who
 * are inactive, alumni or opted out of auto-renewal are left out.
 *
 * Dates come from the My Scouting roster report import. The Roster list
 * shows a warning button with the count, linking here.
 *
 * Later: send reminder emails from this page (the Email column shows who
 * would get one).
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/** Days ahead the Roster warning button counts. */
define( 'TRP_RX_DAYS', 60 );

/* ----- Data ----- */

/**
 * People expiring within some days (or already expired).
 *
 * @param string $what reg (registration) or ypt (adults' Safeguarding Youth Training).
 * @param int    $days Days ahead.
 * @return array[] Roster rows plus patrol and expires.
 */
function trp_rx_rows( $what, $days ) {
	global $wpdb;
	$roster  = $wpdb->prefix . 'trp_roster';
	$members = $wpdb->prefix . 'trp_patrol_members';
	$patrols = $wpdb->prefix . 'trp_patrols';
	// $col     = 'ypt' === $what ? 'ypt_expires' : 'reg_expires';
	// YPT is read from the training table (latest Y01 expiry by BSA ID, includes/training.php).
	$col     = 'ypt' === $what ? 'y.ypt_expires' : 'r.reg_expires';
	$extra   = 'ypt' === $what ? "AND r.member_type <> 'youth'" : '';
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return $wpdb->get_results(
		$wpdb->prepare(
			/*
			Old: "SELECT r.id, …, r.reg_expires, r.ypt_expires, r.renew_opt_out, r.{$col} AS expires, … WHERE … AND r.{$col} IS NOT NULL …"
			*/
			// r.date_joined, r.dob: for the troop dues column (0.4.54).
			"SELECT r.id, r.bsa_id, r.first_name, r.last_name, r.goes_by, r.member_type, r.reg_expires, y.ypt_expires, r.renew_opt_out, r.date_joined, r.dob,
				{$col} AS expires, p.name AS patrol
			FROM {$roster} r
			LEFT JOIN " . trp_ypt_sql() . " y ON y.bsa_id = r.bsa_id
			LEFT JOIN {$members} m ON m.roster_id = r.id AND m.term_start = %s
			LEFT JOIN {$patrols} p ON p.id = m.patrol_id
			WHERE r.status = 'active' AND COALESCE(r.renew_opt_out, 0) = 0
				AND {$col} IS NOT NULL AND {$col} <> '0000-00-00' AND {$col} <= %s {$extra}
			ORDER BY {$col}, " . trp_name_order_sql( 'r' ),
			trp_term_current()['start'],
			gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +' . (int) $days . ' days UTC' ) )
		),
		ARRAY_A
	);
	// phpcs:enable
}

/**
 * How many people the Roster warning button counts (registration and adult YPT).
 *
 * @return int
 */
function trp_rx_count() {
	$ids = array();
	foreach ( array( 'reg', 'ypt' ) as $what ) {
		foreach ( trp_rx_rows( $what, TRP_RX_DAYS ) as $r ) {
			$ids[ (int) $r['id'] ] = true;
		}
	}
	return count( $ids );
}

/**
 * Where a reminder would go: a scout's own and parents' emails, an adult's own.
 *
 * @param int[] $ids Roster IDs.
 * @return array roster ID => emails
 */
function trp_rx_emails( $ids ) {
	global $wpdb;
	$ids = array_filter( array_map( 'intval', $ids ) );
	if ( ! $ids ) {
		return array();
	}
	$out = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs.
	foreach ( $wpdb->get_results( "SELECT roster_id, value FROM {$wpdb->prefix}trp_contacts WHERE type = 'email' AND roster_id IN (" . implode( ',', $ids ) . ') ORDER BY roster_id, (source = \'bsa\'), id', ARRAY_A ) as $c ) {
		$email = strtolower( trim( $c['value'] ) );
		if ( is_email( $email ) ) {
			$out[ (int) $c['roster_id'] ][ $email ] = $email;
		}
	}
	return array_map( 'array_values', $out );
}

/**
 * Where a person's reminder goes: the emails on their roster record (a
 * scout's include their parents'), else an adult's website login email.
 *
 * @param array $r      Row from trp_rx_rows().
 * @param array $emails From trp_rx_emails().
 * @return string[]
 */
function trp_rx_recipients( $r, $emails ) {
	$rid = (int) $r['id'];
	// A scout's unit address forwards to the scout and parents: send there alone.
	// if ( 'youth' === $r['member_type'] && '' !== trp_unit_email_saved( $rid ) ) {
	// 	return array( trp_unit_email_saved( $rid ) );
	// }
	// Saved on their record, else from the pattern in Settings > Patrol roster.
	if ( 'youth' === $r['member_type'] ) {
		$unit = trp_scout_unit_email( $r );
		if ( '' !== $unit ) {
			return array( strtolower( $unit ) );
		}
	}
	if ( ! empty( $emails[ $rid ] ) ) {
		return $emails[ $rid ];
	}
	$own = 'youth' !== $r['member_type'] ? trp_er_email( $rid ) : '';
	return '' !== $own ? array( strtolower( $own ) ) : array();
}

/**
 * Which email a row gets.
 *
 * @param string $what reg or ypt.
 * @param array  $r    Row.
 * @return string Template key.
 */
function trp_rx_template( $what, $r ) {
	if ( 'ypt' === $what ) {
		return 'ypt';
	}
	return 'youth' === $r['member_type'] ? 'reg_youth' : 'reg_adult';
}

/**
 * The {tags} for a person's reminder.
 *
 * @param array $r Row from trp_rx_rows().
 * @return array
 */
function trp_rx_vars( $r ) {
	$date    = mysql2date( get_option( 'date_format' ), $r['expires'] );
	$expired = $r['expires'] < current_time( 'Y-m-d' );
	return array(
		'first_name'     => $r['goes_by'] ? $r['goes_by'] : $r['first_name'],
		'name'           => trim( ( $r['goes_by'] ? $r['goes_by'] : $r['first_name'] ) . ' ' . $r['last_name'] ),
		'bsa_id'         => ! empty( $r['bsa_id'] ) ? (string) $r['bsa_id'] : '',
		'patrol'         => (string) $r['patrol'],
		'expires'        => $date,
		/* translators: %s: date */
		'expires_phrase' => sprintf( $expired ? __( 'expired on %s', 'troop_press' ) : __( 'expires on %s', 'troop_press' ), $date ),
		'when'           => trp_rx_when( $r['expires'] )[0],
	);
}

/**
 * Email the people ticked on one table (admin-post: trp_rx_send).
 */
function trp_rx_handle_send() {
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'roster', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_rx_send' );
	$what = isset( $_POST['what'] ) && 'ypt' === $_POST['what'] ? 'ypt' : 'reg';
	$days = isset( $_POST['days'] ) ? absint( $_POST['days'] ) : TRP_RX_DAYS;
	$ids  = isset( $_POST['rid'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['rid'] ) ) : array();
	// Emails typed in for people who had none: saved to their roster record first.
	$new    = isset( $_POST['new_email'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['new_email'] ) ) : array();
	$labels = isset( $_POST['new_label'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['new_label'] ) ) : array();
	// Sending as (0.4.24): From name, Reply-To and a copy to me, remembered for this user.
	$reply = trp_email_clean_address( isset( $_POST['sender_reply'] ) ? wp_unslash( $_POST['sender_reply'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned in trp_email_clean_address().
	if ( false === $reply ) {
		trp_admin_flash(
			array(
				array(
					'type' => 'error',
					'html' => esc_html__( 'Nothing was sent: the Reply-to address is not a valid email. Use name@example.com or Name <name@example.com>.', 'troop_press' ),
				),
			)
		);
		wp_safe_redirect( trp_rx_url( array( 'days' => $days ) ) );
		exit;
	}
	$sender = trp_rx_save_sender(
		isset( $_POST['sender_from'] ) ? sanitize_text_field( wp_unslash( $_POST['sender_from'] ) ) : '',
		$reply,
		! empty( $_POST['sender_cc'] )
	);
	$saved  = trp_rx_save_emails( $what, $ids, $new, $labels );
	// $result = trp_rx_send( $what, $ids );
	$result = trp_rx_send( $what, $ids, trp_rx_sender_opts( $sender ) );
	$parts  = array();
	if ( $saved ) {
		/* translators: %d: number of people */
		$parts[] = sprintf( _n( 'Email address saved to %d person\'s roster record.', 'Email addresses saved to %d people\'s roster records.', $saved, 'troop_press' ), $saved );
	}
	if ( $result['sent'] ) {
		/* translators: %d: number of people */
		$parts[] = sprintf( _n( 'Reminder emailed to %d person.', 'Reminders emailed to %d people.', $result['sent'], 'troop_press' ), $result['sent'] );
		if ( $sender['cc'] && '' !== $sender['cc_email'] ) {
			/* translators: %s: email address */
			$parts[] = sprintf( __( 'A copy of each went to %s.', 'troop_press' ), $sender['cc_email'] );
		}
	}
	if ( $result['no_email'] ) {
		/* translators: 1: number of people, 2: names */
		$parts[] = sprintf( _n( '%1$d person has no email address on the roster: %2$s.', '%1$d people have no email address on the roster: %2$s.', count( $result['no_email'] ), 'troop_press' ), count( $result['no_email'] ), implode( ', ', $result['no_email'] ) );
	}
	if ( $result['failed'] ) {
		/* translators: %s: names */
		$parts[] = sprintf( __( 'Could not be sent (check the site\'s email setup): %s.', 'troop_press' ), implode( ', ', $result['failed'] ) );
	}
	trp_admin_flash(
		array(
			array(
				'type' => $result['failed'] || ! $result['sent'] ? 'warning' : 'success',
				'html' => esc_html( $parts ? implode( ' ', $parts ) : __( 'Tick the people to email first.', 'troop_press' ) ),
			),
		)
	);
	wp_safe_redirect( trp_rx_url( array( 'days' => $days ) ) );
	exit;
}
add_action( 'admin_post_trp_rx_send', 'trp_rx_handle_send' );

/** User meta: this user's Sending as choices on the Expiring page. */
define( 'TRP_RX_SENDER_META', 'trp_rx_sender' );

/**
 * Who reminders go out as, for the current user: what they last used, else
 * the defaults from Settings > Emails. A blank saved value means the default,
 * so a later change in Settings still reaches them.
 *
 * @return array from_name, reply_to, cc (bool), cc_email, and the defaults.
 */
function trp_rx_sender() {
	$user  = wp_get_current_user();
	$saved = $user && $user->exists() ? get_user_meta( $user->ID, TRP_RX_SENDER_META, true ) : array();
	$saved = is_array( $saved ) ? $saved : array();
	$def   = array(
		'from_name' => trp_email_from_name(),
		'reply_to'  => trp_email_default_reply_to(),
	);
	return array(
		'from_name'     => ! empty( $saved['from_name'] ) ? $saved['from_name'] : $def['from_name'],
		'reply_to'      => ! empty( $saved['reply_to'] ) ? $saved['reply_to'] : $def['reply_to'],
		'cc'            => ! empty( $saved['cc'] ),
		'cc_email'      => $user && $user->exists() && is_email( $user->user_email ) ? strtolower( $user->user_email ) : '',
		'default_from'  => $def['from_name'],
		'default_reply' => $def['reply_to'],
	);
}

/**
 * Remember Sending as for the current user.
 *
 * @param string $from_name From name typed.
 * @param string $reply_to  Cleaned Reply-To ('' for the default).
 * @param bool   $cc        Copy me.
 * @return array As trp_rx_sender().
 */
function trp_rx_save_sender( $from_name, $reply_to, $cc ) {
	$now  = trp_rx_sender();
	$from = trim( str_replace( array( '<', '>', '"' ), '', (string) $from_name ) );
	if ( get_current_user_id() ) {
		update_user_meta(
			get_current_user_id(),
			TRP_RX_SENDER_META,
			array(
				'from_name' => $from === $now['default_from'] ? '' : mb_substr( $from, 0, 100 ),
				'reply_to'  => $reply_to === $now['default_reply'] ? '' : mb_substr( (string) $reply_to, 0, 200 ),
				'cc'        => $cc ? 1 : 0,
			)
		);
	}
	return trp_rx_sender();
}

/**
 * Sending as, in the form trp_email_send() takes.
 *
 * @param array $sender From trp_rx_sender().
 * @return array
 */
function trp_rx_sender_opts( $sender ) {
	return array(
		'from_name' => $sender['from_name'],
		'reply_to'  => $sender['reply_to'],
		'cc'        => $sender['cc'] && '' !== $sender['cc_email'] ? array( $sender['cc_email'] ) : array(),
	);
}

/**
 * Save emails typed on the Expiring page for ticked people who had none.
 * Only people on the list with no address yet; a scout's is saved as a
 * parent's unless marked as the scout's own. Kept by roster report imports
 * (source 'reminder', not 'bsa').
 *
 * @param string $what   reg or ypt.
 * @param int[]  $ids    Ticked roster IDs.
 * @param array  $new    roster ID => email typed.
 * @param array  $labels roster ID => parent|scout (scouts only).
 * @return int How many were saved.
 */
function trp_rx_save_emails( $what, $ids, $new, $labels = array() ) {
	global $wpdb;
	$want = array_flip( array_filter( array_map( 'intval', (array) $ids ) ) );
	if ( ! $want || ! $new ) {
		return 0;
	}
	$rows   = trp_rx_rows( $what, 120 );
	$emails = trp_rx_emails( wp_list_pluck( $rows, 'id' ) );
	$saved  = 0;
	foreach ( $rows as $r ) {
		$rid   = (int) $r['id'];
		$email = isset( $new[ $rid ] ) ? strtolower( trim( $new[ $rid ] ) ) : '';
		if ( ! isset( $want[ $rid ] ) || '' === $email || ! is_email( $email ) || trp_rx_recipients( $r, $emails ) ) {
			continue;
		}
		$label = null;
		if ( 'youth' === $r['member_type'] ) {
			$label = isset( $labels[ $rid ] ) && 'scout' === $labels[ $rid ] ? null : 'Parent';
		}
		$wpdb->insert(
			$wpdb->prefix . 'trp_contacts',
			array(
				'roster_id'  => $rid,
				'type'       => 'email',
				'value'      => $email,
				'label'      => $label,
				'source'     => 'reminder',
				'created_at' => current_time( 'mysql' ),
			)
		);
		++$saved;
	}
	return $saved;
}

/**
 * Send reminders. Only people who are on the list (expiring within the
 * longest window, or expired) are emailed, whatever IDs are given.
 *
 * @param string $what reg or ypt.
 * @param int[]  $ids  Roster IDs.
 * @param array  $opts Sending as: from_name, reply_to, cc (see trp_email_send()).
 * @return array sent (count), no_email (names), failed (names)
 */
function trp_rx_send( $what, $ids, $opts = array() ) {
	$out  = array(
		'sent'     => 0,
		'no_email' => array(),
		'failed'   => array(),
	);
	$want = array_flip( array_filter( array_map( 'intval', (array) $ids ) ) );
	if ( ! $want ) {
		return $out;
	}
	$rows   = array_filter(
		trp_rx_rows( $what, 120 ),
		function ( $r ) use ( $want ) {
			return isset( $want[ (int) $r['id'] ] );
		}
	);
	$emails = trp_rx_emails( wp_list_pluck( $rows, 'id' ) );
	foreach ( $rows as $r ) {
		$vars = trp_rx_vars( $r );
		$to   = trp_rx_recipients( $r, $emails );
		if ( ! $to ) {
			$out['no_email'][] = $vars['name'];
		// } elseif ( trp_email_send( trp_rx_template( $what, $r ), $to, $vars, (int) $r['id'] ) ) {
		} elseif ( trp_email_send( trp_rx_template( $what, $r ), $to, $vars, (int) $r['id'], null, $opts ) ) {
			++$out['sent'];
		} else {
			$out['failed'][] = $vars['name'];
		}
	}
	return $out;
}

/**
 * "in 12 days", "today", "3 days ago".
 *
 * @param string $date Y-m-d.
 * @return array array( text, class )
 */
function trp_rx_when( $date ) {
	$days = (int) round( ( strtotime( $date . ' UTC' ) - strtotime( current_time( 'Y-m-d' ) . ' UTC' ) ) / DAY_IN_SECONDS );
	if ( $days < 0 ) {
		/* translators: %d: days */
		return array( sprintf( _n( 'expired %d day ago', 'expired %d days ago', -$days, 'troop_press' ), -$days ), 'is-expired' );
	}
	if ( 0 === $days ) {
		return array( __( 'expires today', 'troop_press' ), 'is-expired' );
	}
	/* translators: %d: days */
	return array( sprintf( _n( 'in %d day', 'in %d days', $days, 'troop_press' ), $days ), $days <= 30 ? 'is-soon' : '' );
}

/* ----- Menu ----- */

function trp_rx_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-expiring' ) );
}

function trp_rx_menu() {
	// $hook = add_submenu_page( '', __( 'Expiring Members', 'troop_press' ), __( 'Expiring Members', 'troop_press' ), trp_admin_capability(), 'trp-expiring', 'trp_rx_render_page' ); (permissions by position, 1.24.0)
	$hook = add_submenu_page( '', __( 'Expiring Members', 'troop_press' ), __( 'Expiring Members', 'troop_press' ), trp_cap( 'roster' ), 'trp-expiring', 'trp_rx_render_page' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Expiring Members', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_rx_menu', 20 );

/** Keep TroopPress > Roster highlighted. */
function trp_rx_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-expiring' === $plugin_page ) {
		$submenu_file = 'trp-roster'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-roster';
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_rx_parent_file' );

/**
 * The warning button on the Roster list (called from trp_admin_render_list()).
 */
function trp_rx_roster_button() {
	$n = trp_rx_count();
	if ( ! $n ) {
		return;
	}
	printf(
		'<a href="%s" class="page-title-action trp-rx-button">%s</a>',
		esc_url( trp_rx_url() ),
		/* translators: %d: number of people */
		esc_html( sprintf( _n( '⚠ %d expiring', '⚠ %d expiring', $n, 'troop_press' ), $n ) )
	);
	echo '<style>.wrap .page-title-action.trp-rx-button{border-color:#dba617;background:#fcf9e8;color:#6b4e00}.wrap .page-title-action.trp-rx-button:hover{background:#f5e6ab;color:#3d2c00}</style>';
}

/* ----- Page ----- */

function trp_rx_render_page() {
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'roster', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	if ( function_exists( 'trp_dues_sync' ) ) {
		trp_dues_sync(); // New troop dues renewals, for the dues column (0.4.54).
	}
	$choices = array( 30, 60, 90, 120 );
	$days    = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : TRP_RX_DAYS; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$days    = in_array( $days, $choices, true ) ? $days : TRP_RX_DAYS;
	$reg     = trp_rx_rows( 'reg', $days );
	$ypt     = trp_rx_rows( 'ypt', $days );
	$emails  = trp_rx_emails( array_merge( wp_list_pluck( $reg, 'id' ), wp_list_pluck( $ypt, 'id' ) ) );
	$types   = trp_admin_entities()['roster']['fields']['member_type']['options'];
	?>
	<div class="wrap trp-rx">
		<p><a href="<?php echo esc_url( trp_admin_url( 'roster' ) ); ?>"><?php esc_html_e( '← Roster', 'troop_press' ); ?></a></p>
		<h1><?php esc_html_e( 'Expiring Members', 'troop_press' ); ?></h1>
		<?php trp_admin_render_notices(); ?>
		<p class="description">
			<?php esc_html_e( 'Active members whose registration expires soon or already has, and adults whose Safeguarding Youth Training does. People who are inactive, alumni or opted out of auto-renewal are left out. Dates come from the My Scouting roster report import, so import a fresh report first for up-to-date dates.', 'troop_press' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-import-msr' ) ); ?>"><?php esc_html_e( 'Import roster report', 'troop_press' ); ?></a>
		</p>
		<p class="trp-rx-days">
			<?php esc_html_e( 'Show the next:', 'troop_press' ); ?>
			<?php foreach ( $choices as $c ) : ?>
				<?php if ( $c === $days ) : ?>
					<strong>
						<?php
						/* translators: %d: days */
						echo esc_html( sprintf( __( '%d days', 'troop_press' ), $c ) );
						?>
					</strong>
				<?php else : ?>
					<a href="<?php echo esc_url( trp_rx_url( array( 'days' => $c ) ) ); ?>">
						<?php
						/* translators: %d: days */
						echo esc_html( sprintf( __( '%d days', 'troop_press' ), $c ) );
						?>
					</a>
				<?php endif; ?>
			<?php endforeach; ?>
		</p>

		<?php
		// Sending as (0.4.24): copied into whichever table's form is sent.
		$sender = trp_rx_sender();
		if ( ( $reg || $ypt ) && trp_can( 'roster', 'edit' ) ) :
			?>
			<fieldset class="trp-rx-sender">
				<legend><?php esc_html_e( 'Reminders are sent as', 'troop_press' ); ?></legend>
				<label><span><?php esc_html_e( 'From name', 'troop_press' ); ?></span>
					<input type="text" id="trp-rx-from" value="<?php echo esc_attr( $sender['from_name'] ); ?>" placeholder="<?php echo esc_attr( $sender['default_from'] ); ?>" maxlength="100"></label>
				<label><span><?php esc_html_e( 'Reply-to', 'troop_press' ); ?></span>
					<input type="text" id="trp-rx-reply" value="<?php echo esc_attr( $sender['reply_to'] ); ?>" placeholder="<?php esc_attr_e( 'Name <name@example.com>', 'troop_press' ); ?>" maxlength="200"></label>
				<?php if ( '' !== $sender['cc_email'] ) : ?>
					<label class="trp-rx-cc"><input type="checkbox" id="trp-rx-cc" value="1"<?php checked( $sender['cc'] ); ?>>
						<?php
						/* translators: %s: email address */
						echo esc_html( sprintf( __( 'CC me at %s (a copy of each reminder)', 'troop_press' ), $sender['cc_email'] ) );
						?>
					</label>
				<?php endif; ?>
				<p class="description">
					<?php esc_html_e( 'Remembered for you the next time you send. Leave a box empty to use the default from', 'troop_press' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-settings#emails' ) ); ?>"><?php esc_html_e( 'Settings > Emails', 'troop_press' ); ?></a>.
					<?php esc_html_e( 'The sending address stays the website\'s own, so the mail is not marked as spam; replies go to the Reply-to.', 'troop_press' ); ?>
				</p>
			</fieldset>
		<?php endif; ?>

		<h2>
			<?php esc_html_e( 'Registration', 'troop_press' ); ?>
			<span class="trp-rx-count">(<?php echo count( $reg ); ?>)</span>
		</h2>
		<?php // trp_rx_table( $reg, $emails, $types, true ); ?>
		<?php trp_rx_table( $reg, $emails, $types, true, 'reg', $days ); ?>

		<h2>
			<?php esc_html_e( 'Safeguarding Youth Training (adults)', 'troop_press' ); ?>
			<span class="trp-rx-count">(<?php echo count( $ypt ); ?>)</span>
		</h2>
		<?php // trp_rx_table( $ypt, $emails, $types, false ); ?>
		<?php trp_rx_table( $ypt, $emails, $types, false, 'ypt', $days ); ?>
	</div>
	<script>
	( function () {
		document.querySelectorAll( ".trp-rx-form" ).forEach( function ( form ) {
			var all = form.querySelector( ".trp-rx-all" ), boxes = form.querySelectorAll( ".trp-rx-pick" );
			var button = form.querySelector( ".trp-rx-send" );
			var field = function ( b ) { return b.closest( "tr" ).querySelector( ".trp-rx-new" ); };
			function update() {
				var n = form.querySelectorAll( ".trp-rx-pick:checked" ).length;
				button.disabled = ! n;
				button.textContent = button.dataset.label.replace( "%d", n );
			}
			if ( all ) {
				// Select all: everyone with an email, or one typed in.
				all.addEventListener( "change", function () {
					boxes.forEach( function ( b ) { var f = field( b ); b.checked = all.checked && ( b.dataset.hasEmail || ( f && f.value.trim() ) ) ? true : false; } );
					update();
				} );
			}
			boxes.forEach( function ( b ) {
				b.addEventListener( "change", function () {
					var f = field( b );
					if ( b.checked && f && ! f.value.trim() ) { f.focus(); } // No email yet: ask for one.
					update();
				} );
				var f = field( b );
				if ( f ) {
					f.addEventListener( "input", function () { b.checked = f.value.trim() !== ""; update(); } );
				}
			} );
			form.addEventListener( "submit", function ( e ) {
				var n = form.querySelectorAll( ".trp-rx-pick:checked" ).length, missing = null;
				form.querySelectorAll( ".trp-rx-pick:checked" ).forEach( function ( b ) {
					var f = field( b );
					if ( ! missing && f && ( ! f.value.trim() || ! f.checkValidity() ) ) { missing = { box: b, input: f }; }
				} );
				if ( missing ) {
					e.preventDefault();
					alert( form.dataset.missing.replace( "%s", missing.box.dataset.name ) );
					missing.input.focus();
					return;
				}
				if ( ! n || ! confirm( form.dataset.confirm.replace( "%d", n ) ) ) { e.preventDefault(); return; }
				// Sending as: copy the boxes above into this form.
				[ [ "trp-rx-from", "sender_from" ], [ "trp-rx-reply", "sender_reply" ], [ "trp-rx-cc", "sender_cc" ] ].forEach( function ( p ) {
					var src = document.getElementById( p[0] ), h;
					if ( ! src || ( "checkbox" === src.type && ! src.checked ) ) { return; }
					h = form.querySelector( "input[name='" + p[1] + "']" ) || form.appendChild( document.createElement( "input" ) );
					h.type = "hidden"; h.name = p[1]; h.value = src.value;
				} );
			} );
			update();
		} );
		// Previews follow the Sending as boxes.
		[ [ "trp-rx-from", ".trp-rx-pv-from" ], [ "trp-rx-reply", ".trp-rx-pv-reply" ] ].forEach( function ( p ) {
			var src = document.getElementById( p[0] );
			if ( ! src ) { return; }
			src.addEventListener( "input", function () {
				document.querySelectorAll( p[1] ).forEach( function ( s ) { s.textContent = src.value.trim() || src.placeholder; } );
			} );
		} );
		var cc = document.getElementById( "trp-rx-cc" );
		if ( cc ) {
			cc.addEventListener( "change", function () {
				document.querySelectorAll( ".trp-rx-pv-cc" ).forEach( function ( s ) { s.hidden = ! cc.checked; } );
			} );
		}
	} )();
	</script>
	<style>
	.trp-rx-table .check-column{width:2.2em}
	.trp-rx-last{font-size:12px;color:#50575e}
	.trp-rx-actions{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:0 0 8px}
	.trp-rx-preview{max-width:1100px;margin:0 0 24px}
	.trp-rx-preview summary{cursor:pointer;color:#2271b1}
	.trp-rx-preview pre{white-space:pre-wrap;background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:10px 12px;font-family:inherit;font-size:13px;max-width:760px}
	.trp-rx-days a,.trp-rx-days strong{margin-left:8px}
	.trp-rx-sender{max-width:1100px;border:1px solid #c3c4c7;background:#fff;border-radius:4px;padding:8px 14px 4px;margin:0 0 18px;display:flex;flex-wrap:wrap;gap:8px 18px;align-items:flex-end}
	.trp-rx-sender legend{font-weight:600;padding:0 4px}
	.trp-rx-sender label span{display:block;font-size:12px;color:#50575e}
	.trp-rx-sender input[type=text]{width:280px}
	.trp-rx-sender .trp-rx-cc{padding-bottom:6px}
	.trp-rx-sender .description{flex-basis:100%;margin:2px 0 4px}
	.trp-rx-head{color:#50575e}
	.trp-rx-count{color:#646970;font-weight:400}
	.trp-rx-table{max-width:1100px;margin-bottom:24px}
	.trp-rx-table .is-expired{color:#b32d2e;font-weight:600}
	.trp-rx-table .is-soon{color:#996800;font-weight:600}
	.trp-rx-emails{font-size:12px;color:#50575e;word-break:break-all}
	.trp-rx-none{display:block;color:#996800;word-break:normal}
	.trp-rx-unit{color:#646970;font-style:italic;word-break:normal}
	.trp-rx-add{display:flex;gap:4px;margin-top:3px}
	.trp-rx-add input{min-width:0;width:200px;font-size:12px}
	.trp-rx-add select{font-size:12px;min-height:28px}
	</style>
	<?php
}

/**
 * One table of people.
 *
 * @param array[] $rows    From trp_rx_rows().
 * @param array   $emails  roster ID => emails.
 * @param array   $types   Member type labels.
 * @param bool    $patrol  Show the patrol (registration table: youth too).
 * @param string  $what    reg or ypt (which reminder).
 * @param int     $days    Window shown (to come back to after sending).
 */
function trp_rx_table( $rows, $emails, $types, $patrol, $what = 'reg', $days = TRP_RX_DAYS ) {
	if ( ! $rows ) {
		echo '<p class="description">' . esc_html__( 'Nobody in this window.', 'troop_press' ) . '</p>';
		return;
	}
	$keys = 'ypt' === $what ? array( 'ypt' ) : array( 'reg_youth', 'reg_adult' );
	$last = trp_email_last_sent( wp_list_pluck( $rows, 'id' ), $keys );
	$all  = trp_email_templates();
	// Troop dues column on the registration table (0.4.54).
	$dues = 'reg' === $what && function_exists( 'trp_dues_forms' ) && trp_dues_forms();
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-rx-form"
		data-confirm="<?php echo esc_attr( __( 'Email a reminder to %d people now?', 'troop_press' ) ); ?>"
		data-missing="<?php echo esc_attr( __( '%s has no email address on the roster. Type one in to send them a reminder (it will be saved to their roster record), or untick them.', 'troop_press' ) ); ?>">
		<input type="hidden" name="action" value="trp_rx_send">
		<input type="hidden" name="what" value="<?php echo esc_attr( $what ); ?>">
		<input type="hidden" name="days" value="<?php echo (int) $days; ?>">
		<?php wp_nonce_field( 'trp_rx_send' ); ?>
		<p class="trp-rx-actions">
			<button type="submit" class="button button-primary trp-rx-send" data-label="<?php echo esc_attr( __( 'Email reminder to %d selected', 'troop_press' ) ); ?>"><?php esc_html_e( 'Email reminder to selected', 'troop_press' ); ?></button>
			<span class="description">
				<?php
				$names = array();
				foreach ( $keys as $k ) {
					$names[] = $all[ $k ]['label'];
				}
				/* translators: %s: email names */
				echo esc_html( sprintf( __( 'Uses: %s.', 'troop_press' ), implode( ' / ', $names ) ) );
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-settings#emails' ) ); ?>"><?php esc_html_e( 'Edit the wording in Settings > Emails', 'troop_press' ); ?></a>
			</span>
		</p>
	<table class="widefat striped trp-rx-table">
		<thead><tr>
			<td class="check-column"><input type="checkbox" class="trp-rx-all" aria-label="<?php esc_attr_e( 'Select everyone with an email address', 'troop_press' ); ?>"></td>
			<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Type', 'troop_press' ); ?></th>
			<?php if ( $patrol ) : ?>
				<th><?php esc_html_e( 'Patrol', 'troop_press' ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Expires', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Auto-renewal', 'troop_press' ); ?></th>
			<?php if ( $dues ) : ?>
				<th><?php echo esc_html( trp_dues_year_label() ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Email (for reminders)', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Last emailed', 'troop_press' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $rows as $r ) : ?>
			<?php
			$rid  = (int) $r['id'];
			$when = trp_rx_when( $r['expires'] );
			$to   = trp_rx_recipients( $r, $emails );
			?>
			<tr>
				<th scope="row" class="check-column">
					<?php /* <input type="checkbox" class="trp-rx-pick" name="rid[]" value="<?php echo (int) $rid; ?>"<?php disabled( ! $to ); ?> aria-label="<?php echo esc_attr( trim( $r['first_name'] . ' ' . $r['last_name'] ) ); ?>"> */ ?>
					<input type="checkbox" class="trp-rx-pick" name="rid[]" value="<?php echo (int) $rid; ?>"<?php echo $to ? ' data-has-email="1"' : ''; ?> data-name="<?php echo esc_attr( trim( ( $r['goes_by'] ? $r['goes_by'] : $r['first_name'] ) . ' ' . $r['last_name'] ) ); ?>" aria-label="<?php echo esc_attr( trim( $r['first_name'] . ' ' . $r['last_name'] ) ); ?>">
				</th>
				<td><a href="<?php echo esc_url( trp_admin_url( 'roster', array( 'action' => 'view', 'id' => $rid ) ) ); ?>"><?php echo esc_html( trim( ( $r['goes_by'] ? $r['goes_by'] : $r['first_name'] ) . ' ' . $r['last_name'] ) ); ?></a></td>
				<td><?php echo esc_html( isset( $types[ $r['member_type'] ] ) ? $types[ $r['member_type'] ] : $r['member_type'] ); ?></td>
				<?php if ( $patrol ) : ?>
					<td><?php echo esc_html( $r['patrol'] ? $r['patrol'] : '—' ); ?></td>
				<?php endif; ?>
				<td>
					<?php echo esc_html( mysql2date( get_option( 'date_format' ), $r['expires'] ) ); ?>
					<br><span class="<?php echo esc_attr( $when[1] ); ?>"><?php echo esc_html( $when[0] ); ?></span>
				</td>
				<td><?php echo esc_html( null === $r['renew_opt_out'] ? __( 'Unknown', 'troop_press' ) : __( 'On', 'troop_press' ) ); ?></td>
				<?php if ( $dues ) : ?>
					<td><?php echo 'youth' === $r['member_type'] ? trp_dues_pill( trp_dues_status( $r ) ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
				<?php endif; ?>
				<?php /* <td class="trp-rx-emails"><?php echo esc_html( isset( $emails[ $rid ] ) ? implode( ', ', $emails[ $rid ] ) : '—' ); ?></td> */ ?>
				<?php /* <td class="trp-rx-emails"><?php echo esc_html( $to ? implode( ', ', $to ) : __( 'No email on the roster', 'troop_press' ) ); ?></td> */ ?>
				<td class="trp-rx-emails">
					<?php if ( $to ) : ?>
						<?php /* echo esc_html( implode( ', ', $to ) ); (personal details by position, 1.24.0) */ ?>
						<?php echo trp_personal( esc_html( implode( ', ', $to ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. The email still goes out. ?>
						<?php if ( 'youth' === $r['member_type'] && 1 === count( $to ) && trp_scout_unit_email( $r ) === $to[0] ) : ?>
							<br><span class="trp-rx-unit"><?php echo esc_html( '' !== trp_unit_email_saved( $rid ) ? __( 'Unit group (scout + parents)', 'troop_press' ) : __( 'Unit group from the pattern, not saved on the record yet', 'troop_press' ) ); ?></span>
						<?php endif; ?>
					<?php else : ?>
						<span class="trp-rx-none"><?php esc_html_e( 'No email on the roster. Add one to send:', 'troop_press' ); ?></span>
						<span class="trp-rx-add">
							<input type="email" class="trp-rx-new" name="new_email[<?php echo (int) $rid; ?>]" placeholder="<?php esc_attr_e( 'name@example.com', 'troop_press' ); ?>" aria-label="<?php esc_attr_e( 'Email address', 'troop_press' ); ?>">
							<?php if ( 'youth' === $r['member_type'] ) : ?>
								<select name="new_label[<?php echo (int) $rid; ?>]" aria-label="<?php esc_attr_e( 'Whose email', 'troop_press' ); ?>">
									<option value="parent"><?php esc_html_e( 'Parent', 'troop_press' ); ?></option>
									<option value="scout"><?php esc_html_e( 'Scout', 'troop_press' ); ?></option>
								</select>
							<?php endif; ?>
						</span>
					<?php endif; ?>
				</td>
				<td class="trp-rx-last">
					<?php
					if ( isset( $last[ $rid ] ) ) {
						$by = $last[ $rid ]['sent_by'] ? get_userdata( (int) $last[ $rid ]['sent_by'] ) : null;
						echo esc_html( trim( mysql2date( 'M j, Y', get_date_from_gmt( $last[ $rid ]['sent_at'] ) ) . ( $by ? ' · ' . $by->display_name : '' ) ) );
					} else {
						echo '—';
					}
					?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</form>
	<?php
	// Preview: the email the first person on the list would get.
	$first = reset( $rows );
	$mail  = trp_email_render( trp_rx_template( $what, $first ), trp_rx_vars( $first ) );
	?>
	<details class="trp-rx-preview">
		<summary>
			<?php
			/* translators: %s: name */
			echo esc_html( sprintf( __( 'Preview: the email %s would get', 'troop_press' ), trp_rx_vars( $first )['name'] ) );
			?>
		</summary>
		<?php $sender = trp_rx_sender(); ?>
		<pre><span class="trp-rx-head"><?php esc_html_e( 'From:', 'troop_press' ); ?> <span class="trp-rx-pv-from"><?php echo esc_html( $sender['from_name'] ); ?></span>
<?php esc_html_e( 'Reply-to:', 'troop_press' ); ?> <span class="trp-rx-pv-reply"><?php echo esc_html( $sender['reply_to'] ); ?></span><span class="trp-rx-pv-cc"<?php echo $sender['cc'] ? '' : ' hidden'; ?>>
<?php esc_html_e( 'Cc:', 'troop_press' ); ?> <?php echo esc_html( $sender['cc_email'] ); ?></span></span>

<strong><?php echo esc_html( $mail['subject'] ); ?></strong>

<?php echo esc_html( $mail['body'] ); ?></pre>
	</details>
	<?php
}
