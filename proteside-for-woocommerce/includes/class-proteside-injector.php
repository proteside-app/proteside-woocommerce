<?php
/**
 * Injects the two Proteside tags, in this order, as early as
 * possible in <head>:
 *
 *  1. the inline, synchronous bootstrapper (bundled 1.1.3), optionally
 *     prefixed with `window.__PROTE_INLINE__={…};` inside the SAME tag;
 *  2. shield.js, async, from the CDN, with data-key + data-api
 *     (+ optional data-calibration). Nothing else.
 *
 * Default path: `wp_head` priority 1 + `wp_enqueue_script` strategy=async.
 * Strict path (advanced option): output buffering started at
 * `template_redirect`, tags inserted right after the opening <head …>.
 *
 * Both are gated at runtime on license state AND page match, so no network
 * request ever happens on the front-end render path.
 *
 * @package Proteside_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front-end script injector.
 */
class Proteside_Injector {

	const HANDLE = 'proteside-shield';

	/**
	 * License state.
	 *
	 * @var Proteside_License
	 */
	private $license;

	/**
	 * Page matcher.
	 *
	 * @var Proteside_Page_Matcher
	 */
	private $matcher;

	/**
	 * Cached bootstrapper JS (file bytes).
	 *
	 * @var string|null
	 */
	private $bootstrapper_cache = null;

	/**
	 * Memoized front-end decision.
	 *
	 * @var bool|null
	 */
	private $should_front = null;

	/**
	 * True while the strict output buffer owns the injection for this request.
	 *
	 * @var bool
	 */
	private $buffering = false;

	/**
	 * Constructor.
	 *
	 * @param Proteside_License      $license License state.
	 * @param Proteside_Page_Matcher $matcher Page matcher.
	 */
	public function __construct( Proteside_License $license, Proteside_Page_Matcher $matcher ) {
		$this->license = $license;
		$this->matcher = $matcher;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		// Strict first position (advanced, off by default).
		add_action( 'template_redirect', array( $this, 'maybe_start_buffering' ), 0 );

		// Default path.
		add_action( 'wp_head', array( $this, 'print_bootstrapper' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_shield' ), 20 );
		add_filter( 'script_loader_tag', array( $this, 'filter_shield_tag' ), 10, 3 );

		// WordPress login page (separate render context, no template_redirect).
		add_action( 'login_head', array( $this, 'maybe_inject_login' ), 1 );
	}

	/**
	 * Plugin settings merged with defaults.
	 *
	 * @return array
	 */
	private function settings() {
		return Proteside_Settings::read();
	}

	/**
	 * Whether to inject on the current store front-end request.
	 *
	 * @return bool
	 */
	private function should_inject_front() {
		if ( null !== $this->should_front ) {
			return $this->should_front;
		}
		$this->should_front = $this->license->is_active_for_injection()
			&& $this->matcher->should_inject_here( $this->settings() );
		return $this->should_front;
	}

	// Bootstrapper + inline config.

	/**
	 * Bundled bootstrapper version (assets/bootstrapper/VERSION).
	 *
	 * @return string
	 */
	public function bootstrapper_version() {
		$file = PROTESIDE_DIR . 'assets/bootstrapper/VERSION';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local, bundled first-party asset.
		$v = is_readable( $file ) ? file_get_contents( $file ) : '';
		return is_string( $v ) ? trim( $v ) : '';
	}

	/**
	 * Read the bundled bootstrapper once (raw file bytes, see Proteside_Snippet).
	 *
	 * @return string
	 */
	private function get_bootstrapper_js() {
		if ( null !== $this->bootstrapper_cache ) {
			return $this->bootstrapper_cache;
		}
		$file = PROTESIDE_DIR . 'assets/bootstrapper/bootstrapper.min.js';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local, bundled first-party asset.
		$js                       = is_readable( $file ) ? file_get_contents( $file ) : '';
		$this->bootstrapper_cache = is_string( $js ) ? $js : '';
		return $this->bootstrapper_cache;
	}

	/**
	 * Inline rules / GTM containers to embed, honouring the setting.
	 *
	 * @return array { rules: array, gtm: array }
	 */
	public function inline_config() {
		$s = $this->settings();
		if ( empty( $s['inline_rules'] ) ) {
			return array(
				'rules' => array(),
				'gtm'   => array(),
			);
		}
		$lic = $this->license->get();
		return array(
			'rules' => is_array( $lic['inline_rules'] ) ? $lic['inline_rules'] : array(),
			'gtm'   => is_array( $lic['inline_gtm'] ) ? $lic['inline_gtm'] : array(),
		);
	}

	/**
	 * The body of the inline <script> as composed by the plugin (WordPress adds
	 * the surrounding newlines when printing it; see inline_tag()).
	 *
	 * @return string
	 */
	public function inline_script_body() {
		$cfg = $this->inline_config();
		return Proteside_Snippet::compose( $this->get_bootstrapper_js(), $cfg['rules'], $cfg['gtm'] );
	}

	/**
	 * Attributes for the inline tag: anti-optimizer hints so caching /
	 * optimization plugins do not defer, move or merge it.
	 *
	 * @return array name => value|true
	 */
	private function inline_attrs() {
		return array(
			'data-cfasync'            => 'false',
			'data-no-optimize'        => '1',
			'data-nowprocket'         => true,
			'data-pagespeed-no-defer' => true,
		);
	}

	/**
	 * Serialize an attribute map (true = boolean attribute). Values escaped.
	 * Used to add the data-* attributes to the enqueued shield.js tag.
	 *
	 * @param array $attrs name => value|true.
	 * @return string Leading-space-prefixed attribute string.
	 */
	private function attr_string( array $attrs ) {
		$out = '';
		foreach ( $attrs as $name => $value ) {
			$name = preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $name ) );
			if ( '' === $name ) {
				continue;
			}
			if ( true === $value ) {
				$out .= ' ' . $name;
			} elseif ( 'src' === $name ) {
				$out .= ' src="' . esc_url( (string) $value ) . '"';
			} elseif ( false !== $value && null !== $value ) {
				$out .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
			}
		}
		return $out;
	}

