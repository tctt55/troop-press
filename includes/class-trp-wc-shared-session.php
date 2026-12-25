<?php
/**
 * WooCommerce session for shared logins (includes/woo-shared-login.php):
 * a guest session per browser, as if logged out, so WooCommerce never
 * moves the cart into the shared account's one session. Everyone else
 * gets WooCommerce's usual behaviour.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TRP_WC_Shared_Session extends WC_Session_Handler {

	/** @var bool This request's user is a shared login. */
	protected $trp_shared = false;

	/**
	 * Run a WooCommerce step as a logged-out visitor, then put the user back.
	 *
	 * @param callable $fn Step.
	 * @return mixed
	 */
	protected function trp_as_guest( $fn ) {
		$uid = get_current_user_id();
		wp_set_current_user( 0 );
		try {
			return $fn();
		} finally {
			wp_set_current_user( $uid );
		}
	}

	public function init() {
		$this->trp_shared = trp_wc_is_shared_user();
		if ( ! $this->trp_shared ) {
			parent::init();
			return;
		}
		$this->trp_as_guest(
			function () {
				parent::init();
			}
		);
		// A guest customer for this browser's session (not the shared account's saved details).
		// Built as a guest: WooCommerce fills a missing billing email with the logged-in user's.
		if ( function_exists( 'WC' ) && ! ( WC()->customer instanceof WC_Customer ) ) {
			WC()->customer = $this->trp_as_guest(
				function () {
					return new WC_Customer( 0, true );
				}
			);
			add_action( 'shutdown', array( WC()->customer, 'save' ), 10 );
		}
	}

	public function generate_customer_id() {
		return $this->trp_shared ? wc_rand_hash( 't_', 30 ) : parent::generate_customer_id();
	}

	public function has_session() {
		if ( ! $this->trp_shared ) {
			return parent::has_session();
		}
		return isset( $_COOKIE[ $this->_cookie ] ) || $this->_has_cookie;
	}

	public function destroy_session_if_empty() {
		if ( ! $this->trp_shared ) {
			parent::destroy_session_if_empty();
			return;
		}
		$this->trp_as_guest(
			function () {
				parent::destroy_session_if_empty();
			}
		);
	}

	public function set_session_expiration() {
		if ( ! $this->trp_shared ) {
			parent::set_session_expiration();
			return;
		}
		$this->trp_as_guest(
			function () {
				parent::set_session_expiration();
			}
		);
	}
}
