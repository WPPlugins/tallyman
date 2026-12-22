<?php
/**
 * Uninstall handler. Only deletes data when the user opts in via the
 * tallyman_delete_on_uninstall option (set in the settings modal).
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$tallyman_delete = get_option( 'tallyman_delete_on_uninstall', false );

if ( ! $tallyman_delete ) {
	return;
}

global $wpdb;

$tallyman_tables = array(
	$wpdb->prefix . 'tallyman_ledger',
	$wpdb->prefix . 'tallyman_forecasts',
);

foreach ( $tallyman_tables as $tallyman_table ) {
	// Intentional, opt-in cleanup of this plugin's own tables on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $tallyman_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
}

delete_option( 'tallyman_settings' );
delete_option( 'tallyman_version' );
delete_option( 'tallyman_db_version' );
delete_option( 'tallyman_delete_on_uninstall' );
delete_transient( 'tallyman_summary_cache' );

/* Clear cron / Action Scheduler jobs. */
wp_clear_scheduled_hook( 'tallyman_planner_daily' );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'tallyman_planner_batch' );
	as_unschedule_all_actions( 'tallyman_planner_daily' );
}

/* Drop any scheduled hooks stored as options. */
delete_option( 'tallyman_planner_batch' );
delete_option( 'tallyman_planner_daily' );

/* Product meta (per-product notes & bins). */
delete_post_meta_by_key( '_tallyman_lead_time' );
delete_post_meta_by_key( '_tallyman_bin' );
delete_post_meta_by_key( '_tallyman_product_note' );
