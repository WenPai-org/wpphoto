<?php
/**
 * Tab 1: Gallery workbench renderer (`图库`, default landing screen) for WPPhoto (文派图库).
 *
 * Implements Scheme A (`prototypes/wpphoto/APPROVAL.md`) with v0.15.0 visual relief:
 * - Concise `<= 24` char lede
 * - Subnav: `发现精选` | `本站已入库`
 * - Clean minimal cards (`图 + 标题 + 尺寸/许可 + 导入按钮`, zero filename clutter)
 * - "加载更多图片" pagination & native `<dialog>` lightbox preview
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin_Gallery', false ) ) {

	/**
	 * Renders the primary Gallery (`图库`) screen.
	 */
	class WPPhoto_Admin_Gallery {

		public static function get_imported_items( $limit = 24 ) {
			if ( ! function_exists( 'get_posts' ) ) {
				return array();
			}
			$ids = get_posts(
				array(
					'post_type' => 'attachment', 'post_status' => 'inherit',
					'posts_per_page' => max( 1, min( 60, (int) $limit ) ), 'fields' => 'ids',
					'orderby' => 'date', 'order' => 'DESC', 'meta_key' => WPPhoto_Media_Importer::META_SOURCE_SLUG,
				)
			);
			if ( ! is_array( $ids ) || empty( $ids ) ) {
				return array();
			}
			$items = array();
			foreach ( $ids as $att_id ) {
				$att_id = (int) $att_id;
				if ( $att_id <= 0 ) {
					continue;
				}
				$slug  = (string) get_post_meta( $att_id, WPPhoto_Media_Importer::META_SOURCE_SLUG, true );
				$spdx  = (string) get_post_meta( $att_id, WPPhoto_Media_Importer::META_LICENSE_SPDX, true );
				$meta  = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $att_id ) : array();
				$thumb = function_exists( 'wp_get_attachment_image_url' ) ? (string) wp_get_attachment_image_url( $att_id, 'medium_large' ) : '';
				$full  = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $att_id ) : '';
				$items[] = array(
					'id' => $att_id, 'title' => (string) get_the_title( $att_id ), 'slug' => $slug,
					'width' => is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : 0,
					'height' => is_array( $meta ) && ! empty( $meta['height'] ) ? (int) $meta['height'] : 0,
					'license' => '' !== $spdx ? $spdx : 'CC BY 4.0',
					'thumb' => '' !== $thumb ? $thumb : $full, 'full' => '' !== $full ? $full : $thumb,
					'edit_url' => function_exists( 'get_edit_post_link' ) ? (string) get_edit_post_link( $att_id, 'raw' ) : '',
				);
			}
			return $items;
		}

		/**
		 * Render the `图库` screen.
		 *
		 * @return void
		 */
		public static function render() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only subview toggle.
			$view        = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'discover';
			$mind_status = class_exists( 'WPPhoto_Mind_Bridge', false ) ? WPPhoto_Mind_Bridge::status_snapshot() : array( 'installed' => false, 'ready' => false );
			$is_imported = 'imported' === $view;
			$is_rec      = 'recommended' === $view;
			$offline     = WPPhoto_Motu_Client::is_offline_mode();
			$gallery_cfg = WPPhoto_Motu_Client::get_settings();
			$imported    = self::get_imported_items( 24 );

			Wenpai_Admin_Shell::page_head( __( '图库', 'wpphoto' ) );

			// P-1: Always keep the discovery entry visible in subnav (`发现精选` | `智能荐图` | `本站已入库`).
			Wenpai_Admin_UI::subnav(
				array(
					'current' => $is_imported ? 'imported' : ( $is_rec ? 'recommended' : 'discover' ),
					'items'   => array(
						array( 'id' => 'discover', 'label' => __( '发现精选', 'wpphoto' ), 'url' => WPPhoto_Admin::tab_url( 'gallery' ) ),
						array( 'id' => 'recommended', 'label' => __( '智能荐图', 'wpphoto' ), 'url' => WPPhoto_Admin::tab_url( 'gallery', array( 'view' => 'recommended' ) ) ),
						array( 'id' => 'imported', 'label' => __( '本站已入库', 'wpphoto' ), 'url' => WPPhoto_Admin::tab_url( 'gallery', array( 'view' => 'imported' ) ) ),
					),
				)
			);

			echo '<div class="wenpai-stack">';

			if ( ! wpphoto_host_supports_webp() ) {
				Wenpai_Admin_UI::notice(
					array(
						'level' => 'warn',
						'text'  => __( '当前主机环境暂不支持生成 WebP 缩略图，上传前自动转 WebP 已自动停用，图库导入与图片压缩照常可用。', 'wpphoto' ),
					)
				);
			}

			if ( ! $is_imported && $offline ) {
				self::render_offline_card();
			} elseif ( $is_imported ) {
				self::render_imported_view( $imported );
			} elseif ( $is_rec ) {
				self::render_recommended_view( $mind_status );
			} else {
				self::render_discover_view( $gallery_cfg );
			}

			self::render_lightbox_dialog();

			echo '</div>';
		}

		/**
		 * Render offline-mode empty state card without raw PHP constant jargon.
		 *
		 * @return void
		 */
		private static function render_offline_card() {
			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '在线图库已暂停', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => __( '离线模式', 'wpphoto' ), 'state' => 'warn' ) ),
				)
			);
			Wenpai_Admin_UI::empty_state(
				array(
					'icon'   => 'cloud',
					'text'   => __( '当前站点处于离线模式，已暂停在线图库检索', 'wpphoto' ),
					'meta'   => __( '已入库图片、本地图片批处理与站点图标制作均可正常使用。', 'wpphoto' ),
					'action' => array(
						'label'   => __( '制作站点图标', 'wpphoto' ),
						'href'    => WPPhoto_Admin::tab_url( 'favicon' ),
						'variant' => 'primary',
					),
				)
			);
			Wenpai_Admin_UI::card_close();
		}

		/**
		 * Render the live Discover view (`发现精选`).
		 *
		 * @param array<string, mixed> $gallery_cfg Current gallery settings.
		 * @return void
		 */
		private static function render_discover_view( array $gallery_cfg ) {
			$commercial_on = ! empty( $gallery_cfg['commercial_safe_only'] );
			$quota         = WPPhoto_Motu_Client::get_quota_snapshot();
			$display       = WPPhoto_WPCY_Bridge::display_meta();
			$hide_links    = ! empty( $display['hide_links'] );
			$is_exhausted  = (int) $quota['daily_remaining'] <= 0;

			// Only show a prominent warning banner when daily HD quota is actually exhausted.
			if ( $is_exhausted ) {
				$warn_text = sprintf(
					/* translators: 1: used HD imports today, 2: daily HD import cap. */
					esc_html__( '今日免费高清额度已用完（%1$d/%2$d），继续导入将自动保存 480px 轻量预览图，访问官网原图不限。', 'wpphoto' ),
					(int) $quota['daily_cap'],
					(int) $quota['daily_cap']
				);
				$dev_url = ! $hide_links ? WPPhoto_WPCY_Bridge::outbound_url( (string) $quota['developers_url'], 'gallery_quota', $display ) : '';
				if ( ! $hide_links && '' !== $dev_url ) {
					$warn_text .= ' <a href="' . esc_url( $dev_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '获取免费密钥', 'wpphoto' ) . ' <span aria-hidden="true">↗</span><span class="screen-reader-text">' . esc_html__( '（在新标签页打开）', 'wpphoto' ) . '</span></a>';
				}
				Wenpai_Admin_UI::notice(
					array(
						'level'     => 'warn',
						'native'    => true,
						'text_html' => $warn_text,
						'attrs'     => array( 'id' => 'wpphoto-quota-notice' ),
					)
				);
			}

			$quota_pill_text = sprintf(
				/* translators: 1: remaining, 2: cap. */
				__( '今日剩余 %1$d / %2$d 张', 'wpphoto' ),
				(int) $quota['daily_remaining'],
				(int) $quota['daily_cap']
			);
			$head_html  = '<span class="wenpai-row">';
			$head_html .= '<a class="btn btn-ghost btn-sm" href="#wpphoto-inline-key-box" id="wpphoto-toggle-key-box"><span id="wpphoto-quota-inline">' . esc_html( $quota_pill_text ) . '</span></a>';
			$motu_home = ! $hide_links ? WPPhoto_WPCY_Bridge::outbound_url( WPPhoto_Motu_Client::base_url() . '/?from=wpphoto', 'gallery_head', $display ) : '';
			if ( ! $hide_links && '' !== $motu_home ) {
				$head_html .= Wenpai_Admin_UI::button_html( array( 'label' => __( '墨图拾光', 'wpphoto' ), 'href' => $motu_home, 'target' => '_blank', 'external' => true, 'variant' => 'ghost', 'size' => 'sm' ) );
			}
			if ( ! $commercial_on ) {
				$head_html .= Wenpai_Admin_UI::pill_html( array( 'text' => __( '含非商用', 'wpphoto' ), 'state' => 'warn' ) );
			}
			$head_html .= '</span>';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '搜索高清配图', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => $head_html,
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm" data-wpphoto-gallery-root>';

			WPPhoto_Admin_Overview::render_inline_key_panel( $quota, $hide_links, $display );
			echo '<div class="wenpai-row">';
			echo '<input type="search" class="regular-text" id="wpphoto-gallery-q" value="" aria-label="' . esc_attr__( '搜索图片主题关键词', 'wpphoto' ) . '" placeholder="' . esc_attr__( '输入关键词，如 山川 / 建筑 / 办公桌面 / 留白', 'wpphoto' ) . '">';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_gallery_use',
					'value' => 'all',
					'items' => array(
						'all'        => __( '全部', 'wpphoto' ),
						'web_hero'   => __( '首屏', 'wpphoto' ),
						'web_inline' => __( '配图', 'wpphoto' ),
						'dark'       => __( '深色', 'wpphoto' ),
					),
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '搜索', 'wpphoto' ),
					'variant' => 'primary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-gallery-search-btn' ),
				)
			);
			echo '</div>';
			echo '<p class="description" id="wpphoto-gallery-status">';
			$cached_feed = WPPhoto_Discover_Cache::get( $commercial_on );
			$ssr_items   = ! empty( $cached_feed['items'] ) ? $cached_feed['items'] : array();
			$has_ssr     = ! empty( $ssr_items );
			$is_stale    = $has_ssr && empty( $cached_feed['fresh'] );
			echo esc_html(
				$has_ssr
					? sprintf( /* translators: %d: photo count. */ __( '已展示 %d 张高清配图，点击图片可放大预览。', 'wpphoto' ), count( $ssr_items ) )
					: __( '按精选品质排序，导入后自动保存为本站媒体库文件。', 'wpphoto' )
			);
			echo '</p>';
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			echo '<div id="wpphoto-gallery-error" hidden>';
			Wenpai_Admin_UI::notice(
				array(
					'level'     => 'bad',
					'text_html' => esc_html__( '暂时无法连接在线图库服务，请检查网络或稍后重试。', 'wpphoto' )
						. ' <a href="' . esc_url( WPPhoto_Admin::tab_url( 'gallery' ) ) . '">' . esc_html__( '重新连接', 'wpphoto' ) . '</a>',
				)
			);
			echo '</div>';

			echo '<div class="wpphoto-picker-grid wpphoto-picker-grid--media" id="wpphoto-gallery-grid" data-wpphoto-ssr="' . ( $has_ssr ? '1' : '0' ) . '" data-wpphoto-stale="' . ( $is_stale ? '1' : '0' ) . '" aria-live="polite">';
			if ( $has_ssr ) {
				foreach ( $ssr_items as $idx => $item ) {
					self::render_discover_card( $item, (int) $idx );
				}
			} else {
				for ( $s = 0; $s < 6; $s++ ) {
					echo '<article class="wpphoto-picker-grid__card is-skeleton" aria-hidden="true"><div class="wpphoto-picker-grid__thumb"></div><div class="wpphoto-picker-grid__body"><div class="wpphoto-picker-grid__foot"><span class="wpphoto-picker-grid__skel"></span></div></div></article>';
				}
			}
			echo '</div>';

			$hide_more = ! $has_ssr || count( $ssr_items ) < WPPhoto_Discover_Cache::DEFAULT_PAGE_LIMIT;
			echo '<div class="wpphoto-picker-more" id="wpphoto-gallery-more-wrap"' . ( $hide_more ? ' hidden' : '' ) . '>';
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '加载更多', 'wpphoto' ),
					'variant' => 'secondary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-gallery-more-btn' ),
				)
			);
			echo '</div>';
		}

		private static function render_discover_card( array $item, $idx ) {
			$slug    = ! empty( $item['slug'] ) ? (string) $item['slug'] : '';
			$title   = ! empty( $item['titleZh'] ) ? (string) $item['titleZh'] : ( ! empty( $item['titleEn'] ) ? (string) $item['titleEn'] : __( '精选图片', 'wpphoto' ) );
			$thumb   = ! empty( $item['thumbUrl'] ) ? (string) $item['thumbUrl'] : (string) ( $item['previewUrl'] ?? '' );
			$preview = ! empty( $item['previewUrl'] ) ? (string) $item['previewUrl'] : $thumb;
			$dim     = ( ! empty( $item['width'] ) && ! empty( $item['height'] ) ) ? ( (int) $item['width'] . '×' . (int) $item['height'] ) : '1920px';
			$lic_arr = isset( $item['license'] ) && is_array( $item['license'] ) ? $item['license'] : array();
			$lic     = ! empty( $lic_arr['shortLabel'] ) ? (string) $lic_arr['shortLabel'] : ( ! empty( $lic_arr['spdxId'] ) ? (string) $lic_arr['spdxId'] : 'CC BY 4.0' );
			$cls     = ! empty( $item['transparentRgba'] ) ? 'wpphoto-picker-grid__thumb is-contain' : 'wpphoto-picker-grid__thumb';
			$eager   = $idx < 6;
			echo '<article class="wpphoto-picker-grid__card"><button type="button" class="' . esc_attr( $cls ) . '" data-wpphoto-preview="' . esc_url( $preview ) . '" data-wpphoto-title="' . esc_attr( $title ) . '" data-wpphoto-meta="' . esc_attr( $dim . ' · ' . $lic ) . '" data-wpphoto-slug="' . esc_attr( $slug ) . '" aria-label="' . esc_attr( $title ) . '">';
			if ( '' !== $thumb ) {
				echo '<img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $title ) . '" loading="' . ( $eager ? 'eager' : 'lazy' ) . '"' . ( $eager ? ' fetchpriority="high"' : '' ) . ' decoding="async">';
			}
			echo '</button><div class="wpphoto-picker-grid__body"><div class="wpphoto-picker-grid__foot"><span class="wpphoto-picker-grid__title" title="' . esc_attr( $title ) . '">' . esc_html( $title ) . '</span>';
			echo '<button type="button" class="btn btn-secondary btn-sm" data-wpphoto-import="' . esc_attr( $slug ) . '">' . esc_html__( '导入', 'wpphoto' ) . '</button></div></div></article>';
		}

		private static function render_recommended_view( array $mind_status ) {
			if ( empty( $mind_status['ready'] ) ) {
				$display    = WPPhoto_WPCY_Bridge::display_meta();
				$hide_links = ! empty( $display['hide_links'] ) || ! empty( $display['whitelabel'] );
				Wenpai_Admin_UI::unlock_gate(
					array(
						'requires_plugin'     => 'wpmind',
						'caller_slug'         => 'wpphoto',
						'requires_ready'      => false,
						'feature_title'       => __( '智能荐图', 'wpphoto' ),
						'feature_desc'        => __( '启用文派心思后按站点风格智能推荐配图。', 'wpphoto' ),
						'active_desc'         => __( '已启用文派心思，完成模型配置后即可使用。', 'wpphoto' ),
						'active_status_label' => __( '待配置', 'wpphoto' ),
						'active_status_state' => 'warn',
						'manage_url'          => ! empty( $mind_status['settings_url'] ) ? (string) $mind_status['settings_url'] : '',
						'manage_label'        => __( '去配置', 'wpphoto' ),
						'whitelabel'          => $hide_links,
					)
				);
				return;
			}

			$profile = WPPhoto_Mind_Bridge::get_site_profile( false, false );
			$kw_text = ! empty( $profile['keywords'] ) ? implode( ' · ', (array) $profile['keywords'] ) : '';
			$summary = ! empty( $profile['summary'] ) ? (string) $profile['summary'] : __( '按当前站点风格与内容主题推荐高清配图', 'wpphoto' );

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '智能荐图', 'wpphoto' ),
					'tip'               => __( '根据本站内容与常用风格自动推荐高清配图，导入仍按本站当日额度计算。', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => '<button type="button" class="btn btn-ghost btn-sm" id="wpphoto-rec-refresh-profile">' . esc_html__( '刷新推荐', 'wpphoto' ) . '</button>',
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm" data-wpphoto-recommended-root><div class="wenpai-row">';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_rec_use',
					'value' => 'all',
					'items' => array(
						'all'            => __( '全部版位', 'wpphoto' ),
						'web_hero'       => __( '首屏大图', 'wpphoto' ),
						'web_blog_cover' => __( '文章题图', 'wpphoto' ),
						'web_inline'     => __( '正文配图', 'wpphoto' ),
						'dark'           => __( '深色区', 'wpphoto' ),
					),
				)
			);
			echo '</div><p class="description" id="wpphoto-site-profile-meta">' . esc_html( $summary . ( '' !== $kw_text ? '（' . $kw_text . '）' : '' ) ) . '</p></div>';
			Wenpai_Admin_UI::card_close();

			echo '<div class="wpphoto-picker-grid wpphoto-picker-grid--media" id="wpphoto-gallery-grid" aria-live="polite">';
			for ( $s = 0; $s < 6; $s++ ) {
				echo '<article class="wpphoto-picker-grid__card is-skeleton" aria-hidden="true"><div class="wpphoto-picker-grid__thumb"></div><div class="wpphoto-picker-grid__body"><div class="wpphoto-picker-grid__foot"><span class="wpphoto-picker-grid__skel"></span></div></div></article>';
			}
			echo '</div>';
			echo '<div class="wpphoto-picker-more" id="wpphoto-gallery-more-wrap" hidden>' . Wenpai_Admin_UI::button_html( array( 'label' => __( '加载更多', 'wpphoto' ), 'variant' => 'secondary', 'type' => 'button', 'attrs' => array( 'id' => 'wpphoto-gallery-more-btn' ) ) ) . '</div>';
		}

		/**
		 * Render local already-imported attachments (`本站已入库`) with clean card density.
		 *
		 * @param array<int, array<string, mixed>> $items Imported local attachments.
		 * @return void
		 */
		private static function render_imported_view( array $items ) {
			$wpsss   = WPPhoto_WPCY_Bridge::wpsss_status();
			$display = WPPhoto_WPCY_Bridge::display_meta();

			$wpsss_url = WPPhoto_WPCY_Bridge::outbound_url( (string) $wpsss['install_url'], 'imported_wpsss', $display );
			if ( 'uninstalled' === $wpsss['state'] && empty( $display['hide_links'] ) && '' !== $wpsss_url ) {
				$promo_html = esc_html__( '导入的高清配图默认保存在本站服务器磁盘；搭配文派智储可自动将媒体库同步到阿里云 OSS、腾讯云 COS 或 S3 对象存储，网页仍由自己服务器输出。', 'wpphoto' )
					. ' <a href="' . esc_url( $wpsss_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '了解文派智储', 'wpphoto' ) . ' <span aria-hidden="true">↗</span><span class="screen-reader-text">' . esc_html__( '（在新标签页打开）', 'wpphoto' ) . '</span></a>';
				Wenpai_Admin_UI::notice(
					array(
						'level'     => 'info',
						'native'    => true,
						'text_html' => $promo_html,
					)
				);
			} elseif ( 'unconfigured' === $wpsss['state'] && '' !== $wpsss['settings_url'] ) {
				$cfg_html = esc_html__( '检测到文派智储已启用但尚未配置存储桶，完成配置后新导入的图库素材将自动同步上云。', 'wpphoto' )
					. ' <a href="' . esc_url( $wpsss['settings_url'] ) . '">' . esc_html__( '配置存储桶', 'wpphoto' ) . '</a>';
				Wenpai_Admin_UI::notice(
					array(
						'level'     => 'warn',
						'native'    => true,
						'text_html' => $cfg_html,
					)
				);
			}

			if ( empty( $items ) ) {
				Wenpai_Admin_UI::card_open(
					array(
						'title' => __( '本站已入库图片', 'wpphoto' ),
						'tile'  => false,
					)
				);
				Wenpai_Admin_UI::empty_state(
					array(
						'icon'   => 'image',
						'text'   => __( '本站媒体库还没有从图库导入过图片', 'wpphoto' ),
						'meta'   => __( '在「发现精选」挑选配图并导入后，图片会保存在本站媒体库并在此列出。', 'wpphoto' ),
						'action' => array(
							'label'   => __( '浏览精选配图', 'wpphoto' ),
							'href'    => WPPhoto_Admin::tab_url( 'gallery' ),
							'variant' => 'primary',
						),
					)
				);
				Wenpai_Admin_UI::card_close();
				return;
			}

			echo '<div class="wpphoto-picker-grid wpphoto-picker-grid--media" data-wpphoto-imported-grid>';
			foreach ( $items as $item ) {
				$dim        = ( $item['width'] > 0 && $item['height'] > 0 ) ? ( $item['width'] . '×' . $item['height'] ) : __( '本地图片', 'wpphoto' );
				$title      = '' !== $item['title'] ? $item['title'] : __( '已入库图片', 'wpphoto' );
				$meta       = $dim . ' · ' . $item['license'];
				$cloud_info = WPPhoto_WPCY_Bridge::attachment_wpsss_state( (int) $item['id'] );
				$pill_label = __( '已入库', 'wpphoto' );
				$pill_tone  = 'ok';
				if ( $wpsss['active'] ) {
					$pill_label = ! empty( $cloud_info['offloaded'] ) ? __( '已上云', 'wpphoto' ) : __( '仅本地', 'wpphoto' );
					$pill_tone  = ! empty( $cloud_info['offloaded'] ) ? 'ok' : 'mute';
				}

				echo '<article class="wpphoto-picker-grid__card">';
				if ( '' !== $item['thumb'] ) {
					echo '<button type="button" class="wpphoto-picker-grid__thumb" data-wpphoto-preview="' . esc_url( $item['full'] ) . '" data-wpphoto-title="' . esc_attr( $title ) . '" data-wpphoto-meta="' . esc_attr( $meta ) . '" data-wpphoto-edit="' . esc_url( $item['edit_url'] ) . '" aria-label="' . esc_attr( $title ) . '">';
					echo '<img src="' . esc_url( $item['thumb'] ) . '" alt="' . esc_attr( $title ) . '" loading="lazy">';
					echo '</button>';
				}
				echo '<div class="wpphoto-picker-grid__body">';
				echo '<div class="wpphoto-picker-grid__head">';
				echo '<span class="wpphoto-picker-grid__title">' . esc_html( $title ) . '</span>';
				echo Wenpai_Admin_UI::pill_html( array( 'text' => $pill_label, 'state' => $pill_tone ) );
				echo '</div>';
				echo '<div class="wpphoto-picker-grid__foot">';
				echo '<span class="wpphoto-picker-grid__meta">' . esc_html( $meta ) . '</span>';
				echo '<div class="wenpai-row">';
				if ( $wpsss['ready'] && empty( $cloud_info['offloaded'] ) && '' !== $wpsss['offload_url'] ) {
					echo Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '同步上云', 'wpphoto' ),
							'href'    => $wpsss['offload_url'],
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					);
				}
				if ( '' !== $item['edit_url'] ) {
					echo Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '查看媒体', 'wpphoto' ),
							'href'    => $item['edit_url'],
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					);
				}
				echo '</div></div></div></article>';
			}
			echo '</div>';
		}

		/**
		 * Render native `<dialog>` lightbox for full-image preview.
		 *
		 * @return void
		 */
		private static function render_lightbox_dialog() {
			$display = WPPhoto_WPCY_Bridge::display_meta();
			echo '<dialog class="wenpai-dialog wpphoto-picker-lightbox" id="wpphoto-lightbox-dialog" aria-labelledby="wpphoto-lightbox-title">';
			echo '<div class="wpphoto-picker-lightbox__media"><img id="wpphoto-lightbox-img" src="" alt=""></div>';
			echo '<div class="wpphoto-picker-lightbox__bar">';
			echo '<div class="wpphoto-picker-lightbox__info">';
			echo '<h3 class="wpphoto-picker-lightbox__title" id="wpphoto-lightbox-title"></h3>';
			echo '<span class="wpphoto-picker-grid__meta" id="wpphoto-lightbox-meta"></span>';
			echo '</div>';
			echo '<div class="wenpai-row">';
			if ( empty( $display['hide_links'] ) ) {
				echo '<a class="btn btn-ghost btn-sm" id="wpphoto-lightbox-web" href="#" target="_blank" rel="noopener noreferrer" hidden>' . esc_html__( '查看原图', 'wpphoto' ) . ' <span aria-hidden="true">↗</span><span class="screen-reader-text">' . esc_html__( '（在新标签页打开）', 'wpphoto' ) . '</span></a>';
			}
			echo '<button type="button" class="btn btn-primary btn-sm" id="wpphoto-lightbox-action" hidden>' . esc_html__( '导入媒体', 'wpphoto' ) . '</button>';
			echo '<a class="btn btn-secondary btn-sm" id="wpphoto-lightbox-edit" href="#" target="_blank" rel="noopener noreferrer" hidden>' . esc_html__( '查看媒体', 'wpphoto' ) . '</a>';
			echo '<button type="button" class="btn btn-ghost btn-sm" id="wpphoto-lightbox-close">' . esc_html__( '关闭', 'wpphoto' ) . '</button>';
			echo '</div>';
			echo '</div>';
			echo '</dialog>';
		}
	}
}
