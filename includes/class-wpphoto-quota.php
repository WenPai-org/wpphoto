<?php
/**
 * Daily plugin API quota tracking for WPPhoto (文派图库).
 *
 * Principle: Web downloads & local/ZIP imports are UNRESTRICTED; direct in-plugin API
 * downloads/installs enforce tiered daily quotas to prevent abuse & guide web traffic:
 * - Photos API (1280/1920/4K): 5/day standalone | 15/day WPCY | 50/day free `mp_live_` key (+ 4K)
 * - Icons API (direct remote install): 10/day standalone | 30/day WPCY | 100/day free `mp_live_` key
 *   (dragging local SVGs or ZIPs downloaded from icons.motucloud.com consumes 0 quota).
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Quota', false ) ) {

	/**
	 * Manages tiered daily Photo API and Icon API quota accounting.
	 */
	class WPPhoto_Quota {

		const OPTION_QUOTA_STATE      = 'wpphoto_daily_quota_v1';
		const OPTION_ICON_QUOTA_STATE = 'wpphoto_icon_daily_quota_v1';

		const CAP_STANDALONE      = 5;
		const CAP_WPCY            = 15;
		const CAP_API_KEY         = 50;

		const ICON_CAP_STANDALONE = 10;
		const ICON_CAP_WPCY       = 30;
		const ICON_CAP_API_KEY    = 100;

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
		 * Return the daily Photos API import quota snapshot.
		 *
		 * @return array<string, mixed>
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
				'traceable'        => $has_key,
				'billing_mode'     => $has_key ? 'api_key' : 'free_guest',
				'credits_ready'    => true,
				'wallet_service'   => 'wpphoto',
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
		 * Record one consumed Photos API import or sync counts from server headers.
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

		/**
		 * Return the daily Icons API direct-install quota snapshot (local/ZIP imports are always unlimited).
		 *
		 * @return array<string, mixed>
		 */
		public static function get_icon_snapshot() {
			$has_key = class_exists( 'WPPhoto_Motu_Client', false ) && '' !== WPPhoto_Motu_Client::get_api_key();
			$wpcy    = function_exists( 'wpphoto_is_wpcy_active' ) && wpphoto_is_wpcy_active();
			$today   = gmdate( 'Y-m-d' );
			$cap     = $has_key ? self::ICON_CAP_API_KEY : ( $wpcy ? self::ICON_CAP_WPCY : self::ICON_CAP_STANDALONE );
			$used    = 0;

			if ( function_exists( 'get_option' ) ) {
				$saved = get_option( self::OPTION_ICON_QUOTA_STATE, array() );
				if ( is_array( $saved ) && isset( $saved['date'] ) && $saved['date'] === $today ) {
					$used = max( 0, (int) ( $saved['used'] ?? 0 ) );
				}
			}

			return array(
				'has_key'         => $has_key,
				'wpcy_active'     => $wpcy,
				'daily_cap'       => $cap,
				'daily_used'      => $used,
				'daily_remaining' => max( 0, $cap - $used ),
				'date'            => $today,
			);
		}

		/**
		 * Record one consumed direct remote Icons API install.
		 *
		 * @return array<string, mixed>
		 */
		public static function record_icon_usage() {
			$snap  = self::get_icon_snapshot();
			$today = gmdate( 'Y-m-d' );
			$used  = (int) $snap['daily_used'] + 1;

			if ( function_exists( 'update_option' ) ) {
				update_option(
					self::OPTION_ICON_QUOTA_STATE,
					array(
						'date' => $today,
						'used' => $used,
					),
					false
				);
			}
			return self::get_icon_snapshot();
		}
	}
}
