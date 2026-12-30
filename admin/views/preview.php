<?php
/**
 * Markdown editor and preview view.
 *
 * @package MDBeacon
 *
 * @var array  $item     Item.
 * @var string $markdown Markdown.
 * @var bool   $public   Whether the source is publicly eligible.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$md_beacon_title = __( 'Edit Markdown', 'md-beacon' );
$md_beacon_lead  = __( 'Change the Markdown that AI readers receive. The public HTML page stays exactly as visitors already see it.', 'md-beacon' );
include MD_BEACON_PATH . 'admin/views/header.php';
?>
	<div class="md-beacon-panel">
		<div class="md-beacon-meta-list">
			<span><strong><?php echo esc_html__( 'Title:', 'md-beacon' ); ?></strong> <?php echo esc_html( $item['title'] ); ?></span>
			<span><strong><?php echo esc_html__( 'Original URL:', 'md-beacon' ); ?></strong> <a href="<?php echo esc_url( $item['source_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $item['source_url'] ); ?></a></span>
			<span><strong><?php echo esc_html__( 'Markdown URL:', 'md-beacon' ); ?></strong> <a href="<?php echo esc_url( $item['markdown_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $item['markdown_url'] ); ?></a></span>
			<span><strong><?php echo esc_html__( 'Words:', 'md-beacon' ); ?></strong> <?php echo esc_html( (string) $item['word_count'] ); ?></span>
			<span><strong><?php echo esc_html__( 'Size:', 'md-beacon' ); ?></strong> <?php echo esc_html( size_format( (int) $item['file_size'] ) ); ?></span>
			<?php if ( ! empty( $item['manual_edit'] ) ) : ?>
				<span class="md-beacon-status-pill md-beacon-status-custom"><?php echo esc_html__( 'Custom edit is protected from automatic regeneration', 'md-beacon' ); ?></span>
			<?php endif; ?>
		</div>

		<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Markdown saved. Automatic updates will keep this custom version until you regenerate the file.', 'md-beacon' ); ?></p></div>
		<?php endif; ?>
		<?php
		$md_beacon_issues = MDBeacon\Normalizer::issues( $markdown );
		if ( ! empty( $md_beacon_issues ) ) :
			?>
			<div class="notice notice-warning"><p><?php echo esc_html( implode( ' ', $md_beacon_issues ) ); ?></p></div>
		<?php endif; ?>

		<?php if ( empty( $public ) ) : ?>
			<div class="notice notice-warning"><p><?php echo esc_html__( 'This content is not publicly eligible, so its Markdown cannot be edited or published.', 'md-beacon' ); ?></p></div>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="md-beacon-editor">
				<input type="hidden" name="action" value="md_beacon_save_markdown" />
				<input type="hidden" name="item_id" value="<?php echo esc_attr( (string) $item['id'] ); ?>" />
				<?php wp_nonce_field( 'md_beacon_save_markdown_' . (int) $item['id'] ); ?>
				<div class="md-beacon-preview-grid">
					<div>
						<h2><?php echo esc_html__( 'Markdown editor', 'md-beacon' ); ?></h2>
						<textarea id="md-beacon-raw-markdown" name="md_beacon_markdown" rows="24"><?php echo esc_textarea( $markdown ); ?></textarea>
					</div>
					<div>
						<h2><?php echo esc_html__( 'Formatted preview', 'md-beacon' ); ?></h2>
						<div id="md-beacon-live-preview" class="md-beacon-preview-html"><?php echo MDBeacon\Admin::preview_html( $markdown ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- preview_html escapes and applies wp_kses. ?></div>
					</div>
				</div>
				<p class="md-beacon-actions">
					<button type="submit" class="button button-primary"><?php echo esc_html__( 'Save Markdown', 'md-beacon' ); ?></button>
					<button type="button" class="button md-beacon-copy-markdown"><?php echo esc_html__( 'Copy Markdown', 'md-beacon' ); ?></button>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=md_beacon_download&item_id=' . (int) $item['id'] ), 'md_beacon_download_' . (int) $item['id'] ) ); ?>"><?php echo esc_html__( 'Download', 'md-beacon' ); ?></a>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=md_beacon_item_action&md_beacon_action=regenerate&item_id=' . (int) $item['id'] ), 'md_beacon_item_' . (int) $item['id'] ) ); ?>"><?php echo esc_html__( 'Restore generated Markdown', 'md-beacon' ); ?></a>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=md-beacon-files' ) ); ?>"><?php echo esc_html__( 'Back to files', 'md-beacon' ); ?></a>
				</p>
			</form>
		<?php endif; ?>
	</div>
<?php
include MD_BEACON_PATH . 'admin/views/footer.php';
