<?php
namespace RustSEO\Indexables;

use RustSEO\Core\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps indexables honest. Two kinds of change:
 *  - about one page: drop that row
 *  - about many (site name, a category rename, an author's name): expire them all
 */
final class Watcher {

	const OPTIONS = array( 'blogname', 'blogdescription', 'home', 'siteurl', 'permalink_structure', 'category_base', 'tag_base', 'show_on_front', 'page_on_front', 'page_for_posts', 'date_format', 'WPLANG', 'blog_public' );

	public static function hooks() {
		$forget_post = static fn( $id ) => Repository::forget( 'post', $id );
		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'set_object_terms' ) as $hook ) {
			add_action( $hook, $forget_post, 5 );
		}
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( self::class, 'post_meta' ), 10, 3 );
		}
		add_action( 'rustseo_fields_saved', static fn( $kind, $id ) => Repository::forget( $kind, $id ), 10, 2 );
		add_action( 'rustseo_scores_saved', array( Repository::class, 'refresh_scores' ), 10, 2 );
		// Synced patterns can hold FAQ and How-to blocks used on many pages.
		add_action( 'save_post_wp_block', array( Repository::class, 'expire_all' ), 10, 0 );
		// Whether an author has published anything decides if their page is shown.
		add_action( 'transition_post_status', static fn( $new, $old, $post ) => $new === $old || Repository::forget( 'user', $post->post_author ), 10, 3 );
		add_action( 'deleted_post', static fn( $id, $post ) => Repository::forget( 'user', $post->post_author ), 10, 2 );
		add_action( 'post_updated', array( self::class, 'post_updated' ), 10, 3 );
		foreach ( array( 'edited_term', 'delete_term', 'profile_update', 'deleted_user', 'rustseo_settings_saved' ) as $hook ) {
			add_action( $hook, array( Repository::class, 'expire_all' ), 10, 0 );
		}
		foreach ( self::OPTIONS as $option ) {
			add_action( "update_option_$option", array( Repository::class, 'expire_all' ), 10, 0 );
		}
	}

	public static function post_meta( $meta_id, $post_id, $key ) {
		if ( '_wp_attachment_image_alt' === $key ) {
			Repository::expire_all(); // Any page may use the picture.
		} elseif ( '_thumbnail_id' === $key || ! is_protected_meta( $key, 'post' ) ) {
			Repository::forget( 'post', $post_id ); // Public keys can be used through %%field:key%%.
		}
	}

	/** A parent's name and address appear in its children's breadcrumbs. */
	public static function post_updated( $id, $after, $before ) {
		if ( $after->post_author !== $before->post_author ) {
			Repository::forget( 'user', $after->post_author );
			Repository::forget( 'user', $before->post_author );
		}
		$changed = $after->post_title !== $before->post_title || $after->post_name !== $before->post_name || $after->post_parent !== $before->post_parent;
		if ( $changed && ( is_post_type_hierarchical( $after->post_type ) || (int) get_option( 'page_for_posts' ) === $id ) ) {
			Repository::expire_all();
		}
	}
}
