<?php
/**
 * TroopPress invites (1.24.0): a WordPress admin invites a roster person
 * (e.g. the new Scoutmaster). They get an email with a one-time link,
 * good for 7 days. Opening it they set up their sign-in with a personal
 * email and a password (or link a login they already have). The new user
 * has the TroopPress Member role, which grants nothing by itself, and is
 * linked to their roster record (trp_roster.wp_user_id). What they can
 * see then comes from their positions (includes/permissions.php).
 *
 * Only a hash of each link's token is stored.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TRP_INVITE_DAYS', 7 );

/**
 * Invite link for a token.
 *
 * @param string $token Token.
 * @return string
 */
function trp_invite_url( $token ) {
	return add_query_arg( 'trp_invite', rawurlencode( $token ), home_url( '/' ) );
}

/**
 * The invite for a token, if it can still be used.
 *
 * @param string $token Token.
 * @return array|WP_Error Invite row.
 */
function trp_invite_find( $token ) {
	global $wpdb;
	$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
	if ( strlen( $token ) < 20 ) {
		return new WP_Error( 'bad', __( 'This invite link is not complete. Copy the whole link from the email.', 'troop_press' ) );
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . trp_invites_table() . ' WHERE token_hash = %s', hash( 'sha256', $token ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $row ) {
		return new WP_Error( 'bad', __( 'This invite link is not valid. Ask for a new one.', 'troop_press' ) );
	}
	if ( $row['used_at'] ) {
		return new WP_Error( 'used', __( 'This invite has already been used. Sign in with the email and password you chose.', 'troop_press' ) );
	}
	if ( $row['expires_at'] < current_time( 'mysql', true ) ) {
		return new WP_Error( 'expired', __( 'This invite has expired. Ask for a new one.', 'troop_press' ) );
	}
	return $row;
}

/**
 * Roster person (id, names, wp_user_id).
 *
 * @param int $roster_id Roster ID.
 * @return array|null
 */
function trp_invite_person( $roster_id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( "SELECT id, first_name, last_name, goes_by, wp_user_id FROM {$wpdb->prefix}trp_roster WHERE id = %d", $roster_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Positions someone holds now, as text ("Scoutmaster, Treasurer").
 *
 * @param int $roster_id Roster ID.
 * @return string
 */
function trp_invite_positions_text( $roster_id ) {
	global $wpdb;
	$P = $wpdb->prefix;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$titles = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pos.title FROM {$P}trp_assignments a JOIN {$P}trp_positions pos ON pos.id = a.position_id WHERE a.roster_id = %d AND " . trp_access_current_sql( 'a' ), $roster_id ) );
	return implode( ', ', $titles );
}

/**
 * Email an invite.
 *
 * @param int $roster_id Roster ID.
 * @return string|WP_Error Address it went to.
 */
function trp_invite_send( $roster_id ) {
	global $wpdb;
	$person = trp_invite_person( $roster_id );
	if ( ! $person ) {
		return new WP_Error( 'missing', __( 'That person is not on the roster.', 'troop_press' ) );
	}
	if ( $person['wp_user_id'] && get_userdata( (int) $person['wp_user_id'] ) ) {
		return new WP_Error( 'linked', __( 'This person already has a TroopPress sign-in.', 'troop_press' ) );
	}
	$email = function_exists( 'trp_er_email' ) ? trp_er_email( (int) $roster_id ) : '';
	if ( '' === $email ) {
		return new WP_Error( 'email', __( 'There is no email address for this person on the roster. Add one to their contacts first.', 'troop_press' ) );
	}
	$token = wp_generate_password( 40, false, false );
	$now   = time();
	$wpdb->insert(
		trp_invites_table(),
		array(
			'roster_id'  => (int) $roster_id,
			'token_hash' => hash( 'sha256', $token ),
			'sent_to'    => $email,
			'invited_by' => get_current_user_id(),
			'created_at' => gmdate( 'Y-m-d H:i:s', $now ),
			'expires_at' => gmdate( 'Y-m-d H:i:s', $now + TRP_INVITE_DAYS * DAY_IN_SECONDS ),
		)
	);
	$first     = $person['goes_by'] ? $person['goes_by'] : $person['first_name'];
	$site      = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$positions = trp_invite_positions_text( (int) $roster_id );
	/* translators: %s: site name */
	$subject = sprintf( __( 'Your TroopPress sign-in for %s', 'troop_press' ), $site );
	$body    = sprintf(
		/* translators: 1: first name, 2: site, 3: " as Scoutmaster" or "", 4: link, 5: days, 6: site */
		__( "Hi %1\$s,\n\nYou have been invited to TroopPress on %2\$s%3\$s.\n\nUse this link to set up your sign-in. Please use your personal email address (not a troop or position address), so your sign-in stays yours:\n%4\$s\n\nThe link works once and expires in %5\$d days.\n\n%6\$s", 'troop_press' ),
		$first,
		$site,
		$positions ? ' ' . sprintf( /* translators: %s: positions */ __( 'as %s', 'troop_press' ), $positions ) : '',
		trp_invite_url( $token ),
		TRP_INVITE_DAYS,
		$site
	);
	if ( ! wp_mail( $email, $subject, $body ) ) {
		return new WP_Error( 'mail', __( 'The email could not be sent.', 'troop_press' ) );
	}
	return $email;
}

/**
 * Link a WordPress user to a roster person (and give them the member role if they have none).
 *
 * @param int $user_id   User.
 * @param int $roster_id Roster ID.
 * @return true|WP_Error
 */
function trp_invite_link_user( $user_id, $roster_id ) {
	global $wpdb;
	$roster = $wpdb->prefix . 'trp_roster';
	$other  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$roster} WHERE wp_user_id = %d AND id <> %d", $user_id, $roster_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $other ) {
		return new WP_Error( 'taken', __( 'This sign-in is already linked to someone else on the roster.', 'troop_press' ) );
	}
	$wpdb->update(
		$roster,
		array(
			'wp_user_id' => (int) $user_id,
			'updated_at' => current_time( 'mysql', true ),
		),
		array( 'id' => (int) $roster_id )
	);
	$user = get_userdata( $user_id );
	if ( $user && ! $user->roles ) {
		$user->set_role( TRP_MEMBER_ROLE );
	}
	trp_access_for_user( 0, true );
	return true;
}

/**
 * Mark an invite used.
 *
 * @param int $id      Invite ID.
 * @param int $user_id User it made or linked.
 */
function trp_invite_mark_used( $id, $user_id ) {
	global $wpdb;
	$wpdb->update(
		trp_invites_table(),
		array(
			'used_at' => current_time( 'mysql', true ),
			'user_id' => (int) $user_id,
		),
		array( 'id' => (int) $id )
	);
}

/**
 * Accept an invite: a new sign-in, or (logged in) link the current one.
 *
 * @param array $invite Invite row.
 * @param array $in     email, pass1, pass2 (new sign-in) or link=1 (logged in).
 * @return int|WP_Error User ID.
 */
function trp_invite_accept( $invite, $in ) {
	$person = trp_invite_person( (int) $invite['roster_id'] );
	if ( ! $person ) {
		return new WP_Error( 'missing', __( 'Your roster record could not be found. Ask for a new invite.', 'troop_press' ) );
	}
	if ( $person['wp_user_id'] && get_userdata( (int) $person['wp_user_id'] ) ) {
		return new WP_Error( 'linked', __( 'You already have a TroopPress sign-in. Sign in with it.', 'troop_press' ) );
	}
	$existing = is_user_logged_in();
	if ( $existing ) {
		$uid = get_current_user_id();
	} else {
		$email = isset( $in['email'] ) ? sanitize_email( $in['email'] ) : '';
		$pass  = isset( $in['pass1'] ) ? (string) $in['pass1'] : '';
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'email', __( 'Enter a valid email address.', 'troop_press' ) );
		}
		if ( email_exists( $email ) ) {
			return new WP_Error( 'exists', __( 'There is already a sign-in with that email. Sign in with it (link below), then open this invite link again.', 'troop_press' ) );
		}
		if ( strlen( $pass ) < 10 ) {
			return new WP_Error( 'short', __( 'Use a password of at least 10 characters.', 'troop_press' ) );
		}
		if ( ! isset( $in['pass2'] ) || $pass !== (string) $in['pass2'] ) {
			return new WP_Error( 'match', __( 'The two passwords do not match.', 'troop_press' ) );
		}
		$base  = sanitize_user( strtolower( strstr( $email, '@', true ) ), true );
		$login = $base ? $base : 'member';
		for ( $n = 2; username_exists( $login ); $n++ ) {
			$login = $base . $n;
		}
		$uid = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => $pass,
				'first_name'   => $person['first_name'],
				'last_name'    => $person['last_name'],
				'display_name' => trim( ( $person['goes_by'] ? $person['goes_by'] : $person['first_name'] ) . ' ' . $person['last_name'] ),
				'role'         => TRP_MEMBER_ROLE,
			)
		);
		if ( is_wp_error( $uid ) ) {
			return $uid;
		}
	}
	$linked = trp_invite_link_user( $uid, (int) $invite['roster_id'] );
	if ( is_wp_error( $linked ) ) {
		return $linked;
	}
	trp_invite_mark_used( (int) $invite['id'], $uid );
	/**
	 * An invite was used (includes/notify.php emails the admin).
	 *
	 * @param array $invite   Invite row.
	 * @param int   $uid      The sign-in it made or linked.
	 * @param bool  $existing They linked a sign-in they already had.
	 */
	do_action( 'trp_invite_accepted', $invite, (int) $uid, $existing );
	return (int) $uid;
}

