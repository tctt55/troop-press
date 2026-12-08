<?php
/**
 * TroopPress > Events > Import History: copies the old T55Events and
 * T55Attendance tables into trp_events / trp_attendance.
 *
 *   - Events keep their EventId as trp_events.id, so links and forms that use
 *     the old IDs still point at the same event. The IDs imported are kept in
 *     an option; an existing TroopPress event with one of those IDs that was
 *     not imported stops the import (it is never overwritten).
 *   - Attendance rows (one per person per night) become one record per person
 *     per event: status Present, first/last night from the dates, source
 *     "import". The event is taken from T55EventID, or else found by date and
 *     type. People are matched by BSA ID, else by name. A night missing in
 *     the middle (e.g. a night in the infirmary) becomes a missed night.
 *   - Troop meetings and swim tests are not imported (swim tests will become
 *     their own records).
 *   - The page always shows a dry run first. Running it again updates what it
 *     imported before and leaves anything entered in TroopPress alone.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Option holding the event IDs this import created. */
const TRP_HIST_IDS_OPTION = 'trp_hist_event_ids';

/**
 * The legacy table names (same database as WordPress, no prefix).
 *
 * @return string[] events, attendance
 */
function trp_hist_tables() {
	return apply_filters(
		'trp_hist_tables',
		array(
			'events'     => 'T55Events',
			'attendance' => 'T55Attendance',
		)
	);
}

function trp_hist_page_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-history-import' ) );
}

/* ----- Menu ----- */

/** Hidden page, reached from the "Import History" button on the Events list. */
function trp_hist_menu() {
	$hook = add_submenu_page(
		'',
		__( 'Import Event History', 'troop_press' ),
		__( 'Import Event History', 'troop_press' ),
		trp_admin_capability(),
		'trp-history-import',
		'trp_hist_render_page'
	);
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Import Event History', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_hist_menu', 20 );

/** Keep TroopPress > Events highlighted. */
function trp_hist_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-history-import' === $plugin_page ) {
		$submenu_file = 'trp-events'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-events';
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_hist_parent_file' );

/* ----- Reading the old tables ----- */

/**
 * Do the old tables exist? Row counts, or null when missing.
 *
 * @return array events => int|null, attendance => int|null
 */
