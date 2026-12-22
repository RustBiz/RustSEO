<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Fields, Module, Plugin, Settings};

defined( 'ABSPATH' ) || exit;

/**
 * XML sitemaps at /sitemap_index.xml, with images.
 *
 * Addresses are matched directly from the request rather than through rewrite
 * rules, so there is never a "save your permalinks" step.
 */
class Sitemaps extends Module {

	const PER_PAGE = 1000;

	public function hooks() {
		// Any content change makes every cached sitemap stale.
		foreach ( array( 'save_post', 'deleted_post', 'edited_term', 'created_term', 'delete_term', 'rustseo_settings_saved', 'rustseo_fields_saved', 'permalink_structure_changed' ) as $hook ) {
			add_action( $hook, array( $this, 'expire' ), 99, 0 );
		}
	}

	public function front_hooks() {
		// Settings can't be read yet: post types and translations load on init.
		add_filter( 'wp_sitemaps_enabled', static fn( $on ) => Settings::get( 'sitemap_on' ) ? false : $on );
		add_action( 'wp_loaded', array( $this, 'serve' ), 20 );
	}

	public static function url( $name = 'sitemap_index' ) {
		return home_url( "/$name.xml" );
	}

	public function expire() {
		update_option( 'rustseo_sitemap_v', time() . wp_rand( 1000, 9999 ), true );
	}

	public function serve() {
		if ( ! Settings::get( 'sitemap_on' ) ) {
			return;
		}
		$path = Plugin::request_path();
		if ( ! preg_match( '#^/(?:(wp-sitemap|sitemaps?)|(sitemap_index)|rustseo-(sitemap)|([\w-]+)-sitemap(\d*))\.(xml|xsl)$#', $path, $m ) ) {
			return;
		}
		if ( 'xsl' === $m[6] ) {
			if ( ! empty( $m[3] ) ) {
				$this->send( self::stylesheet(), 'text/xsl' );
			}
			return;
		}
		if ( ! empty( $m[1] ) ) {
			wp_safe_redirect( self::url(), 301, 'RustSEO' );
			exit;
		}
		if ( ! empty( $m[2] ) ) {
			$this->send( $this->cached( 'index', fn() => $this->index() ) );
		}
		$page = max( 1, (int) ( $m[5] ?? 1 ) );
		$body = $this->cached( "{$m[4]}_$page", fn() => $this->urlset( $m[4], $page ) );
		if ( $body ) {
			$this->send( $body );
		}
		// Unknown or empty sitemap: fall through to a normal 404.
	}

