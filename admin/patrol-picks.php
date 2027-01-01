<?php
/**
 * Patrol Assignments > Online patrol selection (0.4.26): the dashboard for a
 * term's round (includes/patrol-picks.php). Choose the patrols, deadline and
 * largest size; email scouts their links (notify on by default); see who has
 * chosen; place them by hand, which saves to Patrol Assignments.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

/**
 * @param array $args Query args.
 * @return string
 */
function trp_pick_admin_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-patrol-picks' ) );
}

function trp_pick_admin_menu() {
	$hook = add_submenu_page( '', __( 'Online patrol selection', 'troop_press' ), __( 'Online patrol selection', 'troop_press' ), trp_cap( 'patrols' ), 'trp-patrol-picks', 'trp_pick_admin_render' );
	add_action(
		'load-' . $hook,
		function () {
			global $title;
			$title = __( 'Online patrol selection', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	);
}
add_action( 'admin_menu', 'trp_pick_admin_menu', 20 );

/** Keep Patrol Assignments highlighted. */
function trp_pick_admin_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'trp-patrol-picks' === $plugin_page ) {
		$submenu_file = 'trp-patrol-members'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return 'trp-' . key( trp_admin_entities() );
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_pick_admin_parent_file' );

/**
 * The term asked for, else next term (selection follows the election).
 *
 * @return string
 */
function trp_pick_admin_term() {
	$terms = trp_term_options();
	$want  = isset( $_REQUEST['term'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['term'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $terms[ $want ] ) ) {
		return $want;
	}
	$next = trp_term_shift( trp_term_current(), 1 )['start'];
	return isset( $terms[ $next ] ) ? $next : trp_term_current()['start'];
}

/* ----- Saving ----- */

function trp_pick_handle_settings() {
	if ( ! trp_can( 'patrols', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_pick_settings' );
	$term = trp_pick_admin_term();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
	$date  = isset( $_POST['deadline_date'] ) ? sanitize_text_field( wp_unslash( $_POST['deadline_date'] ) ) : '';
	$time  = isset( $_POST['deadline_time'] ) ? sanitize_text_field( wp_unslash( $_POST['deadline_time'] ) ) : '';
	$round = trp_pick_save_round(
		$term,
		array(
			'patrols'  => isset( $_POST['patrols'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['patrols'] ) ) : array(),
			'deadline' => '' !== $date ? $date . ' ' . ( '' !== $time ? $time : '21:00' ) : '',
			'max_size' => isset( $_POST['max_size'] ) ? absint( $_POST['max_size'] ) : 0,
			'status'   => isset( $_POST['status'] ) ? sanitize_key( $_POST['status'] ) : 'open',
		)
	);
	// phpcs:enable
	trp_admin_flash(
		array(
			array(
				'type' => is_wp_error( $round ) ? 'error' : 'success',
				'html' => esc_html( is_wp_error( $round ) ? $round->get_error_message() : __( 'Selection settings saved.', 'troop_press' ) ),
			),
		)
	);
	wp_safe_redirect( trp_pick_admin_url( array( 'term' => $term ) ) );
	exit;
}
add_action( 'admin_post_trp_pick_settings', 'trp_pick_handle_settings' );

function trp_pick_handle_scouts() {
	global $wpdb;
	if ( ! trp_can( 'patrols', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_pick_scouts' );
	$term  = trp_pick_admin_term();
	$round = trp_pick_round( $term );
	if ( ! $round ) {
		wp_safe_redirect( trp_pick_admin_url( array( 'term' => $term ) ) );
		exit;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
	$do     = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : 'save';
	$listed = isset( $_POST['listed'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['listed'] ) ) : array();
	$notify = isset( $_POST['notify'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['notify'] ) ) : array();
	$place  = isset( $_POST['place'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['place'] ) ) : array();
	$newl   = isset( $_POST['new_link'] ) ? absint( $_POST['new_link'] ) : 0;
	// phpcs:enable
	$scouts = trp_pick_scouts( $round );
	$t      = trp_pick_table( 'scouts' );
	$msgs   = array();
	$type   = 'success';

	// Notify boxes (a box left off is unticked).
	foreach ( $listed as $rid ) {
		if ( isset( $scouts[ $rid ] ) ) {
			$on = in_array( $rid, $notify, true ) ? 1 : 0;
			if ( (int) $scouts[ $rid ]['pick']['notify'] !== $on ) {
				$wpdb->update( $t, array( 'notify' => $on ), array( 'id' => (int) $scouts[ $rid ]['pick']['id'] ) );
				$scouts[ $rid ]['pick']['notify'] = $on;
			}
		}
	}

	if ( $newl && isset( $scouts[ $newl ] ) ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET link_ver = link_ver + 1, sent_at = NULL, opened_at = NULL WHERE id = %d", $scouts[ $newl ]['pick']['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		/* translators: %s: name */
		$msgs[] = sprintf( __( 'New link made for %s; the old one no longer works. Email it or copy it below.', 'troop_press' ), trim( $scouts[ $newl ]['first_name'] . ' ' . $scouts[ $newl ]['last_name'] ) );
	} elseif ( 'send' === $do || 'resend' === $do ) {
		$opts = function_exists( 'trp_rx_sender_opts' ) ? trp_rx_sender_opts( trp_rx_sender() ) : array();
		$sent = 0;
		$none = array();
		$fail = array();
		foreach ( $scouts as $rid => $s ) {
			if ( $s['patrol_id'] || ! (int) $s['pick']['notify'] || ( 'send' === $do && $s['pick']['sent_at'] ) ) {
				continue;
			}
			$r = trp_pick_send( $round, $s, $opts );
			if ( ! is_wp_error( $r ) ) {
				++$sent;
			} elseif ( 'email' === $r->get_error_code() ) {
				$none[] = trim( $s['first_name'] . ' ' . $s['last_name'] );
			} else {
				$fail[] = trim( $s['first_name'] . ' ' . $s['last_name'] );
			}
		}
		/* translators: %d: number of scouts */
		$msgs[] = sprintf( _n( 'Link emailed to %d scout.', 'Links emailed to %d scouts.', $sent, 'troop_press' ), $sent );
		if ( $none ) {
			/* translators: %s: names */
			$msgs[] = sprintf( __( 'No unit email address (Roster > Edit > Unit email, or the pattern in Settings): %s.', 'troop_press' ), implode( ', ', $none ) );
			$type   = 'warning';
		}
		if ( $fail ) {
			/* translators: %s: names */
			$msgs[] = sprintf( __( 'Could not be sent (check the site\'s email setup): %s.', 'troop_press' ), implode( ', ', $fail ) );
			$type   = 'warning';
		}
	} elseif ( 'place' === $do ) {
		if ( trp_term_is_locked( $term ) ) {
			$msgs[] = trp_term_locked_message( $term );
			$type   = 'error';
		} else {
			$n       = 0;
			$osp_ids = array_map( 'intval', wp_list_pluck( trp_pick_osp_patrols( $term ), 'id' ) );
			foreach ( $place as $rid => $pid ) {
				// if ( ! $pid || ! isset( $scouts[ $rid ] ) || $scouts[ $rid ]['patrol_id'] || ! in_array( $pid, $round['patrols'], true ) ) {
				// OSP patrols too, for scouts who qualify (0.4.29).
				$ok = $pid && isset( $scouts[ $rid ] ) && ( in_array( $pid, $round['patrols'], true ) || ( $scouts[ $rid ]['osp'] && in_array( $pid, $osp_ids, true ) ) );
				if ( ! $ok || $scouts[ $rid ]['patrol_id'] ) {
					continue;
				}
				$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}trp_patrol_members (term_start, patrol_id, roster_id) VALUES (%s, %d, %d) ON DUPLICATE KEY UPDATE patrol_id = VALUES(patrol_id)", $term, $pid, $rid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				++$n;
			}
			/* translators: %d: number of scouts */
			$msgs[] = $n ? sprintf( _n( '%d scout placed. They now show on Patrol Assignments.', '%d scouts placed. They now show on Patrol Assignments.', $n, 'troop_press' ), $n ) : __( 'Choose a patrol for at least one scout first.', 'troop_press' );
			$type   = $n ? 'success' : 'warning';
		}
	} else {
		$msgs[] = __( 'Saved.', 'troop_press' );
	}
	trp_admin_flash(
		array(
			array(
				'type' => $type,
				'html' => esc_html( implode( ' ', $msgs ) ),
			),
		)
	);
	wp_safe_redirect( trp_pick_admin_url( array( 'term' => $term ) ) . '#scouts' );
	exit;
}
add_action( 'admin_post_trp_pick_scouts', 'trp_pick_handle_scouts' );

/* ----- Page ----- */

function trp_pick_admin_render() {
	global $wpdb;
	if ( ! trp_can( 'patrols', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}
	$term   = trp_pick_admin_term();
	$terms  = trp_term_options();
	$edit   = trp_can( 'patrols', 'edit' );
	$round  = trp_pick_round( $term );
	$locked = trp_term_is_locked( $term );
	if ( $round ) {
		trp_pick_ensure_scouts( $round ); // Scouts who became unassigned since.
	}
	$shown   = $round ? $round : array(
		'id'         => 0,
		'term_start' => $term,
		'patrols'    => trp_pick_default_patrols( $term ),
		'deadline'   => null,
		'max_size'   => null,
		'status'     => 'open',
	);
	$scouts  = $round ? trp_pick_scouts( $round ) : array();
	$pats    = $round ? trp_pick_patrols( $round, $scouts ) : array();
	// $all     = $wpdb->get_results( "SELECT id, name, section, is_active FROM {$wpdb->prefix}trp_patrols ORDER BY is_active DESC, section, name", ARRAY_A );
	// Active in this term (0.4.27); other patrols are added on Patrol Assignments with "Use a patrol this term".
	$all     = $wpdb->get_results( 'SELECT p.id, p.name, p.section, ( ' . trp_patrol_active_sql( $term, 'p' ) . " ) AS is_active FROM {$wpdb->prefix}trp_patrols p ORDER BY is_active DESC, p.section, p.name", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$names   = wp_list_pluck( $all, 'name', 'id' );
	$osp_pats = $round ? trp_pick_osp_patrols( $term ) : array();
	$osp_ids  = array_map( 'intval', wp_list_pluck( $osp_pats, 'id' ) );
	$levels  = trp_pick_levels();
	$ranks   = function_exists( 'trp_ranks' ) ? trp_ranks() : array();
	$waiting = array_filter(
		$scouts,
		function ( $s ) {
			return ! $s['patrol_id'];
		}
	);
	$placed  = array_diff_key( $scouts, $waiting );
	$unassigned_now = $round ? array() : trp_pick_unassigned( $term );
	?>
	<div class="wrap trp-pk">
		<p><a href="<?php echo esc_url( trp_pm_page_url( array( 'term' => $term ) ) ); ?>"><?php esc_html_e( '← Patrol Assignments', 'troop_press' ); ?></a></p>
		<h1><?php esc_html_e( 'Online patrol selection', 'troop_press' ); ?></h1>
		<?php trp_admin_render_notices(); ?>
		<p class="description"><?php esc_html_e( 'Scouts with no patrol for the term get a personal link (no password) to see the patrols below, who is in them, and the open spots for their activity level, and number the ones they would like to join. On their page other scouts\' activity shows only as counts per patrol. You then place each scout here, which saves to Patrol Assignments.', 'troop_press' ); ?></p>

		<form method="get" class="trp-pk-term">
			<input type="hidden" name="page" value="trp-patrol-picks">
			<label for="trp-pk-term"><strong><?php esc_html_e( 'Term', 'troop_press' ); ?></strong></label>
			<select id="trp-pk-term" name="term" onchange="this.form.submit()">
				<?php foreach ( $terms as $start => $label ) : ?>
					<option value="<?php echo esc_attr( $start ); ?>" <?php selected( $start, $term ); ?>><?php echo esc_html( trp_term_option_label( $start, $label ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<noscript><?php submit_button( __( 'Show', 'troop_press' ), 'secondary', '', false ); ?></noscript>
		</form>

		<h2><?php esc_html_e( '1. Patrols and deadline', 'troop_press' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-pk-box">
			<input type="hidden" name="action" value="trp_pick_settings">
			<input type="hidden" name="term" value="<?php echo esc_attr( $term ); ?>">
			<?php wp_nonce_field( 'trp_pick_settings' ); ?>
			<fieldset>
				<legend><?php esc_html_e( 'Patrols scouts can choose (regular RSP patrols to start):', 'troop_press' ); ?></legend>
				<p class="trp-pk-muted" style="width:100%;margin:0 0 4px">
					<?php esc_html_e( 'Patrols active this term are listed. To add one that is off this term, use "Use a patrol this term" on', 'troop_press' ); ?>
					<a href="<?php echo esc_url( trp_pm_page_url( array( 'term' => $term ) ) ); ?>"><?php esc_html_e( 'Patrol Assignments', 'troop_press' ); ?></a>.
				</p>
				<?php foreach ( $all as $p ) : ?>
					<?php
					if ( ! (int) $p['is_active'] && ! in_array( (int) $p['id'], $shown['patrols'], true ) ) {
						continue;
					}
					?>
					<label class="trp-pk-pat"><input type="checkbox" name="patrols[]" value="<?php echo (int) $p['id']; ?>" <?php checked( in_array( (int) $p['id'], $shown['patrols'], true ) ); ?> <?php disabled( ! $edit ); ?>>
						<?php echo esc_html( $p['name'] ); ?>
						<?php if ( $p['section'] ) : ?>
							<span class="trp-pk-muted"><?php echo esc_html( $p['section'] ); ?></span>
						<?php endif; ?>
					</label>
				<?php endforeach; ?>
			</fieldset>
			<p>
				<label><?php esc_html_e( 'Choices close', 'troop_press' ); ?>
					<input type="date" name="deadline_date" value="<?php echo esc_attr( $shown['deadline'] ? substr( $shown['deadline'], 0, 10 ) : '' ); ?>" <?php disabled( ! $edit ); ?>>
					<input type="time" name="deadline_time" value="<?php echo esc_attr( $shown['deadline'] ? substr( $shown['deadline'], 11, 5 ) : '21:00' ); ?>" <?php disabled( ! $edit ); ?>>
				</label>
				<span class="trp-pk-muted"><?php esc_html_e( '(blank: open until you close it)', 'troop_press' ); ?></span>
				&nbsp; <label><?php esc_html_e( 'Largest patrol', 'troop_press' ); ?>
					<input type="number" name="max_size" min="0" max="99" style="width:5em" value="<?php echo esc_attr( $shown['max_size'] ? $shown['max_size'] : '' ); ?>" <?php disabled( ! $edit ); ?>>
				</label>
				<span class="trp-pk-muted"><?php esc_html_e( '(optional)', 'troop_press' ); ?></span>
			</p>
			<p>
				<label><input type="radio" name="status" value="open" <?php checked( 'open', $shown['status'] ); ?> <?php disabled( ! $edit ); ?>> <?php esc_html_e( 'Open: scouts can choose', 'troop_press' ); ?></label>
				&nbsp; <label><input type="radio" name="status" value="closed" <?php checked( 'closed', $shown['status'] ); ?> <?php disabled( ! $edit ); ?>> <?php esc_html_e( 'Closed: links show choices but can\'t change them', 'troop_press' ); ?></label>
			</p>
			<?php if ( $edit ) : ?>
				<?php submit_button( $round ? __( 'Save', 'troop_press' ) : __( 'Start the selection for this term', 'troop_press' ), 'primary', '', false ); ?>
			<?php endif; ?>
			<?php if ( ! $round ) : ?>
				<p class="trp-pk-muted">
					<?php
					/* translators: %d: number of scouts */
					echo esc_html( sprintf( _n( '%d active scout has no patrol for this term yet.', '%d active scouts have no patrol for this term yet.', count( $unassigned_now ), 'troop_press' ), count( $unassigned_now ) ) );
					?>
				</p>
			<?php elseif ( $round && ! trp_pick_is_open( $round ) ) : ?>
				<p><strong><?php esc_html_e( 'Choices are closed.', 'troop_press' ); ?></strong></p>
			<?php endif; ?>
		</form>

		<?php if ( $round ) : ?>
			<h2><?php esc_html_e( '2. Patrols', 'troop_press' ); ?></h2>
			<?php if ( ! $pats ) : ?>
				<p><?php esc_html_e( 'Tick at least one patrol above.', 'troop_press' ); ?></p>
			<?php else : ?>
				<table class="widefat striped trp-pk-table">
					<thead><tr>
						<th><?php esc_html_e( 'Patrol', 'troop_press' ); ?></th>
						<th><?php esc_html_e( 'Patrol Leader', 'troop_press' ); ?></th>
						<?php /* <th><?php esc_html_e( 'Members', 'troop_press' ); ?></th> */ ?>
						<th><?php esc_html_e( 'Members (open) [1st choice]', 'troop_press' ); ?></th>
						<?php foreach ( $levels as $label ) : ?>
							<?php /* translators: %s: activity level */ ?>
							<?php /* <th><?php echo esc_html( sprintf( __( '%s (open)', 'troop_press' ), $label ) ); ?></th> */ ?>
							<?php /* translators: %s: activity level */ ?>
							<th><?php echo esc_html( sprintf( __( '%s (open) [1st choice]', 'troop_press' ), $label ) ); ?></th>
						<?php endforeach; ?>
						<?php /* <th><?php esc_html_e( '1st choice of', 'troop_press' ); ?></th> (0.4.44: shown in each column) */ ?>
					</tr></thead>
					<tbody>
					<?php
					// "[n]": unplaced scouts with this patrol as their 1st choice; green if they fit the open spots, red if not (0.4.44).
					// $pk_first = function ( $n, $open ) {
					// 0.4.45: with the patrol, a count is a link that filters the scout list to its 1st choices.
					$pk_first = function ( $n, $open, $pid = 0 ) {
						if ( ! $n ) {
							return ' <span class="trp-pk-first is-none">[0]</span>';
						}
						$fits = $n <= $open;
						/* translators: 1: scouts, 2: open spots */
						$tip = sprintf( __( '%1$d unplaced scouts chose this first; %2$d open', 'troop_press' ), $n, $open );
						// return ' <span class="trp-pk-first ' . ( $fits ? 'is-fits' : 'is-over' ) . '" title="' . esc_attr( $tip ) . '">[' . (int) $n . ']</span>';
						$tag = $pid ? 'a href="#scouts" data-pk-filter="' . (int) $pid . '"' : 'span';
						return ' <' . $tag . ' class="trp-pk-first ' . ( $fits ? 'is-fits' : 'is-over' ) . '" title="' . esc_attr( $tip ) . '">[' . (int) $n . ']</' . ( $pid ? 'a' : 'span' ) . '>';
					};
					?>
					<?php foreach ( $pats as $p ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $p['name'] ); ?></strong></td>
							<td><?php echo esc_html( $p['pl'] ? implode( ', ', wp_list_pluck( wp_list_filter( $p['members'], array( 'pl' => true ) ), 'full' ) ) : '—' ); ?></td>
							<?php /* <td><?php echo (int) count( $p['members'] ); ?></td> */ ?>
							<td><?php echo (int) count( $p['members'] ); ?> <span class="trp-pk-open">(<?php echo (int) array_sum( $p['open'] ); ?>)</span><?php echo $pk_first( array_sum( $p['firsts'] ), array_sum( $p['open'] ), (int) $p['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
							<?php foreach ( array_keys( $levels ) as $k ) : ?>
								<?php /* <td><?php echo (int) $p['counts'][ $k ]; ?> <span class="trp-pk-open">(<?php echo (int) $p['open'][ $k ]; ?>)</span></td> */ ?>
								<td><?php echo (int) $p['counts'][ $k ]; ?> <span class="trp-pk-open">(<?php echo (int) $p['open'][ $k ]; ?>)</span><?php echo $pk_first( $p['firsts'][ $k ], $p['open'][ $k ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></td>
							<?php endforeach; ?>
							<?php /* <td><?php echo (int) $p['first']; ?></td> */ ?>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'Open spots are fair shares: each activity group (members plus scouts still unplaced) is split evenly across these patrols, trimmed to the largest patrol size if one is set. They update as you place scouts.', 'troop_press' ); ?></p>
			<?php endif; ?>

			<h2 id="scouts"><?php esc_html_e( '3. Scouts', 'troop_press' ); ?> <span class="trp-pk-muted">(<?php echo (int) count( $waiting ); ?>)</span></h2>
			<?php if ( $waiting && $pats ) : // 0.4.57. ?>
				<p class="trp-pk-board">
					<a class="button button-primary" href="<?php echo esc_url( trp_pb_url( $term ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open placement board', 'troop_press' ); ?></a>
					<span class="description"><?php esc_html_e( 'Patrols as columns, scouts as cards: everyone who chose starts in their 1st choice, and you move cards until the patrols are fair. Or place them in the table below.', 'troop_press' ); ?></span>
				</p>
			<?php endif; ?>
			<?php if ( ! $waiting ) : ?>
				<p><?php esc_html_e( 'Every active scout has a patrol for this term.', 'troop_press' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="trp_pick_scouts">
					<input type="hidden" name="term" value="<?php echo esc_attr( $term ); ?>">
					<?php wp_nonce_field( 'trp_pick_scouts' ); ?>
					<?php if ( $edit ) : ?>
						<p class="trp-pk-actions">
							<button type="submit" name="do" value="send" class="button button-primary" data-confirm="<?php esc_attr_e( 'Email links to the ticked scouts who haven\'t had one yet?', 'troop_press' ); ?>"><?php esc_html_e( 'Email links to ticked scouts not sent yet', 'troop_press' ); ?></button>
							<button type="submit" name="do" value="resend" class="button" data-confirm="<?php esc_attr_e( 'Email links again to every ticked scout (a reminder)?', 'troop_press' ); ?>"><?php esc_html_e( 'Email again to all ticked (reminder)', 'troop_press' ); ?></button>
							<button type="submit" name="do" value="save" class="button"><?php esc_html_e( 'Save ticks', 'troop_press' ); ?></button>
							<span class="description">
								<?php esc_html_e( 'Goes to each scout\'s unit address (scout and parents).', 'troop_press' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-settings#emails' ) ); ?>"><?php esc_html_e( 'Edit the wording', 'troop_press' ); ?></a>
								<?php if ( function_exists( 'trp_rx_sender' ) ) : ?>
									<?php
									$snd = trp_rx_sender();
									/* translators: 1: from name, 2: reply-to */
									echo esc_html( sprintf( __( 'Sent as %1$s, replies to %2$s (change on Expiring Members).', 'troop_press' ), $snd['from_name'], '' !== $snd['reply_to'] ? $snd['reply_to'] : '—' ) );
									?>
								<?php endif; ?>
							</span>
						</p>
					<?php endif; ?>
					<?php // Filter by patrol choice (0.4.45): in the browser; hidden rows keep their ticks and Place in. ?>
					<p class="trp-pk-filter">
						<label for="trp-pk-fpat"><strong><?php esc_html_e( 'Show', 'troop_press' ); ?></strong></label>
						<select id="trp-pk-fpat">
							<option value=""><?php esc_html_e( 'All scouts', 'troop_press' ); ?></option>
							<?php foreach ( $pats as $p ) : ?>
								<option value="<?php echo (int) $p['id']; ?>"><?php echo esc_html( $p['name'] ); ?></option>
							<?php endforeach; ?>
							<?php if ( array_filter( wp_list_pluck( $waiting, 'osp' ) ) ) : ?>
								<option value="<?php echo (int) TRP_PICK_OSP; ?>"><?php esc_html_e( 'Move to OSP', 'troop_press' ); ?></option>
							<?php endif; ?>
							<option value="none"><?php esc_html_e( 'No choices yet', 'troop_press' ); ?></option>
						</select>
						<label for="trp-pk-fpos" class="screen-reader-text"><?php esc_html_e( 'Chosen as', 'troop_press' ); ?></label>
						<select id="trp-pk-fpos" disabled>
							<option value="1"><?php esc_html_e( 'as 1st choice', 'troop_press' ); ?></option>
							<option value="2"><?php esc_html_e( 'in their top 2', 'troop_press' ); ?></option>
							<option value="3"><?php esc_html_e( 'in their top 3', 'troop_press' ); ?></option>
							<option value="99"><?php esc_html_e( 'anywhere in their choices', 'troop_press' ); ?></option>
						</select>
						<span class="trp-pk-muted" id="trp-pk-fcount" aria-live="polite"></span>
					</p>
					<table class="widefat striped trp-pk-table" id="trp-pk-scouts">
						<thead><tr>
							<th class="check-column"><input type="checkbox" class="trp-pk-all" aria-label="<?php esc_attr_e( 'Notify everyone', 'troop_press' ); ?>" title="<?php esc_attr_e( 'Notify', 'troop_press' ); ?>"></th>
							<th><?php esc_html_e( 'Scout', 'troop_press' ); ?></th>
							<?php /* translators: %s: date the term starts */ ?>
							<th title="<?php echo esc_attr( sprintf( __( 'Age on %s, the first day of the term', 'troop_press' ), mysql2date( 'M j, Y', $term ) ) ); ?>"><?php esc_html_e( 'Age at term start', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Rank', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Activity', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Link', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Their choices', 'troop_press' ); ?></th>
							<th><?php esc_html_e( 'Place in', 'troop_press' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $waiting as $rid => $s ) : ?>
							<?php
							$pk   = $s['pick'];
							$addr = trp_pick_address( $s );
							$name = trim( ( $s['goes_by'] ? $s['goes_by'] : $s['first_name'] ) . ' ' . $s['last_name'] );
							?>
							<tr data-choices="<?php echo esc_attr( implode( ',', array_map( 'intval', $s['choices'] ) ) ); ?>">
								<th scope="row" class="check-column">
									<input type="hidden" name="listed[]" value="<?php echo (int) $rid; ?>">
									<input type="checkbox" name="notify[]" value="<?php echo (int) $rid; ?>" class="trp-pk-notify" <?php checked( (int) $pk['notify'], 1 ); ?> <?php disabled( ! $edit ); ?> aria-label="<?php /* translators: %s: name */ echo esc_attr( sprintf( __( 'Notify %s', 'troop_press' ), $name ) ); ?>">
								</th>
								<td>
									<a href="<?php echo esc_url( trp_admin_url( 'roster', array( 'action' => 'view', 'id' => $rid ) ) ); ?>"><?php echo esc_html( $name ); ?></a>
									<?php /* Before 0.4.52 the address was plain text: echo $addr ? trp_personal( esc_html( $addr ) ) : esc_html__( 'No unit email address', 'troop_press' ); */ ?>
									<?php $mailto = $addr ? trp_pick_mailto( $round, $s ) : ''; // 0.4.52: send the link email from your own mail. ?>
									<div class="trp-pk-muted"><?php echo $addr ? trp_personal( '' !== $mailto ? '<a class="trp-pk-mailto" href="' . esc_attr( $mailto ) . '" title="' . esc_attr__( 'Email their link from your own mail: opens a message with the same subject and wording as the site sends', 'troop_press' ) . '">' . esc_html( $addr ) . '</a>' : esc_html( $addr ) ) : esc_html__( 'No unit email address', 'troop_press' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></div>
								</td>
								<?php // $age = trp_pick_age( $s['dob'] ); ?>
								<?php $age = trp_pick_age( $s['dob'], $term ); // On the term's first day. ?>
								<td class="trp-pk-num"><?php echo null !== $age ? esc_html( number_format_i18n( $age, 1 ) ) : '—'; ?></td>
								<td>
									<?php echo esc_html( null !== $s['rank_level'] && isset( $ranks[ $s['rank_level'] ] ) ? $ranks[ $s['rank_level'] ] : '—' ); ?>
									<?php if ( $s['osp'] ) : ?>
										<div><span class="trp-pk-osp" title="<?php echo esc_attr( trp_pick_osp_rule_text() . ' ' . __( 'Their page offers Move to OSP.', 'troop_press' ) ); ?>"><?php esc_html_e( 'OSP eligible', 'troop_press' ); ?></span></div>
									<?php endif; ?>
								</td>
								<td><?php echo trp_activity_dot( $s['counts'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?> <?php echo esc_html( $levels[ $s['level'] ] ); ?></td>
								<td class="trp-pk-link">
									<?php
									if ( $pk['submitted_at'] ) {
										/* translators: %s: date */
										echo '<span class="trp-pk-done">' . esc_html( sprintf( __( 'Chose %s', 'troop_press' ), mysql2date( 'M j, g:i a', get_date_from_gmt( $pk['submitted_at'] ) ) ) ) . '</span>';
									} elseif ( $pk['opened_at'] ) {
										echo esc_html__( 'Opened, not chosen yet', 'troop_press' );
									} elseif ( $pk['sent_at'] ) {
										/* translators: %s: date */
										echo esc_html( sprintf( __( 'Sent %s', 'troop_press' ), mysql2date( 'M j', get_date_from_gmt( $pk['sent_at'] ) ) ) );
									} else {
										echo '<span class="trp-pk-muted">' . esc_html__( 'Not sent', 'troop_press' ) . '</span>';
									}
									?>
									<?php if ( $edit ) : ?>
										<br><button type="button" class="button-link trp-pk-copy" data-link="<?php echo esc_attr( trp_pick_link( $pk ) ); ?>"><?php esc_html_e( 'Copy link', 'troop_press' ); ?></button>
										· <button type="submit" name="new_link" value="<?php echo (int) $rid; ?>" class="button-link" data-confirm="<?php esc_attr_e( 'Make a new link? The old one will stop working.', 'troop_press' ); ?>"><?php esc_html_e( 'New link', 'troop_press' ); ?></button>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $s['choices'] ) : ?>
										<ol class="trp-pk-choices">
											<?php foreach ( $s['choices'] as $pid ) : ?>
												<?php if ( TRP_PICK_OSP === $pid ) : ?>
													<li><strong><?php esc_html_e( 'Move to OSP', 'troop_press' ); ?></strong></li>
													<?php continue; ?>
												<?php endif; ?>
												<li><?php echo esc_html( isset( $names[ $pid ] ) ? $names[ $pid ] : '#' . $pid ); ?><?php echo isset( $pats[ $pid ] ) && ! $pats[ $pid ]['open'][ $s['level'] ] ? ' <span class="trp-pk-full" title="' . esc_attr__( 'No open spot for their activity level', 'troop_press' ) . '">●</span>' : ''; ?></li>
											<?php endforeach; ?>
										</ol>
									<?php else : ?>
										—
									<?php endif; ?>
								</td>
								<td>
									<select name="place[<?php echo (int) $rid; ?>]" <?php disabled( ! $edit || $locked ); ?>>
										<option value="0">—</option>
										<?php foreach ( $pats as $p ) : ?>
											<?php $at = array_search( (int) $p['id'], $s['choices'], true ); ?>
											<option value="<?php echo (int) $p['id']; ?>"><?php echo esc_html( $p['name'] . ( false !== $at ? ' (' . trp_pick_ordinal( $at + 1 ) . ')' : '' ) ); ?></option>
										<?php endforeach; ?>
										<?php if ( $s['osp'] && $osp_pats ) : ?>
											<?php $at = array_search( TRP_PICK_OSP, $s['choices'], true ); ?>
											<optgroup label="<?php echo esc_attr( __( 'OSP', 'troop_press' ) . ( false !== $at ? ' (' . trp_pick_ordinal( $at + 1 ) . ')' : '' ) ); ?>">
												<?php foreach ( $osp_pats as $op ) : ?>
													<option value="<?php echo (int) $op['id']; ?>"><?php echo esc_html( $op['name'] ); ?></option>
												<?php endforeach; ?>
											</optgroup>
										<?php endif; ?>
									</select>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php if ( $edit ) : ?>
						<p>
							<button type="submit" name="do" value="place" class="button button-primary" <?php disabled( $locked ); ?> data-confirm="<?php esc_attr_e( 'Place the scouts you chose a patrol for? This saves them to Patrol Assignments.', 'troop_press' ); ?>"><?php esc_html_e( 'Place chosen scouts', 'troop_press' ); ?></button>
							<span class="description"><?php esc_html_e( 'Only rows with a patrol chosen are placed. In the list, (1st), (2nd)… is where the scout ranked that patrol; a red dot means no open spot for their activity level. Scouts who are OSP eligible can also be placed in an OSP patrol active this term.', 'troop_press' ); ?></span>
						</p>
						<?php if ( $locked ) : ?>
							<?php trp_term_lock_notice( $term ); ?>
						<?php endif; ?>
					<?php endif; ?>
				</form>
			<?php endif; ?>

			<?php if ( $placed ) : ?>
				<h2><?php esc_html_e( 'Placed', 'troop_press' ); ?> <span class="trp-pk-muted">(<?php echo (int) count( $placed ); ?>)</span></h2>
				<ul class="trp-pk-placed">
					<?php foreach ( $placed as $s ) : ?>
						<?php $at = array_search( (int) $s['patrol_id'], $s['choices'], true ); ?>
						<?php $at = false === $at && in_array( (int) $s['patrol_id'], $osp_ids, true ) ? array_search( TRP_PICK_OSP, $s['choices'], true ) : $at; // Placed in OSP after asking. ?>
						<li>
							<?php echo esc_html( trim( ( $s['goes_by'] ? $s['goes_by'] : $s['first_name'] ) . ' ' . $s['last_name'] ) . ' → ' . ( isset( $names[ $s['patrol_id'] ] ) ? $names[ $s['patrol_id'] ] : '#' . $s['patrol_id'] ) ); ?>
							<span class="trp-pk-muted">
								<?php
								if ( false !== $at ) {
									/* translators: %s: 1st, 2nd... */
									echo esc_html( sprintf( __( '(their %s choice)', 'troop_press' ), trp_pick_ordinal( $at + 1 ) ) );
								} elseif ( $s['choices'] ) {
									esc_html_e( '(not one of their choices)', 'troop_press' );
								} else {
									esc_html_e( '(no choices made)', 'troop_press' );
								}
								?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="description"><?php esc_html_e( 'To move someone, use Patrol Assignments.', 'troop_press' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php trp_activity_styles(); ?>
	<style>
	.trp-pk-box{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:10px 16px;max-width:1100px}
	.trp-pk-box fieldset{display:flex;flex-wrap:wrap;gap:4px 18px;margin:0 0 8px}
	.trp-pk-box legend{font-weight:600;margin-bottom:6px;width:100%}
	.trp-pk-muted{color:#646970;font-size:12px}
	.trp-pk-term{margin:8px 0 4px}
	.trp-pk-table{max-width:1100px;margin-bottom:10px}
	.trp-pk-open{color:#2271b1;font-weight:600}.trp-pk-first{font-weight:700;margin-left:2px}.trp-pk-first.is-fits{color:#00753a}.trp-pk-first.is-over{color:#b32d2e}.trp-pk-first.is-none{color:#8c8f94;font-weight:400}
	.trp-pk-num{font-variant-numeric:tabular-nums;white-space:nowrap}
	.trp-pk-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
	.trp-pk-choices{margin:0 0 0 18px;font-size:12px}
	.trp-pk-choices li{margin:0}
	.trp-pk-osp{display:inline-block;margin-top:2px;padding:0 6px;border-radius:8px;background:#e7f0f8;color:#1d4f7a;font-size:11px;font-weight:600}
	.trp-pk-full{color:#d63638;font-size:10px}
	.trp-pk-done{color:#007017;font-weight:600}
	.trp-pk-link{font-size:12px}
	.trp-pk-placed{margin-left:18px;list-style:disc}
	.trp-pk-filter{display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center;margin:8px 0}
	a.trp-pk-first{text-decoration:none}a.trp-pk-first:hover{text-decoration:underline}
	.trp-pk-table tr[hidden]{display:none}
	</style>
	<script>
	( function () {
		document.querySelectorAll( ".trp-pk [data-confirm]" ).forEach( function ( b ) {
			b.addEventListener( "click", function ( e ) { if ( ! confirm( b.dataset.confirm ) ) { e.preventDefault(); } } );
		} );
		var all = document.querySelector( ".trp-pk-all" );
		// 0.4.45: the tick-all box ticks the scouts showing (after a filter), not hidden ones.
		var shownBoxes = function () {
			return [].filter.call( document.querySelectorAll( ".trp-pk-notify:not(:disabled)" ), function ( b ) { return ! b.closest( "tr" ).hidden; } );
		};
		var syncAll = function () {
			if ( all ) { var bx = shownBoxes(); all.checked = bx.length > 0 && bx.every( function ( b ) { return b.checked; } ); }
		};
		if ( all ) {
			// var boxes = document.querySelectorAll( ".trp-pk-notify:not(:disabled)" );
			// all.checked = boxes.length && [].every.call( boxes, function ( b ) { return b.checked; } );
			// all.addEventListener( "change", function () { boxes.forEach( function ( b ) { b.checked = all.checked; } ); } );
			syncAll();
			all.addEventListener( "change", function () { shownBoxes().forEach( function ( b ) { b.checked = all.checked; } ); } );
		}

		// Filter the scouts by patrol choice (0.4.45).
		var fpat = document.getElementById( "trp-pk-fpat" ), fpos = document.getElementById( "trp-pk-fpos" ), fcount = document.getElementById( "trp-pk-fcount" );
		var rows = [].slice.call( document.querySelectorAll( "#trp-pk-scouts tbody tr" ) );
		var showing = <?php echo wp_json_encode( __( 'Showing %1$d of %2$d. Hidden scouts keep their ticks and Place in choices.', 'troop_press' ) ); ?>;
		function filter() {
			if ( ! fpat ) { return; }
			var pat = fpat.value, upto = +fpos.value, n = 0;
			fpos.disabled = "" === pat || "none" === pat;
			rows.forEach( function ( tr ) {
				var ch = tr.dataset.choices ? tr.dataset.choices.split( "," ) : [], at = ch.indexOf( pat ), show;
				if ( "" === pat ) { show = true; } else if ( "none" === pat ) { show = ! ch.length; } else { show = at > -1 && at < upto; }
				tr.hidden = ! show;
				n += show ? 1 : 0;
			} );
			fcount.textContent = "" === pat ? "" : showing.replace( "%1$d", n ).replace( "%2$d", rows.length );
			syncAll();
		}
		if ( fpat ) {
			fpat.addEventListener( "change", filter );
			fpos.addEventListener( "change", filter );
			// A [n] count in the Patrols table: that patrol's 1st choices.
			document.querySelectorAll( "[data-pk-filter]" ).forEach( function ( a ) {
				a.addEventListener( "click", function () { fpat.value = a.dataset.pkFilter; fpos.value = "1"; filter(); } );
			} );
		}
		document.querySelectorAll( ".trp-pk-copy" ).forEach( function ( b ) {
			b.addEventListener( "click", function () {
				var done = function () { var t = b.textContent; b.textContent = <?php echo wp_json_encode( __( 'Copied', 'troop_press' ) ); ?>; setTimeout( function () { b.textContent = t; }, 1500 ); };
				if ( navigator.clipboard ) { navigator.clipboard.writeText( b.dataset.link ).then( done, function () { prompt( "", b.dataset.link ); } ); } else { prompt( "", b.dataset.link ); }
			} );
		} );
	} )();
	</script>
	<?php
}
