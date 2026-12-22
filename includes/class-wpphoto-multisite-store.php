<?php
/**
 * Multisite M2 site-scoped option store and cleanup bridge for WPPhoto (MULTISITE-STD-2026-20).
 *
 * Wraps WenPai\PluginCore\Storage\MultisiteOptionStore (MODE_SITE_ONLY) around
 * `wpphoto_settings` with 100% backward compatibility, API key scrubbing on export,
 * subsite menu visibility guard, blog_id-isolated cache paths, and wp_delete_site cleanup.
 *
 * @package WPPhoto
 * @since   0.3.1
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Multisite_Store', false ) ) {

	/**
	 * Manages M2 site-scoped MultisiteOptionStore integration for WPPhoto.
	 */
	final class WPPhoto_Multisite_Store {

		const SLUG         = 'wpphoto';
		const STORE_OPTION = 'wpphoto_settings';
		const SECRET_KEYS  = array( 'motu_api_key' );

		/**
		 * Cached MultisiteOptionStore instances keyed by blog_id.
		 *
		 * @var array<int, object>
		 */
		private static $stores = array();

		/**
		 * Whether wp_delete_site cleanup hook has been registered.
		 *
		 * @var bool
		 */
		private static $cleanup_registered = false;

		/**
		 * Reset cached store instances for unit tests.
		 *
		 * @return void
		 */
		public static function reset_for_tests(): void {
			self::$stores             = array();
			self::$cleanup_registered = false;
		}

		/**
		 * Canonical site-scoped option defaults for WPPhoto.
		 *
		 * @return array<string, mixed>
		 */
		public static function defaults(): array {
			return array(
				'default_variant'      => 'preview_1280',
				'commercial_safe_only' => true,
				'cybercdn_reveal'      => true,
				'include_attribution'  => true,
				'reuse_existing'       => true,
				'api_motuicons'        => true,
				'api_cravatar_probe'   => true,
				'motu_api_key'         => '',
				'preupload_webp'       => true,
				'preupload_max_edge'   => true,
				'preupload_strip_exif' => true,
				'preupload_watermark'  => false,
			);
		}

		/**
		 * Return M2 site-scoped MultisiteOptionStore instance when PluginCore is active.
		 *
		 * @return \WenPai\PluginCore\Storage\MultisiteOptionStore|null
		 */
		public static function store() {
			if ( ! class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore' ) ) {
				return null;
			}
			$blog_id = function_exists( 'get_current_blog_id' ) ? max( 1, (int) get_current_blog_id() ) : 1;
			if ( ! isset( self::$stores[ $blog_id ] ) ) {
				self::$stores[ $blog_id ] = new \WenPai\PluginCore\Storage\MultisiteOptionStore(
					self::SLUG,
					self::STORE_OPTION,
					\WenPai\PluginCore\Storage\MultisiteOptionStore::MODE_SITE_ONLY,
					array(
						'defaults' => self::defaults(),
						'autoload' => true,
					)
				);
			}
			return self::$stores[ $blog_id ];
		}

		/**
		 * Export schema-whitelisted configuration with motu_api_key scrubbed unconditionally.
		 *
		 * @return array<string, mixed>
		 */
		public static function export_scrubbed_config(): array {
			$store = self::store();
			if ( null !== $store ) {
				return $store->export_config( false, array(), self::SECRET_KEYS );
			}
			$opts = function_exists( 'get_option' ) ? get_option( self::STORE_OPTION, self::defaults() ) : self::defaults();
			$opts = is_array( $opts ) ? $opts : self::defaults();
			foreach ( self::SECRET_KEYS as $sk ) {
				unset( $opts[ $sk ] );
			}
			return array(
				'schema_version' => 1,
				'plugin'         => self::SLUG,
				'scope'          => 'site',
				'data'           => $opts,
			);
		}

		/**
		 * Whether subsite menu should be hidden for the current user under Multisite policy.
		 *
		 * @return bool
		 */
		public static function should_hide_subsite_menu(): bool {
			$store = self::store();
			return null !== $store && $store->should_hide_subsite_menu();
		}

		/**
		 * Return blog_id-scoped cache directory for WPPhoto.
		 *
		 * @param int|null $blog_id Optional explicit blog ID.
		 * @return string
		 */
		public static function scoped_cache_dir( ?int $blog_id = null ): string {
			if ( class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore' ) ) {
				return \WenPai\PluginCore\Storage\MultisiteOptionStore::scoped_cache_dir( self::SLUG, false, $blog_id );
			}
			$resolved = null !== $blog_id && $blog_id > 0 ? $blog_id : 1;
			return rtrim( sys_get_temp_dir(), '/\\' ) . '/wp-content/cache/wenpai/wpphoto/site-' . $resolved . '/';
		}

		/**
		 * Register wp_delete_site hook to purge deleted subsite options, crons, transients, and cache dir.
		 *
		 * @return void
		 */
		public static function register_cleanup_hook(): void {
			if ( self::$cleanup_registered ) {
				return;
			}
			$store = self::store();
			if ( null === $store ) {
				return;
			}
			$store->register_site_delete_cleanup( array( __CLASS__, 'cleanup_deleted_blog' ) );
			self::$cleanup_registered = true;
		}

		/**
		 * Purge all WPPhoto per-blog options, demo keys, transients, crons, and scoped cache dir on site deletion.
		 *
		 * @param int $blog_id Deleted subsite ID.
		 * @return void
		 */
		public static function cleanup_deleted_blog( int $blog_id ): void {
			if ( $blog_id <= 0 ) {
				return;
			}
			$extra_keys = array(
				'wpphoto_gallery_settings',
				'wpphoto_motu_api_key',
				'wpphoto_site_icon_meta',
				'wpphoto_daily_quota_v1',
				'wpphoto_icon_daily_quota_v1',
				'wpphoto_icons_library_v1',
				'wpphoto_telemetry_opt_in',
				'wpphoto_eco_services',
				'_wpphoto_demo_backup',
				'_wpphoto_demo_state',
				'_wpphoto_demo_stats',
			);
			$store      = self::store();
			if ( null !== $store ) {
				$store->cleanup_deleted_site( $blog_id, $extra_keys );
			}

			if ( function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) ) {
				switch_to_blog( $blog_id );
				try {
					if ( function_exists( 'delete_transient' ) ) {
						delete_transient( 'wpphoto_mp_daily_v2' );
						delete_transient( 'wpphoto_mp_daily' );
					}
					if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
						wp_clear_scheduled_hook( 'wpphoto_daily_pick_refresh' );
						wp_clear_scheduled_hook( 'wenpai_core_usage_beacon_wpphoto' );
					}
				} finally {
					restore_current_blog();
				}
			}
		}

		/**
		 * Render compact M2 site-isolation scope banner inside Multisite admin screens.
		 *
		 * @return void
		 */
		public static function render_scope_banner(): void {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return;
			}
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'multisite_scope_banner' ) ) {
				return;
			}
			Wenpai_Admin_UI::multisite_scope_banner(
				array(
					'scope' => 'site',
					'title' => __( '文派多站点：当前子站独立配置', 'wpphoto' ),
					'desc'  => __( '当前子站的图库导入规格、上传前处理规则、编辑器图标集与额度缓存按站点独立隔离，修改仅对本子站生效。', 'wpphoto' ),
				)
			);
		}
	}
}
