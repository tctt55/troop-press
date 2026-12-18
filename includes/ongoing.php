<?php
/**
 * Ongoing positions (1.25.0): positions ticked "Not limited to terms"
 * (trp_positions.ongoing) are held from a start until someone ends them,
 * instead of term by term.
 *
 * An assignment of an ongoing position is one row, a "run":
 *   term_start  the term it began in (start_date, if set, is the day)
 *   end_date    NULL while it is still held
 * It counts in every term from term_start until end_date. Other positions
 * keep one row per term, as before.
 *
 * Every "who held what in term X" query uses trp_assignment_in_term_sql(),
 * and "who holds what today" uses trp_assignment_now_sql(), so the rule
 * lives here and nowhere else. Whether a position is ongoing is read from
 * trp_positions by subquery (no copy on the assignment).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** SQL list of ongoing position ids, for IN ( ... ). */
function trp_ongoing_ids_sql() {
	global $wpdb;
	return "SELECT id FROM {$wpdb->prefix}trp_positions WHERE ongoing = 1";
}

/**
 * SQL condition: assignment alias $a is held in the term starting $term.
 * Drop-in for "a.term_start = %s".
 *
 * @param string $term Term start (Y-m-d).
 * @param string $a    Assignments table alias (or full table name).
 * @return string
 */
function trp_assignment_in_term_sql( $term, $a = 'a' ) {
	global $wpdb;
	$ids = trp_ongoing_ids_sql();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- aliases are code.
	return $wpdb->prepare(
		"( ( {$a}.position_id IN ( {$ids} ) AND {$a}.term_start <= %s AND ( {$a}.end_date IS NULL OR {$a}.end_date >= %s ) )
		OR ( {$a}.position_id NOT IN ( {$ids} ) AND {$a}.term_start = %s ) )",
		$term,
		$term,
		$term
	);
	// phpcs:enable
}

/**
 * SQL condition: assignment alias $a is held today (or on $date).
 *
 * @param string $a    Alias.
 * @param string $date Y-m-d, default today.
 * @return string
 */
function trp_assignment_now_sql( $a = 'a', $date = '' ) {
	global $wpdb;
	$date = $date ? $date : current_time( 'Y-m-d' );
	$ids  = trp_ongoing_ids_sql();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return $wpdb->prepare(
		"( ( {$a}.position_id IN ( {$ids} ) AND COALESCE( {$a}.start_date, {$a}.term_start ) <= %s AND ( {$a}.end_date IS NULL OR {$a}.end_date >= %s ) )
		OR ( {$a}.position_id NOT IN ( {$ids} ) AND {$a}.term_start = %s AND ( {$a}.start_date IS NULL OR {$a}.start_date <= %s ) AND ( {$a}.end_date IS NULL OR {$a}.end_date >= %s ) ) )",
		$date,
		$date,
		trp_term_for_date( $date )['start'],
		$date,
		$date
	);
	// phpcs:enable
}

/**
 * Ongoing position ids.
 *
 * @param bool $reset Forget the cached list.
 * @return int[] id => id
 */
function trp_ongoing_ids( $reset = false ) {
	global $wpdb;
	static $ids = null;
	if ( null === $ids || $reset ) {
		$ids = array();
		foreach ( (array) $wpdb->get_col( trp_ongoing_ids_sql() ) as $id ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$ids[ (int) $id ] = (int) $id;
		}
	}
	return $ids;
}

/** @param int $position_id Position. */
function trp_position_is_ongoing( $position_id ) {
	return isset( trp_ongoing_ids()[ (int) $position_id ] );
}

/**
 * First and last day of an assignment. An open run ends '' (still held).
 *
 * @param array $row term_start, start_date, end_date, position_id.
 * @return array start, end ('' = ongoing, still held)
 */
function trp_assignment_range( $row ) {
	$start = ! empty( $row['start_date'] ) ? $row['start_date'] : $row['term_start'];
	if ( ! empty( $row['end_date'] ) ) {
		$end = $row['end_date'];
	} elseif ( isset( $row['position_id'] ) && trp_position_is_ongoing( $row['position_id'] ) ) {
		$end = '';
	} else {
		$end = trp_term_for_date( $row['term_start'] )['end'];
	}
	return array(
		'start' => $start,
		'end'   => $end,
	);
}

