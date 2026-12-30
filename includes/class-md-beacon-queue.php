<?php
/**
 * Persistent generation queue.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue manager.
 */
class Queue {
	/**
	 * Enqueue an item if no active job exists.
	 *
	 * @param int    $item_id Item ID.
	 * @param int    $delay   Delay in seconds.
	 * @param string $reason  Reason.
	 * @return bool
	 */
	public static function enqueue_item( $item_id, $delay = 0, $reason = 'queued' ) {
		global $wpdb;
		$item = Discovery::get_item( $item_id );
		if ( ! $item ) {
			return false;
		}
		if ( (int) $item['excluded'] === 1 || 'excluded' === $item['status'] ) {
			return false;
		}
		if ( 'home' === $item['object_type'] ) {
			if ( ! Visibility::is_home_eligible() ) {
				return false;
			}
		} elseif ( ! Visibility::is_post_eligible( (int) $item['object_id'] ) ) {
			return false;
		}

		$table     = Installer::jobs_table();
		$now       = current_time( 'mysql', true );
		$available = gmdate( 'Y-m-d H:i:s', time() + max( 0, (int) $delay ) );
		$cache_key = 'md_beacon_job_item_' . absint( $item_id );
		$cached    = wp_cache_get( $cache_key, 'md-beacon' );
		if ( is_array( $cached ) && array_key_exists( 'row', $cached ) ) {
			$existing = $cached['row'];
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE item_id = %d', $table, absint( $item_id ) ), ARRAY_A );
			$existing = $existing ? $existing : null;
			wp_cache_set( $cache_key, array( 'row' => $existing ), 'md-beacon', 300 );
		}

		if ( $existing && in_array( $existing['status'], array( 'queued', 'processing' ), true ) ) {
			return false;
		}

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$wpdb->update(
				$table,
				array(
					'status'          => 'queued',
					'available_at'    => $available,
					'locked_at'       => null,
					'lock_expires_at' => null,
					'lock_token'      => '',
					'updated_at'      => $now,
				),
				array( 'id' => (int) $existing['id'] )
			);
			wp_cache_delete( 'md_beacon_all', 'md-beacon' );
			wp_cache_flush_group( 'md-beacon' );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$wpdb->insert(
				$table,
				array(
					'item_id'      => absint( $item_id ),
					'status'       => 'queued',
					'priority'     => 10,
					'attempts'     => 0,
					'available_at' => $available,
					'created_at'   => $now,
					'updated_at'   => $now,
				)
			);
			wp_cache_delete( 'md_beacon_all', 'md-beacon' );
			wp_cache_flush_group( 'md-beacon' );
		}

		$status = $delay > 0 ? 'retry_scheduled' : 'queued';
		Discovery::update_item(
			$item_id,
			array(
				'status'        => $status,
				'next_retry_at' => $delay > 0 ? $available : null,
			)
		);

