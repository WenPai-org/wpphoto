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
			$display   = WPPhoto_WPCY_Bridge::display_meta();
			$offline   = WPPhoto_Motu_Client::is_offline_mode();

			Wenpai_Admin_Shell::page_head( __( '工具', 'wpphoto' ) );

			Wenpai_Admin_UI::subnav(
				array(
					'current' => $is_backup ? 'backup' : 'packages',
					'items'   => array(
						array(
							'id'    => 'packages',
							'label' => __( '工具包入库', 'wpphoto' ),
							'url'   => WPPhoto_Admin::tab_url( 'toolbox' ),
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

			$wpcy_active = wpphoto_is_wpcy_active();
			$max_files   = WPPhoto_Package_Importer::max_files_per_import();

			if ( ! $wpcy_active && empty( $display['hide_links'] ) ) {
				$wpcy_url    = function_exists( 'admin_url' ) ? admin_url( 'plugin-install.php?s=wp-china-yes&tab=search&type=term' ) : 'https://wpcy.com';
				$gate_notice = esc_html__( '在下方墨图在线工具完成处理并下载 ZIP 包后，拖入此处即可自动识别入库（单次最多 5 个文件）；安装并启用「文派叶子（WPCY）」后，单次解锁 50 个文件大包入库，并将图库免费高清额度升至 15 张/日。', 'wpphoto' )
					. ' <a href="' . esc_url( $wpcy_url ) . '">' . esc_html__( '安装文派叶子', 'wpphoto' ) . '</a>'
					. ' · <a href="https://wpcy.com" target="_blank" rel="noopener noreferrer">' . esc_html__( '了解文派叶子 ↗', 'wpphoto' ) . '</a>';
				Wenpai_Admin_UI::notice(
					array(
						'level'     => 'info',
						'native'    => true,
						'text_html' => $gate_notice,
					)
				);
			}

			self::render_package_recognizer( $max_files, $wpcy_active );
			self::render_online_tool_cards( $display, $offline );

			echo '</div>';
		}

		/**
		 * Render the MotuCloud ZIP & batch package auto-recognizer dropzone card.
		 *
		 * @param int  $max_files   Max files per batch import.
		 * @param bool $wpcy_active Whether WP-China-Yes is active.
		 * @return void
		 */
		private static function render_package_recognizer( $max_files, $wpcy_active ) {
			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '墨图工具包识别入库', 'wpphoto' ),
					'tip'               => __( '拖入墨图网页版导出的站点图标包、SVG 矢量集或批处理图片 ZIP 包，系统自动识别类型并一键应用或批量存入媒体库。', 'wpphoto' ),
					'tile'              => false,
					'attrs'             => array( 'id' => 'wpphoto-package-card' ),
					'head_actions_html' => Wenpai_Admin_UI::pill_html(
						array(
							'text'  => $wpcy_active ? __( '大包就绪', 'wpphoto' ) : __( '自动识别', 'wpphoto' ),
							'state' => 'ok',
						)
					),
				)
			);

			echo '<div class="wenpai-stack wenpai-stack--sm" data-wpphoto-package-importer>';

			echo '<label class="wpphoto-batch-dropzone" id="wpphoto-pkg-dropzone" for="wpphoto-pkg-files">';
			echo '<span class="wpphoto-batch-dropzone__icon">' . Wenpai_Admin_Icons::svg( 'upload' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span class="wpphoto-batch-dropzone__title">' . esc_html__( '拖拽墨图导出的 ZIP 压缩包到此处，或点击选择文件', 'wpphoto' ) . '</span>';
			echo '<span class="wpphoto-batch-dropzone__sub">' . esc_html(
				sprintf(
					/* translators: %d: max files per import. */
					__( '支持站点图标包、SVG 净化包、压缩/WebP/水印/缩放图片包（单次最多识别 %d 个文件）。', 'wpphoto' ),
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
					'label'   => __( '一键导入站点', 'wpphoto' ),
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
				array( 'web' => 'favicon', 'icon' => 'sparkle', 'tone' => 'accent', 'title' => __( '站点图标制作', 'wpphoto' ), 'desc' => __( '在线设计全套多尺寸站点图标与矢量徽标，导出 ZIP 后一键应用。', 'wpphoto' ) ),
				array( 'web' => 'tuya', 'icon' => 'flash', 'tone' => 'accent', 'title' => __( '批量图片压缩', 'wpphoto' ), 'desc' => __( '在线批量压缩 50 张大图并打包下载，拖入上方一键存入媒体库。', 'wpphoto' ) ),
				array( 'web' => 'webp', 'icon' => 'image', 'tone' => 'ok', 'title' => __( 'WebP 格式转换', 'wpphoto' ), 'desc' => __( '批量转换高压缩比 WebP 网页图片并导出 ZIP，加快页面加载。', 'wpphoto' ) ),
				array( 'web' => 'mark', 'icon' => 'feather', 'tone' => 'accent', 'title' => __( '批量图片水印', 'wpphoto' ), 'desc' => __( '为产品图与文章配图添加角标或平铺水印，下载压缩包直接入库。', 'wpphoto' ) ),
				array( 'web' => 'resize', 'icon' => 'equalizer', 'tone' => 'accent', 'title' => __( '尺寸缩放裁剪', 'wpphoto' ), 'desc' => __( '按统一比例批量缩放图片并清除拍摄位置信息，导出 ZIP 入库。', 'wpphoto' ) ),
				array( 'web' => 'svg', 'icon' => 'shield-check', 'tone' => 'ok', 'title' => __( 'SVG 净化改色', 'wpphoto' ), 'desc' => __( '批量净化矢量图标并替换品牌单色，导出的 ZIP 可直入编辑器图标库。', 'wpphoto' ) ),
			);

			$grid_items = array();
			foreach ( $tools as $t ) {
				$grid_items[] = array(
					'title'          => $t['title'],
					'desc'           => $t['desc'],
					'icon'           => $t['icon'],
					'tone'           => $t['tone'],
					'icon_style'     => 'bare',
					'pill'           => array(
						'label' => __( '在线工具', 'wpphoto' ),
						'tone'  => 'mute',
					),
					'status'         => __( '下载 ZIP 拖入上方入库', 'wpphoto' ),
					'status_tone'    => 'mute',
					'action_label'   => __( '前往制作 ↗', 'wpphoto' ),
					'action_url'     => WPPhoto_WPCY_Bridge::motucloud_tool_url( $t['web'] ),
					'action_target'  => '_blank',
					'action_variant' => 'secondary',
				);
			}

			Wenpai_Admin_UI::module_grid(
				array(
					'cols'  => 3,
					'items' => $grid_items,
				)
			);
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
			$plugin_ver  = defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0-alpha';
			$gallery_cfg = WPPhoto_Motu_Client::get_settings();
			$webp_ok     = wpphoto_host_supports_webp();
			$wpcy_ok     = wpphoto_is_wpcy_active();
			$wpsss_ok    = wpphoto_is_wpsss_active();

			$variant_map   = array(
				'preview_1920' => __( '1920px 高清', 'wpphoto' ),
				'preview_1280' => __( '1280px 标清', 'wpphoto' ),
				'original'     => __( '4K 原图（需密钥）', 'wpphoto' ),
			);
			$variant_label = isset( $variant_map[ $gallery_cfg['default_variant'] ] )
				? $variant_map[ $gallery_cfg['default_variant'] ]
				: __( '1920px 高清', 'wpphoto' );

			$eco_text = sprintf(
				/* translators: 1: WPCY status, 2: WPSSS status. */
				__( '文派叶子：%1$s · 文派智储：%2$s', 'wpphoto' ),
				$wpcy_ok ? __( '已启用', 'wpphoto' ) : __( '未启用', 'wpphoto' ),
				$wpsss_ok ? __( '已启用', 'wpphoto' ) : __( '未安装', 'wpphoto' )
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
					'desc'  => __( '检索可商用高清配图并保存到本站媒体库', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'gallery' ),
				),
				array(
					'icon'  => 'sparkle',
					'title' => __( '图标与站点图标', 'wpphoto' ),
					'desc'  => __( '管理编辑器矢量图标库，或导入墨图站点图标包', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'favicon' ),
				),
			);
			if ( '' !== $display['docs_url'] ) {
				$quick_links[] = array(
					'icon'     => 'external',
					'title'    => __( '使用文档', 'wpphoto' ),
					'desc'     => __( '查阅完整使用说明、常见问题与版本更新记录', 'wpphoto' ),
					'href'     => $display['docs_url'],
					'target'   => '_blank',
					'official' => ! $display['whitelabel'],
				);
			}

			Wenpai_Admin_UI::help_page(
				array(
					'slug'        => 'wpphoto',
					'whitelabel'  => $display['whitelabel'],
					'quick_links' => $quick_links,
					'groups'      => array(
						array(
							'title'    => __( '快速上手', 'wpphoto' ),
							'desc'     => __( '图库选图入库、接入编辑器图标库与墨图工具包一键识别', 'wpphoto' ),
							'icon'     => 'flash',
							'numbered' => true,
							'open'     => true,
							'steps'    => array(
								array(
									'title' => __( '检索并导入文章配图', 'wpphoto' ),
									'body'  => __( '在「图库」输入关键词检索高清实拍，点击缩略图可放大预览，点击「导入」即可保存到本站媒体库，无外部图床依赖。', 'wpphoto' ),
								),
								array(
									'title' => __( '启用编辑器矢量图标与站点图标', 'wpphoto' ),
									'body'  => __( '在「图标」按需搜索并启用开源矢量图标，即可在区块编辑器「图标」区块中调用；设计站点图标可前往墨图在线版导出 ZIP 后拖入一键生效。', 'wpphoto' ),
								),
								array(
									'title' => __( '识别墨图在线工具下载包', 'wpphoto' ),
									'body'  => __( '在墨图网页工具批量压缩、转 WebP、加水印或净化 SVG 后，直接将下载的 ZIP 压缩包拖入「工具」页即可自动识别并一键入库。', 'wpphoto' ),
								),
							),
						),
						array(
							'title' => __( '常见问题', 'wpphoto' ),
							'desc'  => __( '导入尺寸与密钥规则、大图渐进加载范围与内网离线配置方式', 'wpphoto' ),
							'icon'  => 'help',
							'steps' => array(
								array(
									'title' => __( '免密钥与填写 API 密钥有什么区别？', 'wpphoto' ),
									'body'  => __( '免密钥每日可免费导入 5 张 1920px 高清图（装文派叶子可升至 15 张/日）；填写免费 API 密钥后可解锁每日 50 张高清与 4K 原始大图导入。', 'wpphoto' ),
								),
								array(
									'title' => __( '大图渐进加载会影响小图标或列表缩略图吗？', 'wpphoto' ),
									'body'  => __( '不会。渐进模糊过渡仅对文章正文中宽度不小于 420 像素的导入大图生效，小尺寸缩略图、头像与装饰图标均自动跳过。', 'wpphoto' ),
								),
								array(
									'title' => __( '内网或纯离线环境如何关闭全部在线请求？', 'wpphoto' ),
									'body'  => __( '在站点根目录 wp-config.php 中添加 define( \'WENPAI_OFFLINE_MODE\', true ); 即可暂停所有在线图库与图标检索请求；本地工具包识别导入、上传预处理与 SVG 安全过滤不受影响。', 'wpphoto' ),
								),
							),
						),
					),
					'diagnostics' => array(
						'title'     => __( '环境与支持信息', 'wpphoto' ),
						'desc'      => __( '反馈问题时可复制以下脱敏运行摘要', 'wpphoto' ),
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
					'title'        => __( '文派生态协同插件', 'wpphoto' ),
					'only'         => array( 'wp-china-yes', 'bisheng', 'wpsss', 'wpfonts' ),
					'synergies'    => array(
						'wp-china-yes' => __( '解锁 50 文件大包一键入库、15 张/日图库免费高清额度与全站环境诊断', 'wpphoto' ),
						'bisheng'      => __( '在可视化页面编辑与模板排版中直接协同调用本站图库配图与品牌图标', 'wpphoto' ),
						'wpsss'        => __( '自动将图库导入与工具包入库的媒体附件同步至对象存储', 'wpphoto' ),
						'wpfonts'      => __( '与文派字库搭配使用，统一站点中文排版字体与页面配图质感', 'wpphoto' ),
					),
				)
			);

			echo '</div>';
		}
	}
}
