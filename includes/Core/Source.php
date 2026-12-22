<?php
namespace RustSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * The text of a page, wherever it is kept.
 *
 * Page builders and custom fields store text outside post_content. They add it
 * through the `rustseo_page_html` filter (see includes/Integrations/).
 */
final class Source {

	/** Everything a visitor reads, as HTML. May render the page, so not for front-end requests. */
	public static function html( $post ) {
		$html = has_blocks( $post ) ? $post->post_content : wpautop( $post->post_content );
		return (string) apply_filters( 'rustseo_page_html', $html, $post );
	}

	/** Only what lives outside the main editor, for the live checks. '' for ordinary pages. */
	public static function extra( $post ) {
		return (string) apply_filters( 'rustseo_page_extra', '', $post );
	}
}
