<?php
/**
 * Remove everything the plugin stored.
 *
 * Deleting a plugin should leave no trace of it in the database. The list
 * below is every option, transient and piece of user meta the plugin writes;
 * if a new one is added anywhere, it belongs here too.
 *
 * The API key lives inside `sendbeam_settings`, so removing that option is
 * what actually revokes this site's copy of it.
 *
 * @package SendBeam
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$sendbeam_options = array(
	'sendbeam_settings',      // Including the API key.
	'sendbeam_popups',
	'sendbeam_sync',
	'sendbeam_sync_log',
	'sendbeam_bridges',
	'sendbeam_mail_log',      // The pre-1.8.3 option; the table goes below.
	'sendbeam_db_version',
	'sendbeam_activated_at',
	'sendbeam_ecommerce',
	'sendbeam_ecommerce_log',
	'sendbeam_catalogue_state',   // #979: where the product sync got to.
	'sendbeam_catalogue_pending', // And product changes not yet sent.
	'sendbeam_connect_recheck_runs',
	'sendbeam_form_placed',   // The owner's "I've placed it elsewhere", which is an option; the transient of the same name is swept below.
	'sendbeam_placements',    // 1.8.6: forms inside posts.
	'sendbeam_topic_tags',
	'sendbeam_posts_email',
	'sendbeam_import',
	'sendbeam_setup_done',
	'sendbeam_quick_done',    // Which quick actions have been used.
	'sendbeam_account_email', // The address the owner signed in to SendBeam with, from the plugin's own screens.
);
foreach ( $sendbeam_options as $sendbeam_option ) {
	delete_option( $sendbeam_option );
}

/*
 * The email log's own table. Deleting a plugin should leave nothing behind,
 * and a table of who this site emailed is the last thing to leave lying
 * around.
 */
global $wpdb;
if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) ) {
	/*
	 * The name is built from $wpdb->prefix and a literal, so nothing about it
	 * comes from anywhere a request could reach. Backticked and escaped all
	 * the same, because a DROP cannot take a placeholder for its table and a
	 * reviewer should not have to take that on trust.
	 */
	$sendbeam_table = '`' . str_replace( '`', '``', $wpdb->prefix . 'sendbeam_mail_log' ) . '`';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- dropping the plugin's own table is the point of uninstalling; the name is backtick-escaped above and no part of it is user input.
	$wpdb->query( "DROP TABLE IF EXISTS {$sendbeam_table}" );
}

$sendbeam_transients = array(
	'sendbeam_connection',
	'sendbeam_remote_forms',
	'sendbeam_remote_lists',
	'sendbeam_subscriber_count',
	'sendbeam_form_placed',
	'sendbeam_posts_email_feed',
	'sendbeam_public_fresh',
);
foreach ( $sendbeam_transients as $sendbeam_transient ) {
	delete_transient( $sendbeam_transient );
}

// Per-user, so it has to be cleared per user: whether they dismissed the
// set-up notice.
delete_metadata( 'user', 0, 'sendbeam_setup_dismissed', '', true );
delete_metadata( 'user', 0, 'sendbeam_rated', '', true );
delete_metadata( 'user', 0, 'sendbeam_checklist_hidden', '', true );
delete_metadata( 'user', 0, 'sendbeam_wizard_step', '', true );
// Screen Options: how many rows each of the plugin's lists shows.
delete_metadata( 'user', 0, 'sendbeam_mail_log_per_page', '', true );
delete_metadata( 'user', 0, 'sendbeam_forms_per_page', '', true );
delete_metadata( 'user', 0, 'sendbeam_lists_per_page', '', true );

// Contact Form 7 keeps each form's SendBeam tab as post meta, and a
// subscription queued a moment before deletion must not run afterwards.
delete_post_meta_by_key( '_sendbeam_cf7' );

// 1.8.6: a post's "no SendBeam form in this post".
delete_post_meta_by_key( '_sendbeam_no_form' );

/**
 * The product sync's jobs: on Action Scheduler when WooCommerce is there to
 * provide it, on WP-Cron otherwise.
 */
function sendbeam_uninstall_unschedule_catalogue() {
	foreach ( array( 'sendbeam_catalogue_flush', 'sendbeam_catalogue_backfill' ) as $sendbeam_hook ) {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $sendbeam_hook, array(), 'sendbeam' );
		}
		wp_unschedule_hook( $sendbeam_hook );
	}
}

// An import still working through its batches.
wp_unschedule_hook( 'sendbeam_import_tick' );
wp_unschedule_hook( 'sendbeam_bridge_subscribe' );
wp_unschedule_hook( 'sendbeam_ecommerce_send_event' );
wp_unschedule_hook( 'sendbeam_check_cart_abandonment' );
wp_unschedule_hook( 'sendbeam_connect_recheck' );
sendbeam_uninstall_unschedule_catalogue();

// Two families of transient are named after something this file cannot list
// up front — a shopper's session (sendbeam_cart_<md5>) and an administrator's
// user ID (sendbeam_connect_<id>) — so a prefix sweep is the only way to find
// them all. delete_transient() for the current user would leave every other
// administrator's behind.
// Everything the plugin caches starts with its own name, so that is the prefix.
$sendbeam_transient_prefixes = array( 'sendbeam_' );

/**
 * Delete every transient whose name starts with one of the prefixes.
 *
 * @param string[] $prefixes Transient name prefixes.
 */
function sendbeam_uninstall_sweep_transients( $prefixes ) {
	global $wpdb;
	if ( ! isset( $wpdb ) ) {
		return;
	}
	// The last good copy of each cache, kept as an option so it can outlive the cache.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup, no equivalent WP API for a prefix sweep.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'sendbeam_last_' ) . '%' ) );
	foreach ( $prefixes as $sendbeam_prefix ) {
		foreach ( array( '_transient_', '_transient_timeout_' ) as $sendbeam_key_prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup, no equivalent WP API for a prefix sweep.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $sendbeam_key_prefix . $sendbeam_prefix ) . '%' ) );
		}
	}
}

sendbeam_uninstall_sweep_transients( $sendbeam_transient_prefixes );

// Multisite: the same clean-up on every site in the network.
if ( is_multisite() ) {
	$sendbeam_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $sendbeam_sites as $sendbeam_site_id ) {
		switch_to_blog( $sendbeam_site_id );
		foreach ( $sendbeam_options as $sendbeam_option ) {
			delete_option( $sendbeam_option );
		}
		foreach ( $sendbeam_transients as $sendbeam_transient ) {
			delete_transient( $sendbeam_transient );
		}
		delete_post_meta_by_key( '_sendbeam_cf7' );
		delete_post_meta_by_key( '_sendbeam_no_form' );
		wp_unschedule_hook( 'sendbeam_import_tick' );
		wp_unschedule_hook( 'sendbeam_bridge_subscribe' );
		wp_unschedule_hook( 'sendbeam_ecommerce_send_event' );
		wp_unschedule_hook( 'sendbeam_check_cart_abandonment' );
		wp_unschedule_hook( 'sendbeam_connect_recheck' );
		sendbeam_uninstall_unschedule_catalogue();
		sendbeam_uninstall_sweep_transients( $sendbeam_transient_prefixes );
		restore_current_blog();
	}
}
