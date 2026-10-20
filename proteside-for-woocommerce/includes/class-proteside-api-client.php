<?php
/**
 * Talks to the Proteside SDK API using the WordPress HTTP API. Always
 * server-side (save / cron / manual check), never on the page render path.
 *
 *  - GET /api/sdk/status  → entitlement (only 200 and 401 are definitive answers)
 *  - GET /api/sdk/config  → active rules, allowed GTM containers, channel (filtered before use)
 *
 * @package Proteside_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Proteside API client.
 */
class Proteside_Api_Client {

	const KEY_PATTERN = '/^pk_(live|test)_[0-9a-f]{32}$/D';
	const TIMEOUT     = 5;

	/**
	 * Base URL of the Proteside SDK API (filterable for staging/testing).
	 *
	 * @return string
	 */
	public function api_base() {
		return apply_filters( 'proteside_api_base', PROTESIDE_API_BASE );
	}

	/**
	 * Whether a key has the public-key format.
	 *
	 * @param string $key Candidate key.
	 * @return bool
	 */
	public static function is_valid_key_format( $key ) {
		return (bool) preg_match( self::KEY_PATTERN, (string) $key );
	}

	/**
	 * Common request arguments.
	 *
	 * @return array
	 */
	private function request_args() {
		return array(
			'timeout'     => self::TIMEOUT,
			'redirection' => 2,
			'headers'     => array( 'Accept' => 'application/json' ),
			'user-agent'  => 'Proteside-WooCommerce/' . PROTESIDE_VERSION . '; ' . home_url( '/' ),
		);
	}

	/**
	 * Query the status endpoint and normalize the response.
	 *
	 * `transient` true means the answer must not change the stored decision
	 * (network error, timeout, 429, 5xx…). Only HTTP 200 and 401 are definitive.
	 *
	 * @param string $key SDK key (pk_live_/pk_test_).
	 * @param array  $ctx Optional context: 'site'.
	 * @return array Normalized result.
	 */
	public function check_status( $key, array $ctx = array() ) {
		$key = trim( (string) $key );

		$result = array(
			'ok'              => false,
			'http'            => 0,
			'transient'       => true,
			'active'          => false,
			'status'          => 'connection_error',
			'plan'            => null,
			'grace_until'     => null,
			'cdn_base'        => null,
			'domain_mismatch' => false,
			'message'         => '',
		);

		if ( ! self::is_valid_key_format( $key ) ) {
			// Do not even hit the network with a malformed key.
			$result['transient'] = false;
			$result['status']    = 'invalid';
			$result['message']   = __( 'The SDK key format is invalid. Expected pk_live_ or pk_test_ followed by 32 hex characters.', 'proteside-for-woocommerce' );
			return $result;
		}

		$args = array(
			'key'      => $key,
			'platform' => 'woocommerce',
			'version'  => PROTESIDE_VERSION,
		);
		if ( ! empty( $ctx['site'] ) ) {
			$args['site'] = $ctx['site'];
		}

		$url      = add_query_arg( $args, $this->api_base() . '/status' );
		$response = wp_remote_get( $url, $this->request_args() );

		if ( is_wp_error( $response ) ) {
			$result['message'] = $response->get_error_message();
			return $result; // transient stays true.
		}

		$code           = (int) wp_remote_retrieve_response_code( $response );
		$body           = json_decode( wp_remote_retrieve_body( $response ), true );
		$result['http'] = $code;

		if ( 200 === $code && is_array( $body ) ) {
			$status = isset( $body['status'] ) ? strtolower( (string) $body['status'] ) : '';
			if ( ! in_array( $status, array( 'active', 'grace', 'suspended', 'inactive' ), true ) ) {
				// Unknown status word: fall back on the boolean the API sent.
				$status = ! empty( $body['active'] ) ? 'active' : 'inactive';
			}

			$result['ok']              = true;
			$result['transient']       = false;
			$result['status']          = $status;
			$result['active']          = in_array( $status, array( 'active', 'grace' ), true );
			$result['plan']            = isset( $body['plan'] ) && is_scalar( $body['plan'] ) ? (string) $body['plan'] : null;
			$result['grace_until']     = isset( $body['graceUntil'] ) && is_scalar( $body['graceUntil'] ) ? (string) $body['graceUntil'] : null;
			$result['cdn_base']        = isset( $body['cdnBase'] ) && is_string( $body['cdnBase'] ) ? $body['cdnBase'] : null;
			$result['domain_mismatch'] = ! empty( $body['domainMismatch'] );
			// badgeVisible / safeSlug may still be present: ignored on purpose (the SDK renders no badge).
			return $result;
		}

		if ( 401 === $code ) {
			$result['ok']        = true;
			$result['transient'] = false;
			$result['active']    = false;
			$result['status']    = 'invalid';
			$result['message']   = __( 'The SDK key is invalid or the store was not found.', 'proteside-for-woocommerce' );
			return $result;
		}

		// 429 / 5xx / anything else: transient, keep current state.
		$result['message'] = sprintf(
			/* translators: %d: HTTP status code. */
			__( 'Proteside API returned an unexpected status (%d). Keeping the last known state.', 'proteside-for-woocommerce' ),
			$code
		);
		return $result;
	}

	/**
	 * Fetch the remote SDK config (active rules, allowed GTM containers,
	 * release channel). Lists are returned raw; Proteside_Snippet filters them.
	 *
	 * @param string $key SDK key.
	 * @return array {
	 *     @type bool        $ok      Whether a usable 200 response came back.
	 *     @type int         $http    HTTP status code (0 on network error).
	 *     @type array       $rules   Raw `rules` list.
	 *     @type array       $gtm     Raw `gtmContainers` list.
	 *     @type string|null $channel `channel` as sent, or null.
	 *     @type string      $message Error message, if any.
	 * }
	 */
	public function fetch_config( $key ) {
		$key = trim( (string) $key );

		$result = array(
			'ok'      => false,
			'http'    => 0,
			'rules'   => array(),
			'gtm'     => array(),
			'channel' => null,
			'message' => '',
		);

		if ( ! self::is_valid_key_format( $key ) ) {
			$result['message'] = __( 'The SDK key format is invalid. Expected pk_live_ or pk_test_ followed by 32 hex characters.', 'proteside-for-woocommerce' );
			return $result;
		}

		$url      = add_query_arg( array( 'key' => $key ), $this->api_base() . '/config' );
		$response = wp_remote_get( $url, $this->request_args() );

		if ( is_wp_error( $response ) ) {
			$result['message'] = $response->get_error_message();
			return $result;
		}

		$code           = (int) wp_remote_retrieve_response_code( $response );
		$body           = json_decode( wp_remote_retrieve_body( $response ), true );
		$result['http'] = $code;

		if ( 200 !== $code || ! is_array( $body ) ) {
			$result['message'] = sprintf(
				/* translators: %d: HTTP status code. */
				__( 'Proteside config endpoint returned an unexpected status (%d). Keeping the last known rules.', 'proteside-for-woocommerce' ),
				$code
			);
			return $result;
		}

		$result['ok']      = true;
		$result['rules']   = isset( $body['rules'] ) && is_array( $body['rules'] ) ? $body['rules'] : array();
		$result['gtm']     = isset( $body['gtmContainers'] ) && is_array( $body['gtmContainers'] ) ? $body['gtmContainers'] : array();
		$result['channel'] = isset( $body['channel'] ) && is_string( $body['channel'] ) ? strtolower( $body['channel'] ) : null;
		return $result;
	}
}
