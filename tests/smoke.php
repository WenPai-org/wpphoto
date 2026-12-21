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
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-motu-client.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-media-importer.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-cybercdn-reveal.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-preupload.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-editor-picker.php';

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
		'attributionText' => '来自墨图（photos.motucloud.com）',
	),
	'aiMeta'    => array(
		'altTextZh'      => '清晨低角度侧光照亮的大漠S形沙丘曲线',
		'descriptionZh'  => '极简几何风大漠沙丘，冷暖高对比构图。',
		'objectPosition' => '50% 35%',
	),
);
$meta_with_attr = WPPhoto_Motu_Client::extract_attachment_metadata( $sample_asset, array( 'include_attribution' => true ) );
wpphoto_smoke_assert(
	'极简S形琥珀沙脊与苍穹' === $meta_with_attr['title']
		&& '清晨低角度侧光照亮的大漠S形沙丘曲线' === $meta_with_attr['alt']
		&& '来自墨图（photos.motucloud.com）' === $meta_with_attr['caption']
		&& '50% 35%' === $meta_with_attr['object_position']
		&& 2 === count( $meta_with_attr['palette'] ),
	'extract_attachment_metadata maps title, alt, CC BY caption, description, focal point, and valid hex palette'
);
$meta_no_attr = WPPhoto_Motu_Client::extract_attachment_metadata( $sample_asset, array( 'include_attribution' => false ) );
wpphoto_smoke_assert(
	'' === $meta_no_attr['caption'] && '来自墨图（photos.motucloud.com）' === $meta_no_attr['attribution'],
	'extract_attachment_metadata respects include_attribution=false while preserving provenance meta'
);
wpphoto_smoke_assert(
	'mp_live_1234…cdef' === WPPhoto_Motu_Client::mask_api_key( 'mp_live_1234567890abcdef' ),
	'mask_api_key masks middle characters safely'
);

// 11. v0.3.0-alpha MotuPhotos v0.45-v0.48 parity: 1920px preview, motu- prefix, commercialSafe/use/sort, picker config.
wpphoto_smoke_assert( true === wpphoto_supports( 'cybercdn_reveal' ), 'wpphoto_supports("cybercdn_reveal") returns true' );
wpphoto_smoke_assert( true === wpphoto_supports( 'motuphotos_embed_picker' ), 'wpphoto_supports("motuphotos_embed_picker") returns true' );
wpphoto_smoke_assert( true === wpphoto_supports( 'motuphotos_1920_preview' ), 'wpphoto_supports("motuphotos_1920_preview") returns true' );
$default_settings = WPPhoto_Motu_Client::get_settings();
wpphoto_smoke_assert(
	'preview_1920' === $default_settings['default_variant']
		&& true === $default_settings['commercial_safe_only']
		&& true === $default_settings['cybercdn_reveal'],
	'Default settings enable preview_1920, commercial_safe_only, and cybercdn_reveal'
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
	$raw_big_img,
	array(
		'width'         => 1200,
		'height'        => 800,
		'light_surface' => true,
	)
);
wpphoto_smoke_assert(
	false !== strpos( $wrapped_light, 'is-light-surface' )
		&& false !== strpos( $wrapped_light, 'cybercdn-wordmark-dark.svg' ),
	'CyberCDN reveal switches to dark wordmark and zero-vignette class on light surfaces'
);

// 13. Tier A Admin (Scheme A: 4 tabs 图库/图标/设置/工具 + 帮助) & naming parity.
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-wpcy-bridge.php';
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
		&& '0.15.0' === trim( (string) file_get_contents( dirname( __DIR__ ) . '/lib/wenpai-admin-ui/VERSION' ) ),
	'Admin, pre-upload, and editor picker assets exist and vendored kit is 0.15.0'
);

