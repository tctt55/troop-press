<?php
/**
 * Troop meeting planner (1.29.0): plans for each troop meeting, built from
 * modules (Opening, Game, Closing, ...), on a page of the website
 * ([trp_meeting_planner], modules/planner/planner.php), not in wp-admin.
 *
 * Who can do what:
 *   - Anyone signed in sees the plans.
 *   - Editing: the "Meeting planner" permission at Edit (signed in), or a
 *     planner link. Planner links are personal links for the SPL and ASPLs
 *     (no WordPress sign-in): emailed to their unit address, working only
 *     while they hold one of those positions. Opening one sets a cookie on
 *     that device. Each change records which link or user made it.
 *   - Sending and turning off planner links, the module library and the
 *     planner's settings: signed in with the Meeting planner permission at Edit.
 *
 * Meeting dates come from the troop Google Calendar (the Join page's
 * calendar address): events whose title has the "meeting" word. A plan is
 * stored by its date; nothing from Google is copied.
 *
 * Tables:
 *   trp_mtg_modules   Module library. Removing one hides it (is_active = 0),
 *                     so plans that used it keep its name and colour.
 *   trp_mtg_meetings  One row per planned meeting date: theme, status.
 *   trp_mtg_items     A meeting's blocks, in order: module, minutes, details, run by.
 *   trp_mtg_links     Planner links (token hashes only).
 *   trp_mtg_log       Who saved what, when.
 *
 * "Run by" is stored as a reference: run_kind position | person | text,
 * with run_id (a position or roster person) or run_text (e.g. Guest).
 * In the page it travels as one value: p:ID, r:ID or t:Text.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TRP_PLANNER_COOKIE', 'trp_planner' );
define( 'TRP_PLANNER_COOKIE_DAYS', 180 );

/**
 * @param string $name modules | meetings | items | links | log.
 * @return string
 */
function trp_planner_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'trp_mtg_' . $name;
}

/**
 * Create the planner tables, and the starting modules if there are none.
 *
 * @param string $charset Charset/collation clause.
 */
