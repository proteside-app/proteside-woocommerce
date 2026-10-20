<?php
/**
 * Checks the tags Proteside_Injector emits (inline bootstrapper first, then async shield.js) and the strict
 * output-buffer insertion.
 *
 * Run: php tests/injector-test.php
 *
 * @package Proteside_For_WooCommerce
 */

require_once __DIR__ . '/wp-stubs.php';

$key = 'pk_live_3f9c1a7b2e4d6f8a0c1e3b5d7f9a1c3e';

// No WooCommerce in this harness, so target the page through a custom URL pattern.
$_SERVER['REQUEST_URI'] = '/checkout/';
update_option(
	'proteside_settings',
	array(
		'sdk_key'         => $key,
		'pages'           => array( 'custom_urls' => '/checkout/*' ),
		'channel'         => 'auto',
		'inline_rules'    => 1,
		'strict_position' => 1,
		'calibration'     => 30,
	)
);
update_option(
	'proteside_license',
	array(
		'status'            => 'active',
		'definitive_status' => 'active',
		'active'            => true,
		'last_success_at'   => time() - 60,
		'cdn_base'          => 'https://cdn.proteside.com/v1',
		'channel'           => 'latest',
		'inline_rules'      => array( array( 'type' => 'block', 'target' => 'domain', 'value' => 'evil.example' ) ),
		'inline_gtm'        => array( 'GTM-ABCDE' ),
	)
);

$license  = new Proteside_License();
$matcher  = new Proteside_Page_Matcher();
$injector = new Proteside_Injector( $license, $matcher );

// Channel + URL.
ps_assert( 'latest' === $injector->effective_channel(), 'channel auto follows the dashboard (latest)' );
ps_assert( 'https://cdn.proteside.com/v1/latest/shield.js' === $injector->shield_src(), 'shield URL for latest channel' );

// Tags.
$inline = $injector->inline_tag();
ps_assert( 0 === strpos( $inline, '<script data-cfasync="false" data-no-optimize="1" data-nowprocket data-pagespeed-no-defer>' . "\n" . '"use strict";window.__PROTE_INLINE__={' ), 'inline tag: anti-optimizer attrs, no async/defer/src, config inside the same tag' );
ps_assert( false === strpos( $inline, ' async' ) && false === strpos( $inline, ' defer' ) && false === strpos( $inline, ' src=' ) && false === strpos( $inline, 'type="module"' ), 'inline tag is synchronous and inline' );
ps_assert( substr( $inline, -10 ) === "</script>\n", 'inline tag closes properly' );

$body = $injector->inline_script_body();
ps_assert( '<script data-cfasync="false" data-no-optimize="1" data-nowprocket data-pagespeed-no-defer>' . "\n" . trim( $body ) . "\n</script>\n" === $inline, 'inline tag is built by wp_get_inline_script_tag() from inline_script_body()' );
ps_assert( Proteside_Snippet::csp_hash( "\n" . trim( $body ) . "\n" ) === $injector->inline_csp_hash(), 'CSP hash covers the body exactly as printed' );

$shield = $injector->shield_tag();
ps_assert( '<script async data-api="https://app.proteside.com/api/sdk" data-calibration="30" data-key="' . $key . '" src="https://cdn.proteside.com/v1/latest/shield.js"></script>' . "\n" === $shield, 'shield tag: async + src + data-key + data-api + data-calibration only' );
ps_assert( false === strpos( $shield, 'data-safe-url' ) && false === strpos( $shield, 'data-mode' ) && false === strpos( $shield, 'data-channel' ), 'shield tag carries no badge/mode/channel attributes' );

$snippet = $injector->snippet_html();
ps_assert( 0 === strpos( $snippet, "<!-- Proteside Start -->\n<script data-cfasync" ), 'snippet starts with the Start comment then the bootstrapper' );
ps_assert( "<!-- Proteside Start -->\n" . $inline . $shield . "<!-- Proteside End -->\n" === $snippet, 'snippet is exactly the two tags between the comments' );
ps_assert( strpos( $snippet, '<script async' ) > strpos( $snippet, '</script>' ), 'bootstrapper tag comes before shield.js' );
ps_assert( substr( $snippet, -23 ) === "<!-- Proteside End -->\n", 'snippet ends with the End comment' );

// Strict buffer insertion.
$html = "<!DOCTYPE html>\n<html lang=\"pt-BR\">\n<head>\n<meta charset=\"UTF-8\">\n<script>var themeFirst=1;</script>\n</head>\n<body><head>decoy</head></body></html>";
$out  = $injector->inject_into_buffer( $html );
$pos  = strpos( $out, '<!-- Proteside Start -->' );
ps_assert( false !== $pos && $pos < strpos( $out, '<meta charset' ), 'strict: snippet inserted before the first <meta>' );
ps_assert( strpos( $out, '<!-- Proteside Start -->' ) < strpos( $out, 'var themeFirst' ), 'strict: snippet precedes the theme script' );
ps_assert( 1 === substr_count( $out, '<!-- Proteside Start -->' ), 'strict: inserted exactly once (first <head> only)' );
ps_assert( substr( $out, 0, strpos( $out, "<head>\n<!-- Proteside Start" ) + 6 ) === "<!DOCTYPE html>\n<html lang=\"pt-BR\">\n<head>", 'strict: insertion is right after the opening <head>' );

