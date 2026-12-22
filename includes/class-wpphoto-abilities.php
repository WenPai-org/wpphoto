<?php
/**
 * WordPress 6.9+ Core Abilities and EcoServiceGuard bridge for WPPhoto.
 *
 * Exposes a single read-only diagnostic ability (`wpphoto/status`) gated by
 * `manage_options` and returning non-secret configuration flags only.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Abilities', false ) ) {

	/**
	 * Read-only WP 6.9+ Ability and canonical EcoServiceGuard helper.
	 */
	class WPPhoto_Abilities {

		const CATEGORY       = 'wpphoto';
		const ABILITY_STATUS = 'wpphoto/status';
		const ECO_OPTION_KEY = 'wpphoto_eco_services';

		/**
		 * Canonical WenPai ecosystem service IDs used by WPPhoto.
		 *
		 * @var array<int, string>
		 */
		const DECLARED_SERVICES = array(
			'wpbridge_updates',
			'motucloud_media',
			'cravatar_media',
		);

		/** @var \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null */
		private static $eco_guard = null;

		/**
		 * Register WP 6.9+ Abilities API hooks cleanly when WordPress loads.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			if ( ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
			add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 20 );
		}

		/**
		 * Return the shared EcoServiceGuard instance for WPPhoto canonical services.
		 *
		 * @param bool $fresh Force re-instantiation (for unit tests).
		 * @return \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
		 */
		public static function eco_service_guard( $fresh = false ) {
			if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) ) {
				return null;
			}
			if ( $fresh || null === self::$eco_guard ) {
				self::$eco_guard = new \WenPai\PluginCore\Ecosystem\EcoServiceGuard(
					'wpphoto',
					self::DECLARED_SERVICES,
					array(
						'option_key' => self::ECO_OPTION_KEY,
						'env_prefix' => 'WPPHOTO',
					)
				);
			}
			return self::$eco_guard;
		}

		/**
		 * Check whether a declared canonical ecosystem service is currently enabled.
		 *
		 * @param string $service_id Canonical catalog service ID.
		 * @return bool
		 */
		public static function is_eco_service_enabled( $service_id ) {
			$guard = self::eco_service_guard();
			if ( null === $guard ) {
				return true;
			}
			return $guard->is_service_enabled( (string) $service_id );
		}

		/**
		 * Register `wpphoto` ability category on `wp_abilities_api_categories_init`.
		 *
		 * @return void
		 */
		public static function register_category() {
			if ( ! function_exists( 'wp_register_ability_category' ) ) {
				return;
			}
			if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY ) ) {
				return;
			}
			wp_register_ability_category(
				self::CATEGORY,
				array(
					'label'       => function_exists( '__' ) ? __( '文派图库', 'wpphoto' ) : '文派图库',
					'description' => function_exists( '__' ) ? __( '文派图库运行状态与安全配置只读诊断工具。', 'wpphoto' ) : '文派图库运行状态与安全配置只读诊断工具。',
				)
			);
		}

		/**
		 * Register read-only `wpphoto/status` ability on `wp_abilities_api_init`.
		 *
		 * @return void
		 */
		public static function register_abilities() {
			if ( ! function_exists( 'wp_register_ability' ) ) {
				return;
			}
			if ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::ABILITY_STATUS ) ) {
				return;
			}
			wp_register_ability(
				self::ABILITY_STATUS,
				array(
					'label'               => function_exists( '__' ) ? __( '文派图库状态诊断', 'wpphoto' ) : '文派图库状态诊断',
					'description'         => '返回文派图库版本号、双核套件版本、图库与安全开关等非敏感状态摘要。只读，不返回任何密钥或令牌。',
					'category'            => self::CATEGORY,
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => array(),
						'additionalProperties' => false,
					),
					'output_schema'       => array(
						'type'                 => 'object',
						'additionalProperties' => true,
					),
					'permission_callback' => array( __CLASS__, 'check_permission' ),
					'execute_callback'    => array( __CLASS__, 'execute_status' ),
					'meta'                => array(
						'public'       => true,
						'show_in_rest' => true,
						'annotations'  => array(
							'readonly'    => true,
							'destructive' => false,
							'idempotent'  => true,
						),
					),
				)
			);
		}

		/**
		 * Enforce administrator capability gate.
		 *
		 * @return bool
		 */
		public static function check_permission() {
			return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
		}

		/**
		 * Return read-only, non-secret status summary for WPPhoto.
		 *
		 * @param mixed $input Optional input (unused).
		 * @return array<string, mixed>
		 */
		public static function execute_status( $input = null ) {
			unset( $input );

			$admin_opts   = function_exists( 'get_option' ) && class_exists( 'WPPhoto_Admin', false )
				? get_option( WPPhoto_Admin::OPTION_KEY, array() )
				: array();
			$gallery_opts = function_exists( 'get_option' ) && class_exists( 'WPPhoto_Motu_Client', false )
				? get_option( WPPhoto_Motu_Client::OPTION_SETTINGS, array() )
				: array();
			$api_key_raw  = function_exists( 'get_option' ) && class_exists( 'WPPhoto_Motu_Client', false )
				? trim( (string) get_option( WPPhoto_Motu_Client::OPTION_API_KEY, '' ) )
				: '';

			$admin_opts   = is_array( $admin_opts ) ? $admin_opts : array();
			$gallery_opts = is_array( $gallery_opts ) ? $gallery_opts : array();

			$kit_info  = function_exists( 'wenpai_admin_ui_info' ) ? wenpai_admin_ui_info() : array();
			$core_info = function_exists( 'wenpai_plugin_core_info' ) ? wenpai_plugin_core_info() : array();

			$eco_states = array();
			$guard      = self::eco_service_guard();
			foreach ( self::DECLARED_SERVICES as $sid ) {
				$eco_states[ $sid ] = null !== $guard ? $guard->is_service_enabled( $sid ) : true;
			}

			return array(
				'plugin'                  => 'wpphoto',
				'version'                 => defined( 'WPPHOTO_VERSION' ) ? (string) WPPHOTO_VERSION : '',
				'active'                  => true,
				'kit_version'             => isset( $kit_info['version'] ) ? (string) $kit_info['version'] : '',
				'core_version'            => isset( $core_info['version'] ) ? (string) $core_info['version'] : '',
				'updater_via_plugincore'  => class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ),
				'offline_mode'            => class_exists( 'WPPhoto_Motu_Client', false ) ? (bool) WPPhoto_Motu_Client::is_offline_mode() : false,
				'motu_api_key_configured' => '' !== $api_key_raw,
				'cybercdn_reveal'         => ! array_key_exists( 'cybercdn_reveal', $gallery_opts ) || ! empty( $gallery_opts['cybercdn_reveal'] ),
				'commercial_safe_only'    => ! array_key_exists( 'commercial_safe_only', $gallery_opts ) || ! empty( $gallery_opts['commercial_safe_only'] ),
				'api_cravatar_probe'      => ! array_key_exists( 'api_cravatar_probe', $admin_opts ) || ! empty( $admin_opts['api_cravatar_probe'] ),
				'svg_upload_enabled'      => ! empty( $admin_opts['svg_upload_enabled'] ),
				'site_icon_configured'    => function_exists( 'get_option' ) && (int) get_option( 'site_icon', 0 ) > 0,
				'eco_services'            => $eco_states,
			);
		}
	}
}
