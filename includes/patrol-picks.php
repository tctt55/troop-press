<?php
/**
 * Online patrol selection (0.4.26): after the election, scouts with no patrol
 * for a term get a personal link, see the patrols open to them, and rank the
 * ones they want to join. A leader then places them (by hand) on the
 * dashboard (admin/patrol-picks.php), which writes trp_patrol_members.
 *
 * Tables:
 *   trp_pick_rounds   One per term: the patrols in the selection, deadline,
 *                     largest patrol size, open or closed.
 *   trp_pick_scouts   One per scout in a round: notify (default on), when the
 *                     link was sent / opened, and their ranked choices.
 *                     draft_patrol (1.47.0): where the placement board has
 *                     them for now (NULL = not moved yet: their 1st choice;
 *                     0 = the pool). Only Apply writes Patrol Assignments.
 * Who is unassigned, who is in each patrol, Patrol Leaders and activity are
 * read live from the roster, patrol members, assignments and attendance.
 *
 * Links: ?trp_pick=<row id>.<code>, the code worked out from the site's salt
 * (nothing secret is stored); "New link" bumps link_ver so the old one stops.
 *
 * Other scouts' activity is never shown per person on the scout's page, only
 * as counts per patrol. Names there are full names (0.4.29; were "First L.").
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * @param string $name rounds or scouts.
 * @return string
 */
function trp_pick_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . ( 'rounds' === $name ? 'trp_pick_rounds' : 'trp_pick_scouts' );
}

/**
 * Tables (DB 1.32.0).
 *
 * @param string $charset Charset clause.
 */
function trp_create_pick_tables( $charset ) {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		'CREATE TABLE ' . trp_pick_table( 'rounds' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  term_start date NOT NULL,
  patrol_ids varchar(255) NOT NULL DEFAULT '',
  deadline datetime DEFAULT NULL,
  max_size smallint(5) unsigned DEFAULT NULL,
  status varchar(10) NOT NULL DEFAULT 'open',
  created_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY term_start (term_start)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_pick_table( 'scouts' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  round_id bigint(20) unsigned NOT NULL,
  roster_id bigint(20) unsigned NOT NULL,
  notify tinyint(1) NOT NULL DEFAULT 1,
  link_ver smallint(5) unsigned NOT NULL DEFAULT 1,
  sent_to varchar(150) DEFAULT NULL,
  sent_at datetime DEFAULT NULL,
  opened_at datetime DEFAULT NULL,
  choices varchar(255) DEFAULT NULL,
  submitted_at datetime DEFAULT NULL,
  draft_patrol bigint(20) DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY round_person (round_id,roster_id),
  KEY roster_id (roster_id)
) {$charset};"
	);
}

/* ----- Rounds ----- */

/**
 * Patrols a new round starts with: regular (RSP) patrols active in the term.
 *
 * @param string $term Term start ('' = the patrols' Active box).
 * @return int[]
 */
function trp_pick_default_patrols( $term = '' ) {
	global $wpdb;
	$ids = array();
	// foreach ( $wpdb->get_results( "SELECT id, section FROM {$wpdb->prefix}trp_patrols WHERE is_active = 1 ORDER BY name", ARRAY_A ) as $p ) {
	$on = '' !== $term && function_exists( 'trp_patrol_active_sql' ) ? trp_patrol_active_sql( $term, 'p' ) : 'p.is_active = 1';
	foreach ( $wpdb->get_results( "SELECT p.id, p.section FROM {$wpdb->prefix}trp_patrols p WHERE {$on} ORDER BY p.name", ARRAY_A ) as $p ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		if ( 0 === strcasecmp( trim( (string) $p['section'] ), 'RSP' ) ) {
			$ids[] = (int) $p['id'];
		}
	}
	return $ids;
}

/**
 * The round for a term, or null.
 *
 * @param string $term Term start.
 * @return array|null With patrols (int[]).
 */
function trp_pick_round( $term ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . trp_pick_table( 'rounds' ) . ' WHERE term_start = %s', $term ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return $row ? trp_pick_round_prepare( $row ) : null;
}

/**
 * @param int $id Round ID.
 * @return array|null
 */
function trp_pick_round_by_id( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . trp_pick_table( 'rounds' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return $row ? trp_pick_round_prepare( $row ) : null;
}

/**
 * @param array $row Round row.
 * @return array
 */
function trp_pick_round_prepare( $row ) {
	$row['patrols'] = array_values( array_filter( array_map( 'intval', explode( ',', (string) $row['patrol_ids'] ) ) ) );
	return $row;
}

/**
 * Save a round's settings (creates it the first time).
 *
 * @param string $term Term start.
 * @param array  $in   patrols (int[]), deadline (Y-m-d H:i or ''), max_size, status.
 * @return array|WP_Error The round.
 */
function trp_pick_save_round( $term, $in ) {
	global $wpdb;
	if ( ! trp_term_is_start( $term ) ) {
		return new WP_Error( 'term', __( 'Choose a term.', 'troop_press' ) );
	}
	$valid   = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}trp_patrols" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$patrols = array_values( array_unique( array_intersect( array_map( 'intval', (array) $in['patrols'] ), $valid ) ) );
	$dead    = trim( (string) $in['deadline'] );
	if ( '' !== $dead ) {
		$t = strtotime( $dead . ' UTC' );
		if ( ! $t ) {
			return new WP_Error( 'deadline', __( 'The deadline is not a date and time.', 'troop_press' ) );
		}
		$dead = gmdate( 'Y-m-d H:i:00', $t );
	}
	$data = array(
		'patrol_ids' => implode( ',', $patrols ),
		'deadline'   => '' !== $dead ? $dead : null,
		'max_size'   => ! empty( $in['max_size'] ) ? min( 99, absint( $in['max_size'] ) ) : null,
		'status'     => isset( $in['status'] ) && 'closed' === $in['status'] ? 'closed' : 'open',
		'updated_at' => current_time( 'mysql', true ),
	);
	$have = trp_pick_round( $term );
	if ( $have ) {
		$wpdb->update( trp_pick_table( 'rounds' ), $data, array( 'id' => (int) $have['id'] ) );
	} else {
		$wpdb->insert(
			trp_pick_table( 'rounds' ),
			$data + array(
				'term_start' => $term,
				'created_by' => get_current_user_id() ? get_current_user_id() : null,
				'created_at' => current_time( 'mysql', true ),
			)
		);
	}
	$round = trp_pick_round( $term );
	trp_pick_ensure_scouts( $round );
	return $round;
}

/**
 * Can scouts still change their choices?
 *
 * @param array $round Round.
 * @return bool
 */
function trp_pick_is_open( $round ) {
	return $round && 'open' === $round['status'] && ( empty( $round['deadline'] ) || current_time( 'mysql' ) <= $round['deadline'] );
}

/**
 * "Friday, January 9 at 9:00 pm", or ''.
 *
 * @param array $round Round.
 * @return string
 */
function trp_pick_deadline_text( $round ) {
	if ( empty( $round['deadline'] ) ) {
		return '';
	}
	/* translators: 1: date, 2: time */
	return sprintf( __( '%1$s at %2$s', 'troop_press' ), mysql2date( 'l, F j', $round['deadline'] ), mysql2date( get_option( 'time_format' ), $round['deadline'] ) );
}

/* ----- People ----- */

/**
 * Active youth with no patrol in a term (as on Patrol Assignments). Remote
 * scouts are left out.
 *
 * @param string $term Term start.
 * @return array[] Roster rows.
 */
