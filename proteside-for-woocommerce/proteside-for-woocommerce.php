<?php
/**
 * Plugin Name:          Proteside for WooCommerce
 * Plugin URI:           https://docs.proteside.com/en/docs/integration/platforms
 * Description:          Helps you meet PCI DSS 4.0 requirements 6.4.3 and 11.6.1 by loading the Proteside client-side protection on your payment pages.
 * Version:              1.1.2
 * Requires at least:    6.7
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 7.1
 * WC tested up to:      11.2
 * Author:               Proteside
 * Author URI:           https://proteside.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          proteside-for-woocommerce
 *
 * @package Proteside_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'PROTESIDE_VERSION', '1.1.2' );
define( 'PROTESIDE_FILE', __FILE__ );
define( 'PROTESIDE_DIR', plugin_dir_path( __FILE__ ) );
define( 'PROTESIDE_URL', plugin_dir_url( __FILE__ ) );
define( 'PROTESIDE_MIN_WC', '7.1' );
define( 'PROTESIDE_API_BASE', 'https://app.proteside.com/api/sdk' );
define( 'PROTESIDE_CDN_BASE', 'https://cdn.proteside.com/v1' );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS)
 * and the Cart/Checkout Blocks. This plugin does not touch order storage, so it
 * is trivially compatible; declaring it removes the incompatibility warning.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PROTESIDE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PROTESIDE_FILE, true );
		}
	}
);

require_once PROTESIDE_DIR . 'includes/class-proteside-snippet.php';
require_once PROTESIDE_DIR . 'includes/class-proteside-license.php';
require_once PROTESIDE_DIR . 'includes/class-proteside-api-client.php';
require_once PROTESIDE_DIR . 'includes/class-proteside-page-matcher.php';
require_once PROTESIDE_DIR . 'includes/class-proteside-injector.php';
require_once PROTESIDE_DIR . 'includes/class-proteside-cron.php';
require_once PROTESIDE_DIR . 'includes/class-proteside-settings.php';
require_once PROTESIDE_DIR . 'includes/class-proteside-plugin.php';

add_action( 'plugins_loaded', array( 'Proteside_Plugin', 'instance' ) );

register_activation_hook( __FILE__, array( 'Proteside_Plugin', 'on_activate' ) );
register_deactivation_hook( __FILE__, array( 'Proteside_Plugin', 'on_deactivate' ) );
