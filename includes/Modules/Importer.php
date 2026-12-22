<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Fields, Module, Settings, Variables};

defined( 'ABSPATH' ) || exit;

/**
 * Brings data over from other SEO plugins, and moves settings between sites.
 *
 * Importing never deletes or changes the other plugin's data, and never
 * overwrites something already filled in here, so it is safe to run twice.
 *
 * To support another plugin: add it to sources() and, if it stores posts as
 * ordinary meta, add its key map to META. That is usually all it takes.
 */
class Importer extends Module {

	const BATCH = 100;

	/** Which plugin this run reads from. */
	private $source = '';

	/** plugin => [ our field => their meta key ] */
	const META = array(
		'yoast'    => array(
			'title'          => '_yoast_wpseo_title',
			'description'    => '_yoast_wpseo_metadesc',
			'canonical'      => '_yoast_wpseo_canonical',
			'og_title'       => '_yoast_wpseo_opengraph-title',
			'og_description' => '_yoast_wpseo_opengraph-description',
			'og_image'       => '_yoast_wpseo_opengraph-image',
			'x_title'        => '_yoast_wpseo_twitter-title',
			'x_description'  => '_yoast_wpseo_twitter-description',
			'x_image'        => '_yoast_wpseo_twitter-image',
			'cornerstone'    => '_yoast_wpseo_is_cornerstone',
			'crumb'          => '_yoast_wpseo_bctitle',
			'nofollow'       => '_yoast_wpseo_meta-robots-nofollow',
			'robots'         => '_yoast_wpseo_meta-robots-adv',
			'schema_page'    => '_yoast_wpseo_schema_page_type',
			'schema_article' => '_yoast_wpseo_schema_article_type',
		),
		'rankmath' => array(
			'title'          => 'rank_math_title',
			'description'    => 'rank_math_description',
			'focus'          => 'rank_math_focus_keyword',
			'canonical'      => 'rank_math_canonical_url',
			'og_title'       => 'rank_math_facebook_title',
			'og_description' => 'rank_math_facebook_description',
			'og_image'       => 'rank_math_facebook_image',
			'x_title'        => 'rank_math_twitter_title',
			'x_description'  => 'rank_math_twitter_description',
			'x_image'        => 'rank_math_twitter_image',
			'crumb'          => 'rank_math_breadcrumb_title',
		),
		'seopress' => array(
			'title'          => '_seopress_titles_title',
			'description'    => '_seopress_titles_desc',
			'focus'          => '_seopress_analysis_target_kw',
			'canonical'      => '_seopress_robots_canonical',
			'og_title'       => '_seopress_social_fb_title',
			'og_description' => '_seopress_social_fb_desc',
			'og_image'       => '_seopress_social_fb_img',
			'x_title'        => '_seopress_social_twitter_title',
			'x_description'  => '_seopress_social_twitter_desc',
			'x_image'        => '_seopress_social_twitter_img',
			'primary_term'   => '_seopress_robots_primary_cat',
		),
	);

	/** Their template tags => ours. Works for %%tag%%, %tag% and #tag styles. */
	const TAGS = array(
		'title'             => 'title',
		'post_title'        => 'title',
		'sitename'          => 'sitename',
		'sitetitle'         => 'sitename',
		'site_title'        => 'sitename',
		'sitedesc'          => 'tagline',
		'tagline'           => 'tagline',
		'sep'               => 'sep',
		'separator_sa'      => 'sep',
		'page'              => 'page',
		'excerpt'           => 'excerpt',
		'excerpt_only'      => 'excerpt',
		'post_excerpt'      => 'excerpt',
		'category'          => 'category',
		'primary_category'  => 'category',
		'categories'        => 'categories',
		'post_category'     => 'category',
		'taxonomy_title'    => 'term',
		'tag'               => 'tag',
		'tags'              => 'tags',
		'name'              => 'author',
		'post_author'       => 'author',
		'author_name'       => 'author',
		'date'              => 'date',
		'post_date'         => 'date',
		'modified'          => 'modified',
		'currentyear'       => 'year',
		'current_year'      => 'year',
		'focuskw'           => 'focus',
		'focus_keyword'     => 'focus',
		'parent_title'      => 'parent',
		'term_title'        => 'term',
		'term'              => 'term',
		'_category_title'   => 'term',
		'category_title'    => 'term',
		'term_description'  => 'term_description',
		'category_description' => 'term_description',
		'pt_plural'         => 'types',
		'pt_single'         => 'type',
		'currentdate'       => 'today',
		'current_date'      => 'today',
		'currentday'        => 'day',
		'current_day'       => 'day',
		'currentmonth'      => 'month',
		'current_month'     => 'month',
		'user_description'  => 'author_bio',
		'author_bio'        => 'author_bio',
		'term_hierarchy'    => 'term_path',
		'tag_description'   => 'term_description',
		'searchphrase'      => 'search',
		'search_query'      => 'search',
		'search_term'       => 'search',
		'blog_title'        => 'sitename',
		'site_description'  => 'tagline',
		'page_number'       => 'page',
		'post_excerpt_only' => 'excerpt',
		'post_modified_date' => 'modified',
		'taxonomy_description' => 'term_description',
		'archive_title'     => 'archive',
		'wc_price'          => 'price',
		'wc_sku'            => 'sku',
		'wc_brand'          => 'brand',
		'post_content'      => 'excerpt',
		'seo_description'   => 'excerpt',
		'seo_title'         => 'title',
		'archive_date'      => 'archive',
		'author_first_name' => 'author', // Beside a last name, which is dropped, this still reads right.
		'author_nickname'   => 'author',
		'target_keyword'    => 'focus',
		'keywords'          => 'focus',
		'search_keywords'   => 'search',
		'current_pagination' => 'page',
		'tag_title'         => 'term',
		'post_tag'          => 'tags',
		'cpt_plural'        => 'types',
		'org_name'          => 'sitename',
		'_category_description' => 'term_description',
		'wc_get_price'      => 'price',
		'wc_single_price'   => 'price',
		'wc_single_cat'     => 'category',
		'wc_single_tag'     => 'tag',
		'wc_shortdesc'      => 'excerpt',
		'wc_single_short_desc' => 'excerpt',
	);

