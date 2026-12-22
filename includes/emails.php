<?php
/**
 * Notification emails (1.21.0): templates edited in Settings > Emails, sent
 * with trp_email_send(), and a log of every email sent (trp_email_log).
 *
 * To add a notification, add a template to trp_email_templates() (or the
 * trp_email_templates filter) and call trp_email_send() with its key and
 * the values for its {tags}. It then shows up in Settings > Emails.
 *
 * Emails are plain text. A blank subject or body in Settings means the
 * default wording.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ----- Log table ----- */

function trp_email_log_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_email_log';
}

/**
 * @param string $charset Charset/collation clause.
 */
function trp_create_email_tables( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_email_log_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  template varchar(40) NOT NULL,
  roster_id bigint(20) unsigned DEFAULT NULL,
  sent_to varchar(500) NOT NULL DEFAULT '',
  subject varchar(255) NOT NULL DEFAULT '',
  ok tinyint(1) NOT NULL DEFAULT 1,
  sent_by bigint(20) unsigned DEFAULT NULL,
  sent_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY roster_template (roster_id,template),
  KEY sent_at (sent_at)
) {$charset};"
	);
}

/* ----- Templates ----- */

/**
 * Every notification email.
 *
 * @return array[] key => label, description, to (who gets it), subject, body (defaults), tags (tag => meaning).
 */
function trp_email_templates() {
	$person = array(
		'first_name' => __( 'Their first name (or the name they go by)', 'troop_press' ),
		'name'       => __( 'Their full name', 'troop_press' ),
		'bsa_id'     => __( 'Their BSA member ID', 'troop_press' ),
		'unit'       => __( 'Your unit, e.g. Troop 55', 'troop_press' ),
		'sender'     => __( 'Name of the person sending it', 'troop_press' ),
	);
	$expiry = array(
		'expires'        => __( 'The date, e.g. March 31, 2027', 'troop_press' ),
		'expires_phrase' => __( '"expires on March 31, 2027" or "expired on March 1, 2027"', 'troop_press' ),
		'when'           => __( '"in 20 days", "expires today" or "expired 5 days ago"', 'troop_press' ),
	);
	return apply_filters(
		'trp_email_templates',
		array(
			'reg_youth' => array(
				'label'       => __( 'Registration expiring: scouts', 'troop_press' ),
				'description' => __( 'Sent from Roster > Expiring Members.', 'troop_press' ),
				// 'to'          => __( 'The scout and their parents (every email address on the scout\'s roster record).', 'troop_press' ),
				'to'          => __( 'The scout\'s unit email (forwards to the scout and parents). Scouts without one get it at every email address on their roster record.', 'troop_press' ),
				'subject'     => __( '{unit} registration renewal for {name}', 'troop_press' ),
				'body'        => __( "Hello,\n\nOur records show that {name}'s Scouting America registration with {unit} {expires_phrase} ({when}).\n\nTo keep {first_name} registered, please renew online at https://my.scouting.org. If you have questions, or {first_name} will not be continuing, just reply to this email and let us know.\n\nThank you,\n{sender}\n{unit}", 'troop_press' ),
				'tags'        => $person + $expiry + array( 'patrol' => __( 'Their patrol', 'troop_press' ) ),
			),
			'reg_adult' => array(
				'label'       => __( 'Registration expiring: adults', 'troop_press' ),
				'description' => __( 'Sent from Roster > Expiring Members.', 'troop_press' ),
				'to'          => __( 'The adult (the email addresses on their roster record).', 'troop_press' ),
				'subject'     => __( 'Your {unit} registration {expires_phrase}', 'troop_press' ),
				'body'        => __( "Hi {first_name},\n\nOur records show that your Scouting America registration with {unit} {expires_phrase} ({when}).\n\nPlease renew online at https://my.scouting.org so you can keep serving with the unit. If you have questions, or don't plan to renew, just reply to this email.\n\nThank you,\n{sender}\n{unit}", 'troop_press' ),
				'tags'        => $person + $expiry,
			),
			'ypt'       => array(
				'label'       => __( 'Safeguarding Youth Training expiring', 'troop_press' ),
				'description' => __( 'Sent from Roster > Expiring Members (adults).', 'troop_press' ),
				'to'          => __( 'The adult (the email addresses on their roster record).', 'troop_press' ),
				'subject'     => __( 'Safeguarding Youth Training due: {name}', 'troop_press' ),
				'body'        => __( "Hi {first_name},\n\nOur records show that your Safeguarding Youth Training {expires_phrase} ({when}). Current training is required to stay registered and to take part in {unit} activities.\n\nYou can take the training online at https://my.scouting.org (My Dashboard > My Training). Once you finish, please reply with your completion certificate or let us know.\n\nThank you,\n{sender}\n{unit}", 'troop_press' ),
				'tags'        => $person + $expiry,
			),
		)
	);
}

