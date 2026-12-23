<?php
/**
 * POR Roster module: front-end shortcode, built from the Assignments table.
 * (The earlier version, which read term posts, is kept in shortcode-legacy.php
 * and is not loaded.)
 *
 * Usage:
 *   [trp_por_roster]                       Every term with assignments, newest first
 *   [trp_por_roster limit="2"]             Only the two newest of those
 *   [trp_por_roster term="current"]        One term: current, next, previous,
 *                                          or a term start date (2026-07-01)
 *   [trp_por_roster show_empty="yes"]      Also list active positions nobody holds
 *   [trp_por_roster names="initial"]       "Daniel S." instead of full last names
 *   [trp_por_roster adults="yes"]          Also list adult positions (e.g. PASM);
 *                                          hidden by default
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turn two YYYY-MM-DD strings into "July 1 to December 31".
 */
function trp_por_format_range( $start, $end ) {
	if ( ! $start ) {
		return '';
	}

	$utc   = new DateTimeZone( 'UTC' );
	$start = wp_date( 'F j', strtotime( $start . ' 12:00:00 UTC' ), $utc );

	if ( ! $end ) {
		return $start;
	}

	$end = wp_date( 'F j', strtotime( $end . ' 12:00:00 UTC' ), $utc );

	/* translators: 1: start date, 2: end date. */
	return sprintf( __( '%1$s to %2$s', 'troop_press' ), $start, $end );
}

/**
 * Which term start dates to show.
 *
 * @param string $term  Attribute value.
 * @param int    $limit Max terms (-1 for all).
 * @return string[]
 */
function trp_por_shortcode_terms( $term, $limit ) {
	global $wpdb;

	$term = strtolower( trim( $term ) );
	if ( 'current' === $term ) {
		return array( trp_term_current()['start'] );
	}
	if ( 'next' === $term ) {
		return array( trp_term_shift( trp_term_current(), 1 )['start'] );
	}
	if ( 'previous' === $term ) {
		return array( trp_term_shift( trp_term_current(), -1 )['start'] );
	}
	if ( '' !== $term ) {
		return trp_term_is_start( $term ) ? array( $term ) : array();
	}

	$table = $wpdb->prefix . 'trp_assignments';
	$sql   = "SELECT DISTINCT term_start FROM {$table} ORDER BY term_start DESC";
	if ( $limit > 0 ) {
		$sql .= $wpdb->prepare( ' LIMIT %d', $limit );
	}
	return $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
}

/**
 * Name as shown on the site.
 *
 * @param array  $row   Assignment row with person fields.
 * @param string $style full or initial.
 * @return string
 */
function trp_por_display_name( $row, $style ) {
	$first = ! empty( $row['goes_by'] ) ? $row['goes_by'] : $row['first_name'];
	$last  = 'initial' === $style ? mb_substr( $row['last_name'], 0, 1 ) . '.' : $row['last_name'];
	return $first . ' ' . $last;
}

/**
 * Does a main position match one of these abbreviations / titles?
 *
 * @param array    $position Position row (title, abbreviation).
 * @param string[] $codes    Abbreviations or titles.
 * @return bool
 */
function trp_por_position_is( $position, $codes ) {
	$codes = array_map( 'strtolower', $codes );
	return in_array( strtolower( (string) $position['abbreviation'] ), $codes, true ) || in_array( strtolower( (string) $position['title'] ), $codes, true );
}

/**
 * One holder in the list: name, then patrol/note/dates after a dash, then
 * (for a sub-position, e.g. ASPL – Camping) the sub-position underneath.
 *
 * @param array $member name, extras, sub.
 * @return string HTML.
 */
function trp_por_member_html( $member ) {
	$html = esc_html( $member['name'] );
	if ( $member['extras'] ) {
		$html .= ' – ' . esc_html( implode( ', ', $member['extras'] ) );
	}
	// Part of the term only (0.4.26): the dates and note behind an icon.
	if ( ! empty( $member['partial'] ) ) {
		$tip   = $member['partial'];
		$html .= ' <button type="button" class="trp-por-partial" aria-label="' . esc_attr( $tip ) . '" data-tip="' . esc_attr( $tip ) . '">'
			. '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><circle cx="8" cy="8" r="7" fill="none" stroke="currentColor" stroke-width="1.5"/><rect x="7.2" y="7" width="1.6" height="5" rx=".8" fill="currentColor"/><circle cx="8" cy="4.6" r="1" fill="currentColor"/></svg>'
			. '</button>';
	}
	if ( '' !== $member['sub'] ) {
		$html .= '<span class="trp-por-sub">' . esc_html( $member['sub'] ) . '</span>';
	}
	return '<li>' . $html . '</li>';
}

