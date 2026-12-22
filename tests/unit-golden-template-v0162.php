<?php
/**
 * Offline unit tests for WPPhoto Golden Template v0.16.2:
 * - MULTISITE-STD-2026-20 (M2 site-scoped store, secret scrubbing, blog_id isolation, scope banner, wp_delete_site)
 * - SuiteRegistrar (multisite_profile: M2) + D-54 UsageBeacon opt-in telemetry (default OFF, zero PII, zero secrets)
 * - DEMO-STD-2026-21 DemoFixtures + WP-CLI command (prod guard, idempotent backup, 4 zero-key states, exact reset)
 * - Declarative .tushuo/wpphoto.json recipe selectors + API key mask, .distignore, and <=500L / <=320L file budgets
 *
 * @package WPPhoto
 */

declare(strict_types=1);

error_reporting( E_ALL );

$php_issues = array();
set_error_handler(
	static function ( int $errno, string $errstr, string $errfile, int $errline ) use ( &$php_issues ): bool {
		$php_issues[] = sprintf( '[%d] %s (%s:%d)', $errno, $errstr, basename( $errfile ), $errline );
		return true;
	}
);

$root     = dirname( __DIR__ );
$tmp_base = sys_get_temp_dir() . '/wpphoto-golden-tests-' . getmypid();
$content  = $tmp_base . '/wp-content';
if ( ! is_dir( $content ) ) {
	mkdir( $content, 0777, true );
}

define( 'ABSPATH', $tmp_base . '/' );
define( 'WP_CONTENT_DIR', $content );
define( 'WP_PLUGIN_DIR', dirname( $root ) );
define( 'WPPHOTO_TESTING', true );
define( 'WENPAI_CORE_UNIT_TEST', true );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );

$wp_version = '6.8';

if ( ! class_exists( 'WP_Error', false ) ) {
	class WP_Error {
		private string $code;
		private string $message;
		private $data;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = $data;
		}
		public function get_error_code(): string { return $this->code; }
		public function get_error_message(): string { return $this->message; }
		public function get_error_data() { return $this->data; }
	}
}

if ( ! class_exists( 'WP_CLI', false ) ) {
	class WP_CLI {
		public static array $commands  = array();
		public static array $successes = array();
		public static array $errors    = array();
		public static array $lines     = array();
		public static function add_command( string $name, $callable ): bool {
			self::$commands[ $name ] = $callable;
			return true;
		}
		public static function success( string $msg ): void { self::$successes[] = $msg; }
		public static function error( string $msg ): void { self::$errors[] = $msg; }
		public static function line( string $msg ): void { self::$lines[] = $msg; }
	}
}
define( 'WP_CLI', true );

$GLOBALS['wpphoto_gs'] = array(
	'blog_options' => array( 1 => array(), 2 => array() ),
	'site_options' => array(),
	'transients'   => array( 1 => array(), 2 => array() ),
	'filters'      => array(),
	'crons'        => array( 1 => array(), 2 => array() ),
	'is_multisite' => false,
	'is_network'   => false,
	'current_blog' => 1,
	'blog_stack'   => array(),
	'env_type'     => 'local',
	'redirect_to'  => '',
	'died_msg'     => '',
	'caps'         => array(
		'manage_options'         => true,
		'manage_network_options' => true,
		'upload_files'           => true,
	),
	'sites'        => array(
		1 => (object) array( 'blog_id' => 1, 'domain' => 'site1.local', 'path' => '/' ),
		2 => (object) array( 'blog_id' => 2, 'domain' => 'site2.local', 'path' => '/' ),
	),
);

