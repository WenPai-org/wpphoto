<?php
/**
 * Tab 2 (`图标`) Subview 1: WordPress 7.2 Built-in Icons API Library (`图标库`) renderer.
 *
 * Bridges Motuicons (`api.motucloud.com` / `icons.motucloud.com`) directly into
 * WordPress 7.2 Core `WP_Icons_Registry` (`core/icon` block & `/wp-json/wp/v2/icons`),
 * with clean on-demand icon search, curated SPDX-safe pack toggles, local icon list,
 * and web directory link for browsing all 186 sets / 280,000+ icons.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin_Icons', false ) ) {

	/**
	 * Renders the Icons Library (`图标库`) subview inside Tab 2 (`图标`).
	 */
	class WPPhoto_Admin_Icons {

		/**
		 * Render Tab 2 (`图标`) with subnav switching between `图标库` (default) and `站点图标`.
		 *
		 * @return void
		 */
		public static function render() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only subnav switch.
			$view        = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'library';
			$has_att_arg = isset( $_GET['attachment_id'] ) && absint( $_GET['attachment_id'] ) > 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$is_favicon  = 'favicon' === $view || $has_att_arg;
			$state       = WPPhoto_Icons_Registry::get_state();
			$icon_count  = count( $state['icons'] );

			Wenpai_Admin_Shell::page_head( __( '图标', 'wpphoto' ) );

			Wenpai_Admin_UI::subnav(
				array(
					'current' => $is_favicon ? 'favicon' : 'library',
					'label'   => __( '图标功能切换', 'wpphoto' ),
					'items'   => array(
						array(
							'id'    => 'library',
							'label' => __( '图标库', 'wpphoto' ),
							'badge' => $icon_count > 0 ? (string) $icon_count : '',
							'url'   => WPPhoto_Admin::tab_url( 'favicon' ),
						),
						array(
							'id'    => 'favicon',
							'label' => __( '站点图标', 'wpphoto' ),
							'url'   => WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'favicon' ) ),
						),
					),
				)
			);

			if ( $is_favicon ) {
				WPPhoto_Admin_Favicon::render_studio();
				return;
			}

			self::render_library( $state );
		}

		/**
		 * Render the WordPress 7.2 Icons API library view.
		 *
		 * @param array{packs:string[],icons:array<string,array<string,mixed>>} $state Current library state.
		 * @return void
		 */
		private static function render_library( array $state ) {
			$core_ok = WPPhoto_Icons_Registry::core_api_available();
			$limits  = WPPhoto_Icons_Registry::get_limits();
			$packs   = WPPhoto_Icons_Registry::curated_packs();
			$display = WPPhoto_WPCY_Bridge::display_meta();
			$offline = WPPhoto_Motu_Client::is_offline_mode();

			echo '<div class="wenpai-stack" data-wpphoto-icons-library>';

			// WordPress-native style notice for Core Icons API status & web directory link.
			if ( $core_ok ) {
				$notice_html = sprintf(
					/* translators: 1: registered icons count, 2: max packs allowed. */
					esc_html__( '已接入 WordPress 原生图标库：启用的矢量图标会自动出现在区块编辑器「图标」区块中，网站前台直接从本地读取。当前已启用 %1$d 枚图标，最多可同时启用 %2$d 套精选集。', 'wpphoto' ),
					count( $state['icons'] ),
					$limits['max_packs']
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
						'text'   => __( '当前 WordPress 版本未内置图标注册表，启用的图标将自动通过 [wpphoto_icon] 短代码调用；升级至 WordPress 7.1 及以上后即可直连编辑器「图标」区块。', 'wpphoto' ),
					)
				);
			}

			// 1. Curated SPDX-safe packs grid (one-click register into WP 7.2 Icons API)
			$grid_items = array();
			foreach ( $packs as $slug => $pack ) {
				$enabled      = in_array( $slug, $state['packs'], true );
				$pack_count   = count( $pack['icons'] );
				$action_btn   = Wenpai_Admin_UI::button_html(
					array(
						'label'   => $enabled ? __( '停用该集', 'wpphoto' ) : __( '加入图标库', 'wpphoto' ),
						'variant' => $enabled ? 'ghost' : 'secondary',
						'type'    => 'button',
						'size'    => 'sm',
						'attrs'   => array(
							'data-wpphoto-pack'    => $slug,
							'data-wpphoto-enabled' => $enabled ? '1' : '0',
						),
					)
				);
				$grid_items[] = array(
					'title'       => $pack['label'],
					'desc'        => $pack['description'],
					'icon'        => 'sparkle',
					'tone'        => $enabled ? 'ok' : 'accent',
					'icon_style'  => 'bare',
					'pill'        => array(
						'label' => $enabled ? __( '已启用', 'wpphoto' ) : __( '可商用', 'wpphoto' ),
						'tone'  => $enabled ? 'ok' : 'mute',
					),
					'status'      => sprintf(
						/* translators: 1: icon count, 2: license id. */
						__( '含 %1$d 枚图标 · %2$s', 'wpphoto' ),
						$pack_count,
						$pack['license']
					),
					'status_tone' => $enabled ? 'ok' : 'mute',
					'action_html' => $action_btn,
				);
			}

			Wenpai_Admin_UI::module_grid(
				array(
					'cols'  => 2,
					'items' => $grid_items,
				)
			);

			// 2. On-demand single-icon search & one-click add to WP 7.2 Icons Registry
			if ( ! $offline ) {
				Wenpai_Admin_UI::card_open(
					array(
						'title' => __( '按需搜索单枚图标', 'wpphoto' ),
						'tip'   => __( '输入中文或英文关键词搜索开源商用矢量图标，点击即可将单枚图标加入站点图标库，供区块编辑器直接使用。', 'wpphoto' ),
						'tile'  => false,
					)
				);
				echo '<div class="wenpai-stack wenpai-stack--sm">';
				echo '<div class="wenpai-row">';
				echo '<input type="search" class="regular-text" id="wpphoto-lib-search-q" placeholder="' . esc_attr__( '输入关键词，如 云端 / 相机 / rocket / shield', 'wpphoto' ) . '" aria-label="' . esc_attr__( '搜索在线矢量图标', 'wpphoto' ) . '">';
				echo Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '搜索图标', 'wpphoto' ),
						'variant' => 'primary',
						'type'    => 'button',
						'attrs'   => array( 'id' => 'wpphoto-lib-search-btn' ),
					)
				);
				echo '</div>';
				echo '<p class="description" id="wpphoto-lib-search-status" aria-live="polite">' . esc_html__( '支持按需检索并单枚加入站点图标库，无额外前台外链。', 'wpphoto' ) . '</p>';
				echo '<div class="wpphoto-picker-grid" id="wpphoto-lib-search-results"></div>';
				echo '</div>';
				Wenpai_Admin_UI::card_close();
			}

			// 3. Currently registered site icons list (manage / remove)
			Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '本站已启用图标', 'wpphoto' ),
					'tile'              => false,
					'head_actions_html' => Wenpai_Admin_UI::pill_html(
						array(
							'text'  => sprintf(
								/* translators: %d: current enabled icon count. */
								__( '%d 枚', 'wpphoto' ),
								count( $state['icons'] )
							),
							'state' => count( $state['icons'] ) > 0 ? 'ok' : 'mute',
							'attrs' => array( 'id' => 'wpphoto-lib-count-pill' ),
						)
					),
				)
			);
			echo '<div id="wpphoto-lib-installed-wrap">';
			if ( empty( $state['icons'] ) ) {
				Wenpai_Admin_UI::empty_state(
					array(
						'icon' => 'sparkle',
						'text' => __( '尚未加入任何图标，点击上方精选图标集或搜索单枚图标即可启用。', 'wpphoto' ),
					)
				);
			} else {
				echo '<div class="wpphoto-picker-grid" id="wpphoto-lib-installed-grid">';
				foreach ( $state['icons'] as $fqn => $entry ) {
					$svg   = WPPhoto_Icons_Registry::get_icon_svg( (string) $fqn, array( 'size' => 24 ) );
					$label = ! empty( $entry['label'] ) ? (string) $entry['label'] : (string) $fqn;
					echo '<div class="wpphoto-picker-grid__item" data-wpphoto-installed-item="' . esc_attr( (string) $fqn ) . '">';
					echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized local SVG.
					echo '<span>' . esc_html( $label ) . '</span>';
					echo '<span class="wpphoto-picker-grid__lic">' . esc_html( (string) $fqn ) . '</span>';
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
