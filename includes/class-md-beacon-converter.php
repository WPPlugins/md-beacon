<?php
/**
 * HTML to Markdown converter.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts cleaned HTML into Markdown.
 */
class Converter {
	/**
	 * Convert HTML fragment to Markdown.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function convert( $html ) {
		$html = (string) $html;
		if ( '' === trim( $html ) ) {
			return '';
		}

		$previous = libxml_use_internal_errors( true );
		$dom      = new \DOMDocument();
		$wrapped  = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="md-beacon-root">' . $html . '</div></body></html>';
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $wrapped );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$root = $dom->getElementById( 'md-beacon-root' );
		if ( ! $root ) {
			return '';
		}

		self::promote_faq_questions( $root );
		self::cleanup( $root );
		$markdown = self::render_children( $root );
		$markdown = self::normalize( $markdown );
		return $markdown;
	}

	/**
	 * Remove excluded nodes.
	 *
	 * @param \DOMNode $root Root.
	 * @return void
	 */
	private static function cleanup( $root ) {
		$remove_tags = array( 'script', 'style', 'noscript', 'svg', 'iframe', 'form', 'button', 'input', 'select', 'textarea', 'canvas', 'video', 'audio', 'source', 'map', 'object', 'embed' );
		if ( Settings::get_value( 'exclude_images' ) ) {
			$remove_tags[] = 'img';
		}
		if ( Settings::get_value( 'exclude_navigation' ) ) {
			$remove_tags[] = 'nav';
			$remove_tags[] = 'header';
			$remove_tags[] = 'footer';
		}
		if ( ! Settings::get_value( 'exclude_videos' ) ) {
			$remove_tags = array_diff( $remove_tags, array( 'video', 'audio', 'iframe' ) );
		}

		$xpath = new \DOMXPath( $root->ownerDocument );
		foreach ( $remove_tags as $tag ) {
			$nodes = $xpath->query( './/' . $tag, $root );
			self::remove_nodes( $nodes );
		}

		$hidden = $xpath->query( './/*[@hidden or @aria-hidden="true" or contains(concat(" ", normalize-space(@class), " "), " screen-reader-text ") or contains(@style, "display:none") or contains(@style, "display: none")]', $root );
		self::remove_nodes( $hidden );

		$chrome = $xpath->query( './/*[contains(@class, "elementor-hidden-desktop") or contains(@class, "elementor-location-header") or contains(@class, "elementor-location-footer") or contains(@class, "mobile-menu") or contains(@class, "mobile-nav") or contains(@class, "cookie") or contains(@class, "newsletter") or contains(@class, "widget_shopping_cart") or contains(@id, "wpadminbar")]', $root );
		self::remove_nodes( $chrome );

		$selectors = array_filter( array_map( 'trim', explode( ',', (string) Settings::get_value( 'excluded_selectors' ) ) ) );
		foreach ( $selectors as $selector ) {
			$query = self::css_to_xpath( $selector );
			if ( $query ) {
				self::remove_nodes( $xpath->query( $query, $root ) );
			}
		}

		if ( Settings::get_value( 'exclude_images' ) ) {
			$figures = $xpath->query( './/figure', $root );
			if ( $figures ) {
				foreach ( $figures as $figure ) {
					$caption = '';
					foreach ( $figure->childNodes as $child ) {
						if ( $child instanceof \DOMElement && 'figcaption' === strtolower( $child->tagName ) ) {
							$caption = trim( $child->textContent );
						}
					}
					if ( Settings::get_value( 'include_captions' ) && '' !== $caption ) {
						$replacement = $root->ownerDocument->createElement( 'p', $caption );
						$figure->parentNode->replaceChild( $replacement, $figure );
					} else {
						$figure->parentNode->removeChild( $figure );
					}
				}
			}
		}
	}

