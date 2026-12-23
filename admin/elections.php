<?php
/**
 * POR > Elections (shown when turned on in Settings > Elections).
 *
 * The list, Add and Settings screens use the generic entity screens. Opening
 * an election shows its manage screen with these views:
 *   setup    Candidates (loaded from "Add to Ballot" applications) and voters
 *            (who gets which ballot sections).
 *   ballots  Print one ballot per voter (or spares).
 *   enter    Type in the paper ballots.
 *   results  The count, round by round; tie decisions; patrol placement;
 *            "Apply results" creates the SPL/PL assignments and patrols.
 *   edit     The election's own settings (generic form).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ----- Entity ----- */

function trp_el_register_entity( $entities ) {
	if ( ! trp_elections_enabled() ) {
		return $entities;
	}
	$s         = trp_get_settings();
	$next      = trp_term_shift( trp_term_current(), 1 );
	$elections = trp_el_table( 'elections' );
	$ballots   = trp_el_table( 'ballots' );
	$modes     = array();
	foreach ( trp_election_modes() as $key => $mode ) {
		if ( $mode['available'] ) {
			$modes[ $key ] = $mode['label'];
		}
	}

	$entities['elections'] = array(
		'table'       => $elections,
		'menu'        => __( 'Elections', 'troop_press' ),
		'plural'      => __( 'Elections', 'troop_press' ),
		'singular'    => __( 'Election', 'troop_press' ),
		'timestamps'  => true,
		'edit_cb'     => 'trp_el_render_manage',
		'edit_label'  => __( 'Open', 'troop_press' ),
		'validate'    => 'trp_el_validate',
		'redirect_cb' => 'trp_el_after_save',
		'on_delete'   => 'trp_el_on_delete',
		'fields'      => array(
			'title'         => array(
				'label'    => __( 'Title', 'troop_press' ),
				'type'     => 'text',
				'max'      => 150,
				'required' => true,
				/* translators: %s: term label */
				'default'  => sprintf( __( '%s Elections', 'troop_press' ), $next['label'] ),
			),
			'term_start'    => array(
				'label'       => __( 'Electing leaders for', 'troop_press' ),
				'type'        => 'select',
				'required'    => true,
				'options_cb'  => 'trp_term_options',
				'default'     => $next['start'],
				'description' => __( 'Voters\' patrols are taken from the term before this one.', 'troop_press' ),
			),
			'election_date' => array(
				'label' => __( 'Election date', 'troop_press' ),
				'type'  => 'date',
			),
			'mode'          => array(
				'label'    => __( 'Voting', 'troop_press' ),
				'type'     => 'select',
				'required' => true,
				'options'  => $modes,
				'default'  => $s['elections_mode'],
			),
			'anonymous'     => array(
				'label'       => __( 'Anonymous ballots', 'troop_press' ),
				'type'        => 'checkbox',
				'default'     => (int) $s['elections_anonymous'],
				'description' => __( 'Ballots do not show or record who voted. Scouts then cannot be placed in patrols automatically.', 'troop_press' ),
			),
			'spl_method'    => array(
				'label'    => __( 'Senior Patrol Leader', 'troop_press' ),
				'type'     => 'select',
				'required' => true,
				'options'  => trp_election_spl_methods(),
				'default'  => $s['elections_spl'],
			),
			'pl_method'     => array(
				'label'    => __( 'Patrol Leaders', 'troop_press' ),
				'type'     => 'select',
				'required' => true,
				'options'  => trp_election_pl_methods(),
				'default'  => $s['elections_pl'],
			),
			'pl_seats'      => array(
				'label'       => __( 'Number of patrol leaders', 'troop_press' ),
				'type'        => 'int',
				'min'         => 1,
				'max'         => 20,
				'required'    => true,
				// 'default'     => trp_el_default_seats(),
				'default'     => trp_el_default_seats( $next['start'] ), // Regular patrols active in the term being elected.
				'description' => __( 'For the one-list method: the count stops when this many candidates remain (one per regular patrol).', 'troop_press' ),
			),
			'pl_patrols'    => array(
				'label'       => __( 'Patrols that vote for patrol leader', 'troop_press' ),
				'type'        => 'multi',
				'options_cb'  => 'trp_admin_patrol_options',
				// 'default'     => trp_el_default_pl_patrols( $s['elections_pl'] ),
				'default'     => trp_el_default_pl_patrols( $s['elections_pl'], trp_term_shift( $next, -1 )['start'] ), // Voters' patrols: the term before.
				'description' => __( 'Their scouts get the Patrol Leader section. You can also give it to other scouts one by one (e.g. new scouts moving up) under Voters.', 'troop_press' ),
			),
			'max_ranks'     => array(
				'label'       => __( 'Choices per section', 'troop_press' ),
				'type'        => 'int',
				'min'         => 1,
				'max'         => 10,
				'required'    => true,
				'default'     => 4,
				'description' => __( 'Columns on the ballot (1st Choice, 2nd Choice…). Ignored for "most votes wins", which has one.', 'troop_press' ),
			),
		),
		'list'        => array(
			'select'   => "e.*, ( SELECT COUNT(*) FROM {$ballots} b WHERE b.election_id = e.id ) AS ballot_count",
			'from'     => "{$elections} e",
			'primary'  => 'title',
			'columns'  => array(
				'title'         => __( 'Title', 'troop_press' ),
				'term'          => __( 'Term', 'troop_press' ),
				'election_date' => __( 'Election date', 'troop_press' ),
				'ballots'       => __( 'Ballots entered', 'troop_press' ),
				'status'        => __( 'Status', 'troop_press' ),
			),
			'sortable' => array(
				'title'         => array( 'e.title' ),
				'term'          => array( 'e.term_start' ),
				'election_date' => array( 'e.election_date' ),
			),
			'default'  => array( 'term', 'desc' ),
			'tiebreak' => 'e.id DESC',
			'search'   => array( 'e.title' ),
			'filters'  => array(),
			'render'   => array(
				'term'          => 'trp_admin_render_assignment_term',
				'election_date' => 'trp_el_render_date_cell',
				'ballots'       => 'trp_el_render_ballots_cell',
				'status'        => 'trp_el_render_status_cell',
			),
		),
	);
	return $entities;
}
add_filter( 'trp_admin_entities', 'trp_el_register_entity' );

function trp_el_render_date_cell( $item ) {
	return $item['election_date'] ? esc_html( mysql2date( get_option( 'date_format' ), $item['election_date'] ) ) : '—';
}

function trp_el_render_ballots_cell( $item ) {
	return (int) $item['ballot_count'];
}

function trp_el_statuses() {
	return array(
		'setup'   => __( 'Being set up / voting', 'troop_press' ),
		'partial' => __( 'Results partly applied', 'troop_press' ),
		'final'   => __( 'Results applied', 'troop_press' ),
	);
}

/**
 * Can candidates, voters, ballots and ties still change? Not once any result
 * has been applied (partial) or all of them (final).
 *
 * @param array $election Election.
 * @return bool
 */
function trp_el_is_open( $election ) {
	return ! in_array( $election['status'], array( 'partial', 'final' ), true );
}

/**
 * What has been applied so far (results applied in parts).
 *
 * @param array $election Election.
 * @return array spl (bool), pl (candidate ID => patrol ID), osp (patrol ID, 0 = left where they are), backups (bool)
 */
function trp_el_applied( $election ) {
	$applied = json_decode( (string) ( $election['applied'] ?? '' ), true );
	$applied = is_array( $applied ) ? $applied : array();
	return $applied + array(
		'spl'     => false,
		'pl'      => array(),
		'osp'     => null,
		'backups' => false,
	);
}

function trp_el_render_status_cell( $item ) {
	$statuses = trp_el_statuses();
	return esc_html( isset( $statuses[ $item['status'] ] ) ? $statuses[ $item['status'] ] : $item['status'] );
}

function trp_el_validate( $data, $id ) {
	if ( $id ) {
		$election = trp_el_get( $id );
		if ( $election && ! trp_el_is_open( $election ) ) {
			return array( __( 'Results of this election have been applied. Reopen it on its Results tab to change its settings.', 'troop_press' ) );
		}
	}
	return array();
}

/** New elections go straight to their setup screen. */
function trp_el_after_save( $id, $is_new ) {
	return trp_el_url( $id, $is_new ? 'setup' : 'setup', array( 'trp_el_msg' => $is_new ? 'created' : 'saved' ) );
}

/** Deleting an election deletes its candidates, voters and ballots. */
function trp_el_on_delete( $id ) {
	global $wpdb;
	foreach ( array( 'candidates', 'voters', 'ballots' ) as $name ) {
		$wpdb->delete( trp_el_table( $name ), array( 'election_id' => $id ), array( '%d' ) );
	}
}

/* ----- Helpers ----- */

function trp_el_url( $id, $view = 'setup', $args = array() ) {
	return trp_admin_url(
		'elections',
		array_merge(
			array(
				'action' => 'edit',
				'id'     => (int) $id,
				'view'   => $view,
			),
			$args
		)
	);
}

function trp_el_name( $row ) {
	$first = ! empty( $row['goes_by'] ) ? $row['goes_by'] : $row['first_name'];
	return $first . ' ' . $row['last_name'];
}

function trp_el_ordinal( $n ) {
	/* translators: ordinal choice column headings */
	$words = array( 1 => __( '1st Choice', 'troop_press' ), __( '2nd Choice', 'troop_press' ), __( '3rd Choice', 'troop_press' ) );
	/* translators: %d: choice number, e.g. 4 */
	return isset( $words[ $n ] ) ? $words[ $n ] : sprintf( __( '%dth Choice', 'troop_press' ), $n );
}

/**
 * Candidates, with names and patrol, in name order.
 *
 * @param int         $election_id Election.
 * @param string|null $race        spl, pl or null for both.
 * @return array[] keyed by candidate ID.
 */
function trp_el_candidates( $election_id, $race = null ) {
	global $wpdb;
	$c     = trp_el_table( 'candidates' );
	$r     = $wpdb->prefix . 'trp_roster';
	$p     = $wpdb->prefix . 'trp_patrols';
	$order = trp_name_order_sql( 'r' );
	$where = $race ? $wpdb->prepare( ' AND c.race = %s', $race ) : '';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.*, r.first_name, r.last_name, r.goes_by, p.name AS patrol_name FROM {$c} c JOIN {$r} r ON r.id = c.roster_id LEFT JOIN {$p} p ON p.id = c.patrol_id WHERE c.election_id = %d{$where} ORDER BY {$order}", $election_id ), ARRAY_A );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row['id'] ] = $row;
	}
	return $out;
}

/**
 * Voters, with names and patrol, by patrol then name.
 *
 * @param int $election_id Election.
 * @return array[] keyed by voter ID.
 */
function trp_el_voters( $election_id ) {
	global $wpdb;
	$v     = trp_el_table( 'voters' );
	$r     = $wpdb->prefix . 'trp_roster';
	$p     = $wpdb->prefix . 'trp_patrols';
	$order = trp_name_order_sql( 'r' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT v.*, r.first_name, r.last_name, r.goes_by, r.dob, p.name AS patrol_name, p.section AS patrol_section FROM {$v} v JOIN {$r} r ON r.id = v.roster_id LEFT JOIN {$p} p ON p.id = v.patrol_id WHERE v.election_id = %d ORDER BY p.name IS NULL, p.name, {$order}", $election_id ), ARRAY_A );
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row['id'] ] = $row;
	}
	return $out;
}

/**
 * @param int $election_id Election.
 * @return array[] keyed by ballot ID.
 */
function trp_el_ballots( $election_id ) {
	global $wpdb;
	$b    = trp_el_table( 'ballots' );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$b} WHERE election_id = %d ORDER BY id", $election_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$out  = array();
	foreach ( $rows as $row ) {
		$out[ (int) $row['id'] ] = $row;
	}
	return $out;
}

/**
 * Patrol of each person in a term.
 *
 * @param string $term Term start.
 * @return array roster ID => patrol row (id, name, section).
 */
function trp_el_patrols_in_term( $term ) {
	global $wpdb;
	$m   = $wpdb->prefix . 'trp_patrol_members';
	$p   = $wpdb->prefix . 'trp_patrols';
	$out = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT m.roster_id, p.id, p.name, p.section FROM {$m} m JOIN {$p} p ON p.id = m.patrol_id WHERE m.term_start = %s", $term ), ARRAY_A ) as $row ) {
		$out[ (int) $row['roster_id'] ] = $row;
	}
	return $out;
}

/**
 * People on the patrol leaders' council in a term: SPL, ASPLs (and their
 * sub-positions) and PLs.
 *
 * @param string $term Term start.
 * @return int[] Roster IDs.
 */
function trp_el_plc_ids( $term ) {
	global $wpdb;
	$a   = $wpdb->prefix . 'trp_assignments';
	$pos = $wpdb->prefix . 'trp_positions';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT a.roster_id FROM {$a} a JOIN {$pos} p ON p.id = a.position_id LEFT JOIN {$pos} pp ON pp.id = p.parent_id WHERE a.term_start = %s AND ( p.abbreviation IN ('SPL','ASPL','PL') OR pp.abbreviation = 'ASPL' OR p.title IN ('Senior Patrol Leader','Assistant Senior Patrol Leader','Patrol Leader') )", $term ) ) );
	// Held in the term, positions not limited to terms included (includes/ongoing.php).
	return array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT a.roster_id FROM {$a} a JOIN {$pos} p ON p.id = a.position_id LEFT JOIN {$pos} pp ON pp.id = p.parent_id WHERE " . trp_assignment_in_term_sql( $term, 'a' ) . " AND ( p.abbreviation IN ('SPL','ASPL','PL') OR pp.abbreviation = 'ASPL' OR p.title IN ('Senior Patrol Leader','Assistant Senior Patrol Leader','Patrol Leader') )" ) );
}

/**
 * Default ballot sections for one voter.
 *
 * @param array      $election Election.
 * @param array      $person   Roster row (id, dob).
 * @param array|null $patrol   Patrol in the voter term.
 * @param int[]      $plc      PLC roster IDs.
 * @return array votes_spl, votes_pl, osp_option
 */
function trp_el_voter_defaults( $election, $person, $patrol, $plc ) {
	$spl_rule   = trp_el_spl_rule( $election['spl_method'] );
	$pl_patrols = array_map( 'intval', array_filter( explode( ',', (string) $election['pl_patrols'] ) ) );
	$votes_pl   = $patrol && in_array( (int) $patrol['id'], $pl_patrols, true );
	$osp        = $votes_pl
		&& ! trp_el_section_is( $patrol['section'], 'OSP' )
		// && trp_el_osp_eligible( trp_el_age_months( $person['dob'], $election['term_start'] ), trp_el_known_rank( (int) $person['id'] ) );
		// The Settings rule (0.4.29): age as patrol selection counts it, rank earned by the term's first day.
		&& trp_el_osp_eligible( trp_el_age_months( $person['dob'], $election['term_start'] ), trp_el_known_rank( (int) $person['id'], $election['term_start'] ), trp_pick_age( $person['dob'], $election['term_start'] ) );
	return array(
		'votes_spl'  => 'plc' === $spl_rule['voters'] ? (int) in_array( (int) $person['id'], $plc, true ) : 1,
		'votes_pl'   => (int) $votes_pl,
		'osp_option' => (int) $osp,
	);
}

/**
 * The SPL candidate if there is exactly one: he is elected unopposed and the
 * SPL section is left off the ballots.
 *
 * @param array $cands Candidates (trp_el_candidates).
 * @return int Candidate ID, or 0 if there are none or several.
 */
function trp_el_spl_unopposed( $cands ) {
	$spl = array();
	foreach ( $cands as $cid => $c ) {
		if ( 'spl' === $c['race'] ) {
			$spl[] = (int) $cid;
		}
	}
	return 1 === count( $spl ) ? $spl[0] : 0;
}

/**
 * Results for an election.
 *
 * @param array $election Election.
 * @return array spl => count result, pl => array( key => count result ), pl_scope, cands, ballots
 */
