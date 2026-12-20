<?php
/**
 * Ability registration. Every BuildWire tool is a WordPress ability, so the official
 * MCP Adapter, the REST API and any other Abilities API client can use it.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the buildwire/* abilities.
 */
final class BuildWire_Abilities {

	const CATEGORY = 'buildwire';

	/**
	 * Names of registered abilities.
	 *
	 * @var string[]
	 */
	private static $names = array();

	/**
	 * Names registered twice (a development error, checked by the test suite).
	 *
	 * @var string[]
	 */
	private static $collisions = array();

	/**
	 * The last permission refusal of each ability in this request, keyed by ability name.
	 *
	 * @var WP_Error[]
	 */
	private static $refusals = array();

	/**
	 * Names that were registered twice.
	 *
	 * @return string[]
	 */
	public static function collisions() {
		return self::$collisions;
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * The reason the last permission check of an ability failed in this request.
	 *
	 * WP_Ability::execute() replaces a permission error with a generic ability_invalid_permissions
	 * error. Code that runs an ability itself can read the real reason here.
	 *
	 * @param string $name Ability name.
	 * @return WP_Error|null
	 */
	public static function last_refusal( $name ) {
		return isset( self::$refusals[ $name ] ) ? self::$refusals[ $name ] : null;
	}

	/**
	 * Run an ability the way BuildWire's own MCP tools do: permission first, so a refusal keeps its
	 * reason, then execute. For add-ons that call an ability from PHP (batches, background jobs).
	 *
	 * @param string $name  Ability name.
	 * @param mixed  $input Input, or null for abilities without an input schema.
	 * @return mixed|WP_Error The ability result, or a WP_Error with the real refusal reason.
	 */
	public static function run( $name, $input = null ) {
		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( (string) $name ) : null;
		if ( ! $ability ) {
			return BuildWire_Util::error( 'unknown_tool', __( 'That tool is not registered on this site.', 'buildwire' ) );
		}
		$allowed = $ability->check_permissions( $input );
		if ( true !== $allowed ) {
			return is_wp_error( $allowed ) ? $allowed : BuildWire_Util::error( 'forbidden', __( 'This key cannot run that tool.', 'buildwire' ) );
		}
		$result = $ability->execute( $input );
		if ( is_wp_error( $result ) && 'ability_invalid_permissions' === $result->get_error_code() && self::last_refusal( (string) $name ) ) {
			return self::last_refusal( (string) $name );
		}
		return $result;
	}

	/**
	 * Registered ability names.
	 *
	 * @return string[]
	 */
	public static function names() {
		if ( ! self::$names && function_exists( 'wp_get_abilities' ) && ! doing_action( 'wp_abilities_api_init' ) ) {
			wp_get_abilities();
		}
		return self::$names;
	}

	/**
	 * Category.
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'BuildWire', 'buildwire' ),
				'description' => __( 'Build pages and manage the WordPress site, with drafts, preview links and undo.', 'buildwire' ),
			)
		);
	}

	/**
	 * Register one ability.
	 *
	 * @param string        $slug        Slug without namespace.
	 * @param string        $label       Label.
	 * @param string        $description Description for the AI client.
	 * @param array|null    $input       Input schema, null for no input.
	 * @param callable      $execute     Execute callback.
	 * @param callable      $permission  Permission callback.
	 * @param array         $flags       readonly, destructive, idempotent.
	 * @param array         $group       Optional toolset and risk; derived from the slug and flags when empty.
	 */
	public static function add( $slug, $label, $description, $input, callable $execute, callable $permission, array $flags, array $group = array() ) {
		$name    = 'buildwire/' . $slug;
		if ( in_array( $name, self::$names, true ) ) {
			self::$collisions[] = $name;
			return;
		}
		$toolset = isset( $group['toolset'] ) ? $group['toolset'] : self::toolset_for( $slug );
		$risk    = isset( $group['risk'] ) ? $group['risk'] : ( 'publish-page' === $slug ? 'publish' : ( ! empty( $flags['readonly'] ) ? 'read' : 'write' ) );
		BuildWire_Gate::describe( $name, $toolset, $risk );
		$args = array(
			'label'               => $label,
			'description'         => $description,
			'category'            => self::CATEGORY,
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => static function ( $args = array() ) use ( $execute, $name ) {
				$args = is_array( $args ) ? $args : array();
				// Toolset tools log the ability they run, not themselves.
				if ( 0 === strpos( $name, 'buildwire/toolset-' ) ) {
					return call_user_func( $execute, $args );
				}
				return BuildWire_Log::timed(
					$name,
					static function () use ( $execute, $args ) {
						try {
							return call_user_func( $execute, $args );
						} catch ( Throwable $e ) {
							return BuildWire_Util::error( 'exception', $e->getMessage() );
						}
					}
				);
			},
			'permission_callback' => static function ( $args = array() ) use ( $permission, $name ) {
				$args = is_array( $args ) ? $args : array();
				$gate = BuildWire_Gate::check( $name, $args );
				if ( is_wp_error( $gate ) ) {
					self::$refusals[ $name ] = $gate;
					return $gate;
				}
				$allowed = call_user_func( $permission, $args );
				if ( true === $allowed ) {
					/**
					 * Filter a BuildWire tool's permission after BuildWire's own checks passed. Return a
					 * WP_Error to refuse the call with a reason the AI client can show; anything else
					 * keeps the call allowed. This filter can only refuse, never widen access.
					 *
					 * @since 1.3.1
					 *
					 * @param true   $allowed Always true here.
					 * @param string $name    Ability name, for example buildwire/update-page.
					 * @param array  $args    Tool input.
					 */
					$filtered = apply_filters( 'buildwire_ability_permission', true, $name, $args );
					if ( is_wp_error( $filtered ) ) {
						BuildWire_Log::refused( $name, $filtered );
						$allowed = $filtered;
					}
				}
				if ( is_wp_error( $allowed ) ) {
					self::$refusals[ $name ] = $allowed;
				}
				return $allowed;
			},
			'meta'                => array(
				'show_in_rest' => false,
				'mcp'          => array(
					'public' => true,
					'type'   => 'tool',
				),
				'buildwire'    => array(
					'toolset' => $toolset,
					'risk'    => $risk,
				),
				'annotations'  => array(
					'readonly'    => ! empty( $flags['readonly'] ),
					'destructive' => ! empty( $flags['destructive'] ),
					'idempotent'  => ! empty( $flags['idempotent'] ),
				),
			),
		);
		if ( null !== $input ) {
			$args['input_schema'] = $input;
		}
		if ( wp_register_ability( $name, $args ) ) {
			self::$names[] = $name;
		}
	}

	/**
	 * Toolset for one of the original abilities, from its slug.
	 *
	 * @param string $slug Slug without namespace.
	 * @return string
	 */
	private static function toolset_for( $slug ) {
		if ( 0 === strpos( $slug, 'blocks-' ) ) {
			return 'blocks';
		}
		if ( 0 === strpos( $slug, 'elementor-' ) ) {
			return 'elementor';
		}
		$map = array(
			'get-started'   => 'site',
			'site-overview' => 'site',
			'design-tokens' => 'site',
			'list-pages'    => 'site',
			'activity-log'  => 'site',
			'list-media'    => 'media',
			'upload-media'  => 'media',
			'search-images' => 'media',
			'add-font'      => 'fonts',
			'inspect-page'  => 'design',
		);
		return isset( $map[ $slug ] ) ? $map[ $slug ] : 'pages';
	}

	/**
	 * Object schema helper.
	 *
	 * @param array $props    Properties.
	 * @param array $required Required keys.
	 * @return array
	 */
	private static function obj( array $props, array $required = array() ) {
		$schema = array(
			'type'       => 'object',
			'properties' => $props,
		);
		if ( $required ) {
			$schema['required'] = $required;
		}
		return $schema;
	}

	/**
	 * Common property schemas.
	 *
	 * @return array
	 */
	private static function props() {
		return array(
			'post_id' => array(
				'type'        => 'integer',
				'description' => 'Page or post id from buildwire/list-pages.',
			),
			'markup'  => array(
				'type'        => 'string',
				'description' => 'Serialized block markup with <!-- wp:... --> comments.',
			),
			'path'    => array(
				'type'        => 'string',
				'description' => 'Block path from buildwire/get-page, e.g. "2" or "2.0.1".',
			),
		);
	}

	/**
	 * Read permission.
	 *
	 * @return callable
	 */
	private static function can_read() {
		return static function () {
			return BuildWire_Auth::can_read();
		};
	}

	/**
	 * Read permission for input post_id, inside a limited key's pages.
	 *
	 * @return callable
	 */
	private static function can_read_post() {
		return static function ( $args ) {
			return BuildWire_Auth::can_read_post( isset( $args['post_id'] ) ? (int) $args['post_id'] : 0 );
		};
	}

	/**
	 * Edit permission for input post_id.
	 *
	 * @return callable
	 */
	private static function can_edit() {
		return static function ( $args ) {
			return BuildWire_Auth::can_edit( isset( $args['post_id'] ) ? (int) $args['post_id'] : 0 );
		};
	}

	/**
	 * Edit permission that also requires the post to be built with Elementor.
	 *
	 * @return callable
	 */
	private static function can_edit_elementor() {
		return static function ( $args ) {
			$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
			$edit    = BuildWire_Auth::can_edit( $post_id );
			if ( is_wp_error( $edit ) ) {
				return $edit;
			}
			if ( ! BuildWire_Elementor::is_active() ) {
				return BuildWire_Util::error( 'no_elementor', __( 'Elementor is not active on this site.', 'buildwire' ) );
			}
			return true;
		};
	}

	/**
	 * Register everything.
	 */
	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$p        = self::props();
		$sections = array(
			'type'        => 'array',
			'minItems'    => 1,
			'maxItems'    => 40,
			'items'       => BuildWire_Composer::section_schema(),
			'description' => 'Page sections in order. BuildWire turns them into native, editable containers and widgets (Elementor) or blocks (block editor) styled with the site design tokens.',
		);
		$ro       = array(
			'readonly'   => true,
			'idempotent' => true,
		);
		$write    = array();

		self::add(
			'get-started',
			__( 'How to use BuildWire', 'buildwire' ),
			'Read this first. Returns the recommended workflow, section types, safety rules and which builder this site uses.',
			null,
			array( __CLASS__, 'guide' ),
			self::can_read(),
			$ro
		);

		self::add(
			'site-overview',
			__( 'Site overview', 'buildwire' ),
			'WordPress, theme and builder versions (Elementor, atomic editor, Kadence Blocks, GenerateBlocks), default builder, and what this connection may do.',
			null,
			array( 'BuildWire_Site', 'overview' ),
			self::can_read(),
			$ro
		);

		self::add(
			'design-tokens',
			__( 'Design tokens', 'buildwire' ),
			'Site colours and fonts from the Elementor kit, theme.json, Kadence and GeneratePress, plus the resolved roles (primary, text, heading, surface, dark...) BuildWire layouts use. Reuse these values in custom elements so pages match the site.',
			null,
			array( 'BuildWire_Tokens', 'report' ),
			self::can_read(),
			$ro
		);

		self::add(
			'list-pages',
			__( 'List pages', 'buildwire' ),
			'Pages (or posts, Elementor templates, synced patterns) with id, status, builder and preview URL, newest first.',
			self::obj(
				array(
					'post_type' => array(
						'type' => 'string',
						'enum' => BuildWire_Site::post_types(),
					),
					'status'    => array(
						'type' => 'string',
						'enum' => array( 'any', 'publish', 'draft', 'pending', 'private' ),
					),
					'search'    => array( 'type' => 'string' ),
					'per_page'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
					),
					'page'      => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				)
			),
			array( 'BuildWire_Site', 'list_pages' ),
			self::can_read(),
			$ro
		);

