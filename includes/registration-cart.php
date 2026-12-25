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
	return array(
		'event_id'  => $event_id,
		'type_id'   => $type_id,
		'addon_ids' => array_values( array_unique( $addon_ids ) ),
		'first'     => $first,
		'last'      => $last,
		'who'       => $who,
		'person'    => sanitize_text_field( trp_reg_submit_value( $submit, 'trp-person' ) ),
		'submit_id' => isset( $submit->id ) ? (int) $submit->id : 0,
	);
}

/**
 * Price of a registration now: its type plus add-ons, from the event's settings.
 *
 * @param array $r Registration (trp_reg).
 * @return float|null Null if the type is gone.
 */
function trp_reg_price( $r ) {
	$opts = array();
	foreach ( trp_reg_options( (int) $r['event_id'] ) as $o ) {
		$opts[ (int) $o['id'] ] = (float) $o['price'];
	}
	if ( ! isset( $opts[ (int) $r['type_id'] ] ) ) {
		return null;
	}
	$price = $opts[ (int) $r['type_id'] ];
	foreach ( (array) $r['addon_ids'] as $a ) {
		$price += $opts[ (int) $a ] ?? 0;
	}
	return round( $price, 2 );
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
	return $data;
}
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
