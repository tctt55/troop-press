<?php
/**
 * Registrations (0.4.36): one row per person once their order is paid.
 *
 *   trp_reg_people  Who registered for an event: the name as typed, scout or
 *                   adult, registrant type and add-ons, the WooCommerce order
 *                   line it came from, and the roster person it is matched to.
 *                   Guests (not picked from a family) also give an email and
 *                   age. Prices and payment stay on the order.
 *
 * Matching to the roster: picked on a family link ('family'), or found by
 * name ('auto': one active person with that first or goes-by name and last
 * name), or chosen by a leader ('manual'), or marked as not on the roster
 * ('guest'). Unmatched rows are listed for a leader.
 *
 * A matched, active registration puts the person on the event's attendance
 * as Registered (source 'online'), so check-in and the attendance sheet see
 * them. Cancelling takes that row away again, unless it has moved on
 * (present, day only, no show) or was entered another way.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @return string */
function trp_reg_people_table() {
	global $wpdb;
	return $wpdb->prefix . 'trp_reg_people';
}

/**
 * Create or update the table (from trp_create_reg_tables()).
 *
 * @param string $charset Charset/collation clause.
 */
function trp_create_reg_people_table( $charset ) {
	$t = trp_reg_people_table();
	dbDelta(
		"CREATE TABLE {$t} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  order_id bigint(20) unsigned NOT NULL,
  order_item_id bigint(20) unsigned NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'registered',
  who varchar(10) NOT NULL DEFAULT 'youth',
  first_name varchar(100) NOT NULL,
  last_name varchar(100) NOT NULL,
  type_id bigint(20) unsigned DEFAULT NULL,
  addon_ids varchar(255) DEFAULT NULL,
  roster_id bigint(20) unsigned DEFAULT NULL,
  match_method varchar(10) DEFAULT NULL,
  guest_email varchar(100) DEFAULT NULL,
  guest_age tinyint(3) unsigned DEFAULT NULL,
  submit_id bigint(20) unsigned DEFAULT NULL,
  created_at datetime DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  cancelled_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY order_item_id (order_item_id),
  KEY event_status (event_id,status),
  KEY roster_id (roster_id),
  KEY order_id (order_id)
) {$charset};"
	);
}

/**
 * How a registration was matched.
 *
 * @return array key => label
 */
function trp_reg_match_methods() {
	return array(
		'family' => __( 'Family link', 'troop_press' ),
		'auto'   => __( 'Matched by name', 'troop_press' ),
		'manual' => __( 'Matched by a leader', 'troop_press' ),
		'guest'  => __( 'Guest (not on the roster)', 'troop_press' ),
	);
}

/* ----- From orders ----- */

/**
 * Record an order's registrations (paid), or bring cancelled ones back.
 *
 * @param WC_Order|int $order Order.
 */
function trp_reg_record_order( $order ) {
	global $wpdb;
	$order = is_object( $order ) ? $order : wc_get_order( $order );
	if ( ! $order ) {
		return;
	}
	$t   = trp_reg_people_table();
	$now = current_time( 'mysql' );
	foreach ( $order->get_items() as $item_id => $item ) {
		$r = $item->get_meta( '_trp_reg', true );
		if ( ! is_array( $r ) || empty( $r['event_id'] ) ) {
			continue;
		}
		$have = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, roster_id FROM {$t} WHERE order_item_id = %d", $item_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $have ) {
			if ( 'registered' !== $have['status'] ) {
				$wpdb->update( $t, array( 'status' => 'registered', 'cancelled_at' => null, 'updated_at' => $now ), array( 'id' => (int) $have['id'] ) );
				trp_reg_attendance_sync( (int) $r['event_id'], (int) $have['roster_id'] );
			}
			continue;
		}
		$row = array(
			'event_id'      => (int) $r['event_id'],
			'order_id'      => (int) $order->get_id(),
			'order_item_id' => (int) $item_id,
			'status'        => 'registered',
			'who'           => 'adult' === ( $r['who'] ?? '' ) ? 'adult' : 'youth',
			'first_name'    => mb_substr( (string) ( $r['first'] ?? '' ), 0, 100 ),
			'last_name'     => mb_substr( (string) ( $r['last'] ?? '' ), 0, 100 ),
			'type_id'       => (int) ( $r['type_id'] ?? 0 ),
			'addon_ids'     => implode( ',', array_map( 'intval', (array) ( $r['addon_ids'] ?? array() ) ) ),
			'roster_id'     => null,
			'match_method'  => null,
			'guest_email'   => ! empty( $r['email'] ) ? mb_substr( (string) $r['email'], 0, 100 ) : null,
			'guest_age'     => ! empty( $r['age'] ) ? (int) $r['age'] : null,
			'submit_id'     => ! empty( $r['submit_id'] ) ? (int) $r['submit_id'] : null,
			'created_at'    => $now,
			'updated_at'    => $now,
		);
		if ( ! empty( $r['roster_id'] ) ) {
			$row['roster_id']    = (int) $r['roster_id'];
			$row['match_method'] = 'family';
		} else {
			$found = trp_reg_find_roster( $row['first_name'], $row['last_name'], $row['who'], $row['event_id'] );
			if ( $found ) {
				$row['roster_id']    = $found;
				$row['match_method'] = 'auto';
			}
		}
		if ( $wpdb->insert( $t, $row ) && $row['roster_id'] ) {
			trp_reg_attendance_sync( $row['event_id'], $row['roster_id'] );
		}
	}
}

