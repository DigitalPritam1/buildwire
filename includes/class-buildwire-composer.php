<?php
/**
 * Section composer.
 *
 * Turns a short list of semantic sections (hero, features, pricing, faq...) into one
 * builder-neutral layout tree. Each emitter then turns that tree into native Elementor
 * containers, Elementor atomic elements, or blocks, so every builder gets the same
 * page from the same input.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the neutral layout tree.
 */
final class BuildWire_Composer {

	/**
	 * Build a gradient from named values: type, angle and two to five validated colours.
	 *
	 * @param array $g Gradient values.
	 * @return string Empty when invalid.
	 */
	private static function gradient( array $g ) {
		$colors = array();
		foreach ( isset( $g['colors'] ) && is_array( $g['colors'] ) ? array_slice( $g['colors'], 0, 5 ) : array() as $c ) {
			$c = BuildWire_Util::color( $c );
			if ( '' === $c ) {
				return '';
			}
			$colors[] = $c;
		}
		if ( count( $colors ) < 2 ) {
			return '';
		}
		if ( isset( $g['type'] ) && 'radial' === $g['type'] ) {
			return 'radial-gradient(circle, ' . implode( ', ', $colors ) . ')';
		}
		$angle = isset( $g['angle'] ) ? ( (int) $g['angle'] % 360 + 360 ) % 360 : 180;
		return 'linear-gradient(' . $angle . 'deg, ' . implode( ', ', $colors ) . ')';
	}

	/**
	 * Supported section types and the fields each one reads.
	 *
	 * @return array
	 */
	public static function section_types() {
		return array(
			'hero'         => 'eyebrow, heading, text, buttons[], image (optional, shown beside the text)',
			'features'     => 'heading, text, columns (2-4), items[]: icon (emoji), title, text',
			'image-text'   => 'heading, text, buttons[], image, image_position (left|right)',
			'text'         => 'heading, text (paragraphs and lists allowed)',
			'cta'          => 'heading, text, buttons[]',
			'faq'          => 'heading, text, items[]: question, answer',
			'testimonials' => 'heading, items[]: quote, name, role',
			'pricing'      => 'heading, text, items[]: title, price, period, text, features[], button {text,url}, highlight (bool)',
			'stats'        => 'heading, items[]: value, label',
			'gallery'      => 'heading, columns, items[]: image',
			'contact'      => 'heading, text, items[]: label, value, url; buttons[]',
			'process'      => 'heading, text, columns, items[]: title, text (numbered steps with connectors)',
			'services'     => 'heading, text, items[]: title, text, button (numbered rows)',
			'logos'        => 'heading, columns, items[]: image (logo row)',
			'header'       => 'brand {text, image}, items[]: label, url (nav links), buttons[]. Use on Canvas pages.',
			'footer'       => 'brand {text, image}, text, items[]: title, links[] {label, url} (link columns), note (copyright line)',
		);
	}

