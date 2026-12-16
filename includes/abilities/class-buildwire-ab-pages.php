<?php
/**
 * Site, pages, media and fonts abilities added in 1.3.0.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site, pages, media and fonts.
 */
final class BuildWire_Ab_Pages {

	const CONTEXT_OPTION = 'buildwire_site_context';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'buildwire_register_abilities', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register everything.
	 */
	public static function register() {
		self::site();
		self::pages();
		self::media();
		self::fonts();
	}

	/**
	 * Site.
	 */
	private static function site() {
		$r = 'BuildWire_Reg';

		$r::add(
			'site',
			'read',
			'list-toolsets',
			__( 'List toolsets', 'buildwire' ),
			'Every BuildWire toolset with what it is for and how many of its tools are switched on for this key.',
			array(),
			array(),
			static function () {
				$risks = BuildWire_Gate::risks();
				$out   = array();
				foreach ( BuildWire_Toolsets::all() as $slug => $set ) {
					$on  = 0;
					$all = BuildWire_Toolsets::members( $slug, false );
					$admin_set = in_array( $slug, BuildWire_Gate::admin_toolsets(), true );
					foreach ( BuildWire_Toolsets::members( $slug ) as $name ) {
						$risk = BuildWire_Gate::meta( $name )['risk'];
						if ( $admin_set && 'read' !== $risk && ( ! BuildWire_Auth::profile_allows( 'admin' ) || empty( BuildWire_Gate::safety()['admin_tools'] ) ) ) {
							continue;
						}
						if ( BuildWire_Auth::profile_allows( $risks[ $risk ]['profile'] ) ) {
							++$on;
						}
					}
					if ( $all ) {
						$out[ $slug ] = array(
							'label'  => $set[0],
							'about'  => $set[1],
							'tools'  => count( $all ),
							'usable' => $on,
						);
					}
				}
				return array(
					'mode'     => BuildWire_Server::mode(),
					'toolsets' => $out,
				);
			},
			$r::can_read()
		);

		$r::add(
			'site',
			'read',
			'site-context-get',
			__( 'Site context', 'buildwire' ),
			'What the site owner wrote about this site (business, tone, what to leave alone), plus its name and tagline. Read it before writing content.',
			array(),
			array(),
			static function () {
				return array(
					'name'    => get_bloginfo( 'name' ),
					'tagline' => get_bloginfo( 'description' ),
					'context' => (string) get_option( self::CONTEXT_OPTION, '' ),
					'note'    => '' === (string) get_option( self::CONTEXT_OPTION, '' ) ? 'The owner has not written a site context yet. Ask them about the business before inventing facts.' : '',
				);
			},
			$r::can_read()
		);
	}