	private function send( $body, $type = 'application/xml' ) {
		status_header( 200 );
		header( "Content-Type: $type; charset=UTF-8" );
		header( 'X-Robots-Tag: noindex, follow' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped while building.
		exit;
	}

	private function cached( $key, $build ) {
		$key  = 'rustseo_map_' . md5( $key . get_option( 'rustseo_sitemap_v', '0' ) );
		$body = get_transient( $key );
		if ( false === $body ) {
			$body = $build();
			set_transient( $key, $body, HOUR_IN_SECONDS );
		}
		return $body;
	}

	/** Post types that may be listed. Also used by the schema feeds. */
	public static function post_types() {
		return array_filter( array_keys( Plugin::post_types() ), static fn( $t ) => ! Settings::get( "pt_{$t}_noindex" ) && ! in_array( $t, (array) Settings::get( 'sitemap_skip' ), true ) );
	}

	private function taxonomies() {
		return array_filter( array_keys( Plugin::taxonomies() ), static fn( $t ) => ! Settings::get( "tax_{$t}_noindex" ) && ! in_array( $t, (array) Settings::get( 'sitemap_skip' ), true ) );
	}

	/** Start of any sitemap file. Add-ons use it too. */
	public static function header( $root ) {
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<?xml-stylesheet type="text/xsl" href="' . esc_url( home_url( '/rustseo-sitemap.xsl' ) ) . '"?>' . "\n" . $root . "\n";
	}

	private function index() {
		$items = array();
		foreach ( self::post_types() as $type ) {
			$count = self::count( $type );
			for ( $i = 1; $i <= ceil( $count / self::PER_PAGE ); $i++ ) {
				$items[] = array( $type . '-sitemap' . ( $i > 1 ? $i : '' ), get_lastpostmodified( 'gmt', $type ) );
			}
		}
		foreach ( $this->taxonomies() as $tax ) {
			$count = (int) wp_count_terms( array( 'taxonomy' => $tax, 'hide_empty' => true ) );
			for ( $i = 1; $i <= ceil( $count / self::PER_PAGE ); $i++ ) {
				$items[] = array( $tax . '-sitemap' . ( $i > 1 ? $i : '' ), get_lastpostmodified( 'gmt' ) );
			}
		}
		if ( self::authors() ) {
			$items[] = array( 'author-sitemap', get_lastpostmodified( 'gmt', 'post' ) );
		}
		$xml = self::header( '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' );
		foreach ( apply_filters( 'rustseo_sitemap_index', $items ) as $item ) {
			$xml .= '<sitemap><loc>' . esc_url( self::url( $item[0] ) ) . '</loc>' . self::lastmod( $item[1] ) . "</sitemap>\n";
		}
		return $xml . '</sitemapindex>';
	}

	private static function lastmod( $gmt ) {
		$time = $gmt && ! str_starts_with( $gmt, '0000' ) ? strtotime( $gmt . ' UTC' ) : 0;
		return $time ? '<lastmod>' . gmdate( DATE_W3C, $time ) . '</lastmod>' : '';
	}

	private static function authors() {
		return ! Settings::get( 'author_noindex' ) && ! Settings::get( 'author_off' );
	}

	/** When each term's or author's newest change was: id => date. */
	private static function newest( $kind, array $ids ) {
		global $wpdb;
		$ids = implode( ',', array_map( 'intval', $ids ) ) ?: '0';
		// phpcs:disable WordPress.DB -- integers only.
		$rows = 'term' === $kind
			? $wpdb->get_results( "SELECT tt.term_id AS id, MAX( p.post_modified_gmt ) AS newest FROM $wpdb->term_taxonomy tt JOIN $wpdb->term_relationships r ON r.term_taxonomy_id = tt.term_taxonomy_id JOIN $wpdb->posts p ON p.ID = r.object_id AND p.post_status = 'publish' WHERE tt.term_id IN ($ids) GROUP BY tt.term_id" )
			: $wpdb->get_results( "SELECT post_author AS id, MAX( post_modified_gmt ) AS newest FROM $wpdb->posts WHERE post_status = 'publish' AND post_type = 'post' AND post_author IN ($ids) GROUP BY post_author" );
		// phpcs:enable
		return wp_list_pluck( $rows, 'newest', 'id' );
	}

	/** Address of a type's archive, unless a real page stands in for it, as WooCommerce's shop page does. */
	private static function archive( $type ) {
		$link = Settings::get( "archive_{$type}_noindex" ) || 'post' === $type ? '' : (string) get_post_type_archive_link( $type );
		return $link && ! url_to_postid( $link ) ? $link : '';
	}

	public static function count( $type ) {
		return self::post_query( $type, 1, self::PER_PAGE, true );
	}

	public static function posts( $type, $page, $per_page = self::PER_PAGE ) {
		return self::post_query( $type, $page, $per_page );
	}

	/** Published, indexable, not password protected. Returns posts, or a count. */
	private static function post_query( $type, $page, $per_page, $count = false ) {
		global $wpdb;
		$where = $wpdb->prepare(
			"FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = %s
			WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_password = '' AND ( m.meta_value IS NULL OR m.meta_value <> '1' )",
			Fields::PREFIX . 'noindex',
			$type
		);
		// phpcs:disable WordPress.DB -- table names only; values are prepared above.
		if ( $count ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) $where" );
		}
		$ids = $wpdb->get_col( "SELECT p.ID $where ORDER BY p.post_modified_gmt DESC, p.ID DESC" . $wpdb->prepare( ' LIMIT %d OFFSET %d', $per_page, ( $page - 1 ) * $per_page ) );
		// phpcs:enable
		// Load them in one go and keep our order. Ordering a thousand ids in SQL is slow, and SQLite refuses.
		_prime_post_caches( $ids, true, true );
		return array_values( array_filter( array_map( 'get_post', $ids ) ) );
	}

