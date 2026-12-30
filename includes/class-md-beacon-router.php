<?php
/**
 * Public Markdown routing and content negotiation.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end router.
 */
class Router {
	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrites' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		// Run before other Markdown plugins that claim every *.md URL and exit on priority 0.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve' ), -2 );
		add_action( 'wp_head', array( __CLASS__, 'alternate_link' ), 2 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'disable_canonical_for_markdown' ), 10, 2 );
	}

	/**
	 * Rewrite rules.
	 *
	 * @return void
	 */
	public static function register_rewrites() {
		add_rewrite_rule( '^index\.md$', 'index.php?md_beacon_md=home', 'top' );
		add_rewrite_rule( '^llms\.txt$', 'index.php?md_beacon_llms=index', 'top' );
		add_rewrite_rule( '(.+)/index\.md$', 'index.php?md_beacon_md_path=$matches[1]', 'top' );
	}

	/**
	 * Query vars.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'md_beacon_md';
		$vars[] = 'md_beacon_md_path';
		$vars[] = 'md_beacon_llms';
		return $vars;
	}

	/**
	 * Prevent canonical redirects for Markdown endpoints.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $requested Requested URL.
	 * @return string|false
	 */
	public static function disable_canonical_for_markdown( $redirect, $requested ) {
		$path = Visibility::current_request_path();
		if ( preg_match( '#/(index\.md|llms\.txt)$#', $path ) ) {
			return false;
		}
		return $redirect;
	}

	/**
	 * Serve Markdown or discovery files.
	 *
	 * @return void
	 */
	public static function maybe_serve() {
		if ( ! Settings::get_value( 'enabled' ) ) {
			return;
		}

		$render_header = isset( $_SERVER['HTTP_X_MD_BEACON_RENDER'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_MD_BEACON_RENDER'] ) ) : '';
		if ( '1' === $render_header ) {
			return;
		}

		$llms = get_query_var( 'md_beacon_llms' );
		$path = Visibility::current_request_path();
		if ( ! $llms ) {
			if ( '/llms.txt' === $path ) {
				$llms = 'index';
			}
		}

		if ( 'index' === $llms && Settings::get_value( 'enable_llms' ) ) {
			self::serve_llms( 'index' );
		}

		$resolved     = null;
		$md_requested = false;
		if ( 'home' === get_query_var( 'md_beacon_md' ) || '/index.md' === $path ) {
			$md_requested = true;
			$resolved     = array(
				'object_type' => 'home',
				'object_id'   => 0,
			);
		} elseif ( get_query_var( 'md_beacon_md_path' ) ) {
			$md_requested = true;
			$resolved     = Visibility::resolve_markdown_path( '/' . trim( (string) get_query_var( 'md_beacon_md_path' ), '/' ) . '/index.md' );
		} else {
			$resolved = Visibility::resolve_markdown_path( $path );
			if ( preg_match( '#/index\.md/?$#', $path ) ) {
				$md_requested = true;
			}
		}

		if ( $resolved ) {
			self::serve_markdown( $resolved['object_type'], (int) $resolved['object_id'], false );
		}

		if ( $md_requested ) {
			status_header( 404 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html__( 'Markdown is not available for this URL.', 'md-beacon' );
			exit;
		}

		if ( Settings::get_value( 'enable_negotiation' ) && self::wants_markdown() ) {
			if ( is_front_page() ) {
				self::serve_markdown( 'home', 0, true );
			} elseif ( is_singular( Visibility::supported_post_types() ) ) {
				self::serve_markdown( 'post', (int) get_queried_object_id(), true );
			}
		}
	}

	/**
	 * Whether the client asked for Markdown.
	 *
	 * @return bool
	 */
	private static function wants_markdown() {
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) ) : '';
		return false !== strpos( $accept, 'text/markdown' );
	}

	/**
	 * Serve a Markdown document.
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @param bool   $negotiated  Whether this is same-URL negotiation.
	 * @return void
	 */
	private static function serve_markdown( $object_type, $object_id, $negotiated ) {
		$body = Generator::get_public_markdown( $object_type, $object_id );
		if ( is_wp_error( $body ) ) {
			status_header( 404 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html__( 'Markdown is not available for this URL.', 'md-beacon' );
			exit;
		}

		self::send_markdown_headers( $negotiated );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markdown is served as text/markdown, not HTML.
		exit;
	}

	/**
	 * Serve llms files.
	 *
	 * @param string $which index|full.
	 * @return void
	 */
	private static function serve_llms( $which ) {
		$conflict = Llms::conflict_status();
		if ( ! empty( $conflict['blocked'] ) ) {
			$physical = ABSPATH . 'llms.txt';
			if ( 'index' === $which && is_readable( $physical ) ) {
				$body = file_get_contents( $physical ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Serves the existing site file without modifying it.
				if ( is_string( $body ) ) {
					self::send_markdown_headers( false );
					echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Existing discovery file is served as plain text.
					exit;
				}
			}
			return;
		}

		$body = Llms::build_index();
		if ( is_wp_error( $body ) ) {
			return;
		}
		self::send_markdown_headers( false );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Discovery files are served as text/markdown.
		exit;
	}

	/**
	 * Markdown response headers.
	 *
	 * @param bool $negotiated Negotiated response.
	 * @return void
	 */
	private static function send_markdown_headers( $negotiated ) {
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		header( 'X-Content-Type-Options: nosniff' );
		if ( $negotiated ) {
			header( 'Vary: Accept' );
		}
	}

	/**
	 * Alternate Markdown link on HTML pages.
	 *
	 * @return void
	 */
	public static function alternate_link() {
		if ( ! Settings::get_value( 'enable_alternate_links' ) || ! Settings::get_value( 'enabled' ) ) {
			return;
		}
		$url = '';
		if ( is_front_page() && Visibility::is_home_eligible() ) {
			$url = home_url( '/index.md' );
		} elseif ( is_singular() && Visibility::is_post_eligible( get_queried_object_id() ) ) {
			$url = Visibility::markdown_url_for_post( get_queried_object_id() );
		}
		if ( $url ) {
			echo '<link rel="alternate" type="text/markdown" href="' . esc_url( $url ) . '" />' . "\n";
		}
	}
}