// 14. Plugin header 5-layer naming compliance (`plugins.php` Layer 3).
$plugin_header = (string) file_get_contents( dirname( __DIR__ ) . '/wpphoto.php' );
wpphoto_smoke_assert(
	false !== strpos( $plugin_header, 'Plugin Name: 文派图库（WPPhoto）' )
		&& false !== strpos( $plugin_header, 'Author: 文派开源' )
		&& false !== strpos( $plugin_header, 'Author URI: https://wpcy.com' )
		&& false !== strpos( $plugin_header, 'Update URI: https://updates.wenpai.net' )
		&& false !== strpos( $plugin_header, 'Text Domain: wpphoto' ),
	'wpphoto.php header matches 5-layer display-names standard (Layer 3)'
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
		'watermark_text'       => '文派测试',
		'watermark_mode'       => 'tile',
		'skip_formats'         => array( 'gif', 'svg', 'png' ),
	)
);
wpphoto_smoke_assert(
	true === $pre_cfg['enabled']
		&& 1920 === $pre_cfg['maxEdgePx']
		&& 85 === $pre_cfg['qualityPct']
		&& 'tile' === $pre_cfg['watermarkMode']
		&& 15360 === $pre_cfg['minBytes']
		&& 25000000 === $pre_cfg['maxPixels'],
	'WPPhoto_Preupload::build_client_config normalizes limits, watermark, and skip rules'
);
$ed_cfg = WPPhoto_Editor_Picker::build_config();
wpphoto_smoke_assert(
	'从文派图库选图' === $ed_cfg['buttonLabel']
		&& false !== strpos( $ed_cfg['pickerUrl'], '/embed/picker?' ),
	'WPPhoto_Editor_Picker::build_config exposes live picker URL and pure Chinese label'
);