	private function urlset( $name, $page ) {
		$rows = array();
		if ( in_array( $name, self::post_types(), true ) ) {
			if ( 'page' === $name && 1 === $page && 'page' !== get_option( 'show_on_front' ) ) {
				$rows[] = array( 'loc' => home_url( '/' ), 'mod' => get_lastpostmodified( 'gmt' ) );
			}
			if ( 1 === $page && self::archive( $name ) ) {
				$rows[] = array( 'loc' => self::archive( $name ), 'mod' => get_lastpostmodified( 'gmt', $name ) );
			}
			foreach ( self::posts( $name, $page ) as $post ) {
				$url       = get_permalink( $post );
				if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
					continue; // Some plugins point a post at another site.
				}
				$canonical = Fields::get( 'post', $post->ID, 'canonical' );
				if ( $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $url ) ) {
					continue; // Points elsewhere, so it does not belong here.
				}
				$rows[] = array( 'loc' => $url, 'mod' => $post->post_modified_gmt, 'images' => Settings::get( 'sitemap_images' ) ? $this->images( $post ) : array() );
			}
		} elseif ( in_array( $name, $this->taxonomies(), true ) ) {
			$terms = get_terms( array( 'taxonomy' => $name, 'hide_empty' => true, 'number' => self::PER_PAGE, 'offset' => ( $page - 1 ) * self::PER_PAGE ) );
			$terms  = is_array( $terms ) ? $terms : array();
			$newest = self::newest( 'term', wp_list_pluck( $terms, 'term_id' ) );
			foreach ( $terms as $term ) {
				$url = get_term_link( $term );
				if ( is_string( $url ) && '1' !== Fields::get( 'term', $term->term_id, 'noindex' ) ) {
					$rows[] = array( 'loc' => $url, 'mod' => $newest[ $term->term_id ] ?? '' );
				}
			}
		} elseif ( 'author' === $name && 1 === $page && self::authors() ) {
			$users  = get_users( array( 'has_published_posts' => array( 'post' ), 'number' => self::PER_PAGE, 'fields' => array( 'ID' ) ) );
			$newest = self::newest( 'author', wp_list_pluck( $users, 'ID' ) );
			foreach ( $users as $user ) {
				$rows[] = array( 'loc' => get_author_posts_url( $user->ID ), 'mod' => $newest[ $user->ID ] ?? '' );
			}
		}
		$rows = apply_filters( 'rustseo_sitemap_urls', $rows, $name, $page );
		if ( ! $rows ) {
			/** Add-ons return whole sitemaps of their own here, such as news-sitemap.xml. */
			return (string) apply_filters( 'rustseo_sitemap_xml', '', $name, $page );
		}
		$xml = self::header( '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' );
		foreach ( $rows as $row ) {
			$xml .= '<url><loc>' . esc_url( $row['loc'] ) . '</loc>' . self::lastmod( $row['mod'] ?? '' );
			foreach ( $row['images'] ?? array() as $image ) {
				$xml .= '<image:image><image:loc>' . esc_url( $image ) . '</image:loc></image:image>';
			}
			$xml .= "</url>\n";
		}
		return $xml . '</urlset>';
	}

	private function images( $post ) {
		$images = array( (string) get_the_post_thumbnail_url( $post, 'full' ) );
		if ( preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $m ) ) {
			$images = array_merge( $images, $m[1] );
		}
		$images = array_filter( $images, static fn( $u ) => $u && ! str_starts_with( $u, 'data:' ) );
		$images = array_map( static fn( $u ) => str_starts_with( $u, '/' ) && ! str_starts_with( $u, '//' ) ? home_url( $u ) : $u, $images );
		return array_slice( array_unique( $images ), 0, 50 );
	}

	/** Makes the XML readable when a person opens it. */
	private static function stylesheet() {
		return '<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" exclude-result-prefixes="s image">
<xsl:output method="html" encoding="UTF-8" indent="yes" doctype-system="about:legacy-compat"/>
<xsl:template match="/"><html><head><title>Sitemap</title><meta name="viewport" content="width=device-width,initial-scale=1"/><style>
body{font:15px/1.5 system-ui,sans-serif;color:#1f2328;margin:0 auto;padding:32px 20px;max-width:960px}h1{font-size:24px;margin:0 0 4px}p{color:#5b6169;margin:0 0 24px}
table{width:100%;border-collapse:collapse}th{text-align:left;font-weight:600;border-bottom:2px solid #b4471b;padding:8px}td{border-bottom:1px solid #e4e6e9;padding:8px;word-break:break-all}td+td{white-space:nowrap;word-break:normal}a{color:#9a3a14;text-decoration:none}a:hover{text-decoration:underline}
</style></head><body><h1>Sitemap</h1><p>This file tells search engines which pages to visit. <xsl:value-of select="count(//s:loc)"/> entries.</p>
<table><thead><tr><th>Address</th><th>Images</th><th>Updated</th></tr></thead><tbody>
<xsl:for-each select="//s:sitemap|//s:url"><tr><td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td><xsl:value-of select="count(image:image)"/></td><td><xsl:value-of select="substring(s:lastmod,1,10)"/></td></tr></xsl:for-each>
</tbody></table></body></html></xsl:template></xsl:stylesheet>';
	}

	public function settings() {
		$options = wp_list_pluck( Plugin::post_types(), 'label' ) + wp_list_pluck( Plugin::taxonomies(), 'label' );
		return array(
			array(
				'tab'    => 'sitemaps',
				'title'  => __( 'XML sitemap', 'rustseo' ),
				/* translators: %s: sitemap address */
				'desc'   => sprintf( __( 'Yours is at %s. Anything hidden from search engines is left out automatically.', 'rustseo' ), self::url() ),
				'fields' => array(
					array( 'id' => 'sitemap_on', 'type' => 'toggle', 'label' => __( 'Publish a sitemap', 'rustseo' ), 'default' => true ),
					array( 'id' => 'sitemap_images', 'type' => 'toggle', 'label' => __( 'List images too', 'rustseo' ), 'default' => true ),
					array( 'id' => 'sitemap_skip', 'type' => 'checks', 'label' => __( 'Leave these out', 'rustseo' ), 'options' => $options ),
				),
			),
		);
	}
}
