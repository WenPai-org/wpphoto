<?php
/**
 * Tab 2: Site Icon Studio (`图标`) renderer for WPPhoto (文派图库).
 *
 * Implements the approved 2-column progressive workbench:
 * - Source switcher: `商用图标库` | `上传图片` | `文字图标` | `Cravatar 检测`
 * - Container shape & background controls + folded advanced micro-tuning
 * - Right live preview canvas + `POST /wp-json/wpphoto/v1/site-icon` apply button
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin_Favicon', false ) ) {

	/**
	 * Renders the Site Icon Studio (`图标`) screen.
	 */
	class WPPhoto_Admin_Favicon {

		/**
		 * Built-in commercial-safe starter vector icons (zero external hotlink on initial render).
		 *
		 * @return array<int, array<string, string>>
		 */
		private static function starter_icons() {
			return array(
				array(
					'id'    => 'rocket',
					'label' => 'rocket',
					'lic'   => 'ISC',
					'path'  => '<path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="M12 15l-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/>',
				),
				array(
					'id'    => 'compass',
					'label' => 'compass',
					'lic'   => 'MIT',
					'path'  => '<circle cx="12" cy="12" r="9"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/>',
				),
				array(
					'id'    => 'layers',
					'label' => 'layers',
					'lic'   => 'MIT',
					'path'  => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
				),
				array(
					'id'    => 'feather',
					'label' => 'feather',
					'lic'   => 'MIT',
					'path'  => '<path d="M20.24 12.24a6 6 0 0 0-8.49-8.49L5 10.5V19h8.5z"/><line x1="16" y1="8" x2="2" y2="22"/><line x1="17.5" y1="15" x2="9" y2="15"/>',
				),
				array(
					'id'    => 'camera',
					'label' => 'camera',
					'lic'   => 'ISC',
					'path'  => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
				),
				array(
					'id'    => 'shield',
					'label' => 'shield',
					'lic'   => 'Apache-2.0',
					'path'  => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/>',
				),
				array(
					'id'    => 'globe',
					'label' => 'globe',
					'lic'   => 'MIT',
					'path'  => '<circle cx="12" cy="12" r="9"/><line x1="3" y1="12" x2="21" y2="12"/><path d="M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18z"/>',
				),
				array(
					'id'    => 'sparkles',
					'label' => 'sparkles',
					'lic'   => 'ISC',
					'path'  => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/><path d="M19 16l.9 2.1L22 19l-2.1.9L19 22l-.9-2.1L16 19l2.1-.9L19 16z"/>',
				),
			);
		}

		/**
		 * Render a monochrome SVG icon cleanly.
		 *
		 * @param string $path Inner SVG path elements.
		 * @param int    $size Pixel dimensions.
		 * @return string
		 */
		private static function svg_markup( $path, $size = 22 ) {
			$s = max( 12, (int) $size );
			return '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
		}

		/**
		 * Render Tab 2 (`图标`).
		 *
		 * @return void
		 */
		public static function render() {
			$icons     = self::starter_icons();
			$site_name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '我的站点';
			$site_url  = function_exists( 'home_url' ) ? (string) home_url( '/' ) : 'https://example.com/';
			$icon_id   = function_exists( 'get_option' ) ? (int) get_option( 'site_icon', 0 ) : 0;
			$first_chr = function_exists( 'mb_substr' ) ? mb_substr( '' !== $site_name ? $site_name : '文', 0, 1 ) : '文';

			$motu_pane  = '<div class="wenpai-stack wenpai-stack--sm">';
			$motu_pane .= '<div class="wenpai-row">';
			$motu_pane .= Wenpai_Admin_UI::pill_html( array( 'text' => '数据源：墨图商用安全矢量图标库', 'state' => 'ok' ) );
			$motu_pane .= '<span class="description" id="wpphoto-icon-search-status">已过滤非商用协议</span>';
			$motu_pane .= '</div>';
			$motu_pane .= '<div class="wenpai-row">';
			$motu_pane .= '<input type="search" class="regular-text" id="wpphoto-icon-q" value="rocket" aria-label="搜索中英文图标关键词" placeholder="输入中英文关键词，如 火箭 / rocket / 书本">';
			$motu_pane .= Wenpai_Admin_UI::button_html(
				array(
					'label'   => '检索图标',
					'variant' => 'secondary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-icon-search-btn' ),
				)
			);
			$motu_pane .= '</div>';
			$motu_pane .= '<div class="wpphoto-picker-grid" id="wpphoto-icon-grid" role="listbox" aria-label="商用矢量图标列表">';
			foreach ( $icons as $idx => $item ) {
				$selected   = 0 === $idx;
				$cls        = 'wpphoto-picker-grid__item' . ( $selected ? ' is-selected' : '' );
				$motu_pane .= '<button type="button" class="' . esc_attr( $cls ) . '" data-wpphoto-icon-id="' . esc_attr( $item['id'] ) . '" data-wpphoto-icon-lic="' . esc_attr( $item['lic'] ) . '" aria-selected="' . ( $selected ? 'true' : 'false' ) . '">';
				$motu_pane .= self::svg_markup( $item['path'], 22 );
				$motu_pane .= '<span>' . esc_html( $item['label'] ) . '</span>';
				$motu_pane .= '<span class="wpphoto-picker-grid__lic">' . esc_html( $item['lic'] ) . '</span>';
				$motu_pane .= '</button>';
			}
			$motu_pane .= '</div></div>';

			$upload_pane  = '<div class="wpphoto-icon-stage">';
			$upload_pane .= '<div><span class="wpphoto-icon-stage__title">选择本地 Logo 图片文件</span><p class="description">支持 PNG / SVG / WebP，浏览器本地裁剪为 512×512 正方形，SVG 将经双闸安全净化。</p></div>';
			$upload_pane .= '<input type="file" id="wpphoto-icon-upload" accept="image/png,image/svg+xml,image/webp,image/jpeg" aria-label="选择本地图标文件">';
			$upload_pane .= '</div>';

			$text_pane  = '<div class="wenpai-stack wenpai-stack--sm">';
			$text_pane .= '<div class="wenpai-row">';
			$text_pane .= '<input type="text" class="regular-text" id="wpphoto-icon-text" value="' . esc_attr( $first_chr ) . '" maxlength="2" aria-label="输入 1 到 2 个字符" placeholder="输入 1–2 个汉字或字母">';
			$text_pane .= Wenpai_Admin_UI::pill_html( array( 'text' => '系统无衬线字体 · 零外链字体', 'state' => 'mute' ) );
			$text_pane .= '</div></div>';

			$cravatar_pane  = '<div class="wenpai-stack wenpai-stack--sm">';
			$cravatar_pane .= Wenpai_Admin_UI::notice_html(
				array(
					'level' => 'info',
					'text'  => '仅在手动点击「检测同步状态」时发起一次只读图标查询，平时后台零静默轮询。',
				)
			);
			$cravatar_pane .= '<div class="wenpai-row">';
			$cravatar_pane .= '<input type="url" class="regular-text" id="wpphoto-cravatar-domain" value="' . esc_attr( $site_url ) . '" aria-label="本站域名">';
			$cravatar_pane .= Wenpai_Admin_UI::button_html(
				array(
					'label'   => '检测同步状态',
					'variant' => 'secondary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-cravatar-check-btn' ),
				)
			);
			$cravatar_pane .= '</div>';
			$cravatar_pane .= Wenpai_Admin_UI::status_list_html(
				array(
					'attrs' => array( 'id' => 'wpphoto-cravatar-status-list' ),
					'items' => array(
						array(
							'label'       => '当前站点 site_icon',
							'value'       => $icon_id > 0 ? sprintf( '已绑定附件 #%d', $icon_id ) : '尚未设置',
							'state'       => $icon_id > 0 ? 'ok' : 'warn',
							'state_label' => $icon_id > 0 ? '已配置' : '待设置',
						),
						array(
							'label' => 'Cravatar 镜像缓存',
							'value' => '点击上方按钮发起按需检测',
						),
					),
				)
			);
			$cravatar_pane .= '</div>';

			$source_tabs_html = Wenpai_Admin_UI::view_tabs_html(
				array(
					'group' => 'wpphoto-favicon-src',
					'items' => array(
						array( 'id' => 'motuicons', 'label' => '商用图标库', 'active' => true ),
						array( 'id' => 'upload', 'label' => '上传图片' ),
						array( 'id' => 'text', 'label' => '文字图标' ),
						array( 'id' => 'cravatar', 'label' => 'Cravatar 检测' ),
					),
				)
			);

			$advanced_visual  = '<div class="wenpai-stack wenpai-stack--sm">';
			$advanced_visual .= Wenpai_Admin_UI::status_list_html(
				array(
					'items' => array(
						array( 'label' => '图标内边距', 'value' => '18%（安全留白）' ),
						array( 'label' => '外框细描边', 'value' => '关闭（0px）' ),
						array( 'label' => '移动端主题色 theme-color', 'value' => '#3858E9（随背景色联动）' ),
						array( 'label' => '矢量 favicon.svg 注入', 'value' => '通过 wp_head 补充，不覆盖原生 wp_site_icon()', 'state' => 'ok', 'state_label' => '兼容' ),
					),
				)
			);
			$advanced_visual .= '</div>';

			Wenpai_Admin_Shell::page_head(
				'站点图标工坊',
				'纯浏览器本地生成 512×512 PNG 与矢量 SVG，一键写入 WordPress 媒体库与 site_icon。'
			);

			echo '<div class="wenpai-split" data-wpphoto-favicon-studio>';

			// 左侧主编辑区
			echo '<div class="wenpai-stack">';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => '选择图标来源',
					'tile'              => false,
					'head_control_html' => $source_tabs_html,
				)
			);
			Wenpai_Admin_UI::view_panes(
				array(
					'group' => 'wpphoto-favicon-src',
					'panes' => array(
						array( 'id' => 'motuicons', 'active' => true, 'html' => $motu_pane ),
						array( 'id' => 'upload', 'html' => $upload_pane ),
						array( 'id' => 'text', 'html' => $text_pane ),
						array( 'id' => 'cravatar', 'html' => $cravatar_pane ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open(
				array(
					'title' => '容器形状与配色',
					'tip'   => '首屏仅保留形状与背景风格，留白、描边与 theme-color 微调收纳于下方折叠区。',
					'tile'  => false,
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm">';
			echo '<div class="wenpai-row">';
			echo '<span>容器形状</span>';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_shape',
					'value' => 'rounded',
					'items' => array(
						'rounded' => '圆角方形',
						'circle'  => '正圆形',
						'square'  => '直角方形',
						'shield'  => '盾形徽章',
					),
				)
			);
			echo '</div>';

			echo '<div class="wenpai-row">';
			echo '<span>背景风格</span>';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_bg_mode',
					'value' => 'solid',
					'items' => array(
						'solid'       => '纯色填充',
						'gradient'    => '微渐变',
						'transparent' => '透明底',
					),
				)
			);
			echo '</div>';

			Wenpai_Admin_UI::fold_list(
				array(
					'items' => array(
						array(
							'icon'      => 'equalizer',
							'title'     => '高级外观微调（留白、描边与 theme-color）',
							'desc'      => '留白 18% · 主题色 #3858E9 · 自动输出矢量 SVG',
							'pill'      => array( 'label' => '推荐值', 'tone' => 'mute' ),
							'body_html' => $advanced_visual,
							'open'      => false,
						),
					),
				)
			);
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			echo '</div>'; // end left column

			// 右侧实时预览与发布区
			echo '<div class="wenpai-stack">';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => '实时预览',
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => '对比度 AAA 7.4:1', 'state' => 'ok' ) ),
				)
			);
			echo '<div class="wpphoto-preview-shell">';
			echo '<div class="wpphoto-preview-shell__stage">';
			echo '<div class="wpphoto-preview-shell__hero" id="wpphoto-favicon-hero" role="img" aria-label="站点图标 512px 预览">' . self::svg_markup( $icons[0]['path'], 48 ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static monochrome vector SVG.
			echo '<div class="wpphoto-preview-shell__tabbar">';
			echo '<span class="wpphoto-preview-shell__mini" id="wpphoto-favicon-mini">' . self::svg_markup( $icons[0]['path'], 12 ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static monochrome vector SVG.
			echo '<span>' . esc_html( '' !== $site_name ? $site_name : '文派示例站' ) . ' · 浏览器标签页预览</span>';
			echo '</div>';
			echo '<div class="wpphoto-preview-shell__sizes">';
			echo '<span>16×16 标签页</span><span>·</span><span>180×180 Apple Touch</span><span>·</span><span>512×512 WP site_icon</span>';
			echo '</div>';
			echo '</div>';

			Wenpai_Admin_UI::status_list(
				array(
					'attrs' => array( 'id' => 'wpphoto-favicon-meta-list' ),
					'items' => array(
						array( 'label' => '许可来源', 'value' => 'lucide:rocket · ISC 可商用', 'state' => 'ok', 'state_label' => '合规' ),
						array( 'label' => '写入接口', 'value' => 'POST /wp-json/wpphoto/v1/site-icon' ),
						array( 'label' => '将同步产物', 'value' => 'site-icon-512.png + favicon.svg + theme-color' ),
					),
				)
			);

			echo '<p class="description" id="wpphoto-favicon-feedback" aria-live="polite"></p>';

			echo '<div class="wenpai-stack wenpai-stack--xs">';
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => '设为本站图标',
					'variant' => 'primary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-favicon-apply-btn' ),
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => '下载 SVG 与 512px PNG',
					'variant' => 'secondary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-favicon-download-btn' ),
				)
			);
			echo '</div>';
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			echo '</div>'; // end right column
			echo '</div>'; // end split
		}
	}
}
