<?php
/**
 * Scout timeline: one time axis with lanes for patrol, rank, positions of
 * responsibility and campouts, ranks not yet earned projected from the troop's
 * median time between ranks, and progress toward the next rank.
 *
 * Shown on the admin profile now. It is drawn by the server as plain HTML
 * (a small script only fills the details strip), and the code makes no
 * permission check itself, so a front-end shortcode can reuse
 * trp_timeline_render() later. That shortcode must decide who may see whom
 * (e.g. a scout's own family only), because this is youth data.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

define( 'TRP_TIMELINE_URL', plugin_dir_url( __FILE__ ) );

/* ----- Rules and medians ----- */

/**
 * What each rank needs, by rank number: campouts since the previous rank
 * (Settings: trp_ranks.campouts_for_rank), and months active and in a
 * position of responsibility while holding the previous rank (BSA: Star 4,
 * Life 6, Eagle 6).
 *
 * @return array rank number => { camps, months, por }
 */
function trp_timeline_rank_rules() {
	global $wpdb;
	$bsa   = array(
		5 => 4,
		6 => 6,
		7 => 6,
	);
	$rules = array();
	$rows  = $wpdb->get_results( "SELECT rank_value, campouts_for_rank FROM {$wpdb->prefix}trp_ranks", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( (array) $rows as $row ) {
		$level           = (int) $row['rank_value'];
		$rules[ $level ] = array(
			'camps'  => (int) $row['campouts_for_rank'],
			'months' => isset( $bsa[ $level ] ) ? $bsa[ $level ] : 0,
			'por'    => isset( $bsa[ $level ] ) ? $bsa[ $level ] : 0,
		);
	}
	return apply_filters( 'trp_timeline_rank_rules', $rules );
}

/**
 * Median days to reach each rank, over every scout with both dates: from the
 * previous rank, or from joining for the first rank. Cached for an hour;
 * recording a rank clears it.
 *
 * @return array rank number => { days, n } (ranks with fewer than 3 scouts left out)
 */
function trp_timeline_medians() {
	global $wpdb;
	$cached = get_transient( 'trp_rank_medians' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$P    = $wpdb->prefix;
	$rows = $wpdb->get_results( "SELECT s.bsa_id, s.rank_level, s.rank_date, r.date_joined FROM {$P}trp_scout_ranks s LEFT JOIN {$P}trp_roster r ON r.bsa_id = s.bsa_id WHERE s.rank_level > 0", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$by   = array();
	foreach ( (array) $rows as $row ) {
		$by[ $row['bsa_id'] ]['joined']                     = $row['date_joined'];
		$by[ $row['bsa_id'] ][ (int) $row['rank_level'] ] = $row['rank_date'];
	}
	$gaps = array();
	$min  = array_keys( trp_ranks() );
	$min  = $min ? min( $min ) : 1;
	foreach ( $by as $dates ) {
		foreach ( $dates as $level => $date ) {
			if ( 'joined' === $level ) {
				continue;
			}
			$prev = $level === $min ? $dates['joined'] : ( isset( $dates[ $level - 1 ] ) ? $dates[ $level - 1 ] : null );
			if ( $prev && $date >= $prev ) {
				$gaps[ $level ][] = (int) round( ( strtotime( $date ) - strtotime( $prev ) ) / DAY_IN_SECONDS );
			}
		}
	}
	$out = array();
	foreach ( $gaps as $level => $list ) {
		$n = count( $list );
		if ( $n < 3 ) {
			continue;
		}
		sort( $list );
		$mid           = intdiv( $n, 2 );
		$out[ $level ] = array(
			'days' => $n % 2 ? $list[ $mid ] : (int) round( ( $list[ $mid - 1 ] + $list[ $mid ] ) / 2 ),
			'n'    => $n,
		);
	}
	set_transient( 'trp_rank_medians', $out, HOUR_IN_SECONDS );
	return $out;
}

/* ----- Data ----- */

/**
 * Everything the timeline draws, for one person.
 *
 * @param int $roster_id Roster ID.
 * @return array|null
 */
function trp_timeline_data( $roster_id ) {
	global $wpdb;
	$P      = $wpdb->prefix;
	$person = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$P}trp_roster WHERE id = %d", $roster_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $person ) {
		return null;
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$earned = array();
	if ( $person['bsa_id'] ) {
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT rank_level, rank_date FROM {$P}trp_scout_ranks WHERE bsa_id = %d AND rank_level > 0 ORDER BY rank_level", $person['bsa_id'] ), ARRAY_A ) as $row ) {
			$earned[ (int) $row['rank_level'] ] = $row['rank_date'];
		}
	}
	$short = array();
	foreach ( $wpdb->get_results( "SELECT rank_value, rank_name_short FROM {$P}trp_ranks", ARRAY_A ) as $row ) {
		$short[ (int) $row['rank_value'] ] = $row['rank_name_short'];
	}

	// Patrols, one bar per run of terms in the same patrol.
	$patrols = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT m.term_start, p.name FROM {$P}trp_patrol_members m JOIN {$P}trp_patrols p ON p.id = m.patrol_id WHERE m.roster_id = %d ORDER BY m.term_start", $roster_id ), ARRAY_A ) as $row ) {
		$end  = trp_term_for_date( $row['term_start'] )['end'];
		$last = count( $patrols ) - 1;
		if ( $last >= 0 && $patrols[ $last ]['name'] === $row['name'] && gmdate( 'Y-m-d', strtotime( $patrols[ $last ]['end'] . ' +1 day UTC' ) ) >= $row['term_start'] ) {
			$patrols[ $last ]['end'] = $end;
		} else {
			$patrols[] = array(
				'name'  => $row['name'],
				'start' => $row['term_start'],
				'end'   => $end,
			);
		}
	}

	// Youth positions of responsibility, drawn as the main (parent) position:
	// a sub-position counts as its parent, and the bubble shows the parent's
	// abbreviation. Back-to-back or overlapping runs of the same one merge.
	$positions = array();
	$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT a.term_start, a.start_date, a.end_date, a.position_id, p.name AS patrol, pos.title, pos.abbreviation, pp.title AS parent_title, pp.abbreviation AS parent_abbr, COALESCE(pp.id, pos.id) AS main_id FROM {$P}trp_assignments a LEFT JOIN {$P}trp_patrols p ON p.id = a.patrol_id LEFT JOIN {$P}trp_positions pos ON pos.id = a.position_id LEFT JOIN {$P}trp_positions pp ON pp.id = pos.parent_id WHERE a.roster_id = %d AND ( COALESCE(pp.category, pos.category) IS NULL OR COALESCE(pp.category, pos.category) <> 'adult' ) ORDER BY COALESCE(a.start_date, a.term_start), a.sort_order", $roster_id ), ARRAY_A );
	foreach ( $rows as $row ) {
		$main  = null !== $row['parent_title'] ? $row['parent_title'] : $row['title'];
		$pos_abbr = null !== $row['parent_title'] ? $row['parent_abbr'] : $row['abbreviation'];
		if ( null === $main ) {
			$main = trp_app_position_title( $row['position_id'] );
		}
		$item = array(
			'key'   => $row['main_id'] . '|' . $row['patrol'],
			'abbr'  => $pos_abbr ? $pos_abbr : $main,
			'title' => $main . ( $row['patrol'] ? ' – ' . $row['patrol'] : '' ),
			'subs'  => null !== $row['parent_title'] && $row['title'] ? array( $row['title'] ) : array(),
			'start' => $row['start_date'] ? $row['start_date'] : $row['term_start'],
			// 'end'   => $row['end_date'] ? $row['end_date'] : trp_term_for_date( $row['term_start'] )['end'],
			// An open run (position not limited to terms) runs through the current term (includes/ongoing.php).
			'end'   => '' !== trp_assignment_range( $row )['end'] ? trp_assignment_range( $row )['end'] : trp_term_current()['end'],
		);
		$merged = false;
		foreach ( $positions as &$po ) {
			if ( $po['key'] === $item['key'] && $item['start'] <= gmdate( 'Y-m-d', strtotime( $po['end'] . ' +1 day UTC' ) ) && $item['end'] >= trp_timeline_add_days( $po['start'], -1 ) ) {
				$po['start'] = min( $po['start'], $item['start'] );
				$po['end']   = max( $po['end'], $item['end'] );
				$po['subs']  = array_values( array_unique( array_merge( $po['subs'], $item['subs'] ) ) );
				$merged      = true;
				break;
			}
		}
		unset( $po );
		if ( ! $merged ) {
			$positions[] = $item;
		}
	}

	// Events attended or registered for.
	$events = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT e.*, a.status AS a_status, a.first_night, a.last_night, a.missed_nights FROM ' . trp_ev_table( 'attendance' ) . ' a JOIN ' . trp_ev_table( 'events' ) . " e ON e.id = a.event_id WHERE a.roster_id = %d AND a.status <> 'no_show' ORDER BY e.start_date", $roster_id ), ARRAY_A ) as $e ) {
		$nights   = trp_attendance_nights(
			$e,
			array(
				'status'        => $e['a_status'],
				'first_night'   => $e['first_night'],
				'last_night'    => $e['last_night'],
				'missed_nights' => $e['missed_nights'],
			)
		);
		$events[] = array(
			'id'      => (int) $e['id'],
			'title'   => $e['title'],
			'date'    => $e['start_date'],
			'status'  => $e['a_status'],
			'nights'  => $nights,
			'counted' => 'present' === $e['a_status'] && (int) $e['active_eligible'],
		);
	}
	// phpcs:enable

	return array(
		'person'    => $person,
		'ranks'     => trp_ranks(),
		'short'     => $short,
		'earned'    => $earned,
		'patrols'   => $patrols,
		'positions' => $positions,
		'events'    => $events,
		'rules'     => trp_timeline_rank_rules(),
		'medians'   => trp_timeline_medians(),
		'today'     => current_time( 'Y-m-d' ),
	);
}

