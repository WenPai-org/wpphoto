<?php
/**
 * Standalone PHP CLI smoke test for WPPhoto (no WordPress installation required).
 *
 * Usage:
 *   php tests/smoke.php
 *
 * Verifies:
 * 1. WPPhoto_SVG_Sanitizer blocks XSS vectors (<script>, onload=, javascript: href,
 *    <foreignObject>, <iframe>, <object>, <embed>, CSS javascript:, data:text/html, XXE).
 * 2. WPPhoto_SVG_Sanitizer preserves clean valid vector SVG markup.
 * 3. Public PHP interop API functions (`includes/api.php`) work cleanly.
 *
 * @package WPPhoto
 */

define( 'WPPHOTO_TESTING', true );

require_once dirname( __DIR__ ) . '/includes/api.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-svg-sanitizer.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-svg-upload.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-motu-mapper.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-motu-client.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-media-importer.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-cybercdn-reveal.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-preupload.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-editor-picker.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-updater.php';

$passed = 0;
$failed = 0;

/**
 * Simple assertion helper.
 *
 * @param bool   $cond    Condition.
 * @param string $message Assertion label.
 * @return void
 */
function wpphoto_smoke_assert( $cond, $message ) {
	global $passed, $failed;
	if ( $cond ) {
		$passed++;
		echo "PASS: {$message}\n";
	} else {
		$failed++;
		fwrite( STDERR, "FAIL: {$message}\n" );
	}
}

// 1. Block <script> tag.
$xss_script = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><script>alert(1)</script><circle cx="12" cy="12" r="8"/></svg>';
$res_script = WPPhoto_SVG_Sanitizer::sanitize( $xss_script );
wpphoto_smoke_assert(
	is_string( $res_script )
		&& false === stripos( $res_script, '<script' )
		&& false === stripos( $res_script, 'alert(1)' )
		&& false !== strpos( $res_script, '<circle' ),
	'Sanitizer strips <script> payload while keeping safe <circle>'
);

// 2. Block onload= / onclick= event attributes.
$xss_event = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)" viewBox="0 0 24 24"><rect x="2" y="2" width="20" height="20" onclick="evil()"/></svg>';
$res_event = WPPhoto_SVG_Sanitizer::sanitize( $xss_event );
wpphoto_smoke_assert(
	is_string( $res_event )
		&& false === stripos( $res_event, 'onload' )
		&& false === stripos( $res_event, 'onclick' )
		&& false !== strpos( $res_event, '<rect' ),
	'Sanitizer strips onload= and onclick= event handlers'
);

// 3. Block javascript: in href / xlink:href.
$xss_href = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 24 24"><use href="javascript:alert(1)" xlink:href="javascript:alert(2)"/><use href="#safe-icon"/></svg>';
$res_href = WPPhoto_SVG_Sanitizer::sanitize( $xss_href );
wpphoto_smoke_assert(
	is_string( $res_href )
		&& false === stripos( $res_href, 'javascript:' )
		&& false !== strpos( $res_href, '#safe-icon' ),
	'Sanitizer blocks javascript: href/xlink:href and preserves internal #fragment'
);

// 4. Block <foreignObject>, <iframe>, <object>, <embed>.
$xss_embed = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
	. '<foreignObject width="100" height="100"><body xmlns="http://www.w3.org/1999/xhtml"><iframe src="https://evil.test"></iframe></body></foreignObject>'
	. '<iframe src="javascript:alert(1)"></iframe>'
	. '<object data="evil.swf"></object>'
	. '<embed src="evil.swf"/>'
	. '<path d="M4 12h16"/>'
	. '</svg>';
$res_embed = WPPhoto_SVG_Sanitizer::sanitize( $xss_embed );
wpphoto_smoke_assert(
	is_string( $res_embed )
		&& false === stripos( $res_embed, 'foreignObject' )
		&& false === stripos( $res_embed, '<iframe' )
		&& false === stripos( $res_embed, '<object' )
		&& false === stripos( $res_embed, '<embed' )
		&& false !== strpos( $res_embed, 'M4 12h16' ),
	'Sanitizer blocks <foreignObject>, <iframe>, <object>, and <embed>'
);

