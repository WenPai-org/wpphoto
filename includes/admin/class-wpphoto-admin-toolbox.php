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

			self::render_package_recognizer( $max_files, $wpcy_active, $display );
			self::render_online_tool_cards( $display, $offline );

			echo '</div>';
		}

		/**
		 * Render the MotuCloud ZIP & batch package auto-recognizer dropzone card.
		 *
		 * @param int                  $max_files   Max files per batch import.
		 * @param bool                 $wpcy_active Whether WP-China-Yes is active.
		 * @param array<string, mixed> $display     White-label display metadata.
		 * @return void
		 */
		private static function render_package_recognizer( $max_files, $wpcy_active, array $display ) {
			$head_html = '';
			if ( ! $wpcy_active && empty( $display['hide_links'] ) ) {
				$wpcy_url  = function_exists( 'admin_url' ) ? admin_url( 'plugin-install.php?s=wp-china-yes&tab=search&type=term' ) : 'https://wpcy.com';
				$head_html = '<a class="btn btn-ghost btn-sm" href="' . esc_url( $wpcy_url ) . '">' . esc_html__( '安装文派叶子解锁 50 文件', 'wpphoto' ) . '</a>';
			}

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '导入墨图工具包', 'wpphoto' ),
					'tip'               => __( '在墨图网页工具完成图片压缩、转 WebP、加水印、SVG 净化或站点图标制作并下载 ZIP 后，拖入此处自动识别并导入站点。', 'wpphoto' ),
					'tile'              => false,
					'attrs'             => array( 'id' => 'wpphoto-package-card' ),
					'head_actions_html' => $head_html,
				)
			);

			echo '<div class="wenpai-stack wenpai-stack--sm" data-wpphoto-package-importer>';

			echo '<label class="wpphoto-batch-dropzone" id="wpphoto-pkg-dropzone" for="wpphoto-pkg-files">';
			echo '<span class="wpphoto-batch-dropzone__icon">' . Wenpai_Admin_Icons::svg( 'upload' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span class="wpphoto-batch-dropzone__title">' . esc_html__( '拖入 ZIP 压缩包，或点击选择文件', 'wpphoto' ) . '</span>';
			echo '<span class="wpphoto-batch-dropzone__sub">' . esc_html(
				sprintf(
					/* translators: %d: max files per import. */
					__( '自动识别站点图标包（motu_favicon_kit.zip）、SVG 图标包与批处理图片包，单次最多 %d 个文件。', 'wpphoto' ),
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
				array( 'web' => 'favicon', 'icon' => 'sparkle', 'title' => __( '站点图标', 'wpphoto' ), 'desc' => __( '制作多尺寸网站图标与矢量徽标', 'wpphoto' ) ),
				array( 'web' => 'tuya', 'icon' => 'flash', 'title' => __( '图片压缩', 'wpphoto' ), 'desc' => __( '批量压缩 JPG / PNG / WebP 减小体积', 'wpphoto' ) ),
				array( 'web' => 'webp', 'icon' => 'image', 'title' => __( 'WebP 转换', 'wpphoto' ), 'desc' => __( '批量转为网页 WebP 格式加快加载', 'wpphoto' ) ),
				array( 'web' => 'mark', 'icon' => 'feather', 'title' => __( '图片水印', 'wpphoto' ), 'desc' => __( '批量添加文字角标、居中或平铺水印', 'wpphoto' ) ),
				array( 'web' => 'resize', 'icon' => 'equalizer', 'title' => __( '尺寸裁剪', 'wpphoto' ), 'desc' => __( '按统一比例缩放并清除拍摄位置信息', 'wpphoto' ) ),
				array( 'web' => 'svg', 'icon' => 'shield-check', 'title' => __( 'SVG 净化', 'wpphoto' ), 'desc' => __( '清理冗余代码并一键替换单色图标', 'wpphoto' ) ),
			);

			Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '墨图在线处理工具', 'wpphoto' ),
					'tip'   => __( '点击前往墨图网页版免费处理并打包下载 ZIP，完成后拖入上方区域即可导入站点。', 'wpphoto' ),
					'tile'  => false,
				)
			);
			echo '<div class="wpphoto-picker-links wpphoto-picker-links--three">';
			foreach ( $tools as $t ) {
				$url = WPPhoto_WPCY_Bridge::motucloud_tool_url( $t['web'] );
				echo '<a class="wpphoto-picker-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">';
				echo '<span class="wpphoto-picker-link__ico">' . Wenpai_Admin_Icons::svg( $t['icon'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<span class="wpphoto-picker-link__body"><span class="wpphoto-picker-link__title">' . esc_html( $t['title'] ) . '</span>';
				echo '<span class="wpphoto-picker-link__desc">' . esc_html( $t['desc'] ) . '</span></span>';
				echo '<span class="wpphoto-picker-link__arrow" aria-hidden="true">↗</span>';
				echo '</a>';
			}
			echo '</div>';
			Wenpai_Admin_UI::card_close();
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
				'preview_1280' => __( '1280px 标清', 'wpphoto' ),
				'preview_1920' => __( '1920px 高清', 'wpphoto' ),
				'original'     => __( '4K 原图', 'wpphoto' ),
			);
			$variant_label = isset( $variant_map[ $gallery_cfg['default_variant'] ] )
				? $variant_map[ $gallery_cfg['default_variant'] ]
				: __( '1280px 标清', 'wpphoto' );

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
									'body'  => __( '未填密钥时每日可免费在站内导入精选配图，启用文派叶子可获得更高免费额度；填写免费 API 密钥可进一步提升站内导入额度并支持直接导入 4K 原图。直接前往墨图图库网页下载原图不受插件额度影响。', 'wpphoto' ),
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
						'wp-china-yes' => __( '提升站内图库免费导入额度、解锁 50 文件大包一键入库与全站环境诊断', 'wpphoto' ),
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
