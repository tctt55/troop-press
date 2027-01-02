<?php
/**
 * TroopPress > Patrol Assignments: drag scouts between patrols for a POR term.
 *
 * Each drop is saved immediately by AJAX (one row per scout per term in
 * trp_patrol_members). Memberships can also be copied from another term.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function trp_pm_page_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=trp-patrol-members' ) );
}

/* ----- Menu ----- */

function trp_pm_menu() {
	add_submenu_page(
		'trp-' . key( trp_admin_entities() ),
		__( 'Patrol Assignments', 'troop_press' ),
		__( 'Patrol Assignments', 'troop_press' ),
		// trp_admin_capability(), (permissions by position, 1.24.0)
		trp_cap( 'patrols' ),
		'trp-patrol-members',
		'trp_pm_render_page'
	);
}
add_action( 'admin_menu', 'trp_pm_menu', 20 );

/**
 * Put "Patrol Assignments" directly under "Patrols" in the menu.
 */
function trp_pm_menu_order() {
	global $submenu;
	$parent = 'trp-' . key( trp_admin_entities() );
	if ( empty( $submenu[ $parent ] ) ) {
		return;
	}

	$items = array_values( $submenu[ $parent ] );
	$slugs = wp_list_pluck( $items, 2 );
	$from  = array_search( 'trp-patrol-members', $slugs, true );
	$after = array_search( 'trp-patrols', $slugs, true );
	if ( false === $from || false === $after ) {
		return;
	}

	$item = array_splice( $items, $from, 1 );
	if ( $from < $after ) {
		--$after;
	}
	array_splice( $items, $after + 1, 0, $item );
	$submenu[ $parent ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
}
add_action( 'admin_menu', 'trp_pm_menu_order', 99 );

/* ----- Data ----- */

/**
 * Age in whole years, or null.
 *
 * @param string|null $dob Y-m-d.
 * @return int|null
 */
function trp_pm_age( $dob ) {
	if ( ! $dob ) {
		return null;
	}
	try {
		return ( new DateTime( $dob ) )->diff( new DateTime( current_time( 'Y-m-d' ) ) )->y;
	} catch ( Exception $e ) {
		return null;
	}
}

/* ----- AJAX: move one scout ----- */

function trp_pm_ajax_move() {
	global $wpdb;

	check_ajax_referer( 'trp_patrol_move', 'nonce' );
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'patrols', 'edit' ) ) {
		wp_send_json_error( null, 403 );
	}

	$term      = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
	$roster_id = isset( $_POST['person'] ) ? absint( $_POST['person'] ) : 0;
	$patrol_id = isset( $_POST['patrol'] ) ? absint( $_POST['patrol'] ) : 0; // 0 = unassigned.

	$members = $wpdb->prefix . 'trp_patrol_members';
	$roster  = $wpdb->prefix . 'trp_roster';
	$patrols = $wpdb->prefix . 'trp_patrols';

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! trp_term_is_start( $term ) || ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$roster} WHERE id = %d", $roster_id ) ) ) {
		wp_send_json_error();
	}
	if ( trp_term_is_locked( $term ) ) {
		wp_send_json_error( array( 'message' => trp_term_locked_message( $term ) ) );
	}
	if ( $patrol_id && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$patrols} WHERE id = %d", $patrol_id ) ) ) {
		wp_send_json_error();
	}

	if ( $patrol_id ) {
		$ok = false !== $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$members} (term_start, patrol_id, roster_id) VALUES (%s, %d, %d) ON DUPLICATE KEY UPDATE patrol_id = VALUES(patrol_id)",
				$term,
				$patrol_id,
				$roster_id
			)
		);
	} else {
		$ok = false !== $wpdb->delete(
			$members,
			array(
				'term_start' => $term,
				'roster_id'  => $roster_id,
			),
			array( '%s', '%d' )
		);
	}
	// phpcs:enable

	$ok ? wp_send_json_success() : wp_send_json_error();
}
add_action( 'wp_ajax_trp_patrol_move', 'trp_pm_ajax_move' );

/* ----- AJAX: clear a whole patrol ----- */

function trp_pm_ajax_clear() {
	global $wpdb;

	check_ajax_referer( 'trp_patrol_move', 'nonce' );
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'patrols', 'edit' ) ) {
		wp_send_json_error( null, 403 );
	}

	$term      = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
	$patrol_id = isset( $_POST['patrol'] ) ? absint( $_POST['patrol'] ) : 0;
	if ( ! trp_term_is_start( $term ) || ! $patrol_id ) {
		wp_send_json_error();
	}
	if ( trp_term_is_locked( $term ) ) {
		wp_send_json_error( array( 'message' => trp_term_locked_message( $term ) ) );
	}

	$removed = $wpdb->delete(
		$wpdb->prefix . 'trp_patrol_members',
		array(
			'term_start' => $term,
			'patrol_id'  => $patrol_id,
		),
		array( '%s', '%d' )
	);
	false === $removed ? wp_send_json_error() : wp_send_json_success( array( 'removed' => (int) $removed ) );
}
add_action( 'wp_ajax_trp_patrol_clear', 'trp_pm_ajax_clear' );

/* ----- Copy from another term ----- */

