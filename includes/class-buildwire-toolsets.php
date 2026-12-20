<?php
/**
 * Toolsets: compact mode gives an AI client one tool per group instead of every ability. Each
 * toolset tool answers three actions: discover (list the group), info (one ability's schema)
 * and execute (run one ability through the gate). The client reaches every ability while its
 * tool list, and the context it costs, stays small.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Toolset definitions and the toolset tools.
 */
final class BuildWire_Toolsets {

	/**
	 * Toolset ability names registered.
	 *
	 * @var string[]
	 */
	private static $names = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'buildwire_register_abilities', array( __CLASS__, 'register' ), 99 );
	}

	/**
	 * Toolset labels and what each is for.
	 *
	 * @return array slug => array( label, description )
	 */
	public static function all() {
		$sets = array(
			'site'          => array( __( 'Site', 'buildwire' ), 'Start here: site overview, design tokens, page list, change log and how BuildWire works.' ),
			'pages'         => array( __( 'Pages', 'buildwire' ), 'Build, edit, duplicate, preview, publish and undo pages and posts.' ),
			'blocks'        => array( __( 'Blocks', 'buildwire' ), 'Edit block editor content by block path: insert, replace, remove and change text.' ),
			'elementor'     => array( __( 'Elementor', 'buildwire' ), 'Edit Elementor pages by element id: widgets, containers, layout and batch updates. Also lists Elementor\'s own abilities when it has them.' ),
			'media'         => array( __( 'Media', 'buildwire' ), 'Media library, uploads and openly licensed stock images.' ),
			'design'        => array( __( 'Design', 'buildwire' ), 'Inspect pages for layout, spacing, contrast and content problems, and fix them.' ),
			'fonts'         => array( __( 'Fonts', 'buildwire' ), 'Self-hosted fonts.' ),
			'content'       => array( __( 'Content', 'buildwire' ), 'Posts, custom post types, revisions and meta.' ),
			'taxonomies'    => array( __( 'Taxonomies', 'buildwire' ), 'Categories, tags and custom taxonomies.' ),
			'comments'      => array( __( 'Comments', 'buildwire' ), 'Read, reply to and moderate comments.' ),
			'menus'         => array( __( 'Menus', 'buildwire' ), 'Navigation menus and menu locations.' ),
			'widgets'       => array( __( 'Widgets', 'buildwire' ), 'Widget areas and widgets.' ),
			'search'        => array( __( 'Search', 'buildwire' ), 'Search content and manage internal links.' ),
			'users'         => array( __( 'Users', 'buildwire' ), 'Users, roles and capabilities. Site admin only.' ),
			'settings'      => array( __( 'Settings', 'buildwire' ), 'WordPress settings and options. Site admin only.' ),
			'admin-screens' => array( __( 'Admin screens', 'buildwire' ), 'Where things live in wp-admin.' ),
			'plugins'       => array( __( 'Plugins', 'buildwire' ), 'Install from WordPress.org, activate, update and remove plugins. Site admin only.' ),
			'themes'        => array( __( 'Themes', 'buildwire' ), 'Install, activate and update themes. Site admin only.' ),
			'updates'       => array( __( 'Updates', 'buildwire' ), 'Core updates and checksum checks. Site admin only.' ),
			'cron'          => array( __( 'Cron', 'buildwire' ), 'Scheduled tasks. Site admin only.' ),
			'cache'         => array( __( 'Cache', 'buildwire' ), 'Object cache, transients and rewrite rules. Site admin only.' ),
			'health'        => array( __( 'Health', 'buildwire' ), 'Site Health, errors and the debug log. Site admin only.' ),
			'database'      => array( __( 'Database', 'buildwire' ), 'Database size, cleanup and safe search-replace. Site admin only.' ),
			'files'         => array( __( 'Files', 'buildwire' ), 'Files inside allowed folders, and backups. Site admin only.' ),
		);
		/**
		 * Filter the BuildWire toolsets.
		 *
		 * @param array $sets slug => array( label, description ).
		 */
		return (array) apply_filters( 'buildwire_toolsets', $sets );
	}

	/**
	 * Toolset tool names.
	 *
	 * @return string[]
	 */
	public static function names() {
		return self::$names;
	}

	/**
	 * Ability names in one toolset.
	 *
	 * @param string $set     Toolset slug.
	 * @param bool   $enabled Only switched-on abilities.
	 * @return string[]
	 */
	public static function members( $set, $enabled = true ) {
		$out = array();
		foreach ( BuildWire_Gate::all_meta() as $name => $meta ) {
			if ( $meta['toolset'] === $set && ( ! $enabled || BuildWire_Gate::enabled( $name ) ) && ! in_array( $name, self::$names, true ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Elementor's own abilities, when it registers any.
	 *
	 * @return string[]
	 */
	public static function elementor_native() {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return array();
		}
		$out = array();
		foreach ( wp_get_abilities() as $ability ) {
			$name = $ability->get_name();
			if ( 0 === strpos( $name, 'elementor/' ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Register one toolset tool per toolset that has abilities. Runs after every BuildWire
	 * ability is registered, so membership is known.
	 */
	public static function register() {
		$sets = self::all();
		foreach ( $sets as $slug => $set ) {
			if ( ! self::members( $slug, false ) ) {
				continue;
			}
			$tool = 'toolset-' . $slug;
			BuildWire_Abilities::add(
				$tool,
				/* translators: %s: toolset name. */
				sprintf( __( 'Toolset: %s', 'buildwire' ), $set[0] ),
				$set[1] . ' Call action "discover" first to list its tools, "info" for one tool\'s input schema, then "execute" with that tool\'s args.',
				array(
					'type'       => 'object',
					'required'   => array( 'action' ),
					'properties' => array(
						'action'  => array(
							'type' => 'string',
							'enum' => array( 'discover', 'info', 'execute' ),
						),
						'ability' => array(
							'type'        => 'string',
							'description' => 'Tool name from discover, for info and execute.',
						),
						'args'    => array(
							'type'        => 'object',
							'description' => 'Input for execute, matching the schema from info.',
						),
						'filter'  => array(
							'type'        => 'string',
							'description' => 'Optional text to narrow discover.',
						),
					),
				),
				static function ( $args ) use ( $slug ) {
					return BuildWire_Toolsets::run( $slug, $args );
				},
				static function () {
					return BuildWire_Auth::can_read();
				},
				array( 'idempotent' => false ),
				array(
					'toolset' => $slug,
					'risk'    => 'read',
				)
			);
			self::$names[] = 'buildwire/' . $tool;
		}
	}

	/**
	 * Handle one toolset call.
	 *
	 * @param string $set  Toolset slug.
	 * @param array  $args Input.
	 * @return array|WP_Error
	 */
	public static function run( $set, array $args ) {
		$action  = isset( $args['action'] ) ? (string) $args['action'] : 'discover';
		$ability = isset( $args['ability'] ) ? (string) $args['ability'] : '';
		if ( '' !== $ability && false === strpos( $ability, '/' ) ) {
			$ability = 'buildwire/' . $ability;
		}
		if ( 'discover' === $action ) {
			$filter = isset( $args['filter'] ) ? (string) $args['filter'] : '';
			return BuildWire_Log::timed(
				'buildwire/toolset-' . $set,
				static function () use ( $set, $filter ) {
					return BuildWire_Toolsets::discover( $set, $filter );
				},
				'discover'
			);
		}
		$allowed = self::members( $set );
		if ( 'elementor' === $set ) {
			$allowed = array_merge( $allowed, self::elementor_native() );
		}
		if ( ! in_array( $ability, $allowed, true ) ) {
			return BuildWire_Util::error( 'unknown_tool', __( 'That tool is not in this toolset, or it is switched off. Call action "discover" to list the tools.', 'buildwire' ) );
		}
		$object = wp_get_ability( $ability );
		if ( ! $object ) {
			return BuildWire_Util::error( 'unknown_tool', __( 'That tool is not registered on this site.', 'buildwire' ) );
		}
		if ( 'info' === $action ) {
			BuildWire_Log::add( 'buildwire/toolset-' . $set, 'info', true, '', 0, 0 );
			return self::describe( $object );
		}
		$input = isset( $args['args'] ) && is_array( $args['args'] ) ? $args['args'] : array();
		// Abilities with an input schema expect an object even when every field is optional;
		// abilities without one expect no input at all.
		$input = $object->get_input_schema() ? $input : null;
		if ( 0 === strpos( $ability, 'elementor/' ) ) {
			$gate = self::gate_native( $object );
			if ( is_wp_error( $gate ) ) {
				return $gate;
			}
		}
		// Check permission first: WP_Ability::execute() replaces the reason with a generic message,
		// and the AI client needs the reason to tell the user what to change.
		$allowed_now = $object->check_permissions( $input );
		if ( true !== $allowed_now ) {
			return is_wp_error( $allowed_now ) ? $allowed_now : BuildWire_Util::error( 'forbidden', __( 'This key cannot run that tool.', 'buildwire' ) );
		}
		if ( 0 === strpos( $ability, 'elementor/' ) ) {
			return BuildWire_Log::timed(
				$ability,
				static function () use ( $object, $input ) {
					return $object->execute( $input );
				}
			);
		}
		$result = $object->execute( $input );
		if ( is_wp_error( $result ) && 'ability_invalid_permissions' === $result->get_error_code() && BuildWire_Abilities::last_refusal( $ability ) ) {
			return BuildWire_Abilities::last_refusal( $ability );
		}
		return $result;
	}

	/**
	 * Gate for Elementor's own abilities: read-only ones need a read key, others need Build
	 * drafts, and read-only mode blocks writes. Elementor's own permission checks run too.
	 *
	 * @param WP_Ability $object Ability.
	 * @return true|WP_Error
	 */
	private static function gate_native( $object ) {
		$meta     = $object->get_meta();
		$readonly = ! empty( $meta['annotations']['readonly'] );
		if ( ! $readonly && ! empty( BuildWire_Gate::safety()['read_only'] ) ) {
			return new WP_Error( 'buildwire_read_only', __( 'This site is in read-only mode for AI clients.', 'buildwire' ), array( 'status' => 403 ) );
		}
		$need = $readonly ? 'read' : ( false !== strpos( $object->get_name(), 'publish' ) ? 'publisher' : 'draft' );
		if ( ! BuildWire_Auth::profile_allows( $need ) ) {
			return new WP_Error( 'buildwire_profile', __( 'This key cannot run this Elementor tool.', 'buildwire' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * List a toolset.
	 *
	 * @param string $set    Toolset slug.
	 * @param string $filter Text filter.
	 * @return array
	 */
	public static function discover( $set, $filter ) {
		$sets  = self::all();
		$tools = array();
		$names = self::members( $set );
		if ( 'elementor' === $set ) {
			$names = array_merge( $names, self::elementor_native() );
		}
		foreach ( $names as $name ) {
			$object = wp_get_ability( $name );
			if ( ! $object ) {
				continue;
			}
			$meta = $object->get_meta();
			$row  = array(
				'name'        => $name,
				'label'       => $object->get_label(),
				'description' => self::first_sentence( $object->get_description() ),
				'risk'        => 0 === strpos( $name, 'buildwire/' ) ? BuildWire_Gate::meta( $name )['risk'] : ( ! empty( $meta['annotations']['readonly'] ) ? 'read' : 'write' ),
			);
			if ( 0 === strpos( $name, 'elementor/' ) ) {
				$row['native'] = true;
			}
			if ( '' !== $filter && false === stripos( $row['name'] . ' ' . $row['label'] . ' ' . $object->get_description(), $filter ) ) {
				continue;
			}
			$tools[] = $row;
		}
		return array(
			'toolset' => $set,
			'label'   => isset( $sets[ $set ] ) ? $sets[ $set ][0] : $set,
			'about'   => isset( $sets[ $set ] ) ? $sets[ $set ][1] : '',
			'count'   => count( $tools ),
			'tools'   => $tools,
			'next'    => 'Call action "info" with one tool name for its input schema, then "execute".',
		);
	}

	/**
	 * Full description of one ability.
	 *
	 * @param WP_Ability $object Ability.
	 * @return array
	 */
	private static function describe( $object ) {
		$name     = $object->get_name();
		$risk     = 0 === strpos( $name, 'buildwire/' ) ? BuildWire_Gate::meta( $name )['risk'] : 'write';
		$risks    = BuildWire_Gate::risks();
		$profiles = BuildWire_Auth::profiles();
		return array(
			'name'         => $name,
			'label'        => $object->get_label(),
			'description'  => $object->get_description(),
			'input_schema' => $object->get_input_schema(),
			'risk'         => $risk,
			'needs'        => $profiles[ $risks[ $risk ]['profile'] ]['label'],
			'confirm'      => 'destructive' === $risk ? 'Pass confirm: true only after the user agrees.' : null,
		);
	}

	/**
	 * First sentence of a description.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function first_sentence( $text ) {
		$text = trim( (string) $text );
		$end  = strpos( $text, '. ' );
		return false === $end ? $text : substr( $text, 0, $end + 1 );
	}
}
