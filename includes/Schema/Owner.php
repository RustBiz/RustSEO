<?php
namespace RustSEO\Schema;

use RustSEO\Core\{Context, Settings};
use RustSEO\Modules\{Schema, Social};

defined( 'ABSPATH' ) || exit;

/** Who runs the site: a person or an organization. */
class Owner extends Piece {

	public static function id() {
		return home_url( '/' ) . ( 'person' === Settings::get( 'org_type' ) ? '#person' : '#organization' );
	}

	public function needed() {
		return true;
	}

	/** "12" or "10-50" people. */
	private static function size( $text ) {
		if ( ! preg_match( '/^\D*(\d[\d,]*)(?:\D+(\d[\d,]*))?/', $text, $m ) ) {
			return '';
		}
		$n = array_map( static fn( $x ) => (int) str_replace( ',', '', $x ), array_slice( $m, 1 ) );
		return array( '@type' => 'QuantitativeValue' ) + ( isset( $n[1] ) ? array( 'minValue' => $n[0], 'maxValue' => $n[1] ) : array( 'value' => $n[0] ) );
	}

	public function build() {
		$person = 'person' === Settings::get( 'org_type' );
		$logo   = Settings::get( 'org_logo' ) ? Context::image_data( Settings::get( 'org_logo' ) ) : null;
		$node   = array(
			'@type'  => $person ? 'Person' : 'Organization',
			'@id'    => self::id(),
			'name'   => Settings::get( 'org_name' ) ?: self::decode( get_bloginfo( 'name' ) ),
			'alternateName' => Settings::get( 'org_alt_name' ),
			'url'    => home_url( '/' ),
			'sameAs' => Social::profiles(),
		);
		$node[ $person ? 'image' : 'logo' ] = $logo ? array( '@type' => 'ImageObject', '@id' => home_url( '/#logo' ), 'url' => $logo['url'], 'width' => $logo['width'], 'height' => $logo['height'] ) : '';
		if ( ! $person ) {
			$node['legalName'] = Settings::get( 'org_legal' );
			$node['image']     = $logo ? array( '@id' => home_url( '/#logo' ) ) : '';
			foreach ( Schema::ORG_FACTS as $id => $fact ) {
				$node[ $fact[0] ] = Settings::get( $id );
			}
			$node['numberOfEmployees'] = self::size( (string) $node['numberOfEmployees'] );
			foreach ( Schema::ORG_POLICIES as $id => $policy ) {
				$page = (int) ( ( (array) Settings::get( $id ) )[0] ?? 0 );
				$page = $page ? get_post( $page ) : null; // get_post( 0 ) would be whatever post is current.
				$node[ $policy[0] ] = $page && 'publish' === $page->post_status ? get_permalink( $page ) : '';
			}
		}
		/** The Local SEO add-on enriches this node. */
		return array( apply_filters( 'rustseo_schema_owner', $node ) );
	}
}
