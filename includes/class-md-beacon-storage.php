<?php
/**
 * Protected Markdown file storage.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * File storage outside the plugin directory.
 */
class Storage {
	/**
	 * Storage directory for the current site.
	 *
	 * @return string
	 */
	public static function directory() {
		$uploads = wp_upload_dir();
		$folder  = ( 'legacy' === (string) get_option( 'md_beacon_storage_mode', 'modern' ) ) ? 'markdown-relay' : 'md-beacon';
		return trailingslashit( $uploads['basedir'] ) . $folder . '/' . self::directory_slug();
	}

	/**
	 * Unguessable per-site folder name.
	 *
	 * Web servers that ignore the deny files (for example Nginx) could
	 * otherwise serve stored Markdown directly. A random folder name keeps
	 * file URLs unguessable, so requests go through the visibility checks.
	 *
	 * @return string
	 */
	public static function directory_slug() {
		$blog_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;
		$key     = get_option( 'md_beacon_storage_key', '' );
		if ( ! is_string( $key ) || ! preg_match( '/^[a-z0-9]{32}$/', $key ) ) {
			$key = strtolower( wp_generate_password( 32, false, false ) );
			update_option( 'md_beacon_storage_key', $key, true );
		}
		return $blog_id . '-' . $key;
	}

	/**
	 * Ensure storage exists and is not directly public.
	 *
	 * @return bool
	 */
	public static function ensure_directory() {
		$dir = self::directory();
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$root = dirname( self::directory() );
		self::write_protection_files( $root );
		self::write_protection_files( $dir );
		return is_dir( $dir ) && wp_is_writable( $dir );
	}

	/**
	 * Write deny files.
	 *
	 * @param string $dir Directory.
	 * @return void
	 */
	private static function write_protection_files( $dir ) {
		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$htaccess = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents( $htaccess, "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$webconfig = trailingslashit( $dir ) . 'web.config';
		if ( ! file_exists( $webconfig ) ) {
			$xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n<system.webServer>\n<authorization>\n<deny users=\"*\" />\n</authorization>\n</system.webServer>\n</configuration>\n";
			file_put_contents( $webconfig, $xml ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * File name for an item.
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @return string
	 */
	public static function file_name( $object_type, $object_id ) {
		return sanitize_file_name( $object_type . '-' . absint( $object_id ) . '.md' );
	}

	/**
	 * Absolute file path.
	 *
	 * @param string $file_name File name.
	 * @return string
	 */
	public static function path_for( $file_name ) {
		$file_name = sanitize_file_name( $file_name );
		$base      = wp_normalize_path( self::directory() );
		$path      = wp_normalize_path( trailingslashit( $base ) . $file_name );
		if ( 0 !== strpos( $path, $base ) ) {
			return '';
		}
		return $path;
	}

	/**
	 * Atomically write Markdown.
	 *
	 * @param string $file_name File name.
	 * @param string $markdown  Markdown.
	 * @return array|\WP_Error
	 */
	public static function write( $file_name, $markdown ) {
		if ( ! self::ensure_directory() ) {
			return new \WP_Error( 'storage_unwritable', __( 'Markdown storage is not writable.', 'md-beacon' ) );
		}

		$markdown = Sanitizer::sanitize_markdown( $markdown );
		if ( is_wp_error( $markdown ) ) {
			return $markdown;
		}

		$path = self::path_for( $file_name );
		if ( '' === $path ) {
			return new \WP_Error( 'invalid_path', __( 'Invalid Markdown storage path.', 'md-beacon' ) );
		}

		$tmp     = $path . '.tmp';
		$written = file_put_contents( $tmp, $markdown, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === $written ) {
			return new \WP_Error( 'write_failed', __( 'Unable to write the Markdown file.', 'md-beacon' ) );
		}

		$backup = $path . '.bak';
		if ( file_exists( $path ) ) {
			if ( file_exists( $backup ) ) {
				wp_delete_file( $backup );
			}
			if ( ! rename( $path, $backup ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				wp_delete_file( $tmp );
				return new \WP_Error( 'rename_failed', __( 'Unable to replace the Markdown file.', 'md-beacon' ) );
			}
		}

		if ( ! rename( $tmp, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			if ( file_exists( $backup ) ) {
				rename( $backup, $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			}
			wp_delete_file( $tmp );
			return new \WP_Error( 'rename_failed', __( 'Unable to replace the Markdown file.', 'md-beacon' ) );
		}

		if ( file_exists( $backup ) ) {
			wp_delete_file( $backup );
		}

		return array(
			'path'       => $path,
			'file_size'  => (int) filesize( $path ),
			'word_count' => str_word_count( wp_strip_all_tags( $markdown ) ),
		);
	}

	/**
	 * Read Markdown if the file exists.
	 *
	 * @param string $file_name File name.
	 * @return string
	 */
	public static function read( $file_name ) {
		$path = self::path_for( $file_name );
		if ( '' === $path || ! file_exists( $path ) ) {
			return '';
		}
		$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return is_string( $contents ) ? $contents : '';
	}

	/**
	 * Delete a stored file.
	 *
	 * @param string $file_name File name.
	 * @return void
	 */
	public static function delete( $file_name ) {
		$path = self::path_for( $file_name );
		if ( $path && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Total stored Markdown size.
	 *
	 * @return int
	 */
	public static function total_size() {
		global $wpdb;
		$cache_key = 'md_beacon_total_size';
		$cached    = wp_cache_get( $cache_key, 'md-beacon' );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$table = Installer::items_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$size  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(file_size),0) FROM %i WHERE status IN ('generated','outdated')", $table ) );
		wp_cache_set( $cache_key, $size, 'md-beacon', 300 );
		return $size;
	}
}
