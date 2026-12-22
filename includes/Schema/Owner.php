<?php
namespace RustSEO\Schema;

use RustSEO\Core\{Context, Settings};
use RustSEO\Modules\Social;

defined( 'ABSPATH' ) || exit;

/** Who runs the site: a person or an organization. */
class Owner extends Piece {

	public static function id() {
		return home_url( '/' ) . ( 'person' === Settings::get( 'org_type' ) ? '#person' : '#organization' );
	}

	public function needed() {
		return true;
	}

	public function build() {
		$person = 'person' === Settings::get( 'org_type' );
		$logo   = Settings::get( 'org_logo' ) ? Context::image_data( Settings::get( 'org_logo' ) ) : null;
		$node   = array(
			'@type'  => $person ? 'Person' : 'Organization',
			'@id'    => self::id(),
			'name'   => Settings::get( 'org_name' ) ?: self::decode( get_bloginfo( 'name' ) ),
			'url'    => home_url( '/' ),
			'sameAs' => Social::profiles(),
		);
		$node[ $person ? 'image' : 'logo' ] = $logo ? array( '@type' => 'ImageObject', '@id' => home_url( '/#logo' ), 'url' => $logo['url'], 'width' => $logo['width'], 'height' => $logo['height'] ) : '';
		if ( ! $person ) {
			$node['legalName'] = Settings::get( 'org_legal' );
		}
		/** The Local SEO add-on enriches this node. */
		return array( apply_filters( 'rustseo_schema_owner', $node ) );
	}
}
