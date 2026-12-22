<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Context, Fields, Module, Plugin};

defined( 'ABSPATH' ) || exit;

/**
 * The Content screen (bulk editing) and the site-wide check.
 * Scoring happens in the browser, in analysis.js: this hands over text and stores results.
 */
class Content extends Module {

	const BATCH = 20;

	public function routes() {
		$cap = 'edit_others_posts';
		$this->route( '/content', 'GET', array( $this, 'content' ), $cap );
		$this->route( '/content', 'POST', array( $this, 'save_content' ), $cap );
		$this->route( '/lookup', 'GET', array( $this, 'lookup' ), $cap );
		$this->route( '/audit', 'GET', array( $this, 'batch' ), $cap );
		$this->route( '/audit', 'POST', array( $this, 'save_scores' ), 'edit_posts' ); // Each post's own rights are checked.
	}

	/** One page of the bulk editor. */
	public function content( $request ) {
		$type   = sanitize_key( (string) $request['type'] );
		$filter = sanitize_key( (string) $request['filter'] );
		$key    = Fields::PREFIX;
		$meta   = array(
			'nofocus' => array( array( 'key' => $key . 'focus', 'compare' => 'NOT EXISTS' ) ),
			'nodesc'  => array( array( 'key' => $key . 'description', 'compare' => 'NOT EXISTS' ) ),
			'good'     => array( array( 'key' => $key . 'score', 'value' => 70, 'compare' => '>=', 'type' => 'NUMERIC' ) ),
			'ok'       => array( array( 'key' => $key . 'score', 'value' => array( 40, 69 ), 'compare' => 'BETWEEN', 'type' => 'NUMERIC' ) ),
			'poor'     => array( array( 'key' => $key . 'score', 'value' => 40, 'compare' => '<', 'type' => 'NUMERIC' ) ),
			'unscored' => array( array( 'key' => $key . 'score', 'compare' => 'NOT EXISTS' ) ),
			'noindex' => array( array( 'key' => $key . 'noindex', 'value' => '1' ) ),
			'star'    => array( array( 'key' => $key . 'cornerstone', 'value' => '1' ) ),
		);
		$query  = new \WP_Query(
			array(
				'post_type'      => isset( Plugin::post_types()[ $type ] ) ? $type : array_keys( Plugin::post_types() ),
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'paged'          => max( 1, (int) $request['page'] ),
				's'              => sanitize_text_field( (string) $request['search'] ),
				'orderby'        => 'modified',
				'meta_query'     => $meta[ $filter ] ?? array(), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$inbound = Links::inbound( wp_list_pluck( $query->posts, 'ID' ) );
		$rows    = array();
		foreach ( $query->posts as $post ) {
			$ctx    = Context::for_post( $post );
			$rows[] = array(
				'id'       => $post->ID,
				'name'     => $ctx->name() ?: __( '(no title)', 'rustseo' ),
				'type'     => get_post_type_object( $post->post_type )->labels->singular_name,
				'url'      => get_permalink( $post ),
				'edit'     => get_edit_post_link( $post->ID, 'raw' ),
				'can_edit' => current_user_can( 'edit_post', $post->ID ),
				'inbound'  => $inbound[ $post->ID ],
				'fields'   => array_intersect_key( Fields::all( 'post', $post->ID ), array_flip( array( 'title', 'description', 'focus', 'noindex', 'cornerstone', 'score', 'readability' ) ) ),
				'auto'     => array( 'title' => $ctx->title(), 'description' => $ctx->description() ),
			);
		}
		return array( 'rows' => $rows, 'total' => (int) $query->found_posts, 'pages' => (int) $query->max_num_pages );
	}

	/** Find pages by name, or name pages by id. For pickers. */
	public function lookup( $request ) {
		$ids   = array_filter( array_map( 'absint', explode( ',', (string) $request['ids'] ) ) );
		$query = array( 'post_type' => array_keys( Plugin::post_types() ), 'post_status' => 'publish', 'posts_per_page' => $ids ? 100 : 8 );
		$posts = get_posts( $query + ( $ids ? array( 'post__in' => $ids, 'orderby' => 'post__in' ) : array( 's' => sanitize_text_field( (string) $request['search'] ) ) ) );
		return array_map( static fn( $p ) => array( 'id' => $p->ID, 'title' => html_entity_decode( get_the_title( $p ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ?: __( '(no title)', 'rustseo' ) ), $posts );
	}

	public function save_content( $request ) {
		$id = (int) $request['id'];
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'rustseo_forbidden', __( 'You can\'t edit that one.', 'rustseo' ), array( 'status' => 403 ) );
		}
		Fields::save( 'post', $id, (array) $request['fields'] );
		$ctx = Context::for_post( get_post( $id ) );
		return array( 'fields' => Fields::all( 'post', $id ), 'auto' => array( 'title' => $ctx->title(), 'description' => $ctx->description() ) );
	}

	/** Hands the browser a batch of posts to score, and refreshes their link records. */
	public function batch( $request ) {
		$query = new \WP_Query(
			array(
				'post_type'      => array_keys( Plugin::post_types() ),
				'post_status'    => 'publish',
				'posts_per_page' => self::BATCH,
				'offset'         => max( 0, (int) $request['offset'] ),
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'ignore_sticky_posts' => true,
			)
		);
		$rows  = array();
		foreach ( $query->posts as $post ) {
			Links::index( $post );
			Keyphrases::sync( $post->ID );
			$rows[] = array( 'id' => $post->ID ) + self::paper( $post );
		}
		return array( 'rows' => $rows, 'total' => (int) $query->found_posts );
	}

	/** Everything analysis.js needs to know about a post. */
	public static function paper( $post ) {
		$ctx = Context::for_post( $post );
		return array(
			'title'       => $ctx->title(),
			'description' => $ctx->replace( $ctx->field( 'description' ) ),
			'heading'     => $ctx->name(),
			'slug'        => urldecode( $post->post_name ),
			'content'     => has_blocks( $post ) ? $post->post_content : wpautop( $post->post_content ),
			'focus'       => $ctx->field( 'focus' ),
			'cornerstone' => '1' === $ctx->field( 'cornerstone' ),
			'home'        => home_url(),
			'duplicates'  => Keyphrases::rivals( $ctx->field( 'focus' ), $post->ID ),
			'image'       => has_post_thumbnail( $post ),
			'locale'      => get_bloginfo( 'language' ),
		);
	}

	public function save_scores( $request ) {
		foreach ( (array) $request['scores'] as $row ) {
			$id = (int) ( $row['id'] ?? 0 );
			if ( $id && current_user_can( 'edit_post', $id ) ) {
				Fields::save( 'post', $id, array( 'score' => $row['score'] ?? '', 'readability' => $row['readability'] ?? '' ) );
			}
		}
		return array( 'ok' => true );
	}
}
