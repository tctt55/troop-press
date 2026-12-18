<?php
/**
 * TroopPress > POR > Bulk Assign: drag scouts onto positions for a term.
 *
 * Scouts are dragged from the list on the left onto a position (a scout can
 * hold several positions, so they stay in the list). Cards can be dragged
 * between positions, reordered within a position, or removed with ×. Every
 * change is saved straight away by AJAX into trp_assignments, using the same
 * rules as the Assignments form (trp_admin_validate_assignment).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TRP_AB_SLUG = 'trp-assignment-board';

function trp_ab_page_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=' . TRP_AB_SLUG ) );
}

/**
 * Tabs that are not entities, keyed like entity keys (page slug minus "trp-").
 * Used by trp_admin_render_group_tabs().
 *
 * @return string[] key => tab label.
 */
function trp_admin_extra_tabs() {
	return apply_filters(
		'trp_admin_extra_tabs',
		array(
			'assignment-board' => __( 'Bulk Assign', 'troop_press' ),
		)
	);
}

/* ----- Menu ----- */

function trp_ab_menu() {
	$hook = add_submenu_page(
		'trp-' . key( trp_admin_entities() ),
		__( 'Bulk Assign', 'troop_press' ),
		__( 'Bulk Assign', 'troop_press' ),
		// trp_admin_capability(), (permissions by position, 1.24.0)
		trp_cap( 'por' ),
		TRP_AB_SLUG,
		'trp_ab_render_page'
	);
	add_action( 'load-' . $hook, 'trp_ab_load_page' );
}
add_action( 'admin_menu', 'trp_ab_menu', 20 );

