<?php
/**
 * Eagles' Nest: [trp_eagles] lists every Eagle Scout on record, by year,
 * from the same table as the Eagle Tracker (includes/eagles.php).
 *
 * Public: names, Eagle date, unit, photo and (if recorded) deceased only.
 * Nothing else from the tracker (dates of birth, emails, notes) is shown.
 * Eagle privacy (tracker, 0.4.23): first name and last initial, no photo.
 * With no photo, the picture from Settings > Eagle Tracker is shown.
 * A search box at the top filters by name or year.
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
	wp_enqueue_script( 'trp-eagles', TRP_EAGLES_URL . 'assets/eagles.js', array(), TRP_VERSION, true ); // The name search (0.4.23).
	$fallback = $photos ? trp_eagle_default_photo( 'medium' ) : '';
	// TroopPress admins: each name links to its Eagle Tracker record (0.4.23).
	$admin    = is_user_logged_in() && current_user_can( trp_admin_capability() );
	// Troop history (0.4.24): a link by Eagles who have items the visitor may see.
	$hpage    = function_exists( 'trp_history_page_url' ) && trp_history_can_view() ? trp_history_page_url() : '';
	$hcount   = $hpage ? trp_history_people_counts( trp_history_can_view_restricted() ) : array();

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
		<div class="trp-nest-search" role="search">
			<label class="screen-reader-text" for="trp-nest-q"><?php esc_html_e( 'Search Eagle Scouts by name', 'troop_press' ); ?></label>
			<input type="search" id="trp-nest-q" class="trp-nest-q" placeholder="<?php esc_attr_e( 'Search by name or year…', 'troop_press' ); ?>" autocomplete="off">
			<span class="trp-nest-found" aria-live="polite"></span>
		</div>
		<p class="trp-nest-none" hidden><?php esc_html_e( 'No Eagle Scouts match that search.', 'troop_press' ); ?></p>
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
						// $photo = $photos ? trp_eagle_photo( $e, 'medium' ) : '';
						// Eagle privacy (0.4.23): first name and last initial, no photo. Nothing more is sent to the page.
						$private = ! empty( $e['nest_private'] );
						$name    = $private ? trp_eagles_private_name( $e ) : trp_eagles_nest_name( $e );
						$photo   = $photos && ! $private ? trp_eagle_photo( $e, 'medium' ) : '';
						$generic = $photos && '' === $photo ? $fallback : '';
						$unit    = $e['unit'] && trp_eagle_key( $e['unit'] ) !== $home ? trim( $e['unit'], '? ' ) : '';
						$find    = strtolower( remove_accents( $name . ' ' . ( $private ? '' : (string) $e['goes_by'] ) . ' ' . ( $year ? $year : '' ) ) );
						?>
						<li class="trp-nest-eagle" data-find="<?php echo esc_attr( $find ); ?>">
							<?php if ( $photos ) : ?>
								<span class="trp-nest-photo">
									<?php if ( $photo ) : ?>
										<?php // <img src="<?php echo esc_url( $photo ); ? >" alt="<?php echo esc_attr( $name ); ? >" loading="lazy"> ?>
										<?php // Click for a larger copy (0.4.23); without script the link opens it. ?>
										<a class="trp-nest-zoom" href="<?php echo esc_url( trp_eagle_photo( $e, 'large' ) ); ?>" data-caption="<?php echo esc_attr( $name . ( $year ? ' · ' . $year : '' ) ); ?>" aria-label="<?php /* translators: %s: name */ echo esc_attr( sprintf( __( 'Larger photo of %s', 'troop_press' ), $name ) ); ?>"><img src="<?php echo esc_url( $photo ); ?>" alt="<?php echo esc_attr( $name ); ?>" loading="lazy"></a>
									<?php elseif ( $generic ) : ?>
										<img src="<?php echo esc_url( $generic ); ?>" alt="" class="is-generic" loading="lazy">
									<?php endif; ?>
								</span>
							<?php endif; ?>
							<span class="trp-nest-text">
								<?php /* <span class="trp-nest-name"><?php echo esc_html( $name ); ?> */ ?>
								<span class="trp-nest-name">
									<?php if ( $admin ) : ?>
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-eagle-tracker&action=edit&id=' . (int) $e['id'] ) ); ?>" title="<?php esc_attr_e( 'Open in the Eagle Tracker', 'troop_press' ); ?>"><?php echo esc_html( $name ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $name ); ?>
									<?php endif; ?>
									<?php
									$rid = (int) $e['roster_id'];
									if ( $rid && ! empty( $hcount[ $rid ] ) && ( ! $private || is_user_logged_in() ) ) :
										/* translators: 1: name, 2: number of items */
										$htip = sprintf( _n( 'History: %2$d item about %1$s', 'History: %2$d items about %1$s', $hcount[ $rid ], 'troop_press' ), $name, $hcount[ $rid ] );
										?>
										<a class="trp-nest-hist" href="<?php echo esc_url( add_query_arg( 'person', $rid, $hpage ) ); ?>" title="<?php echo esc_attr( $htip ); ?>" aria-label="<?php echo esc_attr( $htip ); ?>"><svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M4 2h9l3 3v13H4V2zm2 4v1.5h8V6H6zm0 3v1.5h8V9H6zm0 3v1.5h5V12H6z"/></svg></a>
									<?php endif; ?>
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
