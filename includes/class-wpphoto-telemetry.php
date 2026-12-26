<?php
/**
 * SuiteRegistrar + D-54 Help Page opt-in UsageBeacon controller for WPPhoto.
 *
 * Strictly opt-in (default OFF), zero PII, zero API key exposure, suppressed in
 * white-label mode, and dispatches weekly via WP-Cron to updates.wenpai.net.
 *
 * @package WPPhoto
 * @since   0.3.1
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Telemetry', false ) ) {

	/**
	 * Coordinates SuiteRegistrar M2 registration and D-54 telemetry opt-in toggle.
	 */
	final class WPPhoto_Telemetry {

		const SLUG          = 'wpphoto';
		const OPT_IN_OPTION = 'wpphoto_telemetry_opt_in';
		const ECO_OPTION    = 'wpphoto_eco_services';
		const POST_ACTION   = 'wpphoto_save_telemetry';
		const NONCE_ACTION  = 'wpphoto_telemetry_opt_in';
		const ENDPOINT_URL  = 'https://updates.wenpai.net/api/v1/telemetry';
		const CRON_HOOK     = 'wenpai_core_usage_beacon_wpphoto';

		/**
		 * Whether admin_post handler has been registered.
		 *
		 * @var bool
		 */
		private static $initialized = false;

		/**
		 * Register admin_post save handler idempotently.
		 *
		 * @return void
		 */
		public static function init(): void {
			if ( self::$initialized || ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action( 'admin_post_' . self::POST_ACTION, array( __CLASS__, 'handle_post_save' ) );
			self::$initialized = true;
		}

		/**
		 * Reset initialization flag for unit tests.
		 *
		 * @return void
		 */
		public static function reset_for_tests(): void {
			self::$initialized = false;
		}

		/**
		 * Build plugin-scoped EcoServiceGuard for telemetry_usage.
		 *
		 * @return \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
		 */
		public static function eco_guard() {
			if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) ) {
				return null;
			}
			$sid = class_exists( '\WenPai\PluginCore\Telemetry\UsageBeacon' )
				? \WenPai\PluginCore\Telemetry\UsageBeacon::SERVICE_ID
				: 'telemetry_bugsink';
			return new \WenPai\PluginCore\Ecosystem\EcoServiceGuard(
				self::SLUG,
				array( $sid ),
				array( 'option_key' => self::ECO_OPTION )
			);
		}

		/**
		 * Check whether site admin explicitly opted into anonymous telemetry (default false).
		 *
		 * @return bool
		 */
		public static function is_opted_in(): bool {
			$val = function_exists( 'get_option' ) ? get_option( self::OPT_IN_OPTION, false ) : false;
			if ( is_bool( $val ) ) {
				return $val;
			}
			if ( is_int( $val ) ) {
				return 1 === $val;
			}
			if ( is_string( $val ) ) {
				return in_array( strtolower( trim( $val ) ), array( '1', 'true', 'yes', 'on' ), true );
			}
			return false;
		}

		/**
		 * Persist opt-in preference (autoload = false) and reconcile UsageBeacon weekly cron.
		 *
		 * @param bool $enabled Desired opt-in state.
		 * @return bool
		 */
		public static function set_opt_in( bool $enabled ): bool {
			if ( function_exists( 'update_option' ) ) {
				update_option( self::OPT_IN_OPTION, $enabled ? 1 : 0, false );
			}
			$guard = self::eco_guard();
			if ( null !== $guard ) {
				$sid = class_exists( '\WenPai\PluginCore\Telemetry\UsageBeacon' )
					? \WenPai\PluginCore\Telemetry\UsageBeacon::SERVICE_ID
					: 'telemetry_bugsink';
				$guard->set_service_enabled( $sid, $enabled );
			}
			if ( class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				$beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon( self::SLUG );
				if ( null !== $beacon ) {
					$beacon->register_cron();
				}
			}
			return true;
		}

		/**
		 * Register WPPhoto with WenPai\PluginCore\Ecosystem\SuiteRegistrar (multisite_profile: M2).
		 *
		 * @return bool
		 */
		public static function register_suite(): bool {
			if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				return false;
			}
			\WenPai\PluginCore\Ecosystem\SuiteRegistrar::register(
				array(
					'slug'              => self::SLUG,
					'name'              => ( function_exists( 'did_action' ) && did_action( 'init' ) ) ? __( '文派图库', 'wpphoto' ) : '文派图库',
					'plugin_name'       => 'WPPhoto',
					'version'           => defined( 'WPPHOTO_VERSION' ) ? (string) WPPHOTO_VERSION : '0.3.0',
					'homepage_url'      => 'https://wpcy.com/photo',
					'docs_url'          => 'https://wpcy.com/document',
					'support_url'       => 'https://wpcy.com/support',
					'multisite_profile' => 'M2',
					'store'             => class_exists( 'WPPhoto_Multisite_Store', false ) ? WPPhoto_Multisite_Store::store() : null,
					'diagnostics'       => array( __CLASS__, 'diagnostics_payload' ),
					'status'            => array( __CLASS__, 'suite_status_payload' ),
					'telemetry'         => self::beacon_spec(),
				)
			);
			return true;
		}

		/**
		 * Build secret-free diagnostic payload for SuiteRegistrar.
		 *
		 * @return array<string, mixed>
		 */
		public static function diagnostics_payload(): array {
			$snap = WPPhoto_WPCY_Bridge::live_status_snapshot();
			return array(
				'version' => defined( 'WPPHOTO_VERSION' ) ? (string) WPPHOTO_VERSION : '0.3.0',
				'health'  => isset( $snap['state'] ) ? (string) $snap['state'] : 'ok',
				'summary' => isset( $snap['summary'] ) ? (string) $snap['summary'] : '',
			);
		}

		/**
		 * Build SuiteRegistrar service status payload.
		 *
		 * @return array<string, string>
		 */
		public static function suite_status_payload(): array {
			$snap = WPPhoto_WPCY_Bridge::live_status_snapshot();
			$url  = class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::tab_url( 'gallery' ) : '';
			return array(
				'status'       => isset( $snap['state'] ) ? (string) $snap['state'] : 'ok',
				'summary'      => isset( $snap['summary'] ) ? (string) $snap['summary'] : '',
				'action_label' => __( '打开设置', 'wpphoto' ),
				'action_url'   => $url,
			);
		}

		/**
		 * Build UsageBeacon configuration spec.
		 *
		 * @return array<string, mixed>
		 */
		public static function beacon_spec(): array {
			$spec  = array(
				'endpoint'          => self::ENDPOINT_URL,
				'opt_in_option'     => self::OPT_IN_OPTION,
				'features_callback' => array( __CLASS__, 'enabled_features' ),
			);
			$guard = self::eco_guard();
			if ( null !== $guard ) {
				$spec['eco_guard'] = $guard;
			}
			return $spec;
		}

		/**
		 * Return strictly zero-PII, zero-secret list of active feature slugs.
		 *
		 * @return string[]
		 */
		public static function enabled_features(): array {
			$cfg      = class_exists( 'WPPhoto_Motu_Client', false ) ? WPPhoto_Motu_Client::get_settings() : array();
			$saved    = function_exists( 'get_option' ) ? get_option( 'wpphoto_settings', array() ) : array();
			$saved    = is_array( $saved ) ? $saved : array();
			$features = array();

			$variant    = isset( $cfg['default_variant'] ) ? (string) $cfg['default_variant'] : 'preview_1280';
			$features[] = 'variant_' . $variant;
			if ( ! empty( $cfg['cybercdn_reveal'] ) ) {
				$features[] = 'cybercdn_reveal';
			}
			if ( ! empty( $saved['preupload_webp'] ) ) {
				$features[] = 'preupload_webp';
			}
			if ( ! empty( $saved['preupload_strip_exif'] ) ) {
				$features[] = 'preupload_strip_exif';
			}
			if ( function_exists( 'is_multisite' ) && is_multisite() ) {
				$features[] = 'multisite_m2';
			}
			return $features;
		}

		/**
		 * Build D-54 help_page() telemetry_opt_in configuration array.
		 *
		 * @param array<string, mixed> $display Resolved plugin display metadata.
		 * @return array<string, mixed>
		 */
		public static function help_page_config( array $display ): array {
			$action_url = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';
			$nonce      = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( self::NONCE_ACTION ) : '';

			return array(
				'enabled'        => self::is_opted_in(),
				'option_name'    => self::OPT_IN_OPTION,
				'action_url'     => $action_url,
				'ajax_action'    => self::POST_ACTION,
				'nonce'          => $nonce,
				'nonce_name'     => '_wpnonce',
				'whitelabel'     => ! empty( $display['whitelabel'] ),
				'hide_links'     => ! empty( $display['hide_links'] ),
			);
		}

		/**
		 * Handle POST submission from the Help page telemetry opt-in card.
		 *
		 * @return void
		 */
		public static function handle_post_save(): void {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
				if ( function_exists( 'wp_die' ) ) {
					wp_die( esc_html__( '您没有足够权限修改此设置。', 'wpphoto' ) );
				}
				return;
			}

			check_admin_referer( self::NONCE_ACTION );

			$raw     = isset( $_POST[ self::OPT_IN_OPTION ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::OPT_IN_OPTION ] ) ) : '0';
			$enabled = in_array( strtolower( trim( $raw ) ), array( '1', 'true', 'yes', 'on' ), true );
			self::set_opt_in( $enabled );

			$target = class_exists( 'WPPhoto_Admin', false )
				? WPPhoto_Admin::tab_url( 'help', array( 'settings-updated' => 'true' ) )
				: 'upload.php?page=wpphoto&tab=help&settings-updated=true';
			if ( function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( $target );
				if ( ! defined( 'WPPHOTO_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
					exit;
				}
			}
		}
	}
}
