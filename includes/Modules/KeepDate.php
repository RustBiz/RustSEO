<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Module, Plugin};

defined( 'ABSPATH' ) || exit;

/**
 * "Keep the current updated date": for fixing a typo without telling readers
 * and search engines that the page is newly revised.
 *
 * The choice travels with one save as `keep_date` beside the SEO fields and is
 * never stored, so it can't be left on by accident and freeze a page's date.
 */
class KeepDate extends Module {

	/** Post being saved through REST with the choice on, or 0. */
	private $keep = 0;

	public function hooks() {
		add_action( 'rest_api_init', function () {
			foreach ( array_keys( Plugin::post_types() ) as $type ) {
				add_filter( "rest_pre_insert_$type", array( $this, 'from_rest' ), 10, 2 );
			}
		} );
		add_filter( 'wp_insert_post_data', array( $this, 'apply' ), 99, 2 );
	}

	public function from_rest( $post, $request ) {
		$this->keep = '1' === (string) ( $request['rustseo']['keep_date'] ?? '' ) ? (int) ( $post->ID ?? 0 ) : 0;
		return $post;
	}

	/** The classic editor sends its fields as one hidden input. */
	private function from_form( $id ) {
		if ( ! isset( $_POST['rustseo_nonce'], $_POST['rustseo_fields'], $_POST['post_ID'] ) || (int) $_POST['post_ID'] !== $id || ! wp_verify_nonce( sanitize_key( $_POST['rustseo_nonce'] ), 'rustseo_save' ) ) {
			return false;
		}
		$fields = json_decode( wp_unslash( $_POST['rustseo_fields'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared, never stored.
		return '1' === (string) ( $fields['keep_date'] ?? '' );
	}

	public function apply( $data, $given ) {
		$id   = (int) ( $given['ID'] ?? 0 );
		$post = $id && ( $this->keep === $id || $this->from_form( $id ) ) ? get_post( $id ) : null;
		if ( $post && 'publish' === $post->post_status && 'publish' === $data['post_status'] && $post->post_type === $data['post_type'] ) {
			$data['post_modified']     = $post->post_modified;
			$data['post_modified_gmt'] = $post->post_modified_gmt;
			$this->keep                = 0;
		}
		return $data;
	}
}
