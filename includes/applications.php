<?php
/**
 * POR applications: shared lists, position settings, requirement checks
 * and emails. The public form is in modules/applications/form.php and the
 * review screen in admin/applications.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ----- Lists ----- */

/*
 * Retired in 1.8.0: ranks were text codes; they are now rank numbers from
 * the trp_ranks table (see trp_ranks() below).
 *
 * function trp_ranks() {
 * 	return apply_filters(
 * 		'trp_ranks',
 * 		array(
 * 			'scout'        => __( 'Scout', 'troop_press' ),
 * 			'tenderfoot'   => __( 'Tenderfoot', 'troop_press' ),
 * 			'second_class' => __( 'Second Class', 'troop_press' ),
 * 			'first_class'  => __( 'First Class', 'troop_press' ),
 * 			'star'         => __( 'Star', 'troop_press' ),
 * 			'life'         => __( 'Life', 'troop_press' ),
 * 			'eagle'        => __( 'Eagle', 'troop_press' ),
 * 		)
 * 	);
 * }
 */

/**
 * Ranks from the trp_ranks table, lowest first. The key is the rank number
 * stored everywhere else (positions.min_rank, applications.scout_rank,
 * trp_scout_ranks.rank_level), so a higher number is a higher rank.
 *
 * @param bool $with_none Include rank 0 ("No Rank"). Pick lists leave it out.
 * @return array rank number => name
 */
function trp_ranks( $with_none = false ) {
	global $wpdb;
	static $all = null;

	if ( null === $all ) {
		$all   = array();
		$table = $wpdb->prefix . 'trp_ranks';
		$rows  = $wpdb->get_results( "SELECT rank_value, rank_name FROM {$table} ORDER BY rank_value", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $rows as $row ) {
			$all[ (int) $row['rank_value'] ] = $row['rank_name'];
		}
		if ( ! $all && function_exists( 'trp_rank_defaults' ) ) {
			foreach ( trp_rank_defaults() as $value => $rank ) { // Table not created yet.
				$all[ $value ] = $rank[0];
			}
		}
	}

	$ranks = $all;
	if ( ! $with_none ) {
		unset( $ranks[0] );
	}
	return apply_filters( 'trp_ranks', $ranks, $with_none );
}

/**
 * A scout's highest rank on record in trp_scout_ranks, or a higher Life /
 * Eagle kept on their Eagle Tracker row (0.4.45).
 *
 * @param int $roster_id Person (matched by their BSA ID).
 * @return array|null rank (int), date (Y-m-d, or null with only a year), year, or null if none on record.
 */
function trp_rank_on_record( $roster_id ) {
	global $wpdb;
	$roster = $wpdb->prefix . 'trp_roster';
	$scout  = $wpdb->prefix . 'trp_scout_ranks';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT sr.rank_level, sr.rank_date FROM {$scout} sr JOIN {$roster} r ON r.bsa_id = sr.bsa_id WHERE r.id = %d ORDER BY sr.rank_level DESC LIMIT 1", $roster_id ), ARRAY_A );
	// Life / Eagle kept on the Eagle Tracker row (no BSA ID, or a year with no board date), 0.4.45.
	if ( function_exists( 'trp_eagle_board_ranks' ) ) {
		$extra = trp_eagle_board_ranks( $roster_id, $row ? range( 0, (int) $row['rank_level'] ) : array() );
		if ( $extra ) {
			$row = array(
				'rank_level' => $extra[0]['rank_level'],
				'rank_date'  => $extra[0]['rank_date'], // Null when only the Eagle year is known.
				'year'       => $extra[0]['year'],
			);
		}
	}
	return $row ? array(
		'rank' => (int) $row['rank_level'],
		'date' => $row['rank_date'],
		'year' => isset( $row['year'] ) ? $row['year'] : null,
	) : null;
}

/**
 * @return array code => label
 */
function trp_trainings() {
	return apply_filters(
		'trp_trainings',
		array(
			'ilst'  => __( 'ILST', 'troop_press' ),
			'nylt'  => __( 'NYLT', 'troop_press' ),
			'nayle' => __( 'NAYLE', 'troop_press' ),
		)
	);
}

/**
 * How a position is filled.
 *
 * @return array code => label
 */
