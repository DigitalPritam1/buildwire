<?php
/**
 * Emits block editor markup from the neutral tree, in three dialects: core blocks,
 * Kadence Blocks rows and columns, or GenerateBlocks 2 elements.
 *
 * Markup mirrors what the block editor's own save functions produce, so pages open
 * without "invalid block" warnings. WordPress core serializes the final markup.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Neutral tree to serialized blocks.
 */
final class BuildWire_Emitter_Blocks {

	/**
	 * Dialect: core, kadence or generateblocks.
	 *
	 * @var string
	 */
	private $dialect;

	/**
	 * Page CSS this layout needs (gradients).
	 *
	 * @var string
	 */
	public $extra_css = '';

	/**
	 * Constructor.
	 *
	 * @param string $dialect Dialect.
	 */
	public function __construct( $dialect = 'core' ) {
		$this->dialect = in_array( $dialect, array( 'core', 'kadence', 'generateblocks' ), true ) ? $dialect : 'core';
	}

	/**
	 * Emit sections as serialized block markup.
	 *
	 * @param array $sections Section nodes.
	 * @return string
	 */
	public function emit( array $sections ) {
		$blocks = array();
		foreach ( $sections as $section ) {
			$blocks[] = $this->section( $section );
		}
		return self::serialize( $blocks );
	}

	/**
	 * Serialize parsed blocks with editor-style line breaks.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return string
	 */
	public static function serialize( array $blocks ) {
		return implode( "\n\n", array_map( 'serialize_block', $blocks ) );
	}

	/**
	 * Parsed block array.
	 *
	 * @param string $name   Block name.
	 * @param array  $attrs  Attributes.
	 * @param string $open   Markup before inner blocks.
	 * @param array  $inner  Inner blocks.
	 * @param string $close  Markup after inner blocks.
	 * @return array
	 */
	public static function block( $name, array $attrs, $open = '', array $inner = array(), $close = '' ) {
		$content = array();
		if ( ! $inner ) {
			$html    = $open . $close;
			$content = '' === $html ? array() : array( "\n" . $html . "\n" );
		} else {
			$content[] = '' === $open ? "\n" : "\n" . $open;
			foreach ( $inner as $i => $unused ) {
				if ( $i > 0 ) {
					$content[] = "\n\n";
				}
				$content[] = null;
			}
			$content[] = '' === $close ? "\n" : $close . "\n";
		}
		return array(
			'blockName'    => $name,
			'attrs'        => $attrs,
			'innerBlocks'  => $inner,
			'innerHTML'    => implode( '', array_filter( $content, 'is_string' ) ),
			'innerContent' => $content,
		);
	}

	/**
	 * Build a style attribute string.
	 *
	 * @param array $rules CSS property => value, empty values skipped.
	 * @return string
	 */
	private static function style_attr( array $rules ) {
		$parts = array();
		foreach ( $rules as $prop => $value ) {
			if ( '' !== (string) $value ) {
				$parts[] = $prop . ':' . $value;
			}
		}
		return $parts ? ' style="' . esc_attr( implode( ';', $parts ) ) . '"' : '';
	}

	/**
	 * Class attribute string.
	 *
	 * @param array $classes Class names, empty ones skipped.
	 * @return string
	 */
	private static function class_attr( array $classes ) {
		return ' class="' . esc_attr( implode( ' ', array_filter( $classes ) ) ) . '"';
	}

	/**
	 * Fluid font size between mobile and desktop sizes.
	 *
	 * @param string $size Size key.
	 * @return string
	 */
	private static function font_size( $size ) {
		$scale = BuildWire_Composer::scale( $size );
		if ( $scale[0] === $scale[1] ) {
			return $scale[0] . 'px';
		}
		return sprintf( 'clamp(%1$dpx, %2$svw, %3$dpx)', $scale[1], rtrim( rtrim( number_format( $scale[0] / 12, 2, '.', '' ), '0' ), '.' ), $scale[0] );
	}

	/**
	 * Preset slug for a font BuildWire serves, so blocks can use it without inline CSS.
	 *
	 * @param string $font Font family.
	 * @return string Empty when the font is not a BuildWire font.
	 */
	private static function font_slug( $font ) {
		foreach ( BuildWire_Fonts::families() as $family ) {
			if ( 0 === strcasecmp( $family, (string) $font ) ) {
				return 'buildwire-' . sanitize_title( $family );
			}
		}
		return '';
	}

