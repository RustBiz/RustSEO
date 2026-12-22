<?php
namespace RustSEO\Schema;

use RustSEO\Modules\Breadcrumbs;

defined( 'ABSPATH' ) || exit;

class Breadcrumb extends Piece {

	public function needed() {
		return count( Breadcrumbs::trail( $this->ctx ) ) > 1;
	}

	public function build() {
		$trail = Breadcrumbs::trail( $this->ctx );
		$items = array();
		foreach ( $trail as $i => $crumb ) {
			// The last one is this page, which needs no link.
			$items[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $crumb['name'], 'item' => $i < count( $trail ) - 1 ? $crumb['url'] : '' );
		}
		return array( array( '@type' => 'BreadcrumbList', '@id' => $this->url() . '#breadcrumb', 'itemListElement' => $items ) );
	}
}
