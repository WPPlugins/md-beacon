<?php
/**
 * Markdown-aware input sanitization.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cleans submitted Markdown without flattening valid Markdown syntax.
 */
class Sanitizer {
	/**
	 * Maximum stored Markdown size in bytes.
	 */
	const MAX_BYTES = 2000000;

	/**
	 * Sanitize a Markdown document.
	 *
	 * @param mixed $markdown Raw Markdown.
	 * @return string|\WP_Error
	 */
	public static function sanitize_markdown( $markdown ) {
		if ( ! is_string( $markdown ) ) {
			return new \WP_Error( 'invalid_markdown', __( 'The Markdown submission was not valid text.', 'md-beacon' ) );
		}

		$markdown = wp_check_invalid_utf8( $markdown, true );
		$markdown = str_replace( "\0", '', $markdown );
		$markdown = str_replace( array( "\r\n", "\r" ), "\n", $markdown );
		$markdown = preg_replace( '/[\x01-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $markdown );
		if ( ! is_string( $markdown ) ) {
			return new \WP_Error( 'invalid_markdown', __( 'The Markdown submission could not be read.', 'md-beacon' ) );
		}

		if ( strlen( $markdown ) > self::MAX_BYTES ) {
			return new \WP_Error( 'markdown_too_large', __( 'The Markdown file is too large to save.', 'md-beacon' ) );
		}

		$parts = preg_split( '/(```[\s\S]*?```|`[^`\n]*`)/', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			$parts = array( $markdown );
		}

		$clean = '';
		foreach ( $parts as $index => $part ) {
			$clean .= ( 1 === $index % 2 ) ? $part : self::sanitize_prose( $part );
		}

		return $clean;
	}

	/**
	 * Sanitize Markdown outside code spans.
	 *
	 * @param string $text Markdown prose.
	 * @return string
	 */
	private static function sanitize_prose( $text ) {
		$text = preg_replace( '#<(script|style|iframe|object|embed|form|link|meta|base)\b[^>]*>.*?</\1>#is', '', $text );
		$text = is_string( $text ) ? $text : '';
		$text = preg_replace( '#</?(script|style|iframe|object|embed|form|link|meta|base)\b[^>]*>#is', '', $text );
		$text = is_string( $text ) ? $text : '';
		$text = preg_replace( '/<!--.*?-->/s', '', $text );
		$text = is_string( $text ) ? $text : '';

		$text = preg_replace_callback(
			'/(!?\[[^\]]*\]\()((?:[^()\s]|\([^)]*\))+)(\))/',
			array( __CLASS__, 'sanitize_inline_destination' ),
			$text
		);
		$text = is_string( $text ) ? $text : '';

		$text = preg_replace_callback(
			'/^(\s{0,3}\[[^\]]+\]:\s*)(\S+)/m',
			array( __CLASS__, 'sanitize_reference_destination' ),
			$text
		);
		$text = is_string( $text ) ? $text : '';

		$autolinks  = array();
		$text       = preg_replace_callback(
			'/<((?:[a-z][a-z0-9+.-]*:)?[^>\s]+)>/i',
			static function ( $matches ) use ( &$autolinks ) {
				$token               = 'MDBEACONAUTOLINK' . count( $autolinks ) . 'TOKEN';
				$autolinks[ $token ] = Sanitizer::sanitize_autolink( $matches );
				return $token;
			},
			$text
		);
		$text = is_string( $text ) ? $text : '';

		$text = preg_replace( '/<\/?[a-zA-Z][^>]*>/', '', $text );
		$text = is_string( $text ) ? $text : '';
		if ( $autolinks ) {
			$text = str_replace( array_keys( $autolinks ), array_values( $autolinks ), $text );
		}
		return $text;
	}

	/**
	 * Sanitize an inline link or image destination.
	 *
	 * @param array $matches Regex matches.
	 * @return string
	 */
	private static function sanitize_inline_destination( $matches ) {
		$url = self::sanitize_destination( $matches[2] );
		if ( '' === $url ) {
			return $matches[1] . '#' . $matches[3];
		}
		return $matches[1] . $url . $matches[3];
	}

	/**
	 * Sanitize a reference-style destination.
	 *
	 * @param array $matches Regex matches.
	 * @return string
	 */
	private static function sanitize_reference_destination( $matches ) {
		$url = self::sanitize_destination( $matches[2] );
		if ( '' === $url ) {
			return $matches[1] . '#';
		}
		return $matches[1] . $url;
	}

	/**
	 * Sanitize a Markdown autolink.
	 *
	 * @param array $matches Regex matches.
	 * @return string
	 */
	public static function sanitize_autolink( $matches ) {
		$url = self::sanitize_destination( $matches[1] );
		if ( '' === $url ) {
			return '';
		}
		return '<' . $url . '>';
	}

	/**
	 * Allow only safe Markdown link destinations.
	 *
	 * @param string $url Raw destination.
	 * @return string
	 */
	private static function sanitize_destination( $url ) {
		$url = trim( html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ), " \n\r\t\v\x00" );
		$url = preg_replace( '/[\x00-\x1F\x7F\s]+/', '', $url );
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}

		if ( '#' === $url[0] || '/' === $url[0] || '.' === $url[0] ) {
			return $url;
		}

		if ( ! preg_match( '/^[a-z][a-z0-9+.-]*:/i', $url ) ) {
			return $url;
		}

		$safe = wp_kses_bad_protocol( $url, array( 'http', 'https', 'mailto', 'tel' ) );
		if ( ! is_string( $safe ) || '' === $safe ) {
			return '';
		}
		if ( ! preg_match( '/^(https?|mailto|tel):/i', $safe ) ) {
			return '';
		}
		return $safe;
	}
}
