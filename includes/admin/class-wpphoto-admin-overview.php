<?php
/**
 * Tab 1: Overview (`概览`, default landing screen) for WPPhoto (文派图库).
 *
 * Calm 3-band full-width vertical architecture using vendored `wenpai-admin-ui` v0.15.0:
 * 1. `Wenpai_Admin_UI::stat_hub()` (Photo API quota, Icon API quota, local assets, site icon + runtime drawer)
 * 2. Full-width 4-column `快速开始` workflow strip
 * 3. Full-width 3-row `连接与生态` status card (API key inline editor, WPSSS, WPCY)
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
			$icon_quota  = WPPhoto_Quota::get_icon_snapshot();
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

			echo '<div class="wenpai-stack" data-wpphoto-overview>';

			// Band 1: 4-metric stat_hub with expandable runtime detail drawer.
			$quota_desc = $quota['has_key']
				? __( '已启用密钥（含 4K）', 'wpphoto' )
				: ( $quota['wpcy_active'] ? __( '已联动文派叶子', 'wpphoto' ) : __( '站内免密钥额度', 'wpphoto' ) );

			$variant_map = array(
				'preview_1280' => __( '1280px 标清', 'wpphoto' ),
				'preview_1920' => __( '1920px 高清', 'wpphoto' ),
				'original'     => __( '4K 原图', 'wpphoto' ),
			);
			$variant_txt = isset( $variant_map[ $gallery_cfg['default_variant'] ] )
				? $variant_map[ $gallery_cfg['default_variant'] ]
				: __( '1280px 标清', 'wpphoto' );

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
					'text'         => __( '文派智储已启用但尚未配置存储桶，配置后新入库图片将自动同步。', 'wpphoto' ),
					'action_label' => __( '查看详情', 'wpphoto' ),
				);
			}

			Wenpai_Admin_UI::stat_hub(
				array(
					'drawer_id' => $drawer_id,
					'stats'     => array(
						array(
							'label' => __( '今日图库额度', 'wpphoto' ),
							'value' => (int) $quota['daily_remaining'] . ' / ' . (int) $quota['daily_cap'],
							'unit'  => __( '张', 'wpphoto' ),
							'desc'  => $quota_desc,
						),
						array(
							'label' => __( '今日图标额度', 'wpphoto' ),
							'value' => (int) $icon_quota['daily_remaining'] . ' / ' . (int) $icon_quota['daily_cap'],
							'unit'  => __( '枚', 'wpphoto' ),
							'desc'  => __( '网页与本地导入不限', 'wpphoto' ),
						),
						array(
							'label' => __( '本站素材', 'wpphoto' ),
							'value' => (string) count( $imported ),
							'unit'  => __( '张', 'wpphoto' ),
							'desc'  => sprintf(
								/* translators: %d: enabled editor icon count. */
								__( '已启用 %d 枚编辑器图标', 'wpphoto' ),
								count( $icons_state['icons'] )
							),
						),
						array(
							'label' => __( '站点图标', 'wpphoto' ),
							'value' => $icon_id > 0 ? __( '已设置', 'wpphoto' ) : __( '未设置', 'wpphoto' ),
							'desc'  => $icon_id > 0
								? ( $has_vec ? __( '已含矢量图标输出', 'wpphoto' ) : __( '已绑定站点图标', 'wpphoto' ) )
								: __( '支持导出包一键生效', 'wpphoto' ),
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
							'value' => 'connected' === $wpsss['state']
								? (string) $wpsss['driver_label']
								: ( 'unconfigured' === $wpsss['state'] ? __( '文派智储待配置', 'wpphoto' ) : __( '本机磁盘', 'wpphoto' ) ),
							'tone'  => 'unconfigured' === $wpsss['state'] ? 'warn' : '',
						),
						array(
							'label' => __( '网页下载导入', 'wpphoto' ),
							'value' => __( '不限次数', 'wpphoto' ),
						),
					),
				)
			);

			// Band 2: Full-width 4-column Quick Start strip.
			Wenpai_Admin_UI::card_open( array( 'title' => __( '快速开始', 'wpphoto' ), 'tile' => false ) );
			$entries = array(
				array(
					'icon'  => 'image',
					'title' => __( '选图入库', 'wpphoto' ),
					'desc'  => __( '检索实拍并存入媒体库', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'gallery' ),
				),
				array(
					'icon'  => 'sparkle',
					'title' => __( '开源图标', 'wpphoto' ),
					'desc'  => __( '按需启用编辑器矢量图标', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'favicon' ),
				),
				array(
					'icon'  => 'upload',
					'title' => __( '站点图标', 'wpphoto' ),
					'desc'  => __( '拖入图标包一键生效', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'favicon' ) ),
				),
				array(
					'icon'  => 'tools',
					'title' => __( '工具包导入', 'wpphoto' ),
					'desc'  => __( '识别墨图在线导出压缩包', 'wpphoto' ),
					'href'  => WPPhoto_Admin::tab_url( 'toolbox' ),
				),
			);
			echo '<div class="wpphoto-picker-links wpphoto-picker-links--four">';
			foreach ( $entries as $e ) {
				echo '<a class="wpphoto-picker-link" href="' . esc_url( $e['href'] ) . '">';
				echo '<span class="wpphoto-picker-link__ico">' . Wenpai_Admin_Icons::svg( $e['icon'] ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<span class="wpphoto-picker-link__body"><span class="wpphoto-picker-link__title">' . esc_html( $e['title'] ) . '</span>';
				echo '<span class="wpphoto-picker-link__desc">' . esc_html( $e['desc'] ) . '</span></span>';
				echo '</a>';
			}
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			// Band 3: Full-width Connection & Ecosystem status card.
			$key_action_html = '<a class="btn btn-ghost btn-sm" href="#wpphoto-inline-key-box" id="wpphoto-toggle-key-box">'
				. esc_html( $quota['has_key'] ? __( '更换密钥', 'wpphoto' ) : __( '填写密钥', 'wpphoto' ) ) . '</a>';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '连接与生态', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => $key_action_html,
				)
			);

			echo '<div class="wenpai-stack wenpai-stack--sm">';

			echo '<div class="wpphoto-picker-keybar" id="wpphoto-inline-key-box" hidden>';
			echo '<div class="wenpai-row">';
			echo '<input type="password" class="regular-text" id="wpphoto-inline-key-input" placeholder="mp_live_…" autocomplete="off" aria-label="' . esc_attr__( '墨图接口 API 密钥', 'wpphoto' ) . '">';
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

			$key_val_html = $quota['has_key']
				? esc_html__( '已启用，支持更高站内额度与 4K 原图直导', 'wpphoto' )
				: esc_html__( '配置免费密钥可提升站内额度并解锁 4K 原图，网页下载导入不受影响', 'wpphoto' );
			if ( ! $hide_links ) {
				$key_val_html .= ' · <a href="' . esc_url( $quota['developers_url'] ) . '" target="_blank" rel="noopener noreferrer">'
					. esc_html( $quota['has_key'] ? __( '管理密钥 ↗', 'wpphoto' ) : __( '获取免费密钥 ↗', 'wpphoto' ) ) . '</a>';
			}

			$wpsss_val_html = esc_html( (string) $wpsss['label'] );
			if ( 'unconfigured' === $wpsss['state'] && '' !== $wpsss['settings_url'] ) {
				$wpsss_val_html .= ' · <a href="' . esc_url( $wpsss['settings_url'] ) . '">' . esc_html__( '配置存储桶', 'wpphoto' ) . '</a>';
			} elseif ( 'uninstalled' === $wpsss['state'] && ! $hide_links ) {
				$wpsss_val_html = esc_html__( '搭配免费开源的文派智储可自动同步至对象存储', 'wpphoto' )
					. ' · <a href="' . esc_url( $wpsss['install_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '了解文派智储 ↗', 'wpphoto' ) . '</a>';
			}

			$wpcy_val_html = $wpcy_active
				? esc_html__( '已提升站内图库与图标每日免费额度', 'wpphoto' )
				: esc_html__( '安装后可提升站内图库与图标每日免费额度', 'wpphoto' );
			if ( ! $wpcy_active && ! $hide_links ) {
				$wpcy_url       = function_exists( 'admin_url' ) ? admin_url( 'plugin-install.php?s=wp-china-yes&tab=search&type=term' ) : 'https://wpcy.com';
				$wpcy_val_html .= ' · <a href="' . esc_url( $wpcy_url ) . '">' . esc_html__( '安装文派叶子', 'wpphoto' ) . '</a>';
			}

			Wenpai_Admin_UI::status_list(
				array(
					'items' => array(
						array(
							'label'       => __( 'API 密钥', 'wpphoto' ),
							'value_html'  => $key_val_html,
							'state'       => $quota['has_key'] ? 'ok' : 'mute',
							'state_label' => $quota['has_key'] ? __( '已启用', 'wpphoto' ) : __( '未配置', 'wpphoto' ),
						),
						array(
							'label'       => __( '文派智储', 'wpphoto' ),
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

			echo '</div>';
		}
	}
}