function trp_pm_handle_copy() {
	global $wpdb;

	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'patrols', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_patrol_copy' );

	$to   = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
	$from = isset( $_POST['from_term'] ) ? sanitize_text_field( wp_unslash( $_POST['from_term'] ) ) : '';
	if ( ! trp_term_is_start( $to ) || ! trp_term_is_start( $from ) || $to === $from ) {
		wp_safe_redirect( trp_pm_page_url( array( 'term' => $to ) ) );
		exit;
	}
	if ( trp_term_is_locked( $to ) ) {
		wp_die( esc_html( trp_term_locked_message( $to ) ), '', array( 'back_link' => true ) );
	}

	$members = $wpdb->prefix . 'trp_patrol_members';
	$roster  = $wpdb->prefix . 'trp_roster';
	$patrols = $wpdb->prefix . 'trp_patrols';

	// Active scouts in active patrols; anyone already placed in this term is left where they are.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$copied = $wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO {$members} (term_start, patrol_id, roster_id)
			SELECT %s, m.patrol_id, m.roster_id
			FROM {$members} m
			JOIN {$roster} r ON r.id = m.roster_id AND r.status = 'active' AND r.remote = 0
			JOIN {$patrols} p ON p.id = m.patrol_id AND " . trp_patrol_active_sql( $to, 'p' ) . "
			WHERE m.term_start = %s",
			$to,
			$from
		)
	);
	// Was: JOIN ... AND p.is_active = 1 (now: patrols active in the term copied to, 0.4.27).
	// Was: JOIN {$roster} r ON r.id = m.roster_id AND r.status = 'active' (0.4.45: remote scouts are not copied).

	wp_safe_redirect(
		trp_pm_page_url(
			array(
				'term'       => $to,
				'trp_copied' => (int) $copied,
			)
		)
	);
	exit;
}
add_action( 'admin_post_trp_patrol_copy', 'trp_pm_handle_copy' );

/**
 * A patrol on or off for one term (admin-post: trp_patrol_term). From a
 * column's "Use this term" / "Not this term", or "Use a patrol this term".
 */
