<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Module, Plugin};

defined( 'ABSPATH' ) || exit;

/**
 * A sitemap people can read: the Sitemap block, or [rustseo_sitemap types="page,post" limit="200"].
 * Lists what the XML sitemap would, so hidden pages stay out of both.
 */
class HtmlSitemap extends Module {

	public function hooks() {
		add_shortcode( 'rustseo_sitemap', array( self::class, 'render' ) );
		add_action( 'init', array( $this, 'register_block' ) );
	}

	public function register_block() {
		wp_register_script( 'rustseo-block-sitemap', RUSTSEO_URL . 'assets/js/block-sitemap.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ), RUSTSEO_VERSION, true );
		register_block_type(
			'rustseo/sitemap',
			array(
				'api_version'     => 3,
				'title'           => __( 'Sitemap', 'rustseo' ),
				'description'     => __( 'Links to all your public pages, posts and categories.', 'rustseo' ),
				'category'        => 'widgets',
				'icon'            => 'list-view',
				'editor_script'   => 'rustseo-block-sitemap',
				'supports'        => array( 'html' => false, 'spacing' => array( 'margin' => true, 'padding' => true ) ),
				'render_callback' => static fn() => '<div ' . get_block_wrapper_attributes() . '>' . self::render() . '</div>',
			)
		);
	}

	public static function render( $atts = array() ) {
		$atts  = shortcode_atts( array( 'types' => '', 'limit' => 500 ), (array) $atts, 'rustseo_sitemap' );
		$limit = min( 2000, max( 1, (int) $atts['limit'] ) );
		$want  = array_filter( array_map( 'trim', explode( ',', (string) $atts['types'] ) ) );
		$types = array_diff( Sitemaps::post_types(), array( 'attachment' ) );
		$types = $want ? array_values( array_intersect( $want, $types ) ) : $types;
		usort( $types, static fn( $a, $b ) => ( 'page' === $b ) <=> ( 'page' === $a ) );
		$html = '';
		foreach ( $types as $type ) {
			$posts = Sitemaps::posts( $type, 1, $limit );
			if ( ! $posts ) {
				continue;
			}
			$html .= '<h2>' . esc_html( Plugin::post_types()[ $type ]->labels->name ) . '</h2><ul>' . self::items( $posts ) . '</ul>';
		}
		return '<div class="rustseo-html-sitemap">' . $html . '</div>';
	}

	/** Children sit under their parent, when the parent is listed too. */
	private static function items( $posts ) {
		$children = array();
		$listed   = array_column( $posts, 'ID', 'ID' );
		foreach ( $posts as $post ) {
			$children[ $listed[ $post->post_parent ] ?? 0 ][] = $post;
		}
		$draw = static function ( $parent ) use ( &$draw, $children ) {
			$rows = $children[ $parent ] ?? array();
			$by   = $rows && is_post_type_hierarchical( $rows[0]->post_type );
			if ( $by ) {
				usort( $rows, static fn( $a, $b ) => array( $a->menu_order, $a->post_title ) <=> array( $b->menu_order, $b->post_title ) );
			}
			$html = '';
			foreach ( $rows as $post ) {
				$inner = $draw( $post->ID );
				$html .= '<li><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $post ) ) ?: __( '(no title)', 'rustseo' ) ) . '</a>' . ( $inner ? "<ul>$inner</ul>" : '' ) . '</li>';
			}
			return $html;
		};
		return $draw( 0 );
	}
}
