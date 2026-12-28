<?php
/**
 * Event roles for adults (Campmaster, Trailer Puller…) and their check-in links (1.16.0).
 *
 *   trp_event_roles        The managed list (Events > Event Roles).
 *                          show_default: listed on every campout-style event
 *                          (one with nights or on the campouts page), even
 *                          before anyone is assigned. Other roles are added to
 *                          an event by assigning someone.
 *                          can_checkin: people in this role get a check-in link.
 *                          allows_multiple: more than one person per event.
 *   trp_event_role_people  Who has which role at which event. token: their
 *                          personal check-in link (roles that can check in).
 *
 * A check-in link works from a few days before the event until a few days
 * after it ends, and not once attendance is locked.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Days before the start / after the end that a check-in link works. */
define( 'TRP_CHECKIN_DAYS', 3 );

/**
 * @param string $name roles|people.
 * @return string Table name.
 */
function trp_er_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . ( 'roles' === $name ? 'trp_event_roles' : 'trp_event_role_people' );
}

/**
 * @param string $charset Charset/collation clause.
 */
function trp_create_event_role_tables( $charset ) {
	$roles  = trp_er_table( 'roles' );
	$people = trp_er_table( 'people' );
	dbDelta(
		"CREATE TABLE {$roles} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  show_default tinyint(1) NOT NULL DEFAULT 1,
  can_checkin tinyint(1) NOT NULL DEFAULT 0,
  allows_multiple tinyint(1) NOT NULL DEFAULT 0,
  sort_order int(11) NOT NULL DEFAULT 0,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY sort_order (sort_order)
) {$charset};"
	);
	dbDelta(
		"CREATE TABLE {$people} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  role_id bigint(20) unsigned NOT NULL,
  roster_id bigint(20) unsigned NOT NULL,
  token varchar(64) DEFAULT NULL,
  sent_at datetime DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY event_role_person (event_id,role_id,roster_id),
  KEY roster_id (roster_id),
  UNIQUE KEY token (token)
) {$charset};"
	);
}

/** The standard roles, added once when the table is empty. */
function trp_seed_event_roles() {
	global $wpdb;
	$table = trp_er_table( 'roles' );
	if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return;
	}
	$now = current_time( 'mysql', true );
	// name => array( can_checkin, allows_multiple ).
	$defaults = array(
		'Campmaster'          => array( 1, 0 ),
		'Trailer Puller'      => array( 0, 1 ),
		'Medical Coordinator' => array( 0, 0 ),
		'Goat Grubmaster'     => array( 0, 1 ),
	);
	$order = 0;
	foreach ( $defaults as $name => $flags ) {
		$order += 10;
		$wpdb->insert(
			$table,
			array(
				'name'            => $name,
				'show_default'    => 1,
				'can_checkin'     => $flags[0],
				'allows_multiple' => $flags[1],
				'sort_order'      => $order,
				'is_active'       => 1,
				'created_at'      => $now,
				'updated_at'      => $now,
			)
		);
	}
}

/**
 * All roles, by ID, in sort order.
 *
 * @param bool $reload Read again.
 * @return array[]
 */
