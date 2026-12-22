<?php
namespace RustSEO\Addons;

use RustSEO\Core\{Context, Module, Plugin, Settings};
use RustSEO\Schema\Owner;

defined( 'ABSPATH' ) || exit;

/**
 * Local SEO: one or many locations, with addresses, hours, schema and a
 * store finder block.
 *
 * The first location describes the business itself. Any location linked to a
 * page also gets its own schema there.
 */
class Local extends Module {

	const DAYS  = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );
	const TYPES = array(
		'LocalBusiness'              => 'Local business (general)',
		'CafeOrCoffeeShop'           => 'Coffee shop or cafe',
		'Restaurant'                 => 'Restaurant',
		'Bakery'                     => 'Bakery',
		'BarOrPub'                   => 'Bar or pub',
		'FoodEstablishment'          => 'Other food business',
		'Store'                      => 'Store',
		'GroceryStore'               => 'Grocery or farm store',
		'GardenStore'                => 'Garden store',
		'ProfessionalService'        => 'Professional service',
		'AccountingService'          => 'Accounting or bookkeeping',
		'LegalService'               => 'Legal service',
		'RealEstateAgent'            => 'Real estate',
		'HomeAndConstructionBusiness' => 'Home or construction',
		'AutomotiveBusiness'         => 'Automotive',
		'MedicalBusiness'            => 'Medical',
		'Dentist'                    => 'Dentist',
		'HealthAndBeautyBusiness'    => 'Health and beauty',
		'LodgingBusiness'            => 'Lodging',
		'Campground'                 => 'Campground or RV park',
		'SportsActivityLocation'     => 'Sports or fitness',
		'EntertainmentBusiness'      => 'Entertainment',
		'ChildCare'                  => 'Child care',
		'AnimalShelter'              => 'Animal shelter',
		'GovernmentOffice'           => 'Government office',
		'Library'                    => 'Library',
	);

	public function hooks() {
		add_shortcode( 'rustseo_address', static fn( $a ) => self::address( self::pick( $a ) ) );
		add_shortcode( 'rustseo_hours', static fn( $a ) => self::hours( self::pick( $a ) ) );
		add_shortcode( 'rustseo_locations', array( $this, 'finder' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_filter( 'rustseo_schema_owner', array( $this, 'owner' ) );
		add_filter( 'rustseo_schema_graph', array( $this, 'pages' ), 10, 2 );
	}

	/* ---------- Data ---------- */

	public static function all() {
		return array_values( (array) Settings::get( 'locations' ) );
	}

	/** Shortcodes take number="2" for the second location. */
	private static function pick( $atts ) {
		$atts = shortcode_atts( array( 'number' => 1 ), (array) $atts );
		return self::all()[ max( 1, (int) $atts['number'] ) - 1 ] ?? null;
	}

	/* ---------- Schema ---------- */

	private static function details( $place ) {
		$node = array(
			'@type'      => $place['type'],
			'telephone'  => $place['phone'],
			'email'      => $place['email'],
			'priceRange' => $place['price'],
		);
		$address = array_filter( array( 'streetAddress' => $place['street'], 'addressLocality' => $place['city'], 'addressRegion' => $place['region'], 'postalCode' => $place['zip'], 'addressCountry' => $place['country'] ) );
		if ( $address ) {
			$node['address'] = array( '@type' => 'PostalAddress' ) + $address;
		}
		if ( '' !== $place['lat'] && '' !== $place['lng'] ) {
			$node['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => (float) $place['lat'], 'longitude' => (float) $place['lng'] );
		}
		// Days with the same hours share one entry.
		$groups = array();
		foreach ( $place['hours'] as $day => $h ) {
			$groups[ $h['open'] . '|' . $h['close'] ][] = $day;
		}
		foreach ( $groups as $key => $days ) {
			list( $open, $close )                = explode( '|', $key );
			$node['openingHoursSpecification'][] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $days, 'opens' => $open, 'closes' => $close );
		}
		return $node;
	}

	/** The first location describes the business, if the site belongs to one. */
	public function owner( $node ) {
		$main = self::all()[0] ?? null;
		if ( ! $main || 'Person' === $node['@type'] ) {
			return $node;
		}
		return array_merge( $node, self::details( $main ), array( 'image' => $node['logo'] ?? '' ) );
	}

	/** Further locations, on the page linked to each. */
	public function pages( $graph, Context $ctx ) {
		if ( 'post' !== $ctx->kind ) {
			return $graph;
		}
		foreach ( self::all() as $i => $place ) {
			if ( ! $place['page'] || $place['page'] !== $ctx->object->ID ) {
				continue;
			}
			if ( 0 === $i && 'person' !== Settings::get( 'org_type' ) ) {
				continue; // Already described as the owner.
			}
			$url     = $ctx->canonical() ?: $ctx->url();
			$graph[] = array( '@id' => $url . '#location', 'name' => $place['name'], 'url' => $url, 'mainEntityOfPage' => array( '@id' => $url . '#webpage' ), 'image' => $ctx->image() ? array( '@id' => $url . '#primaryimage' ) : '', 'parentOrganization' => 'person' === Settings::get( 'org_type' ) ? '' : array( '@id' => Owner::id() ) ) + self::details( $place );
		}
		return $graph;
	}

	/* ---------- On the page ---------- */

	public static function hours( $place ) {
		global $wp_locale;
		if ( ! $place || ! $place['hours'] ) {
			return '';
		}
		$format = get_option( 'time_format' );
		$rows   = '';
		foreach ( self::DAYS as $i => $day ) {
			$h     = $place['hours'][ $day ] ?? null;
			$text  = $h ? date_i18n( $format, strtotime( $h['open'] ) ) . "\u{2013}" . date_i18n( $format, strtotime( $h['close'] ) ) : __( 'Closed', 'rustseo' );
			$rows .= '<tr><th scope="row">' . esc_html( $wp_locale->get_weekday( ( $i + 1 ) % 7 ) ) . '</th><td>' . esc_html( $text ) . '</td></tr>';
		}
		return '<table class="rustseo-hours"><tbody>' . $rows . '</tbody></table>';
	}

	public static function address( $place ) {
		if ( ! $place ) {
			return '';
		}
		$city  = implode( ', ', array_filter( array( $place['city'], trim( $place['region'] . ' ' . $place['zip'] ) ) ) );
		$lines = array_map( 'esc_html', array_filter( array( $place['name'], $place['street'], $city ) ) );
		if ( $place['phone'] ) {
			$lines[] = '<a href="' . esc_url( 'tel:' . preg_replace( '/[^\d+]/', '', $place['phone'] ) ) . '">' . esc_html( $place['phone'] ) . '</a>';
		}
		if ( $place['email'] ) {
			$lines[] = '<a href="' . esc_url( 'mailto:' . $place['email'] ) . '">' . esc_html( antispambot( $place['email'] ) ) . '</a>';
		}
		return '<address class="rustseo-address">' . implode( '<br>', $lines ) . '</address>';
	}

	private static function directions( $place ) {
		$to = implode( ', ', array_filter( array( $place['street'], $place['city'], $place['region'], $place['zip'], $place['country'] ) ) ) ?: trim( $place['lat'] . ',' . $place['lng'], ',' );
		return $to ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $to ) : '';
	}

	/** Every location, with a search box and "nearest to me". No map service or tracking involved. */
	public function finder( $atts = array() ) {
		$places = self::all();
		if ( ! $places ) {
			return '';
		}
		$many  = count( $places ) > 1;
		$items = '';
		foreach ( $places as $place ) {
			$page   = $place['page'] && 'publish' === get_post_status( $place['page'] ) ? get_permalink( $place['page'] ) : '';
			$links  = array_filter( array(
				$page ? '<a href="' . esc_url( $page ) . '">' . esc_html__( 'More about this location', 'rustseo' ) . '</a>' : '',
				self::directions( $place ) ? '<a href="' . esc_url( self::directions( $place ) ) . '" rel="noopener" target="_blank">' . esc_html__( 'Directions', 'rustseo' ) . '</a>' : '',
			) );
			$items .= sprintf(
				'<li data-lat="%s" data-lng="%s">%s%s<p>%s</p><p class="rustseo-distance" hidden></p></li>',
				esc_attr( $place['lat'] ),
				esc_attr( $place['lng'] ),
				self::address( $place ),
				$place['hours'] ? '<details><summary>' . esc_html__( 'Opening hours', 'rustseo' ) . '</summary>' . self::hours( $place ) . '</details>' : '',
				implode( ' &middot; ', $links )
			);
		}
		$tools = '';
		if ( $many ) {
			wp_enqueue_script( 'rustseo-locations', RUSTSEO_URL . 'assets/js/locations.js', array(), RUSTSEO_VERSION, true );
			$tools = '<p class="rustseo-locations-tools"><label>' . esc_html__( 'Find a location', 'rustseo' ) . ' <input type="search" placeholder="' . esc_attr__( 'City or postal code', 'rustseo' ) . '"></label> <button type="button" hidden>' . esc_html__( 'Nearest to me', 'rustseo' ) . '</button></p><p class="rustseo-locations-status" role="status"></p>';
		}
		/* translators: %s: distance, such as "3.2" */
		return '<div class="rustseo-locations" data-km="' . esc_attr__( '%s km away', 'rustseo' ) . '" data-mi="' . esc_attr__( '%s miles away', 'rustseo' ) . '" data-none="' . esc_attr__( 'No locations match that.', 'rustseo' ) . '" data-denied="' . esc_attr__( 'Your browser did not share your location.', 'rustseo' ) . '">' . $tools . '<ul>' . $items . '</ul></div>';
	}

	public function register_block() {
		wp_register_script( 'rustseo-block-locations', RUSTSEO_URL . 'assets/js/block-locations.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-server-side-render' ), RUSTSEO_VERSION, true );
		register_block_type( 'rustseo/locations', array(
			'api_version'     => 3,
			'title'           => __( 'Locations', 'rustseo' ),
			'description'     => __( 'Your addresses and hours, with a search when there are several.', 'rustseo' ),
			'category'        => 'widgets',
			'icon'            => 'location',
			'supports'        => array( 'html' => false ),
			'editor_script'   => 'rustseo-block-locations',
			'render_callback' => fn() => '<div ' . get_block_wrapper_attributes() . '>' . $this->finder() . '</div>',
		) );
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'local',
				'title'  => __( 'Locations', 'rustseo' ),
				'desc'   => __( 'Show these with the Locations block, [rustseo_address] or [rustseo_hours]. Add number="2" for the second location.', 'rustseo' ),
				'fields' => array( array( 'id' => 'locations', 'type' => 'locations', 'label' => __( 'Locations', 'rustseo' ), 'options' => self::TYPES ) ),
			),
		);
	}
}
