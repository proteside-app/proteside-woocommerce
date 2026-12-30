<?php
/**
 * Admin settings screen: SDK key, page targeting, options, advanced options,
 * status card, diagnostics and the manual "Check status" action.
 *
 * @package Proteside_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings screen + save / AJAX handlers.
 */
class Proteside_Settings {

	const OPTION = 'proteside_settings';
	const MENU   = 'proteside';
	const CAP    = 'manage_woocommerce';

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
	 * Cron manager (owns the revalidate routine).
	 *
	 * @var Proteside_Cron
	 */
	private $cron;

	/**
	 * Injector (for diagnostics: channel, inline body, bootstrapper version).
	 *
	 * @var Proteside_Injector
	 */
	private $injector;

	/**
	 * Whether WooCommerce is active.
	 *
	 * @var bool
	 */
	private $wc_active;

	/**
	 * Constructor.
	 *
	 * @param Proteside_License    $license   License state.
	 * @param Proteside_Api_Client $api       API client.
	 * @param Proteside_Cron       $cron      Cron manager.
	 * @param Proteside_Injector   $injector  Injector.
	 * @param bool                 $wc_active Whether WooCommerce is active.
	 */
	public function __construct( Proteside_License $license, Proteside_Api_Client $api, Proteside_Cron $cron, Proteside_Injector $injector, $wc_active ) {
		$this->license   = $license;
		$this->api       = $api;
		$this->cron      = $cron;
		$this->injector  = $injector;
		$this->wc_active = (bool) $wc_active;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_proteside_save_settings', array( $this, 'handle_save' ) );
		add_action( 'wp_ajax_proteside_check_status', array( $this, 'handle_ajax_check' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PROTESIDE_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * The capability actually available to the current user.
	 *
	 * @return bool
	 */
	private function user_can_manage() {
		return current_user_can( self::CAP ) || current_user_can( 'manage_options' );
	}

	/**
	 * Register the admin menu (submenu of WooCommerce, or Settings as fallback).
	 */
	public function add_menu() {
		$cap = $this->wc_active ? self::CAP : 'manage_options';
		if ( $this->wc_active ) {
			add_submenu_page(
				'woocommerce',
				__( 'Proteside checkout protection', 'proteside-for-woocommerce' ),
				__( 'Proteside', 'proteside-for-woocommerce' ),
				$cap,
				self::MENU,
				array( $this, 'render_page' )
			);
		} else {
			add_options_page(
				__( 'Proteside checkout protection', 'proteside-for-woocommerce' ),
				__( 'Proteside', 'proteside-for-woocommerce' ),
				$cap,
				self::MENU,
				array( $this, 'render_page' )
			);
		}
	}

	/**
	 * URL of the settings screen.
	 *
	 * @return string
	 */
	private function page_url() {
		$base = $this->wc_active ? 'admin.php' : 'options-general.php';
		return admin_url( $base . '?page=' . self::MENU );
	}

	/**
	 * Add a "Settings" link on the plugins list.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$link = '<a href="' . esc_url( $this->page_url() ) . '">' . esc_html__( 'Settings', 'proteside-for-woocommerce' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}

	/**
	 * Is the given admin hook our screen?
	 *
	 * @param string $hook Admin page hook.
	 * @return bool
	 */
	private function is_our_screen( $hook ) {
		return false !== strpos( (string) $hook, self::MENU );
	}

	/**
	 * Enqueue admin CSS/JS on our screen only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( ! $this->is_our_screen( $hook ) ) {
			return;
		}
		wp_enqueue_style( 'proteside-admin', PROTESIDE_URL . 'assets/css/admin.css', array(), PROTESIDE_VERSION );
		wp_enqueue_script( 'proteside-admin', PROTESIDE_URL . 'assets/js/admin.js', array( 'jquery' ), PROTESIDE_VERSION, true );
		wp_localize_script(
			'proteside-admin',
			'ProtesideAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'proteside_check_status' ),
				'i18n'    => array(
					'checking' => __( 'Checking…', 'proteside-for-woocommerce' ),
					'error'    => __( 'Could not reach Proteside. Please try again.', 'proteside-for-woocommerce' ),
				),
			)
		);
	}

	// Settings storage.

	/**
	 * Default settings (pages: checkout, order payment and order confirmation on; cart off).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'sdk_key'             => '',
			'pages'               => array(
				'all_store'   => 0,
				'shop'        => 0,
				'cart'        => 0,
				'checkout'    => 1,
				'order_pay'   => 1,
				'thank_you'   => 1,
				'account'     => 0,
				'login'       => 0,
				'custom_urls' => '',
			),
			'channel'             => 'auto',
			'inline_rules'        => 1,
			'strict_position'     => 0,
			'calibration'         => 30,
			'revalidate_interval' => 'twicedaily',
		);
	}

	/**
	 * Read settings merged with defaults (static: shared with the injector).
	 *
	 * @return array
	 */
	public static function read() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$defaults          = self::defaults();
		$settings          = wp_parse_args( $stored, $defaults );
		$settings['pages'] = wp_parse_args(
			isset( $settings['pages'] ) && is_array( $settings['pages'] ) ? $settings['pages'] : array(),
			$defaults['pages']
		);
		return $settings;
	}

	/**
	 * Instance alias of read().
	 *
	 * @return array
	 */
	public function get_settings() {
		return self::read();
	}

	/**
	 * Sanitize a submitted (already unslashed) settings array.
	 *
	 * @param array $raw Raw input.
	 * @return array
	 */
	private function sanitize( array $raw ) {
		$defaults = self::defaults();
		$out      = $defaults;

		$out['sdk_key'] = isset( $raw['sdk_key'] ) ? trim( sanitize_text_field( $raw['sdk_key'] ) ) : '';

		$pages_raw  = isset( $raw['pages'] ) && is_array( $raw['pages'] ) ? $raw['pages'] : array();
		$checkboxes = array( 'all_store', 'shop', 'cart', 'checkout', 'order_pay', 'thank_you', 'account', 'login' );
		foreach ( $checkboxes as $c ) {
			$out['pages'][ $c ] = empty( $pages_raw[ $c ] ) ? 0 : 1;
		}
		$out['pages']['custom_urls'] = isset( $pages_raw['custom_urls'] ) ? sanitize_textarea_field( $pages_raw['custom_urls'] ) : '';

		$channel        = isset( $raw['channel'] ) ? sanitize_key( $raw['channel'] ) : 'auto';
		$out['channel'] = in_array( $channel, array( 'auto', 'stable', 'latest' ), true ) ? $channel : 'auto';

		$out['inline_rules']    = empty( $raw['inline_rules'] ) ? 0 : 1;
		$out['strict_position'] = empty( $raw['strict_position'] ) ? 0 : 1;

		$cal                = isset( $raw['calibration'] ) ? (int) $raw['calibration'] : 30;
		$out['calibration'] = max( 10, min( 120, $cal ) );

		$interval                   = isset( $raw['revalidate_interval'] ) ? sanitize_key( $raw['revalidate_interval'] ) : 'twicedaily';
		$out['revalidate_interval'] = in_array( $interval, array( 'proteside_sixhours', 'twicedaily', 'daily' ), true ) ? $interval : 'twicedaily';

		return $out;
	}

	// Save handler.

	/**
	 * Handle the settings form POST.
	 */
	public function handle_save() {
		if ( ! $this->user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'proteside-for-woocommerce' ) );
		}
		check_admin_referer( 'proteside_save_settings' );

		$posted = array();
		if ( isset( $_POST['proteside'] ) && is_array( $_POST['proteside'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized in sanitize().
			$posted = wp_unslash( $_POST['proteside'] );
		}

		$prev        = $this->get_settings();
		$new         = $this->sanitize( $posted );
		$key_changed = ( $prev['sdk_key'] !== $new['sdk_key'] );

		update_option( self::OPTION, $new, false );

		$notice = 'saved';
		if ( '' !== $new['sdk_key'] ) {
			if ( ! Proteside_Api_Client::is_valid_key_format( $new['sdk_key'] ) ) {
				$notice = 'badkey';
			} else {
				if ( $key_changed ) {
					$this->license->reset();
				}
				$this->cron->revalidate( $new['sdk_key'] );
				$notice = 'validated';
			}
		} else {
			$this->license->reset();
		}

		$this->cron->reschedule();

		wp_safe_redirect( add_query_arg( 'proteside_notice', $notice, $this->page_url() ) );
		exit;
	}

	// AJAX: manual "Check status".

	/**
	 * AJAX handler for the manual status check.
	 */
	public function handle_ajax_check() {
		check_ajax_referer( 'proteside_check_status', 'nonce' );
		if ( ! $this->user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'proteside-for-woocommerce' ) ), 403 );
		}

