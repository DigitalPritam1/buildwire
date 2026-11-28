<?php
/**
 * Small shared helpers.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helper functions used across BuildWire.
 */
final class BuildWire_Util {

	/**
	 * A short random hex id, the format Elementor uses for element ids.
	 *
	 * @param int $length Id length.
	 * @return string
	 */
	public static function hex_id( $length = 7 ) {
		$bytes = wp_generate_password( 32, false, false );
		return substr( md5( $bytes . microtime( true ) ), 0, $length );
	}

	/**
	 * Allowed inline HTML for text supplied by an AI client.
	 *
	 * @return array
	 */
	public static function inline_html() {
		return array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'br'     => array(),
			'span'   => array(),
			'code'   => array(),
			'mark'   => array(),
		);
	}

	/**
	 * Allowed block level HTML for rich text fields.
	 *
	 * @return array
	 */
	public static function rich_html() {
		return array_merge(
			self::inline_html(),
			array(
				'p'  => array(),
				'ul' => array(),
				'ol' => array(),
				'li' => array(),
			)
		);
	}

	/**
	 * Clean inline text.
	 *
	 * @param mixed $value Raw text.
	 * @return string
	 */
	public static function inline( $value ) {
		return trim( wp_kses( (string) $value, self::inline_html() ) );
	}

	/**
	 * Clean rich text.
	 *
	 * @param mixed $value Raw text.
	 * @return string
	 */
	public static function rich( $value ) {
		return trim( wp_kses( (string) $value, self::rich_html() ) );
	}

	/**
	 * Find a setting value that looks like CSS or script rather than a plain value: braces,
	 * url(), expression(), @import, behavior or javascript:. HTML strings are cleaned
	 * separately, so only text without tags is checked.
	 *
	 * @param array  $values Settings or attributes from a client.
	 * @param string $path   Path prefix.
	 * @return string Path of the first such value, or empty.
	 */
	public static function css_like( array $values, $path = '' ) {
		foreach ( $values as $key => $value ) {
			$here = '' === $path ? (string) $key : $path . '.' . $key;
			if ( is_array( $value ) ) {
				$found = self::css_like( $value, $here );
				if ( '' !== $found ) {
					return $found;
				}
			} elseif ( is_string( $value ) && false === strpos( $value, '<' ) && preg_match( '/[{}]|url\s*\(|expression\s*\(|@import|behavior\s*:|javascript:/i', $value ) ) {
				return $here;
			}
		}
		return '';
	}

	/**
	 * Validate a colour value: hex, rgb(a) or hsl(a).
	 *
	 * @param mixed $value Raw colour.
	 * @return string Empty when invalid.
	 */
	public static function color( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value ) ) {
			return strtolower( $value );
		}
		if ( preg_match( '/^(rgb|rgba|hsl|hsla)\([0-9.,%\s\/]+\)$/i', $value ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * Is a hex colour dark enough to need light text.
	 *
	 * @param string $hex Colour.
	 * @return bool
	 */
	public static function is_dark( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( strlen( $hex ) < 6 || ! ctype_xdigit( substr( $hex, 0, 6 ) ) ) {
			return false;
		}
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );
		return ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) < 150;
	}

	/**
	 * WCAG contrast ratio between two hex colours. Non-hex values return 21.
	 *
	 * @param string $a Colour.
	 * @param string $b Colour.
	 * @return float
	 */
	public static function contrast( $a, $b ) {
		$lum = static function ( $hex ) {
			$hex = ltrim( (string) $hex, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			if ( strlen( $hex ) < 6 || ! ctype_xdigit( substr( $hex, 0, 6 ) ) ) {
				return null;
			}
			$out = 0;
			foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
				$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
				$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
				$out += $weight * $c;
			}
			return $out;
		};
		$la  = $lum( $a );
		$lb  = $lum( $b );
		if ( null === $la || null === $lb ) {
			return 21.0;
		}
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * Safe URL for links.
	 *
	 * @param mixed $value Raw URL.
	 * @return string
	 */
	public static function url( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( 0 === strpos( $value, '#' ) ) {
			return '#' . sanitize_title( substr( $value, 1 ) );
		}
		return esc_url_raw( $value, array( 'http', 'https', 'mailto', 'tel' ) );
	}

	/**
	 * Is this array a list (0..n-1 keys).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_list( $value ) {
		if ( ! is_array( $value ) ) {
			return false;
		}
		$i = 0;
		foreach ( array_keys( $value ) as $key ) {
			if ( $key !== $i ) {
				return false;
			}
			++$i;
		}
		return true;
	}

	/**
	 * Recursive merge where list arrays are replaced, not merged.
	 *
	 * @param array $base  Original.
	 * @param array $patch Changes.
	 * @return array
	 */
	public static function deep_merge( array $base, array $patch ) {
		foreach ( $patch as $key => $value ) {
			if ( null === $value ) {
				unset( $base[ $key ] );
				continue;
			}
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && ! self::is_list( $value ) && ! self::is_list( $base[ $key ] ) ) {
				$base[ $key ] = self::deep_merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * Standard error helper.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message for the AI client.
	 * @param array  $data    Extra data.
	 * @return WP_Error
	 */
	public static function error( $code, $message, array $data = array() ) {
		return new WP_Error( 'buildwire_' . $code, $message, $data );
	}

	/**
	 * Links an AI client should show the user after a change.
	 *
	 * @param int $post_id Post id.
	 * @return array
	 */
	public static function links( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}
		$links = array(
			'preview_url' => 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post ),
			'edit_url'    => get_edit_post_link( $post->ID, 'raw' ),
			'status'      => $post->post_status,
		);
		if ( 'publish' === $post->post_status ) {
			$links['live_url'] = get_permalink( $post );
		}
		if ( BuildWire_Elementor::is_built_with( $post->ID ) ) {
			$links['elementor_edit_url'] = add_query_arg(
				array(
					'post'   => $post->ID,
					'action' => 'elementor',
				),
				admin_url( 'post.php' )
			);
		}
		return $links;
	}
}
