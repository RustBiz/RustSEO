<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Context, Fields, Module, Plugin, Settings, Variables};

defined( 'ABSPATH' ) || exit;

/** /llms.txt: a plain list of the pages you most want AI tools to read. */
class Llms extends Module {

	const PER_TYPE = 20;

	public function front_hooks() {
		add_action( 'wp_loaded', array( $this, 'serve' ), 20 );
	}

	public function serve() {
		if ( '/llms.txt' !== Plugin::request_path() || ! Settings::get( 'llms_on' ) ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );
		echo self::text(); // phpcs:ignore WordPress.Security.EscapeOutput -- plain text.
		exit;
	}

	private static function clean( $text ) {
		return trim( preg_replace( '/[\r\n\[\]]+/', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	private static function line( $post ) {
		$description = self::clean( Variables::replace( Fields::get( 'post', $post->ID, 'description' ), array( 'post' => $post ) ) ?: Variables::excerpt( $post, 120 ) );
		return '- [' . self::clean( $post->post_title ) . '](' . get_permalink( $post ) . ')' . ( $description ? ': ' . $description : '' ) . "\n";
	}

	/** Anything hidden from search engines, private or locked stays out, even if picked. */
	private static function allowed( $post ) {
		return $post && 'publish' === $post->post_status && '' === $post->post_password && ! Context::for_post( $post )->is_noindex();
	}

	public static function text() {
		$intro = trim( Settings::get( 'llms_intro' ) );
		$out   = '# ' . self::clean( get_bloginfo( 'name' ) ) . "\n\n> " . self::clean( get_bloginfo( 'description' ) ) . "\n" . ( $intro ? "\n$intro\n" : '' );
		$mode  = Settings::get( 'llms_mode' );
		$used  = array();
		$lines = '';
		if ( 'auto' !== $mode ) {
			foreach ( Settings::get( 'llms_pages' ) as $id ) {
				$post = get_post( $id );
				if ( self::allowed( $post ) ) {
					$used[] = $post->ID;
					$lines .= self::line( $post );
				}
			}
			$out .= $lines ? "\n## " . __( 'Start here', 'rustseo' ) . "\n\n" . $lines : '';
		}
		if ( 'picked' === $mode ) {
			return $out;
		}
		foreach ( Plugin::post_types() as $name => $type ) {
			if ( Settings::get( "pt_{$name}_noindex" ) ) {
				continue;
			}
			// Cornerstone pages first, then the newest.
			$query = array( 'post_type' => $name, 'posts_per_page' => self::PER_TYPE, 'has_password' => false, 'exclude' => $used );
			$star  = get_posts( $query + array( 'meta_key' => Fields::PREFIX . 'cornerstone', 'meta_value' => '1' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			$query['exclude'] = array_merge( $used, wp_list_pluck( $star, 'ID' ) );
			$posts            = array_slice( array_filter( array_merge( $star, get_posts( $query ) ), array( self::class, 'allowed' ) ), 0, self::PER_TYPE );
			if ( $posts ) {
				$out .= "\n## " . self::clean( $type->labels->name ) . "\n\n" . implode( '', array_map( array( self::class, 'line' ), $posts ) );
			}
		}
		return $out;
	}

	public function settings() {
		return array(
			array(
				'tab'    => 'ai',
				'title'  => 'llms.txt',
				/* translators: %s: address */
				'desc'   => sprintf( __( 'A plain list of your main pages for AI tools, at %s. It is a proposal, not a standard, and few tools are known to read it.', 'rustseo' ), home_url( '/llms.txt' ) ),
				'fields' => array(
					array( 'id' => 'llms_on', 'type' => 'toggle', 'label' => __( 'Publish llms.txt', 'rustseo' ) ),
					array( 'id' => 'llms_mode', 'type' => 'select', 'label' => __( 'Pages to list', 'rustseo' ), 'default' => 'auto', 'options' => array( 'auto' => __( 'Choose for me: cornerstone pages, then the newest', 'rustseo' ), 'both' => __( 'My picks first, then choose for me', 'rustseo' ), 'picked' => __( 'Only my picks', 'rustseo' ) ) ),
					array( 'id' => 'llms_pages', 'type' => 'posts', 'label' => __( 'My picks', 'rustseo' ), 'show_if' => array( 'llms_mode', array( 'both', 'picked' ) ) ),
					array( 'id' => 'llms_intro', 'type' => 'textarea', 'label' => __( 'Introduction', 'rustseo' ), 'help' => __( 'Optional. A few sentences about the site, in your own words.', 'rustseo' ) ),
				),
			),
		);
	}
}
