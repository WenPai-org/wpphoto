<?php
/**
 * CyberCDN Scheme A progressive reveal frontend integration for WPPhoto.
 *
 * Wraps large WPPhoto-imported block images (>= 420px wide) with a zero-CLS
 * blurred container, centered 80% translucent self-hosted CyberCDN wordmark SVG,
 * and 180ms fast dissolve upon HD image load. Strictly skipped for small thumbnails.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_CyberCDN_Reveal', false ) ) {

	/**
	 * Frontend progressive image reveal renderer following WenPai Scheme A standard.
	 */
	class WPPhoto_CyberCDN_Reveal {

		const MIN_WIDTH_PX   = 420;
		const COMPACT_MAX_PX = 480;

		/**
		 * Whether reveal assets were enqueued on the current frontend request.
		 *
		 * @var bool
		 */
		private static $enqueued = false;

		/**
		 * Register WordPress frontend hooks.
		 *
		 * @since 0.3.0-alpha
		 * @return void
		 */
		public static function register_hooks() {
			add_filter( 'render_block_core/image', array( __CLASS__, 'filter_image_block' ), 20, 2 );
		}

		/**
		 * Check whether CyberCDN progressive reveal is enabled in plugin settings.
		 *
		 * @since 0.3.0-alpha
		 * @return bool
		 */
		public static function is_enabled() {
			$settings = WPPhoto_Motu_Client::get_settings();
			$enabled  = ! empty( $settings['cybercdn_reveal'] );
			if ( function_exists( 'apply_filters' ) ) {
				$enabled = (bool) apply_filters( 'wpphoto_cybercdn_reveal_enabled', $enabled );
			}
			return $enabled;
		}

		/**
		 * Resolve self-hosted CyberCDN wordmark SVG URL.
		 *
		 * @since 0.3.0-alpha
		 * @param bool $light_surface True for pure-white/transparent backgrounds.
		 * @return string
		 */
		public static function wordmark_url( $light_surface = false ) {
			$file = $light_surface ? 'cybercdn-wordmark-dark.svg' : 'cybercdn-wordmark.svg';
			$base = defined( 'WPPHOTO_URL' ) ? WPPHOTO_URL : '/wp-content/plugins/wpphoto/';
			return rtrim( $base, '/' ) . '/assets/brand/' . $file;
		}

		/**
		 * Enqueue reveal stylesheet and script on demand when at least one eligible image renders.
		 *
		 * @since 0.3.0-alpha
		 * @return void
		 */
		public static function enqueue_assets() {
			if ( self::$enqueued || ! function_exists( 'wp_enqueue_style' ) || ! function_exists( 'wp_enqueue_script' ) ) {
				return;
			}
			$ver = defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0';
			$url = defined( 'WPPHOTO_URL' ) ? rtrim( WPPHOTO_URL, '/' ) : '';
			if ( '' === $url ) {
				return;
			}
			wp_enqueue_style( 'wpphoto-cybercdn-reveal', $url . '/assets/frontend/cybercdn-reveal.css', array(), $ver );
			wp_enqueue_script( 'wpphoto-cybercdn-reveal', $url . '/assets/frontend/cybercdn-reveal.js', array(), $ver, true );
			self::$enqueued = true;
		}

		/**
		 * Escape HTML attribute safely in both WordPress and standalone CLI tests.
		 *
		 * @since 0.3.0-alpha
		 * @param string $value Raw attribute string.
		 * @return string
		 */
		private static function esc_attr_safe( $value ) {
			if ( function_exists( 'esc_attr' ) ) {
				return esc_attr( $value );
			}
			return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
		}

		/**
		 * Escape URL safely in both WordPress and standalone CLI tests.
		 *
		 * @since 0.3.0-alpha
		 * @param string $url Raw URL string.
		 * @return string
		 */
		private static function esc_url_safe( $url ) {
			if ( function_exists( 'esc_url' ) ) {
				return esc_url( $url );
			}
			return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
		}

		/**
		 * Wrap an HTML `<img>` string in a Scheme A CyberCDN progressive reveal frame.
		 *
		 * @since 0.3.0-alpha
		 * @param string               $img_html Raw image tag HTML.
		 * @param array<string, mixed> $args     Optional parameters (`thumb_url`, `width`, `height`, `light_surface`, `bg_color`).
		 * @return string
		 */
		public static function wrap_image_html( $img_html, $args = array() ) {
			$img_html = trim( (string) $img_html );
			if ( '' === $img_html || false === stripos( $img_html, '<img' ) ) {
				return $img_html;
			}

			$width         = isset( $args['width'] ) ? max( 0, (int) $args['width'] ) : 0;
			$height        = isset( $args['height'] ) ? max( 0, (int) $args['height'] ) : 0;
			if ( $width <= 0 && preg_match( '/\bwidth=["\'](\d+)["\']/i', $img_html, $wm ) ) {
				$width = (int) $wm[1];
			}
			if ( $height <= 0 && preg_match( '/\bheight=["\'](\d+)["\']/i', $img_html, $hm ) ) {
				$height = (int) $hm[1];
			}
			$light_surface = ! empty( $args['light_surface'] );
			$thumb_url     = isset( $args['thumb_url'] ) ? trim( (string) $args['thumb_url'] ) : '';
			$bg_color      = isset( $args['bg_color'] ) && preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $args['bg_color'] )
				? strtoupper( (string) $args['bg_color'] )
				: '';

			if ( $width > 0 && $width < self::MIN_WIDTH_PX ) {
				return $img_html;
			}

			// Add marker class on the HD <img> tag safely without stripping existing classes.
			if ( preg_match( '/class="([^"]*)"/i', $img_html ) ) {
				$img_html = (string) preg_replace( '/class="([^"]*)"/i', 'class="$1 wpphoto-cdn-hd"', $img_html, 1 );
			} else {
				$img_html = (string) preg_replace( '/<img\b/i', '<img class="wpphoto-cdn-hd"', $img_html, 1 );
			}

			// Ensure safe explicit dimensions and async decoding on the HD <img> to eliminate CLS.
			$extra_img_attrs = '';
			if ( $width > 0 && $height > 0 ) {
				if ( ! preg_match( '/\bwidth\s*=/i', $img_html ) ) {
					$extra_img_attrs .= ' width="' . self::esc_attr_safe( (string) $width ) . '"';
				}
				if ( ! preg_match( '/\bheight\s*=/i', $img_html ) ) {
					$extra_img_attrs .= ' height="' . self::esc_attr_safe( (string) $height ) . '"';
				}
			}
			if ( ! preg_match( '/\bdecoding\s*=/i', $img_html ) ) {
				$extra_img_attrs .= ' decoding="async"';
			}
			if ( '' !== $extra_img_attrs ) {
				$img_html = (string) preg_replace( '/<img\b/i', '<img' . $extra_img_attrs, $img_html, 1 );
			}

			$classes = array( 'wpphoto-cdn-reveal' );
			if ( $light_surface ) {
				$classes[] = 'is-light-surface';
			}
			if ( $width > 0 && $width <= self::COMPACT_MAX_PX ) {
				$classes[] = 'is-compact';
			}

			$data_attrs = '';
			if ( $width > 0 && $height > 0 ) {
				$data_attrs .= ' data-wpphoto-aspect="' . self::esc_attr_safe( $width . '/' . $height ) . '"';
			}
			if ( '' !== $bg_color ) {
				$data_attrs .= ' data-wpphoto-bg="' . self::esc_attr_safe( $bg_color ) . '"';
			}

			$blur_html = '';
			if ( '' !== $thumb_url ) {
				$blur_dims = ( $width > 0 && $height > 0 )
					? ' width="' . self::esc_attr_safe( (string) $width ) . '" height="' . self::esc_attr_safe( (string) $height ) . '"'
					: '';
				$blur_html = '<img src="' . self::esc_url_safe( $thumb_url ) . '" alt="" aria-hidden="true"' . $blur_dims . ' decoding="async" class="wpphoto-cdn-blur" />';
			}

			$logo_url = self::wordmark_url( $light_surface );
			$overlay  = '<span class="wpphoto-cdn-shimmer" aria-hidden="true"></span>'
				. '<span class="wpphoto-cdn-overlay" role="status" aria-live="polite">'
				. '<img src="' . self::esc_url_safe( $logo_url ) . '" alt="CyberCDN" width="129" height="28" decoding="async" class="wpphoto-cdn-logo" />'
				. '<span class="wpphoto-cdn-beam" aria-hidden="true"><span class="wpphoto-cdn-beam-fill"></span></span>'
				. '</span>';

			return '<span class="' . self::esc_attr_safe( implode( ' ', $classes ) ) . '"' . $data_attrs . '>'
				. $blur_html
				. $img_html
				. $overlay
				. '</span>';
		}

		/**
		 * Enhance `core/image` Gutenberg blocks that reference a WPPhoto-imported attachment.
		 *
		 * @since 0.3.0-alpha
		 * @param string               $block_content Rendered block HTML.
		 * @param array<string, mixed> $block         Parsed block data.
		 * @return string
		 */
		public static function filter_image_block( $block_content, $block ) {
			if ( is_admin() || ! self::is_enabled() ) {
				return $block_content;
			}
			$att_id = isset( $block['attrs']['id'] ) ? (int) $block['attrs']['id'] : 0;
			if ( $att_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
				return $block_content;
			}
			$source_slug = (string) get_post_meta( $att_id, WPPhoto_Media_Importer::META_SOURCE_SLUG, true );
			if ( '' === $source_slug ) {
				return $block_content;
			}

			$meta   = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $att_id ) : array();
			$width  = is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : 0;
			$height = is_array( $meta ) && ! empty( $meta['height'] ) ? (int) $meta['height'] : 0;
			if ( $width > 0 && $width < self::MIN_WIDTH_PX ) {
				return $block_content;
			}

			$thumb_url = '';
			if ( function_exists( 'wp_get_attachment_image_url' ) ) {
				$thumb_url = (string) wp_get_attachment_image_url( $att_id, 'medium' );
			}
			$palette_csv = (string) get_post_meta( $att_id, WPPhoto_Media_Importer::META_PALETTE, true );
			$bg_color    = '';
			if ( '' !== $palette_csv ) {
				$parts = explode( ',', $palette_csv );
				if ( ! empty( $parts[0] ) ) {
					$bg_color = trim( $parts[0] );
				}
			}

			$wrapped = (string) preg_replace_callback(
				'/<img\b[^>]*>/i',
				function ( $matches ) use ( $thumb_url, $width, $height, $bg_color ) {
					return self::wrap_image_html(
						$matches[0],
						array(
							'thumb_url' => $thumb_url,
							'width'     => $width,
							'height'    => $height,
							'bg_color'  => $bg_color,
						)
					);
				},
				$block_content,
				1
			);

			if ( $wrapped !== $block_content ) {
				self::enqueue_assets();
			}
			return $wrapped;
		}
	}
}
