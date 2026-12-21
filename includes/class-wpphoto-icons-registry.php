<?php
/**
 * WordPress 7.2 Core Icons API integration for Motuicons (api.motucloud.com / cdn.motucloud.com).
 *
 * Registers commercial-safe MotuCloud icon collections (`motu-*`) into WordPress Core
 * `WP_Icon_Collections_Registry` and `WP_Icons_Registry` using local `file_path`
 * lazy-loading so `core/icon` blocks and `/wp/v2/icons` REST endpoints work with zero
 * frontend external requests. Normalizes `<line>`, `<polyline>`, `<ellipse>`, and `<g>`
 * elements into WP 7.2 `sanitize_icon_content()` compatible `<path>` primitives.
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
	 * Manages local SVG icon packs, WP 7.2 Core Icons API registration, and shortcode fallback.
	 */
	class WPPhoto_Icons_Registry {

		const OPTION_STATE        = 'wpphoto_icons_library_v1';
		const COLLECTION_PREFIX   = 'motu-';
		const CUSTOM_COLLECTION   = 'motu-custom';
		const MAX_PACKS_FREE      = 2;
		const MAX_PACKS_UNLOCKED  = 6;
		const MAX_ICONS_FREE      = 120;
		const MAX_ICONS_UNLOCKED  = 500;
		const MOTU_ICONS_WEB_URL  = 'https://icons.motucloud.com/?from=wpphoto';
		const MOTU_ICONS_API_BASE = 'https://api.motucloud.com/api';

		/**
		 * Register WordPress hooks (`init` priority 20 after core default collections + shortcode fallback).
		 *
		 * @return void
		 */
		public static function register_hooks() {
			add_action( 'init', array( __CLASS__, 'register_with_wp_core' ), 20 );
			if ( function_exists( 'add_shortcode' ) ) {
				add_shortcode( 'wpphoto_icon', array( __CLASS__, 'render_shortcode' ) );
			}
		}

		/**
		 * Detect whether the current WordPress core provides the Icons API (WP 7.1+/7.2).
		 *
		 * @return bool
		 */
		public static function core_api_available() {
			return function_exists( 'wp_register_icon_collection' )
				&& function_exists( 'wp_register_icon' )
				&& class_exists( 'WP_Icons_Registry', false )
				&& class_exists( 'WP_Icon_Collections_Registry', false );
		}

		/**
		 * Return the curated commercial-safe icon packs available for one-click WP 7.2 registration.
		 *
		 * Every set is SPDX permissive-licensed (MIT / ISC / Apache-2.0) and mirrors
		 * `api.motucloud.com/api/{set}/{icon}.svg`.
		 *
		 * @return array<string, array<string, mixed>>
		 */
		public static function curated_packs() {
			return WPPhoto_Icons_Packs::curated_packs();
		}

		/**
		 * Return current tier pack & icon limits (higher for WPCY or API key holders to keep editor fast).
		 *
		 * @return array{max_packs:int,max_icons:int,unlocked:bool}
		 */
		public static function get_limits() {
			$has_key  = class_exists( 'WPPhoto_Motu_Client', false ) && '' !== WPPhoto_Motu_Client::get_api_key();
			$unlocked = $has_key || ( function_exists( 'wpphoto_is_wpcy_active' ) && wpphoto_is_wpcy_active() );
			return array(
				'max_packs' => $unlocked ? self::MAX_PACKS_UNLOCKED : self::MAX_PACKS_FREE,
				'max_icons' => $unlocked ? self::MAX_ICONS_UNLOCKED : self::MAX_ICONS_FREE,
				'unlocked'  => $unlocked,
			);
		}

		/**
		 * Read persisted enabled packs and installed icons from options.
		 *
		 * @return array{packs:string[],icons:array<string,array<string,mixed>>}
		 */
		public static function get_state() {
			$default = array(
				'packs' => array(),
				'icons' => array(),
			);
			if ( ! function_exists( 'get_option' ) ) {
				return $default;
			}
			$raw = get_option( self::OPTION_STATE, $default );
			if ( ! is_array( $raw ) ) {
				return $default;
			}
			$packs = isset( $raw['packs'] ) && is_array( $raw['packs'] ) ? array_values( array_unique( array_map( 'sanitize_key', $raw['packs'] ) ) ) : array();
			$icons = isset( $raw['icons'] ) && is_array( $raw['icons'] ) ? $raw['icons'] : array();
			return array(
				'packs' => $packs,
				'icons' => $icons,
			);
		}

		/**
		 * Persist icon library state cleanly.
		 *
		 * @param array{packs:string[],icons:array<string,array<string,mixed>>} $state State payload.
		 * @return void
		 */
		public static function save_state( array $state ) {
			if ( function_exists( 'update_option' ) ) {
				update_option( self::OPTION_STATE, $state, false );
			}
		}

		/**
		 * Resolve local cache directory for WP 7.2 lazy-loaded SVG icon files.
		 *
		 * @return string Absolute directory path without trailing slash, or empty string if unavailable.
		 */
		public static function cache_dir() {
			if ( function_exists( 'wp_upload_dir' ) ) {
				$up = wp_upload_dir();
				if ( is_array( $up ) && ! empty( $up['basedir'] ) ) {
					return rtrim( (string) $up['basedir'], '/\\' ) . '/wpphoto-icons';
				}
			}
			return '';
		}

		/**
		 * Normalize SVG markup so it survives WordPress 7.2 `WP_Icons_Registry::sanitize_icon_content()`.
		 *
		 * WP 7.2 allows `<svg>`, `<path>`, `<polygon>`, `<rect>`, `<circle>` and stroke attributes,
		 * while stripping `<line>`, `<polyline>`, `<ellipse>`, and `<g>`. Converting those basic
		 * primitives to `<path>` preserves 100% of stroke icons in the core `core/icon` block.
		 *
		 * @param string $svg Raw SVG markup.
		 * @return string Normalized SVG markup or empty string if invalid.
		 */
		public static function normalize_svg_for_wp_core( $svg ) {
			return WPPhoto_Icons_Packs::normalize_svg_for_wp_core( $svg );
		}

		/**
		 * Sanitize a MotuCloud icon set or icon slug into a WP 7.2 compliant lowercase slug.
		 *
		 * @param string $raw Raw slug.
		 * @return string
		 */
		public static function clean_slug( $raw ) {
			$slug = strtolower( trim( (string) $raw ) );
			$slug = preg_replace( '/[^a-z0-9_-]+/', '-', $slug );
			$slug = trim( (string) $slug, '-_' );
			return strlen( $slug ) > 64 ? substr( $slug, 0, 64 ) : $slug;
		}

		/**
		 * Fetch one SVG icon from `api.motucloud.com/api/{set}/{name}.svg`, normalize it for WP 7.2,
		 * save it to `uploads/wpphoto-icons/{set}/{name}.svg`, and record it in plugin state.
		 *
		 * @param string   $set      Source set slug (e.g. `lucide`, `ri`, `tabler`).
		 * @param string   $name     Icon name within set.
		 * @param string   $label    Human-readable Chinese/English label.
		 * @param string[] $keywords Optional search keywords.
		 * @param string   $svg_raw  Optional pre-fetched SVG markup (skips remote fetch when provided).
		 * @return array<string, mixed>|WP_Error
		 */
		public static function install_icon( $set, $name, $label = '', array $keywords = array(), $svg_raw = '' ) {
			$clean_set  = self::clean_slug( $set );
			$clean_name = self::clean_slug( $name );
			if ( '' === $clean_set || '' === $clean_name ) {
				return new WP_Error( 'wpphoto_invalid_icon', __( '暂时无法识别图标名称，请重新选择图标。', 'wpphoto' ), array( 'status' => 400 ) );
			}

			$state  = self::get_state();
			$limits = self::get_limits();
			$col    = self::collection_slug_for_set( $clean_set );
			$fqn    = $col . '/' . $clean_name;

			if ( ! isset( $state['icons'][ $fqn ] ) && count( $state['icons'] ) >= $limits['max_icons'] ) {
				return new WP_Error(
					'wpphoto_icon_limit',
					sprintf(
						/* translators: %d: maximum locally registered icons. */
						__( '站点已启用 %d 枚图标，达到当前精简上限；可移除闲置图标，或安装文派叶子扩展至 500 枚。', 'wpphoto' ),
						$limits['max_icons']
					),
					array( 'status' => 429 )
				);
			}

			if ( '' === trim( (string) $svg_raw ) ) {
				if ( class_exists( 'WPPhoto_Motu_Client', false ) && WPPhoto_Motu_Client::is_offline_mode() ) {
					return new WP_Error( 'wpphoto_offline_mode', __( '当前站点处于离线模式，暂时无法拉取在线图标。', 'wpphoto' ), array( 'status' => 503 ) );
				}
				if ( ! function_exists( 'wp_remote_get' ) ) {
					return new WP_Error( 'wpphoto_no_http', __( '暂时无法发起图标拉取请求。', 'wpphoto' ), array( 'status' => 500 ) );
				}
				$url  = self::MOTU_ICONS_API_BASE . '/' . rawurlencode( $clean_set ) . '/' . rawurlencode( $clean_name ) . '.svg';
				$resp = wp_remote_get(
					$url,
					array(
						'timeout' => 10,
						'headers' => array(
							'Accept'     => 'image/svg+xml,*/*',
							'User-Agent' => 'WPPhoto/' . ( defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0-alpha' ) . ' (WordPress; +https://wpcy.com/photo)',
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

			$entry = array(
				'name'       => $fqn,
				'set'        => $clean_set,
				'icon'       => $clean_name,
				'collection' => $col,
				'label'      => $clean_label,
				'keywords'   => $clean_kw,
				'rel_path'   => $clean_set . '/' . $clean_name . '.svg',
				'installed'  => gmdate( 'c' ),
			);

			$state['icons'][ $fqn ] = $entry;
			self::save_state( $state );

			// Register immediately in the current request when WP 7.2 API is loaded.
			self::register_single_icon_now( $entry );

			if ( function_exists( 'do_action' ) ) {
				do_action( 'wpphoto_icon_registered', $fqn, $entry );
			}

			return array_merge( $entry, array( 'svg' => $normalized ) );
		}

		/**
		 * Enable or disable a curated pack (installing all icons in the pack locally on enable).
		 *
		 * @param string $pack_slug Pack slug (`lucide`|`ri`|`tabler`|`ph`).
		 * @param bool   $enable    True to install & register, false to remove.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function toggle_pack( $pack_slug, $enable ) {
			$slug  = self::clean_slug( $pack_slug );
			$packs = self::curated_packs();
			if ( ! isset( $packs[ $slug ] ) ) {
				return new WP_Error( 'wpphoto_unknown_pack', __( '未找到对应的精选图标集。', 'wpphoto' ), array( 'status' => 404 ) );
			}

			$state  = self::get_state();
			$limits = self::get_limits();
			$pack   = $packs[ $slug ];

			if ( ! $enable ) {
				$state['packs'] = array_values( array_diff( $state['packs'], array( $slug ) ) );
				$prefix         = $pack['collection'] . '/';
				foreach ( array_keys( $state['icons'] ) as $fqn ) {
					if ( 0 === strpos( $fqn, $prefix ) ) {
						self::delete_cached_file( $state['icons'][ $fqn ] );
						unset( $state['icons'][ $fqn ] );
					}
				}
				self::save_state( $state );
				return array(
					'pack'      => $slug,
					'enabled'   => false,
					'installed' => 0,
					'total'     => count( $state['icons'] ),
				);
			}

			if ( ! in_array( $slug, $state['packs'], true ) && count( $state['packs'] ) >= $limits['max_packs'] ) {
				return new WP_Error(
					'wpphoto_pack_limit',
					sprintf(
						/* translators: %d: max enabled icon packs. */
						__( '当前最多同时启用 %d 套精选图标集，以保持编辑器图标列表轻快；可先停用闲置图标集，或安装文派叶子解锁更多名额。', 'wpphoto' ),
						$limits['max_packs']
					),
					array( 'status' => 429 )
				);
			}

			$installed = 0;
			foreach ( $pack['icons'] as $icon_slug => $meta ) {
				$res = self::install_icon(
					$slug,
					$icon_slug,
					isset( $meta['label'] ) ? (string) $meta['label'] : $icon_slug,
					isset( $meta['keywords'] ) && is_array( $meta['keywords'] ) ? $meta['keywords'] : array()
				);
				if ( ! is_wp_error( $res ) ) {
					$installed++;
				}
			}

			if ( 0 === $installed ) {
				return new WP_Error( 'wpphoto_pack_install_failed', __( '暂时无法下载该图标集，请检查站点网络或稍后重试。', 'wpphoto' ), array( 'status' => 502 ) );
			}

			$state = self::get_state();
			if ( ! in_array( $slug, $state['packs'], true ) ) {
				$state['packs'][] = $slug;
				self::save_state( $state );
			}

			return array(
				'pack'      => $slug,
				'enabled'   => true,
				'installed' => $installed,
				'total'     => count( $state['icons'] ),
			);
		}

		/**
		 * Remove a single registered icon from local cache and state.
		 *
		 * @param string $fqn Namespaced icon name (e.g. `motu-lucide/rocket`).
		 * @return bool
		 */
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

		/**
		 * Register all installed collections and icons with WordPress 7.2 Core Icons API on `init`.
		 *
		 * @return int Number of registered icons.
		 */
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

		/**
		 * Retrieve SVG markup for any registered Motu icon (uses WP 7.2 `wp_get_icon` when available,
		 * falling back cleanly to local cached SVG on WP 6.x).
		 *
		 * @param string               $fqn  Namespaced icon name (`motu-lucide/rocket`).
		 * @param array<string, mixed> $args Optional rendering arguments (`size`, `class`, `label`).
		 * @return string
		 */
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

		/**
		 * Render `[wpphoto_icon name="motu-lucide/rocket" size="24"]` shortcode for WP 6.x & classic themes.
		 *
		 * @param array<string, mixed> $atts Shortcode attributes.
		 * @return string
		 */
		public static function render_shortcode( $atts ) {
			$a = function_exists( 'shortcode_atts' )
				? shortcode_atts( array( 'name' => '', 'size' => 24, 'class' => '', 'label' => '' ), $atts, 'wpphoto_icon' )
				: array_merge( array( 'name' => '', 'size' => 24, 'class' => '', 'label' => '' ), (array) $atts );
			return self::get_icon_svg( (string) $a['name'], $a );
		}

		/**
		 * Map source icon set slug to a namespaced WordPress 7.2 collection slug.
		 *
		 * @param string $set Clean set slug.
		 * @return string
		 */
		public static function collection_slug_for_set( $set ) {
			$packs = self::curated_packs();
			if ( isset( $packs[ $set ]['collection'] ) ) {
				return (string) $packs[ $set ]['collection'];
			}
			return '' !== $set ? self::COLLECTION_PREFIX . $set : self::CUSTOM_COLLECTION;
		}

		/**
		 * Ensure collection exists and register one cached icon entry via `file_path`.
		 *
		 * @param array<string, mixed> $entry Persisted icon entry.
		 * @return bool
		 */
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
				$meta = self::collection_display_meta( $col, isset( $entry['set'] ) ? (string) $entry['set'] : '' );
				wp_register_icon_collection(
					$col,
					array(
						'label'       => $meta['label'],
						'description' => $meta['description'],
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

		/**
		 * Resolve label and description for a `motu-*` icon collection.
		 *
		 * @param string $col Collection slug.
		 * @param string $set Source set slug.
		 * @return array{label:string,description:string}
		 */
		private static function collection_display_meta( $col, $set ) {
			foreach ( self::curated_packs() as $pack ) {
				if ( $pack['collection'] === $col ) {
					return array(
						'label'       => __( '墨图 · ', 'wpphoto' ) . $pack['label'],
						'description' => (string) $pack['description'],
					);
				}
			}
			return array(
				'label'       => __( '墨图图标 · ', 'wpphoto' ) . strtoupper( '' !== $set ? $set : 'CUSTOM' ),
				'description' => __( '通过文派图库按需加入的开源可商用矢量图标。', 'wpphoto' ),
			);
		}

		/**
		 * Resolve safe absolute path for a cached SVG icon entry.
		 *
		 * @param array<string, mixed> $entry Persisted icon entry.
		 * @return string
		 */
		private static function resolve_entry_path( array $entry ) {
			$dir = self::cache_dir();
			$rel = isset( $entry['rel_path'] ) ? ltrim( str_replace( '\\', '/', (string) $entry['rel_path'] ), '/' ) : '';
			if ( '' === $dir || '' === $rel || false !== strpos( $rel, '..' ) || '.svg' !== substr( $rel, -4 ) ) {
				return '';
			}
			return $dir . '/' . $rel;
		}

		/**
		 * Remove a cached SVG file safely if it exists.
		 *
		 * @param array<string, mixed> $entry Persisted icon entry.
		 * @return void
		 */
		private static function delete_cached_file( array $entry ) {
			$path = self::resolve_entry_path( $entry );
			if ( '' !== $path && is_file( $path ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
	}
}
