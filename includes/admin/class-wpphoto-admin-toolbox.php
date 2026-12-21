<?php
/**
 * Tab 4 (`工具`) & Right-Header Help (`帮助`) renderer for WPPhoto (文派图库).
 *
 * - Tools subnav:
 *   1. `图片批处理`: genuine in-admin browser-local batch image workbench (multi-file drag & drop,
 *      compression, WebP conversion, resize & camera/GPS stripping, watermark, SVG sanitization &
 *      color replacement, download or direct WP REST upload into Media Library) + 6 quick-select
 *      cards (18–26 char `text-caption` descriptions, zero false external links).
 *   2. `备份与重置`: kit `Wenpai_Admin_Tools` export / import / reset.
 * - Help screen: v0.15.0 `Wenpai_Admin_UI::help_page()` (D-54 auto WPCY diagnostics delegation)
 *   + `affiliated_plugins()`.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin_Toolbox', false ) ) {

	/**
	 * Renders the Tools (`工具`) and Help (`帮助`) screens.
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
			$view      = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'workbench';
			$is_backup = 'backup' === $view;
			$display   = WPPhoto_WPCY_Bridge::display_meta();
			$offline   = WPPhoto_Motu_Client::is_offline_mode();

			// Omit redundant page_head lede per copy.md §3.1.
			Wenpai_Admin_Shell::page_head( __( '工具', 'wpphoto' ) );

			Wenpai_Admin_UI::subnav(
				array(
					'current' => $is_backup ? 'backup' : 'workbench',
					'items'   => array(
						array(
							'id'    => 'workbench',
							'label' => __( '图片批处理', 'wpphoto' ),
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
			if ( $wpcy_active ) {
				self::render_batch_workbench();
			} elseif ( empty( $display['hide_links'] ) ) {
				$wpcy_url    = function_exists( 'admin_url' ) ? admin_url( 'plugin-install.php?s=wp-china-yes&tab=search&type=term' ) : 'https://wpcy.com';
				$gate_notice = esc_html__( '以下工具可免费跳转墨图云集在线版使用；安装并启用「文派叶子（WPCY）」后，将在当前页面直接解锁 6 合 1 站内批量处理（处理后一键存入媒体库），并将图库免密钥额度提升至每日 15 张。', 'wpphoto' )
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
			self::render_tool_cards( $display, $offline, $wpcy_active );

			if ( $wpcy_active ) {
				echo '<dialog class="wenpai-dialog wpphoto-picker-lightbox" id="wpphoto-batch-lightbox" aria-labelledby="wpphoto-batch-lb-title">';
				echo '<div class="wpphoto-picker-lightbox__media"><img id="wpphoto-batch-lb-img" src="" alt=""></div>';
				echo '<div class="wpphoto-picker-lightbox__bar">';
				echo '<div class="wpphoto-picker-lightbox__info"><h3 class="wpphoto-picker-lightbox__title" id="wpphoto-batch-lb-title"></h3><span class="wpphoto-picker-grid__meta" id="wpphoto-batch-lb-meta"></span></div>';
				echo '<button type="button" class="btn btn-ghost btn-sm" id="wpphoto-batch-lb-close">' . esc_html__( '关闭预览', 'wpphoto' ) . '</button>';
				echo '</div></dialog>';
			}

			echo '</div>';
		}

		/**
		 * Render the genuine in-admin browser-local batch image workbench card.
		 *
		 * @return void
		 */
		private static function render_batch_workbench() {
			$site_name = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'name' ) ) : '';
			$wm_text   = '' !== $site_name ? $site_name : __( '版权所有', 'wpphoto' );

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '本地图片批处理', 'wpphoto' ),
					'tip'               => __( '所有图片均在当前浏览器内离线完成处理，不发往外部服务器；单次最多选择 20 个文件，可直接下载或存入本站媒体库。', 'wpphoto' ),
					'tile'              => false,
					'attrs'             => array( 'id' => 'wpphoto-toolbox-workbench' ),
					'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => __( '本地处理', 'wpphoto' ), 'state' => 'ok' ) ),
				)
			);

			echo '<div class="wenpai-stack wenpai-stack--sm" data-wpphoto-toolbox>';

			// Mode selector
			echo '<div class="wpphoto-icon-tuning__row">';
			echo '<span class="wpphoto-icon-tuning__label">' . esc_html__( '处理模式', 'wpphoto' ) . '</span>';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_tool_mode',
					'value' => 'compress',
					'items' => array(
						'compress'  => __( '压缩', 'wpphoto' ),
						'webp'      => __( '转 WebP', 'wpphoto' ),
						'resize'    => __( '缩放', 'wpphoto' ),
						'watermark' => __( '水印', 'wpphoto' ),
						'svg'       => __( 'SVG', 'wpphoto' ),
					),
				)
			);
			echo '</div>';

			// Bitmap controls (shown for compress / webp / resize / watermark)
			echo '<div class="wpphoto-batch-params" id="wpphoto-tool-params-bitmap">';
			echo '<div class="wenpai-row">';
			echo '<label for="wpphoto-tool-quality">' . esc_html__( '输出画质', 'wpphoto' ) . '</label>';
			echo '<input type="range" class="wpphoto-icon-range" id="wpphoto-tool-quality" min="50" max="95" step="1" value="82">';
			echo '<span class="wpphoto-icon-tuning__val" id="wpphoto-tool-quality-val">82%</span>';
			echo '<label for="wpphoto-tool-max-edge">' . esc_html__( '长边上限', 'wpphoto' ) . '</label>';
			echo '<input type="number" class="small-text" id="wpphoto-tool-max-edge" min="320" max="8192" step="10" value="1920">';
			echo '<span class="description">px</span>';
			echo '</div>';
			echo '</div>';

			// Watermark extra controls (shown only when mode=watermark)
			echo '<div class="wpphoto-batch-params" id="wpphoto-tool-params-watermark" hidden>';
			echo '<div class="wenpai-row">';
			echo '<label for="wpphoto-tool-wm-text">' . esc_html__( '水印文字', 'wpphoto' ) . '</label>';
			echo '<input type="text" class="regular-text" id="wpphoto-tool-wm-text" value="' . esc_attr( $wm_text ) . '" placeholder="' . esc_attr__( '输入水印文字', 'wpphoto' ) . '">';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_tool_wm_pos',
					'value' => 'corner',
					'items' => array(
						'corner' => __( '右下角标', 'wpphoto' ),
						'tile'   => __( '斜向平铺', 'wpphoto' ),
						'center' => __( '居中半透', 'wpphoto' ),
					),
				)
			);
			echo '</div>';
			echo '</div>';

			// SVG extra controls (shown only when mode=svg)
			echo '<div class="wpphoto-batch-params" id="wpphoto-tool-params-svg" hidden>';
			echo '<div class="wenpai-row">';
			echo '<label><input type="checkbox" id="wpphoto-tool-svg-recolor" value="1"> ' . esc_html__( '统一替换为指定颜色', 'wpphoto' ) . '</label>';
			echo '<div class="wenpai-color-capsule">';
			echo '<span class="wenpai-color-capsule__swatch"><input type="color" id="wpphoto-tool-svg-color" value="#3858e9" aria-label="' . esc_attr__( '选择 SVG 替换颜色', 'wpphoto' ) . '"></span>';
			echo '<span class="wenpai-row-sep" aria-hidden="true"></span>';
			echo '<input type="text" id="wpphoto-tool-svg-hex" value="#3858E9" maxlength="7" aria-label="' . esc_attr__( 'SVG 十六进制色值', 'wpphoto' ) . '">';
			echo '</div>';
			echo '</div>';
			echo '</div>';

			// Dropzone
			echo '<label class="wpphoto-batch-dropzone" id="wpphoto-tool-dropzone" for="wpphoto-tool-files">';
			echo '<span class="wpphoto-batch-dropzone__icon">' . Wenpai_Admin_Icons::svg( 'upload' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built-in kit SVG.
			echo '<span class="wpphoto-batch-dropzone__title">' . esc_html__( '拖拽图片或 SVG 到此处，或点击选择本地文件', 'wpphoto' ) . '</span>';
			echo '<span class="wpphoto-batch-dropzone__sub" id="wpphoto-tool-hint">' . esc_html__( '支持 JPEG、PNG、WebP 与 SVG，单次最多批量处理 20 个文件，自动清除拍摄位置信息。', 'wpphoto' ) . '</span>';
			echo '<input type="file" id="wpphoto-tool-files" hidden multiple accept="image/jpeg,image/png,image/webp,image/bmp,image/svg+xml">';
			echo '</label>';

			echo '<p class="description" id="wpphoto-tool-status" aria-live="polite"></p>';

			// Processed file results list
			echo '<div class="wpphoto-batch-list" id="wpphoto-tool-results" hidden></div>';

			echo '<div class="wenpai-row" id="wpphoto-tool-actions" hidden>';
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '全部存入媒体库', 'wpphoto' ),
					'variant' => 'primary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-tool-upload-all' ),
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '按当前参数重算', 'wpphoto' ),
					'variant' => 'secondary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-tool-reprocess' ),
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '全部下载本地', 'wpphoto' ),
					'variant' => 'secondary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-tool-download-all' ),
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '清空列表', 'wpphoto' ),
					'variant' => 'ghost',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-tool-clear' ),
				)
			);
			echo '</div>';

			echo '</div>';
			Wenpai_Admin_UI::card_close();
		}

		/**
		 * Render 6 tool cards as a WPCY traffic & promotion gate:
		 * - Without WPCY: direct external links to `motucloud.com/{tuya,webp,mark,resize,svg,favicon}/?from=wpphoto`
		 * - With WPCY: switch in-admin batch mode AND preserve direct online tool link
		 *
		 * @param array<string, mixed> $display     White-label display metadata.
		 * @param bool                 $offline     Whether offline mode is active.
		 * @param bool                 $wpcy_active Whether WP-China-Yes is active.
		 * @return void
		 */
		private static function render_tool_cards( array $display, $offline, $wpcy_active = false ) {
			$tools = array(
				array( 'mode' => 'compress', 'web' => 'tuya', 'icon' => 'flash', 'tone' => 'accent', 'title' => __( '图片压缩', 'wpphoto' ), 'desc' => __( '批量压缩常见图片格式，明显缩减文件体积并保留清晰细节。', 'wpphoto' ) ),
				array( 'mode' => 'webp', 'web' => 'webp', 'icon' => 'image', 'tone' => 'ok', 'title' => __( 'WebP 转换', 'wpphoto' ), 'desc' => __( '批量将图片转为高压缩比 WebP 格式，加快前台页面加载。', 'wpphoto' ) ),
				array( 'mode' => 'watermark', 'web' => 'mark', 'icon' => 'feather', 'tone' => 'accent', 'title' => __( '图片水印', 'wpphoto' ), 'desc' => __( '为文章配图与产品照片批量添加角标、居中或斜向平铺水印。', 'wpphoto' ) ),
				array( 'mode' => 'resize', 'web' => 'resize', 'icon' => 'equalizer', 'tone' => 'accent', 'title' => __( '尺寸缩放', 'wpphoto' ), 'desc' => __( '按最大边长批量等比缩放图片，同步清除拍摄位置信息。', 'wpphoto' ) ),
				array( 'mode' => 'svg', 'web' => 'svg', 'icon' => 'shield-check', 'tone' => 'ok', 'title' => __( 'SVG 净化', 'wpphoto' ), 'desc' => __( '清理矢量图中的风险脚本与多余属性，支持批量替换单色。', 'wpphoto' ) ),
				array( 'mode' => 'favicon', 'web' => 'favicon', 'icon' => 'sparkle', 'tone' => 'accent', 'title' => __( '站点图标', 'wpphoto' ), 'desc' => __( '制作多尺寸站点图标与矢量徽标，直接应用到当前网站。', 'wpphoto' ) ),
			);

			$hide_links = ! empty( $display['hide_links'] ) || $offline;
			$grid_items = array();
			foreach ( $tools as $t ) {
				$is_fav  = 'favicon' === $t['mode'];
				$web_url = WPPhoto_WPCY_Bridge::motucloud_tool_url( $t['web'] );
				if ( $wpcy_active ) {
					$primary_href = $is_fav
						? WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'favicon' ) )
						: '#wpphoto-tool-mode-' . $t['mode'];
					$act_html     = '<span class="wenpai-row">';
					$act_html    .= Wenpai_Admin_UI::button_html(
						array(
							'label'   => $is_fav ? __( '制作图标', 'wpphoto' ) : __( '站内处理', 'wpphoto' ),
							'href'    => $primary_href,
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					);
					if ( ! $hide_links ) {
						$act_html .= Wenpai_Admin_UI::button_html(
							array(
								'label'   => __( '在线版', 'wpphoto' ),
								'href'    => $web_url,
								'target'  => '_blank',
								'variant' => 'ghost',
								'size'    => 'sm',
							)
						);
					}
					$act_html    .= '</span>';
					$grid_items[] = array(
						'title'       => $t['title'],
						'desc'        => $t['desc'],
						'icon'        => $t['icon'],
						'tone'        => $t['tone'],
						'icon_style'  => 'bare',
						'pill'        => array(
							'label' => __( '站内可用', 'wpphoto' ),
							'tone'  => 'ok',
						),
						'status'      => $is_fav ? __( '直达图标制作页', 'wpphoto' ) : __( '站内本地批处理', 'wpphoto' ),
						'status_tone' => 'mute',
						'action_html' => $act_html,
					);
				} else {
					$grid_items[] = array(
						'title'          => $t['title'],
						'desc'           => $t['desc'],
						'icon'           => $t['icon'],
						'tone'           => $t['tone'],
						'icon_style'     => 'bare',
						'pill'           => array(
							'label' => $is_fav ? __( '站内可用', 'wpphoto' ) : __( '在线工具', 'wpphoto' ),
							'tone'  => $is_fav ? 'ok' : 'mute',
						),
						'status'         => $is_fav ? __( '也可前往墨图在线制作', 'wpphoto' ) : __( '装文派叶子可解锁站内版', 'wpphoto' ),
						'status_tone'    => 'mute',
						'action_label'   => $hide_links ? ( $is_fav ? __( '制作图标', 'wpphoto' ) : __( '需启用叶子', 'wpphoto' ) ) : __( '在线使用 ↗', 'wpphoto' ),
						'action_url'     => $hide_links ? ( $is_fav ? WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'favicon' ) ) : '' ) : $web_url,
						'action_target'  => $hide_links ? '' : '_blank',
						'action_variant' => 'secondary',
					);
				}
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
				'original'     => __( '原始大图', 'wpphoto' ),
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
					'title' => __( '站点图标', 'wpphoto' ),
					'desc'  => __( '制作多形状配色站点图标并直接应用到本站', 'wpphoto' ),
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
							'desc'     => __( '首次选图入库、设置站点图标与使用本地图片批处理', 'wpphoto' ),
							'icon'     => 'flash',
							'numbered' => true,
							'open'     => true,
							'steps'    => array(
								array(
									'title' => __( '检索并导入文章配图', 'wpphoto' ),
									'body'  => __( '在「图库」输入关键词检索高清实拍，点击缩略图可放大预览，点击「导入图片」即可将文件下载保存至本站媒体库，无外部图床依赖。', 'wpphoto' ),
								),
								array(
									'title' => __( '制作并应用站点图标', 'wpphoto' ),
									'body'  => __( '在「图标」选择矢量图形、上传图片或输入文字，配合圆角、正圆、方形、盾形徽章与自定义主色实时查看对比度，点击「设为站点图标」即可生效。', 'wpphoto' ),
								),
								array(
									'title' => __( '批量压缩转换与上传处理', 'wpphoto' ),
									'body'  => __( '日常从媒体库上传大图时会自动按「设置」规则缩放与转码；有多张存量图片需要集中压缩、加水印或净化 SVG 时，可在「工具」页拖拽批量处理。', 'wpphoto' ),
								),
							),
						),
						array(
							'title' => __( '常见问题', 'wpphoto' ),
							'desc'  => __( '导入尺寸建议、大图渐进加载范围与内网离线配置方式', 'wpphoto' ),
							'icon'  => 'help',
							'steps' => array(
								array(
									'title' => __( '为什么默认采用 1920px 高清规格而不是原始大图？', 'wpphoto' ),
									'body'  => __( '1920px 宽度已满足桌面端宽屏横幅与正文配图的清晰度需求，同时文件体积通常比原始大图减少约八成，显著节省服务器磁盘与访客流量。', 'wpphoto' ),
								),
								array(
									'title' => __( '大图渐进加载会影响小图标或列表缩略图吗？', 'wpphoto' ),
									'body'  => __( '不会。渐进模糊过渡仅对文章正文中宽度不小于 420 像素的导入大图生效，小尺寸缩略图、头像与装饰图标均自动跳过。', 'wpphoto' ),
								),
								array(
									'title' => __( '内网或纯离线环境如何关闭全部在线请求？', 'wpphoto' ),
									'body'  => __( '在站点根目录 wp-config.php 中添加 define( \'WENPAI_OFFLINE_MODE\', true ); 即可暂停所有在线图库与图标检索请求；本地图片批处理、上传预处理、SVG 安全过滤与本地站点图标制作均不受影响。', 'wpphoto' ),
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
						'wp-china-yes' => __( '提供统一站点通行证、后台菜单收纳、全站环境诊断汇总与白标定制能力', 'wpphoto' ),
						'bisheng'      => __( '在可视化页面编辑与模板排版中直接协同调用本站图库配图与品牌图标', 'wpphoto' ),
						'wpsss'        => __( '自动将图库导入与本地转换后的媒体附件同步至对象存储', 'wpphoto' ),
						'wpfonts'      => __( '与文派字库搭配使用，统一站点中文排版字体与页面配图质感', 'wpphoto' ),
					),
				)
			);

			echo '</div>';
		}
	}
}
