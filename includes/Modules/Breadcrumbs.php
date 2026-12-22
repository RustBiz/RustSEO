<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Context, Fields, Module, Settings, Variables};
use RustSEO\Indexables\Repository;

defined( 'ABSPATH' ) || exit;

/** Breadcrumb trail: a block, a shortcode, a template tag, and schema data. */
class Breadcrumbs extends Module {

	public function hooks() {
		add_shortcode( 'rustseo_breadcrumbs', array( self::class, 'render' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_filter( 'the_content', array( $this, 'auto_insert' ), 5 );
	}

	public function register_block() {
		wp_register_script( 'rustseo-block', RUSTSEO_URL . 'assets/js/block-breadcrumbs.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ), RUSTSEO_VERSION, true );
		register_block_type(
			'rustseo/breadcrumbs',
			array(
				'api_version'     => 3,
				'title'           => __( 'Breadcrumbs', 'rustseo' ),
				'category'        => 'theme',
				'icon'            => 'arrow-right-alt2',
				'editor_script'   => 'rustseo-block',
				'supports'        => array( 'html' => false, 'color' => array( 'link' => true ), 'spacing' => array( 'margin' => true, 'padding' => true ), 'typography' => array( 'fontSize' => true ) ),
				'render_callback' => static function () {
					$html = self::render();
					return $html ? '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>' : '';
				},
			)
		);
	}

	public function auto_insert( $content ) {
		if ( ! Settings::get( 'crumbs_auto' ) || ! is_singular() || is_front_page() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		return self::render() . $content;
	}

	/** @return array[] Each item: [ name, url ]. The last item is the current page. */
	public static function trail( Context $ctx ) {
		$trail = array( array( 'name' => Settings::get( 'crumbs_home' ), 'url' => home_url( '/' ) ) );
		if ( $ctx->is_front() ) {
			return $trail;
		}

		if ( 'post' === $ctx->kind ) {
			$post = $ctx->object;
			$type = get_post_type_object( $post->post_type );
			if ( 'post' === $post->post_type && (int) get_option( 'page_for_posts' ) && 'page' === get_option( 'show_on_front' ) ) {
				$trail[] = self::post_crumb( get_post( get_option( 'page_for_posts' ) ) );
			} elseif ( $type && $type->has_archive ) {
				$trail[] = array( 'name' => $type->labels->name, 'url' => get_post_type_archive_link( $type->name ) );
			}
			$term = Variables::primary_term( $post );
			if ( $term && ! ( 'uncategorized' === $term->slug ) ) {
				$trail = array_merge( $trail, self::term_crumbs( $term ) );
			}
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $id ) {
				$trail[] = self::post_crumb( get_post( $id ) );
			}
			$trail[] = self::post_crumb( $post );
		} elseif ( 'term' === $ctx->kind ) {
			$trail = array_merge( $trail, self::term_crumbs( $ctx->object ) );
		} else {
			$trail[] = array( 'name' => $ctx->name(), 'url' => $ctx->url() );
		}
		return apply_filters( 'rustseo_breadcrumb_trail', $trail, $ctx );
	}

	private static function post_crumb( $post ) {
		$name = Fields::get( 'post', $post->ID, 'crumb' ) ?: $post->post_title;
		return array( 'name' => html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'url' => (string) get_permalink( $post ) );
	}

	private static function term_crumbs( $term ) {
		$out = array();
		foreach ( array_merge( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ), array( $term->term_id ) ) as $id ) {
			$item  = get_term( $id, $term->taxonomy );
			$link  = get_term_link( $item );
			$name  = Fields::get( 'term', $id, 'crumb' ) ?: $item->name;
			$out[] = array( 'name' => html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'url' => is_string( $link ) ? $link : '' );
		}
		return $out;
	}

	public static function render() {
		$trail = Repository::current()['crumbs'];
		if ( count( $trail ) < 2 ) {
			return '';
		}
		$last = array_key_last( $trail );
		$html = array();
		foreach ( $trail as $i => $crumb ) {
			$html[] = $i === $last || ! $crumb['url']
				? '<span' . ( $i === $last ? ' aria-current="page"' : '' ) . '>' . esc_html( $crumb['name'] ) . '</span>'
				: '<a href="' . esc_url( $crumb['url'] ) . '">' . esc_html( $crumb['name'] ) . '</a>';
		}
		return '<nav class="rustseo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'rustseo' ) . '">'
			. implode( ' <span aria-hidden="true">' . esc_html( Settings::get( 'crumbs_sep' ) ) . '</span> ', $html ) . '</nav>';
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'site',
				'title'  => __( 'Breadcrumbs', 'rustseo' ),
				'desc'   => __( 'Add them with the Breadcrumbs block, [rustseo_breadcrumbs], or rustseo_breadcrumbs() in your theme.', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'crumbs_auto', 'type' => 'toggle', 'label' => __( 'Show above the content on posts and pages', 'rustseo' ) ),
					array( 'id' => 'crumbs_home', 'type' => 'text', 'label' => __( 'Name for the homepage', 'rustseo' ), 'default' => __( 'Home', 'rustseo' ), 'half' => true ),
					array( 'id' => 'crumbs_sep', 'type' => 'text', 'label' => __( 'Separator', 'rustseo' ), 'default' => '›', 'half' => true ),
				),
			),
		);
	}
}
