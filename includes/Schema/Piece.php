<?php
namespace RustSEO\Schema;

use RustSEO\Core\Context;

defined( 'ABSPATH' ) || exit;

/**
 * One part of a page's schema graph: the organization, the article, and so on.
 *
 * TO ADD A PIECE: extend this class and add it to Modules\Schema::PIECES, or
 * from another plugin use the `rustseo_schema_pieces` filter.
 * Empty values are removed later, so build() never needs to check for them.
 */
abstract class Piece {

	public function __construct( protected Context $ctx ) {}

	/** Does this page need the piece? */
	abstract public function needed();

	/** @return array[] One or more schema nodes. */
	abstract public function build();

	/** The page's address, which other ids are built from. */
	protected function url() {
		return $this->ctx->canonical() ?: ( $this->ctx->url() ?: home_url( '/' ) );
	}

	protected function ref( $suffix ) {
		return array( '@id' => $this->url() . $suffix );
	}

	protected static function decode( $text ) {
		return html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}
