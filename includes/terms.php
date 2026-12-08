<?php
/**
 * POR terms, worked out from the dates in TroopPress > Settings.
 *
 * A term is identified by its start date (Y-m-d). Assignments and patrol
 * memberships store that date, so they keep their term even if the settings
 * change later.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Term start dates for one calendar year, in date order.
 *
 * @param int   $year     Year.
 * @param array $settings Settings.
 * @return array[] Each: array( 'Y-m-d', term index 1|2 ).
 */
function trp_term_starts_in_year( $year, $settings ) {
	$starts = array( array( sprintf( '%04d-%02d-%02d', $year, $settings['term1_month'], $settings['term1_day'] ), 1 ) );
	if ( 6 === (int) $settings['term_length'] ) {
		$starts[] = array( sprintf( '%04d-%02d-%02d', $year, $settings['term2_month'], $settings['term2_day'] ), 2 );
	}
	usort(
		$starts,
		function ( $a, $b ) {
			return strcmp( $a[0], $b[0] );
		}
	);
	return $starts;
}

/**
 * The term that a date falls in.
 *
 * @param string     $date     Y-m-d.
 * @param array|null $settings Settings (defaults to the saved ones).
 * @return array { start: Y-m-d, end: Y-m-d, index: 1|2, label: string }
 */
function trp_term_for_date( $date, $settings = null ) {
	$settings = $settings ? $settings : trp_get_settings();
	$year     = (int) substr( $date, 0, 4 );

	$candidates = array_merge(
		trp_term_starts_in_year( $year - 1, $settings ),
		trp_term_starts_in_year( $year, $settings ),
		trp_term_starts_in_year( $year + 1, $settings )
	);

	$current = null;
	$next    = null;
	foreach ( $candidates as $candidate ) {
		if ( $candidate[0] <= $date ) {
			$current = $candidate;
		} elseif ( null === $next ) {
			$next = $candidate;
		}
	}

	$end = gmdate( 'Y-m-d', strtotime( $next[0] . ' -1 day UTC' ) );

	return array(
		'start' => $current[0],
		'end'   => $end,
		'index' => $current[1],
		'label' => trp_term_label_for( $current[0], $end, $current[1], $settings ),
	);
}

/**
 * e.g. "Fall 2026" (with term names), "Jan–Jun 2027", "Sep 2026 – Feb 2027",
 * "2026" or "2026–2027".
 */
function trp_term_label_for( $start, $end, $index, $settings ) {
	global $wp_locale;

	$y1    = substr( $start, 0, 4 );
	$y2    = substr( $end, 0, 4 );
	$years = $y1 === $y2 ? $y1 : $y1 . '–' . $y2;
	$name  = isset( $settings[ 'term' . $index . '_name' ] ) ? trim( $settings[ 'term' . $index . '_name' ] ) : '';

	if ( '' !== $name ) {
		return $name . ' ' . $years;
	}
	if ( 12 === (int) $settings['term_length'] ) {
		return $years;
	}

	$m1 = $wp_locale->get_month_abbrev( $wp_locale->get_month( substr( $start, 5, 2 ) ) );
	$m2 = $wp_locale->get_month_abbrev( $wp_locale->get_month( substr( $end, 5, 2 ) ) );
	return $y1 === $y2 ? "{$m1}–{$m2} {$y1}" : "{$m1} {$y1} – {$m2} {$y2}";
}

/**
 * The term containing today.
 *
 * @return array
 */
function trp_term_current() {
	return trp_term_for_date( current_time( 'Y-m-d' ) );
}

/**
 * SQL condition: the person was a youth member in a term. That is anyone
 * listed as youth now, plus anyone listed otherwise (e.g. a former scout
 * now registered as an adult) who was under 18 when the term started,
 * going by their date of birth.
 *
 * @param string $alias      Roster table alias.
 * @param string $term_start Term start (Y-m-d).
 * @return string Prepared SQL, in parentheses.
 */
function trp_youth_in_term_sql( $alias, $term_start ) {
	global $wpdb;
	return $wpdb->prepare(
		"( {$alias}.member_type = 'youth' OR ( {$alias}.dob IS NOT NULL AND {$alias}.dob > DATE_SUB( %s, INTERVAL 18 YEAR ) ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- alias is code.
		$term_start
	);
}

/**
 * The term $steps terms after (positive) or before (negative) a term.
 *
 * @param array $term  Term.
 * @param int   $steps Number of terms to move.
 * @return array
 */
function trp_term_shift( $term, $steps ) {
	while ( $steps > 0 ) {
		$term = trp_term_for_date( gmdate( 'Y-m-d', strtotime( $term['end'] . ' +1 day UTC' ) ) );
		--$steps;
	}
	while ( $steps < 0 ) {
		$term = trp_term_for_date( gmdate( 'Y-m-d', strtotime( $term['start'] . ' -1 day UTC' ) ) );
		++$steps;
	}
	return $term;
}

/**
 * Term start dates already used by assignments or patrol memberships.
 *
 * @return string[]
 */
function trp_term_used_starts() {
	global $wpdb;
	$a = $wpdb->prefix . 'trp_assignments';
	$m = $wpdb->prefix . 'trp_patrol_members';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$starts = $wpdb->get_col( "SELECT term_start FROM {$a} UNION SELECT term_start FROM {$m}" );
	return $starts ? array_values( array_filter( (array) $starts ) ) : array();
}

/**
 * Label for a stored term start date. If the settings have changed since it
 * was saved, it is labelled by the term that date now falls in.
 *
 * @param string $start Y-m-d.
 * @return string
 */
function trp_term_label( $start ) {
	if ( ! $start || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ) {
		return '';
	}
	return trp_term_for_date( $start )['label'];
}

/**
 * Terms for dropdowns, newest first: the next term, the current one, the
 * past four, and any older term that has data.
 *
 * @return array start => label
 */
function trp_term_options() {
	$current = trp_term_current();
	$oldest  = trp_term_shift( $current, -4 )['start'];
	$used    = trp_term_used_starts();
	if ( $used && min( $used ) < $oldest ) {
		$oldest = min( $used );
	}

	$options = array();
	$term    = trp_term_shift( $current, 1 );
	$guard   = 0;
	while ( $term['start'] >= $oldest && $guard++ < 200 ) {
		$label = $term['label'];
		if ( $term['start'] === $current['start'] ) {
			$label .= ' ' . __( '(current)', 'troop_press' );
		}
		$options[ $term['start'] ] = $label;
		$term                      = trp_term_shift( $term, -1 );
	}

	// Data saved under earlier term dates that no longer line up.
	foreach ( $used as $start ) {
		if ( ! isset( $options[ $start ] ) ) {
			/* translators: %s: date */
			$options[ $start ] = sprintf( __( 'Term starting %s', 'troop_press' ), mysql2date( get_option( 'date_format' ), $start ) );
		}
	}
	krsort( $options );
	return $options;
}

/**
 * Is this a term start date that can be used (a current term boundary, or one
 * that already has data)?
 *
 * @param string $start Y-m-d.
 * @return bool
 */
function trp_term_is_start( $start ) {
	if ( ! is_string( $start ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ) {
		return false;
	}
	return trp_term_for_date( $start )['start'] === $start || in_array( $start, trp_term_used_starts(), true );
}