function trp_pick_unassigned( $term ) {
	global $wpdb;
	$P = $wpdb->prefix;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT r.id, r.first_name, r.last_name, r.goes_by, r.dob, r.member_type
			FROM {$P}trp_roster r
			LEFT JOIN {$P}trp_patrol_members m ON m.roster_id = r.id AND m.term_start = %s
			WHERE " . trp_youth_in_term_sql( 'r', $term ) . " AND r.status = 'active' AND r.remote = 0 AND m.id IS NULL
			ORDER BY " . trp_name_order_sql( 'r' ),
			// Was: ... AND r.status = 'active' AND m.id IS NULL (0.4.45: remote scouts are left out of patrols).
			$term
		),
		ARRAY_A
	);
	// phpcs:enable
}

/**
 * Give every unassigned scout a row in the round (notify on), so the
 * dashboard can remember choices and links. Scouts placed since keep theirs.
 *
 * @param array $round Round.
 */
function trp_pick_ensure_scouts( $round ) {
	global $wpdb;
	if ( ! $round ) {
		return;
	}
	$t = trp_pick_table( 'scouts' );
	foreach ( trp_pick_unassigned( $round['term_start'] ) as $p ) {
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (round_id, roster_id, notify) VALUES (%d, %d, 1)", $round['id'], $p['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}

/**
 * The round's scouts: everyone unassigned now, plus anyone with a row who has
 * since been placed. Each with the person, their row, activity and patrol.
 *
 * @param array $round Round.
 * @return array[] roster ID => person + pick (row), level, counts, patrol_id.
 */
function trp_pick_scouts( $round ) {
	global $wpdb;
	$P    = $wpdb->prefix;
	$rows = array();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$list = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT s.*, r.first_name, r.last_name, r.goes_by, r.dob, r.member_type, r.status AS roster_status, r.school, r.grad_year, r.elementary_school_id, r.middle_school_id, r.high_school_id, m.patrol_id,
				( SELECT MAX(sr.rank_level) FROM {$P}trp_scout_ranks sr WHERE sr.bsa_id = r.bsa_id AND sr.rank_level > 0 ) AS rank_level,
				( SELECT MAX(sr.rank_level) FROM {$P}trp_scout_ranks sr WHERE sr.bsa_id = r.bsa_id AND sr.rank_level > 0 AND sr.rank_date <= %s ) AS term_rank
			FROM " . trp_pick_table( 'scouts' ) . " s
			JOIN {$P}trp_roster r ON r.id = s.roster_id
			LEFT JOIN {$P}trp_patrol_members m ON m.roster_id = r.id AND m.term_start = %s
			WHERE s.round_id = %d AND r.remote = 0 AND r.status = 'active'
			ORDER BY m.patrol_id IS NOT NULL, " . trp_name_order_sql( 'r' ),
			// Was: WHERE s.round_id = %d (0.4.45: remote scouts are left out, so their links stop working).
			// Was: ... AND r.remote = 0 (0.4.46: and scouts made inactive or alumni since they were added).
			$round['term_start'],
			$round['term_start'],
			$round['id']
		),
		ARRAY_A
	);
	// phpcs:enable
	$counts = trp_activity_counts( wp_list_pluck( $list, 'roster_id' ) );
	foreach ( $list as $s ) {
		$rid          = (int) $s['roster_id'];
		$c            = isset( $counts[ $rid ] ) ? $counts[ $rid ] : array( 'campouts' => 0, 'meetings' => 0 );
		$age          = trp_pick_age( $s['dob'], $round['term_start'] );
		$term_rank    = null !== $s['term_rank'] ? (int) $s['term_rank'] : 0;
		$rows[ $rid ] = array(
			'age'        => $age,
			'term_rank'  => $term_rank,
			'osp'        => trp_pick_osp_eligible( $age, $term_rank ),
			'id'         => $rid,
			'first_name' => $s['first_name'],
			'last_name'  => $s['last_name'],
			'goes_by'    => $s['goes_by'],
			'dob'        => $s['dob'],
			'school'     => function_exists( 'trp_school_text' ) ? trp_school_text( $s, true ) : (string) $s['school'], // Placement board cards (0.4.58): current school, short.
			'rank_level' => null !== $s['rank_level'] ? (int) $s['rank_level'] : null,
			'patrol_id'  => $s['patrol_id'] ? (int) $s['patrol_id'] : 0,
			'counts'     => $c,
			'dot'        => trp_activity_level( $c ),
			'level'      => trp_pick_level( $c ),
			'choices'    => trp_pick_parse_choices( $s['choices'] ),
			'pick'       => $s,
		);
	}
	return $rows;
}

/**
 * The four groups patrols are balanced by, the same as the activity dots:
 * active (green), somewhat active (yellow), not active (red), nothing
 * recorded (grey).
 *
 * @param array $c { campouts, meetings }.
 * @return string active|some|low|none
 */
function trp_pick_level( $c ) {
	$map = array(
		'green'  => 'active',
		'yellow' => 'some',
		'red'    => 'low',
		'grey'   => 'none',
	);
	$dot = trp_activity_level( $c );
	return isset( $map[ $dot ] ) ? $map[ $dot ] : 'some';
}

/** @return array level => label (as on the activity dots) */
function trp_pick_levels() {
	return array(
		'active' => __( 'Active', 'troop_press' ),
		'some'   => __( 'Somewhat active', 'troop_press' ),
		'low'    => __( 'Not active', 'troop_press' ),
		'none'   => __( 'Nothing recorded', 'troop_press' ),
	);
}

/**
 * Is meeting attendance being taken? Any attendance at a Troop Meeting in the
 * activity window (Settings > Scout activity). If not, the scout's page
 * leaves meetings out.
 *
 * @return bool
 */
function trp_pick_tracks_meetings() {
	global $wpdb;
	static $yes = null;
	if ( null === $yes ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names.
		$yes = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . trp_ev_table( 'attendance' ) . ' a JOIN ' . trp_ev_table( 'events' ) . " e ON e.id = a.event_id WHERE e.type = 'troop_meeting' AND a.status IN ('present', 'day_only') AND e.start_date >= %s AND e.start_date <= %s LIMIT 1", trp_activity_from(), current_time( 'Y-m-d' ) ) );
	}
	return $yes;
}

/*
 * "Move to OSP" (0.4.29). Older scouts can ask to move to the Older Scout
 * Program instead of joining one of the round's patrols. In a scout's saved
 * choices it is the entry -1, ranked like a patrol.
 */
if ( ! defined( 'TRP_PICK_OSP' ) ) {
	define( 'TRP_PICK_OSP', -1 );
}

/**
 * Can a scout ask to move to OSP? On the term's first day: at least 15 and
 * Star or higher, or at least 15.5 with any rank (the defaults; set in
 * Settings > Scout activity).
 *
 * @param float|null $age  Age at term start, in tenths (trp_pick_age()).
 * @param int        $rank Highest rank earned by the term's first day (rank value; Star = 5).
 * @return bool
 */
function trp_pick_osp_eligible( $age, $rank ) {
	if ( null === $age ) {
		return false;
	}
	$rule = trp_pick_osp_rule();
	return ( '' !== $rule['age_any_rank'] && $age >= (float) $rule['age_any_rank'] )
		|| ( '' !== $rule['age_with_rank'] && $age >= (float) $rule['age_with_rank'] && (int) $rank >= (int) $rule['rank'] );
}

/**
 * The OSP rule from Settings > Scout activity ('' age = not used).
 *
 * @return array age_with_rank, rank, age_any_rank.
 */
