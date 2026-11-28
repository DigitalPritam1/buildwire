<?php
/**
 * Emits Elementor atomic (editor v4) elements from the neutral tree.
 *
 * Styles are written as plain CSS declarations and converted to typed atomic props by
 * Elementor's own CSS converter, then validated by Elementor's own parsers, so the
 * output always matches the installed Elementor version.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Neutral tree to atomic Elementor element data.
 */
final class BuildWire_Emitter_Atomic {

	/**
	 * Elementor CSS converter instance.
	 *
	 * @var object|null
	 */
	private static $converter = null;

	/**
	 * Page CSS this layout needs (gradients).
	 *
	 * @var string
	 */
	public $extra_css = '';

	/**
	 * Is atomic output possible on this site.
	 *
	 * @return bool
	 */
	public static function available() {
		return BuildWire_Elementor::atomic_active()
			&& class_exists( '\Elementor\Modules\AtomicWidgets\CssConverter\Css_Converter' )
			&& class_exists( '\Elementor\Modules\AtomicWidgets\CssConverter\Converter_Registry_Factory' )
			&& class_exists( '\Elementor\Modules\AtomicWidgets\CssConverter\Expander_Registry_Factory' )
			&& class_exists( '\Elementor\Modules\AtomicWidgets\CssConverter\Metrics\Null_Failure_Reporter' );
	}

	/**
	 * Convert CSS declarations to atomic style props.
	 *
	 * @param string $css Declarations.
	 * @return array{props:array,rejected:array,custom:string}
	 */
	public static function css_to_props( $css ) {
		if ( null === self::$converter ) {
			self::$converter = new \Elementor\Modules\AtomicWidgets\CssConverter\Css_Converter(
				\Elementor\Modules\AtomicWidgets\CssConverter\Converter_Registry_Factory::create(),
				new \Elementor\Modules\AtomicWidgets\CssConverter\Metrics\Null_Failure_Reporter(),
				\Elementor\Modules\AtomicWidgets\CssConverter\Expander_Registry_Factory::create()
			);
		}
		$result = self::$converter->convert( (string) $css );
		return array(
			'props'    => isset( $result['props'] ) && is_array( $result['props'] ) ? $result['props'] : array(),
			'rejected' => isset( $result['rejected'] ) ? (array) $result['rejected'] : array(),
			'custom'   => isset( $result['customCss'] ) ? (string) $result['customCss'] : '',
		);
	}

	/**
	 * Attach a local style class to an element.
	 *
	 * @param array  $el     Element, by reference.
	 * @param string $css    Desktop declarations.
	 * @param string $mobile Mobile declarations.
	 */
	public static function style( array &$el, $css, $mobile = '' ) {
		$id       = 'e-' . $el['id'] . '-' . BuildWire_Util::hex_id();
		$variants = array(
			array(
				'meta'       => array(
					'breakpoint' => 'desktop',
					'state'      => null,
				),
				'props'      => self::css_to_props( $css )['props'],
				'custom_css' => null,
			),
		);
		if ( '' !== $mobile ) {
			$variants[] = array(
				'meta'       => array(
					'breakpoint' => 'mobile',
					'state'      => null,
				),
				'props'      => self::css_to_props( $mobile )['props'],
				'custom_css' => null,
			);
		}
		$el['styles'][ $id ]          = array(
			'id'       => $id,
			'type'     => 'class',
			'label'    => 'local',
			'variants' => $variants,
		);
		$classes                      = isset( $el['settings']['classes']['value'] ) ? $el['settings']['classes']['value'] : array();
		$classes[]                    = $id;
		$el['settings']['classes']    = array(
			'$$type' => 'classes',
			'value'  => $classes,
		);
	}

	/**
	 * Base atomic element.
	 *
	 * @param string $el_type Element type.
	 * @param array  $settings Settings.
	 * @param array  $children Children.
	 * @return array
	 */
	public static function element( $el_type, array $settings = array(), array $children = array() ) {
		return array(
			'id'              => BuildWire_Util::hex_id(),
			'elType'          => $el_type,
			'isInner'         => false,
			'settings'        => $settings,
			'elements'        => $children,
			'styles'          => array(),
			'editor_settings' => array(),
			'interactions'    => array(),
			'version'         => '0.0',
		);
	}

	/**
	 * Atomic widget.
	 *
	 * @param string $type     Widget type.
	 * @param array  $settings Settings.
	 * @return array
	 */
	public static function widget( $type, array $settings ) {
		$el               = self::element( 'widget', $settings );
		$el['widgetType'] = $type;
		return $el;
	}

