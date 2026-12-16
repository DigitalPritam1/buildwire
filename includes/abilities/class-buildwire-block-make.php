<?php
/**
 * Serialized markup for core blocks, written to match each block's save() output so the
 * block editor opens them without "unexpected content" warnings.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core block markup builders.
 */
final class BuildWire_Block_Make {

	/**
	 * Block comment with optional attributes.
	 *
	 * @param string $name  Block name without core/.
	 * @param array  $attrs Attributes.
	 * @param string $html  Inner HTML, null for a self-closing block.
	 * @return string
	 */
	public static function wrap( $name, array $attrs, $html ) {
		$json = $attrs ? ' ' . serialize_block_attributes( $attrs ) : '';
		if ( null === $html ) {
			return '<!-- wp:' . $name . $json . ' /-->';
		}
		return '<!-- wp:' . $name . $json . ' -->' . "\n" . $html . "\n" . '<!-- /wp:' . $name . ' -->';
	}

	/**
	 * Inline rich text, cleaned.
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	private static function t( $text ) {
		return BuildWire_Util::inline( (string) $text );
	}

	/**
	 * Attachment URL and alt for an id.
	 *
	 * @param int    $id   Attachment id.
	 * @param string $size Size slug.
	 * @return array{0:string,1:string}
	 */
	private static function media( $id, $size = 'large' ) {
		$src = wp_get_attachment_image_src( (int) $id, $size );
		$url = $src ? $src[0] : (string) wp_get_attachment_url( (int) $id );
		return array( $url, (string) get_post_meta( (int) $id, '_wp_attachment_image_alt', true ) );
	}

	/**
	 * Heading.
	 *
	 * @param array $a text, level.
	 * @return string
	 */
	public static function heading( array $a ) {
		$level = isset( $a['level'] ) ? max( 1, min( 6, (int) $a['level'] ) ) : 2;
		return self::wrap( 'heading', 2 === $level ? array() : array( 'level' => $level ), '<h' . $level . ' class="wp-block-heading">' . self::t( $a['text'] ) . '</h' . $level . '>' );
	}

	/**
	 * Paragraph.
	 *
	 * @param array $a text.
	 * @return string
	 */
	public static function paragraph( array $a ) {
		return self::wrap( 'paragraph', array(), '<p>' . self::t( $a['text'] ) . '</p>' );
	}

	/**
	 * Image, from a media library id or an own-site URL.
	 *
	 * @param array $a id or url, alt, caption.
	 * @return string|WP_Error
	 */
	public static function image( array $a ) {
		$id  = isset( $a['id'] ) ? (int) $a['id'] : 0;
		$url = '';
		$alt = isset( $a['alt'] ) ? (string) $a['alt'] : '';
		if ( $id ) {
			if ( ! wp_attachment_is_image( $id ) ) {
				return BuildWire_Util::error( 'not_image', __( 'That attachment is not an image.', 'buildwire' ) );
			}
			list( $url, $stored ) = self::media( $id );
			$alt                  = '' !== $alt ? $alt : $stored;
		} elseif ( ! empty( $a['url'] ) ) {
			$url = esc_url_raw( (string) $a['url'] );
		}
		if ( '' === $url ) {
			return BuildWire_Util::error( 'no_image', __( 'Pass an image id from buildwire/list-media, or a url.', 'buildwire' ) );
		}
		$attrs = $id ? array(
			'id'              => $id,
			'sizeSlug'        => 'large',
			'linkDestination' => 'none',
		) : array(
			'sizeSlug'        => 'large',
			'linkDestination' => 'none',
		);
		$img   = '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '"' . ( $id ? ' class="wp-image-' . $id . '"' : '' ) . '/>';
		$cap   = ! empty( $a['caption'] ) ? '<figcaption class="wp-element-caption">' . self::t( $a['caption'] ) . '</figcaption>' : '';
		return self::wrap( 'image', $attrs, '<figure class="wp-block-image size-large">' . $img . $cap . '</figure>' );
	}

