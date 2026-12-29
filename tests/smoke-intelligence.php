<?php
/**
 * Offline unit & regression smoke tests for WPPhoto x WPMind intelligence,
 * local aesthetic memory, opt-in GEO schema, opt-in AI Abilities economic guard,
 * placement slot normalization, and WPCY-gated site media audit.
 *
 * @package WPPhoto
 */

declare( strict_types=1 );

define( 'WPPHOTO_TESTING', true );

$GLOBALS['wpphoto_test_options']   = array();
$GLOBALS['wpphoto_test_meta']      = array();
$GLOBALS['wpphoto_test_wpcy']      = false;
$GLOBALS['wpphoto_test_wpmind']    = false;
$GLOBALS['wpphoto_test_abilities'] = array();

if ( ! class_exists( 'WP_Error', false ) ) {
	class WP_Error {
		public $code;
		public $message;
		public $data;
		public function __construct( $code = '', $message = '', $data = array() ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = $data;
		}
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
		public function get_error_data() { return $this->data; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key, $default = false ) {
		return array_key_exists( $key, $GLOBALS['wpphoto_test_options'] ) ? $GLOBALS['wpphoto_test_options'][ $key ] : $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $key, $val, $autoload = null ) {
		unset( $autoload );
		$GLOBALS['wpphoto_test_options'][ $key ] = $val;
		return true;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		if ( 'wpphoto_is_wpcy_active' === $tag ) {
			return (bool) $GLOBALS['wpphoto_test_wpcy'];
		}
		if ( 'wpphoto_is_wpmind_active' === $tag ) {
			return (bool) $GLOBALS['wpphoto_test_wpmind'];
		}
		return $value;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) { return trim( strip_tags( (string) $str ) ); }
}
if ( ! function_exists( 'get_post_thumbnail_id' ) ) {
	function get_post_thumbnail_id( $post_id ) { return 99 === (int) $post_id ? 501 : 0; }
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key, $single = false ) {
		unset( $single );
		return $GLOBALS['wpphoto_test_meta'][ $id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'wp_get_attachment_url' ) ) {
	function wp_get_attachment_url( $id ) { return 501 === (int) $id ? 'https://example.com/wp-content/uploads/motu-demo.webp' : ''; }
}
if ( ! function_exists( 'wp_register_ability' ) ) {
	function wp_register_ability( $id, $args ) { $GLOBALS['wpphoto_test_abilities'][ $id ] = $args; }
}
if ( ! function_exists( 'wp_has_ability' ) ) {
	function wp_has_ability( $id ) { return isset( $GLOBALS['wpphoto_test_abilities'][ $id ] ); }
}

require_once dirname( __DIR__ ) . '/includes/api.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-motu-mapper.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-quota.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-motu-client.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-media-importer.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-mind-bridge.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-mind-recommender.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-site-audit.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-abilities.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin-schema.php';
require_once dirname( __DIR__ ) . '/includes/admin/class-wpphoto-admin.php';

$pass = 0;
$fail = 0;
function assert_intel( bool $cond, string $label ): void {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "[PASS] {$label}\n";
	} else {
		++$fail;
		fwrite( STDERR, "[FAIL] {$label}\n" );
	}
}

// 1. Placement slot normalization & search URL builder.
assert_intel( 'web_hero' === WPPhoto_Motu_Mapper::normalize_use_slot( 'hero' ), 'normalize_use_slot maps legacy hero -> web_hero' );
assert_intel( 'web_inline' === WPPhoto_Motu_Mapper::normalize_use_slot( 'article' ), 'normalize_use_slot maps legacy article -> web_inline' );
assert_intel( '' === WPPhoto_Motu_Mapper::normalize_use_slot( 'dark' ), 'normalize_use_slot clears dark (handled as tone)' );
$u_dark = WPPhoto_Motu_Mapper::build_search_url( array( 'use' => 'dark', 'limit' => 12 ), 'https://photos.motucloud.com' );
assert_intel( false !== strpos( $u_dark, 'tone=dark' ) && false === strpos( $u_dark, 'use=dark' ), 'build_search_url converts use=dark into tone=dark' );
$u_hero = WPPhoto_Motu_Mapper::build_search_url( array( 'use' => 'hero', 'safeZone' => 'left', 'q' => '建筑' ), 'https://photos.motucloud.com' );
assert_intel( false !== strpos( $u_hero, '/api/v1/photos?' ) && false !== strpos( $u_hero, 'use=web_hero' ) && false !== strpos( $u_hero, 'safeZone=left' ), 'build_search_url routes safeZone queries to /api/v1/photos with canonical use=web_hero' );
$u_sem = WPPhoto_Motu_Mapper::build_search_url( array( 'q' => '极简办公', 'use' => 'web_blog_cover' ), 'https://photos.motucloud.com' );
assert_intel( false !== strpos( $u_sem, '/api/v1/photos/semantic-search?' ) && false !== strpos( $u_sem, 'use=web_blog_cover' ), 'build_search_url routes pure semantic queries to /api/v1/photos/semantic-search' );

