<?php
/**
 * Zero-hotlink local Media Library importer for MotuCloud Photos.
 *
 * Downloads the selected image into the local WordPress Media Library (triggering
 * WPSSS OSS offload automatically when active) and persists structured alt text,
 * title, description, CC BY attribution caption, and MotuCloud provenance meta.
 *
 * @package WPPhoto
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Media_Importer', false ) ) {

	/**
	 * Sideloads MotuCloud Photos assets cleanly into WordPress attachments.
	 */
	class WPPhoto_Media_Importer {

		const META_SOURCE_SLUG     = '_wpphoto_source_slug';
		const META_LICENSE_SPDX    = '_wpphoto_license_spdx';
		const META_ATTRIBUTION     = '_wpphoto_attribution';
		const META_SHORT_URL       = '_wpphoto_short_url';
		const META_PALETTE         = '_wpphoto_palette';
		const META_OBJECT_POSITION = '_wpphoto_object_position';
		const META_MOTU_INDEX      = '_wpphoto_motu_index';
		const META_THUMBHASH       = '_wpphoto_thumbhash';

		/**
		 * Locate an already-imported local attachment for a given MotuPhotos slug.
		 *
		 * @param string $slug Clean photo slug.
		 * @return int Attachment ID or 0 if not found.
		 */
		public static function find_existing_attachment_id( $slug ) {
			$clean = WPPhoto_Motu_Client::sanitize_slug( $slug );
			if ( '' === $clean || ! function_exists( 'get_posts' ) ) {
				return 0;
			}
			$found = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => self::META_SOURCE_SLUG,
					'meta_value'     => $clean,
				)
			);
			if ( is_array( $found ) && ! empty( $found[0] ) ) {
				return (int) $found[0];
			}
			return 0;
		}

		/**
		 * Import one MotuCloud Photo into the local WordPress Media Library.
		 *
		 * @param string               $slug Photo slug (e.g. `ed-w6-dune-s-curve-amber-shadow-sky`).
		 * @param array<string, mixed> $args {
		 *     Optional import arguments.
		 *
		 *     @type string $variant             `preview_1280` (default) or `original`.
		 *     @type bool   $include_attribution Write CC BY attribution into attachment caption.
		 *     @type bool   $reuse_existing      Reuse previously imported attachment for the same slug.
		 *     @type int    $post_id             Optional parent post ID.
		 * }
		 * @return array<string, mixed>|WP_Error
		 */
		public static function import_by_slug( $slug, $args = array() ) {
			$clean = WPPhoto_Motu_Client::sanitize_slug( $slug );
			if ( '' === $clean ) {
				return new WP_Error( 'wpphoto_invalid_slug', __( '暂时无法识别该图片标识，请重新选择图片。', 'wpphoto' ), array( 'status' => 400 ) );
			}

			$defaults         = WPPhoto_Motu_Client::get_settings();
			$allowed_variants = array( 'preview_1920', 'preview_1280', 'original' );
			$variant          = isset( $args['variant'] ) && in_array( $args['variant'], $allowed_variants, true )
				? $args['variant']
				: $defaults['default_variant'];
			$include_attr = array_key_exists( 'include_attribution', $args )
				? (bool) $args['include_attribution']
				: (bool) $defaults['include_attribution'];
			$reuse_existing = array_key_exists( 'reuse_existing', $args )
				? (bool) $args['reuse_existing']
				: (bool) $defaults['reuse_existing'];
			$post_id = isset( $args['post_id'] ) ? max( 0, (int) $args['post_id'] ) : 0;

			if ( $reuse_existing ) {
				$existing_id = self::find_existing_attachment_id( $clean );
				if ( $existing_id > 0 ) {
					return self::format_attachment_response( $existing_id, true );
				}
			}

			$detail = WPPhoto_Motu_Client::get_photo( $clean );
			if ( is_wp_error( $detail ) ) {
				return $detail;
			}
			$asset = isset( $detail['asset'] ) && is_array( $detail['asset'] ) ? $detail['asset'] : null;
			if ( null === $asset ) {
				return new WP_Error( 'wpphoto_not_found', __( '暂时无法找到对应的图片记录，请刷新后重试。', 'wpphoto' ), array( 'status' => 404 ) );
			}
			if ( isset( $asset['licenseTier'] ) && 'SHOWCASE_ONLY' === $asset['licenseTier'] ) {
				return new WP_Error( 'wpphoto_license_restricted', __( '暂时无法导入该展示图片，请选用其他可商用图片。', 'wpphoto' ), array( 'status' => 403 ) );
			}

			$download_url          = '';
			$quota_degraded        = false;
			$original_key_required = false;
			$actual_variant        = $variant;
			if ( 'original' === $variant && '' === WPPhoto_Motu_Client::get_api_key() ) {
				$variant               = 'preview_1920';
				$actual_variant        = 'preview_1920';
				$original_key_required = true;
			}
			$web_url      = WPPhoto_Motu_Client::base_url() . '/photo/' . rawurlencode( $clean ) . '?from=wpphoto';
			$filename     = WPPhoto_Motu_Client::build_download_filename( $clean, 'webp', '1920' );
			$quota_before = WPPhoto_Motu_Client::get_quota_snapshot();

			// If local daily HD quota is already exhausted, gracefully degrade straight to lightweight thumb_480.
			if ( (int) $quota_before['daily_remaining'] <= 0 ) {
				$quota_degraded = true;
			} else {
				$ticket = WPPhoto_Motu_Client::request_download_ticket( $clean, $variant );
				if ( ! is_wp_error( $ticket ) && ! empty( $ticket['downloadUrl'] ) ) {
					$download_url = (string) $ticket['downloadUrl'];
					if ( '/' === $download_url[0] ) {
						$download_url = WPPhoto_Motu_Client::base_url() . $download_url;
					}
					if ( ! empty( $ticket['filename'] ) ) {
						$raw_fn  = sanitize_file_name( (string) $ticket['filename'] );
						$raw_ext = strtolower( (string) pathinfo( $raw_fn, PATHINFO_EXTENSION ) );
						if ( in_array( $raw_ext, array( 'webp', 'jpg', 'jpeg', 'png', 'avif' ), true ) ) {
							$filename = 0 === strpos( $raw_fn, 'motu-' ) ? $raw_fn : 'motu-' . $raw_fn;
						}
					}
				} elseif ( is_wp_error( $ticket ) ) {
					$err_data = $ticket->get_error_data();
					if ( is_array( $err_data ) && ! empty( $err_data['quotaExceeded'] ) ) {
						$quota_degraded = true;
						if ( ! empty( $err_data['fallbackThumbUrl'] ) ) {
							$fb           = (string) $err_data['fallbackThumbUrl'];
							$download_url = '/' === $fb[0] ? WPPhoto_Motu_Client::base_url() . $fb : $fb;
						}
					}
				}
			}

			if ( $quota_degraded ) {
				$actual_variant = 'thumb_480';
				if ( '' === $download_url && ! empty( $asset['thumbUrl'] ) ) {
					$download_url = (string) $asset['thumbUrl'];
				}
				if ( '' === $download_url && ! empty( $asset['previewUrl'] ) ) {
					$download_url = WPPhoto_Motu_Client::resolve_preview_url( (string) $asset['previewUrl'], 'thumb_480' );
				}
				$filename = WPPhoto_Motu_Client::build_download_filename( $clean, 'webp', 'thumb' );
			} elseif ( '' === $download_url && ! empty( $asset['previewUrl'] ) ) {
				// Graceful fallback when upstream ticket endpoint is older and lacks preview_1920 yet.
				$preview_variant = 'preview_1280' === $variant ? 'preview_1280' : 'preview_1920';
				$download_url    = WPPhoto_Motu_Client::resolve_preview_url( (string) $asset['previewUrl'], $preview_variant );
				$filename        = WPPhoto_Motu_Client::build_download_filename(
					$clean,
					'webp',
					'preview_1280' === $preview_variant ? '1280' : '1920'
				);
				WPPhoto_Motu_Client::record_hd_usage();
			}

			if ( '' === $download_url || ! WPPhoto_Motu_Client::is_allowed_download_host( $download_url ) ) {
				return new WP_Error( 'wpphoto_disallowed_url', __( '暂时无法下载该图片地址，域名不在允许名单内。', 'wpphoto' ), array( 'status' => 400 ) );
			}

			if ( ! function_exists( 'download_url' ) && defined( 'ABSPATH' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			if ( ! function_exists( 'download_url' ) || ! function_exists( 'media_handle_sideload' ) ) {
				return new WP_Error( 'wpphoto_media_api_missing', __( '暂时无法调用媒体库组件，请检查站点目录权限。', 'wpphoto' ), array( 'status' => 500 ) );
			}

			$tmp_file = download_url( $download_url, WPPhoto_Motu_Client::REQUEST_TIMEOUT_S );
			if ( is_wp_error( $tmp_file ) ) {
				return $tmp_file;
			}

			$verified_ext = self::validate_downloaded_raster( $tmp_file );
			if ( is_wp_error( $verified_ext ) ) {
				if ( file_exists( $tmp_file ) ) {
					@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				return $verified_ext;
			}
			$cur_ext = strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );
			if ( ! in_array( $cur_ext, array( 'webp', 'jpg', 'jpeg', 'png', 'avif' ), true ) ) {
				$stem     = (string) pathinfo( $filename, PATHINFO_FILENAME );
				$filename = ( '' !== $stem ? $stem : 'motu-' . $clean ) . '.' . $verified_ext;
			}

			$meta = WPPhoto_Motu_Client::extract_attachment_metadata(
				$asset,
				array( 'include_attribution' => $include_attr )
			);

			$file_array = array(
				'name'     => $filename,
				'tmp_name' => $tmp_file,
			);
			$post_data = array(
				'post_title'   => sanitize_text_field( $meta['title'] ),
				'post_excerpt' => sanitize_text_field( $meta['caption'] ),
				'post_content' => sanitize_textarea_field( $meta['description'] ),
			);

			$attachment_id = media_handle_sideload( $file_array, $post_id, $meta['title'], $post_data );
			if ( is_wp_error( $attachment_id ) ) {
				if ( file_exists( $tmp_file ) ) {
					@unlink( $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				return $attachment_id;
			}

			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $meta['alt'] ) );
			update_post_meta( $attachment_id, self::META_SOURCE_SLUG, $meta['slug'] );
			update_post_meta( $attachment_id, self::META_LICENSE_SPDX, sanitize_text_field( $meta['spdx_id'] ) );
			update_post_meta( $attachment_id, self::META_ATTRIBUTION, sanitize_text_field( $meta['attribution'] ) );
			update_post_meta( $attachment_id, self::META_SHORT_URL, esc_url_raw( $meta['short_url'] ) );
			update_post_meta( $attachment_id, self::META_OBJECT_POSITION, sanitize_text_field( $meta['object_position'] ) );
			update_post_meta( $attachment_id, self::META_MOTU_INDEX, (string) $meta['motu_index'] );
			if ( ! empty( $meta['thumb_hash'] ) ) {
				update_post_meta( $attachment_id, self::META_THUMBHASH, sanitize_text_field( $meta['thumb_hash'] ) );
			}
			if ( ! empty( $meta['palette'] ) ) {
				update_post_meta( $attachment_id, self::META_PALETTE, implode( ',', $meta['palette'] ) );
			}

			$response = self::format_attachment_response( (int) $attachment_id, false );
			$response['variant']               = $actual_variant;
			$response['quota_degraded']        = $quota_degraded;
			$response['original_key_required'] = $original_key_required;
			$response['web_url']               = $web_url;
			$response['quota']                 = WPPhoto_Motu_Client::get_quota_snapshot();
			$response['tone']                  = isset( $asset['tone'] ) ? (string) $asset['tone'] : '';
			$response['aspect']                = isset( $asset['aspect'] ) ? (string) $asset['aspect'] : '';
			$response['category']              = isset( $asset['category'] ) ? (string) $asset['category'] : '';
			$response['primary_color']         = ! empty( $meta['palette'][0] ) ? (string) $meta['palette'][0] : '';

			if ( function_exists( 'do_action' ) ) {
				do_action( 'wpphoto_attachment_imported', (int) $attachment_id, $response );
			}

			return $response;
		}

		/**
		 * Validate downloaded temp file magic bytes and real MIME type strictly as raster image.
		 *
		 * @param string $tmp_file Absolute temporary file path.
		 * @return string|WP_Error Canonical raster extension (`webp`|`jpg`|`png`|`avif`) or WP_Error.
		 */
		public static function validate_downloaded_raster( $tmp_file ) {
			$tmp_file = (string) $tmp_file;
			if ( '' === $tmp_file || ! is_file( $tmp_file ) || ! is_readable( $tmp_file ) || (int) filesize( $tmp_file ) <= 0 ) {
				return new WP_Error( 'wpphoto_invalid_image', __( '暂时无法验证下载的图片内容，已取消导入。', 'wpphoto' ), array( 'status' => 400 ) );
			}
			$mime_to_ext = array(
				'image/webp' => 'webp',
				'image/jpeg' => 'jpg',
				'image/png'  => 'png',
				'image/avif' => 'avif',
			);
			$finfo_mime = '';
			if ( function_exists( 'finfo_open' ) && defined( 'FILEINFO_MIME_TYPE' ) ) {
				$fi = @finfo_open( FILEINFO_MIME_TYPE ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( $fi ) {
					$detected = @finfo_file( $fi, $tmp_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					finfo_close( $fi );
					if ( is_string( $detected ) ) {
						$finfo_mime = strtolower( trim( $detected ) );
					}
				}
			}
			if ( '' !== $finfo_mime && ! isset( $mime_to_ext[ $finfo_mime ] ) ) {
				return new WP_Error( 'wpphoto_invalid_image', __( '下载文件不是受支持的位图格式，已取消导入。', 'wpphoto' ), array( 'status' => 400 ) );
			}
			$img_info = function_exists( 'getimagesize' ) ? @getimagesize( $tmp_file ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $img_info ) && ! empty( $img_info[0] ) && ! empty( $img_info[1] ) && ! empty( $img_info['mime'] ) ) {
				$img_mime = strtolower( trim( (string) $img_info['mime'] ) );
				if ( isset( $mime_to_ext[ $img_mime ] ) && ( '' === $finfo_mime || $finfo_mime === $img_mime ) ) {
					return $mime_to_ext[ $img_mime ];
				}
				return new WP_Error( 'wpphoto_invalid_image', __( '下载图片格式校验未通过，已取消导入。', 'wpphoto' ), array( 'status' => 400 ) );
			}
			if ( 'image/avif' === $finfo_mime ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading 32-byte AVIF ftyp header.
				$head = (string) file_get_contents( $tmp_file, false, null, 0, 32 );
				if ( strlen( $head ) >= 12 && 'ftyp' === substr( $head, 4, 4 ) && ( false !== strpos( $head, 'avif' ) || false !== strpos( $head, 'avis' ) ) ) {
					return 'avif';
				}
			}
			return new WP_Error( 'wpphoto_invalid_image', __( '暂时无法验证下载的图片格式，已取消导入。', 'wpphoto' ), array( 'status' => 400 ) );
		}

		/**
		 * Format local WordPress attachment payload for REST & editor insertion.
		 *
		 * @param int  $attachment_id Local attachment ID.
		 * @param bool $reused        Whether an existing local copy was reused.
		 * @return array<string, mixed>
		 */
		public static function format_attachment_response( $attachment_id, $reused = false ) {
			$post        = function_exists( 'get_post' ) ? get_post( $attachment_id ) : null;
			$wpsss_info  = class_exists( 'WPPhoto_WPCY_Bridge', false ) ? WPPhoto_WPCY_Bridge::wpsss_status() : array();
			$wpsss_state = class_exists( 'WPPhoto_WPCY_Bridge', false ) ? WPPhoto_WPCY_Bridge::attachment_wpsss_state( $attachment_id ) : array( 'offloaded' => false );
			return array(
				'attachment_id'    => (int) $attachment_id,
				'url'              => function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $attachment_id ) : '',
				'title'            => $post ? (string) $post->post_title : '',
				'alt'              => function_exists( 'get_post_meta' ) ? (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) : '',
				'caption'          => $post ? (string) $post->post_excerpt : '',
				'description'      => $post ? (string) $post->post_content : '',
				'source_slug'      => function_exists( 'get_post_meta' ) ? (string) get_post_meta( $attachment_id, self::META_SOURCE_SLUG, true ) : '',
				'spdx_id'          => function_exists( 'get_post_meta' ) ? (string) get_post_meta( $attachment_id, self::META_LICENSE_SPDX, true ) : '',
				'attribution'      => function_exists( 'get_post_meta' ) ? (string) get_post_meta( $attachment_id, self::META_ATTRIBUTION, true ) : '',
				'short_url'        => function_exists( 'get_post_meta' ) ? (string) get_post_meta( $attachment_id, self::META_SHORT_URL, true ) : '',
				'object_position'  => function_exists( 'get_post_meta' ) ? (string) get_post_meta( $attachment_id, self::META_OBJECT_POSITION, true ) : '50% 50%',
				'reused'           => (bool) $reused,
				'wpsss_active'     => ! empty( $wpsss_info['active'] ),
				'wpsss_ready'      => ! empty( $wpsss_info['ready'] ),
				'wpsss_offloaded'  => ! empty( $wpsss_state['offloaded'] ),
				'wpsss_driver'     => isset( $wpsss_info['driver_label'] ) ? (string) $wpsss_info['driver_label'] : '',
				'wpsss_keep_local' => array_key_exists( 'keep_local', $wpsss_info ) ? (bool) $wpsss_info['keep_local'] : true,
				'quota'            => WPPhoto_Motu_Client::get_quota_snapshot(),
			);
		}
	}
}
