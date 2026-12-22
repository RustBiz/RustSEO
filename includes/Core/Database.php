<?php
namespace RustSEO\Core;

defined( 'ABSPATH' ) || exit;

/** Custom tables. Bump VERSION after changing the SQL and dbDelta applies it. */
final class Database {

	const VERSION = '3';

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'rustseo_' . $name;
	}

	/** Runs on init, so new multisite sites and updated installs set themselves up. */
	public static function maybe_upgrade() {
		$from = get_option( 'rustseo_db' );
		if ( $from !== self::VERSION ) {
			self::install();
			Roles::install();
			if ( $from && $from < 3 ) {
				\RustSEO\Modules\Importer::repair_aioseo();
			}
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset   = $wpdb->get_charset_collate();
		$redirects = self::table( 'redirects' );
		$notfound  = self::table( 'notfound' );
		$links     = self::table( 'links' );
		$index     = self::table( 'indexables' );
		$phrases   = self::table( 'keyphrases' );

		dbDelta(
			"CREATE TABLE $redirects (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source varchar(500) NOT NULL DEFAULT '',
  source_hash char(32) NOT NULL DEFAULT '',
  target varchar(1000) NOT NULL DEFAULT '',
  code smallint(5) unsigned NOT NULL DEFAULT 301,
  is_regex tinyint(1) NOT NULL DEFAULT 0,
  enabled tinyint(1) NOT NULL DEFAULT 1,
  hits bigint(20) unsigned NOT NULL DEFAULT 0,
  last_hit datetime DEFAULT NULL,
  created datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY source_hash (source_hash),
  KEY is_regex (is_regex)
) $charset;"
		);
		dbDelta(
			"CREATE TABLE $notfound (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  url varchar(500) NOT NULL DEFAULT '',
  url_hash char(32) NOT NULL DEFAULT '',
  referrer varchar(500) NOT NULL DEFAULT '',
  hits bigint(20) unsigned NOT NULL DEFAULT 1,
  first_seen datetime DEFAULT NULL,
  last_seen datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY url_hash (url_hash),
  KEY last_seen (last_seen)
) $charset;"
		);
		dbDelta(
			"CREATE TABLE $links (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  target_id bigint(20) unsigned NOT NULL DEFAULT 0,
  type varchar(10) NOT NULL DEFAULT 'internal',
  url varchar(500) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY target_id (target_id)
) $charset;"
		);
		// Computed SEO data, one row per page. `data` is everything the page head needs.
		dbDelta(
			"CREATE TABLE $index (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  object_type varchar(20) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  object_subtype varchar(32) NOT NULL DEFAULT '',
  url_hash char(32) NOT NULL DEFAULT '',
  url text NOT NULL,
  noindex tinyint(1) NOT NULL DEFAULT 0,
  cornerstone tinyint(1) NOT NULL DEFAULT 0,
  score smallint(5) unsigned DEFAULT NULL,
  readability smallint(5) unsigned DEFAULT NULL,
  version varchar(40) NOT NULL DEFAULT '',
  updated datetime DEFAULT NULL,
  data longtext NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY object (object_type, object_id, object_subtype),
  KEY url_hash (url_hash),
  KEY version (version)
) $charset;"
		);
		dbDelta(
			"CREATE TABLE $phrases (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  object_type varchar(20) NOT NULL DEFAULT 'post',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  phrase varchar(190) NOT NULL DEFAULT '',
  is_main tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY object (object_type, object_id),
  KEY phrase (phrase)
) $charset;"
		);
		update_option( 'rustseo_db', self::VERSION );
	}
}
