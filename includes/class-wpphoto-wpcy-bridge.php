<?php
/**
 * WenPai ecosystem suite integration (`wenpai_plugin_display`, `wenpai_site_diagnostics`,
 * `wpcy_service_status`, `wenpai_site_binding`, WPSSS synergy) and contextual admin
 * shortcuts (`shortcut_general`, `shortcut_media_bar`, `shortcut_media_row`, `shortcut_admin_bar`).
 *
 * @package WPPhoto
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

require_once __DIR__ . '/class-wpphoto-admin-shortcuts.php';

if ( ! class_exists( 'WPPhoto_WPCY_Bridge', false ) ) {

	/**
	 * Ecosystem integration bridge & contextual shortcuts for WPPhoto.
	 */
	class WPPhoto_WPCY_Bridge {

		const MOTUCLOUD_BASE   = 'https://motucloud.com';
		const DEFAULT_HOMEPAGE = 'https://wpcy.com/photo';
		const DEFAULT_DOCS     = 'https://wpcy.com/document';
		const DEFAULT_FEEDBACK = 'https://meta.cyberforums.com/c/wenpai/2';

		/**
		 * Register ecosystem filter and admin shortcut hooks.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			if ( class_exists( 'WPPhoto_Telemetry', false ) ) {
				WPPhoto_Telemetry::init();
				WPPhoto_Telemetry::register_suite();
			}

			// Priority-99 white-label link stripping when `hide_links` is active.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite display contract.
			add_filter( 'wenpai_plugin_display', array( __CLASS__, 'filter_whitelabel_links' ), 99, 2 );

			// D-54 unified site diagnostics bus (consumed by WP-China-Yes `#wenpai-diagnostics`).
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite diagnostics contract.
			add_filter( 'wenpai_site_diagnostics', array( __CLASS__, 'filter_site_diagnostics' ), 20, 1 );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Compatible alias for suite diagnostics collectors.
			add_filter( 'wenpai_admin_ui_site_diagnostics', array( __CLASS__, 'filter_site_diagnostics' ), 20, 1 );

			// Shared WenPai suite service status contract (consumed by WP-China-Yes 4.0 Services tab).
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite service status contract.
			add_filter( 'wpcy_service_status', array( __CLASS__, 'filter_wpcy_service_status' ), 20, 2 );

			// Shared WenPai suite quota card contract (consumed by WP-China-Yes 4.0 Overview).
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite quota summary contract.
			add_filter( 'wpcy_quota_items', array( __CLASS__, 'filter_wpcy_quota_items' ), 10, 2 );
		}

		/**
		 * Strip default official links when `hide_links` white-label mode is enabled without custom URLs.
		 *
		 * @param mixed  $display Display metadata array.
		 * @param string $slug    Target plugin slug.
		 * @return mixed
		 */
		public static function filter_whitelabel_links( $display, $slug = '' ) {
			if ( 'wpphoto' !== (string) $slug || ! is_array( $display ) ) {
				return $display;
			}
			$hide_links = ! empty( $display['hide_links'] )
				|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );
			if ( ! $hide_links ) {
				return $display;
			}
			if ( isset( $display['docs_url'] ) && in_array( rtrim( trim( (string) $display['docs_url'] ), '/' ), array( self::DEFAULT_DOCS, self::DEFAULT_HOMEPAGE ), true ) ) {
				$display['docs_url'] = '';
			}
			if ( isset( $display['homepage_url'] ) && self::DEFAULT_HOMEPAGE === rtrim( trim( (string) $display['homepage_url'] ), '/' ) ) {
				$display['homepage_url'] = '';
			}
			if ( isset( $display['help_url'] ) && self::DEFAULT_HOMEPAGE === rtrim( trim( (string) $display['help_url'] ), '/' ) ) {
				$display['help_url'] = '';
			}
			if ( isset( $display['feedback_url'] ) && ( false !== stripos( (string) $display['feedback_url'], 'cyberforums.com' ) || false !== stripos( (string) $display['feedback_url'], 'wpcy.com' ) ) ) {
				$display['feedback_url'] = '';
			}
			return $display;
		}

		/**
		 * Resolve white-label-aware plugin display metadata via `wenpai_plugin_display`.
		 *
		 * Consumes `brand`, `plugin_name`, `docs_url`, `feedback_url`, `homepage_url`,
		 * `hide_links`, and `whitelabel` (D-53 & ecosystem-contracts.md Bus 1).
		 *
		 * @return array{brand:string,plugin_name:string,homepage_url:string,help_url:string,docs_url:string,feedback_url:string,hide_links:bool,whitelabel:bool}
		 */
		public static function display_meta() {
			$version      = defined( 'WPPHOTO_VERSION' ) ? (string) WPPHOTO_VERSION : '0.3.0';
			$feedback_url = self::DEFAULT_FEEDBACK;
			if ( class_exists( 'Wenpai_Admin_Shell', false ) && method_exists( 'Wenpai_Admin_Shell', 'feedback_url' ) ) {
				$built = Wenpai_Admin_Shell::feedback_url(
					array(
						'category_id'    => 2,
						'tags'           => array( 'wpphoto' ),
						'plugin_name'    => 'WPPhoto',
						'plugin_version' => $version,
						'slug'           => 'wpphoto',
					)
				);
				if ( is_string( $built ) && '' !== $built ) {
					$feedback_url = $built;
				}
			}

			$defaults = array(
				'brand'        => __( '文派图库', 'wpphoto' ),
				'plugin_name'  => 'WPPhoto',
				'homepage_url' => self::DEFAULT_HOMEPAGE,
				'help_url'     => self::DEFAULT_HOMEPAGE,
				'docs_url'     => self::DEFAULT_DOCS,
				'feedback_url' => $feedback_url,
				'hide_links'   => false,
				'whitelabel'   => false,
			);

			$filtered = function_exists( 'apply_filters' )
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite display contract.
				? apply_filters( 'wenpai_plugin_display', $defaults, 'wpphoto' )
				: $defaults;

			if ( ! is_array( $filtered ) ) {
				$filtered = $defaults;
			}
			$merged = array_merge( $defaults, $filtered );

			$hide_links = ! empty( $merged['hide_links'] )
				|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );
			$whitelabel = ! empty( $merged['whitelabel'] ) || $hide_links;

			$brand       = is_scalar( $merged['brand'] ) && '' !== trim( (string) $merged['brand'] ) ? trim( (string) $merged['brand'] ) : $defaults['brand'];
			$plugin_name = is_scalar( $merged['plugin_name'] ) && '' !== trim( (string) $merged['plugin_name'] ) ? trim( (string) $merged['plugin_name'] ) : $defaults['plugin_name'];

			$raw_home     = isset( $filtered['homepage_url'] ) && is_scalar( $filtered['homepage_url'] ) && '' !== trim( (string) $filtered['homepage_url'] )
				? trim( (string) $filtered['homepage_url'] )
				: ( isset( $filtered['help_url'] ) && is_scalar( $filtered['help_url'] ) ? trim( (string) $filtered['help_url'] ) : $defaults['homepage_url'] );
			$docs_url     = is_scalar( $merged['docs_url'] ) ? trim( (string) $merged['docs_url'] ) : '';
			$feedback_out = is_scalar( $merged['feedback_url'] ) ? trim( (string) $merged['feedback_url'] ) : '';
			$homepage_url = $raw_home;

			if ( $hide_links ) {
				if ( in_array( rtrim( $docs_url, '/' ), array( self::DEFAULT_DOCS, self::DEFAULT_HOMEPAGE ), true ) ) {
					$docs_url = '';
				}
				if ( $feedback_out === $defaults['feedback_url'] || false !== stripos( $feedback_out, 'cyberforums.com' ) || false !== stripos( $feedback_out, 'wpcy.com' ) ) {
					$feedback_out = '';
				}
				if ( rtrim( $homepage_url, '/' ) === self::DEFAULT_HOMEPAGE ) {
					$homepage_url = '';
				}
			}

			return array(
				'brand'        => $brand,
				'plugin_name'  => $plugin_name,
				'homepage_url' => $homepage_url,
				'help_url'     => $homepage_url,
				'docs_url'     => $docs_url,
				'feedback_url' => $feedback_out,
				'hide_links'   => $hide_links,
				'whitelabel'   => $whitelabel,
			);
		}

		/**
		 * Build a zero-HTTP, jargon-free runtime summary for D-54 diagnostics and WPCY service status.
		 *
		 * @return array{summary:string,pill:string,state:string}
		 */
		public static function live_status_snapshot() {
			$has_site_icon = function_exists( 'get_option' ) && (int) get_option( 'site_icon', 0 ) > 0;
			$gallery_cfg   = WPPhoto_Motu_Client::get_settings();
			$offline       = WPPhoto_Motu_Client::is_offline_mode();
			$wpsss_on      = wpphoto_is_wpsss_active();

			$variant_map   = array(
				'preview_1920' => __( '1920px 高清', 'wpphoto' ),
				'preview_1280' => __( '1280px 标清', 'wpphoto' ),
				'original'     => __( '原始大图', 'wpphoto' ),
			);
			$variant_label = isset( $variant_map[ $gallery_cfg['default_variant'] ] )
				? $variant_map[ $gallery_cfg['default_variant'] ]
				: __( '1920px 高清', 'wpphoto' );

			$parts   = array();
			$parts[] = $has_site_icon ? __( '站点图标已设置', 'wpphoto' ) : __( '站点图标未设置', 'wpphoto' );
			$parts[] = sprintf(
				/* translators: %s: default image import size label. */
				__( '默认导入 %s', 'wpphoto' ),
				$variant_label
			);
			$parts[] = ! empty( $gallery_cfg['cybercdn_reveal'] ) ? __( '大图渐进加载已开启', 'wpphoto' ) : __( '大图渐进加载未开启', 'wpphoto' );
			if ( $offline ) {
				$parts[] = __( '离线模式', 'wpphoto' );
			} elseif ( $wpsss_on ) {
				$parts[] = __( '文派智储已协同', 'wpphoto' );
			}

			return array(
				'summary' => implode( ' · ', $parts ),
				'pill'    => __( '已接管', 'wpphoto' ),
				'state'   => 'ok',
			);
		}

		/**
		 * Contribute WPPhoto diagnostics entry to `wenpai_site_diagnostics` (D-54).
		 *
		 * @param mixed $entries Existing diagnostic entries.
		 * @return array<int|string, mixed>
		 */
		public static function filter_site_diagnostics( $entries ) {
			if ( ! is_array( $entries ) ) {
				$entries = array();
			}

			$snap    = self::live_status_snapshot();
			$version = defined( 'WPPHOTO_VERSION' ) ? (string) WPPHOTO_VERSION : '0.3.0';

			$prior              = isset( $entries['wpphoto'] ) && is_array( $entries['wpphoto'] ) ? $entries['wpphoto'] : array();
			$entries['wpphoto'] = array_merge(
				$prior,
				array(
					'slug'        => 'wpphoto',
					'label'       => __( '文派图库', 'wpphoto' ),
					'plugin_name' => 'WPPhoto',
					'version'     => $version,
					'summary'     => $snap['summary'],
				)
			);

			return $entries;
		}

		/**
		 * Populate `$status['motucloud']` (and `$status['wpphoto']`) for WPCY 4.0 Services catalog.
		 *
		 * Follows `copy.md` Eco Takeover Contract: pill `已接管` + button `打开设置` linking directly
		 * to WPPhoto's own canonical admin screen via `Wenpai_Admin_Menu::plugin_url()`.
		 *
		 * @param array<string, mixed> $status   Existing service status map.
		 * @param array<string, mixed> $settings WPCY settings snapshot (unused).
		 * @return array<string, mixed>
		 */
		public static function filter_wpcy_service_status( $status, $settings = array() ) {
			unset( $settings );
			if ( ! is_array( $status ) ) {
				$status = array();
			}

			$snap       = self::live_status_snapshot();
			$action_url = class_exists( 'WPPhoto_Admin', false )
				? WPPhoto_Admin::tab_url( 'settings' )
				: ( class_exists( 'Wenpai_Admin_Menu', false )
					? Wenpai_Admin_Menu::plugin_url( 'wpphoto' )
					: admin_url( 'upload.php?page=wpphoto' ) );

			$payload = array(
				'summary'      => $snap['summary'],
				'pill'         => $snap['pill'],
				'state'        => $snap['state'],
				'action_label' => __( '打开设置', 'wpphoto' ),
				'action_url'   => $action_url,
			);

			$status['motucloud'] = $payload;
			$status['wpphoto']   = $payload;

			return $status;
		}

		/**
		 * Report WPPhoto daily HD import quota to WPCY 4.0 Overview (`wpcy_quota_items`).
		 *
		 * @param mixed $items   Existing quota rows.
		 * @param mixed $context Optional WPCY overview context.
		 * @return array<int, array<string, mixed>>
		 */
		public static function filter_wpcy_quota_items( $items, $context = array() ) {
			unset( $context );
			if ( ! is_array( $items ) ) {
				$items = array();
			}
			$quota = WPPhoto_Motu_Client::get_quota_snapshot();
			$items[] = array(
				'slug'  => 'wpphoto',
				'label' => __( '文派图库每日高清导入', 'wpphoto' ),
				'value' => sprintf( '%d / %d', (int) $quota['daily_remaining'], (int) $quota['daily_cap'] ),
				'tone'  => (int) $quota['daily_remaining'] > 0 ? 'ok' : 'warn',
				'url'   => class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::tab_url( 'gallery' ) : '',
			);
			return $items;
		}

		/**
		 * Build clean privacy-preserving MotuCloud free web tool URL (`?from=wpphoto`).
		 *
		 * @param string $tool Tool slug (`tuya`|`webp`|`mark`|`resize`|`svg`|`favicon`).
		 * @return string
		 */
		/**
		 * Wrap official external URLs via `Wenpai_Admin_UI::outbound_url()` with white-label suppression.
		 *
		 * @param string                    $url     Target official URL.
		 * @param string                    $slot    Attribution slot.
		 * @param array<string, mixed>|null $display Optional pre-resolved display metadata.
		 * @return string
		 */
		public static function outbound_url( $url, $slot = 'tools', $display = null ) {
			$meta = is_array( $display ) ? $display : self::display_meta();
			if ( ! empty( $meta['hide_links'] ) || ! empty( $meta['whitelabel'] ) ) {
				return '';
			}
			if ( class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'outbound_url' ) ) {
				return (string) Wenpai_Admin_UI::outbound_url( $url, 'wpphoto', $slot, $meta );
			}
			return (string) $url;
		}

		public static function motucloud_tool_url( $tool ) {
			$allowed = array( 'tuya', 'webp', 'mark', 'resize', 'svg', 'favicon' );
			$slug    = in_array( $tool, $allowed, true ) ? $tool : 'favicon';
			return self::outbound_url( self::MOTUCLOUD_BASE . '/' . $slug . '/?from=wpphoto', 'tool_' . $slug );
		}

		/**
		 * Return structured 3-state WPSSS (文派智储) synergy status using real `wpsss_is_available()` & options.
		 *
		 * @return array{state:string,active:bool,ready:bool,driver_label:string,keep_local:bool,label:string,settings_url:string,offload_url:string,install_url:string}
		 */
		public static function wpsss_status() {
			$active       = wpphoto_is_wpsss_active();
			$ready        = wpphoto_is_wpsss_ready();
			$driver_label = __( '对象存储', 'wpphoto' );
			$keep_local   = true;

			if ( $active && class_exists( 'Wpsss_Options', false ) && method_exists( 'Wpsss_Options', 'get' ) ) {
				$opts         = Wpsss_Options::get();
				$driver_id    = isset( $opts['driver'] ) ? (string) $opts['driver'] : '';
				$keep_local   = ! array_key_exists( 'keep_local', $opts ) || '1' === (string) $opts['keep_local'];
				$driver_names = method_exists( 'Wpsss_Options', 'driver_ids' ) ? Wpsss_Options::driver_ids() : array();
				if ( '' !== $driver_id && isset( $driver_names[ $driver_id ] ) ) {
					$driver_label = (string) $driver_names[ $driver_id ];
				}
			}

			$settings_url = '';
			$offload_url  = '';
			if ( $active ) {
				if ( class_exists( 'Wenpai_Admin_Menu', false ) ) {
					$settings_url = (string) Wenpai_Admin_Menu::plugin_url( 'wpsss', array( 'tab' => 'settings' ) );
					$offload_url  = (string) Wenpai_Admin_Menu::plugin_url( 'wpsss', array( 'tab' => 'library' ) );
				} elseif ( function_exists( 'admin_url' ) ) {
					$settings_url = (string) admin_url( 'options-general.php?page=wpsss&tab=settings' );
					$offload_url  = (string) admin_url( 'options-general.php?page=wpsss&tab=library' );
				}
			}

			$state = 'uninstalled';
			$label = __( '未安装文派智储', 'wpphoto' );
			if ( $ready ) {
				$state = 'connected';
				$label = sprintf(
					/* translators: %s: WPSSS storage driver display name. */
					__( '已连接 %s，新导入图片自动同步至云存储', 'wpphoto' ),
					$driver_label
				);
			} elseif ( $active ) {
				$state = 'unconfigured';
				$label = __( '文派智储已启用，完成存储桶配置后即可自动同步', 'wpphoto' );
			}

			return array(
				'state'        => $state,
				'active'       => $active,
				'ready'        => $ready,
				'driver_label' => $driver_label,
				'keep_local'   => $keep_local,
				'label'        => $label,
				'settings_url' => $settings_url,
				'offload_url'  => $offload_url,
				'install_url'  => 'https://wpcy.com/wpsss',
			);
		}

		/**
		 * Inspect real WPSSS offload metadata for a local media attachment.
		 *
		 * @param int $attachment_id Attachment ID.
		 * @return array{offloaded:bool,key:string}
		 */
		public static function attachment_wpsss_state( $attachment_id ) {
			$att_id = (int) $attachment_id;
			if ( $att_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
				return array( 'offloaded' => false, 'key' => '' );
			}
			$key       = (string) get_post_meta( $att_id, '_wpsss_key', true );
			$offloaded = '1' === (string) get_post_meta( $att_id, '_wpsss_offloaded', true ) || '' !== $key;
			return array(
				'offloaded' => $offloaded,
				'key'       => $key,
			);
		}

		/**
		 * Resolve site brand accent color from shared `wenpai_brand_kit` or Bisheng settings.
		 *
		 * @return string `#RRGGBB` hex color.
		 */
		public static function brand_accent_color() {
			$color = '';
			if ( function_exists( 'apply_filters' ) ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite brand kit filter.
				$kit = apply_filters( 'wenpai_brand_kit', array() );
				if ( is_array( $kit ) && ! empty( $kit['color'] ) && is_string( $kit['color'] ) ) {
					$color = trim( $kit['color'] );
				}
			}
			if ( '' === $color && function_exists( 'get_option' ) ) {
				$bs = get_option( 'bisheng_settings', array() );
				if ( is_array( $bs ) && ! empty( $bs['brand_color'] ) && is_string( $bs['brand_color'] ) ) {
					$color = trim( $bs['brand_color'] );
				}
			}
			return preg_match( '/^#[0-9A-Fa-f]{6}$/', $color ) ? strtoupper( $color ) : '#3858E9';
		}

		/**
		 * Proxy shortcut callbacks to `WPPhoto_Admin_Shortcuts` for backwards compatibility.
		 *
		 * @return void
		 */
		public static function render_general_site_icon_shortcut() {
			WPPhoto_Admin_Shortcuts::render_general_site_icon_shortcut();
		}

		/**
		 * Proxy media pre-upload bar callback to `WPPhoto_Admin_Shortcuts`.
		 *
		 * @return void
		 */
		public static function render_media_preupload_bar() {
			WPPhoto_Admin_Shortcuts::render_media_preupload_bar();
		}

		/**
		 * Proxy media row actions filter to `WPPhoto_Admin_Shortcuts`.
		 *
		 * @param array<string, string> $actions Existing row actions.
		 * @param WP_Post|object        $post    Attachment post object.
		 * @return array<string, string>
		 */
		public static function filter_media_row_actions( $actions, $post ) {
			return WPPhoto_Admin_Shortcuts::filter_media_row_actions( $actions, $post );
		}

		/**
		 * Proxy admin bar menu registration to `WPPhoto_Admin_Shortcuts`.
		 *
		 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
		 * @return void
		 */
		public static function register_admin_bar_menu( $wp_admin_bar ) {
			WPPhoto_Admin_Shortcuts::register_admin_bar_menu( $wp_admin_bar );
		}
	}
}
