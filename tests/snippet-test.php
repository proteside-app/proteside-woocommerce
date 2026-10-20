<?php
/**
 * Plain-PHP checks for Proteside_Snippet (no WordPress, no PHPUnit).
 *
 * Run from anywhere:
 *   php tests/snippet-test.php
 *
 * Exits 1 on the first failed assertion.
 *
 * @package Proteside_For_WooCommerce
 */

define( 'PROTESIDE_TESTING', true );
define( 'ABSPATH', dirname( __DIR__ ) . '/proteside-for-woocommerce/' );

require_once dirname( __DIR__ ) . '/proteside-for-woocommerce/includes/class-proteside-snippet.php';
require_once dirname( __DIR__ ) . '/proteside-for-woocommerce/includes/class-proteside-api-client.php';

$passed = 0;

/**
 * Minimal assertion helper.
 *
 * @param bool   $cond  Condition.
 * @param string $label Description.
 */
function ps_assert( $cond, $label ) {
	global $passed;
	if ( ! $cond ) {
		fwrite( STDERR, "FAIL: {$label}\n" );
		exit( 1 );
	}
	++$passed;
	echo "ok   {$label}\n";
}

$bootstrapper_file = dirname( __DIR__ ) . '/proteside-for-woocommerce/assets/bootstrapper/bootstrapper.min.js';
$bootstrapper      = file_get_contents( $bootstrapper_file );
ps_assert( is_string( $bootstrapper ) && '' !== $bootstrapper, 'bundled bootstrapper.min.js is readable' );
ps_assert( 0 === strpos( $bootstrapper, '"use strict";var __ProteBoots' ), 'bundled bootstrapper starts with "use strict";var __ProteBoots' );

$version = trim( (string) file_get_contents( dirname( __DIR__ ) . '/proteside-for-woocommerce/assets/bootstrapper/VERSION' ) );
ps_assert( '1.1.3' === $version, 'bundled bootstrapper VERSION is 1.1.3' );

// CSP hash of the untouched bootstrapper must match the published hash.
ps_assert(
	'sha256-t2ypUgwBPt6N82k2gXq5D5ZHIdxOXxhj6ZISJatVbg8=' === Proteside_Snippet::csp_hash( $bootstrapper ),
	'CSP hash of bootstrapper.min.js 1.1.3 matches the published hash'
);

// 1. No rules, no GTM: output is the plain bootstrapper.
$plain = Proteside_Snippet::compose( $bootstrapper, array(), array() );
ps_assert( 0 === strpos( $plain, '"use strict";var __ProteBoots' ), 'compose() without config starts with "use strict";var __ProteBoots' );
ps_assert( false === strpos( $plain, 'window.__PROTE_INLINE__={' ), 'compose() without config emits no window.__PROTE_INLINE__ assignment' );
ps_assert( $plain === $bootstrapper, 'compose() without config returns the bootstrapper byte for byte' );
ps_assert( Proteside_Snippet::csp_hash( $plain ) === 'sha256-t2ypUgwBPt6N82k2gXq5D5ZHIdxOXxhj6ZISJatVbg8=', 'emitted plain script keeps the published CSP hash' );

// 2. Raw API payload with junk mixed in.
$raw_rules = array(
	array( 'type' => 'block', 'target' => 'domain', 'value' => 'evil.example' ),
	array( 'type' => 'allow', 'target' => 'src', 'value' => 'https://cdn.good.example/a.js' ),
	array( 'type' => 'block', 'target' => 'hash', 'value' => 'abc123' ),
	array( 'type' => 'monitor', 'target' => 'domain', 'value' => 'ignored.example' ), // bad type.
	array( 'type' => 'block', 'target' => 'regex', 'value' => '.*' ),                 // bad target.
	array( 'type' => 'block', 'target' => 'domain', 'value' => '' ),                  // empty value.
	array( 'type' => 'block', 'target' => 'domain', 'value' => 42 ),                  // non-string.
	array( 'type' => 'block', 'target' => 'domain' ),                                 // missing value.
	'not-an-array',
	array( 'type' => 'block', 'target' => 'src', 'value' => '</script><script>alert(1)</script>', 'extra' => 'dropped' ),
);
$raw_gtm   = array( 'GTM-ABC123', 'gtm-lower', 'GTM-ABC', 'GTM-ABC123', 'UA-12345', 123, 'GTM-ZZZZZZZZZZ', 'GTM-TOOLONGIDXYZ' );

$rules = Proteside_Snippet::filter_rules( $raw_rules );
$gtm   = Proteside_Snippet::filter_gtm( $raw_gtm );

ps_assert( 4 === count( $rules ), 'filter_rules() keeps exactly the 4 valid rules' );
ps_assert( array( 'type', 'target', 'value' ) === array_keys( $rules[3] ), 'filter_rules() strips unknown keys' );
ps_assert( array( 'GTM-ABC123', 'GTM-ZZZZZZZZZZ' ) === $gtm, 'filter_gtm() keeps valid IDs, de-duplicated, order preserved' );
ps_assert( Proteside_Api_Client::is_valid_key_format( 'pk_live_' . str_repeat( 'a', 32 ) ), 'pk_live_ + 32 hex is a valid key' );
ps_assert( ! Proteside_Api_Client::is_valid_key_format( 'pk_live_' . str_repeat( 'a', 32 ) . "\n" ), 'key with a trailing newline is rejected' );

