<?php
/**
 * Event registration (0.4.32, phase 1): each event's registration settings.
 * Families will register through one master WS Form and pay through
 * WooCommerce; TroopPress keeps what each event offers and (later) each
 * registration's place, capacity and waitlist.
 *
 *   trp_reg_events   One row per event that takes registrations: open and
 *                    close times, the cancellation deadline, overall
 *                    capacity, which form sections show, arrival choices
 *                    and (phase 2) its WooCommerce product.
 *   trp_reg_options  What people choose and pay for, as on Doubleknot:
 *                    registrant types (Bus Rider, Non Bus Rider, Adult Bus
 *                    Captain; one per person, each with its own price,
 *                    who may pick it, places and waitlist size) and
 *                    optional add-ons on top.
 *
 * Times are the site's local time.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param string $name events|options.
 * @return string
 */
function trp_reg_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . ( 'options' === $name ? 'trp_reg_options' : 'trp_reg_events' );
}

/**
 * Create or update the tables (called from trp_create_tables()).
 *
 * @param string $charset Charset/collation clause.
 */
function trp_create_reg_tables( $charset ) {
	$events  = trp_reg_table( 'events' );
	$options = trp_reg_table( 'options' );
	dbDelta(
		"CREATE TABLE {$events} (
  event_id bigint(20) unsigned NOT NULL,
  enabled tinyint(1) NOT NULL DEFAULT 0,
  opens_at datetime DEFAULT NULL,
  closes_at datetime DEFAULT NULL,
  cancel_by datetime DEFAULT NULL,
  full_refund_by datetime DEFAULT NULL,
  grub tinyint(1) DEFAULT NULL,
  capacity int(10) unsigned DEFAULT NULL,
  sections varchar(255) DEFAULT NULL,
  arrival_choices text DEFAULT NULL,
  product_id bigint(20) unsigned DEFAULT NULL,
  updated_by bigint(20) unsigned DEFAULT NULL,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (event_id)
) {$charset};"
	);
	dbDelta(
		"CREATE TABLE {$options} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  kind varchar(20) NOT NULL DEFAULT 'type',
  label varchar(100) NOT NULL,
  description text DEFAULT NULL,
  who varchar(10) NOT NULL DEFAULT 'any',
  price decimal(8,2) NOT NULL DEFAULT 0,
  capacity int(10) unsigned DEFAULT NULL,
  waitlist_max int(10) unsigned DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY event_id (event_id)
) {$charset};"
	);
	trp_create_reg_people_table( $charset ); // includes/registration-people.php (1.36.0).
}

/** Registrations permission area (view = see registrations, edit = set up events and manage them). */
function trp_reg_register_access_area() {
	trp_register_access_area( 'registrations', __( 'Registrations', 'troop_press' ), __( 'Event registration settings, registrations, waitlists (includes medical answers)', 'troop_press' ), 65 );
}
add_action( 'init', 'trp_reg_register_access_area', 1 );

/* ----- What an event can offer ----- */

/**
 * Sections of the master form an event can show.
 *
 * @return array key => label
 */
function trp_reg_sections() {
	return apply_filters(
		'trp_reg_sections',
		array(
			'travel'       => __( 'Travel to and from (drivers)', 'troop_press' ),
			'arrival'      => __( 'Arrival time', 'troop_press' ),
			// 'goats_meals'  => __( 'Eating with the Goats (adults, Eagles)', 'troop_press' ), // Now an add-on with a price (0.4.32).
			'dietary'      => __( 'Dietary needs', 'troop_press' ),
			'medical'      => __( 'Medical, medications and allergies', 'troop_press' ),
			'adult_reg'    => __( 'Adult registration and Safeguarding Youth Training', 'troop_press' ),
			'conduct'      => __( 'Code of Camping Conduct', 'troop_press' ),
			'cancellation' => __( 'Cancellation policy', 'troop_press' ),
		)
	);
}

/**
 * Kinds of option.
 *
 * @return array key => label
 */
function trp_reg_option_kinds() {
	return array(
		'type'  => __( 'Registrant type', 'troop_press' ),
		'addon' => __( 'Add-on', 'troop_press' ),
	);
}

/**
 * Who may pick an option.
 *
 * @return array key => label
 */
function trp_reg_option_who() {
	return array(
		'any'   => __( 'Anyone', 'troop_press' ),
		'youth' => __( 'Scouts', 'troop_press' ),
		'adult' => __( 'Adults', 'troop_press' ),
	);
}

