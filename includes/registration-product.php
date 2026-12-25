<?php
/**
 * The registration product (0.4.34): one WooCommerce product for every
 * event. The event comes from the link (?trp_event=ID) and the price from
 * the event's registration settings (includes/registration-cart.php), so the
 * product itself is $0, virtual and hidden from the shop.
 *
 * TroopPress can create it and connect the master form to it, the way the
 * WS Form WooCommerce add-on's "assign form" button does. Its id is kept in
 * its own option (trp_reg_product_id), like the form's.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Name the product is created with. */
const TRP_REG_PRODUCT_NAME = 'Event Registration';

/**
 * Is this a product that is there (not trashed)?
 *
 * @param int $id Post id.
 * @return bool
 */
function trp_reg_product_exists( $id ) {
	return $id && 'product' === get_post_type( $id ) && ! in_array( get_post_status( $id ), array( false, 'trash' ), true );
}

/**
 * The WS Form add-on's product => forms list (option), or array().
 *
 * @return array
 */
function trp_reg_wc_form_cache() {
	if ( ! class_exists( 'WS_Form_Action_WooCommerce' ) ) {
		return array();
	}
	$cache = get_option( WS_Form_Action_WooCommerce::PRODUCT_FORM_CACHE_OPTION, array() );
	return is_array( $cache ) ? $cache : array();
}

/**
 * The form a product shows (the add-on's first match), 0 if none.
 *
 * @param int $product_id Product.
 * @return int
 */
function trp_reg_product_form_id( $product_id ) {
	$cache = trp_reg_wc_form_cache();
	if ( empty( $cache[ $product_id ] ) || ! is_array( $cache[ $product_id ] ) ) {
		return 0;
	}
	$first = reset( $cache[ $product_id ] );
	return isset( $first['form_id'] ) ? (int) $first['form_id'] : 0;
}

/**
 * The registration product: the remembered one, or a product the master
 * form is assigned to (adopted and remembered).
 *
 * @return int Product id, 0 if none.
 */
function trp_reg_product_id() {
	$pid = (int) get_option( 'trp_reg_product_id', 0 );
	if ( trp_reg_product_exists( $pid ) ) {
		return $pid;
	}
	$fid = (int) get_option( 'trp_reg_form_id', 0 );
	if ( $fid ) {
		foreach ( trp_reg_wc_form_cache() as $product_id => $forms ) {
			foreach ( (array) $forms as $f ) {
				if ( isset( $f['form_id'], $f['match'] ) && (int) $f['form_id'] === $fid && 'product' === $f['match'] && trp_reg_product_exists( (int) $product_id ) ) {
					update_option( 'trp_reg_product_id', (int) $product_id, false );
					return (int) $product_id;
				}
			}
		}
	}
	if ( $pid ) {
		delete_option( 'trp_reg_product_id' ); // Gone or trashed.
	}
	return 0;
}

/**
 * Create the product ($0, virtual, hidden from the shop and search, not
 * taxed; not "sold individually", so a family can register several people).
 *
 * @return int|WP_Error Product id.
 */
function trp_reg_product_create() {
	if ( ! class_exists( 'WC_Product_Simple' ) ) {
		return new WP_Error( 'woocommerce', __( 'WooCommerce is not active.', 'troop_press' ) );
	}
	$have = trp_reg_product_id();
	if ( $have ) {
		return $have;
	}
	try {
		$p = new WC_Product_Simple();
		$p->set_name( TRP_REG_PRODUCT_NAME );
		$p->set_status( 'publish' );
		$p->set_regular_price( '0' );
		$p->set_virtual( true );
		$p->set_catalog_visibility( 'hidden' );
		$p->set_tax_status( 'none' );
		$p->set_sold_individually( false );
		$p->set_short_description( __( 'Register for a troop event. Use the Register button on the event\'s page.', 'troop_press' ) );
		$id = $p->save();
	} catch ( Exception $e ) {
		return new WP_Error( 'woocommerce', $e->getMessage() );
	}
	if ( ! $id ) {
		return new WP_Error( 'woocommerce', __( 'The product could not be created.', 'troop_press' ) );
	}
	update_option( 'trp_reg_product_id', (int) $id, false );
	return (int) $id;
}

