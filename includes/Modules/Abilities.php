<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Database, Fields, Module, Plugin};
use RustSEO\Indexables\Repository;
use RustSEO\Core\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Lets AI assistants and other tools work with SEO data through the Abilities
 * API in WordPress 6.9 and later. Each call runs as the signed-in user and
 * checks the same rights as the editor does.
 *
 * TO ADD ONE: add an entry to all(). The callback gets the checked input.
 */
class Abilities extends Module {

	/** What an assistant may change. Schema and scores are left out on purpose. */
	const EDITABLE = array( 'title', 'description', 'focus', 'og_title', 'og_description', 'cornerstone', 'canonical', 'noindex' );

	public function hooks() {
		add_action( 'wp_abilities_api_categories_init', static fn() => wp_register_ability_category( 'rustseo', array( 'label' => 'RustSEO', 'description' => __( 'Read and improve how pages appear in search results.', 'rustseo' ) ) ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register' ) );
	}

	public function register() {
		foreach ( self::all() as $name => $ability ) {
			$reads = $ability['reads'];
			unset( $ability['reads'] );
			wp_register_ability(
				"rustseo/$name",
				$ability + array(
					'category'      => 'rustseo',
					'output_schema' => array( 'type' => 'object' ),
					'meta'          => array( 'show_in_rest' => true, 'mcp' => array( 'public' => true ), 'annotations' => array( 'readonly' => $reads, 'destructive' => false, 'idempotent' => true ) ),
				)
			);
		}
	}

	private static function all() {
		$id    = array( 'type' => 'integer', 'minimum' => 1, 'description' => __( 'Post or page ID.', 'rustseo' ) );
		$input = static fn( $properties, $required = array() ) => array( 'type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false ) + ( $required ? array() : array( 'default' => array() ) );
		$edit  = static fn( $in ) => current_user_can( 'edit_post', (int) ( $in['id'] ?? 0 ) );
		return array(
			'get-page'    => array(
				'label'               => __( 'Get a page\'s SEO', 'rustseo' ),
				'description'         => __( 'Returns the title, description, robots rules, share text and schema search engines see for a page, the values written by hand, its SEO score from 0 to 100, and how many pages link to it.', 'rustseo' ),
				'input_schema'        => $input( array( 'id' => $id ), array( 'id' ) ),
				'execute_callback'    => array( self::class, 'get_page' ),
				'permission_callback' => $edit,
				'reads'               => true,
			),
			'update-page' => array(
				'label'               => __( 'Update a page\'s SEO', 'rustseo' ),
				'description'         => __( 'Saves SEO fields for a page. Send only what should change; an empty string goes back to the automatic value. Titles work best under 60 characters and descriptions between 120 and 155.', 'rustseo' ),
				'input_schema'        => $input( array( 'id' => $id ) + array_fill_keys( self::EDITABLE, array( 'type' => 'string', 'maxLength' => 1000 ) ), array( 'id' ) ),
				'execute_callback'    => array( self::class, 'update_page' ),
				'permission_callback' => $edit,
				'reads'               => false,
			),
			'find-pages'  => array(
				'label'               => __( 'Find pages that need SEO work', 'rustseo' ),
				'description'         => __( 'Lists published pages with a given problem: no keyphrase, no written description, a poor score, or nothing linking to them.', 'rustseo' ),
				'input_schema'        => $input( array( 'problem' => array( 'type' => 'string', 'enum' => array( 'nofocus', 'nodesc', 'poor', 'orphan' ), 'default' => 'nodesc' ), 'page' => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ) ) ),
				'execute_callback'    => array( self::class, 'find_pages' ),
				'permission_callback' => static fn() => current_user_can( 'edit_others_posts' ),
				'reads'               => true,
			),
			'broken-addresses' => array(
				'label'               => __( 'List broken addresses', 'rustseo' ),
				'description'         => __( 'Addresses visitors asked for that lead to "not found", most requested first.', 'rustseo' ),
				'input_schema'        => $input( array() ),
				'execute_callback'    => static function () {
					global $wpdb;
					return array( 'addresses' => $wpdb->get_results( 'SELECT url, hits, referrer, last_seen FROM ' . Database::table( 'notfound' ) . ' ORDER BY hits DESC LIMIT 50', ARRAY_A ) ); // phpcs:ignore WordPress.DB
				},
				'permission_callback' => static fn() => current_user_can( 'rustseo_redirects' ),
				'reads'               => true,
			),
		);
	}

	private static function post( $id ) {
		$post = get_post( (int) $id );
		return $post && isset( Plugin::post_types()[ $post->post_type ] ) ? $post : new \WP_Error( 'rustseo_missing', __( 'There is no such page.', 'rustseo' ), array( 'status' => 404 ) );
	}

	public static function get_page( $input ) {
		$post = self::post( $input['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$fields = Fields::all( 'post', $post->ID );
		return array(
			'id'      => $post->ID,
			'name'    => $post->post_title,
			'url'     => (string) get_permalink( $post ),
			'live'    => array_intersect_key( Repository::get( Context::for_post( $post ) ), array_flip( array( 'title', 'description', 'canonical', 'robots', 'og', 'schema' ) ) ),
			'written' => array_intersect_key( $fields, array_flip( self::EDITABLE ) ),
			'score'   => '' === $fields['score'] ? null : (int) $fields['score'],
			'links'   => Links::inbound( array( $post->ID ) )[ $post->ID ],
		);
	}

	public static function update_page( $input ) {
		$post = self::post( $input['id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		Fields::save( 'post', $post->ID, array_intersect_key( $input, array_flip( self::EDITABLE ) ) );
		return self::get_page( $input );
	}

	public static function find_pages( $input ) {
		$problem = $input['problem'] ?? 'nodesc';
		$page    = max( 1, (int) ( $input['page'] ?? 1 ) );
		if ( 'orphan' === $problem ) {
			$rows = array_map( static fn( $id ) => array( 'id' => $id, 'name' => get_the_title( $id ), 'url' => (string) get_permalink( $id ) ), Links::orphans( 100 ) );
			return array( 'pages' => $rows, 'more' => false );
		}
		$request = new \WP_REST_Request( 'GET' );
		$request->set_query_params( array( 'filter' => $problem, 'page' => $page ) );
		$found = ( new Content() )->content( $request );
		return array(
			'pages' => array_map( static fn( $row ) => array( 'id' => $row['id'], 'name' => $row['name'], 'url' => (string) get_permalink( $row['id'] ), 'score' => $row['fields']['score'] ?? '' ), $found['rows'] ),
			'more'  => $found['pages'] > $page,
		);
	}
}
