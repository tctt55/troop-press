<?php
/**
 * TroopPress permissions (1.24.0): access follows positions.
 *
 *  - WordPress administrators (trp_admin_capability()) see and edit
 *    everything, and are the only ones who set permissions, Settings and
 *    imports.
 *  - Everyone else gets access from the positions they hold now: each
 *    position has a level for each area (None / View / Edit), saved in
 *    trp_position_access. A sub-position (e.g. ASPL – Camping) uses its
 *    parent's levels. Holding two positions gives the higher of each.
 *  - Nothing is copied onto the user: the level is worked out from the
 *    roster link (trp_roster.wp_user_id) and the current assignments on
 *    each request, so it ends when the assignment ends.
 *  - A position can hide personal details (dates of birth, addresses,
 *    phones, emails). Someone sees them if any position giving them
 *    access does not hide them.
 *
 * Areas are a registry: a new part of TroopPress adds one with
 * trp_register_access_area( 'key', 'Label', 'what it covers' ), and then
 * checks trp_can( 'key', 'view' | 'edit' ). WordPress capabilities
 * trp_{key}_view / trp_{key}_edit work too (for menus).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TRP_ACCESS_NONE', 0 );
define( 'TRP_ACCESS_VIEW', 1 );
define( 'TRP_ACCESS_EDIT', 2 );

/** Role for people who sign in through an invite: no rights of its own. */
define( 'TRP_MEMBER_ROLE', 'trp_member' );

function trp_access_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_position_access';
}

function trp_invites_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_invites';
}

/**
 * @param string $charset Charset/collation clause.
 */
function trp_create_access_tables( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_access_table() . " (
  position_id bigint(20) unsigned NOT NULL,
  area varchar(40) NOT NULL,
  level tinyint(1) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (position_id,area)
) {$charset};"
	);
	dbDelta(
		'CREATE TABLE ' . trp_invites_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  roster_id bigint(20) unsigned NOT NULL,
  token_hash char(64) NOT NULL,
  sent_to varchar(150) DEFAULT NULL,
  invited_by bigint(20) unsigned DEFAULT NULL,
  created_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  used_at datetime DEFAULT NULL,
  user_id bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY roster_id (roster_id)
) {$charset};"
	);
}

/* ----- Areas ----- */

/**
 * Add an area (call before admin_menu, e.g. when the file loads).
 *
 * @param string $key         Short key: letters, digits, underscores.
 * @param string $label       Name on the Permissions screen.
 * @param string $description What it covers.
 * @param int    $order       Column order.
 */
function trp_register_access_area( $key, $label, $description = '', $order = 100 ) {
	global $trp_access_areas;
	if ( ! is_array( $trp_access_areas ) ) {
		$trp_access_areas = array();
	}
	$trp_access_areas[ sanitize_key( $key ) ] = array(
		'label'       => $label,
		'description' => $description,
		'order'       => (int) $order,
	);
}

/**
 * Every area, in column order.
 *
 * @return array key => label, description, order
 */
function trp_access_areas() {
	global $trp_access_areas;
	$areas = apply_filters( 'trp_access_areas', is_array( $trp_access_areas ) ? $trp_access_areas : array() );
	uasort(
		$areas,
		function ( $a, $b ) {
			return $a['order'] - $b['order'];
		}
	);
	return $areas;
}

