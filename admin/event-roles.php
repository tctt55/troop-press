<?php
/**
 * TroopPress > Events > Event Roles, and the roles panel on each event's page:
 * assign adults, and copy or email check-in links.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function trp_er_register_entity( $entities ) {
	$entities['event_roles'] = array(
		'table'      => trp_er_table( 'roles' ),
		'menu'       => __( 'Event Roles', 'troop_press' ),
		'plural'     => __( 'Event Roles', 'troop_press' ),
		'singular'   => __( 'Event Role', 'troop_press' ),
		'timestamps' => true,
		'in_use'     => array(
			array(
				'table'  => trp_er_table( 'people' ),
				'column' => 'role_id',
			),
		),
		'fields'     => array(
			'name'            => array(
				'label'    => __( 'Name', 'troop_press' ),
				'type'     => 'text',
				'max'      => 100,
				'required' => true,
			),
			'show_default'    => array(
				'label'       => __( 'Show on every event', 'troop_press' ),
				'type'        => 'checkbox',
				'default'     => 1,
				'description' => __( 'Listed on every campout-style event (one with nights, or on the campouts page), even before anyone is assigned. Untick for roles only some events need; you can still assign them on any event.', 'troop_press' ),
			),
			'can_checkin'     => array(
				'label'       => __( 'Can check people in', 'troop_press' ),
				'type'        => 'checkbox',
				'default'     => 0,
				'description' => __( 'People in this role get a personal check-in link (no log-in needed) to check scouts and adults in and out.', 'troop_press' ),
			),
			'allows_multiple' => array(
				'label'       => __( 'Allows multiple', 'troop_press' ),
				'type'        => 'checkbox',
				'default'     => 0,
				'description' => __( 'Tick if more than one person can have this role at an event.', 'troop_press' ),
			),
			'sort_order'      => array(
				'label'       => __( 'Sort order', 'troop_press' ),
				'type'        => 'int',
				'default'     => 0,
				'description' => __( 'Lower numbers are listed first. Easier: drag the rows on the Event Roles list.', 'troop_press' ),
			),
			'is_active'       => array(
				'label'       => __( 'Active', 'troop_press' ),
				'type'        => 'checkbox',
				'default'     => 1,
				'description' => __( 'Untick to retire a role without losing past assignments.', 'troop_press' ),
			),
		),
		'list'       => array(
			'select'   => 'r.*, ( SELECT COUNT(*) FROM ' . trp_er_table( 'people' ) . ' p WHERE p.role_id = r.id ) AS assigned',
			'from'     => trp_er_table( 'roles' ) . ' r',
			'primary'  => 'name',
			'columns'  => array(
				'name'            => __( 'Name', 'troop_press' ),
				'show_default'    => __( 'Every event', 'troop_press' ),
				'can_checkin'     => __( 'Check-in', 'troop_press' ),
				'allows_multiple' => __( 'Multiple', 'troop_press' ),
				'is_active'       => __( 'Active', 'troop_press' ),
				'assigned'        => __( 'Times assigned', 'troop_press' ),
			),
			'render'   => array(
				'show_default'    => 'trp_er_render_default_cell',
				'can_checkin'     => 'trp_er_render_checkin_cell',
				'allows_multiple' => 'trp_er_render_multiple_cell',
				'is_active'       => 'trp_er_render_active_cell',
			),
			'sortable' => array(
				'name' => array( 'r.sort_order', 'r.name' ),
			),
			'default'    => array( 'name', 'asc' ), // "name" sorts by the set order (sort_order), then name.
			'tiebreak'   => 'r.id ASC',
			'drag_order' => 'sort_order', // Drag rows to set the order (admin.php).
			'search'   => array( 'r.name' ),
		),
	);
	return $entities;
}
add_filter( 'trp_admin_entities', 'trp_er_register_entity' );

/**
 * ✓ / — for a checkbox column.
 *
 * @param mixed $value Column value.
 * @return string
 */
function trp_er_flag( $value ) {
	return (int) $value ? '✓' : '<span style="color:#646970">—</span>';
}
function trp_er_render_default_cell( $item ) {
	return trp_er_flag( $item['show_default'] );
}
function trp_er_render_checkin_cell( $item ) {
	return trp_er_flag( $item['can_checkin'] );
}
function trp_er_render_multiple_cell( $item ) {
	return trp_er_flag( $item['allows_multiple'] );
}
function trp_er_render_active_cell( $item ) {
	return trp_er_flag( $item['is_active'] );
}

/* ----- Panel on the event page ----- */

/**
 * The Event roles panel (called from trp_ev_render_view()).
 *
 * @param array $event Event row.
 */
