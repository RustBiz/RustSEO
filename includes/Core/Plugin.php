<?php
namespace RustSEO\Core;

defined( 'ABSPATH' ) || exit;

/** Boots the plugin and owns the module list. */
final class Plugin {

	const REST = 'rustseo/v1';

	/** Every feature, in load order. Each name is a class in includes/Modules/. */
	const MODULES = array(
		'Head',
		'Social',
		'Schema',
		'Authors',
		'Blocks',
		'SchemaFeeds',
		'Breadcrumbs',
		'Leftovers',
		'CategoryBase',
		'Sitemaps',
		'HtmlSitemap',
		'Redirects',
		'NotFound',
		'Crawlers',
		'Llms',
		'Cleanup',
		'Headless',
		'Keyphrases',
		'Links',
		'Images',
		'Content',
		'Addons',
		'Importer',
		'Setup',
		'Overview',
		'Htaccess',
		'Ai',
		'Abilities',
		'KeepDate',
		'Editor',
		'Admin',
	);

	/** Work with other plugins. They do nothing if that plugin is missing. In includes/Integrations/. */
	const INTEGRATIONS = array( 'Elementor', 'Acf' );

	/** Optional, off by default. Setting `addon_{id}` => class in includes/Addons/. */
	const ADDONS = array( 'local' => 'Local', 'woo' => 'Woo', 'video' => 'Video', 'news' => 'News' );

	/** @var Module[] */
	private static $modules = array();

	public static function boot() {
		register_activation_hook( RUSTSEO_FILE, array( self::class, 'activate' ) );
		add_action( 'plugins_loaded', array( self::class, 'load' ) );
	}

	public static function activate() {
		Database::install();
		Roles::install();
		\RustSEO\Modules\Setup::schedule();
	}

	public static function load() {
		foreach ( array( 'switch_blog', 'delete_option_rustseo' ) as $hook ) {
			add_action( $hook, array( Settings::class, 'forget' ), 10, 0 );
		}
		Fields::hooks();
		Roles::hooks();
		\RustSEO\Indexables\Watcher::hooks();
		add_action( 'init', array( Database::class, 'maybe_upgrade' ), 5 );

		$classes = array_merge(
			array_map( static fn( $m ) => 'RustSEO\\Modules\\' . $m, self::MODULES ),
			array_map( static fn( $m ) => 'RustSEO\\Integrations\\' . $m, self::INTEGRATIONS )
		);
		foreach ( self::ADDONS as $id => $class ) {
			if ( Settings::raw( "addon_$id" ) ) {
				$classes[] = 'RustSEO\\Addons\\' . $class;
			}
		}

		/** Add or remove modules: an array of class names extending RustSEO\Core\Module. */
		foreach ( apply_filters( 'rustseo_modules', $classes ) as $class ) {
			if ( class_exists( $class ) && is_subclass_of( $class, Module::class ) ) {
				self::$modules[ $class ] = new $class();
			}
		}

		$standby = self::conflict();
		self::note_switch( $standby );
		foreach ( self::$modules as $module ) {
			$module->hooks();
			if ( ! $standby ) {
				$module->front_hooks();
			}
			add_action( 'rest_api_init', array( $module, 'routes' ) );
		}
	}

	/**
	 * Some SEO plugins leave their address rules behind when switched off, and
	 * their old sitemap addresses then show the homepage. Clear them once.
	 */
	private static function note_switch( $standby ) {
		$before = (string) get_option( 'rustseo_standby', '' );
		if ( $standby === $before ) {
			return;
		}
		if ( $standby ) {
			update_option( 'rustseo_standby', $standby, true );
			return;
		}
		delete_option( 'rustseo_standby' );
		delete_option( 'rewrite_rules' ); // WordPress rebuilds them on this same request.
	}

	/** @return Module[] */
	public static function modules() {
		return self::$modules;
	}

	/**
	 * Name of another active SEO plugin, or '' if there is none.
	 * While one is active we print nothing on the public site, which makes it
	 * safe to install this plugin, import, and only then switch the old one off.
	 */
	public static function conflict() {
		$known = array(
			'WPSEO_VERSION'            => 'Yoast SEO',
			'RANK_MATH_VERSION'        => 'Rank Math',
			'AIOSEO_VERSION'           => 'All in One SEO',
			'SEOPRESS_VERSION'         => 'SEOPress',
			'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
		);
		foreach ( $known as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name;
			}
		}
		return '';
	}

	/** Public post types we manage, as name => object. */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return apply_filters( 'rustseo_post_types', $types );
	}

	/** Public taxonomies we manage, as name => object. */
	public static function taxonomies() {
		$taxes = get_taxonomies( array( 'public' => true ), 'objects' );
		unset( $taxes['post_format'] );
		return apply_filters( 'rustseo_taxonomies', $taxes );
	}

	/** Request path relative to the site root: "/about/team". Works in subdirectory installs. */
	public static function request_path() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- normalised below, escaped at output.
		$path = explode( '?', $uri, 2 )[0];
		$home = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && ( $path === $home || str_starts_with( $path, $home . '/' ) ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		return '/' . ltrim( rawurldecode( $path ), '/' );
	}
}
