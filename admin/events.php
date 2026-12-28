<?php
/**
 * TroopPress > Events: meetings and outings, and who attended.
 *
 * The list and the Add / Edit form use the generic entity screens. Opening
 * an event shows its page (trp_ev_render_view): the details, and the
 * attendance sheet for scouts and adults, which can be locked when done.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ----- Entity ----- */

function trp_ev_register_entity( $entities ) {
	$events     = trp_ev_table( 'events' );
	$attendance = trp_ev_table( 'attendance' );
	$attended   = "'" . implode( "','", trp_attendance_attended() ) . "'";

	$entities['events'] = array(
		'table'       => $events,
		'menu'        => __( 'Events', 'troop_press' ),
		'plural'      => __( 'Events', 'troop_press' ),
		'singular'    => __( 'Event', 'troop_press' ),
		'timestamps'  => true,
		'view_cb'     => 'trp_ev_render_view', // The event page with attendance.
		'item_header' => 'trp_ev_item_header', // Event tabs instead of the group tabs (admin/event-tabs.php, 0.5.0).
		'validate'    => 'trp_ev_validate',
		'redirect_cb' => 'trp_ev_after_save',
		'on_delete'   => 'trp_ev_on_delete',
		// Copy: Add form pre-filled from another event, these left blank (admin.php).
		'copy_blank'  => array( 'start_date', 'end_date', 'reg_link', 'leader' ),
		'on_copy'     => 'trp_ev_on_copy',
		'form_rows'   => 'trp_reg_event_form_row', // Online registration link (admin/registration.php).
		'fields'      => array(
			'type'             => array(
				'label'    => __( 'Type', 'troop_press' ),
				'type'     => 'select',
				'required' => true,
				'options'  => trp_event_types(),
				'default'  => 'campout',
			),
			'title'            => array(
				'label'       => __( 'Title', 'troop_press' ),
				'type'        => 'text',
				'max'         => 150,
				'required'    => true,
				'description' => __( 'E.g. "Enchanted Rock" or "New Scout Campout (Webb Ranch)".', 'troop_press' ),
			),
			'start_date'       => array(
				'label'    => __( 'Start date', 'troop_press' ),
				'type'     => 'date',
				'required' => true,
			),
			'end_date'         => array(
				'label'       => __( 'End date', 'troop_press' ),
				'type'        => 'date',
				'description' => __( 'The day you come home. Leave blank for a one-day event. Nights are counted from the start date up to the night before this date.', 'troop_press' ),
			),
			'location_id'      => array(
				'label'       => __( 'Saved location', 'troop_press' ),
				'type'        => 'rel',
				'options_cb'  => 'trp_location_options',
				'description' => __( 'Optional (Events > Locations). Fills in the location, city, photo and activities you leave blank, and adds its directions and map to the event page.', 'troop_press' ),
			),
			'location'         => array(
				'label' => __( 'Location', 'troop_press' ),
				'type'  => 'text',
				'max'   => 100,
			),
			'city_state'       => array(
				'label' => __( 'City, state', 'troop_press' ),
				'type'  => 'text',
				'max'   => 100,
			),
			'coords'           => array(
				'label'       => __( 'Coordinates (for weather)', 'troop_press' ),
				'type'        => 'text',
				'max'         => 255,
				'description' => __( 'Optional; usually leave blank and the saved location\'s are used. For a one-off place, paste a Google Maps link or "latitude, longitude".', 'troop_press' ),
			),
			'leader'           => array(
				'label'       => __( 'Campmaster / leader', 'troop_press' ),
				'type'        => 'text',
				'max'         => 100,
				'description' => __( 'Optional, for older events. Assign the Campmaster under Event roles on the event\'s page instead; this name shows only until someone is assigned.', 'troop_press' ),
			),
			'activities'       => array(
				'label' => __( 'Activities', 'troop_press' ),
				'type'  => 'text',
				'max'   => 250,
			),
			'description'      => array(
				'label'       => __( 'Description', 'troop_press' ),
				'type'        => 'textarea',
				'html'        => true,
				'rows'        => 10,
				'description' => __( 'Shown on the event page (logged-in visitors). HTML is allowed: links, lists, bold, headings. Blank lines start new paragraphs.', 'troop_press' ),
			),
			'reg_link'         => array(
				'label'       => __( 'Registration link', 'troop_press' ),
				'type'        => 'text',
				'max'         => 255,
				// 'description' => __( 'Optional: a registration page somewhere else (e.g. Doubleknot). For registering on this site, use Online registration at the bottom of this form.', 'troop_press' ), (0.4.34)
				'description' => __( 'Optional: a registration page somewhere else (e.g. Doubleknot). Leave it blank to register on this site: set up Online registration at the bottom of this form and the Register button links to it while it is open.', 'troop_press' ),
			),
			'active_eligible'  => array(
				'label'       => __( 'Counts toward active participation', 'troop_press' ),
				'type'        => 'checkbox',
				'default'     => 1,
				'description' => __( 'Counts as a campout for Star, Life and Eagle (campouts in rank).', 'troop_press' ),
			),
			'show_on_campouts' => array(
				'label' => __( 'Show on the campouts page', 'troop_press' ),
				'type'  => 'checkbox',
			),
			'photo_id'         => array(
				'label'       => __( 'Photo', 'troop_press' ),
				'type'        => 'image',
				'description' => __( 'Optional. A small thumbnail on the campouts page; larger on the event page.', 'troop_press' ),
			),
			'grand_slam'       => array(
				'section' => __( 'High adventure', 'troop_press' ),
				'label'   => __( 'Grand Slam eligible', 'troop_press' ),
				'type'    => 'checkbox',
			),
			'ha_base'          => array(
				'label'   => __( 'High adventure base', 'troop_press' ),
				'type'    => 'select',
				'options' => trp_ha_bases(),
			),
			'expedition_code'  => array(
				'label' => __( 'Expedition code', 'troop_press' ),
				'type'  => 'text',
				'max'   => 45,
			),
			'crew_photo'       => array(
				'label' => __( 'Crew photo file name', 'troop_press' ),
				'type'  => 'text',
				'max'   => 100,
			),
		),
		'list'        => array(
			'select'       => "e.*, ( SELECT COUNT(*) FROM {$attendance} a WHERE a.event_id = e.id AND a.status IN ({$attended}) ) AS attended",
			'from'         => "{$events} e",
			'primary'      => 'title',
			'columns'      => array(
				'title'             => __( 'Title', 'troop_press' ),
				'type'              => __( 'Type', 'troop_press' ),
				'dates'             => __( 'Dates', 'troop_press' ),
				'location'          => __( 'Location', 'troop_press' ),
				'attended'          => __( 'Attended', 'troop_press' ),
				'attendance_status' => __( 'Attendance', 'troop_press' ),
				'show_on_campouts'  => __( 'Campouts page', 'troop_press' ),
			),
			'row_class'    => 'trp_ev_row_class', // Grey when hidden from the campouts page.
			// View (the event's page on the site) | Edit | Attendance | Delete.
			'row_actions_cb' => 'trp_ev_row_actions',
			// Handled in trp_admin_load_page().
			'bulk_actions' => array(
				'campouts_show' => __( 'Show on campouts page', 'troop_press' ),
				'campouts_hide' => __( 'Hide on campouts page', 'troop_press' ),
				'link_location' => __( 'Link to matching location', 'troop_press' ),
			),
			'sortable'     => array(
				'title' => array( 'e.title' ),
				'type'  => array( 'e.type', 'e.start_date' ),
				'dates' => array( 'e.start_date', 'e.end_date' ),
			),
			'default'      => array( 'dates', 'desc' ),
			'tiebreak'     => 'e.id DESC',
			'search'       => array( 'e.title', 'e.location', 'e.city_state', 'e.leader' ),
			'filters'      => array(
				'type' => 'e.type',
			),
			// Tabs: upcoming (the default, soonest first), past (to take attendance), all.
			'views_column' => 'CASE WHEN COALESCE(e.end_date, e.start_date) < CURDATE() THEN \'past\' ELSE \'upcoming\' END',
			'views'        => array(
				'upcoming' => array( __( 'Upcoming', 'troop_press' ), array( 'upcoming' ) ),
				'past'     => array( __( 'Past', 'troop_press' ), array( 'past' ) ),
				'all'      => array( __( 'All', 'troop_press' ), array() ),
			),
			// Upcoming: next event first. Past and All keep 'default' (newest first).
			'view_sort'    => array(
				'upcoming' => array( 'dates', 'asc' ),
			),
			'render'       => array(
				'dates'             => 'trp_ev_render_dates_cell',
				'attended'          => 'trp_ev_render_attended_cell',
				'attendance_status' => 'trp_ev_render_state_cell',
				'show_on_campouts'  => 'trp_ev_render_campouts_cell',
			),
		),
	);

	$locations              = trp_locations_table();
	$entities['locations'] = array(
		'table'      => $locations,
		'menu'       => __( 'Locations', 'troop_press' ),
		'plural'     => __( 'Locations', 'troop_press' ),
		'singular'   => __( 'Location', 'troop_press' ),
		'timestamps' => true,
		'in_use'     => array(
			array(
				'table'  => $events,
				'column' => 'location_id',
			),
		),
		'fields'     => array(
			'name'         => array(
				'label'       => __( 'Name', 'troop_press' ),
				'type'        => 'text',
				'max'         => 100,
				'required'    => true,
				'description' => __( 'E.g. "Camp Strake".', 'troop_press' ),
			),
			'city_state'   => array(
				'label' => __( 'City, state', 'troop_press' ),
				'type'  => 'text',
				'max'   => 100,
			),
			'address'      => array(
				'label' => __( 'Address', 'troop_press' ),
				'type'  => 'text',
				'max'   => 200,
			),
			'map_url'      => array(
				'label'       => __( 'Map link', 'troop_press' ),
				'type'        => 'text',
				'max'         => 255,
				'description' => __( 'Optional. Without one, the event page links to a map search for the address (or name and city).', 'troop_press' ),
			),
			'coords'       => array(
				'label'       => __( 'Coordinates (for weather)', 'troop_press' ),
				'type'        => 'text',
				'max'         => 255,
				'description' => __( 'Optional. Paste a Google Maps link to the campsite, or latitude, longitude such as "30.2105, -95.4283". Without one, the weather uses the map link above, then looks up the address.', 'troop_press' ),
			),
			'website'      => array(
				'label' => __( 'Website', 'troop_press' ),
				'type'  => 'text',
				'max'   => 255,
			),
			'photo_id'     => array(
				'label'       => __( 'Photo', 'troop_press' ),
				'type'        => 'image',
				'description' => __( 'Used for events here that have no photo of their own.', 'troop_press' ),
			),
			'activities'   => array(
				'label'       => __( 'Typical activities', 'troop_press' ),
				'type'        => 'text',
				'max'         => 250,
				'description' => __( 'Used for events here that list no activities, e.g. "Archery | Rifle | Shotgun".', 'troop_press' ),
			),
			'directions'   => array(
				'label'       => __( 'Driving directions', 'troop_press' ),
				'type'        => 'textarea',
				'description' => __( 'Shown on the event page (logged-in visitors).', 'troop_press' ),
			),
			'leader_notes' => array(
				'label'       => __( 'Leader notes', 'troop_press' ),
				'type'        => 'textarea',
				'description' => __( 'Campsite, ranger contact, water, gate codes… Shown on the event page only to TroopPress admins and TroopPress Viewers.', 'troop_press' ),
			),
		),
		'list'       => array(
			'select'   => "l.*, ( SELECT COUNT(*) FROM {$events} e WHERE e.location_id = l.id ) AS events",
			'from'     => "{$locations} l",
			'primary'  => 'name',
			'columns'  => array(
				'name'       => __( 'Name', 'troop_press' ),
				'city_state' => __( 'City, state', 'troop_press' ),
				'photo_id'   => __( 'Photo', 'troop_press' ),
				'events'     => __( 'Events', 'troop_press' ),
			),
			'sortable' => array(
				'name'       => array( 'l.name' ),
				'city_state' => array( 'l.city_state', 'l.name' ),
				'events'     => array( 'events', 'l.name' ),
			),
			'default'  => array( 'name', 'asc' ),
			'tiebreak' => 'l.id ASC',
			'search'   => array( 'l.name', 'l.city_state', 'l.address' ),
		),
	);

	// People with attendance cannot be deleted from the roster (mark them inactive instead).
	if ( isset( $entities['roster'] ) ) {
		$entities['roster']['in_use'][] = array(
			'table'  => $attendance,
			'column' => 'roster_id',
		);
	}
	return $entities;
}
add_filter( 'trp_admin_entities', 'trp_ev_register_entity' );

