<?php
/**
 * Elementor abilities: element edits, widget helpers, templates, the site kit, theme builder
 * conditions, maintenance mode, CSS cache, revisions and page settings.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor toolset.
 */
final class BuildWire_Ab_Elementor {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'buildwire_register_abilities', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register everything.
	 */
	public static function register() {
		self::elements();
		self::widgets();
		self::templates();
		self::kit();
		self::site();
	}

	/**
	 * Current tree of an Elementor page, or an error for block pages.
	 *
	 * @param int $post_id Post id.
	 * @return array|WP_Error
	 */
	private static function tree( $post_id ) {
		if ( ! BuildWire_Elementor::is_built_with( $post_id ) ) {
			return BuildWire_Util::error( 'not_elementor', __( 'This page is not built with Elementor. Use the Blocks tools.', 'buildwire' ) );
		}
		return BuildWire_Elementor::get_elements( $post_id );
	}

	/**
	 * Give an element and its children new ids.
	 *
	 * @param array $el Element.
	 * @return array
	 */
	public static function reid( array $el ) {
		$el['id'] = BuildWire_Util::hex_id();
		if ( ! empty( $el['elements'] ) ) {
			$el['elements'] = array_map( array( __CLASS__, 'reid' ), $el['elements'] );
		}
		return $el;
	}

	/**
	 * Is an element atomic (editor v4).
	 *
	 * @param array $el Element.
	 * @return bool
	 */
	private static function is_atomic( array $el ) {
		return 0 === strpos( (string) $el['elType'], 'e-' ) || ( isset( $el['widgetType'] ) && 0 === strpos( (string) $el['widgetType'], 'e-' ) );
	}