function trp_hist_source_counts() {
	global $wpdb;
	$counts = array();
	foreach ( trp_hist_tables() as $key => $table ) {
		$exists         = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		$counts[ $key ] = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	return $counts;
}

/**
 * Old event type (also the attendance EventType, minus "(Night 1)") to a TroopPress type.
 *
 * @param string $type Old type.
 * @return string
 */
function trp_hist_map_type( $type ) {
	$key   = trim( preg_replace( '/\s*\(night \d+\)\s*$/i', '', strtolower( trim( (string) $type ) ) ) );
	$key   = preg_replace( '/[^a-z0-9]+/', '_', $key );
	$types = trp_event_types();
	return isset( $types[ $key ] ) ? $key : 'other';
}

/** Blank strings, "N/A" and the like become null. */
function trp_hist_text( $value, $max ) {
	$value = trim( (string) $value );
	if ( '' === $value || in_array( strtolower( $value ), array( 'n/a', 'na', 'none', 'null' ), true ) ) {
		return null;
	}
	return mb_substr( $value, 0, $max );
}

/**
 * One old event as a trp_events row.
 *
 * @param array $old T55Events row.
 * @return array { data: array, warnings: string[] }
 */
function trp_hist_map_event( $old ) {
	$warnings = array();

	// Title: EventTitle if set, else the description without its "2023-01 " prefix.
	$title = trp_hist_text( $old['EventTitle'], 150 );
	if ( null === $title ) {
		$title = trp_hist_text( preg_replace( '/^\d{4}(-\d{1,2})?\s+/', '', (string) $old['EventDescription'] ), 150 );
	}
	if ( null === $title ) {
		$title = __( '(untitled)', 'troop_press' );
	}

	$start = $old['StartDate'];
	if ( empty( $start ) || '0000-00-00' === $start ) {
		$year  = (int) $old['EventYear'];
		$start = $year > 1900 ? sprintf( '%04d-01-01', $year ) : '2000-01-01';
		/* translators: %s: date used */
		$warnings[] = sprintf( __( 'No start date in the old data; set to %s. Edit the event to fix it.', 'troop_press' ), $start );
	}
	$end = ( empty( $old['EndDate'] ) || '0000-00-00' === $old['EndDate'] ) ? null : $old['EndDate'];
	if ( $end && $end < $start ) {
		$warnings[] = __( 'The end date was before the start date, so it was left blank.', 'troop_press' );
		$end        = null;
	}

	// High adventure base, from the location.
	$location = trp_hist_text( $old['EventLoc'], 100 );
	$base     = null;
	foreach ( array_keys( trp_ha_bases() ) as $name ) {
		if ( $location && 0 === stripos( $location, $name ) ) {
			$base = $name;
			break;
		}
	}

	return array(
		'data'     => array(
			'type'             => trp_hist_map_type( $old['EventType'] ),
			'title'            => $title,
			'start_date'       => $start,
			'end_date'         => $end,
			'location'         => $location,
			'city_state'       => trp_hist_text( $old['EventCityState'], 100 ),
			'leader'           => trp_hist_text( $old['CampmasterLeader'], 100 ),
			'activities'       => trp_hist_text( $old['Activities'], 250 ),
			'reg_link'         => trp_hist_text( $old['RegLink'], 255 ),
			'active_eligible'  => (int) ! empty( $old['T55ActiveEligible'] ),
			'show_on_campouts' => (int) ! empty( $old['DispCampPg'] ),
			'grand_slam'       => (int) ! empty( $old['TCGSEligible'] ),
			'ha_base'          => $base,
			'expedition_code'  => trp_hist_text( $old['ExpedCode'], 45 ),
			'crew_photo'       => trp_hist_text( $old['CrewPhotoFileName'], 100 ),
		),
		'warnings' => $warnings,
	);
}

/** Lowercase "first last" for name matching. */
function trp_hist_name_key( $name ) {
	return mb_strtolower( trim( preg_replace( '/\s+/u', ' ', (string) $name ) ) );
}

/**
 * Split "First Middle Last" into first and last (the last word is the last name).
 *
 * @param string $name Full name.
 * @return array|null first_name, last_name
 */
function trp_hist_split_name( $name ) {
	$name = trp_import_clean_name( $name );
	$pos  = mb_strrpos( $name, ' ' );
	if ( false === $pos ) {
		return null;
	}
	return array(
		'first_name' => mb_substr( mb_substr( $name, 0, $pos ), 0, 100 ),
		'last_name'  => mb_substr( mb_substr( $name, $pos + 1 ), 0, 100 ),
	);
}

/* ----- The plan (dry run) ----- */

/**
 * Work out everything the import would do. Writes nothing.
 *
 * @return array|WP_Error
 */
function trp_hist_build_plan() {
	global $wpdb;

	$counts = trp_hist_source_counts();
	if ( null === $counts['events'] || null === $counts['attendance'] ) {
		return new WP_Error( 'trp_hist', __( 'The old T55Events and T55Attendance tables were not found in this database.', 'troop_press' ) );
	}

	$src      = trp_hist_tables();
	$events_t = trp_ev_table( 'events' );
	$att_t    = trp_ev_table( 'attendance' );
	$roster_t = $wpdb->prefix . 'trp_roster';
	$imported = array_map( 'intval', (array) get_option( TRP_HIST_IDS_OPTION, array() ) );
	$imported = array_flip( $imported );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$old_events = $wpdb->get_results( "SELECT * FROM `{$src['events']}` ORDER BY EventId", ARRAY_A );
	$old_rows   = $wpdb->get_results( "SELECT * FROM `{$src['attendance']}` ORDER BY EventDate", ARRAY_A );
	$existing   = $wpdb->get_results( "SELECT * FROM {$events_t}", OBJECT_K );
	$people     = $wpdb->get_results( "SELECT id, bsa_id, first_name, last_name, goes_by FROM {$roster_t}", ARRAY_A );
	$att_rows   = $wpdb->get_results( "SELECT id, event_id, roster_id, status, first_night, last_night, missed_nights, source FROM {$att_t}", ARRAY_A );
	// phpcs:enable

	$plan = array(
		'counts'     => $counts,
		'events'     => array(), // id => { data, action, warnings, title_old }
		'conflicts'  => array(), // id => existing title
		'records'    => array(), // "event|roster" => record
		'skipped'    => array(
			'meetings' => 0,
			'swim'     => 0,
		),
		'no_event'   => array(), // "date|type" => { date, type, rows }
		'unknown'    => array(), // key => { bsa, name, rows, events, last, addable }
		'notes'      => array(), // event id => string[]
		'att_counts' => array(
			'new'       => 0,
			'update'    => 0,
			'same'      => 0,
			'kept'      => 0,
			'new_lock'  => 0,
		),
	);

	/* Events. */
	foreach ( $old_events as $old ) {
		$id     = (int) $old['EventId'];
		$mapped = trp_hist_map_event( $old );
		$action = 'new';
		if ( isset( $existing[ $id ] ) ) {
			if ( ! isset( $imported[ $id ] ) ) {
				$plan['conflicts'][ $id ] = $existing[ $id ]->title;
				$action                   = 'conflict';
			} else {
				$action = 'same';
				foreach ( $mapped['data'] as $field => $value ) {
					if ( (string) $existing[ $id ]->$field !== (string) $value ) {
						$action = 'update';
						break;
					}
				}
			}
		}
		$plan['events'][ $id ] = array(
			'data'     => $mapped['data'],
			'action'   => $action,
			'warnings' => $mapped['warnings'],
			'old'      => $old['EventDescription'],
		);
	}

	/* People. */
	$by_bsa  = array();
	$by_name = array();
	foreach ( $people as $p ) {
		if ( $p['bsa_id'] ) {
			$by_bsa[ (string) (int) $p['bsa_id'] ] = (int) $p['id'];
		}
		$by_name[ trp_hist_name_key( $p['first_name'] . ' ' . $p['last_name'] ) ][ (int) $p['id'] ] = true;
		if ( $p['goes_by'] ) {
			$by_name[ trp_hist_name_key( $p['goes_by'] . ' ' . $p['last_name'] ) ][ (int) $p['id'] ] = true;
		}
	}
	$find_name = function ( $name ) use ( $by_name ) {
		$key = trp_hist_name_key( $name );
		return ( '' !== $key && isset( $by_name[ $key ] ) && 1 === count( $by_name[ $key ] ) ) ? (int) key( $by_name[ $key ] ) : 0;
	};

	// Names for BSA IDs, from any row that has one.
	$names = array();
	foreach ( $old_rows as $row ) {
		$a = trim( (string) $row['Attendee'] );
		if ( ctype_digit( $a ) && trim( (string) $row['ScoutFullName'] ) !== '' ) {
			$names[ (string) (int) $a ] = trim( $row['ScoutFullName'] );
		}
	}

	// Events by type, for rows without an event ID.
	$by_type = array();
	foreach ( $plan['events'] as $id => $ev ) {
		$by_type[ $ev['data']['type'] ][ $id ] = $ev['data'];
	}

	/* Attendance rows: group into one record per event and person. */
	$groups = array();
	foreach ( $old_rows as $row ) {
		$type_raw = (string) $row['EventType'];
		if ( 0 === stripos( $type_raw, 'Troop Meeting' ) ) {
			++$plan['skipped']['meetings'];
			continue;
		}
		if ( 0 === stripos( $type_raw, 'Swim Test' ) ) {
			++$plan['skipped']['swim'];
			continue;
		}
		$date = $row['EventDate'];

		// Which event.
		$event_id = (int) $row['T55EventID'];
		if ( $event_id <= 0 || ! isset( $plan['events'][ $event_id ] ) ) {
			$event_id = 0;
			$type     = trp_hist_map_type( $type_raw );
			$found    = array();
			foreach ( isset( $by_type[ $type ] ) ? $by_type[ $type ] : array() as $id => $data ) {
				$end = $data['end_date'] ? $data['end_date'] : $data['start_date'];
				if ( $date && $date >= $data['start_date'] && $date <= $end ) {
					$found[] = $id;
				}
			}
			if ( 1 === count( $found ) ) {
				$event_id = $found[0];
			}
		}
		if ( ! $event_id ) {
			$key = $date . '|' . $type_raw;
			if ( ! isset( $plan['no_event'][ $key ] ) ) {
				$plan['no_event'][ $key ] = array(
					'date' => $date,
					'type' => $type_raw,
					'rows' => 0,
				);
			}
			++$plan['no_event'][ $key ]['rows'];
			continue;
		}

		// Which person.
		$attendee  = trim( (string) $row['Attendee'] );
		$roster_id = 0;
		if ( ctype_digit( $attendee ) ) {
			$bsa       = (string) (int) $attendee;
			$roster_id = isset( $by_bsa[ $bsa ] ) ? $by_bsa[ $bsa ] : 0;
			$name      = isset( $names[ $bsa ] ) ? $names[ $bsa ] : '';
			if ( ! $roster_id && '' !== $name ) {
				$roster_id = $find_name( $name );
			}
			$unknown_key = 'bsa:' . $bsa;
		} else {
			$bsa       = '';
			$name      = '' !== $attendee ? $attendee : trim( (string) $row['ScoutFullName'] );
			$roster_id = $find_name( $name );
			$unknown_key = 'name:' . trp_hist_name_key( $name );
		}
		if ( ! $roster_id ) {
			if ( ! isset( $plan['unknown'][ $unknown_key ] ) ) {
				$plan['unknown'][ $unknown_key ] = array(
					'bsa'     => $bsa,
					'name'    => $name,
					'rows'    => 0,
					'events'  => array(),
					'last'    => '',
					'addable' => '' !== $bsa && (int) $bsa <= 2147483647 && null !== trp_hist_split_name( $name ),
				);
			}
			$u            = &$plan['unknown'][ $unknown_key ];
			$u['rows']   += 1;
			$u['events'][ $event_id ] = true;
			$u['last']    = max( $u['last'], (string) $date );
			unset( $u );
			continue;
		}

		$gkey = $event_id . '|' . $roster_id;
		if ( ! isset( $groups[ $gkey ] ) ) {
			$groups[ $gkey ] = array(
				'event_id'  => $event_id,
				'roster_id' => $roster_id,
				'dates'     => array(),
				'created'   => null,
			);
		}
		if ( $date ) {
			$groups[ $gkey ]['dates'][ $date ] = true;
		}
		if ( ! empty( $row['ImportDateTime'] ) && ( null === $groups[ $gkey ]['created'] || $row['ImportDateTime'] < $groups[ $gkey ]['created'] ) ) {
			$groups[ $gkey ]['created'] = $row['ImportDateTime'];
		}
	}

	/* Turn each group's dates into first / last / missed nights. */
	$outside = array(); // event id => date => rows outside the event's dates.
	$covered = array(); // event id => night => true (someone was there).
	foreach ( $groups as $gkey => $g ) {
		$event = $plan['events'][ $g['event_id'] ]['data'];
		// Non-camping nights set in TroopPress since an earlier import are respected.
		$event['non_camping_nights'] = isset( $existing[ $g['event_id'] ] ) ? $existing[ $g['event_id'] ]->non_camping_nights : null;
		$nights  = trp_event_nights( $event );
		$camping = trp_event_camping_nights( $event );
		$end     = $event['end_date'] ? $event['end_date'] : $event['start_date'];
		$in      = array();
		foreach ( array_keys( $g['dates'] ) as $date ) {
			if ( $date < $event['start_date'] || $date > $end ) {
				$outside[ $g['event_id'] ][ $date ] = isset( $outside[ $g['event_id'] ][ $date ] ) ? $outside[ $g['event_id'] ][ $date ] + 1 : 1;
				continue;
			}
			// The day you come home counts as the last night (some old records list it).
			$night                                 = min( $date, $nights ? end( $nights ) : $date );
			$in[]                                  = $night;
			$covered[ $g['event_id'] ][ $night ] = true;
		}

		$status = 'present';
		$fields = array(
			'first_night'   => null,
			'last_night'    => null,
			'missed_nights' => null,
		);
		if ( $camping ) {
			$there = trp_attendance_nights_to_fields( $camping, $in );
			if ( $there ) {
				$fields = $there;
				if ( $fields['missed_nights'] ) {
					$plan['notes'][ $g['event_id'] ][] = 'gap';
				}
			} elseif ( $in ) {
				$status = 'day_only'; // Only there on non-camping nights.
			}
		}

		$plan['records'][ $gkey ] = array(
			'event_id'  => $g['event_id'],
			'roster_id' => $g['roster_id'],
			'status'    => $status,
			'created'   => $g['created'],
			'action'    => 'new',
		) + $fields;
	}
	foreach ( $outside as $event_id => $dates ) {
		ksort( $dates );
		$plan['notes'][ $event_id ][] = array( 'outside' => $dates );
	}
	// Nights nobody was there: a hotel night, or wrong event dates?
	foreach ( $covered as $event_id => $there ) {
		$event                       = $plan['events'][ $event_id ]['data'];
		$event['non_camping_nights'] = isset( $existing[ $event_id ] ) ? $existing[ $event_id ]->non_camping_nights : null;
		$empty                       = array_diff( trp_event_camping_nights( $event ), array_keys( $there ) );
		if ( $empty ) {
			$plan['notes'][ $event_id ][] = array( 'empty' => array_values( $empty ) );
		}
	}

	/* Compare with attendance already in TroopPress. */
	$current = array();
	foreach ( $att_rows as $a ) {
		$current[ $a['event_id'] . '|' . $a['roster_id'] ] = $a;
	}
	$events_with_att = array();
	foreach ( $plan['records'] as $gkey => &$rec ) {
		$events_with_att[ $rec['event_id'] ] = true;
		if ( isset( $current[ $gkey ] ) ) {
			$cur = $current[ $gkey ];
			if ( 'import' !== $cur['source'] ) {
				$rec['action'] = 'kept';
			} elseif ( $cur['status'] === $rec['status'] && (string) $cur['first_night'] === (string) $rec['first_night'] && (string) $cur['last_night'] === (string) $rec['last_night'] && (string) $cur['missed_nights'] === (string) $rec['missed_nights'] ) {
				$rec['action'] = 'same';
			} else {
				$rec['action'] = 'update';
			}
		}
		++$plan['att_counts'][ $rec['action'] ];
	}
	unset( $rec );

	// Past events that get attendance and have none taken yet will be locked.
	$today = current_time( 'Y-m-d' );
	foreach ( array_keys( $events_with_att ) as $id ) {
		$data  = $plan['events'][ $id ]['data'];
		$state = isset( $existing[ $id ] ) ? $existing[ $id ]->attendance_status : 'none';
		if ( 'none' === $state && ( $data['end_date'] ? $data['end_date'] : $data['start_date'] ) < $today ) {
			++$plan['att_counts']['new_lock'];
		}
	}
	$plan['events_with_att'] = $events_with_att;

	uasort(
		$plan['unknown'],
		function ( $a, $b ) {
			return strcmp( $b['last'], $a['last'] );
		}
	);
	ksort( $plan['no_event'] );

	return $plan;
}

/* ----- Running it ----- */

/**
 * Add the chosen unknown people to the roster as alumni.
 *
 * @param array    $plan From trp_hist_build_plan().
 * @param string[] $keys Unknown-person keys to add.
 * @return int Added.
 */
function trp_hist_add_people( $plan, $keys ) {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_roster';
	$now   = current_time( 'mysql', true );
	$added = 0;
	foreach ( $keys as $key ) {
		if ( ! isset( $plan['unknown'][ $key ] ) || ! $plan['unknown'][ $key ]['addable'] ) {
			continue;
		}
		$u     = $plan['unknown'][ $key ];
		$split = trp_hist_split_name( $u['name'] );
		$ok    = $wpdb->insert(
			$table,
			array(
				'member_type' => 'youth',
				'status'      => 'alumni',
				'bsa_id'      => (int) $u['bsa'],
				'first_name'  => $split['first_name'],
				'last_name'   => $split['last_name'],
				'created_at'  => $now,
				'updated_at'  => $now,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		if ( $ok ) {
			++$added;
		}
	}
	return $added;
}

/**
 * Write events and attendance from a fresh plan.
 *
 * @param array $plan From trp_hist_build_plan().
 * @return array Counts and errors.
 */
function trp_hist_apply( $plan ) {
	global $wpdb;
	$events_t = trp_ev_table( 'events' );
	$att_t    = trp_ev_table( 'attendance' );
	$now      = current_time( 'mysql', true );
	$user     = get_current_user_id();
	$result   = array(
		'events_new'    => 0,
		'events_update' => 0,
		'att_new'       => 0,
		'att_update'    => 0,
		'locked'        => 0,
		'errors'        => array(),
	);

	$formats = array(
		'id'               => '%d',
		'active_eligible'  => '%d',
		'show_on_campouts' => '%d',
		'grand_slam'       => '%d',
	);
	$fmt     = function ( $data ) use ( $formats ) {
		$out = array();
		foreach ( array_keys( $data ) as $field ) {
			$out[] = isset( $formats[ $field ] ) ? $formats[ $field ] : '%s';
		}
		return $out;
	};

	$ids = array_map( 'intval', (array) get_option( TRP_HIST_IDS_OPTION, array() ) );
	foreach ( $plan['events'] as $id => $ev ) {
		if ( 'new' === $ev['action'] ) {
			$data = array( 'id' => $id ) + $ev['data'] + array(
				'attendance_status' => 'none',
				'created_at'        => $now,
				'updated_at'        => $now,
			);
			if ( $wpdb->insert( $events_t, $data, $fmt( $data ) ) ) {
				++$result['events_new'];
				$ids[] = $id;
			} else {
				/* translators: 1: event ID, 2: database error */
				$result['errors'][] = sprintf( __( 'Event %1$d: %2$s', 'troop_press' ), $id, $wpdb->last_error );
			}
		} elseif ( 'update' === $ev['action'] ) {
			$data = $ev['data'] + array( 'updated_at' => $now );
			if ( false !== $wpdb->update( $events_t, $data, array( 'id' => $id ), $fmt( $data ), array( '%d' ) ) ) {
				++$result['events_update'];
			} else {
				/* translators: 1: event ID, 2: database error */
				$result['errors'][] = sprintf( __( 'Event %1$d: %2$s', 'troop_press' ), $id, $wpdb->last_error );
			}
		}
	}
	update_option( TRP_HIST_IDS_OPTION, array_values( array_unique( $ids ) ), false );

	foreach ( $plan['records'] as $rec ) {
		if ( 'new' === $rec['action'] ) {
			$created = $rec['created'] ? get_gmt_from_date( $rec['created'] ) : $now;
			$ok      = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$att_t} (event_id, roster_id, status, first_night, last_night, missed_nights, source, updated_by, created_at, updated_at) VALUES (%d, %d, %s, NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), 'import', %d, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$rec['event_id'],
					$rec['roster_id'],
					$rec['status'],
					(string) $rec['first_night'],
					(string) $rec['last_night'],
					(string) $rec['missed_nights'],
					$user,
					$created,
					$now
				)
			);
			if ( $ok ) {
				++$result['att_new'];
			} else {
				$result['errors'][] = $wpdb->last_error;
			}
		} elseif ( 'update' === $rec['action'] ) {
			$ok = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$att_t} SET status = %s, first_night = NULLIF(%s, ''), last_night = NULLIF(%s, ''), missed_nights = NULLIF(%s, ''), updated_by = %d, updated_at = %s WHERE event_id = %d AND roster_id = %d AND source = 'import'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$rec['status'],
					(string) $rec['first_night'],
					(string) $rec['last_night'],
					(string) $rec['missed_nights'],
					$user,
					$now,
					$rec['event_id'],
					$rec['roster_id']
				)
			);
			if ( false !== $ok ) {
				++$result['att_update'];
			} else {
				$result['errors'][] = $wpdb->last_error;
			}
		}
	}

	// Lock past events that now have their (old) attendance.
	$today = current_time( 'Y-m-d' );
	foreach ( array_keys( $plan['events_with_att'] ) as $id ) {
		$result['locked'] += (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$events_t} SET attendance_status = 'locked' WHERE id = %d AND attendance_status = 'none' AND COALESCE(end_date, start_date) < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id,
				$today
			)
		);
	}

	return $result;
}