/**
 * Cancel an order's registrations (order cancelled, refunded, failed, deleted).
 *
 * @param int $order_id Order.
 */
function trp_reg_cancel_order( $order_id ) {
	global $wpdb;
	$t    = trp_reg_people_table();
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, event_id, roster_id FROM {$t} WHERE order_id = %d AND status = 'registered'", $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$now  = current_time( 'mysql' );
	foreach ( $rows as $row ) {
		$wpdb->update( $t, array( 'status' => 'cancelled', 'cancelled_at' => $now, 'updated_at' => $now ), array( 'id' => (int) $row['id'] ) );
		trp_reg_attendance_sync( (int) $row['event_id'], (int) $row['roster_id'] );
	}
}

/**
 * Order status changes: paid statuses record, ending ones cancel.
 *
 * @param int      $order_id Order.
 * @param string   $from     Old status.
 * @param string   $to       New status.
 * @param WC_Order $order    Order.
 */
function trp_reg_on_order_status( $order_id, $from, $to, $order = null ) {
	$paid = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' );
	if ( in_array( $to, $paid, true ) ) {
		trp_reg_record_order( $order ? $order : $order_id );
	} elseif ( in_array( $to, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
		trp_reg_cancel_order( (int) $order_id );
	}
}
add_action( 'woocommerce_order_status_changed', 'trp_reg_on_order_status', 10, 4 );

/**
 * @param int $order_id Order trashed or deleted.
 */
function trp_reg_on_order_gone( $order_id ) {
	trp_reg_cancel_order( (int) $order_id );
}
add_action( 'woocommerce_trash_order', 'trp_reg_on_order_gone' );
add_action( 'woocommerce_delete_order', 'trp_reg_on_order_gone' );

/* ----- Matching ----- */

/**
 * The one active roster person with this name (first or goes-by name, and
 * last name; scouts among youth, adults among the rest), not already
 * registered for the event. 0 if none or more than one.
 *
 * @param string $first    First name.
 * @param string $last     Last name.
 * @param string $who      youth|adult.
 * @param int    $event_id Event.
 * @return int
 */
function trp_reg_find_roster( $first, $last, $who, $event_id ) {
	global $wpdb;
	$first = strtolower( trim( $first ) );
	$last  = strtolower( trim( $last ) );
	if ( '' === $first || '' === $last ) {
		return 0;
	}
	$type = 'youth' === $who ? "member_type = 'youth'" : "member_type <> 'youth'";
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_roster WHERE status = 'active' AND {$type} AND LOWER(TRIM(last_name)) = %s AND ( LOWER(TRIM(first_name)) = %s OR LOWER(TRIM(goes_by)) = %s )", $last, $first, $first ) );
	if ( 1 !== count( $ids ) ) {
		return 0;
	}
	$id = (int) $ids[0];
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$taken = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . trp_reg_people_table() . " WHERE event_id = %d AND roster_id = %d AND status = 'registered'", $event_id, $id ) );
	return $taken ? 0 : $id;
}

/**
 * Set or change a registration's match (a leader's choice).
 *
 * @param int    $id        Registration.
 * @param int    $roster_id Roster person (0 = none).
 * @param string $method    manual|guest|'' (not matched).
 * @return true|WP_Error
 */
