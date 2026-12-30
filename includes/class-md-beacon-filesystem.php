<?php
/**
 * Site-root file restoration.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Restores a previously moved llms.txt file through the WordPress filesystem API.
 */
class Filesystem {
	/**
	 * Copy a backup file to the site llms.txt path when that path is empty.
	 *
	 * @param string $backup Absolute backup path.
	 * @return bool
	 */
	public static function restore_llms_file( $backup ) {
		$target = trailingslashit( ABSPATH ) . 'llms.txt';
		if ( file_exists( $target ) || ! is_readable( $backup ) ) {
			return file_exists( $target );
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		global $wp_filesystem;
		if ( ! WP_Filesystem() || ! $wp_filesystem ) {
			return false;
		}

		$contents = $wp_filesystem->get_contents( $backup );
		if ( ! is_string( $contents ) ) {
			return false;
		}

		return (bool) $wp_filesystem->put_contents( $target, $contents, FS_CHMOD_FILE );
	}
}
