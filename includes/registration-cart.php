<?php
/**
 * Registrations in the WooCommerce cart (0.4.32).
 *
 * The WS Form WooCommerce add-on puts the master form's submission on the
 * cart item (wsf_submit). TroopPress then:
 *   - reads who is registering and for what, and checks it against the
 *     event (open, a registrant type for this event and for a scout/adult,
 *     not already in the cart),
 *   - keeps that on the cart item and the order line (trp_reg),
 *   - sets the price itself from the event's settings (whatever the browser
 *     sent), one person per line, quantity 1,
 *   - names the line "Event: First Last (Type)".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The master form's fields: marker => field id (from the published form;
 * ids do not change when TroopPress fills the form in).
 *
 * @return int[]
 */
function trp_reg_form_field_ids() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$cache = array();
	$fid   = trp_reg_form_id();
	if ( ! $fid || ! class_exists( 'WS_Form_Form' ) ) {
		return $cache;
	}
	try {
		$form     = new WS_Form_Form();
		$form->id = $fid;
		$object   = $form->db_read_published();
	} catch ( Exception $e ) {
		return $cache;
	}
	if ( is_object( $object ) ) {
		foreach ( trp_reg_form_fields( $object ) as $mark => $field ) {
			$cache[ $mark ] = (int) $field->id;
		}
	}
	return $cache;
}

/**
 * A submitted value.
 *
 * @param object $submit WS_Form_Submit.
 * @param string $mark   Field marker.
 * @param bool   $many   Return all values (checkboxes).
 * @return string|string[]
 */
function trp_reg_submit_value( $submit, $mark, $many = false ) {
	$ids = trp_reg_form_field_ids();
	$out = $many ? array() : '';
	if ( ! isset( $ids[ $mark ] ) || ! isset( $submit->meta ) ) {
		return $out;
	}
	$meta = (array) $submit->meta;
	$m    = $meta[ 'field_' . $ids[ $mark ] ] ?? null;
	$m    = is_object( $m ) ? (array) $m : $m;
	$v    = is_array( $m ) && array_key_exists( 'value', $m ) ? $m['value'] : null;
	$list = array_values( array_filter( array_map( 'strval', is_array( $v ) ? $v : ( null === $v ? array() : array( $v ) ) ), 'strlen' ) );
	return $many ? $list : (string) ( $list[0] ?? '' );
}

/**
 * Read and check a registration from the form submission.
 *
 * @param object $submit WS_Form_Submit.
 * @return array|WP_Error event_id, type_id, addon_ids, first, last, who (youth|adult), person.
 */
