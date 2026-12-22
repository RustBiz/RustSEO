<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Database, Fields, Module, Plugin, Source, Text};

defined( 'ABSPATH' ) || exit;

/**
 * Knows which page links to which. Powers link counts, orphaned pages and
 * link suggestions in the editor.
 *
 * Each published post also stores its most telling words in `_rustseo_words`;
 * suggestions compare those against the text being written.
 */
class Links extends Module {

	const WORDS = '_rustseo_words';

	public function hooks() {
		add_action( 'save_post', array( $this, 'on_save' ), 30, 2 );
		add_action( 'deleted_post', array( $this, 'forget' ) );
		add_action( 'trashed_post', array( $this, 'forget' ) );
	}

	public function on_save( $id, $post ) {
		if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ! isset( Plugin::post_types()[ $post->post_type ] ) ) {
			return;
		}
		if ( 'publish' === $post->post_status ) {
			self::index( $post );
			self::adopt( $post );
		} else {
			$this->forget( $id );
		}
	}

	/** Links written before this page existed can now be matched to it. */
	private static function adopt( $post ) {
		global $wpdb;
		$table = Database::table( 'links' );
		$slug  = '%' . $wpdb->esc_like( $post->post_name ) . '%';
		$rows  = '' === $post->post_name ? array() : $wpdb->get_results( $wpdb->prepare( "SELECT id, url FROM $table WHERE target_id = 0 AND type = 'internal' AND post_id <> %d AND url LIKE %s LIMIT 200", $post->ID, $slug ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $rows as $row ) {
			if ( url_to_postid( self::absolute( $row->url ) ) === $post->ID ) {
				$wpdb->update( $table, array( 'target_id' => $post->ID ), array( 'id' => $row->id ) );
			}
		}
	}

	/** A link as a full address. Handles "/page", "page" and "//site/page". */
	private static function absolute( $url ) {
		if ( str_starts_with( $url, '//' ) ) {
			return 'https:' . $url;
		}
		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}
		$origin = preg_replace( '#^(https?://[^/]+).*$#', '$1', home_url() );
		return str_starts_with( $url, '/' ) ? $origin . $url : home_url( '/' . $url );
	}

	/** www.example.com and example.com are the same site. */
	private static function host( $url ) {
		return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
	}

	public function forget( $id ) {
		global $wpdb;
		$wpdb->delete( Database::table( 'links' ), array( 'post_id' => $id ) );
		delete_post_meta( $id, self::WORDS );
	}

	/** Published posts not read yet. Until this is 0, orphan counts can't be trusted. */
	public static function unread() {
		global $wpdb;
		$types = "'" . implode( "','", array_map( 'esc_sql', array_keys( Plugin::post_types() ) ) ) . "'";
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN ($types) AND m.meta_id IS NULL", self::WORDS ) ); // phpcs:ignore WordPress.DB -- escaped type names.
	}

	/** Record a post's links and telling words. */
	public static function index( $post, $html = null ) {
		$html ??= $post->post_content . Source::extra( $post );
		global $wpdb;
		$table = Database::table( 'links' );
		$wpdb->delete( $table, array( 'post_id' => $post->ID ) );
		$home = self::host( home_url() );
		$seen = array();
		preg_match_all( '/<a\s[^>]*href=["\']([^"\'#][^"\']*)["\']/i', $html, $m );
		foreach ( $m[1] as $url ) {
			$url = html_entity_decode( $url );
			if ( isset( $seen[ $url ] ) || preg_match( '/^(mailto|tel|sms|javascript|data):/i', $url ) ) {
				continue;
			}
			$seen[ $url ] = true;
			$full         = self::absolute( $url );
			$internal     = self::host( $full ) === $home;
			$target       = $internal ? url_to_postid( $full ) : 0;
			if ( $target === $post->ID ) {
				continue;
			}
			$wpdb->insert( $table, array( 'post_id' => $post->ID, 'target_id' => $target, 'type' => $internal ? 'internal' : 'external', 'url' => mb_substr( $url, 0, 500 ) ) );
		}

		$stems = Text::stems( Text::plain( $html ) );
		foreach ( Text::stems( $post->post_title . ' ' . Fields::get( 'post', $post->ID, 'focus' ) ) as $stem => $n ) {
			$stems[ $stem ] = ( $stems[ $stem ] ?? 0 ) + 8 * $n; // The title says most about the topic.
		}
		arsort( $stems );
		update_post_meta( $post->ID, self::WORDS, array_slice( $stems, 0, 25, true ) );
	}

	/** Links pointing at each post: id => count. */
	public static function inbound( array $ids ) {
		global $wpdb;
		$ids = array_map( 'intval', $ids );
		if ( ! $ids ) {
			return array();
		}
		$table = Database::table( 'links' );
		$rows  = $wpdb->get_results( "SELECT target_id, COUNT( DISTINCT post_id ) AS n FROM $table WHERE target_id IN (" . implode( ',', $ids ) . ') GROUP BY target_id' ); // phpcs:ignore WordPress.DB -- integers only.
		return array_map( 'intval', wp_list_pluck( $rows, 'n', 'target_id' ) ) + array_fill_keys( $ids, 0 );
	}

	/** Published posts nothing links to. The homepage and blog page don't count. */
	public static function orphans( $limit = 100, $count = false ) {
		global $wpdb;
		$table = Database::table( 'links' );
		$types = "'" . implode( "','", array_map( 'esc_sql', array_keys( Plugin::post_types() ) ) ) . "'";
		$skip  = (int) get_option( 'page_on_front' ) . ',' . (int) get_option( 'page_for_posts' );
		$where = "FROM $wpdb->posts p WHERE p.post_status = 'publish' AND p.post_type IN ($types) AND p.ID NOT IN ($skip) AND NOT EXISTS ( SELECT 1 FROM $table l WHERE l.target_id = p.ID )";
		// phpcs:disable WordPress.DB
		if ( $count ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) $where" );
		}
		return array_map( 'intval', $wpdb->get_col( "SELECT p.ID $where ORDER BY p.post_date DESC LIMIT " . (int) $limit ) );
		// phpcs:enable
	}

	/**
	 * Pages worth linking to from some text.
	 * Shared words count for more when few other pages use them.
	 */
	public static function suggest( $post_id, $text, $limit = 8 ) {
		$words = Text::stems( $text );
		arsort( $words );
		$words = array_slice( $words, 0, 40, true );
		if ( ! $words ) {
			return array();
		}
		$ids = get_posts( array( 'post_type' => array_keys( Plugin::post_types() ), 'post_status' => 'publish', 'posts_per_page' => 2000, 'fields' => 'ids', 'meta_key' => self::WORDS, 'exclude' => array( $post_id ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		update_meta_cache( 'post', $ids );

		$sets = array();
		$used = array();
		foreach ( $ids as $id ) {
			$sets[ $id ] = (array) get_post_meta( $id, self::WORDS, true );
			foreach ( $sets[ $id ] as $stem => $_ ) {
				$used[ $stem ] = ( $used[ $stem ] ?? 0 ) + 1;
			}
		}
		$scores = array();
		foreach ( $sets as $id => $set ) {
			$score = 0;
			$total = array_sum( $set ) ?: 1;
			foreach ( array_intersect_key( $set, $words ) as $stem => $n ) {
				$score += ( $n / $total ) * log( 1 + ( count( $ids ) + 1 ) / $used[ $stem ] ) * min( 3, $words[ $stem ] );
			}
			if ( $score > 0 ) {
				$scores[ $id ] = $score * ( '1' === Fields::get( 'post', $id, 'cornerstone' ) ? 1.5 : 1 );
			}
		}
		arsort( $scores );
		// Weak matches are noise, so drop anything far below the best one.
		$floor  = $scores ? reset( $scores ) * 0.2 : 0;
		$scores = array_slice( array_filter( $scores, static fn( $s ) => $s >= $floor ), 0, $limit, true );
		$in     = self::inbound( array_keys( $scores ) );
		$out    = array();
		foreach ( $scores as $id => $_ ) {
			$out[] = array( 'id' => $id, 'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'url' => get_permalink( $id ), 'cornerstone' => '1' === Fields::get( 'post', $id, 'cornerstone' ), 'inbound' => $in[ $id ] );
		}
		return $out;
	}

	public function routes() {
		$this->route(
			'/links/suggest',
			'POST',
			static fn( $r ) => self::suggest( (int) $r['post_id'], mb_substr( Text::plain( $r['text'] ), 0, 60000 ) ),
			'edit_posts'
		);
		$this->route( '/links/orphans', 'GET', array( $this, 'rest_orphans' ), 'edit_others_posts' );
	}

	public function rest_orphans() {
		$out = array();
		foreach ( self::orphans() as $id ) {
			$words = (array) get_post_meta( $id, self::WORDS, true );
			// Suggest pages that could link here: the ones most like it.
			$out[] = array(
				'id'    => $id,
				'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ?: __( '(no title)', 'rustseo' ),
				'url'   => get_permalink( $id ),
				'edit'  => get_edit_post_link( $id, 'raw' ),
				'from'  => count( $out ) < 25 && $words ? array_map( static fn( $s ) => $s + array( 'edit' => get_edit_post_link( $s['id'], 'raw' ) ), self::suggest( $id, get_the_title( $id ) . ' ' . Source::html( get_post( $id ) ), 3 ) ) : array(),
			);
		}
		return array( 'rows' => $out, 'total' => self::orphans( 0, true ), 'unread' => self::unread() );
	}
}
