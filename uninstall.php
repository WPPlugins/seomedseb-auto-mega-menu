<?php
/**
 * Uninstall cleanup.
 *
 * Only runs when the user deletes the plugin, not on deactivation. Deleting a
 * plugin should not leave rows behind in someone's database, but it also must
 * not throw away work by accident — so this is opt-in via a setting.
 *
 * @package AutoMegaMenu
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Keep the data unless the user explicitly asked for it to be removed.
if ( ! get_option( 'seomaume_delete_data_on_uninstall' ) ) {
	return;
}

global $wpdb;

// Menus and their meta.
$seomaume_menu_ids = get_posts(
	array(
		'post_type'      => 'seomaume_menu',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);

foreach ( $seomaume_menu_ids as $seomaume_menu_id ) {
	wp_delete_post( $seomaume_menu_id, true );
}

// Options.
delete_option( 'seomaume_locations' );
delete_option( 'seomaume_cache_version' );
delete_option( 'seomaume_purged_for' );
delete_option( 'seomaume_uses_products' );
delete_option( 'seomaume_delete_data_on_uninstall' );
delete_option( 'seomaume_term_order' );
delete_option( 'seomaume_renamed_from_amm' );
delete_option( 'seomaume_menus_moved' );
delete_option( 'seomaume_refresh_pending' );
delete_option( 'seomaume_page_fingerprint' );
delete_option( 'seomaume_log' );
delete_option( 'seomaume_menus_in_use' );
wp_clear_scheduled_hook( 'seomaume_refresh_pages' );

// Transients: the CSS cache and any inlined SVG. There is no core API for
// deleting transients by prefix, so this is a prepared LIKE query with the
// wildcards escaped.
// The transients carry the plugin's own prefix; the old mmf_ names are gone.
$seomaume_like    = $wpdb->esc_like( '_transient_seomaume_' ) . '%';
$seomaume_timeout = $wpdb->esc_like( '_transient_timeout_seomaume_' ) . '%';

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$seomaume_like,
		$seomaume_timeout
	)
);
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

// The panel files and thumbnails the plugin made, and nothing else: only its
// own folder, and only the kinds of file it writes there.
$seomaume_uploads = wp_upload_dir( null, false );

if ( ! empty( $seomaume_uploads['basedir'] ) ) {
	$seomaume_dir = trailingslashit( $seomaume_uploads['basedir'] ) . 'seomaume';

	foreach ( array( '/thumbs/*.webp', '/thumbs/index.html', '/menu-*.html', '/index.html' ) as $seomaume_pattern ) {
		foreach ( (array) glob( $seomaume_dir . $seomaume_pattern ) as $seomaume_file ) {
			wp_delete_file( $seomaume_file );
		}
	}

	foreach ( array( '/thumbs', '' ) as $seomaume_folder ) {
		if ( is_dir( $seomaume_dir . $seomaume_folder ) ) {
			// Fails, and should, when something else has been put in there.
			@rmdir( $seomaume_dir . $seomaume_folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
}

wp_cache_flush();
