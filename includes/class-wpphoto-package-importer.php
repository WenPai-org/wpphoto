<?php
/**
 * MotuCloud online tool ZIP & batch asset recognizer/importer for WPPhoto.
 *
 * Recognizes downloaded ZIP packages from `motucloud.com/{favicon,svg,tuya,webp,mark,resize}/`
 * and `icons.motucloud.com`, as well as direct image/SVG uploads:
 * - `favicon_kit`: extracts 512px PNG, vector `favicon.svg`, and `site.webmanifest` theme color
 * - `svg_pack`: sanitizes & registers SVGs into WordPress 7.2 Core Icons API or Media Library
 * - `media_pack`: batch-imports WebP/JPEG/PNG assets into Media Library (triggering WPSSS sync)
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

require_once __DIR__ . '/class-wpphoto-package-applier.php';

if ( ! class_exists( 'WPPhoto_Package_Importer', false ) ) {

	/**
	 * Safely inspects, stages, classifies, and applies MotuCloud ZIP & batch file packages.
	 */
	class WPPhoto_Package_Importer {

		const MAX_FILES_PER_ZIP = 50;
		const MAX_FILE_BYTES    = 8388608;  // 8 MB per entry.
		const MAX_TOTAL_BYTES   = 41943040; // 40 MB total uncompressed.
		const STAGE_TTL_SEC     = 1200;     // 20 minutes.

		/**
		 * Return max files processed per single ZIP drop (technical PHP memory/timeout guard;
		 * web-exported ZIP imports are unrestricted across all tiers).
		 *
		 * @return int
		 */
		public static function max_files_per_import() {
			return self::MAX_FILES_PER_ZIP;
		}

		/**
		 * Resolve non-web temporary staging base directory outside public `uploads/`.
		 *
		 * @return string
		 */
		public static function stage_base_dir() {
			$tmp = function_exists( 'get_temp_dir' ) ? (string) get_temp_dir() : sys_get_temp_dir();
			return rtrim( $tmp, '/\\' ) . '/wpphoto-tmp';
		}

		/**
		 * Extract, sanitize, classify, and stage a ZIP file or list of uploaded files.
		 *
		 * @param array<int, array{name:string,tmp_name:string,size?:int}> $uploaded_files Normalized file entries.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function inspect_and_stage( array $uploaded_files ) {
			self::cleanup_expired_stages();

			if ( empty( $uploaded_files ) ) {
				return new WP_Error( 'wpphoto_pkg_empty', __( '请选择墨图导出的 ZIP 压缩包或本地图片文件。', 'wpphoto' ), array( 'status' => 400 ) );
			}

			$entries   = array();
			$pkg_name  = '';
			$max_files = self::max_files_per_import();

			foreach ( $uploaded_files as $f ) {
				$name = isset( $f['name'] ) ? basename( (string) $f['name'] ) : '';
				$tmp  = isset( $f['tmp_name'] ) ? (string) $f['tmp_name'] : '';
				if ( '' === $name || '' === $tmp || ! is_readable( $tmp ) ) {
					continue;
				}
				if ( '' === $pkg_name ) {
					$pkg_name = $name;
				}
				$ext = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
				if ( 'zip' === $ext ) {
					$zip_entries = self::extract_zip_entries( $tmp );
					if ( is_wp_error( $zip_entries ) ) {
						return $zip_entries;
					}
					$entries = array_merge( $entries, $zip_entries );
				} elseif ( self::is_allowed_ext( $ext ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading uploaded temp file.
					$bytes = (string) file_get_contents( $tmp );
					if ( strlen( $bytes ) > 0 && strlen( $bytes ) <= self::MAX_FILE_BYTES ) {
						$entries[] = array(
							'name'  => sanitize_file_name( $name ),
							'ext'   => $ext,
							'bytes' => $bytes,
						);
					}
				}
			}

			if ( empty( $entries ) ) {
				return new WP_Error( 'wpphoto_pkg_no_valid_files', __( '未在文件中识别出支持的图片、矢量图标或站点图标包内容。', 'wpphoto' ), array( 'status' => 400 ) );
			}

			$classification = self::classify_entries( $entries, $pkg_name );
			$pkg_type       = $classification['type'];
			$is_favicon     = 'favicon_kit' === $pkg_type;

			// Favicon kit counts as 1 logical kit even though it contains 8–9 sizes.
			$truncated = false;
			$total_raw = count( $entries );
			if ( ! $is_favicon && $total_raw > $max_files ) {
				$entries   = array_slice( $entries, 0, $max_files );
				$truncated = true;
			}

			$token = 'pkg_' . substr( md5( uniqid( 'wpphoto', true ) ), 0, 16 );
			$base  = self::stage_base_dir();
			$dir   = $base . '/' . $token;
			if ( ! is_dir( $dir ) ) {
				if ( function_exists( 'wp_mkdir_p' ) ) {
					wp_mkdir_p( $dir );
				} else {
					@mkdir( $dir, 0755, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
			}
			if ( is_dir( $base ) ) {
				if ( ! file_exists( $base . '/.htaccess' ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
					@file_put_contents( $base . '/.htaccess', "Deny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				if ( ! file_exists( $base . '/index.php' ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
					@file_put_contents( $base . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
			}

			$staged_items = array();
			$seen_names   = array();
			foreach ( $entries as $idx => $entry ) {
				$payload_bytes = $entry['bytes'];
				if ( 'svg' === $entry['ext'] ) {
					$clean_svg = WPPhoto_SVG_Sanitizer::sanitize( $payload_bytes );
					if ( ! is_string( $clean_svg ) || '' === trim( $clean_svg ) ) {
						continue;
					}
					$payload_bytes = $clean_svg;
				}
				$fname = self::unique_safe_name( $entry['name'], $seen_names );
				$seen_names[ $fname ] = true;
				$dest  = $dir . '/' . $fname;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Staging sanitized package file.
				file_put_contents( $dest, $payload_bytes );

				$w = 0;
				$h = 0;
				if ( in_array( $entry['ext'], array( 'png', 'jpg', 'jpeg', 'webp' ), true ) && function_exists( 'getimagesizefromstring' ) ) {
					$dim = @getimagesizefromstring( $payload_bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( is_array( $dim ) ) {
						$w = (int) ( $dim[0] ?? 0 );
						$h = (int) ( $dim[1] ?? 0 );
					}
				}
				$staged_items[] = array(
					'name'   => $fname,
					'ext'    => $entry['ext'],
					'bytes'  => strlen( $payload_bytes ),
					'width'  => $w,
					'height' => $h,
					'index'  => $idx,
				);
			}
			if ( empty( $staged_items ) ) {
				self::remove_dir( $dir );
				return new WP_Error( 'wpphoto_pkg_no_valid_files', __( '文件包中未包含通过安全检查的图片或矢量图标。', 'wpphoto' ), array( 'status' => 400 ) );
			}

			$manifest = array(
				'token'      => $token,
				'created_at' => time(),
				'type'       => $pkg_type,
				'pkg_name'   => sanitize_file_name( $pkg_name ),
				'items'      => $staged_items,
				'favicon'    => $classification['favicon'],
			);
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Persisting stage manifest.
			file_put_contents( $dir . '/manifest.json', wp_json_encode( $manifest ) );

			$type_pill = self::type_pill( $pkg_type );
			$response  = array(
				'token'          => $token,
				'type'           => $pkg_type,
				'type_label'     => self::type_label( $pkg_type ),
				'type_pill'      => $type_pill,
				'type_pill_html' => class_exists( 'Wenpai_Admin_UI', false )
					? Wenpai_Admin_UI::pill_html( array( 'text' => $type_pill, 'state' => 'ok' ) )
					: '',
				'package_name'   => $manifest['pkg_name'],
				'file_count'      => count( $staged_items ),
				'total_detected'  => $total_raw,
				'max_files'       => $max_files,
				'truncated'       => $truncated,
				'wpcy_active'     => function_exists( 'wpphoto_is_wpcy_active' ) && wpphoto_is_wpcy_active(),
				'files'           => $staged_items,
			);

			if ( $is_favicon ) {
				$fav = $classification['favicon'];
				$response['favicon'] = array(
					'png_file'    => $fav['png_file'],
					'png_preview' => $fav['png_preview'],
					'has_svg'     => '' !== $fav['svg_markup'],
					'svg_markup'  => $fav['svg_markup'],
					'theme_color' => $fav['theme_color'],
					'has_ico'     => $fav['has_ico'],
					'has_apple'   => $fav['has_apple'],
				);
			}

			return $response;
		}

		/**
		 * Apply a staged package to WordPress (`favicon`, `icons`, or `media`).
		 *
		 * @param string               $token  Stage token from `inspect_and_stage()`.
		 * @param string               $target `favicon`|`icons`|`media`.
		 * @param array<string, mixed> $opts   Optional overrides (`theme_color`, `include_svg`).
		 * @return array<string, mixed>|WP_Error
		 */
		public static function apply_staged( $token, $target, array $opts = array() ) {
			$clean_token = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $token );
			$dir         = self::stage_base_dir() . '/' . $clean_token;
			$mpath       = $dir . '/manifest.json';
			if ( '' === $clean_token || ! is_readable( $mpath ) ) {
				return new WP_Error( 'wpphoto_stage_expired', __( '文件包解析已过期，请重新拖入文件后再导入。', 'wpphoto' ), array( 'status' => 410 ) );
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading stage manifest.
			$manifest = json_decode( (string) file_get_contents( $mpath ), true );
			if ( ! is_array( $manifest ) || empty( $manifest['items'] ) ) {
				self::remove_dir( $dir );
				return new WP_Error( 'wpphoto_stage_invalid', __( '暂时无法读取文件包清单，请重新拖入文件。', 'wpphoto' ), array( 'status' => 400 ) );
			}

			if ( 'favicon' === $target ) {
				$res = WPPhoto_Package_Applier::apply_as_favicon( $dir, $manifest, $opts );
			} elseif ( 'icons' === $target ) {
				$res = WPPhoto_Package_Applier::apply_as_icons( $dir, $manifest );
			} else {
				$res = WPPhoto_Package_Applier::apply_as_media( $dir, $manifest );
			}

			self::remove_dir( $dir );
			return $res;
		}

		/**
		 * Extract whitelisted entries safely from a ZIP archive.
		 *
		 * @param string $zip_path Path to temporary ZIP file.
		 * @return array<int, array{name:string,ext:string,bytes:string}>|WP_Error
		 */
		public static function extract_zip_entries( $zip_path ) {
			if ( ! class_exists( 'ZipArchive', false ) ) {
				return new WP_Error( 'wpphoto_no_zip', __( '当前主机 PHP 未启用 ZipArchive 扩展，请解压后直接拖入图片或 SVG 文件。', 'wpphoto' ), array( 'status' => 500 ) );
			}
			$zip = new ZipArchive();
			if ( true !== $zip->open( $zip_path ) ) {
				return new WP_Error( 'wpphoto_bad_zip', __( '无法打开该 ZIP 压缩包，请确认压缩包完整未损坏。', 'wpphoto' ), array( 'status' => 400 ) );
			}

			$entries     = array();
			$total_bytes = 0;
			$limit_scan  = min( 120, (int) $zip->numFiles );

			for ( $i = 0; $i < $limit_scan; $i++ ) {
				$stat = $zip->statIndex( $i );
				if ( ! is_array( $stat ) || empty( $stat['name'] ) ) {
					continue;
				}
				$raw_name = str_replace( '\\', '/', (string) $stat['name'] );
				if ( '/' === substr( $raw_name, -1 ) || false !== strpos( $raw_name, '..' ) || 0 === strpos( $raw_name, '__MACOSX/' ) ) {
					continue;
				}
				$opsys = 0;
				$attr  = 0;
				if ( method_exists( $zip, 'getExternalAttributesIndex' ) && $zip->getExternalAttributesIndex( $i, $opsys, $attr ) ) {
					if ( ZipArchive::OPSYS_UNIX === $opsys && 0120000 === ( ( $attr >> 16 ) & 0170000 ) ) {
						continue;
					}
				}
				$base = basename( $raw_name );
				if ( '' === $base || '.' === $base[0] ) {
					continue;
				}
				$ext = strtolower( (string) pathinfo( $base, PATHINFO_EXTENSION ) );
				if ( ! self::is_allowed_ext( $ext ) ) {
					continue;
				}
				$uncomp = (int) ( $stat['size'] ?? 0 );
				$comp   = (int) ( $stat['comp_size'] ?? 0 );
				if ( $uncomp <= 0 || $uncomp > self::MAX_FILE_BYTES || ( $total_bytes + $uncomp ) > self::MAX_TOTAL_BYTES ) {
					continue;
				}
				if ( $uncomp > 1048576 && $comp > 0 && ( $uncomp / $comp ) > 100 ) {
					continue;
				}
				$bytes = $zip->getFromIndex( $i, self::MAX_FILE_BYTES + 1 );
				if ( ! is_string( $bytes ) || '' === $bytes || strlen( $bytes ) > self::MAX_FILE_BYTES || ( $total_bytes + strlen( $bytes ) ) > self::MAX_TOTAL_BYTES ) {
					continue;
				}
				$total_bytes += strlen( $bytes );
				$entries[]    = array(
					'name'  => sanitize_file_name( $base ),
					'ext'   => $ext,
					'bytes' => $bytes,
				);
			}
			$zip->close();
			return $entries;
		}

		/**
		 * Classify extracted file entries into `favicon_kit`, `svg_pack`, or `media_pack`.
		 *
		 * @param array<int, array{name:string,ext:string,bytes:string}> $entries  Extracted entries.
		 * @param string                                                 $pkg_name Original package filename.
		 * @return array{type:string,favicon:array<string,mixed>}
		 */
		public static function classify_entries( array $entries, $pkg_name = '' ) {
			$has_manifest = false;
			$has_ico      = false;
			$has_apple    = false;
			$has_fav_svg  = false;
			$svg_count    = 0;
			$img_count    = 0;
			$theme_color  = '#3858E9';
			$svg_markup   = '';
			$best_png     = null;
			$best_png_pri = -1;

			foreach ( $entries as $e ) {
				$low = strtolower( $e['name'] );
				$ext = $e['ext'];
				if ( 'site.webmanifest' === $low || 'webmanifest' === $ext ) {
					$has_manifest = true;
					$decoded      = json_decode( $e['bytes'], true );
					if ( is_array( $decoded ) && ! empty( $decoded['theme_color'] ) && preg_match( '/^#[0-9A-Fa-f]{6}$/', (string) $decoded['theme_color'] ) ) {
						$theme_color = strtoupper( (string) $decoded['theme_color'] );
					}
				} elseif ( 'ico' === $ext || 'favicon.ico' === $low ) {
					$has_ico = true;
				} elseif ( 'svg' === $ext ) {
					$svg_count++;
					if ( 'favicon.svg' === $low || '' === $svg_markup ) {
						$clean = WPPhoto_SVG_Sanitizer::sanitize( $e['bytes'] );
						if ( is_string( $clean ) && '' !== $clean ) {
							$svg_markup = $clean;
							if ( 'favicon.svg' === $low ) {
								$has_fav_svg = true;
							}
						}
					}
				} elseif ( in_array( $ext, array( 'png', 'jpg', 'jpeg', 'webp' ), true ) ) {
					$img_count++;
					if ( 'apple-touch-icon.png' === $low ) {
						$has_apple = true;
					}
					if ( 'png' === $ext ) {
						$pri = self::favicon_png_priority( $low, strlen( $e['bytes'] ) );
						if ( $pri > $best_png_pri ) {
							$best_png_pri = $pri;
							$best_png     = $e;
						}
					}
				}
			}

			$is_favicon = $has_manifest || $has_ico || ( $has_fav_svg && $has_apple ) || ( false !== stripos( $pkg_name, 'favicon' ) && ( null !== $best_png || '' !== $svg_markup ) );
			if ( $is_favicon ) {
				$type = 'favicon_kit';
			} elseif ( $svg_count > 0 && 0 === $img_count ) {
				$type = 'svg_pack';
			} else {
				$type = 'media_pack';
			}

			return array(
				'type'    => $type,
				'favicon' => array(
					'png_file'    => null !== $best_png ? $best_png['name'] : '',
					'png_preview' => null !== $best_png ? ( 'data:image/png;base64,' . base64_encode( $best_png['bytes'] ) ) : '',
					'svg_markup'  => $svg_markup,
					'theme_color' => $theme_color,
					'has_ico'     => $has_ico,
					'has_apple'   => $has_apple,
				),
			);
		}

		private static function is_allowed_ext( $ext ) {
			return in_array( $ext, array( 'png', 'jpg', 'jpeg', 'webp', 'svg', 'ico', 'webmanifest' ), true );
		}

		private static function favicon_png_priority( $low_name, $bytes ) {
			if ( false !== strpos( $low_name, '512' ) ) {
				return 1000000 + $bytes;
			}
			if ( false !== strpos( $low_name, '192' ) ) {
				return 500000 + $bytes;
			}
			if ( false !== strpos( $low_name, 'apple-touch' ) || false !== strpos( $low_name, '180' ) ) {
				return 300000 + $bytes;
			}
			return $bytes;
		}

		private static function type_label( $type ) {
			return 'favicon_kit' === $type ? __( '站点图标套装', 'wpphoto' ) : ( 'svg_pack' === $type ? __( '矢量图标集', 'wpphoto' ) : __( '批处理图片包', 'wpphoto' ) );
		}

		private static function type_pill( $type ) {
			return 'favicon_kit' === $type ? __( '图标包', 'wpphoto' ) : ( 'svg_pack' === $type ? __( '矢量集', 'wpphoto' ) : __( '图片包', 'wpphoto' ) );
		}

		/**
		 * Deduplicate staged filenames cleanly.
		 *
		 * @param string             $name File name.
		 * @param array<string,bool> $seen Seen names map.
		 * @return string
		 */
		private static function unique_safe_name( $name, array $seen ) {
			$clean = sanitize_file_name( $name );
			if ( '' === $clean ) {
				$clean = 'asset.bin';
			}
			if ( ! isset( $seen[ $clean ] ) ) {
				return $clean;
			}
			$base = (string) pathinfo( $clean, PATHINFO_FILENAME );
			$ext  = (string) pathinfo( $clean, PATHINFO_EXTENSION );
			$n    = 2;
			while ( isset( $seen[ $base . '-' . $n . ( '' !== $ext ? '.' . $ext : '' ) ] ) ) {
				$n++;
			}
			return $base . '-' . $n . ( '' !== $ext ? '.' . $ext : '' );
		}

		/**
		 * Garbage-collect staged directories older than 20 minutes.
		 *
		 * @return void
		 */
		private static function cleanup_expired_stages() {
			$base = self::stage_base_dir();
			if ( ! is_dir( $base ) ) {
				return;
			}
			$dirs = @glob( $base . '/pkg_*', GLOB_ONLYDIR ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! is_array( $dirs ) ) {
				return;
			}
			$cutoff = time() - self::STAGE_TTL_SEC;
			foreach ( $dirs as $d ) {
				$mtime = @filemtime( $d ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( false !== $mtime && $mtime < $cutoff ) {
					self::remove_dir( $d );
				}
			}
		}

		/**
		 * Remove one flat staging directory safely.
		 *
		 * @param string $dir Directory path.
		 * @return void
		 */
		private static function remove_dir( $dir ) {
			if ( ! is_dir( $dir ) ) {
				return;
			}
			$files = @glob( $dir . '/*' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $files ) ) {
				foreach ( $files as $f ) {
					if ( is_file( $f ) ) {
						@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					}
				}
			}
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
}
