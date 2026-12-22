<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Context, Module, Settings};
use RustSEO\Indexables\Repository;

defined( 'ABSPATH' ) || exit;

/** One connected JSON-LD graph per page. */
class Schema extends Module {

	/** Parts of the graph, in order. Each is a class in includes/Schema/. */
	const PIECES = array( 'Owner', 'WebSite', 'WebPage', 'PrimaryImage', 'Breadcrumb', 'Article', 'Author', 'HowTo', 'Things', 'Custom' );

	const PAGE_TYPES = array(
		'WebPage'        => 'Web page',
		'AboutPage'      => 'About page',
		'ContactPage'    => 'Contact page',
		'FAQPage'        => 'FAQ page',
		'CollectionPage' => 'Collection page',
		'ItemPage'       => 'Item page',
		'ProfilePage'    => 'Profile page',
		'CheckoutPage'   => 'Checkout page',
		'QAPage'         => 'Question and answer page',
		'MedicalWebPage' => 'Medical page',
		'RealEstateListing' => 'Real estate listing',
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
		'AnalysisNewsArticle' => 'News analysis',
		'SatiricalArticle' => 'Satire',
		'AdvertiserContentArticle' => 'Sponsored article',
		'SocialMediaPosting' => 'Social post',
	);

	/** setting => [ schema property, label ]. Shown only if filled in. */
	const ORG_FACTS = array(
		'org_desc'    => array( 'description', 'Short description' ),
		'org_email'   => array( 'email', 'Email' ),
		'org_phone'   => array( 'telephone', 'Phone' ),
		'org_founded' => array( 'foundingDate', 'Founded, as year or YYYY-MM-DD' ),
		'org_size'    => array( 'numberOfEmployees', 'People, such as 12 or 10-50' ),
		'org_vat'     => array( 'vatID', 'VAT ID' ),
		'org_tax'     => array( 'taxID', 'Tax ID' ),
		'org_duns'    => array( 'duns', 'DUNS number' ),
		'org_lei'     => array( 'leiCode', 'LEI code' ),
		'org_iso'     => array( 'iso6523Code', 'ISO 6523 code' ),
	);

	/** setting => [ schema property, label ]. Each is a page that explains the policy. */
	const ORG_POLICIES = array(
		'policy_principles'  => array( 'publishingPrinciples', 'Publishing principles' ),
		'policy_funding'     => array( 'ownershipFundingInfo', 'Ownership and funding' ),
		'policy_feedback'    => array( 'actionableFeedbackPolicy', 'Feedback' ),
		'policy_corrections' => array( 'correctionsPolicy', 'Corrections' ),
		'policy_ethics'      => array( 'ethicsPolicy', 'Ethics' ),
		'policy_diversity'   => array( 'diversityPolicy', 'Diversity' ),
		'policy_staffing'    => array( 'diversityStaffingReport', 'Diversity staffing report' ),
	);

	public function front_hooks() {
		add_action( 'wp_head', array( $this, 'print_graph' ), 5 );
	}

	public static function article_type( Context $ctx ) {
		if ( 'post' !== $ctx->kind ) {
			return 'None';
		}
		$own = $ctx->field( 'schema_article' );
		if ( isset( self::ARTICLE_TYPES[ $own ] ) ) {
			return $own;
		}
		return apply_filters( 'rustseo_article_type', Settings::get( 'pt_' . $ctx->object->post_type . '_schema_article' ) ?: 'None', $ctx->object );
	}

	public static function page_type( Context $ctx ) {
		$own = $ctx->field( 'schema_page' );
		return isset( self::PAGE_TYPES[ $own ] ) ? $own : ( Settings::get( 'pt_' . $ctx->object->post_type . '_schema_page' ) ?: 'WebPage' );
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

	/** Build the graph. Every piece links to the others by @id. */
	public static function graph( Context $ctx ) {
		$graph  = array();
		$pieces = array_map( static fn( $name ) => 'RustSEO\\Schema\\' . $name, self::PIECES );
		/** Add or remove pieces: class names extending RustSEO\Schema\Piece. */
		foreach ( apply_filters( 'rustseo_schema_pieces', $pieces, $ctx ) as $class ) {
			$piece = new $class( $ctx );
			if ( $piece->needed() ) {
				$graph = array_merge( $graph, array_values( $piece->build() ) );
			}
		}
		$graph = apply_filters( 'rustseo_schema_graph', $graph, $ctx );
		return array_values( array_map( array( self::class, 'compact' ), $graph ) );
	}

	/** Remove empty values at every level. */
	public static function compact( $node ) {
		foreach ( $node as $key => $value ) {
			if ( is_array( $value ) ) {
				$value        = self::compact( $value );
				$node[ $key ] = $value;
			}
			// Unknown picture sizes are 0. Anywhere else 0 is a real answer, like a free ticket.
			if ( '' === $value || null === $value || array() === $value || ( 0 === $value && in_array( $key, array( 'width', 'height' ), true ) ) ) {
				unset( $node[ $key ] );
			}
		}
		return $node;
	}

	public function settings() {
		$fields = static fn( $map, $type ) => array_map( static fn( $id, $item ) => array( 'id' => $id, 'type' => $type, 'label' => $item[1], 'half' => 'text' === $type ), array_keys( $map ), $map );
		return array(
			array(
				'tab'    => 'site',
				'title'  => __( 'Who runs this site', 'rustseo' ),
				'desc'   => __( 'Search engines use this for the site name and logo beside your results.', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'org_type', 'type' => 'select', 'label' => __( 'This site belongs to', 'rustseo' ), 'default' => 'org', 'options' => array( 'org' => __( 'An organization or business', 'rustseo' ), 'person' => __( 'A person', 'rustseo' ) ) ),
					array( 'id' => 'org_name', 'type' => 'text', 'label' => __( 'Name', 'rustseo' ), 'help' => __( 'Leave empty to use the site name.', 'rustseo' ) ),
					array( 'id' => 'org_alt_name', 'type' => 'text', 'label' => __( 'Other name or initials', 'rustseo' ) ),
					array( 'id' => 'site_name', 'type' => 'text', 'label' => __( 'Site name in search results', 'rustseo' ), 'help' => __( 'Only if it differs from the name above.', 'rustseo' ) ),
					array( 'id' => 'site_alt_name', 'type' => 'text', 'label' => __( 'Other name for the site', 'rustseo' ) ),
					array( 'id' => 'org_legal', 'type' => 'text', 'label' => __( 'Legal name', 'rustseo' ), 'help' => __( 'Only if it differs from the name.', 'rustseo' ) ),
					array( 'id' => 'org_logo', 'type' => 'image', 'label' => __( 'Logo or photo', 'rustseo' ), 'help' => __( 'Square, at least 112 by 112 pixels.', 'rustseo' ) ),
				),
			),
			array(
				'tab'       => 'site',
				'title'     => __( 'More about the organization', 'rustseo' ),
				'collapsed' => true,
				'fields'    => $fields( self::ORG_FACTS, 'text' ),
			),
			array(
				'tab'       => 'site',
				'title'     => __( 'Pages that show how you work', 'rustseo' ),
				'collapsed' => true,
				'fields'    => $fields( self::ORG_POLICIES, 'posts' ),
			),
		);
	}
}
