<?php
/**
 * Tab 2 (`图标`) Subview 3: Simplified Site Icon ZIP Importer & Previewer (`站点图标`).
 *
 * Thin-plugin + thick-web-tool workflow:
 * - Direct link to `motucloud.com/favicon/?from=wpphoto` for full visual icon design & 8-piece ZIP export
 * - Clean drag-and-drop import of `motu_favicon_kit.zip` (auto-detecting 512px PNG, vector `favicon.svg`,
 *   and `site.webmanifest` theme color) or a single PNG/SVG/JPG/WebP image
 * - Lightweight display adjustments (`theme_color`, SVG vector toggle, collapsible Cravatar check)
 * - Live browser-tab + 512px preview & 1-click apply to WordPress site icon
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin_Favicon', false ) ) {

	/**
	 * Renders the simplified Site Icon (`站点图标`) importer & preview screen.
	 */
	class WPPhoto_Admin_Favicon {

		/**
		 * Compute WCAG 2.1 contrast ratio helper (kept for shared color/smoke compatibility).
		 *
		 * @param string $hex Hex color (`#RRGGBB`).
		 * @return array{ratio:string,pill:string,state:string,fg:string}
		 */
		public static function wcag_contrast_summary( $hex ) {
			$clean = ltrim( trim( (string) $hex ), '#' );
			$clean = 6 === strlen( $clean ) ? $clean : '3858E9';
			$rgb   = array(
				hexdec( substr( $clean, 0, 2 ) ) / 255,
				hexdec( substr( $clean, 2, 2 ) ) / 255,
				hexdec( substr( $clean, 4, 2 ) ) / 255,
			);
			foreach ( $rgb as $i => $c ) {
				$rgb[ $i ] = $c <= 0.03928 ? ( $c / 12.92 ) : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			}
			$l1   = ( 0.2126 * $rgb[0] ) + ( 0.7152 * $rgb[1] ) + ( 0.0722 * $rgb[2] );
			$vs_w = 1.05 / ( $l1 + 0.05 );
			$vs_d = ( $l1 + 0.05 ) / 0.0628;
			$fg   = $vs_w >= $vs_d ? '#FFFFFF' : '#1E1E1E';
			$rat  = max( $vs_w, $vs_d );
			$pill = $rat >= 7.0 ? __( '极高对比', 'wpphoto' ) : ( $rat >= 4.5 ? __( '对比达标', 'wpphoto' ) : __( '对比偏低', 'wpphoto' ) );
			return array(
				'ratio' => number_format( $rat, 1 ) . ':1',
				'pill'  => $pill,
				'state' => $rat >= 4.5 ? 'ok' : 'warn',
				'fg'    => $fg,
			);
		}

		/**
		 * Render standalone fallback wrapper.
		 *
		 * @return void
		 */
		public static function render() {
			Wenpai_Admin_Shell::page_head( __( '站点图标', 'wpphoto' ) );
			self::render_studio();
		}

		/**
		 * Render the simplified 2-column Site Icon ZIP importer & live preview.
		 *
		 * @return void
		 */
		public static function render_studio() {
			$site_name   = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '';
			$site_url    = function_exists( 'home_url' ) ? (string) home_url( '/' ) : 'https://wpcy.com/';
			$icon_id     = function_exists( 'get_option' ) ? (int) get_option( 'site_icon', 0 ) : 0;
			$icon_url    = ( $icon_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) ? (string) wp_get_attachment_image_url( $icon_id, 'full' ) : '';
			$meta_opt    = class_exists( 'WPPhoto_REST_Site_Icon', false ) ? WPPhoto_REST_Site_Icon::META_OPTION : 'wpphoto_site_icon_meta';
			$saved_meta  = function_exists( 'get_option' ) ? get_option( $meta_opt, array() ) : array();
			$has_svg_now = is_array( $saved_meta ) && ! empty( $saved_meta['svg_markup'] );
			$theme_hex   = ( is_array( $saved_meta ) && ! empty( $saved_meta['theme_color'] ) )
				? strtoupper( (string) $saved_meta['theme_color'] )
				: ( class_exists( 'WPPhoto_WPCY_Bridge', false ) ? WPPhoto_WPCY_Bridge::brand_accent_color() : '#3858E9' );
			$display     = WPPhoto_WPCY_Bridge::display_meta();
			$offline     = WPPhoto_Motu_Client::is_offline_mode();
			$hide_links  = ! empty( $display['hide_links'] ) || $offline;
			$web_url     = WPPhoto_WPCY_Bridge::motucloud_tool_url( 'favicon' );

			echo '<div class="wenpai-stack" data-wpphoto-favicon-studio>';

			if ( ! $hide_links ) {
				$guide_html = esc_html__( '推荐使用墨图在线站点图标工具设计完整多尺寸图标并下载 ZIP 包，再拖入下方一键识别并应用到当前网站。', 'wpphoto' )
					. ' <a href="' . esc_url( $web_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '前往墨图在线设计图标 ↗', 'wpphoto' ) . '</a>';
				Wenpai_Admin_UI::notice(
					array(
						'level'     => 'info',
						'native'    => true,
						'text_html' => $guide_html,
					)
				);
			}

			echo '<div class="wenpai-split wpphoto-preview-split">';

			// Left column: ZIP / Image Dropzone + Light Adjustments.
			echo '<div class="wenpai-stack wpphoto-preview-split__col">';

			$head_btn = ! $hide_links
				? Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '在线设计 ↗', 'wpphoto' ),
						'href'    => $web_url,
						'target'  => '_blank',
						'variant' => 'secondary',
						'size'    => 'sm',
					)
				)
				: '';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '导入站点图标包', 'wpphoto' ),
					'tip'               => __( '自动识别墨图导出的完整站点图标 ZIP 包（含 512px PNG、矢量 SVG 与主题色），也支持直接选择单张 PNG、SVG 或 WebP 图片。', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => $head_btn,
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm">';
			echo '<label class="wpphoto-batch-dropzone" id="wpphoto-favicon-dropzone" for="wpphoto-favicon-file">';
			echo '<span class="wpphoto-batch-dropzone__icon">' . Wenpai_Admin_Icons::svg( 'upload' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span class="wpphoto-batch-dropzone__title">' . esc_html__( '拖入墨图图标 ZIP 包，或选择单张 PNG / SVG 图片', 'wpphoto' ) . '</span>';
			echo '<span class="wpphoto-batch-dropzone__sub" id="wpphoto-favicon-drop-hint">' . esc_html__( '支持 motu_favicon_kit.zip 及单张 PNG / SVG / WebP，自动提取多尺寸图标与主题色。', 'wpphoto' ) . '</span>';
			echo '<input type="file" id="wpphoto-favicon-file" hidden accept=".zip,application/zip,image/png,image/svg+xml,image/webp,image/jpeg">';
			echo '</label>';
			echo '<p class="description" id="wpphoto-favicon-parse-status" aria-live="polite"></p>';
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			// Light display & output adjustments.
			Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '显示与输出调整', 'wpphoto' ),
					'tile'  => false,
					'class' => 'wpphoto-preview-split__fill',
				)
			);
			echo '<div class="wpphoto-icon-tuning">';

			echo '<div class="wpphoto-icon-tuning__row">';
			echo '<label class="wpphoto-icon-tuning__label" for="wpphoto-favicon-color-hex">' . esc_html__( '移动端主题色', 'wpphoto' ) . '</label>';
			echo '<div class="wpphoto-icon-tuning__ctrl"><div class="wenpai-color-capsule"><span class="wenpai-color-capsule__swatch"><input type="color" id="wpphoto-favicon-color-picker" value="' . esc_attr( strtolower( $theme_hex ) ) . '" aria-label="' . esc_attr__( '选择移动端主题色', 'wpphoto' ) . '"></span>';
			echo '<span class="wenpai-row-sep" aria-hidden="true"></span><input type="text" id="wpphoto-favicon-color-hex" value="' . esc_attr( $theme_hex ) . '" maxlength="7" aria-label="' . esc_attr__( '主题色十六进制色值', 'wpphoto' ) . '"></div></div>';
			echo '</div>';

			echo '<div class="wpphoto-icon-tuning__row">';
			echo '<label class="wpphoto-icon-tuning__label" for="wpphoto-favicon-svg-toggle">' . esc_html__( '启用矢量图标输出', 'wpphoto' ) . '</label>';
			echo '<div class="wpphoto-icon-tuning__ctrl"><label class="wenpai-switch"><input type="checkbox" role="switch" class="wenpai-switch__input" id="wpphoto-favicon-svg-toggle" value="1"' . ( $has_svg_now ? ' checked' : '' ) . '><span class="wenpai-switch__track" aria-hidden="true"></span><span class="wenpai-switch__state" aria-hidden="true"><span class="wenpai-switch__on">' . esc_html__( '已开启', 'wpphoto' ) . '</span><span class="wenpai-switch__off">' . esc_html__( '未开启', 'wpphoto' ) . '</span></span></label></div>';
			echo '</div>';

			echo '<div class="wpphoto-icon-tuning__row wpphoto-icon-tuning__row--top">';
			echo '<label class="wpphoto-icon-tuning__label" for="wpphoto-cravatar-domain">' . esc_html__( '初认图标同步检测', 'wpphoto' ) . '</label>';
			echo '<div class="wpphoto-icon-tuning__ctrl">';
			echo '<div class="wpphoto-icon-tuning__probe"><input type="url" class="regular-text" id="wpphoto-cravatar-domain" value="' . esc_attr( $site_url ) . '" aria-label="' . esc_attr__( '本站网址', 'wpphoto' ) . '">';
			echo Wenpai_Admin_UI::button_html( array( 'label' => __( '检测同步', 'wpphoto' ), 'variant' => 'secondary', 'type' => 'button', 'attrs' => array( 'id' => 'wpphoto-cravatar-check-btn' ) ) ) . '</div>';
			echo '<p class="wenpai-field__desc" id="wpphoto-cravatar-result">' . esc_html__( '点击后查询一次图标镜像缓存，平时不发请求。', 'wpphoto' ) . '</p>';
			echo '</div>';
			echo '</div>';

			echo '</div>';
			Wenpai_Admin_UI::card_close();

			echo '</div>';

			// Right column: Live Preview & Apply.
			echo '<div class="wenpai-stack wpphoto-preview-split__col">';
			$status_pill = Wenpai_Admin_UI::pill_html(
				array(
					'text'  => $icon_id > 0 ? __( '已设置', 'wpphoto' ) : __( '未设置', 'wpphoto' ),
					'state' => $icon_id > 0 ? 'ok' : 'warn',
					'attrs' => array( 'id' => 'wpphoto-favicon-status-pill' ),
				)
			);
			Wenpai_Admin_UI::card_open( array( 'title' => __( '实时预览', 'wpphoto' ), 'tile' => false, 'class' => 'wpphoto-preview-split__fill', 'head_actions_html' => $status_pill ) );
			echo '<div class="wpphoto-preview-shell"><div class="wpphoto-preview-shell__stage">';

			$hero_inner = '' !== $icon_url
				? '<img src="' . esc_url( $icon_url ) . '" alt="' . esc_attr__( '当前站点图标预览', 'wpphoto' ) . '" width="96" height="96">'
				: Wenpai_Admin_Icons::svg( 'sparkle' );
			$mini_inner = '' !== $icon_url
				? '<img src="' . esc_url( $icon_url ) . '" alt="" width="16" height="16">'
				: Wenpai_Admin_Icons::svg( 'sparkle' );

			echo '<div class="wpphoto-preview-shell__hero" id="wpphoto-favicon-hero" role="img" aria-label="' . esc_attr__( '站点图标 512px 预览', 'wpphoto' ) . '">' . $hero_inner . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<div class="wpphoto-preview-shell__tabbar"><span class="wpphoto-preview-shell__mini" id="wpphoto-favicon-mini">' . $mini_inner . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span>' . esc_html( '' !== $site_name ? $site_name : __( '当前网站', 'wpphoto' ) ) . ' · ' . esc_html__( '浏览器标签预览', 'wpphoto' ) . '</span></div>';
			echo '<div class="wpphoto-preview-shell__sizes"><span>' . esc_html__( '16×16 浏览器标签', 'wpphoto' ) . '</span><span>·</span><span>' . esc_html__( '180×180 手机桌面', 'wpphoto' ) . '</span><span>·</span><span>' . esc_html__( '512×512 站点图标', 'wpphoto' ) . '</span></div>';
			echo '</div>';

			Wenpai_Admin_UI::status_list(
				array(
					'attrs' => array( 'id' => 'wpphoto-favicon-meta-list' ),
					'items' => array(
						array(
							'label' => __( '当前来源', 'wpphoto' ),
							'value' => $icon_id > 0
								? sprintf( /* translators: %d: attachment ID. */ __( '已绑定站点图标附件 #%d', 'wpphoto' ), $icon_id )
								: __( '等待拖入图标包或图片', 'wpphoto' ),
						),
						array(
							'label' => __( '矢量图标', 'wpphoto' ),
							'value' => $has_svg_now ? __( '已包含高清矢量图标', 'wpphoto' ) : __( '待导入或未开启', 'wpphoto' ),
						),
						array(
							'label' => __( '主题配色', 'wpphoto' ),
							'value' => $theme_hex,
						),
					),
				)
			);

			echo '<p class="description" id="wpphoto-favicon-feedback" aria-live="polite"></p>';
			echo '<div class="wenpai-stack wenpai-stack--xs wpphoto-preview-shell__foot">';
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '设为站点图标', 'wpphoto' ),
					'variant' => 'primary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-favicon-apply-btn', 'disabled' => 'disabled' ),
				)
			);
			echo '</div></div>';
			Wenpai_Admin_UI::card_close();
			echo '</div>';

			echo '</div></div>';
		}
	}
}