/** The areas TroopPress has now. Labels are translated when read, so registered at init. */
function trp_register_core_access_areas() {
	trp_register_access_area( 'roster', __( 'Roster', 'troop_press' ), __( 'Roster, profiles, contacts, unit emails, Activity, expiring members', 'troop_press' ), 10 );
	trp_register_access_area( 'eagles', __( 'Eagle Tracker', 'troop_press' ), __( 'Eagle Tracker', 'troop_press' ), 20 );
	trp_register_access_area( 'new_scouts', __( 'New Scouts', 'troop_press' ), __( 'New Scouts dashboard', 'troop_press' ), 30 );
	trp_register_access_area( 'patrols', __( 'Patrol Assignments', 'troop_press' ), __( 'Patrols and who is in each one', 'troop_press' ), 40 );
	trp_register_access_area( 'por', __( 'POR', 'troop_press' ), __( 'Positions, assignments, applications, elections, POR reports', 'troop_press' ), 50 );
	trp_register_access_area( 'events', __( 'Events', 'troop_press' ), __( 'Events, attendance, locations, event roles', 'troop_press' ), 60 );
	trp_register_access_area( 'expenses', __( 'Expenses', 'troop_press' ), __( 'Expense requests', 'troop_press' ), 70 );
	trp_register_access_area( 'merit', __( 'Merit Badges', 'troop_press' ), __( 'Merit badge counselors, badge coverage, contact log', 'troop_press' ), 80 );
}
add_action( 'init', 'trp_register_core_access_areas', 1 );

/** @return array level => label */
function trp_access_levels() {
	return array(
		TRP_ACCESS_NONE => __( 'None', 'troop_press' ),
		TRP_ACCESS_VIEW => __( 'View', 'troop_press' ),
		TRP_ACCESS_EDIT => __( 'Edit', 'troop_press' ),
	);
}

/* ----- Who has what ----- */

/**
 * SQL for "this assignment is current" (today), ongoing positions included
 * (includes/ongoing.php).
 *
 * @param string $a Assignments alias.
 * @return string Prepared SQL.
 */
function trp_access_current_sql( $a = 'a' ) {
	return trp_assignment_now_sql( $a );
	// Before 1.25.0 (term rows only):
	// "{$a}.term_start = %s AND ( {$a}.start_date IS NULL OR {$a}.start_date <= %s ) AND ( {$a}.end_date IS NULL OR {$a}.end_date >= %s )"
}

/**
 * A user's levels from their positions (not counting WordPress admin).
 *
 * @param int  $user_id User.
 * @param bool $reset   Forget what was worked out.
 * @return array areas (key => level), personal (bool), roster_id, positions (ids)
 */
function trp_access_for_user( $user_id, $reset = false ) {
	global $wpdb;
	static $memo = array();
	$user_id = (int) $user_id;
	if ( $reset ) {
		$memo = array();
	}
	if ( isset( $memo[ $user_id ] ) ) {
		return $memo[ $user_id ];
	}
	$out = array(
		'areas'     => array(),
		'personal'  => false,
		'roster_id' => 0,
		'positions' => array(),
	);
	if ( ! $user_id ) {
		$memo[ $user_id ] = $out;
		return $out;
	}
	$P   = $wpdb->prefix;
	$rid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$P}trp_roster WHERE wp_user_id = %d ORDER BY ( status = 'active' ) DESC, id LIMIT 1", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$out['roster_id'] = $rid;
	if ( $rid ) {
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// Before 1.28.0 sub-positions shared their parent's access: COALESCE(pos.parent_id, pos.id) AS pid, COALESCE(pp.hide_personal, pos.hide_personal) AS hide, and x joined on COALESCE(pos.parent_id, pos.id).
				"SELECT pos.id AS pid, pos.hide_personal AS hide, x.area, x.level
				FROM {$P}trp_assignments a
				JOIN {$P}trp_positions pos ON pos.id = a.position_id
				LEFT JOIN {$P}trp_positions pp ON pp.id = pos.parent_id
				LEFT JOIN " . trp_access_table() . ' x ON x.position_id = pos.id
				WHERE a.roster_id = %d AND ' . trp_access_current_sql( 'a' ),
				$rid
			),
			ARRAY_A
		);
		// phpcs:enable
		foreach ( (array) $rows as $row ) {
			$level = (int) $row['level'];
			if ( ! $row['area'] || $level <= 0 ) {
				continue;
			}
			$out['positions'][ (int) $row['pid'] ] = true;
			$area = $row['area'];
			$out['areas'][ $area ] = max( isset( $out['areas'][ $area ] ) ? $out['areas'][ $area ] : 0, min( TRP_ACCESS_EDIT, $level ) );
			if ( ! (int) $row['hide'] ) {
				$out['personal'] = true; // A position giving access that does not hide them.
			}
		}
		$out['positions'] = array_keys( $out['positions'] );
	}
	$memo[ $user_id ] = $out;
	return $out;
}

