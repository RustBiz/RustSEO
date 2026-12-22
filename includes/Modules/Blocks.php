<?php
namespace RustSEO\Modules;

use RustSEO\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * FAQ and How-to blocks.
 *
 * Both save ordinary HTML, so pages keep their content if the plugin goes away.
 * Schema\Blocks reads them for the page's schema.
 */
class Blocks extends Module {

	public function hooks() {
		add_action( 'init', array( $this, 'register' ) );
	}

	public function register() {
		wp_register_script( 'rustseo-blocks', RUSTSEO_URL . 'assets/js/blocks.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ), RUSTSEO_VERSION, true );
		wp_set_script_translations( 'rustseo-blocks', 'rustseo' );
		$supports = array( 'html' => false, 'anchor' => true, 'spacing' => array( 'margin' => true, 'padding' => true ) );

		register_block_type( 'rustseo/faq', array(
			'api_version'   => 3,
			'title'         => __( 'FAQ', 'rustseo' ),
			'description'   => __( 'Questions that open to show their answers, with FAQ schema. Google no longer shows special FAQ results, but other search and AI tools can read it.', 'rustseo' ),
			'category'      => 'text',
			'icon'          => 'editor-help',
			'keywords'      => array( 'question', 'answer', 'accordion' ),
			'supports'      => $supports,
			'editor_script' => 'rustseo-blocks',
		) );
		register_block_type( 'rustseo/howto', array(
			'api_version'   => 3,
			'title'         => __( 'How-to', 'rustseo' ),
			'description'   => __( 'Numbered steps, with how-to schema. Google no longer shows special how-to results, but other search and AI tools can read it.', 'rustseo' ),
			'category'      => 'text',
			'icon'          => 'editor-ol',
			'keywords'      => array( 'steps', 'instructions', 'guide' ),
			'supports'      => $supports,
			'attributes'    => array(
				'name'     => array( 'type' => 'string', 'default' => '' ),
				'minutes'  => array( 'type' => 'number', 'default' => 0 ),
				'supplies' => array( 'type' => 'string', 'default' => '' ),
			),
			'editor_script' => 'rustseo-blocks',
		) );
		register_block_type( 'rustseo/howto-step', array(
			'api_version'   => 3,
			'title'         => __( 'Step', 'rustseo' ),
			'category'      => 'text',
			'icon'          => 'arrow-right',
			'parent'        => array( 'rustseo/howto' ),
			'supports'      => array( 'html' => false, 'reusable' => false ),
			'attributes'    => array( 'title' => array( 'type' => 'string', 'source' => 'html', 'selector' => '.rustseo-step-name', 'default' => '' ) ),
			'editor_script' => 'rustseo-blocks',
		) );
	}
}
