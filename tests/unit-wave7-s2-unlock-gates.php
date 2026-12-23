<?php
/**
 * Wave-7 S2 unlock gates (wp-china-yes & wpmind) and KPI empty state unit tests for WPPhoto.
 *
 * @package WPPhoto
 */

declare( strict_types=1 );

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPPHOTO_VERSION', '0.4.0' );
define( 'WPPHOTO_DIR', dirname( __DIR__ ) . '/' );
define( 'WPPHOTO_URL', 'https://example.test/wp-content/plugins/wpphoto/' );
define( 'WPPHOTO_FILE', dirname( __DIR__ ) . '/wpphoto.php' );

$GLOBALS['wpphoto_w7_options'] = array();
$GLOBALS['wpphoto_w7_filters'] = array();

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		unset( $domain );
		return (string) $text;
	}
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return esc_html( __( $text, $domain ) );
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}
if ( ! function_exists( 'sanitize_html_class' ) ) {
	function sanitize_html_class( $class, $fallback = '' ) {
		$s = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $class );
		return '' !== $s ? $s : (string) $fallback;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
}
if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $data ) {
		return (string) $data;
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( (string) $url, $component );
	}
}
if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) {
		return array_merge( (array) $defaults, is_array( $args ) ? $args : array() );
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['wpphoto_w7_options'] ) ? $GLOBALS['wpphoto_w7_options'][ $name ] : $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value ) {
		$GLOBALS['wpphoto_w7_options'][ $name ] = $value;
		return true;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		$args = array_slice( func_get_args(), 1 );
		if ( isset( $GLOBALS['wpphoto_w7_filters'][ $tag ] ) ) {
			foreach ( $GLOBALS['wpphoto_w7_filters'][ $tag ] as $cb ) {
				$args[0] = call_user_func_array( $cb, $args );
			}
		}
		return $args[0];
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $cb ) {
		$GLOBALS['wpphoto_w7_filters'][ $tag ][] = $cb;
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $checked, $current = true, $display = true ) {
		$out = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
		if ( $display ) {
			echo $out;
		}
		return $out;
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $disabled, $current = true, $display = true ) {
		$out = ( (string) $disabled === (string) $current ) ? ' disabled="disabled"' : '';
		if ( $display ) {
			echo $out;
		}
		return $out;
	}
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current = true, $display = true ) {
		$out = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
		if ( $display ) {
			echo $out;
		}
		return $out;
	}
}
if ( ! function_exists( 'add_settings_error' ) ) {
	function add_settings_error() {}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $v ) {
		return abs( (int) $v );
	}
}

require_once WPPHOTO_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-icons.php';
require_once WPPHOTO_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-ui.php';
require_once WPPHOTO_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-settings.php';
require_once WPPHOTO_DIR . 'includes/api.php';
require_once WPPHOTO_DIR . 'includes/admin/class-wpphoto-admin-schema.php';

$passed = 0;
$failed = 0;
$assert = static function ( $cond, $msg ) use ( &$passed, &$failed ) {
	if ( $cond ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$msg}\n" );
	}
};

$fields = WPPhoto_Admin_Schema::fields( 'wpphoto_test_key' );
$fw     = Wenpai_Admin_Settings::register( 'wpphoto_settings', $fields, array( 'group' => 'wpphoto_group' ) );

// 1. Locked states render disabled controls + native locked unlock gate.
$GLOBALS['wpphoto_w7_filters']['wenpai_is_wp_china_yes_active'] = array( static fn() => false );
$GLOBALS['wpphoto_w7_filters']['wenpai_is_wpmind_active']       = array( static fn() => false );

$wpcy_html   = $fw->field_html( 'wpcy_suite_audit_quota' );
$wpmind_html = $fw->field_html( 'geo_image_schema' );
$assert( false !== strpos( $wpcy_html, 'data-wenpai-unlock-gate="wp-china-yes"' ), 'wpcy_suite_audit_quota renders wp-china-yes unlock gate' );
$assert( false !== strpos( $wpcy_html, 'data-wenpai-unlock-state="locked"' ), 'wpcy_suite_audit_quota gate state is locked' );
$assert( false !== strpos( $wpcy_html, 'disabled' ), 'wpcy_suite_audit_quota is disabled when wp-china-yes inactive' );
$assert( false !== strpos( $wpmind_html, 'data-wenpai-unlock-gate="wpmind"' ), 'geo_image_schema renders wpmind unlock gate' );
$assert( false !== strpos( $wpmind_html, 'data-wenpai-unlock-state="locked"' ), 'geo_image_schema gate state is locked' );
$assert( false !== strpos( $wpmind_html, 'disabled' ), 'geo_image_schema is disabled when wpmind inactive' );

