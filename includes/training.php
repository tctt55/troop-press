<?php
/**
 * Training (0.4.43, DB 1.40.0): courses and who has taken them, for adults
 * and youth, keyed by BSA ID like ranks.
 *
 *   trp_training_courses  One row per course code: name (from the latest
 *                         import), whether it expires, and how it shows on
 *                         campout pages (campout flag, icon, short label).
 *   trp_training          One row per course a person has taken. A renewal
 *                         (same course, a later expiry) is a new row, so
 *                         expired training stays as history. Rows entered by
 *                         hand have source 'manual'; imports never change them.
 *
 * Safeguarding Youth (YPT) lives here too (course Y01): the Roster Report and
 * the training report both add to it, and the latest expiry is current. The
 * old roster columns ypt_status / ypt_expires are no longer read or written.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * @param string $name courses|people.
 * @return string
 */
function trp_tr_table( $name = 'people' ) {
	global $wpdb;
	return $wpdb->prefix . ( 'courses' === $name ? 'trp_training_courses' : 'trp_training' );
}

/**
 * Create the tables (called from trp_create_tables()).
 *
 * @param string $charset Charset/collation clause.
 */
function trp_create_training_tables( $charset ) {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		'CREATE TABLE ' . trp_tr_table( 'courses' ) . " (
  code varchar(30) NOT NULL,
  name varchar(200) NOT NULL DEFAULT '',
  expires tinyint(1) NOT NULL DEFAULT 0,
  campout tinyint(1) NOT NULL DEFAULT 0,
  icon varchar(20) DEFAULT NULL,
  label varchar(60) DEFAULT NULL,
  is_bsa tinyint(1) NOT NULL DEFAULT 1,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (code),
  KEY campout (campout)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_tr_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  bsa_id int(11) NOT NULL,
  code varchar(30) NOT NULL,
  completed_on date DEFAULT NULL,
  expires_on date DEFAULT NULL,
  source varchar(20) NOT NULL DEFAULT 'training',
  certificate_url varchar(255) DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY bsa_code (bsa_id,code),
  KEY code (code)
) {$charset};"
	);
}

/* ----- Courses ----- */

/**
 * All courses, code => row (cached for the request).
 *
 * @param bool $fresh Read again.
 * @return array[]
 */
function trp_tr_courses( $fresh = false ) {
	global $wpdb;
	static $all = null;
	if ( null === $all || $fresh ) {
		$all = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . trp_tr_table( 'courses' ) . ' ORDER BY code', ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$all[ $r['code'] ] = $r;
		}
		uksort( $all, 'strnatcasecmp' );
	}
	return $all;
}

/**
 * Add a course, or update its name (and note that it expires). Campout
 * settings are never changed here.
 *
 * @param string $code    Code.
 * @param string $name    Name.
 * @param bool   $expires Seen with an expiry date.
 * @param bool   $is_bsa  A BSA course (false for ones added by hand, e.g. Red Cross CPR).
 */
function trp_tr_save_course( $code, $name, $expires = false, $is_bsa = true ) {
	global $wpdb;
	$code = trp_tr_clean_code( $code );
	if ( '' === $code ) {
		return;
	}
	$name = mb_substr( trim( preg_replace( '/\s+/', ' ', (string) $name ) ), 0, 200 );
	$have = trp_tr_courses()[ $code ] ?? null;
	$now  = current_time( 'mysql', true );
	if ( ! $have ) {
		$wpdb->insert(
			trp_tr_table( 'courses' ),
			array(
				'code'       => $code,
				'name'       => $name,
				'expires'    => $expires ? 1 : 0,
				'is_bsa'     => $is_bsa ? 1 : 0,
				'updated_at' => $now,
			)
		);
	} elseif ( ( '' !== $name && $name !== $have['name'] ) || ( $expires && ! (int) $have['expires'] ) ) {
		$wpdb->update(
			trp_tr_table( 'courses' ),
			array(
				'name'       => '' !== $name ? $name : $have['name'],
				'expires'    => $expires ? 1 : (int) $have['expires'],
				'updated_at' => $now,
			),
			array( 'code' => $code )
		);
	}
	trp_tr_courses( true );
}

