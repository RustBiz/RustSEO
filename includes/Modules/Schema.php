<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Context, Module, Settings, Text};
use RustSEO\Indexables\Repository;

defined( 'ABSPATH' ) || exit;

/** One connected JSON-LD graph per page. */
class Schema extends Module {

	const PAGE_TYPES = array(
		'WebPage'        => 'Web page',
		'AboutPage'      => 'About page',
		'ContactPage'    => 'Contact page',
		'FAQPage'        => 'FAQ page',
		'CollectionPage' => 'Collection page',
		'ItemPage'       => 'Item page',
		'ProfilePage'    => 'Profile page',
		'CheckoutPage'   => 'Checkout page',
	);

	const ARTICLE_TYPES = array(
		'None'             => 'Not an article',
		'Article'          => 'Article',
		'BlogPosting'      => 'Blog post',
		'NewsArticle'      => 'News article',
		'ScholarlyArticle' => 'Scholarly article',
		'TechArticle'      => 'Tech article',
		'Report'           => 'Report',
		'OpinionNewsArticle' => 'Opinion piece',
		'ReviewNewsArticle' => 'Review',
	);

	public function front_hooks() {
		add_action( 'wp_head', array( $this, 'print_graph' ), 5 );
	}

	public static function article_type( Context $ctx ) {
		if ( 'post' !== $ctx->kind ) {
			return 'None';
		}
		$own = $ctx->field( 'schema_article' );
		return isset( self::ARTICLE_TYPES[ $own ] ) ? $own : ( Settings::get( 'pt_' . $ctx->object->post_type . '_schema_article' ) ?: 'None' );
	}

	private static function page_type( Context $ctx ) {
		switch ( $ctx->kind ) {
			case 'post':
				$own = $ctx->field( 'schema_page' );
				return isset( self::PAGE_TYPES[ $own ] ) ? $own : ( Settings::get( 'pt_' . $ctx->object->post_type . '_schema_page' ) ?: 'WebPage' );
			case 'search':
				return 'SearchResultsPage';
			case 'author':
				return 'ProfilePage';
			default:
				return 'CollectionPage';
		}
	}

	public function print_graph() {
		if ( is_404() ) {
			return;
		}
		echo '<script type="application/ld+json">' . wp_json_encode( // phpcs:ignore WordPress.Security.EscapeOutput -- JSON_HEX_TAG makes it script-safe.
			array( '@context' => 'https://schema.org', '@graph' => Repository::current()['schema'] ),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
		) . "</script>\n";
	}

