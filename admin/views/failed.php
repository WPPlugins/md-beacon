<?php
/**
 * Failed files view.
 *
 * @package MDBeacon
 *
 * @var array $result Query result.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$md_beacon_title = __( 'Failed Files', 'md-beacon' );
$md_beacon_lead  = __( 'Review why a Markdown file could not be generated, then retry one item or the whole failed queue.', 'md-beacon' );
include MD_BEACON_PATH . 'admin/views/header.php';
?>
	<div class="md-beacon-panel">
		<div class="md-beacon-actions">
			<button type="button" class="button button-primary" data-md-beacon-action="retry_failed"><?php echo esc_html__( 'Retry All Failed', 'md-beacon' ); ?></button>
			<button type="button" class="button" data-md-beacon-action="retry_selected"><?php echo esc_html__( 'Retry Selected', 'md-beacon' ); ?></button>
			<button type="button" class="button" data-md-beacon-action="reset_failed"><?php echo esc_html__( 'Reset failed jobs', 'md-beacon' ); ?></button>
		</div>
		<p id="md-beacon-action-status" class="md-beacon-status" role="status"></p>
		<table class="widefat striped md-beacon-table">
			<thead>
				<tr>
					<td class="check-column"><input type="checkbox" id="md-beacon-select-all" /></td>
					<th><?php echo esc_html__( 'Title', 'md-beacon' ); ?></th>
					<th><?php echo esc_html__( 'Type', 'md-beacon' ); ?></th>
					<th><?php echo esc_html__( 'Failure time', 'md-beacon' ); ?></th>
					<th><?php echo esc_html__( 'Attempts', 'md-beacon' ); ?></th>
					<th><?php echo esc_html__( 'Reason', 'md-beacon' ); ?></th>
					<th><?php echo esc_html__( 'Next retry', 'md-beacon' ); ?></th>
					<th><?php echo esc_html__( 'Status', 'md-beacon' ); ?></th>
					<th><?php echo esc_html__( 'Actions', 'md-beacon' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $result['items'] ) ) : ?>
					<tr><td colspan="9"><?php echo esc_html__( 'No failed Markdown files.', 'md-beacon' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $result['items'] as $md_beacon_item ) : ?>
						<tr>
							<th class="check-column"><input type="checkbox" class="md-beacon-row" value="<?php echo esc_attr( (string) $md_beacon_item['id'] ); ?>" /></th>
							<td><?php echo esc_html( $md_beacon_item['title'] ); ?></td>
							<td><?php echo esc_html( $md_beacon_item['post_type'] ); ?></td>
							<td><?php echo esc_html( $md_beacon_item['last_attempt_at'] ? $md_beacon_item['last_attempt_at'] : '' ); ?></td>
							<td><?php echo esc_html( (string) $md_beacon_item['retry_count'] ); ?></td>
							<td><?php echo esc_html( $md_beacon_item['failure_reason'] ? $md_beacon_item['failure_reason'] : '' ); ?></td>
							<td><?php echo esc_html( $md_beacon_item['next_retry_at'] ? $md_beacon_item['next_retry_at'] : __( 'Manual retry required', 'md-beacon' ) ); ?></td>
							<td><span class="md-beacon-status-pill md-beacon-status-<?php echo esc_attr( $md_beacon_item['status'] ); ?>"><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) $md_beacon_item['status'] ) ) ); ?></span></td>
							<td>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=md_beacon_item_action&md_beacon_action=retry&item_id=' . (int) $md_beacon_item['id'] ), 'md_beacon_item_' . (int) $md_beacon_item['id'] ) ); ?>"><?php echo esc_html__( 'Retry', 'md-beacon' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<div class="tablenav">
			<?php
			$md_beacon_pages = max( 1, (int) ceil( $result['total'] / $result['per_page'] ) );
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
