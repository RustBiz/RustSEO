<?php
namespace RustSEO\Modules;

use RustSEO\Core\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps pages working after a switch from another SEO plugin.
 *
 * Its shortcodes, template functions and blocks stay behind in content and
 * themes. Without this, visitors would see "[wpseo_breadcrumb]" as text.
 * Schema\Blocks does the same for the schema in FAQ and how-to blocks.
 *
 * Nothing here runs while another SEO plugin is active.
 */
class Leftovers extends Module {

	const SHORTCODES = array( 'wpseo_breadcrumb', 'rank_math_breadcrumb', 'aioseo_breadcrumbs', 'seopress_breadcrumbs' );

	const BREADCRUMB_BLOCKS = array( 'yoast-seo/breadcrumbs', 'aioseo/breadcrumbs', 'wpseopress/breadcrumbs' );

	public function front_hooks() {
		add_action( 'init', array( $this, 'shortcodes' ), 20 );
		// Not earlier: defining these while the old plugin is being switched back on would clash with it.
		add_action( 'template_redirect', static fn() => require_once RUSTSEO_DIR . 'includes/legacy-functions.php' );
		foreach ( self::BREADCRUMB_BLOCKS as $block ) {
			add_filter( "render_block_$block", static fn( $html ) => '' === trim( $html ) ? Breadcrumbs::render() : $html );
		}
		foreach ( array( 'rank-math/faq-block', 'rank-math/howto-block' ) as $block ) {
			add_filter( "render_block_$block", array( $this, 'rank_math' ), 10, 2 );
		}
	}

	public function shortcodes() {
		foreach ( self::SHORTCODES as $tag ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, array( Breadcrumbs::class, 'render' ) );
			}
		}
	}

	/** Rank Math draws these blocks itself, so without it the page would lose the text. */
	public function rank_math( $html, $block ) {
		if ( '' !== trim( wp_strip_all_tags( $html ) ) ) {
			return $html;
		}
		$faq  = 'rank-math/faq-block' === $block['blockName'];
		$list = $block['attrs'][ $faq ? 'questions' : 'steps' ] ?? array();
		$out  = $faq ? '' : wpautop( wp_kses_post( (string) ( $block['attrs']['description'] ?? '' ) ) );
		foreach ( is_array( $list ) ? $list : array() as $item ) {
			if ( empty( $item['visible'] ) ) {
				continue;
			}
			$title = wp_kses_post( (string) ( $item['title'] ?? '' ) );
			$text  = wpautop( wp_kses_post( (string) ( $item['content'] ?? '' ) ) );
			$image = empty( $item['imageUrl'] ) ? '' : '<img src="' . esc_url( $item['imageUrl'] ) . '" alt="">';
			$out  .= $faq ? "<h3>$title</h3>$image$text" : "<li><strong>$title</strong>$image$text</li>";
		}
		return $faq ? "<div class=\"rustseo-faq\">$out</div>" : preg_replace( '#(<li>.*</li>)#s', '<ol>$1</ol>', "<div class=\"rustseo-howto\">$out</div>" );
	}
}