function trp_event_roles( $reload = false ) {
	static $roles = null;
	if ( null === $roles || $reload ) {
		global $wpdb;
		$roles = $wpdb->get_results( 'SELECT * FROM ' . trp_er_table( 'roles' ) . ' ORDER BY sort_order, name', OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$roles = array_map( 'get_object_vars', (array) $roles );
	}
	return $roles;
}

/**
 * Campout-style event: has nights or is on the campouts page. Default roles show on these.
 *
 * @param array $e Event row.
 * @return bool
 */
function trp_er_event_uses_defaults( $e ) {
	return (int) $e['show_on_campouts'] || trp_event_nights( $e );
}

/**
 * Display name for a roster row.
 *
 * @param array $r Row with first_name, last_name, goes_by.
 * @return string
 */
function trp_er_name( $r ) {
	return trim( ( ! empty( $r['goes_by'] ) ? $r['goes_by'] : $r['first_name'] ) . ' ' . $r['last_name'] );
}

/**
 * People with roles at an event.
 *
 * @param int $event_id Event ID.
 * @return array[] id, role_id, roster_id, token, sent_at, name, first_name, last_name.
 */
function trp_er_assignments( $event_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT rp.*, r.first_name, r.last_name, r.goes_by FROM ' . trp_er_table( 'people' ) . " rp JOIN {$wpdb->prefix}trp_roster r ON r.id = rp.roster_id WHERE rp.event_id = %d ORDER BY rp.id", $event_id ), ARRAY_A );
	foreach ( $rows as &$row ) {
		$row['name'] = trp_er_name( $row );
	}
	return $rows;
}

/**
 * The event's roles with who holds them: default roles (on campout-style
 * events, even if open) and any role someone has been given.
 *
 * @param array $e Event row.
 * @return array[] role_id => array( role => row, people => assignment rows )
 */
function trp_er_board( $e ) {
	$roles    = trp_event_roles();
	$assigned = trp_er_assignments( (int) $e['id'] );
	$hidden   = trp_er_hidden( $e );
	$board    = array();
	foreach ( $roles as $id => $role ) {
		// if ( (int) $role['is_active'] && (int) $role['show_default'] && trp_er_event_uses_defaults( $e ) ) {
		if ( (int) $role['is_active'] && (int) $role['show_default'] && trp_er_event_uses_defaults( $e ) && ! in_array( (int) $id, $hidden, true ) ) {
			$board[ $id ] = array(
				'role'   => $role,
				'people' => array(),
			);
		}
	}
	foreach ( $assigned as $a ) {
		$rid = (int) $a['role_id'];
		if ( ! isset( $roles[ $rid ] ) ) {
			continue;
		}
		if ( ! isset( $board[ $rid ] ) ) {
			$board[ $rid ] = array(
				'role'   => $roles[ $rid ],
				'people' => array(),
			);
		}
		$board[ $rid ]['people'][] = $a;
	}
	// Keep the roles' sort order.
	$ordered = array();
	foreach ( array_keys( $roles ) as $rid ) {
		if ( isset( $board[ $rid ] ) ) {
			$ordered[ $rid ] = $board[ $rid ];
		}
	}
	return $ordered;
}

/**
 * Default roles removed from an event (e.g. no Grubmaster at summer camp).
 *
 * @param array $e Event row.
 * @return int[] Role IDs.
 */
function trp_er_hidden( $e ) {
	return array_values( array_filter( array_map( 'intval', explode( ',', (string) ( isset( $e['hidden_roles'] ) ? $e['hidden_roles'] : '' ) ) ) ) );
}

/**
 * Save which default roles an event leaves out.
 *
 * @param int   $event_id Event.
 * @param int[] $ids      Role IDs.
 */
function trp_er_set_hidden( $event_id, $ids ) {
	global $wpdb;
	$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	sort( $ids );
	$wpdb->update( trp_ev_table( 'events' ), array( 'hidden_roles' => $ids ? implode( ',', $ids ) : null ), array( 'id' => (int) $event_id ) );
}

/**
 * Take a role off an event: its people are removed and, for a role shown on
 * every event, it stays off this one until someone is assigned to it again.
 *
 * @param int $event_id Event.
 * @param int $role_id  Role.
 * @return int People removed.
 */
function trp_er_drop_role( $event_id, $role_id ) {
	global $wpdb;
	$removed = (int) $wpdb->delete(
		trp_er_table( 'people' ),
		array(
			'event_id' => (int) $event_id,
			'role_id'  => (int) $role_id,
		)
	);
	$roles = trp_event_roles();
	$e     = trp_event_get( $event_id );
	if ( $e && isset( $roles[ $role_id ] ) && (int) $roles[ $role_id ]['show_default'] ) {
		trp_er_set_hidden( $event_id, array_merge( trp_er_hidden( $e ), array( (int) $role_id ) ) );
	}
	return $removed;
}

/**
 * Put a removed default role back on an event (open).
 *
 * @param int $event_id Event.
 * @param int $role_id  Role.
 */
function trp_er_restore_role( $event_id, $role_id ) {
	$e = trp_event_get( $event_id );
	if ( $e ) {
		trp_er_set_hidden( $event_id, array_diff( trp_er_hidden( $e ), array( (int) $role_id ) ) );
	}
}

/**
 * Roles each person has at an event.
 *
 * @param array $e Event row.
 * @return array roster ID => role names
 */
function trp_er_roles_by_person( $e ) {
	$roles = trp_event_roles();
	$held  = array();
	foreach ( trp_er_assignments( (int) $e['id'] ) as $a ) {
		$held[ (int) $a['roster_id'] ][ (int) $a['role_id'] ] = true;
	}
	// In the roles' set order (Events > Event Roles).
	$out = array();
	foreach ( $held as $rid => $ids ) {
		foreach ( $roles as $role_id => $role ) {
			if ( isset( $ids[ $role_id ] ) ) {
				$out[ $rid ][] = $role['name'];
			}
		}
	}
	return $out;
}

/**
 * Assign someone to a role at an event. For a one-person role, they replace
 * whoever had it.
 *
 * @param int $event_id  Event.
 * @param int $role_id   Role.
 * @param int $roster_id Person.
 * @return int|WP_Error Assignment ID.
 */
function trp_er_assign( $event_id, $role_id, $roster_id ) {
	global $wpdb;
	$roles = trp_event_roles();
	if ( ! isset( $roles[ $role_id ] ) ) {
		return new WP_Error( 'role', __( 'Choose a role.', 'troop_press' ) );
	}
	if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_roster WHERE id = %d", $roster_id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return new WP_Error( 'person', __( 'Pick a person from the list.', 'troop_press' ) );
	}
	$table = trp_er_table( 'people' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$have = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE event_id = %d AND role_id = %d AND roster_id = %d", $event_id, $role_id, $roster_id ) );
	if ( $have ) {
		return (int) $have;
	}
	if ( ! (int) $roles[ $role_id ]['allows_multiple'] ) {
		$wpdb->delete(
			$table,
			array(
				'event_id' => $event_id,
				'role_id'  => $role_id,
			)
		);
	}
	$wpdb->insert(
		$table,
		array(
			'event_id'   => $event_id,
			'role_id'    => $role_id,
			'roster_id'  => $roster_id,
			'token'      => (int) $roles[ $role_id ]['can_checkin'] ? trp_er_new_token() : null,
			'created_at' => current_time( 'mysql', true ),
		)
	);
	$new_id = (int) $wpdb->insert_id;
	// Assigning someone to a role removed from this event puts it back.
	trp_er_restore_role( $event_id, $role_id );
	return $new_id;
}

/** @return string A random link token. */
function trp_er_new_token() {
	return wp_generate_password( 32, false, false );
}

/**
 * The assignment's check-in token, made now if the role gained "can check in" later.
 *
 * @param array $a Assignment row.
 * @return string '' if the role cannot check in.
 */
function trp_er_token( $a ) {
	global $wpdb;
	$roles = trp_event_roles();
	if ( empty( $roles[ (int) $a['role_id'] ]['can_checkin'] ) ) {
		return '';
	}
	if ( ! empty( $a['token'] ) ) {
		return $a['token'];
	}
	$token = trp_er_new_token();
	$wpdb->update( trp_er_table( 'people' ), array( 'token' => $token ), array( 'id' => (int) $a['id'] ) );
	return $token;
}

/**
 * Check-in page link: a person's own link, or (no token) the one admins use while logged in.
 *
 * @param string $token    Token, or ''.
 * @param int    $event_id Event, for the admin link.
 * @return string
 */
function trp_er_checkin_url( $token, $event_id = 0 ) {
	return '' !== $token ? add_query_arg( 'trp_checkin', rawurlencode( $token ), home_url( '/' ) ) : add_query_arg( 'trp_checkin_event', (int) $event_id, home_url( '/' ) );
}

/**
 * The dates a check-in link works.
 *
 * @param array $e Event row.
 * @return string[] array( from, to ) Y-m-d.
 */
function trp_er_window( $e ) {
	$end = $e['end_date'] ? $e['end_date'] : $e['start_date'];
	return array(
		gmdate( 'Y-m-d', strtotime( $e['start_date'] . ' -' . TRP_CHECKIN_DAYS . ' days UTC' ) ),
		gmdate( 'Y-m-d', strtotime( $end . ' +' . TRP_CHECKIN_DAYS . ' days UTC' ) ),
	);
}

/**
 * The person's email: an email on their roster contacts, else their WordPress account's.
 *
 * @param int $roster_id Person.
 * @return string
 */
function trp_er_email( $roster_id ) {
	global $wpdb;
	// $email = $wpdb->get_var( $wpdb->prepare( "SELECT value FROM {$wpdb->prefix}trp_contacts WHERE roster_id = %d AND type = 'email' ORDER BY (source = 'bsa'), id LIMIT 1", $roster_id ) );
	// The person's own email: a scout's record also holds parents' contacts (label "Parent …").
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// $email = $wpdb->get_var( $wpdb->prepare( "SELECT value FROM {$wpdb->prefix}trp_contacts WHERE roster_id = %d AND type = 'email' AND COALESCE(label, '') NOT LIKE 'Parent%%' ORDER BY (source = 'bsa'), id LIMIT 1", $roster_id ) );
	// A scout's unit address (label 'Unit', forwards to scout and parents) comes first.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$email = $wpdb->get_var( $wpdb->prepare( "SELECT value FROM {$wpdb->prefix}trp_contacts WHERE roster_id = %d AND type = 'email' AND COALESCE(label, '') NOT LIKE 'Parent%%' ORDER BY (label = 'Unit') DESC, (source = 'bsa'), id LIMIT 1", $roster_id ) );
	if ( ! $email ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$uid  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT wp_user_id FROM {$wpdb->prefix}trp_roster WHERE id = %d", $roster_id ) );
		$user = $uid ? get_userdata( $uid ) : null;
		$email = $user ? $user->user_email : '';
	}
	return is_email( $email ) ? $email : '';
}

/**
 * Email someone their check-in link.
 *
 * @param int $assignment_id Assignment.
 * @return true|WP_Error
 */
function trp_er_send_link( $assignment_id ) {
	global $wpdb;
	$table = trp_er_table( 'people' );
	$a     = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $assignment_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$e     = $a ? trp_event_get( (int) $a['event_id'] ) : null;
	$roles = trp_event_roles();
	if ( ! $a || ! $e || ! isset( $roles[ (int) $a['role_id'] ] ) ) {
		return new WP_Error( 'missing', __( 'That role assignment no longer exists.', 'troop_press' ) );
	}
	$token = trp_er_token( $a );
	if ( '' === $token ) {
		return new WP_Error( 'role', __( 'This role does not get a check-in link.', 'troop_press' ) );
	}
	$email = trp_er_email( (int) $a['roster_id'] );
	if ( '' === $email ) {
		return new WP_Error( 'email', __( 'There is no email address for this person on the roster. Copy the link and send it another way.', 'troop_press' ) );
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$person = $wpdb->get_row( $wpdb->prepare( "SELECT first_name, last_name, goes_by FROM {$wpdb->prefix}trp_roster WHERE id = %d", $a['roster_id'] ), ARRAY_A );
	$first  = ! empty( $person['goes_by'] ) ? $person['goes_by'] : $person['first_name'];
	$window = trp_er_window( $e );
	$role   = $roles[ (int) $a['role_id'] ]['name'];
	$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

	/* translators: 1: role, 2: event */
	$subject = sprintf( __( 'Your check-in link: %1$s, %2$s', 'troop_press' ), $role, $e['title'] );
	$body    = sprintf(
		/* translators: 1: first name, 2: role, 3: event, 4: dates, 5: link, 6: from date, 7: to date, 8: site */
		__( "Hi %1\$s,\n\nThank you for serving as %2\$s for %3\$s (%4\$s).\n\nUse this link to check scouts and adults in and out. No log-in is needed:\n%5\$s\n\nThe link works from %6\$s to %7\$s. It is just for you, so please don't forward it.\n\n%8\$s", 'troop_press' ),
		$first,
		$role,
		$e['title'],
		trp_event_date_range( $e['start_date'], $e['end_date'] ),
		trp_er_checkin_url( $token ),
		date_i18n( 'M j', strtotime( $window[0] ) ),
		date_i18n( 'M j', strtotime( $window[1] ) ),
		$site
	);
	if ( ! wp_mail( $email, $subject, $body ) ) {
		return new WP_Error( 'mail', __( 'The email could not be sent. Copy the link and send it another way.', 'troop_press' ) );
	}
	$wpdb->update( $table, array( 'sent_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $a['id'] ) );
	return true;
}

/**
 * Youth positions held on a date, by person: "SPL", "ASPL – Camping".
 *
 * @param string $date Y-m-d.
 * @return array roster ID => labels
 */
function trp_er_pors_on( $date ) {
	global $wpdb;
	$a = $wpdb->prefix . 'trp_assignments';
	$p = $wpdb->prefix . 'trp_positions';
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// Was: a.term_start = (term of $date) and start/end around $date. Now ongoing positions too (includes/ongoing.php).
	$rows = $wpdb->get_results(
		"SELECT a.roster_id, p.title, p.abbreviation, pp.title AS parent_title, pp.abbreviation AS parent_abbr
		FROM {$a} a
		JOIN {$p} p ON p.id = a.position_id
		LEFT JOIN {$p} pp ON pp.id = p.parent_id
		WHERE p.category = 'youth' AND " . trp_assignment_now_sql( 'a', $date ) . '
		ORDER BY COALESCE(pp.sort_order, p.sort_order), p.sort_order, a.sort_order',
		ARRAY_A
	);
	// phpcs:enable
	$out = array();
	foreach ( $rows as $r ) {
		$label = $r['abbreviation'] ? $r['abbreviation'] : $r['title'];
		if ( $r['parent_title'] ) {
			$label = ( $r['parent_abbr'] ? $r['parent_abbr'] : $r['parent_title'] ) . ' – ' . $r['title'];
		}
		$out[ (int) $r['roster_id'] ][] = $label;
	}
	return $out;
}

/**
 * Everyone recorded for an event, with patrol, POR on the event date and event roles.
 *
 * @param array    $e        Event row.
 * @param string[] $statuses Attendance statuses to include.
 * @return array youth => rows, adult => rows. Row: id, bsa_id, name, first_name, last_name,
 *               patrol (weekend group name), term_patrol, patrol_id, moved, group_id,
 *               pors[], roles[], status, first_night, last_night,
 *               missed_nights, note, checked_in_at, checked_out_at.
 */
function trp_er_people( $e, $statuses = array( 'registered', 'present', 'day_only' ) ) {
	global $wpdb;
	$roster  = $wpdb->prefix . 'trp_roster';
	$members = $wpdb->prefix . 'trp_patrol_members';
	$patrols = $wpdb->prefix . 'trp_patrols';
	$term    = trp_term_for_date( $e['start_date'] )['start'];
	$youth   = trp_youth_in_term_sql( 'r', $term );
	$in      = "'" . implode( "','", array_map( 'esc_sql', $statuses ) ) . "'";
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			// "SELECT r.id, ..., {$youth} AS is_youth, p.name AS patrol, ... LEFT JOIN {$patrols} p ON p.id = m.patrol_id (before 0.4.42: weekend patrols)
			// "SELECT r.id, r.first_name, r.last_name, r.goes_by, {$youth} AS is_youth, … (before 0.4.43: bsa_id for training icons)
			"SELECT r.id, r.bsa_id, r.first_name, r.last_name, r.goes_by, {$youth} AS is_youth, m.patrol_id AS term_patrol_id, a.patrol_id AS weekend_patrol_id,
				a.status, a.first_night, a.last_night, a.missed_nights, a.note, a.checked_in_at, a.checked_out_at
			FROM " . trp_ev_table( 'attendance' ) . " a
			JOIN {$roster} r ON r.id = a.roster_id
			LEFT JOIN {$members} m ON m.roster_id = r.id AND m.term_start = %s
			WHERE a.event_id = %d AND a.status IN ({$in})
			ORDER BY " . trp_name_order_sql( 'r' ),
			$term,
			$e['id']
		),
		ARRAY_A
	);
	// phpcs:enable
	trp_evp_apply( $e, $rows ); // Weekend patrol: patrol, term_patrol, patrol_id, moved, group_id (includes/event-patrols.php).
	$pors  = trp_er_pors_on( $e['start_date'] );
	$roles = trp_er_roles_by_person( $e );
	$out   = array(
		'youth' => array(),
		'adult' => array(),
	);
	foreach ( $rows as $r ) {
		$id          = (int) $r['id'];
		$r['id']     = $id;
		$r['name']   = trp_er_name( $r );
		// $r['patrol'] = (string) $r['patrol']; (set by trp_evp_apply(), 0.4.42)
		$r['pors']   = isset( $pors[ $id ] ) ? $pors[ $id ] : array();
		$r['roles']  = isset( $roles[ $id ] ) ? $roles[ $id ] : array();
		$out[ (int) $r['is_youth'] ? 'youth' : 'adult' ][] = $r;
	}
	return $out;
}
