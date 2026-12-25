<?php
/**
 * Shared logins in WooCommerce (0.4.32).
 *
 * Families sign in to the site with one shared account ("scout") to see the
 * members-only pages. WooCommerce ties a logged-in user's cart, saved
 * address and orders to that user, so every family on the shared account
 * would see one cart and each other's addresses. For the accounts listed in
 * Settings (shared_logins), WooCommerce treats the visitor as a guest:
 *
 *   - Cart: each browser keeps its own guest session (cookie), never merged
 *     into the account's session, and no persistent cart on the account.
 *   - Customer: a guest customer (id 0) for the session, so checkout is not
 *     prefilled from, or saved to, the shared account.
 *   - Orders: placed as guest orders (classic and block checkout).
 *   - My Account: sends them to the home page.
 *
 * The visitor stays logged in everywhere else (members-only pages, WS Form).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logins treated as shared (Settings > shared_logins, comma separated).
 *
 * @return string[] Lower-case user_login values.
 */
function trp_wc_shared_logins() {
	$raw = function_exists( 'trp_get_setting' ) ? (string) trp_get_setting( 'shared_logins' ) : 'scout';
	$out = array_filter( array_map( 'trim', explode( ',', strtolower( $raw ) ) ), 'strlen' );
	return array_values( (array) apply_filters( 'trp_wc_shared_logins', $out ) );
}

/**
 * Is this (or the current) user a shared login?
 *
 * @param int|null $user_id User (default current).
 * @return bool
 */
function trp_wc_is_shared_user( $user_id = null ) {
	$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
	if ( ! $user_id ) {
		return false;
	}
	$user = get_userdata( $user_id );
	return $user && in_array( strtolower( $user->user_login ), trp_wc_shared_logins(), true );
}

/**
 * Use the shared-login session handler in place of WooCommerce's own (and
 * only that one: the Store API's cart-token handler is left alone).
 *
 * @param string $class Session handler class.
 * @return string
 */
function trp_wc_session_handler( $class ) {
	if ( 'WC_Session_Handler' === $class && class_exists( 'WC_Session_Handler' ) ) {
		require_once __DIR__ . '/class-trp-wc-shared-session.php';
		return 'TRP_WC_Shared_Session';
	}
	return $class;
}
add_filter( 'woocommerce_session_handler', 'trp_wc_session_handler', 20 );

/** No cart saved on the shared account. */
function trp_wc_persistent_cart( $enabled ) {
	return trp_wc_is_shared_user() ? false : $enabled;
}
add_filter( 'woocommerce_persistent_cart_enabled', 'trp_wc_persistent_cart' );

/** Classic checkout: a guest order, nothing saved to the account. */
function trp_wc_checkout_customer_id( $customer_id ) {
	return trp_wc_is_shared_user() ? 0 : $customer_id;
}
add_filter( 'woocommerce_checkout_customer_id', 'trp_wc_checkout_customer_id', 99 );

function trp_wc_checkout_update_customer( $update ) {
	return trp_wc_is_shared_user() ? false : $update;
}
add_filter( 'woocommerce_checkout_update_customer_data', 'trp_wc_checkout_update_customer', 99 );

/**
 * Classic checkout fields: from this browser's session only, never the
 * shared account's saved address or email.
 *
 * @param mixed  $value Value (null = let WooCommerce decide).
 * @param string $input Field, e.g. billing_email.
 * @return mixed
 */
function trp_wc_checkout_value( $value, $input ) {
	if ( null !== $value || ! trp_wc_is_shared_user() || ! function_exists( 'WC' ) || ! WC()->customer ) {
		return $value;
	}
	$getter = 'get_' . $input;
	$v      = is_callable( array( WC()->customer, $getter ) ) ? WC()->customer->{$getter}() : '';
	return null === $v ? '' : $v;
}
add_filter( 'woocommerce_checkout_get_value', 'trp_wc_checkout_value', 99, 2 );

/**
 * Block checkout (Store API) sets the order's customer to the logged-in
 * user; make it a guest order before the address is synced to an account.
 *
 * @param WC_Order $order Order.
 */
function trp_wc_store_api_guest_order( $order ) {
	if ( $order instanceof WC_Order && trp_wc_is_shared_user() && $order->get_customer_id() ) {
		$order->set_customer_id( 0 );
		$order->save();
	}
}
add_action( 'woocommerce_store_api_checkout_update_order_meta', 'trp_wc_store_api_guest_order', 99 );

/** My Account is not for the shared account: send them home. */
function trp_wc_shared_account_page() {
	if ( trp_wc_is_shared_user() && function_exists( 'is_account_page' ) && is_account_page() ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}
}
add_action( 'template_redirect', 'trp_wc_shared_account_page', 5 );
