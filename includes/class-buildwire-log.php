<?php
/**
 * Request log: one row per BuildWire tool call, with timing and outcome. Arguments and results
 * are never stored. Powers the Logs screen and the "client connected" signal.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tool call log.
 */
final class BuildWire_Log {

	const MAX_ROWS = 50000;

	/**
	 * Refusals already logged in this request, keyed by ability and code.
	 *
	 * @var array
	 */
	private static $refused = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'buildwire_log_refusal', array( __CLASS__, 'refused' ), 10, 2 );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'buildwire_log';
	}

	/**
	 * Create or upgrade the table. Called from BuildWire_History::install().
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			key_id varchar(32) NOT NULL DEFAULT '',
			client varchar(100) NOT NULL DEFAULT '',
			ability varchar(100) NOT NULL DEFAULT '',
			toolset varchar(40) NOT NULL DEFAULT '',
			action varchar(10) NOT NULL DEFAULT 'execute',
			ok tinyint(1) NOT NULL DEFAULT 1,
			error_code varchar(60) NOT NULL DEFAULT '',
			duration_ms int(10) unsigned NOT NULL DEFAULT 0,
			bytes_out int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY key_id (key_id)
		) {$charset};"
		);
	}

	/**
	 * Days to keep log rows.
	 *
	 * @return int
	 */
	public static function retention_days() {
		$settings = BuildWire_Admin::settings();
		return max( 1, min( 365, (int) $settings['log_days'] ) );
	}

	/**
	 * Record one call.
	 *
	 * @param string $ability     Ability name.
	 * @param string $action      execute, discover or info.
	 * @param bool   $ok          Succeeded.
	 * @param string $error_code  Error code when it failed.
	 * @param int    $duration_ms Time taken.
	 * @param int    $bytes_out   Size of the JSON result.
	 */
	public static function add( $ability, $action, $ok, $error_code, $duration_ms, $bytes_out ) {
		global $wpdb;
		$key    = BuildWire_Auth::current_key();
		$meta   = BuildWire_Gate::meta( $ability );
		$client = $key ? (string) $key['name'] : ( is_user_logged_in() ? wp_get_current_user()->user_login : '' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table, one insert per tool call.
		$wpdb->insert(
			self::table(),
			array(
				'created_at'  => current_time( 'mysql', true ),
				'key_id'      => $key ? (string) $key['id'] : '',
				'client'      => substr( $client, 0, 100 ),
				'ability'     => substr( (string) $ability, 0, 100 ),
				'toolset'     => $meta['toolset'],
				'action'      => substr( (string) $action, 0, 10 ),
				'ok'          => $ok ? 1 : 0,
				'error_code'  => substr( (string) $error_code, 0, 60 ),
				'duration_ms' => max( 0, (int) $duration_ms ),
				'bytes_out'   => max( 0, (int) $bytes_out ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d' )
		);
		if ( $key && $ok && empty( $key['first_call'] ) ) {
			BuildWire_Auth::mark_first_call( (string) $key['id'] );
		}
		/**
		 * Fires after a tool call is written to the request log.
		 *
		 * @since 1.3.1
		 *
		 * @param array $entry ability, action, ok, error_code, duration_ms, bytes_out, key_id,
		 *                     client, toolset, request_id. Arguments and results are never included.
		 */
		do_action(
			'buildwire_call_logged',
			array(
				'ability'     => (string) $ability,
				'action'      => (string) $action,
				'ok'          => (bool) $ok,
				'error_code'  => (string) $error_code,
				'duration_ms' => max( 0, (int) $duration_ms ),
				'bytes_out'   => max( 0, (int) $bytes_out ),
				'key_id'      => $key ? (string) $key['id'] : '',
				'client'      => $client,
				'toolset'     => $meta['toolset'],
				'request_id'  => BuildWire_History::request_id(),
			)
		);
	}

	/**
	 * Log a refused call once per request, ability and reason. Add-ons that wrap BuildWire's
	 * permission checks call this (or fire the buildwire_log_refusal action) so their refusals
	 * appear on the Logs screen next to BuildWire's own.
	 *
	 * @param string          $ability Ability name.
	 * @param WP_Error|string $error   The refusal, or its error code.
	 * @return void
	 */
	public static function refused( $ability, $error = '' ) {
		$code = is_wp_error( $error ) ? (string) $error->get_error_code() : sanitize_key( (string) $error );
		$code = '' === $code ? 'forbidden' : $code;
		$slot = (string) $ability . '|' . $code;
		if ( isset( self::$refused[ $slot ] ) ) {
			return;
		}
		self::$refused[ $slot ] = true;
		self::add( (string) $ability, 'execute', false, $code, 0, 0 );
	}

	/**
	 * Run an ability callback and log it.
	 *
	 * @param string   $ability Ability name.
	 * @param callable $run     Callback returning the result.
	 * @param string   $action  Action label.
	 * @return mixed
	 */
	public static function timed( $ability, callable $run, $action = 'execute' ) {
		$start  = microtime( true );
		$result = call_user_func( $run );
		$ok     = ! is_wp_error( $result );
		$json   = $ok ? wp_json_encode( $result ) : '';
		self::add( $ability, $action, $ok, $ok ? '' : $result->get_error_code(), (int) round( ( microtime( true ) - $start ) * 1000 ), $json ? strlen( $json ) : 0 );
		return $result;
	}

	/**
	 * Delete old rows and keep the table under the cap.
	 */
	public static function prune() {
		global $wpdb;
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::retention_days() * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, pruning job.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, $cutoff ) );
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		if ( $count > self::MAX_ROWS ) {
			$edge = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d', $table, self::MAX_ROWS - 1 ) );
			if ( $edge ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id < %d', $table, $edge ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Delete every row.
	 */
	public static function purge() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::table() ) );
	}

	/**
	 * Stats for a period.
	 *
	 * @param int $hours Period length.
	 * @return array
	 */
	public static function stats( $hours ) {
		global $wpdb;
		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - (int) $hours * HOUR_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin screen only.
		$row    = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS requests, SUM(ok) AS ok, AVG(duration_ms) AS avg_ms, SUM(bytes_out) AS bytes, COUNT(DISTINCT NULLIF(key_id, %s)) AS clients FROM %i WHERE created_at >= %s', '', $table, $since ), ARRAY_A );
		$top    = $wpdb->get_results( $wpdb->prepare( 'SELECT ability, COUNT(*) AS calls FROM %i WHERE created_at >= %s GROUP BY ability ORDER BY calls DESC LIMIT 5', $table, $since ), ARRAY_A );
		$errors = $wpdb->get_results( $wpdb->prepare( 'SELECT error_code, COUNT(*) AS calls FROM %i WHERE created_at >= %s AND ok = 0 GROUP BY error_code ORDER BY calls DESC LIMIT 5', $table, $since ), ARRAY_A );
		// phpcs:enable
		$requests = (int) ( $row ? $row['requests'] : 0 );
		return array(
			'requests' => $requests,
			'success'  => $requests ? round( (int) $row['ok'] / $requests * 100, 1 ) : 0,
			'avg_ms'   => $requests ? (int) round( (float) $row['avg_ms'] ) : 0,
			'tokens'   => (int) round( (int) ( $row ? $row['bytes'] : 0 ) / 4 ),
			'clients'  => (int) ( $row ? $row['clients'] : 0 ),
			'top'      => $top ? $top : array(),
			'errors'   => $errors ? $errors : array(),
		);
	}

	/**
	 * Rows for the table.
	 *
	 * @param array $args limit, offset, ok (''|'1'|'0').
	 * @return array
	 */
	public static function rows( array $args ) {
		global $wpdb;
		$limit  = max( 1, min( 200, isset( $args['limit'] ) ? (int) $args['limit'] : 50 ) );
		$offset = max( 0, isset( $args['offset'] ) ? (int) $args['offset'] : 0 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin screen only.
		if ( isset( $args['ok'] ) && '' !== $args['ok'] ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ok = %d ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), (int) $args['ok'], $limit, $offset ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $limit, $offset ), ARRAY_A );
		}
		// phpcs:enable
		return $rows ? $rows : array();
	}

	/**
	 * Row count.
	 *
	 * @param string $ok Filter ('' for all).
	 * @return int
	 */
	public static function count( $ok = '' ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin screen only.
		if ( '' !== $ok ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ok = %d', self::table(), (int) $ok ) );
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) );
		// phpcs:enable
	}

	/**
	 * Keys with at least one call in the last N days.
	 *
	 * @param int $days Days.
	 * @return int
	 */
	public static function active_clients( $days = 7 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin screen only.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT key_id) FROM %i WHERE key_id <> %s AND ok = 1 AND created_at >= %s', self::table(), '', gmdate( 'Y-m-d H:i:s', time() - (int) $days * DAY_IN_SECONDS ) ) );
	}
}
