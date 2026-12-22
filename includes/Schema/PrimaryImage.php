<?php
namespace RustSEO\Schema;

defined( 'ABSPATH' ) || exit;

class PrimaryImage extends Piece {

	public function needed() {
		return (bool) $this->ctx->image();
	}

	public function build() {
		$image = $this->ctx->image();
		return array( array( '@type' => 'ImageObject', '@id' => $this->url() . '#primaryimage', 'url' => $image['url'], 'contentUrl' => $image['url'], 'width' => $image['width'], 'height' => $image['height'], 'caption' => $image['alt'], 'inLanguage' => $image['alt'] ? get_bloginfo( 'language' ) : '' ) );
	}
}