	/**
	 * Section wrapper in the chosen dialect.
	 *
	 * @param array $node Section node.
	 * @return array
	 */
	private function section( array $node ) {
		$inner = array();
		foreach ( $node['children'] as $child ) {
			foreach ( $this->node( $child ) as $block ) {
				$inner[] = $block;
			}
		}
		$pad   = BuildWire_Composer::padding( $node['pad'] );
		$pal   = $node['palette'];
		$width = isset( $node['width'] ) ? (int) $node['width'] : 1200;

		if ( 'kadence' === $this->dialect ) {
			$attrs = array(
				'uniqueID'        => '_bw' . BuildWire_Util::hex_id( 6 ),
				'columns'         => 1,
				'colLayout'       => 'equal',
				'align'           => 'full',
				'maxWidth'        => $width > 0 ? $width : 3000,
				'inheritMaxWidth' => false,
				'padding'         => array( $pad[0], 24, $pad[2], 24 ),
				'mobilePadding'   => array( $pad[1], 20, $pad[1], 20 ),
			);
			if ( '' !== $pal['bg'] ) {
				$attrs['bgColor'] = $pal['bg'];
			}
			if ( '' !== $node['anchor'] ) {
				$attrs['anchor'] = $node['anchor'];
			}
			if ( isset( $node['tag'] ) && in_array( $node['tag'], array( 'header', 'footer', 'section' ), true ) ) {
				$attrs['htmlTag'] = $node['tag'];
			}
			if ( ! empty( $node['gradient'] ) ) {
				$attrs['className'] = 'bw-s-' . BuildWire_Util::hex_id( 6 );
				$this->extra_css   .= '.' . $attrs['className'] . '{background-image:' . $node['gradient'] . '}';
			}
			$column = $this->kadence_column( array( 'textAlign' => array( $node['align'], '', '' ) ), $inner );
			return self::block( 'kadence/rowlayout', $attrs, '', array( $column ), '' );
		}

		if ( 'generateblocks' === $this->dialect ) {
			$box_styles = array(
				'maxWidth'      => $width > 0 ? $width . 'px' : '100%',
				'marginLeft'    => 'auto',
				'marginRight'   => 'auto',
				'display'       => 'flex',
				'flexDirection' => 'column',
				'rowGap'        => ( isset( $node['gap'] ) ? (int) $node['gap'] : 20 ) . 'px',
				'alignItems'    => 'center' === $node['align'] ? 'center' : 'stretch',
			);
			$box        = $this->gb( 'element', 'div', $box_styles, $inner );
			$styles     = array(
				'paddingTop'    => $pad[0] . 'px',
				'paddingRight'  => '24px',
				'paddingBottom' => $pad[2] . 'px',
				'paddingLeft'   => '24px',
			);
			if ( '' !== $pal['bg'] ) {
				$styles['backgroundColor'] = $pal['bg'];
			}
			if ( ! empty( $node['gradient'] ) ) {
				$styles['backgroundImage'] = $node['gradient'];
			}
			$styles['@media (max-width:767px)'] = array(
				'paddingTop'    => $pad[1] . 'px',
				'paddingRight'  => '20px',
				'paddingBottom' => $pad[1] . 'px',
				'paddingLeft'   => '20px',
			);
			$html = '' !== $node['anchor'] ? array( 'id' => $node['anchor'] ) : array();
			return $this->gb( 'element', isset( $node['tag'] ) ? $node['tag'] : 'section', $styles, array( $box ), '', $html );
		}

		$style = array(
			'spacing' => array(
				'padding'  => array(
					'top'    => $pad[0] . 'px',
					'right'  => '24px',
					'bottom' => $pad[2] . 'px',
					'left'   => '24px',
				),
				'blockGap' => ( isset( $node['gap'] ) ? (int) $node['gap'] : 20 ) . 'px',
			),
		);
		if ( '' !== $pal['bg'] ) {
			$style['color'] = array( 'background' => $pal['bg'] );
		}
		$tag   = isset( $node['tag'] ) ? $node['tag'] : 'section';
		$attrs = array(
			'tagName' => $tag,
			'align'   => 'full',
			'style'   => $style,
			'layout'  => $width > 0 ? array(
				'type'        => 'constrained',
				'contentSize' => $width . 'px',
			) : array( 'type' => 'default' ),
		);
		if ( '' !== $node['anchor'] ) {
			$attrs['anchor'] = $node['anchor'];
		}
		$extra_class = '';
		if ( ! empty( $node['gradient'] ) ) {
			$extra_class        = 'bw-s-' . BuildWire_Util::hex_id( 6 );
			$attrs['className'] = $extra_class;
			$this->extra_css   .= '.' . $extra_class . '{background-image:' . $node['gradient'] . '}';
		}
		$open = '<' . $tag . self::class_attr( array( 'wp-block-group', 'alignfull', '' !== $pal['bg'] ? 'has-background' : '', $extra_class ) )
			. ( '' !== $node['anchor'] ? ' id="' . esc_attr( $node['anchor'] ) . '"' : '' )
			. self::style_attr(
				array(
					'background-color' => $pal['bg'],
					'padding-top'      => $pad[0] . 'px',
					'padding-right'    => '24px',
					'padding-bottom'   => $pad[2] . 'px',
					'padding-left'     => '24px',
				)
			) . '>';
		return self::block( 'core/group', $attrs, $open, $inner, '</' . $tag . '>' );
	}

