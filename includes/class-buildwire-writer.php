<?php
/**
 * Blog posts and articles written as plain block editor content.
 *
 * Takes simple HTML or Markdown and turns it into core blocks (headings, paragraphs,
 * lists, quotes, code, images, separators, tables), then sets excerpt, categories,
 * tags, featured image and the SEO title and description in Rank Math or Yoast.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post writer.
 */
final class BuildWire_Writer {

	/**
	 * Inline tags kept inside text blocks.
	 *
	 * @return array
	 */
	private static function inline_tags() {
		return array(
			'a'      => array(
				'href'   => true,
				'title'  => true,
				'target' => true,
				'rel'    => true,
			),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'code'   => array(),
			'br'     => array(),
			'sup'    => array(),
			'sub'    => array(),
			'mark'   => array(),
			's'      => array(),
		);
	}

	/**
	 * Clean inline HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function inline( $html ) {
		return trim( wp_kses( $html, self::inline_tags() ) );
	}

	/**
	 * Does this text look like Markdown rather than HTML.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function is_markdown( $text ) {
		if ( preg_match( '/<(p|h[1-6]|ul|ol|blockquote|figure|img|table|pre)\b/i', $text ) ) {
			return false;
		}
		return (bool) preg_match( '/^(#{1,6}\s|[-*]\s|\d+\.\s|>\s|```)/m', $text ) || false === strpos( $text, '<' );
	}

	/**
	 * Inline Markdown to HTML.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function md_inline( $text ) {
		$text = esc_html( $text );
		$text = preg_replace( '/!\[([^\]]*)\]\(([^)\s]+)\)/', '', $text );
		$text = preg_replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)\)/',
			static function ( $m ) {
				return '<a href="' . esc_url( html_entity_decode( $m[2] ) ) . '">' . $m[1] . '</a>';
			},
			$text
		);
		$text = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $text );
		$text = preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text );
		$text = preg_replace( '/(?<![*\w])\*([^*\n]+)\*(?![*\w])/', '<em>$1</em>', $text );
		return $text;
	}

	/**
	 * Markdown to simple HTML.
	 *
	 * @param string $md Markdown.
	 * @return string
	 */
	private static function markdown( $md ) {
		$lines = preg_split( '/\R/', str_replace( "\t", '    ', $md ) );
		$out   = array();
		$para  = array();
		$list  = null;
		$items = array();
		$quote = array();
		$code  = null;
		$flush = static function () use ( &$para, &$list, &$items, &$quote, &$out ) {
			if ( $para ) {
				$out[] = '<p>' . self::md_inline( implode( ' ', $para ) ) . '</p>';
				$para  = array();
			}
			if ( null !== $list ) {
				$out[] = '<' . $list . '><li>' . implode( '</li><li>', array_map( array( __CLASS__, 'md_inline' ), $items ) ) . '</li></' . $list . '>';
				$list  = null;
				$items = array();
			}
			if ( $quote ) {
				$out[] = '<blockquote><p>' . self::md_inline( implode( ' ', $quote ) ) . '</p></blockquote>';
				$quote = array();
			}
		};
		foreach ( $lines as $line ) {
			if ( null !== $code ) {
				if ( 0 === strpos( trim( $line ), '```' ) ) {
					$out[] = '<pre><code>' . esc_html( implode( "\n", $code ) ) . '</code></pre>';
					$code  = null;
				} else {
					$code[] = $line;
				}
				continue;
			}
			$trim = trim( $line );
			if ( 0 === strpos( $trim, '```' ) ) {
				$flush();
				$code = array();
			} elseif ( '' === $trim ) {
				$flush();
			} elseif ( preg_match( '/^(#{1,6})\s+(.*)$/', $trim, $m ) ) {
				$flush();
				$level = strlen( $m[1] );
				$out[] = '<h' . $level . '>' . self::md_inline( rtrim( $m[2], ' #' ) ) . '</h' . $level . '>';
			} elseif ( preg_match( '/^(-{3,}|\*{3,}|_{3,})$/', $trim ) ) {
				$flush();
				$out[] = '<hr>';
			} elseif ( preg_match( '/^!\[([^\]]*)\]\(([^)\s]+)\)$/', $trim, $m ) ) {
				$flush();
				$out[] = '<img src="' . esc_url( $m[2] ) . '" alt="' . esc_attr( $m[1] ) . '">';
			} elseif ( preg_match( '/^[-*+]\s+(.*)$/', $trim, $m ) || preg_match( '/^\d+[.)]\s+(.*)$/', $trim, $n ) ) {
				$type = isset( $n[1] ) && ! isset( $m[1] ) ? 'ol' : 'ul';
				if ( $para || $quote || ( null !== $list && $list !== $type ) ) {
					$flush();
				}
				$list    = $type;
				$items[] = isset( $m[1] ) ? $m[1] : $n[1];
				unset( $m, $n );
			} elseif ( 0 === strpos( $trim, '>' ) ) {
				if ( $para || null !== $list ) {
					$flush();
				}
				$quote[] = ltrim( substr( $trim, 1 ) );
			} else {
				if ( null !== $list || $quote ) {
					$flush();
				}
				$para[] = $trim;
			}
		}
		if ( null !== $code ) {
			$out[] = '<pre><code>' . esc_html( implode( "\n", $code ) ) . '</code></pre>';
		}
		$flush();
		return implode( "\n", $out );
	}

