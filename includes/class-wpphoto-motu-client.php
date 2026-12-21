<?php
/**
 * MotuCloud Photos (photos.motucloud.com) HTTP API client for WPPhoto.
 *
 * Safe to load in standalone CLI smoke tests (`WPPHOTO_TESTING`) without WordPress.
 *
 * @package WPPhoto
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Motu_Client', false ) ) {

	/**
	 * Read-only search & metadata client for MotuCloud Photos (5,000+ 18D assets).
	 */
	class WPPhoto_Motu_Client {

		const DEFAULT_BASE_URL   = 'https://photos.motucloud.com';
		const OPTION_API_KEY     = 'wpphoto_motu_api_key';
		const OPTION_SETTINGS    = 'wpphoto_gallery_settings';
		const CACHE_TTL_SECONDS  = 300;
		const REQUEST_TIMEOUT_S  = 12;

		/**
		 * Allowed host suffixes for SSRF-safe image downloads.
		 *
		 * @var string[]
		 */
		private static $allowed_host_suffixes = array(
			'photos.motucloud.com',
			'api.motucloud.com',
			'.motucloud.com',
			'.r2.cloudflarestorage.com',
		);

		/**
		 * Resolve configured MotuPhotos base URL.
		 *
		 * @return string
		 */
		public static function base_url() {
			$url = self::DEFAULT_BASE_URL;
			if ( function_exists( 'apply_filters' ) ) {
				$url = (string) apply_filters( 'wpphoto_motu_base_url', $url );
			}
			return rtrim( trim( $url ), '/' );
		}

		/**
		 * Check whether offline mode is forced via WENPAI_OFFLINE_MODE (ARCH-STD-2026-12).
		 *
		 * @since 0.3.0-alpha
		 * @return bool
		 */
		public static function is_offline_mode() {
			$offline = defined( 'WENPAI_OFFLINE_MODE' ) && (bool) WENPAI_OFFLINE_MODE;
			if ( function_exists( 'apply_filters' ) ) {
				$offline = (bool) apply_filters( 'wpphoto_offline_mode', $offline );
			}
			return $offline;
		}

		/**
		 * Return saved gallery settings with safe defaults.
		 *
		 * @since 0.2.0-alpha
		 * @return array<string, mixed>
		 */
		public static function get_settings() {
			$defaults = array(
				'default_variant'      => 'preview_1920',
				'commercial_safe_only' => true,
				'cybercdn_reveal'      => true,
				'include_attribution'  => true,
				'reuse_existing'       => true,
			);
			if ( ! function_exists( 'get_option' ) ) {
				return $defaults;
			}
			$saved = get_option( self::OPTION_SETTINGS, array() );
			if ( ! is_array( $saved ) ) {
				return $defaults;
			}
			$allowed_variants = array( 'preview_1920', 'preview_1280', 'original' );
			$variant          = isset( $saved['default_variant'] ) && in_array( $saved['default_variant'], $allowed_variants, true )
				? $saved['default_variant']
				: 'preview_1920';
			return array(
				'default_variant'      => $variant,
				'commercial_safe_only' => array_key_exists( 'commercial_safe_only', $saved ) ? (bool) $saved['commercial_safe_only'] : true,
				'cybercdn_reveal'      => array_key_exists( 'cybercdn_reveal', $saved ) ? (bool) $saved['cybercdn_reveal'] : true,
				'include_attribution'  => array_key_exists( 'include_attribution', $saved ) ? (bool) $saved['include_attribution'] : true,
				'reuse_existing'       => array_key_exists( 'reuse_existing', $saved ) ? (bool) $saved['reuse_existing'] : true,
			);
		}

		/**
		 * Retrieve optional developer API key (`mp_live_*`).
		 *
		 * @return string
		 */
		public static function get_api_key() {
			if ( ! function_exists( 'get_option' ) ) {
				return '';
			}
			$raw = trim( (string) get_option( self::OPTION_API_KEY, '' ) );
			if ( 0 !== strpos( $raw, 'mp_live_' ) ) {
				return '';
			}
			return $raw;
		}

		/**
		 * Mask saved API key for safe display in admin/REST responses.
		 *
		 * @param string $raw_key Raw API key.
		 * @return string
		 */
		public static function mask_api_key( $raw_key ) {
			$raw_key = trim( (string) $raw_key );
			if ( strlen( $raw_key ) < 14 ) {
				return '';
			}
			return substr( $raw_key, 0, 12 ) . '…' . substr( $raw_key, -4 );
		}

		/**
		 * Validate and normalize a photo slug.
		 *
		 * @param string $slug Raw slug.
		 * @return string Empty string if invalid.
		 */
		public static function sanitize_slug( $slug ) {
			$clean = strtolower( trim( (string) $slug ) );
			if ( '' === $clean || strlen( $clean ) > 128 ) {
				return '';
			}
			if ( ! preg_match( '/^[a-z0-9][a-z0-9-]*$/', $clean ) ) {
				return '';
			}
			return $clean;
		}

		/**
		 * Verify a download URL uses HTTPS and points only to allowlisted MotuCloud/R2 hosts.
		 *
		 * @param string $url Target download URL.
		 * @return bool
		 */
		public static function is_allowed_download_host( $url ) {
			$parts = parse_url( trim( (string) $url ) );
			if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				return false;
			}
			if ( 'https' !== strtolower( (string) $parts['scheme'] ) ) {
				return false;
			}
			$host = strtolower( (string) $parts['host'] );
			foreach ( self::$allowed_host_suffixes as $suffix ) {
				if ( '.' === $suffix[0] ) {
					$len = strlen( $suffix );
					if ( strlen( $host ) > $len && substr( $host, -$len ) === $suffix ) {
						return true;
					}
				} elseif ( $host === $suffix ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Build standardized `motu-` prefixed download filename for imported media.
		 *
		 * @since 0.3.0-alpha
		 * @param string $slug   Clean asset slug.
		 * @param string $ext    File extension (e.g. `webp`, `jpg`, `png`).
		 * @param string $suffix Optional size suffix (e.g. `1920`, `1280`).
		 * @return string
		 */
		public static function build_download_filename( $slug, $ext = 'webp', $suffix = '' ) {
			$clean = self::sanitize_slug( $slug );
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
		 * @since 0.3.0-alpha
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
		 * @since 0.3.0-alpha
		 * @param array<string, mixed> $args Optional overrides (`use`, `commercial_safe`, `theme`).
		 * @param string               $base Optional base URL override.
		 * @return array<string, mixed>
		 */
		public static function build_picker_config( $args = array(), $base = '' ) {
			$root     = '' !== $base ? rtrim( $base, '/' ) : self::base_url();
			$settings = self::get_settings();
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
				'offline'           => self::is_offline_mode(),
				'picker_url'        => $root . '/embed/picker?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 ),
				'sdk_url'           => $root . '/embed/motu-picker.js',
				'catalog_index_url' => $root . '/api/v1/catalog-index',
				'default_variant'   => $settings['default_variant'],
				'cybercdn_reveal'   => (bool) $settings['cybercdn_reveal'],
			);
		}

		/**
		 * Build canonical MotuPhotos search URL from query args (supporting v0.45+ commercialSafe, use, sort, minIndex).
		 *
		 * @since 0.2.0-alpha
		 * @param array<string, mixed> $args Search filters.
		 * @param string               $base Optional base URL override.
		 * @return string
		 */
		public static function build_search_url( $args = array(), $base = '' ) {
			$root   = '' !== $base ? rtrim( $base, '/' ) : self::base_url();
			$params = array();

			$allowed_keys = array( 'q', 'category', 'aspect', 'tone', 'color', 'collection', 'season', 'timeOfDay', 'use', 'sort' );
			foreach ( $allowed_keys as $key ) {
				if ( isset( $args[ $key ] ) && '' !== trim( (string) $args[ $key ] ) ) {
					$params[ $key ] = trim( (string) $args[ $key ] );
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
			$limit = isset( $args['limit'] ) ? (int) $args['limit'] : 18;
			$limit = max( 1, min( 30, $limit ) );
			$page  = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;

			$params['limit'] = $limit;
			$params['page']  = $page;

			$endpoint = ! empty( $params['q'] ) ? '/api/v1/photos/semantic-search' : '/api/v1/photos';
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
			$slug      = isset( $asset['slug'] ) ? self::sanitize_slug( (string) $asset['slug'] ) : '';
			$title_zh  = isset( $asset['titleZh'] ) ? trim( (string) $asset['titleZh'] ) : '';
			$title_en  = isset( $asset['titleEn'] ) ? trim( (string) $asset['titleEn'] ) : '';
			$title     = '' !== $title_zh ? $title_zh : ( '' !== $title_en ? $title_en : $slug );
			$ai_meta   = isset( $asset['aiMeta'] ) && is_array( $asset['aiMeta'] ) ? $asset['aiMeta'] : array();
			$license   = isset( $asset['license'] ) && is_array( $asset['license'] ) ? $asset['license'] : array();
			$spdx_id   = isset( $license['spdxId'] ) ? trim( (string) $license['spdxId'] ) : 'CC-BY-4.0';
			$short_url = isset( $asset['shortUrl'] ) && '' !== trim( (string) $asset['shortUrl'] )
				? trim( (string) $asset['shortUrl'] )
				: self::base_url() . '/photo/' . rawurlencode( $slug );

			$alt_text = '';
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

			$raw_attr = ! empty( $license['attributionText'] )
				? trim( (string) $license['attributionText'] )
				: '图源：墨图 / 墨图云集 · ' . $spdx_id;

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
				'short_url'       => $short_url,
				'object_position' => ! empty( $ai_meta['objectPosition'] ) ? trim( (string) $ai_meta['objectPosition'] ) : '50% 50%',
				'motu_index'      => isset( $asset['motuIndex'] ) ? (float) $asset['motuIndex'] : 9.0,
				'thumb_hash'      => ! empty( $ai_meta['thumbHash'] ) ? trim( (string) $ai_meta['thumbHash'] ) : '',
				'palette'         => $palette,
			);
		}

		/**
		 * Search MotuCloud Photos via WordPress HTTP API with 5-minute transient caching.
		 *
		 * @param array<string, mixed> $args Search filters.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function search( $args = array() ) {
			$url       = self::build_search_url( $args );
			$cache_key = 'wpphoto_mp_s_' . md5( $url );
			if ( function_exists( 'get_transient' ) ) {
				$cached = get_transient( $cache_key );
				if ( is_array( $cached ) ) {
					return $cached;
				}
			}

			$data = self::request_json( 'GET', $url );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$data = self::absolutize_items( $data );

			if ( function_exists( 'set_transient' ) ) {
				set_transient( $cache_key, $data, self::CACHE_TTL_SECONDS );
			}
			return $data;
		}

		/**
		 * Fetch full metadata for a single photo slug.
		 *
		 * @param string $slug Photo slug.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function get_photo( $slug ) {
			$clean = self::sanitize_slug( $slug );
			if ( '' === $clean ) {
				return new WP_Error( 'wpphoto_invalid_slug', '无效的墨图素材标识。', array( 'status' => 400 ) );
			}
			$url  = self::base_url() . '/api/v1/photos/' . rawurlencode( $clean );
			$data = self::request_json( 'GET', $url );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			if ( isset( $data['asset'] ) && is_array( $data['asset'] ) ) {
				$data['asset'] = self::absolutize_asset( $data['asset'] );
			}
			return $data;
		}

		/**
		 * List public curated collections from MotuCloud Photos.
		 *
		 * @param int $limit Max collections.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function list_collections( $limit = 30 ) {
			$limit     = max( 1, min( 60, (int) $limit ) );
			$url       = self::base_url() . '/api/v1/collections?limit=' . $limit;
			$cache_key = 'wpphoto_mp_c_' . $limit;
			if ( function_exists( 'get_transient' ) ) {
				$cached = get_transient( $cache_key );
				if ( is_array( $cached ) ) {
					return $cached;
				}
			}
			$data = self::request_json( 'GET', $url );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			if ( isset( $data['collections'] ) && is_array( $data['collections'] ) ) {
				$base = self::base_url();
				foreach ( $data['collections'] as &$col ) {
					if ( ! is_array( $col ) ) {
						continue;
					}
					foreach ( array( 'coverThumbUrl', 'coverPreviewUrl' ) as $k ) {
						if ( ! empty( $col[ $k ] ) && '/' === $col[ $k ][0] ) {
							$col[ $k ] = $base . $col[ $k ];
						}
					}
				}
				unset( $col );
			}
			if ( function_exists( 'set_transient' ) ) {
				set_transient( $cache_key, $data, self::CACHE_TTL_SECONDS );
			}
			return $data;
		}

		/**
		 * Request a short-lived signed download ticket (`POST /api/v1/downloads`) for original file import.
		 *
		 * @param string $slug    Photo slug.
		 * @param string $variant Download variant (`original` | `preview_1280`).
		 * @return array<string, mixed>|WP_Error
		 */
		public static function request_download_ticket( $slug, $variant = 'original' ) {
			$clean = self::sanitize_slug( $slug );
			if ( '' === $clean ) {
				return new WP_Error( 'wpphoto_invalid_slug', '无效的墨图素材标识。', array( 'status' => 400 ) );
			}
			$safe_variant = in_array( $variant, array( 'preview_1280', 'original' ), true ) ? $variant : 'preview_1280';
			$url          = self::base_url() . '/api/v1/downloads';
			return self::request_json(
				'POST',
				$url,
				array(
					'slug'    => $clean,
					'variant' => $safe_variant,
				)
			);
		}

		/**
		 * Fetch today's curated daily photo pick (`GET /api/v1/daily`) with 15-minute transient cache.
		 *
		 * @since 0.3.0-alpha
		 * @return array<string, mixed>|WP_Error
		 */
		public static function get_daily_pick() {
			$cache_key = 'wpphoto_mp_daily_v2';
			if ( function_exists( 'get_transient' ) ) {
				$cached = get_transient( $cache_key );
				if ( is_array( $cached ) ) {
					return $cached;
				}
			}
			$url  = self::base_url() . '/api/v1/daily';
			$data = self::request_json( 'GET', $url );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			if ( isset( $data['asset'] ) && is_array( $data['asset'] ) ) {
				$data['asset'] = self::absolutize_asset( $data['asset'] );
			}
			if ( isset( $data['today']['asset'] ) && is_array( $data['today']['asset'] ) ) {
				$data['today']['asset'] = self::absolutize_asset( $data['today']['asset'] );
			}
			if ( function_exists( 'set_transient' ) ) {
				set_transient( $cache_key, $data, 900 );
			}
			return $data;
		}

		/**
		 * Execute an HTTP JSON request using WordPress HTTP API.
		 *
		 * @param string                    $method GET or POST.
		 * @param string                    $url    Target HTTPS URL.
		 * @param array<string, mixed>|null $body   Optional JSON body.
		 * @return array<string, mixed>|WP_Error
		 */
		private static function request_json( $method, $url, $body = null ) {
			if ( self::is_offline_mode() ) {
				return new WP_Error( 'wpphoto_offline_mode', '当前站点已开启离线模式（WENPAI_OFFLINE_MODE），已暂停远端墨图图库联网查询。', array( 'status' => 503 ) );
			}
			if ( ! function_exists( 'wp_remote_request' ) ) {
				return new WP_Error( 'wpphoto_no_http', 'WordPress HTTP API 不可用。', array( 'status' => 500 ) );
			}
			$headers = array(
				'Accept'     => 'application/json',
				'User-Agent' => 'WPPhoto/' . ( defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.2.0' ) . ' (WordPress; +https://wpcy.com/photo)',
			);
			$api_key = self::get_api_key();
			if ( '' !== $api_key ) {
				$headers['X-Motu-Api-Key'] = $api_key;
			}

			$req_args = array(
				'method'  => $method,
				'timeout' => self::REQUEST_TIMEOUT_S,
				'headers' => $headers,
			);
			if ( null !== $body ) {
				$req_args['headers']['Content-Type'] = 'application/json';
				$req_args['body']                    = wp_json_encode( $body );
			}

			$response = wp_remote_request( $url, $req_args );
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			$raw  = (string) wp_remote_retrieve_body( $response );
			$json = json_decode( $raw, true );
			if ( $code < 200 || $code >= 300 ) {
				$msg = is_array( $json ) && ! empty( $json['error'] ) ? (string) $json['error'] : '墨图图库接口返回异常状态码 ' . $code;
				return new WP_Error( 'wpphoto_upstream_error', $msg, array( 'status' => $code > 0 ? $code : 502 ) );
			}
			if ( ! is_array( $json ) ) {
				return new WP_Error( 'wpphoto_invalid_json', '墨图图库返回了无法解析的数据。', array( 'status' => 502 ) );
			}
			return $json;
		}

		/**
		 * Absolutize relative preview URLs inside a search response.
		 *
		 * @param array<string, mixed> $payload Search JSON payload.
		 * @return array<string, mixed>
		 */
		private static function absolutize_items( $payload ) {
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
		private static function absolutize_asset( $asset ) {
			$base = self::base_url();
			foreach ( array( 'thumbUrl', 'previewUrl' ) as $key ) {
				if ( ! empty( $asset[ $key ] ) && is_string( $asset[ $key ] ) && '/' === $asset[ $key ][0] ) {
					$asset[ $key ] = $base . $asset[ $key ];
				}
			}
			return $asset;
		}
	}
}