// 5. Block data:text/html and unsafe style CSS expressions (both valid XML and malformed XML).
$xss_style = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
	. '<rect x="0" y="0" width="24" height="24" style="background:url(data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==)" fill="url(javascript:alert(1))"/>'
	. '</svg>';
$res_style = WPPhoto_SVG_Sanitizer::sanitize( $xss_style );
wpphoto_smoke_assert(
	is_string( $res_style )
		&& false === stripos( $res_style, 'data:text/html' )
		&& false === stripos( $res_style, 'javascript:' )
		&& false !== strpos( $res_style, '<rect' ),
	'Sanitizer blocks data:text/html and javascript: in style/fill attributes'
);

$xss_malformed = '<svg xmlns="http://www.w3.org/2000/svg"><rect style="background:url(data:text/html,<script>alert(1)</script>)"/></svg>';
wpphoto_smoke_assert(
	false === WPPhoto_SVG_Sanitizer::sanitize( $xss_malformed ),
	'Sanitizer rejects malformed XML containing raw <script> inside attribute'
);

// 6. Block DOCTYPE / ENTITY XXE payload.
$xss_xxe = '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M2 2h20"/></svg>';
$res_xxe = WPPhoto_SVG_Sanitizer::sanitize( $xss_xxe );
wpphoto_smoke_assert(
	is_string( $res_xxe )
		&& false === stripos( $res_xxe, 'DOCTYPE' )
		&& false === stripos( $res_xxe, 'ENTITY' )
		&& false !== strpos( $res_xxe, 'M2 2h20' ),
	'Sanitizer strips DOCTYPE/ENTITY declarations before parsing'
);

// 7. Reject non-SVG root.
$bad_root = '<html><body><script>alert(1)</script></body></html>';
wpphoto_smoke_assert(
	false === WPPhoto_SVG_Sanitizer::sanitize( $bad_root ),
	'Sanitizer rejects non-<svg> root document'
);

// 8. Preserve valid gradient + path + circle SVG.
$valid_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
	. '<defs><linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">'
	. '<stop offset="0%" stop-color="#3858e9"/><stop offset="100%" stop-color="#2c47c5"/>'
	. '</linearGradient></defs>'
	. '<rect x="2" y="2" width="60" height="60" rx="14" fill="url(#bg)"/>'
	. '<path d="M20 32h24" stroke="#ffffff" stroke-width="4" stroke-linecap="round"/>'
	. '</svg>';
$res_valid = WPPhoto_SVG_Sanitizer::sanitize( $valid_svg );
wpphoto_smoke_assert(
	is_string( $res_valid )
		&& false !== strpos( $res_valid, 'linearGradient' )
		&& false !== strpos( $res_valid, 'url(#bg)' )
		&& false !== strpos( $res_valid, 'M20 32h24' )
		&& false !== strpos( $res_valid, 'viewBox="0 0 64 64"' ),
	'Sanitizer preserves valid SVG gradients, shapes, and attributes'
);

// 9. Public interop API smoke checks.
wpphoto_smoke_assert( true === wpphoto_is_available(), 'wpphoto_is_available() returns true' );
wpphoto_smoke_assert( true === wpphoto_supports( 'site_icon' ), 'wpphoto_supports("site_icon") returns true' );
wpphoto_smoke_assert( true === wpphoto_supports( 'svg_sanitize' ), 'wpphoto_supports("svg_sanitize") returns true' );
wpphoto_smoke_assert( true === wpphoto_supports( 'motuphotos_search' ), 'wpphoto_supports("motuphotos_search") returns true' );
wpphoto_smoke_assert( true === wpphoto_supports( 'motuphotos_import' ), 'wpphoto_supports("motuphotos_import") returns true' );
wpphoto_smoke_assert( false === wpphoto_supports( 'unknown_feature_xyz' ), 'wpphoto_supports() returns false for unknown feature' );
wpphoto_smoke_assert( false === wpphoto_is_wpcy_active(), 'wpphoto_is_wpcy_active() returns false in standalone CLI' );
wpphoto_smoke_assert( false === wpphoto_is_toolbox_active(), 'wpphoto_is_toolbox_active() returns false when WPCY inactive' );
wpphoto_smoke_assert( is_bool( wpphoto_host_supports_webp() ), 'wpphoto_host_supports_webp() returns boolean' );

