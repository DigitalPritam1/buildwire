<?php
/**
 * Design toolset: server-side audits of a rendered page (Elementor or blocks) and fixes that
 * change the page through the normal, undoable write path.
 *
 * Audits read the HTML a visitor gets and the page's CSS, so they work for any builder. They
 * are heuristics: each finding says what was seen and how sure it is, and a browser check is
 * still the final word on looks.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Design audits and fixes.
 */
final class BuildWire_Ab_Design {

	/**
	 * Page models built in this request.
	 *
	 * @var array
	 */
	private static $models = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'buildwire_register_abilities', array( __CLASS__, 'register' ) );
	}

	/**
	 * Audits: slug => array( label, description, callback ).
	 *
	 * @return array
	 */
	public static function audits() {
		return array(
			'spacing-rhythm'     => array( __( 'Design: spacing rhythm', 'buildwire' ), 'Padding, margin and gap values that are off a 4px grid, and how many different values the page uses.', 'spacing' ),
			'column-balance'     => array( __( 'Design: column balance', 'buildwire' ), 'Rows whose columns hold very different amounts of content, so one side looks empty.', 'columns' ),
			'typography-scale'   => array( __( 'Design: type scale', 'buildwire' ), 'How many font sizes the page uses, body text that is too small, and headings that do not get smaller by level.', 'typography' ),
			'color-contrast'     => array( __( 'Design: colour contrast', 'buildwire' ), 'Text whose colour against its background is below WCAG AA (4.5:1, or 3:1 for large text).', 'contrast' ),
			'responsive'         => array( __( 'Design: mobile readiness', 'buildwire' ), 'Large font sizes and paddings with no smaller mobile value, fixed widths wider than a phone, and images without responsive sizes.', 'responsive' ),
			'headings'           => array( __( 'Design: heading structure', 'buildwire' ), 'Missing or repeated H1, skipped heading levels and empty headings.', 'headings' ),
			'images'             => array( __( 'Design: images', 'buildwire' ), 'Images without alt text, without width and height (layout shift), and very heavy files.', 'images' ),
			'buttons'            => array( __( 'Design: buttons', 'buildwire' ), 'Vague button text, buttons without links, and too many competing buttons in one section.', 'buttons' ),
			'brand-consistency'  => array( __( 'Design: brand consistency', 'buildwire' ), 'Colours and fonts on the page that are not in the site\'s design tokens.', 'brand' ),
			'empty-elements'     => array( __( 'Design: empty elements', 'buildwire' ), 'Empty containers, headings, paragraphs and buttons that leave gaps.', 'empty' ),
			'emphasis'           => array( __( 'Design: competing emphasis', 'buildwire' ), 'Text as large as the main heading in more than one place, so nothing stands out.', 'emphasis' ),
			'alignment'          => array( __( 'Design: alignment', 'buildwire' ), 'Sections that mix left, centre and right aligned text.', 'alignment' ),
			'line-length'        => array( __( 'Design: line length and walls of text', 'buildwire' ), 'Very long paragraphs and text blocks that are hard to read.', 'lines' ),
			'touch-targets'      => array( __( 'Design: tap targets', 'buildwire' ), 'Buttons and links that may be too small to tap on a phone.', 'touch' ),
			'section-order'      => array( __( 'Design: section order', 'buildwire' ), 'Whether the page opens with a clear hero and closes with a call to action.', 'order' ),
			'cta-presence'       => array( __( 'Design: calls to action', 'buildwire' ), 'Whether the page has a call to action, and one near the top.', 'cta' ),
			'above-fold'         => array( __( 'Design: first screen', 'buildwire' ), 'What a visitor sees first: a main heading, a short intro and a button.', 'fold' ),
		);
	}

	/**
	 * Register everything.
	 */
	public static function register() {
		$r = 'BuildWire_Reg';
		foreach ( self::audits() as $slug => $def ) {
			$check = $def[2];
			$r::add(
				'design',
				'read',
				'audit-' . $slug,
				$def[0],
				$def[1] . ' Works on Elementor and block pages from the rendered HTML.',
				array( 'post_id' => $r::post_id() ),
				array( 'post_id' ),
				static function ( $a ) use ( $check, $slug ) {
					$model = self::model( (int) $a['post_id'] );
					if ( is_wp_error( $model ) ) {
						return $model;
					}
					$findings = call_user_func( array( __CLASS__, 'check_' . $check ), $model );
					return array(
						'audit'    => $slug,
						'ok'       => ! $findings,
						'findings' => $findings,
					);
				},
				$r::can_read_post()
			);
		}

		$r::add(
			'design',
			'read',
			'design-score',
			__( 'Design: overall score', 'buildwire' ),
			'Run every design audit on a page and return a 0 to 100 score with the top problems to fix first.',
			array( 'post_id' => $r::post_id() ),
			array( 'post_id' ),
			static function ( $a ) {
				$model = self::model( (int) $a['post_id'] );
				if ( is_wp_error( $model ) ) {
					return $model;
				}
				$weights = array( 'high' => 8, 'medium' => 4, 'low' => 1 );
				$cap     = 12;
				$penalty = 0;
				$all     = array();
				$by      = array();
				$audits  = self::audits();
				foreach ( $audits as $slug => $def ) {
					$findings    = call_user_func( array( __CLASS__, 'check_' . $def[2] ), $model );
					$by[ $slug ] = count( $findings );
					$worst       = 0;
					foreach ( $findings as $f ) {
						$worst      = max( $worst, $weights[ $f['severity'] ] );
						$f['audit'] = $slug;
						$all[]      = $f;
					}
					// Each audit costs its worst finding plus one point per extra finding, up to a cap,
					// so one noisy audit cannot sink the whole score.
					$penalty += $findings ? min( $cap, $worst + count( $findings ) - 1 ) : 0;
				}
				$score = 100 - $penalty * 100 / ( count( $audits ) * $cap );
				usort(
					$all,
					static function ( $x, $y ) use ( $weights ) {
						return $weights[ $y['severity'] ] - $weights[ $x['severity'] ];
					}
				);
				return array(
					'score'    => (int) max( 0, round( $score ) ),
					'by_audit' => $by,
					'top'      => array_slice( $all, 0, 10 ),
					'note'     => 'Heuristic score from the rendered page. Check the preview at desktop and mobile widths too.',
				);
			},
			$r::can_read_post()
		);

		self::fixes();
	}

	/**
	 * Build the page model: rendered DOM facts plus style declarations per element.
	 *
	 * @param int $post_id Post id.
	 * @return array|WP_Error
	 */
	public static function model( $post_id ) {
		if ( isset( self::$models[ $post_id ] ) ) {
			return self::$models[ $post_id ];
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return BuildWire_Util::error( 'not_found', __( 'No post with that id.', 'buildwire' ) );
		}
		$elementor = BuildWire_Elementor::is_built_with( $post_id ) && BuildWire_Elementor::is_active();
		$css       = '';
		if ( $elementor ) {
			$html = (string) \Elementor\Plugin::$instance->frontend->get_builder_content( $post_id, true );
			if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
				$file = \Elementor\Core\Files\CSS\Post::create( $post_id );
				if ( method_exists( $file, 'get_content' ) ) {
					$css = (string) $file->get_content();
				}
			}
		} else {
			$html = do_blocks( $post->post_content );
		}
		$css   .= BuildWire_CSS::css( $post_id );
		$model  = array(
			'post_id'   => $post_id,
			'builder'   => $elementor ? 'elementor' : 'blocks',
			'css'       => $css,
			'rules'     => self::rules( $css ),
			'palette'   => self::palette(),
			'nodes'     => array(),
			'sections'  => array(),
			'headings'  => array(),
			'images'    => array(),
			'buttons'   => array(),
			'texts'     => array(),
			'tokens'    => BuildWire_Tokens::report(),
			'elements'  => $elementor ? BuildWire_Elementor::get_elements( $post_id ) : array(),
		);
		if ( '' !== trim( $html ) && class_exists( 'DOMDocument' ) ) {
			$dom      = new DOMDocument();
			$previous = libxml_use_internal_errors( true );
			$dom->loadHTML( '<?xml encoding="utf-8"?><div id="bw-root">' . $html . '</div>' );
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
			$root = $dom->getElementById( 'bw-root' );
			if ( $root ) {
				self::collect( $root, $model, -1, array() );
			}
		}
		self::$models[ $post_id ] = $model;
		return $model;
	}

	/**
	 * Theme palette slug => hex.
	 *
	 * @return array
	 */
	private static function palette() {
		$out = array();
		$set = wp_get_global_settings( array( 'color', 'palette' ) );
		foreach ( (array) $set as $origin ) {
			foreach ( (array) $origin as $item ) {
				if ( isset( $item['slug'], $item['color'] ) ) {
					$out[ $item['slug'] ] = strtolower( (string) $item['color'] );
				}
			}
		}
		return $out;
	}

	/**
	 * Parse CSS into selector => declarations (media queries keep their prefix).
	 *
	 * @param string $css CSS.
	 * @return array List of array( selector, decls, media ).
	 */
	private static function rules( $css ) {
		$out   = array();
		$css   = preg_replace( '#/\*.*?\*/#s', '', (string) $css );
		$media = '';
		$len   = strlen( $css );
		$depth = 0;
		$buf   = '';
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $css[ $i ];
			if ( '{' === $ch ) {
				$head = trim( $buf );
				$buf  = '';
				if ( 0 === strpos( $head, '@media' ) ) {
					$media = $head;
					++$depth;
					continue;
				}
				$end  = strpos( $css, '}', $i );
				$body = false === $end ? '' : substr( $css, $i + 1, $end - $i - 1 );
				$i    = false === $end ? $len : $end;
				$decl = array();
				foreach ( explode( ';', $body ) as $line ) {
					$parts = explode( ':', $line, 2 );
					if ( 2 === count( $parts ) ) {
						$decl[ strtolower( trim( $parts[0] ) ) ] = trim( str_replace( '!important', '', $parts[1] ) );
					}
				}
				$out[] = array( $head, $decl, $media );
				continue;
			}
			if ( '}' === $ch ) {
				if ( $depth > 0 ) {
					--$depth;
					$media = '';
				}
				$buf = '';
				continue;
			}
			$buf .= $ch;
		}
		return $out;
	}

	/**
	 * Declarations that apply to an element, from its inline style and from CSS rules that name
	 * its Elementor id or one of its classes (best effort; no full cascade).
	 *
	 * @param DOMElement $el    Element.
	 * @param array      $model Model.
	 * @return array{desktop:array,mobile:array}
	 */
	private static function styles_for( DOMElement $el, array $model ) {
		$desktop = array();
		$mobile  = array();
		$keys    = array();
		$id      = $el->getAttribute( 'data-id' );
		if ( '' !== $id ) {
			$keys[] = '.elementor-element-' . $id;
		}
		foreach ( preg_split( '/\s+/', trim( $el->getAttribute( 'class' ) ) ) as $class ) {
			if ( '' !== $class && 0 === strpos( $class, 'bw-' ) ) {
				$keys[] = '.' . $class;
			}
		}
		foreach ( $model['rules'] as $rule ) {
			foreach ( $keys as $key ) {
				if ( false !== strpos( $rule[0], $key ) ) {
					if ( false !== strpos( $rule[2], 'max-width' ) ) {
						$mobile = array_merge( $mobile, $rule[1] );
					} else {
						$desktop = array_merge( $desktop, $rule[1] );
					}
				}
			}
		}
		foreach ( explode( ';', $el->getAttribute( 'style' ) ) as $line ) {
			$parts = explode( ':', $line, 2 );
			if ( 2 === count( $parts ) ) {
				$desktop[ strtolower( trim( $parts[0] ) ) ] = trim( $parts[1] );
			}
		}
		foreach ( preg_split( '/\s+/', trim( $el->getAttribute( 'class' ) ) ) as $class ) {
			if ( preg_match( '/^has-([a-z0-9-]+)-color$/', $class, $m ) && isset( $model['palette'][ $m[1] ] ) ) {
				$desktop['color'] = $model['palette'][ $m[1] ];
			}
			if ( preg_match( '/^has-([a-z0-9-]+)-background-color$/', $class, $m ) && isset( $model['palette'][ $m[1] ] ) ) {
				$desktop['background-color'] = $model['palette'][ $m[1] ];
			}
		}
		return array(
			'desktop' => $desktop,
			'mobile'  => $mobile,
		);
	}

	/**
	 * Walk the DOM and record facts.
	 *
	 * @param DOMNode $node    Node.
	 * @param array   $model   Model, by reference.
	 * @param int     $section Current top-level section index.
	 * @param array   $inherit Inherited colour and background.
	 */
	private static function collect( DOMNode $node, array &$model, $section, array $inherit ) {
		foreach ( $node->childNodes as $child ) {
			if ( ! $child instanceof DOMElement || in_array( strtolower( $child->nodeName ), array( 'style', 'script', 'link', 'noscript', 'template' ), true ) ) {
				continue;
			}
			$here = $section;
			$cls  = ' ' . $child->getAttribute( 'class' ) . ' ';
			$wrapper = false !== strpos( $cls, ' elementor ' ) && $child->hasAttribute( 'data-elementor-id' );
			$in_root = $node instanceof DOMElement && 'bw-root' === $node->getAttribute( 'id' );
			$in_wrap = $node instanceof DOMElement && $node->hasAttribute( 'data-elementor-id' ) && $node->parentNode instanceof DOMElement && 'bw-root' === $node->parentNode->getAttribute( 'id' );
			$top     = ( $in_root && ! $wrapper ) || $in_wrap;
			if ( $top || false !== strpos( $cls, ' e-parent ' ) || false !== strpos( $cls, ' elementor-top-section ' ) ) {
				$here                       = count( $model['sections'] );
				$model['sections'][ $here ] = array(
					'headings' => 0,
					'buttons'  => 0,
					'words'    => 0,
					'aligns'   => array(),
					'first'    => '',
				);
			}
			$st    = self::styles_for( $child, $model );
			$color = isset( $st['desktop']['color'] ) ? self::hex( $st['desktop']['color'] ) : ( isset( $inherit['color'] ) ? $inherit['color'] : '' );
			$bg    = self::bg_of( $st['desktop'] ?? array(), isset( $inherit['bg'] ) ? $inherit['bg'] : '' );
			$tag   = strtolower( $child->nodeName );
			$text  = trim( preg_replace( '/\s+/', ' ', $child->textContent ) );
			$size  = isset( $st['desktop']['font-size'] ) ? self::px( $st['desktop']['font-size'] ) : 0;
			$node_info = array(
				'tag'     => $tag,
				'id'      => $child->getAttribute( 'data-id' ),
				'eid'     => isset( $inherit['eid'] ) ? $inherit['eid'] : '',
				'section' => $here,
				'styles'  => $st,
				'color'   => $color,
				'bg'      => $bg,
				'size'    => $size,
				'text'    => wp_html_excerpt( $text, 80, '...' ),
				'own'     => self::own_text( $child ),
				'align'   => isset( $st['desktop']['text-align'] ) ? $st['desktop']['text-align'] : '',
			);
			$model['nodes'][] = $node_info;
			if ( preg_match( '/^h[1-6]$/', $tag ) ) {
				$model['headings'][] = array_merge( $node_info, array( 'level' => (int) $tag[1] ) );
				if ( $here >= 0 ) {
					++$model['sections'][ $here ]['headings'];
					if ( '' === $model['sections'][ $here ]['first'] ) {
						$model['sections'][ $here ]['first'] = $tag;
					}
				}
			} elseif ( 'img' === $tag ) {
				$model['images'][] = array(
					'src'     => $child->getAttribute( 'src' ),
					'alt'     => $child->hasAttribute( 'alt' ) ? $child->getAttribute( 'alt' ) : null,
					'width'   => $child->getAttribute( 'width' ),
					'height'  => $child->getAttribute( 'height' ),
					'srcset'  => $child->getAttribute( 'srcset' ),
					'id'      => preg_match( '/wp-image-(\d+)/', $child->getAttribute( 'class' ), $m ) ? (int) $m[1] : 0,
					'section' => $here,
				);
			} elseif ( 'a' === $tag && preg_match( '/wp-block-button__link|elementor-button|wp-element-button|e-button/', $cls ) ) {
				$model['buttons'][] = array_merge( $node_info, array( 'href' => $child->getAttribute( 'href' ) ) );
				if ( $here >= 0 ) {
					++$model['sections'][ $here ]['buttons'];
				}
			} elseif ( in_array( $tag, array( 'p', 'li' ), true ) && '' !== $text ) {
				$model['texts'][] = array_merge( $node_info, array( 'words' => str_word_count( $text ) ) );
				if ( $here >= 0 ) {
					$model['sections'][ $here ]['words'] += str_word_count( $text );
					if ( '' !== $node_info['align'] ) {
						$model['sections'][ $here ]['aligns'][ $node_info['align'] ] = true;
					}
				}
			}
			self::collect(
				$child,
				$model,
				$here,
				array(
					'color' => $color,
					'bg'    => $bg,
					'eid'   => '' !== $node_info['id'] ? $node_info['id'] : $node_info['eid'],
				)
			);
		}
	}

	/**
	 * Whether an element has text of its own, not only inside child elements.
	 *
	 * @param DOMElement $el Element.
	 * @return bool
	 */
	private static function own_text( DOMElement $el ) {
		foreach ( $el->childNodes as $c ) {
			if ( XML_TEXT_NODE === $c->nodeType && '' !== trim( $c->textContent ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Effective background colour of an element: '#rrggbb', '' when none is known, or '?'
	 * when it sits on an image, so contrast cannot be judged. Gradients count as the average
	 * of their colours; translucent colours are blended over the parent background.
	 *
	 * @param array  $decl   Desktop declarations.
	 * @param string $parent Parent background.
	 * @return string
	 */
	private static function bg_of( array $decl, $parent ) {
		$raw = strtolower( trim( ( $decl['background-image'] ?? '' ) . ' ' . ( $decl['background'] ?? '' ) ) );
		if ( false !== strpos( $raw, 'url(' ) ) {
			return '?';
		}
		if ( false !== strpos( $raw, 'gradient(' ) ) {
			preg_match_all( '/#[0-9a-f]{3,8}\b|rgba?\([^)]*\)/', $raw, $m );
			$sum = array( 0, 0, 0 );
			$n   = 0;
			foreach ( $m[0] as $c ) {
				$h = self::blend( $c, $parent );
				if ( '' !== $h && '?' !== $h ) {
					$sum[0] += hexdec( substr( $h, 1, 2 ) );
					$sum[1] += hexdec( substr( $h, 3, 2 ) );
					$sum[2] += hexdec( substr( $h, 5, 2 ) );
					++$n;
				}
			}
			return $n ? sprintf( '#%02x%02x%02x', round( $sum[0] / $n ), round( $sum[1] / $n ), round( $sum[2] / $n ) ) : '?';
		}
		$color = $decl['background-color'] ?? ( $decl['background'] ?? '' );
		if ( '' === trim( (string) $color ) ) {
			return $parent;
		}
		$h = self::blend( $color, $parent );
		return '' === $h ? $parent : $h;
	}

	/**
	 * A CSS colour as #rrggbb, blended over the parent colour when translucent.
	 *
	 * @param string $c      Colour.
	 * @param string $parent Parent colour.
	 * @return string '' for none or transparent, '?' when the parent is unknown.
	 */
	private static function blend( $c, $parent ) {
		$c = strtolower( trim( (string) $c ) );
		if ( 'transparent' === $c ) {
			return '';
		}
		$alpha = 1.0;
		if ( preg_match( '/rgba?\(\s*\d+\s*,\s*\d+\s*,\s*\d+\s*[,\/]\s*([0-9.]+)(%?)/', $c, $m ) ) {
			$alpha = (float) $m[1] / ( '%' === $m[2] ? 100 : 1 );
		} elseif ( preg_match( '/#[0-9a-f]{6}([0-9a-f]{2})\b/', $c, $m ) ) {
			$alpha = hexdec( $m[1] ) / 255;
		}
		$h = self::hex( $c );
		if ( '' === $h || $alpha <= 0.01 ) {
			return '';
		}
		if ( $alpha >= 0.99 ) {
			return $h;
		}
		if ( '' === $parent || '?' === $parent ) {
			return '?';
		}
		$mix = array();
		for ( $i = 1; $i <= 5; $i += 2 ) {
			$mix[] = round( hexdec( substr( $h, $i, 2 ) ) * $alpha + hexdec( substr( $parent, $i, 2 ) ) * ( 1 - $alpha ) );
		}
		return vsprintf( '#%02x%02x%02x', $mix );
	}

	/**
	 * Normalise a CSS colour to #rrggbb, or ''.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	private static function hex( $v ) {
		$v = strtolower( trim( (string) $v ) );
		if ( preg_match( '/#([0-9a-f]{6})\b/', $v, $m ) ) {
			return '#' . $m[1];
		}
		if ( preg_match( '/#([0-9a-f])([0-9a-f])([0-9a-f])\b/', $v, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		if ( preg_match( '/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/', $v, $m ) ) {
			return sprintf( '#%02x%02x%02x', $m[1], $m[2], $m[3] );
		}
		if ( 'white' === $v ) {
			return '#ffffff';
		}
		if ( 'black' === $v ) {
			return '#000000';
		}
		return '';
	}

	/**
	 * Pixels from a CSS length (rem/em at 16px), 0 when unknown.
	 *
	 * @param string $v Value.
	 * @return float
	 */
	private static function px( $v ) {
		$v = trim( (string) $v );
		if ( preg_match( '/^(-?[0-9.]+)px$/', $v, $m ) ) {
			return (float) $m[1];
		}
		if ( preg_match( '/^(-?[0-9.]+)r?em$/', $v, $m ) ) {
			return (float) $m[1] * 16;
		}
		if ( preg_match( '/clamp\([^,]+,[^,]+,\s*([0-9.]+)(px|rem)/', $v, $m ) ) {
			return 'rem' === $m[2] ? (float) $m[1] * 16 : (float) $m[1];
		}
		return 0;
	}

	/**
	 * One finding.
	 *
	 * @param string $severity high, medium or low.
	 * @param string $message  What was seen.
	 * @param array  $where    Element id, text or path.
	 * @param string $fix      Suggested tool.
	 * @return array
	 */
	private static function f( $severity, $message, array $where = array(), $fix = '' ) {
		$out = array(
			'severity' => $severity,
			'message'  => $message,
		);
		if ( $where ) {
			$out['where'] = $where;
		}
		if ( $fix ) {
			$out['fix'] = $fix;
		}
		return $out;
	}

	/**
	 * Spacing.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_spacing( array $m ) {
		$values = array();
		$off    = array();
		foreach ( $m['nodes'] as $n ) {
			foreach ( $n['styles']['desktop'] as $prop => $value ) {
				if ( preg_match( '/^(padding|margin|gap|row-gap|column-gap)/', $prop ) ) {
					foreach ( preg_split( '/\s+/', $value ) as $part ) {
						$px = self::px( $part );
						if ( $px > 0 ) {
							$values[ (string) $px ] = true;
							if ( fmod( $px, 4 ) !== 0.0 ) {
								$off[] = ( $n['id'] ? $n['id'] : ( $n['eid'] ? $n['eid'] . ' (' . $n['text'] . ')' : $n['text'] ) );
							}
						}
					}
				}
			}
		}
		$out = array();
		if ( count( $values ) > 10 ) {
			$out[] = self::f( 'medium', sprintf( 'The page uses %d different spacing values. A rhythm of 6 to 8 steps (8, 16, 24, 32, 48, 64...) looks calmer.', count( $values ) ), array(), 'buildwire/fix-spacing-rhythm' );
		}
		if ( $off ) {
			$out[] = self::f( 'low', sprintf( '%d spacing values are off the 4px grid.', count( $off ) ), array( 'elements' => array_slice( array_values( array_unique( $off ) ), 0, 10 ) ), 'buildwire/fix-spacing-rhythm' );
		}
		return $out;
	}

	/**
	 * Column balance (Elementor rows and core/columns).
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_columns( array $m ) {
		$out  = array();
		$rows = array();
		if ( 'elementor' === $m['builder'] ) {
			$walk = static function ( array $nodes ) use ( &$walk, &$rows ) {
				foreach ( $nodes as $el ) {
					$kids = isset( $el['elements'] ) ? (array) $el['elements'] : array();
					if ( count( $kids ) >= 2 && isset( $el['settings']['flex_direction'] ) && 'row' === $el['settings']['flex_direction'] ) {
						$sizes = array();
						foreach ( $kids as $k ) {
							$sizes[] = strlen( wp_strip_all_tags( wp_json_encode( $k ) ) );
						}
						$rows[] = array( $el['id'], $sizes );
					}
					$walk( $kids );
				}
			};
			$walk( $m['elements'] );
		} else {
			foreach ( BuildWire_Blocks::walk( parse_blocks( (string) get_post_field( 'post_content', $m['post_id'] ) ) ) as $item ) {
				if ( 'core/columns' === $item[1]['blockName'] && count( $item[1]['innerBlocks'] ) >= 2 ) {
					$sizes = array();
					foreach ( $item[1]['innerBlocks'] as $col ) {
						$sizes[] = strlen( trim( wp_strip_all_tags( serialize_block( $col ) ) ) );
					}
					$rows[] = array( $item[0], $sizes );
				}
			}
		}
		foreach ( $rows as $row ) {
			$max = max( $row[1] );
			$min = min( $row[1] );
			if ( $max > 200 && $min * 3 < $max ) {
				$out[] = self::f( 'medium', 'One column holds far more content than another, so the row looks lopsided.', array( 'row' => $row[0] ), 'Move content between columns or use a single column.' );
			}
		}
		return $out;
	}

	/**
	 * Typography scale.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_typography( array $m ) {
		$sizes = array();
		$out   = array();
		foreach ( $m['nodes'] as $n ) {
			if ( $n['size'] > 0 ) {
				$sizes[ (string) $n['size'] ] = true;
			}
		}
		if ( count( $sizes ) > 7 ) {
			$out[] = self::f( 'medium', sprintf( 'The page uses %d font sizes. Five or six sizes make a clearer hierarchy.', count( $sizes ) ), array( 'sizes' => array_keys( $sizes ) ), 'buildwire/fix-typography-scale' );
		}
		foreach ( $m['texts'] as $t ) {
			if ( $t['size'] > 0 && $t['size'] < 14 ) {
				$out[] = self::f( 'medium', sprintf( 'Body text at %spx is hard to read; use 16px or more.', $t['size'] ), array( 'text' => $t['text'] ), 'buildwire/fix-typography-scale' );
			}
		}
		$by = array();
		foreach ( $m['headings'] as $h ) {
			if ( $h['size'] > 0 ) {
				$by[ $h['level'] ] = isset( $by[ $h['level'] ] ) ? max( $by[ $h['level'] ], $h['size'] ) : $h['size'];
			}
		}
		ksort( $by );
		$prev = null;
		foreach ( $by as $level => $size ) {
			if ( null !== $prev && $size > $prev ) {
				$out[] = self::f( 'low', sprintf( 'H%d is larger than a higher heading level, which muddles the hierarchy.', $level ) );
			}
			$prev = $size;
		}
		return $out;
	}

	/**
	 * Contrast.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_contrast( array $m ) {
		$out  = array();
		$seen = array();
		foreach ( $m['nodes'] as $n ) {
			if ( empty( $n['own'] ) || '' === $n['color'] || '' === $n['bg'] || '?' === $n['bg'] ) {
				continue;
			}
			$ratio = BuildWire_Util::contrast( $n['color'], $n['bg'] );
			$need  = $n['size'] >= 24 ? 3 : 4.5;
			$key   = $n['color'] . $n['bg'];
			if ( $ratio < $need && ! isset( $seen[ $key ] ) ) {
				$seen[ $key ] = true;
				$out[]        = self::f( $ratio < 3 ? 'high' : 'medium', sprintf( 'Text %1$s on %2$s has contrast %3$.1f:1 (needs %4$s:1).', $n['color'], $n['bg'], $ratio, $need ), array( 'element' => ( $n['id'] ? $n['id'] : ( $n['eid'] ? $n['eid'] . ' (' . $n['text'] . ')' : $n['text'] ) ) ), 'buildwire/fix-color-contrast' );
			}
		}
		return $out;
	}

	/**
	 * Mobile readiness.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_responsive( array $m ) {
		$out = array();
		foreach ( $m['nodes'] as $n ) {
			if ( $n['size'] >= 44 && empty( $n['styles']['mobile']['font-size'] ) && false === strpos( isset( $n['styles']['desktop']['font-size'] ) ? $n['styles']['desktop']['font-size'] : '', 'clamp' ) ) {
				$out[] = self::f( 'medium', sprintf( 'A %spx font size has no smaller mobile size, so it may overflow phones.', $n['size'] ), array( 'element' => ( $n['id'] ? $n['id'] : ( $n['eid'] ? $n['eid'] . ' (' . $n['text'] . ')' : $n['text'] ) ) ), 'buildwire/fix-responsive-values' );
			}
			foreach ( array( 'width', 'min-width' ) as $prop ) {
				if ( isset( $n['styles']['desktop'][ $prop ] ) && self::px( $n['styles']['desktop'][ $prop ] ) > 420 ) {
					$out[] = self::f( 'medium', sprintf( 'A fixed %1$s of %2$s is wider than a phone.', $prop, $n['styles']['desktop'][ $prop ] ), array( 'element' => $n['id'] ), 'Use a percentage or max-width.' );
				}
			}
		}
		foreach ( $m['images'] as $img ) {
			if ( '' === $img['srcset'] && $img['id'] ) {
				$out[] = self::f( 'low', 'An image has no responsive sizes (srcset), so phones download the full image.', array( 'image' => $img['src'] ) );
			}
		}
		return array_slice( $out, 0, 25 );
	}

	/**
	 * Headings.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_headings( array $m ) {
		$out = array();
		$h1  = 0;
		$prev = 0;
		foreach ( $m['headings'] as $h ) {
			if ( 1 === $h['level'] ) {
				++$h1;
			}
			if ( '' === $h['text'] ) {
				$out[] = self::f( 'medium', 'An empty heading.', array( 'element' => $h['id'] ), 'buildwire/fix-headings' );
			}
			if ( $prev && $h['level'] > $prev + 1 ) {
				$out[] = self::f( 'low', sprintf( 'Heading level jumps from H%1$d to H%2$d.', $prev, $h['level'] ), array( 'text' => $h['text'] ), 'buildwire/fix-headings' );
			}
			$prev = $h['level'];
		}
		if ( 0 === $h1 ) {
			$out[] = self::f( 'high', 'The page has no H1. The main heading should be an H1.', array(), 'buildwire/fix-headings' );
		} elseif ( $h1 > 1 ) {
			$out[] = self::f( 'medium', sprintf( 'The page has %d H1 headings; keep one.', $h1 ), array(), 'buildwire/fix-headings' );
		}
		return $out;
	}

	/**
	 * Images.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_images( array $m ) {
		$out = array();
		foreach ( $m['images'] as $img ) {
			if ( null === $img['alt'] || '' === trim( (string) $img['alt'] ) ) {
				$out[] = self::f( 'high', 'An image has no alt text.', array( 'image' => $img['src'], 'id' => $img['id'] ), 'buildwire/fix-image-alts' );
			}
			if ( '' === $img['width'] || '' === $img['height'] ) {
				$out[] = self::f( 'low', 'An image has no width and height, which can make the page jump while loading.', array( 'image' => $img['src'] ) );
			}
			if ( $img['id'] ) {
				$file = get_attached_file( $img['id'] );
				if ( $file && file_exists( $file ) && filesize( $file ) > 400 * 1024 ) {
					$out[] = self::f( 'medium', sprintf( 'The original image file is %s; compress it or upload a smaller one.', size_format( filesize( $file ) ) ), array( 'id' => $img['id'] ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Buttons.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_buttons( array $m ) {
		$out   = array();
		$vague = array( 'click here', 'learn more', 'read more', 'submit', 'button', 'click', 'here', 'more' );
		$texts = array();
		foreach ( $m['buttons'] as $b ) {
			$label = strtolower( trim( $b['text'] ) );
			if ( in_array( $label, $vague, true ) ) {
				$out[] = self::f( 'low', sprintf( 'Button "%s" does not say what happens next. Name the action ("Book a table", "Get the price list").', $b['text'] ), array( 'element' => $b['id'] ), 'buildwire/elementor-set-text or buildwire/blocks-update-text' );
			}
			if ( '' === trim( (string) $b['href'] ) || '#' === $b['href'] ) {
				$out[] = self::f( 'high', sprintf( 'Button "%s" has no link.', $b['text'] ), array( 'element' => $b['id'] ), 'buildwire/elementor-set-link' );
			}
			$texts[ $label ] = isset( $texts[ $label ] ) ? $texts[ $label ] + 1 : 1;
		}
		foreach ( $m['sections'] as $i => $s ) {
			if ( $s['buttons'] > 3 ) {
				$out[] = self::f( 'medium', sprintf( 'Section %1$d has %2$d buttons competing for attention. Keep one main action.', $i + 1, $s['buttons'] ) );
			}
		}
		return $out;
	}

	/**
	 * Brand consistency against design tokens.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_brand( array $m ) {
		$known = array();
		array_walk_recursive(
			$m['tokens'],
			static function ( $v ) use ( &$known ) {
				if ( is_string( $v ) && preg_match( '/^#[0-9a-f]{6}$/i', $v ) ) {
					$known[ strtolower( $v ) ] = true;
				}
			}
		);
		foreach ( $m['palette'] as $hex ) {
			$known[ self::hex( $hex ) ] = true;
		}
		$known['#ffffff'] = true;
		$known['#000000'] = true;
		$off              = array();
		foreach ( $m['nodes'] as $n ) {
			foreach ( array( 'color', 'background-color' ) as $prop ) {
				$hex = isset( $n['styles']['desktop'][ $prop ] ) ? self::hex( $n['styles']['desktop'][ $prop ] ) : '';
				if ( '' !== $hex && ! isset( $known[ $hex ] ) ) {
					$off[ $hex ] = true;
				}
			}
		}
		if ( count( $known ) <= 2 ) {
			return array( self::f( 'low', 'The site has no design tokens to compare against. Set global colours in Elementor or theme.json.' ) );
		}
		return $off ? array( self::f( 'medium', sprintf( '%d colours on the page are not in the site palette.', count( $off ) ), array( 'colours' => array_slice( array_keys( $off ), 0, 12 ) ), 'buildwire/normalize-to-tokens' ) ) : array();
	}

	/**
	 * Empty elements.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_empty( array $m ) {
		$out = array();
		foreach ( $m['headings'] as $h ) {
			if ( '' === $h['text'] ) {
				$out[] = self::f( 'medium', 'Empty heading.', array( 'element' => $h['id'] ) );
			}
		}
		foreach ( $m['buttons'] as $b ) {
			if ( '' === trim( $b['text'] ) ) {
				$out[] = self::f( 'high', 'Button with no text.', array( 'element' => $b['id'] ) );
			}
		}
		if ( 'elementor' === $m['builder'] ) {
			$walk = static function ( array $nodes ) use ( &$walk, &$out ) {
				foreach ( $nodes as $el ) {
					if ( 'widget' !== $el['elType'] && empty( $el['elements'] ) ) {
						$out[] = BuildWire_Ab_Design::finding( 'low', 'Empty container.', array( 'element' => $el['id'] ) );
					}
					if ( ! empty( $el['elements'] ) ) {
						$walk( $el['elements'] );
					}
				}
			};
			$walk( $m['elements'] );
		} else {
			foreach ( BuildWire_Blocks::walk( parse_blocks( (string) get_post_field( 'post_content', $m['post_id'] ) ) ) as $item ) {
				$b = $item[1];
				if ( in_array( $b['blockName'], array( 'core/paragraph', 'core/heading' ), true ) && '' === trim( wp_strip_all_tags( $b['innerHTML'] ) ) ) {
					$out[] = self::f( 'low', 'Empty ' . str_replace( 'core/', '', $b['blockName'] ) . ' block.', array( 'path' => $item[0] ) );
				}
				if ( in_array( $b['blockName'], array( 'core/group', 'core/column' ), true ) && empty( $b['innerBlocks'] ) ) {
					$out[] = self::f( 'low', 'Empty ' . str_replace( 'core/', '', $b['blockName'] ) . ' block.', array( 'path' => $item[0] ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Public finding builder for closures.
	 *
	 * @param string $severity Severity.
	 * @param string $message  Message.
	 * @param array  $where    Where.
	 * @return array
	 */
	public static function finding( $severity, $message, array $where = array() ) {
		return self::f( $severity, $message, $where );
	}

	/**
	 * Competing emphasis.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_emphasis( array $m ) {
		$h1 = 0;
		foreach ( $m['headings'] as $h ) {
			if ( 1 === $h['level'] && $h['size'] > $h1 ) {
				$h1 = $h['size'];
			}
		}
		if ( ! $h1 ) {
			return array();
		}
		$big = 0;
		foreach ( $m['nodes'] as $n ) {
			if ( $n['size'] >= $h1 && 'h1' !== $n['tag'] && '' !== $n['text'] ) {
				++$big;
			}
		}
		return $big ? array( self::f( 'medium', sprintf( '%d other elements are as large as the main heading, so it does not stand out.', $big ), array(), 'buildwire/fix-typography-scale' ) ) : array();
	}

	/**
	 * Alignment.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_alignment( array $m ) {
		$out = array();
		foreach ( $m['sections'] as $i => $s ) {
			if ( count( $s['aligns'] ) > 1 ) {
				$out[] = self::f( 'low', sprintf( 'Section %1$d mixes %2$s text alignment.', $i + 1, implode( ' and ', array_keys( $s['aligns'] ) ) ) );
			}
		}
		return $out;
	}

	/**
	 * Line length and walls of text.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_lines( array $m ) {
		$out = array();
		foreach ( $m['texts'] as $t ) {
			if ( $t['words'] > 110 ) {
				$out[] = self::f( 'medium', sprintf( 'A paragraph has %d words. Split it into shorter paragraphs or a list.', $t['words'] ), array( 'text' => $t['text'] ) );
			}
		}
		return $out;
	}

	/**
	 * Tap targets.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_touch( array $m ) {
		$out = array();
		foreach ( $m['buttons'] as $b ) {
			if ( $b['size'] > 0 && $b['size'] < 14 ) {
				$out[] = self::f( 'medium', sprintf( 'Button "%s" uses small text; on phones it may be hard to tap.', $b['text'] ), array( 'element' => $b['id'] ) );
			}
			foreach ( array( 'padding-top', 'padding' ) as $prop ) {
				if ( isset( $b['styles']['desktop'][ $prop ] ) && self::px( strtok( $b['styles']['desktop'][ $prop ], ' ' ) ) > 0 && self::px( strtok( $b['styles']['desktop'][ $prop ], ' ' ) ) < 8 ) {
					$out[] = self::f( 'low', sprintf( 'Button "%s" has very little padding. Aim for at least 44px tall.', $b['text'] ), array( 'element' => $b['id'] ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Section order.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_order( array $m ) {
		$out = array();
		if ( ! $m['sections'] ) {
			return array( self::f( 'high', 'The page has no sections.' ) );
		}
		$first = $m['sections'][0];
		$last  = $m['sections'][ count( $m['sections'] ) - 1 ];
		if ( ! $first['headings'] ) {
			$out[] = self::f( 'medium', 'The first section has no heading. Open with a clear hero that says what the page is about.' );
		}
		if ( count( $m['sections'] ) > 2 && ! $last['buttons'] ) {
			$out[] = self::f( 'low', 'The last section has no button. End with a call to action.' );
		}
		return $out;
	}

	/**
	 * Calls to action.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_cta( array $m ) {
		if ( ! $m['buttons'] ) {
			return array( self::f( 'high', 'The page has no button or call to action.' ) );
		}
		if ( $m['sections'] && ! $m['sections'][0]['buttons'] ) {
			return array( self::f( 'medium', 'There is no button in the first section, so visitors must scroll to act.' ) );
		}
		return array();
	}

	/**
	 * First screen.
	 *
	 * @param array $m Model.
	 * @return array
	 */
	public static function check_fold( array $m ) {
		if ( ! $m['sections'] ) {
			return array( self::f( 'high', 'The page is empty.' ) );
		}
		$s   = $m['sections'][0];
		$out = array();
		if ( 'h1' !== $s['first'] ) {
			$out[] = self::f( 'medium', 'The first screen does not start with the H1 main heading.' );
		}
		if ( $s['words'] > 70 ) {
			$out[] = self::f( 'low', sprintf( 'The first section has %d words; keep the intro short (under 40).', $s['words'] ) );
		}
		if ( ! $s['buttons'] ) {
			$out[] = self::f( 'medium', 'The first screen has no button.' );
		}
		return $out;
	}

	/**
	 * Design fixes.
	 */
	private static function fixes() {
		$r    = 'BuildWire_Reg';
		$defs = array(
			'fix-headings'          => array( __( 'Design: fix heading levels', 'buildwire' ), 'Keep one H1 (the first heading), turn extra H1s into H2s and close skipped levels.' ),
			'fix-image-alts'        => array( __( 'Design: fill missing alt text', 'buildwire' ), 'Give images with no alt text the media library alt text, or the image title when that is empty. Review the result: titles are not always good descriptions.' ),
			'fix-color-contrast'    => array( __( 'Design: fix low contrast text', 'buildwire' ), 'Set text that fails contrast to dark or light (whichever reads better on its background).' ),
			'fix-spacing-rhythm'    => array( __( 'Design: snap spacing to a rhythm', 'buildwire' ), 'Round padding and margin values to the nearest step of 0, 4, 8, 12, 16, 24, 32, 40, 48, 64, 80, 96, 128 px (classic Elementor elements).' ),
			'fix-typography-scale'  => array( __( 'Design: snap font sizes to a scale', 'buildwire' ), 'Round font sizes to 12, 14, 16, 18, 20, 24, 30, 36, 48, 60, 72 px (classic Elementor elements).' ),
			'fix-responsive-values' => array( __( 'Design: add mobile sizes', 'buildwire' ), 'Add smaller mobile font sizes for large text and smaller mobile padding for tall sections (classic Elementor elements).' ),
			'normalize-to-tokens'   => array( __( 'Design: use brand colours', 'buildwire' ), 'Replace colours that are close to a design token with the exact token colour (classic Elementor elements).' ),
		);
		foreach ( $defs as $slug => $def ) {
			$r::add(
				'design',
				'write',
				$slug,
				$def[0],
				$def[1] . ' Every fix is one undoable change.',
				array( 'post_id' => $r::post_id() ),
				array( 'post_id' ),
				static function ( $a ) use ( $slug ) {
					return BuildWire_Ab_Design_Fix::run( $slug, (int) $a['post_id'] );
				},
				$r::can_edit()
			);
		}
	}
}
