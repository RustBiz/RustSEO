<?php
namespace RustSEO\Schema;

use RustSEO\Core\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Reads questions and how-to steps out of a post's blocks.
 *
 * Also understands the FAQ and how-to blocks of Yoast, Rank Math and AIOSEO, so
 * pages written with those keep their schema after a switch. To support
 * another plugin's block, add a line to theirs() and to HAS_FAQ or HAS_HOWTO.
 */
final class Blocks {

	const HAS_FAQ   = '#<!-- wp:(?:rustseo/faq|yoast/faq-block|rank-math/faq-block|aioseo/faq|block)\s#';
	const HAS_HOWTO = '#<!-- wp:(?:rustseo/howto|yoast/how-to-block|rank-math/howto-block|block)\s#';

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

	private static function text( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/** Questions in another plugin's FAQ block, as [ question, answer ] pairs. */
	private static function their_questions( $block ) {
		$list = is_array( $block['attrs']['questions'] ?? null ) ? $block['attrs']['questions'] : array();
		switch ( $block['blockName'] ) {
			case 'yoast/faq-block':
				return array_map( static fn( $q ) => array( self::text( $q['jsonQuestion'] ?? '' ), self::text( $q['jsonAnswer'] ?? '' ) ), $list );
			case 'rank-math/faq-block':
				$shown = array_filter( $list, static fn( $q ) => ! empty( $q['visible'] ) );
				return array_values( array_map( static fn( $q ) => array( self::text( $q['title'] ?? '' ), self::text( $q['content'] ?? '' ) ), $shown ) );
			case 'aioseo/faq':
				$html = serialize_block( $block );
				return preg_match( '#<(\w+)[^>]*class="[^"]*aioseo-faq-block-question[^"]*"[^>]*>(.*?)</\1>(.*)$#is', $html, $m ) ? array( array( $m[2], $m[3] ) ) : array();
		}
		return array();
	}

	/** Another plugin's how-to block in the shape howtos() returns, or null. */
	private static function their_howto( $block ) {
		$yoast = 'yoast/how-to-block' === $block['blockName'];
		if ( ! $yoast && 'rank-math/howto-block' !== $block['blockName'] ) {
			return null;
		}
		$attrs = $block['attrs'];
		$steps = array();
		foreach ( is_array( $attrs['steps'] ?? null ) ? $attrs['steps'] : array() as $step ) {
			if ( ! $yoast && empty( $step['visible'] ) ) {
				continue;
			}
			$body = self::text( $step[ $yoast ? 'jsonText' : 'content' ] ?? '' );
			$row  = array(
				'name'  => Text::plain( self::text( $step[ $yoast ? 'jsonName' : 'title' ] ?? '' ) ),
				'text'  => Text::plain( $body ),
				'image' => self::text( $step['imageUrl'] ?? '' ) ?: ( preg_match( '/<img[^>]+src="([^"]+)"/i', $body, $m ) ? html_entity_decode( $m[1] ) : '' ),
			);
			if ( $row['name'] || $row['text'] ) {
				$steps[] = $row;
			}
		}
		$timed = ! empty( $attrs['hasDuration'] );
		return ! $steps ? null : array(
			'name'        => '',
			'description' => Text::plain( self::text( $attrs[ $yoast ? 'jsonDescription' : 'description' ] ?? '' ) ),
			'minutes'     => $timed ? 1440 * (int) ( $attrs['days'] ?? 0 ) + 60 * (int) ( $attrs['hours'] ?? 0 ) + (int) ( $attrs['minutes'] ?? 0 ) : 0,
			'supplies'    => array(),
			'steps'       => $steps,
		);
	}

	/** @param bool $loose Also count Details blocks that aren't inside an FAQ block. */
	public static function questions( $post, $loose ) {
		if ( '' !== $post->post_password || ( ! $loose && ! preg_match( self::HAS_FAQ, $post->post_content ) ) ) {
			return array();
		}
		$html  = $loose ? $post->post_content : '';
		$pairs = array();
		self::walk( parse_blocks( $post->post_content ), static function ( $block ) use ( &$html, &$pairs, $loose ) {
			$theirs = self::their_questions( $block );
			if ( $theirs ) {
				$pairs = array_merge( $pairs, $theirs );
				return false;
			}
			if ( 'rustseo/faq' === $block['blockName'] ) {
				$html .= $loose ? '' : serialize_block( $block );
				return false;
			}
		} );
		$out = array();
		preg_match_all( '#<details\b[^>]*>\s*<summary\b[^>]*>(.*?)</summary>(.*?)</details>#is', $html, $m, PREG_SET_ORDER );
		foreach ( array_merge( array_map( static fn( $row ) => array_slice( $row, 1 ), $m ), $pairs ) as $pair ) {
			$question = Text::plain( $pair[0] );
			$answer   = trim( preg_replace( '/\s+/', ' ', wp_kses( preg_replace( '/<!--.*?-->/s', '', $pair[1] ), self::ANSWER_TAGS ) ) );
			if ( $question && '' !== trim( wp_strip_all_tags( $answer ) ) ) {
				$out[] = array( '@type' => 'Question', 'name' => $question, 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $answer ) );
			}
		}
		return $out;
	}

	/** @return array[] Each: [ name, minutes, supplies[], steps[ name, text, image ] ] */
	public static function howtos( $post ) {
		if ( '' !== $post->post_password || ! preg_match( self::HAS_HOWTO, $post->post_content ) ) {
			return array();
		}
		$guides = array();
		self::walk( parse_blocks( $post->post_content ), static function ( $block ) use ( &$guides ) {
			$theirs = self::their_howto( $block );
			if ( $theirs ) {
				$guides[] = $theirs;
				return false;
			}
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
