<?php
/**
 * Awards screen (admin.php?page=trp-awards, 0.4.44): special awards tracked
 * requirement by requirement (includes/awards.php).
 *
 *   Grid      One award: scouts down the side, requirements across.
 *   Scout     One scout on one award (&scout=N): record each requirement
 *             (date, signed off by, note, a campout they attended) and the
 *             award's dates (started, completed, ordered, presented).
 *   Manage    (&view=manage) Add awards and edit their requirements.
 *
 * Leaders only: opening needs the roster permission, changes need roster edit.
 *
 * @package TroopPress
 */

defined( 'ABSPATH' ) || exit;

define( 'TRP_AW_PAGE', 'trp-awards' );

/**
 * @param array $args Query args.
 * @return string
 */
function trp_aw_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . TRP_AW_PAGE ) );
}

/** Under the TroopPress menu, after Eagle Tracker. */
function trp_aw_menu() {
	add_submenu_page( 'trp-' . key( trp_admin_entities() ), __( 'Awards', 'troop_press' ), __( 'Awards', 'troop_press' ), trp_cap( 'roster' ), TRP_AW_PAGE, 'trp_aw_render_page' );
}
add_action( 'admin_menu', 'trp_aw_menu', 21 );

/**
 * Name as shown in the grid: Last, Goes-by.
 *
 * @param array $p Roster fields.
 * @return string
 */
function trp_aw_person_name( $p ) {
	$first = ! empty( $p['goes_by'] ) ? $p['goes_by'] : $p['first_name'];
	return trim( $p['last_name'] . ', ' . $first, ', ' );
}

/**
 * A short date (n/j/y), or ''.
 *
 * @param string|null $d Y-m-d.
 * @return string
 */
function trp_aw_short( $d ) {
	return $d && '0000-00-00' !== $d ? date_i18n( 'n/j/y', strtotime( $d ) ) : '';
}

/**
 * A posted date: Y-m-d, null when blank, false when not a date.
 *
 * @param string $v Value (already unslashed).
 * @return string|null|false
 */
function trp_aw_post_date( $v ) {
	$v = sanitize_text_field( (string) $v );
	if ( '' === $v ) {
		return null;
	}
	$d = DateTime::createFromFormat( '!Y-m-d', $v );
	return $d && $d->format( 'Y-m-d' ) === $v ? $v : false;
}

/** Shared flash helper. */
function trp_aw_flash( $type, $text ) {
	trp_admin_flash(
		array(
			array(
				'type' => $type,
				'html' => esc_html( $text ),
			),
		)
	);
}

/** The page. */
function trp_aw_render_page() {
	if ( ! current_user_can( trp_cap( 'roster' ) ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'troop_press' ), 403 );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen choice.
	$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
	$scout = isset( $_GET['scout'] ) ? absint( $_GET['scout'] ) : 0;
	$aid   = isset( $_GET['award'] ) ? absint( $_GET['award'] ) : 0;
	$all   = ! empty( $_GET['all'] );
	// phpcs:enable

	$awards = trp_aw_awards();
	if ( ! $aid || ( ! isset( $awards[ $aid ] ) && 'manage' !== $view ) ) {
		$aid = $awards ? (int) key( $awards ) : 0;
	}
	$edit = trp_can( 'roster', 'edit' );

	trp_aw_styles();
	echo '<div class="wrap trp-aw">';
	echo '<h1 class="wp-heading-inline">' . esc_html__( 'Awards', 'troop_press' ) . '</h1>';
	echo '<hr class="wp-header-end">';
	trp_admin_render_notices();

	// Tabs: one per award, then Manage.
	echo '<nav class="nav-tab-wrapper">';
	foreach ( $awards as $id => $a ) {
		$on = 'manage' !== $view && $id === $aid;
		echo '<a class="nav-tab' . ( $on ? ' nav-tab-active' : '' ) . '" href="' . esc_url( trp_aw_url( array( 'award' => $id ) ) ) . '">' . esc_html( $a['name'] ) . '</a>';
	}
	if ( $edit ) {
		echo '<a class="nav-tab' . ( 'manage' === $view ? ' nav-tab-active' : '' ) . '" href="' . esc_url( trp_aw_url( array( 'view' => 'manage' ) ) ) . '">' . esc_html__( 'Manage awards', 'troop_press' ) . '</a>';
	}
	echo '</nav>';

	if ( 'manage' === $view && $edit ) {
		trp_aw_render_manage( $aid );
	} elseif ( ! $aid ) {
		echo '<p>' . esc_html__( 'No awards yet.', 'troop_press' ) . '</p>';
	} elseif ( $scout ) {
		trp_aw_render_scout( $awards[ $aid ], $scout, $edit );
	} else {
		trp_aw_render_grid( $awards[ $aid ], $all, $edit );
	}
	echo '</div>';
}

/**
 * The grid for one award.
 *
 * @param array $award Award row.
 * @param bool  $all   Every active scout.
 * @param bool  $edit  Can edit.
 */
