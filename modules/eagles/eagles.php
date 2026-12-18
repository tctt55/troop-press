<?php
/**
 * Eagles' Nest: [trp_eagles] lists every Eagle Scout on record, by year,
 * from the same table as the Eagle Tracker (includes/eagles.php).
 *
 * Public: names, Eagle date, unit, photo and (if recorded) deceased only.
 * Nothing else from the tracker (dates of birth, emails, notes) is shown.
 *
 * Attributes:
 *   order="desc"   newest first (default) or "asc"
 *   photos="yes"   show portraits ("no" for a plain list)
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

define( 'TRP_EAGLES_URL', plugin_dir_url( __FILE__ ) );

/**
 * Eagles for the public list, grouped by year.
 *
 * @param string $order asc|desc.
 * @return array year (or 0 for unknown) => rows
 */
function trp_eagles_nest_data( $order = 'desc' ) {
	global $wpdb;
	// $table = trp_eagles_table();
	// $rows = $wpdb->get_results( "SELECT id, first_name, middle_name, last_name, suffix, goes_by, unit, eagle_bor, eagle_year, photo_id, photo_url, deceased FROM {$table} WHERE life_for_life = 0 AND ( eagle_bor IS NOT NULL OR eagle_year IS NOT NULL )", ARRAY_A );
	// 1.23.0: names from the roster and board dates from the rank history (joined).
	$rows = $wpdb->get_results( trp_eagle_select_sql( 'e.life_for_life = 0' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no input.
	$by   = array();
	foreach ( (array) $rows as $e ) {
		if ( empty( $e['eagle_bor'] ) && empty( $e['eagle_year'] ) ) {
			continue;
		}
		$year          = $e['eagle_bor'] ? (int) substr( $e['eagle_bor'], 0, 4 ) : (int) $e['eagle_year'];
		$by[ $year ][] = $e;
	}
	foreach ( $by as &$list ) {
		usort(
			$list,
			function ( $a, $b ) {
				// Dated first, by date; then by last and first name.
				$x = (string) $a['eagle_bor'];
				$y = (string) $b['eagle_bor'];
				if ( $x !== $y ) {
					if ( '' === $x || '' === $y ) {
						return '' === $x ? 1 : -1;
					}
					return strcmp( $x, $y );
				}
				return strcasecmp( $a['last_name'] . ' ' . $a['first_name'], $b['last_name'] . ' ' . $b['first_name'] );
			}
		);
	}
	unset( $list );
	'asc' === $order ? ksort( $by ) : krsort( $by );
	if ( isset( $by[0] ) ) { // Year unknown: always last.
		$unknown = $by[0];
		unset( $by[0] );
		$by[0] = $unknown;
	}
	return $by;
}

/**
 * Name as shown: First "Goes by" Middle Last Suffix (goes-by only when different).
 *
 * @param array $e Row.
 * @return string
 */
function trp_eagles_nest_name( $e ) {
	$goes = trim( (string) $e['goes_by'] );
	$nick = '' !== $goes && trp_eagle_key( $goes ) !== trp_eagle_key( $e['first_name'] ) && trp_eagle_key( $goes ) !== trp_eagle_key( $e['middle_name'] ) ? '“' . $goes . '”' : '';
	return trim( preg_replace( '/\s+/', ' ', implode( ' ', array( $e['first_name'], $nick, $e['middle_name'], $e['last_name'], $e['suffix'] ) ) ) );
}

/**
 * [trp_eagles]
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function trp_eagles_shortcode( $atts ) {
	$atts   = shortcode_atts(
		array(
			'order'  => 'desc',
			'photos' => 'yes',
		),
		$atts,
		'trp_eagles'
	);
	$order  = 'asc' === strtolower( $atts['order'] ) ? 'asc' : 'desc';
	$photos = ! in_array( strtolower( (string) $atts['photos'] ), array( 'no', '0', 'false' ), true );
	$by     = trp_eagles_nest_data( $order );
	wp_enqueue_style( 'trp-eagles', TRP_EAGLES_URL . 'assets/eagles.css', array(), TRP_VERSION );

	$total = 0;
	foreach ( $by as $list ) {
		$total += count( $list );
	}
	if ( ! $total ) {
		return '<p class="trp-nest-empty">' . esc_html__( 'No Eagle Scouts recorded yet.', 'troop_press' ) . '</p>';
	}
	$home  = trp_eagle_key( trp_eagle_default_unit() );
	$years = array_filter( array_keys( $by ) );
	ob_start();
	?>
	<div class="trp-nest<?php echo $photos ? ' has-photos' : ''; ?>">
		<p class="trp-nest-total">
			<?php
			echo esc_html(
				$years
					/* translators: 1: number of Eagles, 2: first year */
					? sprintf( _n( '%1$s Eagle Scout since %2$d', '%1$s Eagle Scouts since %2$d', $total, 'troop_press' ), number_format_i18n( $total ), min( $years ) )
					/* translators: %s: number of Eagles */
					: sprintf( _n( '%s Eagle Scout', '%s Eagle Scouts', $total, 'troop_press' ), number_format_i18n( $total ) )
			);
			?>
		</p>
		<nav class="trp-nest-jump" aria-label="<?php esc_attr_e( 'Jump to a decade', 'troop_press' ); ?>">
			<?php
			$decades = array();
			foreach ( $years as $y ) {
				$decades[ (int) floor( $y / 10 ) * 10 ] = $y;
			}
			foreach ( $decades as $dec => $y ) {
				echo '<a href="#trp-nest-' . (int) $y . '">' . esc_html( $dec . 's' ) . '</a> ';
			}
			?>
		</nav>
		<?php foreach ( $by as $year => $list ) : ?>
			<section class="trp-nest-year" id="trp-nest-<?php echo (int) $year; ?>">
				<h3>
					<?php echo esc_html( $year ? $year : __( 'Year unknown', 'troop_press' ) ); ?>
					<span class="trp-nest-count"><?php echo esc_html( number_format_i18n( count( $list ) ) ); ?></span>
				</h3>
				<ul>
					<?php
					foreach ( $list as $e ) :
						$photo = $photos ? trp_eagle_photo( $e, 'medium' ) : '';
						$unit  = $e['unit'] && trp_eagle_key( $e['unit'] ) !== $home ? trim( $e['unit'], '? ' ) : '';
						?>
						<li class="trp-nest-eagle">
							<?php if ( $photos ) : ?>
								<span class="trp-nest-photo">
									<?php if ( $photo ) : ?>
										<img src="<?php echo esc_url( $photo ); ?>" alt="<?php echo esc_attr( trp_eagles_nest_name( $e ) ); ?>" loading="lazy">
									<?php endif; ?>
								</span>
							<?php endif; ?>
							<span class="trp-nest-text">
								<span class="trp-nest-name"><?php echo esc_html( trp_eagles_nest_name( $e ) ); ?>
									<?php if ( $e['deceased'] ) : ?>
										<?php /* translators: %s: year or date */ ?>
										<span class="trp-nest-dec" title="<?php echo esc_attr( sprintf( __( 'Deceased %s', 'troop_press' ), $e['deceased'] ) ); ?>">†</span>
									<?php endif; ?>
								</span>
								<span class="trp-nest-meta">
									<?php
									echo esc_html(
										implode(
											' · ',
											array_filter(
												array(
													$e['eagle_bor'] ? date_i18n( 'F j, Y', strtotime( $e['eagle_bor'] ) ) : '',
													$unit,
												)
											)
										)
									);
									?>
								</span>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'trp_eagles', 'trp_eagles_shortcode' );
