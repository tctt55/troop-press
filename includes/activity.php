<?php
/**
 * Scout activity: campouts and meetings attended over the last few months,
 * rated green / yellow / red by the thresholds in Settings > Scout activity,
 * or grey when there is nothing at all.
 * Shown as a dot on each card on Patrol Assignments.
 *
 *   Campouts: overnight events (end date after start date, not a Troop
 *             Meeting) the scout was marked present at.
 *   Meetings: Troop Meetings the scout was marked present or day only at.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Campouts and meetings since the start of the window, per person.
 *
 * @param int[] $ids Roster IDs.
 * @return array roster ID => { campouts, meetings }; everyone asked for is included.
 */
function trp_activity_counts( $ids ) {
	global $wpdb;
	$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
	$out = array();
	foreach ( $ids as $id ) {
		$out[ $id ] = array(
			'campouts' => 0,
			'meetings' => 0,
		);
	}
	if ( ! $ids ) {
		return $out;
	}
	$today = current_time( 'Y-m-d' );
	$from  = trp_activity_from();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names and integer IDs.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT a.roster_id,
				SUM( e.type <> %s AND e.end_date > e.start_date AND a.status = %s ) AS campouts,
				SUM( e.type = %s AND a.status IN ( %s, %s ) ) AS meetings
			FROM ' . trp_ev_table( 'attendance' ) . ' a
			JOIN ' . trp_ev_table( 'events' ) . ' e ON e.id = a.event_id
			WHERE a.roster_id IN (' . implode( ',', $ids ) . ') AND e.start_date >= %s AND e.start_date <= %s
			GROUP BY a.roster_id',
			'troop_meeting',
			'present',
			'troop_meeting',
			'present',
			'day_only',
			$from,
			$today
		),
		ARRAY_A
	);
	// phpcs:enable
	foreach ( $rows as $r ) {
		$out[ (int) $r['roster_id'] ] = array(
			'campouts' => (int) $r['campouts'],
			'meetings' => (int) $r['meetings'],
		);
	}
	return $out;
}

/**
 * First day counted.
 *
 * @return string Y-m-d.
 */
function trp_activity_from() {
	$months = max( 1, (int) trp_get_setting( 'activity_months' ) );
	return gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . $months . ' months UTC' ) );
}

/**
 * Grey, green, yellow or red. Grey: no campouts and no meetings at all.
 * Green needs every green count that is set; red is at or under every red
 * count that is set; anything else is yellow.
 *
 * @param array $c { campouts, meetings }.
 * @return string grey|green|yellow|red
 */
function trp_activity_level( $c ) {
	if ( 0 === (int) $c['campouts'] && 0 === (int) $c['meetings'] ) {
		return 'grey';
	}
	$s     = trp_get_settings();
	$green = null;
	$red   = null;
	foreach ( array( 'campouts', 'meetings' ) as $what ) {
		$g = $s[ 'activity_green_' . $what ];
		$r = $s[ 'activity_red_' . $what ];
		if ( '' !== $g && null !== $g ) {
			$green = ( null === $green ? true : $green ) && $c[ $what ] >= (int) $g;
		}
		if ( '' !== $r && null !== $r ) {
			$red = ( null === $red ? true : $red ) && $c[ $what ] <= (int) $r;
		}
	}
	if ( $green ) {
		return 'green';
	}
	if ( $red ) {
		return 'red';
	}
	return 'yellow';
}

/**
 * The dot.
 *
 * @param array $c { campouts, meetings }.
 * @return string HTML.
 */
function trp_activity_dot( $c ) {
	$level  = trp_activity_level( $c );
	$labels = array(
		'green'  => __( 'Active', 'troop_press' ),
		'yellow' => __( 'Somewhat active', 'troop_press' ),
		'red'    => __( 'Not active', 'troop_press' ),
		'grey'   => __( 'Nothing recorded', 'troop_press' ),
	);
	$months = max( 1, (int) trp_get_setting( 'activity_months' ) );
	/* translators: 1: Active / Somewhat active / Not active, 2: campouts, 3: meetings, 4: months */
	$tip = sprintf( __( '%1$s: %2$s, %3$s in the last %4$d months', 'troop_press' ), $labels[ $level ], sprintf( _n( '%d campout', '%d campouts', $c['campouts'], 'troop_press' ), $c['campouts'] ), sprintf( _n( '%d meeting', '%d meetings', $c['meetings'], 'troop_press' ), $c['meetings'] ), $months );
	return '<span class="trp-act-dot is-' . esc_attr( $level ) . '" title="' . esc_attr( $tip ) . '" role="img" aria-label="' . esc_attr( $tip ) . '"></span>';
}

/**
 * Sort order for a level: green 0, yellow 1, red 2.
 *
 * @param string $level green|yellow|red.
 * @return int
 */
function trp_activity_rank( $level ) {
	$order = array(
		'green'  => 0,
		'yellow' => 1,
		'red'    => 2,
		'grey'   => 3,
	);
	return isset( $order[ $level ] ) ? $order[ $level ] : 1;
}

/**
 * For the live preview in Settings: the dates each active scout camped and
 * came to meetings over the longest window allowed (60 months). No names.
 *
 * @return array[] One { c: dates, m: dates } per active scout.
 */
function trp_activity_preview_data() {
	global $wpdb;
	$roster = $wpdb->prefix . 'trp_roster';
	$from   = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -60 months UTC' ) );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$ids = array_map( 'intval', $wpdb->get_col( "SELECT r.id FROM {$roster} r WHERE r.status = 'active' AND " . trp_youth_in_term_sql( 'r', trp_term_current()['start'] ) ) );
	$out = array_fill_keys( $ids, array( 'c' => array(), 'm' => array() ) );
	if ( $ids ) {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT a.roster_id, e.start_date,
					( e.type <> %s AND e.end_date > e.start_date AND a.status = %s ) AS is_camp,
					( e.type = %s AND a.status IN ( %s, %s ) ) AS is_meeting
				FROM ' . trp_ev_table( 'attendance' ) . ' a
				JOIN ' . trp_ev_table( 'events' ) . ' e ON e.id = a.event_id
				WHERE a.roster_id IN (' . implode( ',', $ids ) . ') AND e.start_date >= %s AND e.start_date <= %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs.
				'troop_meeting',
				'present',
				'troop_meeting',
				'present',
				'day_only',
				$from,
				current_time( 'Y-m-d' )
			),
			ARRAY_A
		);
		foreach ( $rows as $r ) {
			if ( (int) $r['is_camp'] ) {
				$out[ (int) $r['roster_id'] ]['c'][] = $r['start_date'];
			} elseif ( (int) $r['is_meeting'] ) {
				$out[ (int) $r['roster_id'] ]['m'][] = $r['start_date'];
			}
		}
	}
	// phpcs:enable
	return array_values( $out );
}

/** Dot styles. */
function trp_activity_styles() {
	echo '<style>.trp-act-dot{display:inline-block;width:10px;height:10px;border-radius:50%;flex:none;vertical-align:middle;box-shadow:inset 0 0 0 1px rgba(0,0,0,.2)}.trp-act-dot.is-green{background:#00a32a}.trp-act-dot.is-yellow{background:#dba617}.trp-act-dot.is-red{background:#d63638}.trp-act-dot.is-grey{background:#a7aaad}</style>';
}
