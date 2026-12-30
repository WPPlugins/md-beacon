<?php
/**
 * Markdown generation worker.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Processes claimed jobs.
 */
class Generator {
	/**
	 * Process a batch.
	 *
	 * @return array
	 */
	public static function process_batch() {
		$result = array(
			'processed' => 0,
			'success'   => 0,
			'failed'    => 0,
			'recovered' => 0,
		);

		if ( ! Settings::get_value( 'enabled' ) || Settings::get_value( 'paused' ) ) {
			return $result;
		}

		$result['recovered'] = Queue::recover_stuck();
		$jobs                = Queue::claim_batch( (int) Settings::get_value( 'batch_size' ) );

		foreach ( $jobs as $job ) {
			++$result['processed'];
			$ok = self::process_job( $job );
			if ( $ok ) {
				++$result['success'];
			} else {
				++$result['failed'];
			}
		}

		$runtime = get_option( 'md_beacon_runtime', array() );
		if ( ! is_array( $runtime ) ) {
			$runtime = array();
		}
		$runtime['last_process'] = current_time( 'mysql', true );
		update_option( 'md_beacon_runtime', $runtime, false );

		return $result;
	}

	/**
	 * Process one claimed job.
	 *
	 * @param array $job Job row.
	 * @return bool
	 */
	public static function process_job( $job ) {
		$item = Discovery::get_item( (int) $job['item_id'] );
		if ( ! $item ) {
			Queue::fail_job( (int) $job['id'], $job['lock_token'], __( 'The content record no longer exists.', 'md-beacon' ) );
			self::record_job_result( false, '' );
			return false;
		}

		self::record_job_result( null, isset( $item['title'] ) ? (string) $item['title'] : '' );

		if ( ! empty( $item['manual_edit'] ) && ! empty( $item['file_name'] ) && '' !== Storage::read( $item['file_name'] ) ) {
			Queue::complete_job( (int) $job['id'], $job['lock_token'] );
			Discovery::update_item(
				(int) $item['id'],
				array(
					'status'          => 'generated',
					'lock_token'      => '',
					'lock_expires_at' => null,
				)
			);
			self::record_job_result( true, (string) $item['title'] );
			return true;
		}

		$started = microtime( true );
		$built   = Extractor::build( $item );
		if ( is_wp_error( $built ) ) {
			Queue::fail_job( (int) $job['id'], $job['lock_token'], $built->get_error_message() );
			Retry::handle_failure( $item, $built );
			self::record_job_result( false, (string) $item['title'] );
			return false;
		}

		if ( ! empty( $item['fingerprint'] ) && $item['fingerprint'] === $built['fingerprint'] && 'generated' === $item['status'] && ! empty( $item['file_name'] ) && Storage::read( $item['file_name'] ) ) {
			Queue::complete_job( (int) $job['id'], $job['lock_token'] );
			Discovery::update_item(
				(int) $item['id'],
				array(
					'status'          => 'generated',
					'lock_token'      => '',
					'lock_expires_at' => null,
				)
			);
			self::record_job_result( true, (string) $item['title'] );
			return true;
		}

		$file_name = $item['file_name'] ? $item['file_name'] : Storage::file_name( $item['object_type'], (int) $item['object_id'] );
		$written   = Storage::write( $file_name, $built['markdown'] );
		if ( is_wp_error( $written ) ) {
			Queue::fail_job( (int) $job['id'], $job['lock_token'], $written->get_error_message() );
			Retry::handle_failure( $item, $written );
			self::record_job_result( false, (string) $item['title'] );
			return false;
		}

		$duration = (int) round( ( microtime( true ) - $started ) * 1000 );
		Discovery::update_item(
			(int) $item['id'],
			array(
				'status'             => 'generated',
				'fingerprint'        => $built['fingerprint'],
				'file_name'          => $file_name,
				'file_size'          => $written['file_size'],
				'word_count'         => $written['word_count'],
				'last_success_at'    => current_time( 'mysql', true ),
				'source_modified_at' => $built['source_modified_at'],
				'duration_ms'        => $duration,
				'retry_count'        => 0,
				'next_retry_at'      => null,
				'failure_reason'     => '',
				'lock_token'         => '',
				'lock_expires_at'    => null,
			)
		);
		Queue::complete_job( (int) $job['id'], $job['lock_token'] );
		Logger::log( 'generation_success', __( 'Markdown generated successfully.', 'md-beacon' ), (int) $item['id'], 'success' );
		if ( (int) $item['retry_count'] > 0 ) {
			Logger::log( 'retry_recovered', __( 'A previously failed Markdown file was recovered.', 'md-beacon' ), (int) $item['id'], 'success' );
		}

		Llms::invalidate_cache();
		self::record_job_result( true, (string) $item['title'] );
		return true;
	}

	/**
	 * Remember the current job item and terminal counts.
	 *
	 * @param bool|null $success Null while an item is starting.
	 * @param string    $title   Item title.
	 * @return void
	 */
	private static function record_job_result( $success, $title ) {
		$runtime = get_option( 'md_beacon_runtime', array() );
		if ( ! is_array( $runtime ) ) {
			$runtime = array();
		}
		if ( '' !== $title ) {
			$runtime['current_item'] = $title;
		}
		if ( true === $success ) {
			$runtime['job_success'] = isset( $runtime['job_success'] ) ? (int) $runtime['job_success'] + 1 : 1;
		} elseif ( false === $success ) {
			$runtime['job_failed'] = isset( $runtime['job_failed'] ) ? (int) $runtime['job_failed'] + 1 : 1;
		}
		update_option( 'md_beacon_runtime', $runtime, false );
	}

	/**
	 * Read a safe public Markdown body for an object.
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @return string|\WP_Error
	 */
	public static function get_public_markdown( $object_type, $object_id ) {
		if ( 'home' === $object_type ) {
			if ( ! Visibility::is_home_eligible() ) {
				return new \WP_Error( 'not_found', __( 'Markdown is not available.', 'md-beacon' ) );
			}
		} elseif ( ! Visibility::is_post_eligible( (int) $object_id ) ) {
			return new \WP_Error( 'not_found', __( 'Markdown is not available.', 'md-beacon' ) );
		}

		$item = Discovery::get_item_by_object( $object_type, (int) $object_id );
		if ( ! $item || empty( $item['file_name'] ) ) {
			return new \WP_Error( 'not_ready', __( 'Markdown has not been generated yet.', 'md-beacon' ) );
		}

		if ( 'home' === $object_type ) {
			if ( ! Visibility::is_home_eligible() ) {
				return new \WP_Error( 'not_found', __( 'Markdown is not available.', 'md-beacon' ) );
			}
		} elseif ( ! Visibility::is_post_eligible( (int) $object_id ) ) {
			return new \WP_Error( 'not_found', __( 'Markdown is not available.', 'md-beacon' ) );
		}

		$body = Storage::read( $item['file_name'] );
		if ( '' === $body ) {
			return new \WP_Error( 'missing_file', __( 'The Markdown file is missing.', 'md-beacon' ) );
		}

		$expiration = (int) Settings::get_value( 'cache_expiration' );
		if ( $expiration > 0 && ! empty( $item['last_success_at'] ) ) {
			$age = time() - strtotime( $item['last_success_at'] . ' UTC' );
			if ( $age > $expiration ) {
				Discovery::update_item( (int) $item['id'], array( 'status' => 'outdated' ) );
				Queue::enqueue_item( (int) $item['id'] );
			}
		}

		$clean = Sanitizer::sanitize_markdown( $body );
		return is_wp_error( $clean ) ? $body : $clean;
	}
}