/**
 * The usual registrant types, offered on an event with none yet (from the
 * Doubleknot campout form: grub fees). Copying an event brings its own.
 *
 * @return array[] kind, label, price
 */
function trp_reg_default_options() {
	// Before 0.4.38 (grub fees as types; grub is now charged from Settings):
	// array( 'kind' => 'type', 'label' => __( 'Patrol Camping', 'troop_press' ), 'price' => 20 ),
	// array( 'kind' => 'type', 'label' => __( 'Goats', 'troop_press' ), 'price' => 25 ),
	// Now: the saved registrant types (Settings > Registration); add-ons are added from the list on the event.
	$types = array_values(
		array_filter(
			trp_reg_saved_options(),
			function ( $o ) {
				return 'type' === $o['kind'];
			}
		)
	);
	return apply_filters( 'trp_reg_default_options', $types );
}

/**
 * Registrant types and add-ons saved for reuse (Settings > Registration, 0.4.38).
 *
 * @return array[] kind, label, description, who, price
 */
function trp_reg_saved_options() {
	$out = array();
	foreach ( (array) trp_get_setting( 'reg_saved_options' ) as $o ) {
		if ( is_array( $o ) && ! empty( $o['label'] ) ) {
			$out[] = array(
				'kind'        => 'addon' === ( $o['kind'] ?? '' ) ? 'addon' : 'type',
				'label'       => (string) $o['label'],
				'description' => (string) ( $o['description'] ?? '' ),
				'who'         => isset( trp_reg_option_who()[ $o['who'] ?? '' ] ) ? $o['who'] : 'any',
				'price'       => (float) ( $o['price'] ?? 0 ),
			);
		}
	}
	return $out;
}

/**
 * A date some days before the event at a time: the given weekday before it
 * (the week before when the event starts on that day).
 *
 * @param string $start   Event start date, Y-m-d.
 * @param int    $weekday ISO weekday, 1 = Monday ... 7 = Sunday.
 * @param string $time    H:i:s.
 * @return string Y-m-d H:i:s, or ''.
 */
function trp_reg_weekday_before( $start, $weekday, $time ) {
	$ts = strtotime( $start . ' 00:00:00' );
	if ( ! $ts ) {
		return '';
	}
	$back = ( (int) gmdate( 'N', $ts ) - $weekday + 7 ) % 7;
	$back = $back ? $back : 7;
	return gmdate( 'Y-m-d', $ts - $back * DAY_IN_SECONDS ) . ' ' . $time;
}

/**
 * No refunds after this, by default: the Thursday before the event, 9:00 am
 * (the troop's policy; 5 pm before 0.4.38).
 *
 * @param string $start Event start date, Y-m-d.
 * @return string Y-m-d H:i:s.
 */
function trp_reg_default_cancel_by( $start ) {
	// $back = ( (int) gmdate( 'N', $ts ) - 4 + 7 ) % 7; ... . ' 17:00:00' (before 0.4.38)
	return trp_reg_weekday_before( $start, 4, '09:00:00' );
}

/**
 * Full refund (all costs) until this, by default: the Tuesday before the
 * event, 9:00 pm (0.4.38).
 *
 * @param string $start Event start date, Y-m-d.
 * @return string Y-m-d H:i:s.
 */
function trp_reg_default_full_refund_by( $start ) {
	return trp_reg_weekday_before( $start, 2, '21:00:00' );
}

/* ----- Grub (0.4.38) ----- */

/**
 * Bringing their own food: key => label. Only asked when someone ticks a
 * dietary restriction.
 *
 * @return array
 */
function trp_reg_own_food_choices() {
	return array(
		'all'         => __( 'All of their food', 'troop_press' ),
		'some'        => __( 'Some of their food', 'troop_press' ),
		'coordinated' => __( 'I have coordinated with the grubmaster and will have sufficient food', 'troop_press' ),
	);
}

/**
 * The grub prices from Settings > Registration.
 *
 * @return array scout, adult, some, all (the last two are subtracted).
 */
function trp_reg_grub_prices() {
	return array(
		'scout' => round( (float) trp_get_setting( 'reg_grub_scout' ), 2 ),
		'adult' => round( (float) trp_get_setting( 'reg_grub_adult' ), 2 ),
		'some'  => round( (float) trp_get_setting( 'reg_grub_some' ), 2 ),
		'all'   => round( (float) trp_get_setting( 'reg_grub_all' ), 2 ),
	);
}

