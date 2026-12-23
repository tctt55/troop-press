<?php
/**
 * Elections: shared option lists. Defaults are in TroopPress > Settings >
 * Elections; each election will be able to override them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Elections turned on in Settings. */
function trp_elections_enabled() {
	return (bool) trp_get_setting( 'elections_enabled' );
}

/**
 * Full table name.
 *
 * @param string $name elections, candidates, voters or ballots.
 * @return string
 */
function trp_el_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . ( 'elections' === $name ? 'trp_elections' : 'trp_election_' . $name );
}

/**
 * @param int $id Election ID.
 * @return array|null
 */
function trp_el_get( $id ) {
	global $wpdb;
	$table = trp_el_table( 'elections' );
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Position for a race: SPL or PL (top-level position, by abbreviation or title).
 *
 * @param string $race spl or pl.
 * @return int 0 if not found.
 */
function trp_el_race_position_id( $race ) {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_positions';
	$abbr  = 'spl' === $race ? 'SPL' : 'PL';
	$title = 'spl' === $race ? 'Senior Patrol Leader' : 'Patrol Leader';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE parent_id IS NULL AND ( abbreviation = %s OR title = %s ) ORDER BY abbreviation = %s DESC, id LIMIT 1", $abbr, $title, $abbr ) );
}

/**
 * What an SPL method means: who votes and how it is counted.
 *
 * @param string $method Key from trp_election_spl_methods().
 * @return array voters (troop|plc), count (ranked|majority|plurality)
 */
function trp_el_spl_rule( $method ) {
	$map = array(
		'troop_ranked'    => array( 'troop', 'ranked' ),
		'troop_majority'  => array( 'troop', 'majority' ),
		'troop_plurality' => array( 'troop', 'plurality' ),
		'plc_ranked'      => array( 'plc', 'ranked' ),
		'plc_plurality'   => array( 'plc', 'plurality' ),
	);
	$rule = isset( $map[ $method ] ) ? $map[ $method ] : $map['troop_ranked'];
	return array(
		'voters' => $rule[0],
		'count'  => $rule[1],
	);
}

/**
 * What a PL method means.
 *
 * @param string $method Key from trp_election_pl_methods().
 * @return array scope (patrol|pool), count (plurality|ranked|seats)
 */
function trp_el_pl_rule( $method ) {
	switch ( $method ) {
		case 'troop_pool':
			return array(
				'scope' => 'pool',
				'count' => 'seats',
			);
		case 'patrol_ranked':
			return array(
				'scope' => 'patrol',
				'count' => 'ranked',
			);
		default:
			return array(
				'scope' => 'patrol',
				'count' => 'plurality',
			);
	}
}

/**
 * Voters' patrols come from the term before the one being elected.
 *
 * @param array $election Election row.
 * @return string Term start.
 */
function trp_el_voter_term( $election ) {
	return trp_term_shift( trp_term_for_date( $election['term_start'] ), -1 )['start'];
}

/**
 * Whole months of age on a date.
 *
 * @param string|null $dob  Y-m-d.
 * @param string      $date Y-m-d.
 * @return int|null
 */
function trp_el_age_months( $dob, $date ) {
	if ( ! $dob ) {
		return null;
	}
	try {
		$diff = ( new DateTime( $dob ) )->diff( new DateTime( $date ) );
	} catch ( Exception $e ) {
		return null;
	}
	return $diff->invert ? 0 : $diff->y * 12 + $diff->m;
}

/*
 * Retired in 1.8.0 (rank codes became rank numbers; rank records come first).
 *
 * function trp_el_known_rank( $roster_id ) {
 * 	global $wpdb;
 * 	$table = $wpdb->prefix . 'trp_applications';
 * 	return (string) $wpdb->get_var( $wpdb->prepare( "SELECT scout_rank FROM {$table} WHERE roster_id = %d AND scout_rank IS NOT NULL AND scout_rank <> '' ORDER BY created_at DESC, id DESC LIMIT 1", $roster_id ) );
 * }
 *
 * function trp_el_osp_eligible( $months, $rank ) {
 * 	$ranks  = array_keys( trp_ranks() );
 * 	$at     = array_search( $rank, $ranks, true );
 * 	$star   = array_search( 'star', $ranks, true );
 * 	$result = null !== $months && ( $months >= 186 || ( $months >= 180 && false !== $at && false !== $star && $at >= $star ) );
 * 	return (bool) apply_filters( 'trp_election_osp_eligible', $result, $months, $rank );
 * }
 */

/**
 * A scout's rank: the highest in their rank records (trp_scout_ranks, by
 * BSA ID), or else the rank they gave on their most recent POR application.
 *
 * With $on (0.4.29), only ranks earned by that date count when they have rank
 * records; scouts with none still fall back to their POR application.
 *
 * @param int    $roster_id Person.
 * @param string $on        Y-m-d (e.g. the term's first day); '' = any date.
 * @return int|null Rank number, or null if unknown.
 */
function trp_el_known_rank( $roster_id, $on = '' ) {
	global $wpdb;
	$record = trp_rank_on_record( $roster_id );
	if ( $record ) {
		if ( '' === (string) $on ) {
			return $record['rank'];
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$by = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sr.rank_level) FROM {$wpdb->prefix}trp_scout_ranks sr JOIN {$wpdb->prefix}trp_roster r ON r.bsa_id = sr.bsa_id WHERE r.id = %d AND sr.rank_date <= %s", $roster_id, $on ) );
		return null === $by ? null : (int) $by;
	}
	$table = $wpdb->prefix . 'trp_applications';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rank = $wpdb->get_var( $wpdb->prepare( "SELECT scout_rank FROM {$table} WHERE roster_id = %d AND scout_rank IS NOT NULL ORDER BY created_at DESC, id DESC LIMIT 1", $roster_id ) );
	return null === $rank ? null : (int) $rank;
}

/**
 * Old enough to be offered "Move to OS Patrol". Since 0.4.29 this is the rule
 * in Settings > Scout activity > Older Scout Program, the same one online
 * patrol selection uses (trp_pick_osp_eligible()): by default 15½ at the start
 * of the term, or 15 and Star or higher.
 *
 * Retired (hard-coded 186 / 180 months and Star):
 * function trp_el_osp_eligible( $months, $rank ) {
 * 	$star   = (int) apply_filters( 'trp_election_osp_min_rank', 5 ); // 5 = Star in trp_ranks.
 * 	$result = null !== $months && ( $months >= 186 || ( $months >= 180 && null !== $rank && (int) $rank >= $star ) );
 * 	return (bool) apply_filters( 'trp_election_osp_eligible', $result, $months, $rank );
 * }
 *
 * @param int|null   $months Age in months at the start of the term (used if $age is not given).
 * @param int|null   $rank   Rank number by the start of the term (null if unknown).
 * @param float|null $age    Age at the start of the term in tenths (trp_pick_age()), as patrol selection counts it.
 * @return bool
 */
function trp_el_osp_eligible( $months, $rank, $age = null ) {
	if ( null === $age && null !== $months ) {
		$age = floor( $months / 12 * 10 + 1e-9 ) / 10;
	}
	$result = trp_pick_osp_eligible( $age, null === $rank ? 0 : (int) $rank );
	return (bool) apply_filters( 'trp_election_osp_eligible', $result, $months, $rank );
}

/**
 * Patrol section helpers: sections are free text (e.g. RSP, FCT, OSP, LDR).
 *
 * @param string|null $section Section.
 * @param string      $code    Code to compare, case-insensitive.
 * @return bool
 */
function trp_el_section_is( $section, $code ) {
	return 0 === strcasecmp( trim( (string) $section ), $code );
}

/**
 * Default patrols whose scouts vote for Patrol Leader: regular and
 * leadership patrols for the one-list method; for per-patrol methods,
 * every active patrol except new-scout (FCT) and leadership patrols.
 *
 * @param string $pl_method PL method.
 * @param string $term      Voters' term (patrols active then, 0.4.27); '' = the Active box.
 * @return string Comma list of patrol IDs.
 */
function trp_el_default_pl_patrols( $pl_method, $term = '' ) {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_patrols';
	$ids   = array();
	// foreach ( $wpdb->get_results( "SELECT id, section FROM {$table} WHERE is_active = 1 ORDER BY name", ARRAY_A ) as $p ) {
	$on = '' !== $term && function_exists( 'trp_patrol_active_sql' ) ? trp_patrol_active_sql( $term, 'p' ) : 'p.is_active = 1';
	foreach ( $wpdb->get_results( "SELECT p.id, p.section FROM {$table} p WHERE {$on} ORDER BY p.name", ARRAY_A ) as $p ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$pool = trp_el_section_is( $p['section'], 'RSP' ) || trp_el_section_is( $p['section'], 'LDR' );
		$own  = ! trp_el_section_is( $p['section'], 'FCT' ) && ! trp_el_section_is( $p['section'], 'LDR' );
		if ( 'troop_pool' === $pl_method ? $pool : $own ) {
			$ids[] = (int) $p['id'];
		}
	}
	return implode( ',', $ids );
}

/**
 * Default number of Patrol Leaders for the one-list method: active regular patrols.
 *
 * @param string $term Term being elected (patrols active then, 0.4.27); '' = the Active box.
 * @return int
 */
function trp_el_default_seats( $term = '' ) {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_patrols';
	$count = 0;
	// foreach ( $wpdb->get_col( "SELECT section FROM {$table} WHERE is_active = 1" ) as $section ) {
	$on = '' !== $term && function_exists( 'trp_patrol_active_sql' ) ? trp_patrol_active_sql( $term, 'p' ) : 'p.is_active = 1';
	foreach ( $wpdb->get_col( "SELECT p.section FROM {$table} p WHERE {$on}" ) as $section ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		if ( trp_el_section_is( $section, 'RSP' ) ) {
			++$count;
		}
	}
	return $count ? $count : 4;
}

/**
 * Parse a stored ranking ("12,7,osp") into tokens.
 *
 * @param string|null $value Stored value.
 * @return array Candidate IDs (int) and 'osp'.
 */
function trp_el_parse_ranks( $value ) {
	$out = array();
	foreach ( explode( ',', (string) $value ) as $token ) {
		$token = trim( $token );
		if ( 'osp' === $token ) {
			$out[] = 'osp';
		} elseif ( ctype_digit( $token ) ) {
			$out[] = (int) $token;
		}
	}
	return $out;
}

/* ----- Counting ----- */

/**
 * Count one race.
 *
 * Ranked: instant runoff until someone has more than half of the ballots
 * still counting. Seats: instant runoff until $seats candidates remain.
 * Majority: if no majority in round 1, all but the top two are dropped and
 * the ballots go to whichever of the two they ranked higher. Plurality:
 * first choices only, top $seats win.
 *
 * Ties for last place are broken by the earlier rounds (who had fewer
 * votes then), then head-to-head among the tied (trp_el_head_to_head),
 * then by dropping all of them when enough candidates are left to fill
 * every place. If none of that settles it, the count stops and asks for a
 * decision, which is stored in $tiebreaks and used next time.
 *
 * @param array[] $ballots   Each a list of candidate IDs in rank order ('osp' is ignored).
 * @param int[]   $cands     Candidate IDs.
 * @param string  $count     ranked|seats|majority|plurality.
 * @param int     $seats     Winners wanted (1 except seats/plurality with more).
 * @param array   $tiebreaks Stored decisions: key => ID (drop) or comma list (win).
 * @param string  $key       Prefix for tiebreak keys.
 * @return array rounds, winners, tie (null or key, ids, kind drop|win, need), ballots
 */
function trp_el_count( $ballots, $cands, $count, $seats, $tiebreaks, $key ) {
	$cands  = array_values( array_unique( array_map( 'intval', $cands ) ) );
	$seats  = max( 1, (int) $seats );
	$result = array(
		'rounds'  => array(),
		'winners' => array(),
		'tie'     => null,
		'ballots' => count( $ballots ),
	);
	if ( ! $cands || ! $ballots ) {
		return $result;
	}

	$remaining = $cands;
	$history   = array();
	for ( $n = 1; $n <= count( $cands ) + 1; $n++ ) {
		// Tally each ballot for its highest-ranked candidate still in the race.
		$counts    = array_fill_keys( $remaining, 0 );
		$exhausted = 0;
		foreach ( $ballots as $ballot ) {
			$pick = null;
			foreach ( $ballot as $c ) {
				if ( 'osp' !== $c && isset( $counts[ (int) $c ] ) ) {
					$pick = (int) $c;
					break;
				}
			}
			if ( null === $pick ) {
				++$exhausted;
			} else {
				++$counts[ $pick ];
			}
		}
		$history[] = $counts;
		$round     = array(
			'n'          => $n,
			'counts'     => $counts,
			'exhausted'  => $exhausted,
			'eliminated' => array(),
			'note'       => '',
		);
		$active = array_sum( $counts );

		// Finished?
		if ( 'plurality' === $count || ( 'majority' === $count && $n > 1 ) ) {
			$pick = trp_el_pick_top( $counts, 'plurality' === $count ? $seats : 1, $tiebreaks, $key . '|r' . $n );
			$result['rounds'][] = $round;
			if ( isset( $pick['tie'] ) ) {
				$result['tie'] = $pick['tie'];
			} else {
				$result['winners'] = $pick['winners'];
			}
			return $result;
		}
		if ( 'seats' === $count && count( $remaining ) <= $seats ) {
			$result['rounds'][] = $round;
			$result['winners']  = $remaining;
			return $result;
		}
		if ( 'seats' !== $count ) {
			arsort( $counts );
			$top = (int) key( $counts );
			if ( 1 === count( $remaining ) || ( $active > 0 && $counts[ $top ] * 2 > $active ) ) {
				$result['rounds'][] = $round;
				$result['winners']  = array( $top );
				return $result;
			}
		}

		// Majority: keep the top two for the second count.
		if ( 'majority' === $count ) {
			$pick = trp_el_pick_top( $history[0], 2, $tiebreaks, $key . '|r1top2' );
			if ( isset( $pick['tie'] ) ) {
				$result['rounds'][] = $round;
				$result['tie']      = $pick['tie'];
				return $result;
			}
			$round['eliminated'] = array_values( array_diff( $remaining, $pick['winners'] ) );
			$remaining           = $pick['winners'];
			$result['rounds'][]  = $round;
			continue;
		}

		// Drop the candidate with the fewest votes. Ties for fewest are broken by:
		// 1) earlier rounds, 2) head-to-head among the tied candidates,
		// 3) dropping them all if enough candidates are left to fill every
		// place; otherwise the count stops and asks.
		$need = 'seats' === $count ? $seats : 1;
		$min  = min( $round['counts'] );
		$tied = count( array_keys( $round['counts'], $min, true ) );
		$low  = trp_el_lowest( $round['counts'], $history );
		if ( count( $low ) > 1 && 0 === $round['counts'][ $low[0] ] && count( $remaining ) - count( $low ) >= $need ) {
			// Candidates nobody has voted for can all go at once.
			$round['note'] = 'no_votes';
		} else {
			if ( $tied > 1 && count( $low ) < $tied ) {
				$round['note'] = 'earlier';
			}
			if ( count( $low ) > 1 ) {
				$h2h = trp_el_head_to_head( $ballots, $low );
				if ( count( $h2h ) < count( $low ) ) {
					$low           = $h2h;
					$round['note'] = 'h2h';
				}
			}
			if ( count( $low ) > 1 && count( $remaining ) - count( $low ) >= $need ) {
				$round['note'] = 'tied_out';
			}
		}
		if ( count( $low ) > 1 && 'no_votes' !== $round['note'] && 'tied_out' !== $round['note'] ) {
			sort( $low );
			$tkey = $key . '|r' . $n . '|' . implode( '-', $low );
			if ( isset( $tiebreaks[ $tkey ] ) && in_array( (int) $tiebreaks[ $tkey ], $low, true ) ) {
				$low           = array( (int) $tiebreaks[ $tkey ] );
				$round['note'] = 'decided';
			} else {
				$result['rounds'][] = $round;
				$result['tie']      = array(
					'key'  => $tkey,
					'ids'  => $low,
					'kind' => 'drop',
					'need' => 1,
				);
				return $result;
			}
		}
		$round['eliminated'] = $low;
		$remaining           = array_values( array_diff( $remaining, $low ) );
		$result['rounds'][]  = $round;
	}
	return $result;
}

/**
 * Head-to-head among tied candidates: each ballot counts for whichever of
 * them it ranks highest; the fewest are the losers (repeated among those
 * still tied). Ballots ranking none of them do not count.
 *
 * @param array[] $ballots Ranked lists.
 * @param int[]   $tied    Tied candidate IDs.
 * @return int[] Those still tied for fewest (all of $tied if it does not separate them).
 */
function trp_el_head_to_head( $ballots, $tied ) {
	$set = array_map( 'intval', $tied );
	while ( count( $set ) > 1 ) {
		$counts = array_fill_keys( $set, 0 );
		foreach ( $ballots as $ballot ) {
			foreach ( $ballot as $c ) {
				if ( 'osp' !== $c && isset( $counts[ (int) $c ] ) ) {
					++$counts[ (int) $c ];
					break;
				}
			}
		}
		$min  = min( $counts );
		$next = array_map( 'intval', array_keys( $counts, $min, true ) );
		if ( count( $next ) === count( $set ) ) {
			break;
		}
		$set = $next;
	}
	return $set;
}

/**
 * Candidates with the fewest votes now; ties go back through earlier rounds.
 *
 * @param array   $counts  ID => votes this round.
 * @param array[] $history Counts of every round so far (this one last).
 * @return int[]
 */
function trp_el_lowest( $counts, $history ) {
	$min = min( $counts );
	$low = array_keys( array_filter( $counts, function ( $v ) use ( $min ) {
		return $v === $min;
	} ) );
	for ( $h = count( $history ) - 2; $h >= 0 && count( $low ) > 1; $h-- ) {
		$prev = array_intersect_key( $history[ $h ], array_flip( $low ) );
		$m    = min( $prev );
		$low  = array_keys( array_filter( $prev, function ( $v ) use ( $m ) {
			return $v === $m;
		} ) );
	}
	return array_map( 'intval', $low );
}

/**
 * The $n candidates with the most votes, or a tie to decide.
 *
 * @param array  $counts    ID => votes.
 * @param int    $n         How many.
 * @param array  $tiebreaks Stored decisions.
 * @param string $tkey      Tiebreak key prefix.
 * @return array winners, or tie.
 */
function trp_el_pick_top( $counts, $n, $tiebreaks, $tkey ) {
	arsort( $counts );
	$ids = array_map( 'intval', array_keys( $counts ) );
	if ( count( $ids ) <= $n ) {
		return array( 'winners' => $ids );
	}
	$cut = $counts[ $ids[ $n - 1 ] ];
	if ( $counts[ $ids[ $n ] ] !== $cut ) {
		return array( 'winners' => array_slice( $ids, 0, $n ) );
	}
	// Tie at the cut: everyone above it wins, the tied ones share what is left.
	$above = array();
	$tied  = array();
	foreach ( $ids as $id ) {
		if ( $counts[ $id ] > $cut ) {
			$above[] = $id;
		} elseif ( $counts[ $id ] === $cut ) {
			$tied[] = $id;
		}
	}
	sort( $tied );
	$need = $n - count( $above );
	$key  = $tkey . '|' . implode( '-', $tied );
	if ( isset( $tiebreaks[ $key ] ) ) {
		$chosen = array_values( array_intersect( array_map( 'intval', explode( ',', $tiebreaks[ $key ] ) ), $tied ) );
		if ( count( $chosen ) === $need ) {
			return array( 'winners' => array_merge( $above, $chosen ) );
		}
	}
	return array(
		'tie' => array(
			'key'  => $key,
			'ids'  => $tied,
			'kind' => 'win',
			'need' => $need,
		),
	);
}

/**
 * How a ballot section is counted, in words (printed on ballots).
 *
 * @param string $count ranked|seats|majority|plurality.
 * @param int    $seats Seats.
 * @return string
 */
function trp_el_count_explained( $count, $seats ) {
	switch ( $count ) {
		case 'plurality':
			return __( 'Mark one box. The scout with the most votes is elected.', 'troop_press' );
		case 'majority':
			return __( 'Votes are counted by 1st choice. If no scout has more than half of the votes, all but the top two are eliminated and each ballot counts for whichever of the two it ranked higher.', 'troop_press' );
		case 'seats':
			/* translators: %d: number of positions */
			return sprintf( __( 'Votes will be tallied using preferential voting. The scout with the fewest 1st choice votes will be eliminated and their votes given to each voter\'s next choice. This process will continue until %d candidates remain.', 'troop_press' ), $seats );
		default:
			return __( 'Votes will be tallied using preferential voting. If the scout receiving the most 1st choice votes does not have a majority, the scout with the fewest 1st choice votes will be eliminated and their votes given to each voter\'s next choice. This process will continue until a candidate receives a majority.', 'troop_press' );
	}
}

/**
 * How ballots are collected.
 *
 * @return array[] key => array( label, available )
 */
function trp_election_modes() {
	return array(
		'offline' => array(
			'label'     => __( 'Offline: print paper ballots, then enter them', 'troop_press' ),
			'available' => true,
		),
		'online'  => array(
			'label'     => __( 'Online: scouts vote on the website (coming later)', 'troop_press' ),
			'available' => false,
		),
	);
}

/**
 * How the Senior Patrol Leader is elected.
 *
 * @return string[] key => label
 */
function trp_election_spl_methods() {
	return apply_filters(
		'trp_election_spl_methods',
		array(
			'troop_ranked'    => __( 'Whole troop votes, ranked choice (instant runoff)', 'troop_press' ),
			'troop_majority'  => __( 'Whole troop votes, majority (runoff between the top two if no one has more than half)', 'troop_press' ),
			'troop_plurality' => __( 'Whole troop votes, most votes wins', 'troop_press' ),
			'plc_ranked'      => __( 'Patrol leaders\' council votes, ranked choice', 'troop_press' ),
			'plc_plurality'   => __( 'Patrol leaders\' council votes, most votes wins', 'troop_press' ),
		)
	);
}

/**
 * How Patrol Leaders are elected.
 *
 * @return string[] key => label
 */
function trp_election_pl_methods() {
	return apply_filters(
		'trp_election_pl_methods',
		array(
			'patrol'        => __( 'Each patrol elects its own patrol leader (most votes wins)', 'troop_press' ),
			'patrol_ranked' => __( 'Each patrol elects its own patrol leader, ranked choice', 'troop_press' ),
			'troop_pool'    => __( 'One list of candidates, ranked choice, until there is one per patrol; scouts then join their top choice\'s patrol', 'troop_press' ),
		)
	);
}
