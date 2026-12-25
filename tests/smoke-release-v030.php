<?php
/**
 * Wave 2 W2-9 regression suite for WPPhoto 0.3.0 release metadata,
 * deactivation & uninstall Cron hygiene (single-site + Multisite),
 * and languages/wpphoto.pot gettext completeness.
 *
 * Usage:
 *   php tests/smoke-release-v030.php
 *
 * @package WPPhoto
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'WPPHOTO_TESTING' ) ) {
	define( 'WPPHOTO_TESTING', true );
}
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', 'wpphoto/wpphoto.php' );
}

$GLOBALS['wpphoto_rel_multisite']      = false;
$GLOBALS['wpphoto_rel_current_blog']   = 1;
$GLOBALS['wpphoto_rel_site_ids']       = array( 1, 2, 3 );
$GLOBALS['wpphoto_rel_blog_options']   = array();
$GLOBALS['wpphoto_rel_site_options']   = array();
$GLOBALS['wpphoto_rel_transients']     = array();
$GLOBALS['wpphoto_rel_cleared_crons']  = array();
$GLOBALS['wpphoto_rel_deact_cb']       = null;
$GLOBALS['wpphoto_rel_wpdb_queries']   = array();

function plugin_dir_path( $file ) {
	return rtrim( dirname( (string) $file ), '/\\' ) . '/';
}
function plugin_dir_url( $file ) {
	unset( $file );
	return 'https://example.test/wp-content/plugins/wpphoto/';
}
function plugin_basename( $file ) {
	return basename( dirname( (string) $file ) ) . '/' . basename( (string) $file );
}
function add_action( $hook, $cb, $priority = 10, $args = 1 ) {
	unset( $hook, $cb, $priority, $args );
	return true;
}
function add_filter( $hook, $cb, $priority = 10, $args = 1 ) {
	unset( $hook, $cb, $priority, $args );
	return true;
}
function register_deactivation_hook( $file, $cb ) {
	unset( $file );
	$GLOBALS['wpphoto_rel_deact_cb'] = $cb;
}
function is_multisite() {
	return ! empty( $GLOBALS['wpphoto_rel_multisite'] );
}
function get_sites( $args = array() ) {
	unset( $args );
	return $GLOBALS['wpphoto_rel_site_ids'];
}
function switch_to_blog( $blog_id ) {
	$GLOBALS['wpphoto_rel_current_blog'] = (int) $blog_id;
	return true;
}
function restore_current_blog() {
	$GLOBALS['wpphoto_rel_current_blog'] = 1;
	return true;
}
function update_option( $key, $val ) {
	$b = (int) $GLOBALS['wpphoto_rel_current_blog'];
	$GLOBALS['wpphoto_rel_blog_options'][ $b ][ (string) $key ] = $val;
	return true;
}
function get_option( $key, $default = null ) {
	$b = (int) $GLOBALS['wpphoto_rel_current_blog'];
	return isset( $GLOBALS['wpphoto_rel_blog_options'][ $b ] ) && array_key_exists( (string) $key, $GLOBALS['wpphoto_rel_blog_options'][ $b ] )
		? $GLOBALS['wpphoto_rel_blog_options'][ $b ][ (string) $key ]
		: $default;
}
function delete_option( $key ) {
	$b = (int) $GLOBALS['wpphoto_rel_current_blog'];
	unset( $GLOBALS['wpphoto_rel_blog_options'][ $b ][ (string) $key ] );
	return true;
}
function delete_site_option( $key ) {
	unset( $GLOBALS['wpphoto_rel_site_options'][ (string) $key ] );
	return true;
}
function set_transient( $key, $val ) {
	$b = (int) $GLOBALS['wpphoto_rel_current_blog'];
	$GLOBALS['wpphoto_rel_transients'][ $b ][ (string) $key ] = $val;
	return true;
}
function delete_transient( $key ) {
	$b = (int) $GLOBALS['wpphoto_rel_current_blog'];
	unset( $GLOBALS['wpphoto_rel_transients'][ $b ][ (string) $key ] );
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	$b = (int) $GLOBALS['wpphoto_rel_current_blog'];
	$GLOBALS['wpphoto_rel_cleared_crons'][ $b ][] = (string) $hook;
	return 1;
}

class WPPhoto_Release_Mock_WPDB {
	public $options = 'wp_options';
	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}
	public function prepare( $query ) {
		$args = func_get_args();
		array_shift( $args );
		foreach ( $args as $arg ) {
			$pos = strpos( $query, '%s' );
			if ( false !== $pos ) {
				$query = substr_replace( $query, "'" . addslashes( (string) $arg ) . "'", $pos, 2 );
			}
		}
		return $query;
	}
	public function query( $sql ) {
		$b = (int) $GLOBALS['wpphoto_rel_current_blog'];
		$GLOBALS['wpphoto_rel_wpdb_queries'][ $b ][] = (string) $sql;
		return 1;
	}
}
$GLOBALS['wpdb'] = new WPPhoto_Release_Mock_WPDB();

$repo_root = dirname( __DIR__ );
$passed    = 0;
$failed    = 0;

function wpphoto_rel_assert( $cond, $label ) {
	global $passed, $failed;
	if ( $cond ) {
		++$passed;
		echo "PASS: {$label}\n";
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
}

// 1. Boot wpphoto.php and verify 0.3.0 header metadata, Domain Path, and constant parity.
require_once $repo_root . '/wpphoto.php';

$main_src   = (string) file_get_contents( $repo_root . '/wpphoto.php' );
$readme_src = (string) file_get_contents( $repo_root . '/readme.txt' );
$md_src     = (string) file_get_contents( $repo_root . '/README.md' );

wpphoto_rel_assert(
	defined( 'WPPHOTO_VERSION' ) && '0.3.0' === WPPHOTO_VERSION,
	'WPPHOTO_VERSION constant equals 0.3.0'
);
wpphoto_rel_assert(
	1 === preg_match( '/^\s*\*\s*Version:\s*0\.3\.0\s*$/m', $main_src )
		&& 1 === preg_match( '/^\s*\*\s*Plugin Name:\s*文派图库\s*$/mu', $main_src )
		&& 1 === preg_match( '/^\s*\*\s*Requires at least:\s*6\.2\s*$/m', $main_src )
		&& 1 === preg_match( '/^\s*\*\s*Tested up to:\s*7\.2\s*$/m', $main_src )
		&& 1 === preg_match( '/^\s*\*\s*Requires PHP:\s*7\.4\s*$/m', $main_src )
		&& 1 === preg_match( '/^\s*\*\s*Text Domain:\s*wpphoto\s*$/m', $main_src )
		&& 1 === preg_match( '/^\s*\*\s*Domain Path:\s*\/languages\s*$/m', $main_src )
		&& 1 === preg_match( '/^\s*\*\s*Update URI:\s*https:\/\/updates\.wenpai\.net\s*$/m', $main_src ),
	'wpphoto.php header declares Version 0.3.0, Domain Path /languages, PHP 7.4, WP 6.2, Tested up to 7.2, and Update URI'
);
wpphoto_rel_assert(
	1 === preg_match( '/^Stable tag:\s*0\.3\.0\s*$/m', $readme_src )
		&& 1 === preg_match( '/^=\s*0\.3\.0\s*=\s*$/m', $readme_src )
		&& false !== strpos( $md_src, '`0.3.0`' )
		&& false === strpos( $md_src, '0.3.0-alpha' ),
	'readme.txt Stable tag and top Changelog section match 0.3.0 alongside README.md'
);

// Verify zero runtime 0.3.0-alpha literals remain in wpphoto.php or includes/.
$alpha_leaks = array();
$it          = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $repo_root . '/includes' ) );
$scan_files  = array( $repo_root . '/wpphoto.php' );
foreach ( $it as $finfo ) {
	if ( $finfo->isFile() && 'php' === strtolower( $finfo->getExtension() ) ) {
		$scan_files[] = $finfo->getPathname();
	}
}
foreach ( $scan_files as $php_path ) {
	$tokens = token_get_all( (string) file_get_contents( $php_path ) );
	foreach ( $tokens as $tok ) {
		if ( is_array( $tok ) && in_array( $tok[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}
		$text = is_array( $tok ) ? $tok[1] : $tok;
		if ( false !== strpos( $text, '0.3.0-alpha' ) ) {
			$alpha_leaks[] = basename( $php_path );
		}
	}
}
wpphoto_rel_assert(
	empty( $alpha_leaks ),
	'Zero non-comment 0.3.0-alpha literals remain in wpphoto.php and includes/'
);

// 2. Deactivation hook Cron cleanup on single-site and network-wide Multisite.
wpphoto_rel_assert(
	'wpphoto_deactivate' === $GLOBALS['wpphoto_rel_deact_cb'],
	'register_deactivation_hook binds wpphoto_deactivate'
);
$GLOBALS['wpphoto_rel_cleared_crons'] = array();
wpphoto_deactivate( false );
wpphoto_rel_assert(
	isset( $GLOBALS['wpphoto_rel_cleared_crons'][1] )
		&& in_array( 'wpphoto_daily_pick_refresh', $GLOBALS['wpphoto_rel_cleared_crons'][1], true ),
	'wpphoto_deactivate(false) clears wpphoto_daily_pick_refresh on single-site'
);

$GLOBALS['wpphoto_rel_multisite']     = true;
$GLOBALS['wpphoto_rel_cleared_crons'] = array();
wpphoto_deactivate( true );
wpphoto_rel_assert(
	in_array( 'wpphoto_daily_pick_refresh', $GLOBALS['wpphoto_rel_cleared_crons'][1] ?? array(), true )
		&& in_array( 'wpphoto_daily_pick_refresh', $GLOBALS['wpphoto_rel_cleared_crons'][2] ?? array(), true )
		&& in_array( 'wpphoto_daily_pick_refresh', $GLOBALS['wpphoto_rel_cleared_crons'][3] ?? array(), true )
		&& 1 === $GLOBALS['wpphoto_rel_current_blog'],
	'wpphoto_deactivate(true) clears wpphoto_daily_pick_refresh across all Multisite blogs and restores blog 1'
);

// 3. uninstall.php Cron, option, and transient cleanup on single-site while preserving site_icon.
$option_keys = array(
	'wpphoto_settings',
	'wpphoto_gallery_settings',
	'wpphoto_motu_api_key',
	'wpphoto_site_icon_meta',
	'wpphoto_daily_quota_v1',
	'wpphoto_icon_daily_quota_v1',
	'wpphoto_icons_library_v1',
);
$GLOBALS['wpphoto_rel_multisite']     = false;
$GLOBALS['wpphoto_rel_current_blog']  = 1;
$GLOBALS['wpphoto_rel_cleared_crons'] = array();
$GLOBALS['wpphoto_rel_wpdb_queries']  = array();
foreach ( $option_keys as $k ) {
	update_option( $k, 'seeded' );
}
update_option( 'site_icon', 42 );
set_transient( 'wpphoto_mp_daily_v2', array( 'slug' => 'demo' ) );
set_transient( 'wpphoto_mp_daily', array( 'slug' => 'legacy' ) );

require $repo_root . '/uninstall.php';

$single_opts_clean = true;
foreach ( $option_keys as $k ) {
	if ( null !== get_option( $k, null ) ) {
		$single_opts_clean = false;
	}
}
wpphoto_rel_assert(
	$single_opts_clean
		&& in_array( 'wpphoto_daily_pick_refresh', $GLOBALS['wpphoto_rel_cleared_crons'][1] ?? array(), true )
		&& empty( $GLOBALS['wpphoto_rel_transients'][1] )
		&& ! empty( $GLOBALS['wpphoto_rel_wpdb_queries'][1] )
		&& 42 === (int) get_option( 'site_icon', 0 ),
	'uninstall.php unconditionally clears wpphoto_daily_pick_refresh, 7 options, and transients on single-site while keeping site_icon'
);

// 4. uninstall.php Cron, option, and site_option cleanup across Multisite sub-sites.
$GLOBALS['wpphoto_rel_multisite']     = true;
$GLOBALS['wpphoto_rel_current_blog']  = 1;
$GLOBALS['wpphoto_rel_cleared_crons'] = array();
$GLOBALS['wpphoto_rel_wpdb_queries']  = array();
foreach ( $GLOBALS['wpphoto_rel_site_ids'] as $bid ) {
	switch_to_blog( $bid );
	foreach ( $option_keys as $k ) {
		update_option( $k, 'ms_' . $bid );
		$GLOBALS['wpphoto_rel_site_options'][ $k ] = 'net_' . $k;
	}
	update_option( 'site_icon', 100 + $bid );
	set_transient( 'wpphoto_mp_daily_v2', array( 'blog' => $bid ) );
}
restore_current_blog();

require $repo_root . '/uninstall.php';

$ms_ok = ( 1 === $GLOBALS['wpphoto_rel_current_blog'] ) && empty( $GLOBALS['wpphoto_rel_site_options'] );
foreach ( $GLOBALS['wpphoto_rel_site_ids'] as $bid ) {
	if ( ! in_array( 'wpphoto_daily_pick_refresh', $GLOBALS['wpphoto_rel_cleared_crons'][ $bid ] ?? array(), true ) ) {
		$ms_ok = false;
	}
	if ( empty( $GLOBALS['wpphoto_rel_wpdb_queries'][ $bid ] ) || ! empty( $GLOBALS['wpphoto_rel_transients'][ $bid ] ) ) {
		$ms_ok = false;
	}
	switch_to_blog( $bid );
	foreach ( $option_keys as $k ) {
		if ( null !== get_option( $k, null ) ) {
			$ms_ok = false;
		}
	}
	if ( ( 100 + $bid ) !== (int) get_option( 'site_icon', 0 ) ) {
		$ms_ok = false;
	}
}
restore_current_blog();
wpphoto_rel_assert(
	$ms_ok,
	'uninstall.php clears wpphoto_daily_pick_refresh, blog options, network options, and transients across all Multisite blogs while keeping site_icon'
);

// 5. Verify languages/wpphoto.pot exists, matches version 0.3.0, and covers gettext catalog.
$pot_path = $repo_root . '/languages/wpphoto.pot';
$pot_src  = is_file( $pot_path ) ? (string) file_get_contents( $pot_path ) : '';
$msgid_n  = preg_match_all( '/^msgid\s+"/m', $pot_src );
$ref_n    = preg_match_all( '/^#:\s+/m', $pot_src );
wpphoto_rel_assert(
	is_file( $pot_path )
		&& filesize( $pot_path ) > 20000
		&& false !== strpos( $pot_src, '"Project-Id-Version: 文派图库 0.3.0\n"' )
		&& false !== strpos( $pot_src, '"X-Domain: wpphoto\n"' )
		&& false === strpos( $pot_src, '0.3.0-alpha' )
		&& false === strpos( $pot_src, 'wordpress.org/support/plugin' )
		&& false === strpos( $pot_src, 'gapp-' )
		&& $msgid_n >= 550
		&& $ref_n >= 650,
	"languages/wpphoto.pot exists with clean headers, Project-Id-Version 0.3.0, X-Domain wpphoto, {$msgid_n} msgids, and {$ref_n} source references"
);
wpphoto_rel_assert(
	false !== strpos( $main_src, "add_action( 'init', 'wpphoto_load_textdomain'" )
		&& false === strpos( substr( $main_src, (int) strpos( $main_src, 'function wpphoto_boot' ) ), 'load_plugin_textdomain' ),
	'wpphoto.php defers load_plugin_textdomain() strictly to init (WP 6.7+ compliant)'
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
