<?php
/**
 * Tier-A wenpai-admin-ui v0.15.0, D-53/D-54 6-bus ecosystem contracts,
 * Favicon WCAG/SVG fidelity, `copy.md` zero-jargon & 2-4 char pill gate,
 * and `uninstall.php` standalone cleanup verification for WPPhoto.
 *
 * Included by `tests/smoke.php`.
 *
 * @package WPPhoto
 */

if ( ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/includes/class-wpphoto-icons-registry.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-wpcy-bridge.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-schema.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-gallery.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-icons.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-favicon.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-settings.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-toolbox.php';

$kit_stubs = '/Users/feibisi-studio/Projects/wenpai-admin-ui/tests/wp-stubs.php';
if ( ! is_file( $kit_stubs ) ) {
	return;
}

if ( ! defined( 'WPPHOTO_FILE' ) ) {
	define( 'WPPHOTO_FILE', dirname( __DIR__ ) . '/wpphoto.php' );
}
if ( ! defined( 'WPPHOTO_VERSION' ) ) {
	define( 'WPPHOTO_VERSION', '0.3.0-alpha' );
}

require_once $kit_stubs;
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-rest-gallery.php';
foreach ( array( 'icons', 'menu', 'ui', 'action', 'settings', 'tools', 'shell' ) as $wpphoto_kit_part ) {
	require_once dirname( __DIR__ ) . '/lib/wenpai-admin-ui/php/class-wenpai-admin-' . $wpphoto_kit_part . '.php';
}

if ( ! function_exists( 'plugin_basename' ) ) {
	function plugin_basename( $file ) {
		return basename( dirname( $file ) ) . '/' . basename( $file );
	}
}
if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $name ) {
		unset( $GLOBALS['wenpai_test_options'][ $name ] );
		return true;
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	$GLOBALS['wpphoto_test_filters'] = array();
	function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['wpphoto_test_filters'][ $tag ][ (int) $priority ][] = array( $callback, (int) $accepted_args );
		ksort( $GLOBALS['wpphoto_test_filters'][ $tag ] );
		return true;
	}
	function remove_filter( $tag, $callback, $priority = 10 ) {
		$p = (int) $priority;
		if ( empty( $GLOBALS['wpphoto_test_filters'][ $tag ][ $p ] ) ) {
			return false;
		}
		foreach ( $GLOBALS['wpphoto_test_filters'][ $tag ][ $p ] as $i => $item ) {
			if ( $item[0] === $callback ) {
				unset( $GLOBALS['wpphoto_test_filters'][ $tag ][ $p ][ $i ] );
				return true;
			}
		}
		return false;
	}
	function apply_filters( $tag, $value ) {
		if ( empty( $GLOBALS['wpphoto_test_filters'][ $tag ] ) ) {
			return $value;
		}
		$args = func_get_args();
		array_shift( $args );
		foreach ( $GLOBALS['wpphoto_test_filters'][ $tag ] as $list ) {
			foreach ( $list as $item ) {
				$slice   = array_slice( $args, 0, max( 1, $item[1] ) );
				$args[0] = call_user_func_array( $item[0], $slice );
			}
		}
		return $args[0];
	}
}
if ( ! function_exists( 'add_submenu_page' ) ) {
	function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {
		unset( $callback );
		$GLOBALS['_parent_pages'][ $menu_slug ]     = $parent_slug;
		$GLOBALS['submenu'][ $parent_slug ][]       = array( $menu_title, $capability, $menu_slug, $page_title );
		return $parent_slug . '_page_' . $menu_slug;
	}
}
if ( ! function_exists( 'remove_submenu_page' ) ) {
	function remove_submenu_page( $menu_slug, $submenu_slug ) {
		if ( empty( $GLOBALS['submenu'][ $menu_slug ] ) ) {
			return false;
		}
		foreach ( $GLOBALS['submenu'][ $menu_slug ] as $i => $row ) {
			if ( isset( $row[2] ) && $submenu_slug === $row[2] ) {
				unset( $GLOBALS['submenu'][ $menu_slug ][ $i ] );
				return $row;
			}
		}
		return false;
	}
}