/** A course code as stored: upper case, letters, digits, _ and -. */
function trp_tr_clean_code( $code ) {
	return mb_substr( preg_replace( '/[^A-Z0-9_\-]/', '', strtoupper( (string) $code ) ), 0, 30 );
}

/** A course's name for display: "SCO_800 Hazardous Weather Training". */
function trp_tr_course_name( $code ) {
	$c = trp_tr_courses()[ $code ] ?? null;
	return $c && '' !== $c['name'] ? $c['name'] : $code;
}

/* ----- People's training ----- */

/**
 * Record a course for someone, unless the same one (same course, same expiry)
 * is already there. A completion date fills in a blank one.
 *
 * @param int         $bsa       BSA ID.
 * @param string      $code      Course.
 * @param string|null $expires   Y-m-d or null (doesn't expire).
 * @param string|null $completed Y-m-d or null.
 * @param string      $source    training|msr|manual.
 * @param string|null $cert      Certificate link.
 * @return string added|same|filled|error
 */
function trp_tr_add( $bsa, $code, $expires = null, $completed = null, $source = 'training', $cert = null ) {
	global $wpdb;
	$bsa  = (int) $bsa;
	$code = trp_tr_clean_code( $code );
	if ( $bsa < 1 || '' === $code ) {
		return 'error';
	}
	$t = trp_tr_table();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$row = $expires
		? $wpdb->get_row( $wpdb->prepare( "SELECT id, completed_on FROM {$t} WHERE bsa_id = %d AND code = %s AND expires_on = %s LIMIT 1", $bsa, $code, $expires ), ARRAY_A )
		: $wpdb->get_row( $wpdb->prepare( "SELECT id, completed_on FROM {$t} WHERE bsa_id = %d AND code = %s AND expires_on IS NULL LIMIT 1", $bsa, $code ), ARRAY_A );
	// phpcs:enable
	$now = current_time( 'mysql', true );
	if ( $row ) {
		if ( $completed && ! $row['completed_on'] ) {
			$wpdb->update( $t, array( 'completed_on' => $completed, 'updated_at' => $now ), array( 'id' => (int) $row['id'] ) );
			return 'filled';
		}
		return 'same';
	}
	$ok = $wpdb->insert(
		$t,
		array(
			'bsa_id'          => $bsa,
			'code'            => $code,
			'completed_on'    => $completed ? $completed : null,
			'expires_on'      => $expires ? $expires : null,
			'source'          => mb_substr( $source, 0, 20 ),
			'certificate_url' => $cert ? mb_substr( $cert, 0, 255 ) : null,
			'created_at'      => $now,
			'updated_at'      => $now,
		)
	);
	return $ok ? 'added' : 'error';
}

/**
 * Someone's training, with course details, for the profile: courses that
 * expire first (current ones by soonest expiry, then expired), then the rest
 * by code.
 *
 * @param int $bsa BSA ID.
 * @return array { expiring: rows, other: rows }; each row has name, expires (course), current, latest
 */
