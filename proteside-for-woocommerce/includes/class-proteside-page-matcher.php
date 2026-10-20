<?php
/**
 * Decides whether the current request should receive the Proteside scripts,
 * using WooCommerce conditional tags (slug-agnostic), block detection, and
 * optional custom URL patterns. Never by URL for the WooCommerce pages.
 *
 * @package Proteside_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Page matcher.
 */
class Proteside_Page_Matcher {

	/**
	 * Per-request memoized decision.
	 *
	 * @var bool|null
	 */
	private $memo = null;

	/**
	 * Public entry point.
	 *
	 * @param array $settings Plugin settings.
	 * @return bool
	 */
	public function should_inject_here( array $settings ) {
		if ( null !== $this->memo ) {
			return $this->memo;
		}
		$this->memo = $this->evaluate( $settings );
		return $this->memo;
	}

	/**
	 * Evaluate the rules.
	 *
	 * @param array $settings Plugin settings.
	 * @return bool
	 */
	private function evaluate( array $settings ) {
		$pages = isset( $settings['pages'] ) && is_array( $settings['pages'] ) ? $settings['pages'] : array();

		if ( ! empty( $pages['all_store'] ) && function_exists( 'is_woocommerce' ) ) {
			if ( is_woocommerce() || $this->is_cart() || $this->is_checkout() || $this->is_account() || $this->is_shop_like() ) {
				return true;
			}
		}

		if ( ! empty( $pages['shop'] ) && $this->is_shop_like() ) {
			return true;
		}
		if ( ! empty( $pages['cart'] ) && $this->is_cart() ) {
			return true;
		}
		// Checkout (all steps) excludes the order-pay and order-received endpoints,
		// which have their own switches.
		if ( ! empty( $pages['checkout'] ) && $this->is_checkout() && ! $this->is_order_received() && ! $this->is_order_pay() ) {
			return true;
		}
		if ( ! empty( $pages['order_pay'] ) && $this->is_order_pay() ) {
			return true;
		}
		if ( ! empty( $pages['thank_you'] ) && $this->is_order_received() ) {
			return true;
		}
		if ( ! empty( $pages['account'] ) && $this->is_account() ) {
			return true;
		}
		if ( ! empty( $pages['custom_urls'] ) && $this->match_custom_urls( (string) $pages['custom_urls'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Shop / product / category / tag archive.
	 *
	 * @return bool
	 */
	private function is_shop_like() {
		return ( function_exists( 'is_shop' ) && is_shop() )
			|| ( function_exists( 'is_product' ) && is_product() )
			|| ( function_exists( 'is_product_category' ) && is_product_category() )
			|| ( function_exists( 'is_product_tag' ) && is_product_tag() );
	}

	/**
	 * Cart (classic or block).
	 *
	 * @return bool
	 */
	private function is_cart() {
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return true;
		}
		return function_exists( 'has_block' ) && has_block( 'woocommerce/cart' );
	}

	/**
	 * Checkout (classic or block), any step/endpoint.
	 *
	 * @return bool
	 */
	private function is_checkout() {
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}
		return function_exists( 'has_block' ) && has_block( 'woocommerce/checkout' );
	}

	/**
	 * Order payment page (checkout/order-pay/{id}/).
	 *
	 * @return bool
	 */
	private function is_order_pay() {
		return function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' );
	}

	/**
	 * Order received / thank-you endpoint.
	 *
	 * @return bool
	 */
	private function is_order_received() {
		return function_exists( 'is_order_received_page' ) && is_order_received_page();
	}

	/**
	 * My account.
	 *
	 * @return bool
	 */
	private function is_account() {
		return function_exists( 'is_account_page' ) && is_account_page();
	}

	/**
	 * Match the request path against user-supplied patterns (one per line,
	 * '*' is a wildcard; plain strings are substring matched).
	 *
	 * @param string $blob Newline-separated patterns.
	 * @return bool
	 */
	private function match_custom_urls( $blob ) {
		$req = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $req ) {
			return false;
		}
		$path = wp_parse_url( $req, PHP_URL_PATH );
		$path = is_string( $path ) ? $path : $req;

		$lines = preg_split( '/[\r\n]+/', $blob );
		foreach ( $lines as $line ) {
			$pattern = trim( $line );
			if ( '' === $pattern ) {
				continue;
			}
			if ( false !== strpos( $pattern, '*' ) ) {
				$regex = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
				if ( preg_match( $regex, $path ) || preg_match( $regex, $req ) ) {
					return true;
				}
			} elseif ( false !== stripos( $path, $pattern ) || false !== stripos( $req, $pattern ) ) {
				return true;
			}
		}
		return false;
	}
}
