<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Database, Module, Plugin, Settings};

defined( 'ABSPATH' ) || exit;

/** Logs addresses that lead nowhere. Stores no IP addresses or browser details. */
class NotFound extends Module {

	const MAX_ROWS = 1000;

	/** Probing for files that were never here is noise, not a broken link. */
	const IGNORE = '#(\.(php\d?|env|git|sql|bak|zip|gz|aspx?|cgi|ini|log)(/|$)|/wp-(admin|includes)/|/\.|xmlrpc|cgi-bin|apple-touch-icon|favicon\.ico|browserconfig\.xml|ads\.txt)#i';

	public function hooks() {
		add_action( 'template_redirect', array( $this, 'log' ), 999 );
	}

	public function log() {
		if ( ! is_404() || ! Settings::get( 'log_404' ) || 404 !== http_response_code() ) {
			return;
		}
		$path = mb_substr( sanitize_text_field( Plugin::request_path() ), 0, 500 );
		if ( preg_match( self::IGNORE, $path ) ) {
			return;
		}
		global $wpdb;
		$table    = Database::table( 'notfound' );
		$hash     = md5( $path );
		$now      = current_time( 'mysql', true );
		$referrer = mb_substr( esc_url_raw( (string) wp_get_raw_referer() ), 0, 500 );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE url_hash = %s", $hash ) );
		if ( $id ) {
			$wpdb->query( $wpdb->prepare( "UPDATE $table SET hits = hits + 1, last_seen = %s WHERE id = %d", $now, $id ) );
			if ( $referrer ) {
				$wpdb->update( $table, array( 'referrer' => $referrer ), array( 'id' => $id ) );
			}
			return;
		}
		$wpdb->insert( $table, array( 'url' => $path, 'url_hash' => $hash, 'referrer' => $referrer, 'hits' => 1, 'first_seen' => $now, 'last_seen' => $now ) );
		// Occasionally trim, so bots can't grow the table without limit.
		if ( 0 === $wpdb->insert_id % 50 ) {
			$cutoff = $wpdb->get_var( $wpdb->prepare( "SELECT last_seen FROM $table ORDER BY last_seen DESC LIMIT 1 OFFSET %d", self::MAX_ROWS ) );
			if ( $cutoff ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE last_seen <= %s", $cutoff ) );
			}
		}
		// phpcs:enable
	}

	public function routes() {
		$this->route( '/notfound', 'GET', array( $this, 'rest_list' ), 'rustseo_redirects' );
		$this->route( '/notfound/delete', 'POST', array( $this, 'rest_delete' ), 'rustseo_redirects' );
	}

	public function rest_list( $request ) {
		global $wpdb;
		$table  = Database::table( 'notfound' );
		$offset = ( max( 1, (int) $request['page'] ) - 1 ) * 50;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, url, referrer, hits, last_seen FROM $table ORDER BY hits DESC, last_seen DESC LIMIT 50 OFFSET %d", $offset ) );
		return array( 'rows' => $rows, 'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ) );
		// phpcs:enable
	}

	public function rest_delete( $request ) {
		global $wpdb;
		$table = Database::table( 'notfound' );
		if ( $request['all'] ) {
			$wpdb->query( "DELETE FROM $table" ); // phpcs:ignore WordPress.DB
		}
		foreach ( array_map( 'intval', (array) $request['ids'] ) as $id ) {
			$wpdb->delete( $table, array( 'id' => $id ) );
		}
		return array( 'ok' => true );
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'site',
				'title'  => __( 'Broken address log', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'log_404', 'type' => 'toggle', 'label' => __( 'Record addresses that lead to "not found"', 'rustseo' ), 'default' => true, 'help' => __( 'Keeps the address, the linking page and a count. No visitor details.', 'rustseo' ) ),
				),
			),
		);
	}
}
