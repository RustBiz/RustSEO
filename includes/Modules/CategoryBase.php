<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Module, Plugin, Settings};

defined( 'ABSPATH' ) || exit;

/**
 * Optional: /recipes/ instead of /category/recipes/.
 *
 * WordPress keeps its own rules, so old addresses still resolve and are then
 * redirected, including their pages and feeds. A category whose short address
 * is already taken by a post or page keeps the long one, so nothing is hidden.
 */
class CategoryBase extends Module {

	/** Short paths as term id => path, remembered so links don't each need a query. */
	const MAP = 'rustseo_category_paths';

	public function hooks() {
		foreach ( array( 'created_category', 'edited_category', 'delete_category', 'rustseo_settings_saved', 'permalink_structure_changed', 'update_option_category_base' ) as $hook ) {
			add_action( $hook, array( $this, 'reset' ), 10, 0 );
		}
		add_action( 'save_post', array( $this, 'post_saved' ), 20, 2 );
	}

	public function front_hooks() {
		add_filter( 'category_rewrite_rules', array( $this, 'rules' ) );
		add_filter( 'term_link', array( $this, 'link' ), 10, 3 );
		add_action( 'template_redirect', array( $this, 'redirect' ), 3 );
	}

	/** Forget the paths and rules. WordPress rebuilds the rules on the next request. */
	public function reset() {
		if ( Settings::raw( 'category_base_off' ) || false !== get_option( self::MAP ) ) {
			delete_option( self::MAP );
			delete_option( 'rewrite_rules' );
		}
	}

	/** A new post or page may take, or free up, a short address. */
	public function post_saved( $id, $post ) {
		if ( Settings::raw( 'category_base_off' ) && ! wp_is_post_revision( $id ) && in_array( $post->post_type, array( 'post', 'page' ), true ) && get_term_by( 'slug', $post->post_name, 'category' ) ) {
			$this->reset();
		}
	}

	private static function on() {
		return Settings::raw( 'category_base_off' ) && get_option( 'permalink_structure' );
	}

	private static function map() {
		$map = get_option( self::MAP );
		if ( is_array( $map ) ) {
			return $map;
		}
		$map   = array();
		$terms = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false ) );
		$terms = is_array( $terms ) ? array_column( $terms, null, 'term_id' ) : array();
		foreach ( $terms as $id => $term ) {
			$path = $term->slug;
			$up   = $term;
			for ( $i = 0; $i < 20 && $up->parent && isset( $terms[ $up->parent ] ); $i++ ) {
				$up   = $terms[ $up->parent ];
				$path = $up->slug . '/' . $path;
			}
			if ( ! get_page_by_path( rawurldecode( $path ), OBJECT, array( 'post', 'page' ) ) ) {
				$map[ $id ] = $path;
			}
		}
		update_option( self::MAP, $map, true );
		return $map;
	}

	/** What WordPress puts before every address, such as "blog/". */
	private static function front() {
		return ltrim( $GLOBALS['wp_rewrite']->front, '/' );
	}

	public function rules( $rules ) {
		if ( ! self::on() ) {
			return $rules;
		}
		global $wp_rewrite;
		delete_option( self::MAP );
		$feeds = implode( '|', $wp_rewrite->feeds );
		$ours  = array();
		foreach ( self::map() as $path ) {
			$start = preg_quote( self::front(), '#' ) . '(' . $path . ')';
			$slug  = 'index.php?category_name=$matches[1]';
			$ours[ "$start/(?:{$wp_rewrite->feed_base}/)?($feeds)/?$" ]           = "$slug&feed=\$matches[2]";
			$ours[ "$start/{$wp_rewrite->pagination_base}/?([0-9]{1,})/?$" ] = "$slug&paged=\$matches[2]";
			$ours[ "$start/?$" ]                                               = $slug;
		}
		return $ours + $rules;
	}

	public function link( $link, $term, $taxonomy ) {
		if ( 'category' !== $taxonomy || ! self::on() ) {
			return $link;
		}
		$path = self::map()[ $term->term_id ] ?? '';
		return $path ? home_url( user_trailingslashit( self::front() . $path, 'category' ) ) : $link;
	}

	/** /category/recipes/page/2/ goes to /recipes/page/2/. */
	public function redirect() {
		$term = is_category() && self::on() ? get_queried_object() : null;
		$path = $term instanceof \WP_Term ? self::map()[ $term->term_id ] ?? '' : '';
		if ( ! $path ) {
			return;
		}
		$old = trim( str_replace( '%category%', '', (string) $GLOBALS['wp_rewrite']->get_category_permastruct() ), '/' );
		$now = ltrim( Plugin::request_path(), '/' );
		if ( ! str_starts_with( $now, "$old/" ) ) {
			return;
		}
		$rest  = preg_match( '#/(' . preg_quote( $GLOBALS['wp_rewrite']->pagination_base, '#' ) . '/\d+|feed(?:/\w+)?)/?$#', $now, $m ) ? '/' . $m[1] : '';
		$query = isset( $_SERVER['QUERY_STRING'] ) && '' !== $_SERVER['QUERY_STRING'] ? '?' . wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by wp_safe_redirect().
		wp_safe_redirect( home_url( user_trailingslashit( self::front() . $path . $rest, 'category' ) ) . $query, 301, 'RustSEO' );
		exit;
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'site',
				'title'  => __( 'Category addresses', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'category_base_off', 'type' => 'toggle', 'label' => __( 'Leave "category" out of category addresses', 'rustseo' ), 'help' => __( 'Old addresses redirect. Best chosen when a site is new: every category page gets a new address.', 'rustseo' ) ),
				),
			),
		);
	}
}
