<?php
namespace RustSEO\Schema;

use RustSEO\Core\Text;

defined( 'ABSPATH' ) || exit;

/** Reads questions and how-to steps out of a post's blocks. */
final class Blocks {

	const ANSWER_TAGS = array( 'p' => array(), 'br' => array(), 'ul' => array(), 'ol' => array(), 'li' => array(), 'strong' => array(), 'em' => array(), 'a' => array( 'href' => array() ) );

	/** Every block, however deep, including synced patterns. $visit returns false to not look inside. */
	private static function walk( array $blocks, callable $visit, $depth = 0 ) {
		foreach ( $blocks as $block ) {
			if ( 'core/block' === $block['blockName'] && ! empty( $block['attrs']['ref'] ) && $depth < 5 ) {
				$pattern = get_post( (int) $block['attrs']['ref'] );
				if ( $pattern && 'publish' === $pattern->post_status ) {
					self::walk( parse_blocks( $pattern->post_content ), $visit, $depth + 1 );
				}
			} elseif ( false !== $visit( $block ) && $block['innerBlocks'] ) {
				self::walk( $block['innerBlocks'], $visit, $depth );
			}
		}
	}

	/** @param bool $loose Also count Details blocks that aren't inside an FAQ block. */
	public static function questions( $post, $loose ) {
		if ( '' !== $post->post_password || ( ! $loose && ! str_contains( $post->post_content, 'wp:rustseo/faq' ) && ! str_contains( $post->post_content, 'wp:block ' ) ) ) {
			return array();
		}
		$html = $loose ? $post->post_content : '';
		self::walk( parse_blocks( $post->post_content ), static function ( $block ) use ( &$html, $loose ) {
			if ( 'rustseo/faq' === $block['blockName'] ) {
				$html .= $loose ? '' : serialize_block( $block );
				return false;
			}
		} );
		$out = array();
		preg_match_all( '#<details\b[^>]*>\s*<summary\b[^>]*>(.*?)</summary>(.*?)</details>#is', $html, $m, PREG_SET_ORDER );
		foreach ( $m as $row ) {
			$question = Text::plain( $row[1] );
			$answer   = trim( preg_replace( '/\s+/', ' ', wp_kses( preg_replace( '/<!--.*?-->/s', '', $row[2] ), self::ANSWER_TAGS ) ) );
			if ( $question && '' !== trim( wp_strip_all_tags( $answer ) ) ) {
				$out[] = array( '@type' => 'Question', 'name' => $question, 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $answer ) );
			}
		}
		return $out;
	}

	/** @return array[] Each: [ name, minutes, supplies[], steps[ name, text, image ] ] */
	public static function howtos( $post ) {
		if ( '' !== $post->post_password || ( ! str_contains( $post->post_content, 'wp:rustseo/howto' ) && ! str_contains( $post->post_content, 'wp:block ' ) ) ) {
			return array();
		}
		$guides = array();
		self::walk( parse_blocks( $post->post_content ), static function ( $block ) use ( &$guides ) {
			if ( 'rustseo/howto' !== $block['blockName'] ) {
				return true;
			}
			$guide = array(
				'name'     => Text::line( $block['attrs']['name'] ?? '' ),
				'minutes'  => max( 0, (int) ( $block['attrs']['minutes'] ?? 0 ) ),
				'supplies' => array_values( array_filter( array_map( array( Text::class, 'line' ), explode( "\n", (string) ( $block['attrs']['supplies'] ?? '' ) ) ) ) ),
				'steps'    => array(),
			);
			foreach ( $block['innerBlocks'] as $step ) {
				if ( 'rustseo/howto-step' !== $step['blockName'] ) {
					continue;
				}
				$body = implode( ' ', array_map( 'serialize_block', $step['innerBlocks'] ) );
				$name = preg_match( '#class="rustseo-step-name"[^>]*>(.*?)</strong>#is', $step['innerHTML'], $m ) ? Text::plain( $m[1] ) : '';
				$text = Text::plain( $body );
				if ( $name || $text ) {
					$guide['steps'][] = array( 'name' => $name, 'text' => $text, 'image' => preg_match( '/<img[^>]+src="([^"]+)"/i', $body, $m ) ? html_entity_decode( $m[1] ) : '' );
				}
			}
			if ( $guide['steps'] ) {
				$guides[] = $guide;
			}
			return false;
		} );
		return $guides;
	}
}