function trp_pm_handle_term_patrol() {
	if ( ! trp_can( 'patrols', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_patrol_term' );
	$term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
	if ( trp_term_is_locked( $term ) ) {
		wp_die( esc_html( trp_term_locked_message( $term ) ), '', array( 'back_link' => true ) );
	}
	$id = 0;
	$on = true;
	if ( ! empty( $_POST['patrol_onoff'] ) && preg_match( '/^(\d+):([01])$/', sanitize_text_field( wp_unslash( $_POST['patrol_onoff'] ) ), $m ) ) {
		$id = (int) $m[1];
		$on = '1' === $m[2];
	} elseif ( ! empty( $_POST['patrol_add'] ) ) {
		$id = absint( $_POST['patrol_add'] );
	}
	if ( $id ) {
		trp_patrol_set_term_active( $id, $term, $on );
	}
	wp_safe_redirect( trp_pm_page_url( array( 'term' => $term ) ) );
	exit;
}
add_action( 'admin_post_trp_patrol_term', 'trp_pm_handle_term_patrol' );

function trp_pm_removable_query_args( $args ) {
	$args[] = 'trp_copied';
	return $args;
}
add_filter( 'removable_query_args', 'trp_pm_removable_query_args' );

/* ----- Assets ----- */

function trp_pm_assets() {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( 'trp-patrol-members' !== $page ) {
		return;
	}

	wp_register_style( 'trp-patrol-members', false, array(), TRP_VERSION );
	wp_enqueue_style( 'trp-patrol-members' );
	wp_add_inline_style(
		'trp-patrol-members',
		'.trp-pm-tools{display:flex;flex-wrap:wrap;gap:16px;align-items:center;margin:16px 0}
.trp-pm-tools form{display:flex;gap:6px;align-items:center;margin:0}
.trp-pm-board{display:flex;gap:12px;align-items:flex-start}
.trp-pm-unassigned{flex:0 0 240px;position:sticky;top:44px}
.trp-pm-patrols{flex:1;display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:12px}
.trp-pm-col{background:#fff;border:1px solid #c3c4c7;border-radius:4px;display:flex;flex-direction:column}
.trp-pm-col.is-inactive{opacity:.7}
.trp-pm-head{display:flex;gap:8px;align-items:center;padding:8px 10px;border-bottom:1px solid #dcdcde;background:#f6f7f7}
.trp-pm-head img{width:32px;height:32px;object-fit:contain}
.trp-pm-head h2{font-size:14px;margin:0;flex:1}
.trp-pm-head .trp-pm-section{display:block;font-weight:400;color:#646970;font-size:12px}
.trp-pm-count{background:#dcdcde;border-radius:10px;padding:0 8px;font-size:12px}
.trp-pm-list{list-style:none;margin:0;padding:6px;min-height:48px}
.trp-pm-unassigned .trp-pm-list{max-height:calc(100vh - 260px);overflow-y:auto}
.trp-pm-card{margin:0 0 4px;padding:5px 8px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:3px;cursor:grab;display:flex;justify-content:space-between;gap:6px}
.trp-pm-card .trp-pm-age{color:#646970}
.trp-pm-card.is-saving{opacity:.5}
.trp-pm-board.is-locked .trp-pm-card{cursor:default}
.trp-pm-board.is-locked .trp-pm-clear{display:none}
.trp-pm-clear{color:#b32d2e;font-size:12px}
.trp-pm-clear[hidden]{display:none}
.trp-term-lock{margin:0}
.trp-pm-card.is-hidden{display:none}
.trp-pm-placeholder{height:28px;margin:0 0 4px;border:1px dashed #2271b1;border-radius:3px;background:#f0f6fc}
.trp-pm-status{min-height:1.5em;color:#646970}
.trp-pm-status.is-error{color:#d63638}
.trp-pm-onoff{display:block;font-size:11px;font-weight:400;margin-top:1px}
.trp-pm-remote{margin-top:12px}
.trp-pm-remote-list{list-style:none;margin:0;padding:6px;max-height:40vh;overflow-y:auto}
.trp-pm-remote .trp-pm-card{cursor:default;background:#fff}
.trp-pm-tag{font-size:11px;background:#f0f0f1;border:1px solid #c3c4c7;border-radius:3px;padding:0 4px;margin-left:4px;color:#50575e}
.trp-pm-card{flex-wrap:wrap}
.trp-pm-eagle{flex-basis:100%;display:flex;flex-wrap:wrap;gap:3px;margin-top:3px}
.trp-pm-chip{font-size:10.5px;line-height:16px;padding:0 5px;border-radius:8px;border:1px solid #c3c4c7;background:#fff;color:#50575e;white-space:nowrap}
.trp-pm-chip.is-done{background:#edfaef;border-color:#68de7c;color:#00701c}
.trp-pm-chip.is-pending{background:#fcf9e8;border-color:#dba617;color:#7a5a00}
.trp-pm-chip.is-status{font-weight:600}
.trp-pm-chip.is-status.is-done{background:#00a32a;border-color:#00a32a;color:#fff}
.trp-pm-chip.is-eagle{background:#1d2327;border-color:#1d2327;color:#fff;font-weight:600}
.trp-pm-eaglebox{margin:0 0 12px;max-width:1100px}
.trp-pm-eaglebox summary{cursor:pointer;font-weight:600}
.trp-pm-eaglebox form{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:8px 0}'
	);

	wp_register_script( 'trp-patrol-members', false, array( 'jquery', 'jquery-ui-sortable' ), TRP_VERSION, true );
	wp_enqueue_script( 'trp-patrol-members' );
	wp_add_inline_script(
		'trp-patrol-members',
		'var trpPm = ' . wp_json_encode(
			array(
				'nonce'  => wp_create_nonce( 'trp_patrol_move' ),
				'saving' => __( 'Saving…', 'troop_press' ),
				'saved'  => __( 'Saved.', 'troop_press' ),
				'error'  => __( 'That move could not be saved, so it was undone. Please try again.', 'troop_press' ),
				/* translators: 1: patrol, 2: number of scouts */
				'clearQ' => __( 'Move everyone in %1$s (%2$s) to Unassigned?', 'troop_press' ),
				'clearE' => __( 'The patrol could not be cleared. Please try again.', 'troop_press' ),
			)
		) . ';
jQuery( function ( $ ) {
	var $status = $( ".trp-pm-status" ), term = $( ".trp-pm-board" ).data( "term" );

	// Sort: by name, by activity (green, yellow, red) or by Eagle progress (0.4.62), then name. Remembered in this browser.
	var $order = $( "#trp-pm-order" ), mode = "name";
	try { mode = window.localStorage.getItem( "trpPmOrder" ) || "name"; } catch ( e ) {}
	if ( ! $order.find( "option[value=" + mode + "]" ).length ) { mode = "name"; }
	var byActivity = mode !== "name";
	$order.val( mode );
	function sortList( $list ) {
		$list.children( ".trp-pm-card" ).sort( function ( a, b ) {
			var key = mode === "eagle" ? "eagle" : "level";
			var d = mode !== "name" ? ( +$( a ).data( key ) ) - ( +$( b ).data( key ) ) : 0;
			return d || String( $( a ).data( "sort" ) ).localeCompare( String( $( b ).data( "sort" ) ) );
		} ).appendTo( $list );
	}
	function sortAll() {
		$( ".trp-pm-list" ).each( function () { sortList( $( this ) ); } );
	}
	$order.on( "change", function () {
		mode = this.value;
		byActivity = mode !== "name";
		try { window.localStorage.setItem( "trpPmOrder", this.value ); } catch ( e ) {}
		sortAll();
	} );
	if ( byActivity ) { sortAll(); }
	function updateCounts() {
		$( ".trp-pm-col" ).each( function () {
			var n = $( this ).find( ".trp-pm-card" ).length;
			$( this ).find( ".trp-pm-count" ).text( n );
			$( this ).find( ".trp-pm-clear" ).prop( "hidden", ! n );
		} );
	}

	// Clear: move everyone in a patrol back to Unassigned.
	$( ".trp-pm-board:not(.is-locked)" ).on( "click", ".trp-pm-clear", function () {
		var $btn = $( this ), $list = $btn.closest( ".trp-pm-col" ).find( ".trp-pm-list" ),
			$cards = $list.children( ".trp-pm-card" ), $un = $( ".trp-pm-unassigned .trp-pm-list" );
		if ( ! $cards.length || ! window.confirm( trpPm.clearQ.replace( "%1$s", $btn.data( "name" ) ).replace( "%2$s", $cards.length ) ) ) {
			return;
		}
		$btn.prop( "disabled", true );
		$cards.addClass( "is-saving" );
		setStatus( trpPm.saving );
		$.post( ajaxurl, {
			action: "trp_patrol_clear",
			nonce: trpPm.nonce,
			term: term,
			patrol: $btn.data( "patrol" )
		} ).then( function ( res ) {
			return res && res.success ? res : $.Deferred().reject( res ).promise();
		} ).then( function () {
			$cards.appendTo( $un );
			sortList( $un );
			updateCounts();
			setStatus( trpPm.saved );
		}, function ( res ) {
			setStatus( res && res.data && res.data.message ? res.data.message : trpPm.clearE, true );
		} ).always( function () {
			$cards.removeClass( "is-saving" );
			$btn.prop( "disabled", false );
		} );
	} );
	function setStatus( text, isError ) {
		$status.text( text ).toggleClass( "is-error", !! isError );
	}

	// Locked term: no dragging (the server refuses changes too).
	$( ".trp-pm-board:not(.is-locked) .trp-pm-list" ).sortable( {
		connectWith: ".trp-pm-list",
		items: ".trp-pm-card",
		placeholder: "trp-pm-placeholder",
		tolerance: "pointer",
		receive: function ( e, ui ) {
			var $card = ui.item, $to = $( this ), $from = ui.sender;
			$card.addClass( "is-saving" );
			setStatus( trpPm.saving );
			$.post( ajaxurl, {
				action: "trp_patrol_move",
				nonce: trpPm.nonce,
				term: term,
				person: $card.data( "id" ),
				patrol: $to.data( "patrol" )
			} ).then( function ( res ) {
				// A JSON error reply counts as a failure too.
				return res && res.success ? res : $.Deferred().reject().promise();
			} ).then( function () {
				setStatus( trpPm.saved );
			}, function () {
				$card.appendTo( $from );
				sortList( $from );
				updateCounts();
				setStatus( trpPm.error, true );
			} ).always( function () {
				$card.removeClass( "is-saving" );
			} );
			sortList( $to );
			updateCounts();
		},
		stop: function () {
			updateCounts();
		}
	} ).disableSelection();

	$( ".trp-pm-onoff[data-confirm]" ).on( "click", function ( e ) {
		if ( ! window.confirm( $( this ).data( "confirm" ) ) ) { e.preventDefault(); }
	} );

	$( "#trp-pm-filter" ).on( "input", function () {
		var q = this.value.toLowerCase().trim();
		$( ".trp-pm-card" ).each( function () {
			$( this ).toggleClass( "is-hidden", q !== "" && $( this ).data( "sort" ).indexOf( q ) === -1 && $( this ).text().toLowerCase().indexOf( q ) === -1 );
		} );
	} );
} );'
	);
}
add_action( 'admin_enqueue_scripts', 'trp_pm_assets' );

/* ----- Page ----- */

/**
 * One scout card.
 *
 * @param array $person Roster row.
 */
function trp_pm_card( $person ) {
	$first = ! empty( $person['goes_by'] ) ? $person['goes_by'] : $person['first_name'];
	$age   = trp_pm_age( $person['dob'] );
	$sort  = mb_strtolower( $person['last_name'] . ' ' . $person['first_name'] );
	// printf(
	// 	'<li class="trp-pm-card" data-id="%d" data-sort="%s"><span>%s</span>%s</li>',
	// 	(int) $person['id'],
	// 	esc_attr( $sort ),
	// 	esc_html( $first . ' ' . $person['last_name'] ),
	// 	null !== $age ? '<span class="trp-pm-age" title="' . esc_attr__( 'Age', 'troop_press' ) . '">' . (int) $age . '</span>' : ''
	// );
	// Before 0.4.62:
	// // With an activity dot before the name (counts set by trp_pm_render_page()).
	// printf(
	// '<li class="trp-pm-card" data-id="%d" data-sort="%s" data-level="%d"><span class="trp-pm-name">%s%s</span>%s</li>',
	// (int) $person['id'],
	// esc_attr( $sort ),
	// isset( $person['activity'] ) ? trp_activity_rank( trp_activity_level( $person['activity'] ) ) : 1,
	// isset( $person['activity'] ) ? trp_activity_dot( $person['activity'] ) . ' ' : '',
	// // A remote scout still placed in a patrol is marked (0.4.45).
	// esc_html( $first . ' ' . $person['last_name'] ) . ( ! empty( $person['remote'] ) && ! empty( $person['patrol_id'] ) ? ' <span class="trp-pm-tag">' . esc_html__( 'Remote', 'troop_press' ) . '</span>' : '' ),
	// null !== $age ? '<span class="trp-pm-age" title="' . esc_attr__( 'Age', 'troop_press' ) . '">' . (int) $age . '</span>' : ''
	// );
	// With an activity dot before the name (counts set by trp_pm_render_page()).
	// 0.4.62: and Eagle progress chips for Life scouts (trp_sb_osp_status()).
	$eagle = isset( $person['eagle'] ) ? $person['eagle'] : null;
	$chips = '';
	if ( $eagle && 'eagle' === $eagle['level'] ) {
		$chips = '<span class="trp-pm-chip is-eagle">' . esc_html__( 'Eagle', 'troop_press' ) . '</span>';
	} elseif ( $eagle ) {
		$missing = array();
		foreach ( $eagle['items'] as $it ) {
			$chips .= '<span class="trp-pm-chip' . ( $it['done'] ? ' is-done' : ( $it['pending'] ? ' is-pending' : '' ) ) . '" title="' . esc_attr( $it['tip'] ) . '">' . ( $it['done'] ? '✓ ' : '' ) . esc_html( $it['label'] ) . '</span>';
		}
		// $chips = '<span class="trp-pm-chip is-status' . ( $eagle['done'] ? ' is-done' : '' ) . '">' . esc_html( $eagle['done'] ? __( 'Done camping', 'troop_press' ) : __( 'Life', 'troop_press' ) ) . '</span>' . $chips;
		// Done: one chip, the details on hover.
		$chips = $eagle['done']
			? '<span class="trp-pm-chip is-status is-done" title="' . esc_attr( implode( ' · ', wp_list_pluck( $eagle['items'], 'tip' ) ) ) . '">✓ ' . esc_html__( 'Done camping', 'troop_press' ) . '</span>'
			: '<span class="trp-pm-chip is-status">' . esc_html__( 'Life', 'troop_press' ) . '</span>' . $chips;
	}
	printf(
		'<li class="trp-pm-card" data-id="%d" data-sort="%s" data-level="%d" data-eagle="%d"><span class="trp-pm-name">%s%s</span>%s%s</li>',
		(int) $person['id'],
		esc_attr( $sort ),
		isset( $person['activity'] ) ? trp_activity_rank( trp_activity_level( $person['activity'] ) ) : 1,
		$eagle ? (int) $eagle['order'] : 9,
		isset( $person['activity'] ) ? trp_activity_dot( $person['activity'] ) . ' ' : '',
		// A remote scout still placed in a patrol is marked (0.4.45).
		esc_html( $first . ' ' . $person['last_name'] ) . ( ! empty( $person['remote'] ) && ! empty( $person['patrol_id'] ) ? ' <span class="trp-pm-tag">' . esc_html__( 'Remote', 'troop_press' ) . '</span>' : '' ),
		null !== $age ? '<span class="trp-pm-age" title="' . esc_attr__( 'Age', 'troop_press' ) . '">' . (int) $age . '</span>' : '',
		'' !== $chips ? '<span class="trp-pm-eagle">' . $chips . '</span>' : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	);
}
/**
 * Eagle progress: what the chips mean, the last import's result and the
 * Scoutbook import form (0.4.62).
 */
function trp_pm_eagle_box() {
	$res = null;
	if ( isset( $_GET['trp_sb'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$res = get_transient( 'trp_sb_result_' . get_current_user_id() );
		delete_transient( 'trp_sb_result_' . get_current_user_id() );
	}
	if ( is_array( $res ) && isset( $res['error'] ) ) {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $res['error'] ) . '</p></div>';
	} elseif ( is_array( $res ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>';
		/* translators: 1: merit badges, 2: number of scouts */
		echo esc_html( sprintf( __( 'Imported %1$s for %2$d scouts.', 'troop_press' ), implode( ', ', $res['badges'] ), (int) $res['scouts'] ) );
		echo '</p>';
		foreach ( array( 'unmatched' => __( 'Not found on the roster (active scouts):', 'troop_press' ), 'ambiguous' => __( 'More than one scout with this name:', 'troop_press' ) ) as $k => $label ) {
			if ( ! empty( $res[ $k ] ) ) {
				echo '<p><strong>' . esc_html( $label ) . '</strong> ' . esc_html( implode( ', ', $res[ $k ] ) ) . '</p>';
			}
		}
		echo '</div>';
	}
	$last = (string) $GLOBALS['wpdb']->get_var( 'SELECT MAX(updated_at) FROM ' . trp_sb_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	?>
	<details class="trp-pm-eaglebox"<?php echo is_array( $res ) ? ' open' : ''; ?>>
		<summary><?php esc_html_e( 'Eagle progress on the cards', 'troop_press' ); ?></summary>
		<p class="description" style="max-width:860px">
			<?php esc_html_e( 'Life scouts show what they still need for Eagle that depends on campouts: Active, POR and Campouts as Life come from TroopPress; Camping and Cooking merit badges come from your Scoutbook import. Green = done, yellow = completed but not yet approved. "Done camping" = all of them done. Hover a chip for dates and counts. Sort by Eagle progress to group them.', 'troop_press' ); ?>
		</p>
		<p class="description">
			<?php
			echo esc_html(
				'' !== $last
					/* translators: %s: date and time */
					? sprintf( __( 'Merit badges last imported %s.', 'troop_press' ), get_date_from_gmt( $last, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) )
					: __( 'No merit badges imported yet.', 'troop_press' )
			);
			?>
		</p>
		<?php if ( trp_can( 'patrols', 'edit' ) ) : ?>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="trp_sb_import">
				<?php wp_nonce_field( 'trp_sb_import' ); ?>
				<label for="trp-sb-csv"><?php esc_html_e( 'Scoutbook Report Builder CSV', 'troop_press' ); ?></label>
				<input type="file" id="trp-sb-csv" name="trp_sb_csv" accept=".csv,text/csv">
				<?php submit_button( __( 'Import merit badges', 'troop_press' ), 'secondary', '', false ); ?>
			</form>
			<p class="description" style="max-width:860px"><?php esc_html_e( 'Only merit badge columns are read (e.g. Camping, Cooking); rank and requirement columns are ignored. Scouts are matched by name. Importing again updates what changed.', 'troop_press' ); ?></p>
		<?php endif; ?>
	</details>
	<?php
}

/**
 * One column (a patrol, or Unassigned).
 *
 * @param int        $patrol_id 0 for Unassigned.
 * @param string     $title     Heading.
 * @param array[]    $people    Roster rows.
 * @param array|null $patrol    Patrol row.
 */
function trp_pm_column( $patrol_id, $title, $people, $patrol = null ) {
	// $classes = 'trp-pm-col' . ( $patrol && ! (int) $patrol['is_active'] ? ' is-inactive' : '' );
	// Active in the term shown (0.4.27), not just the patrol's Active box.
	if ( $patrol && isset( $patrol['term_active'] ) ) {
		$patrol['is_active'] = (int) $patrol['term_active'];
	}
	$classes = 'trp-pm-col' . ( $patrol && ! (int) $patrol['is_active'] ? ' is-inactive' : '' );
	?>
	<div class="<?php echo esc_attr( $classes ); ?>">
		<div class="trp-pm-head">
			<?php
			if ( $patrol && $patrol['logo_id'] ) {
				echo wp_get_attachment_image( (int) $patrol['logo_id'], array( 32, 32 ) );
			}
			?>
			<h2>
				<?php echo esc_html( $title ); ?>
				<?php if ( $patrol && ( $patrol['section'] || ! (int) $patrol['is_active'] ) ) : ?>
					<?php /* <span class="trp-pm-section"><?php echo esc_html( trim( $patrol['section'] . ( (int) $patrol['is_active'] ? '' : ' ' . __( '(inactive)', 'troop_press' ) ) ) ); ?></span> */ ?>
					<span class="trp-pm-section"><?php echo esc_html( trim( $patrol['section'] . ( (int) $patrol['is_active'] ? '' : ' ' . __( '(not active this term)', 'troop_press' ) ) ) ); ?></span>
				<?php endif; ?>
				<?php if ( $patrol && isset( $patrol['term_active'], $patrol['term'] ) && ! empty( $patrol['can_edit'] ) ) : ?>
					<?php // On or off for this term only. ?>
					<button type="submit" form="trp-pm-term-patrol" name="patrol_onoff" value="<?php echo (int) $patrol_id . ':' . ( (int) $patrol['is_active'] ? 0 : 1 ); ?>" class="button-link trp-pm-onoff"
						<?php if ( (int) $patrol['is_active'] && $people ) : ?>
							data-confirm="<?php echo esc_attr( sprintf( /* translators: %s: patrol */ __( 'Turn off %s for this term? Its scouts stay in it until you move them.', 'troop_press' ), $title ) ); ?>"
						<?php endif; ?>
						><?php echo esc_html( (int) $patrol['is_active'] ? __( 'Not this term', 'troop_press' ) : __( 'Use this term', 'troop_press' ) ); ?></button>
				<?php endif; ?>
			</h2>
			<span class="trp-pm-count"><?php echo count( $people ); ?></span>
			<?php if ( $patrol ) : ?>
				<button type="button" class="button-link trp-pm-clear" data-patrol="<?php echo (int) $patrol_id; ?>" data-name="<?php echo esc_attr( $title ); ?>"<?php echo $people ? '' : ' hidden'; ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: patrol */ __( 'Clear %s', 'troop_press' ), $title ) ); ?>"><?php esc_html_e( 'Clear', 'troop_press' ); ?></button>
			<?php endif; ?>
		</div>
		<ul class="trp-pm-list" data-patrol="<?php echo (int) $patrol_id; ?>">
			<?php
			foreach ( $people as $person ) {
				trp_pm_card( $person );
			}
			?>
		</ul>
	</div>
	<?php
}

function trp_pm_render_page() {
	global $wpdb;

	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'patrols', 'view' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'troop_press' ), 403 );
	}

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Patrol Assignments', 'troop_press' ) . '</h1>';

	// Terms come from TroopPress > Settings; the current one is the default.
	$terms     = trp_term_options();
	$requested = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$term_id   = isset( $terms[ $requested ] ) ? $requested : trp_term_current()['start'];
	$locked    = trp_term_is_locked( $term_id );
	foreach ( $terms as $start => $label ) {
		$terms[ $start ] = trp_term_option_label( $start, $label );
	}

	$members_t = $wpdb->prefix . 'trp_patrol_members';
	$roster_t  = $wpdb->prefix . 'trp_roster';
	$patrols_t = $wpdb->prefix . 'trp_patrols';

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// Active patrols, plus any inactive patrol that still has scouts this term.
	// $patrols = $wpdb->get_results(
	// 	$wpdb->prepare(
	// 		"SELECT * FROM {$patrols_t}
	// 		WHERE is_active = 1 OR id IN ( SELECT patrol_id FROM {$members_t} WHERE term_start = %s )
	// 		ORDER BY is_active DESC, section, name",
	// 		$term_id
	// 	),
	// 	ARRAY_A
	// );
	// Active in this term (0.4.27: set per term), plus any other patrol that still has scouts this term.
	$on_sql  = trp_patrol_active_sql( $term_id, 'p' );
	$patrols = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.*, ( {$on_sql} ) AS term_active FROM {$patrols_t} p
			WHERE ( {$on_sql} ) OR p.id IN ( SELECT patrol_id FROM {$members_t} WHERE term_start = %s )
			ORDER BY term_active DESC, p.section, p.name",
			$term_id
		),
		ARRAY_A
	);
	// Patrols that could be used this term (not shown above).
	$others = $wpdb->get_results( "SELECT p.id, p.name, p.section FROM {$patrols_t} p WHERE NOT ( {$on_sql} ) ORDER BY p.name", ARRAY_A );
	$shown  = array_map( 'intval', wp_list_pluck( $patrols, 'id' ) );
	$others = array_filter(
		$others,
		function ( $p ) use ( $shown ) {
			return ! in_array( (int) $p['id'], $shown, true );
		}
	);
	// Active youth, plus anyone already placed in a patrol this term.
	$people = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT r.id, r.first_name, r.last_name, r.goes_by, r.dob, r.remote, m.patrol_id
			FROM {$roster_t} r
			LEFT JOIN {$members_t} m ON m.roster_id = r.id AND m.term_start = %s
			WHERE ( " . trp_youth_in_term_sql( 'r', $term_id ) . " AND r.status = 'active' ) OR m.id IS NOT NULL
			ORDER BY r.last_name, r.first_name",
			$term_id
		),
		// Was: WHERE ( r.member_type = 'youth' AND r.status = 'active' ) OR m.id IS NOT NULL
		// Now youth in this term, which includes former scouts now on the roster as adults.
		ARRAY_A
	);
	// phpcs:enable

	// Activity dot per card: campouts and meetings over the last few months.
	$activity = trp_activity_counts( wp_list_pluck( $people, 'id' ) );
	foreach ( $people as $i => $person ) {
		$people[ $i ]['activity'] = $activity[ (int) $person['id'] ];
	}
	// Eagle progress for Life scouts (0.4.62).
	$eagle = function_exists( 'trp_sb_osp_status' ) ? trp_sb_osp_status( wp_list_pluck( $people, 'id' ) ) : array();
	foreach ( $people as $i => $person ) {
		if ( isset( $eagle[ (int) $person['id'] ] ) ) {
			$people[ $i ]['eagle'] = $eagle[ (int) $person['id'] ];
		}
	}

	$by_patrol = array( 0 => array() );
	foreach ( $patrols as $patrol ) {
		$by_patrol[ (int) $patrol['id'] ] = array();
	}
	// Remote scouts with no patrol are listed on their own, below Unassigned
	// (0.4.45). One already placed this term stays in the patrol, marked Remote.
	$remote = array();
	foreach ( $people as $person ) {
		$pid = (int) $person['patrol_id'];
		if ( ! empty( $person['remote'] ) && ( ! $pid || ! isset( $by_patrol[ $pid ] ) ) ) {
			$remote[] = $person;
			continue;
		}
		$by_patrol[ isset( $by_patrol[ $pid ] ) ? $pid : 0 ][] = $person;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['trp_copied'] ) ) {
		$copied = absint( $_GET['trp_copied'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		/* translators: %d: number of scouts */
		$message = sprintf( _n( '%d scout copied into their patrol.', '%d scouts copied into their patrols.', $copied, 'troop_press' ), $copied );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}
	?>
	<div class="trp-pm-tools">
		<form method="get">
			<input type="hidden" name="page" value="trp-patrol-members">
			<label for="trp-pm-term"><strong><?php esc_html_e( 'Term', 'troop_press' ); ?></strong></label>
			<select id="trp-pm-term" name="term" onchange="this.form.submit()">
				<?php foreach ( $terms as $id => $label ) : ?>
					<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $id, $term_id ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<noscript><?php submit_button( __( 'Show', 'troop_press' ), 'secondary', '', false ); ?></noscript>
		</form>

		<?php trp_term_lock_control( $term_id, 'trp-patrol-members' ); ?>

		<?php if ( count( $terms ) > 1 && ! $locked ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="trp_patrol_copy">
				<input type="hidden" name="term" value="<?php echo esc_attr( $term_id ); ?>">
				<?php wp_nonce_field( 'trp_patrol_copy' ); ?>
				<label for="trp-pm-from"><?php esc_html_e( 'Copy patrols from', 'troop_press' ); ?></label>
				<select id="trp-pm-from" name="from_term">
					<?php foreach ( $terms as $id => $label ) : ?>
						<?php
						if ( $id === $term_id ) {
							continue;
						}
						?>
						<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Copy', 'troop_press' ), 'secondary', '', false, array( 'title' => __( 'Places active scouts in the same active patrols as that term. Scouts already placed in this term are not moved.', 'troop_press' ) ) ); ?>
			</form>
		<?php endif; ?>

		<label for="trp-pm-filter" class="screen-reader-text"><?php esc_html_e( 'Filter by name', 'troop_press' ); ?></label>
		<input type="search" id="trp-pm-filter" placeholder="<?php esc_attr_e( 'Filter by name…', 'troop_press' ); ?>">

		<label for="trp-pm-order"><?php esc_html_e( 'Sort by', 'troop_press' ); ?></label>
		<select id="trp-pm-order">
			<option value="name"><?php esc_html_e( 'Last name', 'troop_press' ); ?></option>
			<option value="activity"><?php esc_html_e( 'Activity (green, yellow, red, grey), then last name', 'troop_press' ); ?></option>
			<option value="eagle"><?php esc_html_e( 'Eagle progress (done camping first), then last name', 'troop_press' ); ?></option>
		</select>

		<span class="trp-pm-status" role="status" aria-live="polite"></span>

		<?php // Patrols on or off for this term (0.4.27); the column buttons post this form too. ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="trp-pm-term-patrol">
			<input type="hidden" name="action" value="trp_patrol_term">
			<input type="hidden" name="term" value="<?php echo esc_attr( $term_id ); ?>">
			<?php wp_nonce_field( 'trp_patrol_term' ); ?>
			<?php if ( $others && trp_can( 'patrols', 'edit' ) && ! $locked ) : ?>
				<label for="trp-pm-add"><?php esc_html_e( 'Use a patrol this term', 'troop_press' ); ?></label>
				<select id="trp-pm-add" name="patrol_add">
					<option value=""><?php esc_html_e( '— Choose —', 'troop_press' ); ?></option>
					<?php foreach ( $others as $p ) : ?>
						<option value="<?php echo (int) $p['id']; ?>"><?php echo esc_html( $p['name'] . ( $p['section'] ? ' (' . $p['section'] . ')' : '' ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Add', 'troop_press' ), 'secondary', '', false ); ?>
			<?php endif; ?>
		</form>

		<?php // Online patrol selection (0.4.26): let unassigned scouts choose. ?>
		<a class="button" href="<?php echo esc_url( trp_pick_admin_url( array( 'term' => $term_id ) ) ); ?>">
			<?php
			$unplaced = count( $by_patrol[0] );
			/* translators: %d: scouts without a patrol */
			echo esc_html( $unplaced ? sprintf( _n( 'Online patrol selection (%d unassigned)', 'Online patrol selection (%d unassigned)', $unplaced, 'troop_press' ), $unplaced ) : __( 'Online patrol selection', 'troop_press' ) );
			?>
		</a>
	</div>

	<?php trp_pm_eagle_box(); // 0.4.62. ?>

	<?php if ( ! $patrols ) : ?>
		<div class="notice notice-warning inline"><p>
			<?php esc_html_e( 'There are no active patrols yet.', 'troop_press' ); ?>
			<a href="<?php echo esc_url( trp_admin_url( 'patrols', array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add a patrol', 'troop_press' ); ?></a>
		</p></div>
	<?php endif; ?>

	<?php trp_term_lock_notice( $term_id ); ?>

	<?php /* <p class="description"><?php esc_html_e( 'Drag scouts between columns. Each move is saved straight away. Numbers on the cards are ages.', 'troop_press' ); ?></p> */ ?>
	<?php trp_activity_styles(); ?>
	<p class="description">
		<?php esc_html_e( 'Drag scouts between columns. Each move is saved straight away. Numbers on the cards are ages.', 'troop_press' ); ?>
		<?php
		/* translators: %d: months */
		echo esc_html( sprintf( __( 'Dots show activity over the last %d months (hover for counts):', 'troop_press' ), max( 1, (int) trp_get_setting( 'activity_months' ) ) ) );
		?>
		<span class="trp-act-dot is-green"></span> <?php esc_html_e( 'active', 'troop_press' ); ?>
		<span class="trp-act-dot is-yellow"></span> <?php esc_html_e( 'somewhat', 'troop_press' ); ?>
		<span class="trp-act-dot is-red"></span> <?php esc_html_e( 'not active', 'troop_press' ); ?>
		<span class="trp-act-dot is-grey"></span> <?php esc_html_e( 'nothing recorded', 'troop_press' ); ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=trp-settings#activity' ) ); ?>"><?php esc_html_e( 'Change in Settings', 'troop_press' ); ?></a>
	</p>

	<div class="trp-pm-board<?php echo $locked ? ' is-locked' : ''; ?>" data-term="<?php echo esc_attr( $term_id ); ?>">
		<div class="trp-pm-unassigned">
			<?php trp_pm_column( 0, __( 'Unassigned', 'troop_press' ), $by_patrol[0] ); ?>
			<?php if ( $remote ) : ?>
				<?php // Not a drop target: remote scouts are not placed in patrols. ?>
				<div class="trp-pm-col trp-pm-remote">
					<div class="trp-pm-head">
						<h2><?php esc_html_e( 'Remote scouts', 'troop_press' ); ?><span class="trp-pm-section"><?php esc_html_e( 'Not placed in patrols. Untick Remote scout on their roster record to place one.', 'troop_press' ); ?></span></h2>
						<span class="trp-pm-count"><?php echo count( $remote ); ?></span>
					</div>
					<ul class="trp-pm-remote-list">
						<?php
						foreach ( $remote as $person ) {
							trp_pm_card( $person );
						}
						?>
					</ul>
				</div>
			<?php endif; ?>
		</div>
		<div class="trp-pm-patrols">
			<?php
			foreach ( $patrols as $patrol ) {
				// trp_pm_column( (int) $patrol['id'], $patrol['name'], $by_patrol[ (int) $patrol['id'] ], $patrol );
				$patrol['term']     = $term_id;
				$patrol['can_edit'] = trp_can( 'patrols', 'edit' ) && ! $locked;
				trp_pm_column( (int) $patrol['id'], $patrol['name'], $by_patrol[ (int) $patrol['id'] ], $patrol );
			}
			?>
		</div>
	</div>
	<?php
	echo '</div>';
}