// 17. Modular assets & vendored kit v0.15.0 verification.
wpphoto_smoke_assert(
	file_exists( dirname( __DIR__ ) . '/uninstall.php' )
		&& file_exists( dirname( __DIR__ ) . '/assets/css/wpphoto-admin.css' )
		&& file_exists( dirname( __DIR__ ) . '/assets/js/wpphoto-admin.js' )
		&& file_exists( dirname( __DIR__ ) . '/assets/js/wpphoto-gallery.js' )
		&& file_exists( dirname( __DIR__ ) . '/assets/js/wpphoto-favicon.js' )
		&& file_exists( dirname( __DIR__ ) . '/assets/js/wpphoto-toolbox.js' )
		&& '0.15.0' === trim( (string) file_get_contents( dirname( __DIR__ ) . '/lib/wenpai-admin-ui/VERSION' ) ),
	'All modular admin JS/CSS files, uninstall.php, and vendored wenpai-admin-ui v0.15.0 exist'
);

// 18. Standalone `uninstall.php` cleanup test (D-18: runs without kit classes).
update_option( 'wpphoto_settings', array( 'quality_pct' => 77 ) );
update_option( 'wpphoto_gallery_settings', array( 'default_variant' => 'preview_1280' ) );
update_option( 'wpphoto_motu_api_key', 'mp_live_1234567890abcdef' );
update_option( 'wpphoto_site_icon_meta', array( 'svg_file' => 'site-icon.svg' ) );
update_option( 'site_icon', 99 );
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', 'wpphoto/wpphoto.php' );
}
require dirname( __DIR__ ) . '/uninstall.php';
wpphoto_smoke_assert(
	null === get_option( 'wpphoto_settings', null )
		&& null === get_option( 'wpphoto_gallery_settings', null )
		&& null === get_option( 'wpphoto_motu_api_key', null )
		&& null === get_option( 'wpphoto_site_icon_meta', null )
		&& 99 === (int) get_option( 'site_icon', 0 ),
	'uninstall.php deletes all 4 WPPhoto options while preserving core WordPress site_icon'
);
update_option( 'site_icon', 0 );

// 19. Register bridge & admin hooks; verify D-54 `wenpai_site_diagnostics` and `wpcy_service_status`.
WPPhoto_WPCY_Bridge::register_hooks();
$diag_direct = apply_filters( 'wenpai_site_diagnostics', array() );
$diag_ui     = Wenpai_Admin_UI::site_diagnostics_collect();
$wpcy_status = apply_filters( 'wpcy_service_status', array(), array() );

wpphoto_smoke_assert(
	isset( $diag_direct['wpphoto'] )
		&& 'wpphoto' === $diag_direct['wpphoto']['slug']
		&& '文派图库' === $diag_direct['wpphoto']['label']
		&& 'WPPhoto' === $diag_direct['wpphoto']['plugin_name']
		&& '0.3.0-alpha' === $diag_direct['wpphoto']['version']
		&& false === strpos( $diag_direct['wpphoto']['summary'], 'site_icon' )
		&& ! empty( $diag_ui ),
	'D-54 wenpai_site_diagnostics reports wpphoto entry with clean jargon-free summary and integrates with Wenpai_Admin_UI::site_diagnostics_collect()'
);

wpphoto_smoke_assert(
	isset( $wpcy_status['motucloud'], $wpcy_status['wpphoto'] )
		&& '已接管' === $wpcy_status['motucloud']['pill']
		&& '打开设置' === $wpcy_status['motucloud']['action_label']
		&& false !== strpos( $wpcy_status['motucloud']['action_url'], 'page=wpphoto' ),
	'wpcy_service_status populates motucloud & wpphoto keys with 已接管 pill and 打开设置 canonical link'
);

