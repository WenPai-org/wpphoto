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
				$slug   = (string) get_post_meta( $att_id, WPPhoto_Media_Importer::META_SOURCE_SLUG, true );
				$spdx   = (string) get_post_meta( $att_id, WPPhoto_Media_Importer::META_LICENSE_SPDX, true );
				$meta   = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $att_id ) : array();
				$width  = is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : 0;
				$height = is_array( $meta ) && ! empty( $meta['height'] ) ? (int) $meta['height'] : 0;
				$thumb  = function_exists( 'wp_get_attachment_image_url' ) ? (string) wp_get_attachment_image_url( $att_id, 'medium_large' ) : '';
				$full   = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $att_id ) : '';
				if ( '' === $thumb ) {
					$thumb = $full;
				}
				$items[] = array(
					'id'       => $att_id,
					'title'    => (string) get_the_title( $att_id ),
					'slug'     => $slug,
					'width'    => $width,
					'height'   => $height,
					'license'  => '' !== $spdx ? $spdx : 'CC BY 4.0',
					'thumb'    => $thumb,
					'full'     => '' !== $full ? $full : $thumb,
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
				'preview_1920' => __( '1920px 高清', 'wpphoto' ),
				'preview_1280' => __( '1280px 标清', 'wpphoto' ),
				'original'     => __( '原始大图', 'wpphoto' ),
			);
			$variant_label  = isset( $variant_labels[ $gallery_cfg['default_variant'] ] )
				? $variant_labels[ $gallery_cfg['default_variant'] ]
				: __( '1920px 高清', 'wpphoto' );

			Wenpai_Admin_Shell::page_head(
				__( '图库', 'wpphoto' ),
				__( '检索可商用高清配图，零外链保存到本站媒体库', 'wpphoto' ),
				'<div class="wenpai-head-actions">' . Wenpai_Admin_UI::button_html(
					array(
						'label'   => sprintf(
							/* translators: %s: default image import size label. */
							__( '规格：%s', 'wpphoto' ),
							$variant_label
						),
						'href'    => WPPhoto_Admin::tab_url( 'settings' ),
						'variant' => 'secondary',
					)
				) . '</div>'
			);

			Wenpai_Admin_UI::subnav(
				array(
					'current' => $is_imported ? 'imported' : 'discover',
					'items'   => array(
						array(
							'id'    => 'discover',
							'label' => __( '发现精选', 'wpphoto' ),
							'url'   => WPPhoto_Admin::tab_url( 'gallery' ),
						),
						array(
							'id'    => 'imported',
							'label' => __( '本站已入库', 'wpphoto' ),
							'badge' => $imp_count > 0 ? (string) $imp_count : '',
							'url'   => WPPhoto_Admin::tab_url( 'gallery', array( 'view' => 'imported' ) ),
						),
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
			} else {
				self::render_discover_view( $gallery_cfg );
			}

			self::render_bottom_status_bar();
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

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '搜索高清配图', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html(
						array(
							'text'  => $commercial_on ? __( '仅可商用', 'wpphoto' ) : __( '全部素材', 'wpphoto' ),
							'state' => $commercial_on ? 'ok' : 'mute',
						)
					),
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm" data-wpphoto-gallery-root>';
			echo '<div class="wenpai-row">';
			echo '<input type="search" class="regular-text" id="wpphoto-gallery-q" value="" aria-label="' . esc_attr__( '搜索图片主题关键词', 'wpphoto' ) . '" placeholder="' . esc_attr__( '输入关键词，如 山川 / 建筑 / 办公桌面 / 留白', 'wpphoto' ) . '">';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_gallery_use',
					'value' => 'all',
					'items' => array(
						'all'     => __( '全部', 'wpphoto' ),
						'hero'    => __( '首屏', 'wpphoto' ),
						'article' => __( '配图', 'wpphoto' ),
						'dark'    => __( '深色', 'wpphoto' ),
					),
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '搜索图片', 'wpphoto' ),
					'variant' => 'primary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-gallery-search-btn' ),
				)
			);
			echo '</div>';
			echo '<p class="description" id="wpphoto-gallery-status">' . esc_html__( '按精选品质排序，导入后自动保存为本站媒体库文件。', 'wpphoto' ) . '</p>';
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			echo '<section class="wpphoto-picker-grid__daily" id="wpphoto-daily-banner" aria-label="' . esc_attr__( '今日一图精选', 'wpphoto' ) . '" hidden></section>';

			echo '<div id="wpphoto-gallery-error" hidden>';
			Wenpai_Admin_UI::notice(
				array(
					'level'     => 'bad',
					'text_html' => esc_html__( '暂时无法连接在线图库服务，请检查网络或稍后重试。', 'wpphoto' )
						. ' <a href="' . esc_url( WPPhoto_Admin::tab_url( 'gallery' ) ) . '">' . esc_html__( '重新连接', 'wpphoto' ) . '</a>',
				)
			);
			echo '</div>';

			echo '<div class="wpphoto-picker-grid wpphoto-picker-grid--media" id="wpphoto-gallery-grid" aria-live="polite">';
			echo '<article class="wpphoto-picker-grid__card"><div class="wpphoto-picker-grid__body"><span class="wpphoto-picker-grid__title">' . esc_html__( '正在加载精选图片', 'wpphoto' ) . '</span><span class="wpphoto-picker-grid__meta">' . esc_html__( '按当前筛选条件读取可商用高清配图。', 'wpphoto' ) . '</span></div></article>';
			echo '</div>';

			echo '<div class="wpphoto-picker-more" id="wpphoto-gallery-more-wrap" hidden>';
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '加载更多图片', 'wpphoto' ),
					'variant' => 'secondary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-gallery-more-btn' ),
				)
			);
			echo '</div>';
		}

		/**
		 * Render local already-imported attachments (`本站已入库`) with clean card density.
		 *
		 * @param array<int, array<string, mixed>> $items Imported local attachments.
		 * @return void
		 */
		private static function render_imported_view( array $items ) {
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
				$dim   = ( $item['width'] > 0 && $item['height'] > 0 ) ? ( $item['width'] . '×' . $item['height'] ) : __( '本地图片', 'wpphoto' );
				$title = '' !== $item['title'] ? $item['title'] : __( '已入库图片', 'wpphoto' );
				$meta  = $dim . ' · ' . $item['license'];

				echo '<article class="wpphoto-picker-grid__card">';
				if ( '' !== $item['thumb'] ) {
					echo '<button type="button" class="wpphoto-picker-grid__thumb" data-wpphoto-preview="' . esc_url( $item['full'] ) . '" data-wpphoto-title="' . esc_attr( $title ) . '" data-wpphoto-meta="' . esc_attr( $meta ) . '" data-wpphoto-edit="' . esc_url( $item['edit_url'] ) . '" aria-label="' . esc_attr( $title ) . '">';
					echo '<img src="' . esc_url( $item['thumb'] ) . '" alt="' . esc_attr( $title ) . '" loading="lazy">';
					echo '</button>';
				}
				echo '<div class="wpphoto-picker-grid__body">';
				echo '<div class="wpphoto-picker-grid__head">';
				echo '<span class="wpphoto-picker-grid__title">' . esc_html( $title ) . '</span>';
				echo Wenpai_Admin_UI::pill_html( array( 'text' => __( '已入库', 'wpphoto' ), 'state' => 'ok' ) );
				echo '</div>';
				echo '<div class="wpphoto-picker-grid__foot">';
				echo '<span class="wpphoto-picker-grid__meta">' . esc_html( $meta ) . '</span>';
				if ( '' !== $item['edit_url'] ) {
					echo Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '查看附件', 'wpphoto' ),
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
		 * Render native `<dialog>` lightbox for full-image preview.
		 *
		 * @return void
		 */
		private static function render_lightbox_dialog() {
			echo '<dialog class="wenpai-dialog wpphoto-picker-lightbox" id="wpphoto-lightbox-dialog" aria-labelledby="wpphoto-lightbox-title">';
			echo '<div class="wpphoto-picker-lightbox__media"><img id="wpphoto-lightbox-img" src="" alt=""></div>';
			echo '<div class="wpphoto-picker-lightbox__bar">';
			echo '<div class="wpphoto-picker-lightbox__info">';
			echo '<h3 class="wpphoto-picker-lightbox__title" id="wpphoto-lightbox-title"></h3>';
			echo '<span class="wpphoto-picker-grid__meta" id="wpphoto-lightbox-meta"></span>';
			echo '</div>';
			echo '<div class="wenpai-row">';
			echo '<button type="button" class="btn btn-primary btn-sm" id="wpphoto-lightbox-action" hidden>' . esc_html__( '导入媒体库', 'wpphoto' ) . '</button>';
			echo '<a class="btn btn-secondary btn-sm" id="wpphoto-lightbox-edit" href="#" hidden>' . esc_html__( '查看附件', 'wpphoto' ) . '</a>';
			echo '<button type="button" class="btn btn-ghost btn-sm" id="wpphoto-lightbox-close">' . esc_html__( '关闭预览', 'wpphoto' ) . '</button>';
			echo '</div>';
			echo '</div>';
			echo '</dialog>';
		}

		/**
		 * Render calm single-line bottom status strip for Site Icon + Progressive Reveal + Ecosystem synergy.
		 *
		 * @return void
		 */
		private static function render_bottom_status_bar() {
			$has_site_icon = function_exists( 'get_option' ) && (int) get_option( 'site_icon', 0 ) > 0;
			$reveal_on     = WPPhoto_CyberCDN_Reveal::is_enabled();
			$wpcy_on       = wpphoto_is_wpcy_active();
			$wpsss_on      = wpphoto_is_wpsss_active();

			$title_parts = array(
				$has_site_icon ? __( '站点图标已设置', 'wpphoto' ) : __( '站点图标未设置', 'wpphoto' ),
				$reveal_on ? __( '大图渐进加载已开启', 'wpphoto' ) : __( '大图渐进加载未开启', 'wpphoto' ),
			);

			$sub_parts = array();
			if ( $wpcy_on ) {
				$sub_parts[] = __( '文派叶子已协同', 'wpphoto' );
			}
			if ( $wpsss_on ) {
				$sub_parts[] = __( '文派智储对象存储已协同', 'wpphoto' );
			}
			if ( empty( $sub_parts ) ) {
				$sub_parts[] = __( '支持本地图片批处理与 SVG 安全上传过滤', 'wpphoto' );
			}

			$icon_cls = 'wpphoto-site-badge__icon' . ( $has_site_icon ? '' : ' is-empty' );
			echo '<div class="wpphoto-site-badge" role="region" aria-label="' . esc_attr__( '站点图标与媒体状态摘要', 'wpphoto' ) . '">';
			echo '<div class="wpphoto-site-badge__lead">';
			echo '<span class="' . esc_attr( $icon_cls ) . '">' . Wenpai_Admin_Icons::svg( 'sparkle' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built-in kit SVG.
			echo '<div class="wpphoto-site-badge__meta">';
			echo '<span class="wpphoto-site-badge__title">' . esc_html( implode( ' · ', $title_parts ) ) . '</span>';
			echo '<span class="wpphoto-site-badge__sub">' . esc_html( implode( ' · ', $sub_parts ) ) . '</span>';
			echo '</div></div>';
			echo '<div class="wenpai-row">';
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => $has_site_icon ? __( '修改图标', 'wpphoto' ) : __( '设置图标', 'wpphoto' ),
					'href'    => WPPhoto_Admin::tab_url( 'favicon' ),
					'variant' => 'ghost',
					'size'    => 'sm',
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '修改设置', 'wpphoto' ),
					'href'    => WPPhoto_Admin::tab_url( 'settings' ),
					'variant' => 'ghost',
					'size'    => 'sm',
				)
			);
			echo '</div></div>';
		}
	}
}