	/** Build the graph. Empty values are dropped at the end. */
	public static function graph( Context $ctx ) {
		$home  = home_url( '/' );
		$url   = $ctx->canonical() ?: $ctx->url() ?: $home;
		$image = $ctx->image();
		$post  = 'post' === $ctx->kind ? $ctx->object : null;
		$lang  = get_bloginfo( 'language' );

		$graph   = array();
		$graph[] = self::owner();
		$graph[] = array(
			'@type'       => 'WebSite',
			'@id'         => $home . '#website',
			'url'         => $home,
			'name'        => Settings::get( 'org_name' ) ?: html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'description' => html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' ),
			'publisher'   => array( '@id' => self::owner_id() ),
			'inLanguage'  => $lang,
		);

		$type = self::page_type( $ctx );
		$page = array(
			'@type'       => $type,
			'@id'         => $url . '#webpage',
			'url'         => $url,
			'name'        => $ctx->title(),
			'description' => $ctx->description(),
			'isPartOf'    => array( '@id' => $home . '#website' ),
			'inLanguage'  => $lang,
		);
		if ( $ctx->is_front() ) {
			$page['about'] = array( '@id' => self::owner_id() );
		}
		if ( $image ) {
			$page['primaryImageOfPage'] = array( '@id' => $url . '#primaryimage' );
			$graph[]                    = array(
				'@type'   => 'ImageObject',
				'@id'     => $url . '#primaryimage',
				'url'     => $image['url'],
				'width'   => $image['width'],
				'height'  => $image['height'],
				'caption' => $image['alt'],
			);
		}
		$trail = Breadcrumbs::trail( $ctx );
		if ( count( $trail ) > 1 ) {
			$page['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
			$items              = array();
			foreach ( $trail as $i => $crumb ) {
				$items[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $crumb['name'], 'item' => $i < count( $trail ) - 1 ? $crumb['url'] : '' );
			}
			$graph[] = array( '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items );
		}

		if ( $post ) {
			$page['datePublished'] = get_post_time( DATE_W3C, true, $post );
			$page['dateModified']  = get_post_modified_time( DATE_W3C, true, $post );
			if ( 'FAQPage' === $type ) {
				$page['mainEntity'] = self::faq( $post );
			}
			$article = self::article_type( $ctx );
			if ( 'None' !== $article && ! $ctx->is_front() ) {
				$author  = self::author( $post->post_author );
				$graph[] = $author;
				$terms   = get_the_terms( $post, 'category' );
				$tags    = get_the_terms( $post, 'post_tag' );
				$graph[] = array(
					'@type'            => $article,
					'@id'              => $url . '#article',
					'isPartOf'         => array( '@id' => $url . '#webpage' ),
					'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
					'headline'         => $ctx->name(),
					'datePublished'    => $page['datePublished'],
					'dateModified'     => $page['dateModified'],
					'author'           => array( '@id' => $author['@id'], 'name' => $author['name'] ),
					'publisher'        => array( '@id' => self::owner_id() ),
					'image'            => $image ? array( '@id' => $url . '#primaryimage' ) : '',
					'articleSection'   => is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : '',
					'keywords'         => is_array( $tags ) ? wp_list_pluck( $tags, 'name' ) : '',
					'wordCount'        => '' !== $post->post_password ? '' : count( preg_split( '/\s+/u', Text::plain( $post->post_content ) ) ),
					'inLanguage'       => $lang,
				);
			}
		} elseif ( 'author' === $ctx->kind && $ctx->object ) {
			$author             = self::author( $ctx->object->ID );
			$graph[]            = $author;
			$page['mainEntity'] = array( '@id' => $author['@id'] );
		}
		$graph[] = $page;

		// Hand-written JSON-LD from the editor: a single node, a list, or a full graph.
		$custom = json_decode( $ctx->field( 'schema_custom' ), true );
		if ( is_array( $custom ) && $custom ) {
			$nodes = $custom['@graph'] ?? ( array_is_list( $custom ) ? $custom : array( $custom ) );
			foreach ( $nodes as $node ) {
				if ( is_array( $node ) ) {
					unset( $node['@context'] );
					$graph[] = $node;
				}
			}
		}
		$graph = apply_filters( 'rustseo_schema_graph', $graph, $ctx );
		return array_values( array_map( array( self::class, 'compact' ), $graph ) );
	}

	public static function owner_id() {
		return home_url( '/' ) . ( 'person' === Settings::get( 'org_type' ) ? '#person' : '#organization' );
	}

	/** Who runs the site: a person, an organization, or a local business. */
	private static function owner() {
		$logo  = Settings::get( 'org_logo' );
		$logo  = $logo ? Context::image_data( $logo ) : null;
		$image = $logo ? array( '@type' => 'ImageObject', '@id' => home_url( '/#logo' ), 'url' => $logo['url'], 'width' => $logo['width'], 'height' => $logo['height'] ) : '';
		$node  = array(
			'@type'  => 'person' === Settings::get( 'org_type' ) ? 'Person' : 'Organization',
			'@id'    => self::owner_id(),
			'name'   => Settings::get( 'org_name' ) ?: html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'url'    => home_url( '/' ),
			'sameAs' => Social::profiles(),
		);
		$node[ 'Person' === $node['@type'] ? 'image' : 'logo' ] = $image;
		if ( 'Organization' === $node['@type'] ) {
			$node['legalName'] = Settings::get( 'org_legal' );
		}
		/** The Local SEO add-on enriches this node. */
		return apply_filters( 'rustseo_schema_owner', $node );
	}

	private static function author( $user_id ) {
		return array(
			'@type'       => 'Person',
			'@id'         => home_url( '/#/author/' ) . (int) $user_id,
			'name'        => get_the_author_meta( 'display_name', $user_id ),
			'url'         => Settings::get( 'author_noindex' ) ? '' : get_author_posts_url( $user_id ),
			'description' => wp_strip_all_tags( get_the_author_meta( 'description', $user_id ) ),
			'sameAs'      => array_values( array_filter( array( get_the_author_meta( 'user_url', $user_id ) ) ) ),
		);
	}

	/**
	 * Questions for an FAQ page, read from WordPress's own Details block.
	 * No special block needed, so the content survives without this plugin.
	 */
	private static function faq( $post ) {
		if ( '' !== $post->post_password ) {
			return array();
		}
		$out = array();
		if ( preg_match_all( '#<details\b[^>]*>\s*<summary\b[^>]*>(.*?)</summary>(.*?)</details>#is', $post->post_content, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $row ) {
				$question = Text::plain( $row[1] );
				$answer   = trim( wp_kses( preg_replace( '/<!--.*?-->/s', '', $row[2] ), array( 'p' => array(), 'br' => array(), 'ul' => array(), 'ol' => array(), 'li' => array(), 'strong' => array(), 'em' => array(), 'a' => array( 'href' => array() ) ) ) );
				if ( $question && $answer ) {
					$out[] = array( '@type' => 'Question', 'name' => $question, 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $answer ) );
				}
			}
		}
		return $out;
	}

	private static function compact( $node ) {
		foreach ( $node as $key => $value ) {
			if ( is_array( $value ) ) {
				$value        = self::compact( $value );
				$node[ $key ] = $value;
			}
			if ( '' === $value || null === $value || array() === $value || 0 === $value ) {
				unset( $node[ $key ] );
			}
		}
		return $node;
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'site',
				'title'  => __( 'Who runs this site', 'rustseo' ),
				'desc'   => __( 'Search engines use this for the site name and logo beside your results.', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'org_type', 'type' => 'select', 'label' => __( 'This site belongs to', 'rustseo' ), 'default' => 'org', 'options' => array( 'org' => __( 'An organization or business', 'rustseo' ), 'person' => __( 'A person', 'rustseo' ) ) ),
					array( 'id' => 'org_name', 'type' => 'text', 'label' => __( 'Name', 'rustseo' ), 'help' => __( 'Leave empty to use the site name.', 'rustseo' ) ),
					array( 'id' => 'org_legal', 'type' => 'text', 'label' => __( 'Legal name', 'rustseo' ), 'help' => __( 'Only if it differs from the name.', 'rustseo' ) ),
					array( 'id' => 'org_logo', 'type' => 'image', 'label' => __( 'Logo or photo', 'rustseo' ), 'help' => __( 'Square, at least 112 by 112 pixels.', 'rustseo' ) ),
				),
			),
		);
	}
}