$out2 = $injector->inject_into_buffer( $out );
ps_assert( $out === $out2, 'strict: re-processing already-injected HTML does not duplicate' );

$html_attr = '<html><HEAD class="x" data-y="1"><title>t</title></HEAD></html>';
$out3      = $injector->inject_into_buffer( $html_attr );
ps_assert( 0 === strpos( $out3, "<html><HEAD class=\"x\" data-y=\"1\">\n<!-- Proteside Start -->" ), 'strict: <head …> with attributes / uppercase handled' );

$no_head = '<html><body>no head here</body></html>';
$out4    = $injector->inject_into_buffer( $no_head );
ps_assert( 0 === strpos( $out4, "<html>\n<!-- Proteside Start -->" ), 'strict: falls back to right after <html> when no <head>' );

ps_assert( '' === $injector->inject_into_buffer( '' ), 'strict: empty buffer untouched' );

// Inline rules disabled => plain bootstrapper, published CSP hash.
$settings                 = get_option( 'proteside_settings' );
$settings['inline_rules'] = 0;
update_option( 'proteside_settings', $settings );
$injector2 = new Proteside_Injector( $license, $matcher );
ps_assert( 0 === strpos( $injector2->inline_script_body(), '"use strict";var __ProteBoots' ), 'inline rules off => plain bootstrapper' );
ps_assert( 'sha256-t2ypUgwBPt6N82k2gXq5D5ZHIdxOXxhj6ZISJatVbg8=' === Proteside_Snippet::csp_hash( $injector2->inline_script_body() ), 'inline rules off => published CSP hash' );

// Login page: same two tags, printed through the WordPress script tag API.
$settings['pages']['login'] = 1;
update_option( 'proteside_settings', $settings );
ob_start();
( new Proteside_Injector( $license, $matcher ) )->maybe_inject_login();
$login = ob_get_clean();
ps_assert( 0 === strpos( $login, "<!-- Proteside Start -->\n<script data-cfasync" ) && false !== strpos( $login, '<script async data-api=' ) && substr( $login, -23 ) === "<!-- Proteside End -->\n", 'login page: bootstrapper, shield.js and both comments' );

// CDN base reported by the API is only trusted on https Proteside domains.
$lic_state             = get_option( 'proteside_license' );
$lic_state['cdn_base'] = 'https://evil.example/v1';
update_option( 'proteside_license', $lic_state );
ps_assert( 'https://cdn.proteside.com/v1/latest/shield.js' === ( new Proteside_Injector( $license, $matcher ) )->shield_src(), 'stored untrusted CDN base falls back to the Proteside CDN' );
$lic_state['cdn_base'] = 'https://cdn.proteside.com/v1';
update_option( 'proteside_license', $lic_state );

// Manual channel override.
$settings['channel'] = 'stable';
update_option( 'proteside_settings', $settings );
$injector3 = new Proteside_Injector( $license, $matcher );
ps_assert( 'https://cdn.proteside.com/v1/shield.js' === $injector3->shield_src(), 'manual stable overrides dashboard latest' );

// Not entitled => buffer untouched (snippet_html still builds, but maybe_start_buffering gates; emulate the gate).
update_option(
	'proteside_license',
	array(
		'status'            => 'suspended',
		'definitive_status' => 'suspended',
		'last_success_at'   => time() - 60,
	)
);
ps_assert( false === ( new Proteside_License() )->is_active_for_injection(), 'suspended license => no injection decision' );

// Page matcher: custom URL patterns.
$m = new Proteside_Page_Matcher();
ps_assert( true === $m->should_inject_here( array( 'pages' => array( 'custom_urls' => "/promo/*\n/checkout/*" ) ) ), 'custom pattern with wildcard matches /checkout/' );
$_SERVER['REQUEST_URI'] = '/shop/?x=1';
$m2                     = new Proteside_Page_Matcher();
ps_assert( false === $m2->should_inject_here( array( 'pages' => array( 'custom_urls' => '/checkout/*' ) ) ), 'non-matching path is rejected' );
$m3 = new Proteside_Page_Matcher();
ps_assert( true === $m3->should_inject_here( array( 'pages' => array( 'custom_urls' => 'shop' ) ) ), 'plain substring pattern matches' );

echo "\nAll {$GLOBALS['ps_passed']} assertions passed.\n";
