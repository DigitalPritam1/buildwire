<?php
/**
 * Site administration: health, database and files.
 *
 * Database tools are structured: no free SQL is accepted. File tools work only inside an
 * allowlist of folders and never write PHP.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin toolsets, part two.
 */
final class BuildWire_Ab_Ops {

	const MAINTENANCE_OPTION = 'buildwire_maintenance';
	const ROBOTS_OPTION      = 'buildwire_robots';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'buildwire_register_abilities', array( __CLASS__, 'register' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maintenance_page' ), 1 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 99, 2 );
	}

	/**
	 * Show a maintenance page to visitors while BuildWire maintenance mode is on.
	 */
	public static function maintenance_page() {
		$m = get_option( self::MAINTENANCE_OPTION );
		if ( ! is_array( $m ) || empty( $m['on'] ) || is_user_logged_in() ) {
			return;
		}
		status_header( 503 );
		header( 'Retry-After: 3600' );
		nocache_headers();
		wp_die( esc_html( ! empty( $m['message'] ) ? $m['message'] : __( 'We are making some improvements. Please check back soon.', 'buildwire' ) ), esc_html( get_bloginfo( 'name' ) ), array( 'response' => 503 ) );
	}

	/**
	 * Extra robots.txt lines added by BuildWire.
	 *
	 * @param string $output Output.
	 * @param bool   $public Site is public.
	 * @return string
	 */
	public static function robots( $output, $public ) {
		$extra = (string) get_option( self::ROBOTS_OPTION, '' );
		return $public && '' !== $extra ? rtrim( $output ) . "\n\n" . $extra . "\n" : $output;
	}

	/**
	 * Register everything.
	 */
	public static function register() {
		self::health();
		self::database();
		self::files();
	}

	/**
	 * Path of the debug log, or ''.
	 *
	 * @return string
	 */
	private static function debug_log() {
		$path = defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log';
		return file_exists( $path ) && is_readable( $path ) ? $path : '';
	}

