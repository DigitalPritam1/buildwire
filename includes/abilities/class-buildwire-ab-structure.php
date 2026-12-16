<?php
/**
 * Menus, widgets, users, settings and admin screen abilities.
 *
 * Users and settings are site administration: they carry the "admin" risk, so they need a
 * Site admin key, an administrator, and the "Allow admin tools" switch on the Safety screen.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Structure toolsets.
 */
final class BuildWire_Ab_Structure {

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
		self::menus();
		self::widgets();
		self::users();
		self::settings();
		self::screens();
	}

	/**
	 * Classic navigation menus.
	 */
	private static function menus() {
		$r    = 'BuildWire_Reg';
		$cap  = $r::cap( 'edit_theme_options' );
		$mid  = $r::int( 'Menu id from list-menus.' );
		$item_row = static function ( $i ) {
			return array(
				'item_id' => (int) $i->ID,
				'title'   => $i->title,
				'url'     => $i->url,
				'type'    => $i->type,
				'object'  => $i->object,
				'parent'  => (int) $i->menu_item_parent,
				'order'   => (int) $i->menu_order,
			);
		};
		$menu_ok = static function ( $id ) {
			return is_nav_menu( (int) $id ) ? true : BuildWire_Util::error( 'not_found', __( 'No menu with that id.', 'buildwire' ) );
		};

		$r::add(
			'menus',
			'read',
			'list-menus',
			__( 'Menus: list', 'buildwire' ),
			'Classic navigation menus with item counts and the theme locations they fill. Block themes use navigation blocks instead (blocks-list-navigation-menus).',
			array(),
			array(),
			static function () {
				$locations = get_nav_menu_locations();
				$out       = array();
				foreach ( wp_get_nav_menus() as $m ) {
					$out[] = array(
						'id'        => $m->term_id,
						'name'      => $m->name,
						'items'     => (int) $m->count,
						'locations' => array_keys( $locations, $m->term_id, true ),
					);
				}
				return array( 'menus' => $out );
			},
			$r::can_read()
		);

		$r::add(
			'menus',
			'read',
			'get-menu',
			__( 'Menus: read a menu', 'buildwire' ),
			'A menu\'s items in order, with parents for sub-menus.',
			array( 'menu_id' => $mid ),
			array( 'menu_id' ),
			static function ( $a ) use ( $item_row, $menu_ok ) {
				$ok = $menu_ok( $a['menu_id'] );
				return is_wp_error( $ok ) ? $ok : array( 'items' => array_map( $item_row, (array) wp_get_nav_menu_items( (int) $a['menu_id'] ) ) );
			},
			$r::can_read()
		);

		$r::add(
			'menus',
			'publish',
			'create-menu',
			__( 'Menus: create', 'buildwire' ),
			'Create an empty menu, optionally assigned to a theme location.',
			array(
				'name'     => $r::str( 'Menu name.' ),
				'location' => $r::str( 'Optional theme location slug from list-menu-locations.' ),
			),
			array( 'name' ),
			static function ( $a ) {
				$id = wp_create_nav_menu( sanitize_text_field( (string) $a['name'] ) );
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				if ( ! empty( $a['location'] ) && array_key_exists( (string) $a['location'], get_registered_nav_menus() ) ) {
					$loc                          = get_nav_menu_locations();
					$loc[ (string) $a['location'] ] = (int) $id;
					set_theme_mod( 'nav_menu_locations', $loc );
				}
				return array(
					'ok'      => true,
					'menu_id' => (int) $id,
				);
			},
			$cap
		);

		$r::add(
			'menus',
			'publish',
			'rename-menu',
			__( 'Menus: rename', 'buildwire' ),
			'Rename a menu.',
			array(
				'menu_id' => $mid,
				'name'    => $r::str( 'New name.' ),
			),
			array( 'menu_id', 'name' ),
			static function ( $a ) use ( $menu_ok ) {
				$ok = $menu_ok( $a['menu_id'] );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$res = wp_update_nav_menu_object( (int) $a['menu_id'], array( 'menu-name' => sanitize_text_field( (string) $a['name'] ) ) );
				return is_wp_error( $res ) ? $res : array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'menus',
			'destructive',
			'delete-menu',
			__( 'Menus: delete', 'buildwire' ),
			'Delete a menu and its items. Cannot be undone; pages themselves are not touched.',
			array(
				'menu_id' => $mid,
				'confirm' => $r::bool( 'Must be true.' ),
			),
			array( 'menu_id', 'confirm' ),
			static function ( $a ) use ( $menu_ok ) {
				$ok = $menu_ok( $a['menu_id'] );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$res = wp_delete_nav_menu( (int) $a['menu_id'] );
				return is_wp_error( $res ) ? $res : array( 'ok' => (bool) $res );
			},
			$cap
		);

		$item_props = array(
			'title'     => $r::str( 'Label.' ),
			'url'       => $r::str( 'Custom link URL.' ),
			'post_id'   => $r::int( 'Or a page or post id to link to.' ),
			'parent_id' => $r::int( 'Parent item id for a sub-menu item.' ),
			'position'  => $r::int( 'Position.' ),
		);
		$item_args = static function ( $a ) {
			$args = array(
				'menu-item-status' => 'publish',
			);
			if ( ! empty( $a['post_id'] ) && get_post( (int) $a['post_id'] ) ) {
				$args['menu-item-type']      = 'post_type';
				$args['menu-item-object']    = get_post_type( (int) $a['post_id'] );
				$args['menu-item-object-id'] = (int) $a['post_id'];
			} elseif ( isset( $a['url'] ) ) {
				$args['menu-item-type'] = 'custom';
				$args['menu-item-url']  = esc_url_raw( (string) $a['url'] );
			}
			if ( isset( $a['title'] ) ) {
				$args['menu-item-title'] = sanitize_text_field( (string) $a['title'] );
			}
			if ( isset( $a['parent_id'] ) ) {
				$args['menu-item-parent-id'] = (int) $a['parent_id'];
			}
			if ( isset( $a['position'] ) ) {
				$args['menu-item-position'] = (int) $a['position'];
			}
			return $args;
		};

		$r::add(
			'menus',
			'publish',
			'add-menu-item',
			__( 'Menus: add an item', 'buildwire' ),
			'Add a link to a page/post (post_id) or a custom URL to a menu. Live at once.',
			array_merge( array( 'menu_id' => $mid ), $item_props ),
			array( 'menu_id' ),
			static function ( $a ) use ( $item_args, $menu_ok ) {
				$ok = $menu_ok( $a['menu_id'] );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$id = wp_update_nav_menu_item( (int) $a['menu_id'], 0, $item_args( $a ) );
				return is_wp_error( $id ) ? $id : array(
					'ok'      => true,
					'item_id' => (int) $id,
				);
			},
			$cap
		);

		$r::add(
			'menus',
			'publish',
			'update-menu-item',
			__( 'Menus: change an item', 'buildwire' ),
			'Change a menu item\'s label, link, parent or position.',
			array_merge(
				array(
					'menu_id' => $mid,
					'item_id' => $r::int( 'Item id from get-menu.' ),
				),
				$item_props
			),
			array( 'menu_id', 'item_id' ),
			static function ( $a ) use ( $item_args, $menu_ok ) {
				$ok = $menu_ok( $a['menu_id'] );
				$it = get_post( (int) $a['item_id'] );
				if ( is_wp_error( $ok ) || ! $it || 'nav_menu_item' !== $it->post_type ) {
					return is_wp_error( $ok ) ? $ok : BuildWire_Util::error( 'not_found', __( 'No menu item with that id.', 'buildwire' ) );
				}
				$cur  = wp_setup_nav_menu_item( $it );
				$args = array_merge(
					array(
						'menu-item-title'     => $cur->title,
						'menu-item-url'       => $cur->url,
						'menu-item-type'      => $cur->type,
						'menu-item-object'    => $cur->object,
						'menu-item-object-id' => $cur->object_id,
						'menu-item-parent-id' => $cur->menu_item_parent,
						'menu-item-position'  => $cur->menu_order,
					),
					$item_args( $a )
				);
				$id   = wp_update_nav_menu_item( (int) $a['menu_id'], (int) $a['item_id'], $args );
				return is_wp_error( $id ) ? $id : array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'menus',
			'publish',
			'remove-menu-item',
			__( 'Menus: remove an item', 'buildwire' ),
			'Remove one item from a menu (the page it links to stays).',
			array( 'item_id' => $r::int( 'Item id.' ) ),
			array( 'item_id' ),
			static function ( $a ) {
				$it = get_post( (int) $a['item_id'] );
				if ( ! $it || 'nav_menu_item' !== $it->post_type ) {
					return BuildWire_Util::error( 'not_found', __( 'No menu item with that id.', 'buildwire' ) );
				}
				return wp_delete_post( $it->ID, true ) ? array( 'ok' => true ) : BuildWire_Util::error( 'remove_failed', __( 'Could not remove it.', 'buildwire' ) );
			},
			$cap
		);

		$r::add(
			'menus',
			'publish',
			'reorder-menu',
			__( 'Menus: reorder items', 'buildwire' ),
			'Set the order of a menu\'s items from a list of item ids.',
			array(
				'menu_id' => $mid,
				'order'   => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
			),
			array( 'menu_id', 'order' ),
			static function ( $a ) {
				$valid = wp_list_pluck( (array) wp_get_nav_menu_items( (int) $a['menu_id'] ), 'ID' );
				foreach ( array_values( array_map( 'intval', (array) $a['order'] ) ) as $i => $id ) {
					if ( in_array( $id, array_map( 'intval', $valid ), true ) ) {
						wp_update_post(
							array(
								'ID'         => $id,
								'menu_order' => $i + 1,
							)
						);
					}
				}
				return array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'menus',
			'read',
			'list-menu-locations',
			__( 'Menus: theme locations', 'buildwire' ),
			'Places in the theme that show a menu (header, footer...) and which menu fills each.',
			array(),
			array(),
			static function () {
				$set = get_nav_menu_locations();
				$out = array();
				foreach ( get_registered_nav_menus() as $slug => $label ) {
					$out[ $slug ] = array(
						'label'   => $label,
						'menu_id' => isset( $set[ $slug ] ) ? (int) $set[ $slug ] : 0,
					);
				}
				return array( 'locations' => $out );
			},
			$r::can_read()
		);

		$r::add(
			'menus',
			'publish',
			'assign-menu-location',
			__( 'Menus: show a menu in a location', 'buildwire' ),
			'Put a menu in a theme location (or menu_id 0 to empty it). Live at once.',
			array(
				'location' => $r::str( 'Location slug.' ),
				'menu_id'  => $r::int( 'Menu id, 0 to clear.' ),
			),
			array( 'location', 'menu_id' ),
			static function ( $a ) {
				$slug = (string) $a['location'];
				if ( ! array_key_exists( $slug, get_registered_nav_menus() ) ) {
					return BuildWire_Util::error( 'bad_location', __( 'The theme has no menu location with that slug.', 'buildwire' ) );
				}
				$loc          = get_nav_menu_locations();
				$loc[ $slug ] = (int) $a['menu_id'];
				set_theme_mod( 'nav_menu_locations', $loc );
				return array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'menus',
			'publish',
			'add-pages-to-menu',
			__( 'Menus: add several pages', 'buildwire' ),
			'Add several published pages to a menu in the given order.',
			array(
				'menu_id'  => $mid,
				'post_ids' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
			),
			array( 'menu_id', 'post_ids' ),
			static function ( $a ) use ( $menu_ok ) {
				$ok = $menu_ok( $a['menu_id'] );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$added = array();
				foreach ( array_map( 'intval', (array) $a['post_ids'] ) as $pid ) {
					if ( 'publish' !== get_post_status( $pid ) ) {
						continue;
					}
					$id = wp_update_nav_menu_item(
						(int) $a['menu_id'],
						0,
						array(
							'menu-item-type'      => 'post_type',
							'menu-item-object'    => get_post_type( $pid ),
							'menu-item-object-id' => $pid,
							'menu-item-status'    => 'publish',
						)
					);
					if ( ! is_wp_error( $id ) ) {
						$added[] = (int) $id;
					}
				}
				return array(
					'ok'    => true,
					'added' => $added,
				);
			},
			$cap
		);
	}

	/**
	 * Classic widget areas.
	 */
	private static function widgets() {
		$r   = 'BuildWire_Reg';
		$cap = $r::cap( 'edit_theme_options' );
		$sidebars = static function () {
			$all = get_option( 'sidebars_widgets', array() );
			$all = is_array( $all ) ? $all : array();
			unset( $all['array_version'] );
			return $all;
		};
		$save = static function ( array $all ) {
			wp_set_sidebars_widgets( $all );
		};
		$widget_info = static function ( $id ) {
			global $wp_registered_widgets;
			if ( ! isset( $wp_registered_widgets[ $id ] ) ) {
				return array( 'id' => $id );
			}
			$w = $wp_registered_widgets[ $id ];
			$base = _get_widget_id_base( $id );
			$num  = (int) str_replace( $base . '-', '', $id );
			$opts = get_option( 'widget_' . $base, array() );
			return array(
				'id'       => $id,
				'name'     => $w['name'],
				'type'     => $base,
				'settings' => isset( $opts[ $num ] ) ? $opts[ $num ] : array(),
			);
		};

		$r::add(
			'widgets',
			'read',
			'list-sidebars',
			__( 'Widgets: list widget areas', 'buildwire' ),
			'Widget areas (sidebars, footer columns) of a classic theme with their widget counts.',
			array(),
			array(),
			static function () use ( $sidebars ) {
				global $wp_registered_sidebars;
				$all = $sidebars();
				$out = array();
				foreach ( (array) $wp_registered_sidebars as $id => $s ) {
					$out[ $id ] = array(
						'name'    => $s['name'],
						'widgets' => isset( $all[ $id ] ) ? count( (array) $all[ $id ] ) : 0,
					);
				}
				return array( 'areas' => $out );
			},
			$r::can_read()
		);

		$r::add(
			'widgets',
			'read',
			'get-sidebar',
			__( 'Widgets: read a widget area', 'buildwire' ),
			'The widgets in one widget area, in order, with their settings.',
			array( 'sidebar_id' => $r::str( 'Widget area id.' ) ),
			array( 'sidebar_id' ),
			static function ( $a ) use ( $sidebars, $widget_info ) {
				$all = $sidebars();
				if ( ! isset( $all[ (string) $a['sidebar_id'] ] ) ) {
					return BuildWire_Util::error( 'not_found', __( 'No widget area with that id.', 'buildwire' ) );
				}
				return array( 'widgets' => array_map( $widget_info, (array) $all[ (string) $a['sidebar_id'] ] ) );
			},
			$r::can_read()
		);

		$r::add(
			'widgets',
			'read',
			'list-widget-types',
			__( 'Widgets: available widget types', 'buildwire' ),
			'Widget types that can be added (block, text, recent posts...). HTML and custom code widgets are not offered.',
			array(),
			array(),
			static function () {
				global $wp_widget_factory;
				$out = array();
				foreach ( $wp_widget_factory->widgets as $w ) {
					if ( ! in_array( $w->id_base, array( 'custom_html' ), true ) ) {
						$out[ $w->id_base ] = $w->name;
					}
				}
				return array( 'types' => $out );
			},
			$r::can_read()
		);

		$r::add(
			'widgets',
			'read',
			'get-widget',
			__( 'Widgets: read one widget', 'buildwire' ),
			'One widget\'s type and settings.',
			array( 'widget_id' => $r::str( 'Widget id, e.g. block-3.' ) ),
			array( 'widget_id' ),
			static function ( $a ) use ( $widget_info ) {
				return $widget_info( (string) $a['widget_id'] );
			},
			$r::can_read()
		);

		$r::add(
			'widgets',
			'publish',
			'add-widget',
			__( 'Widgets: add a block widget', 'buildwire' ),
			'Add a block widget (any block markup, checked like page content) to a widget area. Live at once.',
			array(
				'sidebar_id' => $r::str( 'Widget area id.' ),
				'markup'     => $r::str( 'Block markup for the widget.' ),
			),
			array( 'sidebar_id', 'markup' ),
			static function ( $a ) use ( $sidebars, $save ) {
				$all = $sidebars();
				$sid = (string) $a['sidebar_id'];
				if ( ! isset( $all[ $sid ] ) ) {
					return BuildWire_Util::error( 'not_found', __( 'No widget area with that id.', 'buildwire' ) );
				}
				$blocks = BuildWire_Blocks::validate_markup( (string) $a['markup'] );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$opts = get_option( 'widget_block', array() );
				$opts = is_array( $opts ) ? $opts : array();
				$num  = max( array_merge( array( 1 ), array_filter( array_keys( $opts ), 'is_int' ) ) ) + 1;
				$opts[ $num ]     = array( 'content' => BuildWire_Blocks::serialize( $blocks ) );
				$opts['_multiwidget'] = 1;
				update_option( 'widget_block', $opts );
				$all[ $sid ][] = 'block-' . $num;
				$save( $all );
				return array(
					'ok'        => true,
					'widget_id' => 'block-' . $num,
				);
			},
			$cap
		);

		$r::add(
			'widgets',
			'publish',
			'update-widget',
			__( 'Widgets: change a block widget', 'buildwire' ),
			'Replace a block widget\'s markup.',
			array(
				'widget_id' => $r::str( 'Block widget id, e.g. block-3.' ),
				'markup'    => $r::str( 'New block markup.' ),
			),
			array( 'widget_id', 'markup' ),
			static function ( $a ) {
				if ( ! preg_match( '/^block-(\d+)$/', (string) $a['widget_id'], $m ) ) {
					return BuildWire_Util::error( 'not_block_widget', __( 'Only block widgets can be changed here.', 'buildwire' ) );
				}
				$opts = get_option( 'widget_block', array() );
				if ( ! isset( $opts[ (int) $m[1] ] ) ) {
					return BuildWire_Util::error( 'not_found', __( 'No widget with that id.', 'buildwire' ) );
				}
				$blocks = BuildWire_Blocks::validate_markup( (string) $a['markup'] );
				if ( is_wp_error( $blocks ) ) {
					return $blocks;
				}
				$opts[ (int) $m[1] ]['content'] = BuildWire_Blocks::serialize( $blocks );
				update_option( 'widget_block', $opts );
				return array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'widgets',
			'publish',
			'remove-widget',
			__( 'Widgets: remove a widget', 'buildwire' ),
			'Move a widget out of its area into Inactive widgets (it can be put back).',
			array( 'widget_id' => $r::str( 'Widget id.' ) ),
			array( 'widget_id' ),
			static function ( $a ) use ( $sidebars, $save ) {
				$all = $sidebars();
				$id  = (string) $a['widget_id'];
				foreach ( $all as $sid => $list ) {
					if ( 'wp_inactive_widgets' !== $sid && is_array( $list ) && in_array( $id, $list, true ) ) {
						$all[ $sid ]                   = array_values( array_diff( $list, array( $id ) ) );
						$all['wp_inactive_widgets'][] = $id;
						$save( $all );
						return array( 'ok' => true );
					}
				}
				return BuildWire_Util::error( 'not_found', __( 'That widget is not in any widget area.', 'buildwire' ) );
			},
			$cap
		);

		$r::add(
			'widgets',
			'publish',
			'move-widget',
			__( 'Widgets: move a widget', 'buildwire' ),
			'Move a widget to another widget area (or inactive) at a position.',
			array(
				'widget_id'  => $r::str( 'Widget id.' ),
				'sidebar_id' => $r::str( 'Target widget area id.' ),
				'position'   => $r::int( 'Position, -1 for the end.' ),
			),
			array( 'widget_id', 'sidebar_id' ),
			static function ( $a ) use ( $sidebars, $save ) {
				$all = $sidebars();
				$id  = (string) $a['widget_id'];
				$to  = (string) $a['sidebar_id'];
				if ( ! isset( $all[ $to ] ) ) {
					return BuildWire_Util::error( 'not_found', __( 'No widget area with that id.', 'buildwire' ) );
				}
				$found = false;
				foreach ( $all as $sid => $list ) {
					if ( is_array( $list ) && in_array( $id, $list, true ) ) {
						$all[ $sid ] = array_values( array_diff( $list, array( $id ) ) );
						$found       = true;
					}
				}
				if ( ! $found ) {
					return BuildWire_Util::error( 'not_found', __( 'No widget with that id.', 'buildwire' ) );
				}
				$pos = isset( $a['position'] ) && (int) $a['position'] >= 0 ? (int) $a['position'] : count( (array) $all[ $to ] );
				array_splice( $all[ $to ], $pos, 0, array( $id ) );
				$save( $all );
				return array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'widgets',
			'read',
			'list-inactive-widgets',
			__( 'Widgets: inactive widgets', 'buildwire' ),
			'Widgets kept in Inactive widgets.',
			array(),
			array(),
			static function () use ( $sidebars, $widget_info ) {
				$all = $sidebars();
				return array( 'widgets' => array_map( $widget_info, isset( $all['wp_inactive_widgets'] ) ? (array) $all['wp_inactive_widgets'] : array() ) );
			},
			$r::can_read()
		);

		$r::add(
			'widgets',
			'destructive',
			'clear-inactive-widgets',
			__( 'Widgets: clear inactive widgets', 'buildwire' ),
			'Delete every widget in Inactive widgets. Cannot be undone.',
			array( 'confirm' => $r::bool( 'Must be true.' ) ),
			array( 'confirm' ),
			static function () use ( $sidebars, $save ) {
				$all   = $sidebars();
				$count = isset( $all['wp_inactive_widgets'] ) ? count( (array) $all['wp_inactive_widgets'] ) : 0;
				$all['wp_inactive_widgets'] = array();
				$save( $all );
				return array(
					'ok'      => true,
					'cleared' => $count,
				);
			},
			$cap
		);

		$r::add(
			'widgets',
			'read',
			'block-widgets-status',
			__( 'Widgets: editor type', 'buildwire' ),
			'Whether the site uses the block widget editor or the classic one, and whether the theme has widget areas at all.',
			array(),
			array(),
			static function () {
				global $wp_registered_sidebars;
				return array(
					'block_editor'  => wp_use_widgets_block_editor(),
					'widget_areas'  => count( (array) $wp_registered_sidebars ),
					'block_theme'   => wp_is_block_theme(),
					'note'          => wp_is_block_theme() ? 'Block themes use template parts instead of widget areas.' : '',
				);
			},
			$r::can_read()
		);
	}

	/**
	 * Users and roles (admin).
	 */
	private static function users() {
		$r    = 'BuildWire_Reg';
		$uid  = array( 'user_id' => $r::int( 'User id.' ) );
		$row  = static function ( $u ) {
			return array(
				'id'           => $u->ID,
				'login'        => $u->user_login,
				'name'         => $u->display_name,
				'email'        => $u->user_email,
				'roles'        => array_values( (array) $u->roles ),
				'registered'   => $u->user_registered,
			);
		};
		$user_ok = static function ( $a ) {
			return get_userdata( isset( $a['user_id'] ) ? (int) $a['user_id'] : 0 ) ? true : BuildWire_Util::error( 'not_found', __( 'No user with that id.', 'buildwire' ) );
		};
		$cap = static function ( $c ) use ( $r ) {
			return $r::cap( $c );
		};
		$self_guard = static function ( $id ) {
			if ( ! get_userdata( (int) $id ) ) {
				return BuildWire_Util::error( 'not_found', __( 'No user with that id.', 'buildwire' ) );
			}
			return (int) $id === get_current_user_id() ? BuildWire_Util::error( 'self', __( 'A key cannot change or remove its own user. Do that in wp-admin.', 'buildwire' ) ) : true;
		};
		$role_ok = static function ( $role ) {
			return (bool) get_role( (string) $role );
		};

		$r::add(
			'users',
			'admin',
			'list-users',
			__( 'Users: list', 'buildwire' ),
			'Users with roles, optionally filtered by role or search text.',
			array(
				'role'   => $r::str( 'Role slug.' ),
				'search' => $r::str( 'Name, login or email.' ),
			),
			array(),
			static function ( $a ) use ( $row ) {
				$args = array( 'number' => 200 );
				if ( ! empty( $a['role'] ) ) {
					$args['role'] = sanitize_key( (string) $a['role'] );
				}
				if ( ! empty( $a['search'] ) ) {
					$args['search'] = '*' . sanitize_text_field( (string) $a['search'] ) . '*';
				}
				return array( 'users' => array_map( $row, get_users( $args ) ) );
			},
			$cap( 'list_users' )
		);

		$r::add(
			'users',
			'admin',
			'get-user',
			__( 'Users: read one', 'buildwire' ),
			'One user\'s profile, roles and post count. Passwords are never readable.',
			$uid,
			array( 'user_id' ),
			static function ( $a ) use ( $row ) {
				$u = get_userdata( (int) $a['user_id'] );
				return $u ? array_merge(
					$row( $u ),
					array(
						'first_name' => $u->first_name,
						'last_name'  => $u->last_name,
						'url'        => $u->user_url,
						'bio'        => $u->description,
						'posts'      => (int) count_user_posts( $u->ID ),
					)
				) : BuildWire_Util::error( 'not_found', __( 'No user with that id.', 'buildwire' ) );
			},
			$cap( 'list_users' )
		);

		$r::add(
			'users',
			'admin',
			'create-user',
			__( 'Users: create', 'buildwire' ),
			'Create a user with a role. WordPress emails them a link to set their own password; no password is ever set or shown here.',
			array(
				'login' => $r::str( 'Username.' ),
				'email' => $r::str( 'Email.' ),
				'name'  => $r::str( 'Display name.' ),
				'role'  => $r::str( 'Role, default subscriber. Administrator is not allowed here.' ),
			),
			array( 'login', 'email' ),
			static function ( $a ) use ( $role_ok ) {
				$role = isset( $a['role'] ) ? sanitize_key( (string) $a['role'] ) : 'subscriber';
				if ( 'administrator' === $role || ! $role_ok( $role ) ) {
					return BuildWire_Util::error( 'bad_role', __( 'Pick an existing role other than administrator. Create administrators in wp-admin.', 'buildwire' ) );
				}
				$id = wp_insert_user(
					array(
						'user_login'   => sanitize_user( (string) $a['login'], true ),
						'user_email'   => sanitize_email( (string) $a['email'] ),
						'display_name' => isset( $a['name'] ) ? sanitize_text_field( (string) $a['name'] ) : '',
						'user_pass'    => wp_generate_password( 32, true, true ),
						'role'         => $role,
					)
				);
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				if ( ! $id || ! get_userdata( (int) $id ) ) {
					return BuildWire_Util::error( 'not_saved', __( 'The user could not be saved.', 'buildwire' ) );
				}
				wp_new_user_notification( $id, null, 'user' );
				return array(
					'ok'      => true,
					'user_id' => (int) $id,
					'note'    => 'The user got an email to set their password.',
				);
			},
			$cap( 'create_users' )
		);

		$r::add(
			'users',
			'admin',
			'update-user',
			__( 'Users: update profile', 'buildwire' ),
			'Change a user\'s display name, first and last name, website or bio. Email and password are not changed here.',
			array_merge(
				$uid,
				array(
					'name'       => $r::str( 'Display name.' ),
					'first_name' => $r::str( 'First name.' ),
					'last_name'  => $r::str( 'Last name.' ),
					'url'        => $r::str( 'Website.' ),
					'bio'        => $r::str( 'Biographical info.' ),
				)
			),
			array( 'user_id' ),
			static function ( $a ) {
				$f = array( 'ID' => (int) $a['user_id'] );
				foreach ( array( 'name' => 'display_name', 'first_name' => 'first_name', 'last_name' => 'last_name', 'url' => 'user_url', 'bio' => 'description' ) as $in => $col ) {
					if ( isset( $a[ $in ] ) ) {
						$f[ $col ] = 'url' === $in ? esc_url_raw( (string) $a[ $in ] ) : sanitize_text_field( (string) $a[ $in ] );
					}
				}
				$id = wp_update_user( $f );
				return is_wp_error( $id ) ? $id : array( 'ok' => true );
			},
			static function ( $a ) use ( $user_ok ) {
				$ok = $user_ok( $a );
				return is_wp_error( $ok ) ? $ok : ( current_user_can( 'edit_user', (int) $a['user_id'] ) ? true : BuildWire_Util::error( 'forbidden', __( 'The connected user cannot edit that user.', 'buildwire' ) ) );
			}
		);

		$r::add(
			'users',
			'admin',
			'set-user-role',
			__( 'Users: change role', 'buildwire' ),
			'Give a user a different role. Making someone an administrator is not allowed here.',
			array_merge( $uid, array( 'role' => $r::str( 'Role slug.' ) ) ),
			array( 'user_id', 'role' ),
			static function ( $a ) use ( $self_guard, $role_ok ) {
				$g = $self_guard( $a['user_id'] );
				if ( is_wp_error( $g ) ) {
					return $g;
				}
				$role = sanitize_key( (string) $a['role'] );
				if ( 'administrator' === $role || ! $role_ok( $role ) ) {
					return BuildWire_Util::error( 'bad_role', __( 'Pick an existing role other than administrator.', 'buildwire' ) );
				}
				$u = get_userdata( (int) $a['user_id'] );
				$u->set_role( $role );
				return array(
					'ok'    => true,
					'roles' => $u->roles,
				);
			},
			$cap( 'promote_users' )
		);

		$r::add(
			'users',
			'destructive',
			'delete-user',
			__( 'Users: delete', 'buildwire' ),
			'Delete a user. Their posts must go to another user (reassign_to). Cannot be undone.',
			array_merge(
				$uid,
				array(
					'reassign_to' => $r::int( 'User who gets their content.' ),
					'confirm'     => $r::bool( 'Must be true.' ),
				)
			),
			array( 'user_id', 'reassign_to', 'confirm' ),
			static function ( $a ) use ( $self_guard ) {
				$g = $self_guard( $a['user_id'] );
				if ( is_wp_error( $g ) ) {
					return $g;
				}
				if ( ! BuildWire_Auth::profile_allows( 'admin' ) || empty( BuildWire_Gate::safety()['admin_tools'] ) ) {
					return BuildWire_Util::error( 'admin_off', __( 'Deleting users needs a Site admin key with admin tools on.', 'buildwire' ) );
				}
				if ( user_can( (int) $a['user_id'], 'manage_options' ) ) {
					return BuildWire_Util::error( 'admin_user', __( 'Administrators cannot be deleted here. Use wp-admin.', 'buildwire' ) );
				}
				if ( ! get_userdata( (int) $a['reassign_to'] ) || (int) $a['reassign_to'] === (int) $a['user_id'] ) {
					return BuildWire_Util::error( 'bad_reassign', __( 'reassign_to must be another existing user.', 'buildwire' ) );
				}
				require_once ABSPATH . 'wp-admin/includes/user.php';
				return wp_delete_user( (int) $a['user_id'], (int) $a['reassign_to'] ) ? array( 'ok' => true ) : BuildWire_Util::error( 'delete_failed', __( 'Could not delete the user.', 'buildwire' ) );
			},
			$cap( 'delete_users' )
		);

		$r::add(
			'users',
			'admin',
			'list-roles',
			__( 'Users: list roles', 'buildwire' ),
			'Roles with how many users each has and how many capabilities.',
			array(),
			array(),
			static function () {
				$counts = count_users();
				$out    = array();
				foreach ( wp_roles()->roles as $slug => $role ) {
					$out[ $slug ] = array(
						'name'         => $role['name'],
						'users'        => isset( $counts['avail_roles'][ $slug ] ) ? (int) $counts['avail_roles'][ $slug ] : 0,
						'capabilities' => count( array_filter( (array) $role['capabilities'] ) ),
					);
				}
				return array( 'roles' => $out );
			},
			$cap( 'list_users' )
		);

		$r::add(
			'users',
			'admin',
			'get-role',
			__( 'Users: read a role', 'buildwire' ),
			'A role\'s capabilities.',
			array( 'role' => $r::str( 'Role slug.' ) ),
			array( 'role' ),
			static function ( $a ) {
				$role = get_role( sanitize_key( (string) $a['role'] ) );
				return $role ? array(
					'role'         => $role->name,
					'capabilities' => array_keys( array_filter( (array) $role->capabilities ) ),
				) : BuildWire_Util::error( 'not_found', __( 'No role with that slug.', 'buildwire' ) );
			},
			$cap( 'list_users' )
		);

		$r::add(
			'users',
			'admin',
			'create-role',
			__( 'Users: create a role', 'buildwire' ),
			'Create a role by copying an existing role\'s capabilities (administrator cannot be copied).',
			array(
				'role'      => $r::str( 'New role slug.' ),
				'name'      => $r::str( 'Display name.' ),
				'copy_from' => $r::str( 'Role to copy, default subscriber.' ),
			),
			array( 'role', 'name' ),
			static function ( $a ) {
				$from = get_role( isset( $a['copy_from'] ) ? sanitize_key( (string) $a['copy_from'] ) : 'subscriber' );
				if ( ! $from || 'administrator' === $from->name ) {
					return BuildWire_Util::error( 'bad_source', __( 'Copy from an existing role other than administrator.', 'buildwire' ) );
				}
				$new = add_role( sanitize_key( (string) $a['role'] ), sanitize_text_field( (string) $a['name'] ), (array) $from->capabilities );
				return $new ? array( 'ok' => true ) : BuildWire_Util::error( 'exists', __( 'A role with that slug already exists.', 'buildwire' ) );
			},
			$cap( 'promote_users' )
		);

		$r::add(
			'users',
			'destructive',
			'delete-role',
			__( 'Users: delete a role', 'buildwire' ),
			'Delete a custom role that no user has. Default roles cannot be deleted.',
			array(
				'role'    => $r::str( 'Role slug.' ),
				'confirm' => $r::bool( 'Must be true.' ),
			),
			array( 'role', 'confirm' ),
			static function ( $a ) {
				$slug = sanitize_key( (string) $a['role'] );
				if ( in_array( $slug, array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ), true ) ) {
					return BuildWire_Util::error( 'core_role', __( 'Default roles cannot be deleted.', 'buildwire' ) );
				}
				$counts = count_users();
				if ( ! empty( $counts['avail_roles'][ $slug ] ) ) {
					return BuildWire_Util::error( 'in_use', __( 'Users still have this role. Move them first.', 'buildwire' ) );
				}
				remove_role( $slug );
				return array( 'ok' => true );
			},
			$cap( 'promote_users' )
		);

		$dangerous = array( 'manage_options', 'install_plugins', 'activate_plugins', 'edit_plugins', 'edit_themes', 'install_themes', 'update_core', 'unfiltered_html', 'unfiltered_upload', 'edit_users', 'delete_users', 'create_users', 'promote_users', 'delete_plugins', 'delete_themes', 'switch_themes', 'edit_files', 'import', 'export' );
		foreach ( array( 'add-cap' => true, 'remove-cap' => false ) as $slug => $grant ) {
			$r::add(
				'users',
				'admin',
				$slug,
				$grant ? __( 'Users: grant a capability to a role', 'buildwire' ) : __( 'Users: take a capability from a role', 'buildwire' ),
				$grant ? 'Give a role one capability. Powerful capabilities (managing options, plugins, themes, users, unfiltered HTML) cannot be granted here.' : 'Remove one capability from a role (not from administrator).',
				array(
					'role'       => $r::str( 'Role slug.' ),
					'capability' => $r::str( 'Capability.' ),
				),
				array( 'role', 'capability' ),
				static function ( $a ) use ( $grant, $dangerous ) {
					$role = get_role( sanitize_key( (string) $a['role'] ) );
					$cap  = sanitize_key( (string) $a['capability'] );
					if ( ! $role || 'administrator' === $role->name ) {
						return BuildWire_Util::error( 'bad_role', __( 'Pick an existing role other than administrator.', 'buildwire' ) );
					}
					if ( $grant && in_array( $cap, $dangerous, true ) ) {
						return BuildWire_Util::error( 'dangerous_cap', __( 'That capability is too powerful to grant here. Use wp-admin or a role editor.', 'buildwire' ) );
					}
					if ( $grant ) {
						$role->add_cap( $cap );
					} else {
						$role->remove_cap( $cap );
					}
					return array( 'ok' => true );
				},
				$cap( 'promote_users' )
			);
		}

		$r::add(
			'users',
			'admin',
			'user-capabilities',
			__( 'Users: what a user can do', 'buildwire' ),
			'Every capability one user has, from their roles and any extra grants.',
			$uid,
			array( 'user_id' ),
			static function ( $a ) {
				$u = get_userdata( (int) $a['user_id'] );
				return $u ? array( 'capabilities' => array_keys( array_filter( (array) $u->allcaps ) ) ) : BuildWire_Util::error( 'not_found', __( 'No user with that id.', 'buildwire' ) );
			},
			$cap( 'list_users' )
		);

		$r::add(
			'users',
			'admin',
			'send-password-reset',
			__( 'Users: send a password reset email', 'buildwire' ),
			'Email a user a link to choose a new password. BuildWire never sees or sets passwords.',
			$uid,
			array( 'user_id' ),
			static function ( $a ) use ( $self_guard ) {
				$g = $self_guard( $a['user_id'] );
				if ( is_wp_error( $g ) ) {
					return $g;
				}
				$u   = get_userdata( (int) $a['user_id'] );
				$res = retrieve_password( $u->user_login );
				return is_wp_error( $res ) ? $res : array( 'ok' => true );
			},
			$cap( 'edit_users' )
		);

		$r::add(
			'users',
			'admin',
			'list-sessions',
			__( 'Users: logged-in sessions', 'buildwire' ),
			'How many devices a user is logged in on, with last login times (no tokens are shown).',
			$uid,
			array( 'user_id' ),
			static function ( $a ) {
				$out = array();
				foreach ( WP_Session_Tokens::get_instance( (int) $a['user_id'] )->get_all() as $s ) {
					$out[] = array(
						'login'   => isset( $s['login'] ) ? gmdate( 'Y-m-d H:i', (int) $s['login'] ) : '',
						'expires' => isset( $s['expiration'] ) ? gmdate( 'Y-m-d H:i', (int) $s['expiration'] ) : '',
						'browser' => isset( $s['ua'] ) ? wp_html_excerpt( (string) $s['ua'], 60, '...' ) : '',
					);
				}
				return array( 'sessions' => $out );
			},
			$cap( 'edit_users' )
		);

		$r::add(
			'users',
			'admin',
			'destroy-sessions',
			__( 'Users: log out everywhere', 'buildwire' ),
			'Log a user out on every device (they must log in again).',
			$uid,
			array( 'user_id' ),
			static function ( $a ) use ( $self_guard ) {
				$g = $self_guard( $a['user_id'] );
				if ( is_wp_error( $g ) ) {
					return $g;
				}
				WP_Session_Tokens::get_instance( (int) $a['user_id'] )->destroy_all();
				return array( 'ok' => true );
			},
			$cap( 'edit_users' )
		);

		$r::add(
			'users',
			'admin',
			'list-app-passwords',
			__( 'Users: application passwords', 'buildwire' ),
			'Names, creation and last-used dates of a user\'s Application Passwords (the passwords themselves are never shown).',
			$uid,
			array( 'user_id' ),
			static function ( $a ) {
				$out = array();
				foreach ( WP_Application_Passwords::get_user_application_passwords( (int) $a['user_id'] ) as $p ) {
					$out[] = array(
						'uuid'      => $p['uuid'],
						'name'      => $p['name'],
						'created'   => gmdate( 'Y-m-d', (int) $p['created'] ),
						'last_used' => $p['last_used'] ? gmdate( 'Y-m-d', (int) $p['last_used'] ) : null,
					);
				}
				return array( 'app_passwords' => $out );
			},
			$cap( 'edit_users' )
		);

		$r::add(
			'users',
			'admin',
			'revoke-app-password',
			__( 'Users: revoke an application password', 'buildwire' ),
			'Revoke one Application Password by its uuid, so whatever uses it stops working.',
			array_merge( $uid, array( 'uuid' => $r::str( 'uuid from list-app-passwords.' ) ) ),
			array( 'user_id', 'uuid' ),
			static function ( $a ) {
				$res = WP_Application_Passwords::delete_application_password( (int) $a['user_id'], (string) $a['uuid'] );
				return is_wp_error( $res ) ? $res : array( 'ok' => true );
			},
			$cap( 'edit_users' )
		);
	}

	/**
	 * Options that must never be read in full or written by an AI client.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	public static function secret_option( $name ) {
		$name = strtolower( (string) $name );
		if ( in_array( $name, array( 'siteurl', 'home', 'admin_email', 'new_admin_email', 'users_can_register', 'default_role', 'active_plugins', 'template', 'stylesheet', 'buildwire_keys', 'buildwire_safety', 'buildwire_oauth_clients', 'auth_key', 'secure_auth_key', 'logged_in_key', 'nonce_key', 'cron', 'recently_activated', 'wp_user_roles', 'mailserver_pass', 'mailserver_login' ), true ) ) {
			return true;
		}
		return (bool) preg_match( '/(key|secret|token|pass|license|licence|salt|auth|credential|api_|_api|private)/', $name ) || 0 === strpos( $name, '_transient' ) || 0 === strpos( $name, '_site_transient' );
	}

	/**
	 * WordPress settings (admin).
	 */
	private static function settings() {
		$r      = 'BuildWire_Reg';
		$admin  = $r::cap( 'manage_options' );
		$groups = array(
			'general'    => array( __( 'General', 'buildwire' ), array( 'blogname' => 'text', 'blogdescription' => 'text', 'timezone_string' => 'timezone', 'date_format' => 'text', 'time_format' => 'text', 'start_of_week' => 'int', 'WPLANG' => 'text' ) ),
			'reading'    => array( __( 'Reading', 'buildwire' ), array( 'show_on_front' => array( 'posts', 'page' ), 'page_on_front' => 'page', 'page_for_posts' => 'page', 'posts_per_page' => 'int', 'blog_public' => 'bool' ) ),
			'discussion' => array( __( 'Discussion', 'buildwire' ), array( 'default_comment_status' => array( 'open', 'closed' ), 'comment_moderation' => 'bool', 'comment_registration' => 'bool', 'comments_notify' => 'bool', 'moderation_notify' => 'bool', 'close_comments_for_old_posts' => 'bool', 'close_comments_days_old' => 'int', 'thread_comments' => 'bool', 'show_avatars' => 'bool' ) ),
			'media'      => array( __( 'Media', 'buildwire' ), array( 'thumbnail_size_w' => 'int', 'thumbnail_size_h' => 'int', 'medium_size_w' => 'int', 'medium_size_h' => 'int', 'large_size_w' => 'int', 'large_size_h' => 'int', 'uploads_use_yearmonth_folders' => 'bool' ) ),
		);
		$clean = static function ( $type, $value ) {
			if ( is_array( $type ) ) {
				return in_array( (string) $value, $type, true ) ? (string) $value : null;
			}
			switch ( $type ) {
				case 'int':
					return max( 0, (int) $value );
				case 'bool':
					return $value && 'false' !== $value && '0' !== (string) $value ? 1 : 0;
				case 'page':
					return 0 === (int) $value || 'page' === get_post_type( (int) $value ) ? (int) $value : null;
				case 'timezone':
					return in_array( (string) $value, timezone_identifiers_list(), true ) ? (string) $value : null;
				default:
					return sanitize_text_field( (string) $value );
			}
		};
		foreach ( $groups as $group => $def ) {
			$fields = $def[1];
			$suffix = 'media' === $group ? '-settings' : '';
			$r::add(
				'settings',
				'admin',
				'get-' . $group . $suffix,
				/* translators: %s: settings group. */
				sprintf( __( 'Settings: read %s', 'buildwire' ), $def[0] ),
				'The ' . $group . ' settings.',
				array(),
				array(),
				static function () use ( $fields ) {
					$out = array();
					foreach ( array_keys( $fields ) as $k ) {
						$out[ $k ] = get_option( $k );
					}
					return array( 'settings' => $out );
				},
				$admin
			);
			$props = array();
			foreach ( $fields as $k => $type ) {
				$props[ $k ] = is_array( $type ) ? $r::str( implode( ' or ', $type ) ) : ( 'bool' === $type ? $r::bool( $k ) : ( in_array( $type, array( 'int', 'page' ), true ) ? $r::int( $k ) : $r::str( $k ) ) );
			}
			$r::add(
				'settings',
				'admin',
				'set-' . $group . $suffix,
				/* translators: %s: settings group. */
				sprintf( __( 'Settings: change %s', 'buildwire' ), $def[0] ),
				'Change ' . $group . ' settings. Only the listed fields can be set; the previous values are returned so they can be put back.',
				$props,
				array(),
				static function ( $a ) use ( $fields, $clean ) {
					$changed = array();
					$bad     = array();
					foreach ( $fields as $k => $type ) {
						if ( ! array_key_exists( $k, $a ) ) {
							continue;
						}
						$v = $clean( $type, $a[ $k ] );
						if ( null === $v ) {
							$bad[] = $k;
							continue;
						}
						$changed[ $k ] = array( 'before' => get_option( $k ) );
						update_option( $k, $v );
						$changed[ $k ]['after'] = get_option( $k );
					}
					if ( $bad && ! $changed ) {
						return BuildWire_Util::error( 'invalid_settings', __( 'None of the values were valid.', 'buildwire' ), array( 'invalid' => $bad ) );
					}
					return array(
						'ok'      => ! $bad,
						'changed' => $changed,
						'invalid' => $bad,
					);
				},
				$admin
			);
		}

		$r::add(
			'settings',
			'admin',
			'get-permalinks',
			__( 'Settings: read permalinks', 'buildwire' ),
			'The permalink structure and category and tag bases.',
			array(),
			array(),
			static function () {
				return array(
					'structure'     => get_option( 'permalink_structure' ),
					'category_base' => get_option( 'category_base' ),
					'tag_base'      => get_option( 'tag_base' ),
				);
			},
			$admin
		);

		$r::add(
			'settings',
			'admin',
			'set-permalinks',
			__( 'Settings: change permalinks', 'buildwire' ),
			'Change the permalink structure (e.g. /%postname%/). This changes every URL on the site: old links may break without redirects.',
			array( 'structure' => $r::str( 'Structure with tags like %postname%.' ) ),
			array( 'structure' ),
			static function ( $a ) {
				$s = (string) $a['structure'];
				if ( '' !== $s && ( 0 !== strpos( $s, '/' ) || ! preg_match( '/%(postname|post_id)%/', $s ) || preg_match( '/[^a-z0-9%_\/-]/i', $s ) ) ) {
					return BuildWire_Util::error( 'bad_structure', __( 'Use a structure such as /%postname%/ that contains %postname% or %post_id%.', 'buildwire' ) );
				}
				$before = get_option( 'permalink_structure' );
				global $wp_rewrite;
				$wp_rewrite->set_permalink_structure( $s );
				flush_rewrite_rules();
				return array(
					'ok'     => true,
					'before' => $before,
					'after'  => $s,
				);
			},
			$admin
		);

		$r::add(
			'settings',
			'admin',
			'get-option',
			__( 'Settings: read an option', 'buildwire' ),
			'Read one option. Keys, secrets, tokens and licences are never shown.',
			array( 'name' => $r::str( 'Option name.' ) ),
			array( 'name' ),
			static function ( $a ) {
				$name = (string) $a['name'];
				if ( self::secret_option( $name ) ) {
					return BuildWire_Util::error( 'secret_option', __( 'That option may hold secrets, so BuildWire does not read it.', 'buildwire' ) );
				}
				return array(
					'name'  => $name,
					'value' => get_option( $name, null ),
				);
			},
			$admin
		);

		$r::add(
			'settings',
			'admin',
			'set-option',
			__( 'Settings: change an option', 'buildwire' ),
			'Change one plain option (text, number or true/false). Site address, admin email, roles, active plugins, keys, secrets and licences are blocked. The previous value is returned.',
			array(
				'name'  => $r::str( 'Option name.' ),
				'value' => $r::str( 'New value.' ),
			),
			array( 'name', 'value' ),
			static function ( $a ) {
				$name = (string) $a['name'];
				$cur  = get_option( $name, null );
				if ( self::secret_option( $name ) || 0 === strpos( $name, 'buildwire' ) ) {
					return BuildWire_Util::error( 'protected_option', __( 'That option is protected.', 'buildwire' ) );
				}
				if ( is_array( $cur ) || is_object( $cur ) ) {
					return BuildWire_Util::error( 'complex_option', __( 'That option holds structured data. Change it from its own settings screen.', 'buildwire' ) );
				}
				$value = is_numeric( $a['value'] ) ? $a['value'] + 0 : sanitize_text_field( (string) $a['value'] );
				update_option( $name, $value );
				return array(
					'ok'     => true,
					'before' => $cur,
					'after'  => get_option( $name ),
				);
			},
			$admin
		);

		$r::add(
			'settings',
			'admin',
			'list-options',
			__( 'Settings: list options', 'buildwire' ),
			'Option names matching a prefix or text, with their sizes and whether they autoload. Secret options are listed without values.',
			array( 'search' => $r::str( 'Text in the option name.' ) ),
			array( 'search' ),
			static function ( $a ) {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- option name search.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS bytes, autoload FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name LIMIT 200", '%' . $wpdb->esc_like( (string) $a['search'] ) . '%' ), ARRAY_A );
				foreach ( (array) $rows as $i => $row ) {
					$rows[ $i ]['secret'] = self::secret_option( $row['option_name'] );
				}
				return array( 'options' => $rows );
			},
			$admin
		);

		$r::add(
			'settings',
			'admin',
			'autoload-report',
			__( 'Settings: autoloaded options', 'buildwire' ),
			'Total size of options loaded on every page, and the 20 largest. Large autoload slows every request.',
			array(),
			array(),
			static function () {
				global $wpdb;
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- diagnostics.
				$total = (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto-on','auto')" );
				$top   = $wpdb->get_results( "SELECT option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto-on','auto') ORDER BY bytes DESC LIMIT 20", ARRAY_A );
				// phpcs:enable
				return array(
					'total'   => size_format( $total ),
					'largest' => $top,
					'note'    => $total > 800 * 1024 ? 'Over 800 KB autoloads on every page; consider cleaning up.' : 'Healthy.',
				);
			},
			$admin
		);

		$r::add(
			'settings',
			'admin',
			'where-is-setting',
			__( 'Settings: find where a setting lives', 'buildwire' ),
			'Which wp-admin screen holds a setting (for example "tagline" or "posts per page"), so you can point the user there.',
			array( 'query' => $r::str( 'What the user is looking for.' ) ),
			array( 'query' ),
			static function ( $a ) {
				$map = array(
					'site title|tagline|timezone|date format|language|admin email|site address' => 'options-general.php',
					'homepage|posts page|posts per page|search engine|discourage' => 'options-reading.php',
					'comment|avatar|moderation|discussion|pingback' => 'options-discussion.php',
					'thumbnail|image size|media|uploads' => 'options-media.php',
					'permalink|url structure|slug base' => 'options-permalink.php',
					'privacy policy' => 'options-privacy.php',
					'menu' => 'nav-menus.php',
					'widget|sidebar' => 'widgets.php',
					'logo|site icon|favicon|colors|header image|customize' => 'customize.php',
					'template|template part|global styles|site editor' => 'site-editor.php',
					'user|role' => 'users.php',
					'plugin' => 'plugins.php',
					'theme' => 'themes.php',
					'buildwire|ai client|mcp' => 'admin.php?page=buildwire',
				);
				$q   = strtolower( (string) $a['query'] );
				$hit = array();
				foreach ( $map as $words => $screen ) {
					foreach ( explode( '|', $words ) as $w ) {
						if ( false !== strpos( $q, $w ) || false !== strpos( $w, $q ) ) {
							$hit[ $screen ] = admin_url( $screen );
						}
					}
				}
				return array( 'screens' => $hit ? $hit : array( 'search' => admin_url( 'admin.php?page=buildwire' ) ) );
			},
			$r::can_read()
		);
	}

	/**
	 * Admin screens.
	 */
	private static function screens() {
		$r = 'BuildWire_Reg';

		$r::add(
			'admin-screens',
			'read',
			'list-admin-menu',
			__( 'Admin: wp-admin menu', 'buildwire' ),
			'The wp-admin menu as the connected user sees it, with links.',
			array(),
			array(),
			static function () {
				global $menu, $submenu;
				if ( empty( $menu ) ) {
					require_once ABSPATH . 'wp-admin/includes/admin.php';
					set_current_screen( 'dashboard' );
					require ABSPATH . 'wp-admin/menu.php';
				}
				$out = array();
				foreach ( (array) $menu as $m ) {
					if ( empty( $m[0] ) || ! current_user_can( $m[1] ) ) {
						continue;
					}
					$kids = array();
					foreach ( isset( $submenu[ $m[2] ] ) ? (array) $submenu[ $m[2] ] : array() as $s ) {
						if ( current_user_can( $s[1] ) ) {
							$kids[] = trim( wp_strip_all_tags( $s[0] ) );
						}
					}
					$out[] = array(
						'title'    => trim( wp_strip_all_tags( preg_replace( '/<span.*<\/span>/', '', $m[0] ) ) ),
						'slug'     => $m[2],
						'children' => $kids,
					);
				}
				return array( 'menu' => $out );
			},
			$r::can_read()
		);

		$r::add(
			'admin-screens',
			'read',
			'find-screen-for-setting',
			__( 'Admin: find a screen', 'buildwire' ),
			'The wp-admin screen for a task such as "change the logo" or "approve comments".',
			array( 'task' => $r::str( 'What the user wants to do.' ) ),
			array( 'task' ),
			static function ( $a ) {
				$ability = wp_get_ability( 'buildwire/where-is-setting' );
				return $ability ? $ability->execute( array( 'query' => (string) $a['task'] ) ) : BuildWire_Util::error( 'unavailable', __( 'Not available.', 'buildwire' ) );
			},
			$r::can_read()
		);

		$r::add(
			'admin-screens',
			'read',
			'list-dashboard-widgets',
			__( 'Admin: dashboard widgets', 'buildwire' ),
			'Boxes registered on the wp-admin Dashboard.',
			array(),
			array(),
			static function () {
				global $wp_meta_boxes;
				if ( empty( $wp_meta_boxes['dashboard'] ) ) {
					require_once ABSPATH . 'wp-admin/includes/admin.php';
					require_once ABSPATH . 'wp-admin/includes/dashboard.php';
					set_current_screen( 'dashboard' );
					wp_dashboard_setup();
				}
				$out = array();
				foreach ( (array) ( isset( $wp_meta_boxes['dashboard'] ) ? $wp_meta_boxes['dashboard'] : array() ) as $context => $prios ) {
					foreach ( (array) $prios as $boxes ) {
						foreach ( (array) $boxes as $id => $box ) {
							if ( $box ) {
								$out[ $id ] = array(
									'title'   => wp_strip_all_tags( (string) $box['title'] ),
									'context' => $context,
								);
							}
						}
					}
				}
				return array( 'widgets' => $out );
			},
			$r::can_read()
		);

		$r::add(
			'admin-screens',
			'read',
			'admin-url-for',
			__( 'Admin: link to a screen', 'buildwire' ),
			'A wp-admin link for editing a post, a user, a term, or a named screen.',
			array(
				'kind' => $r::str( 'post, user, term or screen.', array( 'post', 'user', 'term', 'screen' ) ),
				'id'   => $r::int( 'Id for post, user or term.' ),
				'page' => $r::str( 'Screen file for kind screen, e.g. options-general.php.' ),
			),
			array( 'kind' ),
			static function ( $a ) {
				$id = isset( $a['id'] ) ? (int) $a['id'] : 0;
				switch ( $a['kind'] ) {
					case 'post':
						return array( 'url' => get_edit_post_link( $id, 'raw' ) );
					case 'user':
						return array( 'url' => get_edit_user_link( $id ) );
					case 'term':
						$t = get_term( $id );
						return array( 'url' => $t && ! is_wp_error( $t ) ? get_edit_term_link( $t ) : null );
					default:
						$page = preg_replace( '/[^a-z0-9._?=&-]/i', '', isset( $a['page'] ) ? (string) $a['page'] : 'index.php' );
						return array( 'url' => admin_url( $page ) );
				}
			},
			$r::can_read()
		);

		$r::add(
			'admin-screens',
			'read',
			'list-admin-notices',
			__( 'Admin: health summary', 'buildwire' ),
			'Things wp-admin would flag: pending updates, comments waiting, Site Health issues and drafts.',
			array(),
			array(),
			static function () {
				$updates  = function_exists( 'wp_get_update_data' ) ? wp_get_update_data() : array( 'counts' => array() );
				$comments = (array) wp_count_comments();
				$health   = get_transient( 'health-check-site-status-result' );
				return array(
					'updates'          => isset( $updates['counts'] ) ? $updates['counts'] : array(),
					'pending_comments' => isset( $comments['moderated'] ) ? (int) $comments['moderated'] : 0,
					'site_health'      => $health ? json_decode( (string) $health, true ) : null,
					'drafts'           => (int) wp_count_posts( 'post' )->draft + (int) wp_count_posts( 'page' )->draft,
				);
			},
			$r::can_read()
		);
	}
}
