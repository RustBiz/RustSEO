<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Module, Plugin};

defined( 'ABSPATH' ) || exit;

/** Switches for the add-ons in includes/Addons/. An add-on that is off is never loaded. */
class Addons extends Module {

	public function settings() {
		$text = array(
			'local' => array( __( 'Local business', 'rustseo' ), __( 'Addresses, opening hours, several locations and a store finder.', 'rustseo' ) ),
			'woo'   => array( __( 'WooCommerce', 'rustseo' ), __( 'Tidier product schema, prices on share cards, and price, SKU and brand tags.', 'rustseo' ) ),
			'video' => array( __( 'Video', 'rustseo' ), __( 'Video schema and a video sitemap for YouTube, Vimeo and your own files.', 'rustseo' ) ),
			'news'  => array( __( 'News', 'rustseo' ), __( 'A Google News sitemap and news article schema.', 'rustseo' ) ),
		);
		$fields = array();
		foreach ( array_keys( Plugin::ADDONS ) as $id ) {
			$fields[] = array( 'id' => "addon_$id", 'type' => 'toggle', 'label' => $text[ $id ][0] ?? $id, 'help' => $text[ $id ][1] ?? '' );
		}
		return array( array( 'tab' => 'addons', 'title' => __( 'Add-ons', 'rustseo' ), 'desc' => __( 'All included. Turn on only what this site needs.', 'rustseo' ), 'fields' => $fields ) );
	}
}
