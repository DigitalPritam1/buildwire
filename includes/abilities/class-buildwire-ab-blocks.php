<?php
/**
 * Block editor abilities: tree edits, core block helpers, patterns, site editor templates,
 * global styles, navigation and validation.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Blocks toolset.
 */
final class BuildWire_Ab_Blocks {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'buildwire_register_abilities', array( __CLASS__, 'register' ) );
	}

	/**
	 * Save blocks to a post with history.
	 *
	 * @param string $slug    Ability slug.
	 * @param int    $post_id Post id.
	 * @param mixed  $blocks  Blocks or error.
	 * @param string $summary Summary.
	 * @return array|WP_Error
	 */
	private static function save( $slug, $post_id, $blocks, $summary ) {
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		return BuildWire_Site::write_blocks( 'buildwire/' . $slug, (int) $post_id, $blocks, $summary );
	}

	/**
	 * Insert markup into a page at a placement.
	 *
	 * @param string $slug   Ability slug.
	 * @param array  $args   Input with post_id, parent_path, position.
	 * @param mixed  $markup Markup or error.
	 * @param string $what   What was added.
	 * @return array|WP_Error
	 */
	private static function insert( $slug, array $args, $markup, $what ) {
		if ( is_wp_error( $markup ) ) {
			return $markup;
		}
		$post_id = (int) $args['post_id'];
		$blocks  = BuildWire_Reg::blocks( $post_id );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		// Markup here is built by BuildWire from cleaned input, or comes from a registered
		// pattern (theme or plugin code), so it is parsed without the client-markup rules that
		// refuse inline styles (a spacer needs its height).
		$new = array_values(
			array_filter(
				BuildWire_Blocks::parse( $markup ),
				static function ( $b ) {
					return ! empty( $b['blockName'] ) || '' !== trim( (string) $b['innerHTML'] );
				}
			)
		);
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$blocks = BuildWire_Blocks::insert_at( $blocks, isset( $args['parent_path'] ) ? (string) $args['parent_path'] : '', BuildWire_Reg::pos( $args ), $new );
		/* translators: 1: block, 2: page id. */
		return self::save( $slug, $post_id, $blocks, sprintf( 'Added %1$s on page %2$d', $what, $post_id ) );
	}

	/**
	 * Register everything.
	 */
	public static function register() {
		self::tree();
		self::helpers();
		self::patterns();
		self::site_editor();
		self::styles();
		self::validation();
	}

	/**
	 * Tree edits.
	 */
	private static function tree() {
		$r  = 'BuildWire_Reg';
		$pi = $r::post_id();
		$pa = $r::path();

		$r::add(
			'blocks',
			'read',
			'blocks-get-block',
			__( 'Blocks: read one block', 'buildwire' ),
			'One block at a path with its attributes, markup and inner blocks.',
			array(
				'post_id' => $pi,
				'path'    => $pa,
			),
			array( 'post_id', 'path' ),
			static function ( $a ) {
				$blocks = BuildWire_Reg::blocks( (int) $a['post_id'] );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$block = BuildWire_Blocks::get_at( $blocks, (string) $a['path'] );
				if ( is_wp_error( $block ) ) {
					return $block;
				}
				return array(
					'path'     => (string) $a['path'],
					'block'    => $block['blockName'],
					'attrs'    => $block['attrs'],
					'markup'   => serialize_block( $block ),
					'children' => BuildWire_Blocks::tree( $block['innerBlocks'], (string) $a['path'], true ),
				);
			},
			$r::can_read_post()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-find-blocks',
			__( 'Blocks: find blocks', 'buildwire' ),
			'Paths of blocks on a page that match a block name (e.g. core/image) and/or contain some text.',
			array(
				'post_id' => $pi,
				'block'   => $r::str( 'Block name, e.g. core/heading.' ),
				'text'    => $r::str( 'Text the block contains.' ),
			),
			array( 'post_id' ),
			static function ( $a ) {
				$blocks = BuildWire_Reg::blocks( (int) $a['post_id'] );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$name  = isset( $a['block'] ) ? (string) $a['block'] : '';
				$text  = isset( $a['text'] ) ? (string) $a['text'] : '';
				$found = array();
				foreach ( BuildWire_Blocks::walk( $blocks ) as $item ) {
					list( $path, $block ) = $item;
					$plain                = wp_strip_all_tags( implode( ' ', array_filter( $block['innerContent'], 'is_string' ) ) );
					if ( ( '' === $name || $name === $block['blockName'] ) && ( '' === $text || false !== stripos( $plain, $text ) ) ) {
						$found[] = array(
							'path'  => $path,
							'block' => $block['blockName'],
							'text'  => wp_html_excerpt( trim( preg_replace( '/\s+/', ' ', $plain ) ), 80, '...' ),
						);
					}
				}
				return array(
					'count'  => count( $found ),
					'blocks' => array_slice( $found, 0, 200 ),
				);
			},
			$r::can_read_post()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-move-block',
			__( 'Blocks: move a block', 'buildwire' ),
			'Move the block at path into a new parent path (empty for the top level) at a position.',
			array(
				'post_id'     => $pi,
				'path'        => $pa,
				'parent_path' => $r::str( 'New parent path, empty for the top level.' ),
				'position'    => $r::int( 'Position in the new parent. -1 appends.' ),
			),
			array( 'post_id', 'path' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$path   = (string) $a['path'];
				$parent = isset( $a['parent_path'] ) ? (string) $a['parent_path'] : '';
				if ( '' !== $parent && ( $parent === $path || 0 === strpos( $parent, $path . '.' ) ) ) {
					return BuildWire_Util::error( 'bad_move', __( 'A block cannot be moved inside itself.', 'buildwire' ) );
				}
				$moving = BuildWire_Blocks::get_at( $blocks, $path );
				if ( is_wp_error( $moving ) ) {
					return $moving;
				}
				// Insert first using the original paths, then remove the original, which keeps
				// both paths valid when the target comes after the source.
				$marker              = $moving;
				$marker['attrs']     = (array) $marker['attrs'];
				$marked              = BuildWire_Blocks::update_at(
					$blocks,
					$path,
					static function ( $b ) {
						$b['__bw_remove'] = true;
						return $b;
					}
				);
				$inserted            = is_wp_error( $marked ) ? $marked : BuildWire_Blocks::insert_at( $marked, $parent, BuildWire_Reg::pos( $a ), array( $marker ) );
				if ( is_wp_error( $inserted ) ) {
					return $inserted;
				}
				return self::save( 'blocks-move-block', $post_id, self::drop_marked( $inserted ), sprintf( 'Moved block %1$s on page %2$d', $path, $post_id ) );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-duplicate-block',
			__( 'Blocks: duplicate a block', 'buildwire' ),
			'Copy the block at path (with its inner blocks) right after itself.',
			array(
				'post_id' => $pi,
				'path'    => $pa,
			),
			array( 'post_id', 'path' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				$block   = is_wp_error( $blocks ) ? $blocks : BuildWire_Blocks::get_at( $blocks, (string) $a['path'] );
				if ( is_wp_error( $block ) ) {
					return $block;
				}
				return self::save( 'blocks-duplicate-block', $post_id, BuildWire_Blocks::replace_at( $blocks, (string) $a['path'], array( $block, $block ) ), sprintf( 'Duplicated block %1$s on page %2$d', $a['path'], $post_id ) );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-wrap-blocks',
			__( 'Blocks: wrap blocks in a group', 'buildwire' ),
			'Wrap a run of sibling blocks (path of the first one and how many) in a core/group block.',
			array(
				'post_id' => $pi,
				'path'    => $pa,
				'count'   => $r::int( 'How many sibling blocks from path to wrap. Default 1.' ),
			),
			array( 'post_id', 'path' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$path  = (string) $a['path'];
				$count = max( 1, isset( $a['count'] ) ? (int) $a['count'] : 1 );
				$parts = explode( '.', $path );
				$last  = (int) array_pop( $parts );
				$base  = implode( '.', $parts );
				$items = array();
				for ( $i = 0; $i < $count; $i++ ) {
					$p     = ( '' === $base ? '' : $base . '.' ) . ( $last + $i );
					$block = BuildWire_Blocks::get_at( $blocks, $p );
					if ( is_wp_error( $block ) ) {
						return $block;
					}
					$items[] = $block;
				}
				$group = BuildWire_Emitter_Blocks::block( 'core/group', array( 'layout' => array( 'type' => 'constrained' ) ), '<div class="wp-block-group">', $items, '</div>' );
				for ( $i = $count - 1; $i >= 1; $i-- ) {
					$blocks = BuildWire_Blocks::remove_at( $blocks, ( '' === $base ? '' : $base . '.' ) . ( $last + $i ) );
				}
				return self::save( 'blocks-wrap-blocks', $post_id, BuildWire_Blocks::replace_at( $blocks, $path, array( $group ) ), sprintf( 'Wrapped %1$d block(s) in a group on page %2$d', $count, $post_id ) );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-unwrap-block',
			__( 'Blocks: unwrap a block', 'buildwire' ),
			'Replace a container block (group, column, cover...) with its inner blocks.',
			array(
				'post_id' => $pi,
				'path'    => $pa,
			),
			array( 'post_id', 'path' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				$block   = is_wp_error( $blocks ) ? $blocks : BuildWire_Blocks::get_at( $blocks, (string) $a['path'] );
				if ( is_wp_error( $block ) ) {
					return $block;
				}
				if ( empty( $block['innerBlocks'] ) ) {
					return BuildWire_Util::error( 'no_inner', __( 'That block has no inner blocks to keep.', 'buildwire' ) );
				}
				return self::save( 'blocks-unwrap-block', $post_id, BuildWire_Blocks::replace_at( $blocks, (string) $a['path'], $block['innerBlocks'] ), sprintf( 'Unwrapped block %1$s on page %2$d', $a['path'], $post_id ) );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-set-block-attrs',
			__( 'Blocks: set block attributes', 'buildwire' ),
			'Merge attributes into a block that has no saved HTML (dynamic blocks such as latest-posts, navigation, query, site-title), or set the block name shown in List View (metadata.name). Static blocks keep their HTML; use the block style tools for those.',
			array(
				'post_id' => $pi,
				'path'    => $pa,
				'attrs'   => $r::map( 'Attributes to merge.' ),
			),
			array( 'post_id', 'path', 'attrs' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				$attrs   = (array) $a['attrs'];
				$bad     = BuildWire_Util::css_like( $attrs );
				if ( '' !== $bad ) {
					return BuildWire_Util::error( 'css_like_setting', sprintf( 'Attribute "%s" looks like CSS or script.', $bad ) );
				}
				$blocks = is_wp_error( $blocks ) ? $blocks : BuildWire_Blocks::update_at(
					$blocks,
					(string) $a['path'],
					static function ( $b ) use ( $attrs ) {
						$static = '' !== trim( wp_strip_all_tags( (string) $b['innerHTML'], true ) ) || false !== strpos( (string) $b['innerHTML'], '<' );
						$keys   = array_keys( $attrs );
						if ( $static && array_diff( $keys, array( 'metadata', 'lock' ) ) ) {
							return BuildWire_Util::error( 'static_block', __( 'This block saves HTML, so changing these attributes here would break it. Use blocks-set-block-style, blocks-set-alignment or blocks-replace-block.', 'buildwire' ) );
						}
						$b['attrs'] = BuildWire_Util::deep_merge( (array) $b['attrs'], $attrs );
						return $b;
					}
				);
				return self::save( 'blocks-set-block-attrs', $post_id, $blocks, sprintf( 'Set attributes on block %1$s on page %2$d', $a['path'], $post_id ) );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-set-block-style',
			__( 'Blocks: set colours and font size', 'buildwire' ),
			'Set a block\'s text colour, background colour and font size using the theme\'s presets (slugs from blocks-get-global-styles), or add/remove CSS class names. Updates both the attributes and the saved HTML so the block stays valid.',
			array(
				'post_id'          => $pi,
				'path'             => $pa,
				'text_color'       => $r::str( 'Palette slug, e.g. primary. Empty string removes it.' ),
				'background_color' => $r::str( 'Palette slug. Empty string removes it.' ),
				'font_size'        => $r::str( 'Font size preset slug, e.g. large.' ),
				'add_class'        => $r::str( 'Class name to add.' ),
				'remove_class'     => $r::str( 'Class name to remove.' ),
			),
			array( 'post_id', 'path' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				$blocks  = is_wp_error( $blocks ) ? $blocks : BuildWire_Blocks::update_at(
					$blocks,
					(string) $a['path'],
					static function ( $b ) use ( $a ) {
						return BuildWire_Ab_Blocks::restyle( $b, $a );
					}
				);
				return self::save( 'blocks-set-block-style', $post_id, $blocks, sprintf( 'Styled block %1$s on page %2$d', $a['path'], $post_id ) );
			},
			$r::can_edit()
		);

		foreach ( array(
			'blocks-lock-block'   => array( true, __( 'Blocks: lock a block', 'buildwire' ), 'Lock a block so editors cannot move or remove it by mistake.' ),
			'blocks-unlock-block' => array( false, __( 'Blocks: unlock a block', 'buildwire' ), 'Remove the move and remove lock from a block.' ),
		) as $slug => $def ) {
			$lock = $def[0];
			$r::add(
				'blocks',
				'write',
				$slug,
				$def[1],
				$def[2],
				array(
					'post_id' => $pi,
					'path'    => $pa,
				),
				array( 'post_id', 'path' ),
				static function ( $a ) use ( $lock, $slug ) {
					$post_id = (int) $a['post_id'];
					$blocks  = BuildWire_Reg::blocks( $post_id );
					$blocks  = is_wp_error( $blocks ) ? $blocks : BuildWire_Blocks::update_at(
						$blocks,
						(string) $a['path'],
						static function ( $b ) use ( $lock ) {
							$b['attrs'] = (array) $b['attrs'];
							if ( $lock ) {
								$b['attrs']['lock'] = array(
									'move'   => true,
									'remove' => true,
								);
							} else {
								unset( $b['attrs']['lock'] );
							}
							return $b;
						}
					);
					return self::save( $slug, $post_id, $blocks, sprintf( '%1$s block %2$s on page %3$d', $lock ? 'Locked' : 'Unlocked', $a['path'], $post_id ) );
				},
				$r::can_edit()
			);
		}

		$r::add(
			'blocks',
			'read',
			'blocks-get-outline',
			__( 'Blocks: heading outline', 'buildwire' ),
			'The page\'s headings in order with their levels and paths, and skipped levels flagged.',
			array( 'post_id' => $pi ),
			array( 'post_id' ),
			static function ( $a ) {
				$blocks = BuildWire_Reg::blocks( (int) $a['post_id'] );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$out  = array();
				$prev = 1;
				foreach ( BuildWire_Blocks::walk( $blocks ) as $item ) {
					if ( 'core/heading' === $item[1]['blockName'] ) {
						$level = isset( $item[1]['attrs']['level'] ) ? (int) $item[1]['attrs']['level'] : 2;
						$out[] = array(
							'path'    => $item[0],
							'level'   => $level,
							'text'    => trim( wp_strip_all_tags( $item[1]['innerHTML'] ) ),
							'skipped' => $level > $prev + 1,
						);
						$prev  = $level;
					}
				}
				return array( 'headings' => $out );
			},
			$r::can_read_post()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-find-replace',
			__( 'Blocks: find and replace on a page', 'buildwire' ),
			'Replace text in every block on the page. Runs as a dry run unless apply is true, so you can show the user the matches first.',
			array(
				'post_id' => $pi,
				'find'    => $r::str( 'Text to find (case sensitive).' ),
				'replace' => $r::str( 'Replacement text.' ),
				'apply'   => $r::bool( 'Write the change. Default false (dry run).' ),
			),
			array( 'post_id', 'find', 'replace' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$find = (string) $a['find'];
				if ( '' === $find ) {
					return BuildWire_Util::error( 'empty_find', __( 'find cannot be empty.', 'buildwire' ) );
				}
				$hits = array();
				foreach ( BuildWire_Blocks::walk( $blocks ) as $item ) {
					$own = implode( '', array_filter( $item[1]['innerContent'], 'is_string' ) );
					$n   = substr_count( wp_strip_all_tags( $own ), $find );
					if ( $n ) {
						$hits[ $item[0] ] = $n;
					}
				}
				if ( empty( $a['apply'] ) ) {
					return array(
						'dry_run' => true,
						'matches' => array_sum( $hits ),
						'paths'   => array_keys( $hits ),
						'next'    => 'Call again with apply: true to write it.',
					);
				}
				$total = 0;
				foreach ( array_keys( $hits ) as $path ) {
					$count  = 0;
					$blocks = BuildWire_Blocks::replace_text( $blocks, (string) $path, $find, (string) $a['replace'], $count );
					if ( is_wp_error( $blocks ) ) {
						return $blocks;
					}
					$total += $count;
				}
				return self::save( 'blocks-find-replace', $post_id, $blocks, sprintf( 'Replaced %1$d match(es) on page %2$d', $total, $post_id ) );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-set-anchor',
			__( 'Blocks: set an HTML anchor', 'buildwire' ),
			'Give a block an HTML id so menus and buttons can link to it with #anchor.',
			array(
				'post_id' => $pi,
				'path'    => $pa,
				'anchor'  => $r::str( 'Anchor, letters, numbers and dashes.' ),
			),
			array( 'post_id', 'path', 'anchor' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$anchor  = sanitize_title( (string) $a['anchor'] );
				$blocks  = BuildWire_Reg::blocks( $post_id );
				$blocks  = is_wp_error( $blocks ) ? $blocks : BuildWire_Blocks::update_at(
					$blocks,
					(string) $a['path'],
					static function ( $b ) use ( $anchor ) {
						return BuildWire_Ab_Blocks::wrapper_attr( $b, 'id', $anchor );
					}
				);
				return self::save( 'blocks-set-anchor', $post_id, $blocks, sprintf( 'Set anchor #%1$s on page %2$d', $anchor, $post_id ) );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-set-alignment',
			__( 'Blocks: wide or full width', 'buildwire' ),
			'Make a block wide, full width or back to the content width. Works on blocks that support alignment (group, cover, image, columns...).',
			array(
				'post_id' => $pi,
				'path'    => $pa,
				'align'   => $r::str( 'wide, full or none.', array( 'wide', 'full', 'none' ) ),
			),
			array( 'post_id', 'path', 'align' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$align   = (string) $a['align'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				$blocks  = is_wp_error( $blocks ) ? $blocks : BuildWire_Blocks::update_at(
					$blocks,
					(string) $a['path'],
					static function ( $b ) use ( $align ) {
						$type = WP_Block_Type_Registry::get_instance()->get_registered( (string) $b['blockName'] );
						if ( ! $type || empty( $type->supports['align'] ) ) {
							return BuildWire_Util::error( 'no_align', __( 'This block does not support wide or full alignment.', 'buildwire' ) );
						}
						$b['attrs'] = (array) $b['attrs'];
						unset( $b['attrs']['align'] );
						$b = BuildWire_Ab_Blocks::wrapper_class( $b, array( 'alignwide', 'alignfull' ), 'none' === $align ? '' : 'align' . $align );
						if ( 'none' !== $align ) {
							$b['attrs']['align'] = $align;
						}
						return $b;
					}
				);
				return self::save( 'blocks-set-alignment', $post_id, $blocks, sprintf( 'Set alignment %1$s on block %2$s', $align, $a['path'] ) );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-copy-to-page',
			__( 'Blocks: copy a block to another page', 'buildwire' ),
			'Copy the block at path on one page into another block page.',
			array(
				'post_id'        => $pi,
				'path'           => $pa,
				'target_post_id' => $r::int( 'Page to copy into.' ),
				'parent_path'    => $r::str( 'Parent path on the target page, empty for the top level.' ),
				'position'       => $r::int( 'Position. -1 appends.' ),
			),
			array( 'post_id', 'path', 'target_post_id' ),
			static function ( $a ) {
				$source = BuildWire_Auth::can_read_post( (int) $a['post_id'] );
				if ( is_wp_error( $source ) ) {
					return $source;
				}
				$from  = BuildWire_Reg::blocks( (int) $a['post_id'] );
				$block = is_wp_error( $from ) ? $from : BuildWire_Blocks::get_at( $from, (string) $a['path'] );
				if ( is_wp_error( $block ) ) {
					return $block;
				}
				$target = (int) $a['target_post_id'];
				$to     = BuildWire_Reg::blocks( $target );
				$to     = is_wp_error( $to ) ? $to : BuildWire_Blocks::insert_at( $to, isset( $a['parent_path'] ) ? (string) $a['parent_path'] : '', BuildWire_Reg::pos( $a ), array( $block ) );
				return self::save( 'blocks-copy-to-page', $target, $to, sprintf( 'Copied a block from page %1$d to page %2$d', $a['post_id'], $target ) );
			},
			static function ( $a ) {
				return BuildWire_Auth::can_edit( isset( $a['target_post_id'] ) ? (int) $a['target_post_id'] : 0 );
			}
		);

		$r::add(
			'blocks',
			'read',
			'blocks-export-markup',
			__( 'Blocks: export markup', 'buildwire' ),
			'Serialized block markup of a whole page or of one block path, to reuse or back up.',
			array(
				'post_id' => $pi,
				'path'    => $r::str( 'Optional block path; empty for the whole page.' ),
			),
			array( 'post_id' ),
			static function ( $a ) {
				$blocks = BuildWire_Reg::blocks( (int) $a['post_id'] );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				if ( ! empty( $a['path'] ) ) {
					$block = BuildWire_Blocks::get_at( $blocks, (string) $a['path'] );
					return is_wp_error( $block ) ? $block : array( 'markup' => serialize_block( $block ) );
				}
				return array( 'markup' => BuildWire_Blocks::serialize( $blocks ) );
			},
			$r::can_read_post()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-swap-blocks',
			__( 'Blocks: swap two blocks', 'buildwire' ),
			'Swap two sibling blocks, for example to change the order of two sections.',
			array(
				'post_id' => $pi,
				'path'    => $pa,
				'other'   => $r::str( 'Path of the sibling to swap with.' ),
			),
			array( 'post_id', 'path', 'other' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$one = (string) $a['path'];
				$two = (string) $a['other'];
				if ( substr( $one, 0, (int) strrpos( '.' . $one, '.' ) ) !== substr( $two, 0, (int) strrpos( '.' . $two, '.' ) ) ) {
					return BuildWire_Util::error( 'not_siblings', __( 'Both paths must share the same parent.', 'buildwire' ) );
				}
				$b1 = BuildWire_Blocks::get_at( $blocks, $one );
				$b2 = BuildWire_Blocks::get_at( $blocks, $two );
				if ( is_wp_error( $b1 ) || is_wp_error( $b2 ) ) {
					return is_wp_error( $b1 ) ? $b1 : $b2;
				}
				$blocks = BuildWire_Blocks::replace_at( $blocks, $one, array( $b2 ) );
				$blocks = is_wp_error( $blocks ) ? $blocks : BuildWire_Blocks::replace_at( $blocks, $two, array( $b1 ) );
				return self::save( 'blocks-swap-blocks', $post_id, $blocks, sprintf( 'Swapped blocks %1$s and %2$s on page %3$d', $one, $two, $post_id ) );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-clear-page',
			__( 'Blocks: clear a page', 'buildwire' ),
			'Remove every block from a page, to start it again. Undo brings it all back.',
			array( 'post_id' => $pi ),
			array( 'post_id' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				return self::save( 'blocks-clear-page', $post_id, is_wp_error( $blocks ) ? $blocks : array(), sprintf( 'Cleared page %d', $post_id ) );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-get-block-schema',
			__( 'Blocks: block type details', 'buildwire' ),
			'Attributes, supports, parent rules and styles of one registered block type.',
			array( 'block' => $r::str( 'Block name, e.g. core/cover.' ) ),
			array( 'block' ),
			static function ( $a ) {
				$type = WP_Block_Type_Registry::get_instance()->get_registered( (string) $a['block'] );
				if ( ! $type ) {
					return BuildWire_Util::error( 'unknown_block', __( 'No block type with that name.', 'buildwire' ) );
				}
				return array(
					'name'       => $type->name,
					'title'      => $type->title,
					'dynamic'    => $type->is_dynamic(),
					'attributes' => $type->attributes,
					'supports'   => $type->supports,
					'parent'     => $type->parent,
					'ancestor'   => $type->ancestor,
					'styles'     => wp_list_pluck( WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( $type->name ), 'label', 'name' ),
				);
			},
			$r::can_read()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-list-variations',
			__( 'Blocks: block variations', 'buildwire' ),
			'Registered variations of a block type (for example the embed providers or group layouts).',
			array( 'block' => $r::str( 'Block name, e.g. core/embed.' ) ),
			array( 'block' ),
			static function ( $a ) {
				$type = WP_Block_Type_Registry::get_instance()->get_registered( (string) $a['block'] );
				if ( ! $type ) {
					return BuildWire_Util::error( 'unknown_block', __( 'No block type with that name.', 'buildwire' ) );
				}
				$out = array();
				foreach ( (array) $type->get_variations() as $v ) {
					$out[] = array(
						'name'  => isset( $v['name'] ) ? $v['name'] : '',
						'title' => isset( $v['title'] ) ? $v['title'] : '',
					);
				}
				return array(
					'block'      => $type->name,
					'variations' => $out,
				);
			},
			$r::can_read()
		);
	}

	/**
	 * Remove blocks marked for removal by a move.
	 *
	 * @param array $blocks Blocks.
	 * @return array
	 */
	private static function drop_marked( array $blocks ) {
		$out = array();
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['__bw_remove'] ) ) {
				continue;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$before               = count( $block['innerBlocks'] );
				$block['innerBlocks'] = self::drop_marked( $block['innerBlocks'] );
				if ( count( $block['innerBlocks'] ) !== $before ) {
					$block = self::resync( $block );
				}
			}
			$out[] = $block;
		}
		return $out;
	}

	/**
	 * Rebuild innerContent placeholders after inner blocks changed.
	 *
	 * @param array $block Block.
	 * @return array
	 */
	private static function resync( array $block ) {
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
		$content   = array( $open );
		foreach ( array_values( $block['innerBlocks'] ) as $i => $unused ) {
			if ( $i > 0 ) {
				$content[] = "\n\n";
			}
			$content[] = null;
		}
		$content[]             = $close;
		$block['innerBlocks']  = array_values( $block['innerBlocks'] );
		$block['innerContent'] = $content;
		return $block;
	}

	/**
	 * Set an attribute on a block's outer HTML tag.
	 *
	 * @param array  $b     Block.
	 * @param string $name  Attribute.
	 * @param string $value Value, empty to remove.
	 * @return array|WP_Error
	 */
	public static function wrapper_attr( array $b, $name, $value ) {
		$first = self::first_chunk( $b );
		if ( null === $first ) {
			return BuildWire_Util::error( 'no_html', __( 'This block has no HTML wrapper to change.', 'buildwire' ) );
		}
		$p = new WP_HTML_Tag_Processor( $b['innerContent'][ $first ] );
		if ( ! $p->next_tag() ) {
			return BuildWire_Util::error( 'no_html', __( 'This block has no HTML wrapper to change.', 'buildwire' ) );
		}
		if ( '' === $value ) {
			$p->remove_attribute( $name );
		} else {
			$p->set_attribute( $name, $value );
		}
		return self::store_chunk( $b, $first, $p->get_updated_html() );
	}

	/**
	 * Swap wrapper classes: remove a set, then add one.
	 *
	 * @param array    $b      Block.
	 * @param string[] $remove Classes to remove.
	 * @param string   $add    Class to add, or ''.
	 * @return array|WP_Error
	 */
	public static function wrapper_class( array $b, array $remove, $add ) {
		$first = self::first_chunk( $b );
		if ( null === $first ) {
			return BuildWire_Util::error( 'no_html', __( 'This block has no HTML wrapper to change.', 'buildwire' ) );
		}
		$p = new WP_HTML_Tag_Processor( $b['innerContent'][ $first ] );
		if ( ! $p->next_tag() ) {
			return BuildWire_Util::error( 'no_html', __( 'This block has no HTML wrapper to change.', 'buildwire' ) );
		}
		foreach ( $remove as $class ) {
			$p->remove_class( $class );
		}
		if ( '' !== $add ) {
			$p->add_class( $add );
		}
		return self::store_chunk( $b, $first, $p->get_updated_html() );
	}

	/**
	 * Index of the first HTML chunk in innerContent.
	 *
	 * @param array $b Block.
	 * @return int|null
	 */
	private static function first_chunk( array $b ) {
		foreach ( (array) $b['innerContent'] as $i => $chunk ) {
			if ( is_string( $chunk ) && false !== strpos( $chunk, '<' ) ) {
				return $i;
			}
		}
		return null;
	}

	/**
	 * Store a changed chunk and rebuild innerHTML.
	 *
	 * @param array  $b     Block.
	 * @param int    $index Chunk index.
	 * @param string $html  New chunk.
	 * @return array
	 */
	private static function store_chunk( array $b, $index, $html ) {
		$b['innerContent'][ $index ] = $html;
		$b['innerHTML']              = implode( '', array_filter( $b['innerContent'], 'is_string' ) );
		return $b;
	}

	/**
	 * Apply preset colours, font size and classes to a block.
	 *
	 * @param array $b Block.
	 * @param array $a Input.
	 * @return array|WP_Error
	 */
	public static function restyle( array $b, array $a ) {
		$b['attrs'] = (array) $b['attrs'];
		$first      = self::first_chunk( $b );
		if ( null === $first ) {
			return BuildWire_Util::error( 'no_html', __( 'This block has no HTML wrapper to style.', 'buildwire' ) );
		}
		$p = new WP_HTML_Tag_Processor( $b['innerContent'][ $first ] );
		if ( ! $p->next_tag() ) {
			return BuildWire_Util::error( 'no_html', __( 'This block has no HTML wrapper to style.', 'buildwire' ) );
		}
		$map = array(
			'text_color'       => array( 'textColor', 'has-%s-color', 'has-text-color' ),
			'background_color' => array( 'backgroundColor', 'has-%s-background-color', 'has-background' ),
			'font_size'        => array( 'fontSize', 'has-%s-font-size', '' ),
		);
		foreach ( $map as $key => $def ) {
			if ( ! isset( $a[ $key ] ) ) {
				continue;
			}
			$slug = sanitize_key( (string) $a[ $key ] );
			if ( ! empty( $b['attrs'][ $def[0] ] ) ) {
				$p->remove_class( sprintf( $def[1], sanitize_key( $b['attrs'][ $def[0] ] ) ) );
			}
			if ( '' === $slug ) {
				unset( $b['attrs'][ $def[0] ] );
				if ( $def[2] ) {
					$p->remove_class( $def[2] );
				}
				continue;
			}
			$b['attrs'][ $def[0] ] = $slug;
			$p->add_class( sprintf( $def[1], $slug ) );
			if ( $def[2] ) {
				$p->add_class( $def[2] );
			}
		}
		$classes = isset( $b['attrs']['className'] ) ? array_filter( explode( ' ', (string) $b['attrs']['className'] ) ) : array();
		if ( ! empty( $a['add_class'] ) ) {
			$class = sanitize_html_class( (string) $a['add_class'] );
			$p->add_class( $class );
			$classes[] = $class;
		}
		if ( ! empty( $a['remove_class'] ) ) {
			$class = sanitize_html_class( (string) $a['remove_class'] );
			$p->remove_class( $class );
			$classes = array_diff( $classes, array( $class ) );
		}
		$classes = array_values( array_unique( $classes ) );
		if ( $classes ) {
			$b['attrs']['className'] = implode( ' ', $classes );
		} else {
			unset( $b['attrs']['className'] );
		}
		return self::store_chunk( $b, $first, $p->get_updated_html() );
	}

	/**
	 * Core block helpers.
	 */
	private static function helpers() {
		$r    = 'BuildWire_Reg';
		$m    = 'BuildWire_Block_Make';
		$defs = array(
			'heading'      => array( __( 'Blocks: add a heading', 'buildwire' ), 'Add a heading block. Keep one level 1 heading per page.', array( 'text' => $r::str( 'Heading text.' ), 'level' => $r::int( '1 to 6, default 2.' ) ), array( 'text' ), array( $m, 'heading' ) ),
			'paragraph'    => array( __( 'Blocks: add a paragraph', 'buildwire' ), 'Add a paragraph. Inline <strong>, <em> and <a href> are kept.', array( 'text' => $r::str( 'Paragraph text.' ) ), array( 'text' ), array( $m, 'paragraph' ) ),
			'image'        => array( __( 'Blocks: add an image', 'buildwire' ), 'Add an image from the media library (id) with alt text and an optional caption.', array( 'id' => $r::int( 'Attachment id from buildwire/list-media.' ), 'url' => $r::str( 'Or an image URL on this site.' ), 'alt' => $r::str( 'Alt text; defaults to the library alt.' ), 'caption' => $r::str( 'Caption.' ) ), array(), array( $m, 'image' ) ),
			'buttons'      => array( __( 'Blocks: add buttons', 'buildwire' ), 'Add a row of buttons.', array( 'buttons' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'text' => array( 'type' => 'string' ), 'url' => array( 'type' => 'string' ) ) ) ) ), array( 'buttons' ), array( $m, 'buttons' ) ),
			'columns'      => array( __( 'Blocks: add columns', 'buildwire' ), 'Add a columns block with a paragraph in each column (texts), or empty columns (count).', array( 'texts' => $r::strings( 'One text per column.' ), 'count' => $r::int( 'Number of empty columns, 1 to 6.' ) ), array(), array( $m, 'columns' ) ),
			'group'        => array( __( 'Blocks: add a group', 'buildwire' ), 'Add a group container, optionally with a heading and text inside.', array( 'heading' => $r::str( 'Heading inside.' ), 'text' => $r::str( 'Text inside.' ) ), array(), array( $m, 'group' ) ),
			'cover'        => array( __( 'Blocks: add a cover', 'buildwire' ), 'Add a cover block with a background image, a dark overlay and centred heading and text.', array( 'id' => $r::int( 'Background image id.' ), 'heading' => $r::str( 'Heading.' ), 'text' => $r::str( 'Text.' ), 'dim' => $r::int( 'Overlay darkness 0 to 100, default 50.' ) ), array( 'id' ), array( $m, 'cover' ) ),
			'media-text'   => array( __( 'Blocks: add media and text', 'buildwire' ), 'Add an image beside a heading and text.', array( 'id' => $r::int( 'Image id.' ), 'heading' => $r::str( 'Heading.' ), 'text' => $r::str( 'Text.' ), 'image_right' => $r::bool( 'Image on the right.' ) ), array( 'id' ), array( $m, 'media_text' ) ),
			'gallery'      => array( __( 'Blocks: add a gallery', 'buildwire' ), 'Add a gallery of media library images.', array( 'ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ) ), array( 'ids' ), array( $m, 'gallery' ) ),
			'list'         => array( __( 'Blocks: add a list', 'buildwire' ), 'Add a bulleted or numbered list.', array( 'items' => $r::strings( 'List items.' ), 'ordered' => $r::bool( 'Numbered list.' ) ), array( 'items' ), array( $m, 'items_list' ) ),
			'quote'        => array( __( 'Blocks: add a quote', 'buildwire' ), 'Add a quote with an optional citation.', array( 'text' => $r::str( 'Quote.' ), 'cite' => $r::str( 'Who said it.' ) ), array( 'text' ), array( $m, 'quote' ) ),
			'pullquote'    => array( __( 'Blocks: add a pullquote', 'buildwire' ), 'Add a large pull quote.', array( 'text' => $r::str( 'Quote.' ), 'cite' => $r::str( 'Who said it.' ) ), array( 'text' ), array( $m, 'pullquote' ) ),
			'table'        => array( __( 'Blocks: add a table', 'buildwire' ), 'Add a table with an optional header row.', array( 'head' => $r::strings( 'Header cells.' ), 'rows' => array( 'type' => 'array', 'items' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ) ) ), array( 'rows' ), array( $m, 'table' ) ),
			'separator'    => array( __( 'Blocks: add a separator', 'buildwire' ), 'Add a horizontal line.', array(), array(), static function () {
				return BuildWire_Block_Make::separator();
			} ),
			'spacer'       => array( __( 'Blocks: add a spacer', 'buildwire' ), 'Add vertical space.', array( 'height' => $r::int( 'Height in px, default 40.' ) ), array(), array( $m, 'spacer' ) ),
			'video'        => array( __( 'Blocks: add a video', 'buildwire' ), 'Add a video from the media library.', array( 'id' => $r::int( 'Video attachment id.' ) ), array( 'id' ), static function ( $a ) {
				return BuildWire_Block_Make::av( 'video', $a );
			} ),
			'audio'        => array( __( 'Blocks: add audio', 'buildwire' ), 'Add an audio player from the media library.', array( 'id' => $r::int( 'Audio attachment id.' ) ), array( 'id' ), static function ( $a ) {
				return BuildWire_Block_Make::av( 'audio', $a );
			} ),
			'embed'        => array( __( 'Blocks: add an embed', 'buildwire' ), 'Embed a YouTube, Vimeo or other oEmbed link.', array( 'url' => $r::str( 'Link to embed.' ) ), array( 'url' ), array( $m, 'embed' ) ),
			'file'         => array( __( 'Blocks: add a file download', 'buildwire' ), 'Add a download link for a media library file.', array( 'id' => $r::int( 'File attachment id.' ) ), array( 'id' ), array( $m, 'file' ) ),
			'code'         => array( __( 'Blocks: add a code block', 'buildwire' ), 'Add a code block that shows code as text (it never runs).', array( 'code' => $r::str( 'Code to show.' ) ), array( 'code' ), array( $m, 'code' ) ),
			'details'      => array( __( 'Blocks: add a details toggle', 'buildwire' ), 'Add a show/hide toggle, useful for FAQs.', array( 'summary' => $r::str( 'Visible question or title.' ), 'text' => $r::str( 'Hidden answer.' ) ), array( 'summary' ), array( $m, 'details' ) ),
			'social-links' => array( __( 'Blocks: add social links', 'buildwire' ), 'Add social media icons.', array( 'links' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'service' => array( 'type' => 'string' ), 'url' => array( 'type' => 'string' ) ) ) ) ), array( 'links' ), array( $m, 'social_links' ) ),
			'query-loop'   => array( __( 'Blocks: add a post list', 'buildwire' ), 'Add a query loop listing recent posts with titles and excerpts.', array( 'post_type' => $r::str( 'Post type, default post.' ), 'per_page' => $r::int( 'How many, default 6.' ) ), array(), array( $m, 'query_loop' ) ),
		);
		$dynamic = array(
			'navigation'   => array( 'navigation', __( 'Blocks: add a navigation menu', 'buildwire' ), 'Add a navigation block. Pass ref with a menu id from blocks-list-navigation-menus.', array( 'ref' => $r::int( 'Navigation menu id.' ) ) ),
			'search'       => array( 'search', __( 'Blocks: add a search box', 'buildwire' ), 'Add a search form.', array( 'label' => $r::str( 'Label, default Search.' ) ) ),
			'latest-posts' => array( 'latest-posts', __( 'Blocks: add latest posts', 'buildwire' ), 'Add a simple list of recent posts.', array( 'count' => $r::int( 'How many, default 5.' ) ) ),
			'site-logo'    => array( 'site-logo', __( 'Blocks: add the site logo', 'buildwire' ), 'Add the site logo.', array() ),
			'site-title'   => array( 'site-title', __( 'Blocks: add the site title', 'buildwire' ), 'Add the site title.', array() ),
			'post-title'   => array( 'post-title', __( 'Blocks: add the post title', 'buildwire' ), 'Add the current post\'s title (for templates).', array() ),
			'post-content' => array( 'post-content', __( 'Blocks: add the post content', 'buildwire' ), 'Add the current post\'s content (for templates).', array() ),
		);
		foreach ( $dynamic as $slug => $def ) {
			$block = $def[0];
			$defs[ $slug ] = array(
				$def[1],
				$def[2],
				$def[3],
				array(),
				static function ( $a ) use ( $block ) {
					$attrs = array();
					if ( 'navigation' === $block && ! empty( $a['ref'] ) ) {
						$attrs['ref'] = (int) $a['ref'];
					}
					if ( 'search' === $block ) {
						$label = ! empty( $a['label'] ) ? sanitize_text_field( (string) $a['label'] ) : __( 'Search', 'buildwire' );
						$attrs = array(
							'label'      => $label,
							'buttonText' => $label,
						);
					}
					if ( 'latest-posts' === $block ) {
						$attrs['postsToShow'] = max( 1, min( 20, isset( $a['count'] ) ? (int) $a['count'] : 5 ) );
					}
					return BuildWire_Block_Make::wrap( $block, $attrs, null );
				},
			);
		}
		foreach ( $defs as $slug => $def ) {
			$make = $def[4];
			$what = str_replace( '-', ' ', $slug );
			$r::add(
				'blocks',
				'write',
				'blocks-add-' . $slug,
				$def[0],
				$def[1] . ' Placed at parent_path/position, or at the end of the page.',
				array_merge( $r::placement(), $def[2] ),
				array_merge( array( 'post_id' ), $def[3] ),
				static function ( $a ) use ( $make, $slug, $what ) {
					return self::insert( 'blocks-add-' . $slug, $a, call_user_func( $make, $a ), $what );
				},
				$r::can_edit()
			);
		}
	}

	/**
	 * Patterns and synced patterns.
	 */
	private static function patterns() {
		$r = 'BuildWire_Reg';

		$r::add(
			'blocks',
			'read',
			'blocks-list-patterns',
			__( 'Blocks: list patterns', 'buildwire' ),
			'Registered block patterns from the theme and plugins, optionally in one category or matching a search.',
			array(
				'category' => $r::str( 'Category slug.' ),
				'search'   => $r::str( 'Text in the title.' ),
			),
			array(),
			static function ( $a ) {
				$out = array();
				foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $p ) {
					if ( ! empty( $a['category'] ) && ! in_array( (string) $a['category'], isset( $p['categories'] ) ? (array) $p['categories'] : array(), true ) ) {
						continue;
					}
					if ( ! empty( $a['search'] ) && false === stripos( $p['title'], (string) $a['search'] ) ) {
						continue;
					}
					$out[] = array(
						'name'       => $p['name'],
						'title'      => $p['title'],
						'categories' => isset( $p['categories'] ) ? $p['categories'] : array(),
					);
				}
				return array(
					'count'    => count( $out ),
					'patterns' => array_slice( $out, 0, 150 ),
				);
			},
			$r::can_read()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-get-pattern',
			__( 'Blocks: read a pattern', 'buildwire' ),
			'One registered pattern with its block markup.',
			array( 'name' => $r::str( 'Pattern name from blocks-list-patterns.' ) ),
			array( 'name' ),
			static function ( $a ) {
				$p = WP_Block_Patterns_Registry::get_instance()->get_registered( (string) $a['name'] );
				return $p ? array(
					'name'    => $p['name'],
					'title'   => $p['title'],
					'content' => $p['content'],
				) : BuildWire_Util::error( 'unknown_pattern', __( 'No pattern with that name.', 'buildwire' ) );
			},
			$r::can_read()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-insert-pattern',
			__( 'Blocks: insert a pattern', 'buildwire' ),
			'Insert a registered pattern into a page.',
			array_merge( $r::placement(), array( 'name' => $r::str( 'Pattern name.' ) ) ),
			array( 'post_id', 'name' ),
			static function ( $a ) {
				$p = WP_Block_Patterns_Registry::get_instance()->get_registered( (string) $a['name'] );
				if ( ! $p ) {
					return BuildWire_Util::error( 'unknown_pattern', __( 'No pattern with that name.', 'buildwire' ) );
				}
				return self::insert( 'blocks-insert-pattern', $a, (string) $p['content'], 'pattern ' . $p['title'] );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-list-pattern-categories',
			__( 'Blocks: pattern categories', 'buildwire' ),
			'Registered pattern categories.',
			array(),
			array(),
			static function () {
				return array( 'categories' => wp_list_pluck( WP_Block_Pattern_Categories_Registry::get_instance()->get_all_registered(), 'label', 'name' ) );
			},
			$r::can_read()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-list-synced-patterns',
			__( 'Blocks: list synced patterns', 'buildwire' ),
			'Synced patterns (reusable blocks) saved on this site.',
			array(),
			array(),
			static function () {
				$posts = get_posts(
					array(
						'post_type'   => 'wp_block',
						'numberposts' => 200,
						'post_status' => array( 'publish', 'draft' ),
					)
				);
				$out   = array();
				foreach ( $posts as $post ) {
					$out[] = array(
						'id'     => $post->ID,
						'title'  => $post->post_title,
						'synced' => 'unsynced' !== get_post_meta( $post->ID, 'wp_pattern_sync_status', true ),
					);
				}
				return array( 'patterns' => $out );
			},
			$r::can_read()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-get-synced-pattern',
			__( 'Blocks: read a synced pattern', 'buildwire' ),
			'A synced pattern\'s title and block markup.',
			array( 'id' => $r::int( 'Synced pattern id.' ) ),
			array( 'id' ),
			static function ( $a ) {
				$post = get_post( (int) $a['id'] );
				if ( ! $post || 'wp_block' !== $post->post_type ) {
					return BuildWire_Util::error( 'not_found', __( 'No synced pattern with that id.', 'buildwire' ) );
				}
				return array(
					'id'      => $post->ID,
					'title'   => $post->post_title,
					'content' => $post->post_content,
				);
			},
			$r::can_read()
		);

		$r::add(
			'blocks',
			'publish',
			'blocks-create-synced-pattern',
			__( 'Blocks: create a synced pattern', 'buildwire' ),
			'Save block markup as a synced pattern that can be reused on many pages.',
			array(
				'title'  => $r::str( 'Pattern title.' ),
				'markup' => $r::str( 'Block markup.' ),
				'synced' => $r::bool( 'Synced (edits update every copy). Default true.' ),
			),
			array( 'title', 'markup' ),
			static function ( $a ) {
				$blocks = BuildWire_Blocks::validate_markup( (string) $a['markup'] );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				return self::new_synced( (string) $a['title'], BuildWire_Blocks::serialize( $blocks ), ! isset( $a['synced'] ) || ! empty( $a['synced'] ), 'buildwire/blocks-create-synced-pattern' );
			},
			$r::can_design()
		);

		$r::add(
			'blocks',
			'publish',
			'blocks-update-synced-pattern',
			__( 'Blocks: update a synced pattern', 'buildwire' ),
			'Replace a synced pattern\'s markup. Every page that uses it changes too. Undo restores it.',
			array(
				'id'     => $r::int( 'Synced pattern id.' ),
				'markup' => $r::str( 'New block markup.' ),
				'title'  => $r::str( 'New title.' ),
			),
			array( 'id' ),
			static function ( $a ) {
				$id   = (int) $a['id'];
				$post = get_post( $id );
				if ( ! $post || 'wp_block' !== $post->post_type ) {
					return BuildWire_Util::error( 'not_found', __( 'No synced pattern with that id.', 'buildwire' ) );
				}
				$fields = array( 'ID' => $id );
				if ( isset( $a['markup'] ) ) {
					$blocks = BuildWire_Blocks::validate_markup( (string) $a['markup'] );
					if ( is_wp_error( $blocks ) ) {
						return $blocks;
					}
					$fields['post_content'] = BuildWire_Blocks::serialize( $blocks );
				}
				if ( isset( $a['title'] ) ) {
					$fields['post_title'] = sanitize_text_field( (string) $a['title'] );
				}
				return BuildWire_Site::change(
					'buildwire/blocks-update-synced-pattern',
					$id,
					sprintf( 'Updated synced pattern %d', $id ),
					static function () use ( $fields ) {
						$done = wp_update_post( wp_slash( $fields ), true );
						return is_wp_error( $done ) ? $done : array();
					}
				);
			},
			$r::can_design()
		);

		$r::add(
			'blocks',
			'publish',
			'blocks-delete-synced-pattern',
			__( 'Blocks: delete a synced pattern', 'buildwire' ),
			'Move a synced pattern to the trash. Pages that use it show a missing-pattern notice until it is restored. Undo restores it.',
			array( 'id' => $r::int( 'Synced pattern id.' ) ),
			array( 'id' ),
			static function ( $a ) {
				$id   = (int) $a['id'];
				$post = get_post( $id );
				if ( ! $post || 'wp_block' !== $post->post_type ) {
					return BuildWire_Util::error( 'not_found', __( 'No synced pattern with that id.', 'buildwire' ) );
				}
				return BuildWire_Site::change(
					'buildwire/blocks-delete-synced-pattern',
					$id,
					sprintf( 'Trashed synced pattern %d', $id ),
					static function () use ( $id ) {
						return wp_trash_post( $id ) ? array( 'trashed' => true ) : BuildWire_Util::error( 'trash_failed', __( 'The pattern could not be trashed.', 'buildwire' ) );
					}
				);
			},
			$r::can_design()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-convert-to-synced',
			__( 'Blocks: turn a block into a synced pattern', 'buildwire' ),
			'Save the block at path as a new synced pattern and put a reference to it in its place.',
			array(
				'post_id' => $r::post_id(),
				'path'    => $r::path(),
				'title'   => $r::str( 'Pattern title.' ),
			),
			array( 'post_id', 'path', 'title' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				$block   = is_wp_error( $blocks ) ? $blocks : BuildWire_Blocks::get_at( $blocks, (string) $a['path'] );
				if ( is_wp_error( $block ) ) {
					return $block;
				}
				if ( ! current_user_can( 'edit_theme_options' ) && ! current_user_can( 'edit_posts' ) ) {
					return BuildWire_Util::error( 'forbidden', __( 'The connected user cannot create patterns.', 'buildwire' ) );
				}
				$id = wp_insert_post(
					wp_slash(
						array(
							'post_type'    => 'wp_block',
							'post_status'  => 'publish',
							'post_title'   => sanitize_text_field( (string) $a['title'] ),
							'post_content' => serialize_block( $block ),
						)
					),
					true
				);
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				$ref = BuildWire_Emitter_Blocks::block( 'core/block', array( 'ref' => (int) $id ) );
				$out = self::save( 'blocks-convert-to-synced', $post_id, BuildWire_Blocks::replace_at( $blocks, (string) $a['path'], array( $ref ) ), sprintf( 'Turned block %1$s into synced pattern %2$d', $a['path'], $id ) );
				if ( is_array( $out ) ) {
					$out['pattern_id'] = (int) $id;
				}
				return $out;
			},
			$r::can_edit()
		);
	}

	/**
	 * Create a synced pattern with a history record.
	 *
	 * @param string $title   Title.
	 * @param string $content Markup.
	 * @param bool   $synced  Synced.
	 * @param string $ability Ability.
	 * @return array|WP_Error
	 */
	private static function new_synced( $title, $content, $synced, $ability ) {
		return BuildWire_Site::change(
			$ability,
			0,
			'Created synced pattern ' . $title,
			static function () use ( $title, $content, $synced ) {
				$id = wp_insert_post(
					wp_slash(
						array(
							'post_type'    => 'wp_block',
							'post_status'  => 'publish',
							'post_title'   => sanitize_text_field( $title ),
							'post_content' => $content,
						)
					),
					true
				);
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				if ( ! $synced ) {
					update_post_meta( $id, 'wp_pattern_sync_status', 'unsynced' );
				}
				return array( 'post_id' => (int) $id );
			}
		);
	}

	/**
	 * Site editor templates and template parts (block themes).
	 */
	private static function site_editor() {
		$r     = 'BuildWire_Reg';
		$kinds = array(
			'templates'      => array( 'wp_template', __( 'template', 'buildwire' ) ),
			'template-parts' => array( 'wp_template_part', __( 'template part', 'buildwire' ) ),
		);
		foreach ( $kinds as $route => $kind ) {
			$type   = $kind[0];
			$single = 'templates' === $route ? 'template' : 'template-part';
			$r::add(
				'blocks',
				'read',
				'blocks-list-' . $route,
				'templates' === $route ? __( 'Blocks: list templates', 'buildwire' ) : __( 'Blocks: list template parts', 'buildwire' ),
				'templates' === $route ? 'Site editor templates of the active block theme (home, single, page, archive, 404...), and whether each was customised.' : 'Template parts of the active block theme (header, footer...), and whether each was customised.',
				array(),
				array(),
				static function () use ( $type ) {
					if ( ! wp_is_block_theme() ) {
						return BuildWire_Util::error( 'not_block_theme', __( 'The active theme is not a block theme, so it has no site editor templates.', 'buildwire' ) );
					}
					$out = array();
					foreach ( get_block_templates( array(), $type ) as $t ) {
						$out[] = array(
							'id'         => $t->id,
							'slug'       => $t->slug,
							'title'      => $t->title,
							'area'       => isset( $t->area ) ? $t->area : '',
							'customised' => 'custom' === $t->source,
						);
					}
					return array( 'items' => $out );
				},
				$r::can_read()
			);

			$r::add(
				'blocks',
				'read',
				'blocks-get-' . $single,
				'templates' === $route ? __( 'Blocks: read a template', 'buildwire' ) : __( 'Blocks: read a template part', 'buildwire' ),
				'One ' . $kind[1] . ' with its block markup. Pass the id from the list (theme//slug).',
				array( 'id' => $r::str( 'Id such as twentytwentyfive//home.' ) ),
				array( 'id' ),
				static function ( $a ) use ( $type ) {
					$t = get_block_template( (string) $a['id'], $type );
					return $t ? array(
						'id'      => $t->id,
						'title'   => $t->title,
						'content' => $t->content,
						'source'  => $t->source,
					) : BuildWire_Util::error( 'not_found', __( 'No template with that id.', 'buildwire' ) );
				},
				$r::can_read()
			);

			$r::add(
				'blocks',
				'publish',
				'blocks-update-' . $single,
				'templates' === $route ? __( 'Blocks: update a template', 'buildwire' ) : __( 'Blocks: update a template part', 'buildwire' ),
				'Replace a ' . $kind[1] . '\'s block markup. It goes live on the whole site at once. Undo restores the previous version.',
				array(
					'id'     => $r::str( 'Id such as twentytwentyfive//home.' ),
					'markup' => $r::str( 'New block markup.' ),
				),
				array( 'id', 'markup' ),
				static function ( $a ) use ( $route, $type, $single ) {
					return self::save_template( $route, $type, (string) $a['id'], (string) $a['markup'], 'buildwire/blocks-update-' . $single );
				},
				$r::can_design()
			);
		}

		$r::add(
			'blocks',
			'publish',
			'blocks-reset-template',
			__( 'Blocks: reset a template', 'buildwire' ),
			'Remove your customisation of a template or template part so the theme\'s original is used again.',
			array(
				'id'   => $r::str( 'Id such as twentytwentyfive//home.' ),
				'kind' => $r::str( 'template or template-part.', array( 'template', 'template-part' ) ),
			),
			array( 'id' ),
			static function ( $a ) {
				$type = isset( $a['kind'] ) && 'template-part' === $a['kind'] ? 'wp_template_part' : 'wp_template';
				$t    = get_block_template( (string) $a['id'], $type );
				if ( ! $t || 'custom' !== $t->source || ! $t->wp_id ) {
					return BuildWire_Util::error( 'not_customised', __( 'That template is not customised, so there is nothing to reset.', 'buildwire' ) );
				}
				$id = (int) $t->wp_id;
				return BuildWire_Site::change(
					'buildwire/blocks-reset-template',
					$id,
					'Reset template ' . $t->slug,
					static function () use ( $id ) {
						return wp_trash_post( $id ) ? array( 'reset' => true ) : BuildWire_Util::error( 'reset_failed', __( 'The template could not be reset.', 'buildwire' ) );
					}
				);
			},
			$r::can_design()
		);

		$r::add(
			'blocks',
			'publish',
			'blocks-create-template-part',
			__( 'Blocks: create a template part', 'buildwire' ),
			'Create a new template part (header, footer or general) in the active block theme.',
			array(
				'slug'   => $r::str( 'Slug, e.g. promo-header.' ),
				'title'  => $r::str( 'Title.' ),
				'area'   => $r::str( 'header, footer or uncategorized.', array( 'header', 'footer', 'uncategorized' ) ),
				'markup' => $r::str( 'Block markup.' ),
			),
			array( 'slug', 'title', 'markup' ),
			static function ( $a ) {
				if ( ! wp_is_block_theme() ) {
					return BuildWire_Util::error( 'not_block_theme', __( 'The active theme is not a block theme.', 'buildwire' ) );
				}
				$blocks = BuildWire_Blocks::validate_markup( (string) $a['markup'] );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$data = BuildWire_Auth::rest(
					'POST',
					'/wp/v2/template-parts',
					array(
						'slug'    => sanitize_title( (string) $a['slug'] ),
						'title'   => sanitize_text_field( (string) $a['title'] ),
						'area'    => isset( $a['area'] ) ? (string) $a['area'] : 'uncategorized',
						'content' => BuildWire_Blocks::serialize( $blocks ),
					)
				);
				if ( is_wp_error( $data ) ) {
					return $data;
				}
				BuildWire_History::record( 'buildwire/blocks-create-template-part', isset( $data['wp_id'] ) ? (int) $data['wp_id'] : 0, array( 'exists' => false ), 'Created template part ' . $a['slug'] );
				return array(
					'ok' => true,
					'id' => isset( $data['id'] ) ? $data['id'] : '',
				);
			},
			$r::can_design()
		);
	}

	/**
	 * Save a template or template part through the core REST controller, with a history record
	 * of the customised post so undo works.
	 *
	 * @param string $route   templates or template-parts.
	 * @param string $type    Post type.
	 * @param string $id      Template id.
	 * @param string $markup  Markup.
	 * @param string $ability Ability.
	 * @return array|WP_Error
	 */
	private static function save_template( $route, $type, $id, $markup, $ability ) {
		$blocks = BuildWire_Blocks::validate_markup( $markup );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		$t = get_block_template( $id, $type );
		if ( ! $t ) {
			return BuildWire_Util::error( 'not_found', __( 'No template with that id.', 'buildwire' ) );
		}
		$before = $t->wp_id ? BuildWire_History::capture( (int) $t->wp_id ) : array( 'exists' => false );
		$data   = BuildWire_Auth::rest( 'POST', '/wp/v2/' . $route . '/' . $id, array( 'content' => BuildWire_Blocks::serialize( $blocks ) ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$wp_id     = isset( $data['wp_id'] ) ? (int) $data['wp_id'] : (int) $t->wp_id;
		$change_id = BuildWire_History::record( $ability, $wp_id, $before, 'Updated ' . $t->slug );
		return array(
			'ok'        => true,
			'id'        => $id,
			'change_id' => $change_id,
			'note'      => 'Live on the whole site now. Undo with buildwire/undo and this change_id.',
		);
	}

	/**
	 * Global styles.
	 */
	private static function styles() {
		$r = 'BuildWire_Reg';

		$r::add(
			'blocks',
			'read',
			'blocks-get-global-styles',
			__( 'Blocks: global styles', 'buildwire' ),
			'The site\'s colour palette, font families, font sizes and spacing presets (with slugs to use in block styles), from theme.json and your customisations.',
			array(),
			array(),
			static function () {
				$s = wp_get_global_settings();
				return array(
					'colors'     => self::presets( isset( $s['color']['palette'] ) ? $s['color']['palette'] : array(), 'color' ),
					'font_sizes' => self::presets( isset( $s['typography']['fontSizes'] ) ? $s['typography']['fontSizes'] : array(), 'size' ),
					'fonts'      => self::presets( isset( $s['typography']['fontFamilies'] ) ? $s['typography']['fontFamilies'] : array(), 'fontFamily' ),
					'spacing'    => self::presets( isset( $s['spacing']['spacingSizes'] ) ? $s['spacing']['spacingSizes'] : array(), 'size' ),
					'styles'     => wp_get_global_styles(),
				);
			},
			$r::can_read()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-get-theme-json',
			__( 'Blocks: theme.json', 'buildwire' ),
			'The merged theme.json data (theme plus your customisations): settings and styles.',
			array(),
			array(),
			static function () {
				return array( 'theme_json' => WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data() );
			},
			$r::can_read()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-list-style-variations',
			__( 'Blocks: style variations', 'buildwire' ),
			'The theme\'s ready-made style variations (alternative colour and font sets).',
			array(),
			array(),
			static function () {
				$out = array();
				foreach ( WP_Theme_JSON_Resolver::get_style_variations() as $v ) {
					$out[] = array( 'title' => isset( $v['title'] ) ? $v['title'] : '' );
				}
				return array( 'variations' => $out );
			},
			$r::can_read()
		);

		$writers = array(
			'blocks-set-global-colors'     => array( __( 'Blocks: set palette colours', 'buildwire' ), 'Change or add colours in the site palette by slug. Every block using that slug changes site-wide.', array( 'colors' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'slug' => array( 'type' => 'string' ), 'name' => array( 'type' => 'string' ), 'color' => array( 'type' => 'string' ) ) ) ) ), array( 'colors' ) ),
			'blocks-set-global-typography' => array( __( 'Blocks: set site typography', 'buildwire' ), 'Set the body and heading font family (a font family slug or a self-hosted font name) and base font size.', array( 'body_font' => $r::str( 'Font family slug.' ), 'heading_font' => $r::str( 'Font family slug.' ), 'font_size' => $r::str( 'Base size, e.g. 18px.' ), 'line_height' => $r::str( 'Body line height, e.g. 1.6.' ) ), array() ),
			'blocks-set-global-spacing'    => array( __( 'Blocks: set site spacing', 'buildwire' ), 'Set the site\'s block gap and root padding.', array( 'block_gap' => $r::str( 'e.g. 24px.' ), 'padding' => $r::str( 'Left and right root padding, e.g. 24px.' ) ), array() ),
			'blocks-apply-style-variation' => array( __( 'Blocks: apply a style variation', 'buildwire' ), 'Switch the site to one of the theme\'s style variations by title.', array( 'title' => $r::str( 'Variation title from blocks-list-style-variations.' ) ), array( 'title' ) ),
			'blocks-set-block-type-styles' => array( __( 'Blocks: style a block type site-wide', 'buildwire' ), 'Set colours and typography for every block of one type, e.g. all core/button blocks.', array( 'block' => $r::str( 'Block name.' ), 'text' => $r::str( 'Text colour, a hex value or var:preset|color|slug.' ), 'background' => $r::str( 'Background colour.' ), 'font_size' => $r::str( 'Font size.' ), 'radius' => $r::str( 'Border radius, e.g. 8px.' ) ), array( 'block' ) ),
		);
		foreach ( $writers as $slug => $def ) {
			$r::add(
				'blocks',
				'publish',
				$slug,
				$def[0],
				$def[1] . ' Live site-wide at once. Undo restores the previous styles.',
				$def[2],
				$def[3],
				static function ( $a ) use ( $slug ) {
					return self::write_styles( $slug, $a );
				},
				$r::can_design()
			);
		}

		$r::add(
			'blocks',
			'read',
			'blocks-list-navigation-menus',
			__( 'Blocks: list navigation menus', 'buildwire' ),
			'Navigation menus used by the navigation block (block themes).',
			array(),
			array(),
			static function () {
				$out = array();
				foreach ( get_posts(
					array(
						'post_type'   => 'wp_navigation',
						'numberposts' => 50,
						'post_status' => array( 'publish', 'draft' ),
					)
				) as $post ) {
					$out[] = array(
						'id'    => $post->ID,
						'title' => $post->post_title,
					);
				}
				return array( 'menus' => $out );
			},
			$r::can_read()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-get-navigation',
			__( 'Blocks: read a navigation menu', 'buildwire' ),
			'One navigation menu\'s links as block markup.',
			array( 'id' => $r::int( 'Navigation menu id.' ) ),
			array( 'id' ),
			static function ( $a ) {
				$post = get_post( (int) $a['id'] );
				if ( ! $post || 'wp_navigation' !== $post->post_type ) {
					return BuildWire_Util::error( 'not_found', __( 'No navigation menu with that id.', 'buildwire' ) );
				}
				return array(
					'id'      => $post->ID,
					'title'   => $post->post_title,
					'content' => $post->post_content,
				);
			},
			$r::can_read()
		);

		$r::add(
			'blocks',
			'publish',
			'blocks-update-navigation',
			__( 'Blocks: update a navigation menu', 'buildwire' ),
			'Replace a navigation menu\'s links. Pass links as label and url pairs. Live at once; undo restores it.',
			array(
				'id'    => $r::int( 'Navigation menu id.' ),
				'links' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'label' => array( 'type' => 'string' ),
							'url'   => array( 'type' => 'string' ),
						),
					),
				),
			),
			array( 'id', 'links' ),
			static function ( $a ) {
				$id   = (int) $a['id'];
				$post = get_post( $id );
				if ( ! $post || 'wp_navigation' !== $post->post_type ) {
					return BuildWire_Util::error( 'not_found', __( 'No navigation menu with that id.', 'buildwire' ) );
				}
				$markup = '';
				foreach ( (array) $a['links'] as $link ) {
					$link    = (array) $link;
					$markup .= BuildWire_Block_Make::wrap(
						'navigation-link',
						array(
							'label' => sanitize_text_field( isset( $link['label'] ) ? (string) $link['label'] : '' ),
							'url'   => esc_url_raw( isset( $link['url'] ) ? (string) $link['url'] : '' ),
							'kind'  => 'custom',
						),
						null
					) . "\n\n";
				}
				return BuildWire_Site::change(
					'buildwire/blocks-update-navigation',
					$id,
					sprintf( 'Updated navigation menu %d', $id ),
					static function () use ( $id, $markup ) {
						$done = wp_update_post(
							wp_slash(
								array(
									'ID'           => $id,
									'post_content' => trim( $markup ),
								)
							),
							true
						);
						return is_wp_error( $done ) ? $done : array();
					}
				);
			},
			$r::can_design()
		);
	}

	/**
	 * Preset list, compact.
	 *
	 * @param array  $list  Presets by origin.
	 * @param string $value Value key.
	 * @return array
	 */
	private static function presets( $list, $value ) {
		$out = array();
		foreach ( (array) $list as $origin => $items ) {
			foreach ( (array) $items as $item ) {
				if ( isset( $item['slug'] ) ) {
					$out[ $item['slug'] ] = array(
						'name'   => isset( $item['name'] ) ? $item['name'] : $item['slug'],
						'value'  => isset( $item[ $value ] ) ? $item[ $value ] : '',
						'origin' => $origin,
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Write the user's global styles post with a history record.
	 *
	 * @param string $slug Ability slug.
	 * @param array  $a    Input.
	 * @return array|WP_Error
	 */
	private static function write_styles( $slug, array $a ) {
		if ( ! wp_is_block_theme() && ! wp_theme_has_theme_json() ) {
			return BuildWire_Util::error( 'no_theme_json', __( 'The active theme has no theme.json, so it has no global styles.', 'buildwire' ) );
		}
		$id = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		if ( ! $id ) {
			return BuildWire_Util::error( 'no_styles_post', __( 'Could not open the site\'s global styles.', 'buildwire' ) );
		}
		$data = json_decode( (string) get_post_field( 'post_content', $id ), true );
		$data = is_array( $data ) ? $data : array();
		$data = wp_parse_args(
			$data,
			array(
				'version'                     => WP_Theme_JSON::LATEST_SCHEMA,
				'isGlobalStylesUserThemeJSON' => true,
			)
		);
		$clean = static function ( $v ) {
			$v = trim( (string) $v );
			return preg_match( '/^(#[0-9a-fA-F]{3,8}|var:preset\|[a-z-]+\|[a-z0-9-]+|[0-9.]+(px|rem|em|%|vw|vh)?|clamp\([^;{}]*\))$/', $v ) ? $v : '';
		};
		switch ( $slug ) {
			case 'blocks-set-global-colors':
				$palette = isset( $data['settings']['color']['palette']['custom'] ) ? (array) $data['settings']['color']['palette']['custom'] : array();
				if ( ! $palette ) {
					$merged  = wp_get_global_settings( array( 'color', 'palette' ) );
					$palette = isset( $merged['theme'] ) ? (array) $merged['theme'] : array();
				}
				$by = array();
				foreach ( $palette as $item ) {
					$by[ $item['slug'] ] = $item;
				}
				foreach ( (array) $a['colors'] as $c ) {
					$c     = (array) $c;
					$slugc = sanitize_key( isset( $c['slug'] ) ? (string) $c['slug'] : '' );
					$hex   = sanitize_hex_color( isset( $c['color'] ) ? (string) $c['color'] : '' );
					if ( '' === $slugc || ! $hex ) {
						return BuildWire_Util::error( 'bad_color', __( 'Each colour needs a slug and a hex value like #1a2b3c.', 'buildwire' ) );
					}
					$by[ $slugc ] = array(
						'slug'  => $slugc,
						'name'  => isset( $c['name'] ) ? sanitize_text_field( (string) $c['name'] ) : ( isset( $by[ $slugc ]['name'] ) ? $by[ $slugc ]['name'] : $slugc ),
						'color' => $hex,
					);
				}
				$data['settings']['color']['palette']['custom'] = array_values( $by );
				break;
			case 'blocks-set-global-typography':
				foreach ( array(
					'body_font'    => array( 'styles', 'typography', 'fontFamily' ),
					'heading_font' => array( 'styles', 'elements', 'heading', 'typography', 'fontFamily' ),
				) as $key => $path ) {
					if ( ! empty( $a[ $key ] ) ) {
						$value = 'var:preset|font-family|' . sanitize_key( (string) $a[ $key ] );
						_wp_array_set( $data, $path, $value );
					}
				}
				if ( ! empty( $a['font_size'] ) && $clean( $a['font_size'] ) ) {
					_wp_array_set( $data, array( 'styles', 'typography', 'fontSize' ), $clean( $a['font_size'] ) );
				}
				if ( ! empty( $a['line_height'] ) && $clean( $a['line_height'] ) ) {
					_wp_array_set( $data, array( 'styles', 'typography', 'lineHeight' ), $clean( $a['line_height'] ) );
				}
				break;
			case 'blocks-set-global-spacing':
				if ( ! empty( $a['block_gap'] ) && $clean( $a['block_gap'] ) ) {
					_wp_array_set( $data, array( 'styles', 'spacing', 'blockGap' ), $clean( $a['block_gap'] ) );
				}
				if ( ! empty( $a['padding'] ) && $clean( $a['padding'] ) ) {
					_wp_array_set( $data, array( 'styles', 'spacing', 'padding', 'left' ), $clean( $a['padding'] ) );
					_wp_array_set( $data, array( 'styles', 'spacing', 'padding', 'right' ), $clean( $a['padding'] ) );
				}
				break;
			case 'blocks-apply-style-variation':
				$found = null;
				foreach ( WP_Theme_JSON_Resolver::get_style_variations() as $v ) {
					if ( isset( $v['title'] ) && 0 === strcasecmp( $v['title'], (string) $a['title'] ) ) {
						$found = $v;
					}
				}
				if ( ! $found ) {
					return BuildWire_Util::error( 'unknown_variation', __( 'No style variation with that title.', 'buildwire' ) );
				}
				$data = array(
					'version'                     => WP_Theme_JSON::LATEST_SCHEMA,
					'isGlobalStylesUserThemeJSON' => true,
					'settings'                    => isset( $found['settings'] ) ? $found['settings'] : array(),
					'styles'                      => isset( $found['styles'] ) ? $found['styles'] : array(),
				);
				break;
			case 'blocks-set-block-type-styles':
				$block = (string) $a['block'];
				if ( ! WP_Block_Type_Registry::get_instance()->is_registered( $block ) ) {
					return BuildWire_Util::error( 'unknown_block', __( 'No block type with that name.', 'buildwire' ) );
				}
				$map = array(
					'text'       => array( 'color', 'text' ),
					'background' => array( 'color', 'background' ),
					'font_size'  => array( 'typography', 'fontSize' ),
					'radius'     => array( 'border', 'radius' ),
				);
				foreach ( $map as $key => $path ) {
					if ( isset( $a[ $key ] ) && '' !== $clean( $a[ $key ] ) ) {
						_wp_array_set( $data, array_merge( array( 'styles', 'blocks', $block ), $path ), $clean( $a[ $key ] ) );
					}
				}
				break;
		}
		$json = wp_json_encode( $data );
		return BuildWire_Site::change(
			'buildwire/' . $slug,
			$id,
			'Changed global styles (' . str_replace( 'blocks-', '', $slug ) . ')',
			static function () use ( $id, $json ) {
				$done = wp_update_post(
					array(
						'ID'           => $id,
						'post_content' => wp_slash( $json ),
					),
					true
				);
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				WP_Theme_JSON_Resolver::clean_cached_data();
				return array( 'styles_post' => $id );
			}
		);
	}

	/**
	 * Validation tools.
	 */
	private static function validation() {
		$r = 'BuildWire_Reg';

		$r::add(
			'blocks',
			'read',
			'blocks-validate-blocks',
			__( 'Blocks: check page structure', 'buildwire' ),
			'Server-side structure check of a page: unknown block types, blocks BuildWire blocks (raw HTML, shortcodes), blocks placed outside their allowed parent, and loose HTML outside blocks. It cannot run the editor\'s own HTML validation, so open the page in the editor to be sure.',
			array( 'post_id' => $r::post_id() ),
			array( 'post_id' ),
			static function ( $a ) {
				$blocks = BuildWire_Reg::blocks( (int) $a['post_id'] );
				return is_wp_error( $blocks ) ? $blocks : self::structure_problems( $blocks );
			},
			$r::can_read_post()
		);

		$r::add(
			'blocks',
			'write',
			'blocks-fix-invalid-blocks',
			__( 'Blocks: remove broken blocks', 'buildwire' ),
			'Remove unknown and blocked block types and loose HTML found by blocks-validate-blocks. Undo restores them.',
			array( 'post_id' => $r::post_id() ),
			array( 'post_id' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$blocks  = BuildWire_Reg::blocks( $post_id );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$report = self::structure_problems( $blocks );
				$paths  = array();
				foreach ( $report['problems'] as $p ) {
					if ( in_array( $p['type'], array( 'unknown', 'blocked', 'loose_html' ), true ) ) {
						$paths[] = $p['path'];
					}
				}
				if ( ! $paths ) {
					return array(
						'ok'      => true,
						'removed' => 0,
						'note'    => 'Nothing to remove.',
					);
				}
				usort(
					$paths,
					static function ( $x, $y ) {
						return version_compare( $y, $x );
					}
				);
				foreach ( $paths as $path ) {
					$blocks = BuildWire_Blocks::remove_at( $blocks, $path );
					if ( is_wp_error( $blocks ) ) {
						return $blocks;
					}
				}
				return self::save( 'blocks-fix-invalid-blocks', $post_id, $blocks, sprintf( 'Removed %1$d broken block(s) from page %2$d', count( $paths ), $post_id ) );
			},
			$r::can_edit()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-block-stats',
			__( 'Blocks: page statistics', 'buildwire' ),
			'Block counts by type, nesting depth, word count and image count for a page.',
			array( 'post_id' => $r::post_id() ),
			array( 'post_id' ),
			static function ( $a ) {
				$blocks = BuildWire_Reg::blocks( (int) $a['post_id'] );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$types = array();
				$depth = 0;
				foreach ( BuildWire_Blocks::walk( $blocks ) as $item ) {
					$name           = $item[1]['blockName'] ? $item[1]['blockName'] : 'loose-html';
					$types[ $name ] = isset( $types[ $name ] ) ? $types[ $name ] + 1 : 1;
					$depth          = max( $depth, substr_count( $item[0], '.' ) + 1 );
				}
				arsort( $types );
				$text = wp_strip_all_tags( (string) get_post_field( 'post_content', (int) $a['post_id'] ) );
				return array(
					'blocks'    => array_sum( $types ),
					'by_type'   => $types,
					'max_depth' => $depth,
					'words'     => str_word_count( $text ),
					'images'    => isset( $types['core/image'] ) ? $types['core/image'] : 0,
				);
			},
			$r::can_read_post()
		);

		$r::add(
			'blocks',
			'read',
			'blocks-list-block-types-in-use',
			__( 'Blocks: block types in use', 'buildwire' ),
			'Which block types are used across the site\'s pages and posts (latest 300), and how often. Useful before removing a block plugin.',
			array(),
			array(),
			static function () {
				$types = array();
				foreach ( get_posts(
					array(
						'post_type'   => array( 'page', 'post', 'wp_block', 'wp_template', 'wp_template_part' ),
						'numberposts' => 300,
						'post_status' => array( 'publish', 'draft', 'private', 'future' ),
					)
				) as $post ) {
					foreach ( BuildWire_Blocks::walk( parse_blocks( $post->post_content ) ) as $item ) {
						if ( $item[1]['blockName'] ) {
							$types[ $item[1]['blockName'] ] = isset( $types[ $item[1]['blockName'] ] ) ? $types[ $item[1]['blockName'] ] + 1 : 1;
						}
					}
				}
				arsort( $types );
				return array( 'block_types' => $types );
			},
			$r::can_read()
		);
	}

	/**
	 * Structure problems in a block tree.
	 *
	 * @param array $blocks Blocks.
	 * @return array
	 */
	private static function structure_problems( array $blocks ) {
		$registry = WP_Block_Type_Registry::get_instance();
		$blocked  = BuildWire_Blocks::blocked();
		$problems = array();
		$check    = static function ( array $list, $prefix, $parent ) use ( &$check, $registry, $blocked, &$problems ) {
			$i = 0;
			foreach ( $list as $block ) {
				if ( empty( $block['blockName'] ) && '' === trim( (string) $block['innerHTML'] ) ) {
					continue;
				}
				$path = '' === $prefix ? (string) $i : $prefix . '.' . $i;
				++$i;
				$name = $block['blockName'];
				if ( ! $name ) {
					$problems[] = array(
						'path' => $path,
						'type' => 'loose_html',
						'note' => 'HTML outside any block. The editor shows it as a Classic block.',
					);
					continue;
				}
				if ( in_array( $name, $blocked, true ) ) {
					$problems[] = array(
						'path' => $path,
						'type' => 'blocked',
						'note' => $name . ' is not allowed by BuildWire (raw HTML or shortcodes).',
					);
				} elseif ( ! $registry->is_registered( $name ) ) {
					$problems[] = array(
						'path' => $path,
						'type' => 'unknown',
						'note' => $name . ' is not registered. Its plugin may be inactive.',
					);
				} else {
					$type = $registry->get_registered( $name );
					if ( ! empty( $type->parent ) && ! in_array( (string) $parent, (array) $type->parent, true ) ) {
						$problems[] = array(
							'path' => $path,
							'type' => 'wrong_parent',
							'note' => $name . ' must sit inside ' . implode( ' or ', (array) $type->parent ) . '.',
						);
					}
				}
				if ( ! empty( $block['innerBlocks'] ) ) {
					$check( $block['innerBlocks'], $path, $name );
				}
			}
		};
		$check( $blocks, '', '' );
		return array(
			'ok'       => ! $problems,
			'problems' => $problems,
			'note'     => 'Structure only. Open the page in the block editor to confirm there are no "unexpected content" warnings.',
		);
	}
}
