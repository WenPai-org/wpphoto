<?php
/**
 * WordPress 7.2 SVG primitive normalizer and concise collection label resolver for Motuicons.
 *
 * Replaces static hardcoded toy packs: all icon sets and icons are now queried live from
 * `https://api.motucloud.com/api/v1/sets` (644+ commercial-safe sets, 747k+ icons) and
 * `https://api.motucloud.com/api/v1/search?include_svg=1&vector_only=1`.
 *
 * @package WPPhoto
 * @since   0.3.0-alpha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPPHOTO_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPPhoto_Icons_Packs', false ) ) {

	/**
	 * Normalizes SVGs for WP 7.2 `WP_Icons_Registry` and resolves concise collection labels.
	 */
	class WPPhoto_Icons_Packs {

		/**
		 * Resolve a concise display label for a Motuicons set inside WordPress 7.2's Icon Picker.
		 *
		 * @param string $set      Source set slug (e.g. `lucide`, `ri`, `tabler`, `mdi`).
		 * @param string $set_name Optional display name from `api.motucloud.com`.
		 * @return string
		 */
		public static function short_set_label( $set, $set_name = '' ) {
			$clean = strtolower( trim( (string) $set ) );
			$map   = array(
				'lucide'            => 'Lucide',
				'tabler'            => 'Tabler',
				'ph'                => 'Phosphor',
				'ri'                => 'Remix',
				'heroicons'         => 'Heroicons',
				'mdi'               => 'MDI',
				'solar'             => 'Solar',
				'feather'           => 'Feather',
				'bi'                => 'Bootstrap',
				'icon-park-outline' => 'IconPark',
				'simple-icons'      => 'Brand Icons',
				'custom'            => __( '墨图图标', 'wpphoto' ),
			);
			if ( isset( $map[ $clean ] ) ) {
				return $map[ $clean ];
			}
			$name = trim( (string) $set_name );
			if ( '' !== $name ) {
				$name = preg_replace( '/\s+(Icons?|Pack|Set)$/i', '', $name );
				return strlen( (string) $name ) > 18 ? substr( (string) $name, 0, 18 ) : (string) $name;
			}
			return '' !== $clean ? ucfirst( $clean ) : __( '墨图图标', 'wpphoto' );
		}

		/**
		 * Normalize SVG markup so it survives WordPress 7.2 `WP_Icons_Registry::sanitize_icon_content()`.
		 *
		 * @param string $svg Raw SVG markup.
		 * @return string Normalized SVG markup or empty string if invalid.
		 */
		public static function normalize_svg_for_wp_core( $svg ) {
			$clean = WPPhoto_SVG_Sanitizer::sanitize( (string) $svg );
			if ( false === $clean || '' === trim( $clean ) ) {
				return '';
			}
			if ( ! class_exists( 'DOMDocument', false ) ) {
				return $clean;
			}

			$prev = libxml_use_internal_errors( true );
			$dom  = new DOMDocument( '1.0', 'UTF-8' );
			$ok   = $dom->loadXML( $clean, LIBXML_NONET );
			libxml_clear_errors();
			libxml_use_internal_errors( $prev );
			if ( ! $ok || ! $dom->documentElement || 'svg' !== strtolower( $dom->documentElement->localName ) ) {
				return '';
			}

			$root = $dom->documentElement;
			if ( ! $root->hasAttribute( 'xmlns' ) ) {
				$root->setAttribute( 'xmlns', 'http://www.w3.org/2000/svg' );
			}
			if ( ! $root->hasAttribute( 'viewBox' ) && ! $root->hasAttribute( 'viewbox' ) ) {
				$root->setAttribute( 'viewBox', '0 0 24 24' );
			}

			self::flatten_groups( $root );

			$to_convert = array();
			foreach ( array( 'line', 'polyline', 'ellipse' ) as $tag ) {
				$nodes = $dom->getElementsByTagName( $tag );
				for ( $i = 0; $i < $nodes->length; $i++ ) {
					$item = $nodes->item( $i );
					if ( $item instanceof DOMElement ) {
						$to_convert[] = $item;
					}
				}
			}

			foreach ( $to_convert as $el ) {
				$d   = self::primitive_to_path_d( $el );
				$par = $el->parentNode;
				if ( ! $par ) {
					continue;
				}
				if ( '' === $d ) {
					$par->removeChild( $el );
					continue;
				}
				$path = $dom->createElementNS( 'http://www.w3.org/2000/svg', 'path' );
				$path->setAttribute( 'd', $d );
				foreach ( array( 'fill', 'fill-rule', 'clip-rule', 'opacity', 'transform', 'style', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'vector-effect' ) as $attr ) {
					if ( $el->hasAttribute( $attr ) ) {
						$path->setAttribute( $attr, $el->getAttribute( $attr ) );
					}
				}
				$par->replaceChild( $path, $el );
			}

			$out = $dom->saveXML( $root );
			return is_string( $out ) ? trim( $out ) : '';
		}

		private static function flatten_groups( DOMElement $parent ) {
			$inherited = array( 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'opacity', 'transform' );
			$idx       = 0;
			while ( $idx < $parent->childNodes->length ) {
				$child = $parent->childNodes->item( $idx );
				if ( ! $child instanceof DOMElement ) {
					$idx++;
					continue;
				}
				if ( 'g' === strtolower( $child->localName ) ) {
					self::flatten_groups( $child );
					while ( $child->firstChild ) {
						$moved = $child->firstChild;
						$child->removeChild( $moved );
						if ( $moved instanceof DOMElement ) {
							foreach ( $inherited as $attr ) {
								if ( $child->hasAttribute( $attr ) && ! $moved->hasAttribute( $attr ) ) {
									$moved->setAttribute( $attr, $child->getAttribute( $attr ) );
								}
							}
						}
						$parent->insertBefore( $moved, $child );
					}
					$parent->removeChild( $child );
					continue;
				}
				$idx++;
			}
		}

		private static function primitive_to_path_d( DOMElement $el ) {
			$tag = strtolower( $el->localName );
			if ( 'line' === $tag ) {
				return 'M' . (float) $el->getAttribute( 'x1' ) . ' ' . (float) $el->getAttribute( 'y1' )
					. 'L' . (float) $el->getAttribute( 'x2' ) . ' ' . (float) $el->getAttribute( 'y2' );
			}
			if ( 'polyline' === $tag ) {
				$nums = preg_split( '/[\s,]+/', trim( (string) $el->getAttribute( 'points' ) ), -1, PREG_SPLIT_NO_EMPTY );
				if ( ! is_array( $nums ) || count( $nums ) < 4 ) {
					return '';
				}
				$segs = array();
				for ( $i = 0; $i + 1 < count( $nums ); $i += 2 ) {
					$segs[] = ( 0 === $i ? 'M' : 'L' ) . $nums[ $i ] . ' ' . $nums[ $i + 1 ];
				}
				return implode( ' ', $segs );
			}
			if ( 'ellipse' === $tag ) {
				$cx = (float) $el->getAttribute( 'cx' );
				$cy = (float) $el->getAttribute( 'cy' );
				$rx = abs( (float) $el->getAttribute( 'rx' ) );
				$ry = abs( (float) $el->getAttribute( 'ry' ) );
				if ( $rx <= 0 || $ry <= 0 ) {
					return '';
				}
				return 'M' . ( $cx - $rx ) . ' ' . $cy . 'a' . $rx . ',' . $ry . ' 0 1,0 ' . ( 2 * $rx ) . ',0a' . $rx . ',' . $ry . ' 0 1,0 -' . ( 2 * $rx ) . ',0';
			}
			return '';
		}
	}
}
