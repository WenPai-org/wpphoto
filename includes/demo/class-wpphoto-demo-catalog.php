<?php
/**
 * Deterministic zero-PII, zero-key fixture catalog for WPPhoto Demo Pack (DEMO-STD-2026-21).
 *
 * @package WPPhoto
 * @since   0.3.1
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Demo_Catalog', false ) ) {

	/**
	 * Holds tracked option lists and deterministic Chinese-station demo states (zero real API keys).
	 */
	final class WPPhoto_Demo_Catalog {

		/**
		 * Site options tracked in pre-demo backup snapshot.
		 *
		 * @return string[]
		 */
		public static function tracked_site_options(): array {
			return array(
				'wpphoto_settings',
				'wpphoto_gallery_settings',
				'wpphoto_motu_api_key',
				'wpphoto_daily_quota_v1',
				'wpphoto_icon_daily_quota_v1',
				'wpphoto_icons_library_v1',
				'wpphoto_telemetry_opt_in',
				'wpphoto_eco_services',
			);
		}

		/**
		 * Network site options tracked in pre-demo backup snapshot.
		 *
		 * @return string[]
		 */
		public static function tracked_network_options(): array {
			return array(
				'wenpai_core_hide_subsite_menu_wpphoto',
			);
		}

		/**
		 * Build deterministic zero-PII, zero-API-key fixture payload for a given state.
		 *
		 * @param string $state One of: empty, demo, error, multisite.
		 * @return array<string, mixed>
		 */
		public static function fixture_for_state( string $state ): array {
			$base                 = WPPhoto_Multisite_Store::defaults();
			$base['motu_api_key'] = '';

			if ( 'empty' === $state ) {
				return array(
					'settings'         => $base,
					'gallery_settings' => array(
						'default_variant'      => 'preview_1280',
						'commercial_safe_only' => true,
						'cybercdn_reveal'      => true,
						'include_attribution'  => true,
						'reuse_existing'       => true,
					),
					'icons_library'    => array( 'icons' => array() ),
					'stats'            => array(
						'active' => true,
						'state'  => 'empty',
					),
				);
			}

			if ( 'error' === $state ) {
				return array(
					'settings'         => array_merge(
						$base,
						array(
							'default_variant'      => 'preview_1280',
							'commercial_safe_only' => true,
						)
					),
					'gallery_settings' => array(
						'default_variant'      => 'preview_1280',
						'commercial_safe_only' => true,
						'cybercdn_reveal'      => true,
						'include_attribution'  => true,
						'reuse_existing'       => true,
					),
					'daily_quota'      => array(
						'day'   => gmdate( 'Y-m-d' ),
						'count' => 15,
					),
					'stats'            => array(
						'active'       => true,
						'state'        => 'error',
						'notice_level' => 'warn',
						'notice_text'  => __( '演示故障态：今日在线高清配图免费额度已达上限或处于离线环境，仍可通过墨图网页端下载压缩包导入媒体库（无外部请求模拟）。', 'wpphoto' ),
					),
				);
			}

			if ( 'multisite' === $state ) {
				return array(
					'settings'         => array_merge(
						$base,
						array(
							'default_variant'      => 'preview_1920',
							'cybercdn_reveal'      => true,
							'preupload_webp'       => true,
							'preupload_strip_exif' => true,
						)
					),
					'gallery_settings' => array(
						'default_variant'      => 'preview_1920',
						'commercial_safe_only' => true,
						'cybercdn_reveal'      => true,
						'include_attribution'  => true,
						'reuse_existing'       => true,
					),
					'blog_2_override'  => array(
						'settings'         => array_merge(
							$base,
							array(
								'default_variant'      => 'preview_1280',
								'cybercdn_reveal'      => false,
								'preupload_watermark'  => true,
							)
						),
						'gallery_settings' => array(
							'default_variant'      => 'preview_1280',
							'commercial_safe_only' => true,
							'cybercdn_reveal'      => false,
							'include_attribution'  => true,
							'reuse_existing'       => true,
						),
					),
					'stats'            => array(
						'active' => true,
						'state'  => 'multisite',
					),
				);
			}

			return array(
				'settings'         => array_merge(
					$base,
					array(
						'default_variant'      => 'preview_1920',
						'commercial_safe_only' => true,
						'cybercdn_reveal'      => true,
						'include_attribution'  => true,
						'reuse_existing'       => true,
						'preupload_webp'       => true,
						'preupload_max_edge'   => true,
						'preupload_strip_exif' => true,
					)
				),
				'gallery_settings' => array(
					'default_variant'      => 'preview_1920',
					'commercial_safe_only' => true,
					'cybercdn_reveal'      => true,
					'include_attribution'  => true,
					'reuse_existing'       => true,
				),
				'daily_quota'      => array(
					'day'   => gmdate( 'Y-m-d' ),
					'count' => 3,
				),
				'stats'            => array(
					'active' => true,
					'state'  => 'demo',
				),
			);
		}
	}
}
