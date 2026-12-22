<?php
namespace RustSEO\Integrations;

use RustSEO\Core\{Context, Fields, Module, Plugin, Settings};

defined( 'ABSPATH' ) || exit;

/**
 * Elementor: an SEO section in Page Settings, and checks that read the built
 * page rather than the plain copy Elementor leaves in the editor.
 */
class Elementor extends Module {

	/** Our field => [ label, Elementor control type ]. */
	const CONTROLS = array(
		'focus'       => array( 'Focus keyphrase', 'text' ),
		'title'       => array( 'Title in search results', 'text' ),
		'description' => array( 'Description', 'textarea' ),
		'cornerstone' => array( 'Cornerstone page', 'switcher' ),
	);

	public function hooks() {
		add_filter( 'rustseo_page_html', array( $this, 'html' ), 10, 2 );
		add_filter( 'rustseo_page_extra', array( $this, 'extra' ), 10, 2 );
		add_action( 'elementor/documents/register_controls', array( $this, 'controls' ) );
		add_action( 'elementor/document/after_save', array( $this, 'save' ), 10, 2 );
	}

	private static function built( $post ) {
		return did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) && 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true );
	}

	public function html( $html, $post ) {
		if ( ! self::built( $post ) ) {
			return $html;
		}
		try {
			$built = \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( $post->ID );
		} catch ( \Throwable $e ) {
			return $html; // A broken widget shouldn't stop the site check.
		}
		return $built ? preg_replace( '#<style\b.*?</style>#is', '', $built ) : $html;
	}

	public function extra( $extra, $post ) {
		return self::built( $post ) ? $extra . $this->html( '', $post ) : $extra;
	}

	/** Adds our fields under Page Settings. They are stored with the rest of our data, not Elementor's. */
	public function controls( $document ) {
		if ( ! $document instanceof \Elementor\Core\DocumentTypes\PageBase || ! $document->get_main_id() ) {
			return;
		}
		$post = get_post( $document->get_main_id() );
		if ( ! $post || ! isset( Plugin::post_types()[ $post->post_type ] ) ) {
			return;
		}
		$ctx = Context::for_post( $post );
		$document->start_controls_section( 'rustseo', array( 'label' => __( 'SEO', 'rustseo' ), 'tab' => \Elementor\Controls_Manager::TAB_SETTINGS ) );
		foreach ( self::CONTROLS as $field => $control ) {
			$saved = Fields::get( 'post', $post->ID, $field );
			$document->add_control(
				"rustseo_$field",
				array(
					'label'       => __( $control[0], 'rustseo' ), // phpcs:ignore WordPress.WP.I18n -- from CONTROLS.
					'type'        => $control[1],
					'label_block' => 'switcher' !== $control[1],
					'default'     => 'switcher' === $control[1] ? ( '1' === $saved ? 'yes' : '' ) : $saved,
					'placeholder' => 'title' === $field ? $ctx->title() : ( 'description' === $field ? $ctx->description() : '' ),
				)
			);
		}
		$document->end_controls_section();
	}

	public function save( $document, $data ) {
		$id = $document->get_main_id();
		if ( empty( $data['settings'] ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
			return;
		}
		$values = array();
		foreach ( self::CONTROLS as $field => $control ) {
			// Elementor leaves out settings that equal their default, and the default is the saved value.
			if ( array_key_exists( "rustseo_$field", $data['settings'] ) ) {
				$value            = $data['settings'][ "rustseo_$field" ];
				$values[ $field ] = 'switcher' === $control[1] ? ( 'yes' === $value ? '1' : '' ) : $value;
			}
		}
		if ( $values ) {
			Fields::save( 'post', $id, $values );
			// Remove the copies, so ours stays the only one.
			$settings = get_post_meta( $id, '_elementor_page_settings', true );
			if ( is_array( $settings ) ) {
				update_post_meta( $id, '_elementor_page_settings', array_filter( $settings, static fn( $k ) => ! str_starts_with( $k, 'rustseo_' ), ARRAY_FILTER_USE_KEY ) );
			}
		}
	}
}
