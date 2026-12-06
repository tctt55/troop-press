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

function trp_por_roster_shortcode( $atts ) {
	global $wpdb;

	$atts = shortcode_atts(
		array(
			'term'       => '',
			'limit'      => -1,
			'show_empty' => 'no',
			'names'      => 'full',
		),
		$atts,
		'trp_por_roster'
	);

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
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$main = $wpdb->get_results( "SELECT id, title, is_active FROM {$positions} WHERE parent_id IS NULL ORDER BY category DESC, sort_order, title", ARRAY_A );

	// Names follow TroopPress > Settings > Sort names by (after any set order).
	$name_order = trp_name_order_sql( 'r' );

	$placeholders = implode( ',', array_fill( 0, count( $terms ), '%s' ) );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT a.term_start, a.note, a.start_date, a.end_date,
				r.first_name, r.last_name, r.goes_by,
				pos.title, pos.parent_id, COALESCE(pos.parent_id, pos.id) AS main_id,
				pt.name AS patrol_name
			FROM {$assignments} a
			JOIN {$roster} r ON r.id = a.roster_id
			JOIN {$positions} pos ON pos.id = a.position_id
			LEFT JOIN {$patrols} pt ON pt.id = a.patrol_id
			WHERE a.term_start IN ({$placeholders})
			ORDER BY pos.parent_id IS NOT NULL, pos.sort_order, a.sort_order, {$name_order}",
			$terms
		),
		ARRAY_A
	);
	// phpcs:enable

	// term => main position ID => list of display lines.
	$filled = array();
	foreach ( $rows as $row ) {
		$extras = array();
		if ( $row['parent_id'] ) {
			$extras[] = $row['title']; // Sub-position, e.g. "Camping" under ASPL.
		}
		if ( $row['patrol_name'] ) {
			$extras[] = $row['patrol_name'];
		}
		if ( $row['note'] ) {
			$extras[] = $row['note'];
		}
		if ( $row['start_date'] || $row['end_date'] ) {
			$extras[] = trp_por_format_range( $row['start_date'] ? $row['start_date'] : $row['term_start'], $row['end_date'] );
		}

		$line = trp_por_display_name( $row, $names );
		if ( $extras ) {
			$line .= ' – ' . implode( ', ', $extras );
		}
		$filled[ $row['term_start'] ][ (int) $row['main_id'] ][] = $line;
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
					<?php echo esc_html( $term['label'] ); ?>
					<span class="trp-por-term-dates">(<?php echo esc_html( trp_por_format_range( $start, $term['end'] ) ); ?>)</span>
				</h2>

				<div class="trp-por-positions">
					<?php foreach ( $main as $position ) : ?>
						<?php
						$members = isset( $groups[ (int) $position['id'] ] ) ? $groups[ (int) $position['id'] ] : array();
						if ( ! $members && ! ( $show_empty && (int) $position['is_active'] ) ) {
							continue;
						}
						?>
						<div class="trp-por-position">
							<h3 class="trp-por-position-title"><?php echo esc_html( $position['title'] ); ?></h3>
							<?php if ( $members ) : ?>
								<ul class="trp-por-members">
									<?php foreach ( $members as $member ) : ?>
										<li><?php echo esc_html( $member ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'trp_por_roster', 'trp_por_roster_shortcode' );
