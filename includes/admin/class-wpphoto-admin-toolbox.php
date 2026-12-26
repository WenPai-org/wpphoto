<?php
/**
 * Tab 4 (`工具`) & Right-Header Help (`帮助`) renderer for WPPhoto (文派图库).
 *
 * Thin-plugin + thick-web-tool architecture:
 * - `工具包入库` (default): recognizes ZIP packages & batch files downloaded from
 *   `motucloud.com/{tuya,webp,mark,resize,svg,favicon}/` (`favicon_kit` -> apply as site icon,
 *   `svg_pack` -> register into WP 7.2 Core Icons API or Media Library,
 *   `media_pack` -> batch import into Media Library + WPSSS cloud sync) + 6 online tool portal cards
 *   (up to 5 files standalone vs 50 files with WP-China-Yes).
 * - `备份与重置`: kit `Wenpai_Admin_Tools` export / import / reset.
 * - `帮助`: v0.15.0 `Wenpai_Admin_UI::help_page()` + `affiliated_plugins()`.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin_Toolbox', false ) ) {

	/**
	 * Renders Tab 4 (`工具`) and the Help (`帮助`) screen.
	 */
	class WPPhoto_Admin_Toolbox {

		/**
		 * Render Tab 4 (`工具`).
		 *
		 * @param Wenpai_Admin_Settings|null $settings Settings instance for backup/reset tools.
		 * @return void
		 */
		public static function render( $settings ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only subnav switch.
			$view      = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'packages';
			$is_backup = 'backup' === $view;
			$is_audit  = 'audit' === $view;
			$display   = WPPhoto_WPCY_Bridge::display_meta();
			$offline   = WPPhoto_Motu_Client::is_offline_mode();

			Wenpai_Admin_Shell::page_head( __( '工具', 'wpphoto' ) );

			Wenpai_Admin_UI::subnav(
				array(
					'current' => $is_backup ? 'backup' : ( $is_audit ? 'audit' : 'packages' ),
					'items'   => array(
						array(
							'id'    => 'packages',
							'label' => __( '工具包入库', 'wpphoto' ),
							'url'   => WPPhoto_Admin::tab_url( 'toolbox' ),
						),
						array(
							'id'    => 'audit',
							'label' => __( '站内体检', 'wpphoto' ),
							'url'   => WPPhoto_Admin::tab_url( 'toolbox', array( 'view' => 'audit' ) ),
						),
						array(
							'id'    => 'backup',
							'label' => __( '备份与重置', 'wpphoto' ),
							'url'   => WPPhoto_Admin::tab_url( 'toolbox', array( 'view' => 'backup' ) ),
						),
					),
				)
			);

			echo '<div class="wenpai-stack">';

			if ( $is_backup ) {
				if ( $settings instanceof Wenpai_Admin_Settings ) {
					$settings->render_tools(
						array(
							'export' => true,
							'import' => true,
							'reset'  => true,
						)
					);
				}
				echo '</div>';
				return;
			}

			if ( $is_audit ) {
				self::render_audit_view( $display );
				echo '</div>';
				return;
			}

			$max_files = WPPhoto_Package_Importer::max_files_per_import();

			self::render_package_recognizer( $max_files );
			self::render_online_tool_cards( $display, $offline );

			echo '</div>';
		}

		/**
		 * Render WPCY-gated on-demand site media audit view (`站内体检`).
		 *
		 * Strictly inactive unless WP-China-Yes is active on the site.
		 *
		 * @since 0.4.0-alpha
		 * @param array<string, mixed> $display White-label display metadata.
		 * @return void
		 */
		private static function render_audit_view( array $display ) {
			$unlocked   = class_exists( 'WPPhoto_Site_Audit', false ) && WPPhoto_Site_Audit::is_unlocked();
			$hide_links = ! empty( $display['hide_links'] );

			if ( ! $unlocked ) {
				Wenpai_Admin_UI::unlock_gate(
					array(
						'requires_plugin' => 'wp-china-yes',
						'caller_slug'     => 'wpphoto',
						'feature_title'   => __( '站内图片体检', 'wpphoto' ),
						'feature_desc'    => __( '启用文派叶子后解锁站内图片体检扫描。', 'wpphoto' ),
						'active_desc'     => __( '已联动文派叶子，站内图片体检已就绪。', 'wpphoto' ),
						'manage_label'    => __( '打开设置', 'wpphoto' ),
						'whitelabel'      => $hide_links,
					)
				);
				return;
			}

			$head_html = '<button type="button" class="btn btn-primary btn-sm" id="wpphoto-audit-run">' . esc_html__( '开始体检', 'wpphoto' ) . '</button>';
			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '站内图片体检', 'wpphoto' ),
					'tip'               => __( '点击开始体检后，检查站内缺少特色图的内容、正文外部热链与体积较大的本地图片。', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => $head_html,
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm" data-wpphoto-site-audit>';
			echo '<p class="description" id="wpphoto-audit-status" aria-live="polite">' . esc_html__( '已联动文派叶子，点击右上角「开始体检」检查站内配图与媒体健康度。', 'wpphoto' ) . '</p>';
			echo '<div id="wpphoto-audit-results" hidden></div>';
			echo '</div>';
			Wenpai_Admin_UI::card_close();
		}

		/**
		 * Render the MotuCloud ZIP & batch package auto-recognizer dropzone card.
		 *
		 * @param int $max_files Max files per single ZIP import.
		 * @return void
		 */
		private static function render_package_recognizer( $max_files ) {
			Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '导入墨图工具包', 'wpphoto' ),
					'tip'   => __( '在墨图网页工具完成图片压缩、转 WebP、加水印、SVG 净化或站点图标制作并下载 ZIP 后，拖入此处自动识别并导入站点；不占站内 API 额度。', 'wpphoto' ),
					'tile'  => false,
					'attrs' => array( 'id' => 'wpphoto-package-card' ),
				)
			);

			echo '<div class="wenpai-stack wenpai-stack--sm" data-wpphoto-package-importer>';

			echo '<label class="wpphoto-batch-dropzone" id="wpphoto-pkg-dropzone" for="wpphoto-pkg-files">';
			echo '<span class="wpphoto-batch-dropzone__icon">' . Wenpai_Admin_Icons::svg( 'upload' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span class="wpphoto-batch-dropzone__title">' . esc_html__( '拖入 ZIP 压缩包，或点击选择文件', 'wpphoto' ) . '</span>';
			echo '<span class="wpphoto-batch-dropzone__sub">' . esc_html(
				sprintf(
					/* translators: %d: max files per import. */
					__( '支持站点图标包（motu_favicon_kit.zip）、SVG 图标包与批处理图片包；网页下载导入不占 API 额度（单包最多 %d 个文件）。', 'wpphoto' ),
					$max_files
				)
			) . '</span>';
			echo '<input type="file" id="wpphoto-pkg-files" hidden multiple accept=".zip,application/zip,image/webp,image/jpeg,image/png,image/svg+xml">';
			echo '</label>';

			echo '<p class="description" id="wpphoto-pkg-status" aria-live="polite"></p>';

			// Recognized package preview container (populated by wpphoto-toolbox.js).
			echo '<div class="wpphoto-batch-list" id="wpphoto-pkg-summary" hidden></div>';

			echo '<div class="wenpai-row" id="wpphoto-pkg-actions" hidden>';
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '导入站点', 'wpphoto' ),
					'variant' => 'primary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-pkg-apply-primary' ),
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '存入媒体库', 'wpphoto' ),
					'variant' => 'secondary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-pkg-apply-secondary', 'hidden' => 'hidden' ),
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '清空重选', 'wpphoto' ),
					'variant' => 'ghost',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-pkg-clear' ),
				)
			);
			echo '</div>';

			echo '</div>';
			Wenpai_Admin_UI::card_close();
		}

		/**
		 * Render 6 online MotuCloud tool portal cards driving traffic to `motucloud.com`
		 * with clear "design online -> download ZIP -> drop above to import" workflow.
		 *
		 * @param array<string, mixed> $display White-label display metadata.
		 * @param bool                 $offline Whether offline mode is active.
		 * @return void
		 */
		private static function render_online_tool_cards( array $display, $offline ) {
			$hide_links = ! empty( $display['hide_links'] ) || $offline;
			if ( $hide_links ) {
				return;
			}

			$tools = array(
				array( 'web' => 'favicon', 'icon' => 'sparkle', 'title' => __( '站点图标', 'wpphoto' ), 'desc' => __( '制作多尺寸网站图标与矢量徽标', 'wpphoto' ) ),
				array( 'web' => 'tuya', 'icon' => 'flash', 'title' => __( '图片压缩', 'wpphoto' ), 'desc' => __( '批量压缩 JPG / PNG / WebP 减小体积', 'wpphoto' ) ),
				array( 'web' => 'webp', 'icon' => 'image', 'title' => __( 'WebP 转换', 'wpphoto' ), 'desc' => __( '批量转为网页 WebP 格式加快加载', 'wpphoto' ) ),
				array( 'web' => 'mark', 'icon' => 'feather', 'title' => __( '图片水印', 'wpphoto' ), 'desc' => __( '批量添加文字角标、居中或平铺水印', 'wpphoto' ) ),
				array( 'web' => 'resize', 'icon' => 'equalizer', 'title' => __( '尺寸裁剪', 'wpphoto' ), 'desc' => __( '按统一比例缩放并清除拍摄位置信息', 'wpphoto' ) ),
				array( 'web' => 'svg', 'icon' => 'shield-check', 'title' => __( 'SVG 净化', 'wpphoto' ), 'desc' => __( '清理冗余代码并快速替换单色图标', 'wpphoto' ) ),
			);

			$cell_items = array();
			foreach ( $tools as $t ) {
				$cell_items[] = array(
					'icon'   => $t['icon'],
					'title'  => $t['title'],
					'desc'   => $t['desc'],
					'meta'   => '↗',
					'href'   => WPPhoto_WPCY_Bridge::motucloud_tool_url( $t['web'] ),
					'target' => '_blank',
				);
			}

			echo '<div class="wenpai-stack wenpai-stack--sm">';
			Wenpai_Admin_UI::section_title(
				array(
					'title' => __( '墨图在线处理工具', 'wpphoto' ),
					'tip'   => __( '在网页端免费处理并打包下载 ZIP，完成后拖入上方区域即可自动识别入库。', 'wpphoto' ),
				)
			);
			Wenpai_Admin_UI::cell_grid(
				array(
					'aria_label' => __( '墨图在线处理工具', 'wpphoto' ),
					'items'      => $cell_items,
				)
			);
			echo '</div>';
		}

		/**
		 * Render universal Help (`帮助`) screen via `Wenpai_Admin_UI::help_page()` (D-54).
		 *
		 * @return void
		 */
		public static function render_help() {
			$display     = WPPhoto_WPCY_Bridge::display_meta();
			$wp_ver      = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '6.x';
			$php_ver     = PHP_VERSION;
			$plugin_ver  = defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0';
			$gallery_cfg = WPPhoto_Motu_Client::get_settings();
			$webp_ok     = wpphoto_host_supports_webp();
			$wpcy_ok     = wpphoto_is_wpcy_active();
			$wpsss_ok    = wpphoto_is_wpsss_active();

			$variant_map   = array(
				'preview_1280' => __( '1280px 标清', 'wpphoto' ),
				'preview_1920' => __( '1920px 高清', 'wpphoto' ),
				'original'     => __( '4K 原图', 'wpphoto' ),
			);
			$variant_label = isset( $variant_map[ $gallery_cfg['default_variant'] ] )
				? $variant_map[ $gallery_cfg['default_variant'] ]
				: __( '1280px 标清', 'wpphoto' );

			$wpsss    = WPPhoto_WPCY_Bridge::wpsss_status();
			$wpsss_lb = 'connected' === $wpsss['state']
				? __( '已接通', 'wpphoto' )
				: ( 'unconfigured' === $wpsss['state'] ? __( '待配置', 'wpphoto' ) : __( '未安装', 'wpphoto' ) );

			$eco_text = sprintf(
				/* translators: 1: WPCY status, 2: WPSSS status. */
				__( '文派叶子：%1$s · 文派智储：%2$s', 'wpphoto' ),
				$wpcy_ok ? __( '已启用', 'wpphoto' ) : __( '未启用', 'wpphoto' ),
				$wpsss_lb
			);

			$copy_text = sprintf(
				"%s %s\nWordPress：%s\nPHP：%s\n主机 WebP：%s\n默认导入尺寸：%s\n大图渐进加载：%s",
				$display['plugin_name'],
				$plugin_ver,
				$wp_ver,
				$php_ver,
				$webp_ok ? __( '支持', 'wpphoto' ) : __( '不支持', 'wpphoto' ),
				$variant_label,
				! empty( $gallery_cfg['cybercdn_reveal'] ) ? __( '已开启', 'wpphoto' ) : __( '未开启', 'wpphoto' )
			);

			Wenpai_Admin_Shell::page_head( __( '帮助', 'wpphoto' ) );

			echo '<div class="wenpai-stack">';

			$quick_links = array(
				array(
					'icon'  => 'image',
					'title' => __( '图库选图', 'wpphoto' ),
					'desc'  => __( '搜索可商用高清配图，直接保存到本站媒体库', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'gallery' ),
				),
				array(
					'icon'  => 'sparkle',
					'title' => __( '图标与站点图标', 'wpphoto' ),
					'desc'  => __( '按需启用编辑器矢量图标，或导入站点图标包', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'favicon' ),
				),
			);
			if ( '' !== $display['docs_url'] ) {
				$quick_links[] = array(
					'icon'     => 'external',
					'title'    => __( '使用文档', 'wpphoto' ),
					'desc'     => __( '查看完整教程、常见问题与更新日志', 'wpphoto' ),
					'href'     => $display['docs_url'],
					'target'   => '_blank',
					'official' => ! $display['whitelabel'],
				);
			}

			Wenpai_Admin_UI::help_page(
				array(
					'slug'             => 'wpphoto',
					'telemetry_opt_in' => class_exists( 'WPPhoto_Telemetry', false ) ? WPPhoto_Telemetry::help_page_config( $display ) : array(),
					'whitelabel'  => $display['whitelabel'],
					'quick_links' => $quick_links,
					'groups'      => array(
						array(
							'title' => __( '快速上手', 'wpphoto' ),
							'desc'  => __( '从选图入库、图标启用、上传处理到工具包导入', 'wpphoto' ),
							'icon'  => 'flash',
							'open'  => true,
							'steps'    => array(
								array(
									'title' => __( '搜索并导入文章配图', 'wpphoto' ),
									'body'  => __( '在「图库」页或文章编辑器中搜索高清可商用图片，点击缩略图可放大预览并保存到本站媒体库；同时自动写入替代文本与墨图署名链接，无需外链图床。', 'wpphoto' ),
								),
								array(
									'title' => __( '启用编辑器图标与站点图标', 'wpphoto' ),
									'body'  => __( '在「图标」页可按风格搜索开源矢量图标，点击即可加入「图标」区块；如需制作多尺寸网站图标，可在墨图在线工具导出 motu_favicon_kit.zip 后拖入自动生效。', 'wpphoto' ),
								),
								array(
									'title' => __( '开启上传预处理与防盗水印', 'wpphoto' ),
									'body'  => __( '在「设置」中可开启上传前自动转 WebP、限制大图边长与清除拍摄位置信息；切换「高级 → 上传处理」还可单独开启文字或图片 Logo 防盗水印并实时预览。大批量离线处理可通过「工具」页导入墨图导出压缩包。', 'wpphoto' ),
								),
							),
						),
						array(
							'title' => __( '常见问题', 'wpphoto' ),
							'desc'  => __( '额度与密钥说明、SVG 安全上传、大图渐进加载与离线使用', 'wpphoto' ),
							'icon'  => 'help',
							'steps' => array(
								array(
									'title' => __( '免密钥与填写 API 密钥有什么区别？', 'wpphoto' ),
									'body'  => __( '未填密钥即可在站内直接使用图库与图标功能，并享有每日免费额度；启用文派叶子可获得更高免费额度；填写免费 API 密钥可进一步提升每日上限，并支持站内直接导入 4K 原图。直接从墨图网页下载图片、图标或工具压缩包后导入本站，不计入站内接口额度。', 'wpphoto' ),
								),
								array(
									'title' => __( '允许上传 SVG 矢量图是否安全？', 'wpphoto' ),
									'body'  => __( '安全。SVG 上传默认仅对管理员开放（可在「设置 → 高级 → 安全与入口」调整授权角色），访客与投稿者始终禁止上传；文件写入前会自动清除脚本、事件属性与风险标签。', 'wpphoto' ),
								),
								array(
									'title' => __( '大图渐进加载会影响小图标或缩略图吗？', 'wpphoto' ),
									'body'  => __( '不会。渐进模糊过渡仅对文章正文中宽度不小于 420 像素的导入大图生效，列表缩略图、头像与小图标均自动跳过。', 'wpphoto' ),
								),
								array(
									'title' => __( '内网或纯离线站点能使用吗？', 'wpphoto' ),
									'body'  => __( '可以。在站点配置文件 wp-config.php 中启用 WENPAI_OFFLINE_MODE 离线常量即可暂停全部在线图库与图标检索请求；本地上传压缩、防盗水印、SVG 安全过滤与压缩包入库均可正常使用。', 'wpphoto' ),
								),
							),
						),
					),
					'diagnostics' => array(
						'title'     => __( '环境与支持信息', 'wpphoto' ),
						'desc'      => __( '反馈问题时可复制以下运行摘要（不含密钥与敏感信息）', 'wpphoto' ),
						'meta'      => 'WP ' . $wp_ver . ' · PHP ' . $php_ver . ' · ' . $display['plugin_name'] . ' ' . $plugin_ver,
						'icon'      => 'info',
						'items'     => array(
							array( 'label' => __( '当前版本', 'wpphoto' ), 'value' => $plugin_ver ),
							array( 'label' => __( '运行环境', 'wpphoto' ), 'value' => 'WordPress ' . $wp_ver . ' · PHP ' . $php_ver . ' · WebP ' . ( $webp_ok ? __( '支持', 'wpphoto' ) : __( '受限', 'wpphoto' ) ) ),
							array( 'label' => __( '默认规格', 'wpphoto' ), 'value' => $variant_label . ' · ' . ( ! empty( $gallery_cfg['cybercdn_reveal'] ) ? __( '大图渐进加载已开启', 'wpphoto' ) : __( '大图渐进加载未开启', 'wpphoto' ) ), 'tone' => 'ok' ),
							array( 'label' => __( '生态协同', 'wpphoto' ), 'value' => $eco_text, 'tone' => ( $wpcy_ok || $wpsss_ok ) ? 'ok' : '' ),
						),
						'copy_text' => $copy_text,
					),
				)
			);

			Wenpai_Admin_UI::affiliated_plugins(
				array(
					'current_slug' => 'wpphoto',
					'whitelabel'   => ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] ),
					'title'        => __( '文派联属插件', 'wpphoto' ),
					'only'         => array( 'wp-china-yes', 'wpmind', 'bisheng', 'wpsss' ),
					'synergies'    => array(
						'wp-china-yes' => $wpcy_ok
							? __( '已提升站内高清图库免费额度，并接入全站诊断', 'wpphoto' )
							: __( '提升站内高清图库免费额度，并接入全站诊断', 'wpphoto' ),
						'wpmind'       => __( '智能分析站点风格并推荐匹配高清配图', 'wpphoto' ),
						'bisheng'      => __( '在页面编辑与模板中直接调用图库配图', 'wpphoto' ),
						'wpsss'        => __( '自动将导入的媒体附件同步至对象存储', 'wpphoto' ),
					),
				)
			);

			echo '</div>';
		}
	}
}
