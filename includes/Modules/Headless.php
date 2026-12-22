<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Context, Module, Plugin, Settings};
use RustSEO\Indexables\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * SEO data over REST, for sites whose front end is not WordPress.
 *
 *   GET /wp-json/rustseo/v1/head?url=/about/     any public address
 *   `rustseo_head` on every post and term in the normal REST API
 *
 * Everything here is already public in the page source.
 */
class Headless extends Module {

	public function routes() {
		if ( ! Settings::get( 'headless_on' ) ) {
			return;
		}
		$this->route( '/head', 'GET', array( $this, 'head' ), '__return_true', array( 'url' => array( 'type' => 'string', 'required' => true ) ) );

		register_rest_field( array_keys( Plugin::post_types() ), 'rustseo_head', array(
			'get_callback' => static function ( $item ) {
				$post = get_post( $item['id'] );
				return $post ? self::present( Context::for_post( $post ) ) : null;
			},
			'schema'       => array( 'type' => 'object', 'context' => array( 'view', 'edit' ), 'readonly' => true ),
		) );
		register_rest_field( array_map( static fn( $t ) => 'post_tag' === $t ? 'tag' : $t, array_keys( Plugin::taxonomies() ) ), 'rustseo_head', array(
			'get_callback' => static function ( $item ) {
				$term = get_term( $item['id'] );
				return $term instanceof \WP_Term ? self::present( Context::make( 'term', $term ) ) : null;
			},
			'schema'       => array( 'type' => 'object', 'context' => array( 'view', 'edit' ), 'readonly' => true ),
		) );
	}

	public function head( $request ) {
		$ctx = Repository::resolve( $request['url'] );
		if ( ! $ctx || ( 'post' === $ctx->kind && ! is_post_publicly_viewable( $ctx->object ) ) ) {
			return new \WP_Error( 'rustseo_not_found', __( 'No public page has that address.', 'rustseo' ), array( 'status' => 404 ) );
		}
		// Don't reveal accounts that have never published anything.
		if ( 'author' === $ctx->kind && ! count_user_posts( $ctx->object->ID ) ) {
			return new \WP_Error( 'rustseo_not_found', __( 'No public page has that address.', 'rustseo' ), array( 'status' => 404 ) );
		}
		return self::present( $ctx );
	}

	private static function present( Context $ctx ) {
		$data = Repository::get( $ctx );
		return array(
			'title'       => $data['title'],
			'description' => $data['description'],
			'canonical'   => $data['canonical'],
			'robots'      => Head::directives( $data['robots'] ),
			'breadcrumbs' => $data['crumbs'],
			'og'          => (object) $data['og'],
			'twitter'     => (object) $data['x'],
			'schema'      => array( '@context' => 'https://schema.org', '@graph' => $data['schema'] ),
		);
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'crawlers',
				'title'  => __( 'Headless sites', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'headless_on', 'type' => 'toggle', 'default' => true, 'label' => __( 'Include SEO data in the REST API', 'rustseo' ), 'help' => __( 'Lets a separate front end use your titles, share cards and schema.', 'rustseo' ) ),
				),
			),
		);
	}
}
