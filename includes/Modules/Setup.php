<?php
namespace RustSEO\Modules;

use RustSEO\Core\Module;

defined( 'ABSPATH' ) || exit;

/** First-run setup. Opens once after activation, then only when asked. */
class Setup extends Module {

	const DONE = 'rustseo_setup_done';

	public function hooks() {
		add_action( 'admin_init', array( $this, 'open_once' ) );
	}

	/** Called on activation. */
	public static function schedule() {
		if ( ! get_option( self::DONE ) ) {
			set_transient( 'rustseo_open_setup', 1, 60 );
		}
	}

	public function open_once() {
		if ( ! get_transient( 'rustseo_open_setup' ) || wp_doing_ajax() ) {
			return;
		}
		delete_transient( 'rustseo_open_setup' );
		// Not when several plugins were switched on together, or for the whole network.
		if ( isset( $_GET['activate-multi'] ) || is_network_admin() || ! current_user_can( 'rustseo_manage' ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only reading.
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . Admin::SLUG . '#/setup' ) );
		exit;
	}

	public function routes() {
		$this->route( '/setup', 'POST', static function () {
			update_option( self::DONE, time(), false );
			return array( 'ok' => true );
		} );
	}
}