function trp_pick_osp_rule() {
	$num = function ( $v ) {
		return '' === (string) $v || null === $v ? '' : (float) $v;
	};
	return apply_filters(
		'trp_pick_osp_rule',
		array(
			'age_with_rank' => $num( trp_get_setting( 'osp_age_rank' ) ),
			'rank'          => (int) trp_get_setting( 'osp_rank' ),
			'age_any_rank'  => $num( trp_get_setting( 'osp_age_any' ) ),
		)
	);
}

/**
 * The rule in words, e.g. "At term start: 15 and Star or higher, or 15.5 with any rank."
 *
 * @return string
 */
function trp_pick_osp_rule_text() {
	$rule  = trp_pick_osp_rule();
	$ranks = trp_ranks();
	$bits  = array();
	if ( '' !== $rule['age_with_rank'] ) {
		/* translators: 1: age, 2: rank */
		$bits[] = sprintf( __( '%1$s and %2$s or higher', 'troop_press' ), number_format_i18n( $rule['age_with_rank'], floor( $rule['age_with_rank'] ) == $rule['age_with_rank'] ? 0 : 1 ), isset( $ranks[ $rule['rank'] ] ) ? $ranks[ $rule['rank'] ] : $rule['rank'] ); // phpcs:ignore Universal.Operators.StrictComparisons
	}
	if ( '' !== $rule['age_any_rank'] ) {
		/* translators: %s: age */
		$bits[] = sprintf( __( '%s with any rank', 'troop_press' ), number_format_i18n( $rule['age_any_rank'], floor( $rule['age_any_rank'] ) == $rule['age_any_rank'] ? 0 : 1 ) ); // phpcs:ignore Universal.Operators.StrictComparisons
	}
	/* translators: %s: the ways to qualify, joined by "or" */
	return $bits ? sprintf( __( 'At term start: %s (Settings > Scout activity).', 'troop_press' ), implode( __( ', or ', 'troop_press' ), $bits ) ) : __( 'Nobody qualifies: both ages are blank in Settings > Scout activity.', 'troop_press' );
}

/**
 * OSP patrols active in a term (for placing a scout who asked to move to OSP).
 *
 * @param string $term Term start.
 * @return array[] id, name.
 */
function trp_pick_osp_patrols( $term ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	return $wpdb->get_results( "SELECT p.id, p.name FROM {$wpdb->prefix}trp_patrols p WHERE UPPER(TRIM(p.section)) = 'OSP' AND " . trp_patrol_active_sql( $term, 'p' ) . ' ORDER BY p.name', ARRAY_A );
}

/** @return array level => 0 */
function trp_pick_zero_levels() {
	return array_fill_keys( array_keys( trp_pick_levels() ), 0 );
}

/**
 * @param string|null $text Comma list of patrol IDs.
 * @return int[]
 */
function trp_pick_parse_choices( $text ) {
	return array_values( array_unique( array_filter( array_map( 'intval', explode( ',', (string) $text ) ) ) ) );
}

/**
 * Age in years to a tenth (12.4), from the date of birth; null if unknown.
 * Rounded down, so 12.95 shows 12.9 until the 13th birthday.
 *
 * @param string|null $dob Y-m-d.
 * @param string      $on  Y-m-d to count to (the dashboard: the term's first day); '' = today.
 * @return float|null
 */
function trp_pick_age( $dob, $on = '' ) {
	if ( empty( $dob ) || '0000-00-00' === $dob ) {
		return null;
	}
	// $days = ( strtotime( current_time( 'Y-m-d' ) . ' UTC' ) - strtotime( $dob . ' UTC' ) ) / DAY_IN_SECONDS;
	// return $days >= 0 ? floor( $days / 365.2425 * 10 ) / 10 : null;
	// Calendar years: whole years since the last birthday, plus the share of the way to the next one.
	try {
		$utc   = new DateTimeZone( 'UTC' );
		$born  = new DateTime( $dob, $utc );
		$today = new DateTime( '' !== (string) $on ? $on : current_time( 'Y-m-d' ), $utc );
	} catch ( Exception $e ) {
		return null;
	}
	if ( $today < $born ) {
		return null;
	}
	$years = $born->diff( $today )->y;
	$last  = ( clone $born )->modify( '+' . $years . ' years' );
	$next  = ( clone $born )->modify( '+' . ( $years + 1 ) . ' years' );
	$part  = ( $today->getTimestamp() - $last->getTimestamp() ) / max( 1, $next->getTimestamp() - $last->getTimestamp() );
	return floor( ( $years + $part ) * 10 + 1e-9 ) / 10;
}

/**
 * "Sam K." for the scout's page.
 *
 * @param array $p Roster row.
 * @return string
 */
function trp_pick_short_name( $p ) {
	$first = ! empty( $p['goes_by'] ) ? $p['goes_by'] : $p['first_name'];
	return trim( $first . ' ' . ( '' !== (string) $p['last_name'] ? mb_substr( $p['last_name'], 0, 1 ) . '.' : '' ) );
}

/**
 * The patrols in a round: members (Patrol Leader first), counts by activity
 * group, and open spots by group.
 *
 * Open spots are fair shares: across the round's patrols, each activity group
 * (existing members plus scouts still unassigned) is split evenly, so each
 * patrol's open spots in a group are its share less who it already has. A
 * largest patrol size, if set, trims them.
 *
 * @param array $round Round.
 * @param array $scouts From trp_pick_scouts() (to count who is still unassigned).
 * @return array[] patrol ID => id, name, logo, members[], pl[], counts, open.
 */
