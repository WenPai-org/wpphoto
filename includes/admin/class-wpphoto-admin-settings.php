<?php
/**
 * Tab 3: Settings (`设置`) renderer for WPPhoto (文派图库).
 *
 * Implements the approved v0.15.0 single-column card stream with `简单 / 高级`
 * mode_switch, `layout => 'row'` two-column fields, D-51 `?` tip popovers,
 * real `depends_on` visibility, advanced `?section=` grouping with per-section
 * save protection, and sticky `savebar`.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin_Settings', false ) ) {

	/**
	 * Renders the Settings (`设置`) screen.
	 */
	class WPPhoto_Admin_Settings {

		/**
		 * Advanced-mode `?section=` map.
		 *
		 * @return array<string, string>
		 */
		public static function advanced_sections() {
			return array(
				'gallery'   => '图库与接口',
				'preupload' => '上传预处理',
				'security'  => '安全与入口',
			);
		}

		/**
		 * Render Tab 3 (`设置`).
		 *
		 * @param Wenpai_Admin_Settings|null $settings Registered settings instance.
		 * @return void
		 */
		public static function render( $settings ) {
			if ( ! $settings instanceof Wenpai_Admin_Settings ) {
				Wenpai_Admin_UI::notice(
					array(
						'level' => 'bad',
						'text'  => '设置引擎尚未初始化，请刷新页面重试。',
					)
				);
				return;
			}

			$mode        = Wenpai_Admin_UI::mode();
			$is_advanced = 'advanced' === $mode;
			$sections    = self::advanced_sections();
			$section     = Wenpai_Admin_UI::section( $sections, 'gallery' );
			$simple_url  = WPPhoto_Admin::tab_url( 'settings', array( 'mode' => 'simple' ) );
			$adv_url     = WPPhoto_Admin::tab_url(
				'settings',
				array(
					'mode'    => 'advanced',
					'section' => $section,
				)
			);

			$mode_switch_html = Wenpai_Admin_UI::mode_switch_html(
				array(
					'label' => '设置视图',
					'items' => array(
						array( 'label' => '简单', 'href' => $simple_url, 'current' => ! $is_advanced ),
						array( 'label' => '高级', 'href' => $adv_url, 'current' => $is_advanced ),
					),
				)
			);

			Wenpai_Admin_Shell::page_head(
				'设置',
				$is_advanced
					? '高级模式按分组管理开发者密钥、本地压缩与水印参数、外部接口开关及后台快捷入口，保存当前分组不会重置其他分组。'
					: '管理图库默认导入规格、CyberCDN 渐进显影、上传前本地预处理与 SVG 安全白名单。',
				$mode_switch_html
			);

			if ( $is_advanced ) {
				$subnav_items = array();
				foreach ( $sections as $sec_id => $sec_label ) {
					$subnav_items[] = array(
						'id'    => $sec_id,
						'label' => $sec_label,
						'url'   => WPPhoto_Admin::tab_url(
							'settings',
							array(
								'mode'    => 'advanced',
								'section' => $sec_id,
							)
						),
					);
				}
				Wenpai_Admin_UI::subnav(
					array(
						'current' => $section,
						'label'   => '高级设置分组',
						'items'   => $subnav_items,
					)
				);
			}

			$active_tab_marker = $is_advanced ? $section : 'simple';

			echo '<form method="post" action="' . esc_url( $settings->form_action() ) . '" class="wenpai-stack">';
			$settings->form_fields();
			echo $settings->tab_input_html( $active_tab_marker ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.
			echo $settings->notices_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.

			if ( ! $is_advanced ) {
				self::render_simple_cards( $settings );
			} else {
				self::render_advanced_sections( $settings, $section );
			}

			Wenpai_Admin_UI::savebar(
				array(
					'message'      => '有未保存的设置更改',
					'submit_label' => '保存设置',
				)
			);

			echo '</form>';
		}

		/**
		 * Render the streamlined Simple mode cards.
		 *
		 * @param Wenpai_Admin_Settings $settings Registered settings instance.
		 * @return void
		 */
		private static function render_simple_cards( Wenpai_Admin_Settings $settings ) {
			Wenpai_Admin_UI::card_open(
				array(
					'title'             => '图库导入与渐进加载',
					'tip'               => '控制编辑器与后台选图器从墨图图库导入媒体库时的默认行为，所有导入素材均为零外链本地附件。',
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => '零外链本地入库', 'state' => 'ok' ) ),
				)
			);
			$settings->render_field( 'default_variant' );
			$settings->render_field( 'commercial_safe_only' );
			$settings->render_field( 'cybercdn_reveal' );
			$settings->render_field( 'include_attribution' );
			$settings->render_field( 'reuse_existing' );
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open(
				array(
					'title' => '上传前浏览器端预处理',
					'tip'   => '图片提交到 WordPress 媒体库前于本地浏览器完成缩放、去 EXIF 与格式转换，不消耗主机 PHP 内存。',
					'tile'  => false,
				)
			);
			$settings->render_field( 'preupload_webp' );
			$settings->render_field( 'preupload_max_edge' );
			$settings->render_field( 'preupload_strip_exif' );
			$settings->render_field( 'preupload_watermark' );
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => 'SVG 安全上传双闸',
					'tip'               => '前端预清洗叠加后端 PHP DOMDocument 严格白名单，防止恶意 SVG 带来脚本注入风险。',
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => 'DOMDocument 已就绪', 'state' => 'ok' ) ),
				)
			);
			$settings->render_field( 'svg_upload_enabled' );
			$settings->render_field( 'svg_allowed_roles' );
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => '需调整开发者密钥、压缩画质或后台快捷入口，可在右上角切换至「高级」视图。',
					'actions' => array(
						array( 'label' => '保存设置', 'type' => 'submit', 'variant' => 'primary' ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();
		}

		/**
		 * Render Advanced mode with 3 `?section=` panels inside `[data-wenpai-groups]`.
		 *
		 * Unselected panels stay hidden (not disabled) and the active section's
		 * `__wenpai_tab` nonce marker ensures unselected sections are never reset on save.
		 *
		 * @param Wenpai_Admin_Settings $settings Registered settings instance.
		 * @param string                $section  Active section id (`gallery` | `preupload` | `security`).
		 * @return void
		 */
		private static function render_advanced_sections( Wenpai_Admin_Settings $settings, $section ) {
			echo '<div data-wenpai-groups data-wenpai-groups-default="gallery">';

			// Section 1: 图库与接口
			echo '<div' . Wenpai_Admin_UI::group_attrs( 'gallery', $section ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.
			Wenpai_Admin_UI::card_open(
				array(
					'title'             => '图库与外部接口',
					'tip'               => '配置默认入库规格、开发者并发密钥以及按需外部图标与检测接口；定义 WENPAI_OFFLINE_MODE 可一键完全离线。',
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => '零外链本地入库', 'state' => 'ok' ) ),
				)
			);
			$settings->render_field( 'default_variant' );
			$settings->render_field( 'commercial_safe_only' );
			$settings->render_field( 'cybercdn_reveal' );
			$settings->render_field( 'include_attribution' );
			$settings->render_field( 'reuse_existing' );
			$settings->render_field( 'motu_api_key' );
			$settings->render_field( 'api_motuicons' );
			$settings->render_field( 'api_cravatar_probe' );
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => '保存仅更新「图库与接口」分组，其余分组已保存设置保持不变。',
					'actions' => array(
						array( 'label' => '保存设置', 'type' => 'submit', 'variant' => 'primary' ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();
			echo '</div>';

			// Section 2: 上传预处理
			echo '<div' . Wenpai_Admin_UI::group_attrs( 'preupload', $section ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.
			Wenpai_Admin_UI::card_open(
				array(
					'title' => '上传前浏览器端预处理',
					'tip'   => '图片上传至媒体库前于本地浏览器完成缩放、去 EXIF、水印与 WebP 转码；关闭主开关时从属参数自动隐藏并保留原值。',
					'tile'  => false,
				)
			);
			$settings->render_field( 'preupload_webp' );
			$settings->render_field( 'preupload_max_edge' );
			$settings->render_field( 'max_edge_px' );
			$settings->render_field( 'quality_pct' );
			$settings->render_field( 'preupload_strip_exif' );
			$settings->render_field( 'preupload_watermark' );
			$settings->render_field( 'watermark_text' );
			$settings->render_field( 'watermark_mode' );
			$settings->render_field( 'skip_formats' );
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => '保存仅更新「上传预处理」分组，其余分组已保存设置保持不变。',
					'actions' => array(
						array( 'label' => '保存设置', 'type' => 'submit', 'variant' => 'primary' ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();
			echo '</div>';

			// Section 3: 安全与入口
			echo '<div' . Wenpai_Admin_UI::group_attrs( 'security', $section ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.
			Wenpai_Admin_UI::card_open(
				array(
					'title'             => 'SVG 安全双闸与后台快捷入口',
					'tip'               => '管理受控 SVG 上传角色白名单，以及常规设置、媒体库、工具菜单与顶部工具栏的快捷入口。',
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => 'DOMDocument 已就绪', 'state' => 'ok' ) ),
				)
			);
			$settings->render_field( 'svg_upload_enabled' );
			$settings->render_field( 'svg_allowed_roles' );
			$settings->render_field( 'shortcut_general' );
			$settings->render_field( 'shortcut_media_bar' );
			$settings->render_field( 'shortcut_media_row' );
			$settings->render_field( 'shortcut_tools_menu' );
			$settings->render_field( 'shortcut_admin_bar' );
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => '保存仅更新「安全与入口」分组；多站点模式下网络管理员可统一锁定 SVG 上传角色。',
					'actions' => array(
						array( 'label' => '保存设置', 'type' => 'submit', 'variant' => 'primary' ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();
			echo '</div>';

			echo '</div>';
		}
	}
}
