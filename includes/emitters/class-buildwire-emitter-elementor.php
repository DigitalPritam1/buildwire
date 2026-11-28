<?php
/**
 * Emits classic Elementor flexbox containers and core widgets from the neutral tree.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Neutral tree to classic Elementor element data.
 */
final class BuildWire_Emitter_Elementor {

	/**
	 * Hex value to kit global id, so colours stay linked to the site kit.
	 *
	 * @var array
	 */
	private $globals = array();

	/**
	 * Use nested accordion when available.
	 *
	 * @var bool
	 */
	private $nested = false;

	/**
	 * Page CSS this layout needs (gradients), keyed by selector.
	 *
	 * @var string
	 */
	public $extra_css = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$report = BuildWire_Tokens::report();
		if ( ! empty( $report['sources']['elementor_kit']['colors'] ) ) {
			foreach ( $report['sources']['elementor_kit']['colors'] as $color ) {
				if ( $color['value'] && ! isset( $this->globals[ $color['value'] ] ) ) {
					$this->globals[ $color['value'] ] = $color['global'];
				}
			}
		}
		$this->nested = BuildWire_Elementor::widget_exists( 'nested-accordion' ) && BuildWire_Elementor::experiment_active( 'nested-elements' );
	}

	/**
	 * Emit a list of section nodes.
	 *
	 * @param array $sections Section nodes.
	 * @return array Elementor elements.
	 */
	public function emit( array $sections ) {
		$out = array();
		foreach ( $sections as $section ) {
			$out[] = $this->section( $section );
		}
		return $out;
	}

	/**
	 * Px dimension value.
	 *
	 * @param int  $top    Top.
	 * @param int  $right  Right.
	 * @param int  $bottom Bottom.
	 * @param int  $left   Left.
	 * @param bool $linked Linked.
	 * @return array
	 */
	private function dims( $top, $right, $bottom, $left, $linked = false ) {
		return array(
			'unit'     => 'px',
			'top'      => (string) $top,
			'right'    => (string) $right,
			'bottom'   => (string) $bottom,
			'left'     => (string) $left,
			'isLinked' => $linked,
		);
	}

	/**
	 * Px slider value.
	 *
	 * @param float  $size Size.
	 * @param string $unit Unit.
	 * @return array
	 */
	private function size( $size, $unit = 'px' ) {
		return array(
			'unit'  => $unit,
			'size'  => $size,
			'sizes' => array(),
		);
	}

	/**
	 * Gap value.
	 *
	 * @param int $gap Gap in px.
	 * @return array
	 */
	private function gap( $gap ) {
		return array(
			'column'   => (string) $gap,
			'row'      => (string) $gap,
			'isLinked' => true,
			'unit'     => 'px',
			'size'     => $gap,
		);
	}

	/**
	 * Set a colour, linking it to a kit global when the value matches one.
	 *
	 * @param array  $settings Settings, by reference.
	 * @param string $key      Control name.
	 * @param string $value    Colour.
	 */
	private function color( array &$settings, $key, $value ) {
		if ( '' === (string) $value ) {
			return;
		}
		$settings[ $key ] = $value;
		$lower            = strtolower( $value );
		if ( isset( $this->globals[ $lower ] ) ) {
			$settings['__globals__'][ $key ] = $this->globals[ $lower ];
		}
	}

	/**
	 * Base element.
	 *
	 * @param string $el_type  Element type.
	 * @param array  $settings Settings.
	 * @param array  $children Children.
	 * @param bool   $inner    Is inner.
	 * @return array
	 */
	private function element( $el_type, array $settings, array $children = array(), $inner = true ) {
		return array(
			'id'       => BuildWire_Util::hex_id(),
			'elType'   => $el_type,
			'isInner'  => $inner,
			'settings' => $settings,
			'elements' => $children,
		);
	}

	/**
	 * Widget.
	 *
	 * @param string $type     Widget type.
	 * @param array  $settings Settings.
	 * @return array
	 */
	private function widget( $type, array $settings ) {
		$el               = $this->element( 'widget', $settings, array(), false );
		$el['widgetType'] = $type;
		return $el;
	}

	/**
	 * Section container.
	 *
	 * @param array $node Section node.
	 * @return array
	 */
	private function section( array $node ) {
		$pal     = $node['palette'];
		$pad     = BuildWire_Composer::padding( $node['pad'] );
		$width   = isset( $node['width'] ) ? (int) $node['width'] : 1200;
		$center  = 'center' === $node['align'];
		$settings = array(
			'content_width'      => $width > 0 ? 'boxed' : 'full',
			'flex_direction'     => 'column',
			'flex_align_items'   => $center ? 'center' : 'stretch',
			'flex_gap'           => $this->gap( isset( $node['gap'] ) ? (int) $node['gap'] : 20 ),
			'padding'            => $this->dims( $pad[0], 24, $pad[2], 24 ),
			'padding_mobile'     => $this->dims( $pad[1], 20, $pad[1], 20 ),
			'html_tag'           => isset( $node['tag'] ) ? $node['tag'] : 'section',
		);
		if ( $width > 0 ) {
			$settings['boxed_width'] = $this->size( $width );
		}
		if ( '' !== $pal['bg'] ) {
			$settings['background_background'] = 'classic';
			$this->color( $settings, 'background_color', $pal['bg'] );
		}
		if ( '' !== $node['anchor'] ) {
			$settings['_element_id'] = $node['anchor'];
		}
		$children = array();
		foreach ( $node['children'] as $child ) {
			$children[] = $this->node( $child, $node['align'] );
		}
		$el = $this->element( 'container', $settings, $children, false );
		if ( ! empty( $node['gradient'] ) ) {
			$this->extra_css .= '.elementor-element-' . $el['id'] . '{background-image:' . $node['gradient'] . '}';
		}
		return $el;
	}

	/**
	 * Any child node.
	 *
	 * @param array  $node  Node.
	 * @param string $align Inherited alignment.
	 * @return array
	 */
	private function node( array $node, $align ) {
		switch ( $node['kind'] ) {
			case 'row':
				return $this->row( $node );
			case 'col':
				return $this->col( $node, 1 );
			case 'heading':
				return $this->heading( $node );
			case 'text':
				return $this->text( $node );
			case 'list':
				return $this->list_widget( $node );
			case 'buttons':
				return $this->buttons( $node );
			case 'image':
				return $this->image( $node );
			case 'faq':
				return $this->faq( $node );
		}
		return $this->widget( 'spacer', array( 'space' => $this->size( 10 ) ) );
	}

	/**
	 * Row of columns.
	 *
	 * @param array $node Row node.
	 * @return array
	 */
	private function row( array $node ) {
		$count    = max( 1, count( $node['children'] ) );
		$settings = array(
			'content_width'         => 'full',
			'width'                 => $this->size( 100, '%' ),
			'flex_direction'        => 'row',
			'flex_direction_mobile' => 'column',
			'flex_wrap'             => 'nowrap',
			'flex_align_items'      => 'stretch',
			'flex_gap'              => $this->gap( isset( $node['gap'] ) ? (int) $node['gap'] : 24 ),
			'padding'               => $this->dims( 0, 0, 0, 0, true ),
		);
		$cols     = array();
		foreach ( $node['children'] as $col ) {
			$cols[] = $this->col( $col, $count );
		}
		return $this->element( 'container', $settings, $cols );
	}

	/**
	 * Column, optionally drawn as a card.
	 *
	 * @param array $node  Column node.
	 * @param int   $count Columns in the row.
	 * @return array
	 */
	private function col( array $node, $count ) {
		$settings = array(
			'content_width'    => 'full',
			'width'            => $this->size( round( 100 / max( 1, $count ), 2 ), '%' ),
			'width_mobile'     => $this->size( 100, '%' ),
			'flex_direction'   => 'column',
			'flex_gap'         => $this->gap( 12 ),
			'flex_align_items' => ( isset( $node['align'] ) && 'center' === $node['align'] ) ? 'center' : ( ( isset( $node['align'] ) && 'right' === $node['align'] ) ? 'flex-end' : 'stretch' ),
			'padding'          => $this->dims( 0, 0, 0, 0, true ),
		);
		if ( isset( $node['valign'] ) && 'center' === $node['valign'] ) {
			$settings['flex_justify_content'] = 'center';
		}
		if ( ! empty( $node['card'] ) ) {
			$settings['padding']               = $this->dims( 28, 28, 28, 28, true );
			$settings['background_background'] = 'classic';
			$this->color( $settings, 'background_color', $node['bg'] );
			$settings['border_border'] = 'solid';
			$settings['border_width']  = $this->dims( ! empty( $node['highlight'] ) ? 2 : 1, ! empty( $node['highlight'] ) ? 2 : 1, ! empty( $node['highlight'] ) ? 2 : 1, ! empty( $node['highlight'] ) ? 2 : 1, true );
			$this->color( $settings, 'border_color', ! empty( $node['highlight'] ) ? BuildWire_Tokens::roles_only()['primary'] : $node['border'] );
			$settings['border_radius'] = $this->dims( 14, 14, 14, 14, true );
		}
		$children = array();
		foreach ( isset( $node['children'] ) ? $node['children'] : array() as $child ) {
			$children[] = $this->node( $child, isset( $node['align'] ) ? $node['align'] : 'left' );
		}
		return $this->element( 'container', $settings, $children );
	}

	/**
	 * Typography settings for a size key.
	 *
	 * @param string $size   Size key.
	 * @param string $weight Weight override.
	 * @return array
	 */
	private function typo( $size, $weight = '' ) {
		$scale = BuildWire_Composer::scale( $size );
		$out   = array(
			'typography_typography'       => 'custom',
			'typography_font_size'        => $this->size( $scale[0] ),
			'typography_font_size_mobile' => $this->size( $scale[1] ),
			'typography_font_weight'      => '' !== $weight ? $weight : $scale[2],
			'typography_line_height'      => $this->size( BuildWire_Composer::is_display( $size ) ? 1.15 : 1.6, 'em' ),
		);
		return $out;
	}

	/**
	 * Heading widget.
	 *
	 * @param array $node Heading node.
	 * @return array
	 */
	private function heading( array $node ) {
		$settings = array_merge(
			array(
				'title'       => $node['text'],
				'header_size' => 'h' . max( 1, min( 6, (int) $node['level'] ) ),
				'align'       => $node['align'],
			),
			$this->typo( $node['size'] )
		);
		$this->color( $settings, 'title_color', $node['color'] );
		if ( ! empty( $node['font'] ) ) {
			$settings['typography_font_family'] = $node['font'];
		}
		if ( ! empty( $node['ls'] ) && preg_match( '/^(-?[0-9.]+)(em|px)$/', $node['ls'], $m ) ) {
			$settings['typography_letter_spacing'] = $this->size( (float) $m[1], $m[2] );
		}
		return $this->widget( 'heading', $settings );
	}

	/**
	 * Text editor widget.
	 *
	 * @param array $node Text node.
	 * @return array
	 */
	private function text( array $node ) {
		$settings = array_merge(
			array(
				'editor' => $node['html'],
				'align'  => $node['align'],
			),
			$this->typo( $node['size'], isset( $node['weight'] ) ? $node['weight'] : '' )
		);
		if ( ! empty( $node['upper'] ) ) {
			$settings['typography_text_transform'] = 'uppercase';
			$settings['typography_letter_spacing'] = $this->size( 1.5 );
		}
		$this->color( $settings, 'text_color', $node['color'] );
		if ( ! empty( $node['font'] ) ) {
			$settings['typography_font_family'] = $node['font'];
		}
		return $this->widget( 'text-editor', $settings );
	}

	/**
	 * Feature list, as an icon list widget.
	 *
	 * @param array $node List node.
	 * @return array
	 */
	private function list_widget( array $node ) {
		$items = array();
		foreach ( $node['items'] as $item ) {
			$items[] = array(
				'_id'           => BuildWire_Util::hex_id(),
				'text'          => $item,
				'selected_icon' => array(
					'value'   => 'fas fa-check',
					'library' => 'fa-solid',
				),
			);
		}
		$settings = array(
			'icon_list'                 => $items,
			'space_between'             => $this->size( 8 ),
			'icon_size'                 => $this->size( 14 ),
			'icon_typography_typography' => 'custom',
			'icon_typography_font_size' => $this->size( 16 ),
		);
		$this->color( $settings, 'icon_color', BuildWire_Tokens::roles_only()['primary'] );
		$this->color( $settings, 'text_color', $node['color'] );
		return $this->widget( 'icon-list', $settings );
	}

	/**
	 * Button group.
	 *
	 * @param array $node Buttons node.
	 * @return array
	 */
	private function buttons( array $node ) {
		$justify = array(
			'left'   => 'flex-start',
			'center' => 'center',
			'right'  => 'flex-end',
		);
		$wrap    = array(
			'content_width'        => 'full',
			'flex_direction'       => 'row',
			'flex_wrap'            => 'wrap',
			'flex_justify_content' => isset( $justify[ $node['align'] ] ) ? $justify[ $node['align'] ] : 'flex-start',
			'flex_gap'             => $this->gap( 12 ),
			'padding'              => $this->dims( 8, 0, 0, 0 ),
		);
		$buttons = array();
		foreach ( $node['items'] as $item ) {
			$primary  = 'primary' === $item['style'];
			$settings = array(
				'text'                   => $item['text'],
				'link'                   => array(
					'url'         => $item['url'],
					'is_external' => '',
					'nofollow'    => '',
				),
				'typography_typography'  => 'custom',
				'typography_font_size'   => $this->size( 16 ),
				'typography_font_weight' => '600',
				'text_padding'           => $this->dims( 14, 26, 14, 26 ),
				'border_radius'          => $this->dims( isset( $node['radius'] ) ? $node['radius'] : 10, isset( $node['radius'] ) ? $node['radius'] : 10, isset( $node['radius'] ) ? $node['radius'] : 10, isset( $node['radius'] ) ? $node['radius'] : 10, true ),
				'border_border'          => 'solid',
				'border_width'           => $this->dims( 2, 2, 2, 2, true ),
			);
			if ( ! empty( $node['font'] ) ) {
				$settings['typography_font_family'] = $node['font'];
			}
			if ( $primary ) {
				$settings['background_background'] = 'classic';
				$this->color( $settings, 'background_color', $node['fill'] );
				$this->color( $settings, 'border_color', $node['fill'] );
				$this->color( $settings, 'button_text_color', $node['on_fill'] );
			} else {
				$settings['background_background'] = 'classic';
				$settings['background_color']      = 'rgba(0,0,0,0)';
				$this->color( $settings, 'border_color', $node['outline'] );
				$this->color( $settings, 'button_text_color', $node['outline'] );
			}
			$buttons[] = $this->widget( 'button', $settings );
		}
		return $this->element( 'container', $wrap, $buttons );
	}

	/**
	 * Image widget.
	 *
	 * @param array $node Image node.
	 * @return array
	 */
	private function image( array $node ) {
		$image = array( 'url' => $node['url'] );
		if ( $node['id'] ) {
			$image['id']     = $node['id'];
			$image['source'] = 'library';
		}
		if ( '' !== $node['alt'] ) {
			$image['alt'] = $node['alt'];
		}
		if ( ! empty( $node['max'] ) ) {
			return $this->widget(
				'image',
				array(
					'image'      => $image,
					'image_size' => 'medium',
					'width'      => $this->size( (int) $node['max'] ),
					'align'      => 'left',
				)
			);
		}
		return $this->widget(
			'image',
			array(
				'image'               => $image,
				'image_size'          => 'large',
				'width'               => $this->size( 100, '%' ),
				'image_border_radius' => $this->dims( 16, 16, 16, 16, true ),
			)
		);
	}

	/**
	 * FAQ accordion.
	 *
	 * @param array $node FAQ node.
	 * @return array
	 */
	private function faq( array $node ) {
		$pal = $node['palette'];
		if ( $this->nested ) {
			$items    = array();
			$children = array();
			foreach ( $node['items'] as $item ) {
				$items[]    = array(
					'_id'        => BuildWire_Util::hex_id(),
					'item_title' => $item['q'],
				);
				$text       = array(
					'editor' => $item['a'],
				);
				$this->color( $text, 'text_color', $pal['text'] );
				$children[] = $this->element(
					'container',
					array(
						'content_width' => 'full',
						'padding'       => $this->dims( 4, 20, 16, 20 ),
					),
					array( $this->widget( 'text-editor', $text ) )
				);
			}
			$settings = array(
				'items'          => $items,
				'default_state'  => 'all_collapsed',
				'faq_schema'     => 'yes',
			);
			$this->color( $settings, 'normal_title_color', $pal['heading'] );
			$el = $this->widget( 'nested-accordion', $settings );
			$el['elements'] = $children;
			return $el;
		}
		$tabs = array();
		foreach ( $node['items'] as $item ) {
			$tabs[] = array(
				'_id'         => BuildWire_Util::hex_id(),
				'tab_title'   => $item['q'],
				'tab_content' => $item['a'],
			);
		}
		$settings = array(
			'tabs'       => $tabs,
			'faq_schema' => 'yes',
		);
		$this->color( $settings, 'title_color', $pal['heading'] );
		$this->color( $settings, 'content_color', $pal['text'] );
		return $this->widget( 'accordion', $settings );
	}
}
