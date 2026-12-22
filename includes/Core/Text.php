<?php
namespace RustSEO\Core;

defined( 'ABSPATH' ) || exit;

/** Text helpers shared by descriptions, sitemaps and link suggestions. */
final class Text {

	const STOPWORDS = 'a about above after again all also am an and any are as at be because been before being below between both but by can could did do does doing down during each even few first for from further get got had has have having he her here hers him his how i if in into is it its just like made make many may me might more most much must my new no nor not now of off on once one only or other our out over own per same she should so some such than that the their them then there these they this those through to too two under until up us use used using very was way we well were what when where which while who whom why will with within without would you your';

	/**
	 * Sanitise one line of text.
	 * sanitize_text_field() can't be used for templates: it removes anything that
	 * looks URL-encoded, which turns "%%category%%" into "%tegory%%".
	 */
	public static function line( $value ) {
		$value = wp_check_invalid_utf8( (string) $value );
		return trim( preg_replace( '/[\x00-\x1F\x7F\s]+/u', ' ', wp_strip_all_tags( wp_pre_kses_less_than( $value ) ) ) ?? '' );
	}

	/** Strip blocks, shortcodes and tags down to one line of readable text. */
	public static function plain( $html ) {
		$html = preg_replace( '#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', (string) $html );
		$html = strip_shortcodes( preg_replace( '/<!--.*?-->/s', '', $html ) );
		// Shortcodes left by plugins that are gone. Ordinary [bracketed words] stay.
		$html = preg_replace( '/\[\/?[a-z][a-z0-9]*(?:[_-][\w-]*|\s+[\w-]+=[^\]]*)[^\]\s]*(?:\s+[\w-]+=[^\]]*)?\s*\/?\]/i', ' ', $html );
		$html = wp_strip_all_tags( preg_replace( '/<(\/?)(p|div|h[1-6]|li|br|td|th|figure|blockquote)\b/i', ' <$1$2', $html ) );
		$text = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) ?? '' );
	}

	/** Cut at a sentence end if a good one is in reach, otherwise at a word. */
	public static function clip( $text, $max = 155 ) {
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $max );
		if ( preg_match( '/^(.{' . (int) ( $max * 0.6 ) . ',}[.!?])\s/us', $cut, $m ) ) {
			return $m[1];
		}
		$cut = mb_substr( $text, 0, $max - 1 );
		return rtrim( preg_replace( '/\s+\S*$/u', '', $cut ), " ,;:-\u{2013}\u{2014}" ) . "\u{2026}";
	}

	/** Light English stemmer. Good enough to match "gardens" with "gardening". */
	public static function stem( $word ) {
		$word = mb_strtolower( $word );
		foreach ( array( 'ings', 'ing', 'ies', 'ied', 'es', 'ed', 's', 'ly' ) as $suffix ) {
			$len = strlen( $suffix );
			if ( strlen( $word ) - $len >= 3 && str_ends_with( $word, $suffix ) && ! ( 's' === $suffix && str_ends_with( $word, 'ss' ) ) ) {
				$word = substr( $word, 0, -$len ) . ( 'ies' === $suffix || 'ied' === $suffix ? 'y' : '' );
				break;
			}
		}
		if ( strlen( $word ) > 3 ) {
			$word = preg_replace( '/([bdfgmnprt])\1$/', '$1', $word );
			$word = preg_replace( '/(?<=..)e$/', '', $word );
		}
		return $word;
	}

	/** Word stems with counts, stopwords removed. */
	public static function stems( $text ) {
		static $stop = null;
		$stop ??= array_flip( explode( ' ', self::STOPWORDS ) );
		preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\'\x{2019}]+/u', mb_strtolower( $text ), $m );
		$out = array();
		foreach ( $m[0] as $word ) {
			$word = preg_replace( '/[\'\x{2019}].*$/u', '', $word );
			if ( mb_strlen( $word ) < 3 || isset( $stop[ $word ] ) || is_numeric( $word ) ) {
				continue;
			}
			$stem         = self::stem( $word );
			$out[ $stem ] = ( $out[ $stem ] ?? 0 ) + 1;
		}
		return $out;
	}
}