function trp_pick_patrols( $round, $scouts = null ) {
	global $wpdb;
	$P   = $wpdb->prefix;
	$ids = $round['patrols'];
	if ( ! $ids ) {
		return array();
	}
	$in = implode( ',', array_map( 'intval', $ids ) );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$patrols = $wpdb->get_results( "SELECT id, name, section, logo_id FROM {$P}trp_patrols WHERE id IN ({$in})", ARRAY_A );
	$members = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT m.patrol_id, r.id, r.first_name, r.last_name, r.goes_by FROM {$P}trp_patrol_members m
			JOIN {$P}trp_roster r ON r.id = m.roster_id
			WHERE m.term_start = %s AND m.patrol_id IN ({$in}) AND r.status = 'active'
			ORDER BY " . trp_name_order_sql( 'r' ),
			// Was: WHERE m.term_start = %s AND m.patrol_id IN ({$in}) (0.4.46: active members only; someone
			// made inactive after being placed is not shown or counted).
			$round['term_start']
		),
		ARRAY_A
	);
	$leaders = $wpdb->get_results(
		"SELECT a.patrol_id, r.id, r.first_name, r.last_name, r.goes_by FROM {$P}trp_assignments a
		JOIN {$P}trp_positions p ON p.id = a.position_id
		JOIN {$P}trp_roster r ON r.id = a.roster_id
		WHERE " . trp_assignment_in_term_sql( $round['term_start'], 'a' ) . " AND a.patrol_id IN ({$in}) AND r.status = 'active'
			AND ( p.abbreviation = 'PL' OR p.title = 'Patrol Leader' )",
		ARRAY_A
	);
	// phpcs:enable
	$out = array();
	foreach ( $ids as $id ) {
		foreach ( $patrols as $p ) {
			if ( (int) $p['id'] === $id ) {
				$out[ $id ] = array(
					'id'      => $id,
					'name'    => $p['name'],
					'logo'    => $p['logo_id'] ? wp_get_attachment_image_url( (int) $p['logo_id'], 'thumbnail' ) : '',
					'members' => array(),
					'pl'      => array(),
					'counts'  => trp_pick_zero_levels(),
					'open'    => trp_pick_zero_levels(),
					'first'   => 0,
					'firsts'  => trp_pick_zero_levels(), // Unplaced scouts' first choices, by activity level (0.4.44).
				);
			}
		}
	}
	$pl_ids = array();
	foreach ( $leaders as $l ) {
		$pl_ids[ (int) $l['patrol_id'] ][ (int) $l['id'] ] = $l;
	}
	$people = array();
	foreach ( $members as $m ) {
		$people[ (int) $m['patrol_id'] ][ (int) $m['id'] ] = $m;
	}
	// A Patrol Leader not recorded as a member still counts as one.
	foreach ( $pl_ids as $pid => $list ) {
		foreach ( $list as $rid => $l ) {
			if ( ! isset( $people[ $pid ][ $rid ] ) ) {
				$people[ $pid ] = array( $rid => $l ) + ( isset( $people[ $pid ] ) ? $people[ $pid ] : array() );
			}
		}
	}
	$all    = array();
	$counts = array();
	foreach ( $people as $list ) {
		$all = array_merge( $all, array_keys( $list ) );
	}
	if ( $all ) {
		$counts = trp_activity_counts( $all );
	}
	foreach ( $out as $pid => $p ) {
		$list = isset( $people[ $pid ] ) ? $people[ $pid ] : array();
		// Patrol Leader(s) first.
		uksort(
			$list,
			function ( $a, $b ) use ( $pl_ids, $pid ) {
				return (int) isset( $pl_ids[ $pid ][ $b ] ) - (int) isset( $pl_ids[ $pid ][ $a ] );
			}
		);
		foreach ( $list as $rid => $m ) {
			$level = trp_pick_level( isset( $counts[ $rid ] ) ? $counts[ $rid ] : array( 'campouts' => 0, 'meetings' => 0 ) );
			++$out[ $pid ]['counts'][ $level ];
			$out[ $pid ]['members'][] = array(
				'id'    => $rid,
				// 'name'  => trp_pick_short_name( $m ),
				'name'  => trim( ( $m['goes_by'] ? $m['goes_by'] : $m['first_name'] ) . ' ' . $m['last_name'] ), // Full names (0.4.29).
				'full'  => trim( ( $m['goes_by'] ? $m['goes_by'] : $m['first_name'] ) . ' ' . $m['last_name'] ),
				'pl'    => isset( $pl_ids[ $pid ][ $rid ] ),
				'level' => $level,
			);
			if ( isset( $pl_ids[ $pid ][ $rid ] ) ) {
				// $out[ $pid ]['pl'][] = trp_pick_short_name( $m );
				$out[ $pid ]['pl'][] = trim( ( $m['goes_by'] ? $m['goes_by'] : $m['first_name'] ) . ' ' . $m['last_name'] );
			}
		}
	}
	// Fair shares.
	$scouts  = null === $scouts ? trp_pick_scouts( $round ) : $scouts;
	$waiting = trp_pick_zero_levels();
	foreach ( $scouts as $s ) {
		if ( ! $s['patrol_id'] ) {
			++$waiting[ $s['level'] ];
		}
		foreach ( array_slice( $s['choices'], 0, 1 ) as $first ) {
			if ( isset( $out[ $first ] ) ) {
				++$out[ $first ]['first'];
				if ( ! $s['patrol_id'] ) {
					++$out[ $first ]['firsts'][ $s['level'] ];
				}
			}
		}
	}
	$n = count( $out );
	if ( $n ) {
		foreach ( array_keys( $waiting ) as $level ) {
			$total = $waiting[ $level ];
			foreach ( $out as $p ) {
				$total += $p['counts'][ $level ];
			}
			$share = (int) ceil( $total / $n );
			foreach ( $out as $pid => $p ) {
				$out[ $pid ]['open'][ $level ] = min( $waiting[ $level ], max( 0, $share - $p['counts'][ $level ] ) );
			}
		}
		if ( ! empty( $round['max_size'] ) ) {
			foreach ( $out as $pid => $p ) {
				$room = max( 0, (int) $round['max_size'] - count( $p['members'] ) );
				while ( array_sum( $out[ $pid ]['open'] ) > $room ) {
					$big                           = array_keys( $out[ $pid ]['open'], max( $out[ $pid ]['open'] ), true )[0];
					$out[ $pid ]['open'][ $big ] -= 1;
				}
			}
		}
	}
	return $out;
}

/* ----- Links ----- */

/**
 * The code in a scout's link (from the site's salt; not stored).
 *
 * @param array $pick Pick row (id, roster_id, link_ver).
 * @return string
 */
function trp_pick_code( $pick ) {
	return substr( hash_hmac( 'sha256', 'trp_pick|' . (int) $pick['id'] . '|' . (int) $pick['roster_id'] . '|' . (int) $pick['link_ver'], wp_salt( 'auth' ) ), 0, 32 );
}

/**
 * @param array $pick Pick row.
 * @return string
 */
function trp_pick_link( $pick ) {
	return add_query_arg( 'trp_pick', (int) $pick['id'] . '.' . trp_pick_code( $pick ), home_url( '/' ) );
}

/**
 * The pick row for a link value, or null.
 *
 * @param string $value id.code.
 * @return array|null
 */
function trp_pick_find( $value ) {
	global $wpdb;
	if ( ! preg_match( '/^(\d+)\.([a-f0-9]{32})$/', (string) $value, $m ) ) {
		return null;
	}
	$pick = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . trp_pick_table( 'scouts' ) . ' WHERE id = %d', $m[1] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return $pick && hash_equals( trp_pick_code( $pick ), $m[2] ) ? $pick : null;
}

/**
 * Where a scout's link goes: their unit address (scout and parents).
 *
 * @param array $person Roster row (id, first_name, last_name).
 * @return string
 */
function trp_pick_address( $person ) {
	return function_exists( 'trp_scout_unit_email' ) ? strtolower( (string) trp_scout_unit_email( $person ) ) : '';
}

/**
 * The link email's tags for one scout (0.4.52: shared by the send and the mailto link).
 *
 * @param array $round Round.
 * @param array $scout From trp_pick_scouts().
 * @return array
 */
function trp_pick_email_vars( $round, $scout ) {
	$first = $scout['goes_by'] ? $scout['goes_by'] : $scout['first_name'];
	return array(
		'first_name' => $first,
		'name'       => trim( $first . ' ' . $scout['last_name'] ),
		'term'       => trp_term_label( $round['term_start'] ),
		'deadline'   => '' !== trp_pick_deadline_text( $round ) ? trp_pick_deadline_text( $round ) : __( 'when the leaders close the selection', 'troop_press' ),
		'link'       => trp_pick_link( $scout['pick'] ),
	);
}

/**
 * A mailto: link with the link email's subject and body filled in (0.4.52), to
 * send it from your own mail when the site's email may land in junk.
 *
 * @param array $round Round.
 * @param array $scout From trp_pick_scouts().
 * @return string '' when the scout has no unit address.
 */
function trp_pick_mailto( $round, $scout ) {
	$to = trp_pick_address( $scout );
	if ( ! is_email( $to ) || empty( $scout['pick']['id'] ) ) {
		return '';
	}
	$mail = trp_email_render( 'patrol_pick_link', trp_pick_email_vars( $round, $scout ) );
	$body = str_replace( array( "\r\n", "\r" ), "\n", $mail['body'] );
	return 'mailto:' . str_replace( '%40', '@', rawurlencode( $to ) ) . '?subject=' . rawurlencode( $mail['subject'] ) . '&body=' . str_replace( '%0A', '%0D%0A', rawurlencode( $body ) );
}

/**
 * Email a scout their link.
 *
 * @param array $round  Round.
 * @param array $scout  From trp_pick_scouts().
 * @param array $opts   Sending as (see trp_email_send()).
 * @return string|WP_Error Address.
 */
