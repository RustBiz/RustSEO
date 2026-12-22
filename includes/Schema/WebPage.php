<?php
namespace RustSEO\Schema;

use RustSEO\Core\Settings;
use RustSEO\Modules\Schema;

defined( 'ABSPATH' ) || exit;

/** The page itself. Also holds questions and answers, when it has any. */
class WebPage extends Piece {

	public function needed() {
		return true;
	}

	private function type() {
		return match ( $this->ctx->kind ) {
			'post'   => Schema::page_type( $this->ctx ),
			'search' => 'SearchResultsPage',
			'author' => 'ProfilePage',
			default  => 'CollectionPage',
		};
	}

	public function build() {
		$ctx  = $this->ctx;
		$post = 'post' === $ctx->kind ? $ctx->object : null;
		$type = $this->type();
		$node = array(
			'@type'              => $type,
			'@id'                => $this->url() . '#webpage',
			'url'                => $this->url(),
			'name'               => $ctx->title(),
			'description'        => $ctx->description(),
			'isPartOf'           => array( '@id' => home_url( '/' ) . '#website' ),
			'inLanguage'         => get_bloginfo( 'language' ),
			'about'              => $ctx->is_front() ? array( '@id' => Owner::id() ) : '',
			'primaryImageOfPage' => $ctx->image() ? $this->ref( '#primaryimage' ) : '',
			'breadcrumb'         => ( new Breadcrumb( $ctx ) )->needed() ? $this->ref( '#breadcrumb' ) : '',
		);
		if ( $post ) {
			$node['datePublished'] = get_post_time( DATE_W3C, true, $post );
			$node['dateModified']  = get_post_modified_time( DATE_W3C, true, $post );
			// Any FAQ block counts; loose Details blocks only on a page marked as an FAQ.
			$questions = Blocks::questions( $post, 'FAQPage' === $type );
			if ( $questions ) {
				$node['@type']      = 'FAQPage' === $type ? $type : array( $type, 'FAQPage' );
				$node['mainEntity'] = $questions;
			}
		} elseif ( 'author' === $ctx->kind && $ctx->object ) {
			$node['mainEntity'] = array( '@id' => Author::id( $ctx->object->ID ) );
		}
		return array( $node );
	}
}
