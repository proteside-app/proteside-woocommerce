<?php
/**
 * Uninstall cleanup for Proteside for WooCommerce.
 *
 * Removes every option, transient and scheduled event the plugin creates.
 * The public SDK key is the only thing the merchant typed; it lives in the
 * dashboard, so nothing is lost.
 *
 * @package Proteside_For_WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Options.
delete_option( 'proteside_settings' );
delete_option( 'proteside_license' );

// Transients.
delete_transient( 'proteside_revalidate_lock' );

// Cron.
$proteside_ts = wp_next_scheduled( 'proteside_revalidate_license' );
while ( false !== $proteside_ts ) {
	wp_unschedule_event( $proteside_ts, 'proteside_revalidate_license' );
	$proteside_ts = wp_next_scheduled( 'proteside_revalidate_license' );
}
wp_clear_scheduled_hook( 'proteside_revalidate_license' );

// Multisite: same cleanup on every site.
if ( is_multisite() ) {
	$proteside_sites = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $proteside_sites as $proteside_site_id ) {
		switch_to_blog( $proteside_site_id );
		delete_option( 'proteside_settings' );
		delete_option( 'proteside_license' );
		delete_transient( 'proteside_revalidate_lock' );
		wp_clear_scheduled_hook( 'proteside_revalidate_license' );
		restore_current_blog();
	}
}