	/**
	 * Buttons.
	 *
	 * @param array $a buttons: [ { text, url } ].
	 * @return string|WP_Error
	 */
	public static function buttons( array $a ) {
		$items = isset( $a['buttons'] ) ? (array) $a['buttons'] : array();
		if ( ! $items ) {
			return BuildWire_Util::error( 'no_buttons', __( 'Pass at least one button with text and url.', 'buildwire' ) );
		}
		$inner = '';
		foreach ( $items as $b ) {
			$b      = (array) $b;
			$inner .= self::wrap( 'button', array(), '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( isset( $b['url'] ) ? (string) $b['url'] : '#' ) . '">' . self::t( isset( $b['text'] ) ? $b['text'] : '' ) . '</a></div>' ) . "\n\n";
		}
		return self::wrap( 'buttons', array(), '<div class="wp-block-buttons">' . trim( $inner ) . '</div>' );
	}

	/**
	 * Columns with a paragraph in each.
	 *
	 * @param array $a columns: [ text ] or count.
	 * @return string
	 */
	public static function columns( array $a ) {
		$texts = isset( $a['texts'] ) ? array_values( (array) $a['texts'] ) : array();
		$count = $texts ? count( $texts ) : ( isset( $a['count'] ) ? (int) $a['count'] : 2 );
		$count = max( 1, min( 6, $count ) );
		$inner = '';
		for ( $i = 0; $i < $count; $i++ ) {
			$body   = isset( $texts[ $i ] ) && '' !== (string) $texts[ $i ] ? self::paragraph( array( 'text' => $texts[ $i ] ) ) : '';
			$inner .= self::wrap( 'column', array(), '<div class="wp-block-column">' . $body . '</div>' ) . "\n\n";
		}
		return self::wrap( 'columns', array(), '<div class="wp-block-columns">' . trim( $inner ) . '</div>' );
	}

	/**
	 * Group with optional heading and text.
	 *
	 * @param array $a heading, text.
	 * @return string
	 */
	public static function group( array $a ) {
		$inner = '';
		if ( ! empty( $a['heading'] ) ) {
			$inner .= self::heading( array( 'text' => $a['heading'] ) ) . "\n\n";
		}
		if ( ! empty( $a['text'] ) ) {
			$inner .= self::paragraph( array( 'text' => $a['text'] ) );
		}
		return self::wrap( 'group', array( 'layout' => array( 'type' => 'constrained' ) ), '<div class="wp-block-group">' . trim( $inner ) . '</div>' );
	}

	/**
	 * Cover with an image and a heading.
	 *
	 * @param array $a id, heading, text, dim.
	 * @return string|WP_Error
	 */
	public static function cover( array $a ) {
		$id = isset( $a['id'] ) ? (int) $a['id'] : 0;
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			return BuildWire_Util::error( 'no_image', __( 'Pass a background image id from buildwire/list-media.', 'buildwire' ) );
		}
		list( $url ) = self::media( $id, 'full' );
		$dim         = isset( $a['dim'] ) ? (int) round( max( 0, min( 100, (int) $a['dim'] ) ) / 10 ) * 10 : 50;
		$inner       = '';
		if ( ! empty( $a['heading'] ) ) {
			$inner .= self::wrap( 'heading', array( 'textAlign' => 'center' ), '<h2 class="wp-block-heading has-text-align-center">' . self::t( $a['heading'] ) . '</h2>' ) . "\n\n";
		}
		if ( ! empty( $a['text'] ) ) {
			$inner .= self::wrap( 'paragraph', array( 'align' => 'center' ), '<p class="has-text-align-center">' . self::t( $a['text'] ) . '</p>' );
		}
		$dim_class = 'has-background-dim' . ( 50 === $dim ? '' : ' has-background-dim-' . $dim );
		$html      = '<div class="wp-block-cover"><img class="wp-block-cover__image-background wp-image-' . $id . '" alt="" src="' . esc_url( $url ) . '" data-object-fit="cover"/><span aria-hidden="true" class="wp-block-cover__background ' . $dim_class . '"></span><div class="wp-block-cover__inner-container">' . trim( $inner ) . '</div></div>';
		return self::wrap(
			'cover',
			array(
				'url'      => $url,
				'id'       => $id,
				'dimRatio' => $dim,
				'layout'   => array( 'type' => 'constrained' ),
			),
			$html
		);
	}

