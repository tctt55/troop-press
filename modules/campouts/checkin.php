<?php
/**
 * The check-in sheet: a stand-alone page for checking people in and out at an event.
 *
 *   /?trp_checkin=<token>        A role holder's personal link (no log-in). Works
 *                                in the event's window (includes/event-roles.php).
 *   /?trp_checkin_event=<id>     TroopPress admins, logged in, any time.
 *
 * Laid out like the paper sheet: No show, name, patrol, In, Out, each camping
 * night, Day only, Notes. Each row saves as soon as it changes; changes made
 * without signal wait on the phone and are sent when it is back. Print gives
 * the paper sheet, with blank rows for walk-ins.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who is using the sheet, and whether they may.
 *
 * @param string $token    Token ('' for the admin link).
 * @param int    $event_id Event (admin link).
 * @return array|WP_Error event, by_name (string|null), user (int), token, editable (bool)
 */
function trp_checkin_context( $token, $event_id ) {
	global $wpdb;
	if ( '' !== $token ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$a     = $wpdb->get_row( $wpdb->prepare( 'SELECT rp.*, r.first_name, r.last_name, r.goes_by FROM ' . trp_er_table( 'people' ) . " rp JOIN {$wpdb->prefix}trp_roster r ON r.id = rp.roster_id WHERE rp.token = %s", $token ), ARRAY_A );
		$roles = trp_event_roles();
		$e     = $a ? trp_event_get( (int) $a['event_id'] ) : null;
		if ( ! $a || ! $e || empty( $roles[ (int) $a['role_id'] ]['can_checkin'] ) ) {
			return new WP_Error( 'token', __( 'This check-in link is not valid. Ask the troop for a new one.', 'troop_press' ) );
		}
		$window = trp_er_window( $e );
		$today  = current_time( 'Y-m-d' );
		if ( $today < $window[0] || $today > $window[1] ) {
			return new WP_Error(
				'window',
				sprintf(
					/* translators: 1: event, 2: from date, 3: to date */
					__( 'The check-in link for %1$s works from %2$s to %3$s.', 'troop_press' ),
					$e['title'],
					date_i18n( 'M j, Y', strtotime( $window[0] ) ),
					date_i18n( 'M j, Y', strtotime( $window[1] ) )
				)
			);
		}
		return array(
			'event'    => $e,
			'by_name'  => trp_er_name( $a ) . ' (' . $roles[ (int) $a['role_id'] ]['name'] . ')',
			'user'     => 0,
			'token'    => $token,
			'editable' => 'locked' !== $e['attendance_status'],
		);
	}
	if ( ! current_user_can( trp_admin_capability() ) ) {
		return new WP_Error( 'login', __( 'Log in as a TroopPress admin to open the check-in sheet.', 'troop_press' ) );
	}
	$e = trp_event_get( $event_id );
	if ( ! $e ) {
		return new WP_Error( 'event', __( 'Event not found.', 'troop_press' ) );
	}
	return array(
		'event'    => $e,
		'by_name'  => null,
		'user'     => get_current_user_id(),
		'token'    => '',
		'editable' => 'locked' !== $e['attendance_status'],
	);
}

/**
 * Everyone on the sheet (any status), one list by last name.
 *
 * @param array $e Event row.
 * @return array[]
 */
function trp_checkin_people( $e ) {
	$p    = trp_er_people( $e, array_keys( trp_attendance_statuses() ) );
	$list = array_merge( $p['youth'], $p['adult'] );
	foreach ( $list as &$r ) {
		$r['is_youth'] = (int) $r['is_youth'];
	}
	unset( $r );
	usort(
		$list,
		function ( $a, $b ) {
			return strcasecmp( $a['last_name'] . ' ' . $a['first_name'], $b['last_name'] . ' ' . $b['first_name'] );
		}
	);
	return $list;
}

/**
 * One row of the sheet.
 *
 * @param array $p        Person (from trp_checkin_people()).
 * @param array $e        Event row.
 * @param bool  $editable Can change.
 * @return string
 */