/* ----- Drawing ----- */

function trp_timeline_add_days( $date, $days ) {
	return gmdate( 'Y-m-d', strtotime( $date . ' UTC' ) + (int) $days * DAY_IN_SECONDS );
}

// function trp_timeline_months( $from, $to ) {
// 	return max( 0, ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS / 30.44 );
// }
// Average-length months undercounted (Jan 1 to Jul 1 came to 5.95): now calendar months.

/**
 * Calendar months from one date to another (the end not included), with
 * the part month as a fraction of that month: Jan 1 to Jul 1 = 6.0,
 * Jan 15 to Feb 15 = 1.0, Jan 31 to Feb 28 = 1.0 (month ends clamp).
 *
 * @param string $from Y-m-d.
 * @param string $to   Y-m-d (exclusive).
 * @return float
 */
function trp_timeline_months( $from, $to ) {
	$from = substr( (string) $from, 0, 10 );
	$to   = substr( (string) $to, 0, 10 );
	if ( $to <= $from ) {
		return 0;
	}
	list( $y, $m ) = array_map( 'intval', explode( '-', $from ) );
	list( $y2, $m2 ) = array_map( 'intval', explode( '-', $to ) );
	$months = ( $y2 - $y ) * 12 + ( $m2 - $m );
	while ( $months > 0 && trp_timeline_add_months( $from, $months ) > $to ) {
		--$months;
	}
	$a = strtotime( trp_timeline_add_months( $from, $months ) . ' UTC' );
	$b = strtotime( trp_timeline_add_months( $from, $months + 1 ) . ' UTC' );
	return $months + ( strtotime( $to . ' UTC' ) - $a ) / max( 1, $b - $a );
}

