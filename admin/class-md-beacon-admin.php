<?php
/**
 * WordPress admin screens.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI.
 */
class Admin {
	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'admin_post_md_beacon_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_md_beacon_save_markdown', array( __CLASS__, 'save_markdown' ) );
		add_action( 'admin_post_md_beacon_download', array( __CLASS__, 'download' ) );
		add_action( 'admin_post_md_beacon_item_action', array( __CLASS__, 'item_action' ) );
		add_action( 'admin_init', array( __CLASS__, 'redirect_legacy_screens' ) );
	}

	/**
	 * Send old Markdown Relay admin URLs to the MD Beacon screens.
	 *
	 * @return void
	 */
	public static function redirect_legacy_screens() {
		if ( ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map  = array(
			'markdown-relay'             => 'md-beacon',
			'markdown-relay-files'       => 'md-beacon-files',
			'markdown-relay-failed'      => 'md-beacon-failed',
			'markdown-relay-settings'    => 'md-beacon-settings',
			'markdown-relay-logs'        => 'md-beacon-logs',
			'markdown-relay-diagnostics' => 'md-beacon-diagnostics',
			'markdown-relay-preview'     => 'md-beacon-preview',
		);
		if ( ! isset( $map[ $page ] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$target = admin_url( 'admin.php?page=' . $map[ $page ] );
		if ( isset( $_GET['item_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$target = add_query_arg( 'item_id', absint( $_GET['item_id'] ), $target ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * Admin menu.
	 *
	 * @return void
	 */
	public static function menu() {
		add_menu_page(
			__( 'MD Beacon – Automatic Markdown & LLMs.txt', 'md-beacon' ),
			__( 'MD Beacon', 'md-beacon' ),
			'manage_options',
			'md-beacon',
			array( __CLASS__, 'render_dashboard' ),
			'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik0yIDRoMi4yTDcgOC4yIDkuOCA0SDEydjEySDkuOFY3LjZMNyAxMS42IDQuMiA3LjZWMTZIMnpNMTQuNSA0aDJ2Ny41SDE5TDE1LjUgMTYgMTIgMTEuNWgyLjV6Ii8+PC9zdmc+',
			58
		);
		add_submenu_page( 'md-beacon', __( 'Dashboard', 'md-beacon' ), __( 'Dashboard', 'md-beacon' ), 'manage_options', 'md-beacon', array( __CLASS__, 'render_dashboard' ) );
		add_submenu_page( 'md-beacon', __( 'Markdown Files', 'md-beacon' ), __( 'Markdown Files', 'md-beacon' ), 'manage_options', 'md-beacon-files', array( __CLASS__, 'render_files' ) );
		add_submenu_page( 'md-beacon', __( 'Failed Files', 'md-beacon' ), __( 'Failed Files', 'md-beacon' ), 'manage_options', 'md-beacon-failed', array( __CLASS__, 'render_failed' ) );
		add_submenu_page( 'md-beacon', __( 'Settings', 'md-beacon' ), __( 'Settings', 'md-beacon' ), 'manage_options', 'md-beacon-settings', array( __CLASS__, 'render_settings' ) );
		add_submenu_page( 'md-beacon', __( 'Activity Logs', 'md-beacon' ), __( 'Activity Logs', 'md-beacon' ), 'manage_options', 'md-beacon-logs', array( __CLASS__, 'render_logs' ) );
		add_submenu_page( 'md-beacon', __( 'Diagnostics', 'md-beacon' ), __( 'Diagnostics', 'md-beacon' ), 'manage_options', 'md-beacon-diagnostics', array( __CLASS__, 'render_diagnostics' ) );
		add_submenu_page( '', __( 'Edit Markdown', 'md-beacon' ), __( 'Edit Markdown', 'md-beacon' ), 'manage_options', 'md-beacon-preview', array( __CLASS__, 'render_preview' ) );
	}

	/**
	 * Enqueue admin assets only on plugin screens.
	 *
	 * @param string $hook Hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'md-beacon' ) ) {
			return;
		}
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'md-beacon-admin', MD_BEACON_URL . 'admin/css/admin.css', array( 'dashicons' ), MD_BEACON_VERSION );
		wp_enqueue_script( 'md-beacon-admin', MD_BEACON_URL . 'admin/js/admin.js', array(), MD_BEACON_VERSION, true );
		wp_localize_script(
			'md-beacon-admin',
			'mdBeaconAdmin',
			array(
				'restUrl'    => esc_url_raw( rest_url( 'md-beacon/v1/' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'confirm'    => __( 'This will regenerate Markdown for many pages and replace custom edits. Continue?', 'md-beacon' ),
				'working'    => __( 'Working…', 'md-beacon' ),
				'done'       => __( 'Done.', 'md-beacon' ),
				'failed'     => __( 'Request failed', 'md-beacon' ),
				'selectRows' => __( 'Select at least one row.', 'md-beacon' ),
				'copied'     => __( 'Copied to clipboard.', 'md-beacon' ),
				'idleItem'   => __( 'No file is being processed.', 'md-beacon' ),
				/* translators: %s: completion percentage. */
				'complete'   => __( '%s%% complete', 'md-beacon' ),
			)
		);
	}

	/**
	 * Mark plugin admin screens for full-width styling.
	 *
	 * @param string $classes Body classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, 'md-beacon' ) ) {
			$classes .= ' md-beacon-admin';
		}
		return $classes;
	}

	/**
	 * Dashboard screen.
	 *
	 * @return void
	 */
	public static function render_dashboard() {
		self::guard();
		delete_transient( 'md_beacon_eligibility_scan' );
		Discovery::mark_ineligible_records();
		set_transient( 'md_beacon_eligibility_scan', 1, 30 );
		$stats = Discovery::stats();
		include MD_BEACON_PATH . 'admin/views/dashboard.php';
	}

	/**
	 * Files screen.
	 *
	 * @return void
	 */
	public static function render_files() {
		self::guard();
		$args   = array(
			'page'           => isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'per_page'       => 20,
			'status'         => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'post_type'      => isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'search'         => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'modified_from'  => isset( $_GET['modified_from'] ) ? sanitize_text_field( wp_unslash( $_GET['modified_from'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'modified_to'    => isset( $_GET['modified_to'] ) ? sanitize_text_field( wp_unslash( $_GET['modified_to'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'generated_from' => isset( $_GET['generated_from'] ) ? sanitize_text_field( wp_unslash( $_GET['generated_from'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'generated_to'   => isset( $_GET['generated_to'] ) ? sanitize_text_field( wp_unslash( $_GET['generated_to'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'orderby'        => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'updated_at', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'order'          => isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'DESC', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
		$result = Discovery::query_items( $args );
		include MD_BEACON_PATH . 'admin/views/files.php';
	}

	/**
	 * Failed files screen.
	 *
	 * @return void
	 */
	public static function render_failed() {
		self::guard();
		$result = Discovery::query_items(
			array(
				'page'     => isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'per_page' => 20,
				'status'   => 'failed',
			)
		);
		include MD_BEACON_PATH . 'admin/views/failed.php';
	}

	/**
	 * Settings screen.
	 *
	 * @return void
	 */
	public static function render_settings() {
		self::guard();
		$settings = Settings::get();
		include MD_BEACON_PATH . 'admin/views/settings.php';
	}

	/**
	 * Logs screen.
	 *
	 * @return void
	 */
	public static function render_logs() {
		self::guard();
		$result = Logger::query(
			array(
				'page'     => isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'per_page' => 20,
				'event'    => isset( $_GET['event'] ) ? sanitize_key( wp_unslash( $_GET['event'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'level'    => isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			)
		);
		include MD_BEACON_PATH . 'admin/views/logs.php';
	}

	/**
	 * Diagnostics screen.
	 *
	 * @return void
	 */
	public static function render_diagnostics() {
		self::guard();
		$report = Diagnostics::report();
		include MD_BEACON_PATH . 'admin/views/diagnostics.php';
	}

	/**
	 * Editor and preview screen.
	 *
	 * @return void
	 */
	public static function render_preview() {
		self::guard();
		$item_id = isset( $_GET['item_id'] ) ? absint( $_GET['item_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$item    = Discovery::get_item( $item_id );
		if ( ! $item ) {
			wp_die( esc_html__( 'Markdown record not found.', 'md-beacon' ) );
		}
		$public   = ( 'home' === $item['object_type'] ) ? Visibility::is_home_eligible() : Visibility::is_post_eligible( (int) $item['object_id'] );
		$markdown = ( $public && ! empty( $item['file_name'] ) ) ? Storage::read( $item['file_name'] ) : '';
		include MD_BEACON_PATH . 'admin/views/preview.php';
	}

	/**
	 * Save settings.
	 *
	 * @return void
	 */
	public static function save_settings() {
		self::guard();
		check_admin_referer( 'md_beacon_save_settings' );

		$input = array();
		if ( isset( $_POST['md-beacon'] ) && is_array( $_POST['md-beacon'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce is checked above. Values are sanitized by Settings::sanitize().
			$input = wp_unslash( $_POST['md-beacon'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Settings::sanitize() validates every stored field.
		}
		$clean = array();
		foreach ( $input as $key => $value ) {
			$clean[ sanitize_key( $key ) ] = $value;
		}

		$checkboxes = array( 'enabled', 'auto_sync', 'enable_llms', 'enable_alternate_links', 'enable_negotiation', 'exclude_default_content', 'delete_data_on_uninstall' );
		foreach ( $checkboxes as $box ) {
			if ( ! isset( $clean[ $box ] ) ) {
				$clean[ $box ] = 0;
			}
		}
		$clean['enable_negotiation'] = 0;
		if ( empty( $clean['post_types'] ) ) {
			$clean['post_types'] = array( 'page', 'post' );
		}

		Settings::update( $clean );
		if ( 'replace' === Settings::get_value( 'llms_conflict_mode' ) ) {
			Llms::take_over_physical_file();
		} else {
			Llms::restore_physical_file();
		}
		Scheduler::reschedule();
		flush_rewrite_rules();
		Discovery::seed_records();
		Logger::log( 'settings_saved', __( 'MD Beacon settings were updated.', 'md-beacon' ) );
		Llms::invalidate_cache();

		wp_safe_redirect( admin_url( 'admin.php?page=md-beacon-settings&updated=1' ) );
		exit;
	}

	/**
	 * Save a custom Markdown file.
	 *
	 * @return void
	 */
	public static function save_markdown() {
		self::guard();
		$item_id = isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : 0;
		check_admin_referer( 'md_beacon_save_markdown_' . $item_id );

		$item = Discovery::get_item( $item_id );
		if ( ! $item ) {
			wp_die( esc_html__( 'Markdown record not found.', 'md-beacon' ) );
		}

		$public = ( 'home' === $item['object_type'] ) ? Visibility::is_home_eligible() : Visibility::is_post_eligible( (int) $item['object_id'] );
		if ( ! $public || ! empty( $item['excluded'] ) ) {
			wp_die( esc_html__( 'Markdown is not available for this content.', 'md-beacon' ) );
		}

		if ( 'post' === $item['object_type'] && ! current_user_can( 'edit_post', (int) $item['object_id'] ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot edit this file.', 'md-beacon' ) );
		}

		$submitted = isset( $_POST['md_beacon_markdown'] ) ? wp_unslash( $_POST['md_beacon_markdown'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitizer::sanitize_markdown() validates the document.
		$markdown  = Sanitizer::sanitize_markdown( $submitted );
		if ( is_wp_error( $markdown ) ) {
			wp_die( esc_html( $markdown->get_error_message() ) );
		}

		$file_name = ! empty( $item['file_name'] ) ? $item['file_name'] : Storage::file_name( $item['object_type'], (int) $item['object_id'] );
		$written   = Storage::write( $file_name, $markdown );
		if ( is_wp_error( $written ) ) {
			wp_die( esc_html( $written->get_error_message() ) );
		}

		Discovery::update_item(
			$item_id,
			array(
				'status'          => 'generated',
				'file_name'       => $file_name,
				'file_size'       => $written['file_size'],
				'word_count'      => $written['word_count'],
				'manual_edit'     => 1,
				'last_success_at' => current_time( 'mysql', true ),
				'failure_reason'  => '',
			)
		);
		Llms::invalidate_cache();
		Logger::log( 'manual_edit_saved', __( 'Custom Markdown was saved.', 'md-beacon' ), $item_id, 'success' );

		$issues = Normalizer::issues( $markdown );
		$flag   = empty( $issues ) ? '&saved=1' : '&saved=1&review=1';
		wp_safe_redirect( admin_url( 'admin.php?page=md-beacon-preview&item_id=' . $item_id . $flag ) );
		exit;
	}

	/**
	 * Download Markdown.
	 *
	 * @return void
	 */
	public static function download() {
		self::guard();
		$item_id = isset( $_GET['item_id'] ) ? absint( $_GET['item_id'] ) : 0;
		check_admin_referer( 'md_beacon_download_' . $item_id );
		$item = Discovery::get_item( $item_id );
		if ( ! $item || empty( $item['file_name'] ) ) {
			wp_die( esc_html__( 'Markdown file not found.', 'md-beacon' ) );
		}

		$public = ( 'home' === $item['object_type'] ) ? Visibility::is_home_eligible() : Visibility::is_post_eligible( (int) $item['object_id'] );
		if ( ! $public ) {
			wp_die( esc_html__( 'Markdown is not available for this content.', 'md-beacon' ) );
		}

		if ( 'post' === $item['object_type'] && ! current_user_can( 'edit_post', (int) $item['object_id'] ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot download this file.', 'md-beacon' ) );
		}

		$body  = Storage::read( $item['file_name'] );
		$clean = Sanitizer::sanitize_markdown( $body );
		$body  = is_wp_error( $clean ) ? '' : $clean;
		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $item['file_name'] ) . '"' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Download is text/markdown.
		exit;
	}

	/**
	 * Single item actions from list screens.
	 *
	 * @return void
	 */
	public static function item_action() {
		self::guard();
		$item_id = isset( $_GET['item_id'] ) ? absint( $_GET['item_id'] ) : 0;
		$action  = isset( $_GET['md_beacon_action'] ) ? sanitize_key( wp_unslash( $_GET['md_beacon_action'] ) ) : '';
		check_admin_referer( 'md_beacon_item_' . $item_id );

		if ( 'retry' === $action || 'regenerate' === $action ) {
			Retry::retry_item( $item_id );
			Generator::process_batch();
		} elseif ( 'exclude' === $action ) {
			$item = Discovery::get_item( $item_id );
			if ( $item && ! empty( $item['file_name'] ) ) {
				Storage::delete( $item['file_name'] );
			}
			Discovery::update_item(
				$item_id,
				array(
					'excluded'    => 1,
					'status'      => 'excluded',
					'file_name'   => '',
					'file_size'   => 0,
					'manual_edit' => 0,
				)
			);
			Logger::log( 'content_excluded', __( 'Content was excluded from Markdown generation.', 'md-beacon' ), $item_id, 'warning' );
		} elseif ( 'delete' === $action ) {
			$item = Discovery::get_item( $item_id );
			if ( $item && ! empty( $item['file_name'] ) ) {
				Storage::delete( $item['file_name'] );
			}
			Discovery::update_item(
				$item_id,
				array(
					'status'      => 'not_generated',
					'file_name'   => '',
					'file_size'   => 0,
					'word_count'  => 0,
					'manual_edit' => 0,
				)
			);
			Llms::invalidate_cache();
			Logger::log( 'markdown_deleted', __( 'The stored Markdown file was deleted.', 'md-beacon' ), $item_id, 'warning' );
		} elseif ( 'include' === $action ) {
			Discovery::update_item(
				$item_id,
				array(
					'excluded' => 0,
					'status'   => 'not_generated',
				)
			);
			Queue::enqueue_item( $item_id );
			Generator::process_batch();
		}

		$redirect = admin_url( 'admin.php?page=md-beacon-files' );
		if ( 'regenerate' === $action ) {
			$redirect = admin_url( 'admin.php?page=md-beacon-preview&item_id=' . $item_id );
		} elseif ( wp_get_referer() ) {
			$redirect = wp_get_referer();
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Capability guard.
	 *
	 * @return void
	 */
	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage MD Beacon.', 'md-beacon' ) );
		}
	}

	/**
	 * Safe formatted preview HTML from Markdown.
	 *
	 * @param string $markdown Markdown.
	 * @return string
	 */
	public static function preview_html( $markdown ) {
		$escaped = esc_html( (string) $markdown );
		$escaped = preg_replace( '/^###### (.*)$/m', '<h6>$1</h6>', $escaped );
		$escaped = preg_replace( '/^##### (.*)$/m', '<h5>$1</h5>', $escaped );
		$escaped = preg_replace( '/^#### (.*)$/m', '<h4>$1</h4>', $escaped );
		$escaped = preg_replace( '/^### (.*)$/m', '<h3>$1</h3>', $escaped );
		$escaped = preg_replace( '/^## (.*)$/m', '<h2>$1</h2>', $escaped );
		$escaped = preg_replace( '/^# (.*)$/m', '<h1>$1</h1>', $escaped );
		$escaped = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $escaped );
		$escaped = nl2br( $escaped );
		return wp_kses(
			$escaped,
			array(
				'h1'     => array(),
				'h2'     => array(),
				'h3'     => array(),
				'h4'     => array(),
				'h5'     => array(),
				'h6'     => array(),
				'strong' => array(),
				'br'     => array(),
				'p'      => array(),
			)
		);
	}
}
