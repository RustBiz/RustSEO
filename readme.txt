=== RustSEO ===
Contributors: rustbiz
Tags: seo, sitemap, schema, redirects, open graph
Requires at least: 6.5
Tested up to: 7.3
Requires PHP: 8.3
Stable tag: 1.1.2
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
* Title, description and alt text drafts from the AI provider you connect in WordPress, one at a time or a screenful
* Abilities for AI assistants: read and update a page's SEO, find weak pages, list broken addresses
* A readable sitemap for visitors, as a block or [rustseo_sitemap]
* Shorter category addresses, spam search blocking, and saving small fixes without a new date
* .htaccess editing that undoes itself if the site breaks
* SEO data in the REST API for headless sites
* SEO Manager and SEO Editor roles
* Import from Yoast SEO, Rank Math, All in One SEO, SEOPress, AI for SEO and Redirection
* Add-ons, off until you need them: Local business, WooCommerce, Video and News
* Works with Elementor and Advanced Custom Fields

If another SEO plugin is active, RustSEO adds nothing to your pages until you turn that one off.

== Frequently Asked Questions ==

= How do I switch from another SEO plugin? =

Install RustSEO while the old one is still active, import under RustSEO > Tools, then deactivate the old one. RustSEO adds nothing to your pages until then, so tags are never doubled.

= Does deleting the plugin delete my SEO data? =

No. To remove everything, add define( 'RUSTSEO_DELETE_DATA', true ); to wp-config.php before you delete the plugin.

== Changelog ==

= 1.1.2 =
* Fixed: a new page or category published at an address you had moved away from was hidden by the old automatic redirect. The redirect now switches itself off.
* Fixed: AI drafts were asked for in a form OpenAI does not accept.
* Fixed: importing from SEOPress lost site verification codes, organization details and the titles of author, date, search and "not found" pages.
* After switching from another SEO plugin, address rules it left behind are cleared, and SEOPress's /sitemaps.xml leads to the new sitemap.
* Descriptions showing "#post_content" after an earlier All in One SEO import repair themselves on update.
* Easier to use with a screen reader and on small screens.

= 1.1.1 =
* Fixed: after importing from All in One SEO, pages could show "#post_content" as their description. If you imported with an earlier version, clear that text under Settings, Search results.
* Fixed: with category addresses shortened, a category named "category" redirected forever, one named "feed" replaced the site's feed, and names in non-Latin scripts were not found. Addresses used by WordPress, by other content types and by published pages are now left alone.
* Fixed: spam search blocking also refused searches in wp-admin.
* Fixed: an author's page could stay hidden after a post was handed to them.
* The importer now keeps custom field and taxonomy tags from Rank Math, SEOPress and All in One SEO.
* Shortened category rules repair themselves if another plugin removes them, and uninstalling clears temporary data too.

= 1.1.0 =
* Needs PHP 8.3 or later. Tested on 8.3 and 8.6.
* After a switch, old breadcrumb shortcodes, blocks and template functions keep working, and FAQ and how-to blocks from Yoast, Rank Math and AIOSEO keep their schema.
* The importer brings over far more: per-post redirects, organization details, policy pages, homepage sharing, archive titles, breadcrumb text, crawler rules and author profiles.
* Added AI drafts for alt text and missing descriptions, abilities for AI assistants, a readable sitemap, shorter category addresses, spam search blocking, and a way to keep a page's date after a small fix.
* Added new template tags: all categories, all tags, content type, today's date, author biography and taxonomy terms.
* Writing checks: many more linking words, better passive voice detection, and checks for weak keyphrases and links that give your topic away.
* Fixed: words in [square brackets] were left out of the word count.
* Fixed: links written before their target page existed were never counted, and www links counted as external.
* Fixed: addresses mixing several categories, and page numbers that don't exist, could be listed by search engines.
* Fixed: search result pages described themselves as the homepage in their schema.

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
