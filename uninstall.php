<?php
/**
 * Uninstall cleanup.
 *
 * @package MDBeacon
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$md_beacon_settings = get_option( 'md_beacon_settings', array() );
$md_beacon_delete   = is_array( $md_beacon_settings ) && ! empty( $md_beacon_settings['delete_data_on_uninstall'] );
$md_beacon_uploads  = wp_upload_dir();
$md_beacon_key      = get_option( 'md_beacon_storage_key', '' );
$md_beacon_blog     = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;
$md_beacon_backup   = '';
if ( is_string( $md_beacon_key ) && preg_match( '/^[a-z0-9]{32}$/', $md_beacon_key ) ) {
	$md_beacon_backup = trailingslashit( $md_beacon_uploads['basedir'] ) . 'md-beacon/' . $md_beacon_blog . '-' . $md_beacon_key . '/llms-previous.txt';
}
if ( '' === $md_beacon_backup || ! is_readable( $md_beacon_backup ) ) {
	$md_beacon_legacy_key = get_option( 'markdown_relay_storage_key', '' );
	if ( is_string( $md_beacon_legacy_key ) && preg_match( '/^[a-z0-9]{32}$/', $md_beacon_legacy_key ) ) {
		$md_beacon_backup = trailingslashit( $md_beacon_uploads['basedir'] ) . 'markdown-relay/' . $md_beacon_blog . '-' . $md_beacon_legacy_key . '/llms-previous.txt';
	}
}
if ( get_option( 'md_beacon_llms_takeover' ) && $md_beacon_backup && ! file_exists( ABSPATH . 'llms.txt' ) && is_readable( $md_beacon_backup ) ) {
	require_once __DIR__ . '/includes/class-md-beacon-filesystem.php';
	MDBeacon\Filesystem::restore_llms_file( $md_beacon_backup );
}
delete_option( 'md_beacon_llms_takeover' );

if ( ! $md_beacon_delete ) {
	return;
}

/**
 * Drop MD Beacon tables after clearing cached query results.
 *
 * @return void
 */
function md_beacon_uninstall_drop_tables() {
	global $wpdb;

	wp_cache_delete( 'md_beacon_all', 'md-beacon' );
	wp_cache_flush_group( 'md-beacon' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes the plugin tables on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'md_beacon_items' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes the plugin tables on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'md_beacon_jobs' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes the plugin tables on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'md_beacon_logs' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes leftover tables from the previous plugin name.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'markdown_relay_items' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes leftover tables from the previous plugin name.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'markdown_relay_jobs' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes leftover tables from the previous plugin name.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'markdown_relay_logs' ) );
}

md_beacon_uninstall_drop_tables();

delete_option( 'md_beacon_settings' );
delete_option( 'md_beacon_db_version' );
delete_option( 'md_beacon_plugin_version' );
delete_option( 'md_beacon_runtime' );
delete_option( 'md_beacon_storage_key' );
delete_option( 'md_beacon_discovery_rewrite' );
delete_option( 'md_beacon_storage_mode' );
delete_option( 'md_beacon_migrated' );
delete_option( 'md_beacon_preserve_llms_mode' );
delete_option( 'md_beacon_layout_refresh' );
delete_option( 'markdown_relay_settings' );
delete_option( 'markdown_relay_db_version' );
delete_option( 'markdown_relay_plugin_version' );
delete_option( 'markdown_relay_runtime' );
delete_option( 'markdown_relay_storage_key' );
delete_option( 'markdown_relay_discovery_rewrite' );
delete_option( 'markdown_relay_llms_takeover' );
delete_transient( 'md_beacon_llms_index' );
delete_transient( 'md_beacon_llms_full' );
delete_transient( 'md_beacon_worker_lock' );
wp_clear_scheduled_hook( 'md_beacon_process_queue' );
wp_clear_scheduled_hook( 'md_beacon_maintenance' );
wp_clear_scheduled_hook( 'markdown_relay_process_queue' );
wp_clear_scheduled_hook( 'markdown_relay_maintenance' );

$md_beacon_uploads = wp_upload_dir();
foreach ( array( 'md-beacon', 'markdown-relay' ) as $md_beacon_folder ) {
	$md_beacon_dir = trailingslashit( $md_beacon_uploads['basedir'] ) . $md_beacon_folder;
	if ( is_dir( $md_beacon_dir ) ) {
		$md_beacon_iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $md_beacon_dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $md_beacon_iterator as $md_beacon_file ) {
			if ( $md_beacon_file->isDir() ) {
				rmdir( $md_beacon_file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} else {
				wp_delete_file( $md_beacon_file->getPathname() );
			}
		}
		rmdir( $md_beacon_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
