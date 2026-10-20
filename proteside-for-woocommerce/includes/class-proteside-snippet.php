<?php
/**
 * Pure helpers that build the Proteside tags: inline-config filtering, the
 * bootstrapper + `window.__PROTE_INLINE__` composition and the shield.js URL
 * for a release channel.
 *
 * This class has no hard WordPress dependencies on purpose so it can be
 * exercised by a plain PHP script (see tests/snippet-test.php, which defines
 * ABSPATH). The composition mirrors `bootstrapperScript()` in the Proteside
 * dashboard byte for byte.
 *
 * @package Proteside_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Snippet composition helpers.
 */
class Proteside_Snippet {

	/**
	 * The directive the minified bootstrapper starts with. The inline config
	 * assignment is inserted right after it, inside the same <script>.
	 */
	const USE_STRICT = '"use strict";';

	/**
	 * Allowed rule types / targets (anything else is dropped before embedding).
	 */
	const RULE_TYPES   = array( 'block', 'allow' );
	const RULE_TARGETS = array( 'domain', 'src', 'hash' );

	/**
	 * Keep only well-formed rules: type in {block, allow}, target in
	 * {domain, src, hash}, non-empty string value. Output is a list of
	 * `array( 'type', 'target', 'value' )` with exactly those keys.
	 *
	 * @param mixed $rules Raw `rules` from /api/sdk/config.
	 * @return array
	 */
	public static function filter_rules( $rules ) {
		$out = array();
		if ( ! is_array( $rules ) ) {
			return $out;
		}
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$type   = isset( $rule['type'] ) ? $rule['type'] : null;
			$target = isset( $rule['target'] ) ? $rule['target'] : null;
			$value  = isset( $rule['value'] ) ? $rule['value'] : null;

			if ( ! is_string( $type ) || ! in_array( $type, self::RULE_TYPES, true ) ) {
				continue;
			}
			if ( ! is_string( $target ) || ! in_array( $target, self::RULE_TARGETS, true ) ) {
				continue;
			}
			if ( ! is_string( $value ) || '' === trim( $value ) ) {
				continue;
			}
			$out[] = array(
				'type'   => $type,
				'target' => $target,
				'value'  => $value,
			);
		}
		return $out;
	}

	/**
	 * Keep only valid GTM container IDs (`GTM-` + 4..10 uppercase alphanumerics),
	 * de-duplicated, order preserved.
	 *
	 * @param mixed $containers Raw `gtmContainers` from /api/sdk/config.
	 * @return array List of strings.
	 */
	public static function filter_gtm( $containers ) {
		$out = array();
		if ( ! is_array( $containers ) ) {
			return $out;
		}
		foreach ( $containers as $id ) {
			if ( ! is_string( $id ) ) {
				continue;
			}
			$id = trim( $id );
			if ( ! preg_match( '/^GTM-[A-Z0-9]{4,10}$/D', $id ) ) {
				continue;
			}
			if ( ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * JSON for the `window.__PROTE_INLINE__` assignment, or an empty string
	 * when both filtered lists are empty (then no assignment is emitted).
	 *
	 * `<` is escaped as \u003C so the payload can never close the script tag.
	 *
	 * @param array $rules Already-filtered rules.
	 * @param array $gtm   Already-filtered GTM IDs.
	 * @return string
	 */
	public static function inline_json( array $rules, array $gtm ) {
		if ( empty( $rules ) && empty( $gtm ) ) {
			return '';
		}
		$payload = array(
			'rules' => array_values( $rules ),
			'gtm'   => array_values( $gtm ),
		);
		$flags   = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES;
		$json    = function_exists( 'wp_json_encode' )
			? wp_json_encode( $payload, $flags )
			: json_encode( $payload, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- plain-PHP test runs only.
		return is_string( $json ) ? $json : '';
	}

	/**
	 * Compose the full inline script body.
	 *
	 * With rules and/or GTM containers:
	 *   "use strict";window.__PROTE_INLINE__={"rules":[…],"gtm":[…]};var __ProteBoots=…
	 * Without:
	 *   "use strict";var __ProteBoots=…  (the bootstrapper untouched)
	 *
	 * @param string $bootstrapper_js Contents of bootstrapper.min.js.
	 * @param array  $rules           Raw or filtered rules (filtered again here).
	 * @param array  $gtm             Raw or filtered GTM IDs (filtered again here).
	 * @return string
	 */
	public static function compose( $bootstrapper_js, array $rules = array(), array $gtm = array() ) {
		// Keep the file bytes untouched (including its trailing newline) so the
		// CSP hash of what we emit equals the hash of bootstrapper.min.js.
		$js = (string) $bootstrapper_js;
		if ( '' === trim( $js ) ) {
			return '';
		}

		$json = self::inline_json( self::filter_rules( $rules ), self::filter_gtm( $gtm ) );
		if ( '' === $json ) {
			return $js;
		}

		$assignment = 'window.__PROTE_INLINE__=' . $json . ';';

		if ( 0 === strpos( $js, self::USE_STRICT ) ) {
			return self::USE_STRICT . $assignment . substr( $js, strlen( self::USE_STRICT ) );
		}

		// Unexpected build without the directive: still keep everything in one tag.
		return $assignment . $js;
	}

	/**
	 * Resolve the effective release channel.
	 *
	 * @param string      $setting   Plugin setting: auto | stable | latest.
	 * @param string|null $dashboard Channel reported by /api/sdk/config (may be empty).
	 * @return string stable | latest
	 */
	public static function resolve_channel( $setting, $dashboard = null ) {
		$setting = is_string( $setting ) ? strtolower( trim( $setting ) ) : 'auto';
		if ( 'stable' === $setting || 'latest' === $setting ) {
			return $setting;
		}
		$dashboard = is_string( $dashboard ) ? strtolower( trim( $dashboard ) ) : '';
		if ( 'latest' === $dashboard ) {
			return 'latest';
		}
		return 'stable';
	}

	/**
	 * The shield.js URL for a channel (stable → /v1/shield.js, latest → /v1/latest/shield.js).
	 *
	 * @param string $channel  stable | latest.
	 * @param string $cdn_base CDN base, e.g. https://cdn.proteside.com/v1.
	 * @return string
	 */
	public static function shield_url( $channel, $cdn_base ) {
		$base = rtrim( (string) $cdn_base, '/' );
		if ( '' === $base || ! self::is_trusted_cdn_base( $base ) ) {
			$base = 'https://cdn.proteside.com/v1';
		}
		if ( 'latest' === $channel ) {
			return $base . '/latest/shield.js';
		}
		return $base . '/shield.js';
	}

	/**
	 * Whether a CDN base reported by the API may be used to load shield.js:
	 * https only, on proteside.com or one of its subdomains, no credentials,
	 * query or fragment.
	 *
	 * @param string $url Candidate CDN base.
	 * @return bool
	 */
	public static function is_trusted_cdn_base( $url ) {
		$url   = (string) $url;
		$parts = function_exists( 'wp_parse_url' )
			? wp_parse_url( $url )
			: parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- plain-PHP test runs only.
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		if ( 'https' !== strtolower( $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] );
		return 'proteside.com' === $host || '.proteside.com' === substr( $host, -14 );
	}

	/**
	 * The text between the opening and closing tag of a single <script> tag,
	 * i.e. what the browser hashes for a CSP `sha256-…` source.
	 *
	 * @param string $tag Full `<script …>…</script>` markup.
	 * @return string
	 */
	public static function script_body_of_tag( $tag ) {
		$tag   = (string) $tag;
		$open  = strpos( $tag, '>' );
		$close = strrpos( $tag, '</script>' );
		if ( false === $open || false === $close || $close <= $open ) {
			return '';
		}
		return substr( $tag, $open + 1, $close - $open - 1 );
	}

	/**
	 * Base64 SHA-256 of a script body, in the `sha256-…` CSP form.
	 *
	 * @param string $js Script body exactly as emitted.
	 * @return string
	 */
	public static function csp_hash( $js ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- CSP hash sources are base64 by spec.
		return 'sha256-' . base64_encode( hash( 'sha256', (string) $js, true ) );
	}
}
