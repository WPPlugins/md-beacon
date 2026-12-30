<?php
/**
 * Activity logs view.
 *
 * @package MDBeacon
 *
 * @var array $result Query result.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$md_beacon_event = isset( $_GET['event'] ) ? sanitize_key( wp_unslash( $_GET['event'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$md_beacon_level = isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$md_beacon_pages = max( 1, (int) ceil( $result['total'] / $result['per_page'] ) );
$md_beacon_title = __( 'Activity', 'md-beacon' );
$md_beacon_lead  = __( 'See generation, retries, custom Markdown saves, exclusions, and settings changes as they happen.', 'md-beacon' );
include MD_BEACON_PATH . 'admin/views/header.php';
?>
	<div class="md-beacon-panel">
		<form method="get" class="md-beacon-filters">
			<input type="hidden" name="page" value="md-beacon-logs" />
			<select name="event">
				<option value=""><?php echo esc_html__( 'All events', 'md-beacon' ); ?></option>
				<?php
				$md_beacon_events = array(
					'activation',
					'generation_success',
					'generation_failed',
					'retry_scheduled',
					'manual_retry',
					'retry_recovered',
					'job_recovered',
					'cache_invalidated',
					'content_excluded',
					'content_included',
					'file_removed',
					'settings_saved',
					'processing_paused',
					'processing_resumed',
					'failed_reset',
					'manual_edit_saved',
					'manual_edit_kept',
				);
				foreach ( $md_beacon_events as $md_beacon_event_key ) :
					?>
					<option value="<?php echo esc_attr( $md_beacon_event_key ); ?>" <?php selected( $md_beacon_event, $md_beacon_event_key ); ?>><?php echo esc_html( ucwords( str_replace( '_', ' ', $md_beacon_event_key ) ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="level">
				<option value=""><?php echo esc_html__( 'All levels', 'md-beacon' ); ?></option>
				<?php foreach ( array( 'info', 'success', 'warning', 'error' ) as $md_beacon_level_key ) : ?>
					<option value="<?php echo esc_attr( $md_beacon_level_key ); ?>" <?php selected( $md_beacon_level, $md_beacon_level_key ); ?>><?php echo esc_html( ucwords( str_replace( '_', ' ', $md_beacon_level_key ) ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button"><?php echo esc_html__( 'Filter', 'md-beacon' ); ?></button>
		</form>
		<table class="widefat striped md-beacon-table">
			<thead>
				<tr>
					<th><?php echo esc_html__( 'Time', 'md-beacon' ); ?></th>
					<th><?php echo esc_html__( 'Event', 'md-beacon' ); ?></th>
					<th><?php echo esc_html__( 'Level', 'md-beacon' ); ?></th>
					<th><?php echo esc_html__( 'Item', 'md-beacon' ); ?></th>
					<th><?php echo esc_html__( 'Message', 'md-beacon' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $result['items'] ) ) : ?>
					<tr><td colspan="5"><?php echo esc_html__( 'No activity has been recorded yet.', 'md-beacon' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $result['items'] as $md_beacon_row ) : ?>
						<tr>
							<td><?php echo esc_html( $md_beacon_row['created_at'] ); ?></td>
							<td><?php echo esc_html( $md_beacon_row['event'] ); ?></td>
							<td><?php echo esc_html( $md_beacon_row['level'] ); ?></td>
							<td><?php echo esc_html( (string) $md_beacon_row['item_id'] ); ?></td>
							<td><?php echo esc_html( $md_beacon_row['message'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<div class="tablenav">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'current' => (int) $result['page'],
						'total'   => $md_beacon_pages,
					)
				)
			);
			?>
		</div>
	</div>
<?php
include MD_BEACON_PATH . 'admin/views/footer.php';