function trp_pick_send( $round, $scout, $opts = array() ) {
	global $wpdb;
	$to = trp_pick_address( $scout );
	if ( ! is_email( $to ) ) {
		return new WP_Error( 'email', __( 'No unit email address', 'troop_press' ) );
	}
	$ok = trp_email_send( 'patrol_pick_link', array( $to ), trp_pick_email_vars( $round, $scout ), (int) $scout['id'], null, $opts );
	if ( ! $ok ) {
		return new WP_Error( 'mail', __( 'The email could not be sent', 'troop_press' ) );
	}
	$wpdb->update(
		trp_pick_table( 'scouts' ),
		array(
			'sent_to' => $to,
			'sent_at' => current_time( 'mysql', true ),
		),
		array( 'id' => (int) $scout['pick']['id'] )
	);
	return $to;
}

/**
 * Save a scout's ranking.
 *
 * @param array $pick   Pick row.
 * @param array $round  Round.
 * @param array $ranks  patrol ID => rank number (blank or 0 = not chosen); 'osp' => rank for Move to OSP.
 * @param bool  $osp_ok The scout qualifies for OSP (trp_pick_osp_eligible()).
 * @return int[]|WP_Error Saved choices (TRP_PICK_OSP for Move to OSP).
 */
function trp_pick_save_choices( $pick, $round, $ranks, $osp_ok = false ) {
	global $wpdb;
	if ( ! trp_pick_is_open( $round ) ) {
		return new WP_Error( 'closed', __( 'Choices are closed.', 'troop_press' ) );
	}
	$order = array();
	foreach ( (array) $ranks as $pid => $n ) {
		$n = (int) $n;
		if ( 'osp' === (string) $pid || TRP_PICK_OSP === (int) $pid ) {
			// Move to OSP: only for scouts who qualify ($osp_ok).
			if ( $osp_ok && $n > 0 ) {
				$order[ TRP_PICK_OSP ] = $n;
			}
			continue;
		}
		$pid = (int) $pid;
		if ( $n > 0 && in_array( $pid, $round['patrols'], true ) ) {
			$order[ $pid ] = $n;
		}
	}
	asort( $order ); // Same number twice: the first listed comes first.
	$choices = array_keys( $order );
	if ( ! $choices ) {
		return new WP_Error( 'none', __( 'Choose at least one patrol (or Move to OSP), in order.', 'troop_press' ) );
	}
	// Every patrol has to be ranked (0.4.30), unless they chose Move to OSP.
	$need = count( $round['patrols'] );
	$have = count( array_diff( $choices, array( TRP_PICK_OSP ) ) );
	if ( ! in_array( TRP_PICK_OSP, $choices, true ) && $have < $need ) {
		return new WP_Error(
			'all',
			$osp_ok
				/* translators: %d: number of patrols */
				? sprintf( _n( 'Please rank the patrol, or choose Move to OSP.', 'Please rank all %d patrols (1st to last), or choose Move to OSP.', $need, 'troop_press' ), $need )
				/* translators: %d: number of patrols */
				: sprintf( _n( 'Please rank the patrol.', 'Please rank all %d patrols, 1st to last.', $need, 'troop_press' ), $need )
		);
	}
	// Saved again with nothing changed (a double tap, or Save pressed twice): nothing to do (0.4.45).
	$cur = $wpdb->get_row( $wpdb->prepare( 'SELECT choices, submitted_at FROM ' . trp_pick_table( 'scouts' ) . ' WHERE id = %d', $pick['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $cur && ! empty( $cur['submitted_at'] ) && (string) $cur['choices'] === implode( ',', $choices ) ) {
		return $choices;
	}
	if ( $cur ) {
		$pick['submitted_at'] = $cur['submitted_at']; // As it was before this save, for "made" or "changed".
	}
	$wpdb->update(
		trp_pick_table( 'scouts' ),
		array(
			'choices'      => implode( ',', $choices ),
			'submitted_at' => current_time( 'mysql', true ),
		),
		array( 'id' => (int) $pick['id'] )
	);
	do_action( 'trp_pick_submitted', $pick, $choices );
	return $choices;
}

/* ----- Email ----- */

/**
 * The link email, editable in Settings > Emails.
 *
 * @param array $templates Templates.
 * @return array
 */
function trp_pick_email_template( $templates ) {
	$templates['patrol_pick_link'] = array(
		'label'       => __( 'Patrol selection: choose your patrol', 'troop_press' ),
		'description' => __( 'Sent from Patrol Assignments > Online patrol selection to scouts who have no patrol for the term.', 'troop_press' ),
		'to'          => __( 'The scout\'s unit email address (goes to the scout and their parents).', 'troop_press' ),
		'subject'     => __( '{first_name}, choose your {unit} patrol for {term}', 'troop_press' ),
		'body'        => __( "Hi {first_name},\n\nYou don't have a patrol yet for {term}. Open your link to see the patrols you can join, who is in them, and how many spots are open, then number them in the order you'd like:\n\n{link}\n\nPlease choose by {deadline}. You can change your choices until then. The leaders will place everyone and let you know.\n\nThis link is just for you, so please don't share it.\n\n{unit}", 'troop_press' ),
		'tags'        => array(
			'first_name' => __( 'The scout\'s first name', 'troop_press' ),
			'name'       => __( 'The scout\'s name', 'troop_press' ),
			'term'       => __( 'The term, e.g. Spring 2027', 'troop_press' ),
			'deadline'   => __( 'When choices close', 'troop_press' ),
			'link'       => __( 'Their personal link', 'troop_press' ),
			'unit'       => __( 'Your unit, e.g. Troop 55', 'troop_press' ),
		),
	);
	return $templates;
}
add_filter( 'trp_email_templates', 'trp_pick_email_template' );

/* ----- The scout's page ----- */

/** Opening a link, or saving from it. */
function trp_pick_page() {
	if ( empty( $_GET['trp_pick'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	$value = sanitize_text_field( wp_unslash( $_GET['trp_pick'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$pick  = trp_pick_find( $value );
	$round = $pick ? trp_pick_round_by_id( (int) $pick['round_id'] ) : null;
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	if ( ! $pick || ! $round ) {
		trp_pick_render( null, null, array( 'error' => __( 'This link doesn\'t work. It may have been replaced by a newer one: check your email, or ask a leader.', 'troop_press' ) ) );
		exit;
	}
	global $wpdb;
	$state = array();
	// Saving: the code in the link is the key (no account needed), so it is checked again here.
	if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) && isset( $_POST['trp_pick_save'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$posted = isset( $_POST['trp_pick'] ) ? sanitize_text_field( wp_unslash( $_POST['trp_pick'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ranks  = isset( $_POST['rank'] ) && is_array( $_POST['rank'] ) ? array_map( 'absint', wp_unslash( $_POST['rank'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! hash_equals( $value, $posted ) ) {
			$state['error'] = __( 'Please try again.', 'troop_press' );
		} else {
			// $saved = trp_pick_save_choices( $pick, $round, $ranks );
			$all   = trp_pick_scouts( $round );
			$osp   = isset( $all[ (int) $pick['roster_id'] ] ) && $all[ (int) $pick['roster_id'] ]['osp'];
			$saved = trp_pick_save_choices( $pick, $round, $ranks, $osp );
			if ( is_wp_error( $saved ) ) {
				$state['error'] = $saved->get_error_message();
				$state['ranks'] = $ranks;
			} else {
				wp_safe_redirect( add_query_arg( array( 'trp_pick' => $value, 'saved' => 1 ), home_url( '/' ) ) );
				exit;
			}
		}
	}
	if ( empty( $pick['opened_at'] ) ) {
		$wpdb->update( trp_pick_table( 'scouts' ), array( 'opened_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $pick['id'] ) );
	}
	$state['saved'] = ! empty( $_GET['saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	trp_pick_render( $pick, $round, $state, $value );
	exit;
}
add_action( 'template_redirect', 'trp_pick_page', 1 );

/**
 * The page (a page of its own, not the theme's: it is for phones too).
 *
 * @param array|null $pick  Pick row.
 * @param array|null $round Round.
 * @param array      $state error, saved, ranks.
 * @param string     $value The link value.
 */
function trp_pick_render( $pick, $round, $state, $value = '' ) {
	$unit   = trp_unit_name();
	$levels = trp_pick_levels();
	$me     = null;
	$open   = false;
	$placed = '';
	$pats   = array();
	if ( $pick && $round ) {
		$scouts = trp_pick_scouts( $round );
		$me     = isset( $scouts[ (int) $pick['roster_id'] ] ) ? $scouts[ (int) $pick['roster_id'] ] : null;
		$pats   = trp_pick_patrols( $round, $scouts );
		$open   = trp_pick_is_open( $round );
		if ( $me && $me['patrol_id'] ) {
			global $wpdb;
			$placed = (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}trp_patrols WHERE id = %d", $me['patrol_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		if ( ! $me ) {
			$state['error'] = __( 'This link is no longer active. Ask a leader if you think that is a mistake.', 'troop_press' );
		}
	}
	$ranks = array();
	if ( $me ) {
		foreach ( $me['choices'] as $i => $pid ) {
			$ranks[ $pid ] = $i + 1;
		}
	}
	if ( ! empty( $state['ranks'] ) ) {
		$ranks = array_filter( $state['ranks'] );
		if ( isset( $ranks['osp'] ) ) {
			$ranks[ TRP_PICK_OSP ] = $ranks['osp'];
			unset( $ranks['osp'] );
		}
	}
	$osp_card = $me && $me['osp'] && ! $placed; // Move to OSP, for scouts who qualify.
	$months = max( 1, (int) trp_get_setting( 'activity_months' ) );
	$n      = count( $pats ) + ( $osp_card ? 1 : 0 );
	if ( ! headers_sent() ) {
		header( 'Content-Type: text/html; charset=utf-8' );
	}
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( sprintf( /* translators: %s: unit */ __( 'Rank your patrol preferences – %s', 'troop_press' ), $unit ) ); ?></title>
<style>
:root{--brown:#996633;--crimson:#e22658;--green:#337a3d;--cream:#F5EFE3;--ink:#132E24}
*{box-sizing:border-box}
body{margin:0;background:var(--cream);color:var(--ink);font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
.wrap{max-width:980px;margin:0 auto;padding:20px 16px 48px}
h1{font-size:26px;margin:0 0 2px}
.sub{color:#5b5346;margin:0 0 16px}
.box{background:#fff;border:1px solid #e3d9c6;border-radius:10px;padding:14px 16px;margin:0 0 16px}
.msg{border-left:4px solid var(--green)}
.msg.is-error{border-left-color:var(--crimson)}
.lvl{display:inline-block;padding:1px 9px;border-radius:10px;font-size:13px;font-weight:600}
.lvl.is-active{background:#e1f0e3;color:#1f5a28}.lvl.is-some{background:#fbefc9;color:#6b4e00}.lvl.is-low{background:#f6dde3;color:#8a1f3c}.lvl.is-none{background:#e9e6e0;color:#4a4438}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px}
.card{background:#fff;border:2px solid #e3d9c6;border-radius:12px;padding:14px;display:flex;flex-direction:column;gap:8px}
.card.is-osp{border-style:dashed;background:#fbf8f1}
.card.is-osp p{margin:0;font-size:14px;color:#5b5346}
.card.is-ranked{border-color:var(--brown);box-shadow:0 0 0 3px rgba(153,102,51,.15)}
.head{display:flex;align-items:center;gap:10px}
.head img{width:48px;height:48px;object-fit:contain;border-radius:6px;background:var(--cream)}
.head h2{font-size:19px;margin:0}
.pl{font-size:14px;color:#5b5346}
.members{list-style:none;margin:0;padding:0;font-size:14px;display:flex;flex-wrap:wrap;gap:4px 6px}
.members li{background:var(--cream);border-radius:6px;padding:1px 7px}
.members li.is-pl{background:var(--ink);color:var(--cream)}
.members li.is-none{background:none;color:#7a7060;padding:0}
.counts,.open{font-size:13px;color:#5b5346}
.open strong{color:var(--ink)}
.open .mine{background:#fff3cd;border-radius:4px;padding:0 4px;color:var(--ink);font-weight:700}
.open .none{color:var(--crimson)}
.rank{display:flex;align-items:center;gap:8px;margin-top:auto;padding-top:6px;border-top:1px dashed #e3d9c6}
.rank label{font-weight:600;font-size:14px}
.rank select{font-size:16px;padding:6px 8px;border-radius:8px;border:1px solid #c9bda6;background:#fff}
.rank .tap{margin-left:auto;border:0;background:var(--brown);color:#fff;border-radius:8px;padding:8px 12px;font-size:14px;cursor:pointer}
.rank .tap.is-on{background:#7a7060}
.save{position:sticky;bottom:0;background:linear-gradient(rgba(245,239,227,0),var(--cream) 30%);padding:18px 0 8px;margin-top:8px;text-align:center}
.save button:disabled{background:#9a9384;cursor:not-allowed}
.order .need{margin:6px 0 0;color:var(--crimson);font-weight:600}
.save button{border:0;background:var(--green);color:#fff;font-size:18px;font-weight:700;padding:12px 28px;border-radius:10px;cursor:pointer}
.order{font-size:15px;color:var(--ink);margin:0 auto 10px;max-width:420px;text-align:left;background:#fff;border:1px solid #e3d9c6;border-radius:10px;padding:8px 14px}
.order ol{list-style:none;margin:4px 0 0;padding:0}
.order li{padding:2px 0;border-top:1px dashed #e3d9c6}
.order li:first-child{border-top:0}
.me-line{margin:2px 0}
.me-label{color:#5b5346}
.small{font-size:13px;color:#5b5346}
</style>
</head>
<body>
<main class="wrap">
	<?php /* <h1><?php esc_html_e( 'Choose your patrol', 'troop_press' ); ?></h1> */ ?>
	<h1><?php esc_html_e( 'Rank your patrol preferences', 'troop_press' ); ?></h1>
	<p class="sub">
		<?php
		echo esc_html( $unit );
		if ( $round ) {
			echo ' · ' . esc_html( trp_term_label( $round['term_start'] ) );
			if ( '' !== trp_pick_deadline_text( $round ) ) {
				/* translators: %s: deadline */
				echo ' · ' . esc_html( sprintf( $open ? __( 'Choices close %s', 'troop_press' ) : __( 'Choices closed %s', 'troop_press' ), trp_pick_deadline_text( $round ) ) );
			}
		}
		?>
	</p>

	<?php if ( ! empty( $state['error'] ) ) : ?>
		<div class="box msg is-error"><?php echo esc_html( $state['error'] ); ?></div>
	<?php endif; ?>
	<?php if ( ! empty( $state['saved'] ) ) : ?>
		<div class="box msg"><strong><?php esc_html_e( 'Saved. Thanks!', 'troop_press' ); ?></strong> <?php esc_html_e( 'You can come back to this link and change your choices until they close.', 'troop_press' ); ?></div>
	<?php endif; ?>

	<?php if ( $me ) : ?>
		<div class="box">
			<?php /* <strong><?php echo esc_html( sprintf( __( 'Hi %s!', 'troop_press' ), $me['goes_by'] ? $me['goes_by'] : $me['first_name'] ) ); ?></strong> <?php esc_html_e( 'Your activity:', 'troop_press' ); ?> */ ?>
			<div class="me-line"><span class="me-label"><?php esc_html_e( 'Scout:', 'troop_press' ); ?></span> <strong><?php echo esc_html( trim( ( $me['goes_by'] ? $me['goes_by'] : $me['first_name'] ) . ' ' . $me['last_name'] ) ); ?></strong></div>
			<div class="me-line"><span class="me-label"><?php esc_html_e( 'Activity level:', 'troop_press' ); ?></span>
			<span class="lvl is-<?php echo esc_attr( $me['level'] ); ?>"><?php echo esc_html( $levels[ $me['level'] ] ); ?></span>
			<span class="small">
				<?php
				$camps = sprintf( _n( '%d campout', '%d campouts', $me['counts']['campouts'], 'troop_press' ), $me['counts']['campouts'] );
				if ( trp_pick_tracks_meetings() ) {
					/* translators: 1: campouts, 2: meetings, 3: months */
					echo esc_html( sprintf( __( '(%1$s and %2$s in the last %3$d months)', 'troop_press' ), $camps, sprintf( _n( '%d meeting', '%d meetings', $me['counts']['meetings'], 'troop_press' ), $me['counts']['meetings'] ), $months ) );
				} else {
					// No meeting attendance taken yet: campouts only.
					/* translators: 1: campouts, 2: months */
					echo esc_html( sprintf( __( '(%1$s in the last %2$d months)', 'troop_press' ), $camps, $months ) );
				}
				?>
			</span></div>
			<?php if ( $placed ) : ?>
				<?php /* translators: %s: patrol */ ?>
				<p><strong><?php echo esc_html( sprintf( __( 'You have been placed in %s.', 'troop_press' ), $placed ) ); ?></strong></p>
			<?php elseif ( $open ) : ?>
				<?php /* <p class="small"><?php esc_html_e( 'Patrols are kept balanced, so each one has a few spots for each activity level. Spots for your level are highlighted. Number the patrols you would like to join: 1 for your first choice, 2 for your second, and so on. You don\'t have to number them all. A leader will place everyone after choices close.' */ ?>
				<p class="small"><?php echo esc_html( $osp_card ? __( 'Patrols are kept balanced, so each one has a few spots for each activity level. Spots for your level are highlighted. Rank every patrol, from the one you would most like to join to the one you would least like, or choose Move to OSP. A leader will place everyone after choices close.', 'troop_press' ) : __( 'Patrols are kept balanced, so each one has a few spots for each activity level. Spots for your level are highlighted. Rank every patrol, from the one you would most like to join to the one you would least like. A leader will place everyone after choices close.', 'troop_press' ) ); ?></p>
			<?php else : ?>
				<p class="small"><?php esc_html_e( 'Choices are closed. A leader will let you know your patrol.', 'troop_press' ); ?></p>
			<?php endif; ?>
		</div>

		<?php if ( ! $pats ) : ?>
			<div class="box"><?php esc_html_e( 'No patrols are open yet. Check back soon.', 'troop_press' ); ?></div>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( add_query_arg( 'trp_pick', $value, home_url( '/' ) ) ); ?>" id="trp-pick-form">
				<input type="hidden" name="trp_pick" value="<?php echo esc_attr( $value ); ?>">
				<div class="grid">
					<?php if ( $osp_card ) : ?>
						<?php $r = isset( $ranks[ TRP_PICK_OSP ] ) ? (int) $ranks[ TRP_PICK_OSP ] : 0; ?>
						<section class="card is-osp<?php echo $r ? ' is-ranked' : ''; ?>" data-id="osp">
							<div class="head"><div><h2><?php esc_html_e( 'Move to OSP', 'troop_press' ); ?></h2></div></div>
							<p><?php esc_html_e( 'You qualify for the Older Scout Program. Choose this if you would like to move to an OSP patrol instead of joining one of the patrols below. You can rank it with the patrols.', 'troop_press' ); ?></p>
							<?php if ( $open ) : ?>
								<div class="rank">
									<label for="rank-osp"><?php esc_html_e( 'My choice', 'troop_press' ); ?></label>
									<select id="rank-osp" name="rank[osp]">
										<option value="0">—</option>
										<?php for ( $i = 1; $i <= $n; $i++ ) : ?>
											<option value="<?php echo (int) $i; ?>" <?php selected( $r, $i ); ?>><?php echo esc_html( trp_pick_ordinal( $i ) ); ?></option>
										<?php endfor; ?>
									</select>
									<button type="button" class="tap" hidden><?php esc_html_e( 'Choose', 'troop_press' ); ?></button>
								</div>
							<?php elseif ( $r ) : ?>
								<div class="rank">
									<?php /* translators: %s: 1st, 2nd... */ ?>
									<span><?php echo esc_html( sprintf( __( 'Your %s choice', 'troop_press' ), trp_pick_ordinal( $r ) ) ); ?></span>
								</div>
							<?php endif; ?>
						</section>
					<?php endif; ?>
					<?php foreach ( $pats as $p ) : ?>
						<?php $r = isset( $ranks[ $p['id'] ] ) ? (int) $ranks[ $p['id'] ] : 0; ?>
						<section class="card<?php echo $r ? ' is-ranked' : ''; ?>" data-id="<?php echo (int) $p['id']; ?>">
							<div class="head">
								<?php if ( $p['logo'] ) : ?>
									<img src="<?php echo esc_url( $p['logo'] ); ?>" alt="">
								<?php endif; ?>
								<div>
									<h2><?php echo esc_html( $p['name'] ); ?></h2>
									<?php if ( $p['pl'] ) : ?>
										<div class="pl">
											<?php
											/* translators: %s: names */
											echo esc_html( sprintf( __( 'Patrol Leader: %s', 'troop_press' ), implode( ', ', $p['pl'] ) ) );
											?>
										</div>
									<?php endif; ?>
								</div>
							</div>
							<ul class="members">
								<?php foreach ( $p['members'] as $m ) : ?>
									<li class="<?php echo $m['pl'] ? 'is-pl' : ''; ?>"><?php echo esc_html( $m['name'] . ( $m['pl'] ? ' · ' . __( 'PL', 'troop_press' ) : '' ) ); ?></li>
								<?php endforeach; ?>
								<?php if ( ! $p['members'] ) : ?>
									<li class="is-none"><?php esc_html_e( 'No members yet', 'troop_press' ); ?></li>
								<?php endif; ?>
							</ul>
							<div class="counts">
								<?php
								$bits = array();
								foreach ( $levels as $k => $label ) {
									$bits[] = $p['counts'][ $k ] . ' ' . strtolower( $label );
								}
								/* translators: %s: e.g. 3 active · 2 somewhat active · 1 not active */
								echo esc_html( sprintf( __( 'Members: %s', 'troop_press' ), implode( ' · ', $bits ) ) );
								?>
							</div>
							<div class="open">
								<strong><?php esc_html_e( 'Open spots:', 'troop_press' ); ?></strong>
								<?php
								$bits = array();
								foreach ( $levels as $k => $label ) {
									$txt    = $p['open'][ $k ] . ' ' . strtolower( $label );
									$bits[] = $k === $me['level'] ? '<span class="mine">' . esc_html( $txt ) . '</span>' : esc_html( $txt );
								}
								echo implode( ' · ', $bits ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
								?>
								<?php if ( ! $p['open'][ $me['level'] ] ) : ?>
									<div class="none"><?php esc_html_e( 'No open spot for your activity level right now, but you can still choose it.', 'troop_press' ); ?></div>
								<?php endif; ?>
							</div>
							<?php if ( $open && ! $placed ) : ?>
								<div class="rank">
									<label for="rank-<?php echo (int) $p['id']; ?>"><?php esc_html_e( 'My choice', 'troop_press' ); ?></label>
									<select id="rank-<?php echo (int) $p['id']; ?>" name="rank[<?php echo (int) $p['id']; ?>]">
										<option value="0">—</option>
										<?php for ( $i = 1; $i <= $n; $i++ ) : ?>
											<option value="<?php echo (int) $i; ?>" <?php selected( $r, $i ); ?>><?php echo esc_html( trp_pick_ordinal( $i ) ); ?></option>
										<?php endfor; ?>
									</select>
									<button type="button" class="tap" hidden><?php esc_html_e( 'Choose', 'troop_press' ); ?></button>
								</div>
							<?php elseif ( $r ) : ?>
								<div class="rank">
									<?php /* translators: %s: 1st, 2nd... */ ?>
									<span><?php echo esc_html( sprintf( __( 'Your %s choice', 'troop_press' ), trp_pick_ordinal( $r ) ) ); ?></span>
								</div>
							<?php endif; ?>
						</section>
					<?php endforeach; ?>
				</div>
				<?php if ( $open && ! $placed ) : ?>
					<div class="save">
						<?php /* <button type="submit" name="trp_pick_save" value="1"><?php esc_html_e( 'Save my choices', 'troop_press' ); ?></button> <p class="order" id="trp-pick-order" aria-live="polite"></p> */ ?>
						<div class="order" id="trp-pick-order" aria-live="polite"></div>
						<button type="submit" name="trp_pick_save" value="1"><?php esc_html_e( 'Save my choices', 'troop_press' ); ?></button>
					</div>
				<?php endif; ?>
			</form>
		<?php endif; ?>
	<?php endif; ?>
</main>
<?php if ( $me && $open && ! $placed && $pats ) : ?>
<script>
( function () {
	var form = document.getElementById( "trp-pick-form" ), out = document.getElementById( "trp-pick-order" );
	var cards = [].slice.call( form.querySelectorAll( ".card" ) );
	var nth = <?php echo wp_json_encode( array_map( 'trp_pick_ordinal', range( 1, max( 1, $n ) ) ) ); ?>;
	var name = function ( c ) { return c.querySelector( "h2" ).textContent; };
	var sel = function ( c ) { return c.querySelector( "select" ); };
	var save = form.querySelector( 'button[name="trp_pick_save"]' ), need = cards.filter( function ( c ) { return "osp" !== c.dataset.id; } ).length;
	var more = <?php echo wp_json_encode( array( 'one' => __( 'Rank 1 more patrol to save.', 'troop_press' ), 'many' => __( 'Rank %d more patrols to save.', 'troop_press' ), 'osp' => $osp_card ? __( '(Or choose Move to OSP.)', 'troop_press' ) : '' ) ); ?>;
	// Keep the numbers 1, 2, 3… with no gaps or repeats; the one just changed wins its number.
	function tidy( changed ) {
		var list = cards.filter( function ( c ) { return +sel( c ).value > 0; } );
		list.sort( function ( a, b ) {
			var d = +sel( a ).value - +sel( b ).value;
			return d || ( a === changed ? -1 : b === changed ? 1 : 0 );
		} );
		list.forEach( function ( c, i ) { sel( c ).value = i + 1; } );
		cards.forEach( function ( c ) {
			var on = +sel( c ).value > 0, b = c.querySelector( ".tap" );
			c.classList.toggle( "is-ranked", on );
			b.textContent = on ? <?php echo wp_json_encode( __( 'Remove', 'troop_press' ) ); ?> : <?php echo wp_json_encode( __( 'Choose', 'troop_press' ) ); ?>;
			b.classList.toggle( "is-on", on );
		} );
		// out.textContent = list.length ? "Your order: " + list.map( … ).join( ", " ) : "Tap Choose…";
		// One choice per line, above the Save button.
		out.textContent = "";
		if ( ! list.length ) {
			out.textContent = <?php echo wp_json_encode( __( 'Tap Choose on the patrols you want, in order.', 'troop_press' ) ); ?>;
		} else {
			var head = document.createElement( "strong" );
			head.textContent = <?php echo wp_json_encode( __( 'Your order:', 'troop_press' ) ); ?>;
			out.appendChild( head );
			var ol = document.createElement( "ol" );
			list.forEach( function ( c, i ) {
				var li = document.createElement( "li" );
				li.textContent = nth[ i ] + " " + name( c );
				ol.appendChild( li );
			} );
			out.appendChild( ol );
		}
		// Every patrol ranked (0.4.30), unless the older-scout card is chosen.
		var osp = list.some( function ( c ) { return "osp" === c.dataset.id; } ), left = need - list.filter( function ( c ) { return "osp" !== c.dataset.id; } ).length;
		var ready = osp || left <= 0;
		save.disabled = ! ready;
		if ( ! ready ) {
			var hint = document.createElement( "p" );
			hint.className = "need";
			hint.textContent = ( 1 === left ? more.one : more.many.replace( "%d", left ) ) + ( cards.length > need ? " " + more.osp : "" );
			out.appendChild( hint );
		}
	}
	cards.forEach( function ( c ) {
		var b = c.querySelector( ".tap" );
		b.hidden = false;
		// Tap: next number, or take it away.
		b.addEventListener( "click", function () {
			if ( +sel( c ).value > 0 ) { sel( c ).value = 0; tidy(); return; }
			sel( c ).value = cards.filter( function ( x ) { return +sel( x ).value > 0; } ).length + 1;
			tidy( c );
		} );
		sel( c ).addEventListener( "change", function () { tidy( c ); } );
	} );
	tidy();
	// One save per tap: a second tap while the first is sending is ignored (0.4.45).
	// (The button is not disabled: a disabled button does not send trp_pick_save.)
	var sending = false;
	form.addEventListener( "submit", function ( e ) {
		if ( sending ) { e.preventDefault(); return; }
		sending = true;
		save.textContent = <?php echo wp_json_encode( __( 'Saving…', 'troop_press' ) ); ?>;
	} );
	// Leaving the page (closing it, switching apps): send the leaders' email
	// now, with where they ended up, instead of waiting for the site's
	// scheduler (0.4.45). Not when leaving to save again.
	var told = false;
	function done() {
		if ( told || sending || ! navigator.sendBeacon ) { return; }
		told = true;
		var d = new FormData();
		d.append( "action", "trp_pick_done" );
		d.append( "trp_pick", <?php echo wp_json_encode( $value ); ?> );
		navigator.sendBeacon( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, d );
	}
	document.addEventListener( "visibilitychange", function () {
		if ( "hidden" === document.visibilityState ) { done(); } else { told = false; }
	} );
	window.addEventListener( "pagehide", done );
} )();
</script>
<?php endif; ?>
</body>
</html>
	<?php
}

/**
 * 1st, 2nd, 3rd…
 *
 * @param int $n Number.
 * @return string
 */
function trp_pick_ordinal( $n ) {
	$n = (int) $n;
	if ( in_array( $n % 100, array( 11, 12, 13 ), true ) ) {
		return $n . 'th';
	}
	$end = array( 1 => 'st', 2 => 'nd', 3 => 'rd' );
	return $n . ( isset( $end[ $n % 10 ] ) ? $end[ $n % 10 ] : 'th' );
}