	/**
	 * JSON schema for one section, shared by build-page and add-sections.
	 *
	 * @return array
	 */
	public static function section_schema() {
		$image  = array(
			'type'        => 'object',
			'description' => 'Media library image ({"id": 12}), or the URL of an image already on this site ({"url": "...", "alt": "..."}). Images on other websites are not used: find openly licensed ones with buildwire/search-images and import them with buildwire/upload-media.',
			'properties'  => array(
				'id'  => array( 'type' => 'integer' ),
				'url' => array( 'type' => 'string' ),
				'alt' => array( 'type' => 'string' ),
			),
		);
		$button = array(
			'type'       => 'object',
			'properties' => array(
				'text'  => array( 'type' => 'string' ),
				'url'   => array( 'type' => 'string' ),
				'style' => array(
					'type' => 'string',
					'enum' => array( 'primary', 'secondary' ),
				),
			),
			'required'   => array( 'text' ),
		);
		return array(
			'type'       => 'object',
			'required'   => array( 'type' ),
			'properties' => array(
				'type'           => array(
					'type'        => 'string',
					'enum'        => array_keys( self::section_types() ),
					'description' => 'Section type. Fields per type: ' . wp_json_encode( self::section_types() ),
				),
				'anchor'         => array(
					'type'        => 'string',
					'description' => 'Optional HTML id for in-page links, e.g. "pricing".',
				),
				'brand'          => array(
					'type'        => 'object',
					'description' => 'header and footer: brand name and optional logo image (PNG, JPEG or WebP).',
					'properties'  => array(
						'text'  => array( 'type' => 'string' ),
						'image' => $image,
					),
				),
				'note'           => array(
					'type'        => 'string',
					'description' => 'footer: small closing line such as a copyright notice.',
				),
				'eyebrow'        => array( 'type' => 'string' ),
				'heading'        => array( 'type' => 'string' ),
				'text'           => array(
					'type'        => 'string',
					'description' => 'Plain text or simple HTML (p, ul, ol, li, strong, em, a, br).',
				),
				'buttons'        => array(
					'type'  => 'array',
					'items' => $button,
				),
				'image'          => $image,
				'image_position' => array(
					'type' => 'string',
					'enum' => array( 'left', 'right' ),
				),
				'columns'        => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 6,
				),
				'align'          => array(
					'type' => 'string',
					'enum' => array( 'left', 'center' ),
				),
				'background'     => array(
					'type'        => 'string',
					'description' => 'light, surface, dark, primary, none, or a hex colour. Defaults suit each section type.',
				),
				'layout'         => array(
					'type'        => 'string',
					'enum'        => array( 'default', 'split' ),
					'description' => 'faq: "split" puts the heading on the left and questions on the right.',
				),
				'style'          => array(
					'type'        => 'object',
					'description' => 'Exact values in px. Anything left out uses BuildWire defaults.',
					'properties'  => array(
						'padding_top'         => array( 'type' => 'integer' ),
						'padding_bottom'      => array( 'type' => 'integer' ),
						'padding_mobile'      => array( 'type' => 'integer' ),
						'max_width'           => array(
							'type'        => 'integer',
							'description' => 'Content width in px. 0 means full width.',
						),
						'gap'                 => array( 'type' => 'integer' ),
						'heading_size'        => array( 'type' => 'integer' ),
						'heading_size_mobile' => array( 'type' => 'integer' ),
						'heading_weight'      => array( 'type' => 'string' ),
						'text_size'           => array( 'type' => 'integer' ),
						'text_size_mobile'    => array( 'type' => 'integer' ),
						'heading_color'       => array( 'type' => 'string' ),
						'text_color'          => array( 'type' => 'string' ),
						'heading_font'        => array(
							'type'        => 'string',
							'description' => 'Font family name. Add it first with buildwire/add-font if the site does not have it.',
						),
						'text_font'           => array( 'type' => 'string' ),
						'background_gradient' => array(
							'type'        => 'object',
							'description' => 'Gradient layered over the background colour, built from named values.',
							'properties'  => array(
								'type'   => array(
									'type' => 'string',
									'enum' => array( 'linear', 'radial' ),
								),
								'angle'  => array(
									'type'        => 'integer',
									'description' => 'Degrees, for linear gradients. Default 180 (top to bottom).',
								),
								'colors' => array(
									'type'        => 'array',
									'minItems'    => 2,
									'maxItems'    => 5,
									'items'       => array( 'type' => 'string' ),
									'description' => 'Two to five colours, hex or rgb(a), spread evenly.',
								),
							),
						),
						'heading_letter_spacing' => array(
							'type'        => 'string',
							'description' => 'For example "-0.035em" or "-1px".',
						),
						'button_radius'       => array( 'type' => 'integer' ),
						'button_background'   => array( 'type' => 'string' ),
						'button_text_color'   => array( 'type' => 'string' ),
					),
				),
				'items'          => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'icon'      => array( 'type' => 'string' ),
							'title'     => array( 'type' => 'string' ),
							'text'      => array( 'type' => 'string' ),
							'question'  => array( 'type' => 'string' ),
							'answer'    => array( 'type' => 'string' ),
							'quote'     => array( 'type' => 'string' ),
							'name'      => array( 'type' => 'string' ),
							'role'      => array( 'type' => 'string' ),
							'price'     => array( 'type' => 'string' ),
							'period'    => array( 'type' => 'string' ),
							'features'  => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'button'    => $button,
							'highlight' => array( 'type' => 'boolean' ),
							'value'     => array( 'type' => 'string' ),
							'label'     => array( 'type' => 'string' ),
							'url'       => array( 'type' => 'string' ),
							'image'     => $image,
							'links'     => array(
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
					),
				),
			),
		);
	}

	/**
	 * Compose a list of sections.
	 *
	 * @param array $sections Raw sections.
	 * @return array|WP_Error List of section nodes.
	 */
	public static function compose( array $sections ) {
		if ( ! $sections ) {
			return BuildWire_Util::error( 'no_sections', __( 'Provide at least one section.', 'buildwire' ) );
		}
		if ( count( $sections ) > 40 ) {
			return BuildWire_Util::error( 'too_many_sections', __( 'A page can have at most 40 sections per call.', 'buildwire' ) );
		}
		$tokens = BuildWire_Tokens::roles_only();
		$nodes  = array();
		foreach ( array_values( $sections ) as $index => $section ) {
			if ( ! is_array( $section ) || empty( $section['type'] ) ) {
				return BuildWire_Util::error( 'bad_section', sprintf( /* translators: %d: section number. */ __( 'Section %d has no type.', 'buildwire' ), $index + 1 ) );
			}
			$type = sanitize_key( $section['type'] );
			if ( ! isset( self::section_types()[ $type ] ) ) {
				return BuildWire_Util::error( 'bad_section_type', sprintf( /* translators: 1: section number, 2: type list. */ __( 'Section %1$d has an unknown type. Use one of: %2$s', 'buildwire' ), $index + 1, implode( ', ', array_keys( self::section_types() ) ) ) );
			}
			$method  = 'section_' . str_replace( '-', '_', $type );
			$nodes[] = self::apply_style( self::$method( $section, $tokens ), isset( $section['style'] ) && is_array( $section['style'] ) ? $section['style'] : array() );
		}
		return $nodes;
	}

	/**
	 * Apply exact style values to a composed section.
	 *
	 * @param array $node  Section node.
	 * @param array $style Style values.
	 * @return array
	 */
	private static function apply_style( array $node, array $style ) {
		if ( ! $style ) {
			return $node;
		}
		$pad = self::padding( $node['pad'] );
		if ( isset( $style['padding_top'] ) || isset( $style['padding_bottom'] ) || isset( $style['padding_mobile'] ) ) {
			$node['pad'] = sprintf(
				'px:%d:%d:%d',
				isset( $style['padding_top'] ) ? max( 0, (int) $style['padding_top'] ) : $pad[0],
				isset( $style['padding_mobile'] ) ? max( 0, (int) $style['padding_mobile'] ) : $pad[1],
				isset( $style['padding_bottom'] ) ? max( 0, (int) $style['padding_bottom'] ) : $pad[2]
			);
		}
		if ( isset( $style['max_width'] ) ) {
			$node['width'] = max( 0, (int) $style['max_width'] );
		}
		if ( isset( $style['gap'] ) ) {
			$node['gap'] = max( 0, (int) $style['gap'] );
		}
		$h_color = isset( $style['heading_color'] ) ? BuildWire_Util::color( $style['heading_color'] ) : '';
		$t_color = isset( $style['text_color'] ) ? BuildWire_Util::color( $style['text_color'] ) : '';
		$h_font  = isset( $style['heading_font'] ) && preg_match( '/^[A-Za-z0-9 -]{1,60}$/', (string) $style['heading_font'] ) ? (string) $style['heading_font'] : '';
		$t_font  = isset( $style['text_font'] ) && preg_match( '/^[A-Za-z0-9 -]{1,60}$/', (string) $style['text_font'] ) ? (string) $style['text_font'] : '';
		$paint   = static function ( array $children ) use ( &$paint, $h_color, $t_color, $h_font, $t_font ) {
			foreach ( $children as &$child ) {
				if ( 'heading' === $child['kind'] ) {
					if ( $h_color ) {
						$child['color'] = $h_color;
					}
					if ( $h_font ) {
						$child['font'] = $h_font;
					}
				}
				if ( in_array( $child['kind'], array( 'text', 'list' ), true ) ) {
					if ( $t_color && empty( $child['upper'] ) ) {
						$child['color'] = $t_color;
					}
					if ( $t_font ) {
						$child['font'] = $t_font;
					}
				}
				if ( ! empty( $child['children'] ) ) {
					$child['children'] = $paint( $child['children'] );
				}
			}
			unset( $child );
			return $children;
		};
		if ( $h_color || $t_color || $h_font || $t_font ) {
			$node['children'] = $paint( $node['children'] );
		}
		if ( ! empty( $style['background_gradient'] ) && is_array( $style['background_gradient'] ) ) {
			$gradient = self::gradient( $style['background_gradient'] );
			if ( '' !== $gradient ) {
				$node['gradient'] = $gradient;
			}
		}
		$ls       = isset( $style['heading_letter_spacing'] ) && preg_match( '/^-?[0-9.]+(em|px)$/', trim( (string) $style['heading_letter_spacing'] ) ) ? trim( (string) $style['heading_letter_spacing'] ) : '';
		$b_radius = isset( $style['button_radius'] ) ? max( 0, (int) $style['button_radius'] ) : null;
		$b_bg     = isset( $style['button_background'] ) ? BuildWire_Util::color( $style['button_background'] ) : '';
		$b_fg     = isset( $style['button_text_color'] ) ? BuildWire_Util::color( $style['button_text_color'] ) : '';
		$t_font2  = $t_font;
		$tweak    = static function ( array $children ) use ( &$tweak, $ls, $b_radius, $b_bg, $b_fg, $t_font2 ) {
			foreach ( $children as &$child ) {
				if ( 'heading' === $child['kind'] && '' !== $ls ) {
					$child['ls'] = $ls;
				}
				if ( 'buttons' === $child['kind'] ) {
					if ( null !== $b_radius ) {
						$child['radius'] = $b_radius;
					}
					if ( '' !== $b_bg ) {
						$child['fill'] = $b_bg;
					}
					if ( '' !== $b_fg ) {
						$child['on_fill'] = $b_fg;
					}
					if ( '' !== $t_font2 ) {
						$child['font'] = $t_font2;
					}
				}
				if ( ! empty( $child['children'] ) ) {
					$child['children'] = $tweak( $child['children'] );
				}
			}
			unset( $child );
			return $children;
		};
		$node['children'] = $tweak( $node['children'] );
		$heading = isset( $style['heading_size'] ) ? (int) $style['heading_size'] : 0;
		$text    = isset( $style['text_size'] ) ? (int) $style['text_size'] : 0;
		$weight  = isset( $style['heading_weight'] ) ? preg_replace( '/[^0-9]/', '', (string) $style['heading_weight'] ) : '';
		$walk    = static function ( array $children, $top ) use ( &$walk, $heading, $text, $weight, $style ) {
			foreach ( $children as &$child ) {
				if ( 'heading' === $child['kind'] && $top && in_array( $child['size'], array( 'display', 'h2' ), true ) && ( $heading || $weight ) ) {
					$scale         = self::scale( $child['size'] );
					$child['size'] = sprintf( 'px:%d:%d:%s', $heading ? $heading : $scale[0], isset( $style['heading_size_mobile'] ) ? (int) $style['heading_size_mobile'] : ( $heading ? (int) round( $heading * 0.7 ) : $scale[1] ), $weight ? $weight : $scale[2] );
				}
				if ( 'text' === $child['kind'] && $top && $text && empty( $child['upper'] ) ) {
					$child['size'] = sprintf( 'px:%d:%d:400', $text, isset( $style['text_size_mobile'] ) ? (int) $style['text_size_mobile'] : max( 14, $text - 2 ) );
				}
				if ( ! empty( $child['children'] ) ) {
					$child['children'] = $walk( $child['children'], 'col' === $child['kind'] && empty( $child['card'] ) );
				}
			}
			unset( $child );
			return $children;
		};
		$node['children'] = $walk( $node['children'], true );
		return $node;
	}

	/**
	 * Resolve a background keyword into colours.
	 *
	 * @param string $value   Requested background.
	 * @param string $default Default keyword.
	 * @param array  $tokens  Design tokens.
	 * @return array bg, fg, muted, role.
	 */
	private static function palette( $value, $default, array $tokens ) {
		$value = $value ? strtolower( trim( (string) $value ) ) : $default;
		$map   = array(
			'light'   => array( $tokens['background'], 'background' ),
			'none'    => array( '', '' ),
			'surface' => array( $tokens['surface'], 'surface' ),
			'dark'    => array( $tokens['dark'], 'dark' ),
			'primary' => array( $tokens['primary'], 'primary' ),
		);
		if ( isset( $map[ $value ] ) ) {
			list( $bg, $role ) = $map[ $value ];
		} else {
			$bg   = BuildWire_Util::color( $value );
			$role = '';
			if ( '' === $bg ) {
				list( $bg, $role ) = $map[ $default ];
			}
		}
		$dark   = '' !== $bg && BuildWire_Util::is_dark( $bg );
		$ground = '' !== $bg ? $bg : $tokens['background'];
		$accent = $dark ? ( BuildWire_Util::is_dark( $tokens['primary'] ) ? $tokens['accent'] : $tokens['primary'] ) : $tokens['primary'];
		if ( BuildWire_Util::contrast( $accent, $ground ) < 3 ) {
			$accent = $dark ? '#ffffff' : $tokens['heading'];
		}
		return array(
			'bg'      => $bg,
			'bg_role' => $role,
			'dark'    => $dark,
			'heading' => $dark ? '#ffffff' : $tokens['heading'],
			'text'    => $dark ? 'rgba(255,255,255,0.85)' : $tokens['text'],
			'muted'   => $dark ? 'rgba(255,255,255,0.7)' : '#64748b',
			'accent'  => $accent,
			'card'    => $dark ? 'rgba(255,255,255,0.06)' : ( 'surface' === $role ? '#ffffff' : $tokens['surface'] ),
			'border'  => $dark ? 'rgba(255,255,255,0.14)' : '#e2e8f0',
		);
	}

	/**
	 * Section wrapper node.
	 *
	 * @param array $section  Raw section.
	 * @param array $pal      Palette.
	 * @param array $children Child nodes.
	 * @param array $extra    Extra props.
	 * @return array
	 */
	private static function wrap( array $section, array $pal, array $children, array $extra = array() ) {
		return array_merge(
			array(
				'kind'     => 'section',
				'type'     => sanitize_key( $section['type'] ),
				'anchor'   => isset( $section['anchor'] ) ? sanitize_title( $section['anchor'] ) : '',
				'palette'  => $pal,
				'align'    => ( isset( $section['align'] ) && 'left' === $section['align'] ) ? 'left' : 'center',
				'pad'      => 'l',
				'children' => array_values( array_filter( $children ) ),
			),
			$extra
		);
	}

	/**
	 * Optional heading block for a section.
	 *
	 * @param array  $section Raw section.
	 * @param array  $pal     Palette.
	 * @param string $align   Alignment.
	 * @param int    $level   Heading level.
	 * @param string $size    Size key.
	 * @return array
	 */
	private static function intro( array $section, array $pal, $align, $level = 2, $size = 'h2' ) {
		$out = array();
		if ( ! empty( $section['eyebrow'] ) ) {
			$out[] = array(
				'kind'   => 'text',
				'html'   => BuildWire_Util::inline( $section['eyebrow'] ),
				'size'   => 'sm',
				'color'  => $pal['accent'],
				'weight' => '700',
				'upper'  => true,
				'align'  => $align,
			);
		}
		if ( ! empty( $section['heading'] ) ) {
			$out[] = array(
				'kind'  => 'heading',
				'text'  => BuildWire_Util::inline( $section['heading'] ),
				'level' => $level,
				'size'  => $size,
				'color' => $pal['heading'],
				'align' => $align,
			);
		}
		if ( ! empty( $section['text'] ) ) {
			$out[] = self::text_node( $section['text'], 'display' === $size ? 'lg' : 'md', $pal['text'], $align );
		}
		return $out;
	}

	/**
	 * Text node, splitting lists out as list nodes.
	 *
	 * @param string $raw   Raw text.
	 * @param string $size  Size key.
	 * @param string $color Colour.
	 * @param string $align Alignment.
	 * @return array
	 */
	private static function text_node( $raw, $size, $color, $align ) {
		$html = BuildWire_Util::rich( $raw );
		if ( false === strpos( $html, '<p' ) && false === strpos( $html, '<ul' ) && false === strpos( $html, '<ol' ) ) {
			$html = wpautop( $html );
		}
		return array(
			'kind'  => 'text',
			'html'  => trim( $html ),
			'size'  => $size,
			'color' => $color,
			'align' => $align,
		);
	}

	/**
	 * Buttons node.
	 *
	 * @param mixed  $buttons Raw buttons.
	 * @param array  $pal     Palette.
	 * @param string $align   Alignment.
	 * @return array|null
	 */
	private static function buttons( $buttons, array $pal, $align ) {
		if ( empty( $buttons ) || ! is_array( $buttons ) ) {
			return null;
		}
		$items = array();
		foreach ( array_slice( array_values( $buttons ), 0, 3 ) as $i => $button ) {
			if ( ! is_array( $button ) || empty( $button['text'] ) ) {
				continue;
			}
			$style   = isset( $button['style'] ) ? $button['style'] : ( 0 === $i ? 'primary' : 'secondary' );
			$items[] = array(
				'text'  => sanitize_text_field( $button['text'] ),
				'url'   => BuildWire_Util::url( isset( $button['url'] ) ? $button['url'] : '#' ),
				'style' => 'secondary' === $style ? 'secondary' : 'primary',
			);
		}
		if ( ! $items ) {
			return null;
		}
		$tokens = BuildWire_Tokens::roles_only();
		$fill   = $pal['dark'] ? ( BuildWire_Util::is_dark( $tokens['primary'] ) ? '#ffffff' : $tokens['primary'] ) : $tokens['primary'];
		return array(
			'kind'    => 'buttons',
			'items'   => $items,
			'align'   => $align,
			'fill'    => $fill,
			'on_fill' => BuildWire_Util::is_dark( $fill ) ? '#ffffff' : '#0f172a',
			'outline' => $pal['dark'] ? '#ffffff' : $tokens['heading'],
		);
	}

	/**
	 * Image node.
	 *
	 * @param mixed $image Raw image.
	 * @return array|null
	 */
	private static function image( $image ) {
		if ( empty( $image ) || ! is_array( $image ) ) {
			return null;
		}
		$id  = isset( $image['id'] ) ? absint( $image['id'] ) : 0;
		$url = '';
		$alt = isset( $image['alt'] ) ? sanitize_text_field( $image['alt'] ) : '';
		if ( $id && wp_attachment_is_image( $id ) ) {
			$src = wp_get_attachment_image_src( $id, 'large' );
			$url = $src ? $src[0] : '';
			if ( '' === $alt ) {
				$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
			}
		} else {
			$id  = 0;
			$url = isset( $image['url'] ) ? esc_url_raw( $image['url'], array( 'http', 'https' ) ) : '';
			if ( '' !== $url && ! BuildWire_Site::is_own_url( $url ) ) {
				$url = '';
			}
		}
		if ( '' === $url ) {
			return null;
		}
		return array(
			'kind' => 'image',
			'id'   => $id,
			'url'  => $url,
			'alt'  => $alt,
		);
	}

	/**
	 * Hero section.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_hero( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'surface', $tokens );
		$image = self::image( isset( $s['image'] ) ? $s['image'] : null );
		$align = $image ? 'left' : ( ( isset( $s['align'] ) && 'left' === $s['align'] ) ? 'left' : 'center' );
		$copy  = self::intro( $s, $pal, $align, 1, 'display' );
		$btns  = self::buttons( isset( $s['buttons'] ) ? $s['buttons'] : array(), $pal, $align );
		if ( $btns ) {
			$copy[] = $btns;
		}
		if ( ! $image ) {
			return self::wrap( $s, $pal, $copy, array( 'align' => $align ) );
		}
		$cols = array(
			array(
				'kind'     => 'col',
				'align'    => 'left',
				'valign'   => 'center',
				'children' => $copy,
			),
			array(
				'kind'     => 'col',
				'valign'   => 'center',
				'children' => array( $image ),
			),
		);
		if ( isset( $s['image_position'] ) && 'left' === $s['image_position'] ) {
			$cols = array_reverse( $cols );
		}
		return self::wrap(
			$s,
			$pal,
			array(
				array(
					'kind'     => 'row',
					'gap'      => 48,
					'children' => $cols,
				),
			),
			array( 'align' => 'left' )
		);
	}

	/**
	 * Image beside text.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_image_text( array $s, array $tokens ) {
		if ( empty( $s['image'] ) ) {
			return self::section_text( $s, $tokens );
		}
		$s['background'] = isset( $s['background'] ) ? $s['background'] : 'light';
		$node            = self::section_hero( array_merge( $s, array( 'eyebrow' => isset( $s['eyebrow'] ) ? $s['eyebrow'] : '' ) ), $tokens );
		$node['type']    = 'image-text';
		// Image-text uses a section heading, not the page h1.
		$node['children'][0]['children'] = array_map(
			static function ( $col ) {
				$col['children'] = array_map(
					static function ( $child ) {
						if ( 'heading' === $child['kind'] ) {
							$child['level'] = 2;
							$child['size']  = 'h2';
						}
						if ( 'text' === $child['kind'] && 'lg' === $child['size'] ) {
							$child['size'] = 'md';
						}
						return $child;
					},
					$col['children']
				);
				return $col;
			},
			$node['children'][0]['children']
		);
		return $node;
	}

	/**
	 * Plain text section.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_text( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'light', $tokens );
		$align = ( isset( $s['align'] ) && 'center' === $s['align'] ) ? 'center' : 'left';
		$kids  = self::intro( $s, $pal, $align );
		$btns  = self::buttons( isset( $s['buttons'] ) ? $s['buttons'] : array(), $pal, $align );
		if ( $btns ) {
			$kids[] = $btns;
		}
		return self::wrap(
			$s,
			$pal,
			$kids,
			array(
				'align' => $align,
				'width' => 780,
				'pad'   => 'm',
			)
		);
	}

	/**
	 * Call to action band.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_cta( array $s, array $tokens ) {
		$pal  = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'primary', $tokens );
		$kids = self::intro( $s, $pal, 'center' );
		$btns = self::buttons( isset( $s['buttons'] ) ? $s['buttons'] : array(), $pal, 'center' );
		if ( $btns ) {
			$kids[] = $btns;
		}
		return self::wrap(
			$s,
			$pal,
			$kids,
			array(
				'width' => 860,
				'pad'   => 'm',
			)
		);
	}

	/**
	 * Grid of cards from items.
	 *
	 * @param array    $items   Items.
	 * @param int      $columns Columns.
	 * @param callable $card    Item to child nodes.
	 * @param array    $pal     Palette.
	 * @param bool     $boxed   Draw cards.
	 * @return array
	 */
	private static function grid( array $items, $columns, callable $card, array $pal, $boxed = true ) {
		$items   = array_values( array_filter( $items, 'is_array' ) );
		$columns = max( 1, min( 6, (int) $columns ) );
		$rows    = array();
		foreach ( array_chunk( $items, $columns ) as $chunk ) {
			$cols = array();
			foreach ( $chunk as $item ) {
				$cols[] = array(
					'kind'      => 'col',
					'card'      => $boxed,
					'highlight' => ! empty( $item['highlight'] ),
					'bg'        => $pal['card'],
					'border'    => $pal['border'],
					'align'     => 'left',
					'children'  => array_values( array_filter( call_user_func( $card, $item ) ) ),
				);
			}
			while ( count( $cols ) < $columns && count( $items ) > $columns ) {
				$cols[] = array(
					'kind'     => 'col',
					'children' => array(),
				);
			}
			$rows[] = array(
				'kind'     => 'row',
				'gap'      => 24,
				'children' => $cols,
			);
		}
		return $rows;
	}

	/**
	 * Feature cards.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_features( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'light', $tokens );
		$items = isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array();
		$cols  = isset( $s['columns'] ) ? (int) $s['columns'] : min( 3, max( 1, count( $items ) ) );
		$kids  = self::intro( $s, $pal, 'center' );
		$card  = static function ( $item ) use ( $pal ) {
			$title = isset( $item['title'] ) ? BuildWire_Util::inline( $item['title'] ) : '';
			$icon  = isset( $item['icon'] ) ? sanitize_text_field( $item['icon'] ) : '';
			return array(
				'' !== $icon ? array(
					'kind'  => 'text',
					'html'  => esc_html( $icon ),
					'size'  => 'xl',
					'color' => $pal['heading'],
					'align' => 'left',
				) : null,
				'' !== $title ? array(
					'kind'  => 'heading',
					'text'  => $title,
					'level' => 3,
					'size'  => 'h3',
					'color' => $pal['heading'],
					'align' => 'left',
				) : null,
				! empty( $item['text'] ) ? self::text_node( $item['text'], 'md', $pal['text'], 'left' ) : null,
			);
		};
		return self::wrap( $s, $pal, array_merge( $kids, self::grid( $items, $cols, $card, $pal ) ) );
	}

	/**
	 * Questions and answers.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_faq( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'light', $tokens );
		$kids  = self::intro( $s, $pal, 'center' );
		$items = array();
		foreach ( isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array() as $item ) {
			$q = isset( $item['question'] ) ? $item['question'] : ( isset( $item['title'] ) ? $item['title'] : '' );
			$a = isset( $item['answer'] ) ? $item['answer'] : ( isset( $item['text'] ) ? $item['text'] : '' );
			if ( '' === trim( (string) $q ) ) {
				continue;
			}
			$items[] = array(
				'q' => sanitize_text_field( $q ),
				'a' => BuildWire_Util::rich( $a ),
			);
		}
		$faq = array(
			'kind'    => 'faq',
			'items'   => $items,
			'palette' => $pal,
		);
		if ( isset( $s['layout'] ) && 'split' === $s['layout'] ) {
			$intro = self::intro( $s, $pal, 'left' );
			return self::wrap(
				$s,
				$pal,
				array(
					array(
						'kind'     => 'row',
						'gap'      => 48,
						'children' => array(
							array(
								'kind'     => 'col',
								'align'    => 'left',
								'children' => $intro,
							),
							array(
								'kind'     => 'col',
								'children' => array( $faq ),
							),
						),
					),
				),
				array( 'align' => 'left' )
			);
		}
		$kids[] = $faq;
		return self::wrap(
			$s,
			$pal,
			$kids,
			array( 'width' => 860 )
		);
	}

	/**
	 * Testimonials.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_testimonials( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'surface', $tokens );
		$items = isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array();
		$cols  = isset( $s['columns'] ) ? (int) $s['columns'] : min( 3, max( 1, count( $items ) ) );
		$card  = static function ( $item ) use ( $pal ) {
			$name = isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : '';
			$role = isset( $item['role'] ) ? sanitize_text_field( $item['role'] ) : '';
			return array(
				array(
					'kind'  => 'text',
					'html'  => '<p>&ldquo;' . BuildWire_Util::inline( isset( $item['quote'] ) ? $item['quote'] : ( isset( $item['text'] ) ? $item['text'] : '' ) ) . '&rdquo;</p>',
					'size'  => 'md',
					'color' => $pal['text'],
					'align' => 'left',
				),
				'' !== $name ? array(
					'kind'   => 'text',
					'html'   => '<p><strong>' . esc_html( $name ) . '</strong>' . ( '' !== $role ? '<br>' . esc_html( $role ) : '' ) . '</p>',
					'size'   => 'sm',
					'color'  => $pal['muted'],
					'align'  => 'left',
				) : null,
			);
		};
		return self::wrap( $s, $pal, array_merge( self::intro( $s, $pal, 'center' ), self::grid( $items, $cols, $card, $pal ) ) );
	}

	/**
	 * Pricing table.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_pricing( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'light', $tokens );
		$items = isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array();
		$cols  = isset( $s['columns'] ) ? (int) $s['columns'] : min( 4, max( 1, count( $items ) ) );
		$card  = static function ( $item ) use ( $pal ) {
			$price  = isset( $item['price'] ) ? sanitize_text_field( $item['price'] ) : '';
			$period = isset( $item['period'] ) ? sanitize_text_field( $item['period'] ) : '';
			$feats  = isset( $item['features'] ) && is_array( $item['features'] ) ? array_map( 'sanitize_text_field', $item['features'] ) : array();
			$button = isset( $item['button'] ) && is_array( $item['button'] ) ? array( array_merge( $item['button'], array( 'style' => ! empty( $item['highlight'] ) ? 'primary' : 'secondary' ) ) ) : array();
			return array(
				! empty( $item['title'] ) ? array(
					'kind'  => 'heading',
					'text'  => BuildWire_Util::inline( $item['title'] ),
					'level' => 3,
					'size'  => 'h3',
					'color' => $pal['heading'],
					'align' => 'left',
				) : null,
				'' !== $price ? array(
					'kind'  => 'heading',
					'text'  => esc_html( $price ) . ( '' !== $period ? ' <span>' . esc_html( $period ) . '</span>' : '' ),
					'level' => 4,
					'size'  => 'price',
					'color' => $pal['heading'],
					'align' => 'left',
				) : null,
				! empty( $item['text'] ) ? self::text_node( $item['text'], 'sm', $pal['muted'], 'left' ) : null,
				$feats ? array(
					'kind'  => 'list',
					'items' => array_values( array_filter( $feats ) ),
					'color' => $pal['text'],
				) : null,
				self::buttons( $button, $pal, 'left' ),
			);
		};
		return self::wrap( $s, $pal, array_merge( self::intro( $s, $pal, 'center' ), self::grid( $items, $cols, $card, $pal ) ) );
	}

	/**
	 * Numbers band.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_stats( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'dark', $tokens );
		$items = isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array();
		$cols  = isset( $s['columns'] ) ? (int) $s['columns'] : min( 6, max( 1, count( $items ) ) );
		$card  = static function ( $item ) use ( $pal ) {
			return array(
				array(
					'kind'  => 'heading',
					'text'  => esc_html( isset( $item['value'] ) ? $item['value'] : ( isset( $item['title'] ) ? $item['title'] : '' ) ),
					'level' => 3,
					'size'  => 'stat',
					'color' => $pal['heading'],
					'align' => 'center',
				),
				array(
					'kind'  => 'text',
					'html'  => esc_html( isset( $item['label'] ) ? $item['label'] : ( isset( $item['text'] ) ? $item['text'] : '' ) ),
					'size'  => 'sm',
					'color' => $pal['muted'],
					'align' => 'center',
				),
			);
		};
		$rows = self::grid( $items, $cols, $card, $pal, false );
		foreach ( $rows as &$row ) {
			foreach ( $row['children'] as &$col ) {
				$col['align'] = 'center';
			}
			unset( $col );
		}
		unset( $row );
		return self::wrap( $s, $pal, array_merge( self::intro( $s, $pal, 'center' ), $rows ), array( 'pad' => 'm' ) );
	}

	/**
	 * Image gallery.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_gallery( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'light', $tokens );
		$items = array();
		foreach ( isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array() as $item ) {
			$img = self::image( isset( $item['image'] ) ? $item['image'] : $item );
			if ( $img ) {
				$items[] = array( 'img' => $img );
			}
		}
		$cols = isset( $s['columns'] ) ? (int) $s['columns'] : min( 3, max( 1, count( $items ) ) );
		$card = static function ( $item ) {
			return array( $item['img'] );
		};
		return self::wrap( $s, $pal, array_merge( self::intro( $s, $pal, 'center' ), self::grid( $items, $cols, $card, $pal, false ) ) );
	}

	/**
	 * Contact details.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_contact( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'surface', $tokens );
		$lines = array();
		foreach ( isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array() as $item ) {
			$label = isset( $item['label'] ) ? sanitize_text_field( $item['label'] ) : '';
			$value = isset( $item['value'] ) ? sanitize_text_field( $item['value'] ) : '';
			$url   = isset( $item['url'] ) ? BuildWire_Util::url( $item['url'] ) : '';
			if ( '' === $value ) {
				continue;
			}
			$val     = '' !== $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $value ) . '</a>' : esc_html( $value );
			$lines[] = '<p>' . ( '' !== $label ? '<strong>' . esc_html( $label ) . ':</strong> ' : '' ) . $val . '</p>';
		}
		$kids = self::intro( $s, $pal, 'center' );
		if ( $lines ) {
			$kids[] = array(
				'kind'  => 'text',
				'html'  => implode( '', $lines ),
				'size'  => 'md',
				'color' => $pal['text'],
				'align' => 'center',
			);
		}
		$btns = self::buttons( isset( $s['buttons'] ) ? $s['buttons'] : array(), $pal, 'center' );
		if ( $btns ) {
			$kids[] = $btns;
		}
		return self::wrap( $s, $pal, $kids, array( 'width' => 780 ) );
	}

	/**
	 * Numbered process steps.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_process( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'light', $tokens );
		$items = array_values( array_filter( isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array(), 'is_array' ) );
		$cols  = isset( $s['columns'] ) ? (int) $s['columns'] : min( 4, max( 1, count( $items ) ) );
		$total = count( $items );
		foreach ( $items as $i => &$item ) {
			$item['_n']    = $i + 1;
			$item['_last'] = $i === $total - 1;
		}
		unset( $item );
		$card = static function ( $item ) use ( $pal ) {
			return array(
				array(
					'kind'   => 'text',
					'html'   => sprintf( '%02d', $item['_n'] ) . ( $item['_last'] ? '' : ' &rarr;' ),
					'size'   => 'sm',
					'color'  => $pal['accent'],
					'weight' => '700',
					'upper'  => true,
					'align'  => 'left',
				),
				! empty( $item['title'] ) ? array(
					'kind'  => 'heading',
					'text'  => BuildWire_Util::inline( $item['title'] ),
					'level' => 3,
					'size'  => 'h3',
					'color' => $pal['heading'],
					'align' => 'left',
				) : null,
				! empty( $item['text'] ) ? self::text_node( $item['text'], 'md', $pal['text'], 'left' ) : null,
			);
		};
		return self::wrap( $s, $pal, array_merge( self::intro( $s, $pal, 'center' ), self::grid( $items, $cols, $card, $pal, false ) ) );
	}

	/**
	 * Numbered service rows.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_services( array $s, array $tokens ) {
		$pal  = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'light', $tokens );
		$kids = self::intro( $s, $pal, 'center' );
		foreach ( array_values( array_filter( isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array(), 'is_array' ) ) as $i => $item ) {
			$right = array();
			if ( ! empty( $item['text'] ) ) {
				$right[] = self::text_node( $item['text'], 'md', $pal['text'], 'left' );
			}
			$btn = isset( $item['button'] ) && is_array( $item['button'] ) ? self::buttons( array( array_merge( $item['button'], array( 'style' => 'secondary' ) ) ), $pal, 'left' ) : null;
			if ( $btn ) {
				$right[] = $btn;
			}
			$kids[] = array(
				'kind'     => 'row',
				'gap'      => 32,
				'children' => array(
					array(
						'kind'     => 'col',
						'align'    => 'left',
						'children' => array(
							array(
								'kind'   => 'text',
								'html'   => sprintf( '%02d', $i + 1 ),
								'size'   => 'sm',
								'color'  => $pal['muted'],
								'weight' => '700',
								'align'  => 'left',
							),
							array(
								'kind'  => 'heading',
								'text'  => BuildWire_Util::inline( isset( $item['title'] ) ? $item['title'] : '' ),
								'level' => 3,
								'size'  => 'h3',
								'color' => $pal['heading'],
								'align' => 'left',
							),
						),
					),
					array(
						'kind'     => 'col',
						'align'    => 'left',
						'children' => $right,
					),
				),
			);
		}
		return self::wrap( $s, $pal, $kids, array( 'align' => 'left' ) );
	}

	/**
	 * Logo row.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_logos( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'light', $tokens );
		$items = array();
		foreach ( isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array() as $item ) {
			$img = self::image( isset( $item['image'] ) ? $item['image'] : $item );
			if ( $img ) {
				$img['logo'] = true;
				$items[]     = array( 'img' => $img );
			}
		}
		$cols = isset( $s['columns'] ) ? (int) $s['columns'] : min( 6, max( 1, count( $items ) ) );
		$card = static function ( $item ) {
			return array( $item['img'] );
		};
		$rows = self::grid( $items, $cols, $card, $pal, false );
		foreach ( $rows as &$row ) {
			foreach ( $row['children'] as &$col ) {
				$col['align']  = 'center';
				$col['valign'] = 'center';
			}
			unset( $col );
		}
		unset( $row );
		return self::wrap( $s, $pal, array_merge( self::intro( $s, $pal, 'center' ), $rows ), array( 'pad' => 'm' ) );
	}

	/**
	 * Brand node: logo image or name text.
	 *
	 * @param mixed $brand Brand input.
	 * @param array $pal   Palette.
	 * @return array|null
	 */
	private static function brand( $brand, array $pal ) {
		if ( ! is_array( $brand ) ) {
			return null;
		}
		$img = self::image( isset( $brand['image'] ) ? $brand['image'] : null );
		if ( $img ) {
			$img['max'] = 160;
			$img['logo'] = true;
			if ( '' === $img['alt'] && ! empty( $brand['text'] ) ) {
				$img['alt'] = sanitize_text_field( $brand['text'] );
			}
			return $img;
		}
		if ( empty( $brand['text'] ) ) {
			return null;
		}
		return array(
			'kind'   => 'text',
			'html'   => esc_html( $brand['text'] ),
			'size'   => 'lg',
			'weight' => '700',
			'color'  => $pal['heading'],
			'align'  => 'left',
		);
	}

	/**
	 * Inline links joined into one line.
	 *
	 * @param array  $links Links with label and url.
	 * @param string $sep   Separator.
	 * @return string
	 */
	private static function link_line( array $links, $sep ) {
		$out = array();
		foreach ( $links as $link ) {
			if ( ! is_array( $link ) ) {
				continue;
			}
			$label = isset( $link['label'] ) ? $link['label'] : ( isset( $link['title'] ) ? $link['title'] : '' );
			if ( '' === trim( (string) $label ) ) {
				continue;
			}
			$out[] = '<a href="' . esc_url( BuildWire_Util::url( isset( $link['url'] ) ? $link['url'] : '#' ) ) . '">' . esc_html( $label ) . '</a>';
		}
		return implode( $sep, $out );
	}

	/**
	 * Site header: brand left, links and buttons right.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_header( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'light', $tokens );
		$right = array();
		$links = self::link_line( isset( $s['items'] ) && is_array( $s['items'] ) ? $s['items'] : array(), ' &nbsp;&nbsp;&nbsp; ' );
		if ( '' !== $links ) {
			$right[] = array(
				'kind'  => 'text',
				'html'  => $links,
				'size'  => 'sm',
				'color' => $pal['text'],
				'align' => 'right',
			);
		}
		$btns = self::buttons( isset( $s['buttons'] ) ? $s['buttons'] : array(), $pal, 'right' );
		if ( $btns ) {
			$right[] = $btns;
		}
		$node = self::wrap(
			$s,
			$pal,
			array(
				array(
					'kind'     => 'row',
					'gap'      => 24,
					'children' => array(
						array(
							'kind'     => 'col',
							'align'    => 'left',
							'valign'   => 'center',
							'children' => array_filter( array( self::brand( isset( $s['brand'] ) ? $s['brand'] : array( 'text' => get_bloginfo( 'name' ) ), $pal ) ) ),
						),
						array(
							'kind'     => 'col',
							'align'    => 'right',
							'valign'   => 'center',
							'children' => $right,
						),
					),
				),
			),
			array(
				'align' => 'left',
				'pad'   => 'px:18:14:18',
				'tag'   => 'header',
			)
		);
		return $node;
	}

	/**
	 * Site footer: brand and text, link columns, closing note.
	 *
	 * @param array $s      Section.
	 * @param array $tokens Tokens.
	 * @return array
	 */
	private static function section_footer( array $s, array $tokens ) {
		$pal   = self::palette( isset( $s['background'] ) ? $s['background'] : '', 'surface', $tokens );
		$first = array_filter(
			array(
				self::brand( isset( $s['brand'] ) ? $s['brand'] : array( 'text' => get_bloginfo( 'name' ) ), $pal ),
				! empty( $s['text'] ) ? self::text_node( $s['text'], 'sm', $pal['muted'], 'left' ) : null,
			)
		);
		$cols  = array(
			array(
				'kind'     => 'col',
				'align'    => 'left',
				'children' => array_values( $first ),
			),
		);
		foreach ( array_slice( isset( $s['items'] ) && is_array( $s['items'] ) ? array_values( array_filter( $s['items'], 'is_array' ) ) : array(), 0, 4 ) as $item ) {
			$links  = self::link_line( isset( $item['links'] ) && is_array( $item['links'] ) ? $item['links'] : array(), '<br>' );
			$cols[] = array(
				'kind'     => 'col',
				'align'    => 'left',
				'children' => array_values(
					array_filter(
						array(
							! empty( $item['title'] ) ? array(
								'kind'   => 'text',
								'html'   => esc_html( $item['title'] ),
								'size'   => 'sm',
								'weight' => '700',
								'color'  => $pal['heading'],
								'align'  => 'left',
							) : null,
							'' !== $links ? array(
								'kind'  => 'text',
								'html'  => '<p>' . $links . '</p>',
								'size'  => 'sm',
								'color' => $pal['text'],
								'align' => 'left',
							) : null,
						)
					)
				),
			);
		}
		$kids = array(
			array(
				'kind'     => 'row',
				'gap'      => 32,
				'children' => $cols,
			),
		);
		if ( ! empty( $s['note'] ) ) {
			$kids[] = array(
				'kind'  => 'text',
				'html'  => BuildWire_Util::inline( $s['note'] ),
				'size'  => 'sm',
				'color' => $pal['muted'],
				'align' => 'left',
			);
		}
		return self::wrap(
			$s,
			$pal,
			$kids,
			array(
				'align' => 'left',
				'pad'   => 'm',
				'tag'   => 'footer',
			)
		);
	}

	/**
	 * Type scale in px: desktop and mobile.
	 *
	 * @param string $size Size key.
	 * @return array{0:int,1:int,2:string}
	 */
	public static function scale( $size ) {
		if ( 0 === strpos( (string) $size, 'px:' ) ) {
			$parts = explode( ':', $size );
			return array( (int) $parts[1], (int) $parts[2], isset( $parts[3] ) && '' !== $parts[3] ? $parts[3] : '400' );
		}
		$map = array(
			'display' => array( 52, 36, '800' ),
			'h2'      => array( 38, 28, '700' ),
			'h3'      => array( 22, 20, '700' ),
			'price'   => array( 36, 30, '800' ),
			'stat'    => array( 44, 34, '800' ),
			'xl'      => array( 32, 28, '400' ),
			'lg'      => array( 20, 18, '400' ),
			'md'      => array( 17, 16, '400' ),
			'sm'      => array( 14, 14, '400' ),
		);
		return isset( $map[ $size ] ) ? $map[ $size ] : $map['md'];
	}

	/**
	 * Section padding in px: desktop and mobile.
	 *
	 * @param string $pad Padding key.
	 * @return array{0:int,1:int}
	 */
	public static function padding( $pad ) {
		if ( 0 === strpos( (string) $pad, 'px:' ) ) {
			$parts = explode( ':', $pad );
			return array( (int) $parts[1], (int) $parts[2], (int) $parts[3] );
		}
		return 'm' === $pad ? array( 72, 48, 72 ) : array( 96, 64, 96 );
	}

	/**
	 * Is a size key a display size (tight line height).
	 *
	 * @param string $size Size key.
	 * @return bool
	 */
	public static function is_display( $size ) {
		if ( 0 === strpos( (string) $size, 'px:' ) ) {
			return self::scale( $size )[0] >= 28;
		}
		return in_array( $size, array( 'display', 'h2', 'price', 'stat' ), true );
	}
}