function trp_er_render_panel( $event ) {
	global $wpdb;
	$id     = (int) $event['id'];
	$board  = trp_er_board( $event );
	$roles  = array_filter(
		trp_event_roles(),
		function ( $r ) {
			return (int) $r['is_active'];
		}
	);
	$adults = $wpdb->get_results( "SELECT id, first_name, last_name, goes_by, member_type, status FROM {$wpdb->prefix}trp_roster WHERE member_type <> 'youth' ORDER BY (status = 'active') DESC, last_name, first_name", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$window = trp_er_window( $event );
	?>
	<div class="trp-er">
		<h2><?php esc_html_e( 'Event roles', 'troop_press' ); ?></h2>
		<?php if ( ! $board ) : ?>
			<p class="trp-ev-muted"><?php esc_html_e( 'No roles yet. Assign someone below.', 'troop_press' ); ?></p>
		<?php else : ?>
			<table class="widefat striped trp-er-table">
				<tbody>
				<?php foreach ( $board as $rid => $slot ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $slot['role']['name'] ); ?></th>
						<td>
							<?php if ( ! $slot['people'] ) : ?>
								<span class="trp-ev-muted"><?php esc_html_e( 'Open', 'troop_press' ); ?></span>
							<?php endif; ?>
							<?php foreach ( $slot['people'] as $a ) : ?>
								<?php $token = trp_er_token( $a ); ?>
								<div class="trp-er-person">
									<a href="<?php echo esc_url( trp_admin_url( 'roster', array( 'action' => 'view', 'id' => (int) $a['roster_id'] ) ) ); ?>"><?php echo esc_html( $a['name'] ); ?></a>
									<?php if ( '' !== $token ) : ?>
										<button type="button" class="button button-small trp-er-copy" data-link="<?php echo esc_attr( trp_er_checkin_url( $token ) ); ?>"><?php esc_html_e( 'Copy check-in link', 'troop_press' ); ?></button>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-ev-inline">
											<input type="hidden" name="action" value="trp_event_role_send">
											<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
											<input type="hidden" name="assignment" value="<?php echo (int) $a['id']; ?>">
											<?php wp_nonce_field( 'trp_event_' . $id ); ?>
											<button type="submit" class="button button-small"><?php echo esc_html( $a['sent_at'] ? __( 'Email link again', 'troop_press' ) : __( 'Email link', 'troop_press' ) ); ?></button>
										</form>
										<?php if ( $a['sent_at'] ) : ?>
											<span class="trp-ev-muted">
												<?php
												/* translators: %s: date */
												echo esc_html( sprintf( __( 'emailed %s', 'troop_press' ), mysql2date( 'M j', get_date_from_gmt( $a['sent_at'] ) ) ) );
												?>
											</span>
										<?php endif; ?>
									<?php endif; ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-ev-inline">
										<input type="hidden" name="action" value="trp_event_role_remove">
										<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
										<input type="hidden" name="assignment" value="<?php echo (int) $a['id']; ?>">
										<?php wp_nonce_field( 'trp_event_' . $id ); ?>
										<button type="submit" class="button-link trp-er-remove"><?php esc_html_e( 'Remove', 'troop_press' ); ?></button>
									</form>
								</div>
							<?php endforeach; ?>
						</td>
						<td class="trp-er-drop-cell">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-ev-inline trp-er-drop" data-people="<?php echo count( $slot['people'] ); ?>">
								<input type="hidden" name="action" value="trp_event_role_drop">
								<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
								<input type="hidden" name="role" value="<?php echo (int) $rid; ?>">
								<?php wp_nonce_field( 'trp_event_' . $id ); ?>
								<button type="submit" class="button-link trp-er-drop-btn" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: role name */ __( 'Remove the %s role from this event', 'troop_press' ), $slot['role']['name'] ) ); ?>"><?php esc_html_e( 'Remove role', 'troop_press' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
		$removed = array_filter(
			trp_er_hidden( $event ),
			function ( $rid ) use ( $roles, $board ) {
				return isset( $roles[ $rid ] ) && (int) $roles[ $rid ]['show_default'] && ! isset( $board[ $rid ] );
			}
		);
		?>
		<?php if ( $removed && trp_er_event_uses_defaults( $event ) ) : ?>
			<p class="trp-er-removed">
				<span class="trp-ev-muted"><?php esc_html_e( 'Not used at this event:', 'troop_press' ); ?></span>
				<?php foreach ( $removed as $rid ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-ev-inline">
						<input type="hidden" name="action" value="trp_event_role_restore">
						<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
						<input type="hidden" name="role" value="<?php echo (int) $rid; ?>">
						<?php wp_nonce_field( 'trp_event_' . $id ); ?>
						<?php echo esc_html( $roles[ $rid ]['name'] ); ?>
						<button type="submit" class="button-link"><?php esc_html_e( '(put back)', 'troop_press' ); ?></button>
					</form>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-er-assign">
			<input type="hidden" name="action" value="trp_event_role_assign">
			<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
			<input type="hidden" name="person" value="" id="trp-er-person-id">
			<?php wp_nonce_field( 'trp_event_' . $id ); ?>
			<label for="trp-er-role"><strong><?php esc_html_e( 'Assign:', 'troop_press' ); ?></strong></label>
			<select name="role" id="trp-er-role">
				<?php foreach ( $roles as $rid => $r ) : ?>
					<option value="<?php echo (int) $rid; ?>"><?php echo esc_html( $r['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="text" id="trp-er-person" list="trp-er-adults" autocomplete="off" placeholder="<?php esc_attr_e( 'Type an adult\'s name', 'troop_press' ); ?>">
			<datalist id="trp-er-adults">
				<?php foreach ( $adults as $r ) : ?>
					<option value="<?php echo esc_attr( $r['last_name'] . ', ' . ( $r['goes_by'] ? $r['goes_by'] : $r['first_name'] ) . ( 'active' !== $r['status'] ? ' (' . $r['status'] . ')' : '' ) ); ?>" data-id="<?php echo (int) $r['id']; ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<?php submit_button( __( 'Assign', 'troop_press' ), 'secondary', '', false ); ?>
		</form>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: from date, 2: to date */
					__( 'Check-in links work from %1$s to %2$s, until attendance is locked. To add a role, go to Settings > Events.', 'troop_press' ),
					date_i18n( 'M j', strtotime( $window[0] ) ),
					date_i18n( 'M j', strtotime( $window[1] ) )
				)
			);
			?>
			<a href="<?php echo esc_url( trp_er_checkin_url( '', $id ) ); ?>" target="_blank"><?php esc_html_e( 'Open the check-in sheet', 'troop_press' ); ?></a>
		</p>
	</div>
	<script>
	( function () {
		var box = document.querySelector( ".trp-er" );
		if ( ! box ) { return; }
		box.addEventListener( "click", function ( e ) {
			var b = e.target.closest( ".trp-er-copy" );
			if ( ! b ) { return; }
			var done = function () { var t = b.textContent; b.textContent = <?php echo wp_json_encode( __( 'Copied', 'troop_press' ) ); ?>; setTimeout( function () { b.textContent = t; }, 1500 ); };
			if ( navigator.clipboard ) { navigator.clipboard.writeText( b.dataset.link ).then( done, function () { window.prompt( "", b.dataset.link ); } ); }
			else { window.prompt( "", b.dataset.link ); }
		} );
		box.querySelectorAll( ".trp-er-remove" ).forEach( function ( b ) {
			b.form.addEventListener( "submit", function ( e ) {
				if ( ! confirm( <?php echo wp_json_encode( __( 'Remove this person from the role? Their check-in link stops working.', 'troop_press' ) ); ?> ) ) { e.preventDefault(); }
			} );
		} );
		// Removing a role that has people takes them off it too.
		box.querySelectorAll( ".trp-er-drop" ).forEach( function ( f ) {
			f.addEventListener( "submit", function ( e ) {
				if ( f.dataset.people !== "0" && ! confirm( <?php echo wp_json_encode( __( 'Remove this role from the event? The people in it are taken off it, and their check-in links stop working.', 'troop_press' ) ); ?> ) ) { e.preventDefault(); }
			} );
		} );
		var form = box.querySelector( ".trp-er-assign" ), input = document.getElementById( "trp-er-person" );
		form.addEventListener( "submit", function ( e ) {
			var opt = Array.prototype.find.call( document.querySelectorAll( "#trp-er-adults option" ), function ( o ) { return o.value === input.value; } );
			if ( ! opt ) { e.preventDefault(); alert( <?php echo wp_json_encode( __( 'Pick a name from the list.', 'troop_press' ) ); ?> ); return; }
			document.getElementById( "trp-er-person-id" ).value = opt.dataset.id;
		} );
	} )();
	</script>
	<?php
}