	/**
	 * Keep FAQ and accordion questions before buttons and controls are removed.
	 *
	 * @param \DOMNode $root Root.
	 * @return void
	 */
	private static function promote_faq_questions( $root ) {
		if ( ! Settings::get_value( 'include_faqs' ) || ! $root->ownerDocument ) {
			return;
		}

		$xpath = new \DOMXPath( $root->ownerDocument );
		$nodes = $xpath->query( './/*[contains(@class,"accordion-title") or contains(@class,"elementor-tab-title") or contains(@class,"faq-question") or contains(@class,"schema-faq-question") or (@aria-expanded and (self::button or self::a or self::div or self::h2 or self::h3 or self::h4))]', $root );
		if ( ! $nodes ) {
			return;
		}

		$found = array();
		foreach ( $nodes as $node ) {
			$found[] = $node;
		}
		foreach ( $found as $node ) {
			if ( ! $node->parentNode ) {
				continue;
			}
			$text = trim( preg_replace( '/\s+/u', ' ', $node->textContent ) );
			if ( '' === $text ) {
				continue;
			}
			if ( preg_match( '/^h[1-6]$/', strtolower( $node->tagName ) ) ) {
				continue;
			}
			$parent = $node->parentNode;
			if ( $parent instanceof \DOMElement && preg_match( '/^h[1-6]$/', strtolower( $parent->tagName ) ) ) {
				$parent->replaceChild( $root->ownerDocument->createTextNode( $text ), $node );
				continue;
			}
			$heading = $root->ownerDocument->createElement( 'h3' );
			$heading->appendChild( $root->ownerDocument->createTextNode( $text ) );
			$node->parentNode->replaceChild( $heading, $node );
		}
	}

	/**
	 * Remove a node list safely.
	 *
	 * @param \DOMNodeList|false $nodes Nodes.
	 * @return void
	 */
	private static function remove_nodes( $nodes ) {
		if ( ! $nodes ) {
			return;
		}
		$remove = array();
		foreach ( $nodes as $node ) {
			$remove[] = $node;
		}
		foreach ( $remove as $node ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}
	}

	/**
	 * Very small CSS selector subset to XPath.
	 *
	 * @param string $selector Selector.
	 * @return string
	 */
	private static function css_to_xpath( $selector ) {
		$selector = trim( $selector );
		if ( preg_match( '/^\.([A-Za-z0-9_-]+)$/', $selector, $m ) ) {
			return './/*[contains(concat(" ", normalize-space(@class), " "), " ' . $m[1] . ' ")]';
		}
		if ( preg_match( '/^#([A-Za-z0-9_-]+)$/', $selector, $m ) ) {
			return './/*[@id="' . $m[1] . '"]';
		}
		if ( preg_match( '/^[A-Za-z][A-Za-z0-9_-]*$/', $selector ) ) {
			return './/' . strtolower( $selector );
		}
		return '';
	}

	/**
	 * Render child nodes.
	 *
	 * @param \DOMNode $node Node.
	 * @return string
	 */
	private static function render_children( $node ) {
		$out = '';
		foreach ( $node->childNodes as $child ) {
			$piece = self::render_node( $child );
			if ( '' !== $out && '' !== $piece && self::needs_separator( $out, $piece ) ) {
				$out .= ' ';
			}
			$out .= $piece;
		}
		return $out;
	}

