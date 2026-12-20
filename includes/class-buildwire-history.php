<?php
/**
 * Change history: a before-snapshot of every AI change, the activity log, and undo.
 *
 * @package BuildWire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and restores page snapshots.
 */
final class BuildWire_History {

	const CRON_HOOK = 'buildwire_prune_history';

	/**
	 * Request id of this PHP request, set on first use.
	 *
	 * @var string
	 */
	private static $request_id = '';

	/**
	 * Post meta keys captured in every snapshot.
	 *
	 * @return string[]
	 */
	public static function meta_keys() {
		$keys = array(
			'_elementor_data',
			'_elementor_page_settings',
			'_elementor_edit_mode',
			'_elementor_template_type',
			'_elementor_version',
			'_wp_page_template',
			'_thumbnail_id',
			'_buildwire_layout',
		);
		/**
		 * Filter the post meta keys BuildWire snapshots before a change.
		 *
		 * @param string[] $keys Meta keys.
		 */
		return array_values( array_unique( (array) apply_filters( 'buildwire_snapshot_meta_keys', $keys ) ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'buildwire_changes';
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'read_session' ), 5, 3 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'prune' ) );
		add_action( self::CRON_HOOK, array( 'BuildWire_Log', 'prune' ) );
		$installed = get_option( 'buildwire_db_version' );
		if ( $installed !== BUILDWIRE_DB_VERSION ) {
			if ( $installed && version_compare( (string) $installed, '2', '<' ) ) {
				// Show the "What's new in 1.3" window once to each admin after the update.
				update_option( 'buildwire_whats_new', '1.3.0', false );
				// Sites upgrading from 1.2 keep the direct tool list their clients already know.
				$settings = get_option( BuildWire_Admin::OPTION, array() );
				$settings = is_array( $settings ) ? $settings : array();
				if ( ! isset( $settings['tool_mode'] ) ) {
					$settings['tool_mode'] = 'direct';
					update_option( BuildWire_Admin::OPTION, $settings );
				}
			}
			self::install();
		}
	}

	/**
	 * Create or upgrade the table and schedule pruning.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			key_id varchar(32) NOT NULL DEFAULT '',
			key_name varchar(100) NOT NULL DEFAULT '',
			ability varchar(100) NOT NULL DEFAULT '',
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			summary varchar(255) NOT NULL DEFAULT '',
			snapshot longtext NULL,
			state varchar(20) NOT NULL DEFAULT 'applied',
			undo_of bigint(20) unsigned NOT NULL DEFAULT 0,
			undone_by bigint(20) unsigned NOT NULL DEFAULT 0,
			request_id varchar(100) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY created_at (created_at),
			KEY request_id (request_id)
		) {$charset};";
		dbDelta( $sql );
		BuildWire_Log::install();
		update_option( 'buildwire_db_version', BUILDWIRE_DB_VERSION, false );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Remove the cron event.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Days to keep snapshots.
	 *
	 * @return int
	 */
	public static function retention_days() {
		$settings = BuildWire_Admin::settings();
		return max( 1, min( 365, (int) $settings['retention_days'] ) );
	}

	/**
	 * Delete records older than the retention window.
	 */
	public static function prune() {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::retention_days() * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, pruning job.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), $cutoff ) );
	}

	/**
	 * Capture the full state of a post, or a marker that it does not exist yet.
	 *
	 * @param int $post_id Post id, 0 for a page that is about to be created.
	 * @return array
	 */
	public static function capture( $post_id ) {
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return array( 'exists' => false );
		}
		$meta = array();
		foreach ( self::meta_keys() as $key ) {
			if ( metadata_exists( 'post', $post->ID, $key ) ) {
				$meta[ $key ] = get_post_meta( $post->ID, $key, true );
			}
		}
		return array(
			'exists' => true,
			'post'   => array(
				'post_title'   => $post->post_title,
				'post_content' => $post->post_content,
				'post_excerpt' => $post->post_excerpt,
				'post_status'  => $post->post_status,
				'post_name'    => $post->post_name,
				'post_parent'  => (int) $post->post_parent,
				'menu_order'   => (int) $post->menu_order,
			),
			'meta'   => $meta,
		);
	}

	/**
	 * Id that groups the changes of one MCP session or, without one, of one PHP request.
	 *
	 * An MCP client sends its session id in the Mcp-Session-Id header on every call after
	 * initialize, so every change made in that session shares "mcp:<id>". Other requests
	 * (WP-CLI, wp-admin, a client without sessions) get "req:<uuid>", new for each PHP request.
	 * The header is the client's own claim and is used for grouping only, never to decide access:
	 * use key_id and user_id for that.
	 *
	 * @return string At most 100 characters of A-Z, a-z, 0-9 and . _ : -
	 */
	public static function request_id() {
		if ( '' === self::$request_id ) {
			$session = isset( $_SERVER['HTTP_MCP_SESSION_ID'] ) ? preg_replace( '/[^A-Za-z0-9._:-]/', '', sanitize_text_field( wp_unslash( $_SERVER['HTTP_MCP_SESSION_ID'] ) ) ) : '';
			self::$request_id = '' !== $session ? 'mcp:' . substr( $session, 0, 90 ) : 'req:' . wp_generate_uuid4();
		}
		/**
		 * Filter the id that groups the changes of one session or request.
		 *
		 * @since 1.3.1
		 *
		 * @param string $request_id "mcp:<session id>" or "req:<uuid>".
		 */
		$id = (string) apply_filters( 'buildwire_request_id', self::$request_id );
		return substr( (string) preg_replace( '/[^A-Za-z0-9._:-]/', '', $id ), 0, 100 );
	}

	/**
	 * Take the MCP session id from a request to BuildWire's MCP route, also when the request is
	 * dispatched inside PHP (rest_do_request) rather than over HTTP.
	 *
	 * @param mixed           $response Response so far.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed Unchanged response.
	 */
	public static function read_session( $response, $handler, $request ) {
		if ( $request instanceof WP_REST_Request && 0 === strpos( (string) $request->get_route(), '/' . BuildWire_Server::NS . '/' ) ) {
			$session = preg_replace( '/[^A-Za-z0-9._:-]/', '', (string) $request->get_header( 'mcp-session-id' ) );
			if ( '' !== $session ) {
				self::$request_id = 'mcp:' . substr( $session, 0, 90 );
			}
		}
		return $response;
	}

	/**
	 * Store a change record.
	 *
	 * @param string $ability  Ability name.
	 * @param int    $post_id  Affected post.
	 * @param array  $snapshot State before the change.
	 * @param string $summary  Human summary.
	 * @param int    $undo_of  Change id this record undoes.
	 * @return int Change id.
	 */
	public static function record( $ability, $post_id, array $snapshot, $summary, $undo_of = 0 ) {
		global $wpdb;
		$key     = BuildWire_Auth::current_key();
		$request = self::request_id();
		$row     = array(
			'created_at' => current_time( 'mysql', true ),
			'user_id'    => get_current_user_id(),
			'key_id'     => $key ? $key['id'] : '',
			'key_name'   => $key ? $key['name'] : self::client_label(),
			'ability'    => substr( (string) $ability, 0, 100 ),
			'post_id'    => (int) $post_id,
			'summary'    => substr( sanitize_text_field( $summary ), 0, 255 ),
			'snapshot'   => wp_json_encode( $snapshot ),
			'state'      => 'applied',
			'undo_of'    => (int) $undo_of,
			'request_id' => $request,
		);
		$formats = array( '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table insert.
		$wpdb->insert( self::table(), $row, $formats );
		$change_id = (int) $wpdb->insert_id;
		if ( ! $change_id && false !== strpos( (string) $wpdb->last_error, 'request_id' ) ) {
			// The table upgrade has not run yet (for example a read-only database user during the
			// update): keep recording without the new column rather than losing the change.
			$insert = $row;
			unset( $insert['request_id'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table insert.
			$wpdb->insert( self::table(), $insert, array_slice( $formats, 0, 10 ) );
			$change_id = (int) $wpdb->insert_id;
			delete_option( 'buildwire_db_version' );
		}
		if ( $change_id ) {
			unset( $row['snapshot'] );
			$row['id'] = $change_id;
			/**
			 * Fires after a change is stored in the history table (also for undo records).
			 *
			 * @since 1.3.1
			 *
			 * @param int    $change_id Change id.
			 * @param string $ability   Ability name, for example buildwire/build-page or buildwire/undo.
			 * @param array  $context   The stored row without the snapshot: id, created_at (UTC), user_id,
			 *                          key_id, key_name, ability, post_id, summary, state, undo_of, request_id.
			 */
			do_action( 'buildwire_change_recorded', $change_id, (string) $ability, $row );
		}
		return $change_id;
	}

	/**
	 * Label for changes made without a BuildWire key.
	 *
	 * @return string
	 */
	private static function client_label() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'WP-CLI';
		}
		if ( function_exists( 'wp_is_application_passwords_available' ) && did_action( 'application_password_did_authenticate' ) ) {
			return 'Application Password';
		}
		return 'WordPress session';
	}

	/**
	 * Fetch one change.
	 *
	 * @param int $id Change id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table read.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * List changes, newest first.
	 *
	 * @param array $args post_id, request_id, limit, offset.
	 * @return array
	 */
	public static function list_changes( array $args = array() ) {
		global $wpdb;
		$limit   = isset( $args['limit'] ) ? max( 1, min( 200, (int) $args['limit'] ) ) : 50;
		$offset  = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
		$request = isset( $args['request_id'] ) ? substr( (string) preg_replace( '/[^A-Za-z0-9._:-]/', '', (string) $args['request_id'] ), 0, 100 ) : '';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table read.
		if ( $post_id && '' !== $request ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created_at, user_id, key_name, ability, post_id, summary, state, undo_of, undone_by, request_id FROM %i WHERE post_id = %d AND request_id = %s ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $post_id, $request, $limit, $offset ), ARRAY_A );
		} elseif ( $post_id ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created_at, user_id, key_name, ability, post_id, summary, state, undo_of, undone_by, request_id FROM %i WHERE post_id = %d ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $post_id, $limit, $offset ), ARRAY_A );
		} elseif ( '' !== $request ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created_at, user_id, key_name, ability, post_id, summary, state, undo_of, undone_by, request_id FROM %i WHERE request_id = %s ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $request, $limit, $offset ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created_at, user_id, key_name, ability, post_id, summary, state, undo_of, undone_by, request_id FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $limit, $offset ), ARRAY_A );
		}
		// phpcs:enable
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count all changes.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table count.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) );
	}

	/**
	 * Restore a snapshot onto a post.
	 *
	 * @param int   $post_id  Post id.
	 * @param array $snapshot Snapshot from capture().
	 * @return true|WP_Error
	 */
	public static function restore( $post_id, array $snapshot ) {
		if ( empty( $snapshot['exists'] ) ) {
			if ( get_post( $post_id ) ) {
				$trashed = wp_trash_post( $post_id );
				if ( ! $trashed ) {
					return BuildWire_Util::error( 'undo_failed', __( 'The page created by this change could not be moved to the trash.', 'buildwire' ) );
				}
			}
			return true;
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return BuildWire_Util::error( 'undo_missing', __( 'The page for this change no longer exists.', 'buildwire' ) );
		}
		if ( 'trash' === $post->post_status ) {
			wp_untrash_post( $post_id );
		}
		$fields       = isset( $snapshot['post'] ) && is_array( $snapshot['post'] ) ? $snapshot['post'] : array();
		$fields['ID'] = $post_id;
		$result       = wp_update_post( wp_slash( $fields ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$meta = isset( $snapshot['meta'] ) && is_array( $snapshot['meta'] ) ? $snapshot['meta'] : array();
		foreach ( self::meta_keys() as $key ) {
			if ( array_key_exists( $key, $meta ) ) {
				update_post_meta( $post_id, $key, wp_slash( $meta[ $key ] ) );
			} else {
				delete_post_meta( $post_id, $key );
			}
		}
		BuildWire_Elementor::flush_post( $post_id );
		clean_post_cache( $post_id );
		return true;
	}

	/**
	 * Undo a change. The undo itself is recorded, so it can be undone again.
	 *
	 * @param int $change_id Change id.
	 * @return array|WP_Error
	 */
	public static function undo( $change_id ) {
		global $wpdb;
		$change = self::get( $change_id );
		if ( ! $change ) {
			return BuildWire_Util::error( 'undo_not_found', __( 'That change id was not found. List changes with buildwire/activity-log.', 'buildwire' ) );
		}
		if ( 'undone' === $change['state'] ) {
			return BuildWire_Util::error( 'undo_already', __( 'This change has already been undone. Undo the undo record to redo it.', 'buildwire' ), array( 'undone_by' => (int) $change['undone_by'] ) );
		}
		$snapshot = json_decode( (string) $change['snapshot'], true );
		if ( ! is_array( $snapshot ) ) {
			return BuildWire_Util::error( 'undo_expired', __( 'The snapshot for this change has expired.', 'buildwire' ) );
		}
		$post_id = (int) $change['post_id'];
		$allowed = BuildWire_Site::allow_change(
			'buildwire/undo',
			$post_id,
			sprintf( 'Undo change #%d', (int) $change_id ),
			array( 'undo_of' => (int) $change_id )
		);
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		// Undo may not put a page live that the client could not publish itself.
		$live     = array( 'publish', 'future', 'private' );
		$restored = isset( $snapshot['post']['post_status'] ) ? (string) $snapshot['post']['post_status'] : '';
		$now      = get_post_status( $post_id );
		if ( ! empty( $snapshot['exists'] ) && in_array( $restored, $live, true ) && ! in_array( $now, $live, true ) ) {
			$allowed = BuildWire_Auth::can_publish( $post_id, true );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
		}
		$current = self::capture( $post_id );
		$result  = self::restore( $post_id, $snapshot );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$original = self::is_redoable( $change ) ? self::get( (int) $change['undo_of'] ) : null;
		if ( $original ) {
			$label = sprintf(
				/* translators: 1: change id, 2: original summary. */
				__( 'Redid change #%1$d: %2$s', 'buildwire' ),
				(int) $original['id'],
				$original['summary']
			);
		} else {
			$label = sprintf(
				/* translators: 1: change id, 2: original summary. */
				__( 'Undid change #%1$d: %2$s', 'buildwire' ),
				(int) $change_id,
				$change['summary']
			);
		}
		$undo_id = self::record( 'buildwire/undo', $post_id, $current, $label, (int) $change_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table update.
		$wpdb->update(
			self::table(),
			array(
				'state'     => 'undone',
				'undone_by' => $undo_id,
			),
			array( 'id' => (int) $change_id ),
			array( '%s', '%d' ),
			array( '%d' )
		);
		$later = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_id = %d AND id > %d AND id <> %d AND state = %s', self::table(), $post_id, (int) $change_id, $undo_id, 'applied' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table read.
		$out   = array(
			'undone_change' => (int) $change_id,
			'undo_change'   => $undo_id,
			'post_id'       => $post_id,
			'restored'      => empty( $snapshot['exists'] ) ? 'page moved to trash' : 'page restored to its state before the change',
		);
		if ( $later > 0 ) {
			$out['note'] = sprintf(
				/* translators: %d: number of changes. */
				__( '%d later change(s) on this page were made after the undone change; the page is now back to its state before the undone change, so those later edits are gone too. Undo this undo record to bring them back.', 'buildwire' ),
				$later
			);
		}
		if ( $post_id && get_post( $post_id ) ) {
			$out = array_merge( $out, BuildWire_Util::links( $post_id ) );
		}
		return $out;
	}

	/**
	 * Is this change an undo record that can be reversed (shown as Redo): an applied undo of an
	 * ordinary change. An applied undo of an undo record is a redo, and reversing it is an undo.
	 *
	 * @param array $change Change row.
	 * @return bool
	 */
	public static function is_redoable( array $change ) {
		if ( 'buildwire/undo' !== (string) $change['ability'] || (int) $change['undo_of'] < 1 || 'applied' !== (string) $change['state'] ) {
			return false;
		}
		$target = self::get( (int) $change['undo_of'] );
		return $target && 'buildwire/undo' !== (string) $target['ability'];
	}

	/**
	 * Follow a change's undo chain to the record that is in effect now.
	 *
	 * @param array $change Change row.
	 * @return array{tip:array,depth:int} The applied record at the end of the chain, and how many
	 *                                    undo steps lead there (odd: the change is undone now).
	 */
	public static function chain( array $change ) {
		$tip   = $change;
		$depth = 0;
		while ( 'undone' === (string) $tip['state'] && (int) $tip['undone_by'] > 0 && $depth < 50 ) {
			$next = self::get( (int) $tip['undone_by'] );
			if ( ! $next ) {
				break;
			}
			$tip = $next;
			++$depth;
		}
		return array(
			'tip'   => $tip,
			'depth' => $depth,
		);
	}

	/**
	 * Redo an undone change. Accepts the undone change id or the id of the undo record. Runs an
	 * undo of the record now in effect, with the same checks and history as undo, so a redo can
	 * be undone again.
	 *
	 * @param int $change_id Undone change id, or the id of its undo record.
	 * @return array|WP_Error
	 */
	public static function redo( $change_id ) {
		$change = self::get( $change_id );
		if ( ! $change ) {
			return BuildWire_Util::error( 'undo_not_found', __( 'That change id was not found. List changes with buildwire/activity-log.', 'buildwire' ) );
		}
		if ( self::is_redoable( $change ) ) {
			return self::undo( (int) $change['id'] );
		}
		if ( 'buildwire/undo' !== (string) $change['ability'] ) {
			$chain = self::chain( $change );
			if ( 1 === $chain['depth'] % 2 && 'applied' === (string) $chain['tip']['state'] ) {
				return self::undo( (int) $chain['tip']['id'] );
			}
		}
		return BuildWire_Util::error( 'redo_unavailable', __( 'There is nothing to redo for this change. Only an undone change can be redone.', 'buildwire' ) );
	}

	/**
	 * Most recent applied change id for a post.
	 *
	 * @param int $post_id Post id.
	 * @return int
	 */
	public static function last_for_post( $post_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table read.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE post_id = %d AND state = %s ORDER BY id DESC LIMIT 1', self::table(), $post_id, 'applied' ) );
	}
}