function trp_tr_for_person( $bsa ) {
	global $wpdb;
	$out = array(
		'expiring' => array(),
		'other'    => array(),
	);
	if ( ! $bsa ) {
		return $out;
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT t.*, c.name, c.expires AS course_expires, c.icon, c.campout FROM ' . trp_tr_table() . ' t LEFT JOIN ' . trp_tr_table( 'courses' ) . ' c ON c.code = t.code WHERE t.bsa_id = %d', $bsa ), ARRAY_A );
	$today  = current_time( 'Y-m-d' );
	$latest = array();
	foreach ( $rows as $r ) {
		if ( $r['expires_on'] && ( ! isset( $latest[ $r['code'] ] ) || $r['expires_on'] > $latest[ $r['code'] ] ) ) {
			$latest[ $r['code'] ] = $r['expires_on'];
		}
	}
	foreach ( $rows as $r ) {
		$r['name']    = (string) ( $r['name'] ?? '' ) !== '' ? $r['name'] : $r['code'];
		$r['current'] = ! $r['expires_on'] || $r['expires_on'] >= $today;
		$r['latest']  = ! $r['expires_on'] || $latest[ $r['code'] ] === $r['expires_on']; // False for an older, renewed one.
		$out[ $r['expires_on'] || (int) $r['course_expires'] ? 'expiring' : 'other' ][] = $r;
	}
	usort(
		$out['expiring'],
		function ( $a, $b ) {
			if ( $a['current'] !== $b['current'] ) {
				return $a['current'] ? -1 : 1;
			}
			$x = (string) $a['expires_on'];
			$y = (string) $b['expires_on'];
			return $a['current'] ? strcmp( $x, $y ) : strcmp( $y, $x ); // Current: soonest first. Expired: latest first.
		}
	);
	usort(
		$out['other'],
		function ( $a, $b ) {
			return strnatcasecmp( $a['code'], $b['code'] );
		}
	);
	return $out;
}

/* ----- Safeguarding Youth ----- */

/** Course codes that are Safeguarding Youth certification (their expiry is the YPT date). */
function trp_ypt_codes() {
	return (array) apply_filters( 'trp_ypt_codes', array( 'Y01' ) );
}

/**
 * The latest YPT expiry for a BSA ID.
 *
 * @param int $bsa BSA ID.
 * @return string|null Y-m-d.
 */
function trp_ypt_expires( $bsa ) {
	global $wpdb;
	if ( ! $bsa ) {
		return null;
	}
	$in = "'" . implode( "','", array_map( 'esc_sql', trp_ypt_codes() ) ) . "'";
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$d = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(expires_on) FROM ' . trp_tr_table() . " WHERE bsa_id = %d AND code IN ({$in})", $bsa ) );
	return $d ? $d : null;
}

/**
 * SQL for a derived table of the latest YPT expiry by BSA ID, to LEFT JOIN on bsa_id.
 *
 * @return string "(SELECT bsa_id, MAX(expires_on) AS ypt_expires FROM … GROUP BY bsa_id)"
 */
function trp_ypt_sql() {
	$in = "'" . implode( "','", array_map( 'esc_sql', trp_ypt_codes() ) ) . "'";
	return '(SELECT bsa_id, MAX(expires_on) AS ypt_expires FROM ' . trp_tr_table() . " WHERE code IN ({$in}) GROUP BY bsa_id)";
}

/**
 * "Current", "Expires soon" (within 90 days) or "Expired".
 *
 * @param string|null $expires Y-m-d.
 * @return string
 */
function trp_ypt_status( $expires ) {
	if ( ! $expires ) {
		return '';
	}
	$today = current_time( 'Y-m-d' );
	if ( $expires < $today ) {
		return __( 'Expired', 'troop_press' );
	}
	return $expires <= gmdate( 'Y-m-d', strtotime( $today . ' +90 days' ) ) ? __( 'Expires soon', 'troop_press' ) : __( 'Current', 'troop_press' );
}

/* ----- Campout icons ----- */

/**
 * The icons a course can show with, key => [label, svg inner markup].
 *
 * @return array[]
 */
function trp_tr_icons() {
	return apply_filters(
		'trp_training_icons',
		array(
			'lightning' => array( __( 'Lightning', 'troop_press' ), '<path d="M13 2 4 14h7l-1 8 9-12h-7z" fill="currentColor" stroke="none"/>' ),
			'canoe'     => array( __( 'Canoe', 'troop_press' ), '<path d="M2 13c4 4 16 4 20 0"/><path d="M16 3 9 19"/><path d="M8 17l2 3"/>' ),
			'swimmer'   => array( __( 'Swimmer', 'troop_press' ), '<circle cx="17" cy="6" r="2"/><path d="M4 13l5-4 4 3 3-2"/><path d="M2 18c2 1.5 4 1.5 6 0s4-1.5 6 0 4 1.5 6 0"/>' ),
			'climb'     => array( __( 'Climbing', 'troop_press' ), '<path d="M2 20 9 7l4 6 3-4 6 11z"/>' ),
			'firstaid'  => array( __( 'First aid', 'troop_press' ), '<rect x="3" y="5" width="18" height="15" rx="2"/><path d="M12 9v7M8.5 12.5h7"/>' ),
			'shield'    => array( __( 'Shield', 'troop_press' ), '<path d="M12 2 4 5v6c0 5 3.5 9 8 11 4.5-2 8-6 8-11V5z"/>' ),
			'target'    => array( __( 'Target', 'troop_press' ), '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1" fill="currentColor"/>' ),
			'tent'      => array( __( 'Tent', 'troop_press' ), '<path d="M3 20 12 4l9 16z"/><path d="M12 12l-3 8M12 12l3 8"/>' ),
			'star'      => array( __( 'Star', 'troop_press' ), '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>' ),
		)
	);
}

/**
 * An icon as inline SVG with a hover label.
 *
 * @param string $key   Icon.
 * @param string $label Text for hover and screen readers.
 * @return string HTML.
 */
function trp_tr_icon( $key, $label ) {
	$icons = trp_tr_icons();
	if ( ! isset( $icons[ $key ] ) ) {
		return '';
	}
	return '<span class="trp-tr-ico is-' . esc_attr( $key ) . '" title="' . esc_attr( $label ) . '" role="img" aria-label="' . esc_attr( $label ) . '"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[ $key ][1] . '</svg></span>';
}

/**
 * The campout icons, in the order they show: icon => label. Courses that
 * share an icon count as one (e.g. two codes for the same course).
 *
 * @return array icon => [ label, codes[] ]
 */
function trp_tr_campout_icons() {
	$out = array();
	foreach ( trp_tr_courses() as $code => $c ) {
		if ( ! (int) $c['campout'] || ! $c['icon'] || ! isset( trp_tr_icons()[ $c['icon'] ] ) ) {
			continue;
		}
		if ( ! isset( $out[ $c['icon'] ] ) ) {
			$out[ $c['icon'] ] = array( '' !== (string) $c['label'] ? $c['label'] : $c['name'], array() );
		}
		$out[ $c['icon'] ][1][] = $code;
	}
	return $out;
}

/**
 * Who is current on the campout courses through a date.
 *
 * @param int[]  $bsa_ids BSA IDs.
 * @param string $through Y-m-d (the event's last day): current means it doesn't expire before then.
 * @return array bsa_id => icon => true
 */
function trp_tr_campout_badges( $bsa_ids, $through ) {
	global $wpdb;
	$icons = trp_tr_campout_icons();
	$ids   = array_filter( array_map( 'intval', $bsa_ids ) );
	if ( ! $icons || ! $ids ) {
		return array();
	}
	$code_icon = array();
	foreach ( $icons as $icon => $i ) {
		foreach ( $i[1] as $code ) {
			$code_icon[ $code ] = $icon;
		}
	}
	$in    = "'" . implode( "','", array_map( 'esc_sql', array_keys( $code_icon ) ) ) . "'";
	$out   = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT bsa_id, code FROM ' . trp_tr_table() . ' WHERE bsa_id IN (' . implode( ',', $ids ) . ") AND code IN ({$in}) AND ( expires_on IS NULL OR expires_on >= %s )", $through ), ARRAY_A );
	foreach ( (array) $rows as $r ) {
		$out[ (int) $r['bsa_id'] ][ $code_icon[ $r['code'] ] ] = true;
	}
	return $out;
}

/* ----- Settings > Training ----- */

/**
 * Save the campout settings posted from Settings > Training (the Settings
 * form saves through options.php, which checks its nonce and the user's
 * permission before sanitizing; this runs then).
 *
 * @param mixed $value trp_settings, unchanged.
 * @return mixed
 */
function trp_tr_save_settings( $value ) {
	global $wpdb;
	static $done = false;
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php checked the settings nonce.
	if ( $done || empty( $_POST['trp_training_courses'] ) || ! is_array( $_POST['trp_training_courses'] ) || ! current_user_can( trp_admin_capability() ) ) {
		return $value;
	}
	$done   = true;
	$icons  = trp_tr_icons();
	$posted = wp_unslash( $_POST['trp_training_courses'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
	foreach ( trp_tr_courses() as $code => $c ) {
		if ( ! isset( $posted[ $code ] ) || ! is_array( $posted[ $code ] ) ) {
			continue;
		}
		$p    = $posted[ $code ];
		$icon = isset( $p['icon'] ) ? sanitize_key( $p['icon'] ) : '';
		$new  = array(
			'campout' => empty( $p['campout'] ) ? 0 : 1,
			'icon'    => isset( $icons[ $icon ] ) ? $icon : null,
			'label'   => isset( $p['label'] ) && '' !== trim( $p['label'] ) ? mb_substr( sanitize_text_field( $p['label'] ), 0, 60 ) : null,
		);
		if ( (int) $c['campout'] !== $new['campout'] || (string) $c['icon'] !== (string) $new['icon'] || (string) $c['label'] !== (string) $new['label'] ) {
			$wpdb->update( trp_tr_table( 'courses' ), $new + array( 'updated_at' => current_time( 'mysql', true ) ), array( 'code' => $code ) );
		}
	}
	trp_tr_courses( true );
	return $value;
}
add_filter( 'sanitize_option_trp_settings', 'trp_tr_save_settings', 5 );

/* ----- Upgrade ----- */

/**
 * 1.40.0: suggested campout courses, and YPT dates from the roster become
 * Y01 training rows (for people with a BSA ID).
 *
 * @return int YPT rows added.
 */
function trp_tr_upgrade() {
	global $wpdb;
	$seed = array(
		// code => name, expires, campout, icon, label.
		'Y01'     => array( 'Safeguarding Youth Training Certification', 1, 0, 'shield', __( 'Safeguarding Youth', 'troop_press' ) ),
		'SCO_800' => array( 'Hazardous Weather Training', 1, 1, 'lightning', __( 'Hazardous Weather', 'troop_press' ) ),
		'SCO_801' => array( 'Safe Swim Defense', 1, 1, 'swimmer', __( 'Safe Swim Defense', 'troop_press' ) ),
		'SCO_802' => array( 'Safety Afloat', 1, 1, 'canoe', __( 'Safety Afloat', 'troop_press' ) ),
		'SCO_804' => array( 'Climb On Safely', 1, 0, 'climb', __( 'Climb On Safely', 'troop_press' ) ),
		'SCO_822' => array( 'Range Safety', 1, 0, 'target', __( 'Range Safety', 'troop_press' ) ),
		'N02'     => array( 'Wilderness First Aid', 1, 0, 'firstaid', __( 'Wilderness First Aid', 'troop_press' ) ),
	);
	$have = trp_tr_courses( true );
	foreach ( $seed as $code => $s ) {
		if ( isset( $have[ $code ] ) ) {
			continue;
		}
		$wpdb->insert(
			trp_tr_table( 'courses' ),
			array(
				'code'       => $code,
				'name'       => $s[0],
				'expires'    => $s[1],
				'campout'    => $s[2],
				'icon'       => $s[3],
				'label'      => $s[4],
				'is_bsa'     => 1,
				'updated_at' => current_time( 'mysql', true ),
			)
		);
	}
	trp_tr_courses( true );
	$added = 0;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( (array) $wpdb->get_results( "SELECT bsa_id, ypt_expires FROM {$wpdb->prefix}trp_roster WHERE bsa_id > 0 AND ypt_expires IS NOT NULL AND ypt_expires <> '0000-00-00'", ARRAY_A ) as $r ) {
		if ( 'added' === trp_tr_add( (int) $r['bsa_id'], 'Y01', $r['ypt_expires'], null, 'msr' ) ) {
			++$added;
		}
	}
	return $added;
}
