<?php
namespace RustSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Template tags for titles and descriptions: "%%title%% %%sep%% %%sitename%%".
 *
 * To add one: add it to LABELS and to values(), or use the
 * `rustseo_variables` filter.
 */
final class Variables {

	/** Shown as insertable chips on the settings screen. */
	const LABELS = array(
		'title'            => 'Post or page title',
		'sitename'         => 'Site name',
		'tagline'          => 'Site tagline',
		'sep'              => 'Separator',
		'excerpt'          => 'Excerpt or first lines',
		'category'         => 'Main category',
		'tag'              => 'First tag',
		'author'           => 'Author name',
		'date'             => 'Publish date',
		'modified'         => 'Last updated date',
		'year'             => 'Current year',
		'focus'            => 'Focus keyphrase',
		'parent'           => 'Parent page title',
		'term'             => 'Category, tag or term name',
		'term_description' => 'Term description',
		'archive'          => 'Archive name',
		'search'           => 'Search phrase',
		'page'             => 'Page number, on page 2 and up',
	);

	/** Every tag with its name. Add-ons add theirs with the filter. */
	public static function labels() {
		return apply_filters( 'rustseo_variable_labels', self::LABELS );
	}

	/** @param array $context 'post' => WP_Post, 'term' => WP_Term, 'user' => WP_User, 'archive' => string, 'page' => int. */
	public static function replace( $template, array $context = array() ) {
		$template = (string) $template;
		if ( ! str_contains( $template, '%%' ) ) {
			return trim( $template );
		}
		$values = self::values( $context );
		$text   = preg_replace_callback(
			'/%%([a-z_]+)(?::([\w-]+))?%%/i',
			static function ( $m ) use ( $values, $context ) {
				// %%field:my_key%% reads a custom field. Protected (underscore) keys stay private.
				if ( 'field' === $m[1] && isset( $m[2] ) ) {
					$post = $context['post'] ?? null;
					$val  = $post && ! is_protected_meta( $m[2], 'post' ) ? get_post_meta( $post->ID, $m[2], true ) : '';
					return is_scalar( $val ) ? wp_strip_all_tags( (string) $val ) : '';
				}
				$value = $values[ $m[1] ] ?? '';
				return $value instanceof \Closure ? (string) $value() : (string) $value;
			},
			$template
		);
		// Tidy up separators left stranded by empty tags: "Hello | | Site", "Hello |".
		$sep  = preg_quote( self::sep(), '/' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		$text = preg_replace( "/(\s$sep)+(?=\s$sep(\s|$))/u", '', $text );
		return trim( preg_replace( "/^\s*$sep\s+|\s+$sep\s*$/u", '', $text ) );
	}

	public static function sep() {
		return Settings::get( 'separator' ) ?: '-';
	}

	private static function decode( $text ) {
		return html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/** Expensive values are closures, so they only run if the tag is used. */
	private static function values( $context ) {
		$post = $context['post'] ?? null;
		$term = $context['term'] ?? null;
		$user = $context['user'] ?? null;

		$values = array(
			'sitename' => self::decode( get_bloginfo( 'name' ) ),
			'tagline'  => self::decode( get_bloginfo( 'description' ) ),
			'sep'      => self::sep(),
			'year'     => wp_date( 'Y' ),
			'archive'  => self::decode( $context['archive'] ?? '' ),
			'search'   => static fn() => get_search_query( false ),
			'page'     => static function () use ( $context ) {
				$page = $context['page'] ?? 1;
				/* translators: %d: page number */
				return $page > 1 ? sprintf( __( 'Page %d', 'rustseo' ), $page ) : '';
			},
		);
		if ( $post ) {
			$values += array(
				'title'    => self::decode( $post->post_title ),
				'excerpt'  => static fn() => self::excerpt( $post ),
				'category' => static fn() => self::decode( self::primary_term( $post )->name ?? '' ),
				'tag'      => static function () use ( $post ) {
					$tags = get_the_terms( $post, 'post_tag' );
					return is_array( $tags ) ? self::decode( $tags[0]->name ) : '';
				},
				'author'   => static fn() => get_the_author_meta( 'display_name', $post->post_author ),
				'date'     => static fn() => get_the_date( '', $post ),
				'modified' => static fn() => get_the_modified_date( '', $post ),
				'focus'    => static fn() => trim( explode( ',', Fields::get( 'post', $post->ID, 'focus' ) )[0] ),
				'parent'   => static fn() => $post->post_parent ? self::decode( get_post( $post->post_parent )->post_title ?? '' ) : '',
			);
		}
		if ( $term ) {
			$values['term']             = self::decode( $term->name );
			$values['title']            = $values['term'];
			$values['term_description'] = Text::clip( Text::plain( $term->description ) );
		}
		if ( $user ) {
			$values['author'] = $user->display_name;
			$values['title']  = $user->display_name;
		}
		return apply_filters( 'rustseo_variables', $values, $context );
	}

	/** Written excerpt if there is one, otherwise the opening of the content. */
	public static function excerpt( $post, $max = 155 ) {
		if ( '' !== $post->post_password ) {
			return '';
		}
		$source = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : preg_replace( '#<(h[1-6]|figcaption)\b[^>]*>.*?</\1>#is', ' ', $post->post_content );
		return Text::clip( Text::plain( $source ), $max );
	}

	/** The term chosen as primary, else the first one, from the type's main hierarchical taxonomy. */
	public static function primary_term( $post ) {
		$tax = self::main_taxonomy( $post->post_type );
		if ( ! $tax ) {
			return null;
		}
		$terms = get_the_terms( $post, $tax );
		if ( ! is_array( $terms ) || ! $terms ) {
			return null;
		}
		$primary = (int) Fields::get( 'post', $post->ID, 'primary_term' );
		foreach ( $terms as $term ) {
			if ( $term->term_id === $primary ) {
				return $term;
			}
		}
		return $terms[0];
	}

	public static function main_taxonomy( $post_type ) {
		if ( 'post' === $post_type ) {
			return 'category';
		}
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $tax ) {
			if ( $tax->public && $tax->hierarchical ) {
				return $tax->name;
			}
		}
		return '';
	}
}