	/**
	 * A node as a list of blocks.
	 *
	 * @param array $node Node.
	 * @return array
	 */
	private function node( array $node ) {
		switch ( $node['kind'] ) {
			case 'row':
				return array( $this->row( $node ) );
			case 'col':
				return $this->col_children( $node );
			case 'heading':
				return array( $this->heading( $node ) );
			case 'text':
				return $this->text( $node );
			case 'list':
				return array( $this->items_list( $node ) );
			case 'buttons':
				return array( $this->buttons( $node ) );
			case 'image':
				return array( $this->image( $node ) );
			case 'faq':
				return $this->faq( $node );
		}
		return array();
	}

	/**
	 * Child blocks of a column.
	 *
	 * @param array $node Column node.
	 * @return array
	 */
	private function col_children( array $node ) {
		$out = array();
		foreach ( isset( $node['children'] ) ? $node['children'] : array() as $child ) {
			foreach ( $this->node( $child ) as $block ) {
				$out[] = $block;
			}
		}
		return $out;
	}

	/**
	 * Row of columns.
	 *
	 * @param array $node Row node.
	 * @return array
	 */
	private function row( array $node ) {
		$gap = isset( $node['gap'] ) ? (int) $node['gap'] : 24;
		$cols = $node['children'];

		if ( 'kadence' === $this->dialect ) {
			$inner = array();
			foreach ( $cols as $col ) {
				$inner[] = $this->kadence_column( $this->kadence_card( $col ), $this->col_children( $col ) );
			}
			return self::block(
				'kadence/rowlayout',
				array(
					'uniqueID'          => '_bw' . BuildWire_Util::hex_id( 6 ),
					'columns'           => count( $cols ),
					'colLayout'         => 'equal',
					'padding'           => array( 0, 0, 0, 0 ),
					'columnGutter'      => 'custom',
					'customGutter'      => array( $gap, $gap, $gap ),
					'customRowGutter'   => array( $gap, $gap, $gap ),
					'verticalAlignment' => ( isset( $cols[0]['valign'] ) && 'center' === $cols[0]['valign'] ) ? 'middle' : 'top',
				),
				'',
				$inner,
				''
			);
		}

		if ( 'generateblocks' === $this->dialect ) {
			$inner = array();
			foreach ( $cols as $col ) {
				$inner[] = $this->gb( 'element', 'div', $this->gb_card( $col ), $this->col_children( $col ) );
			}
			return $this->gb(
				'element',
				'div',
				array(
					'display'                  => 'grid',
					'gridTemplateColumns'      => sprintf( 'repeat(%d, minmax(0, 1fr))', max( 1, count( $cols ) ) ),
					'columnGap'                => $gap . 'px',
					'rowGap'                   => $gap . 'px',
					'alignItems'               => ( isset( $cols[0]['valign'] ) && 'center' === $cols[0]['valign'] ) ? 'center' : 'stretch',
					'width'                    => '100%',
					'@media (max-width:767px)' => array( 'gridTemplateColumns' => '1fr' ),
				),
				$inner
			);
		}

		$inner = array();
		foreach ( $cols as $col ) {
			$inner[] = $this->core_column( $col );
		}
		return self::block(
			'core/columns',
			array(
				'style' => array(
					'spacing' => array(
						'blockGap' => array(
							'left' => $gap . 'px',
							'top'  => $gap . 'px',
						),
					),
				),
			),
			'<div class="wp-block-columns">',
			$inner,
			'</div>'
		);
	}