function is_wp_error( $thing ): bool { return $thing instanceof WP_Error; }
function wp_get_environment_type(): string { return (string) $GLOBALS['wpphoto_gs']['env_type']; }
function is_multisite(): bool { return (bool) $GLOBALS['wpphoto_gs']['is_multisite']; }
function is_network_admin(): bool { return (bool) $GLOBALS['wpphoto_gs']['is_network']; }
function is_admin(): bool { return true; }
function get_current_blog_id(): int { return (int) $GLOBALS['wpphoto_gs']['current_blog']; }
function get_site( $blog_id ) { return $GLOBALS['wpphoto_gs']['sites'][ (int) $blog_id ] ?? null; }
function get_sites( $args = array() ): array {
	$ids = array_keys( $GLOBALS['wpphoto_gs']['sites'] );
	if ( is_array( $args ) && ( $args['fields'] ?? '' ) === 'ids' ) {
		return $ids;
	}
	return array_values( $GLOBALS['wpphoto_gs']['sites'] );
}
function switch_to_blog( $blog_id ): bool {
	$GLOBALS['wpphoto_gs']['blog_stack'][] = $GLOBALS['wpphoto_gs']['current_blog'];
	$GLOBALS['wpphoto_gs']['current_blog'] = (int) $blog_id;
	if ( ! isset( $GLOBALS['wpphoto_gs']['blog_options'][ (int) $blog_id ] ) ) {
		$GLOBALS['wpphoto_gs']['blog_options'][ (int) $blog_id ] = array();
	}
	return true;
}
function restore_current_blog(): bool {
	$prev = array_pop( $GLOBALS['wpphoto_gs']['blog_stack'] );
	if ( null !== $prev ) {
		$GLOBALS['wpphoto_gs']['current_blog'] = (int) $prev;
	}
	return true;
}
function get_option( $name, $default = false ) {
	$bid = get_current_blog_id();
	return array_key_exists( $name, $GLOBALS['wpphoto_gs']['blog_options'][ $bid ] )
		? $GLOBALS['wpphoto_gs']['blog_options'][ $bid ][ $name ]
		: $default;
}
function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ): bool {
	unset( $deprecated, $autoload );
	$bid = get_current_blog_id();
	if ( ! array_key_exists( $name, $GLOBALS['wpphoto_gs']['blog_options'][ $bid ] ) ) {
		$GLOBALS['wpphoto_gs']['blog_options'][ $bid ][ $name ] = $value;
		return true;
	}
	return false;
}
function update_option( $name, $value, $autoload = null ): bool {
	unset( $autoload );
	$bid = get_current_blog_id();
	$old = $GLOBALS['wpphoto_gs']['blog_options'][ $bid ][ $name ] ?? null;
	$GLOBALS['wpphoto_gs']['blog_options'][ $bid ][ $name ] = $value;
	do_action( 'update_option_' . $name, $old, $value, $name );
	return true;
}
function delete_option( $name ): bool {
	$bid = get_current_blog_id();
	unset( $GLOBALS['wpphoto_gs']['blog_options'][ $bid ][ $name ] );
	return true;
}
function delete_blog_option( $blog_id, $name ): bool {
	unset( $GLOBALS['wpphoto_gs']['blog_options'][ (int) $blog_id ][ $name ] );
	return true;
}
function get_site_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['wpphoto_gs']['site_options'] )
		? $GLOBALS['wpphoto_gs']['site_options'][ $name ]
		: $default;
}
function update_site_option( $name, $value ): bool {
	$GLOBALS['wpphoto_gs']['site_options'][ $name ] = $value;
	return true;
}
function delete_site_option( $name ): bool {
	unset( $GLOBALS['wpphoto_gs']['site_options'][ $name ] );
	return true;
}
function get_transient( $name ) {
	$bid = get_current_blog_id();
	return $GLOBALS['wpphoto_gs']['transients'][ $bid ][ $name ] ?? false;
}
function set_transient( $name, $value, $exp = 0 ): bool {
	unset( $exp );
	$bid = get_current_blog_id();
	$GLOBALS['wpphoto_gs']['transients'][ $bid ][ $name ] = $value;
	return true;
}
function delete_transient( $name ): bool {
	$bid = get_current_blog_id();
	unset( $GLOBALS['wpphoto_gs']['transients'][ $bid ][ $name ] );
	return true;
}
function delete_site_transient( $name ): bool {
	unset( $GLOBALS['wpphoto_gs']['site_options'][ '_st_' . $name ] );
	return true;
}
function current_user_can( $cap ): bool { return ! empty( $GLOBALS['wpphoto_gs']['caps'][ (string) $cap ] ); }
function add_filter( $tag, $cb, $prio = 10, $accepted = 1 ): bool {
	$GLOBALS['wpphoto_gs']['filters'][ $tag ][ (int) $prio ][] = array( 'cb' => $cb, 'args' => (int) $accepted );
	return true;
}
function remove_filter( $tag, $cb, $prio = 10 ): bool {
	if ( empty( $GLOBALS['wpphoto_gs']['filters'][ $tag ][ (int) $prio ] ) ) {
		return false;
	}
	foreach ( $GLOBALS['wpphoto_gs']['filters'][ $tag ][ (int) $prio ] as $idx => $item ) {
		if ( $item['cb'] === $cb ) {
			unset( $GLOBALS['wpphoto_gs']['filters'][ $tag ][ (int) $prio ][ $idx ] );
		}
	}
	return true;
}
function apply_filters( $tag, $value, ...$extra ) {
	if ( empty( $GLOBALS['wpphoto_gs']['filters'][ $tag ] ) ) {
		return $value;
	}
	ksort( $GLOBALS['wpphoto_gs']['filters'][ $tag ] );
	foreach ( $GLOBALS['wpphoto_gs']['filters'][ $tag ] as $list ) {
		foreach ( $list as $item ) {
			$all   = array_merge( array( $value ), $extra );
			$slice = array_slice( $all, 0, max( 1, $item['args'] ) );
			$value = call_user_func_array( $item['cb'], $slice );
		}
	}
	return $value;
}
function add_action( $tag, $cb, $prio = 10, $accepted = 1 ): bool { return add_filter( $tag, $cb, $prio, $accepted ); }
function do_action( $tag, ...$args ): void {
	if ( empty( $GLOBALS['wpphoto_gs']['filters'][ $tag ] ) ) {
		return;
	}
	ksort( $GLOBALS['wpphoto_gs']['filters'][ $tag ] );
	foreach ( $GLOBALS['wpphoto_gs']['filters'][ $tag ] as $list ) {
		foreach ( $list as $item ) {
			$slice = array_slice( $args, 0, max( 0, $item['args'] ) );
			call_user_func_array( $item['cb'], $slice );
		}
	}
}
function doing_action( $tag = null ): bool { unset( $tag ); return false; }
function wp_doing_cron(): bool { return false; }
function wp_next_scheduled( $hook ) {
	$bid = get_current_blog_id();
	return $GLOBALS['wpphoto_gs']['crons'][ $bid ][ $hook ] ?? false;
}
function wp_schedule_event( $ts, $rec, $hook ): bool {
	unset( $rec );
	$bid = get_current_blog_id();
	$GLOBALS['wpphoto_gs']['crons'][ $bid ][ $hook ] = (int) $ts;
	return true;
}
function wp_clear_scheduled_hook( $hook ): int {
	$bid = get_current_blog_id();
	unset( $GLOBALS['wpphoto_gs']['crons'][ $bid ][ $hook ] );
	return 1;
}
function register_activation_hook( $file, $cb ): void { unset( $file, $cb ); }
function register_deactivation_hook( $file, $cb ): void { unset( $file ); $GLOBALS['wpphoto_gs']['deact_cb'] = $cb; }
function load_plugin_textdomain( $d, $dep = false, $p = '' ): bool { unset( $d, $dep, $p ); return true; }
function plugin_dir_path( $file ): string { return rtrim( dirname( (string) $file ), '/\\' ) . '/'; }
function plugin_dir_url( $file ): string { unset( $file ); return '/wp-content/plugins/wpphoto/'; }
function plugin_basename( $file ): string { return 'wpphoto/' . basename( (string) $file ); }
function __( $text, $domain = 'default' ): string { unset( $domain ); return (string) $text; }
function _e( $text, $domain = 'default' ): void { unset( $domain ); echo (string) $text; }
function esc_html( $text ): string { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ): string { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_textarea( $text ): string { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ): string { return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $url ): string { return (string) $url; }
function esc_html__( $text, $domain = 'default' ): string { unset( $domain ); return esc_html( $text ); }
function esc_attr__( $text, $domain = 'default' ): string { unset( $domain ); return esc_attr( $text ); }
function esc_html_e( $text, $domain = 'default' ): void { unset( $domain ); echo esc_html( $text ); }
function esc_attr_e( $text, $domain = 'default' ): void { unset( $domain ); echo esc_attr( $text ); }
function wp_kses( $html, $allowed = array() ): string { unset( $allowed ); return (string) $html; }
function wp_kses_allowed_html( $ctx = '' ): array { unset( $ctx ); return array(); }
function wp_kses_post( $html ): string { return (string) $html; }
function sanitize_key( $key ): string { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function sanitize_text_field( $str ): string { return trim( strip_tags( (string) $str ) ); }
function sanitize_html_class( $cls, $fallback = '' ): string {
	$clean = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $cls );
	return '' !== $clean ? $clean : (string) $fallback;
}
function absint( $val ): int { return abs( (int) $val ); }
function wp_parse_args( $args, $defaults = array() ): array { return is_array( $args ) ? array_merge( $defaults, $args ) : $defaults; }
function wp_unslash( $val ) { return $val; }
function wp_json_encode( $data, $opts = 0 ) { return json_encode( $data, $opts | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
function admin_url( $path = '' ): string { return '/wp-admin/' . ltrim( (string) $path, '/' ); }
function network_admin_url( $path = '' ): string { return '/wp-admin/network/' . ltrim( (string) $path, '/' ); }
function home_url( $path = '' ): string { return '/site-root/' . ltrim( (string) $path, '/' ); }
function site_url( $path = '' ): string { return '/site-root/' . ltrim( (string) $path, '/' ); }
function rest_url( $path = '' ): string { return '/wp-json/' . ltrim( (string) $path, '/' ); }
function wp_salt( $scheme = 'auth' ): string { return 'wpphoto-unit-salt-' . $scheme; }
function get_bloginfo( $show = '' ): string { return 'version' === $show ? '6.8' : '文派演示站'; }
function get_locale(): string { return 'zh_CN'; }
function add_query_arg( $args, $url = '' ): string {
	$sep = false === strpos( (string) $url, '?' ) ? '?' : '&';
	return (string) $url . $sep . http_build_query( (array) $args );
}
function wp_create_nonce( $action = -1 ): string { return 'nonce-' . (string) $action; }
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ): string {
	unset( $referer );
	$out = '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '" />';
	if ( $display ) { echo $out; }
	return $out;
}
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ): bool {
	$given = $_POST[ $query_arg ] ?? '';
	if ( $given !== 'nonce-' . (string) $action ) {
		throw new RuntimeException( 'Invalid nonce' );
	}
	return true;
}
function settings_fields( $group ): void { echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '" />'; }
function get_settings_errors( $s = '' ): array { unset( $s ); return array(); }
function register_setting( $g, $n, $args = array() ): void { unset( $g, $n, $args ); }
function checked( $checked, $current = true, $display = true ): string {
	$res = ( (bool) $checked === (bool) $current ) ? ' checked="checked"' : '';
	if ( $display ) { echo $res; }
	return $res;
}
function selected( $selected, $current = true, $display = true ): string {
	$res = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
	if ( $display ) { echo $res; }
	return $res;
}
function disabled( $disabled, $current = true, $display = true ): string {
	$res = ( (bool) $disabled === (bool) $current ) ? ' disabled="disabled"' : '';
	if ( $display ) { echo $res; }
	return $res;
}
function add_menu_page( $pt, $mt, $cap, $slug ): string { unset( $pt, $mt, $cap ); return 'toplevel_page_' . $slug; }
function add_submenu_page( $parent, $pt, $mt, $cap, $slug ): string { unset( $pt, $mt, $cap ); return $parent . '_page_' . $slug; }
function add_options_page( $pt, $mt, $cap, $slug ): string { return add_submenu_page( 'options-general.php', $pt, $mt, $cap, $slug ); }
function add_media_page( $pt, $mt, $cap, $slug ): string { return add_submenu_page( 'upload.php', $pt, $mt, $cap, $slug ); }
function remove_submenu_page( $p, $s ): bool { unset( $p, $s ); return true; }
function wp_safe_redirect( $loc ): bool { $GLOBALS['wpphoto_gs']['redirect_to'] = (string) $loc; return true; }
function wp_die( $msg = '' ): void { $GLOBALS['wpphoto_gs']['died_msg'] = (string) $msg; }
function get_posts( $args = array() ): array { unset( $args ); return array(); }
function wp_image_editor_supports( $args = array() ): bool { unset( $args ); return true; }
function wp_max_upload_size(): int { return 33554432; }
function size_format( $bytes, $dec = 0 ): string { unset( $dec ); return ( (int) ( (int) $bytes / 1048576 ) ) . ' MB'; }
function get_editable_roles(): array {
	return array(
		'administrator' => array( 'name' => 'Administrator' ),
		'editor'        => array( 'name' => 'Editor' ),
	);
}

$GLOBALS['wpphoto_gs']['is_multisite'] = true;
require_once $root . '/wpphoto.php';
do_action( 'plugins_loaded' );
do_action( 'init' );
$GLOBALS['wpphoto_gs']['is_multisite'] = false;

$passed = 0;
$failed = 0;
$assert = static function ( bool $cond, string $label ) use ( &$passed, &$failed ): void {
	if ( $cond ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
};

// 1. SuiteRegistrar M2 + UsageBeacon default OFF, zero PII, zero API key leak.
$beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon( 'wpphoto' );
$assert( null !== $beacon, 'SuiteRegistrar registered UsageBeacon for wpphoto' );
$assert( false === WPPhoto_Telemetry::is_opted_in(), 'telemetry_opt_in defaults strictly to false' );
$assert( false === $beacon->is_opted_in() && false === $beacon->can_send(), 'UsageBeacon cannot send when opt-in is default false' );
$assert( false === wp_next_scheduled( WPPhoto_Telemetry::CRON_HOOK ), 'No telemetry cron scheduled while opted out' );
$assert( isset( WP_CLI::$commands['wpphoto demo'] ), 'WP-CLI command wp wpphoto demo is registered' );

$diag = apply_filters( 'wenpai_site_diagnostics', array() );
$assert(
	isset( $diag['wpphoto']['multisite'] ) && 'M2' === ( $diag['wpphoto']['multisite']['profile'] ?? '' ) && 'site_only' === ( $diag['wpphoto']['multisite']['mode'] ?? '' ),
	'SuiteRegistrar exposes multisite_profile=M2 and mode=site_only in wenpai_site_diagnostics'
);

update_option(
	'wpphoto_settings',
	array_merge(
		WPPhoto_Multisite_Store::defaults(),
		array( 'motu_api_key' => 'mp_live_secret_never_leak_999' )
	)
);
update_option( 'wpphoto_motu_api_key', 'mp_live_secret_never_leak_999' );
$payload_json = (string) wp_json_encode( $beacon->build_payload() );
$assert(
	false === strpos( $payload_json, 'mp_live_secret_never_leak_999' )
		&& false === strpos( $payload_json, 'site-root' ),
	'UsageBeacon payload leaks zero Motu API keys and zero domain PII'
);

$exported      = WPPhoto_Multisite_Store::export_scrubbed_config();
$exported_json = (string) wp_json_encode( $exported );
$assert(
	false === strpos( $exported_json, 'mp_live_secret_never_leak_999' ),
	'MultisiteOptionStore export_config scrubs motu_api_key secret unconditionally'
);

// POST opt-in enforces manage_options & nonce.
$GLOBALS['wpphoto_gs']['caps']['manage_options'] = false;
WPPhoto_Telemetry::handle_post_save();
$assert( '' !== $GLOBALS['wpphoto_gs']['died_msg'] && false === WPPhoto_Telemetry::is_opted_in(), 'Telemetry POST handler denies non-admin users' );
$GLOBALS['wpphoto_gs']['caps']['manage_options'] = true;
$_POST['_wpnonce']                               = 'nonce-' . WPPhoto_Telemetry::NONCE_ACTION;
$_POST[ WPPhoto_Telemetry::OPT_IN_OPTION ]       = '1';
WPPhoto_Telemetry::handle_post_save();
$assert( true === WPPhoto_Telemetry::is_opted_in() && false !== wp_next_scheduled( WPPhoto_Telemetry::CRON_HOOK ), 'Telemetry opt-in enables flag and schedules weekly cron' );
WPPhoto_Telemetry::set_opt_in( false );
$assert( false === WPPhoto_Telemetry::is_opted_in() && false === wp_next_scheduled( WPPhoto_Telemetry::CRON_HOOK ), 'Disabling telemetry unschedules weekly cron' );

// 2. Multisite M2 site isolation, scope banner, and wp_delete_site cleanup.
$GLOBALS['wpphoto_gs']['is_multisite'] = true;
WPPhoto_Multisite_Store::reset_for_tests();
WPPhoto_Multisite_Store::register_cleanup_hook();

WPPhoto_Multisite_Store::store()->save( array( 'default_variant' => 'preview_1920' ), false );
switch_to_blog( 2 );
WPPhoto_Multisite_Store::store()->save( array( 'default_variant' => 'preview_1280' ), false );
$blog2_cache = WPPhoto_Multisite_Store::scoped_cache_dir();
if ( ! is_dir( $blog2_cache ) ) {
	mkdir( $blog2_cache, 0777, true );
}
file_put_contents( $blog2_cache . 'pick.json', '{}' );
$assert( 'preview_1280' === WPPhoto_Multisite_Store::store()->get( 'default_variant' ), 'Blog 2 reads isolated preview_1280 variant' );
restore_current_blog();
$assert( 'preview_1920' === WPPhoto_Multisite_Store::store()->get( 'default_variant' ), 'Blog 1 retains preview_1920 variant without cross-site bleed' );

ob_start();
WPPhoto_Multisite_Store::render_scope_banner();
$banner_html = (string) ob_get_clean();
$assert(
	false !== strpos( $banner_html, 'data-wenpai-ms-scope="site"' )
		&& false !== strpos( $banner_html, '文派多站点' )
		&& false === strpos( $banner_html, '文派' . '站群' ),
	'Multisite M2 scope banner uses 文派多站点 terminology and data-wenpai-ms-scope="site"'
);

do_action( 'wp_delete_site', (object) array( 'blog_id' => 2 ) );
switch_to_blog( 2 );
$blog2_opts = get_option( 'wpphoto_settings', null );
restore_current_blog();
$assert( null === $blog2_opts && ! is_dir( $blog2_cache ), 'wp_delete_site purges deleted subsite options and scoped cache directory' );

// 3. DemoFixtures + WP-CLI: production guard, idempotent backup, 4 zero-key states, exact reset.
$GLOBALS['wpphoto_gs']['is_multisite'] = false;
$GLOBALS['wpphoto_gs']['blog_options'] = array( 1 => array(), 2 => array() );
$orig_settings = array_merge( WPPhoto_Multisite_Store::defaults(), array( 'default_variant' => 'preview_1280', 'preupload_watermark' => true ) );
update_option( 'wpphoto_settings', $orig_settings );

$GLOBALS['wpphoto_gs']['env_type'] = 'production';
$blocked = WPPhoto_Demo_Fixtures::seed( 'demo', false );
$assert( is_wp_error( $blocked ) && 'wpphoto_demo_prod_blocked' === $blocked->get_error_code(), 'DemoFixtures refuses production environment without --allow-prod' );
$allowed_prod = WPPhoto_Demo_Fixtures::seed( 'demo', true );
$assert( is_array( $allowed_prod ) && true === $allowed_prod['active'], 'DemoFixtures allows production when allow_prod=true' );
WPPhoto_Demo_Fixtures::reset( true );
$GLOBALS['wpphoto_gs']['env_type'] = 'local';
$assert( true === ( get_option( 'wpphoto_settings' )['preupload_watermark'] ?? false ), 'Reset restores exact pre-demo wpphoto_settings' );

$cli = new WPPhoto_Demo_CLI();
foreach ( array( 'empty', 'demo', 'error', 'multisite' ) as $st ) {
	$cli->seed( array(), array( 'state' => $st ) );
	$cur    = WPPhoto_Demo_Fixtures::status();
	$seeded = get_option( 'wpphoto_settings', array() );
	$assert(
		true === $cur['active']
			&& $st === $cur['state']
			&& true === $cur['has_backup']
			&& '' === ( $seeded['motu_api_key'] ?? '' )
			&& false === get_option( 'wpphoto_motu_api_key', false ),
		"WP-CLI demo seed applies state={$st} with zero real API keys and idempotent backup"
	);
}
WPPhoto_Demo_Fixtures::seed( 'error' );
$err_notice = WPPhoto_Demo_Fixtures::active_notice();
$assert( is_array( $err_notice ) && false !== strpos( $err_notice['text'], '演示故障态' ), 'Error demo state exposes controlled offline fallback notice' );

$cli->reset( array(), array() );
$residual = array_filter(
	array_keys( $GLOBALS['wpphoto_gs']['blog_options'][1] ),
	static function ( string $k ): bool { return 0 === strpos( $k, '_wpphoto_demo_' ); }
);
$assert(
	false === WPPhoto_Demo_Fixtures::status()['active']
		&& true === ( get_option( 'wpphoto_settings' )['preupload_watermark'] ?? false )
		&& empty( $residual ),
	'DemoFixtures::reset restores exact prior state and leaves zero _wpphoto_demo_* keys'
);

// 4. Declarative .tushuo/wpphoto.json selectors + API key mask against rendered views.
$recipe_raw = (string) file_get_contents( $root . '/.tushuo/wpphoto.json' );
$recipe     = json_decode( $recipe_raw, true );
$assert(
	is_array( $recipe )
		&& 'tutorial' === ( $recipe['preset'] ?? '' )
		&& 'upload.php?page=wpphoto' === ( $recipe['wpAdminPath'] ?? '' )
		&& 4 === count( $recipe['shots'] ?? array() )
		&& 1 === count( $recipe['shots'][2]['masks'] ?? array() ),
	'.tushuo/wpphoto.json parses cleanly with 4 shots and motu_api_key input mask'
);

WPPhoto_Demo_Fixtures::seed( 'demo' );
$rendered_tabs = array();
foreach ( array( 'overview', 'gallery', 'settings', 'help' ) as $tab ) {
	$_GET['tab'] = $tab;
	if ( 'settings' === $tab ) {
		$_GET['mode']    = 'advanced';
		$_GET['section'] = 'gallery';
	} else {
		unset( $_GET['mode'], $_GET['section'] );
	}
	ob_start();
	WPPhoto_Admin::render_page();
	$rendered_tabs[ $tab ] = (string) ob_get_clean();
}
$_GET['tab'] = 'settings';
unset( $_GET['mode'], $_GET['section'] );
ob_start();
WPPhoto_Admin::render_page();
$rendered_settings_simple = (string) ob_get_clean();
WPPhoto_Demo_Fixtures::reset();

$assert(
	false !== strpos( $rendered_tabs['overview'], 'data-wpphoto-overview' )
		&& false !== strpos( $rendered_tabs['overview'], 'id="wpphoto-daily-body"' )
		&& false !== strpos( $rendered_tabs['overview'], 'data-wenpai-drawer-toggle="wpphoto-overview-drawer"' ),
	'Overview view contains all .tushuo overview shot selectors'
);
$assert(
	false !== strpos( $rendered_tabs['gallery'], 'id="wpphoto-gallery-q"' )
		&& false !== strpos( $rendered_tabs['gallery'], 'id="wpphoto-quota-inline"' )
		&& false !== strpos( $rendered_tabs['gallery'], 'id="wpphoto-gallery-grid"' )
		&& false !== strpos( $rendered_tabs['gallery'], 'id="wpphoto-inline-key-input"' ),
	'Gallery view contains all .tushuo gallery-search shot selectors'
);
$assert(
	false !== strpos( $rendered_settings_simple, 'data-wpphoto-settings-form' )
		&& false !== strpos( $rendered_settings_simple, 'id="wenpai-f-wpphoto_settings-default_variant"' )
		&& false !== strpos( $rendered_settings_simple, 'id="wenpai-f-wpphoto_settings-preupload_strip_exif"' )
		&& false !== strpos( $rendered_tabs['settings'], 'id="wenpai-f-wpphoto_settings-motu_api_key"' ),
	'Settings view contains all .tushuo settings-and-api selectors and masked motu_api_key input'
);
$assert(
	false !== strpos( $rendered_tabs['help'], 'data-wenpai-telemetry-card="1"' )
		&& false !== strpos( $rendered_tabs['help'], 'wpcy.com/document' ),
	'Help view contains D-54 telemetry opt-in card and canonical wpcy.com/document link'
);

$distignore = (string) file_get_contents( $root . '/.distignore' );
$assert( false !== strpos( $distignore, '.tushuo' ), '.distignore excludes .tushuo directory' );

// File line budgets & zero PHP warnings/notices.
$over_500 = array();
$it       = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes' ) );
foreach ( $it as $f ) {
	if ( $f->isFile() && 'php' === $f->getExtension() ) {
		$lc = count( file( $f->getPathname() ) );
		if ( $lc > 500 ) {
			$over_500[] = $f->getFilename() . ':' . $lc;
		}
	}
}
$assert( empty( $over_500 ) && count( file( $root . '/wpphoto.php' ) ) <= 500, 'All WPPhoto business PHP files are <= 500 lines: ' . implode( ', ', $over_500 ) );
$assert(
	count( file( $root . '/includes/demo/class-wpphoto-demo-catalog.php' ) ) <= 320
		&& count( file( $root . '/includes/demo/class-wpphoto-demo-fixtures.php' ) ) <= 320
		&& count( file( $root . '/includes/demo/class-wpphoto-demo-cli.php' ) ) <= 320,
	'All WPPhoto Demo module files are <= 320 lines'
);
$assert( empty( $php_issues ), 'Zero PHP warnings/notices during WPPhoto Golden Template unit tests: ' . implode( '; ', $php_issues ) );

echo "WPPhoto Golden Template v0.16.2 unit tests: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