function trp_hist_handle_run() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_hist_run' );
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	$plan = trp_hist_build_plan();
	if ( is_wp_error( $plan ) || $plan['conflicts'] ) {
		wp_safe_redirect( trp_hist_page_url() );
		exit;
	}

	$add   = isset( $_POST['add_people'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['add_people'] ) ) : array();
	$added = $add ? trp_hist_add_people( $plan, $add ) : 0;
	if ( $added ) {
		$plan = trp_hist_build_plan(); // Their attendance now matches.
	}

	$result                 = trp_hist_apply( $plan );
	$result['people_added'] = $added;
	set_transient( 'trp_hist_result_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );

	wp_safe_redirect( trp_hist_page_url( array( 'step' => 'done' ) ) );
	exit;
}
add_action( 'admin_post_trp_hist_run', 'trp_hist_handle_run' );

/* ----- Screens ----- */

function trp_hist_render_page() {
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Import Event History', 'troop_press' ) . '</h1>';

	$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'done' === $step && trp_hist_render_done() ) {
		echo '</div>';
		return;
	}
	trp_hist_render_dry_run();
	echo '</div>';
}

function trp_hist_render_done() {
	$key    = 'trp_hist_result_' . get_current_user_id();
	$result = get_transient( $key );
	if ( ! is_array( $result ) ) {
		return false;
	}
	delete_transient( $key );
	$lines = array(
		/* translators: %d: count */
		sprintf( _n( '%d event added.', '%d events added.', $result['events_new'], 'troop_press' ), $result['events_new'] ),
		/* translators: %d: count */
		sprintf( _n( '%d event updated.', '%d events updated.', $result['events_update'], 'troop_press' ), $result['events_update'] ),
		/* translators: %d: count */
		sprintf( _n( '%d attendance record added.', '%d attendance records added.', $result['att_new'], 'troop_press' ), $result['att_new'] ),
		/* translators: %d: count */
		sprintf( _n( '%d attendance record updated.', '%d attendance records updated.', $result['att_update'], 'troop_press' ), $result['att_update'] ),
		/* translators: %d: count */
		sprintf( _n( '%d person added to the roster as alumni.', '%d people added to the roster as alumni.', $result['people_added'], 'troop_press' ), $result['people_added'] ),
		/* translators: %d: count */
		sprintf( _n( '%d past event had its attendance locked.', '%d past events had their attendance locked.', $result['locked'], 'troop_press' ), $result['locked'] ),
	);
	?>
	<div class="notice notice-success">
		<p><strong><?php esc_html_e( 'The history import is done.', 'troop_press' ); ?></strong></p>
		<ul style="list-style:disc;padding-left:1.5em;">
			<?php foreach ( $lines as $line ) : ?>
				<li><?php echo esc_html( $line ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php if ( $result['errors'] ) : ?>
		<div class="notice notice-error">
			<p><strong><?php esc_html_e( 'Some rows could not be saved:', 'troop_press' ); ?></strong></p>
			<ul style="list-style:disc;padding-left:1.5em;">
				<?php foreach ( array_slice( $result['errors'], 0, 50 ) as $error ) : ?>
					<li><?php echo esc_html( $error ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>
	<p>
		<a href="<?php echo esc_url( trp_admin_url( 'events', array( 'view' => 'all' ) ) ); ?>" class="button button-primary"><?php esc_html_e( 'View Events', 'troop_press' ); ?></a>
		<a href="<?php echo esc_url( trp_hist_page_url() ); ?>" class="button"><?php esc_html_e( 'Check again', 'troop_press' ); ?></a>
	</p>
	<?php
	return true;
}

function trp_hist_render_dry_run() {
	$plan = trp_hist_build_plan();
	if ( is_wp_error( $plan ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html( $plan->get_error_message() ) . '</p></div>';
		return;
	}

	$ev_counts = array_count_values( wp_list_pluck( $plan['events'], 'action' ) );
	$ev_count  = function ( $action ) use ( $ev_counts ) {
		return isset( $ev_counts[ $action ] ) ? (int) $ev_counts[ $action ] : 0;
	};
	$ac         = $plan['att_counts'];
	$unknown_rows = array_sum( wp_list_pluck( $plan['unknown'], 'rows' ) );
	$no_event_rows = array_sum( wp_list_pluck( $plan['no_event'], 'rows' ) );
	$types      = trp_event_types();
	$addable    = array_filter( wp_list_pluck( $plan['unknown'], 'addable' ) );
	?>
	<p>
		<?php
		printf(
			/* translators: 1: events table, 2: event count, 3: attendance table, 4: row count */
			esc_html__( 'Reading %1$s (%2$s events) and %3$s (%4$s rows). This is a dry run: nothing has been saved. Review it, then click Import.', 'troop_press' ),
			'<code>' . esc_html( trp_hist_tables()['events'] ) . '</code>',
			esc_html( number_format_i18n( $plan['counts']['events'] ) ),
			'<code>' . esc_html( trp_hist_tables()['attendance'] ) . '</code>',
			esc_html( number_format_i18n( $plan['counts']['attendance'] ) )
		);
		?>
	</p>

	<?php if ( $plan['conflicts'] ) : ?>
		<div class="notice notice-error inline">
			<p><strong><?php esc_html_e( 'These event IDs are already used by events created in TroopPress, so the import cannot keep the old IDs. Nothing will be imported until they are moved or deleted:', 'troop_press' ); ?></strong></p>
			<ul style="list-style:disc;padding-left:1.5em;">
				<?php foreach ( $plan['conflicts'] as $id => $title ) : ?>
					<li>
						<?php
						/* translators: 1: event ID, 2: TroopPress event title, 3: old event description */
						printf( esc_html__( 'ID %1$d: "%2$s" in TroopPress, "%3$s" in the old table', 'troop_press' ), (int) $id, esc_html( $title ), esc_html( $plan['events'][ $id ]['old'] ) );
						?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<table class="widefat striped" style="max-width:560px;margin:1em 0 1.5em;">
		<tbody>
			<tr><th colspan="2"><strong><?php esc_html_e( 'Events', 'troop_press' ); ?></strong></th></tr>
			<tr><td><?php esc_html_e( 'New events (keeping their old IDs)', 'troop_press' ); ?></td><td><strong><?php echo (int) $ev_count( 'new' ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Imported before, will be updated', 'troop_press' ); ?></td><td><strong><?php echo (int) $ev_count( 'update' ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Imported before, unchanged', 'troop_press' ); ?></td><td><strong><?php echo (int) $ev_count( 'same' ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Conflicting IDs', 'troop_press' ); ?></td><td><strong><?php echo (int) $ev_count( 'conflict' ); ?></strong></td></tr>
			<tr><th colspan="2"><strong><?php esc_html_e( 'Attendance (one record per person per event)', 'troop_press' ); ?></strong></th></tr>
			<tr><td><?php esc_html_e( 'New records', 'troop_press' ); ?></td><td><strong><?php echo esc_html( number_format_i18n( $ac['new'] ) ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Imported before, will be updated', 'troop_press' ); ?></td><td><strong><?php echo esc_html( number_format_i18n( $ac['update'] ) ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Imported before, unchanged', 'troop_press' ); ?></td><td><strong><?php echo esc_html( number_format_i18n( $ac['same'] ) ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Already entered in TroopPress (left alone)', 'troop_press' ); ?></td><td><strong><?php echo esc_html( number_format_i18n( $ac['kept'] ) ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Past events whose attendance will be locked', 'troop_press' ); ?></td><td><strong><?php echo (int) $ac['new_lock']; ?></strong></td></tr>
			<tr><th colspan="2"><strong><?php esc_html_e( 'Old rows not imported', 'troop_press' ); ?></strong></th></tr>
			<tr><td><?php esc_html_e( 'Troop meetings', 'troop_press' ); ?></td><td><strong><?php echo esc_html( number_format_i18n( $plan['skipped']['meetings'] ) ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Swim tests (kept for swim test records)', 'troop_press' ); ?></td><td><strong><?php echo esc_html( number_format_i18n( $plan['skipped']['swim'] ) ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'No matching event', 'troop_press' ); ?></td><td><strong><?php echo esc_html( number_format_i18n( $no_event_rows ) ); ?></strong></td></tr>
			<tr><td><?php esc_html_e( 'Person not on the roster', 'troop_press' ); ?></td><td><strong><?php echo esc_html( number_format_i18n( $unknown_rows ) ); ?></strong> <?php /* translators: %d: people */ printf( esc_html__( '(%d people)', 'troop_press' ), count( $plan['unknown'] ) ); ?></td></tr>
		</tbody>
	</table>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_hist_run">
		<?php wp_nonce_field( 'trp_hist_run' ); ?>

		<?php if ( $plan['unknown'] ) : ?>
			<h2>
				<?php
				/* translators: %d: number of people */
				printf( esc_html__( 'Not on the roster (%d)', 'troop_press' ), count( $plan['unknown'] ) );
				?>
			</h2>
			<p><?php esc_html_e( 'Their attendance is skipped unless they are on the roster. Ticked people are added to the roster as alumni scouts (name and BSA ID only) so their history is kept. People with no name in the old data cannot be added here: add them to the roster yourself, then run the import again.', 'troop_press' ); ?></p>
			<?php if ( $addable ) : ?>
				<p><label><input type="checkbox" checked onchange="document.querySelectorAll('.trp-hist-add').forEach(function(c){c.checked=this.checked;},this);"> <?php esc_html_e( 'Tick / untick all', 'troop_press' ); ?></label></p>
			<?php endif; ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th class="check-column"></th>
						<th><?php esc_html_e( 'BSA ID', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Name in the old data', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Events', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Last seen', 'troop_press' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $plan['unknown'] as $key => $u ) : ?>
						<tr>
							<th scope="row" class="check-column">
								<?php if ( $u['addable'] ) : ?>
									<input type="checkbox" class="trp-hist-add" name="add_people[]" value="<?php echo esc_attr( $key ); ?>" checked aria-label="<?php echo esc_attr( $u['name'] ); ?>">
								<?php endif; ?>
							</th>
							<td><?php echo esc_html( '' !== $u['bsa'] ? $u['bsa'] : '—' ); ?></td>
							<td><?php echo '' !== $u['name'] ? esc_html( $u['name'] ) : '<em>' . esc_html__( 'no name', 'troop_press' ) . '</em>'; ?></td>
							<td><?php echo (int) count( $u['events'] ); ?></td>
							<td><?php echo esc_html( $u['last'] ? mysql2date( get_option( 'date_format' ), $u['last'] ) : '—' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( $plan['no_event'] ) : ?>
			<h2><?php esc_html_e( 'Rows with no matching event', 'troop_press' ); ?></h2>
			<p><?php esc_html_e( 'These rows have no event ID and no event of the same type covers their date. Add the event (or fix its dates) and run the import again.', 'troop_press' ); ?></p>
			<table class="widefat striped" style="max-width:560px;">
				<thead><tr><th><?php esc_html_e( 'Date', 'troop_press' ); ?></th><th><?php esc_html_e( 'Type', 'troop_press' ); ?></th><th><?php esc_html_e( 'Rows', 'troop_press' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $plan['no_event'] as $ne ) : ?>
						<tr><td><?php echo esc_html( $ne['date'] ? $ne['date'] : '—' ); ?></td><td><?php echo esc_html( $ne['type'] ); ?></td><td><?php echo (int) $ne['rows']; ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Events', 'troop_press' ); ?></h2>
		<p><?php esc_html_e( 'Notes flag dates that fall outside the event (not counted as nights), nights nobody was there, and people who missed nights in the middle.', 'troop_press' ); ?></p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'ID', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Title', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Type', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Dates', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'People', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Action', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Notes', 'troop_press' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$per_event = array();
				foreach ( $plan['records'] as $rec ) {
					$per_event[ $rec['event_id'] ] = isset( $per_event[ $rec['event_id'] ] ) ? $per_event[ $rec['event_id'] ] + 1 : 1;
				}
				$actions = array(
					'new'      => __( 'Add', 'troop_press' ),
					'update'   => __( 'Update', 'troop_press' ),
					'same'     => __( 'Unchanged', 'troop_press' ),
					'conflict' => __( 'ID in use', 'troop_press' ),
				);
				uasort(
					$plan['events'],
					function ( $a, $b ) {
						return strcmp( $b['data']['start_date'], $a['data']['start_date'] );
					}
				);
				foreach ( $plan['events'] as $id => $ev ) :
					$notes = $ev['warnings'];
					$gaps  = 0;
					foreach ( isset( $plan['notes'][ $id ] ) ? $plan['notes'][ $id ] : array() as $note ) {
						if ( 'gap' === $note ) {
							++$gaps;
						} elseif ( isset( $note['empty'] ) ) {
							$parts = array();
							foreach ( $note['empty'] as $date ) {
								$parts[] = date_i18n( 'M j', strtotime( $date ) );
							}
							/* translators: %s: dates */
							$notes[] = sprintf( __( 'Nobody was there the night of %s: a non-camping night (hotel), or are the event dates off? Set non-camping nights on the event page after importing.', 'troop_press' ), implode( ', ', $parts ) );
						} elseif ( isset( $note['outside'] ) ) {
							$parts = array();
							foreach ( $note['outside'] as $date => $n ) {
								$parts[] = $date . ' (' . $n . ')';
							}
							/* translators: %s: dates with row counts */
							$notes[] = sprintf( __( 'Dates outside the event: %s', 'troop_press' ), implode( ', ', $parts ) );
						}
					}
					if ( $gaps ) {
						/* translators: %d: number of people */
						$notes[] = sprintf( _n( '%d person missed nights in the middle (recorded as missed nights).', '%d people missed nights in the middle (recorded as missed nights).', $gaps, 'troop_press' ), $gaps );
					}
					?>
					<tr>
						<td><?php echo (int) $id; ?></td>
						<td><?php echo esc_html( $ev['data']['title'] ); ?></td>
						<td><?php echo esc_html( isset( $types[ $ev['data']['type'] ] ) ? $types[ $ev['data']['type'] ] : $ev['data']['type'] ); ?></td>
						<td><?php echo esc_html( trp_event_date_range( $ev['data']['start_date'], $ev['data']['end_date'] ) ); ?></td>
						<td><?php echo isset( $per_event[ $id ] ) ? (int) $per_event[ $id ] : '—'; ?></td>
						<td><?php echo esc_html( $actions[ $ev['action'] ] ); ?></td>
						<td><?php echo $notes ? esc_html( implode( ' ', $notes ) ) : ''; ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p class="submit">
			<?php
			submit_button(
				__( 'Import', 'troop_press' ),
				'primary',
				'submit',
				false,
				$plan['conflicts'] ? array( 'disabled' => 'disabled' ) : null
			);
			?>
			<a href="<?php echo esc_url( trp_admin_url( 'events' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Back to Events', 'troop_press' ); ?></a>
		</p>
	</form>
	<?php
}