	/**
	 * Last lines of a file without reading all of it.
	 *
	 * @param string $path  File.
	 * @param int    $lines Lines.
	 * @return string[]
	 */
	private static function tail( $path, $lines ) {
		$size  = filesize( $path );
		$chunk = min( $size, 256 * 1024 );
		$fh    = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- read-only tail of the debug log.
		if ( ! $fh ) {
			return array();
		}
		fseek( $fh, -$chunk, SEEK_END );
		$data = (string) fread( $fh, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- see above.
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
		$all = preg_split( '/\r?\n/', trim( $data ) );
		return array_slice( $all, -$lines );
	}

	/**
	 * Health.
	 */
	private static function health() {
		$r   = 'BuildWire_Reg';
		$cap = $r::cap( 'manage_options' );
		$site_health = static function () {
			if ( ! class_exists( 'WP_Site_Health' ) ) {
				require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
			}
			require_once ABSPATH . 'wp-admin/includes/admin.php';
			return WP_Site_Health::get_instance();
		};

		$r::add(
			'health',
			'admin',
			'site-health-status',
			__( 'Health: Site Health summary', 'buildwire' ),
			'The last Site Health result: good, recommended and critical counts.',
			array(),
			array(),
			static function () {
				$res = get_transient( 'health-check-site-status-result' );
				return array(
					'result' => $res ? json_decode( (string) $res, true ) : null,
					'note'   => $res ? '' : 'Site Health has not run yet. Use run-health-test or open Tools, Site Health.',
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'site-health-tests',
			__( 'Health: list Site Health tests', 'buildwire' ),
			'The Site Health tests this site can run directly.',
			array(),
			array(),
			static function () use ( $site_health ) {
				$tests = WP_Site_Health::get_tests();
				return array( 'direct' => array_keys( (array) $tests['direct'] ) );
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'run-health-test',
			__( 'Health: run Site Health tests', 'buildwire' ),
			'Run one Site Health test by name, or every direct test when name is empty, and return the results.',
			array( 'name' => $r::str( 'Test name from site-health-tests.' ) ),
			array(),
			static function ( $a ) use ( $site_health ) {
				$sh    = $site_health();
				$tests = WP_Site_Health::get_tests();
				$out   = array();
				foreach ( (array) $tests['direct'] as $name => $t ) {
					if ( ! empty( $a['name'] ) && $a['name'] !== $name ) {
						continue;
					}
					$cb = $t['test'];
					if ( is_string( $cb ) && method_exists( $sh, 'get_test_' . $cb ) ) {
						$res = call_user_func( array( $sh, 'get_test_' . $cb ) );
					} elseif ( is_callable( $cb ) ) {
						$res = call_user_func( $cb );
					} else {
						continue;
					}
					$out[ $name ] = array(
						'status' => isset( $res['status'] ) ? $res['status'] : '',
						'label'  => isset( $res['label'] ) ? wp_strip_all_tags( $res['label'] ) : '',
					);
				}
				return array( 'results' => $out );
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'php-info-summary',
			__( 'Health: PHP summary', 'buildwire' ),
			'PHP version, memory limit, max execution time, upload size and key extensions.',
			array(),
			array(),
			static function () {
				$ext = array();
				foreach ( array( 'curl', 'gd', 'imagick', 'intl', 'mbstring', 'openssl', 'zip', 'exif', 'sodium', 'redis', 'opcache' ) as $e ) {
					$ext[ $e ] = extension_loaded( $e ) || ( 'opcache' === $e && extension_loaded( 'Zend OPcache' ) );
				}
				return array(
					'version'            => PHP_VERSION,
					'memory_limit'       => ini_get( 'memory_limit' ),
					'wp_memory_limit'    => WP_MEMORY_LIMIT,
					'max_execution_time' => ini_get( 'max_execution_time' ),
					'upload_max'         => size_format( wp_max_upload_size() ),
					'extensions'         => $ext,
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'server-env',
			__( 'Health: server environment', 'buildwire' ),
			'Web server, database version, HTTPS, multisite and object cache.',
			array(),
			array(),
			static function () {
				global $wpdb;
				return array(
					'server'       => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
					'database'     => $wpdb->db_server_info(),
					'https'        => is_ssl(),
					'multisite'    => is_multisite(),
					'object_cache' => wp_using_ext_object_cache(),
					'environment'  => wp_get_environment_type(),
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'recent-fatal-errors',
			__( 'Health: recent fatal errors', 'buildwire' ),
			'The last fatal errors in the debug log, and any plugin or theme WordPress paused because of one.',
			array(),
			array(),
			static function () {
				$log    = self::debug_log();
				$fatals = array();
				if ( $log ) {
					foreach ( self::tail( $log, 2000 ) as $line ) {
						if ( false !== stripos( $line, 'PHP Fatal' ) ) {
							$fatals[] = wp_html_excerpt( $line, 400, '...' );
						}
					}
				}
				return array(
					'fatals'         => array_slice( $fatals, -20 ),
					'paused_plugins' => function_exists( 'wp_paused_plugins' ) ? array_keys( (array) wp_paused_plugins()->get_all() ) : array(),
					'paused_themes'  => function_exists( 'wp_paused_themes' ) ? array_keys( (array) wp_paused_themes()->get_all() ) : array(),
					'note'           => $log ? '' : 'No debug log found. Turn on WP_DEBUG_LOG to record errors.',
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'recovery-mode-status',
			__( 'Health: recovery mode', 'buildwire' ),
			'Whether WordPress recovery mode is active and what it paused.',
			array(),
			array(),
			static function () {
				return array(
					'active'         => function_exists( 'wp_is_recovery_mode' ) && wp_is_recovery_mode(),
					'paused_plugins' => function_exists( 'wp_paused_plugins' ) ? (array) wp_paused_plugins()->get_all() : array(),
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'unpause-extension',
			__( 'Health: unpause a plugin or theme', 'buildwire' ),
			'Clear the paused flag WordPress set after a fatal error, so the plugin or theme loads again. Fix the cause first.',
			array(
				'type' => $r::str( 'plugin or theme.', array( 'plugin', 'theme' ) ),
				'slug' => $r::str( 'Plugin folder or theme slug.' ),
			),
			array( 'type', 'slug' ),
			static function ( $a ) {
				$store = 'theme' === $a['type'] ? ( function_exists( 'wp_paused_themes' ) ? wp_paused_themes() : null ) : ( function_exists( 'wp_paused_plugins' ) ? wp_paused_plugins() : null );
				if ( ! $store ) {
					return BuildWire_Util::error( 'unavailable', __( 'Recovery mode is not available.', 'buildwire' ) );
				}
				return array( 'ok' => (bool) $store->delete( sanitize_key( (string) $a['slug'] ) ) );
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'debug-log-tail',
			__( 'Health: read the debug log', 'buildwire' ),
			'The last lines of the debug log (up to 200). Log lines may contain visitor data; summarise, do not repeat them publicly.',
			array( 'lines' => $r::int( 'How many lines, default 50.' ) ),
			array(),
			static function ( $a ) {
				$log = self::debug_log();
				if ( ! $log ) {
					return BuildWire_Util::error( 'no_log', __( 'No debug log found. Turn on WP_DEBUG_LOG to record errors.', 'buildwire' ) );
				}
				return array(
					'size'  => size_format( filesize( $log ) ),
					'lines' => self::tail( $log, max( 1, min( 200, isset( $a['lines'] ) ? (int) $a['lines'] : 50 ) ) ),
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'debug-log-search',
			__( 'Health: search the debug log', 'buildwire' ),
			'Lines in the recent debug log that contain some text, e.g. a plugin name.',
			array( 'query' => $r::str( 'Text to find.' ) ),
			array( 'query' ),
			static function ( $a ) {
				$log = self::debug_log();
				if ( ! $log ) {
					return BuildWire_Util::error( 'no_log', __( 'No debug log found.', 'buildwire' ) );
				}
				$hits = array();
				foreach ( self::tail( $log, 5000 ) as $line ) {
					if ( false !== stripos( $line, (string) $a['query'] ) ) {
						$hits[] = wp_html_excerpt( $line, 400, '...' );
					}
				}
				return array(
					'count' => count( $hits ),
					'lines' => array_slice( $hits, -60 ),
				);
			},
			$cap
		);

		$r::add(
			'health',
			'destructive',
			'debug-log-clear',
			__( 'Health: empty the debug log', 'buildwire' ),
			'Empty the debug log file. Cannot be undone.',
			array( 'confirm' => $r::bool( 'Must be true.' ) ),
			array( 'confirm' ),
			static function () {
				$log = self::debug_log();
				if ( ! $log || ! wp_is_writable( $log ) ) {
					return BuildWire_Util::error( 'no_log', __( 'No writable debug log found.', 'buildwire' ) );
				}
				file_put_contents( $log, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- empties the debug log on request.
				return array( 'ok' => true );
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'debug-status',
			__( 'Health: debug settings', 'buildwire' ),
			'WP_DEBUG and related settings, and where errors go.',
			array(),
			array(),
			static function () {
				return array(
					'WP_DEBUG'         => defined( 'WP_DEBUG' ) && WP_DEBUG,
					'WP_DEBUG_LOG'     => defined( 'WP_DEBUG_LOG' ) ? WP_DEBUG_LOG : false,
					'WP_DEBUG_DISPLAY' => defined( 'WP_DEBUG_DISPLAY' ) ? WP_DEBUG_DISPLAY : true,
					'SCRIPT_DEBUG'     => defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG,
					'log_found'        => '' !== self::debug_log(),
					'note'             => 'BuildWire does not edit wp-config. Change these with your host or a file manager.',
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'maintenance-mode-status',
			__( 'Health: maintenance mode status', 'buildwire' ),
			'Whether BuildWire\'s maintenance mode (or WordPress\'s own update lock) is on.',
			array(),
			array(),
			static function () {
				$m = get_option( self::MAINTENANCE_OPTION );
				return array(
					'buildwire'   => is_array( $m ) && ! empty( $m['on'] ),
					'message'     => is_array( $m ) && isset( $m['message'] ) ? $m['message'] : '',
					'core_update' => file_exists( ABSPATH . '.maintenance' ),
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'maintenance-mode-set',
			__( 'Health: maintenance mode on or off', 'buildwire' ),
			'Show visitors a short "back soon" page (HTTP 503 so search engines wait) while logged-in users keep working. No files are written.',
			array(
				'on'      => $r::bool( 'On or off.' ),
				'message' => $r::str( 'Message for visitors.' ),
			),
			array( 'on' ),
			static function ( $a ) {
				update_option(
					self::MAINTENANCE_OPTION,
					array(
						'on'      => ! empty( $a['on'] ),
						'message' => isset( $a['message'] ) ? sanitize_text_field( (string) $a['message'] ) : '',
					),
					false
				);
				return array(
					'ok' => true,
					'on' => ! empty( $a['on'] ),
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'loopback-test',
			__( 'Health: loopback test', 'buildwire' ),
			'Whether the site can call itself (needed for cron, theme editing and some plugins).',
			array(),
			array(),
			static function () {
				$res = wp_remote_get( home_url( '/' ), array( 'timeout' => 10, 'sslverify' => false ) );
				return array(
					'ok'     => ! is_wp_error( $res ) && wp_remote_retrieve_response_code( $res ) < 500,
					'status' => is_wp_error( $res ) ? $res->get_error_message() : wp_remote_retrieve_response_code( $res ),
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'rest-api-status',
			__( 'Health: REST API status', 'buildwire' ),
			'Whether the REST API answers (block editor, Elementor and BuildWire all need it).',
			array(),
			array(),
			static function () {
				$res = wp_remote_get( rest_url(), array( 'timeout' => 10, 'sslverify' => false ) );
				return array(
					'ok'     => ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ),
					'status' => is_wp_error( $res ) ? $res->get_error_message() : wp_remote_retrieve_response_code( $res ),
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'https-status',
			__( 'Health: HTTPS', 'buildwire' ),
			'Whether the site address uses https, whether HTTPS works, and whether admin is forced to HTTPS.',
			array(),
			array(),
			static function () {
				return array(
					'site_https'      => 0 === strpos( home_url(), 'https://' ),
					'https_supported' => function_exists( 'wp_is_https_supported' ) ? wp_is_https_supported() : null,
					'force_ssl_admin' => force_ssl_admin(),
				);
			},
			$cap
		);

		$r::add(
			'health',
			'admin',
			'health-summary',
			__( 'Health: one-page summary', 'buildwire' ),
			'A quick overview: versions, updates waiting, Site Health counts, overdue cron, debug log size and maintenance mode.',
			array(),
			array(),
			static function () {
				$updates = function_exists( 'wp_get_update_data' ) ? wp_get_update_data() : array( 'counts' => array() );
				$health  = get_transient( 'health-check-site-status-result' );
				$log     = self::debug_log();
				return array(
					'wordpress'   => get_bloginfo( 'version' ),
					'php'         => PHP_VERSION,
					'updates'     => $updates['counts'],
					'site_health' => $health ? json_decode( (string) $health, true ) : null,
					'cron_overdue' => count( array_filter( wp_list_pluck( BuildWire_Ab_Admin::events(), 'overdue' ) ) ),
					'debug_log'   => $log ? size_format( filesize( $log ) ) : null,
					'maintenance' => is_array( get_option( self::MAINTENANCE_OPTION ) ) && ! empty( get_option( self::MAINTENANCE_OPTION )['on'] ),
				);
			},
			$cap
		);
	}

	/**
	 * This site's tables (with the table prefix).
	 *
	 * @return string[]
	 */
	public static function tables() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table list.
		return (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
	}

	/**
	 * Database.
	 */
	private static function database() {
		$r   = 'BuildWire_Reg';
		$cap = $r::cap( 'manage_options' );
		$table_ok = static function ( $name ) {
			return in_array( (string) $name, self::tables(), true );
		};
		$sizes = static function () {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table sizes.
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT TABLE_NAME AS name, TABLE_ROWS AS rows_approx, DATA_LENGTH + INDEX_LENGTH AS bytes, ENGINE AS engine, TABLE_COLLATION AS collation FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME LIKE %s ORDER BY bytes DESC', DB_NAME, $wpdb->esc_like( $wpdb->prefix ) . '%' ), ARRAY_A );
		};

		$r::add(
			'database',
			'admin',
			'db-overview',
			__( 'Database: overview', 'buildwire' ),
			'Database size, table count, server version and charset.',
			array(),
			array(),
			static function () use ( $sizes ) {
				global $wpdb;
				$rows = $sizes();
				return array(
					'tables'   => count( $rows ) ? count( $rows ) : count( self::tables() ),
					'size'     => size_format( array_sum( wp_list_pluck( $rows, 'bytes' ) ) ),
					'server'   => $wpdb->db_server_info(),
					'charset'  => $wpdb->charset,
					'collate'  => $wpdb->collate,
					'prefix'   => $wpdb->prefix,
				);
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'table-sizes',
			__( 'Database: table sizes', 'buildwire' ),
			'Each table\'s size and approximate rows, largest first.',
			array(),
			array(),
			static function () use ( $sizes ) {
				$rows = $sizes();
				foreach ( $rows as $i => $row ) {
					$rows[ $i ]['size'] = size_format( (int) $row['bytes'] );
				}
				return array( 'tables' => $rows );
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'list-tables',
			__( 'Database: list tables', 'buildwire' ),
			'Tables of this site, marking which belong to WordPress core.',
			array(),
			array(),
			static function () {
				global $wpdb;
				$core = array_values( $wpdb->tables( 'all' ) );
				$out  = array();
				foreach ( self::tables() as $t ) {
					$out[] = array(
						'name' => $t,
						'core' => in_array( $t, $core, true ),
					);
				}
				return array( 'tables' => $out );
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'table-schema',
			__( 'Database: table columns', 'buildwire' ),
			'Columns and indexes of one of this site\'s tables.',
			array( 'table' => $r::str( 'Table name from list-tables.' ) ),
			array( 'table' ),
			static function ( $a ) use ( $table_ok ) {
				global $wpdb;
				if ( ! $table_ok( $a['table'] ) ) {
					return BuildWire_Util::error( 'bad_table', __( 'That table does not belong to this site.', 'buildwire' ) );
				}
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema read.
				$cols = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', (string) $a['table'] ), ARRAY_A );
				$idx  = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', (string) $a['table'] ), ARRAY_A );
				// phpcs:enable
				return array(
					'columns' => $cols,
					'indexes' => array_values( array_unique( wp_list_pluck( (array) $idx, 'Key_name' ) ) ),
				);
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'index-health',
			__( 'Database: missing core indexes', 'buildwire' ),
			'Check that the main WordPress tables still have their standard indexes (missing ones slow the site).',
			array(),
			array(),
			static function () {
				global $wpdb;
				$expect = array(
					$wpdb->posts    => array( 'PRIMARY', 'post_name', 'type_status_date', 'post_parent', 'post_author' ),
					$wpdb->postmeta => array( 'PRIMARY', 'post_id', 'meta_key' ),
					$wpdb->options  => array( 'PRIMARY', 'option_name', 'autoload' ),
					$wpdb->comments => array( 'PRIMARY', 'comment_post_ID' ),
				);
				$out    = array();
				foreach ( $expect as $table => $keys ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- index read.
					$have = array_unique( wp_list_pluck( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ), ARRAY_A ), 'Key_name' ) );
					$miss = array_values( array_diff( $keys, $have ) );
					if ( $miss ) {
						$out[ $table ] = $miss;
					}
				}
				return array(
					'ok'      => ! $out,
					'missing' => $out,
				);
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'top-autoloaded-options',
			__( 'Database: largest autoloaded options', 'buildwire' ),
			'The 25 largest options loaded on every page, with the plugin they probably belong to.',
			array(),
			array(),
			static function () {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- diagnostics.
				$rows = $wpdb->get_results( "SELECT option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto-on','auto') ORDER BY bytes DESC LIMIT 25", ARRAY_A );
				foreach ( (array) $rows as $i => $row ) {
					$rows[ $i ]['size'] = size_format( (int) $row['bytes'] );
					$rows[ $i ]['hint'] = strtok( $row['option_name'], '_' );
				}
				return array( 'options' => $rows );
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'set-option-autoload',
			__( 'Database: stop autoloading an option', 'buildwire' ),
			'Turn autoload off (or on) for one large option, so it loads only when needed. Core and protected options are refused.',
			array(
				'name'     => $r::str( 'Option name.' ),
				'autoload' => $r::bool( 'Load on every page.' ),
			),
			array( 'name', 'autoload' ),
			static function ( $a ) {
				$name = (string) $a['name'];
				if ( BuildWire_Ab_Structure::secret_option( $name ) || in_array( $name, array( 'siteurl', 'home', 'blogname', 'active_plugins', 'template', 'stylesheet', 'rewrite_rules', 'cron', 'permalink_structure' ), true ) || null === get_option( $name, null ) ) {
					return BuildWire_Util::error( 'protected_option', __( 'That option is protected or does not exist.', 'buildwire' ) );
				}
				if ( ! function_exists( 'wp_set_option_autoload' ) ) {
					return BuildWire_Util::error( 'unavailable', __( 'Needs WordPress 6.4 or newer.', 'buildwire' ) );
				}
				return array( 'ok' => wp_set_option_autoload( $name, ! empty( $a['autoload'] ) ) );
			},
			$cap
		);

		$count = static function ( $sql_key ) {
			global $wpdb;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed cleanup counts.
			switch ( $sql_key ) {
				case 'orphan_postmeta':
					return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
				case 'orphan_rel':
					return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id LEFT JOIN {$wpdb->links} l ON l.link_id = tr.object_id WHERE p.ID IS NULL AND l.link_id IS NULL" );
				case 'revisions':
					return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
				case 'spam':
					return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved IN ('spam','trash')" );
				case 'trash':
					return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" );
			}
			// phpcs:enable
			return 0;
		};

		$r::add(
			'database',
			'admin',
			'cleanup-report',
			__( 'Database: what can be cleaned', 'buildwire' ),
			'Counts of orphaned post meta, orphaned term links, revisions, spam and trashed comments, and trashed posts.',
			array(),
			array(),
			static function () use ( $count ) {
				return array(
					'orphaned_postmeta'      => $count( 'orphan_postmeta' ),
					'orphaned_relationships' => $count( 'orphan_rel' ),
					'revisions'              => $count( 'revisions' ),
					'spam_and_trash_comments' => $count( 'spam' ),
					'trashed_posts'          => $count( 'trash' ),
				);
			},
			$cap
		);

		$r::add(
			'database',
			'destructive',
			'clean-orphaned-postmeta',
			__( 'Database: remove orphaned post meta', 'buildwire' ),
			'Delete post meta whose post no longer exists. Cannot be undone; a backup first is wise.',
			array( 'confirm' => $r::bool( 'Must be true.' ) ),
			array( 'confirm' ),
			static function () {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed cleanup.
				$n = $wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
				return array(
					'ok'      => false !== $n,
					'removed' => (int) $n,
				);
			},
			$cap
		);

		$r::add(
			'database',
			'destructive',
			'clean-orphaned-relationships',
			__( 'Database: remove orphaned term links', 'buildwire' ),
			'Delete category and tag links that point to posts that no longer exist. Cannot be undone.',
			array( 'confirm' => $r::bool( 'Must be true.' ) ),
			array( 'confirm' ),
			static function () {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fixed cleanup.
				$n = $wpdb->query( "DELETE tr FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id LEFT JOIN {$wpdb->links} l ON l.link_id = tr.object_id WHERE p.ID IS NULL AND l.link_id IS NULL" );
				return array(
					'ok'      => false !== $n,
					'removed' => (int) $n,
				);
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'revisions-count',
			__( 'Database: revisions per post', 'buildwire' ),
			'Posts with the most revisions.',
			array(),
			array(),
			static function () {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- diagnostics.
				$rows = $wpdb->get_results( "SELECT post_parent AS post_id, COUNT(*) AS revisions FROM {$wpdb->posts} WHERE post_type = 'revision' GROUP BY post_parent ORDER BY revisions DESC LIMIT 20", ARRAY_A );
				return array(
					'total' => (int) array_sum( wp_list_pluck( (array) $rows, 'revisions' ) ),
					'top'   => $rows,
				);
			},
			$cap
		);

		$r::add(
			'database',
			'destructive',
			'delete-old-revisions',
			__( 'Database: delete old revisions', 'buildwire' ),
			'Keep the newest N revisions of each post (default 5) and delete older ones. Cannot be undone.',
			array(
				'keep'    => $r::int( 'Revisions to keep per post, default 5.' ),
				'confirm' => $r::bool( 'Must be true.' ),
			),
			array( 'confirm' ),
			static function ( $a ) {
				global $wpdb;
				$keep = max( 0, isset( $a['keep'] ) ? (int) $a['keep'] : 5 );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- parents with revisions.
				$parents = $wpdb->get_col( "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'revision'" );
				$deleted = 0;
				foreach ( (array) $parents as $pid ) {
					$revs = wp_get_post_revisions( (int) $pid, array( 'order' => 'DESC' ) );
					foreach ( array_slice( $revs, $keep ) as $rev ) {
						if ( wp_delete_post_revision( $rev->ID ) ) {
							++$deleted;
						}
					}
				}
				return array(
					'ok'      => true,
					'deleted' => $deleted,
				);
			},
			$cap
		);

		$r::add(
			'database',
			'destructive',
			'spam-trash-cleanup',
			__( 'Database: empty spam and trash', 'buildwire' ),
			'Permanently delete spam and trashed comments, and posts in the trash for more than 30 days. Cannot be undone.',
			array( 'confirm' => $r::bool( 'Must be true.' ) ),
			array( 'confirm' ),
			static function () {
				$c = 0;
				foreach ( get_comments( array( 'status' => array( 'spam', 'trash' ), 'number' => 1000, 'fields' => 'ids' ) ) as $id ) {
					if ( wp_delete_comment( (int) $id, true ) ) {
						++$c;
					}
				}
				$p = 0;
				foreach ( get_posts( array( 'post_status' => 'trash', 'post_type' => 'any', 'numberposts' => 500, 'date_query' => array( array( 'column' => 'post_modified_gmt', 'before' => '30 days ago' ) ), 'fields' => 'ids' ) ) as $id ) {
					if ( wp_delete_post( (int) $id, true ) ) {
						++$p;
					}
				}
				return array(
					'ok'       => true,
					'comments' => $c,
					'posts'    => $p,
				);
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'optimize-tables',
			__( 'Database: optimise tables', 'buildwire' ),
			'Run OPTIMIZE TABLE on this site\'s tables to reclaim space after cleanups. May briefly lock tables on large sites.',
			array( 'confirm' => $r::bool( 'Must be true.' ) ),
			array( 'confirm' ),
			static function ( $a ) {
				global $wpdb;
				if ( empty( $a['confirm'] ) ) {
					return BuildWire_Util::error( 'buildwire_confirm', __( 'Optimising can briefly lock tables. Call again with confirm: true when the user agrees.', 'buildwire' ) );
				}
				$done = 0;
				foreach ( self::tables() as $t ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table maintenance.
					$wpdb->query( $wpdb->prepare( 'OPTIMIZE TABLE %i', $t ) );
					++$done;
				}
				return array(
					'ok'     => true,
					'tables' => $done,
				);
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'db-charset-report',
			__( 'Database: character sets', 'buildwire' ),
			'Tables whose collation differs from the site\'s (can break emoji or non-Latin text).',
			array(),
			array(),
			static function () use ( $sizes ) {
				global $wpdb;
				$out = array();
				foreach ( $sizes() as $row ) {
					if ( $wpdb->collate && $row['collation'] && $row['collation'] !== $wpdb->collate ) {
						$out[] = array(
							'table'     => $row['name'],
							'collation' => $row['collation'],
						);
					}
				}
				return array(
					'site_collation' => $wpdb->collate,
					'different'      => $out,
				);
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'transient-count',
			__( 'Database: transients in the options table', 'buildwire' ),
			'How many transients are stored and how many have expired.',
			array(),
			array(),
			static function () {
				global $wpdb;
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- diagnostics.
				$all     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_timeout_' ) . '%' ) );
				$expired = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) );
				// phpcs:enable
				return array(
					'with_expiry' => $all,
					'expired'     => $expired,
				);
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'largest-meta-keys',
			__( 'Database: largest custom fields', 'buildwire' ),
			'Post meta keys that take the most space, which often shows which plugin fills the database.',
			array(),
			array(),
			static function () {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- diagnostics.
				$rows = $wpdb->get_results( "SELECT meta_key, COUNT(*) AS rows_count, SUM(LENGTH(meta_value)) AS bytes FROM {$wpdb->postmeta} GROUP BY meta_key ORDER BY bytes DESC LIMIT 25", ARRAY_A );
				foreach ( (array) $rows as $i => $row ) {
					$rows[ $i ]['size'] = size_format( (int) $row['bytes'] );
				}
				return array( 'meta_keys' => $rows );
			},
			$cap
		);

		$r::add(
			'database',
			'admin',
			'search-replace',
			__( 'Database: search and replace', 'buildwire' ),
			'Replace text in post content, titles, excerpts, post meta and plain options, safely inside serialized data (for example after a domain change). A dry run unless apply is true. Protected options are skipped.',
			array(
				'search'  => $r::str( 'Text to find (at least 4 characters).' ),
				'replace' => $r::str( 'Replacement.' ),
				'apply'   => $r::bool( 'Write the change.' ),
			),
			array( 'search', 'replace' ),
			static function ( $a ) {
				global $wpdb;
				$find = (string) $a['search'];
				$to   = (string) $a['replace'];
				if ( strlen( $find ) < 4 ) {
					return BuildWire_Util::error( 'too_short', __( 'Search for at least 4 characters.', 'buildwire' ) );
				}
				$apply = ! empty( $a['apply'] );
				$swap  = static function ( $value ) use ( &$swap, $find, $to ) {
					if ( is_array( $value ) ) {
						foreach ( $value as $k => $v ) {
							$value[ $k ] = $swap( $v );
						}
						return $value;
					}
					if ( is_object( $value ) ) {
						return $value;
					}
					return is_string( $value ) ? str_replace( $find, $to, $value ) : $value;
				};
				$like   = '%' . $wpdb->esc_like( $find ) . '%';
				$counts = array( 'posts' => 0, 'postmeta' => 0, 'options' => 0 );
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- structured search-replace on fixed columns.
				$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content, post_title, post_excerpt FROM {$wpdb->posts} WHERE post_content LIKE %s OR post_title LIKE %s OR post_excerpt LIKE %s LIMIT 2000", $like, $like, $like ) );
				foreach ( (array) $posts as $p ) {
					++$counts['posts'];
					if ( $apply ) {
						$wpdb->update(
							$wpdb->posts,
							array(
								'post_content' => str_replace( $find, $to, $p->post_content ),
								'post_title'   => str_replace( $find, $to, $p->post_title ),
								'post_excerpt' => str_replace( $find, $to, $p->post_excerpt ),
							),
							array( 'ID' => $p->ID )
						);
						clean_post_cache( (int) $p->ID );
					}
				}
				$meta = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s LIMIT 5000", $like ) );
				foreach ( (array) $meta as $m ) {
					++$counts['postmeta'];
					if ( $apply ) {
						$v = maybe_unserialize( $m->meta_value );
						$wpdb->update( $wpdb->postmeta, array( 'meta_value' => maybe_serialize( $swap( $v ) ) ), array( 'meta_id' => $m->meta_id ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- updates by primary key.
					}
				}
				$opts = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_value LIKE %s LIMIT 2000", $like ) );
				foreach ( (array) $opts as $o ) {
					if ( BuildWire_Ab_Structure::secret_option( $o->option_name ) && ! in_array( $o->option_name, array( 'siteurl', 'home' ), true ) ) {
						continue;
					}
					++$counts['options'];
					if ( $apply ) {
						update_option( $o->option_name, $swap( maybe_unserialize( $o->option_value ) ) );
					}
				}
				// phpcs:enable
				if ( $apply ) {
					wp_cache_flush();
				}
				return array(
					'dry_run' => ! $apply,
					'matches' => $counts,
					'next'    => $apply ? 'Done. Clear any page cache.' : 'Show the user these counts, then call again with apply: true.',
				);
			},
			$cap
		);
	}

	/**
	 * Allowed folders: key => array( path, writable ).
	 *
	 * @return array
	 */
	public static function roots() {
		$uploads = wp_upload_dir();
		$roots   = array(
			'uploads'    => array( wp_normalize_path( $uploads['basedir'] ), true ),
			'theme'      => array( wp_normalize_path( get_template_directory() ), false ),
			'mu-plugins' => array( wp_normalize_path( WPMU_PLUGIN_DIR ), false ),
			'content'    => array( wp_normalize_path( WP_CONTENT_DIR ), false ),
		);
		if ( is_child_theme() ) {
			$roots['child-theme'] = array( wp_normalize_path( get_stylesheet_directory() ), true );
		}
		return $roots;
	}

	/**
	 * Resolve a path inside an allowed root.
	 *
	 * @param string $root  Root key.
	 * @param string $path  Relative path.
	 * @param bool   $write Needs write access.
	 * @return string|WP_Error Absolute path.
	 */
	public static function resolve( $root, $path, $write = false ) {
		$roots = self::roots();
		if ( ! isset( $roots[ $root ] ) ) {
			return BuildWire_Util::error( 'bad_root', __( 'Use one of the allowed folders from list-dir with no path.', 'buildwire' ), array( 'roots' => array_keys( $roots ) ) );
		}
		if ( $write && ! $roots[ $root ][1] ) {
			return BuildWire_Util::error( 'read_only_root', __( 'That folder is read only. Only uploads and a child theme can be written.', 'buildwire' ) );
		}
		$base = untrailingslashit( $roots[ $root ][0] );
		$path = ltrim( wp_normalize_path( (string) $path ), '/' );
		if ( false !== strpos( $path, '..' ) || false !== strpos( $path, "\0" ) ) {
			return BuildWire_Util::error( 'bad_path', __( 'That path is not allowed.', 'buildwire' ) );
		}
		$full = '' === $path ? $base : $base . '/' . $path;
		// Resolve symlinks on the nearest existing folder, so a link cannot point outside the root.
		$real_base = realpath( $base );
		$real_base = $real_base ? untrailingslashit( wp_normalize_path( $real_base ) ) : $base;
		$probe     = $full;
		$rest      = '';
		while ( ! file_exists( $probe ) && strlen( $probe ) > strlen( $base ) ) {
			$rest  = '/' . basename( $probe ) . $rest;
			$probe = dirname( $probe );
		}
		$real = realpath( $probe );
		$real = $real ? wp_normalize_path( $real ) . $rest : '';
		if ( '' === $real || ( $real !== $real_base && 0 !== strpos( $real . '/', $real_base . '/' ) ) ) {
			return BuildWire_Util::error( 'outside_root', __( 'That path leads outside the allowed folder.', 'buildwire' ) );
		}
		return $full;
	}

	/**
	 * File types that may be written.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function writable_type( $path ) {
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		return in_array( $ext, array( 'css', 'json', 'html', 'txt', 'md', 'svg' ), true ) && ! preg_match( '/\.(php|phtml|phar|htaccess|user\.ini)/i', $path );
	}

	/**
	 * Files.
	 */
	private static function files() {
		$r    = 'BuildWire_Reg';
		$cap  = $r::cap( 'manage_options' );
		$loc  = array(
			'root' => $r::str( 'uploads, theme, child-theme, mu-plugins or content.' ),
			'path' => $r::str( 'Path inside it, e.g. 2026/12 or style.css.' ),
		);
		$fs = static function () {
			global $wp_filesystem;
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( ! $wp_filesystem ) {
				WP_Filesystem();
			}
			return $wp_filesystem;
		};
		$walk = static function ( $dir, $depth, callable $each ) use ( &$walk ) {
			if ( $depth > 6 || ! is_dir( $dir ) ) {
				return;
			}
			foreach ( (array) scandir( $dir ) as $f ) {
				if ( '.' === $f || '..' === $f ) {
					continue;
				}
				$p = $dir . '/' . $f;
				if ( is_link( $p ) ) {
					continue;
				}
				if ( is_dir( $p ) ) {
					$walk( $p, $depth + 1, $each );
				} else {
					call_user_func( $each, $p );
				}
			}
		};

		$r::add(
			'files',
			'admin',
			'list-dir',
			__( 'Files: list a folder', 'buildwire' ),
			'Files and folders in an allowed folder. With no root, lists the allowed folders and which can be written.',
			$loc,
			array(),
			static function ( $a ) {
				if ( empty( $a['root'] ) ) {
					$out = array();
					foreach ( self::roots() as $k => $v ) {
						$out[ $k ] = array(
							'writable' => $v[1],
						);
					}
					return array( 'roots' => $out );
				}
				$dir = self::resolve( (string) $a['root'], isset( $a['path'] ) ? (string) $a['path'] : '' );
				if ( is_wp_error( $dir ) || ! is_dir( $dir ) ) {
					return is_wp_error( $dir ) ? $dir : BuildWire_Util::error( 'not_dir', __( 'Not a folder.', 'buildwire' ) );
				}
				$out = array();
				foreach ( array_slice( (array) scandir( $dir ), 0, 500 ) as $f ) {
					if ( '.' === $f || '..' === $f ) {
						continue;
					}
					$p     = $dir . '/' . $f;
					$out[] = array(
						'name' => $f,
						'type' => is_dir( $p ) ? 'dir' : 'file',
						'size' => is_file( $p ) ? filesize( $p ) : null,
						'date' => gmdate( 'Y-m-d H:i', (int) filemtime( $p ) ),
					);
				}
				return array( 'items' => $out );
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'read-file',
			__( 'Files: read a text file', 'buildwire' ),
			'Read a text file (up to 200 KB) inside an allowed folder. wp-config and files with secrets are outside the allowed folders.',
			$loc,
			array( 'root', 'path' ),
			static function ( $a ) {
				$f = self::resolve( (string) $a['root'], (string) $a['path'] );
				if ( is_wp_error( $f ) || ! is_file( $f ) ) {
					return is_wp_error( $f ) ? $f : BuildWire_Util::error( 'not_file', __( 'No such file.', 'buildwire' ) );
				}
				if ( filesize( $f ) > 200 * 1024 ) {
					return BuildWire_Util::error( 'too_big', __( 'That file is over 200 KB.', 'buildwire' ) );
				}
				$text = (string) file_get_contents( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local allowlisted file.
				if ( preg_match( '/[\x00-\x08\x0E-\x1F]/', substr( $text, 0, 2000 ) ) ) {
					return BuildWire_Util::error( 'binary', __( 'That is not a text file.', 'buildwire' ) );
				}
				return array(
					'path'    => (string) $a['path'],
					'content' => $text,
				);
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'file-info',
			__( 'Files: file details', 'buildwire' ),
			'Size, dates, permissions and type of one file.',
			$loc,
			array( 'root', 'path' ),
			static function ( $a ) {
				$f = self::resolve( (string) $a['root'], (string) $a['path'] );
				if ( is_wp_error( $f ) || ! file_exists( $f ) ) {
					return is_wp_error( $f ) ? $f : BuildWire_Util::error( 'not_found', __( 'Not found.', 'buildwire' ) );
				}
				return array(
					'size'        => is_file( $f ) ? size_format( filesize( $f ) ) : null,
					'modified'    => gmdate( 'Y-m-d H:i:s', (int) filemtime( $f ) ),
					'permissions' => substr( sprintf( '%o', fileperms( $f ) ), -4 ),
					'writable'    => wp_is_writable( $f ),
					'type'        => is_dir( $f ) ? 'dir' : wp_check_filetype( $f )['type'],
				);
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'search-files',
			__( 'Files: find files by name', 'buildwire' ),
			'Find files whose name contains some text inside an allowed folder (up to 200 results).',
			array(
				'root'  => $r::str( 'Allowed folder.' ),
				'query' => $r::str( 'Text in the file name.' ),
			),
			array( 'root', 'query' ),
			static function ( $a ) use ( $walk ) {
				$dir = self::resolve( (string) $a['root'], '' );
				if ( is_wp_error( $dir ) ) {
					return $dir;
				}
				$hits = array();
				$walk(
					$dir,
					0,
					static function ( $p ) use ( &$hits, $a, $dir ) {
						if ( count( $hits ) < 200 && false !== stripos( basename( $p ), (string) $a['query'] ) ) {
							$hits[] = substr( $p, strlen( $dir ) + 1 );
						}
					}
				);
				return array( 'files' => $hits );
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'write-file',
			__( 'Files: write a text file', 'buildwire' ),
			'Create or replace a CSS, JSON, HTML, TXT, MD or SVG file in uploads or a child theme. PHP and server config files are refused. The old content is returned so it can be put back.',
			array_merge( $loc, array( 'content' => $r::str( 'File content.' ) ) ),
			array( 'root', 'path', 'content' ),
			static function ( $a ) use ( $fs ) {
				$f = self::resolve( (string) $a['root'], (string) $a['path'], true );
				if ( is_wp_error( $f ) ) {
					return $f;
				}
				if ( ! self::writable_type( $f ) ) {
					return BuildWire_Util::error( 'bad_type', __( 'Only css, json, html, txt, md and svg files can be written.', 'buildwire' ) );
				}
				$content = (string) $a['content'];
				if ( preg_match( '/<\?php|<\?=|<script/i', $content ) ) {
					return BuildWire_Util::error( 'code_in_file', __( 'The content contains PHP or script, which is not accepted.', 'buildwire' ) );
				}
				$before = is_file( $f ) ? (string) file_get_contents( $f ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- backup of the previous content.
				wp_mkdir_p( dirname( $f ) );
				$ok = $fs()->put_contents( $f, $content, FS_CHMOD_FILE );
				return $ok ? array(
					'ok'       => true,
					'previous' => null === $before ? null : wp_html_excerpt( $before, 20000, '' ),
				) : BuildWire_Util::error( 'write_failed', __( 'Could not write the file.', 'buildwire' ) );
			},
			$cap
		);

		$r::add(
			'files',
			'destructive',
			'delete-file',
			__( 'Files: delete a file', 'buildwire' ),
			'Delete one file in uploads or a child theme. Cannot be undone.',
			array_merge( $loc, array( 'confirm' => $r::bool( 'Must be true.' ) ) ),
			array( 'root', 'path', 'confirm' ),
			static function ( $a ) {
				$f = self::resolve( (string) $a['root'], (string) $a['path'], true );
				if ( is_wp_error( $f ) || ! is_file( $f ) ) {
					return is_wp_error( $f ) ? $f : BuildWire_Util::error( 'not_file', __( 'No such file.', 'buildwire' ) );
				}
				wp_delete_file( $f );
				return array( 'ok' => ! file_exists( $f ) );
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'create-dir',
			__( 'Files: create a folder', 'buildwire' ),
			'Create a folder in uploads or a child theme.',
			$loc,
			array( 'root', 'path' ),
			static function ( $a ) {
				$f = self::resolve( (string) $a['root'], (string) $a['path'], true );
				return is_wp_error( $f ) ? $f : array( 'ok' => wp_mkdir_p( $f ) );
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'disk-usage',
			__( 'Files: disk usage', 'buildwire' ),
			'Size of uploads, plugins, themes and the whole wp-content folder.',
			array(),
			array(),
			static function () {
				$uploads = wp_upload_dir();
				$size    = static function ( $dir ) {
					return function_exists( 'get_dirsize' ) ? size_format( get_dirsize( $dir ) ) : null;
				};
				return array(
					'uploads' => $size( $uploads['basedir'] ),
					'plugins' => $size( WP_PLUGIN_DIR ),
					'themes'  => $size( get_theme_root() ),
					'content' => $size( WP_CONTENT_DIR ),
				);
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'largest-files',
			__( 'Files: largest files', 'buildwire' ),
			'The 20 largest files in an allowed folder (default uploads).',
			array( 'root' => $r::str( 'Allowed folder, default uploads.' ) ),
			array(),
			static function ( $a ) use ( $walk ) {
				$dir = self::resolve( isset( $a['root'] ) ? (string) $a['root'] : 'uploads', '' );
				if ( is_wp_error( $dir ) ) {
					return $dir;
				}
				$all = array();
				$walk(
					$dir,
					0,
					static function ( $p ) use ( &$all ) {
						$all[ $p ] = (int) filesize( $p );
					}
				);
				arsort( $all );
				$out = array();
				foreach ( array_slice( $all, 0, 20, true ) as $p => $b ) {
					$out[] = array(
						'file' => substr( $p, strlen( $dir ) + 1 ),
						'size' => size_format( $b ),
					);
				}
				return array( 'files' => $out );
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'wp-config-constants',
			__( 'Files: wp-config settings', 'buildwire' ),
			'Important wp-config constants (debug, memory, cron, file editing, SSL). Database credentials, keys and salts are never shown.',
			array(),
			array(),
			static function () {
				$out = array();
				foreach ( array( 'WP_DEBUG', 'WP_DEBUG_LOG', 'WP_DEBUG_DISPLAY', 'SCRIPT_DEBUG', 'WP_MEMORY_LIMIT', 'WP_MAX_MEMORY_LIMIT', 'DISABLE_WP_CRON', 'DISALLOW_FILE_EDIT', 'DISALLOW_FILE_MODS', 'FORCE_SSL_ADMIN', 'WP_POST_REVISIONS', 'AUTOSAVE_INTERVAL', 'EMPTY_TRASH_DAYS', 'WP_CACHE', 'WP_ENVIRONMENT_TYPE', 'AUTOMATIC_UPDATER_DISABLED', 'WP_AUTO_UPDATE_CORE', 'CONCATENATE_SCRIPTS' ) as $c ) {
					$out[ $c ] = defined( $c ) ? constant( $c ) : null;
				}
				return array( 'constants' => $out );
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'htaccess-read',
			__( 'Files: read .htaccess', 'buildwire' ),
			'The site\'s .htaccess rules (Apache and LiteSpeed). Read only.',
			array(),
			array(),
			static function () {
				$f = get_home_path() . '.htaccess';
				return file_exists( $f ) ? array( 'content' => (string) file_get_contents( $f ) ) : array( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- read-only.
					'content' => null,
					'note'    => 'No .htaccess (the server may be nginx).',
				);
			},
			static function () {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				return current_user_can( 'manage_options' ) ? true : BuildWire_Util::error( 'forbidden', __( 'Needs an administrator.', 'buildwire' ) );
			}
		);

		$r::add(
			'files',
			'admin',
			'robots-read',
			__( 'Files: read robots.txt', 'buildwire' ),
			'What robots.txt serves now, and whether a physical file overrides WordPress.',
			array(),
			array(),
			static function () {
				ob_start();
				do_action( 'do_robots' );
				$virtual = (string) ob_get_clean();
				return array(
					'served'        => file_exists( ABSPATH . 'robots.txt' ) ? (string) file_get_contents( ABSPATH . 'robots.txt' ) : $virtual, // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- read-only.
					'physical_file' => file_exists( ABSPATH . 'robots.txt' ),
					'added_by_bw'   => (string) get_option( self::ROBOTS_OPTION, '' ),
				);
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'robots-write',
			__( 'Files: add robots.txt rules', 'buildwire' ),
			'Add lines to the robots.txt WordPress serves (no file is written). Has no effect if a physical robots.txt exists. Empty text removes them.',
			array( 'rules' => $r::str( 'Lines such as "User-agent: GPTBot" and "Disallow: /".' ) ),
			array( 'rules' ),
			static function ( $a ) {
				$lines = array();
				foreach ( preg_split( '/\r?\n/', (string) $a['rules'] ) as $line ) {
					$line = trim( $line );
					if ( '' === $line || preg_match( '/^(user-agent|disallow|allow|sitemap|crawl-delay|#)\s*:?/i', $line ) ) {
						$lines[] = sanitize_text_field( $line );
					}
				}
				update_option( self::ROBOTS_OPTION, implode( "\n", $lines ), false );
				return array(
					'ok'       => true,
					'lines'    => count( array_filter( $lines ) ),
					'physical' => file_exists( ABSPATH . 'robots.txt' ),
				);
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'file-permissions-report',
			__( 'Files: permissions check', 'buildwire' ),
			'Whether key folders are writable (uploads must be, wp-config ideally not) and world-writable risks.',
			array(),
			array(),
			static function () {
				$uploads = wp_upload_dir();
				$cfg     = file_exists( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
				$mode    = static function ( $p ) {
					return file_exists( $p ) ? substr( sprintf( '%o', fileperms( $p ) ), -4 ) : null;
				};
				return array(
					'uploads'   => array( 'writable' => wp_is_writable( $uploads['basedir'] ), 'mode' => $mode( $uploads['basedir'] ) ),
					'plugins'   => array( 'writable' => wp_is_writable( WP_PLUGIN_DIR ), 'mode' => $mode( WP_PLUGIN_DIR ) ),
					'wp_config' => array( 'mode' => $mode( $cfg ), 'world_writable' => file_exists( $cfg ) && ( fileperms( $cfg ) & 0002 ) ),
				);
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'recent-changed-files',
			__( 'Files: recently changed', 'buildwire' ),
			'Files in wp-content changed in the last N days (default 7), newest first. Useful after a hack or a bad update.',
			array( 'days' => $r::int( 'Days, default 7.' ) ),
			array(),
			static function ( $a ) use ( $walk ) {
				$since = time() - max( 1, min( 90, isset( $a['days'] ) ? (int) $a['days'] : 7 ) ) * DAY_IN_SECONDS;
				$hits  = array();
				$walk(
					wp_normalize_path( WP_CONTENT_DIR ),
					0,
					static function ( $p ) use ( &$hits, $since ) {
						$t = (int) filemtime( $p );
						if ( $t >= $since ) {
							$hits[ $p ] = $t;
						}
					}
				);
				arsort( $hits );
				$out = array();
				foreach ( array_slice( $hits, 0, 100, true ) as $p => $t ) {
					$out[] = array(
						'file' => substr( $p, strlen( wp_normalize_path( WP_CONTENT_DIR ) ) + 1 ),
						'date' => gmdate( 'Y-m-d H:i', $t ),
					);
				}
				return array( 'files' => $out );
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'find-php-in-uploads',
			__( 'Files: PHP files in uploads', 'buildwire' ),
			'PHP files inside the uploads folder. Uploads should hold media only, so these are often malware.',
			array(),
			array(),
			static function () use ( $walk ) {
				$uploads = wp_upload_dir();
				$base    = wp_normalize_path( $uploads['basedir'] );
				$hits    = array();
				$walk(
					$base,
					0,
					static function ( $p ) use ( &$hits, $base ) {
						if ( preg_match( '/\.(php\d?|phtml|phar)$/i', $p ) && basename( $p ) !== 'index.php' ) {
							$hits[] = substr( $p, strlen( $base ) + 1 );
						}
					}
				);
				return array(
					'count' => count( $hits ),
					'files' => array_slice( $hits, 0, 200 ),
					'note'  => $hits ? 'Check each one with a security scanner before deleting.' : 'None found.',
				);
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'list-mu-plugins',
			__( 'Files: must-use plugins', 'buildwire' ),
			'Must-use plugins (always active, not shown on the Plugins screen).',
			array(),
			array(),
			static function () {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				$out = array();
				foreach ( get_mu_plugins() as $file => $p ) {
					$out[] = array(
						'file'    => $file,
						'name'    => $p['Name'],
						'version' => $p['Version'],
					);
				}
				return array( 'mu_plugins' => $out );
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'list-dropins',
			__( 'Files: drop-ins', 'buildwire' ),
			'Active drop-ins such as object-cache.php, advanced-cache.php and db.php.',
			array(),
			array(),
			static function () {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				return array( 'dropins' => array_keys( get_dropins() ) );
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'uploads-report',
			__( 'Files: uploads by month and type', 'buildwire' ),
			'How many files and how much space the uploads folder uses per year/month folder and per file type.',
			array(),
			array(),
			static function () use ( $walk ) {
				$uploads = wp_upload_dir();
				$base    = wp_normalize_path( $uploads['basedir'] );
				$months  = array();
				$types   = array();
				$walk(
					$base,
					0,
					static function ( $p ) use ( &$months, &$types, $base ) {
						$rel = substr( $p, strlen( $base ) + 1 );
						$key = preg_match( '#^(\d{4}/\d{2})/#', $rel, $m ) ? $m[1] : 'other';
						$ext = strtolower( pathinfo( $p, PATHINFO_EXTENSION ) );
						$sz  = (int) filesize( $p );
						$months[ $key ] = isset( $months[ $key ] ) ? $months[ $key ] + $sz : $sz;
						$types[ $ext ]  = isset( $types[ $ext ] ) ? $types[ $ext ] + 1 : 1;
					}
				);
				krsort( $months );
				arsort( $types );
				return array(
					'by_month' => array_map( 'size_format', array_slice( $months, 0, 24, true ) ),
					'by_type'  => $types,
				);
			},
			$cap
		);

		$r::add(
			'files',
			'admin',
			'theme-file-list',
			__( 'Files: active theme files', 'buildwire' ),
			'The active theme\'s templates, styles and scripts (block theme templates live in templates and parts).',
			array(),
			array(),
			static function () {
				$t = wp_get_theme();
				return array(
					'theme' => $t->get_stylesheet(),
					'files' => array_keys( (array) $t->get_files( array( 'php', 'css', 'html', 'json', 'js' ), 2 ) ),
				);
			},
			$cap
		);
	}
}