// 10. MotuPhotos client slug validation, SSRF host allowlist, search URL, and 18D attachment metadata mapping.
wpphoto_smoke_assert(
	'ed-w6-dune-s-curve' === WPPhoto_Motu_Client::sanitize_slug( ' ED-W6-Dune-S-Curve ' ),
	'WPPhoto_Motu_Client::sanitize_slug normalizes valid slug'
);
wpphoto_smoke_assert(
	'' === WPPhoto_Motu_Client::sanitize_slug( '../etc/passwd' ),
	'WPPhoto_Motu_Client::sanitize_slug rejects path traversal'
);
wpphoto_smoke_assert(
	true === WPPhoto_Motu_Client::is_allowed_download_host( 'https://photos.motucloud.com/api/v1/media/preview/preview/test.webp' ),
	'Download host allowlist permits https://photos.motucloud.com'
);
wpphoto_smoke_assert(
	true === WPPhoto_Motu_Client::is_allowed_download_host( 'https://pub-123.r2.cloudflarestorage.com/orig.jpg' ),
	'Download host allowlist permits Cloudflare R2 HTTPS bucket'
);
wpphoto_smoke_assert(
	false === WPPhoto_Motu_Client::is_allowed_download_host( 'http://photos.motucloud.com/insecure.webp' ),
	'Download host allowlist rejects plaintext HTTP'
);
wpphoto_smoke_assert(
	false === WPPhoto_Motu_Client::is_allowed_download_host( 'https://169.254.169.254/latest/meta-data/' ),
	'Download host allowlist blocks cloud metadata SSRF'
);
wpphoto_smoke_assert(
	false === WPPhoto_Motu_Client::is_allowed_download_host( 'https://evil.example.com/payload.webp' ),
	'Download host allowlist blocks untrusted external domains'
);
$search_url = WPPhoto_Motu_Client::build_search_url(
	array(
		'q'      => '极简建筑',
		'aspect' => '16:9',
		'tone'   => 'dark',
		'limit'  => 12,
	),
	'https://photos.motucloud.com'
);
wpphoto_smoke_assert(
	false !== strpos( $search_url, '/api/v1/photos/semantic-search?' ) && false !== strpos( $search_url, 'aspect=16%3A9' ),
	'build_search_url routes keyword queries to /api/v1/photos/semantic-search with aspect'
);
$sample_asset = array(
	'slug'      => 'ed-w6-dune-s-curve-amber-shadow-sky',
	'titleZh'   => '极简S形琥珀沙脊与苍穹',
	'shortUrl'  => 'https://motu.cc/p12345',
	'motuIndex' => 9.5,
	'palette'   => array( '#C88A3B', '#141820', 'bad-hex' ),
	'license'   => array(
		'spdxId'          => 'CC-BY-4.0',
		'shortLabel'      => 'CC BY 4.0',
		'attributionText' => 'Dietmar Rabich (CC-BY-SA-4.0) · Wikimedia Commons (https://commons.wikimedia.org/wiki/File:Demo.jpg)',
	),
	'aiMeta'    => array(
		'altTextZh'      => '清晨低角度侧光照亮的大漠S形沙丘曲线',
		'descriptionZh'  => '极简几何风大漠沙丘，冷暖高对比构图。',
		'objectPosition' => '50% 35%',
	),
);
$expected_page = 'https://photos.motucloud.com/photo/ed-w6-dune-s-curve-amber-shadow-sky';
$expected_attr = '来源：墨图图库（CC BY 4.0） ' . $expected_page;
$meta_with_attr = WPPhoto_Motu_Client::extract_attachment_metadata( $sample_asset, array( 'include_attribution' => true ) );
wpphoto_smoke_assert(
	'极简S形琥珀沙脊与苍穹' === $meta_with_attr['title']
		&& '清晨低角度侧光照亮的大漠S形沙丘曲线' === $meta_with_attr['alt']
		&& $expected_attr === $meta_with_attr['caption']
		&& $expected_page === $meta_with_attr['short_url']
		&& false === stripos( $meta_with_attr['caption'], 'wikimedia' )
		&& false === stripos( $meta_with_attr['caption'], 'wikipedia' )
		&& '50% 35%' === $meta_with_attr['object_position']
		&& 2 === count( $meta_with_attr['palette'] ),
	'extract_attachment_metadata maps title, alt, MotuCloud Photos attribution (zero wiki URLs), description, focal point, and valid hex palette'
);
$meta_no_attr = WPPhoto_Motu_Client::extract_attachment_metadata( $sample_asset, array( 'include_attribution' => false ) );
wpphoto_smoke_assert(
	'' === $meta_no_attr['caption'] && $expected_attr === $meta_no_attr['attribution'] && $expected_page === $meta_no_attr['short_url'],
	'extract_attachment_metadata respects include_attribution=false while preserving MotuCloud provenance meta'
);
wpphoto_smoke_assert(
	'mp_live_1234…cdef' === WPPhoto_Motu_Client::mask_api_key( 'mp_live_1234567890abcdef' ),
	'mask_api_key masks middle characters safely'
);

