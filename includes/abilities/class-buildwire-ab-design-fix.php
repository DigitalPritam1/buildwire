<?php
/**
 * Design fixes. Each one edits the page's own data (Elementor tree or blocks) and saves it
 * through BuildWire_Site, so it lands in the activity log with one-click undo.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Design fixes.
 */
final class BuildWire_Ab_Design_Fix {

	const SPACING = array( 0, 4, 8, 12, 16, 24, 32, 40, 48, 64, 80, 96, 128 );
	const TYPE    = array( 12, 14, 16, 18, 20, 24, 30, 36, 48, 60, 72 );

	/**
	 * Run a fix.
	 *
	 * @param string $slug    Fix slug.
	 * @param int    $post_id Post id.
	 * @return array|WP_Error
	 */
	public static function run( $slug, $post_id ) {
		$elementor = BuildWire_Elementor::is_built_with( $post_id );
		if ( 'fix-image-alts' === $slug ) {
			return self::alts( $post_id, $elementor );
		}
		if ( 'fix-headings' === $slug ) {
			return $elementor ? self::headings_elementor( $post_id ) : self::headings_blocks( $post_id );
		}
		if ( ! $elementor ) {
			if ( 'fix-color-contrast' === $slug ) {
				return self::contrast_blocks( $post_id );
			}
			return BuildWire_Util::error( 'elementor_only', __( 'This fix works on classic Elementor elements. On block pages, set spacing and sizes with theme presets (blocks-set-global-spacing, blocks-set-block-style).', 'buildwire' ) );
		}
		$tree    = BuildWire_Elementor::get_elements( $post_id );
		$changed = 0;
		$tree    = self::walk(
			$tree,
			static function ( $el ) use ( $slug, &$changed, $post_id ) {
				return self::fix_element( $slug, $el, $changed, $post_id );
			}
		);
		if ( ! $changed ) {
			return array(
				'ok'      => true,
				'changed' => 0,
				'note'    => 'Nothing to change.',
			);
		}
		/* translators: 1: fix, 2: count, 3: page. */
		return BuildWire_Site::write_elementor( 'buildwire/' . $slug, $post_id, $tree, sprintf( '%1$s: %2$d value(s) on page %3$d', $slug, $changed, $post_id ), array( 'changed_values' => $changed ) );
	}

	/**
	 * Map every element.
	 *
	 * @param array    $nodes    Nodes.
	 * @param callable $callback Callback.
	 * @return array
	 */
	private static function walk( array $nodes, callable $callback ) {
		foreach ( $nodes as $i => $el ) {
			$el = call_user_func( $callback, $el );
			if ( ! empty( $el['elements'] ) ) {
				$el['elements'] = self::walk( $el['elements'], $callback );
			}
			$nodes[ $i ] = $el;
		}
		return $nodes;
	}

	/**
	 * Nearest value in a scale.
	 *
	 * @param float $v     Value.
	 * @param array $scale Scale.
	 * @return float
	 */
	private static function snap( $v, array $scale ) {
		$best = $scale[0];
		foreach ( $scale as $s ) {
			if ( abs( $s - $v ) < abs( $best - $v ) ) {
				$best = $s;
			}
		}
		return $best;
	}

