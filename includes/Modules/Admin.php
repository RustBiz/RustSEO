<?php
namespace RustSEO\Modules;

use RustSEO\Core\{Module, Plugin, Settings, Variables};

defined( 'ABSPATH' ) || exit;

/** One admin page that hosts the app. Each screen is a file in assets/js/views/. */
class Admin extends Module {

	const SLUG = 'rustseo';

	/** view file => capability needed */
	const VIEWS = array(
		'overview'  => 'edit_others_posts',
		'setup'     => 'rustseo_manage',
		'content'   => 'edit_others_posts',
		'links'     => 'edit_others_posts',
		'images'    => 'edit_others_posts',
		'redirects' => 'rustseo_redirects',
		'settings'  => 'rustseo_manage',
		'tools'     => 'rustseo_manage',
	);

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_bar_menu', array( $this, 'hidden_warning' ), 100 );
		add_filter( 'plugin_action_links_' . plugin_basename( RUSTSEO_FILE ), static function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '#/settings' ) ) . '">' . esc_html__( 'Settings', 'rustseo' ) . '</a>' );
			return $links;
		} );
	}

	/** The setting is easy to leave on after building a site, and nothing else mentions it. */
	public function hidden_warning( $bar ) {
		if ( ! get_option( 'blog_public' ) && current_user_can( 'manage_options' ) ) {
			$bar->add_node( array( 'id' => 'rustseo-hidden', 'title' => esc_html__( 'Hidden from search engines', 'rustseo' ), 'href' => admin_url( 'options-reading.php' ), 'meta' => array( 'title' => __( 'WordPress is asking search engines to stay away. Change it under Settings, Reading.', 'rustseo' ) ) ) );
		}
	}

	public function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="#a7aaad"><path d="M8.5 2a6.5 6.5 0 1 0 3.9 11.7l4 4 1.4-1.4-4-4A6.5 6.5 0 0 0 8.5 2Zm0 2a4.5 4.5 0 1 1 0 9 4.5 4.5 0 0 1 0-9Z"/><path d="M6 10.5V8.6h1.4v1.9zm2 0v-3h1.4v3zm2 0V6.3h1.4v4.2z"/></svg>' );
		$hook = add_menu_page( __( 'RustSEO', 'rustseo' ), __( 'RustSEO', 'rustseo' ), 'edit_others_posts', self::SLUG, static function () {
			echo '<div id="rustseo-app" class="rseo"><noscript>' . esc_html__( 'This screen needs JavaScript.', 'rustseo' ) . '</noscript></div>';
		}, $icon, 81 );
		add_action( "admin_print_styles-$hook", array( $this, 'assets' ) );
	}

	public function assets() {
		Editor::register_assets();
		wp_enqueue_media();
		wp_enqueue_style( 'rustseo' );
		$url = RUSTSEO_URL . 'assets/js/';
		wp_register_script( 'rustseo-audit', $url . 'audit.js', array( 'rustseo-ui' ), RUSTSEO_VERSION, true );
		wp_set_script_translations( 'rustseo-audit', 'rustseo' );
		wp_register_script( 'rustseo-importer', $url . 'importer.js', array( 'rustseo-ui' ), RUSTSEO_VERSION, true );
		wp_set_script_translations( 'rustseo-importer', 'rustseo' );
		wp_enqueue_script( 'rustseo-admin', $url . 'admin.js', array( 'rustseo-ui', 'rustseo-audit', 'rustseo-importer' ), RUSTSEO_VERSION, true );
		wp_set_script_translations( 'rustseo-admin', 'rustseo' );

		foreach ( self::VIEWS as $view => $cap ) {
			if ( current_user_can( $cap ) ) {
				wp_enqueue_script( "rustseo-view-$view", $url . "views/$view.js", array( 'rustseo-admin' ), RUSTSEO_VERSION, true );
				wp_set_script_translations( "rustseo-view-$view", 'rustseo' );
			}
		}
		/** Enqueue extra views here, with 'rustseo-admin' as a dependency. */
		do_action( 'rustseo_admin_assets' );

		$data = array(
			'version'   => RUSTSEO_VERSION,
			'canManage'    => current_user_can( 'rustseo_manage' ),
			'canEditFiles' => current_user_can( 'manage_options' ) && ! ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ),
			'home'      => home_url(),
			'plugins'   => admin_url( 'plugins.php' ),
			'conflict'  => Plugin::conflict(),
			'setupDone' => (bool) get_option( Setup::DONE ),
			'ai'        => Ai::available(),
			'woo'       => class_exists( 'WooCommerce' ),
			'siteName'  => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'siteIcon'  => get_site_icon_url( 64 ),
			'types'     => wp_list_pluck( Plugin::post_types(), 'label' ),
			'variables' => Variables::labels(),
			'sitemap'   => Settings::get( 'sitemap_on' ) ? Sitemaps::url() : '',
			'sample'    => array(
				'sitename' => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
				'tagline'  => html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' ),
			),
		);
		wp_add_inline_script( 'rustseo-admin', 'window.rustseoAdmin = ' . wp_json_encode( $data, JSON_HEX_TAG ) . ';', 'before' );
	}

	public function routes() {
		$this->route( '/settings', 'GET', static fn() => array( 'sections' => Settings::sections(), 'values' => Settings::all() ) );
		$this->route( '/settings', 'POST', static fn( $r ) => array( 'values' => Settings::update( (array) $r->get_json_params() ) ) );
	}
}
