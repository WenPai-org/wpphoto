<?php
/**
 * Tab 1: Overview (`概览`, default landing screen) for WPPhoto (文派图库).
 *
 * Strictly native `wenpai-admin-ui` v0.15.0 architecture (D-55):
 * 1. `Wenpai_Admin_UI::stat_hub()`: 4 clean metrics (zero redundant desc lines) + runtime drawer
 * 2. `.wenpai-split.wenpai-split--equal`: Left `今日推荐图` (zero-blocking cache + Cron + async hydrate)
 *    | Right `服务额度` (`Wenpai_Admin_UI::quota_list()` + traceable API key & unified credits entry)
 * 3. Bottom full-width switcher (`view_tabs` + `view_panes`): `最近入库` (`thumb_list`) | `生态与连接` (`status_list`)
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

			// 1. Calm 4-metric stat_hub (strictly label + value + unit, zero redundant desc).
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
						array( 'label' => __( '已入库配图', 'wpphoto' ), 'value' => (string) count( $imported ), 'unit' => __( '张', 'wpphoto' ) ),
						array( 'label' => __( '编辑器图标', 'wpphoto' ), 'value' => (string) count( $icons_state['icons'] ), 'unit' => __( '枚', 'wpphoto' ) ),
						array( 'label' => __( '今日图库余量', 'wpphoto' ), 'value' => (int) $quota['daily_remaining'] . ' / ' . (int) $quota['daily_cap'], 'unit' => __( '张', 'wpphoto' ) ),
						$icon_id > 0
							? array( 'label' => __( '站点图标', 'wpphoto' ), 'value' => '1', 'unit' => __( '套', 'wpphoto' ) )
							: array( 'label' => __( '站点图标', 'wpphoto' ), 'empty' => true, 'empty_text' => __( '未设置', 'wpphoto' ) ),
					),
					'alert'     => $alert_cfg,
					'channels'  => array(
						array( 'label' => __( '默认导入尺寸', 'wpphoto' ), 'value' => $variant_txt ),
						array( 'label' => __( '主机 WebP 支持', 'wpphoto' ), 'value' => $webp_ok ? __( '支持', 'wpphoto' ) : __( '暂不支持', 'wpphoto' ), 'tone' => $webp_ok ? '' : 'warn' ),
						array( 'label' => __( '网页下载导入', 'wpphoto' ), 'value' => __( '不占站内额度', 'wpphoto' ) ),
						array( 'label' => __( '单包上限', 'wpphoto' ), 'value' => sprintf( /* translators: %d: max files per zip. */ __( '%d 个文件', 'wpphoto' ), WPPhoto_Package_Importer::max_files_per_import() ) ),
					),
				)
			);

			// 2. Equal-height 2:1 split: Left Daily Pick (crisp 1280px 16:9) | Right Quotas & WPSSS Spotlight.
			if ( ! $offline ) {
				echo '<div class="wenpai-split wenpai-split--equal">';
				self::render_daily_pick_card( $hide_links, $display );
				self::render_quota_card( $quota, $icon_quota, $hide_links, $display );
				echo '</div>';
			} else {
				self::render_quota_card( $quota, $icon_quota, $hide_links, $display );
			}

			// 3. Full-width zero-jump switcher: `最近入库` (thumb_list) | `本地状态` (status_list).
			self::render_bottom_switcher_card( $imported, $icon_id );

			// 4. Canonical D-58 Overview ecosystem linkage card (`Wenpai_Admin_UI::ecosystem_card`).
			self::render_ecosystem_card( $wpsss, $wpcy_active, $hide_links, $display );

			echo '</div>';
		}

		/**
		 * Render left split card: `今日推荐图` strictly from local cache (zero blocking HTTP on render).
		 *
		 * @param bool $hide_links Whether white-label hides official links.
		 * @return void
		 */
		private static function render_daily_pick_card( $hide_links, array $display = array() ) {
			$cached = WPPhoto_Motu_Client::get_cached_daily_pick();
			$today  = is_array( $cached ) && isset( $cached['today'] ) && is_array( $cached['today'] ) ? $cached['today'] : $cached;
			$asset  = is_array( $today ) && isset( $today['asset'] ) && is_array( $today['asset'] ) ? $today['asset'] : array();
			$slug   = ! empty( $asset['slug'] ) ? (string) $asset['slug'] : ( is_array( $today ) && ! empty( $today['assetSlug'] ) ? (string) $today['assetSlug'] : '' );
			$title  = ! empty( $asset['titleZh'] ) ? (string) $asset['titleZh'] : ( ! empty( $asset['title'] ) ? (string) $asset['title'] : '' );
			$thumb  = '';
			if ( ! empty( $asset['previewUrl'] ) ) {
				$thumb = (string) $asset['previewUrl'];
			} elseif ( ! empty( $asset['thumbUrl'] ) ) {
				$thumb = (string) $asset['thumbUrl'];
			} elseif ( ! empty( $asset['url'] ) ) {
				$thumb = (string) $asset['url'];
			}
			$w    = ! empty( $asset['width'] ) ? (int) $asset['width'] : 0;
			$h    = ! empty( $asset['height'] ) ? (int) $asset['height'] : 0;
			$lic  = isset( $asset['license'] ) && is_array( $asset['license'] )
				? (string) ( $asset['license']['shortLabel'] ?? $asset['license']['spdxId'] ?? '' )
				: '';
			$date = is_array( $today ) && ! empty( $today['pickDate'] ) ? (string) $today['pickDate'] : '';
			$meta = implode( ' · ', array_filter( array( ( $w > 0 && $h > 0 ) ? $w . '×' . $h : '', $lic ) ) );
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

			echo '<div class="wpphoto-picker-daily" id="wpphoto-daily-body">';
			if ( $warm ) {
				echo '<div class="wpphoto-picker-daily__media"><img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" decoding="async"></div>';
				echo '<div class="wpphoto-picker-daily__info">';
				echo '<h3 class="wpphoto-picker-daily__title">' . esc_html( $title ) . '</h3>';
				if ( '' !== $date ) {
					echo '<span class="wpphoto-picker-grid__meta">' . esc_html( $date ) . '</span>';
				}
				echo '</div>';
			} else {
				echo '<p class="description">' . esc_html__( '正在按需加载今日精选推荐图，不影响站点访问速度。', 'wpphoto' ) . '</p>';
			}
			echo '</div>';

			$foot_actions = '';
			if ( $warm ) {
				$web_url       = WPPhoto_WPCY_Bridge::outbound_url( WPPhoto_Motu_Client::base_url() . '/photo/' . rawurlencode( $slug ) . '?from=wpphoto', 'daily_pick', $display );
				$foot_actions .= '<button type="button" class="btn btn-primary btn-sm" data-wpphoto-daily-import="' . esc_attr( $slug ) . '">' . esc_html__( '导入图库', 'wpphoto' ) . '</button>';
				if ( ! $hide_links && '' !== $web_url ) {
					$foot_actions .= Wenpai_Admin_UI::button_html( array( 'label' => __( '查看原图', 'wpphoto' ), 'href' => $web_url, 'target' => '_blank', 'external' => true, 'variant' => 'ghost', 'size' => 'sm' ) );
				}
			}
			Wenpai_Admin_UI::card_foot(
				array(
					'start'        => true,
					'meta_html'    => '<span class="meta" id="wpphoto-daily-foot-meta">' . esc_html( $warm && '' !== $meta ? $meta : __( '按需缓存，不阻塞站点', 'wpphoto' ) ) . '</span>',
					'actions_html' => '<span class="wenpai-row" id="wpphoto-daily-foot-acts">' . $foot_actions . '</span>',
				)
			);

			Wenpai_Admin_UI::card_close();
		}

		/**
		 * Render right split card: `服务额度` using native `quota_list()` + WPSSS & ZIP `mini_queue()`.
		 *
		 * @param array<string, mixed> $quota      Photo quota snapshot.
		 * @param array<string, mixed> $icon_quota Icon quota snapshot.
		 * @param array<string, mixed> $wpsss      WPSSS status snapshot.
		 * @param bool                 $hide_links Whether white-label hides official links.
		 * @return void
		 */
		private static function render_quota_card( array $quota, array $icon_quota, $hide_links, array $display = array() ) {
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
					'title'             => __( '服务额度', 'wpphoto' ),
					'tile'              => false,
					'class'             => 'wenpai-card--equal',
					'head_actions_html' => $key_action_html,
				)
			);

			echo '<div class="wenpai-stack">';

			self::render_inline_key_panel( $quota, $hide_links, $display );

			$quota_items = array(
				array(
					'name'         => __( '图库高清直导', 'wpphoto' ),
					'usage'        => sprintf( /* translators: 1: remaining, 2: cap. */ __( '剩余 %1$d / %2$d 张', 'wpphoto' ), (int) $quota['daily_remaining'], $photo_cap ),
					'percent'      => $photo_pct,
					'note'         => $quota['has_key'] ? __( '已支持 4K 原图与更高每日额度', 'wpphoto' ) : __( '填免费密钥提额并开启 4K 原图', 'wpphoto' ),
					'action_label' => __( '去选图', 'wpphoto' ),
					'action_url'   => WPPhoto_Admin::tab_url( 'gallery' ),
				),
				array(
					'name'         => __( '开源图标直装', 'wpphoto' ),
					'usage'        => sprintf( /* translators: 1: remaining, 2: cap. */ __( '剩余 %1$d / %2$d 枚', 'wpphoto' ), (int) $icon_quota['daily_remaining'], $icon_cap ),
					'percent'      => $icon_pct,
					'note'         => __( '本地与网页下载拖入不占额度', 'wpphoto' ),
					'action_label' => __( '去选图标', 'wpphoto' ),
					'action_url'   => WPPhoto_Admin::tab_url( 'favicon' ),
				),
				array(
					'name'         => __( '接口密钥', 'wpphoto' ),
					'usage'        => $quota['has_key'] ? __( '已配置', 'wpphoto' ) : __( '未配置', 'wpphoto' ),
					'percent'      => null,
					'note'         => __( '免费密钥可提额并开启 4K 原图', 'wpphoto' ),
					'action_label' => ! $hide_links ? __( '获取密钥', 'wpphoto' ) : '',
					'action_url'   => ! $hide_links ? WPPhoto_WPCY_Bridge::outbound_url( (string) $quota['developers_url'], 'quota_key', $display ) : '',
				),
			);

			Wenpai_Admin_UI::quota_list( array( 'auto_sort' => false, 'class' => 'wpphoto-picker-quota', 'items' => $quota_items ) );

			$queue_items = array();

			$pre_opts   = WPPhoto_Admin::get_all_options();
			$pre_labels = array_values(
				array_filter(
					array(
						! empty( $pre_opts['preupload_webp'] ) ? __( '转 WebP', 'wpphoto' ) : '',
						! empty( $pre_opts['preupload_strip_exif'] ) ? __( '清位置信息', 'wpphoto' ) : '',
						! empty( $pre_opts['preupload_watermark'] ) ? __( '防盗水印', 'wpphoto' ) : '',
					)
				)
			);
			$pre_sub    = ! empty( $pre_labels )
				? sprintf( /* translators: %s: active rules. */ __( '已开启 %s', 'wpphoto' ), implode( ' · ', $pre_labels ) )
				: __( '未开启上传前压缩与清理', 'wpphoto' );

			$queue_items[] = array( 'title' => __( '导入工具压缩包', 'wpphoto' ), 'sub' => __( '图标包、压缩与 SVG 导出包', 'wpphoto' ), 'cta' => __( '去导入', 'wpphoto' ), 'href' => WPPhoto_Admin::tab_url( 'toolbox' ) );
			$queue_items[] = array( 'title' => __( '上传预处理规则', 'wpphoto' ), 'sub' => $pre_sub, 'cta' => __( '去调整', 'wpphoto' ), 'href' => WPPhoto_Admin::tab_url( 'settings', array( 'mode' => 'advanced', 'section' => 'preupload' ) ) );

			Wenpai_Admin_UI::mini_queue( array( 'items' => $queue_items ) );

			echo '</div>';
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => __( '网页下载导入不占额度', 'wpphoto' ),
					'actions' => array(
						array( 'label' => __( '调整设置', 'wpphoto' ), 'href' => WPPhoto_Admin::tab_url( 'settings' ), 'variant' => 'ghost', 'size' => 'sm' ),
					),
				)
			);
			Wenpai_Admin_UI::card_close();
		}

		/**
		 * Render bottom full-width zero-jump switcher (`最近入库` | `生态与连接`, WPCY Overview pattern).
		 *
		 * @param array<int, array<string, mixed>> $imported    Local imported photos.
		 * @param array<string, mixed>             $quota       Photo quota snapshot.
		 * @param array<string, mixed>             $wpsss       WPSSS status snapshot.
		 * @param bool                             $wpcy_active Whether WPCY is active.
		 * @param int                              $icon_id     WordPress site_icon attachment ID.
		 * @param bool                             $hide_links  Whether white-label hides official links.
		 * @return void
		 */
		private static function render_bottom_switcher_card( array $imported, $icon_id ) {
			$has_imported  = ! empty( $imported );
			$recent_count  = count( $imported );
			$recent_meta   = $recent_count > 0
				? sprintf( /* translators: %d: imported count. */ __( '共 %d 张已入库配图', 'wpphoto' ), $recent_count )
				: __( '导入后的配图将自动保存在本站媒体库', 'wpphoto' );
			$recent_href   = WPPhoto_Admin::tab_url( 'gallery', array( 'view' => 'imported' ) );
			$local_meta    = __( '本地图标与预处理规则均可在后台按需调整', 'wpphoto' );
			$local_href    = WPPhoto_Admin::tab_url( 'settings' );
			$tabs_html     = Wenpai_Admin_UI::view_tabs_html(
				array(
					'group'      => 'wpphoto-overview-bottom',
					'aria_label' => __( '最近入库与本地状态切换', 'wpphoto' ),
					'items'      => array(
						array( 'id' => 'recent', 'label' => __( '最近入库', 'wpphoto' ), 'active' => $has_imported, 'card_title' => __( '最近入库', 'wpphoto' ), 'foot_meta' => $recent_meta, 'foot_label' => __( '查看全部', 'wpphoto' ), 'foot_href' => $recent_href ),
						array( 'id' => 'local', 'label' => __( '本地状态', 'wpphoto' ), 'active' => ! $has_imported, 'card_title' => __( '本地状态', 'wpphoto' ), 'foot_meta' => $local_meta, 'foot_label' => __( '调整设置', 'wpphoto' ), 'foot_href' => $local_href ),
					),
				)
			);

			$recent_items = array();
			foreach ( array_slice( $imported, 0, 5 ) as $it ) {
				$dim   = ( ! empty( $it['width'] ) && ! empty( $it['height'] ) ) ? ( (int) $it['width'] . '×' . (int) $it['height'] ) : __( '本地图片', 'wpphoto' );
				$entry = array(
					'thumb_url' => (string) ( $it['thumb'] ?? '' ),
					'title'     => '' !== (string) ( $it['title'] ?? '' ) ? (string) $it['title'] : __( '已入库图片', 'wpphoto' ),
					'meta'      => $dim . ' · ' . (string) ( $it['license'] ?? 'CC BY 4.0' ),
				);
				if ( ! empty( $it['edit_url'] ) ) {
					$entry['href']    = (string) $it['edit_url'];
					$entry['actions'] = array(
						array( 'label' => __( '查看媒体', 'wpphoto' ), 'href' => (string) $it['edit_url'] ),
					);
				}
				$recent_items[] = $entry;
			}

			$recent_html = Wenpai_Admin_UI::thumb_list_html(
				array(
					'items' => $recent_items,
					'empty' => array(
						'icon'   => 'image',
						'text'   => __( '本站还没有从图库导入过图片', 'wpphoto' ),
						'action' => array(
							'label'   => __( '浏览图库', 'wpphoto' ),
							'href'    => WPPhoto_Admin::tab_url( 'gallery' ),
							'variant' => 'primary',
						),
					),
				)
			);

			$pre_opts   = WPPhoto_Admin::get_all_options();
			$svg_on     = ! array_key_exists( 'svg_upload_enabled', $pre_opts ) || ! empty( $pre_opts['svg_upload_enabled'] );
			$ghost_btn  = static function ( $label, $href ) {
				return Wenpai_Admin_UI::button_html( array( 'label' => $label, 'href' => $href, 'variant' => 'ghost', 'size' => 'sm' ) );
			};
			$local_html = Wenpai_Admin_UI::status_list_html(
				array(
					'items' => array(
						array(
							'label'       => __( '站点图标', 'wpphoto' ),
							'value'       => '',
							'state'       => $icon_id > 0 ? 'ok' : '',
							'state_label' => $icon_id > 0 ? __( '已设置', 'wpphoto' ) : __( '未设置', 'wpphoto' ),
							'desc'        => $icon_id > 0 ? __( '已绑定当前网站图标与移动端主题色', 'wpphoto' ) : __( '支持导入墨图站点图标压缩包自动生效', 'wpphoto' ),
							'action_html' => $ghost_btn( $icon_id > 0 ? __( '调整显示', 'wpphoto' ) : __( '打开设置', 'wpphoto' ), WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'favicon' ) ) ),
						),
						array(
							'label'       => __( '矢量安全上传', 'wpphoto' ),
							'value'       => '',
							'state'       => $svg_on ? 'ok' : '',
							'state_label' => $svg_on ? __( '已开启', 'wpphoto' ) : __( '未开启', 'wpphoto' ),
							'desc'        => __( '上传 SVG 时自动清理危险脚本与事件属性', 'wpphoto' ),
							'action_html' => $ghost_btn( __( '调整设置', 'wpphoto' ), WPPhoto_Admin::tab_url( 'settings', array( 'mode' => 'advanced', 'section' => 'security' ) ) ),
						),
					),
				)
			);

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => $has_imported ? __( '最近入库', 'wpphoto' ) : __( '本地状态', 'wpphoto' ),
					'tile'              => false,
					'head_control_html' => $tabs_html,
				)
			);
			Wenpai_Admin_UI::view_panes(
				array(
					'group' => 'wpphoto-overview-bottom',
					'class' => 'wpphoto-picker-switcher',
					'panes' => array(
						array( 'id' => 'recent', 'active' => $has_imported, 'html' => $recent_html ),
						array( 'id' => 'local', 'active' => ! $has_imported, 'html' => $local_html ),
					),
				)
			);
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => $has_imported ? $recent_meta : $local_meta,
					'actions' => array( array( 'label' => $has_imported ? __( '查看全部', 'wpphoto' ) : __( '调整设置', 'wpphoto' ), 'href' => $has_imported ? $recent_href : $local_href, 'variant' => 'ghost', 'size' => 'sm' ) ),
				)
			);
			Wenpai_Admin_UI::card_close();
		}

		/** Render canonical Overview ecosystem linkage card (D-58). */
		private static function render_ecosystem_card( array $wpsss, $wpcy_active, $hide_links, array $display ) {
			if ( ! method_exists( 'Wenpai_Admin_UI', 'ecosystem_card' ) ) { return; }
			$wm  = class_exists( 'WPPhoto_Mind_Bridge', false ) ? WPPhoto_Mind_Bridge::status_snapshot() : array( 'state' => 'missing', 'ready' => false, 'settings_url' => '', 'label' => '' );
			$wmr = 'ready' === (string) $wm['state'];
			$ssr = 'connected' === (string) $wpsss['state'];
			$items = array(
				array( 'requires_plugin' => 'wp-china-yes', 'active' => (bool) $wpcy_active, 'feature_title' => __( '文派叶子', 'wpphoto' ), 'feature_desc' => __( '安装文派叶子可提升站内图库与图标免费额度，并解锁站内图片体检。', 'wpphoto' ), 'active_desc' => __( '已提升站内图库与开源图标每日免费额度，并接入全站诊断。', 'wpphoto' ), 'active_status_label' => __( '已联动', 'wpphoto' ), 'manage_label' => __( '查看设置', 'wpphoto' ) ),
				array( 'requires_plugin' => 'wpmind', 'active' => 'missing' !== (string) $wm['state'], 'requires_ready' => $wmr, 'feature_title' => __( '文派心思', 'wpphoto' ), 'feature_desc' => __( '启用文派心思后按站点风格智能推荐配图并同步结构化数据。', 'wpphoto' ), 'active_desc' => $wmr ? __( '已就绪，可按站点风格智能推荐配图。', 'wpphoto' ) : __( '已安装文派心思，完成模型配置后即可使用智能荐图。', 'wpphoto' ), 'active_status_label' => $wmr ? __( '已联动', 'wpphoto' ) : __( '待配置', 'wpphoto' ), 'active_status_state' => $wmr ? 'ok' : 'warn', 'manage_url' => $wmr ? WPPhoto_Admin::tab_url( 'gallery', array( 'view' => 'recommended' ) ) : (string) $wm['settings_url'], 'manage_label' => $wmr ? __( '智能荐图', 'wpphoto' ) : __( '打开设置', 'wpphoto' ) ),
				array( 'requires_plugin' => 'wpsss', 'active' => ! empty( $wpsss['active'] ), 'requires_ready' => $ssr, 'feature_title' => __( '文派智储', 'wpphoto' ), 'feature_desc' => __( '搭配免费开源的文派智储可自动将入库图片同步至对象存储。', 'wpphoto' ), 'active_desc' => $ssr ? (string) $wpsss['label'] : __( '完成存储桶配置后，新入库图片自动同步至对象存储。', 'wpphoto' ), 'active_status_label' => $ssr ? __( '已协同', 'wpphoto' ) : __( '待配置', 'wpphoto' ), 'active_status_state' => $ssr ? 'ok' : 'warn', 'manage_url' => (string) $wpsss['settings_url'], 'manage_label' => $ssr ? __( '查看配置', 'wpphoto' ) : __( '配置存储', 'wpphoto' ) ),
			);
			Wenpai_Admin_UI::ecosystem_card( $items, array( 'caller_slug' => 'wpphoto', 'whitelabel' => $hide_links || ! empty( $display['whitelabel'] ) ) );
		}

		/**
		 * Shared inline API key & unified credits explanation panel (used on Overview, Gallery, and Icons).
		 *
		 * @param array<string, mixed> $quota      Photo quota snapshot.
		 * @param bool                 $hide_links Whether white-label hides official links.
		 * @param array<string, mixed> $display    Optional pre-resolved display metadata.
		 * @return void
		 */
		public static function render_inline_key_panel( array $quota, $hide_links, array $display = array() ) {
			$dev_url = ! $hide_links ? WPPhoto_WPCY_Bridge::outbound_url( (string) ( $quota['developers_url'] ?? '' ), 'inline_key', $display ) : '';
			echo '<div class="wpphoto-picker-keybar" id="wpphoto-inline-key-box" hidden>';
			echo '<div class="wenpai-stack wenpai-stack--xs">';
			echo '<p class="description">' . esc_html__( '填写免费 API 密钥可提升每日高清导入额度，并开启 4K 原图直导；网页下载导入不受影响。', 'wpphoto' );
			if ( ! $hide_links && '' !== $dev_url ) {
				echo ' <a href="' . esc_url( $dev_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '免费获取密钥', 'wpphoto' ) . ' <span aria-hidden="true">↗</span><span class="screen-reader-text">' . esc_html__( '（在新标签页打开）', 'wpphoto' ) . '</span></a>';
			}
			echo '</p>';
			echo '<div class="wenpai-row">';
			if ( method_exists( 'Wenpai_Admin_UI', 'secret_input_html' ) ) {
				echo Wenpai_Admin_UI::secret_input_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by kit helper.
					array(
						'id'          => 'wpphoto-inline-key-input',
						'saved'       => ! empty( $quota['has_key'] ),
						'placeholder' => 'mp_live_…',
						'attrs'       => array( 'aria-label' => __( '墨图接口 API 密钥', 'wpphoto' ) ),
					)
				);
			} else {
				echo '<input type="password" class="regular-text" id="wpphoto-inline-key-input" value="" autocomplete="new-password" data-wenpai-secret="1" placeholder="mp_live_…" aria-label="' . esc_attr__( '墨图接口 API 密钥', 'wpphoto' ) . '">';
			}
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '保存校验', 'wpphoto' ),
					'variant' => 'primary',
					'type'    => 'button',
					'size'    => 'sm',
					'attrs'   => array( 'id' => 'wpphoto-inline-key-save' ),
				)
			);
			echo '<span class="description" id="wpphoto-inline-key-status" aria-live="polite"></span>';
			echo '</div></div></div>';
		}
	}
}
