<?php
/**
 * Runs when the plugin is deleted (not when it is deactivated).
 *
 * Deleting a plugin to reinstall it is common, and losing years of titles that
 * way would be awful, so data is only removed if RUSTSEO_DELETE_DATA is set in
 * wp-config.php: define( 'RUSTSEO_DELETE_DATA', true );
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! defined( 'RUSTSEO_DELETE_DATA' ) || ! RUSTSEO_DELETE_DATA ) {
	return;
}
global $wpdb;
require_once __DIR__ . '/includes/Core/Roles.php';

// One pass per site on a network, just one otherwise.
foreach ( is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $rustseo_site ) {
	if ( $rustseo_site ) {
		switch_to_blog( $rustseo_site );
	}
	foreach ( array( 'redirects', 'notfound', 'links', 'indexables', 'keyphrases' ) as $rustseo_table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rustseo_$rustseo_table" ); // phpcs:ignore WordPress.DB
	}
	$wpdb->query( "DELETE FROM $wpdb->postmeta WHERE meta_key LIKE '\_rustseo\_%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM $wpdb->termmeta WHERE meta_key LIKE '\_rustseo\_%'" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DELETE FROM $wpdb->usermeta WHERE meta_key LIKE 'rustseo\_author\_%'" ); // phpcs:ignore WordPress.DB
	foreach ( array( 'rustseo', 'rustseo_db', 'rustseo_sitemap_v', 'rustseo_removed', 'rustseo_index_v', 'rustseo_index_t', 'rustseo_setup_done', 'rustseo_htaccess_backup', 'rustseo_category_paths', 'rustseo_standby' ) as $rustseo_option ) {
		delete_option( $rustseo_option );
	}
	$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '\_transient\_rustseo\_%' OR option_name LIKE '\_transient\_timeout\_rustseo\_%'" ); // phpcs:ignore WordPress.DB
	\RustSEO\Core\Roles::uninstall();
	if ( $rustseo_site ) {
		restore_current_blog();
	}
}