/** The page is hidden from the menu by the POR group, so give it a browser-tab title. */
function trp_ab_load_page() {
	global $title;
	$title = __( 'Bulk Assign', 'troop_press' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
}

/** Keep the POR menu item highlighted on this page. */
function trp_ab_parent_file( $parent_file ) {
	global $submenu_file;
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( TRP_AB_SLUG === $page ) {
		$group = trp_admin_group_of( 'assignment-board' );
		if ( $group ) {
			$submenu_file = 'trp-' . $group['keys'][0]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}
	return $parent_file;
}
add_filter( 'parent_file', 'trp_ab_parent_file', 20 );

/* ----- Data helpers ----- */

/**
 * Terms for the board: the usual list plus older terms, so past terms
 * can be filled in too.
 *
 * @return string[] start => label, newest first.
 */
function trp_ab_term_options() {
	$options = trp_term_options();
	if ( ! $options ) {
		return $options;
	}
	$term = trp_term_for_date( min( array_keys( $options ) ) );
	for ( $i = 0; $i < 20; $i++ ) {
		$term = trp_term_shift( $term, -1 );
		if ( ! isset( $options[ $term['start'] ] ) ) {
			$options[ $term['start'] ] = $term['label'];
		}
	}
	krsort( $options );
	foreach ( $options as $start => $label ) {
		$options[ $start ] = trp_term_option_label( $start, $label );
	}
	return $options;
}

/**
 * Whether cards in a position get a patrol dropdown (Patrol Leader,
 * Troop Guide and their sub-positions).
 *
 * @param int $position_id Position.
 * @return bool
 */
function trp_ab_position_uses_patrol( $position_id ) {
	global $wpdb;
	$table = $wpdb->prefix . 'trp_positions';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT p.title, p.abbreviation, pp.title AS parent_title, pp.abbreviation AS parent_abbr FROM {$table} p LEFT JOIN {$table} pp ON pp.id = p.parent_id WHERE p.id = %d", $position_id ), ARRAY_A );
	if ( ! $row ) {
		return false;
	}
	$keys = apply_filters( 'trp_board_patrol_positions', array( 'PL', 'TG', 'Patrol Leader', 'Troop Guide' ) );
	foreach ( array( 'title', 'abbreviation', 'parent_title', 'parent_abbr' ) as $field ) {
		if ( $row[ $field ] && in_array( $row[ $field ], $keys, true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * One assignment, with the person's name fields.
 *
 * @param int    $id   Assignment ID.
 * @param string $term Term start (must match).
 * @return array|null
 */
function trp_ab_get_assignment( $id, $term ) {
	global $wpdb;
	$a = $wpdb->prefix . 'trp_assignments';
	$r = $wpdb->prefix . 'trp_roster';
	// return $wpdb->get_row( $wpdb->prepare( "SELECT a.*, r.first_name, r.last_name, r.goes_by FROM {$a} a JOIN {$r} r ON r.id = a.roster_id WHERE a.id = %d AND a.term_start = %s", $id, $term ), ARRAY_A );
	// Held in the term: a position not limited to terms counts in every term of its run (includes/ongoing.php).
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	return $wpdb->get_row( $wpdb->prepare( "SELECT a.*, r.first_name, r.last_name, r.goes_by FROM {$a} a JOIN {$r} r ON r.id = a.roster_id WHERE a.id = %d AND ", $id ) . trp_assignment_in_term_sql( $term, 'a' ), ARRAY_A );
}

function trp_ab_display_name( $row ) {
	$first = ! empty( $row['goes_by'] ) ? $row['goes_by'] : $row['first_name'];
	return $first . ' ' . $row['last_name'];
}

function trp_ab_short_date( $date ) {
	return mysql2date( 'M j', $date );
}

/**
 * HTML for an assigned card.
 *
 * @param array $a          Assignment with name fields.
 * @param bool  $use_patrol Show the patrol dropdown.
 * @return string
 */
function trp_ab_card_html( $a, $use_patrol ) {
	static $patrols = null;
	if ( null === $patrols ) {
		$patrols = trp_admin_patrol_options();
	}

	$extras = array();
	if ( $a['note'] ) {
		$extras[] = $a['note'];
	}
	if ( trp_position_is_ongoing( $a['position_id'] ) ) {
		// A run (not limited to terms): since when, and until when if it has ended.
		$since    = $a['start_date'] ? $a['start_date'] : $a['term_start'];
		/* translators: %s: date */
		$extras[] = $a['end_date'] ? mysql2date( 'M Y', $since ) . ' – ' . mysql2date( 'M j, Y', $a['end_date'] ) : sprintf( __( 'Since %s', 'troop_press' ), mysql2date( 'M Y', $since ) );
	} elseif ( $a['start_date'] || $a['end_date'] ) {
		$extras[] = ( $a['start_date'] ? trp_ab_short_date( $a['start_date'] ) : '' ) . ' – ' . ( $a['end_date'] ? trp_ab_short_date( $a['end_date'] ) : '' );
	}

	$name = trp_ab_display_name( $a );
	ob_start();
	?>
	<li class="trp-ab-card" data-id="<?php echo (int) $a['id']; ?>" data-person="<?php echo (int) $a['roster_id']; ?>" data-sort="<?php echo esc_attr( trp_name_sort_key( $a ) ); ?>" data-order="<?php echo (int) $a['sort_order']; ?>">
		<div class="trp-ab-row">
			<span class="trp-ab-name"><?php echo esc_html( $name ); ?></span>
			<a class="trp-ab-edit" href="<?php echo esc_url( trp_admin_url( 'assignments', array( 'action' => 'edit', 'id' => (int) $a['id'] ) ) ); ?>" title="<?php esc_attr_e( 'Edit note, dates and more', 'troop_press' ); ?>">✎</a>
			<button type="button" class="trp-ab-remove" title="<?php esc_attr_e( 'Remove', 'troop_press' ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name */ __( 'Remove %s', 'troop_press' ), $name ) ); ?>">×</button>
		</div>
		<?php if ( $use_patrol || $a['patrol_id'] ) : ?>
			<select class="trp-ab-patrol" data-prev="<?php echo (int) $a['patrol_id']; ?>" aria-label="<?php esc_attr_e( 'Patrol', 'troop_press' ); ?>">
				<option value="0"><?php esc_html_e( '— Patrol —', 'troop_press' ); ?></option>
				<?php foreach ( $patrols as $pid => $label ) : ?>
					<option value="<?php echo (int) $pid; ?>" <?php selected( (int) $pid, (int) $a['patrol_id'] ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>
		<?php if ( $extras ) : ?>
			<span class="trp-ab-extra"><?php echo esc_html( implode( ', ', $extras ) ); ?></span>
		<?php endif; ?>
	</li>
	<?php
	return ob_get_clean();
}

/* ----- AJAX ----- */

function trp_ab_fail( $message = '' ) {
	wp_send_json_error( array( 'message' => $message ? $message : __( 'That change could not be saved. Please try again.', 'troop_press' ) ) );
}

/**
 * Same checks as the Assignments form: one holder for single positions,
 * and no person twice in the same position and term.
 *
 * @return string Error message, or ''.
 */
function trp_ab_check( $term, $position_id, $roster_id, $start, $end, $id ) {
	global $wpdb;
	$a = $wpdb->prefix . 'trp_assignments';
	// if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$a} WHERE term_start = %s AND position_id = %d AND roster_id = %d AND id <> %d", $term, $position_id, $roster_id, $id ) ) ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT a.id FROM {$a} a WHERE a.position_id = %d AND a.roster_id = %d AND a.id <> %d AND ", $position_id, $roster_id, $id ) . trp_assignment_in_term_sql( $term, 'a' ) ) ) {
		return __( 'That scout already holds this position in this term.', 'troop_press' );
	}
	$errors = trp_admin_validate_assignment(
		array(
			'term_start'  => $term,
			'position_id' => $position_id,
			'start_date'  => $start,
			'end_date'    => $end,
		),
		$id
	);
	return $errors ? $errors[0] : '';
}

function trp_ab_ajax() {
	global $wpdb;

	check_ajax_referer( 'trp_board', 'nonce' );
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'edit' ) ) {
		wp_send_json_error( null, 403 );
	}

	$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
	$term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
	if ( ! trp_term_is_start( $term ) ) {
		trp_ab_fail();
	}
	if ( trp_term_is_locked( $term ) ) {
		trp_ab_fail( trp_term_locked_message( $term ) );
	}

	$assign    = $wpdb->prefix . 'trp_assignments';
	$roster    = $wpdb->prefix . 'trp_roster';
	$positions = $wpdb->prefix . 'trp_positions';
	$patrols   = $wpdb->prefix . 'trp_patrols';

	$id       = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	$position = isset( $_POST['position'] ) ? absint( $_POST['position'] ) : 0;

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( in_array( $op, array( 'add', 'move', 'order' ), true ) && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$positions} WHERE id = %d", $position ) ) ) {
		trp_ab_fail();
	}

	switch ( $op ) {
		case 'add':
			$person = isset( $_POST['person'] ) ? absint( $_POST['person'] ) : 0;
			if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$roster} WHERE id = %d", $person ) ) ) {
				trp_ab_fail();
			}
			$error = trp_ab_check( $term, $position, $person, '', '', 0 );
			if ( $error ) {
				trp_ab_fail( $error );
			}
			$ok = $wpdb->insert(
				$assign,
				array(
					'term_start'  => $term,
					'roster_id'   => $person,
					'position_id' => $position,
					'sort_order'  => 0,
				),
				array( '%s', '%d', '%d', '%d' )
			);
			if ( ! $ok ) {
				trp_ab_fail();
			}
			$row = trp_ab_get_assignment( (int) $wpdb->insert_id, $term );
			wp_send_json_success( array( 'html' => trp_ab_card_html( $row, trp_ab_position_uses_patrol( $position ) ) ) );
			break;

		case 'move':
			$row = trp_ab_get_assignment( $id, $term );
			if ( ! $row ) {
				trp_ab_fail();
			}
			// A run (position not limited to terms) that began before this term keeps its
			// earlier terms: it ends before this term and a new one starts here (includes/ongoing.php).
			if ( trp_position_is_ongoing( $row['position_id'] ) && $row['term_start'] < $term ) {
				$error = trp_ab_check( $term, $position, (int) $row['roster_id'], '', '', 0 );
				if ( $error ) {
					trp_ab_fail( $error );
				}
				$data = array(
					'term_start'  => $term,
					'roster_id'   => (int) $row['roster_id'],
					'position_id' => $position,
					'patrol_id'   => $row['patrol_id'] ? (int) $row['patrol_id'] : null,
					'note'        => $row['note'],
					'sort_order'  => 0,
				);
				if ( ! trp_assignment_leave_term( $row, $term ) || ! $wpdb->insert( $assign, $data ) ) {
					trp_ab_fail();
				}
				$new = trp_ab_get_assignment( (int) $wpdb->insert_id, $term );
				wp_send_json_success( array( 'html' => trp_ab_card_html( $new, trp_ab_position_uses_patrol( $position ) ) ) );
			}
			$error = trp_ab_check( $term, $position, (int) $row['roster_id'], (string) $row['start_date'], (string) $row['end_date'], $id );
			if ( $error ) {
				trp_ab_fail( $error );
			}
			// Back to name order in the new position (the page saves a set order if that list has one).
			if ( false === $wpdb->update( $assign, array( 'position_id' => $position, 'sort_order' => 0 ), array( 'id' => $id ), array( '%d', '%d' ), array( '%d' ) ) ) {
				trp_ab_fail();
			}
			$row['position_id'] = $position;
			$row['sort_order']  = 0;
			wp_send_json_success( array( 'html' => trp_ab_card_html( $row, trp_ab_position_uses_patrol( $position ) ) ) );
			break;

		case 'remove':
			$row = trp_ab_get_assignment( $id, $term );
			// if ( ! $row || ! $wpdb->delete( $assign, array( 'id' => $id ), array( '%d' ) ) ) {
			// A run (position not limited to terms) that began earlier ends before this term instead (includes/ongoing.php).
			if ( ! $row || ! trp_assignment_leave_term( $row, $term ) ) {
				trp_ab_fail();
			}
			/* translators: %s: name */
			wp_send_json_success( array( 'message' => sprintf( __( 'Removed %s.', 'troop_press' ), trp_ab_display_name( $row ) ) ) );
			break;

		case 'patrol':
			$patrol = isset( $_POST['patrol'] ) ? absint( $_POST['patrol'] ) : 0;
			if ( ! trp_ab_get_assignment( $id, $term ) || ( $patrol && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$patrols} WHERE id = %d", $patrol ) ) ) ) {
				trp_ab_fail();
			}
			$ok = $patrol
				? $wpdb->update( $assign, array( 'patrol_id' => $patrol ), array( 'id' => $id ), array( '%d' ), array( '%d' ) )
				: $wpdb->query( $wpdb->prepare( "UPDATE {$assign} SET patrol_id = NULL WHERE id = %d", $id ) );
			if ( false === $ok ) {
				trp_ab_fail();
			}
			wp_send_json_success();
			break;

		case 'order':
			$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
			foreach ( array_values( $ids ) as $i => $aid ) {
				// $wpdb->query( $wpdb->prepare( "UPDATE {$assign} SET sort_order = %d WHERE id = %d AND term_start = %s AND position_id = %d", $i + 1, $aid, $term, $position ) );
				$wpdb->query( $wpdb->prepare( "UPDATE {$assign} a SET a.sort_order = %d WHERE a.id = %d AND a.position_id = %d AND ", $i + 1, $aid, $position ) . trp_assignment_in_term_sql( $term, 'a' ) );
			}
			wp_send_json_success();
			break;

		case 'reset':
			// Back to name order: sort_order 0 lets the name sort setting decide.
			$ids = isset( $_POST['positions'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['positions'] ) ) ) : array();
			foreach ( $ids as $pid ) {
				// $wpdb->query( $wpdb->prepare( "UPDATE {$assign} SET sort_order = 0 WHERE term_start = %s AND position_id = %d", $term, $pid ) );
				$wpdb->query( $wpdb->prepare( "UPDATE {$assign} a SET a.sort_order = 0 WHERE a.position_id = %d AND ", $pid ) . trp_assignment_in_term_sql( $term, 'a' ) );
			}
			wp_send_json_success();
			break;
	}
	// phpcs:enable

	trp_ab_fail();
}
add_action( 'wp_ajax_trp_board', 'trp_ab_ajax' );

