<?php
namespace RustSEO\Addons;

use RustSEO\Core\{Fields, Module, Plugin, Settings};
use RustSEO\Modules\Sitemaps;

defined( 'ABSPATH' ) || exit;

/** News SEO: a Google News sitemap and NewsArticle schema. */
class News extends Module {

	public function front_hooks() {
		add_filter( 'rustseo_sitemap_index', array( $this, 'index' ) );
		add_filter( 'rustseo_sitemap_xml', array( $this, 'xml' ), 10, 3 );
		add_filter( 'robots_txt', static fn( $out, $public ) => $public && Settings::get( 'sitemap_on' ) ? rtrim( $out ) . "\nSitemap: " . Sitemaps::url( 'news-sitemap' ) . "\n" : $out, 25, 2 );
	}

	public function hooks() {
		add_filter( 'rustseo_article_type', array( $this, 'type' ), 10, 2 );
	}

	private static function is_news( $post ) {
		$skip = array_filter( array_map( 'trim', explode( ',', Settings::get( 'news_skip' ) ) ) );
		return in_array( $post->post_type, (array) Settings::get( 'news_types' ), true ) && ! ( $skip && has_term( $skip, 'category', $post ) );
	}

	/** Only changes the usual type. A choice made on the post itself wins. */
	public function type( $type, $post ) {
		return Settings::get( 'news_schema' ) && self::is_news( $post ) ? 'NewsArticle' : $type;
	}

	/** Google News only wants the last two days. */
	private static function posts() {
		$types = array_intersect( (array) Settings::get( 'news_types' ), array_keys( Plugin::post_types() ) );
		if ( ! $types ) {
			return array();
		}
		$posts = get_posts( array( 'post_type' => $types, 'posts_per_page' => 1000, 'has_password' => false, 'date_query' => array( array( 'column' => 'post_date_gmt', 'after' => gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) ) ) ) );
		return array_filter( $posts, static fn( $p ) => self::is_news( $p ) && '1' !== Fields::get( 'post', $p->ID, 'noindex' ) );
	}

	public function index( $items ) {
		if ( self::posts() ) {
			$items[] = array( 'news-sitemap', get_lastpostmodified( 'gmt' ) );
		}
		return $items;
	}

	public function xml( $xml, $name, $page ) {
		if ( 'news' !== $name || 1 !== $page ) {
			return $xml;
		}
		$name = Settings::get( 'news_name' ) ?: html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		$lang = strtolower( get_bloginfo( 'language' ) );
		$lang = in_array( $lang, array( 'zh-cn', 'zh-tw' ), true ) ? $lang : substr( $lang, 0, 2 );
		$xml  = Sitemaps::header( '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' );
		foreach ( self::posts() as $post ) {
			$title = html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$xml  .= '<url><loc>' . esc_url( get_permalink( $post ) ) . '</loc><news:news><news:publication><news:name>' . esc_xml( $name ) . '</news:name><news:language>' . esc_xml( $lang ) . '</news:language></news:publication><news:publication_date>' . get_post_time( DATE_W3C, true, $post ) . '</news:publication_date><news:title>' . esc_xml( $title ) . "</news:title></news:news></url>\n";
		}
		return $xml . '</urlset>';
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'news',
				'title'  => __( 'Google News', 'rustseo' ),
				/* translators: %s: sitemap address */
				'desc'   => sprintf( __( 'Lists the last two days of stories at %s.', 'rustseo' ), Sitemaps::url( 'news-sitemap' ) ),
				'fields' => array(
					array( 'id' => 'news_name', 'type' => 'text', 'label' => __( 'Publication name', 'rustseo' ), 'help' => __( 'Exactly as it appears on Google News. Empty uses the site name.', 'rustseo' ) ),
					array( 'id' => 'news_types', 'type' => 'checks', 'label' => __( 'What counts as news', 'rustseo' ), 'default' => array( 'post' ), 'options' => wp_list_pluck( Plugin::post_types(), 'label' ) ),
					array( 'id' => 'news_skip', 'type' => 'text', 'label' => __( 'Categories to leave out', 'rustseo' ), 'help' => __( 'Names or slugs, separated by commas. For example: opinion, events.', 'rustseo' ) ),
					array( 'id' => 'news_schema', 'type' => 'toggle', 'default' => true, 'label' => __( 'Mark these as news articles in schema', 'rustseo' ) ),
				),
			),
		);
	}
}