// 20. Menu registration (`Wenpai_Admin_Menu::register`) standalone `upload.php` vs grouped `bisheng`.
if ( ! function_exists( 'add_media_page' ) ) {
	function add_media_page( $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {
		return add_submenu_page( 'upload.php', $page_title, $menu_title, $capability, $menu_slug, $callback );
	}
}
WPPhoto_Admin::register_menu();
wpphoto_smoke_assert(
	Wenpai_Admin_Menu::owns_page( 'wpphoto' )
		&& isset( $GLOBALS['_parent_pages']['wpphoto'] )
		&& 'upload.php' === $GLOBALS['_parent_pages']['wpphoto']
		&& false !== strpos( WPPhoto_Admin::tab_url( 'gallery' ), 'upload.php?page=wpphoto' ),
	'Standalone menu registers via Wenpai_Admin_Menu::register() and mounts under upload.php'
);

$suite_cb = static function ( $parent, $slug ) {
	return 'wpphoto' === $slug ? 'bisheng' : $parent;
};
add_filter( 'wenpai_admin_ui_suite_parent_slug', $suite_cb, 10, 2 );
WPPhoto_Admin::register_menu();
wpphoto_smoke_assert(
	isset( $GLOBALS['_parent_pages']['wpphoto'] )
		&& 'bisheng' === $GLOBALS['_parent_pages']['wpphoto']
		&& false !== strpos( WPPhoto_Admin::tab_url( 'settings' ), 'admin.php?page=wpphoto' ),
	'Grouped suite menu mounts under bisheng and resolves admin.php?page=wpphoto via Wenpai_Admin_Menu::plugin_url()'
);
remove_filter( 'wenpai_admin_ui_suite_parent_slug', $suite_cb, 10 );
WPPhoto_Admin::register_menu();

// 21. D-53 single-link footer & `wenpai_plugin_display` `hide_links` white-label contract.
$shell_default = WPPhoto_Admin::shell_args( 'gallery' );
ob_start();
Wenpai_Admin_Shell::open( $shell_default );
Wenpai_Admin_Shell::close( $shell_default );
$default_chrome = (string) ob_get_clean();
$footer_pos     = strpos( $default_chrome, '<footer' );
$default_footer = false !== $footer_pos ? substr( $default_chrome, $footer_pos ) : '';

wpphoto_smoke_assert(
	array( '图库', '图标', '设置', '工具' ) === array_column( $shell_default['tabs'], 'label' )
		&& 'bare' === $shell_default['row_icon_style']
		&& empty( $shell_default['footer_links'] )
		&& 1 === substr_count( $default_footer, '<a ' )
		&& false !== strpos( $default_footer, '>使用文档<' )
		&& false === strpos( $default_footer, '墨图图库' ),
	'D-53 footer renders strictly ONE link (使用文档) and drops duplicate 墨图图库 link'
);

$wl_hide_cb = static function ( $meta, $slug ) {
	if ( 'wpphoto' !== $slug ) {
		return $meta;
	}
	$meta['brand']      = '客户图库';
	$meta['hide_links'] = true;
	return $meta;
};
add_filter( 'wenpai_plugin_display', $wl_hide_cb, 10, 2 );
$wl_meta   = WPPhoto_WPCY_Bridge::display_meta();
$wl_shell  = WPPhoto_Admin::shell_args( 'gallery' );
ob_start();
Wenpai_Admin_Shell::open( $wl_shell );
WPPhoto_Admin_Toolbox::render_help();
Wenpai_Admin_Shell::close( $wl_shell );
$wl_html       = (string) ob_get_clean();
$wl_footer_pos = strpos( $wl_html, '<footer' );
$wl_footer     = false !== $wl_footer_pos ? substr( $wl_html, $wl_footer_pos ) : '';

wpphoto_smoke_assert(
	'客户图库' === $wl_meta['brand']
		&& '' === $wl_meta['docs_url']
		&& '' === $wl_meta['feedback_url']
		&& true === $wl_meta['whitelabel']
		&& 0 === substr_count( $wl_footer, '<a ' )
		&& false === strpos( $wl_html, 'cyberforums.com' )
		&& false === strpos( $wl_html, 'wpcy.com/document' ),
	'hide_links=true white-label leaves right footer completely blank and suppresses official feedback/docs links'
);
remove_filter( 'wenpai_plugin_display', $wl_hide_cb, 10 );

// 22. Favicon composite SVG (`4 shapes × 3 backgrounds` + stroke) & true WCAG 2.1 contrast math.
$icons          = WPPhoto_Admin_Favicon::starter_icons();
$shield_grad    = WPPhoto_Admin_Favicon::build_composite_svg( $icons[0]['path'], 'shield', 'gradient', '#3858E9', 22, true, 512 );
$sanitized_comp = WPPhoto_SVG_Sanitizer::sanitize( $shield_grad );
$wcag_blue      = WPPhoto_Admin_Favicon::wcag_contrast_summary( '#3858E9' );
$wcag_dark      = WPPhoto_Admin_Favicon::wcag_contrast_summary( '#1E1E1E' );

wpphoto_smoke_assert(
	is_string( $sanitized_comp )
		&& false !== strpos( $sanitized_comp, 'linearGradient' )
		&& false !== strpos( $sanitized_comp, 'M256 20 L460 92' )
		&& false !== strpos( $sanitized_comp, 'stroke-width="14"' )
		&& '5.6:1' === $wcag_blue['ratio']
		&& '对比达标' === $wcag_blue['pill']
		&& '极高对比' === $wcag_dark['pill'],
	'Favicon shield + gradient + stroke SVG passes WPPhoto_SVG_Sanitizer and computes true WCAG 2.1 contrast (5.6:1 对比达标, not fake AAA 7.4:1)'
);

// 23. Render all 8 Tier-A admin views and audit zero jargon, zero inline style=, zero A · B titles, 2-4 char pills, and multicheck zero-checked disclosures.
WPPhoto_Admin::register_plugin_links();
$basename     = plugin_basename( WPPHOTO_FILE );
$action_links = implode( ' ', apply_filters( 'plugin_action_links_' . $basename, array( '<a href="#">停用</a>' ) ) );
$row_meta     = implode( ' ', apply_filters( 'plugin_row_meta', array(), $basename ) );
$img_post     = (object) array( 'ID' => 77, 'post_mime_type' => 'image/png' );
$row_actions  = WPPhoto_WPCY_Bridge::filter_media_row_actions( array(), $img_post );

wpphoto_smoke_assert(
	false !== strpos( $action_links, '>设置<' )
		&& false !== strpos( $action_links, '>图库<' )
		&& false !== strpos( $row_meta, '>使用文档<' )
		&& isset( $row_actions['wpphoto_set_favicon'] ),
	'register_plugin_links and media_row_actions register standardized links cleanly'
);

$render_cases  = array(
	array( 'tab' => 'gallery', 'mode' => '', 'section' => '', 'view' => '' ),
	array( 'tab' => 'favicon', 'mode' => '', 'section' => '', 'view' => 'library' ),
	array( 'tab' => 'favicon', 'mode' => '', 'section' => '', 'view' => 'favicon' ),
	array( 'tab' => 'settings', 'mode' => 'simple', 'section' => '', 'view' => '' ),
	array( 'tab' => 'settings', 'mode' => 'advanced', 'section' => 'gallery', 'view' => '' ),
	array( 'tab' => 'settings', 'mode' => 'advanced', 'section' => 'preupload', 'view' => '' ),
	array( 'tab' => 'settings', 'mode' => 'advanced', 'section' => 'security', 'view' => '' ),
	array( 'tab' => 'toolbox', 'mode' => '', 'section' => '', 'view' => '' ),
	array( 'tab' => 'help', 'mode' => '', 'section' => '', 'view' => '' ),
);
$banned_tokens = array(
	'wp_head',
	'wp_site_icon',
	'wp_image_editor_supports',
	'/wp-json/wpphoto/v1/site-icon',
	'DOMDocument',
	'本地 Canvas',
	'无损',
	'AAA 7.4:1',
	'站内已激活',
	'站内启动',
);

foreach ( $render_cases as $rc ) {
	$_GET['tab'] = $rc['tab'];
	if ( '' !== $rc['mode'] ) {
		$_GET['mode'] = $rc['mode'];
	} else {
		unset( $_GET['mode'] );
	}
	if ( '' !== $rc['section'] ) {
		$_GET['section'] = $rc['section'];
	} else {
		unset( $_GET['section'] );
	}
	if ( '' !== $rc['view'] ) {
		$_GET['view'] = $rc['view'];
	} else {
		unset( $_GET['view'] );
	}

	ob_start();
	WPPhoto_Admin::render_page();
	$rendered = (string) ob_get_clean();
	$label    = $rc['tab'] . ( '' !== $rc['mode'] ? ':' . $rc['mode'] : '' ) . ( '' !== $rc['section'] ? '/' . $rc['section'] : '' );

	$prose_part = $rendered;
	$aff_pos    = strpos( $prose_part, '文派生态协同插件' );
	if ( false !== $aff_pos ) {
		$prose_part = substr( $prose_part, 0, $aff_pos );
	}

	$token_hit = '';
	foreach ( $banned_tokens as $bt ) {
		if ( false !== strpos( $rendered, $bt ) ) {
			$token_hit = $bt;
			break;
		}
	}
	if ( '' === $token_hit && 'help' !== $rc['tab'] && false !== strpos( $rendered, 'WENPAI_OFFLINE_MODE' ) ) {
		$token_hit = 'WENPAI_OFFLINE_MODE';
	}

	$pill_ok = true;
	if ( preg_match_all( '/<span[^>]*class="[^"]*\bpill\b[^"]*"[^>]*>(.*?)<\/span>/su', $prose_part, $pm ) ) {
		foreach ( $pm[1] as $raw_pill ) {
			$ptxt = trim( html_entity_decode( strip_tags( $raw_pill ), ENT_QUOTES, 'UTF-8' ) );
			$plen = function_exists( 'mb_strlen' ) ? mb_strlen( $ptxt, 'UTF-8' ) : strlen( $ptxt );
			if ( '' !== $ptxt && ( $plen < 2 || $plen > 4 ) ) {
				$pill_ok = false;
			}
		}
	}

	$title_ok = true;
	if ( preg_match_all( '/<h[123][^>]*>(.*?)<\/h[123]>/su', $prose_part, $hm ) ) {
		foreach ( $hm[1] as $raw_h ) {
			$htxt = trim( html_entity_decode( strip_tags( $raw_h ), ENT_QUOTES, 'UTF-8' ) );
			if ( false !== strpos( $htxt, ' · ' ) ) {
				$title_ok = false;
			}
		}
	}

	wpphoto_smoke_assert(
		false !== strpos( $rendered, 'wenpai-app' )
			&& false === strpos( $rendered, 'style="' )
			&& '' === $token_hit
			&& $pill_ok
			&& $title_ok,
		"Rendered view '{$label}' passes zero inline style=, zero banned jargon, zero 'A · B' titles, and 2-4 char pills"
	);

	if ( 'favicon' === $rc['tab'] && 'favicon' === $rc['view'] ) {
		wpphoto_smoke_assert(
			false !== strpos( $rendered, 'wenpai-color-capsule' )
				&& false !== strpos( $rendered, 'wpphoto-favicon-padding' )
				&& false !== strpos( $rendered, '5.6:1' ),
			'Favicon studio subview renders standard .wenpai-color-capsule, padding slider, and live 5.6:1 WCAG ratio'
		);
	}
	if ( 'favicon' === $rc['tab'] && 'library' === $rc['view'] ) {
		wpphoto_smoke_assert(
			false !== strpos( $rendered, 'data-wpphoto-icons-library' )
				&& false !== strpos( $rendered, 'data-wpphoto-pack="lucide"' ),
			'Icons library subview renders WP 7.2 pack registry and on-demand icon search'
		);
	}
	if ( 'settings' === $rc['tab'] && 'advanced' === $rc['mode'] && 'preupload' === $rc['section'] ) {
		wpphoto_smoke_assert(
			2 === substr_count( $rendered, '全不勾选时' )
				&& false !== strpos( $rendered, 'data-wenpai-depends-on="wpphoto_settings[preupload_max_edge]"' )
				&& false !== strpos( $rendered, 'data-wenpai-groups' ),
			'Advanced settings renders explicit 全不勾选时 disclosures on both multicheck fields and depends_on attributes'
		);
	}
	if ( 'toolbox' === $rc['tab'] ) {
		wpphoto_smoke_assert(
			false === strpos( $rendered, 'data-wpphoto-toolbox' )
				&& false !== strpos( $rendered, 'https://motucloud.com/tuya/?from=wpphoto' ),
			'Toolbox tab acts as WPCY traffic gate with direct motucloud.com links when WPCY is inactive'
		);
	}
}
unset( $_GET['tab'], $_GET['mode'], $_GET['section'] );

// 24. Cross-section save safety: saving `gallery` section preserves `preupload` & `security` fields.
$settings_inst = WPPhoto_Admin::register_settings();
update_option(
	WPPhoto_Admin::OPTION_KEY,
	array(
		'default_variant'      => 'preview_1920',
		'commercial_safe_only' => true,
		'cybercdn_reveal'      => true,
		'include_attribution'  => true,
		'reuse_existing'       => true,
		'preupload_max_edge'   => true,
		'max_edge_px'          => 1920,
		'quality_pct'          => 75,
		'preupload_watermark'  => true,
		'watermark_text'       => '自定义水印',
		'watermark_mode'       => 'tile',
		'svg_upload_enabled'   => true,
		'svg_allowed_roles'    => array( 'administrator', 'editor' ),
		'shortcut_admin_bar'   => true,
	)
);
$tab_html  = $settings_inst->tab_input_html( 'gallery' );
$tab_nonce = '';
if ( preg_match( '/name="[^"]*\[__wenpai_tab_nonce\]"\s+value="([^"]+)"/', $tab_html, $nm ) ) {
	$tab_nonce = $nm[1];
}
$saved_gal = $settings_inst->sanitize(
	array(
		Wenpai_Admin_Settings::TAB_KEY       => 'gallery',
		Wenpai_Admin_Settings::TAB_NONCE_KEY => $tab_nonce,
		'default_variant'                    => 'preview_1280',
		'commercial_safe_only'               => '1',
		'cybercdn_reveal'                    => '1',
		'include_attribution'                => '1',
		'reuse_existing'                     => '1',
		'api_motuicons'                      => '1',
		'api_cravatar_probe'                 => '1',
	)
);
wpphoto_smoke_assert(
	'preview_1280' === $saved_gal['default_variant']
		&& 1920 === (int) $saved_gal['max_edge_px']
		&& 75 === (int) $saved_gal['quality_pct']
		&& '自定义水印' === $saved_gal['watermark_text']
		&& true === (bool) $saved_gal['shortcut_admin_bar']
		&& array( 'administrator', 'editor' ) === $saved_gal['svg_allowed_roles'],
	'Saving advanced ?section=gallery preserves all preupload and security settings without resetting to defaults'
);

// 25. WP 7.2 Icons API SVG normalizer (`<g>`, `<line>`, `<polyline>`, `<ellipse>` -> `<path>`).
$raw_wp72_svg  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><g stroke-width="2"><line x1="2" y1="2" x2="22" y2="22"/><polyline points="4 12 10 18 20 6"/><ellipse cx="12" cy="12" rx="6" ry="4"/></g></svg>';
$norm_wp72_svg = WPPhoto_Icons_Registry::normalize_svg_for_wp_core( $raw_wp72_svg );
wpphoto_smoke_assert(
	'' !== $norm_wp72_svg
		&& false === stripos( $norm_wp72_svg, '<line' )
		&& false === stripos( $norm_wp72_svg, '<polyline' )
		&& false === stripos( $norm_wp72_svg, '<ellipse' )
		&& false === stripos( $norm_wp72_svg, '<g' )
		&& substr_count( $norm_wp72_svg, '<path' ) >= 3,
	'WP 7.2 SVG normalizer flattens <g> and converts <line>/<polyline>/<ellipse> to <path>'
);

// 26. Tiered daily quota (5 standalone / 15 WPCY / 200 API key), WPCY unlocked toolbox, and WPSSS 3-state synergy.
delete_option( WPPhoto_Motu_Client::OPTION_API_KEY );
delete_option( WPPhoto_Quota::OPTION_QUOTA_STATE );
$q_free = WPPhoto_Motu_Client::get_quota_snapshot();
$wpcy_on_cb = static function () {
	return true;
};
add_filter( 'wpphoto_is_wpcy_active', $wpcy_on_cb );
$q_wpcy = WPPhoto_Motu_Client::get_quota_snapshot();
$_GET['tab'] = 'toolbox';
ob_start();
WPPhoto_Admin::render_page();
$tb_wpcy_html = (string) ob_get_clean();
unset( $_GET['tab'] );
remove_filter( 'wpphoto_is_wpcy_active', $wpcy_on_cb );

update_option( WPPhoto_Motu_Client::OPTION_API_KEY, 'mp_live_1234567890abcdef12345678' );
$q_key = WPPhoto_Motu_Client::get_quota_snapshot();
delete_option( WPPhoto_Motu_Client::OPTION_API_KEY );

$wpsss_st  = WPPhoto_WPCY_Bridge::wpsss_status();
$quota_row = WPPhoto_WPCY_Bridge::filter_wpcy_quota_items( array() );
wpphoto_smoke_assert(
	5 === (int) $q_free['daily_cap']
		&& 15 === (int) $q_wpcy['daily_cap']
		&& 200 === (int) $q_key['daily_cap']
		&& false !== strpos( $tb_wpcy_html, 'data-wpphoto-toolbox' )
		&& false !== strpos( $tb_wpcy_html, 'https://motucloud.com/tuya/?from=wpphoto' )
		&& 'uninstalled' === $wpsss_st['state']
		&& ! empty( $quota_row[0]['slug'] )
		&& 'wpphoto' === $quota_row[0]['slug'],
	'Tiered 5/15/200 quota, WPCY unlocked toolbox with online links, WPSSS 3-state status, and wpcy_quota_items all work'
);