/**
 * Level in an area.
 *
 * @param string   $area    Area key.
 * @param int|null $user_id User (default: current).
 * @return int TRP_ACCESS_*
 */
function trp_access_level( $area, $user_id = null ) {
	$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
	if ( ! $user_id ) {
		return TRP_ACCESS_NONE;
	}
	if ( user_can( $user_id, trp_admin_capability() ) ) {
		return TRP_ACCESS_EDIT;
	}
	$a     = trp_access_for_user( $user_id );
	$level = isset( $a['areas'][ $area ] ) ? $a['areas'][ $area ] : TRP_ACCESS_NONE;
	// Roles from before 1.24.0, kept working until positions are set up.
	$legacy = array(
		'eagles'     => defined( 'TRP_EAGLE_CAP' ) ? TRP_EAGLE_CAP : '',
		'new_scouts' => defined( 'TRP_NS_CAP' ) ? TRP_NS_CAP : '',
	);
	if ( ! empty( $legacy[ $area ] ) && trp_access_role_has( $user_id, $legacy[ $area ] ) ) {
		$level = TRP_ACCESS_EDIT;
	}
	return (int) apply_filters( 'trp_access_level', $level, $area, $user_id );
}

/**
 * Does the user's role itself hold a capability (not granted by our filters)?
 *
 * @param int    $user_id User.
 * @param string $cap     Capability.
 * @return bool
 */
