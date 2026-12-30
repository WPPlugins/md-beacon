<?php
/**
 * Diagnostics and Site Health.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * System diagnostics.
 */
class Diagnostics {
	/**
	 * Register Site Health tests.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'register_site_health' ) );
	}

	/**
	 * Add a Site Health test.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function register_site_health( $tests ) {
		$tests['direct']['md_beacon_queue'] = array(
			'label' => __( 'MD Beacon Markdown generation', 'md-beacon' ),
			'test'  => array( __CLASS__, 'site_health_queue' ),
		);
		return $tests;
	}

	/**
	 * Site Health callback.
	 *
	 * @return array
	 */
	public static function site_health_queue() {
		$report     = self::report( false );
		$failed     = (int) $report['stats']['failed'];
		$storage_ok = ! empty( $report['checks']['storage']['ok'] );
		$status     = ( $failed > 0 || ! $storage_ok ) ? 'recommended' : 'good';

		return array(
			'label'       => $failed > 0 ? __( 'MD Beacon has failed Markdown jobs', 'md-beacon' ) : __( 'MD Beacon generation looks healthy', 'md-beacon' ),
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'MD Beacon', 'md-beacon' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Review MD Beacon diagnostics for queue, storage, and endpoint status.', 'md-beacon' ) . '</p>',
			'test'        => 'md_beacon_queue',
		);
	}

	/**
	 * Full diagnostic report.
	 *
	 * @return array
	 */
	public static function report( $deep = true ) {
		$stats    = Discovery::stats();
		$conflict = Llms::conflict_status();
		$runtime  = get_option( 'md_beacon_runtime', array() );
		if ( ! is_array( $runtime ) ) {
			$runtime = array();
		}

		$checks = array(
			'php'         => array(
				'ok'      => version_compare( PHP_VERSION, '8.0', '>=' ),
				'message' => sprintf( /* translators: %s: PHP version. */ __( 'PHP version %s', 'md-beacon' ), PHP_VERSION ),
				'fix'     => __( 'Use PHP 8.0 or newer.', 'md-beacon' ),
			),
			'wordpress'   => array(
				'ok'      => version_compare( get_bloginfo( 'version' ), '6.4', '>=' ),
				'message' => sprintf( /* translators: %s: WordPress version. */ __( 'WordPress version %s', 'md-beacon' ), get_bloginfo( 'version' ) ),
				'fix'     => __( 'Use WordPress 6.4 or newer.', 'md-beacon' ),
			),
			'extensions'  => array(
				'ok'      => extension_loaded( 'dom' ) && extension_loaded( 'libxml' ) && extension_loaded( 'mbstring' ),
				'message' => __( 'Required PHP extensions: DOM, libxml, mbstring.', 'md-beacon' ),
				'fix'     => __( 'Ask the host to enable DOM, libxml, and mbstring.', 'md-beacon' ),
			),
			'cron'        => array(
				'ok'      => ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON && ! wp_next_scheduled( 'md_beacon_process_queue' ) ),
				'message' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? __( 'WP-Cron is disabled. Configure a real server cron to call wp-cron.php.', 'md-beacon' ) : __( 'WP-Cron is available.', 'md-beacon' ),
				'fix'     => __( 'If WP-Cron is disabled, schedule a server cron every five minutes: php wp-cron.php or wget the wp-cron.php URL.', 'md-beacon' ),
			),
			'storage'     => array(
				'ok'      => Storage::ensure_directory(),
				'message' => Storage::ensure_directory() ? __( 'Markdown storage is writable.', 'md-beacon' ) : __( 'Markdown storage is not writable.', 'md-beacon' ),
				'fix'     => __( 'Make wp-content/uploads writable by PHP.', 'md-beacon' ),
			),
			'permalinks'  => array(
				'ok'      => (bool) get_option( 'permalink_structure' ),
				'message' => get_option( 'permalink_structure' ) ? __( 'Pretty permalinks are enabled.', 'md-beacon' ) : __( 'Pretty permalinks are required for /index.md and llms.txt.', 'md-beacon' ),
				'fix'     => __( 'Go to Settings > Permalinks and choose any structure other than Plain.', 'md-beacon' ),
			),
			'negotiation' => array(
				'ok'      => ! Settings::get_value( 'enable_negotiation' ) || ! self::page_cache_detected(),
				'message' => self::page_cache_detected() ? __( 'A page cache was detected. Same-URL Markdown negotiation may mix HTML and Markdown unless the cache varies on Accept.', 'md-beacon' ) : __( 'No common page cache constant was detected.', 'md-beacon' ),
				'fix'     => __( 'Keep separate /index.md endpoints, or configure the cache to vary on Accept before enabling negotiation.', 'md-beacon' ),
			),
			'llms'        => array(
				'ok'      => empty( $conflict['blocked'] ) && empty( $conflict['physical_llms'] ),
				'message' => ! empty( $conflict['physical_llms'] ) && 'replace' === $conflict['mode'] ? __( 'An existing llms.txt file is still in the site root, so the web server may keep serving it.', 'md-beacon' ) : ( ! empty( $conflict['blocked'] ) ? __( 'A physical llms.txt file is blocking plugin-generated llms.txt.', 'md-beacon' ) : __( 'MD Beacon can serve llms.txt.', 'md-beacon' ) ),
				'fix'     => __( 'Leave MD Beacon set to serve llms.txt, or choose keep to restore the previous file.', 'md-beacon' ),
			),
			'rewrites'    => array(
				'ok'      => self::rewrites_ready(),
				'message' => self::rewrites_ready() ? __( 'Markdown rewrite rules are registered.', 'md-beacon' ) : __( 'Markdown rewrite rules are missing.', 'md-beacon' ),
				'fix'     => __( 'Save permalinks once, or deactivate and reactivate MD Beacon.', 'md-beacon' ),
			),
			'rest'        => array(
				'ok'      => self::rest_route_registered(),
				'message' => self::rest_route_registered() ? __( 'The MD Beacon REST routes are registered.', 'md-beacon' ) : __( 'The MD Beacon REST routes are missing.', 'md-beacon' ),
				'fix'     => __( 'Deactivate and reactivate MD Beacon, then reload this screen.', 'md-beacon' ),
			),
		);