function trp_selection_methods() {
	return apply_filters(
		'trp_selection_methods',
		array(
			'elected'     => __( 'Elected', 'troop_press' ),
			'spl'         => __( 'Selected by the SPL', 'troop_press' ),
			'coordinator' => __( 'Selected by the Adult POR Coordinator', 'troop_press' ),
		)
	);
}

/**
 * @return array code => label
 */
function trp_app_statuses() {
	// In review order (also the sort order on the Applications list).
	return array(
		'submitted'        => __( 'Submitted', 'troop_press' ),
		'follow_up'        => __( 'Follow Up', 'troop_press' ),
		'tentative'        => __( 'Further Review', 'troop_press' ),
		'pending_election' => __( 'Waiting on Election', 'troop_press' ), // Backup: the scout is also running for SPL/PL.
		'ballot'           => __( 'Add to Ballot', 'troop_press' ), // Elected positions.
		'pick_list'        => __( 'SPL Pick List', 'troop_press' ), // Positions the SPL chooses.
		'accepted'         => __( 'Accepted', 'troop_press' ), // Appointed: creates the assignment.
		'assigned'         => __( 'Assigned', 'troop_press' ), // Given another position instead (assigned_position_id; creates that assignment).
		'declined'         => __( 'Not selected', 'troop_press' ),
		'withdrawn'        => __( 'Withdrawn', 'troop_press' ),
	);
}

/**
 * Which statuses fit a position, by how it is filled.
 *
 * @param string|null $method Position's selection method; null for all (filters).
 * @return array code => label
 */
function trp_app_status_options( $method = null ) {
	$options = trp_app_statuses();
	if ( null === $method ) {
		return $options;
	}
	$skip = array(
		'elected'     => array( 'pending_election', 'pick_list', 'accepted' ),
		'spl'         => array( 'ballot' ),
		'coordinator' => array( 'ballot', 'pick_list' ),
	);
	$skip = isset( $skip[ $method ] ) ? $skip[ $method ] : $skip['coordinator'];
	return array_diff_key( $options, array_flip( $skip ) );
}

/**
 * How the position an application is for is filled.
 *
 * @param int $position_id Position.
 * @return string elected|spl|coordinator
 */
function trp_app_position_method( $position_id ) {
	$all = trp_app_all_positions();
	return isset( $all[ (int) $position_id ] ) && $all[ (int) $position_id ]['selection_method'] ? $all[ (int) $position_id ]['selection_method'] : 'coordinator';
}

/**
 * Positions an application can be "Assigned" to instead (0.4.31): active
 * youth positions.
 *
 * @return array id => label
 */
function trp_app_assign_position_options() {
	$options = array();
	foreach ( trp_app_all_positions() as $id => $row ) {
		if ( (int) $row['is_active'] && 'youth' === $row['category'] ) {
			$options[ $id ] = $row['label'];
		}
	}
	return $options;
}

/**
 * Status in words, with the position for "Assigned" ("Assigned: Scribe").
 *
 * @param array $app Application (status, position_id, assigned_position_id).
 * @return string
 */
function trp_app_status_text( $app ) {
	$label = trp_app_status_label( $app['status'], isset( $app['position_id'] ) ? $app['position_id'] : 0 );
	if ( 'assigned' === $app['status'] && ! empty( $app['assigned_position_id'] ) ) {
		/* translators: 1: "Assigned", 2: position */
		$label = sprintf( __( '%1$s: %2$s', 'troop_press' ), $label, trp_app_position_title( (int) $app['assigned_position_id'] ) );
	}
	return $label;
}

/**
 * Label for an application's status.
 *
 * @param string $status      Status code.
 * @param int    $position_id Position applied for.
 * @return string
 */
function trp_app_status_label( $status, $position_id = 0 ) {
	// Each status now has its own code, so the label no longer depends on the position.
	$options = trp_app_statuses();
	return isset( $options[ $status ] ) ? $options[ $status ] : (string) $status;
}

/**
 * Question types for position-specific questions.
 *
 * @return array code => label
 */
function trp_app_question_types() {
	return array(
		'text'       => __( 'Short answer', 'troop_press' ),
		'textarea'   => __( 'Paragraph', 'troop_press' ),
		'number'     => __( 'Number', 'troop_press' ),
		'yesno'      => __( 'Yes / No', 'troop_press' ),
		'radio'      => __( 'Choose one', 'troop_press' ),
		'checkboxes' => __( 'Choose any', 'troop_press' ),
	);
}

