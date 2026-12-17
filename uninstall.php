<?php
/**
 * Remove BuildWire data on uninstall: settings, keys, fonts, page CSS, preview links,
 * transients the change history and request log tables, on every site of a network. Pages built with
 * BuildWire stay; they are ordinary Elementor or block pages.
 *
 * @package BuildWire
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove BuildWire data from the current site.
 */
function buildwire_uninstall_site() {
	global $wpdb, $wp_filesystem;
	foreach ( array( 'buildwire_settings', 'buildwire_keys', 'buildwire_db_version', 'buildwire_server_error', 'buildwire_fonts', 'buildwire_onboarding', 'buildwire_activation_redirect', 'buildwire_oauth_clients', 'buildwire_safety', 'buildwire_tools_off', 'buildwire_maintenance', 'buildwire_robots', 'buildwire_site_context', 'buildwire_whats_new', 'buildwire_since' ) as $buildwire_option ) {
		delete_option( $buildwire_option );
	}
	delete_metadata( 'user', 0, 'buildwire_seen_news', '', true );
	delete_metadata( 'user', 0, 'buildwire_hide_more', '', true );
	delete_metadata( 'user', 0, 'buildwire_hide_addon_note', '', true );
	delete_metadata( 'user', 0, 'buildwire_nudges', '', true );
	foreach ( array( '_buildwire_css', '_buildwire_layout', '_buildwire_preview', '_buildwire_state', '_buildwire_credit' ) as $buildwire_meta_key ) {
		delete_post_meta_by_key( $buildwire_meta_key );
	}
	// Transients: site check, new-key notices, OAuth codes and app metadata.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- removing the plugin's own transients on uninstall.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_buildwire_' ) . '%', $wpdb->esc_like( '_transient_timeout_buildwire_' ) . '%' ) );
	$buildwire_uploads = wp_upload_dir();
	$buildwire_fonts   = trailingslashit( $buildwire_uploads['basedir'] ) . 'buildwire-fonts';
	if ( is_dir( $buildwire_fonts ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( WP_Filesystem() && $wp_filesystem ) {
			$wp_filesystem->delete( $buildwire_fonts, true );
		}
	}
	wp_clear_scheduled_hook( 'buildwire_prune_history' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- dropping the plugin's own table on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'buildwire_changes' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- dropping the plugin's own table on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'buildwire_log' ) );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $buildwire_site_id ) {
		switch_to_blog( $buildwire_site_id );
		buildwire_uninstall_site();
		restore_current_blog();
	}
} else {
	buildwire_uninstall_site();
}
