<?php
/**
 * Inspect a page: render it on the server and report what a visitor would get,
 * so an AI client can check its own work without a browser. Headings, links,
 * images, fonts, layout defaults that apply, and concrete warnings.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page inspector.
 */
final class BuildWire_Inspect {

	/**
	 * Inspect a post.
	 *
	 * @param int $post_id Post id.
	 * @return array|WP_Error
	 */
	public static function run( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return BuildWire_Util::error( 'not_found', __( 'No post with that id.', 'buildwire' ) );
		}
		$elementor = BuildWire_Elementor::is_built_with( $post_id );
		$html      = '';
		$css       = '';
		if ( $elementor && BuildWire_Elementor::is_active() ) {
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
		$css .= BuildWire_CSS::css( $post_id );
		if ( $elementor ) {
			$walk = static function ( $value, $key = '' ) use ( &$walk, &$css ) {
				if ( is_array( $value ) ) {
					if ( 'font-family' === $key && isset( $value['value'] ) && is_string( $value['value'] ) ) {
						$css .= 'font-family:' . $value['value'] . ';';
						return;
					}
					foreach ( $value as $k => $v ) {
						$walk( $v, (string) $k );
					}
					return;
				}
				if ( 'typography_font_family' === $key && is_string( $value ) && '' !== $value ) {
					$css .= 'font-family:' . $value . ';';
				}
			};
			$walk( BuildWire_Elementor::get_elements( $post_id ) );
		}
		$out = array(
			'post_id'  => $post_id,
			'builder'  => $elementor ? 'elementor' : 'blocks',
			'template' => BuildWire_Checks::page_facts( $post_id )['template'],
			'html_kb'  => round( strlen( $html ) / 1024, 1 ),
		);

		$headings = array();
		$links    = array();
		$images   = array();
		$ids      = array();
		$warnings = array();
		if ( '' !== trim( $html ) && class_exists( 'DOMDocument' ) ) {
			$dom      = new DOMDocument();
			// NOERROR and NOWARNING keep libxml quiet about HTML5 tags, so its error list is never
			// switched on or cleared (both crash some PHP 7.4 WebAssembly builds, such as Playground).
			$dom->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING );
			$xpath = new DOMXPath( $dom );
			foreach ( $xpath->query( '//h1|//h2|//h3|//h4|//h5|//h6' ) as $node ) {
				$headings[] = array(
					'level' => (int) substr( $node->nodeName, 1 ),
					'text'  => wp_html_excerpt( trim( preg_replace( '/\s+/', ' ', $node->textContent ) ), 90, '...' ),
				);
			}
			foreach ( $xpath->query( '//*[@id]' ) as $node ) {
				$ids[] = $node->getAttribute( 'id' );
			}
			foreach ( $xpath->query( '//a' ) as $node ) {
				$href = trim( $node->getAttribute( 'href' ) );
				$text = trim( preg_replace( '/\s+/', ' ', $node->textContent ) );
				$item = array(
					'text' => wp_html_excerpt( $text, 60, '...' ),
					'href' => $href,
				);
				if ( '' === $href || '#' === $href ) {
					$warnings[] = sprintf( 'Link "%s" has no destination.', $item['text'] );
				} elseif ( 0 === strpos( $href, '#' ) && ! in_array( substr( $href, 1 ), $ids, true ) ) {
					$item['broken'] = true;
				}
				if ( '' === $text && ! $node->getElementsByTagName( 'img' )->length && '' === $node->getAttribute( 'aria-label' ) ) {
					$warnings[] = sprintf( 'Link to %s has no text or label for screen readers.', $href );
				}
				$links[] = $item;
			}
			foreach ( $links as $link ) {
				if ( 0 === strpos( $link['href'], '#' ) && strlen( $link['href'] ) > 1 && ! in_array( substr( $link['href'], 1 ), $ids, true ) ) {
					$warnings[] = sprintf( 'Link "%1$s" points to %2$s, which does not exist on the page.', $link['text'], $link['href'] );
				}
			}
			foreach ( $xpath->query( '//img' ) as $node ) {
				$src = $node->getAttribute( 'src' );
				$alt = $node->getAttribute( 'alt' );
				if ( '' === $src && $node->getAttribute( 'data-src' ) ) {
					$src = $node->getAttribute( 'data-src' );
				}
				$images[] = array(
					'src'  => $src,
					'alt'  => $alt,
					'size' => trim( $node->getAttribute( 'width' ) . 'x' . $node->getAttribute( 'height' ), 'x' ),
				);
				if ( '' === trim( $alt ) && 'presentation' !== $node->getAttribute( 'role' ) ) {
					$warnings[] = sprintf( 'Image %s has no alt text.', wp_basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) );
				}
			}
			$h1 = count(
				array_filter(
					$headings,
					static function ( $h ) {
						return 1 === $h['level'];
					}
				)
			);
			if ( 0 === $h1 ) {
				$warnings[] = 'The page content has no h1. Make the hero heading level 1.';
			} elseif ( $h1 > 1 ) {
				$warnings[] = sprintf( 'The page content has %d h1 headings. Keep one.', $h1 );
			}
		}

		$fonts = array();
		if ( preg_match_all( '/font-family\s*:\s*([^;}]+)/i', $css, $matches ) ) {
			$available = BuildWire_Checks::available_fonts();
			foreach ( array_unique( $matches[1] ) as $value ) {
				$first = trim( strtok( $value, ',' ), " \"'" );
				if ( '' === $first || 0 === strpos( $first, 'var(' ) ) {
					continue;
				}
				$known           = isset( $available[ strtolower( $first ) ] );
				$fonts[ $first ] = $known ? $available[ strtolower( $first ) ] : 'not available';
				if ( ! $known ) {
					$warnings[] = sprintf( 'Font "%s" is used but not available on this site, so visitors see a fallback. Add it with buildwire/add-font.', $first );
				}
			}
		}

		$warnings = array_merge( $warnings, BuildWire_Checks::template( $post_id ) );
		if ( $elementor ) {
			$warnings = array_merge( $warnings, BuildWire_Checks::elementor( BuildWire_Elementor::get_elements( $post_id ) ) );
		}

		$out['headings']        = $headings;
		$out['links']           = $links;
		$out['images']          = $images;
		$out['fonts_used']      = $fonts;
		$out['layout_defaults'] = BuildWire_Tokens::layout_defaults();
		$out['warnings']        = array_values( array_unique( $warnings ) );
		$out['visual_check']    = 'This is a server-side check of structure, not pixels. To compare spacing and sizes, create a link with buildwire/share-preview and open it in your browser tool at 1440px and 390px widths.';
		return $out;
	}
}