	/**
	 * Change one element through a callback and save with history.
	 *
	 * @param string   $slug     Ability slug.
	 * @param array    $a        Input with post_id and element_id.
	 * @param callable $callback Receives the element, returns it or a WP_Error.
	 * @param string   $summary  Summary.
	 * @return array|WP_Error
	 */
	private static function edit( $slug, array $a, callable $callback, $summary ) {
		$post_id = (int) $a['post_id'];
		$tree    = self::tree( $post_id );
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}
		$err  = null;
		$done = false;
		$tree = BuildWire_Elementor::map(
			$tree,
			(string) $a['element_id'],
			static function ( $el ) use ( $callback, &$err ) {
				$new = call_user_func( $callback, $el );
				if ( is_wp_error( $new ) ) {
					$err = $new;
					return $el;
				}
				return $new;
			},
			$done
		);
		if ( $err ) {
			return $err;
		}
		if ( ! $done ) {
			return BuildWire_Util::error( 'element_not_found', __( 'No element with that id. Read ids with buildwire/get-page.', 'buildwire' ) );
		}
		return BuildWire_Site::write_elementor( 'buildwire/' . $slug, $post_id, $tree, $summary . ' on page ' . $post_id, array( 'changed' => array( (string) $a['element_id'] ) ) );
	}

	/**
	 * Common element input.
	 *
	 * @return array
	 */
	private static function el_props() {
		return array(
			'post_id'    => BuildWire_Reg::post_id(),
			'element_id' => BuildWire_Reg::str( 'Element id from buildwire/get-page.' ),
		);
	}

	/**
	 * Element edits.
	 */
	private static function elements() {
		$r = 'BuildWire_Reg';
		$e = self::el_props();

		$r::add(
			'elementor',
			'read',
			'elementor-get-element',
			__( 'Elementor: read one element', 'buildwire' ),
			'One element with its full settings and children.',
			$e,
			array( 'post_id', 'element_id' ),
			static function ( $a ) {
				$tree = self::tree( (int) $a['post_id'] );
				if ( is_wp_error( $tree ) ) {
					return $tree;
				}
				$el = BuildWire_Elementor::find( $tree, (string) $a['element_id'] );
				return $el ? array( 'element' => $el ) : BuildWire_Util::error( 'element_not_found', __( 'No element with that id.', 'buildwire' ) );
			},
			$r::can_read_post()
		);

		$r::add(
			'elementor',
			'read',
			'elementor-find-elements',
			__( 'Elementor: find elements', 'buildwire' ),
			'Ids of elements that match a widget or element type and/or contain some text.',
			array(
				'post_id' => $r::post_id(),
				'type'    => $r::str( 'Widget or element type, e.g. heading, button, container, e-heading.' ),
				'text'    => $r::str( 'Text the element shows.' ),
			),
			array( 'post_id' ),
			static function ( $a ) {
				$tree = self::tree( (int) $a['post_id'] );
				if ( is_wp_error( $tree ) ) {
					return $tree;
				}
				$type  = isset( $a['type'] ) ? (string) $a['type'] : '';
				$text  = isset( $a['text'] ) ? (string) $a['text'] : '';
				$found = array();
				$walk  = static function ( array $nodes ) use ( &$walk, &$found, $type, $text ) {
					foreach ( $nodes as $el ) {
						$kind = isset( $el['widgetType'] ) ? $el['widgetType'] : $el['elType'];
						$says = BuildWire_Ab_Elementor::text_in( $el );
						if ( ( '' === $type || $type === $kind ) && ( '' === $text || false !== stripos( $says, $text ) ) ) {
							$found[] = array(
								'id'   => $el['id'],
								'type' => $kind,
								'text' => wp_html_excerpt( $says, 80, '...' ),
							);
						}
						if ( ! empty( $el['elements'] ) ) {
							$walk( $el['elements'] );
						}
					}
				};
				$walk( $tree );
				return array(
					'count'    => count( $found ),
					'elements' => array_slice( $found, 0, 200 ),
				);
			},
			$r::can_read_post()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-duplicate-element',
			__( 'Elementor: duplicate an element', 'buildwire' ),
			'Copy an element (with its children) right after itself, with new ids.',
			$e,
			array( 'post_id', 'element_id' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$tree    = self::tree( $post_id );
				if ( is_wp_error( $tree ) ) {
					return $tree;
				}
				$copy = null;
				$out  = self::after( $tree, (string) $a['element_id'], $copy );
				if ( ! $copy ) {
					return BuildWire_Util::error( 'element_not_found', __( 'No element with that id.', 'buildwire' ) );
				}
				return BuildWire_Site::write_elementor( 'buildwire/elementor-duplicate-element', $post_id, $out, sprintf( 'Duplicated element %1$s on page %2$d', $a['element_id'], $post_id ), array( 'new_id' => $copy ) );
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-wrap-in-container',
			__( 'Elementor: wrap in a container', 'buildwire' ),
			'Put an element inside a new container in the same place, for example to group widgets in a row.',
			array_merge( $e, array( 'direction' => $r::str( 'row or column, default column.', array( 'row', 'column' ) ) ) ),
			array( 'post_id', 'element_id' ),
			static function ( $a ) {
				$direction = isset( $a['direction'] ) && 'row' === $a['direction'] ? 'row' : 'column';
				return self::edit(
					'elementor-wrap-in-container',
					$a,
					static function ( $el ) use ( $direction ) {
						return array(
							'id'       => BuildWire_Util::hex_id(),
							'elType'   => 'container',
							'isInner'  => true,
							'settings' => array(
								'content_width'  => 'full',
								'flex_direction' => $direction,
							),
							'elements' => array( $el ),
						);
					},
					'Wrapped element ' . $a['element_id'] . ' in a container'
				);
			},
			$r::can_edit_elementor()
		);

		$dims = static function ( $v ) {
			$v = (array) $v;
			$n = static function ( $k ) use ( $v ) {
				return isset( $v[ $k ] ) ? (string) (float) $v[ $k ] : '';
			};
			return array(
				'unit'     => isset( $v['unit'] ) && in_array( $v['unit'], array( 'px', 'em', 'rem', '%', 'vw' ), true ) ? $v['unit'] : 'px',
				'top'      => $n( 'top' ),
				'right'    => $n( 'right' ),
				'bottom'   => $n( 'bottom' ),
				'left'     => $n( 'left' ),
				'isLinked' => false,
			);
		};
		$box  = array(
			'type'       => 'object',
			'properties' => array(
				'top'    => array( 'type' => 'number' ),
				'right'  => array( 'type' => 'number' ),
				'bottom' => array( 'type' => 'number' ),
				'left'   => array( 'type' => 'number' ),
				'unit'   => array( 'type' => 'string' ),
			),
		);

		$r::add(
			'elementor',
			'write',
			'elementor-set-spacing',
			__( 'Elementor: set padding and margin', 'buildwire' ),
			'Set padding and/or margin on a classic widget or container, for desktop, tablet or mobile. For atomic (v4) elements use elementor-update-element with style.',
			array_merge(
				$e,
				array(
					'padding' => $box,
					'margin'  => $box,
					'device'  => $r::str( 'desktop, tablet or mobile. Default desktop.', array( 'desktop', 'tablet', 'mobile' ) ),
				)
			),
			array( 'post_id', 'element_id' ),
			static function ( $a ) use ( $dims ) {
				$suffix = isset( $a['device'] ) && 'desktop' !== $a['device'] ? '_' . $a['device'] : '';
				return self::edit(
					'elementor-set-spacing',
					$a,
					static function ( $el ) use ( $a, $dims, $suffix ) {
						if ( self::is_atomic( $el ) ) {
							return BuildWire_Util::error( 'atomic_element', __( 'This is an atomic element. Use elementor-update-element with style padding and margin.', 'buildwire' ) );
						}
						$prefix = 'widget' === $el['elType'] ? '_' : '';
						foreach ( array( 'padding', 'margin' ) as $key ) {
							if ( isset( $a[ $key ] ) ) {
								$el['settings'][ $prefix . $key . $suffix ] = $dims( $a[ $key ] );
							}
						}
						return $el;
					},
					'Set spacing on element ' . $a['element_id']
				);
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-set-responsive',
			__( 'Elementor: set tablet or mobile values', 'buildwire' ),
			'Set responsive values of a classic element\'s controls for tablet or mobile, e.g. {"typography_font_size": {"unit":"px","size":28}} on mobile.',
			array_merge(
				$e,
				array(
					'device'   => $r::str( 'tablet or mobile.', array( 'tablet', 'mobile' ) ),
					'settings' => $r::map( 'Control values keyed by the desktop control name.' ),
				)
			),
			array( 'post_id', 'element_id', 'device', 'settings' ),
			static function ( $a ) {
				$bad = BuildWire_Util::css_like( (array) $a['settings'] );
				if ( '' !== $bad ) {
					return BuildWire_Util::error( 'css_like_setting', sprintf( 'Setting "%s" looks like CSS or script.', $bad ) );
				}
				return self::edit(
					'elementor-set-responsive',
					$a,
					static function ( $el ) use ( $a ) {
						if ( self::is_atomic( $el ) ) {
							return BuildWire_Util::error( 'atomic_element', __( 'This is an atomic element. Use elementor-update-element with style_mobile.', 'buildwire' ) );
						}
						foreach ( (array) $a['settings'] as $key => $value ) {
							$el['settings'][ sanitize_key( $key ) . '_' . $a['device'] ] = $value;
						}
						return $el;
					},
					'Set ' . $a['device'] . ' values on element ' . $a['element_id']
				);
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-set-visibility',
			__( 'Elementor: show or hide on devices', 'buildwire' ),
			'Hide an element on desktop, tablet and/or mobile (pass true to hide, false to show).',
			array_merge(
				$e,
				array(
					'desktop' => $r::bool( 'Hide on desktop.' ),
					'tablet'  => $r::bool( 'Hide on tablet.' ),
					'mobile'  => $r::bool( 'Hide on mobile.' ),
				)
			),
			array( 'post_id', 'element_id' ),
			static function ( $a ) {
				return self::edit(
					'elementor-set-visibility',
					$a,
					static function ( $el ) use ( $a ) {
						foreach ( array( 'desktop', 'tablet', 'mobile' ) as $device ) {
							if ( isset( $a[ $device ] ) ) {
								$el['settings'][ 'hide_' . $device ] = $a[ $device ] ? 'hidden-' . $device : '';
							}
						}
						return $el;
					},
					'Changed device visibility of element ' . $a['element_id']
				);
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-copy-element-style',
			__( 'Elementor: copy style to another element', 'buildwire' ),
			'Copy the style controls (typography, colours, spacing, borders, backgrounds) from one classic element to another of the same type, so they match.',
			array(
				'post_id'   => $r::post_id(),
				'from_id'   => $r::str( 'Element to copy from.' ),
				'element_id' => $r::str( 'Element to copy to.' ),
			),
			array( 'post_id', 'from_id', 'element_id' ),
			static function ( $a ) {
				$tree = self::tree( (int) $a['post_id'] );
				$from = is_wp_error( $tree ) ? null : BuildWire_Elementor::find( $tree, (string) $a['from_id'] );
				if ( ! $from ) {
					return is_wp_error( $tree ) ? $tree : BuildWire_Util::error( 'element_not_found', __( 'No element with from_id.', 'buildwire' ) );
				}
				$style = array();
				foreach ( (array) $from['settings'] as $key => $value ) {
					if ( preg_match( '/(typography|color|_padding|_margin|^padding|^margin|border|background|_box_shadow|align|width|height|gap|size)/', $key ) ) {
						$style[ $key ] = $value;
					}
				}
				return self::edit(
					'elementor-copy-element-style',
					$a,
					static function ( $el ) use ( $from, $style ) {
						$kind  = isset( $el['widgetType'] ) ? $el['widgetType'] : $el['elType'];
						$other = isset( $from['widgetType'] ) ? $from['widgetType'] : $from['elType'];
						if ( $kind !== $other ) {
							return BuildWire_Util::error( 'type_mismatch', __( 'Both elements must be the same widget type.', 'buildwire' ) );
						}
						if ( self::is_atomic( $el ) ) {
							$el['styles']   = isset( $from['styles'] ) ? $from['styles'] : array();
							$el['settings'] = BuildWire_Util::deep_merge( (array) $el['settings'], array( 'classes' => isset( $from['settings']['classes'] ) ? $from['settings']['classes'] : array() ) );
							return $el;
						}
						$el['settings'] = BuildWire_Util::deep_merge( (array) $el['settings'], $style );
						return $el;
					},
					'Copied style from ' . $a['from_id'] . ' to ' . $a['element_id']
				);
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-reorder-children',
			__( 'Elementor: reorder children', 'buildwire' ),
			'Put a container\'s children in a new order. Pass every child id once. Use an empty element_id for the page\'s top-level containers.',
			array(
				'post_id'    => $r::post_id(),
				'element_id' => $r::str( 'Parent container id, empty for the top level.' ),
				'order'      => $r::strings( 'Child ids in the new order.' ),
			),
			array( 'post_id', 'order' ),
			static function ( $a ) {
				$order   = array_map( 'strval', (array) $a['order'] );
				$sorter  = static function ( array $children ) use ( $order ) {
					$ids = wp_list_pluck( $children, 'id' );
					if ( count( $ids ) !== count( $order ) || array_diff( $ids, $order ) ) {
						return BuildWire_Util::error( 'bad_order', __( 'order must list every child id exactly once.', 'buildwire' ) );
					}
					$by = array();
					foreach ( $children as $c ) {
						$by[ $c['id'] ] = $c;
					}
					$out = array();
					foreach ( $order as $id ) {
						$out[] = $by[ $id ];
					}
					return $out;
				};
				$post_id = (int) $a['post_id'];
				if ( empty( $a['element_id'] ) ) {
					$tree = self::tree( $post_id );
					$tree = is_wp_error( $tree ) ? $tree : $sorter( $tree );
					return is_wp_error( $tree ) ? $tree : BuildWire_Site::write_elementor( 'buildwire/elementor-reorder-children', $post_id, $tree, 'Reordered top-level containers on page ' . $post_id );
				}
				return self::edit(
					'elementor-reorder-children',
					$a,
					static function ( $el ) use ( $sorter ) {
						$kids = $sorter( isset( $el['elements'] ) ? (array) $el['elements'] : array() );
						if ( is_wp_error( $kids ) ) {
							return $kids;
						}
						$el['elements'] = $kids;
						return $el;
					},
					'Reordered children of ' . $a['element_id']
				);
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-set-text',
			__( 'Elementor: change an element\'s text', 'buildwire' ),
			'Replace the main text of a heading, text, button, icon box, testimonial or similar element, classic or atomic.',
			array_merge( $e, array( 'text' => $r::str( 'New text. Inline <strong>, <em> and <a> are kept where the element allows them.' ) ) ),
			array( 'post_id', 'element_id', 'text' ),
			static function ( $a ) {
				$text = BuildWire_Util::inline( (string) $a['text'] );
				return self::edit(
					'elementor-set-text',
					$a,
					static function ( $el ) use ( $text ) {
						foreach ( array( 'title', 'editor', 'text', 'paragraph', 'title_text', 'testimonial_content', 'alert_title', 'anchor' ) as $key ) {
							if ( ! isset( $el['settings'][ $key ] ) ) {
								continue;
							}
							$cur = $el['settings'][ $key ];
							if ( is_array( $cur ) && isset( $cur['$$type'] ) ) {
								$el['settings'][ $key ] = BuildWire_Emitter_Atomic::text_value( isset( $el['widgetType'] ) ? $el['widgetType'] : $el['elType'], $key, $text );
							} else {
								$el['settings'][ $key ] = 'editor' === $key ? wpautop( $text ) : $text;
							}
							return $el;
						}
						return BuildWire_Util::error( 'no_text', __( 'This element has no main text to change. Use elementor-update-element.', 'buildwire' ) );
					},
					'Changed text of ' . $a['element_id']
				);
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-set-link',
			__( 'Elementor: change an element\'s link', 'buildwire' ),
			'Set the link of a button, heading, image, icon or box element, classic or atomic.',
			array_merge(
				$e,
				array(
					'url'     => $r::str( 'Link URL.' ),
					'new_tab' => $r::bool( 'Open in a new tab.' ),
				)
			),
			array( 'post_id', 'element_id', 'url' ),
			static function ( $a ) {
				$url = esc_url_raw( (string) $a['url'] );
				if ( '' === $url ) {
					return BuildWire_Util::error( 'bad_url', __( 'That link is not a valid URL.', 'buildwire' ) );
				}
				$tab = ! empty( $a['new_tab'] );
				return self::edit(
					'elementor-set-link',
					$a,
					static function ( $el ) use ( $url, $tab ) {
						if ( self::is_atomic( $el ) ) {
							$link = BuildWire_Emitter_Atomic::link( $url );
							$link['value']['isTargetBlank']['value'] = $tab;
							$el['settings']['link'] = $link;
							return $el;
						}
						if ( isset( $el['widgetType'] ) && 'image' === $el['widgetType'] ) {
							$el['settings']['link_to'] = 'custom';
						}
						$el['settings']['link'] = array(
							'url'         => $url,
							'is_external' => $tab ? 'on' : '',
							'nofollow'    => '',
						);
						return $el;
					},
					'Changed link of ' . $a['element_id']
				);
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-set-image',
			__( 'Elementor: swap an image', 'buildwire' ),
			'Replace the image in an image widget (classic or atomic) with a media library image.',
			array_merge( $e, array( 'image_id' => $r::int( 'Attachment id from buildwire/list-media.' ) ) ),
			array( 'post_id', 'element_id', 'image_id' ),
			static function ( $a ) {
				$id = (int) $a['image_id'];
				if ( ! wp_attachment_is_image( $id ) ) {
					return BuildWire_Util::error( 'not_image', __( 'That attachment is not an image.', 'buildwire' ) );
				}
				return self::edit(
					'elementor-set-image',
					$a,
					static function ( $el ) use ( $id ) {
						$kind = isset( $el['widgetType'] ) ? $el['widgetType'] : $el['elType'];
						if ( 'e-image' === $kind ) {
							$el['settings']['image']['value']['src'] = array(
								'$$type' => 'image-src',
								'value'  => array(
									'id' => array(
										'$$type' => 'image-attachment-id',
										'value'  => $id,
									),
								),
							);
							return $el;
						}
						foreach ( array( 'image', 'testimonial_image' ) as $key ) {
							if ( array_key_exists( $key, (array) $el['settings'] ) || in_array( $kind, array( 'image', 'image-box' ), true ) ) {
								$el['settings'][ $key ] = array(
									'id'  => $id,
									'url' => (string) wp_get_attachment_url( $id ),
								);
								return $el;
							}
						}
						return BuildWire_Util::error( 'no_image', __( 'This element has no image to swap.', 'buildwire' ) );
					},
					'Swapped image in ' . $a['element_id']
				);
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-find-replace',
			__( 'Elementor: find and replace on a page', 'buildwire' ),
			'Replace text in every element\'s text settings on an Elementor page. A dry run unless apply is true.',
			array(
				'post_id' => $r::post_id(),
				'find'    => $r::str( 'Text to find (case sensitive).' ),
				'replace' => $r::str( 'Replacement.' ),
				'apply'   => $r::bool( 'Write the change. Default false.' ),
			),
			array( 'post_id', 'find', 'replace' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$tree    = self::tree( $post_id );
				if ( is_wp_error( $tree ) || '' === (string) $a['find'] ) {
					return is_wp_error( $tree ) ? $tree : BuildWire_Util::error( 'empty_find', __( 'find cannot be empty.', 'buildwire' ) );
				}
				$count = 0;
				$ids   = array();
				$swap  = static function ( $value, $key ) use ( &$swap, &$count, $a ) {
					if ( is_array( $value ) ) {
						foreach ( $value as $k => $v ) {
							$value[ $k ] = $swap( $v, (string) $k );
						}
						return $value;
					}
					if ( is_string( $value ) && in_array( $key, array( 'title', 'editor', 'text', 'paragraph', 'title_text', 'description_text', 'testimonial_content', 'value', 'content', 'tab_title', 'tab_content', 'alert_title', 'alert_description' ), true ) ) {
						$n = substr_count( $value, (string) $a['find'] );
						if ( $n ) {
							$count += $n;
							return str_replace( (string) $a['find'], BuildWire_Util::inline( (string) $a['replace'] ), $value );
						}
					}
					return $value;
				};
				$walk  = static function ( array $nodes ) use ( &$walk, $swap, &$count, &$ids ) {
					foreach ( $nodes as $i => $el ) {
						$before                  = $count;
						$nodes[ $i ]['settings'] = $swap( isset( $el['settings'] ) ? $el['settings'] : array(), '' );
						if ( $count > $before ) {
							$ids[] = $el['id'];
						}
						if ( ! empty( $el['elements'] ) ) {
							$nodes[ $i ]['elements'] = $walk( $el['elements'] );
						}
					}
					return $nodes;
				};
				$tree  = $walk( $tree );
				if ( empty( $a['apply'] ) || ! $count ) {
					return array(
						'dry_run'  => true,
						'matches'  => $count,
						'elements' => $ids,
						'next'     => $count ? 'Call again with apply: true to write it.' : 'No matches.',
					);
				}
				return BuildWire_Site::write_elementor( 'buildwire/elementor-find-replace', $post_id, $tree, sprintf( 'Replaced %1$d match(es) on page %2$d', $count, $post_id ) );
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'read',
			'elementor-page-outline',
			__( 'Elementor: page outline', 'buildwire' ),
			'Headings in order with levels and ids, plus counts of each widget type on an Elementor page.',
			array( 'post_id' => $r::post_id() ),
			array( 'post_id' ),
			static function ( $a ) {
				$tree = self::tree( (int) $a['post_id'] );
				if ( is_wp_error( $tree ) ) {
					return $tree;
				}
				$headings = array();
				$types    = array();
				$walk     = static function ( array $nodes ) use ( &$walk, &$headings, &$types ) {
					foreach ( $nodes as $el ) {
						$kind           = isset( $el['widgetType'] ) ? $el['widgetType'] : $el['elType'];
						$types[ $kind ] = isset( $types[ $kind ] ) ? $types[ $kind ] + 1 : 1;
						if ( in_array( $kind, array( 'heading', 'e-heading' ), true ) ) {
							$tag = 'h2';
							if ( isset( $el['settings']['header_size'] ) ) {
								$tag = (string) $el['settings']['header_size'];
							} elseif ( isset( $el['settings']['tag']['value'] ) ) {
								$tag = (string) $el['settings']['tag']['value'];
							}
							$headings[] = array(
								'id'   => $el['id'],
								'tag'  => $tag,
								'text' => wp_html_excerpt( BuildWire_Ab_Elementor::text_in( $el ), 90, '...' ),
							);
						}
						if ( ! empty( $el['elements'] ) ) {
							$walk( $el['elements'] );
						}
					}
				};
				$walk( $tree );
				arsort( $types );
				return array(
					'headings' => $headings,
					'types'    => $types,
				);
			},
			$r::can_read_post()
		);
	}

	/**
	 * Plain text an element shows.
	 *
	 * @param array $el Element.
	 * @return string
	 */
	public static function text_in( array $el ) {
		$s = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
		foreach ( array( 'title', 'editor', 'text', 'paragraph', 'title_text', 'testimonial_content', 'alert_title' ) as $key ) {
			if ( isset( $s[ $key ] ) ) {
				$v = is_array( $s[ $key ] ) ? BuildWire_Emitter_Atomic::text_of( $s[ $key ] ) : $s[ $key ];
				if ( is_string( $v ) && '' !== $v ) {
					return trim( wp_strip_all_tags( $v ) );
				}
			}
		}
		return '';
	}

	/**
	 * Insert a copy of an element right after it.
	 *
	 * @param array       $nodes Nodes.
	 * @param string      $id    Element id.
	 * @param string|null $copy  New id, by reference.
	 * @return array
	 */
	private static function after( array $nodes, $id, &$copy ) {
		$out = array();
		foreach ( $nodes as $el ) {
			if ( ! empty( $el['elements'] ) && null === $copy ) {
				$el['elements'] = self::after( $el['elements'], $id, $copy );
			}
			$out[] = $el;
			if ( null === $copy && isset( $el['id'] ) && $el['id'] === $id ) {
				$dup   = self::reid( $el );
				$copy  = $dup['id'];
				$out[] = $dup;
			}
		}
		return $out;
	}

	/**
	 * Widget helpers.
	 */
	private static function widgets() {
		$r     = 'BuildWire_Reg';
		$items = static function ( $desc, array $props ) {
			return array(
				'type'        => 'array',
				'description' => $desc,
				'items'       => array(
					'type'       => 'object',
					'properties' => $props,
				),
			);
		};
		$s     = array( 'type' => 'string' );
		$t     = static function ( $v ) {
			return BuildWire_Util::inline( (string) $v );
		};
		$img   = static function ( $id ) {
			$id = (int) $id;
			return wp_attachment_is_image( $id ) ? array(
				'id'  => $id,
				'url' => (string) wp_get_attachment_url( $id ),
			) : null;
		};
		$icon  = static function ( $v, $fallback ) {
			$v = (string) $v;
			return array(
				'value'   => preg_match( '/^fa[srb]? fa-[a-z0-9-]+$/', $v ) ? $v : $fallback,
				'library' => 0 === strpos( $v, 'fab ' ) ? 'fa-brands' : ( 0 === strpos( $v, 'far ' ) ? 'fa-regular' : 'fa-solid' ),
			);
		};
		$link  = static function ( $url ) {
			return array(
				'url'         => esc_url_raw( (string) $url ),
				'is_external' => '',
				'nofollow'    => '',
			);
		};
		$defs  = array(
			'heading'        => array( 'heading', __( 'Elementor: add a heading', 'buildwire' ), 'Add a heading widget.', array( 'text' => $s, 'tag' => array( 'type' => 'string', 'enum' => array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) ) ), array( 'text' ), static function ( $a ) use ( $t ) {
				return array( 'title' => $t( $a['text'] ), 'header_size' => isset( $a['tag'] ) ? $a['tag'] : 'h2' );
			} ),
			'text'           => array( 'text-editor', __( 'Elementor: add text', 'buildwire' ), 'Add a text editor widget with paragraphs.', array( 'text' => $s ), array( 'text' ), static function ( $a ) use ( $t ) {
				return array( 'editor' => wpautop( $t( $a['text'] ) ) );
			} ),
			'image'          => array( 'image', __( 'Elementor: add an image', 'buildwire' ), 'Add an image widget from the media library.', array( 'image_id' => array( 'type' => 'integer' ), 'caption' => $s ), array( 'image_id' ), static function ( $a ) use ( $img, $t ) {
				$i = $img( $a['image_id'] );
				return $i ? array_filter( array( 'image' => $i, 'image_size' => 'large', 'caption_source' => empty( $a['caption'] ) ? 'none' : 'custom', 'caption' => empty( $a['caption'] ) ? '' : $t( $a['caption'] ) ) ) : BuildWire_Util::error( 'not_image', __( 'image_id is not an image.', 'buildwire' ) );
			} ),
			'button'         => array( 'button', __( 'Elementor: add a button', 'buildwire' ), 'Add a button widget.', array( 'text' => $s, 'url' => $s ), array( 'text', 'url' ), static function ( $a ) use ( $t, $link ) {
				return array( 'text' => $t( $a['text'] ), 'link' => $link( $a['url'] ) );
			} ),
			'icon'           => array( 'icon', __( 'Elementor: add an icon', 'buildwire' ), 'Add an icon widget. Icon is a Font Awesome class such as "fas fa-star".', array( 'icon' => $s ), array(), static function ( $a ) use ( $icon ) {
				return array( 'selected_icon' => $icon( isset( $a['icon'] ) ? $a['icon'] : '', 'fas fa-star' ) );
			} ),
			'icon-box'       => array( 'icon-box', __( 'Elementor: add an icon box', 'buildwire' ), 'Add an icon box: icon, title and description.', array( 'title' => $s, 'text' => $s, 'icon' => $s ), array( 'title' ), static function ( $a ) use ( $t, $icon ) {
				return array( 'title_text' => $t( $a['title'] ), 'description_text' => $t( isset( $a['text'] ) ? $a['text'] : '' ), 'selected_icon' => $icon( isset( $a['icon'] ) ? $a['icon'] : '', 'fas fa-check' ) );
			} ),
			'image-box'      => array( 'image-box', __( 'Elementor: add an image box', 'buildwire' ), 'Add an image box: image, title and description.', array( 'image_id' => array( 'type' => 'integer' ), 'title' => $s, 'text' => $s ), array( 'image_id', 'title' ), static function ( $a ) use ( $img, $t ) {
				$i = $img( $a['image_id'] );
				return $i ? array( 'image' => $i, 'title_text' => $t( $a['title'] ), 'description_text' => $t( isset( $a['text'] ) ? $a['text'] : '' ) ) : BuildWire_Util::error( 'not_image', __( 'image_id is not an image.', 'buildwire' ) );
			} ),
			'icon-list'      => array( 'icon-list', __( 'Elementor: add an icon list', 'buildwire' ), 'Add a list with an icon beside each item.', array( 'items' => array( 'type' => 'array', 'items' => $s ), 'icon' => $s ), array( 'items' ), static function ( $a ) use ( $t, $icon ) {
				$list = array();
				foreach ( (array) $a['items'] as $item ) {
					$list[] = array( '_id' => BuildWire_Util::hex_id(), 'text' => $t( $item ), 'selected_icon' => $icon( isset( $a['icon'] ) ? $a['icon'] : '', 'fas fa-check' ) );
				}
				return array( 'icon_list' => $list );
			} ),
			'video'          => array( 'video', __( 'Elementor: add a video', 'buildwire' ), 'Add a YouTube or Vimeo video.', array( 'url' => $s ), array( 'url' ), static function ( $a ) {
				$url = esc_url_raw( (string) $a['url'] );
				return false !== strpos( $url, 'vimeo.com' ) ? array( 'video_type' => 'vimeo', 'vimeo_url' => $url ) : array( 'video_type' => 'youtube', 'youtube_url' => $url );
			} ),
			'divider'        => array( 'divider', __( 'Elementor: add a divider', 'buildwire' ), 'Add a horizontal divider line.', array(), array(), static function () {
				return array( 'style' => 'solid' );
			} ),
			'spacer'         => array( 'spacer', __( 'Elementor: add a spacer', 'buildwire' ), 'Add vertical space.', array( 'height' => array( 'type' => 'integer' ) ), array(), static function ( $a ) {
				return array( 'space' => array( 'unit' => 'px', 'size' => max( 4, min( 400, isset( $a['height'] ) ? (int) $a['height'] : 40 ) ) ) );
			} ),
			'google-map'     => array( 'google_maps', __( 'Elementor: add a map', 'buildwire' ), 'Add a Google map for an address (Elementor\'s own map widget; visitors load the map from Google).', array( 'address' => $s, 'zoom' => array( 'type' => 'integer' ) ), array( 'address' ), static function ( $a ) {
				return array( 'address' => sanitize_text_field( (string) $a['address'] ), 'zoom' => array( 'unit' => 'px', 'size' => max( 1, min( 20, isset( $a['zoom'] ) ? (int) $a['zoom'] : 14 ) ) ) );
			} ),
			'counter'        => array( 'counter', __( 'Elementor: add a counter', 'buildwire' ), 'Add an animated number counter. Use only real numbers the user gave.', array( 'number' => array( 'type' => 'integer' ), 'title' => $s, 'suffix' => $s ), array( 'number', 'title' ), static function ( $a ) use ( $t ) {
				return array( 'starting_number' => 0, 'ending_number' => (int) $a['number'], 'title' => $t( $a['title'] ), 'suffix' => sanitize_text_field( isset( $a['suffix'] ) ? (string) $a['suffix'] : '' ) );
			} ),
			'progress'       => array( 'progress', __( 'Elementor: add a progress bar', 'buildwire' ), 'Add a progress bar with a title and a percent.', array( 'title' => $s, 'percent' => array( 'type' => 'integer' ) ), array( 'title', 'percent' ), static function ( $a ) use ( $t ) {
				return array( 'title' => $t( $a['title'] ), 'percent' => array( 'unit' => '%', 'size' => max( 0, min( 100, (int) $a['percent'] ) ) ) );
			} ),
			'testimonial'    => array( 'testimonial', __( 'Elementor: add a testimonial', 'buildwire' ), 'Add a testimonial. Use only real quotes the user gave.', array( 'quote' => $s, 'name' => $s, 'job' => $s ), array( 'quote', 'name' ), static function ( $a ) use ( $t ) {
				return array( 'testimonial_content' => $t( $a['quote'] ), 'testimonial_name' => sanitize_text_field( (string) $a['name'] ), 'testimonial_job' => sanitize_text_field( isset( $a['job'] ) ? (string) $a['job'] : '' ) );
			} ),
			'tabs'           => array( 'tabs', __( 'Elementor: add tabs', 'buildwire' ), 'Add tabs, each with a title and content.', array( 'tabs' => $items( 'Tabs.', array( 'title' => $s, 'content' => $s ) ) ), array( 'tabs' ), static function ( $a ) {
				return array( 'tabs' => BuildWire_Ab_Elementor::tab_items( $a['tabs'] ) );
			} ),
			'accordion'      => array( 'accordion', __( 'Elementor: add an accordion', 'buildwire' ), 'Add an accordion (one item open at a time), good for FAQs.', array( 'tabs' => $items( 'Items.', array( 'title' => $s, 'content' => $s ) ) ), array( 'tabs' ), static function ( $a ) {
				return array( 'tabs' => BuildWire_Ab_Elementor::tab_items( $a['tabs'] ) );
			} ),
			'toggle'         => array( 'toggle', __( 'Elementor: add toggles', 'buildwire' ), 'Add toggles (each opens on its own).', array( 'tabs' => $items( 'Items.', array( 'title' => $s, 'content' => $s ) ) ), array( 'tabs' ), static function ( $a ) {
				return array( 'tabs' => BuildWire_Ab_Elementor::tab_items( $a['tabs'] ) );
			} ),
			'social-icons'   => array( 'social-icons', __( 'Elementor: add social icons', 'buildwire' ), 'Add social media icons. Network is facebook, instagram, x-twitter, youtube, linkedin, whatsapp, tiktok or pinterest.', array( 'links' => $items( 'Links.', array( 'network' => $s, 'url' => $s ) ) ), array( 'links' ), static function ( $a ) use ( $link ) {
				$list = array();
				foreach ( (array) $a['links'] as $l ) {
					$l      = (array) $l;
					$net    = sanitize_key( isset( $l['network'] ) ? (string) $l['network'] : '' );
					$list[] = array( '_id' => BuildWire_Util::hex_id(), 'social_icon' => array( 'value' => 'fab fa-' . $net, 'library' => 'fa-brands' ), 'link' => $link( isset( $l['url'] ) ? $l['url'] : '' ) );
				}
				return array( 'social_icon_list' => $list );
			} ),
			'alert'          => array( 'alert', __( 'Elementor: add an alert', 'buildwire' ), 'Add a coloured notice box.', array( 'title' => $s, 'text' => $s, 'type' => array( 'type' => 'string', 'enum' => array( 'info', 'success', 'warning', 'danger' ) ) ), array( 'title' ), static function ( $a ) use ( $t ) {
				return array( 'alert_title' => $t( $a['title'] ), 'alert_description' => $t( isset( $a['text'] ) ? $a['text'] : '' ), 'alert_type' => isset( $a['type'] ) ? $a['type'] : 'info' );
			} ),
			'star-rating'    => array( 'star-rating', __( 'Elementor: add a star rating', 'buildwire' ), 'Add a star rating. Use only real ratings.', array( 'rating' => array( 'type' => 'number' ), 'title' => $s ), array( 'rating' ), static function ( $a ) use ( $t ) {
				return array( 'rating' => max( 0, min( 5, (float) $a['rating'] ) ), 'title' => $t( isset( $a['title'] ) ? $a['title'] : '' ) );
			} ),
			'image-carousel' => array( 'image-carousel', __( 'Elementor: add an image carousel', 'buildwire' ), 'Add a sliding carousel of media library images.', array( 'image_ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ) ), array( 'image_ids' ), static function ( $a ) use ( $img ) {
				$list = array_values( array_filter( array_map( $img, (array) $a['image_ids'] ) ) );
				return $list ? array( 'carousel' => $list ) : BuildWire_Util::error( 'not_image', __( 'Pass image ids from buildwire/list-media.', 'buildwire' ) );
			} ),
			'gallery'        => array( 'image-gallery', __( 'Elementor: add a gallery', 'buildwire' ), 'Add a grid gallery of media library images.', array( 'image_ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ), 'columns' => array( 'type' => 'integer' ) ), array( 'image_ids' ), static function ( $a ) use ( $img ) {
				$list = array_values( array_filter( array_map( $img, (array) $a['image_ids'] ) ) );
				return $list ? array( 'wp_gallery' => $list, 'gallery_columns' => max( 1, min( 6, isset( $a['columns'] ) ? (int) $a['columns'] : 3 ) ) ) : BuildWire_Util::error( 'not_image', __( 'Pass image ids from buildwire/list-media.', 'buildwire' ) );
			} ),
			'menu-anchor'    => array( 'menu-anchor', __( 'Elementor: add a menu anchor', 'buildwire' ), 'Add an invisible anchor so menus and buttons can jump to this spot with #anchor.', array( 'anchor' => $s ), array( 'anchor' ), static function ( $a ) {
				return array( 'anchor' => sanitize_title( (string) $a['anchor'] ) );
			} ),
		);
		foreach ( $defs as $slug => $def ) {
			$widget = $def[0];
			$build  = $def[5];
			$r::add(
				'elementor',
				'write',
				'elementor-add-' . $slug,
				$def[1],
				$def[2] . ' Goes into parent_id at position, or into a new top-level container at the end of the page.',
				array_merge( $r::el_placement(), $def[3] ),
				array_merge( array( 'post_id' ), $def[4] ),
				static function ( $a ) use ( $widget, $build, $slug ) {
					if ( ! BuildWire_Elementor::widget_exists( $widget ) ) {
						/* translators: %s: widget. */
						return BuildWire_Util::error( 'no_widget', sprintf( __( 'The Elementor widget %s is not available on this site.', 'buildwire' ), $widget ) );
					}
					$settings = call_user_func( $build, $a );
					if ( is_wp_error( $settings ) ) {
						return $settings;
					}
					$el = array(
						'id'         => BuildWire_Util::hex_id(),
						'elType'     => 'widget',
						'widgetType' => $widget,
						'isInner'    => false,
						'settings'   => $settings,
						'elements'   => array(),
					);
					return self::place( 'elementor-add-' . $slug, $a, $el, $widget );
				},
				$r::can_edit_elementor()
			);
		}

		$r::add(
			'elementor',
			'write',
			'elementor-add-container',
			__( 'Elementor: add a container', 'buildwire' ),
			'Add an empty flexbox container (row or column) to fill with widgets.',
			array_merge(
				$r::el_placement(),
				array(
					'direction' => $r::str( 'row or column.', array( 'row', 'column' ) ),
					'boxed'     => $r::bool( 'Boxed to the content width. Default true for top-level containers.' ),
				)
			),
			array( 'post_id' ),
			static function ( $a ) {
				$inner = ! empty( $a['parent_id'] );
				$el    = array(
					'id'       => BuildWire_Util::hex_id(),
					'elType'   => 'container',
					'isInner'  => $inner,
					'settings' => array(
						'content_width'  => isset( $a['boxed'] ) ? ( $a['boxed'] ? 'boxed' : 'full' ) : ( $inner ? 'full' : 'boxed' ),
						'flex_direction' => isset( $a['direction'] ) && 'row' === $a['direction'] ? 'row' : 'column',
					),
					'elements' => array(),
				);
				$post_id = (int) $a['post_id'];
				$tree    = self::tree( $post_id );
				if ( is_wp_error( $tree ) ) {
					return $tree;
				}
				$done = false;
				$tree = BuildWire_Elementor::insert( $tree, $inner ? (string) $a['parent_id'] : '', BuildWire_Reg::pos( $a ), array( $el ), $done );
				if ( ! $done ) {
					return BuildWire_Util::error( 'element_not_found', __( 'No parent element with that id.', 'buildwire' ) );
				}
				return BuildWire_Site::write_elementor( 'buildwire/elementor-add-container', $post_id, $tree, 'Added a container on page ' . $post_id, array( 'new_id' => $el['id'] ) );
			},
			$r::can_edit_elementor()
		);
	}

	/**
	 * Tab items for tabs, accordion and toggle.
	 *
	 * @param mixed $list Items.
	 * @return array
	 */
	public static function tab_items( $list ) {
		$out = array();
		foreach ( (array) $list as $item ) {
			$item  = (array) $item;
			$out[] = array(
				'_id'         => BuildWire_Util::hex_id(),
				'tab_title'   => BuildWire_Util::inline( isset( $item['title'] ) ? (string) $item['title'] : '' ),
				'tab_content' => wpautop( BuildWire_Util::inline( isset( $item['content'] ) ? (string) $item['content'] : '' ) ),
			);
		}
		return $out;
	}

	/**
	 * Place a new widget in a parent, or in a new top-level container.
	 *
	 * @param string $slug   Ability slug.
	 * @param array  $a      Input.
	 * @param array  $el     Widget.
	 * @param string $widget Widget name.
	 * @return array|WP_Error
	 */
	private static function place( $slug, array $a, array $el, $widget ) {
		$post_id = (int) $a['post_id'];
		$tree    = self::tree( $post_id );
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}
		$parent = isset( $a['parent_id'] ) ? (string) $a['parent_id'] : '';
		if ( '' === $parent ) {
			$el = array(
				'id'       => BuildWire_Util::hex_id(),
				'elType'   => 'container',
				'isInner'  => false,
				'settings' => array(
					'content_width'  => 'boxed',
					'flex_direction' => 'column',
				),
				'elements' => array( $el ),
			);
		}
		$done = false;
		$tree = BuildWire_Elementor::insert( $tree, $parent, BuildWire_Reg::pos( $a ), array( $el ), $done );
		if ( ! $done ) {
			return BuildWire_Util::error( 'element_not_found', __( 'No parent element with that id.', 'buildwire' ) );
		}
		/* translators: 1: widget, 2: page id. */
		return BuildWire_Site::write_elementor( 'buildwire/' . $slug, $post_id, $tree, sprintf( 'Added a %1$s widget on page %2$d', $widget, $post_id ), array( 'new_id' => '' === $parent ? $el['elements'][0]['id'] : $el['id'] ) );
	}

	/**
	 * Elementor templates.
	 */
	private static function templates() {
		$r    = 'BuildWire_Reg';
		$type = array( 'page', 'section', 'container', 'header', 'footer', 'single-post', 'single-page', 'archive', 'loop-item', 'popup' );

		$r::add(
			'elementor',
			'read',
			'elementor-list-templates',
			__( 'Elementor: list templates', 'buildwire' ),
			'Saved Elementor templates (pages, sections, containers and, with Elementor Pro, headers, footers and popups).',
			array( 'type' => $r::str( 'Template type to filter by.' ) ),
			array(),
			static function ( $a ) {
				$args = array(
					'post_type'   => 'elementor_library',
					'numberposts' => 200,
					'post_status' => array( 'publish', 'draft', 'private' ),
				);
				if ( ! empty( $a['type'] ) ) {
					$args['meta_key']   = '_elementor_template_type'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small admin list.
					$args['meta_value'] = (string) $a['type']; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- small admin list.
				}
				$out = array();
				foreach ( get_posts( $args ) as $post ) {
					$kind = (string) get_post_meta( $post->ID, '_elementor_template_type', true );
					if ( 'kit' === $kind ) {
						continue;
					}
					$out[] = array(
						'id'    => $post->ID,
						'title' => $post->post_title,
						'type'  => $kind,
					);
				}
				return array( 'templates' => $out );
			},
			$r::can_read_elementor()
		);

		$r::add(
			'elementor',
			'read',
			'elementor-get-template',
			__( 'Elementor: read a template', 'buildwire' ),
			'A template\'s type and element outline.',
			array( 'template_id' => $r::int( 'Template id.' ) ),
			array( 'template_id' ),
			static function ( $a ) {
				$t = self::template( (int) $a['template_id'] );
				return is_wp_error( $t ) ? $t : array(
					'id'      => $t->ID,
					'title'   => $t->post_title,
					'type'    => get_post_meta( $t->ID, '_elementor_template_type', true ),
					'outline' => BuildWire_Elementor::outline( BuildWire_Elementor::get_elements( $t->ID ) ),
				);
			},
			$r::can_read_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-apply-template',
			__( 'Elementor: insert a template into a page', 'buildwire' ),
			'Copy a saved template\'s elements into an Elementor page (with new ids) at a position.',
			array(
				'post_id'     => $r::post_id(),
				'template_id' => $r::int( 'Template id.' ),
				'position'    => $r::int( 'Top-level position. -1 appends.' ),
			),
			array( 'post_id', 'template_id' ),
			static function ( $a ) {
				$t = self::template( (int) $a['template_id'] );
				if ( is_wp_error( $t ) ) {
					return $t;
				}
				$post_id = (int) $a['post_id'];
				$tree    = BuildWire_Elementor::is_built_with( $post_id ) ? BuildWire_Elementor::get_elements( $post_id ) : array();
				$new     = array_map( array( __CLASS__, 'reid' ), BuildWire_Elementor::get_elements( $t->ID ) );
				if ( ! $new ) {
					return BuildWire_Util::error( 'empty_template', __( 'That template has no elements.', 'buildwire' ) );
				}
				$done = false;
				$tree = BuildWire_Elementor::insert( $tree, '', BuildWire_Reg::pos( $a ), $new, $done );
				return BuildWire_Site::write_elementor( 'buildwire/elementor-apply-template', $post_id, $tree, sprintf( 'Inserted template %1$d into page %2$d', $t->ID, $post_id ) );
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-save-as-template',
			__( 'Elementor: save as a template', 'buildwire' ),
			'Save one element (and its children) or a whole Elementor page as a reusable template.',
			array(
				'post_id'    => $r::post_id(),
				'element_id' => $r::str( 'Element to save; empty saves the whole page.' ),
				'title'      => $r::str( 'Template title.' ),
			),
			array( 'post_id', 'title' ),
			static function ( $a ) {
				$tree = self::tree( (int) $a['post_id'] );
				if ( is_wp_error( $tree ) ) {
					return $tree;
				}
				$kind = 'page';
				if ( ! empty( $a['element_id'] ) ) {
					$el = BuildWire_Elementor::find( $tree, (string) $a['element_id'] );
					if ( ! $el ) {
						return BuildWire_Util::error( 'element_not_found', __( 'No element with that id.', 'buildwire' ) );
					}
					$tree = array( $el );
					$kind = 'container' === $el['elType'] ? 'container' : 'section';
				}
				return self::new_template( (string) $a['title'], $kind, array_map( array( __CLASS__, 'reid' ), $tree ), 'buildwire/elementor-save-as-template' );
			},
			static function ( $a ) {
				$read = BuildWire_Auth::can_read_post( isset( $a['post_id'] ) ? (int) $a['post_id'] : 0 );
				return is_wp_error( $read ) ? $read : BuildWire_Auth::can_create();
			}
		);

		$r::add(
			'elementor',
			'publish',
			'elementor-delete-template',
			__( 'Elementor: delete a template', 'buildwire' ),
			'Move a template to the trash. Undo restores it.',
			array( 'template_id' => $r::int( 'Template id.' ) ),
			array( 'template_id' ),
			static function ( $a ) {
				$t = self::template( (int) $a['template_id'] );
				if ( is_wp_error( $t ) ) {
					return $t;
				}
				$id = $t->ID;
				return BuildWire_Site::change(
					'buildwire/elementor-delete-template',
					$id,
					'Trashed template ' . $id,
					static function () use ( $id ) {
						return wp_trash_post( $id ) ? array( 'trashed' => true ) : BuildWire_Util::error( 'trash_failed', __( 'The template could not be trashed.', 'buildwire' ) );
					}
				);
			},
			$r::cap( 'delete_posts' )
		);

		$r::add(
			'elementor',
			'read',
			'elementor-export-template',
			__( 'Elementor: export a template', 'buildwire' ),
			'A template as Elementor JSON (title, type and content) to keep or copy to another site.',
			array( 'template_id' => $r::int( 'Template id.' ) ),
			array( 'template_id' ),
			static function ( $a ) {
				$t = self::template( (int) $a['template_id'] );
				return is_wp_error( $t ) ? $t : array(
					'version' => '0.4',
					'title'   => $t->post_title,
					'type'    => get_post_meta( $t->ID, '_elementor_template_type', true ),
					'content' => BuildWire_Elementor::get_elements( $t->ID ),
				);
			},
			$r::can_read_elementor()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-import-template',
			__( 'Elementor: import a template', 'buildwire' ),
			'Create a template from Elementor JSON content (as exported). The content is checked like any other layout: no HTML, shortcode or code widgets.',
			array(
				'title'   => $r::str( 'Template title.' ),
				'type'    => $r::str( 'page, section or container.', array( 'page', 'section', 'container' ) ),
				'content' => array(
					'type'        => 'array',
					'description' => 'Elementor elements.',
				),
			),
			array( 'title', 'content' ),
			static function ( $a ) {
				$content = BuildWire_Elementor::from_client( (array) $a['content'] );
				if ( is_wp_error( $content ) ) {
					return $content;
				}
				return self::new_template( (string) $a['title'], isset( $a['type'] ) ? (string) $a['type'] : 'page', array_map( array( __CLASS__, 'reid' ), $content ), 'buildwire/elementor-import-template' );
			},
			$r::can_create()
		);

		foreach ( array( 'get', 'set' ) as $mode ) {
			$r::add(
				'elementor',
				'get' === $mode ? 'read' : 'publish',
				'elementor-' . $mode . '-conditions',
				'get' === $mode ? __( 'Elementor: read display conditions', 'buildwire' ) : __( 'Elementor: set display conditions', 'buildwire' ),
				'get' === $mode ? 'Where an Elementor Pro theme template (header, footer, single, archive) shows, e.g. include/general.' : 'Set where an Elementor Pro theme template shows. Conditions look like include/general, include/singular/page, exclude/singular/page/12. Live at once.',
				'get' === $mode ? array( 'template_id' => $r::int( 'Template id.' ) ) : array(
					'template_id' => $r::int( 'Template id.' ),
					'conditions'  => $r::strings( 'Conditions.' ),
				),
				'get' === $mode ? array( 'template_id' ) : array( 'template_id', 'conditions' ),
				static function ( $a ) use ( $mode ) {
					if ( ! defined( 'ELEMENTOR_PRO_VERSION' ) ) {
						return BuildWire_Util::error( 'needs_pro', __( 'Display conditions are an Elementor Pro feature, and Elementor Pro is not active.', 'buildwire' ) );
					}
					$t = self::template( (int) $a['template_id'] );
					if ( is_wp_error( $t ) ) {
						return $t;
					}
					if ( 'get' === $mode ) {
						return array( 'conditions' => (array) get_post_meta( $t->ID, '_elementor_conditions', true ) );
					}
					$list = array();
					foreach ( (array) $a['conditions'] as $c ) {
						if ( preg_match( '#^(include|exclude)(/[a-z0-9_-]+){1,4}$#', (string) $c ) ) {
							$list[] = (string) $c;
						}
					}
					update_post_meta( $t->ID, '_elementor_conditions', $list );
					if ( class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
						\ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->get_cache()->regenerate();
					}
					return array(
						'ok'         => true,
						'conditions' => $list,
					);
				},
				$r::can_design()
			);
		}
	}

	/**
	 * A template post, or an error.
	 *
	 * @param int $id Id.
	 * @return WP_Post|WP_Error
	 */
	private static function template( $id ) {
		$post = get_post( $id );
		if ( ! $post || 'elementor_library' !== $post->post_type ) {
			return BuildWire_Util::error( 'not_found', __( 'No Elementor template with that id.', 'buildwire' ) );
		}
		return $post;
	}

	/**
	 * Create a template with a history record.
	 *
	 * @param string $title    Title.
	 * @param string $kind     Template type.
	 * @param array  $elements Elements.
	 * @param string $ability  Ability.
	 * @return array|WP_Error
	 */
	private static function new_template( $title, $kind, array $elements, $ability ) {
		$elements = BuildWire_Elementor::validate( $elements );
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}
		return BuildWire_Site::change(
			$ability,
			0,
			'Created Elementor template ' . $title,
			static function () use ( $title, $kind, $elements ) {
				$id = wp_insert_post(
					wp_slash(
						array(
							'post_type'   => 'elementor_library',
							'post_status' => 'publish',
							'post_title'  => sanitize_text_field( $title ),
						)
					),
					true
				);
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				update_post_meta( $id, '_elementor_template_type', sanitize_key( $kind ) );
				update_post_meta( $id, '_elementor_edit_mode', 'builder' );
				wp_set_object_terms( $id, sanitize_key( $kind ), 'elementor_library_type' );
				$saved = BuildWire_Elementor::save( $id, $elements );
				return is_wp_error( $saved ) ? $saved : array(
					'post_id'     => (int) $id,
					'template_id' => (int) $id,
				);
			}
		);
	}

	/**
	 * The active kit (global colours, fonts and layout).
	 */
	private static function kit() {
		$r = 'BuildWire_Reg';

		$r::add(
			'elementor',
			'read',
			'elementor-get-kit',
			__( 'Elementor: site kit', 'buildwire' ),
			'The active kit\'s global colours, global fonts and layout settings (content width, widget spacing).',
			array(),
			array(),
			static function () {
				$id = self::kit_id();
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				$s = self::kit_settings( $id );
				return array(
					'kit_id'            => $id,
					'system_colors'     => isset( $s['system_colors'] ) ? $s['system_colors'] : array(),
					'custom_colors'     => isset( $s['custom_colors'] ) ? $s['custom_colors'] : array(),
					'system_typography' => isset( $s['system_typography'] ) ? $s['system_typography'] : array(),
					'container_width'   => isset( $s['container_width'] ) ? $s['container_width'] : null,
					'widgets_spacing'   => isset( $s['space_between_widgets'] ) ? $s['space_between_widgets'] : null,
				);
			},
			$r::can_read_elementor()
		);

		$writers = array(
			'elementor-set-kit-colors' => array( __( 'Elementor: set global colours', 'buildwire' ), 'Set the kit\'s global colours by id (primary, secondary, text, accent) or add custom ones. Every element using them changes site-wide.', array( 'colors' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'id' => array( 'type' => 'string' ), 'title' => array( 'type' => 'string' ), 'color' => array( 'type' => 'string' ) ) ) ) ), array( 'colors' ) ),
			'elementor-set-kit-fonts'  => array( __( 'Elementor: set global fonts', 'buildwire' ), 'Set the kit\'s global fonts by id (primary, secondary, text, accent): family and weight.', array( 'fonts' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'id' => array( 'type' => 'string' ), 'family' => array( 'type' => 'string' ), 'weight' => array( 'type' => 'string' ) ) ) ) ), array( 'fonts' ) ),
			'elementor-set-kit-layout' => array( __( 'Elementor: set content width', 'buildwire' ), 'Set the site\'s content width and default gap between widgets.', array( 'content_width' => array( 'type' => 'integer' ), 'widget_gap' => array( 'type' => 'integer' ) ), array() ),
			'elementor-reset-kit-value' => array( __( 'Elementor: reset a kit value', 'buildwire' ), 'Remove one kit setting (for example container_width) so Elementor\'s default applies again.', array( 'key' => array( 'type' => 'string' ) ), array( 'key' ) ),
		);
		foreach ( $writers as $slug => $def ) {
			$r::add(
				'elementor',
				'publish',
				$slug,
				$def[0],
				$def[1] . ' Live site-wide at once. Undo restores the previous kit.',
				$def[2],
				$def[3],
				static function ( $a ) use ( $slug ) {
					return self::write_kit( $slug, $a );
				},
				static function () {
					if ( ! BuildWire_Elementor::is_active() ) {
						return BuildWire_Util::error( 'no_elementor', __( 'Elementor is not active on this site.', 'buildwire' ) );
					}
					return current_user_can( 'manage_options' ) ? true : new WP_Error( 'buildwire_forbidden', __( 'Changing the Elementor kit needs an administrator.', 'buildwire' ), array( 'status' => 403 ) );
				}
			);
		}
	}

	/**
	 * Kit settings with Elementor's defaults for the global colours and fonts filled in, since
	 * a kit that was never saved in the editor stores none of them.
	 *
	 * @param int $id Kit id.
	 * @return array
	 */
	private static function kit_settings( $id ) {
		$s = get_post_meta( $id, '_elementor_page_settings', true );
		$s = is_array( $s ) ? $s : array();
		$kit = \Elementor\Plugin::$instance->documents->get( $id );
		if ( $kit && method_exists( $kit, 'get_settings' ) ) {
			foreach ( array( 'system_colors', 'custom_colors', 'system_typography' ) as $key ) {
				if ( empty( $s[ $key ] ) ) {
					$value = $kit->get_settings( $key );
					if ( is_array( $value ) && $value ) {
						$s[ $key ] = $value;
					}
				}
			}
		}
		return $s;
	}

	/**
	 * Active kit id.
	 *
	 * @return int|WP_Error
	 */
	private static function kit_id() {
		if ( ! BuildWire_Elementor::is_active() || ! isset( \Elementor\Plugin::$instance->kits_manager ) ) {
			return BuildWire_Util::error( 'no_elementor', __( 'Elementor is not active on this site.', 'buildwire' ) );
		}
		$id = (int) \Elementor\Plugin::$instance->kits_manager->get_active_id();
		return $id ? $id : BuildWire_Util::error( 'no_kit', __( 'This site has no active Elementor kit.', 'buildwire' ) );
	}

	/**
	 * Change kit settings with history.
	 *
	 * @param string $slug Ability slug.
	 * @param array  $a    Input.
	 * @return array|WP_Error
	 */
	private static function write_kit( $slug, array $a ) {
		$id = self::kit_id();
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$s = self::kit_settings( $id );
		if ( 'elementor-set-kit-colors' === $slug ) {
			foreach ( (array) $a['colors'] as $c ) {
				$c   = (array) $c;
				$key = sanitize_key( isset( $c['id'] ) ? (string) $c['id'] : '' );
				$hex = sanitize_hex_color( isset( $c['color'] ) ? (string) $c['color'] : '' );
				if ( '' === $key || ! $hex ) {
					return BuildWire_Util::error( 'bad_color', __( 'Each colour needs an id and a hex value like #1a2b3c.', 'buildwire' ) );
				}
				$found = false;
				foreach ( array( 'system_colors', 'custom_colors' ) as $list ) {
					foreach ( isset( $s[ $list ] ) ? (array) $s[ $list ] : array() as $i => $row ) {
						if ( isset( $row['_id'] ) && $row['_id'] === $key ) {
							$s[ $list ][ $i ]['color'] = $hex;
							if ( ! empty( $c['title'] ) ) {
								$s[ $list ][ $i ]['title'] = sanitize_text_field( (string) $c['title'] );
							}
							$found = true;
						}
					}
				}
				if ( ! $found ) {
					$s['custom_colors'][] = array(
						'_id'   => $key,
						'title' => ! empty( $c['title'] ) ? sanitize_text_field( (string) $c['title'] ) : $key,
						'color' => $hex,
					);
				}
			}
		} elseif ( 'elementor-set-kit-fonts' === $slug ) {
			foreach ( (array) $a['fonts'] as $f ) {
				$f   = (array) $f;
				$key = sanitize_key( isset( $f['id'] ) ? (string) $f['id'] : '' );
				foreach ( isset( $s['system_typography'] ) ? (array) $s['system_typography'] : array() as $i => $row ) {
					if ( isset( $row['_id'] ) && $row['_id'] === $key ) {
						$s['system_typography'][ $i ]['typography_typography'] = 'custom';
						if ( ! empty( $f['family'] ) ) {
							$s['system_typography'][ $i ]['typography_font_family'] = sanitize_text_field( (string) $f['family'] );
						}
						if ( ! empty( $f['weight'] ) && preg_match( '/^[1-9]00$|^normal$|^bold$/', (string) $f['weight'] ) ) {
							$s['system_typography'][ $i ]['typography_font_weight'] = (string) $f['weight'];
						}
					}
				}
			}
		} elseif ( 'elementor-set-kit-layout' === $slug ) {
			if ( ! empty( $a['content_width'] ) ) {
				$s['container_width'] = array(
					'unit'  => 'px',
					'size'  => max( 600, min( 2400, (int) $a['content_width'] ) ),
					'sizes' => array(),
				);
			}
			if ( isset( $a['widget_gap'] ) ) {
				$gap                        = max( 0, min( 200, (int) $a['widget_gap'] ) );
				$s['space_between_widgets'] = array(
					'column'   => (string) $gap,
					'row'      => (string) $gap,
					'isLinked' => true,
					'unit'     => 'px',
				);
			}
		} else {
			$key = sanitize_key( (string) $a['key'] );
			if ( ! array_key_exists( $key, $s ) ) {
				return BuildWire_Util::error( 'no_key', __( 'The kit has no setting with that key.', 'buildwire' ) );
			}
			unset( $s[ $key ] );
		}
		return BuildWire_Site::change(
			'buildwire/' . $slug,
			$id,
			'Changed the Elementor kit (' . str_replace( 'elementor-', '', $slug ) . ')',
			static function () use ( $id, $s ) {
				update_post_meta( $id, '_elementor_page_settings', $s );
				\Elementor\Plugin::$instance->files_manager->clear_cache();
				return array( 'kit_id' => $id );
			}
		);
	}

	/**
	 * Maintenance mode, CSS cache, revisions, experiments and page settings.
	 */
	private static function site() {
		$r = 'BuildWire_Reg';

		$r::add(
			'elementor',
			'read',
			'elementor-maintenance-mode-get',
			__( 'Elementor: maintenance mode status', 'buildwire' ),
			'Whether Elementor\'s coming soon or maintenance mode is on, and which template it shows.',
			array(),
			array(),
			static function () {
				return array(
					'mode'        => (string) get_option( 'elementor_maintenance_mode_mode', '' ),
					'template_id' => (int) get_option( 'elementor_maintenance_mode_template_id', 0 ),
				);
			},
			$r::can_read_elementor()
		);

		$r::add(
			'elementor',
			'publish',
			'elementor-maintenance-mode-set',
			__( 'Elementor: turn maintenance mode on or off', 'buildwire' ),
			'Show visitors a coming soon or maintenance page made with an Elementor template, or turn it off. Logged-in users still see the site.',
			array(
				'mode'        => $r::str( 'off, coming_soon or maintenance.', array( 'off', 'coming_soon', 'maintenance' ) ),
				'template_id' => $r::int( 'Template to show (needed to turn it on).' ),
			),
			array( 'mode' ),
			static function ( $a ) {
				$mode = 'off' === $a['mode'] ? '' : (string) $a['mode'];
				if ( '' !== $mode ) {
					$t = self::template( isset( $a['template_id'] ) ? (int) $a['template_id'] : 0 );
					if ( is_wp_error( $t ) ) {
						return BuildWire_Util::error( 'needs_template', __( 'Pass template_id of a page template to show.', 'buildwire' ) );
					}
					update_option( 'elementor_maintenance_mode_template_id', $t->ID );
					update_option( 'elementor_maintenance_mode_exclude_mode', 'logged_in' );
				}
				$before = (string) get_option( 'elementor_maintenance_mode_mode', '' );
				update_option( 'elementor_maintenance_mode_mode', $mode );
				return array(
					'ok'       => true,
					'mode'     => '' === $mode ? 'off' : $mode,
					'previous' => '' === $before ? 'off' : $before,
				);
			},
			$r::cap( 'manage_options' )
		);

		$r::add(
			'elementor',
			'write',
			'elementor-clear-page-css',
			__( 'Elementor: refresh a page\'s CSS', 'buildwire' ),
			'Rebuild one page\'s Elementor CSS file, for when its styles look stale.',
			array( 'post_id' => $r::post_id() ),
			array( 'post_id' ),
			static function ( $a ) {
				BuildWire_Elementor::flush_post( (int) $a['post_id'] );
				return array( 'ok' => true );
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'publish',
			'elementor-regenerate-css',
			__( 'Elementor: regenerate all CSS', 'buildwire' ),
			'Clear Elementor\'s CSS and data cache for the whole site, so every page rebuilds its styles on its next visit.',
			array(),
			array(),
			static function () {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
				return array( 'ok' => true );
			},
			static function () {
				if ( ! BuildWire_Elementor::is_active() ) {
					return BuildWire_Util::error( 'no_elementor', __( 'Elementor is not active on this site.', 'buildwire' ) );
				}
				return current_user_can( 'manage_options' ) ? true : new WP_Error( 'buildwire_forbidden', __( 'This needs an administrator.', 'buildwire' ), array( 'status' => 403 ) );
			}
		);

		$r::add(
			'elementor',
			'read',
			'elementor-list-revisions',
			__( 'Elementor: list page revisions', 'buildwire' ),
			'Saved revisions of an Elementor page, newest first.',
			array( 'post_id' => $r::post_id() ),
			array( 'post_id' ),
			static function ( $a ) {
				$out = array();
				foreach ( wp_get_post_revisions( (int) $a['post_id'], array( 'posts_per_page' => 30 ) ) as $rev ) {
					$out[] = array(
						'revision_id' => $rev->ID,
						'date'        => $rev->post_date,
						'author'      => get_the_author_meta( 'display_name', (int) $rev->post_author ),
						'elementor'   => '' !== (string) get_post_meta( $rev->ID, '_elementor_data', true ),
					);
				}
				return array( 'revisions' => $out );
			},
			$r::can_read_post()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-restore-revision',
			__( 'Elementor: restore a revision', 'buildwire' ),
			'Put a page\'s Elementor layout back to a saved revision. BuildWire records it, so the restore can be undone too.',
			array(
				'post_id'     => $r::post_id(),
				'revision_id' => $r::int( 'Revision id from elementor-list-revisions.' ),
			),
			array( 'post_id', 'revision_id' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$rev     = get_post( (int) $a['revision_id'] );
				if ( ! $rev || 'revision' !== $rev->post_type || (int) $rev->post_parent !== $post_id ) {
					return BuildWire_Util::error( 'not_found', __( 'No revision of this page with that id.', 'buildwire' ) );
				}
				$data = json_decode( (string) get_post_meta( $rev->ID, '_elementor_data', true ), true );
				if ( ! is_array( $data ) || ! $data ) {
					return BuildWire_Util::error( 'no_elementor_data', __( 'That revision has no Elementor layout.', 'buildwire' ) );
				}
				return BuildWire_Site::write_elementor( 'buildwire/elementor-restore-revision', $post_id, $data, sprintf( 'Restored revision %1$d of page %2$d', $rev->ID, $post_id ) );
			},
			$r::can_edit_elementor()
		);

		$r::add(
			'elementor',
			'read',
			'elementor-list-experiments',
			__( 'Elementor: features and experiments', 'buildwire' ),
			'Elementor features and experiments with their state (active, inactive, default).',
			array(),
			array(),
			static function () {
				$out = array();
				foreach ( \Elementor\Plugin::$instance->experiments->get_features() as $name => $f ) {
					$out[ $name ] = array(
						'title' => isset( $f['title'] ) ? wp_strip_all_tags( (string) $f['title'] ) : $name,
						'state' => isset( $f['state'] ) ? $f['state'] : '',
						'on'    => \Elementor\Plugin::$instance->experiments->is_feature_active( $name ),
					);
				}
				return array( 'features' => $out );
			},
			$r::can_read_elementor()
		);

		$r::add(
			'elementor',
			'read',
			'elementor-page-settings-get',
			__( 'Elementor: read page settings', 'buildwire' ),
			'An Elementor page\'s own settings: hide title, page layout template, background and padding.',
			array( 'post_id' => $r::post_id() ),
			array( 'post_id' ),
			static function ( $a ) {
				$s = get_post_meta( (int) $a['post_id'], '_elementor_page_settings', true );
				return array(
					'settings' => is_array( $s ) ? $s : array(),
					'template' => (string) get_post_meta( (int) $a['post_id'], '_wp_page_template', true ),
				);
			},
			$r::can_read_post()
		);

		$r::add(
			'elementor',
			'write',
			'elementor-page-settings-set',
			__( 'Elementor: change page settings', 'buildwire' ),
			'Merge values into an Elementor page\'s settings, e.g. {"hide_title":"yes"} or a background colour. Custom CSS is not accepted.',
			array(
				'post_id'  => $r::post_id(),
				'settings' => $r::map( 'Settings to merge.' ),
			),
			array( 'post_id', 'settings' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$new     = (array) $a['settings'];
				foreach ( array( 'custom_css', '_custom_css' ) as $blocked ) {
					unset( $new[ $blocked ] );
				}
				$bad = BuildWire_Util::css_like( $new );
				if ( '' === $bad ) {
					array_walk_recursive(
						$new,
						static function ( $v, $k ) use ( &$bad ) {
							if ( is_string( $v ) && false !== strpos( $v, '<' ) ) {
								$bad = (string) $k;
							}
						}
					);
				}
				if ( '' !== $bad ) {
					return BuildWire_Util::error( 'css_like_setting', sprintf( 'Setting "%s" looks like CSS, HTML or script. Page settings take plain values.', $bad ) );
				}
				return BuildWire_Site::change(
					'buildwire/elementor-page-settings-set',
					$post_id,
					'Changed page settings of ' . $post_id,
					static function () use ( $post_id, $new ) {
						$cur = get_post_meta( $post_id, '_elementor_page_settings', true );
						update_post_meta( $post_id, '_elementor_page_settings', BuildWire_Util::deep_merge( is_array( $cur ) ? $cur : array(), $new ) );
						BuildWire_Elementor::flush_post( $post_id );
						return array();
					}
				);
			},
			$r::can_edit_elementor()
		);
	}
}