	/**
	 * Render a node.
	 *
	 * @param \DOMNode $node Node.
	 * @return string
	 */
	private static function render_node( $node ) {
		if ( XML_TEXT_NODE === $node->nodeType ) {
			$text = preg_replace( '/\s+/u', ' ', $node->textContent );
			return $text;
		}
		if ( XML_ELEMENT_NODE !== $node->nodeType ) {
			return '';
		}

		$tag   = strtolower( $node->tagName );
		$class = $node instanceof \DOMElement ? $node->getAttribute( 'class' ) : '';
		if ( Settings::get_value( 'include_faqs' ) && false !== strpos( $class, 'schema-faq-question' ) ) {
			$text = trim( self::inline( self::render_children( $node ) ) );
			return '' === $text ? '' : "\n\n### " . $text . "\n\n";
		}
		if ( Settings::get_value( 'include_faqs' ) && false !== strpos( $class, 'schema-faq-answer' ) ) {
			$text = trim( self::render_children( $node ) );
			return '' === $text ? '' : "\n\n" . $text . "\n\n";
		}
		$inner = self::render_children( $node );

		if ( Settings::get_value( 'include_headings' ) && preg_match( '/^h([1-6])$/', $tag, $m ) ) {
			$text = trim( self::inline( $inner ) );
			return '' === $text ? '' : "\n\n" . str_repeat( '#', (int) $m[1] ) . ' ' . $text . "\n\n";
		}

		switch ( $tag ) {
			case 'p':
			case 'div':
			case 'section':
			case 'article':
			case 'main':
			case 'header':
			case 'footer':
			case 'aside':
				$text = trim( $inner );
				return '' === $text ? '' : "\n\n" . $text . "\n\n";
			case 'br':
				return "  \n";
			case 'hr':
				return "\n\n---\n\n";
			case 'strong':
			case 'b':
				$text = trim( self::inline( $inner ) );
				if ( '' === $text ) {
					return '';
				}
				if ( false !== strpos( $inner, "\n" ) ) {
					return $inner;
				}
				return '**' . $text . '**';
			case 'em':
			case 'i':
				$text = trim( self::inline( $inner ) );
				return '' === $text ? '' : '*' . $text . '*';
			case 'code':
				return '`' . trim( $node->textContent ) . '`';
			case 'pre':
				return "\n\n```\n" . trim( $node->textContent ) . "\n```\n\n";
			case 'blockquote':
				$lines  = explode( "\n", trim( self::normalize( $inner ) ) );
				$quoted = array();
				foreach ( $lines as $line ) {
					$quoted[] = '> ' . $line;
				}
				return "\n\n" . implode( "\n", $quoted ) . "\n\n";
			case 'a':
				return self::render_link( $node, $inner );
			case 'ul':
				return "\n\n" . self::render_list( $node, false ) . "\n\n";
			case 'ol':
				return "\n\n" . self::render_list( $node, true ) . "\n\n";
			case 'img':
				return self::render_image( $node );
			case 'table':
				return Settings::get_value( 'include_tables' ) ? "\n\n" . self::render_table( $node ) . "\n\n" : '';
			case 'details':
				return Settings::get_value( 'include_faqs' ) ? "\n\n" . trim( $inner ) . "\n\n" : '';
			case 'summary':
				$text = trim( self::inline( $inner ) );
				return '' === $text ? '' : "\n\n### " . $text . "\n\n";
			case 'li':
				return trim( $inner );
			default:
				return $inner;
		}
	}

	/**
	 * Render a link.
	 *
	 * @param \DOMElement $node  Node.
	 * @param string      $inner Inner text.
	 * @return string
	 */
	private static function render_link( $node, $inner ) {
		$text = trim( self::inline( $inner ) );
		$text = trim( preg_replace( '/#{1,6}\s+/', '', $text ) );
		$text = trim( preg_replace( '/\*\*/', '', $text ) );
		if ( preg_match( '/^(\d{1,2})([A-Za-z].*)$/u', $text, $numbered ) ) {
			$text = $numbered[1] . ' ' . $numbered[2];
		}
		if ( preg_match( '/^(\d{1,2} )?(.+?) \2$/u', $text, $repeat ) ) {
			$text = trim( $repeat[1] . $repeat[2] );
		}
		$href = $node->getAttribute( 'href' );
		$href = esc_url_raw( $href );
		if ( preg_match( '/^(read more|learn more|view more)$/i', $text ) ) {
			$label = trim( $node->getAttribute( 'aria-label' ) );
			if ( '' === $label ) {
				$label = trim( $node->getAttribute( 'title' ) );
			}
			if ( '' !== $label ) {
				$text = $label;
			}
		}
		if ( '' === $text ) {
			return '';
		}
		if ( '' === $href || ! Settings::get_value( 'include_internal_links' ) && self::is_internal( $href ) ) {
			return $text;
		}
		if ( ! preg_match( '#^(https?:)?//#i', $href ) && 0 !== strpos( $href, '/' ) && 0 !== strpos( $href, '#' ) && 0 !== strpos( $href, 'mailto:' ) ) {
			return $text;
		}
		if ( 0 === strpos( $href, '/' ) ) {
			$href = home_url( $href );
		}
		return '[' . $text . '](' . $href . ')';
	}

