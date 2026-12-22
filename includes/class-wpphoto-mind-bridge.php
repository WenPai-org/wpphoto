<?php
/**
 * Soft-dependency WPMind (文派心思) visual intelligence bridge for WPPhoto.
 *
 * Responsibilities:
 * - Site Visual Profile (`get_site_profile`, 7-day transient cache, zero silent background LLM calls)
 * - Local Lightweight Aesthetic Preference Memory (last 20 local import/pick choices, zero telemetry)
 * - Site-Matched & Post-Context Multi-Dimensional MotuPhotos Recommendations (`use`, `safeZone`, `color`, `tone`, `semantic-search`)
 * - Opt-in WPMind GEO `ImageObject` Schema enrichment (`geo_image_schema`, default OFF)
 *
 * Strictly soft-dependent on WPMind (`wpmind_is_available()` + `wpmind_structured()`):
 * never declares `Requires Plugins` and degrades cleanly when WPMind is absent or unconfigured.
 *
 * @package WPPhoto
 * @since   0.4.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Mind_Bridge', false ) ) {

	/**
	 * Bridges WPPhoto with WPMind PublicAPI and MotuPhotos multi-dimensional filters.
	 */
	class WPPhoto_Mind_Bridge {

		const PROFILE_CACHE_KEY  = 'wpphoto_site_visual_profile_v1';
		const PROFILE_CACHE_TTL  = 604800; // 7 days.
		const POST_REC_CACHE_TTL = 1800;   // 30 minutes per content hash.
		const OPTION_MEMORY      = 'wpphoto_aesthetic_memory';
		const MEMORY_LIMIT       = 20;

		/**
		 * Allowed placement slots for AI recommendation translation.
		 *
		 * @var string[]
		 */
		const ALLOWED_SLOTS = array(
			'web_hero',
			'web_banner',
			'web_split',
			'web_blog_cover',
			'web_inline',
			'web_card',
			'web_dark_cta',
			'web_texture',
			'ecom_hero',
			'ecom_scene',
		);

		/**
		 * Allowed text safe zones.
		 *
		 * @var string[]
		 */
		const ALLOWED_SAFE_ZONES = array( 'left', 'right', 'top', 'bottom', 'center' );

		/**
		 * Register optional integration hooks (preference recorder + opt-in GEO ImageObject schema).
		 *
		 * @return void
		 */
		public static function register_hooks() {
			if ( ! function_exists( 'add_action' ) || ! function_exists( 'add_filter' ) ) {
				return;
			}
			add_action( 'wpphoto_attachment_imported', array( __CLASS__, 'on_attachment_imported' ), 10, 2 );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Soft interop filter exposed by WPMind GEO module.
			add_filter( 'wpmind_article_schema', array( 'WPPhoto_Mind_Recommender', 'filter_wpmind_article_schema' ), 15, 2 );
		}

		public static function capability_spec( $slot = 'wpphoto-wpmind-recommend' ) {
			return WPPhoto_Mind_Recommender::wpmind_capability_spec( $slot );
		}

		public static function render_capability_card( array $spec, $label ) {
			WPPhoto_Mind_Recommender::render_capability_card( $spec, $label );
		}

		/**
		 * Report WPMind readiness snapshot for Overview, Gallery, and Editor UI.
		 *
		 * @return array{installed:bool,ready:bool,state:string,settings_url:string,label:string}
		 */
		public static function status_snapshot() {
			$installed = function_exists( 'wpphoto_is_wpmind_installed' ) && wpphoto_is_wpmind_installed();
			$ready     = function_exists( 'wpphoto_is_wpmind_active' ) && wpphoto_is_wpmind_active();
			$url       = '';
			if ( $installed && class_exists( 'Wenpai_Admin_Menu', false ) && method_exists( 'Wenpai_Admin_Menu', 'plugin_url' ) ) {
				$url = (string) Wenpai_Admin_Menu::plugin_url( 'wpmind' );
			}

			if ( $ready ) {
				return array(
					'installed'    => true,
					'ready'        => true,
					'state'        => 'ready',
					'settings_url' => $url,
					'label'        => __( '已接通文派心思，可按站点画像与文章内容智能荐图', 'wpphoto' ),
				);
			}
			if ( $installed ) {
				return array(
					'installed'    => true,
					'ready'        => false,
					'state'        => 'unconfigured',
					'settings_url' => $url,
					'label'        => __( '文派心思已启用，配置任意模型接口后即可开启智能荐图', 'wpphoto' ),
				);
			}
			return array(
				'installed'    => false,
				'ready'        => false,
				'state'        => 'missing',
				'settings_url' => function_exists( 'admin_url' ) ? (string) admin_url( 'plugin-install.php?s=wpmind&tab=search&type=term' ) : '',
				'label'        => __( '启用文派心思后可按站点风格与文章语境智能推荐配图', 'wpphoto' ),
			);
		}

		/**
		 * Record lightweight local aesthetic preference when a MotuPhotos asset is imported.
		 *
		 * Pure local WordPress option (max 20 entries); zero external telemetry.
		 *
		 * @param int                  $attachment_id Imported attachment ID.
		 * @param array<string, mixed> $response      Import payload.
		 * @return void
		 */
		public static function on_attachment_imported( $attachment_id, $response ) {
			unset( $attachment_id );
			if ( ! is_array( $response ) || empty( $response['source_slug'] ) ) {
				return;
			}
			self::record_preference(
				array(
					'slug'     => (string) $response['source_slug'],
					'title'    => isset( $response['title'] ) ? (string) $response['title'] : '',
					'tone'     => isset( $response['tone'] ) ? (string) $response['tone'] : '',
					'aspect'   => isset( $response['aspect'] ) ? (string) $response['aspect'] : '',
					'category' => isset( $response['category'] ) ? (string) $response['category'] : '',
					'color'    => isset( $response['primary_color'] ) ? (string) $response['primary_color'] : '',
				)
			);
		}

		/**
		 * Append one local preference record (keeps newest 20 entries).
		 *
		 * @param array<string, mixed> $entry Asset choice signals.
		 * @return array<int, array<string, string>>
		 */
		public static function record_preference( array $entry ) {
			$slug = isset( $entry['slug'] ) ? WPPhoto_Motu_Client::sanitize_slug( (string) $entry['slug'] ) : '';
			if ( '' === $slug ) {
				return self::get_preferences();
			}

			$tone = isset( $entry['tone'] ) && in_array( (string) $entry['tone'], array( 'light', 'dark', 'twilight' ), true )
				? (string) $entry['tone']
				: '';
			$color = isset( $entry['color'] ) ? strtoupper( trim( (string) $entry['color'] ) ) : '';
			if ( ! preg_match( '/^#[0-9A-F]{6}$/', $color ) ) {
				$color = '';
			}

			$clean = array(
				'slug'     => $slug,
				'title'    => function_exists( 'sanitize_text_field' ) ? sanitize_text_field( (string) ( $entry['title'] ?? '' ) ) : trim( (string) ( $entry['title'] ?? '' ) ),
				'tone'     => $tone,
				'aspect'   => preg_replace( '/[^0-9:]/', '', (string) ( $entry['aspect'] ?? '' ) ),
				'category' => preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) ( $entry['category'] ?? '' ) ) ),
				'color'    => $color,
				'at'       => gmdate( 'Y-m-d' ),
			);

			$list = self::get_preferences();
			$next = array( $clean );
			foreach ( $list as $row ) {
				if ( is_array( $row ) && isset( $row['slug'] ) && $row['slug'] !== $slug ) {
					$next[] = $row;
				}
				if ( count( $next ) >= self::MEMORY_LIMIT ) {
					break;
				}
			}

			if ( function_exists( 'update_option' ) ) {
				update_option( self::OPTION_MEMORY, $next, false );
			}
			return $next;
		}

		/**
		 * Retrieve local aesthetic memory entries (newest first).
		 *
		 * @return array<int, array<string, string>>
		 */
		public static function get_preferences() {
			if ( ! function_exists( 'get_option' ) ) {
				return array();
			}
			$raw = get_option( self::OPTION_MEMORY, array() );
			return is_array( $raw ) ? array_values( $raw ) : array();
		}

		/**
		 * Summarize local aesthetic memory into weighted tone/aspect/color signals.
		 *
		 * @return array{count:int,top_tone:string,top_aspect:string,top_color:string,recent_titles:string[]}
		 */
		public static function get_preference_summary() {
			$list    = self::get_preferences();
			$tones   = array();
			$aspects = array();
			$colors  = array();
			$titles  = array();

			foreach ( $list as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				if ( ! empty( $row['tone'] ) ) {
					$t           = (string) $row['tone'];
					$tones[ $t ] = ( $tones[ $t ] ?? 0 ) + 1;
				}
				if ( ! empty( $row['aspect'] ) ) {
					$a             = (string) $row['aspect'];
					$aspects[ $a ] = ( $aspects[ $a ] ?? 0 ) + 1;
				}
				if ( ! empty( $row['color'] ) ) {
					$c            = (string) $row['color'];
					$colors[ $c ] = ( $colors[ $c ] ?? 0 ) + 1;
				}
				if ( ! empty( $row['title'] ) && count( $titles ) < 6 ) {
					$titles[] = (string) $row['title'];
				}
			}

			arsort( $tones );
			arsort( $aspects );
			arsort( $colors );

			return array(
				'count'         => count( $list ),
				'top_tone'      => ! empty( $tones ) ? (string) array_key_first( $tones ) : '',
				'top_aspect'    => ! empty( $aspects ) ? (string) array_key_first( $aspects ) : '',
				'top_color'     => ! empty( $colors ) ? (string) array_key_first( $colors ) : '',
				'recent_titles' => $titles,
			);
		}

		/**
		 * Collect zero-input site context signals from WordPress, WPMind BrandEntity, theme.json/Bisheng, and local memory.
		 *
		 * @return array<string, mixed>
		 */
		public static function collect_site_signals() {
			$site_name = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'name' ) ) : '';
			$tagline   = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'description' ) ) : '';

			$brand_name = function_exists( 'get_option' ) ? trim( (string) get_option( 'wpmind_brand_name', '' ) ) : '';
			$brand_desc = function_exists( 'get_option' ) ? trim( (string) get_option( 'wpmind_brand_description', '' ) ) : '';
			$brand_type = function_exists( 'get_option' ) ? trim( (string) get_option( 'wpmind_brand_org_type', '' ) ) : '';

			$brand_color = class_exists( 'WPPhoto_WPCY_Bridge', false ) ? WPPhoto_WPCY_Bridge::brand_accent_color() : '#3858E9';
			$topics      = array();

			if ( function_exists( 'get_terms' ) ) {
				foreach ( array( 'category', 'product_cat', 'post_tag' ) as $tax ) {
					if ( function_exists( 'taxonomy_exists' ) && ! taxonomy_exists( $tax ) ) {
						continue;
					}
					$terms = get_terms(
						array(
							'taxonomy'   => $tax,
							'orderby'    => 'count',
							'order'      => 'DESC',
							'number'     => 6,
							'hide_empty' => true,
						)
					);
					if ( is_array( $terms ) ) {
						foreach ( $terms as $term ) {
							if ( is_object( $term ) && ! empty( $term->name ) && '未分类' !== (string) $term->name && 'Uncategorized' !== (string) $term->name ) {
								$topics[] = trim( (string) $term->name );
							}
						}
					}
				}
			}

			$topics = array_slice( array_values( array_unique( array_filter( $topics ) ) ), 0, 10 );
			$memory = self::get_preference_summary();

			return array(
				'site_name'   => '' !== $brand_name ? $brand_name : $site_name,
				'tagline'     => $tagline,
				'brand_desc'  => $brand_desc,
				'brand_type'  => $brand_type,
				'brand_color' => $brand_color,
				'topics'      => $topics,
				'memory'      => $memory,
			);
		}

		/**
		 * Return cached Site Visual Profile (7-day transient) without triggering silent LLM calls when `$allow_generate` is false.
		 *
		 * @param bool $force_refresh  Force regeneration via WPMind (explicit user click).
		 * @param bool $allow_generate Whether to generate when cache is cold.
		 * @return array<string, mixed>
		 */
		public static function get_site_profile( $force_refresh = false, $allow_generate = true ) {
			if ( ! $force_refresh && function_exists( 'get_transient' ) ) {
				$cached = get_transient( self::PROFILE_CACHE_KEY );
				if ( is_array( $cached ) && ! empty( $cached['keywords'] ) ) {
					return $cached;
				}
			}

			$signals = self::collect_site_signals();
			$profile = null;

			if ( $allow_generate && wpphoto_is_wpmind_active() && function_exists( 'wpmind_structured' ) ) {
				$profile = self::generate_profile_via_wpmind( $signals );
			}

			if ( ! is_array( $profile ) || empty( $profile['keywords'] ) ) {
				$profile = self::build_local_fallback_profile( $signals );
			}

			if ( function_exists( 'set_transient' ) && $allow_generate ) {
				set_transient( self::PROFILE_CACHE_KEY, $profile, self::PROFILE_CACHE_TTL );
			}

			return $profile;
		}

		/**
		 * Invoke WPMind `wpmind_structured()` to synthesize a compact Site Visual Profile.
		 *
		 * @param array<string, mixed> $signals Collected site signals.
		 * @return array<string, mixed>|null
		 */
		private static function generate_profile_via_wpmind( array $signals ) {
			$memory = isset( $signals['memory'] ) && is_array( $signals['memory'] ) ? $signals['memory'] : array();
			$lines  = array(
				'请根据以下中文网站信息，提炼适合图库检索的站点视觉画像（用于匹配实拍摄影和配图）。',
				'站点名称：' . (string) ( $signals['site_name'] ?? '' ),
				'副标题：' . (string) ( $signals['tagline'] ?? '' ),
				'品牌描述：' . (string) ( $signals['brand_desc'] ?? '' ),
				'内容分类/标签：' . implode( '、', (array) ( $signals['topics'] ?? array() ) ),
				'主题主色：' . (string) ( $signals['brand_color'] ?? '' ),
			);
			if ( ! empty( $memory['count'] ) ) {
				$lines[] = '站长近期偏好：色调=' . (string) ( $memory['top_tone'] ?? '不限' ) . '，常用题材=' . implode( '、', (array) ( $memory['recent_titles'] ?? array() ) );
			}

			$schema = array(
				'type'       => 'object',
				'properties' => array(
					'industry'        => array( 'type' => 'string', 'description' => '站点行业或领域简述（2-8个中文字）' ),
					'summary'         => array( 'type' => 'string', 'description' => '一句话视觉风格概括（10-24个中文字）' ),
					'keywords'        => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => '3-5个适合图库语义检索的具体中文画面词（如 现代办公、科技建筑、极简桌面）',
					),
					'tone'            => array( 'type' => 'string', 'enum' => array( 'light', 'dark', 'twilight', '' ) ),
					'preferred_color' => array( 'type' => 'string', 'description' => '可选主色 Hex 如 #3858E9，无明确色彩倾向则为空字符串' ),
					'preferred_use'   => array( 'type' => 'string', 'enum' => array( 'web_hero', 'web_blog_cover', 'web_inline', 'ecom_hero' ) ),
				),
				'required'   => array( 'industry', 'summary', 'keywords', 'tone', 'preferred_use' ),
			);

			$res = wpmind_structured(
				implode( "\n", $lines ),
				$schema,
				array(
					'context'     => 'wpphoto_site_profile',
					'temperature' => 0.2,
					'max_tokens'  => 320,
				)
			);

			if ( is_wp_error( $res ) || ! is_array( $res ) ) {
				return null;
			}
			return self::normalize_profile( $res, $signals, 'wpmind' );
		}

		/**
		 * Build a deterministic zero-token fallback profile from site title, topics, theme color, and local memory.
		 *
		 * @param array<string, mixed> $signals Collected site signals.
		 * @return array<string, mixed>
		 */
		public static function build_local_fallback_profile( array $signals ) {
			$topics   = isset( $signals['topics'] ) && is_array( $signals['topics'] ) ? $signals['topics'] : array();
			$memory   = isset( $signals['memory'] ) && is_array( $signals['memory'] ) ? $signals['memory'] : array();
			$keywords = array_slice( $topics, 0, 3 );
			if ( empty( $keywords ) && ! empty( $signals['site_name'] ) ) {
				$keywords[] = (string) $signals['site_name'];
			}
			if ( empty( $keywords ) ) {
				$keywords = array( '现代建筑', '极简空间', '自然风光' );
			}

			return self::normalize_profile(
				array(
					'industry'        => ! empty( $topics[0] ) ? (string) $topics[0] : __( '综合内容站点', 'wpphoto' ),
					'summary'         => ! empty( $topics )
						? sprintf( /* translators: %s: top site topics. */ __( '围绕 %s 主题的清爽配图风格', 'wpphoto' ), implode( '、', array_slice( $topics, 0, 2 ) ) )
						: __( '通用高清实拍与留白配图风格', 'wpphoto' ),
					'keywords'        => $keywords,
					'tone'            => ! empty( $memory['top_tone'] ) ? (string) $memory['top_tone'] : '',
					'preferred_color' => ! empty( $memory['top_color'] ) ? (string) $memory['top_color'] : (string) ( $signals['brand_color'] ?? '' ),
					'preferred_use'   => 'web_blog_cover',
				),
				$signals,
				'local'
			);
		}

		/**
		 * Sanitize and normalize a visual profile payload.
		 *
		 * @param array<string, mixed> $raw     Raw profile array.
		 * @param array<string, mixed> $signals Source site signals.
		 * @param string               $source  `wpmind` or `local`.
		 * @return array<string, mixed>
		 */
		public static function normalize_profile( array $raw, array $signals, $source = 'local' ) {
			$keywords = array();
			if ( ! empty( $raw['keywords'] ) && is_array( $raw['keywords'] ) ) {
				foreach ( $raw['keywords'] as $kw ) {
					$clean = trim( (string) $kw );
					if ( '' !== $clean && mb_strlen( $clean, 'UTF-8' ) <= 24 ) {
						$keywords[] = $clean;
					}
				}
			}
			$keywords = array_slice( array_values( array_unique( $keywords ) ), 0, 5 );
			if ( empty( $keywords ) ) {
				$keywords = array( '建筑', '办公', '极简' );
			}

			$tone = isset( $raw['tone'] ) && in_array( (string) $raw['tone'], array( 'light', 'dark', 'twilight' ), true )
				? (string) $raw['tone']
				: '';
			$color = isset( $raw['preferred_color'] ) ? strtoupper( trim( (string) $raw['preferred_color'] ) ) : '';
			if ( ! preg_match( '/^#[0-9A-F]{6}$/', $color ) ) {
				$color = '';
			}
			$use = isset( $raw['preferred_use'] ) && in_array( (string) $raw['preferred_use'], self::ALLOWED_SLOTS, true )
				? (string) $raw['preferred_use']
				: 'web_blog_cover';

			$memory = isset( $signals['memory'] ) && is_array( $signals['memory'] ) ? $signals['memory'] : self::get_preference_summary();

			return array(
				'source'          => 'wpmind' === $source ? 'wpmind' : 'local',
				'industry'        => trim( (string) ( $raw['industry'] ?? __( '综合站点', 'wpphoto' ) ) ),
				'summary'         => trim( (string) ( $raw['summary'] ?? '' ) ),
				'keywords'        => $keywords,
				'tone'            => $tone,
				'preferred_color' => $color,
				'preferred_use'   => $use,
				'memory_count'    => (int) ( $memory['count'] ?? 0 ),
				'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
			);
		}

		public static function recommend_for_site( array $args = array() ) {
			return WPPhoto_Mind_Recommender::recommend_for_site( $args );
		}

		public static function recommend_for_post( array $args ) {
			return WPPhoto_Mind_Recommender::recommend_for_post( $args );
		}

		public static function rerank_with_memory( array $items, array $memory ) {
			return WPPhoto_Mind_Recommender::rerank_with_memory( $items, $memory );
		}

		public static function filter_wpmind_article_schema( $schema, $post = null ) {
			return WPPhoto_Mind_Recommender::filter_wpmind_article_schema( $schema, $post );
		}
	}
}
