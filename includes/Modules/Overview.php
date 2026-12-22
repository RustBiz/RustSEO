<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Database, Fields, Module, Plugin, Settings};
use RustSEO\Indexables\Repository;
use RustSEO\Core\Context;

defined( 'ABSPATH' ) || exit;

/** Data for the Overview screen, and the index builder on the Tools screen. */
class Overview extends Module {

	const BATCH = 25;

	public function routes() {
		$this->route( '/overview', 'GET', array( $this, 'overview' ), 'edit_others_posts' );
		$this->route( '/indexables', 'POST', array( $this, 'index' ) );
	}

	public function overview() {
		global $wpdb;
		$types    = "'" . implode( "','", array_map( 'esc_sql', array_keys( Plugin::post_types() ) ) ) . "'";
		$notfound = Database::table( 'notfound' );
		$redirect = Database::table( 'redirects' );
		// phpcs:disable WordPress.DB -- table names and escaped type names only.
		$count = static fn( $field, $condition ) => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN ($types) AND $condition", Fields::PREFIX . $field ) );
		return array(
			'counts' => array(
				'published'   => $count( 'noindex', '1=1' ),
				'hidden'      => $count( 'noindex', "m.meta_value = '1'" ),
				'description' => $count( 'description', "m.meta_value <> ''" ),
				'redirects'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $redirect" ),
				'orphans'     => Links::orphans( 0, true ),
				'notfound'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $notfound" ),
			),
			'scores' => array(
				'good' => $count( 'score', 'm.meta_value + 0 >= 70' ),
				'ok'   => $count( 'score', 'm.meta_value + 0 >= 40 AND m.meta_value + 0 < 70' ),
				'poor' => $count( 'score', 'm.meta_value IS NOT NULL AND m.meta_value + 0 < 40' ),
				'none' => $count( 'score', 'm.meta_value IS NULL' ),
			),
			'unread' => Links::unread(),
			'checks' => $this->checks( $count( 'focus', 'm.meta_value IS NULL' ) ),
		);
		// phpcs:enable
	}

	/** Build a batch of indexables ahead of time. Pages build themselves on first visit anyway. */
	public function index( $request ) {
		$offset = max( 0, (int) $request['offset'] );
		$query  = new \WP_Query( array( 'post_type' => array_keys( Plugin::post_types() ), 'post_status' => 'publish', 'posts_per_page' => self::BATCH, 'offset' => $offset, 'orderby' => 'ID', 'order' => 'ASC', 'ignore_sticky_posts' => true ) );
		foreach ( $query->posts as $post ) {
			Repository::get( Context::for_post( $post ) );
		}
		$terms = array( 'taxonomy' => array_keys( Plugin::taxonomies() ), 'hide_empty' => true );
		foreach ( get_terms( $terms + array( 'number' => self::BATCH, 'offset' => $offset, 'orderby' => 'term_id' ) ) as $term ) {
			Repository::get( Context::make( 'term', $term ) );
		}
		$total = max( (int) $query->found_posts, (int) wp_count_terms( $terms ) );
		return array( 'next' => $offset + self::BATCH, 'total' => $total, 'done' => $offset + self::BATCH >= $total );
	}

	/**
	 * Site-wide problems worth fixing, worst first. status: bad | warn | good.
	 * Add your own with the `rustseo_site_checks` filter.
	 */
	private function checks( $no_focus ) {
		$checks = array();
		$add    = static function ( $ok, $bad_status, $good, $bad, $link = '', $action = '' ) use ( &$checks ) {
			$checks[] = $ok ? array( 'status' => 'good', 'text' => $good ) : array( 'status' => $bad_status, 'text' => $bad, 'link' => $link, 'action' => $action );
		};

		$conflict = Plugin::conflict();
		if ( $conflict ) {
			/* translators: %s: plugin name */
			$add( false, 'bad', '', sprintf( __( '%s is still active, so RustSEO is not adding anything to your pages. Deactivate it when you are ready to switch.', 'rustseo' ), $conflict ), admin_url( 'plugins.php' ), __( 'Plugins', 'rustseo' ) );
		}
		$add( (bool) get_option( 'blog_public' ), 'bad', __( 'Search engines are allowed to index this site.', 'rustseo' ), __( 'This site asks search engines to stay away.', 'rustseo' ), admin_url( 'options-reading.php' ), __( 'Reading settings', 'rustseo' ) );
		$add( (bool) get_option( 'permalink_structure' ), 'bad', __( 'Addresses use readable words.', 'rustseo' ), __( 'Addresses look like ?p=123. Choose "Post name" instead.', 'rustseo' ), admin_url( 'options-permalink.php' ), __( 'Permalinks', 'rustseo' ) );
		$add( str_starts_with( home_url(), 'https://' ), 'warn', __( 'The site uses HTTPS.', 'rustseo' ), __( 'The site address does not use HTTPS.', 'rustseo' ), admin_url( 'options-general.php' ), __( 'General settings', 'rustseo' ) );
		$tagline = get_bloginfo( 'description' );
		$add( $tagline && 'Just another WordPress site' !== $tagline, 'warn', __( 'The site has its own tagline.', 'rustseo' ), __( 'The tagline is empty or still the WordPress default. It is used in your homepage title.', 'rustseo' ), admin_url( 'options-general.php' ), __( 'General settings', 'rustseo' ) );

		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( $front ) {
			$add( '1' !== Fields::get( 'post', $front, 'noindex' ), 'bad', __( 'The homepage can be indexed.', 'rustseo' ), __( 'The homepage is hidden from search engines.', 'rustseo' ), (string) get_edit_post_link( $front, 'raw' ), __( 'Edit homepage', 'rustseo' ) );
		}
		$add( (bool) Settings::get( 'org_logo' ), 'warn', __( 'A logo is set for search results.', 'rustseo' ), __( 'No logo is set, so search engines have to guess one.', 'rustseo' ), '#/settings/site', __( 'Add logo', 'rustseo' ) );
		$add( (bool) Settings::get( 'og_image' ), 'warn', __( 'A fallback share image is set.', 'rustseo' ), __( 'Pages without a picture will share without one.', 'rustseo' ), '#/settings/social', __( 'Add image', 'rustseo' ) );
		$add( (bool) Settings::get( 'sitemap_on' ), 'warn', __( 'The XML sitemap is published.', 'rustseo' ), __( 'The XML sitemap is off.', 'rustseo' ), '#/settings/sitemaps', __( 'Turn on', 'rustseo' ) );
		$add(
			0 === $no_focus,
			'warn',
			__( 'Every page has a focus keyphrase.', 'rustseo' ),
			/* translators: %d: number of pages */
			sprintf( _n( '%d page has no focus keyphrase.', '%d pages have no focus keyphrase.', $no_focus, 'rustseo' ), $no_focus ),
			'#/content/nofocus',
			__( 'Fill in', 'rustseo' )
		);

		$checks = apply_filters( 'rustseo_site_checks', $checks );
		$rank   = array( 'bad' => 0, 'warn' => 1, 'good' => 2 );
		usort( $checks, static fn( $a, $b ) => $rank[ $a['status'] ] <=> $rank[ $b['status'] ] );
		return $checks;
	}
}