function trp_create_planner_tables( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_planner_table( 'modules' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(80) NOT NULL,
  color varchar(7) NOT NULL DEFAULT '#996633',
  minutes smallint(5) unsigned NOT NULL DEFAULT 10,
  details text,
  run_kind varchar(10) NOT NULL DEFAULT '',
  run_id bigint(20) unsigned DEFAULT NULL,
  run_text varchar(80) DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_planner_table( 'meetings' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  meet_date date NOT NULL,
  theme varchar(150) NOT NULL DEFAULT '',
  status varchar(10) NOT NULL DEFAULT 'draft',
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY meet_date (meet_date)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_planner_table( 'items' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  meeting_id bigint(20) unsigned NOT NULL,
  module_id bigint(20) unsigned NOT NULL,
  minutes smallint(5) unsigned NOT NULL DEFAULT 5,
  details text,
  run_kind varchar(10) NOT NULL DEFAULT '',
  run_id bigint(20) unsigned DEFAULT NULL,
  run_text varchar(80) DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY meeting_id (meeting_id)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_planner_table( 'links' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  roster_id bigint(20) unsigned NOT NULL,
  token_hash char(64) NOT NULL,
  sent_to varchar(190) NOT NULL DEFAULT '',
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  last_used_at datetime DEFAULT NULL,
  revoked_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY roster_id (roster_id)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_planner_table( 'log' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  meeting_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(20) NOT NULL DEFAULT 'save',
  user_id bigint(20) unsigned DEFAULT NULL,
  link_id bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY meeting_id (meeting_id)
) {$charset};"
	);
	trp_planner_seed_modules();
}

/** The starting modules (only when the library is empty). FCT is planned elsewhere. */
function trp_planner_seed_modules() {
	global $wpdb;
	$table = trp_planner_table( 'modules' );
	if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return;
	}
	$pos  = function ( $like ) use ( $wpdb ) {
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_positions WHERE title LIKE %s AND is_active = 1 ORDER BY ( parent_id IS NULL OR parent_id = 0 ) DESC, sort_order LIMIT 1", $like ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	};
	$spl  = $pos( 'Senior Patrol Leader' );
	$pl   = $pos( 'Patrol Leader' );
	$sm   = $pos( 'Scoutmaster' );
	$inst = $pos( 'Instructor' );
	$rows = array(
		array( 'Opening', '#e22658', 5, 'Flag presentation · Oath and Law · Uniform inspection', $spl ? 'p:' . $spl : 't:Senior Patrol Leader' ),
		array( 'Color Guard', '#7a5229', 5, 'Present the colors; retire them at Closing', 't:Color Guard' ),
		array( 'Presentation', '#2b5c8a', 15, 'Skill demo for the whole troop', $inst ? 'p:' . $inst : 't:Instructor' ),
		array( 'Speaker', '#6b4c9a', 15, 'Guest speaker: name and topic', 't:Guest' ),
		array( 'Breakout', '#1f7a7a', 15, 'Patrol meetings', $pl ? 'p:' . $pl : 't:Patrol Leaders' ),
		array( 'Game', '#c8642c', 10, 'Inter-patrol game or challenge', $pl ? 'p:' . $pl : 't:Patrol Leaders' ),
		array( 'Scoutmaster’s Minute', '#5a6670', 5, 'A short thought to end on', $sm ? 'p:' . $sm : 't:Scoutmaster' ),
		array( 'Closing', '#132E24', 5, 'Announcements · Retire the colors', $spl ? 'p:' . $spl : 't:Senior Patrol Leader' ),
	);
	foreach ( $rows as $n => $r ) {
		$run = trp_planner_run_decode( $r[4] );
		$wpdb->insert(
			$table,
			array(
				'name'       => $r[0],
				'color'      => $r[1],
				'minutes'    => $r[2],
				'details'    => $r[3],
				'run_kind'   => $run['kind'],
				'run_id'     => $run['id'],
				'run_text'   => $run['text'],
				'sort_order' => $n,
				'is_active'  => 1,
				'created_at' => current_time( 'mysql', true ),
			)
		);
	}
}

/** Permissions area. */
function trp_planner_register_area() {
	trp_register_access_area( 'meetings', __( 'Meeting planner', 'troop_press' ), __( 'Plan troop meetings on the website ([trp_meeting_planner]), edit modules, send planner links. Anyone signed in can view the plans.', 'troop_press' ), 85 );
}
add_action( 'init', 'trp_planner_register_area', 1 );

/* ----- Settings ----- */

/** @return array */
function trp_planner_defaults() {
	return array(
		'title_word'     => 'Troop Meeting', // Google events with this in the title are meetings.
		'weekday'        => 2,               // Without Google: every Tuesday (0 = Sunday).
		'start'          => '19:00',
		'minutes'        => 60,
		'weeks'          => 8,               // How far ahead meetings are listed.
		'link_positions' => array(),         // Positions that get planner links; none chosen: titles with "Senior Patrol Leader".
	);
}

/** @return array */
function trp_planner_settings() {
	$saved = get_option( 'trp_planner', array() );
	return array_merge( trp_planner_defaults(), is_array( $saved ) ? $saved : array() );
}

/**
 * Clean posted settings.
 *
 * @param array $in Posted.
 * @return array
 */
function trp_planner_clean_settings( $in ) {
	$d   = trp_planner_defaults();
	$out = array(
		'title_word'     => mb_substr( sanitize_text_field( isset( $in['title_word'] ) ? (string) $in['title_word'] : $d['title_word'] ), 0, 60 ),
		'weekday'        => isset( $in['weekday'] ) ? max( 0, min( 6, (int) $in['weekday'] ) ) : $d['weekday'],
		'start'          => isset( $in['start'] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $in['start'] ) ? (string) $in['start'] : $d['start'],
		'minutes'        => isset( $in['minutes'] ) ? max( 15, min( 240, (int) $in['minutes'] ) ) : $d['minutes'],
		'weeks'          => isset( $in['weeks'] ) ? max( 1, min( 26, (int) $in['weeks'] ) ) : $d['weeks'],
		'link_positions' => array_values( array_filter( array_map( 'absint', isset( $in['link_positions'] ) ? (array) $in['link_positions'] : array() ) ) ),
	);
	return $out;
}

/* ----- Run by ----- */

/**
 * "p:12" / "r:34" / "t:Guest" as a reference to store. Unknown positions or
 * people, or empty text, give an empty reference.
 *
 * @param string $value Value from the page.
 * @return array kind, id, text
 */
function trp_planner_run_decode( $value ) {
	global $wpdb;
	$none  = array(
		'kind' => '',
		'id'   => null,
		'text' => null,
	);
	$value = trim( (string) $value );
	if ( preg_match( '/^([pr]):(\d+)$/', $value, $m ) ) {
		$id    = (int) $m[2];
		$table = 'p' === $m[1] ? $wpdb->prefix . 'trp_positions' : $wpdb->prefix . 'trp_roster';
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d", $id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return $none;
		}
		return array(
			'kind' => 'p' === $m[1] ? 'position' : 'person',
			'id'   => $id,
			'text' => null,
		);
	}
	if ( 0 === strpos( $value, 't:' ) ) {
		$text = mb_substr( sanitize_text_field( substr( $value, 2 ) ), 0, 80 );
		if ( '' !== $text ) {
			return array(
				'kind' => 'text',
				'id'   => null,
				'text' => $text,
			);
		}
	}
	return $none;
}

/**
 * A stored reference as the page's value.
 *
 * @param array $row run_kind, run_id, run_text.
 * @return string
 */
function trp_planner_run_encode( $row ) {
	switch ( isset( $row['run_kind'] ) ? $row['run_kind'] : '' ) {
		case 'position':
			return 'p:' . (int) $row['run_id'];
		case 'person':
			return 'r:' . (int) $row['run_id'];
		case 'text':
			return 't:' . $row['run_text'];
	}
	return '';
}

/**
 * "Alex R." from a roster row.
 *
 * @param array $p first_name, last_name, goes_by.
 * @return string
 */
function trp_planner_short_name( $p ) {
	$first = ! empty( $p['goes_by'] ) ? $p['goes_by'] : $p['first_name'];
	$last  = trim( (string) $p['last_name'] );
	return trim( $first . ( '' !== $last ? ' ' . mb_substr( $last, 0, 1 ) . '.' : '' ) );
}

/**
 * The page's label for any reference (also people no longer in a position).
 *
 * @param array $row run_kind, run_id, run_text.
 * @return string
 */
function trp_planner_run_label( $row ) {
	global $wpdb;
	static $memo = array();
	$key = trp_planner_run_encode( $row );
	if ( '' === $key ) {
		return '';
	}
	if ( isset( $memo[ $key ] ) ) {
		return $memo[ $key ];
	}
	$label = '';
	if ( 'text' === $row['run_kind'] ) {
		$label = (string) $row['run_text'];
	} elseif ( 'position' === $row['run_kind'] ) {
		$label = (string) $wpdb->get_var( $wpdb->prepare( "SELECT title FROM {$wpdb->prefix}trp_positions WHERE id = %d", $row['run_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	} else {
		$p     = $wpdb->get_row( $wpdb->prepare( "SELECT first_name, last_name, goes_by FROM {$wpdb->prefix}trp_roster WHERE id = %d", $row['run_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$label = $p ? trp_planner_short_name( $p ) : '';
	}
	$memo[ $key ] = $label;
	return $label;
}

/**
 * Choices for "Run by": each position with its holders, then its
 * sub-positions with theirs; youth positions first, then adults; Guest last.
 * Holders are the people in each position on the meeting's date (that term's
 * assignments), so meetings in the next term list the next term's people.
 *
 * @param string $date Y-m-d (default today).
 * @return array[] Groups: label, opts (value, text, depth 0-2).
 */
function trp_planner_run_groups( $date = '' ) {
	global $wpdb;
	$P    = $wpdb->prefix;
	$date = $date ? $date : current_time( 'Y-m-d' );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$positions = (array) $wpdb->get_results( "SELECT id, parent_id, title, category FROM {$P}trp_positions WHERE is_active = 1 ORDER BY ( category = 'adult' ), sort_order, title", ARRAY_A );
	$holders   = array();
	foreach ( (array) $wpdb->get_results( "SELECT DISTINCT a.position_id, r.id, r.first_name, r.last_name, r.goes_by FROM {$P}trp_assignments a JOIN {$P}trp_roster r ON r.id = a.roster_id WHERE r.status = 'active' AND " . trp_assignment_now_sql( 'a', $date ) . ' ORDER BY r.last_name, r.first_name', ARRAY_A ) as $h ) {
		$holders[ (int) $h['position_id'] ][] = $h;
	}
	// phpcs:enable
	$subs = array();
	foreach ( $positions as $p ) {
		if ( $p['parent_id'] ) {
			$subs[ (int) $p['parent_id'] ][] = $p;
		}
	}
	$people = function ( $pid, $depth ) use ( $holders ) {
		$out = array();
		foreach ( isset( $holders[ $pid ] ) ? $holders[ $pid ] : array() as $h ) {
			$out[] = array(
				'value' => 'r:' . (int) $h['id'],
				'text'  => trp_planner_short_name( $h ),
				'depth' => $depth,
			);
		}
		return $out;
	};
	$groups = array();
	foreach ( $positions as $p ) {
		if ( $p['parent_id'] ) {
			continue;
		}
		$pid  = (int) $p['id'];
		$opts = array_merge(
			array(
				array(
					'value' => 'p:' . $pid,
					'text'  => $p['title'],
					'depth' => 0,
				),
			),
			$people( $pid, 1 )
		);
		foreach ( isset( $subs[ $pid ] ) ? $subs[ $pid ] : array() as $s ) {
			$opts[] = array(
				'value' => 'p:' . (int) $s['id'],
				'text'  => $s['title'],
				'depth' => 1,
			);
			$opts   = array_merge( $opts, $people( (int) $s['id'], 2 ) );
		}
		$groups[] = array(
			'label' => $p['title'],
			'opts'  => $opts,
		);
	}
	$groups[] = array(
		'label' => __( 'Other', 'troop_press' ),
		'opts'  => array(
			array(
				'value' => 't:' . __( 'Guest', 'troop_press' ),
				'text'  => __( 'Guest', 'troop_press' ),
				'depth' => 0,
			),
		),
	);
	return $groups;
}

/* ----- Modules ----- */

/**
 * Modules for the page.
 *
 * @param bool $all Include removed ones (for plans that used them).
 * @return array[] id, name, color, minutes, details, run, runLabel, active
 */
function trp_planner_modules( $all = false ) {
	global $wpdb;
	$table = trp_planner_table( 'modules' );
	$where = $all ? '' : 'WHERE is_active = 1';
	$out   = array();
	foreach ( (array) $wpdb->get_results( "SELECT * FROM {$table} {$where} ORDER BY sort_order, id", ARRAY_A ) as $m ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out[] = array(
			'id'       => (int) $m['id'],
			'name'     => $m['name'],
			'color'    => $m['color'],
			'minutes'  => (int) $m['minutes'],
			'details'  => (string) $m['details'],
			'run'      => trp_planner_run_encode( $m ),
			'runLabel' => trp_planner_run_label( $m ),
			'active'   => (bool) $m['is_active'],
		);
	}
	return $out;
}

/**
 * Save the module library: rows given are added or updated in that order;
 * active modules left out are removed (hidden, kept for old plans).
 *
 * @param array $rows Each: id (0 = new), name, color, minutes, details, run.
 * @return true|WP_Error
 */
function trp_planner_save_modules( $rows ) {
	global $wpdb;
	$table = trp_planner_table( 'modules' );
	$keep  = array();
	$n     = 0;
	foreach ( (array) $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$name = mb_substr( sanitize_text_field( isset( $r['name'] ) ? (string) $r['name'] : '' ), 0, 80 );
		if ( '' === $name ) {
			continue;
		}
		$color = isset( $r['color'] ) ? sanitize_hex_color( (string) $r['color'] ) : '';
		$run   = trp_planner_run_decode( isset( $r['run'] ) ? $r['run'] : '' );
		$data  = array(
			'name'       => $name,
			'color'      => $color ? $color : '#996633',
			'minutes'    => max( 1, min( 180, isset( $r['minutes'] ) ? (int) $r['minutes'] : 10 ) ),
			'details'    => mb_substr( sanitize_textarea_field( isset( $r['details'] ) ? (string) $r['details'] : '' ), 0, 1000 ),
			'run_kind'   => $run['kind'],
			'run_id'     => $run['id'],
			'run_text'   => $run['text'],
			'sort_order' => $n++,
			'is_active'  => 1,
		);
		$id    = isset( $r['id'] ) ? (int) $r['id'] : 0;
		if ( $id && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d", $id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->update( $table, $data, array( 'id' => $id ) );
		} else {
			$wpdb->insert( $table, $data + array( 'created_at' => current_time( 'mysql', true ) ) );
			$id = (int) $wpdb->insert_id;
		}
		$keep[] = $id;
	}
	if ( ! $keep ) {
		return new WP_Error( 'empty', __( 'Keep at least one module.', 'troop_press' ) );
	}
	$wpdb->query( "UPDATE {$table} SET is_active = 0 WHERE id NOT IN (" . implode( ',', array_map( 'intval', $keep ) ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return true;
}

/* ----- Meetings ----- */

/**
 * Dates the planner covers: the whole current term, and the whole next term
 * once it is within the weeks in Settings (default 8).
 *
 * @param string $today Y-m-d.
 * @return array from, to (Y-m-d)
 */
function trp_planner_range( $today ) {
	$weeks = (int) trp_planner_settings()['weeks'];
	$ahead = gmdate( 'Y-m-d', strtotime( $today . ' +' . $weeks . ' weeks UTC' ) );
	return array(
		'from' => trp_term_for_date( $today )['start'],
		'to'   => max( trp_term_for_date( $today )['end'], trp_term_for_date( $ahead )['end'] ),
	);
}

/**
 * Meeting dates to list: the terms from trp_planner_range().
 * Google events with the meeting word; without Google (or none found),
 * every meeting weekday. Dates already planned are always listed.
 *
 * @param string|null $today Y-m-d.
 * @return array date => Google occurrence key ('' if none)
 */
function trp_planner_dates( $today = null ) {
	global $wpdb;
	$s     = trp_planner_settings();
	$today = $today ? $today : current_time( 'Y-m-d' );
	// Before 0.4.22: a week ago to the weeks ahead.
	// $from = gmdate( 'Y-m-d', strtotime( $today . ' -7 days UTC' ) );
	// $to   = gmdate( 'Y-m-d', strtotime( $today . ' +' . (int) $s['weeks'] . ' weeks UTC' ) );
	$range = trp_planner_range( $today );
	$from  = $range['from'];
	$to    = $range['to'];
	$out   = array();
	$url   = function_exists( 'trp_join_settings' ) ? trim( (string) trp_join_settings()['gcal_url'] ) : '';
	$word  = trim( (string) $s['title_word'] );
	if ( '' !== $url && '' !== $word && function_exists( 'trp_ical_occurrences' ) ) {
		foreach ( trp_ical_occurrences( $url, $from, $to ) as $o ) {
			if ( false !== stripos( $o['summary'], $word ) && ! isset( $out[ $o['start_date'] ] ) ) {
				$out[ $o['start_date'] ] = $o['key'];
			}
		}
	}
	if ( ! $out ) {
		$d    = strtotime( $from . ' UTC' );
		$d   += ( ( (int) $s['weekday'] - (int) gmdate( 'w', $d ) + 7 ) % 7 ) * DAY_IN_SECONDS;
		$stop = strtotime( $to . ' UTC' );
		for ( ; $d <= $stop; $d += WEEK_IN_SECONDS ) {
			$out[ gmdate( 'Y-m-d', $d ) ] = '';
		}
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT meet_date FROM ' . trp_planner_table( 'meetings' ) . ' WHERE meet_date BETWEEN %s AND %s', $from, $to ) ) as $date ) {
		if ( ! isset( $out[ $date ] ) ) {
			$out[ $date ] = '';
		}
	}
	ksort( $out );
	return $out;
}

/**
 * Who last changed a meeting, as text: "Alex R. · Jan 10, 7:42 pm".
 *
 * @param int $meeting_id Meeting.
 * @return string
 */
function trp_planner_changed_text( $meeting_id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, link_id, created_at FROM ' . trp_planner_table( 'log' ) . ' WHERE meeting_id = %d ORDER BY id DESC LIMIT 1', $meeting_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $row ) {
		return '';
	}
	$who = '';
	if ( $row['link_id'] ) {
		$p   = $wpdb->get_row( $wpdb->prepare( 'SELECT r.first_name, r.last_name, r.goes_by FROM ' . trp_planner_table( 'links' ) . " l JOIN {$wpdb->prefix}trp_roster r ON r.id = l.roster_id WHERE l.id = %d", $row['link_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$who = $p ? trp_planner_short_name( $p ) : '';
	} elseif ( $row['user_id'] ) {
		$u   = get_userdata( (int) $row['user_id'] );
		$who = $u ? $u->display_name : '';
	}
	$when = date_i18n( 'M j, g:i a', strtotime( get_date_from_gmt( $row['created_at'] ) ) );
	return trim( $who . ' · ' . $when, ' ·' );
}

/**
 * Everything the page shows for the listed meetings.
 *
 * @param string|null $today Y-m-d.
 * @return array[] Each: date, label, long, key, theme, status, past, changed, items (id, module, name, color, minutes, details, run, runLabel).
 */
function trp_planner_meetings( $today = null ) {
	global $wpdb;
	$today = $today ? $today : current_time( 'Y-m-d' );
	$dates = trp_planner_dates( $today );
	if ( ! $dates ) {
		return array();
	}
	$mt    = trp_planner_table( 'meetings' );
	$it    = trp_planner_table( 'items' );
	$md    = trp_planner_table( 'modules' );
	$in    = "'" . implode( "','", array_map( 'esc_sql', array_keys( $dates ) ) ) . "'";
	$saved = array();
	foreach ( (array) $wpdb->get_results( "SELECT * FROM {$mt} WHERE meet_date IN ({$in})", ARRAY_A ) as $m ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$saved[ $m['meet_date'] ] = $m;
	}
	$items = array();
	if ( $saved ) {
		$ids = implode( ',', array_map( 'intval', wp_list_pluck( $saved, 'id' ) ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $wpdb->get_results( "SELECT i.*, m.name, m.color FROM {$it} i LEFT JOIN {$md} m ON m.id = i.module_id WHERE i.meeting_id IN ({$ids}) ORDER BY i.meeting_id, i.sort_order, i.id", ARRAY_A ) as $i ) {
			$items[ (int) $i['meeting_id'] ][] = array(
				'id'       => (int) $i['id'],
				'module'   => (int) $i['module_id'],
				'name'     => null !== $i['name'] ? $i['name'] : __( '(removed module)', 'troop_press' ),
				'color'    => $i['color'] ? $i['color'] : '#996633',
				'minutes'  => (int) $i['minutes'],
				'details'  => (string) $i['details'],
				'run'      => trp_planner_run_encode( $i ),
				'runLabel' => trp_planner_run_label( $i ),
			);
		}
	}
	$out = array();
	foreach ( $dates as $date => $key ) {
		$m     = isset( $saved[ $date ] ) ? $saved[ $date ] : null;
		$ts    = strtotime( $date . ' 12:00 UTC' );
		$out[] = array(
			'date'    => $date,
			'label'   => date_i18n( 'D, M j', $ts ),
			'long'    => date_i18n( 'l, F j, Y', $ts ),
			'key'     => $key,
			'term'    => trp_term_for_date( $date )['label'],
			'theme'   => $m ? $m['theme'] : '',
			'status'  => $m ? $m['status'] : 'draft',
			'past'    => $date < $today,
			'changed' => $m ? trp_planner_changed_text( (int) $m['id'] ) : '',
			'items'   => $m && isset( $items[ (int) $m['id'] ] ) ? $items[ (int) $m['id'] ] : array(),
		);
	}
	return $out;
}

/**
 * Save one meeting's plan (replaces its blocks).
 *
 * @param string $date   Y-m-d.
 * @param array  $in     theme, status, items (module, minutes, details, run).
 * @param array  $editor From trp_planner_editor().
 * @return int|WP_Error Meeting ID.
 */
function trp_planner_save_meeting( $date, $in, $editor ) {
	global $wpdb;
	$d = DateTime::createFromFormat( '!Y-m-d', (string) $date );
	if ( ! $d || $d->format( 'Y-m-d' ) !== $date ) {
		return new WP_Error( 'date', __( 'That meeting date is not valid.', 'troop_press' ) );
	}
	$mt     = trp_planner_table( 'meetings' );
	$it     = trp_planner_table( 'items' );
	$now    = current_time( 'mysql', true );
	$theme  = mb_substr( sanitize_text_field( isset( $in['theme'] ) ? (string) $in['theme'] : '' ), 0, 150 );
	$status = isset( $in['status'] ) && 'ready' === $in['status'] ? 'ready' : 'draft';
	$mods   = array_map( 'intval', $wpdb->get_col( 'SELECT id FROM ' . trp_planner_table( 'modules' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$rows   = array();
	foreach ( array_slice( isset( $in['items'] ) ? (array) $in['items'] : array(), 0, 40 ) as $i ) {
		if ( ! is_array( $i ) || ! in_array( (int) ( isset( $i['module'] ) ? $i['module'] : 0 ), $mods, true ) ) {
			continue;
		}
		$run    = trp_planner_run_decode( isset( $i['run'] ) ? $i['run'] : '' );
		$rows[] = array(
			'module_id' => (int) $i['module'],
			'minutes'   => max( 1, min( 180, isset( $i['minutes'] ) ? (int) $i['minutes'] : 5 ) ),
			'details'   => mb_substr( sanitize_textarea_field( isset( $i['details'] ) ? (string) $i['details'] : '' ), 0, 1000 ),
			'run_kind'  => $run['kind'],
			'run_id'    => $run['id'],
			'run_text'  => $run['text'],
		);
	}
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$mt} WHERE meet_date = %s", $date ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $id ) {
		$wpdb->update(
			$mt,
			array(
				'theme'      => $theme,
				'status'     => $status,
				'updated_at' => $now,
			),
			array( 'id' => $id )
		);
	} else {
		$wpdb->insert(
			$mt,
			array(
				'meet_date'  => $date,
				'theme'      => $theme,
				'status'     => $status,
				'updated_at' => $now,
			)
		);
		$id = (int) $wpdb->insert_id;
	}
	if ( ! $id ) {
		return new WP_Error( 'db', __( 'The plan could not be saved.', 'troop_press' ) );
	}
	$wpdb->delete( $it, array( 'meeting_id' => $id ) );
	foreach ( $rows as $n => $r ) {
		$wpdb->insert( $it, $r + array( 'meeting_id' => $id, 'sort_order' => $n ) );
	}
	$wpdb->insert(
		trp_planner_table( 'log' ),
		array(
			'meeting_id' => $id,
			'action'     => 'save',
			'user_id'    => $editor['user'] ? $editor['user'] : null,
			'link_id'    => $editor['link'] ? $editor['link'] : null,
			'created_at' => $now,
		)
	);
	return $id;
}

/* ----- Planner links ----- */

/**
 * Position IDs whose holders get planner links (with their sub-positions).
 *
 * @return int[]
 */
function trp_planner_link_position_ids() {
	global $wpdb;
	$P   = $wpdb->prefix;
	$ids = array_map( 'intval', (array) trp_planner_settings()['link_positions'] );
	if ( ! $ids ) {
		$ids = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$P}trp_positions WHERE title LIKE '%Senior Patrol Leader%'" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	if ( ! $ids ) {
		return array();
	}
	$subs = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$P}trp_positions WHERE parent_id IN (" . implode( ',', $ids ) . ')' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return array_values( array_unique( array_merge( $ids, $subs ) ) );
}

/**
 * People who hold a planner-link position now, with their link.
 *
 * @return array[] roster_id, name, positions, email, link (sent, used, active)
 */
function trp_planner_link_people() {
	global $wpdb;
	$P   = $wpdb->prefix;
	$ids = trp_planner_link_position_ids();
	if ( ! $ids ) {
		return array();
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = (array) $wpdb->get_results( "SELECT r.id, r.first_name, r.last_name, r.goes_by, pos.title FROM {$P}trp_assignments a JOIN {$P}trp_roster r ON r.id = a.roster_id JOIN {$P}trp_positions pos ON pos.id = a.position_id WHERE r.status = 'active' AND a.position_id IN (" . implode( ',', $ids ) . ') AND ' . trp_assignment_now_sql( 'a' ) . ' ORDER BY pos.sort_order, r.last_name', ARRAY_A );
	// phpcs:enable
	$out = array();
	foreach ( $rows as $r ) {
		$rid = (int) $r['id'];
		if ( isset( $out[ $rid ] ) ) {
			$out[ $rid ]['positions'][] = $r['title'];
			continue;
		}
		$link        = $wpdb->get_row( $wpdb->prepare( 'SELECT created_at, last_used_at FROM ' . trp_planner_table( 'links' ) . ' WHERE roster_id = %d AND revoked_at IS NULL ORDER BY id DESC LIMIT 1', $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out[ $rid ] = array(
			'roster_id' => $rid,
			'name'      => trp_planner_short_name( $r ),
			'positions' => array( $r['title'] ),
			'email'     => trp_planner_link_address( $r + array( 'id' => $rid ) ),
			'sent'      => $link ? date_i18n( 'M j', strtotime( get_date_from_gmt( $link['created_at'] ) ) ) : '',
			'used'      => $link && $link['last_used_at'] ? date_i18n( 'M j', strtotime( get_date_from_gmt( $link['last_used_at'] ) ) ) : '',
		);
	}
	return array_values( $out );
}

/**
 * Where a person's planner link goes: their unit address (saved, else the
 * Settings pattern).
 *
 * @param array $person Roster row (id, first_name, last_name).
 * @return string '' if none.
 */
function trp_planner_link_address( $person ) {
	$email = function_exists( 'trp_unit_email_saved' ) ? trp_unit_email_saved( (int) $person['id'] ) : '';
	if ( '' === $email && function_exists( 'trp_unit_email_suggest' ) ) {
		$email = trp_unit_email_suggest( $person );
	}
	return $email;
}

/**
 * Does this person hold a planner-link position now?
 *
 * @param int $roster_id Person.
 * @return bool
 */
function trp_planner_link_allowed( $roster_id ) {
	return in_array( (int) $roster_id, array_map( 'intval', wp_list_pluck( trp_planner_link_people(), 'roster_id' ) ), true );
}

/** @return string The planner page (saved when the page is shown). */
function trp_planner_page_url() {
	$id = (int) get_option( 'trp_planner_page', 0 );
	return $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : home_url( '/' );
}

/**
 * Make and email a planner link (an older one stops working).
 *
 * @param int $roster_id Person.
 * @return string|WP_Error Address it went to.
 */
function trp_planner_link_send( $roster_id ) {
	global $wpdb;
	$roster_id = (int) $roster_id;
	$people    = array_column( trp_planner_link_people(), null, 'roster_id' );
	if ( ! isset( $people[ $roster_id ] ) ) {
		return new WP_Error( 'not', __( 'Planner links are only for people who hold a planner position now.', 'troop_press' ) );
	}
	$person = $people[ $roster_id ];
	if ( ! is_email( $person['email'] ) ) {
		return new WP_Error( 'email', __( 'No unit email address for this person (Roster > Edit > Unit email).', 'troop_press' ) );
	}
	$table = trp_planner_table( 'links' );
	$now   = current_time( 'mysql', true );
	$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET revoked_at = %s WHERE roster_id = %d AND revoked_at IS NULL", $now, $roster_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$token = wp_generate_password( 40, false, false );
	$wpdb->insert(
		$table,
		array(
			'roster_id'  => $roster_id,
			'token_hash' => hash( 'sha256', $token ),
			'sent_to'    => $person['email'],
			'created_by' => get_current_user_id(),
			'created_at' => $now,
		)
	);
	$ok = trp_email_send(
		'planner_link',
		array( $person['email'] ),
		array(
			'name'      => $person['name'],
			'positions' => implode( ', ', $person['positions'] ),
			'link'      => add_query_arg( 'trp_planner', rawurlencode( $token ), trp_planner_page_url() ),
		),
		$roster_id
	);
	if ( ! $ok ) {
		return new WP_Error( 'mail', __( 'The email could not be sent.', 'troop_press' ) );
	}
	return $person['email'];
}

/**
 * Turn off a person's planner link.
 *
 * @param int $roster_id Person.
 */
function trp_planner_link_revoke( $roster_id ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . trp_planner_table( 'links' ) . ' SET revoked_at = %s WHERE roster_id = %d AND revoked_at IS NULL', current_time( 'mysql', true ), $roster_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * A planner link that works now: not turned off, and its person still holds
 * a planner position.
 *
 * @param string $token Token.
 * @return array|null Link row.
 */
function trp_planner_link_find( $token ) {
	global $wpdb;
	$token = (string) $token;
	if ( strlen( $token ) < 20 ) {
		return null;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . trp_planner_table( 'links' ) . ' WHERE token_hash = %s AND revoked_at IS NULL', hash( 'sha256', $token ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return $row && trp_planner_link_allowed( (int) $row['roster_id'] ) ? $row : null;
}

/** Opening a planner link: remember it on this device, then the page without the token. */
function trp_planner_link_open() {
	if ( empty( $_GET['trp_planner'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	$token = sanitize_text_field( wp_unslash( $_GET['trp_planner'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$link  = trp_planner_link_find( $token );
	$back  = remove_query_arg( 'trp_planner' );
	if ( ! $link ) {
		wp_safe_redirect( add_query_arg( 'trp_planner_bad', 1, $back ) );
		exit;
	}
	global $wpdb;
	$wpdb->update( trp_planner_table( 'links' ), array( 'last_used_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $link['id'] ) );
	if ( empty( $link['last_used_at'] ) ) {
		do_action( 'trp_planner_link_first_open', $link ); // includes/notify.php emails the admin.
	}
	if ( ! headers_sent() ) {
		setcookie(
			TRP_PLANNER_COOKIE,
			$token,
			array(
				'expires'  => time() + TRP_PLANNER_COOKIE_DAYS * DAY_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
	wp_safe_redirect( $back );
	exit;
}
add_action( 'template_redirect', 'trp_planner_link_open', 2 );

/**
 * Who may edit plans in this request.
 *
 * @return array|null user (ID or 0), link (ID or 0), name, manage (may send links and change settings)
 */
function trp_planner_editor() {
	$uid = get_current_user_id();
	if ( $uid && trp_can( 'meetings', 'edit' ) ) {
		$u = get_userdata( $uid );
		return array(
			'user'   => $uid,
			'link'   => 0,
			'name'   => $u ? $u->display_name : '',
			'manage' => true,
		);
	}
	$token = isset( $_COOKIE[ TRP_PLANNER_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ TRP_PLANNER_COOKIE ] ) ) : '';
	$link  = '' !== $token ? trp_planner_link_find( $token ) : null;
	if ( $link ) {
		global $wpdb;
		$p = $wpdb->get_row( $wpdb->prepare( "SELECT first_name, last_name, goes_by FROM {$wpdb->prefix}trp_roster WHERE id = %d", $link['roster_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'user'   => $uid,
			'link'   => (int) $link['id'],
			'name'   => $p ? trp_planner_short_name( $p ) : '',
			'manage' => false,
		);
	}
	return null;
}

/**
 * Token the page sends back with each change. It is tied to the user and
 * link and can't be worked out without the site's salt. (Not a WordPress
 * nonce: those depend on being signed in, and planner links aren't.)
 *
 * @param array $editor From trp_planner_editor().
 * @return string
 */
function trp_planner_csrf( $editor ) {
	return hash_hmac( 'sha256', 'trp_planner|' . (int) $editor['user'] . '|' . (int) $editor['link'], wp_salt( 'nonce' ) );
}

/** May this visitor see the plans? Anyone signed in, or with a planner link. */
function trp_planner_can_view() {
	return is_user_logged_in() || null !== trp_planner_editor();
}

/* ----- Saving (admin-ajax) ----- */

/**
 * The editor for an AJAX request, or stop.
 *
 * @param bool $manage Needs to be signed in with the permission.
 * @return array
 */
function trp_planner_ajax_editor( $manage = false ) {
	$editor = trp_planner_editor();
	$csrf   = isset( $_POST['csrf'] ) ? sanitize_text_field( wp_unslash( $_POST['csrf'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( ! $editor || ! hash_equals( trp_planner_csrf( $editor ), $csrf ) || ( $manage && ! $editor['manage'] ) ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, you can\'t change plans from here. Open your planner link again, or sign in.', 'troop_press' ) ), 403 );
	}
	return $editor;
}

/**
 * JSON posted as one field.
 *
 * @param string $key Field.
 * @return array
 */
function trp_planner_posted_json( $key ) {
	$raw  = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, cleaned field by field.
	$data = json_decode( (string) $raw, true );
	return is_array( $data ) ? $data : array();
}

function trp_planner_ajax_save() {
	$editor = trp_planner_ajax_editor();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in trp_planner_ajax_editor().
	$date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
	$in   = array(
		'theme'  => isset( $_POST['theme'] ) ? wp_unslash( $_POST['theme'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned when saved.
		'status' => isset( $_POST['status'] ) ? sanitize_key( $_POST['status'] ) : 'draft',
		'items'  => trp_planner_posted_json( 'items' ),
	);
	// phpcs:enable
	$id = trp_planner_save_meeting( $date, $in, $editor );
	if ( is_wp_error( $id ) ) {
		wp_send_json_error( array( 'message' => $id->get_error_message() ) );
	}
	wp_send_json_success( array( 'changed' => trp_planner_changed_text( $id ) ) );
}
add_action( 'wp_ajax_trp_planner_save', 'trp_planner_ajax_save' );
add_action( 'wp_ajax_nopriv_trp_planner_save', 'trp_planner_ajax_save' );

function trp_planner_ajax_modules() {
	trp_planner_ajax_editor( true );
	$ok = trp_planner_save_modules( trp_planner_posted_json( 'modules' ) );
	if ( is_wp_error( $ok ) ) {
		wp_send_json_error( array( 'message' => $ok->get_error_message() ) );
	}
	wp_send_json_success( array( 'modules' => trp_planner_modules() ) );
}
add_action( 'wp_ajax_trp_planner_modules', 'trp_planner_ajax_modules' );

function trp_planner_ajax_link() {
	trp_planner_ajax_editor( true );
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in trp_planner_ajax_editor().
	$rid  = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0;
	$what = isset( $_POST['what'] ) ? sanitize_key( $_POST['what'] ) : '';
	// phpcs:enable
	if ( 'revoke' === $what ) {
		trp_planner_link_revoke( $rid );
		wp_send_json_success( array( 'people' => trp_planner_link_people() ) );
	}
	$sent = trp_planner_link_send( $rid );
	if ( is_wp_error( $sent ) ) {
		wp_send_json_error( array( 'message' => $sent->get_error_message() ) );
	}
	/* translators: %s: email address */
	wp_send_json_success( array( 'people' => trp_planner_link_people(), 'message' => sprintf( __( 'Planner link sent to %s.', 'troop_press' ), $sent ) ) );
}
add_action( 'wp_ajax_trp_planner_link', 'trp_planner_ajax_link' );

function trp_planner_ajax_settings() {
	trp_planner_ajax_editor( true );
	update_option( 'trp_planner', trp_planner_clean_settings( trp_planner_posted_json( 'settings' ) ), false );
	wp_send_json_success( array( 'reload' => true ) );
}
add_action( 'wp_ajax_trp_planner_settings', 'trp_planner_ajax_settings' );

/* ----- Email ----- */

/**
 * The planner link email, editable in Settings > Emails.
 *
 * @param array $templates Templates.
 * @return array
 */
function trp_planner_email_template( $templates ) {
	$templates['planner_link'] = array(
		'label'       => __( 'Meeting planner: planner link', 'troop_press' ),
		'description' => __( 'Sent when a leader sends an SPL or ASPL their planner link from the meeting planner page.', 'troop_press' ),
		'to'          => __( 'The scout\'s unit email address (goes to the scout and their parents).', 'troop_press' ),
		'subject'     => __( 'Your {unit} meeting planner link', 'troop_press' ),
		'body'        => __( "Hi {name},\n\nHere is your link to plan troop meetings on the {unit} website ({positions}):\n\n{link}\n\nOpen it on your phone or computer and you can plan meetings there, no password needed. Please don't share it: anyone with the link can change the plans.\n\nThe link stops working when your term in the position ends, or if a new one is sent.\n\n{unit}", 'troop_press' ),
		'tags'        => array(
			'name'      => __( 'The scout\'s name', 'troop_press' ),
			'positions' => __( 'Their planner positions, e.g. Senior Patrol Leader', 'troop_press' ),
			'link'      => __( 'Their personal planner link', 'troop_press' ),
			'unit'      => __( 'Your unit, e.g. Troop 55', 'troop_press' ),
		),
	);
	return $templates;
}
add_filter( 'trp_email_templates', 'trp_planner_email_template' );
