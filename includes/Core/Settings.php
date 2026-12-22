<?php
namespace RustSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * All settings live in one autoloaded option as a flat array.
 * Only values that differ from the default are stored.
 */
final class Settings {

	const OPTION = 'rustseo';

	private static $values   = null;
	private static $defaults = null;

	/** Drop remembered values, for when the option or the current site changes underneath us. */
	public static function forget() {
		self::$values   = null;
		self::$defaults = null;
	}

	/** Sections declared by every module. */
	public static function sections() {
		$sections = array();
		foreach ( Plugin::modules() as $module ) {
			$sections = array_merge( $sections, $module->settings() );
		}
		/** Add settings sections from another plugin. */
		return apply_filters( 'rustseo_settings', $sections );
	}

	/** Field definitions keyed by id. */
	public static function fields() {
		$fields = array();
		foreach ( self::sections() as $section ) {
			foreach ( $section['fields'] as $field ) {
				$fields[ $field['id'] ] = $field;
			}
		}
		return $fields;
	}

	private static function defaults() {
		if ( null !== self::$defaults ) {
			return self::$defaults;
		}
		$defaults = array();
		foreach ( self::fields() as $id => $field ) {
			$defaults[ $id ] = $field['default'] ?? self::empty_value( $field['type'] );
		}
		// Custom post types may still be registering, so only cache once they are in.
		if ( did_action( 'wp_loaded' ) ) {
			self::$defaults = $defaults;
		}
		return $defaults;
	}

	private static function empty_value( $type ) {
		return match ( $type ) {
			'toggle'          => false,
			'checks', 'posts', 'locations' => array(),
			'number'          => 0,
			default           => '',
		};
	}

	private static function stored() {
		if ( null === self::$values ) {
			self::$values = (array) get_option( self::OPTION, array() );
		}
		return self::$values;
	}

	/** The stored value, or null. Safe before init, when defaults can't be worked out yet. */
	public static function raw( $id ) {
		return self::stored()[ $id ] ?? null;
	}

	public static function get( $id ) {
		$stored = self::stored();
		return $stored[ $id ] ?? ( self::defaults()[ $id ] ?? '' );
	}

	public static function all() {
		$defaults = self::defaults();
		return array_merge( $defaults, array_intersect_key( self::stored(), $defaults ) );
	}

	/** Merge new values in. Unknown ids are ignored; everything is sanitised by field type. */
	public static function update( array $input ) {
		$stored = self::stored();
		$fields = self::fields();
		foreach ( $input as $id => $value ) {
			if ( ! isset( $fields[ $id ] ) ) {
				continue;
			}
			$value   = self::sanitize( $value, $fields[ $id ] );
			$default = $fields[ $id ]['default'] ?? self::empty_value( $fields[ $id ]['type'] );
			if ( $value === $default ) {
				unset( $stored[ $id ] );
			} else {
				$stored[ $id ] = $value;
			}
		}
		update_option( self::OPTION, $stored, true );
		self::$values = $stored;
		do_action( 'rustseo_settings_saved', $stored );
		return self::all();
	}

	private static function sanitize( $value, $field ) {
		switch ( $field['type'] ) {
			case 'toggle':
				return rest_sanitize_boolean( $value );
			case 'number':
				return max( 0, (int) $value );
			case 'select':
				return array_key_exists( (string) $value, $field['options'] ) ? (string) $value : ( $field['default'] ?? '' );
			case 'checks':
				return array_values( array_intersect( array_map( 'strval', (array) $value ), array_map( 'strval', array_keys( $field['options'] ) ) ) );
			case 'posts':
				return array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) $value ) ) ) ), 0, 100 );
			case 'image':
				return esc_url_raw( (string) $value );
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			case 'locations':
				$clean = array_map( static fn( $place ) => self::location( (array) $place, $field['options'] ), array_slice( array_values( (array) $value ), 0, 500 ) );
				return array_values( array_filter( $clean, static fn( $p ) => '' !== $p['name'] . $p['street'] . $p['city'] ) );
			default:
				return Text::line( $value );
		}
	}

	/** One location for the Local SEO add-on, always with every key. */
	private static function location( $place, $types ) {
		$text = static fn( $key ) => Text::line( is_scalar( $place[ $key ] ?? '' ) ? $place[ $key ] ?? '' : '' );
		$out  = array( 'type' => isset( $types[ $place['type'] ?? '' ] ) ? $place['type'] : 'LocalBusiness', 'page' => absint( $place['page'] ?? 0 ), 'hours' => array() );
		foreach ( array( 'name', 'street', 'city', 'region', 'zip', 'country', 'phone', 'email', 'price' ) as $key ) {
			$out[ $key ] = $text( $key );
		}
		foreach ( array( 'lat' => 90, 'lng' => 180 ) as $key => $max ) {
			$out[ $key ] = is_numeric( $text( $key ) ) && abs( (float) $text( $key ) ) <= $max ? $text( $key ) : '';
		}
		foreach ( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ) as $day ) {
			$open  = (string) ( $place['hours'][ $day ]['open'] ?? '' );
			$close = (string) ( $place['hours'][ $day ]['close'] ?? '' );
			if ( preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $open ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $close ) ) {
				$out['hours'][ $day ] = compact( 'open', 'close' );
			}
		}
		return $out;
	}
}
