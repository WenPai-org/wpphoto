<?php
/**
 * Tab 3: Settings (`设置`) renderer for WPPhoto (文派图库).
 *
 * Implements the approved v0.15.0 single-column card stream with `简单 / 高级`
 * mode_switch, `layout => 'row'` two-column fields, D-51 `?` tip popovers,
 * and sticky `savebar`.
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
			$simple_url  = WPPhoto_Admin::tab_url( 'settings', array( 'mode' => 'simple' ) );
			$adv_url     = WPPhoto_Admin::tab_url( 'settings', array( 'mode' => 'advanced' ) );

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
					? '高级模式已展开开发者密钥、本地压缩参数、外部接口开关与 WordPress 后台快捷入口。'
					: '管理图库默认导入规格、CyberCDN 渐进显影、上传前本地预处理与 SVG 安全白名单。',
				$mode_switch_html
			);

			echo '<form method="post" action="' . esc_url( $settings->form_action() ) . '" class="wenpai-stack">';
			$settings->form_fields();
			echo $settings->tab_input_html( 'settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.
			echo $settings->notices_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.

			// 卡片 1：图库导入与 CyberCDN 渐进加载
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
			$settings->render_field( 'motu_api_key' );
			Wenpai_Admin_UI::card_close();

			// 卡片 2：上传前浏览器端预处理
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
			$settings->render_field( 'max_edge_px' );
			$settings->render_field( 'quality_pct' );
			$settings->render_field( 'watermark_text' );
			$settings->render_field( 'watermark_mode' );
			$settings->render_field( 'skip_formats' );
			Wenpai_Admin_UI::card_close();

			// 卡片 3：SVG 双闸安全与权限边界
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
			if ( ! $is_advanced ) {
				Wenpai_Admin_UI::card_foot(
					array(
						'start'   => true,
						'meta'    => '需调整开发者密钥、压缩画质或后台快捷入口，可在右上角切换至「高级」视图。',
						'actions' => array(
							array( 'label' => '保存设置', 'type' => 'submit', 'variant' => 'primary' ),
						),
					)
				);
			}
			Wenpai_Admin_UI::card_close();

			// 卡片 4（仅高级模式显示）：外部按需服务与后台快捷入口
			echo '<div' . Wenpai_Admin_UI::mode_attrs( 'advanced' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.
			Wenpai_Admin_UI::card_open(
				array(
					'title' => '外部按需接口与后台快捷入口',
					'tip'   => '所有外部接口仅在管理员主动点击检索或检测时触发；定义 WENPAI_OFFLINE_MODE 可一键进入完全离线模式。',
					'tile'  => false,
				)
			);
			$settings->render_field( 'api_motuicons' );
			$settings->render_field( 'api_cravatar_probe' );
			$settings->render_field( 'shortcut_general' );
			$settings->render_field( 'shortcut_media_bar' );
			$settings->render_field( 'shortcut_media_row' );
			$settings->render_field( 'shortcut_tools_menu' );
			$settings->render_field( 'shortcut_admin_bar' );
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => '修改后立即生效；多站点模式下网络管理员可统一锁定 SVG 上传角色。',
					'actions' => array(
						array( 'label' => '保存设置', 'type' => 'submit', 'variant' => 'primary' ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();
			echo '</div>';

			Wenpai_Admin_UI::savebar(
				array(
					'message'      => '有未保存的设置更改',
					'submit_label' => '保存设置',
				)
			);

			echo '</form>';
		}
	}
}