function trp_checkin_row( $p, $e, $editable ) {
	$camping = trp_event_camping_nights( $e );
	$there   = 'present' === $p['status'] ? trp_attendance_night_list( $e, $p ) : array();
	$in      = 'present' === $p['status'] || ( $p['checked_in_at'] && 'no_show' !== $p['status'] );
	$dis     = $editable ? '' : ' disabled';
	$rid     = (int) $p['id'];
	$group   = $p['patrol'] ? $p['patrol'] : ( $p['is_youth'] ? '' : __( 'Adult', 'troop_press' ) );
	$box     = function ( $field, $on, $label, $value = '1' ) use ( $dis, $p ) {
		return '<td class="c-box"><input type="checkbox" data-f="' . esc_attr( $field ) . '" value="' . esc_attr( $value ) . '"' . checked( $on, true, false ) . $dis . ' aria-label="' . esc_attr( $p['name'] . ': ' . $label ) . '"></td>';
	};

	$h  = '<tr class="trp-ci-row' . ( 'no_show' === $p['status'] ? ' is-noshow' : '' ) . ( $in ? ' is-in' : '' ) . '" data-rid="' . $rid . '" data-search="' . esc_attr( strtolower( $p['name'] . ' ' . $p['first_name'] . ' ' . $group ) ) . '">';
	$h .= $box( 'noshow', 'no_show' === $p['status'], __( 'No show', 'troop_press' ) );
	$h .= '<td class="c-name"><span class="first">' . esc_html( ! empty( $p['goes_by'] ) ? $p['goes_by'] : $p['first_name'] ) . '</span> <span class="last">' . esc_html( $p['last_name'] ) . '</span>';
	if ( $p['roles'] ) {
		$h .= ' <span class="tag">' . esc_html( implode( ', ', $p['roles'] ) ) . '</span>';
	}
	$h .= '</td><td class="c-patrol">' . esc_html( $group ) . '</td>';
	$h .= $box( 'in', $in, __( 'Check in', 'troop_press' ) );
	$h .= $box( 'out', (bool) $p['checked_out_at'], __( 'Check out', 'troop_press' ) );
	foreach ( $camping as $night ) {
		$h .= $box( 'night', in_array( $night, $there, true ), date_i18n( 'l', strtotime( $night ) ) . ' ' . __( 'night', 'troop_press' ), $night );
	}
	$h .= $box( 'day', 'day_only' === $p['status'], __( 'Day only', 'troop_press' ) );
	$h .= '<td class="c-note"><input type="text" data-f="note" maxlength="255" value="' . esc_attr( (string) $p['note'] ) . '"' . $dis . ' aria-label="' . esc_attr( $p['name'] . ': ' . __( 'notes', 'troop_press' ) ) . '"></td>';
	return $h . '</tr>';
}

/** Serve the sheet (template_redirect). */
function trp_checkin_maybe_render() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	if ( ! isset( $_GET['trp_checkin'] ) && ! isset( $_GET['trp_checkin_event'] ) ) {
		return;
	}
	$token    = isset( $_GET['trp_checkin'] ) ? sanitize_text_field( wp_unslash( $_GET['trp_checkin'] ) ) : '';
	$event_id = isset( $_GET['trp_checkin_event'] ) ? absint( $_GET['trp_checkin_event'] ) : 0;
	// phpcs:enable
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	if ( '' === $token && ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( add_query_arg( 'trp_checkin_event', $event_id, home_url( '/' ) ) ) );
		exit;
	}
	$ctx = trp_checkin_context( $token, $event_id );
	trp_checkin_render( $ctx );
	exit;
}
add_action( 'template_redirect', 'trp_checkin_maybe_render', 1 );

/**
 * The page.
 *
 * @param array|WP_Error $ctx From trp_checkin_context().
 */