	/**
	 * Pages.
	 */
	private static function pages() {
		$r = 'BuildWire_Reg';

		$r::add(
			'pages',
			'read',
			'list-changes',
			__( 'List recent changes', 'buildwire' ),
			'BuildWire\'s change log for one page or the whole site, with change ids for undo.',
			array(
				'post_id' => $r::int( 'Optional page id.' ),
				'limit'   => $r::int( 'Up to 100, default 20.' ),
			),
			array(),
			static function ( $a ) {
				$rows = BuildWire_History::list_changes( array( 'limit' => max( 1, min( 100, isset( $a['limit'] ) ? (int) $a['limit'] : 20 ) ) * ( empty( $a['post_id'] ) ? 1 : 5 ) ) );
				$out  = array();
				foreach ( $rows as $row ) {
					if ( ! empty( $a['post_id'] ) && (int) $row['post_id'] !== (int) $a['post_id'] ) {
						continue;
					}
					$out[] = array(
						'change_id' => (int) $row['id'],
						'when'      => $row['created_at'],
						'client'    => $row['key_name'],
						'post_id'   => (int) $row['post_id'],
						'summary'   => $row['summary'],
						'state'     => $row['state'],
					);
				}
				return array( 'changes' => array_slice( $out, 0, isset( $a['limit'] ) ? max( 1, min( 100, (int) $a['limit'] ) ) : 20 ) );
			},
			$r::can_read()
		);

		$status = static function ( $slug, $status, $label, $desc, array $extra = array() ) use ( $r ) {
			$r::add(
				'pages',
				'publish',
				$slug,
				$label,
				$desc,
				array_merge( array( 'post_id' => $r::post_id() ), $extra ),
				array_merge( array( 'post_id' ), array_keys( $extra ) ),
				static function ( $a ) use ( $slug, $status ) {
					$post_id = (int) $a['post_id'];
					$fields  = array(
						'ID'          => $post_id,
						'post_status' => $status,
					);
					if ( 'future' === $status ) {
						$time = strtotime( (string) $a['date'] );
						if ( ! $time || $time <= time() ) {
							return BuildWire_Util::error( 'bad_date', __( 'Pass a future date such as 2027-01-15 09:00 (site time).', 'buildwire' ) );
						}
						$fields['post_date']     = gmdate( 'Y-m-d H:i:s', $time );
						$fields['post_date_gmt'] = get_gmt_from_date( $fields['post_date'] );
						$fields['edit_date']     = true;
					}
					return BuildWire_Site::change(
						'buildwire/' . $slug,
						$post_id,
						sprintf( '%1$s page %2$d', 'future' === $status ? 'Scheduled' : 'Unpublished', $post_id ),
						static function () use ( $fields ) {
							$done = wp_update_post( wp_slash( $fields ), true );
							return is_wp_error( $done ) ? $done : array( 'status' => get_post_status( $fields['ID'] ) );
						}
					);
				},
				static function ( $a ) {
					return BuildWire_Auth::can_publish( isset( $a['post_id'] ) ? (int) $a['post_id'] : 0 );
				}
			);
		};
		$status( 'unpublish-page', 'draft', __( 'Unpublish a page', 'buildwire' ), 'Turn a live page or post back into a draft. Visitors stop seeing it. Undo publishes it again.' );
		$status( 'schedule-page', 'future', __( 'Schedule a page', 'buildwire' ), 'Publish a page or post automatically at a future date and time (site time zone).', array( 'date' => $r::str( 'Date and time, e.g. 2027-01-15 09:00.' ) ) );

		$r::add(
			'pages',
			'write',
			'set-page-template',
			__( 'Set the page template', 'buildwire' ),
			'Choose the theme template a page uses (for example full width or Elementor Canvas). Lists the available templates when template is empty.',
			array(
				'post_id'  => $r::post_id(),
				'template' => $r::str( 'Template file, or "default".' ),
			),
			array( 'post_id' ),
			static function ( $a ) {
				$post_id   = (int) $a['post_id'];
				$templates = array( 'default' => __( 'Default', 'buildwire' ) ) + wp_get_theme()->get_page_templates( get_post( $post_id ), get_post_type( $post_id ) );
				if ( empty( $a['template'] ) ) {
					return array( 'templates' => $templates );
				}
				$tpl = (string) $a['template'];
				if ( ! isset( $templates[ $tpl ] ) ) {
					return BuildWire_Util::error( 'bad_template', __( 'That template is not available for this page.', 'buildwire' ), array( 'templates' => $templates ) );
				}
				return BuildWire_Site::change(
					'buildwire/set-page-template',
					$post_id,
					'Set template ' . $tpl . ' on page ' . $post_id,
					static function () use ( $post_id, $tpl ) {
						update_post_meta( $post_id, '_wp_page_template', $tpl );
						return array( 'template' => $tpl );
					}
				);
			},
			$r::can_edit()
		);

		$r::add(
			'pages',
			'write',
			'set-featured-image',
			__( 'Set the featured image', 'buildwire' ),
			'Set or remove (image_id 0) a page or post\'s featured image.',
			array(
				'post_id'  => $r::post_id(),
				'image_id' => $r::int( 'Attachment id, or 0 to remove.' ),
			),
			array( 'post_id', 'image_id' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				$id      = (int) $a['image_id'];
				if ( $id && ! wp_attachment_is_image( $id ) ) {
					return BuildWire_Util::error( 'not_image', __( 'That attachment is not an image.', 'buildwire' ) );
				}
				return BuildWire_Site::change(
					'buildwire/set-featured-image',
					$post_id,
					( $id ? 'Set' : 'Removed' ) . ' featured image on ' . $post_id,
					static function () use ( $post_id, $id ) {
						if ( $id ) {
							set_post_thumbnail( $post_id, $id );
						} else {
							delete_post_thumbnail( $post_id );
						}
						return array( 'featured_image' => $id );
					}
				);
			},
			$r::can_edit()
		);

		$r::add(
			'pages',
			'write',
			'trash-page',
			__( 'Move a page to the trash', 'buildwire' ),
			'Move a draft page or post to the trash. Live pages need Full access. Undo restores it.',
			array( 'post_id' => $r::post_id() ),
			array( 'post_id' ),
			static function ( $a ) {
				$post_id = (int) $a['post_id'];
				if ( in_array( get_post_status( $post_id ), array( 'publish', 'future', 'private' ), true ) && ! BuildWire_Auth::profile_allows( 'publisher' ) ) {
					return BuildWire_Util::error( 'forbidden', __( 'This page is live. Trashing it needs a Full access key.', 'buildwire' ) );
				}
				if ( ! current_user_can( 'delete_post', $post_id ) ) {
					return BuildWire_Util::error( 'forbidden', __( 'The connected user cannot delete this page.', 'buildwire' ) );
				}
				return BuildWire_Site::change(
					'buildwire/trash-page',
					$post_id,
					'Trashed page ' . $post_id,
					static function () use ( $post_id ) {
						return wp_trash_post( $post_id ) ? array( 'trashed' => true ) : BuildWire_Util::error( 'trash_failed', __( 'The page could not be trashed.', 'buildwire' ) );
					}
				);
			},
			$r::can_edit()
		);
	}

