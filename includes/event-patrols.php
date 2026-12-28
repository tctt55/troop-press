<?php
/**
 * Weekend patrols (0.4.42, DB 1.39.0): who camps with whom at one event.
 *
 *   - A scout camps with their patrol for the event's term unless the
 *     attendance row has its own patrol_id (an override for this event only).
 *   - Small patrols can be combined: trp_event_patrols says "at this event,
 *     patrol X camps with patrol Y". The combined group is named after its
 *     patrols ("Eagles + Hawks") and keyed by Y (the host).
 *
 * Nothing is copied: the term patrol is read from trp_patrol_members each
 * time, so changing someone's patrol for the term still shows here.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

function trp_evp_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_event_patrols';
}

/**
 * Create the table (called from trp_create_event_tables()).
 *
 * @param string $charset Charset/collation clause.
 */
function trp_create_event_patrol_tables( $charset ) {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		'CREATE TABLE ' . trp_evp_table() . " (
  event_id bigint(20) unsigned NOT NULL,
  patrol_id bigint(20) unsigned NOT NULL,
  camp_with bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (event_id,patrol_id)
) {$charset};"
	);
}

/** All patrol names, id => name. */
function trp_evp_patrol_names() {
	global $wpdb;
	static $names = null;
	if ( null === $names ) {
		$names = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}trp_patrols ORDER BY name", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$names[ (int) $r['id'] ] = $r['name'];
		}
	}
	return $names;
}

/**
 * Combined patrols at an event: patrol => the patrol it camps with (always
 * a patrol that isn't itself combined into another).
 *
 * @param int $event_id Event.
 * @return int[]
 */
function trp_evp_merges( $event_id ) {
	global $wpdb;
	$raw = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT patrol_id, camp_with FROM ' . trp_evp_table() . ' WHERE event_id = %d', $event_id ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$raw[ (int) $r['patrol_id'] ] = (int) $r['camp_with'];
	}
	return trp_evp_resolve( $raw );
}

/**
 * Follow "camps with" to the end (A → B → C becomes A → C, B → C); a loop or
 * a patrol pointing at itself is dropped.
 *
 * @param int[] $raw patrol => camp_with.
 * @return int[]
 */
function trp_evp_resolve( $raw ) {
	$out = array();
	foreach ( $raw as $p => $to ) {
		$seen = array( $p => true );
		while ( isset( $raw[ $to ] ) && ! isset( $seen[ $to ] ) ) {
			$seen[ $to ] = true;
			$to          = $raw[ $to ];
		}
		if ( $to && ! isset( $seen[ $to ] ) ) {
			$out[ (int) $p ] = (int) $to;
		}
	}
	return $out;
}

/**
 * Add the weekend patrol to people rows from trp_er_people(). Each row needs
 * term_patrol_id and weekend_patrol_id (the override, or null). Sets:
 *   term_patrol  name of the term patrol ('' if none)
 *   patrol_id    the patrol they camp with this weekend (0 = none)
 *   moved        true when that isn't their term patrol
 *   group_id     the combined group (host patrol id; 0 = no patrol)
 *   patrol       the group's name ("Eagles + Hawks"), shown everywhere for the event
 *
 * @param array $e    Event row.
 * @param array $rows People rows (changed in place).
 */
function trp_evp_apply( $e, &$rows ) {
	$names  = trp_evp_patrol_names();
	$merges = trp_evp_merges( (int) $e['id'] );
	foreach ( $rows as &$r ) {
		$term             = (int) ( $r['term_patrol_id'] ?? 0 );
		$week             = ! empty( $r['weekend_patrol_id'] ) ? (int) $r['weekend_patrol_id'] : $term;
		$r['term_patrol'] = isset( $names[ $term ] ) ? $names[ $term ] : '';
		$r['patrol_id']   = isset( $names[ $week ] ) ? $week : 0;
		$r['moved']       = $r['patrol_id'] && $r['patrol_id'] !== $term;
		$r['group_id']    = $r['patrol_id'] ? ( isset( $merges[ $r['patrol_id'] ] ) ? $merges[ $r['patrol_id'] ] : $r['patrol_id'] ) : 0;
		$r['patrol']      = $r['group_id'] ? trp_evp_group_name( $r['group_id'], $merges ) : '';
	}
	unset( $r );
}