function trp_aw_render_grid( $award, $all, $edit ) {
	global $wpdb;
	$aid    = (int) $award['id'];
	$reqs   = trp_aw_reqs( $aid );
	$rows   = trp_aw_grid( $aid, $all );
	$labels = trp_aw_status_labels();
	$counts = array_count_values( wp_list_pluck( $rows, 'status' ) );

	if ( $award['description'] ) {
		echo '<p class="description">' . esc_html( $award['description'] );
		if ( $award['order_url'] ) {
			echo ' <a href="' . esc_url( $award['order_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Order awards', 'troop_press' ) . '</a>';
		}
		echo '</p>';
	}

	// Filters and a summary of where scouts stand.
	echo '<p class="trp-aw-filters">';
	echo '<a href="' . esc_url( trp_aw_url( array( 'award' => $aid ) ) ) . '"' . ( $all ? '' : ' class="current"' ) . '>' . esc_html__( 'Started', 'troop_press' ) . '</a> | ';
	echo '<a href="' . esc_url( trp_aw_url( array( 'award' => $aid, 'all' => 1 ) ) ) . '"' . ( $all ? ' class="current"' : '' ) . '>' . esc_html__( 'All current scouts', 'troop_press' ) . '</a>';
	$bits = array();
	foreach ( array( 'working', 'ready', 'completed', 'ordered', 'presented' ) as $k ) {
		if ( ! empty( $counts[ $k ] ) ) {
			$bits[] = '<span class="trp-aw-st trp-aw-st-' . esc_attr( $k ) . '">' . esc_html( $labels[ $k ] ) . ': ' . (int) $counts[ $k ] . '</span>';
		}
	}
	if ( $bits ) {
		echo ' &nbsp; ' . implode( ' ', $bits ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	echo '</p>';

	if ( $edit ) {
		// Start a scout: active youth not on the list yet.
		$P     = $wpdb->prefix;
		$youth = $wpdb->get_results( "SELECT id, first_name, goes_by, last_name FROM {$P}trp_roster WHERE member_type = 'youth' AND status = 'active' ORDER BY last_name, first_name", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-aw-start">
			<input type="hidden" name="action" value="trp_aw_start">
			<input type="hidden" name="award_id" value="<?php echo (int) $aid; ?>">
			<?php wp_nonce_field( 'trp_aw_start' ); ?>
			<label for="trp-aw-start-who"><?php esc_html_e( 'Start a scout on this award:', 'troop_press' ); ?></label>
			<select name="roster_id" id="trp-aw-start-who" required>
				<option value=""><?php esc_html_e( '— Choose —', 'troop_press' ); ?></option>
				<?php foreach ( (array) $youth as $y ) : ?>
					<?php
					if ( isset( $rows[ (int) $y['id'] ] ) && ( $rows[ (int) $y['id'] ]['scout'] || $rows[ (int) $y['id'] ]['done'] ) ) {
						continue;
					}
					?>
					<option value="<?php echo (int) $y['id']; ?>"><?php echo esc_html( trp_aw_person_name( $y ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Start', 'troop_press' ); ?></button>
		</form>
		<?php
	}

	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No scouts have started this award yet.', 'troop_press' ) . '</p>';
		return;
	}

	// Section bands over the requirement columns.
	$sections = array();
	foreach ( $reqs as $r ) {
		$s = (string) $r['section'];
		if ( $sections && end( $sections )['name'] === $s ) {
			++$sections[ count( $sections ) - 1 ]['span'];
		} else {
			$sections[] = array(
				'name' => $s,
				'span' => 1,
			);
		}
	}
	?>
	<div class="trp-aw-gridwrap">
	<table class="widefat trp-aw-grid">
		<thead>
			<tr class="trp-aw-sections">
				<th colspan="3"></th>
				<?php foreach ( $sections as $s ) : ?>
					<th colspan="<?php echo (int) $s['span']; ?>"><?php echo esc_html( $s['name'] ); ?></th>
				<?php endforeach; ?>
				<th colspan="3"></th>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Scout', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Status', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Done', 'troop_press' ); ?></th>
				<?php foreach ( $reqs as $r ) : ?>
					<th class="trp-aw-req" title="<?php echo esc_attr( $r['text'] ); ?>"><?php echo esc_html( $r['code'] ); ?></th>
				<?php endforeach; ?>
				<th><?php esc_html_e( 'Completed', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Ordered', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Presented', 'troop_press' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $rows as $rid => $p ) : ?>
			<?php $s = $p['scout']; ?>
			<tr class="<?php echo 'youth' !== $p['member_type'] || 'active' !== $p['roster_status'] ? 'trp-aw-inactive' : ''; ?>">
				<td class="trp-aw-name">
					<a href="<?php echo esc_url( trp_aw_url( array( 'award' => $aid, 'scout' => $rid ) ) ); ?>"><?php echo esc_html( trp_aw_person_name( $p ) ); ?></a>
				</td>
				<td><span class="trp-aw-st trp-aw-st-<?php echo esc_attr( $p['status'] ); ?>"><?php echo esc_html( $labels[ $p['status'] ] ); ?></span></td>
				<td class="trp-aw-count"><?php echo (int) $p['count'] . '/' . count( $reqs ); ?></td>
				<?php foreach ( $reqs as $qid => $r ) : ?>
					<?php
					$d = $p['done'][ $qid ] ?? null;
					if ( $d && $d['done_on'] ) {
						$tip = array( trp_profile_date( $d['done_on'] ) );
						if ( $d['signed_by'] ) {
							/* translators: %s: name */
							$tip[] = sprintf( __( 'signed off by %s', 'troop_press' ), $d['signed_by'] );
						}
						if ( $d['note'] ) {
							$tip[] = $d['note'];
						}
						echo '<td class="trp-aw-cell is-done" title="' . esc_attr( $r['code'] . ': ' . implode( ' · ', $tip ) ) . '">✓</td>';
					} elseif ( $d ) {
						echo '<td class="trp-aw-cell is-part" title="' . esc_attr( $r['code'] . ': ' . __( 'in progress', 'troop_press' ) . ( $d['note'] ? ' · ' . $d['note'] : '' ) ) . '">•</td>';
					} else {
						echo '<td class="trp-aw-cell"></td>';
					}
					?>
				<?php endforeach; ?>
				<td><?php echo esc_html( $s ? trp_aw_short( $s['completed_on'] ) : '' ); ?></td>
				<td><?php echo esc_html( $s ? trp_aw_short( $s['ordered_on'] ) : '' ); ?></td>
				<td><?php echo esc_html( $s ? trp_aw_short( $s['presented_on'] ) : '' ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>
	<p class="description"><?php esc_html_e( '✓ done (hover for the date and who signed off) · • started, no date yet. Click a name to record requirements.', 'troop_press' ); ?></p>
	<?php
}

/**
 * One scout on one award.
 *
 * @param array $award     Award row.
 * @param int   $roster_id Scout.
 * @param bool  $edit      Can edit.
 */
function trp_aw_render_scout( $award, $roster_id, $edit ) {
	global $wpdb;
	$P      = $wpdb->prefix;
	$aid    = (int) $award['id'];
	$person = $wpdb->get_row( $wpdb->prepare( "SELECT id, first_name, goes_by, last_name FROM {$P}trp_roster WHERE id = %d", $roster_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $person ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Record not found.', 'troop_press' ) . '</p></div>';
		return;
	}
	$reqs   = trp_aw_reqs( $aid );
	$done   = trp_aw_done_for( $aid, $roster_id );
	$scout  = trp_aw_scout( $aid, $roster_id );
	$events = trp_aw_attended_events( $roster_id );
	$n      = 0;
	foreach ( $done as $qid => $d ) {
		if ( isset( $reqs[ $qid ] ) && $d['done_on'] ) {
			++$n;
		}
	}
	$status = trp_aw_status( $scout, $n, count( $reqs ) );
	$labels = trp_aw_status_labels();
	$dis    = $edit ? '' : ' disabled';
	$today  = current_time( 'Y-m-d' );

	// Names used before, to pick from for "signed off by".
	$signers = $wpdb->get_col( 'SELECT DISTINCT signed_by FROM ' . trp_aw_table( 'done' ) . " WHERE signed_by <> '' UNION SELECT DISTINCT counselor FROM " . trp_aw_table( 'scouts' ) . " WHERE counselor <> ''" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	?>
	<p><a href="<?php echo esc_url( trp_aw_url( array( 'award' => $aid ) ) ); ?>">← <?php echo esc_html( $award['name'] ); ?></a></p>
	<h2>
		<?php echo esc_html( trim( ( $person['goes_by'] ? $person['goes_by'] : $person['first_name'] ) . ' ' . $person['last_name'] ) ); ?>
		<span class="trp-aw-st trp-aw-st-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $labels[ $status ] ); ?></span>
		<small><?php echo (int) $n . '/' . count( $reqs ); ?> · <a href="<?php echo esc_url( trp_profile_url( $roster_id ) ); ?>"><?php esc_html_e( 'Profile', 'troop_press' ); ?></a></small>
	</h2>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_aw_save_scout">
		<input type="hidden" name="award_id" value="<?php echo (int) $aid; ?>">
		<input type="hidden" name="roster_id" value="<?php echo (int) $roster_id; ?>">
		<?php wp_nonce_field( 'trp_aw_scout_' . $aid . '_' . $roster_id ); ?>
		<datalist id="trp-aw-signers">
			<?php foreach ( (array) $signers as $s ) : ?>
				<option value="<?php echo esc_attr( $s ); ?>"></option>
			<?php endforeach; ?>
		</datalist>

		<table class="widefat trp-aw-reqs">
			<thead><tr>
				<th style="width:5em"><?php esc_html_e( 'Req.', 'troop_press' ); ?></th>
				<th><?php esc_html_e( 'Requirement', 'troop_press' ); ?></th>
				<th style="width:10em"><?php esc_html_e( 'Done', 'troop_press' ); ?></th>
				<th style="width:12em"><?php esc_html_e( 'Signed off by', 'troop_press' ); ?></th>
				<th style="width:16em"><?php esc_html_e( 'Campout (optional)', 'troop_press' ); ?></th>
				<th style="width:16em"><?php esc_html_e( 'Note', 'troop_press' ); ?></th>
			</tr></thead>
			<tbody>
			<?php
			$section = null;
			foreach ( $reqs as $qid => $r ) :
				$d = $done[ $qid ] ?? array();
				if ( (string) $r['section'] !== $section ) {
					$section = (string) $r['section'];
					if ( '' !== $section ) {
						echo '<tr class="trp-aw-section"><th colspan="6">' . esc_html( $section ) . '</th></tr>';
					}
				}
				$f = 'req[' . (int) $qid . ']';
				?>
				<tr class="<?php echo ! empty( $d['done_on'] ) ? 'is-done' : ''; ?>">
					<td><strong><?php echo esc_html( $r['code'] ); ?></strong></td>
					<td class="trp-aw-text"><?php echo esc_html( $r['text'] ); ?></td>
					<td><input type="date" name="<?php echo esc_attr( $f ); ?>[done_on]" value="<?php echo esc_attr( $d['done_on'] ?? '' ); ?>" max="<?php echo esc_attr( $today ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>></td>
					<td><input type="text" name="<?php echo esc_attr( $f ); ?>[signed_by]" value="<?php echo esc_attr( $d['signed_by'] ?? '' ); ?>" maxlength="100" list="trp-aw-signers" placeholder="<?php echo esc_attr( $scout['counselor'] ?? '' ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>></td>
					<td>
						<select name="<?php echo esc_attr( $f ); ?>[event_id]"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
							<option value=""><?php esc_html_e( '—', 'troop_press' ); ?></option>
							<?php
							$cur = (int) ( $d['event_id'] ?? 0 );
							if ( $cur && ! isset( $events[ $cur ] ) ) {
								// Linked before, but no longer on their attendance.
								echo '<option value="' . (int) $cur . '" selected>' . esc_html( ( $d['event_title'] ?? '#' . $cur ) . ( ! empty( $d['event_date'] ) ? ' (' . trp_aw_short( $d['event_date'] ) . ')' : '' ) ) . '</option>';
							}
							foreach ( $events as $eid => $e ) {
								echo '<option value="' . (int) $eid . '"' . selected( $cur, $eid, false ) . '>' . esc_html( $e['title'] . ' (' . trp_aw_short( $e['start_date'] ) . ')' ) . '</option>';
							}
							?>
						</select>
					</td>
					<td><input type="text" name="<?php echo esc_attr( $f ); ?>[note]" value="<?php echo esc_attr( $d['note'] ?? '' ); ?>" maxlength="255"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( ! $events ) : ?>
			<p class="description"><?php esc_html_e( 'No attended campouts on record to link.', 'troop_press' ); ?></p>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Award', 'troop_press' ); ?></h3>
		<div class="trp-aw-dates">
			<label><?php esc_html_e( 'Counselor', 'troop_press' ); ?><br><input type="text" name="scout[counselor]" value="<?php echo esc_attr( $scout['counselor'] ?? '' ); ?>" maxlength="100" list="trp-aw-signers"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>></label>
			<?php
			$dates = array(
				'started_on'   => __( 'Started', 'troop_press' ),
				'completed_on' => __( 'Completed', 'troop_press' ),
				'ordered_on'   => __( 'Ordered', 'troop_press' ),
				'presented_on' => __( 'Presented', 'troop_press' ),
			);
			foreach ( $dates as $k => $label ) :
				?>
				<label><?php echo esc_html( $label ); ?><br><input type="date" name="scout[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $scout[ $k ] ?? '' ); ?>"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>></label>
			<?php endforeach; ?>
			<label class="trp-aw-note"><?php esc_html_e( 'Note', 'troop_press' ); ?><br><textarea name="scout[note]" rows="2"<?php echo $dis; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_textarea( $scout['note'] ?? '' ); ?></textarea></label>
		</div>
		<?php if ( 'ready' === $status ) : ?>
			<p class="trp-aw-hint"><?php esc_html_e( 'Every requirement is done. Enter the Completed date, then order the award.', 'troop_press' ); ?>
				<?php if ( $award['order_url'] ) : ?>
					<a href="<?php echo esc_url( $award['order_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Order awards', 'troop_press' ); ?></a>
				<?php endif; ?>
			</p>
		<?php endif; ?>
		<?php if ( $edit ) : ?>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'troop_press' ); ?></button>
			<span class="description"><?php esc_html_e( 'Clear a row (date, name, campout and note) to remove it.', 'troop_press' ); ?></span></p>
		<?php endif; ?>
	</form>

	<?php if ( $edit && ( $scout || $done ) ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Remove this scout from the award, with every requirement recorded for it?', 'troop_press' ) ) ); ?>);">
			<input type="hidden" name="action" value="trp_aw_remove_scout">
			<input type="hidden" name="award_id" value="<?php echo (int) $aid; ?>">
			<input type="hidden" name="roster_id" value="<?php echo (int) $roster_id; ?>">
			<?php wp_nonce_field( 'trp_aw_remove_' . $aid . '_' . $roster_id ); ?>
			<p><button type="submit" class="button-link trp-aw-remove"><?php esc_html_e( 'Remove from this award', 'troop_press' ); ?></button></p>
		</form>
	<?php endif; ?>
	<?php
}

/**
 * Manage awards: add one, edit one and its requirements.
 *
 * @param int $aid Award being edited.
 */
function trp_aw_render_manage( $aid ) {
	$all   = trp_aw_awards( false );
	$award = $aid && isset( $all[ $aid ] ) ? $all[ $aid ] : ( $all ? reset( $all ) : null );
	?>
	<p>
		<?php esc_html_e( 'Edit:', 'troop_press' ); ?>
		<?php foreach ( $all as $id => $a ) : ?>
			<a href="<?php echo esc_url( trp_aw_url( array( 'view' => 'manage', 'award' => $id ) ) ); ?>"<?php echo $award && (int) $award['id'] === $id ? ' class="current" style="font-weight:600"' : ''; ?>><?php echo esc_html( $a['name'] . ( $a['active'] ? '' : ' (' . __( 'retired', 'troop_press' ) . ')' ) ); ?></a> &nbsp;
		<?php endforeach; ?>
	</p>

	<?php if ( $award ) : ?>
		<?php
		$reqs = trp_aw_reqs( (int) $award['id'], false );
		$max  = $reqs ? max( wp_list_pluck( $reqs, 'sort' ) ) : 0;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="trp_aw_save_award">
			<input type="hidden" name="award_id" value="<?php echo (int) $award['id']; ?>">
			<?php wp_nonce_field( 'trp_aw_award_' . (int) $award['id'] ); ?>
			<table class="form-table" role="presentation">
				<tr><th><label for="trp-aw-name"><?php esc_html_e( 'Name', 'troop_press' ); ?></label></th><td><input type="text" id="trp-aw-name" name="name" class="regular-text" maxlength="150" required value="<?php echo esc_attr( $award['name'] ); ?>"></td></tr>
				<tr><th><label for="trp-aw-desc"><?php esc_html_e( 'Description', 'troop_press' ); ?></label></th><td><textarea id="trp-aw-desc" name="description" class="large-text" rows="2"><?php echo esc_textarea( $award['description'] ); ?></textarea></td></tr>
				<tr><th><label for="trp-aw-order"><?php esc_html_e( 'Where to order', 'troop_press' ); ?></label></th><td><input type="url" id="trp-aw-order" name="order_url" class="regular-text" maxlength="255" value="<?php echo esc_attr( $award['order_url'] ); ?>" placeholder="https://"></td></tr>
				<tr><th><?php esc_html_e( 'Order', 'troop_press' ); ?></th><td><input type="number" name="sort" value="<?php echo (int) $award['sort']; ?>" style="width:6em"> <label><input type="checkbox" name="active" value="1"<?php checked( (int) $award['active'] ); ?>> <?php esc_html_e( 'In use (shows as a tab)', 'troop_press' ); ?></label></td></tr>
			</table>

			<h3><?php esc_html_e( 'Requirements', 'troop_press' ); ?></h3>
			<table class="widefat trp-aw-edit">
				<thead><tr>
					<th style="width:6em"><?php esc_html_e( 'Code', 'troop_press' ); ?></th>
					<th style="width:12em"><?php esc_html_e( 'Section', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Text', 'troop_press' ); ?></th>
					<th style="width:5em"><?php esc_html_e( 'Order', 'troop_press' ); ?></th>
					<th style="width:5em"><?php esc_html_e( 'In use', 'troop_press' ); ?></th>
				</tr></thead>
				<tbody>
				<?php
				$i = 0;
				foreach ( $reqs as $qid => $r ) :
					?>
					<tr class="<?php echo (int) $r['active'] ? '' : 'trp-aw-inactive'; ?>">
						<td><input type="hidden" name="reqs[<?php echo (int) $i; ?>][id]" value="<?php echo (int) $qid; ?>"><input type="text" name="reqs[<?php echo (int) $i; ?>][code]" value="<?php echo esc_attr( $r['code'] ); ?>" maxlength="20" required style="width:100%"></td>
						<td><input type="text" name="reqs[<?php echo (int) $i; ?>][section]" value="<?php echo esc_attr( $r['section'] ); ?>" maxlength="100" style="width:100%"></td>
						<td><textarea name="reqs[<?php echo (int) $i; ?>][text]" rows="2" style="width:100%"><?php echo esc_textarea( $r['text'] ); ?></textarea></td>
						<td><input type="number" name="reqs[<?php echo (int) $i; ?>][sort]" value="<?php echo (int) $r['sort']; ?>" style="width:100%"></td>
						<td><input type="checkbox" name="reqs[<?php echo (int) $i; ?>][active]" value="1"<?php checked( (int) $r['active'] ); ?>></td>
					</tr>
					<?php
					++$i;
				endforeach;
				for ( $k = 1; $k <= 3; $k++, $i++ ) :
					?>
					<tr class="trp-aw-new">
						<td><input type="text" name="reqs[<?php echo (int) $i; ?>][code]" maxlength="20" placeholder="<?php esc_attr_e( 'new', 'troop_press' ); ?>" style="width:100%"></td>
						<td><input type="text" name="reqs[<?php echo (int) $i; ?>][section]" maxlength="100" style="width:100%"></td>
						<td><textarea name="reqs[<?php echo (int) $i; ?>][text]" rows="2" style="width:100%"></textarea></td>
						<td><input type="number" name="reqs[<?php echo (int) $i; ?>][sort]" value="<?php echo (int) ( $max + 10 * $k ); ?>" style="width:100%"></td>
						<td><input type="hidden" name="reqs[<?php echo (int) $i; ?>][active]" value="1"></td>
					</tr>
				<?php endfor; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Untick "In use" to retire a requirement: what scouts already recorded for it is kept but no longer counts. Save adds up to three new requirements at a time.', 'troop_press' ); ?></p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save award', 'troop_press' ); ?></button></p>
		</form>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Add an award', 'troop_press' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="trp_aw_add_award">
		<?php wp_nonce_field( 'trp_aw_add_award' ); ?>
		<input type="text" name="name" maxlength="150" required class="regular-text" placeholder="<?php esc_attr_e( 'e.g. National Outdoor Award', 'troop_press' ); ?>">
		<button type="submit" class="button"><?php esc_html_e( 'Add', 'troop_press' ); ?></button>
	</form>
	<?php
}

/* ----- Handlers ----- */

/** Deny unless the user can edit the roster. */
function trp_aw_require_edit() {
	if ( ! trp_can( 'roster', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
}

/** Start a scout from the grid. */
function trp_aw_handle_start() {
	trp_aw_require_edit();
	check_admin_referer( 'trp_aw_start' );
	$aid = isset( $_POST['award_id'] ) ? absint( $_POST['award_id'] ) : 0;
	$rid = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0;
	if ( $aid && $rid && trp_aw_award( $aid ) ) {
		trp_aw_start( $aid, $rid );
		wp_safe_redirect( trp_aw_url( array( 'award' => $aid, 'scout' => $rid ) ) );
		exit;
	}
	wp_safe_redirect( trp_aw_url( array( 'award' => $aid ) ) );
	exit;
}
add_action( 'admin_post_trp_aw_start', 'trp_aw_handle_start' );

/** Save one scout's requirements and award dates. */
function trp_aw_handle_save_scout() {
	trp_aw_require_edit();
	$aid = isset( $_POST['award_id'] ) ? absint( $_POST['award_id'] ) : 0;
	$rid = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0;
	check_admin_referer( 'trp_aw_scout_' . $aid . '_' . $rid );
	$back = trp_aw_url( array( 'award' => $aid, 'scout' => $rid ) );
	if ( ! $aid || ! $rid || ! trp_aw_award( $aid ) ) {
		wp_safe_redirect( trp_aw_url() );
		exit;
	}

	$reqs    = trp_aw_reqs( $aid );
	$today   = current_time( 'Y-m-d' );
	$bad     = array();
	$changed = 0;
	$posted  = isset( $_POST['req'] ) && is_array( $_POST['req'] ) ? wp_unslash( $_POST['req'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitized below.
	foreach ( $posted as $qid => $f ) {
		$qid = absint( $qid );
		if ( ! isset( $reqs[ $qid ] ) || ! is_array( $f ) ) {
			continue;
		}
		$date = trp_aw_post_date( $f['done_on'] ?? '' );
		if ( false === $date || ( $date && $date > $today ) ) {
			$bad[] = $reqs[ $qid ]['code'];
			continue;
		}
		$r = trp_aw_save_done(
			$rid,
			$qid,
			array(
				'done_on'   => $date,
				'signed_by' => sanitize_text_field( (string) ( $f['signed_by'] ?? '' ) ),
				'note'      => sanitize_text_field( (string) ( $f['note'] ?? '' ) ),
				'event_id'  => absint( $f['event_id'] ?? 0 ),
			)
		);
		if ( in_array( $r, array( 'saved', 'cleared' ), true ) ) {
			++$changed;
		} elseif ( 'error' === $r ) {
			$bad[] = $reqs[ $qid ]['code'];
		}
	}

	$s    = isset( $_POST['scout'] ) && is_array( $_POST['scout'] ) ? wp_unslash( $_POST['scout'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
	$data = array(
		'counselor' => sanitize_text_field( (string) ( $s['counselor'] ?? '' ) ),
		'note'      => sanitize_textarea_field( (string) ( $s['note'] ?? '' ) ),
	);
	foreach ( array( 'started_on', 'completed_on', 'ordered_on', 'presented_on' ) as $k ) {
		$v = trp_aw_post_date( $s[ $k ] ?? '' );
		if ( false === $v ) {
			$bad[] = $k;
		} else {
			$data[ $k ] = $v;
		}
	}
	$have = trp_aw_scout( $aid, $rid );
	if ( $have || $changed || array_filter( $data ) ) {
		trp_aw_save_scout( $aid, $rid, $data );
	}

	if ( $bad ) {
		/* translators: %s: requirement codes */
		trp_aw_flash( 'error', sprintf( __( 'Not saved (check the dates): %s', 'troop_press' ), implode( ', ', $bad ) ) );
	} else {
		trp_aw_flash( 'success', __( 'Saved.', 'troop_press' ) );
	}
	wp_safe_redirect( $back );
	exit;
}
add_action( 'admin_post_trp_aw_save_scout', 'trp_aw_handle_save_scout' );

/** Remove a scout from an award (their requirement records for it too). */
function trp_aw_handle_remove_scout() {
	global $wpdb;
	trp_aw_require_edit();
	$aid = isset( $_POST['award_id'] ) ? absint( $_POST['award_id'] ) : 0;
	$rid = isset( $_POST['roster_id'] ) ? absint( $_POST['roster_id'] ) : 0;
	check_admin_referer( 'trp_aw_remove_' . $aid . '_' . $rid );
	$req_ids = array_map( 'intval', array_keys( trp_aw_reqs( $aid, false ) ) );
	if ( $req_ids ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . trp_aw_table( 'done' ) . ' WHERE roster_id = %d AND req_id IN (' . implode( ',', $req_ids ) . ')', $rid ) );
	}
	$wpdb->delete( trp_aw_table( 'scouts' ), array( 'award_id' => $aid, 'roster_id' => $rid ), array( '%d', '%d' ) );
	trp_aw_flash( 'success', __( 'Removed from the award.', 'troop_press' ) );
	wp_safe_redirect( trp_aw_url( array( 'award' => $aid ) ) );
	exit;
}
add_action( 'admin_post_trp_aw_remove_scout', 'trp_aw_handle_remove_scout' );

/** Save an award and its requirements (Manage). */
function trp_aw_handle_save_award() {
	trp_aw_require_edit();
	$aid = isset( $_POST['award_id'] ) ? absint( $_POST['award_id'] ) : 0;
	check_admin_referer( 'trp_aw_award_' . $aid );
	if ( ! trp_aw_award( $aid ) ) {
		wp_safe_redirect( trp_aw_url( array( 'view' => 'manage' ) ) );
		exit;
	}
	trp_aw_save_award(
		array(
			'id'          => $aid,
			'name'        => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'description' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			'order_url'   => isset( $_POST['order_url'] ) ? esc_url_raw( wp_unslash( $_POST['order_url'] ) ) : '',
			'sort'        => isset( $_POST['sort'] ) ? intval( $_POST['sort'] ) : 0,
			'active'      => ! empty( $_POST['active'] ),
		)
	);
	$have = trp_aw_reqs( $aid, false );
	$rows = isset( $_POST['reqs'] ) && is_array( $_POST['reqs'] ) ? wp_unslash( $_POST['reqs'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$id   = absint( $r['id'] ?? 0 );
		$code = sanitize_text_field( (string) ( $r['code'] ?? '' ) );
		if ( $id && ! isset( $have[ $id ] ) ) {
			continue; // Not this award's.
		}
		if ( '' === $code ) {
			continue; // A blank new row (an existing one needs its code: the field is required).
		}
		trp_aw_save_req(
			array(
				'id'       => $id,
				'award_id' => $aid,
				'code'     => $code,
				'section'  => sanitize_text_field( (string) ( $r['section'] ?? '' ) ),
				'text'     => sanitize_textarea_field( (string) ( $r['text'] ?? '' ) ),
				'sort'     => intval( $r['sort'] ?? 0 ),
				'active'   => ! empty( $r['active'] ),
			)
		);
	}
	trp_aw_flash( 'success', __( 'Award saved.', 'troop_press' ) );
	wp_safe_redirect( trp_aw_url( array( 'view' => 'manage', 'award' => $aid ) ) );
	exit;
}
add_action( 'admin_post_trp_aw_save_award', 'trp_aw_handle_save_award' );

/** Add an award (Manage). */
function trp_aw_handle_add_award() {
	trp_aw_require_edit();
	check_admin_referer( 'trp_aw_add_award' );
	$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
	$max  = 0;
	foreach ( trp_aw_awards( false ) as $a ) {
		$max = max( $max, (int) $a['sort'] );
	}
	$id = trp_aw_save_award(
		array(
			'name' => $name,
			'sort' => $max + 10,
		)
	);
	if ( $id ) {
		trp_aw_flash( 'success', __( 'Award added. Add its requirements below.', 'troop_press' ) );
	} else {
		trp_aw_flash( 'error', __( 'Enter a name for the award.', 'troop_press' ) );
	}
	wp_safe_redirect( trp_aw_url( array( 'view' => 'manage', 'award' => $id ) ) );
	exit;
}
add_action( 'admin_post_trp_aw_add_award', 'trp_aw_handle_add_award' );

/* ----- Profile card ----- */

/**
 * Awards card on the profile: each award the person started, with progress
 * and dates. Editors can start a youth member on an award.
 *
 * @param array $person Roster row.
 */
function trp_profile_awards_card( $person ) {
	$id     = (int) $person['id'];
	$mine   = trp_aw_for_person( $id );
	$edit   = trp_can( 'roster', 'edit' );
	$awards = trp_aw_awards();
	$labels = trp_aw_status_labels();
	$can_start = $edit && 'youth' === $person['member_type'] && array_diff_key( $awards, $mine );
	if ( ! $mine && ! $can_start ) {
		return;
	}
	?>
	<section class="trp-profile-card trp-profile-awards">
		<h2><?php esc_html_e( 'Awards', 'troop_press' ); ?></h2>
		<?php if ( ! $mine ) : ?>
			<p class="trp-profile-empty"><?php esc_html_e( 'None started.', 'troop_press' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Award', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Requirements', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Status', 'troop_press' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $mine as $aid => $m ) : ?>
					<?php
					$s     = $m['scout'];
					$dates = array();
					if ( $s ) {
						foreach ( array(
							'completed_on' => __( 'completed %s', 'troop_press' ),
							'ordered_on'   => __( 'ordered %s', 'troop_press' ),
							'presented_on' => __( 'presented %s', 'troop_press' ),
						) as $k => $fmt ) {
							if ( $s[ $k ] ) {
								$dates[] = sprintf( $fmt, trp_profile_date( $s[ $k ] ) );
							}
						}
					}
					?>
					<tr>
						<td><a href="<?php echo esc_url( trp_aw_url( array( 'award' => $aid, 'scout' => $id ) ) ); ?>"><?php echo esc_html( $m['award']['name'] ); ?></a></td>
						<td><?php echo (int) $m['count'] . '/' . (int) $m['total']; ?></td>
						<td>
							<span class="trp-aw-st trp-aw-st-<?php echo esc_attr( $m['status'] ); ?>"><?php echo esc_html( $labels[ $m['status'] ] ); ?></span>
							<?php if ( $dates ) : ?>
								<br><small><?php echo esc_html( implode( ' · ', $dates ) ); ?></small>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php if ( $can_start ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-profile-noprint" style="margin-top:8px">
				<input type="hidden" name="action" value="trp_aw_start">
				<input type="hidden" name="roster_id" value="<?php echo (int) $id; ?>">
				<?php wp_nonce_field( 'trp_aw_start' ); ?>
				<select name="award_id" required>
					<?php foreach ( array_diff_key( $awards, $mine ) as $aid => $a ) : ?>
						<option value="<?php echo (int) $aid; ?>"><?php echo esc_html( $a['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Start award', 'troop_press' ); ?></button>
			</form>
		<?php endif; ?>
	</section>
	<?php
	trp_aw_styles();
}

/** Styles for the Awards page and profile card (printed once). */
function trp_aw_styles() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	?>
	<style>
		.trp-aw-filters .current { font-weight: 600; color: #000; }
		.trp-aw-start { margin: 8px 0 12px; }
		.trp-aw-gridwrap { overflow-x: auto; }
		.trp-aw-grid th, .trp-aw-grid td { padding: 6px 8px; white-space: nowrap; }
		.trp-aw-grid .trp-aw-sections th { font-size: 11px; text-align: center; color: #50575e; border-bottom: 1px solid #c3c4c7; border-left: 1px solid #dcdcde; }
		.trp-aw-grid .trp-aw-req { text-align: center; cursor: help; font-size: 12px; }
		.trp-aw-cell { text-align: center; border-left: 1px solid #f0f0f1; }
		.trp-aw-cell.is-done { background: #e6f4ea; color: #00753a; font-weight: 600; cursor: help; }
		.trp-aw-cell.is-part { background: #fcf9e8; color: #996800; cursor: help; }
		.trp-aw-grid tbody tr:hover td { background-color: #f6f7f7; }
		.trp-aw-grid tbody tr:hover td.is-done { background: #d4ecdb; }
		.trp-aw-count { text-align: right; }
		.trp-aw-inactive td, .trp-aw-inactive td a { color: #8c8f94; }
		.trp-aw-st { display: inline-block; padding: 0 6px; border-radius: 3px; font-size: 11px; line-height: 18px; background: #f0f0f1; color: #50575e; vertical-align: middle; }
		.trp-aw-st-working { background: #e5f0fa; color: #135e96; }
		.trp-aw-st-ready { background: #fcf0d0; color: #7a5300; }
		.trp-aw-st-completed { background: #fcf0d0; color: #7a5300; }
		.trp-aw-st-ordered { background: #efe6f7; color: #5b2a86; }
		.trp-aw-st-presented { background: #e6f4ea; color: #00753a; }
		.trp-aw-reqs td { vertical-align: top; }
		.trp-aw-reqs input[type=text], .trp-aw-reqs select { width: 100%; }
		.trp-aw-reqs tr.is-done td { background: #f3faf5; }
		.trp-aw-reqs .trp-aw-section th { background: #f6f7f7; font-weight: 600; }
		.trp-aw-text { font-size: 13px; }
		.trp-aw-dates { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-start; }
		.trp-aw-dates .trp-aw-note { flex: 1 1 260px; }
		.trp-aw-dates textarea { width: 100%; }
		.trp-aw-hint { background: #fcf9e8; border-left: 4px solid #dba617; padding: 6px 10px; }
		.trp-aw-remove { color: #b32d2e !important; }
		.trp-aw-edit td { vertical-align: top; }
	</style>
	<?php
}