$with = Proteside_Snippet::compose( $bootstrapper, $raw_rules, $raw_gtm );
ps_assert( 0 === strpos( $with, '"use strict";window.__PROTE_INLINE__={' ), 'compose() with config starts with "use strict";window.__PROTE_INLINE__={' );
ps_assert( 1 === substr_count( $with, '"use strict";' ), 'compose() keeps a single "use strict" directive' );
ps_assert( false !== strpos( $with, '};var __ProteBoots=' ), 'compose() continues with the rest of the bootstrapper in the same body' );
ps_assert( false === strpos( $with, '</script' ), 'compose() escapes < so the script tag cannot be closed from a rule value' );
ps_assert( false !== strpos( $with, chr( 92 ) . 'u003C/script' ), 'compose() escapes < as backslash-u003C' );

// The assignment must be strict JSON with exactly rules + gtm.
if ( preg_match( '/^"use strict";window\.__PROTE_INLINE__=(\{.*?\});var __ProteBoots=/', $with, $m ) ) {
	$decoded = json_decode( $m[1], true );
	ps_assert( is_array( $decoded ) && array( 'rules', 'gtm' ) === array_keys( $decoded ), 'inline payload is strict JSON with keys rules, gtm' );
	ps_assert( 4 === count( $decoded['rules'] ) && 2 === count( $decoded['gtm'] ), 'inline payload carries the filtered lists' );
	ps_assert( '</script><script>alert(1)</script>' === $decoded['rules'][3]['value'], 'escaped value round-trips through JSON unchanged' );
} else {
	ps_assert( false, 'inline assignment matches the expected shape' );
}

// 3. Only invalid entries: no assignment at all.
$none = Proteside_Snippet::compose(
	$bootstrapper,
	array( array( 'type' => 'monitor', 'target' => 'domain', 'value' => 'x' ) ),
	array( 'UA-1' )
);
ps_assert( $none === $plain, 'compose() with only-invalid config emits no assignment' );
ps_assert( '' === Proteside_Snippet::inline_json( array(), array() ), 'inline_json() returns empty string for empty lists' );

// 4. GTM only.
$gtm_only = Proteside_Snippet::compose( $bootstrapper, array(), array( 'GTM-ABCD' ) );
ps_assert( 0 === strpos( $gtm_only, '"use strict";window.__PROTE_INLINE__={"rules":[],"gtm":["GTM-ABCD"]};var __ProteBoots' ), 'compose() with GTM only emits rules:[] and the container' );

// 5. Empty bootstrapper never emits anything.
ps_assert( '' === Proteside_Snippet::compose( '', $raw_rules, $raw_gtm ), 'compose() with empty bootstrapper returns empty string' );

// 6. Channel / URL resolution (stable → /v1/shield.js, latest → /v1/latest/shield.js; auto follows the channel returned by the API).
ps_assert( 'stable' === Proteside_Snippet::resolve_channel( 'auto', null ), 'channel auto + no dashboard value = stable' );
ps_assert( 'latest' === Proteside_Snippet::resolve_channel( 'auto', 'latest' ), 'channel auto follows dashboard latest' );
ps_assert( 'stable' === Proteside_Snippet::resolve_channel( 'auto', 'weird' ), 'channel auto ignores unknown dashboard value' );
ps_assert( 'stable' === Proteside_Snippet::resolve_channel( 'stable', 'latest' ), 'manual stable overrides dashboard' );
ps_assert( 'latest' === Proteside_Snippet::resolve_channel( 'latest', 'stable' ), 'manual latest overrides dashboard' );
ps_assert( 'https://cdn.proteside.com/v1/shield.js' === Proteside_Snippet::shield_url( 'stable', 'https://cdn.proteside.com/v1' ), 'stable shield URL' );
ps_assert( 'https://cdn.proteside.com/v1/latest/shield.js' === Proteside_Snippet::shield_url( 'latest', 'https://cdn.proteside.com/v1/' ), 'latest shield URL (trailing slash tolerated)' );
ps_assert( 'https://cdn.proteside.com/v1/shield.js' === Proteside_Snippet::shield_url( 'stable', '' ), 'empty CDN base falls back to the default' );

// CDN base allow-list.
ps_assert( true === Proteside_Snippet::is_trusted_cdn_base( 'https://cdn.proteside.com/v1' ), 'trusted: cdn.proteside.com over https' );
ps_assert( true === Proteside_Snippet::is_trusted_cdn_base( 'https://proteside.com/cdn' ), 'trusted: apex proteside.com' );
ps_assert( false === Proteside_Snippet::is_trusted_cdn_base( 'http://cdn.proteside.com/v1' ), 'untrusted: plain http' );
ps_assert( false === Proteside_Snippet::is_trusted_cdn_base( 'https://evil.example/v1' ), 'untrusted: other domain' );
ps_assert( false === Proteside_Snippet::is_trusted_cdn_base( 'https://cdn.proteside.com.evil.example/v1' ), 'untrusted: proteside.com as a prefix of another domain' );
ps_assert( false === Proteside_Snippet::is_trusted_cdn_base( 'https://evilproteside.com/v1' ), 'untrusted: lookalike domain' );
ps_assert( false === Proteside_Snippet::is_trusted_cdn_base( 'https://user:pw@cdn.proteside.com/v1' ), 'untrusted: credentials in URL' );
ps_assert( 'https://cdn.proteside.com/v1/shield.js' === Proteside_Snippet::shield_url( 'stable', 'https://evil.example/v1' ), 'untrusted CDN base falls back to the default' );

// Script body extraction for the CSP hash.
ps_assert( "\nvar a=1;\n" === Proteside_Snippet::script_body_of_tag( "<script data-x=\"1\">\nvar a=1;\n</script>\n" ), 'script body extracted between the tags' );
ps_assert( '' === Proteside_Snippet::script_body_of_tag( '' ), 'no tag => empty body' );

echo "\nAll {$passed} assertions passed.\n";
exit( 0 );
