<?php
/**
 * Fires when the plugin is deleted from the Plugins screen.
 * Removes all data this plugin stored — no leftovers.
 */

// Exit if accessed directly (must only run via WP's uninstall process).
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-sharezel-share-counts.php';

/**
 * Removes every trace of Sharezel's data from the current site: the
 * settings option, any scheduled cron event, and every post's cached
 * share-count meta (real counts + per-post seed overrides).
 */
function sharezel_uninstall_cleanup_current_site() {
	delete_option( 'sharezel_settings' );

	$timestamp = wp_next_scheduled( SHAREZEL_Share_Counts::CRON_HOOK );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, SHAREZEL_Share_Counts::CRON_HOOK );
	}
	wp_clear_scheduled_hook( SHAREZEL_Share_Counts::CRON_HOOK );

	SHAREZEL_Share_Counts::delete_all_meta();
}

if ( ! is_multisite() ) {
	sharezel_uninstall_cleanup_current_site();
} else {
	$sharezel_site_ids = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $sharezel_site_ids as $sharezel_site_id ) {
		switch_to_blog( $sharezel_site_id );
		sharezel_uninstall_cleanup_current_site();
		restore_current_blog();
	}
}
