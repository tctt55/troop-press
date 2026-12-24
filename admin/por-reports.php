<?php
/**
 * POR > Reports. Each report is one entry in trp_por_reports().
 *
 *   needs_por  Scouts working toward Star, Life or Eagle whose position time
 *              since their current rank will still be short at the end of
 *              this term (counting their current positions to the term's
 *              end), and who have no position yet for next term.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TRP_PORR_SLUG = 'trp-por-reports';

function trp_porr_tab( $tabs ) {
	$tabs['por-reports'] = __( 'Reports', 'troop_press' );
	return $tabs;
}
add_filter( 'trp_admin_extra_tabs', 'trp_porr_tab' );

function trp_porr_menu() {
	$hook = add_submenu_page(
		'trp-' . key( trp_admin_entities() ),
		__( 'POR Reports', 'troop_press' ),
		__( 'Reports', 'troop_press' ),
		// trp_admin_capability(), (permissions by position, 1.24.0)
		trp_cap( 'por' ),
		TRP_PORR_SLUG,
		'trp_porr_render_page'
	);
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'POR Reports', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_porr_menu', 20 );

/** Keep the POR menu item highlighted. */
function trp_porr_parent_file( $parent_file ) {
	global $submenu_file;
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( TRP_PORR_SLUG === $page ) {
		$group = trp_admin_group_of( 'por-reports' );
		if ( $group ) {
			$submenu_file = 'trp-' . $group['keys'][0]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_porr_parent_file', 20 );

/**
 * The reports.
 *
 * @return array[] key => { label, description, render (callable) }
 */
function trp_por_reports() {
	return apply_filters(
		'trp_por_reports',
		array(
			'needs_por' => array(
				'label'       => __( 'Still needs POR for rank', 'troop_press' ),
				'description' => __( 'Scouts working toward Star, Life or Eagle whose position time will still be short at the end of this term, and who have no position for next term yet.', 'troop_press' ),
				'render'      => 'trp_porr_render_needs_por',
			),
			// Its own page (printable, with a term picker); listed here so it sits under Reports.
			'pick_list' => array(
				'label'       => __( 'SPL Pick List', 'troop_press' ),
				'description' => '',
				'url'         => admin_url( 'admin.php?page=' . TRP_PICK_SLUG ),
			),
		)
	);
}

/**
 * Links between the reports.
 *
 * @param string $current Report key shown.
 */
function trp_porr_subnav( $current ) {
	$reports = trp_por_reports();
	if ( count( $reports ) < 2 ) {
		return;
	}
	$links = array();
	foreach ( $reports as $k => $r ) {
		$url     = ! empty( $r['url'] ) ? $r['url'] : add_query_arg( array( 'page' => TRP_PORR_SLUG, 'report' => $k ), admin_url( 'admin.php' ) );
		$links[] = '<li><a href="' . esc_url( $url ) . '"' . ( $k === $current ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $r['label'] ) . '</a></li>';
	}
	echo '<ul class="subsubsub trp-pick-noprint">' . implode( ' | ', $links ) . '</ul><br class="clear">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
}

/* ----- Data ----- */

/**
 * Months in a youth position between two dates. Time in two positions at
 * once counts once (same as the timeline and Eagle Tracker).
 *
 * @param array[] $spans Each { start, end } (Y-m-d).
 * @param string  $from  From.
 * @param string  $to    To.
 * @return float
 */
function trp_porr_months( $spans, $from, $to ) {
	$cut = array();
	foreach ( $spans as $sp ) {
		$a = max( $sp[0], $from );
		$b = min( $sp[1], $to );
		if ( $b > $a ) {
			$cut[] = array( $a, $b );
		}
	}
	sort( $cut );
	$m   = 0;
	$cur = null;
	foreach ( $cut as $sp ) {
		if ( $cur && $sp[0] <= $cur[1] ) {
			$cur[1] = max( $cur[1], $sp[1] );
			continue;
		}
		$m  += $cur ? trp_timeline_months( $cur[0], $cur[1] ) : 0;
		$cur = $sp;
	}
	return $m + ( $cur ? trp_timeline_months( $cur[0], $cur[1] ) : 0 );
}

/**
 * Every active scout working toward a rank that needs position time.
 *
 * @return array[] One row per scout: name fields, rank, next, need, now,
 *                 by_end, current (titles), next_term (titles), status.
 *                 status: met | on_track | next_term | short.
 */
function trp_porr_needs_por_data() {
	global $wpdb;
	$P       = $wpdb->prefix;
	$rules   = trp_timeline_rank_rules();
	$ranks   = trp_ranks();
	$today   = current_time( 'Y-m-d' );
	$current = trp_term_current();
	$next    = trp_term_shift( $current, 1 );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$people = $wpdb->get_results(
		"SELECT r.id, r.bsa_id, r.first_name, r.last_name, r.goes_by FROM {$P}trp_roster r
		WHERE r.status = 'active' AND r.member_type = 'youth' AND r.bsa_id IS NOT NULL
		ORDER BY " . trp_name_order_sql( 'r' ),
		ARRAY_A
	);
	if ( ! $people ) {
		return array();
	}
	$bsa  = array_filter( array_map( 'intval', wp_list_pluck( $people, 'bsa_id' ) ) );
	$top  = array();
	if ( $bsa ) {
		foreach ( $wpdb->get_results( 'SELECT bsa_id, rank_level, rank_date FROM ' . $P . 'trp_scout_ranks WHERE rank_level > 0 AND bsa_id IN (' . implode( ',', $bsa ) . ') ORDER BY rank_level', ARRAY_A ) as $r ) {
			$top[ (int) $r['bsa_id'] ] = array( (int) $r['rank_level'], $r['rank_date'] ); // Highest wins (ordered).
		}
	}
	$ids   = array_map( 'intval', wp_list_pluck( $people, 'id' ) );
	$spans = array();
	$now_t = array();
	$nxt_t = array();
	foreach ( $wpdb->get_results(
		"SELECT a.roster_id, a.position_id, a.term_start, a.start_date, a.end_date, COALESCE(pos.title, '') AS title, p.name AS patrol
		FROM {$P}trp_assignments a
		LEFT JOIN {$P}trp_positions pos ON pos.id = a.position_id
		LEFT JOIN {$P}trp_positions pp ON pp.id = pos.parent_id
		LEFT JOIN {$P}trp_patrols p ON p.id = a.patrol_id
		WHERE a.roster_id IN (" . implode( ',', $ids ) . ") AND ( COALESCE(pp.category, pos.category) IS NULL OR COALESCE(pp.category, pos.category) <> 'adult' )",
		ARRAY_A
	) as $a ) {
		$rid   = (int) $a['roster_id'];
		// $start = $a['start_date'] ? $a['start_date'] : $a['term_start'];
		// $end   = $a['end_date'] ? $a['end_date'] : trp_term_for_date( $a['term_start'] )['end'];
		// Positions not limited to terms: an open run counts up to today (includes/ongoing.php).
		$range   = trp_assignment_range( $a );
		$start   = $range['start'];
		$ongoing = trp_position_is_ongoing( $a['position_id'] );
		$end     = '' !== $range['end'] ? $range['end'] : $today;
		$title   = $a['title'] . ( $a['patrol'] ? ' – ' . $a['patrol'] : '' );
		// $spans[ $rid ][] = array( $start, $end );
		if ( $start <= $end ) {
			$spans[ $rid ][] = array( $start, trp_timeline_next_day( $end ) ); // The end date is the last day held.
		}
		// if ( $a['term_start'] === $current['start'] && $end >= $today ) {
		if ( ( $ongoing ? $start <= $today : $a['term_start'] === $current['start'] ) && ( '' === $range['end'] || $range['end'] >= $today ) ) {
			$now_t[ $rid ][] = $title;
		}
		// if ( $a['term_start'] === $next['start'] ) {
		if ( $ongoing ? ( $a['term_start'] <= $next['start'] && ( '' === $range['end'] || $range['end'] >= $next['start'] ) ) : $a['term_start'] === $next['start'] ) {
			$nxt_t[ $rid ][] = $title;
		}
	}
	// Applications for next term still being decided (0.4.26).
	$apps = array();
	foreach ( $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, roster_id, position_id, status FROM {$P}trp_applications
			WHERE term_start = %s AND roster_id IN (" . implode( ',', $ids ) . ") AND status NOT IN ('accepted', 'assigned', 'declined', 'withdrawn', 'filled_other')
			ORDER BY created_at",
			$next['start']
		),
		ARRAY_A
	) as $ap ) {
		$apps[ (int) $ap['roster_id'] ][] = $ap;
	}
	// phpcs:enable

	$out = array();
	foreach ( $people as $p ) {
		$b = (int) $p['bsa_id'];
		if ( ! isset( $top[ $b ] ) ) {
			continue;
		}
		list( $level, $since ) = $top[ $b ];
		$goal = $level + 1;
		if ( empty( $rules[ $goal ]['por'] ) || ! $since ) {
			continue; // The next rank needs no position time (or they are Eagle).
		}
		$rid    = (int) $p['id'];
		$need   = (int) $rules[ $goal ]['por'];
		$mine   = isset( $spans[ $rid ] ) ? $spans[ $rid ] : array();
		// $now    = trp_porr_months( $mine, $since, $today );
		// $by_end = trp_porr_months( $mine, $since, $current['end'] );
		// Through today, and through the term's last day.
		$now    = trp_porr_months( $mine, $since, trp_timeline_next_day( $today ) );
		$by_end = trp_porr_months( $mine, $since, trp_timeline_next_day( $current['end'] ) );
		if ( $now >= $need ) {
			$status = 'met';
		} elseif ( $by_end >= $need ) {
			$status = 'on_track';
		} elseif ( ! empty( $nxt_t[ $rid ] ) ) {
			$status = 'next_term';
		} else {
			$status = 'short';
		}
		$out[] = $p + array(
			'rank'      => isset( $ranks[ $level ] ) ? $ranks[ $level ] : '#' . $level,
			'goal'      => isset( $ranks[ $goal ] ) ? $ranks[ $goal ] : '#' . $goal,
			'since'     => $since,
			'need'      => $need,
			'now'       => $now,
			'by_end'    => $by_end,
			'current'   => isset( $now_t[ $rid ] ) ? array_values( array_unique( $now_t[ $rid ] ) ) : array(),
			'next_term' => isset( $nxt_t[ $rid ] ) ? array_values( array_unique( $nxt_t[ $rid ] ) ) : array(),
			'status'    => $status,
			'apps'      => isset( $apps[ $rid ] ) ? $apps[ $rid ] : array(),
		);
	}
	return $out;
}

/* ----- Page ----- */

function trp_porr_render_page() {
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$reports = trp_por_reports();
	$which   = isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$which   = isset( $reports[ $which ] ) && empty( $reports[ $which ]['url'] ) ? $which : key( $reports );
	echo '<div class="wrap">';
	trp_admin_render_group_tabs( 'por-reports' );
	echo '<h1>' . esc_html__( 'POR Reports', 'troop_press' ) . '</h1>';
	trp_porr_subnav( $which );
	echo '<h2>' . esc_html( $reports[ $which ]['label'] ) . '</h2>';
	echo '<p class="description">' . esc_html( $reports[ $which ]['description'] ) . '</p>';
	call_user_func( $reports[ $which ]['render'] );
	echo '</div>';
}

function trp_porr_render_needs_por() {
	$all     = isset( $_GET['all'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$rows    = trp_porr_needs_por_data();
	$current = trp_term_current();
	$next    = trp_term_shift( $current, 1 );
	$labels  = array(
		'short'     => __( 'Needs a position next term', 'troop_press' ),
		'next_term' => __( 'Has a position next term', 'troop_press' ),
		'on_track'  => __( 'Met by the end of this term', 'troop_press' ),
		'met'       => __( 'Met', 'troop_press' ),
	);
	$counts  = array_count_values( wp_list_pluck( $rows, 'status' ) );
	$show    = $all ? $rows : array_filter(
		$rows,
		function ( $r ) {
			return 'short' === $r['status'];
		}
	);
	$url     = add_query_arg( array( 'page' => TRP_PORR_SLUG, 'report' => 'needs_por' ), admin_url( 'admin.php' ) );
	?>
	<p>
		<?php
		/* translators: 1: this term, 2: its last day, 3: next term */
		echo esc_html( sprintf( __( 'This term: %1$s (ends %2$s). Next term: %3$s. Position time counts from the scout\'s current rank, with this term\'s positions counted through the end of the term.', 'troop_press' ), trp_term_label( $current['start'] ), mysql2date( 'M j, Y', $current['end'] ), trp_term_label( $next['start'] ) ) );
		?>
	</p>
	<p>
		<?php foreach ( $labels as $k => $label ) : ?>
			<span class="trp-porr-badge is-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?>: <strong><?php echo isset( $counts[ $k ] ) ? (int) $counts[ $k ] : 0; ?></strong></span>
		<?php endforeach; ?>
		<?php if ( $all ) : ?>
			<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Show only scouts who need a position', 'troop_press' ); ?></a>
		<?php else : ?>
			<a href="<?php echo esc_url( add_query_arg( 'all', 1, $url ) ); ?>"><?php esc_html_e( 'Show everyone working toward Star, Life or Eagle', 'troop_press' ); ?></a>
		<?php endif; ?>
		· <a href="<?php echo esc_url( trp_ab_page_url( array( 'term' => $next['start'] ) ) ); ?>"><?php esc_html_e( 'Assign next term\'s positions (Bulk Assign)', 'troop_press' ); ?></a>
	</p>
	<?php if ( ! $show ) : ?>
		<p><strong><?php echo esc_html( $all ? __( 'Nobody is working toward Star, Life or Eagle right now.', 'troop_press' ) : __( 'Everyone working toward Star, Life or Eagle has enough position time this term or a position next term.', 'troop_press' ) ); ?></strong></p>
		<?php
		trp_porr_styles();
		return;
	endif;
	?>
	<table class="widefat striped trp-porr-table">
		<thead><tr>
			<th><?php esc_html_e( 'Scout', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Working toward', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Rank since', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'POR so far', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'By end of term', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Position this term', 'troop_press' ); ?></th>
			<th><?php esc_html_e( 'Next term', 'troop_press' ); ?></th>
			<?php if ( $all ) : ?>
				<th><?php esc_html_e( 'Status', 'troop_press' ); ?></th>
			<?php endif; ?>
		</tr></thead>
		<tbody>
		<?php foreach ( $show as $r ) : ?>
			<tr>
				<td><a href="<?php echo esc_url( trp_admin_url( 'roster', array( 'action' => 'view', 'id' => (int) $r['id'] ) ) ); ?>"><?php echo esc_html( trim( ( $r['goes_by'] ? $r['goes_by'] : $r['first_name'] ) . ' ' . $r['last_name'] ) ); ?></a></td>
				<td><?php echo esc_html( $r['goal'] ); ?> <span class="trp-porr-muted"><?php /* translators: %s: rank */ echo esc_html( sprintf( __( '(is %s)', 'troop_press' ), $r['rank'] ) ); ?></span></td>
				<td><?php echo esc_html( mysql2date( 'M j, Y', $r['since'] ) ); ?></td>
				<td><?php /* translators: 1: months, 2: months needed */ echo esc_html( sprintf( __( '%1$s of %2$d mo', 'troop_press' ), number_format_i18n( $r['now'], 1 ), $r['need'] ) ); ?></td>
				<td class="<?php echo $r['by_end'] < $r['need'] ? 'trp-porr-short' : ''; ?>">
					<?php
					echo esc_html( number_format_i18n( $r['by_end'], 1 ) );
					if ( $r['by_end'] < $r['need'] ) {
						/* translators: %s: months short */
						echo ' <span class="trp-porr-muted">' . esc_html( sprintf( __( '(%s short)', 'troop_press' ), number_format_i18n( $r['need'] - $r['by_end'], 1 ) ) ) . '</span>';
					}
					?>
				</td>
				<td><?php echo esc_html( $r['current'] ? implode( ', ', $r['current'] ) : '—' ); ?></td>
				<?php /* <td><?php echo esc_html( $r['next_term'] ? implode( ', ', $r['next_term'] ) : '—' ); ?></td> */ ?>
				<td>
					<?php echo esc_html( $r['next_term'] ? implode( ', ', $r['next_term'] ) : ( $r['apps'] ? '' : '—' ) ); ?>
					<?php foreach ( $r['apps'] as $ap ) : ?>
						<?php $can_open = trp_can( 'por', 'view' ); // Applications are part of POR. ?>
						<span class="trp-porr-app">
							<?php
							/* translators: 1: position, 2: application status */
							$txt = sprintf( __( 'Applied: %1$s · %2$s', 'troop_press' ), trp_app_position_title( $ap['position_id'] ), trp_app_status_label( $ap['status'], $ap['position_id'] ) );
							if ( $can_open ) {
								echo '<a href="' . esc_url( admin_url( 'admin.php?page=trp-applications&action=edit&id=' . (int) $ap['id'] ) ) . '">' . esc_html( $txt ) . '</a>';
							} else {
								echo esc_html( $txt );
							}
							?>
						</span>
					<?php endforeach; ?>
				</td>
				<?php if ( $all ) : ?>
					<td><span class="trp-porr-badge is-<?php echo esc_attr( $r['status'] ); ?>"><?php echo esc_html( $labels[ $r['status'] ] ); ?></span></td>
				<?php endif; ?>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	trp_porr_styles();
}

function trp_porr_styles() {
	echo '<style>.trp-porr-table{max-width:1200px}.trp-porr-muted{color:#646970;font-size:12px}.trp-porr-short{color:#b32d2e;font-weight:600}.trp-porr-badge{display:inline-block;padding:2px 8px;border-radius:10px;margin:0 8px 4px 0;font-size:12px;background:#f0f0f1}.trp-porr-badge.is-short{background:#fcf0f1;color:#8a2424}.trp-porr-badge.is-next_term{background:#f0f6fc;color:#0a4b78}.trp-porr-badge.is-on_track,.trp-porr-badge.is-met{background:#edfaef;color:#005c12}.trp-porr-app{display:block;margin-top:2px;font-size:12px}.trp-porr-app a,.trp-porr-app{color:#8a5a00}.trp-porr-app::before{content:"";display:inline-block;width:7px;height:7px;border-radius:50%;background:#dba617;margin-right:5px}</style>';
}
