<?php
/**
 * Design tokens: the site's colours and fonts, read from every place a theme or
 * builder keeps them and normalised into one list.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads colours and fonts from Elementor, theme.json, Kadence and GeneratePress.
 */
final class BuildWire_Tokens {

	/**
	 * Cached result for this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Full token report.
	 *
	 * @return array
	 */
	public static function report() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$sources = array();

		$elementor = self::from_elementor();
		if ( $elementor ) {
			$sources['elementor_kit'] = $elementor;
		}
		$theme_json = self::from_theme_json();
		if ( $theme_json ) {
			$sources['theme_json'] = $theme_json;
		}
		$kadence = self::from_kadence();
		if ( $kadence ) {
			$sources['kadence_theme'] = $kadence;
		}
		$generate = self::from_generatepress();
		if ( $generate ) {
			$sources['generatepress'] = $generate;
		}

		self::$cache = array(
			'roles'           => self::roles( $sources ),
			'sources'         => $sources,
			'layout_defaults' => self::layout_defaults(),
			'fonts_available' => array(
				'buildwire'     => BuildWire_Fonts::families(),
				'elementor_note' => BuildWire_Elementor::is_active() ? 'Elementor can load any family in its Google Fonts list. Other families need buildwire/add-font.' : '',
			),
		);
		return self::$cache;
	}

	/**
	 * The resolved role colours and fonts that BuildWire layouts use.
	 *
	 * @return array
	 */
	public static function roles_only() {
		$report = self::report();
		return $report['roles'];
	}

	/**
	 * Spacing and width defaults that apply to new content, and which layer sets them.
	 *
	 * @return array
	 */
	public static function layout_defaults() {
		$out = array();
		if ( BuildWire_Elementor::is_active() ) {
			$kit_id   = (int) get_option( 'elementor_active_kit' );
			$settings = $kit_id ? get_post_meta( $kit_id, '_elementor_page_settings', true ) : array();
			$settings = is_array( $settings ) ? $settings : array();
			$pick     = static function ( $key, $fallback, $note ) use ( $settings ) {
				return array(
					'value'  => isset( $settings[ $key ] ) && '' !== $settings[ $key ] ? $settings[ $key ] : $fallback,
					'source' => isset( $settings[ $key ] ) && '' !== $settings[ $key ] ? 'elementor kit' : 'elementor default',
					'note'   => $note,
				);
			};
			$out['elementor'] = array(
				'container_width'       => $pick( 'container_width', array( 'unit' => 'px', 'size' => 1140 ), 'Width of boxed containers. Override per container with boxed_width.' ),
				'space_between_widgets' => $pick( 'space_between_widgets', array( 'column' => '20', 'row' => '20', 'unit' => 'px' ), 'Gap Elementor puts between widgets in a container. Override per container with flex_gap, set to 0 for exact spacing.' ),
				'container_padding'     => $pick( 'container_padding', array( 'unit' => 'px', 'top' => '10', 'right' => '10', 'bottom' => '10', 'left' => '10' ), 'Default inner padding of every container. Set padding explicitly to override.' ),
				'paragraph_spacing'     => array(
					'value'  => isset( $settings['paragraph_spacing'] ) ? $settings['paragraph_spacing'] : 'theme margin',
					'source' => isset( $settings['paragraph_spacing'] ) ? 'elementor kit' : 'theme stylesheet',
					'note'   => 'Space under paragraphs in text-editor widgets. Set the widget paragraph_spacing control to control it.',
				),
				'heading_weight'        => array(
					'value'  => 'theme stylesheet (often 600 to 700)',
					'source' => 'theme',
					'note'   => 'Headings inherit the theme weight unless typography_font_weight is set.',
				),
				'breakpoints'           => array(
					'value'  => array(
						'mobile' => isset( $settings['viewport_mobile'] ) && $settings['viewport_mobile'] ? (int) $settings['viewport_mobile'] : 767,
						'tablet' => isset( $settings['viewport_tablet'] ) && $settings['viewport_tablet'] ? (int) $settings['viewport_tablet'] : 1024,
					),
					'source' => 'elementor kit',
					'note'   => 'Max widths for _mobile and _tablet setting suffixes.',
				),
			);
		}
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$layout = wp_get_global_settings( array( 'layout' ) );
			$gap    = function_exists( 'wp_get_global_styles' ) ? wp_get_global_styles( array( 'spacing', 'blockGap' ) ) : '';
			$weight = function_exists( 'wp_get_global_styles' ) ? wp_get_global_styles( array( 'elements', 'heading', 'typography', 'fontWeight' ) ) : '';
			$out['theme'] = array(
				'block_theme'    => wp_is_block_theme(),
				'content_width'  => isset( $layout['contentSize'] ) ? $layout['contentSize'] : '',
				'wide_width'     => isset( $layout['wideSize'] ) ? $layout['wideSize'] : '',
				'block_gap'      => is_string( $gap ) ? $gap : '',
				'heading_weight' => is_string( $weight ) ? $weight : '',
				'note'           => wp_is_block_theme() ? 'Block theme: the page template wraps content at content_width and adds block_gap between top-level blocks. For full-width Elementor sections use template elementor_canvas.' : 'Classic theme: Elementor templates elementor_header_footer and elementor_canvas give full-width sections.',
			);
		}
		return $out;
	}

	/**
	 * Pick one value per role from the sources, in priority order.
	 *
	 * @param array $sources Sources.
	 * @return array
	 */
	private static function roles( array $sources ) {
		$roles = array(
			'primary'      => '',
			'secondary'    => '',
			'accent'       => '',
			'text'         => '',
			'heading'      => '',
			'background'   => '',
			'surface'      => '',
			'dark'         => '',
			'heading_font' => '',
			'body_font'    => '',
		);
		foreach ( $sources as $source ) {
			foreach ( $roles as $role => $value ) {
				if ( '' === $value && ! empty( $source['roles'][ $role ] ) ) {
					$roles[ $role ] = $source['roles'][ $role ];
				}
			}
		}
		$defaults = array(
			'primary'    => '#2563eb',
			'secondary'  => '#0f172a',
			'accent'     => '#f59e0b',
			'text'       => '#334155',
			'heading'    => '#0f172a',
			'background' => '#ffffff',
			'surface'    => '#f8fafc',
			'dark'       => '#0f172a',
		);
		foreach ( $defaults as $role => $fallback ) {
			if ( '' === $roles[ $role ] ) {
				$roles[ $role ] = ( 'heading' === $role && '' !== $roles['secondary'] && BuildWire_Util::is_dark( $roles['secondary'] ) ) ? $roles['secondary'] : $fallback;
			}
		}
		if ( '' === $roles['heading_font'] ) {
			$roles['heading_font'] = $roles['body_font'];
		}
		if ( ! BuildWire_Util::is_dark( $roles['dark'] ) ) {
			$roles['dark'] = '#0f172a';
		}
		return $roles;
	}

	/**
	 * Elementor active kit system colours and fonts.
	 *
	 * @return array
	 */
	private static function from_elementor() {
		if ( ! BuildWire_Elementor::is_active() ) {
			return array();
		}
		$kit_id = (int) get_option( 'elementor_active_kit' );
		if ( ! $kit_id ) {
			return array();
		}
		$settings = get_post_meta( $kit_id, '_elementor_page_settings', true );
		if ( ! is_array( $settings ) ) {
			return array();
		}
		$colors = array();
		foreach ( array( 'system_colors', 'custom_colors' ) as $group ) {
			if ( empty( $settings[ $group ] ) || ! is_array( $settings[ $group ] ) ) {
				continue;
			}
			foreach ( $settings[ $group ] as $item ) {
				if ( empty( $item['_id'] ) || empty( $item['color'] ) ) {
					continue;
				}
				$colors[] = array(
					'id'     => sanitize_key( $item['_id'] ),
					'name'   => isset( $item['title'] ) ? sanitize_text_field( $item['title'] ) : $item['_id'],
					'value'  => BuildWire_Util::color( $item['color'] ),
					'global' => 'globals/colors?id=' . sanitize_key( $item['_id'] ),
				);
			}
		}
		$fonts = array();
		if ( ! empty( $settings['system_typography'] ) && is_array( $settings['system_typography'] ) ) {
			foreach ( $settings['system_typography'] as $item ) {
				if ( empty( $item['_id'] ) ) {
					continue;
				}
				$fonts[] = array(
					'id'     => sanitize_key( $item['_id'] ),
					'name'   => isset( $item['title'] ) ? sanitize_text_field( $item['title'] ) : $item['_id'],
					'family' => isset( $item['typography_font_family'] ) ? sanitize_text_field( $item['typography_font_family'] ) : '',
					'weight' => isset( $item['typography_font_weight'] ) ? sanitize_text_field( $item['typography_font_weight'] ) : '',
					'global' => 'globals/typography?id=' . sanitize_key( $item['_id'] ),
				);
			}
		}
		$by_id = array();
		foreach ( $colors as $color ) {
			$by_id[ $color['id'] ] = $color['value'];
		}
		$font_by_id = array();
		foreach ( $fonts as $font ) {
			$font_by_id[ $font['id'] ] = $font['family'];
		}
		return array(
			'kit_id'     => $kit_id,
			'colors'     => $colors,
			'typography' => $fonts,
			'roles'      => array(
				'primary'      => isset( $by_id['primary'] ) ? $by_id['primary'] : '',
				'secondary'    => isset( $by_id['secondary'] ) ? $by_id['secondary'] : '',
				'text'         => isset( $by_id['text'] ) ? $by_id['text'] : '',
				'accent'       => isset( $by_id['accent'] ) ? $by_id['accent'] : '',
				'heading_font' => isset( $font_by_id['primary'] ) ? $font_by_id['primary'] : '',
				'body_font'    => isset( $font_by_id['text'] ) ? $font_by_id['text'] : '',
			),
		);
	}

	/**
	 * Block theme palette and font families from global settings.
	 *
	 * @return array
	 */
	private static function from_theme_json() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return array();
		}
		$palette = wp_get_global_settings( array( 'color', 'palette' ) );
		$fonts   = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
		$colors  = array();
		foreach ( array( 'custom', 'theme' ) as $origin ) {
			if ( empty( $palette[ $origin ] ) || ! is_array( $palette[ $origin ] ) ) {
				continue;
			}
			foreach ( $palette[ $origin ] as $item ) {
				if ( empty( $item['slug'] ) || empty( $item['color'] ) ) {
					continue;
				}
				$colors[ $item['slug'] ] = array(
					'slug'   => sanitize_key( $item['slug'] ),
					'name'   => isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : $item['slug'],
					'value'  => BuildWire_Util::color( $item['color'] ),
					'preset' => 'var:preset|color|' . sanitize_key( $item['slug'] ),
				);
			}
		}
		$families = array();
		foreach ( array( 'custom', 'theme' ) as $origin ) {
			if ( empty( $fonts[ $origin ] ) || ! is_array( $fonts[ $origin ] ) ) {
				continue;
			}
			foreach ( $fonts[ $origin ] as $item ) {
				if ( empty( $item['slug'] ) ) {
					continue;
				}
				$families[ $item['slug'] ] = array(
					'slug'   => sanitize_key( $item['slug'] ),
					'name'   => isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : $item['slug'],
					'family' => isset( $item['fontFamily'] ) ? sanitize_text_field( $item['fontFamily'] ) : '',
				);
			}
		}
		if ( ! $colors && ! $families ) {
			return array();
		}
		$pick = static function ( array $candidates ) use ( $colors ) {
			foreach ( $candidates as $slug ) {
				if ( isset( $colors[ $slug ] ) && '' !== $colors[ $slug ]['value'] ) {
					return $colors[ $slug ]['value'];
				}
			}
			return '';
		};
		$fam  = array_values( $families );
		return array(
			'colors' => array_values( $colors ),
			'fonts'  => $fam,
			'roles'  => array(
				'primary'      => $pick( array( 'primary', 'accent-1', 'vivid-cyan-blue', 'accent' ) ),
				'secondary'    => $pick( array( 'secondary', 'accent-2' ) ),
				'accent'       => $pick( array( 'accent', 'accent-3', 'tertiary' ) ),
				'text'         => $pick( array( 'foreground', 'contrast', 'text' ) ),
				'heading'      => $pick( array( 'heading', 'contrast', 'foreground' ) ),
				'background'   => $pick( array( 'background', 'base' ) ),
				'surface'      => $pick( array( 'base-2', 'surface', 'tertiary', 'light' ) ),
				'heading_font' => self::style_font( array( 'elements', 'heading', 'typography', 'fontFamily' ), $families ),
				'body_font'    => self::style_font( array( 'typography', 'fontFamily' ), $families ),
			),
		);
	}

	/**
	 * Resolve a font family used by global styles, following preset references.
	 *
	 * @param array $path     Global styles path.
	 * @param array $families Font families by slug.
	 * @return string
	 */
	private static function style_font( array $path, array $families ) {
		if ( ! function_exists( 'wp_get_global_styles' ) ) {
			return '';
		}
		$value = wp_get_global_styles( $path );
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}
		if ( preg_match( '/(?:var:preset\|font-family\||--wp--preset--font-family--)([a-z0-9-]+)/', $value, $m ) ) {
			return isset( $families[ $m[1] ] ) ? $families[ $m[1] ]['family'] : '';
		}
		return sanitize_text_field( $value );
	}

	/**
	 * Kadence theme global palette.
	 *
	 * @return array
	 */
	private static function from_kadence() {
		$raw = get_option( 'kadence_global_palette' );
		if ( ! $raw ) {
			return array();
		}
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $data ) || empty( $data['palette'] ) ) {
			return array();
		}
		$active  = isset( $data['active'] ) && isset( $data[ $data['active'] ] ) ? $data[ $data['active'] ] : $data['palette'];
		$colors  = array();
		$by_slug = array();
		foreach ( (array) $active as $item ) {
			if ( empty( $item['slug'] ) || empty( $item['color'] ) ) {
				continue;
			}
			$value                    = BuildWire_Util::color( $item['color'] );
			$by_slug[ $item['slug'] ] = $value;
			$colors[]                 = array(
				'slug'  => sanitize_key( $item['slug'] ),
				'name'  => isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : $item['slug'],
				'value' => $value,
				'var'   => 'var(--global-' . sanitize_key( $item['slug'] ) . ')',
			);
		}
		$get = static function ( $slug ) use ( $by_slug ) {
			return isset( $by_slug[ $slug ] ) ? $by_slug[ $slug ] : '';
		};
		return array(
			'colors' => $colors,
			'roles'  => array(
				'primary'    => $get( 'palette1' ),
				'secondary'  => $get( 'palette2' ),
				'heading'    => $get( 'palette3' ),
				'text'       => $get( 'palette4' ),
				'surface'    => $get( 'palette7' ),
				'background' => $get( 'palette9' ),
			),
		);
	}

	/**
	 * GeneratePress global colours.
	 *
	 * @return array
	 */
	private static function from_generatepress() {
		$settings = get_option( 'generate_settings' );
		if ( ! is_array( $settings ) || empty( $settings['global_colors'] ) || ! is_array( $settings['global_colors'] ) ) {
			return array();
		}
		$colors  = array();
		$by_slug = array();
		foreach ( $settings['global_colors'] as $item ) {
			if ( empty( $item['slug'] ) || empty( $item['color'] ) ) {
				continue;
			}
			$value                    = BuildWire_Util::color( $item['color'] );
			$by_slug[ $item['slug'] ] = $value;
			$colors[]                 = array(
				'slug'  => sanitize_key( $item['slug'] ),
				'name'  => isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : $item['slug'],
				'value' => $value,
				'var'   => 'var(--' . sanitize_key( $item['slug'] ) . ')',
			);
		}
		$get = static function ( array $slugs ) use ( $by_slug ) {
			foreach ( $slugs as $slug ) {
				if ( ! empty( $by_slug[ $slug ] ) ) {
					return $by_slug[ $slug ];
				}
			}
			return '';
		};
		return array(
			'colors' => $colors,
			'roles'  => array(
				'primary'    => $get( array( 'accent', 'accent-2' ) ),
				'text'       => $get( array( 'contrast', 'contrast-2' ) ),
				'heading'    => $get( array( 'contrast' ) ),
				'background' => $get( array( 'base-3', 'base' ) ),
				'surface'    => $get( array( 'base-2', 'base' ) ),
			),
		);
	}
}
