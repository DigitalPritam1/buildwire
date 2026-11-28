<?php
/**
 * Post-write checks. Every write returns warnings for settings that were saved but
 * will not do anything: unknown setting names, fonts the site cannot load, values
 * Elementor ignores, links to anchors that do not exist, and template problems.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Warning generator.
 */
final class BuildWire_Checks {

	/**
	 * Responsive suffixes Elementor appends to responsive controls.
	 *
	 * @var string[]
	 */
	private static $suffixes = array( '_widescreen', '_laptop', '_tablet_extra', '_tablet', '_mobile_extra', '_mobile' );

	/**
	 * Control name cache per widget or element type.
	 *
	 * @var array
	 */
	private static $controls = array();

	/**
	 * Every control of an element, including style controls Elementor normally skips
	 * outside the editor.
	 *
	 * @param string $type Widget name or element type.
	 * @return array|null Control definitions keyed by name, null when unknown.
	 */
	public static function controls_for( $type ) {
		if ( isset( self::$controls[ $type ] ) ) {
			return self::$controls[ $type ];
		}
		if ( ! BuildWire_Elementor::is_active() ) {
			return null;
		}
		$el = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $type );
		if ( ! $el ) {
			$el = \Elementor\Plugin::$instance->elements_manager->get_element_types( $type );
		}
		if ( ! $el || method_exists( $el, 'get_props_schema' ) ) {
			self::$controls[ $type ] = null;
			return null;
		}
		$perf     = '\Elementor\Core\Frontend\Performance';
		$switched = class_exists( $perf ) && method_exists( $perf, 'set_use_style_controls' );
		if ( $switched ) {
			call_user_func( array( $perf, 'set_use_style_controls' ), true );
		}
		$controls = $el->get_controls();
		if ( $switched ) {
			call_user_func( array( $perf, 'set_use_style_controls' ), false );
		}
		self::$controls[ $type ] = is_array( $controls ) ? $controls : array();
		return self::$controls[ $type ];
	}

	/**
	 * Is a setting key known for these controls.
	 *
	 * @param string $key      Setting key.
	 * @param array  $controls Controls.
	 * @return bool
	 */
	private static function known_key( $key, array $controls ) {
		if ( isset( $controls[ $key ] ) || in_array( $key, array( '__globals__', '__dynamic__', '_id', 'presetTitle', 'presetIcon' ), true ) ) {
			return true;
		}
		foreach ( self::$suffixes as $suffix ) {
			$len = strlen( $suffix );
			if ( strlen( $key ) > $len && substr( $key, -$len ) === $suffix && isset( $controls[ substr( $key, 0, -$len ) ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Font families the site can render.
	 *
	 * @return array Lowercase family => source.
	 */
	public static function available_fonts() {
		$fonts = array();
		if ( BuildWire_Elementor::is_active() && class_exists( '\Elementor\Fonts' ) ) {
			foreach ( (array) \Elementor\Fonts::get_fonts() as $family => $group ) {
				$fonts[ strtolower( $family ) ] = 'elementor:' . $group;
			}
		}
		foreach ( BuildWire_Fonts::families() as $family ) {
			$fonts[ strtolower( $family ) ] = 'buildwire';
		}
		$report = BuildWire_Tokens::report();
		if ( ! empty( $report['sources']['theme_json']['fonts'] ) ) {
			foreach ( $report['sources']['theme_json']['fonts'] as $font ) {
				$first = strtolower( trim( strtok( (string) $font['family'], ',' ), " \"'" ) );
				if ( '' !== $first && ! isset( $fonts[ $first ] ) ) {
					$fonts[ $first ] = 'theme';
				}
				if ( ! isset( $fonts[ strtolower( $font['name'] ) ] ) ) {
					$fonts[ strtolower( $font['name'] ) ] = 'theme';
				}
			}
		}
		foreach ( array( 'arial', 'helvetica', 'georgia', 'times new roman', 'verdana', 'tahoma', 'trebuchet ms', 'system-ui', 'sans-serif', 'serif', 'monospace', 'inherit' ) as $safe ) {
			$fonts[ $safe ] = 'system';
		}
		return $fonts;
	}

	/**
	 * Warnings for an Elementor tree.
	 *
	 * @param array $elements Elements.
	 * @param int   $post_id  Post id.
	 * @return string[]
	 */
	public static function elementor( array $elements, $post_id = 0 ) {
		$warnings = array();
		$anchors  = array();
		$links    = array();
		$fonts    = self::available_fonts();
		self::walk_elementor( $elements, $warnings, $anchors, $links, $fonts );
		$warnings = array_merge( $warnings, self::anchor_warnings( $links, $anchors ) );
		if ( $post_id ) {
			$warnings = array_merge( $warnings, self::template( $post_id ) );
		}
		return array_values( array_unique( $warnings ) );
	}

	/**
	 * Walk an Elementor tree collecting warnings, anchors and links.
	 *
	 * @param array $nodes    Nodes.
	 * @param array $warnings Warnings, by reference.
	 * @param array $anchors  Anchor ids, by reference.
	 * @param array $links    In-page links, by reference.
	 * @param array $fonts    Available fonts.
	 */
	private static function walk_elementor( array $nodes, array &$warnings, array &$anchors, array &$links, array $fonts ) {
		foreach ( $nodes as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$type     = isset( $el['widgetType'] ) ? $el['widgetType'] : ( isset( $el['elType'] ) ? $el['elType'] : '' );
			$id       = isset( $el['id'] ) ? $el['id'] : '?';
			$settings = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
			if ( ! empty( $settings['_element_id'] ) && is_string( $settings['_element_id'] ) ) {
				$anchors[] = $settings['_element_id'];
			}
			if ( isset( $settings['_cssid'] ) ) {
				$anchors[] = is_array( $settings['_cssid'] ) ? (string) ( isset( $settings['_cssid']['value'] ) ? $settings['_cssid']['value'] : '' ) : (string) $settings['_cssid'];
			}
			if ( isset( $settings['attributes']['value'] ) && is_array( $settings['attributes']['value'] ) ) {
				foreach ( $settings['attributes']['value'] as $attr ) {
					if ( isset( $attr['value']['key']['value'], $attr['value']['value']['value'] ) && 'id' === $attr['value']['key']['value'] ) {
						$anchors[] = (string) $attr['value']['value']['value'];
					}
				}
			}
			self::collect_links( $settings, $links );
			$controls = $type ? self::controls_for( $type ) : null;
			if ( is_array( $controls ) && $controls ) {
				$unknown = array();
				foreach ( $settings as $key => $value ) {
					if ( ! self::known_key( (string) $key, $controls ) ) {
						$unknown[] = $key;
						continue;
					}
					$base = (string) $key;
					foreach ( self::$suffixes as $suffix ) {
						if ( substr( $base, -strlen( $suffix ) ) === $suffix && isset( $controls[ substr( $base, 0, -strlen( $suffix ) ) ] ) ) {
							$base = substr( $base, 0, -strlen( $suffix ) );
							break;
						}
					}
					$ctype = isset( $controls[ $base ]['type'] ) ? $controls[ $base ]['type'] : '';
					if ( 'dimensions' === $ctype && is_array( $value ) ) {
						foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
							if ( isset( $value[ $side ] ) && '' !== $value[ $side ] && ! is_numeric( $value[ $side ] ) ) {
								$warnings[] = sprintf( 'Element %1$s (%2$s): %3$s.%4$s = "%5$s" is not a number, so Elementor ignores it. For centring use flex alignment (flex_justify_content, flex_align_items, _flex_align_self) instead of "auto".', $id, $type, $key, $side, $value[ $side ] );
							}
						}
					}
					if ( 'slider' === $ctype && is_array( $value ) && isset( $value['size'] ) && '' !== $value['size'] && ! is_numeric( $value['size'] ) ) {
						$warnings[] = sprintf( 'Element %1$s (%2$s): %3$s.size = "%4$s" is not a number, so Elementor ignores it.', $id, $type, $key, $value['size'] );
					}
					if ( 'select' === $ctype && is_scalar( $value ) && '' !== (string) $value && ! empty( $controls[ $base ]['options'] ) && is_array( $controls[ $base ]['options'] ) && ! isset( $controls[ $base ]['options'][ $value ] ) ) {
						$warnings[] = sprintf( 'Element %1$s (%2$s): %3$s = "%4$s" is not one of its options (%5$s).', $id, $type, $key, $value, implode( ', ', array_slice( array_keys( $controls[ $base ]['options'] ), 0, 12 ) ) );
					}
					if ( 'font' === $ctype && is_string( $value ) && '' !== $value && ! isset( $fonts[ strtolower( $value ) ] ) ) {
						$warnings[] = sprintf( 'Element %1$s (%2$s): font "%3$s" is not available on this site, so visitors see a fallback font. Add it with buildwire/add-font first.', $id, $type, $value );
					}
				}
				if ( $unknown ) {
					$warnings[] = sprintf( 'Element %1$s (%2$s): unknown setting(s) %3$s were saved but Elementor does not use them. Check names with buildwire/elementor-widget-schema.', $id, $type, implode( ', ', array_slice( $unknown, 0, 10 ) ) );
				}
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				self::walk_elementor( $el['elements'], $warnings, $anchors, $links, $fonts );
			}
		}
	}

	/**
	 * Collect in-page link targets from settings: link url fields, atomic url props
	 * and href attributes inside HTML text. Colour values are never mistaken for links.
	 *
	 * @param mixed $value Settings value.
	 * @param array $links Links, by reference.
	 * @param string $key  Current key.
	 */
	private static function collect_links( $value, array &$links, $key = '' ) {
		if ( is_array( $value ) ) {
			if ( isset( $value['$$type'] ) && 'url' === $value['$$type'] && isset( $value['value'] ) && is_string( $value['value'] ) ) {
				self::collect_links( $value['value'], $links, 'url' );
				return;
			}
			foreach ( $value as $k => $v ) {
				self::collect_links( $v, $links, (string) $k );
			}
			return;
		}
		if ( ! is_string( $value ) ) {
			return;
		}
		if ( 'url' === $key && preg_match( '/^#([A-Za-z][\w\-]*)$/', trim( $value ), $m ) ) {
			$links[] = $m[1];
		}
		if ( false !== strpos( $value, 'href' ) && preg_match_all( '/href=["\']#([A-Za-z][\w\-]*)["\']/', $value, $all ) ) {
			foreach ( $all[1] as $hash ) {
				$links[] = $hash;
			}
		}
	}

	/**
	 * Warnings for in-page links without a matching anchor.
	 *
	 * @param array $links   Link targets.
	 * @param array $anchors Anchor ids.
	 * @return string[]
	 */
	private static function anchor_warnings( array $links, array $anchors ) {
		$missing = array_diff( array_unique( $links ), $anchors );
		if ( ! $missing ) {
			return array();
		}
		return array( sprintf( 'Links point to #%s but no element on the page has that id. Add the anchor (classic Elementor: settings._element_id; atomic Elementor: settings._cssid; sections: "anchor") or change the link.', implode( ', #', $missing ) ) );
	}

	/**
	 * Warnings for block markup.
	 *
	 * @param string $content Post content.
	 * @param int    $post_id Post id.
	 * @return string[]
	 */
	public static function blocks( $content, $post_id = 0 ) {
		$warnings = array();
		preg_match_all( '/href=["\']#([A-Za-z][\w\-]*)["\']/', (string) $content, $links );
		preg_match_all( '/\sid=["\']([A-Za-z][\w\-]*)["\']/', (string) $content, $ids );
		preg_match_all( '/"anchor":"([A-Za-z][\w\-]*)"/', (string) $content, $anchor_attrs );
		$warnings = array_merge( $warnings, self::anchor_warnings( $links[1], array_merge( $ids[1], $anchor_attrs[1] ) ) );
		if ( $post_id ) {
			$warnings = array_merge( $warnings, self::template( $post_id ) );
		}
		return $warnings;
	}

	/**
	 * Template and theme compatibility warnings for a page.
	 *
	 * @param int $post_id Post id.
	 * @return string[]
	 */
	public static function template( $post_id ) {
		$warnings  = array();
		$template  = (string) get_post_meta( $post_id, '_wp_page_template', true );
		$elementor = BuildWire_Elementor::is_built_with( $post_id );
		if ( $elementor && wp_is_block_theme() ) {
			if ( 'elementor_header_footer' === $template ) {
				$warnings[] = 'This block theme has no PHP header or footer, so the "elementor_header_footer" template shows a plain fallback header. Use template "elementor_canvas" and build the header and footer as sections, or switch to a classic theme such as Hello Elementor.';
			} elseif ( '' === $template || 'default' === $template ) {
				$warnings[] = 'On this block theme the default template squeezes Elementor content into the theme content width. Use template "elementor_canvas" or "elementor_header_footer" for full-width sections.';
			}
		}
		return $warnings;
	}

	/**
	 * Page facts every write result carries, so a client notices outside changes.
	 *
	 * @param int $post_id Post id.
	 * @return array
	 */
	public static function page_facts( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}
		$template = (string) get_post_meta( $post_id, '_wp_page_template', true );
		return array(
			'template' => '' === $template ? 'default' : $template,
			'modified' => get_post_modified_time( 'c', true, $post ),
		);
	}
}
