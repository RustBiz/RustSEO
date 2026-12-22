<?php
/**
 * Plugin Name:       RustSEO
 * Description:       Fast, complete SEO: titles, schema, sitemaps, share cards, breadcrumbs, redirects, internal links and live content checks. Every feature included. No upsells, no ads, no tracking.
 * Version:           1.1.2
 * Requires at least: 6.5
 * Requires PHP:      8.3
 * Author:            RustBiz
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rustseo
 *
 * ---------------------------------------------------------------------------
 * HOW THIS PLUGIN IS PUT TOGETHER (read this before adding a feature)
 * ---------------------------------------------------------------------------
 * includes/Core/     Shared services. Modules depend on these, never on each
 *                    other's internals.
 *   Plugin.php       Boots everything. Holds the module list.
 *   Module.php       Base class every feature extends.
 *   Settings.php     One option (`rustseo`), described by a schema. Any field a
 *                    module declares in settings() gets a default, sanitising
 *                    and a control on the settings screen automatically.
 *   Fields.php       Per-post / per-term SEO fields (`_rustseo_*` meta).
 *   Context.php      Answers "what is this page?": title, description,
 *                    canonical, image, robots.
 *   Roles.php        Capabilities, SEO Manager and SEO Editor.
 *   Variables.php    %%title%%, %%sitename%%... template tags.
 *   Text.php         Plain-text and keyword helpers.
 *   Database.php     Custom tables and upgrades.
 * includes/Indexables/  Computed SEO data, one table row per page.
 *   Builder.php      Computes a page's data. Add new per-page output here.
 *   Repository.php   Reads, stores and resolves rows.
 *   Watcher.php      Drops rows when something they depend on changes.
 * includes/Modules/  One file per feature.
 * includes/Addons/     Optional features, loaded only when switched on.
 * includes/Integrations/  Elementor and ACF.
 * includes/legacy-functions.php  Other plugins' template functions, for themes
 *                      that still call them. See Modules/Leftovers.php.
 * includes/Schema/     Schema, one class per piece. Types.php lists the things a
 *                      page can be about (events, recipes...): add new ones there.
 * assets/js/         No build step: plain JS on WordPress's bundled React.
 *   analysis.js      Content analysis. No DOM, no WordPress; runs in Node too.
 *   audit.js         Scores every page, using analysis.js.
 *   ui.js            Shared components (previews, fields, dialogs).
 *   editor.js        The SEO panel for posts and terms.
 *   importer.js      Brings data over from other SEO plugins.
 *   blocks.js        FAQ and How-to blocks.
 *   admin.js         Admin app shell and view registry.
 *   views/*.js       One file per admin screen.
 *
 * TO ADD A FEATURE: create includes/Modules/MyThing.php extending Module, then
 * add 'MyThing' to Plugin::MODULES (or use the `rustseo_modules` filter from
 * another plugin).
 * TO ADD AN ADD-ON: the same in includes/Addons/, plus Plugin::ADDONS and a line in
 * Modules/Addons.php.
 * TO ADD A SCREEN: create assets/js/views/mything.js that calls
 * RustSEO.registerView(), then add 'mything' to Admin::VIEWS.
 * TO ADD A CONTENT CHECK: append to a list in analysis.js. See its header.
 * TO TEST: `node tests/analysis.js` for the analysis, and
 * tests/run.php against a throwaway WordPress install. See its header.
 *
 * @package RustSEO
 */

defined( 'ABSPATH' ) || exit;

define( 'RUSTSEO_VERSION', '1.1.2' );
define( 'RUSTSEO_FILE', __FILE__ );
define( 'RUSTSEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'RUSTSEO_URL', plugin_dir_url( __FILE__ ) );

// RustSEO\Core\Settings -> includes/Core/Settings.php.
spl_autoload_register(
	static function ( $class ) {
		if ( ! str_starts_with( $class, 'RustSEO\\' ) ) {
			return;
		}
		$file = RUSTSEO_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, 8 ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

/**
 * Template tag: print the breadcrumb trail anywhere in a theme.
 *
 * Usage: <?php if ( function_exists( 'rustseo_breadcrumbs' ) ) rustseo_breadcrumbs(); ?>
 */
function rustseo_breadcrumbs() {
	echo \RustSEO\Modules\Breadcrumbs::render(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in render().
}

RustSEO\Core\Plugin::boot();