function trp_reg_from_submit( $submit ) {
	$event_id = absint( trp_reg_submit_value( $submit, 'trp-event' ) );
	$event    = $event_id ? trp_event_get( $event_id ) : null;
	if ( ! $event ) {
		return new WP_Error( 'event', __( 'Open the registration form from the event\'s registration link.', 'troop_press' ) );
	}
	$reg = trp_reg_get( $event_id );
	if ( ! trp_reg_is_open( $reg ) ) {
		/* translators: 1: event, 2: status */
		return new WP_Error( 'closed', sprintf( __( '%1$s: registration is not open (%2$s).', 'troop_press' ), $event['title'], trp_reg_status_text( $reg ) ) );
	}
	// Someone picked from a family link (checked against that family): their
	// name and scout/adult come from the roster (0.4.36).
	$roster_id = apply_filters( 'trp_reg_submit_person', 0, $submit, $event_id );
	if ( is_wp_error( $roster_id ) ) {
		return $roster_id;
	}
	$roster_id = (int) $roster_id;
	$person    = null;
	if ( $roster_id ) {
		global $wpdb;
		$person = $wpdb->get_row( $wpdb->prepare( "SELECT first_name, last_name, goes_by, member_type FROM {$wpdb->prefix}trp_roster WHERE id = %d", $roster_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $person ) {
			return new WP_Error( 'person', __( 'That person is not on the roster.', 'troop_press' ) );
		}
	}
	if ( $person ) {
		$first = ! empty( $person['goes_by'] ) ? $person['goes_by'] : $person['first_name'];
		$last  = $person['last_name'];
		$who   = 'youth' === $person['member_type'] ? 'youth' : 'adult';
		if ( function_exists( 'trp_reg_person_registered' ) && trp_reg_person_registered( $roster_id, $event_id ) ) {
			/* translators: %s: name */
			return new WP_Error( 'registered', sprintf( __( '%s is already registered for this event.', 'troop_press' ), $first . ' ' . $last ) );
		}
	} else {
		$first = trim( sanitize_text_field( trp_reg_submit_value( $submit, 'trp-first' ) ) );
		$last  = trim( sanitize_text_field( trp_reg_submit_value( $submit, 'trp-last' ) ) );
		if ( '' === $first || '' === $last ) {
			return new WP_Error( 'name', __( 'Enter a first and last name.', 'troop_press' ) );
		}
		$who_raw = strtolower( trp_reg_submit_value( $submit, 'trp-who' ) );
		$who     = 'adult' === $who_raw ? 'adult' : ( 'scout' === $who_raw ? 'youth' : '' );
		if ( '' === $who ) {
			return new WP_Error( 'who', __( 'Choose scout or adult.', 'troop_press' ) );
		}
	}
	$options = array();
	foreach ( trp_reg_options( $event_id ) as $o ) {
		$options[ (int) $o['id'] ] = $o;
	}
	$for     = function ( $o ) use ( $who ) {
		return 'any' === $o['who'] || $who === $o['who'];
	};
	$type_id = absint( trp_reg_submit_value( $submit, 'trp-type' ) );
	if ( ! isset( $options[ $type_id ] ) || 'type' !== $options[ $type_id ]['kind'] || ! $for( $options[ $type_id ] ) ) {
		return new WP_Error( 'type', __( 'Choose a registration option for this person.', 'troop_press' ) );
	}
	$addon_ids = array();
	foreach ( trp_reg_submit_value( $submit, 'trp-addons', true ) as $a ) {
		$a = absint( $a );
		if ( isset( $options[ $a ] ) && 'addon' === $options[ $a ]['kind'] && $for( $options[ $a ] ) ) {
			$addon_ids[] = $a;
		}
	}
	// A guest (not picked from a family) gives an email address and age (0.4.36).
	$email = '';
	$age   = null;
	if ( ! $roster_id && isset( trp_reg_form_field_ids()['trp-guest-email'] ) ) {
		$email = sanitize_email( trp_reg_submit_value( $submit, 'trp-guest-email' ) );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'email', __( 'Enter an email address.', 'troop_press' ) );
		}
		$age_raw = trim( trp_reg_submit_value( $submit, 'trp-guest-age' ) );
		$age     = ctype_digit( $age_raw ) ? (int) $age_raw : 0;
		if ( $age < 1 || $age > 120 ) {
			return new WP_Error( 'age', __( 'Enter their age.', 'troop_press' ) );
		}
	}
	// Bringing their own food (0.4.38): only with a dietary restriction ticked, on an event that charges grub.
	$own_food = '';
	if ( trp_reg_charges_grub( $reg ) ) {
		$restricted = array_filter( trp_reg_submit_value( $submit, 'trp-dietary', true ), 'trp_reg_is_restriction' );
		$asked      = sanitize_key( trp_reg_submit_value( $submit, 'trp-own-food' ) );
		if ( $restricted && isset( trp_reg_own_food_choices()[ $asked ] ) ) {
			$own_food = $asked;
		}
	}
	return array(
		'event_id'  => $event_id,
		'type_id'   => $type_id,
		'own_food'  => $own_food,
		'addon_ids' => array_values( array_unique( $addon_ids ) ),
		'first'     => $first,
		'last'      => $last,
		'who'       => $who,
		// 'person'    => sanitize_text_field( trp_reg_submit_value( $submit, 'trp-person' ) ), (0.4.36: roster_id, checked)
		'roster_id' => $roster_id,
		'email'     => $email,
		'age'       => $age,
		'family'    => $roster_id ? sanitize_key( trp_reg_submit_value( $submit, 'trp-family' ) ) : '', // For coming back to the family's link.
		'submit_id' => isset( $submit->id ) ? (int) $submit->id : 0,
	);
}

/**
 * Price of a registration now: its type plus add-ons, from the event's
 * settings, plus grub when the event charges it (0.4.38).
 *
 * @param array $r Registration (trp_reg).
 * @return float|null Null if the type is gone.
 */
function trp_reg_price( $r ) {
	$parts = trp_reg_price_parts( $r );
	return null === $parts ? null : round( $parts['base'] + $parts['addons'] + $parts['grub'], 2 );
}

/**
 * A registration's price in its parts (for refunds: food is not refunded
 * after the full-refund deadline).
 *
 * @param array $r Registration (trp_reg).
 * @return array|null base, addons, grub; null if the type is gone.
 */
