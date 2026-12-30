<?php
/**
 * Authenticated REST API for the admin dashboard.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller.
 */
class Rest {
	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Route registration.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			'md-beacon/v1',
			'/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'stats' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			'md-beacon/v1',
			'/action',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'action' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			'md-beacon/v1',
			'/items',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'items' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
	}

	/**
	 * Admin capability check.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Rate-limit expensive admin actions.
	 *
	 * @return bool
	 */
	private static function allow_action() {
		$key   = 'md_beacon_rl_' . get_current_user_id();
		$count = (int) get_transient( $key );
		if ( $count >= 30 ) {
			return false;
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Allow dashboard batch ticks without consuming the manual action limit.
	 *
	 * @return bool
	 */
	private static function allow_batch() {
		$key   = 'md_beacon_batch_' . get_current_user_id();
		$count = (int) get_transient( $key );
		if ( $count >= 40 ) {
			return false;
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Stats endpoint.
	 *
	 * @return \WP_REST_Response
	 */
	public static function stats() {
		return rest_ensure_response( Discovery::stats() );
	}

	/**
	 * Items endpoint.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function items( $request ) {
		return rest_ensure_response(
			Discovery::query_items(
				array(
					'page'      => $request->get_param( 'page' ),
					'per_page'  => $request->get_param( 'per_page' ),
					'status'    => $request->get_param( 'status' ),
					'post_type' => $request->get_param( 'post_type' ),
					'search'    => $request->get_param( 'search' ),
					'orderby'   => $request->get_param( 'orderby' ),
					'order'     => $request->get_param( 'order' ),
				)
			)
		);
	}

	/**
	 * Dashboard actions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function action( $request ) {
		$action = sanitize_key( (string) $request->get_param( 'md_beacon_action' ) );
		if ( 'process_batch' === $action ) {
			if ( ! self::allow_batch() ) {
				return new \WP_Error( 'rate_limited', __( 'Too many MD Beacon actions. Please wait a moment and try again.', 'md-beacon' ), array( 'status' => 429 ) );
			}
		} elseif ( ! self::allow_action() ) {
			return new \WP_Error( 'rate_limited', __( 'Too many MD Beacon actions. Please wait a moment and try again.', 'md-beacon' ), array( 'status' => 429 ) );
		}
		$ids    = $request->get_param( 'ids' );
		$ids    = is_array( $ids ) ? array_map( 'absint', $ids ) : array();

		switch ( $action ) {
			case 'generate_missing':
				$count = Queue::enqueue_missing( 'missing' );
				self::start_job( $count );
				Generator::process_batch();
				return rest_ensure_response(
					array(
						'queued' => $count,
						'stats'  => Discovery::stats(),
					)
				);
			case 'retry_failed':
				$count = Queue::enqueue_missing( 'failed' );
				self::start_job( $count );
				Generator::process_batch();
				return rest_ensure_response(
					array(
						'queued' => $count,
						'stats'  => Discovery::stats(),
					)
				);
			case 'regenerate_outdated':
				$count = Queue::enqueue_missing( 'outdated' );
				self::start_job( $count );
				Generator::process_batch();
				return rest_ensure_response(
					array(
						'queued' => $count,
						'stats'  => Discovery::stats(),
					)
				);
			case 'regenerate_all':
				self::clear_manual_edits();
				$count = Queue::enqueue_missing( 'all' );
				self::start_job( $count );
				Generator::process_batch();
				return rest_ensure_response(
					array(
						'queued' => $count,
						'stats'  => Discovery::stats(),
					)
				);
			case 'rebuild_llms':
				Llms::take_over_physical_file();
				Llms::invalidate_cache();
				$built = Llms::build_index();
				if ( is_wp_error( $built ) ) {
					return $built;
				}
				Logger::log( 'llms_rebuilt', __( 'llms.txt was rebuilt from the Markdown file registry.', 'md-beacon' ) );
				return rest_ensure_response(
					array(
						'rebuilt' => 1,
						'stats'   => Discovery::stats(),
					)
				);
			case 'pause':
				Settings::update( array( 'paused' => 1 ) );
				Logger::log( 'processing_paused', __( 'Background processing was paused.', 'md-beacon' ) );
				return rest_ensure_response(
					array(
						'paused' => 1,
						'stats'  => Discovery::stats(),
					)
				);
			case 'reset_failed':
				$count = Retry::reset_failed();
				return rest_ensure_response(
					array(
						'reset' => $count,
						'stats' => Discovery::stats(),
					)
				);
			case 'resume':
				Settings::update( array( 'paused' => 0 ) );
				Logger::log( 'processing_resumed', __( 'Background processing was resumed.', 'md-beacon' ) );
				Generator::process_batch();
				return rest_ensure_response(
					array(
						'paused' => 0,
						'stats'  => Discovery::stats(),
					)
				);
			case 'process_batch':
				$result = Generator::process_batch();
				return rest_ensure_response(
					array(
						'result' => $result,
						'stats'  => Discovery::stats(),
					)
				);
			case 'retry_selected':
				$done = 0;
				foreach ( $ids as $id ) {
					if ( Retry::retry_item( $id ) ) {
						++$done;
					}
				}
				Generator::process_batch();
				return rest_ensure_response(
					array(
						'retried' => $done,
						'stats'   => Discovery::stats(),
					)
				);
			case 'regenerate_selected':
				$done = 0;
				foreach ( $ids as $id ) {
					Discovery::update_item(
						$id,
						array(
							'status'      => 'outdated',
							'manual_edit' => 0,
						)
					);
					if ( Queue::enqueue_item( $id ) ) {
						++$done;
					}
				}
				Generator::process_batch();
				return rest_ensure_response(
					array(
						'queued' => $done,
						'stats'  => Discovery::stats(),
					)
				);
			case 'exclude_selected':
				foreach ( $ids as $id ) {
					$item = Discovery::get_item( $id );
					if ( ! $item ) {
						continue;
					}
					if ( ! empty( $item['file_name'] ) ) {
						Storage::delete( $item['file_name'] );
					}
					Discovery::update_item(
						$id,
						array(
							'excluded'    => 1,
							'status'      => 'excluded',
							'file_name'   => '',
							'file_size'   => 0,
							'manual_edit' => 0,
						)
					);
					Logger::log( 'content_excluded', __( 'Content was excluded from Markdown generation.', 'md-beacon' ), $id, 'warning' );
				}
				Llms::invalidate_cache();
				return rest_ensure_response( array( 'stats' => Discovery::stats() ) );
			case 'include_selected':
				foreach ( $ids as $id ) {
					Discovery::update_item(
						$id,
						array(
							'excluded' => 0,
							'status'   => 'not_generated',
						)
					);
					Queue::enqueue_item( $id );
					Logger::log( 'content_included', __( 'Content was included in Markdown generation.', 'md-beacon' ), $id, 'info' );
				}
				Generator::process_batch();
				return rest_ensure_response( array( 'stats' => Discovery::stats() ) );
			default:
				return new \WP_Error( 'invalid_action', __( 'Unknown MD Beacon action.', 'md-beacon' ), array( 'status' => 400 ) );
		}
	}

	/**
	 * Start a dashboard job counter.
	 *
	 * @param int $count Newly queued items.
	 * @return void
	 */
	private static function start_job( $count ) {
		$runtime = get_option( 'md_beacon_runtime', array() );
		if ( ! is_array( $runtime ) ) {
			$runtime = array();
		}
		$runtime['job_total']   = max( 0, (int) $count );
		$runtime['job_success'] = 0;
		$runtime['job_failed']  = 0;
		$runtime['current_item'] = '';
		update_option( 'md_beacon_runtime', $runtime, false );
	}

	private static function clear_manual_edits() {
		global $wpdb;
		$table = Installer::items_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET manual_edit = 0 WHERE manual_edit = 1', $table ) );
		wp_cache_delete( 'md_beacon_all', 'md-beacon' );
		wp_cache_flush_group( 'md-beacon' );
	}
}
