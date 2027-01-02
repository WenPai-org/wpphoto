<?php
/**
 * Staged package application helpers (`favicon`, `icons`, `media`) for `WPPhoto_Package_Importer`.
 *
 * Extracted so every PHP module stays well below the 500-line modularity budget.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Package_Applier', false ) ) {

	/**
	 * Applies validated staged files as WordPress site icon, WP 7.2 icons, or Media Library attachments.
	 */
	class WPPhoto_Package_Applier {

		/**
		 * Apply staged favicon kit to WordPress `site_icon` and vector head metadata.
		 *
		 * @param string               $dir      Stage directory.
		 * @param array<string, mixed> $manifest Stage manifest.
		 * @param array<string, mixed> $opts     Optional overrides (`theme_color`, `include_svg`).
		 * @return array<string, mixed>|WP_Error
		 */
		public static function apply_as_favicon( $dir, array $manifest, array $opts ) {
			$fav      = isset( $manifest['favicon'] ) && is_array( $manifest['favicon'] ) ? $manifest['favicon'] : array();
			$png_file = isset( $fav['png_file'] ) ? basename( (string) $fav['png_file'] ) : '';
			$png_path = '' !== $png_file ? $dir . '/' . $png_file : '';
			if ( '' === $png_file || ! is_readable( $png_path ) ) {
				return new WP_Error( 'wpphoto_favicon_no_png', __( '图标包中未包含可用的 512px PNG 文件，请先在网页端重新导出完整图标包。', 'wpphoto' ), array( 'status' => 400 ) );
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading staged favicon PNG.
			$png_bytes = (string) file_get_contents( $png_path );
			if ( 0 !== strncmp( $png_bytes, "\x89PNG\r\n\x1a\n", 8 ) || 'image/png' !== self::detect_safe_raster_mime( $png_bytes, array( 'image/png' ) ) ) {
				return new WP_Error( 'wpphoto_favicon_invalid_png', __( '站点图标 PNG 文件格式校验失败，请重新导出后再试。', 'wpphoto' ), array( 'status' => 400 ) );
			}
			$upload = wp_upload_bits( 'motu-site-icon-512.png', null, $png_bytes );
			if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
				return new WP_Error( 'wpphoto_upload_failed', __( '站点图标写入媒体库目录失败。', 'wpphoto' ), array( 'status' => 500 ) );
			}

			$att_id = wp_insert_attachment(
				array(
					'post_mime_type' => 'image/png',
					'post_title'     => __( '站点图标', 'wpphoto' ),
					'post_content'   => '',
					'post_status'    => 'inherit',
				),
				$upload['file']
			);
			if ( is_wp_error( $att_id ) || ! $att_id ) {
				return new WP_Error( 'wpphoto_attachment_failed', __( '创建站点图标附件失败。', 'wpphoto' ), array( 'status' => 500 ) );
			}
			if ( ! function_exists( 'wp_generate_attachment_metadata' ) && defined( 'ABSPATH' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			if ( function_exists( 'wp_generate_attachment_metadata' ) ) {
				$meta = wp_generate_attachment_metadata( $att_id, $upload['file'] );
				if ( is_array( $meta ) ) {
					wp_update_attachment_metadata( $att_id, $meta );
				}
			}

			update_option( 'site_icon', (int) $att_id );
			$include_svg = ! array_key_exists( 'include_svg', $opts ) || ! empty( $opts['include_svg'] );
			$clean_svg   = $include_svg && ! empty( $fav['svg_markup'] ) ? (string) $fav['svg_markup'] : '';
			$theme_color = ! empty( $opts['theme_color'] ) && preg_match( '/^#[0-9A-Fa-f]{6}$/', (string) $opts['theme_color'] )
				? strtoupper( (string) $opts['theme_color'] )
				: (string) ( $fav['theme_color'] ?? '#3858E9' );

			$meta = array(
				'attachment_id' => (int) $att_id,
				'svg_markup'    => $clean_svg,
				'theme_color'   => $theme_color,
				'updated_at'    => gmdate( 'c' ),
			);
			$meta_opt = class_exists( 'WPPhoto_REST_Site_Icon', false ) ? WPPhoto_REST_Site_Icon::META_OPTION : 'wpphoto_site_icon_meta';
			update_option( $meta_opt, $meta, false );
			if ( function_exists( 'do_action' ) ) {
				do_action( 'wpphoto_favicon_saved', $meta );
			}

			return array(
				'ok'            => true,
				'target'        => 'favicon',
				'attachment_id' => (int) $att_id,
				'site_icon_url' => esc_url_raw( (string) $upload['url'] ),
				'has_svg'       => '' !== $clean_svg,
				'theme_color'   => $theme_color,
			);
		}

		/**
		 * Register all staged SVGs into WordPress 7.2 Core Icons API (`motu-custom` / `墨图图标`).
		 *
		 * @param string               $dir      Stage directory.
		 * @param array<string, mixed> $manifest Stage manifest.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function apply_as_icons( $dir, array $manifest ) {
			$registered = array();
			$skipped    = 0;
			foreach ( $manifest['items'] as $item ) {
				if ( 'svg' !== ( $item['ext'] ?? '' ) ) {
					continue;
				}
				$path = $dir . '/' . basename( (string) $item['name'] );
				if ( ! is_readable( $path ) ) {
					continue;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading staged SVG.
				$raw   = (string) file_get_contents( $path );
				$slug  = WPPhoto_Icons_Registry::clean_slug( (string) pathinfo( (string) $item['name'], PATHINFO_FILENAME ) );
				$label = '' !== $slug ? $slug : 'icon';
				$res   = WPPhoto_Icons_Registry::install_icon( 'custom', $label, $label, array( $label ), $raw );
				if ( is_wp_error( $res ) ) {
					$skipped++;
					continue;
				}
				$registered[] = $res['name'];
			}

			if ( empty( $registered ) ) {
				return new WP_Error( 'wpphoto_icons_empty', __( '未导入任何有效矢量图标，请检查 SVG 文件内容。', 'wpphoto' ), array( 'status' => 400 ) );
			}
			return array(
				'ok'               => true,
				'target'           => 'icons',
				'registered_count' => count( $registered ),
				'skipped_count'    => $skipped,
				'icons'            => $registered,
			);
		}

		/**
		 * Batch-import staged images/SVGs into the WordPress Media Library (triggering WPSSS).
		 *
		 * @param string               $dir      Stage directory.
		 * @param array<string, mixed> $manifest Stage manifest.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function apply_as_media( $dir, array $manifest ) {
			if ( ! function_exists( 'wp_generate_attachment_metadata' ) && defined( 'ABSPATH' ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			$mime_map  = array(
				'webp' => 'image/webp',
				'jpg'  => 'image/jpeg',
				'jpeg' => 'image/jpeg',
				'png'  => 'image/png',
				'svg'  => 'image/svg+xml',
			);
			$imported  = array();
			$offloaded = 0;

			foreach ( $manifest['items'] as $item ) {
				$ext = strtolower( (string) ( $item['ext'] ?? '' ) );
				if ( ! isset( $mime_map[ $ext ] ) ) {
					continue;
				}
				$path = $dir . '/' . basename( (string) $item['name'] );
				if ( ! is_readable( $path ) ) {
					continue;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading staged media file.
				$bytes = (string) file_get_contents( $path );
				$mime  = $mime_map[ $ext ];
				if ( 'svg' === $ext ) {
					if ( class_exists( 'WPPhoto_SVG_Upload', false ) && ! WPPhoto_SVG_Upload::user_can_upload_svg() ) {
						continue;
					}
					$clean = WPPhoto_SVG_Sanitizer::sanitize( $bytes );
					if ( ! is_string( $clean ) || '' === $clean ) {
						continue;
					}
					$bytes = $clean;
				} else {
					$detected_mime = self::detect_safe_raster_mime( $bytes, array( 'image/webp', 'image/jpeg', 'image/png' ) );
					if ( '' === $detected_mime ) {
						continue;
					}
					$mime = $detected_mime;
				}
				$fname  = sanitize_file_name( (string) $item['name'] );
				$upload = wp_upload_bits( $fname, null, $bytes );
				if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
					continue;
				}
				$att_id = wp_insert_attachment(
					array(
						'post_mime_type' => $mime,
						'post_title'     => sanitize_text_field( (string) pathinfo( $fname, PATHINFO_FILENAME ) ),
						'post_content'   => '',
						'post_status'    => 'inherit',
					),
					$upload['file']
				);
				if ( is_wp_error( $att_id ) || ! $att_id ) {
					continue;
				}
				if ( 'svg' !== $ext && function_exists( 'wp_generate_attachment_metadata' ) ) {
					$meta = wp_generate_attachment_metadata( $att_id, $upload['file'] );
					if ( is_array( $meta ) ) {
						wp_update_attachment_metadata( $att_id, $meta );
					}
				}
				$cloud = class_exists( 'WPPhoto_WPCY_Bridge', false ) ? WPPhoto_WPCY_Bridge::attachment_wpsss_state( (int) $att_id ) : array( 'offloaded' => false );
				if ( ! empty( $cloud['offloaded'] ) ) {
					$offloaded++;
				}
				$imported[] = array(
					'attachment_id' => (int) $att_id,
					'name'          => $fname,
					'url'           => esc_url_raw( (string) $upload['url'] ),
					'offloaded'     => ! empty( $cloud['offloaded'] ),
				);
			}

			if ( empty( $imported ) ) {
				return new WP_Error( 'wpphoto_media_empty', __( '未导入任何有效图片文件，请检查文件格式。', 'wpphoto' ), array( 'status' => 400 ) );
			}
			$wpsss = class_exists( 'WPPhoto_WPCY_Bridge', false ) ? WPPhoto_WPCY_Bridge::wpsss_status() : array( 'driver_label' => '' );
			return array(
				'ok'              => true,
				'target'          => 'media',
				'imported_count'  => count( $imported ),
				'offloaded_count' => $offloaded,
				'wpsss_driver'    => (string) ( $wpsss['driver_label'] ?? '' ),
				'items'           => $imported,
			);
		}

		/**
		 * Validate raw raster image bytes via `getimagesizefromstring()` against allowed MIME types.
		 *
		 * @param string   $bytes         Raw file bytes.
		 * @param string[] $allowed_mimes Allowed lowercase MIME types.
		 * @return string Detected MIME type, or empty string when invalid.
		 */
		public static function detect_safe_raster_mime( $bytes, array $allowed_mimes ) {
			if ( ! is_string( $bytes ) || '' === $bytes || ! function_exists( 'getimagesizefromstring' ) ) {
				return '';
			}
			$info = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) || empty( $info['mime'] ) ) {
				return '';
			}
			$mime = strtolower( trim( (string) $info['mime'] ) );
			return in_array( $mime, $allowed_mimes, true ) ? $mime : '';
		}
	}
}
