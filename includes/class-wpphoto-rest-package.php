<?php
/**
 * REST API endpoints for MotuCloud ZIP & batch package recognition (`wpphoto/v1/package/*`).
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_REST_Package', false ) ) {

	/**
	 * Registers `/wpphoto/v1/package/inspect` and `/wpphoto/v1/package/apply`.
	 */
	class WPPhoto_REST_Package {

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
		 * Register package inspect & apply endpoints.
		 *
		 * @return void
		 */
		public static function register_routes() {
			register_rest_route(
				self::REST_NAMESPACE,
				'/package/inspect',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_inspect' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/package/apply',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_apply' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);
		}

		/**
		 * Require `manage_options` capability for package import operations.
		 *
		 * @return bool
		 */
		public static function can_manage() {
			return current_user_can( 'manage_options' );
		}

		/**
		 * Handle `POST /wpphoto/v1/package/inspect` (multipart `.zip` or multi-file upload).
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_inspect( WP_REST_Request $request ) {
			$files      = $request->get_file_params();
			$normalized = self::normalize_uploaded_files( $files );
			if ( empty( $normalized ) ) {
				return new WP_Error( 'wpphoto_pkg_missing', __( '未收到上传文件，请重新选择 ZIP 包或图片文件。', 'wpphoto' ), array( 'status' => 400 ) );
			}
			$res = WPPhoto_Package_Importer::inspect_and_stage( $normalized );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return new WP_REST_Response( $res, 200 );
		}

		/**
		 * Handle `POST /wpphoto/v1/package/apply`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_apply( WP_REST_Request $request ) {
			$token  = sanitize_text_field( (string) $request->get_param( 'token' ) );
			$target = sanitize_key( (string) $request->get_param( 'target' ) );
			if ( ! in_array( $target, array( 'favicon', 'icons', 'media' ), true ) ) {
				$target = 'media';
			}
			$opts = array();
			if ( null !== $request->get_param( 'theme_color' ) ) {
				$opts['theme_color'] = sanitize_text_field( (string) $request->get_param( 'theme_color' ) );
			}
			if ( null !== $request->get_param( 'include_svg' ) ) {
				$opts['include_svg'] = rest_sanitize_boolean( $request->get_param( 'include_svg' ) );
			}

			$res = WPPhoto_Package_Importer::apply_staged( $token, $target, $opts );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return new WP_REST_Response( $res, 200 );
		}

		/**
		 * Flatten PHP `$_FILES` structures (`file` or `files[]`) into a clean list.
		 *
		 * @param array<string, mixed> $file_params Raw file params from `WP_REST_Request`.
		 * @return array<int, array{name:string,tmp_name:string,size:int}>
		 */
		private static function normalize_uploaded_files( array $file_params ) {
			$out = array();
			foreach ( $file_params as $entry ) {
				if ( ! is_array( $entry ) || ! isset( $entry['name'], $entry['tmp_name'] ) ) {
					continue;
				}
				if ( is_array( $entry['name'] ) ) {
					$count = count( $entry['name'] );
					for ( $i = 0; $i < $count; $i++ ) {
						$tmp = isset( $entry['tmp_name'][ $i ] ) ? (string) $entry['tmp_name'][ $i ] : '';
						if ( '' !== $tmp && is_uploaded_file( $tmp ) ) {
							$out[] = array(
								'name'     => (string) $entry['name'][ $i ],
								'tmp_name' => $tmp,
								'size'     => isset( $entry['size'][ $i ] ) ? (int) $entry['size'][ $i ] : 0,
							);
						}
					}
				} else {
					$tmp = (string) $entry['tmp_name'];
					if ( '' !== $tmp && is_uploaded_file( $tmp ) ) {
						$out[] = array(
							'name'     => (string) $entry['name'],
							'tmp_name' => $tmp,
							'size'     => isset( $entry['size'] ) ? (int) $entry['size'] : 0,
						);
					}
				}
			}
			return $out;
		}
	}
}
