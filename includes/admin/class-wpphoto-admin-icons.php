<?php
/**
 * Tab 3 (`图标`) renderer for WPPhoto (文派图库).
 *
 * Symmetric 3-view subnav backed by live Motuicons v1 API (`api.motucloud.com/api/v1/{sets,search}`):
 * - `发现图标` (default): live search + style filter (`全部`/`线框`/`面性`/`双色`) + dynamic set selector
 *   populated from `/api/v1/sets` + inline SVG grid with 1-click toggle into WordPress 7.2 Core Icons API
 * - `本站已启用`: manage/remove active icons + unrestricted local SVG / web ZIP drag-and-drop import
 * - `站点图标`: simplified MotuCloud Favicon ZIP importer & browser-tab preview (`WPPhoto_Admin_Favicon`)
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin_Icons', false ) ) {

	/**
	 * Renders Tab 3 (`图标`) and its `发现图标` / `本站已启用` / `站点图标` subviews.
	 */
	class WPPhoto_Admin_Icons {

		/**
		 * Render Tab 3 (`图标`).
		 *
		 * @return void
		 */
		public static function render() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only subnav switch.
			$raw_view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'discover';
			$has_att_arg = isset( $_GET['attachment_id'] ) && absint( $_GET['attachment_id'] ) > 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'library' === $raw_view ) {
				$raw_view = 'discover';
			}
			$view       = $has_att_arg ? 'favicon' : ( in_array( $raw_view, array( 'discover', 'installed', 'favicon' ), true ) ? $raw_view : 'discover' );
			$state      = WPPhoto_Icons_Registry::get_state();
			$icon_count = count( $state['icons'] );

			Wenpai_Admin_Shell::page_head( __( '图标', 'wpphoto' ) );

			Wenpai_Admin_UI::subnav(
				array(
					'current' => $view,
					'label'   => __( '图标功能切换', 'wpphoto' ),
					'items'   => array(
						array(
							'id'    => 'discover',
							'label' => __( '发现图标', 'wpphoto' ),
							'url'   => WPPhoto_Admin::tab_url( 'favicon' ),
						),
						array(
							'id'    => 'installed',
							'label' => __( '本站已启用', 'wpphoto' ),
							'badge' => $icon_count > 0 ? (string) $icon_count : '',
							'url'   => WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'installed' ) ),
						),
						array(
							'id'    => 'favicon',
							'label' => __( '站点图标', 'wpphoto' ),
							'url'   => WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'favicon' ) ),
						),
					),
				)
			);

			if ( 'favicon' === $view ) {
				WPPhoto_Admin_Favicon::render_studio();
				return;
			}

			if ( 'installed' === $view ) {
				self::render_installed_view( $state );
				return;
			}

			self::render_discover_view();
		}

		/**
		 * Render `发现图标` subview: live Motuicons API search + style filter + dynamic set dropdown.
		 *
		 * @return void
		 */
		private static function render_discover_view() {
			$core_ok    = WPPhoto_Icons_Registry::core_api_available();
			$display    = WPPhoto_WPCY_Bridge::display_meta();
			$hide_links = ! empty( $display['hide_links'] );
			$offline    = WPPhoto_Motu_Client::is_offline_mode();
			$quota      = WPPhoto_Motu_Client::get_quota_snapshot();
			$icon_quota = WPPhoto_Quota::get_icon_snapshot();

			echo '<div class="wenpai-stack" data-wpphoto-icons-library>';

			if ( ! $core_ok ) {
				Wenpai_Admin_UI::notice(
					array(
						'level'  => 'warn',
						'native' => true,
						'text'   => __( '当前 WordPress 版本未内置图标区块，加入的图标可通过 [wpphoto_icon] 短代码调用；升级至 7.1 及以上后自动直连编辑器图标库。', 'wpphoto' ),
					)
				);
			}

			if ( $offline ) {
				Wenpai_Admin_UI::card_open( array( 'title' => __( '在线图标检索已暂停', 'wpphoto' ), 'tile' => false ) );
				Wenpai_Admin_UI::empty_state(
					array(
						'icon'   => 'cloud',
						'text'   => __( '当前站点处于离线模式，已暂停在线图标检索', 'wpphoto' ),
						'meta'   => __( '可在「本站已启用」页直接拖入本地 SVG 或 ZIP 图标包加入编辑器图标库。', 'wpphoto' ),
						'action' => array(
							'label'   => __( '导入本地图标', 'wpphoto' ),
							'href'    => WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'installed' ) ),
							'variant' => 'primary',
						),
					)
				);
				Wenpai_Admin_UI::card_close();
				echo '</div>';
				return;
			}

			$quota_text = sprintf(
				/* translators: 1: remaining count, 2: daily cap. */
				__( '今日剩余 %1$d / %2$d 枚', 'wpphoto' ),
				(int) $icon_quota['daily_remaining'],
				(int) $icon_quota['daily_cap']
			);

			$head_html  = '<span class="wenpai-row">';
			$head_html .= '<a class="btn btn-ghost btn-sm" href="#wpphoto-inline-key-box" id="wpphoto-toggle-key-box"><span id="wpphoto-icon-quota-inline">' . esc_html( $quota_text ) . '</span></a>';
			$icons_web = ! $hide_links ? WPPhoto_WPCY_Bridge::outbound_url( WPPhoto_Icons_Registry::MOTU_ICONS_WEB_URL, 'icons_head', $display ) : '';
			if ( ! $hide_links && '' !== $icons_web ) {
				$head_html .= Wenpai_Admin_UI::button_html( array( 'label' => __( '墨图爱可', 'wpphoto' ), 'href' => $icons_web, 'target' => '_blank', 'external' => true, 'variant' => 'ghost', 'size' => 'sm' ) );
			}
			$head_html .= '</span>';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '搜索开源图标', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => $head_html,
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm">';
			WPPhoto_Admin_Overview::render_inline_key_panel( $quota, $hide_links, $display );
			echo '<div class="wenpai-row">';
			echo '<input type="search" class="regular-text" id="wpphoto-lib-search-q" placeholder="' . esc_attr__( '搜索中英文图标，如 首页 / 相机 / cloud / arrow', 'wpphoto' ) . '" aria-label="' . esc_attr__( '搜索在线矢量图标', 'wpphoto' ) . '">';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_icon_style',
					'value' => 'all',
					'items' => array(
						'all'     => __( '全部', 'wpphoto' ),
						'outline' => __( '线框', 'wpphoto' ),
						'solid'   => __( '面性', 'wpphoto' ),
						'duotone' => __( '双色', 'wpphoto' ),
					),
				)
			);
			echo '<select id="wpphoto-lib-set-select" class="wpphoto-picker-select" aria-label="' . esc_attr__( '筛选开源图标集', 'wpphoto' ) . '">';
			echo '<option value="">' . esc_html__( '全部图标集', 'wpphoto' ) . '</option>';
			echo '</select>';
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '搜索', 'wpphoto' ),
					'variant' => 'primary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-lib-search-btn' ),
				)
			);
			echo '</div>';
			echo '<p class="description" id="wpphoto-lib-search-status" aria-live="polite">' . esc_html__( '直连墨图爱可开源矢量库，支持按关键词、风格与图标集检索；网页下载 SVG 拖入「本站已启用」不占站内额度。', 'wpphoto' ) . '</p>';
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open(
				array(
					'class' => 'wpphoto-picker-iconwall',
					'attrs' => array(
						'id'        => 'wpphoto-lib-search-results',
						'aria-live' => 'polite',
					),
				)
			);
			echo '<div class="wpphoto-picker-iconwall__empty">' . esc_html__( '正在加载开源矢量图标', 'wpphoto' ) . '</div>';
			Wenpai_Admin_UI::card_close();

			echo '</div>';
		}

		/**
		 * Render `本站已启用` subview: manage active WP 7.2 icons + unrestricted local SVG/ZIP uploader.
		 *
		 * @param array{packs:string[],icons:array<string,array<string,mixed>>} $state Current library state.
		 * @return void
		 */
		private static function render_installed_view( array $state ) {
			$count   = count( $state['icons'] );
			$max_pkg = WPPhoto_Package_Importer::max_files_per_import();

			echo '<div class="wenpai-stack" data-wpphoto-icons-library data-wpphoto-icons-view="installed">';

			Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '导入本地 SVG 或墨图图标包', 'wpphoto' ),
					'tip'   => __( '拖入从墨图爱可或 SVG 工具导出的 ZIP 压缩包，或多个本地 SVG 文件，系统将自动净化并注册到编辑器「墨图图标」分类中。', 'wpphoto' ),
					'tile'  => false,
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm">';
			echo '<label class="wpphoto-batch-dropzone" id="wpphoto-icons-dropzone" for="wpphoto-icons-upload">';
			echo '<span class="wpphoto-batch-dropzone__icon">' . Wenpai_Admin_Icons::svg( 'upload' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span class="wpphoto-batch-dropzone__title">' . esc_html__( '拖拽 SVG 文件或墨图图标 ZIP 包到此处，或点击选择', 'wpphoto' ) . '</span>';
			echo '<span class="wpphoto-batch-dropzone__sub">' . esc_html(
				sprintf(
					/* translators: %d: max files per upload. */
					__( '从网页下载导入不占站内 API 额度，自动安全净化并加入编辑器图标库（单包最多 %d 个文件）。', 'wpphoto' ),
					$max_pkg
				)
			) . '</span>';
			echo '<input type="file" id="wpphoto-icons-upload" hidden multiple accept=".zip,.svg,image/svg+xml,application/zip">';
			echo '</label>';
			echo '<p class="description" id="wpphoto-icons-upload-status" aria-live="polite"></p>';
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '本站已启用图标', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html(
						array(
							'text'  => sprintf(
								/* translators: %d: current enabled icon count. */
								__( '%d 枚', 'wpphoto' ),
								$count
							),
							'state' => $count > 0 ? 'ok' : 'mute',
							'attrs' => array( 'id' => 'wpphoto-lib-count-pill', 'data-max' => (string) WPPhoto_Icons_Registry::MAX_ICONS_SITE ),
						)
					),
				)
			);
			echo '<div id="wpphoto-lib-installed-wrap">';
			if ( empty( $state['icons'] ) ) {
				Wenpai_Admin_UI::empty_state(
					array(
						'icon'   => 'sparkle',
						'text'   => __( '尚未加入任何图标，可在「发现图标」点选启用或拖入本地 SVG 图标包', 'wpphoto' ),
						'action' => array(
							'label'   => __( '去发现图标', 'wpphoto' ),
							'href'    => WPPhoto_Admin::tab_url( 'favicon' ),
							'variant' => 'primary',
						),
					)
				);
			} else {
				echo '<div class="wpphoto-picker-iconwall" id="wpphoto-lib-installed-grid">';
				foreach ( $state['icons'] as $fqn => $entry ) {
					$svg   = WPPhoto_Icons_Registry::get_icon_svg( (string) $fqn, array( 'size' => 24 ) );
					$label = ! empty( $entry['label'] ) ? (string) $entry['label'] : (string) $fqn;
					$set   = ! empty( $entry['set_label'] )
						? (string) $entry['set_label']
						: WPPhoto_Icons_Packs::short_set_label( (string) ( $entry['set'] ?? '' ) );
					echo '<button type="button" class="wpphoto-picker-iconcell is-selected" data-wpphoto-installed-item="' . esc_attr( (string) $fqn ) . '" data-wpphoto-remove-icon="' . esc_attr( (string) $fqn ) . '" title="' . esc_attr( $label . ' · ' . $set ) . '">';
					echo '<span class="wpphoto-picker-iconcell__act">' . esc_html__( '移除', 'wpphoto' ) . '</span>';
					echo '<span class="wpphoto-picker-grid__svg">' . $svg . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized local SVG.
					echo '<span class="wpphoto-picker-iconcell__name">' . esc_html( $label ) . '</span>';
					echo '<span class="wpphoto-picker-grid__lic">' . esc_html( $set ) . '</span>';
					echo '</button>';
				}
				echo '</div>';
			}
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			echo '</div>';
		}
	}
}
