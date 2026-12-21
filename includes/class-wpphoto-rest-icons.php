<?php
/**
 * REST API endpoints for WordPress 7.2 Icons API library management (`wpphoto/v1/icons/*`).
 *
 * Allows administrators to search commercial-safe icons from `api.motucloud.com`,
 * install individual icons or curated packs into `WP_Icons_Registry`, and uninstall
 * unused icons without touching the filesystem manually.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_REST_Icons', false ) ) {

	/**
	 * Registers `wpphoto/v1/icons/{state,search,install,remove,pack}` routes.
	 */
	class WPPhoto_REST_Icons {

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
		 * Register icon library management endpoints.
		 *
		 * @return void
		 */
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
				'/icons/pack',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_pack' ),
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

		/**
		 * Require `upload_files` capability for read-only quota status.
		 *
		 * @return bool
		 */
		public static function can_upload() {
			return current_user_can( 'upload_files' );
		}

		/**
		 * Require `manage_options` capability for mutating site-wide WP 7.2 icon collections.
		 *
		 * @return bool
		 */
		public static function can_manage() {
			return current_user_can( 'manage_options' );
		}

		/**
		 * Handle `GET /wpphoto/v1/icons/state`.
		 *
		 * @return WP_REST_Response
		 */
		public static function handle_state() {
			$state  = WPPhoto_Icons_Registry::get_state();
			$limits = WPPhoto_Icons_Registry::get_limits();
			$icons  = array();
			foreach ( $state['icons'] as $fqn => $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$icons[] = array(
					'name'       => (string) $fqn,
					'set'        => isset( $entry['set'] ) ? (string) $entry['set'] : '',
					'icon'       => isset( $entry['icon'] ) ? (string) $entry['icon'] : '',
					'collection' => isset( $entry['collection'] ) ? (string) $entry['collection'] : '',
					'label'      => isset( $entry['label'] ) ? (string) $entry['label'] : (string) $fqn,
					'svg'        => WPPhoto_Icons_Registry::get_icon_svg( (string) $fqn, array( 'size' => 24 ) ),
				);
			}

			return new WP_REST_Response(
				array(
					'core_api'   => WPPhoto_Icons_Registry::core_api_available(),
					'packs'      => $state['packs'],
					'icons'      => $icons,
					'count'      => count( $icons ),
					'limits'     => $limits,
					'web_url'    => WPPhoto_Icons_Registry::MOTU_ICONS_WEB_URL,
				),
				200
			);
		}

		/**
		 * Handle `GET /wpphoto/v1/icons/search?q=...` proxying `api.motucloud.com/api/v1/search`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_search( WP_REST_Request $request ) {
			$q          = sanitize_text_field( (string) $request->get_param( 'q' ) );
			$set_filter = WPPhoto_Icons_Registry::clean_slug( (string) $request->get_param( 'set' ) );
			$limit      = max( 1, min( 32, (int) $request->get_param( 'limit' ) ?: 20 ) );
			$state      = WPPhoto_Icons_Registry::get_state();

			// When search query is empty, return curated starter icons for the chosen set immediately.
			if ( '' === $q ) {
				$packs = WPPhoto_Icons_Registry::curated_packs();
				$items = array();
				foreach ( $packs as $slug => $pack ) {
					if ( '' !== $set_filter && 'all' !== $set_filter && $slug !== $set_filter ) {
						continue;
					}
					foreach ( $pack['icons'] as $icon_slug => $meta ) {
						$fqn     = $pack['collection'] . '/' . $icon_slug;
						$items[] = array(
							'set'       => $slug,
							'set_name'  => ucfirst( 'ri' === $slug ? 'Remix' : ( 'ph' === $slug ? 'Phosphor' : $slug ) ),
							'icon'      => $icon_slug,
							'fqn'       => $fqn,
							'label'     => (string) ( $meta['label'] ?? $icon_slug ),
							'license'   => (string) ( $pack['license'] ?? 'MIT' ),
							'svg_url'   => WPPhoto_Icons_Registry::MOTU_ICONS_API_BASE . '/' . rawurlencode( $slug ) . '/' . rawurlencode( $icon_slug ) . '.svg',
							'installed' => isset( $state['icons'][ $fqn ] ),
						);
						if ( count( $items ) >= $limit ) {
							break 2;
						}
					}
				}
				return new WP_REST_Response( array( 'items' => $items, 'source' => 'curated' ), 200 );
			}

			if ( WPPhoto_Motu_Client::is_offline_mode() ) {
				return new WP_Error( 'wpphoto_offline_mode', __( '当前站点处于离线模式，已暂停在线图标检索。', 'wpphoto' ), array( 'status' => 503 ) );
			}

			$url = 'https://api.motucloud.com/api/v1/search?q=' . rawurlencode( $q ) . '&limit=' . $limit;
			if ( '' !== $set_filter && 'all' !== $set_filter ) {
				$url .= '&set=' . rawurlencode( $set_filter );
			}
			$resp = wp_remote_get(
				$url,
				array(
					'timeout' => 10,
					'headers' => array(
						'Accept'     => 'application/json',
						'User-Agent' => 'WPPhoto/' . ( defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0-alpha' ),
					),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			$json = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			if ( $code < 200 || $code >= 300 || ! is_array( $json ) ) {
				return new WP_Error( 'wpphoto_icons_upstream', __( '暂时无法连接在线图标检索服务，请稍后重试。', 'wpphoto' ), array( 'status' => 502 ) );
			}

			$raw_items = isset( $json['icons'] ) && is_array( $json['icons'] )
				? $json['icons']
				: ( isset( $json['items'] ) && is_array( $json['items'] ) ? $json['items'] : array() );
			$items     = array();
			foreach ( $raw_items as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$set  = WPPhoto_Icons_Registry::clean_slug( (string) ( $row['set'] ?? $row['prefix'] ?? '' ) );
				$icon = WPPhoto_Icons_Registry::clean_slug( (string) ( $row['name'] ?? $row['icon'] ?? '' ) );
				if ( '' === $set || '' === $icon ) {
					continue;
				}
				$fqn     = WPPhoto_Icons_Registry::collection_slug_for_set( $set ) . '/' . $icon;
				$lic_raw = $row['license'] ?? 'MIT';
				$lic     = is_array( $lic_raw ) ? (string) ( $lic_raw['spdx'] ?? $lic_raw['title'] ?? 'MIT' ) : (string) $lic_raw;
				$svg_url = ! empty( $row['svgUrl'] ) ? esc_url_raw( (string) $row['svgUrl'] ) : ( WPPhoto_Icons_Registry::MOTU_ICONS_API_BASE . '/' . rawurlencode( $set ) . '/' . rawurlencode( $icon ) . '.svg' );
				$items[] = array(
					'set'       => $set,
					'set_name'  => sanitize_text_field( (string) ( $row['setName'] ?? ucfirst( $set ) ) ),
					'icon'      => $icon,
					'fqn'       => $fqn,
					'label'     => sanitize_text_field( (string) ( $row['title'] ?? $row['label'] ?? $icon ) ),
					'license'   => sanitize_text_field( $lic ),
					'svg_url'   => $svg_url,
					'installed' => isset( $state['icons'][ $fqn ] ),
				);
			}

			return new WP_REST_Response( array( 'items' => $items, 'source' => 'remote' ), 200 );
		}

		/**
		 * Handle `POST /wpphoto/v1/icons/install`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_install( WP_REST_Request $request ) {
			$set      = (string) $request->get_param( 'set' );
			$icon     = (string) $request->get_param( 'icon' );
			$label    = (string) $request->get_param( 'label' );
			$raw_kw   = $request->get_param( 'keywords' );
			$keywords = is_array( $raw_kw ) ? $raw_kw : array();
			$res      = WPPhoto_Icons_Registry::install_icon( $set, $icon, $label, $keywords );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return new WP_REST_Response( $res, 201 );
		}

		/**
		 * Handle `POST /wpphoto/v1/icons/remove`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response
		 */
		public static function handle_remove( WP_REST_Request $request ) {
			$fqn = (string) $request->get_param( 'name' );
			$ok  = WPPhoto_Icons_Registry::remove_icon( $fqn );
			return new WP_REST_Response( array( 'ok' => $ok, 'name' => $fqn ), 200 );
		}

		/**
		 * Handle `POST /wpphoto/v1/icons/pack`.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle_pack( WP_REST_Request $request ) {
			$pack   = (string) $request->get_param( 'pack' );
			$enable = rest_sanitize_boolean( $request->get_param( 'enable' ) );
			$res    = WPPhoto_Icons_Registry::toggle_pack( $pack, $enable );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			return new WP_REST_Response( $res, 200 );
		}

		/**
		 * Handle `GET /wpphoto/v1/quota`.
		 *
		 * @return WP_REST_Response
		 */
		public static function handle_get_quota() {
			$remote = WPPhoto_Motu_Client::fetch_remote_quota();
			$snap   = WPPhoto_Motu_Client::get_quota_snapshot();
			if ( ! is_wp_error( $remote ) && is_array( $remote ) ) {
				$snap['key_valid'] = $remote['keyValid'] ?? null;
				$snap['key_tier']  = $remote['keyTier'] ?? null;
			}
			return new WP_REST_Response( $snap, 200 );
		}

		/**
		 * Handle `POST /wpphoto/v1/quota` to save and verify an `mp_live_` key inline.
		 *
		 * @param WP_REST_Request $request REST request.
		 * @return WP_REST_Response|WP_Error
		 */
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
