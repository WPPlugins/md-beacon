<?php
/**
 * Content discovery and item records.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Discovers eligible content and stores status rows.
 */
class Discovery {
	/**
	 * Get item by ID.
	 *
	 * @param int $item_id Item ID.
	 * @return array|null
	 */
	public static function get_item( $item_id ) {
		global $wpdb;
		$item_id   = absint( $item_id );
		$cache_key = 'md_beacon_item_' . $item_id;
		$cached    = wp_cache_get( $cache_key, 'md-beacon' );
		if ( is_array( $cached ) && array_key_exists( 'row', $cached ) ) {
			return $cached['row'];
		}

		$table = Installer::items_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $item_id ), ARRAY_A );
		$row   = $row ? $row : null;
		wp_cache_set( $cache_key, array( 'row' => $row ), 'md-beacon', 300 );
		return $row;
	}

	/**
	 * Get item by object.
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @return array|null
	 */
	public static function get_item_by_object( $object_type, $object_id ) {
		global $wpdb;
		$object_type = sanitize_key( $object_type );
		$object_id   = absint( $object_id );
		$cache_key   = 'md_beacon_object_' . $object_type . '_' . $object_id;
		$cached      = wp_cache_get( $cache_key, 'md-beacon' );
		if ( is_array( $cached ) && array_key_exists( 'row', $cached ) ) {
			return $cached['row'];
		}

		$table = Installer::items_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE object_type = %s AND object_id = %d',
				$table,
				$object_type,
				$object_id
			),
			ARRAY_A
		);
		$row = $row ? $row : null;
		wp_cache_set( $cache_key, array( 'row' => $row ), 'md-beacon', 300 );
		return $row;
	}

	/**
	 * Seed records for current eligible content.
	 *
	 * @return int Number of records touched.
	 */
	public static function seed_records() {
		$count = 0;
		self::upsert_home();
		++$count;

		$paged = 1;
		do {
			$query = new \WP_Query(
				array(
					'post_type'              => Visibility::supported_post_types(),
					'post_status'            => 'publish',
					'posts_per_page'         => 100,
					'paged'                  => $paged,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => false,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			foreach ( $query->posts as $post ) {
				if ( Visibility::is_post_eligible( $post ) ) {
					self::upsert_post( $post );
					++$count;
				}
			}
			++$paged;
		} while ( $paged <= (int) $query->max_num_pages );

		self::mark_ineligible_records();
		return $count;
	}

	/**
	 * Insert or update a post record.
	 *
	 * @param \WP_Post $post Post.
	 * @return int Item ID.
	 */
	public static function upsert_post( $post ) {
		return self::upsert(
			array(
				'object_id'          => (int) $post->ID,
				'object_type'        => 'post',
				'post_type'          => $post->post_type,
				'title'              => get_the_title( $post ),
				'source_url'         => get_permalink( $post ),
				'markdown_url'       => Visibility::markdown_url_for_post( $post->ID ),
				'source_modified_at' => get_post_modified_time( 'Y-m-d H:i:s', true, $post ),
			)
		);
	}

	/**
	 * Insert or update the homepage record.
	 *
	 * @return int
	 */
	public static function upsert_home() {
		return self::upsert(
			array(
				'object_id'          => 0,
				'object_type'        => 'home',
				'post_type'          => 'home',
				'title'              => get_bloginfo( 'name' ),
				'source_url'         => home_url( '/' ),
				'markdown_url'       => home_url( '/index.md' ),
				'source_modified_at' => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Upsert a record.
	 *
	 * @param array $data Record data.
	 * @return int
	 */
	public static function upsert( $data ) {
		global $wpdb;
		$table    = Installer::items_table();
		$now      = current_time( 'mysql', true );
		$existing = self::get_item_by_object( $data['object_type'], $data['object_id'] );

		if ( $existing ) {
			$update = array(
				'post_type'          => $data['post_type'],
				'title'              => $data['title'],
				'source_url'         => $data['source_url'],
				'markdown_url'       => $data['markdown_url'],
				'source_modified_at' => $data['source_modified_at'],
				'updated_at'         => $now,
			);
			if ( ! empty( $existing['fingerprint'] ) && 'generated' === $existing['status'] && $existing['source_url'] !== $data['source_url'] ) {
				$update['status'] = 'outdated';
			} elseif ( 'excluded' === $existing['status'] && empty( $existing['excluded'] ) ) {
				// Content became public again after it was skipped automatically.
				$update['status'] = ! empty( $existing['file_name'] ) ? 'outdated' : 'not_generated';
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$wpdb->update( $table, $update, array( 'id' => (int) $existing['id'] ) );
			wp_cache_delete( 'md_beacon_all', 'md-beacon' );
			wp_cache_flush_group( 'md-beacon' );
			return (int) $existing['id'];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$wpdb->insert(
			$table,
			array(
				'object_id'          => (int) $data['object_id'],
				'object_type'        => $data['object_type'],
				'post_type'          => $data['post_type'],
				'title'              => $data['title'],
				'source_url'         => $data['source_url'],
				'markdown_url'       => $data['markdown_url'],
				'status'             => 'not_generated',
				'source_modified_at' => $data['source_modified_at'],
				'created_at'         => $now,
				'updated_at'         => $now,
			)
		);

		wp_cache_delete( 'md_beacon_all', 'md-beacon' );
		wp_cache_flush_group( 'md-beacon' );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Update item fields.
	 *
	 * @param int   $item_id Item ID.
	 * @param array $fields  Fields.
	 * @return void
	 */
	public static function update_item( $item_id, $fields ) {
		global $wpdb;
		$fields['updated_at'] = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$wpdb->update( Installer::items_table(), $fields, array( 'id' => absint( $item_id ) ) );
		wp_cache_delete( 'md_beacon_all', 'md-beacon' );
		wp_cache_flush_group( 'md-beacon' );
	}

	/**
	 * Mark records that are no longer eligible.
	 *
	 * @return void
	 */
	public static function mark_ineligible_records() {
		global $wpdb;
		$cache_key = 'md_beacon_ineligible_scan';
		$rows      = wp_cache_get( $cache_key, 'md-beacon' );
		if ( ! is_array( $rows ) ) {
			$table = Installer::items_table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, object_type, object_id, file_name, excluded, status FROM %i', $table ), ARRAY_A );
			$rows  = is_array( $rows ) ? $rows : array();
			wp_cache_set( $cache_key, $rows, 'md-beacon', 300 );
		}
		if ( ! is_array( $rows ) ) {
			return;
		}
		$changed = false;
		foreach ( $rows as $row ) {
			$eligible = false;
			if ( 'home' === $row['object_type'] ) {
				$eligible = Visibility::is_home_eligible();
			} else {
				$eligible = Visibility::is_post_eligible( (int) $row['object_id'] );
			}
			if ( $eligible ) {
				if ( 'excluded' === $row['status'] && empty( $row['excluded'] ) ) {
					self::update_item(
						(int) $row['id'],
						array(
							'status' => ! empty( $row['file_name'] ) ? 'outdated' : 'not_generated',
						)
					);
					$changed = true;
				}
				continue;
			}
			if ( 'excluded' === $row['status'] && empty( $row['file_name'] ) ) {
				continue;
			}
			self::update_item(
				(int) $row['id'],
				array(
					'status'    => 'excluded',
					'file_name' => '',
					'file_size' => 0,
				)
			);
			$changed = true;
			if ( ! empty( $row['file_name'] ) ) {
				Storage::delete( $row['file_name'] );
				Logger::log( 'file_removed', __( 'Markdown was removed because the content is no longer publicly eligible.', 'md-beacon' ), (int) $row['id'], 'warning' );
			}
		}
		if ( $changed ) {
			wp_cache_delete( $cache_key, 'md-beacon' );
			wp_cache_delete( 'md_beacon_stats_status', 'md-beacon' );
			wp_cache_delete( 'md_beacon_stats_type', 'md-beacon' );
		}
	}

	/**
	 * Dashboard and list statistics.
	 *
	 * @return array
	 */
	public static function stats() {
		global $wpdb;
		if ( false === get_transient( 'md_beacon_eligibility_scan' ) ) {
			self::mark_ineligible_records();
			set_transient( 'md_beacon_eligibility_scan', 1, 30 );
		}
		$table     = Installer::items_table();
		$cache_key = 'md_beacon_stats_status';
		$rows      = wp_cache_get( $cache_key, 'md-beacon' );
		if ( ! is_array( $rows ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i GROUP BY status', $table ), ARRAY_A );
			$rows = is_array( $rows ) ? $rows : array();
			wp_cache_set( $cache_key, $rows, 'md-beacon', 300 );
		}
		$map   = array(
			'not_generated'   => 0,
			'queued'          => 0,
			'processing'      => 0,
			'generated'       => 0,
			'outdated'        => 0,
			'failed'          => 0,
			'retry_scheduled' => 0,
			'excluded'        => 0,
		);
		$total = 0;
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$status = $row['status'];
				if ( isset( $map[ $status ] ) ) {
					$map[ $status ] = (int) $row['total'];
				}
				$total += (int) $row['total'];
			}
		}

		$type_key = 'md_beacon_stats_type';
		$by_type  = wp_cache_get( $type_key, 'md-beacon' );
		if ( ! is_array( $by_type ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$by_type = $wpdb->get_results( $wpdb->prepare( "SELECT post_type, COUNT(*) AS total FROM %i WHERE status <> 'excluded' GROUP BY post_type", $table ), ARRAY_A );
			$by_type = is_array( $by_type ) ? $by_type : array();
			wp_cache_set( $type_key, $by_type, 'md-beacon', 300 );
		}
		$generated = $map['generated'];
		$eligible  = max( 0, $total - $map['excluded'] );
		$runtime   = get_option( 'md_beacon_runtime', array() );
		if ( ! is_array( $runtime ) ) {
			$runtime = array();
		}
		$pending_work = $map['queued'] + $map['processing'] + $map['retry_scheduled'];
		$job_done     = isset( $runtime['job_success'] ) ? (int) $runtime['job_success'] : 0;
		$job_failed   = isset( $runtime['job_failed'] ) ? (int) $runtime['job_failed'] : 0;
		$job_total    = isset( $runtime['job_total'] ) ? (int) $runtime['job_total'] : 0;
		$job_closed   = $job_total > 0 && ( $job_done + $job_failed ) >= $job_total;
		$updated      = $job_done;
		if ( $pending_work > 0 && ( 0 === $job_total || $job_closed ) && 0 === $map['processing'] ) {
			// A finished job counter must not describe a newer queue.
			$updated = 0;
		}
		$unfinished   = $pending_work + $map['not_generated'] + $map['outdated'];
		if ( $eligible > 0 ) {
			$percent = round( ( $generated / $eligible ) * 100, 1 );
		} else {
			$percent = 0;
		}
		if ( $unfinished > 0 ) {
			$percent = min( 99, $percent );
		}
		$status_label = __( 'Idle', 'md-beacon' );
		if ( Settings::get_value( 'paused' ) ) {
			$status_label = __( 'Paused', 'md-beacon' );
		} elseif ( $pending_work > 0 ) {
			$status_label = __( 'Generating', 'md-beacon' );
		} elseif ( $unfinished > 0 ) {
			$status_label = __( 'Waiting', 'md-beacon' );
		} elseif ( $map['failed'] > 0 ) {
			$status_label = __( 'Completed with Errors', 'md-beacon' );
		} elseif ( $eligible > 0 && $generated >= $eligible ) {
			$status_label = __( 'Complete', 'md-beacon' );
		}
		$next_sync = wp_next_scheduled( 'md_beacon_process_queue' );

		return array(
			'total'            => $total,
			'eligible'         => $eligible,
			'generated'        => $generated,
			'remaining'        => max( 0, $eligible - $generated ),
			'queued'           => $map['queued'],
			'processing'       => $map['processing'],
			'failed'           => $map['failed'],
			'outdated'         => $map['outdated'],
			'excluded'         => $map['excluded'],
			'retry_scheduled'  => $map['retry_scheduled'],
			'not_generated'    => $map['not_generated'],
			'pending'          => $map['not_generated'] + $map['queued'] + $map['outdated'] + $map['retry_scheduled'],
			'skipped'          => $map['excluded'],
			'updated'          => $updated,
			'completion'       => $percent,
			'generation_status' => $status_label,
			'current_item'     => ( $map['processing'] > 0 && ! empty( $runtime['current_item'] ) ) ? (string) $runtime['current_item'] : '',
			'llms_status'      => self::llms_status_label(),
			'active'           => $pending_work > 0 ? 1 : 0,
			'total_size'       => Storage::total_size(),
			'total_size_human' => size_format( Storage::total_size() ),
			'by_type'          => is_array( $by_type ) ? $by_type : array(),
			'last_sync'        => isset( $runtime['last_sync'] ) ? $runtime['last_sync'] : '',
			'next_sync'        => $next_sync ? gmdate( 'c', $next_sync ) : '',
			'last_sync_human'  => self::format_utc_mysql( isset( $runtime['last_sync'] ) ? $runtime['last_sync'] : '' ),
			'next_sync_human'  => $next_sync ? wp_date( get_option( 'date_format' ) . ' · ' . get_option( 'time_format' ), $next_sync ) : '',
			'paused'           => (int) Settings::get_value( 'paused' ),
		);
	}

	/**
	 * Paginated item query.
	 *
	 * @param array $args Args.
	 * @return array
	 */
	public static function query_items( $args ) {
		global $wpdb;
		$table    = Installer::items_table();
		$page     = max( 1, absint( isset( $args['page'] ) ? $args['page'] : 1 ) );
		$per_page = max( 1, min( 100, absint( isset( $args['per_page'] ) ? $args['per_page'] : 20 ) ) );
		$offset   = ( $page - 1 ) * $per_page;
		$orderby  = isset( $args['orderby'] ) ? sanitize_key( $args['orderby'] ) : 'updated_at';
		$order    = isset( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$filters  = self::item_filter_values( $args );

		$count_key = 'md_beacon_item_count_' . md5( (string) wp_json_encode( $filters ) );
		$cached    = wp_cache_get( $count_key, 'md-beacon' );
		if ( false !== $cached ) {
			$total = (int) $cached;
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s )',
					$table,
					$filters['status'],
					$filters['status'],
					$filters['post_type'],
					$filters['post_type'],
					$filters['search'],
					$filters['like'],
					$filters['like'],
					$filters['like'],
					$filters['modified_from_on'],
					$filters['modified_from'],
					$filters['modified_to_on'],
					$filters['modified_to'],
					$filters['generated_from_on'],
					$filters['generated_from'],
					$filters['generated_to_on'],
					$filters['generated_to']
				)
			);
			wp_cache_set( $count_key, $total, 'md-beacon', 300 );
		}

		$items = self::query_ordered_items( $table, $filters, $orderby, $order, $per_page, $offset );

		return array(
			'items'    => is_array( $items ) ? $items : array(),
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Normalize item-list filters.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	private static function item_filter_values( $args ) {
		global $wpdb;

		$search         = ! empty( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '';
		$modified_from  = self::filter_date( isset( $args['modified_from'] ) ? $args['modified_from'] : '', false );
		$modified_to    = self::filter_date( isset( $args['modified_to'] ) ? $args['modified_to'] : '', true );
		$generated_from = self::filter_date( isset( $args['generated_from'] ) ? $args['generated_from'] : '', false );
		$generated_to   = self::filter_date( isset( $args['generated_to'] ) ? $args['generated_to'] : '', true );

		return array(
			'status'            => ! empty( $args['status'] ) ? sanitize_key( $args['status'] ) : '',
			'post_type'         => ! empty( $args['post_type'] ) ? sanitize_key( $args['post_type'] ) : '',
			'search'            => $search,
			'like'              => '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '',
			'modified_from_on'  => '' !== $modified_from ? 1 : 0,
			'modified_from'     => '' !== $modified_from ? $modified_from : '1000-01-01 00:00:00',
			'modified_to_on'    => '' !== $modified_to ? 1 : 0,
			'modified_to'       => '' !== $modified_to ? $modified_to : '9999-12-31 23:59:59',
			'generated_from_on' => '' !== $generated_from ? 1 : 0,
			'generated_from'    => '' !== $generated_from ? $generated_from : '1000-01-01 00:00:00',
			'generated_to_on'   => '' !== $generated_to ? 1 : 0,
			'generated_to'      => '' !== $generated_to ? $generated_to : '9999-12-31 23:59:59',
		);
	}

	/**
	 * Return a validated date bound or an empty string.
	 *
	 * @param string $value Date value.
	 * @param bool   $end   Whether this is the end of the day.
	 * @return string
	 */
	private static function filter_date( $value, $end ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $value ) ) {
			return '';
		}
		return $value . ( $end ? ' 23:59:59' : ' 00:00:00' );
	}

	/**
	 * Fetch item rows with a whitelisted sort.
	 *
	 * @param string $table    Table name.
	 * @param array  $filters  Filter values.
	 * @param string $orderby  Column.
	 * @param string $order    Direction.
	 * @param int    $per_page Page size.
	 * @param int    $offset   Offset.
	 * @return array
	 */
	private static function query_ordered_items( $table, $filters, $orderby, $order, $per_page, $offset ) {
		global $wpdb;

		if ( 'title' === $orderby && 'ASC' === $order ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'title_asc' );
		}
		if ( 'title' === $orderby ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'title_desc' );
		}
		if ( 'post_type' === $orderby && 'ASC' === $order ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'post_type_asc' );
		}
		if ( 'post_type' === $orderby ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'post_type_desc' );
		}
		if ( 'status' === $orderby && 'ASC' === $order ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'status_asc' );
		}
		if ( 'status' === $orderby ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'status_desc' );
		}
		if ( 'file_size' === $orderby && 'ASC' === $order ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'file_size_asc' );
		}
		if ( 'file_size' === $orderby ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'file_size_desc' );
		}
		if ( 'word_count' === $orderby && 'ASC' === $order ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'word_count_asc' );
		}
		if ( 'word_count' === $orderby ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'word_count_desc' );
		}
		if ( 'retry_count' === $orderby && 'ASC' === $order ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'retry_count_asc' );
		}
		if ( 'retry_count' === $orderby ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'retry_count_desc' );
		}
		if ( 'last_success_at' === $orderby && 'ASC' === $order ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'last_success_at_asc' );
		}
		if ( 'last_success_at' === $orderby ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'last_success_at_desc' );
		}
		if ( 'ASC' === $order ) {
			return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'updated_at_asc' );
		}

		return self::fetch_item_rows( $table, $filters, $per_page, $offset, 'updated_at_desc' );
	}

	/**
	 * Run one literal item-list query.
	 *
	 * @param string $table    Table name.
	 * @param array  $filters  Filter values.
	 * @param int    $per_page Page size.
	 * @param int    $offset   Offset.
	 * @param string $sort     Whitelisted sort key.
	 * @return array
	 */
	private static function fetch_item_rows( $table, $filters, $per_page, $offset, $sort ) {
		global $wpdb;

		$cache_key = 'md_beacon_item_rows_' . md5( (string) wp_json_encode( array( $sort, $filters, $per_page, $offset ) ) );
		$cached    = wp_cache_get( $cache_key, 'md-beacon' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$rows = array();
		switch ( $sort ) {
			case 'title_asc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY title ASC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'title_desc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY title DESC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'post_type_asc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY post_type ASC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'post_type_desc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY post_type DESC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'status_asc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY status ASC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'status_desc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY status DESC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'file_size_asc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY file_size ASC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'file_size_desc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY file_size DESC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'word_count_asc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY word_count ASC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'word_count_desc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY word_count DESC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'retry_count_asc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY retry_count ASC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'retry_count_desc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY retry_count DESC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'last_success_at_asc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY last_success_at ASC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'last_success_at_desc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY last_success_at DESC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			case 'updated_at_asc':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY updated_at ASC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
			default:
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( %s = \'\' OR status = %s ) AND ( %s = \'\' OR post_type = %s ) AND ( %s = \'\' OR title LIKE %s OR source_url LIKE %s OR markdown_url LIKE %s ) AND ( %d = 0 OR source_modified_at >= %s ) AND ( %d = 0 OR source_modified_at <= %s ) AND ( %d = 0 OR last_success_at >= %s ) AND ( %d = 0 OR last_success_at <= %s ) ORDER BY updated_at DESC LIMIT %d OFFSET %d', $table, $filters['status'], $filters['status'], $filters['post_type'], $filters['post_type'], $filters['search'], $filters['like'], $filters['like'], $filters['like'], $filters['modified_from_on'], $filters['modified_from'], $filters['modified_to_on'], $filters['modified_to'], $filters['generated_from_on'], $filters['generated_from'], $filters['generated_to_on'], $filters['generated_to'], $per_page, $offset ), ARRAY_A );
				break;
		}

		$rows = is_array( $rows ) ? $rows : array();
		wp_cache_set( $cache_key, $rows, 'md-beacon', 300 );
		return $rows;
	}

	/**
	 * Format a UTC MySQL datetime for admin display.
	 *
	 * @param string $mysql UTC datetime.
	 * @return string
	 */
	public static function format_utc_mysql( $mysql ) {
		if ( ! $mysql ) {
			return '';
		}
		$timestamp = strtotime( $mysql . ' UTC' );
		if ( ! $timestamp ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' · ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Discovery file status for the dashboard.
	 *
	 * @return string
	 */
	public static function llms_status_label() {
		if ( ! Settings::get_value( 'enable_llms' ) ) {
			return __( 'Off', 'md-beacon' );
		}
		$conflict = Llms::conflict_status();
		if ( ! empty( $conflict['blocked'] ) ) {
			return __( 'Waiting for llms.txt conflict choice', 'md-beacon' );
		}
		return __( 'Updates automatically', 'md-beacon' );
	}
}
