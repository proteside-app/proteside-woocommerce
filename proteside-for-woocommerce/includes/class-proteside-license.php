<?php
/**
 * License / entitlement state.
 *
 * Owns the cached `proteside_license` option and derives the boolean decision
 * the front-end reads. It never performs network requests: that
 * is the job of Proteside_Api_Client, triggered on save / cron / manual check.
 *
 * @package Proteside_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cached license state manager.
 */
class Proteside_License {

	const OPTION = 'proteside_license';

	/**
	 * How long the last definitive "active/grace" answer keeps the protection
	 * on while the API is unreachable (48-hour tolerance).
	 */
	const TOLERANCE = 48 * HOUR_IN_SECONDS;

	/**
	 * Default state shape.
	 *
	 * @return array
	 */
	public function defaults() {
		return array(
			// Current status: unknown, active, grace, suspended, inactive, invalid, connection_error.
			'status'            => 'unknown',
			// Status of the LAST DEFINITIVE answer (200/401). connection_error never overwrites it.
			'definitive_status' => 'unknown',
			// Decision from the last definitive answer (active/grace => true).
			'active'            => false,
			'plan'              => null,
			'grace_until'       => null,
			'cdn_base'          => PROTESIDE_CDN_BASE,
			'domain_mismatch'   => false,
			'checked_at'        => 0,
			'last_success_at'   => 0,
			'http_code'         => 0,
			'message'           => '',
			// From GET /api/sdk/config.
			'channel'           => '',
			'inline_rules'      => array(),
			'inline_gtm'        => array(),
			'config_checked_at' => 0,
			'config_message'    => '',
		);
	}

	/**
	 * Read the current state (merged with defaults).
	 *
	 * @return array
	 */
	public function get() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$state = wp_parse_args( $stored, $this->defaults() );

