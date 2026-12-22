<?php
namespace RustSEO\Schema;

use RustSEO\Core\Text;

defined( 'ABSPATH' ) || exit;

/** Turns the forms from Types.php into schema. */
class Things extends Piece {

	/** Saved entries: [ { type, kind, values: { path: value } } ]. */
	private function entries() {
		$list = json_decode( $this->ctx->field( 'things' ), true );
		return is_array( $list ) ? $list : array();
	}

	public function needed() {
		return 'post' === $this->ctx->kind && (bool) $this->entries();
	}

	/** Keep only known types and fields, cleaned by control. Returns JSON or ''. */
	public static function sanitize( $json ) {
		$types = Types::all();
		$out   = array();
		foreach ( array_slice( (array) json_decode( (string) $json, true ), 0, 10 ) as $entry ) {
			$type = $types[ $entry['type'] ?? '' ] ?? null;
			if ( ! $type ) {
				continue;
			}
			$values = array();
			foreach ( $type['fields'] as $path => $field ) {
				$value = $entry['values'][ $path ] ?? '';
				$value = is_scalar( $value ) ? self::clean( (string) $value, $field[1] ) : '';
				if ( '' !== $value ) {
					$values[ $path ] = $value;
				}
			}
			$kind  = in_array( $entry['kind'] ?? '', $type['kinds'] ?? array(), true ) ? $entry['kind'] : '';
			$name  = Text::line( is_scalar( $entry['name'] ?? '' ) ? $entry['name'] ?? '' : '' );
			$out[] = array( 'type' => $entry['type'], 'kind' => $kind, 'name' => $name, 'values' => (object) $values );
		}
		return $out ? wp_json_encode( $out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) : '';
	}

	private static function clean( $value, $control ) {
		if ( is_array( $control ) ) {
			return array_key_exists( $value, $control ) ? $value : '';
		}
		return match ( $control ) {
			'url', 'image'           => esc_url_raw( trim( $value ) ),
			'number'                 => is_numeric( $value ) ? (string) ( 0 + $value ) : '',
			'minutes'                => (int) $value > 0 ? (string) (int) $value : '',
			'date'                   => preg_match( '/^\d{4}-\d\d-\d\d$/', $value ) ? $value : '',
			'datetime'               => preg_match( '/^\d{4}-\d\d-\d\d(T\d\d:\d\d)?$/', $value ) ? $value : '',
			'lines', 'steps', 'long' => sanitize_textarea_field( $value ),
			default                  => Text::line( $value ),
		};
	}

	private static function convert( $value, $control ) {
		$lines = static fn() => array_values( array_filter( array_map( 'trim', explode( "\n", $value ) ) ) );
		return match ( is_array( $control ) ? 'choice' : $control ) {
			'number'   => 0 + $value,
			'minutes'  => 'PT' . (int) $value . 'M',
			// Times are typed in the site's own time zone.
			'datetime' => str_contains( $value, 'T' ) ? ( new \DateTimeImmutable( $value, wp_timezone() ) )->format( DATE_W3C ) : $value,
			'lines'    => $lines(),
			'steps'    => array_map( static fn( $s ) => array( '@type' => 'HowToStep', 'text' => $s ), $lines() ),
			default    => $value,
		};
	}

	public function build() {
		$types = Types::all();
		$nodes = array();
		foreach ( $this->entries() as $i => $entry ) {
			$type = $types[ $entry['type'] ?? '' ] ?? null;
			if ( ! $type ) {
				continue;
			}
			$values = $entry['values'] ?? array();
			// Half-filled schema causes errors in Search Console, so wait until it is complete. The editor says what is missing.
			foreach ( $type['fields'] as $path => $field ) {
				if ( ! empty( $field[2] ) && '' === (string) ( $values[ $path ] ?? '' ) ) {
					continue 2;
				}
			}
			$node = array(
				'@type'            => ( $entry['kind'] ?? '' ) ?: $entry['type'],
				'@id'              => $this->url() . '#' . strtolower( $entry['type'] ) . ( $i ? '-' . ( $i + 1 ) : '' ),
				'name'             => ( $entry['name'] ?? '' ) ?: $this->ctx->name(),
				'description'      => $this->ctx->description(),
				'url'              => $this->url(),
				'image'            => $this->ctx->image() ? $this->ref( '#primaryimage' ) : '',
				'mainEntityOfPage' => $this->ref( '#webpage' ),
			);
			foreach ( $type['fields'] as $path => $field ) {
				if ( isset( $values[ $path ] ) && '' !== $values[ $path ] ) {
					self::put( $node, explode( '.', $path ), self::convert( $values[ $path ], $field[1] ), $type['nest'] ?? array() );
				}
			}
			$nodes[] = $this->finish( $node, $entry['type'] );
		}
		return $nodes;
	}

	/** Set node[a][b] = value, giving each new nested object its type. */
	private static function put( &$node, $keys, $value, $nest ) {
		$at   = &$node;
		$path = '';
		foreach ( array_slice( $keys, 0, -1 ) as $key ) {
			$path = ltrim( "$path.$key", '.' );
			if ( ! isset( $at[ $key ] ) ) {
				$at[ $key ] = array( '@type' => $nest[ $path ] ?? 'Thing' );
			}
			$at = &$at[ $key ];
		}
		$at[ end( $keys ) ] = $value;
	}

	/** The few rules that depend on the type. */
	private function finish( $node, $type ) {
		$owner = array( '@id' => Owner::id() );
		if ( 'JobPosting' === $type ) {
			unset( $node['name'] );
			$node['hiringOrganization'] = $owner;
			$node['description']        = ( '' === $this->ctx->object->post_password ? Text::plain( $this->ctx->object->post_content ) : '' ) ?: $node['description'];
		} elseif ( 'Review' === $type ) {
			$node['author']                    = array( '@id' => Author::id( $this->ctx->object->post_author ), '@type' => 'Person', 'name' => get_the_author_meta( 'display_name', $this->ctx->object->post_author ) );
			$node['reviewRating']['ratingValue'] = min( 5, max( 1, $node['reviewRating']['ratingValue'] ) );
			$node['reviewRating']['bestRating']  = 5;
		} elseif ( in_array( $type, array( 'Service', 'Course' ), true ) && ! isset( $node['provider'] ) ) {
			$node['provider'] = $owner;
		} elseif ( 'Recipe' === $type ) {
			$node['author'] = array( '@type' => 'Person', 'name' => get_the_author_meta( 'display_name', $this->ctx->object->post_author ) );
		} elseif ( 'Event' === $type && ! isset( $node['eventStatus'] ) ) {
			$node['eventStatus'] = 'https://schema.org/EventScheduled';
		}
		// A price means nothing without a currency.
		if ( isset( $node['offers']['price'] ) && empty( $node['offers']['priceCurrency'] ) ) {
			$node['offers']['priceCurrency'] = apply_filters( 'rustseo_default_currency', function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD' );
		}
		return $node;
	}
}