// 2. Local aesthetic memory & soft reranking (max 20, zero telemetry).
for ( $i = 1; $i <= 23; $i++ ) {
	WPPhoto_Mind_Bridge::record_preference(
		array(
			'slug'   => 'motu-test-' . $i,
			'title'  => '暗调建筑 ' . $i,
			'tone'   => 'dark',
			'aspect' => '16:9',
			'color'  => '#1F2937',
		)
	);
}
$mem = WPPhoto_Mind_Bridge::get_preferences();
assert_intel( 20 === count( $mem ), 'local aesthetic memory caps strictly at 20 entries' );
assert_intel( 'motu-test-23' === $mem[0]['slug'], 'local aesthetic memory keeps newest entry first' );
$summary = WPPhoto_Mind_Bridge::get_preference_summary();
assert_intel( 'dark' === $summary['top_tone'] && '16:9' === $summary['top_aspect'], 'preference summary computes dominant tone and aspect' );
$reranked = WPPhoto_Mind_Recommender::rerank_with_memory(
	array(
		array( 'slug' => 'light-1', 'tone' => 'light', 'aspect' => '4:3' ),
		array( 'slug' => 'dark-2', 'tone' => 'dark', 'aspect' => '16:9' ),
	),
	$summary
);
assert_intel( 'dark-2' === $reranked[0]['slug'], 'rerank_with_memory boosts matching tone+aspect candidate' );

// 3. Opt-in GEO ImageObject schema is OFF by default and enriches cleanly when enabled.
$GLOBALS['wpphoto_test_meta'][501] = array(
	WPPhoto_Media_Importer::META_SOURCE_SLUG  => 'ed-demo-arch',
	WPPhoto_Media_Importer::META_SHORT_URL    => 'https://photos.motucloud.com/photo/ed-demo-arch',
	WPPhoto_Media_Importer::META_LICENSE_SPDX => 'CC-BY-4.0',
	WPPhoto_Media_Importer::META_ATTRIBUTION  => '来源：墨图拾光（CC BY 4.0）',
	'_wp_attachment_image_alt'                => '极简清水混凝土建筑',
);
$post_obj = (object) array( 'ID' => 99 );
$schema_off = WPPhoto_Mind_Bridge::filter_wpmind_article_schema( array( '@type' => 'Article' ), $post_obj );
assert_intel( ! isset( $schema_off['image'] ), 'GEO ImageObject schema filter is strictly inactive when geo_image_schema is OFF' );
$GLOBALS['wpphoto_test_options'][ WPPhoto_Admin::OPTION_KEY ] = array( 'geo_image_schema' => true );
$schema_on = WPPhoto_Mind_Bridge::filter_wpmind_article_schema( array( '@type' => 'Article' ), $post_obj );
assert_intel( isset( $schema_on['image']['@type'] ) && 'ImageObject' === $schema_on['image']['@type'] && 'https://photos.motucloud.com/photo/ed-demo-arch' === $schema_on['image']['acquireLicensePage'], 'GEO ImageObject schema injects ImageObject when explicitly opted in' );

// 4. Opt-in AI Abilities default OFF + strict API Key economic guard on import-photo.
$GLOBALS['wpphoto_test_options'][ WPPhoto_Admin::OPTION_KEY ] = array();
$GLOBALS['wpphoto_test_abilities'] = array();
WPPhoto_Abilities::register_abilities();
assert_intel( isset( $GLOBALS['wpphoto_test_abilities'][ WPPhoto_Abilities::ABILITY_STATUS ] ) && ! isset( $GLOBALS['wpphoto_test_abilities'][ WPPhoto_Abilities::ABILITY_IMPORT ] ), 'AI Abilities stay unregistered by default (only wpphoto/status registered)' );
$err_disabled = WPPhoto_Abilities::execute_import_photo( array( 'slug' => 'ed-demo-arch' ) );
assert_intel( is_wp_error( $err_disabled ) && 'wpphoto_abilities_disabled' === $err_disabled->get_error_code(), 'execute_import_photo rejects when enable_ai_abilities is OFF' );