// 11. v0.3.0 MotuPhotos v0.45-v0.48 parity: 1920px preview, motu- prefix, commercialSafe/use/sort, picker config.
wpphoto_smoke_assert( true === wpphoto_supports( 'cybercdn_reveal' ), 'wpphoto_supports("cybercdn_reveal") returns true' );
wpphoto_smoke_assert( true === wpphoto_supports( 'motuphotos_embed_picker' ), 'wpphoto_supports("motuphotos_embed_picker") returns true' );
wpphoto_smoke_assert( true === wpphoto_supports( 'motuphotos_1920_preview' ), 'wpphoto_supports("motuphotos_1920_preview") returns true' );
$default_settings = WPPhoto_Motu_Client::get_settings();
wpphoto_smoke_assert(
	'preview_1280' === $default_settings['default_variant']
		&& true === $default_settings['commercial_safe_only']
		&& true === $default_settings['cybercdn_reveal'],
	'Default settings enable preview_1280, commercial_safe_only, and cybercdn_reveal'
);
wpphoto_smoke_assert(
	'motu-alpine-dawn-1920.webp' === WPPhoto_Motu_Client::build_download_filename( 'alpine-dawn', 'webp', '1920' ),
	'build_download_filename prepends motu- prefix cleanly'
);
wpphoto_smoke_assert(
	'motu-cn-lantern-1920.webp' === WPPhoto_Motu_Client::build_download_filename( 'motu-cn-lantern', 'webp', '1920' ),
	'build_download_filename does not duplicate existing motu- prefix'
);
wpphoto_smoke_assert(
	'https://photos.motucloud.com/api/v1/media/preview/preview/abc.webp?v=1920' === WPPhoto_Motu_Client::resolve_preview_url( 'https://photos.motucloud.com/api/v1/media/preview/preview/abc.webp', 'preview_1920' ),
	'resolve_preview_url appends ?v=1920 for preview_1920 variant'
);
$v045_search_url = WPPhoto_Motu_Client::build_search_url(
	array(
		'commercialSafe' => true,
		'use'            => 'web_hero',
		'sort'           => 'fit',
		'minIndex'       => 8.5,
	),
	'https://photos.motucloud.com'
);
wpphoto_smoke_assert(
	false !== strpos( $v045_search_url, 'commercialSafe=1' )
		&& false !== strpos( $v045_search_url, 'use=web_hero' )
		&& false !== strpos( $v045_search_url, 'sort=fit' )
		&& false !== strpos( $v045_search_url, 'minIndex=8.5' ),
	'build_search_url encodes commercialSafe, use, sort, and minIndex parameters'
);
$picker_cfg = WPPhoto_Motu_Client::build_picker_config( array( 'use' => 'article_cover', 'theme' => 'light' ) );
wpphoto_smoke_assert(
	false !== strpos( $picker_cfg['picker_url'], '/embed/picker?' )
		&& false !== strpos( $picker_cfg['picker_url'], 'commercialSafe=1' )
		&& false !== strpos( $picker_cfg['picker_url'], 'use=article_cover' )
		&& false !== strpos( $picker_cfg['sdk_url'], '/embed/motu-picker.js' )
		&& false !== strpos( $picker_cfg['catalog_index_url'], '/api/v1/catalog-index' ),
	'build_picker_config returns live embed picker, SDK, and catalog-index URLs'
);

