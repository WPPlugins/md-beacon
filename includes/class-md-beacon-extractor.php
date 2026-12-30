<?php
/**
 * Rendered content extractor.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extracts public content and builds Markdown documents.
 */
class Extractor {
	/**
	 * Build Markdown for an item row.
	 *
	 * @param array $item Item row.
	 * @return array|\WP_Error
	 */
	public static function build( $item ) {
		if ( 'home' === $item['object_type'] ) {
			return self::build_home();
		}

		$post = get_post( (int) $item['object_id'] );
		if ( ! $post || ! Visibility::is_post_eligible( $post ) ) {
			return new \WP_Error( 'not_eligible', __( 'This content is not publicly eligible for Markdown.', 'md-beacon' ), array( 'permanent' => true ) );
		}

		$rendered = self::fetch_rendered_html( get_permalink( $post ) );
		$used     = false;
		$html     = '';

		if ( ! is_wp_error( $rendered ) && '' !== trim( wp_strip_all_tags( $rendered ) ) ) {
			$html = self::extract_main_html( $rendered );
			$used = '' !== trim( wp_strip_all_tags( $html ) );
			if ( $used ) {
				$html .= Converter::structured_faq_html( $rendered, $html );
			}
		}

		if ( ! $used ) {
			$html = self::fallback_html( $post );
		}

		$html = Adapters::enrich_html( $post, $html, $used );
		$body = Converter::convert( $html );
		if ( '' === trim( $body ) ) {
			return new \WP_Error( 'empty_content', __( 'No meaningful public content could be extracted.', 'md-beacon' ) );
		}

		$seo      = Adapters::seo_fields( $post );
		$markdown = self::wrap_document(
			array(
				'title'        => get_the_title( $post ),
				'seo_title'    => $seo['title'],
				'description'  => $seo['description'],
				'url'          => get_permalink( $post ),
				'markdown_url' => Visibility::markdown_url_for_post( $post->ID ),
				'content_type' => get_post_type_object( $post->post_type ) ? get_post_type_object( $post->post_type )->labels->singular_name : $post->post_type,
				'language'     => get_bloginfo( 'language' ),
				'site_name'    => get_bloginfo( 'name' ),
				'author'       => get_the_author_meta( 'display_name', (int) $post->post_author ),
				'published'    => get_post_time( 'Y-m-d', true, $post ),
				'modified'     => get_post_modified_time( 'Y-m-d', true, $post ),
				'body'         => $body,
			)
		);

		return array(
			'markdown'           => $markdown,
			'fingerprint'        => self::fingerprint_for_post( $post ),
			'source_modified_at' => get_post_modified_time( 'Y-m-d H:i:s', true, $post ),
		);
	}

	/**
	 * Homepage Markdown.
	 *
	 * @return array|\WP_Error
	 */
	private static function build_home() {
		if ( ! Visibility::is_home_eligible() ) {
			return new \WP_Error( 'not_eligible', __( 'The homepage is excluded from Markdown generation.', 'md-beacon' ), array( 'permanent' => true ) );
		}

		$front_id = (int) get_option( 'page_on_front' );
		if ( 'page' === get_option( 'show_on_front' ) && $front_id ) {
			$item = Discovery::get_item_by_object( 'post', $front_id );
			if ( $item ) {
				return self::build( $item );
			}
		}

		$rendered = self::fetch_rendered_html( home_url( '/' ) );
		$body     = '';
		if ( ! is_wp_error( $rendered ) ) {
			$main = self::extract_main_html( $rendered );
			$body = Converter::convert( $main . Converter::structured_faq_html( $rendered, $main ) );
		}
		if ( '' === trim( $body ) ) {
			$body = self::fallback_home_list();
		}

		$markdown = self::wrap_document(
			array(
				'title'        => get_bloginfo( 'name' ),
				'seo_title'    => get_bloginfo( 'name' ),
				'description'  => get_bloginfo( 'description' ),
				'url'          => home_url( '/' ),
				'markdown_url' => home_url( '/index.md' ),
				'content_type' => __( 'Homepage', 'md-beacon' ),
				'language'     => get_bloginfo( 'language' ),
				'site_name'    => get_bloginfo( 'name' ),
				'author'       => '',
				'published'    => '',
				'modified'     => gmdate( 'Y-m-d' ),
				'body'         => $body,
			)
		);

		return array(
			'markdown'           => $markdown,
			'fingerprint'        => md5( $markdown ),
			'source_modified_at' => current_time( 'mysql', true ),
		);
	}

