<?php
/**
 * Elementor integration: detection, validation, saving and element edits.
 *
 * Pages are saved through Elementor's own Document::save(), so revisions, CSS
 * regeneration and caches behave exactly as when a person clicks Update.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor helpers.
 */
final class BuildWire_Elementor {

	const MAX_NODES = 2000;
	const MAX_DEPTH = 24;

	/**
	 * Is Elementor loaded.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance );
	}

	/**
	 * Elementor version.
	 *
	 * @return string
	 */
	public static function version() {
		return defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '';
	}

	/**
	 * Is an Elementor experiment active.
	 *
	 * @param string $name Experiment name.
	 * @return bool
	 */
	public static function experiment_active( $name ) {
		if ( ! self::is_active() || ! isset( \Elementor\Plugin::$instance->experiments ) ) {
			return false;
		}
		return (bool) \Elementor\Plugin::$instance->experiments->is_feature_active( $name );
	}

	/**
	 * Are atomic elements (editor v4) available.
	 *
	 * @return bool
	 */
	public static function atomic_active() {
		return self::experiment_active( 'e_atomic_elements' );
	}

	/**
	 * Is a widget registered.
	 *
	 * @param string $name Widget name.
	 * @return bool
	 */
	public static function widget_exists( $name ) {
		if ( ! self::is_active() ) {
			return false;
		}
		return (bool) \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $name );
	}

	/**
	 * Is a post built with Elementor.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public static function is_built_with( $post_id ) {
		return 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true );
	}

	/**
	 * Post types that support Elementor.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = get_option( 'elementor_cpt_support', array( 'page', 'post' ) );
		return is_array( $types ) ? $types : array( 'page', 'post' );
	}

	/**
	 * Remove generated CSS and caches for one post.
	 *
	 * @param int $post_id Post id.
	 */
	public static function flush_post( $post_id ) {
		if ( ! self::is_active() ) {
			return;
		}
		if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			\Elementor\Core\Files\CSS\Post::create( $post_id )->delete();
		}
		$document = \Elementor\Plugin::$instance->documents->get( $post_id, false );
		if ( $document && is_callable( array( $document, 'delete_cache' ) ) ) {
			$document->delete_cache();
		} else {
			delete_post_meta( $post_id, '_elementor_element_cache' );
		}
	}

	/**
	 * Current element tree.
	 *
	 * @param int $post_id Post id.
	 * @return array
	 */
	public static function get_elements( $post_id ) {
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_array( $raw ) ) {
			return $raw;
		}
		$data = json_decode( (string) $raw, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Element types allowed in layouts.
	 *
	 * @return string[]
	 */
	public static function allowed_element_types() {
		$types = array( 'container', 'section', 'column', 'widget', 'e-div-block', 'e-flexbox', 'e-grid' );
		/**
		 * Filter element types BuildWire accepts in Elementor layouts.
		 *
		 * @param string[] $types Element types.
		 */
		return (array) apply_filters( 'buildwire_elementor_element_types', $types );
	}

	/**
	 * Widgets BuildWire will not write, because they run raw code or markup.
	 *
	 * @return string[]
	 */
	public static function blocked_widgets() {
		$blocked = array( 'html', 'shortcode', 'code-highlight', 'e-component', 'form', 'login', 'lottie', 'template', 'sitemap' );
		/**
		 * Filter widgets BuildWire refuses to write. The defaults run raw HTML, scripts or
		 * shortcodes, which an AI client should not inject into a page.
		 *
		 * @param string[] $blocked Widget names.
		 */
		return (array) apply_filters( 'buildwire_elementor_blocked_widgets', $blocked );
	}

	/**
	 * Settings keys that are never written.
	 *
	 * @return string[]
	 */
	private static function blocked_settings() {
		return array( 'custom_css', '_attributes', 'custom_attributes', '_custom_css' );
	}

	/**
	 * Class for an atomic element type, if any.
	 *
	 * @param array $el Element.
	 * @return string
	 */
	private static function atomic_class( array $el ) {
		if ( ! self::is_active() ) {
			return '';
		}
		if ( 'widget' === $el['elType'] ) {
			$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( isset( $el['widgetType'] ) ? $el['widgetType'] : '' );
		} else {
			$widget = \Elementor\Plugin::$instance->elements_manager->get_element_types( $el['elType'] );
		}
		if ( ! $widget || ! method_exists( $widget, 'get_props_schema' ) ) {
			return '';
		}
		return get_class( $widget );
	}

	/**
	 * Validate and clean a layout. Returns the cleaned layout or a WP_Error listing
	 * every problem with its element path, so the client can fix it in one go.
	 *
	 * @param array $elements Elements.
	 * @return array|WP_Error
	 */
	public static function validate( array $elements, array $existing = array() ) {
		self::$unchanged = array();
		self::collect_settings( $existing, self::$unchanged );
		$errors = array();
		$count  = 0;
		$ids    = array();
		$clean  = self::validate_nodes( $elements, 0, 'elements', $errors, $count, $ids );
		if ( $count > self::MAX_NODES ) {
			$errors[] = sprintf( 'Layout has %d elements; the limit is %d.', $count, self::MAX_NODES );
		}
		if ( $errors ) {
			return BuildWire_Util::error(
				'invalid_layout',
				__( 'The Elementor layout has problems. Fix them and send it again.', 'buildwire' ),
				array( 'problems' => array_slice( $errors, 0, 40 ) )
			);
		}
		return $clean;
	}

	/**
	 * Prepare elements a client sent. Atomic elements may not bring their own style objects:
	 * a style is kept only when it is already on the page unchanged (so reading a page and
	 * writing it back keeps its design). New styling comes from named, validated fields in
	 * "style" and "style_mobile", which BuildWire turns into Elementor styles itself.
	 *
	 * @param array $elements Elements from the client.
	 * @param array $existing Current page tree.
	 * @return array|WP_Error
	 */
	public static function from_client( array $elements, array $existing = array() ) {
		$known = array();
		self::collect_styles( $existing, $known );
		$errors = array();
		$clean  = self::client_nodes( $elements, $known, 'elements', $errors );
		if ( $errors ) {
			return BuildWire_Util::error( 'invalid_layout', __( 'The Elementor layout has problems. Fix them and send it again.', 'buildwire' ), array( 'problems' => array_slice( $errors, 0, 40 ) ) );
		}
		return $clean;
	}

	/**
	 * Map existing local style ids to a normalised copy of each style.
	 *
	 * @param array $nodes Nodes.
	 * @param array $known Map, by reference.
	 */
	private static function collect_styles( array $nodes, array &$known ) {
		foreach ( $nodes as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			foreach ( isset( $el['styles'] ) && is_array( $el['styles'] ) ? $el['styles'] : array() as $id => $style ) {
				$known[ (string) $id ] = self::normalise( $style );
			}
			self::collect_styles( isset( $el['elements'] ) && is_array( $el['elements'] ) ? $el['elements'] : array(), $known );
		}
	}

	/**
	 * Stable JSON for comparing two styles.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function normalise( $value ) {
		$sort = static function ( $v ) use ( &$sort ) {
			if ( ! is_array( $v ) ) {
				return $v;
			}
			ksort( $v );
			return array_map( $sort, $v );
		};
		return (string) wp_json_encode( $sort( $value ) );
	}

	/**
	 * Walk client nodes.
	 *
	 * @param array  $nodes  Nodes.
	 * @param array  $known  Existing styles.
	 * @param string $path   Path label.
	 * @param array  $errors Errors, by reference.
	 * @return array
	 */
	private static function client_nodes( array $nodes, array $known, $path, array &$errors ) {
		foreach ( array_values( $nodes ) as $i => $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$here   = $path . '[' . $i . ']';
			$atomic = self::atomic_class( $el );
			$bad    = BuildWire_Util::css_like( isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array() );
			if ( '' !== $bad ) {
				$errors[] = $here . ': setting "' . $bad . '" looks like CSS or script. Settings take plain values such as 40, "#111111" or "center".';
			}
			if ( isset( $el['styles'] ) && is_array( $el['styles'] ) ) {
				$kept = array();
				foreach ( $el['styles'] as $id => $style ) {
					if ( isset( $known[ (string) $id ] ) && self::normalise( $style ) === $known[ (string) $id ] ) {
						$kept[ $id ] = $style;
					}
				}
				if ( isset( $el['settings']['classes']['value'] ) && is_array( $el['settings']['classes']['value'] ) ) {
					$el['settings']['classes']['value'] = array_values(
						array_filter(
							$el['settings']['classes']['value'],
							static function ( $class ) use ( $el, $kept ) {
								return ! isset( $el['styles'][ $class ] ) || isset( $kept[ $class ] );
							}
						)
					);
				}
				$el['styles'] = $kept;
			}
			if ( isset( $el['style'] ) || isset( $el['style_mobile'] ) ) {
				if ( ! $atomic ) {
					$errors[] = $here . ': "style" works on atomic elements only. For classic widgets, set the widget\'s own style controls in settings.';
				} else {
					$css    = BuildWire_Style::declarations( isset( $el['style'] ) && is_array( $el['style'] ) ? $el['style'] : array() );
					$mobile = BuildWire_Style::declarations( isset( $el['style_mobile'] ) && is_array( $el['style_mobile'] ) ? $el['style_mobile'] : array() );
					if ( is_wp_error( $css ) || is_wp_error( $mobile ) ) {
						$errors[] = $here . ': ' . ( is_wp_error( $css ) ? $css->get_error_message() : $mobile->get_error_message() );
					} elseif ( ! BuildWire_Emitter_Atomic::available() ) {
						$errors[] = $here . ': this Elementor version has no style converter.';
					} else {
						if ( empty( $el['id'] ) || ! preg_match( '/^[a-z0-9]+$/', (string) $el['id'] ) ) {
							$el['id'] = BuildWire_Util::hex_id();
						}
						BuildWire_Emitter_Atomic::style( $el, $css, $mobile );
					}
				}
			}
			unset( $el['style'], $el['style_mobile'] );
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::client_nodes( $el['elements'], $known, $here . '.elements', $errors );
			}
			$nodes[ $i ] = $el;
		}
		return array_values( $nodes );
	}

	/**
	 * Recursive validation.
	 *
	 * @param array  $nodes  Nodes.
	 * @param int    $depth  Depth.
	 * @param string $path   Path label.
	 * @param array  $errors Errors, by reference.
	 * @param int    $count  Node count, by reference.
	 * @param array  $ids    Seen ids, by reference.
	 * @return array
	 */
	private static function validate_nodes( array $nodes, $depth, $path, array &$errors, &$count, array &$ids ) {
		if ( $depth > self::MAX_DEPTH ) {
			$errors[] = $path . ': nesting is deeper than ' . self::MAX_DEPTH . ' levels.';
			return array();
		}
		$types   = self::allowed_element_types();
		$blocked = self::blocked_widgets();
		$out     = array();
		foreach ( array_values( $nodes ) as $i => $el ) {
			$here = $path . '[' . $i . ']';
			++$count;
			if ( ! is_array( $el ) ) {
				$errors[] = $here . ': must be an object.';
				continue;
			}
			$type = isset( $el['elType'] ) ? (string) $el['elType'] : '';
			if ( ! in_array( $type, $types, true ) ) {
				$errors[] = $here . ': elType "' . $type . '" is not allowed. Use one of: ' . implode( ', ', $types ) . '.';
				continue;
			}
			$id = isset( $el['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $el['id'] ) ) : '';
			if ( '' === $id || isset( $ids[ $id ] ) ) {
				$id = BuildWire_Util::hex_id();
			}
			$ids[ $id ] = true;
			$el['id']   = $id;
			if ( 'widget' === $type ) {
				$widget = isset( $el['widgetType'] ) ? (string) $el['widgetType'] : '';
				if ( in_array( $widget, $blocked, true ) || 0 === strpos( $widget, 'wp-widget-' ) ) {
					$errors[] = $here . ': widget "' . $widget . '" runs raw code or markup and is blocked. Use heading, text-editor, image, button or another content widget.';
					continue;
				}
				if ( ! self::widget_exists( $widget ) ) {
					$errors[] = $here . ': widget "' . $widget . '" is not registered on this site. Call buildwire/elementor-list-widgets.';
					continue;
				}
			}
			$settings = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
			$settings = self::strip_blocked( $settings );
			if ( self::atomic_class( $el ) ) {
				unset( $settings['attributes'] );
			} elseif ( ! isset( self::$unchanged[ $id ] ) || self::normalise( $settings ) !== self::$unchanged[ $id ] ) {
				foreach ( self::style_value_problems( $settings, self::control_types( $el ) ) as $problem ) {
					$errors[] = $here . ': ' . $problem;
				}
			}
			$el['settings'] = $settings ? self::clean_strings( $settings ) : array();
			if ( ! isset( $el['isInner'] ) ) {
				$el['isInner'] = $depth > 0;
			}
			$class = self::atomic_class( $el );
			if ( $class ) {
				self::validate_atomic( $el, $class, $here, $errors );
			}
			$children       = isset( $el['elements'] ) && is_array( $el['elements'] ) ? $el['elements'] : array();
			$el['elements'] = self::validate_nodes( $children, $depth + 1, $here . '.elements', $errors, $count, $ids );
			$out[]          = $el;
		}
		return $out;
	}

	/**
	 * Settings already on the page, by element id, as stable JSON. Settings sent back
	 * unchanged are not re-checked, so a page made by hand in Elementor stays editable.
	 *
	 * @var array
	 */
	private static $unchanged = array();

	/**
	 * Map element id => normalised settings.
	 *
	 * @param array $nodes Nodes.
	 * @param array $map   Map, by reference.
	 */
	private static function collect_settings( array $nodes, array &$map ) {
		foreach ( $nodes as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( isset( $el['id'] ) ) {
				$map[ (string) $el['id'] ] = self::normalise( isset( $el['settings'] ) ? $el['settings'] : array() );
			}
			self::collect_settings( isset( $el['elements'] ) && is_array( $el['elements'] ) ? $el['elements'] : array(), $map );
		}
	}

	/**
	 * Remove blocked keys (custom CSS, custom attributes) at any depth, including inside link
	 * controls and repeater items.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	private static function strip_blocked( array $settings ) {
		foreach ( $settings as $key => $value ) {
			if ( in_array( (string) $key, self::blocked_settings(), true ) ) {
				unset( $settings[ $key ] );
			} elseif ( is_array( $value ) ) {
				$settings[ $key ] = self::strip_blocked( $value );
			}
		}
		return $settings;
	}

	/**
	 * Control name => control type for a classic widget or element, where Elementor exposes it.
	 *
	 * @param array $el Element.
	 * @return array
	 */
	private static function control_types( array $el ) {
		if ( ! self::is_active() ) {
			return array();
		}
		$stack = 'widget' === $el['elType']
			? \Elementor\Plugin::$instance->widgets_manager->get_widget_types( isset( $el['widgetType'] ) ? $el['widgetType'] : '' )
			: \Elementor\Plugin::$instance->elements_manager->get_element_types( $el['elType'] );
		$types = array();
		if ( $stack && method_exists( $stack, 'get_controls' ) ) {
			foreach ( (array) $stack->get_controls() as $name => $control ) {
				$types[ $name ] = isset( $control['type'] ) ? (string) $control['type'] : '';
			}
		}
		return $types;
	}

	/**
	 * Elementor writes many setting values straight into the page's generated CSS. Text,
	 * HTML and URL controls are cleaned elsewhere; every other value must be a plain value
	 * that cannot end a CSS declaration: no ; { } < > or backslash, no url(), expression() or
	 * @import, units from a fixed list (never "custom"), numeric sizes and valid colours.
	 *
	 * @param array  $settings Settings.
	 * @param array  $types    Control types.
	 * @param string $path     Path prefix.
	 * @return string[] Problems.
	 */
	private static function style_value_problems( array $settings, array $types, $path = '' ) {
		$problems = array();
		$text     = array( 'text', 'textarea', 'wysiwyg', 'url', 'hidden', 'heading', 'raw_html', 'media', 'gallery', 'icons', 'repeater', 'nested-elements-repeater' );
		$units    = array( '', 'px', 'em', 'rem', '%', 'vw', 'vh', 'deg', 's', 'ms', 'fr' );
		foreach ( $settings as $key => $value ) {
			$name = '' === $path ? (string) $key : $path . '.' . $key;
			$type = '' === $path && isset( $types[ $key ] ) ? $types[ $key ] : '';
			if ( 'code' === $type ) {
				$problems[] = 'setting "' . $name . '" holds code and is not accepted.';
				continue;
			}
			if ( is_array( $value ) ) {
				if ( '' === $path && in_array( $type, $text, true ) && 'repeater' !== $type && 'nested-elements-repeater' !== $type ) {
					continue;
				}
				if ( isset( $value['unit'] ) && ! in_array( (string) $value['unit'], $units, true ) ) {
					$problems[] = 'setting "' . $name . '" uses the unit "' . sanitize_text_field( (string) $value['unit'] ) . '". Use px, em, rem, %, vw or vh.';
				}
				foreach ( array( 'size', 'top', 'right', 'bottom', 'left', 'horizontal', 'vertical', 'blur', 'spread' ) as $num ) {
					if ( isset( $value[ $num ] ) && '' !== $value[ $num ] && ! is_numeric( $value[ $num ] ) ) {
						$problems[] = 'setting "' . $name . '.' . $num . '" must be a number.';
					}
				}
				$problems = array_merge( $problems, self::style_value_problems( $value, $types, $name ) );
				continue;
			}
			if ( is_string( $value ) && in_array( (string) $key, array( '_css_classes', 'css_classes' ), true ) && ! preg_match( '/^[A-Za-z0-9 _-]*$/', $value ) ) {
				$problems[] = 'setting "' . $name . '" may contain only class names.';
				continue;
			}
			if ( is_string( $value ) && in_array( (string) $key, array( '_element_id', 'element_id' ), true ) && ! preg_match( '/^[A-Za-z0-9_-]*$/', $value ) ) {
				$problems[] = 'setting "' . $name . '" may contain only letters, digits, - and _.';
				continue;
			}
			if ( ! is_string( $value ) || ( '' === $path && in_array( $type, $text, true ) ) || in_array( (string) $key, array( 'title', 'text', 'editor', 'description', 'content', 'caption', 'html', 'url', 'link', 'alt', 'label', 'placeholder', 'tab_title', 'tab_content', 'item_title', 'item_description', 'testimonial_content', 'testimonial_name', 'testimonial_job', 'title_text', 'description_text', 'button_text' ), true ) ) {
				continue;
			}
			if ( preg_match( '/[;{}<>\\\\]|url\s*\(|expression\s*\(|@import|javascript:/i', $value ) ) {
				$problems[] = 'setting "' . $name . '" looks like CSS or script. Settings take plain values such as 40, "#111111" or "center".';
			} elseif ( 'color' === $type && '' !== $value && '' === BuildWire_Util::color( $value ) ) {
				$problems[] = 'setting "' . $name . '" is not a valid colour.';
			} elseif ( in_array( (string) $key, array( '_css_classes', 'css_classes' ), true ) && ! preg_match( '/^[A-Za-z0-9 _-]*$/', $value ) ) {
				$problems[] = 'setting "' . $name . '" may contain only class names.';
			} elseif ( in_array( (string) $key, array( '_element_id', 'element_id' ), true ) && ! preg_match( '/^[A-Za-z0-9_-]*$/', $value ) ) {
				$problems[] = 'setting "' . $name . '" may contain only letters, digits, - and _.';
			}
		}
		return $problems;
	}

	/**
	 * Post HTML allowed in Elementor text settings: wp_kses_post's list without style attributes,
	 * so no inline CSS can be saved.
	 *
	 * @return array
	 */
	private static function allowed_html() {
		static $allowed = null;
		if ( null === $allowed ) {
			$allowed = wp_kses_allowed_html( 'post' );
			foreach ( $allowed as $tag => $attrs ) {
				if ( is_array( $attrs ) ) {
					unset( $allowed[ $tag ]['style'] );
				}
			}
		}
		return $allowed;
	}

	/**
	 * Clean every string in a settings array that holds markup, whatever the key user's
	 * capabilities: no script, style tag, inline style attribute or event handler can be saved.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	private static function clean_strings( array $settings ) {
		foreach ( $settings as $key => $value ) {
			if ( is_array( $value ) ) {
				$settings[ $key ] = self::clean_strings( $value );
			} elseif ( is_string( $value ) && ( false !== strpos( $value, '<' ) || false !== stripos( $value, 'javascript:' ) ) ) {
				$settings[ $key ] = wp_kses( $value, self::allowed_html() );
			}
		}
		return $settings;
	}

	/**
	 * Validate atomic settings and styles with Elementor's own parsers.
	 *
	 * @param array  $el     Element, by reference.
	 * @param string $class  Element class.
	 * @param string $here   Path label.
	 * @param array  $errors Errors, by reference.
	 */
	private static function validate_atomic( array &$el, $class, $here, array &$errors ) {
		if ( ! isset( $el['styles'] ) || ! is_array( $el['styles'] ) ) {
			$el['styles'] = array();
		}
		foreach ( array( 'editor_settings', 'interactions' ) as $key ) {
			if ( ! isset( $el[ $key ] ) || ! is_array( $el[ $key ] ) ) {
				$el[ $key ] = array();
			}
		}
		if ( ! isset( $el['version'] ) ) {
			$el['version'] = '0.0';
		}
		if ( ! class_exists( '\Elementor\Modules\AtomicWidgets\Parsers\Props_Parser' ) ) {
			return;
		}
		$schema = call_user_func( array( $class, 'get_props_schema' ) );
		$result = \Elementor\Modules\AtomicWidgets\Parsers\Props_Parser::make( $schema )->validate( $el['settings'] );
		if ( ! $result->is_valid() ) {
			$errors[] = $here . ' (' . ( isset( $el['widgetType'] ) ? $el['widgetType'] : $el['elType'] ) . ') settings: ' . wp_json_encode( $result->errors()->all() ) . '. Read buildwire/elementor-widget-schema for the expected $$type shapes.';
		}
		foreach ( $el['styles'] as $style_id => $style ) {
			$variants = is_array( $style ) && isset( $style['variants'] ) && is_array( $style['variants'] ) ? array_keys( $style['variants'] ) : array();
			foreach ( $variants as $v ) {
				$el['styles'][ $style_id ]['variants'][ $v ]['custom_css'] = null;
			}
		}
		if ( $el['styles'] && class_exists( '\Elementor\Modules\AtomicWidgets\Parsers\Style_Parser' ) && class_exists( '\Elementor\Modules\AtomicWidgets\Styles\Style_Schema' ) ) {
			$parser = \Elementor\Modules\AtomicWidgets\Parsers\Style_Parser::make( \Elementor\Modules\AtomicWidgets\Styles\Style_Schema::get() );
			foreach ( $el['styles'] as $style_id => $style ) {
				$parsed = $parser->parse( is_array( $style ) ? $style : array() );
				if ( ! $parsed->is_valid() ) {
					$errors[] = $here . ' style ' . $style_id . ': ' . wp_json_encode( $parsed->errors()->all() );
				}
			}
		}
	}

	/**
	 * Save a full element tree through Elementor's document pipeline and read it back.
	 *
	 * @param int   $post_id  Post id.
	 * @param array $elements Validated elements.
	 * @return true|WP_Error
	 */
	public static function save( $post_id, array $elements ) {
		if ( ! self::is_active() ) {
			return BuildWire_Util::error( 'no_elementor', __( 'Elementor is not active on this site.', 'buildwire' ) );
		}
		$document = \Elementor\Plugin::$instance->documents->get( $post_id, false );
		if ( ! $document ) {
			return BuildWire_Util::error( 'no_document', __( 'Elementor could not load this post. Check that its post type supports Elementor.', 'buildwire' ) );
		}
		if ( ! self::is_built_with( $post_id ) ) {
			$document->set_is_built_with_elementor( true );
		}
		$saved = $document->save( array( 'elements' => $elements ) );
		if ( false === $saved ) {
			return BuildWire_Util::error( 'save_failed', __( 'Elementor refused to save the layout for this user.', 'buildwire' ) );
		}
		$stored = self::get_elements( $post_id );
		if ( count( self::flatten_ids( $stored ) ) !== count( self::flatten_ids( $elements ) ) ) {
			return BuildWire_Util::error( 'readback_mismatch', __( 'Elementor saved a different number of elements than were sent. Read the page and check the result.', 'buildwire' ) );
		}
		return true;
	}

	/**
	 * All element ids in a tree.
	 *
	 * @param array $nodes Nodes.
	 * @return string[]
	 */
	public static function flatten_ids( array $nodes ) {
		$ids = array();
		foreach ( $nodes as $el ) {
			if ( isset( $el['id'] ) ) {
				$ids[] = $el['id'];
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$ids = array_merge( $ids, self::flatten_ids( $el['elements'] ) );
			}
		}
		return $ids;
	}

	/**
	 * Compact outline of a tree.
	 *
	 * @param array $nodes Nodes.
	 * @param int   $depth Depth.
	 * @return array
	 */
	public static function outline( array $nodes, $depth = 0 ) {
		$out = array();
		foreach ( $nodes as $el ) {
			$type = isset( $el['widgetType'] ) ? $el['widgetType'] : ( isset( $el['elType'] ) ? $el['elType'] : '?' );
			$item = array(
				'id'   => isset( $el['id'] ) ? $el['id'] : '',
				'type' => $type,
			);
			$text = self::summary_text( $el );
			if ( '' !== $text ) {
				$item['text'] = $text;
			}
			if ( ! empty( $el['elements'] ) && $depth < 12 ) {
				$item['children'] = self::outline( $el['elements'], $depth + 1 );
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * Short visible text for an element.
	 *
	 * @param array $el Element.
	 * @return string
	 */
	private static function summary_text( array $el ) {
		$s = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
		foreach ( array( 'title', 'editor', 'text', 'paragraph', 'title_text', 'testimonial_content' ) as $key ) {
			if ( empty( $s[ $key ] ) ) {
				continue;
			}
			$value = $s[ $key ];
			if ( is_array( $value ) ) {
				$value = BuildWire_Emitter_Atomic::text_of( $value );
			}
			if ( is_string( $value ) ) {
				return wp_html_excerpt( wp_strip_all_tags( $value ), 80, '...' );
			}
		}
		return '';
	}

	/**
	 * Find an element by id.
	 *
	 * @param array  $nodes Nodes.
	 * @param string $id    Element id.
	 * @return array|null
	 */
	public static function find( array $nodes, $id ) {
		foreach ( $nodes as $el ) {
			if ( isset( $el['id'] ) && $el['id'] === $id ) {
				return $el;
			}
			if ( ! empty( $el['elements'] ) ) {
				$found = self::find( $el['elements'], $id );
				if ( $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * Apply a callback to the element with an id. Callback returns the new element or
	 * null to remove it.
	 *
	 * @param array    $nodes    Nodes.
	 * @param string   $id       Element id.
	 * @param callable $callback Callback.
	 * @param bool     $done     Set true when applied.
	 * @return array
	 */
	public static function map( array $nodes, $id, callable $callback, &$done ) {
		$out = array();
		foreach ( $nodes as $el ) {
			if ( isset( $el['id'] ) && $el['id'] === $id ) {
				$done = true;
				$new  = call_user_func( $callback, $el );
				if ( null !== $new ) {
					$out[] = $new;
				}
				continue;
			}
			if ( ! empty( $el['elements'] ) ) {
				$el['elements'] = self::map( $el['elements'], $id, $callback, $done );
			}
			$out[] = $el;
		}
		return $out;
	}

	/**
	 * Insert elements under a parent (or at root when parent is empty).
	 *
	 * @param array  $nodes    Nodes.
	 * @param string $parent   Parent id or ''.
	 * @param int    $position Index, -1 for the end.
	 * @param array  $new      Elements to insert.
	 * @param bool   $done     Set true when inserted.
	 * @return array
	 */
	public static function insert( array $nodes, $parent, $position, array $new, &$done ) {
		if ( '' === $parent ) {
			$done = true;
			return self::splice( $nodes, $position, $new );
		}
		return self::map(
			$nodes,
			$parent,
			static function ( $el ) use ( $position, $new ) {
				$el['elements'] = self::splice( isset( $el['elements'] ) ? $el['elements'] : array(), $position, $new );
				return $el;
			},
			$done
		);
	}

	/**
	 * Splice helper.
	 *
	 * @param array $list     List.
	 * @param int   $position Index, -1 for the end.
	 * @param array $new      Items.
	 * @return array
	 */
	private static function splice( array $list, $position, array $new ) {
		$list = array_values( $list );
		if ( $position < 0 || $position > count( $list ) ) {
			$position = count( $list );
		}
		array_splice( $list, $position, 0, $new );
		return $list;
	}

	/**
	 * Registered widgets with titles and categories.
	 *
	 * @param string $search Optional filter.
	 * @return array
	 */
	public static function list_widgets( $search = '' ) {
		if ( ! self::is_active() ) {
			return array();
		}
		$blocked = self::blocked_widgets();
		$out     = array();
		foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $name => $widget ) {
			if ( in_array( $name, $blocked, true ) || 0 === strpos( $name, 'common' ) || 0 === strpos( $name, 'wp-widget-' ) ) {
				continue;
			}
			$title = method_exists( $widget, 'get_title' ) ? wp_strip_all_tags( (string) $widget->get_title() ) : $name;
			if ( '' !== $search && false === stripos( $name . ' ' . $title, $search ) ) {
				continue;
			}
			$out[] = array(
				'name'   => $name,
				'title'  => $title,
				'atomic' => method_exists( $widget, 'get_props_schema' ),
			);
		}
		return $out;
	}

	/**
	 * Settings schema for one widget or atomic element.
	 *
	 * @param string $name Widget name or element type.
	 * @return array|WP_Error
	 */
	public static function widget_schema( $name ) {
		if ( ! self::is_active() ) {
			return BuildWire_Util::error( 'no_elementor', __( 'Elementor is not active on this site.', 'buildwire' ) );
		}
		$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $name );
		$kind   = 'widget';
		if ( ! $widget ) {
			$widget = \Elementor\Plugin::$instance->elements_manager->get_element_types( $name );
			$kind   = 'element';
		}
		if ( ! $widget ) {
			return BuildWire_Util::error( 'unknown_widget', __( 'No widget or element type with that name.', 'buildwire' ) );
		}
		if ( method_exists( $widget, 'get_props_schema' ) ) {
			$schema = array();
			foreach ( call_user_func( array( get_class( $widget ), 'get_props_schema' ) ) as $key => $prop ) {
				$schema[ $key ] = method_exists( $prop, 'jsonSerialize' ) ? $prop->jsonSerialize() : (string) $key;
			}
			return array(
				'name'        => $name,
				'kind'        => $kind,
				'format'      => 'atomic',
				'props'       => $schema,
				'styles_note' => 'Atomic styles live in element.styles keyed by a style id that is also listed in settings.classes. buildwire/elementor-update-element accepts named "style" values and converts them for you.',
			);
		}
		$all      = BuildWire_Checks::controls_for( $name );
		$controls = array();
		$groups   = array();
		foreach ( is_array( $all ) ? $all : array() as $key => $control ) {
			$type = isset( $control['type'] ) ? $control['type'] : '';
			if ( in_array( $type, array( 'section', 'tabs', 'tab', 'heading', 'divider', 'raw_html', 'deprecated_notice', 'alert', 'notice', 'button', 'popover_toggle' ), true ) && 'popover_toggle' !== $type ) {
				continue;
			}
			if ( false !== strpos( $key, '_pro' ) || 0 === strpos( $key, 'motion_fx' ) || 0 === strpos( $key, 'sticky' ) ) {
				continue;
			}
			$item = array( 'type' => $type );
			if ( isset( $control['tab'] ) ) {
				$item['tab'] = $control['tab'];
			}
			if ( isset( $control['default'] ) && '' !== $control['default'] && array() !== $control['default'] ) {
				$item['default'] = $control['default'];
			}
			if ( ! empty( $control['options'] ) && is_array( $control['options'] ) ) {
				$item['options'] = array_slice( array_keys( $control['options'] ), 0, 30 );
			}
			if ( ! empty( $control['size_units'] ) ) {
				$item['units'] = array_values( (array) $control['size_units'] );
			}
			if ( ! empty( $control['is_responsive'] ) || ! empty( $control['responsive'] ) ) {
				$item['responsive'] = true;
			}
			if ( ! empty( $control['fields'] ) && is_array( $control['fields'] ) ) {
				$item['fields'] = array_keys( $control['fields'] );
			}
			if ( ! empty( $control['condition'] ) ) {
				$item['condition'] = $control['condition'];
			}
			if ( ! empty( $control['groupPrefix'] ) ) {
				$groups[ rtrim( $control['groupPrefix'], '_' ) ] = isset( $control['groupType'] ) ? $control['groupType'] : 'group';
			}
			$controls[ $key ] = $item;
		}
		return array(
			'name'           => $name,
			'kind'           => $kind,
			'format'         => 'classic',
			'controls'       => $controls,
			'group_controls' => $groups,
			'responsive'     => 'Controls marked responsive accept _tablet and _mobile suffixes, for example padding_mobile or typography_font_size_tablet.',
			'common'         => 'All widgets also accept the common controls listed here with a leading underscore, such as _margin, _padding, _element_id, _flex_align_self and _flex_size.',
		);
	}
}
