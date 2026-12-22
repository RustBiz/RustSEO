<?php
namespace RustSEO\Schema;

use RustSEO\Core\Settings;
use RustSEO\Modules\Authors;

defined( 'ABSPATH' ) || exit;

/** The writer, with the experience and credentials from their profile. */
class Author extends Piece {

	public static function id( $user_id ) {
		return home_url( '/#/author/' ) . (int) $user_id;
	}

	private function user_id() {
		if ( 'author' === $this->ctx->kind && $this->ctx->object ) {
			return $this->ctx->object->ID;
		}
		return ( new Article( $this->ctx ) )->needed() ? (int) $this->ctx->object->post_author : 0;
	}

	public function needed() {
		return $this->user_id() > 0;
	}

	public function build() {
		return array( self::node( $this->user_id() ) );
	}

	public static function node( $id ) {
		$links      = preg_split( '/\s+/', get_the_author_meta( 'user_url', $id ) . ' ' . Authors::get( $id, 'links' ), -1, PREG_SPLIT_NO_EMPTY );
		$avatar     = get_option( 'show_avatars' ) ? get_avatar_data( $id, array( 'size' => 500, 'default' => '404' ) ) : array();
		$credential = Authors::get( $id, 'credential' );
		return array(
			'@type'         => 'Person',
			'@id'           => self::id( $id ),
			'name'          => get_the_author_meta( 'display_name', $id ),
			'url'           => Settings::get( 'author_noindex' ) || Settings::get( 'author_off' ) ? '' : get_author_posts_url( $id ),
			'description'   => wp_strip_all_tags( get_the_author_meta( 'description', $id ) ),
			'image'         => ! empty( $avatar['found_avatar'] ) && $avatar['url'] ? array( '@type' => 'ImageObject', 'url' => $avatar['url'], 'caption' => get_the_author_meta( 'display_name', $id ) ) : '',
			'jobTitle'      => Authors::get( $id, 'job' ),
			'knowsAbout'    => array_values( array_filter( array_map( 'trim', explode( ',', Authors::get( $id, 'knows' ) ) ) ) ),
			'hasCredential' => $credential ? array( '@type' => 'EducationalOccupationalCredential', 'name' => $credential ) : '',
			'worksFor'      => Authors::get( $id, 'job' ) && 'person' !== Settings::get( 'org_type' ) ? array( '@id' => Owner::id() ) : '',
			'sameAs'        => array_values( array_unique( $links ) ),
		);
	}
}
