<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Module, Plugin, Settings};

defined( 'ABSPATH' ) || exit;

/** robots.txt and AI crawler rules. */
class Crawlers extends Module {

	/** Collect text to train models. */
	const AI_TRAINING = array( 'GPTBot', 'ClaudeBot', 'CCBot', 'Google-Extended', 'Applebot-Extended', 'meta-externalagent', 'Bytespider', 'Amazonbot', 'cohere-training-data-crawler', 'Diffbot' );

	/** Fetch pages to answer someone's question, usually with a link back. */
	const AI_SEARCH = array( 'OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'DuckAssistBot', 'MistralAI-User', 'meta-webindexer', 'meta-externalfetcher' );

	/** Names that only exist in robots.txt. No visitor ever identifies itself this way. */
	const RULE_ONLY = array( 'Google-Extended', 'Applebot-Extended' );

	public function front_hooks() {
		add_filter( 'robots_txt', array( $this, 'robots' ), 20, 2 );
		add_action( 'wp_loaded', array( $this, 'refuse' ), 5 );
	}

	public function robots( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}
		$block = self::blocked();
		if ( $block ) {
			$output .= "\n" . implode( "\n", array_map( static fn( $b ) => "User-agent: $b", $block ) ) . "\nDisallow: /\n";
		}
		$custom = trim( Settings::get( 'robots_custom' ) );
		if ( $custom ) {
			$output .= "\n" . $custom . "\n";
		}
		if ( Settings::get( 'sitemap_on' ) ) {
			$output .= "\nSitemap: " . Sitemaps::url() . "\n";
		}
		return $output;
	}

	private static function robots_note() {
		if ( trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' ) ) {
			return __( 'This site is in a subfolder. Crawlers only read robots.txt at the top of a domain, so these rules and the AI crawler ones have no effect there unless you copy them to that file yourself.', 'rustseo' );
		}
		return file_exists( ABSPATH . 'robots.txt' )
			? __( 'There is a real robots.txt file in your site folder. It replaces everything on this screen until you delete it.', 'rustseo' )
			: __( 'Your sitemap is added for you.', 'rustseo' );
	}

	/** Crawlers the site owner chose to turn away. */
	private static function blocked() {
		return array_merge( Settings::get( 'block_ai_training' ) ? self::AI_TRAINING : array(), Settings::get( 'block_ai_search' ) ? self::AI_SEARCH : array() );
	}

	/**
	 * robots.txt is a request; this is a refusal, for crawlers that ignore it.
	 * robots.txt itself stays readable, so they can learn the rule.
	 */
	public function refuse() {
		$agent = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
		if ( '' === $agent || ! Settings::get( 'block_ai_hard' ) || '/robots.txt' === Plugin::request_path() || is_user_logged_in() ) {
			return;
		}
		foreach ( array_diff( self::blocked(), self::RULE_ONLY ) as $bot ) {
			if ( false !== stripos( $agent, $bot ) ) {
				status_header( 403 );
				nocache_headers();
				header( 'Content-Type: text/plain; charset=UTF-8' );
				echo 'This site does not allow this crawler. See /robots.txt.';
				exit;
			}
		}
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'ai',
				'title'  => __( 'AI crawlers', 'rustseo' ),
				'desc'   => __( 'Adds rules to robots.txt, which well-behaved crawlers obey.', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'block_ai_training', 'type' => 'toggle', 'label' => __( 'Ask AI companies not to train on this site', 'rustseo' ), 'help' => implode( ', ', self::AI_TRAINING ) ),
					array( 'id' => 'block_ai_search', 'type' => 'toggle', 'label' => __( 'Ask AI search tools not to read this site', 'rustseo' ), 'help' => __( 'This also removes you from their answers, and the links in them.', 'rustseo' ) . ' ' . implode( ', ', self::AI_SEARCH ) ),
					array( 'id' => 'block_ai_hard', 'type' => 'toggle', 'label' => __( 'Refuse them at the server too', 'rustseo' ), 'help' => __( 'For crawlers that ignore robots.txt. Sends an error page to the ones chosen above. Pages served from a cache or CDN may still get through.', 'rustseo' ) ),
				),
			),
			array(
				'tab'    => 'crawlers',
				'title'  => __( 'robots.txt', 'rustseo' ),
				'desc'   => self::robots_note(),
				'fields' => array(
					array( 'id' => 'robots_custom', 'type' => 'textarea', 'mono' => true, 'label' => __( 'Extra rules', 'rustseo' ) ),
				),
			),
		);
	}
}
