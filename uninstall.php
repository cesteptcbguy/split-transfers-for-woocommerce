<?php
/**
 * Removes plugin settings, locks and pending jobs.
 *
 * Order meta (transfer records) and product split settings are kept on purpose:
 * they are the store's financial history and product data, not plugin options.
 *
 * @package SplitTransfersForWooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'stfwc_settings' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup of lock rows and short-lived notices.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'stfwc_lock_' ) . '%',
		$wpdb->esc_like( '_transient_stfwc_notice_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_stfwc_notice_' ) . '%'
	)
);

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'coinslice-split-transfers-for-woocommerce' );
}
