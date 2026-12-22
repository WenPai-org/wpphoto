<?php
/**
 * Multi-dimensional MotuPhotos recommendation & same-series sibling engine for WPPhoto.
 *
 * Extracted from `WPPhoto_Mind_Bridge` to keep every file strictly under the 500-line
 * modularity budget while translating Site Visual Profiles and Post Context into
 * MotuPhotos placement slots (`use`, `safeZone`, `tone`, `color`, `semantic-search`).
 *
 * @package WPPhoto
 * @since   0.4.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Mind_Recommender', false ) ) {

	/**
	 * Executes site-matched, post-context, and same-series sibling queries.
	 */
	class WPPhoto_Mind_Recommender {

		const POST_REC_CACHE_TTL = 1800; // 30 minutes per content hash.

		/** Fetch site-matched photo recommendations using Site Visual Profile and local memory. */
		public static function recommend_for_site( array $args = array() ) {
			$force   = ! empty( $args['refresh'] );
			$profile = WPPhoto_Mind_Bridge::get_site_profile( $force, true );
			$limit   = isset( $args['limit'] ) ? max( 1, min( 24, (int) $args['limit'] ) ) : 12;
			$page    = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
			$raw_use = isset( $args['use'] ) ? trim( (string) $args['use'] ) : '';
			$slot    = WPPhoto_Motu_Mapper::normalize_use_slot( $raw_use );
			$cfg     = WPPhoto_Motu_Client::get_settings();
			$q       = implode( ' ', array_slice( (array) $profile['keywords'], 0, 2 ) );

			$query_args = array(
				'q'              => $q,
				'commercialSafe' => ! empty( $cfg['commercial_safe_only'] ),
				'limit'          => $limit,
				'page'           => $page,
			);
			if ( '' !== $slot ) {
				$query_args['use'] = $slot;
			}
			if ( 'dark' === strtolower( $raw_use ) ) {
				$query_args['tone'] = 'dark';
			} elseif ( ! empty( $profile['tone'] ) ) {
				$query_args['tone'] = (string) $profile['tone'];
			}

			$res   = WPPhoto_Motu_Client::search( $query_args );
			$items = ( ! is_wp_error( $res ) && isset( $res['items'] ) && is_array( $res['items'] ) ) ? $res['items'] : array();
			if ( count( $items ) < 4 ) {
				$relaxed = array( 'category' => 'photo', 'sort' => 'quality', 'commercialSafe' => ! empty( $cfg['commercial_safe_only'] ), 'limit' => $limit, 'page' => $page );
				if ( '' !== $slot ) {
					$relaxed['use'] = $slot;
				} elseif ( 'dark' === strtolower( $raw_use ) ) {
					$relaxed['tone'] = 'dark';
				} elseif ( ! empty( $profile['preferred_color'] ) ) {
					$relaxed['color'] = (string) $profile['preferred_color'];
				}
				$fallback = WPPhoto_Motu_Client::search( $relaxed );
				if ( ! is_wp_error( $fallback ) && isset( $fallback['items'] ) && is_array( $fallback['items'] ) ) {
					$items = self::merge_unique_items( $items, $fallback['items'], $limit );
				}
			}

			$items = self::rerank_with_memory( $items, WPPhoto_Mind_Bridge::get_preference_summary() );
			return array( 'profile' => $profile, 'items' => $items, 'total' => count( $items ), 'page' => $page );
		}

		/** Recommend contextual photos for a post title/excerpt and placement slot. */
		public static function recommend_for_post( array $args ) {
			$title   = trim( (string) ( $args['title'] ?? '' ) );
			$raw_ex  = trim( (string) ( $args['excerpt'] ?? '' ) );
			$plain   = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $raw_ex ) : strip_tags( $raw_ex );
			$excerpt = mb_substr( (string) preg_replace( '/\s+/u', ' ', $plain ), 0, 600, 'UTF-8' );
			$slot    = WPPhoto_Motu_Mapper::normalize_use_slot( (string) ( $args['slot'] ?? 'web_blog_cover' ) );
			if ( '' === $slot ) {
				$slot = 'web_blog_cover';
			}
			$safe_zone = isset( $args['safe_zone'] ) && in_array( (string) $args['safe_zone'], WPPhoto_Mind_Bridge::ALLOWED_SAFE_ZONES, true )
				? (string) $args['safe_zone']
				: '';
			$limit = isset( $args['limit'] ) ? max( 1, min( 12, (int) $args['limit'] ) ) : 6;

			if ( '' === $title && '' === $excerpt ) {
				return self::recommend_for_site( array( 'use' => $slot, 'limit' => $limit ) );
			}

			$cache_key = 'wpphoto_pr_' . md5( $title . '|' . $excerpt . '|' . $slot . '|' . $safe_zone . '|' . $limit );
			if ( function_exists( 'get_transient' ) ) {
				$cached = get_transient( $cache_key );
				if ( is_array( $cached ) && isset( $cached['items'] ) ) {
					return $cached;
				}
			}

			$intent = self::extract_post_visual_intent( $title, $excerpt, $slot );
			$cfg    = WPPhoto_Motu_Client::get_settings();
			$query  = array(
				'q'              => $intent['query'],
				'use'            => $slot,
				'commercialSafe' => ! empty( $cfg['commercial_safe_only'] ),
				'limit'          => $limit,
			);
			if ( '' !== $intent['tone'] ) {
				$query['tone'] = $intent['tone'];
			}
			if ( '' !== $safe_zone ) {
				$query['safeZone'] = $safe_zone;
			}

			$res   = WPPhoto_Motu_Client::search( $query );
			$items = ( ! is_wp_error( $res ) && isset( $res['items'] ) && is_array( $res['items'] ) ) ? $res['items'] : array();

			if ( count( $items ) < $limit && '' !== $intent['alt_query'] ) {
				$alt_res = WPPhoto_Motu_Client::search(
					array(
						'q'              => $intent['alt_query'],
						'use'            => $slot,
						'commercialSafe' => ! empty( $cfg['commercial_safe_only'] ),
						'limit'          => $limit,
					)
				);
				if ( ! is_wp_error( $alt_res ) && isset( $alt_res['items'] ) && is_array( $alt_res['items'] ) ) {
					$items = self::merge_unique_items( $items, $alt_res['items'], $limit );
				}
			}

			if ( count( $items ) < 3 ) {
				$broad = WPPhoto_Motu_Client::search(
					array(
						'category'       => 'photo',
						'use'            => $slot,
						'sort'           => 'quality',
						'commercialSafe' => ! empty( $cfg['commercial_safe_only'] ),
						'limit'          => $limit,
					)
				);
				if ( ! is_wp_error( $broad ) && isset( $broad['items'] ) && is_array( $broad['items'] ) ) {
					$items = self::merge_unique_items( $items, $broad['items'], $limit );
				}
			}

			$items  = self::rerank_with_memory( $items, WPPhoto_Mind_Bridge::get_preference_summary() );
			$output = array(
				'source'    => $intent['source'],
				'slot'      => $slot,
				'safe_zone' => $safe_zone,
				'query'     => $intent['query'],
				'reason'    => $intent['reason'],
				'items'     => array_slice( $items, 0, $limit ),
				'total'     => min( $limit, count( $items ) ),
			);

			if ( function_exists( 'set_transient' ) ) {
				set_transient( $cache_key, $output, self::POST_REC_CACHE_TTL );
			}
			return $output;
		}

		/**
		 * Fetch same-series / visually related sibling variants for a photo slug.
		 *
		 * @param string $slug  Photo slug.
		 * @param int    $limit Max items (1-12).
		 * @return array<string, mixed>|WP_Error
		 */
		public static function get_siblings( $slug, $limit = 6 ) {
			$clean = WPPhoto_Motu_Client::sanitize_slug( $slug );
			if ( '' === $clean ) {
				return new WP_Error( 'wpphoto_invalid_slug', __( '暂时无法识别该图片标识，请重新选择图片。', 'wpphoto' ), array( 'status' => 400 ) );
			}
			$limit     = max( 1, min( 12, (int) $limit ) );
			$url       = WPPhoto_Motu_Client::base_url() . '/api/v1/photos/' . rawurlencode( $clean ) . '/siblings?limit=' . $limit;
			$cache_key = 'wpphoto_mp_sib_' . md5( $url );
			if ( function_exists( 'get_transient' ) ) {
				$cached = get_transient( $cache_key );
				if ( is_array( $cached ) ) {
					return $cached;
				}
			}
			$data = WPPhoto_Motu_Client::request_json( 'GET', $url );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$items = array();
			if ( isset( $data['siblings'] ) && is_array( $data['siblings'] ) ) {
				foreach ( $data['siblings'] as $sib ) {
					if ( is_array( $sib ) ) {
						$items[] = WPPhoto_Motu_Mapper::absolutize_asset( $sib );
					}
				}
			}
			if ( empty( $items ) ) {
				$rel_url = WPPhoto_Motu_Client::base_url() . '/api/v1/photos/' . rawurlencode( $clean ) . '/related?limit=' . $limit;
				$rel     = WPPhoto_Motu_Client::request_json( 'GET', $rel_url );
				if ( ! is_wp_error( $rel ) && isset( $rel['items'] ) && is_array( $rel['items'] ) ) {
					foreach ( $rel['items'] as $r ) {
						if ( is_array( $r ) ) {
							$items[] = WPPhoto_Motu_Mapper::absolutize_asset( $r );
						}
					}
				}
			}
			$out = array(
				'slug'  => $clean,
				'items' => array_slice( $items, 0, $limit ),
				'total' => min( $limit, count( $items ) ),
			);
			if ( function_exists( 'set_transient' ) ) {
				set_transient( $cache_key, $out, WPPhoto_Motu_Client::CACHE_TTL_SECONDS );
			}
			return $out;
		}

		/**
		 * Distill concrete visual search keywords and tone from post content via WPMind (or local fallback).
		 *
		 * @param string $title   Post title.
		 * @param string $excerpt Post excerpt.
		 * @param string $slot    Target placement slot.
		 * @return array{source:string,query:string,alt_query:string,tone:string,reason:string}
		 */
		private static function extract_post_visual_intent( $title, $excerpt, $slot ) {
			$fallback = array(
				'source'    => 'local',
				'query'     => '' !== $title ? mb_substr( $title, 0, 24, 'UTF-8' ) : '现代办公 极简',
				'alt_query' => '极简 建筑 空间',
				'tone'      => 'web_dark_cta' === $slot ? 'dark' : '',
				'reason'    => __( '按文章标题与目标版位匹配高清配图', 'wpphoto' ),
			);

			if ( ! function_exists( 'wpphoto_is_wpmind_active' ) || ! wpphoto_is_wpmind_active() || ! function_exists( 'wpmind_structured' ) ) {
				return $fallback;
			}

			$profile = WPPhoto_Mind_Bridge::get_site_profile( false, false );
			$prompt  = "请为以下文章挑选配图检索词，只输出具体可见的摄影画面词（不要输出抽象概念或文章原标题）。\n"
				. '目标版位：' . $slot . "\n"
				. '站点领域：' . (string) ( $profile['industry'] ?? '' ) . "\n"
				. '文章标题：' . $title . "\n"
				. '正文摘要：' . $excerpt;

			$schema = array(
				'type'       => 'object',
				'properties' => array(
					'query'     => array( 'type' => 'string', 'description' => '2-3个具体中文画面词，空格分隔' ),
					'alt_query' => array( 'type' => 'string', 'description' => '更宽泛的1-2个备用画面词' ),
					'tone'      => array( 'type' => 'string', 'enum' => array( 'light', 'dark', 'twilight', '' ) ),
					'reason'    => array( 'type' => 'string', 'description' => '一句18字以内的推荐理由' ),
				),
				'required'   => array( 'query', 'alt_query', 'tone', 'reason' ),
			);

			$res = wpmind_structured(
				$prompt,
				$schema,
				array(
					'context'     => 'wpphoto_post_recommend',
					'temperature' => 0.2,
					'max_tokens'  => 200,
				)
			);

			if ( is_wp_error( $res ) || ! is_array( $res ) || empty( $res['query'] ) ) {
				return $fallback;
			}

			$tone = isset( $res['tone'] ) && in_array( (string) $res['tone'], array( 'light', 'dark', 'twilight' ), true )
				? (string) $res['tone']
				: '';
			if ( 'web_dark_cta' === $slot ) {
				$tone = 'dark';
			}

			return array(
				'source'    => 'wpmind',
				'query'     => trim( (string) $res['query'] ),
				'alt_query' => trim( (string) ( $res['alt_query'] ?? $fallback['alt_query'] ) ),
				'tone'      => $tone,
				'reason'    => trim( (string) ( $res['reason'] ?? $fallback['reason'] ) ),
			);
		}

		/**
		 * Gently boost items matching local aesthetic preference memory without hiding diverse hits.
		 *
		 * @param array<int, array<string, mixed>> $items  Candidate assets.
		 * @param array<string, mixed>             $memory Preference summary.
		 * @return array<int, array<string, mixed>>
		 */
		public static function rerank_with_memory( array $items, array $memory ) {
			if ( count( $items ) <= 1 || empty( $memory['count'] ) ) {
				return $items;
			}
			$top_tone   = (string) ( $memory['top_tone'] ?? '' );
			$top_aspect = (string) ( $memory['top_aspect'] ?? '' );

			$scored = array();
			foreach ( $items as $idx => $item ) {
				$bonus = 0.0;
				if ( '' !== $top_tone && isset( $item['tone'] ) && (string) $item['tone'] === $top_tone ) {
					$bonus += 1.5;
				}
				if ( '' !== $top_aspect && isset( $item['aspect'] ) && (string) $item['aspect'] === $top_aspect ) {
					$bonus += 0.8;
				}
				$scored[] = array(
					'idx'   => $idx,
					'score' => ( count( $items ) - $idx ) + $bonus,
					'item'  => $item,
				);
			}
			usort(
				$scored,
				static function ( $a, $b ) {
					if ( $a['score'] === $b['score'] ) {
						return $a['idx'] - $b['idx'];
					}
					return ( $a['score'] < $b['score'] ) ? 1 : -1;
				}
			);
			return array_map(
				static function ( $row ) {
					return $row['item'];
				},
				$scored
			);
		}

		/**
		 * Merge two asset arrays uniquely by slug up to `$limit`.
		 *
		 * @param array<int, array<string, mixed>> $primary   Primary items.
		 * @param array<int, array<string, mixed>> $secondary Backfill items.
		 * @param int                              $limit     Max length.
		 * @return array<int, array<string, mixed>>
		 */
		private static function merge_unique_items( array $primary, array $secondary, $limit ) {
			$seen = array();
			$out  = array();
			foreach ( array_merge( $primary, $secondary ) as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$slug = isset( $item['slug'] ) ? (string) $item['slug'] : '';
				if ( '' !== $slug && isset( $seen[ $slug ] ) ) {
					continue;
				}
				if ( '' !== $slug ) {
					$seen[ $slug ] = true;
				}
				$out[] = $item;
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
			return $out;
		}
		/**
		 * Opt-in WPMind GEO `ImageObject` enrichment (`wpmind_article_schema` filter).
		 *
		 * @param mixed   $schema Article JSON-LD schema array.
		 * @param WP_Post $post   Current post object.
		 * @return mixed
		 */
		public static function filter_wpmind_article_schema( $schema, $post = null ) {
			if ( ! is_array( $schema ) || ! is_object( $post ) || empty( $post->ID ) ) {
				return $schema;
			}
			$opts = class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::get_all_options() : array();
			if ( empty( $opts['geo_image_schema'] ) || ! function_exists( 'get_post_thumbnail_id' ) || ! function_exists( 'get_post_meta' ) ) {
				return $schema;
			}
			$thumb_id = (int) get_post_thumbnail_id( (int) $post->ID );
			if ( $thumb_id <= 0 ) {
				return $schema;
			}
			$slug = trim( (string) get_post_meta( $thumb_id, WPPhoto_Media_Importer::META_SOURCE_SLUG, true ) );
			if ( '' === $slug ) {
				return $schema;
			}
			$img_url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $thumb_id ) : '';
			if ( '' === $img_url ) {
				return $schema;
			}
			$page_url = trim( (string) get_post_meta( $thumb_id, WPPhoto_Media_Importer::META_SHORT_URL, true ) );
			$spdx     = trim( (string) get_post_meta( $thumb_id, WPPhoto_Media_Importer::META_LICENSE_SPDX, true ) );
			$attr     = trim( (string) get_post_meta( $thumb_id, WPPhoto_Media_Importer::META_ATTRIBUTION, true ) );
			$alt      = trim( (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) );
			$lic_map  = array(
				'CC0-1.0'      => 'https://creativecommons.org/publicdomain/zero/1.0/',
				'CC-BY-4.0'    => 'https://creativecommons.org/licenses/by/4.0/',
				'CC-BY-SA-4.0' => 'https://creativecommons.org/licenses/by-sa/4.0/',
			);
			$node = array( '@type' => 'ImageObject', 'url' => $img_url );
			if ( '' !== $alt ) {
				$node['caption'] = $alt;
			}
			if ( '' !== $attr ) {
				$node['creditText'] = $attr;
			}
			if ( isset( $lic_map[ $spdx ] ) ) {
				$node['license'] = $lic_map[ $spdx ];
			}
			if ( '' !== $page_url ) {
				$node['acquireLicensePage'] = $page_url;
			}
			$schema['image'] = ( isset( $schema['image'] ) && is_array( $schema['image'] ) && 'ImageObject' === ( $schema['image']['@type'] ?? '' ) )
				? array_merge( $schema['image'], $node )
				: $node;
			return $schema;
		}
		/**
		 * Build standardized `Wenpai_Admin_Capability` spec for WPMind (P-1 / P-7).
		 *
		 * @param string $slot Referral dismiss slot key.
		 * @return array<string, mixed>
		 */
		public static function wpmind_capability_spec( $slot = 'wpphoto-wpmind-recommend' ) {
			$settings_url = '';
			if ( class_exists( 'Wenpai_Admin_Menu', false ) && method_exists( 'Wenpai_Admin_Menu', 'plugin_url' ) ) {
				$settings_url = (string) Wenpai_Admin_Menu::plugin_url( 'wpmind' );
			}
			return array(
				'plugin'           => 'wpmind/wpmind.php',
				'product'          => __( '文派心思', 'wpphoto' ),
				'slot'             => $slot,
				'available'        => static function () {
					return function_exists( 'wpphoto_is_wpmind_active' ) && wpphoto_is_wpmind_active();
				},
				'install_url'      => function_exists( 'self_admin_url' ) ? self_admin_url( 'plugin-install.php?s=wpmind&tab=search&type=term' ) : '',
				'learn_url'        => 'https://wpcy.com/mind/',
				'settings_url'     => $settings_url,
				'labels'           => array(
					'install'  => __( '安装插件', 'wpphoto' ),
					'activate' => __( '启用插件', 'wpphoto' ),
					'settings' => __( '打开设置', 'wpphoto' ),
					'learn'    => __( '了解更多', 'wpphoto' ),
					'dismiss'  => __( '不再提示', 'wpphoto' ),
				),
				'available_status' => array(
					'text' => __( '已就绪', 'wpphoto' ),
					'desc' => array( __( '已接通文派心思，可按本站风格与文章内容推荐高清配图。', 'wpphoto' ) ),
				),
				'installed_status' => array(
					'text' => __( '未启用', 'wpphoto' ),
					'desc' => array( __( '启用后可按本站风格与文章内容推荐高清配图。', 'wpphoto' ) ),
				),
				'setup_status'     => array(
					'text' => __( '未配置', 'wpphoto' ),
					'desc' => array( __( '配置模型后即可按本站风格与文章内容推荐高清配图。', 'wpphoto' ) ),
				),
				'missing_status'   => array(
					'text' => __( '未安装', 'wpphoto' ),
					'desc' => array( __( '安装文派心思后可按本站风格与文章内容推荐高清配图。', 'wpphoto' ) ),
				),
			);
		}

		/** Render a standard `Wenpai_Admin_Capability` row inside a `status_list` card (P-1 / P-7). */
		public static function render_capability_card( array $spec, $label ) {
			$has_cap = class_exists( 'Wenpai_Admin_Capability', false );
			$status  = $has_cap ? Wenpai_Admin_Capability::status( $spec ) : array( 'level' => 'mute', 'text' => __( '未就绪', 'wpphoto' ), 'desc' => array() );
			$actions = '';
			if ( ! empty( $status['link']['url'] ) && ! empty( $status['link']['label'] ) ) {
				$btn = array( 'label' => (string) $status['link']['label'], 'href' => (string) $status['link']['url'], 'variant' => 'ghost', 'size' => 'sm' );
				if ( ! empty( $status['link']['target'] ) ) {
					$btn['target'] = (string) $status['link']['target'];
				}
				$actions .= Wenpai_Admin_UI::button_html( $btn );
			}
			if ( ! empty( $status['dismiss']['url'] ) ) {
				$ctx      = ! empty( $status['dismiss']['context'] ) ? (string) $status['dismiss']['context'] : $label;
				$actions .= '<a class="btn btn-ghost btn-sm wenpai-dismiss" href="' . esc_url( (string) $status['dismiss']['url'] ) . '" data-wenpai-dismiss="' . esc_attr( (string) ( $status['dismiss']['slot'] ?? '' ) ) . '">'
					. esc_html( (string) ( $status['dismiss']['label'] ?? __( '不再提示', 'wpphoto' ) ) )
					. '<span class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: sibling product name. */ __( '：%s的推荐', 'wpphoto' ), $ctx ) ) . '</span></a>';
			}
			$desc  = ! empty( $status['desc'][0] ) ? (string) $status['desc'][0] : '';
			$state = 'ok' === (string) ( $status['level'] ?? '' ) ? 'ok' : ( 'warn' === (string) ( $status['level'] ?? '' ) ? 'warn' : '' );
			Wenpai_Admin_UI::card_open( array( 'tile' => false ) );
			Wenpai_Admin_UI::status_list(
				array(
					'items' => array(
						array( 'label' => $label, 'value' => '', 'state' => $state, 'state_label' => (string) ( $status['text'] ?? '' ), 'desc' => $desc, 'action_html' => '' !== $actions ? '<span class="wenpai-row">' . $actions . '</span>' : '' ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();
		}
	}
}
