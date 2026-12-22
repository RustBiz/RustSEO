<?php
namespace RustSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Per-post and per-term SEO fields.
 *
 * Each field is its own meta row (`_rustseo_title`), so queries stay simple.
 * Over REST they travel as one object, `rustseo`, which works for every
 * public post type, including those without "custom-fields" support.
 *
 * To add a field: add a line to MAP. It is stored, sanitised, exposed over REST
 * and loaded into the editor from there.
 */
final class Fields {

	const PREFIX = '_rustseo_';

	/** id => [ type, advanced? ]. Advanced fields need a higher role by default. */
	const MAP = array(
		'title'          => array( 'text', false ),
		'description'    => array( 'text', false ),
		'focus'          => array( 'text', false ), // Comma separated; the first is the main keyphrase.
		'og_title'       => array( 'text', false ),
		'og_description' => array( 'text', false ),
		'og_image'       => array( 'url', false ),
		'x_title'        => array( 'text', false ),
		'x_description'  => array( 'text', false ),
		'x_image'        => array( 'url', false ),
		'cornerstone'    => array( 'flag', false ),
		'primary_term'   => array( 'int', false ),
		'score'          => array( 'int', false ),  // 0-100, saved by the analysis engine.
		'readability'    => array( 'int', false ),
		'crumb'          => array( 'text', false ),
		'noindex'        => array( 'tri', true ),   // '' = type default, '1' = noindex, '0' = index.
		'nofollow'       => array( 'flag', true ),
		'robots'         => array( 'robots', true ), // Comma list: noarchive,nosnippet,noimageindex.
		'canonical'      => array( 'url', true ),
		'schema_page'    => array( 'word', true ),
		'schema_article' => array( 'word', true ),
		'things'         => array( 'things', true ), // What the page is about; see Schema\Types.
		'schema_custom'  => array( 'json', true ),
	);

	public static function hooks() {
		add_action( 'rest_api_init', array( self::class, 'register_rest' ) );
	}

	/** May this user edit canonical, robots and schema? */
	public static function can_edit_advanced() {
		return current_user_can( Settings::get( 'advanced_for_all' ) ? 'edit_posts' : 'rustseo_advanced' );
	}

	public static function get( $kind, $id, $field ) {
		return $id ? (string) get_metadata( $kind, $id, self::PREFIX . $field, true ) : '';
	}

	/** Every field as an object for the editor. */
	public static function all( $kind, $id ) {
		$out = array();
		foreach ( self::MAP as $field => $_ ) {
			$out[ $field ] = self::get( $kind, $id, $field );
		}
		return $out;
	}

	/**
	 * Save fields. The caller must already have checked edit rights on the object;
	 * this only enforces the extra rule for advanced fields.
	 *
	 * @param bool $trusted Skip the advanced-field check (importer).
	 */
	public static function save( $kind, $id, array $values, $trusted = false ) {
		$advanced = $trusted || self::can_edit_advanced();
		foreach ( $values as $field => $value ) {
			if ( ! isset( self::MAP[ $field ] ) || ( self::MAP[ $field ][1] && ! $advanced ) ) {
				continue;
			}
			$value = self::sanitize( self::MAP[ $field ][0], $value );
			if ( '' === $value ) {
				delete_metadata( $kind, $id, self::PREFIX . $field );
			} else {
				update_metadata( $kind, $id, self::PREFIX . $field, wp_slash( $value ) );
			}
		}
		// Scores change nothing a visitor sees, so they don't make stored pages stale.
		if ( array_diff( array_keys( $values ), array( 'score', 'readability' ) ) ) {
			do_action( 'rustseo_fields_saved', $kind, $id );
		} else {
			do_action( 'rustseo_scores_saved', $kind, $id );
		}
	}

	private static function sanitize( $type, $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );
		switch ( $type ) {
			case 'url':
				return esc_url_raw( $value );
			case 'flag':
				return in_array( $value, array( '1', 'true' ), true ) ? '1' : '';
			case 'tri':
				return in_array( $value, array( '0', '1' ), true ) ? $value : '';
			case 'int':
				return '' === $value ? '' : (string) max( 0, (int) $value );
			case 'word':
				return preg_replace( '/[^A-Za-z]/', '', $value );
			case 'robots':
				return implode( ',', array_intersect( array( 'noarchive', 'nosnippet', 'noimageindex' ), explode( ',', $value ) ) );
			case 'things':
				return \RustSEO\Schema\Things::sanitize( $value );
			case 'json':
				// Re-encoded rather than stored raw, so it can never close the script tag.
				$data = json_decode( $value, true );
				return is_array( $data ) && $data ? wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_PRETTY_PRINT ) : '';
			default:
				return Text::line( $value );
		}
	}

	public static function register_rest() {
		$schema = array(
			'description' => 'RustSEO fields',
			'type'        => 'object',
			'context'     => array( 'edit' ), // Never exposed to the public.
		);
		register_rest_field(
			array_keys( Plugin::post_types() ),
			'rustseo',
			array(
				'get_callback'    => static fn( $post ) => current_user_can( 'edit_post', $post['id'] ) ? self::all( 'post', $post['id'] ) : null,
				'update_callback' => static function ( $value, $post ) {
					if ( is_array( $value ) && current_user_can( 'edit_post', $post->ID ) ) {
						self::save( 'post', $post->ID, $value );
					}
				},
				'schema'          => $schema,
			)
		);
	}
}
