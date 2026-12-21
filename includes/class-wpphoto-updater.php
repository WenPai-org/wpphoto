<?php
/**
 * WPPhoto Self-Hosted Plugin Updater (`updates.wenpai.net` Cloud Bridge).
 *
 * Uses WordPress 5.8+ `Update URI: https://updates.wenpai.net` filter mechanism
 * (`update_plugins_updates.wenpai.net`) and `plugins_api` modal metadata when
 * running standalone without `wp-china-yes`.
 *
 * Automatically yields when `wp-china-yes` or `wpbridge` takes over updates via
 * `wenpai_updater_override` / `wpphoto_updater_override` or when another handler
 * already populated the update payload, and skips outbound requests in offline mode.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Updater', false ) ) {

	/**
	 * Lightweight standalone updater for `updates.wenpai.net/api/v1` with WPCY yield.
	 */
	class WPPhoto_Updater {

		const API_URL             = 'https://updates.wenpai.net/api/v1';
		const PLUGIN_HOME_URL     = 'https://wpcy.com/photo';
		const DEFAULT_PLUGIN_FILE = 'wpphoto/wpphoto.php';
		const DEFAULT_SLUG        = 'wpphoto';

		/** @var string */
		private $plugin_file;

		/** @var string */
		private $slug;

		/** @var string */
		private $version;

		/** @var callable|null */
		private $http_client;

		/** @var bool */
		private $hooks_registered = false;

		/**
		 * Boot singleton updater on `plugins_loaded@20` (after WPCY hooks `wenpai_updater_override`).
		 *
		 * @return self
		 */
		public static function boot() {
			$basename = defined( 'WPPHOTO_BASENAME' ) ? (string) WPPHOTO_BASENAME : self::DEFAULT_PLUGIN_FILE;
			$version  = defined( 'WPPHOTO_VERSION' ) ? (string) WPPHOTO_VERSION : '0.3.0-alpha';
			return new self( $basename, $version );
		}

		/**
		 * Constructor. Registers Update URI hooks unless overridden by WPCY / WPBridge.
		 *
		 * @param string        $plugin_file Plugin basename (e.g. `wpphoto/wpphoto.php`).
		 * @param string        $version     Current installed plugin version.
		 * @param callable|null $http_client Optional offline test HTTP transport stub.
		 */
		public function __construct( $plugin_file = self::DEFAULT_PLUGIN_FILE, $version = '0.3.0-alpha', $http_client = null ) {
			$this->plugin_file = '' !== (string) $plugin_file ? (string) $plugin_file : self::DEFAULT_PLUGIN_FILE;
			$dir               = dirname( $this->plugin_file );
			$this->slug        = ( '' !== $dir && '.' !== $dir ) ? $dir : self::DEFAULT_SLUG;
			$this->version     = (string) $version;
			$this->http_client = is_callable( $http_client ) ? $http_client : null;

			$is_overridden = false;
			if ( function_exists( 'apply_filters' ) ) {
				$is_overridden = (bool) apply_filters( 'wpphoto_updater_override', false, $this->slug );
				if ( ! $is_overridden ) {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai updater takeover hook.
					$is_overridden = (bool) apply_filters( 'wenpai_updater_override', false, $this->slug );
				}
			}

			if ( ! $is_overridden ) {
				$this->register_hooks();
			}
		}

		/**
		 * Whether standalone update filters were registered by this instance.
		 *
		 * @return bool
		 */
		public function is_registered() {
			return $this->hooks_registered;
		}

		/**
		 * Attach WordPress Update URI and plugin modal filters.
		 *
		 * @return void
		 */
		public function register_hooks() {
			if ( ! function_exists( 'add_filter' ) ) {
				return;
			}
			add_filter( 'update_plugins_updates.wenpai.net', array( $this, 'check_update' ), 10, 4 );
			add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
			$this->hooks_registered = true;
		}

		/**
		 * Handle `update_plugins_updates.wenpai.net` filter for `wpphoto` only.
		 *
		 * @param object|array|false   $update      Existing update payload.
		 * @param array<string, mixed> $plugin_data Parsed plugin header.
		 * @param string               $plugin_file Plugin basename being checked.
		 * @param array<int, string>   $locales     Active locales.
		 * @return object|array|false
		 */
		public function check_update( $update, $plugin_data, $plugin_file, $locales = array() ) {
			unset( $plugin_data, $locales );

			if ( (string) $plugin_file !== $this->plugin_file ) {
				return $update;
			}

			// Yield without duplicate HTTP request if WPCY or WPBridge already populated an update payload.
			if ( is_array( $update ) || is_object( $update ) ) {
				return $update;
			}

			if ( class_exists( 'WPPhoto_Motu_Client', false ) && WPPhoto_Motu_Client::is_offline_mode() ) {
				return $update;
			}

			$response = $this->api_request(
				'update-check',
				array(
					'plugins' => array(
						$this->plugin_file => array(
							'Version' => $this->version,
						),
					),
				)
			);

			if ( ! is_array( $response ) || empty( $response['plugins'][ $this->plugin_file ] ) || ! is_array( $response['plugins'][ $this->plugin_file ] ) ) {
				return $update;
			}

			$data           = $response['plugins'][ $this->plugin_file ];
			$remote_version = isset( $data['version'] ) ? trim( (string) $data['version'] ) : '';
			if ( '' === $remote_version || ! version_compare( $remote_version, $this->version, '>' ) ) {
				return $update;
			}

			$package = isset( $data['package'] ) ? trim( (string) $data['package'] ) : '';
			if ( '' !== $package && 0 !== strpos( $package, 'https://' ) ) {
				$package = '';
			}

			$media = self::normalize_update_assets(
				isset( $data['icons'] ) && is_array( $data['icons'] ) ? $data['icons'] : array(),
				isset( $data['url'] ) ? (string) $data['url'] : ''
			);

			return (object) array(
				'id'           => ! empty( $data['id'] ) ? (string) $data['id'] : $this->slug,
				'slug'         => ! empty( $data['slug'] ) ? (string) $data['slug'] : $this->slug,
				'plugin'       => $this->plugin_file,
				'version'      => $remote_version,
				'new_version'  => $remote_version,
				'url'          => $media['url'],
				'package'      => $package,
				'icons'        => $media['icons'],
				'banners'      => isset( $data['banners'] ) && is_array( $data['banners'] ) ? $data['banners'] : array(),
				'requires'     => isset( $data['requires'] ) ? (string) $data['requires'] : '6.0',
				'tested'       => isset( $data['tested'] ) ? (string) $data['tested'] : '7.2',
				'requires_php' => isset( $data['requires_php'] ) ? (string) $data['requires_php'] : '7.4',
			);
		}

		/**
		 * Strip unsupported SVG update icon entry and enforce canonical product URL.
		 *
		 * @param array<string, string> $icons Icon map.
		 * @param string                $url   Candidate homepage URL.
		 * @return array{icons: array<string, string>, url: string}
		 */
		public static function normalize_update_assets( array $icons, $url = '' ) {
			unset( $icons['svg'] );
			$clean_url = trim( (string) $url );
			if ( '' === $clean_url || false === strpos( $clean_url, 'wpcy.com' ) ) {
				$clean_url = self::PLUGIN_HOME_URL;
			}
			return array(
				'icons' => $icons,
				'url'   => $clean_url,
			);
		}

		/**
		 * Handle WordPress `plugins_api` details modal for `wpphoto`.
		 *
		 * @param false|object|array $result Existing result.
		 * @param string             $action API action.
		 * @param object             $args   Request arguments.
		 * @return false|object|array
		 */
		public function plugin_info( $result, $action, $args ) {
			if ( 'plugin_information' !== (string) $action || ! is_object( $args ) || ! isset( $args->slug ) || (string) $args->slug !== $this->slug ) {
				return $result;
			}

			$response = ( class_exists( 'WPPhoto_Motu_Client', false ) && WPPhoto_Motu_Client::is_offline_mode() )
				? null
				: $this->api_request( 'plugins/' . $this->slug . '/info' );

			$info = new stdClass();
			if ( is_array( $response ) && ! empty( $response['name'] ) ) {
				$media               = self::normalize_update_assets(
					isset( $response['icons'] ) && is_array( $response['icons'] ) ? $response['icons'] : array(),
					isset( $response['homepage'] ) ? (string) $response['homepage'] : ''
				);
				$dl                  = isset( $response['download_link'] ) ? trim( (string) $response['download_link'] ) : '';
				$info->name          = (string) $response['name'];
				$info->slug          = $this->slug;
				$info->version       = ! empty( $response['version'] ) ? (string) $response['version'] : $this->version;
				$info->author        = ! empty( $response['author'] ) ? (string) $response['author'] : '文派开源';
				$info->homepage      = $media['url'];
				$info->download_link = 0 === strpos( $dl, 'https://' ) ? $dl : '';
				$info->requires      = ! empty( $response['requires'] ) ? (string) $response['requires'] : '6.0';
				$info->tested        = ! empty( $response['tested'] ) ? (string) $response['tested'] : '7.2';
				$info->requires_php  = ! empty( $response['requires_php'] ) ? (string) $response['requires_php'] : '7.4';
				$info->icons         = $media['icons'];
				$info->banners       = isset( $response['banners'] ) && is_array( $response['banners'] ) ? $response['banners'] : array();
				$info->sections      = isset( $response['sections'] ) && is_array( $response['sections'] )
					? array_map( array( $this, 'sanitize_section' ), $response['sections'] )
					: array();
				$info->external      = true;
				return $info;
			}

			$info->name         = '文派图库';
			$info->slug         = $this->slug;
			$info->version      = $this->version;
			$info->author       = '文派开源';
			$info->homepage     = self::PLUGIN_HOME_URL;
			$info->requires     = '6.0';
			$info->tested       = '7.2';
			$info->requires_php = '7.4';
			$info->sections     = array(
				'description' => '文派图库（WPPhoto）：提供可商用高清配图检索入库、编辑器矢量图标、站点图标包导入、上传前压缩与防盗水印、SVG 安全过滤。',
			);
			$info->external     = true;
			return $info;
		}

		/**
		 * Call `updates.wenpai.net/api/v1` with silent failure degradation.
		 *
		 * @param string                    $endpoint Relative endpoint path.
		 * @param array<string, mixed>|null $body     Optional POST JSON body.
		 * @return array<string, mixed>|null
		 */
		private function api_request( $endpoint, $body = null ) {
			$url = self::API_URL . '/' . ltrim( (string) $endpoint, '/' );
			if ( null !== $this->http_client ) {
				$res = call_user_func( $this->http_client, $url, $body );
				return is_array( $res ) ? $res : null;
			}
			if ( ! function_exists( 'wp_remote_get' ) || ! function_exists( 'wp_remote_post' ) ) {
				return null;
			}

			$args = array(
				'timeout' => 8,
				'headers' => array(
					'Accept'     => 'application/json',
					'User-Agent' => 'WPPhoto/' . $this->version,
				),
			);
			if ( null !== $body ) {
				$args['headers']['Content-Type'] = 'application/json';
				$args['body']                    = function_exists( 'wp_json_encode' ) ? wp_json_encode( $body ) : json_encode( $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
				$response                        = wp_remote_post( $url, $args );
			} else {
				$response = wp_remote_get( $url, $args );
			}

			if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
				return null;
			}
			if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				return null;
			}
			$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			return is_array( $decoded ) ? $decoded : null;
		}

		/**
		 * Sanitize remote HTML section safely.
		 *
		 * @param mixed $text Raw section text.
		 * @return string
		 */
		private function sanitize_section( $text ) {
			if ( ! is_string( $text ) ) {
				return '';
			}
			return function_exists( 'wp_kses_post' ) ? wp_kses_post( $text ) : htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
		}
	}
}