// Render all Tier A admin screens & test register_plugin_links, depends_on, and per-section save safety using kit wp-stubs.
$kit_stubs = '/Users/feibisi-studio/Projects/wenpai-admin-ui/tests/wp-stubs.php';
if ( is_file( $kit_stubs ) ) {
	if ( ! defined( 'WPPHOTO_FILE' ) ) {
		define( 'WPPHOTO_FILE', dirname( __DIR__ ) . '/wpphoto.php' );
	}
	if ( ! defined( 'WPPHOTO_VERSION' ) ) {
		define( 'WPPHOTO_VERSION', '0.3.0-alpha' );
	}
	require_once $kit_stubs;
	foreach ( array( 'icons', 'menu', 'ui', 'action', 'settings', 'tools', 'shell' ) as $wpphoto_kit_part ) {
		require_once dirname( __DIR__ ) . '/lib/wenpai-admin-ui/php/class-wenpai-admin-' . $wpphoto_kit_part . '.php';
	}

	// Verify Shell args: 4 tabs, bare icons, Layer 2 brand, Layer 4 footer pure English short name.
	$shell_args = WPPhoto_Admin::shell_args( 'gallery' );
	$tab_labels = array_column( $shell_args['tabs'], 'label' );
	wpphoto_smoke_assert(
		array( '图库', '图标', '设置', '工具' ) === $tab_labels
			&& 'bare' === $shell_args['row_icon_style']
			&& '文派图库' === $shell_args['name']
			&& 'WPPhoto 0.3.0-alpha' === $shell_args['version'],
		'Shell args match 4-tab Scheme A + Layer 2 brand (文派图库) + Layer 4 footer (WPPhoto 0.3.0-alpha)'
	);

	// Verify register_plugin_links() registers action links (`设置`, `图库`) and row meta (`插件主页`, `使用文档`, `问题反馈`).
	if ( ! function_exists( 'plugin_basename' ) ) {
		function plugin_basename( $file ) {
			return basename( dirname( $file ) ) . '/' . basename( $file );
		}
	}
	if ( ! function_exists( 'add_filter' ) ) {
		$GLOBALS['wpphoto_test_filters'] = array();
		function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
			unset( $priority, $accepted_args );
			$GLOBALS['wpphoto_test_filters'][ $tag ][] = $callback;
			return true;
		}
		function apply_filters( $tag, $value ) {
			$args = func_get_args();
			array_shift( $args );
			if ( empty( $GLOBALS['wpphoto_test_filters'][ $tag ] ) ) {
				return $value;
			}
			foreach ( $GLOBALS['wpphoto_test_filters'][ $tag ] as $cb ) {
				$args[0] = call_user_func_array( $cb, $args );
			}
			return $args[0];
		}
	}
	WPPhoto_Admin::register_plugin_links();
	$basename     = plugin_basename( WPPHOTO_FILE );
	$action_links = apply_filters( 'plugin_action_links_' . $basename, array( '<a href="#">停用</a>' ) );
	$row_meta     = apply_filters( 'plugin_row_meta', array(), $basename );
	$act_joined   = implode( ' ', $action_links );
	$meta_joined  = implode( ' ', $row_meta );
	wpphoto_smoke_assert(
		false !== strpos( $act_joined, '>设置<' )
			&& false !== strpos( $act_joined, '>图库<' )
			&& false !== strpos( $meta_joined, '>插件主页<' )
			&& false !== strpos( $meta_joined, '>使用文档<' )
			&& false !== strpos( $meta_joined, '>问题反馈<' ),
		'Wenpai_Admin_Shell::register_plugin_links registers 设置/图库 actions and 插件主页/使用文档/问题反馈 meta'
	);

	// Verify media_row_actions (`设为站点图标`) and opt-in admin_bar_menu (`shortcut_admin_bar`).
	$img_post    = (object) array( 'ID' => 77, 'post_mime_type' => 'image/png' );
	$row_actions = WPPhoto_WPCY_Bridge::filter_media_row_actions( array(), $img_post );
	wpphoto_smoke_assert(
		isset( $row_actions['wpphoto_set_favicon'] )
			&& false !== strpos( $row_actions['wpphoto_set_favicon'], 'attachment_id=77' )
			&& false !== strpos( $row_actions['wpphoto_set_favicon'], '设为站点图标' ),
		'media_row_actions adds quiet 设为站点图标 link for image attachments'
	);

	// Render all 5 tabs + Advanced sections and verify 5-layer naming, depends_on, and zero inline style=.
	$render_cases = array(
		array( 'tab' => 'gallery', 'mode' => '', 'section' => '' ),
		array( 'tab' => 'favicon', 'mode' => '', 'section' => '' ),
		array( 'tab' => 'settings', 'mode' => 'simple', 'section' => '' ),
		array( 'tab' => 'settings', 'mode' => 'advanced', 'section' => 'gallery' ),
		array( 'tab' => 'settings', 'mode' => 'advanced', 'section' => 'preupload' ),
		array( 'tab' => 'settings', 'mode' => 'advanced', 'section' => 'security' ),
		array( 'tab' => 'toolbox', 'mode' => '', 'section' => '' ),
		array( 'tab' => 'help', 'mode' => '', 'section' => '' ),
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
		ob_start();
		WPPhoto_Admin::render_page();
		$rendered = (string) ob_get_clean();
		$label    = $rc['tab'] . ( '' !== $rc['mode'] ? ':' . $rc['mode'] : '' ) . ( '' !== $rc['section'] ? '/' . $rc['section'] : '' );
		// Exclude affiliated_plugins catalog card (Layer 3 allows parenthetical English there).
		$prose_part = $rendered;
		$aff_pos    = strpos( $prose_part, '文派生态协同插件' );
		if ( false !== $aff_pos ) {
			$prose_part = substr( $prose_part, 0, $aff_pos );
		}
		wpphoto_smoke_assert(
			false !== strpos( $rendered, 'wenpai-app' )
				&& false !== strpos( $rendered, '文派图库' )
				&& false !== strpos( $rendered, 'WPPhoto 0.3.0-alpha' )
				&& false === strpos( $rendered, 'style="' )
				&& false === strpos( $prose_part, '（WPCY' )
				&& false === strpos( $prose_part, '（WPSSS' )
				&& false === strpos( $prose_part, '（WPPhoto' ),
			"Tier A admin view '{$label}' renders cleanly with zero inline style= and zero parenthetical English in prose"
		);
		if ( 'settings' === $rc['tab'] && 'advanced' === $rc['mode'] && 'preupload' === $rc['section'] ) {
			wpphoto_smoke_assert(
				false !== strpos( $rendered, 'data-wenpai-depends-on="wpphoto_settings[preupload_max_edge]"' )
					&& false !== strpos( $rendered, 'data-wenpai-depends-on="wpphoto_settings[preupload_watermark]"' )
					&& false !== strpos( $rendered, 'data-wenpai-depends-on="wpphoto_settings[svg_upload_enabled]"' )
					&& false !== strpos( $rendered, 'data-wenpai-groups' ),
				'Advanced settings renders real depends_on attributes and ?section= group panels'
			);
		}
		if ( 'help' === $rc['tab'] ) {
			$help_body = $prose_part;
			$foot_pos  = strpos( $help_body, '<footer' );
			if ( false !== $foot_pos ) {
				$help_body = substr( $help_body, 0, $foot_pos );
			}
			wpphoto_smoke_assert(
				false !== strpos( $help_body, '当前版本' )
					&& false !== strpos( $help_body, '>0.3.0-alpha<' )
					&& false === strpos( $help_body, 'photos.motucloud.com' ),
				'Help page shows bare 当前版本 0.3.0-alpha and avoids hardcoded photos.motucloud.com in prose'
			);
		}
	}
	unset( $_GET['tab'], $_GET['mode'], $_GET['section'] );

	// Verify per-section save safety: saving `gallery` section MUST NOT reset `preupload` or `security` values!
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
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
