<?php
/**
 * Tab 1: Overview (`概览`, default landing screen) for WPPhoto (文派图库).
 *
 * Pure native `wenpai-admin-ui` v0.15.0 architecture:
 * 1. `Wenpai_Admin_UI::stat_hub()` (4 metrics + alert strip + expandable runtime drawer)
 * 2. `Wenpai_Admin_UI::quick_bar()` (4-col seamless horizontal quick-action bar, zero card-in-card)
 * 3. `今日推荐图` horizontal card (read.wptea.com zero-blocking pattern: local transient + WP-Cron + async JS fallback)
 * 4. `连接与生态` full-width 3-row status card (API key inline editor, WPSSS, WPCY)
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
			$offline     = WPPhoto_Motu_Client::is_offline_mode();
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

			// 1. Calm 4-metric stat_hub with expandable runtime detail drawer.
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

			// 2. Native kit v0.15.0 seamless 4-column horizontal quick-action bar (zero card-in-card).
			Wenpai_Admin_UI::quick_bar(
				array(
					'columns'    => 4,
					'aria_label' => __( '常用功能入口', 'wpphoto' ),
					'items'      => array(
						array(
							'icon'  => 'image',
							'title' => __( '选图入库', 'wpphoto' ),
							'desc'  => __( '检索实拍存入媒体库', 'wpphoto' ),
							'href'  => WPPhoto_Admin::tab_url( 'gallery' ),
						),
						array(
							'icon'  => 'sparkle',
							'title' => __( '开源图标', 'wpphoto' ),
							'desc'  => __( '启用编辑器矢量图标', 'wpphoto' ),
							'href'  => WPPhoto_Admin::tab_url( 'favicon' ),
						),
						array(
							'icon'  => 'upload',
							'title' => __( '站点图标', 'wpphoto' ),
							'desc'  => __( '导入图标包一键生效', 'wpphoto' ),
							'href'  => WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'favicon' ) ),
						),
						array(
							'icon'  => 'tools',
							'title' => __( '工具包导入', 'wpphoto' ),
							'desc'  => __( '识别在线导出压缩包', 'wpphoto' ),
							'href'  => WPPhoto_Admin::tab_url( 'toolbox' ),
						),
					),
				)
			);

			// 3. Zero-blocking Daily Pick showcase (local transient + WP-Cron + async browser hydrate).
			if ( ! $offline ) {
				self::render_daily_pick_card( $hide_links );
			}

			// 4. Full-width Connection & Ecosystem status card.
			self::render_ecosystem_card( $quota, $wpsss, $wpcy_active, $hide_links );

			echo '</div>';
		}

		/**
		 * Render `今日推荐图` card strictly from local cache (zero blocking HTTP on render).
		 *
		 * @param bool $hide_links Whether white-label link hiding is active.
		 * @return void
		 */
		private static function render_daily_pick_card( $hide_links ) {
			$cached = WPPhoto_Motu_Client::get_cached_daily_pick();
			$today  = is_array( $cached ) && isset( $cached['today'] ) && is_array( $cached['today'] ) ? $cached['today'] : $cached;
			$asset  = is_array( $today ) && isset( $today['asset'] ) && is_array( $today['asset'] ) ? $today['asset'] : array();
			$slug   = ! empty( $asset['slug'] ) ? (string) $asset['slug'] : ( is_array( $today ) && ! empty( $today['assetSlug'] ) ? (string) $today['assetSlug'] : '' );
			$title  = ! empty( $asset['titleZh'] ) ? (string) $asset['titleZh'] : ( ! empty( $asset['title'] ) ? (string) $asset['title'] : '' );
			$note   = ! empty( $asset['descriptionZh'] ) ? (string) $asset['descriptionZh'] : '';
			if ( '' === $note && is_array( $today ) && ! empty( $today['curatorNote'] ) && false === strpos( (string) $today['curatorNote'], '墨图指数' ) ) {
				$note = (string) $today['curatorNote'];
			}
			if ( '' === $note ) {
				$note = __( '每日精选开源可商用实拍作品，支持一键导入本站媒体库。', 'wpphoto' );
			}
			$thumb  = '';
			if ( ! empty( $asset['thumbUrl'] ) ) {
				$thumb = (string) $asset['thumbUrl'];
			} elseif ( ! empty( $asset['previewUrl'] ) ) {
				$thumb = (string) $asset['previewUrl'];
			} elseif ( ! empty( $asset['url'] ) ) {
				$thumb = (string) $asset['url'];
			}
			$w    = ! empty( $asset['width'] ) ? (int) $asset['width'] : 0;
			$h    = ! empty( $asset['height'] ) ? (int) $asset['height'] : 0;
			$lic  = '';
			if ( isset( $asset['license'] ) && is_array( $asset['license'] ) ) {
				$lic = (string) ( $asset['license']['shortLabel'] ?? $asset['license']['spdxId'] ?? '' );
			}
			$date = is_array( $today ) && ! empty( $today['pickDate'] ) ? (string) $today['pickDate'] : '';
			$meta = implode( ' · ', array_filter( array( ( $w > 0 && $h > 0 ) ? $w . '×' . $h : '', $lic, $date ) ) );
			$warm = '' !== $slug && '' !== $title && '' !== $thumb;

			$head_html = '<a class="btn btn-ghost btn-sm" href="' . esc_url( WPPhoto_Admin::tab_url( 'gallery' ) ) . '">' . esc_html__( '浏览更多', 'wpphoto' ) . '</a>';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '今日推荐图', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => $head_html,
					'attrs'             => array(
						'id'               => 'wpphoto-daily-card',
						'data-needs-fetch' => $warm ? '0' : '1',
					),
				)
			);

			echo '<div class="wpphoto-picker-daily" id="wpphoto-daily-body">';
			if ( $warm ) {
				$web_url = WPPhoto_Motu_Client::base_url() . '/photos/' . rawurlencode( $slug ) . '?from=wpphoto';
				echo '<div class="wpphoto-picker-daily__media"><img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" decoding="async"></div>';
				echo '<div class="wpphoto-picker-daily__info">';
				echo '<h3 class="wpphoto-picker-daily__title">' . esc_html( $title ) . '</h3>';
				if ( '' !== $note ) {
					echo '<p class="wpphoto-picker-daily__desc">' . esc_html( $note ) . '</p>';
				}
				if ( '' !== $meta ) {
					echo '<span class="wpphoto-picker-grid__meta">' . esc_html( $meta ) . '</span>';
				}
				echo '<div class="wenpai-row">';
				echo '<button type="button" class="btn btn-primary btn-sm" data-wpphoto-daily-import="' . esc_attr( $slug ) . '">' . esc_html__( '一键导入', 'wpphoto' ) . '</button>';
				if ( ! $hide_links ) {
					echo '<a class="btn btn-ghost btn-sm" href="' . esc_url( $web_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '查看原图 ↗', 'wpphoto' ) . '</a>';
				}
				echo '</div></div>';
			} else {
				echo '<p class="description">' . esc_html__( '正在按需加载今日精选推荐图，不影响站点访问速度。', 'wpphoto' ) . '</p>';
			}
			echo '</div>';

			Wenpai_Admin_UI::card_close();
		}

		/**
		 * Render `连接与生态` full-width card.
		 *
		 * @param array<string, mixed> $quota       Photo quota snapshot.
		 * @param array<string, mixed> $wpsss       WPSSS status snapshot.
		 * @param bool                 $wpcy_active Whether WPCY is active.
		 * @param bool                 $hide_links  Whether white-label hides official links.
		 * @return void
		 */
		private static function render_ecosystem_card( array $quota, array $wpsss, $wpcy_active, $hide_links ) {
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
		}
	}
}
