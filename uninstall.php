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
foreach ( array( 'redirects', 'notfound', 'links', 'indexables', 'keyphrases' ) as $rustseo_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rustseo_$rustseo_table" ); // phpcs:ignore WordPress.DB
}
$wpdb->query( "DELETE FROM $wpdb->postmeta WHERE meta_key LIKE '\_rustseo\_%'" ); // phpcs:ignore WordPress.DB
$wpdb->query( "DELETE FROM $wpdb->termmeta WHERE meta_key LIKE '\_rustseo\_%'" ); // phpcs:ignore WordPress.DB
$wpdb->query( "DELETE FROM $wpdb->usermeta WHERE meta_key LIKE 'rustseo\_author\_%'" ); // phpcs:ignore WordPress.DB
foreach ( array( 'rustseo', 'rustseo_db', 'rustseo_sitemap_v', 'rustseo_removed', 'rustseo_index_v', 'rustseo_index_t', 'rustseo_htaccess_backup' ) as $rustseo_option ) {
	delete_option( $rustseo_option );
}
require_once __DIR__ . '/includes/Core/Roles.php';
\RustSEO\Core\Roles::uninstall();