function trp_ev_render_dates_cell( $item ) {
	return esc_html( trp_event_date_range( $item['start_date'], $item['end_date'] ) );
}

function trp_ev_render_attended_cell( $item ) {
	return 'none' === $item['attendance_status'] && ! (int) $item['attended'] ? '—' : (int) $item['attended'];
}

function trp_ev_render_state_cell( $item ) {
	$states = trp_event_attendance_states();
	$state  = isset( $states[ $item['attendance_status'] ] ) ? $item['attendance_status'] : 'none';
	return '<span class="trp-ev-state trp-ev-state-' . esc_attr( $state ) . '">' . esc_html( $states[ $state ] ) . '</span>';
}

/**
 * Row links: View opens the event's page on the site (when there is a page
 * with [trp_event]); the admin event page is Attendance.
 *
 * @param string[] $actions view, edit, delete.
 * @param array    $item    Row.
 * @return string[]
 */
function trp_ev_row_actions( $actions, $item ) {
	$id  = (int) $item['id'];
	$out = array();
	$url = trp_campouts_event_page_url( $id );
	if ( $url ) {
		$out['view'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View', 'troop_press' ) . '</a>';
	}
	$out['edit']       = $actions['edit'];
	$out['attendance'] = '<a href="' . esc_url( trp_admin_url( 'events', array( 'action' => 'view', 'id' => $id, 'tab' => 'attendance' ) ) ) . '">' . esc_html__( 'Attendance', 'troop_press' ) . '</a>';
	$out['copy']       = '<a href="' . esc_url( trp_ev_copy_url( $id ) ) . '">' . esc_html__( 'Copy', 'troop_press' ) . '</a>';
	$out['delete']     = $actions['delete'];
	return $out;
}

/**
 * Add form pre-filled from an event (dates and registration link blank).
 *
 * @param int $id Event to copy.
 * @return string
 */
function trp_ev_copy_url( $id ) {
	return trp_admin_url(
		'events',
		array(
			'action' => 'new',
			'copy'   => (int) $id,
		)
	);
}

/**
 * A copied event keeps the roles removed from the original (e.g. no
 * Grubmaster at summer camp). Called after the copy is first saved.
 *
 * @param int $new_id  New event.
 * @param int $from_id Event it was copied from.
 */
function trp_ev_on_copy( $new_id, $from_id ) {
	global $wpdb;
	$from = trp_event_get( $from_id );
	if ( $from && ! empty( $from['hidden_roles'] ) ) {
		$wpdb->update( trp_ev_table( 'events' ), array( 'hidden_roles' => $from['hidden_roles'] ), array( 'id' => (int) $new_id ) );
	}
	do_action( 'trp_event_copied', (int) $new_id, (int) $from_id ); // Registration settings (includes/registration.php).
}

function trp_ev_row_class( $item ) {
	return (int) $item['show_on_campouts'] ? '' : 'trp-ev-row-hidden';
}

/** Events list: rows hidden from the campouts page are grey. */
function trp_ev_list_assets() {
	if ( 'events' !== trp_admin_current_key() || isset( $_GET['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}
	wp_add_inline_style( 'list-tables', '.wp-list-table tr.trp-ev-row-hidden td,.wp-list-table tr.trp-ev-row-hidden th{background:#e9e9eb}' );
}
add_action( 'admin_enqueue_scripts', 'trp_ev_list_assets' );

function trp_ev_render_campouts_cell( $item ) {
	return (int) $item['show_on_campouts'] ? '<span aria-label="' . esc_attr__( 'Shown', 'troop_press' ) . '">✓</span>' : '<span class="trp-ev-muted" aria-label="' . esc_attr__( 'Hidden', 'troop_press' ) . '">—</span>';
}

/**
 * Bulk "Show on / Hide on campouts page" (called from trp_admin_load_page()).
 *
 * @param int[] $ids  Event IDs.
 * @param bool  $show Show or hide.
 */
function trp_ev_bulk_campouts( $ids, $show ) {
	global $wpdb;
	$ids = array_filter( array_map( 'absint', (array) $ids ) );
	$n   = $ids ? (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . trp_ev_table( 'events' ) . ' SET show_on_campouts = %d WHERE id IN (' . implode( ',', $ids ) . ')', $show ? 1 : 0 ) ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are integers.
	trp_admin_flash(
		array(
			array(
				'type' => $ids ? 'success' : 'warning',
				'html' => esc_html(
					! $ids ? __( 'Select some events first.', 'troop_press' )
					: ( $show
						/* translators: %d: number of events */
						? sprintf( _n( '%d event now shows on the campouts page.', '%d events now show on the campouts page.', $n, 'troop_press' ), $n )
						/* translators: %d: number of events */
						: sprintf( _n( '%d event hidden from the campouts page.', '%d events hidden from the campouts page.', $n, 'troop_press' ), $n ) )
				),
			),
		)
	);
}

/**
 * Bulk "Link to matching location": events with no saved location whose
 * Location (or else Title) matches a location's name, ignoring case,
 * punctuation and a leading "the".
 *
 * @param int[] $ids Event IDs.
 */
function trp_ev_bulk_link_locations( $ids ) {
	global $wpdb;
	$norm = function ( $s ) {
		return preg_replace( '/^the/', '', preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( (string) $s ) ) ) );
	};
	$names = array();
	foreach ( trp_locations( true ) as $lid => $l ) {
		$names[ $norm( $l['name'] ) ] = $lid;
	}
	$ids     = array_filter( array_map( 'absint', (array) $ids ) );
	$linked  = 0;
	$already = 0;
	$none    = 0;
	foreach ( $ids as $id ) {
		$e = trp_event_get( $id );
		if ( ! $e ) {
			continue;
		}
		if ( (int) $e['location_id'] ) {
			++$already;
			continue;
		}
		$key = $norm( '' !== trim( (string) $e['location'] ) ? $e['location'] : $e['title'] );
		if ( '' !== $key && isset( $names[ $key ] ) ) {
			$wpdb->update( trp_ev_table( 'events' ), array( 'location_id' => $names[ $key ] ), array( 'id' => $id ) );
			++$linked;
		} else {
			++$none;
		}
	}
	trp_admin_flash(
		array(
			array(
				'type' => $linked ? 'success' : 'warning',
				'html' => esc_html(
					sprintf(
						/* translators: 1: linked, 2: no match, 3: already linked */
						__( 'Linked %1$d events to a location. No matching location: %2$d. Already linked: %3$d.', 'troop_press' ),
						$linked,
						$none,
						$already
					)
				),
			),
		)
	);
}

/** End date, if given, is on or after the start date. */
function trp_ev_validate( $data, $id ) {
	if ( ! empty( $data['end_date'] ) && ! empty( $data['start_date'] ) && $data['end_date'] < $data['start_date'] ) {
		return array( __( 'The end date is before the start date.', 'troop_press' ) );
	}
	return array();
}

/** After saving, show the event's page. */
function trp_ev_after_save( $id, $is_new ) {
	return trp_admin_url(
		'events',
		array(
			'action'    => 'view',
			'id'        => $id,
			'trp_saved' => 1,
		)
	);
}

/** Deleting an event deletes its attendance. */
function trp_ev_on_delete( $id ) {
	global $wpdb;
	$wpdb->delete( trp_ev_table( 'attendance' ), array( 'event_id' => (int) $id ), array( '%d' ) );
	delete_option( 'trp_dk_seen_' . (int) $id ); // Doubleknot rows reviewed.
	trp_er_on_event_delete( $id ); // Event roles (admin/event-roles.php).
	do_action( 'trp_event_deleted', (int) $id ); // Registration settings (includes/registration.php).
}

/* ----- Event page ----- */

/**
 * Everyone who could be on the attendance sheet: active youth (as of the
 * event date) and active adults, plus anyone already recorded, with their
 * attendance row (if any) and their patrol in the event's term.
 *
 * Scouts who were in a patrol in the event's term are included whatever
 * their status now (alumni, inactive), so past events list who was there.
 *
 * @param array $event   Event row.
 * @param int   $only_id Just this person (any status), for adding one row.
 * @return array[] Roster rows with: is_youth, patrol, a_* attendance columns (a_id null if none).
 */
function trp_ev_sheet_people( $event, $only_id = 0 ) {
	global $wpdb;
	$roster  = $wpdb->prefix . 'trp_roster';
	$members = $wpdb->prefix . 'trp_patrol_members';
	$patrols = $wpdb->prefix . 'trp_patrols';
	$att     = trp_ev_table( 'attendance' );
	$term    = trp_term_for_date( $event['start_date'] )['start'];
	$youth   = trp_youth_in_term_sql( 'r', $event['start_date'] );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT r.id, r.first_name, r.last_name, r.goes_by, r.member_type, {$youth} AS is_youth, p.name AS patrol,
				a.id AS a_id, a.status AS a_status, a.first_night AS a_first, a.last_night AS a_last, a.missed_nights AS a_missed, a.note AS a_note,
				a.updated_by AS a_by, a.updated_by_name AS a_by_name, a.updated_at AS a_updated
			FROM {$roster} r
			LEFT JOIN {$att} a ON a.roster_id = r.id AND a.event_id = %d
			LEFT JOIN {$members} m ON m.roster_id = r.id AND m.term_start = %s
			LEFT JOIN {$patrols} p ON p.id = m.patrol_id
			WHERE " . ( $only_id ? 'r.id = ' . (int) $only_id : "a.id IS NOT NULL OR r.status = 'active' OR m.id IS NOT NULL" ) . '
			ORDER BY ' . trp_name_order_sql( 'r' ),
			$event['id'],
			$term
		),
		ARRAY_A
	);
	// phpcs:enable
}

