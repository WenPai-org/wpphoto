<?php
/**
 * Offline PHP CLI test for WPPhoto PluginCore UpdaterClient, WP 6.9+ Abilities,
 * and EcoServiceGuard integration.
 *
 * Usage: php tests/smoke-plugincore-abilities.php
 *
 * @package WPPhoto
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'WPPHOTO_TESTING' ) ) {
	define( 'WPPHOTO_TESTING', true );
}
if ( ! defined( 'WPPHOTO_VERSION' ) ) {
	define( 'WPPHOTO_VERSION', '0.3.0-alpha' );
}
if ( ! defined( 'WPPHOTO_DIR' ) ) {
	define( 'WPPHOTO_DIR', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'WPPHOTO_BASENAME' ) ) {
	define( 'WPPHOTO_BASENAME', 'wpphoto/wpphoto.php' );
}

$GLOBALS['wpphoto_pc_actions']         = array();
$GLOBALS['wpphoto_pc_filters']         = array();
$GLOBALS['wpphoto_pc_options']         = array();
$GLOBALS['wpphoto_pc_site_transients'] = array();
$GLOBALS['wpphoto_pc_can_manage']      = false;
$GLOBALS['wpphoto_pc_ability_cats']    = array();
$GLOBALS['wpphoto_pc_abilities']       = array();

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
	public function get_error_data() {
		return $this->data;
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}
function __( $text, $domain = 'default' ) {
	return (string) $text;
}
function add_action( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['wpphoto_pc_actions'][ $hook ][ (int) $priority ][] = $cb;
	return true;
}
function add_filter( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['wpphoto_pc_filters'][ $hook ][ (int) $priority ][] = array( 'cb' => $cb, 'args' => (int) $args );
	return true;
}
function remove_all_filters( $hook ) {
	unset( $GLOBALS['wpphoto_pc_filters'][ $hook ] );
	return true;
}
function has_filter( $hook ) {
	return ! empty( $GLOBALS['wpphoto_pc_filters'][ $hook ] );
}
function apply_filters( $hook, $value, ...$extra ) {
	if ( empty( $GLOBALS['wpphoto_pc_filters'][ $hook ] ) ) {
		return $value;
	}
	$prios = $GLOBALS['wpphoto_pc_filters'][ $hook ];
	ksort( $prios );
	foreach ( $prios as $items ) {
		foreach ( $items as $item ) {
			$all       = array_merge( array( $value ), $extra );
			$call_args = $item['args'] > 0 ? array_slice( $all, 0, $item['args'] ) : array();
			$value     = call_user_func_array( $item['cb'], $call_args );
		}
	}
	return $value;
}
function do_action( $hook ) {
	if ( empty( $GLOBALS['wpphoto_pc_actions'][ $hook ] ) ) {
		return;
	}
	$prios = $GLOBALS['wpphoto_pc_actions'][ $hook ];
	ksort( $prios );
	foreach ( $prios as $cbs ) {
		foreach ( $cbs as $cb ) {
			call_user_func( $cb );
		}
	}
}
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['wpphoto_pc_options'] ) ? $GLOBALS['wpphoto_pc_options'][ $key ] : $default;
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['wpphoto_pc_options'][ $key ] = $value;
	return true;
}
function get_site_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['wpphoto_pc_site_transients'] ) ? $GLOBALS['wpphoto_pc_site_transients'][ $key ] : false;
}
function set_site_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['wpphoto_pc_site_transients'][ $key ] = $value;
	return true;
}
function delete_site_transient( $key ) {
	unset( $GLOBALS['wpphoto_pc_site_transients'][ $key ] );
	return true;
}
function current_user_can( $cap ) {
	return 'manage_options' === $cap && ! empty( $GLOBALS['wpphoto_pc_can_manage'] );
}
function wp_register_ability_category( $slug, $args ) {
	$GLOBALS['wpphoto_pc_ability_cats'][ $slug ] = $args;
	return true;
}
function wp_has_ability_category( $slug ) {
	return isset( $GLOBALS['wpphoto_pc_ability_cats'][ $slug ] );
}
function wp_register_ability( $name, $args ) {
	$GLOBALS['wpphoto_pc_abilities'][ $name ] = $args;
	return true;
}
function wp_has_ability( $name ) {
	return isset( $GLOBALS['wpphoto_pc_abilities'][ $name ] );
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( (string) $url, $component );
}
function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, max( 1, $depth ) );
}

$passed = 0;
$failed = 0;
$assert = static function ( bool $cond, string $label ) use ( &$passed, &$failed ): void {
	if ( $cond ) {
		++$passed;
		echo "PASS: {$label}\n";
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
};

// Boot dual-kernel via lib/wenpai-admin-ui/php/load.php + core/load.php.
require_once WPPHOTO_DIR . 'lib/wenpai-admin-ui/php/load.php';
require_once WPPHOTO_DIR . 'lib/wenpai-admin-ui/core/load.php';
do_action( 'plugins_loaded' );

$assert( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ), 'UpdaterClient boots via lib/wenpai-admin-ui/core/load.php' );
$assert( class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ), 'EcoServiceGuard boots via lib/wenpai-admin-ui/core/load.php' );

// Mock DNS resolution for air-gapped CI determinism.
add_filter(
	'wenpai_core_pre_resolve_host',
	static function ( $pre, $host ) {
		return 'updates.wenpai.net' === $host ? array( '93.184.216.34' ) : $pre;
	},
	10,
	2
);

require_once WPPHOTO_DIR . 'includes/class-wpphoto-updater.php';
require_once WPPHOTO_DIR . 'includes/class-wpphoto-abilities.php';

// 1. UpdaterClient registration and override yield.
$updater = WPPhoto_Updater::boot();
$assert( $updater->is_registered(), 'WPPhoto_Updater registers standalone hooks' );
$assert( $updater->get_client() instanceof \WenPai\PluginCore\Updater\UpdaterClient, 'WPPhoto_Updater delegates to PluginCore UpdaterClient' );
$assert( has_filter( 'update_plugins_updates.wenpai.net' ), 'update_plugins_updates.wenpai.net filter registered' );
$assert( has_filter( 'plugins_api' ), 'plugins_api filter registered' );
$assert( has_filter( 'upgrader_pre_download' ), 'upgrader_pre_download integrity guard registered' );

add_filter(
	'wpphoto_updater_override',
	static function () {
		return true;
	}
);
$yielded = new WPPhoto_Updater( WPPHOTO_BASENAME, WPPHOTO_VERSION );
$assert( ! $yielded->is_registered(), 'WPPhoto_Updater yields when wpphoto_updater_override is true' );

$direct_yielded = new \WenPai\PluginCore\Updater\UpdaterClient(
	WPPHOTO_BASENAME,
	WPPHOTO_VERSION,
	array(
		'slug'     => 'wpphoto',
		'home_url' => WPPhoto_Updater::PLUGIN_HOME_URL,
	)
);
$assert( ! $direct_yielded->register(), 'UpdaterClient honors wpphoto_updater_override directly' );
remove_all_filters( 'wpphoto_updater_override' );

// Verify mock update-check via UpdaterClient transport.
$captured_url = '';
$mock_client  = new \WenPai\PluginCore\Updater\UpdaterClient(
	WPPHOTO_BASENAME,
	WPPHOTO_VERSION,
	array(
		'slug'      => 'wpphoto',
		'home_url'  => WPPhoto_Updater::PLUGIN_HOME_URL,
		'api_url'   => WPPhoto_Updater::API_URL,
		'transport' => static function ( string $url ) use ( &$captured_url ): array {
			$captured_url = $url;
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode(
					array(
						'plugins' => array(
							WPPHOTO_BASENAME => array(
								'slug'    => 'wpphoto',
								'version' => '0.4.0',
								'package' => 'https://updates.wenpai.net/downloads/wpphoto-0.4.0.zip',
								'sha256'  => str_repeat( 'a', 64 ),
							),
						),
					)
				),
			);
		},
	)
);
$upd = $mock_client->check_update( false, array( 'Version' => WPPHOTO_VERSION ), WPPHOTO_BASENAME, array() );
$assert( 'https://updates.wenpai.net/api/v1/update-check' === $captured_url, 'UpdaterClient posts to https://updates.wenpai.net/api/v1/update-check' );
$assert( is_object( $upd ) && '0.4.0' === ( $upd->new_version ?? '' ), 'UpdaterClient parses newer release payload cleanly' );

// 2. WP 6.9+ Core Ability (`wpphoto/status`) registration, permission gate, and zero secret leak.
WPPhoto_Abilities::register_hooks();
do_action( 'wp_abilities_api_categories_init' );
do_action( 'wp_abilities_api_init' );

$assert( isset( $GLOBALS['wpphoto_pc_ability_cats']['wpphoto'] ), 'wpphoto ability category registered' );
$assert( isset( $GLOBALS['wpphoto_pc_abilities']['wpphoto/status'] ), 'wpphoto/status ability registered' );

$ability = $GLOBALS['wpphoto_pc_abilities']['wpphoto/status'];
$ann     = $ability['meta']['annotations'] ?? array();
$assert( true === ( $ann['readonly'] ?? null ) && false === ( $ann['destructive'] ?? null ) && true === ( $ann['idempotent'] ?? null ), 'wpphoto/status annotations are readonly=true, destructive=false, idempotent=true' );

$GLOBALS['wpphoto_pc_can_manage'] = false;
$assert( false === call_user_func( $ability['permission_callback'] ), 'wpphoto/status denies non-admin (manage_options = false)' );

$GLOBALS['wpphoto_pc_can_manage'] = true;
$assert( true === call_user_func( $ability['permission_callback'] ), 'wpphoto/status allows admin (manage_options = true)' );

// Seed sensitive API key in options and verify zero leakage.
$secret_token                                          = 'mp_live_super_secret_token_987654321';
$GLOBALS['wpphoto_pc_options']['wpphoto_motu_api_key'] = $secret_token;
$status = call_user_func( $ability['execute_callback'], array() );
$json   = (string) wp_json_encode( $status );
$assert( 'wpphoto' === ( $status['plugin'] ?? '' ) && WPPHOTO_VERSION === ( $status['version'] ?? '' ) && true === ( $status['active'] ?? false ), 'wpphoto/status returns plugin slug, version, and active=true' );
$assert( '' !== ( $status['core_version'] ?? '' ), 'wpphoto/status reports non-empty core_version' );
$assert( false === strpos( $json, $secret_token ), 'wpphoto/status leaks zero secrets from options' );

// 3. EcoServiceGuard canonical catalog check.
$guard = WPPhoto_Abilities::eco_service_guard( true );
$assert( $guard instanceof \WenPai\PluginCore\Ecosystem\EcoServiceGuard, 'WPPhoto_Abilities exposes EcoServiceGuard instance' );
foreach ( WPPhoto_Abilities::DECLARED_SERVICES as $sid ) {
	$assert( \WenPai\PluginCore\Registry\EcosystemCatalog::has( $sid ), "Declared service {$sid} exists in canonical EcosystemCatalog" );
}
$assert( true === $guard->is_service_enabled( 'motucloud_media' ), 'motucloud_media enabled by default' );
$guard->set_service_enabled( 'motucloud_media', false );
$assert( false === $guard->is_service_enabled( 'motucloud_media' ), 'EcoServiceGuard disables motucloud_media cleanly' );
$guard->set_service_enabled( 'motucloud_media', true );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