	/** AIOSEO tags we have no match for. Listed so that they can be told from real #hashtags. */
	const AIOSEO_ONLY = array( 'alt_tag', 'attachment_caption', 'attachment_description', 'author_last_name', 'author_link', 'author_link_alt', 'author_url', 'blog_link', 'category_link', 'category_link_alt', 'custom_field', 'description', 'event_end_date', 'event_start_date', 'featured_image', 'featured_image_url', 'permalink', 'post_date_w3c', 'post_day', 'post_link', 'post_link_alt', 'post_modified_date_w3c', 'post_month', 'post_year', 'site_link', 'site_link_alt', 'tax_name', 'tax_parent_name' );

	/** Tags that name a custom field or a taxonomy: style => pattern with "kind" and "key". */
	const TAGS_WITH_KEY = array(
		'yoast'    => '/^(?<kind>cf|ct)_(?!desc_)(?<key>[\w-]+)$/',
		'seopress' => '/^_(?<kind>cf|ct)_(?<key>[\w-]+)$/',
		'rankmath' => '/^(?<kind>customfield|customterm)\((?<key>[\w-]+)\)$/',
		'aioseo'   => '/^(?<kind>custom_field|tax_name)-(?<key>[\w-]+)$/',
	);

	/** Where a plugin means something else by the same tag. Yoast lists every category; the others give one. */
	const TAGS_FOR = array(
		'yoast'    => array( 'category' => 'categories', 'tag' => 'tags' ),
		'seopress' => array( 'post_tag' => 'tag' ),
	);

	/** Plugins with data on this site, as key => [ name, posts ]. */
	private function sources() {
		global $wpdb;
		$found = array();
		$names = array( 'yoast' => array( 'Yoast SEO', '_yoast_wpseo_' ), 'rankmath' => array( 'Rank Math', 'rank_math_' ), 'seopress' => array( 'SEOPress', '_seopress_' ), 'ai4seo' => array( 'AI for SEO', 'ai4seo_active_metadata' ) );
		foreach ( $names as $key => $info ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT( DISTINCT post_id ) FROM $wpdb->postmeta WHERE meta_key LIKE %s", $wpdb->esc_like( $info[1] ) . '%' ) );
			if ( $count || ( 'yoast' === $key && get_option( 'wpseo_titles' ) ) ) {
				$found[ $key ] = array( 'name' => $info[0], 'count' => $count );
			}
		}
		if ( $this->has_table( 'aioseo_posts' ) ) {
			$found['aioseo'] = array( 'name' => 'All in One SEO', 'count' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}aioseo_posts" ) );
		}
		if ( $this->has_table( 'redirection_items' ) ) {
			$found['redirection'] = array( 'name' => 'Redirection', 'count' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}redirection_items" ), 'unit' => 'redirects' );
		}
		return $found;
	}

