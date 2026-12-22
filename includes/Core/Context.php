<?php
namespace RustSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the current public page. Head tags, social cards, schema and
 * breadcrumbs all read from here, so they always agree with each other.
 *
 * kind: home | post | term | author | date | archive (post type) | search | 404
 */
final class Context {

	private static $current = null;

	/** True for the page being viewed, which may be page 2 or later of a list. */
	public $live = false;

	public $kind = '404';
	/** @var \WP_Post|\WP_Term|\WP_User|\WP_Post_Type|null */
	public $object = null;

	/** The address asks for several terms at once, like /category/hens,ducks/. */
	public $mixed = false;

	public static function current() {
		if ( null === self::$current ) {
			$ctx       = new self();
			$ctx->live = true;
			$ctx->detect();
			if ( ! did_action( 'template_redirect' ) ) {
				return $ctx; // Too early to cache: the query may still change.
			}
			self::$current = $ctx;
		}
		return self::$current;
	}

	/** Describe something other than the page being viewed: previews, REST, indexing. */
	public static function make( $kind, $object = null ) {
		$ctx         = new self();
		$ctx->kind   = $kind;
		$ctx->object = $object;
		return $ctx;
	}

	public static function for_post( $post ) {
		return self::make( 'post', $post );
	}

	/** Page number of a paginated list or split post; 1 unless this is the live page. */
	public function page_number() {
		return $this->live ? max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) ) : 1;
	}

	private function detect() {
		$object = get_queried_object();
		if ( is_404() ) {
			$this->kind = '404';
		} elseif ( is_search() ) {
			$this->kind = 'search';
		} elseif ( is_front_page() && is_home() ) {
			$this->kind = 'home';
		} elseif ( is_singular() || ( is_home() && $object instanceof \WP_Post ) ) {
			$this->kind   = 'post';
			$this->object = $object instanceof \WP_Post ? $object : get_post();
		} elseif ( is_home() ) {
			$this->kind = 'home';
		} elseif ( ( is_category() || is_tag() || is_tax() ) && $object instanceof \WP_Term ) {
			$this->kind   = 'term';
			$this->object = $object;
			$this->mixed  = count( $GLOBALS['wp_query']->tax_query->queried_terms[ $object->taxonomy ]['terms'] ?? array() ) > 1;
		} elseif ( is_author() ) {
			$this->kind   = 'author';
			$this->object = $object instanceof \WP_User ? $object : get_userdata( (int) get_query_var( 'author' ) );
		} elseif ( is_post_type_archive() ) {
			$this->kind   = 'archive';
			$type         = get_query_var( 'post_type' );
			$this->object = get_post_type_object( is_array( $type ) ? reset( $type ) : $type );
			// WooCommerce and friends use a real page as the archive; treat it as that page.
			if ( function_exists( 'is_shop' ) && is_shop() ) {
				$shop = get_post( wc_get_page_id( 'shop' ) );
				if ( $shop ) {
					$this->kind   = 'post';
					$this->object = $shop;
				}
			}
		} elseif ( is_date() ) {
			$this->kind = 'date';
		}
		if ( 'post' === $this->kind && ! $this->object ) {
			$this->kind = '404';
		}
	}

	public function is_front() {
		return 'home' === $this->kind || ( 'post' === $this->kind && (int) get_option( 'page_on_front' ) === $this->object->ID && 'page' === get_option( 'show_on_front' ) );
	}

	/** Read an SEO field saved on this page's post or term. */
	public function field( $name ) {
		return match ( $this->kind ) {
			'post'  => Fields::get( 'post', $this->object->ID, $name ),
			'term'  => Fields::get( 'term', $this->object->term_id, $name ),
			default => '',
		};
	}

	/** Settings key prefix for this page's template: "pt_post", "tax_category", "author"... */
	private function setting( $suffix ) {
		$key = match ( $this->kind ) {
			'post'    => $this->is_front() ? 'home' : 'pt_' . $this->object->post_type,
			'term'    => 'tax_' . $this->object->taxonomy,
			'archive' => 'archive_' . ( $this->object->name ?? '' ),
			default   => $this->kind,
		};
		return Settings::get( $key . '_' . $suffix );
	}

	public function replace( $template ) {
		$args = array( 'archive' => $this->archive_name(), 'page' => $this->page_number() );
		if ( 'post' === $this->kind ) {
			$args['post'] = $this->object;
		} elseif ( 'term' === $this->kind ) {
			$args['term'] = $this->object;
		} elseif ( 'author' === $this->kind && $this->object ) {
			$args['user'] = $this->object;
		} elseif ( 'archive' === $this->kind && $this->object ) {
			$args['type'] = $this->object->name;
		}
		return Variables::replace( $template, $args );
	}

	private function archive_name() {
		if ( 'archive' === $this->kind ) {
			return $this->object->labels->name ?? '';
		}
		if ( 'date' === $this->kind ) {
			if ( is_day() ) {
				return get_the_date();
			}
			return is_month() ? get_the_date( 'F Y' ) : get_the_date( 'Y' );
		}
		return '';
	}

	/** The template with the {tags} still in it. Previews fill it in live. */
	public function title_template() {
		return $this->field( 'title' ) ?: $this->setting( 'title' ) ?: '%%title%% %%page%% %%sep%% %%sitename%%';
	}

	public function description_template() {
		return $this->field( 'description' ) ?: $this->setting( 'desc' );
	}

	public function title() {
		return apply_filters( 'rustseo_title', $this->replace( $this->title_template() ), $this );
	}

	public function description() {
		return apply_filters( 'rustseo_description', $this->replace( $this->description_template() ), $this );
	}

	/** Short name without the site suffix, for schema and breadcrumbs. */
	public function name() {
		return match ( $this->kind ) {
			'post'           => html_entity_decode( wp_strip_all_tags( $this->object->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'term'           => html_entity_decode( $this->object->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'author'         => $this->object->display_name ?? '',
			'archive', 'date' => $this->archive_name(),
			/* translators: %s: search phrase */
			'search'         => sprintf( __( 'Search results for "%s"', 'rustseo' ), get_search_query( false ) ),
			'404'            => __( 'Page not found', 'rustseo' ),
			default          => get_bloginfo( 'name' ),
		};
	}

	public function is_noindex() {
		if ( in_array( $this->kind, array( '404', 'search' ), true ) ) {
			return true;
		}
		if ( 'post' === $this->kind && 'publish' !== $this->object->post_status && 'inherit' !== $this->object->post_status ) {
			return true;
		}
		// Endless combinations of terms, and authors who have published nothing, are not worth a search result.
		if ( $this->mixed || ( 'author' === $this->kind && $this->object && ! (int) count_user_posts( $this->object->ID, array_keys( Plugin::post_types() ), true ) ) ) {
			return true;
		}
		$own = $this->field( 'noindex' );
		return '' !== $own ? '1' === $own : (bool) $this->setting( 'noindex' );
	}

	/** Address of this page without pagination or a custom canonical. */
	public function url() {
		$url = match ( $this->kind ) {
			'home'    => home_url( '/' ),
			'post'    => get_permalink( $this->object ),
			'term'    => get_term_link( $this->object ),
			'author'  => $this->object ? get_author_posts_url( $this->object->ID ) : '',
			'archive' => $this->object ? get_post_type_archive_link( $this->object->name ) : '',
			'date'    => is_day()
				? get_day_link( get_query_var( 'year' ), get_query_var( 'monthnum' ), get_query_var( 'day' ) )
				: ( is_month() ? get_month_link( get_query_var( 'year' ), get_query_var( 'monthnum' ) ) : get_year_link( get_query_var( 'year' ) ) ),
			'search'  => get_search_link(),
			default   => '',
		};
		return is_string( $url ) ? $url : '';
	}

	public function canonical() {
		$custom = $this->field( 'canonical' );
		if ( $custom ) {
			return $custom;
		}
		$url   = $this->url();
		$paged = $this->live ? (int) get_query_var( 'paged' ) : 0;
		$page  = $this->live ? (int) get_query_var( 'page' ) : 0;
		if ( $url && $paged > 1 ) {
			$url = get_option( 'permalink_structure' )
				? user_trailingslashit( trailingslashit( $url ) . $GLOBALS['wp_rewrite']->pagination_base . '/' . $paged, 'paged' )
				: add_query_arg( 'paged', $paged, $url );
		} elseif ( $url && $page > 1 && 'post' === $this->kind && $page <= 1 + substr_count( $this->object->post_content, '<!--nextpage-->' ) ) {
			// WordPress answers any page number, so /post/99/ falls back to the post itself.
			$url = (string) wp_get_canonical_url( $this->object );
		}
		return apply_filters( 'rustseo_canonical', $url, $this );
	}

	/** Best image for sharing: [ url, width, height, alt ] or null. */
	public function image() {
		$url = $this->field( 'og_image' );
		if ( $url ) {
			return self::image_data( $url );
		}
		if ( 'post' === $this->kind && '' === $this->object->post_password ) {
			$thumb = get_post_thumbnail_id( $this->object );
			if ( $thumb ) {
				return self::image_data( $thumb );
			}
			if ( preg_match( '/<img[^>]+src=["\']([^"\']+)["\']/i', $this->object->post_content, $m ) && ! str_starts_with( $m[1], 'data:' ) ) {
				return self::image_data( $m[1] );
			}
		}
		if ( 'home' === $this->kind && Settings::get( 'home_og_image' ) ) {
			return self::image_data( Settings::get( 'home_og_image' ) );
		}
		$default = Settings::get( 'og_image' );
		if ( $default ) {
			return self::image_data( $default );
		}
		// "404" means no picture rather than a grey silhouette for authors without one.
		if ( 'author' === $this->kind && $this->object && get_option( 'show_avatars' ) ) {
			$avatar = get_avatar_data( $this->object->ID, array( 'size' => 500, 'default' => '404' ) );
			if ( $avatar['found_avatar'] && $avatar['url'] ) {
				return array( 'url' => $avatar['url'], 'width' => 500, 'height' => 500, 'alt' => $this->object->display_name, 'type' => '' );
			}
		}
		return null;
	}

	/** @param int|string $image Attachment id or URL. */
	public static function image_data( $image ) {
		$id = is_int( $image ) || ctype_digit( (string) $image ) ? (int) $image : 0;
		if ( ! $id ) {
			// Looking an address up in the library is slow, so remember the answer.
			$key = 'rustseo_img_' . md5( $image );
			$id  = get_transient( $key );
			if ( false === $id ) {
				$id = attachment_url_to_postid( $image );
				set_transient( $key, (int) $id, WEEK_IN_SECONDS );
			}
			$id = (int) $id;
		}
		$src = $id ? wp_get_attachment_image_src( $id, 'full' ) : null;
		if ( ! $src ) {
			return is_string( $image ) && ! ctype_digit( $image ) ? array( 'url' => $image, 'width' => 0, 'height' => 0, 'alt' => '', 'type' => (string) wp_check_filetype( (string) wp_parse_url( $image, PHP_URL_PATH ) )['type'] ) : null;
		}
		return array(
			'url'    => $src[0],
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'type'   => (string) wp_check_filetype( (string) wp_parse_url( $src[0], PHP_URL_PATH ) )['type'],
		);
	}
}
