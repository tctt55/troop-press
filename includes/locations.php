<?php
/**
 * Locations: places the troop goes again and again (1.15.0).
 *
 * An event can be linked to a location (optional). Anything the event leaves
 * blank (location name, city, photo, activities) comes from the location;
 * directions, map, address and website are the location's. Leader notes are
 * shown only to TroopPress admins and TroopPress Viewers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ----- TroopPress Viewer ----- */

/** Capability for TroopPress Viewers (also held by admins via trp_can_view()). */
define( 'TRP_VIEW_CAP', 'trp_view' );

/** The TroopPress Viewer role: a basic user who can also see leader-only details. */
function trp_add_viewer_role() {
	if ( ! get_role( 'trp_viewer' ) ) {
		add_role(
			'trp_viewer',
			__( 'TroopPress Viewer', 'troop_press' ),
			array(
				'read'       => true,
				TRP_VIEW_CAP => true,
			)
		);
	}
}
add_action( 'init', 'trp_add_viewer_role' );

/**
 * Can the current user see leader-only details (e.g. location notes)?
 *
 * @return bool
 */
function trp_can_view() {
	// return current_user_can( trp_admin_capability() ) || current_user_can( TRP_VIEW_CAP ); (permissions by position, 1.24.0)
	return current_user_can( trp_admin_capability() ) || current_user_can( TRP_VIEW_CAP ) || trp_can( 'events', 'view' );
}

/* ----- Data ----- */

function trp_locations_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_locations';
}

/**
 * Create or update the locations table (called from trp_create_tables()).
 *
 * @param string $charset Charset/collation clause.
 */
function trp_create_location_tables( $charset ) {
	dbDelta(
		'CREATE TABLE ' . trp_locations_table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  city_state varchar(100) DEFAULT NULL,
  address varchar(200) DEFAULT NULL,
  map_url varchar(255) DEFAULT NULL,
  coords varchar(255) DEFAULT NULL,
  website varchar(255) DEFAULT NULL,
  photo_id bigint(20) unsigned DEFAULT NULL,
  activities varchar(250) DEFAULT NULL,
  directions text DEFAULT NULL,
  leader_notes text DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY name (name)
) {$charset};"
	);
}

/**
 * All locations, by ID (cached for the request).
 *
 * @param bool $reload Read them again (after a change).
 * @return array[]
 */
function trp_locations( $reload = false ) {
	static $all = null;
	if ( null === $all || $reload ) {
		global $wpdb;
		$all = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . trp_locations_table() . ' ORDER BY name', ARRAY_A ) as $l ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$all[ (int) $l['id'] ] = $l;
		}
	}
	return $all;
}

/**
 * Locations for a dropdown.
 *
 * @return string[] id => "Name (City, ST)"
 */
function trp_location_options() {
	$out = array();
	foreach ( trp_locations() as $id => $l ) {
		$out[ $id ] = $l['name'] . ( $l['city_state'] ? ' (' . $l['city_state'] . ')' : '' );
	}
	return $out;
}

/**
 * An event with its location filled in: blank location, city_state, photo_id
 * and activities come from the location; adds loc_* fields (name, address,
 * map_url, website, directions, leader_notes).
 *
 * @param array $e Event row.
 * @return array
 */
function trp_event_with_location( $e ) {
	$all = trp_locations();
	$l   = ! empty( $e['location_id'] ) && isset( $all[ (int) $e['location_id'] ] ) ? $all[ (int) $e['location_id'] ] : null;
	foreach ( array( 'name', 'address', 'map_url', 'coords', 'website', 'directions', 'leader_notes' ) as $k ) {
		$e[ 'loc_' . $k ] = $l ? (string) $l[ $k ] : '';
	}
	if ( $l ) {
		$fill = array(
			'location'   => 'name',
			'city_state' => 'city_state',
			'photo_id'   => 'photo_id',
			'activities' => 'activities',
		);
		foreach ( $fill as $ek => $lk ) {
			if ( empty( $e[ $ek ] ) && ! empty( $l[ $lk ] ) ) {
				$e[ $ek ] = $l[ $lk ];
			}
		}
	}
	return $e;
}

/**
 * Map link for a location: its own, else a Google Maps search for the address or name.
 *
 * @param array $e Event from trp_event_with_location().
 * @return string
 */
function trp_event_map_url( $e ) {
	if ( '' !== trim( $e['loc_map_url'] ) ) {
		return $e['loc_map_url'];
	}
	$q = trim( '' !== trim( $e['loc_address'] ) ? $e['loc_address'] : trim( $e['location'] . ' ' . $e['city_state'] ) );
	return '' === $q ? '' : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $q );
}
