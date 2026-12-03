<?php
/**
 * @package BurningMoth \ WooCommerce \ Multisession
 * @author Tarraccas Obremski <tarraccas@burningmoth.com>
 * @copyright 2015-2017 Burning Moth Creations, Inc.
 */
namespace BMC\WooCommerce\MultiSession;

/**
 * Make sure WC_Session exists.
 */
if ( !class_exists('\WC_Session') ) {
	if ( !include_once \WP_PLUGIN_DIR . '/woocommerce/includes/abstracts/abstract-wc-session.php' ) {
		trigger_error('File ' . \WP_PLUGIN_DIR . '/woocommerce/includes/abstracts/abstract-wc-session.php does not exist! Cannot override session handler!', \E_USER_WARNING);
		return false;
	}
}

/**
 * Override session handler class for Woocom's session handler.
 *
 * @since 1.0
 */
class WC_Session_Handler extends \WC_Session_Handler {

	/**
	 * Return bogus customer id - short circuits any attempts by Woocom to save session data to user meta / no persistence.
	 *
	 * Matrix: returned as a string. WooCommerce 8.8+ declares strict_types in its session
	 * handler and calls substr() on the customer id; an int caused
	 * "substr(): Argument #1 ($string) must be of type string, int given" (fatal on every
	 * front-end / admin-ajax request of a logged-in user with a cart cookie).
	 *
	 * @return string Bogus user id (cart id).
	 */
	public function generate_customer_id () {
		return (string) namespace\customer_id();
	}

	/**
	 * Intercept cookie values to ensure bogus user id.
	 *
	 * @since 1.1
	 *
	 * @return array|bool Values list or false if not set or invalid.
  	 */
	public function get_session_cookie () {
		$cookie = parent::get_session_cookie();
		if ( $cookie ) $cookie[0] = $this->generate_customer_id();
		return $cookie;
	}

	/**
	 * Set up the session from the cookie, keyed by the cart id.
	 *
	 * Matrix: WooCommerce 8.x+ treats a logged-in user's session whose id is not the user id as
	 * invalid: it destroys the session row and migrates it to the user id. Our session id is the
	 * cart id, so that would empty the current cart and merge all carts into one wherever the
	 * imposter WP_User does not return the cart id (admin-ajax, REST). This override keeps the
	 * cart id as the session id and never destroys or migrates the session; an expired or
	 * expiring session only gets a new expiration.
	 *
	 * @return void
	 */
	public function init_session_cookie () {
		$cookie = $this->get_session_cookie();

		if ( ! $cookie ) {
			$this->_customer_id = $this->generate_customer_id();
			$this->_data        = $this->get_session_data();
			$this->capture_session_baseline();
			return;
		}

		$this->_customer_id        = (string) $cookie[0];
		$this->_session_expiration = (int) $cookie[1];
		$this->_session_expiring   = (int) $cookie[2];
		$this->_has_cookie         = true;
		$this->_data               = (array) apply_filters( 'woocommerce_restored_session_data', $this->get_session_data() );
		$this->capture_session_baseline();

		if ( time() > $this->_session_expiring ) {
			$this->set_session_expiration();
			$this->update_session_timestamp( $this->get_customer_id(), $this->_session_expiration );
		}
	}

	/**
	 * Record the loaded session data for WooCommerce's concurrency guard (WooCommerce 10+).
	 *
	 * @return void
	 */
	private function capture_session_baseline () {
		$guard = '\Automattic\WooCommerce\StoreApi\Utilities\SessionConcurrencyGuard';
		if ( class_exists( $guard ) ) {
			$guard::capture( $this, (array) $this->_data );
		}
	}

}
