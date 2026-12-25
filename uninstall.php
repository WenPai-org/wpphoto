<?php
/**
 * Uninstall handler for WPPhoto (文派图库).
 *
 * Follows wenpai-admin-ui D-18: runs standalone without loading the vendored UI
 * kit, unconditionally clears scheduled Cron events across single-site and
 * Multisite, deletes plugin configuration options and cached transients, and
 * preserves user-imported Media Library attachments and WordPress core `site_icon`.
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
	'wpphoto_telemetry_opt_in',
	'wpphoto_eco_services',
	'_wpphoto_demo_backup',
	'_wpphoto_demo_state',
	'_wpphoto_demo_stats',
	'wpphoto_mp_disc_stale_v1_safe',
	'wpphoto_mp_disc_stale_v1_all',
	'wpphoto_aesthetic_memory',
	'wpphoto_site_profile_v1',
);

if ( ! function_exists( 'wpphoto_uninstall_current_site' ) ) {
	/**
	 * Clear WPPhoto Cron hooks, options, and transients on the active blog while
	 * preserving Media Library attachments and WordPress core `site_icon`.
	 *
	 * @param string[] $option_keys Plugin option names to remove.
	 * @return void
	 */
	function wpphoto_uninstall_current_site( array $option_keys ) {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'wpphoto_daily_pick_refresh' );
			wp_clear_scheduled_hook( 'wenpai_core_usage_beacon_wpphoto' );
		}

		if ( function_exists( 'delete_option' ) ) {
			foreach ( $option_keys as $wpphoto_opt ) {
				delete_option( $wpphoto_opt );
			}
		}

		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( 'wpphoto_mp_daily_v2' );
			delete_transient( 'wpphoto_mp_daily' );
		}

		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->options ) && method_exists( $wpdb, 'query' ) && method_exists( $wpdb, 'prepare' ) ) {
			$wpphoto_like_mp      = $wpdb->esc_like( '_transient_wpphoto_mp_' ) . '%';
			$wpphoto_like_mp_to   = $wpdb->esc_like( '_transient_timeout_wpphoto_mp_' ) . '%';
			$wpphoto_like_motu    = $wpdb->esc_like( '_transient_wpphoto_motu_' ) . '%';
			$wpphoto_like_motu_to = $wpdb->esc_like( '_transient_timeout_wpphoto_motu_' ) . '%';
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
	}
}

wpphoto_uninstall_current_site( $wpphoto_option_keys );

if ( function_exists( 'is_multisite' ) && is_multisite() ) {
	if ( function_exists( 'delete_site_option' ) ) {
		foreach ( $wpphoto_option_keys as $wpphoto_opt ) {
			delete_site_option( $wpphoto_opt );
		}
		delete_site_option( 'wenpai_core_hide_subsite_menu_wpphoto' );
	}

	if ( function_exists( 'get_sites' ) && function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) ) {
		$wpphoto_site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		if ( is_array( $wpphoto_site_ids ) ) {
			foreach ( $wpphoto_site_ids as $wpphoto_blog_id ) {
				switch_to_blog( (int) $wpphoto_blog_id );
				try {
					wpphoto_uninstall_current_site( $wpphoto_option_keys );
				} finally {
					restore_current_blog();
				}
			}
		}
	}
}
