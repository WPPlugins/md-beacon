<?php
/**
 * AI discovery file.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * llms.txt generator.
 */
class Llms {
	/**
	 * Detect conflicts with a physical or third-party llms.txt.
	 *
	 * @return array
	 */
	public static function conflict_status() {
		$physical  = file_exists( ABSPATH . 'llms.txt' );
		$providers = self::other_providers();
		$mode      = Settings::get_value( 'llms_conflict_mode' );
		$blocked   = $physical && 'replace' !== $mode;
		return array(
			'physical_llms' => $physical ? 1 : 0,
			'providers'     => $providers,
			'mode'          => $mode,
			'blocked'       => $blocked ? 1 : 0,
		);
	}

	/**
	 * Detect other plugins that may already publish llms.txt.
	 *
	 * @return array
	 */
	public static function other_providers() {
		$providers = array();
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$providers[] = 'Rank Math';
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			$providers[] = 'Yoast SEO';
		}
		return $providers;
	}

	/**
	 * Move a physical llms.txt aside so MD Beacon can serve /llms.txt.
	 *
	 * Web servers return an existing file before WordPress runs. The previous
	 * file is kept in plugin storage and can be restored later.
	 *
	 * @return bool
	 */
	public static function take_over_physical_file() {
		if ( ! Settings::get_value( 'enable_llms' ) || 'replace' !== Settings::get_value( 'llms_conflict_mode' ) ) {
			return false;
		}

		$path = ABSPATH . 'llms.txt';
		if ( ! is_file( $path ) ) {
			return true;
		}
		if ( ! Storage::ensure_directory() ) {
			Logger::log( 'llms_takeover_failed', __( 'The existing llms.txt file could not be moved because Markdown storage is not writable.', 'md-beacon' ), 0, 'error' );
			return false;
		}

		$backup = self::backup_path();
		if ( ! file_exists( $backup ) && ! copy( $path, $backup ) ) {
			Logger::log( 'llms_takeover_failed', __( 'The existing llms.txt file could not be backed up.', 'md-beacon' ), 0, 'error' );
			return false;
		}

		wp_delete_file( $path );
		if ( file_exists( $path ) ) {
			Logger::log( 'llms_takeover_failed', __( 'The existing llms.txt file is still in place, so the web server will keep serving it.', 'md-beacon' ), 0, 'error' );
			return false;
		}

		update_option( 'md_beacon_llms_takeover', 1, false );
		self::invalidate_cache();
		Logger::log( 'llms_takeover', __( 'The previous llms.txt file was moved aside and MD Beacon now serves llms.txt.', 'md-beacon' ), 0, 'success' );
		return true;
	}

	/**
	 * Restore the llms.txt file that was moved aside.
	 *
	 * @return bool
	 */
	public static function restore_physical_file() {
		if ( ! get_option( 'md_beacon_llms_takeover' ) ) {
			return false;
		}

		$path   = ABSPATH . 'llms.txt';
		$backup = self::backup_path();
		if ( ! file_exists( $path ) && is_readable( $backup ) ) {
			Filesystem::restore_llms_file( $backup );
		}
		delete_option( 'md_beacon_llms_takeover' );
		if ( file_exists( $backup ) ) {
			wp_delete_file( $backup );
		}
		self::invalidate_cache();
		return file_exists( $path );
	}

	/**
	 * Backup path for a replaced llms.txt file.
	 *
	 * @return string
	 */
	public static function backup_path() {
		return trailingslashit( Storage::directory() ) . 'llms-previous.txt';
	}

	/**
	 * Build llms.txt.
	 *
	 * @return string|\WP_Error
	 */
	public static function build_index() {
		self::take_over_physical_file();
		$conflict = self::conflict_status();
		if ( ! empty( $conflict['blocked'] ) ) {
			return new \WP_Error( 'llms_conflict', __( 'A manually maintained llms.txt file already exists. Authorize replacement in MD Beacon settings if you want this plugin to serve llms.txt.', 'md-beacon' ) );
		}

		$cached = self::cache_get( 'md_beacon_llms_index' );
		if ( null !== $cached ) {
			return $cached;
		}

		$ids     = array();
		$lines   = array();
		$lines[] = '# ' . get_bloginfo( 'name' );
		$lines[] = '';
		$desc    = get_bloginfo( 'description' );
		if ( $desc ) {
			$lines[] = '> ' . $desc;
			$lines[] = '';
		}

		$groups = self::generated_groups();
		$seen   = array();
		foreach ( $groups as $label => $entries ) {
			if ( empty( $entries ) ) {
				continue;
			}
			$lines[] = '## ' . $label;
			$lines[] = '';
			foreach ( $entries as $entry ) {
				if ( isset( $seen[ $entry['url'] ] ) ) {
					continue;
				}
				$seen[ $entry['url'] ] = true;
				if ( ! empty( $entry['post_id'] ) ) {
					$ids[] = (int) $entry['post_id'];
				}
				$line = '- [' . $entry['title'] . '](' . $entry['url'] . ')';
				if ( '' !== $entry['description'] ) {
					$line .= ': ' . $entry['description'];
				}
				$lines[] = $line;
			}
			$lines[] = '';
		}

		$output = Converter::normalize( implode( "\n", $lines ) );
		self::cache_set( 'md_beacon_llms_index', $output, $ids );
		return $output;
	}

	/**
	 * Group successfully generated Markdown files for llms.txt.
	 *
	 * URLs come from the file registry. HTML page URLs are not listed.
	 *
	 * @return array
	 */
	private static function generated_groups() {
		global $wpdb;

		$groups = array();
		$table  = Installer::items_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table, read through the object cache where possible.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status IN ('generated','outdated') AND excluded = 0 ORDER BY title ASC",
				$table
			),
			ARRAY_A
		);
		$rows = is_array( $rows ) ? $rows : array();

		foreach ( $rows as $item ) {
			$url = isset( $item['markdown_url'] ) ? (string) $item['markdown_url'] : '';
			if ( ! self::is_registry_markdown_url( $url ) ) {
				continue;
			}
			if ( empty( $item['file_name'] ) || '' === Storage::read( $item['file_name'] ) ) {
				continue;
			}

			if ( 'home' === $item['object_type'] ) {
				if ( ! Visibility::is_home_eligible() ) {
					continue;
				}
				$groups[ __( 'Pages', 'md-beacon' ) ][] = array(
					'title'       => __( 'Homepage', 'md-beacon' ),
					'url'         => $url,
					'description' => (string) get_bloginfo( 'description' ),
					'post_id'     => 0,
				);
				continue;
			}

			if ( 'post' !== $item['object_type'] || ! Visibility::is_post_eligible( (int) $item['object_id'] ) ) {
				continue;
			}

			$post = get_post( (int) $item['object_id'] );
			if ( ! $post ) {
				continue;
			}

			$seo  = Adapters::seo_fields( $post );
			$desc = ! empty( $seo['description'] ) ? (string) $seo['description'] : '';
			$groups[ self::group_label( $post->post_type ) ][] = array(
				'title'       => get_the_title( $post ),
				'url'         => $url,
				'description' => $desc,
				'post_id'     => (int) $post->ID,
			);
		}

		if ( ! empty( $groups[ __( 'Pages', 'md-beacon' ) ] ) ) {
			$pages    = $groups[ __( 'Pages', 'md-beacon' ) ];
			$homepage = array();
			$rest     = array();
			foreach ( $pages as $entry ) {
				if ( __( 'Homepage', 'md-beacon' ) === $entry['title'] && empty( $entry['post_id'] ) ) {
					$homepage[] = $entry;
				} else {
					$rest[] = $entry;
				}
			}
			$groups[ __( 'Pages', 'md-beacon' ) ] = array_merge( $homepage, $rest );
		}

		return self::order_groups( $groups );
	}

	/**
	 * Whether a registry URL is a public Markdown address.
	 *
	 * @param string $url Registry URL.
	 * @return bool
	 */
	private static function is_registry_markdown_url( $url ) {
		if ( '' === $url ) {
			return false;
		}
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return false;
		}
		return (bool) preg_match( '#/index\.md$#', $path );
	}

	/**
	 * Human group label for a post type.
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	private static function group_label( $post_type ) {
		if ( 'page' === $post_type ) {
			return __( 'Pages', 'md-beacon' );
		}
		if ( 'post' === $post_type ) {
			return __( 'Blog Posts', 'md-beacon' );
		}
		if ( 'product' === $post_type ) {
			return __( 'Products', 'md-beacon' );
		}
		if ( in_array( $post_type, array( 'service', 'services' ), true ) ) {
			return __( 'Services', 'md-beacon' );
		}
		$object = get_post_type_object( $post_type );
		return $object ? $object->labels->name : $post_type;
	}

	/**
	 * Keep discovery groups in a stable order.
	 *
	 * @param array $groups Grouped entries.
	 * @return array
	 */
	private static function order_groups( $groups ) {
		$preferred = array(
			__( 'Pages', 'md-beacon' ),
			__( 'Blog Posts', 'md-beacon' ),
			__( 'Products', 'md-beacon' ),
			__( 'Services', 'md-beacon' ),
		);
		$ordered   = array();
		foreach ( $preferred as $label ) {
			if ( ! empty( $groups[ $label ] ) ) {
				$ordered[ $label ] = $groups[ $label ];
				unset( $groups[ $label ] );
			}
		}
		ksort( $groups );
		foreach ( $groups as $label => $entries ) {
			if ( ! empty( $entries ) ) {
				$ordered[ $label ] = $entries;
			}
		}
		return $ordered;
	}

	/**
	 * Read a cached discovery file only if every included post is still public.
	 *
	 * @param string $key Transient key.
	 * @return string|null
	 */
	private static function cache_get( $key ) {
		$cached = get_transient( $key );
		if ( ! is_array( $cached ) || ! isset( $cached['body'], $cached['ids'] ) || ! is_string( $cached['body'] ) || ! is_array( $cached['ids'] ) ) {
			return null;
		}
		foreach ( $cached['ids'] as $post_id ) {
			if ( ! Visibility::is_post_eligible( (int) $post_id ) ) {
				delete_transient( $key );
				return null;
			}
		}
		return $cached['body'];
	}

	/**
	 * Cache a discovery file with the post IDs it contains.
	 *
	 * @param string $key  Transient key.
	 * @param string $body File body.
	 * @param int[]  $ids  Included post IDs.
	 * @return void
	 */
	private static function cache_set( $key, $body, $ids ) {
		set_transient(
			$key,
			array(
				'body' => $body,
				'ids'  => array_values( array_unique( array_map( 'intval', $ids ) ) ),
			),
			10 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * Clear the cached discovery file.
	 *
	 * @return void
	 */
	public static function invalidate_cache() {
		delete_transient( 'md_beacon_llms_index' );
		delete_transient( 'md_beacon_llms_full' );
	}
}
