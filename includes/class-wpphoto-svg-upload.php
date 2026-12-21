<?php
/**
 * SVG Dual-Gate Upload Runtime Hooks for WPPhoto.
 *
 * Enforces:
 * 1. Settings gate (`svg_upload_enabled` + `svg_allowed_roles`).
 * 2. Hard security boundary: guests, subscribers, and contributors are ALWAYS denied.
 * 3. Server-side PHP DOMDocument allowlist sanitization (`WPPhoto_SVG_Sanitizer`)
 *    on every uploaded `.svg` file before WordPress moves it into uploads/.
 *
 * Safe to load in standalone CLI smoke tests (`WPPHOTO_TESTING`).
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_SVG_Upload', false ) ) {

	/**
	 * Role-gated SVG MIME and upload prefilter sanitizer.
	 */
	class WPPhoto_SVG_Upload {

		/**
		 * Configurable roles permitted to hold SVG upload privileges.
		 *
		 * @var string[]
		 */
		private static $configurable_roles = array( 'administrator', 'editor', 'author' );

		/**
		 * Roles permanently barred from SVG uploads regardless of settings.
		 *
		 * @var string[]
		 */
		private static $never_allowed_roles = array( 'subscriber', 'contributor' );

		/**
		 * Register WordPress upload MIME, filetype, and prefilter hooks.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			add_filter( 'upload_mimes', array( __CLASS__, 'filter_upload_mimes' ) );
			add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'filter_filetype_and_ext' ), 10, 5 );
			add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'filter_upload_prefilter' ) );
		}

		/**
		 * Determine whether a user is allowed to upload sanitized SVG files.
		 *
		 * Guests, subscribers, contributors, and roles absent from `svg_allowed_roles`
		 * are strictly denied even when `svg_upload_enabled` is true.
		 *
		 * @param object|array|null          $user    Optional user object (`ID`, `roles`) or null for current user.
		 * @param array<string, mixed>|null  $options Optional settings override for deterministic testing.
		 * @return bool
		 */
		public static function user_can_upload_svg( $user = null, $options = null ) {
			$opts = is_array( $options )
				? $options
				: ( class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::get_all_options() : array() );

			$enabled = ! array_key_exists( 'svg_upload_enabled', $opts ) || ! empty( $opts['svg_upload_enabled'] );
			if ( ! $enabled ) {
				return false;
			}

			if ( null === $user && function_exists( 'wp_get_current_user' ) ) {
				$user = wp_get_current_user();
			}

			$user_id = 0;
			$roles   = array();
			if ( is_object( $user ) ) {
				$user_id = isset( $user->ID ) ? (int) $user->ID : 0;
				$roles   = isset( $user->roles ) && is_array( $user->roles ) ? $user->roles : array();
			} elseif ( is_array( $user ) ) {
				$user_id = isset( $user['ID'] ) ? (int) $user['ID'] : 0;
				$roles   = isset( $user['roles'] ) && is_array( $user['roles'] ) ? $user['roles'] : array();
			}

			// Guests and role-less users are permanently denied.
			if ( $user_id <= 0 || empty( $roles ) ) {
				return false;
			}

			$raw_allowed = array_key_exists( 'svg_allowed_roles', $opts ) && is_array( $opts['svg_allowed_roles'] )
				? $opts['svg_allowed_roles']
				: array( 'administrator' );

			$allowed = array();
			foreach ( $raw_allowed as $role ) {
				$clean = strtolower( trim( (string) $role ) );
				if ( in_array( $clean, self::$configurable_roles, true ) && ! in_array( $clean, self::$never_allowed_roles, true ) ) {
					$allowed[] = $clean;
				}
			}

			if ( empty( $allowed ) ) {
				return false;
			}

			$can = false;
			foreach ( $roles as $role ) {
				$clean = strtolower( trim( (string) $role ) );
				if ( in_array( $clean, self::$never_allowed_roles, true ) ) {
					continue;
				}
				if ( in_array( $clean, $allowed, true ) ) {
					$can = true;
					break;
				}
			}

			if ( $can && function_exists( 'apply_filters' ) ) {
				$can = (bool) apply_filters( 'wpphoto_user_can_upload_svg', $can, $user );
			}

			return $can;
		}

		/**
		 * Allow `image/svg+xml` MIME only for authorized users; remove otherwise.
		 *
		 * @param array<string, string> $mimes Allowed MIME types.
		 * @return array<string, string>
		 */
		public static function filter_upload_mimes( $mimes ) {
			if ( ! is_array( $mimes ) ) {
				$mimes = array();
			}

			if ( self::user_can_upload_svg() ) {
				$mimes['svg'] = 'image/svg+xml';
			} else {
				unset( $mimes['svg'], $mimes['svgz'] );
			}

			return $mimes;
		}

		/**
		 * Confirm `.svg` filetype and extension for authorized uploads when XML begins cleanly.
		 *
		 * @param array<string, mixed> $data      Filetype data (`ext`, `type`, `proper_filename`).
		 * @param string               $file      Full path to the temporary file.
		 * @param string               $filename  Uploaded filename.
		 * @param array<string,string> $mimes     Allowed MIME types.
		 * @param string               $real_mime Detected real MIME type (WP 5.1+).
		 * @return array<string, mixed>
		 */
		public static function filter_filetype_and_ext( $data, $file, $filename, $mimes = array(), $real_mime = '' ) {
			unset( $mimes, $real_mime );
			if ( ! is_array( $data ) ) {
				return $data;
			}

			$ext = strtolower( (string) pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
			if ( 'svg' !== $ext ) {
				return $data;
			}

			if ( ! self::user_can_upload_svg() ) {
				$data['ext']  = false;
				$data['type'] = false;
				return $data;
			}

			if ( is_string( $file ) && '' !== $file && is_readable( $file ) ) {
				$raw = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( ! is_string( $raw ) || false === stripos( $raw, '<svg' ) ) {
					$data['ext']  = false;
					$data['type'] = false;
					return $data;
				}
			}

			$data['ext']             = 'svg';
			$data['type']            = 'image/svg+xml';
			$data['proper_filename'] = (string) $filename;
			return $data;
		}

		/**
		 * Sanitize uploaded SVG XML via PHP DOMDocument allowlist before saving to uploads.
		 *
		 * @param array<string, mixed>      $file    Single element from `$_FILES`.
		 * @param object|array|null         $user    Optional user override (for testing).
		 * @param array<string, mixed>|null $options Optional settings override (for testing).
		 * @return array<string, mixed>
		 */
		public static function filter_upload_prefilter( $file, $user = null, $options = null ) {
			if ( ! is_array( $file ) ) {
				return $file;
			}

			$name = isset( $file['name'] ) ? (string) $file['name'] : '';
			$type = isset( $file['type'] ) ? strtolower( (string) $file['type'] ) : '';
			$ext  = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );

			if ( 'svg' !== $ext && 'image/svg+xml' !== $type ) {
				return $file;
			}

			if ( ! self::user_can_upload_svg( $user, $options ) ) {
				$file['error'] = '当前用户角色不允许上传 SVG 矢量图，请联系管理员在文派图库设置中授权。';
				return $file;
			}

			$tmp = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
			if ( '' === $tmp || ! is_readable( $tmp ) ) {
				$file['error'] = '无法读取上传的 SVG 临时文件。';
				return $file;
			}

			$raw = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
				$file['error'] = '上传的 SVG 文件为空，已拒绝入库。';
				return $file;
			}

			$sanitized = WPPhoto_SVG_Sanitizer::sanitize_or_error( $raw );
			if ( ( function_exists( 'is_wp_error' ) && is_wp_error( $sanitized ) ) || ! is_string( $sanitized ) || '' === trim( $sanitized ) ) {
				$file['error'] = 'SVG 文件格式无效或包含禁止的脚本与外部结构，已拦截上传。';
				return $file;
			}

			$written = file_put_contents( $tmp, $sanitized ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false === $written ) {
				$file['error'] = '写入净化后的 SVG 文件失败，请检查服务器临时目录权限。';
				return $file;
			}

			$file['size'] = strlen( $sanitized );
			$file['type'] = 'image/svg+xml';
			return $file;
		}
	}
}