	/**
	 * Build the inline bootstrapper tag with the WordPress script tag API
	 * (wp_get_inline_script_tag(), so the `wp_inline_script_attributes` filter
	 * applies). WordPress wraps the body in newlines, so the CSP hash is taken
	 * from this exact markup; see inline_csp_hash().
	 *
	 * @return string Tag followed by a newline; empty when the bundled file is missing.
	 */
	public function inline_tag() {
		$body = $this->inline_script_body();
		if ( '' === $body ) {
			return '';
		}
		return wp_get_inline_script_tag( $body, $this->inline_attrs() );
	}

	/**
	 * CSP `sha256-…` source for the inline tag exactly as printed.
	 *
	 * @return string Empty when there is no inline tag.
	 */
	public function inline_csp_hash() {
		$body = Proteside_Snippet::script_body_of_tag( $this->inline_tag() );
		return '' === $body ? '' : Proteside_Snippet::csp_hash( $body );
	}

	// shield.js.

	/**
	 * Effective release channel: manual override or the dashboard's channel.
	 *
	 * @return string stable|latest
	 */
	public function effective_channel() {
		$s   = $this->settings();
		$lic = $this->license->get();
		return Proteside_Snippet::resolve_channel( isset( $s['channel'] ) ? $s['channel'] : 'auto', $lic['channel'] );
	}

	/**
	 * CDN URL of shield.js for the effective channel.
	 *
	 * @return string
	 */
	public function shield_src() {
		$lic  = $this->license->get();
		$base = ! empty( $lic['cdn_base'] ) ? $lic['cdn_base'] : PROTESIDE_CDN_BASE;
		return Proteside_Snippet::shield_url( $this->effective_channel(), $base );
	}

	/**
	 * The data-* attributes shield.js accepts: data-key,
	 * data-api and the optional data-calibration. Nothing else.
	 *
	 * @return array
	 */
	private function shield_data_attrs() {
		$s = $this->settings();

		$attrs = array(
			'data-key' => isset( $s['sdk_key'] ) ? $s['sdk_key'] : '',
			'data-api' => apply_filters( 'proteside_api_base', PROTESIDE_API_BASE ),
		);
		if ( ! empty( $s['calibration'] ) ) {
			$attrs['data-calibration'] = (string) (int) $s['calibration'];
		}
		return $attrs;
	}

	/**
	 * Attributes of the async shield.js tag (strict mode + login page).
	 *
	 * @return array
	 */
	private function shield_tag_attrs() {
		return array_merge(
			array(
				'async' => true,
				'src'   => $this->shield_src(),
			),
			$this->shield_data_attrs()
		);
	}

