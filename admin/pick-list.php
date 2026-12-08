<?php
/**
 * POR > Pick List: applications set to "SPL Pick List", by position, for
 * the SPL to choose from (ASPLs and other positions the SPL fills).
 * Printable. Choosing someone = setting their application to Accepted,
 * which creates the assignment.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TRP_PICK_SLUG = 'trp-pick-list';

function trp_pick_tab( $tabs ) {
	$tabs['pick-list'] = __( 'Pick List', 'troop_press' );
	return $tabs;
}
add_filter( 'trp_admin_extra_tabs', 'trp_pick_tab' );

function trp_pick_menu() {
	$hook = add_submenu_page(
		'trp-' . key( trp_admin_entities() ),
		__( 'SPL Pick List', 'troop_press' ),
		__( 'Pick List', 'troop_press' ),
		trp_admin_capability(),
		TRP_PICK_SLUG,
		'trp_pick_render_page'
	);
	add_action( 'load-' . $hook, 'trp_pick_load_page' );
}
add_action( 'admin_menu', 'trp_pick_menu', 20 );

/** Hidden from the menu by the POR group, so give it a browser-tab title. */
function trp_pick_load_page() {
	global $title;
	$title = __( 'SPL Pick List', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
}

/** Keep the POR menu item highlighted. */
function trp_pick_parent_file( $parent_file ) {
	global $submenu_file;
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( TRP_PICK_SLUG === $page ) {
		$group = trp_admin_group_of( 'pick-list' );
		if ( $group ) {
			$submenu_file = 'trp-' . $group['keys'][0]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_pick_parent_file', 20 );

function trp_pick_render_page() {
	global $wpdb;
	if ( ! current_user_can( trp_admin_capability() ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}

	$terms = trp_term_options();
	$term  = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : trp_app_term()['start']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! isset( $terms[ $term ] ) ) {
		$term = trp_app_term()['start'];
	}

	$apps    = $wpdb->prefix . 'trp_applications';
	$roster  = $wpdb->prefix . 'trp_roster';
	$patrols = $wpdb->prefix . 'trp_patrols';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ap.*, r.first_name, r.last_name, r.goes_by, pt.name AS patrol_name FROM {$apps} ap LEFT JOIN {$roster} r ON r.id = ap.roster_id LEFT JOIN {$patrols} pt ON pt.id = ap.patrol_id WHERE ap.term_start = %s AND ap.status = 'pick_list' ORDER BY " . trp_name_order_sql( 'r' ), $term ), ARRAY_A );

	// Still being reviewed, for positions the SPL fills.
	$spl_positions = array_keys(
		array_filter(
			trp_app_all_positions(),
			function ( $p ) {
				return 'spl' === $p['selection_method'];
			}
		)
	);
	$waiting = $spl_positions ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$apps} WHERE term_start = %s AND status IN ('submitted','follow_up','tentative','pending_election') AND position_id IN (" . implode( ',', array_map( 'intval', $spl_positions ) ) . ')', $term ) ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

	// Group by position, in position order; note other positions each scout is listed for.
	$by_position = array();
	$per_person  = array();
	foreach ( $rows as $row ) {
		$by_position[ (int) $row['position_id'] ][] = $row;
		$who                                        = $row['roster_id'] ? 'r' . $row['roster_id'] : 'n' . $row['name_entered'];
		$per_person[ $who ][]                       = (int) $row['position_id'];
	}
	$order       = array_flip( array_keys( trp_app_all_positions() ) );
	uksort(
		$by_position,
		function ( $a, $b ) use ( $order ) {
			return ( isset( $order[ $a ] ) ? $order[ $a ] : PHP_INT_MAX ) <=> ( isset( $order[ $b ] ) ? $order[ $b ] : PHP_INT_MAX );
		}
	);
	$ranks = trp_ranks();
	?>
	<div class="wrap trp-pick">
		<?php trp_admin_render_group_tabs( 'pick-list' ); ?>
		<h1 class="wp-heading-inline">
			<?php
			/* translators: %s: term label */
			echo esc_html( sprintf( __( 'SPL Pick List – %s', 'troop_press' ), trp_term_label( $term ) ) );
			?>
		</h1>
		<button type="button" class="page-title-action trp-pick-noprint" onclick="window.print()"><?php esc_html_e( 'Print', 'troop_press' ); ?></button>
		<hr class="wp-header-end">

		<form method="get" class="trp-pick-noprint" style="margin:8px 0 12px">
			<input type="hidden" name="page" value="<?php echo esc_attr( TRP_PICK_SLUG ); ?>">
			<label for="trp-pick-term"><?php esc_html_e( 'Term', 'troop_press' ); ?></label>
			<select id="trp-pick-term" name="term" onchange="this.form.submit()">
				<?php foreach ( $terms as $start => $label ) : ?>
					<option value="<?php echo esc_attr( $start ); ?>" <?php selected( $start, $term ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</form>

		<p class="trp-pick-noprint description">
			<?php esc_html_e( 'Applications set to "SPL Pick List", for the SPL to choose from. When the SPL picks someone, open their application and set it to Accepted: that creates the assignment.', 'troop_press' ); ?>
			<br><?php esc_html_e( 'Requirements: ✔ met, ✖ required but not met, – preferred but not met, ⚠ note. Rank and prior positions come from the scout\'s records first; training is as reported.', 'troop_press' ); ?>
			<?php if ( $waiting ) : ?>
				<br><strong>
				<?php
				/* translators: %d: number of applications */
				echo esc_html( sprintf( _n( '%d application for these positions is still being reviewed (or waiting on the election).', '%d applications for these positions are still being reviewed (or waiting on the election).', $waiting, 'troop_press' ), $waiting ) );
				?>
				</strong>
			<?php endif; ?>
		</p>

		<?php if ( ! $by_position ) : ?>
			<p><?php esc_html_e( 'Nobody is on the pick list for this term yet.', 'troop_press' ); ?></p>
		<?php endif; ?>

		<?php foreach ( $by_position as $position_id => $list ) : ?>
			<div class="trp-pick-position">
				<h2>
					<?php echo esc_html( trp_app_position_title( $position_id ) ); ?>
					<span class="trp-pick-count">(<?php echo (int) count( $list ); ?>)</span>
				</h2>
				<table class="widefat striped">
					<thead><tr>
						<th style="width:20%"><?php esc_html_e( 'Scout', 'troop_press' ); ?></th>
						<th style="width:12%"><?php esc_html_e( 'Patrol', 'troop_press' ); ?></th>
						<th style="width:10%"><?php esc_html_e( 'Rank', 'troop_press' ); ?></th>
						<th style="width:38%"><?php esc_html_e( 'Requirements', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Also on the pick list for', 'troop_press' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $list as $app ) : ?>
						<?php
						$name  = null !== $app['last_name'] ? trim( ( $app['goes_by'] ? $app['goes_by'] : $app['first_name'] ) . ' ' . $app['last_name'] ) : $app['name_entered'];
						$who   = $app['roster_id'] ? 'r' . $app['roster_id'] : 'n' . $app['name_entered'];
						$also  = array_diff( $per_person[ $who ], array( (int) $position_id ) );
						$url   = trp_admin_url( 'applications', array( 'action' => 'edit', 'id' => (int) $app['id'] ) );
						?>
						<tr>
							<td><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?></a></td>
							<td><?php echo esc_html( $app['patrol_name'] ? $app['patrol_name'] : '—' ); ?></td>
							<td><?php echo esc_html( isset( $ranks[ $app['scout_rank'] ] ) ? $ranks[ $app['scout_rank'] ] : '—' ); ?></td>
							<?php /* Was: <td>trp_app_render_check_cell( $app )</td> (one summary badge). */ ?>
							<td><?php echo trp_pick_checks_html( $app ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
							<td><?php echo esc_html( $also ? implode( ', ', array_map( 'trp_app_position_title', $also ) ) : '—' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endforeach; ?>
	</div>
	<style>
		.trp-pick-position{margin:0 0 24px;max-width:1100px}
		.trp-pick-position h2{margin:16px 0 8px}
		.trp-pick-count{color:#646970;font-weight:400}
		.trp-badge{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;line-height:18px;white-space:nowrap}
		.trp-badge-ok{background:#d1f0d9;color:#0a5c22}.trp-badge-bad{background:#fbe0e0;color:#8a1f1f}.trp-badge-warn{background:#fcf0cf;color:#6b4e00}
		/* Same marks as the review page (admin/applications.php). */
		.trp-pick .trp-checks{margin:0}
		.trp-pick .trp-checks li{margin:0 0 3px;padding-left:18px;position:relative}
		.trp-pick .trp-checks li:before{position:absolute;left:0;font-weight:700}
		.trp-pick .trp-checks .ok:before{content:"✔";color:#0a7a2f}
		.trp-pick .trp-checks .bad:before{content:"✖";color:#b32d2e}
		.trp-pick .trp-checks .warn:before{content:"–";color:#996800}
		.trp-pick .trp-checks .flag:before{content:"⚠";color:#996800}
		.trp-pick .trp-checks .description{font-size:12px}
		@media print{
			.trp-pick .trp-checks li:before{-webkit-print-color-adjust:exact;print-color-adjust:exact}
			#adminmenumain,#wpadminbar,#wpfooter,.nav-tab-wrapper,.trp-pick-noprint,.notice{display:none!important}
			#wpcontent,#wpbody-content{margin:0!important;padding:0!important}
			html.wp-toolbar{padding-top:0!important}
			.trp-pick-position{break-inside:avoid}
			.trp-pick a{color:#000;text-decoration:none}
		}
	</style>
	<?php
}

/**
 * Requirements list with ✔ / ✖ marks, like the review page's check panel
 * (trp_app_review_check_html) without its footnote.
 *
 * @param array $app Application row.
 * @return string HTML.
 */
function trp_pick_checks_html( $app ) {
	$check = trp_app_check( $app );
	if ( ! $check['items'] && ! $check['flags'] ) {
		return '<span class="description">' . esc_html__( 'No requirements set.', 'troop_press' ) . '</span>';
	}
	$html = '<ul class="trp-checks">';
	foreach ( $check['flags'] as $flag ) {
		$html .= '<li class="flag">' . esc_html( $flag ) . '</li>';
	}
	foreach ( $check['items'] as $item ) {
		$class = $item['met'] ? 'ok' : ( 'required' === $item['level'] ? 'bad' : 'warn' );
		$html .= '<li class="' . esc_attr( $class ) . '">' . esc_html( $item['text'] );
		if ( $item['note'] ) {
			$html .= ' <span class="description">(' . esc_html( $item['note'] ) . ')</span>';
		}
		$html .= '</li>';
	}
	return $html . '</ul>';
}