	/**
	 * Core column, optionally a card.
	 *
	 * @param array $node Column node.
	 * @return array
	 */
	private function core_column( array $node ) {
		$attrs   = array();
		$classes = array( 'wp-block-column' );
		$rules   = array();
		if ( isset( $node['valign'] ) && 'center' === $node['valign'] ) {
			$attrs['verticalAlignment'] = 'center';
			$classes[]                  = 'is-vertically-aligned-center';
		}
		if ( ! empty( $node['card'] ) ) {
			$border         = ! empty( $node['highlight'] ) ? BuildWire_Tokens::roles_only()['primary'] : $node['border'];
			$width          = ! empty( $node['highlight'] ) ? '2px' : '1px';
			$attrs['style'] = array(
				'spacing' => array(
					'padding' => array(
						'top'    => '28px',
						'right'  => '28px',
						'bottom' => '28px',
						'left'   => '28px',
					),
				),
				'border'  => array(
					'radius' => '14px',
					'width'  => $width,
					'color'  => $border,
					'style'  => 'solid',
				),
				'color'   => array( 'background' => $node['bg'] ),
			);
			$classes[]      = 'has-border-color';
			$classes[]      = 'has-background';
			$rules          = array(
				'border-color'     => $border,
				'border-style'     => 'solid',
				'border-width'     => $width,
				'border-radius'    => '14px',
				'background-color' => $node['bg'],
				'padding-top'      => '28px',
				'padding-right'    => '28px',
				'padding-bottom'   => '28px',
				'padding-left'     => '28px',
			);
		}
		return self::block( 'core/column', $attrs, '<div' . self::class_attr( $classes ) . self::style_attr( $rules ) . '>', $this->col_children( $node ), '</div>' );
	}

	/**
	 * Kadence column block.
	 *
	 * @param array $attrs Extra attributes.
	 * @param array $inner Inner blocks.
	 * @return array
	 */
	private function kadence_column( array $attrs, array $inner ) {
		$id    = '_bw' . BuildWire_Util::hex_id( 6 );
		$attrs = array_merge( array( 'uniqueID' => $id ), $attrs );
		return self::block( 'kadence/column', $attrs, '<div class="wp-block-kadence-column kadence-column' . esc_attr( $id ) . '"><div class="kt-inside-inner-col">', $inner, '</div></div>' );
	}

	/**
	 * Kadence column card attributes.
	 *
	 * @param array $node Column node.
	 * @return array
	 */
	private function kadence_card( array $node ) {
		$attrs = array();
		if ( isset( $node['align'] ) && in_array( $node['align'], array( 'center', 'right' ), true ) ) {
			$attrs['textAlign'] = array( $node['align'], '', '' );
		}
		if ( empty( $node['card'] ) ) {
			return $attrs;
		}
		$border = ! empty( $node['highlight'] ) ? BuildWire_Tokens::roles_only()['primary'] : $node['border'];
		$width  = ! empty( $node['highlight'] ) ? 2 : 1;
		$side   = array( $border, 'solid', $width );
		return array_merge(
			$attrs,
			array(
				'background'   => $node['bg'],
				'padding'      => array( 28, 28, 28, 28 ),
				'borderRadius' => array( 14, 14, 14, 14 ),
				'borderStyle'  => array(
					array(
						'top'    => $side,
						'right'  => $side,
						'bottom' => $side,
						'left'   => $side,
						'unit'   => 'px',
					),
				),
			)
		);
	}

	/**
	 * GenerateBlocks card styles.
	 *
	 * @param array $node Column node.
	 * @return array
	 */
	private function gb_card( array $node ) {
		$styles = array(
			'display'       => 'flex',
			'flexDirection' => 'column',
			'rowGap'        => '12px',
		);
		if ( isset( $node['valign'] ) && 'center' === $node['valign'] ) {
			$styles['justifyContent'] = 'center';
		}
		if ( isset( $node['align'] ) && 'center' === $node['align'] ) {
			$styles['alignItems'] = 'center';
			$styles['textAlign']  = 'center';
		} elseif ( isset( $node['align'] ) && 'right' === $node['align'] ) {
			$styles['alignItems'] = 'flex-end';
		}
		if ( ! empty( $node['card'] ) ) {
			$styles['paddingTop']      = '28px';
			$styles['paddingRight']    = '28px';
			$styles['paddingBottom']   = '28px';
			$styles['paddingLeft']     = '28px';
			$styles['backgroundColor'] = $node['bg'];
			$styles['borderTopLeftRadius']     = '14px';
			$styles['borderTopRightRadius']    = '14px';
			$styles['borderBottomRightRadius'] = '14px';
			$styles['borderBottomLeftRadius']  = '14px';
			$styles['borderStyle']     = 'solid';
			$styles['borderWidth']     = ! empty( $node['highlight'] ) ? '2px' : '1px';
			$styles['borderColor']     = ! empty( $node['highlight'] ) ? BuildWire_Tokens::roles_only()['primary'] : $node['border'];
		}
		return $styles;
	}

