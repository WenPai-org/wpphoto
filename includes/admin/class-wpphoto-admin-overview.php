<?php
/**
 * Tab 1: Overview (`概览`, default landing screen) for WPPhoto (文派图库).
 *
 * Uses vendored `wenpai-admin-ui` v0.15.0 native dashboard patterns:
 * - `Wenpai_Admin_UI::stat_hub()` (4 calm metrics + expandable runtime drawer)
 * - 2-column split: Quick Workflow Links (left) + Quota & Ecosystem Synergy (right)
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin_Overview', false ) ) {

	/**
	 * Renders the Overview (`概览`) landing screen.
	 */
	class WPPhoto_Admin_Overview {

		/**
		 * Render Tab 1 (`概览`).
		 *
		 * @return void
		 */
		public static function render() {
			$quota       = WPPhoto_Motu_Client::get_quota_snapshot();
			$gallery_cfg = WPPhoto_Motu_Client::get_settings();
			$imported    = WPPhoto_Admin_Gallery::get_imported_items( 60 );
			$icons_state = WPPhoto_Icons_Registry::get_state();
			$icon_id     = function_exists( 'get_option' ) ? (int) get_option( 'site_icon', 0 ) : 0;
			$meta_opt    = class_exists( 'WPPhoto_REST_Site_Icon', false ) ? WPPhoto_REST_Site_Icon::META_OPTION : 'wpphoto_site_icon_meta';
			$icon_meta   = function_exists( 'get_option' ) ? get_option( $meta_opt, array() ) : array();
			$has_vec     = is_array( $icon_meta ) && ! empty( $icon_meta['svg_markup'] );
			$wpsss       = WPPhoto_WPCY_Bridge::wpsss_status();
			$wpcy_active = wpphoto_is_wpcy_active();
			$webp_ok     = wpphoto_host_supports_webp();
			$display     = WPPhoto_WPCY_Bridge::display_meta();
			$hide_links  = ! empty( $display['hide_links'] );

			$drawer_id  = 'wpphoto-overview-drawer';
			$toggle_btn = Wenpai_Admin_UI::drawer_toggle_html(
				array(
					'target'     => $drawer_id,
					'label'      => __( '运行详情', 'wpphoto' ),
					'open_label' => __( '收起详情', 'wpphoto' ),
				)
			);

			Wenpai_Admin_Shell::page_head( __( '概览', 'wpphoto' ), '', $toggle_btn );

			echo '<div class="wenpai-stack">';

			// 1. Calm 4-metric stat_hub with expandable runtime detail drawer.
			$quota_desc = $quota['has_key']
				? __( '已启用 API 密钥（含 4K 原图）', 'wpphoto' )
				: ( $quota['wpcy_active'] ? __( '已联动文派叶子', 'wpphoto' ) : __( '免密钥试用模式', 'wpphoto' ) );

			$variant_map = array(
				'preview_1920' => __( '1920px 高清', 'wpphoto' ),
				'preview_1280' => __( '1280px 标清', 'wpphoto' ),
				'original'     => __( '4K 原图', 'wpphoto' ),
			);
			$variant_txt = isset( $variant_map[ $gallery_cfg['default_variant'] ] )
				? $variant_map[ $gallery_cfg['default_variant'] ]
				: __( '1920px 高清', 'wpphoto' );

			$alert_cfg = array();
			if ( ! $webp_ok ) {
				$alert_cfg = array(
					'visible'      => true,
					'text'         => __( '当前主机环境暂不支持生成 WebP 缩略图，展开查看详情。', 'wpphoto' ),
					'action_label' => __( '查看详情', 'wpphoto' ),
				);
			} elseif ( 'unconfigured' === $wpsss['state'] ) {
				$alert_cfg = array(
					'visible'      => true,
					'text'         => __( '文派智储已启用但尚未配置存储桶，配置后新导入图片将自动上云。', 'wpphoto' ),
					'action_label' => __( '查看详情', 'wpphoto' ),
				);
			}

			Wenpai_Admin_UI::stat_hub(
				array(
					'drawer_id' => $drawer_id,
					'stats'     => array(
						array(
							'label' => __( '今日高清额度', 'wpphoto' ),
							'value' => (int) $quota['daily_remaining'] . ' / ' . (int) $quota['daily_cap'],
							'unit'  => __( '张', 'wpphoto' ),
							'desc'  => $quota_desc,
						),
						array(
							'label' => __( '已入库配图', 'wpphoto' ),
							'value' => (string) count( $imported ),
							'unit'  => __( '张', 'wpphoto' ),
							'desc'  => __( '已保存至本站媒体库', 'wpphoto' ),
						),
						array(
							'label' => __( '编辑器图标', 'wpphoto' ),
							'value' => (string) count( $icons_state['icons'] ),
							'unit'  => __( '枚', 'wpphoto' ),
							'desc'  => __( '直连区块编辑器图标库', 'wpphoto' ),
						),
						array(
							'label' => __( '站点图标', 'wpphoto' ),
							'value' => $icon_id > 0 ? __( '已设置', 'wpphoto' ) : __( '未设置', 'wpphoto' ),
							'desc'  => $icon_id > 0
								? ( $has_vec ? __( '已含矢量图标输出', 'wpphoto' ) : __( '已绑定站点图标', 'wpphoto' ) )
								: __( '支持导入墨图图标包', 'wpphoto' ),
						),
					),
					'alert'     => $alert_cfg,
					'channels'  => array(
						array(
							'label' => __( '默认导入尺寸', 'wpphoto' ),
							'value' => $variant_txt,
						),
						array(
							'label' => __( '主机 WebP 支持', 'wpphoto' ),
							'value' => $webp_ok ? __( '支持', 'wpphoto' ) : __( '暂不支持', 'wpphoto' ),
							'tone'  => $webp_ok ? '' : 'warn',
						),
						array(
							'label' => __( '云存储协同', 'wpphoto' ),
							'value' => 'connected' === $wpsss['state'] ? (string) $wpsss['label'] : ( 'unconfigured' === $wpsss['state'] ? __( '文派智储待配置', 'wpphoto' ) : __( '仅保存至本机磁盘', 'wpphoto' ) ),
							'tone'  => 'unconfigured' === $wpsss['state'] ? 'warn' : '',
						),
						array(
							'label' => __( '工具包单次上限', 'wpphoto' ),
							'value' => sprintf( /* translators: %d: max files. */ __( '%d 个文件', 'wpphoto' ), WPPhoto_Package_Importer::max_files_per_import() ),
						),
					),
				)
			);

			// 2. Two-column workspace overview: Quick Workflows + Quota & Ecosystem Status.
			echo '<div class="wenpai-split">';

			// Left: Quick workflow tiles (whole card clickable, zero repeated identical buttons).
			Wenpai_Admin_UI::card_open( array( 'title' => __( '常用功能', 'wpphoto' ), 'tile' => false ) );
			$entries = array(
				array(
					'icon'  => 'image',
					'title' => __( '搜索可商用配图', 'wpphoto' ),
					'desc'  => __( '按场景筛选高清实拍并一键存入本站媒体库', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'gallery' ),
				),
				array(
					'icon'  => 'sparkle',
					'title' => __( '管理编辑器图标库', 'wpphoto' ),
					'desc'  => __( '按需启用 Lucide、Remix、Tabler 等开源矢量图标', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'favicon' ),
				),
				array(
					'icon'  => 'upload',
					'title' => __( '设置站点图标', 'wpphoto' ),
					'desc'  => __( '拖入 motu_favicon_kit.zip 或单张图片一键生效', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'favicon' ) ),
				),
				array(
					'icon'  => 'tools',
					'title' => __( '导入墨图工具包', 'wpphoto' ),
					'desc'  => __( '自动识别压缩、WebP、水印与 SVG 净化导出包', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'toolbox' ),
				),
			);
			echo '<div class="wpphoto-picker-links">';
			foreach ( $entries as $e ) {
				echo '<a class="wpphoto-picker-link" href="' . esc_url( $e['href'] ) . '">';
				echo '<span class="wpphoto-picker-link__ico">' . Wenpai_Admin_Icons::svg( $e['icon'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<span class="wpphoto-picker-link__body"><span class="wpphoto-picker-link__title">' . esc_html( $e['title'] ) . '</span>';
				echo '<span class="wpphoto-picker-link__desc">' . esc_html( $e['desc'] ) . '</span></span>';
				echo '</a>';
			}
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			// Right: Quota & Ecosystem Synergy (cleanly consolidated here, NOT dangling on Settings!).
			$key_action_html = '<a class="btn btn-ghost btn-sm" href="#wpphoto-inline-key-box" id="wpphoto-toggle-key-box">'
				. esc_html( $quota['has_key'] ? __( '更换密钥', 'wpphoto' ) : __( '填写密钥', 'wpphoto' ) ) . '</a>';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '额度与协同', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => $key_action_html,
				)
			);

			echo '<div class="wenpai-stack wenpai-stack--sm">';

			echo '<div class="wpphoto-picker-keybar" id="wpphoto-inline-key-box" hidden>';
			echo '<div class="wenpai-row">';
			echo '<input type="password" class="regular-text" id="wpphoto-inline-key-input" placeholder="mp_live_…" autocomplete="off" aria-label="' . esc_attr__( '墨图图库 API 密钥', 'wpphoto' ) . '">';
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '保存并校验', 'wpphoto' ),
					'variant' => 'primary',
					'type'    => 'button',
					'size'    => 'sm',
					'attrs'   => array( 'id' => 'wpphoto-inline-key-save' ),
				)
			);
			echo '<span class="description" id="wpphoto-inline-key-status" aria-live="polite"></span>';
			echo '</div></div>';

			$wpsss_val_html = esc_html( (string) $wpsss['label'] );
			if ( 'unconfigured' === $wpsss['state'] && '' !== $wpsss['settings_url'] ) {
				$wpsss_val_html .= ' · <a href="' . esc_url( $wpsss['settings_url'] ) . '">' . esc_html__( '配置存储桶', 'wpphoto' ) . '</a>';
			} elseif ( 'uninstalled' === $wpsss['state'] && ! $hide_links ) {
				$wpsss_val_html = esc_html__( '搭配免费开源的文派智储可自动同步至 OSS / COS / S3', 'wpphoto' )
					. ' · <a href="' . esc_url( $wpsss['install_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '了解文派智储 ↗', 'wpphoto' ) . '</a>';
			}

			$wpcy_val_html = $wpcy_active
				? esc_html__( '已解锁每日 15 张免费高清与 50 文件大包入库', 'wpphoto' )
				: esc_html__( '未启用（安装后可享每日 15 张免费高清与 50 文件大包入库）', 'wpphoto' );
			if ( ! $wpcy_active && ! $hide_links ) {
				$wpcy_url       = function_exists( 'admin_url' ) ? admin_url( 'plugin-install.php?s=wp-china-yes&tab=search&type=term' ) : 'https://wpcy.com';
				$wpcy_val_html .= ' · <a href="' . esc_url( $wpcy_url ) . '">' . esc_html__( '安装文派叶子', 'wpphoto' ) . '</a>';
			}

			$key_val_html = $quota['has_key']
				? esc_html( sprintf( /* translators: %d: cap. */ __( '已配置，每日 %d 张高清与 4K 原图', 'wpphoto' ), (int) $quota['daily_cap'] ) )
				: esc_html__( '未配置（填写免费密钥可解锁每日 50 张与 4K 原图）', 'wpphoto' );
			if ( ! $hide_links ) {
				$key_val_html .= ' · <a href="' . esc_url( $quota['developers_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '免费获取密钥 ↗', 'wpphoto' ) . '</a>';
			}

			Wenpai_Admin_UI::status_list(
				array(
					'items' => array(
						array(
							'label'       => __( '图库接口密钥', 'wpphoto' ),
							'value_html'  => $key_val_html,
							'state'       => $quota['has_key'] ? 'ok' : 'mute',
							'state_label' => $quota['has_key'] ? __( '已启用', 'wpphoto' ) : __( '未配置', 'wpphoto' ),
						),
						array(
							'label'       => __( '云存储协同', 'wpphoto' ),
							'value_html'  => $wpsss_val_html,
							'state'       => 'connected' === $wpsss['state'] ? 'ok' : ( 'unconfigured' === $wpsss['state'] ? 'warn' : 'mute' ),
							'state_label' => 'connected' === $wpsss['state'] ? __( '已协同', 'wpphoto' ) : ( 'unconfigured' === $wpsss['state'] ? __( '待配置', 'wpphoto' ) : __( '未安装', 'wpphoto' ) ),
						),
						array(
							'label'       => __( '文派叶子', 'wpphoto' ),
							'value_html'  => $wpcy_val_html,
							'state'       => $wpcy_active ? 'ok' : 'mute',
							'state_label' => $wpcy_active ? __( '已联动', 'wpphoto' ) : __( '未启用', 'wpphoto' ),
						),
					),
				)
			);

			echo '</div>';
			Wenpai_Admin_UI::card_close();

			echo '</div></div>';
		}
	}
}
