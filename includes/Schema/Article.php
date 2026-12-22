<?php
namespace RustSEO\Schema;

use RustSEO\Core\Text;
use RustSEO\Modules\Schema;

defined( 'ABSPATH' ) || exit;

class Article extends Piece {

	public function needed() {
		return 'post' === $this->ctx->kind && ! $this->ctx->is_front() && 'None' !== Schema::article_type( $this->ctx );
	}

	public function build() {
		$post  = $this->ctx->object;
		$names = static function ( $tax ) use ( $post ) {
			$terms = get_the_terms( $post, $tax );
			return is_array( $terms ) ? array_map( array( self::class, 'decode' ), wp_list_pluck( $terms, 'name' ) ) : array();
		};
		return array(
			array(
				'@type'            => Schema::article_type( $this->ctx ),
				'@id'              => $this->url() . '#article',
				'isPartOf'         => $this->ref( '#webpage' ),
				'mainEntityOfPage' => $this->ref( '#webpage' ),
				'headline'         => $this->ctx->name(),
				'description'      => $this->ctx->description(),
				'datePublished'    => get_post_time( DATE_W3C, true, $post ),
				'dateModified'     => get_post_modified_time( DATE_W3C, true, $post ),
				'author'           => array( '@id' => Author::id( $post->post_author ), 'name' => get_the_author_meta( 'display_name', $post->post_author ) ),
				'publisher'        => array( '@id' => Owner::id() ),
				'image'            => $this->ctx->image() ? $this->ref( '#primaryimage' ) : '',
				'articleSection'   => $names( 'category' ),
				'keywords'         => $names( 'post_tag' ),
				'wordCount'        => '' !== $post->post_password ? '' : count( preg_split( '/\s+/u', Text::plain( $post->post_content ), -1, PREG_SPLIT_NO_EMPTY ) ),
				'inLanguage'       => get_bloginfo( 'language' ),
			),
		);
	}
}