function trp_el_results( $election ) {
	$tiebreaks = json_decode( (string) $election['tiebreaks'], true );
	$tiebreaks = is_array( $tiebreaks ) ? $tiebreaks : array();
	$cands     = trp_el_candidates( (int) $election['id'] );
	$ballots   = trp_el_ballots( (int) $election['id'] );
	$spl_rule  = trp_el_spl_rule( $election['spl_method'] );
	$pl_rule   = trp_el_pl_rule( $election['pl_method'] );

	$spl_ids = array();
	$pl_ids  = array();
	foreach ( $cands as $id => $c ) {
		if ( 'spl' === $c['race'] ) {
			$spl_ids[] = $id;
		} else {
			$pl_ids[ (int) $c['patrol_id'] ][] = $id;
		}
	}

	$spl_lists = array();
	$pl_lists  = array();
	foreach ( $ballots as $b ) {
		if ( null !== $b['spl'] ) {
			$spl_lists[] = trp_el_parse_ranks( $b['spl'] );
		}
		if ( null !== $b['pl'] ) {
			$pl_lists[ (int) $b['patrol_id'] ][] = trp_el_parse_ranks( $b['pl'] );
		}
	}

	// One SPL candidate: elected unopposed, no votes counted.
	$unopposed = trp_el_spl_unopposed( $cands );
	$spl       = $unopposed
		? array(
			'rounds'    => array(),
			'winners'   => array( $unopposed ),
			'tie'       => null,
			'ballots'   => 0,
			'unopposed' => true,
		)
		: trp_el_count( $spl_lists, $spl_ids, $spl_rule['count'], 1, $tiebreaks, 'spl' );

	$out = array(
		// 'spl'   => trp_el_count( $spl_lists, $spl_ids, $spl_rule['count'], 1, $tiebreaks, 'spl' ),
		'spl'      => $spl,
		'pl'       => array(),
		'pl_scope' => $pl_rule['scope'],
		'cands'    => $cands,
		'ballots'  => $ballots,
	);
	if ( 'pool' === $pl_rule['scope'] ) {
		$all_ids   = $pl_ids ? array_merge( ...array_values( $pl_ids ) ) : array();
		$all_lists = $pl_lists ? array_merge( ...array_values( $pl_lists ) ) : array();
		$out['pl'][0] = trp_el_count( $all_lists, $all_ids, 'seats', (int) $election['pl_seats'], $tiebreaks, 'pl' );
	} else {
		foreach ( $pl_ids as $patrol_id => $ids ) {
			$out['pl'][ $patrol_id ] = trp_el_count( isset( $pl_lists[ $patrol_id ] ) ? $pl_lists[ $patrol_id ] : array(), $ids, $pl_rule['count'], 1, $tiebreaks, 'pl-' . $patrol_id );
		}
	}
	return $out;
}

/**
 * One-list PL method: which patrol leader each voter's ballot puts them with.
 *
 * @param array $election Election.
 * @param array $results  From trp_el_results().
 * @return array winner candidate ID => roster IDs; 'osp' => roster IDs; 'none' => roster IDs.
 */
function trp_el_placement( $election, $results ) {
	$winners = isset( $results['pl'][0] ) ? $results['pl'][0]['winners'] : array();
	$groups  = array_fill_keys( $winners, array() );
	$groups['osp']  = array();
	$groups['none'] = array();
	if ( ! $winners ) {
		return $groups;
	}

	$voters  = trp_el_voters( (int) $election['id'] );
	$by_vote = array();
	foreach ( $results['ballots'] as $b ) {
		if ( $b['voter_id'] && null !== $b['pl'] ) {
			$by_vote[ (int) $b['voter_id'] ] = trp_el_parse_ranks( $b['pl'] );
		}
	}
	$winner_people = array();
	foreach ( $winners as $cid ) {
		$winner_people[ (int) $results['cands'][ $cid ]['roster_id'] ] = $cid;
	}

	foreach ( $voters as $vid => $v ) {
		$person = (int) $v['roster_id'];
		if ( isset( $winner_people[ $person ] ) ) {
			$groups[ $winner_people[ $person ] ][] = $person; // A patrol leader leads their own patrol.
			continue;
		}
		if ( ! (int) $v['votes_pl'] ) {
			continue;
		}
		$placed = false;
		foreach ( isset( $by_vote[ $vid ] ) ? $by_vote[ $vid ] : array() as $choice ) {
			if ( 'osp' === $choice || isset( $groups[ $choice ] ) ) {
				$groups[ $choice ][] = $person;
				$placed              = true;
				break;
			}
		}
		if ( ! $placed ) {
			$groups['none'][] = $person;
		}
	}
	return $groups;
}

/* ----- Assets ----- */

