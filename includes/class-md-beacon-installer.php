<?php
/**
 * Activation, schema, and deactivation.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installer.
 */
class Installer {
	/**
	 * Items table.
	 *
	 * @return string
	 */
	public static function items_table() {
		global $wpdb;
		return $wpdb->prefix . 'md_beacon_items';
	}

	/**
	 * Jobs table.
	 *
	 * @return string
	 */
	public static function jobs_table() {
		global $wpdb;
		return $wpdb->prefix . 'md_beacon_jobs';
	}

	/**
	 * Activate plugin.
	 *
	 * @return void
	 */
	public static function activate() {
		Migration::deactivate_legacy_plugin();
		Migration::run( true );
		self::install_schema();
		if ( false === get_option( Settings::OPTION, false ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', false );
		}
		Storage::ensure_directory();
		Router::register_rewrites();
		flush_rewrite_rules();
		update_option( 'md_beacon_discovery_rewrite', '1', false );
		Scheduler::schedule_events();
		Discovery::seed_records();
		Queue::enqueue_missing();
		Llms::take_over_physical_file();
		Logger::log( 'activation', 'MD Beacon was activated and content discovery started.', 0, 'success' );
		update_option( 'md_beacon_db_version', MD_BEACON_DB_VERSION, false );
		if ( '' === (string) get_option( 'md_beacon_plugin_version', '' ) ) {
			update_option( 'md_beacon_plugin_version', MD_BEACON_VERSION, false );
		}
	}

	/**
	 * Deactivate plugin.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Scheduler::clear_events();
		flush_rewrite_rules();
	}

	/**
	 * Create or upgrade tables.
	 *
	 * @return void
	 */
	public static function install_schema() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$items   = self::items_table();
		$jobs    = self::jobs_table();
		$logs    = Logger::table();

		$sql_items = "CREATE TABLE {$items} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			object_type varchar(20) NOT NULL DEFAULT 'post',
			post_type varchar(50) NOT NULL DEFAULT '',
			title text NOT NULL,
			source_url text NOT NULL,
			markdown_url text NOT NULL,
			status varchar(32) NOT NULL DEFAULT 'not_generated',
			fingerprint varchar(64) NOT NULL DEFAULT '',
			file_name varchar(191) NOT NULL DEFAULT '',
			file_size bigint(20) unsigned NOT NULL DEFAULT 0,
			word_count int(10) unsigned NOT NULL DEFAULT 0,
			last_success_at datetime DEFAULT NULL,
			last_attempt_at datetime DEFAULT NULL,
			source_modified_at datetime DEFAULT NULL,
			duration_ms int(10) unsigned NOT NULL DEFAULT 0,
			retry_count int(10) unsigned NOT NULL DEFAULT 0,
			next_retry_at datetime DEFAULT NULL,
			failure_reason text NULL,
			excluded tinyint(1) NOT NULL DEFAULT 0,
			manual_edit tinyint(1) NOT NULL DEFAULT 0,
			lock_token varchar(64) NOT NULL DEFAULT '',
			lock_expires_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY object (object_type, object_id),
			KEY status (status),
			KEY post_type (post_type),
			KEY next_retry_at (next_retry_at)
		) {$charset};";

		$sql_jobs = "CREATE TABLE {$jobs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			item_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'queued',
			priority int(11) NOT NULL DEFAULT 10,
			attempts int(10) unsigned NOT NULL DEFAULT 0,
			available_at datetime NOT NULL,
			locked_at datetime DEFAULT NULL,
			lock_expires_at datetime DEFAULT NULL,
			lock_token varchar(64) NOT NULL DEFAULT '',
			last_error text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY item_id (item_id),
			KEY status_available (status, available_at)
		) {$charset};";

		$sql_logs = "CREATE TABLE {$logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			item_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event varchar(50) NOT NULL DEFAULT '',
			level varchar(20) NOT NULL DEFAULT 'info',
			message text NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY event (event),
			KEY created_at (created_at)
		) {$charset};";

		dbDelta( $sql_items );
		dbDelta( $sql_jobs );
		dbDelta( $sql_logs );
	}

	/**
	 * Upgrade schema when needed.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		Migration::run();
		if ( get_option( 'md_beacon_db_version' ) !== MD_BEACON_DB_VERSION ) {
			self::install_schema();
			update_option( 'md_beacon_db_version', MD_BEACON_DB_VERSION, false );
		}

		if ( '1' !== (string) get_option( 'md_beacon_discovery_rewrite', '' ) ) {
			add_action( 'init', array( __CLASS__, 'maybe_rewrite_discovery' ), 20 );
		}

		$previous = (string) get_option( 'md_beacon_plugin_version', '' );
		$refresh  = ( '1' !== (string) get_option( 'md_beacon_layout_refresh', '' ) );
		if ( MD_BEACON_VERSION === $previous && ! $refresh ) {
			return;
		}

		if ( '' === $previous || version_compare( $previous, '1.2.0', '<' ) || $refresh ) {
			self::mark_generated_files_outdated();
		}

		if ( '' === $previous || version_compare( $previous, MD_BEACON_VERSION, '<' ) || $refresh ) {
			self::serve_llms_by_default();
			Llms::take_over_physical_file();
		}

		update_option( 'md_beacon_layout_refresh', '1', false );
		update_option( 'md_beacon_plugin_version', MD_BEACON_VERSION, false );
		Llms::invalidate_cache();
	}

	/**
	 * Remove llms-full.txt support and drop unmodified demo Markdown from discovery.
	 *
	 * @return void
	 */
	public static function maybe_rewrite_discovery() {
		if ( '1' === (string) get_option( 'md_beacon_discovery_rewrite', '' ) ) {
			return;
		}

		$settings = get_option( Settings::OPTION, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		unset( $settings['enable_llms_full'], $settings['llms_full_max_items'], $settings['llms_full_max_bytes'] );
		if ( ! isset( $settings['exclude_default_content'] ) ) {
			$settings['exclude_default_content'] = 1;
		}
		update_option( Settings::OPTION, $settings, false );
		delete_transient( 'md_beacon_llms_full' );
		Discovery::seed_records();
		Router::register_rewrites();
		flush_rewrite_rules();
		update_option( 'md_beacon_discovery_rewrite', '1', false );
		Llms::invalidate_cache();
	}

	/**
	 * Serve llms.txt from MD Beacon unless the site chose to keep another file.
	 *
	 * @return void
	 */
	private static function serve_llms_by_default() {
		if ( '1' === (string) get_option( 'md_beacon_preserve_llms_mode', '' ) ) {
			return;
		}

		$settings = get_option( Settings::OPTION, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$mode = isset( $settings['llms_conflict_mode'] ) ? (string) $settings['llms_conflict_mode'] : 'detect';
		if ( 'keep' !== $mode ) {
			$settings['llms_conflict_mode'] = 'replace';
			$settings['enable_llms']        = 1;
			update_option( Settings::OPTION, $settings, false );
		}
	}

	/**
	 * Mark generated files outdated without starting a full rebuild.
	 *
	 * @return void
	 */
	private static function mark_generated_files_outdated() {
		global $wpdb;
		$table = self::items_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'outdated' WHERE status = 'generated' AND manual_edit = 0", $table ) );
		wp_cache_flush_group( 'md-beacon' );
	}
}
