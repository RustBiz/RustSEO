<?php
namespace RustSEO\Modules;

use RustSEO\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Edit .htaccess without the usual danger: back up, write, load the homepage,
 * and put the old file straight back if the site stops answering.
 */
class Htaccess extends Module {

	/** Stricter than other tools: a mistake here affects the whole server folder. */
	private static function allowed() {
		return current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' ) && ! ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT );
	}

	private static function path() {
		return apply_filters( 'rustseo_htaccess_path', ( function_exists( 'get_home_path' ) ? get_home_path() : ABSPATH ) . '.htaccess' );
	}

	public function routes() {
		$this->route( '/htaccess', 'GET', array( $this, 'read' ), static fn() => self::allowed() );
		$this->route( '/htaccess', 'POST', array( $this, 'write' ), static fn() => self::allowed() );
	}

	public function read() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$path   = self::path();
		$server = sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ?? '' ) );
		return array(
			'content'  => is_readable( $path ) ? (string) file_get_contents( $path ) : '', // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
			'writable' => file_exists( $path ) ? wp_is_writable( $path ) : wp_is_writable( dirname( $path ) ),
			'used'     => (bool) preg_match( '/apache|litespeed/i', $server ),
			'backup'   => (bool) get_option( 'rustseo_htaccess_backup' ),
		);
	}

	public function write( $request ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$path   = self::path();
		$exists = file_exists( $path );
		$old    = $exists ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		$backup = get_option( 'rustseo_htaccess_backup' );
		$new    = $request['restore'] ? ( is_array( $backup ) ? $backup['content'] : $old ) : str_replace( "\r\n", "\n", (string) $request['content'] );

		// A site that can't reach itself can't be checked, so find that out before touching anything.
		if ( ! self::healthy() ) {
			return new \WP_Error( 'rustseo_check', __( 'Nothing was changed: your site can\'t load its own homepage, so a bad edit could not be caught.', 'rustseo' ), array( 'status' => 409 ) );
		}
		if ( $new === $old ) {
			return array( 'content' => $old );
		}
		// Stored in the database, not beside the file, where visitors might reach it.
		update_option( 'rustseo_htaccess_backup', array( 'content' => $old, 'time' => time() ), false );
		// phpcs:disable WordPress.WP.AlternativeFunctions
		if ( false === file_put_contents( $path, $new, LOCK_EX ) ) {
			return new \WP_Error( 'rustseo_write', __( 'The server would not let WordPress write to the file.', 'rustseo' ), array( 'status' => 500 ) );
		}
		if ( ! self::healthy() ) {
			$exists ? file_put_contents( $path, $old, LOCK_EX ) : wp_delete_file( $path );
			return new \WP_Error( 'rustseo_reverted', __( 'That change broke the site, so the previous version was put back.', 'rustseo' ), array( 'status' => 422 ) );
		}
		// phpcs:enable
		return array( 'content' => $new );
	}

	private static function healthy() {
		$reply = wp_remote_get( add_query_arg( 'rustseo-check', wp_rand(), home_url( '/' ) ), array( 'timeout' => 15, 'sslverify' => false, 'redirection' => 3 ) );
		$code  = (int) wp_remote_retrieve_response_code( $reply );
		return $code >= 200 && $code < 400;
	}
}
