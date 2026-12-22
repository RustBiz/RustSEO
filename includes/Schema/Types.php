<?php
namespace RustSEO\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Things a page can be about: an event, a recipe, a job.
 *
 * Each type is only data. The editor draws its form from here and Things.php
 * turns the answers into schema.
 *
 * TO ADD A TYPE: add an entry to all(), or use the `rustseo_schema_types` filter.
 *   label   Name in the editor
 *   kinds   Optional. More specific schema types to choose from
 *   nest    Schema type of each nested object: 'offers' => 'Offer'
 *   fields  schema path => [ label, control, required? ]
 *           "offers.price" goes inside the nested object.
 * Controls: text, long, date, datetime, number, url, image, minutes, lines,
 *           steps (lines as HowToStep), or an array of value => label.
 * name, description, image and url are filled from the page when left out.
 */
final class Types {

	public static function all() {
		$t     = static fn( $s ) => __( $s, 'rustseo' ); // phpcs:ignore WordPress.WP.I18n -- labels below.
		$offer = array( 'offers.price' => array( 'Price', 'number' ), 'offers.priceCurrency' => array( 'Currency code, such as USD', 'text' ) );
		$stock = array( '' => '', 'https://schema.org/InStock' => 'In stock', 'https://schema.org/OutOfStock' => 'Out of stock', 'https://schema.org/PreOrder' => 'Pre-order', 'https://schema.org/SoldOut' => 'Sold out' );

		$types = array(
			'Event'               => array(
				'label'  => 'Event',
				'kinds'  => array( 'BusinessEvent', 'ChildrensEvent', 'ComedyEvent', 'DanceEvent', 'EducationEvent', 'ExhibitionEvent', 'Festival', 'FoodEvent', 'LiteraryEvent', 'MusicEvent', 'SaleEvent', 'ScreeningEvent', 'SocialEvent', 'SportsEvent', 'TheaterEvent' ),
				'nest'   => array( 'location' => 'Place', 'offers' => 'Offer', 'organizer' => 'Organization', 'performer' => 'Person' ),
				'fields' => array(
					'startDate'        => array( 'Starts', 'datetime', true ),
					'endDate'          => array( 'Ends', 'datetime' ),
					'location.name'    => array( 'Venue', 'text', true ),
					'location.address' => array( 'Venue address', 'text', true ),
					'eventStatus'      => array( 'Status', array( '' => 'As planned', 'https://schema.org/EventPostponed' => 'Postponed', 'https://schema.org/EventRescheduled' => 'Rescheduled', 'https://schema.org/EventCancelled' => 'Cancelled' ) ),
					'performer.name'   => array( 'Performer', 'text' ),
					'organizer.name'   => array( 'Organizer', 'text' ),
					'offers.url'       => array( 'Ticket link', 'url' ),
				) + $offer,
			),
			'Recipe'              => array(
				'label'  => 'Recipe',
				'nest'   => array( 'nutrition' => 'NutritionInformation' ),
				'fields' => array(
					'recipeIngredient'   => array( 'Ingredients, one per line', 'lines', true ),
					'recipeInstructions' => array( 'Steps, one per line', 'steps', true ),
					'prepTime'           => array( 'Minutes to prepare', 'minutes' ),
					'cookTime'           => array( 'Minutes to cook', 'minutes' ),
					'recipeYield'        => array( 'Makes', 'text' ),
					'recipeCategory'     => array( 'Course, such as dessert', 'text' ),
					'recipeCuisine'      => array( 'Cuisine', 'text' ),
					'nutrition.calories' => array( 'Calories per serving, such as 240 calories', 'text' ),
				),
			),
			'Product'             => array(
				'label'  => 'Product',
				'nest'   => array( 'offers' => 'Offer', 'brand' => 'Brand' ),
				'fields' => $offer + array(
					'offers.availability' => array( 'Availability', $stock ),
					'brand.name'          => array( 'Brand', 'text' ),
					'sku'                 => array( 'SKU', 'text' ),
					'gtin'                => array( 'GTIN, UPC or EAN', 'text' ),
					'mpn'                 => array( 'Manufacturer part number', 'text' ),
				),
			),
			'Service'             => array(
				'label'  => 'Service',
				'kinds'  => array( 'FinancialProduct', 'FoodService', 'GovernmentService', 'TaxiService', 'WebAPI' ),
				'nest'   => array( 'offers' => 'Offer', 'provider' => 'Organization' ),
				'fields' => array( 'serviceType' => array( 'Kind of service', 'text' ), 'areaServed' => array( 'Area served', 'text' ) ) + $offer,
			),
			'JobPosting'          => array(
				'label'  => 'Job opening',
				'nest'   => array( 'hiringOrganization' => 'Organization', 'jobLocation' => 'Place', 'jobLocation.address' => 'PostalAddress' ),
				'fields' => array(
					'title'                               => array( 'Job title', 'text', true ),
					'datePosted'                          => array( 'Posted', 'date', true ),
					'validThrough'                        => array( 'Closes', 'datetime' ),
					'employmentType'                      => array( 'Hours', array( '' => '', 'FULL_TIME' => 'Full time', 'PART_TIME' => 'Part time', 'CONTRACTOR' => 'Contract', 'TEMPORARY' => 'Temporary', 'INTERN' => 'Internship', 'VOLUNTEER' => 'Volunteer', 'PER_DIEM' => 'Per diem' ) ),
					'jobLocation.address.streetAddress'   => array( 'Street', 'text' ),
					'jobLocation.address.addressLocality' => array( 'City', 'text', true ),
					'jobLocation.address.addressRegion'   => array( 'State or region', 'text' ),
					'jobLocation.address.addressCountry'  => array( 'Country code, such as US', 'text', true ),
				),
			),
			'Course'              => array(
				'label'  => 'Course',
				'nest'   => array( 'provider' => 'Organization', 'offers' => 'Offer' ),
				'fields' => array( 'provider.name' => array( 'Taught by', 'text' ), 'educationalLevel' => array( 'Level', 'text' ), 'teaches' => array( 'What people learn, one per line', 'lines' ) ) + $offer,
			),
			'Review'              => array(
				'label'  => 'Review you wrote',
				'nest'   => array( 'itemReviewed' => 'Product', 'reviewRating' => 'Rating' ),
				'fields' => array(
					'itemReviewed.@type'       => array( 'Reviewing a', array( 'Product' => 'Product', 'Book' => 'Book', 'Movie' => 'Movie', 'LocalBusiness' => 'Business', 'Restaurant' => 'Restaurant', 'Event' => 'Event', 'Course' => 'Course', 'SoftwareApplication' => 'App or software', 'Game' => 'Game', 'MusicRecording' => 'Song' ) ),
					'itemReviewed.name'        => array( 'Its name', 'text', true ),
					'reviewRating.ratingValue' => array( 'Your rating, 1 to 5', 'number', true ),
				),
			),
			'VideoObject'         => array(
				'label'  => 'Video',
				'fields' => array( 'uploadDate' => array( 'Published', 'date', true ), 'thumbnailUrl' => array( 'Thumbnail', 'image', true ), 'contentUrl' => array( 'Video file address', 'url' ), 'embedUrl' => array( 'Player address', 'url' ), 'duration' => array( 'Length in minutes', 'minutes' ) ),
			),
			'Book'                => array(
				'label'  => 'Book',
				'kinds'  => array( 'Audiobook' ),
				'nest'   => array( 'author' => 'Person', 'publisher' => 'Organization' ),
				'fields' => array( 'author.name' => array( 'Author', 'text', true ), 'isbn' => array( 'ISBN', 'text' ), 'datePublished' => array( 'Published', 'date' ), 'publisher.name' => array( 'Publisher', 'text' ), 'numberOfPages' => array( 'Pages', 'number' ) ),
			),
			'Movie'               => array(
				'label'  => 'Film or series',
				'kinds'  => array( 'TVSeries' ),
				'nest'   => array( 'director' => 'Person' ),
				'fields' => array( 'datePublished' => array( 'Released', 'date' ), 'director.name' => array( 'Director', 'text' ), 'genre' => array( 'Genre', 'text' ), 'duration' => array( 'Length in minutes', 'minutes' ) ),
			),
			'MusicAlbum'          => array(
				'label'  => 'Music',
				'kinds'  => array( 'MusicRecording' ),
				'nest'   => array( 'byArtist' => 'MusicGroup' ),
				'fields' => array( 'byArtist.name' => array( 'Artist', 'text', true ), 'datePublished' => array( 'Released', 'date' ), 'genre' => array( 'Genre', 'text' ) ),
			),
			'PodcastEpisode'      => array(
				'label'  => 'Podcast episode',
				'nest'   => array( 'partOfSeries' => 'PodcastSeries', 'associatedMedia' => 'MediaObject' ),
				'fields' => array( 'partOfSeries.name' => array( 'Podcast', 'text', true ), 'datePublished' => array( 'Published', 'date' ), 'episodeNumber' => array( 'Episode number', 'number' ), 'associatedMedia.contentUrl' => array( 'Audio file address', 'url' ), 'duration' => array( 'Length in minutes', 'minutes' ) ),
			),
			'SoftwareApplication' => array(
				'label'  => 'App or software',
				'kinds'  => array( 'MobileApplication', 'WebApplication', 'VideoGame' ),
				'nest'   => array( 'offers' => 'Offer' ),
				'fields' => array( 'applicationCategory' => array( 'Category, such as GameApplication', 'text' ), 'operatingSystem' => array( 'Runs on', 'text' ), 'softwareVersion' => array( 'Version', 'text' ), 'downloadUrl' => array( 'Download link', 'url' ) ) + $offer,
			),
			'Place'               => array(
				'label'  => 'Place',
				'kinds'  => array( 'TouristAttraction', 'Park', 'Beach', 'Campground', 'Museum', 'LandmarksOrHistoricalBuildings', 'Mountain', 'BodyOfWater', 'RiverBodyOfWater', 'CivicStructure' ),
				'nest'   => array( 'geo' => 'GeoCoordinates' ),
				'fields' => array( 'address' => array( 'Address', 'text' ), 'telephone' => array( 'Phone', 'text' ), 'geo.latitude' => array( 'Latitude', 'text' ), 'geo.longitude' => array( 'Longitude', 'text' ) ),
			),
			'Person'              => array(
				'label'  => 'Person',
				'nest'   => array( 'worksFor' => 'Organization' ),
				'fields' => array( 'jobTitle' => array( 'Job title', 'text' ), 'worksFor.name' => array( 'Works for', 'text' ), 'sameAs' => array( 'Profile links, one per line', 'lines' ) ),
			),
			'Organization'        => array(
				'label'  => 'Another organization',
				'kinds'  => array( 'NGO', 'GovernmentOrganization', 'EducationalOrganization', 'SportsTeam', 'LocalBusiness' ),
				'fields' => array( 'address' => array( 'Address', 'text' ), 'telephone' => array( 'Phone', 'text' ), 'sameAs' => array( 'Website and profile links, one per line', 'lines' ) ),
			),
			'Dataset'             => array(
				'label'  => 'Dataset',
				'fields' => array( 'license' => array( 'License address', 'url' ), 'temporalCoverage' => array( 'Dates covered', 'text' ), 'spatialCoverage' => array( 'Area covered', 'text' ), 'keywords' => array( 'Keywords, one per line', 'lines' ) ),
			),
			'Vehicle'             => array(
				'label'  => 'Vehicle for sale',
				'kinds'  => array( 'Car', 'Motorcycle' ),
				'nest'   => array( 'offers' => 'Offer', 'brand' => 'Brand' ),
				'fields' => array( 'brand.name' => array( 'Make', 'text' ), 'model' => array( 'Model', 'text' ), 'vehicleModelDate' => array( 'Year', 'text' ), 'vehicleIdentificationNumber' => array( 'VIN', 'text' ) ) + $offer,
			),
		);

		$types = apply_filters( 'rustseo_schema_types', $types );
		foreach ( $types as &$type ) {
			$type['label'] = $t( $type['label'] );
			foreach ( $type['fields'] as &$field ) {
				$field[0] = $t( $field[0] );
			}
		}
		return $types;
	}
}