	/**
	 * Same-site rendered HTML fetch.
	 *
	 * @param string $url URL.
	 * @return string|\WP_Error
	 */
	public static function fetch_rendered_html( $url ) {
		if ( ! self::is_same_site_url( $url ) ) {
			return new \WP_Error( 'ssrf_blocked', __( 'Refused to fetch a URL that is not on this site.', 'md-beacon' ), array( 'permanent' => true ) );
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 2,
				'reject_unsafe_urls'  => true,
				'limit_response_size' => 2000000,
				'headers'             => array(
					'Accept'            => 'text/html',
					'X-Markdown-Relay-Render' => '1',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new \WP_Error( 'render_http', sprintf( /* translators: %d: HTTP status code. */ __( 'Rendered page request failed with status %d.', 'md-beacon' ), $code ) );
		}

		$final = wp_remote_retrieve_header( $response, 'location' );
		if ( $final && ! self::is_same_site_url( $final ) ) {
			return new \WP_Error( 'ssrf_redirect', __( 'Refused a redirect to another host.', 'md-beacon' ), array( 'permanent' => true ) );
		}

		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Host-lock a URL to this site.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_same_site_url( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! $host || ! $home ) {
			return false;
		}
		return strtolower( $host ) === strtolower( $home );
	}

	/**
	 * Extract the main content region from rendered HTML.
	 *
	 * @param string $html Full HTML.
	 * @return string
	 */
	public static function extract_main_html( $html ) {
		$previous = libxml_use_internal_errors( true );
		$dom      = new \DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$xpath   = new \DOMXPath( $dom );
		$queries = array(
			'//main',
			'//article',
			'//*[@id="content"]',
			'//*[@id="primary"]',
			'//*[contains(concat(" ", normalize-space(@class), " "), " entry-content ")]',
			'//body',
		);

		foreach ( $queries as $query ) {
			$nodes = $xpath->query( $query );
			if ( $nodes && $nodes->length ) {
				return self::inner_html( $nodes->item( 0 ) );
			}
		}

		return '';
	}

	/**
	 * Inner HTML of a node.
	 *
	 * @param \DOMNode $node Node.
	 * @return string
	 */
	private static function inner_html( $node ) {
		$html = '';
		foreach ( $node->childNodes as $child ) {
			$html .= $node->ownerDocument->saveHTML( $child );
		}
		return $html;
	}

	/**
	 * Fallback HTML from post content.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function fallback_html( $post ) {
		$content = self::rendered_content( $post );
		$title   = '<h1>' . esc_html( get_the_title( $post ) ) . '</h1>';
		return $title . $content;
	}

	/**
	 * Render post HTML through WordPress content APIs.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function rendered_content( $post ) {
		$previous_post = null;
		if ( isset( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof \WP_Post ) {
			$previous_post = $GLOBALS['post'];
		}

		setup_postdata( $post );

		$rendered = '';
		if ( class_exists( '\WP_REST_Posts_Controller' ) ) {
			$controller = new \WP_REST_Posts_Controller( $post->post_type );
			$request    = new \WP_REST_Request( 'GET' );
			$request->set_param( 'context', 'view' );
			$response = $controller->prepare_item_for_response( $post, $request );
			if ( $response instanceof \WP_REST_Response ) {
				$data = $response->get_data();
				if ( isset( $data['content']['rendered'] ) && is_string( $data['content']['rendered'] ) ) {
					$rendered = $data['content']['rendered'];
				}
			}
		}

		if ( '' === trim( wp_strip_all_tags( $rendered ) ) ) {
			ob_start();
			the_content();
			$buffered = ob_get_clean();
			if ( is_string( $buffered ) ) {
				$rendered = $buffered;
			}
		}

		if ( $previous_post instanceof \WP_Post ) {
			setup_postdata( $previous_post );
		} else {
			wp_reset_postdata();
		}

		return $rendered;
	}

	/**
	 * Fallback homepage list.
	 *
	 * @return string
	 */
	private static function fallback_home_list() {
		$posts = get_posts(
			array(
				'post_type'      => Visibility::supported_post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'orderby'        => 'modified',
			)
		);
		$out   = '# ' . get_bloginfo( 'name' ) . "\n\n";
		foreach ( $posts as $post ) {
			if ( ! Visibility::is_post_eligible( $post ) ) {
				continue;
			}
			$out .= '- [' . get_the_title( $post ) . '](' . Visibility::markdown_url_for_post( $post->ID ) . ")\n";
		}
		return $out;
	}

	/**
	 * Wrap body with public metadata.
	 *
	 * @param array $data Document data.
	 * @return string
	 */
	private static function wrap_document( $data ) {
		$lines   = array();
		$lines[] = '# ' . $data['title'];
		$lines[] = '';
		if ( ! empty( $data['description'] ) ) {
			$lines[] = '> ' . $data['description'];
			$lines[] = '';
		}
		if ( Settings::get_value( 'include_public_metadata' ) ) {
			$lines[] = '- Canonical URL: ' . $data['url'];
			if ( ! empty( $data['markdown_url'] ) ) {
				$lines[] = '- Markdown URL: ' . $data['markdown_url'];
			}
			if ( ! empty( $data['content_type'] ) ) {
				$lines[] = '- Content Type: ' . $data['content_type'];
			}
			if ( ! empty( $data['site_name'] ) ) {
				$lines[] = '- Website: ' . $data['site_name'];
			}
			if ( ! empty( $data['language'] ) ) {
				$lines[] = '- Language: ' . $data['language'];
			}
			if ( ! empty( $data['author'] ) ) {
				$lines[] = '- Author: ' . $data['author'];
			}
			if ( ! empty( $data['seo_title'] ) && $data['seo_title'] !== $data['title'] ) {
				$lines[] = '- SEO title: ' . $data['seo_title'];
			}
			if ( ! empty( $data['published'] ) ) {
				$lines[] = '- Published: ' . $data['published'];
			}
			if ( ! empty( $data['modified'] ) ) {
				$lines[] = '- Last Updated: ' . $data['modified'];
			}
			$lines[] = '';
			$lines[] = '---';
			$lines[] = '';
		}
		$body = $data['body'];
		if ( 0 === strpos( ltrim( $body ), '# ' . $data['title'] ) ) {
			$body = preg_replace( '/^# .+\n+/', '', ltrim( $body ), 1 );
		}
		$lines[] = trim( $body );
		return Normalizer::finalize( implode( "\n", $lines ), $data['title'] );
	}

	/**
	 * Fingerprint a post source.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function fingerprint_for_post( $post ) {
		$seo = Adapters::seo_fields( $post );
		return md5(
			MD_BEACON_VERSION . '|' . $post->post_modified_gmt . '|' . $post->post_title . '|' . $post->post_content . '|' . $post->post_excerpt . '|' . $seo['title'] . '|' . $seo['description'] . '|' . $post->post_name
		);
	}
}
