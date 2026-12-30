<?php
/**
 * Diagnostics view.
 *
 * @package MDBeacon
 *
 * @var array $report Report.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$md_beacon_title  = __( 'Health', 'md-beacon' );
$md_beacon_lead   = __( 'Check storage, address rules, the queue, and public Markdown links in one place.', 'md-beacon' );
$md_beacon_checks = isset( $report['checks'] ) && is_array( $report['checks'] ) ? $report['checks'] : array();
$md_beacon_passed = count( array_filter( wp_list_pluck( $md_beacon_checks, 'ok' ) ) );
$md_beacon_total  = count( $md_beacon_checks );
include MD_BEACON_PATH . 'admin/views/header.php';
?>
	<section class="md-beacon-panel md-beacon-health-summary <?php echo $md_beacon_passed === $md_beacon_total ? 'is-good' : 'is-attention'; ?>">
		<span class="dashicons <?php echo $md_beacon_passed === $md_beacon_total ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
		<div>
			<h2><?php echo $md_beacon_passed === $md_beacon_total ? esc_html__( 'Everything looks good', 'md-beacon' ) : esc_html__( 'Some checks need attention', 'md-beacon' ); ?></h2>
			<p><?php echo esc_html( sprintf( /* translators: 1: passed checks, 2: total checks. */ __( '%1$d of %2$d checks passed.', 'md-beacon' ), $md_beacon_passed, $md_beacon_total ) ); ?></p>
		</div>
	</section>

	<section class="md-beacon-panel">
		<div class="md-beacon-panel-head">
			<h2><?php echo esc_html__( 'System checks', 'md-beacon' ); ?></h2>
		</div>
		<ul class="md-beacon-check-list">
			<?php foreach ( $md_beacon_checks as $md_beacon_key => $md_beacon_check ) : ?>
				<?php $md_beacon_ok = ! empty( $md_beacon_check['ok'] ); ?>
				<li class="<?php echo $md_beacon_ok ? 'is-ok' : 'is-bad'; ?>">
					<span class="dashicons <?php echo $md_beacon_ok ? 'dashicons-yes' : 'dashicons-no-alt'; ?>" aria-hidden="true"></span>
					<div>
						<strong><?php echo esc_html( str_replace( array( 'Php', 'Wordpress', 'Llms', 'Rest', 'Url' ), array( 'PHP', 'WordPress', 'LLMs', 'REST', 'URL' ), ucwords( str_replace( array( '_', '-' ), ' ', (string) $md_beacon_key ) ) ) ); ?></strong>
						<p><?php echo esc_html( isset( $md_beacon_check['message'] ) ? $md_beacon_check['message'] : '' ); ?></p>
						<?php if ( ! $md_beacon_ok && ! empty( $md_beacon_check['fix'] ) ) : ?>
							<p class="md-beacon-fix"><?php echo esc_html( $md_beacon_check['fix'] ); ?></p>
						<?php endif; ?>
					</div>
					<span class="md-beacon-status-pill <?php echo $md_beacon_ok ? 'md-beacon-status-generated' : 'md-beacon-status-failed'; ?>"><?php echo $md_beacon_ok ? esc_html__( 'OK', 'md-beacon' ) : esc_html__( 'Needs attention', 'md-beacon' ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>

	<div class="md-beacon-overview">
		<section class="md-beacon-panel">
			<div class="md-beacon-panel-head">
				<h2><?php echo esc_html__( 'Queue', 'md-beacon' ); ?></h2>
			</div>
			<dl class="md-beacon-meta-grid">
				<div><dt><?php echo esc_html__( 'Pending jobs', 'md-beacon' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $report['pending_jobs'] ) ); ?></dd></div>
				<div><dt><?php echo esc_html__( 'Stuck jobs', 'md-beacon' ); ?></dt><dd><?php echo esc_html( number_format_i18n( (int) $report['stuck_jobs'] ) ); ?></dd></div>
				<div><dt><?php echo esc_html__( 'Last background run', 'md-beacon' ); ?></dt><dd><?php echo esc_html( $report['last_process'] ? $report['last_process'] : __( 'Never', 'md-beacon' ) ); ?></dd></div>
				<div><dt><?php echo esc_html__( 'Last sync', 'md-beacon' ); ?></dt><dd><?php echo esc_html( $report['last_sync'] ? $report['last_sync'] : __( 'Never', 'md-beacon' ) ); ?></dd></div>
			</dl>
		</section>
		<section class="md-beacon-panel">
			<div class="md-beacon-panel-head">
				<h2><?php echo esc_html__( 'Endpoints', 'md-beacon' ); ?></h2>
			</div>
			<ul class="md-beacon-endpoint-list">
				<?php foreach ( array( 'home_md', 'llms' ) as $md_beacon_endpoint_key ) : ?>
					<?php if ( ! empty( $report['endpoints'][ $md_beacon_endpoint_key ] ) ) : ?>
					<li>
						<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
						<div><code><?php echo esc_html( $report['endpoints'][ $md_beacon_endpoint_key ] ); ?></code></div>
						<a class="button button-small" href="<?php echo esc_url( $report['endpoints'][ $md_beacon_endpoint_key ] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Open', 'md-beacon' ); ?></a>
					</li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
			<p class="md-beacon-note"><?php echo esc_html__( 'No DNS records or crawler approval are needed.', 'md-beacon' ); ?></p>
		</section>
	</div>
<?php
include MD_BEACON_PATH . 'admin/views/footer.php';
