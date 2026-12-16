<?php
/**
 * Block editor integration: block trees with paths, validated markup writes and
 * in-place text edits.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block helpers.
 */
final class BuildWire_Blocks {

	/**
	 * Blocks BuildWire will not write, because they carry raw markup or code.
	 *
	 * @return string[]
	 */
	public static function blocked() {
		$blocked = array( 'core/html', 'core/shortcode', 'core/freeform', 'core/legacy-widget' );
		/**
		 * Filter blocks BuildWire refuses to write.
		 *
		 * @param string[] $blocked Block names.
		 */
		return (array) apply_filters( 'buildwire_blocked_blocks', $blocked );
	}

	/**
	 * Which block library to use when the client asks for "auto".
	 *
	 * @return string core, kadence or generateblocks.
	 */
	public static function auto_dialect() {
		$theme   = get_template();
		$kadence = self::dialect_available( 'kadence' );
		$gb      = self::dialect_available( 'generateblocks' );
		if ( $kadence && 'kadence' === $theme ) {
			return 'kadence';
		}
		if ( $gb && 'generatepress' === $theme ) {
			return 'generateblocks';
		}
		if ( $kadence xor $gb ) {
			return $kadence ? 'kadence' : 'generateblocks';
		}
		return 'core';
	}

	/**
	 * Is a dialect usable.
	 *
	 * @param string $dialect Dialect.
	 * @return bool
	 */
	public static function dialect_available( $dialect ) {
		if ( 'kadence' === $dialect ) {
			return defined( 'KADENCE_BLOCKS_VERSION' );
		}
		if ( 'generateblocks' === $dialect ) {
			return defined( 'GENERATEBLOCKS_VERSION' ) && version_compare( GENERATEBLOCKS_VERSION, '2.0.0', '>=' );
		}
		return 'core' === $dialect;
	}

	/**
	 * Parsed blocks of a post, without empty whitespace chunks.
	 *
	 * @param string $content Post content.
	 * @return array
	 */
	public static function parse( $content ) {
		return parse_blocks( (string) $content );
	}

	/**
	 * Tree with paths, compact.
	 *
	 * @param array  $blocks Parsed blocks.
	 * @param string $prefix Path prefix.
	 * @param bool   $full   Include attributes.
	 * @return array
	 */
	public static function tree( array $blocks, $prefix = '', $full = false ) {
		$out = array();
		$i   = 0;
		foreach ( $blocks as $block ) {
			if ( empty( $block['blockName'] ) && '' === trim( (string) $block['innerHTML'] ) ) {
				continue;
			}
			$path = '' === $prefix ? (string) $i : $prefix . '.' . $i;
			$item = array(
				'path'  => $path,
				'block' => $block['blockName'] ? $block['blockName'] : 'classic-html',
			);
			$text = trim( wp_strip_all_tags( implode( ' ', array_filter( $block['innerContent'], 'is_string' ) ) ) );
			if ( '' !== $text ) {
				$item['text'] = wp_html_excerpt( preg_replace( '/\s+/', ' ', $text ), 90, '...' );
			}
			if ( $full && ! empty( $block['attrs'] ) ) {
				$item['attrs'] = $block['attrs'];
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$item['children'] = self::tree( $block['innerBlocks'], $path, $full );
			}
			$out[] = $item;
			++$i;
		}
		return $out;
	}

	/**
	 * Map visible path indexes to raw indexes (whitespace chunks are skipped in paths).
	 *
	 * @param array $blocks Blocks.
	 * @return int[]
	 */
	private static function visible_index( array $blocks ) {
		$map = array();
		foreach ( $blocks as $raw => $block ) {
			if ( empty( $block['blockName'] ) && '' === trim( (string) $block['innerHTML'] ) ) {
				continue;
			}
			$map[] = $raw;
		}
		return $map;
	}