function trp_checkin_render( $ctx ) {
	$title = is_wp_error( $ctx ) ? __( 'Check-in', 'troop_press' ) : __( 'Check-in', 'troop_press' ) . ': ' . $ctx['event']['title'];
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;font:15px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1d2327;background:#f3f4f2}
.wrap{max-width:1150px;margin:0 auto;padding:12px}
h1{font-size:1.35rem;margin:.2rem 0}
.sub{color:#50575e;margin:0 0 .6rem}
.msg{background:#fff;border-left:4px solid #b7791f;padding:12px 14px;margin:24px 0}
.bar{position:sticky;top:0;z-index:2;display:flex;flex-wrap:wrap;gap:8px;align-items:center;background:#23592c;color:#fff;padding:8px 10px;border-radius:6px;margin:0 0 8px}
.bar input[type=search]{flex:1 1 180px;min-width:0;padding:8px 10px;border:0;border-radius:4px;font-size:16px}
.bar button{padding:8px 12px;border:1px solid #fff;background:transparent;color:#fff;border-radius:4px;font-size:14px;cursor:pointer}
.count{font-weight:700;white-space:nowrap}
.status{font-size:13px;white-space:nowrap}
.status.is-wait{background:#f5e3bd;color:#5c3d00;padding:2px 8px;border-radius:10px}
.table{overflow-x:auto;background:#fff;border-radius:6px;border:1px solid #dcdcde}
table{border-collapse:collapse;width:100%;min-width:640px}
th,td{border-bottom:1px solid #e5e5e5;padding:4px 6px;text-align:left;vertical-align:middle}
th{font-size:12px;line-height:1.2;background:#f6f7f7;position:sticky;top:0}
th.c-box{text-align:center;width:56px}
td.c-box{text-align:center}
td.c-box input{width:26px;height:26px;margin:0;accent-color:#337a3d;cursor:pointer}
td.c-box:first-child input{accent-color:#b32d2e}
.c-name{white-space:nowrap}.c-name .last{font-weight:700}
.c-patrol{font-size:13px;color:#50575e}
.c-note input{width:100%;min-width:120px;padding:6px;border:1px solid #c3c4c7;border-radius:3px;font-size:15px}
.tag{font-size:11px;background:#d3e7d6;color:#23592c;border-radius:8px;padding:1px 6px;white-space:nowrap}
tr.is-in td{background:#eef6ef}
tr.is-noshow td{background:#f6eaea;color:#787c82}
tr.is-hidden{display:none}
tr.is-saving .c-name::after{content:" …";color:#787c82}
.add{margin:10px 0;display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.add input{flex:1 1 240px;padding:8px 10px;font-size:16px;border:1px solid #c3c4c7;border-radius:4px}
.add button{padding:8px 14px;font-size:15px;background:#337a3d;color:#fff;border:0;border-radius:4px}
.add-msg{flex-basis:100%;margin:0;color:#50575e}
.print-only{display:none}
@media print{
	@page{size:landscape;margin:10mm}
	body{background:#fff;font-size:11px}
	.bar,.add,.no-print{display:none!important}
	.table{border:0;overflow:visible}
	table{min-width:0}
	th{position:static}
	tr.is-hidden{display:table-row}
	tr.is-in td,tr.is-noshow td{background:none}
	td.c-box input{width:14px;height:14px}
	.c-note input{border:0;padding:0}
	.print-only{display:table-row}
	tr{page-break-inside:avoid}
}
</style>
</head>
<body>
<div class="wrap">
	<?php if ( is_wp_error( $ctx ) ) : ?>
		<h1><?php esc_html_e( 'Check-in', 'troop_press' ); ?></h1>
		<p class="msg"><?php echo esc_html( $ctx->get_error_message() ); ?></p>
	<?php else : ?>
		<?php
		$e       = $ctx['event'];
		$people  = trp_checkin_people( $e );
		$camping = trp_event_camping_nights( $e );
		$on      = array_flip( wp_list_pluck( $people, 'id' ) );
		$others  = $ctx['editable'] ? trp_checkin_add_options( $on ) : array();
		?>
		<h1><?php echo esc_html( $e['title'] ); ?></h1>
		<p class="sub">
			<?php
			echo esc_html( trp_event_date_range( $e['start_date'], $e['end_date'] ) );
			if ( $ctx['by_name'] ) {
				/* translators: %s: name and role */
				echo ' · ' . esc_html( sprintf( __( 'Checking in as %s', 'troop_press' ), $ctx['by_name'] ) );
			}
			?>
		</p>
		<?php if ( ! $ctx['editable'] ) : ?>
			<p class="msg"><?php esc_html_e( 'Attendance for this event is locked, so this sheet is read-only.', 'troop_press' ); ?></p>
		<?php endif; ?>
		<div class="bar">
			<span class="count" id="ci-count"></span>
			<input type="search" id="ci-filter" placeholder="<?php esc_attr_e( 'Find a name or patrol…', 'troop_press' ); ?>" aria-label="<?php esc_attr_e( 'Find a name or patrol', 'troop_press' ); ?>">
			<span class="status" id="ci-status" role="status"></span>
			<button type="button" onclick="window.print()"><?php esc_html_e( 'Print', 'troop_press' ); ?></button>
		</div>
		<div class="table">
			<table>
				<thead><tr>
					<th class="c-box"><?php esc_html_e( 'No show', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Patrol', 'troop_press' ); ?></th>
					<th class="c-box"><?php esc_html_e( 'In', 'troop_press' ); ?></th>
					<th class="c-box"><?php esc_html_e( 'Out', 'troop_press' ); ?></th>
					<?php foreach ( $camping as $night ) : ?>
						<th class="c-box"><?php echo esc_html( date_i18n( 'D', strtotime( $night ) ) ); ?><br><?php esc_html_e( 'night', 'troop_press' ); ?></th>
					<?php endforeach; ?>
					<th class="c-box"><?php esc_html_e( 'Day only', 'troop_press' ); ?></th>
					<th><?php esc_html_e( 'Notes', 'troop_press' ); ?></th>
				</tr></thead>
				<tbody id="ci-rows">
					<?php
					foreach ( $people as $p ) {
						echo trp_checkin_row( $p, $e, $ctx['editable'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function.
					}
					for ( $i = 0; $i < 15; $i++ ) {
						echo '<tr class="print-only">' . str_repeat( '<td class="c-box"><input type="checkbox" disabled></td>', 1 ) . '<td>&nbsp;</td><td></td>' . str_repeat( '<td class="c-box"><input type="checkbox" disabled></td>', 3 + count( $camping ) ) . '<td></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
					}
					?>
				</tbody>
			</table>
		</div>
		<?php if ( $ctx['editable'] ) : ?>
			<div class="add">
				<input type="text" id="ci-add" list="ci-add-list" autocomplete="off" placeholder="<?php esc_attr_e( 'Walk-in? Type their name…', 'troop_press' ); ?>" aria-label="<?php esc_attr_e( 'Add a walk-in', 'troop_press' ); ?>">
				<datalist id="ci-add-list">
					<?php foreach ( $others as $o ) : ?>
						<option value="<?php echo esc_attr( $o['label'] ); ?>" data-id="<?php echo (int) $o['id']; ?>"></option>
					<?php endforeach; ?>
				</datalist>
				<button type="button" id="ci-add-btn"><?php esc_html_e( 'Add', 'troop_press' ); ?></button>
				<p class="add-msg" id="ci-add-msg"><?php esc_html_e( 'Anyone on the troop roster. Someone not on it? Write them on the paper sheet or in a note, and an admin will add them.', 'troop_press' ); ?></p>
			</div>
			<?php trp_checkin_script( $ctx ); ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
</body>
</html>
	<?php
}

/**
 * Active roster members not on the sheet yet, for the walk-in list.
 *
 * @param array $on Roster IDs already on the sheet (as keys).
 * @return array[] id, label
 */
function trp_checkin_add_options( $on ) {
	global $wpdb;
	$out = array();
	foreach ( $wpdb->get_results( "SELECT id, first_name, last_name, goes_by, member_type FROM {$wpdb->prefix}trp_roster WHERE status = 'active' ORDER BY last_name, first_name", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( isset( $on[ (int) $r['id'] ] ) ) {
			continue;
		}
		$out[] = array(
			'id'    => (int) $r['id'],
			'label' => trp_er_name( $r ) . ( 'youth' === $r['member_type'] ? '' : ' (' . __( 'adult', 'troop_press' ) . ')' ),
		);
	}
	return $out;
}

/**
 * The sheet's script: save each row as it changes, queue when offline.
 *
 * @param array $ctx Context.
 */
function trp_checkin_script( $ctx ) {
	$id   = (int) $ctx['event']['id'];
	$data = array(
		'ajax'  => admin_url( 'admin-ajax.php' ),
		'token' => $ctx['token'],
		'event' => $id,
		'nonce' => '' === $ctx['token'] ? wp_create_nonce( 'trp_checkin_' . $id ) : '',
		'key'   => 'trp_checkin_' . ( '' !== $ctx['token'] ? substr( md5( $ctx['token'] ), 0, 12 ) : 'e' . $id ),
		'msg'   => array(
			/* translators: 1: checked in, 2: on the sheet */
			'count'   => __( '%1$d of %2$d in', 'troop_press' ),
			'saved'   => __( 'All saved', 'troop_press' ),
			'saving'  => __( 'Saving…', 'troop_press' ),
			/* translators: %d: number of people */
			'waiting' => __( 'No signal: %d waiting, will send when back', 'troop_press' ),
			'pick'    => __( 'Pick a name from the list.', 'troop_press' ),
			'failed'  => __( 'Could not add them. Try again when you have signal.', 'troop_press' ),
			'error'   => __( 'Not saved: reload the page.', 'troop_press' ),
		),
	);
	?>
<script>
( function () {
	var C = <?php echo wp_json_encode( $data ); ?>;
	var rows = document.getElementById( "ci-rows" ), status = document.getElementById( "ci-status" );
	var queue = {};
	try { queue = JSON.parse( localStorage.getItem( C.key ) || "{}" ) || {}; } catch ( e ) {}
	var busy = false, timer = null;

	function fmt( s ) { var a = [].slice.call( arguments, 1 ); var i = 0; return s.replace( /%(\d\$)?d/g, function () { return a[ i++ ]; } ); }
	function store() { try { localStorage.setItem( C.key, JSON.stringify( queue ) ); } catch ( e ) {} }
	function showStatus( text, wait ) { status.textContent = text; status.className = "status" + ( wait ? " is-wait" : "" ); }
	function count() {
		var all = rows.querySelectorAll( ".trp-ci-row" ), n = rows.querySelectorAll( ".trp-ci-row.is-in" ).length;
		document.getElementById( "ci-count" ).textContent = fmt( C.msg.count, n, all.length );
	}
	function read( tr ) {
		var d = { rid: tr.dataset.rid, nights: [] };
		tr.querySelectorAll( "input[data-f]" ).forEach( function ( i ) {
			var f = i.dataset.f;
			if ( f === "note" ) { d.note = i.value; }
			else if ( f === "night" ) { if ( i.checked ) { d.nights.push( i.value ); } }
			else { d[ f ] = i.checked ? 1 : 0; }
		} );
		return d;
	}
	function post( action, fields ) {
		var body = new FormData();
		body.append( "action", action );
		body.append( "token", C.token );
		body.append( "event", C.event );
		body.append( "_wpnonce", C.nonce );
		Object.keys( fields ).forEach( function ( k ) {
			if ( Array.isArray( fields[ k ] ) ) { fields[ k ].forEach( function ( v ) { body.append( k + "[]", v ); } ); }
			else { body.append( k, fields[ k ] ); }
		} );
		return fetch( C.ajax, { method: "POST", body: body, credentials: "same-origin" } ).then( function ( r ) {
			return r.json().then( function ( j ) { return { ok: r.ok, json: j }; } );
		} );
	}
	function flush() {
		clearTimeout( timer );
		var ids = Object.keys( queue );
		if ( ! ids.length ) { showStatus( C.msg.saved ); return; }
		if ( busy ) { return; }
		busy = true;
		showStatus( C.msg.saving );
		var rid = ids[ 0 ], d = queue[ rid ];
		post( "trp_checkin_save", d ).then( function ( r ) {
			busy = false;
			if ( r.ok && r.json && r.json.success ) {
				if ( queue[ rid ] === d ) { delete queue[ rid ]; store(); }
				var tr = rows.querySelector( '[data-rid="' + rid + '"]' );
				if ( tr ) { tr.classList.remove( "is-saving" ); }
				flush();
			} else {
				showStatus( ( r.json && r.json.data && r.json.data.message ) || C.msg.error, true );
			}
		} ).catch( function () {
			busy = false;
			showStatus( fmt( C.msg.waiting, Object.keys( queue ).length ), true );
			timer = setTimeout( flush, 15000 );
		} );
	}
	function changed( tr, input ) {
		var f = input.dataset.f;
		// Keep the boxes consistent, like on paper.
		if ( f === "in" && input.checked ) {
			tr.querySelector( '[data-f="noshow"]' ).checked = false;
			var nights = tr.querySelectorAll( '[data-f="night"]' ), any = false;
			nights.forEach( function ( n ) { any = any || n.checked; } );
			if ( ! any && ! tr.querySelector( '[data-f="day"]' ).checked ) { nights.forEach( function ( n ) { n.checked = true; } ); }
		}
		if ( f === "day" && input.checked ) {
			tr.querySelector( '[data-f="noshow"]' ).checked = false;
			tr.querySelector( '[data-f="in"]' ).checked = true;
			tr.querySelectorAll( '[data-f="night"]' ).forEach( function ( n ) { n.checked = false; } );
		}
		if ( f === "night" && input.checked ) {
			tr.querySelector( '[data-f="day"]' ).checked = false;
			tr.querySelector( '[data-f="in"]' ).checked = true;
			tr.querySelector( '[data-f="noshow"]' ).checked = false;
		}
		if ( f === "noshow" && input.checked ) {
			tr.querySelectorAll( 'input[type=checkbox][data-f]:not([data-f="noshow"])' ).forEach( function ( n ) { n.checked = false; } );
		}
		if ( f === "out" && input.checked ) { tr.querySelector( '[data-f="in"]' ).checked = true; }
		tr.classList.toggle( "is-in", tr.querySelector( '[data-f="in"]' ).checked );
		tr.classList.toggle( "is-noshow", tr.querySelector( '[data-f="noshow"]' ).checked );
		tr.classList.add( "is-saving" );
		queue[ tr.dataset.rid ] = read( tr );
		store();
		count();
		flush();
	}
	rows.addEventListener( "change", function ( e ) {
		var tr = e.target.closest( ".trp-ci-row" );
		if ( tr && e.target.dataset.f ) { changed( tr, e.target ); }
	} );
	document.getElementById( "ci-filter" ).addEventListener( "input", function () {
		var q = this.value.toLowerCase().trim();
		rows.querySelectorAll( ".trp-ci-row" ).forEach( function ( tr ) { tr.classList.toggle( "is-hidden", q !== "" && tr.dataset.search.indexOf( q ) === -1 ); } );
	} );
	var add = document.getElementById( "ci-add" ), addMsg = document.getElementById( "ci-add-msg" );
	document.getElementById( "ci-add-btn" ).addEventListener( "click", function () {
		var opt = [].find.call( document.querySelectorAll( "#ci-add-list option" ), function ( o ) { return o.value === add.value; } );
		if ( ! opt ) { addMsg.textContent = C.msg.pick; return; }
		post( "trp_checkin_add", { rid: opt.dataset.id } ).then( function ( r ) {
			if ( ! ( r.ok && r.json && r.json.success ) ) { addMsg.textContent = ( r.json && r.json.data && r.json.data.message ) || C.msg.failed; return; }
			var t = document.createElement( "tbody" );
			t.innerHTML = r.json.data.html;
			var tr = t.firstElementChild;
			rows.insertBefore( tr, rows.firstElementChild );
			opt.remove();
			add.value = "";
			addMsg.textContent = r.json.data.message;
			count();
		} ).catch( function () { addMsg.textContent = C.msg.failed; } );
	} );
	window.addEventListener( "online", flush );
	count();
	flush();
} )();
</script>
	<?php
}

/* ----- Saving (admin-ajax, with or without a log-in) ----- */

/**
 * Context for an AJAX request, or a JSON error.
 *
 * @return array
 */
function trp_checkin_ajax_context() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- the token is the credential; the admin link checks a nonce below.
	$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
	$event = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0;
	// phpcs:enable
	if ( '' === $token && ! check_ajax_referer( 'trp_checkin_' . $event, '_wpnonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Your session expired. Reload the page.', 'troop_press' ) ), 403 );
	}
	$ctx = trp_checkin_context( $token, $event );
	if ( is_wp_error( $ctx ) ) {
		wp_send_json_error( array( 'message' => $ctx->get_error_message() ), 403 );
	}
	if ( ! $ctx['editable'] ) {
		wp_send_json_error( array( 'message' => __( 'Attendance is locked.', 'troop_press' ) ), 400 );
	}
	return $ctx;
}

/**
 * Save one row. The boxes become an attendance status: No show, else Day
 * only, else In = Present, else Registered.
 */
function trp_checkin_ajax_save() {
	global $wpdb;
	$ctx = trp_checkin_ajax_context();
	$e   = $ctx['event'];
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- see trp_checkin_ajax_context().
	$rid    = isset( $_POST['rid'] ) ? absint( $_POST['rid'] ) : 0;
	$flag   = function ( $k ) {
		return ! empty( $_POST[ $k ] );
	};
	$nights = isset( $_POST['nights'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['nights'] ) ) : array();
	$note   = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
	// phpcs:enable
	$table = trp_ev_table( 'attendance' );
	// Only people already on this event's sheet (walk-ins are added first).
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, checked_in_at, checked_out_at FROM {$table} WHERE event_id = %d AND roster_id = %d", $e['id'], $rid ), ARRAY_A );
	if ( ! $row ) {
		wp_send_json_error( array( 'message' => __( 'That person is not on this sheet. Reload the page.', 'troop_press' ) ), 404 );
	}

	if ( $flag( 'noshow' ) ) {
		$status = 'no_show';
	} elseif ( $flag( 'day' ) ) {
		$status = 'day_only';
	} elseif ( $flag( 'in' ) ) {
		$status = 'present';
	} else {
		$status = 'registered';
	}
	$in = array(
		'status' => $status,
		'note'   => $note,
	);
	if ( trp_event_camping_nights( $e ) && in_array( $status, array( 'present', 'day_only' ), true ) ) {
		$in['nights_on_form'] = 1;
		$in['nights']         = 'present' === $status ? $nights : array();
	}
	trp_ev_save_rows( $e, array( $rid ), array( $rid => $in ), $ctx['user'], $ctx['by_name'], 'checkin' );

	$now = current_time( 'mysql', true );
	$in_on  = in_array( $status, array( 'present', 'day_only' ), true );
	$out_on = $in_on && $flag( 'out' );
	$wpdb->update(
		$table,
		array(
			'checked_in_at'  => $in_on ? ( $row['checked_in_at'] ? $row['checked_in_at'] : $now ) : null,
			'checked_out_at' => $out_on ? ( $row['checked_out_at'] ? $row['checked_out_at'] : $now ) : null,
		),
		array( 'id' => (int) $row['id'] )
	);
	wp_send_json_success();
}
add_action( 'wp_ajax_trp_checkin_save', 'trp_checkin_ajax_save' );
add_action( 'wp_ajax_nopriv_trp_checkin_save', 'trp_checkin_ajax_save' );

/** Add a walk-in (anyone active on the roster), checked in. */
function trp_checkin_ajax_add() {
	global $wpdb;
	$ctx = trp_checkin_ajax_context();
	$e   = $ctx['event'];
	$rid = isset( $_POST['rid'] ) ? absint( $_POST['rid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see trp_checkin_ajax_context().
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_roster WHERE id = %d AND status = 'active'", $rid ) ) ) {
		wp_send_json_error( array( 'message' => __( 'Pick a name from the list.', 'troop_press' ) ), 400 );
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$have = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . trp_ev_table( 'attendance' ) . ' WHERE event_id = %d AND roster_id = %d', $e['id'], $rid ) );
	if ( ! $have ) {
		$in = array(
			'status' => 'present',
		);
		$camping = trp_event_camping_nights( $e );
		if ( $camping ) {
			$in['nights_on_form'] = 1;
			$in['nights']         = $camping;
		}
		trp_ev_save_rows( $e, array( $rid ), array( $rid => $in ), $ctx['user'], $ctx['by_name'], 'checkin' );
		$wpdb->update( trp_ev_table( 'attendance' ), array( 'checked_in_at' => current_time( 'mysql', true ) ), array( 'event_id' => (int) $e['id'], 'roster_id' => $rid ) );
	}
	foreach ( trp_checkin_people( $e ) as $p ) {
		if ( (int) $p['id'] === $rid ) {
			wp_send_json_success(
				array(
					'html'    => trp_checkin_row( $p, $e, true ),
					/* translators: %s: name */
					'message' => sprintf( __( '%s added and checked in.', 'troop_press' ), $p['name'] ),
				)
			);
		}
	}
	wp_send_json_error( array( 'message' => __( 'Could not add them.', 'troop_press' ) ), 500 );
}
add_action( 'wp_ajax_trp_checkin_add', 'trp_checkin_ajax_add' );
add_action( 'wp_ajax_nopriv_trp_checkin_add', 'trp_checkin_ajax_add' );
