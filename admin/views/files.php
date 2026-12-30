<?php
/**
 * Markdown files view.
 *
 * @package MDBeacon
 *
 * @var array $result Query result.
 * @var array $args   Query args.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$md_beacon_pages = max( 1, (int) ceil( $result['total'] / $result['per_page'] ) );
$md_beacon_title = __( 'Markdown Files', 'md-beacon' );
$md_beacon_lead  = __( 'Search, edit, regenerate, or exclude the Markdown copy of each public page. Human visitors keep seeing the original HTML URL.', 'md-beacon' );
include MD_BEACON_PATH . 'admin/views/header.php';
?>
	<div class="md-beacon-panel">
		<form method="get" class="md-beacon-filters">
			<input type="hidden" name="page" value="md-beacon-files" />
			<input type="search" name="s" value="<?php echo esc_attr( $args['search'] ); ?>" placeholder="<?php echo esc_attr__( 'Search title or URL', 'md-beacon' ); ?>" />
			<select name="status">
				<option value=""><?php echo esc_html__( 'All statuses', 'md-beacon' ); ?></option>
				<?php foreach ( array( 'not_generated', 'queued', 'processing', 'generated', 'outdated', 'failed', 'retry_scheduled', 'excluded' ) as $md_beacon_status_option ) : ?>
					<option value="<?php echo esc_attr( $md_beacon_status_option ); ?>" <?php selected( $args['status'], $md_beacon_status_option ); ?>><?php echo esc_html( ucwords( str_replace( '_', ' ', $md_beacon_status_option ) ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="post_type">
				<option value=""><?php echo esc_html__( 'All types', 'md-beacon' ); ?></option>
				<?php foreach ( array_merge( array( 'home' ), MDBeacon\Visibility::supported_post_types() ) as $md_beacon_type ) : ?>
					<option value="<?php echo esc_attr( $md_beacon_type ); ?>" <?php selected( $args['post_type'], $md_beacon_type ); ?>><?php echo esc_html( $md_beacon_type ); ?></option>
				<?php endforeach; ?>
			</select>
			<label>
				<?php echo esc_html__( 'Modified from', 'md-beacon' ); ?>
				<input type="date" name="modified_from" value="<?php echo esc_attr( $args['modified_from'] ); ?>" />
			</label>
			<label>
				<?php echo esc_html__( 'Modified to', 'md-beacon' ); ?>
				<input type="date" name="modified_to" value="<?php echo esc_attr( $args['modified_to'] ); ?>" />
			</label>
			<label>
				<?php echo esc_html__( 'Generated from', 'md-beacon' ); ?>
				<input type="date" name="generated_from" value="<?php echo esc_attr( $args['generated_from'] ); ?>" />
			</label>
			<label>
				<?php echo esc_html__( 'Generated to', 'md-beacon' ); ?>
				<input type="date" name="generated_to" value="<?php echo esc_attr( $args['generated_to'] ); ?>" />
			</label>
			<button class="button"><?php echo esc_html__( 'Filter', 'md-beacon' ); ?></button>
		</form>

		<div class="md-beacon-actions">
			<button type="button" class="button" data-md-beacon-action="retry_selected"><?php echo esc_html__( 'Retry selected', 'md-beacon' ); ?></button>
			<button type="button" class="button" data-md-beacon-action="regenerate_selected"><?php echo esc_html__( 'Regenerate selected', 'md-beacon' ); ?></button>
			<button type="button" class="button" data-md-beacon-action="exclude_selected"><?php echo esc_html__( 'Exclude selected', 'md-beacon' ); ?></button>
			<button type="button" class="button" data-md-beacon-action="include_selected"><?php echo esc_html__( 'Include selected', 'md-beacon' ); ?></button>
		</div>
		<p id="md-beacon-action-status" class="md-beacon-status" role="status"></p>

		<table class="widefat striped md-beacon-table">
			<thead>
				<tr>
					<td class="check-column"><input type="checkbox" id="md-beacon-select-all" /></td>
					<th><a href="<?php echo esc_url( add_query_arg( array( 'orderby' => 'title', 'order' => 'ASC' ) ) ); ?>"><?php echo esc_html__( 'Title', 'md-beacon' ); ?></a></th>
					<th><a href="<?php echo esc_url( add_query_arg( array( 'orderby' => 'post_type', 'order' => 'ASC' ) ) ); ?>"><?php echo esc_html__( 'Type', 'md-beacon' ); ?></a></th>
					<th><?php echo esc_html__( 'Markdown URL', 'md-beacon' ); ?></th>
					<th><a href="<?php echo esc_url( add_query_arg( array( 'orderby' => 'status', 'order' => 'ASC' ) ) ); ?>"><?php echo esc_html__( 'Status', 'md-beacon' ); ?></a></th>
					<th><a href="<?php echo esc_url( add_query_arg( array( 'orderby' => 'file_size', 'order' => 'DESC' ) ) ); ?>"><?php echo esc_html__( 'Size', 'md-beacon' ); ?></a></th>
					<th><a href="<?php echo esc_url( add_query_arg( array( 'orderby' => 'word_count', 'order' => 'DESC' ) ) ); ?>"><?php echo esc_html__( 'Words', 'md-beacon' ); ?></a></th>
					<th><a href="<?php echo esc_url( add_query_arg( array( 'orderby' => 'updated_at', 'order' => 'DESC' ) ) ); ?>"><?php echo esc_html__( 'Updated', 'md-beacon' ); ?></a></th>
					<th><?php echo esc_html__( 'Actions', 'md-beacon' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $result['items'] ) ) : ?>
					<tr><td colspan="9"><?php echo esc_html__( 'No Markdown records match these filters.', 'md-beacon' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $result['items'] as $md_beacon_item ) : ?>
						<tr>
							<th class="check-column"><input type="checkbox" class="md-beacon-row" value="<?php echo esc_attr( (string) $md_beacon_item['id'] ); ?>" /></th>
							<td>
								<?php echo esc_html( $md_beacon_item['title'] ); ?>
								<?php if ( ! empty( $md_beacon_item['manual_edit'] ) ) : ?>
									<span class="md-beacon-status-pill md-beacon-status-custom"><?php echo esc_html__( 'Custom edit', 'md-beacon' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $md_beacon_item['post_type'] ); ?></td>
							<td><a href="<?php echo esc_url( $md_beacon_item['markdown_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $md_beacon_item['markdown_url'] ); ?></a></td>
							<td><span class="md-beacon-status-pill md-beacon-status-<?php echo esc_attr( $md_beacon_item['status'] ); ?>"><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) $md_beacon_item['status'] ) ) ); ?></span></td>
							<td><?php echo esc_html( size_format( (int) $md_beacon_item['file_size'] ) ); ?></td>
							<td><?php echo esc_html( (string) $md_beacon_item['word_count'] ); ?></td>
							<td><?php echo esc_html( $md_beacon_item['updated_at'] ); ?></td>
							<td class="md-beacon-row-actions">
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=md-beacon-preview&item_id=' . (int) $md_beacon_item['id'] ) ); ?>"><?php echo esc_html__( 'Edit', 'md-beacon' ); ?></a>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=md_beacon_download&item_id=' . (int) $md_beacon_item['id'] ), 'md_beacon_download_' . (int) $md_beacon_item['id'] ) ); ?>"><?php echo esc_html__( 'Download', 'md-beacon' ); ?></a>
								<button type="button" class="button-link md-beacon-copy" data-url="<?php echo esc_attr( $md_beacon_item['markdown_url'] ); ?>"><?php echo esc_html__( 'Copy URL', 'md-beacon' ); ?></button>
								<a href="<?php echo esc_url( $md_beacon_item['source_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Original', 'md-beacon' ); ?></a>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=md_beacon_item_action&md_beacon_action=regenerate&item_id=' . (int) $md_beacon_item['id'] ), 'md_beacon_item_' . (int) $md_beacon_item['id'] ) ); ?>"><?php echo esc_html__( 'Regenerate', 'md-beacon' ); ?></a>
								<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=md_beacon_item_action&md_beacon_action=retry&item_id=' . (int) $md_beacon_item['id'] ), 'md_beacon_item_' . (int) $md_beacon_item['id'] ) ); ?>"><?php echo esc_html__( 'Retry', 'md-beacon' ); ?></a>
								<?php if ( ! empty( $md_beacon_item['file_name'] ) ) : ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=md_beacon_item_action&md_beacon_action=delete&item_id=' . (int) $md_beacon_item['id'] ), 'md_beacon_item_' . (int) $md_beacon_item['id'] ) ); ?>"><?php echo esc_html__( 'Delete', 'md-beacon' ); ?></a>
								<?php endif; ?>
								<?php if ( (int) $md_beacon_item['excluded'] ) : ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=md_beacon_item_action&md_beacon_action=include&item_id=' . (int) $md_beacon_item['id'] ), 'md_beacon_item_' . (int) $md_beacon_item['id'] ) ); ?>"><?php echo esc_html__( 'Include', 'md-beacon' ); ?></a>
								<?php else : ?>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=md_beacon_item_action&md_beacon_action=exclude&item_id=' . (int) $md_beacon_item['id'] ), 'md_beacon_item_' . (int) $md_beacon_item['id'] ) ); ?>"><?php echo esc_html__( 'Exclude', 'md-beacon' ); ?></a>
								<?php endif; ?>
							</td>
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
