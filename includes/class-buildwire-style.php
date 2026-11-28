<?php
/**
 * Style fields for atomic Elementor elements. The client sends named values from a fixed
 * list (padding, color, font_size and so on); each value is validated on its own and the
 * declarations are built here. No free-form CSS is accepted.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validated style fields.
 */
final class BuildWire_Style {

	/**
	 * Field => value type.
	 *
	 * @return array
	 */
	public static function fields() {
		$length = 'length';
		return array(
			'padding'          => $length,
			'padding_top'      => $length,
			'padding_right'    => $length,
			'padding_bottom'   => $length,
			'padding_left'     => $length,
			'margin'           => $length,
			'margin_top'       => $length,
			'margin_right'     => $length,
			'margin_bottom'    => $length,
			'margin_left'      => $length,
			'gap'              => $length,
			'row_gap'          => $length,
			'column_gap'       => $length,
			'width'            => $length,
			'max_width'        => $length,
			'min_width'        => $length,
			'height'           => $length,
			'min_height'       => $length,
			'font_size'        => $length,
			'letter_spacing'   => $length,
			'line_height'      => 'line_height',
			'border_radius'    => $length,
			'border_width'     => $length,
			'color'            => 'color',
			'background_color' => 'color',
			'border_color'     => 'color',
			'font_family'      => 'font',
			'font_weight'      => array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold' ),
			'font_style'       => array( 'normal', 'italic' ),
			'text_align'       => array( 'left', 'center', 'right', 'justify' ),
			'text_transform'   => array( 'none', 'uppercase', 'lowercase', 'capitalize' ),
			'text_decoration'  => array( 'none', 'underline', 'line-through' ),
			'display'          => array( 'block', 'flex', 'inline-flex', 'inline-block', 'none' ),
			'flex_direction'   => array( 'row', 'row-reverse', 'column', 'column-reverse' ),
			'flex_wrap'        => array( 'nowrap', 'wrap' ),
			'align_items'      => array( 'flex-start', 'center', 'flex-end', 'stretch', 'baseline' ),
			'justify_content'  => array( 'flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly' ),
			'align_self'       => array( 'auto', 'flex-start', 'center', 'flex-end', 'stretch' ),
			'flex_grow'        => 'number',
			'flex_shrink'      => 'number',
			'border_style'     => array( 'none', 'solid', 'dashed', 'dotted' ),
			'opacity'          => 'number',
		);
	}

	/**
	 * Input schema for a style object.
	 *
	 * @return array
	 */
	public static function schema() {
		$props = array();
		foreach ( self::fields() as $field => $type ) {
			$props[ $field ] = is_array( $type ) ? array(
				'type' => 'string',
				'enum' => $type,
			) : array( 'type' => 'string' );
		}
		return array(
			'type'                 => 'object',
			'description'          => 'Named style values, for example {"padding": "40px 24px", "background_color": "#111111", "font_size": "48px"}. Lengths take px, em, rem, %, vw or vh.',
			'properties'           => $props,
			'additionalProperties' => false,
		);
	}

	/**
	 * Build declarations from named values.
	 *
	 * @param array $style Field => value.
	 * @return string|WP_Error
	 */
	public static function declarations( array $style ) {
		$fields = self::fields();
		$out    = array();
		foreach ( $style as $field => $raw ) {
			if ( ! isset( $fields[ $field ] ) ) {
				return BuildWire_Util::error( 'unknown_style_field', sprintf( 'Unknown style field "%1$s". Use one of: %2$s.', sanitize_key( $field ), implode( ', ', array_keys( $fields ) ) ) );
			}
			$value = self::value( $fields[ $field ], trim( (string) $raw ) );
			if ( '' === $value ) {
				return BuildWire_Util::error( 'bad_style_value', sprintf( 'The value for %s is not valid.', $field ) );
			}
			$out[] = str_replace( '_', '-', $field ) . ':' . $value;
		}
		return implode( ';', $out );
	}

	/**
	 * Validate one named field, for callers that store values instead of declarations.
	 *
	 * @param string $field Field name from fields().
	 * @param mixed  $value Raw value.
	 * @return string Empty when the field is unknown or the value invalid.
	 */
	public static function clean_value( $field, $value ) {
		$fields = self::fields();
		return isset( $fields[ $field ] ) ? self::value( $fields[ $field ], trim( (string) $value ) ) : '';
	}

	/**
	 * Validate one value.
	 *
	 * @param mixed  $type  Type name or list of allowed values.
	 * @param string $value Raw value.
	 * @return string Empty when invalid.
	 */
	private static function value( $type, $value ) {
		if ( is_array( $type ) ) {
			return in_array( $value, $type, true ) ? $value : '';
		}
		$unit = '-?\d+(\.\d+)?(px|em|rem|%|vw|vh)?';
		switch ( $type ) {
			case 'length':
				return preg_match( '/^(' . $unit . '|auto)( (' . $unit . '|auto)){0,3}$/', $value ) ? $value : '';
			case 'line_height':
				return preg_match( '/^' . $unit . '$/', $value ) ? $value : '';
			case 'number':
				return preg_match( '/^\d+(\.\d+)?$/', $value ) ? $value : '';
			case 'color':
				return BuildWire_Util::color( $value );
			case 'font':
				return preg_match( '/^[A-Za-z0-9 ]{1,60}$/', $value ) ? '"' . $value . '"' : '';
		}
		return '';
	}
}
