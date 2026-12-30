<?php
/**
 * Plugin Name:       MD Beacon – Automatic Markdown & LLMs.txt
 * Description:       Creates clean Markdown and llms.txt files for AI tools. Visitors still see your normal pages.
 * Version:           1.2.2
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Smart Leading Solutions LLC
 * Author URI:        https://smartleading.net/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       md-beacon
 * Domain Path:       /languages
 *
 * @package MDBeacon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'MD_BEACON_FILE' ) ) {
	if ( function_exists( 'add_action' ) ) {
		$md_beacon_duplicate = __FILE__;
		add_action(
			'admin_notices',
			static function () use ( $md_beacon_duplicate ) {
				$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
				if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				echo '<div class="notice notice-error"><p>' . esc_html(
					sprintf(
						/* translators: 1: active plugin folder, 2: duplicate plugin folder. */
						__( 'MD Beacon is installed twice. The copy in "%1$s" is running; the copy in "%2$s" was not loaded. Deactivate and delete the copy you do not need.', 'md-beacon' ),
						basename( dirname( MD_BEACON_FILE ) ),
						basename( dirname( $md_beacon_duplicate ) )
					)
				) . '</p></div>';
			}
		);
	}
	return;
}

define( 'MD_BEACON_VERSION', '1.2.2' );
define( 'MD_BEACON_FILE', __FILE__ );
define( 'MD_BEACON_PATH', plugin_dir_path( __FILE__ ) );
define( 'MD_BEACON_URL', plugin_dir_url( __FILE__ ) );
define( 'MD_BEACON_BASENAME', plugin_basename( __FILE__ ) );
define( 'MD_BEACON_DB_VERSION', '1.0.1' );

require_once MD_BEACON_PATH . 'includes/class-md-beacon-settings.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-sanitizer.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-filesystem.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-migration.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-cache.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-logger.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-installer.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-visibility.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-storage.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-converter.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-normalizer.php';
require_once MD_BEACON_PATH . 'includes/adapters/class-md-beacon-adapters.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-extractor.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-discovery.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-queue.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-retry.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-generator.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-sync.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-llms.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-router.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-scheduler.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-diagnostics.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-rest.php';
require_once MD_BEACON_PATH . 'includes/class-md-beacon-plugin.php';

register_activation_hook( __FILE__, array( 'MDBeacon\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MDBeacon\\Installer', 'deactivate' ) );

/**
 * Public helper: whether a post may be represented as Markdown.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function md_beacon_is_publicly_eligible( $post_id ) {
	return MDBeacon\Visibility::is_post_eligible( (int) $post_id );
}

/**
 * Public helper: Markdown URL for a post.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function md_beacon_get_markdown_url( $post_id ) {
	return MDBeacon\Visibility::markdown_url_for_post( (int) $post_id );
}

add_action(
	'plugins_loaded',
	static function () {
		MDBeacon\Plugin::instance()->boot();
	}
);
