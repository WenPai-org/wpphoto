<?php
/**
 * Uninstall handler for WPPhoto (文派图库).
 *
 * Follows wenpai-admin-ui D-18: runs standalone without loading the vendored UI
 * kit, deletes plugin configuration options and cached transients, and preserves
 * user-imported Media Library attachments and WordPress core `site_icon`.
 *
 * @package WPPhoto
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$wpphoto_option_keys = array(
	'wpphoto_settings',
	'wpphoto_gallery_settings',
	'wpphoto_motu_api_key',
	'wpphoto_site_icon_meta',
	'wpphoto_daily_quota_v1',
	'wpphoto_icon_daily_quota_v1',
	'wpphoto_icons_library_v1',
);

foreach ( $wpphoto_option_keys as $wpphoto_opt ) {
	delete_option( $wpphoto_opt );
	if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'delete_site_option' ) ) {
		delete_site_option( $wpphoto_opt );
	}
}

delete_transient( 'wpphoto_mp_daily_v2' );
delete_transient( 'wpphoto_mp_daily' );

global $wpdb;
if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->options ) && method_exists( $wpdb, 'query' ) && method_exists( $wpdb, 'prepare' ) ) {
	$wpphoto_like_mp       = $wpdb->esc_like( '_transient_wpphoto_mp_' ) . '%';
	$wpphoto_like_mp_to    = $wpdb->esc_like( '_transient_timeout_wpphoto_mp_' ) . '%';
	$wpphoto_like_motu     = $wpdb->esc_like( '_transient_wpphoto_motu_' ) . '%';
	$wpphoto_like_motu_to  = $wpdb->esc_like( '_transient_timeout_wpphoto_motu_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded uninstall cleanup of plugin-owned transients.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpphoto_like_mp,
			$wpphoto_like_mp_to,
			$wpphoto_like_motu,
			$wpphoto_like_motu_to
		)
	);
}