		if ( $deep ) {
			$checks['endpoints']    = self::endpoint_check();
			$checks['storage_http'] = self::storage_http_check();
		}

		global $wpdb;
		$jobs        = Installer::jobs_table();
		$pending_key = 'md_beacon_pending_jobs';
		$pending     = wp_cache_get( $pending_key, 'md-beacon' );
		if ( false === $pending ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$pending = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'queued'", $jobs ) );
			wp_cache_set( $pending_key, $pending, 'md-beacon', 300 );
		}
		$pending   = (int) $pending;
		$stuck_key = 'md_beacon_stuck_count';
		$stuck     = wp_cache_get( $stuck_key, 'md-beacon' );
		if ( false === $stuck ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$stuck = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'processing' AND lock_expires_at IS NOT NULL AND lock_expires_at < %s", $jobs, current_time( 'mysql', true ) ) );
			wp_cache_set( $stuck_key, $stuck, 'md-beacon', 30 );
		}
		$stuck = (int) $stuck;

		$endpoints = array(
			'home_md' => home_url( '/index.md' ),
			'llms'    => home_url( '/llms.txt' ),
		);

		return array(
			'checks'       => $checks,
			'stats'        => $stats,
			'pending_jobs' => $pending,
			'stuck_jobs'   => $stuck,
			'last_process' => Discovery::format_utc_mysql( isset( $runtime['last_process'] ) ? $runtime['last_process'] : '' ),
			'last_sync'    => Discovery::format_utc_mysql( isset( $runtime['last_sync'] ) ? $runtime['last_sync'] : '' ),
			'endpoints'    => $endpoints,
		);
	}

	/**
	 * Whether Markdown rewrite rules exist.
	 *
	 * @return bool
	 */
	private static function rewrites_ready() {
		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) ) {
			return false;
		}
		foreach ( array_keys( $rules ) as $pattern ) {
			if ( false !== strpos( $pattern, 'index\\.md' ) || false !== strpos( $pattern, 'llms\\.txt' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check the homepage Markdown endpoint.
	 *
	 * @return array
	 */
	private static function endpoint_check() {
		$item    = Discovery::get_item_by_object( 'home', 0 );
		$file_ok = $item && ! empty( $item['file_name'] ) && '' !== Storage::read( $item['file_name'] );
		$probe   = self::probe_url( home_url( '/index.md' ) );

		if ( 'markdown' === $probe ) {
			return array(
				'ok'      => true,
				'message' => __( 'The homepage Markdown endpoint responded successfully.', 'md-beacon' ),
				'fix'     => __( 'Confirm pretty permalinks, rewrite rules, and that homepage Markdown has been generated.', 'md-beacon' ),
			);
		}

		if ( 'unreachable' === $probe && $file_ok && self::rewrites_ready() ) {
			return array(
				'ok'      => true,
				'message' => __( 'Homepage Markdown is generated and rewrite rules are present. A loopback request could not verify the public URL from this screen.', 'md-beacon' ),
				'fix'     => __( 'Open /index.md in a browser to confirm the public response.', 'md-beacon' ),
			);
		}

		return array(
			'ok'      => false,
			'message' => $file_ok ? __( 'The homepage Markdown endpoint did not return Markdown.', 'md-beacon' ) : __( 'Homepage Markdown has not been generated yet.', 'md-beacon' ),
			'fix'     => __( 'Confirm pretty permalinks, rewrite rules, and that homepage Markdown has been generated.', 'md-beacon' ),
		);
	}

	/**
	 * Check whether stored Markdown is directly readable.
	 *
	 * @return array
	 */
	private static function storage_http_check() {
		$uploads = wp_upload_dir();
		$file    = Storage::directory() . '/home-0.md';
		if ( ! file_exists( $file ) ) {
			return array(
				'ok'      => true,
				'message' => __( 'No homepage Markdown file is stored yet, so direct file access was not tested.', 'md-beacon' ),
				'fix'     => __( 'Generate homepage Markdown, then reload diagnostics.', 'md-beacon' ),
			);
		}

		$url   = trailingslashit( $uploads['baseurl'] ) . 'md-beacon/' . Storage::directory_slug() . '/home-0.md';
		$probe = self::probe_url( $url );
		if ( 'unreachable' === $probe ) {
			return array(
				'ok'      => false,
				'message' => __( 'Direct file access could not be verified because the loopback request failed.', 'md-beacon' ),
				'fix'     => __( 'Request the stored file URL yourself and confirm the server denies it.', 'md-beacon' ),
			);
		}

		$blocked = ( 'denied' === $probe );
		return array(
			'ok'      => $blocked,
			'message' => $blocked ? __( 'Direct HTTP access to stored Markdown files is blocked.', 'md-beacon' ) : __( 'A stored Markdown file is directly readable over HTTP. Public delivery must go through WordPress.', 'md-beacon' ),
			'fix'     => __( 'Deny web access to wp-content/uploads/md-beacon/. Apache uses the plugin .htaccess file. Nginx needs an equivalent deny rule.', 'md-beacon' ),
		);
	}

	/**
	 * Probe a same-site URL.
	 *
	 * @param string $url URL.
	 * @return string markdown|denied|other|unreachable
	 */
	private static function probe_url( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'            => 5,
				'redirection'        => 0,
				'reject_unsafe_urls' => true,
			)
		);
		if ( is_wp_error( $response ) ) {
			return 'unreachable';
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		if ( 200 === $code && false !== strpos( $type, 'text/markdown' ) ) {
			return 'markdown';
		}
		if ( in_array( $code, array( 401, 403, 404 ), true ) ) {
			return 'denied';
		}
		return 'other';
	}

	/**
	 * Whether admin REST routes exist.
	 *
	 * @return bool
	 */
	private static function rest_route_registered() {
		$routes = rest_get_server()->get_routes();
		return isset( $routes['/md-beacon/v1/stats'] );
	}

	/**
	 * Detect common page caches.
	 *
	 * @return bool
	 */
	public static function page_cache_detected() {
		if ( defined( 'WP_CACHE' ) && WP_CACHE ) {
			return true;
		}
		if ( defined( 'LSCWP_V' ) || defined( 'WP_ROCKET_VERSION' ) ) {
			return true;
		}
		return false;
	}
}
