<?php
/**
 * Events and attendance: shared helpers and the tables (1.9.0).
 *
 *   trp_events      One row per meeting / outing. Nights = the dates from
 *                   start_date up to the day before end_date (a campout
 *                   Fri–Sun has two nights; a meeting has none).
 *                   attendance_status: none (not taken), open, locked.
 *                   non_camping_nights: nights that do not count as camping
 *                   for anyone (e.g. a hotel night), comma-separated dates.
 *   trp_attendance  One row per person per event (scouts and adults).
 *                   status: registered, present, day_only, no_show.
 *                   first_night / last_night: NULL = from the first / to
 *                   the last camping night of the event (for arriving late
 *                   or leaving early). missed_nights: camping nights in
 *                   between that the person does not get (e.g. a night in
 *                   the infirmary), comma-separated dates.
 *                   updated_by / updated_by_name record who
 *                   last changed the row (a user, or a name given on a
 *                   check-in link).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param string $name events|attendance.
 * @return string Table name.
 */
function trp_ev_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . ( 'events' === $name ? 'trp_events' : 'trp_attendance' );
}

/**
 * Event types.
 *
 * @return string[] key => label
 */
function trp_event_types() {
	return apply_filters(
		'trp_event_types',
		array(
			'campout'          => __( 'Campout', 'troop_press' ),
			'summer_camp'      => __( 'Summer Camp', 'troop_press' ),
			'indoor_overnight' => __( 'Indoor Overnight', 'troop_press' ),
			'outdoor_activity' => __( 'Outdoor Activity', 'troop_press' ),
			'troop_meeting'    => __( 'Troop Meeting', 'troop_press' ),
			'plc'              => __( 'Patrol Leaders Council', 'troop_press' ),
			'court_of_honor'   => __( 'Court of Honor', 'troop_press' ),
			'service_project'  => __( 'Service Project', 'troop_press' ),
			'fct_activity'     => __( 'FCT Activity', 'troop_press' ),
			'oa_election'      => __( 'OA Election', 'troop_press' ),
			'other'            => __( 'Other', 'troop_press' ),
		)
	);
}

/**
 * How a person attended.
 *
 * @return string[] key => label
 */
function trp_attendance_statuses() {
	return array(
		'registered' => __( 'Registered', 'troop_press' ),
		'present'    => __( 'Present', 'troop_press' ),
		'day_only'   => __( 'Day only', 'troop_press' ),
		'no_show'    => __( 'No show', 'troop_press' ),
	);
}

/**
 * Statuses that count as attending.
 *
 * @return string[]
 */
function trp_attendance_attended() {
	return array( 'present', 'day_only' );
}

/**
 * Where an event's attendance stands.
 *
 * @return string[] key => label
 */
function trp_event_attendance_states() {
	return array(
		'none'   => __( 'Not taken', 'troop_press' ),
		'open'   => __( 'In progress', 'troop_press' ),
		'locked' => __( 'Locked', 'troop_press' ),
	);
}

/**
 * High adventure bases (Grand Slam).
 *
 * @return string[] value => label
 */
function trp_ha_bases() {
	return apply_filters(
		'trp_ha_bases',
		array(
			'Philmont'       => 'Philmont',
			'Northern Tier'  => 'Northern Tier',
			'Sea Base'       => 'Sea Base',
			'Summit Bechtel' => 'Summit Bechtel',
		)
	);
}

/**
 * @param int $id Event ID.
 * @return array|null
 */
function trp_event_get( $id ) {
	global $wpdb;
	$table = trp_ev_table( 'events' );
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * The event's nights: each date someone sleeps there (start date up to the
 * day before the end date).
 *
 * @param array $event Event row.
 * @return string[] Y-m-d dates.
 */