/** @param string $date Y-m-d. @return string The day before. */
function trp_day_before( $date ) {
	return gmdate( 'Y-m-d', strtotime( $date . ' -1 day UTC' ) );
}

/**
 * Take an assignment out of a term (the board's remove/move). A per-term row,
 * or a run that began in that term, is deleted. A run that began earlier ends
 * the day before the term, keeping the earlier terms.
 *
 * @param array  $row  Assignment.
 * @param string $term Term start.
 * @return string 'deleted', 'ended' or '' (failed).
 */
function trp_assignment_leave_term( $row, $term ) {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_assignments';
	if ( ! trp_position_is_ongoing( $row['position_id'] ) || $row['term_start'] >= $term ) {
		return $wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) ) ? 'deleted' : '';
	}
	$end   = trp_day_before( $term );
	$start = ! empty( $row['start_date'] ) ? $row['start_date'] : $row['term_start'];
	if ( $end < $start ) {
		return $wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) ) ? 'deleted' : '';
	}
	return false !== $wpdb->update( $table, array( 'end_date' => $end ), array( 'id' => (int) $row['id'] ), array( '%s' ), array( '%d' ) ) ? 'ended' : '';
}

/**
 * Turn a position's per-term rows into runs: back-to-back terms for the same
 * person (and patrol) become one row. A run reaching the current (or a later)
 * term with no end date stays open. The latest row is kept (its note, order).
 *
 * @param int  $position_id  Position.
 * @param bool $null_is_open No end date means an open run (rows already merged), not "the whole
 *                           term" (per-term rows, as when the position is first made ongoing).
 * @return int Rows removed.
 */
function trp_ongoing_merge( $position_id, $null_is_open = false ) {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_assignments';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows    = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE position_id = %d ORDER BY roster_id, COALESCE(patrol_id, 0), term_start, id", $position_id ), ARRAY_A );
	$current = trp_term_current()['start'];
	$removed = 0;

	// Group consecutive terms into runs.
	$runs = array();
	$run  = null;
	foreach ( $rows as $r ) {
		$key = $r['roster_id'] . '|' . (int) $r['patrol_id'];
		if ( $run && $run['key'] === $key ) {
			$last      = end( $run['rows'] );
			$next      = trp_term_shift( trp_term_for_date( $last['term_start'] ), 1 )['start'];
			$continues = ( $r['term_start'] === $last['term_start'] || $r['term_start'] === $next ) && ! ( $last['end_date'] && $last['end_date'] < trp_term_for_date( $last['term_start'] )['end'] ) && ! $r['start_date'];
			if ( $continues ) {
				$run['rows'][] = $r;
				continue;
			}
		}
		if ( $run ) {
			$runs[] = $run;
		}
		$run = array(
			'key'  => $key,
			'rows' => array( $r ),
		);
	}
	if ( $run ) {
		$runs[] = $run;
	}

	foreach ( $runs as $run ) {
		$first = $run['rows'][0];
		$last  = end( $run['rows'] );
		$term  = trp_term_for_date( $last['term_start'] );
		if ( $last['end_date'] ) {
			$end = $last['end_date'];
		} elseif ( $null_is_open || $last['term_start'] >= $current ) {
			$end = null; // Still held.
		} else {
			$end = $term['end']; // Stopped after that term.
		}
		$data = array(
			'term_start' => $first['term_start'],
			'start_date' => $first['start_date'] ? $first['start_date'] : null,
			'end_date'   => $end,
		);
		$wpdb->update( $table, $data, array( 'id' => (int) $last['id'] ) );
		foreach ( $run['rows'] as $r ) {
			if ( (int) $r['id'] !== (int) $last['id'] && $wpdb->delete( $table, array( 'id' => (int) $r['id'] ), array( '%d' ) ) ) {
				++$removed;
			}
		}
	}
	return $removed;
}

/**
 * The reverse, when "Not limited to terms" is unticked: each run becomes one
 * row per term, through its end (an open run: through the current term, or
 * its own first term if that is later). The original row keeps the last term.
 *
 * @param int $position_id Position.
 * @return int Rows added.
 */