/**
 * Saved wording (blank = default), by template key.
 *
 * @return array key => array( subject, body )
 */
function trp_email_saved() {
	$saved = get_option( 'trp_email_templates', array() );
	return is_array( $saved ) ? $saved : array();
}

/**
 * A template's subject and body: the saved wording, else the default.
 *
 * @param string $key Template key.
 * @return array|null array( subject, body )
 */
function trp_email_template( $key ) {
	$all = trp_email_templates();
	if ( ! isset( $all[ $key ] ) ) {
		return null;
	}
	$saved = trp_email_saved();
	$out   = array();
	foreach ( array( 'subject', 'body' ) as $part ) {
		$out[ $part ] = isset( $saved[ $key ][ $part ] ) && '' !== trim( $saved[ $key ][ $part ] ) ? $saved[ $key ][ $part ] : $all[ $key ][ $part ];
	}
	return $out;
}

/**
 * Fill in {tags}. Unknown tags are left as they are, so a typo shows.
 *
 * @param string $text Text.
 * @param array  $vars tag => value.
 * @return string
 */
function trp_email_fill( $text, $vars ) {
	return preg_replace_callback(
		'/\{([a-z_]+)\}/',
		function ( $m ) use ( $vars ) {
			return array_key_exists( $m[1], $vars ) ? (string) $vars[ $m[1] ] : $m[0];
		},
		(string) $text
	);
}

/**
 * Values every email can use.
 *
 * @return array
 */
function trp_email_common_vars() {
	$user = wp_get_current_user();
	return array(
		'unit'   => trp_unit_name(),
		'site'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		'sender' => $user && $user->exists() ? $user->display_name : trp_unit_name(),
	);
}

/**
 * The email as it would be sent.
 *
 * @param string     $key      Template key.
 * @param array      $vars     tag => value (common values are added).
 * @param array|null $template array( subject, body ) to use instead of the saved one (Settings test).
 * @return array array( subject, body )
 */
function trp_email_render( $key, $vars, $template = null ) {
	$t    = $template ? $template : trp_email_template( $key );
	$vars = $vars + trp_email_common_vars();
	return array(
		'subject' => wp_strip_all_tags( trp_email_fill( $t['subject'], $vars ) ),
		'body'    => trp_email_fill( $t['body'], $vars ),
	);
}

/**
 * Headers: From name (Settings > Emails) and Reply-To (the setting, else the person sending).
 *
 * @return string[]
 */
function trp_email_headers( $opts = array() ) {
	$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
	// $reply   = trim( (string) trp_get_setting( 'email_reply_to' ) );
	// $user    = wp_get_current_user();
	// if ( '' === $reply && $user && $user->exists() && is_email( $user->user_email ) ) {
	// 	$reply = $user->display_name . ' <' . $user->user_email . '>';
	// }
	// Reply-To and Cc can be set for one send (Expiring Members page, 0.4.24).
	$reply = isset( $opts['reply_to'] ) && '' !== $opts['reply_to'] ? $opts['reply_to'] : trp_email_default_reply_to();
	if ( '' !== $reply ) {
		$headers[] = 'Reply-To: ' . $reply;
	}
	foreach ( isset( $opts['cc'] ) ? (array) $opts['cc'] : array() as $cc ) {
		if ( is_email( $cc ) ) {
			$headers[] = 'Cc: ' . $cc;
		}
	}
	// return $headers;
	return apply_filters( 'trp_email_headers', $headers ); // e.g. the Join page replies to its contact (includes/join.php).
}

/**
 * The usual Reply-To: the setting, else the person sending.
 *
 * @return string "Name <email>", an email, or ''.
 */
function trp_email_default_reply_to() {
	$reply = trim( (string) trp_get_setting( 'email_reply_to' ) );
	$user  = wp_get_current_user();
	if ( '' === $reply && $user && $user->exists() && is_email( $user->user_email ) ) {
		$reply = $user->display_name . ' <' . $user->user_email . '>';
	}
	return $reply;
}

/**
 * Clean a typed Reply-To: "Name <email>" or a bare email. One line only, so
 * nothing can be slipped into the headers.
 *
 * @param string $text Typed value.
 * @return string Cleaned value, '' if blank, false if not a valid address.
 */
