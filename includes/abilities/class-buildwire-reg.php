<?php
/**
 * Small helpers shared by the ability groups: schema builders and permission callbacks.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registration helpers.
 */
final class BuildWire_Reg {

	/**
	 * Register one ability (thin wrapper so groups read cleanly).
	 *
	 * @param string   $toolset     Toolset.
	 * @param string   $risk        Risk class.
	 * @param string   $slug        Slug.
	 * @param string   $label       Label.
	 * @param string   $description Description for the AI client.
	 * @param array    $props       Input properties (empty for none).
	 * @param array    $required    Required properties.
	 * @param callable $execute     Execute callback.
	 * @param callable $permission  Permission callback.
	 */
	public static function add( $toolset, $risk, $slug, $label, $description, array $props, array $required, callable $execute, callable $permission ) {
		$schema = null;
		if ( $props ) {
			$schema = array(
				'type'       => 'object',
				'properties' => $props,
			);
			if ( $required ) {
				$schema['required'] = $required;
			}
		}
		$flags = array(
			'readonly'    => 'read' === $risk,
			'destructive' => 'destructive' === $risk,
			'idempotent'  => 'read' === $risk,
		);
		BuildWire_Abilities::add(
			$slug,
			$label,
			$description,
			$schema,
			$execute,
			$permission,
			$flags,
			array(
				'toolset' => $toolset,
				'risk'    => $risk,
			)
		);
	}

	/**
	 * Integer schema.
	 *
	 * @param string $description Description.
	 * @return array
	 */
	public static function int( $description ) {
		return array(
			'type'        => 'integer',
			'description' => $description,
		);
	}

	/**
	 * String schema.
	 *
	 * @param string $description Description.
	 * @param array  $enum        Allowed values.
	 * @return array
	 */
	public static function str( $description, array $enum = array() ) {
		$schema = array(
			'type'        => 'string',
			'description' => $description,
		);
		if ( $enum ) {
			$schema['enum'] = $enum;
		}
		return $schema;
	}

	/**
	 * Boolean schema.
	 *
	 * @param string $description Description.
	 * @return array
	 */
	public static function bool( $description ) {
		return array(
			'type'        => 'boolean',
			'description' => $description,
		);
	}

	/**
	 * Object schema with free properties.
	 *
	 * @param string $description Description.
	 * @return array
	 */
	public static function map( $description ) {
		return array(
			'type'        => 'object',
			'description' => $description,
		);
	}

	/**
	 * Array of strings.
	 *
	 * @param string $description Description.
	 * @return array
	 */
	public static function strings( $description ) {
		return array(
			'type'        => 'array',
			'items'       => array( 'type' => 'string' ),
			'description' => $description,
		);
	}

	/**
	 * Post id property.
	 *
	 * @return array
	 */
	public static function post_id() {
		return self::int( 'Page or post id from buildwire/list-pages.' );
	}

	/**
	 * Block path property.
	 *
	 * @return array
	 */
	public static function path() {
		return self::str( 'Block path from buildwire/get-page, e.g. "2" or "2.0.1".' );
	}

	/**
	 * Placement properties for new blocks.
	 *
	 * @return array
	 */
	public static function placement() {
		return array(
			'post_id'     => self::post_id(),
			'parent_path' => self::str( 'Insert inside this block path. Empty for the top level.' ),
			'position'    => self::int( 'Position among the parent\'s blocks. -1 or empty appends.' ),
		);
	}

	/**
	 * Placement properties for new Elementor widgets.
	 *
	 * @return array
	 */
	public static function el_placement() {
		return array(
			'post_id'   => self::post_id(),
			'parent_id' => self::str( 'Container element id to insert into, from buildwire/get-page. Empty adds a new top-level container.' ),
			'position'  => self::int( 'Position among the parent\'s children. -1 or empty appends.' ),
		);
	}

	/**
	 * Permission: read the site.
	 *
	 * @return callable
	 */
	public static function can_read() {
		return static function () {
			return BuildWire_Auth::can_read();
		};
	}

	/**
	 * Permission: read input post_id.
	 *
	 * @return callable
	 */
	public static function can_read_post() {
		return static function ( $args ) {
			return BuildWire_Auth::can_read_post( isset( $args['post_id'] ) ? (int) $args['post_id'] : 0 );
		};
	}

	/**
	 * Permission: edit input post_id.
	 *
	 * @return callable
	 */
	public static function can_edit() {
		return static function ( $args ) {
			return BuildWire_Auth::can_edit( isset( $args['post_id'] ) ? (int) $args['post_id'] : 0 );
		};
	}

	/**
	 * Permission: edit input post_id, which must be an Elementor page.
	 *
	 * @return callable
	 */
	public static function can_edit_elementor() {
		return static function ( $args ) {
			if ( ! BuildWire_Elementor::is_active() ) {
				return BuildWire_Util::error( 'no_elementor', __( 'Elementor is not active on this site.', 'buildwire' ) );
			}
			return BuildWire_Auth::can_edit( isset( $args['post_id'] ) ? (int) $args['post_id'] : 0 );
		};
	}

	/**
	 * Permission: read, and Elementor must be active.
	 *
	 * @return callable
	 */
	public static function can_read_elementor() {
		return static function () {
			if ( ! BuildWire_Elementor::is_active() ) {
				return BuildWire_Util::error( 'no_elementor', __( 'Elementor is not active on this site.', 'buildwire' ) );
			}
			return BuildWire_Auth::can_read();
		};
	}

	/**
	 * Permission: create new content.
	 *
	 * @return callable
	 */
	public static function can_create() {
		return static function () {
			return BuildWire_Auth::can_create();
		};
	}

	/**
	 * Permission: upload media.
	 *
	 * @return callable
	 */
	public static function can_upload() {
		return static function () {
			return BuildWire_Auth::can_upload();
		};
	}

	/**
	 * Permission: change site design (theme styles, templates, kits). The gate already
	 * requires the risk's key level; this adds the WordPress capability.
	 *
	 * @return callable
	 */
	public static function can_design() {
		return static function () {
			return current_user_can( 'edit_theme_options' ) ? true : new WP_Error( 'buildwire_forbidden', __( 'Changing site design needs a user who can edit theme options.', 'buildwire' ), array( 'status' => 403 ) );
		};
	}

	/**
	 * Permission: a WordPress capability.
	 *
	 * @param string $cap Capability.
	 * @return callable
	 */
	public static function cap( $cap ) {
		return static function () use ( $cap ) {
			/* translators: %s: capability. */
			return current_user_can( $cap ) ? true : new WP_Error( 'buildwire_forbidden', sprintf( __( 'The connected user needs the %s capability.', 'buildwire' ), $cap ), array( 'status' => 403 ) );
		};
	}

	/**
	 * Current blocks of a block-editor post.
	 *
	 * @param int $post_id Post id.
	 * @return array|WP_Error
	 */
	public static function blocks( $post_id ) {
		if ( BuildWire_Elementor::is_built_with( $post_id ) ) {
			return BuildWire_Util::error( 'is_elementor', __( 'This page is built with Elementor. Use the Elementor tools.', 'buildwire' ) );
		}
		return BuildWire_Blocks::parse( get_post_field( 'post_content', $post_id ) );
	}

	/**
	 * Position from input, -1 when missing.
	 *
	 * @param array $args Input.
	 * @return int
	 */
	public static function pos( array $args ) {
		return isset( $args['position'] ) ? (int) $args['position'] : -1;
	}
}