/**
 * A group's name: the host patrol, then the patrols combined into it.
 *
 * @param int   $host   Host patrol.
 * @param int[] $merges From trp_evp_merges().
 * @return string
 */
function trp_evp_group_name( $host, $merges ) {
	$names = trp_evp_patrol_names();
	$parts = array( isset( $names[ $host ] ) ? $names[ $host ] : '?' );
	$more  = array();
	foreach ( $merges as $p => $to ) {
		if ( $to === (int) $host && isset( $names[ $p ] ) ) {
			$more[] = $names[ $p ];
		}
	}
	sort( $more, SORT_NATURAL | SORT_FLAG_CASE );
	return implode( ' + ', array_merge( $parts, $more ) );
}

/**
 * Youth grouped by weekend patrol, groups by name, "no patrol" last.
 *
 * @param array $youth Rows from trp_er_people()['youth'].
 * @return array[] group_id => { name, people[] } (0 = no patrol)
 */
function trp_evp_groups( $youth ) {
	$groups = array();
	foreach ( $youth as $p ) {
		$g = (int) $p['group_id'];
		if ( ! isset( $groups[ $g ] ) ) {
			$groups[ $g ] = array(
				'name'   => $g ? $p['patrol'] : __( 'No patrol', 'troop_press' ),
				'people' => array(),
			);
		}
		$groups[ $g ]['people'][] = $p;
	}
	uksort(
		$groups,
		function ( $a, $b ) use ( $groups ) {
			if ( ! $a || ! $b ) {
				return $a ? -1 : ( $b ? 1 : 0 );
			}
			return strnatcasecmp( $groups[ $a ]['name'], $groups[ $b ]['name'] );
		}
	);
	return $groups;
}

/**
 * Save which patrols camp together at an event (replaces what was there).
 *
 * @param int   $event_id Event.
 * @param int[] $map      patrol => camp_with (0 or itself = its own patrol).
 */
function trp_evp_save_merges( $event_id, $map ) {
	global $wpdb;
	$names = trp_evp_patrol_names();
	$raw   = array();
	foreach ( $map as $p => $to ) {
		$p  = (int) $p;
		$to = (int) $to;
		if ( $to && $to !== $p && isset( $names[ $p ], $names[ $to ] ) ) {
			$raw[ $p ] = $to;
		}
	}
	$wpdb->delete( trp_evp_table(), array( 'event_id' => (int) $event_id ), array( '%d' ) );
	foreach ( trp_evp_resolve( $raw ) as $p => $to ) {
		$wpdb->insert(
			trp_evp_table(),
			array(
				'event_id'  => (int) $event_id,
				'patrol_id' => $p,
				'camp_with' => $to,
			),
			array( '%d', '%d', '%d' )
		);
	}
}

/**
 * Save weekend patrols for scouts at an event. 0, or their term patrol,
 * clears the override.
 *
 * @param array $e   Event row.
 * @param int[] $map roster_id => patrol_id.
 * @return int Rows changed.
 */
function trp_evp_save_overrides( $e, $map ) {
	global $wpdb;
	$names = trp_evp_patrol_names();
	$term  = trp_term_for_date( $e['start_date'] )['start'];
	$att   = trp_ev_table( 'attendance' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT a.roster_id, a.patrol_id, m.patrol_id AS term_patrol_id FROM {$att} a LEFT JOIN {$wpdb->prefix}trp_patrol_members m ON m.roster_id = a.roster_id AND m.term_start = %s WHERE a.event_id = %d", $term, $e['id'] ), ARRAY_A );
	$changed = 0;
	foreach ( (array) $rows as $r ) {
		$rid = (int) $r['roster_id'];
		if ( ! array_key_exists( $rid, $map ) ) {
			continue;
		}
		$want = (int) $map[ $rid ];
		$want = ( $want && isset( $names[ $want ] ) && $want !== (int) $r['term_patrol_id'] ) ? $want : null;
		if ( (int) $r['patrol_id'] === (int) $want ) {
			continue;
		}
		$wpdb->update( $att, array( 'patrol_id' => $want ), array( 'event_id' => (int) $e['id'], 'roster_id' => $rid ) );
		++$changed;
	}
	return $changed;
}

/** Deleting an event deletes its combined patrols. */
add_action(
	'trp_event_deleted',
	function ( $id ) {
		global $wpdb;
		$wpdb->delete( trp_evp_table(), array( 'event_id' => (int) $id ), array( '%d' ) );
	}
);
