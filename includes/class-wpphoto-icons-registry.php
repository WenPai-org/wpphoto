<?php
/**
 * WordPress 7.2 Core Icons API integration for Motuicons (`api.motucloud.com`).
 *
 * Registers commercial-safe MotuCloud icon collections (`motu-*`) into WordPress Core
 * `WP_Icon_Collections_Registry` and `WP_Icons_Registry` using local `file_path`
 * lazy-loading so `core/icon` blocks render with zero external frontend requests.
 * Direct remote API installs respect daily tiered quotas, while local SVG & web ZIP
 * imports are completely unrestricted.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

require_once __DIR__ . '/class-wpphoto-icons-packs.php';

if ( ! class_exists( 'WPPhoto_Icons_Registry', false ) ) {

	/**
	 * Manages local SVG icons, WP 7.2 Core Icons API registration, and `[wpphoto_icon]` fallback.
	 */
	class WPPhoto_Icons_Registry {

		const OPTION_STATE        = 'wpphoto_icons_library_v1';
		const COLLECTION_PREFIX   = 'motu-';
		const CUSTOM_COLLECTION   = 'motu-custom';
		const MAX_ICONS_SITE      = 500;
		const MOTU_ICONS_WEB_URL  = 'https://icons.motucloud.com/?from=wpphoto';
		const MOTU_ICONS_API_BASE = 'https://api.motucloud.com/api';

		public static function register_hooks() {
			add_action( 'init', array( __CLASS__, 'register_with_wp_core' ), 20 );
			if ( function_exists( 'add_shortcode' ) ) {
				add_shortcode( 'wpphoto_icon', array( __CLASS__, 'render_shortcode' ) );
			}
		}

		public static function core_api_available() {
			return function_exists( 'wp_register_icon_collection' )
				&& function_exists( 'wp_register_icon' )
				&& class_exists( 'WP_Icons_Registry', false )
				&& class_exists( 'WP_Icon_Collections_Registry', false );
		}

		public static function get_state() {
			$default = array( 'packs' => array(), 'icons' => array() );
			if ( ! function_exists( 'get_option' ) ) {
				return $default;
			}
			$raw = get_option( self::OPTION_STATE, $default );
			if ( ! is_array( $raw ) ) {
				return $default;
			}
			$packs = isset( $raw['packs'] ) && is_array( $raw['packs'] ) ? array_values( array_unique( array_map( 'sanitize_key', $raw['packs'] ) ) ) : array();
			$icons = isset( $raw['icons'] ) && is_array( $raw['icons'] ) ? $raw['icons'] : array();
			return array( 'packs' => $packs, 'icons' => $icons );
		}

		public static function save_state( array $state ) {
			if ( function_exists( 'update_option' ) ) {
				update_option( self::OPTION_STATE, $state, false );
			}
		}

		public static function cache_dir() {
			if ( function_exists( 'wp_upload_dir' ) ) {
				$up = wp_upload_dir();
				if ( is_array( $up ) && ! empty( $up['basedir'] ) ) {
					return rtrim( (string) $up['basedir'], '/\\' ) . '/wpphoto-icons';
				}
			}
			return '';
		}

		public static function normalize_svg_for_wp_core( $svg ) {
			return WPPhoto_Icons_Packs::normalize_svg_for_wp_core( $svg );
		}

		public static function clean_slug( $raw ) {
			$slug = strtolower( trim( (string) $raw ) );
			$slug = preg_replace( '/[^a-z0-9_-]+/', '-', $slug );
			$slug = trim( (string) $slug, '-_' );
			return strlen( $slug ) > 64 ? substr( $slug, 0, 64 ) : $slug;
		}

		public static function collection_slug_for_set( $set ) {
			$clean = self::clean_slug( $set );
			if ( '' === $clean || 'custom' === $clean ) {
				return self::CUSTOM_COLLECTION;
			}
			return self::COLLECTION_PREFIX . $clean;
		}

		/**
		 * Install one SVG icon locally and register into WP 7.2 Core Icons API.
		 *
		 * When `$svg_raw` is empty, fetches from `api.motucloud.com` and enforces the daily
		 * Icons API quota. When `$svg_raw` is supplied (local SVG / ZIP downloaded from web),
		 * no API quota is consumed.
		 *
		 * @param string   $set      Source set slug (`lucide`, `tabler`, `ri`, `custom`, etc.).
		 * @param string   $name     Icon slug within set.
		 * @param string   $label    Human-readable label.
		 * @param string[] $keywords Optional search keywords.
		 * @param string   $svg_raw  Optional pre-supplied SVG (skips remote fetch & API quota).
		 * @param string   $set_name Optional display name from `api.motucloud.com`.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function install_icon( $set, $name, $label = '', array $keywords = array(), $svg_raw = '', $set_name = '' ) {
			$clean_set  = self::clean_slug( $set );
			$clean_name = self::clean_slug( $name );
			if ( '' === $clean_set || '' === $clean_name ) {
				return new WP_Error( 'wpphoto_invalid_icon', __( '暂时无法识别图标名称，请重新选择图标。', 'wpphoto' ), array( 'status' => 400 ) );
			}

			$state      = self::get_state();
			$col        = self::collection_slug_for_set( $clean_set );
			$fqn        = $col . '/' . $clean_name;
			$is_remote  = '' === trim( (string) $svg_raw );
			$already_in = isset( $state['icons'][ $fqn ] );

			if ( ! $already_in && count( $state['icons'] ) >= self::MAX_ICONS_SITE ) {
				return new WP_Error(
					'wpphoto_icon_site_cap',
					sprintf(
						/* translators: %d: max site icons. */
						__( '本站已启用 %d 枚图标，为保持编辑器响应轻快请先移除闲置图标。', 'wpphoto' ),
						self::MAX_ICONS_SITE
					),
					array( 'status' => 429 )
				);
			}

			if ( $is_remote && ! $already_in ) {
				$quota = WPPhoto_Quota::get_icon_snapshot();
				if ( (int) $quota['daily_remaining'] <= 0 ) {
					return new WP_Error(
						'wpphoto_icon_quota_exceeded',
						__( '今日站内直装图标额度已用完；在墨图爱可下载 SVG 拖入「本站已启用」导入不受影响，或配置 API 密钥提升站内额度。', 'wpphoto' ),
						array( 'status' => 429, 'icon_quota' => $quota )
					);
				}
			}

			if ( $is_remote ) {
				if ( class_exists( 'WPPhoto_Motu_Client', false ) && WPPhoto_Motu_Client::is_offline_mode() ) {
					return new WP_Error( 'wpphoto_offline_mode', __( '当前站点处于离线模式，暂时无法拉取在线图标。', 'wpphoto' ), array( 'status' => 503 ) );
				}
				if ( ! function_exists( 'wp_remote_get' ) ) {
					return new WP_Error( 'wpphoto_no_http', __( '暂时无法发起图标拉取请求。', 'wpphoto' ), array( 'status' => 500 ) );
				}
				$is_admin_get = function_exists( 'is_admin' ) && is_admin()
					&& ! ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() )
					&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
					&& ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' === strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) );
				if ( $is_admin_get ) {
					return new WP_Error( 'wpphoto_render_http_blocked', __( '禁止在页面渲染阶段同步拉取远程图标。', 'wpphoto' ), array( 'status' => 400 ) );
				}
				$url  = self::MOTU_ICONS_API_BASE . '/' . rawurlencode( $clean_set ) . '/' . rawurlencode( $clean_name ) . '.svg';
				$resp = wp_remote_get(
					$url,
					array(
						'timeout' => 10,
						'headers' => array(
							'Accept'     => 'image/svg+xml,*/*',
							'User-Agent' => 'WPPhoto/' . ( defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0' ) . ' (WordPress; +https://wpcy.com/photo)',
						),
					)
				);
				if ( is_wp_error( $resp ) ) {
					return $resp;
				}
				$code = (int) wp_remote_retrieve_response_code( $resp );
				if ( $code < 200 || $code >= 300 ) {
					return new WP_Error( 'wpphoto_icon_fetch_failed', __( '暂时无法获取该矢量图标，请稍后重试。', 'wpphoto' ), array( 'status' => 502 ) );
				}
				$svg_raw = (string) wp_remote_retrieve_body( $resp );
			}

			$normalized = self::normalize_svg_for_wp_core( $svg_raw );
			if ( '' === $normalized ) {
				return new WP_Error( 'wpphoto_invalid_svg', __( '该图标未通过矢量安全净化校验，无法加入站点图标库。', 'wpphoto' ), array( 'status' => 400 ) );
			}

			$dir = self::cache_dir();
			if ( '' === $dir ) {
				return new WP_Error( 'wpphoto_upload_dir_missing', __( '暂时无法定位站点上传目录，无法写入本地图标缓存。', 'wpphoto' ), array( 'status' => 500 ) );
			}
			$sub_dir = $dir . '/' . $clean_set;
			if ( ! is_dir( $sub_dir ) && function_exists( 'wp_mkdir_p' ) ) {
				wp_mkdir_p( $sub_dir );
			}
			$file_path = $sub_dir . '/' . $clean_name . '.svg';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing sanitized SVG cache file.
			if ( false === file_put_contents( $file_path, $normalized ) ) {
				return new WP_Error( 'wpphoto_icon_write_failed', __( '暂时无法写入图标缓存文件，请检查上传目录权限。', 'wpphoto' ), array( 'status' => 500 ) );
			}

			$clean_label = '' !== trim( (string) $label ) ? sanitize_text_field( (string) $label ) : $clean_name;
			$clean_kw    = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $keywords ) ) ) );
			$short_set   = WPPhoto_Icons_Packs::short_set_label( $clean_set, $set_name );

			$entry = array(
				'name'       => $fqn,
				'set'        => $clean_set,
				'set_label'  => $short_set,
				'icon'       => $clean_name,
				'collection' => $col,
				'label'      => $clean_label,
				'keywords'   => $clean_kw,
				'rel_path'   => $clean_set . '/' . $clean_name . '.svg',
				'installed'  => gmdate( 'c' ),
			);

			$state['icons'][ $fqn ] = $entry;
			self::save_state( $state );

			$icon_quota = ( $is_remote && ! $already_in ) ? WPPhoto_Quota::record_icon_usage() : WPPhoto_Quota::get_icon_snapshot();

			self::register_single_icon_now( $entry );

			if ( function_exists( 'do_action' ) ) {
				do_action( 'wpphoto_icon_registered', $fqn, $entry );
			}

			return array_merge( $entry, array( 'svg' => $normalized, 'icon_quota' => $icon_quota ) );
		}

		public static function remove_icon( $fqn ) {
			$state = self::get_state();
			$key   = strtolower( trim( (string) $fqn ) );
			if ( ! isset( $state['icons'][ $key ] ) ) {
				return false;
			}
			self::delete_cached_file( $state['icons'][ $key ] );
			unset( $state['icons'][ $key ] );
			self::save_state( $state );
			return true;
		}

		public static function register_with_wp_core() {
			if ( ! self::core_api_available() ) {
				return 0;
			}
			$state = self::get_state();
			if ( empty( $state['icons'] ) ) {
				return 0;
			}
			$count = 0;
			foreach ( $state['icons'] as $entry ) {
				if ( is_array( $entry ) && self::register_single_icon_now( $entry ) ) {
					$count++;
				}
			}
			return $count;
		}

		public static function get_icon_svg( $fqn, array $args = array() ) {
			$key = strtolower( trim( (string) $fqn ) );
			if ( '' === $key ) {
				return '';
			}
			if ( function_exists( 'wp_get_icon' ) && class_exists( 'WP_Icons_Registry', false ) && WP_Icons_Registry::get_instance()->is_registered( $key ) ) {
				return (string) wp_get_icon( $key, $args );
			}
			$state = self::get_state();
			if ( ! isset( $state['icons'][ $key ] ) ) {
				return '';
			}
			$path = self::resolve_entry_path( $state['icons'][ $key ] );
			if ( '' === $path || ! is_readable( $path ) ) {
				return '';
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local cached SVG.
			$svg = (string) file_get_contents( $path );
			if ( '' === $svg ) {
				return '';
			}
			$size = isset( $args['size'] ) && is_numeric( $args['size'] ) ? max( 8, (int) $args['size'] ) : 24;
			$svg  = preg_replace( '/\s(width|height)="[^"]*"/i', '', $svg );
			return (string) preg_replace( '/<svg\b/i', '<svg width="' . $size . '" height="' . $size . '"', $svg, 1 );
		}

		public static function render_shortcode( $atts ) {
			$a = function_exists( 'shortcode_atts' )
				? shortcode_atts( array( 'name' => '', 'size' => 24, 'class' => '', 'label' => '' ), $atts, 'wpphoto_icon' )
				: array_merge( array( 'name' => '', 'size' => 24, 'class' => '', 'label' => '' ), (array) $atts );
			return self::get_icon_svg( (string) $a['name'], $a );
		}

		private static function register_single_icon_now( array $entry ) {
			if ( ! self::core_api_available() ) {
				return false;
			}
			$fqn  = isset( $entry['name'] ) ? strtolower( (string) $entry['name'] ) : '';
			$col  = isset( $entry['collection'] ) ? strtolower( (string) $entry['collection'] ) : '';
			$path = self::resolve_entry_path( $entry );
			if ( '' === $fqn || '' === $col || '' === $path || ! is_readable( $path ) ) {
				return false;
			}

			$col_registry = WP_Icon_Collections_Registry::get_instance();
			if ( ! $col_registry->is_registered( $col ) ) {
				$short = ! empty( $entry['set_label'] )
					? (string) $entry['set_label']
					: WPPhoto_Icons_Packs::short_set_label( (string) ( $entry['set'] ?? '' ) );
				wp_register_icon_collection(
					$col,
					array(
						'label'       => $short,
						'description' => __( '开源可商用矢量图标集。', 'wpphoto' ),
						'public'      => true,
					)
				);
			}

			$icon_registry = WP_Icons_Registry::get_instance();
			if ( $icon_registry->is_registered( $fqn ) ) {
				return true;
			}

			$args = array(
				'label'     => ! empty( $entry['label'] ) ? (string) $entry['label'] : $fqn,
				'file_path' => $path,
			);
			if ( ! empty( $entry['keywords'] ) && is_array( $entry['keywords'] ) ) {
				$args['keywords'] = array_values( array_map( 'strval', $entry['keywords'] ) );
			}
			return (bool) wp_register_icon( $fqn, $args );
		}

		private static function resolve_entry_path( array $entry ) {
			$dir = self::cache_dir();
			$rel = isset( $entry['rel_path'] ) ? ltrim( str_replace( '\\', '/', (string) $entry['rel_path'] ), '/' ) : '';
			if ( '' === $dir || '' === $rel || false !== strpos( $rel, '..' ) || '.svg' !== substr( $rel, -4 ) ) {
				return '';
			}
			return $dir . '/' . $rel;
		}

		private static function delete_cached_file( array $entry ) {
			$path = self::resolve_entry_path( $entry );
			if ( '' !== $path && is_file( $path ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
	}
}