	/**
	 * CSS text from GenerateBlocks style objects.
	 *
	 * @param string $selector Selector.
	 * @param array  $styles   Styles with camelCase keys and nested media queries.
	 * @return string
	 */
	public static function gb_css( $selector, array $styles ) {
		$main  = array();
		$media = '';
		foreach ( $styles as $key => $value ) {
			if ( is_array( $value ) ) {
				$media .= $key . '{' . self::gb_css( $selector, $value ) . '}';
				continue;
			}
			if ( '' === (string) $value ) {
				continue;
			}
			$main[] = strtolower( preg_replace( '/([a-z])([A-Z])/', '$1-$2', $key ) ) . ':' . $value;
		}
		$css = $main ? $selector . '{' . implode( ';', $main ) . '}' : '';
		return $css . $media;
	}

	/**
	 * GenerateBlocks 2 block.
	 *
	 * @param string $type    element, text or media.
	 * @param string $tag     HTML tag.
	 * @param array  $styles  Styles.
	 * @param array  $inner   Inner blocks (element only).
	 * @param string $content Inner HTML (text only).
	 * @param array  $html    Extra HTML attributes.
	 * @return array
	 */
	private function gb( $type, $tag, array $styles, array $inner = array(), $content = '', array $html = array() ) {
		$id    = BuildWire_Util::hex_id( 8 );
		$class = 'text' === $type ? 'gb-text gb-text-' . $id : 'gb-' . $type . '-' . $id;
		$attrs = array(
			'uniqueId' => $id,
			'tagName'  => $tag,
			'styles'   => $styles,
			'css'      => self::gb_css( '.gb-' . $type . '-' . $id, $styles ),
		);
		if ( $html ) {
			$attrs['htmlAttributes'] = $html;
		}
		$extra = '';
		foreach ( $html as $name => $value ) {
			$extra .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		if ( 'media' === $type ) {
			return self::block( 'generateblocks/' . $type, $attrs, '<' . $tag . ' class="' . esc_attr( $class ) . '"' . $extra . '/>' );
		}
		if ( 'text' === $type ) {
			return self::block( 'generateblocks/' . $type, $attrs, '<' . $tag . ' class="' . esc_attr( $class ) . '"' . $extra . '>' . $content . '</' . $tag . '>' );
		}
		return self::block( 'generateblocks/' . $type, $attrs, '<' . $tag . ' class="' . esc_attr( $class ) . '"' . $extra . '>', $inner, '</' . $tag . '>' );
	}

	/**
	 * GenerateBlocks text styles for a size key.
	 *
	 * @param string $size   Size key.
	 * @param string $color  Colour.
	 * @param string $align  Alignment.
	 * @param string $weight Weight.
	 * @return array
	 */
	private function gb_type( $size, $color, $align, $weight = '', $font = '' ) {
		$scale = BuildWire_Composer::scale( $size );
		$out   = array(
			'marginTop'                => '0',
			'marginBottom'             => '0',
			'fontSize'                 => $scale[0] . 'px',
			'fontWeight'               => '' !== $weight ? $weight : $scale[2],
			'lineHeight'               => BuildWire_Composer::is_display( $size ) ? '1.15' : '1.6',
			'color'                    => $color,
			'textAlign'                => in_array( $align, array( 'center', 'right' ), true ) ? $align : 'left',
			'@media (max-width:767px)' => array( 'fontSize' => $scale[1] . 'px' ),
		);
		if ( '' !== $font ) {
			$out = array_merge( array( 'fontFamily' => '"' . str_replace( '"', '', $font ) . '"' ), $out );
		}
		return $out;
	}

	/**
	 * Heading.
	 *
	 * @param array $node Heading node.
	 * @return array
	 */
	private function heading( array $node ) {
		$level = max( 1, min( 6, (int) $node['level'] ) );
		if ( 'generateblocks' === $this->dialect ) {
			$gb_styles = $this->gb_type( $node['size'], $node['color'], $node['align'], '', isset( $node['font'] ) ? $node['font'] : '' );
			if ( ! empty( $node['ls'] ) ) {
				$gb_styles['letterSpacing'] = $node['ls'];
			}
			return $this->gb( 'text', 'h' . $level, $gb_styles, array(), $node['text'] );
		}
		$scale = BuildWire_Composer::scale( $node['size'] );
		$lh    = BuildWire_Composer::is_display( $node['size'] ) ? '1.15' : '1.4';
		$typo  = array(
			'fontSize'   => self::font_size( $node['size'] ),
			'fontWeight' => $scale[2],
			'lineHeight' => $lh,
		);
		$attrs = array();
		if ( 2 !== $level ) {
			$attrs['level'] = $level;
		}
		$classes = array( 'wp-block-heading', 'has-text-color' );
		if ( in_array( $node['align'], array( 'center', 'right' ), true ) ) {
			$typo['textAlign'] = $node['align'];
			$classes[]         = 'has-text-align-' . $node['align'];
		}
		if ( ! empty( $node['ls'] ) ) {
			$typo['letterSpacing'] = $node['ls'];
		}
		$attrs['style'] = array(
			'typography' => $typo,
			'color'      => array( 'text' => $node['color'] ),
		);
		$slug = ! empty( $node['font'] ) ? self::font_slug( $node['font'] ) : '';
		if ( '' !== $slug ) {
			$attrs['fontFamily'] = $slug;
			$classes[]           = 'has-' . $slug . '-font-family';
		}
		$open = '<h' . $level . self::class_attr( $classes ) . self::style_attr(
			array(
				'color'          => $node['color'],
				'font-size'      => $typo['fontSize'],
				'font-weight'    => $typo['fontWeight'],
				'letter-spacing' => ! empty( $node['ls'] ) ? $node['ls'] : '',
				'line-height'    => $typo['lineHeight'],
			)
		) . '>';
		return self::block( 'core/heading', $attrs, $open . $node['text'] . '</h' . $level . '>' );
	}

	/**
	 * Paragraphs and lists from rich text.
	 *
	 * @param array $node Text node.
	 * @return array
	 */
	private function text( array $node ) {
		$out = array();
		foreach ( self::split_rich( $node['html'] ) as $part ) {
			if ( 'list' === $part['type'] ) {
				$out[] = $this->items_list(
					array(
						'items'   => $part['items'],
						'color'   => $node['color'],
						'ordered' => $part['ordered'],
						'raw'     => true,
					)
				);
				continue;
			}
			$out[] = $this->paragraph( $part['html'], $node );
		}
		return $out;
	}

	/**
	 * Split rich HTML into paragraphs and lists.
	 *
	 * @param string $html HTML.
	 * @return array
	 */
	private static function split_rich( $html ) {
		$parts = array();
		$html  = trim( (string) $html );
		if ( preg_match_all( '#<(ul|ol)[^>]*>(.*?)</\1>|<p[^>]*>(.*?)</p>#is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				if ( ! empty( $m[1] ) ) {
					preg_match_all( '#<li[^>]*>(.*?)</li>#is', $m[2], $li );
					$parts[] = array(
						'type'    => 'list',
						'ordered' => 'ol' === strtolower( $m[1] ),
						'items'   => array_map(
							static function ( $item ) {
								return trim( wp_kses( $item, BuildWire_Util::inline_html() ) );
							},
							$li[1]
						),
					);
				} else {
					$parts[] = array(
						'type' => 'p',
						'html' => trim( wp_kses( $m[3], BuildWire_Util::inline_html() ) ),
					);
				}
			}
		}
		if ( ! $parts ) {
			$parts[] = array(
				'type' => 'p',
				'html' => trim( wp_kses( $html, BuildWire_Util::inline_html() ) ),
			);
		}
		return $parts;
	}