	/**
	 * Inner HTML of a DOM node.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private static function inner( DOMNode $node ) {
		$html = '';
		foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			$html .= $node->ownerDocument->saveHTML( $child ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
		}
		return $html;
	}

	/**
	 * Paragraph block.
	 *
	 * @param string $html Inline HTML.
	 * @return array|null
	 */
	private static function p( $html ) {
		$html = self::inline( $html );
		return '' === $html ? null : BuildWire_Emitter_Blocks::block( 'core/paragraph', array(), '<p>' . $html . '</p>' );
	}

	/**
	 * Image block.
	 *
	 * @param string $src     Image URL.
	 * @param string $alt     Alt text.
	 * @param string $caption Caption HTML.
	 * @param array  $notes   Notes collector.
	 * @return array|null
	 */
	private static function img( $src, $alt, $caption, array &$notes ) {
		$src = esc_url_raw( $src );
		if ( '' === $src ) {
			return null;
		}
		if ( ! BuildWire_Site::is_own_url( $src ) ) {
			$notes[] = 'Skipped an image from another website: ' . $src . '. Import openly licensed images with buildwire/upload-media, or use media library images.';
			return null;
		}
		$id    = attachment_url_to_postid( $src );
		$attrs = array();
		$class = 'wp-block-image';
		$img   = '<img src="' . esc_url( $src ) . '" alt="' . esc_attr( $alt ) . '"';
		if ( $id ) {
			$attrs = array(
				'id'              => $id,
				'sizeSlug'        => 'large',
				'linkDestination' => 'none',
			);
			$class .= ' size-large';
			$img   .= ' class="wp-image-' . $id . '"';
		} else {
			$notes[] = sprintf( 'Image %s is not in the media library, so it is hotlinked. Import it with buildwire/upload-media and write again if the user owns it.', $src );
		}
		if ( '' === $alt ) {
			$notes[] = sprintf( 'Image %s has no alt text.', $src );
		}
		$img .= '/>';
		$cap  = self::inline( $caption );
		return BuildWire_Emitter_Blocks::block( 'core/image', $attrs, '<figure class="' . $class . '">' . $img . ( '' !== $cap ? '<figcaption class="wp-element-caption">' . $cap . '</figcaption>' : '' ) . '</figure>' );
	}

