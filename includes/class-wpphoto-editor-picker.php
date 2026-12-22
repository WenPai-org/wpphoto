<?php
/**
 * Block Editor & Media Library direct MotuPhotos Picker integration for WPPhoto.
 *
 * Strictly skips loading when `WENPAI_OFFLINE_MODE` is enabled or the current
 * user lacks `upload_files`.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Editor_Picker', false ) ) {

	/**
	 * Enqueues the MotuPhotos modal picker in Gutenberg and the Media Library.
	 */
	class WPPhoto_Editor_Picker {

		/**
		 * Guard against duplicate asset registration in the same request.
		 *
		 * @var bool
		 */
		private static $enqueued = false;

		/**
		 * Register editor and media modal enqueue hooks.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor_assets' ) );
			add_action( 'wp_enqueue_media', array( __CLASS__, 'enqueue_media_assets' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_upload_screen_assets' ) );
		}

		/**
		 * Build localized configuration payload for `wpphoto-editor-picker.js`.
		 *
		 * @return array<string, mixed>
		 */
		public static function build_config() {
			$picker  = WPPhoto_Motu_Client::build_picker_config();
			$gallery = WPPhoto_Motu_Client::get_settings();
			$display = WPPhoto_WPCY_Bridge::display_meta();

			return array(
				'offline'        => ! empty( $picker['offline'] ),
				'pickerUrl'      => (string) $picker['picker_url'],
				'motuBaseUrl'    => WPPhoto_Motu_Client::base_url(),
				'restBase'       => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'wpphoto/v1' ) ) : '/wp-json/wpphoto/v1',
				'restNonce'      => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
				'defaultVariant' => (string) $gallery['default_variant'],
				'commercialSafe' => ! empty( $gallery['commercial_safe_only'] ),
				'hideLinks'      => ! empty( $display['hide_links'] ),
				'quota'          => WPPhoto_Motu_Client::get_quota_snapshot(),
				'wpmind'         => class_exists( 'WPPhoto_Mind_Bridge', false ) ? WPPhoto_Mind_Bridge::status_snapshot() : array( 'ready' => false, 'installed' => false ),
				'brand'          => $display['brand'],
				'buttonLabel'    => sprintf(
					/* translators: %s: plugin display brand name. */
					__( '从%s选图', 'wpphoto' ),
					$display['brand']
				),
			);
		}

		/**
		 * Enqueue picker assets for the Gutenberg block editor.
		 *
		 * @return void
		 */
		public static function enqueue_editor_assets() {
			self::enqueue_shared( true );
		}

		/**
		 * Enqueue picker assets whenever WordPress Media Library scripts load.
		 *
		 * @return void
		 */
		public static function enqueue_media_assets() {
			if ( ! is_admin() ) {
				return;
			}
			self::enqueue_shared( false );
		}

		/**
		 * Enqueue picker assets on `upload.php` even in classic list mode (`?mode=list`),
		 * where WordPress does not invoke `wp_enqueue_media()`.
		 *
		 * @param string $hook Current admin screen hook suffix.
		 * @return void
		 */
		public static function enqueue_upload_screen_assets( $hook ) {
			if ( 'upload.php' !== (string) $hook ) {
				return;
			}
			self::enqueue_shared( false );
		}

		/**
		 * Shared guarded enqueue helper.
		 *
		 * @param bool $is_block_editor Whether invoked from `enqueue_block_editor_assets`.
		 * @return void
		 */
		private static function enqueue_shared( $is_block_editor ) {
			if ( self::$enqueued ) {
				return;
			}
			if ( WPPhoto_Motu_Client::is_offline_mode() ) {
				return;
			}
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'upload_files' ) ) {
				return;
			}

			$ver = defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0';
			$url = defined( 'WPPHOTO_URL' ) ? rtrim( WPPHOTO_URL, '/' ) : '';
			if ( '' === $url ) {
				return;
			}

			wp_enqueue_style(
				'wpphoto-editor-picker',
				$url . '/assets/css/wpphoto-editor-picker.css',
				array(),
				$ver
			);

			$deps = $is_block_editor ? array( 'wp-element', 'wp-data', 'wp-blocks' ) : array();
			wp_enqueue_script(
				'wpphoto-editor-picker',
				$url . '/assets/js/wpphoto-editor-picker.js',
				$deps,
				$ver,
				true
			);
			wp_localize_script( 'wpphoto-editor-picker', 'wpphotoPickerConfig', self::build_config() );
			if ( class_exists( 'WPPhoto_Mind_Bridge', false ) && wpphoto_is_wpmind_active() ) {
				wp_enqueue_script(
					'wpphoto-editor-ai',
					$url . '/assets/js/wpphoto-editor-ai.js',
					array( 'wpphoto-editor-picker' ),
					$ver,
					true
				);
			}
			self::$enqueued = true;
		}
	}
}
