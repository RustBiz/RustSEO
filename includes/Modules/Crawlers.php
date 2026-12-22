<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Fields, Module, Plugin, Settings, Variables};

defined( 'ABSPATH' ) || exit;

/** robots.txt, AI crawler rules and llms.txt. */
class Crawlers extends Module {

	/** Collect text to train models. */
	const AI_TRAINING = array( 'GPTBot', 'ClaudeBot', 'CCBot', 'Google-Extended', 'Applebot-Extended', 'meta-externalagent', 'Bytespider', 'Amazonbot', 'cohere-training-data-crawler', 'Diffbot' );

	/** Fetch pages to answer someone's question, usually with a link back. */
	const AI_SEARCH = array( 'OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'DuckAssistBot', 'MistralAI-User' );

	public function front_hooks() {
		add_filter( 'robots_txt', array( $this, 'robots' ), 20, 2 );
		add_action( 'wp_loaded', array( $this, 'serve_llms' ), 20 );
	}

	public function robots( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}
		$block = array_merge( Settings::get( 'block_ai_training' ) ? self::AI_TRAINING : array(), Settings::get( 'block_ai_search' ) ? self::AI_SEARCH : array() );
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

	/** /llms.txt: a plain list of the site's main pages. */
	public function serve_llms() {
		if ( '/llms.txt' !== Plugin::request_path() || ! Settings::get( 'llms_on' ) ) {
			return;
		}
		$clean = static fn( $t ) => trim( preg_replace( '/[\r\n\[\]]+/', ' ', html_entity_decode( wp_strip_all_tags( $t ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		$out   = '# ' . $clean( get_bloginfo( 'name' ) ) . "\n\n> " . $clean( get_bloginfo( 'description' ) ) . "\n";
		foreach ( Plugin::post_types() as $name => $type ) {
			if ( Settings::get( "pt_{$name}_noindex" ) ) {
				continue;
			}
			// Cornerstone pages first, then the newest.
			$star  = get_posts( array( 'post_type' => $name, 'posts_per_page' => 20, 'has_password' => false, 'meta_key' => Fields::PREFIX . 'cornerstone', 'meta_value' => '1' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			$posts = array_merge( $star, get_posts( array( 'post_type' => $name, 'posts_per_page' => 20, 'has_password' => false, 'exclude' => wp_list_pluck( $star, 'ID' ) ) ) );
			$lines = '';
			foreach ( array_slice( $posts, 0, 20 ) as $post ) {
				if ( '1' !== Fields::get( 'post', $post->ID, 'noindex' ) ) {
					$lines .= '- [' . $clean( $post->post_title ) . '](' . get_permalink( $post ) . '): ' . $clean( Variables::replace( Fields::get( 'post', $post->ID, 'description' ), array( 'post' => $post ) ) ?: Variables::excerpt( $post, 120 ) ) . "\n";
				}
			}
			if ( $lines ) {
				$out .= "\n## " . $clean( $type->labels->name ) . "\n\n" . $lines;
			}
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput -- plain text.
		exit;
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'crawlers',
				'title'  => __( 'AI crawlers', 'rustseo' ),
				'desc'   => __( 'Adds rules to robots.txt. Well-behaved crawlers obey it; it cannot force anyone to.', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'block_ai_training', 'type' => 'toggle', 'label' => __( 'Ask AI companies not to train on this site', 'rustseo' ), 'help' => implode( ', ', self::AI_TRAINING ) ),
					array( 'id' => 'block_ai_search', 'type' => 'toggle', 'label' => __( 'Ask AI search tools not to read this site', 'rustseo' ), 'help' => __( 'This also removes you from their answers, and the links in them.', 'rustseo' ) . ' ' . implode( ', ', self::AI_SEARCH ) ),
					array( 'id' => 'llms_on', 'type' => 'toggle', 'label' => __( 'Publish llms.txt', 'rustseo' ), 'help' => __( 'A plain list of your main pages for AI tools. It is a proposal, not a standard, and few tools are known to read it.', 'rustseo' ) ),
				),
			),
			array(
				'tab'    => 'crawlers',
				'title'  => __( 'robots.txt', 'rustseo' ),
				'desc'   => file_exists( ABSPATH . 'robots.txt' )
					? __( 'There is a real robots.txt file in your site folder. It replaces everything on this screen until you delete it.', 'rustseo' )
					: __( 'Your sitemap is added for you.', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'robots_custom', 'type' => 'textarea', 'mono' => true, 'label' => __( 'Extra rules', 'rustseo' ) ),
				),
			),
		);
	}
}
