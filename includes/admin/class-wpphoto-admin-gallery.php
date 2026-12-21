<?php
/**
 * Tab 1: Gallery workbench renderer (`图库`, default landing screen) for WPPhoto (文派图库).
 *
 * Implements Scheme A (`prototypes/wpphoto/APPROVAL.md`):
 * - Subnav: `发现精选` | `本站已入库`
 * - Search bar + usage filter (`全部` / `首屏` / `配图` / `暗黑`)
 * - 「今日一图」 featured card + 3-column live MotuPhotos gallery grid
 * - Offline mode / host WebP degradation notices + calm bottom status bar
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

		/**
		 * Query local attachments previously imported from MotuCloud Photos.
		 *
		 * @param int $limit Max items to return.
		 * @return array<int, array<string, mixed>>
		 */
		public static function get_imported_items( $limit = 24 ) {
			if ( ! function_exists( 'get_posts' ) ) {
				return array();
			}

			$ids = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => max( 1, min( 60, (int) $limit ) ),
					'fields'         => 'ids',
					'orderby'        => 'date',
					'order'          => 'DESC',
					'meta_key'       => WPPhoto_Media_Importer::META_SOURCE_SLUG,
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
				$slug    = (string) get_post_meta( $att_id, WPPhoto_Media_Importer::META_SOURCE_SLUG, true );
				$spdx    = (string) get_post_meta( $att_id, WPPhoto_Media_Importer::META_LICENSE_SPDX, true );
				$index   = (string) get_post_meta( $att_id, WPPhoto_Media_Importer::META_MOTU_INDEX, true );
				$meta    = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $att_id ) : array();
				$width   = is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : 0;
				$height  = is_array( $meta ) && ! empty( $meta['height'] ) ? (int) $meta['height'] : 0;
				$file    = function_exists( 'get_attached_file' ) ? basename( (string) get_attached_file( $att_id ) ) : ( 'motu-' . $slug . '.webp' );
				$thumb   = function_exists( 'wp_get_attachment_image_url' ) ? (string) wp_get_attachment_image_url( $att_id, 'medium_large' ) : '';
				if ( '' === $thumb && function_exists( 'wp_get_attachment_url' ) ) {
					$thumb = (string) wp_get_attachment_url( $att_id );
				}
				$items[] = array(
					'id'       => $att_id,
					'title'    => (string) get_the_title( $att_id ),
					'slug'     => $slug,
					'filename' => $file,
					'width'    => $width,
					'height'   => $height,
					'license'  => '' !== $spdx ? $spdx : 'CC BY 4.0',
					'index'    => $index,
					'thumb'    => $thumb,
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
			$is_imported = 'imported' === $view;
			$offline     = WPPhoto_Motu_Client::is_offline_mode();
			$gallery_cfg = WPPhoto_Motu_Client::get_settings();
			$imported    = self::get_imported_items( 24 );
			$imp_count   = count( $imported );

			$variant_labels = array(
				'preview_1920' => '1920px WebP',
				'preview_1280' => '1280px WebP',
				'original'     => '4K 原图',
			);
			$variant_label  = isset( $variant_labels[ $gallery_cfg['default_variant'] ] )
				? $variant_labels[ $gallery_cfg['default_variant'] ]
				: '1920px WebP';

			Wenpai_Admin_Shell::page_head(
				'图库',
				'按主题、用途与可商用条件检索墨图高清实拍，一键零外链导入本站媒体库，自动规范 motu- 文件名并写入署名。',
				'<div class="wenpai-head-actions">' . Wenpai_Admin_UI::button_html(
					array(
						'label'   => '导入规格：' . $variant_label,
						'href'    => WPPhoto_Admin::tab_url( 'settings' ),
						'variant' => 'secondary',
					)
				) . '</div>'
			);

			$imp_label = $imp_count > 0 ? sprintf( '本站已入库（%d）', $imp_count ) : '本站已入库';
			Wenpai_Admin_UI::subnav(
				array(
					'current' => $is_imported ? 'imported' : 'discover',
					'items'   => array(
						array( 'id' => 'discover', 'label' => '发现精选', 'url' => WPPhoto_Admin::tab_url( 'gallery' ) ),
						array( 'id' => 'imported', 'label' => $imp_label, 'url' => WPPhoto_Admin::tab_url( 'gallery', array( 'view' => 'imported' ) ) ),
					),
				)
			);

			echo '<div class="wenpai-stack">';

			if ( ! wpphoto_host_supports_webp() ) {
				Wenpai_Admin_UI::notice(
					array(
						'level' => 'warn',
						'text'  => '当前主机 PHP 环境不支持 WebP 缩略图生成（wp_image_editor_supports 未通过）。上传前自动转 WebP 已自动停用，其余本地压缩与图库导入不受影响。',
					)
				);
			}

			if ( ! $is_imported && $offline ) {
				self::render_offline_card();
			} elseif ( $is_imported ) {
				self::render_imported_view( $imported );
			} else {
				self::render_discover_view( $gallery_cfg );
			}

			self::render_bottom_status_bar();

			echo '</div>';
		}

		/**
		 * Render offline-mode empty state card.
		 *
		 * @return void
		 */
		private static function render_offline_card() {
			Wenpai_Admin_UI::card_open(
				array(
					'title'             => '在线图库检索当前不可用',
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => '离线模式', 'state' => 'warn' ) ),
				)
			);
			Wenpai_Admin_UI::empty_state(
				array(
					'icon'   => 'cloud',
					'text'   => '站点已启用 WENPAI_OFFLINE_MODE 离线模式',
					'meta'   => '离线模式下不会向 photos.motucloud.com 发起外网检索；已入库媒体、上传前本地预处理、SVG 安全净化与图标工坊照常运行。',
					'action' => array(
						'label'   => '前往站点图标工坊',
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

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => '检索可商用高清实拍',
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html(
						array(
							'text'  => $commercial_on ? '仅可商用已开启' : '含编辑类素材',
							'state' => $commercial_on ? 'ok' : 'mute',
						)
					),
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm" data-wpphoto-gallery-root>';
			echo '<div class="wenpai-row">';
			echo '<input type="search" class="regular-text" id="wpphoto-gallery-q" value="" aria-label="搜索中文或英文主题关键词" placeholder="输入关键词，如 峡湾 / 建筑 / 极简留白 / 桌面">';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_gallery_use',
					'value' => 'all',
					'items' => array(
						'all'     => '全部',
						'hero'    => '首屏',
						'article' => '配图',
						'dark'    => '暗黑',
					),
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => '检索素材',
					'variant' => 'primary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-gallery-search-btn' ),
				)
			);
			echo '</div>';
			echo '<p class="description" id="wpphoto-gallery-status">当前排序：精选推荐 · 默认零外链边缘直取并自动去重。</p>';
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			// 「今日一图」容器（由 wpphoto-admin.js 异步拉取 GET /wpphoto/v1/daily 填充，不阻塞首屏 PHP 渲染）
			echo '<section class="wpphoto-picker-grid__daily" id="wpphoto-daily-banner" aria-label="今日一图精选" hidden></section>';

			// 错误提示容器（仅上游连接失败时显示）
			echo '<div id="wpphoto-gallery-error" hidden>';
			Wenpai_Admin_UI::notice(
				array(
					'level'     => 'bad',
					'text_html' => '暂时无法连接墨图图库服务（photos.motucloud.com 响应超时）。本站已入库媒体与图标工坊继续正常工作。<a href="' . esc_url( WPPhoto_Admin::tab_url( 'gallery' ) ) . '">重新检测连接</a>',
				)
			);
			echo '</div>';

			// 3 列实拍网格（由 wpphoto-admin.js 异步加载 GET /wpphoto/v1/search 并支持一键 POST /wpphoto/v1/import）
			echo '<div class="wpphoto-picker-grid wpphoto-picker-grid--media" id="wpphoto-gallery-grid" aria-live="polite">';
			echo '<article class="wpphoto-picker-grid__card"><div class="wpphoto-picker-grid__body"><span class="wpphoto-picker-grid__title">正在加载墨图精选实拍…</span><span class="wpphoto-picker-grid__meta">首次连接将按当前设置拉取可商用高清素材。</span></div></article>';
			echo '</div>';
		}

		/**
		 * Render local already-imported attachments (`本站已入库`).
		 *
		 * @param array<int, array<string, mixed>> $items Imported local attachments.
		 * @return void
		 */
		private static function render_imported_view( array $items ) {
			if ( empty( $items ) ) {
				Wenpai_Admin_UI::card_open(
					array(
						'title' => '本站已入库素材',
						'tile'  => false,
					)
				);
				Wenpai_Admin_UI::empty_state(
					array(
						'icon'   => 'image',
						'text'   => '还没有从墨图图库导入过素材',
						'meta'   => '前往「发现精选」检索并一键导入，附件会自动统一为 motu- 文件名并写入规范署名。',
						'action' => array(
							'label'   => '前往发现精选',
							'href'    => WPPhoto_Admin::tab_url( 'gallery' ),
							'variant' => 'primary',
						),
					)
				);
				Wenpai_Admin_UI::card_close();
				return;
			}

			echo '<div class="wpphoto-picker-grid wpphoto-picker-grid--media">';
			foreach ( $items as $item ) {
				$dim = ( $item['width'] > 0 && $item['height'] > 0 ) ? ( $item['width'] . '×' . $item['height'] ) : '本地附件';
				echo '<article class="wpphoto-picker-grid__card">';
				if ( '' !== $item['thumb'] ) {
					echo '<div class="wpphoto-picker-grid__thumb"><img src="' . esc_url( $item['thumb'] ) . '" alt="' . esc_attr( $item['title'] ) . '" loading="lazy"></div>';
				}
				echo '<div class="wpphoto-picker-grid__body">';
				echo '<div class="wpphoto-picker-grid__head">';
				echo '<span class="wpphoto-picker-grid__title">' . esc_html( '' !== $item['title'] ? $item['title'] : $item['filename'] ) . '</span>';
				echo Wenpai_Admin_UI::pill_html( array( 'text' => '已入库', 'state' => 'ok' ) );
				echo '</div>';
				echo '<div class="wpphoto-picker-grid__meta">' . esc_html( $dim . ( '' !== $item['index'] ? ' · 墨图指数 ' . $item['index'] : '' ) ) . '</div>';
				echo '<div class="wpphoto-picker-grid__meta">' . esc_html( $item['filename'] ) . '</div>';
				echo '<div class="wpphoto-picker-grid__foot">';
				echo '<span class="wpphoto-picker-grid__meta">' . esc_html( $item['license'] ) . '</span>';
				if ( '' !== $item['edit_url'] ) {
					echo Wenpai_Admin_UI::button_html(
						array(
							'label'   => '查看附件',
							'href'    => $item['edit_url'],
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					);
				}
				echo '</div></div></article>';
			}
			echo '</div>';
		}

		/**
		 * Render calm single-line bottom status strip for Site Icon + Preupload + Ecosystem synergy.
		 *
		 * @return void
		 */
		private static function render_bottom_status_bar() {
			$has_site_icon = function_exists( 'get_option' ) && (int) get_option( 'site_icon', 0 ) > 0;
			$reveal_on     = WPPhoto_CyberCDN_Reveal::is_enabled();
			$wpcy_on       = wpphoto_is_wpcy_active();
			$wpsss_on      = wpphoto_is_wpsss_active();

			$title_parts = array(
				$has_site_icon ? '站点图标已生效' : '站点图标尚未设置',
				$reveal_on ? 'CyberCDN 大图渐进显影已开启' : 'CyberCDN 渐进显影已关闭',
			);

			$sub_parts = array();
			if ( $wpcy_on ) {
				$sub_parts[] = '已联动文派叶子（WPCY）站内工具箱';
			}
			if ( $wpsss_on ) {
				$sub_parts[] = '已协同文派智储（WPSSS）对象存储';
			}
			if ( empty( $sub_parts ) ) {
				$sub_parts[] = '本地独立运行 · 支持 SVG 双闸安全净化与浏览器端本地压缩';
			}

			$icon_cls = 'wpphoto-site-badge__icon' . ( $has_site_icon ? '' : ' is-empty' );
			echo '<div class="wpphoto-site-badge" role="region" aria-label="站点图标与媒体状态摘要">';
			echo '<div class="wpphoto-site-badge__lead">';
			echo '<span class="' . esc_attr( $icon_cls ) . '">' . Wenpai_Admin_Icons::svg( 'sparkle' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built-in kit SVG.
			echo '<div class="wpphoto-site-badge__meta">';
			echo '<span class="wpphoto-site-badge__title">' . esc_html( implode( ' · ', $title_parts ) ) . '</span>';
			echo '<span class="wpphoto-site-badge__sub">' . esc_html( implode( ' · ', $sub_parts ) ) . '</span>';
			echo '</div></div>';
			echo '<div class="wenpai-row">';
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => $has_site_icon ? '设计图标' : '设置站点图标',
					'href'    => WPPhoto_Admin::tab_url( 'favicon' ),
					'variant' => 'ghost',
					'size'    => 'sm',
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => '调整设置',
					'href'    => WPPhoto_Admin::tab_url( 'settings' ),
					'variant' => 'ghost',
					'size'    => 'sm',
				)
			);
			echo '</div></div>';
		}
	}
}
