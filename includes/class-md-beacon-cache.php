<?php
/**
 * Object cache group for custom-table queries.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared cache group and lifetime.
 *
 * Query functions call wp_cache_get(), wp_cache_set(), and wp_cache_delete()
 * directly so cached reads stay visible to WordPress coding standards.
 */
class Cache {
	/**
	 * Cache group.
	 */
	const GROUP = 'md-beacon';

	/**
	 * Cache lifetime in seconds.
	 */
	const TTL = 300;
}