function trp_el_assets() {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'trp-elections' !== $page ) {
		return;
	}
	wp_register_style( 'trp-elections', false, array(), TRP_VERSION );
	wp_enqueue_style( 'trp-elections' );
	wp_add_inline_style(
		'trp-elections',
		'.trp-el-cols{display:flex;gap:16px;flex-wrap:wrap;align-items:flex-start}
.trp-el-box{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:12px 16px;flex:1 1 360px;min-width:0}
.trp-el-box h2{margin-top:0}
.trp-el-box ul.trp-el-cands{margin:0 0 10px}
.trp-el-box ul.trp-el-cands li{display:flex;gap:8px;align-items:center;margin:0;padding:4px 0;border-bottom:1px solid #f0f0f1}
.trp-el-box ul.trp-el-cands li span{flex:1}
.trp-el-inline{display:inline-flex;gap:6px;align-items:center;margin:0}
.trp-el-link-button{border:0;background:none;color:#b32d2e;cursor:pointer;padding:0}
.trp-el-voters td,.trp-el-voters th{padding:4px 8px;vertical-align:middle}
.trp-el-voters tr.is-off td{color:#8c8f94}
.trp-el-muted{color:#646970}
.trp-el-grid{border-collapse:collapse;margin:6px 0 14px}
.trp-el-grid th,.trp-el-grid td{border:1px solid #dcdcde;padding:4px 10px;text-align:center}
.trp-el-grid td:first-child,.trp-el-grid th:first-child{text-align:left}
.trp-el-enter{display:flex;gap:16px;align-items:flex-start}
.trp-el-enter-side{flex:0 0 260px;position:sticky;top:40px}
.trp-el-sort{margin:0 0 6px}
.trp-el-enter-list{background:#fff;border:1px solid #c3c4c7;border-radius:4px;max-height:calc(100vh - 120px);overflow:auto}
.trp-el-enter>.trp-el-enter-list{flex:0 0 260px}
.trp-el-enter-list a.is-failed{background:#fcf0f1}
.trp-el-failed{color:#b32d2e;font-weight:700}
#trp-el-entry{scroll-margin-top:40px}
.trp-el-enter-list a{display:flex;justify-content:space-between;padding:4px 10px;text-decoration:none;border-bottom:1px solid #f0f0f1}
.trp-el-enter-list a.is-current{background:#f0f6fc;font-weight:600}
.trp-el-enter-list .trp-el-done{color:#00a32a}
.trp-el-rounds{border-collapse:collapse;margin:8px 0}
.trp-el-rounds th,.trp-el-rounds td{border:1px solid #dcdcde;padding:4px 10px;text-align:center}
.trp-el-rounds td:first-child{text-align:left}
.trp-el-rounds tr.is-winner td{background:#edfaef;font-weight:600}
.trp-el-rounds td.is-out{color:#b32d2e}
.trp-el-tie{border-left:4px solid #dba617;background:#fcf9e8;padding:8px 12px;margin:8px 0}
.trp-el-group{margin:0 0 12px}
.trp-el-group h3{margin:0 0 4px}'
	);
}
add_action( 'admin_enqueue_scripts', 'trp_el_assets' );

/* ----- Manage screen ----- */

function trp_el_messages() {
	return array(
		'created'    => __( 'Election created. Next: candidates and voters.', 'troop_press' ),
		'saved'      => __( 'Saved.', 'troop_press' ),
		'cand_added' => __( 'Candidates added.', 'troop_press' ),
		'cand_none'  => __( 'No new candidates found. Applications for SPL or Patrol Leader for this term with status "Add to Ballot" are loaded.', 'troop_press' ),
		'cand_gone'  => __( 'Candidate removed.', 'troop_press' ),
		'cand_used'  => __( 'That candidate is on ballots already entered, so they were not removed. Delete those ballots first.', 'troop_press' ),
		'voters'     => __( 'Voters updated.', 'troop_press' ),
		'voter_gone' => __( 'Voter removed.', 'troop_press' ),
		'voters_clr' => __( 'Voter list cleared.', 'troop_press' ),
		'voter_used' => __( 'That voter has a ballot entered, so they were not removed. Delete their ballot on the Enter ballots tab first.', 'troop_press' ),
		'voters_used' => __( 'Some voters have ballots entered, so the list was not cleared. Delete those ballots on the Enter ballots tab first (Delete all ballots removes them all).', 'troop_press' ),
		'ballot'     => __( 'Ballot saved.', 'troop_press' ),
		'ballot_del' => __( 'Ballot deleted.', 'troop_press' ),
		'ballots_clr' => __( 'All ballots deleted. Tie decisions were cleared too.', 'troop_press' ),
		'tie'        => __( 'Tie decision saved.', 'troop_press' ),
		'ties_clear' => __( 'Tie decisions cleared.', 'troop_press' ),
		'applied'    => __( 'Results applied.', 'troop_press' ),
		'applied_part' => __( 'Applied. The rest can be applied when you are ready; ballots stay locked until then.', 'troop_press' ),
		'apply_none' => __( 'Nothing was selected to apply.', 'troop_press' ),
		'reopened'   => __( 'Election reopened. Assignments and patrols already created were not changed.', 'troop_press' ),
		'locked'     => __( 'The term being elected is locked, so results cannot be applied. Unlock it first.', 'troop_press' ),
	);
}

function trp_el_render_manage( $key, $entity, $id ) {
	$election = trp_el_get( $id );
	if ( ! $election ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Election not found.', 'troop_press' ) . '</p></div>';
		return;
	}

	$views = array(
		'setup'   => __( 'Candidates & voters', 'troop_press' ),
		'ballots' => __( 'Print ballots', 'troop_press' ),
		'enter'   => __( 'Enter ballots', 'troop_press' ),
		'results' => __( 'Results', 'troop_press' ),
		'edit'    => __( 'Settings', 'troop_press' ),
	);
	$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'setup'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$view  = isset( $views[ $view ] ) ? $view : 'setup';

	if ( 'edit' === $view ) {
		trp_admin_render_form( $key, $entity, $id );
		echo '<p><a href="' . esc_url( trp_el_url( $id ) ) . '">' . esc_html__( '← Back to the election', 'troop_press' ) . '</a></p>';
		return;
	}

	$statuses = trp_el_statuses();
	?>
	<h1 class="wp-heading-inline"><?php echo esc_html( $election['title'] ); ?></h1>
	<a href="<?php echo esc_url( trp_admin_url( 'elections' ) ); ?>" class="page-title-action"><?php esc_html_e( 'All elections', 'troop_press' ); ?></a>
	<hr class="wp-header-end">
	<p class="trp-el-muted">
		<?php
		echo esc_html(
			implode(
				' · ',
				array_filter(
					array(
						/* translators: %s: term label */
						sprintf( __( 'Leaders for %s', 'troop_press' ), trp_term_label( $election['term_start'] ) ),
						$election['election_date'] ? mysql2date( get_option( 'date_format' ), $election['election_date'] ) : '',
						(int) $election['anonymous'] ? __( 'Anonymous ballots', 'troop_press' ) : __( 'Named ballots', 'troop_press' ),
						$statuses[ $election['status'] ] ?? $election['status'],
					)
				)
			)
		);
		?>
	</p>
	<?php
	$msg      = isset( $_GET['trp_el_msg'] ) ? sanitize_key( wp_unslash( $_GET['trp_el_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$messages = trp_el_messages();
	if ( isset( $messages[ $msg ] ) ) {
		$type = in_array( $msg, array( 'cand_used', 'locked', 'cand_none', 'voter_used', 'voters_used', 'apply_none' ), true ) ? 'warning' : 'success';
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $messages[ $msg ] ) . '</p></div>';
	}
	if ( 'final' === $election['status'] && 'results' !== $view ) {
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The results of this election have been applied, so it can no longer be changed. Reopen it on the Results tab if you need to.', 'troop_press' ) . '</p></div>';
	} elseif ( 'partial' === $election['status'] && 'results' !== $view ) {
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Some results have been applied, so candidates, voters and ballots are locked. Apply the rest on the Results tab, or reopen the election there if you need to change something.', 'troop_press' ) . '</p></div>';
	}

	echo '<nav class="nav-tab-wrapper" style="margin-bottom:12px;">';
	foreach ( $views as $slug => $label ) {
		printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( trp_el_url( $id, $slug ) ), $slug === $view ? ' nav-tab-active' : '', esc_html( $label ) );
	}
	echo '</nav>';

	call_user_func( 'trp_el_view_' . $view, $election );
}

/**
 * Start of a POST form for an election action.
 *
 * @param array  $election Election.
 * @param string $action   admin-post action.
 * @param string $extra    Extra attributes.
 */
function trp_el_form_open( $election, $action, $extra = '' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . $extra . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attributes from callers.
	echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	echo '<input type="hidden" name="election" value="' . (int) $election['id'] . '">';
	wp_nonce_field( 'trp_el_' . (int) $election['id'] );
}

/* ----- View: candidates & voters ----- */

function trp_el_view_setup( $election ) {
	$id       = (int) $election['id'];
	$editable = trp_el_is_open( $election );
	$pl_rule  = trp_el_pl_rule( $election['pl_method'] );
	$cands    = trp_el_candidates( $id );
	$races    = array(
		'spl' => __( 'Senior Patrol Leader', 'troop_press' ),
		'pl'  => __( 'Patrol Leader', 'troop_press' ),
	);
	$methods  = array(
		'spl' => trp_election_spl_methods()[ $election['spl_method'] ] ?? '',
		'pl'  => trp_election_pl_methods()[ $election['pl_method'] ] ?? '',
	);
	if ( 'pool' === $pl_rule['scope'] ) {
		/* translators: %d: number of patrol leaders */
		$methods['pl'] .= ' ' . sprintf( __( '(%d to elect)', 'troop_press' ), (int) $election['pl_seats'] );
	}

	global $wpdb;
	$youth = $wpdb->get_results( "SELECT r.id, r.first_name, r.last_name, r.goes_by FROM {$wpdb->prefix}trp_roster r WHERE r.member_type = 'youth' AND r.status = 'active' ORDER BY " . trp_name_order_sql( 'r' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	?>
	<div class="trp-el-cols">
		<?php foreach ( $races as $race => $label ) : ?>
			<div class="trp-el-box">
				<h2><?php echo esc_html( $label ); ?></h2>
				<p class="trp-el-muted"><?php echo esc_html( $methods[ $race ] ); ?> · <a href="<?php echo esc_url( trp_el_url( $id, 'edit' ) ); ?>"><?php esc_html_e( 'change', 'troop_press' ); ?></a></p>
				<ul class="trp-el-cands">
					<?php
					$any = false;
					foreach ( $cands as $cid => $c ) :
						if ( $c['race'] !== $race ) {
							continue;
						}
						$any = true;
						?>
						<li>
							<span>
								<?php echo esc_html( trp_el_name( $c ) ); ?>
								<?php if ( 'pl' === $race && 'patrol' === $pl_rule['scope'] ) : ?>
									<em class="trp-el-muted">— <?php echo esc_html( $c['patrol_name'] ? $c['patrol_name'] : __( 'no patrol: not on any ballot', 'troop_press' ) ); ?></em>
								<?php endif; ?>
							</span>
							<?php if ( $editable ) : ?>
								<?php trp_el_form_open( $election, 'trp_el_candidates', ' class="trp-el-inline"' ); ?>
									<input type="hidden" name="op" value="remove">
									<input type="hidden" name="candidate" value="<?php echo (int) $cid; ?>">
									<button type="submit" class="trp-el-link-button" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name */ __( 'Remove %s', 'troop_press' ), trp_el_name( $c ) ) ); ?>">×</button>
								</form>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
					<?php if ( ! $any ) : ?>
						<li><span class="trp-el-muted"><?php esc_html_e( 'No candidates yet.', 'troop_press' ); ?></span></li>
					<?php endif; ?>
				</ul>
				<?php if ( 'spl' === $race && trp_el_spl_unopposed( $cands ) ) : ?>
					<p class="description"><?php esc_html_e( 'Only one candidate: elected unopposed. The SPL section is left off the ballots, and the Results tab shows them as the winner.', 'troop_press' ); ?></p>
				<?php endif; ?>
				<?php if ( $editable ) : ?>
					<?php trp_el_form_open( $election, 'trp_el_candidates', ' class="trp-el-inline"' ); ?>
						<input type="hidden" name="op" value="add">
						<input type="hidden" name="race" value="<?php echo esc_attr( $race ); ?>">
						<label class="screen-reader-text" for="trp-el-add-<?php echo esc_attr( $race ); ?>"><?php esc_html_e( 'Add candidate', 'troop_press' ); ?></label>
						<select id="trp-el-add-<?php echo esc_attr( $race ); ?>" name="person">
							<option value=""><?php esc_html_e( '— Add a candidate —', 'troop_press' ); ?></option>
							<?php foreach ( $youth as $y ) : ?>
								<option value="<?php echo (int) $y['id']; ?>"><?php echo esc_html( trp_el_name( $y ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php submit_button( __( 'Add', 'troop_press' ), 'secondary', '', false ); ?>
					</form>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ( $editable ) : ?>
		<p>
			<?php trp_el_form_open( $election, 'trp_el_candidates', ' class="trp-el-inline"' ); ?>
				<input type="hidden" name="op" value="load">
				<?php submit_button( __( 'Load candidates from applications', 'troop_press' ), 'secondary', '', false ); ?>
			</form>
			<span class="trp-el-muted"><?php esc_html_e( 'Adds everyone whose SPL or Patrol Leader application for this term is set to "Add to Ballot". Names already here are not added twice.', 'troop_press' ); ?></span>
		</p>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Voters', 'troop_press' ); ?></h2>
	<?php trp_el_voters_table( $election, $editable ); ?>
	<?php
}

function trp_el_voters_table( $election, $editable ) {
	$id     = (int) $election['id'];
	$voters = trp_el_voters( $id );
	$pl     = trp_el_pl_rule( $election['pl_method'] );
	$ranks  = trp_ranks( true );

	if ( $editable ) {
		echo '<p>';
		trp_el_form_open( $election, 'trp_el_voters', ' class="trp-el-inline"' );
		echo '<input type="hidden" name="op" value="load">';
		submit_button( $voters ? __( 'Add new scouts', 'troop_press' ) : __( 'Load voters', 'troop_press' ), $voters ? 'secondary' : 'primary', '', false );
		echo '</form> ';
		if ( $voters ) {
			trp_el_form_open( $election, 'trp_el_voters', ' class="trp-el-inline" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Set every voter\'s patrol and ballot sections back to the defaults? Ticks you changed by hand are lost.', 'troop_press' ) ) ) . ');"' );
			echo '<input type="hidden" name="op" value="reset">';
			submit_button( __( 'Reset to defaults', 'troop_press' ), 'secondary', '', false );
			echo '</form> ';
			trp_el_form_open( $election, 'trp_el_voters', ' class="trp-el-inline" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Remove every voter from this election? You can load them again afterwards.', 'troop_press' ) ) ) . ');"' );
			echo '<input type="hidden" name="op" value="clear">';
			submit_button( __( 'Clear voter list', 'troop_press' ), 'delete', '', false );
			echo '</form>';
			// Per-row Remove buttons submit this form (via form="...") so they
			// are not part of the Save voters form below.
			trp_el_form_open( $election, 'trp_el_voters', ' id="trp-el-remove-voter"' );
			echo '<input type="hidden" name="op" value="remove">';
			echo '</form>';
		}
		echo '</p>';
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %s: term label */
				__( 'Every active scout, with their patrol in %s. Everyone gets the SPL section (or only the patrol leaders\' council, if that is the SPL method). The Patrol Leader section goes to scouts in the patrols chosen in Settings; tick it for anyone else, e.g. new scouts moving up. "Move to OS Patrol" is offered to scouts who will be 15½ at the start of the term, or 15 and Star or above (rank from their rank records, or else their latest POR application; check scouts with no rank shown). Remove takes one scout off the list; "Add new scouts" adds back any active scout who is missing.', 'troop_press' ),
				trp_term_label( trp_el_voter_term( $election ) )
			)
		) . '</p>';
	}

	if ( ! $voters ) {
		echo '<p>' . esc_html__( 'No voters loaded yet.', 'troop_press' ) . '</p>';
		return;
	}

	$counts = array(
		'spl' => 0,
		'pl'  => 0,
		'osp' => 0,
	);
	foreach ( $voters as $v ) {
		$counts['spl'] += (int) $v['votes_spl'];
		$counts['pl']  += (int) $v['votes_pl'];
		$counts['osp'] += (int) $v['osp_option'];
	}
	/* translators: 1: SPL voters, 2: PL voters, 3: OSP option count */
	echo '<p><strong>' . esc_html( sprintf( __( '%1$d vote for SPL · %2$d vote for Patrol Leader · %3$d offered Move to OS Patrol', 'troop_press' ), $counts['spl'], $counts['pl'], $counts['osp'] ) ) . '</strong></p>';

	// Voters with a ballot entered can't be removed.
	$voted = $editable ? array_flip( trp_el_voters_with_ballots( $id ) ) : array();

	if ( $editable ) {
		trp_el_form_open( $election, 'trp_el_voters' );
		echo '<input type="hidden" name="op" value="save">';
	}
	?>
	<table class="widefat striped trp-el-voters" style="max-width:900px">
		<thead><tr>
			<th><?php esc_html_e( 'Scout', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Patrol', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Age at term start', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Rank', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'SPL', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Patrol Leader', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Move to OSP option', 'troop_press' ); ?></th>
			<?php if ( $editable ) : ?>
				<th><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'troop_press' ); ?></span></th>
			<?php endif; ?>
		</tr></thead>
		<tbody>
		<?php foreach ( $voters as $vid => $v ) : ?>
			<?php
			$months = trp_el_age_months( $v['dob'], $election['term_start'] );
			$rank   = trp_el_known_rank( (int) $v['roster_id'] );
			$off    = ! (int) $v['votes_spl'] && ! (int) $v['votes_pl'];
			?>
			<tr<?php echo $off ? ' class="is-off"' : ''; ?>>
				<td>
					<?php echo esc_html( trp_el_name( $v ) ); ?>
					<?php if ( $editable ) : ?>
						<input type="hidden" name="voters[]" value="<?php echo (int) $vid; ?>">
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( $v['patrol_name'] ? $v['patrol_name'] . ( $v['patrol_section'] ? ' (' . $v['patrol_section'] . ')' : '' ) : '—' ); ?></td>
				<td><?php echo null === $months ? '<span class="trp-el-muted">' . esc_html__( 'no birth date', 'troop_press' ) . '</span>' : esc_html( sprintf( /* translators: 1: years, 2: months */ __( '%1$d y %2$d m', 'troop_press' ), intdiv( $months, 12 ), $months % 12 ) ); ?></td>
				<td><?php echo esc_html( null !== $rank && isset( $ranks[ $rank ] ) ? $ranks[ $rank ] : '—' ); ?></td>
				<?php foreach ( array( 'spl' => 'votes_spl', 'pl' => 'votes_pl', 'osp' => 'osp_option' ) as $name => $col ) : ?>
					<td><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[<?php echo (int) $vid; ?>]" value="1" <?php checked( 1, (int) $v[ $col ] ); ?><?php disabled( ! $editable ); ?> aria-label="<?php echo esc_attr( trp_el_name( $v ) . ': ' . $name ); ?>"></td>
				<?php endforeach; ?>
				<?php if ( $editable ) : ?>
					<td style="text-align:right">
						<?php if ( isset( $voted[ $vid ] ) ) : ?>
							<span class="trp-el-muted" title="<?php esc_attr_e( 'Delete their ballot on the Enter ballots tab to remove them.', 'troop_press' ); ?>"><?php esc_html_e( 'ballot entered', 'troop_press' ); ?></span>
						<?php else : ?>
							<button type="submit" form="trp-el-remove-voter" name="voter" value="<?php echo (int) $vid; ?>" class="button-link trp-el-remove-voter" onclick="return confirm(<?php echo esc_attr( wp_json_encode( sprintf( /* translators: %s: name */ __( 'Remove %s from the voter list? Unsaved ticks on this page are lost.', 'troop_press' ), trp_el_name( $v ) ) ) ); ?>);" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name */ __( 'Remove %s', 'troop_press' ), trp_el_name( $v ) ) ); ?>"><?php esc_html_e( 'Remove', 'troop_press' ); ?></button>
						<?php endif; ?>
					</td>
				<?php endif; ?>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	if ( $editable ) {
		echo '<p class="submit">';
		submit_button( __( 'Save voters', 'troop_press' ), 'primary', 'submit', false );
		echo ' <span class="trp-el-tick-status trp-el-muted" aria-live="polite">' . esc_html__( 'Ticks are saved as you click them.', 'troop_press' ) . '</span></p>';
		echo '</form>';
		trp_el_voters_script( $id );
	}
}

/**
 * Save each voter tick as soon as it is clicked (the Save voters button stays as a fallback).
 *
 * @param int $election_id Election.
 */
function trp_el_voters_script( $election_id ) {
	$msgs = array(
		'saving' => __( 'Saving…', 'troop_press' ),
		'saved'  => __( 'Saved.', 'troop_press' ),
		'failed' => __( 'Could not save that tick. Click Save voters.', 'troop_press' ),
	);
	?>
	<script>
	( function () {
		var table = document.querySelector( ".trp-el-voters" );
		if ( ! table ) { return; }
		var form   = table.closest( "form" );
		var status = document.querySelector( ".trp-el-tick-status" );
		var msgs   = <?php echo wp_json_encode( $msgs ); ?>;
		var url    = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
		var nonce  = form.querySelector( "input[name=_wpnonce]" ).value;
		var dirty  = 0;
		function say( text, bad ) {
			status.textContent = text;
			status.style.color = bad ? "#b32d2e" : "";
		}
		table.addEventListener( "change", function ( e ) {
			var box = e.target;
			var m = box.name ? box.name.match( /^(spl|pl|osp)\[(\d+)\]$/ ) : null;
			if ( ! m ) { return; }
			var body = new FormData();
			body.append( "action", "trp_el_voter_tick" );
			body.append( "election", <?php echo (int) $election_id; ?> );
			body.append( "voter", m[2] );
			body.append( "field", m[1] );
			body.append( "value", box.checked ? 1 : 0 );
			body.append( "_wpnonce", nonce );
			dirty++;
			say( msgs.saving );
			fetch( url, { method: "POST", body: body, credentials: "same-origin" } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					if ( ! res || ! res.success ) { throw new Error( "fail" ); }
					var row = box.closest( "tr" );
					[ "spl", "pl", "osp" ].forEach( function ( f ) {
						var other = row.querySelector( "input[name=\"" + f + "[" + m[2] + "]\"]" );
						if ( other ) { other.checked = !! res.data[ f ]; }
					} );
					row.classList.toggle( "is-off", ! res.data.spl && ! res.data.pl );
					dirty--;
					if ( ! dirty ) { say( msgs.saved ); }
				} )
				.catch( function () { say( msgs.failed, true ); } );
		} );
		window.addEventListener( "beforeunload", function ( e ) {
			if ( dirty > 0 ) { e.preventDefault(); e.returnValue = ""; }
		} );
	} )();
	</script>
	<?php
}

/**
 * Save one voter tick (AJAX: trp_el_voter_tick).
 */
function trp_el_ajax_voter_tick() {
	global $wpdb;
	$eid = isset( $_POST['election'] ) ? absint( $_POST['election'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next.
	// if ( ! current_user_can( trp_admin_capability() ) || ! check_ajax_referer( 'trp_el_' . $eid, '_wpnonce', false ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'edit' ) || ! check_ajax_referer( 'trp_el_' . $eid, '_wpnonce', false ) ) {
		wp_send_json_error( null, 403 );
	}
	$election = trp_el_get( $eid );
	$columns  = array(
		'spl' => 'votes_spl',
		'pl'  => 'votes_pl',
		'osp' => 'osp_option',
	);
	$field = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
	$vid   = isset( $_POST['voter'] ) ? absint( $_POST['voter'] ) : 0;
	$value = ! empty( $_POST['value'] ) ? 1 : 0;
	if ( ! $election || ! trp_el_is_open( $election ) || ! isset( $columns[ $field ] ) ) {
		wp_send_json_error( null, 400 );
	}
	$table = trp_el_table( 'voters' );
	$data  = array( $columns[ $field ] => $value );
	if ( 'pl' === $field && ! $value ) {
		$data['osp_option'] = 0; // Move to OSP is part of the Patrol Leader section.
	}
	if ( 'osp' === $field && $value ) {
		$data['votes_pl'] = 1;
	}
	$wpdb->update(
		$table,
		$data,
		array(
			'id'          => $vid,
			'election_id' => $eid,
		),
		array_fill( 0, count( $data ), '%d' ),
		array( '%d', '%d' )
	);
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT votes_spl, votes_pl, osp_option FROM {$table} WHERE id = %d AND election_id = %d", $vid, $eid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $row ) {
		wp_send_json_error( null, 404 );
	}
	wp_send_json_success(
		array(
			'spl' => (int) $row['votes_spl'],
			'pl'  => (int) $row['votes_pl'],
			'osp' => (int) $row['osp_option'],
		)
	);
}
add_action( 'wp_ajax_trp_el_voter_tick', 'trp_el_ajax_voter_tick' );

/* ----- View: print ballots ----- */

function trp_el_view_ballots( $election ) {
	$id     = (int) $election['id'];
	$voters = array_filter(
		trp_el_voters( $id ),
		function ( $v ) {
			return (int) $v['votes_spl'] || (int) $v['votes_pl'];
		}
	);
	$print  = admin_url( 'admin-post.php?action=trp_el_print&election=' . $id );
	$cands  = trp_el_candidates( $id );
	$races  = wp_list_pluck( $cands, 'race' );
	// SPL unopposed: SPL-only voters get no ballot.
	$unopposed = trp_el_spl_unopposed( $cands );
	if ( $unopposed ) {
		$voters = array_filter(
			$voters,
			function ( $v ) {
				return (bool) (int) $v['votes_pl'];
			}
		);
	}
	?>
	<?php if ( $unopposed ) : ?>
		<div class="notice notice-info inline"><p>
			<?php
			/* translators: %s: name */
			echo esc_html( sprintf( __( '%s is the only Senior Patrol Leader candidate, so they are elected unopposed and the SPL section is left off the ballots. Add another SPL candidate to put it back.', 'troop_press' ), trp_el_name( $cands[ $unopposed ] ) ) );
			?>
		</p></div>
	<?php endif; ?>
	<?php if ( ! in_array( 'spl', $races, true ) || ! in_array( 'pl', $races, true ) ) : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'Some sections have no candidates yet. Add them on the Candidates & voters tab before printing.', 'troop_press' ); ?></p></div>
	<?php endif; ?>
	<p>
		<?php
		echo esc_html(
			(int) $election['anonymous']
				/* translators: %d: number of ballots */
				? sprintf( _n( '%d ballot, one per voter, without names (each has only the sections that voter gets).', '%d ballots, one per voter, without names (each has only the sections that voter gets).', count( $voters ), 'troop_press' ), count( $voters ) )
				/* translators: %d: number of ballots */
				: sprintf( _n( '%d ballot, one per voter, with their name and patrol.', '%d ballots, one per voter, with their name and patrol.', count( $voters ), 'troop_press' ), count( $voters ) )
		);
		?>
	</p>
	<p>
		<?php $pdf = admin_url( 'admin-post.php?action=trp_el_pdf&election=' . $id ); // Same ballots as one PDF file (admin/ballots-pdf.php). ?>
		<a class="button button-primary" href="<?php echo esc_url( $pdf ); ?>"><?php esc_html_e( 'Download all ballots (PDF)', 'troop_press' ); ?></a>
		<a class="button" target="_blank" href="<?php echo esc_url( $print ); ?>"><?php esc_html_e( 'Print all ballots', 'troop_press' ); ?></a>
		<a class="button" target="_blank" href="<?php echo esc_url( $print . '&blank=1' ); ?>"><?php esc_html_e( 'Print a spare blank ballot', 'troop_press' ); ?></a>
		<a class="button" href="<?php echo esc_url( $pdf . '&blank=1' ); ?>"><?php esc_html_e( 'Blank ballot (PDF)', 'troop_press' ); ?></a>
	</p>
	<?php // <p class="description">Opens in a new tab, one ballot per page. Use your browser's Print (Ctrl+P); turn off headers and footers for a cleaner page.</p> ?>
	<p class="description"><?php esc_html_e( 'Download gives one PDF file with every ballot, one per page (US Letter), to print or send to a print shop. Print opens all the ballots together in one new tab and opens the print dialog; turn off headers and footers (under More settings) for a cleaner page.', 'troop_press' ); ?></p>
	<?php
	$patrols = array_unique( array_filter( wp_list_pluck( $voters, 'patrol_name', 'patrol_id' ) ) );
	if ( $patrols ) {
		echo '<p>' . esc_html__( 'Or print one patrol:', 'troop_press' ) . ' ';
		$links = array();
		foreach ( $patrols as $pid => $name ) {
			// $links[] = '<a target="_blank" href="' . esc_url( $print . '&patrol=' . (int) $pid ) . '">' . esc_html( $name ) . '</a>';
			$links[] = '<a target="_blank" href="' . esc_url( $print . '&patrol=' . (int) $pid ) . '">' . esc_html( $name ) . '</a> (<a href="' . esc_url( $pdf . '&patrol=' . (int) $pid ) . '">PDF</a>)';
		}
		echo implode( ' · ', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
}

/**
 * Printable ballots (admin-post.php?action=trp_el_print).
 */
function trp_el_handle_print() {
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only page.
	$election = trp_el_get( isset( $_GET['election'] ) ? absint( $_GET['election'] ) : 0 );
	if ( ! $election ) {
		wp_die( esc_html__( 'Election not found.', 'troop_press' ) );
	}
	$blank  = ! empty( $_GET['blank'] );
	$patrol = isset( $_GET['patrol'] ) ? absint( $_GET['patrol'] ) : 0;
	// phpcs:enable

	// Which ballots and positions: shared with the PDF (trp_el_handle_pdf), so moved into functions.
	$cands     = trp_el_candidates( (int) $election['id'] );
	$pages     = trp_el_ballot_pages( $election, $blank, $patrol );
	$positions = trp_el_ballot_positions();

	header( 'Content-Type: text/html; charset=utf-8' );
	trp_el_print_html( $election, $blank, $pages, $cands, $positions );
	exit;
}
add_action( 'admin_post_trp_el_print', 'trp_el_handle_print' );

/**
 * The ballots to print: one per voter (optionally one patrol), or blank spares.
 *
 * @param array $election Election.
 * @param bool  $blank    Blank spare(s) instead of one per voter.
 * @param int   $patrol   Only voters in this patrol (0 = all).
 * @return array[] Each: name, patrol, spl (bool), pl (null = no PL section, 0 = pool, patrol ID), osp (bool).
 */
function trp_el_ballot_pages( $election, $blank, $patrol = 0 ) {
	$pl_rule = trp_el_pl_rule( $election['pl_method'] );
	$pages   = array();
	// One SPL candidate (elected unopposed): no SPL section on any ballot.
	$spl_on  = ! trp_el_spl_unopposed( trp_el_candidates( (int) $election['id'] ) );
	if ( $blank ) {
		if ( 'pool' === $pl_rule['scope'] ) {
			$pages[] = array(
				'name'   => '',
				'patrol' => '',
				'spl'    => $spl_on,
				'pl'     => 0,
				'osp'    => true,
			);
		} else {
			global $wpdb;
			$ids = array_filter( array_map( 'intval', explode( ',', (string) $election['pl_patrols'] ) ) );
			foreach ( $ids as $pid ) {
				$pages[] = array(
					'name'   => '',
					'patrol' => (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}trp_patrols WHERE id = %d", $pid ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					'spl'    => $spl_on,
					'pl'     => $pid,
					'osp'    => false,
				);
			}
		}
	} else {
		foreach ( trp_el_voters( (int) $election['id'] ) as $v ) {
			// Was: skip if ( ! votes_spl && ! votes_pl ). Now also skip SPL-only voters when SPL is unopposed.
			if ( ( ! ( $spl_on && (int) $v['votes_spl'] ) && ! (int) $v['votes_pl'] ) || ( $patrol && (int) $v['patrol_id'] !== $patrol ) ) {
				continue;
			}
			$pages[] = array(
				'name'   => (int) $election['anonymous'] ? '' : trp_el_name( $v ),
				'patrol' => (string) $v['patrol_name'],
				'spl'    => $spl_on && (int) $v['votes_spl'],
				'pl'     => (int) $v['votes_pl'] ? ( 'pool' === $pl_rule['scope'] ? 0 : (int) $v['patrol_id'] ) : null,
				'osp'    => (bool) (int) $v['osp_option'],
			);
		}
	}
	return $pages;
}

/**
 * The SPL and PL positions (title, description) for the ballot headings.
 *
 * @return array race => position row or null.
 */
function trp_el_ballot_positions() {
	global $wpdb;
	$positions = array();
	foreach ( array( 'spl', 'pl' ) as $race ) {
		$pid                = trp_el_race_position_id( $race );
		$positions[ $race ] = $pid ? $wpdb->get_row( $wpdb->prepare( "SELECT title, description FROM {$wpdb->prefix}trp_positions WHERE id = %d", $pid ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	return $positions;
}

/**
 * The printable ballots page (HTML).
 *
 * @param array   $election  Election.
 * @param bool    $blank     Spare blank ballot(s).
 * @param array[] $pages     From trp_el_ballot_pages().
 * @param array   $cands     Candidates.
 * @param array   $positions From trp_el_ballot_positions().
 */
function trp_el_print_html( $election, $blank, $pages, $cands, $positions ) {
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<?php // The title is also the suggested file name for "Save as PDF". ?>
<title><?php echo esc_html( $election['title'] . ' – ' . ( $blank ? __( 'Blank ballot', 'troop_press' ) : __( 'Ballots', 'troop_press' ) ) ); ?></title>
<style>
	body{font:12px/1.35 Arial,Helvetica,sans-serif;color:#000;margin:0;padding:16px}
	.toolbar{margin:0 0 16px;font-size:14px}
	.ballot{border:1px solid #000;max-width:7.5in;margin:0 auto 24px;page-break-after:always;break-after:page}
	.ballot:last-child{page-break-after:auto;break-after:auto}
	.head{display:flex;justify-content:space-around;font-weight:bold;font-size:14px;padding:8px;border-bottom:1px solid #000}
	.head .blank{display:inline-block;min-width:2.2in;border-bottom:1px solid #000}
	.section{padding:8px 12px;border-bottom:1px solid #000;text-align:center}
	.section:last-child{border-bottom:0}
	.section h2{font-size:15px;margin:4px 0}
	.open{margin:2px 0 6px}
	.desc{margin:0 0 8px}
	table{margin:10px auto;border-collapse:collapse}
	td,th{padding:3px 14px;font-weight:normal}
	td.name{text-align:right;white-space:nowrap}
	.box{display:inline-block;width:13px;height:13px;border:1px solid #555;border-radius:2px}
	.how{font-size:11px;margin:8px 0 2px}
	.title{text-align:center;font-size:11px;color:#444;padding-top:4px}
	@media print{.toolbar{display:none}body{padding:0}.ballot{margin:0 auto}}
</style>
</head>
<body>
<div class="toolbar">
	<button type="button" onclick="window.print()"><?php esc_html_e( 'Print', 'troop_press' ); ?></button>
	<?php
	/* translators: %d: number of ballots */
	echo esc_html( sprintf( _n( '%d ballot', '%d ballots', count( $pages ), 'troop_press' ), count( $pages ) ) );
	?>
</div>
	<?php
	if ( ! $pages ) {
		echo '<p>' . esc_html__( 'No ballots to print. Load voters on the Candidates & voters tab.', 'troop_press' ) . '</p>';
	}
	foreach ( $pages as $page ) {
		trp_el_print_ballot( $election, $page, $cands, $positions );
	}
	?>
	<?php if ( $pages ) : ?>
		<script>window.addEventListener( 'load', function () { window.print(); } );</script>
	<?php endif; ?>
</body>
</html>
	<?php
}

/**
 * One printed ballot.
 *
 * @param array $election  Election.
 * @param array $page      name, patrol, spl (bool), pl (null = none, 0 = pool, patrol ID), osp.
 * @param array $cands     Candidates.
 * @param array $positions race => position row.
 */
function trp_el_print_ballot( $election, $page, $cands, $positions ) {
	$spl_rule = trp_el_spl_rule( $election['spl_method'] );
	$pl_rule  = trp_el_pl_rule( $election['pl_method'] );
	$named    = ! (int) $election['anonymous'];
	?>
	<div class="ballot">
		<div class="title"><?php echo esc_html( trim( trp_unit_name() . ' · ' . $election['title'], ' ·' ) ); ?></div>
		<div class="head">
			<?php if ( $named ) : ?>
				<span><?php esc_html_e( 'Voter\'s Full Name', 'troop_press' ); ?></span>
				<span><?php echo '' !== $page['name'] ? esc_html( $page['name'] ) : '<span class="blank"></span>'; ?></span>
			<?php endif; ?>
			<span><?php esc_html_e( 'Patrol:', 'troop_press' ); ?></span>
			<span><?php echo '' !== $page['patrol'] ? esc_html( $page['patrol'] ) : '<span class="blank" style="min-width:1.2in"></span>'; ?></span>
		</div>
		<?php
		if ( $page['spl'] ) {
			$list = array_filter(
				$cands,
				function ( $c ) {
					return 'spl' === $c['race'];
				}
			);
			trp_el_print_section( $positions['spl'], __( 'Senior Patrol Leader', 'troop_press' ), __( 'One (1) Position Open', 'troop_press' ), $list, false, $spl_rule['count'], 1, (int) $election['max_ranks'] );
		}
		if ( null !== $page['pl'] ) {
			$pool = 'pool' === $pl_rule['scope'];
			$list = array_filter(
				$cands,
				function ( $c ) use ( $page, $pool ) {
					return 'pl' === $c['race'] && ( $pool || (int) $c['patrol_id'] === (int) $page['pl'] );
				}
			);
			$open = $pool ? __( 'One (1) Position Open per Regular Patrol', 'troop_press' ) : __( 'One (1) Position Open in your patrol', 'troop_press' );
			trp_el_print_section( $positions['pl'], __( 'Patrol Leader', 'troop_press' ), $open, $list, $page['osp'], $pl_rule['count'], (int) $election['pl_seats'], (int) $election['max_ranks'] );
		}
		?>
	</div>
	<?php
}

function trp_el_print_section( $position, $fallback_title, $open, $cands, $osp, $count, $seats, $max_ranks ) {
	$columns = 'plurality' === $count ? 1 : max( 1, $max_ranks );
	?>
	<div class="section">
		<h2><?php echo esc_html( $position ? $position['title'] : $fallback_title ); ?></h2>
		<p class="open"><?php echo esc_html( $open ); ?></p>
		<?php if ( $position && $position['description'] ) : ?>
			<div class="desc"><?php echo wp_kses_post( wpautop( $position['description'] ) ); ?></div>
		<?php endif; ?>
		<?php if ( $osp ) : ?>
			<p><?php esc_html_e( 'If you wish to move to an Older Scout Patrol (OSP), you may select that as a preference.', 'troop_press' ); ?></p>
		<?php endif; ?>
		<table>
			<tr>
				<td></td>
				<?php for ( $i = 1; $i <= $columns; $i++ ) : ?>
					<th><?php echo esc_html( 1 === $columns ? __( 'Vote', 'troop_press' ) : trp_el_ordinal( $i ) ); ?></th>
				<?php endfor; ?>
			</tr>
			<?php foreach ( $cands as $c ) : ?>
				<tr>
					<td class="name"><?php echo esc_html( trp_el_name( $c ) ); ?></td>
					<?php for ( $i = 1; $i <= $columns; $i++ ) : ?>
						<td><span class="box"></span></td>
					<?php endfor; ?>
				</tr>
			<?php endforeach; ?>
			<?php if ( $osp ) : ?>
				<tr>
					<td class="name"><?php esc_html_e( 'Move to OS Patrol', 'troop_press' ); ?></td>
					<?php for ( $i = 1; $i <= $columns; $i++ ) : ?>
						<td><span class="box"></span></td>
					<?php endfor; ?>
				</tr>
			<?php endif; ?>
		</table>
		<p class="how"><?php echo esc_html( trp_el_count_explained( $count, $seats ) ); ?></p>
		<?php if ( 'seats' === $count ) : ?>
			<p class="how"><strong><?php esc_html_e( 'EVERY ATTEMPT WILL BE MADE TO ASSIGN SCOUTS TO THEIR FIRST CHOICE PATROL LEADER', 'troop_press' ); ?></strong></p>
		<?php endif; ?>
	</div>
	<?php
}

/* ----- View: enter ballots ----- */

/**
 * Candidates a ballot's PL section offers.
 *
 * @param array $election  Election.
 * @param array $cands     All candidates.
 * @param int   $patrol_id Voter's patrol.
 * @return array
 */
function trp_el_pl_choices( $election, $cands, $patrol_id ) {
	$pool = 'pool' === trp_el_pl_rule( $election['pl_method'] )['scope'];
	return array_filter(
		$cands,
		function ( $c ) use ( $pool, $patrol_id ) {
			return 'pl' === $c['race'] && ( $pool || (int) $c['patrol_id'] === (int) $patrol_id );
		}
	);
}

/**
 * Grid of radio buttons matching the paper ballot (one per rank column).
 *
 * @param string $name     spl or pl.
 * @param string $title    Section title.
 * @param array  $cands    Candidates.
 * @param bool   $osp      Offer Move to OS Patrol.
 * @param string $count    Count method.
 * @param int    $max      Rank columns.
 * @param array  $selected Current ranking.
 */
function trp_el_entry_grid( $name, $title, $cands, $osp, $count, $max, $selected ) {
	$columns = 'plurality' === $count ? 1 : max( 1, $max );
	$rows    = array();
	foreach ( $cands as $cid => $c ) {
		$rows[ (string) $cid ] = trp_el_name( $c );
	}
	if ( $osp ) {
		$rows['osp'] = __( 'Move to OS Patrol', 'troop_press' );
	}
	?>
	<h3><?php echo esc_html( $title ); ?></h3>
	<?php if ( ! $rows ) : ?>
		<p class="trp-el-muted"><?php esc_html_e( 'No candidates for this section.', 'troop_press' ); ?></p>
		<?php return; ?>
	<?php endif; ?>
	<table class="trp-el-grid">
		<tr>
			<th></th>
			<?php for ( $i = 1; $i <= $columns; $i++ ) : ?>
				<th><?php echo esc_html( 1 === $columns ? __( 'Vote', 'troop_press' ) : trp_el_ordinal( $i ) ); ?></th>
			<?php endfor; ?>
		</tr>
		<?php foreach ( $rows as $value => $label ) : ?>
			<tr>
				<td><?php echo esc_html( $label ); ?></td>
				<?php for ( $i = 1; $i <= $columns; $i++ ) : ?>
					<td><input type="radio" name="<?php echo esc_attr( $name . '[' . $i . ']' ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( isset( $selected[ $i - 1 ] ) && (string) $selected[ $i - 1 ] === (string) $value ); ?> aria-label="<?php echo esc_attr( $label . ': ' . trp_el_ordinal( $i ) ); ?>"></td>
				<?php endfor; ?>
			</tr>
		<?php endforeach; ?>
	</table>
	<p><button type="button" class="button-link" onclick="this.closest('form').querySelectorAll('input[name^=&quot;<?php echo esc_attr( $name ); ?>[&quot;]').forEach(function(r){r.checked=false;})"><?php esc_html_e( 'Clear this section', 'troop_press' ); ?></button></p>
	<?php
}

function trp_el_view_enter( $election ) {
	$id       = (int) $election['id'];
	$editable = trp_el_is_open( $election );
	$cands    = trp_el_candidates( $id );
	$ballots  = trp_el_ballots( $id );
	$spl_rule = trp_el_spl_rule( $election['spl_method'] );
	$pl_rule  = trp_el_pl_rule( $election['pl_method'] );
	$spl_c    = array_filter(
		$cands,
		function ( $c ) {
			return 'spl' === $c['race'];
		}
	);
	// SPL unopposed: nothing to enter for SPL.
	if ( trp_el_spl_unopposed( $cands ) ) {
		$spl_c = array();
	}

	if ( (int) $election['anonymous'] ) {
		trp_el_view_enter_anonymous( $election, $cands, $ballots, $spl_c, $spl_rule, $pl_rule, $editable );
		return;
	}

	$voters = array_filter(
		trp_el_voters( $id ),
		function ( $v ) use ( $spl_c ) {
			// return (int) $v['votes_spl'] || (int) $v['votes_pl'];
			return ( $spl_c && (int) $v['votes_spl'] ) || (int) $v['votes_pl'];
		}
	);
	if ( ! $voters ) {
		echo '<p>' . esc_html__( 'Load voters on the Candidates & voters tab first.', 'troop_press' ) . '</p>';
		return;
	}
	$by_voter = array();
	foreach ( $ballots as $b ) {
		if ( $b['voter_id'] ) {
			$by_voter[ (int) $b['voter_id'] ] = $b;
		}
	}

	// List order: last name (default) or patrol.
	$sort = isset( $_GET['sort'] ) && 'patrol' === $_GET['sort'] ? 'patrol' : 'name'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'name' === $sort ) {
		uasort(
			$voters,
			function ( $a, $b ) {
				$ka = strtolower( remove_accents( $a['last_name'] . ' ' . ( $a['goes_by'] ? $a['goes_by'] : $a['first_name'] ) ) );
				$kb = strtolower( remove_accents( $b['last_name'] . ' ' . ( $b['goes_by'] ? $b['goes_by'] : $b['first_name'] ) ) );
				return strcmp( $ka, $kb );
			}
		);
	}
	$list_name = function ( $v ) use ( $sort ) {
		$first = $v['goes_by'] ? $v['goes_by'] : $v['first_name'];
		return 'name' === $sort ? $v['last_name'] . ', ' . $first : $first . ' ' . $v['last_name'];
	};
	$sort_args = 'patrol' === $sort ? array( 'sort' => 'patrol' ) : array();

	$current = isset( $_GET['voter'] ) ? absint( $_GET['voter'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! isset( $voters[ $current ] ) ) {
		$current = 0;
		foreach ( $voters as $vid => $v ) {
			if ( ! isset( $by_voter[ $vid ] ) ) {
				$current = $vid;
				break;
			}
		}
	}

	// Which grids each voter's ballot has (a "template" per combination).
	$pool      = 'pool' === $pl_rule['scope'];
	$pl_count  = 'seats' === $pl_rule['count'] ? 'ranked' : $pl_rule['count'];
	$max       = (int) $election['max_ranks'];
	$templates = array();
	$tkey      = function ( $v ) use ( $spl_c, $pool ) {
		$key = $spl_c && (int) $v['votes_spl'] ? 's' : '';
		if ( (int) $v['votes_pl'] ) {
			$key .= '|' . ( $pool ? 'pool' : 'p' . (int) $v['patrol_id'] ) . ( (int) $v['osp_option'] ? 'o' : '' );
		}
		return $key;
	};
	$grids = function ( $v, $ballot ) use ( $election, $cands, $spl_c, $spl_rule, $pl_count, $max ) {
		ob_start();
		if ( $spl_c && (int) $v['votes_spl'] ) {
			trp_el_entry_grid( 'spl', __( 'Senior Patrol Leader', 'troop_press' ), $spl_c, false, $spl_rule['count'], $max, $ballot ? trp_el_parse_ranks( $ballot['spl'] ) : array() );
		}
		if ( (int) $v['votes_pl'] ) {
			trp_el_entry_grid( 'pl', __( 'Patrol Leader', 'troop_press' ), trp_el_pl_choices( $election, $cands, (int) $v['patrol_id'] ), (bool) (int) $v['osp_option'], $pl_count, $max, $ballot ? trp_el_parse_ranks( $ballot['pl'] ) : array() );
		}
		return ob_get_clean();
	};
	if ( $editable ) {
		foreach ( $voters as $v ) {
			$key = $tkey( $v );
			if ( ! isset( $templates[ $key ] ) ) {
				$templates[ $key ] = $grids( $v, null );
			}
		}
	}

	$entered = count( array_intersect_key( $by_voter, $voters ) );
	echo '<p><strong>';
	/* translators: 1: ballots entered, 2: voters */
	printf( esc_html__( '%1$s of %2$s ballots entered.', 'troop_press' ), '<span class="trp-el-entered">' . (int) $entered . '</span>', (int) count( $voters ) );
	echo '</strong> <span class="trp-el-muted">' . esc_html__( 'Scouts who did not vote can simply be skipped.', 'troop_press' ) . '</span></p>';
	trp_el_clear_ballots_form( $election, count( $ballots ), $editable );
	?>
	<div class="trp-el-enter-alert notice notice-error inline" hidden><p></p></div>
	<div class="trp-el-enter">
		<div class="trp-el-enter-side">
			<p class="trp-el-sort">
				<?php esc_html_e( 'Sort:', 'troop_press' ); ?>
				<?php if ( 'name' === $sort ) : ?>
					<strong><?php esc_html_e( 'Last name', 'troop_press' ); ?></strong> · <a href="<?php echo esc_url( trp_el_url( $id, 'enter', array( 'sort' => 'patrol' ) ) ); ?>"><?php esc_html_e( 'Patrol', 'troop_press' ); ?></a>
				<?php else : ?>
					<a href="<?php echo esc_url( trp_el_url( $id, 'enter' ) ); ?>"><?php esc_html_e( 'Last name', 'troop_press' ); ?></a> · <strong><?php esc_html_e( 'Patrol', 'troop_press' ); ?></strong>
				<?php endif; ?>
			</p>
			<div class="trp-el-enter-list">
				<?php foreach ( $voters as $vid => $v ) : ?>
					<?php $b = isset( $by_voter[ $vid ] ) ? $by_voter[ $vid ] : null; ?>
					<a href="<?php echo esc_url( trp_el_url( $id, 'enter', array( 'voter' => $vid ) + $sort_args ) ); ?>" class="<?php echo $vid === $current ? 'is-current' : ''; ?>"
						data-voter="<?php echo (int) $vid; ?>"
						data-key="<?php echo esc_attr( $tkey( $v ) ); ?>"
						data-name="<?php echo esc_attr( trp_el_name( $v ) ); ?>"
						data-patrol="<?php echo esc_attr( (string) $v['patrol_name'] ); ?>"
						data-ballot="<?php echo $b ? (int) $b['id'] : ''; ?>"
						data-spl="<?php echo esc_attr( $b ? (string) $b['spl'] : '' ); ?>"
						data-pl="<?php echo esc_attr( $b ? (string) $b['pl'] : '' ); ?>">
						<span><?php echo esc_html( $list_name( $v ) ); ?> <span class="trp-el-muted"><?php echo esc_html( (string) $v['patrol_name'] ); ?></span></span>
						<span class="trp-el-mark"><?php echo $b ? '<span class="trp-el-done" title="' . esc_attr__( 'Entered', 'troop_press' ) . '">✓</span>' : ''; ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>
		<div class="trp-el-box" id="trp-el-entry">
			<p class="trp-el-alldone"<?php echo $current ? ' hidden' : ''; ?>><?php esc_html_e( 'Every ballot has been entered. Pick a name on the left to check or change one.', 'troop_press' ); ?></p>
			<?php
			$v      = $current ? $voters[ $current ] : null;
			$ballot = $current && isset( $by_voter[ $current ] ) ? $by_voter[ $current ] : null;
			?>
			<div class="trp-el-entry-form"<?php echo $current ? '' : ' hidden'; ?>>
				<h2><span class="trp-el-entry-name"><?php echo esc_html( $v ? trp_el_name( $v ) : '' ); ?></span> <span class="trp-el-muted trp-el-entry-patrol" style="font-weight:400"><?php echo esc_html( $v ? (string) $v['patrol_name'] : '' ); ?></span></h2>
				<?php if ( $editable ) : ?>
					<?php trp_el_form_open( $election, 'trp_el_ballot_save', ' id="trp-el-ballot-form"' ); ?>
					<input type="hidden" name="voter" value="<?php echo (int) $current; ?>">
				<?php endif; ?>
				<div class="trp-el-grids"><?php echo $v ? $grids( $v, $ballot ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></div>
				<?php if ( $editable ) : ?>
					<?php submit_button( $ballot ? __( 'Update ballot', 'troop_press' ) : __( 'Save and next', 'troop_press' ), 'primary', 'submit', false ); ?>
					</form>
					<?php trp_el_form_open( $election, 'trp_el_ballot_delete', ' id="trp-el-delete-form" style="margin-top:10px" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Delete this ballot?', 'troop_press' ) ) ) . ');"' . ( $ballot ? '' : ' hidden' ) ); ?>
						<input type="hidden" name="ballot" value="<?php echo $ballot ? (int) $ballot['id'] : ''; ?>">
						<button type="submit" class="trp-el-link-button"><?php esc_html_e( 'Delete this ballot', 'troop_press' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
	if ( $editable ) {
		foreach ( $templates as $key => $html ) {
			echo '<template class="trp-el-tpl" data-key="' . esc_attr( $key ) . '">' . $html . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}
		trp_el_enter_script();
	}
}

/**
 * Ballot entry without page reloads: Save sends the ballot in the background
 * and the next scout's grid appears at once. Without JavaScript the page
 * works as before (each save reloads).
 */
function trp_el_enter_script() {
	$msgs = array(
		'save'    => __( 'Save and next', 'troop_press' ),
		'update'  => __( 'Update ballot', 'troop_press' ),
		'entered' => __( 'Entered', 'troop_press' ),
		'saving'  => __( 'Saving…', 'troop_press' ),
		'failed'  => __( 'Not saved', 'troop_press' ),
		/* translators: 1: scout name, 2: error */
		'error'   => __( 'The ballot for %1$s was NOT saved (%2$s). Click their name and save it again.', 'troop_press' ),
		'network' => __( 'no connection', 'troop_press' ),
	);
	?>
	<script>
	( function () {
		var form = document.getElementById( "trp-el-ballot-form" );
		var list = document.querySelector( ".trp-el-enter-list" );
		if ( ! form || ! list || ! window.fetch ) { return; }
		var msgs    = <?php echo wp_json_encode( $msgs ); ?>;
		var url     = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
		var box     = document.getElementById( "trp-el-entry" );
		var grids   = box.querySelector( ".trp-el-grids" );
		var del     = document.getElementById( "trp-el-delete-form" );
		var alertEl = document.querySelector( ".trp-el-enter-alert" );
		var button  = form.querySelector( "[type=submit]" );
		var entered = document.querySelector( ".trp-el-entered" );
		var pending = 0;

		function item( vid ) { return list.querySelector( "a[data-voter=\"" + vid + "\"]" ); }
		function mark( a, html ) { a.querySelector( ".trp-el-mark" ).innerHTML = html; }
		function countEntered() {
			entered.textContent = list.querySelectorAll( "a[data-ballot]:not([data-ballot=\"\"])" ).length;
		}
		function ranks( section ) {
			var out = [];
			for ( var i = 1; i <= 20; i++ ) {
				var r = form.querySelector( "input[name=\"" + section + "[" + i + "]\"]:checked" );
				if ( r && out.indexOf( r.value ) === -1 ) { out.push( r.value ); }
			}
			return out.join( "," );
		}
		function fill( section, value ) {
			( value ? value.split( "," ) : [] ).forEach( function ( token, i ) {
				var r = form.querySelector( "input[name=\"" + section + "[" + ( i + 1 ) + "]\"][value=\"" + token + "\"]" );
				if ( r ) { r.checked = true; }
			} );
		}
		function show( a ) {
			list.querySelectorAll( "a.is-current" ).forEach( function ( x ) { x.classList.remove( "is-current" ); } );
			if ( ! a ) {
				box.querySelector( ".trp-el-entry-form" ).hidden = true;
				box.querySelector( ".trp-el-alldone" ).hidden = false;
				return;
			}
			a.classList.add( "is-current" );
			box.querySelector( ".trp-el-entry-form" ).hidden = false;
			box.querySelector( ".trp-el-alldone" ).hidden = true;
			box.querySelector( ".trp-el-entry-name" ).textContent = a.dataset.name;
			box.querySelector( ".trp-el-entry-patrol" ).textContent = a.dataset.patrol;
			var tpl = document.querySelector( "template.trp-el-tpl[data-key=\"" + a.dataset.key + "\"]" );
			grids.innerHTML = tpl ? tpl.innerHTML : "";
			fill( "spl", a.dataset.spl );
			fill( "pl", a.dataset.pl );
			form.querySelector( "input[name=voter]" ).value = a.dataset.voter;
			button.value = a.dataset.ballot ? msgs.update : msgs.save;
			del.hidden = ! a.dataset.ballot;
			del.querySelector( "input[name=ballot]" ).value = a.dataset.ballot;
			var lr = list.getBoundingClientRect(), ar = a.getBoundingClientRect();
			if ( ar.top < lr.top || ar.bottom > lr.bottom ) { a.scrollIntoView( { block: "nearest" } ); }
			keepInView();
			var first = grids.querySelector( "input" );
			if ( first ) { first.focus( { preventScroll: true } ); }
		}
		// Keep the ballot grid on screen (notices above it push it down).
		function keepInView() {
			var r = box.getBoundingClientRect();
			if ( r.top < 32 || r.top > window.innerHeight * 0.4 ) { box.scrollIntoView( { block: "start" } ); }
		}
		keepInView();
		function nextAfter( a ) {
			var all = Array.prototype.slice.call( list.querySelectorAll( "a[data-voter]" ) );
			var start = all.indexOf( a );
			for ( var i = 1; i <= all.length; i++ ) {
				var b = all[ ( start + i ) % all.length ];
				if ( ! b.dataset.ballot && ! b.classList.contains( "is-pending" ) ) { return b; }
			}
			return null;
		}

		list.addEventListener( "click", function ( e ) {
			var a = e.target.closest( "a[data-voter]" );
			if ( ! a || e.ctrlKey || e.metaKey || e.shiftKey ) { return; }
			e.preventDefault();
			show( a );
		} );

		form.addEventListener( "submit", function ( e ) {
			e.preventDefault();
			var a = item( form.querySelector( "input[name=voter]" ).value );
			if ( ! a ) { return; }
			var body = new FormData( form );
			body.set( "action", "trp_el_ballot_quick" );
			var hadBallot = a.dataset.ballot;
			// Keep what was entered, so reopening this scout shows it even before the save finishes.
			a.dataset.spl = ranks( "spl" );
			a.dataset.pl = ranks( "pl" );
			a.classList.add( "is-pending" );
			a.classList.remove( "is-failed" );
			mark( a, "<span class=\"trp-el-muted\" title=\"" + msgs.saving + "\">…</span>" );
			pending++;
			fetch( url, { method: "POST", body: body, credentials: "same-origin" } )
				.then( function ( r ) { return r.json().catch( function () { return null; } ); } )
				.then( function ( res ) {
					if ( ! res || ! res.success ) {
						throw new Error( res && res.data && res.data.message ? res.data.message : msgs.network );
					}
					a.dataset.ballot = res.data.id;
					a.dataset.spl = res.data.spl;
					a.dataset.pl = res.data.pl;
					mark( a, "<span class=\"trp-el-done\" title=\"" + msgs.entered + "\">✓</span>" );
					if ( a.classList.contains( "is-current" ) ) {
						button.value = msgs.update;
						del.hidden = false;
						del.querySelector( "input[name=ballot]" ).value = res.data.id;
					}
				} )
				.catch( function ( err ) {
					a.classList.add( "is-failed" );
					mark( a, "<span class=\"trp-el-failed\" title=\"" + msgs.failed + "\">!</span>" );
					alertEl.querySelector( "p" ).textContent = msgs.error.replace( "%1$s", a.dataset.name ).replace( "%2$s", err.message );
					alertEl.hidden = false;
				} )
				.then( function () {
					a.classList.remove( "is-pending" );
					pending--;
					countEntered();
				} );
			// New ballot: straight on to the next scout. Changing one: stay on it.
			if ( ! hadBallot ) {
				show( nextAfter( a ) );
			}
		} );

		window.addEventListener( "beforeunload", function ( e ) {
			if ( pending > 0 ) { e.preventDefault(); e.returnValue = ""; }
		} );
	} )();
	</script>
	<?php
}

/**
 * "Delete all ballots" button for the Enter ballots tab.
 *
 * @param array $election Election.
 * @param int   $count    Ballots entered.
 * @param bool  $editable Not final.
 */
function trp_el_clear_ballots_form( $election, $count, $editable ) {
	if ( ! $editable || ! $count ) {
		return;
	}
	/* translators: %d: number of ballots */
	$confirm = sprintf( _n( 'Delete the %d ballot entered for this election? Tie decisions are cleared too. This cannot be undone.', 'Delete all %d ballots entered for this election? Tie decisions are cleared too. This cannot be undone.', $count, 'troop_press' ), $count );
	echo '<p>';
	trp_el_form_open( $election, 'trp_el_ballots_clear', ' class="trp-el-inline" onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' );
	submit_button( __( 'Delete all ballots', 'troop_press' ), 'delete', '', false );
	echo '</form></p>';
}

function trp_el_view_enter_anonymous( $election, $cands, $ballots, $spl_c, $spl_rule, $pl_rule, $editable ) {
	$id      = (int) $election['id'];
	$edit_id = isset( $_GET['ballot'] ) ? absint( $_GET['ballot'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$ballot  = isset( $ballots[ $edit_id ] ) ? $ballots[ $edit_id ] : null;
	$patrol  = $ballot ? (int) $ballot['patrol_id'] : ( isset( $_GET['patrol'] ) ? absint( $_GET['patrol'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	/* translators: %d: number of ballots */
	echo '<p><strong>' . esc_html( sprintf( _n( '%d ballot entered.', '%d ballots entered.', count( $ballots ), 'troop_press' ), count( $ballots ) ) ) . '</strong></p>';
	trp_el_clear_ballots_form( $election, count( $ballots ), $editable );
	?>
	<div class="trp-el-enter">
		<div class="trp-el-enter-list">
			<a href="<?php echo esc_url( trp_el_url( $id, 'enter' ) ); ?>" class="<?php echo $ballot ? '' : 'is-current'; ?>"><?php esc_html_e( '+ New ballot', 'troop_press' ); ?></a>
			<?php $n = 0; ?>
			<?php foreach ( $ballots as $bid => $b ) : ?>
				<a href="<?php echo esc_url( trp_el_url( $id, 'enter', array( 'ballot' => $bid ) ) ); ?>" class="<?php echo $bid === $edit_id ? 'is-current' : ''; ?>">
					<?php /* translators: %d: ballot number */ ?>
					<span><?php echo esc_html( sprintf( __( 'Ballot %d', 'troop_press' ), ++$n ) ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
		<div class="trp-el-box">
			<?php if ( 'patrol' === $pl_rule['scope'] && ! $ballot ) : ?>
				<form method="get" class="trp-el-inline" style="margin-bottom:10px">
					<input type="hidden" name="page" value="trp-elections">
					<input type="hidden" name="action" value="edit">
					<input type="hidden" name="id" value="<?php echo (int) $id; ?>">
					<input type="hidden" name="view" value="enter">
					<label for="trp-el-patrol"><?php esc_html_e( 'Patrol on the ballot', 'troop_press' ); ?></label>
					<select id="trp-el-patrol" name="patrol" onchange="this.form.submit()">
						<option value="0"><?php esc_html_e( '— None / SPL only —', 'troop_press' ); ?></option>
						<?php foreach ( trp_admin_patrol_options() as $pid => $label ) : ?>
							<option value="<?php echo (int) $pid; ?>" <?php selected( $pid, $patrol ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</form>
			<?php endif; ?>
			<?php if ( $editable ) : ?>
				<?php trp_el_form_open( $election, 'trp_el_ballot_save' ); ?>
				<input type="hidden" name="ballot" value="<?php echo (int) $edit_id; ?>">
				<input type="hidden" name="patrol" value="<?php echo (int) $patrol; ?>">
			<?php endif; ?>
			<p class="trp-el-muted"><?php esc_html_e( 'Leave a section empty if it was not on the ballot or was left blank.', 'troop_press' ); ?></p>
			<?php
			if ( $spl_c ) { // Empty when SPL is unopposed.
				trp_el_entry_grid( 'spl', __( 'Senior Patrol Leader', 'troop_press' ), $spl_c, false, $spl_rule['count'], (int) $election['max_ranks'], $ballot ? trp_el_parse_ranks( $ballot['spl'] ) : array() );
			}
			if ( 'pool' === $pl_rule['scope'] || $patrol ) {
				trp_el_entry_grid( 'pl', __( 'Patrol Leader', 'troop_press' ), trp_el_pl_choices( $election, $cands, $patrol ), 'pool' === $pl_rule['scope'], 'seats' === $pl_rule['count'] ? 'ranked' : $pl_rule['count'], (int) $election['max_ranks'], $ballot ? trp_el_parse_ranks( $ballot['pl'] ) : array() );
			}
			?>
			<?php if ( $editable ) : ?>
				<?php submit_button( $ballot ? __( 'Update ballot', 'troop_press' ) : __( 'Save and next', 'troop_press' ), 'primary', 'submit', false ); ?>
				</form>
				<?php if ( $ballot ) : ?>
					<?php trp_el_form_open( $election, 'trp_el_ballot_delete', ' style="margin-top:10px" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Delete this ballot?', 'troop_press' ) ) ) . ');"' ); ?>
						<input type="hidden" name="ballot" value="<?php echo (int) $edit_id; ?>">
						<button type="submit" class="trp-el-link-button"><?php esc_html_e( 'Delete this ballot', 'troop_press' ); ?></button>
					</form>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/* ----- View: results ----- */

/**
 * Round-by-round table for one race.
 *
 * @param array  $result   From trp_el_count().
 * @param array  $cands    Candidates.
 * @param array  $election Election.
 * @param string $title    Heading.
 */
function trp_el_render_race( $result, $cands, $election, $title ) {
	echo '<h3>' . esc_html( $title ) . '</h3>';
	if ( ! empty( $result['unopposed'] ) ) {
		$winner = $cands[ $result['winners'][0] ];
		/* translators: %s: name */
		echo '<p><strong>' . esc_html( sprintf( __( '%s – elected unopposed.', 'troop_press' ), trp_el_name( $winner ) ) ) . '</strong> <span class="trp-el-muted">' . esc_html__( 'The only candidate, so the section was left off the ballots.', 'troop_press' ) . '</span></p>';
		return;
	}
	if ( ! $result['ballots'] ) {
		echo '<p class="trp-el-muted">' . esc_html__( 'No ballots for this yet.', 'troop_press' ) . '</p>';
		return;
	}
	$rounds = $result['rounds'];
	$ids    = $rounds ? array_keys( $rounds[0]['counts'] ) : array();
	// Winners first, then by how long they lasted, then by votes.
	$out_at = array();
	foreach ( $rounds as $round ) {
		foreach ( $round['eliminated'] as $cid ) {
			$out_at[ $cid ] = $round['n'];
		}
	}
	usort(
		$ids,
		function ( $a, $b ) use ( $result, $out_at, $rounds ) {
			$wa = in_array( $a, $result['winners'], true );
			$wb = in_array( $b, $result['winners'], true );
			if ( $wa !== $wb ) {
				return $wa ? -1 : 1;
			}
			$oa = isset( $out_at[ $a ] ) ? $out_at[ $a ] : PHP_INT_MAX;
			$ob = isset( $out_at[ $b ] ) ? $out_at[ $b ] : PHP_INT_MAX;
			if ( $oa !== $ob ) {
				return $ob <=> $oa;
			}
			return $rounds[0]['counts'][ $b ] <=> $rounds[0]['counts'][ $a ];
		}
	);
	/* translators: %d: number of ballots */
	echo '<p class="trp-el-muted">' . esc_html( sprintf( _n( '%d ballot.', '%d ballots.', $result['ballots'], 'troop_press' ), $result['ballots'] ) ) . '</p>';
	?>
	<table class="trp-el-rounds">
		<tr>
			<th><?php esc_html_e( 'Candidate', 'troop_press' ); ?></th>
			<?php foreach ( $rounds as $round ) : ?>
				<?php /* translators: %d: round number */ ?>
				<th><?php echo esc_html( sprintf( __( 'Round %d', 'troop_press' ), $round['n'] ) ); ?></th>
			<?php endforeach; ?>
		</tr>
		<?php foreach ( $ids as $cid ) : ?>
			<tr class="<?php echo in_array( $cid, $result['winners'], true ) ? 'is-winner' : ''; ?>">
				<td><?php echo esc_html( trp_el_name( $cands[ $cid ] ) ); ?><?php echo in_array( $cid, $result['winners'], true ) ? ' ✓' : ''; ?></td>
				<?php foreach ( $rounds as $round ) : ?>
					<?php if ( isset( $round['counts'][ $cid ] ) ) : ?>
						<td class="<?php echo in_array( $cid, $round['eliminated'], true ) ? 'is-out' : ''; ?>">
							<?php echo (int) $round['counts'][ $cid ]; ?>
							<?php echo in_array( $cid, $round['eliminated'], true ) ? ' ' . esc_html__( 'out', 'troop_press' ) : ''; ?>
						</td>
					<?php else : ?>
						<td class="trp-el-muted">—</td>
					<?php endif; ?>
				<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
		<tr>
			<td class="trp-el-muted"><?php esc_html_e( 'No choice left', 'troop_press' ); ?></td>
			<?php foreach ( $rounds as $round ) : ?>
				<td class="trp-el-muted"><?php echo (int) $round['exhausted']; ?></td>
			<?php endforeach; ?>
		</tr>
	</table>
	<?php
	foreach ( $rounds as $round ) {
		if ( 'decided' === $round['note'] ) {
			/* translators: %d: round number */
			echo '<p class="trp-el-muted">' . esc_html( sprintf( __( 'Round %d: a tie for fewest votes was decided by you.', 'troop_press' ), $round['n'] ) ) . '</p>';
		} elseif ( 'no_votes' === $round['note'] ) {
			/* translators: %d: round number */
			echo '<p class="trp-el-muted">' . esc_html( sprintf( __( 'Round %d: candidates with no votes were eliminated together.', 'troop_press' ), $round['n'] ) ) . '</p>';
		} elseif ( 'earlier' === $round['note'] ) {
			/* translators: %d: round number */
			echo '<p class="trp-el-muted">' . esc_html( sprintf( __( 'Round %d: a tie for fewest votes was broken by the earlier rounds (fewer votes then).', 'troop_press' ), $round['n'] ) ) . '</p>';
		} elseif ( 'h2h' === $round['note'] ) {
			/* translators: %d: round number */
			echo '<p class="trp-el-muted">' . esc_html( sprintf( __( 'Round %d: a tie for fewest votes was broken head-to-head (ranked higher on fewer ballots than the other tied candidates).', 'troop_press' ), $round['n'] ) ) . '</p>';
		} elseif ( 'tied_out' === $round['note'] ) {
			/* translators: %d: round number */
			echo '<p class="trp-el-muted">' . esc_html( sprintf( __( 'Round %d: candidates tied for fewest votes were eliminated together; enough candidates were left to fill every place.', 'troop_press' ), $round['n'] ) ) . '</p>';
		}
	}
	if ( $result['tie'] && 'drop' === $result['tie']['kind'] ) {
		echo '<p class="trp-el-muted">' . esc_html__( 'Ties for fewest votes are broken by the earlier rounds, then head-to-head; if neither separates them and dropping them all would leave too few candidates, you decide.', 'troop_press' ) . '</p>';
	}

	if ( $result['tie'] ) {
		$tie   = $result['tie'];
		$names = array();
		foreach ( $tie['ids'] as $cid ) {
			$names[] = trp_el_name( $cands[ $cid ] );
		}
		echo '<div class="trp-el-tie">';
		if ( 'drop' === $tie['kind'] ) {
			/* translators: %s: names */
			echo '<p><strong>' . esc_html( sprintf( __( 'Tie for fewest votes: %s. Earlier rounds do not separate them. Who is eliminated?', 'troop_press' ), implode( ', ', $names ) ) ) . '</strong></p>';
		} else {
			/* translators: 1: names, 2: number of places */
			echo '<p><strong>' . esc_html( sprintf( _n( 'Tie: %1$s. Choose who is elected (%2$d place).', 'Tie: %1$s. Choose who is elected (%2$d places).', $tie['need'], 'troop_press' ), implode( ', ', $names ), $tie['need'] ) ) . '</strong></p>';
		}
		if ( trp_el_is_open( $election ) ) {
			trp_el_form_open( $election, 'trp_el_tiebreak' );
			echo '<input type="hidden" name="key" value="' . esc_attr( $tie['key'] ) . '">';
			$type = 'drop' === $tie['kind'] || 1 === (int) $tie['need'] ? 'radio' : 'checkbox';
			foreach ( $tie['ids'] as $cid ) {
				printf( '<label style="margin-right:12px"><input type="%s" name="choice[]" value="%d"> %s</label>', esc_attr( $type ), (int) $cid, esc_html( trp_el_name( $cands[ $cid ] ) ) );
			}
			submit_button( __( 'Save decision', 'troop_press' ), 'secondary', '', false );
			echo '</form>';
		}
		echo '</div>';
	}
}

function trp_el_view_results( $election ) {
	global $wpdb;
	$id      = (int) $election['id'];
	$results = trp_el_results( $election );
	$cands   = $results['cands'];

	echo '<div class="trp-el-box" style="margin-bottom:16px">';
	echo '<h2>' . esc_html__( 'Senior Patrol Leader', 'troop_press' ) . '</h2>';
	trp_el_render_race( $results['spl'], $cands, $election, trp_election_spl_methods()[ $election['spl_method'] ] ?? '' );
	echo '</div>';

	echo '<div class="trp-el-box" style="margin-bottom:16px">';
	echo '<h2>' . esc_html__( 'Patrol Leaders', 'troop_press' ) . '</h2>';
	if ( ! $results['pl'] ) {
		echo '<p class="trp-el-muted">' . esc_html__( 'No Patrol Leader candidates.', 'troop_press' ) . '</p>';
	}
	foreach ( $results['pl'] as $patrol_id => $result ) {
		if ( 'pool' === $results['pl_scope'] ) {
			$title = trp_election_pl_methods()[ $election['pl_method'] ] ?? '';
		} else {
			$title = $patrol_id ? (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}trp_patrols WHERE id = %d", $patrol_id ) ) : __( 'Candidates with no patrol', 'troop_press' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		trp_el_render_race( $result, $cands, $election, $title );
	}

	// Patrols from the one-list method.
	$groups = 'pool' === $results['pl_scope'] && ! (int) $election['anonymous'] ? trp_el_placement( $election, $results ) : array();
	if ( $groups && ( count( $groups ) > 2 ) ) {
		$names = array();
		foreach ( trp_el_voters( $id ) as $v ) {
			$names[ (int) $v['roster_id'] ] = trp_el_name( $v );
		}
		echo '<h3>' . esc_html__( 'Patrols from first choices', 'troop_press' ) . '</h3>';
		echo '<p class="trp-el-muted">' . esc_html__( 'Each scout goes with the highest-ranked winner on their ballot (or to an older scout patrol if they ranked that higher). Adjust on Patrol Assignments after applying.', 'troop_press' ) . '</p>';
		echo '<div class="trp-el-cols">';
		foreach ( $groups as $gid => $people ) {
			if ( 'none' === $gid ) {
				$label = __( 'Not placed (no ballot, or no winner ranked)', 'troop_press' );
			} elseif ( 'osp' === $gid ) {
				$label = __( 'Move to OS Patrol', 'troop_press' );
			} else {
				/* translators: %s: patrol leader's name */
				$label = sprintf( __( '%s\'s patrol', 'troop_press' ), trp_el_name( $cands[ $gid ] ) );
			}
			$list = array();
			foreach ( $people as $rid ) {
				$list[] = isset( $names[ $rid ] ) ? $names[ $rid ] : '#' . $rid;
			}
			sort( $list );
			echo '<div class="trp-el-group trp-el-box" style="flex:1 1 220px"><h3>' . esc_html( $label ) . ' <span class="trp-el-muted">(' . count( $list ) . ')</span></h3>';
			echo $list ? '<p>' . esc_html( implode( ', ', $list ) ) . '</p>' : '<p class="trp-el-muted">—</p>';
			echo '</div>';
		}
		echo '</div>';
	}
	echo '</div>';

	if ( trp_el_is_open( $election ) && ! empty( json_decode( (string) $election['tiebreaks'], true ) ) ) {
		trp_el_form_open( $election, 'trp_el_tiebreak', ' class="trp-el-inline" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Clear all tie decisions?', 'troop_press' ) ) ) . ');"' );
		echo '<input type="hidden" name="clear" value="1">';
		submit_button( __( 'Clear tie decisions', 'troop_press' ), 'secondary small', '', false );
		echo '</form>';
	}

	trp_el_apply_box( $election, $results, $groups );
}

/**
 * "Apply results": creates the SPL and PL assignments for the new term and
 * (one-list method) places scouts in patrols.
 */
function trp_el_apply_box( $election, $results, $groups ) {
	$cands = $results['cands'];
	echo '<div class="trp-el-box">';
	echo '<h2>' . esc_html__( 'Apply results', 'troop_press' ) . '</h2>';

	if ( 'final' === $election['status'] ) {
		echo '<p>' . esc_html__( 'The results have been applied. Check them on Bulk Assign and Patrol Assignments.', 'troop_press' ) . '</p>';
		trp_el_form_open( $election, 'trp_el_reopen', ' onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Reopen this election? Assignments and patrols already created stay as they are.', 'troop_press' ) ) ) . ');"' );
		submit_button( __( 'Reopen election', 'troop_press' ), 'secondary', '', false );
		echo '</form></div>';
		return;
	}

	$pending = (bool) $results['spl']['tie'];
	foreach ( $results['pl'] as $r ) {
		$pending = $pending || (bool) $r['tie'];
	}
	$has_winner = (bool) $results['spl']['winners'];
	foreach ( $results['pl'] as $r ) {
		$has_winner = $has_winner || (bool) $r['winners'];
	}
	if ( $pending ) {
		echo '<p>' . esc_html__( 'Decide the ties above first.', 'troop_press' ) . '</p></div>';
		return;
	}
	if ( ! $has_winner ) {
		echo '<p class="trp-el-muted">' . esc_html__( 'Nothing to apply yet.', 'troop_press' ) . '</p></div>';
		return;
	}
	if ( trp_term_is_locked( $election['term_start'] ) ) {
		echo '<p>' . esc_html( trp_term_locked_message( $election['term_start'] ) ) . '</p></div>';
		return;
	}

	$applied = trp_el_applied( $election );
	$patrols = trp_admin_patrol_options();
	$pname   = function ( $pid ) use ( $patrols ) {
		return isset( $patrols[ $pid ] ) ? $patrols[ $pid ] : '#' . $pid;
	};

	if ( 'partial' === $election['status'] ) {
		echo '<p>' . esc_html__( 'Part of the results have been applied. Apply the rest below when you are ready.', 'troop_press' ) . '</p>';
	} else {
		/* translators: %s: term label */
		echo '<p>' . esc_html( sprintf( __( 'Creates the assignments for %s. Anything already there is left alone. You can apply patrols now and others later (e.g. once they have names); ballots are locked once anything is applied.', 'troop_press' ), trp_term_label( $election['term_start'] ) ) ) . '</p>';
	}
	trp_el_form_open( $election, 'trp_el_apply', ' id="trp-el-apply-form" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Apply the selected results?', 'troop_press' ) ) ) . ');"' );

	if ( $results['spl']['winners'] ) {
		$spl_name = trp_el_name( $cands[ $results['spl']['winners'][0] ] );
		if ( $applied['spl'] ) {
			/* translators: %s: name */
			echo '<p>✓ ' . esc_html( sprintf( __( '%s made Senior Patrol Leader.', 'troop_press' ), $spl_name ) ) . '</p>';
		} else {
			/* translators: %s: name */
			printf( '<p><label><input type="checkbox" name="do_spl" value="1" checked> %s</label></p>', esc_html( sprintf( __( 'Make %s Senior Patrol Leader', 'troop_press' ), $spl_name ) ) );
		}
	}

	if ( 'pool' === $results['pl_scope'] && ! empty( $results['pl'][0]['winners'] ) ) {
		echo '<p><strong>' . esc_html__( 'Patrol Leaders and their patrols', 'troop_press' ) . '</strong> <span class="trp-el-muted">' . esc_html__( '(leave any on "Not yet" to apply them later)', 'troop_press' ) . '</span></p>';
		echo '<table class="form-table" role="presentation" style="max-width:760px">';
		foreach ( $results['pl'][0]['winners'] as $cid ) {
			$name = trp_el_name( $cands[ $cid ] );
			echo '<tr><th scope="row">' . esc_html( $name ) . '</th><td>';
			if ( isset( $applied['pl'][ $cid ] ) ) {
				/* translators: %s: patrol name */
				echo '✓ ' . esc_html( sprintf( __( 'Patrol Leader of %s', 'troop_press' ), $pname( (int) $applied['pl'][ $cid ] ) ) );
				echo '</td></tr>';
				continue;
			}
			echo '<select name="patrol[' . (int) $cid . ']" class="trp-el-patrol-choice">';
			echo '<option value="later">' . esc_html__( '— Not yet —', 'troop_press' ) . '</option>';
			echo '<option value="new">' . esc_html__( 'New patrol, named:', 'troop_press' ) . '</option>';
			foreach ( $patrols as $pid => $label ) {
				echo '<option value="' . (int) $pid . '">' . esc_html( $label ) . '</option>';
			}
			echo '</select> ';
			/* translators: %s: patrol leader's name */
			echo '<span class="trp-el-new-name" hidden><input type="text" name="new_name[' . (int) $cid . ']" value="" placeholder="' . esc_attr( sprintf( __( '%s\'s Patrol', 'troop_press' ), $name ) ) . '" maxlength="100" class="regular-text" aria-label="' . esc_attr( sprintf( /* translators: %s: name */ __( 'New patrol name for %s', 'troop_press' ), $name ) ) . '"></span>';
			echo '</td></tr>';
		}
		if ( ! empty( $groups['osp'] ) ) {
			echo '<tr><th scope="row">' . esc_html__( 'Move to OS Patrol', 'troop_press' ) . '</th><td>';
			if ( null !== $applied['osp'] ) {
				echo '✓ ' . esc_html( $applied['osp'] ? sprintf( /* translators: %s: patrol name */ __( 'Placed in %s', 'troop_press' ), $pname( (int) $applied['osp'] ) ) : __( 'Left where they are', 'troop_press' ) );
			} else {
				echo '<select name="osp_patrol"><option value="later">' . esc_html__( '— Not yet —', 'troop_press' ) . '</option><option value="0">' . esc_html__( 'Leave them where they are', 'troop_press' ) . '</option>';
				foreach ( $patrols as $pid => $label ) {
					echo '<option value="' . (int) $pid . '">' . esc_html( $label ) . '</option>';
				}
				echo '</select>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		if ( ! (int) $election['anonymous'] ) {
			/* translators: %s: term label */
			echo '<p><label><input type="checkbox" name="do_place" value="1" checked> ' . esc_html( sprintf( __( 'Place scouts in the patrols being applied now, for %s (as shown above; scouts already placed in that term are moved)', 'troop_press' ), trp_term_label( $election['term_start'] ) ) ) . '</label></p>';
		}
		?>
		<script>
		document.querySelectorAll( "#trp-el-apply-form .trp-el-patrol-choice" ).forEach( function ( select ) {
			var box = select.parentNode.querySelector( ".trp-el-new-name" );
			function sync() {
				box.hidden = select.value !== "new";
				if ( box.hidden ) { box.querySelector( "input" ).value = ""; }
			}
			select.addEventListener( "change", sync );
			sync();
		} );
		</script>
		<?php
	} elseif ( 'patrol' === $results['pl_scope'] ) {
		$any = false;
		foreach ( $results['pl'] as $r ) {
			$any = $any || ( $r['winners'] && ! isset( $applied['pl'][ $r['winners'][0] ] ) );
		}
		if ( ! $any && $applied['pl'] ) {
			echo '<p>✓ ' . esc_html__( 'Patrol Leaders made.', 'troop_press' ) . '</p>';
		}
		if ( $any ) {
			echo '<p><label><input type="checkbox" name="do_pl" value="1" checked> ' . esc_html__( 'Make each patrol\'s winner its Patrol Leader', 'troop_press' ) . '</label></p>';
		}
	}

	$backups = $applied['backups'] ? array() : trp_el_backup_plan( $election, $results );
	if ( $backups ) {
		$labels = trp_app_statuses();
		echo '<p><strong>' . esc_html__( 'Backup applications ("Waiting on Election") from candidates will change:', 'troop_press' ) . '</strong></p><ul style="list-style:disc;padding-left:1.5em">';
		foreach ( $backups as $b ) {
			/* translators: 1: name, 2: position, 3: new status */
			echo '<li>' . esc_html( sprintf( __( '%1$s – %2$s → %3$s', 'troop_press' ), $b['name'], $b['position'], $labels[ $b['status'] ] ) ) . '</li>';
		}
		echo '</ul>';
	}

	submit_button( 'partial' === $election['status'] ? __( 'Apply selected', 'troop_press' ) : __( 'Apply results', 'troop_press' ), 'primary', '', false );
	echo '</form>';

	if ( 'partial' === $election['status'] ) {
		echo '<p style="margin-top:14px" class="trp-el-muted">' . esc_html__( 'Not applying the rest through TroopPress? Mark the election done, or reopen it to change ballots (what was applied stays).', 'troop_press' ) . '</p><p>';
		trp_el_form_open( $election, 'trp_el_finish', ' class="trp-el-inline" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Mark this election done? Anything not applied yet is left as it is.', 'troop_press' ) ) ) . ');"' );
		submit_button( __( 'Mark as done', 'troop_press' ), 'secondary', '', false );
		echo '</form> ';
		trp_el_form_open( $election, 'trp_el_reopen', ' class="trp-el-inline" onsubmit="return confirm(' . esc_attr( wp_json_encode( __( 'Reopen this election? Assignments and patrols already created stay as they are.', 'troop_press' ) ) ) . ');"' );
		submit_button( __( 'Reopen election', 'troop_press' ), 'secondary', '', false );
		echo '</form></p>';
	}
	echo '</div>';
}

/* ----- Handlers ----- */

/**
 * Check capability and nonce; return the election.
 *
 * @param bool $editable Refuse if results are applied.
 * @return array
 */
function trp_el_request( $editable = true ) {
	$id = isset( $_POST['election'] ) ? absint( $_POST['election'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next.
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_el_' . $id );
	$election = trp_el_get( $id );
	if ( ! $election ) {
		wp_die( esc_html__( 'Election not found.', 'troop_press' ) );
	}
	if ( $editable && ! trp_el_is_open( $election ) ) {
		wp_safe_redirect( trp_el_url( $id ) );
		exit;
	}
	return $election;
}

function trp_el_done( $election, $view, $msg, $args = array() ) {
	wp_safe_redirect( trp_el_url( (int) $election['id'], $view, array_merge( array( 'trp_el_msg' => $msg ), $args ) ) );
	exit;
}

function trp_el_handle_candidates() {
	global $wpdb;
	$election = trp_el_request();
	$eid      = (int) $election['id'];
	$table    = trp_el_table( 'candidates' );
	$op       = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in trp_el_request().
	$patrols  = trp_el_patrols_in_term( trp_el_voter_term( $election ) );

	$add = function ( $race, $person ) use ( $wpdb, $table, $eid, $patrols ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE election_id = %d AND race = %s AND roster_id = %d", $eid, $race, $person ) ) ) {
			return false;
		}
		$data   = array(
			'election_id' => $eid,
			'race'        => $race,
			'roster_id'   => $person,
		);
		$format = array( '%d', '%s', '%d' );
		if ( isset( $patrols[ $person ] ) ) {
			$data['patrol_id'] = (int) $patrols[ $person ]['id'];
			$format[]          = '%d';
		}
		return (bool) $wpdb->insert( $table, $data, $format );
	};

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in trp_el_request().
	if ( 'add' === $op ) {
		$race   = isset( $_POST['race'] ) && 'pl' === $_POST['race'] ? 'pl' : 'spl';
		$person = isset( $_POST['person'] ) ? absint( $_POST['person'] ) : 0;
		if ( $person && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_roster WHERE id = %d", $person ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$add( $race, $person );
		}
		trp_el_done( $election, 'setup', 'cand_added' );
	}

	if ( 'remove' === $op ) {
		$cid = isset( $_POST['candidate'] ) ? absint( $_POST['candidate'] ) : 0;
		foreach ( trp_el_ballots( $eid ) as $b ) {
			if ( in_array( $cid, trp_el_parse_ranks( $b['spl'] ), true ) || in_array( $cid, trp_el_parse_ranks( $b['pl'] ), true ) ) {
				trp_el_done( $election, 'setup', 'cand_used' );
			}
		}
		$wpdb->delete(
			$table,
			array(
				'id'          => $cid,
				'election_id' => $eid,
			),
			array( '%d', '%d' )
		);
		trp_el_done( $election, 'setup', 'cand_gone' );
	}

	if ( 'load' === $op ) {
		$added = 0;
		$apps  = $wpdb->prefix . 'trp_applications';
		foreach ( array( 'spl', 'pl' ) as $race ) {
			$pid = trp_el_race_position_id( $race );
			if ( ! $pid ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT roster_id FROM {$apps} WHERE term_start = %s AND position_id = %d AND status = 'ballot' AND roster_id IS NOT NULL", $election['term_start'], $pid ) ) as $person ) {
				$added += (int) $add( $race, (int) $person );
			}
		}
		trp_el_done( $election, 'setup', $added ? 'cand_added' : 'cand_none' );
	}
	// phpcs:enable
	trp_el_done( $election, 'setup', '' );
}
add_action( 'admin_post_trp_el_candidates', 'trp_el_handle_candidates' );

function trp_el_handle_voters() {
	global $wpdb;
	$election = trp_el_request();
	$eid      = (int) $election['id'];
	$table    = trp_el_table( 'voters' );
	$op       = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in trp_el_request().

	if ( 'load' === $op || 'reset' === $op ) {
		$term    = trp_el_voter_term( $election );
		$patrols = trp_el_patrols_in_term( $term );
		$plc     = trp_el_plc_ids( $term );
		$people  = $wpdb->get_results( "SELECT id, dob FROM {$wpdb->prefix}trp_roster WHERE member_type = 'youth' AND status = 'active'", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 'reset' === $op ) {
			// Also refresh people already loaded who are no longer active.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT roster_id FROM {$table} WHERE election_id = %d", $eid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$have = wp_list_pluck( $people, 'id' );
			foreach ( array_diff( $ids, $have ) as $rid ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, dob FROM {$wpdb->prefix}trp_roster WHERE id = %d", $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( $row ) {
					$people[] = $row;
				}
			}
		}
		foreach ( $people as $person ) {
			$rid      = (int) $person['id'];
			$patrol   = isset( $patrols[ $rid ] ) ? $patrols[ $rid ] : null;
			$defaults = trp_el_voter_defaults( $election, $person, $patrol, $plc );
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE election_id = %d AND roster_id = %d", $eid, $rid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $existing && 'reset' !== $op ) {
				continue;
			}
			// Reset only touches people on the list, so removed voters stay removed
			// (Add new scouts brings anyone missing back).
			if ( ! $existing && 'reset' === $op ) {
				continue;
			}
			$data = array_merge(
				array(
					'election_id' => $eid,
					'roster_id'   => $rid,
				),
				$defaults
			);
			if ( $existing ) {
				$wpdb->update( $table, $defaults, array( 'id' => (int) $existing ), array( '%d', '%d', '%d' ), array( '%d' ) );
			} else {
				$wpdb->insert( $table, $data, array( '%d', '%d', '%d', '%d', '%d' ) );
				$existing = $wpdb->insert_id;
			}
			if ( $patrol ) {
				$wpdb->update( $table, array( 'patrol_id' => (int) $patrol['id'] ), array( 'id' => (int) $existing ), array( '%d' ), array( '%d' ) );
			} else {
				$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET patrol_id = NULL WHERE id = %d", $existing ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
		trp_el_done( $election, 'setup', 'voters' );
	}

	if ( 'remove' === $op ) {
		$vid = isset( $_POST['voter'] ) ? absint( $_POST['voter'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in trp_el_request().
		if ( in_array( $vid, trp_el_voters_with_ballots( $eid ), true ) ) {
			trp_el_done( $election, 'setup', 'voter_used' );
		}
		$wpdb->delete(
			$table,
			array(
				'id'          => $vid,
				'election_id' => $eid,
			),
			array( '%d', '%d' )
		);
		trp_el_done( $election, 'setup', 'voter_gone' );
	}

	if ( 'clear' === $op ) {
		if ( trp_el_voters_with_ballots( $eid ) ) {
			trp_el_done( $election, 'setup', 'voters_used' );
		}
		$wpdb->delete( $table, array( 'election_id' => $eid ), array( '%d' ) );
		trp_el_done( $election, 'setup', 'voters_clr' );
	}

	if ( 'save' === $op ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in trp_el_request().
		$ids = isset( $_POST['voters'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['voters'] ) ) : array();
		$get = function ( $name, $vid ) {
			return isset( $_POST[ $name ][ $vid ] ) ? 1 : 0;
		};
		// phpcs:enable
		foreach ( $ids as $vid ) {
			$pl = $get( 'pl', $vid );
			$wpdb->update(
				$table,
				array(
					'votes_spl'  => $get( 'spl', $vid ),
					'votes_pl'   => $pl,
					'osp_option' => $pl ? $get( 'osp', $vid ) : 0,
				),
				array(
					'id'          => $vid,
					'election_id' => $eid,
				),
				array( '%d', '%d', '%d' ),
				array( '%d', '%d' )
			);
		}
		trp_el_done( $election, 'setup', 'voters' );
	}
	trp_el_done( $election, 'setup', '' );
}
add_action( 'admin_post_trp_el_voters', 'trp_el_handle_voters' );

/**
 * Voter IDs in this election that have a ballot entered.
 *
 * @param int $election_id Election.
 * @return int[]
 */
function trp_el_voters_with_ballots( $election_id ) {
	global $wpdb;
	$b = trp_el_table( 'ballots' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT voter_id FROM {$b} WHERE election_id = %d AND voter_id IS NOT NULL", $election_id ) ) );
}

/**
 * Read one section's radio buttons into a ranking.
 *
 * @param mixed $raw     $_POST value (rank => choice).
 * @param array $allowed Allowed values (strings).
 * @return string Comma list ('' if nothing marked).
 */
function trp_el_read_ranks( $raw, $allowed ) {
	$raw = is_array( $raw ) ? $raw : array();
	ksort( $raw, SORT_NUMERIC );
	$out = array();
	foreach ( $raw as $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( in_array( $value, $allowed, true ) && ! in_array( $value, $out, true ) ) {
			$out[] = $value; // Skipped columns close up; a name marked twice counts at its best rank.
		}
	}
	return implode( ',', $out );
}

function trp_el_handle_ballot_save() {
	global $wpdb;
	$election = trp_el_request();
	$eid      = (int) $election['id'];
	$table    = trp_el_table( 'ballots' );
	$cands    = trp_el_candidates( $eid );
	$spl_ok   = array();
	foreach ( $cands as $cid => $c ) {
		if ( 'spl' === $c['race'] ) {
			$spl_ok[] = (string) $cid;
		}
	}
	$now = current_time( 'mysql', true );

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in trp_el_request().
	$spl_raw = isset( $_POST['spl'] ) ? wp_unslash( $_POST['spl'] ) : null;
	if ( trp_el_spl_unopposed( $cands ) ) {
		$spl_raw = null; // SPL elected unopposed: no SPL votes are kept.
	} // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated against candidate IDs.
	$pl_raw  = isset( $_POST['pl'] ) ? wp_unslash( $_POST['pl'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated against candidate IDs.

	if ( ! (int) $election['anonymous'] ) {
		$vid   = isset( $_POST['voter'] ) ? absint( $_POST['voter'] ) : 0;
		$saved = trp_el_save_named_ballot( $election, $vid, $spl_raw, $pl_raw );
		if ( ! $saved ) {
			trp_el_done( $election, 'enter', '' );
		}
		if ( $saved['updated'] ) {
			trp_el_done( $election, 'enter', 'ballot', array( 'voter' => $vid ) );
		}
		trp_el_done( $election, 'enter', 'ballot' ); // Next scout without a ballot.
	}

	// Anonymous.
	$bid    = isset( $_POST['ballot'] ) ? absint( $_POST['ballot'] ) : 0;
	$patrol = isset( $_POST['patrol'] ) ? absint( $_POST['patrol'] ) : 0;
	// phpcs:enable
	$pool  = 'pool' === trp_el_pl_rule( $election['pl_method'] )['scope'];
	$pl_ok = array_map( 'strval', array_keys( trp_el_pl_choices( $election, $cands, $patrol ) ) );
	if ( $pool ) {
		$pl_ok[] = 'osp';
	}
	$spl  = trp_el_read_ranks( $spl_raw, $spl_ok );
	$pl   = trp_el_read_ranks( $pl_raw, $pl_ok );
	$data = array(
		'election_id' => $eid,
		'voter_id'    => null,
		'patrol_id'   => $patrol ? $patrol : null,
		'spl'         => '' === $spl ? null : $spl,
		'pl'          => '' === $pl ? null : $pl,
		'updated_at'  => $now,
	);
	if ( $bid && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d AND election_id = %d", $bid, $eid ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->update( $table, $data, array( 'id' => $bid ) );
		trp_el_done( $election, 'enter', 'ballot', array( 'ballot' => $bid ) );
	}
	if ( null === $data['spl'] && null === $data['pl'] ) {
		trp_el_done( $election, 'enter', '' );
	}
	$data['created_at'] = $now;
	$wpdb->insert( $table, $data );
	trp_el_done( $election, 'enter', 'ballot', $patrol ? array( 'patrol' => $patrol ) : array() );
}
add_action( 'admin_post_trp_el_ballot_save', 'trp_el_handle_ballot_save' );

/**
 * Save (add or replace) a named ballot for one voter.
 *
 * @param array $election Election (named).
 * @param int   $vid      Voter ID.
 * @param mixed $spl_raw  $_POST['spl'] (rank => candidate).
 * @param mixed $pl_raw   $_POST['pl'].
 * @return array|false id, spl, pl, updated (bool); false if the voter is not in this election.
 */
function trp_el_save_named_ballot( $election, $vid, $spl_raw, $pl_raw ) {
	global $wpdb;
	$eid   = (int) $election['id'];
	$table = trp_el_table( 'ballots' );
	$voter = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . trp_el_table( 'voters' ) . ' WHERE id = %d AND election_id = %d', $vid, $eid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	if ( ! $voter ) {
		return false;
	}
	$cands  = trp_el_candidates( $eid );
	$spl_ok = array();
	foreach ( $cands as $cid => $c ) {
		if ( 'spl' === $c['race'] ) {
			$spl_ok[] = (string) $cid;
		}
	}
	$pl_ok = array_map( 'strval', array_keys( trp_el_pl_choices( $election, $cands, (int) $voter['patrol_id'] ) ) );
	if ( (int) $voter['osp_option'] ) {
		$pl_ok[] = 'osp';
	}
	$now  = current_time( 'mysql', true );
	$data = array(
		'election_id' => $eid,
		'voter_id'    => $vid,
		'patrol_id'   => $voter['patrol_id'] ? (int) $voter['patrol_id'] : null,
		// SPL elected unopposed: no SPL votes are kept.
		'spl'         => (int) $voter['votes_spl'] && ! trp_el_spl_unopposed( $cands ) ? trp_el_read_ranks( $spl_raw, $spl_ok ) : null,
		'pl'          => (int) $voter['votes_pl'] ? trp_el_read_ranks( $pl_raw, $pl_ok ) : null,
		'updated_at'  => $now,
	);
	$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE election_id = %d AND voter_id = %d", $eid, $vid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $existing ) {
		$wpdb->update( $table, $data, array( 'id' => $existing ) );
	} else {
		$data['created_at'] = $now;
		$wpdb->insert( $table, $data );
	}
	return array(
		'id'      => $existing ? $existing : (int) $wpdb->insert_id,
		'spl'     => (string) $data['spl'],
		'pl'      => (string) $data['pl'],
		'updated' => (bool) $existing,
	);
}

/**
 * Save a named ballot without reloading the page (AJAX: trp_el_ballot_quick).
 */
function trp_el_ajax_ballot_quick() {
	$eid = isset( $_POST['election'] ) ? absint( $_POST['election'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next.
	// if ( ! current_user_can( trp_admin_capability() ) || ! check_ajax_referer( 'trp_el_' . $eid, '_wpnonce', false ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'edit' ) || ! check_ajax_referer( 'trp_el_' . $eid, '_wpnonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Your session may have expired. Reload the page.', 'troop_press' ) ), 403 );
	}
	$election = trp_el_get( $eid );
	if ( ! $election || ! trp_el_is_open( $election ) || (int) $election['anonymous'] ) {
		wp_send_json_error( array( 'message' => __( 'This election cannot take ballots now.', 'troop_press' ) ), 400 );
	}
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated against candidate IDs.
	$vid   = isset( $_POST['voter'] ) ? absint( $_POST['voter'] ) : 0;
	$saved = trp_el_save_named_ballot(
		$election,
		$vid,
		isset( $_POST['spl'] ) ? wp_unslash( $_POST['spl'] ) : null,
		isset( $_POST['pl'] ) ? wp_unslash( $_POST['pl'] ) : null
	);
	// phpcs:enable
	if ( ! $saved ) {
		wp_send_json_error( array( 'message' => __( 'That scout is not on the voter list.', 'troop_press' ) ), 404 );
	}
	wp_send_json_success( array( 'voter' => $vid ) + $saved );
}
add_action( 'wp_ajax_trp_el_ballot_quick', 'trp_el_ajax_ballot_quick' );

function trp_el_handle_ballot_delete() {
	global $wpdb;
	$election = trp_el_request();
	$bid      = isset( $_POST['ballot'] ) ? absint( $_POST['ballot'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in trp_el_request().
	$wpdb->delete(
		trp_el_table( 'ballots' ),
		array(
			'id'          => $bid,
			'election_id' => (int) $election['id'],
		),
		array( '%d', '%d' )
	);
	trp_el_done( $election, 'enter', 'ballot_del' );
}
add_action( 'admin_post_trp_el_ballot_delete', 'trp_el_handle_ballot_delete' );

/**
 * Delete every ballot in the election, and the tie decisions that were based on them.
 */
function trp_el_handle_ballots_clear() {
	global $wpdb;
	$election = trp_el_request();
	$wpdb->delete( trp_el_table( 'ballots' ), array( 'election_id' => (int) $election['id'] ), array( '%d' ) );
	$wpdb->update( trp_el_table( 'elections' ), array( 'tiebreaks' => null ), array( 'id' => (int) $election['id'] ) );
	trp_el_done( $election, 'enter', 'ballots_clr' );
}
add_action( 'admin_post_trp_el_ballots_clear', 'trp_el_handle_ballots_clear' );

function trp_el_handle_tiebreak() {
	global $wpdb;
	$election  = trp_el_request();
	$tiebreaks = json_decode( (string) $election['tiebreaks'], true );
	$tiebreaks = is_array( $tiebreaks ) ? $tiebreaks : array();

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in trp_el_request().
	if ( ! empty( $_POST['clear'] ) ) {
		$tiebreaks = array();
		$msg       = 'ties_clear';
	} else {
		$key    = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$choice = isset( $_POST['choice'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['choice'] ) ) ) : array();
		if ( '' === $key || ! $choice ) {
			trp_el_done( $election, 'results', '' );
		}
		$tiebreaks[ $key ] = implode( ',', $choice );
		$msg               = 'tie';
	}
	// phpcs:enable
	$wpdb->update( trp_el_table( 'elections' ), array( 'tiebreaks' => $tiebreaks ? wp_json_encode( $tiebreaks ) : null ), array( 'id' => (int) $election['id'] ) );
	trp_el_done( $election, 'results', $msg );
}
add_action( 'admin_post_trp_el_tiebreak', 'trp_el_handle_tiebreak' );

function trp_el_handle_reopen() {
	global $wpdb;
	$election = trp_el_request( false );
	// What was applied stays; applying again leaves existing assignments alone.
	$wpdb->update(
		trp_el_table( 'elections' ),
		array(
			'status'  => 'setup',
			'applied' => null,
		),
		array( 'id' => (int) $election['id'] )
	);
	trp_el_done( $election, 'results', 'reopened' );
}
add_action( 'admin_post_trp_el_reopen', 'trp_el_handle_reopen' );

/**
 * Add an assignment unless the person already holds the position that term.
 *
 * @return bool Added.
 */
function trp_el_assign( $term, $roster_id, $position_id, $patrol_id = 0 ) {
	global $wpdb;
	$a = $wpdb->prefix . 'trp_assignments';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// if ( ! $position_id || $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$a} WHERE term_start = %s AND roster_id = %d AND position_id = %d", $term, $roster_id, $position_id ) ) ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	if ( ! $position_id || $wpdb->get_var( $wpdb->prepare( "SELECT a.id FROM {$a} a WHERE a.roster_id = %d AND a.position_id = %d AND ", $roster_id, $position_id ) . trp_assignment_in_term_sql( $term, 'a' ) ) ) {
		return false;
	}
	$errors = trp_admin_validate_assignment(
		array(
			'term_start'  => $term,
			'position_id' => $position_id,
			'start_date'  => '',
			'end_date'    => '',
		),
		0
	);
	if ( $errors ) {
		return false;
	}
	$data   = array(
		'term_start'  => $term,
		'roster_id'   => $roster_id,
		'position_id' => $position_id,
		'sort_order'  => 0,
	);
	$format = array( '%s', '%d', '%d', '%d' );
	if ( $patrol_id ) {
		$data['patrol_id'] = $patrol_id;
		$format[]          = '%d';
	}
	return (bool) $wpdb->insert( $a, $data, $format );
}

/**
 * Backup applications ("Waiting on Election") from this election's
 * candidates, and what happens to them once results are applied: a winner's
 * backup is withdrawn; anyone else's goes to the SPL pick list (positions the
 * SPL chooses) or back to Submitted for review.
 *
 * @param array $election Election.
 * @param array $results  From trp_el_results().
 * @return array[] Each: id, name, position, status (new), note.
 */
function trp_el_backup_plan( $election, $results ) {
	global $wpdb;
	$cands = $results['cands'];
	if ( ! $cands ) {
		return array();
	}
	$won = array(); // roster ID => title won.
	foreach ( $results['spl']['winners'] as $cid ) {
		$won[ (int) $cands[ $cid ]['roster_id'] ] = __( 'Senior Patrol Leader', 'troop_press' );
	}
	foreach ( $results['pl'] as $r ) {
		foreach ( $r['winners'] as $cid ) {
			$won[ (int) $cands[ $cid ]['roster_id'] ] = __( 'Patrol Leader', 'troop_press' );
		}
	}
	$ran  = array_unique( array_map( 'intval', wp_list_pluck( $cands, 'roster_id' ) ) );
	$apps = $wpdb->prefix . 'trp_applications';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, roster_id, position_id FROM {$apps} WHERE term_start = %s AND status = 'pending_election' AND roster_id IN (" . implode( ',', $ran ) . ')', $election['term_start'] ), ARRAY_A );

	$plan = array();
	foreach ( $rows as $row ) {
		$rid = (int) $row['roster_id'];
		foreach ( $cands as $c ) {
			if ( (int) $c['roster_id'] === $rid ) {
				$name = trp_el_name( $c );
				break;
			}
		}
		if ( isset( $won[ $rid ] ) ) {
			$status = 'withdrawn';
			/* translators: 1: position won, 2: election title */
			$note = sprintf( __( 'Elected %1$s (%2$s).', 'troop_press' ), $won[ $rid ], $election['title'] );
		} else {
			$status = 'spl' === trp_app_position_method( (int) $row['position_id'] ) ? 'pick_list' : 'submitted';
			/* translators: %s: election title */
			$note = sprintf( __( 'Not elected (%s); backup application back in review.', 'troop_press' ), $election['title'] );
		}
		$plan[] = array(
			'id'       => (int) $row['id'],
			'name'     => $name,
			'position' => trp_app_position_title( (int) $row['position_id'] ),
			'status'   => $status,
			'note'     => $note,
		);
	}
	return $plan;
}

function trp_el_handle_apply() {
	global $wpdb;
	$election = trp_el_request( false );
	if ( 'final' === $election['status'] ) {
		trp_el_done( $election, 'results', '' );
	}
	$term = $election['term_start'];
	if ( trp_term_is_locked( $term ) ) {
		trp_el_done( $election, 'results', 'locked' );
	}
	$results = trp_el_results( $election );
	if ( $results['spl']['tie'] ) {
		trp_el_done( $election, 'results', '' );
	}
	foreach ( $results['pl'] as $r ) {
		if ( $r['tie'] ) {
			trp_el_done( $election, 'results', '' );
		}
	}
	$cands   = $results['cands'];
	$members = $wpdb->prefix . 'trp_patrol_members';
	$patrols = $wpdb->prefix . 'trp_patrols';
	$applied = trp_el_applied( $election );
	$did     = 0; // Parts applied in this request.

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in trp_el_request().
	if ( ! empty( $_POST['do_spl'] ) && $results['spl']['winners'] && ! $applied['spl'] ) {
		trp_el_assign( $term, (int) $cands[ $results['spl']['winners'][0] ]['roster_id'], trp_el_race_position_id( 'spl' ) );
		$applied['spl'] = true;
		++$did;
	}

	$pl_pos = trp_el_race_position_id( 'pl' );
	if ( 'pool' === $results['pl_scope'] ) {
		$groups = ! (int) $election['anonymous'] ? trp_el_placement( $election, $results ) : array();
		$place  = ! empty( $_POST['do_place'] ) && $groups;
		$put    = function ( $roster_id, $patrol_id ) use ( $wpdb, $members, $term ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$members} (term_start, patrol_id, roster_id) VALUES (%s, %d, %d) ON DUPLICATE KEY UPDATE patrol_id = VALUES(patrol_id)", $term, $patrol_id, $roster_id ) );
		};
		foreach ( $results['pl'][0]['winners'] as $cid ) {
			if ( isset( $applied['pl'][ $cid ] ) ) {
				continue; // Applied earlier.
			}
			$choice = isset( $_POST['patrol'][ $cid ] ) ? sanitize_text_field( wp_unslash( $_POST['patrol'][ $cid ] ) ) : 'later';
			if ( 'later' === $choice ) {
				continue;
			}
			$pid = ctype_digit( $choice ) ? (int) $choice : 0;
			if ( $pid && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$patrols} WHERE id = %d", $pid ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$pid = 0;
			}
			if ( ! $pid ) {
				$name = isset( $_POST['new_name'][ $cid ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['new_name'][ $cid ] ) ), 0, 100 ) : '';
				/* translators: %s: patrol leader's name */
				$name = '' !== $name ? $name : sprintf( __( '%s\'s Patrol', 'troop_press' ), trp_el_name( $cands[ $cid ] ) );
				$wpdb->insert(
					$patrols,
					array(
						'name'      => $name,
						'section'   => 'RSP',
						'is_active' => 1,
					),
					array( '%s', '%s', '%d' )
				);
				$pid = (int) $wpdb->insert_id;
			}
			trp_el_assign( $term, (int) $cands[ $cid ]['roster_id'], $pl_pos, $pid );
			if ( $place && isset( $groups[ $cid ] ) ) {
				foreach ( $groups[ $cid ] as $rid ) {
					$put( (int) $rid, $pid );
				}
			}
			$applied['pl'][ $cid ] = $pid;
			++$did;
		}
		if ( null === $applied['osp'] && ! empty( $groups['osp'] ) && isset( $_POST['osp_patrol'] ) && 'later' !== $_POST['osp_patrol'] ) {
			$osp = absint( $_POST['osp_patrol'] );
			if ( ! $osp ) {
				$applied['osp'] = 0; // Left where they are.
				++$did;
			} elseif ( $place && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$patrols} WHERE id = %d", $osp ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				foreach ( $groups['osp'] as $rid ) {
					$put( (int) $rid, $osp );
				}
				$applied['osp'] = $osp;
				++$did;
			}
		}
	} elseif ( ! empty( $_POST['do_pl'] ) ) {
		foreach ( $results['pl'] as $patrol_id => $r ) {
			if ( $r['winners'] && ! isset( $applied['pl'][ $r['winners'][0] ] ) ) {
				trp_el_assign( $term, (int) $cands[ $r['winners'][0] ]['roster_id'], $pl_pos, (int) $patrol_id );
				$applied['pl'][ $r['winners'][0] ] = (int) $patrol_id;
				++$did;
			}
		}
	}
	// phpcs:enable

	if ( ! $did ) {
		trp_el_done( $election, 'results', 'apply_none' );
	}

	// Backup applications from candidates (once, with the first part applied).
	if ( ! $applied['backups'] ) {
		$apps = $wpdb->prefix . 'trp_applications';
		foreach ( trp_el_backup_plan( $election, $results ) as $b ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "UPDATE {$apps} SET status = %s, reviewer_notes = TRIM(CONCAT(COALESCE(reviewer_notes, ''), '\n', %s)), updated_at = %s WHERE id = %d AND status = 'pending_election'", $b['status'], $b['note'], current_time( 'mysql', true ), $b['id'] ) );
		}
		$applied['backups'] = true;
	}

	// Done when every part has been applied.
	$complete = ! $results['spl']['winners'] || $applied['spl'];
	foreach ( $results['pl'] as $r ) {
		foreach ( 'pool' === $results['pl_scope'] ? $r['winners'] : array_slice( $r['winners'], 0, 1 ) as $cid ) {
			$complete = $complete && isset( $applied['pl'][ $cid ] );
		}
	}
	if ( 'pool' === $results['pl_scope'] && ! empty( $groups['osp'] ) ) {
		$complete = $complete && null !== $applied['osp'];
	}

	$wpdb->update(
		trp_el_table( 'elections' ),
		array(
			'status'  => $complete ? 'final' : 'partial',
			'applied' => wp_json_encode( $applied ),
		),
		array( 'id' => (int) $election['id'] )
	);
	trp_el_done( $election, 'results', $complete ? 'applied' : 'applied_part' );
}
add_action( 'admin_post_trp_el_apply', 'trp_el_handle_apply' );

/** Partly applied election: mark it done without applying the rest. */
function trp_el_handle_finish() {
	global $wpdb;
	$election = trp_el_request( false );
	if ( 'partial' === $election['status'] ) {
		$wpdb->update( trp_el_table( 'elections' ), array( 'status' => 'final' ), array( 'id' => (int) $election['id'] ) );
	}
	trp_el_done( $election, 'results', 'applied' );
}
add_action( 'admin_post_trp_el_finish', 'trp_el_handle_finish' );