/**
 * The tip for someone who held a position for part of a term:
 * "January 15 to March 31 (term: July 1 to December 31) · about 2.5 of 6 months · note".
 *
 * @param array $row Assignment row (term_start, start_date, end_date, note).
 * @return string Plain text.
 */
function trp_por_partial_tip( $row ) {
	$term  = trp_term_for_date( $row['term_start'] );
	$start = $row['start_date'] ? $row['start_date'] : $term['start'];
	$end   = $row['end_date'] ? $row['end_date'] : $term['end'];
	$month = 30.436875 * DAY_IN_SECONDS;
	$held  = max( 0, ( strtotime( $end . ' UTC' ) - strtotime( $start . ' UTC' ) + DAY_IN_SECONDS ) / $month );
	$full  = max( 1, round( ( strtotime( $term['end'] . ' UTC' ) - strtotime( $term['start'] . ' UTC' ) + DAY_IN_SECONDS ) / $month ) );
	$bits  = array(
		/* translators: 1: dates held, 2: term dates */
		sprintf( __( '%1$s (term: %2$s)', 'troop_press' ), trp_por_format_range( $start, $end ), trp_por_format_range( $term['start'], $term['end'] ) ),
		/* translators: 1: months held, 2: months in the term */
		sprintf( __( 'about %1$s of %2$d months', 'troop_press' ), number_format_i18n( round( $held * 2 ) / 2, 1 ), $full ),
	);
	if ( ! empty( $row['note'] ) ) {
		$bits[] = (string) $row['note'];
	}
	return implode( ' · ', $bits );
}