/**
 * Does this event charge grub? (Events saved before 0.4.38 have no answer: no.)
 *
 * @param array $reg Settings.
 * @return bool
 */
function trp_reg_charges_grub( $reg ) {
	return ! empty( $reg['grub'] );
}

/**
 * Grub charged for one person.
 *
 * @param array  $reg      Settings.
 * @param string $who      youth|adult.
 * @param string $own_food ''|all|some|coordinated.
 * @return float
 */
function trp_reg_grub_for( $reg, $who, $own_food = '' ) {
	if ( ! trp_reg_charges_grub( $reg ) ) {
		return 0.0;
	}
	$p    = trp_reg_grub_prices();
	$grub = 'adult' === $who ? $p['adult'] : $p['scout'];
	if ( 'all' === $own_food || 'some' === $own_food ) {
		$grub -= $p[ $own_food ];
	}
	return round( max( 0, $grub ), 2 );
}

/**
 * The dietary choices (Settings > Registration), one per line. The first,
 * "None", means no restriction.
 *
 * @return string[]
 */
function trp_reg_dietary_choices() {
	$list = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) trp_get_setting( 'reg_dietary_choices' ) ) ), 'strlen' ) );
	return $list ? $list : array( 'None' );
}

/**
 * Is this dietary choice a restriction (not "None")?
 *
 * @param string $choice Label.
 * @return bool
 */
function trp_reg_is_restriction( $choice ) {
	return '' !== trim( (string) $choice ) && ! preg_match( '/^\s*none\b/i', (string) $choice );
}

/**
 * Policy text from Settings with an event's fill-ins: {event},
 * {full_refund_by}, {cancel_by}.
 *
 * @param string $key Setting (reg_conduct, reg_cancel_policy, reg_med_policy).
 * @param array  $reg Settings of the event.
 * @return string HTML.
 */
function trp_reg_policy_html( $key, $reg = array() ) {
	$fmt   = function ( $dt ) {
		return $dt ? date_i18n( 'l, F j, g:i a', strtotime( $dt ) ) : __( '(not set)', 'troop_press' );
	};
	$event = ! empty( $reg['event_id'] ) ? trp_event_get( (int) $reg['event_id'] ) : null;
	return strtr(
		wp_kses_post( (string) trp_get_setting( $key ) ),
		array(
			'{event}'          => $event ? esc_html( $event['title'] ) : '',
			'{full_refund_by}' => esc_html( $fmt( $reg['full_refund_by'] ?? '' ) ),
			'{cancel_by}'      => esc_html( $fmt( $reg['cancel_by'] ?? '' ) ),
		)
	);
}

/**
 * An event's registration settings, with defaults when none are saved.
 *
 * @param int $event_id Event.
 * @return array Row; 'saved' = false when nothing is stored yet.
 */
function trp_reg_get( $event_id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . trp_reg_table( 'events' ) . ' WHERE event_id = %d', $event_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $row ) {
		$row['saved']    = true;
		$row['sections'] = array_values( array_intersect( trp_csv_list( $row['sections'] ), array_keys( trp_reg_sections() ) ) );
		return $row;
	}
	$event = trp_event_get( $event_id );
	return array(
		'saved'           => false,
		'event_id'        => (int) $event_id,
		'enabled'         => 0,
		'opens_at'        => null,
		'closes_at'       => null,
		'cancel_by'       => $event ? trp_reg_default_cancel_by( $event['start_date'] ) : null,
		'full_refund_by'  => $event ? trp_reg_default_full_refund_by( $event['start_date'] ) : null,
		'grub'            => 1,
		'capacity'        => null,
		'sections'        => array_keys( trp_reg_sections() ),
		'arrival_choices' => '',
		'product_id'      => null,
	);
}

/**
 * An event's options, in order.
 *
 * @param int $event_id Event.
 * @return array[]
 */
function trp_reg_options( $event_id ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . trp_reg_table( 'options' ) . ' WHERE event_id = %d ORDER BY kind = %s DESC, sort_order, id', $event_id, 'type' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Arrival choices, one per line.
 *
 * @param array $reg Settings.
 * @return string[]
 */
function trp_reg_arrival_choices( $reg ) {
	return array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) $reg['arrival_choices'] ) ), 'strlen' ) );
}

/**
 * Is registration open now?
 *
 * @param array       $reg Settings.
 * @param string|null $now Local Y-m-d H:i:s (default now).
 * @return bool
 */
