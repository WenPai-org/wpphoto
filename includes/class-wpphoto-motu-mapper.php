<?php
/**
 * Pure URL, filename, picker config, and 18D metadata mapper for MotuCloud Photos.
 *
 * Extracted from `WPPhoto_Motu_Client` so every source file stays comfortably
 * under the 500-line modularity budget while keeping all public `WPPhoto_Motu_Client`
 * static methods 100% backwards-compatible.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Motu_Mapper', false ) ) {

	/**
	 * Stateless URL, filename, and attachment metadata mapper for MotuPhotos payloads.
	 */
	class WPPhoto_Motu_Mapper {

		/**
		 * Build standardized `motu-` prefixed download filename for imported media.
		 *
		 * @param string $slug   Clean asset slug.
		 * @param string $ext    File extension (`webp`, `jpg`, `png`).
		 * @param string $suffix Optional size suffix (`1920`, `1280`).
		 * @return string
		 */
		public static function build_download_filename( $slug, $ext = 'webp', $suffix = '' ) {
			$clean = WPPhoto_Motu_Client::sanitize_slug( $slug );
			if ( '' === $clean ) {
				$clean = 'asset';
			}
			$stem      = 0 === strpos( $clean, 'motu-' ) ? $clean : 'motu-' . $clean;
			$safe_ext  = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $ext ) );
			$safe_ext  = '' !== $safe_ext ? $safe_ext : 'webp';
			$safe_suf  = preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $suffix ) );
			$full_stem = '' !== $safe_suf ? $stem . '-' . $safe_suf : $stem;
			return $full_stem . '.' . $safe_ext;
		}

		/**
		 * Resolve preview URL with optional `?v=1920` high-resolution query parameter.
		 *
		 * @param string $preview_url Base preview URL.
		 * @param string $variant     `preview_1920` or `preview_1280`.
		 * @return string
		 */
		public static function resolve_preview_url( $preview_url, $variant = 'preview_1920' ) {
			$url = trim( (string) $preview_url );
			if ( '' === $url ) {
				return '';
			}
			if ( 'preview_1920' === $variant && false !== strpos( $url, '/api/v1/media/preview/preview/' ) && false === strpos( $url, '?' ) ) {
				return $url . '?v=1920';
			}
			return $url;
		}

		/**
		 * Build live embed picker configuration for Gutenberg and Media Library integrations.
		 *
		 * @param array<string, mixed> $args Optional overrides (`use`, `commercial_safe`, `theme`).
		 * @param string               $base Optional base URL override.
		 * @return array<string, mixed>
		 */
		public static function build_picker_config( $args = array(), $base = '' ) {
			$root     = '' !== $base ? rtrim( $base, '/' ) : WPPhoto_Motu_Client::base_url();
			$settings = WPPhoto_Motu_Client::get_settings();
			$params   = array(
				'source'         => 'wpphoto',
				'commercialSafe' => array_key_exists( 'commercial_safe', $args )
					? ( $args['commercial_safe'] ? '1' : '0' )
					: ( ! empty( $settings['commercial_safe_only'] ) ? '1' : '0' ),
			);
			if ( ! empty( $args['use'] ) ) {
				$params['use'] = trim( (string) $args['use'] );
			}
			if ( ! empty( $args['theme'] ) && in_array( $args['theme'], array( 'light', 'dark' ), true ) ) {
				$params['theme'] = (string) $args['theme'];
			}

			return array(
				'offline'           => WPPhoto_Motu_Client::is_offline_mode(),
				'picker_url'        => $root . '/embed/picker?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 ),
				'sdk_url'           => $root . '/embed/motu-picker.js',
				'catalog_index_url' => $root . '/api/v1/catalog-index',
				'default_variant'   => $settings['default_variant'],
				'cybercdn_reveal'   => (bool) $settings['cybercdn_reveal'],
			);
		}

		/**
		 * Normalize legacy shorthand or canonical placement slot keys for MotuPhotos API.
		 *
		 * @since 0.4.0-alpha
		 * @param string $raw Raw use/slot input.
		 * @return string Canonical slot/scene key or empty string.
		 */
		public static function normalize_use_slot( $raw ) {
			$clean = strtolower( trim( (string) $raw ) );
			if ( '' === $clean || 'all' === $clean || 'dark' === $clean ) {
				return '';
			}
			$aliases = array(
				'hero'     => 'web_hero',
				'article'  => 'web_inline',
				'cover'    => 'web_blog_cover',
				'banner'   => 'web_banner',
				'card'     => 'web_card',
				'split'    => 'web_split',
				'dark_cta' => 'web_dark_cta',
				'texture'  => 'web_texture',
			);
			if ( isset( $aliases[ $clean ] ) ) {
				return $aliases[ $clean ];
			}
			$allowed = array(
				'web', 'social', 'slides', 'wallpaper', 'print', 'video', 'ecommerce', 'app', 'email',
				'web_hero', 'web_banner', 'web_split', 'web_blog_cover', 'web_inline', 'web_card', 'web_dark_cta', 'web_texture',
				'wechat_cover', 'xhs_cover', 'short_video', 'video_cover', 'square_post',
				'ppt_cover', 'ppt_fullbg', 'ppt_half',
				'desktop_4k', 'desktop_5k', 'phone_lock', 'tablet',
				'ecom_hero', 'ecom_scene', 'app_login_bg', 'app_splash', 'email_header',
			);
			return in_array( $clean, $allowed, true ) ? $clean : '';
		}

		/**
		 * Build canonical MotuPhotos search URL from query args.
		 *
		 * @param array<string, mixed> $args Search filters.
		 * @param string               $base Optional base URL override.
		 * @return string
		 */
		public static function build_search_url( $args = array(), $base = '' ) {
			$root   = '' !== $base ? rtrim( $base, '/' ) : WPPhoto_Motu_Client::base_url();
			$params = array();

			// Handle legacy `use=dark` cleanly as `tone=dark`.
			if ( isset( $args['use'] ) && 'dark' === strtolower( trim( (string) $args['use'] ) ) ) {
				if ( empty( $args['tone'] ) ) {
					$args['tone'] = 'dark';
				}
				unset( $args['use'] );
			}
			if ( isset( $args['use'] ) ) {
				$normalized_use = self::normalize_use_slot( (string) $args['use'] );
				if ( '' !== $normalized_use ) {
					$args['use'] = $normalized_use;
				} else {
					unset( $args['use'] );
				}
			}

			$allowed_keys = array( 'q', 'category', 'aspect', 'tone', 'color', 'collection', 'season', 'timeOfDay', 'use', 'safeZone', 'textColor', 'sort' );
			foreach ( $allowed_keys as $key ) {
				if ( isset( $args[ $key ] ) && '' !== trim( (string) $args[ $key ] ) ) {
					$params[ $key ] = trim( (string) $args[ $key ] );
				}
			}
			if ( isset( $args['useMin'] ) && is_numeric( $args['useMin'] ) ) {
				$um = max( 0, min( 100, (int) $args['useMin'] ) );
				if ( $um > 0 ) {
					$params['useMin'] = (string) $um;
				}
			}
			if ( isset( $args['commercialSafe'] ) ) {
				$cs = $args['commercialSafe'];
				if ( true === $cs || '1' === (string) $cs || 'true' === strtolower( (string) $cs ) ) {
					$params['commercialSafe'] = '1';
				}
			}
			if ( isset( $args['minIndex'] ) && is_numeric( $args['minIndex'] ) ) {
				$mi = max( 0.0, min( 10.0, (float) $args['minIndex'] ) );
				if ( $mi > 0 ) {
					$params['minIndex'] = (string) round( $mi, 1 );
				}
			}
			$limit           = isset( $args['limit'] ) ? max( 1, min( 30, (int) $args['limit'] ) ) : 18;
			$page            = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
			$params['limit'] = $limit;
			$params['page']  = $page;

			// Use `/api/v1/photos/semantic-search` for semantic `q` queries without pagination or catalog-only filters (`color`, `safeZone`, `textColor`).
			$needs_catalog = ! empty( $params['color'] ) || ! empty( $params['safeZone'] ) || ! empty( $params['textColor'] ) || $page > 1;
			$endpoint      = ( ! empty( $params['q'] ) && ! $needs_catalog ) ? '/api/v1/photos/semantic-search' : '/api/v1/photos';
			return $root . $endpoint . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		}

		/**
		 * Convert a MotuPhotos asset payload into structured WordPress attachment metadata.
		 *
		 * @param array<string, mixed> $asset   Asset object from `/api/v1/photos/{slug}`.
		 * @param array<string, mixed> $options Import options (`include_attribution`).
		 * @return array<string, mixed>
		 */
		public static function extract_attachment_metadata( $asset, $options = array() ) {
			$slug      = isset( $asset['slug'] ) ? WPPhoto_Motu_Client::sanitize_slug( (string) $asset['slug'] ) : '';
			$title_zh  = isset( $asset['titleZh'] ) ? trim( (string) $asset['titleZh'] ) : '';
			$title_en  = isset( $asset['titleEn'] ) ? trim( (string) $asset['titleEn'] ) : '';
			$title     = '' !== $title_zh ? $title_zh : ( '' !== $title_en ? $title_en : $slug );
			$ai_meta   = isset( $asset['aiMeta'] ) && is_array( $asset['aiMeta'] ) ? $asset['aiMeta'] : array();
			$license   = isset( $asset['license'] ) && is_array( $asset['license'] ) ? $asset['license'] : array();
			$spdx_id   = isset( $license['spdxId'] ) ? trim( (string) $license['spdxId'] ) : 'CC-BY-4.0';
			$lic_label = ! empty( $license['shortLabel'] ) ? trim( (string) $license['shortLabel'] ) : $spdx_id;
			$lic_label = '' !== $lic_label ? $lic_label : 'CC BY 4.0';
			$base_url  = rtrim( WPPhoto_Motu_Client::base_url(), '/' );
			$page_url  = '' !== $slug ? $base_url . '/photo/' . rawurlencode( $slug ) : $base_url;

			if ( ! empty( $ai_meta['altTextZh'] ) ) {
				$alt_text = trim( (string) $ai_meta['altTextZh'] );
			} elseif ( ! empty( $ai_meta['captionZh'] ) ) {
				$alt_text = trim( (string) $ai_meta['captionZh'] );
			} else {
				$alt_text = $title;
			}

			$description = '';
			if ( ! empty( $ai_meta['descriptionZh'] ) ) {
				$description = trim( (string) $ai_meta['descriptionZh'] );
			} elseif ( ! empty( $ai_meta['captionZh'] ) ) {
				$description = trim( (string) $ai_meta['captionZh'] );
			}
			if ( '' !== $description ) {
				$description = trim( (string) preg_replace( '#\s*\(?https?://[^\s)]*(?:wikimedia|wikipedia)\.org[^\s)]*\)?#i', '', $description ) );
			}

			// Always attribute to the domestic-accessible MotuCloud Photos detail page (which carries full license/author details).
			$raw_attr = '' !== $slug
				? sprintf(
					/* translators: 1: license label, 2: MotuCloud Photos detail page URL. */
					__( '来源：墨图图库（%1$s） %2$s', 'wpphoto' ),
					$lic_label,
					$page_url
				)
				: sprintf(
					/* translators: %s: license label. */
					__( '来源：墨图图库（%s）', 'wpphoto' ),
					$lic_label
				);

			$include_attr = array_key_exists( 'include_attribution', $options ) ? (bool) $options['include_attribution'] : true;
			$caption      = $include_attr ? $raw_attr : '';
			if ( '' !== $caption && function_exists( 'apply_filters' ) ) {
				$caption = (string) apply_filters( 'wpphoto_import_attribution_text', $caption, $asset );
			}

			$palette = array();
			if ( isset( $asset['palette'] ) && is_array( $asset['palette'] ) ) {
				foreach ( $asset['palette'] as $hex ) {
					$h = trim( (string) $hex );
					if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $h ) ) {
						$palette[] = strtoupper( $h );
					}
				}
			}

			return array(
				'slug'            => $slug,
				'title'           => $title,
				'alt'             => $alt_text,
				'caption'         => $caption,
				'description'     => $description,
				'spdx_id'         => $spdx_id,
				'attribution'     => $raw_attr,
				'short_url'       => $page_url,
				'object_position' => ! empty( $ai_meta['objectPosition'] ) ? trim( (string) $ai_meta['objectPosition'] ) : '50% 50%',
				'motu_index'      => isset( $asset['motuIndex'] ) ? (float) $asset['motuIndex'] : 9.0,
				'thumb_hash'      => ! empty( $ai_meta['thumbHash'] ) ? trim( (string) $ai_meta['thumbHash'] ) : '',
				'palette'         => $palette,
			);
		}

		/**
		 * Absolutize relative preview URLs inside a search response.
		 *
		 * @param array<string, mixed> $payload Search JSON payload.
		 * @return array<string, mixed>
		 */
		public static function absolutize_items( $payload ) {
			if ( isset( $payload['items'] ) && is_array( $payload['items'] ) ) {
				foreach ( $payload['items'] as &$item ) {
					if ( is_array( $item ) ) {
						$item = self::absolutize_asset( $item );
					}
				}
				unset( $item );
			}
			return $payload;
		}

		/**
		 * Absolutize `thumbUrl` and `previewUrl` on one asset record.
		 *
		 * @param array<string, mixed> $asset Asset record.
		 * @return array<string, mixed>
		 */
		public static function absolutize_asset( $asset ) {
			$base = WPPhoto_Motu_Client::base_url();
			foreach ( array( 'thumbUrl', 'previewUrl' ) as $key ) {
				if ( ! empty( $asset[ $key ] ) && is_string( $asset[ $key ] ) && '/' === $asset[ $key ][0] ) {
					$asset[ $key ] = $base . $asset[ $key ];
				}
			}
			return $asset;
		}
	}
}