	/**
	 * Typed string.
	 *
	 * @param string $value Value.
	 * @return array
	 */
	public static function str( $value ) {
		return array(
			'$$type' => 'string',
			'value'  => (string) $value,
		);
	}

	/**
	 * Text prop type keys per widget prop, read from the installed Elementor.
	 *
	 * @var array
	 */
	private static $text_types = array();

	/**
	 * Which text prop type the installed Elementor uses for a widget prop:
	 * escaped-html (Elementor 4.3+), html-v3 (4.0 to 4.2), html or string.
	 *
	 * @param string $widget Widget type.
	 * @param string $prop   Prop key.
	 * @return string
	 */
	public static function text_type( $widget, $prop ) {
		$cache = $widget . '.' . $prop;
		if ( isset( self::$text_types[ $cache ] ) ) {
			return self::$text_types[ $cache ];
		}
		$type = 'html-v3';
		if ( BuildWire_Elementor::is_active() ) {
			$instance = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $widget );
			if ( $instance && method_exists( $instance, 'get_props_schema' ) ) {
				$schema = call_user_func( array( get_class( $instance ), 'get_props_schema' ) );
				if ( isset( $schema[ $prop ] ) ) {
					$keys = array( call_user_func( array( get_class( $schema[ $prop ] ), 'get_key' ) ) );
					if ( method_exists( $schema[ $prop ], 'get_prop_types' ) ) {
						$keys = array_keys( $schema[ $prop ]->get_prop_types() );
					}
					foreach ( array( 'escaped-html', 'html-v3', 'html-v2', 'html', 'string' ) as $candidate ) {
						if ( in_array( $candidate, $keys, true ) ) {
							$type = $candidate;
							break;
						}
					}
				}
			}
		}
		self::$text_types[ $cache ] = $type;
		return $type;
	}

	/**
	 * Does an atomic element or widget have a prop.
	 *
	 * @param string $type Element or widget type.
	 * @param string $prop Prop key.
	 * @return bool
	 */
	public static function has_prop( $type, $prop ) {
		if ( ! BuildWire_Elementor::is_active() ) {
			return false;
		}
		$el = \Elementor\Plugin::$instance->elements_manager->get_element_types( $type );
		if ( ! $el ) {
			$el = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $type );
		}
		if ( ! $el || ! method_exists( $el, 'get_props_schema' ) ) {
			return false;
		}
		$schema = call_user_func( array( get_class( $el ), 'get_props_schema' ) );
		return isset( $schema[ $prop ] );
	}

	/**
	 * Text value in the shape the installed Elementor expects.
	 *
	 * @param string $widget Widget type.
	 * @param string $prop   Prop key.
	 * @param string $html   Inline HTML.
	 * @return array
	 */
	public static function text_value( $widget, $prop, $html ) {
		$type = self::text_type( $widget, $prop );
		if ( 'html-v3' === $type ) {
			return array(
				'$$type' => 'html-v3',
				'value'  => array(
					'content'  => self::str( $html ),
					'children' => array(),
				),
			);
		}
		if ( 'html-v2' === $type ) {
			return array(
				'$$type' => 'html-v2',
				'value'  => array(
					'content'  => (string) $html,
					'children' => array(),
				),
			);
		}
		if ( 'string' === $type ) {
			return self::str( wp_strip_all_tags( $html ) );
		}
		return array(
			'$$type' => $type,
			'value'  => (string) $html,
		);
	}

	/**
	 * Plain text from any atomic text value, for outlines and edits.
	 *
	 * @param mixed $value Prop value.
	 * @return string
	 */
	public static function text_of( $value ) {
		if ( ! is_array( $value ) || ! isset( $value['value'] ) ) {
			return is_string( $value ) ? $value : '';
		}
		$inner = $value['value'];
		if ( is_string( $inner ) ) {
			return $inner;
		}
		if ( isset( $inner['content']['value'] ) && is_string( $inner['content']['value'] ) ) {
			return $inner['content']['value'];
		}
		if ( isset( $inner['content'] ) && is_string( $inner['content'] ) ) {
			return $inner['content'];
		}
		return '';
	}

	/**
	 * Link value.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	public static function link( $url ) {
		return array(
			'$$type' => 'link',
			'value'  => array(
				'destination'   => array(
					'$$type' => 'url',
					'value'  => $url,
				),
				'isTargetBlank' => array(
					'$$type' => 'boolean',
					'value'  => false,
				),
			),
		);
	}

	/**
	 * Emit sections.
	 *
	 * @param array $sections Section nodes.
	 * @return array
	 */
	public function emit( array $sections ) {
		$out = array();
		foreach ( $sections as $section ) {
			$out[] = $this->section( $section );
		}
		return $out;
	}

	/**
	 * Section.
	 *
	 * @param array $node Section node.
	 * @return array
	 */
	private function section( array $node ) {
		$pal   = $node['palette'];
		$pad   = BuildWire_Composer::padding( $node['pad'] );
		$width = isset( $node['width'] ) ? (int) $node['width'] : 1200;
		$inner = self::element( 'e-div-block' );
		self::style(
			$inner,
			sprintf( 'width:100%%;max-width:%s;display:flex;flex-direction:column;gap:%dpx;align-items:%s', $width > 0 ? $width . 'px' : '100%', isset( $node['gap'] ) ? (int) $node['gap'] : 20, 'center' === $node['align'] ? 'center' : 'stretch' )
		);
		foreach ( $node['children'] as $child ) {
			foreach ( $this->node( $child ) as $el ) {
				$inner['elements'][] = $el;
			}
		}
		$settings = array( 'tag' => self::str( isset( $node['tag'] ) ? $node['tag'] : 'section' ) );
		if ( '' !== $node['anchor'] && self::has_prop( 'e-flexbox', '_cssid' ) ) {
			$settings['_cssid'] = self::str( $node['anchor'] );
		} elseif ( '' !== $node['anchor'] ) {
			$settings['attributes'] = array(
				'$$type' => 'attributes',
				'value'  => array(
					array(
						'$$type' => 'key-value',
						'value'  => array(
							'key'   => self::str( 'id' ),
							'value' => self::str( $node['anchor'] ),
						),
					),
				),
			);
		}
		$outer = self::element( 'e-flexbox', $settings, array( $inner ) );
		$css   = sprintf( 'display:flex;flex-direction:column;align-items:center;padding:%dpx 24px %dpx 24px', $pad[0], $pad[2] );
		if ( '' !== $pal['bg'] ) {
			$css .= ';background-color:' . $pal['bg'];
		}
		self::style( $outer, $css, sprintf( 'padding:%dpx 20px', $pad[1] ) );
		if ( ! empty( $node['gradient'] ) ) {
			$this->extra_css .= '.' . $outer['settings']['classes']['value'][0] . '{background-image:' . $node['gradient'] . '}';
		}
		return $outer;
	}

	/**
	 * Any node, as a list of elements.
	 *
	 * @param array $node Node.
	 * @return array
	 */
	private function node( array $node ) {
		switch ( $node['kind'] ) {
			case 'row':
				return array( $this->row( $node ) );
			case 'col':
				return array( $this->col( $node ) );
			case 'heading':
				return array( $this->heading( $node ) );
			case 'text':
				return $this->text( $node );
			case 'list':
				return $this->items_list( $node );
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
	 * Row.
	 *
	 * @param array $node Row node.
	 * @return array
	 */
	private function row( array $node ) {
		$el = self::element( 'e-flexbox' );
		self::style( $el, sprintf( 'display:flex;flex-direction:row;align-items:stretch;gap:%dpx;width:100%%', isset( $node['gap'] ) ? (int) $node['gap'] : 24 ), 'flex-direction:column' );
		foreach ( $node['children'] as $col ) {
			$el['elements'][] = $this->col( $col );
		}
		return $el;
	}

	/**
	 * Column.
	 *
	 * @param array $node Column node.
	 * @return array
	 */
	private function col( array $node ) {
		$el  = self::element( 'e-div-block' );
		$css = 'display:flex;flex-direction:column;gap:12px;flex:1 1 0px;min-width:0';
		if ( isset( $node['valign'] ) && 'center' === $node['valign'] ) {
			$css .= ';justify-content:center';
		}
		if ( isset( $node['align'] ) && 'center' === $node['align'] ) {
			$css .= ';align-items:center';
		} elseif ( isset( $node['align'] ) && 'right' === $node['align'] ) {
			$css .= ';align-items:flex-end';
		}
		if ( ! empty( $node['card'] ) ) {
			$border = ! empty( $node['highlight'] ) ? BuildWire_Tokens::roles_only()['primary'] : $node['border'];
			$css   .= sprintf( ';padding:28px;background-color:%s;border-style:solid;border-width:%dpx;border-color:%s;border-radius:14px', $node['bg'], ! empty( $node['highlight'] ) ? 2 : 1, $border );
		}
		self::style( $el, $css, 'flex:1 1 auto' );
		foreach ( isset( $node['children'] ) ? $node['children'] : array() as $child ) {
			foreach ( $this->node( $child ) as $item ) {
				$el['elements'][] = $item;
			}
		}
		return $el;
	}

	/**
	 * Type CSS for a size key.
	 *
	 * @param string $size   Size key.
	 * @param string $color  Colour.
	 * @param string $align  Alignment.
	 * @param string $weight Weight override.
	 * @return array Desktop and mobile CSS.
	 */
	private function type_css( $size, $color, $align, $weight = '', $font = '' ) {
		$scale = BuildWire_Composer::scale( $size );
		$lh    = BuildWire_Composer::is_display( $size ) ? '1.15em' : '1.6em';
		$css   = sprintf( 'margin:0px;font-size:%dpx;font-weight:%s;line-height:%s;text-align:%s', $scale[0], '' !== $weight ? $weight : $scale[2], $lh, in_array( $align, array( 'center', 'right' ), true ) ? $align : 'left' );
		if ( $color ) {
			$css .= ';color:' . $color;
		}
		if ( '' !== $font ) {
			$css .= ';font-family:"' . str_replace( '"', '', $font ) . '"';
		}
		return array( $css, sprintf( 'font-size:%dpx', $scale[1] ) );
	}

	/**
	 * Heading.
	 *
	 * @param array $node Heading node.
	 * @return array
	 */
	private function heading( array $node ) {
		$el = self::widget(
			'e-heading',
			array(
				'tag'   => self::str( 'h' . max( 1, min( 6, (int) $node['level'] ) ) ),
				'title' => self::text_value( 'e-heading', 'title', wp_kses( $node['text'], BuildWire_Util::inline_html() ) ),
			)
		);
		list( $css, $mobile ) = $this->type_css( $node['size'], $node['color'], $node['align'], '', isset( $node['font'] ) ? $node['font'] : '' );
		if ( ! empty( $node['ls'] ) ) {
			$css .= ';letter-spacing:' . $node['ls'];
		}
		self::style( $el, $css, $mobile );
		return $el;
	}

	/**
	 * Paragraphs. Block HTML is split into one paragraph element per block.
	 *
	 * @param array $node Text node.
	 * @return array
	 */
	private function text( array $node ) {
		$parts = 'escaped-html' === self::text_type( 'e-paragraph', 'paragraph' ) ? self::split_keep_lists( $node['html'] ) : self::split_blocks( $node['html'] );
		$out   = array();
		foreach ( $parts as $part ) {
			$el                   = self::widget( 'e-paragraph', array( 'paragraph' => self::text_value( 'e-paragraph', 'paragraph', $part ) ) );
			list( $css, $mobile ) = $this->type_css( $node['size'], $node['color'], $node['align'], isset( $node['weight'] ) ? $node['weight'] : '', isset( $node['font'] ) ? $node['font'] : '' );
			if ( ! empty( $node['upper'] ) ) {
				$css .= ';text-transform:uppercase;letter-spacing:1.5px';
			}
			self::style( $el, $css, $mobile );
			$out[] = $el;
		}
		return $out;
	}

	/**
	 * Split block HTML into paragraphs, keeping each list whole (Elementor 4.3+
	 * paragraphs accept ul, ol and li).
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function split_keep_lists( $html ) {
		$allowed = array_merge(
			BuildWire_Util::inline_html(),
			array(
				'ul' => array(),
				'ol' => array(),
				'li' => array(),
			)
		);
		$out = array();
		if ( preg_match_all( '#<(ul|ol)[^>]*>.*?</\1>|<p[^>]*>(.*?)</p>#is', (string) $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $match ) {
				$piece = ! empty( $match[1] ) ? $match[0] : $match[2];
				$piece = trim( wp_kses( $piece, $allowed ) );
				if ( '' !== $piece ) {
					$out[] = $piece;
				}
			}
		}
		return $out ? $out : self::split_blocks( $html );
	}

	/**
	 * Split block HTML into inline HTML fragments.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function split_blocks( $html ) {
		$html = (string) $html;
		$html = preg_replace( '#<li[^>]*>#i', "\n\x01", $html );
		$html = preg_replace( '#</(p|li|ul|ol)>#i', "\n", $html );
		$html = preg_replace( '#<(p|ul|ol)[^>]*>#i', "\n", $html );
		$out  = array();
		foreach ( explode( "\n", $html ) as $line ) {
			$bullet = false !== strpos( $line, "\x01" );
			$line   = trim( str_replace( "\x01", '', $line ) );
			$line   = trim( wp_kses( $line, BuildWire_Util::inline_html() ) );
			if ( '' === $line ) {
				continue;
			}
			$out[] = $bullet ? '&#8226; ' . $line : $line;
		}
		return $out ? $out : array( '' );
	}

	/**
	 * List as paragraphs with check marks.
	 *
	 * @param array $node List node.
	 * @return array
	 */
	private function items_list( array $node ) {
		$out = array();
		foreach ( $node['items'] as $item ) {
			$el = self::widget( 'e-paragraph', array( 'paragraph' => self::text_value( 'e-paragraph', 'paragraph', '&#10003; ' . esc_html( $item ) ) ) );
			self::style( $el, sprintf( 'margin:0px;font-size:16px;line-height:1.6em;color:%s', $node['color'] ) );
			$out[] = $el;
		}
		return $out;
	}

	/**
	 * Buttons.
	 *
	 * @param array $node Buttons node.
	 * @return array
	 */
	private function buttons( array $node ) {
		$wrap = self::element( 'e-flexbox' );
		$justify = array(
			'center' => 'center',
			'right'  => 'flex-end',
		);
		self::style( $wrap, sprintf( 'display:flex;flex-direction:row;flex-wrap:wrap;gap:12px;padding-top:8px;justify-content:%s', isset( $justify[ $node['align'] ] ) ? $justify[ $node['align'] ] : 'flex-start' ) );
		foreach ( $node['items'] as $item ) {
			$primary = 'primary' === $item['style'];
			$el      = self::widget(
				'e-button',
				array(
					'text' => self::text_value( 'e-button', 'text', esc_html( $item['text'] ) ),
					'link' => self::link( $item['url'] ),
				)
			);
			self::style(
				$el,
				sprintf(
					'display:inline-flex;padding:14px 26px;border-radius:%4$dpx;border-style:solid;border-width:2px;border-color:%1$s;background-color:%2$s;color:%3$s;font-size:16px;font-weight:600;font-family:%5$s',
					$primary ? $node['fill'] : $node['outline'],
					$primary ? $node['fill'] : 'transparent',
					$primary ? $node['on_fill'] : $node['outline'],
					isset( $node['radius'] ) ? (int) $node['radius'] : 10,
					! empty( $node['font'] ) ? '"' . str_replace( '"', '', $node['font'] ) . '"' : 'inherit'
				)
			);
			$wrap['elements'][] = $el;
		}
		return $wrap;
	}

	/**
	 * Image.
	 *
	 * @param array $node Image node.
	 * @return array
	 */
	private function image( array $node ) {
		if ( $node['id'] ) {
			$src = array(
				'id' => array(
					'$$type' => 'image-attachment-id',
					'value'  => (int) $node['id'],
				),
			);
		} else {
			$src = array(
				'url' => array(
					'$$type' => 'url',
					'value'  => $node['url'],
				),
			);
			if ( '' !== $node['alt'] ) {
				$src['alt'] = self::str( $node['alt'] );
			}
		}
		$el = self::widget(
			'e-image',
			array(
				'image' => array(
					'$$type' => 'image',
					'value'  => array(
						'src'  => array(
							'$$type' => 'image-src',
							'value'  => $src,
						),
						'size' => self::str( 'large' ),
					),
				),
			)
		);
		self::style( $el, ! empty( $node['max'] ) ? sprintf( 'width:%dpx;max-width:100%%;height:auto', (int) $node['max'] ) : 'width:100%;height:auto;border-radius:16px' );
		return $el;
	}

	/**
	 * Questions and answers as stacked cards.
	 *
	 * @param array $node FAQ node.
	 * @return array
	 */
	private function faq( array $node ) {
		$pal = $node['palette'];
		$out = array();
		foreach ( $node['items'] as $item ) {
			$card = self::element( 'e-div-block' );
			self::style( $card, sprintf( 'width:100%%;display:flex;flex-direction:column;gap:8px;padding:20px 24px;background-color:%s;border-style:solid;border-width:1px;border-color:%s;border-radius:12px', $pal['card'], $pal['border'] ) );
			$q = self::widget(
				'e-heading',
				array(
					'tag'   => self::str( 'h3' ),
					'title' => self::text_value( 'e-heading', 'title', esc_html( $item['q'] ) ),
				)
			);
			self::style( $q, sprintf( 'margin:0px;font-size:18px;font-weight:700;line-height:1.4em;color:%s', $pal['heading'] ) );
			$card['elements'][] = $q;
			foreach ( self::split_blocks( $item['a'] ) as $part ) {
				$a = self::widget( 'e-paragraph', array( 'paragraph' => self::text_value( 'e-paragraph', 'paragraph', $part ) ) );
				self::style( $a, sprintf( 'margin:0px;font-size:16px;line-height:1.6em;color:%s', $pal['text'] ) );
				$card['elements'][] = $a;
			}
			$out[] = $card;
		}
		return $out;
	}
}
