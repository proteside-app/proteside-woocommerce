<?php
/**
 * Plugin bootstrap / service container.
 *
 * @package Proteside_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires all modules together and exposes them on a singleton.
 */
class Proteside_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Proteside_Plugin|null
	 */
	private static $instance = null;

	/**
	 * License state manager.
	 *
	 * @var Proteside_License
	 */
	public $license;

	/**
	 * API client.
	 *
	 * @var Proteside_Api_Client
	 */
	public $api;

	/**
	 * Page matcher.
	 *
	 * @var Proteside_Page_Matcher
	 */
	public $matcher;

	/**
	 * Script injector.
	 *
	 * @var Proteside_Injector
	 */
	public $injector;

	/**
	 * Cron manager.
	 *
	 * @var Proteside_Cron
	 */
	public $cron;

	/**
	 * Settings screen.
	 *
	 * @var Proteside_Settings
	 */
	public $settings;

	/**
	 * Get / build the singleton.
	 *
	 * @return Proteside_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->init();
		}
		return self::$instance;
	}

	/**
	 * Wire everything up.
	 */
	private function init() {
		// Translations come from translate.wordpress.org language packs, which
		// WordPress loads just in time (no load_plugin_textdomain() needed).
		$wc_active = class_exists( 'WooCommerce' );

		$this->license  = new Proteside_License();
		$this->api      = new Proteside_Api_Client();
		$this->matcher  = new Proteside_Page_Matcher();
		$this->cron     = new Proteside_Cron( $this->license, $this->api );
		$this->injector = new Proteside_Injector( $this->license, $this->matcher );
		$this->settings = new Proteside_Settings( $this->license, $this->api, $this->cron, $this->injector, $wc_active );

		// Admin surface + cron are always available (the settings screen shows
		// guidance even when WooCommerce is missing).
		$this->settings->register();
		$this->cron->register();

		// Front-end hooks are always registered but gate themselves at runtime
		// on license state and page match (login + custom URLs work without WC).
		$this->injector->register();
	}

	/**
	 * Activation hook. Nothing destructive; the cron is scheduled once a key
	 * is saved (see Proteside_Cron::reschedule()).
	 */
	public static function on_activate() {
		// Intentionally minimal. Defaults are applied lazily on read.
	}

	/**
	 * Deactivation hook. Clear the scheduled revalidation and its lock.
	 */
	public static function on_deactivate() {
		$timestamp = wp_next_scheduled( Proteside_Cron::HOOK );
		while ( false !== $timestamp ) {
			wp_unschedule_event( $timestamp, Proteside_Cron::HOOK );
			$timestamp = wp_next_scheduled( Proteside_Cron::HOOK );
		}
		wp_clear_scheduled_hook( Proteside_Cron::HOOK );
		delete_transient( Proteside_Cron::LOCK );
	}
}