/**
 * Split a stored comma list.
 *
 * @param string|null $value Comma-separated values.
 * @return string[]
 */
function trp_csv_list( $value ) {
	return array_values( array_filter( array_map( 'trim', explode( ',', (string) $value ) ), 'strlen' ) );
}

/* ----- Open / closed ----- */

/**
 * The term applications are for.
 *
 * @param array|null $settings Settings (defaults to saved).
 * @return array Term as returned by trp_term_for_date().
 */
function trp_app_term( $settings = null ) {
	$settings = $settings ? $settings : trp_get_settings();
	$current  = trp_term_current();
	return 'current' === $settings['apps_term'] ? $current : trp_term_shift( $current, 1 );
}

/**
 * @return bool
 */
function trp_app_is_open() {
	$settings = trp_get_settings();
	if ( ! (int) $settings['apps_open'] ) {
		return false;
	}
	return '' === $settings['apps_close'] || wp_date( 'Y-m-d' ) <= $settings['apps_close'];
}

/* ----- Positions ----- */

/**
 * All positions keyed by ID, with parent title/abbreviation and a display label.
 *
 * @param bool $refresh Re-read from the database.
 * @return array[]
 */
function trp_app_all_positions( $refresh = false ) {
	global $wpdb;
	static $cache = null;

	if ( null === $cache || $refresh ) {
		$table = $wpdb->prefix . 'trp_positions';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_results(
			"SELECT pos.*, par.title AS parent_title, par.abbreviation AS parent_abbr
			FROM {$table} pos LEFT JOIN {$table} par ON par.id = pos.parent_id
			ORDER BY COALESCE(par.category, pos.category) DESC, COALESCE(par.sort_order, pos.sort_order), COALESCE(par.id, pos.id), pos.parent_id IS NOT NULL, pos.sort_order, pos.title",
			ARRAY_A
		);
		$cache = array();
		foreach ( (array) $rows as $row ) {
			$row['label']                = null === $row['parent_title'] ? $row['title'] : ( $row['parent_abbr'] ? $row['parent_abbr'] : $row['parent_title'] ) . ' – ' . $row['title'];
			$cache[ (int) $row['id'] ] = $row;
		}
	}
	return $cache;
}

/**
 * Positions scouts can apply for (active, accepting applications).
 *
 * @return array[] id => position row
 */
function trp_app_open_positions() {
	return array_filter(
		trp_app_all_positions(),
		function ( $row ) {
			return (int) $row['is_active'] && (int) $row['accepts_applications'];
		}
	);
}

/**
 * Main positions a scout can say they have held, for "Previous positions".
 *
 * @return array id => title
 */
function trp_app_prior_position_options() {
	$options = array();
	foreach ( trp_app_all_positions() as $id => $row ) {
		if ( null === $row['parent_id'] && 'youth' === $row['category'] && (int) $row['is_active'] ) {
			$options[ $id ] = $row['title'];
		}
	}
	return $options;
}

/**
 * Title for a position ID (works for retired and deleted positions too).
 *
 * @param int $id Position ID.
 * @return string
 */
function trp_app_position_title( $id ) {
	$all = trp_app_all_positions();
	/* translators: %d: position ID */
	return isset( $all[ (int) $id ] ) ? $all[ (int) $id ]['label'] : sprintf( __( 'Position #%d', 'troop_press' ), $id );
}

/**
 * A position's questions, cleaned up.
 *
 * @param array $position Position row.
 * @return array[] Each: id, label, type, options[], required, help.
 */
function trp_app_questions( $position ) {
	$raw = empty( $position['questions'] ) ? array() : json_decode( $position['questions'], true );
	return trp_app_sanitize_questions( is_array( $raw ) ? $raw : array() );
}

/**
 * Clean a list of questions (from the database or the admin editor).
 *
 * @param array $raw List of question arrays.
 * @return array[]
 */