function trp_reg_is_open( $reg, $now = null ) {
	$now = $now ? $now : current_time( 'mysql' );
	if ( empty( $reg['enabled'] ) ) {
		return false;
	}
	if ( ! empty( $reg['opens_at'] ) && $now < $reg['opens_at'] ) {
		return false;
	}
	if ( ! empty( $reg['closes_at'] ) && $now >= $reg['closes_at'] ) {
		return false;
	}
	return true;
}

/**
 * Where registration stands, in words ("Open until Wed, Oct 7, 9:00 pm").
 *
 * @param array $reg Settings.
 * @return string
 */
function trp_reg_status_text( $reg ) {
	$fmt = function ( $dt ) {
		return date_i18n( 'D, M j, g:i a', strtotime( $dt ) );
	};
	if ( empty( $reg['saved'] ) ) {
		return __( 'Not set up', 'troop_press' );
	}
	if ( empty( $reg['enabled'] ) ) {
		return __( 'Off', 'troop_press' );
	}
	$now = current_time( 'mysql' );
	if ( ! empty( $reg['opens_at'] ) && $now < $reg['opens_at'] ) {
		/* translators: %s: date and time */
		return sprintf( __( 'Opens %s', 'troop_press' ), $fmt( $reg['opens_at'] ) );
	}
	if ( ! empty( $reg['closes_at'] ) && $now >= $reg['closes_at'] ) {
		/* translators: %s: date and time */
		return sprintf( __( 'Closed %s', 'troop_press' ), $fmt( $reg['closes_at'] ) );
	}
	/* translators: %s: date and time */
	return ! empty( $reg['closes_at'] ) ? sprintf( __( 'Open until %s', 'troop_press' ), $fmt( $reg['closes_at'] ) ) : __( 'Open', 'troop_press' );
}

/* ----- Saving ----- */

/**
 * Save an event's settings and options.
 *
 * @param int   $event_id Event.
 * @param array $data     enabled, opens_at, closes_at, cancel_by (Y-m-d H:i:s or ''), capacity, sections[], arrival_choices.
 * @param array $options  Rows: id (0 = new), kind, label, who, price, capacity, waitlist_max, remove. A row with no label is skipped (or removed).
 * @return true|WP_Error
 */
function trp_reg_save( $event_id, $data, $options ) {
	global $wpdb;
	if ( ! trp_event_get( $event_id ) ) {
		return new WP_Error( 'event', __( 'Event not found.', 'troop_press' ) );
	}
	$dt = function ( $v ) {
		$v = trim( (string) $v );
		return '' !== $v && strtotime( $v ) ? gmdate( 'Y-m-d H:i:s', strtotime( $v ) ) : null;
	};
	$row = array(
		'event_id'        => (int) $event_id,
		'enabled'         => empty( $data['enabled'] ) ? 0 : 1,
		'opens_at'        => $dt( $data['opens_at'] ?? '' ),
		'closes_at'       => $dt( $data['closes_at'] ?? '' ),
		'cancel_by'       => $dt( $data['cancel_by'] ?? '' ),
		'full_refund_by'  => $dt( $data['full_refund_by'] ?? '' ),
		'grub'            => empty( $data['grub'] ) ? 0 : 1,
		'capacity'        => isset( $data['capacity'] ) && '' !== trim( (string) $data['capacity'] ) ? absint( $data['capacity'] ) : null,
		'sections'        => implode( ',', array_intersect( (array) ( $data['sections'] ?? array() ), array_keys( trp_reg_sections() ) ) ),
		'arrival_choices' => implode( "\n", array_slice( array_map( 'sanitize_text_field', array_filter( array_map( 'trim', preg_split( '/\R/', (string) ( $data['arrival_choices'] ?? '' ) ) ), 'strlen' ) ), 0, 20 ) ),
		'updated_by'      => get_current_user_id(),
		'updated_at'      => current_time( 'mysql', true ),
	);
	if ( $row['opens_at'] && $row['closes_at'] && $row['closes_at'] <= $row['opens_at'] ) {
		return new WP_Error( 'dates', __( 'Registration has to close after it opens.', 'troop_press' ) );
	}
	if ( $row['full_refund_by'] && $row['cancel_by'] && $row['full_refund_by'] > $row['cancel_by'] ) {
		return new WP_Error( 'refund', __( 'The full refund deadline has to come before the last day for any refund.', 'troop_press' ) );
	}
	$have = trp_reg_get( $event_id );
	if ( $have['saved'] ) {
		$wpdb->update( trp_reg_table( 'events' ), $row, array( 'event_id' => (int) $event_id ) );
	} else {
		$wpdb->insert( trp_reg_table( 'events' ), $row );
	}

	$table = trp_reg_table( 'options' );
	$mine  = array_map( 'intval', wp_list_pluck( trp_reg_options( $event_id ), 'id' ) );
	$kinds = trp_reg_option_kinds();
	$whos  = trp_reg_option_who();
	$num   = function ( $v ) {
		return isset( $v ) && '' !== trim( (string) $v ) ? absint( $v ) : null;
	};
	$order = 0;
	foreach ( (array) $options as $o ) {
		$id    = isset( $o['id'] ) ? (int) $o['id'] : 0;
		$label = isset( $o['label'] ) ? mb_substr( sanitize_text_field( $o['label'] ), 0, 100 ) : '';
		if ( $id && ! in_array( $id, $mine, true ) ) {
			continue; // Not this event's.
		}
		if ( ! empty( $o['remove'] ) || '' === $label ) {
			if ( $id ) {
				$wpdb->delete( $table, array( 'id' => $id ) );
			}
			continue;
		}
		$rec = array(
			'event_id'   => (int) $event_id,
			'kind'         => isset( $o['kind'], $kinds[ $o['kind'] ] ) ? $o['kind'] : 'type',
			'label'        => $label,
			'description'  => isset( $o['description'] ) && '' !== trim( (string) $o['description'] ) ? mb_substr( wp_kses_post( $o['description'] ), 0, 2000 ) : null, // HTML, shown above the choices (0.4.39; 255 characters of text before).
			'who'          => isset( $o['who'], $whos[ $o['who'] ] ) ? $o['who'] : 'any',
			'price'        => round( max( 0, (float) preg_replace( '/[^0-9.\-]/', '', (string) ( $o['price'] ?? '0' ) ) ), 2 ),
			'capacity'     => $num( $o['capacity'] ?? null ),
			'waitlist_max' => $num( $o['waitlist_max'] ?? null ),
			'sort_order'   => ++$order,
		);
		if ( $id ) {
			$wpdb->update( $table, $rec, array( 'id' => $id ) );
		} else {
			$wpdb->insert( $table, $rec );
		}
	}
	return true;
}