		self::add(
			'get-page',
			__( 'Read a page', 'buildwire' ),
			'One page in its builder format: an Elementor element tree with ids, or a block tree with paths. detail "outline" (default) is compact; "full" includes all settings or attributes; "markup" adds raw block markup. Also returns recent change ids.',
			self::obj(
				array(
					'post_id' => $p['post_id'],
					'detail'     => array(
						'type' => 'string',
						'enum' => array( 'outline', 'full', 'markup' ),
					),
					'element_id' => array(
						'type'        => 'string',
						'description' => 'Elementor only: return just this element and its children, with full settings.',
					),
				),
				array( 'post_id' )
			),
			array( 'BuildWire_Site', 'get_page' ),
			self::can_read_post(),
			$ro
		);

		self::add(
			'list-media',
			__( 'Search media', 'buildwire' ),
			'Images in the media library with id, alt text, URLs and size.',
			self::obj(
				array(
					'search'   => array( 'type' => 'string' ),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				)
			),
			array( 'BuildWire_Site', 'list_media' ),
			self::can_read(),
			$ro
		);

		self::add(
			'upload-media',
			__( 'Import an image', 'buildwire' ),
			'Import an image into the media library and return its id. Pass openverse_id from buildwire/search-images (the licence, creator and source are saved with the image), or url for an image already hosted on this site. Images on other websites are refused: ask the user to upload those to the media library. Always set alt text.',
			self::obj(
				array(
					'openverse_id' => array(
						'type'        => 'string',
						'description' => 'Image id from buildwire/search-images.',
					),
					'url'      => array(
						'type'        => 'string',
						'description' => 'URL of an image on this site.',
					),
					'alt'      => array( 'type' => 'string' ),
					'title'    => array( 'type' => 'string' ),
					'filename' => array( 'type' => 'string' ),
				),
				array( 'alt' )
			),
			array( 'BuildWire_Site', 'upload_media' ),
			static function () {
				return BuildWire_Auth::can_upload();
			},
			$write
		);

		self::add(
			'build-page',
			__( 'Build a page from sections', 'buildwire' ),
			'Create a new DRAFT landing page from a list of designed sections (hero, features, pricing, faq, testimonials, cta...). For blog posts and articles use buildwire/write-post, which writes in the normal block editor. Output is native and fully editable: Elementor containers and widgets, Elementor atomic elements, or blocks (core, Kadence Blocks or GenerateBlocks). Returns preview_url, edit links and a change_id for undo. Nothing goes live until buildwire/publish-page.',
			self::obj(
				array(
					'title'            => array( 'type' => 'string' ),
					'slug'             => array( 'type' => 'string' ),
					'post_type'        => array(
						'type' => 'string',
						'enum' => array( 'page', 'post' ),
					),
					'builder'          => array(
						'type'        => 'string',
						'enum'        => array( 'auto', 'elementor', 'blocks' ),
						'description' => 'auto uses the site default from buildwire/site-overview.',
					),
					'elementor_format' => array(
						'type' => 'string',
						'enum' => array( 'auto', 'classic', 'atomic' ),
					),
					'block_style'      => array(
						'type' => 'string',
						'enum' => array( 'auto', 'core', 'kadence', 'generateblocks' ),
					),
					'template'         => array(
						'type'        => 'string',
						'description' => 'Page template. Elementor: elementor_header_footer (default), elementor_canvas or default.',
					),
					'sections'         => $sections,
				),
				array( 'title', 'sections' )
			),
			array( 'BuildWire_Site', 'build_page' ),
			static function () {
				return BuildWire_Auth::can_create();
			},
			$write
		);

