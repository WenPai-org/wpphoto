<?php
/**
 * WPPhoto public PHP interop API (per PLUGIN-INTEROP.md).
 *
 * Stable cross-plugin contract for WPCY 4.0, WPSSS, and ecosystem plugins.
 * Safe to load in standalone CLI smoke tests without WordPress bootstrapped.
 *
 * @package WPPhoto
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( defined( 'WPPHOTO_TESTING' ) ) {
	if ( ! function_exists( '__' ) ) {
		/**
		 * Standalone CLI translation fallback shim for smoke tests.
		 *
		 * @param string $text   Source string.
		 * @param string $domain Text domain.
		 * @return string
		 */
		function __( $text, $domain = 'default' ) {
			unset( $domain );
			return (string) $text;
		}
	}
	if ( ! function_exists( 'esc_html__' ) ) {
		/**
		 * Standalone CLI escaped HTML translation shim for smoke tests.
		 *
		 * @param string $text   Source string.
		 * @param string $domain Text domain.
		 * @return string
		 */
		function esc_html__( $text, $domain = 'default' ) {
			unset( $domain );
			return function_exists( 'esc_html' ) ? esc_html( (string) $text ) : htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
		}
	}
	if ( ! function_exists( 'esc_attr__' ) ) {
		/**
		 * Standalone CLI escaped attribute translation shim for smoke tests.
		 *
		 * @param string $text   Source string.
		 * @param string $domain Text domain.
		 * @return string
		 */
		function esc_attr__( $text, $domain = 'default' ) {
			unset( $domain );
			return function_exists( 'esc_attr' ) ? esc_attr( (string) $text ) : htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
		}
	}
}

if ( ! function_exists( 'wpphoto_is_available' ) ) {
	/**
	 * Report whether WPPhoto core plugin is loaded and available.
	 *
	 * @return bool
	 */
	function wpphoto_is_available() {
		$available = true;
		if ( function_exists( 'apply_filters' ) ) {
			$available = (bool) apply_filters( 'wpphoto_is_available', $available );
		}
		return $available;
	}
}