function trp_app_sanitize_questions( $raw ) {
	$types = trp_app_question_types();
	$clean = array();
	$used  = array();

	foreach ( array_values( (array) $raw ) as $q ) {
		if ( ! is_array( $q ) ) {
			continue;
		}
		$label = isset( $q['label'] ) ? mb_substr( sanitize_text_field( (string) $q['label'] ), 0, 200 ) : '';
		if ( '' === $label ) {
			continue;
		}
		$type = isset( $q['type'] ) && isset( $types[ $q['type'] ] ) ? $q['type'] : 'text';

		$options = isset( $q['options'] ) ? $q['options'] : array();
		if ( is_string( $options ) ) {
			$options = preg_split( '/\r\n|\r|\n/', $options );
		}
		$options = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $options ), 'strlen' ) ) );
		if ( ! in_array( $type, array( 'radio', 'checkboxes' ), true ) ) {
			$options = array();
		} elseif ( ! $options ) {
			$type = 'text'; // A choice question with no choices.
		}

		// Stable ID so a question can be renamed without breaking the form.
		$id = isset( $q['id'] ) && preg_match( '/^q[a-z0-9]{1,16}$/', (string) $q['id'] ) ? $q['id'] : '';
		if ( '' === $id || isset( $used[ $id ] ) ) {
			do {
				$id = 'q' . strtolower( wp_generate_password( 6, false ) );
			} while ( isset( $used[ $id ] ) );
		}
		$used[ $id ] = true;

		$clean[] = array(
			'id'       => $id,
			'label'    => $label,
			'type'     => $type,
			'options'  => $options,
			'required' => ! empty( $q['required'] ),
			'help'     => isset( $q['help'] ) ? mb_substr( sanitize_text_field( (string) $q['help'] ), 0, 200 ) : '',
		);
		if ( count( $clean ) >= 20 ) {
			break;
		}
	}
	return $clean;
}

/**
 * Message shown on the form for how the position is filled.
 *
 * @param array $position Position row.
 * @return string Plain text.
 */
function trp_app_method_message( $position ) {
	$title = $position['label'];
	switch ( $position['selection_method'] ) {
		case 'elected':
			/* translators: %s: position title */
			$message = sprintf( __( '%s is an elected position: you will be added to the upcoming ballot. Please also apply for another position as a backup.', 'troop_press' ), $title );
			break;
		case 'spl':
			/* translators: %s: position title */
			$message = sprintf( __( '%s is selected by the newly elected Senior Patrol Leader. Please also apply for another position as a backup.', 'troop_press' ), $title );
			break;
		default:
			/* translators: %s: position title */
			$message = sprintf( __( '%s is selected by the Adult POR Coordinator.', 'troop_press' ), $title );
	}
	return apply_filters( 'trp_app_method_message', $message, $position );
}

/**
 * Requirements set on a position.
 *
 * @param array $position Position row.
 * @return array[] Each: kind (rank|prior|training), level (required|preferred), values[], text.
 */
function trp_app_requirements( $position ) {
	$ranks     = trp_ranks();
	$trainings = trp_trainings();
	$list      = array();

	if ( ! empty( $position['min_rank'] ) && isset( $ranks[ $position['min_rank'] ] ) ) {
		$list[] = array(
			'kind'   => 'rank',
			'level'  => 'required',
			'values' => array( $position['min_rank'] ),
			/* translators: %s: rank */
			'text'   => sprintf( __( 'Minimum rank: %s', 'troop_press' ), $ranks[ $position['min_rank'] ] ),
		);
	}

	foreach ( array( 'required', 'preferred' ) as $level ) {
		$ids = array_map( 'intval', trp_csv_list( $position[ 'prior_' . $level ] ) );
		if ( $ids ) {
			$list[] = array(
				'kind'   => 'prior',
				'level'  => $level,
				'values' => $ids,
				'text'   => sprintf(
					/* translators: %s: positions joined with "or" */
					'required' === $level ? __( 'Required prior position: %s', 'troop_press' ) : __( 'Preferred prior position: %s', 'troop_press' ),
					implode( ' ' . __( 'or', 'troop_press' ) . ' ', array_map( 'trp_app_position_title', $ids ) )
				),
			);
		}

		$codes = array_values( array_intersect( trp_csv_list( $position[ 'training_' . $level ] ), array_keys( $trainings ) ) );
		if ( $codes ) {
			$list[] = array(
				'kind'   => 'training',
				'level'  => $level,
				'values' => $codes,
				'text'   => sprintf(
					/* translators: %s: trainings joined with "or" */
					'required' === $level ? __( 'Required training: %s', 'troop_press' ) : __( 'Preferred training: %s', 'troop_press' ),
					implode( ' ' . __( 'or', 'troop_press' ) . ' ', array_intersect_key( $trainings, array_flip( $codes ) ) )
				),
			);
		}
	}
	return $list;
}

