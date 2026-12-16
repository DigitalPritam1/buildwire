<?php
/**
 * Site administration: plugins, themes, updates, cache and cron.
 *
 * Every tool here carries the "admin" risk (or destructive inside an admin toolset), so it needs
 * a Site admin key, an administrator and the "Allow admin tools" switch. Plugins and themes are
 * installed only from WordPress.org.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin toolsets, part one.
 */
final class BuildWire_Ab_Admin {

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
		self::plugins();
		self::themes();
		self::updates();
		self::cache();
		self::cron();
	}

	/**
	 * Load the admin includes upgrade tools need.
	 */
	public static function load_admin() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/theme-install.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
	}

	/**
	 * Can this site change files from the dashboard.
	 *
	 * @param string $context Context.
	 * @return true|WP_Error
	 */
	public static function file_mods( $context ) {
		if ( ! wp_is_file_mod_allowed( $context ) ) {
			return BuildWire_Util::error( 'file_mods_off', __( 'This site does not allow installing or updating from the dashboard (DISALLOW_FILE_MODS).', 'buildwire' ) );
		}
		self::load_admin();
		if ( 'direct' !== get_filesystem_method() ) {
			return BuildWire_Util::error( 'needs_ftp', __( 'This host asks for FTP details to change files, so it cannot be done remotely. Do it in wp-admin.', 'buildwire' ) );
		}
		return true;
	}

	/**
	 * Only allow download links from WordPress.org.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function from_wporg( $url ) {
		$host = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
		return 'downloads.wordpress.org' === $host && 'https' === wp_parse_url( (string) $url, PHP_URL_SCHEME );
	}

	/**
	 * Run an upgrader and collect its messages.
	 *
	 * @param string   $kind     plugin or theme.
	 * @param callable $callback Receives the upgrader, returns its result.
	 * @return array|WP_Error
	 */
	private static function upgrade( $kind, callable $callback ) {
		self::load_admin();
		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = 'theme' === $kind ? new Theme_Upgrader( $skin ) : new Plugin_Upgrader( $skin );
		$result   = call_user_func( $callback, $upgrader );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $skin->get_errors()->has_errors() ) {
			return $skin->get_errors();
		}
		if ( false === $result || null === $result ) {
			return BuildWire_Util::error( 'upgrade_failed', __( 'WordPress could not complete it. Check the site in wp-admin.', 'buildwire' ) );
		}
		return array( 'ok' => true );
	}

	/**
	 * Plugin file for a slug or file.
	 *
	 * @param string $id Slug or plugin file.
	 * @return string Empty when not installed.
	 */
	public static function plugin_file( $id ) {
		self::load_admin();
		$id = (string) $id;
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( $file === $id || 0 === strpos( $file, $id . '/' ) || $file === $id . '.php' ) {
				return $file;
			}
		}
		return '';
	}

	/**
	 * Plugins.
	 */
	private static function plugins() {
		$r    = 'BuildWire_Reg';
		$slug = array( 'plugin' => $r::str( 'Plugin slug (as on WordPress.org) or plugin file.' ) );
		$need = static function ( $cap ) use ( $r ) {
			return $r::cap( $cap );
		};
		$self_guard = static function ( $file ) {
			return plugin_basename( BUILDWIRE_FILE ) === $file ? BuildWire_Util::error( 'self', __( 'BuildWire cannot change itself. Do that in wp-admin.', 'buildwire' ) ) : true;
		};

		$r::add(
			'plugins',
			'admin',
			'list-plugins',
			__( 'Plugins: list installed', 'buildwire' ),
			'Installed plugins with version, active state, auto-updates and whether an update is waiting.',
			array(),
			array(),
			static function () {
				self::load_admin();
				$updates = get_site_transient( 'update_plugins' );
				$auto    = (array) get_site_option( 'auto_update_plugins', array() );
				$out     = array();
				foreach ( get_plugins() as $file => $p ) {
					$out[] = array(
						'file'        => $file,
						'name'        => $p['Name'],
						'version'     => $p['Version'],
						'active'      => is_plugin_active( $file ),
						'auto_update' => in_array( $file, $auto, true ),
						'update'      => isset( $updates->response[ $file ] ) ? $updates->response[ $file ]->new_version : null,
					);
				}
				return array( 'plugins' => $out );
			},
			$need( 'activate_plugins' )
		);

		$r::add(
			'plugins',
			'admin',
			'plugin-info',
			__( 'Plugins: details', 'buildwire' ),
			'Details of an installed plugin: author, description, requirements and its WordPress.org page.',
			$slug,
			array( 'plugin' ),
			static function ( $a ) {
				$file = self::plugin_file( (string) $a['plugin'] );
				if ( '' === $file ) {
					return BuildWire_Util::error( 'not_installed', __( 'That plugin is not installed.', 'buildwire' ) );
				}
				$p = get_plugins()[ $file ];
				return array(
					'file'        => $file,
					'name'        => $p['Name'],
					'version'     => $p['Version'],
					'author'      => wp_strip_all_tags( $p['Author'] ),
					'description' => wp_strip_all_tags( $p['Description'] ),
					'requires_wp' => $p['RequiresWP'],
					'requires_php' => $p['RequiresPHP'],
					'active'      => is_plugin_active( $file ),
				);
			},
			$need( 'activate_plugins' )
		);

		$r::add(
			'plugins',
			'admin',
			'search-wporg-plugins',
			__( 'Plugins: search WordPress.org', 'buildwire' ),
			'Search the WordPress.org plugin directory (this calls api.wordpress.org, like the Add Plugins screen).',
			array( 'search' => $r::str( 'Search words.' ) ),
			array( 'search' ),
			static function ( $a ) {
				self::load_admin();
				$res = plugins_api(
					'query_plugins',
					array(
						'search'   => sanitize_text_field( (string) $a['search'] ),
						'per_page' => 12,
						'fields'   => array( 'short_description' => true, 'active_installs' => true, 'rating' => true, 'icons' => false ),
					)
				);
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$out = array();
				foreach ( $res->plugins as $p ) {
					$p     = (array) $p;
					$out[] = array(
						'slug'     => $p['slug'],
						'name'     => html_entity_decode( $p['name'] ),
						'installs' => $p['active_installs'],
						'rating'   => $p['rating'],
						'about'    => isset( $p['short_description'] ) ? wp_strip_all_tags( $p['short_description'] ) : '',
					);
				}
				return array( 'plugins' => $out );
			},
			$need( 'install_plugins' )
		);

		$r::add(
			'plugins',
			'admin',
			'install-plugin',
			__( 'Plugins: install from WordPress.org', 'buildwire' ),
			'Install a plugin from the WordPress.org directory by slug. It stays inactive until activate-plugin. Only WordPress.org downloads are accepted.',
			array_merge( $slug, array( 'activate' => $r::bool( 'Activate after installing.' ) ) ),
			array( 'plugin' ),
			static function ( $a ) {
				$ok = self::file_mods( 'capability_update_core' );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$slug = sanitize_key( (string) $a['plugin'] );
				if ( self::plugin_file( $slug ) ) {
					return BuildWire_Util::error( 'installed', __( 'That plugin is already installed.', 'buildwire' ) );
				}
				$info = plugins_api( 'plugin_information', array( 'slug' => $slug, 'fields' => array( 'sections' => false ) ) );
				if ( is_wp_error( $info ) || empty( $info->download_link ) || ! self::from_wporg( $info->download_link ) ) {
					return BuildWire_Util::error( 'not_on_wporg', __( 'No plugin with that slug on WordPress.org.', 'buildwire' ) );
				}
				$res = self::upgrade(
					'plugin',
					static function ( $u ) use ( $info ) {
						return $u->install( $info->download_link );
					}
				);
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				wp_clean_plugins_cache();
				$file = self::plugin_file( $slug );
				if ( ! empty( $a['activate'] ) && $file ) {
					$act = activate_plugin( $file );
					if ( is_wp_error( $act ) ) {
						return $act;
					}
				}
				return array(
					'ok'      => true,
					'file'    => $file,
					'version' => $info->version,
					'active'  => $file ? is_plugin_active( $file ) : false,
				);
			},
			$need( 'install_plugins' )
		);

		foreach ( array( 'activate-plugin' => true, 'deactivate-plugin' => false ) as $name => $on ) {
			$r::add(
				'plugins',
				'admin',
				$name,
				$on ? __( 'Plugins: activate', 'buildwire' ) : __( 'Plugins: deactivate', 'buildwire' ),
				$on ? 'Activate an installed plugin. If it fails, WordPress keeps the site running and reports the error.' : 'Deactivate a plugin (its data stays).',
				$slug,
				array( 'plugin' ),
				static function ( $a ) use ( $on, $self_guard ) {
					$file = self::plugin_file( (string) $a['plugin'] );
					if ( '' === $file ) {
						return BuildWire_Util::error( 'not_installed', __( 'That plugin is not installed.', 'buildwire' ) );
					}
					$g = $self_guard( $file );
					if ( is_wp_error( $g ) ) {
						return $g;
					}
					if ( $on ) {
						$res = activate_plugin( $file );
						if ( is_wp_error( $res ) ) {
							return $res;
						}
					} else {
						deactivate_plugins( $file );
					}
					return array(
						'ok'     => true,
						'active' => is_plugin_active( $file ),
					);
				},
				$need( 'activate_plugins' )
			);
		}

		$r::add(
			'plugins',
			'admin',
			'update-plugin',
			__( 'Plugins: update', 'buildwire' ),
			'Update a plugin to the version WordPress.org offers. Check list-plugin-updates first; consider a backup.',
			$slug,
			array( 'plugin' ),
			static function ( $a ) use ( $self_guard ) {
				$ok = self::file_mods( 'capability_update_core' );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$file = self::plugin_file( (string) $a['plugin'] );
				$g    = '' === $file ? BuildWire_Util::error( 'not_installed', __( 'That plugin is not installed.', 'buildwire' ) ) : $self_guard( $file );
				if ( is_wp_error( $g ) ) {
					return $g;
				}
				wp_update_plugins();
				$updates = get_site_transient( 'update_plugins' );
				if ( empty( $updates->response[ $file ] ) || ! self::from_wporg( $updates->response[ $file ]->package ) ) {
					return BuildWire_Util::error( 'no_update', __( 'No WordPress.org update is waiting for that plugin.', 'buildwire' ) );
				}
				$before = get_plugins()[ $file ]['Version'];
				$res    = self::upgrade(
					'plugin',
					static function ( $u ) use ( $file ) {
						return $u->upgrade( $file );
					}
				);
				wp_clean_plugins_cache();
				return is_wp_error( $res ) ? $res : array(
					'ok'     => true,
					'before' => $before,
					'after'  => get_plugins()[ $file ]['Version'],
				);
			},
			$need( 'update_plugins' )
		);

		$r::add(
			'plugins',
			'admin',
			'rollback-plugin',
			__( 'Plugins: install an earlier version', 'buildwire' ),
			'Replace a plugin with an earlier version from WordPress.org (for example after a bad update). Only versions WordPress.org lists are accepted.',
			array_merge( $slug, array( 'version' => $r::str( 'Version, e.g. 2.4.1.' ) ) ),
			array( 'plugin', 'version' ),
			static function ( $a ) use ( $self_guard ) {
				$ok = self::file_mods( 'capability_update_core' );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$file = self::plugin_file( (string) $a['plugin'] );
				$g    = '' === $file ? BuildWire_Util::error( 'not_installed', __( 'That plugin is not installed.', 'buildwire' ) ) : $self_guard( $file );
				if ( is_wp_error( $g ) ) {
					return $g;
				}
				$slug = dirname( $file );
				$info = plugins_api( 'plugin_information', array( 'slug' => $slug, 'fields' => array( 'versions' => true, 'sections' => false ) ) );
				$ver  = (string) $a['version'];
				if ( is_wp_error( $info ) || empty( $info->versions[ $ver ] ) || ! self::from_wporg( $info->versions[ $ver ] ) ) {
					return BuildWire_Util::error( 'no_version', __( 'WordPress.org has no such version of this plugin.', 'buildwire' ) );
				}
				$active = is_plugin_active( $file );
				$link   = $info->versions[ $ver ];
				$res    = self::upgrade(
					'plugin',
					static function ( $u ) use ( $link ) {
						return $u->install( $link, array( 'overwrite_package' => true ) );
					}
				);
				wp_clean_plugins_cache();
				if ( $active && ! is_plugin_active( $file ) ) {
					activate_plugin( $file );
				}
				return is_wp_error( $res ) ? $res : array(
					'ok'      => true,
					'version' => get_plugins()[ $file ]['Version'],
				);
			},
			$need( 'update_plugins' )
		);

		$r::add(
			'plugins',
			'destructive',
			'delete-plugin',
			__( 'Plugins: delete', 'buildwire' ),
			'Delete an inactive plugin\'s files (its uninstall routine may remove its data too). Cannot be undone.',
			array_merge( $slug, array( 'confirm' => $r::bool( 'Must be true after the user agrees.' ) ) ),
			array( 'plugin', 'confirm' ),
			static function ( $a ) use ( $self_guard ) {
				$ok = self::file_mods( 'capability_update_core' );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$file = self::plugin_file( (string) $a['plugin'] );
				$g    = '' === $file ? BuildWire_Util::error( 'not_installed', __( 'That plugin is not installed.', 'buildwire' ) ) : $self_guard( $file );
				if ( is_wp_error( $g ) ) {
					return $g;
				}
				if ( is_plugin_active( $file ) ) {
					return BuildWire_Util::error( 'active', __( 'Deactivate the plugin first.', 'buildwire' ) );
				}
				$res = delete_plugins( array( $file ) );
				return is_wp_error( $res ) ? $res : array( 'ok' => (bool) $res );
			},
			$need( 'delete_plugins' )
		);

		$r::add(
			'plugins',
			'admin',
			'toggle-auto-update',
			__( 'Plugins: auto-updates on or off', 'buildwire' ),
			'Turn WordPress auto-updates on or off for one plugin.',
			array_merge( $slug, array( 'enabled' => $r::bool( 'On or off.' ) ) ),
			array( 'plugin', 'enabled' ),
			static function ( $a ) {
				$file = self::plugin_file( (string) $a['plugin'] );
				if ( '' === $file ) {
					return BuildWire_Util::error( 'not_installed', __( 'That plugin is not installed.', 'buildwire' ) );
				}
				$list = (array) get_site_option( 'auto_update_plugins', array() );
				$list = ! empty( $a['enabled'] ) ? array_values( array_unique( array_merge( $list, array( $file ) ) ) ) : array_values( array_diff( $list, array( $file ) ) );
				update_site_option( 'auto_update_plugins', $list );
				return array(
					'ok'          => true,
					'auto_update' => in_array( $file, $list, true ),
				);
			},
			$need( 'update_plugins' )
		);

		$r::add(
			'plugins',
			'admin',
			'list-plugin-updates',
			__( 'Plugins: waiting updates', 'buildwire' ),
			'Plugins with updates available, current and new versions, and whether the new version is tested with this WordPress.',
			array(),
			array(),
			static function () {
				self::load_admin();
				wp_update_plugins();
				$updates = get_site_transient( 'update_plugins' );
				$out     = array();
				foreach ( isset( $updates->response ) ? (array) $updates->response : array() as $file => $u ) {
					$all   = get_plugins();
					$out[] = array(
						'file'    => $file,
						'name'    => isset( $all[ $file ] ) ? $all[ $file ]['Name'] : $file,
						'current' => isset( $all[ $file ] ) ? $all[ $file ]['Version'] : '',
						'new'     => $u->new_version,
						'tested'  => isset( $u->tested ) ? $u->tested : null,
					);
				}
				return array( 'updates' => $out );
			},
			$need( 'update_plugins' )
		);

		$r::add(
			'plugins',
			'admin',
			'plugin-health',
			__( 'Plugins: health check', 'buildwire' ),
			'Plugins that are paused by recovery mode, need a newer PHP or WordPress, or were closed on WordPress.org (not checked: closed status needs the directory).',
			array(),
			array(),
			static function () {
				self::load_admin();
				$paused = function_exists( 'wp_paused_plugins' ) ? (array) wp_paused_plugins()->get_all() : array();
				$out    = array();
				foreach ( get_plugins() as $file => $p ) {
					$issues = array();
					if ( isset( $paused[ dirname( $file ) ] ) ) {
						$issues[] = 'paused after a fatal error';
					}
					if ( $p['RequiresPHP'] && version_compare( PHP_VERSION, $p['RequiresPHP'], '<' ) ) {
						$issues[] = 'needs PHP ' . $p['RequiresPHP'];
					}
					if ( $p['RequiresWP'] && version_compare( get_bloginfo( 'version' ), $p['RequiresWP'], '<' ) ) {
						$issues[] = 'needs WordPress ' . $p['RequiresWP'];
					}
					if ( $issues ) {
						$out[ $file ] = $issues;
					}
				}
				return array(
					'problems' => $out,
					'ok'       => ! $out,
				);
			},
			$need( 'activate_plugins' )
		);
	}

	/**
	 * Themes.
	 */
	private static function themes() {
		$r    = 'BuildWire_Reg';
		$slug = array( 'theme' => $r::str( 'Theme folder slug.' ) );
		$need = static function ( $cap ) use ( $r ) {
			return $r::cap( $cap );
		};

		$r::add(
			'themes',
			'admin',
			'list-themes',
			__( 'Themes: list installed', 'buildwire' ),
			'Installed themes with version, active state, parent and waiting updates.',
			array(),
			array(),
			static function () {
				$updates = get_site_transient( 'update_themes' );
				$out     = array();
				foreach ( wp_get_themes() as $slug => $t ) {
					$out[] = array(
						'slug'    => $slug,
						'name'    => $t->get( 'Name' ),
						'version' => $t->get( 'Version' ),
						'active'  => get_stylesheet() === $slug,
						'parent'  => $t->parent() ? $t->get_template() : null,
						'block'   => $t->is_block_theme(),
						'update'  => isset( $updates->response[ $slug ]['new_version'] ) ? $updates->response[ $slug ]['new_version'] : null,
					);
				}
				return array( 'themes' => $out );
			},
			$need( 'switch_themes' )
		);

		$r::add(
			'themes',
			'admin',
			'theme-info',
			__( 'Themes: details', 'buildwire' ),
			'Details of an installed theme.',
			$slug,
			array( 'theme' ),
			static function ( $a ) {
				$t = wp_get_theme( sanitize_key( (string) $a['theme'] ) );
				return $t->exists() ? array(
					'name'        => $t->get( 'Name' ),
					'version'     => $t->get( 'Version' ),
					'author'      => wp_strip_all_tags( $t->get( 'Author' ) ),
					'description' => $t->get( 'Description' ),
					'block_theme' => $t->is_block_theme(),
					'parent'      => $t->parent() ? $t->get_template() : null,
					'requires'    => $t->get( 'RequiresWP' ),
				) : BuildWire_Util::error( 'not_installed', __( 'That theme is not installed.', 'buildwire' ) );
			},
			$need( 'switch_themes' )
		);

		$r::add(
			'themes',
			'admin',
			'search-wporg-themes',
			__( 'Themes: search WordPress.org', 'buildwire' ),
			'Search the WordPress.org theme directory (calls api.wordpress.org).',
			array( 'search' => $r::str( 'Search words.' ) ),
			array( 'search' ),
			static function ( $a ) {
				self::load_admin();
				$res = themes_api( 'query_themes', array( 'search' => sanitize_text_field( (string) $a['search'] ), 'per_page' => 12 ) );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$out = array();
				foreach ( $res->themes as $t ) {
					$t     = (array) $t;
					$out[] = array(
						'slug'   => $t['slug'],
						'name'   => $t['name'],
						'rating' => isset( $t['rating'] ) ? $t['rating'] : null,
					);
				}
				return array( 'themes' => $out );
			},
			$need( 'install_themes' )
		);

		$r::add(
			'themes',
			'admin',
			'install-theme',
			__( 'Themes: install from WordPress.org', 'buildwire' ),
			'Install a theme from the WordPress.org directory by slug (it is not activated).',
			$slug,
			array( 'theme' ),
			static function ( $a ) {
				$ok = self::file_mods( 'capability_update_core' );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$s = sanitize_key( (string) $a['theme'] );
				if ( wp_get_theme( $s )->exists() ) {
					return BuildWire_Util::error( 'installed', __( 'That theme is already installed.', 'buildwire' ) );
				}
				$info = themes_api( 'theme_information', array( 'slug' => $s, 'fields' => array( 'sections' => false ) ) );
				if ( is_wp_error( $info ) || empty( $info->download_link ) || ! self::from_wporg( $info->download_link ) ) {
					return BuildWire_Util::error( 'not_on_wporg', __( 'No theme with that slug on WordPress.org.', 'buildwire' ) );
				}
				$res = self::upgrade(
					'theme',
					static function ( $u ) use ( $info ) {
						return $u->install( $info->download_link );
					}
				);
				return is_wp_error( $res ) ? $res : array(
					'ok'      => true,
					'version' => $info->version,
				);
			},
			$need( 'install_themes' )
		);

		$r::add(
			'themes',
			'admin',
			'activate-theme',
			__( 'Themes: activate', 'buildwire' ),
			'Switch the site to an installed theme. This changes how the whole site looks at once; preview it first.',
			$slug,
			array( 'theme' ),
			static function ( $a ) {
				$t = wp_get_theme( sanitize_key( (string) $a['theme'] ) );
				if ( ! $t->exists() || ! $t->is_allowed() ) {
					return BuildWire_Util::error( 'not_installed', __( 'That theme is not installed.', 'buildwire' ) );
				}
				if ( $t->errors() ) {
					return $t->errors();
				}
				$before = get_stylesheet();
				switch_theme( $t->get_stylesheet() );
				return array(
					'ok'       => true,
					'previous' => $before,
					'note'     => 'To go back, activate the previous theme.',
				);
			},
			$need( 'switch_themes' )
		);

		$r::add(
			'themes',
			'admin',
			'update-theme',
			__( 'Themes: update', 'buildwire' ),
			'Update a theme to the version WordPress.org offers. Edits made directly in the theme\'s files are lost (use a child theme).',
			$slug,
			array( 'theme' ),
			static function ( $a ) {
				$ok = self::file_mods( 'capability_update_core' );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$s = sanitize_key( (string) $a['theme'] );
				wp_update_themes();
				$updates = get_site_transient( 'update_themes' );
				if ( empty( $updates->response[ $s ]['package'] ) || ! self::from_wporg( $updates->response[ $s ]['package'] ) ) {
					return BuildWire_Util::error( 'no_update', __( 'No WordPress.org update is waiting for that theme.', 'buildwire' ) );
				}
				$before = wp_get_theme( $s )->get( 'Version' );
				$res    = self::upgrade(
					'theme',
					static function ( $u ) use ( $s ) {
						return $u->upgrade( $s );
					}
				);
				return is_wp_error( $res ) ? $res : array(
					'ok'     => true,
					'before' => $before,
					'after'  => wp_get_theme( $s )->get( 'Version' ),
				);
			},
			$need( 'update_themes' )
		);

		$r::add(
			'themes',
			'destructive',
			'delete-theme',
			__( 'Themes: delete', 'buildwire' ),
			'Delete an inactive theme. Cannot be undone; the active theme and its parent cannot be deleted.',
			array_merge( $slug, array( 'confirm' => $r::bool( 'Must be true.' ) ) ),
			array( 'theme', 'confirm' ),
			static function ( $a ) {
				$ok = self::file_mods( 'capability_update_core' );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$s = sanitize_key( (string) $a['theme'] );
				if ( in_array( $s, array( get_stylesheet(), get_template() ), true ) || ! wp_get_theme( $s )->exists() ) {
					return BuildWire_Util::error( 'in_use', __( 'That theme is active, a parent of the active theme, or not installed.', 'buildwire' ) );
				}
				$res = delete_theme( $s );
				return is_wp_error( $res ) ? $res : array( 'ok' => (bool) $res );
			},
			$need( 'delete_themes' )
		);

		$r::add(
			'themes',
			'admin',
			'list-theme-updates',
			__( 'Themes: waiting updates', 'buildwire' ),
			'Themes with updates available.',
			array(),
			array(),
			static function () {
				self::load_admin();
				wp_update_themes();
				$updates = get_site_transient( 'update_themes' );
				$out     = array();
				foreach ( isset( $updates->response ) ? (array) $updates->response : array() as $s => $u ) {
					$out[] = array(
						'theme'   => $s,
						'current' => wp_get_theme( $s )->get( 'Version' ),
						'new'     => $u['new_version'],
					);
				}
				return array( 'updates' => $out );
			},
			$need( 'update_themes' )
		);

		$r::add(
			'themes',
			'admin',
			'toggle-theme-auto-update',
			__( 'Themes: auto-updates on or off', 'buildwire' ),
			'Turn WordPress auto-updates on or off for one theme.',
			array_merge( $slug, array( 'enabled' => $r::bool( 'On or off.' ) ) ),
			array( 'theme', 'enabled' ),
			static function ( $a ) {
				$s = sanitize_key( (string) $a['theme'] );
				if ( ! wp_get_theme( $s )->exists() ) {
					return BuildWire_Util::error( 'not_installed', __( 'That theme is not installed.', 'buildwire' ) );
				}
				$list = (array) get_site_option( 'auto_update_themes', array() );
				$list = ! empty( $a['enabled'] ) ? array_values( array_unique( array_merge( $list, array( $s ) ) ) ) : array_values( array_diff( $list, array( $s ) ) );
				update_site_option( 'auto_update_themes', $list );
				return array(
					'ok'          => true,
					'auto_update' => in_array( $s, $list, true ),
				);
			},
			$need( 'update_themes' )
		);

		$r::add(
			'themes',
			'admin',
			'child-theme-status',
			__( 'Themes: child theme check', 'buildwire' ),
			'Whether the active theme is a child theme, so file edits survive theme updates.',
			array(),
			array(),
			static function () {
				$t = wp_get_theme();
				return array(
					'active'      => $t->get_stylesheet(),
					'is_child'    => (bool) $t->parent(),
					'parent'      => $t->parent() ? $t->get_template() : null,
					'block_theme' => $t->is_block_theme(),
					'note'        => $t->parent() ? 'Safe: edits in the child theme survive parent updates.' : ( $t->is_block_theme() ? 'Block theme: design changes are stored in the database (site editor), so updates keep them.' : 'Not a child theme: edits to its files are lost when it updates.' ),
				);
			},
			$need( 'switch_themes' )
		);
	}

	/**
	 * Core updates and checksums.
	 */
	private static function updates() {
		$r   = 'BuildWire_Reg';
		$cap = $r::cap( 'update_core' );
		$verify = static function ( $kind ) {
			self::load_admin();
			$version = get_bloginfo( 'version' );
			$locale  = get_locale();
			if ( 'core' === $kind ) {
				$sums = get_core_checksums( $version, $locale );
				if ( ! $sums ) {
					$sums = get_core_checksums( $version, 'en_US' );
				}
				if ( ! is_array( $sums ) ) {
					return BuildWire_Util::error( 'no_checksums', __( 'WordPress.org has no checksums for this version (development or custom build).', 'buildwire' ) );
				}
				$bad = array();
				foreach ( $sums as $file => $md5 ) {
					if ( 0 === strpos( $file, 'wp-content/' ) ) {
						continue;
					}
					$path = ABSPATH . $file;
					if ( ! file_exists( $path ) ) {
						$bad[] = array( 'file' => $file, 'problem' => 'missing' );
					} elseif ( md5_file( $path ) !== $md5 ) {
						$bad[] = array( 'file' => $file, 'problem' => 'changed' );
					}
				}
				return array(
					'ok'       => ! $bad,
					'checked'  => count( $sums ),
					'problems' => array_slice( $bad, 0, 100 ),
				);
			}
			return null;
		};

		$r::add(
			'updates',
			'admin',
			'core-version',
			__( 'Updates: WordPress version', 'buildwire' ),
			'The installed WordPress, PHP and database versions.',
			array(),
			array(),
			static function () {
				global $wpdb;
				return array(
					'wordpress' => get_bloginfo( 'version' ),
					'php'       => PHP_VERSION,
					'database'  => $wpdb->db_server_info(),
					'locale'    => get_locale(),
				);
			},
			$cap
		);

		$r::add(
			'updates',
			'admin',
			'check-updates',
			__( 'Updates: check for updates', 'buildwire' ),
			'Ask WordPress.org for core, plugin, theme and translation updates now, and list them.',
			array(),
			array(),
			static function () {
				self::load_admin();
				wp_version_check();
				wp_update_plugins();
				wp_update_themes();
				$core = get_core_updates();
				$data = wp_get_update_data();
				return array(
					'counts' => $data['counts'],
					'core'   => array_values(
						array_map(
							static function ( $u ) {
								return array(
									'version'  => $u->current,
									'response' => $u->response,
								);
							},
							(array) $core
						)
					),
				);
			},
			$cap
		);

		$r::add(
			'updates',
			'admin',
			'update-core',
			__( 'Updates: update WordPress', 'buildwire' ),
			'Update WordPress itself. Minor (security) updates run directly; a major update needs major: true. Make sure a backup exists first.',
			array( 'major' => $r::bool( 'Allow a major version update.' ) ),
			array(),
			static function ( $a ) {
				$ok = self::file_mods( 'capability_update_core' );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				wp_version_check();
				$updates = get_core_updates();
				$offer   = null;
				foreach ( (array) $updates as $u ) {
					if ( 'upgrade' === $u->response ) {
						$offer = $u;
						break;
					}
				}
				if ( ! $offer ) {
					return BuildWire_Util::error( 'no_update', __( 'WordPress is up to date.', 'buildwire' ) );
				}
				$current = get_bloginfo( 'version' );
				$major   = implode( '.', array_slice( explode( '.', $offer->current ), 0, 2 ) ) !== implode( '.', array_slice( explode( '.', $current ), 0, 2 ) );
				if ( $major && empty( $a['major'] ) ) {
					return BuildWire_Util::error( 'major_update', sprintf( 'This is a major update (%1$s to %2$s). Check plugin compatibility, make a backup, and call again with major: true.', $current, $offer->current ) );
				}
				if ( ! self::from_wporg( $offer->download ) ) {
					return BuildWire_Util::error( 'not_wporg', __( 'The update does not come from WordPress.org.', 'buildwire' ) );
				}
				$skin     = new WP_Ajax_Upgrader_Skin();
				$upgrader = new Core_Upgrader( $skin );
				$res      = $upgrader->upgrade( $offer );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				return array(
					'ok'     => true,
					'before' => $current,
					'after'  => is_string( $res ) ? $res : $offer->current,
				);
			},
			$cap
		);

		$r::add(
			'updates',
			'admin',
			'verify-core-checksums',
			__( 'Updates: verify WordPress files', 'buildwire' ),
			'Compare WordPress core files with WordPress.org\'s official checksums to find changed or missing files (a sign of hacking or a bad update).',
			array(),
			array(),
			static function () use ( $verify ) {
				return $verify( 'core' );
			},
			$cap
		);

		$r::add(
			'updates',
			'admin',
			'verify-plugin-checksums',
			__( 'Updates: verify a plugin\'s files', 'buildwire' ),
			'Compare an installed WordPress.org plugin with its official checksums (calls downloads.wordpress.org).',
			array( 'plugin' => $r::str( 'Plugin slug.' ) ),
			array( 'plugin' ),
			static function ( $a ) {
				$file = self::plugin_file( (string) $a['plugin'] );
				if ( '' === $file || false === strpos( $file, '/' ) ) {
					return BuildWire_Util::error( 'not_installed', __( 'That plugin is not installed in its own folder.', 'buildwire' ) );
				}
				$slug    = dirname( $file );
				$version = get_plugins()[ $file ]['Version'];
				$res     = wp_remote_get( 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode( $slug ) . '/' . rawurlencode( $version ) . '.json', array( 'timeout' => 20 ) );
				$data    = json_decode( (string) wp_remote_retrieve_body( $res ), true );
				if ( is_wp_error( $res ) || empty( $data['files'] ) ) {
					return BuildWire_Util::error( 'no_checksums', __( 'WordPress.org has no checksums for this plugin version (it may not be from the directory).', 'buildwire' ) );
				}
				$base = WP_PLUGIN_DIR . '/' . $slug . '/';
				$bad  = array();
				foreach ( $data['files'] as $path => $sums ) {
					$full = $base . $path;
					if ( ! file_exists( $full ) ) {
						$bad[] = array( 'file' => $path, 'problem' => 'missing' );
					} elseif ( isset( $sums['md5'] ) && ! in_array( md5_file( $full ), (array) $sums['md5'], true ) ) {
						$bad[] = array( 'file' => $path, 'problem' => 'changed' );
					}
				}
				return array(
					'ok'       => ! $bad,
					'checked'  => count( $data['files'] ),
					'problems' => array_slice( $bad, 0, 100 ),
				);
			},
			$r::cap( 'update_plugins' )
		);

		$r::add(
			'updates',
			'admin',
			'list-translation-updates',
			__( 'Updates: translation updates', 'buildwire' ),
			'Language packs waiting to be installed.',
			array(),
			array(),
			static function () {
				self::load_admin();
				return array( 'translations' => array_map( 'get_object_vars', (array) wp_get_translation_updates() ) );
			},
			$cap
		);

		$r::add(
			'updates',
			'admin',
			'update-translations',
			__( 'Updates: install translation updates', 'buildwire' ),
			'Install waiting language packs from WordPress.org.',
			array(),
			array(),
			static function () {
				$ok = self::file_mods( 'capability_update_core' );
				if ( is_wp_error( $ok ) ) {
					return $ok;
				}
				$upgrader = new Language_Pack_Upgrader( new WP_Ajax_Upgrader_Skin() );
				$res      = $upgrader->bulk_upgrade();
				return is_wp_error( $res ) ? $res : array(
					'ok'      => true,
					'updated' => is_array( $res ) ? count( $res ) : 0,
				);
			},
			$cap
		);

		$r::add(
			'updates',
			'admin',
			'auto-update-settings',
			__( 'Updates: automatic update settings', 'buildwire' ),
			'Whether WordPress updates itself automatically (minor, major, plugins, themes), and anything in wp-config that turns that off.',
			array(),
			array(),
			static function () {
				return array(
					'core_major'          => (bool) get_site_option( 'auto_update_core_major', false ),
					'core_minor'          => ! defined( 'WP_AUTO_UPDATE_CORE' ) || false !== WP_AUTO_UPDATE_CORE,
					'automatic_disabled'  => defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED,
					'file_mods_disabled'  => defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS,
					'auto_update_plugins' => count( (array) get_site_option( 'auto_update_plugins', array() ) ),
					'auto_update_themes'  => count( (array) get_site_option( 'auto_update_themes', array() ) ),
				);
			},
			$cap
		);

		$r::add(
			'updates',
			'admin',
			'set-auto-update-settings',
			__( 'Updates: turn major auto-updates on or off', 'buildwire' ),
			'Let WordPress install major versions automatically (minor security updates are on by default).',
			array( 'major' => $r::bool( 'Auto-install major versions.' ) ),
			array( 'major' ),
			static function ( $a ) {
				update_site_option( 'auto_update_core_major', ! empty( $a['major'] ) ? 'enabled' : 'unset' );
				return array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'updates',
			'admin',
			'update-history',
			__( 'Updates: recent update activity', 'buildwire' ),
			'When WordPress last checked for updates, and the latest automatic update results it recorded.',
			array(),
			array(),
			static function () {
				$core = get_site_transient( 'update_core' );
				return array(
					'last_check'      => isset( $core->last_checked ) ? gmdate( 'Y-m-d H:i', (int) $core->last_checked ) : null,
					'auto_update_log' => get_site_option( 'auto_core_update_failed' ) ? 'A core auto-update failed; WordPress will retry.' : 'No failed core auto-updates recorded.',
					'next_check'      => wp_next_scheduled( 'wp_version_check' ) ? gmdate( 'Y-m-d H:i', (int) wp_next_scheduled( 'wp_version_check' ) ) : null,
				);
			},
			$cap
		);
	}

	/**
	 * Cache.
	 */
	private static function cache() {
		$r   = 'BuildWire_Reg';
		$cap = $r::cap( 'manage_options' );

		$r::add(
			'cache',
			'admin',
			'flush-object-cache',
			__( 'Cache: flush object cache', 'buildwire' ),
			'Empty the object cache (Redis, Memcached or the built-in one). Pages may be slower for a moment.',
			array(),
			array(),
			static function () {
				return array( 'ok' => wp_cache_flush() );
			},
			$cap
		);

		$r::add(
			'cache',
			'admin',
			'object-cache-status',
			__( 'Cache: object cache status', 'buildwire' ),
			'Whether a persistent object cache (Redis, Memcached) is in use, and which drop-in.',
			array(),
			array(),
			static function () {
				return array(
					'persistent' => wp_using_ext_object_cache(),
					'drop_in'    => file_exists( WP_CONTENT_DIR . '/object-cache.php' ),
					'redis_ext'  => extension_loaded( 'redis' ),
					'memcached'  => extension_loaded( 'memcached' ),
				);
			},
			$cap
		);

		$r::add(
			'cache',
			'admin',
			'list-transients',
			__( 'Cache: list transients', 'buildwire' ),
			'Stored transients (temporary cached data) with size and expiry; values are not shown.',
			array( 'search' => $r::str( 'Text in the name.' ) ),
			array(),
			static function ( $a ) {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- transient listing.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s ORDER BY bytes DESC LIMIT 100", $wpdb->esc_like( '_transient_' ) . '%' . ( isset( $a['search'] ) ? $wpdb->esc_like( (string) $a['search'] ) . '%' : '' ), $wpdb->esc_like( '_transient_timeout_' ) . '%' ), ARRAY_A );
				$out  = array();
				foreach ( (array) $rows as $row ) {
					$name    = substr( $row['option_name'], strlen( '_transient_' ) );
					$timeout = (int) get_option( '_transient_timeout_' . $name );
					$out[]   = array(
						'name'    => $name,
						'bytes'   => (int) $row['bytes'],
						'expires' => $timeout ? gmdate( 'Y-m-d H:i', $timeout ) : 'never',
					);
				}
				return array( 'transients' => $out );
			},
			$cap
		);

		$r::add(
			'cache',
			'admin',
			'delete-transient',
			__( 'Cache: delete a transient', 'buildwire' ),
			'Delete one transient so its owner rebuilds it.',
			array( 'name' => $r::str( 'Transient name.' ) ),
			array( 'name' ),
			static function ( $a ) {
				return array( 'ok' => delete_transient( sanitize_text_field( (string) $a['name'] ) ) );
			},
			$cap
		);

		$r::add(
			'cache',
			'admin',
			'delete-expired-transients',
			__( 'Cache: clean expired transients', 'buildwire' ),
			'Remove transients that have already expired.',
			array(),
			array(),
			static function () {
				delete_expired_transients( true );
				return array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'cache',
			'admin',
			'flush-rewrite-rules',
			__( 'Cache: refresh permalinks', 'buildwire' ),
			'Rebuild the permalink rules (fixes 404s after adding post types or changing permalinks).',
			array(),
			array(),
			static function () {
				flush_rewrite_rules();
				return array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'cache',
			'admin',
			'page-cache-detect',
			__( 'Cache: detect page caching', 'buildwire' ),
			'Look for page cache plugins, an advanced-cache drop-in and caching headers on the home page.',
			array(),
			array(),
			static function () {
				self::load_admin();
				$known = array( 'litespeed-cache', 'wp-rocket', 'w3-total-cache', 'wp-super-cache', 'wp-fastest-cache', 'sg-cachepress', 'breeze', 'cache-enabler', 'hummingbird-performance', 'wp-optimize', 'comet-cache', 'nitropack', 'flying-press', 'xspeed' );
				$found = array();
				foreach ( get_option( 'active_plugins', array() ) as $file ) {
					if ( in_array( dirname( $file ), $known, true ) ) {
						$found[] = dirname( $file );
					}
				}
				$res     = wp_remote_head( home_url( '/' ), array( 'timeout' => 10, 'sslverify' => false ) );
				$headers = array();
				foreach ( array( 'x-cache', 'cf-cache-status', 'x-litespeed-cache', 'x-proxy-cache', 'age', 'cache-control', 'x-cache-status' ) as $h ) {
					$v = wp_remote_retrieve_header( $res, $h );
					if ( '' !== $v ) {
						$headers[ $h ] = $v;
					}
				}
				return array(
					'plugins'        => $found,
					'advanced_cache' => file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ),
					'wp_cache'       => defined( 'WP_CACHE' ) && WP_CACHE,
					'headers'        => $headers,
				);
			},
			$cap
		);

		$r::add(
			'cache',
			'admin',
			'opcache-status',
			__( 'Cache: PHP OPcache', 'buildwire' ),
			'Whether PHP OPcache is on and how full it is.',
			array(),
			array(),
			static function () {
				if ( ! function_exists( 'opcache_get_status' ) ) {
					return array( 'enabled' => false );
				}
				$s = @opcache_get_status( false ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- restricted by some hosts.
				return array(
					'enabled' => ! empty( $s['opcache_enabled'] ),
					'memory'  => isset( $s['memory_usage'] ) ? array(
						'used' => size_format( $s['memory_usage']['used_memory'] ),
						'free' => size_format( $s['memory_usage']['free_memory'] ),
					) : null,
					'hit_rate' => isset( $s['opcache_statistics']['opcache_hit_rate'] ) ? round( $s['opcache_statistics']['opcache_hit_rate'], 1 ) : null,
				);
			},
			$cap
		);
	}

	/**
	 * Scheduled events as a flat list.
	 *
	 * @return array
	 */
	public static function events() {
		$out = array();
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			foreach ( (array) $hooks as $hook => $items ) {
				foreach ( (array) $items as $sig => $e ) {
					$out[] = array(
						'hook'     => $hook,
						'time'     => (int) $time,
						'next'     => gmdate( 'Y-m-d H:i:s', (int) $time ),
						'schedule' => $e['schedule'] ? $e['schedule'] : 'once',
						'args'     => $e['args'],
						'sig'      => $sig,
						'overdue'  => (int) $time < time() - 600,
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Cron.
	 */
	private static function cron() {
		$r   = 'BuildWire_Reg';
		$cap = $r::cap( 'manage_options' );
		$ev  = array(
			'hook' => $r::str( 'Hook name.' ),
			'time' => $r::int( 'Timestamp of the event, from list-events.' ),
		);
		$find = static function ( $a ) {
			foreach ( self::events() as $e ) {
				if ( $e['hook'] === (string) $a['hook'] && ( empty( $a['time'] ) || $e['time'] === (int) $a['time'] ) ) {
					return $e;
				}
			}
			return null;
		};
		$who = static function ( $hook ) {
			global $wp_filter;
			$owners = array();
			if ( isset( $wp_filter[ $hook ] ) ) {
				foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
					foreach ( $callbacks as $cb ) {
						try {
							$f    = $cb['function'];
							$refl = is_array( $f ) ? new ReflectionMethod( $f[0], $f[1] ) : ( is_string( $f ) && false !== strpos( $f, '::' ) ? new ReflectionMethod( $f ) : new ReflectionFunction( $f ) );
							$file = wp_normalize_path( (string) $refl->getFileName() );
							if ( preg_match( '#/(plugins|mu-plugins|themes)/([^/]+)#', $file, $m ) ) {
								$owners[] = $m[1] . '/' . $m[2];
							} elseif ( false !== strpos( $file, '/wp-includes/' ) || false !== strpos( $file, '/wp-admin/' ) ) {
								$owners[] = 'core';
							}
						} catch ( Exception $e ) {
							$owners[] = 'unknown';
						}
					}
				}
			}
			return array_values( array_unique( $owners ) );
		};

		$r::add(
			'cron',
			'admin',
			'list-events',
			__( 'Cron: scheduled events', 'buildwire' ),
			'Every scheduled task (WP-Cron) with its next run, recurrence and whether it is overdue.',
			array( 'search' => $r::str( 'Text in the hook name.' ) ),
			array(),
			static function ( $a ) {
				$all = self::events();
				if ( ! empty( $a['search'] ) ) {
					$all = array_values(
						array_filter(
							$all,
							static function ( $e ) use ( $a ) {
								return false !== stripos( $e['hook'], (string) $a['search'] );
							}
						)
					);
				}
				return array( 'events' => array_slice( $all, 0, 300 ) );
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'get-event',
			__( 'Cron: one event', 'buildwire' ),
			'One scheduled event and the plugin or theme that runs it.',
			$ev,
			array( 'hook' ),
			static function ( $a ) use ( $find, $who ) {
				$e = $find( $a );
				return $e ? array_merge( $e, array( 'owner' => $who( $e['hook'] ) ) ) : BuildWire_Util::error( 'not_found', __( 'No such scheduled event.', 'buildwire' ) );
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'run-event',
			__( 'Cron: run an event now', 'buildwire' ),
			'Run a scheduled event\'s hook immediately (its schedule is unchanged).',
			$ev,
			array( 'hook' ),
			static function ( $a ) use ( $find ) {
				$e = $find( $a );
				if ( ! $e ) {
					return BuildWire_Util::error( 'not_found', __( 'No such scheduled event.', 'buildwire' ) );
				}
				$start = microtime( true );
				do_action_ref_array( $e['hook'], $e['args'] );
				return array(
					'ok'          => true,
					'duration_ms' => (int) round( ( microtime( true ) - $start ) * 1000 ),
				);
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'unschedule-event',
			__( 'Cron: unschedule an event', 'buildwire' ),
			'Remove one scheduled event. Its plugin may schedule it again on the next page load.',
			$ev,
			array( 'hook', 'time' ),
			static function ( $a ) use ( $find ) {
				$e = $find( $a );
				if ( ! $e ) {
					return BuildWire_Util::error( 'not_found', __( 'No such scheduled event.', 'buildwire' ) );
				}
				$res = wp_unschedule_event( $e['time'], $e['hook'], $e['args'], true );
				return is_wp_error( $res ) ? $res : array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'reschedule-event',
			__( 'Cron: change when an event runs', 'buildwire' ),
			'Move a scheduled event to a new first-run time, keeping its recurrence.',
			array_merge( $ev, array( 'when' => $r::str( 'New time, e.g. 2027-01-01 03:00 or +1 hour.' ) ) ),
			array( 'hook', 'time', 'when' ),
			static function ( $a ) use ( $find ) {
				$e    = $find( $a );
				$when = strtotime( (string) $a['when'] );
				if ( ! $e || ! $when ) {
					return BuildWire_Util::error( 'bad_event', __( 'Event not found or time not understood.', 'buildwire' ) );
				}
				wp_unschedule_event( $e['time'], $e['hook'], $e['args'] );
				$res = 'once' === $e['schedule'] ? wp_schedule_single_event( $when, $e['hook'], $e['args'], true ) : wp_schedule_event( $when, $e['schedule'], $e['hook'], $e['args'], true );
				return is_wp_error( $res ) ? $res : array(
					'ok'   => true,
					'next' => gmdate( 'Y-m-d H:i:s', $when ),
				);
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'list-schedules',
			__( 'Cron: recurrence intervals', 'buildwire' ),
			'Registered recurrences (hourly, twicedaily, daily, weekly and plugin ones).',
			array(),
			array(),
			static function () {
				return array( 'schedules' => wp_get_schedules() );
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'overdue-events',
			__( 'Cron: overdue events', 'buildwire' ),
			'Events more than 10 minutes late, a sign WP-Cron is not running.',
			array(),
			array(),
			static function () {
				return array(
					'overdue' => array_values(
						array_filter(
							self::events(),
							static function ( $e ) {
								return $e['overdue'];
							}
						)
					),
				);
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'cron-health',
			__( 'Cron: health summary', 'buildwire' ),
			'Total events, overdue events, whether WP-Cron is turned off in wp-config, and when it last ran.',
			array(),
			array(),
			static function () {
				$all     = self::events();
				$overdue = count( array_filter( wp_list_pluck( $all, 'overdue' ) ) );
				$doing   = get_transient( 'doing_cron' );
				return array(
					'events'           => count( $all ),
					'overdue'          => $overdue,
					'disable_wp_cron'  => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
					'alternate_cron'   => defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON,
					'last_spawn'       => $doing ? gmdate( 'Y-m-d H:i:s', (int) $doing ) : null,
					'verdict'          => $overdue > 3 ? 'WP-Cron looks stuck. Check that the site gets visits or set up a real server cron.' : 'Healthy.',
				);
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'wp-cron-status',
			__( 'Cron: can WP-Cron run', 'buildwire' ),
			'Test whether the site can reach its own wp-cron.php (loopback), which WP-Cron needs.',
			array(),
			array(),
			static function () {
				$res = wp_remote_post( site_url( 'wp-cron.php?doing_wp_cron=' . microtime( true ) ), array( 'timeout' => 10, 'blocking' => true, 'sslverify' => false ) );
				return array(
					'reachable' => ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ),
					'status'    => is_wp_error( $res ) ? $res->get_error_message() : wp_remote_retrieve_response_code( $res ),
				);
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'list-hooks-by-plugin',
			__( 'Cron: events by plugin', 'buildwire' ),
			'Scheduled hooks grouped by the plugin, theme or core code that runs them.',
			array(),
			array(),
			static function () use ( $who ) {
				$out = array();
				foreach ( array_unique( wp_list_pluck( self::events(), 'hook' ) ) as $hook ) {
					$owners = $who( $hook );
					foreach ( $owners ? $owners : array( 'not loaded' ) as $owner ) {
						$out[ $owner ][] = $hook;
					}
				}
				return array( 'by_owner' => $out );
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'clear-hook',
			__( 'Cron: clear every event of a hook', 'buildwire' ),
			'Unschedule all events of one hook, for example one left behind by a removed plugin.',
			array( 'hook' => $r::str( 'Hook name.' ) ),
			array( 'hook' ),
			static function ( $a ) {
				$res = wp_unschedule_hook( (string) $a['hook'] );
				return is_wp_error( $res ) ? $res : array(
					'ok'      => true,
					'removed' => (int) $res,
				);
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'event-count',
			__( 'Cron: events per hook', 'buildwire' ),
			'How many events each hook has scheduled (duplicates often mean a plugin bug).',
			array(),
			array(),
			static function () {
				$counts = array_count_values( wp_list_pluck( self::events(), 'hook' ) );
				arsort( $counts );
				return array( 'counts' => $counts );
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'next-run',
			__( 'Cron: next run of a hook', 'buildwire' ),
			'When a hook runs next.',
			array( 'hook' => $r::str( 'Hook name.' ) ),
			array( 'hook' ),
			static function ( $a ) {
				$t = wp_next_scheduled( (string) $a['hook'] );
				return array( 'next' => $t ? gmdate( 'Y-m-d H:i:s', (int) $t ) : null );
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'schedule-event',
			__( 'Cron: schedule a run', 'buildwire' ),
			'Schedule an existing hook (one that some plugin or core handles) to run once at a time, or on a recurrence.',
			array(
				'hook'       => $r::str( 'Hook name that something listens to.' ),
				'when'       => $r::str( 'Time, e.g. +1 hour.' ),
				'recurrence' => $r::str( 'Optional recurrence from list-schedules.' ),
			),
			array( 'hook', 'when' ),
			static function ( $a ) {
				$hook = (string) $a['hook'];
				if ( ! has_action( $hook ) ) {
					return BuildWire_Util::error( 'no_listener', __( 'Nothing handles that hook, so scheduling it would do nothing.', 'buildwire' ) );
				}
				$when = strtotime( (string) $a['when'] );
				if ( ! $when ) {
					return BuildWire_Util::error( 'bad_time', __( 'Time not understood.', 'buildwire' ) );
				}
				$rec = isset( $a['recurrence'] ) ? (string) $a['recurrence'] : '';
				if ( '' !== $rec && ! isset( wp_get_schedules()[ $rec ] ) ) {
					return BuildWire_Util::error( 'bad_recurrence', __( 'Unknown recurrence.', 'buildwire' ) );
				}
				$res = '' === $rec ? wp_schedule_single_event( $when, $hook, array(), true ) : wp_schedule_event( $when, $rec, $hook, array(), true );
				return is_wp_error( $res ) ? $res : array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'alternate-cron-status',
			__( 'Cron: wp-config cron settings', 'buildwire' ),
			'The WP-Cron related constants set in wp-config.',
			array(),
			array(),
			static function () {
				return array(
					'DISABLE_WP_CRON'   => defined( 'DISABLE_WP_CRON' ) ? DISABLE_WP_CRON : null,
					'ALTERNATE_WP_CRON' => defined( 'ALTERNATE_WP_CRON' ) ? ALTERNATE_WP_CRON : null,
					'WP_CRON_LOCK_TIMEOUT' => defined( 'WP_CRON_LOCK_TIMEOUT' ) ? WP_CRON_LOCK_TIMEOUT : 60,
				);
			},
			$cap
		);

		$r::add(
			'cron',
			'admin',
			'cron-lock-status',
			__( 'Cron: run lock', 'buildwire' ),
			'Whether a WP-Cron run is in progress or its lock is stuck.',
			array(),
			array(),
			static function () {
				$lock    = (float) get_transient( 'doing_cron' );
				$timeout = defined( 'WP_CRON_LOCK_TIMEOUT' ) ? WP_CRON_LOCK_TIMEOUT : 60;
				return array(
					'locked' => $lock > 0,
					'since'  => $lock ? gmdate( 'Y-m-d H:i:s', (int) $lock ) : null,
					'stuck'  => $lock && $lock + $timeout * 5 < microtime( true ),
				);
			},
			$cap
		);
	}
}
