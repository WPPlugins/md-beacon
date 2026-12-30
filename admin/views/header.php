<?php
/**
 * Shared admin header.
 *
 * @package MDBeacon
 *
 * @var string $md_beacon_title   Screen title.
 * @var string $md_beacon_lead    Optional lead text.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$md_beacon_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'md-beacon'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( 'md-beacon-preview' === $md_beacon_page ) {
	$md_beacon_page = 'md-beacon-files';
}
$md_beacon_nav    = array(
	'md-beacon'             => array( __( 'Dashboard', 'md-beacon' ), 'dashicons-dashboard' ),
	'md-beacon-files'       => array( __( 'Markdown Files', 'md-beacon' ), 'dashicons-media-text' ),
	'md-beacon-failed'      => array( __( 'Failed Files', 'md-beacon' ), 'dashicons-warning' ),
	'md-beacon-settings'    => array( __( 'Settings', 'md-beacon' ), 'dashicons-admin-generic' ),
	'md-beacon-logs'        => array( __( 'Activity', 'md-beacon' ), 'dashicons-list-view' ),
	'md-beacon-diagnostics' => array( __( 'Health', 'md-beacon' ), 'dashicons-heart' ),
);
$md_beacon_paused = (int) MDBeacon\Settings::get_value( 'paused' );
?>
<div class="wrap md-beacon-wrap">
	<h1 class="screen-reader-text"><?php echo esc_html( isset( $md_beacon_title ) ? $md_beacon_title : __( 'MD Beacon', 'md-beacon' ) ); ?></h1>
	<header class="md-beacon-hero">
		<div class="md-beacon-brand">
			<span class="md-beacon-logo" aria-hidden="true">MD</span>
			<div class="md-beacon-hero-copy">
				<p class="md-beacon-eyebrow"><?php echo esc_html__( 'MD Beacon', 'md-beacon' ); ?> <span>v<?php echo esc_html( MD_BEACON_VERSION ); ?></span></p>
				<h2 class="md-beacon-title"><?php echo esc_html( isset( $md_beacon_title ) ? $md_beacon_title : __( 'MD Beacon', 'md-beacon' ) ); ?></h2>
				<?php if ( ! empty( $md_beacon_lead ) ) : ?>
					<p class="md-beacon-lead"><?php echo esc_html( $md_beacon_lead ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<div class="md-beacon-hero-meta">
			<span id="md-beacon-state-chip" class="md-beacon-chip <?php echo $md_beacon_paused ? 'is-paused' : 'is-live'; ?>" data-live="<?php echo esc_attr__( 'Generation active', 'md-beacon' ); ?>" data-paused="<?php echo esc_attr__( 'Processing paused', 'md-beacon' ); ?>">
				<?php echo $md_beacon_paused ? esc_html__( 'Processing paused', 'md-beacon' ) : esc_html__( 'Generation active', 'md-beacon' ); ?>
			</span>
			<a class="md-beacon-hero-link" href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-external" aria-hidden="true"></span><?php echo esc_html__( 'Open llms.txt', 'md-beacon' ); ?></a>
		</div>
	</header>
	<nav class="md-beacon-nav" aria-label="<?php echo esc_attr__( 'MD Beacon screens', 'md-beacon' ); ?>">
		<?php foreach ( $md_beacon_nav as $md_beacon_slug => $md_beacon_link ) : ?>
			<a class="md-beacon-nav-link <?php echo $md_beacon_page === $md_beacon_slug ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $md_beacon_slug ) ); ?>" <?php echo $md_beacon_page === $md_beacon_slug ? 'aria-current="page"' : ''; ?>><span class="dashicons <?php echo esc_attr( $md_beacon_link[1] ); ?>" aria-hidden="true"></span><?php echo esc_html( $md_beacon_link[0] ); ?></a>
		<?php endforeach; ?>
	</nav>
	<hr class="wp-header-end" />
	<div id="md-beacon-toast" class="md-beacon-toast" role="status" aria-live="polite"></div>