/**
 * A date plus whole months, the day kept within the month (Jan 31 + 1 = Feb 28).
 *
 * @param string $date   Y-m-d.
 * @param int    $months Months to add.
 * @return string Y-m-d.
 */
function trp_timeline_add_months( $date, $months ) {
	list( $y, $m, $d ) = array_map( 'intval', explode( '-', substr( $date, 0, 10 ) ) );
	$total = $y * 12 + ( $m - 1 ) + $months;
	$y     = intdiv( $total, 12 );
	$m     = $total % 12 + 1;
	return sprintf( '%04d-%02d-%02d', $y, $m, min( $d, (int) gmdate( 't', gmmktime( 0, 0, 0, $m, 1, $y ) ) ) );
}

/**
 * The day after a date: position end dates are the last day held, so time
 * held runs up to the next day.
 *
 * @param string $date Y-m-d.
 * @return string
 */
function trp_timeline_next_day( $date ) {
	return gmdate( 'Y-m-d', strtotime( substr( $date, 0, 10 ) . ' +1 day UTC' ) );
}

function trp_timeline_day( $date ) {
	return date_i18n( 'M j, Y', strtotime( $date ) );
}

function trp_timeline_month( $date ) {
	return date_i18n( 'M Y', strtotime( $date ) );
}

/**
 * Print the timeline for one person.
 *
 * @param int   $roster_id Roster ID.
 * @param array $args      Unused for now (room for front-end options).
 */
