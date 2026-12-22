<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Module, Text};

defined( 'ABSPATH' ) || exit;

/** Extra profile fields that show who wrote something and why to trust them. */
class Authors extends Module {

	const PREFIX = 'rustseo_author_';

	/** id => [ label, help ]. Used in Schema\Author. */
	private static function fields() {
		return array(
			'job'        => array( __( 'Job title', 'rustseo' ), '' ),
			'knows'      => array( __( 'Topics you know well', 'rustseo' ), __( 'Separate them with commas.', 'rustseo' ) ),
			'credential' => array( __( 'Main qualification', 'rustseo' ), __( 'A degree, license or certificate.', 'rustseo' ) ),
			'links'      => array( __( 'Your profiles elsewhere', 'rustseo' ), __( 'Full addresses, separated by spaces.', 'rustseo' ) ),
		);
	}

	public static function get( $user_id, $field ) {
		return (string) get_user_meta( $user_id, self::PREFIX . $field, true );
	}

	public function hooks() {
		foreach ( array( 'show_user_profile', 'edit_user_profile' ) as $hook ) {
			add_action( $hook, array( $this, 'form' ) );
		}
		foreach ( array( 'personal_options_update', 'edit_user_profile_update' ) as $hook ) {
			add_action( $hook, array( $this, 'save' ) );
		}
	}

	public function form( $user ) {
		if ( ! user_can( $user, 'edit_posts' ) ) {
			return;
		}
		wp_nonce_field( 'rustseo_author', 'rustseo_author_nonce' );
		echo '<h2>' . esc_html__( 'Author details for search engines', 'rustseo' ) . '</h2><p>' . esc_html__( 'These appear in the schema of everything you publish, so only add what you want public.', 'rustseo' ) . '</p><table class="form-table" role="presentation">';
		foreach ( self::fields() as $id => $field ) {
			$name = self::PREFIX . $id;
			printf(
				'<tr><th><label for="%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="%1$s" name="%1$s" value="%3$s">%4$s</td></tr>',
				esc_attr( $name ),
				esc_html( $field[0] ),
				esc_attr( self::get( $user->ID, $id ) ),
				$field[1] ? '<p class="description">' . esc_html( $field[1] ) . '</p>' : ''
			);
		}
		echo '</table>';
	}

	public function save( $user_id ) {
		if ( ! isset( $_POST['rustseo_author_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['rustseo_author_nonce'] ), 'rustseo_author' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		foreach ( array_keys( self::fields() ) as $id ) {
			$value = Text::line( wp_unslash( $_POST[ self::PREFIX . $id ] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by Text::line().
			if ( 'links' === $id ) {
				$value = implode( ' ', array_filter( array_map( 'esc_url_raw', explode( ' ', $value ) ) ) );
			}
			'' === $value ? delete_user_meta( $user_id, self::PREFIX . $id ) : update_user_meta( $user_id, self::PREFIX . $id, wp_slash( $value ) );
		}
		// WordPress fires profile_update next, which refreshes every stored page.
	}
}
