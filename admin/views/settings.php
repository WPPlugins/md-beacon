<?php
/**
 * Settings view.
 *
 * @package MDBeacon
 *
 * @var array $settings Settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$md_beacon_post_types = get_post_types( array( 'public' => true ), 'objects' );
unset( $md_beacon_post_types['attachment'] );
$md_beacon_label_count = array_count_values(
	array_map(
		static function ( $md_beacon_obj ) {
			return $md_beacon_obj->labels->name;
		},
		$md_beacon_post_types
	)
);
$md_beacon_title = __( 'Settings', 'md-beacon' );
$md_beacon_lead  = __( 'Only the options you need. Everything else runs with safe defaults.', 'md-beacon' );
include MD_BEACON_PATH . 'admin/views/header.php';
?>
	<div class="md-beacon-panel">
		<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Settings saved.', 'md-beacon' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="md_beacon_save_settings" />
			<?php wp_nonce_field( 'md_beacon_save_settings' ); ?>

			<div class="md-beacon-settings-grid">
				<div class="md-beacon-setting">
					<h3><?php echo esc_html__( 'Generation', 'md-beacon' ); ?></h3>
					<p class="md-beacon-setting-help"><?php echo esc_html__( 'Turn Markdown files on and keep them up to date.', 'md-beacon' ); ?></p>
					<label class="md-beacon-check"><input type="checkbox" name="md-beacon[enabled]" value="1" <?php checked( $settings['enabled'], 1 ); ?> /> <span><?php echo esc_html__( 'Create Markdown files', 'md-beacon' ); ?></span></label>
					<label class="md-beacon-check"><input type="checkbox" name="md-beacon[auto_sync]" value="1" <?php checked( $settings['auto_sync'], 1 ); ?> /> <span><?php echo esc_html__( 'Update files when a page changes', 'md-beacon' ); ?></span></label>
				</div>
				<div class="md-beacon-setting">
					<h3><?php echo esc_html__( 'Content types', 'md-beacon' ); ?></h3>
					<p class="md-beacon-setting-help"><?php echo esc_html__( 'Choose which content gets a Markdown file.', 'md-beacon' ); ?></p>
					<?php foreach ( $md_beacon_post_types as $md_beacon_type ) : ?>
						<?php
						$md_beacon_type_label = $md_beacon_type->labels->name;
						if ( $md_beacon_label_count[ $md_beacon_type_label ] > 1 ) {
							$md_beacon_type_label .= ' (' . $md_beacon_type->name . ')';
						}
						?>
						<label class="md-beacon-check"><input type="checkbox" name="md-beacon[post_types][]" value="<?php echo esc_attr( $md_beacon_type->name ); ?>" <?php checked( in_array( $md_beacon_type->name, $settings['post_types'], true ) ); ?> /> <span><?php echo esc_html( $md_beacon_type_label ); ?></span></label>
					<?php endforeach; ?>
				</div>
				<div class="md-beacon-setting">
					<h3><?php echo esc_html__( 'AI discovery files', 'md-beacon' ); ?></h3>
					<p class="md-beacon-setting-help"><?php echo esc_html__( 'llms.txt lists every generated Markdown file for pages and posts.', 'md-beacon' ); ?></p>
					<label class="md-beacon-check"><input type="checkbox" name="md-beacon[enable_llms]" value="1" <?php checked( $settings['enable_llms'], 1 ); ?> /> <span><?php echo esc_html__( 'Serve /llms.txt', 'md-beacon' ); ?></span></label>
					<label class="md-beacon-check"><input type="checkbox" name="md-beacon[enable_alternate_links]" value="1" <?php checked( $settings['enable_alternate_links'], 1 ); ?> /> <span><?php echo esc_html__( 'Add a Markdown link to each page', 'md-beacon' ); ?></span></label>
				</div>
				<div class="md-beacon-setting">
					<h3><?php echo esc_html__( 'Existing llms.txt file', 'md-beacon' ); ?></h3>
					<p class="md-beacon-setting-help"><?php echo esc_html__( 'MD Beacon serves llms.txt by default. If the site already has an llms.txt file, that file is moved aside and the plugin serves its own llms.txt. Choose keep to restore the previous file.', 'md-beacon' ); ?></p>
					<select name="md-beacon[llms_conflict_mode]">
						<option value="replace" <?php selected( $settings['llms_conflict_mode'], 'replace' ); ?>><?php echo esc_html__( 'Let MD Beacon serve llms.txt', 'md-beacon' ); ?></option>
						<option value="detect" <?php selected( $settings['llms_conflict_mode'], 'detect' ); ?>><?php echo esc_html__( 'Detect an existing file and do not overwrite it', 'md-beacon' ); ?></option>
						<option value="keep" <?php selected( $settings['llms_conflict_mode'], 'keep' ); ?>><?php echo esc_html__( 'Always keep the existing file', 'md-beacon' ); ?></option>
					</select>
				</div>
				<div class="md-beacon-setting">
					<h3><?php echo esc_html__( 'Exclusions', 'md-beacon' ); ?></h3>
					<p class="md-beacon-setting-help"><?php echo esc_html__( 'Skip pages or remove parts of a page.', 'md-beacon' ); ?></p>
					<label class="md-beacon-check"><input type="checkbox" name="md-beacon[exclude_default_content]" value="1" <?php checked( $settings['exclude_default_content'], 1 ); ?> /> <span><?php echo esc_html__( 'Skip unmodified Sample Page and Hello world content', 'md-beacon' ); ?></span></label>
					<label class="md-beacon-field" for="md-beacon-excluded-pages"><?php echo esc_html__( 'Page IDs to skip, separated by commas', 'md-beacon' ); ?></label>
					<input id="md-beacon-excluded-pages" type="text" class="regular-text" name="md-beacon[excluded_pages]" value="<?php echo esc_attr( implode( ',', $settings['excluded_pages'] ) ); ?>" placeholder="12, 48" />
					<label class="md-beacon-field" for="md-beacon-included-pages"><?php echo esc_html__( 'Page IDs to keep even if they are default demo content', 'md-beacon' ); ?></label>
					<input id="md-beacon-included-pages" type="text" class="regular-text" name="md-beacon[included_pages]" value="<?php echo esc_attr( implode( ',', $settings['included_pages'] ) ); ?>" placeholder="2, 1" />
					<label class="md-beacon-field" for="md-beacon-excluded-selectors"><?php echo esc_html__( 'CSS selectors to remove', 'md-beacon' ); ?></label>
					<textarea id="md-beacon-excluded-selectors" class="large-text" rows="3" name="md-beacon[excluded_selectors]"><?php echo esc_textarea( $settings['excluded_selectors'] ); ?></textarea>
				</div>
				<div class="md-beacon-setting">
					<h3><?php echo esc_html__( 'Uninstall', 'md-beacon' ); ?></h3>
					<p class="md-beacon-setting-help"><?php echo esc_html__( 'Choose what happens when you delete the plugin.', 'md-beacon' ); ?></p>
					<label class="md-beacon-check"><input type="checkbox" name="md-beacon[delete_data_on_uninstall]" value="1" <?php checked( $settings['delete_data_on_uninstall'], 1 ); ?> /> <span><?php echo esc_html__( 'Delete all plugin data and files', 'md-beacon' ); ?></span></label>
				</div>
			</div>
			<?php submit_button( __( 'Save settings', 'md-beacon' ) ); ?>
		</form>
	</div>
<?php
include MD_BEACON_PATH . 'admin/views/footer.php';
