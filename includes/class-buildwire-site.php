<?php
/**
 * Site and page operations used by the abilities.
 *
 * Every write goes through BuildWire_Site::change(), which snapshots the page first,
 * records the change, and returns preview links plus a change id for undo.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site, page and media operations.
 */
final class BuildWire_Site {

	/**
	 * Run a change with a snapshot, a history record and links in the result.
	 *
	 * @param string   $ability Ability name.
	 * @param int      $post_id Post id, 0 when the callback creates a post.
	 * @param string   $summary Human summary.
	 * @param callable $work    Callback returning array (may include post_id) or WP_Error.
	 * @return array|WP_Error
	 */
	public static function change( $ability, $post_id, $summary, callable $work ) {
		$allowed = self::allow_change( $ability, $post_id, $summary );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$before  = BuildWire_History::capture( $post_id );
		$outside = $post_id ? self::outside_changes( $post_id ) : array();
		$result  = call_user_func( $work );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result    = is_array( $result ) ? $result : array();
		$target    = isset( $result['post_id'] ) ? (int) $result['post_id'] : (int) $post_id;
		$change_id = BuildWire_History::record( $ability, $target, $before, $summary );
		clean_post_cache( $target );
		$warnings = isset( $result['warnings'] ) ? (array) $result['warnings'] : array();
		unset( $result['warnings'] );
		if ( BuildWire_Elementor::is_built_with( $target ) ) {
			$warnings = array_merge( $warnings, BuildWire_Checks::elementor( BuildWire_Elementor::get_elements( $target ), $target ) );
		} elseif ( get_post( $target ) ) {
			$warnings = array_merge( $warnings, BuildWire_Checks::blocks( get_post_field( 'post_content', $target ), $target ) );
		}
		$warnings = array_values( array_unique( array_merge( $outside, $warnings ) ) );
		self::remember_state( $target );
		$out = array(
			'ok'        => true,
			'post_id'   => $target,
			'change_id' => $change_id,
		);
		if ( $warnings ) {
			$out['warnings'] = $warnings;
		}
		return array_merge( $out, $result, BuildWire_Checks::page_facts( $target ), BuildWire_Util::links( $target ) );
	}

