<?php
/**
 * REST API endpoints for live Motuicons v1 API (`api.motucloud.com/api/v1/{sets,search}`)
 * and WordPress 7.2 Core Icons Registry management (`wpphoto/v1/icons/*` & `/quota`).
 *
 * Uses transient caching (6h for `/sets`, 10m for `/search`) and `include_svg=1&vector_only=1`
 * so the browser renders crisp inline SVGs in a single request with minimal upstream load.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_REST_Icons', false ) ) {

	/**
	 * Registers `/wpphoto/v1/icons/{state,sets,search,install,remove}` and `/wpphoto/v1/quota`.
	 */
	class WPPhoto_REST_Icons {

		const REST_NAMESPACE    = 'wpphoto/v1';
		const UPSTREAM_TIMEOUT  = 4;
		const BREAKER_TRANSIENT = 'wpphoto_motu_icons_breaker_v1';
		const BREAKER_TTL_S     = 120;

		/** @var bool */
		private static $breaker_open = false;

		public static function is_upstream_breaker_open() {
			if ( self::$breaker_open ) {
				return true;
			}
			return function_exists( 'get_transient' ) && '1' === (string) get_transient( self::BREAKER_TRANSIENT );
		}

		public static function trip_upstream_breaker( $ttl = self::BREAKER_TTL_S ) {
			self::$breaker_open = true;
			if ( function_exists( 'set_transient' ) ) {
				set_transient( self::BREAKER_TRANSIENT, '1', max( 60, min( 300, (int) $ttl ) ) );
			}
		}

		public static function reset_upstream_breaker() {
			self::$breaker_open = false;
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( self::BREAKER_TRANSIENT );
			}
		}

		public static function register_hooks() {
			add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		}

		public static function register_routes() {
			register_rest_route(
				self::REST_NAMESPACE,
				'/icons/state',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_state' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/icons/sets',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_sets' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/icons/search',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_search' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/icons/install',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_install' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/icons/remove',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_remove' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/quota',
				array(
					array(
						'methods'             => WP_REST_Server::READABLE,
						'callback'            => array( __CLASS__, 'handle_get_quota' ),
						'permission_callback' => array( __CLASS__, 'can_upload' ),
					),
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => array( __CLASS__, 'handle_verify_key' ),
						'permission_callback' => array( __CLASS__, 'can_manage' ),
					),
				)
			);
		}

		public static function can_upload() {
			return current_user_can( 'upload_files' );
		}

		public static function can_manage() {
			return current_user_can( 'manage_options' );
		}

		public static function handle_state() {
			$state = WPPhoto_Icons_Registry::get_state();
			$icons = array();
			foreach ( $state['icons'] as $fqn => $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$set       = isset( $entry['set'] ) ? (string) $entry['set'] : '';
				$set_label = ! empty( $entry['set_label'] ) ? (string) $entry['set_label'] : WPPhoto_Icons_Packs::short_set_label( $set );
				$icons[]   = array(
					'name'       => (string) $fqn,
					'set'        => $set,
					'set_label'  => $set_label,
					'icon'       => isset( $entry['icon'] ) ? (string) $entry['icon'] : '',
					'collection' => isset( $entry['collection'] ) ? (string) $entry['collection'] : '',
					'label'      => isset( $entry['label'] ) ? (string) $entry['label'] : (string) $fqn,
					'svg'        => WPPhoto_Icons_Registry::get_icon_svg( (string) $fqn, array( 'size' => 24 ) ),
				);
			}

			return new WP_REST_Response(
				array(
					'core_api'   => WPPhoto_Icons_Registry::core_api_available(),
					'icons'      => $icons,
					'count'      => count( $icons ),
					'site_cap'   => WPPhoto_Icons_Registry::MAX_ICONS_SITE,
					'icon_quota' => WPPhoto_Quota::get_icon_snapshot(),
					'web_url'    => WPPhoto_Icons_Registry::MOTU_ICONS_WEB_URL,
				),
				200
			);
		}

		/**
		 * Handle `GET /wpphoto/v1/icons/sets` proxying live `api.motucloud.com/api/v1/sets` (6h cached).
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_sets( WP_REST_Request $request ) {
			if ( WPPhoto_Motu_Client::is_offline_mode() ) {
				return new WP_Error( 'wpphoto_offline_mode', __( '当前站点处于离线模式，已暂停在线图标集检索。', 'wpphoto' ), array( 'status' => 503 ) );
			}
			$limit     = max( 1, min( 50, (int) $request->get_param( 'limit' ) ?: 30 ) );
			$cache_key = 'wpphoto_motu_icon_sets_v1_' . $limit;
			$cached    = function_exists( 'get_transient' ) ? get_transient( $cache_key ) : false;
			if ( is_array( $cached ) ) {
				return new WP_REST_Response( $cached, 200 );
			}
			if ( self::is_upstream_breaker_open() ) {
				return new WP_Error( 'wpphoto_icons_upstream', __( '暂时无法连接在线图标检索服务，请稍后重试。', 'wpphoto' ), array( 'status' => 503 ) );
			}

			$url  = 'https://api.motucloud.com/api/v1/sets?limit=' . $limit;
			$resp = wp_remote_get(
				$url,
				array(
					'timeout' => self::UPSTREAM_TIMEOUT,
					'headers' => array(
						'Accept'     => 'application/json',
						'User-Agent' => 'WPPhoto/' . ( defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0' ),
					),
				)
			);
			if ( is_wp_error( $resp ) ) {
				self::trip_upstream_breaker();
				return new WP_Error( 'wpphoto_icons_upstream', __( '暂时无法连接在线图标检索服务，请稍后重试。', 'wpphoto' ), array( 'status' => 502 ) );
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			$json = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			if ( $code < 200 || $code >= 300 || ! is_array( $json ) || empty( $json['sets'] ) ) {
				if ( $code >= 500 || 0 === $code ) {
					self::trip_upstream_breaker();
				}
				return new WP_Error( 'wpphoto_icons_upstream', __( '暂时无法获取在线图标集列表，请稍后重试。', 'wpphoto' ), array( 'status' => 502 ) );
			}

			$sets = array();
			foreach ( $json['sets'] as $row ) {
				if ( ! is_array( $row ) || empty( $row['id'] ) ) {
					continue;
				}
				$sid    = WPPhoto_Icons_Registry::clean_slug( (string) $row['id'] );
				$lic    = is_array( $row['license'] ?? null ) ? (string) ( $row['license']['spdx'] ?? $row['license']['title'] ?? 'MIT' ) : 'MIT';
				$sets[] = array(
					'id'      => $sid,
					'name'    => WPPhoto_Icons_Packs::short_set_label( $sid, (string) ( $row['name'] ?? $sid ) ),
					'total'   => (int) ( $row['total'] ?? 0 ),
					'license' => sanitize_text_field( $lic ),
					'palette' => ! empty( $row['palette'] ),
				);
			}

			$payload = array(
				'sets'               => $sets,
				'total_permissive'   => (int) ( $json['pagination']['total'] ?? count( $sets ) ),
			);
			if ( function_exists( 'set_transient' ) ) {
				set_transient( $cache_key, $payload, 6 * HOUR_IN_SECONDS );
			}
			return new WP_REST_Response( $payload, 200 );
		}

		/**
		 * Handle `GET /wpphoto/v1/icons/search` proxying live `api.motucloud.com/api/v1/search?include_svg=1&vector_only=1`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_search( WP_REST_Request $request ) {
			if ( WPPhoto_Motu_Client::is_offline_mode() ) {
				return new WP_Error( 'wpphoto_offline_mode', __( '当前站点处于离线模式，已暂停在线图标检索。', 'wpphoto' ), array( 'status' => 503 ) );
			}

			$q           = sanitize_text_field( (string) $request->get_param( 'q' ) );
			$set_filter  = WPPhoto_Icons_Registry::clean_slug( (string) $request->get_param( 'set' ) );
			$stroke_mode = sanitize_key( (string) $request->get_param( 'style' ) );
			$palette     = (string) $request->get_param( 'palette' );
			$limit       = max( 1, min( 60, (int) $request->get_param( 'limit' ) ?: 60 ) );

			if ( ! in_array( $stroke_mode, array( 'outline', 'solid', 'duotone' ), true ) ) {
				$stroke_mode = '';
			}

			$raw_items = '' === $q
				? self::fetch_diverse_default_icons( $set_filter, $stroke_mode, $palette, $limit )
				: self::fetch_query_icons( $q, $set_filter, $stroke_mode, $palette, $limit );

			if ( is_wp_error( $raw_items ) ) {
				return $raw_items;
			}

			$state = WPPhoto_Icons_Registry::get_state();
			$items = array();
			foreach ( $raw_items as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$set  = WPPhoto_Icons_Registry::clean_slug( (string) ( $row['set'] ?? '' ) );
				$icon = WPPhoto_Icons_Registry::clean_slug( (string) ( $row['name'] ?? '' ) );
				if ( '' === $set || '' === $icon ) {
					continue;
				}
				$fqn      = WPPhoto_Icons_Registry::collection_slug_for_set( $set ) . '/' . $icon;
				$lic_raw  = $row['license'] ?? 'MIT';
				$lic      = is_array( $lic_raw ) ? (string) ( $lic_raw['spdx'] ?? $lic_raw['title'] ?? 'MIT' ) : (string) $lic_raw;
				$set_name = WPPhoto_Icons_Packs::short_set_label( $set, (string) ( $row['setName'] ?? '' ) );
				$svg_raw  = isset( $row['svg'] ) && is_string( $row['svg'] ) ? WPPhoto_SVG_Sanitizer::sanitize( $row['svg'] ) : '';
				$items[]  = array(
					'set'       => $set,
					'set_name'  => $set_name,
					'icon'      => $icon,
					'fqn'       => $fqn,
					'label'     => sanitize_text_field( (string) ( $row['name'] ?? $icon ) ),
					'license'   => sanitize_text_field( $lic ),
					'svg'       => is_string( $svg_raw ) ? $svg_raw : '',
					'svg_url'   => ! empty( $row['svgUrl'] ) ? esc_url_raw( (string) $row['svgUrl'] ) : ( WPPhoto_Icons_Registry::MOTU_ICONS_API_BASE . '/' . rawurlencode( $set ) . '/' . rawurlencode( $icon ) . '.svg' ),
					'installed' => isset( $state['icons'][ $fqn ] ),
				);
			}

			return new WP_REST_Response(
				array(
					'items'      => $items,
					'icon_quota' => WPPhoto_Quota::get_icon_snapshot(),
				),
				200
			);
		}

		/**
		 * Fetch a single keyword search from `api.motucloud.com/api/v1/search` (10m cached).
		 *
		 * @param string $q           Search query.
		 * @param string $set_filter  Optional set slug.
		 * @param string $stroke_mode Optional style (`outline`|`solid`|`duotone`).
		 * @param string $palette     Optional palette flag.
		 * @param int    $limit       Result limit (1..60).
		 * @return array<int, array<string, mixed>>|WP_Error
		 */
		private static function fetch_query_icons( $q, $set_filter, $stroke_mode, $palette, $limit ) {
			$query_args = array(
				'q'           => $q,
				'vector_only' => '1',
				'include_svg' => '1',
				'limit'       => (string) $limit,
			);
			if ( '' !== $set_filter && 'all' !== $set_filter ) {
				$query_args['set'] = $set_filter;
			}
			if ( '' !== $stroke_mode ) {
				$query_args['style'] = $stroke_mode;
			}
			if ( 'true' === $palette || 'false' === $palette ) {
				$query_args['palette'] = $palette;
			}

			$cache_key = 'wpphoto_motu_isearch_' . md5( wp_json_encode( $query_args ) );
			$raw_items = function_exists( 'get_transient' ) ? get_transient( $cache_key ) : false;
			if ( is_array( $raw_items ) ) {
				return $raw_items;
			}
			if ( self::is_upstream_breaker_open() ) {
				return new WP_Error( 'wpphoto_icons_upstream', __( '暂时无法连接在线图标检索服务，请稍后重试。', 'wpphoto' ), array( 'status' => 503 ) );
			}

			$url      = 'https://api.motucloud.com/api/v1/search?' . http_build_query( $query_args );
			$req_args = array(
				'timeout' => self::UPSTREAM_TIMEOUT,
				'headers' => array(
					'Accept'     => 'application/json',
					'User-Agent' => 'WPPhoto/' . ( defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0' ),
				),
			);
			$resp     = wp_remote_get( $url, $req_args );
			if ( is_wp_error( $resp ) ) {
				self::trip_upstream_breaker();
				return new WP_Error( 'wpphoto_icons_upstream', __( '暂时无法连接在线图标检索服务，请稍后重试。', 'wpphoto' ), array( 'status' => 502 ) );
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			$json = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			if ( $code < 200 || $code >= 300 || ! is_array( $json ) ) {
				if ( $code >= 500 || 0 === $code ) {
					self::trip_upstream_breaker();
				}
				return new WP_Error( 'wpphoto_icons_upstream', __( '暂时无法连接在线图标检索服务，请稍后重试。', 'wpphoto' ), array( 'status' => 502 ) );
			}
			$raw_items = isset( $json['icons'] ) && is_array( $json['icons'] ) ? $json['icons'] : array();
			if ( function_exists( 'set_transient' ) ) {
				set_transient( $cache_key, $raw_items, 10 * MINUTE_IN_SECONDS );
			}
			return $raw_items;
		}

		/**
		 * Build a diverse 6h-cached default icon showcase across 10 everyday concepts (round-robin interleaved)
		 * so the initial screen shows 60 varied UI icons (10 rows x 6 cols).
		 *
		 * @param string $set_filter  Optional set slug.
		 * @param string $stroke_mode Optional style (`outline`|`solid`|`duotone`).
		 * @param string $palette     Optional palette flag.
		 * @param int    $limit       Target icon count (default 60 = 10 rows x 6 cols).
		 * @return array<int, array<string, mixed>>|WP_Error
		 */
		private static function fetch_diverse_default_icons( $set_filter, $stroke_mode, $palette, $limit ) {
			$cache_key = 'wpphoto_motu_idefault_v2_' . md5( $set_filter . '|' . $stroke_mode . '|' . $palette . '|' . $limit );
			$cached    = function_exists( 'get_transient' ) ? get_transient( $cache_key ) : false;
			if ( is_array( $cached ) ) {
				return $cached;
			}
			if ( self::is_upstream_breaker_open() ) {
				return new WP_Error( 'wpphoto_icons_upstream', __( '暂时无法连接在线图标检索服务，请稍后重试。', 'wpphoto' ), array( 'status' => 503 ) );
			}

			$concepts = array( 'home', 'search', 'user', 'mail', 'cloud', 'star', 'settings', 'image', 'shield', 'arrow' );
			$buckets  = array();
			$per_seed = max( 6, (int) ceil( $limit / count( $concepts ) ) + 2 );
			$last_err = null;

			foreach ( $concepts as $seed ) {
				$rows = self::fetch_query_icons( $seed, $set_filter, $stroke_mode, $palette, min( 12, $per_seed ) );
				if ( is_wp_error( $rows ) ) {
					$last_err = $rows;
					break;
				}
				$buckets[] = $rows;
			}

			if ( empty( $buckets ) && is_wp_error( $last_err ) ) {
				return $last_err;
			}

			$merged = array();
			$seen   = array();
			$round  = 0;
			while ( count( $merged ) < $limit && $round < 12 ) {
				$added = false;
				foreach ( $buckets as $rows ) {
					if ( ! isset( $rows[ $round ] ) || ! is_array( $rows[ $round ] ) ) {
						continue;
					}
					$row = $rows[ $round ];
					$key = (string) ( $row['set'] ?? '' ) . '/' . (string) ( $row['name'] ?? '' );
					if ( '' === $key || isset( $seen[ $key ] ) ) {
						continue;
					}
					$seen[ $key ] = true;
					$merged[]     = $row;
					$added        = true;
					if ( count( $merged ) >= $limit ) {
						break;
					}
				}
				if ( ! $added ) {
					break;
				}
				++$round;
			}

			if ( ! empty( $merged ) && function_exists( 'set_transient' ) ) {
				set_transient( $cache_key, $merged, 6 * HOUR_IN_SECONDS );
			}
			return $merged;
		}

		public static function handle_install( WP_REST_Request $request ) {
			$set      = (string) $request->get_param( 'set' );
			$icon     = (string) $request->get_param( 'icon' );
			$label    = (string) $request->get_param( 'label' );
			$set_name = (string) $request->get_param( 'set_name' );
			$raw_kw   = $request->get_param( 'keywords' );
			$keywords = is_array( $raw_kw ) ? $raw_kw : array();
			$res      = WPPhoto_Icons_Registry::install_icon( $set, $icon, $label, $keywords, '', $set_name );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return new WP_REST_Response( $res, 201 );
		}

		public static function handle_remove( WP_REST_Request $request ) {
			$fqn = (string) $request->get_param( 'name' );
			$ok  = WPPhoto_Icons_Registry::remove_icon( $fqn );
			return new WP_REST_Response( array( 'ok' => $ok, 'name' => $fqn, 'icon_quota' => WPPhoto_Quota::get_icon_snapshot() ), 200 );
		}

		public static function handle_get_quota() {
			$remote = WPPhoto_Motu_Client::fetch_remote_quota();
			$snap   = WPPhoto_Motu_Client::get_quota_snapshot();
			if ( ! is_wp_error( $remote ) && is_array( $remote ) ) {
				$snap['key_valid'] = $remote['keyValid'] ?? null;
				$snap['key_tier']  = $remote['keyTier'] ?? null;
			}
			$snap['icon_quota'] = WPPhoto_Quota::get_icon_snapshot();
			return new WP_REST_Response( $snap, 200 );
		}

		public static function handle_verify_key( WP_REST_Request $request ) {
			$raw_key = trim( (string) $request->get_param( 'api_key' ) );
			if ( '' !== $raw_key && ( 0 !== strpos( $raw_key, 'mp_live_' ) || strlen( $raw_key ) < 16 || strlen( $raw_key ) > 96 ) ) {
				return new WP_Error( 'wpphoto_invalid_api_key', __( '请填写以 mp_live_ 开头的有效密钥或留空。', 'wpphoto' ), array( 'status' => 400 ) );
			}
			if ( '' === $raw_key ) {
				delete_option( WPPhoto_Motu_Client::OPTION_API_KEY );
			} else {
				update_option( WPPhoto_Motu_Client::OPTION_API_KEY, $raw_key, false );
			}
			$opts = get_option( WPPhoto_Admin::OPTION_KEY, array() );
			if ( is_array( $opts ) ) {
				$opts['motu_api_key'] = $raw_key;
				update_option( WPPhoto_Admin::OPTION_KEY, $opts, false );
			}
			return self::handle_get_quota();
		}
	}
}