/* ----- Copy from another term ----- */

function trp_ab_handle_copy() {
	global $wpdb;

	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_board_copy' );

	$to   = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
	$from = isset( $_POST['from_term'] ) ? sanitize_text_field( wp_unslash( $_POST['from_term'] ) ) : '';
	if ( ! trp_term_is_start( $to ) || ! trp_term_is_start( $from ) || $to === $from ) {
		wp_safe_redirect( trp_ab_page_url( array( 'term' => $to ) ) );
		exit;
	}
	if ( trp_term_is_locked( $to ) ) {
		wp_die( esc_html( trp_term_locked_message( $to ) ), '', array( 'back_link' => true ) );
	}

	$assign    = $wpdb->prefix . 'trp_assignments';
	$roster    = $wpdb->prefix . 'trp_roster';
	$positions = $wpdb->prefix . 'trp_positions';

	// Active scouts in active positions. Dates are not copied (whole term).
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT a.roster_id, a.position_id, a.patrol_id, a.note, a.sort_order
			FROM {$assign} a
			JOIN {$roster} r ON r.id = a.roster_id AND r.status = 'active'
			JOIN {$positions} p ON p.id = a.position_id AND p.is_active = 1 AND p.ongoing = 0
			WHERE a.term_start = %s
			ORDER BY a.sort_order, a.id",
			$from
		),
		ARRAY_A
	);

	$copied  = 0;
	$skipped = 0;
	foreach ( $rows as $row ) {
		if ( trp_ab_check( $to, (int) $row['position_id'], (int) $row['roster_id'], '', '', 0 ) ) {
			++$skipped;
			continue;
		}
		$data = array(
			'term_start'  => $to,
			'roster_id'   => (int) $row['roster_id'],
			'position_id' => (int) $row['position_id'],
			'note'        => $row['note'],
			'sort_order'  => (int) $row['sort_order'],
		);
		$format = array( '%s', '%d', '%d', '%s', '%d' );
		if ( $row['patrol_id'] ) {
			$data['patrol_id'] = (int) $row['patrol_id'];
			$format[]          = '%d';
		}
		if ( $wpdb->insert( $assign, $data, $format ) ) {
			++$copied;
		}
	}

	wp_safe_redirect(
		trp_ab_page_url(
			array(
				'term'           => $to,
				'trp_ab_copied'  => $copied,
				'trp_ab_skipped' => $skipped,
			)
		)
	);
	exit;
}
add_action( 'admin_post_trp_board_copy', 'trp_ab_handle_copy' );