		self::add(
			'write-post',
			__( 'Write a blog post', 'buildwire' ),
			'Create a new DRAFT blog post (or plain text page) in the block editor, the normal WordPress writing screen. Use this for articles, news, guides and anything the user calls a post. Send content as simple HTML (h2-h4, p, ul, ol, blockquote, pre, img, figure, table, hr) or Markdown; it becomes native paragraph, heading, list, quote, code, image and table blocks. Also sets excerpt, categories, tags, featured image and the SEO title, description and focus keyword in Rank Math or Yoast. Do not put the title in the content; it is the h1. For designed landing pages use buildwire/build-page instead.',
			self::obj(
				array(
					'title'           => array( 'type' => 'string' ),
					'content'         => array(
						'type'        => 'string',
						'description' => 'Body as simple HTML or Markdown. Start with an intro paragraph, then h2 sections.',
					),
					'content_format'  => array(
						'type' => 'string',
						'enum' => array( 'auto', 'html', 'markdown' ),
					),
					'post_type'       => array(
						'type' => 'string',
						'enum' => array( 'post', 'page' ),
					),
					'slug'            => array( 'type' => 'string' ),
					'excerpt'         => array( 'type' => 'string' ),
					'categories'      => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'tags'            => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
					'featured_image'  => array(
						'type'        => 'integer',
						'description' => 'Media library attachment id, from buildwire/list-media or buildwire/upload-media.',
					),
					'seo_title'       => array( 'type' => 'string' ),
					'seo_description' => array( 'type' => 'string' ),
					'focus_keyword'   => array( 'type' => 'string' ),
				),
				array( 'title', 'content' )
			),
			array( 'BuildWire_Writer', 'write_post' ),
			static function () {
				return BuildWire_Auth::can_create();
			},
			$write
		);

		self::add(
			'add-sections',
			__( 'Add sections to a page', 'buildwire' ),
			'Insert new sections into an existing page in its own builder and format. position is the top-level index, -1 or omitted appends at the end.',
			self::obj(
				array(
					'post_id'     => $p['post_id'],
					'position'    => array( 'type' => 'integer' ),
					'block_style' => array(
						'type' => 'string',
						'enum' => array( 'auto', 'core', 'kadence', 'generateblocks' ),
					),
					'sections'    => $sections,
				),
				array( 'post_id', 'sections' )
			),
			array( 'BuildWire_Site', 'add_sections' ),
			self::can_edit(),
			$write
		);

		self::add(
			'duplicate-page',
			__( 'Duplicate a page as a draft', 'buildwire' ),
			'Copy a page, including its Elementor data or blocks, into a new draft. Use this to redesign a live page safely, then publish the copy when approved.',
			self::obj(
				array(
					'post_id' => $p['post_id'],
					'title'   => array( 'type' => 'string' ),
				),
				array( 'post_id' )
			),
			array( __CLASS__, 'duplicate' ),
			static function ( $args ) {
				$create = BuildWire_Auth::can_create();
				if ( is_wp_error( $create ) ) {
					return $create;
				}
				return current_user_can( 'edit_post', isset( $args['post_id'] ) ? (int) $args['post_id'] : 0 ) ? true : BuildWire_Util::error( 'forbidden', __( 'Cannot read that page.', 'buildwire' ) );
			},
			$write
		);

		self::add(
			'update-page',
			__( 'Update page details', 'buildwire' ),
			'Change title, slug, excerpt, parent, menu order, page template or featured image. Content and status have their own tools.',
			self::obj(
				array(
					'post_id'           => $p['post_id'],
					'title'             => array( 'type' => 'string' ),
					'slug'              => array( 'type' => 'string' ),
					'excerpt'           => array( 'type' => 'string' ),
					'parent_id'         => array( 'type' => 'integer' ),
					'menu_order'        => array( 'type' => 'integer' ),
					'template'          => array( 'type' => 'string' ),
					'featured_image_id' => array( 'type' => 'integer' ),
				),
				array( 'post_id' )
			),
			array( 'BuildWire_Site', 'update_page' ),
			self::can_edit(),
			array( 'idempotent' => true )
		);

		self::add(
			'publish-page',
			__( 'Publish or unpublish', 'buildwire' ),
			'Set status to publish, draft, pending or private. Only call this after the user has seen the preview_url and approved it.',
			self::obj(
				array(
					'post_id' => $p['post_id'],
					'status'  => array(
						'type' => 'string',
						'enum' => array( 'publish', 'draft', 'pending', 'private' ),
					),
				),
				array( 'post_id', 'status' )
			),
			array( 'BuildWire_Site', 'set_status' ),
			static function ( $args ) {
				return BuildWire_Auth::can_publish( isset( $args['post_id'] ) ? (int) $args['post_id'] : 0 );
			},
			array(
				'destructive' => true,
				'idempotent'  => true,
			)
		);

		self::add(
			'undo',
			__( 'Undo a change', 'buildwire' ),
			'Restore a page to its exact state before a change (content, Elementor data, title, status, template). Pass change_id from any write result or buildwire/activity-log, or post_id to undo the latest change on that page. The undo is recorded too, so it can itself be undone.',
			self::obj(
				array(
					'change_id' => array( 'type' => 'integer' ),
					'post_id'   => $p['post_id'],
				)
			),
			array( __CLASS__, 'undo' ),
			array( __CLASS__, 'can_undo' ),
			$write
		);

