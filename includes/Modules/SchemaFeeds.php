<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Context, Fields, Module, Plugin, Settings};
use RustSEO\Indexables\Repository;
use RustSEO\Schema\{Author, Owner, WebSite};

defined( 'ABSPATH' ) || exit;

/**
 * The whole site's schema in a few files, for AI agents such as NLWeb.
 *
 *   /schemamap.xml              lists the feeds
 *   /schema/site.jsonl          who runs the site, and its authors, once each
 *   /schema/{type}-{n}.jsonl    everything about each page of that type
 *
 * Follows the draft Schema Feeds spec: one JSON-LD object per line.
 * https://github.com/nlweb-ai/website/blob/main/SCHEMA_SPEC.md
 */
class SchemaFeeds extends Module {

	const PER_FEED = 200;

	/** Shared by every page, so they live in site.jsonl instead of being repeated. */
	private static function is_shared( $id ) {
		return in_array( $id, array( Owner::id(), home_url( '/' ) . '#website' ), true ) || str_starts_with( $id, home_url( '/#/author/' ) );
	}

	public function front_hooks() {
		add_action( 'wp_loaded', array( $this, 'serve' ), 20 );
		add_filter( 'robots_txt', array( $this, 'robots' ), 30, 2 );
	}

	/** Separate from the feeds themselves: Google Search Console reports this line as an error. */
	public function robots( $output, $public ) {
		return $public && Settings::get( 'schemamap_on' ) && Settings::get( 'schemamap_robots' ) ? rtrim( $output ) . "\nSchemamap: " . home_url( '/schemamap.xml' ) . "\n" : $output;
	}

	public function serve() {
		$path = Plugin::request_path();
		if ( ! preg_match( '#^/(?:(schemamap)\.xml|schema/(site|[\w-]+?-(\d+))\.jsonl)$#', $path, $m ) || ! Settings::get( 'schemamap_on' ) ) {
			return;
		}
		if ( $m[1] ) {
			$this->send_head( 'application/xml', $this->changed() );
			echo $this->map(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped while building.
			exit;
		}
		if ( 'site' === $m[2] ) {
			$this->send_head( 'application/x-jsonlines', $this->changed() );
			$this->site();
			exit;
		}
		$type = substr( $m[2], 0, -strlen( $m[3] ) - 1 );
		if ( ! in_array( $type, Sitemaps::post_types(), true ) ) {
			return; // Falls through to a normal 404.
		}
		$posts = Sitemaps::posts( $type, max( 1, (int) $m[3] ), self::PER_FEED );
		if ( ! $posts ) {
			return;
		}
		$this->send_head( 'application/x-jsonlines', $this->changed( $posts ) );
		$this->pages( $posts );
		exit;
	}

	/** Latest change to these posts, or to anything that affects every page. */
	private function changed( $posts = null ) {
		$post = $posts ? max( wp_list_pluck( $posts, 'post_modified_gmt' ) ) : get_lastpostmodified( 'gmt' );
		return max( (int) strtotime( $post . ' UTC' ), (int) get_option( 'rustseo_index_t', 0 ) );
	}

	private function send_head( $type, $time ) {
		header( "Content-Type: $type; charset=UTF-8" );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: max-age=300' );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $time ) . ' GMT' );
		$since = strtotime( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '' ) ) );
		if ( $since && $since >= $time ) {
			status_header( 304 );
			exit;
		}
		status_header( 200 );
	}

	private function map() {
		$feeds = array( array( 'site', $this->changed() ) );
		foreach ( Sitemaps::post_types() as $type ) {
			$pages = (int) ceil( Sitemaps::count( $type ) / self::PER_FEED );
			$time  = max( (int) strtotime( get_lastpostmodified( 'gmt', $type ) . ' UTC' ), (int) get_option( 'rustseo_index_t', 0 ) );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$feeds[] = array( "$type-$i", $time );
			}
		}
		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:sf="http://schema.org/schemas/schemafeed/0.1">' . "\n";
		foreach ( $feeds as $feed ) {
			$xml .= '<url><loc>' . esc_url( home_url( "/schema/{$feed[0]}.jsonl" ) ) . '</loc><lastmod>' . gmdate( DATE_W3C, $feed[1] ) . "</lastmod><sf:contentType>structuredData/schema.org</sf:contentType></url>\n";
		}
		return $xml . '</urlset>';
	}

	private function line( $node ) {
		echo wp_json_encode( array( '@context' => 'https://schema.org' ) + $node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- JSON, not HTML.
	}

	private function site() {
		$home = Context::make( 'home' );
		foreach ( array_merge( ( new Owner( $home ) )->build(), ( new WebSite( $home ) )->build() ) as $node ) {
			$this->line( Schema::compact( $node ) );
		}
		foreach ( get_users( array( 'has_published_posts' => Sitemaps::post_types(), 'number' => 1000, 'fields' => 'ID' ) ) as $id ) {
			$this->line( Schema::compact( Author::node( $id ) ) );
		}
	}

	private function pages( $posts ) {
		$seen = array();
		foreach ( $posts as $post ) {
			$canonical = Fields::get( 'post', $post->ID, 'canonical' );
			if ( $canonical && untrailingslashit( $canonical ) !== untrailingslashit( get_permalink( $post ) ) ) {
				continue; // Speaks for another page.
			}
			foreach ( Repository::get( Context::for_post( $post ) )['schema'] as $node ) {
				$id = $node['@id'] ?? '';
				if ( empty( $node['@type'] ) || ( $id && ( isset( $seen[ $id ] ) || self::is_shared( $id ) ) ) ) {
					continue;
				}
				$seen[ $id ] = true;
				$this->line( $node );
			}
		}
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'ai',
				'title'  => __( 'Schema feeds', 'rustseo' ),
				/* translators: %s: address */
				'desc'   => sprintf( __( 'Puts your whole site\'s schema at %s, so AI agents that support NLWeb can read it without visiting every page. The format is still a draft.', 'rustseo' ), home_url( '/schemamap.xml' ) ),
				'fields' => array(
					array( 'id' => 'schemamap_on', 'type' => 'toggle', 'label' => __( 'Publish schema feeds', 'rustseo' ) ),
					array( 'id' => 'schemamap_robots', 'type' => 'toggle', 'label' => __( 'Announce them in robots.txt', 'rustseo' ), 'help' => __( 'Helps agents find the feeds, but Google Search Console shows a "syntax not understood" error for the line.', 'rustseo' ) ),
				),
			),
		);
	}
}
