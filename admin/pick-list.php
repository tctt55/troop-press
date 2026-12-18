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
		// 'trp-' . key( trp_admin_entities() ),
		'', // Not in the menu: reached from POR > Reports.
		__( 'SPL Pick List', 'troop_press' ),
		__( 'Pick List', 'troop_press' ),
		// trp_admin_capability(), (permissions by position, 1.24.0)
		trp_cap( 'por' ),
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
		// $group = trp_admin_group_of( 'pick-list' );
		$group = trp_admin_group_of( 'por-reports' );
		if ( $group ) {
			$submenu_file = 'trp-' . $group['keys'][0]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_pick_parent_file', 20 );

function trp_pick_render_page() {
	global $wpdb;
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'view' ) ) {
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
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ap.*, r.first_name, r.last_name, r.goes_by, r.dob, pt.name AS patrol_name FROM {$apps} ap LEFT JOIN {$roster} r ON r.id = ap.roster_id LEFT JOIN {$patrols} pt ON pt.id = ap.patrol_id WHERE ap.term_start = %s AND ap.status = 'pick_list' ORDER BY " . trp_name_order_sql( 'r' ), $term ), ARRAY_A );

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
		<?php // trp_admin_render_group_tabs( 'pick-list' ); ?>
		<?php trp_admin_render_group_tabs( 'por-reports' ); // Now one of the POR reports. ?>
		<?php trp_porr_subnav( 'pick_list' ); ?>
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
					<?php /* Was: Scout | Patrol | Rank | Requirements | Also on the pick list for */ ?>
					<thead><tr>
						<th style="width:20%"><?php esc_html_e( 'Scout', 'troop_press' ); ?></th>
						<th style="width:40%"><?php esc_html_e( 'Summary', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Requirements', 'troop_press' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $list as $app ) : ?>
						<?php
						$name  = null !== $app['last_name'] ? trim( ( $app['goes_by'] ? $app['goes_by'] : $app['first_name'] ) . ' ' . $app['last_name'] ) : $app['name_entered'];
						$who   = $app['roster_id'] ? 'r' . $app['roster_id'] : 'n' . $app['name_entered'];
						// $also = array_diff( $per_person[ $who ], array( (int) $position_id ) ); // "Also on the pick list for", removed.
						$url   = trp_admin_url( 'applications', array( 'action' => 'edit', 'id' => (int) $app['id'] ) );
						?>
						<tr>
							<td><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?></a></td>
							<?php /* Removed: Patrol and Rank columns (rank is in the summary). */ ?>
							<td><?php echo trp_pick_summary_html( $app ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
							<?php /* Was: <td>trp_app_render_check_cell( $app )</td> (one summary badge). */ ?>
							<td><?php echo trp_pick_checks_html( $app ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
							<?php /* Removed: <td>$also – Also on the pick list for</td> */ ?>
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
		.trp-pick-summary{display:grid;grid-template-columns:max-content 1fr;gap:2px 10px;margin:0}
		.trp-pick-summary dt{color:#646970}
		.trp-pick-summary dd{margin:0}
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
 * The applicant at a glance: rank, age, previous positions, training.
 * Rank and positions use the scout's records first, then what they reported.
 *
 * @param array $app Application row (with r.dob).
 * @return string HTML.
 */
function trp_pick_summary_html( $app ) {
	global $wpdb;
	$ranks = trp_ranks( true );
	$rid   = (int) $app['roster_id'];
	$rep   = __( 'reported', 'troop_press' );

	// Rank.
	$record = $rid ? trp_rank_on_record( $rid ) : null;
	if ( $record ) {
		$rank = $ranks[ $record['rank'] ] ?? '#' . $record['rank'];
	} elseif ( null !== $app['scout_rank'] && '' !== (string) $app['scout_rank'] ) {
		$rank = ( $ranks[ (int) $app['scout_rank'] ] ?? '#' . $app['scout_rank'] ) . ' (' . $rep . ')';
	} else {
		$rank = '—';
	}

	// Age today.
	$months = ! empty( $app['dob'] ) ? trp_el_age_months( $app['dob'], current_time( 'Y-m-d' ) ) : null;
	$age    = null === $months ? '—' : (string) intdiv( $months, 12 );

	// Previous positions: Assignments before this term, then any the scout
	// reported that are not on record.
	$prior = array();
	$held  = array();
	if ( $rid ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.position_id, a.term_start, p.parent_id FROM {$wpdb->prefix}trp_assignments a LEFT JOIN {$wpdb->prefix}trp_positions p ON p.id = a.position_id WHERE a.roster_id = %d AND a.term_start < %s ORDER BY a.term_start DESC", $rid, $app['term_start'] ), ARRAY_A );
		foreach ( $rows as $row ) {
			$prior[] = trp_app_position_title( $row['position_id'] ) . ' (' . trp_term_label( $row['term_start'] ) . ')';
			$held[]  = (int) $row['position_id'];
			if ( $row['parent_id'] ) {
				$held[] = (int) $row['parent_id'];
			}
		}
	}
	foreach ( array_map( 'intval', trp_csv_list( $app['prior_positions'] ) ) as $pid ) {
		if ( ! in_array( $pid, $held, true ) ) {
			$prior[] = trp_app_position_title( $pid ) . ' (' . $rep . ')';
		}
	}

	// Training (as reported).
	$train = array_intersect_key( trp_trainings(), array_flip( trp_csv_list( $app['training'] ) ) );

	$items = array(
		__( 'Rank', 'troop_press' )               => $rank,
		__( 'Age', 'troop_press' )                => $age,
		__( 'Previous positions', 'troop_press' ) => $prior ? implode( ', ', $prior ) : __( 'None', 'troop_press' ),
		__( 'Training', 'troop_press' )           => $train ? implode( ', ', $train ) : __( 'None', 'troop_press' ),
	);
	$html = '<dl class="trp-pick-summary">';
	foreach ( $items as $label => $value ) {
		$html .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
	}
	return $html . '</dl>';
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
