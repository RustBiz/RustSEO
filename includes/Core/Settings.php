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
			'checks', 'hours', 'posts' => array(),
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
			case 'hours':
				$clean = array();
				foreach ( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ) as $day ) {
					$row   = is_array( $value ) ? ( $value[ $day ] ?? array() ) : array();
					$open  = (string) ( $row['open'] ?? '' );
					$close = (string) ( $row['close'] ?? '' );
					if ( preg_match( '/^\d\d:\d\d$/', $open ) && preg_match( '/^\d\d:\d\d$/', $close ) ) {
						$clean[ $day ] = compact( 'open', 'close' );
					}
				}
				return $clean;
			default:
				return Text::line( $value );
		}
	}
}