	private function has_table( $name ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $name ) ) );
	}

	public function routes() {
		$this->route( '/import', 'GET', fn() => array( 'sources' => (object) $this->sources() ) );
		$this->route( '/import', 'POST', array( $this, 'run' ) );
	}

	/** One batch. The first call also brings over settings, terms and redirects. */
	public function run( $request ) {
		$source = sanitize_key( (string) $request['source'] );
		$after  = (int) $request['after']; // Last post id handled, so paging survives changes.
		if ( ! isset( $this->sources()[ $source ] ) ) {
			return new \WP_Error( 'rseo_source', __( 'Nothing to import from there.', 'rustseo' ), array( 'status' => 400 ) );
		}
		$this->source = $source;
		$redirects    = 0;
		if ( ! $after ) {
			$redirects = $this->redirects( $source );
			if ( 'yoast' === $source ) {
				$this->yoast_settings();
				$this->yoast_terms();
				$this->yoast_authors();
			} elseif ( 'rankmath' === $source ) {
				$this->rankmath_settings();
				$this->rankmath_terms();
			} elseif ( 'aioseo' === $source ) {
				$this->aioseo_settings();
			} elseif ( 'seopress' === $source ) {
				$this->seopress_settings();
				$this->seopress_terms();
			}
		}
		if ( 'redirection' === $source ) {
			return array( 'done' => true, 'posts' => 0, 'redirects' => $redirects );
		}
		$ids = 'aioseo' === $source ? $this->aioseo_posts( $after ) : $this->meta_posts( $source, $after );
		return array( 'done' => count( $ids ) < self::BATCH, 'after' => $ids ? max( $ids ) : $after, 'posts' => count( $ids ), 'redirects' => $redirects );
	}

	/** How each plugin writes a tag. Theirs only, so a "#date" hashtag in Yoast text stays as it is. */
	const TAG_STYLE = array(
		'yoast'    => '/%%([\w-]+)%%/i',
		'seopress' => '/%%([\w-]+)%%/i',
		'rankmath' => '/%([a-z_]+(?:\([^)]*\))?)%/i',
		'aioseo'   => '/#((?:custom_field|tax_name)-[\w-]+|[a-z_]+)/i',
	);

	/**
	 * Before 1.1.1 a few All in One SEO tags came over untranslated, so pages
	 * could show "#post_content". Runs once, when an older copy is updated.
	 */
	public static function repair_aioseo() {
		global $wpdb;
		$importer         = new self();
		$importer->source = 'aioseo';
		$broken           = '/#(?:post_content\b|(?:custom_field|tax_name)-)/';
		$fix              = static fn( $text ) => is_string( $text ) && preg_match( $broken, $text ) ? $importer->tags( $text ) : $text;
		$saved            = get_option( 'rustseo' );
		$fixed            = is_array( $saved ) ? array_map( $fix, $saved ) : $saved;
		if ( $fixed !== $saved ) {
			update_option( 'rustseo', $fixed );
			Settings::forget();
		}
		foreach ( array( 'post' => $wpdb->postmeta, 'term' => $wpdb->termmeta ) as $kind => $table ) {
			foreach ( $wpdb->get_results( "SELECT {$kind}_id AS id, meta_key, meta_value FROM $table WHERE meta_key LIKE '\_rustseo\_%' AND ( meta_value LIKE '%#post\_content%' OR meta_value LIKE '%#custom\_field-%' OR meta_value LIKE '%#tax\_name-%' )" ) as $row ) { // phpcs:ignore WordPress.DB
				update_metadata( $kind, (int) $row->id, $row->meta_key, wp_slash( $fix( $row->meta_value ) ) );
			}
		}
		\RustSEO\Indexables\Repository::expire_all();
	}

	/** Turn another plugin's template tags into ours. Unknown ones are dropped, except in AIOSEO's style, which looks like a hashtag. */
	private function tags( $text ) {
		$style = self::TAG_STYLE[ $this->source ] ?? '';
		$map   = ( self::TAGS_FOR[ $this->source ] ?? array() ) + self::TAGS;
		return ! $style ? (string) $text : preg_replace_callback(
			$style,
			function ( $m ) use ( $map ) {
				if ( isset( $map[ $m[1] ] ) ) {
					return '%%' . $map[ $m[1] ] . '%%';
				}
				if ( preg_match( self::TAGS_WITH_KEY[ $this->source ], $m[1], $x ) ) {
					return ( in_array( $x['kind'], array( 'ct', 'customterm', 'tax_name' ), true ) ? '%%terms:' : '%%field:' ) . $x['key'] . '%%';
				}
				$name = strtok( $m[1], '(' ); // Rank Math: %date(F Y)%.
				if ( isset( $map[ $name ] ) ) {
					return '%%' . $map[ $name ] . '%%';
				}
				return 'aioseo' === $this->source && ! in_array( $m[1], self::AIOSEO_ONLY, true ) ? $m[0] : '';
			},
			(string) $text
		);
	}

	/** Save only what is still empty here. */
	private function fill( $kind, $id, $values ) {
		$new = array();
		foreach ( $values as $field => $value ) {
			if ( null !== $value && '' !== $value && '' === Fields::get( $kind, $id, $field ) ) {
				$text_fields   = array( 'title', 'description', 'og_title', 'og_description', 'x_title', 'x_description' );
				$new[ $field ] = in_array( $field, $text_fields, true ) ? $this->tags( $value ) : $value;
			}
		}
		if ( $new ) {
			Fields::save( $kind, $id, $new, true );
		}
	}

	/* ---------- Posts ---------- */

	private function meta_posts( $source, $after ) {
		global $wpdb;
		$prefix = array( 'yoast' => '_yoast_wpseo_', 'rankmath' => 'rank_math_', 'seopress' => '_seopress_', 'ai4seo' => 'ai4seo_active_metadata' )[ $source ];
		$ids    = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM $wpdb->postmeta WHERE meta_key LIKE %s AND post_id > %d ORDER BY post_id ASC LIMIT %d", $wpdb->esc_like( $prefix ) . '%', $after, self::BATCH ) ) );
		update_meta_cache( 'post', $ids );
		foreach ( $ids as $id ) {
			$get    = static fn( $key ) => get_post_meta( $id, $key, true );
			$values = array_map( $get, self::META[ $source ] ?? array() );

			if ( 'ai4seo' === $source ) {
				$data   = $get( 'ai4seo_active_metadata' );
				$data   = is_array( $data ) ? $data : (array) json_decode( (string) $data, true );
				$text   = static fn( $key ) => is_scalar( $data[ $key ] ?? '' ) ? (string) ( $data[ $key ] ?? '' ) : '';
				$values = array( 'focus' => self::phrases( array( $text( 'focus-keyphrase' ) ) ), 'title' => $text( 'meta-title' ), 'description' => $text( 'meta-description' ), 'og_title' => $text( 'facebook-title' ), 'og_description' => $text( 'facebook-description' ), 'x_title' => $text( 'twitter-title' ), 'x_description' => $text( 'twitter-description' ) );
			}
			if ( 'yoast' === $source ) {
				$focus = array( $get( '_yoast_wpseo_focuskw' ) );
				foreach ( (array) json_decode( (string) $get( '_yoast_wpseo_focuskeywords' ), true ) as $extra ) {
					$focus[] = $extra['keyword'] ?? '';
				}
				$values['focus']        = self::phrases( $focus );
				$values['primary_term'] = $get( '_yoast_wpseo_primary_' . Variables::main_taxonomy( (string) get_post_type( $id ) ) );
				$values['noindex'] = array( '1' => '1', '2' => '0' )[ (string) $get( '_yoast_wpseo_meta-robots-noindex' ) ] ?? '';
			} elseif ( 'rankmath' === $source ) {
				$values += $this->rankmath_robots( $get( 'rank_math_robots' ) );
				$values['primary_term'] = $get( 'rank_math_primary_' . Variables::main_taxonomy( (string) get_post_type( $id ) ) );
				$values['cornerstone'] = 'on' === $get( 'rank_math_pillar_content' ) ? '1' : '';
			} elseif ( 'seopress' === $source ) {
				$values['noindex']  = 'yes' === $get( '_seopress_robots_index' ) ? '1' : '';
				$values['nofollow'] = 'yes' === $get( '_seopress_robots_follow' ) ? '1' : '';
				$values['robots']   = implode( ',', array_filter( array( 'yes' === $get( '_seopress_robots_snippet' ) ? 'nosnippet' : '', 'yes' === $get( '_seopress_robots_imageindex' ) ? 'noimageindex' : '' ) ) );
			}
			$this->fill( 'post', $id, $values );
		}
		return $ids;
	}

	/** Keyphrases as our comma list, each once. */
	private static function phrases( $list ) {
		$list = array_filter( array_map( static fn( $p ) => trim( str_replace( ',', ' ', is_scalar( $p ) ? (string) $p : '' ) ), $list ) );
		return implode( ', ', array_slice( array_unique( $list ), 0, Keyphrases::MAX ) );
	}

	private function rankmath_robots( $robots ) {
		$robots = (array) $robots;
		return array(
			'noindex'  => in_array( 'noindex', $robots, true ) ? '1' : '',
			'nofollow' => in_array( 'nofollow', $robots, true ) ? '1' : '',
			'robots'   => implode( ',', array_intersect( $robots, array( 'noarchive', 'nosnippet', 'noimageindex' ) ) ),
		);
	}

	private function aioseo_posts( $after ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aioseo_posts WHERE post_id > %d ORDER BY post_id ASC LIMIT %d", $after, self::BATCH ), ARRAY_A );
		foreach ( $rows as $row ) {
			// Newer versions use their own columns; older ones a single JSON value.
			$keys  = json_decode( (string) ( $row['keyphrases'] ?? '' ), true );
			$more  = json_decode( (string) ( $row['additional_keywords'] ?? '' ), true );
			$focus = array( ( $row['focus_keyword'] ?? '' ) ?: ( $keys['focus']['keyphrase'] ?? '' ) );
			foreach ( array_merge( (array) $more, (array) ( $keys['additional'] ?? array() ) ) as $extra ) {
				$focus[] = is_array( $extra ) ? ( $extra['keyphrase'] ?? $extra['keyword'] ?? '' ) : $extra;
			}
			$primary = json_decode( (string) ( $row['primary_term'] ?? '' ), true );
			$own = empty( $row['robots_default'] );
			$this->fill(
				'post',
				(int) $row['post_id'],
				array(
					'title'          => $row['title'] ?? '',
					'description'    => $row['description'] ?? '',
					'focus'          => self::phrases( $focus ),
					'primary_term'   => $primary[ Variables::main_taxonomy( (string) get_post_type( $row['post_id'] ) ) ] ?? '',
					'robots'         => $own ? implode( ',', array_filter( array( empty( $row['robots_noarchive'] ) ? '' : 'noarchive', empty( $row['robots_nosnippet'] ) ? '' : 'nosnippet', empty( $row['robots_noimageindex'] ) ? '' : 'noimageindex' ) ) ) : '',
					'canonical'      => $row['canonical_url'] ?? '',
					'og_title'       => $row['og_title'] ?? '',
					'og_description' => $row['og_description'] ?? '',
					'og_image'       => $row['og_image_custom_url'] ?? '',
					'x_title'        => $row['twitter_title'] ?? '',
					'x_description'  => $row['twitter_description'] ?? '',
					'x_image'        => $row['twitter_image_custom_url'] ?? '',
					'cornerstone'    => ! empty( $row['pillar_content'] ) ? '1' : '',
					'noindex'        => $own && ! empty( $row['robots_noindex'] ) ? '1' : '',
					'nofollow'       => $own && ! empty( $row['robots_nofollow'] ) ? '1' : '',
				)
			);
		}
		return array_map( 'intval', wp_list_pluck( $rows, 'post_id' ) );
	}

	/* ---------- Terms and settings ---------- */

	private function yoast_terms() {
		foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $terms ) {
			foreach ( (array) $terms as $id => $data ) {
				$data = (array) $data;
				$this->fill(
					'term',
					(int) $id,
					array(
						'title'          => $data['wpseo_title'] ?? '',
						'description'    => $data['wpseo_desc'] ?? '',
						'focus'          => $data['wpseo_focuskw'] ?? '',
						'canonical'      => $data['wpseo_canonical'] ?? '',
						'crumb'          => $data['wpseo_bctitle'] ?? '',
						'og_title'       => $data['wpseo_opengraph-title'] ?? '',
						'og_description' => $data['wpseo_opengraph-description'] ?? '',
						'og_image'       => $data['wpseo_opengraph-image'] ?? '',
						'x_title'        => $data['wpseo_twitter-title'] ?? '',
						'x_description'  => $data['wpseo_twitter-description'] ?? '',
						'x_image'        => $data['wpseo_twitter-image'] ?? '',
						'cornerstone'    => $data['wpseo_is_cornerstone'] ?? '',
						'noindex'        => array( 'noindex' => '1', 'index' => '0' )[ $data['wpseo_noindex'] ?? '' ] ?? '',
					)
				);
			}
		}
	}

	private function rankmath_terms() {
		global $wpdb;
		foreach ( $wpdb->get_col( "SELECT DISTINCT term_id FROM $wpdb->termmeta WHERE meta_key LIKE 'rank\_math\_%'" ) as $id ) {
			$get    = static fn( $key ) => get_term_meta( $id, $key, true );
			$values = array_map( $get, self::META['rankmath'] );
			$this->fill( 'term', (int) $id, $values + $this->rankmath_robots( $get( 'rank_math_robots' ) ) );
		}
	}

	/** The social profiles Yoast adds to user profiles. */
	private function yoast_authors() {
		foreach ( get_users( array( 'capability' => 'edit_posts', 'number' => 500 ) ) as $user ) {
			$links = array();
			foreach ( array( 'facebook', 'instagram', 'linkedin', 'myspace', 'pinterest', 'soundcloud', 'tumblr', 'twitter', 'youtube', 'wikipedia' ) as $key ) {
				$value = trim( (string) get_user_meta( $user->ID, $key, true ) );
				if ( 'twitter' === $key && $value && ! str_contains( $value, '/' ) ) {
					$value = 'https://x.com/' . ltrim( $value, '@' );
				}
				$links[] = str_starts_with( $value, 'http' ) ? esc_url_raw( $value ) : '';
			}
			$links = implode( ' ', array_filter( $links ) );
			if ( $links && '' === Authors::get( $user->ID, 'links' ) ) {
				update_user_meta( $user->ID, Authors::PREFIX . 'links', wp_slash( $links ) );
			}
		}
	}

	/** Yoast's title templates and site identity. Only fills settings still at their default. */
	private function yoast_settings() {
		$titles = (array) get_option( 'wpseo_titles', array() );
		$social = (array) get_option( 'wpseo_social', array() );
		$seps   = array( 'sc-dash' => '-', 'sc-ndash' => '–', 'sc-mdash' => '—', 'sc-middot' => '·', 'sc-bull' => '•', 'sc-pipe' => '|', 'sc-raquo' => '»' );
		$wpseo  = (array) get_option( 'wpseo', array() );
		$person = 'person' === ( $titles['company_or_person'] ?? '' );
		$who    = $person ? get_userdata( (int) ( $titles['company_or_person_user_id'] ?? 0 ) ) : null;
		$plain  = static fn( $v ) => html_entity_decode( wp_strip_all_tags( (string) $v ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$bots   = array_keys( array_filter( array( 'GPTBot' => ! empty( $wpseo['deny_gptbot_crawling'] ), 'CCBot' => ! empty( $wpseo['deny_ccbot_crawling'] ), 'Google-Extended' => ! empty( $wpseo['deny_google_extended_crawling'] ), 'AdsBot-Google' => ! empty( $wpseo['deny_adsbot_crawling'] ) ) ) );
		$input  = array(
			'home_og_title'    => $titles['open_graph_frontpage_title'] ?? '',
			'home_og_desc'     => $titles['open_graph_frontpage_desc'] ?? '',
			'home_og_image'    => $titles['open_graph_frontpage_image'] ?? '',
			'author_desc'      => $titles['metadesc-author-wpseo'] ?? '',
			'author_noindex'   => $titles['noindex-author-wpseo'] ?? '',
			'author_off'       => $titles['disable-author'] ?? '',
			// In this one template their %%date%% means the archive, not a post's date.
			'date_title'       => str_replace( '%%date%%', '%%archive_title%%', $titles['title-archive-wpseo'] ?? '' ),
			'date_noindex'     => $titles['noindex-archive-wpseo'] ?? '',
			'date_off'         => $titles['disable-date'] ?? '',
			'search_title'     => $titles['title-search-wpseo'] ?? '',
			'404_title'        => $titles['title-404-wpseo'] ?? '',
			'clean_media'      => $titles['disable-attachment'] ?? '',
			'category_base_off' => $titles['stripcategorybase'] ?? '',
			'crumbs_home'      => $plain( $titles['breadcrumbs-home'] ?? '' ),
			'crumbs_sep'       => $plain( $titles['breadcrumbs-sep'] ?? '' ),
			'rss_after'        => $plain( strtr( $titles['rssafter'] ?? '', array( '%%POSTLINK%%' => '{post_link}', '%%BLOGLINK%%' => '{site_link}', '%%AUTHORLINK%%' => '', '%%BLOGDESCLINK%%' => '{site_link}' ) ) ),
			'site_name'        => $titles['website_name'] ?? '',
			'site_alt_name'    => $titles['alternate_website_name'] ?? '',
			'org_alt_name'     => $titles['company_alternate_name'] ?? '',
			'org_legal'        => $titles['org-legal-name'] ?? '',
			'org_desc'         => $titles['org-description'] ?? '',
			'org_email'        => $titles['org-email'] ?? '',
			'org_phone'        => $titles['org-phone'] ?? '',
			'org_founded'      => $titles['org-founding-date'] ?? '',
			'org_size'         => $titles['org-number-employees'] ?? '',
			'org_vat'          => $titles['org-vat-id'] ?? '',
			'org_tax'          => $titles['org-tax-id'] ?? '',
			'org_duns'         => $titles['org-duns'] ?? '',
			'org_lei'          => $titles['org-leicode'] ?? '',
			'org_iso'          => $titles['org-iso'] ?? '',
			'social_other'     => implode( "\n", array_merge( array( $social['pinterest_url'] ?? '' ), (array) ( $social['other_social_urls'] ?? array() ) ) ),
			'verify_yandex'    => $wpseo['yandexverify'] ?? '',
			'verify_pinterest' => $social['pinterestverify'] ?? '',
			'llms_on'          => ! empty( $wpseo['enable_llms_txt'] ) ?: '',
			'check_inclusive'  => ! empty( $wpseo['inclusive_language_analysis_active'] ) ?: '',
			'clean_search'     => ! empty( $wpseo['search_cleanup'] ) ?: '',
			'clean_emoji'      => ! empty( $wpseo['remove_emoji_scripts'] ) ?: '',
			// Only the crawlers they chose. Our own switch covers many more.
			'robots_custom'    => implode( "\n", array_map( static fn( $bot ) => "User-agent: $bot\nDisallow: /\n", $bots ) ),
			'separator'        => $seps[ $titles['separator'] ?? '' ] ?? '',
			'home_title'       => $titles['title-home-wpseo'] ?? '',
			'home_desc'        => $titles['metadesc-home-wpseo'] ?? '',
			'author_title'     => $titles['title-author-wpseo'] ?? '',
			'org_type'         => $person ? 'person' : '',
			'org_name'         => $person ? ( $who->display_name ?? $titles['person_name'] ?? '' ) : ( $titles['company_name'] ?? '' ),
			'org_logo'         => $titles[ $person ? 'person_logo' : 'company_logo' ] ?? '',
			'og_image'         => $social['og_default_image'] ?? '',
			'social_facebook'  => $social['facebook_site'] ?? '',
			'social_x'         => $social['twitter_site'] ?? '',
			'social_instagram' => $social['instagram_url'] ?? '',
			'social_linkedin'  => $social['linkedin_url'] ?? '',
			'social_youtube'   => $social['youtube_url'] ?? '',
			'verify_google'    => $wpseo['googleverify'] ?? '',
			'verify_bing'      => $wpseo['msverify'] ?? '',
		);
		foreach ( array( 'principles' => 'publishing_principles', 'funding' => 'ownership_funding_info', 'feedback' => 'actionable_feedback_policy', 'corrections' => 'corrections_policy', 'ethics' => 'ethics_policy', 'diversity' => 'diversity_policy', 'staffing' => 'diversity_staffing_report' ) as $ours => $theirs ) {
			$input[ "policy_$ours" ] = array_filter( array( (int) ( $titles[ $theirs . '_id' ] ?? 0 ) ) );
		}
		foreach ( array_keys( Settings::fields() ) as $id ) {
			if ( preg_match( '/^pt_(.+)_schema_(page|article)$/', $id, $m ) ) {
				$input[ $id ] = $titles[ "schema-{$m[2]}-type-{$m[1]}" ] ?? '';
			}
			if ( preg_match( '/^archive_(.+)_(title|desc|noindex)$/', $id, $m ) ) {
				$input[ $id ] = $titles[ array( 'title' => 'title-', 'desc' => 'metadesc-', 'noindex' => 'noindex-' )[ $m[2] ] . 'ptarchive-' . $m[1] ] ?? '';
			}
			if ( preg_match( '/^(pt|tax)_(.+)_(title|desc|noindex)$/', $id, $m ) ) {
				$their        = array( 'title' => 'title-', 'desc' => 'metadesc-', 'noindex' => 'noindex-' )[ $m[3] ] . ( 'tax' === $m[1] ? 'tax-' : '' ) . $m[2];
				$input[ $id ] = $titles[ $their ] ?? '';
			}
		}
		$this->fill_settings( $input );
	}

	/** Save settings that are still at their default here. */
	private function fill_settings( $input ) {
		$fields = Settings::fields();
		$new    = array();
		foreach ( $input as $id => $value ) {
			$field = $fields[ $id ] ?? null;
			// Only changed settings are stored, so nothing stored means nobody has chosen yet.
			if ( $field && ! in_array( $value, array( '', null, array() ), true ) && null === Settings::raw( $id ) ) {
				$new[ $id ] = 'template' === $field['type'] ? $this->tags( $value ) : $value;
			}
		}
		if ( $new ) {
			Settings::update( $new );
		}
	}

	private function rankmath_settings() {
		$t     = (array) get_option( 'rank-math-options-titles', array() );
		$g     = (array) get_option( 'rank-math-options-general', array() );
		$input = array(
			'separator'       => $t['title_separator'] ?? '',
			'home_title'      => $t['homepage_title'] ?? '',
			'home_desc'       => $t['homepage_description'] ?? '',
			'author_title'    => $t['author_archive_title'] ?? '',
			'org_type'        => 'person' === ( $t['knowledgegraph_type'] ?? '' ) ? 'person' : '',
			'org_name'        => $t['knowledgegraph_name'] ?? '',
			'org_logo'        => $t['knowledgegraph_logo'] ?? '',
			'og_image'        => $t['open_graph_image'] ?? '',
			'social_facebook' => $t['social_url_facebook'] ?? '',
			'social_x'        => $t['twitter_author_names'] ?? '',
			'verify_google'   => $g['google_verify'] ?? '',
			'verify_bing'     => $g['bing_verify'] ?? '',
			'verify_yandex'   => $g['yandex_verify'] ?? '',
			'verify_pinterest' => $g['pinterest_verify'] ?? '',
			'category_base_off' => 'on' === ( $g['strip_category_base'] ?? '' ) ?: '',
			'crumbs_home'     => $g['breadcrumbs_home_label'] ?? '',
			'crumbs_sep'      => $g['breadcrumbs_separator'] ?? '',
			'home_og_title'   => $t['homepage_facebook_title'] ?? '',
			'home_og_desc'    => $t['homepage_facebook_description'] ?? '',
			'home_og_image'   => $t['homepage_facebook_image'] ?? '',
			'author_off'      => 'on' === ( $t['disable_author_archives'] ?? '' ) ?: '',
			'date_off'        => 'on' === ( $t['disable_date_archives'] ?? '' ) ?: '',
			'search_title'    => $t['search_title'] ?? '',
			'404_title'       => $t['404_title'] ?? '',
			'site_name'       => $t['website_name'] ?? '',
			'site_alt_name'   => $t['website_alternate_name'] ?? '',
			'org_desc'        => $t['organization_description'] ?? '',
			'social_other'    => $t['social_additional_profiles'] ?? '',
		);
		foreach ( array_keys( Settings::fields() ) as $id ) {
			if ( preg_match( '/^(pt|tax)_(.+)_(title|desc|noindex)$/', $id, $m ) ) {
				$key          = "{$m[1]}_{$m[2]}_";
				$input[ $id ] = match ( $m[3] ) {
					'title'   => $t[ $key . 'title' ] ?? '',
					'desc'    => $t[ $key . 'description' ] ?? '',
					'noindex' => 'on' === ( $t[ $key . 'custom_robots' ] ?? '' ) && in_array( 'noindex', (array) ( $t[ $key . 'robots' ] ?? array() ), true ),
				};
			}
		}
		$this->fill_settings( $input );
	}

	private function aioseo_settings() {
		$options = json_decode( (string) get_option( 'aioseo_options', '' ), true );
		$dynamic = json_decode( (string) get_option( 'aioseo_options_dynamic', '' ), true );
		$global  = $options['searchAppearance']['global'] ?? array();
		$plain   = static fn( $v ) => html_entity_decode( (string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$social  = (array) ( $options['social']['profiles']['urls'] ?? array() );
		$social  = empty( $options['social']['profiles']['sameUsername']['enable'] ) ? $social : array();
		$own     = array( 'facebookPageUrl' => 'social_facebook', 'twitterUrl' => 'social_x', 'instagramUrl' => 'social_instagram', 'linkedinUrl' => 'social_linkedin', 'youtubeUrl' => 'social_youtube' );
		$input   = array(
			'verify_yandex'     => $options['webmasterTools']['yandex'] ?? '',
			'verify_pinterest'  => $options['webmasterTools']['pinterest'] ?? '',
			'category_base_off' => ! empty( $options['searchAppearance']['advanced']['removeCategoryBase'] ) ?: '',
			'social_other'      => implode( "\n", array_filter( array_merge( array_values( array_diff_key( $social, $own ) ), preg_split( '/\s+/', (string) ( $options['social']['profiles']['additionalUrls'] ?? '' ) ) ), 'is_string' ) ),
			'separator'     => $plain( $global['separator'] ?? '' ),
			'home_title'    => $plain( $global['siteTitle'] ?? '' ),
			'home_desc'     => $plain( $global['metaDescription'] ?? '' ),
			'org_type'      => 'person' === ( $global['schema']['siteRepresents'] ?? '' ) ? 'person' : '',
			'org_name'      => str_starts_with( $global['schema']['organizationName'] ?? '#', '#' ) ? '' : $global['schema']['organizationName'],
			'org_logo'      => $global['schema']['organizationLogo'] ?? '',
			'verify_google' => $options['webmasterTools']['google'] ?? '',
			'verify_bing'   => $options['webmasterTools']['bing'] ?? '',
		);
		foreach ( $own as $theirs => $ours ) {
			$input[ $ours ] = $social[ $theirs ] ?? '';
		}
		foreach ( array( 'postTypes' => 'pt', 'taxonomies' => 'tax' ) as $theirs => $ours ) {
			foreach ( (array) ( $dynamic['searchAppearance'][ $theirs ] ?? array() ) as $name => $set ) {
				$input[ "{$ours}_{$name}_title" ]   = $plain( $set['title'] ?? '' );
				$input[ "{$ours}_{$name}_desc" ]    = $plain( $set['metaDescription'] ?? '' );
				$input[ "{$ours}_{$name}_noindex" ] = isset( $set['show'] ) && ! $set['show'];
			}
		}
		$this->fill_settings( $input );
	}

	private function seopress_settings() {
		$t     = (array) get_option( 'seopress_titles_option_name', array() );
		$s     = (array) get_option( 'seopress_social_option_name', array() );
		$a     = (array) get_option( 'seopress_advanced_option_name', array() );
		$on    = static fn( $set, $key ) => ! empty( $set[ $key ] ) ?: ''; // '' means "not set", so nothing of ours is changed.
		$input = array(
			'verify_google'     => $a['seopress_advanced_advanced_google'] ?? '',
			'verify_bing'       => $a['seopress_advanced_advanced_bing'] ?? '',
			'verify_yandex'     => $a['seopress_advanced_advanced_yandex'] ?? '',
			'verify_pinterest'  => $a['seopress_advanced_advanced_pinterest'] ?? '',
			'category_base_off' => $on( $a, 'seopress_advanced_advanced_category_url' ),
			'clean_media'       => $on( $a, 'seopress_advanced_advanced_attachments' ),
			'clean_emoji'       => $on( $a, 'seopress_advanced_advanced_emoji' ),
			'404_title'         => $t['seopress_titles_archives_404_title'] ?? '',
			'search_title'      => $t['seopress_titles_archives_search_title'] ?? '',
			'author_title'      => $t['seopress_titles_archives_author_title'] ?? '',
			'author_desc'       => $t['seopress_titles_archives_author_desc'] ?? '',
			'author_noindex'    => $on( $t, 'seopress_titles_archives_author_noindex' ),
			'author_off'        => $on( $t, 'seopress_titles_archives_author_disable' ),
			'date_title'        => $t['seopress_titles_archives_date_title'] ?? '',
			'date_off'          => $on( $t, 'seopress_titles_archives_date_disable' ),
			'site_alt_name'     => $t['seopress_titles_home_site_title_alt'] ?? '',
			'og_image'          => $s['seopress_social_facebook_img'] ?? '',
			'org_desc'          => $s['seopress_social_knowledge_desc'] ?? '',
			'org_email'         => $s['seopress_social_knowledge_email'] ?? '',
			'org_phone'         => $s['seopress_social_knowledge_phone'] ?? '',
			'org_legal'         => $s['seopress_social_knowledge_legal_name'] ?? '',
			'org_founded'       => $s['seopress_social_knowledge_founding_date'] ?? '',
			'org_size'          => $s['seopress_social_knowledge_employees'] ?? '',
			'org_tax'           => $s['seopress_social_knowledge_tax_id'] ?? '',
			'social_other'      => trim( ( $s['seopress_social_accounts_pinterest'] ?? '' ) . "\n" . ( $s['seopress_social_accounts_extra'] ?? '' ) ),
			'separator'        => $t['seopress_titles_sep'] ?? '',
			'home_title'       => $t['seopress_titles_home_site_title'] ?? '',
			'home_desc'        => $t['seopress_titles_home_site_desc'] ?? '',
			'org_type'         => 'Person' === ( $s['seopress_social_knowledge_type'] ?? '' ) ? 'person' : '',
			'org_name'         => $s['seopress_social_knowledge_name'] ?? '',
			'org_logo'         => $s['seopress_social_knowledge_img'] ?? '',
			'social_facebook'  => $s['seopress_social_accounts_facebook'] ?? '',
			'social_x'         => $s['seopress_social_accounts_twitter'] ?? '',
			'social_instagram' => $s['seopress_social_accounts_instagram'] ?? '',
			'social_linkedin'  => $s['seopress_social_accounts_linkedin'] ?? '',
			'social_youtube'   => $s['seopress_social_accounts_youtube'] ?? '',
		);
		foreach ( array( 'single' => 'pt', 'tax' => 'tax', 'archive' => 'archive' ) as $theirs => $ours ) {
			foreach ( (array) ( $t[ "seopress_titles_{$theirs}_titles" ] ?? array() ) as $name => $set ) {
				$input[ "{$ours}_{$name}_title" ]   = $set['title'] ?? '';
				$input[ "{$ours}_{$name}_desc" ]    = $set['description'] ?? '';
				$input[ "{$ours}_{$name}_noindex" ] = ! empty( $set['noindex'] );
			}
		}
		$this->fill_settings( $input );
	}

	private function seopress_terms() {
		global $wpdb;
		foreach ( $wpdb->get_col( "SELECT DISTINCT term_id FROM $wpdb->termmeta WHERE meta_key LIKE '\_seopress\_%'" ) as $id ) {
			$get               = static fn( $key ) => get_term_meta( $id, $key, true );
			$values            = array_map( $get, self::META['seopress'] );
			$values['noindex'] = 'yes' === $get( '_seopress_robots_index' ) ? '1' : '';
			unset( $values['primary_term'] );
			$this->fill( 'term', (int) $id, $values );
		}
	}

	/* ---------- Redirects ---------- */

	private function redirects( $source ) {
		global $wpdb;
		$list = array();
		if ( 'yoast' === $source ) {
			// The "redirect" box on a single post.
			foreach ( $wpdb->get_results( "SELECT m.post_id, m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = '_yoast_wpseo_redirect' AND m.meta_value <> ''" ) as $r ) {
				$list[] = array( (string) get_permalink( (int) $r->post_id ), $r->meta_value, 301, false );
			}
			foreach ( (array) get_option( 'wpseo-premium-redirects-base', array() ) as $r ) {
				if ( is_array( $r ) ) {
					$list[] = array( $r['origin'] ?? '', $r['url'] ?? '', $r['type'] ?? 301, 'regex' === ( $r['format'] ?? '' ) );
				}
			}
		} elseif ( 'rankmath' === $source && $this->has_table( 'rank_math_redirections' ) ) {
			foreach ( $wpdb->get_results( "SELECT sources, url_to, header_code FROM {$wpdb->prefix}rank_math_redirections WHERE status = 'active'" ) as $r ) {
				foreach ( (array) maybe_unserialize( $r->sources ) as $s ) {
					$how = $s['comparison'] ?? 'exact';
					if ( in_array( $how, array( 'exact', 'regex' ), true ) ) {
						$list[] = array( $s['pattern'] ?? '', $r->url_to, $r->header_code, 'regex' === $how );
					} else {
						$quoted = preg_quote( ltrim( $s['pattern'] ?? '', '/' ), '~' );
						$list[] = array( array( 'start' => "^/$quoted", 'end' => "$quoted/?$", 'contains' => $quoted )[ $how ] ?? $quoted, $r->url_to, $r->header_code, true );
					}
				}
			}
		} elseif ( 'redirection' === $source ) {
			foreach ( $wpdb->get_results( "SELECT url, action_data, action_code, action_type, regex FROM {$wpdb->prefix}redirection_items WHERE status = 'enabled' AND match_type = 'url' AND action_type IN ( 'url', 'error' )" ) as $r ) {
				$list[] = array( $r->url, $r->action_data, $r->action_code, (bool) $r->regex );
			}
		}
		if ( 'seopress' === $source ) {
			// Their redirect manager keeps each old address as the title of a hidden post.
			$rows = $wpdb->get_results( "SELECT p.ID, p.post_type, p.post_title, v.meta_value AS target FROM $wpdb->posts p JOIN $wpdb->postmeta e ON e.post_id = p.ID AND e.meta_key = '_seopress_redirections_enabled' AND e.meta_value = 'yes' LEFT JOIN $wpdb->postmeta v ON v.post_id = p.ID AND v.meta_key = '_seopress_redirections_value' WHERE p.post_status = 'publish'" );
			foreach ( $rows as $row ) {
				$list[] = array( 'seopress_404' === $row->post_type ? '/' . ltrim( $row->post_title, '/' ) : (string) get_permalink( $row->ID ), (string) $row->target, get_post_meta( $row->ID, '_seopress_redirections_type', true ) ?: 301, 'yes' === get_post_meta( $row->ID, '_seopress_redirections_enabled_regex', true ) );
			}
		}
		$patterns = array_flip( Redirects::patterns() );
		$count    = 0;
		foreach ( $list as $r ) {
			if ( $r[3] ? isset( $patterns[ $r[0] ] ) : (bool) Redirects::match( Redirects::normalize( $r[0] ) ) ) {
				continue; // Already handled here.
			}
			$count += is_wp_error( Redirects::save( array( 'source' => $r[0], 'target' => $r[1], 'code' => (int) $r[2], 'is_regex' => $r[3] ) ) ) ? 0 : 1;
		}
		return $count;
	}
}