		if ( ! is_array( $state['inline_rules'] ) ) {
			$state['inline_rules'] = array();
		}
		if ( ! is_array( $state['inline_gtm'] ) ) {
			$state['inline_gtm'] = array();
		}
		// Upgrade path from 1.0.x: no definitive_status stored yet.
		if ( 'unknown' === $state['definitive_status'] && in_array( $state['status'], array( 'active', 'grace', 'suspended', 'inactive', 'invalid' ), true ) ) {
			$state['definitive_status'] = $state['status'];
		}
		return $state;
	}

	/**
	 * Persist state.
	 *
	 * @param array $state Full state array.
	 */
	public function save( array $state ) {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Forget everything (used when the key changes or is cleared).
	 */
	public function reset() {
		delete_option( self::OPTION );
	}

	/**
	 * The single source of truth for the front-end. Reads cached state only.
	 *
	 * | Last definitive answer    | API now      | Inject? |
	 * | active / grace            | OK           | yes     |
	 * | suspended/inactive/invalid| OK           | no      |
	 * | never validated           | unavailable  | no      |
	 * | active/grace, ≤ 48 h ago  | unavailable  | yes     |
	 * | active/grace, > 48 h ago  | unavailable  | no      |
	 *
	 * @param int|null $now Unix time (injectable for tests).
	 * @return bool
	 */
	public function is_active_for_injection( $now = null ) {
		return self::decide( $this->get(), null === $now ? time() : (int) $now );
	}

	/**
	 * Pure decision over a state array: only HTTP 200 and 401 change the decision; 429/5xx/timeouts keep the previous state, with a 48-hour tolerance after the last success.
	 *
	 * @param array $state License state.
	 * @param int   $now   Unix time.
	 * @return bool
	 */
	public static function decide( array $state, $now ) {
		$definitive = isset( $state['definitive_status'] ) ? (string) $state['definitive_status'] : 'unknown';
		$entitled   = in_array( $definitive, array( 'active', 'grace' ), true );

		if ( ! $entitled ) {
			return false; // suspended / inactive / invalid / never validated.
		}

		$status = isset( $state['status'] ) ? (string) $state['status'] : 'unknown';
		if ( 'connection_error' !== $status ) {
			return true; // last call was definitive and entitled.
		}

		// API unavailable: tolerate up to 48 h since the last definitive success.
		$last_success = isset( $state['last_success_at'] ) ? (int) $state['last_success_at'] : 0;
		if ( $last_success <= 0 ) {
			return false;
		}
		return ( $now - $last_success ) <= self::TOLERANCE;
	}

	/**
	 * Whether the tolerance window is currently what keeps the protection on
	 * (for the diagnostics screen).
	 *
	 * @return bool
	 */
	public function is_in_tolerance() {
		$state = $this->get();
		return 'connection_error' === $state['status'] && self::decide( $state, time() );
	}

	/**
	 * Update cached state from a normalized Api_Client::check_status() result.
	 *
	 * Only definitive answers (HTTP 200 or 401) change the decision. Transient
	 * failures (429/5xx/timeout) keep the previous decision and mark
	 * `connection_error`, so a Proteside outage never disables a paying store
	 * (bounded by the 48 h tolerance in decide()).
	 *
	 * @param array $result Normalized result from Proteside_Api_Client.
	 * @return array The new state.
	 */
	public function update_from_api( array $result ) {
		$state = $this->get();
		$now   = time();

		$state['checked_at'] = $now;
		$state['http_code']  = isset( $result['http'] ) ? (int) $result['http'] : 0;
		$state['message']    = isset( $result['message'] ) ? (string) $result['message'] : '';

		if ( ! empty( $result['transient'] ) ) {
			$state['status'] = 'connection_error';
			$this->save( $state );
			return $state;
		}

		// Definitive answer: update everything and stamp the success time.
		$status = isset( $result['status'] ) ? (string) $result['status'] : 'invalid';
		if ( ! in_array( $status, array( 'active', 'grace', 'suspended', 'inactive', 'invalid' ), true ) ) {
			$status = 'invalid';
		}

		$state['last_success_at']   = $now;
		$state['status']            = $status;
		$state['definitive_status'] = $status;
		$state['active']            = in_array( $status, array( 'active', 'grace' ), true );
		$state['plan']              = isset( $result['plan'] ) ? $result['plan'] : null;
		$state['grace_until']       = isset( $result['grace_until'] ) ? $result['grace_until'] : null;
		$state['domain_mismatch']   = ! empty( $result['domain_mismatch'] );

		// Only https Proteside domains may serve shield.js (see Proteside_Snippet::shield_url()).
		if ( ! empty( $result['cdn_base'] ) && Proteside_Snippet::is_trusted_cdn_base( $result['cdn_base'] ) ) {
			$state['cdn_base'] = esc_url_raw( $result['cdn_base'] );
		}
		if ( ! $state['active'] ) {
			// No entitlement: never keep stale rules around.
			$state['inline_rules'] = array();
			$state['inline_gtm']   = array();
		}

		$this->save( $state );
		return $state;
	}

	/**
	 * Update cached inline config from a Api_Client::fetch_config() result.
	 * A failed fetch keeps the previous rules (they are only a head start; the
	 * SDK still loads the remote config in the browser).
	 *
	 * @param array $result Result from Proteside_Api_Client::fetch_config().
	 * @return array The new state.
	 */
	public function update_from_config( array $result ) {
		$state = $this->get();

		$state['config_message'] = isset( $result['message'] ) ? (string) $result['message'] : '';

		if ( empty( $result['ok'] ) ) {
			$this->save( $state );
			return $state;
		}

		$state['config_checked_at'] = time();
		$state['inline_rules']      = Proteside_Snippet::filter_rules( isset( $result['rules'] ) ? $result['rules'] : array() );
		$state['inline_gtm']        = Proteside_Snippet::filter_gtm( isset( $result['gtm'] ) ? $result['gtm'] : array() );

		$channel          = isset( $result['channel'] ) && is_string( $result['channel'] ) ? $result['channel'] : '';
		$state['channel'] = in_array( $channel, array( 'stable', 'latest' ), true ) ? $channel : '';

		$this->save( $state );
		return $state;
	}
}