	/**
	 * Whether a URL is internal.
	 *
	 * @param string $href URL.
	 * @return bool
	 */
	private static function is_internal( $href ) {
		if ( 0 === strpos( $href, '/' ) || 0 === strpos( $href, '#' ) ) {
			return true;
		}
		$host = wp_parse_url( $href, PHP_URL_HOST );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		return $host && $home && strtolower( $host ) === strtolower( $home );
	}

	/**
	 * Render a list.
	 *
	 * @param \DOMElement $node    List node.
	 * @param bool        $ordered Ordered.
	 * @return string
	 */
	private static function render_list( $node, $ordered ) {
		$lines = array();
		$i     = 1;
		foreach ( $node->childNodes as $child ) {
			if ( ! $child instanceof \DOMElement || 'li' !== strtolower( $child->tagName ) ) {
				continue;
			}
			$text = trim( self::normalize( self::render_children( $child ) ) );
			$text = preg_replace( "/\n+/", "\n  ", $text );
			if ( '' === $text ) {
				continue;
			}
			$lines[] = ( $ordered ? $i . '. ' : '- ' ) . $text;
			++$i;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Render an image when images are included.
	 *
	 * @param \DOMElement $node Image node.
	 * @return string
	 */
	private static function render_image( $node ) {
		if ( Settings::get_value( 'exclude_images' ) ) {
			return '';
		}
		$src = esc_url_raw( $node->getAttribute( 'src' ) );
		$alt = trim( preg_replace( '/\s+/u', ' ', $node->getAttribute( 'alt' ) ) );
		if ( '' === $src ) {
			return '';
		}
		if ( 0 === strpos( $src, '/' ) ) {
			$src = home_url( $src );
		}
		return '![' . $alt . '](' . $src . ')';
	}

	/**
	 * Render a table.
	 *
	 * @param \DOMElement $table Table.
	 * @return string
	 */
	private static function render_table( $table ) {
		$rows = array();
		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$cols = array();
			foreach ( $tr->childNodes as $cell ) {
				if ( $cell instanceof \DOMElement && in_array( strtolower( $cell->tagName ), array( 'td', 'th' ), true ) ) {
					$cols[] = trim( preg_replace( '/\s+/u', ' ', $cell->textContent ) );
				}
			}
			if ( ! empty( $cols ) ) {
				$rows[] = $cols;
			}
		}
		if ( empty( $rows ) ) {
			return '';
		}
		$width = count( $rows[0] );
		$out   = '| ' . implode( ' | ', $rows[0] ) . " |\n";
		$out  .= '| ' . implode( ' | ', array_fill( 0, $width, '---' ) ) . " |\n";
		$count = count( $rows );
		for ( $i = 1; $i < $count; $i++ ) {
			$row = $rows[ $i ];
			while ( count( $row ) < $width ) {
				$row[] = '';
			}
			$out .= '| ' . implode( ' | ', array_slice( $row, 0, $width ) ) . " |\n";
		}
		return trim( $out );
	}

	/**
	 * Build FAQ HTML from JSON-LD that is not already present in visible content.
	 *
	 * @param string $html    Full rendered HTML.
	 * @param string $visible Visible extracted HTML.
	 * @return string
	 */
	public static function structured_faq_html( $html, $visible ) {
		if ( ! Settings::get_value( 'include_faqs' ) || '' === trim( (string) $html ) ) {
			return '';
		}

		$previous = libxml_use_internal_errors( true );
		$dom      = new \DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$xpath   = new \DOMXPath( $dom );
		$scripts = $xpath->query( '//script[@type="application/ld+json"]' );
		if ( ! $scripts ) {
			return '';
		}

		$seen_text = strtolower( wp_strip_all_tags( (string) $visible ) );
		$added     = array();
		$out       = '';
		foreach ( $scripts as $script ) {
			$decoded = json_decode( (string) $script->textContent, true );
			if ( ! is_array( $decoded ) ) {
				continue;
			}
			foreach ( self::faq_pairs( $decoded ) as $pair ) {
				$question = trim( wp_strip_all_tags( $pair['question'] ) );
				$answer   = trim( wp_strip_all_tags( $pair['answer'] ) );
				if ( '' === $question || '' === $answer ) {
					continue;
				}
				$key = strtolower( $question );
				if ( isset( $added[ $key ] ) || false !== strpos( $seen_text, $key ) ) {
					continue;
				}
				$out          .= '<h3>' . esc_html( $question ) . '</h3><p>' . esc_html( $answer ) . '</p>';
				$added[ $key ] = true;
			}
		}

		return $out;
	}

	/**
	 * Collect FAQ question and answer pairs from decoded JSON-LD.
	 *
	 * @param array $data Decoded JSON-LD.
	 * @return array
	 */
	private static function faq_pairs( $data ) {
		$pairs = array();
		if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
			foreach ( $data['@graph'] as $node ) {
				if ( is_array( $node ) ) {
					$pairs = array_merge( $pairs, self::faq_pairs( $node ) );
				}
			}
		}

		$type = isset( $data['@type'] ) ? $data['@type'] : '';
		$types = is_array( $type ) ? $type : array( $type );
		if ( ! in_array( 'FAQPage', $types, true ) || empty( $data['mainEntity'] ) || ! is_array( $data['mainEntity'] ) ) {
			return $pairs;
		}

		foreach ( $data['mainEntity'] as $entity ) {
			if ( ! is_array( $entity ) ) {
				continue;
			}
			$question = isset( $entity['name'] ) ? (string) $entity['name'] : '';
			$answer   = '';
			if ( isset( $entity['acceptedAnswer']['text'] ) ) {
				$answer = (string) $entity['acceptedAnswer']['text'];
			}
			if ( '' !== $question && '' !== $answer ) {
				$pairs[] = array(
					'question' => $question,
					'answer'   => $answer,
				);
			}
		}

		return $pairs;
	}

