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
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY created_at (created_at)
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
		$key = BuildWire_Auth::current_key();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table insert.
		$wpdb->insert(
			self::table(),
			array(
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
			),
			array( '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d' )
		);
		return (int) $wpdb->insert_id;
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
	 * @param array $args post_id, limit, offset.
	 * @return array
	 */
	public static function list_changes( array $args = array() ) {
		global $wpdb;
		$limit   = isset( $args['limit'] ) ? max( 1, min( 200, (int) $args['limit'] ) ) : 50;
		$offset  = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		$post_id = isset( $args['post_id'] ) ? (int) $args['post_id'] : 0;
		if ( $post_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table read.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created_at, user_id, key_name, ability, post_id, summary, state, undo_of, undone_by FROM %i WHERE post_id = %d ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $post_id, $limit, $offset ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table read.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created_at, user_id, key_name, ability, post_id, summary, state, undo_of, undone_by FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $limit, $offset ), ARRAY_A );
		}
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
		$label   = sprintf(
			/* translators: 1: change id, 2: original summary. */
			__( 'Undid change #%1$d: %2$s', 'buildwire' ),
			(int) $change_id,
			$change['summary']
		);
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