function trp_ongoing_split( $position_id ) {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_assignments';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows    = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE position_id = %d", $position_id ), ARRAY_A );
	$current = trp_term_current();
	$added   = 0;
	foreach ( $rows as $r ) {
		$last_day = $r['end_date'] ? $r['end_date'] : max( $current['end'], trp_term_for_date( $r['term_start'] )['end'] );
		$terms    = array();
		$t        = trp_term_for_date( $r['term_start'] );
		while ( $t['start'] <= $last_day && count( $terms ) < 200 ) {
			$terms[] = $t;
			$t       = trp_term_shift( $t, 1 );
		}
		if ( count( $terms ) < 2 ) {
			continue;
		}
		$n = count( $terms );
		foreach ( $terms as $i => $t ) {
			$data = array(
				'term_start' => $t['start'],
				'start_date' => 0 === $i ? $r['start_date'] : null,
				'end_date'   => $i === $n - 1 && $r['end_date'] && $r['end_date'] < $t['end'] ? $r['end_date'] : null,
			);
			if ( $i === $n - 1 ) {
				$wpdb->update( $table, $data, array( 'id' => (int) $r['id'] ) );
				continue;
			}
			$copy = array_merge( $r, $data );
			unset( $copy['id'] );
			if ( $wpdb->insert( $table, $copy ) ) {
				++$added;
			}
		}
	}
	return $added;
}

/**
 * After a position is saved: merge or split its assignments when its
 * "Not limited to terms" box changed (sub-positions follow their own box).
 *
 * @param int        $id   Position.
 * @param array      $data Saved values.
 * @param array|null $old  Values before.
 * @return array Flash messages.
 */
function trp_ongoing_after_position_save( $id, $data, $old ) {
	if ( ! array_key_exists( 'ongoing', $data ) ) {
		return array();
	}
	$was = $old ? (int) $old['ongoing'] : 0;
	$now = (int) $data['ongoing'];
	trp_ongoing_ids( true );
	if ( $was === $now ) {
		return array();
	}
	if ( $now ) {
		$n = trp_ongoing_merge( $id );
		/* translators: %d: number of rows */
		$msg = sprintf( _n( 'Assignments joined into ongoing runs (%d term row folded in).', 'Assignments joined into ongoing runs (%d term rows folded in).', $n, 'troop_press' ), $n );
	} else {
		$n = trp_ongoing_split( $id );
		/* translators: %d: number of rows */
		$msg = sprintf( _n( 'Ongoing assignments split back into terms (%d row added).', 'Ongoing assignments split back into terms (%d rows added).', $n, 'troop_press' ), $n );
	}
	trp_access_for_user( 0, true );
	return array(
		array(
			'type' => 'info',
			'html' => esc_html( $msg ),
		),
	);
}

/**
 * Upgrade 1.25.0: adult positions become ongoing, and their per-term rows runs.
 *
 * Not run from trp_maybe_upgrade() itself: that runs on plugins_loaded,
 * before WordPress sets up $wp_locale, which term labels need. The upgrade
 * sets the option below and this runs once on init.
 */
function trp_ongoing_upgrade() {
	update_option( 'trp_ongoing_upgrade_pending', 1, false );
}

/** Run the pending 1.25.0 conversion (init). */
function trp_ongoing_run_pending_upgrade() {
	if ( ! get_option( 'trp_ongoing_upgrade_pending' ) ) {
		return;
	}
	delete_option( 'trp_ongoing_upgrade_pending' ); // First, so a failure cannot repeat on every page.
	trp_ongoing_convert_adult_positions();
}
add_action( 'init', 'trp_ongoing_run_pending_upgrade', 20 );

/**
 * Every adult position (sub-positions follow their parent's category) is
 * made ongoing, and its per-term rows are joined into runs.
 *
 * @return int Positions converted.
 */
function trp_ongoing_convert_adult_positions() {
	global $wpdb;
	$P = $wpdb->prefix;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$ids = $wpdb->get_col( "SELECT pos.id FROM {$P}trp_positions pos LEFT JOIN {$P}trp_positions pp ON pp.id = pos.parent_id WHERE COALESCE(pp.category, pos.category) = 'adult'" );
	// phpcs:enable
	foreach ( (array) $ids as $id ) {
		$wpdb->update( $P . 'trp_positions', array( 'ongoing' => 1 ), array( 'id' => (int) $id ) );
	}
	trp_ongoing_ids( true );
	foreach ( (array) $ids as $id ) {
		trp_ongoing_merge( (int) $id );
	}
	return count( (array) $ids );
}