function trp_ab_removable_query_args( $args ) {
	$args[] = 'trp_ab_copied';
	$args[] = 'trp_ab_skipped';
	return $args;
}
add_filter( 'removable_query_args', 'trp_ab_removable_query_args' );

/* ----- Assets ----- */

function trp_ab_assets() {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( TRP_AB_SLUG !== $page ) {
		return;
	}

	wp_register_style( 'trp-assignment-board', false, array(), TRP_VERSION );
	wp_enqueue_style( 'trp-assignment-board' );
	wp_add_inline_style(
		'trp-assignment-board',
		'.trp-ab-tools{display:flex;flex-wrap:wrap;gap:16px;align-items:center;margin:16px 0}
.trp-ab-tools form{display:flex;gap:6px;align-items:center;margin:0}
.trp-ab-board{display:flex;gap:12px;align-items:flex-start}
.trp-ab-pool{flex:0 0 240px;position:sticky;top:44px;background:#fff;border:1px solid #c3c4c7;border-radius:4px}
.trp-ab-pool-tools{padding:8px 10px;border-bottom:1px solid #dcdcde;display:flex;flex-direction:column;gap:4px}
.trp-ab-pool-tools input[type=search]{width:100%}
.trp-ab-pool-list{list-style:none;margin:0;padding:6px;max-height:calc(100vh - 330px);overflow-y:auto}
.trp-ab-pool-card{margin:0 0 4px;padding:5px 8px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:3px;cursor:grab;display:flex;justify-content:space-between;gap:6px}
.trp-ab-pool-card.is-inactive{color:#646970;font-style:italic}
.trp-ab-pool-card.has-pos{background:#edfaef;border-color:#b8e6bf}
.trp-ab-held{color:#1d2327;font-weight:600}
.trp-ab-pool-card.is-hidden{display:none}
.ui-draggable-dragging.trp-ab-pool-card{box-shadow:0 2px 6px rgba(0,0,0,.25);cursor:grabbing}
.trp-ab-positions{flex:1;display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:12px;align-items:start}
.trp-ab-col{background:#fff;border:1px solid #c3c4c7;border-radius:4px}
.trp-ab-col.has-subs{grid-column:span 2}
.trp-ab-col.is-inactive{opacity:.7}
.trp-ab-head{display:flex;gap:8px;align-items:center;padding:8px 10px;border-bottom:1px solid #dcdcde;background:#f6f7f7}
.trp-ab-head h2{font-size:14px;margin:0;flex:1}
.trp-ab-head small{display:block;font-weight:400;color:#646970}
.trp-ab-count{background:#dcdcde;border-radius:10px;padding:0 8px;font-size:12px}
.trp-ab-az{border:0;background:none;color:#2271b1;font-size:11px;cursor:pointer;padding:0 2px}
.trp-ab-az:hover{text-decoration:underline}
.trp-ab-board.is-locked .trp-ab-remove,.trp-ab-board.is-locked .trp-ab-az{display:none}
.trp-ab-board.is-locked .trp-ab-card,.trp-ab-board.is-locked .trp-ab-pool-card{cursor:default}
.trp-term-lock{margin:0}
.trp-ab-subs{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr))}
.trp-ab-sub-title{margin:6px 10px 0;font-size:12px;font-weight:600;color:#50575e}
.trp-ab-list{list-style:none;margin:0;padding:6px;min-height:40px;border-radius:3px}
.trp-ab-list.is-over{background:#f0f6fc;outline:1px dashed #2271b1}
.trp-ab-card{margin:0 0 4px;padding:4px 6px 4px 8px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:3px;cursor:grab}
.trp-ab-card.is-saving{opacity:.5}
.trp-ab-row{display:flex;gap:4px;align-items:center}
.trp-ab-name{flex:1}
.trp-ab-edit{text-decoration:none;color:#646970}
.trp-ab-remove{border:0;background:none;color:#b32d2e;font-size:16px;line-height:1;cursor:pointer;padding:0 2px}
.trp-ab-patrol{display:block;margin-top:3px;max-width:100%;min-height:24px;font-size:12px;line-height:1.5}
.trp-ab-extra{display:block;font-size:12px;color:#646970}
.trp-ab-placeholder{height:28px;margin:0 0 4px;border:1px dashed #2271b1;border-radius:3px;background:#f0f6fc}
.trp-ab-status{min-height:1.5em;color:#646970}
.trp-ab-status.is-error{color:#d63638}
@media (max-width:960px){.trp-ab-col.has-subs{grid-column:auto}}'
	);

	wp_register_script( 'trp-assignment-board', false, array( 'jquery', 'jquery-ui-sortable', 'jquery-ui-draggable', 'jquery-ui-droppable' ), TRP_VERSION, true );
	wp_enqueue_script( 'trp-assignment-board' );
	wp_add_inline_script(
		'trp-assignment-board',
		'var trpAb = ' . wp_json_encode(
			array(
				'nonce'  => wp_create_nonce( 'trp_board' ),
				'saving' => __( 'Saving…', 'troop_press' ),
				'saved'  => __( 'Saved.', 'troop_press' ),
				'error'  => __( 'That change could not be saved, so it was undone. Please try again.', 'troop_press' ),
			)
		) . ';
jQuery( function ( $ ) {
	var $board = $( ".trp-ab-board" ), term = $board.data( "term" ), $status = $( ".trp-ab-status" );
	if ( ! $board.length ) {
		return;
	}

	function setStatus( text, isError ) {
		$status.text( text ).toggleClass( "is-error", !! isError );
	}
	function post( op, data ) {
		return $.post( ajaxurl, $.extend( { action: "trp_board", nonce: trpAb.nonce, op: op, term: term }, data ) ).then(
			function ( res ) {
				if ( res && res.success ) {
					return res.data || {};
				}
				return $.Deferred().reject( res && res.data && res.data.message ? res.data.message : trpAb.error ).promise();
			},
			function () {
				return $.Deferred().reject( trpAb.error ).promise();
			}
		);
	}
	function applyFilter() {
		var q = ( $( "#trp-ab-filter" ).val() || "" ).toLowerCase().trim(),
			all = $( "#trp-ab-all" ).prop( "checked" ),
			free = $( "#trp-ab-free" ).prop( "checked" );
		$( ".trp-ab-pool-card" ).each( function () {
			var $c = $( this ),
				show = ( all || ! $c.hasClass( "is-inactive" ) ) &&
					( ! free || ! $c.hasClass( "has-pos" ) ) &&
					( q === "" || $c.text().toLowerCase().indexOf( q ) !== -1 );
			$c.toggleClass( "is-hidden", ! show );
		} );
	}
	function refresh() {
		var held = {};
		$( ".trp-ab-col" ).each( function () {
			$( this ).find( ".trp-ab-count" ).text( $( this ).find( ".trp-ab-card" ).length );
		} );
		$( ".trp-ab-positions .trp-ab-card" ).each( function () {
			var p = $( this ).attr( "data-person" );
			held[ p ] = ( held[ p ] || 0 ) + 1;
		} );
		$( ".trp-ab-pool-card" ).each( function () {
			var n = held[ $( this ).attr( "data-person" ) ] || 0;
			$( this ).toggleClass( "has-pos", n > 0 ).find( ".trp-ab-held" ).text( n ? n : "" );
		} );
		applyFilter();
	}
	function saveOrder( $list ) {
		var $cards = $list.children( ".trp-ab-card" ),
			ids = $cards.map( function () {
				return $( this ).attr( "data-id" );
			} ).get();
		if ( ! ids.length ) {
			return $.when();
		}
		return post( "order", { position: $list.data( "position" ), ids: ids } ).then( function ( d ) {
			$cards.each( function ( i ) {
				$( this ).attr( "data-order", i + 1 );
			} );
			return d;
		} );
	}
	// A list someone has put in a set order (by dragging); otherwise names decide.
	function hasSetOrder( $list ) {
		return $list.children( ".trp-ab-card" ).filter( function () {
			return $( this ).attr( "data-order" ) !== "0";
		} ).length > 0;
	}
	// Put a card where it belongs by name (Settings > Sort names by).
	function placeByName( $list, $card ) {
		var key = $card.attr( "data-sort" ) || "", $before = null;
		$list.children( ".trp-ab-card" ).not( $card ).each( function () {
			if ( ( $( this ).attr( "data-sort" ) || "" ).localeCompare( key ) > 0 ) {
				$before = $( this );
				return false;
			}
		} );
		if ( $before ) {
			$card.insertBefore( $before );
		} else {
			$list.append( $card );
		}
	}
	// After an add or move: name order, saved only if the list has a set order.
	function settle( $list, $card ) {
		placeByName( $list, $card );
		return hasSetOrder( $list ) ? saveOrder( $list ) : $.when();
	}

	// Scouts list: drag a copy onto a position.
	$( ".trp-ab-board:not(.is-locked) .trp-ab-pool-card" ).draggable( {
		helper: "clone",
		appendTo: "body",
		zIndex: 100000,
		revert: "invalid",
		revertDuration: 150,
		start: function ( e, ui ) {
			ui.helper.css( "width", $( this ).outerWidth() );
		}
	} );

	$( ".trp-ab-board:not(.is-locked) .trp-ab-list" ).droppable( {
		accept: ".trp-ab-pool-card",
		greedy: true,
		tolerance: "pointer",
		classes: { "ui-droppable-hover": "is-over" },
		drop: function ( e, ui ) {
			var $list = $( this ),
				$temp = $( "<li class=\"trp-ab-card is-saving\" data-order=\"0\"></li>" )
					.text( ui.draggable.find( ".trp-ab-name" ).text() )
					.attr( "data-sort", ui.draggable.attr( "data-sort" ) );
			placeByName( $list, $temp );
			setStatus( trpAb.saving );
			post( "add", { person: ui.draggable.attr( "data-person" ), position: $list.data( "position" ) } ).then( function ( d ) {
				var $new = $( d.html );
				$temp.replaceWith( $new );
				refresh();
				return settle( $list, $new ).then( function () {
					setStatus( trpAb.saved );
				} );
			} ).fail( function ( msg ) {
				$temp.remove();
				refresh();
				setStatus( msg, true );
			} );
			refresh();
		}
	} );

	// Assigned cards: move between positions or reorder.
	$( ".trp-ab-board:not(.is-locked) .trp-ab-list" ).sortable( {
		connectWith: ".trp-ab-list",
		items: ".trp-ab-card",
		cancel: "input,textarea,button,select,option,a",
		placeholder: "trp-ab-placeholder",
		tolerance: "pointer",
		receive: function ( e, ui ) {
			var $card = ui.item, $to = $( this ), $from = ui.sender;
			$card.addClass( "is-saving" );
			setStatus( trpAb.saving );
			post( "move", { id: $card.attr( "data-id" ), position: $to.data( "position" ) } ).then( function ( d ) {
				var $new = $( d.html );
				$card.replaceWith( $new );
				return settle( $to, $new ).then( function () {
					setStatus( trpAb.saved );
				} );
			} ).fail( function ( msg ) {
				$card.removeClass( "is-saving" ).appendTo( $from );
				refresh();
				setStatus( msg, true );
			} );
			refresh();
		},
		stop: function ( e, ui ) {
			// Reordered within the same position (moves are handled in receive).
			if ( ui.item.parent()[ 0 ] === this ) {
				saveOrder( $( this ) ).then( function () {
					setStatus( trpAb.saved );
				}, function ( msg ) {
					setStatus( msg, true );
				} );
			}
		}
	} );

	$board.on( "click", ".trp-ab-remove", function () {
		var $card = $( this ).closest( ".trp-ab-card" );
		$card.addClass( "is-saving" );
		post( "remove", { id: $card.attr( "data-id" ) } ).then( function ( d ) {
			$card.remove();
			refresh();
			setStatus( d.message || trpAb.saved );
		}, function ( msg ) {
			$card.removeClass( "is-saving" );
			setStatus( msg, true );
		} );
	} );

	$board.on( "change", ".trp-ab-patrol", function () {
		var $s = $( this ), $card = $s.closest( ".trp-ab-card" );
		$card.addClass( "is-saving" );
		post( "patrol", { id: $card.attr( "data-id" ), patrol: $s.val() } ).then( function () {
			$s.attr( "data-prev", $s.val() );
			setStatus( trpAb.saved );
		}, function ( msg ) {
			$s.val( $s.attr( "data-prev" ) );
			setStatus( msg, true );
		} ).always( function () {
			$card.removeClass( "is-saving" );
		} );
	} );

	// A–Z: drop any set order in this position and go back to name order.
	$board.on( "click", ".trp-ab-az", function () {
		var $lists = $( this ).closest( ".trp-ab-col" ).find( ".trp-ab-list" ),
			positions = $lists.map( function () {
				return $( this ).data( "position" );
			} ).get();
		setStatus( trpAb.saving );
		post( "reset", { positions: positions } ).then( function () {
			$lists.each( function () {
				var $list = $( this );
				$list.children( ".trp-ab-card" ).attr( "data-order", "0" ).sort( function ( a, b ) {
					return ( $( a ).attr( "data-sort" ) || "" ).localeCompare( $( b ).attr( "data-sort" ) || "" );
				} ).appendTo( $list );
			} );
			setStatus( trpAb.saved );
		}, function ( msg ) {
			setStatus( msg, true );
		} );
	} );

	// Locked term: look, but no changes (the server refuses them too).
	$board.filter( ".is-locked" ).find( "select" ).prop( "disabled", true );

	$( "#trp-ab-filter" ).on( "input", applyFilter );
	$( "#trp-ab-all, #trp-ab-free" ).on( "change", applyFilter );
	refresh();
} );'
	);
}
add_action( 'admin_enqueue_scripts', 'trp_ab_assets' );

/* ----- Page ----- */

/**
 * One drop list for a position.
 *
 * @param array   $position   Position row.
 * @param array[] $cards      Assignments in it.
 */
function trp_ab_list( $position, $cards ) {
	$use_patrol = trp_ab_position_uses_patrol( (int) $position['id'] );
	echo '<ul class="trp-ab-list" data-position="' . (int) $position['id'] . '">';
	foreach ( $cards as $card ) {
		echo trp_ab_card_html( $card, $use_patrol ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built.
	}
	echo '</ul>';
}

function trp_ab_render_page() {
	global $wpdb;

	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'por', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}

	$terms     = trp_ab_term_options();
	$requested = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$term_id   = isset( $terms[ $requested ] ) ? $requested : trp_term_current()['start'];
	$locked    = trp_term_is_locked( $term_id );

	$assign_t    = $wpdb->prefix . 'trp_assignments';
	$roster_t    = $wpdb->prefix . 'trp_roster';
	$positions_t = $wpdb->prefix . 'trp_positions';

	$name_order = trp_name_order_sql( 'r' );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$all_positions = $wpdb->get_results( "SELECT id, parent_id, title, abbreviation, category, allows_multiple, is_active FROM {$positions_t} ORDER BY sort_order, title", ARRAY_A );
	// Was: WHERE a.term_start = %s. Now held in the term, ongoing runs included (includes/ongoing.php).
	$assignments   = $wpdb->get_results(
		"SELECT a.*, r.first_name, r.last_name, r.goes_by
		FROM {$assign_t} a JOIN {$roster_t} r ON r.id = a.roster_id
		WHERE " . trp_assignment_in_term_sql( $term_id, 'a' ) . "
		ORDER BY a.sort_order, {$name_order}",
		ARRAY_A
	);
	// $people = $wpdb->get_results( "SELECT r.id, r.first_name, r.last_name, r.goes_by, r.status FROM {$roster_t} r WHERE r.member_type = 'youth' ORDER BY {$name_order}", ARRAY_A );
	// Youth in this term: includes former scouts now on the roster as adults, for past terms.
	$people = $wpdb->get_results( "SELECT r.id, r.first_name, r.last_name, r.goes_by, r.status FROM {$roster_t} r WHERE " . trp_youth_in_term_sql( 'r', $term_id ) . " ORDER BY {$name_order}", ARRAY_A );
	// phpcs:enable

	$by_position = array();
	foreach ( $assignments as $a ) {
		$by_position[ (int) $a['position_id'] ][] = $a;
	}

	// Top-level positions with their sub-positions. Shown if active youth
	// positions, or if anyone holds them in this term.
	$tops     = array();
	$children = array();
	foreach ( $all_positions as $p ) {
		if ( $p['parent_id'] ) {
			$children[ (int) $p['parent_id'] ][] = $p;
		} else {
			$tops[] = $p;
		}
	}
	$visible = function ( $p ) use ( $by_position ) {
		return ( (int) $p['is_active'] && 'youth' === $p['category'] ) || ! empty( $by_position[ (int) $p['id'] ] );
	};

	echo '<div class="wrap">';
	trp_admin_render_group_tabs( 'assignment-board' );
	echo '<h1>' . esc_html__( 'Bulk Assign', 'troop_press' ) . '</h1>';

	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['trp_ab_copied'] ) ) {
		$copied  = absint( $_GET['trp_ab_copied'] );
		$skipped = isset( $_GET['trp_ab_skipped'] ) ? absint( $_GET['trp_ab_skipped'] ) : 0;
		/* translators: %d: number of assignments */
		$message = sprintf( _n( '%d assignment copied.', '%d assignments copied.', $copied, 'troop_press' ), $copied );
		if ( $skipped ) {
			/* translators: %d: number of assignments */
			$message .= ' ' . sprintf( _n( '%d skipped because it was already there or the position was taken.', '%d skipped because they were already there or the position was taken.', $skipped, 'troop_press' ), $skipped );
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}
	// phpcs:enable
	?>
	<div class="trp-ab-tools">
		<form method="get">
			<input type="hidden" name="page" value="<?php echo esc_attr( TRP_AB_SLUG ); ?>">
			<label for="trp-ab-term"><strong><?php esc_html_e( 'Term', 'troop_press' ); ?></strong></label>
			<select id="trp-ab-term" name="term" onchange="this.form.submit()">
				<?php foreach ( $terms as $id => $label ) : ?>
					<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $id, $term_id ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<noscript><?php submit_button( __( 'Show', 'troop_press' ), 'secondary', '', false ); ?></noscript>
		</form>

		<?php trp_term_lock_control( $term_id, TRP_AB_SLUG ); ?>

		<?php if ( ! $locked ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="trp_board_copy">
			<input type="hidden" name="term" value="<?php echo esc_attr( $term_id ); ?>">
			<?php wp_nonce_field( 'trp_board_copy' ); ?>
			<label for="trp-ab-from"><?php esc_html_e( 'Copy assignments from', 'troop_press' ); ?></label>
			<select id="trp-ab-from" name="from_term">
				<?php foreach ( $terms as $id => $label ) : ?>
					<?php
					if ( $id === $term_id ) {
						continue;
					}
					?>
					<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Copy', 'troop_press' ), 'secondary', '', false, array( 'title' => __( 'Adds that term\'s assignments for active scouts and active positions to this term (whole term, no dates). Nothing already here is changed.', 'troop_press' ) ) ); ?>
		</form>
		<?php endif; ?>

		<span class="trp-ab-status" role="status" aria-live="polite"></span>
	</div>

	<?php trp_term_lock_notice( $term_id ); ?>

	<p class="description"><?php esc_html_e( 'Drag scouts from the list onto a position; they stay in the list, because a scout can hold more than one position. Names go in name order as you place them (TroopPress > Settings > Sort names by). Drag cards between positions to move them, up and down to set your own order (A–Z puts it back), or click × to remove. Each change is saved straight away. ✎ opens the full form for notes and start/end dates.', 'troop_press' ); ?></p>

	<div class="trp-ab-board<?php echo $locked ? ' is-locked' : ''; ?>" data-term="<?php echo esc_attr( $term_id ); ?>">
		<div class="trp-ab-pool">
			<div class="trp-ab-pool-tools">
				<label for="trp-ab-filter" class="screen-reader-text"><?php esc_html_e( 'Filter by name', 'troop_press' ); ?></label>
				<input type="search" id="trp-ab-filter" placeholder="<?php esc_attr_e( 'Filter by name…', 'troop_press' ); ?>">
				<label><input type="checkbox" id="trp-ab-free"> <?php esc_html_e( 'Only scouts without a position', 'troop_press' ); ?></label>
				<label><input type="checkbox" id="trp-ab-all"> <?php esc_html_e( 'Include inactive and alumni', 'troop_press' ); ?></label>
				<a href="<?php echo esc_url( trp_admin_url( 'roster', array( 'action' => 'new' ) ) ); ?>" target="_blank"><?php esc_html_e( 'Add someone to the roster', 'troop_press' ); ?></a>
			</div>
			<ul class="trp-ab-pool-list">
				<?php foreach ( $people as $person ) : ?>
					<li class="trp-ab-pool-card<?php echo 'active' === $person['status'] ? '' : ' is-inactive'; ?>" data-person="<?php echo (int) $person['id']; ?>" data-sort="<?php echo esc_attr( trp_name_sort_key( $person ) ); ?>" title="<?php echo esc_attr( 'active' === $person['status'] ? '' : $person['status'] ); ?>">
						<span class="trp-ab-name"><?php echo esc_html( trp_ab_display_name( $person ) ); ?></span>
						<span class="trp-ab-held" title="<?php esc_attr_e( 'Positions this term', 'troop_press' ); ?>"></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>

		<div class="trp-ab-positions">
			<?php foreach ( $tops as $top ) : ?>
				<?php
				$subs = array_values( array_filter( isset( $children[ (int) $top['id'] ] ) ? $children[ (int) $top['id'] ] : array(), $visible ) );
				if ( ! $subs && ! $visible( $top ) ) {
					continue;
				}
				$classes = 'trp-ab-col' . ( $subs ? ' has-subs' : '' ) . ( (int) $top['is_active'] ? '' : ' is-inactive' );
				$hint    = array();
				if ( $top['abbreviation'] ) {
					$hint[] = $top['abbreviation'];
				}
				if ( ! (int) $top['allows_multiple'] ) {
					$hint[] = __( 'one person', 'troop_press' );
				}
				if ( ! (int) $top['is_active'] ) {
					$hint[] = __( 'inactive', 'troop_press' );
				}
				?>
				<div class="<?php echo esc_attr( $classes ); ?>">
					<div class="trp-ab-head">
						<h2>
							<?php echo esc_html( $top['title'] ); ?>
							<?php if ( $hint ) : ?>
								<small><?php echo esc_html( implode( ' · ', $hint ) ); ?></small>
							<?php endif; ?>
						</h2>
						<button type="button" class="trp-ab-az" title="<?php echo esc_attr( 'first' === trp_name_sort() ? __( 'Put names back in first-name order', 'troop_press' ) : __( 'Put names back in last-name order', 'troop_press' ) ); ?>">A–Z</button>
						<span class="trp-ab-count">0</span>
					</div>
					<?php if ( $subs ) : ?>
						<div class="trp-ab-subs">
							<div>
								<p class="trp-ab-sub-title"><?php esc_html_e( 'No sub-position', 'troop_press' ); ?></p>
								<?php trp_ab_list( $top, isset( $by_position[ (int) $top['id'] ] ) ? $by_position[ (int) $top['id'] ] : array() ); ?>
							</div>
							<?php foreach ( $subs as $sub ) : ?>
								<div>
									<p class="trp-ab-sub-title">
										<?php
										echo esc_html( $sub['title'] );
										if ( ! (int) $sub['allows_multiple'] ) {
											echo ' <small>(' . esc_html__( 'one person', 'troop_press' ) . ')</small>';
										}
										?>
									</p>
									<?php trp_ab_list( $sub, isset( $by_position[ (int) $sub['id'] ] ) ? $by_position[ (int) $sub['id'] ] : array() ); ?>
								</div>
							<?php endforeach; ?>
						</div>
					<?php else : ?>
						<?php trp_ab_list( $top, isset( $by_position[ (int) $top['id'] ] ) ? $by_position[ (int) $top['id'] ] : array() ); ?>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
	echo '</div>';
}
