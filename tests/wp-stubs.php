<?php
/**
 * Minimal WordPress stand-ins so the plugin classes can be loaded by plain
 * PHP in tests/. Only what the tested code paths touch. Not for production.
 *
 * @package Proteside_For_WooCommerce
 */

define( 'PROTESIDE_TESTING', true );
define( 'ABSPATH', dirname( __DIR__ ) . '/proteside-for-woocommerce/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'PROTESIDE_VERSION', '1.1.0-test' );
define( 'PROTESIDE_FILE', dirname( __DIR__ ) . '/proteside-for-woocommerce/proteside-for-woocommerce.php' );
define( 'PROTESIDE_DIR', dirname( __DIR__ ) . '/proteside-for-woocommerce/' );
define( 'PROTESIDE_URL', 'https://store.test/wp-content/plugins/proteside-for-woocommerce/' );
define( 'PROTESIDE_API_BASE', 'https://app.proteside.com/api/sdk' );
define( 'PROTESIDE_CDN_BASE', 'https://cdn.proteside.com/v1' );

$GLOBALS['ps_options']    = array();
$GLOBALS['ps_transients'] = array();
$GLOBALS['ps_flags']      = array(
	'is_admin'   => false,
	'doing_ajax' => false,
	'is_feed'    => false,
);

function get_option( $key, $default_value = false ) {
	return array_key_exists( $key, $GLOBALS['ps_options'] ) ? $GLOBALS['ps_options'][ $key ] : $default_value;
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['ps_options'][ $key ] = $value;
	return true;
}
function delete_option( $key ) {
	unset( $GLOBALS['ps_options'][ $key ] );
	return true;
}
function get_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['ps_transients'] ) ? $GLOBALS['ps_transients'][ $key ] : false;
}
function set_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['ps_transients'][ $key ] = $value;
	return true;
}
function delete_transient( $key ) {
	unset( $GLOBALS['ps_transients'][ $key ] );
	return true;
}
function wp_parse_args( $args, $defaults = array() ) {
	if ( is_object( $args ) ) {
		$args = get_object_vars( $args );
	}
	if ( ! is_array( $args ) ) {
		$args = array();
	}
	return array_merge( $defaults, $args );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( $url ) {
	return (string) $url;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function apply_filters( $tag, $value ) {
	return $value;
}
function add_action() {}
function add_filter() {}
function __( $text, $domain = null ) {
	return $text;
}
function is_admin() {
	return $GLOBALS['ps_flags']['is_admin'];
}
function wp_doing_ajax() {
	return $GLOBALS['ps_flags']['doing_ajax'];
}
function wp_is_json_request() {
	return false;
}
function is_feed() {
	return $GLOBALS['ps_flags']['is_feed'];
}
function is_robots() {
	return false;
}
function is_embed() {
	return false;
}
function wp_unslash( $value ) {
	return $value;
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}
function home_url( $path = '' ) {
	return 'https://store.test' . $path;
}
/**
 * Attribute serialization as WordPress 7.1 prints it (sorted names, true = boolean attribute).
 *
 * @param array $attributes name => value|true.
 * @return string
 */
function ps_script_attrs( array $attributes ) {
	ksort( $attributes );
	$out = '';
	foreach ( $attributes as $name => $value ) {
		$out .= true === $value ? ' ' . $name : ' ' . $name . '="' . esc_attr( $value ) . '"';
	}
	return $out;
}
function wp_get_inline_script_tag( $data, $attributes = array() ) {
	return '<script' . ps_script_attrs( $attributes ) . ">\n" . trim( $data, "\n\r " ) . "\n</script>\n";
}
function wp_get_script_tag( $attributes ) {
	return '<script' . ps_script_attrs( $attributes ) . "></script>\n";
}
function wp_print_inline_script_tag( $data, $attributes = array() ) {
	echo wp_get_inline_script_tag( $data, $attributes );
}
function wp_print_script_tag( $attributes ) {
	echo wp_get_script_tag( $attributes );
}

require_once dirname( __DIR__ ) . '/proteside-for-woocommerce/includes/class-proteside-snippet.php';
require_once dirname( __DIR__ ) . '/proteside-for-woocommerce/includes/class-proteside-license.php';
require_once dirname( __DIR__ ) . '/proteside-for-woocommerce/includes/class-proteside-page-matcher.php';
require_once dirname( __DIR__ ) . '/proteside-for-woocommerce/includes/class-proteside-injector.php';
require_once dirname( __DIR__ ) . '/proteside-for-woocommerce/includes/class-proteside-settings.php';

$GLOBALS['ps_passed'] = 0;

/**
 * Minimal assertion helper.
 *
 * @param bool   $cond  Condition.
 * @param string $label Description.
 */
function ps_assert( $cond, $label ) {
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$label}\n" );
		exit( 1 );
	}
	++$GLOBALS['ps_passed'];
	echo "ok   {$label}\n";
}
