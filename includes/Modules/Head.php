<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Module, Plugin, Settings};
use RustSEO\Indexables\Repository;

defined( 'ABSPATH' ) || exit;

/** Document title, meta description, canonical, robots and site verification. */
class Head extends Module {

	/** setting id => [ meta name, label ] */
	const VERIFY = array(
		'verify_google'    => array( 'google-site-verification', 'Google Search Console' ),
		'verify_bing'      => array( 'msvalidate.01', 'Bing Webmaster Tools' ),
		'verify_pinterest' => array( 'p:domain_verify', 'Pinterest' ),
		'verify_yandex'    => array( 'yandex-verification', 'Yandex' ),
		'verify_facebook'  => array( 'facebook-domain-verification', 'Meta Business' ),
	);

	public function front_hooks() {
		add_filter( 'pre_get_document_title', array( $this, 'title' ), 20 );
		add_filter( 'wp_robots', array( $this, 'robots' ), 20 );
		add_action( 'wp_head', array( $this, 'print_tags' ), 2 );
		remove_action( 'wp_head', 'rel_canonical' );
	}

	public function title( $title ) {
		return is_feed() ? $title : ( esc_html( Repository::current()['title'] ) ?: $title );
	}

	/** WordPress prints the robots tag; we only adjust its directives. */
	public function robots( $robots ) {
		$ours = self::directives( Repository::current()['robots'] );
		if ( isset( $ours['noindex'] ) ) {
			unset( $robots['index'], $robots['max-image-preview'] );
		}
		if ( isset( $ours['nofollow'] ) ) {
			unset( $robots['follow'] );
		}
		return array_merge( $robots, $ours );
	}

	/** Stored robots choices as directive => value. */
	public static function directives( $data ) {
		$out = $data['noindex'] ? array( 'noindex' => true ) : array();
		$out[ $data['nofollow'] ? 'nofollow' : 'follow' ] = true;
		foreach ( $data['extra'] as $directive ) {
			$out[ $directive ] = true;
		}
		if ( ! $data['noindex'] && ! in_array( 'nosnippet', $data['extra'], true ) ) {
			$out += array( 'max-snippet' => '-1', 'max-video-preview' => '-1', 'max-image-preview' => 'large' );
		}
		return $out;
	}

	public function print_tags() {
		$data = Repository::current();
		if ( $data['description'] ) {
			printf( "<meta name=\"description\" content=\"%s\">\n", esc_attr( $data['description'] ) );
		}
		if ( $data['canonical'] ) {
			printf( "<link rel=\"canonical\" href=\"%s\">\n", esc_url( $data['canonical'] ) );
		}
		if ( $data['author'] ) {
			printf( "<meta name=\"author\" content=\"%s\">\n", esc_attr( $data['author'] ) ); // LinkedIn shows it.
		}
		if ( is_front_page() ) {
			foreach ( self::VERIFY as $id => $meta ) {
				$code = Settings::get( $id );
				// People often paste the whole tag; keep just the code.
				if ( preg_match( '/content=["\']([^"\']+)/', $code, $m ) ) {
					$code = $m[1];
				}
				if ( $code ) {
					printf( "<meta name=\"%s\" content=\"%s\">\n", esc_attr( $meta[0] ), esc_attr( $code ) );
				}
			}
		}
	}

