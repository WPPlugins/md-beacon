<?php
/**
 * Retry and recovery rules.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Retry manager.
 */
class Retry {
	/**
	 * Handle a generation failure.
	 *
	 * @param array     $item  Item.
	 * @param \WP_Error $error Error.
	 * @return void
	 */
	public static function handle_failure( $item, $error ) {
		$message   = Logger::sanitize_message( $error->get_error_message() );
		$data      = $error->get_error_data();
		$permanent = is_array( $data ) && ! empty( $data['permanent'] );
		$retries   = (int) $item['retry_count'] + 1;
		$max       = (int) Settings::get_value( 'max_retries' );
		$auto      = (int) Settings::get_value( 'auto_retry' );

		$fields = array(
			'retry_count'     => $retries,
			'failure_reason'  => $message,
			'last_attempt_at' => current_time( 'mysql', true ),
			'lock_token'      => '',
			'lock_expires_at' => null,
		);

		if ( $permanent || ! $auto || $retries > $max ) {
			$fields['status']        = 'failed';
			$fields['next_retry_at'] = null;
			Discovery::update_item( (int) $item['id'], $fields );
			Logger::log( 'generation_failed', $message, (int) $item['id'], 'error' );
			return;
		}

		$delay                   = self::delay_for_attempt( $retries );
		$fields['status']        = 'retry_scheduled';
		$fields['next_retry_at'] = gmdate( 'Y-m-d H:i:s', time() + $delay );
		Discovery::update_item( (int) $item['id'], $fields );
		Queue::enqueue_item( (int) $item['id'], $delay, 'retry' );
		Logger::log( 'retry_scheduled', sprintf( /* translators: 1: attempt number, 2: delay seconds. */ __( 'Retry %1$d scheduled in %2$d seconds.', 'md-beacon' ), $retries, $delay ), (int) $item['id'], 'warning' );
	}

	/**
	 * Delay for a retry attempt.
	 *
	 * @param int $attempt Attempt number starting at 1.
	 * @return int
	 */
	public static function delay_for_attempt( $attempt ) {
		$intervals = Settings::get_value( 'retry_intervals' );
		$index     = max( 0, (int) $attempt - 1 );
		if ( isset( $intervals[ $index ] ) ) {
			return (int) $intervals[ $index ];
		}
		$last = end( $intervals );
		return $last ? (int) $last : 3600;
	}

	/**
	 * Manually retry one item.
	 *
	 * @param int $item_id Item ID.
	 * @return bool
	 */
	public static function retry_item( $item_id ) {
		$item = Discovery::get_item( $item_id );
		if ( ! $item ) {
			return false;
		}
		Discovery::update_item(
			$item_id,
			array(
				'status'         => 'queued',
				'failure_reason' => '',
				'next_retry_at'  => null,
				'manual_edit'    => 0,
			)
		);
		$queued = Queue::enqueue_item( $item_id );
		if ( $queued ) {
			Logger::log( 'manual_retry', __( 'A manual retry was requested.', 'md-beacon' ), $item_id, 'info' );
		}
		return $queued;
	}

	/**
	 * Reset failed records so they can be retried.
	 *
	 * @return int
	 */
	public static function reset_failed() {
		global $wpdb;
		$table     = Installer::items_table();
		$cache_key = 'md_beacon_failed_ids';
		$ids       = wp_cache_get( $cache_key, 'md-beacon' );
		if ( ! is_array( $ids ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE excluded = 0 AND status IN ('failed','retry_scheduled')", $table ) );
			$ids = is_array( $ids ) ? $ids : array();
			wp_cache_set( $cache_key, $ids, 'md-beacon', 300 );
		}
		$count = 0;
		if ( is_array( $ids ) ) {
			foreach ( $ids as $id ) {
				Discovery::update_item(
					(int) $id,
					array(
						'retry_count'    => 0,
						'failure_reason' => '',
						'next_retry_at'  => null,
						'status'         => 'not_generated',
					)
				);
				++$count;
			}
		}
		if ( $count ) {
			Logger::log( 'failed_reset', sprintf( /* translators: %d: number of records. */ __( '%d failed Markdown records were reset.', 'md-beacon' ), $count ), 0, 'info' );
		}
		return $count;
	}
}
