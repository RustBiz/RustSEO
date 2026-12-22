=== RustSEO ===
Contributors: rustbiz
Tags: seo, sitemap, schema, redirects, open graph
Requires at least: 6.5
Tested up to: 7.3
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fast, complete SEO with every feature included. No upsells, no ads, no tracking.

== Description ==

It includes:

* Titles, descriptions, canonicals and robots rules, with %%title%% style tags
* Search, Facebook, X and Slack previews while you write
* Live SEO, readability and optional inclusive language checks, with related keyphrases
* A check of every page at once, and bulk editing of titles, descriptions and keyphrases
* Link ideas while you write, and a list of pages nothing links to
* An alt text finder and fixer for your whole media library
* XML sitemaps with images
* Connected schema with over 50 types, including events, recipes, jobs and products
* FAQ and How-to blocks that keep working as plain content without the plugin
* Author details that show experience and qualifications
* Schema feeds for AI agents, following the draft NLWeb format
* Breadcrumbs as a block, [rustseo_breadcrumbs], or rustseo_breadcrumbs()
* Redirects with patterns and CSV, added for you when an address changes
* A log of broken addresses that stores no visitor details
* robots.txt rules, AI crawler blocking, and llms.txt with your own picks
* Title and description ideas from the AI provider you connect in WordPress
* .htaccess editing that undoes itself if the site breaks
* SEO data in the REST API for headless sites
* SEO Manager and SEO Editor roles
* Import from Yoast SEO, Rank Math, All in One SEO, SEOPress and Redirection
* Add-ons, off until you need them: Local business, WooCommerce, Video and News
* Works with Elementor and Advanced Custom Fields

If another SEO plugin is active, RustSEO adds nothing to your pages until you turn that one off.

== Frequently Asked Questions ==

= How do I switch from another SEO plugin? =

Install RustSEO while the old one is still active, import under RustSEO > Tools, then deactivate the old one. RustSEO adds nothing to your pages until then, so tags are never doubled.

= Does deleting the plugin delete my SEO data? =

No. To remove everything, add define( 'RUSTSEO_DELETE_DATA', true ); to wp-config.php before you delete the plugin.

== Changelog ==

= 1.0.0 =
* Added importers, guided setup, Local, WooCommerce, Video and News add-ons, and Elementor and ACF support.
* Fixed: post sitemaps with hundreds of entries came up empty on sites that use SQLite.
* Fixed: sitemaps could stay out of date during long background jobs.

= 0.3.0 =
* Added FAQ and How-to blocks, typed schema, author details, schema feeds, llms.txt picks, crawler refusal and AI ideas.
* Changed: AI settings have their own tab.

= 0.2.0 =
* Added writing checks, scores, link ideas, and the Content, Links and Images screens.
* Fixed: the optional full clean-up on deletion missed some data.

= 0.1.0 =
* First version.