		$s = $this->get_settings();
		if ( '' === $s['sdk_key'] ) {
			wp_send_json_error( array( 'message' => __( 'No SDK key saved yet.', 'proteside-for-woocommerce' ) ) );
		}

		$state = $this->cron->revalidate( $s['sdk_key'] );
		$view  = $this->status_view( $state );

		$view['diagnostics'] = $this->diagnostics_lines( $s, $state );
		wp_send_json_success( $view );
	}

	// Presentation helpers.

	/**
	 * Status label map (glossary wording).
	 *
	 * @return array
	 */
	private function status_map() {
		return array(
			'active'           => array(
				'label' => __( 'Active', 'proteside-for-woocommerce' ),
				'class' => 'is-active',
			),
			'grace'            => array(
				'label' => __( 'Grace period', 'proteside-for-woocommerce' ),
				'class' => 'is-grace',
			),
			'suspended'        => array(
				'label' => __( 'Suspended', 'proteside-for-woocommerce' ),
				'class' => 'is-inactive',
			),
			'inactive'         => array(
				'label' => __( 'Inactive', 'proteside-for-woocommerce' ),
				'class' => 'is-inactive',
			),
			'invalid'          => array(
				'label' => __( 'Invalid key', 'proteside-for-woocommerce' ),
				'class' => 'is-inactive',
			),
			'connection_error' => array(
				'label' => __( 'Connection error', 'proteside-for-woocommerce' ),
				'class' => 'is-warning',
			),
			'unknown'          => array(
				'label' => __( 'Not verified yet', 'proteside-for-woocommerce' ),
				'class' => 'is-unknown',
			),
		);
	}

	/**
	 * Plan name as the merchant sees it in the Proteside dashboard. The status endpoint returns
	 * the internal id (`essential`, `business_100k`), which is not the commercial name.
	 *
	 * @param string $id Plan id.
	 * @return string
	 */
	public static function plan_label( $id ) {
		if ( 'essential' === $id ) {
			return 'Store';
		}
		if ( preg_match( '/^business_(\d+)k$/D', $id, $m ) ) {
			return 'Business ' . $m[1] . 'K';
		}
		return ucfirst( str_replace( '_', ' ', $id ) );
	}

	/**
	 * Map a state to display data.
	 *
	 * @param array $state License state.
	 * @return array
	 */
	private function status_view( array $state ) {
		$map    = $this->status_map();
		$status = isset( $state['status'] ) ? $state['status'] : 'unknown';
		$view   = isset( $map[ $status ] ) ? $map[ $status ] : $map['unknown'];

		$meta = array();
		if ( ! empty( $state['plan'] ) ) {
			/* translators: %s: subscription plan name. */
			$meta[] = sprintf( __( 'Plan: %s', 'proteside-for-woocommerce' ), self::plan_label( (string) $state['plan'] ) );
		}
		if ( ! empty( $state['checked_at'] ) ) {
			/* translators: %s: human-readable time difference. */
			$meta[] = sprintf( __( 'Checked %s ago', 'proteside-for-woocommerce' ), human_time_diff( (int) $state['checked_at'], time() ) );
		}
		if ( ! empty( $state['message'] ) ) {
			$meta[] = (string) $state['message'];
		}

		return array(
			'status'   => $status,
			'label'    => $view['label'],
			'cssClass' => $view['class'],
			'active'   => Proteside_License::decide( $state, time() ),
			'meta'     => implode( ' · ', $meta ),
		);
	}

	/**
	 * Render a checkbox row for a page target.
	 *
	 * @param string $key   Page key.
	 * @param string $label Human label.
	 * @param array  $s     Settings.
	 */
	private function checkbox_row( $key, $label, array $s ) {
		printf(
			'<p class="proteside-check"><label><input type="checkbox" name="proteside[pages][%1$s]" value="1" %2$s /> %3$s</label></p>',
			esc_attr( $key ),
			checked( ! empty( $s['pages'][ $key ] ), true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Render the inline notice from the save redirect.
	 *
	 * @param string $notice Notice key.
	 */
	private function render_inline_notice( $notice ) {
		$map = array(
			'saved'     => array( 'success', __( 'Settings saved.', 'proteside-for-woocommerce' ) ),
			'validated' => array( 'success', __( 'Settings saved and status refreshed.', 'proteside-for-woocommerce' ) ),
			'badkey'    => array( 'error', __( 'The SDK key format is invalid. Expected pk_live_ or pk_test_ followed by 32 hex characters.', 'proteside-for-woocommerce' ) ),
		);
		if ( '' === $notice || ! isset( $map[ $notice ] ) ) {
			return;
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $map[ $notice ][0] ),
			esc_html( $map[ $notice ][1] )
		);
	}

	/**
	 * Diagnostics as id => array( label, value ) so the AJAX check can refresh
	 * them in place.
	 *
	 * @param array $s   Settings.
	 * @param array $lic License state.
	 * @return array
	 */
	private function diagnostics_lines( array $s, array $lic ) {
		$labels  = array(
			'all_store' => __( 'Entire store', 'proteside-for-woocommerce' ),
			'shop'      => __( 'Shop and product pages', 'proteside-for-woocommerce' ),
			'cart'      => __( 'Cart', 'proteside-for-woocommerce' ),
			'checkout'  => __( 'Checkout (all steps)', 'proteside-for-woocommerce' ),
			'order_pay' => __( 'Order payment page', 'proteside-for-woocommerce' ),
			'thank_you' => __( 'Order confirmation (thank you)', 'proteside-for-woocommerce' ),
			'account'   => __( 'My account', 'proteside-for-woocommerce' ),
			'login'     => __( 'Login page', 'proteside-for-woocommerce' ),
		);
		$enabled = array();
		foreach ( $labels as $k => $lbl ) {
			if ( ! empty( $s['pages'][ $k ] ) ) {
				$enabled[] = $lbl;
			}
		}
		if ( ! empty( $s['pages']['custom_urls'] ) ) {
			$enabled[] = __( 'Custom URL patterns', 'proteside-for-woocommerce' );
		}

		$decides = Proteside_License::decide( $lic, time() );
		if ( $decides ) {
			$decision = __( 'active — the protection loads on the selected pages.', 'proteside-for-woocommerce' );
			if ( 'connection_error' === $lic['status'] ) {
				$decision .= ' ' . __( '(Proteside is unreachable; the last known status is kept for up to 48 hours.)', 'proteside-for-woocommerce' );
			}
		} else {
			$decision = __( 'inactive — the protection does NOT load.', 'proteside-for-woocommerce' );
		}

		$channel     = $this->injector->effective_channel();
		$channel_src = 'auto' === $s['channel']
			? __( 'from the dashboard', 'proteside-for-woocommerce' )
			: __( 'manual override', 'proteside-for-woocommerce' );

		$rules_count = is_array( $lic['inline_rules'] ) ? count( $lic['inline_rules'] ) : 0;
		$gtm_count   = is_array( $lic['inline_gtm'] ) ? count( $lic['inline_gtm'] ) : 0;
		if ( empty( $s['inline_rules'] ) ) {
			$inline = __( 'disabled in the options.', 'proteside-for-woocommerce' );
		} else {
			/* translators: 1: number of blocking rules, 2: number of GTM containers. */
			$inline = sprintf( __( '%1$d rules / %2$d containers', 'proteside-for-woocommerce' ), $rules_count, $gtm_count );
			if ( ! empty( $lic['config_checked_at'] ) ) {
				/* translators: %s: human-readable time difference. */
				$inline .= ' · ' . sprintf( __( 'Refreshed %s ago', 'proteside-for-woocommerce' ), human_time_diff( (int) $lic['config_checked_at'], time() ) );
			} elseif ( $decides ) {
				$inline .= ' · ' . __( 'not fetched yet.', 'proteside-for-woocommerce' );
			}
			if ( ! empty( $lic['config_message'] ) ) {
				$inline .= ' · ' . $lic['config_message'];
			}
		}

		$lines = array(
			'decision'     => array( __( 'Protection decision', 'proteside-for-woocommerce' ), $decision ),
			'pages'        => array( __( 'Target pages', 'proteside-for-woocommerce' ), $enabled ? implode( ', ', $enabled ) : __( 'none selected yet.', 'proteside-for-woocommerce' ) ),
			'bootstrapper' => array( __( 'Bundled bootstrapper version', 'proteside-for-woocommerce' ), $this->injector->bootstrapper_version() ),
			'inline'       => array( __( 'Inline rules / GTM containers', 'proteside-for-woocommerce' ), $inline ),
			'channel'      => array( __( 'Release channel in use', 'proteside-for-woocommerce' ), $channel . ' (' . $channel_src . ') · ' . $this->injector->shield_src() ),
			'mode'         => array(
				__( 'Injection mode', 'proteside-for-woocommerce' ),
				! empty( $s['strict_position'] )
					? __( 'strict first position (output buffering, right after <head>).', 'proteside-for-woocommerce' )
					: __( 'wp_head priority 1 + async enqueue (default).', 'proteside-for-woocommerce' ),
			),
			'csp'          => array( __( 'CSP hash of the inline script', 'proteside-for-woocommerce' ), $this->injector->inline_csp_hash() ),
			'verify'       => array( __( 'Verify', 'proteside-for-woocommerce' ), __( 'Open your checkout and run Proteside.getStatus() in the browser console. installationOrderValid must be true.', 'proteside-for-woocommerce' ) ),
		);

		if ( ! empty( $lic['message'] ) ) {
			$lines['api'] = array( __( 'Last API message', 'proteside-for-woocommerce' ), $lic['message'] );
		}
		return $lines;
	}

	/**
	 * Render the diagnostics list.
	 *
	 * @param array $s   Settings.
	 * @param array $lic License state.
	 */
	private function render_diagnostics( array $s, array $lic ) {
		echo '<ul class="proteside-diag-list">';
		foreach ( $this->diagnostics_lines( $s, $lic ) as $id => $line ) {
			printf(
				'<li data-diag="%1$s"><strong>%2$s:</strong> <span class="proteside-diag-value">%3$s</span></li>',
				esc_attr( $id ),
				esc_html( $line[0] ),
				esc_html( $line[1] )
			);
		}
		echo '</ul>';
	}

	// Admin notices.

	/**
	 * Contextual admin notices.
	 */
	public function admin_notices() {
		$screen      = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_our_page = $screen && false !== strpos( (string) $screen->id, self::MENU );

		// Every notice is contextual: shown only on the Proteside settings screen.
		if ( ! $on_our_page ) {
			return;
		}

		if ( ! $this->wc_active ) {
			echo '<div class="notice notice-warning"><p>'
				. esc_html__( 'Proteside for WooCommerce works best with WooCommerce active, so it can target checkout, order payment and order confirmation pages precisely.', 'proteside-for-woocommerce' )
				. '</p></div>';
		}

		$lic = $this->license->get();
		if ( 'grace' === $lic['status'] ) {
			echo '<div class="notice notice-warning"><p>'
				. esc_html__( 'Your Proteside subscription is in its grace period. Update your billing to keep the protection active.', 'proteside-for-woocommerce' )
				. ' <a href="https://app.proteside.com" target="_blank" rel="noopener">' . esc_html__( 'Open Proteside dashboard', 'proteside-for-woocommerce' ) . '</a></p></div>';
		} elseif ( 'invalid' === $lic['status'] ) {
			echo '<div class="notice notice-error"><p>'
				. esc_html__( 'Your Proteside SDK key is invalid, so the protection is not being loaded.', 'proteside-for-woocommerce' )
				. '</p></div>';
		} elseif ( 'connection_error' === $lic['status'] && '' !== $this->get_settings()['sdk_key'] ) {
			echo '<div class="notice notice-warning"><p>'
				. esc_html(
					sprintf(
						/* translators: %s: error detail from the HTTP layer. */
						__( 'Proteside could not be reached (%s). The last known status is kept for up to 48 hours.', 'proteside-for-woocommerce' ),
						! empty( $lic['message'] ) ? $lic['message'] : __( 'no detail', 'proteside-for-woocommerce' )
					)
				)
				. '</p></div>';
		}

		if ( ! empty( $lic['domain_mismatch'] ) ) {
			echo '<div class="notice notice-info"><p>'
				. esc_html__( 'This key belongs to a store registered under a different domain. Protection still loads, but check the store in your dashboard.', 'proteside-for-woocommerce' )
				. '</p></div>';
		}
	}

	// Page render.

	/**
	 * Render the settings page.
	 */
	public function render_page() {
		if ( ! $this->user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'proteside-for-woocommerce' ) );
		}

		$s    = $this->get_settings();
		$lic  = $this->license->get();
		$view = $this->status_view( $lic );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag from our own redirect.
		$notice = isset( $_GET['proteside_notice'] ) ? sanitize_key( wp_unslash( $_GET['proteside_notice'] ) ) : '';
		?>
		<div class="wrap proteside-wrap">
			<h1 class="proteside-title">
				<img class="proteside-brand" src="<?php echo esc_url( PROTESIDE_URL . 'assets/img/proteside-logo.svg' ); ?>" alt="" width="35" height="44" />
				<span class="proteside-logo">Proteside</span>
				<span class="proteside-subtitle"><?php esc_html_e( 'for WooCommerce', 'proteside-for-woocommerce' ); ?></span>
			</h1>
			<p class="description proteside-tagline"><?php esc_html_e( 'Helps you meet PCI DSS 4.0 requirements 6.4.3 and 11.6.1 by loading the Proteside client-side protection on your payment pages.', 'proteside-for-woocommerce' ); ?></p>

			<?php $this->render_inline_notice( $notice ); ?>

			<div class="proteside-card proteside-status-card">
				<div class="proteside-status-main">
					<span class="proteside-status-heading"><?php esc_html_e( 'Connection status', 'proteside-for-woocommerce' ); ?></span>
					<span id="proteside-status-pill" class="proteside-pill <?php echo esc_attr( $view['cssClass'] ); ?>"><?php echo esc_html( $view['label'] ); ?></span>
					<p id="proteside-status-meta" class="proteside-status-meta"><?php echo esc_html( $view['meta'] ); ?></p>
				</div>
				<div class="proteside-status-actions">
					<button type="button" id="proteside-check-status" class="button" data-label="<?php esc_attr_e( 'Check status', 'proteside-for-woocommerce' ); ?>"><?php esc_html_e( 'Check status', 'proteside-for-woocommerce' ); ?></button>
					<a class="button button-secondary" href="https://app.proteside.com" target="_blank" rel="noopener"><?php esc_html_e( 'Open Proteside dashboard', 'proteside-for-woocommerce' ); ?></a>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="proteside-form">
				<input type="hidden" name="action" value="proteside_save_settings" />
				<?php wp_nonce_field( 'proteside_save_settings' ); ?>

				<div class="proteside-card">
					<h2><?php esc_html_e( 'Activation', 'proteside-for-woocommerce' ); ?></h2>
					<?php if ( '' === $s['sdk_key'] ) : ?>
						<p class="proteside-cta">
							<?php esc_html_e( 'Don\'t have an account yet?', 'proteside-for-woocommerce' ); ?>
							<a class="button button-primary" href="https://app.proteside.com/plans" target="_blank" rel="noopener"><?php esc_html_e( 'Get Proteside', 'proteside-for-woocommerce' ); ?></a>
						</p>
					<?php endif; ?>
					<p>
						<label for="proteside-sdk-key"><strong><?php esc_html_e( 'SDK key', 'proteside-for-woocommerce' ); ?></strong></label><br />
						<input type="text" id="proteside-sdk-key" class="regular-text code" name="proteside[sdk_key]" value="<?php echo esc_attr( $s['sdk_key'] ); ?>" placeholder="pk_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx" autocomplete="off" spellcheck="false" />
					</p>
					<p class="description">
						<?php esc_html_e( 'Paste the public key from your Proteside dashboard (Settings → Pages and Domains). Format: pk_live_ followed by 32 hex characters. It is public by design.', 'proteside-for-woocommerce' ); ?>
					</p>
				</div>

				<div class="proteside-card">
					<h2><?php esc_html_e( 'Where to load the protection', 'proteside-for-woocommerce' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Detection uses WooCommerce conditional tags, so it works with translated or custom page slugs and with the classic or block-based checkout.', 'proteside-for-woocommerce' ); ?></p>
					<?php
					$this->checkbox_row( 'checkout', __( 'Checkout (all steps)', 'proteside-for-woocommerce' ), $s );
					$this->checkbox_row( 'order_pay', __( 'Order payment page', 'proteside-for-woocommerce' ), $s );
					$this->checkbox_row( 'thank_you', __( 'Order confirmation (thank you)', 'proteside-for-woocommerce' ), $s );
					$this->checkbox_row( 'cart', __( 'Cart', 'proteside-for-woocommerce' ), $s );
					$this->checkbox_row( 'shop', __( 'Shop and product pages', 'proteside-for-woocommerce' ), $s );
					$this->checkbox_row( 'account', __( 'My account', 'proteside-for-woocommerce' ), $s );
					$this->checkbox_row( 'login', __( 'Login page', 'proteside-for-woocommerce' ), $s );
					$this->checkbox_row( 'all_store', __( 'Entire store', 'proteside-for-woocommerce' ), $s );
					?>
					<p>
						<label for="proteside-custom-urls"><strong><?php esc_html_e( 'Custom URL patterns (one per line, * as wildcard)', 'proteside-for-woocommerce' ); ?></strong></label><br />
						<textarea id="proteside-custom-urls" name="proteside[pages][custom_urls]" rows="3" class="large-text code" placeholder="/promo/*&#10;/landing-checkout"><?php echo esc_textarea( $s['pages']['custom_urls'] ); ?></textarea>
					</p>
					<p class="description"><?php esc_html_e( 'Matched against the request path.', 'proteside-for-woocommerce' ); ?></p>
				</div>

				<div class="proteside-card">
					<h2><?php esc_html_e( 'Options', 'proteside-for-woocommerce' ); ?></h2>
					<p>
						<label for="proteside-channel"><strong><?php esc_html_e( 'Release channel', 'proteside-for-woocommerce' ); ?></strong></label>
						<select id="proteside-channel" name="proteside[channel]">
							<option value="auto" <?php selected( $s['channel'], 'auto' ); ?>><?php esc_html_e( 'Follow the dashboard (recommended)', 'proteside-for-woocommerce' ); ?></option>
							<option value="stable" <?php selected( $s['channel'], 'stable' ); ?>><?php esc_html_e( 'stable', 'proteside-for-woocommerce' ); ?></option>
							<option value="latest" <?php selected( $s['channel'], 'latest' ); ?>><?php esc_html_e( 'latest', 'proteside-for-woocommerce' ); ?></option>
						</select>
					</p>
					<p>
						<label>
							<input type="checkbox" name="proteside[inline_rules]" value="1" <?php checked( ! empty( $s['inline_rules'] ) ); ?> />
							<?php esc_html_e( 'Embed blocking rules in the page (inline config)', 'proteside-for-woocommerce' ); ?>
						</label>
						<br /><span class="description"><?php esc_html_e( 'Copies your active rules and allowed GTM containers from the dashboard into the bootstrapper so blocking starts from the first byte. Refreshed on every status check.', 'proteside-for-woocommerce' ); ?></span>
					</p>
					<p>
						<label for="proteside-interval"><strong><?php esc_html_e( 'Re-check status every', 'proteside-for-woocommerce' ); ?></strong></label>
						<select id="proteside-interval" name="proteside[revalidate_interval]">
							<option value="proteside_sixhours" <?php selected( $s['revalidate_interval'], 'proteside_sixhours' ); ?>><?php esc_html_e( '6 hours', 'proteside-for-woocommerce' ); ?></option>
							<option value="twicedaily" <?php selected( $s['revalidate_interval'], 'twicedaily' ); ?>><?php esc_html_e( '12 hours', 'proteside-for-woocommerce' ); ?></option>
							<option value="daily" <?php selected( $s['revalidate_interval'], 'daily' ); ?>><?php esc_html_e( '24 hours', 'proteside-for-woocommerce' ); ?></option>
						</select>
					</p>
					<details class="proteside-advanced" <?php echo ( ! empty( $s['strict_position'] ) || 30 !== (int) $s['calibration'] ) ? 'open' : ''; ?>>
						<summary><?php esc_html_e( 'Advanced', 'proteside-for-woocommerce' ); ?></summary>
						<p>
							<label>
								<input type="checkbox" name="proteside[strict_position]" value="1" <?php checked( ! empty( $s['strict_position'] ) ); ?> />
								<?php esc_html_e( 'Strict first position (output buffering)', 'proteside-for-woocommerce' ); ?>
							</label>
							<br /><span class="description"><?php esc_html_e( 'Buffers the page and inserts the Proteside tags right after the opening <head> tag, ahead of anything the theme or other plugins print. Use it when the diagnostics in your dashboard report an installation-order warning.', 'proteside-for-woocommerce' ); ?></span>
						</p>
						<p>
							<label for="proteside-calibration"><strong><?php esc_html_e( 'Calibration (seconds)', 'proteside-for-woocommerce' ); ?></strong></label>
							<input type="number" id="proteside-calibration" name="proteside[calibration]" value="<?php echo esc_attr( (int) $s['calibration'] ); ?>" min="10" max="120" class="small-text" />
							<br /><span class="description"><?php esc_html_e( 'Only used when the remote configuration cannot be fetched. Normally the value from the dashboard applies.', 'proteside-for-woocommerce' ); ?></span>
						</p>
					</details>
				</div>

				<?php submit_button( __( 'Save changes', 'proteside-for-woocommerce' ) ); ?>
			</form>

			<div class="proteside-card proteside-diagnostics">
				<h2><?php esc_html_e( 'Diagnostics', 'proteside-for-woocommerce' ); ?></h2>
				<?php $this->render_diagnostics( $s, $lic ); ?>
			</div>
		</div>
		<?php
	}
}