	/**
	 * HTML to blocks.
	 *
	 * @param string $html  Simple HTML.
	 * @param array  $notes Notes collector.
	 * @return array Parsed blocks.
	 */
	public static function to_blocks( $html, array &$notes ) {
		$doc  = new DOMDocument();
		// Quiet parse without touching libxml's error list (see BuildWire_Inspect).
		$doc->loadHTML( '<?xml encoding="utf-8" ?><div id="bw-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING );
		$root = $doc->getElementById( 'bw-root' );
		if ( ! $root ) {
			return array();
		}
		$blocks = array();
		$loose  = '';
		$push   = static function ( $block ) use ( &$blocks ) {
			if ( $block ) {
				$blocks[] = $block;
			}
		};
		foreach ( iterator_to_array( $root->childNodes ) as $node ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			$tag = XML_ELEMENT_NODE === $node->nodeType ? strtolower( $node->nodeName ) : '#text'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			if ( '#text' === $tag || in_array( $tag, array( 'a', 'strong', 'b', 'em', 'i', 'code', 'span', 'br' ), true ) ) {
				$loose .= $doc->saveHTML( $node );
				continue;
			}
			if ( '' !== trim( wp_strip_all_tags( $loose ) ) ) {
				$push( self::p( $loose ) );
			}
			$loose = '';
			if ( preg_match( '/^h([1-6])$/', $tag, $m ) ) {
				$level = max( 2, (int) $m[1] );
				if ( '1' === $m[1] ) {
					$notes[] = 'An h1 in the content became h2: the post title is the page h1.';
				}
				$text = self::inline( self::inner( $node ) );
				if ( '' !== $text ) {
					$push( BuildWire_Emitter_Blocks::block( 'core/heading', 2 === $level ? array() : array( 'level' => $level ), '<h' . $level . ' class="wp-block-heading">' . $text . '</h' . $level . '>' ) );
				}
			} elseif ( 'p' === $tag ) {
				$imgs = $node->getElementsByTagName( 'img' );
				if ( $imgs->length && '' === trim( wp_strip_all_tags( self::inner( $node ) ) ) ) {
					$push( self::img( $imgs->item( 0 )->getAttribute( 'src' ), $imgs->item( 0 )->getAttribute( 'alt' ), '', $notes ) );
				} else {
					$push( self::p( self::inner( $node ) ) );
				}
			} elseif ( 'ul' === $tag || 'ol' === $tag ) {
				$items = array();
				foreach ( $node->childNodes as $li ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
					if ( XML_ELEMENT_NODE === $li->nodeType && 'li' === strtolower( $li->nodeName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
						$text = self::inline( self::inner( $li ) );
						if ( '' !== $text ) {
							$items[] = BuildWire_Emitter_Blocks::block( 'core/list-item', array(), '<li>' . $text . '</li>' );
						}
					}
				}
				if ( $items ) {
					$push( BuildWire_Emitter_Blocks::block( 'core/list', 'ol' === $tag ? array( 'ordered' => true ) : array(), '<' . $tag . ' class="wp-block-list">', $items, '</' . $tag . '>' ) );
				}
			} elseif ( 'blockquote' === $tag ) {
				$inner = array();
				$ps    = $node->getElementsByTagName( 'p' );
				if ( $ps->length ) {
					foreach ( $ps as $p ) {
						$block = self::p( self::inner( $p ) );
						if ( $block ) {
							$inner[] = $block;
						}
					}
				} else {
					$block = self::p( self::inner( $node ) );
					if ( $block ) {
						$inner[] = $block;
					}
				}
				if ( $inner ) {
					$push( BuildWire_Emitter_Blocks::block( 'core/quote', array(), '<blockquote class="wp-block-quote">', $inner, '</blockquote>' ) );
				}
			} elseif ( 'pre' === $tag ) {
				$push( BuildWire_Emitter_Blocks::block( 'core/code', array(), '<pre class="wp-block-code"><code>' . esc_html( $node->textContent ) . '</code></pre>' ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			} elseif ( 'hr' === $tag ) {
				$push( BuildWire_Emitter_Blocks::block( 'core/separator', array(), '<hr class="wp-block-separator has-alpha-channel-opacity"/>' ) );
			} elseif ( 'img' === $tag ) {
				$push( self::img( $node->getAttribute( 'src' ), $node->getAttribute( 'alt' ), '', $notes ) );
			} elseif ( 'figure' === $tag ) {
				$imgs = $node->getElementsByTagName( 'img' );
				$caps = $node->getElementsByTagName( 'figcaption' );
				if ( $imgs->length ) {
					$push( self::img( $imgs->item( 0 )->getAttribute( 'src' ), $imgs->item( 0 )->getAttribute( 'alt' ), $caps->length ? self::inner( $caps->item( 0 ) ) : '', $notes ) );
				}
			} elseif ( 'table' === $tag ) {
				$push( self::table( $node ) );
			} else {
				$text = self::inner( $node );
				if ( '' !== trim( wp_strip_all_tags( $text ) ) ) {
					$push( self::p( $text ) );
					$notes[] = sprintf( 'A <%s> element was turned into a paragraph.', $tag );
				}
			}
		}
		if ( '' !== trim( wp_strip_all_tags( $loose ) ) ) {
			$push( self::p( $loose ) );
		}
		return $blocks;
	}

	/**
	 * Table block.
	 *
	 * @param DOMElement $table Table.
	 * @return array|null
	 */
	private static function table( DOMElement $table ) {
		$head = '';
		$body = '';
		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$cells  = '';
			$is_hdr = 'thead' === strtolower( $tr->parentNode->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			foreach ( $tr->childNodes as $cell ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
				if ( XML_ELEMENT_NODE !== $cell->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
					continue;
				}
				$name   = strtolower( $cell->nodeName ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
				$is_hdr = $is_hdr || ( 'th' === $name && '' === $head && '' === $body );
				$tag    = $is_hdr ? 'th' : 'td';
				$cells .= '<' . $tag . '>' . self::inline( self::inner( $cell ) ) . '</' . $tag . '>';
			}
			if ( '' === $cells ) {
				continue;
			}
			if ( $is_hdr && '' === $body ) {
				$head .= '<tr>' . $cells . '</tr>';
			} else {
				$body .= '<tr>' . $cells . '</tr>';
			}
		}
		if ( '' === $head && '' === $body ) {
			return null;
		}
		$html = '<figure class="wp-block-table"><table class="has-fixed-layout">' . ( '' !== $head ? '<thead>' . $head . '</thead>' : '' ) . '<tbody>' . $body . '</tbody></table></figure>';
		return BuildWire_Emitter_Blocks::block( 'core/table', array(), $html );
	}

	/**
	 * Term ids for names, creating missing ones when allowed.
	 *
	 * @param array  $names    Names.
	 * @param string $taxonomy Taxonomy.
	 * @param array  $notes    Notes collector.
	 * @return array
	 */
	private static function terms( array $names, $taxonomy, array &$notes ) {
		$ids = array();
		foreach ( array_slice( array_filter( array_map( 'sanitize_text_field', $names ) ), 0, 10 ) as $name ) {
			$term = get_term_by( 'name', $name, $taxonomy );
			if ( ! $term ) {
				$term = get_term_by( 'slug', sanitize_title( $name ), $taxonomy );
			}
			if ( $term ) {
				$ids[] = (int) $term->term_id;
				continue;
			}
			$tax = get_taxonomy( $taxonomy );
			if ( ! $tax || ! current_user_can( $tax->cap->edit_terms ) ) {
				$notes[] = sprintf( '"%1$s" is not an existing %2$s and this user cannot create one, so it was skipped.', $name, $taxonomy );
				continue;
			}
			$new = wp_insert_term( $name, $taxonomy );
			if ( ! is_wp_error( $new ) ) {
				$ids[] = (int) $new['term_id'];
			}
		}
		return $ids;
	}

	/**
	 * Save the SEO title, description and focus keyword in the active SEO plugin.
	 *
	 * @param int   $post_id Post.
	 * @param array $input   Input.
	 * @return array What was stored where.
	 */
	private static function seo( $post_id, array $input ) {
		$fields = array();
		foreach ( array( 'seo_title', 'seo_description', 'focus_keyword' ) as $key ) {
			if ( isset( $input[ $key ] ) && '' !== trim( (string) $input[ $key ] ) ) {
				$fields[ $key ] = sanitize_text_field( (string) $input[ $key ] );
			}
		}
		if ( ! $fields ) {
			return array( 'stored' => false );
		}
		$map = array();
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$plugin = 'Rank Math';
			$map    = array(
				'seo_title'       => 'rank_math_title',
				'seo_description' => 'rank_math_description',
				'focus_keyword'   => 'rank_math_focus_keyword',
			);
		} elseif ( defined( 'WPSEO_VERSION' ) ) {
			$plugin = 'Yoast SEO';
			$map    = array(
				'seo_title'       => '_yoast_wpseo_title',
				'seo_description' => '_yoast_wpseo_metadesc',
				'focus_keyword'   => '_yoast_wpseo_focuskw',
			);
		} elseif ( defined( 'AIOSEO_VERSION' ) ) {
			return array(
				'stored' => false,
				'note'   => 'All in One SEO keeps its fields in its own table. Ask the user to paste the SEO title and description in the post sidebar.',
			);
		} else {
			return array(
				'stored' => false,
				'note'   => 'No supported SEO plugin is active (Rank Math or Yoast), so the SEO title and description were not stored. The excerpt is used as the description by many themes.',
			);
		}
		foreach ( $fields as $key => $value ) {
			update_post_meta( $post_id, $map[ $key ], $value );
		}
		return array(
			'stored' => true,
			'plugin' => $plugin,
			'fields' => array_keys( $fields ),
		);
	}

	/**
	 * Write a draft post or page in the block editor.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function write_post( array $input ) {
		$title = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '';
		if ( '' === $title ) {
			return BuildWire_Util::error( 'no_title', __( 'A post title is required.', 'buildwire' ) );
		}
		$content = isset( $input['content'] ) ? (string) $input['content'] : '';
		if ( '' === trim( $content ) ) {
			return BuildWire_Util::error( 'no_content', __( 'Post content is required.', 'buildwire' ) );
		}
		$type   = ( isset( $input['post_type'] ) && 'page' === $input['post_type'] ) ? 'page' : 'post';
		$format = isset( $input['content_format'] ) ? sanitize_key( $input['content_format'] ) : 'auto';
		if ( 'markdown' === $format || ( 'auto' === $format && self::is_markdown( $content ) ) ) {
			$content = self::markdown( $content );
		}
		$notes  = array();
		$blocks = self::to_blocks( $content, $notes );
		if ( ! $blocks ) {
			return BuildWire_Util::error( 'empty_content', __( 'The content had no headings, paragraphs, lists or images to write.', 'buildwire' ) );
		}
		$markup = BuildWire_Emitter_Blocks::serialize( $blocks );
		$slug   = isset( $input['slug'] ) ? sanitize_title( $input['slug'] ) : '';
		return BuildWire_Site::change(
			'buildwire/write-post',
			0,
			sprintf( 'Wrote "%1$s" in the block editor (%2$d blocks)', $title, count( $blocks ) ),
			static function () use ( $title, $type, $slug, $markup, $blocks, $input, $notes ) {
				$id = BuildWire_Site::insert_draft( $title, $type, $slug, '' );
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				$data = array(
					'ID'           => $id,
					'post_content' => $markup,
				);
				if ( ! empty( $input['excerpt'] ) ) {
					$data['post_excerpt'] = sanitize_textarea_field( (string) $input['excerpt'] );
				}
				$updated = wp_update_post( wp_slash( $data ), true );
				if ( is_wp_error( $updated ) ) {
					wp_delete_post( $id, true );
					return $updated;
				}
				if ( 'post' === $type ) {
					if ( ! empty( $input['categories'] ) && is_array( $input['categories'] ) ) {
						$cats = self::terms( $input['categories'], 'category', $notes );
						if ( $cats ) {
							wp_set_post_categories( $id, $cats );
						}
					}
					if ( ! empty( $input['tags'] ) && is_array( $input['tags'] ) ) {
						$tags = self::terms( $input['tags'], 'post_tag', $notes );
						if ( $tags ) {
							wp_set_post_terms( $id, $tags, 'post_tag' );
						}
					}
				}
				if ( ! empty( $input['featured_image'] ) ) {
					$media = (int) $input['featured_image'];
					if ( wp_attachment_is_image( $media ) ) {
						set_post_thumbnail( $id, $media );
					} else {
						$notes[] = sprintf( 'featured_image %d is not an image in the media library, so it was not set.', $media );
					}
				}
				$seo = self::seo( $id, $input );
				if ( ! empty( $seo['note'] ) ) {
					$notes[] = $seo['note'];
				}
				$counts = array_count_values( wp_list_pluck( $blocks, 'blockName' ) );
				return array(
					'post_id'  => $id,
					'builder'  => 'blocks',
					'editor'   => 'block editor',
					'blocks'   => $counts,
					'seo'      => $seo,
					'warnings' => $notes,
				);
			}
		);
	}
}