// 2. Server-side sanitize() rejects forged POST for locked fields.
$GLOBALS['wpphoto_w7_options']['wpphoto_settings'] = array(
	'wpcy_suite_audit_quota' => false,
	'geo_image_schema'       => false,
);
$forged = $fw->sanitize(
	array(
		'wpcy_suite_audit_quota' => '1',
		'geo_image_schema'       => '1',
	)
);
$assert( false === (bool) $forged['wpcy_suite_audit_quota'], 'server-side sanitize rejects forged wpcy_suite_audit_quota when locked' );
$assert( false === (bool) $forged['geo_image_schema'], 'server-side sanitize rejects forged geo_image_schema when locked' );

// 3. Unlocked states allow saving & bridge wpphoto_is_*_active helpers.
$GLOBALS['wpphoto_w7_filters']['wenpai_is_wp_china_yes_active'] = array( static fn() => true );
$GLOBALS['wpphoto_w7_filters']['wenpai_is_wpmind_active']       = array( static fn() => true );
$assert( true === wpphoto_is_wpcy_active(), 'wpphoto_is_wpcy_active bridges wenpai_is_wp_china_yes_active' );
$assert( true === wpphoto_is_wpmind_active(), 'wpphoto_is_wpmind_active bridges wenpai_is_wpmind_active' );

$saved = $fw->sanitize(
	array(
		'wpcy_suite_audit_quota' => '1',
		'geo_image_schema'       => '1',
	)
);
$assert( true === (bool) $saved['wpcy_suite_audit_quota'], 'server-side sanitize accepts wpcy_suite_audit_quota when unlocked' );
$assert( true === (bool) $saved['geo_image_schema'], 'server-side sanitize accepts geo_image_schema when unlocked' );

$unlocked = Wenpai_Admin_UI::unlock_gate_html( array( 'requires_plugin' => 'wp-china-yes' ) );
$assert( false !== strpos( $unlocked, 'data-wenpai-unlock-state="unlocked"' ) && false !== strpos( $unlocked, '已联动' ), 'unlock_gate switches to unlocked + 已联动 when active' );

// 4. White-label hides official wpcy.com / wenpai.org links.
$GLOBALS['wpphoto_w7_filters']['wenpai_is_wp_china_yes_active'] = array( static fn() => false );
$wl = Wenpai_Admin_UI::unlock_gate_html( array( 'requires_plugin' => 'wp-china-yes', 'whitelabel' => true ) );
$assert( false === strpos( $wl, 'wpcy.com' ) && false === strpos( $wl, 'wenpai.org' ), 'white-label hides official links on wp-china-yes gate' );

// 5. Overview empty-state KPI renders quiet em-dash + 12px empty_text.
$ov_src = (string) file_get_contents( WPPHOTO_DIR . 'includes/admin/class-wpphoto-admin-overview.php' );
$assert( false !== strpos( $ov_src, "'empty' => true, 'empty_text' => __( '未设置', 'wpphoto' )" ), 'overview uses empty => true + empty_text when site icon unset' );
$stat_html = Wenpai_Admin_UI::statbar_html(
	array(
		'items' => array(
			array( 'label' => '站点图标', 'empty' => true, 'empty_text' => '未设置' ),
		),
	)
);
$assert( false !== strpos( $stat_html, 'is-empty' ) && false !== strpos( $stat_html, '—' ) && false !== strpos( $stat_html, '未设置' ), 'statbar renders muted em-dash + empty_text subline' );

echo "PASS wpphoto wave7-s2-unlock-gates: {$passed} passed, {$failed} failed\n";
exit( $failed > 0 ? 1 : 0 );
