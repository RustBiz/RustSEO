<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Module, Settings};

defined( 'ABSPATH' ) || exit;

/** Removes tags and pages that only waste crawling time. Also the RSS signature. */
class Cleanup extends Module {

	public function front_hooks() {
		add_action( 'init', array( $this, 'head' ) );
		add_action( 'template_redirect', array( $this, 'redirects' ), 5 );
		add_action( 'parse_request', array( $this, 'refuse_spam_search' ), 1 );
		add_filter( 'the_content_feed', array( $this, 'feed' ) );
		add_filter( 'the_excerpt_rss', array( $this, 'feed' ) );
	}

	public function head() {
		if ( Settings::get( 'clean_head' ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			remove_action( 'wp_head', 'rsd_link' );
			remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
			add_filter( 'the_generator', '__return_empty_string' );
		}
		if ( Settings::get( 'clean_emoji' ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		}
		if ( Settings::get( 'clean_feeds' ) ) {
			add_filter( 'feed_links_show_comments_feed', '__return_false' );
			remove_action( 'wp_head', 'feed_links_extra', 3 );
		}
	}

	/**
	 * Spammers search a site for their own advert, hoping the results page gets
	 * listed. Answer "not found" before the database is searched.
	 */
	public function refuse_spam_search( $wp ) {
		$search = $wp->query_vars['s'] ?? '';
		// The post lists in wp-admin come through here too, and there people do search for addresses.
		if ( is_admin() || ! empty( $wp->query_vars['rest_route'] ) || ! is_string( $search ) || '' === $search || ! Settings::get( 'clean_search' ) ) {
			return;
		}
		$search = rawurldecode( wp_unslash( $search ) );
		if ( mb_strlen( $search ) > 120 || preg_match( '#[：（）【】［］]|\b(?:talk|qq|telegram|whatsapp)\s*:|https?://|www\.|[\x{1F000}-\x{1FAFF}]#iu', $search ) ) {
			$wp->query_vars = array( 'error' => '404' );
		}
	}

	public function redirects() {
		if ( is_feed() ) {
			header( 'X-Robots-Tag: noindex, follow' ); // Feeds are for readers. The pages in them are what should be listed.
		}
		if ( ( is_author() && Settings::get( 'author_off' ) ) || ( is_date() && Settings::get( 'date_off' ) ) ) {
			wp_safe_redirect( home_url( '/' ), 301, 'RustSEO' );
			exit;
		}
		if ( is_attachment() && Settings::get( 'clean_media' ) ) {
			$parent = wp_get_post_parent_id( get_queried_object_id() );
			$url    = $parent && 'publish' === get_post_status( $parent ) ? get_permalink( $parent ) : wp_get_attachment_url( get_queried_object_id() );
			if ( $url ) {
				wp_redirect( $url, 301, 'RustSEO' ); // phpcs:ignore WordPress.Security.SafeRedirect -- media may live on a CDN.
				exit;
			}
		}
		if ( Settings::get( 'clean_feeds' ) && is_feed() && ( is_comment_feed() || is_archive() || is_search() ) ) {
			wp_safe_redirect( is_search() ? home_url( '/' ) : preg_replace( '#/feed(/.*)?$#', '/', home_url( \RustSEO\Core\Plugin::request_path() ) ), 301, 'RustSEO' );
			exit;
		}
	}

	public function feed( $content ) {
		$text = Settings::get( 'rss_after' );
		if ( ! $text || ! is_feed() ) {
			return $content;
		}
		$text = strtr(
			esc_html( $text ),
			array(
				'{post_link}' => '<a href="' . esc_url( get_permalink() ) . '">' . esc_html( get_the_title() ) . '</a>',
				'{site_link}' => '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>',
			)
		);
		return $content . "\n<p>$text</p>";
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'crawlers',
				'title'  => __( 'Tidy up', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'clean_media', 'type' => 'toggle', 'label' => __( 'Send media attachment pages to the file or its post', 'rustseo' ), 'default' => true ),
					array( 'id' => 'clean_head', 'type' => 'toggle', 'label' => __( 'Remove version, shortlink and editing tags from the page head', 'rustseo' ), 'default' => true ),
					array( 'id' => 'clean_feeds', 'type' => 'toggle', 'label' => __( 'Turn off comment, category, tag and search feeds', 'rustseo' ), 'help' => __( 'Your main feed stays on.', 'rustseo' ) ),
					array( 'id' => 'clean_search', 'type' => 'toggle', 'label' => __( 'Refuse spam searches', 'rustseo' ), 'help' => __( 'Turns away searches with web addresses, emoji, messaging handles or over 120 characters.', 'rustseo' ) ),
					array( 'id' => 'clean_emoji', 'type' => 'toggle', 'label' => __( 'Remove the emoji script', 'rustseo' ), 'help' => __( 'Emoji still work in every current browser.', 'rustseo' ) ),
					array( 'id' => 'rss_after', 'type' => 'text', 'label' => __( 'Add after each post in your feed', 'rustseo' ), 'help' => __( 'Credits you when other sites copy your feed. You can use {post_link} and {site_link}.', 'rustseo' ), 'default' => '{post_link} was first published on {site_link}.' ),
				),
			),
		);
	}
}
