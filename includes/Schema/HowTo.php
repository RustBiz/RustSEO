<?php
namespace RustSEO\Schema;

defined( 'ABSPATH' ) || exit;

/** Step-by-step instructions from How-to blocks. */
class HowTo extends Piece {

	public function needed() {
		return 'post' === $this->ctx->kind && (bool) Blocks::howtos( $this->ctx->object );
	}

	public function build() {
		$nodes = array();
		foreach ( Blocks::howtos( $this->ctx->object ) as $i => $guide ) {
			$nodes[] = array(
				'@type'            => 'HowTo',
				'@id'              => $this->url() . '#howto' . ( $i ? '-' . ( $i + 1 ) : '' ),
				'mainEntityOfPage' => $this->ref( '#webpage' ),
				'name'             => $guide['name'] ?: $this->ctx->name(),
				'description'      => $guide['description'] ?? '',
				'totalTime'        => $guide['minutes'] ? 'PT' . $guide['minutes'] . 'M' : '',
				'supply'           => array_map( static fn( $s ) => array( '@type' => 'HowToSupply', 'name' => $s ), $guide['supplies'] ),
				'step'             => array_map( static fn( $s ) => array( '@type' => 'HowToStep', 'name' => $s['name'], 'text' => $s['text'] ?: $s['name'], 'image' => $s['image'] ), $guide['steps'] ),
			);
		}
		return $nodes;
	}
}