function trp_por_roster_shortcode( $atts ) {
	global $wpdb;

	$atts = shortcode_atts(
		array(
			'term'       => '',
			'limit'      => -1,
			'show_empty' => 'no',
			'names'      => 'full',
			'adults'     => 'no',
		),
		$atts,
		'trp_por_roster'
	);
	$adults = 'yes' === strtolower( (string) $atts['adults'] );

	$terms = trp_por_shortcode_terms( $atts['term'], (int) $atts['limit'] );
	if ( ! $terms ) {
		return '';
	}

	$show_empty  = 'yes' === strtolower( $atts['show_empty'] );
	$names       = 'initial' === strtolower( $atts['names'] ) ? 'initial' : 'full';
	$assignments = $wpdb->prefix . 'trp_assignments';
	$roster      = $wpdb->prefix . 'trp_roster';
	$positions   = $wpdb->prefix . 'trp_positions';
	$patrols     = $wpdb->prefix . 'trp_patrols';

	// Main (top-level) positions in display order; sub-positions are listed under them.
	// Adult positions (e.g. PASM) only with adults="yes"; their sub-positions follow them.
	$only_youth = $adults ? '' : "AND category <> 'adult'";
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$main = $wpdb->get_results( "SELECT id, title, abbreviation, is_active FROM {$positions} WHERE parent_id IS NULL {$only_youth} ORDER BY category DESC, sort_order, title", ARRAY_A );

	// Top row on its own (at most two across): the SPL and ASPL.
	$top_codes = (array) apply_filters( 'trp_por_roster_top_positions', array( 'SPL', 'ASPL', 'Senior Patrol Leader', 'Assistant Senior Patrol Leader' ) );
	// Positions listed by patrol ("Troop Guide – Waffle Wizards", then the names).
	$by_patrol = (array) apply_filters( 'trp_por_roster_group_by_patrol', array( 'TG', 'Troop Guide' ) );

	// Names follow TroopPress > Settings > Sort names by (after any set order).
	$name_order = trp_name_order_sql( 'r' );

	// One query per term: positions not limited to terms are listed in every term
	// their run covers (includes/ongoing.php). Was: WHERE a.term_start IN (terms).
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$rows = array();
	foreach ( $terms as $term_start ) {
		foreach ( (array) $wpdb->get_results(
			"SELECT a.term_start, a.position_id, a.note, a.start_date, a.end_date,
				r.first_name, r.last_name, r.goes_by,
				pos.title, pos.parent_id, COALESCE(pos.parent_id, pos.id) AS main_id,
				pt.name AS patrol_name
			FROM {$assignments} a
			JOIN {$roster} r ON r.id = a.roster_id
			JOIN {$positions} pos ON pos.id = a.position_id
			LEFT JOIN {$patrols} pt ON pt.id = a.patrol_id
			WHERE " . trp_assignment_in_term_sql( $term_start, 'a' ) . "
			ORDER BY pos.parent_id IS NOT NULL, pos.sort_order, a.sort_order, {$name_order}",
			ARRAY_A
		) as $row ) {
			if ( trp_position_is_ongoing( $row['position_id'] ) ) {
				// A run: show only the start or end that falls in this term.
				$t                 = trp_term_for_date( $term_start );
				$s                 = $row['start_date'] ? $row['start_date'] : $row['term_start'];
				$row['start_date'] = $s > $t['start'] ? $s : null;
				$row['end_date']   = $row['end_date'] && $row['end_date'] <= $t['end'] ? $row['end_date'] : null;
				if ( ! $row['start_date'] && $row['end_date'] ) {
					$row['start_date'] = $t['start'];
				}
			}
			$row['term_start'] = $term_start;
			$rows[]            = $row;
		}
	}
	// phpcs:enable

	$grouped = array();
	foreach ( $main as $position ) {
		$grouped[ (int) $position['id'] ] = trp_por_position_is( $position, $by_patrol );
	}

	// term => main position ID => list of holders (name, extras, sub, patrol).
	$filled = array();
	foreach ( $rows as $row ) {
		$main_id = (int) $row['main_id'];
		$extras  = array();
		// Grouped positions show the patrol in the heading instead.
		if ( $row['patrol_name'] && empty( $grouped[ $main_id ] ) ) {
			$extras[] = $row['patrol_name'];
		}
		// if ( $row['note'] ) {
		// 	$extras[] = $row['note'];
		// }
		// if ( $row['start_date'] || $row['end_date'] ) {
		// 	$extras[] = trp_por_format_range( $row['start_date'] ? $row['start_date'] : $row['term_start'], $row['end_date'] );
		// }
		// Part of the term (0.4.26): dates and note go in the icon's tip; a full term shows its note as before.
		$partial = '';
		if ( $row['start_date'] || $row['end_date'] ) {
			$partial = trp_por_partial_tip( $row );
		} elseif ( $row['note'] ) {
			$extras[] = $row['note'];
		}
		$filled[ $row['term_start'] ][ $main_id ][] = array(
			'name'    => trp_por_display_name( $row, $names ),
			'extras'  => $extras,
			'sub'     => $row['parent_id'] ? (string) $row['title'] : '', // e.g. "Camping" under ASPL.
			'patrol'  => (string) $row['patrol_name'],
			'partial' => $partial,
		);
	}

	wp_enqueue_style( 'trp-por-roster' );

	ob_start();
	?>
	<div class="trp-por-roster">
		<?php foreach ( $terms as $start ) : ?>
			<?php
			$term   = trp_term_for_date( $start );
			$groups = isset( $filled[ $start ] ) ? $filled[ $start ] : array();
			if ( ! $groups && ! $show_empty ) {
				continue;
			}
			?>
			<section class="trp-por-term">
				<h2 class="trp-por-term-title">
					<span class="trp-por-term-name"><?php echo esc_html( $term['label'] ); ?></span>
					<span class="trp-por-term-dates"><?php echo esc_html( trp_por_format_range( $start, $term['end'] ) ); ?></span>
				</h2>

				<?php
				// Split into the top row (SPL, ASPL) and everything else.
				$cells = array(
					'top'  => array(),
					'rest' => array(),
				);
				foreach ( $main as $position ) {
					$members = isset( $groups[ (int) $position['id'] ] ) ? $groups[ (int) $position['id'] ] : array();
					if ( ! $members && ! ( $show_empty && (int) $position['is_active'] ) ) {
						continue;
					}
					$cells[ trp_por_position_is( $position, $top_codes ) ? 'top' : 'rest' ][] = array( $position, $members );
				}
				?>
				<?php foreach ( $cells as $row_name => $list ) : ?>
					<?php
					if ( ! $list ) {
						continue;
					}
					?>
					<div class="trp-por-positions trp-por-positions-<?php echo esc_attr( $row_name ); ?>">
						<?php foreach ( $list as list( $position, $members ) ) : ?>
							<div class="trp-por-position">
								<?php if ( $members && $grouped[ (int) $position['id'] ] ) : ?>
									<?php
									// One heading per patrol: "Troop Guide – Waffle Wizards".
									$by = array();
									foreach ( $members as $member ) {
										$by[ $member['patrol'] ][] = $member;
									}
									?>
									<?php foreach ( $by as $patrol => $people ) : ?>
										<div class="trp-por-group">
											<h3 class="trp-por-position-title"><?php echo esc_html( '' !== $patrol ? $position['title'] . ' – ' . $patrol : $position['title'] ); ?></h3>
											<ul class="trp-por-members">
												<?php
												foreach ( $people as $member ) {
													echo trp_por_member_html( $member ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
												}
												?>
											</ul>
										</div>
									<?php endforeach; ?>
								<?php else : ?>
									<h3 class="trp-por-position-title"><?php echo esc_html( $position['title'] ); ?></h3>
									<?php if ( $members ) : ?>
										<ul class="trp-por-members">
											<?php
											foreach ( $members as $member ) {
												echo trp_por_member_html( $member ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
											}
											?>
										</ul>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
			</section>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'trp_por_roster', 'trp_por_roster_shortcode' );
