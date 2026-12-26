<?php
/**
 * Main Tier A admin controller for WPPhoto (文派图库).
 *
 * Implements the approved Scheme A layout (`prototypes/wpphoto/APPROVAL.md`)
 * built on vendored `wenpai-admin-ui` v0.15.0:
 * - 4 top-bar horizontal tabs (`图库` / `图标` / `设置` / `工具`) + right `帮助` / `反馈`
 * - D-53 single-link footer with full `wenpai_plugin_display` `hide_links` white-label
 * - Bidirectional canonical menu routing (`upload.php` standalone <-> Bisheng/WPCY grouped)
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Admin', false ) ) {

	/**
	 * Registers menus, canonical redirects, per-tab assets, settings, and dispatches tabs.
	 */
	class WPPhoto_Admin {

		const MENU_SLUG      = 'wpphoto';
		const OPTION_KEY     = 'wpphoto_settings';
		const AJAX_TEST_CONN = 'wpphoto_test_motu_connection';

		/**
		 * Hook suffix returned when registering the admin page.
		 *
		 * @var string
		 */
		private static $hook_suffix = '';

		/**
		 * Cached Wenpai_Admin_Settings instance.
		 *
		 * @var Wenpai_Admin_Settings|null
		 */
		private static $settings = null;

		/**
		 * Register all admin hooks (#19373 timing-safe: `init` for settings, `admin_init@20` for links).
		 *
		 * @return void
		 */
		public static function register_hooks() {
			if ( ! function_exists( 'is_admin' ) || is_admin() ) {
				add_action( 'init', array( __CLASS__, 'register_settings' ), 10 );
			}
			add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 20 );
			add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_canonical' ), 1 );
			add_action( 'admin_page_access_denied', array( __CLASS__, 'maybe_redirect_canonical' ), 1 );
			add_action( 'admin_init', array( __CLASS__, 'register_plugin_links' ), 20 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
			add_action( 'admin_head', array( __CLASS__, 'print_preconnect_links' ) );
			add_action( 'update_option_' . self::OPTION_KEY, array( __CLASS__, 'sync_core_options' ), 10, 2 );
			add_action( 'add_option_' . self::OPTION_KEY, array( __CLASS__, 'sync_core_options_on_add' ), 10, 2 );
			add_action( 'wp_ajax_' . self::AJAX_TEST_CONN, array( __CLASS__, 'handle_ajax_test_connection' ) );
		}

		/**
		 * Register standardized WordPress Plugins list (`plugins.php`) action links and row meta.
		 *
		 * @return void
		 */
		public static function register_plugin_links() {
			if ( ! class_exists( 'Wenpai_Admin_Shell', false ) || ! defined( 'WPPHOTO_FILE' ) ) {
				return;
			}
			$display = WPPhoto_WPCY_Bridge::display_meta();
			Wenpai_Admin_Shell::register_plugin_links(
				WPPHOTO_FILE,
				array(
					'slug'           => self::MENU_SLUG,
					'menu_slug'      => self::MENU_SLUG,
					'settings_url'   => self::tab_url( 'settings' ),
					'settings_label' => __( '设置', 'wpphoto' ),
					'extra_actions'  => array( array( 'label' => __( '图库', 'wpphoto' ), 'url' => self::tab_url( 'gallery' ) ) ),
					'homepage_url'   => '' !== $display['homepage_url'] ? $display['homepage_url'] : WPPhoto_WPCY_Bridge::DEFAULT_HOMEPAGE,
					'docs_url'       => '' !== $display['docs_url'] ? $display['docs_url'] : WPPhoto_WPCY_Bridge::DEFAULT_DOCS,
					'docs_label'     => __( '文档', 'wpphoto' ),
				)
			);
		}

		/**
		 * Register menu via `Wenpai_Admin_Menu::register()`:
		 * grouped under `bisheng`/`wpcy` when suite grouping is active, or under `upload.php` standalone.
		 *
		 * @return void
		 */
		public static function register_menu() {
			if ( class_exists( 'WPPhoto_Multisite_Store', false ) && WPPhoto_Multisite_Store::should_hide_subsite_menu() ) { return; }
			$display    = WPPhoto_WPCY_Bridge::display_meta();
			$menu_label = __( '图库', 'wpphoto' );
			$menu_args  = array(
				'slug'       => self::MENU_SLUG,
				'label'      => $menu_label,
				'title'      => $display['brand'],
				'capability' => 'manage_options',
				'render'     => array( __CLASS__, 'render_page' ),
			);

			$suite_parent = function_exists( 'apply_filters' )
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite menu grouping contract.
				? sanitize_key( (string) apply_filters( 'wenpai_admin_ui_suite_parent_slug', '', self::MENU_SLUG, $menu_args ) )
				: '';

			if ( class_exists( 'Wenpai_Admin_Menu', false ) ) {
				self::$hook_suffix = (string) Wenpai_Admin_Menu::register( $menu_args );
				if ( '' === $suite_parent && function_exists( 'add_media_page' ) ) {
					if ( function_exists( 'remove_submenu_page' ) ) {
						remove_submenu_page( 'options-general.php', self::MENU_SLUG );
					} elseif ( isset( $GLOBALS['submenu']['options-general.php'] ) && is_array( $GLOBALS['submenu']['options-general.php'] ) ) {
						foreach ( $GLOBALS['submenu']['options-general.php'] as $idx => $entry ) {
							if ( is_array( $entry ) && isset( $entry[2] ) && self::MENU_SLUG === (string) $entry[2] ) {
								// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Moves standalone default options submenu to Media (`upload.php`).
								unset( $GLOBALS['submenu']['options-general.php'][ $idx ] );
							}
						}
					}
					self::$hook_suffix = (string) add_media_page( $display['brand'], $menu_label, 'manage_options', self::MENU_SLUG, array( __CLASS__, 'render_page' ) );
				}
				return;
			}

			if ( function_exists( 'add_media_page' ) ) {
				self::$hook_suffix = (string) add_media_page( $display['brand'], $menu_label, 'manage_options', self::MENU_SLUG, array( __CLASS__, 'render_page' ) );
			}
		}

		/**
		 * Loop-safe bidirectional 302 canonical redirect across `upload.php`, `options-general.php`, and grouped parent hubs.
		 *
		 * @return void
		 */
		public static function maybe_redirect_canonical() {
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only canonical route check.
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
			if ( self::MENU_SLUG !== $page || ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) ) {
				return;
			}

			$extra = array();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserving read-only query args across 302.
			foreach ( $_GET as $key => $val ) {
				$clean_key = sanitize_key( (string) $key );
				if ( '' !== $clean_key && 'page' !== $clean_key && 'tab' !== $clean_key && is_scalar( $val ) ) {
					$extra[ $clean_key ] = sanitize_text_field( wp_unslash( (string) $val ) );
				}
			}

			$target_url = self::tab_url( self::current_tab(), $extra );
			$parsed     = function_exists( 'wp_parse_url' ) ? wp_parse_url( $target_url ) : parse_url( $target_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			$target_scr = is_array( $parsed ) && ! empty( $parsed['path'] ) ? basename( (string) $parsed['path'] ) : '';

			$curr_scr = isset( $GLOBALS['pagenow'] ) && is_string( $GLOBALS['pagenow'] ) ? basename( $GLOBALS['pagenow'] ) : '';
			if ( '' === $curr_scr && isset( $_SERVER['SCRIPT_NAME'] ) ) {
				$curr_scr = basename( sanitize_text_field( wp_unslash( (string) $_SERVER['SCRIPT_NAME'] ) ) );
			}
			if ( '' === $target_scr || '' === $curr_scr || $curr_scr === $target_scr ) {
				return;
			}

			if ( function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( $target_url, 302 );
				if ( ! defined( 'WPPHOTO_TESTING' ) || ! WPPHOTO_TESTING ) {
					exit;
				}
			}
		}

		/**
		 * Register declarative settings via `Wenpai_Admin_Settings`.
		 *
		 * @return Wenpai_Admin_Settings|null
		 */
		public static function register_settings() {
			if ( null !== self::$settings ) {
				return self::$settings;
			}
			if ( ! class_exists( 'Wenpai_Admin_Settings', false ) ) {
				return null;
			}

			$display        = WPPhoto_WPCY_Bridge::display_meta();
			self::$settings = Wenpai_Admin_Settings::register(
				self::OPTION_KEY,
				WPPhoto_Admin_Schema::fields( self::AJAX_TEST_CONN ),
				array(
					'tab_param'   => 'tab',
					'plugin_slug' => self::MENU_SLUG,
					'whitelabel'  => ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] ),
					'tools'       => array(
						'plugin'         => self::MENU_SLUG,
						'plugin_version' => defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0',
					),
				)
			);

			if ( function_exists( 'did_action' ) && did_action( 'admin_init' ) && method_exists( self::$settings, 'register_setting' ) ) {
				self::$settings->register_setting();
			}
			return self::$settings;
		}

		public static function validate_motu_api_key( $value ) { return WPPhoto_Admin_Schema::validate_motu_api_key( $value ); }
		public static function get_all_options() { return WPPhoto_Admin_Schema::get_all_options( self::OPTION_KEY ); }
		public static function sync_core_options( $old_value, $new_value ) { unset( $old_value ); WPPhoto_Admin_Schema::sync_core_options( $new_value ); }
		public static function sync_core_options_on_add( $option, $value ) { unset( $option ); WPPhoto_Admin_Schema::sync_core_options( $value ); }
		public static function handle_ajax_test_connection() { WPPhoto_Admin_Schema::handle_ajax_test_connection( self::AJAX_TEST_CONN ); }

		/**
		 * Enqueue vendored kit and modular WPPhoto admin assets exclusively on the WPPhoto screen.
		 *
		 * @param string $hook Current admin screen hook suffix.
		 * @return void
		 */
		public static function enqueue_assets( $hook ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen ownership check.
			$req_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
			$is_own   = ( '' !== self::$hook_suffix && $hook === self::$hook_suffix )
				|| ( class_exists( 'Wenpai_Admin_Menu', false ) && self::MENU_SLUG === $req_page && Wenpai_Admin_Menu::owns_page( $req_page ) );
			if ( ! $is_own ) {
				return;
			}

			if ( class_exists( 'Wenpai_Admin_Loader', false ) ) {
				Wenpai_Admin_Loader::enqueue( array( 'full' => true, 'page' => self::MENU_SLUG ) );
			}

			$ver = defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0';
			$url = defined( 'WPPHOTO_URL' ) ? rtrim( WPPHOTO_URL, '/' ) : '';
			if ( '' === $url ) {
				return;
			}

			wp_enqueue_style( 'wpphoto-admin', $url . '/assets/css/wpphoto-admin.css', array( 'wenpai-admin-ui' ), $ver );
			wp_enqueue_script( 'wpphoto-admin', $url . '/assets/js/wpphoto-admin.js', array( 'wenpai-admin-ui' ), $ver, true );

			$tab = self::current_tab();
			if ( 'gallery' === $tab ) {
				wp_enqueue_script( 'wpphoto-gallery', $url . '/assets/js/wpphoto-gallery.js', array( 'wpphoto-admin' ), $ver, true );
			} elseif ( 'favicon' === $tab ) {
				wp_enqueue_style( 'wpphoto-admin-tools', $url . '/assets/css/wpphoto-admin-tools.css', array( 'wpphoto-admin' ), $ver );
				wp_enqueue_script( 'wpphoto-icons', $url . '/assets/js/wpphoto-icons.js', array( 'wpphoto-admin' ), $ver, true );
				wp_enqueue_script( 'wpphoto-favicon', $url . '/assets/js/wpphoto-favicon.js', array( 'wpphoto-admin' ), $ver, true );
			} elseif ( 'settings' === $tab ) {
				if ( function_exists( 'wp_enqueue_media' ) ) {
					wp_enqueue_media();
				}
				wp_enqueue_style( 'wpphoto-admin-tools', $url . '/assets/css/wpphoto-admin-tools.css', array( 'wpphoto-admin' ), $ver );
				wp_enqueue_script( 'wpphoto-watermark-preview', $url . '/assets/js/wpphoto-watermark-preview.js', array( 'wpphoto-admin' ), $ver, true );
			} elseif ( 'toolbox' === $tab ) {
				wp_enqueue_style( 'wpphoto-admin-tools', $url . '/assets/css/wpphoto-admin-tools.css', array( 'wpphoto-admin' ), $ver );
				wp_enqueue_script( 'wpphoto-toolbox', $url . '/assets/js/wpphoto-toolbox.js', array( 'wpphoto-admin' ), $ver, true );
			}

			$gallery     = WPPhoto_Motu_Client::get_settings();
			$opts        = self::get_all_options();
			$display     = WPPhoto_WPCY_Bridge::display_meta();
			$hide_links  = ! empty( $display['hide_links'] ) || ! empty( $display['whitelabel'] );
			$dev_url     = $hide_links ? '' : WPPhoto_WPCY_Bridge::outbound_url( WPPhoto_Motu_Client::base_url() . '/developers?from=wpphoto', 'developers', $display );
			$wpsss_state = WPPhoto_WPCY_Bridge::wpsss_status();
			$wpsss_state['install_url'] = $hide_links ? '' : WPPhoto_WPCY_Bridge::outbound_url( $wpsss_state['install_url'], 'wpsss', $display );
			$quota_snap = WPPhoto_Motu_Client::get_quota_snapshot();
			$quota_snap['developers_url'] = $dev_url;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only attachment prefill id.
			$prefill_att_id  = isset( $_GET['attachment_id'] ) ? absint( $_GET['attachment_id'] ) : 0;
			$prefill_att_url = '';
			if ( $prefill_att_id > 0 && function_exists( 'wp_get_attachment_url' ) && wp_attachment_is_image( $prefill_att_id ) ) {
				$prefill_att_url = (string) wp_get_attachment_url( $prefill_att_id );
			}
			wp_localize_script(
				'wpphoto-admin',
				'wpphotoAdminConfig',
				array(
					'restBase'          => esc_url_raw( rest_url( 'wpphoto/v1' ) ),
					'restNonce'         => wp_create_nonce( 'wp_rest' ),
					'ajaxUrl'           => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
					'testConnAction'    => self::AJAX_TEST_CONN,
					'testConnNonce'     => wp_create_nonce( self::AJAX_TEST_CONN ),
					'offlineMode'       => WPPhoto_Motu_Client::is_offline_mode(),
					'hostWebp'          => wpphoto_host_supports_webp(),
					'defaultVariant'    => (string) $gallery['default_variant'],
					'commercialSafe'    => ! empty( $gallery['commercial_safe_only'] ),
					'apiMotuicons'      => ! array_key_exists( 'api_motuicons', $opts ) || ! empty( $opts['api_motuicons'] ),
					'apiCravatarProbe'  => ! array_key_exists( 'api_cravatar_probe', $opts ) || ! empty( $opts['api_cravatar_probe'] ),
					'siteName'          => (string) get_bloginfo( 'name' ),
					'siteIconUrl'       => function_exists( 'get_site_icon_url' ) ? esc_url_raw( (string) get_site_icon_url( 256 ) ) : '',
					'siteUrl'           => esc_url_raw( home_url( '/' ) ),
					'mediaEditBase'     => esc_url_raw( admin_url( 'post.php?action=edit&post=' ) ),
					'motuIconsApi'      => 'https://api.motucloud.com/api/v1/search',
					'motuBaseUrl'       => WPPhoto_Motu_Client::base_url(),
					'prefillAttachment' => $prefill_att_url,
					'wpcyActive'        => wpphoto_is_wpcy_active(),
					'hasApiKey'         => '' !== WPPhoto_Motu_Client::get_api_key(),
					'advGalleryUrl'     => esc_url_raw( self::tab_url( 'settings', array( 'mode' => 'advanced', 'section' => 'gallery' ) ) ),
					'developersUrl'     => '' !== $dev_url ? esc_url_raw( $dev_url ) : '',
					'wpsssStatus'       => $wpsss_state,
					'wpmindStatus'      => class_exists( 'WPPhoto_Mind_Bridge', false ) ? WPPhoto_Mind_Bridge::status_snapshot() : array( 'ready' => false, 'installed' => false ),
					'quota'             => $quota_snap,
					'brandColor'        => WPPhoto_WPCY_Bridge::brand_accent_color(),
					'hideLinks'         => $hide_links,
					'discoverWarm'      => ! empty( WPPhoto_Discover_Cache::get( ! empty( $gallery['commercial_safe_only'] ) )['fresh'] ),
					'pillDailyHtml'     => class_exists( 'Wenpai_Admin_UI', false )
						? Wenpai_Admin_UI::pill_html( array( 'text' => __( '今日一图', 'wpphoto' ), 'state' => 'ok' ) )
						: '',
				)
			);
		}

		/**
		 * Emit preconnect hints on Overview and Gallery screens so thumbnails start immediately.
		 *
		 * @return void
		 */
		public static function print_preconnect_links() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page hint check.
			$req_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
			if ( self::MENU_SLUG !== $req_page || WPPhoto_Motu_Client::is_offline_mode() ) {
				return;
			}
			$tab = self::current_tab();
			if ( 'overview' !== $tab && 'gallery' !== $tab ) {
				return;
			}
			$origin = WPPhoto_Motu_Client::base_url();
			echo '<link rel="preconnect" href="' . esc_url( $origin ) . '" crossorigin>' . "\n";
		}

		/**
		 * Resolve active admin tab from query string.
		 *
		 * @return string One of `gallery`|`favicon`|`settings`|`toolbox`|`help`.
		 */
		public static function current_tab() {
			$allowed = array( 'overview', 'gallery', 'favicon', 'settings', 'toolbox', 'help' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab switch.
			$raw = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
			return in_array( $raw, $allowed, true ) ? $raw : 'overview';
		}

		/**
		 * Build canonical URL for a specific WPPhoto admin tab.
		 *
		 * @param string               $tab   Target tab id.
		 * @param array<string,string> $extra Extra query arguments.
		 * @return string
		 */
		public static function tab_url( $tab, array $extra = array() ) {
			$args = array();
			if ( 'overview' !== $tab ) {
				$args['tab'] = sanitize_key( $tab );
			}
			foreach ( $extra as $k => $v ) {
				if ( '' !== (string) $v ) {
					$args[ sanitize_key( (string) $k ) ] = (string) $v;
				}
			}

			if ( class_exists( 'Wenpai_Admin_Menu', false ) ) {
				$registered_parent = isset( $GLOBALS['_parent_pages'][ self::MENU_SLUG ] ) ? (string) $GLOBALS['_parent_pages'][ self::MENU_SLUG ] : '';
				if ( 'upload.php' !== $registered_parent && ( Wenpai_Admin_Menu::is_top_level( self::MENU_SLUG ) || '' !== $registered_parent ) ) {
					return Wenpai_Admin_Menu::plugin_url( self::MENU_SLUG, $args );
				}
			}

			$base = admin_url( 'upload.php?page=' . self::MENU_SLUG );
			return empty( $args ) ? $base : add_query_arg( $args, $base );
		}

		/**
		 * Monochrome brand mark SVG (18x18, currentColor).
		 *
		 * @return string
		 */
		public static function brand_mark_svg() {
			return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
				. '<rect x="3" y="4" width="18" height="16" rx="3.5"/>'
				. '<circle cx="9" cy="10" r="1.75"/>'
				. '<path d="M21 15.5l-4.5-4.5-5.5 5.5-2.5-2.5L3 19"/>'
				. '</svg>';
		}

		/**
		 * Build shell arguments adhering strictly to D-53 (single `使用文档` footer link,
		 * white-label `hide_links` suppression) and D-51 (`row_icon_style => 'bare'`).
		 *
		 * @param string $current Active tab id.
		 * @return array<string, mixed>
		 */
		public static function shell_args( $current ) {
			$display = WPPhoto_WPCY_Bridge::display_meta();
			$ico     = static function ( $name ) {
				return class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( $name ) : '';
			};

			return array(
				'slug'               => self::MENU_SLUG,
				'name'               => $display['brand'],
				'mark_html'          => self::brand_mark_svg(),
				'home_url'           => self::tab_url( 'overview' ),
				'current'            => $current,
				'row_icon_style'     => 'bare',
				'tabs'               => array(
					array( 'id' => 'overview', 'label' => __( '概览', 'wpphoto' ), 'url' => self::tab_url( 'overview' ), 'icon_html' => $ico( 'overview' ) ),
					array( 'id' => 'gallery', 'label' => __( '图库', 'wpphoto' ), 'url' => self::tab_url( 'gallery' ), 'icon_html' => $ico( 'image' ) ),
					array( 'id' => 'favicon', 'label' => __( '图标', 'wpphoto' ), 'url' => self::tab_url( 'favicon' ), 'icon_html' => $ico( 'sparkle' ) ),
					array( 'id' => 'settings', 'label' => __( '设置', 'wpphoto' ), 'url' => self::tab_url( 'settings' ), 'icon_html' => $ico( 'settings' ) ),
					array( 'id' => 'toolbox', 'label' => __( '工具', 'wpphoto' ), 'url' => self::tab_url( 'toolbox' ), 'icon_html' => $ico( 'tools' ) ),
				),
				'help_url'           => self::tab_url( 'help' ),
				'help_label'         => __( '帮助', 'wpphoto' ),
				'help_icon_html'     => $ico( 'help' ),
				'feedback_url'       => $display['feedback_url'],
				'feedback_label'     => __( '反馈', 'wpphoto' ),
				'feedback_icon_html' => $ico( 'feedback' ),
				'whitelabel'         => $display['whitelabel'],
				'version'            => $display['plugin_name'] . ' ' . ( defined( 'WPPHOTO_VERSION' ) ? WPPHOTO_VERSION : '0.3.0' ),
				'doc_url'            => $display['docs_url'],
				'doc_label'          => '' !== $display['docs_url'] ? __( '使用文档', 'wpphoto' ) : '',
			);
		}

		/**
		 * Render the active WPPhoto Tier A admin screen.
		 *
		 * @return void
		 */
		public static function render_page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$display = WPPhoto_WPCY_Bridge::display_meta();
			if ( ! class_exists( 'Wenpai_Admin_Shell', false ) || ! class_exists( 'Wenpai_Admin_UI', false ) ) {
				echo '<div class="wrap"><h1>' . esc_html( $display['brand'] ) . '</h1><p>' . esc_html__( '暂时无法加载后台界面组件，请重新安装插件后再试。', 'wpphoto' ) . '</p></div>';
				return;
			}

			$current  = self::current_tab();
			$shell    = self::shell_args( $current );
			$settings = self::register_settings();

			Wenpai_Admin_Shell::open( $shell );
			if ( class_exists( 'WPPhoto_Multisite_Store', false ) ) { WPPhoto_Multisite_Store::render_scope_banner(); }
			$demo_note = class_exists( 'WPPhoto_Demo_Fixtures', false ) ? WPPhoto_Demo_Fixtures::active_notice() : null;
			if ( is_array( $demo_note ) && ! empty( $demo_note['text'] ) ) { Wenpai_Admin_UI::notice( array( 'level' => $demo_note['level'], 'text' => $demo_note['text'] ) ); }
			switch ( $current ) {
				case 'gallery':
					WPPhoto_Admin_Gallery::render();
					break;
				case 'favicon':
					WPPhoto_Admin_Icons::render();
					break;
				case 'settings':
					WPPhoto_Admin_Settings::render( $settings );
					break;
				case 'toolbox':
					WPPhoto_Admin_Toolbox::render( $settings );
					break;
				case 'help':
					WPPhoto_Admin_Toolbox::render_help();
					break;
				case 'overview':
				default:
					WPPhoto_Admin_Overview::render();
					break;
			}
			Wenpai_Admin_Shell::close( $shell );
		}
	}
}
