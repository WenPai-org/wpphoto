<?php
/**
 * REST endpoints for WPMind visual intelligence (`wpphoto/v1/intelligence/*`)
 * and WPCY-gated site media audit (`wpphoto/v1/audit/scan`).
 *
 * @package WPPhoto
 * @since   0.4.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_REST_Intelligence', false ) ) {

	/**
	 * Registers intelligence recommendation and WPCY-gated audit routes.
	 */
	class WPPhoto_REST_Intelligence {

		const REST_NAMESPACE = 'wpphoto/v1';

		/**
		 * Hook REST route registration.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			if ( function_exists( 'add_action' ) ) {
				add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
			}
		}

		/**
		 * Register intelligence & audit REST endpoints.
		 *
		 * @return void
		 */
		public static function register_routes() {
			register_rest_route(
				self::REST_NAMESPACE,
				'/intelligence/profile',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_get_profile' ),
					'permission_callback' => array( __CLASS__, 'can_upload_files' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/intelligence/profile/refresh',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_refresh_profile' ),
					'permission_callback' => array( __CLASS__, 'can_manage_options' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/intelligence/site-picks',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_site_picks' ),
					'permission_callback' => array( __CLASS__, 'can_upload_files' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/intelligence/recommend-post',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_recommend_post' ),
					'permission_callback' => array( __CLASS__, 'can_upload_files' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/intelligence/siblings/(?P<slug>[a-z0-9-]+)',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_siblings' ),
					'permission_callback' => array( __CLASS__, 'can_upload_files' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/audit/scan',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_audit_scan' ),
					'permission_callback' => array( __CLASS__, 'can_manage_options' ),
				)
			);
		}

		/**
		 * Capability check for editors/authors.
		 *
		 * @return bool
		 */
		public static function can_upload_files() {
			return function_exists( 'current_user_can' ) && current_user_can( 'upload_files' );
		}

		/**
		 * Capability check for administrators.
		 *
		 * @return bool
		 */
		public static function can_manage_options() {
			return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
		}

		/**
		 * `GET /wpphoto/v1/intelligence/profile`.
		 *
		 * @return WP_REST_Response
		 */
		public static function handle_get_profile() {
			return new WP_REST_Response(
				array(
					'wpmind'  => WPPhoto_Mind_Bridge::status_snapshot(),
					'profile' => WPPhoto_Mind_Bridge::get_site_profile( false, false ),
					'memory'  => WPPhoto_Mind_Bridge::get_preference_summary(),
				),
				200
			);
		}

		/**
		 * `POST /wpphoto/v1/intelligence/profile/refresh`.
		 *
		 * @return WP_REST_Response
		 */
		public static function handle_refresh_profile() {
			return new WP_REST_Response(
				array(
					'wpmind'  => WPPhoto_Mind_Bridge::status_snapshot(),
					'profile' => WPPhoto_Mind_Bridge::get_site_profile( true, true ),
					'memory'  => WPPhoto_Mind_Bridge::get_preference_summary(),
				),
				200
			);
		}

		/**
		 * `GET /wpphoto/v1/intelligence/site-picks`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_site_picks( WP_REST_Request $request ) {
			if ( WPPhoto_Motu_Client::is_offline_mode() ) {
				return new WP_Error( 'wpphoto_offline', __( '当前站点处于离线模式，已暂停在线图库推荐。', 'wpphoto' ), array( 'status' => 503 ) );
			}
			$res = WPPhoto_Mind_Bridge::recommend_for_site(
				array(
					'use'     => sanitize_key( (string) $request->get_param( 'use' ) ),
					'limit'   => (int) $request->get_param( 'limit' ) > 0 ? (int) $request->get_param( 'limit' ) : 12,
					'page'    => (int) $request->get_param( 'page' ) > 0 ? (int) $request->get_param( 'page' ) : 1,
					'refresh' => rest_sanitize_boolean( $request->get_param( 'refresh' ) ),
				)
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return new WP_REST_Response( $res, 200 );
		}

		/**
		 * `POST /wpphoto/v1/intelligence/recommend-post`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_recommend_post( WP_REST_Request $request ) {
			if ( WPPhoto_Motu_Client::is_offline_mode() ) {
				return new WP_Error( 'wpphoto_offline', __( '当前站点处于离线模式，已暂停在线图库推荐。', 'wpphoto' ), array( 'status' => 503 ) );
			}
			$res = WPPhoto_Mind_Bridge::recommend_for_post(
				array(
					'title'     => sanitize_text_field( (string) $request->get_param( 'title' ) ),
					'excerpt'   => sanitize_textarea_field( (string) $request->get_param( 'excerpt' ) ),
					'slot'      => sanitize_key( (string) $request->get_param( 'slot' ) ),
					'safe_zone' => sanitize_key( (string) $request->get_param( 'safe_zone' ) ),
					'limit'     => (int) $request->get_param( 'limit' ) > 0 ? (int) $request->get_param( 'limit' ) : 6,
				)
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return new WP_REST_Response( $res, 200 );
		}

		/**
		 * `GET /wpphoto/v1/intelligence/siblings/{slug}`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_siblings( WP_REST_Request $request ) {
			if ( WPPhoto_Motu_Client::is_offline_mode() ) {
				return new WP_Error( 'wpphoto_offline', __( '当前站点处于离线模式，已暂停同系列推荐。', 'wpphoto' ), array( 'status' => 503 ) );
			}
			$slug  = (string) $request->get_param( 'slug' );
			$limit = (int) $request->get_param( 'limit' ) > 0 ? (int) $request->get_param( 'limit' ) : 6;
			$res   = WPPhoto_Mind_Recommender::get_siblings( $slug, $limit );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return new WP_REST_Response( $res, 200 );
		}

		/**
		 * `POST /wpphoto/v1/audit/scan` (strictly gated on WP-China-Yes activation).
		 *
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_audit_scan() {
			$res = WPPhoto_Site_Audit::run_scan();
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return new WP_REST_Response( $res, 200 );
		}
	}
}
