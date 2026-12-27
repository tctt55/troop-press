<?php
/**
 * Doubleknot registrations: upload an event's registration export (CSV),
 * match each registrant to the roster by first and last name, review, and
 * mark them Registered on the attendance sheet.
 *
 * Columns are found by their headings, so they can move around. Every row
 * reviewed is remembered for the event, so a newer export uploaded later
 * shows only rows that are new or whose registration changed.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/* ----- Storage ----- */

/**
 * Rows already reviewed for an event.
 *
 * @param int $event_id Event ID.
 * @return array { rows: key => { state, rid, name, kept? }, at: timestamp, file: string }
 */
function trp_dk_seen( $event_id ) {
	$seen = get_option( 'trp_dk_seen_' . (int) $event_id, array() );
	return ( is_array( $seen ) ? $seen : array() ) + array(
		'rows' => array(),
		'at'   => 0,
		'file' => '',
	);
}

function trp_dk_save_seen( $event_id, $seen ) {
	update_option( 'trp_dk_seen_' . (int) $event_id, $seen, false );
}

function trp_dk_transient( $event_id ) {
	return 'trp_dk_' . get_current_user_id() . '_' . (int) $event_id;
}

/**
 * A name reduced to plain lowercase letters, for comparing.
 *
 * @param string $s Name.
 * @return string
 */
function trp_dk_norm( $s ) {
	return preg_replace( '/[^a-z]/', '', strtolower( remove_accents( (string) $s ) ) );
}

function trp_dk_states() {
	return array(
		'registered' => __( 'Registered', 'troop_press' ),
		'waitlisted' => __( 'Waitlisted', 'troop_press' ),
		'cancelled'  => __( 'Cancelled', 'troop_press' ),
	);
}

/* ----- Reading the file ----- */

/**
 * Read a Doubleknot registration export.
 *
 * @param string $path File path.
 * @return array|WP_Error { rows: key => row, events: name => start date }
 */