function trp_event_nights( $event ) {
	$nights = array();
	if ( empty( $event['start_date'] ) || empty( $event['end_date'] ) || $event['end_date'] <= $event['start_date'] ) {
		return $nights;
	}
	$day = new DateTime( $event['start_date'] );
	$end = new DateTime( $event['end_date'] );
	while ( $day < $end && count( $nights ) < 60 ) {
		$nights[] = $day->format( 'Y-m-d' );
		$day->modify( '+1 day' );
	}
	return $nights;
}

/**
 * A stored list of dates ("2023-06-22,2023-06-23") as an array.
 *
 * @param string|null $value Stored value.
 * @return string[] Sorted Y-m-d dates.
 */
function trp_ev_dates_parse( $value ) {
	$dates = array();
	foreach ( explode( ',', (string) $value ) as $date ) {
		$date = trim( $date );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$dates[ $date ] = true;
		}
	}
	ksort( $dates );
	return array_keys( $dates );
}

/**
 * Dates for storing (null when none).
 *
 * @param string[] $dates Y-m-d dates.
 * @return string|null
 */
function trp_ev_dates_join( $dates ) {
	$dates = trp_ev_dates_parse( implode( ',', (array) $dates ) );
	return $dates ? implode( ',', $dates ) : null;
}

/**
 * The event's nights that count as camping (all nights except non-camping ones).
 *
 * @param array $event Event row.
 * @return string[] Y-m-d dates.
 */
function trp_event_camping_nights( $event ) {
	$skip = isset( $event['non_camping_nights'] ) ? trp_ev_dates_parse( $event['non_camping_nights'] ) : array();
	return array_values( array_diff( trp_event_nights( $event ), $skip ) );
}

/**
 * The camping nights one person gets credit for: first to last night,
 * minus missed nights.
 *
 * @param array $event Event row.
 * @param array $row   Attendance row (first_night, last_night, missed_nights).
 * @return string[] Y-m-d dates.
 */
function trp_attendance_night_list( $event, $row ) {
	$missed = trp_ev_dates_parse( isset( $row['missed_nights'] ) ? $row['missed_nights'] : '' );
	$list   = array();
	foreach ( trp_event_camping_nights( $event ) as $night ) {
		if ( ( empty( $row['first_night'] ) || $night >= $row['first_night'] )
			&& ( empty( $row['last_night'] ) || $night <= $row['last_night'] )
			&& ! in_array( $night, $missed, true ) ) {
			$list[] = $night;
		}
	}
	return $list;
}

/**
 * Camping nights one person gets credit for at an event.
 *
 * @param array $event Event row.
 * @param array $row   Attendance row.
 * @return int
 */
function trp_attendance_nights( $event, $row ) {
	if ( 'present' !== $row['status'] ) {
		return 0;
	}
	return count( trp_attendance_night_list( $event, $row ) );
}

/**
 * Store the nights a person was there as first / last / missed nights.
 *
 * @param string[] $camping Event's camping nights.
 * @param string[] $there   Camping nights the person gets credit for.
 * @return array first_night, last_night, missed_nights (null = default), or null if none.
 */
function trp_attendance_nights_to_fields( $camping, $there ) {
	$there = array_values( array_intersect( $camping, $there ) );
	if ( ! $there ) {
		return null;
	}
	$lo     = $there[0];
	$hi     = $there[ count( $there ) - 1 ];
	$missed = array();
	foreach ( $camping as $night ) {
		if ( $night > $lo && $night < $hi && ! in_array( $night, $there, true ) ) {
			$missed[] = $night;
		}
	}
	return array(
		'first_night'   => $lo === $camping[0] ? null : $lo,
		'last_night'    => $hi === $camping[ count( $camping ) - 1 ] ? null : $hi,
		'missed_nights' => trp_ev_dates_join( $missed ),
	);
}

/**
 * Scouting season for the campouts page: September to August, e.g. 2026-27.
 *
 * @param string $date Y-m-d.
 * @return string
 */
function trp_event_season( $date ) {
	$year  = (int) substr( $date, 0, 4 );
	$month = (int) substr( $date, 5, 2 );
	$first = $month >= 9 ? $year : $year - 1;
	return $first . '-' . substr( (string) ( $first + 1 ), 2 );
}

