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

require_once __DIR__ . '/class-wpphoto-motu-mapper.php';
require_once __DIR__ . '/class-wpphoto-discover-cache.php';
require_once __DIR__ . '/class-wpphoto-quota.php';

if ( ! class_exists( 'WPPhoto_Motu_Client', false ) ) {

	/**
	 * Read-only search & metadata client for MotuCloud Photos.
	 */
	class WPPhoto_Motu_Client {

		const DEFAULT_BASE_URL  = 'https://photos.motucloud.com';
		const OPTION_API_KEY    = 'wpphoto_motu_api_key';
		const OPTION_SETTINGS   = 'wpphoto_gallery_settings';
		const DAILY_CACHE_KEY   = 'wpphoto_mp_daily_v2';
		const DAILY_CACHE_TTL   = 43200;
		const DAILY_CRON_HOOK   = 'wpphoto_daily_pick_refresh';
		const CACHE_TTL_SECONDS = 1800;
		const REQUEST_TIMEOUT_S = 12;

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
			$offline = ( defined( 'WENPAI_OFFLINE_MODE' ) && (bool) WENPAI_OFFLINE_MODE )
				|| ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && (bool) WP_HTTP_BLOCK_EXTERNAL );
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
				'default_variant'      => 'preview_1280',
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
			$allowed_variants = array( 'preview_1280', 'preview_1920', 'original' );
			$variant          = isset( $saved['default_variant'] ) && in_array( $saved['default_variant'], $allowed_variants, true )
				? $saved['default_variant']
				: 'preview_1280';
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
			$parts = parse_url( trim( (string) $url ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- CLI test compatible.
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

		public static function build_download_filename( $slug, $ext = 'webp', $suffix = '' ) {
			return WPPhoto_Motu_Mapper::build_download_filename( $slug, $ext, $suffix );
		}
		public static function resolve_preview_url( $preview_url, $variant = 'preview_1920' ) {
			return WPPhoto_Motu_Mapper::resolve_preview_url( $preview_url, $variant );
		}
		public static function build_picker_config( $args = array(), $base = '' ) {
			return WPPhoto_Motu_Mapper::build_picker_config( $args, $base );
		}
		public static function build_search_url( $args = array(), $base = '' ) {
			return WPPhoto_Motu_Mapper::build_search_url( $args, $base );
		}
		public static function extract_attachment_metadata( $asset, $options = array() ) {
			return WPPhoto_Motu_Mapper::extract_attachment_metadata( $asset, $options );
		}

		/**
		 * Search MotuCloud Photos via WordPress HTTP API with 5-minute transient caching.
		 *
		 * @param array<string, mixed> $args Search filters.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function search( $args = array() ) {
			$is_default = WPPhoto_Discover_Cache::is_default_query( is_array( $args ) ? $args : array() );
			$safe_flag  = ! isset( $args['commercialSafe'] ) || ( true === $args['commercialSafe'] || '1' === (string) $args['commercialSafe'] || 'true' === strtolower( (string) $args['commercialSafe'] ) );
			$disc       = $is_default ? WPPhoto_Discover_Cache::get( $safe_flag ) : null;
			if ( $is_default && empty( $args['force_refresh'] ) && is_array( $disc ) && ! empty( $disc['fresh'] ) && ! empty( $disc['items'] ) ) {
				return array( 'items' => $disc['items'], 'cached' => true );
			}
			$url       = self::build_search_url( $args );
			$cache_key = 'wpphoto_mp_s_' . md5( $url );
			if ( empty( $args['force_refresh'] ) && function_exists( 'get_transient' ) ) {
				$cached = get_transient( $cache_key );
				if ( is_array( $cached ) ) {
					if ( $is_default && ! empty( $cached['items'] ) && is_array( $cached['items'] ) ) {
						WPPhoto_Discover_Cache::put( $cached['items'], $safe_flag );
					}
					return $cached;
				}
			}

			$data = self::request_json( 'GET', $url );
			if ( is_wp_error( $data ) ) {
				if ( $is_default && is_array( $disc ) && ! empty( $disc['items'] ) ) {
					return array( 'items' => $disc['items'], 'cached' => true, 'stale' => true );
				}
				return $data;
			}
			$data = WPPhoto_Motu_Mapper::absolutize_items( $data );
			if ( $is_default && ! empty( $data['items'] ) && is_array( $data['items'] ) ) {
				WPPhoto_Discover_Cache::put( $data['items'], $safe_flag );
			}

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
				return new WP_Error( 'wpphoto_invalid_slug', __( '暂时无法识别该图片标识，请重新选择图片。', 'wpphoto' ), array( 'status' => 400 ) );
			}
			$url  = self::base_url() . '/api/v1/photos/' . rawurlencode( $clean );
			$data = self::request_json( 'GET', $url );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			if ( isset( $data['asset'] ) && is_array( $data['asset'] ) ) {
				$data['asset'] = WPPhoto_Motu_Mapper::absolutize_asset( $data['asset'] );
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

		public static function client_tier_header() { return WPPhoto_Quota::client_tier_header(); }
		public static function get_quota_snapshot() { return WPPhoto_Quota::get_snapshot(); }
		public static function record_hd_usage( $server_cap = null, $server_remaining = null ) { return WPPhoto_Quota::record_usage( $server_cap, $server_remaining ); }

		/**
		 * Query live quota & API key validity from `GET /api/v1/quota`.
		 *
		 * @return array<string, mixed>|WP_Error
		 */
		public static function fetch_remote_quota() {
			$url  = self::base_url() . '/api/v1/quota?_t=' . time();
			$data = self::request_json( 'GET', $url );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			if ( isset( $data['dailyCap'], $data['dailyRemaining'] ) ) {
				self::record_hd_usage( (int) $data['dailyCap'], (int) $data['dailyRemaining'] );
			}
			return $data;
		}

		/**
		 * Request a short-lived signed download ticket (`POST /api/v1/downloads`).
		 *
		 * @param string $slug    Photo slug.
		 * @param string $variant Download variant (`original` | `preview_1920` | `preview_1280` | `thumb_480`).
		 * @return array<string, mixed>|WP_Error
		 */
		public static function request_download_ticket( $slug, $variant = 'preview_1920' ) {
			$clean = self::sanitize_slug( $slug );
			if ( '' === $clean ) {
				return new WP_Error( 'wpphoto_invalid_slug', __( '暂时无法识别该图片标识，请重新选择图片。', 'wpphoto' ), array( 'status' => 400 ) );
			}
			$allowed      = array( 'thumb_480', 'preview_1280', 'preview_1920', 'original' );
			$safe_variant = in_array( $variant, $allowed, true ) ? $variant : 'preview_1920';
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

		public static function register_daily_cron() {
			if ( ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action( self::DAILY_CRON_HOOK, array( __CLASS__, 'cron_refresh_daily_pick' ) );
			if ( ! self::is_offline_mode() && function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( self::DAILY_CRON_HOOK ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY_CRON_HOOK );
			}
		}

		public static function cron_refresh_daily_pick() {
			if ( ! self::is_offline_mode() ) {
				self::get_daily_pick( true );
				WPPhoto_Discover_Cache::warm( true );
			}
		}

		public static function get_cached_daily_pick() {
			$cached = function_exists( 'get_transient' ) ? get_transient( self::DAILY_CACHE_KEY ) : false;
			return is_array( $cached ) ? $cached : null;
		}

		public static function get_daily_pick( $force_refresh = false ) {
			if ( ! $force_refresh && function_exists( 'get_transient' ) ) {
				$cached = get_transient( self::DAILY_CACHE_KEY );
				if ( is_array( $cached ) ) {
					return $cached;
				}
			}
			$data = self::request_json( 'GET', self::base_url() . '/api/v1/daily' );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			if ( isset( $data['asset'] ) && is_array( $data['asset'] ) ) {
				$data['asset'] = WPPhoto_Motu_Mapper::absolutize_asset( $data['asset'] );
			}
			if ( isset( $data['today']['asset'] ) && is_array( $data['today']['asset'] ) ) {
				$data['today']['asset'] = WPPhoto_Motu_Mapper::absolutize_asset( $data['today']['asset'] );
			}
			if ( function_exists( 'set_transient' ) ) {
				set_transient( self::DAILY_CACHE_KEY, $data, self::DAILY_CACHE_TTL );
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
		public static function request_json( $method, $url, $body = null ) {
			if ( self::is_offline_mode() ) {
				return new WP_Error( 'wpphoto_offline_mode', __( '暂时无法连接在线图库，请先关闭站点离线模式后再试。', 'wpphoto' ), array( 'status' => 503 ) );
			}
			if ( WPPhoto_Discover_Cache::is_backoff_open() ) {
				return new WP_Error( 'wpphoto_network_backoff', __( '暂时无法连接在线图库服务，请稍后重试。', 'wpphoto' ), array( 'status' => 503 ) );
			}
			if ( ! function_exists( 'wp_remote_request' ) ) {
				return new WP_Error( 'wpphoto_no_http', __( '暂时无法发起网络请求，请检查服务器网络配置。', 'wpphoto' ), array( 'status' => 500 ) );
			}
			$headers = array(
				'Accept'           => 'application/json',
				'User-Agent'       => 'WPPhoto/' . ( defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0' ) . ' (WordPress; +https://wpcy.com/photo)',
				'X-WPPhoto-Client' => self::client_tier_header(),
			);
			$api_key = self::get_api_key();
			if ( '' !== $api_key ) {
				$headers['X-Motu-Api-Key'] = $api_key;
			} elseif ( function_exists( 'apply_filters' ) ) {
				// Reserved WenPai Passport derived short-lived signer (`wenpai_sign_cloud_request`).
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite cloud signing contract.
				$cloud_token = apply_filters(
					'wenpai_sign_cloud_request',
					'',
					array(
						'scope'  => 'motu:photos',
						'target' => self::base_url(),
					)
				);
				if ( is_string( $cloud_token ) && '' !== trim( $cloud_token ) ) {
					$headers['X-Wenpai-Cloud-Token'] = trim( $cloud_token );
				}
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
				WPPhoto_Discover_Cache::trip_backoff();
				return $response;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			$raw  = (string) wp_remote_retrieve_body( $response );
			$json = json_decode( $raw, true );

			$hdr_limit = wp_remote_retrieve_header( $response, 'x-motu-quota-daily-limit' );
			$hdr_rem   = wp_remote_retrieve_header( $response, 'x-motu-quota-daily-remaining' );
			if ( '' !== (string) $hdr_limit && '' !== (string) $hdr_rem ) {
				self::record_hd_usage( (int) $hdr_limit, (int) $hdr_rem );
			}

			if ( $code < 200 || $code >= 300 ) {
				$msg  = is_array( $json ) && ! empty( $json['error'] )
					? sanitize_text_field( (string) $json['error'] )
					: __( '暂时无法连接在线图库服务，请稍后重试。', 'wpphoto' );
				$data = array( 'status' => $code > 0 ? $code : 502 );
				if ( is_array( $json ) && ! empty( $json['quotaExceeded'] ) ) {
					$data['quotaExceeded']    = true;
					$data['fallbackThumbUrl'] = isset( $json['fallbackThumbUrl'] ) ? (string) $json['fallbackThumbUrl'] : '';
					$data['webUrl']           = isset( $json['webUrl'] ) ? (string) $json['webUrl'] : '';
					$data['dailyCap']         = isset( $json['dailyCap'] ) ? (int) $json['dailyCap'] : 0;
					$data['dailyRemaining']   = isset( $json['dailyRemaining'] ) ? (int) $json['dailyRemaining'] : 0;
				}
				return new WP_Error( 'wpphoto_upstream_error', $msg, $data );
			}
			if ( ! is_array( $json ) ) {
				return new WP_Error(
					'wpphoto_invalid_json',
					__( '暂时无法读取图库返回内容，请稍后重试。', 'wpphoto' ),
					array( 'status' => 502 )
				);
			}
			return $json;
		}
	}
}