$GLOBALS['wpphoto_test_options'][ WPPhoto_Admin::OPTION_KEY ] = array( 'enable_ai_abilities' => true );
$GLOBALS['wpphoto_test_abilities'] = array();
WPPhoto_Abilities::register_abilities();
assert_intel( isset( $GLOBALS['wpphoto_test_abilities'][ WPPhoto_Abilities::ABILITY_SEARCH ], $GLOBALS['wpphoto_test_abilities'][ WPPhoto_Abilities::ABILITY_POST_REC ], $GLOBALS['wpphoto_test_abilities'][ WPPhoto_Abilities::ABILITY_IMPORT ] ), 'AI Abilities register all 3 tools when user opts in' );
$err_nokey = WPPhoto_Abilities::execute_import_photo( array( 'slug' => 'ed-demo-arch' ) );
assert_intel( is_wp_error( $err_nokey ) && 'wpphoto_ability_key_required' === $err_nokey->get_error_code(), 'execute_import_photo enforces API Key economic guard' );

// 5. WPCY-gated Site Media Audit.
$GLOBALS['wpphoto_test_wpcy'] = false;
assert_intel( ! WPPhoto_Site_Audit::is_unlocked(), 'Site Audit is locked when WPCY is inactive' );
$err_audit = WPPhoto_Site_Audit::run_scan();
assert_intel( is_wp_error( $err_audit ) && 'wpphoto_wpcy_required' === $err_audit->get_error_code(), 'Site Audit run_scan returns 403 WP_Error when WPCY is inactive' );
$GLOBALS['wpphoto_test_wpcy'] = true;
assert_intel( WPPhoto_Site_Audit::is_unlocked(), 'Site Audit unlocks when WPCY is active' );
$ext = WPPhoto_Site_Audit::find_external_image_urls(
	'<p><img src="https://mysite.com/a.jpg"><img src="https://mmbiz.qpic.cn/b.png"></p>',
	'mysite.com'
);
assert_intel( 1 === count( $ext ) && 'https://mmbiz.qpic.cn/b.png' === $ext[0], 'find_external_image_urls ignores own host and catches external hotlinks' );

// 6. Settings schema defaults & WPMind dependency gating on geo_image_schema.
$GLOBALS['wpphoto_test_wpmind'] = false;
$fields_locked = WPPhoto_Admin_Schema::fields( 'test_ajax' );
assert_intel( isset( $fields_locked['geo_image_schema'] ) && false === $fields_locked['geo_image_schema']['default'], 'geo_image_schema defaults to false' );
assert_intel(
	'wpmind' === ( $fields_locked['geo_image_schema']['requires_plugin'] ?? '' )
		&& false === ( $fields_locked['geo_image_schema']['requires_plugin_args']['requires_ready'] ?? null ),
	'geo_image_schema toggle is locked via KIT-04 requires_plugin/requires_ready when WPMind is unconfigured/inactive'
);
assert_intel( isset( $fields_locked['enable_ai_abilities'] ) && false === $fields_locked['enable_ai_abilities']['default'], 'enable_ai_abilities defaults to false' );

$GLOBALS['wpphoto_test_wpmind'] = true;
$fields_ready = WPPhoto_Admin_Schema::fields( 'test_ajax' );
assert_intel(
	empty( $fields_ready['geo_image_schema']['disabled'] )
		&& true === ( $fields_ready['geo_image_schema']['requires_plugin_args']['requires_ready'] ?? false ),
	'geo_image_schema toggle unlocks automatically when WPMind is ready'
);

// 7. Discover page-1 stale-while-revalidate cache & compact projection.
assert_intel( WPPhoto_Discover_Cache::is_default_query( array( 'limit' => 12, 'page' => 1, 'category' => 'photo', 'sort' => 'quality' ) ), 'is_default_query accepts default page-1 Discover args' );
assert_intel( ! WPPhoto_Discover_Cache::is_default_query( array( 'limit' => 12, 'page' => 2, 'category' => 'photo', 'sort' => 'quality' ) ), 'is_default_query rejects page 2' );
assert_intel( ! WPPhoto_Discover_Cache::is_default_query( array( 'limit' => 12, 'page' => 1, 'q' => '山川' ) ), 'is_default_query rejects keyword search' );
$stored_disc = WPPhoto_Discover_Cache::put(
	array(
		array(
			'slug'     => 'ed-demo-fast',
			'titleZh'  => '高速缓存示例',
			'thumbUrl' => 'https://photos.motucloud.com/t.webp',
			'width'    => 1920,
			'height'   => 1080,
			'aiMeta'   => array( 'hugePrompt' => str_repeat( 'x', 2000 ) ),
		),
	),
	true
);
assert_intel( 1 === count( $stored_disc ) && ! isset( $stored_disc[0]['aiMeta'] ), 'Discover cache strips heavy aiMeta fields for lightweight SSR' );
$hit_disc = WPPhoto_Discover_Cache::get( true );
assert_intel( ! empty( $hit_disc['items'] ) && 'ed-demo-fast' === $hit_disc['items'][0]['slug'], 'Discover cache serves stale backup with zero HTTP blocking' );

echo sprintf( "\nWPPhoto intelligence smoke summary: %d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
