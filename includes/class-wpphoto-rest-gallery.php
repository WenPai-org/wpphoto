<?php
/**
 * REST endpoints for MotuCloud Photos search, collection browsing, zero-hotlink
 * local Media Library import, and gallery settings (`wpphoto/v1/*`).
 *
 * @package WPPhoto
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_REST_Gallery', false ) ) {

	/**
	 * Registers `wpphoto/v1/{search,collections,import,settings}` routes.
	 */
	class WPPhoto_REST_Gallery {

		const REST_NAMESPACE = 'wpphoto/v1';

		/**
		 * Hook REST route registration.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		}

		/**
		 * Register all gallery REST routes.
		 *
		 * @return void
		 */
		public static function register_routes() {
			register_rest_route(
				self::REST_NAMESPACE,
				'/search',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_search' ),
					'permission_callback' => array( __CLASS__, 'can_upload_files' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/collections',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_collections' ),
					'permission_callback' => array( __CLASS__, 'can_upload_files' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/daily',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_daily' ),
					'permission_callback' => array( __CLASS__, 'can_upload_files' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/picker-config',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_picker_config' ),
					'permission_callback' => array( __CLASS__, 'can_upload_files' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/import',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_import' ),
					'permission_callback' => array( __CLASS__, 'can_upload_files' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/settings',
				array(
					array(
						'methods'             => WP_REST_Server::READABLE,
						'callback'            => array( __CLASS__, 'handle_get_settings' ),
						'permission_callback' => array( __CLASS__, 'can_manage_options' ),
					),
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => array( __CLASS__, 'handle_save_settings' ),
						'permission_callback' => array( __CLASS__, 'can_manage_options' ),
					),
				)
			);
		}

		/**
		 * Permission check for media search & import endpoints.
		 *
		 * @return bool
		 */
		public static function can_upload_files() {
			return current_user_can( 'upload_files' );
		}

		/**
		 * Permission check for plugin settings endpoints.
		 *
		 * @return bool
		 */
		public static function can_manage_options() {
			return current_user_can( 'manage_options' );
		}

		/**
		 * Handle `GET /wpphoto/v1/search`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_search( WP_REST_Request $request ) {
			$raw_limit = (int) $request->get_param( 'limit' );
			$raw_page  = (int) $request->get_param( 'page' );
			$args      = array(
				'q'              => sanitize_text_field( (string) $request->get_param( 'q' ) ),
				'category'       => sanitize_key( (string) $request->get_param( 'category' ) ),
				'aspect'         => sanitize_text_field( (string) $request->get_param( 'aspect' ) ),
				'tone'           => sanitize_key( (string) $request->get_param( 'tone' ) ),
				'color'          => sanitize_text_field( (string) $request->get_param( 'color' ) ),
				'collection'     => sanitize_title( (string) $request->get_param( 'collection' ) ),
				'season'         => sanitize_text_field( (string) $request->get_param( 'season' ) ),
				'timeOfDay'      => sanitize_text_field( (string) $request->get_param( 'timeOfDay' ) ),
				'use'            => sanitize_key( (string) $request->get_param( 'use' ) ),
				'sort'           => sanitize_key( (string) $request->get_param( 'sort' ) ),
				'commercialSafe' => null !== $request->get_param( 'commercialSafe' )
					? rest_sanitize_boolean( $request->get_param( 'commercialSafe' ) )
					: ! empty( WPPhoto_Motu_Client::get_settings()['commercial_safe_only'] ),
				'limit'          => $raw_limit > 0 ? $raw_limit : 18,
				'page'           => $raw_page > 0 ? $raw_page : 1,
			);
			if ( null !== $request->get_param( 'minIndex' ) && is_numeric( $request->get_param( 'minIndex' ) ) ) {
				$args['minIndex'] = (float) $request->get_param( 'minIndex' );
			}

			$result = WPPhoto_Motu_Client::search( $args );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			return new WP_REST_Response( $result, 200 );
		}

		/**
		 * Handle `GET /wpphoto/v1/collections`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_collections( WP_REST_Request $request ) {
			$raw_limit = (int) $request->get_param( 'limit' );
			$limit     = $raw_limit > 0 ? $raw_limit : 30;
			$result    = WPPhoto_Motu_Client::list_collections( $limit );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			return new WP_REST_Response( $result, 200 );
		}

		/**
		 * Handle `GET /wpphoto/v1/daily`.
		 *
		 * @since 0.3.0-alpha
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_daily() {
			$result = WPPhoto_Motu_Client::get_daily_pick();
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			return new WP_REST_Response( $result, 200 );
		}

		/**
		 * Handle `GET /wpphoto/v1/picker-config`.
		 *
		 * @since 0.3.0-alpha
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response
		 */
		public static function handle_picker_config( WP_REST_Request $request ) {
			$args = array();
			if ( null !== $request->get_param( 'use' ) ) {
				$args['use'] = sanitize_key( (string) $request->get_param( 'use' ) );
			}
			if ( null !== $request->get_param( 'theme' ) ) {
				$args['theme'] = sanitize_key( (string) $request->get_param( 'theme' ) );
			}
			$config               = WPPhoto_Motu_Client::build_picker_config( $args );
			$config['import_url'] = rest_url( self::REST_NAMESPACE . '/import' );
			$config['rest_nonce'] = wp_create_nonce( 'wp_rest' );
			return new WP_REST_Response( $config, 200 );
		}

		/**
		 * Handle `POST /wpphoto/v1/import`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_import( WP_REST_Request $request ) {
			$slug = (string) $request->get_param( 'slug' );
			$args = array();
			if ( null !== $request->get_param( 'variant' ) ) {
				$args['variant'] = sanitize_key( (string) $request->get_param( 'variant' ) );
			}
			if ( null !== $request->get_param( 'include_attribution' ) ) {
				$args['include_attribution'] = rest_sanitize_boolean( $request->get_param( 'include_attribution' ) );
			}
			if ( null !== $request->get_param( 'reuse_existing' ) ) {
				$args['reuse_existing'] = rest_sanitize_boolean( $request->get_param( 'reuse_existing' ) );
			}
			if ( null !== $request->get_param( 'post_id' ) ) {
				$args['post_id'] = max( 0, (int) $request->get_param( 'post_id' ) );
			}

			$imported = WPPhoto_Media_Importer::import_by_slug( $slug, $args );
			if ( is_wp_error( $imported ) ) {
				return $imported;
			}
			return new WP_REST_Response( $imported, ! empty( $imported['reused'] ) ? 200 : 201 );
		}

		/**
		 * Handle `GET /wpphoto/v1/settings`.
		 *
		 * @return WP_REST_Response
		 */
		public static function handle_get_settings() {
			$settings = WPPhoto_Motu_Client::get_settings();
			$api_key  = WPPhoto_Motu_Client::get_api_key();
			return new WP_REST_Response(
				array(
					'settings'       => $settings,
					'api_key_set'    => '' !== $api_key,
					'api_key_masked' => WPPhoto_Motu_Client::mask_api_key( $api_key ),
					'wpsss_active'   => wpphoto_is_wpsss_active(),
				),
				200
			);
		}

		/**
		 * Handle `POST /wpphoto/v1/settings`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_save_settings( WP_REST_Request $request ) {
			$current = WPPhoto_Motu_Client::get_settings();
			if ( null !== $request->get_param( 'default_variant' ) ) {
				$v = sanitize_key( (string) $request->get_param( 'default_variant' ) );
				if ( in_array( $v, array( 'preview_1920', 'preview_1280', 'original' ), true ) ) {
					$current['default_variant'] = $v;
				}
			}
			if ( null !== $request->get_param( 'commercial_safe_only' ) ) {
				$current['commercial_safe_only'] = rest_sanitize_boolean( $request->get_param( 'commercial_safe_only' ) );
			}
			if ( null !== $request->get_param( 'cybercdn_reveal' ) ) {
				$current['cybercdn_reveal'] = rest_sanitize_boolean( $request->get_param( 'cybercdn_reveal' ) );
			}
			if ( null !== $request->get_param( 'include_attribution' ) ) {
				$current['include_attribution'] = rest_sanitize_boolean( $request->get_param( 'include_attribution' ) );
			}
			if ( null !== $request->get_param( 'reuse_existing' ) ) {
				$current['reuse_existing'] = rest_sanitize_boolean( $request->get_param( 'reuse_existing' ) );
			}
			update_option( WPPhoto_Motu_Client::OPTION_SETTINGS, $current, false );

			$raw_key = $request->get_param( 'api_key' );
			if ( is_string( $raw_key ) ) {
				$trimmed = trim( $raw_key );
				if ( '' === $trimmed ) {
					delete_option( WPPhoto_Motu_Client::OPTION_API_KEY );
				} elseif ( 0 === strpos( $trimmed, 'mp_live_' ) && strlen( $trimmed ) >= 24 && strlen( $trimmed ) <= 96 ) {
					update_option( WPPhoto_Motu_Client::OPTION_API_KEY, $trimmed, false );
				} else {
					return new WP_Error( 'wpphoto_invalid_api_key', 'API Key 需以 mp_live_ 开头。', array( 'status' => 400 ) );
				}
			}

			return self::handle_get_settings();
		}
	}
}