	/**
	 * Let add-ons refuse a change before anything is written, then announce it.
	 *
	 * @param string $ability Ability name.
	 * @param int    $post_id Post id, 0 when the change creates a post.
	 * @param string $summary Human summary.
	 * @param array  $extra   Extra context, for example undo_of.
	 * @return true|WP_Error
	 */
	public static function allow_change( $ability, $post_id, $summary, array $extra = array() ) {
		$key     = BuildWire_Auth::current_key();
		$context = array_merge(
			array(
				'ability'    => (string) $ability,
				'post_id'    => (int) $post_id,
				'summary'    => (string) $summary,
				'user_id'    => get_current_user_id(),
				'key_id'     => $key ? (string) $key['id'] : '',
				'profile'    => BuildWire_Auth::current_profile(),
				'request_id' => BuildWire_History::request_id(),
				'undo_of'    => 0,
			),
			$extra
		);
		/**
		 * Filter whether a change may run. Return a WP_Error to refuse it; its message reaches the
		 * AI client and nothing is written or recorded.
		 *
		 * @since 1.3.1
		 *
		 * @param true|WP_Error $allowed True to let the change run.
		 * @param array         $context ability, post_id (0 when a post is about to be created),
		 *                               summary, user_id, key_id, profile, request_id, undo_of.
		 */
		$allowed = apply_filters( 'buildwire_allow_change', true, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		/**
		 * Fires before a change is written, after the snapshot checks and add-on vetoes passed.
		 *
		 * @since 1.3.1
		 *
		 * @param array $context Same keys as the buildwire_allow_change filter.
		 */
		do_action( 'buildwire_before_change', $context );
		return true;
	}

	/**
	 * Remember template and status after a BuildWire write, to spot outside edits later.
	 *
	 * @param int $post_id Post id.
	 */
	private static function remember_state( $post_id ) {
		if ( ! get_post( $post_id ) ) {
			return;
		}
		update_post_meta(
			$post_id,
			'_buildwire_state',
			array(
				'template' => (string) get_post_meta( $post_id, '_wp_page_template', true ),
				'status'   => get_post_status( $post_id ),
				'modified' => get_post_field( 'post_modified_gmt', $post_id ),
			)
		);
	}

	/**
	 * Report changes made outside BuildWire since its last write to this page.
	 *
	 * @param int $post_id Post id.
	 * @return string[]
	 */
	private static function outside_changes( $post_id ) {
		$state = get_post_meta( $post_id, '_buildwire_state', true );
		if ( ! is_array( $state ) ) {
			return array();
		}
		$out      = array();
		$template = (string) get_post_meta( $post_id, '_wp_page_template', true );
		if ( $template !== $state['template'] ) {
			$out[] = sprintf( 'The page template changed outside BuildWire since its last change, from "%1$s" to "%2$s" (for example in wp-admin or the Elementor editor). Set it again with buildwire/update-page if that was not intended.', '' === $state['template'] ? 'default' : $state['template'], '' === $template ? 'default' : $template );
		}
		$status = get_post_status( $post_id );
		if ( $status !== $state['status'] ) {
			$out[] = sprintf( 'The page status changed outside BuildWire from %1$s to %2$s.', $state['status'], $status );
		}
		if ( get_post_field( 'post_modified_gmt', $post_id ) !== $state['modified'] && ! $out ) {
			$out[] = 'The page was edited outside BuildWire since its last change. Read it again with buildwire/get-page before relying on element ids.';
		}
		return $out;
	}

	/**
	 * Site overview.
	 *
	 * @return array
	 */
	public static function overview() {
		global $wp_version;
		$theme    = wp_get_theme();
		$builders = array(
			'block_editor' => array(
				'active'      => true,
				'block_theme' => wp_is_block_theme(),
			),
		);
		if ( BuildWire_Elementor::is_active() ) {
			$builders['elementor'] = array(
				'active'          => true,
				'version'         => BuildWire_Elementor::version(),
				'pro'             => defined( 'ELEMENTOR_PRO_VERSION' ),
				'atomic_elements' => BuildWire_Elementor::atomic_active(),
				'default_format'  => self::elementor_format( 'auto' ),
			);
		}
		if ( defined( 'KADENCE_BLOCKS_VERSION' ) ) {
			$builders['kadence_blocks'] = array(
				'active'  => true,
				'version' => KADENCE_BLOCKS_VERSION,
			);
		}
		if ( defined( 'GENERATEBLOCKS_VERSION' ) ) {
			$builders['generateblocks'] = array(
				'active'  => true,
				'version' => GENERATEBLOCKS_VERSION,
				'v2'      => version_compare( GENERATEBLOCKS_VERSION, '2.0.0', '>=' ),
			);
		}
		$key = BuildWire_Auth::current_key();
		return array(
			'site'                => array(
				'name'     => get_bloginfo( 'name' ),
				'url'      => home_url( '/' ),
				'language' => get_bloginfo( 'language' ),
				'timezone' => wp_timezone_string(),
			),
			'wordpress'           => $wp_version,
			'php'                 => PHP_VERSION,
			'theme'               => array(
				'name'     => $theme->get( 'Name' ),
				'template' => get_template(),
				'version'  => $theme->get( 'Version' ),
			),
			'builders'            => $builders,
			'default_builder'     => self::builder_for( 0, 'auto' ),
			'default_block_style' => BuildWire_Blocks::auto_dialect(),
			'connection'          => array(
				'via'     => $key ? 'BuildWire key: ' . $key['name'] : 'WordPress session or Application Password',
				'profile' => BuildWire_Auth::current_profile(),
				'pages'   => $key && ! empty( $key['pages'] ) ? $key['pages'] : 'all',
			),
			'buildwire'           => BUILDWIRE_VERSION,
		);
	}

	/**
	 * Which builder to use.
	 *
	 * @param int    $post_id   Existing post or 0.
	 * @param string $requested auto, elementor or blocks.
	 * @param string $type      post or page. Posts use the block editor unless Elementor is asked for.
	 * @return string elementor or blocks.
	 */
	public static function builder_for( $post_id, $requested, $type = 'page' ) {
		if ( $post_id ) {
			return BuildWire_Elementor::is_built_with( $post_id ) ? 'elementor' : 'blocks';
		}
		if ( 'elementor' === $requested && BuildWire_Elementor::is_active() ) {
			return 'elementor';
		}
		if ( 'blocks' === $requested || 'post' === $type ) {
			return 'blocks';
		}
		$settings = BuildWire_Admin::settings();
		if ( 'blocks' === $settings['default_builder'] ) {
			return 'blocks';
		}
		return BuildWire_Elementor::is_active() ? 'elementor' : 'blocks';
	}

	/**
	 * Elementor output format.
	 *
	 * @param string $requested auto, classic or atomic.
	 * @return string classic or atomic.
	 */
	public static function elementor_format( $requested ) {
		if ( 'classic' === $requested ) {
			return 'classic';
		}
		if ( 'atomic' === $requested ) {
			return BuildWire_Emitter_Atomic::available() ? 'atomic' : 'classic';
		}
		$settings = BuildWire_Admin::settings();
		if ( 'classic' === $settings['elementor_format'] ) {
			return 'classic';
		}
		return BuildWire_Emitter_Atomic::available() ? 'atomic' : 'classic';
	}

	/**
	 * Format of an existing Elementor page: atomic if any atomic element exists.
	 *
	 * @param array $elements Elements.
	 * @return string
	 */
	public static function existing_format( array $elements ) {
		foreach ( $elements as $el ) {
			if ( isset( $el['elType'] ) && 0 === strpos( $el['elType'], 'e-' ) ) {
				return 'atomic';
			}
			if ( isset( $el['elType'] ) && in_array( $el['elType'], array( 'container', 'section' ), true ) ) {
				return 'classic';
			}
		}
		return self::elementor_format( 'auto' );
	}

	/**
	 * Post types the client may work with.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = array( 'page', 'post' );
		if ( post_type_exists( 'elementor_library' ) ) {
			$types[] = 'elementor_library';
		}
		if ( post_type_exists( 'wp_block' ) ) {
			$types[] = 'wp_block';
		}
		return $types;
	}

	/**
	 * List pages.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function list_pages( array $input ) {
		$type   = isset( $input['post_type'] ) && in_array( $input['post_type'], self::post_types(), true ) ? $input['post_type'] : 'page';
		$status = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'any';
		$query  = new WP_Query(
			array(
				'post_type'        => $type,
				'post_status'      => 'any' === $status ? array( 'publish', 'draft', 'pending', 'private', 'future' ) : $status,
				's'                => isset( $input['search'] ) ? sanitize_text_field( $input['search'] ) : '',
				'posts_per_page'   => isset( $input['per_page'] ) ? max( 1, min( 100, (int) $input['per_page'] ) ) : 30,
				'paged'            => isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'no_found_rows'    => false,
				'suppress_filters' => false,
				'post__in'         => BuildWire_Auth::allowed_pages(),
			)
		);
		$items  = array();
		foreach ( $query->posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$items[] = array(
				'id'       => $post->ID,
				'title'    => get_the_title( $post ),
				'status'   => $post->post_status,
				'slug'     => $post->post_name,
				'builder'  => BuildWire_Elementor::is_built_with( $post->ID ) ? 'elementor' : ( has_blocks( $post ) ? 'blocks' : 'classic' ),
				'modified' => get_post_modified_time( 'c', true, $post ),
				'url'      => 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post ),
			);
		}
		$front = (int) get_option( 'page_on_front' );
		return array(
			'post_type'     => $type,
			'total'         => (int) $query->found_posts,
			'pages'         => (int) $query->max_num_pages,
			'front_page_id' => $front,
			'items'         => $items,
		);
	}

	/**
	 * Read one page in its builder's format.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function get_page( array $input ) {
		$post = get_post( isset( $input['post_id'] ) ? (int) $input['post_id'] : 0 );
		if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return BuildWire_Util::error( 'not_found', __( 'No editable post with that id.', 'buildwire' ) );
		}
		$detail = isset( $input['detail'] ) ? $input['detail'] : 'outline';
		$out    = array(
			'post_id'  => $post->ID,
			'title'    => $post->post_title,
			'type'     => $post->post_type,
			'status'   => $post->post_status,
			'slug'     => $post->post_name,
			'template' => (string) get_post_meta( $post->ID, '_wp_page_template', true ),
		);
		if ( BuildWire_Elementor::is_built_with( $post->ID ) ) {
			$elements          = BuildWire_Elementor::get_elements( $post->ID );
			if ( ! empty( $input['element_id'] ) ) {
				$found = BuildWire_Elementor::find( $elements, (string) $input['element_id'] );
				if ( ! $found ) {
					return BuildWire_Util::error( 'element_not_found', __( 'No element with that id.', 'buildwire' ) );
				}
				return array(
					'post_id' => $post->ID,
					'element' => $found,
				);
			}
			$out['builder']    = 'elementor';
			$out['format']     = self::existing_format( $elements );
			$out['elements']   = 'full' === $detail ? $elements : BuildWire_Elementor::outline( $elements );
			$out['edit_hint']  = 'Edit elements by id with buildwire/elementor-update-element, -insert-element, -remove-element, -move-element, or append whole sections with buildwire/add-sections.';
		} else {
			$blocks           = BuildWire_Blocks::parse( $post->post_content );
			$out['builder']   = 'blocks';
			$out['blocks']    = BuildWire_Blocks::tree( $blocks, '', 'full' === $detail );
			$out['edit_hint'] = 'Edit blocks by path with buildwire/blocks-update-text, -replace-block, -insert-block, -remove-block, or append sections with buildwire/add-sections.';
			if ( 'markup' === $detail ) {
				$out['markup'] = $post->post_content;
			}
		}
		$out['history'] = array_map(
			static function ( $row ) {
				return array(
					'change_id' => (int) $row['id'],
					'when'      => $row['created_at'] . ' UTC',
					'summary'   => $row['summary'],
					'state'     => $row['state'],
				);
			},
			BuildWire_History::list_changes(
				array(
					'post_id' => $post->ID,
					'limit'   => 5,
				)
			)
		);
		return array_merge( $out, BuildWire_Util::links( $post->ID ) );
	}

	/**
	 * A page template this site offers, or empty for the default template.
	 *
	 * @param string $template Requested template.
	 * @return string
	 */
	private static function valid_template( $template ) {
		$template = sanitize_text_field( $template );
		$allowed  = array_merge( array( 'default', 'elementor_canvas', 'elementor_header_footer', 'elementor_theme' ), array_keys( wp_get_theme()->get_page_templates() ) );
		if ( function_exists( 'get_block_templates' ) && wp_is_block_theme() ) {
			foreach ( get_block_templates( array(), 'wp_template' ) as $block_template ) {
				$allowed[] = $block_template->slug;
			}
		}
		return in_array( $template, $allowed, true ) ? $template : '';
	}

	/**
	 * Store a page's section gradients.
	 *
	 * @param int    $post_id Post id.
	 * @param string $css     Layout rules from an emitter.
	 * @return string Always empty.
	 */
	private static function append_layout_css( $post_id, $css ) {
		BuildWire_CSS::add( $post_id, $css );
		return '';
	}

	/**
	 * Create a draft page.
	 *
	 * @param string $title    Title.
	 * @param string $type     Post type.
	 * @param string $slug     Slug.
	 * @param string $template Page template.
	 * @return int|WP_Error
	 */
	public static function insert_draft( $title, $type, $slug, $template ) {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => $type,
					'post_title'   => $title,
					'post_name'    => $slug,
					'post_status'  => 'draft',
					'post_content' => '',
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( '' !== $template ) {
			update_post_meta( $id, '_wp_page_template', $template );
		}
		return (int) $id;
	}

	/**
	 * Build a new page from sections.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function build_page( array $input ) {
		$title = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '';
		if ( '' === $title ) {
			return BuildWire_Util::error( 'no_title', __( 'A page title is required.', 'buildwire' ) );
		}
		$type     = ( isset( $input['post_type'] ) && 'post' === $input['post_type'] ) ? 'post' : 'page';
		$requested = isset( $input['builder'] ) ? $input['builder'] : 'auto';
		if ( 'elementor' === $requested && ! BuildWire_Elementor::is_active() ) {
			return BuildWire_Util::error( 'elementor_inactive', __( 'Elementor is not active on this site, so the page was not built. Ask the user to install and activate Elementor (Plugins > Add New > search "Elementor"), or confirm they want the block editor instead and call again with builder "blocks".', 'buildwire' ) );
		}
		$builder  = self::builder_for( 0, $requested, $type );
		$sections = BuildWire_Composer::compose( isset( $input['sections'] ) && is_array( $input['sections'] ) ? $input['sections'] : array() );
		if ( is_wp_error( $sections ) ) {
			return $sections;
		}
		$slug = isset( $input['slug'] ) ? sanitize_title( $input['slug'] ) : '';

		if ( 'elementor' === $builder ) {
			$format   = self::elementor_format( isset( $input['elementor_format'] ) ? $input['elementor_format'] : 'auto' );
			$emitter  = 'atomic' === $format ? new BuildWire_Emitter_Atomic() : new BuildWire_Emitter_Elementor();
			$elements = $emitter->emit( $sections );
			$layout_css = $emitter->extra_css;
			$elements = BuildWire_Elementor::validate( $elements );
			if ( is_wp_error( $elements ) ) {
				return $elements;
			}
			$template = isset( $input['template'] ) && in_array( $input['template'], array( 'elementor_canvas', 'elementor_header_footer', 'default' ), true ) ? $input['template'] : ( wp_is_block_theme() ? 'elementor_canvas' : 'elementor_header_footer' );
			return self::change(
				'buildwire/build-page',
				0,
				sprintf( 'Built "%s" with Elementor (%s, %d sections)', $title, $format, count( $sections ) ),
				static function () use ( $title, $type, $slug, $template, $elements, $format, $sections, $layout_css ) {
					$id = self::insert_draft( $title, $type, $slug, $template );
					if ( is_wp_error( $id ) ) {
						return $id;
					}
					self::append_layout_css( $id, $layout_css );
					$saved = BuildWire_Elementor::save( $id, $elements );
					if ( is_wp_error( $saved ) ) {
						wp_delete_post( $id, true );
						return $saved;
					}
					$out = array(
						'post_id'  => $id,
						'builder'  => 'elementor',
						'format'   => $format,
						'sections' => count( $sections ),
						'outline'  => BuildWire_Elementor::outline( BuildWire_Elementor::get_elements( $id ) ),
					);
					if ( 'elementor_canvas' === $template && wp_is_block_theme() ) {
						$out['note'] = 'This site uses a block theme, so the page uses the Elementor Canvas template for full-width sections. Canvas has no theme header or footer: add them as sections if the page needs them.';
					}
					return $out;
				}
			);
		}

		$dialect = isset( $input['block_style'] ) ? sanitize_key( $input['block_style'] ) : 'auto';
		$dialect = 'auto' === $dialect ? BuildWire_Blocks::auto_dialect() : $dialect;
		if ( ! BuildWire_Blocks::dialect_available( $dialect ) ) {
			return BuildWire_Util::error( 'block_style_missing', sprintf( /* translators: %s: block library. */ __( 'The %s block library is not active. Use block_style "core" or "auto".', 'buildwire' ), $dialect ) );
		}
		$emitter    = new BuildWire_Emitter_Blocks( $dialect );
		$markup     = $emitter->emit( $sections );
		$layout_css = $emitter->extra_css;
		$template   = isset( $input['template'] ) ? self::valid_template( (string) $input['template'] ) : '';
		return self::change(
			'buildwire/build-page',
			0,
			sprintf( 'Built "%s" with blocks (%s, %d sections)', $title, $dialect, count( $sections ) ),
			static function () use ( $title, $type, $slug, $template, $markup, $dialect, $sections, $layout_css ) {
				$id = self::insert_draft( $title, $type, $slug, $template );
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				self::append_layout_css( $id, $layout_css );
				$updated = wp_update_post(
					wp_slash(
						array(
							'ID'           => $id,
							'post_content' => $markup,
						)
					),
					true
				);
				if ( is_wp_error( $updated ) ) {
					wp_delete_post( $id, true );
					return $updated;
				}
				return array(
					'post_id'     => $id,
					'builder'     => 'blocks',
					'block_style' => $dialect,
					'sections'    => count( $sections ),
					'blocks'      => BuildWire_Blocks::tree( BuildWire_Blocks::parse( get_post_field( 'post_content', $id ) ) ),
				);
			}
		);
	}

	/**
	 * Add sections to an existing page in its own builder.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function add_sections( array $input ) {
		$post_id  = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		$sections = BuildWire_Composer::compose( isset( $input['sections'] ) && is_array( $input['sections'] ) ? $input['sections'] : array() );
		if ( is_wp_error( $sections ) ) {
			return $sections;
		}
		$position = isset( $input['position'] ) ? (int) $input['position'] : -1;
		if ( BuildWire_Elementor::is_built_with( $post_id ) ) {
			$current = BuildWire_Elementor::get_elements( $post_id );
			$format  = self::existing_format( $current );
			$emitter = 'atomic' === $format ? new BuildWire_Emitter_Atomic() : new BuildWire_Emitter_Elementor();
			$new     = $emitter->emit( $sections );
			$css     = $emitter->extra_css;
			$done    = false;
			$tree    = BuildWire_Elementor::validate( BuildWire_Elementor::insert( $current, '', $position, $new, $done ), $current );
			if ( is_wp_error( $tree ) ) {
				return $tree;
			}
			return self::change(
				'buildwire/add-sections',
				$post_id,
				sprintf( 'Added %d section(s) to page %d', count( $sections ), $post_id ),
				static function () use ( $post_id, $tree, $new, $css ) {
					self::append_layout_css( $post_id, $css );
					$saved = BuildWire_Elementor::save( $post_id, $tree );
					if ( is_wp_error( $saved ) ) {
						return $saved;
					}
					return array( 'added_ids' => wp_list_pluck( $new, 'id' ) );
				}
			);
		}
		$dialect = isset( $input['block_style'] ) ? sanitize_key( $input['block_style'] ) : 'auto';
		$dialect = 'auto' === $dialect ? BuildWire_Blocks::auto_dialect() : $dialect;
		if ( ! BuildWire_Blocks::dialect_available( $dialect ) ) {
			$dialect = 'core';
		}
		$emitter = new BuildWire_Emitter_Blocks( $dialect );
		$new     = BuildWire_Blocks::parse( $emitter->emit( $sections ) );
		if ( '' !== $emitter->extra_css ) {
			self::append_layout_css( $post_id, $emitter->extra_css );
		}
		$blocks = BuildWire_Blocks::insert_at( BuildWire_Blocks::parse( get_post_field( 'post_content', $post_id ) ), '', $position, $new );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		return self::write_blocks( 'buildwire/add-sections', $post_id, $blocks, sprintf( 'Added %d section(s) to page %d', count( $sections ), $post_id ) );
	}

	/**
	 * Save a block list to a post with history.
	 *
	 * @param string $ability Ability.
	 * @param int    $post_id Post id.
	 * @param array  $blocks  Parsed blocks.
	 * @param string $summary Summary.
	 * @return array|WP_Error
	 */
	public static function write_blocks( $ability, $post_id, array $blocks, $summary ) {
		$content = BuildWire_Blocks::serialize( $blocks );
		return self::change(
			$ability,
			$post_id,
			$summary,
			static function () use ( $post_id, $content ) {
				$updated = wp_update_post(
					wp_slash(
						array(
							'ID'           => $post_id,
							'post_content' => $content,
						)
					),
					true
				);
				if ( is_wp_error( $updated ) ) {
					return $updated;
				}
				return array( 'blocks' => BuildWire_Blocks::tree( BuildWire_Blocks::parse( get_post_field( 'post_content', $post_id ) ) ) );
			}
		);
	}

	/**
	 * Save an Elementor tree to a post with history.
	 *
	 * @param string $ability  Ability.
	 * @param int    $post_id  Post id.
	 * @param array  $elements Elements (validated here).
	 * @param string $summary  Summary.
	 * @param array  $extra    Extra result data.
	 * @return array|WP_Error
	 */
	public static function write_elementor( $ability, $post_id, array $elements, $summary, array $extra = array() ) {
		$elements = BuildWire_Elementor::validate( $elements, BuildWire_Elementor::get_elements( $post_id ) );
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}
		return self::change(
			$ability,
			$post_id,
			$summary,
			static function () use ( $post_id, $elements, $extra ) {
				$saved = BuildWire_Elementor::save( $post_id, $elements );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				return $extra;
			}
		);
	}

	/**
	 * Update page fields other than content and status.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_page( array $input ) {
		$post_id = (int) $input['post_id'];
		$fields  = array( 'ID' => $post_id );
		$changed = array();
		if ( isset( $input['title'] ) ) {
			$fields['post_title'] = sanitize_text_field( $input['title'] );
			$changed[]            = 'title';
		}
		if ( isset( $input['slug'] ) ) {
			$fields['post_name'] = sanitize_title( $input['slug'] );
			$changed[]           = 'slug';
		}
		if ( isset( $input['excerpt'] ) ) {
			$fields['post_excerpt'] = sanitize_textarea_field( $input['excerpt'] );
			$changed[]              = 'excerpt';
		}
		if ( isset( $input['parent_id'] ) ) {
			$fields['post_parent'] = absint( $input['parent_id'] );
			$changed[]             = 'parent';
		}
		if ( isset( $input['menu_order'] ) ) {
			$fields['menu_order'] = (int) $input['menu_order'];
			$changed[]            = 'menu order';
		}
		$template = isset( $input['template'] ) ? self::valid_template( (string) $input['template'] ) : null;
		if ( '' === $template && ! in_array( (string) $input['template'], array( '', 'default' ), true ) ) {
			$template = null;
		}
		if ( null !== $template ) {
			$changed[] = 'template';
		}
		$image = isset( $input['featured_image_id'] ) ? absint( $input['featured_image_id'] ) : null;
		if ( null !== $image ) {
			if ( $image && ! wp_attachment_is_image( $image ) ) {
				return BuildWire_Util::error( 'bad_image', __( 'featured_image_id is not an image in the media library.', 'buildwire' ) );
			}
			$changed[] = 'featured image';
		}
		if ( ! $changed ) {
			return BuildWire_Util::error( 'nothing_to_change', __( 'Pass at least one of title, slug, excerpt, parent_id, menu_order, template, featured_image_id.', 'buildwire' ) );
		}
		return self::change(
			'buildwire/update-page',
			$post_id,
			sprintf( 'Updated %s of page %d', implode( ', ', $changed ), $post_id ),
			static function () use ( $fields, $post_id, $template, $image ) {
				if ( count( $fields ) > 1 ) {
					$updated = wp_update_post( wp_slash( $fields ), true );
					if ( is_wp_error( $updated ) ) {
						return $updated;
					}
				}
				if ( null !== $template ) {
					update_post_meta( $post_id, '_wp_page_template', $template );
				}
				if ( null !== $image ) {
					if ( $image ) {
						set_post_thumbnail( $post_id, $image );
					} else {
						delete_post_thumbnail( $post_id );
					}
				}
				return array();
			}
		);
	}

	/**
	 * Change status: publish, draft, pending, private.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function set_status( array $input ) {
		$post_id = (int) $input['post_id'];
		$status  = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'publish';
		if ( ! in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ) {
			return BuildWire_Util::error( 'bad_status', __( 'Status must be publish, draft, pending or private.', 'buildwire' ) );
		}
		return self::change(
			'buildwire/publish-page',
			$post_id,
			sprintf( 'Set page %1$d to %2$s', $post_id, $status ),
			static function () use ( $post_id, $status ) {
				$updated = wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => $status,
					),
					true
				);
				return is_wp_error( $updated ) ? $updated : array();
			}
		);
	}

	/**
	 * Search the media library.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function list_media( array $input ) {
		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				's'              => isset( $input['search'] ) ? sanitize_text_field( $input['search'] ) : '',
				'posts_per_page' => isset( $input['per_page'] ) ? max( 1, min( 100, (int) $input['per_page'] ) ) : 30,
				'paged'          => isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$items = array();
		foreach ( $query->posts as $post ) {
			$meta    = wp_get_attachment_metadata( $post->ID );
			$items[] = array(
				'id'     => $post->ID,
				'title'  => $post->post_title,
				'alt'    => (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
				'url'    => wp_get_attachment_url( $post->ID ),
				'large'  => wp_get_attachment_image_url( $post->ID, 'large' ),
				'width'  => isset( $meta['width'] ) ? (int) $meta['width'] : 0,
				'height' => isset( $meta['height'] ) ? (int) $meta['height'] : 0,
			);
		}
		return array(
			'total' => (int) $query->found_posts,
			'items' => $items,
		);
	}

	/**
	 * Whether a URL is on this site.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_own_url( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return false;
		}
		foreach ( array( home_url( '/' ), site_url( '/' ), content_url( '/' ) ) as $own ) {
			$own_host = strtolower( (string) wp_parse_url( $own, PHP_URL_HOST ) );
			if ( $host === $own_host || preg_replace( '/^www\./', '', $host ) === preg_replace( '/^www\./', '', $own_host ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Import an image into the media library: an Openverse image by id, or a file already on this site.
	 * Images on other websites are never downloaded.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function upload_media( array $input ) {
		$credit = array();
		if ( ! empty( $input['openverse_id'] ) ) {
			$item = BuildWire_Stock::get( (string) $input['openverse_id'] );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$url    = esc_url_raw( $item['url'], array( 'https', 'http' ) );
			$credit = $item['credit'];
			if ( empty( $input['title'] ) && '' !== $item['title'] ) {
				$input['title'] = $item['title'];
			}
		} else {
			$url = isset( $input['url'] ) ? esc_url_raw( $input['url'], array( 'https', 'http' ) ) : '';
			if ( '' === $url || ! wp_http_validate_url( $url ) ) {
				return BuildWire_Util::error( 'bad_url', __( 'Give an openverse_id from buildwire/search-images, or the URL of an image on this site.', 'buildwire' ) );
			}
			if ( ! self::is_own_url( $url ) ) {
				return BuildWire_Util::error( 'external_url', __( 'BuildWire only imports images from this site or from Openverse. For any other image, ask the user to upload it to the media library, then use buildwire/list-media.', 'buildwire' ) );
			}
		}
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return BuildWire_Util::error( 'bad_url', __( 'The image URL is not valid.', 'buildwire' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$name = isset( $input['filename'] ) ? sanitize_file_name( $input['filename'] ) : '';
		if ( '' === $name ) {
			$name = sanitize_file_name( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		}
		$check = wp_check_filetype_and_ext( $tmp, $name );
		if ( empty( $check['type'] ) || 0 !== strpos( $check['type'], 'image/' ) || 'image/svg+xml' === $check['type'] ) {
			wp_delete_file( $tmp );
			return BuildWire_Util::error( 'not_image', 'image/svg+xml' === $check['type'] || preg_match( '/\.svgz?$/i', $name ) ? __( 'WordPress blocks SVG uploads for security, so BuildWire does too. Import a PNG or WebP version of the logo instead (for example a 2x PNG export).', 'buildwire' ) : __( 'Only JPEG, PNG, GIF, WebP and AVIF images can be imported.', 'buildwire' ) );
		}
		if ( ! pathinfo( $name, PATHINFO_EXTENSION ) && ! empty( $check['ext'] ) ) {
			$name .= '.' . $check['ext'];
		}
		$id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			0,
			isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : null
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return $id;
		}
		if ( ! empty( $input['alt'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $input['alt'] ) );
		}
		if ( $credit ) {
			BuildWire_Stock::save_credit( $id, $credit );
		}
		return array(
			'id'    => (int) $id,
			'url'   => wp_get_attachment_url( $id ),
			'large' => wp_get_attachment_image_url( $id, 'large' ),
			'alt'   => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'use'   => sprintf( 'Use {"image": {"id": %d}} in sections, or this id in Elementor and block images.', (int) $id ),
		);
	}
}
