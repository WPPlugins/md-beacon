<?php
/**
 * Automatic synchronization hooks.
 *
 * @package MDBeacon
 */

namespace MDBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps Markdown records aligned with source content.
 */
class Sync {
	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status_change' ), 20, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete_post' ) );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_delete_post' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'on_untrash' ) );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta_change' ), 20, 4 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta_change' ), 20, 4 );
		add_action( 'permalink_structure_changed', array( __CLASS__, 'on_permalink_change' ) );
	}

	/**
	 * Handle post save.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @return void
	 */
	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! Settings::get_value( 'auto_sync' ) || ! Settings::get_value( 'enabled' ) ) {
			return;
		}
		self::refresh_post( $post );
	}

	/**
	 * Handle status transitions.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 * @return void
	 */
	public static function on_status_change( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status ) {
			return;
		}
		self::refresh_post( $post );
	}

	/**
	 * Handle delete or trash.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_delete_post( $post_id ) {
		$item = Discovery::get_item_by_object( 'post', (int) $post_id );
		if ( ! $item ) {
			return;
		}
		if ( ! empty( $item['file_name'] ) ) {
			Storage::delete( $item['file_name'] );
		}
		Discovery::update_item(
			(int) $item['id'],
			array(
				'status'    => 'not_generated',
				'file_name' => '',
				'file_size' => 0,
			)
		);
		Logger::log( 'cache_invalidated', __( 'Markdown was invalidated because the content was deleted or trashed.', 'md-beacon' ), (int) $item['id'], 'warning' );
		Llms::invalidate_cache();
	}

	/**
	 * Handle restore from trash.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_untrash( $post_id ) {
		$post = get_post( $post_id );
		if ( $post ) {
			self::refresh_post( $post );
		}
	}

	/**
	 * Handle relevant meta changes.
	 *
	 * @param int    $meta_id  Meta ID.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 * @param mixed  $meta_value Meta value.
	 * @return void
	 */
	public static function on_meta_change( $meta_id, $post_id, $meta_key, $meta_value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$watched = array( 'rank_math_title', 'rank_math_description', '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_elementor_data', '_price', '_stock_status', '_sku' );
		if ( ! in_array( $meta_key, $watched, true ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( $post ) {
			self::refresh_post( $post );
		}
	}

	/**
	 * Permalink structure changed.
	 *
	 * @return void
	 */
	public static function on_permalink_change() {
		Discovery::seed_records();
		Queue::enqueue_missing( 'all' );
		flush_rewrite_rules();
	}

	/**
	 * Refresh one post record.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public static function refresh_post( $post ) {
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$item = Discovery::get_item_by_object( 'post', (int) $post->ID );
		if ( ! Visibility::is_post_eligible( $post ) ) {
			if ( $item ) {
				if ( ! empty( $item['file_name'] ) ) {
					Storage::delete( $item['file_name'] );
				}
				Discovery::update_item(
					(int) $item['id'],
					array(
						'status'    => 'excluded',
						'file_name' => '',
						'file_size' => 0,
					)
				);
				Logger::log( 'cache_invalidated', __( 'Markdown was invalidated because the content is no longer public.', 'md-beacon' ), (int) $item['id'], 'warning' );
			}
			Llms::invalidate_cache();
			return;
		}

		$item_id = Discovery::upsert_post( $post );
		$item    = Discovery::get_item( $item_id );
		if ( $item && ! empty( $item['manual_edit'] ) ) {
			Discovery::update_item(
				$item_id,
				array(
					'title'              => get_the_title( $post ),
					'source_url'         => get_permalink( $post ),
					'markdown_url'       => Visibility::markdown_url_for_post( $post->ID ),
					'source_modified_at' => get_post_modified_time( 'Y-m-d H:i:s', true, $post ),
					'status'             => 'generated',
				)
			);
			Logger::log( 'manual_edit_kept', __( 'Custom Markdown was kept after the source content changed.', 'md-beacon' ), $item_id, 'info' );
		} else {
			Discovery::update_item( $item_id, array( 'status' => 'outdated' ) );
			Queue::enqueue_item( $item_id );
		}
		Discovery::upsert_home();
		$home = Discovery::get_item_by_object( 'home', 0 );
		if ( $home && empty( $home['manual_edit'] ) ) {
			Discovery::update_item( (int) $home['id'], array( 'status' => 'outdated' ) );
			Queue::enqueue_item( (int) $home['id'] );
		}
		Llms::invalidate_cache();
	}
}
