<?php
/**
 * Idempotent migration from Markdown Relay.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Moves Markdown Relay records onto MD Beacon identifiers without deleting source data.
 */
class Migration {
	/**
	 * Legacy plugin basename.
	 */
	const LEGACY_PLUGIN = 'markdown-relay/markdown-relay.php';

	/**
	 * Run migration when it is safe to do so.
	 *
	 * @param bool $allow_loaded_legacy Whether activation may migrate while the old plugin is still loaded but inactive.
	 * @return void
	 */
	public static function run( $allow_loaded_legacy = false ) {
		if ( self::legacy_plugin_active() ) {
			self::deactivate_legacy_plugin();
		}
		if ( self::legacy_plugin_active() ) {
			return;
		}
		if ( ! $allow_loaded_legacy && self::legacy_plugin_loaded() ) {
			return;
		}

		self::migrate_tables();
		self::migrate_options();
		self::migrate_storage();
		self::clear_legacy_cron();
		update_option( 'md_beacon_migrated', '1', false );
	}

	/**
	 * Whether the previous plugin is loaded in this request.
	 *
	 * @return bool
	 */
	public static function legacy_plugin_loaded() {
		return defined( 'MARKDOWN_RELAY_FILE' );
	}

	/**
	 * Whether the previous plugin is still active.
	 *
	 * @return bool
	 */
	public static function legacy_plugin_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( self::LEGACY_PLUGIN );
	}

	/**
	 * Show a conflict notice and keep MD Beacon dormant.
	 *
	 * @return void
	 */
	public static function register_conflict_notice() {
		add_action(
			'admin_notices',
			static function () {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Markdown Relay was still loaded for this request, so MD Beacon served the public Markdown files and will finish migrating after the next page load.', 'md-beacon' ) . '</p></div>';
			}
		);
	}

	/**
	 * Deactivate the previous plugin so both copies cannot serve the same URLs.
	 *
	 * @return void
	 */
	public static function deactivate_legacy_plugin() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active( self::LEGACY_PLUGIN ) ) {
			deactivate_plugins( self::LEGACY_PLUGIN, true );
		}
	}

	/**
	 * Rename legacy tables when the new tables are absent or empty.
	 *
	 * @return void
	 */
	private static function migrate_tables() {
		global $wpdb;

		$map = array(
			'markdown_relay_items' => 'md_beacon_items',
			'markdown_relay_jobs'  => 'md_beacon_jobs',
			'markdown_relay_logs'  => 'md_beacon_logs',
		);

		foreach ( $map as $legacy_suffix => $modern_suffix ) {
			$legacy = $wpdb->prefix . $legacy_suffix;
			$modern = $wpdb->prefix . $modern_suffix;
			if ( ! self::valid_table_name( $legacy ) || ! self::valid_table_name( $modern ) ) {
				continue;
			}
			if ( ! self::table_exists( $legacy ) ) {
				continue;
			}
			if ( self::table_exists( $modern ) ) {
				if ( self::table_count( $modern ) > 0 || 0 === self::table_count( $legacy ) ) {
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes an empty table created before migration finished.
				$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $modern ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Renames the existing plugin table and keeps its rows.
			$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $legacy, $modern ) );
		}
	}

	/**
	 * Copy legacy options when the MD Beacon option is not already stored.
	 *
	 * @return void
	 */
	private static function migrate_options() {
		$map = array(
			'markdown_relay_settings'          => 'md_beacon_settings',
			'markdown_relay_db_version'        => 'md_beacon_db_version',
			'markdown_relay_plugin_version'    => 'md_beacon_plugin_version',
			'markdown_relay_runtime'           => 'md_beacon_runtime',
			'markdown_relay_storage_key'       => 'md_beacon_storage_key',
			'markdown_relay_discovery_rewrite' => 'md_beacon_discovery_rewrite',
			'markdown_relay_llms_takeover'     => 'md_beacon_llms_takeover',
		);

		foreach ( $map as $legacy => $modern ) {
			if ( false !== get_option( $modern, false ) ) {
				continue;
			}
			$value = get_option( $legacy, false );
			if ( false === $value ) {
				continue;
			}
			if ( 'markdown_relay_settings' === $legacy && is_array( $value ) && isset( $value['schedule'] ) ) {
				$value['schedule'] = self::map_schedule( (string) $value['schedule'] );
			}
			add_option( $modern, $value, '', false );
			if ( 'markdown_relay_settings' === $legacy ) {
				update_option( 'md_beacon_preserve_llms_mode', '1', false );
			}
		}
	}

	/**
	 * Copy generated files into the MD Beacon storage folder.
	 *
	 * @return void
	 */
	private static function migrate_storage() {
		$uploads = wp_upload_dir();
		$slug    = Storage::directory_slug();
		$legacy  = trailingslashit( $uploads['basedir'] ) . 'markdown-relay/' . $slug;
		$modern  = trailingslashit( $uploads['basedir'] ) . 'md-beacon/' . $slug;

		if ( ! is_dir( $legacy ) ) {
			update_option( 'md_beacon_storage_mode', 'modern', false );
			return;
		}

		if ( is_dir( $modern ) && self::directory_has_markdown( $modern ) ) {
			update_option( 'md_beacon_storage_mode', 'modern', false );
			return;
		}

		if ( self::copy_directory( $legacy, $modern ) && self::directory_has_markdown( $modern ) === self::directory_has_markdown( $legacy ) ) {
			update_option( 'md_beacon_storage_mode', 'modern', false );
			Storage::ensure_directory();
			return;
		}

		update_option( 'md_beacon_storage_mode', 'legacy', false );
	}

	/**
	 * Remove leftover Markdown Relay cron events.
	 *
	 * @return void
	 */
	private static function clear_legacy_cron() {
		wp_clear_scheduled_hook( 'markdown_relay_process_queue' );
		wp_clear_scheduled_hook( 'markdown_relay_maintenance' );
	}

	/**
	 * Map a legacy schedule name.
	 *
	 * @param string $schedule Schedule key.
	 * @return string
	 */
	public static function map_schedule( $schedule ) {
		$map = array(
			'markdown_relay_one_minute'      => 'md_beacon_one_minute',
			'markdown_relay_five_minutes'    => 'md_beacon_five_minutes',
			'markdown_relay_fifteen_minutes' => 'md_beacon_fifteen_minutes',
		);
		return isset( $map[ $schedule ] ) ? $map[ $schedule ] : $schedule;
	}

	/**
	 * Whether a table name is safe to interpolate.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private static function valid_table_name( $table ) {
		return (bool) preg_match( '/^[A-Za-z0-9_]+$/', $table );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration checks whether a plugin table exists before renaming it.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		return $found === $table;
	}

	/**
	 * Count rows in a plugin table.
	 *
	 * @param string $table Table name.
	 * @return int
	 */
	private static function table_count( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration inspects a plugin table before renaming it.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}

	/**
	 * Whether a storage directory contains Markdown or a takeover backup.
	 *
	 * @param string $dir Directory.
	 * @return bool
	 */
	private static function directory_has_markdown( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return false;
		}
		$files = glob( trailingslashit( $dir ) . '*' );
		if ( ! is_array( $files ) ) {
			return false;
		}
		foreach ( $files as $file ) {
			$base = basename( $file );
			if ( 'index.php' === $base || '.htaccess' === $base || 'web.config' === $base ) {
				continue;
			}
			if ( is_file( $file ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Copy a directory without deleting the source.
	 *
	 * @param string $from Source directory.
	 * @param string $to   Destination directory.
	 * @return bool
	 */
	private static function copy_directory( $from, $to ) {
		if ( ! wp_mkdir_p( $to ) ) {
			return false;
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $from, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ( $iterator as $file ) {
			$target = $to . substr( $file->getPathname(), strlen( $from ) );
			if ( $file->isDir() ) {
				if ( ! wp_mkdir_p( $target ) ) {
					return false;
				}
				continue;
			}
			$directory = dirname( $target );
			if ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) {
				return false;
			}
			if ( ! copy( $file->getPathname(), $target ) ) {
				return false;
			}
		}

		return true;
	}
}