function trp_timeline_render( $roster_id, $args = array() ) {
	$d = trp_timeline_data( $roster_id );
	if ( ! $d ) {
		return;
	}
	wp_enqueue_style( 'trp-timeline', TRP_TIMELINE_URL . 'assets/timeline.css', array(), TRP_VERSION );
	wp_enqueue_script( 'trp-timeline', TRP_TIMELINE_URL . 'assets/timeline.js', array(), TRP_VERSION, true );

	$p      = $d['person'];
	$today  = $d['today'];
	$ranks  = $d['ranks'];
	$earned = $d['earned'];
	$levels = array_keys( $ranks );
	$top    = $earned ? max( array_keys( $earned ) ) : null;
	$joined = $p['date_joined'] && '0000-00-00' !== $p['date_joined'] ? $p['date_joined'] : null;
	// Left the unit (not Active, last day recorded): patrols and positions stop there,
	// and nothing after it is drawn as theirs (1.27.0).
	$left = trp_date_left( $p );
	if ( $left ) {
		foreach ( array( 'patrols', 'positions' ) as $kind ) {
			$kept = array();
			foreach ( $d[ $kind ] as $item ) {
				if ( $item['start'] > $left ) {
					continue;
				}
				$item['end'] = min( $item['end'], $left );
				$kept[]      = $item;
			}
			$d[ $kind ] = $kept;
		}
	}
	$name   = function ( $level ) use ( $ranks ) {
		return isset( $ranks[ $level ] ) ? $ranks[ $level ] : '#' . $level;
	};
	$abbr   = function ( $level ) use ( $d, $name ) {
		return ! empty( $d['short'][ $level ] ) ? $d['short'][ $level ] : $name( $level );
	};

	// Ranks not earned yet: chained troop medians, for active scouts under 18.
	$future  = array();
	$turns18 = $p['dob'] ? gmdate( 'Y-m-d', strtotime( $p['dob'] . ' +18 years UTC' ) ) : null;
	$project = 'active' === $p['status'] && 'youth' === $p['member_type'] && ( ! $turns18 || $turns18 > $today );
	$from    = null !== $top ? $earned[ $top ] : $joined;
	if ( $project && $from ) {
		$prev = $from;
		foreach ( $levels as $level ) {
			if ( null !== $top && $level <= $top ) {
				continue;
			}
			if ( empty( $d['medians'][ $level ] ) ) {
				break; // Not enough history to say.
			}
			$med = $d['medians'][ $level ];
			$at  = max( trp_timeline_add_days( $prev, $med['days'] ), trp_timeline_add_days( $today, 14 ) );
			$future[] = array(
				'level' => $level,
				'from'  => $future ? $prev : $today,
				'to'    => $at,
				'days'  => $med['days'],
				'n'     => $med['n'],
				'after' => $prev === $joined && null === $top ? __( 'joining', 'troop_press' ) : $name( $level - 1 ),
			);
			$prev = $at;
		}
	}

	// Range: from the first thing on record to a little past the last.
	$starts = array_filter( array_merge( array( $joined ), array_values( $earned ), wp_list_pluck( $d['patrols'], 'start' ), wp_list_pluck( $d['positions'], 'start' ), wp_list_pluck( $d['events'], 'date' ) ) );
	if ( ! $starts ) {
		echo '<p class="trp-tl-empty">' . esc_html__( 'Nothing on record yet: the timeline fills in as the date joined, ranks, patrols, positions and campouts are recorded.', 'troop_press' ) . '</p>';
		return;
	}
	$first = min( $starts );
	$t0    = substr( $first, 5, 2 ) >= '07' ? substr( $first, 0, 4 ) . '-07-01' : substr( $first, 0, 4 ) . '-01-01';
	$ends  = array_merge( array( $today ), $left ? array( $left ) : array(), wp_list_pluck( $d['events'], 'date' ), wp_list_pluck( $d['patrols'], 'end' ), wp_list_pluck( $d['positions'], 'end' ), $future ? array( end( $future )['to'] ) : array() );
	$t1    = gmdate( 'Y-m-01', strtotime( max( $ends ) . ' +3 months UTC' ) );
	$span  = strtotime( $t1 ) - strtotime( $t0 );
	$x     = function ( $date ) use ( $t0, $span ) {
		return round( ( strtotime( $date ) - strtotime( $t0 ) ) / $span * 100, 3 );
	};
	$w     = function ( $a, $b ) use ( $x ) {
		return max( 0.2, $x( $b ) - $x( $a ) );
	};
	$clip  = function ( $date ) use ( $today ) {
		return min( $date, $today );
	};
	// A term bar: solid up to today, hatched for the part still to come.
	$term  = function ( $start, $end ) use ( $x, $w, $today ) {
		$style = 'left:' . $x( $start ) . '%;width:' . $w( $start, $end ) . '%';
		if ( $start > $today ) {
			return array( ' is-future', $style );
		}
		if ( $end > $today ) {
			$cut = round( ( $x( $today ) - $x( $start ) ) / max( 0.2, $x( $end ) - $x( $start ) ) * 100, 2 );
			return array( ' is-open', $style . ';--cut:' . $cut . '%' );
		}
		return array( '', $style );
	};
	$when  = function ( $start, $end, $fmt ) use ( $today ) {
		if ( $start > $today ) {
			/* translators: 1: from, 2: to */
			return sprintf( __( 'upcoming · %1$s to %2$s', 'troop_press' ), $fmt( $start ), $fmt( $end ) );
		}
		if ( $end > $today ) {
			/* translators: 1: from, 2: planned end */
			return sprintf( __( '%1$s to now · through %2$s', 'troop_press' ), $fmt( $start ), $fmt( $end ) );
		}
		/* translators: 1: from, 2: to */
		return sprintf( __( '%1$s to %2$s', 'troop_press' ), $fmt( $start ), $fmt( $end ) );
	};

	$grid  = '';
	$ticks = '';
	$years = (int) substr( $t1, 0, 4 ) - (int) substr( $t0, 0, 4 );
	for ( $y = (int) substr( $t0, 0, 4 ); $y <= (int) substr( $t1, 0, 4 ); $y++ ) {
		foreach ( $years > 6 ? array( '01' ) : array( '01', '07' ) as $m ) {
			$date = $y . '-' . $m . '-01';
			if ( $date < $t0 || $date > $t1 ) {
				continue;
			}
			$grid  .= '<span class="trp-tl-grid" style="left:' . $x( $date ) . '%"></span>';
			$ticks .= '<span class="trp-tl-tick' . ( '01' === $m ? ' is-year' : '' ) . '" style="left:' . $x( $date ) . '%">' . esc_html( '01' === $m ? $y : date_i18n( 'M', strtotime( $date ) ) ) . '</span>';
		}
	}
	$now  = '<span class="trp-tl-now" style="left:' . $x( $today ) . '%"></span>';
	$mark = function ( $class, $style, $tip, $text = '' ) {
		return '<button type="button" class="trp-tl-mk ' . esc_attr( $class ) . '" style="' . esc_attr( $style ) . '" data-tip="' . esc_attr( $tip ) . '" aria-label="' . esc_attr( $tip ) . '">' . esc_html( $text ) . '</button>';
	};
	$lane = function ( $class, $label, $sub, $inner ) use ( $grid, $now ) {
		return '<div class="trp-tl-lane ' . esc_attr( $class ) . '"><div class="trp-tl-lab">' . esc_html( $label ) . ( $sub ? '<small>' . esc_html( $sub ) . '</small>' : '' ) . '</div><div class="trp-tl-trk">' . $grid . $inner . $now . '</div></div>';
	};

	// Patrol lane, with the joined flag.
	$html = '';
	if ( $joined ) {
		/* translators: %s: date */
		$html .= $mark( 'trp-tl-join', 'left:' . $x( $joined ) . '%', sprintf( __( 'Joined %s', 'troop_press' ), trp_timeline_day( $joined ) ) );
	}
	if ( $left ) {
		$html .= $mark( 'trp-tl-join is-left', 'left:' . $x( $left ) . '%', trp_left_text( $p ) );
	}
	foreach ( $d['patrols'] as $pt ) {
		list( $cls, $style ) = $term( $pt['start'], $pt['end'] );
		/* translators: 1: patrol, 2: dates */
		$tip   = sprintf( __( '%1$s patrol · %2$s', 'troop_press' ), $pt['name'], $when( $pt['start'], $pt['end'], 'trp_timeline_month' ) );
		$html .= $mark( 'trp-tl-bar' . $cls, $style, $tip, $pt['name'] );
	}
	$out = $lane( 'trp-tl-pat', __( 'Patrol', 'troop_press' ), '', $html );

	// Rank lane.
	$html = '';
	$list = array_keys( $earned );
	foreach ( $list as $i => $level ) {
		$next  = isset( $list[ $i + 1 ] ) ? $earned[ $list[ $i + 1 ] ] : null;
		// $to    = $next ? $next : ( $project || 'active' === $p['status'] ? $today : $earned[ $level ] );
		// The top rank (Eagle) is held for life: it runs to today whatever the status.
		// $to    = $next ? $next : ( $project || 'active' === $p['status'] || max( $levels ) === $level ? $today : $earned[ $level ] );
		// Someone who left: their last rank runs to the day they left (1.27.0).
		$to    = $next ? $next : ( $project || 'active' === $p['status'] || max( $levels ) === $level ? $today : ( $left && $left > $earned[ $level ] ? $left : $earned[ $level ] ) );
		$days  = (int) round( ( strtotime( $to ) - strtotime( $earned[ $level ] ) ) / DAY_IN_SECONDS );
		$tip   = $next
			/* translators: 1: rank, 2: date, 3: days, 4: next rank */
			? sprintf( __( '%1$s · earned %2$s · %3$d days to %4$s', 'troop_press' ), $name( $level ), trp_timeline_day( $earned[ $level ] ), $days, $name( $list[ $i + 1 ] ) )
			/* translators: 1: rank, 2: date, 3: days */
			: sprintf( __( '%1$s · earned %2$s · held %3$d days', 'troop_press' ), $name( $level ), trp_timeline_day( $earned[ $level ] ), $days );
		$shade = max( 1, min( 7, (int) round( ( $level - min( $levels ) ) / max( 1, max( $levels ) - min( $levels ) ) * 6 ) + 1 ) );
		$html .= $mark( 'trp-tl-seg trp-tl-r' . $shade . ( $next ? '' : ' is-current' ), 'left:' . $x( $earned[ $level ] ) . '%;width:' . $w( $earned[ $level ], $to ) . '%', $tip, $abbr( $level ) );
	}
	foreach ( $future as $f ) {
		/* translators: 1: rank, 2: days, 3: previous rank or "joining", 4: number of scouts, 5: month */
		$tip   = sprintf( __( '%1$s not earned yet · troop median %2$d days after %3$s (%4$d scouts) · typical %5$s', 'troop_press' ), $name( $f['level'] ), $f['days'], $f['after'], $f['n'], trp_timeline_month( $f['to'] ) );
		$html .= $mark( 'trp-tl-seg is-future' . ( max( $levels ) === $f['level'] ? ' is-top' : '' ),'left:' . $x( $f['from'] ) . '%;width:' . $w( $f['from'], $f['to'] ) . '%', $tip, $abbr( $f['level'] ) . ' ~' . trp_timeline_month( $f['to'] ) );
	}
	if ( $turns18 && $turns18 >= $t0 && $turns18 <= $t1 ) {
		/* translators: %s: date */
		$html .= '<span class="trp-tl-flag" style="left:' . $x( $turns18 ) . '%">' . esc_html( sprintf( __( 'Turns 18 · %s', 'troop_press' ), trp_timeline_day( $turns18 ) ) ) . '</span><span class="trp-tl-d18" style="left:' . $x( $turns18 ) . '%"></span>';
	} elseif ( $project && $turns18 && $turns18 > $t1 ) {
		// Past the right edge: say when, as the Eagle deadline.
		/* translators: %s: date */
		$html .= '<span class="trp-tl-flag is-edge">' . esc_html( sprintf( __( 'Turns 18 · %s →', 'troop_press' ), trp_timeline_day( $turns18 ) ) ) . '</span>';
	}
	$out .= $lane( 'trp-tl-rank', __( 'Rank', 'troop_press' ), __( 'board dates', 'troop_press' ), $html );

	// Positions lane: overlapping positions stack in rows.
	$html = '';
	$rows = array(); // Row => end date of its last bar.
	foreach ( $d['positions'] as $po ) {
		$row = 0;
		while ( isset( $rows[ $row ] ) && $rows[ $row ] >= $po['start'] ) {
			++$row;
		}
		$rows[ $row ]        = $po['end'];
		list( $cls, $style ) = $term( $po['start'], $po['end'] );
		$held                = $po['start'] <= $today ? trp_timeline_months( $po['start'], $clip( $po['end'] ) ) : 0;
		$tip                 = $po['title'] . ( $po['subs'] ? ' (' . implode( ', ', $po['subs'] ) . ')' : '' ) . ' · ' . $when( $po['start'], $po['end'], 'trp_timeline_day' );
		if ( $held ) {
			/* translators: %s: months */
			$tip .= ' · ' . sprintf( __( '%s months', 'troop_press' ), number_format_i18n( $held, 1 ) );
		}
		$html .= $mark( 'trp-tl-bar' . $cls, $style . ';top:' . ( 10 + $row * 28 ) . 'px', $tip, $po['abbr'] );
	}
	$out .= str_replace( '<div class="trp-tl-trk">', '<div class="trp-tl-trk" style="height:' . ( 20 + max( 1, count( $rows ) ) * 28 - 4 ) . 'px">', $lane( 'trp-tl-por', __( 'Positions', 'troop_press' ), '', $html ) );

	// Campouts lane, with counts toward each rank that needs some.
	$html  = '';
	$count = function ( $from, $to ) use ( $d ) {
		$n = 0;
		foreach ( $d['events'] as $e ) {
			if ( $e['counted'] && $e['date'] >= $from && $e['date'] < $to ) {
				++$n;
			}
		}
		return $n;
	};
	foreach ( $d['events'] as $e ) {
		if ( 'registered' === $e['status'] ) {
			$class = 'is-registered';
			$what  = __( 'registered', 'troop_press' );
		} elseif ( ! $e['counted'] ) {
			$class = 'is-day';
			$what  = 'day_only' === $e['status'] ? __( 'day only, not counted', 'troop_press' ) : __( 'not counted toward rank', 'troop_press' );
		} else {
			$class = '';
			/* translators: %d: nights */
			$what = sprintf( _n( '%d night', '%d nights', $e['nights'], 'troop_press' ), $e['nights'] );
		}
		$size  = 8 + min( 8, $e['nights'] ) * 2.2;
		$html .= $mark( 'trp-tl-dot ' . $class, 'left:' . $x( $e['date'] ) . '%;width:' . $size . 'px;height:' . $size . 'px', $e['title'] . ' · ' . trp_timeline_day( $e['date'] ) . ' · ' . $what );
	}
	$spans = array();
	foreach ( $list as $i => $level ) {
		if ( $i > 0 && isset( $earned[ $level - 1 ] ) ) {
			$spans[] = array( $level, $earned[ $level - 1 ], $earned[ $level ] );
		}
	}
	$next_level = null;
	foreach ( $levels as $level ) {
		if ( null === $top || $level > $top ) {
			$next_level = $level;
			break;
		}
	}
	if ( null !== $top && null !== $next_level && $project ) {
		$spans[] = array( $next_level, $earned[ $top ], $today );
	}
	foreach ( $spans as $sp ) {
		list( $level, $from, $to ) = $sp;
		$need = isset( $d['rules'][ $level ] ) ? (int) $d['rules'][ $level ]['camps'] : 0;
		if ( ! $need ) {
			continue;
		}
		$got   = $count( $from, $to );
		/* translators: 1: campouts, 2: needed, 3: rank */
		$html .= '<span class="trp-tl-cnt ' . ( $got >= $need ? 'is-ok' : 'is-short' ) . '" style="left:' . $x( $from ) . '%;width:' . $w( $from, $to ) . '%">' . esc_html( sprintf( __( '%1$d of %2$d for %3$s', 'troop_press' ), $got, $need, $name( $level ) ) . ( $got >= $need ? ' ✓' : '' ) ) . '</span>';
	}
	$out .= $lane( 'trp-tl-camp', __( 'Campouts', 'troop_press' ), __( 'toward rank', 'troop_press' ), $html );

	$axis = '<div class="trp-tl-lane trp-tl-axis"><div class="trp-tl-lab"></div><div class="trp-tl-trk">' . $grid . $ticks . '<span class="trp-tl-nowlab" style="left:' . $x( $today ) . '%">' . esc_html__( 'Today', 'troop_press' ) . '</span>' . $now . '</div></div>';
	?>
	<div class="trp-tl">
		<div class="trp-tl-scroll"><div class="trp-tl-chart"><?php echo $axis . $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above. ?></div></div>
		<p class="trp-tl-info" aria-live="polite" data-default="<?php esc_attr_e( 'Hover or tap any mark for its details.', 'troop_press' ); ?>"><?php esc_html_e( 'Hover or tap any mark for its details.', 'troop_press' ); ?></p>
		<div class="trp-tl-foot">
			<?php trp_timeline_next_rank( $d, $top, $next_level, $project ); ?>
			<ul class="trp-tl-legend">
				<li><span class="trp-tl-sw trp-tl-r5"></span><?php esc_html_e( 'Rank held, from its board date to the next', 'troop_press' ); ?></li>
				<?php if ( $future ) : ?>
					<li><span class="trp-tl-sw is-future"></span><?php esc_html_e( 'Not earned yet: troop median time to that rank', 'troop_press' ); ?></li>
				<?php endif; ?>
				<li><span class="trp-tl-sw is-por"></span><?php esc_html_e( 'Position of responsibility (main position)', 'troop_press' ); ?></li>
				<li><span class="trp-tl-sw is-term"></span><?php esc_html_e( 'Patrol or position still to come', 'troop_press' ); ?></li>
				<li><span class="trp-tl-sw is-dot"></span><?php esc_html_e( 'Campout counted toward rank (size = nights)', 'troop_press' ); ?></li>
				<li><span class="trp-tl-sw is-dot is-day"></span><?php esc_html_e( 'Day only or not an eligible event', 'troop_press' ); ?></li>
				<li><span class="trp-tl-sw is-dot is-registered"></span><?php esc_html_e( 'Registered, still to come', 'troop_press' ); ?></li>
			</ul>
		</div>
	</div>
	<?php
}