function trp_access_role_has( $user_id, $cap ) {
	$user = get_userdata( $user_id );
	if ( ! $user ) {
		return false;
	}
	foreach ( (array) $user->roles as $role ) {
		$r = get_role( $role );
		if ( $r && $r->has_cap( $cap ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Can the current user see / edit this area?
 *
 * @param string $area  Area key.
 * @param string $level 'view' or 'edit'.
 * @return bool
 */
function trp_can( $area, $level = 'view' ) {
	return trp_access_level( $area ) >= ( 'edit' === $level ? TRP_ACCESS_EDIT : TRP_ACCESS_VIEW );
}

/**
 * Capability name for an area, for menus: trp_{area}_view / trp_{area}_edit.
 *
 * @param string $area  Area key.
 * @param string $level 'view' or 'edit'.
 * @return string
 */
function trp_cap( $area, $level = 'view' ) {
	return 'trp_' . $area . '_' . ( 'edit' === $level ? 'edit' : 'view' );
}

/**
 * Does the current user see anything in TroopPress?
 *
 * @return bool
 */
function trp_can_any() {
	foreach ( array_keys( trp_access_areas() ) as $area ) {
		if ( trp_can( $area ) ) {
			return true;
		}
	}
	return false;
}

/**
 * May the current user see personal details: dates of birth, addresses,
 * phones and emails? (Admins always; others unless every position giving
 * them access hides them. Legacy-role users: yes, as before.)
 *
 * @return bool
 */
function trp_can_personal() {
	$uid = get_current_user_id();
	if ( ! $uid ) {
		return false;
	}
	if ( current_user_can( trp_admin_capability() ) ) {
		return true;
	}
	$a = trp_access_for_user( $uid );
	if ( $a['personal'] ) {
		return true;
	}
	// No position gives access, but an old role does: personal details as before.
	return ! $a['areas'] && trp_can_any();
}

/**
 * Grant trp_{area}_view / _edit and trp_access from the user's positions.
 * Only worked out when one of these is asked for.
 *
 * @param array   $allcaps Capabilities.
 * @param array   $caps    Requested.
 * @param array   $args    Args.
 * @param WP_User $user    User.
 * @return array
 */
function trp_access_user_has_cap( $allcaps, $caps, $args, $user ) {
	$want = false;
	foreach ( (array) $caps as $c ) {
		if ( 0 === strpos( (string) $c, 'trp_' ) ) {
			$want = true;
			break;
		}
	}
	if ( ! $want || ! $user || ! $user->ID ) {
		return $allcaps;
	}
	static $busy = false;
	if ( $busy ) {
		return $allcaps; // trp_access_level() checks user_can() itself.
	}
	$busy = true;
	$any  = false;
	foreach ( array_keys( trp_access_areas() ) as $area ) {
		$level = trp_access_level( $area, $user->ID );
		if ( $level >= TRP_ACCESS_VIEW ) {
			$allcaps[ trp_cap( $area, 'view' ) ] = true;
			$any                                 = true;
		}
		if ( $level >= TRP_ACCESS_EDIT ) {
			$allcaps[ trp_cap( $area, 'edit' ) ] = true;
		}
	}
	if ( $any ) {
		$allcaps['trp_access'] = true;
	}
	$busy = false;
	return $allcaps;
}
add_filter( 'user_has_cap', 'trp_access_user_has_cap', 20, 4 );

/** The member role: can sign in, nothing else. */
function trp_add_member_role() {
	if ( ! get_role( TRP_MEMBER_ROLE ) ) {
		add_role( TRP_MEMBER_ROLE, __( 'TroopPress Member', 'troop_press' ), array( 'read' => true ) );
	}
}
add_action( 'init', 'trp_add_member_role' );

/* ----- Positions' levels ----- */

/**
 * Every position's levels.
 *
 * @return array position id => area => level
 */
function trp_access_grid() {
	global $wpdb;
	$out = array();
	foreach ( (array) $wpdb->get_results( 'SELECT position_id, area, level FROM ' . trp_access_table(), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out[ (int) $r['position_id'] ][ $r['area'] ] = (int) $r['level'];
	}
	return $out;
}

/**
 * Save one position's levels (areas not given are left alone).
 *
 * @param int   $position_id Position.
 * @param array $levels      area => level.
 */
function trp_access_save_position( $position_id, $levels ) {
	global $wpdb;
	$areas = trp_access_areas();
	foreach ( $levels as $area => $level ) {
		if ( ! isset( $areas[ $area ] ) ) {
			continue;
		}
		$level = max( TRP_ACCESS_NONE, min( TRP_ACCESS_EDIT, (int) $level ) );
		if ( TRP_ACCESS_NONE === $level ) {
			$wpdb->delete(
				trp_access_table(),
				array(
					'position_id' => (int) $position_id,
					'area'        => $area,
				)
			);
		} else {
			$wpdb->replace(
				trp_access_table(),
				array(
					'position_id' => (int) $position_id,
					'area'        => $area,
					'level'       => $level,
				),
				array( '%d', '%s', '%d' )
			);
		}
	}
	trp_access_for_user( 0, true );
}

/**
 * 1.28.0: sub-positions get their own levels. Each one that has none starts
 * with its parent's levels and "Hide personal details", so nobody loses access
 * on the day of the upgrade; after that they are set separately.
 */
function trp_access_upgrade_subs() {
	global $wpdb;
	$P = $wpdb->prefix;
	$x = trp_access_table();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "INSERT INTO {$x} (position_id, area, level) SELECT s.id, x.area, x.level FROM {$P}trp_positions s JOIN {$x} x ON x.position_id = s.parent_id WHERE s.parent_id IS NOT NULL AND s.parent_id > 0 AND NOT EXISTS (SELECT 1 FROM {$x} m WHERE m.position_id = s.id)" );
	$wpdb->query( "UPDATE {$P}trp_positions s JOIN {$P}trp_positions p ON p.id = s.parent_id SET s.hide_personal = p.hide_personal" );
	// phpcs:enable
	trp_access_for_user( 0, true );
}

/* ----- Personal details ----- */

/**
 * Show a personal value, or a dash when the user may not see personal details.
 *
 * @param string $html Already escaped HTML.
 * @return string
 */
function trp_personal( $html ) {
	return trp_can_personal() ? $html : '<span class="trp-hidden-personal" title="' . esc_attr__( 'Personal details are hidden for your position', 'troop_press' ) . '">—</span>';
}
