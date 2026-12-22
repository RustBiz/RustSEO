<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Module, Plugin, Text};

defined( 'ABSPATH' ) || exit;

/**
 * Alt text for the media library, in bulk. The judging happens in analysis.js,
 * the same code the editor uses.
 *
 * WordPress copies alt text into a page when a picture is inserted, so changing
 * the library later does not change pages. save() can fill those in as well,
 * but only where the page has none: text someone wrote there is left alone.
 */
class Images extends Module {

	const BATCH = 200;

	public function routes() {
		$this->route( '/images', 'GET', array( $this, 'list' ), 'edit_others_posts' );
		$this->route( '/images', 'POST', array( $this, 'save' ), 'edit_others_posts' );
	}

	public function list( $request ) {
		$query = new \WP_Query( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'post_status' => 'inherit', 'posts_per_page' => self::BATCH, 'offset' => max( 0, (int) $request['offset'] ), 'orderby' => 'ID', 'order' => 'DESC' ) );
		$rows  = array();
		foreach ( $query->posts as $image ) {
			$rows[] = array(
				'id'    => $image->ID,
				'alt'   => (string) get_post_meta( $image->ID, '_wp_attachment_image_alt', true ),
				'name'  => wp_basename( (string) get_attached_file( $image->ID ) ),
				'thumb' => (string) wp_get_attachment_image_url( $image->ID, 'thumbnail' ),
			);
		}
		return array( 'rows' => $rows, 'total' => (int) $query->found_posts );
	}

	public function save( $request ) {
		$id = (int) $request['id'];
		if ( ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'rustseo_forbidden', __( 'You can\'t edit that image.', 'rustseo' ), array( 'status' => 403 ) );
		}
		$alt = Text::line( $request['alt'] );
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		return array( 'alt' => $alt, 'pages' => $request['fill'] && '' !== $alt ? $this->fill_pages( $id, $alt ) : 0 );
	}

	/** Add the text to pages that show this image without any. Returns how many changed. */
	private function fill_pages( $id, $alt ) {
		global $wpdb;
		$class = "wp-image-$id";
		$types = "'" . implode( "','", array_map( 'esc_sql', array_keys( Plugin::post_types() ) ) ) . "'";
		$posts = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type IN ($types) AND post_status IN ( 'publish', 'draft', 'pending', 'future', 'private' ) AND post_content LIKE %s", '%' . $wpdb->esc_like( $class ) . '%' ) ); // phpcs:ignore WordPress.DB -- escaped type names.
		$count = 0;
		foreach ( $posts as $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}
			$tags    = new \WP_HTML_Tag_Processor( get_post( $post_id )->post_content );
			$changed = false;
			while ( $tags->next_tag( array( 'tag_name' => 'img', 'class_name' => $class ) ) ) {
				$now = $tags->get_attribute( 'alt' );
				if ( ! is_string( $now ) || '' === trim( $now ) ) {
					$tags->set_attribute( 'alt', $alt );
					$changed = true;
				}
			}
			if ( $changed ) {
				wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_content' => $tags->get_updated_html() ) ) );
				++$count;
			}
		}
		return $count;
	}
}
