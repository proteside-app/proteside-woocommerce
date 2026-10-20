<?php
/**
 * Scheduled revalidation of the entitlement + inline config via WP-Cron, and
 * the shared revalidate() routine used by the save handler and the manual
 * "Check status" button.
 *
 * @package Proteside_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cron manager.
 */
class Proteside_Cron {

	const HOOK = 'proteside_revalidate_license';

	/**
	 * Transient used as a short lock so overlapping cron runs / clicks do not
	 * hit the API twice at the same time.
	 */
	const LOCK = 'proteside_revalidate_lock';

	/**
	 * License state.
	 *
	 * @var Proteside_License
	 */
	private $license;

	/**
	 * API client.
	 *
	 * @var Proteside_Api_Client
	 */
	private $api;

	/**
	 * Constructor.
	 *
	 * @param Proteside_License    $license License state.
	 * @param Proteside_Api_Client $api     API client.
	 */
	public function __construct( Proteside_License $license, Proteside_Api_Client $api ) {
		$this->license = $license;
		$this->api     = $api;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_filter( 'cron_schedules', array( $this, 'add_schedules' ) );
		add_action( self::HOOK, array( $this, 'run' ) );
		// Self-heal the schedule (e.g. after the plugin is reactivated).
		add_action( 'admin_init', array( $this, 'ensure_scheduled' ) );
	}

	/**
	 * Plugin settings (raw option; defaults are not needed here).
	 *
	 * @return array
	 */
	private function settings() {
		$s = get_option( 'proteside_settings', array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Schedule the event if a key exists and nothing is scheduled yet. Cheap:
	 * only a scheduled-hook lookup on admin page loads.
	 */
	public function ensure_scheduled() {
		$s = $this->settings();
		if ( empty( $s['sdk_key'] ) ) {
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, $this->recurrence_from_settings(), self::HOOK );
		}
	}

	/**
	 * Add a 6-hour schedule (12h/24h are WordPress built-ins).
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function add_schedules( $schedules ) {
		if ( ! isset( $schedules['proteside_sixhours'] ) ) {
			$schedules['proteside_sixhours'] = array(
				'interval' => 6 * HOUR_IN_SECONDS,
				'display'  => __( 'Every 6 hours (Proteside)', 'proteside-for-woocommerce' ),
			);
		}
		return $schedules;
	}

	/**
	 * Resolve the configured recurrence.
	 *
	 * @return string
	 */
	public function recurrence_from_settings() {
		$s        = $this->settings();
		$interval = isset( $s['revalidate_interval'] ) ? $s['revalidate_interval'] : 'twicedaily';
		$allowed  = array( 'proteside_sixhours', 'twicedaily', 'daily' );
		return in_array( $interval, $allowed, true ) ? $interval : 'twicedaily';
	}

	/**
	 * Clear and (if a key is present) reschedule the event.
	 */
	public function reschedule() {
		$this->clear();

		$s = $this->settings();
		if ( empty( $s['sdk_key'] ) ) {
			return;
		}
		wp_schedule_event( time() + MINUTE_IN_SECONDS, $this->recurrence_from_settings(), self::HOOK );
	}

	/**
	 * Unschedule all occurrences.
	 */
	public function clear() {
		$timestamp = wp_next_scheduled( self::HOOK );
		while ( false !== $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
			$timestamp = wp_next_scheduled( self::HOOK );
		}
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Cron callback: revalidate entitlement and inline config.
	 */
	public function run() {
		$s = $this->settings();
		if ( empty( $s['sdk_key'] ) ) {
			return;
		}
		$this->revalidate( $s['sdk_key'] );
	}

	/**
	 * One full revalidation cycle (status first, then remote config):
	 *  1. GET /api/sdk/status → decision;
	 *  2. when the store is entitled (active/grace), GET /api/sdk/config →
	 *     filtered rules + GTM containers + channel, cached in the license option.
	 *
	 * @param string $key SDK key.
	 * @return array The resulting license state.
	 */
	public function revalidate( $key ) {
		if ( false !== get_transient( self::LOCK ) ) {
			return $this->license->get();
		}
		set_transient( self::LOCK, 1, 30 );

		$state = $this->license->update_from_api(
			$this->api->check_status( $key, array( 'site' => home_url( '/' ) ) )
		);

		if ( in_array( $state['status'], array( 'active', 'grace' ), true ) ) {
			$state = $this->license->update_from_config( $this->api->fetch_config( $key ) );
		}

		delete_transient( self::LOCK );
		return $state;
	}
}