	/**
	 * Validate block markup: parseable, known blocks, nothing blocked.
	 *
	 * @param string $markup Markup.
	 * @return array|WP_Error Parsed blocks.
	 */
	public static function validate_markup( $markup ) {
		$markup = (string) $markup;
		if ( '' === trim( $markup ) ) {
			return BuildWire_Util::error( 'empty_markup', __( 'Block markup is empty.', 'buildwire' ) );
		}
		if ( false === strpos( $markup, '<!-- wp:' ) ) {
			return BuildWire_Util::error( 'not_blocks', __( 'Send serialized block markup with <!-- wp:... --> comments. To build from sections instead, use buildwire/build-page or buildwire/add-sections.', 'buildwire' ) );
		}
		$blocks   = self::parse( $markup );
		$problems = array();
		self::check( $blocks, '', $problems );
		if ( $problems ) {
			return BuildWire_Util::error( 'invalid_blocks', __( 'The block markup has problems.', 'buildwire' ), array( 'problems' => array_slice( $problems, 0, 40 ) ) );
		}
		return self::clean( $blocks );
	}

	/**
	 * Block attributes that hold free-form CSS in popular block plugins. They are dropped from
	 * markup a client sends; GenerateBlocks CSS is rebuilt from its validated styles instead.
	 *
	 * @return string[]
	 */
	private static function css_attributes() {
		return array( 'css', 'customcss', 'custom_css', 'kadenceblockcss', 'additionalcss', 'inlinecss', 'customstyle' );
	}

