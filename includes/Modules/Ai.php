<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Module, Text};

defined( 'ABSPATH' ) || exit;

/**
 * Optional title and description ideas.
 *
 * Uses the AI client built into WordPress 7.0+, with whichever provider the
 * site owner connected there. We never see a key, add a fee or phone home.
 * With no provider connected the buttons simply don't appear.
 *
 * Another AI plugin can take over with the `rustseo_ai_ideas` filter: return a
 * list of strings, given null and [ kind, heading, focus, content ].
 */
class Ai extends Module {

	public static function available() {
		if ( has_filter( 'rustseo_ai_ideas' ) ) {
			return true;
		}
		static $ready = null;
		if ( null === $ready ) {
			$ready = false;
			if ( function_exists( 'wp_ai_client_prompt' ) && ( ! function_exists( 'wp_supports_ai' ) || wp_supports_ai() ) ) {
				try {
					$ready = (bool) wp_ai_client_prompt( 'x' )->is_supported_for_text_generation();
				} catch ( \Throwable $e ) {
					$ready = false;
				}
			}
		}
		return $ready;
	}

	public function routes() {
		$this->route( '/ai/suggest', 'POST', array( $this, 'suggest' ), 'edit_posts' );
	}

	public function suggest( $request ) {
		if ( ! self::available() ) {
			return new \WP_Error( 'rustseo_ai', __( 'No AI provider is connected in WordPress.', 'rustseo' ), array( 'status' => 400 ) );
		}
		$is_title = 'title' === $request['kind'];
		$content  = mb_substr( Text::plain( (string) $request['content'] ), 0, 6000 );
		$focus    = sanitize_text_field( (string) $request['focus'] );
		$heading  = sanitize_text_field( (string) $request['heading'] );
		$given = apply_filters( 'rustseo_ai_ideas', null, array( 'kind' => $is_title ? 'title' : 'description', 'heading' => $heading, 'focus' => $focus, 'content' => $content ) );
		if ( is_wp_error( $given ) ) {
			return $given;
		}
		if ( is_array( $given ) ) {
			return array( 'ideas' => array_values( array_filter( array_map( 'sanitize_text_field', $given ) ) ) );
		}
		$prompt = sprintf(
			"Write 5 different %s for the web page below, in the page's own language.\n%s\n%sSay only what the page supports. No clickbait, no quotation marks, no site name.\nReturn a JSON array of 5 strings and nothing else.\n\nPage heading: %s\n\nPage text:\n%s",
			$is_title ? 'search result titles' : 'meta descriptions',
			$is_title ? 'Each one at most 55 characters.' : 'Each one between 120 and 150 characters, in plain active sentences.',
			$focus ? "Use the phrase \"$focus\" naturally in each one.\n" : '',
			$heading,
			$content
		);
		try {
			$text = wp_ai_client_prompt( $prompt )->as_json_response( array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ) )->generate_text();
		} catch ( \Throwable $e ) {
			$text = new \WP_Error( 'rustseo_ai', $e->getMessage(), array( 'status' => 502 ) );
		}
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		preg_match( '/\[.*\]/s', $text, $m );
		$ideas = array_filter( array_map( static fn( $i ) => is_string( $i ) ? sanitize_text_field( $i ) : '', (array) json_decode( $m[0] ?? '', true ) ) );
		return $ideas ? array( 'ideas' => array_values( $ideas ) ) : new \WP_Error( 'rustseo_ai', __( 'The reply could not be read. Try again.', 'rustseo' ), array( 'status' => 502 ) );
	}
}
