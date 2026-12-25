<?php
/**
 * Tab 3: Settings (`设置`) renderer for WPPhoto (文派图库).
 *
 * Implements the v0.15.0 single-column card stream with `简单 / 高级` mode_switch,
 * `layout => 'row'` two-column fields, D-51 same-card row homogeneity,
 * `Wenpai_Admin_UI::passport_row()` (`wenpai_site_binding`), `?section=` grouping
 * with per-section save protection, and sticky `savebar`.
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
				'gallery'   => __( '图库与接口', 'wpphoto' ),
				'preupload' => __( '上传处理', 'wpphoto' ),
				'security'  => __( '安全与入口', 'wpphoto' ),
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
						'text'  => __( '暂时无法读取设置模块，请刷新页面后重试。', 'wpphoto' ),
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
					'label' => __( '设置视图', 'wpphoto' ),
					'items' => array(
						array( 'label' => __( '简单', 'wpphoto' ), 'href' => $simple_url, 'current' => ! $is_advanced ),
						array( 'label' => __( '高级', 'wpphoto' ), 'href' => $adv_url, 'current' => $is_advanced ),
					),
				)
			);

			// Omit redundant page_head lede per copy.md §3.1 & D-51.
			Wenpai_Admin_Shell::page_head( __( '设置', 'wpphoto' ), '', $mode_switch_html );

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
						'label'   => __( '高级设置分组', 'wpphoto' ),
						'items'   => $subnav_items,
					)
				);
			}

			$active_tab_marker = $is_advanced ? $section : 'simple';

			echo '<div class="wenpai-stack">';
			echo $settings->notices_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.

			echo '<form method="post" action="' . esc_url( $settings->form_action() ) . '" class="wenpai-stack" data-wpphoto-settings-form>';
			$settings->form_fields();
			echo $settings->tab_input_html( $active_tab_marker ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.

			if ( ! $is_advanced ) {
				self::render_simple_cards( $settings );
			} else {
				self::render_advanced_sections( $settings, $section );
			}

			echo '</form>';
			echo '</div>';
		}

		/**
		 * Render Simple mode cards (D-51 same-card row homogeneity: zero mixed `?`-only and 2-line `desc` rows).
		 *
		 * @param Wenpai_Admin_Settings $settings Registered settings instance.
		 * @return void
		 */
		private static function render_simple_cards( Wenpai_Admin_Settings $settings ) {
			Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '常用设置', 'wpphoto' ),
					'tile'  => false,
				)
			);
			$settings->render_field( 'default_variant' );
			self::render_gated_field( $settings, 'preupload_webp', ! wpphoto_host_supports_webp() );
			$settings->render_field( 'preupload_max_edge' );
			$settings->render_field( 'preupload_strip_exif' );
			$settings->render_field( 'svg_upload_enabled' );
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => __( '水印、角色权限、接口密钥与快捷入口可在右上角切换「高级」配置。', 'wpphoto' ),
					'actions' => array(
						array( 'label' => __( '保存设置', 'wpphoto' ), 'type' => 'submit', 'variant' => 'primary' ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();
		}

		/**
		 * Render Advanced mode with 3 `?section=` panels inside `[data-wenpai-groups]`.
		 *
		 * @param Wenpai_Admin_Settings $settings Registered settings instance.
		 * @param string                $section  Active section id (`gallery`|`preupload`|`security`).
		 * @return void
		 */
		private static function render_advanced_sections( Wenpai_Admin_Settings $settings, $section ) {
			$display = WPPhoto_WPCY_Bridge::display_meta();

			echo '<div data-wenpai-groups data-wenpai-groups-default="' . esc_attr( $section ) . '">';

			// Section 1: 图库与接口
			echo '<div' . Wenpai_Admin_UI::group_attrs( 'gallery', $section ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.
			echo '<div class="wenpai-stack">';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '图库导入与在线服务', 'wpphoto' ),
					'tip'               => __( '设置默认导入规格、前台大图渐进加载以及站点图标页的按需在线检索开关。', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => __( '本地入库', 'wpphoto' ), 'state' => 'ok' ) ),
				)
			);
			$settings->render_field( 'default_variant' );
			$settings->render_field( 'commercial_safe_only' );
			$settings->render_field( 'cybercdn_reveal' );
			$settings->render_field( 'include_attribution' );
			$settings->render_field( 'reuse_existing' );
			$settings->render_field( 'api_motuicons' );
			$settings->render_field( 'api_cravatar_probe' );
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '通行证与接口密钥', 'wpphoto' ),
					'tip'   => __( '支持复用文派通行证身份；未绑定或未填密钥时，默认图库检索、站点图标制作与本地批处理均可正常使用。', 'wpphoto' ),
					'tile'  => false,
				)
			);
			if ( method_exists( 'Wenpai_Admin_UI', 'passport_row' ) ) {
				Wenpai_Admin_UI::passport_row(
					array(
						'whitelabel'   => $display['whitelabel'],
						'offline_note' => __( '未绑定时图库检索、本地图片处理与站点图标制作均可正常使用。', 'wpphoto' ),
					)
				);
			}
			$settings->render_field( 'motu_api_key' );
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => __( '保存仅更新「图库与接口」分组，其他分组配置保持不变。', 'wpphoto' ),
					'actions' => array(
						array( 'label' => __( '保存设置', 'wpphoto' ), 'type' => 'submit', 'variant' => 'primary' ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();

			echo '</div></div>';

			// Section 2: 上传处理
			echo '<div' . Wenpai_Admin_UI::group_attrs( 'preupload', $section ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.
			echo '<div class="wenpai-stack">';

			Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '压缩与信息清理', 'wpphoto' ),
					'tip'   => __( '图片上传前在当前浏览器本地执行缩放、转码与拍摄位置信息清理，不占用服务器算力。', 'wpphoto' ),
					'tile'  => false,
				)
			);
			self::render_gated_field( $settings, 'preupload_webp', ! wpphoto_host_supports_webp() );
			$settings->render_field( 'preupload_max_edge' );
			$settings->render_field( 'max_edge_px' );
			$settings->render_field( 'quality_pct' );
			$settings->render_field( 'preupload_strip_exif' );
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '防盗水印', 'wpphoto' ),
					'tip'   => __( '开启后在浏览器本地为新上传图片叠加文字或图片 Logo 版权水印，并可实时预览效果。', 'wpphoto' ),
					'tile'  => false,
				)
			);
			$settings->render_field( 'preupload_watermark' );
			$settings->render_field( 'watermark_type' );
			$settings->render_field( 'watermark_text' );
			$settings->render_field( 'watermark_logo_url' );
			$settings->render_field( 'watermark_mode' );
			$settings->render_field( 'watermark_opacity' );
			self::render_watermark_preview_row( $settings );
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '格式跳过规则', 'wpphoto' ),
					'tile'  => false,
				)
			);
			$settings->render_field( 'skip_formats' );
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => __( '保存仅更新「上传处理」分组，其他分组配置保持不变。', 'wpphoto' ),
					'actions' => array(
						array( 'label' => __( '保存设置', 'wpphoto' ), 'type' => 'submit', 'variant' => 'primary' ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();

			echo '</div></div>';

			// Section 3: 安全与入口
			echo '<div' . Wenpai_Admin_UI::group_attrs( 'security', $section ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.
			echo '<div class="wenpai-stack">';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( 'SVG 上传安全', 'wpphoto' ),
					'tip'               => __( '控制允许上传 SVG 矢量图的后台角色范围，所有上传文件均经服务端安全白名单过滤。', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => __( '安全开启', 'wpphoto' ), 'state' => 'ok' ) ),
				)
			);
			$settings->render_field( 'svg_upload_enabled' );
			$settings->render_field( 'svg_allowed_roles' );
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '后台快捷入口', 'wpphoto' ),
					'tip'   => __( '按需开启常规设置、媒体上传页、媒体库列表与顶部管理栏中的轻量快捷入口。', 'wpphoto' ),
					'tile'  => false,
				)
			);
			$settings->render_field( 'shortcut_general' );
			$settings->render_field( 'shortcut_media_bar' );
			$settings->render_field( 'shortcut_media_row' );
			$settings->render_field( 'shortcut_admin_bar' );
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '智能与生态扩展', 'wpphoto' ),
					'tip'   => __( '按需开启文派心思结构化数据与 AI 工具联动，默认全部关闭。', 'wpphoto' ),
					'tile'  => false,
				)
			);
			$settings->render_field( 'wpcy_suite_audit_quota' );
			$settings->render_field( 'wpmind_status' );
			self::render_gated_field( $settings, 'geo_image_schema', ! wpphoto_is_wpmind_active() );
			self::render_gated_field( $settings, 'enable_ai_abilities', ! function_exists( 'wp_register_ability' ) );
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => __( '保存仅更新「安全与入口」分组，其他分组配置保持不变。', 'wpphoto' ),
					'actions' => array(
						array( 'label' => __( '保存设置', 'wpphoto' ), 'type' => 'submit', 'variant' => 'primary' ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();

			echo '</div></div>';

			echo '</div>';
		}

		/**
		 * Render a schema field with native disabled controls when an external prerequisite is unmet.
		 *
		 * @param Wenpai_Admin_Settings $settings Registered settings instance.
		 * @param string                $id       Field ID.
		 * @param bool                  $locked   True when prerequisite is not satisfied.
		 * @return void
		 */
		private static function render_gated_field( Wenpai_Admin_Settings $settings, $id, $locked ) {
			if ( ! $locked ) {
				$settings->render_field( $id );
				return;
			}
			$html = $settings->field_html( $id );
			$html = (string) preg_replace( '/class="([^"]*wenpai-field[^"]*)"/', 'class="$1 is-disabled"', $html, 1 );
			$html = (string) preg_replace( '/<(input|select|textarea|button)\b(?![^>]*\sdisabled(?=[\s>=\/]))/', '<$1 disabled aria-disabled="true"', $html );
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by kit field_html() with disabled attribute injection only.
		}

		/**
		 * Render live browser Canvas watermark preview & Media Library Logo picker row.
		 *
		 * @param Wenpai_Admin_Settings $settings Registered settings instance.
		 * @return void
		 */
		private static function render_watermark_preview_row( Wenpai_Admin_Settings $settings ) {
			$wm_on     = ! empty( $settings->get( 'preupload_watermark' ) );
			$site_icon = function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 256 ) : '';
			$hid       = $wm_on ? '' : ' hidden';
			$ico       = class_exists( 'Wenpai_Admin_Icons', false ) && Wenpai_Admin_Icons::has( 'eye' )
				? Wenpai_Admin_Icons::svg( 'eye', 'wenpai-ico wenpai-field-ico' )
				: '';
			echo '<div class="field wenpai-field wpphoto-preview-wm"' . $hid . ' id="wpphoto-watermark-preview-wrap">';
			echo '<div class="field-label"><span class="field-title">' . $ico . '<span>' . esc_html__( '实时水印预览', 'wpphoto' ) . '</span></span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Kit SVG helper.
			echo '<div class="field-ctl">';
			echo '<div class="wpphoto-preview-wm__stage">';
			echo '<canvas id="wpphoto-watermark-preview-canvas" class="wpphoto-preview-wm__canvas" width="480" height="270" aria-label="' . esc_attr__( '水印效果实时预览画布', 'wpphoto' ) . '"></canvas>';
			echo '<div class="wpphoto-preview-wm__bar">';
			echo '<span class="description" id="wpphoto-watermark-preview-meta">' . esc_html__( '更改上方文字、Logo、位置或不透明度后即时刷新预览', 'wpphoto' ) . '</span>';
			echo '<span class="wenpai-row">';
			echo '<button type="button" class="btn btn-ghost btn-sm" id="wpphoto-wm-pick-logo">' . esc_html__( '从媒体库选 Logo', 'wpphoto' ) . '</button>';
			if ( '' !== $site_icon ) {
				echo '<button type="button" class="btn btn-ghost btn-sm" id="wpphoto-wm-use-site-icon" data-site-icon="' . esc_url( $site_icon ) . '">' . esc_html__( '用站点图标', 'wpphoto' ) . '</button>';
			}
			echo '</span></div></div></div></div>';
		}
	}
}
