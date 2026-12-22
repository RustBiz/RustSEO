<?php
namespace RustSEO\Indexables;

use RustSEO\Core\{Context, Database, Fields, Variables};

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the indexables table.
 *
 * Rows are a cache of post meta and settings, never the only copy. A row is
 * used while its version matches; otherwise it is rebuilt the next time the
 * page is asked for. So a settings change costs one option write, however
 * large the site is.
 */
final class Repository {

	/** Bump when Builder's output changes shape. */
	const FORMAT = 3;

	/** Context kind => object_type. Kinds missing here are never stored. */
	const TYPES = array( 'home' => 'home', 'post' => 'post', 'term' => 'term', 'author' => 'user', 'archive' => 'archive' );

	private static $current = null;

	/** The year is included because %%year%% may be in any title. */
	public static function version() {
		return self::FORMAT . '.' . get_option( 'rustseo_index_v', '0' ) . '.' . wp_date( 'Y' );
	}

	/** For pages that show today's date: stale tomorrow. */
	private static function today() {
		return self::version() . wp_date( '.md' );
	}

	/** Make every row stale. */
	public static function expire_all() {
		update_option( 'rustseo_index_v', substr( md5( microtime() . wp_rand() ), 0, 12 ), true );
		update_option( 'rustseo_index_t', time(), true ); // Tells the schema feeds when everything changed.
	}

	/** Data for the page being viewed. */
	public static function current() {
		if ( ! did_action( 'template_redirect' ) ) {
			return self::get( Context::current() );
		}
		return self::$current ??= self::get( Context::current() );
	}

	/** @return array|null [ object_type, object_id, object_subtype ] or null if not storable. */
	private static function key( Context $ctx ) {
		$type = self::TYPES[ $ctx->kind ] ?? null;
		if ( ! $type || ( 'home' !== $type && ! $ctx->object ) || $ctx->page_number() > 1 || $ctx->mixed ) {
			return null;
		}
		return match ( $type ) {
			'post'    => 'publish' === $ctx->object->post_status ? array( $type, $ctx->object->ID, $ctx->object->post_type ) : null,
			'term'    => array( $type, $ctx->object->term_id, $ctx->object->taxonomy ),
			'user'    => array( $type, $ctx->object->ID, '' ),
			'archive' => array( $type, 0, $ctx->object->name ),
			default   => array( $type, 0, '' ),
		};
	}