/** The invite page (?trp_invite=…): set up a sign-in. */
function trp_invite_page() {
	if ( ! isset( $_GET['trp_invite'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	nocache_headers();
	$token  = sanitize_text_field( wp_unslash( $_GET['trp_invite'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$invite = trp_invite_find( $token );
	$error  = '';
	if ( ! is_wp_error( $invite ) && 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) {
		if ( ! isset( $_POST['_trp_invite'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_trp_invite'] ) ), 'trp_invite_' . $invite['id'] ) ) {
			$error = __( 'The form expired. Please try again.', 'troop_press' );
		} else {
			$in  = array(
				'email' => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
				'pass1' => isset( $_POST['pass1'] ) ? (string) wp_unslash( $_POST['pass1'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password.
				'pass2' => isset( $_POST['pass2'] ) ? (string) wp_unslash( $_POST['pass2'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password.
			);
			$uid = trp_invite_accept( $invite, $in );
			if ( is_wp_error( $uid ) ) {
				$error = $uid->get_error_message();
			} else {
				if ( ! is_user_logged_in() ) {
					wp_set_current_user( $uid );
					wp_set_auth_cookie( $uid, false, is_ssl() );
				}
				// wp_safe_redirect( admin_url() );
				wp_safe_redirect( trp_start_url() ); // First TroopPress page they can see (includes/sign-in.php).
				exit;
			}
		}
	}
	trp_invite_render( $invite, $token, $error );
	exit;
}
add_action( 'template_redirect', 'trp_invite_page', 1 );

/**
 * The invite page's HTML (a plain page in the WordPress sign-in style).
 *
 * @param array|WP_Error $invite Invite or why it cannot be used.
 * @param string         $token  Token (for the form's address).
 * @param string         $error  Message from a failed try.
 */
function trp_invite_render( $invite, $token, $error ) {
	$site = get_bloginfo( 'name' );
	?>
	<!DOCTYPE html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<meta name="robots" content="noindex, nofollow">
		<title><?php echo esc_html( sprintf( /* translators: %s: site */ __( 'Set up your sign-in · %s', 'troop_press' ), $site ) ); ?></title>
		<?php wp_print_styles( array( 'login' ) ); ?>
		<style>.trp-inv-note { color: #50575e; font-size: 13px; } #login { width: 360px; } .login form { margin-top: 12px; }</style>
	</head>
	<body class="login wp-core-ui">
	<div id="login">
		<h1 style="text-align:center;font-size:20px;margin-bottom:8px;"><?php echo esc_html( $site ); ?></h1>
		<?php if ( is_wp_error( $invite ) ) : ?>
			<div id="login_error" class="notice notice-error"><p><?php echo esc_html( $invite->get_error_message() ); ?></p></div>
			<p id="nav"><a href="<?php echo esc_url( wp_login_url( admin_url() ) ); ?>"><?php esc_html_e( 'Sign in', 'troop_press' ); ?></a></p>
		<?php else : ?>
			<?php
			$person = trp_invite_person( (int) $invite['roster_id'] );
			$name   = $person ? trim( ( $person['goes_by'] ? $person['goes_by'] : $person['first_name'] ) . ' ' . $person['last_name'] ) : '';
			$here   = trp_invite_url( $token );
			?>
			<p class="message">
				<?php
				/* translators: %s: name */
				echo esc_html( sprintf( __( 'Welcome, %s. Set up your TroopPress sign-in.', 'troop_press' ), $name ) );
				$pos = $person ? trp_invite_positions_text( (int) $person['id'] ) : '';
				if ( $pos ) {
					echo '<br>' . esc_html( sprintf( /* translators: %s: positions */ __( 'Position: %s', 'troop_press' ), $pos ) );
				}
				?>
			</p>
			<?php if ( $error ) : ?>
				<div id="login_error" class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( $here ); ?>">
				<?php wp_nonce_field( 'trp_invite_' . $invite['id'], '_trp_invite' ); ?>
				<?php if ( is_user_logged_in() ) : ?>
					<?php $me = wp_get_current_user(); ?>
					<p>
						<?php
						/* translators: 1: user's name, 2: email */
						echo esc_html( sprintf( __( 'You are signed in as %1$s (%2$s). Link this sign-in to your roster record?', 'troop_press' ), $me->display_name, $me->user_email ) );
						?>
					</p>
					<p class="submit"><button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Link my sign-in', 'troop_press' ); ?></button></p>
				<?php else : ?>
					<p>
						<label for="trp-inv-email"><?php esc_html_e( 'Your personal email', 'troop_press' ); ?></label>
						<input type="email" name="email" id="trp-inv-email" class="input" required autocomplete="email" value="<?php echo isset( $_POST['email'] ) ? esc_attr( sanitize_email( wp_unslash( $_POST['email'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing ?>">
					</p>
					<p class="trp-inv-note"><?php esc_html_e( 'Not a troop or position address: this sign-in stays yours if your position changes.', 'troop_press' ); ?></p>
					<p>
						<label for="trp-inv-pass1"><?php esc_html_e( 'Password (at least 10 characters)', 'troop_press' ); ?></label>
						<input type="password" name="pass1" id="trp-inv-pass1" class="input" required minlength="10" autocomplete="new-password">
					</p>
					<p>
						<label for="trp-inv-pass2"><?php esc_html_e( 'Password again', 'troop_press' ); ?></label>
						<input type="password" name="pass2" id="trp-inv-pass2" class="input" required minlength="10" autocomplete="new-password">
					</p>
					<p class="submit"><button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Create my sign-in', 'troop_press' ); ?></button></p>
				<?php endif; ?>
			</form>
			<?php if ( ! is_user_logged_in() ) : ?>
				<p id="nav"><a href="<?php echo esc_url( wp_login_url( $here ) ); ?>"><?php esc_html_e( 'I already have a sign-in for this site', 'troop_press' ); ?></a></p>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	</body>
	</html>
	<?php
}

/* ----- Admin actions (WordPress admins) ----- */

/** Send an invite (from a profile or the Permissions screen). */
function trp_invite_handle_send() {
	$rid = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0;
	if ( ! current_user_can( trp_admin_capability() ) || ! check_admin_referer( 'trp_invite_send_' . $rid ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ) );
	}
	$sent = trp_invite_send( $rid );
	$msg  = is_wp_error( $sent ) ? $sent->get_error_message() : sprintf( /* translators: %s: email */ __( 'Invite sent to %s.', 'troop_press' ), $sent );
	set_transient( 'trp_invite_msg_' . get_current_user_id(), array( is_wp_error( $sent ) ? 'error' : 'success', $msg ), 120 );
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}
add_action( 'admin_post_trp_invite_send', 'trp_invite_handle_send' );

/** Unlink a sign-in from a roster person (the WordPress user is kept). */
function trp_invite_handle_unlink() {
	global $wpdb;
	$rid = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0;
	if ( ! current_user_can( trp_admin_capability() ) || ! check_admin_referer( 'trp_invite_unlink_' . $rid ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ) );
	}
	$wpdb->update( $wpdb->prefix . 'trp_roster', array( 'wp_user_id' => null ), array( 'id' => $rid ) );
	set_transient( 'trp_invite_msg_' . get_current_user_id(), array( 'success', __( 'Sign-in unlinked. The WordPress user still exists (Users).', 'troop_press' ) ), 120 );
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}
add_action( 'admin_post_trp_invite_unlink', 'trp_invite_handle_unlink' );

/** Message after sending / unlinking. */
function trp_invite_notice() {
	$m = get_transient( 'trp_invite_msg_' . get_current_user_id() );
	if ( ! $m ) {
		return;
	}
	delete_transient( 'trp_invite_msg_' . get_current_user_id() );
	echo '<div class="notice notice-' . esc_attr( $m[0] ) . ' is-dismissible"><p>' . esc_html( $m[1] ) . '</p></div>';
}
add_action( 'admin_notices', 'trp_invite_notice' );

/**
 * Sign-in status for a roster person, with Invite / Unlink buttons for admins.
 *
 * @param array $person Roster row (id, wp_user_id).
 * @return string HTML.
 */
function trp_invite_status_html( $person ) {
	global $wpdb;
	$rid   = (int) $person['id'];
	$user  = ! empty( $person['wp_user_id'] ) ? get_userdata( (int) $person['wp_user_id'] ) : null;
	$admin = current_user_can( trp_admin_capability() );
	$out   = '';
	if ( $user ) {
		$out .= esc_html( $user->display_name . ' (' . $user->user_email . ')' );
		if ( $admin ) {
			$out .= ' <form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline" onsubmit="return confirm(\'' . esc_js( __( 'Unlink this sign-in from the roster? They lose TroopPress access.', 'troop_press' ) ) . '\');"><input type="hidden" name="action" value="trp_invite_unlink"><input type="hidden" name="roster_id" value="' . $rid . '">' . wp_nonce_field( 'trp_invite_unlink_' . $rid, '_wpnonce', true, false ) . '<button type="submit" class="button-link">' . esc_html__( 'Unlink', 'troop_press' ) . '</button></form>';
		}
		return $out;
	}
	$last = $wpdb->get_row( $wpdb->prepare( 'SELECT created_at, expires_at, used_at FROM ' . trp_invites_table() . ' WHERE roster_id = %d ORDER BY id DESC LIMIT 1', $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $last && ! $last['used_at'] ) {
		$open = $last['expires_at'] >= current_time( 'mysql', true );
		/* translators: %s: date */
		$out .= '<span class="trp-muted">' . esc_html( sprintf( $open ? __( 'Invited %s, not used yet', 'troop_press' ) : __( 'Invite of %s expired', 'troop_press' ), date_i18n( 'M j', strtotime( get_date_from_gmt( $last['created_at'] ) ) ) ) ) . '</span> ';
	} else {
		$out .= '<span class="trp-muted">' . esc_html__( 'No sign-in', 'troop_press' ) . '</span> ';
	}
	if ( $admin ) {
		$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="trp_invite_send"><input type="hidden" name="roster_id" value="' . $rid . '">' . wp_nonce_field( 'trp_invite_send_' . $rid, '_wpnonce', true, false ) . '<button type="submit" class="button button-small">' . esc_html( $last ? __( 'Send a new invite', 'troop_press' ) : __( 'Invite to TroopPress', 'troop_press' ) ) . '</button></form>';
	}
	return $out;
}