if ( ! function_exists( 'wpphoto_is_wpcy_active' ) ) {
	/**
	 * Detect whether WP-China-Yes (WPCY 4.0+) is active on this site.
	 *
	 * @return bool
	 */
	function wpphoto_is_wpcy_active() {
		$active = defined( 'WPCY_VERSION' )
			|| defined( 'CHINA_YES_VERSION' )
			|| class_exists( '\\WenPai\\ChinaYes\\Plugin', false )
			|| class_exists( '\\WenPai\\ChinaYes\\Core\\Plugin', false );

		if ( function_exists( 'apply_filters' ) ) {
			$active = (bool) apply_filters( 'wenpai_is_wp-china-yes_active', $active ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented S2 unlock gate hook.
			$active = (bool) apply_filters( 'wenpai_is_wp_china_yes_active', $active ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented S2 unlock gate hook alias.
			$active = (bool) apply_filters( 'wpphoto_is_wpcy_active', $active );
		}
		return $active;
	}
}

if ( ! function_exists( 'wpphoto_is_toolbox_active' ) ) {
	/**
	 * Detect whether WPCY companion synergy is active for toolbox reporting.
	 *
	 * @return bool
	 */
	function wpphoto_is_toolbox_active() {
		$active = wpphoto_is_wpcy_active();
		if ( function_exists( 'apply_filters' ) ) {
			$active = (bool) apply_filters( 'wpphoto_is_toolbox_active', $active );
		}
		return $active;
	}
}

if ( ! function_exists( 'wpphoto_host_supports_webp' ) ) {
	/**
	 * Detect whether the current PHP host supports generating WebP thumbnails.
	 *
	 * @return bool
	 */
	function wpphoto_host_supports_webp() {
		$supported = false;

		if ( function_exists( 'wp_image_editor_supports' ) ) {
			$supported = (bool) wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
		} else {
			if ( function_exists( 'gd_info' ) ) {
				$info = gd_info();
				if ( is_array( $info ) && ! empty( $info['WebP Support'] ) ) {
					$supported = true;
				}
			}
			if ( ! $supported && class_exists( 'Imagick', false ) && method_exists( 'Imagick', 'queryFormats' ) ) {
				$formats = Imagick::queryFormats( 'WEBP' );
				if ( is_array( $formats ) && ! empty( $formats ) ) {
					$supported = true;
				}
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$supported = (bool) apply_filters( 'wpphoto_host_supports_webp', $supported );
		}
		return $supported;
	}
}

if ( ! function_exists( 'wpphoto_is_wpsss_active' ) ) {
	/**
	 * Detect whether WPSSS (文派智储) is installed and active for storage synergy.
	 *
	 * @return bool
	 */
	function wpphoto_is_wpsss_active() {
		$active = defined( 'WPSSS_VERSION' )
			|| function_exists( 'wpsss_is_available' )
			|| class_exists( 'Wpsss_Plugin', false )
			|| class_exists( 'WPSSS_Ops', false )
			|| class_exists( '\\WPSSS\\Plugin', false );

		if ( function_exists( 'apply_filters' ) ) {
			$active = (bool) apply_filters( 'wpphoto_is_wpsss_active', $active );
		}
		return $active;
	}
}

if ( ! function_exists( 'wpphoto_is_wpsss_ready' ) ) {
	/**
	 * Detect whether WPSSS (文派智储) is both active and fully configured with a bucket.
	 *
	 * @return bool
	 */
	function wpphoto_is_wpsss_ready() {
		$ready = function_exists( 'wpsss_is_available' ) && (bool) wpsss_is_available();
		if ( function_exists( 'apply_filters' ) ) {
			$ready = (bool) apply_filters( 'wpphoto_is_wpsss_ready', $ready );
		}
		return $ready;
	}
}

if ( ! function_exists( 'wpphoto_is_bisheng_active' ) ) {
	/**
	 * Detect whether Bisheng Editor (笔笙编辑器) is active on this site.
	 *
	 * @return bool
	 */
	function wpphoto_is_bisheng_active() {
		$active = defined( 'BISHENG_VERSION' )
			|| defined( 'BISHENG_HTML_VERSION' )
			|| class_exists( 'Bisheng_Plugin', false )
			|| class_exists( 'Bisheng_Settings', false );
		if ( function_exists( 'apply_filters' ) ) {
			$active = (bool) apply_filters( 'wpphoto_is_bisheng_active', $active );
		}
		return $active;
	}
}

if ( ! function_exists( 'wpphoto_is_wpmind_installed' ) ) {
	/**
	 * Detect whether WPMind (文派心思) plugin is active on this site (even if no model is configured yet).
	 *
	 * @since 0.4.0-alpha
	 * @return bool
	 */
	function wpphoto_is_wpmind_installed() {
		$installed = defined( 'WPMIND_VERSION' )
			|| function_exists( 'wpmind_is_available' )
			|| class_exists( '\\WPMind\\API\\PublicAPI', false );
		if ( function_exists( 'apply_filters' ) ) {
			$installed = (bool) apply_filters( 'wpphoto_is_wpmind_installed', $installed );
		}
		return $installed;
	}
}

if ( ! function_exists( 'wpphoto_is_wpmind_active' ) ) {
	/**
	 * Detect whether WPMind (文派心思) is active and has at least one ready AI provider.
	 *
	 * Strict soft dependency: WPPhoto never declares `Requires Plugins: wpmind`.
	 *
	 * @since 0.4.0-alpha
	 * @return bool
	 */
	function wpphoto_is_wpmind_active() {
		$active = function_exists( 'wpmind_is_available' ) && (bool) wpmind_is_available();
		if ( function_exists( 'apply_filters' ) ) {
			$active = (bool) apply_filters( 'wenpai_is_wpmind_active', $active ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented S2 unlock gate hook.
			$active = (bool) apply_filters( 'wpphoto_is_wpmind_active', $active );
		}
		return $active;
	}
}

if ( ! function_exists( 'wpphoto_has_pro' ) ) {
	/**
	 * Reserved Pro entitlement hook (PRD §6; license-server v2 integration slot).
	 *
	 * @return bool
	 */
	function wpphoto_has_pro() {
		$has_pro = false;
		if ( function_exists( 'apply_filters' ) ) {
			$has_pro = (bool) apply_filters( 'wpphoto_has_pro', $has_pro );
		}
		return $has_pro;
	}
}

if ( ! function_exists( 'wpphoto_supports' ) ) {
	/**
	 * Check whether WPPhoto supports a named feature capability.
	 *
	 * @param string $feature Feature identifier.
	 * @return bool
	 */
	function wpphoto_supports( $feature ) {
		$feature = is_string( $feature ) ? strtolower( trim( $feature ) ) : '';
		if ( '' === $feature ) {
			return false;
		}

		switch ( $feature ) {
			case 'site_icon':
			case 'favicon_studio':
			case 'svg_sanitize':
			case 'motuicons':
			case 'motuphotos_search':
			case 'motuphotos_import':
			case 'motuphotos_embed_picker':
			case 'motuphotos_1920_preview':
			case 'cybercdn_reveal':
			case 'wpcy_bridge':
			case 'wpsss_synergy':
			case 'local_batch_workbench':
			case 'bisheng_urn_localize':
				$supported = true;
				break;

			case 'wp_core_icons_api':
				$supported = class_exists( 'WPPhoto_Icons_Registry', false ) && WPPhoto_Icons_Registry::core_api_available();
				break;

			case 'offline_toolbox':
			case 'site_media_audit':
				$supported = wpphoto_is_toolbox_active();
				break;

			case 'wpmind_intelligence':
				$supported = wpphoto_is_wpmind_active();
				break;

			case 'webp_host':
				$supported = wpphoto_host_supports_webp();
				break;

			default:
				$supported = false;
				break;
		}

		if ( function_exists( 'apply_filters' ) ) {
			$supported = (bool) apply_filters( 'wpphoto_supports', $supported, $feature );
		}
		return $supported;
	}
}

if ( ! function_exists( 'wpphoto_import_from_motu' ) ) {
	/**
	 * Public interop helper to sideload one MotuCloud Photo into the local Media Library.
	 *
	 * @param string               $slug Photo slug on photos.motucloud.com.
	 * @param array<string, mixed> $args Optional import parameters.
	 * @return array<string, mixed>|WP_Error
	 */
	function wpphoto_import_from_motu( $slug, $args = array() ) {
		if ( ! class_exists( 'WPPhoto_Media_Importer', false ) ) {
			return new WP_Error(
				'wpphoto_importer_unavailable',
				__( '暂时无法加载媒体入库模块，请刷新页面后重试。', 'wpphoto' ),
				array( 'status' => 500 )
			);
		}
		return WPPhoto_Media_Importer::import_by_slug( $slug, $args );
	}
}

if ( ! function_exists( 'wpphoto_wrap_cybercdn_reveal' ) ) {
	/**
	 * Public theme/block helper to wrap a large `<img>` in progressive reveal markup.
	 *
	 * @since 0.3.0-alpha
	 * @param string               $img_html Raw HTML `<img>` element.
	 * @param array<string, mixed> $args     Optional parameters (`thumb_url`, `width`, `height`, `light_surface`, `bg_color`).
	 * @return string
	 */
	function wpphoto_wrap_cybercdn_reveal( $img_html, $args = array() ) {
		if ( ! class_exists( 'WPPhoto_CyberCDN_Reveal', false ) ) {
			return (string) $img_html;
		}
		WPPhoto_CyberCDN_Reveal::enqueue_assets();
		return WPPhoto_CyberCDN_Reveal::wrap_image_html( $img_html, $args );
	}
}

if ( ! function_exists( 'wpphoto_get_icon' ) ) {
	/**
	 * Public helper to retrieve SVG markup for a Motu icon registered in WordPress 7.2 Icons API
	 * (or local cache fallback on WP 6.x).
	 *
	 * @param string               $name Namespaced icon name (e.g. `motu-lucide/rocket`).
	 * @param array<string, mixed> $args Optional rendering arguments (`size`, `class`, `label`).
	 * @return string
	 */
	function wpphoto_get_icon( $name, $args = array() ) {
		if ( ! class_exists( 'WPPhoto_Icons_Registry', false ) ) {
			return '';
		}
		return WPPhoto_Icons_Registry::get_icon_svg( (string) $name, is_array( $args ) ? $args : array() );
	}
}

if ( ! function_exists( 'wpphoto_resolve_motu_urn' ) ) {
	/**
	 * Public interop helper for Bisheng Editor and companion themes to localize
	 * `urn:wenpai:motu:<slug>` or `urn:wenpai:motuicons:<set>/<icon>` into local
	 * Media Library attachments / WP 7.2 registered icons.
	 *
	 * @param string               $urn  Ecosystem URN string.
	 * @param array<string, mixed> $args Optional import parameters.
	 * @return array<string, mixed>|WP_Error
	 */
	function wpphoto_resolve_motu_urn( $urn, $args = array() ) {
		$raw = trim( (string) $urn );
		if ( preg_match( '/^urn:wenpai:motuicons:([a-z0-9_-]+)\/([a-z0-9_-]+)$/i', $raw, $m ) ) {
			if ( ! class_exists( 'WPPhoto_Icons_Registry', false ) ) {
				return new WP_Error( 'wpphoto_icons_unavailable', __( '图标库模块未就绪。', 'wpphoto' ), array( 'status' => 500 ) );
			}
			return WPPhoto_Icons_Registry::install_icon( $m[1], $m[2] );
		}
		if ( preg_match( '/^urn:wenpai:motu:(?:photo\/)?([a-z0-9-]+)(?:\.[a-z0-9]+)?$/i', $raw, $m ) ) {
			return wpphoto_import_from_motu( $m[1], is_array( $args ) ? $args : array() );
		}
		return new WP_Error( 'wpphoto_invalid_urn', __( '暂不支持该生态资源标识格式。', 'wpphoto' ), array( 'status' => 400 ) );
	}
}
