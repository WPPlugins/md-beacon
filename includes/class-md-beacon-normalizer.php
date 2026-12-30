<?php
/**
 * Markdown validation and duplicate-content cleanup.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalizes generated Markdown without inventing content.
 */
class Normalizer {
	/**
	 * Finalize a generated Markdown document.
	 *
	 * @param string $markdown Markdown.
	 * @param string $title    Document title used for the single H1.
	 * @return string
	 */
	public static function finalize( $markdown, $title = '' ) {
		$markdown = Converter::normalize( $markdown );
		$markdown = self::strip_unresolved_shortcodes( $markdown );
		$markdown = self::repair_layout( $markdown );
		if ( Settings::get_value( 'remove_duplicates' ) ) {
			$markdown = self::dedupe_blocks( $markdown );
			$markdown = self::dedupe_lines( $markdown );
		}
		$markdown = self::repair_headings( $markdown, $title );
		$markdown = Converter::normalize( $markdown );
		return $markdown;
	}

	/**
	 * Report structure issues without changing the document.
	 *
	 * @param string $markdown Markdown.
	 * @return array
	 */
	public static function issues( $markdown ) {
		$issues = array();
		$h1     = preg_match_all( '/^# /m', (string) $markdown );
		if ( 1 !== (int) $h1 ) {
			$issues[] = sprintf(
				/* translators: %d: number of H1 headings. */
				__( 'This file has %d top-level headings. Generated files use exactly one.', 'md-beacon' ),
				(int) $h1
			);
		}
		if ( preg_match( '/\[[a-zA-Z][a-zA-Z0-9_-]*(?:\s[^\]]*)?\](?!\()/', (string) $markdown ) ) {
			$issues[] = __( 'This file still contains an unresolved shortcode.', 'md-beacon' );
		}
		return $issues;
	}

	/**
	 * Remove WordPress shortcodes that were not rendered.
	 *
	 * @param string $markdown Markdown.
	 * @return string
	 */
	private static function strip_unresolved_shortcodes( $markdown ) {
		return (string) preg_replace( '/\[[a-zA-Z][a-zA-Z0-9_-]*(?:\s[^\]]*)?\](?!\()/', '', (string) $markdown );
	}

	/**
	 * Separate glued labels, close broken emphasis, and list link rows.
	 *
	 * @param string $markdown Markdown.
	 * @return string
	 */
	private static function repair_layout( $markdown ) {
		$markdown = preg_replace( '/(\]\([^)]+\))(?=[A-Za-z0-9])/', '$1 ', (string) $markdown );
		$markdown = preg_replace( '/([A-Za-z])(\(\d)/', '$1 $2', (string) $markdown );
		$lines    = explode( "\n", (string) $markdown );
		$out      = array();

		foreach ( $lines as $line ) {
			$trim = trim( $line );
			if ( preg_match( '/^[A-Z]$/', $trim ) ) {
				continue;
			}
			if ( preg_match( '/^\*\*[^*]+$/', $trim ) ) {
				$trim = $trim . '**';
			}
			$links = preg_match_all( '/\[[^\]]+\]\([^)]+\)/', $trim, $matches );
			$plain = trim( preg_replace( '/\[[^\]]+\]\([^)]+\)/', '', $trim ) );
			if ( $links >= 3 && '' === $plain ) {
				foreach ( $matches[0] as $link ) {
					$out[] = '- ' . $link;
				}
				continue;
			}
			$out[] = $trim === $line ? $line : $trim;
		}

		return implode( "\n", $out );
	}

	/**
	 * Drop repeated long blocks while keeping the first occurrence.
 *
	 * @param string $markdown Markdown.
	 * @return string
	 */
	private static function dedupe_blocks( $markdown ) {
		$blocks = preg_split( "/\n{2,}/", trim( (string) $markdown ) );
		if ( ! is_array( $blocks ) ) {
			return $markdown;
		}

		$seen = array();
		$kept = array();
		$prev = '';
		foreach ( $blocks as $block ) {
			$block = trim( $block );
			if ( '' === $block ) {
				continue;
			}
			$fingerprint = self::fingerprint( $block );
			$long_enough = strlen( $fingerprint ) >= 48;
			if ( $block === $prev ) {
				continue;
			}
			if ( $long_enough && isset( $seen[ $fingerprint ] ) ) {
				continue;
			}
			if ( $long_enough ) {
				$seen[ $fingerprint ] = true;
			}
			$kept[] = $block;
			$prev   = $block;
		}

		return implode( "\n\n", $kept );
	}

	/**
	 * Remove repeated list items, links, and images inside one block.
	 *
	 * @param string $markdown Markdown.
	 * @return string
	 */
	private static function dedupe_lines( $markdown ) {
		$lines = explode( "\n", (string) $markdown );
		$out   = array();
		$seen  = array();
		foreach ( $lines as $line ) {
			$trim = trim( $line );
			if ( '' === $trim ) {
				$out[] = $line;
				$seen  = array();
				continue;
			}
			$is_item = (bool) preg_match( '/^(?:[-*]|\d+\.)\s+/', $trim ) || (bool) preg_match( '/^!?\[[^\]]*\]\([^)]+\)$/', $trim );
			if ( $is_item ) {
				$key = self::fingerprint( $trim );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
			}
			$out[] = $line;
		}
		return implode( "\n", $out );
	}

	/**
	 * Keep one H1 and prevent heading-level jumps.
	 *
	 * @param string $markdown Markdown.
	 * @param string $title    Preferred H1 text.
	 * @return string
	 */
	private static function repair_headings( $markdown, $title ) {
		$lines    = explode( "\n", (string) $markdown );
		$out      = array();
		$seen_h1  = false;
		$prev     = 1;
		$title_fp = self::fingerprint( $title );

		foreach ( $lines as $line ) {
			if ( ! preg_match( '/^(#{1,6})\s+(.*)$/', $line, $match ) ) {
				if ( '' === trim( $line ) || ! preg_match( '/^#{1,6}\s*$/', $line ) ) {
					$out[] = $line;
				}
				continue;
			}

			$level = strlen( $match[1] );
			$text  = trim( $match[2] );
			if ( '' === $text ) {
				continue;
			}

			if ( 1 === $level ) {
				if ( ! $seen_h1 ) {
					$seen_h1 = true;
					$prev    = 1;
					$out[]   = '# ' . ( '' !== trim( (string) $title ) ? trim( (string) $title ) : $text );
					continue;
				}
				if ( '' !== $title_fp && self::fingerprint( $text ) === $title_fp ) {
					continue;
				}
				$level = 2;
			}

			if ( $level > $prev + 1 ) {
				$level = $prev + 1;
			}
			$prev  = $level;
			$out[] = str_repeat( '#', $level ) . ' ' . $text;
		}

		if ( ! $seen_h1 && '' !== trim( (string) $title ) ) {
			array_unshift( $out, '# ' . trim( (string) $title ), '' );
		}

		return implode( "\n", $out );
	}

	/**
	 * Comparable text fingerprint.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function fingerprint( $text ) {
		$text = strtolower( wp_strip_all_tags( (string) $text ) );
		$text = preg_replace( '/[#>*`\[\]()!-]/', ' ', $text );
		$text = preg_replace( '/\s+/', ' ', (string) $text );
		return trim( (string) $text );
	}
}
