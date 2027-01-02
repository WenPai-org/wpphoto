<?php
/**
 * Persistent stale-while-revalidate cache for the default Discover Gallery page-1 feed.
 *
 * Keeps initial Gallery screen rendering strictly zero-blocking (no live HTTP on PHP render):
 * - Fresh transient (`wpphoto_mp_disc_v1_{safe|all}`, 30 min) -> instant SSR with 0 REST roundtrips
 * - Stale backup option (`autoload = false`, up to 7 days) -> instant SSR + silent background refresh
 * - Compact card projection (~3.5 KB vs ~46 KB full upstream JSON)
 *
 * @package WPPhoto
 * @since   0.3.0
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Discover_Cache', false ) ) {

	/**
	 * Manages compact, zero-blocking local cache for the default Gallery Discover page.
	 */
	class WPPhoto_Discover_Cache {

		const FRESH_TTL          = 1800;   // 30 minutes fresh window.
		const STALE_MAX_AGE      = 604800; // 7 days stale fallback window.
		const TRANSIENT_PREFIX   = 'wpphoto_mp_disc_v1_';
		const STALE_OPT_PREFIX   = 'wpphoto_mp_disc_stale_v1_';
		const BACKOFF_TRANSIENT  = 'wpphoto_motu_backoff_v1';
		const BACKOFF_TTL_S      = 60;
		const DEFAULT_PAGE_LIMIT = 12;

		/** @var bool */
		private static $backoff_open = false;

		public static function is_backoff_open() {
			if ( self::$backoff_open ) {
				return true;
			}
			return function_exists( 'get_transient' ) && '1' === (string) get_transient( self::BACKOFF_TRANSIENT );
		}

		public static function trip_backoff( $ttl = self::BACKOFF_TTL_S ) {
			self::$backoff_open = true;
			if ( function_exists( 'set_transient' ) ) {
				set_transient( self::BACKOFF_TRANSIENT, '1', max( 30, min( 300, (int) $ttl ) ) );
			}
		}

		public static function reset_backoff() {
			self::$backoff_open = false;
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( self::BACKOFF_TRANSIENT );
			}
		}

		/**
		 * Check whether a search query matches the default page-1 Discover view.
		 *
		 * @param array<string, mixed> $args Raw search args.
		 * @return bool
		 */
		public static function is_default_query( array $args ) {
			$page  = isset( $args['page'] ) ? (int) $args['page'] : 1;
			$limit = isset( $args['limit'] ) ? (int) $args['limit'] : self::DEFAULT_PAGE_LIMIT;
			if ( 1 !== $page || self::DEFAULT_PAGE_LIMIT !== $limit ) {
				return false;
			}
			$empty_keys = array( 'q', 'use', 'tone', 'aspect', 'color', 'collection', 'season', 'timeOfDay', 'safeZone', 'textColor' );
			foreach ( $empty_keys as $k ) {
				if ( isset( $args[ $k ] ) && '' !== trim( (string) $args[ $k ] ) ) {
					return false;
				}
			}
			$cat  = isset( $args['category'] ) ? strtolower( trim( (string) $args['category'] ) ) : '';
			$sort = isset( $args['sort'] ) ? strtolower( trim( (string) $args['sort'] ) ) : '';
			return ( '' === $cat || 'photo' === $cat ) && ( '' === $sort || 'quality' === $sort );
		}

		/**
		 * Resolve cache bucket suffix for commercialSafe mode.
		 *
		 * @param bool $commercial_safe Whether commercialSafe=1.
		 * @return string
		 */
		public static function bucket_key( $commercial_safe = true ) {
			return $commercial_safe ? 'safe' : 'all';
		}

		/**
		 * Project full upstream items into lightweight card fields (~92% smaller).
		 *
		 * @param array<int, mixed> $items Upstream items list.
		 * @return array<int, array<string, mixed>>
		 */
		public static function compact_items( array $items ) {
			$out = array();
			foreach ( array_slice( $items, 0, self::DEFAULT_PAGE_LIMIT ) as $item ) {
				if ( ! is_array( $item ) || empty( $item['slug'] ) ) {
					continue;
				}
				$lic_in  = isset( $item['license'] ) && is_array( $item['license'] ) ? $item['license'] : array();
				$license = array();
				if ( ! empty( $lic_in['shortLabel'] ) ) {
					$license['shortLabel'] = (string) $lic_in['shortLabel'];
				}
				if ( ! empty( $lic_in['spdxId'] ) ) {
					$license['spdxId'] = (string) $lic_in['spdxId'];
				}
				$out[] = array(
					'slug'            => (string) $item['slug'],
					'titleZh'         => isset( $item['titleZh'] ) ? (string) $item['titleZh'] : '',
					'titleEn'         => isset( $item['titleEn'] ) ? (string) $item['titleEn'] : '',
					'thumbUrl'        => isset( $item['thumbUrl'] ) ? (string) $item['thumbUrl'] : '',
					'previewUrl'      => isset( $item['previewUrl'] ) ? (string) $item['previewUrl'] : '',
					'width'           => isset( $item['width'] ) ? (int) $item['width'] : 0,
					'height'          => isset( $item['height'] ) ? (int) $item['height'] : 0,
					'transparentRgba' => ! empty( $item['transparentRgba'] ),
					'license'         => $license,
				);
			}
			return $out;
		}

		/**
		 * Zero-blocking read of cached Discover page-1 items.
		 *
		 * @param bool $commercial_safe Commercial-safe filter flag.
		 * @return array{items:array<int,array<string,mixed>>,fresh:bool,stale:bool}
		 */
		public static function get( $commercial_safe = true ) {
			$bucket = self::bucket_key( (bool) $commercial_safe );
			if ( function_exists( 'get_transient' ) ) {
				$fresh = get_transient( self::TRANSIENT_PREFIX . $bucket );
				if ( is_array( $fresh ) && ! empty( $fresh ) ) {
					return array( 'items' => $fresh, 'fresh' => true, 'stale' => false );
				}
			}
			if ( function_exists( 'get_option' ) ) {
				$backup = get_option( self::STALE_OPT_PREFIX . $bucket, array() );
				if ( is_array( $backup ) && ! empty( $backup['items'] ) && is_array( $backup['items'] ) ) {
					$ts = isset( $backup['updated_at'] ) ? (int) $backup['updated_at'] : 0;
					if ( $ts > 0 && ( time() - $ts ) <= self::STALE_MAX_AGE ) {
						return array( 'items' => $backup['items'], 'fresh' => false, 'stale' => true );
					}
				}
			}
			return array( 'items' => array(), 'fresh' => false, 'stale' => false );
		}

		/**
		 * Store compact Discover page-1 items into both fresh transient and non-autoloaded stale backup.
		 *
		 * @param array<int, mixed> $items           Raw or absolutized items.
		 * @param bool              $commercial_safe Commercial-safe filter flag.
		 * @return array<int, array<string, mixed>> Compact stored items.
		 */
		public static function put( array $items, $commercial_safe = true ) {
			$compact = self::compact_items( $items );
			if ( empty( $compact ) ) {
				return array();
			}
			$bucket = self::bucket_key( (bool) $commercial_safe );
			if ( function_exists( 'set_transient' ) ) {
				set_transient( self::TRANSIENT_PREFIX . $bucket, $compact, self::FRESH_TTL );
			}
			if ( function_exists( 'update_option' ) ) {
				update_option(
					self::STALE_OPT_PREFIX . $bucket,
					array(
						'updated_at' => time(),
						'items'      => $compact,
					),
					false
				);
			}
			return $compact;
		}

		/**
		 * Background pre-warm hook (intended for WP-Cron only, never page render).
		 *
		 * @param bool $commercial_safe Commercial-safe filter flag.
		 * @return bool
		 */
		public static function warm( $commercial_safe = true ) {
			if ( ! class_exists( 'WPPhoto_Motu_Client', false ) || WPPhoto_Motu_Client::is_offline_mode() ) {
				return false;
			}
			$res = WPPhoto_Motu_Client::search(
				array(
					'category'       => 'photo',
					'sort'           => 'quality',
					'commercialSafe' => (bool) $commercial_safe,
					'limit'          => self::DEFAULT_PAGE_LIMIT,
					'page'           => 1,
				)
			);
			return ! is_wp_error( $res ) && ! empty( $res['items'] );
		}
	}
}
