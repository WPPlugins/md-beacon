<?php
/**
 * WP-Cron scheduling.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Background scheduler.
 */
class Scheduler {
	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( 'md_beacon_process_queue', array( __CLASS__, 'run' ) );
		add_action( 'md_beacon_maintenance', array( __CLASS__, 'maintenance' ) );
		add_action( 'init', array( __CLASS__, 'schedule_events' ) );
	}

	/**
	 * Custom schedules.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		$schedules['md_beacon_one_minute']      = array(
			'interval' => 60,
			'display'  => __( 'Every minute', 'md-beacon' ),
		);
		$schedules['md_beacon_five_minutes']    = array(
			'interval' => 300,
			'display'  => __( 'Every five minutes', 'md-beacon' ),
		);
		$schedules['md_beacon_fifteen_minutes'] = array(
			'interval' => 900,
			'display'  => __( 'Every fifteen minutes', 'md-beacon' ),
		);
		return $schedules;
	}

	/**
	 * Schedule events.
	 *
	 * @return void
	 */
	public static function schedule_events() {
		if ( ! Migration::legacy_plugin_loaded() ) {
			wp_clear_scheduled_hook( 'markdown_relay_process_queue' );
			wp_clear_scheduled_hook( 'markdown_relay_maintenance' );
		}
		$schedule = Settings::get_value( 'schedule' );
		if ( ! wp_next_scheduled( 'md_beacon_process_queue' ) ) {
			wp_schedule_event( time() + 60, $schedule, 'md_beacon_process_queue' );
		}
		if ( ! wp_next_scheduled( 'md_beacon_maintenance' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'md_beacon_maintenance' );
		}
	}

	/**
	 * Clear events.
	 *
	 * @return void
	 */
	public static function clear_events() {
		wp_clear_scheduled_hook( 'md_beacon_process_queue' );
		wp_clear_scheduled_hook( 'md_beacon_maintenance' );
	}

	/**
	 * Reschedule after settings change.
	 *
	 * @return void
	 */
	public static function reschedule() {
		self::clear_events();
		self::schedule_events();
	}

	/**
	 * Cron worker.
	 *
	 * @return void
	 */
	public static function run() {
		if ( get_transient( 'md_beacon_worker_lock' ) ) {
			return;
		}
		set_transient( 'md_beacon_worker_lock', 1, 50 );
		Generator::process_batch();
		delete_transient( 'md_beacon_worker_lock' );
	}

	/**
	 * Maintenance tasks.
	 *
	 * @return void
	 */
	public static function maintenance() {
		Queue::recover_stuck();
		Logger::purge_expired();
		Discovery::seed_records();
		$runtime = get_option( 'md_beacon_runtime', array() );
		if ( ! is_array( $runtime ) ) {
			$runtime = array();
		}
		$runtime['last_sync'] = current_time( 'mysql', true );
		update_option( 'md_beacon_runtime', $runtime, false );
	}
}