function trp_email_clean_address( $text ) {
	$text = trim( preg_replace( '/[\r\n\t]+/', ' ', (string) $text ) );
	if ( '' === $text ) {
		return '';
	}
	if ( preg_match( '/^(.*?)\s*<([^<>]+)>$/', $text, $m ) ) {
		$name  = trim( str_replace( array( '"', '<', '>', ',' ), '', sanitize_text_field( $m[1] ) ) );
		$email = sanitize_email( $m[2] );
		if ( ! is_email( $email ) ) {
			return false;
		}
		return '' !== $name ? $name . ' <' . $email . '>' : $email;
	}
	$email = sanitize_email( $text );
	return is_email( $email ) && strtolower( $email ) === strtolower( $text ) ? $email : false;
}

/**
 * The From name for TroopPress emails (the address stays the site's own, so
 * mail is not marked as spam).
 *
 * @return string
 */
function trp_email_from_name() {
	$name = trim( (string) trp_get_setting( 'email_from_name' ) );
	return '' !== $name ? $name : ( '' !== trp_unit_name() ? trp_unit_name() : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
}

/**
 * Send a notification and log it.
 *
 * @param string     $key       Template key.
 * @param string[]   $to        Addresses (sent as one email).
 * @param array      $vars      tag => value.
 * @param int        $roster_id Who it is about (for the log), 0 if no one.
 * @param array|null $template  Wording to use instead of the saved one.
 * @param array      $opts      For this send only: from_name, reply_to, cc (emails).
 * @return bool Sent.
 */
function trp_email_send( $key, $to, $vars, $roster_id = 0, $template = null, $opts = array() ) {
	global $wpdb;
	$to = array_values( array_unique( array_filter( array_map( 'trim', (array) $to ), 'is_email' ) ) );
	if ( ! $to ) {
		return false;
	}
	$mail = trp_email_render( $key, $vars, $template );
	// $from_name = function () {
	// 	return trp_email_from_name();
	// };
	$name      = isset( $opts['from_name'] ) ? trim( preg_replace( '/[\r\n\t<>"]+/', ' ', (string) $opts['from_name'] ) ) : '';
	$from_name = function () use ( $name ) {
		return '' !== $name ? $name : trp_email_from_name();
	};
	// A copy to someone already on the To line is left off.
	$cc = array_values( array_diff( array_map( 'strtolower', isset( $opts['cc'] ) ? (array) $opts['cc'] : array() ), array_map( 'strtolower', $to ) ) );
	add_filter( 'wp_mail_from_name', $from_name );
	// $ok = wp_mail( $to, $mail['subject'], $mail['body'], trp_email_headers() );
	$ok = wp_mail( $to, $mail['subject'], $mail['body'], trp_email_headers( array( 'cc' => $cc ) + $opts ) );
	remove_filter( 'wp_mail_from_name', $from_name );
	$wpdb->insert(
		trp_email_log_table(),
		array(
			'template'  => mb_substr( $key, 0, 40 ),
			'roster_id' => $roster_id ? (int) $roster_id : null,
			// 'sent_to'   => mb_substr( implode( ', ', $to ), 0, 500 ),
			'sent_to'   => mb_substr( implode( ', ', $to ) . ( $cc ? ' (cc ' . implode( ', ', $cc ) . ')' : '' ), 0, 500 ),
			'subject'   => mb_substr( $mail['subject'], 0, 255 ),
			'ok'        => $ok ? 1 : 0,
			'sent_by'   => get_current_user_id() ? get_current_user_id() : null,
			'sent_at'   => current_time( 'mysql', true ),
		)
	);
	return (bool) $ok;
}

/**
 * Last successful email of some templates to each person.
 *
 * @param int[]    $ids       Roster IDs.
 * @param string[] $templates Template keys.
 * @return array roster ID => log row (sent_at GMT, sent_by)
 */
function trp_email_last_sent( $ids, $templates ) {
	global $wpdb;
	$ids = array_filter( array_map( 'intval', (array) $ids ) );
	if ( ! $ids || ! $templates ) {
		return array();
	}
	$in  = "'" . implode( "','", array_map( 'esc_sql', $templates ) ) . "'";
	$out = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- integer IDs, escaped keys.
	foreach ( $wpdb->get_results( 'SELECT roster_id, sent_at, sent_by, template FROM ' . trp_email_log_table() . " WHERE ok = 1 AND template IN ({$in}) AND roster_id IN (" . implode( ',', $ids ) . ') ORDER BY sent_at', ARRAY_A ) as $r ) {
		$out[ (int) $r['roster_id'] ] = $r; // Later rows replace earlier: the latest wins.
	}
	return $out;
}
