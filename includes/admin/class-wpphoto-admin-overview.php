<?php
/**
 * Tab 1: Overview (`概览`, default landing screen) for WPPhoto (文派图库).
 *
 * Clean, zero-duplication layout built strictly on vendored `wenpai-admin-ui` v0.15.0:
 * 1. `Wenpai_Admin_UI::stat_hub()`: 4 distinct site-level numbers + expandable runtime drawer
 * 2. `.wenpai-split.wenpai-split--equal`: Left `今日推荐图` (zero-blocking cache + Cron + async hydrate)
 *    | Right: `额度与生态` (`Wenpai_Admin_UI::quota_list()` + inline API key + concise ecosystem status)
 * 3. `最近入库` (`Wenpai_Admin_UI::thumb_list()`, shown only when local imported photos exist)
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

			// 1. Calm 4-metric stat_hub (zero duplication with ecosystem card below).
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
			}

			Wenpai_Admin_UI::stat_hub(
				array(
					'drawer_id' => $drawer_id,
					'stats'     => array(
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
							'desc'  => __( '区块编辑器可直接调用', 'wpphoto' ),
						),
						array(
							'label' => __( '今日图库余量', 'wpphoto' ),
							'value' => (int) $quota['daily_remaining'] . ' / ' . (int) $quota['daily_cap'],
							'unit'  => __( '张', 'wpphoto' ),
							'desc'  => __( '网页下载与导入不限', 'wpphoto' ),
						),
						array(
							'label' => __( '站点图标', 'wpphoto' ),
							'value' => $icon_id > 0 ? __( '已设置', 'wpphoto' ) : __( '未设置', 'wpphoto' ),
							'desc'  => $icon_id > 0
								? ( $has_vec ? __( '已含矢量图标输出', 'wpphoto' ) : __( '已绑定站点图标', 'wpphoto' ) )
								: __( '支持导入导出包一键生效', 'wpphoto' ),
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
							'label' => __( '网页下载导入', 'wpphoto' ),
							'value' => __( '不限次数', 'wpphoto' ),
						),
						array(
							'label' => __( '单包上限', 'wpphoto' ),
							'value' => sprintf( /* translators: %d: max files per zip. */ __( '%d 个文件', 'wpphoto' ), WPPhoto_Package_Importer::max_files_per_import() ),
						),
					),
				)
			);

			// 2. Equal-height 50/50 split: Left Daily Pick | Right Quotas & Ecosystem.
			if ( ! $offline ) {
				echo '<div class="wenpai-split wenpai-split--equal">';
				self::render_daily_pick_card( $hide_links );
				self::render_quota_and_ecosystem_card( $quota, $icon_quota, $wpsss, $wpcy_active, $hide_links );
				echo '</div>';
			} else {
				self::render_quota_and_ecosystem_card( $quota, $icon_quota, $wpsss, $wpcy_active, $hide_links );
			}

			// 3. Recent local imported photos via native `Wenpai_Admin_UI::thumb_list()` (only when non-empty).
			if ( ! empty( $imported ) ) {
				self::render_recent_imported_card( array_slice( $imported, 0, 3 ) );
			}

			echo '</div>';
		}

		/**
		 * Render left split card: `今日推荐图` strictly from local cache (zero blocking HTTP on render).
		 *
		 * @param bool $hide_links Whether white-label hides official links.
		 * @return void
		 */
		private static function render_daily_pick_card( $hide_links ) {
			$cached = WPPhoto_Motu_Client::get_cached_daily_pick();
			$today  = is_array( $cached ) && isset( $cached['today'] ) && is_array( $cached['today'] ) ? $cached['today'] : $cached;
			$asset  = is_array( $today ) && isset( $today['asset'] ) && is_array( $today['asset'] ) ? $today['asset'] : array();
			$slug   = ! empty( $asset['slug'] ) ? (string) $asset['slug'] : ( is_array( $today ) && ! empty( $today['assetSlug'] ) ? (string) $today['assetSlug'] : '' );
			$title  = ! empty( $asset['titleZh'] ) ? (string) $asset['titleZh'] : ( ! empty( $asset['title'] ) ? (string) $asset['title'] : '' );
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
			$lic  = isset( $asset['license'] ) && is_array( $asset['license'] )
				? (string) ( $asset['license']['shortLabel'] ?? $asset['license']['spdxId'] ?? '' )
				: '';
			$date = is_array( $today ) && ! empty( $today['pickDate'] ) ? (string) $today['pickDate'] : '';
			$meta = implode( ' · ', array_filter( array( ( $w > 0 && $h > 0 ) ? $w . '×' . $h : '', $lic, $date ) ) );
			$warm = '' !== $slug && '' !== $title && '' !== $thumb;

			$head_html = '<a class="btn btn-ghost btn-sm" href="' . esc_url( WPPhoto_Admin::tab_url( 'gallery' ) ) . '">' . esc_html__( '逛图库', 'wpphoto' ) . '</a>';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '今日推荐图', 'wpphoto' ),
					'tile'              => false,
					'class'             => 'wenpai-card--equal',
					'head_actions_html' => $head_html,
					'attrs'             => array(
						'id'               => 'wpphoto-daily-card',
						'data-needs-fetch' => $warm ? '0' : '1',
					),
				)
			);

			echo '<div class="wenpai-card__body"><div class="wpphoto-picker-daily" id="wpphoto-daily-body">';
			if ( $warm ) {
				$web_url = WPPhoto_Motu_Client::base_url() . '/photos/' . rawurlencode( $slug ) . '?from=wpphoto';
				echo '<div class="wpphoto-picker-daily__media"><img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" decoding="async"></div>';
				echo '<div class="wpphoto-picker-daily__info">';
				echo '<h3 class="wpphoto-picker-daily__title">' . esc_html( $title ) . '</h3>';
				if ( '' !== $meta ) {
					echo '<span class="wpphoto-picker-grid__meta">' . esc_html( $meta ) . '</span>';
				}
				echo '</div>';
				echo '<div class="wenpai-row">';
				echo '<button type="button" class="btn btn-primary btn-sm" data-wpphoto-daily-import="' . esc_attr( $slug ) . '">' . esc_html__( '一键导入', 'wpphoto' ) . '</button>';
				if ( ! $hide_links ) {
					echo '<a class="btn btn-ghost btn-sm" href="' . esc_url( $web_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '查看原图 ↗', 'wpphoto' ) . '</a>';
				}
				echo '</div>';
			} else {
				echo '<p class="description">' . esc_html__( '正在按需加载今日精选推荐图，不影响站点访问速度。', 'wpphoto' ) . '</p>';
			}
			echo '</div></div>';

			Wenpai_Admin_UI::card_close();
		}

		/**
		 * Render right split card: `额度与生态` combining native `quota_list()` + inline API key + concise status rows.
		 *
		 * @param array<string, mixed> $quota       Photo quota snapshot.
		 * @param array<string, mixed> $icon_quota  Icon quota snapshot.
		 * @param array<string, mixed> $wpsss       WPSSS status snapshot.
		 * @param bool                 $wpcy_active Whether WPCY is active.
		 * @param bool                 $hide_links  Whether white-label hides official links.
		 * @return void
		 */
		private static function render_quota_and_ecosystem_card( array $quota, array $icon_quota, array $wpsss, $wpcy_active, $hide_links ) {
			$photo_cap  = max( 1, (int) $quota['daily_cap'] );
			$photo_used = min( $photo_cap, max( 0, (int) $quota['daily_used'] ) );
			$photo_pct  = (int) round( ( $photo_used / $photo_cap ) * 100 );

			$icon_cap  = max( 1, (int) $icon_quota['daily_cap'] );
			$icon_used = min( $icon_cap, max( 0, (int) $icon_quota['daily_used'] ) );
			$icon_pct  = (int) round( ( $icon_used / $icon_cap ) * 100 );

			$key_action_html = '<a class="btn btn-ghost btn-sm" href="#wpphoto-inline-key-box" id="wpphoto-toggle-key-box">'
				. esc_html( $quota['has_key'] ? __( '更换密钥', 'wpphoto' ) : __( '填写密钥', 'wpphoto' ) ) . '</a>';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '额度与生态', 'wpphoto' ),
					'tile'              => false,
					'class'             => 'wenpai-card--equal',
					'head_actions_html' => $key_action_html,
				)
			);

			echo '<div class="wenpai-card__body"><div class="wenpai-stack wenpai-stack--sm">';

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

			Wenpai_Admin_UI::quota_list(
				array(
					'auto_sort' => false,
					'items'     => array(
						array(
							'name'         => __( '图库高清直导', 'wpphoto' ),
							'usage'        => sprintf( /* translators: 1: remaining, 2: cap. */ __( '剩余 %1$d / %2$d 张', 'wpphoto' ), (int) $quota['daily_remaining'], $photo_cap ),
							'percent'      => $photo_pct,
							'note'         => $quota['has_key'] ? __( '已含 4K 原图直导', 'wpphoto' ) : __( '配置免费密钥可提额并解锁 4K 原图', 'wpphoto' ),
							'action_label' => __( '去选图', 'wpphoto' ),
							'action_url'   => WPPhoto_Admin::tab_url( 'gallery' ),
						),
						array(
							'name'         => __( '开源图标直装', 'wpphoto' ),
							'usage'        => sprintf( /* translators: 1: remaining, 2: cap. */ __( '剩余 %1$d / %2$d 枚', 'wpphoto' ), (int) $icon_quota['daily_remaining'], $icon_cap ),
							'percent'      => $icon_pct,
							'note'         => __( '本地与网页包导入不占额度', 'wpphoto' ),
							'action_label' => __( '去选图标', 'wpphoto' ),
							'action_url'   => WPPhoto_Admin::tab_url( 'favicon' ),
						),
					),
				)
			);

			$key_val = $hide_links
				? esc_html( $quota['has_key'] ? __( '已含 4K 原图', 'wpphoto' ) : __( '可提额与 4K', 'wpphoto' ) )
				: '<a href="' . esc_url( $quota['developers_url'] ) . '" target="_blank" rel="noopener noreferrer">'
					. esc_html( $quota['has_key'] ? __( '管理密钥 ↗', 'wpphoto' ) : __( '免费获取 ↗', 'wpphoto' ) ) . '</a>';

			$wpsss_val = 'connected' === $wpsss['state']
				? esc_html( (string) $wpsss['driver_label'] )
				: ( 'unconfigured' === $wpsss['state']
					? ( '' !== $wpsss['settings_url'] ? '<a href="' . esc_url( $wpsss['settings_url'] ) . '">' . esc_html__( '配置存储桶', 'wpphoto' ) . '</a>' : esc_html__( '需配置存储桶', 'wpphoto' ) )
					: ( ! $hide_links ? '<a href="' . esc_url( $wpsss['install_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '了解文派智储 ↗', 'wpphoto' ) . '</a>' : esc_html__( '可同步至对象存储', 'wpphoto' ) ) );

			$wpcy_val = $wpcy_active
				? esc_html__( '已提升站内免费额度', 'wpphoto' )
				: ( ! $hide_links
					? '<a href="' . esc_url( function_exists( 'admin_url' ) ? admin_url( 'plugin-install.php?s=wp-china-yes&tab=search&type=term' ) : 'https://wpcy.com' ) . '">' . esc_html__( '安装提额', 'wpphoto' ) . '</a>'
					: esc_html__( '可提升免费额度', 'wpphoto' ) );

			Wenpai_Admin_UI::status_list(
				array(
					'items' => array(
						array(
							'label'       => __( 'API 密钥', 'wpphoto' ),
							'value_html'  => $key_val,
							'state'       => $quota['has_key'] ? 'ok' : 'mute',
							'state_label' => $quota['has_key'] ? __( '已启用', 'wpphoto' ) : __( '未配置', 'wpphoto' ),
						),
						array(
							'label'       => __( '文派智储', 'wpphoto' ),
							'value_html'  => $wpsss_val,
							'state'       => 'connected' === $wpsss['state'] ? 'ok' : ( 'unconfigured' === $wpsss['state'] ? 'warn' : 'mute' ),
							'state_label' => 'connected' === $wpsss['state'] ? __( '已协同', 'wpphoto' ) : ( 'unconfigured' === $wpsss['state'] ? __( '待配置', 'wpphoto' ) : __( '未安装', 'wpphoto' ) ),
						),
						array(
							'label'       => __( '文派叶子', 'wpphoto' ),
							'value_html'  => $wpcy_val,
							'state'       => $wpcy_active ? 'ok' : 'mute',
							'state_label' => $wpcy_active ? __( '已联动', 'wpphoto' ) : __( '未启用', 'wpphoto' ),
						),
					),
				)
			);

			echo '</div></div>';
			Wenpai_Admin_UI::card_close();
		}

		/**
		 * Render `最近入库` compact list using native `Wenpai_Admin_UI::thumb_list()`.
		 *
		 * @param array<int, array<string, mixed>> $items Up to 3 recent imported attachments.
		 * @return void
		 */
		private static function render_recent_imported_card( array $items ) {
			$list_items = array();
			foreach ( $items as $it ) {
				$dim   = ( ! empty( $it['width'] ) && ! empty( $it['height'] ) ) ? ( (int) $it['width'] . '×' . (int) $it['height'] ) : __( '本地图片', 'wpphoto' );
				$entry = array(
					'thumb_url' => (string) ( $it['thumb'] ?? '' ),
					'title'     => '' !== (string) ( $it['title'] ?? '' ) ? (string) $it['title'] : __( '已入库图片', 'wpphoto' ),
					'meta'      => $dim . ' · ' . (string) ( $it['license'] ?? 'CC BY 4.0' ),
				);
				if ( ! empty( $it['edit_url'] ) ) {
					$entry['href']    = (string) $it['edit_url'];
					$entry['actions'] = array(
						array(
							'label' => __( '查看媒体', 'wpphoto' ),
							'href'  => (string) $it['edit_url'],
						),
					);
				}
				$list_items[] = $entry;
			}

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '最近入库', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => '<a class="btn btn-ghost btn-sm" href="' . esc_url( WPPhoto_Admin::tab_url( 'gallery', array( 'view' => 'imported' ) ) ) . '">' . esc_html__( '查看全部', 'wpphoto' ) . '</a>',
				)
			);
			Wenpai_Admin_UI::thumb_list( array( 'items' => $list_items ) );
			Wenpai_Admin_UI::card_close();
		}
	}
}
