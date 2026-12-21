<?php
/**
 * WenPai ecosystem suite integration (`wenpai_plugin_display`, `wenpai_site_diagnostics`,
 * `wpcy_service_status`, `wenpai_site_binding`, WPSSS synergy) and contextual admin
 * shortcuts (`shortcut_general`, `shortcut_media_bar`, `shortcut_media_row`, `shortcut_admin_bar`).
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

		const MOTUCLOUD_BASE   = 'https://motucloud.com';
		const DEFAULT_HOMEPAGE = 'https://wpcy.com/photo';
		const DEFAULT_DOCS     = 'https://wpcy.com/document';
		const DEFAULT_FEEDBACK = 'https://meta.cyberforums.com/c/wenpai/2';

		/**
		 * Register ecosystem filter and admin shortcut hooks.
		 *
		 * @return void
		 */
		public static function register_hooks() {
			// Priority-99 white-label link stripping when `hide_links` is active.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite display contract.
			add_filter( 'wenpai_plugin_display', array( __CLASS__, 'filter_whitelabel_links' ), 99, 2 );

			// D-54 unified site diagnostics bus (consumed by WP-China-Yes `#wenpai-diagnostics`).
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite diagnostics contract.
			add_filter( 'wenpai_site_diagnostics', array( __CLASS__, 'filter_site_diagnostics' ), 10, 1 );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Compatible alias for suite diagnostics collectors.
			add_filter( 'wenpai_admin_ui_site_diagnostics', array( __CLASS__, 'filter_site_diagnostics' ), 10, 1 );

			// Shared WenPai suite service status contract (consumed by WP-China-Yes 4.0 Services tab).
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite service status contract.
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
		 * Strip default official links when `hide_links` white-label mode is enabled without custom URLs.
		 *
		 * @param mixed  $display Display metadata array.
		 * @param string $slug    Target plugin slug.
		 * @return mixed
		 */
		public static function filter_whitelabel_links( $display, $slug = '' ) {
			if ( 'wpphoto' !== (string) $slug || ! is_array( $display ) ) {
				return $display;
			}
			$hide_links = ! empty( $display['hide_links'] )
				|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );
			if ( ! $hide_links ) {
				return $display;
			}
			if ( isset( $display['docs_url'] ) && in_array( rtrim( trim( (string) $display['docs_url'] ), '/' ), array( self::DEFAULT_DOCS, self::DEFAULT_HOMEPAGE ), true ) ) {
				$display['docs_url'] = '';
			}
			if ( isset( $display['homepage_url'] ) && self::DEFAULT_HOMEPAGE === rtrim( trim( (string) $display['homepage_url'] ), '/' ) ) {
				$display['homepage_url'] = '';
			}
			if ( isset( $display['help_url'] ) && self::DEFAULT_HOMEPAGE === rtrim( trim( (string) $display['help_url'] ), '/' ) ) {
				$display['help_url'] = '';
			}
			if ( isset( $display['feedback_url'] ) && ( false !== stripos( (string) $display['feedback_url'], 'cyberforums.com' ) || false !== stripos( (string) $display['feedback_url'], 'wpcy.com' ) ) ) {
				$display['feedback_url'] = '';
			}
			return $display;
		}

		/**
		 * Resolve white-label-aware plugin display metadata via `wenpai_plugin_display`.
		 *
		 * Consumes `brand`, `plugin_name`, `docs_url`, `feedback_url`, `homepage_url`,
		 * `hide_links`, and `whitelabel` (D-53 & ecosystem-contracts.md Bus 1).
		 *
		 * @return array{brand:string,plugin_name:string,homepage_url:string,help_url:string,docs_url:string,feedback_url:string,hide_links:bool,whitelabel:bool}
		 */
		public static function display_meta() {
			$version      = defined( 'WPPHOTO_VERSION' ) ? (string) WPPHOTO_VERSION : '0.3.0-alpha';
			$feedback_url = self::DEFAULT_FEEDBACK;
			if ( class_exists( 'Wenpai_Admin_Shell', false ) && method_exists( 'Wenpai_Admin_Shell', 'feedback_url' ) ) {
				$built = Wenpai_Admin_Shell::feedback_url(
					array(
						'category_id'    => 2,
						'tags'           => array( 'wpphoto' ),
						'plugin_name'    => 'WPPhoto',
						'plugin_version' => $version,
						'slug'           => 'wpphoto',
					)
				);
				if ( is_string( $built ) && '' !== $built ) {
					$feedback_url = $built;
				}
			}

			$defaults = array(
				'brand'        => __( '文派图库', 'wpphoto' ),
				'plugin_name'  => 'WPPhoto',
				'homepage_url' => self::DEFAULT_HOMEPAGE,
				'help_url'     => self::DEFAULT_HOMEPAGE,
				'docs_url'     => self::DEFAULT_DOCS,
				'feedback_url' => $feedback_url,
				'hide_links'   => false,
				'whitelabel'   => false,
			);

			$filtered = function_exists( 'apply_filters' )
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite display contract.
				? apply_filters( 'wenpai_plugin_display', $defaults, 'wpphoto' )
				: $defaults;

			if ( ! is_array( $filtered ) ) {
				$filtered = $defaults;
			}
			$merged = array_merge( $defaults, $filtered );

			$hide_links = ! empty( $merged['hide_links'] )
				|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );
			$whitelabel = ! empty( $merged['whitelabel'] ) || $hide_links;

			$brand       = is_scalar( $merged['brand'] ) && '' !== trim( (string) $merged['brand'] ) ? trim( (string) $merged['brand'] ) : $defaults['brand'];
			$plugin_name = is_scalar( $merged['plugin_name'] ) && '' !== trim( (string) $merged['plugin_name'] ) ? trim( (string) $merged['plugin_name'] ) : $defaults['plugin_name'];

			$raw_home     = isset( $filtered['homepage_url'] ) && is_scalar( $filtered['homepage_url'] ) && '' !== trim( (string) $filtered['homepage_url'] )
				? trim( (string) $filtered['homepage_url'] )
				: ( isset( $filtered['help_url'] ) && is_scalar( $filtered['help_url'] ) ? trim( (string) $filtered['help_url'] ) : $defaults['homepage_url'] );
			$docs_url     = is_scalar( $merged['docs_url'] ) ? trim( (string) $merged['docs_url'] ) : '';
			$feedback_out = is_scalar( $merged['feedback_url'] ) ? trim( (string) $merged['feedback_url'] ) : '';
			$homepage_url = $raw_home;

			if ( $hide_links ) {
				if ( in_array( rtrim( $docs_url, '/' ), array( self::DEFAULT_DOCS, self::DEFAULT_HOMEPAGE ), true ) ) {
					$docs_url = '';
				}
				if ( $feedback_out === $defaults['feedback_url'] || false !== stripos( $feedback_out, 'cyberforums.com' ) || false !== stripos( $feedback_out, 'wpcy.com' ) ) {
					$feedback_out = '';
				}
				if ( rtrim( $homepage_url, '/' ) === self::DEFAULT_HOMEPAGE ) {
					$homepage_url = '';
				}
			}

			return array(
				'brand'        => $brand,
				'plugin_name'  => $plugin_name,
				'homepage_url' => $homepage_url,
				'help_url'     => $homepage_url,
				'docs_url'     => $docs_url,
				'feedback_url' => $feedback_out,
				'hide_links'   => $hide_links,
				'whitelabel'   => $whitelabel,
			);
		}

		/**
		 * Build a zero-HTTP, jargon-free runtime summary for D-54 diagnostics and WPCY service status.
		 *
		 * @return array{summary:string,pill:string,state:string}
		 */
		public static function live_status_snapshot() {
			$has_site_icon = function_exists( 'get_option' ) && (int) get_option( 'site_icon', 0 ) > 0;
			$gallery_cfg   = WPPhoto_Motu_Client::get_settings();
			$offline       = WPPhoto_Motu_Client::is_offline_mode();
			$wpsss_on      = wpphoto_is_wpsss_active();

			$variant_map   = array(
				'preview_1920' => __( '1920px 高清', 'wpphoto' ),
				'preview_1280' => __( '1280px 标清', 'wpphoto' ),
				'original'     => __( '原始大图', 'wpphoto' ),
			);
			$variant_label = isset( $variant_map[ $gallery_cfg['default_variant'] ] )
				? $variant_map[ $gallery_cfg['default_variant'] ]
				: __( '1920px 高清', 'wpphoto' );

			$parts   = array();
			$parts[] = $has_site_icon ? __( '站点图标已设置', 'wpphoto' ) : __( '站点图标未设置', 'wpphoto' );
			$parts[] = sprintf(
				/* translators: %s: default image import size label. */
				__( '默认导入 %s', 'wpphoto' ),
				$variant_label
			);
			$parts[] = ! empty( $gallery_cfg['cybercdn_reveal'] ) ? __( '大图渐进加载已开启', 'wpphoto' ) : __( '大图渐进加载未开启', 'wpphoto' );
			if ( $offline ) {
				$parts[] = __( '离线模式', 'wpphoto' );
			} elseif ( $wpsss_on ) {
				$parts[] = __( '文派智储已协同', 'wpphoto' );
			}

			return array(
				'summary' => implode( ' · ', $parts ),
				'pill'    => __( '已接管', 'wpphoto' ),
				'state'   => 'ok',
			);
		}

		/**
		 * Contribute WPPhoto diagnostics entry to `wenpai_site_diagnostics` (D-54).
		 *
		 * @param mixed $entries Existing diagnostic entries.
		 * @return array<int|string, mixed>
		 */
		public static function filter_site_diagnostics( $entries ) {
			if ( ! is_array( $entries ) ) {
				$entries = array();
			}

			$snap    = self::live_status_snapshot();
			$version = defined( 'WPPHOTO_VERSION' ) ? (string) WPPHOTO_VERSION : '0.3.0-alpha';

			$entries['wpphoto'] = array(
				'slug'        => 'wpphoto',
				'label'       => __( '文派图库', 'wpphoto' ),
				'plugin_name' => 'WPPhoto',
				'version'     => $version,
				'summary'     => $snap['summary'],
			);

			return $entries;
		}

		/**
		 * Populate `$status['motucloud']` (and `$status['wpphoto']`) for WPCY 4.0 Services catalog.
		 *
		 * Follows `copy.md` Eco Takeover Contract: pill `已接管` + button `打开设置` linking directly
		 * to WPPhoto's own canonical admin screen via `Wenpai_Admin_Menu::plugin_url()`.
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

			$snap       = self::live_status_snapshot();
			$action_url = class_exists( 'WPPhoto_Admin', false )
				? WPPhoto_Admin::tab_url( 'gallery' )
				: ( class_exists( 'Wenpai_Admin_Menu', false )
					? Wenpai_Admin_Menu::plugin_url( 'wpphoto' )
					: admin_url( 'upload.php?page=wpphoto' ) );

			$payload = array(
				'summary'      => $snap['summary'],
				'pill'         => $snap['pill'],
				'state'        => $snap['state'],
				'action_label' => __( '打开设置', 'wpphoto' ),
				'action_url'   => $action_url,
			);

			$status['motucloud'] = $payload;
			$status['wpphoto']   = $payload;

			return $status;
		}

		/**
		 * Build clean privacy-preserving MotuCloud free web tool URL (`?from=wpphoto`).
		 *
		 * @param string $tool Tool slug (`tuya`|`webp`|`mark`|`resize`|`svg`|`favicon`).
		 * @return string
		 */
		public static function motucloud_tool_url( $tool ) {
			$allowed = array( 'tuya', 'webp', 'mark', 'resize', 'svg', 'favicon' );
			$slug    = in_array( $tool, $allowed, true ) ? $tool : 'favicon';
			return self::MOTUCLOUD_BASE . '/' . $slug . '/?from=wpphoto';
		}

		/**
		 * Return structured WPSSS (文派智储) synergy status using `Wenpai_Admin_Menu::plugin_url()`.
		 *
		 * @return array<string, mixed>
		 */
		public static function wpsss_status() {
			$active       = wpphoto_is_wpsss_active();
			$settings_url = ( $active && class_exists( 'Wenpai_Admin_Menu', false ) )
				? Wenpai_Admin_Menu::plugin_url( 'wpsss' )
				: '';
			return array(
				'active'       => $active,
				'label'        => $active ? __( '已协同，导入图片自动同步至对象存储', 'wpphoto' ) : __( '未安装文派智储', 'wpphoto' ),
				'settings_url' => $settings_url,
				'install_url'  => 'https://wpcy.com/wpsss',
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
				? WPPhoto_Admin::tab_url( 'favicon', array( 'attachment_id' => (string) $post_id ) )
				: admin_url( 'upload.php?page=wpphoto&tab=favicon&attachment_id=' . $post_id );

			$actions['wpphoto_set_favicon'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( '设为站点图标', 'wpphoto' ) . '</a>';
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
					'title'  => esc_html__( '图库选图', 'wpphoto' ),
					'href'   => class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::tab_url( 'gallery' ) : admin_url( 'upload.php?page=wpphoto' ),
				)
			);
			$wp_admin_bar->add_node(
				array(
					'id'     => 'wpphoto-favicon',
					'parent' => 'wpphoto',
					'title'  => esc_html__( '站点图标', 'wpphoto' ),
					'href'   => class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::tab_url( 'favicon' ) : admin_url( 'upload.php?page=wpphoto&tab=favicon' ),
				)
			);
			$wp_admin_bar->add_node(
				array(
					'id'     => 'wpphoto-toolbox',
					'parent' => 'wpphoto',
					'title'  => esc_html__( '图片工具', 'wpphoto' ),
					'href'   => class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::tab_url( 'toolbox' ) : admin_url( 'upload.php?page=wpphoto&tab=toolbox' ),
				)
			);
			$wp_admin_bar->add_node(
				array(
					'id'     => 'wpphoto-settings',
					'parent' => 'wpphoto',
					'title'  => esc_html__( '设置', 'wpphoto' ),
					'href'   => class_exists( 'WPPhoto_Admin', false ) ? WPPhoto_Admin::tab_url( 'settings' ) : admin_url( 'upload.php?page=wpphoto&tab=settings' ),
				)
			);
		}
	}
}