		return true;
	}

	/**
	 * Enqueue missing or outdated eligible items.
	 *
	 * @param string $mode missing|outdated|failed|all.
	 * @return int
	 */
	public static function enqueue_missing( $mode = 'missing' ) {
		global $wpdb;
		$table     = Installer::items_table();
		$cache_key = 'md_beacon_enqueue_' . sanitize_key( $mode );
		$ids       = wp_cache_get( $cache_key, 'md-beacon' );
		if ( ! is_array( $ids ) ) {
			if ( 'failed' === $mode ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE excluded = 0 AND status IN ('failed','retry_scheduled')", $table ) );
			} elseif ( 'outdated' === $mode ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE excluded = 0 AND status = 'outdated'", $table ) );
			} elseif ( 'all' === $mode ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE excluded = 0 AND status <> 'excluded'", $table ) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE excluded = 0 AND status IN ('not_generated','failed','outdated','retry_scheduled')", $table ) );
			}
			$ids = is_array( $ids ) ? $ids : array();
			wp_cache_set( $cache_key, $ids, 'md-beacon', 300 );
		}

		$count = 0;
		if ( is_array( $ids ) ) {
			foreach ( $ids as $id ) {
				if ( self::enqueue_item( (int) $id ) ) {
					++$count;
				}
			}
		}
		return $count;
	}

	/**
	 * Recover stuck processing jobs.
	 *
	 * @return int
	 */
	public static function recover_stuck() {
		if ( ! Settings::get_value( 'auto_recover' ) ) {
			return 0;
		}
		global $wpdb;
		$jobs  = Installer::jobs_table();
		$now   = current_time( 'mysql', true );
		$cache_key = 'md_beacon_stuck_jobs';
		$rows      = wp_cache_get( $cache_key, 'md-beacon' );
		if ( ! is_array( $rows ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'processing' AND lock_expires_at IS NOT NULL AND lock_expires_at < %s", $jobs, $now ), ARRAY_A );
			$rows = is_array( $rows ) ? $rows : array();
			wp_cache_set( $cache_key, $rows, 'md-beacon', 30 );
		}
		$count = 0;
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$wpdb->update(
					$jobs,
					array(
						'status'          => 'queued',
						'lock_token'      => '',
						'locked_at'       => null,
						'lock_expires_at' => null,
						'updated_at'      => $now,
					),
					array( 'id' => (int) $row['id'] )
				);
				wp_cache_delete( 'md_beacon_all', 'md-beacon' );
				wp_cache_flush_group( 'md-beacon' );
				Discovery::update_item(
					(int) $row['item_id'],
					array(
						'status'          => 'queued',
						'lock_token'      => '',
						'lock_expires_at' => null,
					)
				);
				Logger::log( 'job_recovered', __( 'An interrupted generation job was recovered.', 'md-beacon' ), (int) $row['item_id'], 'warning' );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Claim the next available jobs.
	 *
	 * @param int $limit Batch size.
	 * @return array
	 */
	public static function claim_batch( $limit ) {
		global $wpdb;
		$table = Installer::jobs_table();
		$now   = current_time( 'mysql', true );
		$limit = max( 1, min( 25, absint( $limit ) ) );
		$cache_key = 'md_beacon_claim_' . $limit;
		$rows      = wp_cache_get( $cache_key, 'md-beacon' );
		if ( ! is_array( $rows ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE status = 'queued' AND available_at <= %s ORDER BY priority ASC, id ASC LIMIT %d",
					$table,
					$now,
					$limit
				),
				ARRAY_A
			);
			$rows = is_array( $rows ) ? $rows : array();
			wp_cache_set( $cache_key, $rows, 'md-beacon', 5 );
		}

		$claimed = array();
		if ( ! is_array( $rows ) ) {
			return $claimed;
		}

		$timeout = (int) Settings::get_value( 'stuck_timeout' );
		foreach ( $rows as $row ) {
			$token   = wp_generate_password( 20, false, false );
			$expires = gmdate( 'Y-m-d H:i:s', time() + $timeout );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET status = 'processing', lock_token = %s, locked_at = %s, lock_expires_at = %s, attempts = attempts + 1, updated_at = %s WHERE id = %d AND status = 'queued'",
					$table,
					$token,
					$now,
					$expires,
					$now,
					(int) $row['id']
				)
			);
			if ( $updated ) {
				wp_cache_delete( 'md_beacon_all', 'md-beacon' );
				wp_cache_flush_group( 'md-beacon' );
				$row['lock_token'] = $token;
				$claimed[]         = $row;
				Discovery::update_item(
					(int) $row['item_id'],
					array(
						'status'          => 'processing',
						'lock_token'      => $token,
						'lock_expires_at' => $expires,
						'last_attempt_at' => $now,
					)
				);
			}
		}

		return $claimed;
	}

	/**
	 * Mark a job complete.
	 *
	 * @param int    $job_id Job ID.
	 * @param string $token  Lock token.
	 * @return void
	 */
	public static function complete_job( $job_id, $token ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$wpdb->update(
			Installer::jobs_table(),
			array(
				'status'          => 'done',
				'lock_token'      => '',
				'locked_at'       => null,
				'lock_expires_at' => null,
				'last_error'      => '',
				'updated_at'      => current_time( 'mysql', true ),
			),
			array(
				'id'         => absint( $job_id ),
				'lock_token' => $token,
			)
		);
		wp_cache_delete( 'md_beacon_all', 'md-beacon' );
		wp_cache_flush_group( 'md-beacon' );
	}

	/**
	 * Mark a job failed.
	 *
	 * @param int    $job_id Job ID.
	 * @param string $token  Lock token.
	 * @param string $error  Error.
	 * @return void
	 */
	public static function fail_job( $job_id, $token, $error ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$wpdb->update(
			Installer::jobs_table(),
			array(
				'status'          => 'failed',
				'lock_token'      => '',
				'locked_at'       => null,
				'lock_expires_at' => null,
				'last_error'      => Logger::sanitize_message( $error ),
				'updated_at'      => current_time( 'mysql', true ),
			),
			array(
				'id'         => absint( $job_id ),
				'lock_token' => $token,
			)
		);
		wp_cache_delete( 'md_beacon_all', 'md-beacon' );
		wp_cache_flush_group( 'md-beacon' );
	}
}
