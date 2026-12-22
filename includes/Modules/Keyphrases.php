<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Database, Fields, Module, Plugin};

defined( 'ABSPATH' ) || exit;

/** Which page targets which keyphrase, so two pages don't compete by accident. */
class Keyphrases extends Module {

	/** One main keyphrase plus up to five related ones. */
	const MAX = 6;

	public function hooks() {
		add_action( 'rustseo_fields_saved', static function ( $kind, $id ) {
			if ( 'post' === $kind ) {
				self::sync( $id );
			}
		}, 10, 2 );
		add_action( 'transition_post_status', static fn( $new, $old, $post ) => $new !== $old && self::sync( $post->ID ), 20, 3 );
		add_action( 'deleted_post', array( self::class, 'forget' ) );
	}

	/** "Raising  Hens" and "raising hens" are the same keyphrase. */
	private static function normalize( $phrase ) {
		return mb_substr( mb_strtolower( trim( preg_replace( '/\s+/u', ' ', str_replace( array( '"', "\u{201C}", "\u{201D}" ), '', $phrase ) ) ) ), 0, 190 );
	}

	public static function forget( $id ) {
		global $wpdb;
		$wpdb->delete( Database::table( 'keyphrases' ), array( 'object_type' => 'post', 'object_id' => $id ) );
	}

	/** Copy a post's keyphrases into the table. Only published posts count. */
	public static function sync( $id ) {
		global $wpdb;
		self::forget( $id );
		$post = get_post( $id );
		if ( ! $post || 'publish' !== $post->post_status || ! isset( Plugin::post_types()[ $post->post_type ] ) ) {
			return;
		}
		$phrases = array_unique( array_filter( array_map( array( self::class, 'normalize' ), explode( ',', Fields::get( 'post', $id, 'focus' ) ) ) ) );
		foreach ( array_slice( array_values( $phrases ), 0, self::MAX ) as $i => $phrase ) {
			$wpdb->insert( Database::table( 'keyphrases' ), array( 'object_type' => 'post', 'object_id' => $id, 'phrase' => $phrase, 'is_main' => (int) ( 0 === $i ) ) );
		}
	}

	/** Other posts whose main keyphrase is the same. */
	public static function rivals( $focus, $not_id ) {
		global $wpdb;
		$phrase = self::normalize( explode( ',', (string) $focus )[0] );
		if ( '' === $phrase ) {
			return array();
		}
		$table = Database::table( 'keyphrases' );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT object_id FROM $table WHERE phrase = %s AND is_main = 1 AND object_type = 'post' AND object_id <> %d ORDER BY object_id LIMIT 3", $phrase, $not_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map(
			static fn( $id ) => array( 'id' => (int) $id, 'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'edit' => (string) get_edit_post_link( $id, 'raw' ) ),
			$ids
		);
	}

	public function routes() {
		$this->route( '/keyphrase', 'GET', static fn( $r ) => self::rivals( $r['focus'], (int) $r['id'] ), 'edit_posts' );
	}
}
