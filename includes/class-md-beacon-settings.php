<?php
/**
 * Settings storage and validation.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin settings.
 */
class Settings {
	const OPTION = 'md_beacon_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'                  => 1,
			'auto_sync'                => 1,
			'post_types'               => array( 'page', 'post' ),
			'batch_size'               => 5,
			'schedule'                 => 'md_beacon_five_minutes',
			'include_headings'         => 1,
			'include_tables'           => 1,
			'include_faqs'             => 1,
			'include_public_metadata'  => 1,
			'include_captions'         => 1,
			'include_internal_links'   => 1,
			'exclude_images'           => 0,
			'exclude_videos'           => 1,
			'exclude_navigation'       => 1,
			'remove_duplicates'        => 1,
			'enable_llms'              => 1,
			'enable_alternate_links'   => 1,
			'enable_negotiation'       => 0,
			'exclude_default_content'  => 1,
			'auto_retry'               => 1,
			'max_retries'              => 5,
			'retry_intervals'          => array( 60, 300, 900, 1800, 3600 ),
			'stuck_timeout'            => 300,
			'auto_recover'             => 1,
			'excluded_post_types'      => array(),
			'excluded_pages'           => array(),
			'included_pages'           => array(),
			'excluded_selectors'       => '.cookie-banner, .cookie-notice, #cookie-law-info-bar, .cli-modal, .popup, .modal, .elementor-location-popup',
			'cache_expiration'         => 0,
			'log_retention_days'       => 30,
			'delete_data_on_uninstall' => 0,
			'llms_conflict_mode'       => 'replace',
			'paused'                   => 0,
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return self::sanitize( array_merge( self::defaults(), $stored ) );
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get_value( $key ) {
		$settings = self::get();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Save sanitized settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function update( $input ) {
		$clean = self::sanitize( array_merge( self::get(), is_array( $input ) ? $input : array() ) );
		update_option( self::OPTION, $clean, false );
		return $clean;
	}

	/**
	 * Sanitize and validate settings.
	 *
	 * @param array $input Raw settings.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$out      = $defaults;

		$bools = array(
			'enabled',
			'auto_sync',
			'include_headings',
			'include_tables',
			'include_faqs',
			'include_public_metadata',
			'include_captions',
			'include_internal_links',
			'exclude_images',
			'exclude_videos',
			'exclude_navigation',
			'remove_duplicates',
			'enable_llms',
			'enable_alternate_links',
			'enable_negotiation',
			'exclude_default_content',
			'auto_retry',
			'auto_recover',
			'delete_data_on_uninstall',
			'paused',
		);

		foreach ( $bools as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$out['batch_size']          = self::clamp_int( isset( $input['batch_size'] ) ? $input['batch_size'] : 5, 1, 25 );
		$out['max_retries']         = self::clamp_int( isset( $input['max_retries'] ) ? $input['max_retries'] : 5, 0, 10 );
		$out['stuck_timeout']       = self::clamp_int( isset( $input['stuck_timeout'] ) ? $input['stuck_timeout'] : 300, 60, 3600 );
		$out['cache_expiration']    = self::clamp_int( isset( $input['cache_expiration'] ) ? $input['cache_expiration'] : 0, 0, 2592000 );
		$out['log_retention_days']  = self::clamp_int( isset( $input['log_retention_days'] ) ? $input['log_retention_days'] : 30, 1, 365 );

		$allowed_schedules = array( 'md_beacon_one_minute', 'md_beacon_five_minutes', 'md_beacon_fifteen_minutes', 'hourly' );
		$schedule          = isset( $input['schedule'] ) ? sanitize_key( $input['schedule'] ) : $defaults['schedule'];
		$schedule          = Migration::map_schedule( $schedule );
		$out['schedule']   = in_array( $schedule, $allowed_schedules, true ) ? $schedule : $defaults['schedule'];

		$conflict                  = isset( $input['llms_conflict_mode'] ) ? sanitize_key( $input['llms_conflict_mode'] ) : 'replace';
		$out['llms_conflict_mode'] = in_array( $conflict, array( 'detect', 'replace', 'keep' ), true ) ? $conflict : 'replace';

		$out['post_types']          = self::sanitize_key_list( isset( $input['post_types'] ) ? $input['post_types'] : $defaults['post_types'] );
		$out['excluded_post_types'] = self::sanitize_key_list( isset( $input['excluded_post_types'] ) ? $input['excluded_post_types'] : array() );
		$out['excluded_pages']      = self::sanitize_id_list( isset( $input['excluded_pages'] ) ? $input['excluded_pages'] : array() );
		$out['included_pages']      = self::sanitize_id_list( isset( $input['included_pages'] ) ? $input['included_pages'] : array() );
		$out['excluded_selectors']  = isset( $input['excluded_selectors'] ) ? sanitize_textarea_field( (string) $input['excluded_selectors'] ) : $defaults['excluded_selectors'];
		$out['retry_intervals']     = self::sanitize_intervals( isset( $input['retry_intervals'] ) ? $input['retry_intervals'] : $defaults['retry_intervals'] );

		if ( empty( $out['post_types'] ) ) {
			$out['post_types'] = $defaults['post_types'];
		}

		return $out;
	}

	/**
	 * Clamp integer.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Minimum.
	 * @param int   $max   Maximum.
	 * @return int
	 */
	private static function clamp_int( $value, $min, $max ) {
		$value = absint( $value );
		if ( $value < $min ) {
			return $min;
		}
		if ( $value > $max ) {
			return $max;
		}
		return $value;
	}

	/**
	 * Sanitize a list of keys.
	 *
	 * @param mixed $value Raw value.
	 * @return array
	 */
	private static function sanitize_key_list( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $item ) {
			$key = sanitize_key( (string) $item );
			if ( '' !== $key ) {
				$out[] = $key;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Sanitize a list of IDs.
	 *
	 * @param mixed $value Raw value.
	 * @return array
	 */
	private static function sanitize_id_list( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $item ) {
			$id = absint( $item );
			if ( $id > 0 ) {
				$out[] = $id;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Sanitize retry intervals.
	 *
	 * @param mixed $value Raw value.
	 * @return array
	 */
	private static function sanitize_intervals( $value ) {
		$defaults = array( 60, 300, 900, 1800, 3600 );
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value );
		}
		if ( ! is_array( $value ) || empty( $value ) ) {
			return $defaults;
		}
		$out = array();
		foreach ( $value as $seconds ) {
			$out[] = self::clamp_int( $seconds, 30, 86400 );
		}
		return $out;
	}
}
