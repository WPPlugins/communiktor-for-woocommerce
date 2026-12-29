<?php
/**
 * Removing the plugin removes its settings, its abandoned carts and its counts,
 * on every site of a network.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function communiktor_wc_uninstall_site() {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%\\_communiktor\\_wc\\_%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'communiktor\\_wc\\_%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}communiktor_carts" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}communiktor_limits" ); // phpcs:ignore WordPress.DB
	wp_clear_scheduled_hook( 'communiktor_wc_carts' );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'communiktor' );
	}
}

if ( is_multisite() ) {
	$communiktor_wc_sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $communiktor_wc_sites as $communiktor_wc_site ) {
		switch_to_blog( $communiktor_wc_site );
		communiktor_wc_uninstall_site();
		restore_current_blog();
	}
} else {
	communiktor_wc_uninstall_site();
}