function trp_reg_price_parts( $r ) {
	$opts = array();
	foreach ( trp_reg_options( (int) $r['event_id'] ) as $o ) {
		$opts[ (int) $o['id'] ] = (float) $o['price'];
	}
	if ( ! isset( $opts[ (int) $r['type_id'] ] ) ) {
		return null;
	}
	$addons = 0.0;
	foreach ( (array) $r['addon_ids'] as $a ) {
		$addons += $opts[ (int) $a ] ?? 0;
	}
	return array(
		'base'   => $opts[ (int) $r['type_id'] ],
		'addons' => round( $addons, 2 ),
		'grub'   => trp_reg_grub_for( trp_reg_get( (int) $r['event_id'] ), $r['who'] ?? 'youth', $r['own_food'] ?? '' ),
	);
}

/**
 * Same person, same event already in the cart?
 *
 * @param array $r Registration.
 * @return bool
 */
function trp_reg_in_cart( $r ) {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return false;
	}
	$key = strtolower( $r['first'] . ' ' . $r['last'] );
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( isset( $item['trp_reg'] ) && (int) $item['trp_reg']['event_id'] === (int) $r['event_id'] && strtolower( $item['trp_reg']['first'] . ' ' . $item['trp_reg']['last'] ) === $key ) {
			return true;
		}
		// The same roster person under another name (0.4.36).
		if ( isset( $item['trp_reg'] ) && ! empty( $r['roster_id'] ) && (int) $item['trp_reg']['event_id'] === (int) $r['event_id'] && (int) ( $item['trp_reg']['roster_id'] ?? 0 ) === (int) $r['roster_id'] ) {
			return true;
		}
	}
	return false;
}

/**
 * Add the registration to the cart item (after the add-on has put the submission on it).
 * An exception stops the add to cart and shows its message.
 *
 * @param array $data       Cart item data.
 * @param int   $product_id Product.
 * @return array
 * @throws Exception Not a valid registration.
 */
function trp_reg_add_cart_item_data( $data, $product_id ) {
	$submit = $data['wsf_submit'] ?? null;
	if ( ! is_object( $submit ) || (int) ( $submit->form_id ?? 0 ) !== trp_reg_form_id() || ! trp_reg_form_id() ) {
		return $data;
	}
	$r = trp_reg_from_submit( $submit );
	if ( is_wp_error( $r ) ) {
		throw new Exception( esc_html( $r->get_error_message() ) );
	}
	if ( trp_reg_in_cart( $r ) ) {
		/* translators: %s: name */
		throw new Exception( esc_html( sprintf( __( '%s is already in your cart for this event.', 'troop_press' ), $r['first'] . ' ' . $r['last'] ) ) );
	}
	$data['trp_reg'] = $r;
	$GLOBALS['trp_reg_just_added'] = $r; // For the message and the way back (0.4.36).
	return $data;
}

/**
 * The registration link a registration came from (the family's, or the event's).
 *
 * @param array $r Registration.
 * @return string
 */
function trp_reg_back_url( $r ) {
	$url = trp_reg_event_url( (int) $r['event_id'] );
	return $url && ! empty( $r['family'] ) ? add_query_arg( 'trp_family', $r['family'], $url ) : $url;
}

/**
 * After adding someone: back to the same link (a clean form for the next
 * person), instead of the bare product page.
 *
 * @param string $url Where WooCommerce would go.
 * @return string
 */
function trp_reg_add_redirect( $url ) {
	$r = $GLOBALS['trp_reg_just_added'] ?? null;
	return $r ? trp_reg_back_url( $r ) : $url;
}
add_filter( 'woocommerce_add_to_cart_redirect', 'trp_reg_add_redirect', 20 );

/**
 * "Alex Sample is in your cart ($20.00). Go to checkout, or register someone else below."
 *
 * @param string $message  Message HTML.
 * @param array  $products Product id => quantity.
 * @return string
 */
function trp_reg_added_message( $message, $products = array() ) {
	$r = $GLOBALS['trp_reg_just_added'] ?? null;
	if ( ! $r ) {
		return $message;
	}
	$price = trp_reg_price( $r );
	return sprintf(
		'<a href="%1$s" class="button wc-forward">%2$s</a> %3$s',
		esc_url( wc_get_checkout_url() ),
		esc_html__( 'Go to checkout', 'troop_press' ),
		esc_html(
			sprintf(
				/* translators: 1: name, 2: price */
				__( '%1$s is in your cart (%2$s). Register someone else below, or go to checkout.', 'troop_press' ),
				$r['first'] . ' ' . $r['last'],
				null === $price ? '' : html_entity_decode( wp_strip_all_tags( wc_price( $price ) ) )
			)
		)
	);
}
add_filter( 'wc_add_to_cart_message_html', 'trp_reg_added_message', 20, 2 );

/**
 * The registration page's form posts back to the same link, so a refused
 * add to cart shows the form again for the same event and family.
 *
 * @param string $action Form action.
 * @return string
 */
