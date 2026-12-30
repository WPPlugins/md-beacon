<?php
/**
 * Dashboard view.
 *
 * @package MDBeacon
 *
 * @var array $stats Stats.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$md_beacon_title  = __( 'Dashboard', 'md-beacon' );
$md_beacon_lead   = __( 'Visitors keep the normal HTML pages. AI tools get a clean Markdown copy on separate addresses.', 'md-beacon' );
$md_beacon_paused = (int) MDBeacon\Settings::get_value( 'paused' );
include MD_BEACON_PATH . 'admin/views/header.php';

$md_beacon_endpoints = array(
	array( __( 'Homepage', 'md-beacon' ), home_url( '/index.md' ), 'dashicons-admin-home' ),
	array( __( 'Any public page', 'md-beacon' ), home_url( '/your-page/index.md' ), 'dashicons-admin-page' ),
	array( __( 'Discovery index', 'md-beacon' ), home_url( '/llms.txt' ), 'dashicons-index-card' ),
);
$md_beacon_cards     = array(
	'eligible'        => array( __( 'Eligible content', 'md-beacon' ), 'dashicons-admin-site-alt3', 'neutral' ),
	'generated'       => array( __( 'Generated files', 'md-beacon' ), 'dashicons-yes-alt', 'success' ),
	'remaining'       => array( __( 'Remaining', 'md-beacon' ), 'dashicons-hourglass', 'info' ),
	'queued'          => array( __( 'Queued', 'md-beacon' ), 'dashicons-clock', 'info' ),
	'processing'      => array( __( 'Processing', 'md-beacon' ), 'dashicons-update', 'info' ),
	'failed'          => array( __( 'Failed', 'md-beacon' ), 'dashicons-dismiss', 'error' ),
	'outdated'        => array( __( 'Outdated', 'md-beacon' ), 'dashicons-backup', 'warning' ),
	'excluded'        => array( __( 'Excluded', 'md-beacon' ), 'dashicons-hidden', 'neutral' ),
	'retry_scheduled' => array( __( 'Scheduled retries', 'md-beacon' ), 'dashicons-controls-repeat', 'warning' ),
);
?>
	<div class="md-beacon-overview">
		<section class="md-beacon-panel md-beacon-progress-panel" aria-live="polite">
			<div class="md-beacon-panel-head">
				<h2><?php echo esc_html__( 'Generation progress', 'md-beacon' ); ?></h2>
				<strong class="md-beacon-progress-value" data-stat="completion"><?php echo esc_html( sprintf( /* translators: %s: completion percentage. */ __( '%s%% complete', 'md-beacon' ), (string) $stats['completion'] ) ); ?></strong>
			</div>
			<div class="md-beacon-progress" role="progressbar" aria-label="<?php echo esc_attr__( 'Generation progress', 'md-beacon' ); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $stats['completion'] ); ?>">
				<div class="md-beacon-progress-bar" style="width: <?php echo esc_attr( (string) $stats['completion'] ); ?>%;"></div>
			</div>
			<p class="md-beacon-note"><span data-stat="generation_status"><?php echo esc_html( isset( $stats['generation_status'] ) ? $stats['generation_status'] : '' ); ?></span> · <span data-stat="current_item"><?php echo esc_html( ! empty( $stats['current_item'] ) ? $stats['current_item'] : __( 'No file is being processed.', 'md-beacon' ) ); ?></span> · <span data-stat="llms_status"><?php echo esc_html( isset( $stats['llms_status'] ) ? $stats['llms_status'] : '' ); ?></span></p>
			<p class="md-beacon-note"><?php echo esc_html__( 'Pending', 'md-beacon' ); ?>: <strong data-stat="pending"><?php echo esc_html( (string) ( isset( $stats['pending'] ) ? (int) $stats['pending'] : 0 ) ); ?></strong> · <?php echo esc_html__( 'Updated', 'md-beacon' ); ?>: <strong data-stat="updated"><?php echo esc_html( (string) ( isset( $stats['updated'] ) ? (int) $stats['updated'] : 0 ) ); ?></strong> · <?php echo esc_html__( 'Skipped', 'md-beacon' ); ?>: <strong data-stat="skipped"><?php echo esc_html( (string) ( isset( $stats['skipped'] ) ? (int) $stats['skipped'] : 0 ) ); ?></strong></p>
			<div class="md-beacon-schedule" id="md-beacon-schedule">
				<div>
					<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
					<p><?php echo esc_html__( 'Last sync', 'md-beacon' ); ?><strong data-stat="last_sync_human"><?php echo esc_html( ! empty( $stats['last_sync_human'] ) ? $stats['last_sync_human'] : __( 'Not yet', 'md-beacon' ) ); ?></strong></p>
				</div>
				<div>
					<span class="dashicons dashicons-clock" aria-hidden="true"></span>
					<p><?php echo esc_html__( 'Next run', 'md-beacon' ); ?><strong data-stat="next_sync_human"><?php echo esc_html( ! empty( $stats['next_sync_human'] ) ? $stats['next_sync_human'] : __( 'Not scheduled', 'md-beacon' ) ); ?></strong></p>
				</div>
				<div>
					<span class="dashicons dashicons-database" aria-hidden="true"></span>
					<p><?php echo esc_html__( 'Markdown size', 'md-beacon' ); ?><strong data-stat="total_size"><?php echo esc_html( size_format( (int) $stats['total_size'] ) ? size_format( (int) $stats['total_size'] ) : '0 B' ); ?></strong></p>
				</div>
			</div>
		</section>

		<section class="md-beacon-panel md-beacon-quick">
			<div class="md-beacon-panel-head">
				<h2><?php echo esc_html__( 'Quick actions', 'md-beacon' ); ?></h2>
			</div>
			<div class="md-beacon-actions md-beacon-actions-stack">
				<button type="button" class="button button-primary" data-md-beacon-action="generate_missing"><span class="dashicons dashicons-controls-play" aria-hidden="true"></span><?php echo esc_html__( 'Generate missing files', 'md-beacon' ); ?></button>
				<button type="button" class="button" data-md-beacon-action="retry_failed"><span class="dashicons dashicons-image-rotate" aria-hidden="true"></span><?php echo esc_html__( 'Retry failed files', 'md-beacon' ); ?></button>
				<button type="button" class="button" data-md-beacon-action="regenerate_outdated"><span class="dashicons dashicons-update" aria-hidden="true"></span><?php echo esc_html__( 'Refresh outdated files', 'md-beacon' ); ?></button>
				<button type="button" class="button" data-md-beacon-action="pause" <?php echo $md_beacon_paused ? 'hidden' : ''; ?>><span class="dashicons dashicons-controls-pause" aria-hidden="true"></span><?php echo esc_html__( 'Pause background work', 'md-beacon' ); ?></button>
				<button type="button" class="button" data-md-beacon-action="resume" <?php echo $md_beacon_paused ? '' : 'hidden'; ?>><span class="dashicons dashicons-controls-play" aria-hidden="true"></span><?php echo esc_html__( 'Resume background work', 'md-beacon' ); ?></button>
				<button type="button" class="button" data-md-beacon-action="rebuild_llms"><span class="dashicons dashicons-media-text" aria-hidden="true"></span><?php echo esc_html__( 'Rebuild llms.txt', 'md-beacon' ); ?></button>
				<button type="button" class="button md-beacon-button-danger" data-md-beacon-action="regenerate_all" data-confirm="1"><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php echo esc_html__( 'Rebuild all files', 'md-beacon' ); ?></button>
			</div>
			<p id="md-beacon-action-status" class="md-beacon-status" role="status"></p>
			<p class="md-beacon-note"><?php echo esc_html__( 'Rebuild all replaces your custom edits. Use the editor to keep your own wording.', 'md-beacon' ); ?></p>
		</section>
	</div>

	<div class="md-beacon-cards" id="md-beacon-stats">
		<?php foreach ( $md_beacon_cards as $md_beacon_key => $md_beacon_card ) : ?>
			<div class="md-beacon-card is-<?php echo esc_attr( $md_beacon_card[2] ); ?>">
				<span class="md-beacon-card-icon dashicons <?php echo esc_attr( $md_beacon_card[1] ); ?>" aria-hidden="true"></span>
				<div>
					<span class="md-beacon-card-label"><?php echo esc_html( $md_beacon_card[0] ); ?></span>
					<strong class="md-beacon-card-value" data-stat="<?php echo esc_attr( $md_beacon_key ); ?>"><?php echo esc_html( number_format_i18n( (int) $stats[ $md_beacon_key ] ) ); ?></strong>
				</div>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="md-beacon-overview">
		<section class="md-beacon-panel">
			<div class="md-beacon-panel-head">
				<h2><?php echo esc_html__( 'Public Markdown addresses', 'md-beacon' ); ?></h2>
			</div>
			<ul class="md-beacon-endpoint-list">
				<?php foreach ( $md_beacon_endpoints as $md_beacon_endpoint ) : ?>
					<li>
						<span class="dashicons <?php echo esc_attr( $md_beacon_endpoint[2] ); ?>" aria-hidden="true"></span>
						<div>
							<span class="md-beacon-endpoint-label"><?php echo esc_html( $md_beacon_endpoint[0] ); ?></span>
							<code><?php echo esc_html( $md_beacon_endpoint[1] ); ?></code>
						</div>
						<button type="button" class="button button-small md-beacon-copy" data-url="<?php echo esc_attr( $md_beacon_endpoint[1] ); ?>"><?php echo esc_html__( 'Copy', 'md-beacon' ); ?></button>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="md-beacon-note"><?php echo esc_html__( 'People always see HTML. Markdown is served only on these addresses.', 'md-beacon' ); ?></p>
		</section>

		<section class="md-beacon-panel">
			<div class="md-beacon-panel-head">
				<h2><?php echo esc_html__( 'Content by type', 'md-beacon' ); ?></h2>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=md-beacon-files' ) ); ?>"><?php echo esc_html__( 'View all files', 'md-beacon' ); ?></a>
			</div>
			<?php if ( empty( $stats['by_type'] ) ) : ?>
				<div class="md-beacon-empty"><span class="dashicons dashicons-media-text" aria-hidden="true"></span><p><?php echo esc_html__( 'No content records yet. Click Generate missing files to start.', 'md-beacon' ); ?></p></div>
			<?php else : ?>
				<?php
				$md_beacon_type_max = max( 1, max( array_map( 'intval', wp_list_pluck( $stats['by_type'], 'total' ) ) ) );
				?>
				<ul class="md-beacon-type-list">
					<?php foreach ( $stats['by_type'] as $md_beacon_row ) : ?>
						<?php $md_beacon_type_obj = get_post_type_object( $md_beacon_row['post_type'] ); ?>
						<li>
							<span><?php echo esc_html( $md_beacon_type_obj ? $md_beacon_type_obj->labels->name : ucfirst( (string) $md_beacon_row['post_type'] ) ); ?></span>
							<span class="md-beacon-type-bar"><span style="width: <?php echo esc_attr( (string) round( ( (int) $md_beacon_row['total'] / $md_beacon_type_max ) * 100 ) ); ?>%;"></span></span>
							<strong><?php echo esc_html( number_format_i18n( (int) $md_beacon_row['total'] ) ); ?></strong>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	</div>
<?php
include MD_BEACON_PATH . 'admin/views/footer.php';