// 12. CyberCDN Scheme A progressive reveal renderer & self-hosted SVG assets (moved to assets/frontend/, zero inline style=).
wpphoto_smoke_assert(
	file_exists( dirname( __DIR__ ) . '/assets/brand/cybercdn-wordmark.svg' )
		&& file_exists( dirname( __DIR__ ) . '/assets/brand/cybercdn-wordmark-dark.svg' )
		&& file_exists( dirname( __DIR__ ) . '/assets/frontend/cybercdn-reveal.css' )
		&& file_exists( dirname( __DIR__ ) . '/assets/frontend/cybercdn-reveal.js' )
		&& ! file_exists( dirname( __DIR__ ) . '/assets/css/cybercdn-reveal.css' )
		&& ! file_exists( dirname( __DIR__ ) . '/assets/js/cybercdn-reveal.js' ),
	'Self-hosted CyberCDN Scheme A SVGs and frontend CSS/JS assets exist under assets/frontend/'
);
$raw_big_img = '<img src="https://example.test/hero.webp" alt="Hero" class="wp-image-42" width="1920" height="1080" />';
$wrapped_big = WPPhoto_CyberCDN_Reveal::wrap_image_html(
	$raw_big_img,
	array(
		'thumb_url' => 'https://example.test/hero-thumb.webp',
		'width'     => 1920,
		'height'    => 1080,
		'bg_color'  => '#1E293B',
	)
);
wpphoto_smoke_assert(
	false !== strpos( $wrapped_big, 'wpphoto-cdn-reveal' )
		&& false !== strpos( $wrapped_big, 'wpphoto-cdn-hd' )
		&& false !== strpos( $wrapped_big, 'cybercdn-wordmark.svg' )
		&& false !== strpos( $wrapped_big, 'data-wpphoto-aspect="1920/1080"' )
		&& false !== strpos( $wrapped_big, 'data-wpphoto-bg="#1E293B"' )
		&& false === strpos( $wrapped_big, 'style="' ),
	'CyberCDN reveal wraps >=420px image with data-wpphoto-aspect/bg attributes and ZERO inline style='
);
$raw_small_img = '<img src="https://example.test/avatar.webp" width="120" height="120" />';
wpphoto_smoke_assert(
	$raw_small_img === WPPhoto_CyberCDN_Reveal::wrap_image_html( $raw_small_img, array( 'width' => 120, 'height' => 120 ) ),
	'CyberCDN reveal strictly skips small thumbnails (<420px)'
);
$wrapped_light = WPPhoto_CyberCDN_Reveal::wrap_image_html(
	'<img src="https://example.test/unsized-hero.webp" alt="Unsized" class="wp-image-77" />',
	array(
		'thumb_url'     => 'https://example.test/unsized-thumb.webp',
		'width'         => 1200,
		'height'        => 800,
		'light_surface' => true,
	)
);
wpphoto_smoke_assert(
	false !== strpos( $wrapped_light, 'is-light-surface' )
		&& false !== strpos( $wrapped_light, 'cybercdn-wordmark-dark.svg' )
		&& false !== strpos( $wrapped_light, 'width="1200"' )
		&& false !== strpos( $wrapped_light, 'height="800"' )
		&& 3 === substr_count( $wrapped_light, 'decoding="async"' ),
	'CyberCDN reveal switches to dark wordmark and backfills width/height + decoding="async" on all 3 frontend <img> tags'
);

