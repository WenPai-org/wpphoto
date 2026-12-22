<?php
/**
 * WPPhoto Self-Hosted Plugin Updater (`updates.wenpai.net` Cloud Bridge).
 *
 * Thin adapter delegating runtime update checks, plugin modal metadata, and
 * package integrity verification to `\WenPai\PluginCore\Updater\UpdaterClient`
 * while preserving the `WPPhoto_Updater` class signature and offline test hooks.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Updater', false ) ) {

	/**
	 * Thin adapter wrapping `WenPai\PluginCore\Updater\UpdaterClient`.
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

		/** @var \WenPai\PluginCore\Updater\UpdaterClient|null */
		private $client = null;

		/** @var bool */
		private $hooks_registered = false;

		/**
		 * Boot singleton updater on `plugins_loaded@20` (after PluginCore and WPCY hooks).
		 *
		 * @return self
		 */
		public static function boot() {
			$basename = defined( 'WPPHOTO_BASENAME' ) ? (string) WPPHOTO_BASENAME : self::DEFAULT_PLUGIN_FILE;
			$version  = defined( 'WPPHOTO_VERSION' ) ? (string) WPPHOTO_VERSION : '0.3.0';
			return new self( $basename, $version );
		}

		/**
		 * Constructor. Delegates to UpdaterClient unless yielded via override filters.
		 *
		 * @param string        $plugin_file Plugin basename (e.g. `wpphoto/wpphoto.php`).
		 * @param string        $version     Current installed plugin version.
		 * @param callable|null $http_client Optional offline test HTTP transport stub.
		 */
		public function __construct( $plugin_file = self::DEFAULT_PLUGIN_FILE, $version = '0.3.0', $http_client = null ) {
			$this->plugin_file = '' !== (string) $plugin_file ? (string) $plugin_file : self::DEFAULT_PLUGIN_FILE;
			$dir               = dirname( $this->plugin_file );
			$this->slug        = ( '' !== $dir && '.' !== $dir ) ? $dir : self::DEFAULT_SLUG;
			$this->version     = (string) $version;
			$this->http_client = is_callable( $http_client ) ? $http_client : null;

			$this->ensure_core_loaded();
			$this->client = $this->build_core_client();

			if ( ! $this->is_overridden() ) {
				$this->register_hooks();
			}
		}

		/**
		 * Return the underlying PluginCore UpdaterClient when booted.
		 *
		 * @return \WenPai\PluginCore\Updater\UpdaterClient|null
		 */
		public function get_client() {
			return $this->client;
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
		 * Attach WordPress Update URI, plugins_api, and integrity verification hooks.
		 *
		 * @return void
		 */
		public function register_hooks() {
			if ( $this->hooks_registered || ! function_exists( 'add_filter' ) ) {
				return;
			}
			add_filter( 'update_plugins_updates.wenpai.net', array( $this, 'check_update' ), 10, 4 );
			add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );

			if ( null !== $this->client ) {
				$guard = $this->client->get_integrity_guard();
				add_filter( 'upgrader_pre_download', array( $guard, 'enforce_pre_download' ), 1, 4 );
				add_filter( 'upgrader_pre_download', array( $guard, 'verify_final_download' ), PHP_INT_MAX, 4 );
				if ( function_exists( 'add_action' ) ) {
					add_action( 'upgrader_process_complete', array( $this->client, 'on_upgrader_complete' ), 10, 2 );
				}
			}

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
			if ( (string) $plugin_file !== $this->plugin_file || is_array( $update ) || is_object( $update ) ) {
				return $update;
			}
			if ( class_exists( 'WPPhoto_Motu_Client', false ) && WPPhoto_Motu_Client::is_offline_mode() ) {
				return $update;
			}

			if ( null !== $this->client && null === $this->http_client ) {
				$data = is_array( $plugin_data ) ? $plugin_data : array();
				if ( ! isset( $data['Version'] ) ) {
					$data['Version'] = $this->version;
				}
				return $this->client->check_update(
					$update,
					$data,
					(string) $plugin_file,
					is_array( $locales ) ? $locales : array()
				);
			}

			$response = $this->legacy_api_request(
				'update-check',
				array(
					'plugins' => array(
						$this->plugin_file => array(
							'Version' => $this->version,
						),
					),
				)
			);

			if ( ! is_array( $response ) || empty( $response['plugins'][ $this->plugin_file ] ) ) {
				return $update;
			}

			$data        = $response['plugins'][ $this->plugin_file ];
			$new_version = isset( $data['version'] ) ? trim( (string) $data['version'] ) : '';
			if ( '' === $new_version || ! version_compare( $new_version, $this->version, '>' ) ) {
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
				'id'           => isset( $data['id'] ) ? (string) $data['id'] : self::DEFAULT_SLUG,
				'slug'         => isset( $data['slug'] ) ? (string) $data['slug'] : $this->slug,
				'plugin'       => $this->plugin_file,
				'version'      => $new_version,
				'new_version'  => $new_version,
				'url'          => $media['url'],
				'package'      => $package,
				'icons'        => $media['icons'],
				'banners'      => isset( $data['banners'] ) && is_array( $data['banners'] ) ? $data['banners'] : array(),
				'requires'     => isset( $data['requires'] ) ? (string) $data['requires'] : '6.0',
				'tested'       => isset( $data['tested'] ) ? (string) $data['tested'] : '6.9',
				'requires_php' => isset( $data['requires_php'] ) ? (string) $data['requires_php'] : '7.4',
			);
		}

		/**
		 * Normalize icon entries (strip broken SVG keys) and enforce canonical product URL.
		 *
		 * @param array<string, string> $icons Icon map.
		 * @param string                $url   Candidate product URL.
		 * @return array{icons: array<string, string>, url: string}
		 */
		public static function normalize_update_assets( array $icons, $url = '' ) {
			if ( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) ) {
				return \WenPai\PluginCore\Updater\UpdaterClient::normalize_update_assets( $icons, (string) $url, self::PLUGIN_HOME_URL );
			}
			unset( $icons['svg'] );
			$url = trim( (string) $url );
			if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
				$url = self::PLUGIN_HOME_URL;
			}
			return array(
				'icons' => $icons,
				'url'   => $url,
			);
		}

		/**
		 * Handle WordPress `plugins_api` details modal request for `wpphoto`.
		 *
		 * @param false|object|array $result Current filter result.
		 * @param string             $action API action name.
		 * @param object             $args   Query arguments.
		 * @return false|object|array
		 */
		public function plugin_info( $result, $action, $args ) {
			if ( 'plugin_information' !== (string) $action || ! is_object( $args ) || empty( $args->slug ) || (string) $args->slug !== $this->slug ) {
				return $result;
			}
			if ( is_object( $result ) || is_array( $result ) ) {
				return $result;
			}

			if ( null !== $this->client && null === $this->http_client ) {
				return $this->client->plugin_info( $result, (string) $action, $args );
			}

			$response = null;
			if ( ! class_exists( 'WPPhoto_Motu_Client', false ) || ! WPPhoto_Motu_Client::is_offline_mode() ) {
				$response = $this->legacy_api_request( 'plugins/' . $this->slug . '/info' );
			}

			$info = new stdClass();
			if ( is_array( $response ) && ! empty( $response['name'] ) ) {
				$media               = self::normalize_update_assets(
					isset( $response['icons'] ) && is_array( $response['icons'] ) ? $response['icons'] : array(),
					isset( $response['homepage'] ) ? (string) $response['homepage'] : ''
				);
				$info->name          = (string) $response['name'];
				$info->slug          = $this->slug;
				$info->version       = isset( $response['version'] ) ? (string) $response['version'] : $this->version;
				$info->author        = isset( $response['author'] ) ? (string) $response['author'] : '文派开源';
				$info->homepage      = $media['url'];
				$info->requires      = isset( $response['requires'] ) ? (string) $response['requires'] : '6.0';
				$info->tested        = isset( $response['tested'] ) ? (string) $response['tested'] : '6.9';
				$info->requires_php  = isset( $response['requires_php'] ) ? (string) $response['requires_php'] : '7.4';
				$info->download_link = isset( $response['download_link'] ) ? (string) $response['download_link'] : '';
				$info->icons         = $media['icons'];
				$info->sections      = array();
				if ( isset( $response['sections'] ) && is_array( $response['sections'] ) ) {
					foreach ( $response['sections'] as $key => $value ) {
						$info->sections[ (string) $key ] = $this->sanitize_section( $value );
					}
				}
				$info->external = true;
				return $info;
			}

			$info->name         = '文派图库';
			$info->slug         = $this->slug;
			$info->version      = $this->version;
			$info->author       = '文派开源';
			$info->homepage     = self::PLUGIN_HOME_URL;
			$info->requires     = '6.0';
			$info->tested       = '6.9';
			$info->requires_php = '7.4';
			$info->sections     = array(
				'description' => '文派图库（WPPhoto）：提供可商用高清配图检索入库、编辑器矢量图标、站点图标包导入、上传前压缩与防盗水印、SVG 安全过滤。',
			);
			$info->external     = true;
			return $info;
		}

		/**
		 * Defensively include vendored PluginCore loader if not yet loaded.
		 *
		 * @return void
		 */
		private function ensure_core_loaded() {
			if ( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) ) {
				return;
			}
			if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
				return;
			}
			$core_loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
			if ( is_readable( $core_loader ) ) {
				require_once $core_loader;
			}
		}

		/**
		 * Instantiate PluginCore UpdaterClient when available.
		 *
		 * @return \WenPai\PluginCore\Updater\UpdaterClient|null
		 */
		private function build_core_client() {
			if ( ! class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) ) {
				return null;
			}
			$options = array(
				'slug'            => $this->slug,
				'home_url'        => self::PLUGIN_HOME_URL,
				'api_url'         => self::API_URL,
				'override_filter' => 'wpphoto_updater_override',
			);
			if ( defined( 'WPPHOTO_DIR' ) ) {
				$options['plugins_root'] = dirname( rtrim( (string) WPPHOTO_DIR, '/\\' ) );
			}
			return new \WenPai\PluginCore\Updater\UpdaterClient( $this->plugin_file, $this->version, $options );
		}

		/**
		 * Check per-plugin and global updater override filters.
		 *
		 * @return bool
		 */
		private function is_overridden() {
			if ( ! function_exists( 'apply_filters' ) ) {
				return false;
			}
			if ( (bool) apply_filters( 'wpphoto_updater_override', false, $this->slug, $this->plugin_file ) ) {
				return true;
			}
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai updater takeover hook.
			return (bool) apply_filters( 'wenpai_updater_override', false, $this->slug, $this->plugin_file );
		}

		/**
		 * Legacy test-stub transport path used only when a test injects $http_client.
		 *
		 * @param string                    $endpoint Endpoint path.
		 * @param array<string, mixed>|null $body     Optional POST JSON payload.
		 * @return array<string, mixed>|null
		 */
		private function legacy_api_request( $endpoint, $body = null ) {
			if ( null === $this->http_client ) {
				return null;
			}
			$url = self::API_URL . '/' . ltrim( (string) $endpoint, '/' );
			$res = call_user_func( $this->http_client, $url, $body );
			return is_array( $res ) ? $res : null;
		}

		/**
		 * Sanitize remote modal HTML section text.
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