/**
 * Dates as text: "July 18–24, 2028", "December 30, 2027 – January 2, 2028".
 *
 * @param string      $start Y-m-d.
 * @param string|null $end   Y-m-d.
 * @return string
 */
function trp_event_date_range( $start, $end ) {
	if ( ! $start ) {
		return '';
	}
	$s = strtotime( $start );
	$e = $end ? strtotime( $end ) : $s;
	if ( gmdate( 'Y-m-d', $s ) === gmdate( 'Y-m-d', $e ) ) {
		return date_i18n( 'F j, Y', $s );
	}
	if ( gmdate( 'Y-m', $s ) === gmdate( 'Y-m', $e ) ) {
		return date_i18n( 'F j', $s ) . '–' . date_i18n( 'j, Y', $e );
	}
	if ( gmdate( 'Y', $s ) === gmdate( 'Y', $e ) ) {
		return date_i18n( 'F j', $s ) . ' – ' . date_i18n( 'F j, Y', $e );
	}
	return date_i18n( 'F j, Y', $s ) . ' – ' . date_i18n( 'F j, Y', $e );
}

/**
 * Create or update the event tables (called from trp_create_tables()).
 *
 * @param string $charset Charset/collation clause.
 */
function trp_create_event_tables( $charset ) {
	$events     = trp_ev_table( 'events' );
	$attendance = trp_ev_table( 'attendance' );

	dbDelta(
		"CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(30) NOT NULL DEFAULT 'campout',
  title varchar(150) NOT NULL,
  start_date date NOT NULL,
  end_date date DEFAULT NULL,
  location varchar(100) DEFAULT NULL,
  city_state varchar(100) DEFAULT NULL,
  leader varchar(100) DEFAULT NULL,
  activities varchar(250) DEFAULT NULL,
  description text DEFAULT NULL,
  reg_link varchar(255) DEFAULT NULL,
  active_eligible tinyint(1) NOT NULL DEFAULT 1,
  show_on_campouts tinyint(1) NOT NULL DEFAULT 0,
  grand_slam tinyint(1) NOT NULL DEFAULT 0,
  ha_base varchar(45) DEFAULT NULL,
  expedition_code varchar(45) DEFAULT NULL,
  crew_photo varchar(100) DEFAULT NULL,
  photo_id bigint(20) unsigned DEFAULT NULL,
  location_id bigint(20) unsigned DEFAULT NULL,
  coords varchar(255) DEFAULT NULL,
  non_camping_nights varchar(255) DEFAULT NULL,
  hidden_roles varchar(255) DEFAULT NULL,
  attendance_status varchar(10) NOT NULL DEFAULT 'none',
  checkin_token varchar(64) DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY start_date (start_date),
  KEY type (type),
  KEY checkin_token (checkin_token)
) {$charset};"
	);

	dbDelta(
		"CREATE TABLE {$attendance} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  roster_id bigint(20) unsigned NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'registered',
  first_night date DEFAULT NULL,
  last_night date DEFAULT NULL,
  missed_nights varchar(255) DEFAULT NULL,
  checked_in_at datetime DEFAULT NULL,
  checked_out_at datetime DEFAULT NULL,
  note varchar(255) DEFAULT NULL,
  patrol_id bigint(20) unsigned DEFAULT NULL,
  source varchar(20) NOT NULL DEFAULT 'manual',
  updated_by bigint(20) unsigned DEFAULT NULL,
  updated_by_name varchar(100) DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY event_person (event_id,roster_id),
  KEY roster_id (roster_id)
) {$charset};"
	);

	// attendance.patrol_id: weekend patrol override; combined patrols (includes/event-patrols.php, 1.39.0).
	if ( function_exists( 'trp_create_event_patrol_tables' ) ) {
		trp_create_event_patrol_tables( $charset );
	}
}