	/**
	 * One paragraph.
	 *
	 * @param string $html Inline HTML.
	 * @param array  $node Text node.
	 * @return array
	 */
	private function paragraph( $html, array $node ) {
		$weight = isset( $node['weight'] ) ? $node['weight'] : '';
		if ( 'generateblocks' === $this->dialect ) {
			$styles = $this->gb_type( $node['size'], $node['color'], $node['align'], $weight, isset( $node['font'] ) ? $node['font'] : '' );
			if ( ! empty( $node['upper'] ) ) {
				$styles['textTransform'] = 'uppercase';
				$styles['letterSpacing'] = '1.5px';
			}
			return $this->gb( 'text', 'p', $styles, array(), $html );
		}
		$scale = BuildWire_Composer::scale( $node['size'] );
		$typo  = array( 'fontSize' => self::font_size( $node['size'] ) );
		$rules = array(
			'color'     => $node['color'],
			'font-size' => $typo['fontSize'],
		);
		if ( '' !== $weight ) {
			$typo['fontWeight']   = $weight;
			$rules['font-weight'] = $weight;
		}
		if ( ! empty( $node['upper'] ) ) {
			$typo['letterSpacing']    = '1.5px';
			$typo['textTransform']    = 'uppercase';
			$rules['letter-spacing']  = '1.5px';
			$rules['text-transform']  = 'uppercase';
		}
		$classes = array( 'has-text-color' );
		if ( in_array( $node['align'], array( 'center', 'right' ), true ) ) {
			$typo['textAlign'] = $node['align'];
			$classes[]         = 'has-text-align-' . $node['align'];
		}
		$attrs = array(
			'style' => array(
				'typography' => $typo,
				'color'      => array( 'text' => $node['color'] ),
			),
		);
		$slug = ! empty( $node['font'] ) ? self::font_slug( $node['font'] ) : '';
		if ( '' !== $slug ) {
			$attrs['fontFamily'] = $slug;
			$classes[]           = 'has-' . $slug . '-font-family';
		}
		unset( $scale );
		return self::block( 'core/paragraph', $attrs, '<p' . self::class_attr( $classes ) . self::style_attr( $rules ) . '>' . $html . '</p>' );
	}