/* ----- Requirement check (admin review) ----- */

/**
 * Positions a person held before a term, from Assignments. A sub-position
 * also counts as its parent (ASPL – Camping counts as ASPL).
 *
 * @param int    $roster_id Person.
 * @param string $before    Term start; only earlier terms count.
 * @return int[] Position IDs.
 */
function trp_app_positions_on_record( $roster_id, $before ) {
	global $wpdb;
	if ( ! $roster_id ) {
		return array();
	}
	$assignments = $wpdb->prefix . 'trp_assignments';
	$positions   = $wpdb->prefix . 'trp_positions';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.position_id, p.parent_id FROM {$assignments} a LEFT JOIN {$positions} p ON p.id = a.position_id WHERE a.roster_id = %d AND a.term_start < %s", $roster_id, $before ), ARRAY_A );

	$ids = array();
	foreach ( (array) $rows as $row ) {
		$ids[] = (int) $row['position_id'];
		if ( $row['parent_id'] ) {
			$ids[] = (int) $row['parent_id'];
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Compare an application with its position's requirements.
 *
 * @param array $app Application row.
 * @return array {
 *     @type array[] $items    Each requirement plus: met (bool), note (string).
 *     @type int     $missing  Required items not met.
 *     @type int     $short    Preferred items not met.
 *     @type string[] $flags   Other things to look at (e.g. not matched to the roster).
 * }
 */
function trp_app_check( $app ) {
	$all      = trp_app_all_positions();
	$position = isset( $all[ (int) $app['position_id'] ] ) ? $all[ (int) $app['position_id'] ] : null;
	// $ranks = array_keys( trp_ranks() ); // Retired 1.8.0: ranks are numbers now, compared directly.
	$result   = array(
		'items'   => array(),
		'missing' => 0,
		'short'   => 0,
		'flags'   => array(),
	);

	if ( empty( $app['roster_id'] ) ) {
		$result['flags'][] = __( 'Not matched to the roster', 'troop_press' );
	}
	if ( ! $position ) {
		return $result;
	}

	$claimed   = array_map( 'intval', trp_csv_list( $app['prior_positions'] ) );
	$on_record = trp_app_positions_on_record( (int) $app['roster_id'], $app['term_start'] );
	$training  = trp_csv_list( $app['training'] );

	foreach ( trp_app_requirements( $position ) as $req ) {
		$met  = false;
		$note = '';
		switch ( $req['kind'] ) {
			case 'rank':
				// $have = array_search( (string) $app['scout_rank'], $ranks, true );
				// $met  = false !== $have && $have >= array_search( $req['values'][0], $ranks, true );
				// $met = null !== $app['scout_rank'] && '' !== (string) $app['scout_rank'] && (int) $app['scout_rank'] >= (int) $req['values'][0];
				// The rank on record (trp_scout_ranks) counts first; else what the scout reported.
				$record = ! empty( $app['roster_id'] ) ? trp_rank_on_record( (int) $app['roster_id'] ) : null;
				if ( $record ) {
					$met  = $record['rank'] >= (int) $req['values'][0];
					$note = sprintf(
						/* translators: %s: rank */
						__( 'on record: %s', 'troop_press' ),
						trp_ranks( true )[ $record['rank'] ] ?? '#' . $record['rank']
					);
				} else {
					$met  = null !== $app['scout_rank'] && '' !== (string) $app['scout_rank'] && (int) $app['scout_rank'] >= (int) $req['values'][0];
					$note = __( 'self-reported', 'troop_press' );
				}
				break;
			case 'prior':
				if ( array_intersect( $req['values'], $on_record ) ) {
					$met  = true;
					$note = __( 'on record', 'troop_press' );
				} elseif ( array_intersect( $req['values'], $claimed ) ) {
					$met  = true;
					$note = __( 'self-reported, not in Assignments', 'troop_press' );
				}
				break;
			case 'training':
				$met = (bool) array_intersect( $req['values'], $training );
				break;
		}
		if ( ! $met ) {
			if ( 'required' === $req['level'] ) {
				++$result['missing'];
			} else {
				++$result['short'];
			}
		}
		$result['items'][] = $req + array(
			'met'  => $met,
			'note' => $note,
		);
	}
	return $result;
}

/* ----- Display helpers ----- */

/**
 * Application values as label => plain text, for emails and the review screen.
 *
 * @param array $app Application row.
 * @return array
 */
function trp_app_summary( $app ) {
	global $wpdb;

	$ranks     = trp_ranks( true );
	$trainings = trp_trainings();
	$patrol   = $app['patrol_id'] ? $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}trp_patrols WHERE id = %d", $app['patrol_id'] ) ) : ''; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rank      = isset( $ranks[ $app['scout_rank'] ] ) ? $ranks[ $app['scout_rank'] ] : (string) $app['scout_rank'];
	if ( $rank && $app['rank_date'] ) {
		$rank .= ' (' . mysql2date( get_option( 'date_format' ), $app['rank_date'] ) . ')';
	}
	$prior = array_map( 'trp_app_position_title', trp_csv_list( $app['prior_positions'] ) );
	$train = array_intersect_key( $trainings, array_flip( trp_csv_list( $app['training'] ) ) );

	$rows = array(
		__( 'Position', 'troop_press' )           => trp_app_position_title( $app['position_id'] ),
		__( 'Term', 'troop_press' )               => trp_term_label( $app['term_start'] ),
		__( 'Name', 'troop_press' )               => $app['name_entered'],
		__( 'Scout email', 'troop_press' )        => $app['scout_email'],
		__( 'Parent email', 'troop_press' )       => (string) $app['parent_email'],
		__( 'Patrol', 'troop_press' )             => (string) $patrol,
		__( 'Rank', 'troop_press' )               => $rank,
		__( 'Previous positions', 'troop_press' ) => $prior ? implode( ', ', $prior ) : __( 'None', 'troop_press' ),
		__( 'Training', 'troop_press' )           => $train ? implode( ', ', $train ) : __( 'None', 'troop_press' ),
	);

	$answers = json_decode( (string) $app['answers'], true );
	foreach ( is_array( $answers ) ? $answers : array() as $answer ) {
		if ( isset( $answer['label'], $answer['value'] ) ) {
			$rows[ $answer['label'] ] = '' === (string) $answer['value'] ? '—' : $answer['value'];
		}
	}

	/* translators: %s: position title */
	$rows[ sprintf( __( 'Why would you be a good %s?', 'troop_press' ), trp_app_position_title( $app['position_id'] ) ) ] = (string) $app['why'];

	return $rows;
}

/* ----- Emails ----- */

/**
 * Valid addresses from a comma list.
 *
 * @param string $list Addresses.
 * @return string[]
 */
function trp_app_parse_emails( $list ) {
	return array_values( array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', (string) $list, -1, PREG_SPLIT_NO_EMPTY ) ), 'is_email' ) );
}

/**
 * Who is notified about an application for a position.
 *
 * @param string $method Selection method.
 * @return string[]
 */
function trp_app_recipients( $method ) {
	$settings = trp_get_settings();
	$to       = trp_app_parse_emails( $settings['apps_emails'] );
	if ( isset( $settings[ 'apps_emails_' . $method ] ) ) {
		$to = array_merge( $to, trp_app_parse_emails( $settings[ 'apps_emails_' . $method ] ) );
	}
	if ( ! $to ) {
		$to = array( get_option( 'admin_email' ) );
	}
	return array_values( array_unique( array_map( 'strtolower', $to ) ) );
}

/**
 * Label/value rows as an HTML table for an email.
 *
 * @param array $rows label => text.
 * @return string
 */
function trp_app_email_table( $rows ) {
	$html = '<table cellpadding="6" cellspacing="0" border="0" style="border-collapse:collapse;font-family:Arial,sans-serif;font-size:14px;">';
	foreach ( $rows as $label => $value ) {
		$html .= '<tr><th align="left" valign="top" style="border-bottom:1px solid #ddd;padding-right:16px;">' . esc_html( $label ) . '</th><td style="border-bottom:1px solid #ddd;">' . nl2br( esc_html( $value ) ) . '</td></tr>';
	}
	return $html . '</table>';
}

/**
 * Send the notification to the leaders and the confirmation to the scout/parent.
 *
 * @param int $app_id Application ID.
 * @return bool True if the leaders' email was accepted for delivery.
 */
function trp_app_send_emails( $app_id ) {
	global $wpdb;

	$app = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}trp_applications WHERE id = %d", $app_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $app ) {
		return false;
	}
	$all      = trp_app_all_positions();
	$position = isset( $all[ (int) $app['position_id'] ] ) ? $all[ (int) $app['position_id'] ] : null;
	$method   = $position ? $position['selection_method'] : 'coordinator';
	$title    = trp_app_position_title( $app['position_id'] );
	$unit     = trp_unit_name();
	$summary  = trp_app_summary( $app );
	$html     = array( 'Content-Type: text/html; charset=UTF-8' );

	// To the leaders: everything, plus the requirements check and a review link.
	$check = trp_app_check( $app );
	$body  = '<p>' . esc_html(
		sprintf(
			/* translators: 1: name, 2: position, 3: term */
			__( '%1$s applied for %2$s (%3$s).', 'troop_press' ),
			$app['name_entered'],
			$title,
			trp_term_label( $app['term_start'] )
		)
	) . '</p>';

	$lines = array();
	foreach ( $check['flags'] as $flag ) {
		$lines[] = '⚠ ' . $flag;
	}
	foreach ( $check['items'] as $item ) {
		$lines[] = ( $item['met'] ? '✔ ' : ( 'required' === $item['level'] ? '✖ ' : '– ' ) ) . $item['text'] . ( $item['note'] ? ' (' . $item['note'] . ')' : '' );
	}
	if ( $lines ) {
		$body .= '<p><strong>' . esc_html__( 'Requirements check', 'troop_press' ) . '</strong><br>' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</p>';
	}
	$body .= trp_app_email_table( $summary );
	$body .= '<p><a href="' . esc_url( admin_url( 'admin.php?page=trp-applications&action=edit&id=' . (int) $app_id ) ) . '">' . esc_html__( 'Review this application', 'troop_press' ) . '</a></p>';

	$headers = $html;
	if ( is_email( $app['scout_email'] ) ) {
		$headers[] = 'Reply-To: ' . $app['scout_email'];
	}
	$prefix  = '' !== $unit ? '[' . $unit . '] ' : '';
	$subject = $prefix . sprintf(
		/* translators: 1: position, 2: applicant name */
		__( 'POR application: %1$s – %2$s', 'troop_press' ),
		$title,
		$app['name_entered']
	);
	$sent = wp_mail( trp_app_recipients( $method ), $subject, $body, $headers );

	// Confirmation to the scout and/or parent: what they submitted, no check.
	$settings = trp_get_settings();
	$copy     = array();
	if ( (int) $settings['apps_cc_scout'] && is_email( $app['scout_email'] ) ) {
		$copy[] = $app['scout_email'];
	}
	if ( (int) $settings['apps_cc_parent'] && is_email( $app['parent_email'] ) ) {
		$copy[] = $app['parent_email'];
	}
	$copy = array_values( array_unique( array_map( 'strtolower', $copy ) ) );
	if ( $copy ) {
		$body = '<p>' . esc_html(
			sprintf(
				/* translators: 1: position, 2: term */
				__( 'Thank you for applying for %1$s for the %2$s term. Here is a copy of your application.', 'troop_press' ),
				$title,
				trp_term_label( $app['term_start'] )
			)
		) . '</p>';
		if ( $position ) {
			$body .= '<p>' . esc_html( trp_app_method_message( $position ) ) . '</p>';
		}
		$body .= trp_app_email_table( $summary );

		$headers   = $html;
		$headers[] = 'Reply-To: ' . implode( ', ', trp_app_recipients( $method ) );
		$to        = array_shift( $copy );
		foreach ( $copy as $cc ) {
			$headers[] = 'Cc: ' . $cc;
		}
		/* translators: %s: position */
		wp_mail( $to, $prefix . sprintf( __( 'Your application for %s', 'troop_press' ), $title ), $body, $headers );
	}

	return (bool) $sent;
}