function trp_reg_set_match( $id, $roster_id, $method ) {
	global $wpdb;
	$t   = trp_reg_people_table();
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $row ) {
		return new WP_Error( 'reg', __( 'Registration not found.', 'troop_press' ) );
	}
	$roster_id = (int) $roster_id;
	if ( $roster_id ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trp_roster WHERE id = %d", $roster_id ) ) ) {
			return new WP_Error( 'roster', __( 'That person is not on the roster.', 'troop_press' ) );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$dupe = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE event_id = %d AND roster_id = %d AND status = 'registered' AND id <> %d", $row['event_id'], $roster_id, $id ) );
		if ( $dupe && 'registered' === $row['status'] ) {
			return new WP_Error( 'dupe', __( 'That person already has a registration for this event.', 'troop_press' ) );
		}
		$method = 'manual';
	} else {
		$method = 'guest' === $method ? 'guest' : null;
	}
	if ( (int) $row['roster_id'] === $roster_id && (string) $row['match_method'] === (string) $method ) {
		return true;
	}
	$wpdb->update(
		$t,
		array(
			'roster_id'    => $roster_id ? $roster_id : null,
			'match_method' => $method,
			'updated_at'   => current_time( 'mysql' ),
		),
		array( 'id' => (int) $id )
	);
	trp_reg_attendance_sync( (int) $row['event_id'], (int) $row['roster_id'] );
	trp_reg_attendance_sync( (int) $row['event_id'], $roster_id );
	return true;
}

/**
 * Keep the attendance sheet in step with a person's registration: Registered
 * while they have one, gone when they do not (only rows put there by online
 * registration and still Registered).
 *
 * @param int $event_id  Event.
 * @param int $roster_id Person (0 does nothing).
 */
function trp_reg_attendance_sync( $event_id, $roster_id ) {
	global $wpdb;
	if ( ! $roster_id ) {
		return;
	}
	$att = trp_ev_table( 'attendance' );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$active = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . trp_reg_people_table() . " WHERE event_id = %d AND roster_id = %d AND status = 'registered'", $event_id, $roster_id ) );
	$have   = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, source FROM {$att} WHERE event_id = %d AND roster_id = %d", $event_id, $roster_id ), ARRAY_A );
	// phpcs:enable
	$now = current_time( 'mysql' );
	if ( $active && ! $have ) {
		$wpdb->insert(
			$att,
			array(
				'event_id'        => (int) $event_id,
				'roster_id'       => (int) $roster_id,
				'status'          => 'registered',
				'source'          => 'online',
				'updated_by_name' => __( 'Online registration', 'troop_press' ),
				'created_at'      => $now,
				'updated_at'      => $now,
			)
		);
	} elseif ( ! $active && $have && 'online' === $have['source'] && 'registered' === $have['status'] ) {
		$wpdb->delete( $att, array( 'id' => (int) $have['id'] ) );
	}
}

/* ----- Reading ----- */

/**
 * An event's registrations, with the roster name of matched ones.
 *
 * @param int  $event_id  Event.
 * @param bool $cancelled Include cancelled ones.
 * @return array[]
 */
function trp_reg_people( $event_id, $cancelled = false ) {
	global $wpdb;
	$t = trp_reg_people_table();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return (array) $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.*, r.first_name AS r_first, r.last_name AS r_last, r.goes_by AS r_goes_by
			FROM {$t} p LEFT JOIN {$wpdb->prefix}trp_roster r ON r.id = p.roster_id
			WHERE p.event_id = %d" . ( $cancelled ? '' : " AND p.status = 'registered'" ) . '
			ORDER BY p.status = \'cancelled\', p.who = \'adult\', p.last_name, p.first_name, p.id',
			$event_id
		),
		ARRAY_A
	);
}

/**
 * How many are registered.
 *
 * @param int $event_id Event.
 * @return int
 */
function trp_reg_count( $event_id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . trp_reg_people_table() . " WHERE event_id = %d AND status = 'registered'", $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Event deleted: its registrations go too (the orders stay in WooCommerce).
 *
 * @param int $event_id Event.
 */
function trp_reg_people_on_event_delete( $event_id ) {
	global $wpdb;
	$wpdb->delete( trp_reg_people_table(), array( 'event_id' => (int) $event_id ) );
}
add_action( 'trp_event_deleted', 'trp_reg_people_on_event_delete' );