/**
 * Counts by status, split into scouts and adults.
 *
 * @param array[] $people From trp_ev_sheet_people().
 * @return array status => array( youth => n, adult => n )
 */
function trp_ev_counts( $people ) {
	$counts = array();
	foreach ( array_keys( trp_attendance_statuses() ) as $status ) {
		$counts[ $status ] = array(
			'youth' => 0,
			'adult' => 0,
		);
	}
	foreach ( $people as $p ) {
		if ( $p['a_id'] && isset( $counts[ $p['a_status'] ] ) ) {
			++$counts[ $p['a_status'] ][ (int) $p['is_youth'] ? 'youth' : 'adult' ];
		}
	}
	return $counts;
}

function trp_ev_render_view( $key, $entity, $id ) {
	$event = trp_event_get( $id );
	if ( ! $event ) {
		echo '<h1>' . esc_html( $entity['plural'] ) . '</h1>';
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Event not found. It may have been deleted.', 'troop_press' ) . '</p></div>';
		echo '<p><a href="' . esc_url( trp_admin_url( $key ) ) . '">' . esc_html__( '← Back to list', 'troop_press' ) . '</a></p>';
		return;
	}

	$types   = trp_event_types();
	$states  = trp_event_attendance_states();
	$nights  = trp_event_nights( $event );
	$camping = trp_event_camping_nights( $event );
	$locked  = 'locked' === $event['attendance_status'];
	$people  = trp_ev_sheet_people( $event );
	$counts  = trp_ev_counts( $people );
	$has_any = (bool) array_filter( wp_list_pluck( $people, 'a_id' ) );
	// Everyone, or only the people recorded so far (once there are some).
	$everyone = ! $has_any || ! empty( $_GET['everyone'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	/*
	 * Before 0.5.0 everything was on one page under a header with Edit / Copy / View on site;
	 * now the header and tabs come from trp_ev_item_header() (admin/event-tabs.php).
	 */
	$tab = trp_ev_current_tab( $event );
	trp_ev_item_header( $id, $tab );

	if ( 'roles' === $tab ) {
		echo '<div id="trp-er">';
		trp_er_render_panel( $event ); // admin/event-roles.php.
		echo '</div>';
		return;
	}
	if ( 'patrols' === $tab ) {
		trp_evp_render_tab( $event ); // admin/event-patrols.php (0.4.42).
		return;
	}
	if ( 'expenses' === $tab ) {
		trp_ev_render_expenses_tab( $event );
		return;
	}
	if ( 'attendance' === $tab ) {
		// Reviewing a Doubleknot upload replaces the sheet until applied or cancelled.
		if ( ! $locked && isset( $_GET['dk'] ) && trp_dk_render_review( $event ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		trp_ev_render_attendance( $key, $event, compact( 'nights', 'camping', 'locked', 'people', 'counts', 'has_any', 'everyone' ) );
		return;
	}
	?>

	<p class="trp-ev-sub">
		<?php
		$bits = array(
			$types[ $event['type'] ] ?? $event['type'],
			trp_event_date_range( $event['start_date'], $event['end_date'] ),
		);
		if ( $nights ) {
			/* translators: %d: number of nights */
			$night_text = sprintf( _n( '%d night', '%d nights', count( $nights ), 'troop_press' ), count( $nights ) );
			if ( count( $camping ) !== count( $nights ) ) {
				/* translators: %d: number of camping nights */
				$night_text .= ' ' . sprintf( __( '(%d camping)', 'troop_press' ), count( $camping ) );
			}
			$bits[] = $night_text;
		}
		$place  = trp_event_with_location( $event ); // Saved location fills in the blanks.
		$bits[] = trim( implode( ', ', array_filter( array( $place['location'], $place['city_state'] ) ) ) );
		if ( $event['leader'] ) {
			/* translators: %s: name */
			$bits[] = sprintf( __( 'Leader: %s', 'troop_press' ), $event['leader'] );
		}
		echo esc_html( implode( ' · ', array_filter( $bits ) ) );
		?>
	</p>
	<p class="trp-ev-flags">
		<?php if ( (int) $event['active_eligible'] ) : ?>
			<span class="trp-ev-flag"><?php esc_html_e( 'Active participation', 'troop_press' ); ?></span>
		<?php endif; ?>
		<?php if ( (int) $event['show_on_campouts'] ) : ?>
			<span class="trp-ev-flag"><?php esc_html_e( 'Campouts page', 'troop_press' ); ?></span>
		<?php endif; ?>
		<?php if ( (int) $event['grand_slam'] ) : ?>
			<span class="trp-ev-flag"><?php echo esc_html( trim( __( 'Grand Slam', 'troop_press' ) . ' ' . $event['ha_base'] ) ); ?></span>
		<?php endif; ?>
	</p>
	<?php
	if ( ! in_array( $event['type'], array( 'troop_meeting', 'plc' ), true ) ) {
		trp_reg_event_summary( $event ); // Registration settings (admin/registration.php).
	}
	?>
	<?php if ( ! (int) $event['location_id'] && '' !== trim( (string) $event['location'] ) ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-ev-saveloc">
			<input type="hidden" name="action" value="trp_event_save_location">
			<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'trp_event_' . $id ); ?>
			<button type="submit" class="button button-small">
				<?php
				/* translators: %s: location name */
				echo esc_html( sprintf( __( 'Save "%s" as a location', 'troop_press' ), trim( $event['location'] ) ) );
				?>
			</button>
			<span class="trp-ev-muted"><?php esc_html_e( 'Adds it to Events > Locations (or links the one with that name) so later events can reuse it.', 'troop_press' ); ?></span>
		</form>
	<?php endif; ?>
	<?php
	trp_ev_render_overview( $event ); // Headline numbers and money (admin/event-tabs.php).
}

/**
 * The Attendance tab: camping nights, lock, and the sheet (before 0.5.0 the
 * bottom of the event page, under the roles).
 *
 * @param string $key   Entity key.
 * @param array  $event Event row.
 * @param array  $v     nights, camping, locked, people, counts, has_any, everyone (from trp_ev_render_view()).
 */
function trp_ev_render_attendance( $key, $event, $v ) {
	$id     = (int) $event['id'];
	$states = trp_event_attendance_states();
	extract( $v ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- the view's own variables.
	?>
	<?php if ( count( $nights ) > 1 ) : ?>
		<details class="trp-ev-camping">
			<summary><?php esc_html_e( 'Which nights count as camping?', 'troop_press' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="trp_event_nights">
				<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
				<?php wp_nonce_field( 'trp_event_' . $id ); ?>
				<p class="trp-ev-muted"><?php esc_html_e( 'Untick nights that are not camping for anyone, such as a hotel night on the way home. They are left out of everyone\'s night count.', 'troop_press' ); ?></p>
				<p class="trp-ev-checks">
					<?php foreach ( $nights as $night ) : ?>
						<label><input type="checkbox" name="camping[]" value="<?php echo esc_attr( $night ); ?>" <?php checked( in_array( $night, $camping, true ) ); ?>> <?php echo esc_html( date_i18n( 'D M j', strtotime( $night ) ) ); ?></label>
					<?php endforeach; ?>
				</p>
				<?php submit_button( __( 'Save camping nights', 'troop_press' ), 'secondary', '', false ); ?>
			</form>
		</details>
	<?php endif; ?>

	<?php // Before 0.5.0 the roles panel (div#trp-er, trp_er_render_panel) was here: now the Roles tab. ?>

	<div class="trp-ev-head">
		<h2><?php esc_html_e( 'Attendance', 'troop_press' ); ?>
			<span class="trp-ev-state trp-ev-state-<?php echo esc_attr( $event['attendance_status'] ); ?>"><?php echo esc_html( $states[ $event['attendance_status'] ] ?? $event['attendance_status'] ); ?></span>
		</h2>
		<?php if ( $has_any || $locked ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trp-ev-inline"
				<?php if ( ! $locked && ( $counts['registered']['youth'] + $counts['registered']['adult'] ) ) : ?>
					onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Some people are still only "Registered" (not checked in). Lock anyway?', 'troop_press' ) ) ); ?>);"
				<?php endif; ?>>
				<input type="hidden" name="action" value="trp_event_lock">
				<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
				<input type="hidden" name="op" value="<?php echo $locked ? 'unlock' : 'lock'; ?>">
				<?php wp_nonce_field( 'trp_event_' . $id ); ?>
				<?php submit_button( $locked ? __( 'Unlock attendance', 'troop_press' ) : __( 'Lock attendance', 'troop_press' ), 'secondary', '', false ); ?>
			</form>
		<?php endif; ?>
	</div>

	<p class="trp-ev-counts">
		<?php
		$parts = array();
		foreach ( trp_attendance_statuses() as $status => $label ) {
			$n = $counts[ $status ]['youth'] + $counts[ $status ]['adult'];
			if ( $n ) {
				/* translators: 1: status, 2: total, 3: scouts, 4: adults */
				$parts[] = sprintf( __( '%1$s: %2$d (%3$d scouts, %4$d adults)', 'troop_press' ), $label, $n, $counts[ $status ]['youth'], $counts[ $status ]['adult'] );
			}
		}
		echo esc_html( $parts ? implode( ' · ', $parts ) : __( 'No attendance recorded yet.', 'troop_press' ) );
		?>
	</p>
	<?php if ( $locked ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'Attendance is locked. Unlock it to make changes.', 'troop_press' ); ?></p></div>
	<?php endif; ?>

	<?php
	$youth  = array_filter(
		$people,
		function ( $p ) use ( $everyone ) {
			return (int) $p['is_youth'] && ( $everyone || $p['a_id'] );
		}
	);
	$adults = array_filter(
		$people,
		function ( $p ) use ( $everyone ) {
			return ! (int) $p['is_youth'] && ( $everyone || $p['a_id'] );
		}
	);
	?>
	<div class="trp-ev-tools">
		<label class="screen-reader-text" for="trp-ev-filter"><?php esc_html_e( 'Filter by name', 'troop_press' ); ?></label>
		<input type="search" id="trp-ev-filter" placeholder="<?php esc_attr_e( 'Filter by name or patrol…', 'troop_press' ); ?>">
		<?php if ( $has_any ) : ?>
			<?php if ( $everyone ) : ?>
				<a href="<?php echo esc_url( trp_admin_url( $key, array( 'action' => 'view', 'id' => $id, 'tab' => 'attendance' ) ) ); ?>"><?php esc_html_e( 'Show only people recorded', 'troop_press' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( trp_admin_url( $key, array( 'action' => 'view', 'id' => $id, 'tab' => 'attendance', 'everyone' => 1 ) ) ); ?>"><?php esc_html_e( 'Show everyone (to add people)', 'troop_press' ); ?></a>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( ! $locked ) : ?>
			<button type="button" class="button trp-ev-all-present"><?php esc_html_e( 'Mark all scouts shown as present', 'troop_press' ); ?></button>
		<?php endif; ?>
		<span class="trp-ev-dirty" hidden><?php esc_html_e( 'Unsaved changes', 'troop_press' ); ?></span>
	</div>
	<?php
	if ( ! $locked ) {
		trp_ev_add_person_box( $event, array_merge( $youth, $adults ) );
		trp_dk_upload_box( $event );
	}
	?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="trp-ev-sheet">
		<input type="hidden" name="action" value="trp_event_attendance">
		<input type="hidden" name="event" value="<?php echo (int) $id; ?>">
		<input type="hidden" name="everyone" value="<?php echo $everyone ? 1 : 0; ?>">
		<?php wp_nonce_field( 'trp_event_' . $id ); ?>

		<h3><?php esc_html_e( 'Scouts', 'troop_press' ); ?> <span class="trp-ev-muted">(<?php echo count( $youth ); ?>)</span></h3>
		<?php trp_ev_sheet_table( $youth, $event, $locked, true ); ?>

		<details class="trp-ev-adults"<?php echo array_filter( wp_list_pluck( $adults, 'a_id' ) ) || ! $everyone ? ' open' : ''; ?>>
			<summary><h3><?php esc_html_e( 'Adults', 'troop_press' ); ?> <span class="trp-ev-muted">(<?php echo count( $adults ); ?>)</span></h3></summary>
			<?php trp_ev_sheet_table( $adults, $event, $locked, false ); ?>
		</details>

		<?php if ( ! $locked ) : ?>
			<?php submit_button( __( 'Save attendance', 'troop_press' ) ); ?>
		<?php endif; ?>
	</form>
	<?php
	trp_ev_script();
}

/**
 * One table of the attendance sheet.
 *
 * @param array[] $people      Rows from trp_ev_sheet_people().
 * @param array   $event       Event row.
 * @param bool    $locked      Read-only.
 * @param bool    $show_patrol Patrol column (scouts).
 */
function trp_ev_sheet_table( $people, $event, $locked, $show_patrol ) {
	$camping = trp_event_camping_nights( $event );
	$multi   = count( $camping ) > 1;
	$cols    = 4 + ( $show_patrol ? 1 : 0 ) + ( $multi ? 1 : 0 );
	?>
	<table class="widefat striped trp-ev-table" id="trp-ev-table-<?php echo $show_patrol ? 'youth' : 'adult'; ?>">
		<thead><tr>
			<th><?php esc_html_e( 'Name', 'troop_press' ); ?></th>
			<?php if ( $show_patrol ) : ?>
				<th><?php esc_html_e( 'Patrol', 'troop_press' ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Status', 'troop_press' ); ?></th>
			<?php if ( $multi ) : ?>
				<th><?php esc_html_e( 'Nights', 'troop_press' ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Note', 'troop_press' ); ?></th>
			<th class="trp-ev-muted"><?php esc_html_e( 'Last change', 'troop_press' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $people ) : ?>
			<tr class="trp-ev-empty"><td colspan="<?php echo (int) $cols; ?>" class="trp-ev-muted"><?php esc_html_e( 'Nobody here yet.', 'troop_press' ); ?></td></tr>
		<?php endif; ?>
		<?php
		foreach ( $people as $p ) {
			trp_ev_sheet_row( $p, $event, $locked, $show_patrol );
		}
		?>
		</tbody>
	</table>
	<?php
}

/**
 * One person's row on the attendance sheet.
 *
 * @param array  $p           From trp_ev_sheet_people().
 * @param array  $event       Event row.
 * @param bool   $locked      Read-only.
 * @param bool   $show_patrol Patrol column (scouts).
 * @param string $preset      Status to pre-select when the person has no record yet.
 */
function trp_ev_sheet_row( $p, $event, $locked, $show_patrol, $preset = '' ) {
	$statuses = trp_attendance_statuses();
	$camping  = trp_event_camping_nights( $event );
	$multi    = count( $camping ) > 1;
	$current  = $p['a_id'] ? $p['a_status'] : $preset;
			$rid  = (int) $p['id'];
			$name = trim( ( $p['goes_by'] ? $p['goes_by'] : $p['first_name'] ) . ' ' . $p['last_name'] );
			$by   = '';
			if ( $p['a_id'] && $p['a_updated'] ) {
				$user = $p['a_by'] ? get_userdata( (int) $p['a_by'] ) : null;
				$who  = $p['a_by_name'] ? $p['a_by_name'] : ( $user ? $user->display_name : '' );
				$by   = trim( $who . ' · ' . mysql2date( 'M j g:i a', get_date_from_gmt( $p['a_updated'] ) ), ' ·' );
			}
			?>
			<tr class="trp-ev-row" data-search="<?php echo esc_attr( strtolower( $name . ' ' . $p['last_name'] . ' ' . $p['first_name'] . ' ' . $p['patrol'] ) ); ?>" data-youth="<?php echo (int) $p['is_youth']; ?>">
				<td>
					<a href="<?php echo esc_url( trp_admin_url( 'roster', array( 'action' => 'view', 'id' => $rid ) ) ); ?>"><?php echo esc_html( $name ); ?></a>
					<input type="hidden" name="shown[]" value="<?php echo (int) $rid; ?>">
				</td>
				<?php if ( $show_patrol ) : ?>
					<td><?php echo esc_html( $p['patrol'] ? $p['patrol'] : '—' ); ?></td>
				<?php endif; ?>
				<td>
					<select name="att[<?php echo (int) $rid; ?>][status]" class="trp-ev-status" aria-label="<?php echo esc_attr( $name ); ?>"<?php disabled( $locked ); ?>>
						<option value=""><?php esc_html_e( '— not attending —', 'troop_press' ); ?></option>
						<?php foreach ( $statuses as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $current ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
				<?php if ( $multi ) : ?>
					<?php
					$there = $p['a_id'] ? trp_attendance_night_list(
						$event,
						array(
							'first_night'   => $p['a_first'],
							'last_night'    => $p['a_last'],
							'missed_nights' => $p['a_missed'],
						)
					) : $camping;
					?>
					<td class="trp-ev-nights">
						<input type="hidden" name="att[<?php echo (int) $rid; ?>][nights_on_form]" value="1">
						<details>
							<summary aria-label="<?php echo esc_attr( $name . ': ' . __( 'nights', 'troop_press' ) ); ?>">
								<?php
								/* translators: 1: nights there, 2: camping nights */
								printf( esc_html__( '%1$s of %2$s', 'troop_press' ), '<span class="trp-ev-ncount">' . count( $there ) . '</span>', count( $camping ) );
								?>
							</summary>
							<div class="trp-ev-checks">
								<?php foreach ( $camping as $night ) : ?>
									<label><input type="checkbox" name="att[<?php echo (int) $rid; ?>][nights][]" value="<?php echo esc_attr( $night ); ?>" <?php checked( in_array( $night, $there, true ) ); ?><?php disabled( $locked ); ?>> <?php echo esc_html( date_i18n( 'D M j', strtotime( $night ) ) ); ?></label>
								<?php endforeach; ?>
							</div>
						</details>
					</td>
				<?php endif; ?>
				<td><input type="text" name="att[<?php echo (int) $rid; ?>][note]" value="<?php echo esc_attr( (string) $p['a_note'] ); ?>" maxlength="255" class="trp-ev-note" aria-label="<?php echo esc_attr( $name . ': ' . __( 'note', 'troop_press' ) ); ?>"<?php disabled( $locked ); ?>></td>
				<td class="trp-ev-muted trp-ev-by"><?php echo esc_html( $by ); ?></td>
			</tr>
	<?php
}

/**
 * "Add to this sheet": anyone on the roster (any status) who is not shown,
 * and a short form to put someone new on the roster.
 *
 * @param array   $event Event row.
 * @param array[] $shown People already on the sheet.
 */
function trp_ev_add_person_box( $event, $shown ) {
	global $wpdb;
	$skip   = array_flip( array_map( 'intval', wp_list_pluck( $shown, 'id' ) ) );
	$people = $wpdb->get_results( "SELECT id, first_name, last_name, goes_by, member_type, status FROM {$wpdb->prefix}trp_roster ORDER BY last_name, first_name", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$types  = trp_admin_entities()['roster']['fields']['member_type']['options'];
	$stats  = trp_admin_entities()['roster']['fields']['status']['options'];
	?>
	<div class="trp-ev-add">
		<label for="trp-ev-add-search"><strong><?php esc_html_e( 'Add to this sheet:', 'troop_press' ); ?></strong></label>
		<input type="text" id="trp-ev-add-search" list="trp-ev-add-people" autocomplete="off" placeholder="<?php esc_attr_e( 'Type a name (anyone on the roster, including alumni and inactive)', 'troop_press' ); ?>">
		<button type="button" class="button" id="trp-ev-add-button"><?php esc_html_e( 'Add', 'troop_press' ); ?></button>
		<datalist id="trp-ev-add-people">
			<?php foreach ( $people as $r ) : ?>
				<?php
				if ( isset( $skip[ (int) $r['id'] ] ) ) {
					continue;
				}
				$first = $r['goes_by'] ? $r['goes_by'] : $r['first_name'];
				$bits  = array( isset( $types[ $r['member_type'] ] ) ? $types[ $r['member_type'] ] : $r['member_type'] );
				if ( 'active' !== $r['status'] ) {
					$bits[] = isset( $stats[ $r['status'] ] ) ? $stats[ $r['status'] ] : $r['status'];
				}
				?>
				<option value="<?php echo esc_attr( $r['last_name'] . ', ' . $first . ' (' . implode( ', ', $bits ) . ')' ); ?>" data-id="<?php echo (int) $r['id']; ?>"></option>
			<?php endforeach; ?>
		</datalist>
		<details class="trp-ev-new">
			<summary><?php esc_html_e( 'Not on the roster? Add someone new', 'troop_press' ); ?></summary>
			<div class="trp-ev-new-fields">
				<label><?php esc_html_e( 'First name', 'troop_press' ); ?> <input type="text" id="trp-ev-new-first" maxlength="100"></label>
				<label><?php esc_html_e( 'Last name', 'troop_press' ); ?> <input type="text" id="trp-ev-new-last" maxlength="100"></label>
				<label><?php esc_html_e( 'Type', 'troop_press' ); ?>
					<select id="trp-ev-new-type">
						<?php foreach ( $types as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( 'adult', $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'Status', 'troop_press' ); ?>
					<select id="trp-ev-new-status">
						<?php foreach ( $stats as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( 'active', $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'BSA ID (optional)', 'troop_press' ); ?> <input type="text" id="trp-ev-new-bsa" inputmode="numeric" maxlength="10" size="10"></label>
				<button type="button" class="button button-primary" id="trp-ev-new-button"><?php esc_html_e( 'Add to roster and this sheet', 'troop_press' ); ?></button>
			</div>
			<p class="description"><?php esc_html_e( 'Adds them to the Roster with just these details; fill in the rest on their Roster page later.', 'troop_press' ); ?></p>
		</details>
		<p class="trp-ev-add-msg" role="status" hidden></p>
	</div>
	<?php
}

/**
 * Status pre-selected for someone added to the sheet: Present for a past
 * event, Registered for one still to come.
 *
 * @param array $event Event row.
 * @return string
 */
function trp_ev_add_preset( $event ) {
	return ( $event['end_date'] ? $event['end_date'] : $event['start_date'] ) < current_time( 'Y-m-d' ) ? 'present' : 'registered';
}

/**
 * Checks shared by the two "add" requests; returns the event.
 *
 * @return array Event row.
 */
function trp_ev_add_request() {
	$id = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked next.
	// if ( ! current_user_can( trp_admin_capability() ) || ! check_ajax_referer( 'trp_event_' . $id, '_wpnonce', false ) ) { (permissions by position, 1.24.0)
	if ( ! trp_can( 'events', 'edit' ) || ! check_ajax_referer( 'trp_event_' . $id, '_wpnonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Your session may have expired. Reload the page.', 'troop_press' ) ), 403 );
	}
	$event = trp_event_get( $id );
	if ( ! $event ) {
		wp_send_json_error( array( 'message' => __( 'Event not found.', 'troop_press' ) ), 404 );
	}
	if ( 'locked' === $event['attendance_status'] ) {
		wp_send_json_error( array( 'message' => __( 'Attendance is locked. Unlock it to make changes.', 'troop_press' ) ), 400 );
	}
	return $event;
}

/**
 * The sheet row for one person, as JSON for the page to insert.
 *
 * @param array $event Event row.
 * @param int   $rid   Roster ID.
 */
function trp_ev_send_row( $event, $rid ) {
	$rows = trp_ev_sheet_people( $event, $rid );
	if ( ! $rows ) {
		wp_send_json_error( array( 'message' => __( 'That person is not on the roster.', 'troop_press' ) ), 404 );
	}
	$p     = $rows[0];
	$youth = (bool) (int) $p['is_youth'];
	ob_start();
	trp_ev_sheet_row( $p, $event, false, $youth, trp_ev_add_preset( $event ) );
	wp_send_json_success(
		array(
			'id'    => (int) $p['id'],
			'youth' => $youth,
			'html'  => ob_get_clean(),
		)
	);
}

/** Add someone already on the roster (AJAX: trp_ev_add_row). */
function trp_ev_ajax_add_row() {
	$event = trp_ev_add_request();
	trp_ev_send_row( $event, isset( $_POST['person'] ) ? absint( $_POST['person'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in trp_ev_add_request().
}
add_action( 'wp_ajax_trp_ev_add_row', 'trp_ev_ajax_add_row' );

/** Put someone new on the roster and the sheet (AJAX: trp_ev_new_person). */
function trp_ev_ajax_new_person() {
	global $wpdb;
	$event  = trp_ev_add_request();
	$table  = $wpdb->prefix . 'trp_roster';
	$fields = trp_admin_entities()['roster']['fields'];
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in trp_ev_add_request().
	$first  = isset( $_POST['first'] ) ? mb_substr( trp_import_clean_name( sanitize_text_field( wp_unslash( $_POST['first'] ) ) ), 0, 100 ) : '';
	$last   = isset( $_POST['last'] ) ? mb_substr( trp_import_clean_name( sanitize_text_field( wp_unslash( $_POST['last'] ) ) ), 0, 100 ) : '';
	$type   = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
	$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active';
	$bsa    = isset( $_POST['bsa'] ) ? preg_replace( '/\D/', '', wp_unslash( $_POST['bsa'] ) ) : '';
	// phpcs:enable
	if ( '' === $first || '' === $last ) {
		wp_send_json_error( array( 'message' => __( 'Enter a first and last name.', 'troop_press' ) ), 400 );
	}
	if ( ! isset( $fields['member_type']['options'][ $type ] ) || ! isset( $fields['status']['options'][ $status ] ) ) {
		wp_send_json_error( array( 'message' => __( 'Choose a type and status.', 'troop_press' ) ), 400 );
	}
	if ( '' !== $bsa ) {
		$taken = $wpdb->get_var( $wpdb->prepare( "SELECT CONCAT(first_name, ' ', last_name) FROM {$table} WHERE bsa_id = %d", (int) $bsa ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $taken ) {
			/* translators: 1: BSA ID, 2: name */
			wp_send_json_error( array( 'message' => sprintf( __( 'BSA ID %1$s is already on the roster (%2$s). Pick them in "Add to this sheet" instead.', 'troop_press' ), $bsa, $taken ) ), 400 );
		}
	}
	$same = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE first_name = %s AND last_name = %s", $first, $last ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $same && empty( $_POST['confirm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		wp_send_json_error(
			array(
				/* translators: %s: name */
				'message' => sprintf( __( '%s is already on the roster. Pick them in "Add to this sheet", or click Add again to create a second person with the same name.', 'troop_press' ), $first . ' ' . $last ),
				'confirm' => true,
			),
			409
		);
	}
	$now  = current_time( 'mysql', true );
	$data = array(
		'member_type' => $type,
		'status'      => $status,
		'first_name'  => $first,
		'last_name'   => $last,
		'created_at'  => $now,
		'updated_at'  => $now,
	);
	if ( '' !== $bsa ) {
		$data['bsa_id'] = (int) $bsa;
	}
	if ( ! $wpdb->insert( $table, $data ) ) {
		wp_send_json_error( array( 'message' => __( 'Could not add them to the roster.', 'troop_press' ) ), 500 );
	}
	trp_ev_send_row( $event, (int) $wpdb->insert_id );
}
add_action( 'wp_ajax_trp_ev_new_person', 'trp_ev_ajax_new_person' );

/* ----- Saving ----- */

/**
 * Save the attendance sheet (admin-post: trp_event_attendance). Only rows
 * that changed are written, so "last change" stays meaningful.
 */
function trp_ev_handle_attendance() {
	global $wpdb;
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
	$back = trp_admin_url(
		'events',
		array_filter(
			array(
				'action'   => 'view',
				'id'       => $id,
				'tab'      => 'attendance', // Event tabs (0.5.0).
				'everyone' => ! empty( $_POST['everyone'] ) ? 1 : 0,
			)
		)
	);
	if ( 'locked' === $event['attendance_status'] ) {
		trp_admin_flash(
			array(
				array(
					'type' => 'error',
					'html' => esc_html__( 'Attendance is locked, so nothing was changed.', 'troop_press' ),
				),
			)
		);
		wp_safe_redirect( $back );
		exit;
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is checked below.
	$input   = isset( $_POST['att'] ) && is_array( $_POST['att'] ) ? wp_unslash( $_POST['att'] ) : array();
	$shown   = isset( $_POST['shown'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['shown'] ) ) : array();
	$changed = trp_ev_save_rows( $event, $shown, $input, get_current_user_id(), null, 'manual' );

	trp_admin_flash(
		array(
			array(
				'type' => 'success',
				/* translators: %d: number of people */
				'html' => esc_html( $changed ? sprintf( _n( 'Attendance saved (%d change).', 'Attendance saved (%d changes).', $changed, 'troop_press' ), $changed ) : __( 'No changes to save.', 'troop_press' ) ),
			),
		)
	);
	wp_safe_redirect( $back );
	exit;
}
add_action( 'admin_post_trp_event_attendance', 'trp_ev_handle_attendance' );

/**
 * Write attendance for some people: add, change or remove their rows.
 * Shared by the admin sheet and (later) the check-in page.
 *
 * @param array       $event   Event row.
 * @param int[]       $ids     Roster IDs the input covers.
 * @param array       $input   roster ID => status ('' removes), first, last, note.
 * @param int         $user_id Who is saving (0 if none).
 * @param string|null $name    Name given on a check-in link.
 * @param string      $source  manual, checkin, import…
 * @return int Rows added, changed or removed.
 */
function trp_ev_save_rows( $event, $ids, $input, $user_id, $name, $source ) {
	global $wpdb;
	$table    = trp_ev_table( 'attendance' );
	$statuses = trp_attendance_statuses();
	$nights   = trp_event_nights( $event );
	$camping  = trp_event_camping_nights( $event );
	$now      = current_time( 'mysql', true );
	$changed  = 0;

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$existing = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d", $event['id'] ), OBJECT_K );
	$by_person = array();
	foreach ( $existing as $row ) {
		$by_person[ (int) $row->roster_id ] = $row;
	}
	// Only people on the roster.
	$valid = $ids ? array_map( 'intval', $wpdb->get_col( 'SELECT id FROM ' . $wpdb->prefix . 'trp_roster WHERE id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	foreach ( array_unique( $valid ) as $rid ) {
		$in     = isset( $input[ $rid ] ) && is_array( $input[ $rid ] ) ? $input[ $rid ] : array();
		$status = isset( $in['status'] ) && is_scalar( $in['status'] ) ? (string) $in['status'] : '';
		$old    = isset( $by_person[ $rid ] ) ? $by_person[ $rid ] : null;

		if ( '' === $status || ! isset( $statuses[ $status ] ) ) {
			if ( $old && '' === $status ) {
				$wpdb->delete( $table, array( 'id' => (int) $old->id ), array( '%d' ) );
				++$changed;
			}
			continue;
		}

		// Nights: stored only when they differ from the whole event.
		$missed = $old ? $old->missed_nights : null;
		if ( ! empty( $in['nights_on_form'] ) ) {
			// Night checkboxes: the camping nights the person gets credit for.
			$ticked = isset( $in['nights'] ) && is_array( $in['nights'] ) ? array_values( array_intersect( $camping, array_map( 'strval', $in['nights'] ) ) ) : array();
			$fields = trp_attendance_nights_to_fields( $camping, $ticked );
			if ( ! $fields ) {
				// Present with no nights is a day visit.
				if ( 'present' === $status ) {
					$status = 'day_only';
				}
				$fields = array(
					'first_night'   => null,
					'last_night'    => null,
					'missed_nights' => null,
				);
			}
			$first  = $fields['first_night'];
			$last   = $fields['last_night'];
			$missed = $fields['missed_nights'];
		} else {
			// First / last night (e.g. the check-in page); missed nights are kept.
			$first = isset( $in['first'] ) && in_array( $in['first'], $nights, true ) ? $in['first'] : null;
			$last  = isset( $in['last'] ) && in_array( $in['last'], $nights, true ) ? $in['last'] : null;
			if ( $first && $last && $first > $last ) {
				list( $first, $last ) = array( $last, $first );
			}
			if ( $camping && $first === $camping[0] ) {
				$first = null;
			}
			if ( $camping && $last === end( $camping ) ) {
				$last = null;
			}
			if ( ! array_key_exists( 'first', $in ) && $old ) {
				$first = $old->first_night; // Not on this form (e.g. one-night event): keep.
			}
			if ( ! array_key_exists( 'last', $in ) && $old ) {
				$last = $old->last_night;
			}
		}
		$note = array_key_exists( 'note', $in ) && is_scalar( $in['note'] ) ? mb_substr( sanitize_text_field( (string) $in['note'] ), 0, 255 ) : ( $old ? (string) $old->note : '' );
		$note = '' === $note ? null : $note;

		$data = array(
			'status'        => $status,
			'first_night'   => $first,
			'last_night'    => $last,
			'missed_nights' => $missed,
			'note'          => $note,
		);
		if ( $old && $old->status === $status && $old->first_night === $first && $old->last_night === $last && $old->missed_nights === $missed && $old->note === $note ) {
			continue; // Unchanged.
		}
		$data += array(
			'updated_by'      => $user_id ? $user_id : null,
			'updated_by_name' => $name,
			'updated_at'      => $now,
		);
		if ( $old ) {
			$wpdb->update( $table, $data, array( 'id' => (int) $old->id ) );
		} else {
			$wpdb->insert(
				$table,
				$data + array(
					'event_id'   => (int) $event['id'],
					'roster_id'  => $rid,
					'source'     => $source,
					'created_at' => $now,
				)
			);
		}
		++$changed;
	}

	// Attendance is "in progress" once anything is recorded, "not taken" if all removed.
	if ( 'locked' !== $event['attendance_status'] ) {
		$any   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE event_id = %d", $event['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$state = $any ? 'open' : 'none';
		if ( $state !== $event['attendance_status'] ) {
			$wpdb->update( trp_ev_table( 'events' ), array( 'attendance_status' => $state ), array( 'id' => (int) $event['id'] ) );
		}
	}
	return $changed;
}

/**
 * Save which nights count as camping (admin-post: trp_event_nights).
 */
function trp_ev_handle_nights() {
	global $wpdb;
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
	$nights  = trp_event_nights( $event );
	$camping = isset( $_POST['camping'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['camping'] ) ) : array();
	$skip    = trp_ev_dates_join( array_diff( $nights, $camping ) );
	$wpdb->update( trp_ev_table( 'events' ), array( 'non_camping_nights' => $skip ), array( 'id' => $id ) );
	trp_admin_flash(
		array(
			array(
				'type' => 'success',
				'html' => esc_html__( 'Camping nights saved.', 'troop_press' ),
			),
		)
	);
	wp_safe_redirect( trp_admin_url( 'events', array( 'action' => 'view', 'id' => $id, 'tab' => 'attendance' ) ) ); // Event tabs (0.5.0).
	exit;
}
add_action( 'admin_post_trp_event_nights', 'trp_ev_handle_nights' );

/**
 * Make a saved location from an event's place, or link the location that
 * already has that name (ignoring case, punctuation and a leading "the").
 *
 * @param array $event Event row.
 * @return array|WP_Error array( id => location ID, created => bool, name => string )
 */
function trp_ev_location_from_event( $event ) {
	global $wpdb;
	$name = trim( (string) $event['location'] );
	if ( '' === $name ) {
		return new WP_Error( 'name', __( 'Fill in the event\'s Location first.', 'troop_press' ) );
	}
	$norm = function ( $s ) {
		return preg_replace( '/^the/', '', preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( (string) $s ) ) ) );
	};
	$lid     = 0;
	$created = false;
	foreach ( trp_locations( true ) as $id => $l ) {
		if ( $norm( $l['name'] ) === $norm( $name ) ) {
			$lid  = (int) $id;
			$name = $l['name'];
			break;
		}
	}
	if ( ! $lid ) {
		$now  = current_time( 'mysql', true );
		$data = array(
			'name'       => mb_substr( $name, 0, 100 ),
			'city_state' => $event['city_state'] ? $event['city_state'] : null,
			'coords'     => $event['coords'] ? $event['coords'] : null,
			'activities' => $event['activities'] ? $event['activities'] : null,
			'photo_id'   => (int) $event['photo_id'] ? (int) $event['photo_id'] : null,
			'created_at' => $now,
			'updated_at' => $now,
		);
		if ( ! $wpdb->insert( trp_locations_table(), $data ) ) {
			return new WP_Error( 'db', __( 'The location could not be saved.', 'troop_press' ) );
		}
		$lid     = (int) $wpdb->insert_id;
		$created = true;
		trp_locations( true );
	}
	$wpdb->update( trp_ev_table( 'events' ), array( 'location_id' => $lid ), array( 'id' => (int) $event['id'] ) );
	return array(
		'id'      => $lid,
		'created' => $created,
		'name'    => $name,
	);
}

/** "Save as a location" on the event page (admin-post: trp_event_save_location). */
function trp_ev_handle_save_location() {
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
	$result = trp_ev_location_from_event( $event );
	if ( is_wp_error( $result ) ) {
		$notice = array(
			'type' => 'error',
			'html' => esc_html( $result->get_error_message() ),
		);
	} else {
		$edit   = trp_admin_url( 'locations', array( 'action' => 'edit', 'id' => $result['id'] ) );
		$notice = array(
			'type' => 'success',
			'html' => esc_html(
				$result['created']
					/* translators: %s: location name */
					? sprintf( __( 'Saved "%s" as a location and linked this event to it.', 'troop_press' ), $result['name'] )
					/* translators: %s: location name */
					: sprintf( __( 'There was already a location called "%s"; this event is now linked to it.', 'troop_press' ), $result['name'] )
			) . ' <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Add its address, map link and directions', 'troop_press' ) . '</a>',
		);
	}
	trp_admin_flash( array( $notice ) );
	wp_safe_redirect( trp_admin_url( 'events', array( 'action' => 'view', 'id' => $id ) ) );
	exit;
}
add_action( 'admin_post_trp_event_save_location', 'trp_ev_handle_save_location' );

/**
 * Lock or unlock an event's attendance (admin-post: trp_event_lock).
 */
function trp_ev_handle_lock() {
	global $wpdb;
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
	$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
	if ( 'lock' === $op ) {
		$state = 'locked';
	} else {
		$any   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . trp_ev_table( 'attendance' ) . ' WHERE event_id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$state = $any ? 'open' : 'none';
	}
	$wpdb->update( trp_ev_table( 'events' ), array( 'attendance_status' => $state ), array( 'id' => $id ) );
	trp_admin_flash(
		array(
			array(
				'type' => 'success',
				'html' => esc_html( 'locked' === $state ? __( 'Attendance locked.', 'troop_press' ) : __( 'Attendance unlocked.', 'troop_press' ) ),
			),
		)
	);
	wp_safe_redirect( trp_admin_url( 'events', array( 'action' => 'view', 'id' => $id, 'tab' => 'attendance' ) ) ); // Event tabs (0.5.0).
	exit;
}
add_action( 'admin_post_trp_event_lock', 'trp_ev_handle_lock' );

/* ----- Styles and script ----- */

function trp_ev_styles() {
	?>
	<style>
	.trp-ev-back{margin:0 0 4px}
	.trp-ev-sub-head{color:#646970;margin-left:8px;vertical-align:middle}
	.trp-ev-tabs{margin:8px 0 16px}
	.trp-ev-cards{display:flex;gap:12px;flex-wrap:wrap;margin:16px 0}
	.trp-ev-card{background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:10px 16px;min-width:130px;display:flex;flex-direction:column;color:#50575e}
	.trp-ev-card-n{font-size:24px;font-weight:600;color:#1d2327;line-height:1.3}
	.trp-ev-money{max-width:640px;margin:8px 0 16px}
	.trp-ev-money th{width:170px;font-weight:600}
	.trp-ev-money-total th,.trp-ev-money-total td{border-top:1px solid #c3c4c7;font-weight:600}
	.trp-ev-exp .num{text-align:right}
	.trp-ev-sub{font-size:14px;margin:8px 0 4px}
	.trp-ev-flags{margin:0 0 12px}
	.trp-ev-saveloc{margin:-4px 0 12px;display:flex;gap:8px;align-items:center;flex-wrap:wrap}
	.trp-ev-flag{display:inline-block;background:#f0f0f1;border-radius:10px;padding:1px 8px;font-size:12px;margin-right:4px}
	.trp-ev-head{display:flex;gap:12px;align-items:center;flex-wrap:wrap}
	.trp-ev-head h2{margin:12px 0 8px}
	.trp-ev-inline{display:inline;margin:0}
	.trp-ev-state{display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;font-weight:400;background:#f0f0f1;color:#50575e;vertical-align:middle}
	.trp-ev-state-open{background:#fcf0cf;color:#6b4e00}
	.trp-ev-state-locked{background:#d1f0d9;color:#0a5c22}
	.trp-ev-counts{margin:4px 0 12px}
	.trp-ev-muted{color:#646970;font-weight:400}
	.trp-ev-tools{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:8px 0}
	.trp-ev-dirty{color:#b32d2e;font-weight:600}
	.trp-ev-table{max-width:1100px}
	.trp-ev-table td{vertical-align:middle}
	.trp-ev-note{width:100%;max-width:260px}
	.trp-ev-nights{white-space:nowrap}
	.trp-ev-nights summary{cursor:pointer;color:#2271b1}
	.trp-ev-checks label{display:inline-block;margin:2px 10px 2px 0;white-space:nowrap}
	.trp-ev-nights .trp-ev-checks label{display:block;margin:2px 0}
	.trp-ev-camping{margin:0 0 12px}
	.trp-ev-camping summary{cursor:pointer;color:#2271b1}
	.trp-ev-by{font-size:12px;white-space:nowrap}
	.trp-ev-adults summary{cursor:pointer;list-style:revert}
	.trp-ev-adults summary h3{display:inline}
	.trp-ev-row.is-hidden{display:none}
	.trp-ev-add{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:10px 12px;margin:8px 0 12px;max-width:1100px}
	.trp-ev-add #trp-ev-add-search{width:min(480px,100%)}
	.trp-ev-new{margin-top:8px}
	.trp-ev-new summary{cursor:pointer;color:#2271b1}
	.trp-ev-new-fields{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-top:8px}
	.trp-ev-new-fields label{display:flex;flex-direction:column;font-size:12px;gap:2px}
	.trp-ev-add-msg{margin:8px 0 0}
	.trp-ev-row.trp-ev-added td{background:#f0f6fc}
	.trp-ev-dk{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:10px 12px;margin:8px 0 12px;max-width:1100px}
	.trp-ev-dk summary{cursor:pointer;color:#2271b1;font-weight:600}
	.trp-er{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:4px 12px 10px;margin:8px 0 16px;max-width:1100px}
	.trp-er h2{margin:10px 0 8px}
	.trp-er-table{max-width:900px;margin-bottom:10px}
	.trp-er-table th{width:180px;font-weight:600}
	.trp-er-person{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:2px 0}
	.trp-er-person > a{min-width:150px}
	.trp-er-remove{color:#b32d2e!important}
	.trp-er-drop-cell{width:7em;text-align:right;vertical-align:middle}
	.trp-er-drop-btn{color:#b32d2e!important;font-size:12px}
	.trp-er-removed{margin:0 0 8px}
	.trp-er-removed form{margin-right:10px}
	.trp-er-assign{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:6px 0}
	.trp-er-assign #trp-er-person{width:min(320px,100%)}
	</style>
	<?php
}

function trp_ev_script() {
	$msgs = array(
		'pick'    => __( 'Pick a name from the list.', 'troop_press' ),
		'adding'  => __( 'Adding…', 'troop_press' ),
		/* translators: %s: name */
		'added'   => __( '%s added. Set their status and nights, then Save attendance.', 'troop_press' ),
		'failed'  => __( 'Could not add them. Reload the page and try again.', 'troop_press' ),
		'already' => __( 'They are already on the sheet.', 'troop_press' ),
	);
	?>
	<script>
	( function () {
		var form = document.getElementById( "trp-ev-sheet" ), dirty = false;
		if ( ! form ) { return; }
		var addMsgs = <?php echo wp_json_encode( $msgs ); ?>;
		var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
		var flag = document.querySelector( ".trp-ev-dirty" );
		function markDirty() {
			if ( dirty ) { return; }
			dirty = true;
			if ( flag ) { flag.hidden = false; }
		}
		form.addEventListener( "change", markDirty );
		form.addEventListener( "change", function ( e ) {
			var cell = e.target.closest( ".trp-ev-nights" );
			if ( ! cell ) { return; }
			var count = cell.querySelector( ".trp-ev-ncount" );
			if ( count ) { count.textContent = cell.querySelectorAll( "input[type=checkbox]:checked" ).length; }
		} );
		form.addEventListener( "input", markDirty );
		form.addEventListener( "submit", function () { dirty = false; } );
		window.addEventListener( "beforeunload", function ( e ) {
			if ( dirty ) { e.preventDefault(); e.returnValue = ""; }
		} );

		var filter = document.getElementById( "trp-ev-filter" );
		if ( filter ) {
			filter.addEventListener( "input", function () {
				var q = this.value.toLowerCase().trim();
				form.querySelectorAll( ".trp-ev-row" ).forEach( function ( row ) {
					row.classList.toggle( "is-hidden", q !== "" && row.dataset.search.indexOf( q ) === -1 );
				} );
			} );
		}

		var all = document.querySelector( ".trp-ev-all-present" );
		if ( all ) {
			all.addEventListener( "click", function () {
				form.querySelectorAll( ".trp-ev-row[data-youth=\"1\"]:not(.is-hidden) .trp-ev-status" ).forEach( function ( select ) {
					if ( select.value === "" || select.value === "registered" ) {
						select.value = "present";
					}
				} );
				markDirty();
			} );
		}

		// Add to this sheet: someone on the roster, or someone new.
		var search = document.getElementById( "trp-ev-add-search" );
		var msg = document.querySelector( ".trp-ev-add-msg" );
		function say( text, bad ) {
			if ( ! msg ) { return; }
			msg.hidden = false;
			msg.textContent = text;
			msg.style.color = bad ? "#b32d2e" : "";
		}
		function post( data ) {
			var body = new FormData();
			body.append( "event", form.querySelector( "input[name=event]" ).value );
			body.append( "_wpnonce", form.querySelector( "input[name=_wpnonce]" ).value );
			Object.keys( data ).forEach( function ( k ) { body.append( k, data[ k ] ); } );
			return fetch( ajaxUrl, { method: "POST", body: body, credentials: "same-origin" } )
				.then( function ( r ) { return r.json().catch( function () { return null; } ); } );
		}
		function insertRow( res ) {
			if ( form.querySelector( "input[name=\"shown[]\"][value=\"" + res.id + "\"]" ) ) {
				say( addMsgs.already );
				return;
			}
			var table = document.getElementById( res.youth ? "trp-ev-table-youth" : "trp-ev-table-adult" );
			var body = table.querySelector( "tbody" );
			var empty = body.querySelector( ".trp-ev-empty" );
			if ( empty ) { empty.remove(); }
			body.insertAdjacentHTML( "afterbegin", res.html );
			var row = body.firstElementChild;
			row.classList.add( "trp-ev-added" );
			var details = table.closest( "details" );
			if ( details ) { details.open = true; }
			var opt = document.querySelector( "#trp-ev-add-people option[data-id=\"" + res.id + "\"]" );
			if ( opt ) { opt.remove(); }
			markDirty();
			row.scrollIntoView( { block: "center" } );
			say( addMsgs.added.replace( "%s", row.querySelector( "td a" ).textContent ) );
		}
		var addButton = document.getElementById( "trp-ev-add-button" );
		function addPicked() {
			var opt = document.querySelector( "#trp-ev-add-people option[value=\"" + search.value.replace( /"/g, "\\\"" ) + "\"]" );
			if ( ! opt ) { say( addMsgs.pick, true ); return; }
			say( addMsgs.adding );
			post( { action: "trp_ev_add_row", person: opt.dataset.id } ).then( function ( res ) {
				if ( ! res || ! res.success ) { say( res && res.data && res.data.message ? res.data.message : addMsgs.failed, true ); return; }
				search.value = "";
				insertRow( res.data );
			} ).catch( function () { say( addMsgs.failed, true ); } );
		}
		if ( addButton ) {
			addButton.addEventListener( "click", addPicked );
			search.addEventListener( "keydown", function ( e ) {
				if ( e.key === "Enter" ) { e.preventDefault(); addPicked(); }
			} );
		}
		var newButton = document.getElementById( "trp-ev-new-button" );
		var confirmSame = false;
		if ( newButton ) {
			[ "trp-ev-new-first", "trp-ev-new-last" ].forEach( function ( id ) {
				document.getElementById( id ).addEventListener( "input", function () { confirmSame = false; } );
			} );
			newButton.addEventListener( "click", function () {
				var v = function ( id ) { return document.getElementById( id ).value; };
				say( addMsgs.adding );
				post( {
					action: "trp_ev_new_person",
					first: v( "trp-ev-new-first" ),
					last: v( "trp-ev-new-last" ),
					type: v( "trp-ev-new-type" ),
					status: v( "trp-ev-new-status" ),
					bsa: v( "trp-ev-new-bsa" ),
					confirm: confirmSame ? 1 : ""
				} ).then( function ( res ) {
					if ( ! res || ! res.success ) {
						confirmSame = !! ( res && res.data && res.data.confirm );
						say( res && res.data && res.data.message ? res.data.message : addMsgs.failed, true );
						return;
					}
					confirmSame = false;
					[ "trp-ev-new-first", "trp-ev-new-last", "trp-ev-new-bsa" ].forEach( function ( id ) { document.getElementById( id ).value = ""; } );
					insertRow( res.data );
				} ).catch( function () { say( addMsgs.failed, true ); } );
			} );
		}
	} )();
	</script>
	<?php
}
