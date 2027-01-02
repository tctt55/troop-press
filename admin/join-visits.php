<?php
/**
 * TroopPress > Join Page > Visits (0.4.61): counts from includes/join-stats.php.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/** The published page with [trp_join], for the link builder ('' if none). */
function trp_join_visits_page_url() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND post_content LIKE '%[trp_join%' ORDER BY post_type = 'page' DESC, ID LIMIT 1" );
	return $id ? (string) get_permalink( $id ) : '';
}

/**
 * "12%" (or '–' when there is nothing to divide by).
 *
 * @param int $part  Part.
 * @param int $whole Whole.
 * @return string
 */
function trp_join_visits_rate( $part, $whole ) {
	return $whole > 0 ? round( 100 * $part / $whole ) . '%' : '–';
}

function trp_join_render_visits() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	$range  = isset( $_GET['range'] ) && in_array( $_GET['range'], array( '30', '90', '365', 'all' ), true ) ? sanitize_key( $_GET['range'] ) : '30';
	// phpcs:enable
	$today  = current_time( 'Y-m-d' );
	$from   = 'all' === $range ? '' : gmdate( 'Y-m-d', strtotime( $today . ' -' . ( (int) $range - 1 ) . ' days' ) );
	$tot    = trp_join_stats_totals( $from )[0] ?? array( 'views' => 0, 'visitors' => 0, 'plans' => 0, 'emails' => 0 );
	$first  = (string) $GLOBALS['wpdb']->get_var( 'SELECT MIN(day) FROM ' . trp_join_stats_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$url    = admin_url( 'admin.php?page=' . TRP_JOIN_PAGE . '&tab=visits' );
	$labels = array(
		'30'  => __( 'Last 30 days', 'troop_press' ),
		'90'  => __( 'Last 90 days', 'troop_press' ),
		'365' => __( 'Last 12 months', 'troop_press' ),
		'all' => __( 'All time', 'troop_press' ),
	);
	?>
	<style>
		.trp-jv-range{margin:14px 0}
		.trp-jv-range a{display:inline-block;margin-right:4px;padding:4px 12px;border:1px solid #c3c4c7;border-radius:999px;background:#fff;text-decoration:none}
		.trp-jv-range a.is-on{background:#2271b1;border-color:#2271b1;color:#fff}
		.trp-jv-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px;max-width:1100px;margin:0 0 20px}
		.trp-jv-card{padding:14px 16px;border:1px solid #dcdcde;border-radius:8px;background:#fff}
		.trp-jv-num{font-size:28px;font-weight:700;line-height:1.1}
		.trp-jv-lbl{margin-top:2px;color:#50575e}
		.trp-jv-sub{margin-top:6px;color:#2271b1;font-size:12px}
		.trp-jv-chart{display:flex;align-items:flex-end;gap:3px;max-width:1100px;height:160px;padding:10px 12px 0;border:1px solid #dcdcde;border-radius:8px;background:#fff}
		.trp-jv-day{flex:1;display:flex;flex-direction:column;justify-content:flex-end;height:100%;position:relative}
		.trp-jv-bar{background:#9ec2e6;border-radius:3px 3px 0 0;min-height:1px}
		.trp-jv-bar.is-plan{position:absolute;left:25%;right:25%;bottom:0;background:#2271b1}
		.trp-jv-axis{display:flex;justify-content:space-between;max-width:1100px;padding:4px 12px 0;color:#646970;font-size:12px}
		.trp-jv-key{margin:6px 0 20px;color:#50575e;font-size:12px}
		.trp-jv-key i{display:inline-block;width:10px;height:10px;margin:0 4px 0 10px;border-radius:2px;vertical-align:-1px}
		.trp-jv-wrap{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:20px;max-width:1100px}
		@media (max-width:960px){.trp-jv-wrap{grid-template-columns:minmax(0,1fr)}}
		.trp-jv-wrap table td.num,.trp-jv-wrap table th.num{text-align:right}
		.trp-jv-tag{display:inline-block;padding:0 7px;border-radius:3px;background:#f0f6fc;color:#2271b1;font-size:12px}
		.trp-jv-build{max-width:1100px;margin-top:20px;padding:14px 16px;border:1px solid #dcdcde;border-radius:8px;background:#fff}
		.trp-jv-build code{user-select:all}
	</style>
	<p style="max-width:860px"><?php esc_html_e( 'How many families open the Join page and how far they get. Counts only: no names, emails or IP addresses are kept. You and others who can see this page are not counted.', 'troop_press' ); ?></p>
	<div class="trp-jv-range">
		<?php foreach ( $labels as $k => $l ) : ?>
			<a href="<?php echo esc_url( $url . '&range=' . $k ); ?>" class="<?php echo $k === $range ? 'is-on' : ''; ?>"><?php echo esc_html( $l ); ?></a>
		<?php endforeach; ?>
	</div>
	<?php if ( '' === $first ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'No visits counted yet. Counting starts with this version; check back after families have visited the Join page.', 'troop_press' ); ?></p></div>
	<?php endif; ?>

	<div class="trp-jv-cards">
		<div class="trp-jv-card"><div class="trp-jv-num"><?php echo esc_html( number_format_i18n( $tot['visitors'] ) ); ?></div><div class="trp-jv-lbl"><?php esc_html_e( 'Visitors', 'troop_press' ); ?></div><div class="trp-jv-sub">
			<?php
			/* translators: %s: number of page views */
			echo esc_html( sprintf( __( '%s page views', 'troop_press' ), number_format_i18n( $tot['views'] ) ) );
			?>
		</div></div>
		<div class="trp-jv-card"><div class="trp-jv-num"><?php echo esc_html( number_format_i18n( $tot['plans'] ) ); ?></div><div class="trp-jv-lbl"><?php esc_html_e( 'Saw a plan', 'troop_press' ); ?></div><div class="trp-jv-sub">
			<?php
			/* translators: %s: percent */
			echo esc_html( sprintf( __( '%s of visitors', 'troop_press' ), trp_join_visits_rate( $tot['plans'], $tot['visitors'] ) ) );
			?>
		</div></div>
		<div class="trp-jv-card"><div class="trp-jv-num"><?php echo esc_html( number_format_i18n( $tot['emails'] ) ); ?></div><div class="trp-jv-lbl"><?php esc_html_e( 'Emailed their plan', 'troop_press' ); ?></div><div class="trp-jv-sub">
			<?php
			/* translators: %s: percent */
			echo esc_html( sprintf( __( '%s of those who saw a plan', 'troop_press' ), trp_join_visits_rate( $tot['emails'], $tot['plans'] ) ) );
			?>
		</div></div>
	</div>

	<?php
	// Daily bars: the last 30 days, or the chosen range up to 90 days.
	$days  = 'all' === $range || (int) $range > 90 ? 30 : (int) $range;
	$start = gmdate( 'Y-m-d', strtotime( $today . ' -' . ( $days - 1 ) . ' days' ) );
	$by    = array();
	foreach ( trp_join_stats_totals( $start, 'day' ) as $r ) {
		$by[ $r['k'] ] = $r;
	}
	$max = 1;
	foreach ( $by as $r ) {
		$max = max( $max, $r['visitors'] );
	}
	?>
	<h2>
		<?php
		/* translators: %d: number of days */
		echo esc_html( sprintf( __( 'Each day (last %d days)', 'troop_press' ), $days ) );
		?>
	</h2>
	<div class="trp-jv-chart" role="img" aria-label="<?php esc_attr_e( 'Visitors and plans each day', 'troop_press' ); ?>">
		<?php
		for ( $i = 0; $i < $days; $i++ ) :
			$d = gmdate( 'Y-m-d', strtotime( $start . ' +' . $i . ' days' ) );
			$r = $by[ $d ] ?? array( 'visitors' => 0, 'plans' => 0, 'emails' => 0, 'views' => 0 );
			/* translators: 1: date, 2: visitors, 3: plans, 4: emails */
			$tip = sprintf( __( '%1$s: %2$d visitors, %3$d saw a plan, %4$d emailed', 'troop_press' ), mysql2date( get_option( 'date_format' ), $d ), $r['visitors'], $r['plans'], $r['emails'] );
			?>
			<div class="trp-jv-day" title="<?php echo esc_attr( $tip ); ?>">
				<div class="trp-jv-bar" style="height:<?php echo esc_attr( round( 100 * $r['visitors'] / $max, 1 ) ); ?>%"></div>
				<?php if ( $r['plans'] ) : ?><div class="trp-jv-bar is-plan" style="height:<?php echo esc_attr( round( 100 * min( $r['plans'], $max ) / $max, 1 ) ); ?>%"></div><?php endif; ?>
			</div>
		<?php endfor; ?>
	</div>
	<div class="trp-jv-axis"><span><?php echo esc_html( mysql2date( 'M j', $start ) ); ?></span><span><?php echo esc_html( mysql2date( 'M j', $today ) ); ?></span></div>
	<div class="trp-jv-key">
		<i style="background:#9ec2e6"></i><?php esc_html_e( 'Visitors', 'troop_press' ); ?>
		<i style="background:#2271b1"></i><?php esc_html_e( 'Saw a plan', 'troop_press' ); ?>
		<?php
		/* translators: %d: most visitors in one day */
		echo ' · ' . esc_html( sprintf( __( 'Tallest bar: %d visitors', 'troop_press' ), $max ) );
		?>
	</div>

	<div class="trp-jv-wrap">
		<div>
			<h2><?php esc_html_e( 'Where they came from', 'troop_press' ); ?> <span style="font-weight:400;color:#646970;font-size:13px">(<?php echo esc_html( $labels[ $range ] ); ?>)</span></h2>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Source', 'troop_press' ); ?></th>
					<th class="num"><?php esc_html_e( 'Visitors', 'troop_press' ); ?></th>
					<th class="num"><?php esc_html_e( 'Saw a plan', 'troop_press' ); ?></th>
					<th class="num"><?php esc_html_e( 'Emailed', 'troop_press' ); ?></th>
				</tr></thead>
				<tbody>
				<?php $src = trp_join_stats_totals( $from, 'source' ); ?>
				<?php if ( ! $src ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'Nothing yet.', 'troop_press' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $src as $r ) : ?>
					<tr>
						<td>
							<?php if ( 'tag' === $r['kind'] ) : ?>
								<span class="trp-jv-tag">?src=</span> <strong><?php echo esc_html( $r['source'] ); ?></strong>
							<?php else : ?>
								<?php echo esc_html( trp_join_stats_source_label( $r['kind'], $r['source'] ) ); ?>
							<?php endif; ?>
						</td>
						<td class="num"><?php echo esc_html( number_format_i18n( $r['visitors'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $r['plans'] ) ); ?> <span style="color:#646970">(<?php echo esc_html( trp_join_visits_rate( $r['plans'], $r['visitors'] ) ); ?>)</span></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $r['emails'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<div>
			<h2><?php esc_html_e( 'By month', 'troop_press' ); ?></h2>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Month', 'troop_press' ); ?></th>
					<th class="num"><?php esc_html_e( 'Visitors', 'troop_press' ); ?></th>
					<th class="num"><?php esc_html_e( 'Views', 'troop_press' ); ?></th>
					<th class="num"><?php esc_html_e( 'Saw a plan', 'troop_press' ); ?></th>
					<th class="num"><?php esc_html_e( 'Emailed', 'troop_press' ); ?></th>
				</tr></thead>
				<tbody>
				<?php $months = trp_join_stats_totals( gmdate( 'Y-m-01', strtotime( $today . ' -11 months' ) ), 'month' ); ?>
				<?php if ( ! $months ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'Nothing yet.', 'troop_press' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $months as $r ) : ?>
					<tr>
						<td><?php echo esc_html( mysql2date( 'F Y', $r['k'] . '-01' ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $r['visitors'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $r['views'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $r['plans'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $r['emails'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>

	<?php $page = trp_join_visits_page_url(); ?>
	<div class="trp-jv-build">
		<h2 style="margin-top:0"><?php esc_html_e( 'Tag your links', 'troop_press' ); ?></h2>
		<p><?php esc_html_e( 'Add ?src= and a short word to each link you hand out, so you can see which one brought families in: a QR code on a flyer, an email to a Cub Scout pack, a Facebook post. Letters, numbers, - and _ only.', 'troop_press' ); ?></p>
		<?php if ( '' !== $page ) : ?>
			<p>
				<label for="trp-jv-tag"><?php esc_html_e( 'Tag', 'troop_press' ); ?></label>
				<input type="text" id="trp-jv-tag" value="flyer" style="width:12em" oninput="var v=this.value.toLowerCase().replace(/[^a-z0-9_-]/g,'').slice(0,40);document.getElementById('trp-jv-url').textContent=this.dataset.base+(v?(this.dataset.base.indexOf('?')>-1?'&':'?')+'src='+v:'');" data-base="<?php echo esc_attr( $page ); ?>">
				&nbsp;<code id="trp-jv-url"><?php echo esc_html( add_query_arg( 'src', 'flyer', $page ) ); ?></code>
				<button type="button" class="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('trp-jv-url').textContent);this.textContent='<?php echo esc_js( __( 'Copied', 'troop_press' ) ); ?>';"><?php esc_html_e( 'Copy', 'troop_press' ); ?></button>
			</p>
		<?php else : ?>
			<p><?php esc_html_e( 'Example: https://your-site/join/?src=flyer', 'troop_press' ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Ideas: flyer, pack55, pack55-email, facebook-post, school-fair, beascout. A visit keeps its tag while they look around, so a plan they view or email later counts for it too.', 'troop_press' ); ?></p>
	</div>
	<?php
}
