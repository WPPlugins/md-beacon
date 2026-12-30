<?php
/**
 * Public content eligibility and URL helpers.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Visibility service used by every public and cache path.
 */
class Visibility {
	/**
	 * Supported public post types.
	 *
	 * @return array
	 */
	public static function supported_post_types() {
		$settings = Settings::get();
		$types    = $settings['post_types'];
		$excluded = $settings['excluded_post_types'];
		$public   = get_post_types( array( 'public' => true ), 'names' );
		$allowed  = array();

		foreach ( $types as $type ) {
			if ( in_array( $type, $excluded, true ) ) {
				continue;
			}
			if ( isset( $public[ $type ] ) || post_type_exists( $type ) ) {
				$object = get_post_type_object( $type );
				if ( $object && ! empty( $object->public ) ) {
					$allowed[] = $type;
				}
			}
		}

		/**
		 * Filter supported post types.
		 *
		 * @param array $allowed Post types.
		 */
		return array_values( array_unique( apply_filters( 'md_beacon_supported_post_types', $allowed ) ) );
	}

	/**
	 * Whether a post is eligible for public Markdown.
	 *
	 * @param int|\WP_Post $post Post.
	 * @return bool
	 */
	public static function is_post_eligible( $post ) {
		$post = get_post( $post );
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		if ( ! Settings::get_value( 'enabled' ) ) {
			return false;
		}

		if ( 'publish' !== $post->post_status ) {
			return false;
		}

		if ( post_password_required( $post ) || '' !== (string) $post->post_password ) {
			return false;
		}

		if ( ! in_array( $post->post_type, self::supported_post_types(), true ) ) {
			return false;
		}

		if ( in_array( (int) $post->ID, Settings::get_value( 'excluded_pages' ), true ) ) {
			return false;
		}

		if ( self::is_unmodified_default_content( $post ) ) {
			return false;
		}

		if ( ! is_post_type_viewable( $post->post_type ) ) {
			return false;
		}

		if ( function_exists( 'is_post_publicly_viewable' ) && ! is_post_publicly_viewable( $post ) ) {
			return false;
		}

		$item = Discovery::get_item_by_object( 'post', (int) $post->ID );
		if ( $item && (int) $item['excluded'] === 1 ) {
			return false;
		}

		/**
		 * Filter post eligibility.
		 *
		 * @param bool     $eligible Eligible.
		 * @param \WP_Post $post     Post.
		 */
		return (bool) apply_filters( 'md_beacon_is_post_eligible', true, $post );
	}

	/**
	 * Whether a post is unmodified default WordPress demo content.
	 *
	 * Title alone is not enough. The default slug and the original demo text
	 * must both still be present. A manual inclusion ID keeps the item public.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function is_unmodified_default_content( $post ) {
		if ( ! Settings::get_value( 'exclude_default_content' ) ) {
			return false;
		}
		if ( in_array( (int) $post->ID, Settings::get_value( 'included_pages' ), true ) ) {
			return false;
		}

		$text = html_entity_decode( wp_strip_all_tags( (string) $post->post_content ), ENT_QUOTES, 'UTF-8' );
		if ( 'page' === $post->post_type && 'sample-page' === $post->post_name ) {
			return false !== strpos( $text, 'This is an example page.' ) && false !== strpos( $text, 'different from a blog post' );
		}
		if ( 'post' === $post->post_type && 'hello-world' === $post->post_name ) {
			return false !== strpos( $text, 'Welcome to WordPress. This is your first post.' );
		}

		return false;
	}

	/**
	 * Whether the homepage representation is eligible.
	 *
	 * @return bool
	 */
	public static function is_home_eligible() {
		if ( ! Settings::get_value( 'enabled' ) ) {
			return false;
		}
		$item = Discovery::get_item_by_object( 'home', 0 );
		if ( $item && (int) $item['excluded'] === 1 ) {
			return false;
		}
		return true;
	}

	/**
	 * Markdown URL for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function markdown_url_for_post( $post_id ) {
		$permalink = get_permalink( $post_id );
		if ( ! $permalink ) {
			return '';
		}
		return self::markdown_url_from_html_url( $permalink );
	}

	/**
	 * Convert an HTML URL to the Markdown endpoint.
	 *
	 * @param string $url HTML URL.
	 * @return string
	 */
	public static function markdown_url_from_html_url( $url ) {
		$home = trailingslashit( home_url( '/' ) );
		if ( untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) ) ) {
			return home_url( '/index.md' );
		}

		$path      = wp_parse_url( $url, PHP_URL_PATH );
		$home_path = wp_parse_url( $home, PHP_URL_PATH );
		$path      = is_string( $path ) ? $path : '/';
		$home_path = is_string( $home_path ) ? $home_path : '/';

		if ( $home_path && '/' !== $home_path && 0 === strpos( $path, untrailingslashit( $home_path ) ) ) {
			$path = substr( $path, strlen( untrailingslashit( $home_path ) ) );
		}

		$path = '/' . ltrim( (string) $path, '/' );
		$path = untrailingslashit( $path );
		if ( '' === $path ) {
			return home_url( '/index.md' );
		}

		return home_url( $path . '/index.md' );
	}

	/**
	 * Relative request path without subdirectory prefix.
	 *
	 * @return string
	 */
	public static function current_request_path() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = wp_parse_url( $uri, PHP_URL_PATH );
		$path = is_string( $path ) ? $path : '';
		$path = rawurldecode( $path );
		$path = '/' . ltrim( $path, '/' );

		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home_path = is_string( $home_path ) ? untrailingslashit( $home_path ) : '';
		if ( '' !== $home_path && '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
			$path = substr( $path, strlen( $home_path ) );
			$path = '/' . ltrim( (string) $path, '/' );
		}

		return $path;
	}

	/**
	 * Resolve a Markdown path to a content object.
	 *
	 * @param string $path Request path.
	 * @return array|null
	 */
	public static function resolve_markdown_path( $path ) {
		$path = '/' . ltrim( (string) $path, '/' );
		if ( '/index.md' === $path || '/index.md/' === $path ) {
			return array(
				'object_type' => 'home',
				'object_id'   => 0,
			);
		}

		if ( ! preg_match( '#^/(.+)/index\.md/?$#', $path, $matches ) ) {
			return null;
		}

		$slug_path = trim( $matches[1], '/' );
		if ( '' === $slug_path || false !== strpos( $slug_path, '..' ) ) {
			return null;
		}

		$post_id = self::post_id_from_path( $slug_path );
		if ( ! $post_id ) {
			return null;
		}

		return array(
			'object_type' => 'post',
			'object_id'   => $post_id,
		);
	}

	/**
	 * Find a public post ID from a path.
	 *
	 * @param string $slug_path Path without leading slash.
	 * @return int
	 */
	public static function post_id_from_path( $slug_path ) {
		$slug_path = trim( $slug_path, '/' );
		$types     = self::supported_post_types();

		foreach ( $types as $type ) {
			$post = get_page_by_path( $slug_path, OBJECT, $type );
			if ( $post instanceof \WP_Post ) {
				return (int) $post->ID;
			}
		}

		$maybe = url_to_postid( home_url( '/' . $slug_path . '/' ) );
		return $maybe ? (int) $maybe : 0;
	}
}