	/**
	 * Whether two rendered pieces would otherwise run together.
	 *
	 * @param string $out   Text already rendered.
	 * @param string $piece Next rendered piece.
	 * @return bool
	 */
	private static function needs_separator( $out, $piece ) {
		if ( preg_match( '/\s$/u', $out ) || preg_match( '/^\s/u', $piece ) ) {
			return false;
		}
		$next = ltrim( $piece );
		if ( '' === $next ) {
			return false;
		}
		return (bool) preg_match( '/[A-Za-z0-9)\]*]$/', $out ) && (bool) preg_match( '/^[A-Za-z0-9\[(*]/', $next );
	}

	/**
	 * Flatten inline whitespace.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function inline( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Normalize Markdown whitespace and duplicate headings.
	 *
	 * @param string $markdown Markdown.
	 * @return string
	 */
	public static function normalize( $markdown ) {
		$markdown = str_replace( array( "\r\n", "\r" ), "\n", (string) $markdown );
		$markdown = preg_replace( "/[ \t]+\n/", "\n", $markdown );
		$markdown = preg_replace( "/\n{3,}/", "\n\n", $markdown );
		$markdown = trim( $markdown );

		if ( Settings::get_value( 'remove_duplicates' ) ) {
			$lines = explode( "\n", $markdown );
			$clean = array();
			$prev  = null;
			foreach ( $lines as $line ) {
				if ( $line === $prev && preg_match( '/^#{1,6} /', $line ) ) {
					continue;
				}
				$clean[] = $line;
				$prev    = $line;
			}
			$markdown = implode( "\n", $clean );
		}

		return trim( $markdown ) . "\n";
	}
}