	/**
	 * Media and text.
	 *
	 * @param array $a id, heading, text, right.
	 * @return string|WP_Error
	 */
	public static function media_text( array $a ) {
		$id = isset( $a['id'] ) ? (int) $a['id'] : 0;
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			return BuildWire_Util::error( 'no_image', __( 'Pass an image id from buildwire/list-media.', 'buildwire' ) );
		}
		list( $url, $alt ) = self::media( $id, 'full' );
		$inner             = '';
		if ( ! empty( $a['heading'] ) ) {
			$inner .= self::heading( array( 'text' => $a['heading'] ) ) . "\n\n";
		}
		$inner .= self::paragraph( array( 'text' => isset( $a['text'] ) ? $a['text'] : '' ) );
		$right  = ! empty( $a['image_right'] );
		$attrs  = array(
			'mediaId'   => $id,
			'mediaLink' => (string) get_attachment_link( $id ),
			'mediaType' => 'image',
		);
		if ( $right ) {
			$attrs = array( 'mediaPosition' => 'right' ) + $attrs;
		}
		$fig  = '<figure class="wp-block-media-text__media"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . $id . ' size-full"/></figure>';
		$body = '<div class="wp-block-media-text__content">' . $inner . '</div>';
		return self::wrap( 'media-text', $attrs, '<div class="wp-block-media-text' . ( $right ? ' has-media-on-the-right' : '' ) . ' is-stacked-on-mobile">' . ( $right ? $body . $fig : $fig . $body ) . '</div>' );
	}

	/**
	 * Gallery of library images.
	 *
	 * @param array $a ids.
	 * @return string|WP_Error
	 */
	public static function gallery( array $a ) {
		$ids = array_filter( array_map( 'intval', isset( $a['ids'] ) ? (array) $a['ids'] : array() ), 'wp_attachment_is_image' );
		if ( ! $ids ) {
			return BuildWire_Util::error( 'no_image', __( 'Pass image ids from buildwire/list-media.', 'buildwire' ) );
		}
		$inner = '';
		foreach ( $ids as $id ) {
			$inner .= self::image( array( 'id' => $id ) ) . "\n\n";
		}
		return self::wrap( 'gallery', array( 'linkTo' => 'none' ), '<figure class="wp-block-gallery has-nested-images columns-default is-cropped">' . trim( $inner ) . '</figure>' );
	}

	/**
	 * List.
	 *
	 * @param array $a items, ordered.
	 * @return string|WP_Error
	 */
	public static function items_list( array $a ) {
		$items = isset( $a['items'] ) ? (array) $a['items'] : array();
		if ( ! $items ) {
			return BuildWire_Util::error( 'no_items', __( 'Pass at least one list item.', 'buildwire' ) );
		}
		$ordered = ! empty( $a['ordered'] );
		$inner   = '';
		foreach ( $items as $item ) {
			$inner .= self::wrap( 'list-item', array(), '<li>' . self::t( $item ) . '</li>' ) . "\n\n";
		}
		$tag = $ordered ? 'ol' : 'ul';
		return self::wrap( 'list', $ordered ? array( 'ordered' => true ) : array(), '<' . $tag . ' class="wp-block-list">' . trim( $inner ) . '</' . $tag . '>' );
	}

	/**
	 * Quote.
	 *
	 * @param array $a text, cite.
	 * @return string
	 */
	public static function quote( array $a ) {
		$cite = ! empty( $a['cite'] ) ? '<cite>' . self::t( $a['cite'] ) . '</cite>' : '';
		return self::wrap( 'quote', array(), '<blockquote class="wp-block-quote">' . self::paragraph( array( 'text' => $a['text'] ) ) . $cite . '</blockquote>' );
	}

	/**
	 * Pullquote.
	 *
	 * @param array $a text, cite.
	 * @return string
	 */
	public static function pullquote( array $a ) {
		$cite = ! empty( $a['cite'] ) ? '<cite>' . self::t( $a['cite'] ) . '</cite>' : '';
		return self::wrap( 'pullquote', array(), '<figure class="wp-block-pullquote"><blockquote><p>' . self::t( $a['text'] ) . '</p>' . $cite . '</blockquote></figure>' );
	}

	/**
	 * Table.
	 *
	 * @param array $a head (strings), rows (arrays of strings).
	 * @return string|WP_Error
	 */
	public static function table( array $a ) {
		$rows = isset( $a['rows'] ) ? (array) $a['rows'] : array();
		if ( ! $rows ) {
			return BuildWire_Util::error( 'no_rows', __( 'Pass at least one row.', 'buildwire' ) );
		}
		$head = '';
		if ( ! empty( $a['head'] ) ) {
			$head = '<thead><tr>';
			foreach ( (array) $a['head'] as $cell ) {
				$head .= '<th>' . self::t( $cell ) . '</th>';
			}
			$head .= '</tr></thead>';
		}
		$body = '<tbody>';
		foreach ( $rows as $row ) {
			$body .= '<tr>';
			foreach ( (array) $row as $cell ) {
				$body .= '<td>' . self::t( $cell ) . '</td>';
			}
			$body .= '</tr>';
		}
		$body .= '</tbody>';
		return self::wrap( 'table', array(), '<figure class="wp-block-table"><table class="has-fixed-layout">' . $head . $body . '</table></figure>' );
	}

	/**
	 * Separator.
	 *
	 * @return string
	 */
	public static function separator() {
		return self::wrap( 'separator', array(), '<hr class="wp-block-separator has-alpha-channel-opacity"/>' );
	}

	/**
	 * Spacer.
	 *
	 * @param array $a height in px.
	 * @return string
	 */
	public static function spacer( array $a ) {
		$h = max( 4, min( 400, isset( $a['height'] ) ? (int) $a['height'] : 40 ) ) . 'px';
		return self::wrap( 'spacer', array( 'height' => $h ), '<div style="height:' . $h . '" aria-hidden="true" class="wp-block-spacer"></div>' );
	}

	/**
	 * Video or audio from the library.
	 *
	 * @param string $kind video or audio.
	 * @param array  $a    id.
	 * @return string|WP_Error
	 */
	public static function av( $kind, array $a ) {
		$id   = isset( $a['id'] ) ? (int) $a['id'] : 0;
		$url  = $id ? (string) wp_get_attachment_url( $id ) : '';
		$mime = $id ? (string) get_post_mime_type( $id ) : '';
		if ( '' === $url || 0 !== strpos( $mime, $kind . '/' ) ) {
			/* translators: %s: video or audio. */
			return BuildWire_Util::error( 'no_media', sprintf( __( 'Pass a %s attachment id from the media library.', 'buildwire' ), $kind ) );
		}
		return self::wrap( $kind, array( 'id' => $id ), '<figure class="wp-block-' . $kind . '"><' . $kind . ' controls src="' . esc_url( $url ) . '"></' . $kind . '></figure>' );
	}

	/**
	 * Embed by URL (YouTube, Vimeo and other oEmbed providers).
	 *
	 * @param array $a url.
	 * @return string|WP_Error
	 */
	public static function embed( array $a ) {
		$url = esc_url_raw( isset( $a['url'] ) ? (string) $a['url'] : '' );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return BuildWire_Util::error( 'bad_url', __( 'Pass a full https:// link to embed.', 'buildwire' ) );
		}
		return self::wrap( 'embed', array( 'url' => $url ), '<figure class="wp-block-embed"><div class="wp-block-embed__wrapper">' . "\n" . esc_url( $url ) . "\n" . '</div></figure>' );
	}

	/**
	 * File download.
	 *
	 * @param array $a id.
	 * @return string|WP_Error
	 */
	public static function file( array $a ) {
		$id  = isset( $a['id'] ) ? (int) $a['id'] : 0;
		$url = $id ? (string) wp_get_attachment_url( $id ) : '';
		if ( '' === $url ) {
			return BuildWire_Util::error( 'no_media', __( 'Pass a file attachment id from the media library.', 'buildwire' ) );
		}
		$name   = get_the_title( $id );
		$fileid = 'wp-block-file--media-' . wp_generate_uuid4();
		return self::wrap(
			'file',
			array(
				'id'     => $id,
				'href'   => $url,
				'fileId' => $fileid,
			),
			'<div class="wp-block-file"><a id="' . esc_attr( $fileid ) . '" href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a><a href="' . esc_url( $url ) . '" class="wp-block-file__button wp-element-button" download aria-describedby="' . esc_attr( $fileid ) . '">' . esc_html__( 'Download', 'buildwire' ) . '</a></div>'
		);
	}

	/**
	 * Code.
	 *
	 * @param array $a code.
	 * @return string
	 */
	public static function code( array $a ) {
		return self::wrap( 'code', array(), '<pre class="wp-block-code"><code>' . esc_html( (string) $a['code'] ) . '</code></pre>' );
	}

	/**
	 * Details (accordion item).
	 *
	 * @param array $a summary, text.
	 * @return string
	 */
	public static function details( array $a ) {
		return self::wrap( 'details', array(), '<details class="wp-block-details"><summary>' . self::t( $a['summary'] ) . '</summary>' . self::paragraph( array( 'text' => isset( $a['text'] ) ? $a['text'] : '' ) ) . '</details>' );
	}

	/**
	 * Social links.
	 *
	 * @param array $a links: [ { service, url } ].
	 * @return string|WP_Error
	 */
	public static function social_links( array $a ) {
		$links = isset( $a['links'] ) ? (array) $a['links'] : array();
		$inner = '';
		foreach ( $links as $link ) {
			$link    = (array) $link;
			$service = sanitize_key( isset( $link['service'] ) ? $link['service'] : '' );
			$url     = esc_url_raw( isset( $link['url'] ) ? (string) $link['url'] : '' );
			if ( '' !== $service && '' !== $url ) {
				$inner .= self::wrap(
					'social-link',
					array(
						'url'     => $url,
						'service' => $service,
					),
					null
				) . "\n\n";
			}
		}
		if ( '' === $inner ) {
			return BuildWire_Util::error( 'no_links', __( 'Pass links with a service (facebook, instagram, x, youtube, linkedin...) and a url.', 'buildwire' ) );
		}
		return self::wrap( 'social-links', array(), '<ul class="wp-block-social-links">' . trim( $inner ) . '</ul>' );
	}

	/**
	 * Query loop of posts with title and excerpt.
	 *
	 * @param array $a post_type, per_page.
	 * @return string
	 */
	public static function query_loop( array $a ) {
		$type  = isset( $a['post_type'] ) && post_type_exists( (string) $a['post_type'] ) ? (string) $a['post_type'] : 'post';
		$query = array(
			'perPage'  => max( 1, min( 24, isset( $a['per_page'] ) ? (int) $a['per_page'] : 6 ) ),
			'pages'    => 0,
			'offset'   => 0,
			'postType' => $type,
			'order'    => 'desc',
			'orderBy'  => 'date',
			'author'   => '',
			'search'   => '',
			'exclude'  => array(),
			'sticky'   => '',
			'inherit'  => false,
		);
		$tpl   = self::wrap( 'post-title', array( 'isLink' => true ), null ) . "\n\n" . self::wrap( 'post-excerpt', array(), null );
		return self::wrap(
			'query',
			array(
				'queryId' => 0,
				'query'   => $query,
			),
			'<div class="wp-block-query">' . self::wrap( 'post-template', array(), $tpl ) . '</div>'
		);
	}
}
