<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Context, Module, Settings};
use RustSEO\Indexables\Repository;

defined( 'ABSPATH' ) || exit;

/** Open Graph tags (Facebook, LinkedIn, Slack, iMessage...) and X cards. */
class Social extends Module {

	public function front_hooks() {
		add_action( 'wp_head', array( $this, 'print_tags' ), 3 );
	}

	public function print_tags() {
		if ( is_404() ) {
			return;
		}
		$data = Repository::current();
		foreach ( $data['og'] as $property => $content ) {
			printf( "<meta property=\"%s\" content=\"%s\">\n", esc_attr( $property ), esc_attr( $content ) );
		}
		foreach ( $data['x'] as $name => $content ) {
			printf( "<meta name=\"%s\" content=\"%s\">\n", esc_attr( $name ), esc_attr( $content ) );
		}
	}

	private static function is_article( Context $ctx ) {
		return 'post' === $ctx->kind && ! $ctx->is_front() && 'None' !== Schema::article_type( $ctx );
	}

	private static function filled( $tags ) {
		return array_filter( array_map( 'strval', $tags ), 'strlen' );
	}

	/** Open Graph tags as property => content. */
	public static function og( Context $ctx ) {
		if ( ! Settings::get( 'social_on' ) ) {
			return array();
		}
		$image = $ctx->image();
		$tags  = array(
			'og:locale'      => str_replace( '-', '_', get_bloginfo( 'language' ) ),
			'og:type'        => self::is_article( $ctx ) ? 'article' : 'website',
			'og:title'       => $ctx->replace( $ctx->field( 'og_title' ) ) ?: $ctx->title(),
			'og:description' => $ctx->replace( $ctx->field( 'og_description' ) ) ?: $ctx->description(),
			'og:url'         => $ctx->canonical(),
			'og:site_name'   => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
		);
		if ( $image ) {
			$tags['og:image']        = $image['url'];
			$tags['og:image:width']  = $image['width'] ?: '';
			$tags['og:image:height'] = $image['height'] ?: '';
			$tags['og:image:alt']    = $image['alt'];
		}
		if ( self::is_article( $ctx ) ) {
			$tags['article:published_time'] = get_post_time( DATE_W3C, true, $ctx->object );
			$tags['article:modified_time']  = get_post_modified_time( DATE_W3C, true, $ctx->object );
			$tags['article:publisher']      = Settings::get( 'social_facebook' );
		}
		$tags['fb:app_id'] = Settings::get( 'fb_app_id' );
		return self::filled( apply_filters( 'rustseo_og_tags', $tags, $ctx ) );
	}

	/** X tags as name => content. X falls back to Open Graph, so only what differs is listed. */
	public static function x( Context $ctx ) {
		if ( ! Settings::get( 'social_on' ) ) {
			return array();
		}
		$image = $ctx->field( 'x_image' );
		$tags  = array(
			'twitter:card'        => $image || $ctx->image() ? Settings::get( 'x_card' ) : 'summary',
			'twitter:site'        => self::handle( Settings::get( 'social_x' ) ),
			'twitter:title'       => $ctx->replace( $ctx->field( 'x_title' ) ),
			'twitter:description' => $ctx->replace( $ctx->field( 'x_description' ) ),
			'twitter:image'       => $image,
		);
		if ( self::is_article( $ctx ) ) {
			// Slack shows these two pairs under the preview.
			$minutes                = max( 1, (int) round( count( preg_split( '/\s+/u', wp_strip_all_tags( $ctx->object->post_content ) ) ) / 220 ) );
			$tags['twitter:label1'] = __( 'Written by', 'rustseo' );
			$tags['twitter:data1']  = get_the_author_meta( 'display_name', $ctx->object->post_author );
			$tags['twitter:label2'] = __( 'Reading time', 'rustseo' );
			/* translators: %d: minutes */
			$tags['twitter:data2'] = sprintf( _n( '%d minute', '%d minutes', $minutes, 'rustseo' ), $minutes );
		}
		return self::filled( apply_filters( 'rustseo_x_tags', $tags, $ctx ) );
	}

	/** Accepts "name", "@name" or a profile address. */
	private static function handle( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$path = (string) wp_parse_url( $value, PHP_URL_PATH );
		return '@' . ltrim( basename( $path ?: $value ), '@' );
	}

	/** Profile addresses for schema's sameAs. */
	public static function profiles() {
		$urls = array();
		foreach ( array( 'social_facebook', 'social_instagram', 'social_linkedin', 'social_youtube', 'social_other' ) as $id ) {
			foreach ( preg_split( '/\s+/', (string) Settings::get( $id ) ) as $url ) {
				$urls[] = esc_url_raw( $url );
			}
		}
		if ( Settings::get( 'social_x' ) ) {
			$urls[] = 'https://x.com/' . ltrim( self::handle( Settings::get( 'social_x' ) ), '@' );
		}
		return array_values( array_filter( $urls ) );
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'social',
				'title'  => __( 'Share cards', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'social_on', 'type' => 'toggle', 'label' => __( 'Add share card tags', 'rustseo' ), 'default' => true, 'help' => __( 'Controls how links look on Facebook, X, LinkedIn, Slack and in messages.', 'rustseo' ) ),
					array( 'id' => 'og_image', 'type' => 'image', 'label' => __( 'Fallback image', 'rustseo' ), 'help' => __( 'Used when a page has no image of its own. 1200 by 630 pixels works everywhere.', 'rustseo' ) ),
					array( 'id' => 'x_card', 'type' => 'select', 'label' => __( 'X card size', 'rustseo' ), 'default' => 'summary_large_image', 'options' => array( 'summary_large_image' => __( 'Large image', 'rustseo' ), 'summary' => __( 'Small image', 'rustseo' ) ) ),
					array( 'id' => 'fb_app_id', 'type' => 'text', 'label' => __( 'Facebook app ID', 'rustseo' ), 'help' => __( 'Optional. Only needed for Facebook Insights.', 'rustseo' ) ),
				),
			),
			array(
				'tab'    => 'social',
				'title'  => __( 'Your profiles', 'rustseo' ),
				'desc'   => __( 'Tells search engines which accounts are really yours.', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'social_facebook', 'type' => 'text', 'label' => 'Facebook' ),
					array( 'id' => 'social_x', 'type' => 'text', 'label' => 'X' ),
					array( 'id' => 'social_instagram', 'type' => 'text', 'label' => 'Instagram' ),
					array( 'id' => 'social_linkedin', 'type' => 'text', 'label' => 'LinkedIn' ),
					array( 'id' => 'social_youtube', 'type' => 'text', 'label' => 'YouTube' ),
					array( 'id' => 'social_other', 'type' => 'textarea', 'label' => __( 'Others', 'rustseo' ), 'help' => __( 'One address per line.', 'rustseo' ) ),
				),
			),
		);
	}
}