function trp_dk_parse_csv( $path ) {
	$handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $handle ) {
		return new WP_Error( 'trp_dk', __( 'The uploaded file could not be read.', 'troop_press' ) );
	}
	$head = fgetcsv( $handle, 0, ',', '"', '\\' );
	if ( ! $head ) {
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return new WP_Error( 'trp_dk', __( 'The file is empty.', 'troop_press' ) );
	}
	$head[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $head[0] ); // UTF-8 BOM.

	// Heading => column (the first one of that name).
	$cols   = array();
	$patrol = null;
	foreach ( $head as $i => $h ) {
		$h = strtolower( trim( preg_replace( '/\s+/', ' ', (string) $h ) ) );
		if ( ! isset( $cols[ $h ] ) ) {
			$cols[ $h ] = $i;
		}
		// A question about the registrant's patrol, whatever its wording.
		if ( null === $patrol && false !== strpos( $h, 'patrol' ) && 0 !== strpos( $h, 'registered by' ) && false === strpos( $h, ':' ) ) {
			$patrol = $i;
		}
	}
	if ( ! isset( $cols['first name'], $cols['last name'] ) ) {
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return new WP_Error( 'trp_dk', __( 'Could not find the "First Name" and "Last Name" columns. Is this a Doubleknot registration export?', 'troop_press' ) );
	}
	$get = function ( $cells, $name ) use ( $cols ) {
		return isset( $cols[ $name ], $cells[ $cols[ $name ] ] ) ? trim( (string) $cells[ $cols[ $name ] ] ) : '';
	};

	$rows   = array();
	$events = array();
	while ( false !== ( $cells = fgetcsv( $handle, 0, ',', '"', '\\' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		$first = trp_import_clean_name( $get( $cells, 'first name' ) );
		$last  = trp_import_clean_name( $get( $cells, 'last name' ) );
		if ( '' === $first && '' === $last ) {
			continue;
		}
		$state = 'registered';
		if ( isset( $cols['registered'] ) ) {
			if ( '1' === $get( $cells, 'registered' ) ) {
				$state = 'registered';
			} elseif ( '1' === $get( $cells, 'waitlisted' ) ) {
				$state = 'waitlisted';
			} else {
				$state = 'cancelled';
			}
		}
		// Doubleknot forms answer "age" / "rank" with "Adult" for grown-ups.
		$adult = false;
		foreach ( $cells as $cell ) {
			if ( 'adult' === strtolower( trim( (string) $cell ) ) ) {
				$adult = true;
				break;
			}
		}
		$name = $get( $cells, 'event name' );
		if ( '' !== $name ) {
			$events[ $name ] = $get( $cells, 'start date' );
		}
		$reg          = $get( $cells, 'registration number' );
		$key          = md5( $reg . '|' . trp_dk_norm( $first ) . '|' . trp_dk_norm( $last ) );
		$rows[ $key ] = array(
			'key'    => $key,
			'first'  => mb_substr( $first, 0, 100 ),
			'last'   => mb_substr( $last, 0, 100 ),
			'reg'    => mb_substr( $reg, 0, 30 ),
			'state'  => $state,
			'adult'  => $adult,
			'patrol' => null !== $patrol && isset( $cells[ $patrol ] ) ? mb_substr( trim( (string) $cells[ $patrol ] ), 0, 60 ) : '',
			'type'   => mb_substr( $get( $cells, 'type' ), 0, 60 ),
		);
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	if ( ! $rows ) {
		return new WP_Error( 'trp_dk', __( 'No registrants were found in the file.', 'troop_press' ) );
	}
	return array(
		'rows'   => $rows,
		'events' => $events,
	);
}

/* ----- Matching ----- */

/**
 * Common short first names and the names they stand for (lowercase letters only).
 *
 * @return array short => full names
 */
function trp_dk_nicknames() {
	return apply_filters(
		'trp_dk_nicknames',
		array(
			'tony'    => array( 'anthony', 'antonio' ),
			'bill'    => array( 'william' ),
			'billy'   => array( 'william' ),
			'will'    => array( 'william' ),
			'liam'    => array( 'william' ),
			'bob'     => array( 'robert' ),
			'bobby'   => array( 'robert' ),
			'rob'     => array( 'robert' ),
			'robbie'  => array( 'robert' ),
			'bert'    => array( 'robert', 'albert', 'herbert' ),
			'dick'    => array( 'richard' ),
			'rick'    => array( 'richard', 'eric', 'frederick' ),
			'ricky'   => array( 'richard' ),
			'jim'     => array( 'james' ),
			'jimmy'   => array( 'james' ),
			'jamie'   => array( 'james' ),
			'jack'    => array( 'john', 'jackson' ),
			'johnny'  => array( 'john', 'jonathan' ),
			'jon'     => array( 'jonathan', 'john' ),
			'ted'     => array( 'edward', 'theodore' ),
			'ned'     => array( 'edward' ),
			'ed'      => array( 'edward', 'edwin', 'edmund' ),
			'eddie'   => array( 'edward', 'edgar' ),
			'luke'    => array( 'lucas', 'luca', 'luke' ),
			'niko'    => array( 'nicholas', 'nicolas', 'nikolas' ),
			'nico'    => array( 'nicholas', 'nicolas', 'nikolas' ),
			'xander'  => array( 'alexander' ),
			'tim'     => array( 'timothy' ),
			'timmy'   => array( 'timothy' ),
			'fred'    => array( 'frederick', 'fredrick' ),
			'freddie' => array( 'frederick', 'fredrick' ),
			'teddy'   => array( 'theodore', 'edward' ),
			'chuck'   => array( 'charles' ),
			'charlie' => array( 'charles' ),
			'chip'    => array( 'charles' ),
			'hank'    => array( 'henry' ),
			'harry'   => array( 'henry', 'harold' ),
			'peggy'   => array( 'margaret' ),
			'meg'     => array( 'margaret', 'megan' ),
			'maggie'  => array( 'margaret' ),
			'beth'    => array( 'elizabeth' ),
			'liz'     => array( 'elizabeth' ),
			'betsy'   => array( 'elizabeth' ),
			'kate'    => array( 'katherine', 'kathryn', 'catherine' ),
			'katie'   => array( 'katherine', 'kathryn', 'catherine' ),
			'kathy'   => array( 'katherine', 'kathryn', 'catherine' ),
			'peg'     => array( 'margaret' ),
			'sam'     => array( 'samuel', 'samantha' ),
			'ben'     => array( 'benjamin' ),
			'alex'    => array( 'alexander', 'alexandra', 'alejandro' ),
			'andy'    => array( 'andrew' ),
			'drew'    => array( 'andrew' ),
			'matt'    => array( 'matthew' ),
			'mike'    => array( 'michael' ),
			'nick'    => array( 'nicholas' ),
			'nate'    => array( 'nathaniel', 'nathan' ),
			'zach'    => array( 'zachary' ),
			'zack'    => array( 'zachary' ),
			'josh'    => array( 'joshua' ),
			'joe'     => array( 'joseph' ),
			'joey'    => array( 'joseph' ),
			'greg'    => array( 'gregory' ),
			'steve'   => array( 'steven', 'stephen' ),
			'chris'   => array( 'christopher', 'christian', 'christine', 'christina' ),
			'topher'  => array( 'christopher' ),
			'kit'     => array( 'christopher' ),
			'tom'     => array( 'thomas' ),
			'tommy'   => array( 'thomas' ),
			'dan'     => array( 'daniel' ),
			'danny'   => array( 'daniel' ),
			'dave'    => array( 'david' ),
			'pat'     => array( 'patrick', 'patricia' ),
			'jeff'    => array( 'jeffrey' ),
			'jerry'   => array( 'gerald', 'jerome' ),
			'larry'   => array( 'lawrence' ),
			'gus'     => array( 'augustus', 'august', 'angus' ),
			'trey'    => array( 'william', 'charles', 'james' ),
			'tripp'   => array( 'william', 'charles', 'james' ),
		)
	);
}

/**
 * Roster people who could be this registrant, best first.
 *
 * Same last name and first name (or "goes by") is a match; a shortened first
 * name (Doug / Douglas) or a last name that contains the other (two-part
 * surnames) is a near match; the same last name alone is only a suggestion.
 *
 * @param array   $row    Parsed row.
 * @param array[] $roster Roster rows.
 * @return array roster ID => score
 */
function trp_dk_candidates( $row, $roster ) {
	$f   = trp_dk_norm( $row['first'] );
	$l   = trp_dk_norm( $row['last'] );
	$out = array();
	$nick = trp_dk_nicknames();
	foreach ( $roster as $p ) {
		$pl     = trp_dk_norm( $p['last_name'] );
		$firsts = array_filter( array( trp_dk_norm( $p['first_name'] ), trp_dk_norm( $p['goes_by'] ) ) );
		if ( '' === $l || '' === $pl ) {
			continue;
		}
		$last_exact  = $pl === $l;
		$last_part   = ! $last_exact && min( strlen( $pl ), strlen( $l ) ) >= 4 && ( false !== strpos( $pl, $l ) || false !== strpos( $l, $pl ) );
		$first_exact = '' !== $f && in_array( $f, $firsts, true );
		$first_pre   = false;
		foreach ( $firsts as $pf ) {
			if ( min( strlen( $pf ), strlen( $f ) ) >= 3 && ( 0 === strpos( $pf, $f ) || 0 === strpos( $f, $pf ) ) ) {
				$first_pre = true;
			}
			// Tony / Anthony, Bill / William…
			if ( ( isset( $nick[ $f ] ) && in_array( $pf, $nick[ $f ], true ) ) || ( isset( $nick[ $pf ] ) && in_array( $f, $nick[ $pf ], true ) ) ) {
				$first_pre = true;
			}
		}
		// Goes by their middle name.
		$middle = '' !== $f && trp_dk_norm( isset( $p['middle_name'] ) ? $p['middle_name'] : '' ) === $f;
		if ( $last_exact && $first_exact ) {
			$score = 100;
		} elseif ( $last_exact && $middle ) {
			$score = 90;
		} elseif ( $last_exact && $first_pre ) {
			$score = 85;
		} elseif ( $last_part && $first_exact ) {
			$score = 80;
		} elseif ( $last_part && $first_pre ) {
			$score = 60;
		} elseif ( $last_exact ) {
			$score = 40;
		} else {
			continue;
		}
		// Prefer the scout or the adult, as the form says; then active people.
		$score += ( 'youth' === $p['member_type'] ) === ! $row['adult'] ? 5 : 0;
		$score += 'active' === $p['status'] ? 2 : 0;
		$out[ (int) $p['id'] ] = $score;
	}
	arsort( $out );
	return $out;
}

/**
 * Work out what to show for review.
 *
 * @param array $event  Event row.
 * @param array $parsed From trp_dk_parse_csv().
 * @param bool  $all    Show rows already reviewed too.
 * @return array { rows, gone, same, total, labels, att, warnings }
 */
function trp_dk_build_plan( $event, $parsed, $all ) {
	global $wpdb;
	$roster = $wpdb->get_results( "SELECT id, first_name, middle_name, last_name, goes_by, member_type, status FROM {$wpdb->prefix}trp_roster ORDER BY last_name, first_name", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$att    = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT roster_id, status FROM ' . trp_ev_table( 'attendance' ) . ' WHERE event_id = %d', $event['id'] ), ARRAY_A ) as $a ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$att[ (int) $a['roster_id'] ] = $a['status'];
	}
	$on_roster = array_flip( array_map( 'intval', wp_list_pluck( $roster, 'id' ) ) );
	$seen      = trp_dk_seen( $event['id'] )['rows'];

	$rows  = array();
	$same  = 0;
	$still = array(); // People still in the export.
	foreach ( $parsed['rows'] as $key => $row ) {
		$before = isset( $seen[ $key ] ) ? $seen[ $key ] : null;
		if ( $before && ! empty( $before['rid'] ) ) {
			$still[] = (int) $before['rid'];
		}
		if ( ! $all && $before && $before['state'] === $row['state'] ) {
			++$same;
			continue;
		}
		$cands  = trp_dk_candidates( $row, $roster );
		$ids    = array_keys( $cands );
		$scores = array_values( $cands );
		$pick   = $ids && $scores[0] >= 80 && ( ! isset( $scores[1] ) || $scores[0] > $scores[1] ) ? $ids[0] : 0;
		// Whoever was chosen for this row last time.
		if ( $before && ! empty( $before['rid'] ) && isset( $on_roster[ (int) $before['rid'] ] ) ) {
			$pick = (int) $before['rid'];
			if ( ! in_array( $pick, $ids, true ) ) {
				array_unshift( $ids, $pick );
			}
		}
		if ( $pick ) {
			$still[] = $pick;
		}
		$row['cands'] = array_slice( $ids, 0, 8 );
		$row['pick']  = $pick;
		$row['was']   = $before ? $before['state'] : '';
		if ( 'registered' === $row['state'] ) {
			$row['action'] = $pick ? 'r' . $pick : '';
		} else {
			// Waitlisted or cancelled: take them off if they were registered here.
			$row['action'] = $pick && isset( $att[ $pick ] ) && 'registered' === $att[ $pick ] ? 'x' . $pick : '';
		}
		$rows[ $key ] = $row;
	}

	// Registered here from an earlier export, but not in this one.
	$gone = array();
	foreach ( $seen as $key => $s ) {
		$rid = isset( $s['rid'] ) ? (int) $s['rid'] : 0;
		if ( isset( $parsed['rows'][ $key ] ) || ! $rid || ! empty( $s['kept'] ) || in_array( $rid, $still, true ) ) {
			continue;
		}
		if ( isset( $att[ $rid ] ) && 'registered' === $att[ $rid ] ) {
			$gone[ $key ] = $rid;
		}
	}

	// Needs a decision first, then the rest in file order.
	uasort(
		$rows,
		function ( $a, $b ) {
			return (int) (bool) $a['pick'] - (int) (bool) $b['pick'];
		}
	);

	$types  = trp_admin_entities()['roster']['fields']['member_type']['options'];
	$stats  = trp_admin_entities()['roster']['fields']['status']['options'];
	$labels = array();
	foreach ( $roster as $p ) {
		$bits = array( isset( $types[ $p['member_type'] ] ) ? $types[ $p['member_type'] ] : $p['member_type'] );
		if ( 'active' !== $p['status'] ) {
			$bits[] = isset( $stats[ $p['status'] ] ) ? $stats[ $p['status'] ] : $p['status'];
		}
		$labels[ (int) $p['id'] ] = $p['last_name'] . ', ' . ( $p['goes_by'] ? $p['goes_by'] : $p['first_name'] ) . ' (' . implode( ', ', $bits ) . ')';
	}

	// Is this the right event's export?
	$warnings = array();
	if ( $parsed['events'] ) {
		$match = false;
		foreach ( $parsed['events'] as $start ) {
			$time = strtotime( $start );
			if ( $time && gmdate( 'Y-m-d', $time ) === $event['start_date'] ) {
				$match = true;
			}
		}
		if ( ! $match ) {
			$warnings[] = sprintf(
				/* translators: 1: Doubleknot event name(s), 2: date */
				__( 'This export is for "%1$s", which does not start on this event\'s date (%2$s). Check it is the right file before applying.', 'troop_press' ),
				implode( '", "', array_keys( $parsed['events'] ) ),
				mysql2date( 'M j, Y', $event['start_date'] )
			);
		}
	}

	return array(
		'rows'     => $rows,
		'gone'     => $gone,
		'same'     => $same,
		'total'    => count( $parsed['rows'] ),
		'labels'   => $labels,
		'att'      => $att,
		'warnings' => $warnings,
	);
}

/* ----- Upload and apply ----- */

/**
 * Checks shared by upload and apply; returns the event or sends the user back.
 *
 * @return array Event row.
 */
function trp_dk_request() {
	$id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next.
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'events', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_event_' . $id );
	$event = trp_event_get( $id );
	if ( ! $event ) {
		wp_die( esc_html__( 'Event not found.', 'troop_press' ) );
	}
	if ( 'locked' === $event['attendance_status'] ) {
		trp_dk_back( $event, 'error', __( 'Attendance is locked. Unlock it to import registrations.', 'troop_press' ) );
	}
	return $event;
}

/**
 * Back to the event page with a message.
 *
 * @param array  $event Event row.
 * @param string $type  Notice type.
 * @param string $text  Message (plain text).
 * @param array  $args  Extra URL arguments.
 */
function trp_dk_back( $event, $type, $text, $args = array() ) {
	if ( '' !== $text ) {
		trp_admin_flash(
			array(
				array(
					'type' => $type,
					'html' => esc_html( $text ),
				),
			)
		);
	}
	wp_safe_redirect(
		trp_admin_url(
			'events',
			$args + array(
				'action' => 'view',
				'id'     => (int) $event['id'],
				'tab'    => 'attendance', // Event tabs (0.5.0).
			)
		)
	);
	exit;
}

/** Upload a Doubleknot export (admin-post: trp_event_dk_upload). */
function trp_dk_handle_upload() {
	$event = trp_dk_request();

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing -- checked in trp_dk_request(); file values checked below.
	$file = isset( $_FILES['dk_csv'] ) ? $_FILES['dk_csv'] : null;
	if ( ! $file || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		trp_dk_back( $event, 'error', __( 'Choose the Doubleknot CSV file to upload.', 'troop_press' ) );
	}
	if ( 'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
		trp_dk_back( $event, 'error', __( 'The file must be a .csv file.', 'troop_press' ) );
	}
	if ( $file['size'] > 5 * MB_IN_BYTES ) {
		trp_dk_back( $event, 'error', __( 'The file is too large (5 MB maximum).', 'troop_press' ) );
	}
	$all = ! empty( $_POST['all'] );
	// phpcs:enable

	$parsed = trp_dk_parse_csv( $file['tmp_name'] );
	if ( is_wp_error( $parsed ) ) {
		trp_dk_back( $event, 'error', $parsed->get_error_message() );
	}
	$plan = trp_dk_build_plan( $event, $parsed, $all );
	if ( ! $plan['rows'] && ! $plan['gone'] ) {
		$seen         = trp_dk_seen( $event['id'] );
		$seen['at']   = time();
		$seen['file'] = sanitize_file_name( $file['name'] );
		trp_dk_save_seen( $event['id'], $seen );
		trp_dk_back(
			$event,
			'info',
			/* translators: %d: number of rows */
			sprintf( _n( 'Nothing new: the %d row in this file was reviewed before.', 'Nothing new: all %d rows in this file were reviewed before.', $plan['total'], 'troop_press' ), $plan['total'] )
		);
	}
	$plan['token'] = wp_generate_password( 20, false );
	$plan['file']  = sanitize_file_name( $file['name'] );
	set_transient( trp_dk_transient( $event['id'] ), $plan, HOUR_IN_SECONDS );
	trp_dk_back( $event, '', '', array( 'dk' => 'review' ) );
}
add_action( 'admin_post_trp_event_dk_upload', 'trp_dk_handle_upload' );

/** Apply the reviewed rows (admin-post: trp_event_dk_apply). */
function trp_dk_handle_apply() {
	global $wpdb;
	$event = trp_dk_request();
	$key   = trp_dk_transient( $event['id'] );
	$plan  = get_transient( $key );
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in trp_dk_request().
	$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	if ( ! is_array( $plan ) || ! hash_equals( (string) $plan['token'], $token ) ) {
		trp_dk_back( $event, 'error', __( 'This review has expired. Upload the file again.', 'troop_press' ) );
	}
	$choice = isset( $_POST['dk'] ) && is_array( $_POST['dk'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['dk'] ) ) : array();
	$other  = isset( $_POST['dk_other'] ) && is_array( $_POST['dk_other'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['dk_other'] ) ) : array();
	$gone   = isset( $_POST['dk_gone'] ) && is_array( $_POST['dk_gone'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['dk_gone'] ) ) : array();
	// phpcs:enable

	$roster   = $wpdb->prefix . 'trp_roster';
	$seen     = trp_dk_seen( $event['id'] );
	$register = array();
	$remove   = array();
	$added    = 0;
	$skipped  = 0;
	$unsure   = 0;
	$now      = current_time( 'mysql', true );

	foreach ( $plan['rows'] as $k => $row ) {
		$act = isset( $choice[ $k ] ) ? $choice[ $k ] : '';
		$rid = 0;
		if ( 'other' === $act ) {
			// "Last, First (Type) #123" from the list.
			if ( isset( $other[ $k ] ) && preg_match( '/#(\d+)\s*$/', $other[ $k ], $m ) ) {
				$act = 'r' . (int) $m[1];
			} else {
				++$unsure; // Left for next time.
				continue;
			}
		}
		if ( 'new_youth' === $act || 'new_adult' === $act ) {
			$ok = $wpdb->insert(
				$roster,
				array(
					'member_type' => 'new_youth' === $act ? 'youth' : 'adult',
					'status'      => 'active',
					'first_name'  => $row['first'],
					'last_name'   => $row['last'],
					'created_at'  => $now,
					'updated_at'  => $now,
				)
			);
			if ( ! $ok ) {
				++$unsure;
				continue;
			}
			++$added;
			$act = 'r' . (int) $wpdb->insert_id;
		}
		if ( preg_match( '/^([rx])(\d+)$/', $act, $m ) ) {
			$rid = (int) $m[2];
			if ( 'r' === $m[1] ) {
				$register[] = $rid;
			} else {
				$remove[] = $rid;
			}
		} else {
			++$skipped;
		}
		$seen['rows'][ $k ] = array(
			'state' => $row['state'],
			'rid'   => $rid,
			'name'  => $row['first'] . ' ' . $row['last'],
		);
	}
	foreach ( $plan['gone'] as $k => $rid ) {
		if ( ! isset( $seen['rows'][ $k ] ) ) {
			continue;
		}
		if ( ! empty( $gone[ $k ] ) ) {
			$remove[]                    = (int) $rid;
			$seen['rows'][ $k ]['state'] = 'cancelled';
		} else {
			$seen['rows'][ $k ]['kept'] = 1; // Don't ask again.
		}
	}

	// Who is on the sheet now, and how.
	$att = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT roster_id, status FROM ' . trp_ev_table( 'attendance' ) . ' WHERE event_id = %d', $event['id'] ), ARRAY_A ) as $a ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$att[ (int) $a['roster_id'] ] = $a['status'];
	}
	// Register people not on the sheet yet; anyone already there keeps their status.
	$new   = array_values( array_diff( array_unique( $register ), array_keys( $att ) ) );
	$input = array();
	foreach ( $new as $rid ) {
		$input[ $rid ] = array( 'status' => 'registered' );
	}
	$n_reg = $new ? trp_ev_save_rows( $event, $new, $input, get_current_user_id(), null, 'doubleknot' ) : 0;
	// Remove only people who are still just "Registered".
	$out = array();
	foreach ( array_diff( array_unique( $remove ), $register ) as $rid ) {
		if ( isset( $att[ $rid ] ) && 'registered' === $att[ $rid ] ) {
			$out[] = (int) $rid;
		}
	}
	$n_out = $out ? trp_ev_save_rows( trp_event_get( $event['id'] ), $out, array(), get_current_user_id(), null, 'doubleknot' ) : 0;

	$seen['at']   = time();
	$seen['file'] = $plan['file'];
	trp_dk_save_seen( $event['id'], $seen );
	delete_transient( $key );

	$parts = array(
		/* translators: %d: number of people */
		sprintf( _n( '%d registered', '%d registered', $n_reg, 'troop_press' ), $n_reg ),
	);
	if ( $added ) {
		/* translators: %d: number of people */
		$parts[] = sprintf( _n( '%d added to the roster', '%d added to the roster', $added, 'troop_press' ), $added );
	}
	if ( $n_out ) {
		/* translators: %d: number of people */
		$parts[] = sprintf( _n( '%d taken off the sheet', '%d taken off the sheet', $n_out, 'troop_press' ), $n_out );
	}
	if ( $skipped ) {
		/* translators: %d: number of rows */
		$parts[] = sprintf( _n( '%d skipped', '%d skipped', $skipped, 'troop_press' ), $skipped );
	}
	/* translators: %s: list of counts */
	$text = sprintf( __( 'Doubleknot import: %s.', 'troop_press' ), implode( ', ', $parts ) );
	if ( $unsure ) {
		/* translators: %d: number of rows */
		$text .= ' ' . sprintf( _n( '%d row with no one picked from the list was left; it will show again next upload.', '%d rows with no one picked from the list were left; they will show again next upload.', $unsure, 'troop_press' ), $unsure );
	}
	trp_dk_back( $event, $unsure ? 'warning' : 'success', $text );
}
add_action( 'admin_post_trp_event_dk_apply', 'trp_dk_handle_apply' );

/* ----- Screens ----- */

/**
 * The upload box on the event page.
 *
 * @param array $event Event row.
 */
function trp_dk_upload_box( $event ) {
	$seen = trp_dk_seen( $event['id'] );
	?>
	<details class="trp-ev-dk">
		<summary><?php esc_html_e( 'Import registrations from Doubleknot (CSV)', 'troop_press' ); ?></summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="trp_event_dk_upload">
			<input type="hidden" name="event" value="<?php echo (int) $event['id']; ?>">
			<?php wp_nonce_field( 'trp_event_' . $event['id'] ); ?>
			<p class="trp-ev-muted"><?php esc_html_e( 'Export the event\'s registrations from Doubleknot as CSV and upload it here. Each registrant is matched to the roster by first and last name; you review the matches, then they are marked Registered. Upload a newer export any time: only new or changed rows are shown.', 'troop_press' ); ?></p>
			<p>
				<input type="file" name="dk_csv" accept=".csv,text/csv" required>
				<label><input type="checkbox" name="all" value="1"> <?php esc_html_e( 'Review every row again, including ones already reviewed', 'troop_press' ); ?></label>
			</p>
			<?php submit_button( __( 'Upload and review', 'troop_press' ), 'secondary', '', false ); ?>
			<?php if ( $seen['at'] ) : ?>
				<p class="trp-ev-muted">
					<?php
					/* translators: 1: date and time, 2: number of rows, 3: file name */
					echo esc_html( sprintf( __( 'Last upload: %1$s · %2$d rows reviewed so far · %3$s', 'troop_press' ), wp_date( 'M j g:i a', $seen['at'] ), count( $seen['rows'] ), $seen['file'] ) );
					?>
				</p>
			<?php endif; ?>
		</form>
	</details>
	<?php
}

/**
 * The review screen (event page with &dk=review).
 *
 * @param array $event Event row.
 * @return bool False if there is nothing to review (show the normal page).
 */
function trp_dk_render_review( $event ) {
	$plan = get_transient( trp_dk_transient( $event['id'] ) );
	if ( ! is_array( $plan ) ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'There is no Doubleknot upload waiting for review (it may have expired). Upload the file again.', 'troop_press' ) . '</p></div>';
		return false;
	}
	$states   = trp_dk_states();
	$statuses = trp_attendance_statuses();
	$labels   = $plan['labels'];
	$att      = $plan['att'];
	$back     = trp_admin_url(
		'events',
		array(
			'action' => 'view',
			'id'     => (int) $event['id'],
			'tab'    => 'attendance',
		)
	);
	$on_sheet = function ( $rid ) use ( $att, $statuses ) {
		return isset( $att[ $rid ] ) ? ' — ' . sprintf(
			/* translators: %s: attendance status */
			__( 'on the sheet: %s', 'troop_press' ),
			isset( $statuses[ $att[ $rid ] ] ) ? $statuses[ $att[ $rid ] ] : $att[ $rid ]
		) : '';
	};
	?>
	<h2><?php esc_html_e( 'Review Doubleknot registrations', 'troop_press' ); ?></h2>
	<p>
		<?php
		$bits = array(
			$plan['file'],
			/* translators: %d: number of rows */
			sprintf( _n( '%d row to review', '%d rows to review', count( $plan['rows'] ), 'troop_press' ), count( $plan['rows'] ) ),
		);
		if ( $plan['same'] ) {
			/* translators: %d: number of rows */
			$bits[] = sprintf( _n( '%d row reviewed before and unchanged (not shown)', '%d rows reviewed before and unchanged (not shown)', $plan['same'], 'troop_press' ), $plan['same'] );
		}
		echo esc_html( implode( ' · ', $bits ) );
		?>
	</p>
	<?php foreach ( $plan['warnings'] as $w ) : ?>
		<div class="notice notice-warning inline"><p><?php echo esc_html( $w ); ?></p></div>
	<?php endforeach; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-dk-review">
		<input type="hidden" name="action" value="trp_event_dk_apply">
		<input type="hidden" name="event" value="<?php echo (int) $event['id']; ?>">
		<input type="hidden" name="token" value="<?php echo esc_attr( $plan['token'] ); ?>">
		<?php wp_nonce_field( 'trp_event_' . $event['id'] ); ?>

		<?php if ( $plan['rows'] ) : ?>
			<p class="trp-ev-muted"><?php esc_html_e( 'Rows with no match are listed first. People already on the sheet keep their status. Every row you apply (including skipped ones) is remembered, so it won\'t be shown again unless its registration changes.', 'troop_press' ); ?></p>
			<table class="widefat striped trp-dk-table">
				<thead><tr>
					<th><?php esc_html_e( 'Doubleknot registrant', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Registration', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Roster', 'troop_press' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $plan['rows'] as $k => $row ) : ?>
					<?php
					$details = array_filter( array( $row['adult'] ? __( 'Adult', 'troop_press' ) : __( 'Scout', 'troop_press' ), $row['patrol'], $row['type'] ) );
					?>
					<tr class="<?php echo $row['pick'] ? '' : 'trp-dk-nomatch'; ?>">
						<td>
							<strong><?php echo esc_html( $row['first'] . ' ' . $row['last'] ); ?></strong>
							<div class="trp-ev-muted"><?php echo esc_html( implode( ' · ', array_unique( $details ) ) ); ?></div>
						</td>
						<td>
							<span class="trp-dk-state trp-dk-state-<?php echo esc_attr( $row['state'] ); ?>"><?php echo esc_html( $states[ $row['state'] ] ); ?></span>
							<?php if ( $row['was'] && $row['was'] !== $row['state'] ) : ?>
								<?php /* translators: %s: earlier state */ ?>
								<div class="trp-ev-muted"><?php echo esc_html( sprintf( __( 'was %s', 'troop_press' ), isset( $states[ $row['was'] ] ) ? $states[ $row['was'] ] : $row['was'] ) ); ?></div>
							<?php endif; ?>
							<?php if ( '' !== $row['reg'] ) : ?>
								<div class="trp-ev-muted">#<?php echo esc_html( $row['reg'] ); ?></div>
							<?php endif; ?>
						</td>
						<td>
							<select name="dk[<?php echo esc_attr( $k ); ?>]" class="trp-dk-pick" aria-label="<?php echo esc_attr( $row['first'] . ' ' . $row['last'] ); ?>">
								<option value=""><?php esc_html_e( 'Skip (don\'t add)', 'troop_press' ); ?></option>
								<?php if ( $row['pick'] && isset( $att[ $row['pick'] ] ) && 'registered' !== $row['state'] ) : ?>
									<?php /* translators: %s: name */ ?>
									<option value="x<?php echo (int) $row['pick']; ?>" <?php selected( $row['action'], 'x' . $row['pick'] ); ?>><?php echo esc_html( sprintf( __( 'Take off the sheet: %s', 'troop_press' ), $labels[ $row['pick'] ] ) . $on_sheet( $row['pick'] ) ); ?></option>
								<?php endif; ?>
								<?php foreach ( $row['cands'] as $rid ) : ?>
									<?php
									if ( ! isset( $labels[ $rid ] ) ) {
										continue;
									}
									?>
									<?php /* translators: %s: name */ ?>
									<option value="r<?php echo (int) $rid; ?>" <?php selected( $row['action'], 'r' . $rid ); ?>><?php echo esc_html( sprintf( __( 'Register: %s', 'troop_press' ), $labels[ $rid ] ) . $on_sheet( $rid ) ); ?></option>
								<?php endforeach; ?>
								<option value="other"><?php esc_html_e( 'Someone else on the roster…', 'troop_press' ); ?></option>
								<option value="new_youth"><?php esc_html_e( 'Add to the roster as a new scout', 'troop_press' ); ?></option>
								<option value="new_adult"><?php esc_html_e( 'Add to the roster as a new adult', 'troop_press' ); ?></option>
							</select>
							<input type="text" name="dk_other[<?php echo esc_attr( $k ); ?>]" list="trp-dk-people" class="trp-dk-other" placeholder="<?php esc_attr_e( 'Type a name and pick from the list', 'troop_press' ); ?>" autocomplete="off" hidden>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<datalist id="trp-dk-people">
				<?php foreach ( $labels as $rid => $label ) : ?>
					<option value="<?php echo esc_attr( $label . ' #' . $rid ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
		<?php endif; ?>

		<?php if ( $plan['gone'] ) : ?>
			<h3><?php esc_html_e( 'No longer in the Doubleknot export', 'troop_press' ); ?></h3>
			<p class="trp-ev-muted"><?php esc_html_e( 'These people were registered from an earlier export but are not in this one (perhaps they cancelled). Tick anyone to take off the sheet; the others are left and not asked about again.', 'troop_press' ); ?></p>
			<ul class="trp-dk-gone">
				<?php foreach ( $plan['gone'] as $k => $rid ) : ?>
					<li><label><input type="checkbox" name="dk_gone[<?php echo esc_attr( $k ); ?>]" value="1"> <?php echo esc_html( ( isset( $labels[ $rid ] ) ? $labels[ $rid ] : '#' . $rid ) . $on_sheet( $rid ) ); ?></label></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<p class="submit">
			<?php submit_button( __( 'Apply', 'troop_press' ), 'primary', '', false ); ?>
			<a href="<?php echo esc_url( $back ); ?>" class="button"><?php esc_html_e( 'Cancel', 'troop_press' ); ?></a>
		</p>
	</form>
	<style>
	.trp-dk-table{max-width:1100px}
	.trp-dk-table td{vertical-align:top}
	.trp-dk-table select{max-width:100%}
	.trp-dk-other{display:block;margin-top:6px;width:min(420px,100%)}
	.trp-dk-other[hidden]{display:none}
	.trp-dk-nomatch td:first-child{box-shadow:inset 3px 0 0 #dba617}
	.trp-dk-state{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;background:#d1f0d9;color:#0a5c22}
	.trp-dk-state-waitlisted{background:#fcf0cf;color:#6b4e00}
	.trp-dk-state-cancelled{background:#f0f0f1;color:#50575e}
	</style>
	<script>
	( function () {
		document.querySelectorAll( ".trp-dk-pick" ).forEach( function ( sel ) {
			var other = sel.parentNode.querySelector( ".trp-dk-other" );
			function sync() {
				other.hidden = "other" !== sel.value;
				if ( ! other.hidden ) { other.focus(); }
			}
			sel.addEventListener( "change", sync );
		} );
	} )();
	</script>
	<?php
	return true;
}