	/**
	 * Core list.
	 *
	 * @param array $node List node.
	 * @return array
	 */
	private function items_list( array $node ) {
		$items = array();
		foreach ( $node['items'] as $item ) {
			$text    = ! empty( $node['raw'] ) ? $item : esc_html( $item );
			$items[] = self::block( 'core/list-item', array(), '<li>' . $text . '</li>' );
		}
		$attrs = array( 'style' => array( 'color' => array( 'text' => $node['color'] ) ) );
		$tag   = ! empty( $node['ordered'] ) ? 'ol' : 'ul';
		if ( 'ol' === $tag ) {
			$attrs['ordered'] = true;
		}
		return self::block( 'core/list', $attrs, '<' . $tag . ' style="' . esc_attr( 'color:' . $node['color'] ) . '" class="wp-block-list has-text-color">', $items, '</' . $tag . '>' );
	}

	/**
	 * Buttons.
	 *
	 * @param array $node Buttons node.
	 * @return array
	 */
	private function buttons( array $node ) {
		if ( 'generateblocks' === $this->dialect ) {
			$inner = array();
			foreach ( $node['items'] as $item ) {
				$primary = 'primary' === $item['style'];
				$inner[] = $this->gb(
					'text',
					'a',
					array(
						'display'                 => 'inline-flex',
						'paddingTop'              => '14px',
						'paddingRight'            => '26px',
						'paddingBottom'           => '14px',
						'paddingLeft'             => '26px',
						'borderTopLeftRadius'     => ( isset( $node['radius'] ) ? (int) $node['radius'] : 10 ) . 'px',
						'borderTopRightRadius'    => ( isset( $node['radius'] ) ? (int) $node['radius'] : 10 ) . 'px',
						'borderBottomRightRadius' => ( isset( $node['radius'] ) ? (int) $node['radius'] : 10 ) . 'px',
						'borderBottomLeftRadius'  => ( isset( $node['radius'] ) ? (int) $node['radius'] : 10 ) . 'px',
						'borderStyle'             => 'solid',
						'borderWidth'             => '2px',
						'borderColor'             => $primary ? $node['fill'] : $node['outline'],
						'backgroundColor'         => $primary ? $node['fill'] : 'transparent',
						'color'                   => $primary ? $node['on_fill'] : $node['outline'],
						'fontWeight'              => '600',
						'textDecoration'          => 'none',
					),
					array(),
					esc_html( $item['text'] ),
					array( 'href' => $item['url'] )
				);
			}
			return $this->gb(
				'element',
				'div',
				array(
					'display'        => 'flex',
					'flexWrap'       => 'wrap',
					'columnGap'      => '12px',
					'rowGap'         => '12px',
					'paddingTop'     => '8px',
					'justifyContent' => 'center' === $node['align'] ? 'center' : ( 'right' === $node['align'] ? 'flex-end' : 'flex-start' ),
				),
				$inner
			);
		}
		$inner = array();
		foreach ( $node['items'] as $item ) {
			$primary = 'primary' === $item['style'];
			$color   = array( 'text' => $primary ? $node['on_fill'] : $node['outline'] );
			$radius  = ( isset( $node['radius'] ) ? (int) $node['radius'] : 10 ) . 'px';
			$rules   = array(
				'border-radius' => $radius,
				'color'         => $color['text'],
			);
			$classes = array( 'wp-block-button__link', 'has-text-color' );
			if ( $primary ) {
				$color['background']       = $node['fill'];
				$rules['background-color'] = $node['fill'];
				$classes[]                 = 'has-background';
			}
			$classes[] = 'wp-element-button';
			$attrs     = array(
				'style' => array(
					'color'  => $color,
					'border' => array( 'radius' => $radius ),
				),
			);
			$wrap      = 'wp-block-button';
			if ( ! $primary ) {
				$attrs = array_merge( array( 'className' => 'is-style-outline' ), $attrs );
				$wrap .= ' is-style-outline';
			}
			$inner[] = self::block( 'core/button', $attrs, '<div class="' . esc_attr( $wrap ) . '"><a' . self::class_attr( $classes ) . ' href="' . esc_url( $item['url'] ) . '"' . self::style_attr( $rules ) . '>' . esc_html( $item['text'] ) . '</a></div>' );
		}
		return self::block(
			'core/buttons',
			array(
				'style'  => array( 'spacing' => array( 'padding' => array( 'top' => '8px' ) ) ),
				'layout' => array(
					'type'           => 'flex',
					'justifyContent' => in_array( $node['align'], array( 'center', 'right' ), true ) ? $node['align'] : 'left',
				),
			),
			'<div class="wp-block-buttons" style="padding-top:8px">',
			$inner,
			'</div>'
		);
	}

