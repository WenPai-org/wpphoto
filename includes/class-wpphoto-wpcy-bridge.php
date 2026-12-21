<?php
/**
 * WPCY 4.0, white-label (`wenpai_plugin_display`), WPSSS synergy, and
 * contextual admin shortcuts (`shortcut_general`, `shortcut_media_bar`,
 * `shortcut_media_row`, `shortcut_admin_bar`) for WPPhoto.
 *
 * @package WPPhoto
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_WPCY_Bridge', false ) ) {

	/**
	 * Ecosystem integration bridge & contextual shortcuts for WPPhoto.
	 */
	class WPPhoto_WPCY_Bridge {

		const MOTUCLOUD_BASE = 'https://motucloud.com';

		/**
		 * Register ecosystem filter and admin shortcut hooks.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			// Shared WenPai suite contract (consumed by WP-China-Yes 4.0 Services tab).
			add_filter( 'wpcy_service_status', array( __CLASS__, 'filter_wpcy_service_status' ), 10, 2 );

			// Quiet contextual shortcut under Settings -> General (Site Icon row).
			add_action( 'admin_footer-options-general.php', array( __CLASS__, 'render_general_site_icon_shortcut' ) );

			// Quiet single-line pre-upload rule summary bar on Media -> Add New (`media-new.php`).
			add_action( 'pre-upload-ui', array( __CLASS__, 'render_media_preupload_bar' ) );

			// Quiet `设为站点图标` row action on Media Library list table (`upload.php`).
			add_filter( 'media_row_actions', array( __CLASS__, 'filter_media_row_actions' ), 10, 2 );

			// Opt-in quiet admin bar shortcut (default false).
			add_action( 'admin_bar_menu', array( __CLASS__, 'register_admin_bar_menu' ), 90 );
		}

		/**
		 * Resolve white-label-aware plugin display metadata via `wenpai_plugin_display`.
		 *
		 * Never mutates plugin header Plugin Name or Update URI.
		 *
		 * @return array<string, string>
		 */
		public static function display_meta() {
			$defaults = array(
				'brand'        => '文派图库',
				'plugin_name'  => 'WPPhoto',
				'help_url'     => 'https://wpcy.com/photo',
				'feedback_url' => 'https://meta.cyberforums.com/c/wenpai/2',
				'docs_url'     => 'https://wpcy.com/document',
			);

			$filtered = function_exists( 'apply_filters' )
				? apply_filters( 'wenpai_plugin_display', $defaults, 'wpphoto' )
				: $defaults;

			if ( ! is_array( $filtered ) ) {
				return $defaults;
			}

			$out = $defaults;
			foreach ( $defaults as $key => $fallback ) {
				if ( isset( $filtered[ $key ] ) && is_string( $filtered[ $key ] ) && '' !== trim( $filtered[ $key ] ) ) {
					$out[ $key ] = trim( $filtered[ $key ] );
				}
			}
			return $out;
		}

		/**
		 * Populate `$status['motucloud']` for WPCY 4.0 Services catalog.
		 *
		 * @param array<string, mixed> $status   Existing service status map.
		 * @param array<string, mixed> $settings WPCY settings snapshot (unused).
		 * @return array<string, mixed>
		 */
		public static function filter_wpcy_service_status( $status, $settings = array() ) {
			unset( $settings );
			if ( ! is_array( $status ) ) {
				$status = array();
			}

			$has_site_icon = (int) get_option( 'site_icon', 0 ) > 0;
			$toolbox_on    = wpphoto_is_toolbox_active();
			$wpsss_on      = wpphoto_is_wpsss_active();

			$parts   = array();
			$parts[] = $has_site_icon ? '站点图标已配置' : '待设站点图标';
			$parts[] = $toolbox_on ? '站内 6 合 1 离线工具箱已激活' : '工具箱外链模式';
			if ( $wpsss_on ) {
				$parts[] = '文派智储已协同';
			}

			$action_url = class_exists( 'WPPhoto_Admin', false )
				? WPPhoto_Admin::tab_url( 'gallery' )
				: admin_url( 'upload.php?page=wpphoto' );

			$status['motucloud'] = array(
				'summary'      => implode( ' · ', $parts ),
				'pill'         => $has_site_icon ? '已接管' : '待配置',
				'state'        => $has_site_icon ? 'ok' : 'warn',
				'action_label' => '管理',
				'action_url'   => $action_url,
			);

			return $status;
		}

		/**
		 * Build clean privacy-preserving MotuCloud free web tool URL (`?from=wpphoto`).
		 * Never appends customer site domain or personal data.
		 *
		 * @param string $tool Tool slug (tuya|webp|mark|resize|svg|favicon).
		 * @return string
		 */
		public static function motucloud_tool_url( $tool ) {
			$allowed = array( 'tuya', 'webp', 'mark', 'resize', 'svg', 'favicon' );
			$slug    = in_array( $tool, $allowed, true ) ? $tool : 'favicon';
			return self::MOTUCLOUD_BASE . '/' . $slug . '/?from=wpphoto';
		}

		/**
		 * Return structured WPSSS (文派智储) synergy status.
		 *
		 * @return array<string, mixed>
		 */
		public static function wpsss_status() {
			$active = wpphoto_is_wpsss_active();
			return array(
				'active'      => $active,
				'label'       => $active ? '已协同（上传前瘦身后自动入桶）' : '未安装（推荐安装免费插件文派智储）',
				'install_url' => 'https://wpcy.com/object-storage',
			);
		}

		/**
		 * Inject a quiet contextual shortcut link next to Site Icon on `options-general.php`.
		 *
		 * @return void
		 */
		public static function render_general_site_icon_shortcut() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$opts    = class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::get_all_options() : array();
			$default = ! array_key_exists( 'shortcut_general', $opts ) || ! empty( $opts['shortcut_general'] );
			$enabled = (bool) apply_filters( 'wpphoto_shortcut_general_site_icon', $default );
			if ( ! $enabled ) {
				return;
			}

			$display = self::display_meta();
			$url     = class_exists( 'WPPhoto_Admin', false )
				? WPPhoto_Admin::tab_url( 'favicon' )
				: admin_url( 'upload.php?page=wpphoto&tab=favicon' );
			$label   = sprintf( '使用%s设计站点图标 →', $display['brand'] );
			?>
			<script>
			(function(){
				var row = document.querySelector('.site-icon-section, #site_icon_hidden_field');
				if (!row) { return; }
				var container = row.closest('td') || row.parentElement;
				if (!container || container.querySelector('.wpphoto-general-shortcut')) { return; }
				var p = document.createElement('p');
				p.className = 'description wpphoto-general-shortcut';
				var a = document.createElement('a');
				a.href = <?php echo wp_json_encode( esc_url_raw( $url ) ); ?>;
				a.textContent = <?php echo wp_json_encode( $label ); ?>;
				p.appendChild(a);
				container.appendChild(p);
			})();
			</script>
			<?php
		}

		/**
		 * Render a quiet single-line pre-upload rule summary bar on `pre-upload-ui` (`media-new.php`).
		 *
		 * @return void
		 */
		public static function render_media_preupload_bar() {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'upload_files' ) ) {
				return;
			}

			$opts    = class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::get_all_options() : array();
			$enabled = ! array_key_exists( 'shortcut_media_bar', $opts ) || ! empty( $opts['shortcut_media_bar'] );
			if ( ! $enabled ) {
				return;
			}

			$display = self::display_meta();
			$summary = class_exists( 'WPPhoto_Preupload', false )
				? WPPhoto_Preupload::summary_text( $opts )
				: '本地上传预处理已就绪';
			$set_url = class_exists( 'WPPhoto_Admin', false )
				? WPPhoto_Admin::tab_url( 'settings' )
				: admin_url( 'upload.php?page=wpphoto&tab=settings' );

			echo '<p class="description wpphoto-media-bar" id="wpphoto-media-preupload-bar">';
			echo '<strong>' . esc_html( $display['brand'] ) . '本地预处理：</strong>';
			echo '<span id="wpphoto-media-preupload-summary">' . esc_html( $summary ) . '</span>';
			echo ' · <label><input type="checkbox" id="wpphoto-preupload-active" checked> 本次上传启用</label>';
			if ( current_user_can( 'manage_options' ) ) {
				echo ' · <a href="' . esc_url( $set_url ) . '">调整规则</a>';
			}
			echo '</p>';
		}

		/**
		 * Add quiet `设为站点图标` row action on Media Library list table for image attachments.
		 *
		 * @param array<string, string> $actions Existing row actions.
		 * @param WP_Post|object        $post    Current attachment post object.
		 * @return array<string, string>
		 */
		public static function filter_media_row_actions( $actions, $post ) {
			if ( ! is_array( $actions ) ) {
				$actions = array();
			}
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
				return $actions;
			}

			$opts    = class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::get_all_options() : array();
			$enabled = ! array_key_exists( 'shortcut_media_row', $opts ) || ! empty( $opts['shortcut_media_row'] );
			if ( ! $enabled ) {
				return $actions;
			}

			$post_id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : 0;
			$mime    = is_object( $post ) && isset( $post->post_mime_type ) ? (string) $post->post_mime_type : '';
			if ( $post_id <= 0 || 0 !== strpos( $mime, 'image/' ) ) {
				return $actions;
			}

			$url = class_exists( 'WPPhoto_Admin', false )
				? WPPhoto_Admin::tab_url( 'favicon', array( 'attachment_id' => (string) $post_id ) )
				: admin_url( 'upload.php?page=wpphoto&tab=favicon&attachment_id=' . $post_id );

			$actions['wpphoto_set_favicon'] = '<a href="' . esc_url( $url ) . '">设为站点图标</a>';
			return $actions;
		}

		/**
		 * Register quiet top Admin Bar node only when `shortcut_admin_bar` is explicitly enabled.
		 *
		 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
		 * @return void
		 */
		public static function register_admin_bar_menu( $wp_admin_bar ) {
			if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'add_node' ) ) {
				return;
			}
			if ( function_exists( 'is_admin_bar_showing' ) && ! is_admin_bar_showing() ) {
				return;
			}
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$opts = class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::get_all_options() : array();
			if ( empty( $opts['shortcut_admin_bar'] ) ) {
				return;
			}

			$display = self::display_meta();
			$wp_admin_bar->add_node(
				array(
					'id'    => 'wpphoto',
					'title' => esc_html( $display['brand'] ),
					'href'  => class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::tab_url( 'gallery' ) : admin_url( 'upload.php?page=wpphoto' ),
				)
			);
			$wp_admin_bar->add_node(
				array(
					'id'     => 'wpphoto-gallery',
					'parent' => 'wpphoto',
					'title'  => '图库选图',
					'href'   => class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::tab_url( 'gallery' ) : admin_url( 'upload.php?page=wpphoto' ),
				)
			);
			$wp_admin_bar->add_node(
				array(
					'id'     => 'wpphoto-favicon',
					'parent' => 'wpphoto',
					'title'  => '站点图标',
					'href'   => class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::tab_url( 'favicon' ) : admin_url( 'upload.php?page=wpphoto&tab=favicon' ),
				)
			);
			$wp_admin_bar->add_node(
				array(
					'id'     => 'wpphoto-settings',
					'parent' => 'wpphoto',
					'title'  => '设置',
					'href'   => class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::tab_url( 'settings' ) : admin_url( 'upload.php?page=wpphoto&tab=settings' ),
				)
			);
		}
	}
}
