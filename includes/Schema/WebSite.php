<?php
namespace RustSEO\Schema;

use RustSEO\Core\Settings;

defined( 'ABSPATH' ) || exit;

class WebSite extends Piece {

	public function needed() {
		return true;
	}

	public function build() {
		return array(
			array(
				'@type'       => 'WebSite',
				'@id'         => home_url( '/' ) . '#website',
				'url'         => home_url( '/' ),
				'name'        => Settings::get( 'site_name' ) ?: ( Settings::get( 'org_name' ) ?: self::decode( get_bloginfo( 'name' ) ) ),
				'alternateName' => Settings::get( 'site_alt_name' ),
				'description' => self::decode( get_bloginfo( 'description' ) ),
				'publisher'   => array( '@id' => Owner::id() ),
				'inLanguage'  => get_bloginfo( 'language' ),
			),
		);
	}
}
