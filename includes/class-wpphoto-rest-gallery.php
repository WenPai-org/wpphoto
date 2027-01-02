<?php
/**
 * REST endpoints for MotuCloud Photos search, collection browsing, zero-hotlink
 * local Media Library import, browser-processed local batch upload, and gallery
 * settings (`wpphoto/v1/*`).
 *
 * @package WPPhoto
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_REST_Gallery', false ) ) {

	/**
	 * Registers `wpphoto/v1/{search,collections,daily,picker-config,import,upload-local,settings}` routes.
	 */
	class WPPhoto_REST_Gallery {

		const REST_NAMESPACE    = 'wpphoto/v1';
		const MAX_LOCAL_BYTES   = 10485760; // 10 MB per browser-processed image.

		/**
		 * Hook REST route registration.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		}

		/**
		 * Register all gallery & local batch upload REST routes.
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
				'/upload-local',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_upload_local' ),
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
		 * Permission check for media search, import, and local batch upload endpoints.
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
				'safeZone'       => sanitize_key( (string) $request->get_param( 'safeZone' ) ),
				'textColor'      => sanitize_key( (string) $request->get_param( 'textColor' ) ),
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
				return new WP_Error( $result->get_error_code(), self::friendly_network_error( $result ), $result->get_error_data() );
			}
			return new WP_REST_Response( $result, 200 );
		}

		/** Handle `GET /wpphoto/v1/collections`. */
		public static function handle_collections( WP_REST_Request $request ) {
			$raw_limit = (int) $request->get_param( 'limit' );
			$limit     = $raw_limit > 0 ? $raw_limit : 30;
			$result    = WPPhoto_Motu_Client::list_collections( $limit );
			if ( is_wp_error( $result ) ) {
				return new WP_Error( $result->get_error_code(), self::friendly_network_error( $result ), $result->get_error_data() );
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
				$safe_msg = self::friendly_network_error( $result );
				return new WP_REST_Response(
					array(
						'available' => false,
						'today'     => null,
						'code'      => $result->get_error_code(),
						'message'   => $safe_msg,
					),
					200
				);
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
		 * Handle `POST /wpphoto/v1/upload-local` for Tab 4 in-admin browser batch workbench.
		 *
		 * Accepts a base64 `data_url` (or `svg_markup`) + `filename`, enforces binary
		 * image validation (`getimagesizefromstring`) or SVG dual-gate sanitization,
		 * and writes the file directly into the WordPress Media Library.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_upload_local( WP_REST_Request $request ) {
			$raw_name = sanitize_file_name( (string) $request->get_param( 'filename' ) );
			if ( '' === $raw_name ) {
				$raw_name = 'wpphoto-processed.webp';
			}
			$svg_raw  = $request->get_param( 'svg_markup' );
			$data_url = $request->get_param( 'data_url' );

			$bytes     = '';
			$mime_type = '';
			$ext       = '';

			if ( is_string( $svg_raw ) && '' !== trim( $svg_raw ) ) {
				if ( ! WPPhoto_SVG_Upload::user_can_upload_svg() ) {
					return new WP_Error(
						'wpphoto_svg_forbidden',
						__( '暂时无法保存 SVG 矢量图，请联系管理员开启角色权限。', 'wpphoto' ),
						array( 'status' => 403 )
					);
				}
				$clean_svg = WPPhoto_SVG_Sanitizer::sanitize_or_error( $svg_raw );
				if ( is_wp_error( $clean_svg ) ) {
					return $clean_svg;
				}
				$bytes     = $clean_svg;
				$mime_type = 'image/svg+xml';
				$ext       = 'svg';
			} elseif ( is_string( $data_url ) && preg_match( '/^data:(image\/(?:webp|png|jpeg));base64,([A-Za-z0-9+\/=]+)$/', $data_url, $m ) ) {
				$claimed_mime = strtolower( $m[1] );
				$decoded      = base64_decode( $m[2], true );
				if ( ! is_string( $decoded ) || '' === $decoded ) {
					return new WP_Error(
						'wpphoto_decode_failed',
						__( '暂时无法解析图片内容，请重新选择图片处理。', 'wpphoto' ),
						array( 'status' => 400 )
					);
				}
				if ( strlen( $decoded ) > self::MAX_LOCAL_BYTES ) {
					return new WP_Error(
						'wpphoto_file_too_large',
						__( '暂时无法保存超过 10 MB 的单张图片，请调低尺寸或画质后再试。', 'wpphoto' ),
						array( 'status' => 400 )
					);
				}
				if ( 'image/webp' === $claimed_mime && ! wpphoto_host_supports_webp() ) {
					return new WP_Error(
						'wpphoto_webp_unsupported',
						__( '当前主机暂不支持生成 WebP 缩略图，请改选图片压缩模式后重试。', 'wpphoto' ),
						array( 'status' => 400 )
					);
				}
				if ( function_exists( 'getimagesizefromstring' ) ) {
					$info = @getimagesizefromstring( $decoded ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) || empty( $info['mime'] ) ) {
						return new WP_Error(
							'wpphoto_invalid_image',
							__( '暂时无法验证图片尺寸信息，请检查原图是否损坏。', 'wpphoto' ),
							array( 'status' => 400 )
						);
					}
					$detected_mime = strtolower( (string) $info['mime'] );
					if ( ! in_array( $detected_mime, array( 'image/webp', 'image/png', 'image/jpeg' ), true ) ) {
						return new WP_Error(
							'wpphoto_disallowed_mime',
							__( '暂时无法保存该图片格式，仅支持 JPEG、PNG 与 WebP。', 'wpphoto' ),
							array( 'status' => 400 )
						);
					}
					$mime_type = $detected_mime;
				} else {
					$mime_type = $claimed_mime;
				}
				$ext_map = array(
					'image/webp' => 'webp',
					'image/png'  => 'png',
					'image/jpeg' => 'jpg',
				);
				$ext     = isset( $ext_map[ $mime_type ] ) ? $ext_map[ $mime_type ] : 'jpg';
				$bytes   = $decoded;
			} else {
				return new WP_Error(
					'wpphoto_missing_payload',
					__( '暂时无法读取处理后的图片数据，请先选择本地图片。', 'wpphoto' ),
					array( 'status' => 400 )
				);
			}

			$stem     = pathinfo( $raw_name, PATHINFO_FILENAME );
			$stem     = '' !== $stem ? sanitize_file_name( $stem ) : 'wpphoto-image';
			$filename = $stem . '.' . $ext;

			$upload = wp_upload_bits( $filename, null, $bytes );
			if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
				return new WP_Error(
					'wpphoto_upload_failed',
					! empty( $upload['error'] ) ? sanitize_text_field( (string) $upload['error'] ) : __( '暂时无法写入媒体库目录，请检查上传目录权限。', 'wpphoto' ),
					array( 'status' => 500 )
				);
			}

			$title         = sanitize_text_field( (string) $request->get_param( 'title' ) );
			$title         = '' !== $title ? $title : $stem;
			$attachment_id = wp_insert_attachment(
				array(
					'post_mime_type' => $mime_type,
					'post_title'     => $title,
					'post_content'   => '',
					'post_status'    => 'inherit',
				),
				$upload['file']
			);
			if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
				return new WP_Error(
					'wpphoto_attachment_failed',
					__( '暂时无法创建媒体库附件记录，请稍后重试。', 'wpphoto' ),
					array( 'status' => 500 )
				);
			}

			if ( 'image/svg+xml' !== $mime_type ) {
				if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
					require_once ABSPATH . 'wp-admin/includes/image.php';
				}
				$metadata = wp_generate_attachment_metadata( (int) $attachment_id, $upload['file'] );
				if ( is_array( $metadata ) ) {
					wp_update_attachment_metadata( (int) $attachment_id, $metadata );
				}
			}

			$wpsss_state = WPPhoto_WPCY_Bridge::attachment_wpsss_state( (int) $attachment_id );
			$wpsss_info  = WPPhoto_WPCY_Bridge::wpsss_status();
			return new WP_REST_Response(
				array(
					'ok'              => true,
					'attachment_id'   => (int) $attachment_id,
					'url'             => esc_url_raw( (string) $upload['url'] ),
					'edit_url'        => function_exists( 'get_edit_post_link' ) ? esc_url_raw( (string) get_edit_post_link( (int) $attachment_id, 'raw' ) ) : '',
					'filename'        => $filename,
					'wpsss_offloaded' => ! empty( $wpsss_state['offloaded'] ),
					'wpsss_driver'    => (string) $wpsss_info['driver_label'],
				),
				201
			);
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
				} elseif ( 0 === strpos( $trimmed, 'mp_live_' ) && strlen( $trimmed ) >= 16 && strlen( $trimmed ) <= 96 ) {
					update_option( WPPhoto_Motu_Client::OPTION_API_KEY, $trimmed, false );
				} else {
					return new WP_Error(
						'wpphoto_invalid_api_key',
						__( '暂时无法保存密钥，请填写以 mp_live_ 开头的有效密钥或留空。', 'wpphoto' ),
						array( 'status' => 400 )
					);
				}
			}

			return self::handle_get_settings();
		}

		public static function friendly_network_error( $error ) {
			if ( ! is_wp_error( $error ) ) {
				return __( '暂时无法连接在线图库服务，请检查服务器网络或稍后重试。', 'wpphoto' );
			}
			$code = (string) $error->get_error_code();
			$msg  = trim( (string) $error->get_error_message() );
			if ( 'http_request_failed' === $code || '' === $msg || 1 === preg_match( '/(cURL error|SSL|timed out|Could not resolve|Connection refused|HTTP\/\d|Failed to connect)/i', $msg ) || 1 !== preg_match( '/\p{Han}/u', $msg ) ) {
				return __( '暂时无法连接在线图库服务，请检查服务器网络或稍后重试。', 'wpphoto' );
			}
			return sanitize_text_field( $msg );
		}
	}
}
