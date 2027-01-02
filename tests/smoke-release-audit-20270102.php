<?php
/**
 * Release audit regression tests for WPPhoto (WP-01..WP-05):
 * - WP-01 (P0): REST icons default search caps timeout at 4s, skips sync retry, breaks early & trips 120s breaker
 * - WP-02 (P1): wp_handle_sideload_prefilter registered; Media Importer validates real raster magic bytes & unlinks spoofed files
 * - WP-03 (P1): Package staging lives outside uploads/, sanitizes SVG before disk write, checks symlinks/zip-bombs & applier magic bytes
 * - WP-04 (P1): SVG Sanitizer blocks external url(...) on presentation attrs and backslash-escaped style \75 rl(...)
 * - WP-05 (P1): Motu Client falls back to stale Discover cache on network error, trips backoff, and REST gallery wraps cURL errors cleanly
 *
 * Run: php tests/smoke-release-audit-20270102.php
 *
 * @package WPPhoto
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'WPPHOTO_TESTING' ) ) {
	define( 'WPPHOTO_TESTING', true );
}
if ( ! defined( 'WPPHOTO_VERSION' ) ) {
	define( 'WPPHOTO_VERSION', '0.3.0' );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

$work = sys_get_temp_dir() . '/wpphoto-ra-' . uniqid( '', true );
mkdir( $work . '/uploads', 0755, true );
mkdir( $work . '/sys-tmp', 0755, true );

$GLOBALS['__wpp_ra_filters']    = array();
$GLOBALS['__wpp_ra_transients'] = array();
$GLOBALS['__wpp_ra_options']    = array();
$GLOBALS['__wpp_ra_http_get']   = array();
$GLOBALS['__wpp_ra_http_req']   = array();
$GLOBALS['__wpp_ra_upload_dir'] = $work . '/uploads';
$GLOBALS['__wpp_ra_temp_dir']   = $work . '/sys-tmp';
$GLOBALS['__wpp_ra_can_svg']    = false;
$GLOBALS['__wpp_ra_uploads']    = array();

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
class WP_REST_Response {
	public $data;
	public $status;
	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
}
class WP_REST_Request {
	private $params;
	public function __construct( array $params = array() ) { $this->params = $params; }
	public function get_param( $k ) { return array_key_exists( $k, $this->params ) ? $this->params[ $k ] : null; }
}

function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $t, $d = '' ) { unset( $d ); return (string) $t; }
function add_filter( $tag, $cb, $p = 10, $a = 1 ) {
	unset( $p, $a );
	$GLOBALS['__wpp_ra_filters'][ $tag ][] = $cb;
	return true;
}
function add_action( $tag, $cb, $p = 10, $a = 1 ) { unset( $tag, $cb, $p, $a ); return true; }
function apply_filters( $tag, $val ) { unset( $tag ); return $val; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $s ) ); }
function sanitize_title( $s ) { return sanitize_key( $s ); }
function sanitize_file_name( $s ) { return preg_replace( '/[^a-zA-Z0-9._-]/', '', basename( (string) $s ) ); }
function rest_sanitize_boolean( $v ) { return filter_var( $v, FILTER_VALIDATE_BOOLEAN ); }
function esc_url_raw( $u ) { return (string) $u; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function get_temp_dir() { return $GLOBALS['__wpp_ra_temp_dir'] . '/'; }
function wp_upload_dir() {
	return array(
		'basedir' => $GLOBALS['__wpp_ra_upload_dir'],
		'baseurl' => 'https://example.test/wp-content/uploads',
		'error'   => false,
	);
}
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0755, true ); }
function get_transient( $k ) {
	return array_key_exists( $k, $GLOBALS['__wpp_ra_transients'] ) ? $GLOBALS['__wpp_ra_transients'][ $k ]['v'] : false;
}
function set_transient( $k, $v, $ttl = 0 ) {
	$GLOBALS['__wpp_ra_transients'][ $k ] = array( 'v' => $v, 'ttl' => (int) $ttl );
	return true;
}
function delete_transient( $k ) { unset( $GLOBALS['__wpp_ra_transients'][ $k ] ); return true; }
function get_option( $k, $d = false ) {
	return array_key_exists( $k, $GLOBALS['__wpp_ra_options'] ) ? $GLOBALS['__wpp_ra_options'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) {
	unset( $a );
	$GLOBALS['__wpp_ra_options'][ $k ] = $v;
	return true;
}
function wp_get_current_user() {
	return (object) array(
		'ID'    => $GLOBALS['__wpp_ra_can_svg'] ? 1 : 2,
		'roles' => $GLOBALS['__wpp_ra_can_svg'] ? array( 'administrator' ) : array( 'subscriber' ),
	);
}
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['__wpp_ra_http_get'][] = array( 'url' => (string) $url, 'args' => $args );
	return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 4000 milliseconds' );
}
function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['__wpp_ra_http_req'][] = array( 'url' => (string) $url, 'args' => $args );
	return new WP_Error( 'http_request_failed', 'cURL error 28: Connection timed out' );
}
function wp_remote_retrieve_response_code( $r ) { unset( $r ); return 0; }
function wp_remote_retrieve_body( $r ) { unset( $r ); return ''; }
function wp_remote_retrieve_header( $r, $h ) { unset( $r, $h ); return ''; }
function wp_upload_bits( $name, $dep, $bits ) {
	unset( $dep );
	$dest = $GLOBALS['__wpp_ra_upload_dir'] . '/' . $name;
	file_put_contents( $dest, $bits );
	$GLOBALS['__wpp_ra_uploads'][] = $dest;
	return array( 'file' => $dest, 'url' => 'https://example.test/wp-content/uploads/' . $name, 'error' => false );
}
function wp_insert_attachment( $args, $file ) {
	unset( $args, $file );
	return 501;
}
function wp_generate_attachment_metadata( $id, $file ) {
	unset( $id, $file );
	return array();
}
function wp_update_attachment_metadata( $id, $meta ) {
	unset( $id, $meta );
	return true;
}

require_once dirname( __DIR__ ) . '/includes/class-wpphoto-svg-sanitizer.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-svg-upload.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-motu-client.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-media-importer.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-icons-packs.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-icons-registry.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-rest-icons.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-rest-gallery.php';
require_once dirname( __DIR__ ) . '/includes/class-wpphoto-package-importer.php';

$passed = 0;
$failed = 0;
$assert = static function ( $cond, $label ) use ( &$passed, &$failed ) {
	if ( $cond ) {
		++$passed;
		echo "PASS: {$label}\n";
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
};

// -----------------------------------------------------------------------------
// 1. WP-01 (P0): Icons default search fails fast (1 call, timeout=4s, no retry, 120s breaker)
// -----------------------------------------------------------------------------
WPPhoto_REST_Icons::reset_upstream_breaker();
$GLOBALS['__wpp_ra_http_get'] = array();
$icon_err_1 = WPPhoto_REST_Icons::handle_search( new WP_REST_Request( array( 'q' => '' ) ) );
$assert( is_wp_error( $icon_err_1 ), 'WP-01: default icon search returns WP_Error when offline' );
$assert( 1 === count( $GLOBALS['__wpp_ra_http_get'] ), 'WP-01: default icon search stops after 1 failed call (got ' . count( $GLOBALS['__wpp_ra_http_get'] ) . ', never 20x)' );
$assert( 4 === ( $GLOBALS['__wpp_ra_http_get'][0]['args']['timeout'] ?? 0 ), 'WP-01: single icon request timeout capped at 4s' );
$assert( WPPhoto_REST_Icons::is_upstream_breaker_open(), 'WP-01: circuit breaker opens after network failure' );
$brk_ttl = $GLOBALS['__wpp_ra_transients'][ WPPhoto_REST_Icons::BREAKER_TRANSIENT ]['ttl'] ?? 0;
$assert( $brk_ttl >= 60 && $brk_ttl <= 300, 'WP-01: circuit breaker transient TTL in 60..300s (got ' . $brk_ttl . 's)' );

$icon_err_2 = WPPhoto_REST_Icons::handle_search( new WP_REST_Request( array( 'q' => 'home' ) ) );
$sets_err   = WPPhoto_REST_Icons::handle_sets( new WP_REST_Request( array( 'limit' => 20 ) ) );
$assert( is_wp_error( $icon_err_2 ) && is_wp_error( $sets_err ) && 1 === count( $GLOBALS['__wpp_ra_http_get'] ), 'WP-01: tripped breaker short-circuits subsequent search/sets requests with 0 network calls' );
WPPhoto_REST_Icons::reset_upstream_breaker();

// -----------------------------------------------------------------------------
// 2. WP-02 (P1): wp_handle_sideload_prefilter + raster magic validation
// -----------------------------------------------------------------------------
WPPhoto_SVG_Upload::register_hooks();
$assert( ! empty( $GLOBALS['__wpp_ra_filters']['wp_handle_sideload_prefilter'] ), 'WP-02: WPPhoto_SVG_Upload hooks wp_handle_sideload_prefilter' );

$tiny_png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
$png_file = $work . '/ok.png';
$svg_file = $work . '/spoof.webp';
file_put_contents( $png_file, $tiny_png );
file_put_contents( $svg_file, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>' );
$assert( 'png' === WPPhoto_Media_Importer::validate_downloaded_raster( $png_file ), 'WP-02: validate_downloaded_raster accepts real PNG' );
$assert( is_wp_error( WPPhoto_Media_Importer::validate_downloaded_raster( $svg_file ) ), 'WP-02: validate_downloaded_raster rejects SVG disguised as .webp' );

// -----------------------------------------------------------------------------
// 3. WP-03 (P1): Non-web staging, pre-sanitized SVG on disk, symlink/zip-bomb & applier magic checks
// -----------------------------------------------------------------------------
$stage_base = WPPhoto_Package_Importer::stage_base_dir();
$assert( false === strpos( $stage_base, $work . '/uploads' ), 'WP-03: stage_base_dir() stays outside public uploads/' );

$dirty_svg_src = $work . '/dirty-icon.svg';
file_put_contents( $dirty_svg_src, '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>evil()</script><path d="M0 0h10v10z"/></svg>' );
$staged = WPPhoto_Package_Importer::inspect_and_stage(
	array(
		array( 'name' => 'dirty-icon.svg', 'tmp_name' => $dirty_svg_src ),
	)
);
$assert( is_array( $staged ) && ! empty( $staged['token'] ), 'WP-03: inspect_and_stage accepts valid SVG package' );
$staged_svg_disk = (string) file_get_contents( $stage_base . '/' . $staged['token'] . '/dirty-icon.svg' );
$assert( false === stripos( $staged_svg_disk, '<script' ) && false === stripos( $staged_svg_disk, 'onload' ), 'WP-03: staged SVG on disk is already sanitized before apply' );
$assert( is_file( $stage_base . '/.htaccess' ) && is_file( $stage_base . '/index.php' ), 'WP-03: staging base writes .htaccess and index.php guards' );

// Applier rejects SVG when user lacks upload permission.
$GLOBALS['__wpp_ra_can_svg'] = false;
$apply_denied = WPPhoto_Package_Importer::apply_staged( $staged['token'], 'media' );
$assert( is_wp_error( $apply_denied ), 'WP-03: apply_as_media blocks SVG for unauthorized subscriber' );

// Applier rejects fake PNG favicon & fake JPG media.
$fake_png_dir = $work . '/fake-fav';
mkdir( $fake_png_dir, 0755, true );
file_put_contents( $fake_png_dir . '/icon-512.png', '<html>not a png</html>' );
$fav_err = WPPhoto_Package_Applier::apply_as_favicon(
	$fake_png_dir,
	array( 'favicon' => array( 'png_file' => 'icon-512.png', 'svg_markup' => '', 'theme_color' => '#3858E9' ) ),
	array()
);
$assert( is_wp_error( $fav_err ) && 'wpphoto_favicon_invalid_png' === $fav_err->get_error_code(), 'WP-03: apply_as_favicon rejects spoofed non-PNG bytes' );

$fake_jpg_dir = $work . '/fake-jpg';
mkdir( $fake_jpg_dir, 0755, true );
file_put_contents( $fake_jpg_dir . '/evil.jpg', '<?php echo 1; ?>' );
$med_err = WPPhoto_Package_Applier::apply_as_media(
	$fake_jpg_dir,
	array( 'items' => array( array( 'name' => 'evil.jpg', 'ext' => 'jpg' ) ) )
);
$assert( is_wp_error( $med_err ), 'WP-03: apply_as_media rejects non-image bytes disguised as .jpg' );

// Zip symlink & Zip Bomb skipped in extract_zip_entries.
$mal_zip = $work . '/mal.zip';
$za      = new ZipArchive();
$za->open( $mal_zip, ZipArchive::CREATE | ZipArchive::OVERWRITE );
$za->addFromString( 'sym.png', $tiny_png );
if ( method_exists( $za, 'setExternalAttributesName' ) ) {
	$za->setExternalAttributesName( 'sym.png', ZipArchive::OPSYS_UNIX, ( 0120777 << 16 ) );
}
$za->addFromString( 'bomb.png', str_repeat( '0', 2097152 ) );
$za->addFromString( 'real.png', $tiny_png );
$za->close();
$extracted = WPPhoto_Package_Importer::extract_zip_entries( $mal_zip );
$ext_names = array_column( is_array( $extracted ) ? $extracted : array(), 'name' );
$assert( array( 'real.png' ) === $ext_names, 'WP-03: extract_zip_entries skips Unix symlinks and Zip Bombs while keeping real.png' );

// -----------------------------------------------------------------------------
// 4. WP-04 (P1): SVG Sanitizer blocks presentation attr external url() & escaped style \75 rl()
// -----------------------------------------------------------------------------
$svg_attack = '<svg xmlns="http://www.w3.org/2000/svg">'
	. '<rect fill="url(https://example.invalid/ext.svg#p)" clip-path="url(https://example.invalid/c.svg#x)" style="stroke: \\75 rl(https://example.invalid/s.svg#a)"/>'
	. '<rect fill="url(#localGrad)" style="stroke: url(#localStroke)"/>'
	. '</svg>';
$svg_clean = WPPhoto_SVG_Sanitizer::sanitize( $svg_attack );
$assert( is_string( $svg_clean ) && false === stripos( $svg_clean, 'example.invalid' ), 'WP-04: strips external url() in fill/clip-path and \\75 rl() in style' );
$assert( false !== strpos( $svg_clean, 'fill="url(#localGrad)"' ) && false !== strpos( $svg_clean, 'url(#localStroke)' ), 'WP-04: preserves safe local url(#id) references' );

// -----------------------------------------------------------------------------
// 5. WP-05 (P1): Discover stale cache fallback, backoff transient, & friendly REST errors
// -----------------------------------------------------------------------------
WPPhoto_Discover_Cache::reset_backoff();
$GLOBALS['__wpp_ra_http_req'] = array();
WPPhoto_Discover_Cache::put(
	array(
		array( 'slug' => 'dune-sunset', 'titleZh' => '沙丘日落', 'thumbUrl' => 'https://photos.motucloud.com/t.webp' ),
	),
	true
);
// Expire fresh transient while keeping 7-day stale backup option intact.
delete_transient( WPPhoto_Discover_Cache::TRANSIENT_PREFIX . 'safe' );
$stale_res = WPPhoto_Motu_Client::search( array( 'category' => 'photo', 'sort' => 'quality', 'commercialSafe' => true, 'limit' => 12, 'page' => 1 ) );
$assert( is_array( $stale_res ) && ! empty( $stale_res['stale'] ) && 'dune-sunset' === ( $stale_res['items'][0]['slug'] ?? '' ), 'WP-05: search() falls back to 7-day stale Discover cache when network fails' );
$assert( WPPhoto_Discover_Cache::is_backoff_open() && 1 === count( $GLOBALS['__wpp_ra_http_req'] ), 'WP-05: request_json() trips backoff after transport failure' );

// Non-default search & collections return friendly Chinese error (no raw cURL error) and make 0 extra HTTP calls during backoff.
$rest_search_err = WPPhoto_REST_Gallery::handle_search( new WP_REST_Request( array( 'q' => 'mountain' ) ) );
$rest_cols_err   = WPPhoto_REST_Gallery::handle_collections( new WP_REST_Request( array( 'limit' => 10 ) ) );
$assert(
	is_wp_error( $rest_search_err )
	&& false === stripos( $rest_search_err->get_error_message(), 'cURL' )
	&& 1 === preg_match( '/\p{Han}/u', $rest_search_err->get_error_message() ),
	'WP-05: handle_search() wraps network error into friendly Chinese message'
);
$assert(
	is_wp_error( $rest_cols_err )
	&& false === stripos( $rest_cols_err->get_error_message(), 'cURL' )
	&& 1 === preg_match( '/\p{Han}/u', $rest_cols_err->get_error_message() ),
	'WP-05: handle_collections() wraps network error into friendly Chinese message'
);
$assert( 1 === count( $GLOBALS['__wpp_ra_http_req'] ), 'WP-05: backoff prevents repeated blocking calls during outage' );
WPPhoto_Discover_Cache::reset_backoff();

// Cleanup temp dir.
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $work, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
foreach ( $it as $f ) {
	if ( $f->isDir() ) {
		@rmdir( $f->getPathname() );
	} else {
		@unlink( $f->getPathname() );
	}
}
@rmdir( $work );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
