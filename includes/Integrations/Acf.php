<?php
namespace RustSEO\Integrations;

use RustSEO\Core\Module;

defined( 'ABSPATH' ) || exit;

/** Advanced Custom Fields: text kept in fields counts in the writing checks and links. */
class Acf extends Module {

	const TEXT = array( 'text', 'textarea', 'wysiwyg' );

	public function hooks() {
		add_filter( 'rustseo_page_html', array( $this, 'add' ), 20, 2 );
		add_filter( 'rustseo_page_extra', array( $this, 'add' ), 20, 2 );
	}

	public function add( $html, $post ) {
		if ( ! function_exists( 'get_field_objects' ) ) {
			return $html;
		}
		foreach ( (array) get_field_objects( $post->ID ) as $field ) {
			if ( is_array( $field ) ) {
				$html .= self::read( $field, $field['value'] ?? null );
			}
		}
		return $html;
	}

	/** Groups, repeaters and flexible content hold more fields inside. */
	private static function read( $field, $value ) {
		$type = $field['type'] ?? '';
		if ( in_array( $type, self::TEXT, true ) ) {
			return is_string( $value ) && '' !== $value ? "\n" . ( 'wysiwyg' === $type ? $value : '<p>' . esc_html( $value ) . '</p>' ) : '';
		}
		if ( ! is_array( $value ) ) {
			return '';
		}
		$html = '';
		if ( 'group' === $type || 'repeater' === $type ) {
			foreach ( 'group' === $type ? array( $value ) : $value as $row ) {
				foreach ( $field['sub_fields'] ?? array() as $sub ) {
					$html .= self::read( $sub, $row[ $sub['name'] ] ?? null );
				}
			}
		} elseif ( 'flexible_content' === $type ) {
			$layouts = array_column( $field['layouts'] ?? array(), null, 'name' );
			foreach ( $value as $row ) {
				foreach ( $layouts[ $row['acf_fc_layout'] ?? '' ]['sub_fields'] ?? array() as $sub ) {
					$html .= self::read( $sub, $row[ $sub['name'] ] ?? null );
				}
			}
		}
		return $html;
	}
}
