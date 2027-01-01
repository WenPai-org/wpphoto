<?php
/**
 * Plugin Name: 文派图库
 * Plugin URI: https://wpcy.com/photo
 * Description: 文派图库（WPPhoto）：提供可商用高清配图检索入库、编辑器矢量图标、站点图标包导入、上传前压缩与防盗水印、SVG 安全过滤。
 * Version: 0.3.0
 * Requires at least: 6.2
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * Author: 文派开源
 * Author URI: https://wpcy.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wpphoto
 * Domain Path: /languages
 * Update URI: https://updates.wenpai.net
 *
 * @package WPPhoto
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPPHOTO_VERSION', '0.3.0' );
define( 'WPPHOTO_FILE', __FILE__ );
define( 'WPPHOTO_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPPHOTO_URL', plugin_dir_url( __FILE__ ) );
define( 'WPPHOTO_BASENAME', plugin_basename( __FILE__ ) );

// Load wenpai-admin-ui kit at plugin load time so its plugins_loaded@1 registry
// picks the newest kit version across all active WenPai plugins.
if ( file_exists( WPPHOTO_DIR . 'lib/wenpai-admin-ui/php/load.php' ) ) {
	require_once WPPHOTO_DIR . 'lib/wenpai-admin-ui/php/load.php';
}
if ( file_exists( WPPHOTO_DIR . 'lib/wenpai-admin-ui/core/load.php' ) ) {
	require_once WPPHOTO_DIR . 'lib/wenpai-admin-ui/core/load.php';
}

require_once WPPHOTO_DIR . 'includes/api.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-svg-sanitizer.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-svg-upload.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-motu-mapper.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-discover-cache.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-quota.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-motu-client.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-media-importer.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-cybercdn-reveal.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-preupload.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-editor-picker.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-icons-registry.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-package-importer.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-rest-icons.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-rest-package.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-rest-site-icon.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-rest-gallery.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-multisite-store.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-telemetry.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-mind-bridge.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-mind-recommender.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-site-audit.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-rest-intelligence.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-wpcy-bridge.php';
require_once WPPHOTO_DIR . 'includes/demo/class-wpphoto-demo-catalog.php';
require_once WPPHOTO_DIR . 'includes/demo/class-wpphoto-demo-fixtures.php';
require_once WPPHOTO_DIR . 'includes/demo/class-wpphoto-demo-cli.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-updater.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-abilities.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-admin-shortcuts.php';
require_once WPPHOTO_DIR . 'includes/admin/class-wpphoto-admin-schema.php';
require_once WPPHOTO_DIR . 'includes/admin/class-wpphoto-admin.php';
require_once WPPHOTO_DIR . 'includes/admin/class-wpphoto-admin-overview.php';
require_once WPPHOTO_DIR . 'includes/admin/class-wpphoto-admin-gallery.php';
require_once WPPHOTO_DIR . 'includes/admin/class-wpphoto-admin-icons.php';
require_once WPPHOTO_DIR . 'includes/admin/class-wpphoto-admin-favicon.php';
require_once WPPHOTO_DIR . 'includes/admin/class-wpphoto-admin-settings.php';
require_once WPPHOTO_DIR . 'includes/admin/class-wpphoto-admin-toolbox.php';

/**
 * Load WPPhoto translations on `init` (WordPress 6.7+ just-in-time textdomain requirement).
 *
 * @return void
 */
function wpphoto_load_textdomain() {
	if ( function_exists( 'load_plugin_textdomain' ) ) {
		load_plugin_textdomain( 'wpphoto', false, dirname( WPPHOTO_BASENAME ) . '/languages' );
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'init', 'wpphoto_load_textdomain', 1 );
}

/**
 * Boot WPPhoto core services.
 *
 * @return void
 */
function wpphoto_boot() {
	WPPhoto_SVG_Upload::register_hooks();
	WPPhoto_Preupload::register_hooks();
	WPPhoto_Editor_Picker::register_hooks();
	WPPhoto_Icons_Registry::register_hooks();
	WPPhoto_REST_Icons::register_hooks();
	WPPhoto_REST_Package::register_hooks();
	WPPhoto_REST_Site_Icon::register_hooks();
	WPPhoto_REST_Gallery::register_hooks();
	WPPhoto_Mind_Bridge::register_hooks();
	WPPhoto_REST_Intelligence::register_hooks();
	WPPhoto_CyberCDN_Reveal::register_hooks();
	if ( function_exists( 'is_multisite' ) && is_multisite() ) {
		WPPhoto_Multisite_Store::register_cleanup_hook();
	}
	WPPhoto_WPCY_Bridge::register_hooks();
	WPPhoto_Motu_Client::register_daily_cron();
	if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
		WP_CLI::add_command( 'wpphoto demo', 'WPPhoto_Demo_CLI' );
	}
	WPPhoto_Admin_Shortcuts::register_hooks();
	WPPhoto_Admin::register_hooks();
	WPPhoto_Abilities::register_hooks();
}
add_action( 'plugins_loaded', 'wpphoto_boot', 15 );
add_action( 'plugins_loaded', array( 'WPPhoto_Updater', 'boot' ), 20 );

/**
 * Clean up scheduled background cron events on plugin deactivation.
 *
 * @param bool $network_wide Whether deactivated network-wide on Multisite.
 * @return void
 */
function wpphoto_deactivate( $network_wide = false ) {
	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		wp_clear_scheduled_hook( WPPhoto_Motu_Client::DAILY_CRON_HOOK );
		wp_clear_scheduled_hook( 'wenpai_core_usage_beacon_wpphoto' );
	}
	if ( $network_wide && function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) && function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) ) {
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		if ( is_array( $site_ids ) ) {
			foreach ( $site_ids as $blog_id ) {
				switch_to_blog( (int) $blog_id );
				try {
					if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
						wp_clear_scheduled_hook( WPPhoto_Motu_Client::DAILY_CRON_HOOK );
						wp_clear_scheduled_hook( 'wenpai_core_usage_beacon_wpphoto' );
					}
				} finally {
					restore_current_blog();
				}
			}
		}
	}
}
if ( function_exists( 'register_deactivation_hook' ) ) {
	register_deactivation_hook( WPPHOTO_FILE, 'wpphoto_deactivate' );
}

// Bisheng Open Plugin Editable Contract v1.0 (zero lock-in; lazy path registration only).
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'bisheng_plugin_manifests', static function ( $manifests ) {
		if ( is_array( $manifests ) ) {
			$manifests['wpphoto'] = __DIR__ . '/bisheng.json';
		}
		return $manifests;
	} );
}