/**
 * Progress toward the next rank: months active, months in a position and
 * campouts, counted from the current rank's board date.
 *
 * @param array    $d          From trp_timeline_data().
 * @param int|null $top        Highest rank earned.
 * @param int|null $next_level Next rank.
 * @param bool     $project    Still working on ranks.
 */
function trp_timeline_next_rank( $d, $top, $next_level, $project ) {
	$rule = null !== $next_level && isset( $d['rules'][ $next_level ] ) ? $d['rules'][ $next_level ] : null;
	if ( null === $top || null === $next_level || ! $project || ! $rule || ! ( $rule['camps'] || $rule['months'] || $rule['por'] ) ) {
		echo '<div class="trp-tl-next"></div>';
		return;
	}
	$today = $d['today'];
	$since = $d['earned'][ $top ];
	$name  = $d['ranks'];
	$rows  = array();
	if ( $rule['months'] ) {
		$rows[] = array(
			/* translators: %s: rank */
			sprintf( __( 'Active as %s', 'troop_press' ), $name[ $top ] ),
			trp_timeline_months( $since, $today ),
			$rule['months'],
			true,
		);
	}
	if ( $rule['por'] ) {
		// Time in any position, so two positions held at once count once.
		$spans = array();
		foreach ( $d['positions'] as $po ) {
			$a = max( $po['start'], $since );
			// $b = min( $po['end'], $today );
			$b = min( trp_timeline_next_day( $po['end'] ), trp_timeline_next_day( $today ) ); // End dates are the last day held.
			if ( $b > $a ) {
				$spans[] = array( $a, $b );
			}
		}
		sort( $spans );
		$m   = 0;
		$cur = null;
		foreach ( $spans as $sp ) {
			if ( $cur && $sp[0] <= $cur[1] ) {
				$cur[1] = max( $cur[1], $sp[1] );
				continue;
			}
			$m  += $cur ? trp_timeline_months( $cur[0], $cur[1] ) : 0;
			$cur = $sp;
		}
		$m += $cur ? trp_timeline_months( $cur[0], $cur[1] ) : 0;
		$rows[] = array( __( 'Position of responsibility', 'troop_press' ), $m, $rule['por'], true );
	}
	if ( $rule['camps'] ) {
		$n    = 0;
		$soon = 0;
		foreach ( $d['events'] as $e ) {
			if ( $e['date'] >= $since && $e['counted'] ) {
				++$n;
			} elseif ( $e['date'] >= $today && 'registered' === $e['status'] ) {
				++$soon;
			}
		}
		/* translators: %s: rank */
		$rows[] = array( sprintf( __( 'Campouts as %s', 'troop_press' ), $name[ $top ] ), $n, $rule['camps'], false, $soon );
	}
	$met = 0;
	foreach ( $rows as $r ) {
		$met += $r[1] >= $r[2] ? 1 : 0;
	}
	?>
	<div class="trp-tl-next">
		<h3>
			<?php
			/* translators: 1: rank, 2: met, 3: total */
			echo esc_html( sprintf( __( 'Toward %1$s: %2$d of %3$d met', 'troop_press' ), $name[ $next_level ], $met, count( $rows ) ) );
			?>
		</h3>
		<p class="trp-tl-muted">
			<?php
			/* translators: 1: rank, 2: date */
			echo esc_html( sprintf( __( 'Counted from the %1$s board of review, %2$s, to today.', 'troop_press' ), $name[ $top ], trp_timeline_day( $since ) ) );
			?>
		</p>
		<?php foreach ( $rows as $r ) : ?>
			<?php $ok = $r[1] >= $r[2]; ?>
			<div class="trp-tl-req">
				<span class="trp-tl-req-t"><?php echo esc_html( $r[0] ); ?></span>
				<span class="trp-tl-req-v">
					<?php
					echo esc_html(
						$r[3]
							/* translators: 1: months so far, 2: months needed */
							? sprintf( __( '%1$s of %2$d months', 'troop_press' ), number_format_i18n( $r[1], 1 ), $r[2] )
							/* translators: 1: campouts so far, 2: campouts needed */
							: sprintf( __( '%1$d of %2$d campouts', 'troop_press' ), $r[1], $r[2] )
					);
					echo $ok ? ' ✓' : '';
					?>
				</span>
				<span class="trp-tl-meter"><i class="<?php echo $ok ? '' : 'is-short'; ?>" style="width:<?php echo esc_attr( min( 100, round( $r[1] / max( 1, $r[2] ) * 100 ) ) ); ?>%"></i></span>
				<?php if ( ! $r[3] && ! $ok && ! empty( $r[4] ) ) : ?>
					<?php /* translators: %d: campouts */ ?>
					<span class="trp-tl-muted"><?php echo esc_html( sprintf( _n( 'Registered for %d more.', 'Registered for %d more.', $r[4], 'troop_press' ), $r[4] ) ); ?></span>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
		<?php if ( ! empty( $d['medians'][ $next_level ] ) ) : ?>
			<p class="trp-tl-eta">
				<?php
				$typical = max( trp_timeline_add_days( $since, $d['medians'][ $next_level ]['days'] ), $today );
				/* translators: 1: rank, 2: month */
				echo esc_html( sprintf( __( 'Troop median for %1$s: %2$s', 'troop_press' ), $name[ $next_level ], trp_timeline_month( $typical ) ) );
				?>
			</p>
		<?php endif; ?>
	</div>
	<?php
}
