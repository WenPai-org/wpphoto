<?php
/**
 * Quiet contextual WordPress admin shortcuts for WPPhoto (文派图库).
 *
 * Extracted from `WPPhoto_WPCY_Bridge` to keep every module under the 500-line budget:
 * - `options-general.php`: Site Icon link
 * - `media-new.php`: Pre-upload rule summary bar
 * - `upload.php`: `设为站点图标` row action
 * - `admin_bar_menu`: Opt-in top bar quick links
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin_Shortcuts', false ) ) {

	/**
	 * Registers optional contextual admin entry points for WPPhoto.
	 */
	class WPPhoto_Admin_Shortcuts {

		/**
		 * Register contextual admin shortcut hooks.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			add_action( 'admin_footer-options-general.php', array( __CLASS__, 'render_general_site_icon_shortcut' ) );
			add_action( 'pre-upload-ui', array( __CLASS__, 'render_media_preupload_bar' ) );
			add_filter( 'media_row_actions', array( __CLASS__, 'filter_media_row_actions' ), 10, 2 );
			add_action( 'admin_bar_menu', array( __CLASS__, 'register_admin_bar_menu' ), 90 );
		}

		/**
		 * Inject a quiet shortcut link next to Site Icon on `options-general.php`.
		 *
		 * @return void
		 */
		public static function render_general_site_icon_shortcut() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$opts    = class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::get_all_options() : array();
			$default = ! array_key_exists( 'shortcut_general', $opts ) || ! empty( $opts['shortcut_general'] );
			if ( ! (bool) apply_filters( 'wpphoto_shortcut_general_site_icon', $default ) ) {
				return;
			}
			$display = WPPhoto_WPCY_Bridge::display_meta();
			$url     = class_exists( 'WPPhoto_Admin', false )
				? WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'favicon' ) )
				: admin_url( 'upload.php?page=wpphoto&tab=favicon&view=favicon' );
			$label   = sprintf(
				/* translators: %s: plugin display brand name. */
				__( '使用%s制作站点图标', 'wpphoto' ),
				$display['brand']
			);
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
		 * Render a quiet single-line pre-upload rule summary bar on `media-new.php`.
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
			$display = WPPhoto_WPCY_Bridge::display_meta();
			$summary = class_exists( 'WPPhoto_Preupload', false )
				? WPPhoto_Preupload::summary_text( $opts )
				: __( '上传前图片处理已就绪', 'wpphoto' );
			$set_url = class_exists( 'WPPhoto_Admin', false )
				? WPPhoto_Admin::tab_url( 'settings' )
				: admin_url( 'upload.php?page=wpphoto&tab=settings' );

			echo '<p class="description wpphoto-media-bar" id="wpphoto-media-preupload-bar">';
			echo '<strong>' . esc_html( $display['brand'] ) . esc_html__( '图片处理：', 'wpphoto' ) . '</strong>';
			echo '<span id="wpphoto-media-preupload-summary">' . esc_html( $summary ) . '</span>';
			echo ' · <label><input type="checkbox" id="wpphoto-preupload-active" checked> ' . esc_html__( '本次上传生效', 'wpphoto' ) . '</label>';
			if ( current_user_can( 'manage_options' ) ) {
				echo ' · <a href="' . esc_url( $set_url ) . '">' . esc_html__( '修改设置', 'wpphoto' ) . '</a>';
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
				? WPPhoto_Admin::tab_url( 'favicon', array( 'view' => 'favicon', 'attachment_id' => (string) $post_id ) )
				: admin_url( 'upload.php?page=wpphoto&tab=favicon&view=favicon&attachment_id=' . $post_id );

			$actions['wpphoto_set_favicon'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( '设为站点图标', 'wpphoto' ) . '</a>';
			return $actions;
		}

		/**
		 * Register opt-in top Admin Bar node when `shortcut_admin_bar` is explicitly enabled.
		 *
		 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
		 * @return void
		 */
		public static function register_admin_bar_menu( $wp_admin_bar ) {
			if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'add_node' ) ) {
				return;
			}
			if ( ( function_exists( 'is_admin_bar_showing' ) && ! is_admin_bar_showing() ) || ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$opts = class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::get_all_options() : array();
			if ( empty( $opts['shortcut_admin_bar'] ) ) {
				return;
			}
			$display = WPPhoto_WPCY_Bridge::display_meta();
			$tab     = static function ( $t ) {
				return class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::tab_url( $t ) : admin_url( 'upload.php?page=wpphoto&tab=' . $t );
			};
			$icon_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true">'
				. '<path d="M5 11.1005L7 9.1005L12.5 14.6005L16 11.1005L19 14.1005V5H5V11.1005ZM4 3H20C20.5523 3 21 3.44772 21 4V20C21 20.5523 20.5523 21 20 21H4C3.44772 21 3 20.5523 3 20V4C3 3.44772 3.44772 3 4 3ZM15.5 10C14.6716 10 14 9.32843 14 8.5C14 7.67157 14.6716 7 15.5 7C16.3284 7 17 7.67157 17 8.5C17 9.32843 16.3284 10 15.5 10Z"/>'
				. '</svg>';
			$title    = '<span class="ab-icon svg-icon dashicons-format-gallery" aria-hidden="true">' . $icon_svg . '</span>'
				. '<span class="ab-label">' . esc_html( $display['brand'] ) . '</span>';
			$wp_admin_bar->add_node( array( 'id' => 'wpphoto', 'title' => $title, 'href' => $tab( 'overview' ) ) );
			$wp_admin_bar->add_node( array( 'id' => 'wpphoto-overview', 'parent' => 'wpphoto', 'title' => esc_html__( '概览', 'wpphoto' ), 'href' => $tab( 'overview' ) ) );
			$wp_admin_bar->add_node( array( 'id' => 'wpphoto-gallery', 'parent' => 'wpphoto', 'title' => esc_html__( '图库选图', 'wpphoto' ), 'href' => $tab( 'gallery' ) ) );
			$wp_admin_bar->add_node( array( 'id' => 'wpphoto-favicon', 'parent' => 'wpphoto', 'title' => esc_html__( '图标管理', 'wpphoto' ), 'href' => $tab( 'favicon' ) ) );
			$wp_admin_bar->add_node( array( 'id' => 'wpphoto-toolbox', 'parent' => 'wpphoto', 'title' => esc_html__( '图片工具', 'wpphoto' ), 'href' => $tab( 'toolbox' ) ) );
			$wp_admin_bar->add_node( array( 'id' => 'wpphoto-settings', 'parent' => 'wpphoto', 'title' => esc_html__( '设置', 'wpphoto' ), 'href' => $tab( 'settings' ) ) );
		}
	}
}