	/**
	 * One attachment as an array.
	 *
	 * @param int $id Id.
	 * @return array
	 */
	private static function attachment( $id ) {
		$file = get_attached_file( $id );
		$meta = wp_get_attachment_metadata( $id );
		return array(
			'id'       => $id,
			'title'    => get_the_title( $id ),
			'url'      => wp_get_attachment_url( $id ),
			'mime'     => get_post_mime_type( $id ),
			'alt'      => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'caption'  => (string) wp_get_attachment_caption( $id ),
			'width'    => isset( $meta['width'] ) ? (int) $meta['width'] : null,
			'height'   => isset( $meta['height'] ) ? (int) $meta['height'] : null,
			'size'     => $file && file_exists( $file ) ? size_format( filesize( $file ) ) : null,
			'sizes'    => isset( $meta['sizes'] ) ? array_keys( (array) $meta['sizes'] ) : array(),
			'attached' => (int) get_post_field( 'post_parent', $id ),
		);
	}

	/**
	 * Where an attachment is used: featured images, block markup and Elementor data.
	 *
	 * @param int $id Attachment id.
	 * @return array
	 */
	private static function usage( $id ) {
		global $wpdb;
		$url   = (string) wp_get_attachment_url( $id );
		$base  = $url ? wp_basename( preg_replace( '/\.[a-z0-9]+$/i', '', $url ) ) : '';
		$found = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- usage scan, admin tool.
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %d LIMIT 50", $id ) ) as $pid ) {
			$found[ (int) $pid ] = 'featured image';
		}
		$like = '%' . $wpdb->esc_like( '"id":' . $id ) . '%';
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','private','future') AND post_type NOT IN ('revision','attachment') AND ( post_content LIKE %s OR post_content LIKE %s ) LIMIT 50", '%' . $wpdb->esc_like( 'wp-image-' . $id ) . '%', $like ) ) as $pid ) {
			$found[ (int) $pid ] = 'content';
		}
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND ( meta_value LIKE %s OR meta_value LIKE %s ) LIMIT 50", '%' . $wpdb->esc_like( '"id":' . $id . ',' ) . '%', '%' . $wpdb->esc_like( '"value":' . $id . '}' ) . '%' ) ) as $pid ) {
			$found[ (int) $pid ] = 'elementor';
		}
		if ( '' !== $base ) {
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','private','future') AND post_type NOT IN ('revision','attachment') AND post_content LIKE %s LIMIT 50", '%' . $wpdb->esc_like( $base ) . '%' ) ) as $pid ) {
				$found[ (int) $pid ] = isset( $found[ (int) $pid ] ) ? $found[ (int) $pid ] : 'content';
			}
		}
		// phpcs:enable
		$out = array();
		foreach ( $found as $pid => $how ) {
			$out[] = array(
				'post_id' => $pid,
				'title'   => get_the_title( $pid ),
				'how'     => $how,
			);
		}
		return $out;
	}

	/**
	 * Media.
	 */
	private static function media() {
		$r   = 'BuildWire_Reg';
		$att = static function ( $a ) {
			$id = isset( $a['id'] ) ? (int) $a['id'] : 0;
			return $id && 'attachment' === get_post_type( $id ) ? $id : 0;
		};
		$can_media = static function ( $a ) use ( $att ) {
			$id = $att( $a );
			if ( ! $id ) {
				return BuildWire_Util::error( 'not_found', __( 'No media item with that id.', 'buildwire' ) );
			}
			if ( ! BuildWire_Auth::profile_allows( 'draft' ) ) {
				return BuildWire_Util::error( 'forbidden', __( 'This key is read only.', 'buildwire' ) );
			}
			return current_user_can( 'edit_post', $id ) ? true : BuildWire_Util::error( 'forbidden', __( 'The connected user cannot edit this media item.', 'buildwire' ) );
		};

		$r::add(
			'media',
			'read',
			'get-media',
			__( 'Media: read one item', 'buildwire' ),
			'One media item: URL, type, alt text, caption, size, dimensions and generated sizes.',
			array( 'id' => $r::int( 'Attachment id.' ) ),
			array( 'id' ),
			static function ( $a ) use ( $att ) {
				$id = $att( $a );
				return $id ? self::attachment( $id ) : BuildWire_Util::error( 'not_found', __( 'No media item with that id.', 'buildwire' ) );
			},
			$r::can_read()
		);

		$r::add(
			'media',
			'write',
			'update-media',
			__( 'Media: update title, alt text or caption', 'buildwire' ),
			'Change a media item\'s title, alt text, caption or description.',
			array(
				'id'          => $r::int( 'Attachment id.' ),
				'title'       => $r::str( 'Title.' ),
				'alt'         => $r::str( 'Alt text describing the image.' ),
				'caption'     => $r::str( 'Caption.' ),
				'description' => $r::str( 'Description.' ),
			),
			array( 'id' ),
			static function ( $a ) use ( $att ) {
				$id     = $att( $a );
				$fields = array( 'ID' => $id );
				foreach ( array( 'title' => 'post_title', 'caption' => 'post_excerpt', 'description' => 'post_content' ) as $in => $col ) {
					if ( isset( $a[ $in ] ) ) {
						$fields[ $col ] = sanitize_text_field( (string) $a[ $in ] );
					}
				}
				if ( count( $fields ) > 1 ) {
					$done = wp_update_post( wp_slash( $fields ), true );
					if ( is_wp_error( $done ) ) {
						return $done;
					}
				}
				if ( isset( $a['alt'] ) ) {
					update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( (string) $a['alt'] ) );
				}
				return array_merge( array( 'ok' => true ), self::attachment( $id ) );
			},
			$can_media
		);

		$r::add(
			'media',
			'destructive',
			'delete-media',
			__( 'Media: delete permanently', 'buildwire' ),
			'Delete a media item and its files for good. This cannot be undone: check media-usage first and get the user\'s yes.',
			array(
				'id'      => $r::int( 'Attachment id.' ),
				'confirm' => $r::bool( 'Must be true, after the user agrees.' ),
			),
			array( 'id', 'confirm' ),
			static function ( $a ) use ( $att ) {
				$id = $att( $a );
				return wp_delete_attachment( $id, true ) ? array(
					'ok'      => true,
					'deleted' => $id,
				) : BuildWire_Util::error( 'delete_failed', __( 'The media item could not be deleted.', 'buildwire' ) );
			},
			static function ( $a ) use ( $att ) {
				$id = $att( $a );
				if ( ! $id ) {
					return BuildWire_Util::error( 'not_found', __( 'No media item with that id.', 'buildwire' ) );
				}
				return current_user_can( 'delete_post', $id ) ? true : BuildWire_Util::error( 'forbidden', __( 'The connected user cannot delete this media item.', 'buildwire' ) );
			}
		);

		$r::add(
			'media',
			'write',
			'regenerate-thumbnails',
			__( 'Media: regenerate image sizes', 'buildwire' ),
			'Rebuild the resized copies of one image, for example after the theme added new image sizes.',
			array( 'id' => $r::int( 'Image attachment id.' ) ),
			array( 'id' ),
			static function ( $a ) use ( $att ) {
				$id   = $att( $a );
				$file = get_attached_file( $id );
				if ( ! $file || ! file_exists( $file ) || ! wp_attachment_is_image( $id ) ) {
					return BuildWire_Util::error( 'no_file', __( 'The original image file is missing.', 'buildwire' ) );
				}
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$meta = wp_generate_attachment_metadata( $id, $file );
				wp_update_attachment_metadata( $id, $meta );
				return array(
					'ok'    => true,
					'sizes' => isset( $meta['sizes'] ) ? array_keys( $meta['sizes'] ) : array(),
				);
			},
			$can_media
		);

		$r::add(
			'media',
			'write',
			'set-alt-bulk',
			__( 'Media: set alt text for many images', 'buildwire' ),
			'Set alt text on up to 100 images in one call.',
			array(
				'items' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'  => array( 'type' => 'integer' ),
							'alt' => array( 'type' => 'string' ),
						),
					),
				),
			),
			array( 'items' ),
			static function ( $a ) {
				$done    = array();
				$skipped = array();
				foreach ( array_slice( (array) $a['items'], 0, 100 ) as $item ) {
					$item = (array) $item;
					$id   = isset( $item['id'] ) ? (int) $item['id'] : 0;
					if ( ! $id || ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) ) {
						$skipped[] = $id;
						continue;
					}
					update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( isset( $item['alt'] ) ? (string) $item['alt'] : '' ) );
					$done[] = $id;
				}
				return array(
					'ok'      => true,
					'updated' => $done,
					'skipped' => $skipped,
				);
			},
			$r::can_upload()
		);

		$r::add(
			'media',
			'read',
			'find-unused-media',
			__( 'Media: find unused items', 'buildwire' ),
			'Media items not attached to anything and not found in pages, featured images or Elementor data (latest 200 checked). Best effort: a theme or plugin may still use them.',
			array(),
			array(),
			static function () {
				$out = array();
				foreach ( get_posts(
					array(
						'post_type'   => 'attachment',
						'numberposts' => 200,
						'post_status' => 'inherit',
					)
				) as $p ) {
					if ( ! (int) $p->post_parent && ! self::usage( $p->ID ) && (int) get_option( 'site_icon' ) !== $p->ID && (int) get_theme_mod( 'custom_logo' ) !== $p->ID ) {
						$out[] = array(
							'id'    => $p->ID,
							'title' => $p->post_title,
							'mime'  => $p->post_mime_type,
						);
					}
				}
				return array(
					'unused' => $out,
					'note'   => 'Check each one before deleting.',
				);
			},
			$r::can_read()
		);

		$r::add(
			'media',
			'read',
			'find-missing-alt',
			__( 'Media: images without alt text', 'buildwire' ),
			'Library images that have no alt text (latest 300).',
			array(),
			array(),
			static function () {
				$out = array();
				foreach ( get_posts(
					array(
						'post_type'      => 'attachment',
						'post_mime_type' => 'image',
						'numberposts'    => 300,
						'post_status'    => 'inherit',
					)
				) as $p ) {
					if ( '' === trim( (string) get_post_meta( $p->ID, '_wp_attachment_image_alt', true ) ) ) {
						$out[] = array(
							'id'    => $p->ID,
							'title' => $p->post_title,
							'url'   => wp_get_attachment_url( $p->ID ),
						);
					}
				}
				return array(
					'count'  => count( $out ),
					'images' => $out,
					'next'   => 'Look at each image, then set alt text with set-alt-bulk.',
				);
			},
			$r::can_read()
		);

		$r::add(
			'media',
			'read',
			'media-sizes',
			__( 'Media: image sizes', 'buildwire' ),
			'Registered image sizes (thumbnail, medium, large and the theme\'s own) with dimensions and crop.',
			array(),
			array(),
			static function () {
				return array( 'sizes' => wp_get_registered_image_subsizes() );
			},
			$r::can_read()
		);

		foreach ( array( 'attach', 'detach' ) as $mode ) {
			$r::add(
				'media',
				'write',
				$mode . '-media',
				'attach' === $mode ? __( 'Media: attach to a page', 'buildwire' ) : __( 'Media: detach from its page', 'buildwire' ),
				'attach' === $mode ? 'Attach a media item to a page or post (it then shows in that page\'s media and galleries).' : 'Detach a media item from the page it is attached to. The file stays in the library.',
				'attach' === $mode ? array(
					'id'      => $r::int( 'Attachment id.' ),
					'post_id' => $r::int( 'Page or post to attach it to.' ),
				) : array( 'id' => $r::int( 'Attachment id.' ) ),
				'attach' === $mode ? array( 'id', 'post_id' ) : array( 'id' ),
				static function ( $a ) use ( $att, $mode ) {
					$id     = $att( $a );
					$parent = 'attach' === $mode ? (int) $a['post_id'] : 0;
					if ( 'attach' === $mode ) {
						$edit = BuildWire_Auth::can_edit( $parent );
						if ( is_wp_error( $edit ) ) {
							return $edit;
						}
					}
					$done = wp_update_post(
						array(
							'ID'          => $id,
							'post_parent' => $parent,
						),
						true
					);
					return is_wp_error( $done ) ? $done : array(
						'ok'       => true,
						'attached' => $parent,
					);
				},
				$can_media
			);
		}

		$r::add(
			'media',
			'read',
			'media-usage',
			__( 'Media: where an item is used', 'buildwire' ),
			'Pages and posts that use a media item as featured image, in block content or in Elementor data.',
			array( 'id' => $r::int( 'Attachment id.' ) ),
			array( 'id' ),
			static function ( $a ) use ( $att ) {
				$id = $att( $a );
				return $id ? array(
					'id'      => $id,
					'used_in' => self::usage( $id ),
				) : BuildWire_Util::error( 'not_found', __( 'No media item with that id.', 'buildwire' ) );
			},
			$r::can_read()
		);

		$r::add(
			'media',
			'read',
			'media-stats',
			__( 'Media: library statistics', 'buildwire' ),
			'How many media items of each type the library holds, and how much space the uploads folder uses.',
			array(),
			array(),
			static function () {
				$counts = (array) wp_count_attachments();
				$types  = array();
				foreach ( $counts as $mime => $n ) {
					if ( 'trash' !== $mime && $n ) {
						$group           = strtok( (string) $mime, '/' );
						$types[ $group ] = ( isset( $types[ $group ] ) ? $types[ $group ] : 0 ) + (int) $n;
					}
				}
				$upload = wp_upload_dir();
				$size   = function_exists( 'get_dirsize' ) ? get_dirsize( $upload['basedir'] ) : 0;
				return array(
					'by_type'      => $types,
					'total'        => array_sum( $types ),
					'uploads_size' => $size ? size_format( $size ) : null,
				);
			},
			$r::can_read()
		);
	}

	/**
	 * Fonts.
	 */
	private static function fonts() {
		$r = 'BuildWire_Reg';

		$r::add(
			'fonts',
			'read',
			'list-fonts',
			__( 'Fonts: list available fonts', 'buildwire' ),
			'Fonts this site can use: self-hosted BuildWire fonts, theme.json font families and the Elementor kit fonts.',
			array(),
			array(),
			static function () {
				$theme = array();
				foreach ( (array) wp_get_global_settings( array( 'typography', 'fontFamilies' ) ) as $origin => $list ) {
					foreach ( (array) $list as $f ) {
						if ( isset( $f['slug'] ) ) {
							$theme[ $f['slug'] ] = isset( $f['name'] ) ? $f['name'] : $f['slug'];
						}
					}
				}
				return array(
					'self_hosted' => array_keys( BuildWire_Fonts::all() ),
					'theme_json'  => $theme,
					'available'   => BuildWire_Checks::available_fonts(),
				);
			},
			$r::can_read()
		);

		$r::add(
			'fonts',
			'publish',
			'remove-font',
			__( 'Fonts: remove a self-hosted font', 'buildwire' ),
			'Delete a font BuildWire downloaded. Text that used it falls back to the next font in its stack, site-wide.',
			array( 'family' => $r::str( 'Font family name.' ) ),
			array( 'family' ),
			static function ( $a ) {
				$family = sanitize_text_field( (string) $a['family'] );
				if ( ! isset( BuildWire_Fonts::all()[ $family ] ) ) {
					return BuildWire_Util::error( 'not_found', __( 'BuildWire has no self-hosted font with that name.', 'buildwire' ) );
				}
				BuildWire_Fonts::remove( $family );
				return array(
					'ok'      => true,
					'removed' => $family,
				);
			},
			$r::can_design()
		);

		$r::add(
			'fonts',
			'read',
			'list-font-collections',
			__( 'Fonts: font library collections', 'buildwire' ),
			'Font collections registered in WordPress\'s font library (for example Google Fonts), with how many families each has.',
			array(),
			array(),
			static function () {
				if ( ! class_exists( 'WP_Font_Library' ) ) {
					return BuildWire_Util::error( 'no_font_library', __( 'This WordPress version has no font library.', 'buildwire' ) );
				}
				$out = array();
				foreach ( WP_Font_Library::get_instance()->get_font_collections() as $slug => $c ) {
					$out[] = array(
						'slug' => $slug,
						'name' => method_exists( $c, 'get_data' ) && ! is_wp_error( $c->get_data() ) ? $c->get_data()['name'] : $slug,
					);
				}
				return array( 'collections' => $out );
			},
			$r::can_read()
		);

		foreach ( array(
			'set-heading-font' => array( 'heading', __( 'Fonts: set the heading font', 'buildwire' ) ),
			'set-body-font'    => array( 'body', __( 'Fonts: set the body font', 'buildwire' ) ),
		) as $slug => $def ) {
			$role = $def[0];
			$r::add(
				'fonts',
				'publish',
				$slug,
				$def[1],
				'Set the site\'s ' . $role . ' font: in the Elementor kit when Elementor is active, otherwise in the block theme\'s global styles. Add the font first with add-font if the site lacks it. Undo restores the previous styles.',
				array( 'family' => $r::str( 'Font family name or theme.json slug.' ) ),
				array( 'family' ),
				static function ( $a ) use ( $role, $slug ) {
					$family = sanitize_text_field( (string) $a['family'] );
					if ( BuildWire_Elementor::is_active() ) {
						$ability = wp_get_ability( 'buildwire/elementor-set-kit-fonts' );
						if ( ! $ability ) {
							return BuildWire_Util::error( 'unavailable', __( 'The Elementor kit tool is not available.', 'buildwire' ) );
						}
						return $ability->execute(
							array(
								'fonts' => 'heading' === $role ? array(
									array(
										'id'     => 'primary',
										'family' => $family,
									),
									array(
										'id'     => 'secondary',
										'family' => $family,
									),
								) : array(
									array(
										'id'     => 'text',
										'family' => $family,
									),
								),
							)
						);
					}
					$ability = wp_get_ability( 'buildwire/blocks-set-global-typography' );
					if ( ! $ability ) {
						return BuildWire_Util::error( 'unavailable', __( 'The global styles tool is not available.', 'buildwire' ) );
					}
					return $ability->execute( array( 'heading' === $role ? 'heading_font' : 'body_font' => sanitize_title( $family ) ) );
				},
				$r::can_design()
			);
		}

		$r::add(
			'fonts',
			'read',
			'font-usage',
			__( 'Fonts: where fonts are used', 'buildwire' ),
			'Which font families the Elementor kit, the theme\'s global styles and recent BuildWire pages use.',
			array(),
			array(),
			static function () {
				$kit = array();
				if ( BuildWire_Elementor::is_active() ) {
					$id = (int) \Elementor\Plugin::$instance->kits_manager->get_active_id();
					$s  = (array) get_post_meta( $id, '_elementor_page_settings', true );
					foreach ( isset( $s['system_typography'] ) ? (array) $s['system_typography'] : array() as $row ) {
						if ( ! empty( $row['typography_font_family'] ) ) {
							$kit[ isset( $row['title'] ) ? $row['title'] : $row['_id'] ] = $row['typography_font_family'];
						}
					}
				}
				$styles = wp_get_global_styles();
				return array(
					'elementor_kit' => $kit,
					'global_styles' => array(
						'body'     => isset( $styles['typography']['fontFamily'] ) ? $styles['typography']['fontFamily'] : null,
						'headings' => isset( $styles['elements']['heading']['typography']['fontFamily'] ) ? $styles['elements']['heading']['typography']['fontFamily'] : null,
					),
					'self_hosted'   => array_keys( BuildWire_Fonts::all() ),
				);
			},
			$r::can_read()
		);

		$r::add(
			'fonts',
			'read',
			'preview-font-pair',
			__( 'Fonts: check a font pairing', 'buildwire' ),
			'Check whether a heading and body font pair is ready to use here (already available or needs add-font), and suggest weights.',
			array(
				'heading' => $r::str( 'Heading font family.' ),
				'body'    => $r::str( 'Body font family.' ),
			),
			array( 'heading', 'body' ),
			static function ( $a ) {
				$available = array_map( 'strtolower', (array) BuildWire_Checks::available_fonts() );
				$out       = array();
				foreach ( array( 'heading', 'body' ) as $role ) {
					$family       = sanitize_text_field( (string) $a[ $role ] );
					$out[ $role ] = array(
						'family'    => $family,
						'available' => in_array( strtolower( $family ), $available, true ),
						'weights'   => 'heading' === $role ? array( 600, 700 ) : array( 400, 600 ),
					);
				}
				$out['same_family'] = strtolower( $out['heading']['family'] ) === strtolower( $out['body']['family'] );
				$out['next']        = ( $out['heading']['available'] && $out['body']['available'] ) ? 'Both are ready. Apply with set-heading-font and set-body-font.' : 'Add the missing font with add-font first.';
				return $out;
			},
			$r::can_read()
		);
	}
}
