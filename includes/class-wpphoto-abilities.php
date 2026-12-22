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

		const CATEGORY         = 'wpphoto';
		const ABILITY_STATUS   = 'wpphoto/status';
		const ABILITY_SEARCH   = 'wpphoto/search-photos';
		const ABILITY_POST_REC = 'wpphoto/recommend-for-post';
		const ABILITY_IMPORT   = 'wpphoto/import-photo';
		const ECO_OPTION_KEY   = 'wpphoto_eco_services';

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
		 * Check whether administrator explicitly opted into AI/Agent Abilities (`enable_ai_abilities`, default OFF).
		 *
		 * @since 0.4.0-alpha
		 * @return bool
		 */
		public static function is_ai_abilities_enabled() {
			$opts = function_exists( 'get_option' ) && class_exists( 'WPPhoto_Admin', false )
				? get_option( WPPhoto_Admin::OPTION_KEY, array() )
				: array();
			$enabled = is_array( $opts ) && ! empty( $opts['enable_ai_abilities'] );
			if ( function_exists( 'apply_filters' ) ) {
				$enabled = (bool) apply_filters( 'wpphoto_enable_ai_abilities', $enabled );
			}
			return $enabled;
		}

		/**
		 * Register read-only `wpphoto/status` ability and opt-in AI Abilities on `wp_abilities_api_init`.
		 *
		 * @return void
		 */
		public static function register_abilities() {
			if ( ! function_exists( 'wp_register_ability' ) ) {
				return;
			}
			if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::ABILITY_STATUS ) ) ) {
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

			// Opt-in AI/Agent Abilities: strictly OFF unless admin enables `enable_ai_abilities`.
			if ( ! self::is_ai_abilities_enabled() ) {
				return;
			}

			if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::ABILITY_SEARCH ) ) ) {
				wp_register_ability(
					self::ABILITY_SEARCH,
					array(
						'label'               => function_exists( '__' ) ? __( '文派图库多维检索', 'wpphoto' ) : '文派图库多维检索',
						'description'         => '按关键词、版位（use）、安全留白区（safeZone）、明暗色调（tone）与主色检索可商用墨图素材。只读，不消耗导入额度。',
						'category'            => self::CATEGORY,
						'input_schema'        => array(
							'type'                 => 'object',
							'properties'           => array(
								'q'         => array( 'type' => 'string' ),
								'use'       => array( 'type' => 'string' ),
								'safeZone'  => array( 'type' => 'string' ),
								'tone'      => array( 'type' => 'string' ),
								'color'     => array( 'type' => 'string' ),
								'limit'     => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 12 ),
							),
							'additionalProperties' => false,
						),
						'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
						'permission_callback' => array( __CLASS__, 'check_upload_permission' ),
						'execute_callback'    => array( __CLASS__, 'execute_search_photos' ),
						'meta'                => array(
							'public'       => true,
							'show_in_rest' => true,
							'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
						),
					)
				);
			}

			if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::ABILITY_POST_REC ) ) ) {
				wp_register_ability(
					self::ABILITY_POST_REC,
					array(
						'label'               => function_exists( '__' ) ? __( '按文章语境推荐配图', 'wpphoto' ) : '按文章语境推荐配图',
						'description'         => '结合站点视觉画像与文章标题摘要推荐贴合版位的可商用配图候选列表。只读，不自动写入媒体库。',
						'category'            => self::CATEGORY,
						'input_schema'        => array(
							'type'                 => 'object',
							'properties'           => array(
								'title'     => array( 'type' => 'string' ),
								'excerpt'   => array( 'type' => 'string' ),
								'slot'      => array( 'type' => 'string' ),
								'safe_zone' => array( 'type' => 'string' ),
								'limit'     => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 12 ),
							),
							'additionalProperties' => false,
						),
						'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
						'permission_callback' => array( __CLASS__, 'check_upload_permission' ),
						'execute_callback'    => array( __CLASS__, 'execute_recommend_for_post' ),
						'meta'                => array(
							'public'       => true,
							'show_in_rest' => true,
							'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
						),
					)
				);
			}

			if ( ! ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::ABILITY_IMPORT ) ) ) {
				wp_register_ability(
					self::ABILITY_IMPORT,
					array(
						'label'               => function_exists( '__' ) ? __( '导入墨图素材至媒体库', 'wpphoto' ) : '导入墨图素材至媒体库',
						'description'         => '将指定墨图作品导入本站媒体库。需站点已开启 AI 智能体调用并配置有效 API 密钥，消耗站点当日额度。',
						'category'            => self::CATEGORY,
						'input_schema'        => array(
							'type'                 => 'object',
							'properties'           => array(
								'slug'    => array( 'type' => 'string' ),
								'variant' => array( 'type' => 'string', 'enum' => array( 'preview_1280', 'preview_1920', 'original' ) ),
								'post_id' => array( 'type' => 'integer', 'minimum' => 0 ),
							),
							'required'             => array( 'slug' ),
							'additionalProperties' => false,
						),
						'output_schema'       => array( 'type' => 'object', 'additionalProperties' => true ),
						'permission_callback' => array( __CLASS__, 'check_upload_permission' ),
						'execute_callback'    => array( __CLASS__, 'execute_import_photo' ),
						'meta'                => array(
							'public'       => true,
							'show_in_rest' => true,
							'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
						),
					)
				);
			}
		}

		/**
		 * Enforce upload capability gate for media search/recommend/import abilities.
		 *
		 * @return bool
		 */
		public static function check_upload_permission() {
			return function_exists( 'current_user_can' ) && current_user_can( 'upload_files' );
		}

		/**
		 * Execute `wpphoto/search-photos`.
		 *
		 * @param mixed $input Ability input.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function execute_search_photos( $input = array() ) {
			if ( ! self::is_ai_abilities_enabled() ) {
				return new WP_Error( 'wpphoto_abilities_disabled', __( '当前站点未开启 AI 智能体调用图库开关。', 'wpphoto' ), array( 'status' => 403 ) );
			}
			$in  = is_array( $input ) ? $input : array();
			$cfg = WPPhoto_Motu_Client::get_settings();
			return WPPhoto_Motu_Client::search(
				array(
					'q'              => isset( $in['q'] ) ? trim( (string) $in['q'] ) : '',
					'use'            => isset( $in['use'] ) ? trim( (string) $in['use'] ) : '',
					'safeZone'       => isset( $in['safeZone'] ) ? trim( (string) $in['safeZone'] ) : '',
					'tone'           => isset( $in['tone'] ) ? trim( (string) $in['tone'] ) : '',
					'color'          => isset( $in['color'] ) ? trim( (string) $in['color'] ) : '',
					'commercialSafe' => ! empty( $cfg['commercial_safe_only'] ),
					'limit'          => isset( $in['limit'] ) ? max( 1, min( 12, (int) $in['limit'] ) ) : 6,
				)
			);
		}

		/**
		 * Execute `wpphoto/recommend-for-post`.
		 *
		 * @param mixed $input Ability input.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function execute_recommend_for_post( $input = array() ) {
			if ( ! self::is_ai_abilities_enabled() ) {
				return new WP_Error( 'wpphoto_abilities_disabled', __( '当前站点未开启 AI 智能体调用图库开关。', 'wpphoto' ), array( 'status' => 403 ) );
			}
			$in = is_array( $input ) ? $input : array();
			return WPPhoto_Mind_Bridge::recommend_for_post(
				array(
					'title'     => isset( $in['title'] ) ? (string) $in['title'] : '',
					'excerpt'   => isset( $in['excerpt'] ) ? (string) $in['excerpt'] : '',
					'slot'      => isset( $in['slot'] ) ? (string) $in['slot'] : 'web_blog_cover',
					'safe_zone' => isset( $in['safe_zone'] ) ? (string) $in['safe_zone'] : '',
					'limit'     => isset( $in['limit'] ) ? max( 1, min( 12, (int) $in['limit'] ) ) : 6,
				)
			);
		}

		/**
		 * Execute `wpphoto/import-photo` with strict economic & API Key guard.
		 *
		 * Automated agent imports must have a configured `mp_live_*` API key and positive
		 * daily quota so non-interactive bots cannot drain keyless free tiers.
		 *
		 * @param mixed $input Ability input.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function execute_import_photo( $input = array() ) {
			if ( ! self::is_ai_abilities_enabled() ) {
				return new WP_Error( 'wpphoto_abilities_disabled', __( '当前站点未开启 AI 智能体调用图库开关。', 'wpphoto' ), array( 'status' => 403 ) );
			}
			if ( '' === WPPhoto_Motu_Client::get_api_key() ) {
				return new WP_Error(
					'wpphoto_ability_key_required',
					__( '通过 AI 智能体自动导入图片需先在文派图库设置中配置有效的 API 密钥。', 'wpphoto' ),
					array( 'status' => 403 )
				);
			}
			$quota = WPPhoto_Motu_Client::get_quota_snapshot();
			if ( (int) $quota['daily_remaining'] <= 0 ) {
				return new WP_Error(
					'wpphoto_ability_quota_exceeded',
					__( '本站当日 API 导入额度已用完，请明日再试或前往墨图图库网页手动下载。', 'wpphoto' ),
					array( 'status' => 429 )
				);
			}
			$in   = is_array( $input ) ? $input : array();
			$slug = isset( $in['slug'] ) ? (string) $in['slug'] : '';
			return WPPhoto_Media_Importer::import_by_slug(
				$slug,
				array(
					'variant' => isset( $in['variant'] ) ? (string) $in['variant'] : 'preview_1280',
					'post_id' => isset( $in['post_id'] ) ? max( 0, (int) $in['post_id'] ) : 0,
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
				'geo_image_schema'        => ! empty( $admin_opts['geo_image_schema'] ),
				'enable_ai_abilities'     => ! empty( $admin_opts['enable_ai_abilities'] ),
				'wpmind_ready'            => function_exists( 'wpphoto_is_wpmind_active' ) && wpphoto_is_wpmind_active(),
				'site_icon_configured'    => function_exists( 'get_option' ) && (int) get_option( 'site_icon', 0 ) > 0,
				'eco_services'            => $eco_states,
			);
		}
	}
}