	/**
	 * Apply one fix to a classic element.
	 *
	 * @param string $slug    Fix.
	 * @param array  $el      Element.
	 * @param int    $changed Counter, by reference.
	 * @param int    $post_id Post id.
	 * @return array
	 */
	private static function fix_element( $slug, array $el, &$changed, $post_id ) {
		$s = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
		if ( 'fix-color-contrast' === $slug ) {
			return self::contrast_element( $el, $changed );
		}
		foreach ( $s as $key => $value ) {
			if ( 'fix-spacing-rhythm' === $slug && preg_match( '/^_?(padding|margin)(_tablet|_mobile)?$/', $key ) && is_array( $value ) && ( ! isset( $value['unit'] ) || 'px' === $value['unit'] ) ) {
				foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
					if ( isset( $value[ $side ] ) && '' !== $value[ $side ] && is_numeric( $value[ $side ] ) ) {
						$new = self::snap( abs( (float) $value[ $side ] ), self::SPACING ) * ( (float) $value[ $side ] < 0 ? -1 : 1 );
						if ( (float) $new !== (float) $value[ $side ] ) {
							$value[ $side ] = (string) $new;
							++$changed;
						}
					}
				}
				$s[ $key ] = $value;
			}
			if ( 'fix-typography-scale' === $slug && preg_match( '/typography_font_size(_tablet|_mobile)?$/', $key ) && is_array( $value ) && isset( $value['size'] ) && is_numeric( $value['size'] ) && ( ! isset( $value['unit'] ) || 'px' === $value['unit'] ) ) {
				$new = self::snap( (float) $value['size'], self::TYPE );
				if ( (float) $new !== (float) $value['size'] ) {
					$s[ $key ]['size'] = $new;
					++$changed;
				}
			}
			if ( 'fix-responsive-values' === $slug && preg_match( '/typography_font_size$/', $key ) && is_array( $value ) && isset( $value['size'] ) && (float) $value['size'] >= 40 && ( ! isset( $value['unit'] ) || 'px' === $value['unit'] ) && empty( $s[ $key . '_mobile' ]['size'] ) ) {
				$s[ $key . '_mobile' ] = array(
					'unit'  => 'px',
					'size'  => max( 28, (int) round( (float) $value['size'] * 0.62 ) ),
					'sizes' => array(),
				);
				++$changed;
			}
			if ( 'fix-responsive-values' === $slug && preg_match( '/^_?padding$/', $key ) && is_array( $value ) && empty( $s[ $key . '_mobile' ] ) ) {
				$top    = isset( $value['top'] ) && is_numeric( $value['top'] ) ? (float) $value['top'] : 0;
				$bottom = isset( $value['bottom'] ) && is_numeric( $value['bottom'] ) ? (float) $value['bottom'] : 0;
				if ( max( $top, $bottom ) >= 80 ) {
					$mobile                = $value;
					$mobile['top']         = (string) round( $top * 0.6 );
					$mobile['bottom']      = (string) round( $bottom * 0.6 );
					$mobile['isLinked']    = false;
					$s[ $key . '_mobile' ] = $mobile;
					++$changed;
				}
			}
			if ( 'normalize-to-tokens' === $slug && is_string( $value ) && preg_match( '/(^|_)color$/', $key ) && preg_match( '/^#[0-9a-f]{6}$/i', $value ) ) {
				$token = self::near_token( $value );
				if ( $token && strtolower( $token ) !== strtolower( $value ) ) {
					$s[ $key ] = $token;
					++$changed;
				}
			}
		}
		$el['settings'] = $s;
		return $el;
	}

	/**
	 * Site token colours.
	 *
	 * @return string[]
	 */
	private static function tokens() {
		static $list = null;
		if ( null === $list ) {
			$list   = array();
			$report = BuildWire_Tokens::report();
			array_walk_recursive(
				$report,
				static function ( $v ) use ( &$list ) {
					if ( is_string( $v ) && preg_match( '/^#[0-9a-f]{6}$/i', $v ) ) {
						$list[ strtolower( $v ) ] = true;
					}
				}
			);
			$list = array_keys( $list );
		}
		return $list;
	}

	/**
	 * Nearest token colour within a small distance.
	 *
	 * @param string $hex Colour.
	 * @return string
	 */
	private static function near_token( $hex ) {
		$rgb  = sscanf( strtolower( $hex ), '#%02x%02x%02x' );
		$best = '';
		$dist = 40.0;
		foreach ( self::tokens() as $t ) {
			$o = sscanf( $t, '#%02x%02x%02x' );
			$d = sqrt( pow( $rgb[0] - $o[0], 2 ) + pow( $rgb[1] - $o[1], 2 ) + pow( $rgb[2] - $o[2], 2 ) );
			if ( $d < $dist ) {
				$dist = $d;
				$best = $t;
			}
		}
		return $best;
	}

	/**
	 * Fix low contrast on a classic element with its own text and background colours.
	 *
	 * @param array $el      Element.
	 * @param int   $changed Counter.
	 * @return array
	 */
	private static function contrast_element( array $el, &$changed ) {
		$s  = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
		$bg = '';
		foreach ( array( 'background_color', '_background_color' ) as $key ) {
			if ( ! empty( $s[ $key ] ) && preg_match( '/^#[0-9a-f]{6}$/i', (string) $s[ $key ] ) ) {
				$bg = (string) $s[ $key ];
			}
		}
		foreach ( array( 'title_color', 'text_color', 'color', 'description_color', 'button_text_color' ) as $key ) {
			if ( empty( $s[ $key ] ) || ! preg_match( '/^#[0-9a-f]{6}$/i', (string) $s[ $key ] ) ) {
				continue;
			}
			$against = '' !== $bg ? $bg : ( ! empty( $s['button_background_color'] ) ? (string) $s['button_background_color'] : '#ffffff' );
			if ( ! preg_match( '/^#[0-9a-f]{6}$/i', $against ) ) {
				continue;
			}
			if ( BuildWire_Util::contrast( (string) $s[ $key ], $against ) < 4.5 ) {
				$s[ $key ] = BuildWire_Util::contrast( '#111111', $against ) >= BuildWire_Util::contrast( '#ffffff', $against ) ? '#111111' : '#ffffff';
				++$changed;
			}
		}
		$el['settings'] = $s;
		return $el;
	}

	/**
	 * Fix contrast on block pages by switching to the palette colour that reads best.
	 *
	 * @param int $post_id Post id.
	 * @return array|WP_Error
	 */
	private static function contrast_blocks( $post_id ) {
		$palette = array();
		foreach ( (array) wp_get_global_settings( array( 'color', 'palette' ) ) as $origin ) {
			foreach ( (array) $origin as $item ) {
				if ( isset( $item['slug'], $item['color'] ) && preg_match( '/^#[0-9a-f]{6}$/i', $item['color'] ) ) {
					$palette[ $item['slug'] ] = $item['color'];
				}
			}
		}
		$blocks  = parse_blocks( (string) get_post_field( 'post_content', $post_id ) );
		$changed = 0;
		foreach ( BuildWire_Blocks::walk( $blocks ) as $item ) {
			$at = (array) $item[1]['attrs'];
			if ( empty( $at['textColor'] ) || empty( $at['backgroundColor'] ) || ! isset( $palette[ $at['textColor'] ], $palette[ $at['backgroundColor'] ] ) ) {
				continue;
			}
			$bg = $palette[ $at['backgroundColor'] ];
			if ( BuildWire_Util::contrast( $palette[ $at['textColor'] ], $bg ) >= 4.5 ) {
				continue;
			}
			$best = '';
			$top  = 0;
			foreach ( $palette as $slug => $hex ) {
				$c = BuildWire_Util::contrast( $hex, $bg );
				if ( $c > $top ) {
					$top  = $c;
					$best = $slug;
				}
			}
			if ( $best && $top >= 4.5 ) {
				$blocks = BuildWire_Blocks::update_at(
					$blocks,
					$item[0],
					static function ( $b ) use ( $best ) {
						return BuildWire_Ab_Blocks::restyle( $b, array( 'text_color' => $best ) );
					}
				);
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				++$changed;
			}
		}
		if ( ! $changed ) {
			return array(
				'ok'      => true,
				'changed' => 0,
				'note'    => 'No palette colour pairs below 4.5:1 found.',
			);
		}
		return BuildWire_Site::write_blocks( 'buildwire/fix-color-contrast', $post_id, $blocks, sprintf( 'Fixed contrast on %d block(s)', $changed ) );
	}

	/**
	 * Heading levels on an Elementor page.
	 *
	 * @param int $post_id Post id.
	 * @return array|WP_Error
	 */
	private static function headings_elementor( $post_id ) {
		$tree    = BuildWire_Elementor::get_elements( $post_id );
		$seen_h1 = false;
		$prev    = 0;
		$changed = 0;
		$tree    = self::walk(
			$tree,
			static function ( $el ) use ( &$seen_h1, &$prev, &$changed ) {
				$kind = isset( $el['widgetType'] ) ? $el['widgetType'] : '';
				if ( 'heading' === $kind ) {
					$level = (int) substr( isset( $el['settings']['header_size'] ) ? (string) $el['settings']['header_size'] : 'h2', 1 );
				} elseif ( 'e-heading' === $kind ) {
					$level = (int) substr( isset( $el['settings']['tag']['value'] ) ? (string) $el['settings']['tag']['value'] : 'h2', 1 );
				} else {
					return $el;
				}
				$new = BuildWire_Ab_Design_Fix::level( $level, $seen_h1, $prev );
				if ( $new !== $level ) {
					++$changed;
					if ( 'heading' === $kind ) {
						$el['settings']['header_size'] = 'h' . $new;
					} else {
						$el['settings']['tag'] = array(
							'$$type' => 'string',
							'value'  => 'h' . $new,
						);
					}
				}
				return $el;
			}
		);
		if ( ! $changed ) {
			return array(
				'ok'      => true,
				'changed' => 0,
				'note'    => 'Heading levels are already in order.',
			);
		}
		return BuildWire_Site::write_elementor( 'buildwire/fix-headings', $post_id, $tree, sprintf( 'Fixed %1$d heading level(s) on page %2$d', $changed, $post_id ) );
	}

	/**
	 * Next level for a heading: one H1, no skipped levels.
	 *
	 * @param int  $level   Current level.
	 * @param bool $seen_h1 Seen an H1, by reference.
	 * @param int  $prev    Previous level, by reference.
	 * @return int
	 */
	public static function level( $level, &$seen_h1, &$prev ) {
		$level = max( 1, min( 6, (int) $level ) );
		if ( ! $seen_h1 && 0 === $prev ) {
			$level   = 1;
			$seen_h1 = true;
		} elseif ( 1 === $level ) {
			$level = 2;
		}
		if ( $prev && $level > $prev + 1 ) {
			$level = $prev + 1;
		}
		$prev = $level;
		return $level;
	}

	/**
	 * Heading levels on a block page.
	 *
	 * @param int $post_id Post id.
	 * @return array|WP_Error
	 */
	private static function headings_blocks( $post_id ) {
		$blocks  = parse_blocks( (string) get_post_field( 'post_content', $post_id ) );
		$seen_h1 = false;
		$prev    = 0;
		$changed = 0;
		foreach ( BuildWire_Blocks::walk( $blocks ) as $item ) {
			if ( 'core/heading' !== $item[1]['blockName'] ) {
				continue;
			}
			$level = isset( $item[1]['attrs']['level'] ) ? (int) $item[1]['attrs']['level'] : 2;
			$new   = self::level( $level, $seen_h1, $prev );
			if ( $new === $level ) {
				continue;
			}
			++$changed;
			$blocks = BuildWire_Blocks::update_at(
				$blocks,
				$item[0],
				static function ( $b ) use ( $level, $new ) {
					$b['attrs'] = (array) $b['attrs'];
					if ( 2 === $new ) {
						unset( $b['attrs']['level'] );
					} else {
						$b['attrs']['level'] = $new;
					}
					foreach ( $b['innerContent'] as $i => $chunk ) {
						if ( is_string( $chunk ) ) {
							$b['innerContent'][ $i ] = preg_replace( array( '/<h' . $level . '(\s|>)/', '/<\/h' . $level . '>/' ), array( '<h' . $new . '$1', '</h' . $new . '>' ), $chunk );
						}
					}
					$b['innerHTML'] = implode( '', array_filter( $b['innerContent'], 'is_string' ) );
					return $b;
				}
			);
			if ( is_wp_error( $blocks ) ) {
				return $blocks;
			}
		}
		if ( ! $changed ) {
			return array(
				'ok'      => true,
				'changed' => 0,
				'note'    => 'Heading levels are already in order.',
			);
		}
		return BuildWire_Site::write_blocks( 'buildwire/fix-headings', $post_id, $blocks, sprintf( 'Fixed %1$d heading level(s) on page %2$d', $changed, $post_id ) );
	}

	/**
	 * Fill missing alt text.
	 *
	 * @param int  $post_id   Post id.
	 * @param bool $elementor Elementor page.
	 * @return array|WP_Error
	 */
	private static function alts( $post_id, $elementor ) {
		$alt_for = static function ( $id ) {
			$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
			if ( '' === $alt ) {
				$alt = trim( preg_replace( '/[-_]+/', ' ', (string) get_the_title( $id ) ) );
			}
			return $alt;
		};
		if ( $elementor ) {
			$filled = array();
			$walk   = static function ( array $nodes ) use ( &$walk, &$filled, $alt_for ) {
				foreach ( $nodes as $el ) {
					$s = isset( $el['settings'] ) ? (array) $el['settings'] : array();
					foreach ( array( 'image', 'testimonial_image' ) as $key ) {
						$id = isset( $s[ $key ]['id'] ) ? (int) $s[ $key ]['id'] : 0;
						if ( isset( $s[ $key ]['value']['src']['value']['id']['value'] ) ) {
							$id = (int) $s[ $key ]['value']['src']['value']['id']['value'];
						}
						if ( $id && '' === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) {
							$alt = $alt_for( $id );
							if ( '' !== $alt && current_user_can( 'edit_post', $id ) ) {
								update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
								$filled[ $id ] = $alt;
							}
						}
					}
					if ( ! empty( $el['elements'] ) ) {
						$walk( $el['elements'] );
					}
				}
			};
			$walk( BuildWire_Elementor::get_elements( $post_id ) );
			BuildWire_Elementor::flush_post( $post_id );
			return array(
				'ok'     => true,
				'filled' => $filled,
				'note'   => 'Elementor reads alt text from the media library, so it was set there. Check that each one describes the picture.',
			);
		}
		$blocks = parse_blocks( (string) get_post_field( 'post_content', $post_id ) );
		$filled = array();
		foreach ( BuildWire_Blocks::walk( $blocks ) as $item ) {
			if ( 'core/image' !== $item[1]['blockName'] || empty( $item[1]['attrs']['id'] ) ) {
				continue;
			}
			$id = (int) $item[1]['attrs']['id'];
			$p  = new WP_HTML_Tag_Processor( (string) $item[1]['innerHTML'] );
			if ( ! $p->next_tag( 'img' ) || '' !== trim( (string) $p->get_attribute( 'alt' ) ) ) {
				continue;
			}
			$alt = $alt_for( $id );
			if ( '' === $alt ) {
				continue;
			}
			$blocks = BuildWire_Blocks::update_at(
				$blocks,
				$item[0],
				static function ( $b ) use ( $alt ) {
					foreach ( $b['innerContent'] as $i => $chunk ) {
						if ( is_string( $chunk ) && false !== strpos( $chunk, '<img' ) ) {
							$q = new WP_HTML_Tag_Processor( $chunk );
							if ( $q->next_tag( 'img' ) ) {
								$q->set_attribute( 'alt', $alt );
								$b['innerContent'][ $i ] = $q->get_updated_html();
							}
						}
					}
					$b['innerHTML'] = implode( '', array_filter( $b['innerContent'], 'is_string' ) );
					return $b;
				}
			);
			if ( is_wp_error( $blocks ) ) {
				return $blocks;
			}
			$filled[ $id ] = $alt;
		}
		if ( ! $filled ) {
			return array(
				'ok'     => true,
				'filled' => array(),
				'note'   => 'No images without alt text, or no library text to use.',
			);
		}
		$out = BuildWire_Site::write_blocks( 'buildwire/fix-image-alts', $post_id, $blocks, sprintf( 'Filled alt text on %d image(s)', count( $filled ) ) );
		if ( is_array( $out ) ) {
			$out['filled'] = $filled;
		}
		return $out;
	}
}
