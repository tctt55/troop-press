<?php
/**
 * Troop dues screens (0.4.54): the Dues page (renewals to match by hand,
 * this year's counts), the Troop dues card on a scout's profile (history,
 * scholarship / paid another way / aging out), and the dues column on the
 * Roster list and the Expiring page. Data: includes/dues.php.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

function trp_dues_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-dues' ) );
}

function trp_dues_menu() {
	$hook = add_submenu_page( '', __( 'Troop Dues', 'troop_press' ), __( 'Troop Dues', 'troop_press' ), trp_cap( 'roster' ), 'trp-dues', 'trp_dues_render_page' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Troop Dues', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_dues_menu', 20 );

/** Keep TroopPress > Roster highlighted. */
function trp_dues_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-dues' === $plugin_page ) {
		$submenu_file = 'trp-roster'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-roster';
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_dues_parent_file' );

/** The Dues button on the Roster list, with how many renewals need matching. */
function trp_dues_roster_button() {
	if ( ! trp_dues_forms() ) {
		return;
	}
	trp_dues_sync(); // New renewals first, so the dues column below is current.
	$n = count( trp_dues_unmatched() );
	printf(
		'<a href="%s" class="page-title-action">%s</a>',
		esc_url( trp_dues_url() ),
		esc_html(
			$n
				/* translators: %d: number of renewals */
				? sprintf( _n( 'Dues (%d to match)', 'Dues (%d to match)', $n, 'troop_press' ), $n )
				: __( 'Dues', 'troop_press' )
		)
	);
}

/* ----- Roster list and Expiring page ----- */

/**
 * The dues cell on the Roster list (youth only). Before renewals open, "Not paid" shows as a dash.
 *
 * @param array $item Roster row.
 * @return string HTML.
 */
function trp_dues_render_cell( $item ) {
	if ( 'youth' !== $item['member_type'] || ! trp_dues_forms() ) {
		return '';
	}
	$year = trp_dues_year_current();
	$st   = trp_dues_status( $item, $year );
	if ( 'none' === $st['state'] && ! trp_dues_season_open( $year ) ) {
		return '—';
	}
	return trp_dues_pill( $st, false );
}

/** Column heading: "2026-27 dues". */
function trp_dues_column_label() {
	return trp_dues_year_label();
}

/* ----- Dues page ----- */