	public static function get( Context $ctx ) {
		global $wpdb;
		$key = self::key( $ctx );
		if ( ! $key ) {
			return Builder::build( $ctx );
		}
		$table = Database::table( 'indexables' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row  = $wpdb->get_row( $wpdb->prepare( "SELECT version, data FROM $table WHERE object_type = %s AND object_id = %d AND object_subtype = %s", ...$key ) );
		$data = $row && in_array( $row->version, array( self::version(), self::today() ), true ) ? json_decode( $row->data, true ) : null;
		return is_array( $data ) ? $data : self::store( $ctx, $key );
	}

	private static function store( Context $ctx, $key ) {
		global $wpdb;
		Variables::$daily = false;
		$data  = Builder::build( $ctx );
		$json  = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$score = static fn( $f ) => '' === $ctx->field( $f ) ? null : (int) $ctx->field( $f );
		if ( $json ) {
			$wpdb->replace(
				Database::table( 'indexables' ),
				array(
					'object_type'    => $key[0],
					'object_id'      => $key[1],
					'object_subtype' => $key[2],
					'url'            => $ctx->url(),
					'url_hash'       => self::hash( $ctx->url() ),
					'noindex'        => (int) $data['robots']['noindex'],
					'cornerstone'    => (int) ( '1' === $ctx->field( 'cornerstone' ) ),
					'score'          => $score( 'score' ),
					'readability'    => $score( 'readability' ),
					'version'        => Variables::$daily ? self::today() : self::version(),
					'updated'        => current_time( 'mysql', true ),
					'data'           => $json,
				)
			);
		}
		return $data;
	}

	/** Copy new scores onto an existing row without rebuilding it. */
	public static function refresh_scores( $type, $id ) {
		global $wpdb;
		$score = static fn( $f ) => '' === Fields::get( $type, $id, $f ) ? null : (int) Fields::get( $type, $id, $f );
		$wpdb->update( Database::table( 'indexables' ), array( 'score' => $score( 'score' ), 'readability' => $score( 'readability' ) ), array( 'object_type' => $type, 'object_id' => (int) $id ) );
	}

	/** Drop one object's row; it comes back on the next visit. */
	public static function forget( $type, $id ) {
		global $wpdb;
		$wpdb->delete( Database::table( 'indexables' ), array( 'object_type' => $type, 'object_id' => (int) $id ) );
	}

	/** Same page, whatever the scheme, trailing slash or (with readable addresses) query string. */
	public static function hash( $url ) {
		$url = preg_replace( '#^https?://#i', '', explode( '#', (string) $url )[0] );
		if ( get_option( 'permalink_structure' ) ) {
			$url = explode( '?', $url )[0];
		}
		return md5( mb_strtolower( untrailingslashit( rawurldecode( $url ) ) ) );
	}

	/** Context for an address on this site, or null. */
	public static function resolve( $url ) {
		global $wpdb;
		$url = (string) $url;
		if ( str_starts_with( $url, '/' ) ) {
			$url = home_url( $url );
		}
		if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return null;
		}
		if ( preg_match( '/[?&](?:p|page_id)=(\d+)/', $url, $m ) ) {
			$post = get_post( (int) $m[1] );
			return $post ? Context::for_post( $post ) : null;
		}
		$table = Database::table( 'indexables' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT object_type, object_id, object_subtype FROM $table WHERE url_hash = %s", self::hash( $url ) ) );
		if ( $row ) {
			$ctx = self::context( $row->object_type, (int) $row->object_id, $row->object_subtype );
			if ( $ctx && self::hash( $ctx->url() ) === self::hash( $url ) ) {
				return $ctx;
			}
		}
		// Not indexed yet, or it has moved since.
		if ( self::hash( $url ) === self::hash( home_url( '/' ) ) ) {
			$front = 'page' === get_option( 'show_on_front' ) ? get_post( get_option( 'page_on_front' ) ) : null;
			return $front ? Context::for_post( $front ) : Context::make( 'home' );
		}
		$id = url_to_postid( $url );
		if ( $id ) {
			return Context::for_post( get_post( $id ) );
		}
		return self::from_rewrite( $url );
	}

	/** Terms, authors and archives: match against WordPress's own address rules. */
	private static function from_rewrite( $url ) {
		global $wp_rewrite;
		$home = trailingslashit( home_url() );
		$path = trim( substr( explode( '?', $url )[0], strlen( $home ) ), '/' );
		foreach ( (array) $wp_rewrite->wp_rewrite_rules() as $rule => $query ) {
			if ( ! preg_match( "#^$rule#", $path, $m ) ) {
				continue;
			}
			parse_str( \WP_MatchesMapRegex::apply( preg_replace( '!^.+\?!', '', $query ), $m ), $vars );
			if ( ! empty( $vars['author_name'] ) ) {
				$user = get_user_by( 'slug', $vars['author_name'] );
				return $user ? Context::make( 'author', $user ) : null;
			}
			foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
				if ( $tax->query_var && ! empty( $vars[ $tax->query_var ] ) ) {
					$term = get_term_by( 'slug', basename( $vars[ $tax->query_var ] ), $tax->name );
					return $term ? Context::make( 'term', $term ) : null;
				}
			}
			if ( ! empty( $vars['post_type'] ) && 1 === count( array_filter( $vars ) ) ) {
				$type = get_post_type_object( $vars['post_type'] );
				return $type && $type->has_archive ? Context::make( 'archive', $type ) : null;
			}
			return null;
		}
		return null;
	}

	/** Turn a stored key back into a context. Null if it no longer exists or isn't public. */
	public static function context( $type, $id, $subtype = '' ) {
		switch ( $type ) {
			case 'home':
				return 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ? null : Context::make( 'home' );
			case 'post':
				$post = get_post( $id );
				return $post && 'publish' === $post->post_status ? Context::for_post( $post ) : null;
			case 'term':
				$term = get_term( $id, $subtype );
				return $term instanceof \WP_Term ? Context::make( 'term', $term ) : null;
			case 'user':
				$user = get_userdata( $id );
				return $user ? Context::make( 'author', $user ) : null;
			case 'archive':
				$object = get_post_type_object( $subtype );
				return $object && $object->has_archive ? Context::make( 'archive', $object ) : null;
		}
		return null;
	}
}