/**
 * Show the master form on the product: the same steps as the add-on's
 * "assign form" (WS Form tab on the product).
 *
 * @param int $product_id Product.
 * @param int $form_id    Form.
 * @return true|WP_Error
 */
function trp_reg_product_link_form( $product_id, $form_id ) {
	$manual = __( 'Open the product in WooCommerce and choose the form on its WS Form tab.', 'troop_press' );
	if ( ! class_exists( 'WS_Form_Action_WooCommerce' ) || ! class_exists( 'WS_Form_Form' ) ) {
		return new WP_Error( 'wsform', __( 'The WS Form WooCommerce add-on is not active.', 'troop_press' ) . ' ' . $manual );
	}
	$product_id = (int) $product_id;
	$form_id    = (int) $form_id;
	try {
		// Without the constructor, which would hook the add-on in a second time.
		$wc = ( new ReflectionClass( 'WS_Form_Action_WooCommerce' ) )->newInstanceWithoutConstructor();
		$wc->init();
		$wc->form_assign_product( $form_id, $product_id, 'include' );
		$wc->form_unassign_product( $form_id, $product_id, 'exclude' );
		$form     = new WS_Form_Form();
		$form->id = $form_id;
		$form->db_publish();
		$wc->product_id = $product_id;
		$wc->product_set_meta_data();
		$wc->build_product_form_cache( $product_id );
	} catch ( Throwable $e ) {
		return new WP_Error( 'wsform', $e->getMessage() . ' ' . $manual );
	}
	if ( trp_reg_product_form_id( $product_id ) !== $form_id ) {
		return new WP_Error( 'wsform', __( 'The form could not be connected to the product.', 'troop_press' ) . ' ' . $manual );
	}
	return true;
}

/**
 * Create the product if need be, then make sure it shows the master form.
 *
 * @return int|WP_Error Product id.
 */
function trp_reg_product_setup() {
	$fid = trp_reg_form_ensure();
	if ( ! $fid ) {
		return new WP_Error( 'form', __( 'Install the registration form first.', 'troop_press' ) );
	}
	$pid = trp_reg_product_create();
	if ( is_wp_error( $pid ) ) {
		return $pid;
	}
	if ( trp_reg_product_form_id( $pid ) !== $fid ) {
		$ok = trp_reg_product_link_form( $pid, $fid );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
	}
	return $pid;
}

/**
 * An event's online registration link (the product page for the event).
 *
 * @param int $event_id Event.
 * @return string '' when there is no product.
 */
function trp_reg_event_url( $event_id ) {
	$pid = trp_reg_product_id();
	$url = $pid ? get_permalink( $pid ) : '';
	return $url ? add_query_arg( 'trp_event', (int) $event_id, $url ) : '';
}

/**
 * Where the public Register button goes: the event's Registration link if
 * one is typed in (e.g. Doubleknot), otherwise online registration while it
 * is open and has a registrant type. The caller checks the event's dates.
 *
 * @param array $e Event row.
 * @return string '' for no button.
 */
function trp_reg_public_url( $e ) {
	$typed = trim( (string) ( $e['reg_link'] ?? '' ) );
	if ( '' !== $typed ) {
		return $typed;
	}
	$reg = trp_reg_get( (int) $e['id'] );
	if ( ! trp_reg_is_open( $reg ) ) {
		return '';
	}
	$types = array_filter(
		trp_reg_options( (int) $e['id'] ),
		function ( $o ) {
			return 'type' === $o['kind'];
		}
	);
	return $types ? trp_reg_event_url( (int) $e['id'] ) : '';
}