	/**
	 * Image.
	 *
	 * @param array $node Image node.
	 * @return array
	 */
	private function image( array $node ) {
		if ( 'generateblocks' === $this->dialect ) {
			$block = $this->gb(
				'media',
				'img',
				! empty( $node['max'] ) ? array(
					'width'    => (int) $node['max'] . 'px',
					'maxWidth' => '100%',
					'height'   => 'auto',
				) : array(
					'width'                   => '100%',
					'height'                  => 'auto',
					'borderTopLeftRadius'     => '16px',
					'borderTopRightRadius'    => '16px',
					'borderBottomRightRadius' => '16px',
					'borderBottomLeftRadius'  => '16px',
				),
				array(),
				'',
				array(
					'src' => $node['url'],
					'alt' => $node['alt'],
				)
			);
			if ( $node['id'] ) {
				$block['attrs']['mediaId'] = (int) $node['id'];
			}
			return $block;
		}
		$attrs = array();
		if ( $node['id'] ) {
			$attrs['id'] = (int) $node['id'];
		}
		if ( ! empty( $node['max'] ) ) {
			$attrs['width']           = (int) $node['max'] . 'px';
			$attrs['sizeSlug']        = 'medium';
			$attrs['linkDestination'] = 'none';
			$img                      = '<img src="' . esc_url( $node['url'] ) . '" alt="' . esc_attr( $node['alt'] ) . '"' . ( $node['id'] ? ' class="wp-image-' . (int) $node['id'] . '"' : '' ) . ' style="width:' . (int) $node['max'] . 'px;height:auto"/>';
			return self::block( 'core/image', $attrs, '<figure class="wp-block-image size-medium is-resized">' . $img . '</figure>' );
		}
		$attrs['sizeSlug']        = 'large';
		$attrs['linkDestination'] = 'none';
		$attrs['style']           = array( 'border' => array( 'radius' => '16px' ) );
		$img                      = '<img src="' . esc_url( $node['url'] ) . '" alt="' . esc_attr( $node['alt'] ) . '"' . ( $node['id'] ? ' class="wp-image-' . (int) $node['id'] . '"' : '' ) . ' style="border-radius:16px"/>';
		return self::block( 'core/image', $attrs, '<figure class="wp-block-image size-large has-custom-border">' . $img . '</figure>' );
	}

	/**
	 * Questions and answers as details blocks.
	 *
	 * @param array $node FAQ node.
	 * @return array
	 */
	private function faq( array $node ) {
		$pal = $node['palette'];
		$out = array();
		foreach ( $node['items'] as $item ) {
			$answer = array();
			foreach ( self::split_rich( $item['a'] ) as $part ) {
				if ( 'p' === $part['type'] ) {
					$answer[] = self::block( 'core/paragraph', array(), '<p>' . $part['html'] . '</p>' );
				} else {
					$answer[] = $this->items_list(
						array(
							'items'   => $part['items'],
							'color'   => $pal['text'],
							'ordered' => $part['ordered'],
							'raw'     => true,
						)
					);
				}
			}
			$attrs = array(
				'style' => array(
					'spacing' => array(
						'padding' => array(
							'top'    => '20px',
							'right'  => '24px',
							'bottom' => '20px',
							'left'   => '24px',
						),
					),
					'border'  => array(
						'radius' => '12px',
						'width'  => '1px',
						'color'  => $pal['border'],
						'style'  => 'solid',
					),
					'color'   => array(
						'background' => $pal['card'],
						'text'       => $pal['text'],
					),
				),
			);
			$open  = '<details class="wp-block-details has-border-color has-text-color has-background"' . self::style_attr(
				array(
					'border-color'     => $pal['border'],
					'border-style'     => 'solid',
					'border-width'     => '1px',
					'border-radius'    => '12px',
					'color'            => $pal['text'],
					'background-color' => $pal['card'],
					'padding-top'      => '20px',
					'padding-right'    => '24px',
					'padding-bottom'   => '20px',
					'padding-left'     => '24px',
				)
			) . '><summary>' . esc_html( $item['q'] ) . '</summary>';
			$out[] = self::block( 'core/details', $attrs, $open, $answer, '</details>' );
		}
		return $out;
	}
}
