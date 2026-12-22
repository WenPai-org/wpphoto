<?php
/**
 * WPCY-gated on-demand site media health audit for WPPhoto.
 *
 * Strictly requires WP-China-Yes (文派叶子, `wpphoto_is_wpcy_active()`) to execute.
 * Runs purely on explicit user click (zero background cron) and inspects up to 80
 * recent published posts + 80 local image attachments for:
 * - Published posts missing featured images (links to WPMind smart recommendation when available)
 * - External hotlinked images inside post content (e.g. anti-hotlink prone remote domains)
 * - Oversized local image attachments (> 2 MB) with natural WPSSS cloud offload synergy
 *
 * @package WPPhoto
 * @since   0.4.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Site_Audit', false ) ) {

	/**
	 * On-demand site media audit strictly gated behind WPCY activation.
	 */
	class WPPhoto_Site_Audit {

		const MAX_POSTS_SCAN       = 80;
		const MAX_ATTACHMENTS_SCAN = 80;
		const OVERSIZED_BYTES      = 2097152; // 2 MB.

		/**
		 * Build standardized `Wenpai_Admin_Capability` spec for WP-China-Yes (P-1 / P-7).
		 *
		 * @since 0.4.0-alpha
		 * @param string $slot Referral dismiss slot key.
		 * @return array<string, mixed>
		 */
		public static function capability_spec( $slot = 'wpphoto-wpcy-audit' ) {
			$settings_url = '';
			if ( class_exists( 'Wenpai_Admin_Menu', false ) && method_exists( 'Wenpai_Admin_Menu', 'plugin_url' ) ) {
				$settings_url = (string) Wenpai_Admin_Menu::plugin_url( 'wp-china-yes' );
			}
			return array(
				'plugin'           => 'wp-china-yes/wp-china-yes.php',
				'product'          => __( '文派叶子', 'wpphoto' ),
				'slot'             => $slot,
				'available'        => static function () {
					return self::is_unlocked();
				},
				'install_url'      => function_exists( 'self_admin_url' ) ? self_admin_url( 'plugin-install.php?s=wp-china-yes&tab=search&type=term' ) : '',
				'learn_url'        => 'https://wpcy.com/',
				'settings_url'     => $settings_url,
				'labels'           => array(
					'install'  => __( '安装插件', 'wpphoto' ),
					'activate' => __( '启用插件', 'wpphoto' ),
					'settings' => __( '打开设置', 'wpphoto' ),
					'learn'    => __( '了解更多', 'wpphoto' ),
					'dismiss'  => __( '不再提示', 'wpphoto' ),
				),
				'available_status' => array(
					'text' => __( '已联动', 'wpphoto' ),
					'desc' => array( __( '已启用文派叶子，可运行站内图片体检。', 'wpphoto' ) ),
				),
				'installed_status' => array(
					'text' => __( '未启用', 'wpphoto' ),
					'desc' => array( __( '启用后可排查站点缺图、外部热链与本地大图。', 'wpphoto' ) ),
				),
				'missing_status'   => array(
					'text' => __( '未安装', 'wpphoto' ),
					'desc' => array( __( '安装文派叶子后可启用站内图片体检并提升免费额度。', 'wpphoto' ) ),
				),
			);
		}

		/**
		 * Check whether site media audit is unlocked (requires WP-China-Yes).
		 *
		 * @return bool
		 */
		public static function is_unlocked() {
			return function_exists( 'wpphoto_is_wpcy_active' ) && wpphoto_is_wpcy_active();
		}

		/**
		 * Extract external image URLs from post HTML excluding the site's own host.
		 *
		 * Pure helper testable in CLI without WordPress.
		 *
		 * @param string   $html          Post content HTML.
		 * @param string   $site_host     Current site host (lowercase).
		 * @param string[] $allowed_hosts Optional extra first-party/CDN hosts to ignore.
		 * @return string[]
		 */
		public static function find_external_image_urls( $html, $site_host = '', array $allowed_hosts = array() ) {
			$html = (string) $html;
			if ( '' === $html || false === stripos( $html, '<img' ) ) {
				return array();
			}
			if ( ! preg_match_all( '/<img\b[^>]*\bsrc=["\'](https?:\/\/[^"\']+)["\']/i', $html, $matches ) ) {
				return array();
			}

			$own = array_filter(
				array_map(
					static function ( $h ) {
						return strtolower( trim( (string) $h ) );
					},
					array_merge( array( $site_host ), $allowed_hosts )
				)
			);

			$external = array();
			foreach ( $matches[1] as $raw_url ) {
				$parts = parse_url( $raw_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- CLI test compatible.
				if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
					continue;
				}
				$host = strtolower( (string) $parts['host'] );
				if ( in_array( $host, $own, true ) ) {
					continue;
				}
				$external[] = $raw_url;
			}
			return array_values( array_unique( $external ) );
		}

		/**
		 * Execute an on-demand lightweight media health scan.
		 *
		 * Rejects immediately with HTTP 403 `WP_Error` if WP-China-Yes is not active.
		 *
		 * @return array<string, mixed>|WP_Error
		 */
		public static function run_scan() {
			if ( ! self::is_unlocked() ) {
				return new WP_Error(
					'wpphoto_wpcy_required',
					__( '站内图片体检需启用「文派叶子（WPCY.COM）」后使用。', 'wpphoto' ),
					array( 'status' => 403 )
				);
			}

			$site_host = '';
			if ( function_exists( 'home_url' ) ) {
				$parsed    = parse_url( (string) home_url( '/' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
				$site_host = is_array( $parsed ) && ! empty( $parsed['host'] ) ? strtolower( (string) $parsed['host'] ) : '';
			}

			$missing_featured  = array();
			$external_hotlinks = array();
			$scanned_posts     = 0;

			if ( function_exists( 'get_posts' ) ) {
				$posts = get_posts(
					array(
						'post_type'      => array( 'post', 'page' ),
						'post_status'    => 'publish',
						'posts_per_page' => self::MAX_POSTS_SCAN,
						'orderby'        => 'date',
						'order'          => 'DESC',
					)
				);
				if ( is_array( $posts ) ) {
					$scanned_posts = count( $posts );
					foreach ( $posts as $post ) {
						if ( ! is_object( $post ) || empty( $post->ID ) ) {
							continue;
						}
						$pid      = (int) $post->ID;
						$title    = '' !== trim( (string) $post->post_title ) ? trim( (string) $post->post_title ) : __( '无标题内容', 'wpphoto' );
						$edit_url = function_exists( 'get_edit_post_link' ) ? (string) get_edit_post_link( $pid, 'raw' ) : '';
						$thumb_id = function_exists( 'get_post_thumbnail_id' ) ? (int) get_post_thumbnail_id( $pid ) : 0;

						if ( $thumb_id <= 0 && count( $missing_featured ) < 20 ) {
							$missing_featured[] = array(
								'id'        => $pid,
								'title'     => $title,
								'post_type' => (string) $post->post_type,
								'edit_url'  => $edit_url,
							);
						}

						$ext_urls = self::find_external_image_urls( (string) $post->post_content, $site_host );
						if ( ! empty( $ext_urls ) && count( $external_hotlinks ) < 20 ) {
							$first_host          = parse_url( $ext_urls[0], PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
							$external_hotlinks[] = array(
								'id'         => $pid,
								'title'      => $title,
								'count'      => count( $ext_urls ),
								'sampleHost' => is_string( $first_host ) ? $first_host : '',
								'edit_url'   => $edit_url,
							);
						}
					}
				}
			}

			$oversized_local = array();
			$scanned_media   = 0;

			if ( function_exists( 'get_posts' ) && function_exists( 'get_attached_file' ) ) {
				$att_ids = get_posts(
					array(
						'post_type'      => 'attachment',
						'post_status'    => 'inherit',
						'post_mime_type' => 'image',
						'posts_per_page' => self::MAX_ATTACHMENTS_SCAN,
						'fields'         => 'ids',
						'orderby'        => 'date',
						'order'          => 'DESC',
					)
				);
				if ( is_array( $att_ids ) ) {
					$scanned_media = count( $att_ids );
					foreach ( $att_ids as $att_id ) {
						$att_id = (int) $att_id;
						$file   = (string) get_attached_file( $att_id );
						if ( '' === $file || ! file_exists( $file ) ) {
							continue;
						}
						$bytes = (int) filesize( $file );
						if ( $bytes >= self::OVERSIZED_BYTES && count( $oversized_local ) < 20 ) {
							$cloud = class_exists( 'WPPhoto_WPCY_Bridge', false )
								? WPPhoto_WPCY_Bridge::attachment_wpsss_state( $att_id )
								: array( 'offloaded' => false );
							$oversized_local[] = array(
								'id'        => $att_id,
								'title'     => (string) get_the_title( $att_id ),
								'bytes'     => $bytes,
								'size_text' => round( $bytes / 1048576, 2 ) . ' MB',
								'offloaded' => ! empty( $cloud['offloaded'] ),
								'edit_url'  => function_exists( 'get_edit_post_link' ) ? (string) get_edit_post_link( $att_id, 'raw' ) : '',
							);
						}
					}
				}
			}

			return array(
				'scanned_at'        => gmdate( 'Y-m-d H:i:s' ),
				'scanned_posts'     => $scanned_posts,
				'scanned_media'     => $scanned_media,
				'missing_featured'  => $missing_featured,
				'external_hotlinks' => $external_hotlinks,
				'oversized_local'   => $oversized_local,
				'counts'            => array(
					'missing_featured'  => count( $missing_featured ),
					'external_hotlinks' => count( $external_hotlinks ),
					'oversized_local'   => count( $oversized_local ),
				),
				'wpsss'             => class_exists( 'WPPhoto_WPCY_Bridge', false ) ? WPPhoto_WPCY_Bridge::wpsss_status() : array(),
				'wpmind'            => class_exists( 'WPPhoto_Mind_Bridge', false ) ? WPPhoto_Mind_Bridge::status_snapshot() : array(),
			);
		}
	}
}
