<?php
/**
 * Activity logger.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes sanitized activity records.
 */
class Logger {
	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'md_beacon_logs';
	}

	/**
	 * Record an event.
	 *
	 * @param string $event   Event key.
	 * @param string $message Message.
	 * @param int    $item_id Item ID.
	 * @param string $level   Level.
	 * @return void
	 */
	public static function log( $event, $message, $item_id = 0, $level = 'info' ) {
		global $wpdb;

		$allowed_levels = array( 'info', 'warning', 'error', 'success' );
		$level          = in_array( $level, $allowed_levels, true ) ? $level : 'info';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$wpdb->insert(
			self::table(),
			array(
				'item_id'    => absint( $item_id ),
				'event'      => sanitize_key( $event ),
				'level'      => $level,
				'message'    => self::sanitize_message( $message ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
		wp_cache_delete( 'md_beacon_all', 'md-beacon' );
		wp_cache_flush_group( 'md-beacon' );
	}

	/**
	 * Sanitize a stored message.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	public static function sanitize_message( $message ) {
		$message = wp_strip_all_tags( (string) $message );
		$message = preg_replace( '/(authorization|cookie|api[_-]?key|password|secret|token)\s*[:=]\s*\S+/i', '$1=[redacted]', $message );
		return substr( (string) $message, 0, 1000 );
	}

	/**
	 * Paginated logs.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public static function query( $args ) {
		global $wpdb;

		$page     = max( 1, absint( isset( $args['page'] ) ? $args['page'] : 1 ) );
		$per_page = max( 1, min( 100, absint( isset( $args['per_page'] ) ? $args['per_page'] : 20 ) ) );
		$offset   = ( $page - 1 ) * $per_page;
		$table    = self::table();
		$event    = ! empty( $args['event'] ) ? sanitize_key( $args['event'] ) : '';
		$level    = ! empty( $args['level'] ) ? sanitize_key( $args['level'] ) : '';

		$cache_key = 'md_beacon_logs_' . md5( $event . '|' . $level . '|' . $page . '|' . $per_page );
		$cached    = wp_cache_get( $cache_key, 'md-beacon' );
		if ( is_array( $cached ) && isset( $cached['items'], $cached['total'] ) ) {
			return $cached;
		}

		if ( $event && $level ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE event = %s AND level = %s', $table, $event, $level ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE event = %s AND level = %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $event, $level, $per_page, $offset ), ARRAY_A );
		} elseif ( $event ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE event = %s', $table, $event ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE event = %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $event, $per_page, $offset ), ARRAY_A );
		} elseif ( $level ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE level = %s', $table, $level ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE level = %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $level, $per_page, $offset ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $per_page, $offset ), ARRAY_A );
		}

		$result = array(
			'items'    => is_array( $rows ) ? $rows : array(),
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
		);
		wp_cache_set( $cache_key, $result, 'md-beacon', 300 );

		return $result;
	}

	/**
	 * Delete logs older than retention.
	 *
	 * @return void
	 */
	public static function purge_expired() {
		global $wpdb;
		$days  = (int) Settings::get_value( 'log_retention_days' );
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)', $table, $days ) );
		wp_cache_delete( 'md_beacon_all', 'md-beacon' );
		wp_cache_flush_group( 'md-beacon' );
	}
}