function trp_dues_render_page() {
	global $wpdb;
	if ( ! trp_can( 'roster', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	trp_dues_sync();
	$edit  = trp_can( 'roster', 'edit' );
	$years = (array) $wpdb->get_col( 'SELECT DISTINCT dues_year FROM ' . trp_dues_table() . " WHERE dues_year <> '' ORDER BY dues_year DESC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$years = array_values( array_unique( array_merge( array( trp_dues_year_current() ), $years ) ) );
	rsort( $years );
	$year = isset( $_GET['year'] ) ? sanitize_text_field( wp_unslash( $_GET['year'] ) ) : trp_dues_year_current(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$year = in_array( $year, $years, true ) ? $year : trp_dues_year_current();

	// This year's counts, over active youth.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$youth  = $wpdb->get_results( "SELECT id, first_name, goes_by, last_name, date_joined, dob, member_type FROM {$wpdb->prefix}trp_roster WHERE member_type = 'youth' AND status = 'active'", ARRAY_A );
	$counts = array();
	foreach ( (array) $youth as $p ) {
		$st                     = trp_dues_status( $p, $year );
		$counts[ $st['state'] ] = isset( $counts[ $st['state'] ] ) ? $counts[ $st['state'] ] + 1 : 1;
	}
	$labels = array(
		'paid'    => __( 'Paid', 'troop_press' ),
		'covered' => __( 'New this year', 'troop_press' ),
	) + trp_dues_override_kinds() + array(
		'pending' => __( 'Payment not finished', 'troop_press' ),
		'none'    => __( 'Not paid', 'troop_press' ),
	);

	$todo    = trp_dues_unmatched();
	$ignored = trp_dues_unmatched( true );
	$all     = trp_dues_youth();
	uasort(
		$all,
		function ( $a, $b ) {
			return strcasecmp( $a['last_name'] . ' ' . $a['first_name'], $b['last_name'] . ' ' . $b['first_name'] );
		}
	);
	$name = function ( $p ) {
		return trim( ( $p['goes_by'] ? $p['goes_by'] : $p['first_name'] ) . ' ' . $p['last_name'] ) . ( $p['grad_year'] ? ' (' . $p['grad_year'] . ')' : '' ) . ( 'active' !== $p['status'] ? ' · ' . $p['status'] : '' );
	};
	?>
	<div class="wrap trp-dues">
		<p><a href="<?php echo esc_url( trp_admin_url( 'roster' ) ); ?>"><?php esc_html_e( '← Roster', 'troop_press' ); ?></a>
			· <a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-expiring' ) ); ?>"><?php esc_html_e( 'Expiring Members', 'troop_press' ); ?></a></p>
		<h1><?php esc_html_e( 'Troop Dues', 'troop_press' ); ?></h1>
		<?php trp_admin_render_notices(); ?>
		<?php if ( ! trp_dues_forms() ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php esc_html_e( 'No renewal form is set.', 'troop_press' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-settings#new-scouts' ) ); ?>"><?php esc_html_e( 'Set the renewal form ID in Settings > New Scouts.', 'troop_press' ); ?></a>
			</p></div>
		<?php endif; ?>
		<p class="description" style="max-width:820px">
			<?php esc_html_e( 'Renewals come from the WS Form renewal form. One counts once its WooCommerce order is paid (processing or completed); failed, cancelled and refunded orders are ignored. Dues years run June 1 to May 31, and scouts who joined during the year are covered by their first registration. Mark scholarships, other payments and scouts aging out on the scout\'s roster page.', 'troop_press' ); ?>
		</p>

		<h2>
			<?php echo esc_html( trp_dues_year_label( $year ) ); ?>
			<span class="trp-dues-sub"><?php esc_html_e( '(active scouts)', 'troop_press' ); ?></span>
		</h2>
		<?php if ( count( $years ) > 1 ) : ?>
			<p class="trp-dues-years">
				<?php foreach ( $years as $y ) : ?>
					<?php if ( $y === $year ) : ?>
						<strong><?php echo esc_html( $y ); ?></strong>
					<?php else : ?>
						<a href="<?php echo esc_url( trp_dues_url( array( 'year' => $y ) ) ); ?>"><?php echo esc_html( $y ); ?></a>
					<?php endif; ?>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
		<ul class="trp-dues-counts">
			<?php foreach ( $labels as $k => $label ) : ?>
				<?php if ( ! empty( $counts[ $k ] ) || in_array( $k, array( 'paid', 'none' ), true ) ) : ?>
					<li class="is-<?php echo esc_attr( $k ); ?>"><strong><?php echo (int) ( isset( $counts[ $k ] ) ? $counts[ $k ] : 0 ); ?></strong> <?php echo esc_html( $label ); ?></li>
				<?php endif; ?>
			<?php endforeach; ?>
		</ul>
		<p class="description"><?php esc_html_e( 'A list of who has and hasn\'t paid is coming with the fall renewal dashboard. For now, see the dues column on the Roster and Expiring pages.', 'troop_press' ); ?></p>

		<h2>
			<?php esc_html_e( 'Renewals to match', 'troop_press' ); ?>
			<span class="trp-dues-sub">(<?php echo count( $todo ); ?>)</span>
		</h2>
		<?php if ( ! $todo ) : ?>
			<p class="description"><?php esc_html_e( 'Every paid renewal is matched to a scout.', 'troop_press' ); ?></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Paid (or unfinished) renewals whose typed name didn\'t match exactly one scout. Pick the scout, or Ignore one that isn\'t ours (or is a duplicate).', 'troop_press' ); ?></p>
			<table class="widefat striped trp-dues-table">
				<thead><tr>
					<th><?php esc_html_e( 'Sent', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Name typed', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Grade', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Rate', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Order', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Scout', 'troop_press' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $todo as $t ) : ?>
					<tr>
						<td><?php echo esc_html( $t['date'] ? mysql2date( 'M j, Y', $t['date'] ) : '—' ); ?><br><span class="trp-dues-sub"><?php echo esc_html( $t['dues_year'] ); ?></span></td>
						<td><?php echo esc_html( '' !== $t['name'] ? $t['name'] : '—' ); ?>
							<?php if ( 'unlinked' === $t['matched'] ) : ?>
								<br><span class="trp-dues-sub"><?php esc_html_e( 'Unlinked from a scout', 'troop_press' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $t['grade'] ? $t['grade'] : '—' ); ?></td>
						<td><?php echo esc_html( '' !== $t['type'] ? ( 'eagle' === $t['type'] ? __( 'Eagle', 'troop_press' ) : __( 'Scout', 'troop_press' ) ) : '—' ); ?></td>
						<td><?php echo trp_dues_order_html( $t ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
						<td>
							<?php if ( $edit ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-dues-match">
									<input type="hidden" name="action" value="trp_dues_match">
									<input type="hidden" name="sid" value="<?php echo (int) $t['sid']; ?>">
									<?php wp_nonce_field( 'trp_dues_match' ); ?>
									<select name="rid" class="trp-dues-pick">
										<option value=""><?php esc_html_e( 'Pick the scout…', 'troop_press' ); ?></option>
										<?php foreach ( trp_dues_suggest( $t['name'], $t['grade'], $t['date'] ) as $sid ) : ?>
											<?php if ( isset( $all[ $sid ] ) ) : ?>
												<option value="<?php echo (int) $sid; ?>"><?php echo esc_html( $name( $all[ $sid ] ) ); ?></option>
											<?php endif; ?>
										<?php endforeach; ?>
										<option value="other"><?php esc_html_e( 'Someone else…', 'troop_press' ); ?></option>
									</select>
									<button type="submit" class="button button-primary" name="do" value="match"><?php esc_html_e( 'Match', 'troop_press' ); ?></button>
									<button type="submit" class="button" name="do" value="ignore"><?php esc_html_e( 'Ignore', 'troop_press' ); ?></button>
								</form>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<select id="trp-dues-everyone" hidden>
				<option value=""><?php esc_html_e( 'Pick the scout…', 'troop_press' ); ?></option>
				<?php foreach ( $all as $id => $p ) : ?>
					<option value="<?php echo (int) $id; ?>"><?php echo esc_html( $p['last_name'] . ', ' . ( $p['goes_by'] ? $p['goes_by'] : $p['first_name'] ) . ( $p['grad_year'] ? ' (' . $p['grad_year'] . ')' : '' ) . ( 'active' !== $p['status'] ? ' · ' . $p['status'] : '' ) ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>

		<?php if ( $ignored ) : ?>
			<details class="trp-dues-ignored">
				<summary>
					<?php
					/* translators: %d: number */
					echo esc_html( sprintf( __( 'Ignored renewals (%d)', 'troop_press' ), count( $ignored ) ) );
					?>
				</summary>
				<table class="widefat striped trp-dues-table">
					<tbody>
					<?php foreach ( $ignored as $t ) : ?>
						<tr>
							<td><?php echo esc_html( $t['date'] ? mysql2date( 'M j, Y', $t['date'] ) : '—' ); ?></td>
							<td><?php echo esc_html( '' !== $t['name'] ? $t['name'] : '—' ); ?></td>
							<td><?php echo trp_dues_order_html( $t ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
							<td>
								<?php if ( $edit ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="trp_dues_match">
										<input type="hidden" name="sid" value="<?php echo (int) $t['sid']; ?>">
										<?php wp_nonce_field( 'trp_dues_match' ); ?>
										<button type="submit" class="button button-small" name="do" value="unignore"><?php esc_html_e( 'Back to the list', 'troop_press' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</details>
		<?php endif; ?>
	</div>
	<script>
	( function () {
		var all = document.getElementById( "trp-dues-everyone" );
		document.querySelectorAll( ".trp-dues-pick" ).forEach( function ( sel ) {
			sel.addEventListener( "change", function () {
				if ( "other" === sel.value && all ) {
					sel.innerHTML = all.innerHTML;
					sel.focus();
				}
			} );
		} );
		document.querySelectorAll( ".trp-dues-match" ).forEach( function ( f ) {
			f.addEventListener( "submit", function ( e ) {
				var b = e.submitter, sel = f.querySelector( ".trp-dues-pick" );
				if ( b && "match" === b.value && ( ! sel.value || "other" === sel.value ) ) {
					e.preventDefault();
					sel.focus();
				}
			} );
		} );
	} )();
	</script>
	<style>
	.trp-dues-sub{color:#646970;font-weight:400;font-size:12px}
	.trp-dues-counts{display:flex;flex-wrap:wrap;gap:10px;margin:8px 0;padding:0;list-style:none}
	.trp-dues-counts li{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:6px 12px;margin:0}
	.trp-dues-counts li strong{font-size:18px;margin-right:4px}
	.trp-dues-counts li.is-paid,.trp-dues-counts li.is-covered,.trp-dues-counts li.is-scholarship,.trp-dues-counts li.is-paid_other{border-left:4px solid #1e8a3e}
	.trp-dues-counts li.is-pending{border-left:4px solid #dba617}
	.trp-dues-counts li.is-none{border-left:4px solid #d63638}
	.trp-dues-years a,.trp-dues-years strong{margin-right:10px}
	.trp-dues-table{max-width:1100px;margin-bottom:18px}
	.trp-dues-match{display:flex;gap:6px;flex-wrap:wrap;align-items:center}
	.trp-dues-match select{max-width:280px}
	.trp-dues-ignored{max-width:1100px;margin-top:12px}
	.trp-dues-ignored summary{cursor:pointer;color:#2271b1;margin-bottom:8px}
	</style>
	<?php
}

/**
 * "#17557 · Processing · $117.00", the number linked to the order.
 *
 * @param array $e Renewal with its order.
 * @return string HTML.
 */
function trp_dues_order_html( $e ) {
	if ( empty( $e['order_id'] ) ) {
		return esc_html__( 'No order', 'troop_press' );
	}
	$url  = trp_dues_order_url( $e['order_id'] );
	$num  = '#' . (int) $e['order_id'];
	$html = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $num ) . '</a>' : esc_html( $num );
	$bits = array( function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $e['status'] ) : $e['status'] );
	if ( null !== $e['total'] ) {
		$bits[] = function_exists( 'wc_price' ) ? wp_strip_all_tags( wc_price( $e['total'] ) ) : '$' . number_format( (float) $e['total'], 2 );
	}
	return $html . ' · ' . esc_html( implode( ' · ', $bits ) );
}

/* ----- Saving ----- */

/** Match / Ignore / Back to the list / Not this scout (admin-post: trp_dues_match). */
function trp_dues_handle_match() {
	if ( ! trp_can( 'roster', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_dues_match' );
	$sid  = isset( $_POST['sid'] ) ? absint( $_POST['sid'] ) : 0;
	$rid  = isset( $_POST['rid'] ) ? absint( $_POST['rid'] ) : 0;
	$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
	$back = isset( $_POST['back'] ) ? absint( $_POST['back'] ) : 0;
	$msg  = '';
	$type = 'success';
	if ( 'match' === $do && $sid && $rid && isset( trp_dues_youth()[ $rid ] ) ) {
		trp_dues_set_link( $sid, $rid, 'manual' );
		$p = trp_dues_youth()[ $rid ];
		/* translators: %s: name */
		$msg = sprintf( __( 'Renewal matched to %s.', 'troop_press' ), trim( ( $p['goes_by'] ? $p['goes_by'] : $p['first_name'] ) . ' ' . $p['last_name'] ) );
	} elseif ( 'ignore' === $do && $sid ) {
		trp_dues_set_link( $sid, 0, 'ignored' );
		$msg = __( 'Renewal ignored.', 'troop_press' );
	} elseif ( 'unignore' === $do && $sid ) {
		trp_dues_set_link( $sid, 0, '' );
		$msg = __( 'Renewal is back on the list to match.', 'troop_press' );
	} elseif ( 'unlink' === $do && $sid ) {
		trp_dues_set_link( $sid, 0, 'unlinked' );
		$msg = __( 'Renewal unlinked. Match it to the right scout on the Dues page.', 'troop_press' );
	} else {
		$msg  = __( 'Pick the scout first.', 'troop_press' );
		$type = 'warning';
	}
	trp_admin_flash(
		array(
			array(
				'type' => $type,
				'html' => esc_html( $msg ),
			),
		)
	);
	wp_safe_redirect( $back ? trp_admin_url( 'roster', array( 'action' => 'view', 'id' => $back ) ) . '#trp-dues' : trp_dues_url() );
	exit;
}
add_action( 'admin_post_trp_dues_match', 'trp_dues_handle_match' );

/** Scholarship / paid another way / aging out, from the profile (admin-post: trp_dues_override). */
function trp_dues_handle_override() {
	if ( ! trp_can( 'roster', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_dues_override' );
	$rid  = isset( $_POST['rid'] ) ? absint( $_POST['rid'] ) : 0;
	$year = isset( $_POST['year'] ) ? sanitize_text_field( wp_unslash( $_POST['year'] ) ) : '';
	$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
	$note = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
	$ok   = $rid && preg_match( '/^\d{4}-\d{2}$/', $year ) && trp_dues_set_override( $rid, $year, $kind, $note );
	trp_admin_flash(
		array(
			array(
				'type' => $ok ? 'success' : 'error',
				'html' => esc_html( $ok ? ( '' === $kind ? __( 'Dues mark removed.', 'troop_press' ) : __( 'Dues saved.', 'troop_press' ) ) : __( 'Could not save that.', 'troop_press' ) ),
			),
		)
	);
	wp_safe_redirect( trp_admin_url( 'roster', array( 'action' => 'view', 'id' => $rid ) ) . '#trp-dues' );
	exit;
}
add_action( 'admin_post_trp_dues_override', 'trp_dues_handle_override' );

/* ----- Profile card ----- */

/**
 * Troop dues on a scout's profile: this year, a mark (scholarship, paid
 * another way, aging out), and every renewal on record.
 *
 * @param array $person Roster row.
 */
function trp_profile_dues_card( $person ) {
	if ( ! trp_dues_forms() || ! trp_can( 'roster', 'view' ) ) {
		return;
	}
	$rid     = (int) $person['id'];
	$history = trp_dues_history( $rid );
	if ( 'youth' !== $person['member_type'] && ! $history ) {
		return;
	}
	$year  = trp_dues_year_current();
	$edit  = trp_can( 'roster', 'edit' );
	$kinds = trp_dues_override_kinds();
	$fmt   = get_option( 'date_format' );
	?>
	<section class="trp-profile-card trp-profile-dues" id="trp-dues">
		<h2><?php esc_html_e( 'Troop dues', 'troop_press' ); ?></h2>
		<?php if ( 'youth' === $person['member_type'] ) : ?>
			<?php $st = trp_dues_status( $person, $year ); ?>
			<p><strong><?php echo esc_html( $year ); ?>:</strong> <?php echo trp_dues_pill( $st ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></p>
			<?php if ( $edit ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-dues-over trp-profile-noprint">
					<input type="hidden" name="action" value="trp_dues_override">
					<input type="hidden" name="rid" value="<?php echo (int) $rid; ?>">
					<input type="hidden" name="year" value="<?php echo esc_attr( $year ); ?>">
					<?php wp_nonce_field( 'trp_dues_override' ); ?>
					<label><span><?php echo esc_html( sprintf( /* translators: %s: dues year */ __( 'Mark for %s', 'troop_press' ), $year ) ); ?></span>
						<select name="kind">
							<option value=""><?php esc_html_e( '— None —', 'troop_press' ); ?></option>
							<?php foreach ( $kinds as $k => $label ) : ?>
								<option value="<?php echo esc_attr( $k ); ?>"<?php selected( $st['override'] ? $st['override']['kind'] : '', $k ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></label>
					<label><span><?php esc_html_e( 'Note', 'troop_press' ); ?></span>
						<input type="text" name="note" maxlength="255" value="<?php echo esc_attr( $st['override'] ? (string) $st['override']['note'] : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. check #1234', 'troop_press' ); ?>"></label>
					<button type="submit" class="button"><?php esc_html_e( 'Save', 'troop_press' ); ?></button>
				</form>
				<?php if ( $st['override'] && 'paid' === $st['state'] ) : ?>
					<p class="description"><?php esc_html_e( 'A paid renewal is on record too, so it shows as Paid.', 'troop_press' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( ! $history ) : ?>
			<p class="trp-profile-empty"><?php esc_html_e( 'No renewals on record.', 'troop_press' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Year', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Renewal', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Order', 'troop_press' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $history as $y => $h ) : ?>
					<?php
					$rows = $h['subs'] ? $h['subs'] : array( null );
					foreach ( $rows as $i => $e ) :
						?>
						<tr<?php echo $e && 'failed' === $e['state'] ? ' class="trp-dues-failed"' : ''; ?>>
							<td><?php echo 0 === $i ? esc_html( $y ) : ''; ?></td>
							<td>
								<?php if ( $e ) : ?>
									<?php echo esc_html( trim( ( $e['date'] ? mysql2date( $fmt, $e['date'] ) : '' ) . ' · ' . ( 'eagle' === $e['type'] ? __( 'Eagle rate', 'troop_press' ) : __( 'Scout rate', 'troop_press' ) ), ' ·' ) ); ?>
									<?php if ( 'failed' === $e['state'] || 'none' === $e['state'] ) : ?>
										<span class="trp-dues-sub"><?php esc_html_e( '(not paid: not counted)', 'troop_press' ); ?></span>
									<?php endif; ?>
									<?php if ( '' !== $e['name'] ) : ?>
										<span class="trp-dues-more">
											<?php
											/* translators: %s: name as typed */
											echo esc_html( sprintf( __( 'typed "%s"', 'troop_press' ), $e['name'] ) );
											?>
										</span>
									<?php endif; ?>
								<?php endif; ?>
								<?php if ( 0 === $i && $h['override'] && isset( $kinds[ $h['override']['kind'] ] ) ) : ?>
									<span class="trp-dues-pill is-<?php echo 'aging_out' === $h['override']['kind'] ? 'muted' : 'ok'; ?>"><?php echo esc_html( $kinds[ $h['override']['kind'] ] ); ?></span>
									<?php if ( $h['override']['note'] ) : ?>
										<span class="trp-dues-more"><?php echo esc_html( $h['override']['note'] ); ?></span>
									<?php endif; ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $e ) : ?>
									<?php echo trp_dues_order_html( $e ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
									<?php if ( $edit ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-dues-unlink trp-profile-noprint" onsubmit="return confirm('<?php echo esc_js( __( 'This renewal is not this scout\'s? It goes back on the Dues page to match.', 'troop_press' ) ); ?>');">
											<input type="hidden" name="action" value="trp_dues_match">
											<input type="hidden" name="sid" value="<?php echo (int) $e['sid']; ?>">
											<input type="hidden" name="back" value="<?php echo (int) $rid; ?>">
											<?php wp_nonce_field( 'trp_dues_match' ); ?>
											<button type="submit" class="button-link" name="do" value="unlink"><?php esc_html_e( 'Not this scout', 'troop_press' ); ?></button>
										</form>
									<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</section>
	<style>
	.trp-profile-dues .trp-dues-over{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:0 0 12px}
	.trp-profile-dues .trp-dues-over label span{display:block;font-size:12px;color:#50575e}
	.trp-profile-dues .trp-dues-over input[type=text]{width:180px}
	.trp-profile-dues .trp-dues-sub{color:#646970;font-size:12px}
	.trp-profile-dues .trp-dues-failed td{color:#8c8f94}
	.trp-profile-dues .trp-dues-unlink{display:block;margin-top:2px}
	.trp-profile-dues .trp-dues-unlink .button-link{font-size:12px;color:#b32d2e}
	</style>
	<?php
}