		self::add(
			'activity-log',
			__( 'Activity log', 'buildwire' ),
			'Every change made through BuildWire, newest first, with change ids for undo.',
			self::obj(
				array(
					'post_id' => $p['post_id'],
					'limit'   => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 200,
					),
				)
			),
			static function ( $args ) {
				$pages = BuildWire_Auth::allowed_pages();
				if ( $pages ) {
					// A key limited to some pages sees only their changes.
					$changes = array();
					foreach ( empty( $args['post_id'] ) ? $pages : array( (int) $args['post_id'] ) as $page ) {
						$changes = array_merge( $changes, BuildWire_History::list_changes( array_merge( $args, array( 'post_id' => $page ) ) ) );
					}
					usort(
						$changes,
						static function ( $a, $b ) {
							return (int) $b['id'] - (int) $a['id'];
						}
					);
					return array( 'changes' => array_slice( $changes, 0, isset( $args['limit'] ) ? max( 1, min( 200, (int) $args['limit'] ) ) : 50 ) );
				}
				return array( 'changes' => BuildWire_History::list_changes( $args ) );
			},
			static function ( $args ) {
				return empty( $args['post_id'] ) ? BuildWire_Auth::can_read() : BuildWire_Auth::can_read_post( (int) $args['post_id'] );
			},
			$ro
		);

		self::add(
			'elementor-list-widgets',
			__( 'Elementor: list widgets', 'buildwire' ),
			'Widgets registered on this site (core, Pro, add-ons), with an atomic flag. Raw HTML, shortcode and code widgets are excluded.',
			self::obj( array( 'search' => array( 'type' => 'string' ) ) ),
			static function ( $args ) {
				return array( 'widgets' => BuildWire_Elementor::list_widgets( isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '' ) );
			},
			self::can_read(),
			$ro
		);

		self::add(
			'elementor-widget-schema',
			__( 'Elementor: widget schema', 'buildwire' ),
			'Settings schema for one widget or element type: control names and types for classic widgets, typed props for atomic elements. Read this before writing settings by hand.',
			self::obj( array( 'name' => array( 'type' => 'string' ) ), array( 'name' ) ),
			static function ( $args ) {
				return BuildWire_Elementor::widget_schema( sanitize_text_field( $args['name'] ) );
			},
			self::can_read(),
			$ro
		);

		$element = array(
			'type'        => 'object',
			'description' => 'Elementor element: {elType, widgetType?, settings, elements[], style?, style_mobile?}. Ids are generated when missing. Atomic elements are styled with "style" and "style_mobile": named values such as {"padding": "40px", "color": "#111111"} from the same list as buildwire/elementor-update-element. New "styles" objects are not accepted; styles already on the page are kept when sent back unchanged.',
		);

		self::add(
			'elementor-set-layout',
			__( 'Elementor: replace the whole layout', 'buildwire' ),
			'Replace every element on an Elementor page with a new tree you supply. The layout is validated against registered widgets and, for atomic elements, Elementor\'s own prop parser. Prefer build-page or add-sections unless you need exact control.',
			self::obj(
				array(
					'post_id'  => $p['post_id'],
					'elements' => array(
						'type'  => 'array',
						'items' => $element,
					),
				),
				array( 'post_id', 'elements' )
			),
			static function ( $args ) {
				$post_id  = (int) $args['post_id'];
				$elements = BuildWire_Elementor::from_client( (array) $args['elements'], BuildWire_Elementor::get_elements( $post_id ) );
				if ( is_wp_error( $elements ) ) {
					return $elements;
				}
				return BuildWire_Site::write_elementor( 'buildwire/elementor-set-layout', $post_id, $elements, sprintf( 'Replaced the Elementor layout of page %d', $post_id ) );
			},
			self::can_edit_elementor(),
			array( 'destructive' => true )
		);

		self::add(
			'elementor-update-element',
			__( 'Elementor: update an element', 'buildwire' ),
			'Merge settings into one element by id (null removes a key). For atomic elements, "style" and "style_mobile" take named values such as {"padding": "40px", "color": "#111111"} and replace the element\'s local style.',
			self::obj(
				array(
					'post_id'    => $p['post_id'],
					'element_id' => array( 'type' => 'string' ),
					'settings'     => array( 'type' => 'object' ),
					'style'        => BuildWire_Style::schema(),
					'style_mobile' => BuildWire_Style::schema(),
				),
				array( 'post_id', 'element_id' )
			),
			array( __CLASS__, 'elementor_update' ),
			self::can_edit_elementor(),
			array( 'idempotent' => true )
		);

		self::add(
			'elementor-insert-element',
			__( 'Elementor: insert elements', 'buildwire' ),
			'Insert one or more elements inside a parent element (or at the top level when parent_id is empty) at a position. -1 appends.',
			self::obj(
				array(
					'post_id'   => $p['post_id'],
					'parent_id' => array( 'type' => 'string' ),
					'position'  => array( 'type' => 'integer' ),
					'elements'  => array(
						'type'     => 'array',
						'minItems' => 1,
						'items'    => $element,
					),
				),
				array( 'post_id', 'elements' )
			),
			array( __CLASS__, 'elementor_insert' ),
			self::can_edit_elementor(),
			$write
		);

		self::add(
			'elementor-remove-element',
			__( 'Elementor: remove an element', 'buildwire' ),
			'Remove one element and everything inside it.',
			self::obj(
				array(
					'post_id'    => $p['post_id'],
					'element_id' => array( 'type' => 'string' ),
				),
				array( 'post_id', 'element_id' )
			),
			array( __CLASS__, 'elementor_remove' ),
			self::can_edit_elementor(),
			array( 'destructive' => true )
		);

		self::add(
			'elementor-move-element',
			__( 'Elementor: move an element', 'buildwire' ),
			'Move an element to a new parent (or the top level when parent_id is empty) and position.',
			self::obj(
				array(
					'post_id'    => $p['post_id'],
					'element_id' => array( 'type' => 'string' ),
					'parent_id'  => array( 'type' => 'string' ),
					'position'   => array( 'type' => 'integer' ),
				),
				array( 'post_id', 'element_id' )
			),
			array( __CLASS__, 'elementor_move' ),
			self::can_edit_elementor(),
			$write
		);

		self::add(
			'blocks-list-types',
			__( 'Blocks: list block types', 'buildwire' ),
			'Registered block types. With a search term, attribute names are included.',
			self::obj( array( 'search' => array( 'type' => 'string' ) ) ),
			static function ( $args ) {
				return array( 'blocks' => BuildWire_Blocks::list_types( isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '' ) );
			},
			self::can_read(),
			$ro
		);

		self::add(
			'blocks-set-content',
			__( 'Blocks: replace page content', 'buildwire' ),
			'Replace the whole block content of a page with serialized block markup. Raw HTML, shortcode and script content is rejected.',
			self::obj(
				array(
					'post_id' => $p['post_id'],
					'markup'  => $p['markup'],
				),
				array( 'post_id', 'markup' )
			),
			array( __CLASS__, 'blocks_set' ),
			self::can_edit(),
			array( 'destructive' => true )
		);

		self::add(
			'blocks-update-text',
			__( 'Blocks: change text in a block', 'buildwire' ),
			'Find and replace text inside one block\'s own markup, leaving its structure intact. The safest way to edit headings, paragraphs and buttons.',
			self::obj(
				array(
					'post_id' => $p['post_id'],
					'path'    => $p['path'],
					'find'    => array( 'type' => 'string' ),
					'replace' => array( 'type' => 'string' ),
				),
				array( 'post_id', 'path', 'find', 'replace' )
			),
			array( __CLASS__, 'blocks_text' ),
			self::can_edit(),
			array( 'idempotent' => true )
		);

		self::add(
			'blocks-replace-block',
			__( 'Blocks: replace one block', 'buildwire' ),
			'Replace the block at a path with new block markup (one or more blocks).',
			self::obj(
				array(
					'post_id' => $p['post_id'],
					'path'    => $p['path'],
					'markup'  => $p['markup'],
				),
				array( 'post_id', 'path', 'markup' )
			),
			array( __CLASS__, 'blocks_replace' ),
			self::can_edit(),
			$write
		);

		self::add(
			'blocks-insert-block',
			__( 'Blocks: insert blocks', 'buildwire' ),
			'Insert block markup inside a parent block path (empty for the top level) at a position. -1 appends.',
			self::obj(
				array(
					'post_id'     => $p['post_id'],
					'parent_path' => array( 'type' => 'string' ),
					'position'    => array( 'type' => 'integer' ),
					'markup'      => $p['markup'],
				),
				array( 'post_id', 'markup' )
			),
			array( __CLASS__, 'blocks_insert' ),
			self::can_edit(),
			$write
		);

		self::add(
			'blocks-remove-block',
			__( 'Blocks: remove a block', 'buildwire' ),
			'Remove the block at a path, including its inner blocks.',
			self::obj(
				array(
					'post_id' => $p['post_id'],
					'path'    => $p['path'],
				),
				array( 'post_id', 'path' )
			),
			array( __CLASS__, 'blocks_remove' ),
			self::can_edit(),
			array( 'destructive' => true )
		);

		self::add(
			'inspect-page',
			__( 'Inspect the rendered page', 'buildwire' ),
			'Render a page on the server and report what visitors get: headings, links (with broken anchors), images (missing alt), fonts used and whether they load, the template, layout defaults that apply, and warnings. Call this after every build or edit round, before telling the user it is done.',
			self::obj( array( 'post_id' => $p['post_id'] ), array( 'post_id' ) ),
			static function ( $args ) {
				return BuildWire_Inspect::run( (int) $args['post_id'] );
			},
			self::can_read_post(),
			$ro
		);

		self::add(
			'share-preview',
			__( 'Share a preview link', 'buildwire' ),
			'Create a time-limited link that shows a draft to anyone, without logging in, so your own browser tool can screenshot and measure it, or the user can send it to a client. Not indexed by search engines. Pass revoke true to switch it off.',
			self::obj(
				array(
					'post_id' => $p['post_id'],
					'hours'   => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 168,
					),
					'revoke'  => array( 'type' => 'boolean' ),
				),
				array( 'post_id' )
			),
			static function ( $args ) {
				$post_id = (int) $args['post_id'];
				if ( ! empty( $args['revoke'] ) ) {
					BuildWire_Preview::revoke( $post_id );
					return array(
						'post_id' => $post_id,
						'revoked' => true,
					);
				}
				return array_merge( array( 'post_id' => $post_id ), BuildWire_Preview::create( $post_id, isset( $args['hours'] ) ? (int) $args['hours'] : 48 ) );
			},
			self::can_edit(),
			array( 'idempotent' => true )
		);

		self::add(
			'add-font',
			__( 'Add a font', 'buildwire' ),
			'Download a Google Fonts family once and serve it from this site (visitors never connect to Google). Registers it in Elementor\'s font list and the block editor. Adding a font changes no page until a page uses it. Use this whenever a design needs a font that buildwire/design-tokens does not list.',
			self::obj(
				array(
					'family'  => array( 'type' => 'string' ),
					'weights' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
					'italic'  => array( 'type' => 'boolean' ),
				),
				array( 'family' )
			),
			static function ( $args ) {
				return BuildWire_Fonts::add( (string) $args['family'], isset( $args['weights'] ) ? (array) $args['weights'] : array( 400, 700 ), ! empty( $args['italic'] ) );
			},
			static function () {
				if ( ! BuildWire_Auth::profile_allows( 'draft' ) ) {
					return BuildWire_Util::error( 'forbidden', __( 'This key is read only.', 'buildwire' ), array( 'status' => 403 ) );
				}
				return current_user_can( 'upload_files' ) && current_user_can( 'edit_theme_options' ) ? true : BuildWire_Util::error( 'forbidden', __( 'The connected user cannot add site fonts.', 'buildwire' ), array( 'status' => 403 ) );
			},
			array( 'idempotent' => true )
		);

		self::add(
			'search-images',
			__( 'Search openly licensed images', 'buildwire' ),
			'Search Openverse, the WordPress.org image library of openly licensed photos. Returns image URL, creator, licence and source page. Import a result with buildwire/upload-media and its openverse_id; the licence is recorded on the attachment.',
			self::obj(
				array(
					'query'       => array( 'type' => 'string' ),
					'commercial'  => array(
						'type'        => 'boolean',
						'description' => 'Only licences that allow commercial use and modification. Default true.',
					),
					'orientation' => array(
						'type' => 'string',
						'enum' => array( 'wide', 'tall', 'square' ),
					),
					'per_page'    => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 20,
					),
				),
				array( 'query' )
			),
			array( 'BuildWire_Stock', 'search' ),
			self::can_read(),
			$ro
		);

		self::add(
			'elementor-batch-update',
			__( 'Elementor: update many elements', 'buildwire' ),
			'Apply settings and style changes to up to 100 elements in one save and one change id. Returns only the ids changed and any warnings, not the elements. Use this for fine-tuning passes instead of many single updates.',
			self::obj(
				array(
					'post_id' => $p['post_id'],
					'changes' => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 100,
						'items'    => array(
							'type'       => 'object',
							'required'   => array( 'element_id' ),
							'properties' => array(
								'element_id' => array( 'type' => 'string' ),
								'settings'     => array( 'type' => 'object' ),
								'style'        => BuildWire_Style::schema(),
								'style_mobile' => BuildWire_Style::schema(),
							),
						),
					),
				),
				array( 'post_id', 'changes' )
			),
			array( __CLASS__, 'elementor_batch' ),
			self::can_edit_elementor(),
			array( 'idempotent' => true )
		);

		self::add(
			'blocks-batch-text',
			__( 'Blocks: change text in many blocks', 'buildwire' ),
			'Apply up to 100 find-and-replace text edits, each in one block path, in one save and one change id.',
			self::obj(
				array(
					'post_id' => $p['post_id'],
					'edits'   => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 100,
						'items'    => array(
							'type'       => 'object',
							'required'   => array( 'path', 'find', 'replace' ),
							'properties' => array(
								'path'    => array( 'type' => 'string' ),
								'find'    => array( 'type' => 'string' ),
								'replace' => array( 'type' => 'string' ),
							),
						),
					),
				),
				array( 'post_id', 'edits' )
			),
			array( __CLASS__, 'blocks_batch' ),
			self::can_edit(),
			array( 'idempotent' => true )
		);

		/**
		 * Fires after BuildWire registers its abilities, so add-ons can register more.
		 */
		do_action( 'buildwire_register_abilities' );
	}

	/**
	 * The guide.
	 *
	 * @return array
	 */
	public static function guide() {
		$overview = BuildWire_Site::overview();
		$toolsets = array();
		foreach ( BuildWire_Toolsets::all() as $slug => $set ) {
			if ( in_array( 'buildwire/toolset-' . $slug, BuildWire_Toolsets::names(), true ) ) {
				$toolsets[ 'buildwire-toolset-' . $slug ] = $set[1];
			}
		}
		return array(
			'tool_mode'     => BuildWire_Server::mode(),
			'toolsets'      => 'compact' === BuildWire_Server::mode() ? array(
				'how'  => 'Each toolset is one tool. Call it with action "discover" to list its tools, "info" with a tool name for its input schema, then "execute" with ability and args. Tool names below in the workflow are reached this way.',
				'list' => $toolsets,
			) : null,
			'workflow'      => array(
				'1. Call buildwire/site-overview and buildwire/design-tokens. Read layout_defaults: widget gaps, container padding, content width and theme template behaviour all change spacing.',
				'2. If the user asked for a builder that is not active, stop and ask them to install it. Do not switch builders silently.',
				'3. Need a font the site lacks? Add it with buildwire/add-font. Need photos? Use the media library, or find openly licensed ones with buildwire/search-images.',
				'4. Blog post or article: buildwire/write-post, which writes plain blocks in the normal editor with SEO fields. Designed landing page: buildwire/build-page. Both always create drafts. Use section style values for exact spacing and type.',
				'5. Read every warnings list in write results and fix them; a warning means a setting will not work as intended.',
				'6. Check your work: buildwire/inspect-page, then buildwire/share-preview and open the link in your browser tool at desktop and mobile widths.',
				'7. Fine-tune with buildwire/elementor-batch-update or buildwire/blocks-batch-text, one call per pass.',
				'8. Every write returns a change_id. If a change is wrong, call buildwire/undo with it.',
				'9. Only after the user approves, call buildwire/publish-page.',
				'To redesign a live page, call buildwire/duplicate-page first and work on the draft copy.',
			),
			'section_types' => BuildWire_Composer::section_types(),
			'rules'         => array(
				'Use only facts the user gave you. Do not invent prices, phone numbers, reviews or statistics.',
				'Use images from buildwire/list-media, or import Openverse images with buildwire/upload-media and give them alt text. Never copy images, text or styles from other websites.',
				'Raw HTML, shortcode and code widgets or blocks are blocked. Build with native widgets and blocks.',
				'Keep one h1 per page: the hero heading.',
			),
			'this_site'     => array(
				'default_builder'     => $overview['default_builder'],
				'default_block_style' => $overview['default_block_style'],
				'elementor'           => isset( $overview['builders']['elementor'] ) ? $overview['builders']['elementor'] : 'not active',
				'your_profile'        => $overview['connection']['profile'],
			),
			'example'       => array(
				'title'    => 'Home',
				'sections' => array(
					array(
						'type'    => 'hero',
						'heading' => 'Fresh bread, baked at 5 am',
						'text'    => 'Family bakery in Pune since 1998.',
						'buttons' => array(
							array(
								'text' => 'Order now',
								'url'  => '/order/',
							),
						),
					),
					array(
						'type'  => 'features',
						'items' => array(
							array(
								'icon'  => '🥖',
								'title' => 'Sourdough',
								'text'  => 'Slow fermented for 24 hours.',
							),
						),
					),
					array(
						'type'    => 'cta',
						'heading' => 'Visit us today',
						'buttons' => array(
							array(
								'text' => 'Get directions',
								'url'  => '/contact/',
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Undo permission: may edit the post the change belongs to.
	 *
	 * @param array $args Input.
	 * @return bool|WP_Error
	 */
	public static function can_undo( $args ) {
		$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
		if ( ! empty( $args['change_id'] ) ) {
			$change = BuildWire_History::get( (int) $args['change_id'] );
			if ( ! $change ) {
				return BuildWire_Util::error( 'undo_not_found', __( 'That change id was not found.', 'buildwire' ) );
			}
			$post_id = (int) $change['post_id'];
		}
		if ( ! $post_id ) {
			return BuildWire_Util::error( 'undo_target', __( 'Pass change_id or post_id.', 'buildwire' ) );
		}
		if ( ! get_post( $post_id ) ) {
			return BuildWire_Auth::can_create();
		}
		return BuildWire_Auth::can_edit( $post_id, true );
	}

	/**
	 * Undo.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function undo( $args ) {
		$change_id = isset( $args['change_id'] ) ? (int) $args['change_id'] : 0;
		if ( ! $change_id && ! empty( $args['post_id'] ) ) {
			$change_id = BuildWire_History::last_for_post( (int) $args['post_id'] );
			if ( ! $change_id ) {
				return BuildWire_Util::error( 'undo_none', __( 'No BuildWire changes to undo on that page.', 'buildwire' ) );
			}
		}
		return BuildWire_History::undo( $change_id );
	}

	/**
	 * Duplicate a page as a draft.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function duplicate( $args ) {
		$source = get_post( (int) $args['post_id'] );
		if ( ! $source ) {
			return BuildWire_Util::error( 'not_found', __( 'No post with that id.', 'buildwire' ) );
		}
		$title = isset( $args['title'] ) && '' !== $args['title'] ? sanitize_text_field( $args['title'] ) : sprintf( /* translators: %s: page title. */ __( '%s (draft copy)', 'buildwire' ), $source->post_title );
		return BuildWire_Site::change(
			'buildwire/duplicate-page',
			0,
			sprintf( 'Duplicated page %1$d as "%2$s"', $source->ID, $title ),
			static function () use ( $source, $title ) {
				$id = wp_insert_post(
					wp_slash(
						array(
							'post_type'    => $source->post_type,
							'post_title'   => $title,
							'post_content' => $source->post_content,
							'post_excerpt' => $source->post_excerpt,
							'post_parent'  => $source->post_parent,
							'menu_order'   => $source->menu_order,
							'post_status'  => 'draft',
						)
					),
					true
				);
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				foreach ( BuildWire_History::meta_keys() as $key ) {
					if ( metadata_exists( 'post', $source->ID, $key ) ) {
						update_post_meta( $id, $key, wp_slash( get_post_meta( $source->ID, $key, true ) ) );
					}
				}
				BuildWire_Elementor::flush_post( $id );
				return array(
					'post_id'   => (int) $id,
					'source_id' => (int) $source->ID,
				);
			}
		);
	}

	/**
	 * Apply one element change in a tree.
	 *
	 * @param array  $tree     Tree.
	 * @param string $id       Element id.
	 * @param array  $settings Settings to merge.
	 * @param mixed  $style    Style fields, or null.
	 * @param array  $mobile   Mobile style fields.
	 * @param mixed  $err      Error, by reference.
	 * @return array|null New tree, or null when the element is missing.
	 */
	public static function apply_element_change( array $tree, $id, array $settings, $style, array $mobile, &$err ) {
		$bad = BuildWire_Util::css_like( $settings );
		if ( '' !== $bad ) {
			$err = BuildWire_Util::error( 'css_like_setting', sprintf( 'Setting "%s" looks like CSS or script. Settings take plain values such as 40, "#111111" or "center".', $bad ) );
			return $tree;
		}
		$css = null;
		if ( null !== $style ) {
			$css    = BuildWire_Style::declarations( (array) $style );
			$mobile = BuildWire_Style::declarations( $mobile );
			foreach ( array( $css, $mobile ) as $built ) {
				if ( is_wp_error( $built ) ) {
					$err = $built;
					return $tree;
				}
			}
		}
		$done = false;
		$tree = BuildWire_Elementor::map(
			$tree,
			$id,
			static function ( $el ) use ( $settings, $css, $mobile, &$err ) {
				$current        = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
				$el['settings'] = BuildWire_Util::deep_merge( $current, $settings );
				if ( null !== $css ) {
					$atomic = 0 === strpos( (string) $el['elType'], 'e-' ) || ( 'widget' === $el['elType'] && 0 === strpos( (string) ( isset( $el['widgetType'] ) ? $el['widgetType'] : '' ), 'e-' ) );
					if ( ! $atomic ) {
						$err = BuildWire_Util::error( 'css_atomic_only', __( 'style applies to atomic elements only. For classic widgets, set style controls in settings.', 'buildwire' ) );
						return $el;
					}
					if ( ! BuildWire_Emitter_Atomic::available() ) {
						$err = BuildWire_Util::error( 'no_converter', __( 'This Elementor version has no CSS converter. Write atomic styles directly.', 'buildwire' ) );
						return $el;
					}
					$keep = array();
					foreach ( isset( $el['settings']['classes']['value'] ) ? (array) $el['settings']['classes']['value'] : array() as $class ) {
						if ( ! isset( $el['styles'][ $class ] ) ) {
							$keep[] = $class;
						}
					}
					$el['styles']              = array();
					$el['settings']['classes'] = array(
						'$$type' => 'classes',
						'value'  => $keep,
					);
					BuildWire_Emitter_Atomic::style( $el, $css, $mobile );
				}
				return $el;
			},
			$done
		);
		return $done ? $tree : null;
	}

	/**
	 * Batch update Elementor elements.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function elementor_batch( $args ) {
		$post_id = (int) $args['post_id'];
		$tree    = BuildWire_Elementor::get_elements( $post_id );
		$changed = array();
		$missing = array();
		foreach ( (array) $args['changes'] as $change ) {
			$id  = isset( $change['element_id'] ) ? (string) $change['element_id'] : '';
			$err = null;
			$new = self::apply_element_change( $tree, $id, isset( $change['settings'] ) && is_array( $change['settings'] ) ? $change['settings'] : array(), isset( $change['style'] ) && is_array( $change['style'] ) ? $change['style'] : null, isset( $change['style_mobile'] ) && is_array( $change['style_mobile'] ) ? $change['style_mobile'] : array(), $err );
			if ( $err ) {
				return BuildWire_Util::error( 'batch_failed', sprintf( 'Element %1$s: %2$s Nothing was saved.', $id, $err->get_error_message() ) );
			}
			if ( null === $new ) {
				$missing[] = $id;
				continue;
			}
			$tree      = $new;
			$changed[] = $id;
		}
		if ( $missing ) {
			return BuildWire_Util::error( 'element_not_found', sprintf( 'No elements with id %s. Nothing was saved.', implode( ', ', $missing ) ) );
		}
		return BuildWire_Site::write_elementor( 'buildwire/elementor-batch-update', $post_id, $tree, sprintf( 'Updated %1$d elements on page %2$d', count( $changed ), $post_id ), array( 'changed' => $changed ) );
	}

	/**
	 * Batch text edits on blocks.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function blocks_batch( $args ) {
		$post_id = (int) $args['post_id'];
		$blocks  = self::current_blocks( $post_id );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		$done = 0;
		foreach ( (array) $args['edits'] as $i => $edit ) {
			$find = isset( $edit['find'] ) ? (string) $edit['find'] : '';
			if ( '' === $find ) {
				return BuildWire_Util::error( 'empty_find', sprintf( 'Edit %d has an empty find. Nothing was saved.', $i ) );
			}
			$replace = wp_kses( (string) $edit['replace'], BuildWire_Util::inline_html() );
			$bad     = self::text_edit_error( $find, $replace );
			if ( $bad ) {
				return BuildWire_Util::error( 'batch_failed', sprintf( 'Edit %1$d: %2$s Nothing was saved.', $i, $bad->get_error_message() ) );
			}
			$count  = 0;
			$before = $blocks;
			$blocks = BuildWire_Blocks::replace_text( $blocks, (string) $edit['path'], $find, $replace, $count );
			if ( is_wp_error( $blocks ) ) {
				return $blocks;
			}
			if ( 0 === $count ) {
				return BuildWire_Util::error( 'text_not_found', sprintf( 'Edit %1$d: "%2$s" not found in block %3$s. Nothing was saved.', $i, $find, $edit['path'] ) );
			}
			$problems = self::new_problems( $before, $blocks, (string) $edit['path'] );
			if ( $problems ) {
				return BuildWire_Util::error( 'batch_failed', sprintf( 'Edit %1$d: %2$s Nothing was saved.', $i, implode( ' ', $problems ) ) );
			}
			$done += $count;
		}
		$result = BuildWire_Site::write_blocks( 'buildwire/blocks-batch-text', $post_id, $blocks, sprintf( 'Changed text in %1$d places on page %2$d', $done, $post_id ) );
		if ( is_array( $result ) ) {
			unset( $result['blocks'] );
			$result['replacements'] = $done;
		}
		return $result;
	}

	/**
	 * Update one Elementor element.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function elementor_update( $args ) {
		$post_id  = (int) $args['post_id'];
		$id       = (string) $args['element_id'];
		$settings = isset( $args['settings'] ) && is_array( $args['settings'] ) ? $args['settings'] : array();
		$style    = isset( $args['style'] ) && is_array( $args['style'] ) ? $args['style'] : null;
		if ( ! $settings && null === $style ) {
			return BuildWire_Util::error( 'nothing_to_change', __( 'Pass settings, style or both.', 'buildwire' ) );
		}
		$err  = null;
		$tree = self::apply_element_change( BuildWire_Elementor::get_elements( $post_id ), $id, $settings, $style, isset( $args['style_mobile'] ) && is_array( $args['style_mobile'] ) ? $args['style_mobile'] : array(), $err );
		if ( $err ) {
			return $err;
		}
		if ( null === $tree ) {
			return BuildWire_Util::error( 'element_not_found', __( 'No element with that id. Read ids with buildwire/get-page.', 'buildwire' ) );
		}
		return BuildWire_Site::write_elementor( 'buildwire/elementor-update-element', $post_id, $tree, sprintf( 'Updated element %1$s on page %2$d', $id, $post_id ), array( 'changed' => array( $id ) ) );
	}

	/**
	 * Insert Elementor elements.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function elementor_insert( $args ) {
		$post_id = (int) $args['post_id'];
		$parent  = isset( $args['parent_id'] ) ? (string) $args['parent_id'] : '';
		$done    = false;
		$current = BuildWire_Elementor::get_elements( $post_id );
		$new     = BuildWire_Elementor::from_client( (array) $args['elements'], $current );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$tree = BuildWire_Elementor::insert( $current, $parent, isset( $args['position'] ) ? (int) $args['position'] : -1, $new, $done );
		if ( ! $done ) {
			return BuildWire_Util::error( 'element_not_found', __( 'No parent element with that id.', 'buildwire' ) );
		}
		return BuildWire_Site::write_elementor( 'buildwire/elementor-insert-element', $post_id, $tree, sprintf( 'Inserted %1$d element(s) on page %2$d', count( (array) $args['elements'] ), $post_id ) );
	}

	/**
	 * Remove an Elementor element.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function elementor_remove( $args ) {
		$post_id = (int) $args['post_id'];
		$done    = false;
		$tree    = BuildWire_Elementor::map(
			BuildWire_Elementor::get_elements( $post_id ),
			(string) $args['element_id'],
			static function () {
				return null;
			},
			$done
		);
		if ( ! $done ) {
			return BuildWire_Util::error( 'element_not_found', __( 'No element with that id.', 'buildwire' ) );
		}
		return BuildWire_Site::write_elementor( 'buildwire/elementor-remove-element', $post_id, $tree, sprintf( 'Removed element %1$s from page %2$d', $args['element_id'], $post_id ) );
	}

	/**
	 * Move an Elementor element.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function elementor_move( $args ) {
		$post_id = (int) $args['post_id'];
		$id      = (string) $args['element_id'];
		$parent  = isset( $args['parent_id'] ) ? (string) $args['parent_id'] : '';
		$tree    = BuildWire_Elementor::get_elements( $post_id );
		$moving  = BuildWire_Elementor::find( $tree, $id );
		if ( ! $moving ) {
			return BuildWire_Util::error( 'element_not_found', __( 'No element with that id.', 'buildwire' ) );
		}
		if ( '' !== $parent && ( $parent === $id || BuildWire_Elementor::find( isset( $moving['elements'] ) ? $moving['elements'] : array(), $parent ) ) ) {
			return BuildWire_Util::error( 'bad_move', __( 'An element cannot be moved inside itself.', 'buildwire' ) );
		}
		$removed = false;
		$tree    = BuildWire_Elementor::map(
			$tree,
			$id,
			static function () {
				return null;
			},
			$removed
		);
		$done    = false;
		$tree    = BuildWire_Elementor::insert( $tree, $parent, isset( $args['position'] ) ? (int) $args['position'] : -1, array( $moving ), $done );
		if ( ! $done ) {
			return BuildWire_Util::error( 'element_not_found', __( 'No parent element with that id.', 'buildwire' ) );
		}
		return BuildWire_Site::write_elementor( 'buildwire/elementor-move-element', $post_id, $tree, sprintf( 'Moved element %1$s on page %2$d', $id, $post_id ) );
	}

	/**
	 * Replace page block content.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function blocks_set( $args ) {
		$post_id = (int) $args['post_id'];
		if ( BuildWire_Elementor::is_built_with( $post_id ) ) {
			return BuildWire_Util::error( 'is_elementor', __( 'This page is built with Elementor. Use the elementor-* tools.', 'buildwire' ) );
		}
		$blocks = BuildWire_Blocks::validate_markup( (string) $args['markup'] );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		return BuildWire_Site::write_blocks( 'buildwire/blocks-set-content', $post_id, $blocks, sprintf( 'Replaced the block content of page %d', $post_id ) );
	}

	/**
	 * Current blocks for a block page, or an error for Elementor pages.
	 *
	 * @param int $post_id Post id.
	 * @return array|WP_Error
	 */
	private static function current_blocks( $post_id ) {
		if ( BuildWire_Elementor::is_built_with( $post_id ) ) {
			return BuildWire_Util::error( 'is_elementor', __( 'This page is built with Elementor. Use the elementor-* tools.', 'buildwire' ) );
		}
		return BuildWire_Blocks::parse( get_post_field( 'post_content', $post_id ) );
	}

	/**
	 * Replace text in a block.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function blocks_text( $args ) {
		$post_id = (int) $args['post_id'];
		$blocks  = self::current_blocks( $post_id );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		$find = (string) $args['find'];
		if ( '' === $find ) {
			return BuildWire_Util::error( 'empty_find', __( 'find must not be empty.', 'buildwire' ) );
		}
		$replace = wp_kses( (string) $args['replace'], BuildWire_Util::inline_html() );
		$bad     = self::text_edit_error( $find, $replace );
		if ( $bad ) {
			return $bad;
		}
		$count  = 0;
		$before = $blocks;
		$blocks = BuildWire_Blocks::replace_text( $blocks, (string) $args['path'], $find, $replace, $count );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		if ( 0 === $count ) {
			return BuildWire_Util::error( 'text_not_found', __( 'That text was not found in the block. Read the block with get-page detail "full" or "markup".', 'buildwire' ) );
		}
		$problems = self::new_problems( $before, $blocks, (string) $args['path'] );
		if ( $problems ) {
			return BuildWire_Util::error( 'invalid_blocks', __( 'The edited block has problems. Nothing was saved.', 'buildwire' ), array( 'problems' => $problems ) );
		}
		return BuildWire_Site::write_blocks( 'buildwire/blocks-update-text', $post_id, $blocks, sprintf( 'Changed text in block %1$s on page %2$d', $args['path'], $post_id ) );
	}

	/**
	 * Problems a text edit added to a block. A text edit changes visible text only, so the
	 * section styles build-page wrote earlier are already on the block and are not counted
	 * again; any problem the edit adds is.
	 *
	 * @param array  $before Blocks before the edit.
	 * @param array  $after  Blocks after the edit.
	 * @param string $path   Edited block path.
	 * @return string[]
	 */
	private static function new_problems( array $before, array $after, $path ) {
		$old = array_count_values( BuildWire_Blocks::problems_at( $before, $path ) );
		$out = array();
		foreach ( array_count_values( BuildWire_Blocks::problems_at( $after, $path ) ) as $problem => $times ) {
			if ( $times > ( isset( $old[ $problem ] ) ? $old[ $problem ] : 0 ) ) {
				$out[] = $problem;
			}
		}
		return $out;
	}

	/**
	 * Text edits change visible text only: find may not contain markup, and the replacement
	 * may not contain quotes outside its inline tags, so neither can reach an attribute.
	 *
	 * @param string $find    Text to find.
	 * @param string $replace Cleaned replacement.
	 * @return WP_Error|null
	 */
	private static function text_edit_error( $find, $replace ) {
		if ( preg_match( '/[<>"]/', $find ) ) {
			return BuildWire_Util::error( 'text_only', __( 'find must be plain visible text, without <, > or ". To change markup, use buildwire/blocks-replace-block.', 'buildwire' ) );
		}
		if ( false !== strpos( wp_strip_all_tags( $replace ), '"' ) || preg_match( '/[<>]/', wp_strip_all_tags( $replace ) ) ) {
			return BuildWire_Util::error( 'text_only', __( 'replace may contain inline tags such as <strong>, but no other quotes or angle brackets. Use typographic quotes (“ ”) in text.', 'buildwire' ) );
		}
		return null;
	}

	/**
	 * Replace one block.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function blocks_replace( $args ) {
		$post_id = (int) $args['post_id'];
		$blocks  = self::current_blocks( $post_id );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		$new = BuildWire_Blocks::validate_markup( (string) $args['markup'] );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$blocks = BuildWire_Blocks::replace_at( $blocks, (string) $args['path'], $new );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		return BuildWire_Site::write_blocks( 'buildwire/blocks-replace-block', $post_id, $blocks, sprintf( 'Replaced block %1$s on page %2$d', $args['path'], $post_id ) );
	}

	/**
	 * Insert blocks.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function blocks_insert( $args ) {
		$post_id = (int) $args['post_id'];
		$blocks  = self::current_blocks( $post_id );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		$new = BuildWire_Blocks::validate_markup( (string) $args['markup'] );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$blocks = BuildWire_Blocks::insert_at( $blocks, isset( $args['parent_path'] ) ? (string) $args['parent_path'] : '', isset( $args['position'] ) ? (int) $args['position'] : -1, $new );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		return BuildWire_Site::write_blocks( 'buildwire/blocks-insert-block', $post_id, $blocks, sprintf( 'Inserted blocks on page %d', $post_id ) );
	}

	/**
	 * Remove a block.
	 *
	 * @param array $args Input.
	 * @return array|WP_Error
	 */
	public static function blocks_remove( $args ) {
		$post_id = (int) $args['post_id'];
		$blocks  = self::current_blocks( $post_id );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		$blocks = BuildWire_Blocks::remove_at( $blocks, (string) $args['path'] );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}
		return BuildWire_Site::write_blocks( 'buildwire/blocks-remove-block', $post_id, $blocks, sprintf( 'Removed block %1$s from page %2$d', $args['path'], $post_id ) );
	}
}
