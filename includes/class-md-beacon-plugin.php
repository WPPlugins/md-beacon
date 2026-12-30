<?php
/**
 * Plugin bootstrap.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin controller.
 */
class Plugin {
	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot the plugin.
	 *
	 * @return void
	 */
	public function boot() {
		if ( Migration::legacy_plugin_active() ) {
			Migration::deactivate_legacy_plugin();
		}
		if ( Migration::legacy_plugin_loaded() ) {
			Migration::register_conflict_notice();
			Router::init();
			return;
		}

		Migration::run();
		Installer::maybe_upgrade();
		Storage::ensure_directory();
		Llms::take_over_physical_file();
		Router::init();
		Scheduler::init();
		Sync::init();
		Rest::init();
		Diagnostics::init();
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy' ) );

		if ( is_admin() ) {
			require_once MD_BEACON_PATH . 'admin/class-md-beacon-admin.php';
			Admin::init();
		}
	}

	/**
	 * Describe locally stored plugin data for the privacy policy screen.
	 *
	 * @return void
	 */
	public static function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p>' . esc_html__( 'MD Beacon stores generated Markdown files, generation status, job queue records, and activity logs on this website. It does not send site content to external AI services.', 'md-beacon' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Public Markdown endpoints expose only content that is already publicly viewable. Drafts, private posts, password-protected posts, and excluded content are not published as Markdown.', 'md-beacon' ) . '</p>';
		wp_add_privacy_policy_content( 'MD Beacon', wp_kses_post( $content ) );
	}
}
