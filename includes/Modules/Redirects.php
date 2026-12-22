<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Database, Module, Plugin, Settings};

defined( 'ABSPATH' ) || exit;

/** Redirect manager, with automatic redirects when an address changes. */
class Redirects extends Module {

	const CODES = array( 301, 302, 307, 308, 410, 451 );

	/** Addresses noted just before a change, as post id => path. */
	private $before = array();

	public function hooks() {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 0 );
		add_action( 'pre_post_update', array( $this, 'remember_post' ) );
		add_action( 'wp_trash_post', array( $this, 'remember_post' ) ); // Before "__trashed" is added to the address.
		add_action( 'post_updated', array( $this, 'post_moved' ), 20, 2 );
		add_action( 'edit_terms', array( $this, 'remember_term' ), 10, 2 );
		add_action( 'edited_term', array( $this, 'term_moved' ), 20, 3 );
		add_action( 'transition_post_status', array( $this, 'status_changed' ), 10, 3 );
		add_action( 'created_term', array( $this, 'term_created' ), 20, 3 );
	}

	/* ---------- Matching ---------- */

	/** "/About/" and "about" are the same source. Query strings are kept if given. */
	public static function normalize( $source ) {
		$source = trim( (string) $source );
		$home   = home_url();
		if ( 0 === stripos( $source, $home ) ) {
			$source = substr( $source, strlen( $home ) );
		} elseif ( preg_match( '#^https?://#i', $source ) ) {
			$source = (string) preg_replace( '#^https?://[^/]+#i', '', $source );
		}
		$parts = explode( '?', explode( '#', $source )[0], 2 );
		$path  = '/' . trim( rawurldecode( $parts[0] ), '/' );
		return mb_substr( mb_strtolower( $path ), 0, 400 ) . ( ! empty( $parts[1] ) ? '?' . mb_substr( $parts[1], 0, 90 ) : '' );
	}

	/**
	 * Find the redirect for a path.
	 *
	 * @return array|null [ id, code, target ]
	 */
	public static function match( $path, $query = '' ) {
		global $wpdb;
		$table = Database::table( 'redirects' );
		$plain = self::normalize( $path );
		$full  = '' !== $query ? self::normalize( $path . '?' . $query ) : $plain;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE enabled = 1 AND ( source_hash IN ( %s, %s ) OR is_regex = 1 ) ORDER BY is_regex ASC, id ASC", md5( $full ), md5( $plain ) ) );

		// Most specific first: exact with query string, exact path, then patterns.
		foreach ( array( $full, $plain ) as $candidate ) {
			foreach ( $rows as $row ) {
				if ( ! $row->is_regex && $row->source === $candidate ) {
					$target = $row->target;
					if ( $candidate === $plain && '' !== $query && $target && ! str_contains( $target, '?' ) ) {
						$target .= '?' . $query; // Keep campaign tags and the like.
					}
					return array( 'id' => (int) $row->id, 'code' => (int) $row->code, 'target' => $target );
				}
			}
		}
		foreach ( $rows as $row ) {
			// Other plugins match without the leading slash, so imported patterns may expect that.
			if ( $row->is_regex && ( @preg_match( self::pattern( $row->source ), $path, $m ) || @preg_match( self::pattern( $row->source ), ltrim( $path, '/' ), $m ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- validated on save.
				$target = preg_replace_callback( '/\$(\d)/', static fn( $g ) => $m[ (int) $g[1] ] ?? '', $row->target );
				// "//evil.com" would leave the site; one slash keeps it local.
				$target = preg_replace( '#^/[/\\\\]+#', '/', $target );
				return array( 'id' => (int) $row->id, 'code' => (int) $row->code, 'target' => $target );
			}
		}
		return null;
	}

	/** Sources of every pattern rule. */
	public static function patterns() {
		global $wpdb;
		return $wpdb->get_col( 'SELECT source FROM ' . Database::table( 'redirects' ) . ' WHERE is_regex = 1' ); // phpcs:ignore WordPress.DB
	}

	private static function pattern( $source ) {
		return '~' . str_replace( '~', '\~', $source ) . '~iu';
	}

	public static function absolute( $target ) {
		return str_starts_with( $target, '/' ) ? home_url( $target ) : $target;
	}

	public function maybe_redirect() {
		if ( is_admin() || is_preview() || is_customize_preview() ) {
			return;
		}
		$path  = Plugin::request_path();
		// Not sanitize_text_field(): it would eat encoded characters. esc_url_raw() cleans the final address.
		$query = isset( $_SERVER['QUERY_STRING'] ) ? preg_replace( '/[^\x21-\x7E]/', '', wp_unslash( $_SERVER['QUERY_STRING'] ) ) : '';
		$found = self::match( $path, $query );
		if ( ! $found ) {
			return;
		}
		global $wpdb;
		$table = Database::table( 'redirects' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE $table SET hits = hits + 1, last_hit = %s WHERE id = %d", current_time( 'mysql', true ), $found['id'] ) );

		if ( $found['code'] >= 400 ) {
			status_header( $found['code'] );
			nocache_headers();
			$GLOBALS['wp_query']->set_404();
			status_header( $found['code'] );
			add_filter( 'pre_handle_404', '__return_true' );
			return; // The theme's not-found page is shown with the right status.
		}
		$url = self::absolute( $found['target'] );
		// A rule that points at the current address would loop forever.
		if ( self::normalize( $url ) === self::normalize( $path ) && wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) && ! str_contains( $url, '?' ) ) {
			return;
		}
		wp_redirect( esc_url_raw( $url ), $found['code'], 'RustSEO' ); // phpcs:ignore WordPress.Security.SafeRedirect -- targets are set by administrators and may be external.
		exit;
	}

	/* ---------- Saving ---------- */

	/**
	 * Add or update a redirect.
	 *
	 * @return int|\WP_Error Row id.
	 */
	public static function save( array $data ) {
		global $wpdb;
		$table  = Database::table( 'redirects' );
		$id     = (int) ( $data['id'] ?? 0 );
		$regex  = ! empty( $data['is_regex'] );
		$code   = (int) ( $data['code'] ?? 301 );
		$code   = in_array( $code, self::CODES, true ) ? $code : 301;
		$source = $regex ? trim( (string) ( $data['source'] ?? '' ) ) : self::normalize( $data['source'] ?? '' );
		$target = $code >= 400 ? '' : trim( (string) ( $data['target'] ?? '' ) );

		if ( '' === trim( (string) ( $data['source'] ?? '' ) ) || ( '/' === $source && ! $regex ) ) {
			return new \WP_Error( 'rustseo_source', __( 'Enter the old address, for example /old-page.', 'rustseo' ), array( 'status' => 400 ) );
		}
		if ( $regex && false === @preg_match( self::pattern( $source ), '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return new \WP_Error( 'rustseo_regex', __( 'That pattern is not valid. Check for an unclosed bracket.', 'rustseo' ), array( 'status' => 400 ) );
		}
		if ( $code < 400 ) {
			if ( '' === $target ) {
				return new \WP_Error( 'rustseo_target', __( 'Enter where visitors should go instead.', 'rustseo' ), array( 'status' => 400 ) );
			}
			if ( 0 === stripos( $target, home_url( '/' ) ) ) {
				$target = substr( $target, strlen( home_url() ) ); // Store local targets as paths, so moving domains is painless.
			}
			// Requiring a fixed host also stops a pattern like "$1" becoming an open redirect.
			if ( ! preg_match( '#^(/(?!/)|https?://[^/$]+(/|$))#i', $target ) ) {
				$target = '/' . ltrim( $target, '/' );
			}
			$target = preg_replace( '/[\r\n]/', '', $target );
			if ( ! $regex && self::normalize( $target ) === $source && str_starts_with( $target, '/' ) ) {
				return new \WP_Error( 'rustseo_loop', __( 'The old and new addresses are the same, so this would loop.', 'rustseo' ), array( 'status' => 400 ) );
			}
			if ( ! $regex && str_starts_with( $target, '/' ) && self::loops( $source, $target, $id ) ) {
				return new \WP_Error( 'rustseo_loop', __( 'Another redirect sends that address back here, so this would loop.', 'rustseo' ), array( 'status' => 400 ) );
			}
		}

		$row = array(
			'source'      => mb_substr( $source, 0, 500 ),
			'source_hash' => $regex ? '' : md5( $source ),
			'target'      => mb_substr( $target, 0, 1000 ),
			'code'        => $code,
			'is_regex'    => (int) $regex,
			'enabled'     => (int) ( $data['enabled'] ?? 1 ),
		);
		if ( ! $id && ! $regex ) {
			// Same source again means "change it", not "add a second one".
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE source_hash = %s AND is_regex = 0", $row['source_hash'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		if ( $id ) {
			$wpdb->update( $table, $row, array( 'id' => $id ) );
			return $id;
		}
		$wpdb->insert( $table, $row + array( 'created' => current_time( 'mysql', true ) ) );
		return (int) $wpdb->insert_id;
	}

	/** Follow existing redirects from $target and see whether they return to $source. */
	private static function loops( $source, $target, $ignore ) {
		global $wpdb;
		$table = Database::table( 'redirects' );
		$next  = $target;
		for ( $i = 0; $i < 10; $i++ ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$next = $wpdb->get_var( $wpdb->prepare( "SELECT target FROM $table WHERE enabled = 1 AND is_regex = 0 AND source_hash = %s AND id <> %d", md5( self::normalize( $next ) ), $ignore ) );
			if ( ! $next || ! str_starts_with( $next, '/' ) ) {
				return false;
			}
			if ( self::normalize( $next ) === $source ) {
				return true;
			}
		}
		return true;
	}

	/** An address moved. Add a redirect, and keep older ones pointing straight at the new place. */
	public static function moved( $old, $new ) {
		global $wpdb;
		$old = self::normalize( $old );
		$new = self::normalize( $new );
		if ( $old === $new || '/' === $old || str_contains( $old, '?' ) || str_contains( $new, '?' ) ) {
			return;
		}
		$table = Database::table( 'redirects' );
		$wpdb->delete( $table, array( 'source_hash' => md5( $new ), 'is_regex' => 0 ) ); // The page lives there now.
		$link = str_ends_with( (string) get_option( 'permalink_structure' ), '/' ) ? trailingslashit( $new ) : $new;
		foreach ( array( $old, trailingslashit( $old ) ) as $target ) {
			$wpdb->update( $table, array( 'target' => $link ), array( 'target' => $target ) );
		}
		self::save( array( 'source' => $old, 'target' => $link, 'code' => 301 ) );
	}

	/* ---------- Watching for changes ---------- */

	public function remember_post( $id ) {
		$post = get_post( $id );
		if ( ! $post || 'publish' !== $post->post_status || ! isset( Plugin::post_types()[ $post->post_type ] ) || ! Settings::get( 'redirect_auto' ) ) {
			return;
		}
		if ( isset( $this->before[ $id ] ) ) {
			return; // The first address seen is the real one.
		}
		$this->before[ $id ] = array( $id => get_permalink( $post ) );
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			// Moving a parent page moves everything beneath it.
			foreach ( array_slice( get_pages( array( 'child_of' => $id, 'post_type' => $post->post_type ) ) ?: array(), 0, 300 ) as $child ) {
				$this->before[ $id ][ $child->ID ] = get_permalink( $child );
			}
		}
	}

	public function post_moved( $id, $post ) {
		$before = $this->before[ $id ] ?? array();
		unset( $this->before[ $id ] );
		if ( 'publish' !== $post->post_status ) {
			return;
		}
		foreach ( $before as $post_id => $old ) {
			clean_post_cache( $post_id );
			$new = get_permalink( $post_id );
			if ( $new && $new !== $old ) {
				self::moved( $old, $new );
			}
		}
	}

	public function remember_term( $term_id, $taxonomy ) {
		if ( Settings::get( 'redirect_auto' ) && isset( Plugin::taxonomies()[ $taxonomy ] ) ) {
			$link = get_term_link( (int) $term_id, $taxonomy );
			if ( is_string( $link ) ) {
				$this->before[ "t$term_id" ] = $link;
			}
		}
	}

	public function term_moved( $term_id, $tt_id, $taxonomy ) {
		$old = $this->before[ "t$term_id" ] ?? '';
		$new = $old ? get_term_link( (int) $term_id, $taxonomy ) : '';
		if ( is_string( $new ) && $new && $new !== $old ) {
			self::moved( $old, $new );
		}
	}

	/**
	 * Something new now lives at this address, so a redirect left from before
	 * would hide it. The rule is switched off, not deleted: the redirects screen
	 * still shows it.
	 */
	private static function make_way( $url ) {
		global $wpdb;
		$path = is_string( $url ) ? self::normalize( $url ) : '/';
		if ( '/' !== $path && ! str_contains( $path, '?' ) ) {
			$wpdb->update( Database::table( 'redirects' ), array( 'enabled' => 0 ), array( 'source_hash' => md5( $path ), 'is_regex' => 0 ) );
		}
	}

	public function term_created( $term_id, $tt_id, $taxonomy ) {
		if ( isset( Plugin::taxonomies()[ $taxonomy ] ) ) {
			self::make_way( get_term_link( (int) $term_id, $taxonomy ) );
		}
	}

	/** Keep a short list of removed pages, so the redirects screen can offer to redirect them. */
	public function status_changed( $new, $old, $post ) {
		if ( ! isset( Plugin::post_types()[ $post->post_type ] ) || $new === $old ) {
			return;
		}
		if ( 'publish' === $new ) {
			self::make_way( get_permalink( $post ) );
		}
		$removed = (array) get_option( 'rustseo_removed', array() );
		if ( 'publish' === $old && 'trash' === $new ) {
			$before               = $this->before[ $post->ID ][ $post->ID ] ?? '';
			$removed[ $post->ID ] = array( 'title' => $post->post_title, 'path' => $before ? self::normalize( $before ) : '/' . $post->post_name );
			update_option( 'rustseo_removed', array_slice( $removed, -20, null, true ), false );
		} elseif ( 'publish' === $new && isset( $removed[ $post->ID ] ) ) {
			unset( $removed[ $post->ID ] );
			update_option( 'rustseo_removed', $removed, false );
		}
	}

	/* ---------- REST ---------- */

	public function routes() {
		$this->route( '/redirects', 'GET', array( $this, 'rest_list' ), 'rustseo_redirects' );
		$this->route( '/redirects', 'POST', array( $this, 'rest_save' ), 'rustseo_redirects' );
		$this->route( '/redirects/delete', 'POST', array( $this, 'rest_delete' ), 'rustseo_redirects' );
		$this->route( '/redirects/import', 'POST', array( $this, 'rest_import' ), 'rustseo_redirects' );
		$this->route( '/redirects/dismiss', 'POST', array( $this, 'rest_dismiss' ), 'rustseo_redirects' );
	}

	public function rest_list( $request ) {
		global $wpdb;
		$table  = Database::table( 'redirects' );
		$search = '%' . $wpdb->esc_like( sanitize_text_field( (string) $request['search'] ) ) . '%';
		$per    = min( 5000, max( 1, (int) ( $request['per_page'] ?: 50 ) ) );
		$offset = ( max( 1, (int) $request['page'] ) - 1 ) * $per;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, source, target, code, is_regex, enabled, hits, last_hit FROM $table WHERE source LIKE %s OR target LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d", $search, $search, $per, $offset ) );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE source LIKE %s OR target LIKE %s", $search, $search ) );
		// phpcs:enable
		$removed = array();
		foreach ( (array) get_option( 'rustseo_removed', array() ) as $id => $item ) {
			if ( is_array( $item ) && ! self::match( $item['path'] ) ) {
				$removed[] = $item + array( 'id' => $id );
			}
		}
		return array( 'rows' => $rows, 'total' => $total, 'removed' => $removed );
	}

	public function rest_save( $request ) {
		$id = self::save( (array) $request->get_json_params() );
		return is_wp_error( $id ) ? $id : array( 'id' => $id );
	}

	public function rest_delete( $request ) {
		global $wpdb;
		foreach ( array_map( 'intval', (array) $request['ids'] ) as $id ) {
			$wpdb->delete( Database::table( 'redirects' ), array( 'id' => $id ) );
		}
		return array( 'ok' => true );
	}

	public function rest_dismiss( $request ) {
		$removed = (array) get_option( 'rustseo_removed', array() );
		unset( $removed[ (int) $request['id'] ] );
		update_option( 'rustseo_removed', $removed, false );
		return array( 'ok' => true );
	}

	/** CSV rows: source, target, code. A header row is skipped. */
	public function rest_import( $request ) {
		$added  = 0;
		$failed = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $request['csv'] ) as $i => $line ) {
			$cols = str_getcsv( $line, ',', '"', '' );
			if ( '' === trim( $line ) || ( 0 === $i && ! preg_match( '#[/^]#', (string) $cols[0] ) ) ) {
				continue;
			}
			$result = self::save( array( 'source' => $cols[0], 'target' => $cols[1] ?? '', 'code' => (int) ( $cols[2] ?? 301 ), 'is_regex' => 'regex' === strtolower( trim( $cols[3] ?? '' ) ) ) );
			if ( is_wp_error( $result ) ) {
				$failed[] = $i + 1;
			} else {
				++$added;
			}
		}
		return compact( 'added', 'failed' );
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'site',
				'title'  => __( 'Redirects', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'redirect_auto', 'type' => 'toggle', 'label' => __( 'Redirect automatically when a page, post or category address changes', 'rustseo' ), 'default' => true ),
				),
			),
		);
	}
}
