=== RustSEO ===
Contributors: rustbiz
Tags: seo, sitemap, schema, redirects, open graph
Requires at least: 6.5
Tested up to: 7.3
Requires PHP: 8.2
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fast, complete SEO with every feature included. No upsells, no ads, no tracking.

== Description ==

This is an early version. It includes:

* Titles, descriptions, canonicals and robots rules, with %%title%% style tags
* Search, Facebook, X and Slack previews while you write
* Live SEO, readability and optional inclusive language checks, with related keyphrases
* A check of every page at once, and bulk editing of titles, descriptions and keyphrases
* Link ideas while you write, and a list of pages nothing links to
* An alt text finder and fixer for your whole media library
* XML sitemaps with images
* Connected schema, including FAQ pages from ordinary Details blocks
* Breadcrumbs as a block, [rustseo_breadcrumbs], or rustseo_breadcrumbs()
* Redirects with patterns and CSV, added for you when an address changes
* A log of broken addresses that stores no visitor details
* robots.txt rules, AI crawler controls and optional llms.txt
* .htaccess editing that undoes itself if the site breaks
* SEO data in the REST API for headless sites
* SEO Manager and SEO Editor roles

If another SEO plugin is active, RustSEO adds nothing to your pages until you turn that one off.

== Frequently Asked Questions ==

= Does deleting the plugin delete my SEO data? =

No. To remove everything, add define( 'RUSTSEO_DELETE_DATA', true ); to wp-config.php before you delete the plugin.

== Changelog ==

= 0.2.0 =
* Added writing checks, scores, link ideas, and the Content, Links and Images screens.
* Fixed: the optional full clean-up on deletion missed some data.

= 0.1.0 =
* First version.