function trp_reg_form_action( $action ) {
	if ( ! function_exists( 'trp_reg_is_product_page' ) || ! trp_reg_is_product_page() ) {
		return $action;
	}
	$args = array();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only.
	foreach ( array( 'trp_event', 'trp_family' ) as $k ) {
		if ( isset( $_GET[ $k ] ) ) {
			$args[ $k ] = sanitize_key( wp_unslash( $_GET[ $k ] ) );
		}
	}
	// phpcs:enable
	return $args ? add_query_arg( $args, $action ) : $action;
}
add_filter( 'woocommerce_add_to_cart_form_action', 'trp_reg_form_action' );
add_filter( 'woocommerce_add_cart_item_data', 'trp_reg_add_cart_item_data', 20, 2 );

/** One person per line. */
function trp_reg_cart_item_one( $item ) {
	if ( isset( $item['trp_reg'] ) ) {
		$item['quantity'] = 1;
	}
	return $item;
}
add_filter( 'woocommerce_add_cart_item', 'trp_reg_cart_item_one', 99 );

/**
 * Keep trp_reg when the cart comes back from the session.
 *
 * @param array $item   Cart item.
 * @param array $values Stored values.
 * @return array
 */
function trp_reg_cart_from_session( $item, $values ) {
	if ( isset( $values['trp_reg'] ) ) {
		$item['trp_reg']  = $values['trp_reg'];
		$item['quantity'] = 1;
	}
	return $item;
}
add_filter( 'woocommerce_get_cart_item_from_session', 'trp_reg_cart_from_session', 99, 2 );

/**
 * Prices from the event's settings, set last.
 *
 * @param WC_Cart $cart Cart.
 */
function trp_reg_cart_prices( $cart ) {
	foreach ( $cart->get_cart() as $key => $item ) {
		if ( ! isset( $item['trp_reg'] ) ) {
			continue;
		}
		$price = trp_reg_price( $item['trp_reg'] );
		if ( null === $price ) {
			$cart->remove_cart_item( $key ); // The event no longer offers it.
			continue;
		}
		$item['data']->set_price( $price );
		if ( 1 !== (int) $item['quantity'] ) {
			$cart->cart_contents[ $key ]['quantity'] = 1;
		}
	}
}
add_action( 'woocommerce_before_calculate_totals', 'trp_reg_cart_prices', 99 );

/**
 * The line's name: "Event: First Last (Type, Add-on)".
 *
 * @param array $r Registration.
 * @return string
 */
function trp_reg_line_name( $r ) {
	$event = trp_event_get( (int) $r['event_id'] );
	$names = array();
	foreach ( trp_reg_options( (int) $r['event_id'] ) as $o ) {
		$names[ (int) $o['id'] ] = $o['label'];
	}
	$what = array( $names[ (int) $r['type_id'] ] ?? '' );
	foreach ( (array) $r['addon_ids'] as $a ) {
		$what[] = $names[ (int) $a ] ?? '';
	}
	return ( $event ? $event['title'] . ': ' : '' ) . $r['first'] . ' ' . $r['last'] . ' (' . implode( ', ', array_filter( $what ) ) . ')';
}

/**
 * @param string $name Item name HTML.
 * @param array  $item Cart item.
 * @return string
 */
function trp_reg_cart_item_name( $name, $item ) {
	return isset( $item['trp_reg'] ) ? esc_html( trp_reg_line_name( $item['trp_reg'] ) ) : $name;
}
add_filter( 'woocommerce_cart_item_name', 'trp_reg_cart_item_name', 99, 2 );

/**
 * No quantity box for a registration.
 *
 * @param string $html Quantity HTML.
 * @param string $key  Cart item key.
 * @param array  $item Cart item.
 * @return string
 */
function trp_reg_cart_item_quantity( $html, $key, $item = array() ) {
	return isset( $item['trp_reg'] ) ? '1' : $html;
}
add_filter( 'woocommerce_cart_item_quantity', 'trp_reg_cart_item_quantity', 99, 3 );

/**
 * Order line: the name and the registration.
 *
 * @param WC_Order_Item_Product $line Order line.
 * @param string                $key  Cart item key.
 * @param array                 $item Cart item.
 */
function trp_reg_order_line( $line, $key, $item ) {
	if ( ! isset( $item['trp_reg'] ) ) {
		return;
	}
	$r = $item['trp_reg'];
	$line->set_name( trp_reg_line_name( $r ) );
	$line->add_meta_data( '_trp_reg', $r, true );
	$line->add_meta_data( '_trp_event_id', (int) $r['event_id'], true );
}
add_action( 'woocommerce_checkout_create_order_line_item', 'trp_reg_order_line', 20, 3 );
