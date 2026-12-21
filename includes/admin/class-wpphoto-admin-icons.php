<?php
/**
 * Tab 2 (`图标`) renderer for WPPhoto (文派图库).
 *
 * Symmetric 3-view subnav aligned with Tab 1 (`图库`):
 * - `发现图标` (default): unified search bar + set filter (`精选` / `Lucide` / `Remix` / `Tabler` / `Phosphor`)
 *   + live SVG grid with 1-click toggle into WordPress 7.2 Core Icons API (`core/icon`)
 * - `本站已启用`: manage/remove active icons + drag-and-drop SVG / Motuicons ZIP import into WP 7.2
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
	 * Renders Tab 2 (`图标`) and its `发现图标` / `本站已启用` / `站点图标` subviews.
	 */
	class WPPhoto_Admin_Icons {

		/**
		 * Render Tab 2 (`图标`).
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

			self::render_discover_view( $state );
		}

		/**
		 * Render `发现图标` subview: search + set filter + immediate live SVG icon grid.
		 *
		 * @param array{packs:string[],icons:array<string,array<string,mixed>>} $state Current library state.
		 * @return void
		 */
		private static function render_discover_view( array $state ) {
			$core_ok = WPPhoto_Icons_Registry::core_api_available();
			$limits  = WPPhoto_Icons_Registry::get_limits();
			$display = WPPhoto_WPCY_Bridge::display_meta();
			$offline = WPPhoto_Motu_Client::is_offline_mode();

			echo '<div class="wenpai-stack" data-wpphoto-icons-library>';

			if ( $core_ok ) {
				$notice_html = sprintf(
					/* translators: 1: enabled icon count, 2: max icons limit. */
					esc_html__( '已接入 WordPress 编辑器「图标」区块，点击任意图标即可加入本地图标库（当前 %1$d / %2$d 枚）。', 'wpphoto' ),
					count( $state['icons'] ),
					$limits['max_icons']
				);
				if ( empty( $display['hide_links'] ) && ! $offline ) {
					$notice_html .= ' <a href="' . esc_url( WPPhoto_Icons_Registry::MOTU_ICONS_WEB_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '前往墨图爱可浏览 28 万枚开源图标 ↗', 'wpphoto' ) . '</a>';
				}
				Wenpai_Admin_UI::notice(
					array(
						'level'     => 'info',
						'native'    => true,
						'text_html' => $notice_html,
					)
				);
			} else {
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
							'label'   => __( '前往导入本地图标', 'wpphoto' ),
							'href'    => WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'installed' ) ),
							'variant' => 'primary',
						),
					)
				);
				Wenpai_Admin_UI::card_close();
				echo '</div>';
				return;
			}

			$pack_btn_html = '<span class="wenpai-row">'
				. Wenpai_Admin_UI::pill_html( array( 'text' => __( '仅可商用', 'wpphoto' ), 'state' => 'ok' ) )
				. Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '整套加入', 'wpphoto' ),
						'variant' => 'ghost',
						'type'    => 'button',
						'size'    => 'sm',
						'attrs'   => array( 'id' => 'wpphoto-lib-pack-btn', 'hidden' => 'hidden' ),
					)
				)
				. '</span>';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '搜索开源商用图标', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => $pack_btn_html,
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm">';
			echo '<div class="wenpai-row">';
			echo '<input type="search" class="regular-text" id="wpphoto-lib-search-q" placeholder="' . esc_attr__( '输入中英文关键词，如 首页 / 相机 / rocket / shield', 'wpphoto' ) . '" aria-label="' . esc_attr__( '搜索在线矢量图标', 'wpphoto' ) . '">';
			Wenpai_Admin_UI::seg_radio(
				array(
					'name'  => 'wpphoto_icon_set',
					'value' => 'all',
					'items' => array(
						'all'    => __( '精选', 'wpphoto' ),
						'lucide' => 'Lucide',
						'ri'     => 'Remix',
						'tabler' => 'Tabler',
						'ph'     => 'Phosphor',
					),
				)
			);
			echo Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '搜索图标', 'wpphoto' ),
					'variant' => 'primary',
					'type'    => 'button',
					'attrs'   => array( 'id' => 'wpphoto-lib-search-btn' ),
				)
			);
			echo '</div>';
			echo '<p class="description" id="wpphoto-lib-search-status" aria-live="polite">' . esc_html__( '支持按需检索并单枚加入编辑器图标库，选中单个图标集可一键整套加入。', 'wpphoto' ) . '</p>';
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			echo '<div class="wpphoto-picker-grid" id="wpphoto-lib-search-results" aria-live="polite">';
			echo '<div class="wpphoto-picker-grid__item"><span>' . esc_html__( '正在加载精选图标', 'wpphoto' ) . '</span></div>';
			echo '</div>';

			echo '</div>';
		}

		/**
		 * Render `本站已启用` subview: manage active WP 7.2 icons + local SVG/ZIP uploader.
		 *
		 * @param array{packs:string[],icons:array<string,array<string,mixed>>} $state Current library state.
		 * @return void
		 */
		private static function render_installed_view( array $state ) {
			$count   = count( $state['icons'] );
			$limits  = WPPhoto_Icons_Registry::get_limits();
			$max_pkg = WPPhoto_Package_Importer::max_files_per_import();

			echo '<div class="wenpai-stack" data-wpphoto-icons-library data-wpphoto-icons-view="installed">';

			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '导入本地 SVG 或墨图图标包', 'wpphoto' ),
					'tip'               => __( '拖入从墨图爱可或 SVG 工具导出的 ZIP 压缩包，或多个本地 SVG 文件，系统将自动净化并注册到编辑器「墨图图标」分类中。', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html( array( 'text' => __( '自动识别', 'wpphoto' ), 'state' => 'ok' ) ),
				)
			);
			echo '<div class="wenpai-stack wenpai-stack--sm">';
			echo '<label class="wpphoto-batch-dropzone" id="wpphoto-icons-dropzone" for="wpphoto-icons-upload">';
			echo '<span class="wpphoto-batch-dropzone__icon">' . Wenpai_Admin_Icons::svg( 'upload' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<span class="wpphoto-batch-dropzone__title">' . esc_html__( '拖拽 SVG 文件或墨图图标 ZIP 包到此处，或点击选择', 'wpphoto' ) . '</span>';
			echo '<span class="wpphoto-batch-dropzone__sub">' . esc_html(
				sprintf(
					/* translators: %d: max files per upload. */
					__( '自动执行矢量安全净化并转为编辑器标准路径，单次最多导入 %d 枚图标。', 'wpphoto' ),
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
							'attrs' => array( 'id' => 'wpphoto-lib-count-pill', 'data-max' => (string) $limits['max_icons'] ),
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
				echo '<div class="wpphoto-picker-grid" id="wpphoto-lib-installed-grid">';
				foreach ( $state['icons'] as $fqn => $entry ) {
					$svg   = WPPhoto_Icons_Registry::get_icon_svg( (string) $fqn, array( 'size' => 24 ) );
					$label = ! empty( $entry['label'] ) ? (string) $entry['label'] : (string) $fqn;
					$set   = ! empty( $entry['set'] ) ? ucfirst( (string) $entry['set'] ) : __( '墨图图标', 'wpphoto' );
					echo '<div class="wpphoto-picker-grid__item" data-wpphoto-installed-item="' . esc_attr( (string) $fqn ) . '">';
					echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized local SVG.
					echo '<span>' . esc_html( $label ) . '</span>';
					echo '<span class="wpphoto-picker-grid__lic">' . esc_html( $set ) . '</span>';
					echo '<button type="button" class="btn btn-ghost btn-sm" data-wpphoto-remove-icon="' . esc_attr( (string) $fqn ) . '">' . esc_html__( '移除', 'wpphoto' ) . '</button>';
					echo '</div>';
				}
				echo '</div>';
			}
			echo '</div>';
			Wenpai_Admin_UI::card_close();

			echo '</div>';
		}
	}
}
