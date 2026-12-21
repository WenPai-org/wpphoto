<?php
/**
 * Tab 4 (`工具`) & Right-Header Help (`帮助`) renderer for WPPhoto (文派图库).
 *
 * - Tools subnav: `离线工具箱` (WPCY 4.0 dual-activation 6-in-1 tools vs standalone clean links)
 *   and `备份与重置` (kit Wenpai_Admin_Tools export / import / reset).
 * - Help screen: v0.15.0 `Wenpai_Admin_UI::help_page()` + `affiliated_plugins()`.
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
			$view        = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'offline';
			$is_backup   = 'backup' === $view;
			$wpcy_active = wpphoto_is_toolbox_active();

			Wenpai_Admin_Shell::page_head(
				'工具',
				$is_backup
					? '迁移站点前可导出不含密钥的设置文件，或从备份恢复；恢复默认设置需二次勾选确认。'
					: ( $wpcy_active
						? '已与文派叶子（WPCY 4.0）联动激活 6 合 1 站内离线工具箱，支持批处理后一键导入媒体库。'
						: '6 款纯浏览器离线图像工具永久免费开放；启用文派叶子（WPCY 4.0）后可在站内批处理并直入媒体库。' )
			);

			Wenpai_Admin_UI::subnav(
				array(
					'current' => $is_backup ? 'backup' : 'offline',
					'items'   => array(
						array( 'id' => 'offline', 'label' => '离线工具箱', 'url' => WPPhoto_Admin::tab_url( 'toolbox' ) ),
						array( 'id' => 'backup', 'label' => '备份与重置', 'url' => WPPhoto_Admin::tab_url( 'toolbox', array( 'view' => 'backup' ) ) ),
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

			if ( $wpcy_active ) {
				Wenpai_Admin_UI::notice(
					array(
						'level' => 'ok',
						'text'  => 'WPCY 4.0 与文派图库已联动：下方 6 款离线工具均在本地浏览器运行，图片不上传外部服务器，单次支持最多 20 张直入媒体库。',
					)
				);
			} else {
				Wenpai_Admin_UI::next(
					array(
						'icon'    => 'plug',
						'title'   => '启用文派叶子（WPCY 4.0）解锁站内 6 合 1 离线工具箱',
						'desc'    => '当前处于独立模式，下方 6 款工具已直连 motucloud.com 免费网页版（仅带 ?from=wpphoto，不携带本站信息）。启用 WPCY 4.0 即可在站内直接批处理并导入媒体库。',
						'actions' => array(
							array( 'label' => '了解文派叶子 WPCY', 'href' => 'https://wpcy.com/', 'variant' => 'primary', 'target' => '_blank' ),
						),
					)
				);
			}

			$tools = array(
				array( 'slug' => 'tuya', 'icon' => 'flash', 'tone' => 'accent', 'title' => '图压 · 无损压缩', 'desc' => '浏览器本地批量压缩 JPEG / PNG / WebP，保留清晰细节，图片不离本机。' ),
				array( 'slug' => 'webp', 'icon' => 'image', 'tone' => 'ok', 'title' => 'WebP 格式转换', 'desc' => '批量转换并校验 WebP 编码，不支持的旧版浏览器自动回退 JPEG。' ),
				array( 'slug' => 'mark', 'icon' => 'shield-check', 'tone' => 'accent', 'title' => '批量防盗水印', 'desc' => '为产品图、资质照或文章配图批量添加角标或斜向平铺水印。' ),
				array( 'slug' => 'resize', 'icon' => 'equalizer', 'tone' => 'accent', 'title' => '批量裁剪与去 EXIF', 'desc' => '统一导出尺寸比例，彻底清除照片中的拍摄 GPS 坐标与相机信息。' ),
				array( 'slug' => 'svg', 'icon' => 'sparkle', 'tone' => 'ok', 'title' => 'SVG 净化与改色', 'desc' => '剔除脚本属性、压缩多余路径并实时替换品牌单色。' ),
				array( 'slug' => 'favicon', 'icon' => 'home', 'tone' => 'accent', 'title' => '站点图标全套生成', 'desc' => '生成多帧 favicon.ico、矢量 favicon.svg 与 PWA 清单。' ),
			);

			$grid_items = array();
			foreach ( $tools as $t ) {
				if ( $wpcy_active ) {
					$is_fav       = 'favicon' === $t['slug'];
					$grid_items[] = array(
						'title'          => $t['title'],
						'desc'           => $t['desc'],
						'icon'           => $t['icon'],
						'tone'           => $t['tone'],
						'pill'           => array( 'label' => '站内已激活', 'tone' => 'ok' ),
						'status'         => '本地 Canvas 离线处理',
						'status_tone'    => 'ok',
						'action_label'   => $is_fav ? '前往工坊' : '站内启动',
						'action_url'     => $is_fav ? WPPhoto_Admin::tab_url( 'favicon' ) : WPPhoto_WPCY_Bridge::motucloud_tool_url( $t['slug'] ),
						'action_target'  => $is_fav ? '' : '_blank',
						'action_variant' => 'secondary',
					);
				} else {
					$grid_items[] = array(
						'title'          => $t['title'],
						'desc'           => $t['desc'],
						'icon'           => $t['icon'],
						'tone'           => $t['tone'],
						'pill'           => array( 'label' => '免费网页版', 'tone' => 'mute' ),
						'status'         => 'motucloud.com · 不携带本站域名',
						'status_tone'    => 'mute',
						'action_label'   => '打开网页工具',
						'action_url'     => WPPhoto_WPCY_Bridge::motucloud_tool_url( $t['slug'] ),
						'action_target'  => '_blank',
						'action_variant' => 'ghost',
					);
				}
			}

			Wenpai_Admin_UI::module_grid(
				array(
					'cols'  => 3,
					'items' => $grid_items,
				)
			);

			echo '</div>';
		}

		/**
		 * Render universal Help (`帮助`) screen via `Wenpai_Admin_UI::help_page()`.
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

			$eco_text = sprintf(
				'WPCY 4.0（%s）· WPSSS（%s）',
				$wpcy_ok ? '已联动' : '未启用',
				$wpsss_ok ? '已协同' : '未安装'
			);

			$copy_text = sprintf(
				"插件：%s（WPPhoto）%s\nWordPress：%s\nPHP：%s\n主机 WebP：%s\n默认导入规格：%s\nCyberCDN 渐进显影：%s",
				$display['brand'],
				$plugin_ver,
				$wp_ver,
				$php_ver,
				$webp_ok ? '支持' : '不支持',
				(string) $gallery_cfg['default_variant'],
				! empty( $gallery_cfg['cybercdn_reveal'] ) ? '已开启' : '已关闭'
			);

			Wenpai_Admin_Shell::page_head( '帮助' );

			echo '<div class="wenpai-stack">';

			Wenpai_Admin_UI::help_page(
				array(
					'quick_links' => array(
						array(
							'icon'  => 'image',
							'title' => '图库选图',
							'desc'  => '按用途与可商用条件检索高清实拍并一键入库',
							'href'  => WPPhoto_Admin::tab_url( 'gallery' ),
						),
						array(
							'icon'  => 'settings',
							'title' => '导入与加载设置',
							'desc'  => '配置 1920px WebP、CyberCDN 渐进显影与 SVG 白名单',
							'href'  => WPPhoto_Admin::tab_url( 'settings' ),
						),
						array(
							'icon'     => 'external',
							'title'    => '在线文档',
							'desc'     => '查阅文派图库完整手册、REST 接口与更新日志',
							'href'     => $display['docs_url'],
							'target'   => '_blank',
							'official' => true,
						),
					),
					'groups'      => array(
						array(
							'title'    => '快速开始',
							'desc'     => '完成首次选图、图标配置与本地预处理检查',
							'icon'     => 'flash',
							'numbered' => true,
							'open'     => true,
							'steps'    => array(
								array(
									'title' => '在图库检索并导入首张配图',
									'body'  => '在「图库」保持默认「1920px（推荐）」与「仅可商用」筛选，点击导入媒体库即可生成零外链的 motu- 规范本地附件。',
								),
								array(
									'title' => '设计并写入本站图标',
									'body'  => '前往「图标」挑选商用矢量图标或上传站点 Logo，点击「设为本站图标」即可同步生成 512px PNG 与矢量 favicon.svg。',
								),
								array(
									'title' => '核对上传前预处理与 CyberCDN 显影',
									'body'  => '默认已开启大图渐进式模糊加载（宽度 >= 420px）与本地智能压缩；需要自定义开发者密钥或水印时可在设置右上角切到「高级」。',
								),
							),
						),
						array(
							'title' => '常见问题',
							'desc'  => '导入规格选择、渐进加载范围、SVG 安全与离线模式',
							'icon'  => 'help',
							'steps' => array(
								array(
									'title' => '为什么默认推荐使用 1920px 超清 WebP 而不是 4K 原图？',
									'body'  => '1920px WebP 已满足绝大多数桌面宽屏与文章横幅清晰度需求，体积比 4K 原图减少约 85%，并直走 CyberCDN 边缘缓存，加载更快且不浪费主机存储。',
								),
								array(
									'title' => 'CyberCDN 渐进式模糊加载会影响小图标或缩略图吗？',
									'body'  => '不会。文派图库仅对文章内宽度不小于 420px 的导入大图启用方案 A 模糊显影，小缩略图、头像与图标均自动跳过，且加载完毕后 180ms 快速清晰退场。',
								),
								array(
									'title' => '内网或离线环境如何彻底禁止外网请求？',
									'body'  => '在 wp-config.php 中定义 define( \'WENPAI_OFFLINE_MODE\', true ); 后，所有指向 photos.motucloud.com 的在线检索与导入将自动暂停，本地预处理、SVG 双闸与图标工坊本地导出不受影响。',
								),
							),
						),
					),
					'links'       => array(
						array(
							'label'    => '前往赛博论坛交流',
							'href'     => $display['feedback_url'],
							'new_tab'  => true,
							'official' => true,
						),
					),
					'diagnostics' => array(
						'title'     => '环境与支持信息',
						'desc'      => '提交问题排查时可一键复制以下脱敏摘要',
						'meta'      => 'WP ' . $wp_ver . ' · PHP ' . $php_ver . ' · WPPhoto ' . $plugin_ver,
						'icon'      => 'info',
						'items'     => array(
							array( 'label' => '插件版本', 'value' => $display['brand'] . ' ' . $plugin_ver ),
							array( 'label' => '运行环境', 'value' => 'WordPress ' . $wp_ver . ' · PHP ' . $php_ver . ' · WebP ' . ( $webp_ok ? '可用' : '受限' ) ),
							array( 'label' => '默认规格', 'value' => $gallery_cfg['default_variant'] . ' · CyberCDN 显影' . ( ! empty( $gallery_cfg['cybercdn_reveal'] ) ? '已开启' : '已关闭' ), 'tone' => 'ok' ),
							array( 'label' => '生态协同', 'value' => $eco_text, 'tone' => ( $wpcy_ok || $wpsss_ok ) ? 'ok' : '' ),
						),
						'copy_text' => $copy_text,
					),
				)
			);

			Wenpai_Admin_UI::affiliated_plugins(
				array(
					'current_slug' => 'wpphoto',
					'title'        => '文派生态协同插件',
					'only'         => array( 'wp-china-yes', 'wpsss', 'wpfonts' ),
					'synergies'    => array(
						'wp-china-yes' => '双开激活站内 6 合 1 离线工具箱，并提供统一白标与加速底座',
						'wpsss'        => '自动承接图库导入与本地转 WebP 后的媒体文件直传对象存储',
						'wpfonts'      => '与文派字库配套使用，统一站点中文排版字体与视觉配图风格',
					),
				)
			);

			echo '</div>';
		}
	}
}
