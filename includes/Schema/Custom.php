<?php
namespace RustSEO\Schema;

defined( 'ABSPATH' ) || exit;

/** Hand-written JSON-LD from the editor: one node, a list, or a full graph. */
class Custom extends Piece {

	public function needed() {
		return '' !== $this->ctx->field( 'schema_custom' );
	}

	public function build() {
		$data = json_decode( $this->ctx->field( 'schema_custom' ), true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$nodes = $data['@graph'] ?? ( array_is_list( $data ) ? $data : array( $data ) );
		$nodes = array_filter( (array) $nodes, 'is_array' );
		return array_map( static function ( $node ) {
			unset( $node['@context'] );
			return $node;
		}, $nodes );
	}
}