	/**
	 * Clean client markup that passed check(): free-form CSS attributes removed, GenerateBlocks
	 * styles validated and their CSS rebuilt. Inner HTML is left byte for byte, so valid blocks
	 * stay valid in the editor; check() has already rejected scripts, style tags and handlers.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array
	 */
	private static function clean( array $blocks ) {
		foreach ( $blocks as $i => $block ) {
			if ( empty( $block['blockName'] ) ) {
				continue;
			}
			$attrs = is_array( $block['attrs'] ) ? $block['attrs'] : array();
			foreach ( array_keys( $attrs ) as $key ) {
				if ( in_array( strtolower( (string) $key ), self::css_attributes(), true ) ) {
					unset( $attrs[ $key ] );
				}
			}
			if ( isset( $attrs['htmlAttributes'] ) && is_array( $attrs['htmlAttributes'] ) ) {
				foreach ( $attrs['htmlAttributes'] as $hk => $hv ) {
					$attr_name = is_array( $hv ) && isset( $hv['attribute'] ) ? (string) $hv['attribute'] : (string) $hk;
					if ( 'style' === strtolower( $attr_name ) || 0 === stripos( $attr_name, 'on' ) ) {
						unset( $attrs['htmlAttributes'][ $hk ] );
					}
				}
			}
			if ( 0 === strpos( $block['blockName'], 'generateblocks/' ) && ! empty( $attrs['styles'] ) && is_array( $attrs['styles'] ) && ! empty( $attrs['uniqueId'] ) ) {
				$attrs['styles'] = self::clean_gb_styles( $attrs['styles'] );
				$type            = substr( $block['blockName'], strlen( 'generateblocks/' ) );
				$attrs['css']    = BuildWire_Emitter_Blocks::gb_css( '.gb-' . sanitize_key( $type ) . '-' . sanitize_key( $attrs['uniqueId'] ), $attrs['styles'] );
			}
			$block['attrs'] = $attrs;
			if ( ! empty( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = self::clean( $block['innerBlocks'] );
			}
			$blocks[ $i ] = $block;
		}
		return $blocks;
	}

	/**
	 * Keep only GenerateBlocks style values from BuildWire's fixed list of style fields
	 * (padding, color, font size and so on), each validated by BuildWire_Style. Anything else is
	 * dropped, so no free-form CSS property or value can be saved.
	 *
	 * @param array $styles Styles.
	 * @param int   $depth  Nesting depth.
	 * @return array
	 */
	private static function clean_gb_styles( array $styles, $depth = 0 ) {
		$out = array();
		foreach ( $styles as $key => $value ) {
			$key = (string) $key;
			if ( is_array( $value ) ) {
				if ( 0 === $depth && ( preg_match( '/^@media \((max|min)-width:\s?\d{3,4}px\)$/', $key ) || preg_match( '/^&:(hover|focus)$/', $key ) ) ) {
					$out[ $key ] = self::clean_gb_styles( $value, 1 );
				}
				continue;
			}
			$field = strtolower( preg_replace( '/([a-z])([A-Z])/', '$1_$2', $key ) );
			$clean = BuildWire_Style::clean_value( $field, $value );
			if ( '' !== $clean ) {
				$out[ $key ] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Recursive checks.
	 *
	 * @param array  $blocks   Blocks.
	 * @param string $prefix   Path prefix.
	 * @param array  $problems Problems, by reference.
	 */
	private static function check( array $blocks, $prefix, array &$problems ) {
		$registry = WP_Block_Type_Registry::get_instance();
		$blocked  = self::blocked();
		foreach ( $blocks as $i => $block ) {
			$path = '' === $prefix ? (string) $i : $prefix . '.' . $i;
			$name = $block['blockName'];
			if ( empty( $name ) ) {
				if ( '' !== trim( wp_strip_all_tags( (string) $block['innerHTML'] ) ) || false !== stripos( (string) $block['innerHTML'], '<script' ) ) {
					$problems[] = $path . ': content outside a block comment. Wrap it in a block such as core/paragraph.';
				}
				continue;
			}
			if ( in_array( $name, $blocked, true ) ) {
				$problems[] = $path . ': ' . $name . ' carries raw markup or code and is blocked.';
				continue;
			}
			if ( ! $registry->is_registered( $name ) ) {
				$problems[] = $path . ': block ' . $name . ' is not registered on this site. Call buildwire/blocks-list-types.';
				continue;
			}
			$inner = implode( '', array_filter( $block['innerContent'], 'is_string' ) );
			foreach ( self::html_problems( $inner ) as $problem ) {
				$problems[] = $path . ': ' . $name . ' ' . $problem;
			}
			$attrs = is_array( $block['attrs'] ) ? $block['attrs'] : array();
			$scan  = $attrs;
			foreach ( array_keys( $scan ) as $key ) {
				// Removed or rebuilt in clean(): free-form CSS attributes and GenerateBlocks styles.
				if ( in_array( strtolower( (string) $key ), self::css_attributes(), true ) || ( 'styles' === $key && 0 === strpos( $name, 'generateblocks/' ) ) ) {
					unset( $scan[ $key ] );
				}
			}
			foreach ( self::string_values( $scan ) as $value ) {
				if ( false !== strpos( $value, '<' ) ) {
					foreach ( self::html_problems( $value ) as $problem ) {
						$problems[] = $path . ': ' . $name . ' attribute ' . $problem;
					}
				}
			}
			$bad   = BuildWire_Util::css_like( $scan );
			if ( '' !== $bad ) {
				$problems[] = $path . ': ' . $name . ' attribute "' . $bad . '" looks like CSS or script. Block attributes take plain values.';
			}
			foreach ( array_keys( $attrs ) as $key ) {
				if ( 'style' === $key || 0 === strpos( (string) $key, 'custom' ) ) {
					$problems[] = $path . ': ' . $name . ' sets the "' . sanitize_key( $key ) . '" attribute, which writes inline CSS. Use preset colours and sizes (backgroundColor, textColor, fontSize) instead.';
				}
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				self::check( $block['innerBlocks'], $path, $problems );
			}
		}
	}

	/**
	 * Tags that never belong in block markup sent by a client.
	 *
	 * @return string[]
	 */
	private static function denied_tags() {
		return array( 'SCRIPT', 'STYLE', 'LINK', 'META', 'BASE', 'IFRAME', 'FRAME', 'FRAMESET', 'OBJECT', 'EMBED', 'APPLET', 'FORM', 'INPUT', 'TEXTAREA', 'SELECT', 'BUTTON', 'SVG', 'MATH', 'NOSCRIPT', 'TEMPLATE', 'PORTAL' );
	}

	/**
	 * Check HTML with WordPress's own HTML tag processor, which reads attributes the way a
	 * browser does: denied tags, inline style attributes, event handlers and URLs with a
	 * protocol outside wp_allowed_protocols() are all reported.
	 *
	 * @param string $html HTML.
	 * @return string[] Problems, empty when the HTML is acceptable.
	 */
	public static function html_problems( $html ) {
		$problems = array();
		$html     = (string) $html;
		if ( '' === trim( $html ) ) {
			return $problems;
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$tag = $tags->get_tag();
			if ( in_array( $tag, self::denied_tags(), true ) ) {
				$problems[] = 'contains a <' . strtolower( $tag ) . '> tag, which is not accepted.';
				continue;
			}
			foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $attr ) {
				$attr = strtolower( (string) $attr );
				if ( 'style' === $attr ) {
					$problems[] = 'has an inline style attribute. Inline CSS is not accepted: use preset colours and sizes (classes such as has-primary-color), or build styled sections with buildwire/build-page or buildwire/add-sections.';
				} elseif ( 0 === strpos( $attr, 'on' ) || in_array( $attr, array( 'srcdoc', 'formaction' ), true ) ) {
					$problems[] = 'has a "' . $attr . '" attribute, which can run script.';
				} elseif ( in_array( $attr, array( 'href', 'src', 'srcset', 'action', 'poster', 'data', 'cite', 'background', 'xlink:href' ), true ) ) {
					$value = (string) $tags->get_attribute( $attr );
					$check = 'srcset' === $attr ? preg_replace( '/\s+\S+(,|$)/', ',', $value ) : $value;
					foreach ( 'srcset' === $attr ? explode( ',', $check ) : array( $check ) as $url ) {
						$url = trim( $url );
						if ( '' !== $url && wp_kses_bad_protocol( $url, wp_allowed_protocols() ) !== $url ) {
							$problems[] = 'has a "' . $attr . '" URL with a protocol that is not allowed.';
						}
					}
				}
			}
		}
		return array_values( array_unique( $problems ) );
	}

	/**
	 * Every string inside a nested array.
	 *
	 * @param array $values Values.
	 * @return string[]
	 */
	private static function string_values( array $values ) {
		$out = array();
		array_walk_recursive(
			$values,
			static function ( $value ) use ( &$out ) {
				if ( is_string( $value ) ) {
					$out[] = $value;
				}
			}
		);
		return $out;
	}

	/**
	 * Problems in the block at a path, after an edit.
	 *
	 * @param array  $blocks Blocks.
	 * @param string $path   Path like 0.2.1.
	 * @return string[]
	 */
	public static function problems_at( array $blocks, $path ) {
		$raw = self::resolve( $blocks, $path );
		if ( is_wp_error( $raw ) ) {
			return array( $raw->get_error_message() );
		}
		$level = $blocks;
		$block = null;
		foreach ( $raw as $depth => $index ) {
			$block = $level[ $index ];
			$level = isset( $block['innerBlocks'] ) ? $block['innerBlocks'] : array();
		}
		$problems = array();
		self::check( array( $block ), (string) $path, $problems );
		return $problems;
	}

	/**
	 * Resolve a dotted path into raw indexes.
	 *
	 * @param array  $blocks Blocks.
	 * @param string $path   Path like 0.2.1.
	 * @return int[]|WP_Error
	 */
	private static function resolve( array $blocks, $path ) {
		$parts = '' === (string) $path ? array() : explode( '.', (string) $path );
		$raw   = array();
		$level = $blocks;
		foreach ( $parts as $depth => $part ) {
			if ( ! ctype_digit( $part ) ) {
				return BuildWire_Util::error( 'bad_path', __( 'Paths look like 0 or 2.1.0. Read them from buildwire/get-page.', 'buildwire' ) );
			}
			$map = self::visible_index( $level );
			if ( ! isset( $map[ (int) $part ] ) ) {
				return BuildWire_Util::error( 'path_not_found', sprintf( /* translators: %s: path. */ __( 'No block at path %s.', 'buildwire' ), $path ) );
			}
			$raw[] = $map[ (int) $part ];
			if ( $depth < count( $parts ) - 1 ) {
				$level = $level[ $map[ (int) $part ] ]['innerBlocks'];
			}
		}
		return $raw;
	}

	/**
	 * Run a callback on a block's sibling list. The callback gets the list and the
	 * raw index and returns the new list.
	 *
	 * @param array    $blocks   Blocks.
	 * @param int[]    $raw      Raw indexes to the target (last one is the target).
	 * @param callable $callback Callback.
	 * @return array
	 */
	private static function edit_siblings( array $blocks, array $raw, callable $callback ) {
		$index = array_shift( $raw );
		if ( ! $raw ) {
			return call_user_func( $callback, $blocks, $index );
		}
		$parent                = $blocks[ $index ];
		$parent['innerBlocks'] = self::edit_siblings( $parent['innerBlocks'], $raw, $callback );
		$blocks[ $index ]      = self::sync_inner_content( $parent );
		return $blocks;
	}

	/**
	 * Keep innerContent placeholders in step with innerBlocks after inserts or removals.
	 *
	 * @param array $block Block.
	 * @return array
	 */
	private static function sync_inner_content( array $block ) {
		$strings = array();
		$current = '';
		foreach ( $block['innerContent'] as $chunk ) {
			if ( null === $chunk ) {
				$strings[] = $current;
				$current   = '';
				continue;
			}
			$current .= $chunk;
		}
		$strings[] = $current;
		$open      = array_shift( $strings );
		$close     = $strings ? array_pop( $strings ) : '';
		$content   = array( '' === $open ? "\n" : $open );
		foreach ( array_values( $block['innerBlocks'] ) as $i => $unused ) {
			if ( $i > 0 ) {
				$content[] = isset( $strings[ $i - 1 ] ) ? $strings[ $i - 1 ] : "\n\n";
			}
			$content[] = null;
		}
		$content[]             = $close;
		$block['innerBlocks']  = array_values( $block['innerBlocks'] );
		$block['innerContent'] = $content;
		return $block;
	}

	/**
	 * Replace the block at a path with new blocks.
	 *
	 * @param array  $blocks Blocks.
	 * @param string $path   Path.
	 * @param array  $new    New blocks.
	 * @return array|WP_Error
	 */
	public static function replace_at( array $blocks, $path, array $new ) {
		$raw = self::resolve( $blocks, $path );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		if ( ! $raw ) {
			return BuildWire_Util::error( 'bad_path', __( 'A path is required.', 'buildwire' ) );
		}
		return self::edit_siblings(
			$blocks,
			$raw,
			static function ( $list, $index ) use ( $new ) {
				array_splice( $list, $index, 1, $new );
				return $list;
			}
		);
	}

	/**
	 * Insert blocks inside a parent path (empty for top level) at a position.
	 *
	 * @param array  $blocks   Blocks.
	 * @param string $parent   Parent path or ''.
	 * @param int    $position Visible index, -1 for the end.
	 * @param array  $new      New blocks.
	 * @return array|WP_Error
	 */
	public static function insert_at( array $blocks, $parent, $position, array $new ) {
		$splice = static function ( $list ) use ( $position, $new ) {
			$map = self::visible_index( $list );
			$at  = ( $position < 0 || ! isset( $map[ $position ] ) ) ? count( $list ) : $map[ $position ];
			array_splice( $list, $at, 0, $new );
			return $list;
		};
		if ( '' === (string) $parent ) {
			return $splice( $blocks );
		}
		$raw = self::resolve( $blocks, $parent );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		return self::edit_siblings(
			$blocks,
			$raw,
			static function ( $list, $index ) use ( $splice ) {
				$target                = $list[ $index ];
				$target['innerBlocks'] = $splice( $target['innerBlocks'] );
				$list[ $index ]        = self::sync_inner_content( $target );
				return $list;
			}
		);
	}

	/**
	 * The block at a path.
	 *
	 * @param array  $blocks Blocks.
	 * @param string $path   Path.
	 * @return array|WP_Error
	 */
	public static function get_at( array $blocks, $path ) {
		$raw = self::resolve( $blocks, $path );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		if ( ! $raw ) {
			return BuildWire_Util::error( 'bad_path', __( 'A path is required.', 'buildwire' ) );
		}
		$level = $blocks;
		$block = null;
		foreach ( $raw as $depth => $index ) {
			$block = $level[ $index ];
			$level = $block['innerBlocks'];
		}
		return $block;
	}

	/**
	 * Change the block at a path with a callback that returns the new block.
	 *
	 * @param array    $blocks   Blocks.
	 * @param string   $path     Path.
	 * @param callable $callback Receives the block, returns the block or a WP_Error.
	 * @return array|WP_Error
	 */
	public static function update_at( array $blocks, $path, callable $callback ) {
		$block = self::get_at( $blocks, $path );
		if ( is_wp_error( $block ) ) {
			return $block;
		}
		$new = call_user_func( $callback, $block );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		return self::replace_at( $blocks, $path, array( $new ) );
	}

	/**
	 * Visible paths of every block in a tree, depth first, with the block.
	 *
	 * @param array  $blocks Blocks.
	 * @param string $prefix Prefix.
	 * @return array[] Each item: array( path, block ).
	 */
	public static function walk( array $blocks, $prefix = '' ) {
		$out = array();
		$i   = 0;
		foreach ( $blocks as $block ) {
			if ( empty( $block['blockName'] ) && '' === trim( (string) $block['innerHTML'] ) ) {
				continue;
			}
			$path  = '' === $prefix ? (string) $i : $prefix . '.' . $i;
			$out[] = array( $path, $block );
			if ( ! empty( $block['innerBlocks'] ) ) {
				$out = array_merge( $out, self::walk( $block['innerBlocks'], $path ) );
			}
			++$i;
		}
		return $out;
	}

	/**
	 * Remove the block at a path.
	 *
	 * @param array  $blocks Blocks.
	 * @param string $path   Path.
	 * @return array|WP_Error
	 */
	public static function remove_at( array $blocks, $path ) {
		return self::replace_at( $blocks, $path, array() );
	}

	/**
	 * Replace text inside one block's own markup (not its inner blocks). Safe for
	 * static blocks because the structure is untouched.
	 *
	 * @param array  $blocks  Blocks.
	 * @param string $path    Path.
	 * @param string $find    Text to find.
	 * @param string $replace Replacement.
	 * @param int    $count   Replacements made, by reference.
	 * @return array|WP_Error
	 */
	public static function replace_text( array $blocks, $path, $find, $replace, &$count ) {
		$raw = self::resolve( $blocks, $path );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		$count = 0;
		return self::edit_siblings(
			$blocks,
			$raw,
			static function ( $list, $index ) use ( $find, $replace, &$count ) {
				$block = $list[ $index ];
				foreach ( $block['innerContent'] as $k => $chunk ) {
					if ( is_string( $chunk ) ) {
						$n                          = 0;
						$block['innerContent'][ $k ] = str_replace( $find, $replace, $chunk, $n );
						$count                     += $n;
					}
				}
				if ( isset( $block['attrs']['content'] ) && is_string( $block['attrs']['content'] ) ) {
					$block['attrs']['content'] = str_replace( $find, $replace, $block['attrs']['content'] );
				}
				$block['innerHTML'] = implode( '', array_filter( $block['innerContent'], 'is_string' ) );
				$list[ $index ]     = $block;
				return $list;
			}
		);
	}

	/**
	 * Serialize blocks back to post content.
	 *
	 * @param array $blocks Blocks.
	 * @return string
	 */
	public static function serialize( array $blocks ) {
		return serialize_blocks( $blocks );
	}

	/**
	 * Registered block types.
	 *
	 * @param string $search Filter.
	 * @return array
	 */
	public static function list_types( $search = '' ) {
		$out     = array();
		$blocked = self::blocked();
		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
			if ( in_array( $name, $blocked, true ) ) {
				continue;
			}
			if ( '' !== $search && false === stripos( $name . ' ' . $type->title, $search ) ) {
				continue;
			}
			$item = array(
				'name'    => $name,
				'title'   => $type->title,
				'dynamic' => $type->is_dynamic(),
			);
			if ( '' !== $search ) {
				$item['attributes'] = array_keys( (array) $type->attributes );
			}
			$out[] = $item;
		}
		return $out;
	}
}