	/**
	 * Build the async shield.js tag with wp_get_script_tag() (strict mode).
	 *
	 * @return string Tag followed by a newline.
	 */
	public function shield_tag() {
		return wp_get_script_tag( $this->shield_tag_attrs() );
	}

	/**
	 * Both tags, wrapped in the canonical comments (strict mode buffer).
	 *
	 * @return string
	 */
	public function snippet_html() {
		$inline = $this->inline_tag();
		if ( '' === $inline ) {
			return '';
		}
		return "<!-- Proteside Start -->\n" . $inline . $this->shield_tag() . "<!-- Proteside End -->\n";
	}

	// Default path: wp_head + enqueue.

	/**
	 * Print the bootstrapper in the store <head> (wp_head priority 1).
	 */
	public function print_bootstrapper() {
		if ( $this->buffering || ! $this->should_inject_front() ) {
			return;
		}
		$body = $this->inline_script_body();
		if ( '' === $body ) {
			return;
		}
		echo "<!-- Proteside Start -->\n";
		wp_print_inline_script_tag( $body, $this->inline_attrs() );
	}

	/**
	 * Enqueue shield.js on the store front-end.
	 */
	public function enqueue_shield() {
		if ( $this->buffering || ! $this->should_inject_front() ) {
			return;
		}
		// Version is null on purpose: shield.js is versioned by the Proteside CDN path (/v1/).
		// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- versioned by the CDN.
		wp_register_script( self::HANDLE, $this->shield_src(), array(), null, array( 'strategy' => 'async' ) );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * Add the Proteside data-* attributes to the enqueued shield.js tag.
	 *
	 * @param string $tag    The full <script> tag.
	 * @param string $handle Script handle.
	 * @param string $src    Script src.
	 * @return string
	 */
	public function filter_shield_tag( $tag, $handle, $src ) {
		unset( $src );
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}
		$tag = preg_replace( '/^(\s*)<script /', '$1<script' . $this->attr_string( $this->shield_data_attrs() ) . ' ', $tag, 1 );
		return $tag . "<!-- Proteside End -->\n";
	}

	// Strict path: output buffering.

	/**
	 * Start buffering at template_redirect when the advanced option is on and
	 * the page qualifies. From here on the default path stays silent.
	 */
	public function maybe_start_buffering() {
		$s = $this->settings();
		if ( empty( $s['strict_position'] ) || is_admin() || wp_doing_ajax() ) {
			return;
		}
		if ( ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) || is_feed() || is_robots() || is_embed() ) {
			return;
		}
		if ( ! $this->should_inject_front() ) {
			return;
		}
		$this->buffering = true;
		ob_start( array( $this, 'inject_into_buffer' ) );
	}

	/**
	 * Output-buffer callback: put the two tags right after the first opening
	 * <head …>. Falls back to after <html …>, then to the very top.
	 *
	 * @param string $html Buffered page.
	 * @return string
	 */
	public function inject_into_buffer( $html ) {
		$html = (string) $html;
		if ( '' === $html || false !== strpos( $html, '<!-- Proteside Start -->' ) ) {
			return $html;
		}
		$snippet = $this->snippet_html();
		if ( '' === $snippet ) {
			return $html;
		}

		if ( preg_match( '/<head\b[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE ) ) {
			$pos = $m[0][1] + strlen( $m[0][0] );
			return substr( $html, 0, $pos ) . "\n" . $snippet . substr( $html, $pos );
		}
		if ( preg_match( '/<html\b[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE ) ) {
			$pos = $m[0][1] + strlen( $m[0][0] );
			return substr( $html, 0, $pos ) . "\n" . $snippet . substr( $html, $pos );
		}
		return $snippet . $html;
	}

	// WordPress login page.

	/**
	 * Inject on wp-login.php when the "login" page is selected.
	 */
	public function maybe_inject_login() {
		$s = $this->settings();
		if ( empty( $s['pages']['login'] ) || ! $this->license->is_active_for_injection() ) {
			return;
		}
		$body = $this->inline_script_body();
		if ( '' === $body ) {
			return;
		}
		echo "<!-- Proteside Start -->\n";
		wp_print_inline_script_tag( $body, $this->inline_attrs() );
		wp_print_script_tag( $this->shield_tag_attrs() );
		echo "<!-- Proteside End -->\n";
	}
}
