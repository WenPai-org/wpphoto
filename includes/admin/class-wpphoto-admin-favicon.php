<?php
/**
 * Tab 2: Site Icon Studio (`图标`) renderer for WPPhoto (文派图库).
 *
 * Implements the 2-column progressive workbench with genuine interactive controls:
 * - Source switcher: `商用图标` | `上传图片` | `文字图标` | `初认图标`
 * - 4 container shapes (`圆角方形` / `正圆形` / `直角方形` / `盾形徽章`) × 3 background modes (`纯色填充` / `柔和渐变` / `透明底`)
 * - Real `外观微调` fold: kit `.wenpai-color-capsule` + live WCAG 2.1 contrast calculation,
 *   padding slider (`10%–30%`, default `18%`), and thin border switch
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
		public static function starter_icons() {
			return array(
				array( 'id' => 'rocket', 'label' => __( '火箭', 'wpphoto' ), 'lic' => 'ISC', 'path' => '<path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="M12 15l-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/>' ),
				array( 'id' => 'compass', 'label' => __( '指南针', 'wpphoto' ), 'lic' => 'MIT', 'path' => '<circle cx="12" cy="12" r="9"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/>' ),
				array( 'id' => 'layers', 'label' => __( '图层', 'wpphoto' ), 'lic' => 'MIT', 'path' => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>' ),
				array( 'id' => 'feather', 'label' => __( '羽毛', 'wpphoto' ), 'lic' => 'MIT', 'path' => '<path d="M20.24 12.24a6 6 0 0 0-8.49-8.49L5 10.5V19h8.5z"/><line x1="16" y1="8" x2="2" y2="22"/><line x1="17.5" y1="15" x2="9" y2="15"/>' ),
				array( 'id' => 'camera', 'label' => __( '相机', 'wpphoto' ), 'lic' => 'ISC', 'path' => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>' ),
				array( 'id' => 'shield', 'label' => __( '护盾', 'wpphoto' ), 'lic' => 'Apache-2.0', 'path' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/>' ),
				array( 'id' => 'globe', 'label' => __( '地球', 'wpphoto' ), 'lic' => 'MIT', 'path' => '<circle cx="12" cy="12" r="9"/><line x1="3" y1="12" x2="21" y2="12"/><path d="M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18z"/>' ),
				array( 'id' => 'sparkles', 'label' => __( '星芒', 'wpphoto' ), 'lic' => 'ISC', 'path' => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/><path d="M19 16l.9 2.1L22 19l-2.1.9L19 22l-.9-2.1L16 19l2.1-.9L19 16z"/>' ),
			);
		}

		/**
		 * Render a monochrome picker icon SVG cleanly.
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
		 * Build 512x512 composite SVG supporting `rounded`, `circle`, `square`, `shield`
		 * and `solid`, `gradient`, `transparent` identically across SSR and JS export.
		 *
		 * @param string $inner_path24 24x24 vector path markup.
		 * @param string $shape        `rounded`|`circle`|`square`|`shield`.
		 * @param string $bg_mode      `solid`|`gradient`|`transparent`.
		 * @param string $hex          Primary hex color (`#RRGGBB`).
		 * @param int    $pad_pct      Padding percentage (`10..30`).
		 * @param bool   $stroke_on    Whether outer thin border is enabled.
		 * @param int    $display_px   Display width/height attribute.
		 * @return string
		 */
		public static function build_composite_svg( $inner_path24, $shape = 'rounded', $bg_mode = 'solid', $hex = '#3858E9', $pad_pct = 18, $stroke_on = false, $display_px = 96 ) {
			$clean_hex = preg_match( '/^#[0-9A-Fa-f]{6}$/', (string) $hex ) ? strtoupper( (string) $hex ) : '#3858E9';
			$pad_pct   = max( 10, min( 30, (int) $pad_pct ) );
			$fg        = 'transparent' === $bg_mode ? $clean_hex : self::ideal_foreground( $clean_hex );
			$px        = max( 14, (int) $display_px );

			$defs = '';
			$fill = 'none';
			if ( 'solid' === $bg_mode ) {
				$fill = $clean_hex;
			} elseif ( 'gradient' === $bg_mode ) {
				$defs = '<defs><linearGradient id="wpphoto-bg-grad" x1="0%" y1="0%" x2="100%" y2="100%">'
					. '<stop offset="0%" stop-color="' . self::shift_hex( $clean_hex, 26 ) . '"/>'
					. '<stop offset="100%" stop-color="' . self::shift_hex( $clean_hex, -28 ) . '"/>'
					. '</linearGradient></defs>';
				$fill = 'url(#wpphoto-bg-grad)';
			}

			$stroke_attrs = '';
			if ( $stroke_on ) {
				$stroke_col   = 'transparent' === $bg_mode ? $clean_hex : $fg;
				$stroke_op    = 'transparent' === $bg_mode ? '0.35' : '0.28';
				$stroke_attrs = ' stroke="' . $stroke_col . '" stroke-opacity="' . $stroke_op . '" stroke-width="14"';
			}

			$bg_el = '';
			if ( 'transparent' !== $bg_mode || $stroke_on ) {
				$ins  = $stroke_on ? 7 : 0;
				$side = 512 - ( 2 * $ins );
				if ( 'circle' === $shape ) {
					$bg_el = '<circle cx="256" cy="256" r="' . ( $stroke_on ? 245 : 256 ) . '" fill="' . $fill . '"' . $stroke_attrs . '/>';
				} elseif ( 'square' === $shape ) {
					$bg_el = '<rect x="' . $ins . '" y="' . $ins . '" width="' . $side . '" height="' . $side . '" rx="0" fill="' . $fill . '"' . $stroke_attrs . '/>';
				} elseif ( 'shield' === $shape ) {
					$bg_el = '<path d="M256 20 L460 92 V244 C460 374 372 462 256 496 C140 462 52 374 52 244 V92 Z" fill="' . $fill . '"' . $stroke_attrs . ' stroke-linejoin="round"/>';
				} else {
					$bg_el = '<rect x="' . $ins . '" y="' . $ins . '" width="' . $side . '" height="' . $side . '" rx="112" fill="' . $fill . '"' . $stroke_attrs . '/>';
				}
			}

			$usable = 512 * ( 1 - 2 * ( $pad_pct / 100 ) );
			$scale  = round( $usable / 24, 4 );
			$offset = round( ( 512 - ( 24 * $scale ) ) / 2, 2 );
			$inner  = '<g transform="translate(' . $offset . ',' . $offset . ') scale(' . $scale . ')" fill="none" stroke="' . $fg . '" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $inner_path24 . '</g>';

			return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="' . $px . '" height="' . $px . '" aria-hidden="true">' . $defs . $bg_el . $inner . '</svg>';
		}

		/**
		 * Compute true WCAG 2.1 contrast ratio against ideal foreground.
		 *
		 * @param string $hex Background hex color (`#RRGGBB`).
		 * @return array{ratio:string,pill:string,state:string,fg:string}
		 */
		public static function wcag_contrast_summary( $hex ) {
			$fg    = self::ideal_foreground( $hex );
			$l1    = self::relative_luminance( $hex );
			$l2    = self::relative_luminance( $fg );
			$ratio = ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );

			if ( $ratio >= 7.0 ) {
				$pill  = __( '极高对比', 'wpphoto' );
				$state = 'ok';
			} elseif ( $ratio >= 4.5 ) {
				$pill  = __( '对比达标', 'wpphoto' );
				$state = 'ok';
			} elseif ( $ratio >= 3.0 ) {
				$pill  = __( '图形达标', 'wpphoto' );
				$state = 'ok';
			} else {
				$pill  = __( '对比偏低', 'wpphoto' );
				$state = 'warn';
			}

			return array(
				'ratio' => number_format( $ratio, 1 ) . ':1',
				'pill'  => $pill,
				'state' => $state,
				'fg'    => $fg,
			);
		}

		/**
		 * Compute WCAG 2.1 relative luminance for `#RRGGBB`.
		 *
		 * @param string $hex Hex color.
		 * @return float
		 */
		private static function relative_luminance( $hex ) {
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
			return ( 0.2126 * $rgb[0] ) + ( 0.7152 * $rgb[1] ) + ( 0.0722 * $rgb[2] );
		}

		/**
		 * Choose `#FFFFFF` or `#1E1E1E` foreground for best WCAG contrast.
		 *
		 * @param string $hex Background hex color.
		 * @return string
		 */
		private static function ideal_foreground( $hex ) {
			$lum      = self::relative_luminance( $hex );
			$vs_white = 1.05 / ( $lum + 0.05 );
			$dark_lum = self::relative_luminance( '#1E1E1E' );
			$vs_dark  = ( max( $lum, $dark_lum ) + 0.05 ) / ( min( $lum, $dark_lum ) + 0.05 );
			return $vs_white >= $vs_dark ? '#FFFFFF' : '#1E1E1E';
		}

		/**
		 * Lighten or darken `#RRGGBB` by signed channel delta.
		 *
		 * @param string $hex   Base hex color.
		 * @param int    $delta Signed RGB delta.
		 * @return string
		 */
		private static function shift_hex( $hex, $delta ) {
			$clean = ltrim( trim( (string) $hex ), '#' );
			$clean = 6 === strlen( $clean ) ? $clean : '3858E9';
			$r     = max( 0, min( 255, hexdec( substr( $clean, 0, 2 ) ) + (int) $delta ) );
			$g     = max( 0, min( 255, hexdec( substr( $clean, 2, 2 ) ) + (int) $delta ) );
			$b     = max( 0, min( 255, hexdec( substr( $clean, 4, 2 ) ) + (int) $delta ) );
			return sprintf( '#%02X%02X%02X', $r, $g, $b );
		}

		/**
		 * Render Tab 2 (`图标`) standalone fallback wrapper.
		 *
		 * @return void
		 */
		public static function render() {
			Wenpai_Admin_Shell::page_head( __( '站点图标', 'wpphoto' ) );
			self::render_studio();
		}

		/**
		 * Render the Site Icon Studio (`站点图标`) 2-column workbench body.
		 *
		 * @return void
		 */
		public static function render_studio() {
			$icons     = self::starter_icons();
			$site_name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '';
			$site_url  = function_exists( 'home_url' ) ? (string) home_url( '/' ) : 'https://wpcy.com/';
			$icon_id   = function_exists( 'get_option' ) ? (int) get_option( 'site_icon', 0 ) : 0;
			$first_chr = function_exists( 'mb_substr' ) ? mb_substr( '' !== $site_name ? $site_name : __( '文', 'wpphoto' ), 0, 1 ) : __( '文', 'wpphoto' );
			$brand_hex = class_exists( 'WPPhoto_WPCY_Bridge', false ) ? WPPhoto_WPCY_Bridge::brand_accent_color() : '#3858E9';
			$contrast  = self::wcag_contrast_summary( $brand_hex );

			$motu_pane  = '<div class="wenpai-stack wenpai-stack--sm">';
			$motu_pane .= '<div class="wenpai-row">' . Wenpai_Admin_UI::pill_html( array( 'text' => __( '可商用', 'wpphoto' ), 'state' => 'ok' ) );
			$motu_pane .= '<span class="description" id="wpphoto-icon-search-status">' . esc_html__( '仅显示开源可商用矢量图标', 'wpphoto' ) . '</span></div>';
			$motu_pane .= '<div class="wenpai-row">';
			$motu_pane .= '<input type="search" class="regular-text" id="wpphoto-icon-q" value="rocket" aria-label="' . esc_attr__( '搜索图标关键词', 'wpphoto' ) . '" placeholder="' . esc_attr__( '输入关键词，如 火箭 / 相机 / 地球 / rocket', 'wpphoto' ) . '">';
			$motu_pane .= Wenpai_Admin_UI::button_html( array( 'label' => __( '搜索图标', 'wpphoto' ), 'variant' => 'secondary', 'type' => 'button', 'attrs' => array( 'id' => 'wpphoto-icon-search-btn' ) ) );
			$motu_pane .= '</div>';
			$motu_pane .= '<div class="wpphoto-picker-grid" id="wpphoto-icon-grid" role="listbox" aria-label="' . esc_attr__( '商用矢量图标列表', 'wpphoto' ) . '">';
			foreach ( $icons as $idx => $item ) {
				$selected   = 0 === $idx;
				$cls        = 'wpphoto-picker-grid__item' . ( $selected ? ' is-selected' : '' );
				$motu_pane .= '<button type="button" class="' . esc_attr( $cls ) . '" data-wpphoto-icon-id="' . esc_attr( $item['id'] ) . '" data-wpphoto-icon-label="' . esc_attr( $item['label'] ) . '" data-wpphoto-icon-lic="' . esc_attr( $item['lic'] ) . '" aria-selected="' . ( $selected ? 'true' : 'false' ) . '">';
				$motu_pane .= self::svg_markup( $item['path'], 22 ) . '<span>' . esc_html( $item['label'] ) . '</span><span class="wpphoto-picker-grid__lic">' . esc_html( $item['lic'] ) . '</span></button>';
			}
			$motu_pane .= '</div></div>';

			$upload_pane  = '<div class="wpphoto-icon-stage">';
			$upload_pane .= '<div><span class="wpphoto-icon-stage__title">' . esc_html__( '选择本地图形文件', 'wpphoto' ) . '</span><p class="description">' . esc_html__( '支持 PNG、SVG、WebP 与 JPEG，自动居中裁切为 512×512 正方形图标。', 'wpphoto' ) . '</p></div>';
			$upload_pane .= '<input type="file" id="wpphoto-icon-upload" accept="image/png,image/svg+xml,image/webp,image/jpeg" aria-label="' . esc_attr__( '选择本地图标文件', 'wpphoto' ) . '"></div>';

			$text_pane  = '<div class="wenpai-stack wenpai-stack--sm"><div class="wenpai-row">';
			$text_pane .= '<input type="text" class="regular-text" id="wpphoto-icon-text" value="' . esc_attr( $first_chr ) . '" maxlength="2" aria-label="' . esc_attr__( '输入 1 到 2 个字符', 'wpphoto' ) . '" placeholder="' . esc_attr__( '输入 1–2 个汉字或字母', 'wpphoto' ) . '">';
			$text_pane .= Wenpai_Admin_UI::pill_html( array( 'text' => __( '系统字体', 'wpphoto' ), 'state' => 'mute' ) ) . '</div></div>';

			$cravatar_pane  = '<div class="wenpai-stack wenpai-stack--sm">';
			$cravatar_pane .= Wenpai_Admin_UI::notice_html( array( 'level' => 'info', 'text' => __( '仅在点击「检测同步状态」时查询一次初认（Cravatar）图标镜像，平时后台不会自动发起请求。', 'wpphoto' ) ) );
			$cravatar_pane .= '<div class="wenpai-row"><input type="url" class="regular-text" id="wpphoto-cravatar-domain" value="' . esc_attr( $site_url ) . '" aria-label="' . esc_attr__( '本站网址', 'wpphoto' ) . '">';
			$cravatar_pane .= Wenpai_Admin_UI::button_html( array( 'label' => __( '检测同步状态', 'wpphoto' ), 'variant' => 'secondary', 'type' => 'button', 'attrs' => array( 'id' => 'wpphoto-cravatar-check-btn' ) ) ) . '</div>';
			$cravatar_pane .= Wenpai_Admin_UI::status_list_html(
				array(
					'attrs' => array( 'id' => 'wpphoto-cravatar-status-list' ),
					'items' => array(
						array(
							'label'       => __( '本站当前图标', 'wpphoto' ),
							'value'       => $icon_id > 0 ? sprintf( /* translators: %d: attachment ID. */ __( '已绑定媒体附件 #%d', 'wpphoto' ), $icon_id ) : __( '尚未设置', 'wpphoto' ),
							'state'       => $icon_id > 0 ? 'ok' : 'warn',
							'state_label' => $icon_id > 0 ? __( '已设置', 'wpphoto' ) : __( '未设置', 'wpphoto' ),
						),
						array( 'label' => __( '初认镜像状态', 'wpphoto' ), 'value' => __( '点击上方按钮发起按需检测', 'wpphoto' ) ),
					),
				)
			);
			$cravatar_pane .= '</div>';

			$source_tabs_html = Wenpai_Admin_UI::view_tabs_html(
				array(
					'group' => 'wpphoto-favicon-src',
					'items' => array(
						array( 'id' => 'motuicons', 'label' => __( '商用图标', 'wpphoto' ), 'active' => true ),
						array( 'id' => 'upload', 'label' => __( '上传图片', 'wpphoto' ) ),
						array( 'id' => 'text', 'label' => __( '文字图标', 'wpphoto' ) ),
						array( 'id' => 'cravatar', 'label' => __( '初认图标', 'wpphoto' ) ),
					),
				)
			);

			$advanced_visual  = '<div class="wpphoto-icon-tuning">';
			$advanced_visual .= '<div class="wpphoto-icon-tuning__row"><label class="wpphoto-icon-tuning__label" for="wpphoto-favicon-color-hex">' . esc_html__( '图标主色', 'wpphoto' ) . '</label>';
			$advanced_visual .= '<div class="wenpai-color-capsule"><span class="wenpai-color-capsule__swatch"><input type="color" id="wpphoto-favicon-color-picker" value="' . esc_attr( strtolower( $brand_hex ) ) . '" aria-label="' . esc_attr__( '选择图标主色', 'wpphoto' ) . '"></span>';
			$advanced_visual .= '<span class="wenpai-row-sep" aria-hidden="true"></span><input type="text" id="wpphoto-favicon-color-hex" value="' . esc_attr( $brand_hex ) . '" maxlength="7" aria-label="' . esc_attr__( '主色十六进制色值', 'wpphoto' ) . '"></div></div>';

			$advanced_visual .= '<div class="wpphoto-icon-tuning__row"><label class="wpphoto-icon-tuning__label" for="wpphoto-favicon-padding">' . esc_html__( '图形留白比例', 'wpphoto' ) . '</label>';
			$advanced_visual .= '<div class="wenpai-row"><input type="range" class="wpphoto-icon-range" id="wpphoto-favicon-padding" min="10" max="30" step="1" value="18">';
			$advanced_visual .= '<span class="wpphoto-icon-tuning__val" id="wpphoto-favicon-padding-val">18%</span></div></div>';

			$advanced_visual .= '<div class="wpphoto-icon-tuning__row"><label class="wpphoto-icon-tuning__label" for="wpphoto-favicon-stroke">' . esc_html__( '外框细描边', 'wpphoto' ) . '</label>';
			$advanced_visual .= '<label class="wenpai-switch"><input type="checkbox" role="switch" class="wenpai-switch__input" id="wpphoto-favicon-stroke" value="1"><span class="wenpai-switch__track" aria-hidden="true"></span><span class="wenpai-switch__state" aria-hidden="true"><span class="wenpai-switch__on">' . esc_html__( '已开启', 'wpphoto' ) . '</span><span class="wenpai-switch__off">' . esc_html__( '未开启', 'wpphoto' ) . '</span></span></label></div>';
			$advanced_visual .= '</div>';

			echo '<div class="wenpai-split" data-wpphoto-favicon-studio>';
			echo '<div class="wenpai-stack">';

			Wenpai_Admin_UI::card_open( array( 'title' => __( '图标来源', 'wpphoto' ), 'tile' => false, 'head_control_html' => $source_tabs_html ) );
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
					'title' => __( '形状与配色', 'wpphoto' ),
					'tip'   => __( '选择图标外框形状与背景填充方式；展开下方外观微调可修改主色、留白比例与外框细描边。', 'wpphoto' ),
					'tile'  => false,
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm">';
			echo '<div class="wpphoto-icon-tuning__row"><span class="wpphoto-icon-tuning__label">' . esc_html__( '外框形状', 'wpphoto' ) . '</span>';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_shape',
					'value' => 'rounded',
					'items' => array(
						'rounded' => __( '圆角方形', 'wpphoto' ),
						'circle'  => __( '正圆形', 'wpphoto' ),
						'square'  => __( '直角方形', 'wpphoto' ),
						'shield'  => __( '盾形徽章', 'wpphoto' ),
					),
				)
			);
			echo '</div>';

			echo '<div class="wpphoto-icon-tuning__row"><span class="wpphoto-icon-tuning__label">' . esc_html__( '背景风格', 'wpphoto' ) . '</span>';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_bg_mode',
					'value' => 'solid',
					'items' => array(
						'solid'       => __( '纯色填充', 'wpphoto' ),
						'gradient'    => __( '柔和渐变', 'wpphoto' ),
						'transparent' => __( '透明底', 'wpphoto' ),
					),
				)
			);
			echo '</div>';

			Wenpai_Admin_UI::fold_list(
				array(
					'items' => array(
						array(
							'icon'      => 'equalizer',
							'title'     => __( '外观微调', 'wpphoto' ),
							'desc'      => __( '主色 #3858E9 · 留白 18% · 无描边', 'wpphoto' ),
							'pill'      => array( 'label' => __( '默认配置', 'wpphoto' ), 'tone' => 'mute' ),
							'body_html' => $advanced_visual,
							'open'      => false,
						),
					),
				)
			);
			echo '</div>';
			Wenpai_Admin_UI::card_close();
			echo '</div>';

			echo '<div class="wenpai-stack">';
			$contrast_head  = '<span class="wenpai-row" id="wpphoto-favicon-contrast-wrap">';
			$contrast_head .= '<span class="description" id="wpphoto-favicon-contrast-ratio">' . esc_html( $contrast['ratio'] ) . '</span>';
			$contrast_head .= Wenpai_Admin_UI::pill_html( array( 'text' => $contrast['pill'], 'state' => $contrast['state'], 'attrs' => array( 'id' => 'wpphoto-favicon-contrast-pill' ) ) );
			$contrast_head .= '</span>';

			Wenpai_Admin_UI::card_open( array( 'title' => __( '实时预览', 'wpphoto' ), 'tile' => false, 'head_actions_html' => $contrast_head ) );
			echo '<div class="wpphoto-preview-shell"><div class="wpphoto-preview-shell__stage">';
			echo '<div class="wpphoto-preview-shell__hero" id="wpphoto-favicon-hero" role="img" aria-label="' . esc_attr__( '站点图标 512px 预览', 'wpphoto' ) . '">' . self::build_composite_svg( $icons[0]['path'], 'rounded', 'solid', $brand_hex, 18, false, 96 ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<div class="wpphoto-preview-shell__tabbar"><span class="wpphoto-preview-shell__mini" id="wpphoto-favicon-mini">' . self::build_composite_svg( $icons[0]['path'], 'rounded', 'solid', $brand_hex, 18, false, 16 ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span>' . esc_html( '' !== $site_name ? $site_name : __( '当前网站', 'wpphoto' ) ) . ' · ' . esc_html__( '浏览器标签预览', 'wpphoto' ) . '</span></div>';
			echo '<div class="wpphoto-preview-shell__sizes"><span>' . esc_html__( '16×16 浏览器标签', 'wpphoto' ) . '</span><span>·</span><span>' . esc_html__( '180×180 手机桌面', 'wpphoto' ) . '</span><span>·</span><span>' . esc_html__( '512×512 站点图标', 'wpphoto' ) . '</span></div>';
			echo '</div>';

			Wenpai_Admin_UI::status_list(
				array(
					'attrs' => array( 'id' => 'wpphoto-favicon-meta-list' ),
					'items' => array(
						array( 'label' => __( '图形来源', 'wpphoto' ), 'value' => __( '内置矢量图标 火箭 · ISC', 'wpphoto' ), 'state' => 'ok', 'state_label' => __( '可商用', 'wpphoto' ) ),
						array( 'label' => __( '保存位置', 'wpphoto' ), 'value' => __( '本站媒体库与站点图标', 'wpphoto' ) ),
						array( 'label' => __( '导出格式', 'wpphoto' ), 'value' => __( '512px PNG 与矢量 SVG', 'wpphoto' ) ),
					),
				)
			);

			echo '<p class="description" id="wpphoto-favicon-feedback" aria-live="polite"></p>';
			echo '<div class="wenpai-stack wenpai-stack--xs">';
			echo Wenpai_Admin_UI::button_html( array( 'label' => __( '设为站点图标', 'wpphoto' ), 'variant' => 'primary', 'type' => 'button', 'attrs' => array( 'id' => 'wpphoto-favicon-apply-btn' ) ) );
			echo Wenpai_Admin_UI::button_html( array( 'label' => __( '下载图标文件', 'wpphoto' ), 'variant' => 'secondary', 'type' => 'button', 'attrs' => array( 'id' => 'wpphoto-favicon-download-btn' ) ) );
			echo '</div></div>';
			Wenpai_Admin_UI::card_close();
			echo '</div></div>';
		}
	}
}