/* ----- With the event ----- */

/**
 * A copied event gets the same settings and options, its times moved by the
 * same number of days as the event, closed until turned on, and no product.
 *
 * @param int $new_id  New event.
 * @param int $from_id Copied from.
 */
function trp_reg_on_event_copy( $new_id, $from_id ) {
	global $wpdb;
	$from = trp_reg_get( $from_id );
	if ( ! $from['saved'] ) {
		return;
	}
	$old_ev = trp_event_get( $from_id );
	$new_ev = trp_event_get( $new_id );
	$shift  = $old_ev && $new_ev ? (int) round( ( strtotime( $new_ev['start_date'] ) - strtotime( $old_ev['start_date'] ) ) / DAY_IN_SECONDS ) : 0;
	$move   = function ( $dt ) use ( $shift ) {
		return $dt ? gmdate( 'Y-m-d H:i:s', strtotime( $dt ) + $shift * DAY_IN_SECONDS ) : '';
	};
	$opts = array();
	foreach ( trp_reg_options( $from_id ) as $o ) {
		$o['id'] = 0;
		$opts[]  = $o;
	}
	trp_reg_save(
		$new_id,
		array(
			'enabled'         => 0,
			'opens_at'        => $move( $from['opens_at'] ),
			'closes_at'       => $move( $from['closes_at'] ),
			'cancel_by'       => $new_ev ? trp_reg_default_cancel_by( $new_ev['start_date'] ) : '',
			'full_refund_by'  => $new_ev ? trp_reg_default_full_refund_by( $new_ev['start_date'] ) : '',
			'grub'            => $from['grub'],
			'capacity'        => $from['capacity'],
			'sections'        => $from['sections'],
			'arrival_choices' => $from['arrival_choices'],
		),
		$opts
	);
}
add_action( 'trp_event_copied', 'trp_reg_on_event_copy', 10, 2 );

/**
 * Deleting an event deletes its registration settings.
 *
 * @param int $event_id Event.
 */
function trp_reg_on_event_delete( $event_id ) {
	global $wpdb;
	$wpdb->delete( trp_reg_table( 'events' ), array( 'event_id' => (int) $event_id ) );
	$wpdb->delete( trp_reg_table( 'options' ), array( 'event_id' => (int) $event_id ) );
}
add_action( 'trp_event_deleted', 'trp_reg_on_event_delete' );