// 13. Tier A Admin (Scheme A: 4 tabs 图库/图标/设置/工具 + 帮助) & naming parity.
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-wpcy-bridge.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-schema.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-gallery.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-favicon.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-settings.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-toolbox.php';

$display = WPPhoto_WPCY_Bridge::display_meta();
wpphoto_smoke_assert(
	'文派图库' === $display['brand'] && 'WPPhoto' === $display['plugin_name'],
	'WPCY bridge display_meta defaults to brand=文派图库 and plugin_name=WPPhoto'
);
wpphoto_smoke_assert(
	true === WPPhoto_Admin::validate_motu_api_key( '' )
		&& true === WPPhoto_Admin::validate_motu_api_key( 'mp_live_1234567890abcdef' )
		&& is_string( WPPhoto_Admin::validate_motu_api_key( 'bad_key_123456' ) ),
	'validate_motu_api_key accepts empty or valid mp_live_ keys and rejects invalid prefixes'
);
wpphoto_smoke_assert(
	file_exists( dirname( __DIR__ ) . '/assets/css/wpphoto-admin.css' )
		&& file_exists( dirname( __DIR__ ) . '/assets/js/wpphoto-admin.js' )
		&& file_exists( dirname( __DIR__ ) . '/assets/js/wpphoto-preupload.js' )
		&& file_exists( dirname( __DIR__ ) . '/assets/js/wpphoto-editor-picker.js' )
		&& file_exists( dirname( __DIR__ ) . '/assets/css/wpphoto-editor-picker.css' )
		&& version_compare( trim( (string) file_get_contents( dirname( __DIR__ ) . '/lib/wenpai-admin-ui/VERSION' ) ), '0.16.0', '>=' ) && file_exists( dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php' ),
	'Admin, pre-upload, and editor picker assets exist and vendored kit is 0.15.0'
);

// 14. Plugin header naming compliance (D-56: pure Chinese Plugin Name, English tag in Description).
$plugin_header = (string) file_get_contents( dirname( __DIR__ ) . '/wpphoto.php' );
wpphoto_smoke_assert(
	false !== strpos( $plugin_header, "Plugin Name: 文派图库\n" )
		&& false !== strpos( $plugin_header, '文派图库（WPPhoto）' )
		&& false !== strpos( $plugin_header, 'Author: 文派开源' )
		&& false !== strpos( $plugin_header, 'Author URI: https://wpcy.com' )
		&& false !== strpos( $plugin_header, 'Update URI: https://updates.wenpai.net' )
		&& false !== strpos( $plugin_header, 'Text Domain: wpphoto' ),
	'wpphoto.php header matches D-56 plugins.php standard (pure Chinese name + English tag in Description)'
);

// 15. SVG dual-gate upload role gating & prefilter sanitization (`WPPhoto_SVG_Upload`).
$guest_user       = (object) array( 'ID' => 0, 'roles' => array() );
$subscriber_user  = (object) array( 'ID' => 2, 'roles' => array( 'subscriber' ) );
$contributor_user = (object) array( 'ID' => 3, 'roles' => array( 'contributor' ) );
$author_user      = (object) array( 'ID' => 4, 'roles' => array( 'author' ) );
$admin_user       = (object) array( 'ID' => 1, 'roles' => array( 'administrator' ) );
$svg_opts_default = array( 'svg_upload_enabled' => true, 'svg_allowed_roles' => array( 'administrator' ) );
$svg_opts_corrupt = array( 'svg_upload_enabled' => true, 'svg_allowed_roles' => array( 'subscriber', 'contributor', 'administrator' ) );
$svg_opts_off     = array( 'svg_upload_enabled' => false, 'svg_allowed_roles' => array( 'administrator' ) );

wpphoto_smoke_assert(
	false === WPPhoto_SVG_Upload::user_can_upload_svg( $guest_user, $svg_opts_default )
		&& false === WPPhoto_SVG_Upload::user_can_upload_svg( $subscriber_user, $svg_opts_corrupt )
		&& false === WPPhoto_SVG_Upload::user_can_upload_svg( $contributor_user, $svg_opts_corrupt )
		&& false === WPPhoto_SVG_Upload::user_can_upload_svg( $author_user, $svg_opts_default )
		&& false === WPPhoto_SVG_Upload::user_can_upload_svg( $admin_user, $svg_opts_off )
		&& true === WPPhoto_SVG_Upload::user_can_upload_svg( $admin_user, $svg_opts_default ),
	'WPPhoto_SVG_Upload enforces strict role gate (blocks guest/subscriber/contributor/unauthorized/disabled, allows admin)'
);

$tmp_svg = tempnam( sys_get_temp_dir(), 'wpphoto_svg_' );
file_put_contents( $tmp_svg, '<svg xmlns="http://www.w3.org/2000/svg" onload="evil()"><script>alert(1)</script><circle cx="12" cy="12" r="8"/></svg>' );
$denied_upload = WPPhoto_SVG_Upload::filter_upload_prefilter(
	array( 'name' => 'icon.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp_svg, 'size' => 100 ),
	$contributor_user,
	$svg_opts_default
);
wpphoto_smoke_assert(
	! empty( $denied_upload['error'] ),
	'SVG upload prefilter rejects unauthorized contributor with Chinese error message'
);
$sanitized_upload = WPPhoto_SVG_Upload::filter_upload_prefilter(
	array( 'name' => 'icon.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp_svg, 'size' => 100 ),
	$admin_user,
	$svg_opts_default
);
$disk_svg = (string) file_get_contents( $tmp_svg );
wpphoto_smoke_assert(
	empty( $sanitized_upload['error'] )
		&& false === stripos( $disk_svg, '<script' )
		&& false === stripos( $disk_svg, 'onload' )
		&& false !== strpos( $disk_svg, '<circle' ),
	'SVG upload prefilter sanitizes temp SVG in-place for authorized administrator'
);
file_put_contents( $tmp_svg, '<html><body>not an svg</body></html>' );
$invalid_upload = WPPhoto_SVG_Upload::filter_upload_prefilter(
	array( 'name' => 'fake.svg', 'type' => 'image/svg+xml', 'tmp_name' => $tmp_svg, 'size' => 40 ),
	$admin_user,
	$svg_opts_default
);
wpphoto_smoke_assert(
	! empty( $invalid_upload['error'] ),
	'SVG upload prefilter rejects non-SVG payload cleanly'
);
@unlink( $tmp_svg );

// 16. Pre-upload & Editor Picker config builders.
$pre_cfg = WPPhoto_Preupload::build_client_config(
	array(
		'preupload_webp'       => false,
		'preupload_max_edge'   => true,
		'max_edge_px'          => 1920,
		'quality_pct'          => 85,
		'preupload_strip_exif' => true,
		'preupload_watermark'  => true,
		'watermark_type'       => 'logo',
		'watermark_text'       => '文派测试',
		'watermark_logo_url'   => 'https://example.test/brand-logo.png',
		'watermark_mode'       => 'tile',
		'watermark_opacity'    => 45,
		'skip_formats'         => array( 'gif', 'svg', 'png' ),
	)
);
wpphoto_smoke_assert(
	true === $pre_cfg['enabled']
		&& 1920 === $pre_cfg['maxEdgePx']
		&& 85 === $pre_cfg['qualityPct']
		&& 'logo' === $pre_cfg['watermarkType']
		&& 'https://example.test/brand-logo.png' === $pre_cfg['watermarkLogoUrl']
		&& 'tile' === $pre_cfg['watermarkMode']
		&& 0.45 === (float) $pre_cfg['watermarkOpacity']
		&& 15360 === $pre_cfg['minBytes']
		&& 25000000 === $pre_cfg['maxPixels'],
	'WPPhoto_Preupload::build_client_config normalizes limits, text/logo watermark, opacity, and skip rules'
);
$ed_cfg = WPPhoto_Editor_Picker::build_config();
wpphoto_smoke_assert(
	'从文派图库选图' === $ed_cfg['buttonLabel']
		&& false !== strpos( $ed_cfg['pickerUrl'], '/embed/picker?' ),
	'WPPhoto_Editor_Picker::build_config exposes live picker URL and pure Chinese label'
);

$GLOBALS['typenow'] = 'shop_order';
if ( ! function_exists( 'post_type_supports' ) ) {
	function post_type_supports( $pt, $feat ) {
		return in_array( $pt, array( 'post', 'page' ), true ) && in_array( $feat, array( 'editor', 'thumbnail' ), true );
	}
}
wpphoto_smoke_assert(
	false === WPPhoto_Preupload::screen_supports_media( 'post.php' )
		&& false === WPPhoto_Preupload::screen_supports_media( 'post-new.php' )
		&& true === WPPhoto_Preupload::screen_supports_media( 'upload.php' ),
	'WPPhoto_Preupload::screen_supports_media skips non-media CPTs on post.php/post-new.php while allowing upload.php'
);
$GLOBALS['typenow'] = 'attachment';
wpphoto_smoke_assert(
	true === WPPhoto_Preupload::screen_supports_media( 'post.php' ),
	'WPPhoto_Preupload::screen_supports_media allows attachment on post.php'
);
$GLOBALS['typenow'] = 'post';
wpphoto_smoke_assert(
	true === WPPhoto_Preupload::screen_supports_media( 'post-new.php' ),
	'WPPhoto_Preupload::screen_supports_media allows editor/thumbnail post_type on post-new.php'
);
unset( $GLOBALS['typenow'] );

// 17. Self-hosted updater (`updates.wenpai.net`) standalone + WPCY yield checks.
$fake_http = static function ( $url, $body ) {
	if ( false !== strpos( $url, 'update-check' ) && is_array( $body ) ) {
		return array(
			'plugins' => array(
				'wpphoto/wpphoto.php' => array(
					'id'           => 'wpphoto',
					'slug'         => 'wpphoto',
					'version'      => '0.4.0',
					'url'          => 'https://wpcy.com/photo',
					'package'      => 'https://updates.wenpai.net/downloads/wpphoto-0.4.0.zip',
					'icons'        => array( '1x' => 'https://updates.wenpai.net/assets/wpphoto/icon-128.png', 'svg' => 'https://updates.wenpai.net/assets/wpphoto/bad.svg' ),
					'requires'     => '6.0',
					'tested'       => '7.2',
					'requires_php' => '7.4',
				),
			),
		);
	}
	return array(
		'name'          => '文派图库',
		'slug'          => 'wpphoto',
		'version'       => '0.4.0',
		'author'        => '文派开源',
		'homepage'      => 'https://wpcy.com/photo',
		'download_link' => 'https://updates.wenpai.net/downloads/wpphoto-0.4.0.zip',
		'sections'      => array( 'description' => '文派图库（WPPhoto）更新说明。' ),
	);
};
$updater    = new WPPhoto_Updater( 'wpphoto/wpphoto.php', '0.3.0', $fake_http );
$upd_obj    = $updater->check_update( false, array(), 'wpphoto/wpphoto.php', array() );
$upd_yield  = $updater->check_update( (object) array( 'version' => '9.9.9' ), array(), 'wpphoto/wpphoto.php', array() );
$modal_info = $updater->plugin_info( false, 'plugin_information', (object) array( 'slug' => 'wpphoto' ) );
wpphoto_smoke_assert(
	is_object( $upd_obj )
		&& '0.4.0' === $upd_obj->new_version
		&& 'https://updates.wenpai.net/downloads/wpphoto-0.4.0.zip' === $upd_obj->package
		&& ! isset( $upd_obj->icons['svg'] )
		&& is_object( $upd_yield ) && '9.9.9' === $upd_yield->version
		&& is_object( $modal_info ) && '文派图库' === $modal_info->name,
	'WPPhoto_Updater parses updates.wenpai.net payloads, strips svg icon, yields to existing update payload, and builds plugins_api modal'
);

require __DIR__ . '/smoke-admin-v015.php';

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
