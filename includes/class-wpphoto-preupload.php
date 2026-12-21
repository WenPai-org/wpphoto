<?php
/**
 * Browser-side pre-upload image processor loader for WPPhoto.
 *
 * Enqueues `assets/js/wpphoto-preupload.js` on WordPress media and post editor
 * screens whenever at least one pre-upload option is active.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Preupload', false ) ) {

	/**
	 * Enqueues and configures local HTML5 Canvas pre-upload processing.
	 */
	class WPPhoto_Preupload {

		const TARGET_SCREENS = array( 'media-new.php', 'upload.php', 'post.php', 'post-new.php' );

		/**
		 * Register admin enqueue hooks.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		}

		/**
		 * Build normalized client configuration from saved plugin options.
		 *
		 * @param array<string, mixed>|null $options Optional settings override.
		 * @return array<string, mixed>
		 */
		public static function build_client_config( $options = null ) {
			$opts = is_array( $options )
				? $options
				: ( class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::get_all_options() : array() );

			$host_webp   = wpphoto_host_supports_webp();
			$webp_opt    = array_key_exists( 'preupload_webp', $opts ) ? (bool) $opts['preupload_webp'] : $host_webp;
			$webp_active = $webp_opt && $host_webp;

			$max_edge_on  = ! array_key_exists( 'preupload_max_edge', $opts ) || ! empty( $opts['preupload_max_edge'] );
			$strip_exif   = ! array_key_exists( 'preupload_strip_exif', $opts ) || ! empty( $opts['preupload_strip_exif'] );
			$watermark_on = ! empty( $opts['preupload_watermark'] );

			$max_edge_px = isset( $opts['max_edge_px'] ) ? max( 640, min( 8192, (int) $opts['max_edge_px'] ) ) : 2560;
			$quality_pct = isset( $opts['quality_pct'] ) ? max( 1, min( 100, (int) $opts['quality_pct'] ) ) : 82;

			$wm_mode = isset( $opts['watermark_mode'] ) && in_array( $opts['watermark_mode'], array( 'corner', 'tile', 'center' ), true )
				? (string) $opts['watermark_mode']
				: 'corner';

			$wm_text = isset( $opts['watermark_text'] ) ? trim( (string) $opts['watermark_text'] ) : '';
			if ( '' === $wm_text && $watermark_on && function_exists( 'get_bloginfo' ) ) {
				$wm_text = trim( (string) get_bloginfo( 'name' ) );
			}

			$skip_formats = array( 'gif', 'svg' );
			if ( array_key_exists( 'skip_formats', $opts ) && is_array( $opts['skip_formats'] ) ) {
				$skip_formats = array_values(
					array_intersect(
						array_map( 'strtolower', array_map( 'strval', $opts['skip_formats'] ) ),
						array( 'gif', 'svg', 'png' )
					)
				);
			}

			$enabled = $webp_active || $max_edge_on || $strip_exif || ( $watermark_on && '' !== $wm_text );

			return array(
				'enabled'       => $enabled,
				'webp'          => $webp_active,
				'maxEdge'       => $max_edge_on,
				'maxEdgePx'     => $max_edge_px,
				'quality'       => round( $quality_pct / 100, 2 ),
				'qualityPct'    => $quality_pct,
				'stripExif'     => $strip_exif,
				'watermark'     => $watermark_on && '' !== $wm_text,
				'watermarkText' => $wm_text,
				'watermarkMode' => $wm_mode,
				'skipFormats'   => $skip_formats,
				'minBytes'      => 15360,
				'maxPixels'     => 25000000,
			);
		}

		/**
		 * Check whether at least one browser-side pre-upload rule is active.
		 *
		 * @param array<string, mixed>|null $options Optional settings override.
		 * @return bool
		 */
		public static function is_any_enabled( $options = null ) {
			$cfg = self::build_client_config( $options );
			return ! empty( $cfg['enabled'] );
		}

		/**
		 * Build a concise Chinese single-line summary of active pre-upload rules.
		 *
		 * @param array<string, mixed>|null $options Optional settings override.
		 * @return string
		 */
		public static function summary_text( $options = null ) {
			$cfg   = self::build_client_config( $options );
			$parts = array();
			if ( ! empty( $cfg['webp'] ) ) {
				$parts[] = __( '自动转 WebP', 'wpphoto' );
			}
			if ( ! empty( $cfg['maxEdge'] ) ) {
				$parts[] = sprintf(
					/* translators: 1: max edge pixels, 2: compression quality percent. */
					__( '长边上限 %1$dpx · 画质 %2$d%%', 'wpphoto' ),
					(int) $cfg['maxEdgePx'],
					(int) $cfg['qualityPct']
				);
			}
			if ( ! empty( $cfg['stripExif'] ) ) {
				$parts[] = __( '清除拍摄位置信息', 'wpphoto' );
			}
			if ( ! empty( $cfg['watermark'] ) ) {
				$parts[] = __( '添加水印', 'wpphoto' );
			}
			return empty( $parts ) ? __( '当前未开启上传前图片处理', 'wpphoto' ) : implode( ' · ', $parts );
		}

		/**
		 * Enqueue pre-upload processor on media and editor screens.
		 *
		 * @param string $hook Current admin screen hook suffix.
		 * @return void
		 */
		public static function enqueue_assets( $hook ) {
			if ( ! in_array( (string) $hook, self::TARGET_SCREENS, true ) ) {
				return;
			}
			if ( ! current_user_can( 'upload_files' ) ) {
				return;
			}

			$cfg = self::build_client_config();
			if ( empty( $cfg['enabled'] ) ) {
				return;
			}

			$ver = defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0-alpha';
			$url = defined( 'WPPHOTO_URL' ) ? rtrim( WPPHOTO_URL, '/' ) : '';
			if ( '' === $url ) {
				return;
			}

			wp_enqueue_script(
				'wpphoto-preupload',
				$url . '/assets/js/wpphoto-preupload.js',
				array(),
				$ver,
				true
			);
			wp_localize_script( 'wpphoto-preupload', 'wpphotoPreuploadConfig', $cfg );
		}
	}
}