/**
 * Checks shared by the panel's forms; returns the event.
 *
 * @return array Event row.
 */
function trp_er_request() {
	$id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next.
	// if ( ! current_user_can( trp_admin_capability() ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'events', 'edit' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'troop_press' ), 403 );
	}
	check_admin_referer( 'trp_event_' . $id );
	$event = trp_event_get( $id );
	if ( ! $event ) {
		wp_die( esc_html__( 'Event not found.', 'troop_press' ) );
	}
	return $event;
}

/**
 * Flash a message and go back to the event.
 *
 * @param int    $id   Event.
 * @param string $type success|error.
 * @param string $text Message.
 */
function trp_er_back( $id, $type, $text ) {
	trp_admin_flash(
		array(
			array(
				'type' => $type,
				'html' => esc_html( $text ),
			),
		)
	);
	// wp_safe_redirect( trp_admin_url( 'events', array( 'action' => 'view', 'id' => (int) $id ) ) . '#trp-er' ); (before 0.5.0)
	wp_safe_redirect( trp_admin_url( 'events', array( 'action' => 'view', 'id' => (int) $id, 'tab' => 'roles' ) ) );
	exit;
}

function trp_er_handle_assign() {
	$event  = trp_er_request();
	$result = trp_er_assign( (int) $event['id'], isset( $_POST['role'] ) ? absint( $_POST['role'] ) : 0, isset( $_POST['person'] ) ? absint( $_POST['person'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in trp_er_request().
	if ( is_wp_error( $result ) ) {
		trp_er_back( $event['id'], 'error', $result->get_error_message() );
	}
	trp_er_back( $event['id'], 'success', __( 'Role assigned.', 'troop_press' ) );
}
add_action( 'admin_post_trp_event_role_assign', 'trp_er_handle_assign' );

function trp_er_handle_remove() {
	global $wpdb;
	$event = trp_er_request();
	$wpdb->delete(
		trp_er_table( 'people' ),
		array(
			'id'       => isset( $_POST['assignment'] ) ? absint( $_POST['assignment'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in trp_er_request().
			'event_id' => (int) $event['id'],
		)
	);
	trp_er_back( $event['id'], 'success', __( 'Removed from the role.', 'troop_press' ) );
}
add_action( 'admin_post_trp_event_role_remove', 'trp_er_handle_remove' );

function trp_er_handle_send() {
	global $wpdb;
	$event = trp_er_request();
	$aid   = isset( $_POST['assignment'] ) ? absint( $_POST['assignment'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in trp_er_request().
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$own = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . trp_er_table( 'people' ) . ' WHERE id = %d AND event_id = %d', $aid, $event['id'] ) );
	$sent = $own ? trp_er_send_link( $aid ) : new WP_Error( 'missing', __( 'That role assignment no longer exists.', 'troop_press' ) );
	if ( is_wp_error( $sent ) ) {
		trp_er_back( $event['id'], 'error', $sent->get_error_message() );
	}
	trp_er_back( $event['id'], 'success', __( 'Check-in link emailed.', 'troop_press' ) );
}
add_action( 'admin_post_trp_event_role_send', 'trp_er_handle_send' );

/** Take a role off the event (admin-post: trp_event_role_drop). */
function trp_er_handle_drop() {
	$event = trp_er_request();
	$role  = isset( $_POST['role'] ) ? absint( $_POST['role'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in trp_er_request().
	$roles = trp_event_roles();
	if ( ! isset( $roles[ $role ] ) ) {
		trp_er_back( $event['id'], 'error', __( 'That role no longer exists.', 'troop_press' ) );
	}
	$n = trp_er_drop_role( (int) $event['id'], $role );
	trp_er_back(
		$event['id'],
		'success',
		$n
			/* translators: 1: role, 2: number of people */
			? sprintf( _n( 'Removed %1$s from this event (and the %2$d person in it).', 'Removed %1$s from this event (and the %2$d people in it).', $n, 'troop_press' ), $roles[ $role ]['name'], $n )
			/* translators: %s: role */
			: sprintf( __( 'Removed %s from this event.', 'troop_press' ), $roles[ $role ]['name'] )
	);
}
add_action( 'admin_post_trp_event_role_drop', 'trp_er_handle_drop' );

/** Put a removed role back on the event (admin-post: trp_event_role_restore). */
function trp_er_handle_restore() {
	$event = trp_er_request();
	$role  = isset( $_POST['role'] ) ? absint( $_POST['role'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in trp_er_request().
	trp_er_restore_role( (int) $event['id'], $role );
	trp_er_back( $event['id'], 'success', __( 'Role put back on this event.', 'troop_press' ) );
}
add_action( 'admin_post_trp_event_role_restore', 'trp_er_handle_restore' );

/** Deleting an event deletes its role assignments. */
function trp_er_on_event_delete( $id ) {
	global $wpdb;
	$wpdb->delete( trp_er_table( 'people' ), array( 'event_id' => (int) $id ), array( '%d' ) );
}
