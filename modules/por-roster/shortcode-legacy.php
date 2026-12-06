<?php
/**
 * POR Roster module: front-end shortcode.
 *
 * Usage:
 *   [trp_por_roster]                       All terms, newest first
 *   [trp_por_roster limit="2"]             Only the two newest terms
 *   [trp_por_roster term="fall-2026"]      One term, by its slug
 *   [trp_por_roster show_empty="yes"]      Also show positions with no names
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

function trp_por_roster_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'term'       => '',
			'limit'      => -1,
			'show_empty' => 'no',
		),
		$atts,
		'trp_por_roster'
	);

	$args = array(
		'post_type'      => 'trp_por_term',
		'post_status'    => 'publish',
		'posts_per_page' => (int) $atts['limit'],
		'meta_key'       => '_trp_por_start', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'orderby'        => 'meta_value',
		'order'          => 'DESC',
	);

	if ( '' !== $atts['term'] ) {
		$args['name'] = sanitize_title( $atts['term'] );
	}

	$query = new WP_Query( $args );

	if ( ! $query->have_posts() ) {
		return '';
	}

	$show_empty = ( 'yes' === strtolower( $atts['show_empty'] ) );

	wp_enqueue_style( 'trp-por-roster' );

	ob_start();
	?>
	<div class="trp-por-roster">
		<?php
		while ( $query->have_posts() ) :
			$query->the_post();
			$post_id = get_the_ID();
			$range   = trp_por_format_range(
				get_post_meta( $post_id, '_trp_por_start', true ),
				get_post_meta( $post_id, '_trp_por_end', true )
			);
			?>
			<section class="trp-por-term">
				<h2 class="trp-por-term-title">
					<?php echo esc_html( get_the_title() ); ?>
					<?php if ( $range ) : ?>
						<span class="trp-por-term-dates">(<?php echo esc_html( $range ); ?>)</span>
					<?php endif; ?>
				</h2>

				<div class="trp-por-positions">
					<?php
					foreach ( trp_por_get_positions( $post_id ) as $position ) :
						if ( empty( $position['members'] ) && ! $show_empty ) {
							continue;
						}
						?>
						<div class="trp-por-position">
							<h3 class="trp-por-position-title"><?php echo esc_html( $position['title'] ); ?></h3>
							<?php if ( ! empty( $position['members'] ) ) : ?>
								<ul class="trp-por-members">
									<?php foreach ( $position['members'] as $member ) : ?>
										<li><?php echo esc_html( $member ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endwhile; ?>
	</div>
	<?php
	wp_reset_postdata();

	return ob_get_clean();
}
add_shortcode( 'trp_por_roster', 'trp_por_roster_shortcode' );
