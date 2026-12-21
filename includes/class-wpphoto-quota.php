<?php
/**
 * Daily HD import quota tracking & live remote verification for WPPhoto (文派图库).
 *
 * Tiers:
 * - Standalone without API key: 5 HD imports/day
 * - With WP-China-Yes (WPCY) without API key: 15 HD imports/day
 * - With free `mp_live_` API key: 50+ HD/4K imports/day
 * Beyond daily HD cap, imports gracefully degrade to lightweight 480px previews while
 * direct links to `photos.motucloud.com` remain completely unrestricted.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Quota', false ) ) {

	/**
	 * Manages tiered daily HD quota accounting and remote key verification.
	 */
	class WPPhoto_Quota {

		const OPTION_QUOTA_STATE = 'wpphoto_daily_quota_v1';
		const CAP_STANDALONE     = 5;
		const CAP_WPCY           = 15;
		const CAP_API_KEY        = 50;

		/**
		 * Resolve client identity tier header (`standalone`, `wpcy`, `wpcy_bound`).
		 *
		 * @return string
		 */
		public static function client_tier_header() {
			if ( ! function_exists( 'wpphoto_is_wpcy_active' ) || ! wpphoto_is_wpcy_active() ) {
				return 'standalone';
			}
			if ( function_exists( 'apply_filters' ) ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite site binding contract.
				$binding = apply_filters( 'wenpai_site_binding', array() );
				if ( is_array( $binding ) && ! empty( $binding['bound'] ) ) {
					return 'wpcy_bound';
				}
			}
			return 'wpcy';
		}

		/**
		 * Return the local + server-synced daily HD import quota snapshot.
		 *
		 * @return array{tier:string,has_key:bool,wpcy_active:bool,daily_cap:int,daily_used:int,daily_remaining:int,date:string,developers_url:string}
		 */
		public static function get_snapshot() {
			$has_key = class_exists( 'WPPhoto_Motu_Client', false ) && '' !== WPPhoto_Motu_Client::get_api_key();
			$wpcy    = function_exists( 'wpphoto_is_wpcy_active' ) && wpphoto_is_wpcy_active();
			$today   = gmdate( 'Y-m-d' );
			$tier    = $has_key ? 'api_key' : ( $wpcy ? 'wpphoto_wpcy' : 'wpphoto_guest' );
			$cap     = $has_key ? self::CAP_API_KEY : ( $wpcy ? self::CAP_WPCY : self::CAP_STANDALONE );
			$used    = 0;

			if ( function_exists( 'get_option' ) ) {
				$saved = get_option( self::OPTION_QUOTA_STATE, array() );
				if ( is_array( $saved ) && isset( $saved['date'] ) && $saved['date'] === $today ) {
					$used = max( 0, (int) ( $saved['used'] ?? 0 ) );
					if ( $has_key && ! empty( $saved['server_cap'] ) && (int) $saved['server_cap'] > $cap ) {
						$cap = (int) $saved['server_cap'];
					}
				}
			}

			$base = class_exists( 'WPPhoto_Motu_Client', false )
				? WPPhoto_Motu_Client::base_url()
				: 'https://photos.motucloud.com';

			return array(
				'tier'             => $tier,
				'has_key'          => $has_key,
				'original_allowed' => $has_key,
				'wpcy_active'      => $wpcy,
				'daily_cap'        => $cap,
				'daily_used'       => $used,
				'daily_remaining'  => max( 0, $cap - $used ),
				'date'             => $today,
				'developers_url'   => $base . '/developers?from=wpphoto',
			);
		}

		/**
		 * Record one consumed HD import or sync authoritative counts from server headers.
		 *
		 * @param int|null $server_cap       Optional authoritative daily limit from server.
		 * @param int|null $server_remaining Optional authoritative remaining count from server.
		 * @return array<string, mixed>
		 */
		public static function record_usage( $server_cap = null, $server_remaining = null ) {
			$snap  = self::get_snapshot();
			$today = gmdate( 'Y-m-d' );
			$cap   = null !== $server_cap && $server_cap > 0 ? (int) $server_cap : $snap['daily_cap'];
			$used  = null !== $server_remaining && $server_remaining >= 0
				? max( 0, $cap - (int) $server_remaining )
				: ( $snap['daily_used'] + 1 );

			if ( function_exists( 'update_option' ) ) {
				update_option(
					self::OPTION_QUOTA_STATE,
					array(
						'date'       => $today,
						'used'       => $used,
						'server_cap' => $cap,
					),
					false
				);
			}
			return self::get_snapshot();
		}
	}
}