	public function settings() {
		$suffix   = ' %%page%% %%sep%% %%sitename%%';
		$sections = array(
			array(
				'tab'    => 'search',
				'title'  => __( 'Homepage', 'rustseo' ),
				'desc'   => __( 'If your homepage is a regular page, text you write on that page wins over this.', 'rustseo' ),
				'fields' => array(
					array( 'id' => 'home_title', 'type' => 'template', 'label' => __( 'Title', 'rustseo' ), 'default' => '%%sitename%% %%page%% %%sep%% %%tagline%%' ),
					array( 'id' => 'home_desc', 'type' => 'template', 'long' => true, 'label' => __( 'Description', 'rustseo' ), 'default' => '%%tagline%%' ),
					array( 'id' => 'home_og_title', 'type' => 'template', 'label' => __( 'Share title', 'rustseo' ), 'help' => __( 'For links on social sites. Leave empty to use the title above.', 'rustseo' ) ),
					array( 'id' => 'home_og_desc', 'type' => 'template', 'long' => true, 'label' => __( 'Share description', 'rustseo' ) ),
					array( 'id' => 'home_og_image', 'type' => 'image', 'label' => __( 'Share image', 'rustseo' ) ),
					array(
						'id'      => 'separator',
						'type'    => 'select',
						'label'   => __( 'Title separator', 'rustseo' ),
						'default' => '-',
						'options' => array( '-' => '-', '|' => '|', '·' => '·', '•' => '•', '–' => '–', '—' => '—', '»' => '»', '/' => '/' ),
					),
				),
			),
		);

		foreach ( Plugin::post_types() as $name => $type ) {
			$fields = array(
				array( 'id' => "pt_{$name}_title", 'type' => 'template', 'label' => __( 'Title', 'rustseo' ), 'default' => '%%title%%' . $suffix ),
				array( 'id' => "pt_{$name}_desc", 'type' => 'template', 'long' => true, 'label' => __( 'Description', 'rustseo' ), 'default' => '%%excerpt%%' ),
				array( 'id' => "pt_{$name}_schema_page", 'type' => 'select', 'label' => __( 'Page type', 'rustseo' ), 'default' => 'WebPage', 'options' => Schema::PAGE_TYPES ),
				array( 'id' => "pt_{$name}_schema_article", 'type' => 'select', 'label' => __( 'Article type', 'rustseo' ), 'default' => 'post' === $name ? 'BlogPosting' : 'None', 'options' => Schema::ARTICLE_TYPES ),
				array( 'id' => "pt_{$name}_noindex", 'type' => 'toggle', 'label' => __( 'Hide from search engines', 'rustseo' ) ),
			);
			if ( $type->has_archive ) {
				$fields[] = array( 'id' => "archive_{$name}_title", 'type' => 'template', 'label' => __( 'Archive title', 'rustseo' ), 'default' => '%%archive%%' . $suffix );
				$fields[] = array( 'id' => "archive_{$name}_desc", 'type' => 'template', 'long' => true, 'label' => __( 'Archive description', 'rustseo' ) );
				$fields[] = array( 'id' => "archive_{$name}_noindex", 'type' => 'toggle', 'label' => __( 'Hide the archive from search engines', 'rustseo' ) );
			}
			$sections[] = array( 'tab' => 'search', 'title' => $type->labels->name, 'collapsed' => true, 'fields' => $fields );
		}

		foreach ( Plugin::taxonomies() as $name => $tax ) {
			$sections[] = array(
				'tab'       => 'search',
				'title'     => $tax->labels->name,
				'collapsed' => true,
				'fields'    => array(
					array( 'id' => "tax_{$name}_title", 'type' => 'template', 'label' => __( 'Title', 'rustseo' ), 'default' => '%%term%%' . $suffix ),
					array( 'id' => "tax_{$name}_desc", 'type' => 'template', 'long' => true, 'label' => __( 'Description', 'rustseo' ), 'default' => '%%term_description%%' ),
					array( 'id' => "tax_{$name}_noindex", 'type' => 'toggle', 'label' => __( 'Hide from search engines', 'rustseo' ) ),
				),
			);
		}

		$sections[] = array(
			'tab'       => 'search',
			'title'     => __( 'Authors, dates and other pages', 'rustseo' ),
			'collapsed' => true,
			'fields'    => array(
				array( 'id' => 'author_title', 'type' => 'template', 'label' => __( 'Author page title', 'rustseo' ), 'default' => '%%author%%' . $suffix ),
				array( 'id' => 'author_desc', 'type' => 'template', 'long' => true, 'label' => __( 'Author page description', 'rustseo' ), 'default' => '%%author_bio%%' ),
				array( 'id' => 'author_noindex', 'type' => 'toggle', 'label' => __( 'Hide author pages from search engines', 'rustseo' ), 'help' => __( 'Worth turning on for a site with one author: the page repeats your blog.', 'rustseo' ) ),
				array( 'id' => 'date_title', 'type' => 'template', 'label' => __( 'Date archive title', 'rustseo' ), 'default' => '%%archive%%' . $suffix ),
				array( 'id' => 'date_noindex', 'type' => 'toggle', 'label' => __( 'Hide date archives from search engines', 'rustseo' ), 'default' => true ),
				array( 'id' => 'author_off', 'type' => 'toggle', 'label' => __( 'Turn author pages off', 'rustseo' ), 'help' => __( 'Visitors go to the homepage instead.', 'rustseo' ) ),
				array( 'id' => 'date_off', 'type' => 'toggle', 'label' => __( 'Turn date archives off', 'rustseo' ), 'help' => __( 'Visitors go to the homepage instead.', 'rustseo' ) ),
				array( 'id' => 'search_title', 'type' => 'template', 'label' => __( 'Search results title', 'rustseo' ), 'default' => 'Search: %%search%%' . $suffix ),
				array( 'id' => '404_title', 'type' => 'template', 'label' => __( 'Not-found page title', 'rustseo' ), 'default' => 'Page not found %%sep%% %%sitename%%' ),
			),
		);

		$verify = array();
		foreach ( self::VERIFY as $id => $meta ) {
			$verify[] = array( 'id' => $id, 'type' => 'text', 'label' => $meta[1] );
		}
		$sections[] = array(
			'tab'    => 'site',
			'title'  => __( 'Site verification', 'rustseo' ),
			'desc'   => __( 'Paste the code, or the whole tag, from each service.', 'rustseo' ),
			'fields' => $verify,
		);
		$sections[] = array(
			'tab'    => 'site',
			'title'  => __( 'Editing rights', 'rustseo' ),
			'fields' => array(
				array( 'id' => 'advanced_for_all', 'type' => 'toggle', 'label' => __( 'Let authors and contributors change canonical, robots and schema', 'rustseo' ), 'help' => __( 'Off: only editors and administrators see those fields.', 'rustseo' ) ),
			),
		);
		return $sections;
	}
}
