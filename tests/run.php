<?php
/**
 * End-to-end tests against a THROWAWAY WordPress install.
 *
 *   php tests/run.php /path/to/wordpress [--uninstall]
 *
 * WARNING: this adds and deletes content and settings. Never point it at a real
 * site. It refuses to run unless the site address is localhost.
 * The site must be running at its home address, with RustSEO active and
 * "Post name" permalinks. For a multisite network, name its address or it will
 * stop at once: TEST_HOST=localhost:8073 php tests/run.php /path
 *
 * TO ADD A TEST: call test( 'what should be true', condition ) in a section
 * below, or add a new section. fetch() loads a page the way a visitor would.
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}
$root = rtrim( $argv[1] ?? '', '/' );
$_SERVER['HTTP_HOST'] = getenv( 'TEST_HOST' ) ?: 'localhost';
require $root . '/wp-load.php';
libxml_use_internal_errors( true );
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
	exit( "Refusing to run: this is not a localhost site.\n" );
}
require_once ABSPATH . 'wp-admin/includes/user.php';

use RustSEO\Core\{Database, Fields, Settings, Variables};
use RustSEO\Indexables\Repository;
use RustSEO\Modules\Redirects;

$pass = 0;
$fail = 0;
function test( $name, $ok, $detail = '' ) {
	global $pass, $fail;
	$ok ? ++$pass : ++$fail;
	if ( ! $ok ) {
		echo "  FAIL  $name" . ( '' !== $detail ? "\n        got: " . substr( is_string( $detail ) ? $detail : wp_json_encode( $detail ), 0, 600 ) : '' ) . "\n";
	}
}
/** On a network, deleting a user from one site keeps the account, and the next run would trip over it. */
function remove_user( $id ) {
	require_once ABSPATH . 'wp-admin/includes/ms.php';
	is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id );
}
function section( $name ) {
	echo "$name\n";
}
/** @return object { code, body, location, head( pattern ) } */
function fetch( $path ) {
	$ch = curl_init( str_starts_with( $path, 'http' ) ? $path : home_url( $path ) );
	curl_setopt_array( $ch, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30, CURLOPT_PROXY => '' ) );
	list( $headers, $body ) = explode( "\r\n\r\n", curl_exec( $ch ), 2 ) + array( '', '' );
	preg_match( '/^location:\s*(\S+)/mi', $headers, $m );
	return (object) array( 'code' => curl_getinfo( $ch, CURLINFO_RESPONSE_CODE ), 'body' => $body, 'headers' => $headers, 'location' => $m[1] ?? '' );
}
function tag( $page, $pattern ) {
	return preg_match( $pattern, $page->body, $m ) ? html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5 ) : null;
}
function rest( $method, $path, $data = array(), $user = 1 ) {
	wp_set_current_user( $user );
	$request = new WP_REST_Request( $method, $path );
	'GET' === $method ? $request->set_query_params( $data ) : $request->set_body( wp_json_encode( $data ) );
	$request->set_header( 'content-type', 'application/json' );
	$response = rest_do_request( $request );
	return (object) array( 'code' => $response->get_status(), 'data' => json_decode( wp_json_encode( $response->get_data() ), true ) );
}
/** The web server is another process, so forget what this one has cached. */
function fresh() {
	wp_cache_flush();
}

/* ---------- Clean slate ---------- */
wp_set_current_user( 1 );
global $wpdb;
foreach ( get_posts( array( 'post_type' => array( 'post', 'page', 'wp_block' ), 'post_status' => array( 'any', 'trash' ), 'numberposts' => -1 ) ) as $p ) {
	wp_delete_post( $p->ID, true );
}
foreach ( array( 'redirects', 'notfound', 'indexables', 'keyphrases', 'links' ) as $t ) {
	$wpdb->query( 'DELETE FROM ' . Database::table( $t ) );
}
foreach ( get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'exclude' => array( 1 ) ) ) as $t ) {
	wp_delete_term( $t->term_id, 'category' );
}
delete_option( 'rustseo' );
delete_option( 'rustseo_removed' );
Repository::expire_all();
update_option( 'show_on_front', 'posts' );
update_option( 'blogname', 'Tom & Jerry\'s "Farm"' );
update_option( 'blogdescription', 'Fresh eggs daily' );
wp_set_current_user( 1 );

$animals = wp_insert_term( 'Animals', 'category', array( 'description' => 'All about animals.' ) )['term_id'];
$hens    = wp_insert_term( 'Hens', 'category', array( 'parent' => $animals ) )['term_id'];
$article    = wp_insert_post( array( 'post_title' => 'Raising Hens & Chicks', 'post_name' => 'raising-hens', 'post_status' => 'publish', 'post_category' => array( $hens ), 'post_content' => '<!-- wp:heading --><h2>Skip this heading</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Hens are easy to keep if you start small. ' . str_repeat( 'They need water, feed and a dry coop. ', 10 ) . '</p><!-- /wp:paragraph -->' ) );
$parent  = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'About', 'post_status' => 'publish', 'post_content' => 'About us.' ) );
$child   = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Team', 'post_status' => 'publish', 'post_parent' => $parent, 'post_content' => 'The team.' ) );

section( 'Titles and meta' );
$page = fetch( '/raising-hens/' );
$TITLE = '#<title>(.*?)</title>#s';
$DESC  = '#<meta name="description" content="(.*?)">#s';
$CANON = '#<link rel="canonical" href="(.*?)"#';
$ROBOT = "#<meta name='robots' content='(.*?)'#";
test( 'post title uses the template', 'Raising Hens & Chicks - Tom & Jerry\'s "Farm"' === tag( $page, $TITLE ), tag( $page, $TITLE ) );
test( 'entities are escaped once', ! str_contains( $page->body, '&amp;amp;' ) );
test( 'description skips headings', str_starts_with( (string) tag( $page, $DESC ), 'Hens are easy' ), tag( $page, $DESC ) );
test( 'description fits', mb_strlen( (string) tag( $page, $DESC ) ) <= 160 );
test( 'one canonical', 1 === substr_count( $page->body, 'rel="canonical"' ) && home_url( '/raising-hens/' ) === tag( $page, $CANON ), tag( $page, $CANON ) );
test( 'robots allows previews', str_contains( (string) tag( $page, $ROBOT ), 'max-image-preview:large' ) && ! str_contains( (string) tag( $page, $ROBOT ), 'noindex' ), tag( $page, $ROBOT ) );
test( 'homepage title', 'Tom & Jerry\'s "Farm" - Fresh eggs daily' === tag( fetch( '/' ), $TITLE ), tag( fetch( '/' ), $TITLE ) );
test( 'category title and description', 'All about animals.' === tag( fetch( '/category/animals/' ), $DESC ) );
test( 'date archive is noindex', str_contains( (string) tag( fetch( '/' . gmdate( 'Y' ) . '/' ), $ROBOT ), 'noindex' ) );
$search = fetch( '/?s=%22%3E%3Cscript%3Ealert(1)%3C/script%3E' );
test( 'search is noindex', str_contains( (string) tag( $search, $ROBOT ), 'noindex' ) );
test( 'search phrase is escaped', ! str_contains( $search->body, '<script>alert(1)' ) );
test( 'not-found page has no canonical', null === tag( fetch( '/nothing-here-x/' ), $CANON ) );
update_option( 'posts_per_page', 1 );
wp_insert_post( array( 'post_title' => 'Second', 'post_status' => 'publish', 'post_content' => 'More.' ) );
$two = fetch( '/page/2/' );
test( 'page 2 has its own title and canonical', str_contains( (string) tag( $two, $TITLE ), 'Page 2' ) && home_url( '/page/2/' ) === tag( $two, $CANON ), array( tag( $two, $TITLE ), tag( $two, $CANON ) ) );
test( 'page 2 does not leak into page 1', ! str_contains( (string) tag( fetch( '/' ), $TITLE ), 'Page 2' ) );
update_option( 'posts_per_page', 10 );

section( 'Overrides' );
Fields::save( 'post', $article, array( 'title' => '%%category%% guide %%sep%% %%date%%', 'description' => 'Keep "hens" <b>well</b> \\ 100%', 'noindex' => '1', 'robots' => 'noarchive,bogus', 'canonical' => 'https://example.com/hens' ) );
fresh();
$page = fetch( '/raising-hens/' );
test( '%%category%% and %%date%% survive saving', '%%category%% guide %%sep%% %%date%%' === Fields::get( 'post', $article, 'title' ), Fields::get( 'post', $article, 'title' ) );
test( 'title override', str_starts_with( (string) tag( $page, $TITLE ), 'Hens guide - ' ), tag( $page, $TITLE ) );
test( 'description override keeps quotes, slash and percent', 'Keep "hens" well \\ 100%' === tag( $page, $DESC ), tag( $page, $DESC ) );
test( 'noindex and noarchive, nothing invented', str_contains( (string) tag( $page, $ROBOT ), 'noindex' ) && str_contains( (string) tag( $page, $ROBOT ), 'noarchive' ) && ! str_contains( $page->body, 'bogus' ), tag( $page, $ROBOT ) );
test( 'no canonical while noindexed', null === tag( $page, $CANON ) );
test( 'left out of the sitemap', ! str_contains( fetch( '/post-sitemap.xml' )->body, 'raising-hens' ) );
Fields::save( 'post', $article, array( 'noindex' => '' ) );
fresh();
test( 'canonical override', 'https://example.com/hens' === tag( fetch( '/raising-hens/' ), $CANON ) );
Fields::save( 'post', $article, array( 'schema_custom' => '{"@type":"Event","name":"</script><script>alert(1)</script>"}' ) );
test( 'custom schema cannot break out of its tag', ! str_contains( fetch( '/raising-hens/' )->body, '<script>alert(1)' ) );
Fields::save( 'post', $article, array_fill_keys( array( 'title', 'description', 'robots', 'canonical', 'schema_custom' ), '' ) );
test( 'empty separators are tidied', 'A - B' === Variables::replace( '%%sep%% A %%sep%% %%search%% %%sep%% B %%sep%%' ), Variables::replace( '%%sep%% A %%sep%% %%search%% %%sep%% B %%sep%%' ) );

section( 'Schema, sharing and breadcrumbs' );
fresh();
$page  = fetch( '/raising-hens/' );
$graph = json_decode( (string) ( preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $page->body, $m ) ? $m[1] : '' ), true )['@graph'] ?? array();
$types = array_column( $graph, null, '@type' );
test( 'graph has the expected parts', ! array_diff( array( 'Organization', 'WebSite', 'WebPage', 'BreadcrumbList', 'BlogPosting', 'Person' ), array_keys( $types ) ), array_keys( $types ) );
$ids = array_column( $graph, '@id' );
array_walk_recursive( $graph, static function ( $v, $k ) use ( &$refs ) { if ( '@id' === $k ) { $refs[] = $v; } } );
test( 'every reference points at something', ! array_diff( $refs, $ids ), array_values( array_diff( $refs, $ids ) ) );
test( 'breadcrumb order', array( 'Home', 'Animals', 'Hens', 'Raising Hens & Chicks' ) === array_column( $types['BreadcrumbList']['itemListElement'] ?? array(), 'name' ), $types['BreadcrumbList'] ?? '' );
test( 'share card', str_contains( $page->body, 'property="og:type" content="article"' ) && str_contains( $page->body, 'name="twitter:card"' ) );
wp_update_post( array( 'ID' => $child, 'post_content' => '[rustseo_breadcrumbs]' ) );
$team = fetch( '/about/team/' );
test( 'breadcrumb shortcode', str_contains( $team->body, 'aria-current="page">Team</span>' ) && str_contains( $team->body, '/about/">About</a>' ) );
wp_update_post( array( 'ID' => $parent, 'post_title' => 'Our Story' ) );
test( 'renaming a parent updates its children', str_contains( fetch( '/about/team/' )->body, '/about/">Our Story</a>' ) );
$faq = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'FAQ', 'post_status' => 'publish', 'post_content' => '<!-- wp:details --><details class="wp-block-details"><summary>Do hens fly?</summary><!-- wp:paragraph --><p>A little.</p><!-- /wp:paragraph --></details><!-- /wp:details -->' ) );
Fields::save( 'post', $faq, array( 'schema_page' => 'FAQPage' ) );
test( 'FAQ page reads Details blocks', str_contains( fetch( '/faq/' )->body, '"name":"Do hens fly?"' ) );

section( 'Indexables' );
$table = Database::table( 'indexables' );
$rows  = static fn() => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE object_id = $article AND object_type = 'post' AND version = '" . Repository::version() . "'" );
fresh();
fetch( '/raising-hens/' );
test( 'row stored after a visit', 1 === $rows() );
$wpdb->query( $wpdb->prepare( "UPDATE $table SET data = REPLACE( data, 'Raising Hens', 'FROM THE TABLE' ) WHERE object_id = %d AND object_type = 'post'", $article ) );
test( 'pages are served from the row', str_contains( (string) tag( fetch( '/raising-hens/' ), $TITLE ), 'FROM THE TABLE' ) );
wp_update_post( array( 'ID' => $article, 'post_title' => 'Keeping Hens' ) );
test( 'saving refreshes it', str_starts_with( (string) tag( fetch( '/raising-hens/' ), $TITLE ), 'Keeping Hens' ) );
Settings::update( array( 'separator' => '|' ) );
test( 'a settings change reaches every page', str_contains( (string) tag( fetch( '/raising-hens/' ), $TITLE ), ' | ' ) );
update_option( 'blogname', 'New Name' );
test( 'a new site name reaches every page', str_ends_with( (string) tag( fetch( '/raising-hens/' ), $TITLE ), '| New Name' ) );
$secret = wp_insert_post( array( 'post_title' => 'Locked', 'post_status' => 'publish', 'post_password' => 'x', 'post_content' => 'TOPSECRET words here' ) );
test( 'protected text never leaks', ! str_contains( fetch( '/locked/' )->body, 'TOPSECRET' ) );

section( 'Sitemaps and robots.txt' );
$index = fetch( '/sitemap_index.xml' );
test( 'index is XML', 200 === $index->code && (bool) simplexml_load_string( $index->body ) && str_contains( $index->headers, 'application/xml' ), $index->code );
test( 'index lists posts, pages and categories', str_contains( $index->body, '/post-sitemap.xml' ) && str_contains( $index->body, '/page-sitemap.xml' ) && str_contains( $index->body, '/category-sitemap.xml' ) );
preg_match_all( '#<loc>(.*?)</loc>#', $index->body, $m );
foreach ( $m[1] as $url ) {
	$map = fetch( $url );
	test( "$url works", 200 === $map->code && (bool) simplexml_load_string( $map->body ), $map->code );
}
test( 'protected post left out', ! str_contains( fetch( '/post-sitemap.xml' )->body, '/locked/' ) );
test( 'stylesheet loads', (bool) simplexml_load_string( fetch( '/rustseo-sitemap.xsl' )->body ) );
test( 'old WordPress address redirects', 301 === fetch( '/wp-sitemap.xml' )->code );
test( 'unknown sitemap is a 404', 404 === fetch( '/nope-sitemap.xml' )->code );
Settings::update( array( 'block_ai_training' => true, 'robots_custom' => "User-agent: *\nDisallow: /private/" ) );
$robots = fetch( '/robots.txt' )->body;
$subfolder = (bool) trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' ); // WordPress serves no robots.txt there.
test( 'robots.txt', $subfolder || str_contains( $robots, 'Sitemap: ' . home_url( '/sitemap_index.xml' ) ) && str_contains( $robots, 'User-agent: GPTBot' ) && str_contains( $robots, '/private/' ) && 1 === substr_count( $robots, 'Sitemap:' ), $robots );

section( 'Redirects' );
$to = static fn( $path ) => str_replace( home_url(), '', fetch( $path )->location );
wp_update_post( array( 'ID' => $article, 'post_name' => 'keeping-hens' ) );
$r = fetch( '/raising-hens/' );
test( 'changing an address adds a redirect', 301 === $r->code && home_url( '/keeping-hens/' ) === $r->location, array( $r->code, $r->location ) );
wp_update_post( array( 'ID' => $article, 'post_name' => 'happy-hens' ) );
test( 'chains collapse into one hop', '/happy-hens/' === $to( '/raising-hens/' ), $to( '/raising-hens/' ) );
wp_update_post( array( 'ID' => $article, 'post_name' => 'raising-hens' ) );
test( 'going back does not loop', 200 === fetch( '/raising-hens/' )->code && '/raising-hens/' === $to( '/happy-hens/' ), $to( '/happy-hens/' ) );
wp_update_post( array( 'ID' => $parent, 'post_name' => 'story' ) );
test( 'moving a parent redirects its children', '/story/team/' === $to( '/about/team/' ), $to( '/about/team/' ) );
wp_update_term( $hens, 'category', array( 'slug' => 'chickens' ) );
test( 'renaming a category redirects', '/category/animals/chickens/' === $to( '/category/animals/hens/' ), $to( '/category/animals/hens/' ) );
Redirects::save( array( 'source' => home_url( '/Old Page/' ), 'target' => '/story/', 'code' => 302 ) );
test( 'case, spaces and slashes match', '/story/' === $to( '/old%20page' ) );
test( 'query strings carry over intact', '/story/?utm=a%20b' === $to( '/old%20page?utm=a%20b' ), $to( '/old%20page?utm=a%20b' ) );
Redirects::save( array( 'source' => '^/shop/(.*)$', 'target' => '/store/$1', 'is_regex' => true ) );
test( 'patterns', '/store/eggs' === $to( '/shop/eggs' ), $to( '/shop/eggs' ) );
Redirects::save( array( 'source' => '^/go/(.*)$', 'target' => '$1', 'is_regex' => true ) );
test( 'a pattern cannot send visitors to any site', str_starts_with( fetch( '/go/https://evil.test' )->location, home_url( '/' ) ), fetch( '/go/https://evil.test' )->location );
Redirects::save( array( 'source' => '/gone', 'code' => 410 ) );
test( '410 status', 410 === fetch( '/gone/' )->code, fetch( '/gone/' )->code );
Redirects::save( array( 'source' => '/a', 'target' => '/b' ) );
test( 'loops are refused', is_wp_error( Redirects::save( array( 'source' => '/b', 'target' => '/a' ) ) ) && is_wp_error( Redirects::save( array( 'source' => '/c', 'target' => '/c/' ) ) ) );
test( 'bad patterns are refused', is_wp_error( Redirects::save( array( 'source' => '^/(', 'target' => '/x', 'is_regex' => true ) ) ) );
$csv = rest( 'POST', '/rustseo/v1/redirects/import', array( 'csv' => "source,target,code\n/one,/story/,301\n\"/two, too\",https://example.com/x,302\n/bad,,301" ) );
test( 'CSV import', 2 === $csv->data['added'] && array( 4 ) === $csv->data['failed'], $csv->data );
wp_trash_post( $faq );
test( 'removed pages are offered a redirect', array( '/faq' ) === array_column( rest( 'GET', '/rustseo/v1/redirects' )->data['removed'], 'path' ), rest( 'GET', '/rustseo/v1/redirects' )->data['removed'] );
fetch( '/broken-link/' );
fetch( '/broken-link/' );
fetch( '/wp-login.php.bak' );
$log = rest( 'GET', '/rustseo/v1/notfound' )->data['rows'];
$hit = array_column( $log, null, 'url' )['/broken-link/'] ?? array();
test( '404 log counts visits', 2 === (int) ( $hit['hits'] ?? 0 ), $log );
test( '404 log skips probes', ! array_filter( $log, static fn( $l ) => str_contains( $l['url'], '.bak' ) ) );

section( 'Headless' );
$head = json_decode( fetch( '/wp-json/rustseo/v1/head?url=/raising-hens/' )->body, true );
test( 'address lookup', str_starts_with( $head['title'] ?? '', 'Keeping Hens' ) && ! empty( $head['schema']['@graph'] ), $head );
$wpdb->query( "DELETE FROM $table" );
foreach ( array( '/' => 'New Name', '/category/animals/' => 'Animals', '/author/admin/' => 'admin', '/story/team/' => 'Team' ) as $path => $starts ) {
	$got = json_decode( fetch( '/wp-json/rustseo/v1/head?url=' . rawurlencode( home_url( $path ) ) )->body, true );
	test( "lookup of $path before it is indexed", str_starts_with( $got['title'] ?? '', $starts ), $got );
}
test( 'other sites are refused', 404 === fetch( '/wp-json/rustseo/v1/head?url=https://example.com/' )->code );
$draft = wp_insert_post( array( 'post_title' => 'Draft', 'post_status' => 'draft', 'post_content' => 'x' ) );
test( 'drafts are refused', 404 === fetch( "/wp-json/rustseo/v1/head?url=/?p=$draft" )->code );
$item = json_decode( fetch( "/wp-json/wp/v2/posts/$article" )->body, true );
test( 'posts carry rustseo_head but not private fields', ! empty( $item['rustseo_head']['title'] ) && ! isset( $item['rustseo'] ) );

update_option( 'permalink_structure', '' );
fresh();
test( 'works without readable addresses', str_starts_with( json_decode( fetch( '/?rest_route=/rustseo/v1/head&url=' . rawurlencode( "/?p=$article" ) )->body, true )['title'] ?? '', 'Keeping Hens' ) && home_url( "/?p=$article" ) === tag( fetch( "/?p=$article" ), $CANON ) );
update_option( 'permalink_structure', '/%postname%/' );
fresh();

section( 'Schema pieces and blocks' );
$nodes = static function ( $path ) {
	preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', fetch( $path )->body, $m );
	$out = array();
	foreach ( json_decode( $m[1] ?? '{}', true )['@graph'] ?? array() as $node ) {
		$out[ implode( '+', (array) $node['@type'] ) ] = $node;
	}
	return $out;
};
$things = static fn( $list ) => Fields::save( 'post', $article, array( 'things' => wp_json_encode( $list ) ) );
$event  = array( 'startDate' => '2027-07-04T10:00', 'location.name' => 'Barn "A"', 'location.address' => '1 Farm Rd', 'offers.price' => '0' );
$things( array( array( 'type' => 'Event', 'kind' => 'Festival', 'values' => $event + array( 'made.up' => 'x' ) ), array( 'type' => 'Nonsense', 'values' => array() ) ) );
$got = $nodes( '/raising-hens/' )['Festival'] ?? array();
test( 'typed things: nesting, free price, currency, status', 'Barn "A"' === ( $got['location']['name'] ?? '' ) && 'Place' === $got['location']['@type'] && 0 === ( $got['offers']['price'] ?? null ) && 'USD' === $got['offers']['priceCurrency'] && str_ends_with( $got['eventStatus'], 'EventScheduled' ) && ! isset( $got['made'] ), $got );
test( 'times carry the site time zone', (bool) preg_match( '/^2027-07-04T10:00:00[+-]\d\d:\d\d$/', $got['startDate'] ?? '' ), $got['startDate'] ?? '' );
unset( $event['startDate'] );
$things( array( array( 'type' => 'Event', 'values' => $event ) ) );
test( 'incomplete things are held back', ! isset( $nodes( '/raising-hens/' )['Event'] ) );
$things( array( array( 'type' => 'Recipe', 'values' => array( 'recipeIngredient' => "2 eggs\n\n1 cup milk", 'recipeInstructions' => "Mix\nBake", 'cookTime' => '20' ) ) ) );
$got = $nodes( '/raising-hens/' )['Recipe'] ?? array();
test( 'lists, steps and minutes', array( '2 eggs', '1 cup milk' ) === ( $got['recipeIngredient'] ?? 0 ) && 'Bake' === $got['recipeInstructions'][1]['text'] && 'PT20M' === $got['cookTime'], $got );
$names  = array_merge( array_keys( \RustSEO\Modules\Schema::PAGE_TYPES ), array_keys( \RustSEO\Modules\Schema::ARTICLE_TYPES ) );
$broken = array();
foreach ( \RustSEO\Schema\Types::all() as $id => $type ) {
	array_push( $names, $id, ...( $type['kinds'] ?? array() ) );
	$sample = array();
	foreach ( $type['fields'] as $path => $f ) {
		$sample[ $path ] = is_array( $f[1] ) ? array_key_last( $f[1] ) : ( array( 'date' => '2027-01-02', 'datetime' => '2027-01-02T03:04', 'number' => '3', 'minutes' => '5', 'url' => 'https://example.com/', 'image' => 'https://example.com/a.png' )[ $f[1] ] ?? 'Sample' );
	}
	$things( array( array( 'type' => $id, 'values' => $sample ) ) );
	$node = array_filter( \RustSEO\Modules\Schema::graph( \RustSEO\Core\Context::for_post( get_post( $article ) ) ), static fn( $n ) => str_contains( $n['@id'] ?? '', '#' . strtolower( $id ) ) );
	$node = reset( $node );
	if ( ! $node || str_contains( wp_json_encode( $node ), '"Thing"' ) || count( $node ) < 4 ) {
		$broken[] = $id;
	}
}
test( 'every type builds, with no untyped parts', ! $broken, $broken );
test( 'more than 50 schema types', count( array_unique( $names ) ) > 50, count( array_unique( $names ) ) );
$things( array() );
$faq_block = '<!-- wp:rustseo/faq --><div class="wp-block-rustseo-faq"><!-- wp:details --><details class="wp-block-details"><summary>Do hens swim?</summary><!-- wp:paragraph --><p>Rarely &amp; badly.</p><!-- /wp:paragraph --></details><!-- /wp:details --></div><!-- /wp:rustseo/faq -->';
$loose     = '<!-- wp:details --><details class="wp-block-details"><summary>Not a question</summary><!-- wp:paragraph --><p>Skip me.</p><!-- /wp:paragraph --></details><!-- /wp:details -->';
$pattern   = wp_insert_post( array( 'post_type' => 'wp_block', 'post_title' => 'P', 'post_status' => 'publish', 'post_content' => wp_slash( $faq_block ) ) );
$howto     = '<!-- wp:rustseo/howto {"minutes":30,"supplies":"Wood\nNails"} --><div class="wp-block-rustseo-howto"><ol><!-- wp:rustseo/howto-step --><li class="wp-block-rustseo-howto-step"><strong class="rustseo-step-name">Cut</strong><div><!-- wp:paragraph --><p>Cut the wood.</p><!-- /wp:paragraph --></div></li><!-- /wp:rustseo/howto-step --></ol></div><!-- /wp:rustseo/howto -->';
$blocks    = wp_insert_post( array( 'post_title' => 'Blocks', 'post_status' => 'publish', 'post_content' => wp_slash( '<!-- wp:block {"ref":' . $pattern . '} /-->' . $loose . $howto ) ) );
$got       = $nodes( '/blocks/' );
test( 'FAQ block, even in a synced pattern, without loose Details', array( 'Do hens swim?' ) === array_column( $got['WebPage+FAQPage']['mainEntity'] ?? array(), 'name' ), array_keys( $got ) );
test( 'How-to block', 'PT30M' === ( $got['HowTo']['totalTime'] ?? '' ) && 'Nails' === $got['HowTo']['supply'][1]['name'] && array( 'Cut', 'Cut the wood.' ) === array( $got['HowTo']['step'][0]['name'], $got['HowTo']['step'][0]['text'] ), $got['HowTo'] ?? '' );
wp_update_post( array( 'ID' => $pattern, 'post_content' => wp_slash( str_replace( 'swim', 'dance', $faq_block ) ) ) );
test( 'editing a pattern updates pages that use it', str_contains( fetch( '/blocks/' )->body, '"name":"Do hens dance?"' ) );
update_user_meta( 1, 'rustseo_author_job', 'Farmer' );
Repository::expire_all();
test( 'author details', 'Farmer' === ( $nodes( '/raising-hens/' )['Person']['jobTitle'] ?? '' ) );
delete_user_meta( 1, 'rustseo_author_job' );

section( 'AI: feeds, llms.txt and crawlers' );
test( 'feeds are off until chosen', 404 === fetch( '/schemamap.xml' )->code && 404 === fetch( '/schema/site.jsonl' )->code && ( did_action( 'elementor/loaded' ) || 404 === fetch( '/llms.txt' )->code ) ); // Elementor publishes one of its own.
Settings::update( array( 'schemamap_on' => true, 'llms_on' => true ) );
fresh();
$map = fetch( '/schemamap.xml' );
$xml = simplexml_load_string( $map->body );
test( 'schema map follows the draft spec', $xml && 'structuredData/schema.org' === (string) $xml->url[0]->children( 'http://schema.org/schemas/schemafeed/0.1' )->contentType, $map->body );
$ids = array();
$bad = array();
foreach ( $xml->url as $url ) {
	$feed = fetch( (string) $url->loc );
	foreach ( explode( "\n", trim( $feed->body ) ) as $line ) {
		$node = json_decode( $line, true );
		if ( ! $node || 'https://schema.org' !== ( $node['@context'] ?? '' ) || empty( $node['@type'] ) ) {
			$bad[] = $line;
		}
		$ids[] = $node['@id'] ?? uniqid();
	}
	test( $url->loc . ' is served', 200 === $feed->code && str_contains( $feed->headers, 'application/x-jsonlines' ) );
}
test( 'every line is one valid object', ! $bad, $bad );
test( 'nothing is repeated', count( $ids ) === count( array_unique( $ids ) ) );
test( 'hidden and locked pages stay out', ! str_contains( implode( $ids ), '/locked/' ) );
test( 'pages past the end are 404', 404 === fetch( '/schema/post-99.jsonl' )->code && 404 === fetch( '/schema/wp_block-1.jsonl' )->code );
test( 'the robots.txt line is separate', ! str_contains( fetch( '/robots.txt' )->body, 'Schemamap:' ) );
Settings::update( array( 'schemamap_robots' => true ) );
test( 'and can be turned on', $subfolder || str_contains( fetch( '/robots.txt' )->body, 'Schemamap: ' . home_url( '/schemamap.xml' ) ) );
Settings::update( array( 'llms_mode' => 'picked', 'llms_pages' => array( $child, $secret, $article, 'x' ), 'llms_intro' => 'We raise hens.' ) );
$llms = fetch( '/llms.txt' )->body;
test( 'llms.txt picks keep their order and skip locked pages', strpos( $llms, '/story/team/' ) < strpos( $llms, '/raising-hens/' ) && ! str_contains( $llms, 'Locked' ) && str_contains( $llms, 'We raise hens.' ) && ! str_contains( $llms, '## Posts' ), $llms );
Settings::update( array( 'llms_mode' => 'both' ) );
$llms = fetch( '/llms.txt' )->body;
test( 'picks are not repeated below', str_contains( $llms, '## Posts' ) && 1 === substr_count( $llms, '/raising-hens/' ) );
$as = static function ( $agent, $path = '/' ) {
	$ch = curl_init( home_url( $path ) );
	curl_setopt_array( $ch, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => $agent, CURLOPT_PROXY => '' ) );
	curl_exec( $ch );
	return curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
};
Settings::update( array( 'block_ai_training' => true, 'block_ai_search' => false ) );
test( 'asking is not refusing', 200 === $as( 'GPTBot/1.4' ) );
Settings::update( array( 'block_ai_hard' => true ) );
test( 'refusal: only chosen crawlers, never robots.txt', 403 === $as( 'Mozilla/5.0 (compatible; GPTBot/1.4)' ) && ( $subfolder || 200 === $as( 'GPTBot/1.4', '/robots.txt' ) ) && 200 === $as( 'OAI-SearchBot/1.0' ) && 200 === $as( 'Mozilla/5.0 (compatible; Googlebot/2.1)' ) );
Settings::update( array( 'block_ai_hard' => false ) );
test( 'AI ideas need a provider', 400 === rest( 'POST', '/rustseo/v1/ai/suggest', array( 'kind' => 'title' ) )->code );
add_filter( 'rustseo_ai_ideas', static fn( $x, $about ) => array( $about['kind'] . ' <b>one</b>', '' ), 10, 2 );
test( 'another plugin can supply ideas', array( 'title one' ) === ( rest( 'POST', '/rustseo/v1/ai/suggest', array( 'kind' => 'title', 'content' => 'x' ) )->data['ideas'] ?? 0 ) );

section( 'Keyphrases, links and scores' );
$focus = static fn( $id, $text ) => Fields::save( 'post', $id, array( 'focus' => $text ) );
$rival = wp_insert_post( array( 'post_title' => 'Hen care', 'post_status' => 'publish', 'post_content' => 'Hens lay eggs. A coop keeps hens dry. <a href="' . wp_make_link_relative( home_url( '/raising-hens/' ) ) . '">Raising hens</a> <a href="https://example.com/">Out</a>' ) );
$focus( $article, 'Backyard  Hens, chicken coop' );
$focus( $rival, '"backyard hens"' );
$found = static fn( $phrase ) => array_column( rest( 'GET', '/rustseo/v1/keyphrase', array( 'focus' => $phrase, 'id' => $article ) )->data, 'id' );
test( 'a shared main keyphrase is found', array( $rival ) === $found( 'BACKYARD HENS' ), $found( 'BACKYARD HENS' ) );
test( 'related keyphrases do not clash', array() === $found( 'chicken coop' ) );
wp_update_post( array( 'ID' => $rival, 'post_status' => 'draft' ) );
test( 'drafts do not count', array() === $found( 'backyard hens' ) );
wp_update_post( array( 'ID' => $rival, 'post_status' => 'publish' ) );
test( 'internal links are counted', 1 === \RustSEO\Modules\Links::inbound( array( $article ) )[ $article ] );
$orphans = array_column( rest( 'GET', '/rustseo/v1/links/orphans' )->data['rows'], 'id' );
test( 'orphans are the pages nothing links to', in_array( $rival, $orphans, true ) && ! in_array( $article, $orphans, true ) );
$cars = wp_insert_post( array( 'post_title' => 'Engine oil', 'post_status' => 'publish', 'post_content' => 'Change the oil filter in your truck every year.' ) );
$ideas = array_column( rest( 'POST', '/rustseo/v1/links/suggest', array( 'post_id' => 0, 'text' => 'A dry coop for hens that lay eggs' ) )->data, 'id' );
test( 'suggestions are on topic', $rival === ( $ideas[0] ?? 0 ) && ! in_array( $cars, $ideas, true ), $ideas );
$batch = rest( 'GET', '/rustseo/v1/audit' )->data;
$paper = array_column( $batch['rows'], null, 'id' )[ $article ];
test( 'the site check sends text and rivals', str_contains( $paper['content'], 'dry coop' ) && $rival === ( $paper['duplicates'][0]['id'] ?? 0 ) );
fetch( '/raising-hens/' );
$before = $rows();
rest( 'POST', '/rustseo/v1/audit', array( 'scores' => array( array( 'id' => $article, 'score' => 81, 'readability' => 64 ) ) ) );
test( 'scores are saved without rebuilding the page', 1 === $before && 1 === $rows() && '81' === Fields::get( 'post', $article, 'score' ) );
$list = static fn( $filter ) => array_column( rest( 'GET', '/rustseo/v1/content', array( 'filter' => $filter ) )->data['rows'], 'id' );
test( 'content filters', array( $article ) === $list( 'good' ) && ! in_array( $article, $list( 'nofocus' ), true ) && in_array( $cars, $list( 'unscored' ), true ) );
$edit = rest( 'POST', '/rustseo/v1/content', array( 'id' => $cars, 'fields' => array( 'title' => 'Oil %%sep%% basics' ) ) );
test( 'bulk editing', 'Oil | basics' === ( $edit->data['auto']['title'] ?? '' ), $edit->data );
wp_trash_post( $rival );
test( 'removed pages stop counting', 0 === \RustSEO\Modules\Links::inbound( array( $article ) )[ $article ] );

section( 'Images' );
$pixel = wp_upload_bits( 'IMG_1234.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );
$image = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'x' ), $pixel['file'] );
$uses  = wp_insert_post( array( 'post_title' => 'Uses it', 'post_status' => 'publish', 'post_content' => wp_slash( '<!-- wp:image {"id":' . $image . '} --><figure class="wp-block-image"><img src="a.png" alt="" class="wp-image-' . $image . '"/></figure><!-- /wp:image --><img class="wp-image-' . $image . '" alt="Kept"><img class="wp-image-' . $image . '9" alt="">' ) ) );
test( 'images are listed', in_array( $image, array_column( rest( 'GET', '/rustseo/v1/images' )->data['rows'], 'id' ), true ) );
rest( 'POST', '/rustseo/v1/images', array( 'id' => $image, 'alt' => 'A "red" hen' ) );
test( 'pages are left alone unless asked', str_contains( get_post( $uses )->post_content, 'alt="" class' ) );
$filled = rest( 'POST', '/rustseo/v1/images', array( 'id' => $image, 'alt' => 'A "red" hen', 'fill' => true ) );
$html   = get_post( $uses )->post_content;
test( 'only empty alt text for that image is filled', 1 === $filled->data['pages'] && 1 === substr_count( $html, 'A &quot;red&quot; hen' ) && str_contains( $html, 'alt="Kept"' ) && str_contains( $html, '<!-- wp:image {"id":' . $image . '} -->' ), $html );
wp_delete_attachment( $image, true );

section( 'Importing' );
$meta = static function ( $id, $values ) {
	foreach ( $values as $k => $v ) {
		update_post_meta( $id, $k, wp_slash( $v ) );
	}
};
$run = static function ( $source ) {
	$after = 0;
	do {
		$step  = rest( 'POST', '/rustseo/v1/import', array( 'source' => $source, 'after' => $after ) );
		$after = $step->data['after'] ?? 0;
	} while ( 200 === $step->code && ! $step->data['done'] );
	fresh();
	Settings::forget();
	return $step;
};
$new = static fn( $title ) => wp_insert_post( array( 'post_title' => $title, 'post_status' => 'publish', 'post_category' => array( $animals, $hens ) ) );
$get = static fn( $id ) => array_filter( Fields::all( 'post', $id ), 'strlen' );
test( 'nothing to import on a clean site', array() === rest( 'GET', '/rustseo/v1/import' )->data['sources'], rest( 'GET', '/rustseo/v1/import' )->data );

$y    = $new( 'From Yoast' );
$kept = $new( 'Mine already' );
Fields::save( 'post', $kept, array( 'title' => 'Keep me' ) );
$meta( $kept, array( '_yoast_wpseo_title' => 'Replace me', '_yoast_wpseo_metadesc' => 'Fill me' ) );
$meta( $y, array( '_yoast_wpseo_title' => '%%title%% %%page%% %%sep%% %%sitename%% %%cf_x%%', '_yoast_wpseo_metadesc' => 'Say "hi" to #date night, 100% fun', '_yoast_wpseo_focuskw' => 'red hens', '_yoast_wpseo_focuskeywords' => '[{"keyword":"brown hens","score":"ok"},{"keyword":"red hens"}]', '_yoast_wpseo_meta-robots-noindex' => '1', '_yoast_wpseo_meta-robots-nofollow' => '0', '_yoast_wpseo_meta-robots-adv' => 'noarchive,none', '_yoast_wpseo_is_cornerstone' => '1', '_yoast_wpseo_primary_category' => (string) $hens, '_yoast_wpseo_opengraph-title' => 'OG', '_yoast_wpseo_twitter-image' => 'https://example.com/x.png' ) );
update_option( 'wpseo_titles', array( 'separator' => 'sc-pipe', 'title-post' => '%%title%% %%sep%% %%primary_category%%', 'company_name' => 'Farm Inc', 'noindex-tax-post_tag' => true, 'title-page' => '%%title%% %%category%%', 'breadcrumbs-home' => 'Start', 'breadcrumbs-sep' => '&raquo;', 'open_graph_frontpage_title' => 'OG home', 'title-archive-wpseo' => '%%date%% x', 'noindex-archive-wpseo' => false ) );
Settings::update( array( 'robots_custom' => '' ) );
update_option( 'wpseo', array( 'deny_gptbot_crawling' => true ) );
update_option( 'wpseo_social', array( 'other_social_urls' => array( 'https://tiktok.com/@farm' ) ) );
update_post_meta( $kept, '_yoast_wpseo_redirect', 'https://example.com/moved' );
update_user_meta( 1, 'twitter', '@pat' );
update_option( 'wpseo_taxonomy_meta', array( 'category' => array( $animals => array( 'wpseo_title' => 'Beasts %%sep%% x', 'wpseo_noindex' => 'noindex' ) ) ) );
update_option( 'wpseo-premium-redirects-base', array( array( 'origin' => 'old-yoast', 'url' => 'story', 'type' => 301, 'format' => 'plain' ), array( 'origin' => '^y/(\\d+)', 'url' => '/n/$1', 'type' => 302, 'format' => 'regex' ), array( 'origin' => 'dead', 'url' => '', 'type' => 410, 'format' => 'plain' ) ) );
$step = $run( 'yoast' );
$got  = $get( $y );
test( 'Yoast: titles and tags', '%%title%% %%page%% %%sep%% %%sitename%% %%field:x%%' === ( $got['title'] ?? '' ), $got );
test( 'Yoast: ordinary text is untouched', 'Say "hi" to #date night, 100% fun' === $got['description'], $got['description'] );
test( 'Yoast: the rest', array( 'red hens, brown hens', '1', 'noarchive', '1', (string) $hens, 'OG', 'https://example.com/x.png' ) === array( $got['focus'], $got['noindex'], $got['robots'], $got['cornerstone'], $got['primary_term'], $got['og_title'], $got['x_image'] ) && ! isset( $got['nofollow'] ), $got );
test( 'existing choices are kept, gaps filled', 'Keep me' === $get( $kept )['title'] && 'Fill me' === $get( $kept )['description'] );
test( 'Yoast: settings', '|' === Settings::get( 'separator' ) && '%%title%% %%sep%% %%category%%' === Settings::get( 'pt_post_title' ) && 'Farm Inc' === Settings::get( 'org_name' ) && true === Settings::get( 'tax_post_tag_noindex' ) );
test( 'Yoast: the smaller settings', array( '%%title%% %%categories%%', 'Start', '»', 'OG home', '%%archive%% x', "User-agent: GPTBot\nDisallow: /", 'https://tiktok.com/@farm', false ) === array( Settings::get( 'pt_page_title' ), Settings::get( 'crumbs_home' ), Settings::get( 'crumbs_sep' ), Settings::get( 'home_og_title' ), Settings::get( 'date_title' ), Settings::get( 'robots_custom' ), Settings::get( 'social_other' ), Settings::get( 'date_noindex' ) ), Settings::all() );
test( 'Yoast: a post sent elsewhere', 'https://example.com/moved' === fetch( get_permalink( $kept ) )->location );
test( 'Yoast: author profiles', 'https://x.com/pat' === RustSEO\Modules\Authors::get( 1, 'links' ), RustSEO\Modules\Authors::get( 1, 'links' ) );
delete_user_meta( 1, 'rustseo_author_links' );
delete_user_meta( 1, 'twitter' );
test( 'Yoast: categories', 'Beasts %%sep%% x' === Fields::get( 'term', $animals, 'title' ) && '1' === Fields::get( 'term', $animals, 'noindex' ) );
test( 'Yoast: redirects', '/story' === $to( '/old-yoast/' ) && '/n/5' === $to( '/y/5' ) && 410 === fetch( '/dead' )->code, array( $to( '/old-yoast/' ), $to( '/y/5' ), fetch( '/dead' )->code ) );
$count = static fn() => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::table( 'redirects' ) );
$total = $count();
$run( 'yoast' );
test( 'running it twice adds nothing', $total === $count(), array( $total, $count() ) );
test( 'Yoast data is left alone', '1' === get_post_meta( $y, '_yoast_wpseo_is_cornerstone', true ) && is_array( get_option( 'wpseo_titles' ) ) );
Fields::save( 'term', $animals, array( 'title' => '', 'noindex' => '' ) );

$m = $new( 'From Rank Math' );
update_post_meta( $m, 'rank_math_robots', array( 'noindex', 'nosnippet' ) );
$meta( $m, array( 'rank_math_title' => '%title% %sep% %sitename% %customfield(x)%', 'rank_math_focus_keyword' => 'a, b', 'rank_math_pillar_content' => 'on', 'rank_math_primary_category' => (string) $hens ) );
$run( 'rankmath' );
$got = $get( $m );
test( 'Rank Math', '%%title%% %%sep%% %%sitename%% %%field:x%%' === $got['title'] && 'a, b' === $got['focus'] && '1' === $got['noindex'] && 'nosnippet' === $got['robots'] && '1' === $got['cornerstone'] && (string) $hens === $got['primary_term'], $got );

$a4 = $new( 'From AI for SEO' );
$meta( $a4, array( 'ai4seo_active_metadata' => wp_json_encode( array( 'focus-keyphrase' => 'red hens', 'meta-title' => 'Made title', 'meta-description' => '100% made', 'facebook-title' => 'FB' ) ) ) );
$run( 'ai4seo' );
$got = $get( $a4 );
test( 'AI for SEO', array( 'Made title', '100% made', 'red hens', 'FB' ) === array( $got['title'] ?? '', $got['description'] ?? '', $got['focus'] ?? '', $got['og_title'] ?? '' ), $got );
wp_delete_post( $a4, true );

$s = $new( 'From SEOPress' );
$meta( $s, array( '_seopress_titles_title' => '%%post_title%% %%sep%% %%sitetitle%%', '_seopress_robots_index' => 'yes', '_seopress_redirections_enabled' => '', '_seopress_analysis_target_kw' => 'one,two' ) );
$old = wp_insert_post( array( 'post_title' => 'sp-old', 'post_status' => 'publish', 'post_type' => 'seopress_404' ) );
$meta( $old, array( '_seopress_redirections_enabled' => 'yes', '_seopress_redirections_value' => 'https://example.com/new', '_seopress_redirections_type' => '302' ) );
$ours = array( 'verify_google', '404_title', 'org_email' );
update_option( 'rustseo', array_diff_key( (array) get_option( 'rustseo', array() ), array_flip( $ours ) ) );
Settings::forget();
update_option( 'seopress_advanced_option_name', array( 'seopress_advanced_advanced_google' => 'code-from-sp' ) );
update_option( 'seopress_titles_option_name', array( 'seopress_titles_archives_404_title' => 'Lost %%sep%% %%sitetitle%%' ) );
update_option( 'seopress_social_option_name', array( 'seopress_social_knowledge_email' => 'sp@farm.test' ) );
$run( 'seopress' );
test( 'SEOPress: verification and smaller settings', array( 'code-from-sp', 'Lost %%sep%% %%sitename%%', 'sp@farm.test' ) === array_map( array( Settings::class, 'get' ), $ours ), array_map( array( Settings::class, 'get' ), $ours ) );
Settings::update( array_fill_keys( $ours, '' ) );
foreach ( array( 'advanced', 'titles', 'social' ) as $name ) {
	delete_option( "seopress_{$name}_option_name" );
}
$got = $get( $s );
test( 'SEOPress', '%%title%% %%sep%% %%sitename%%' === $got['title'] && '1' === $got['noindex'] && 'one,two' === $got['focus'] && 'https://example.com/new' === fetch( '/sp-old' )->location, $got );

$aio = $new( 'From AIOSEO' );
$leg = $new( 'From old AIOSEO' );
$wpdb->query( "CREATE TABLE {$wpdb->prefix}aioseo_posts ( id bigint(20) NOT NULL AUTO_INCREMENT, post_id bigint(20) NOT NULL, title text, description text, focus_keyword text, additional_keywords longtext, keyphrases longtext, canonical_url text, og_title text, robots_default tinyint(1) NOT NULL DEFAULT 1, robots_noindex tinyint(1) NOT NULL DEFAULT 0, pillar_content tinyint(1) DEFAULT NULL, primary_term longtext, PRIMARY KEY (id) )" );
$wpdb->insert( "{$wpdb->prefix}aioseo_posts", array( 'post_id' => $aio, 'title' => '#post_title #separator_sa #1 farm #site_title', 'focus_keyword' => 'new column', 'additional_keywords' => '[{"keyphrase":"more"}]', 'robots_default' => 0, 'robots_noindex' => 1, 'pillar_content' => 1, 'primary_term' => '{"category":' . $hens . '}' ) );
$wpdb->insert( "{$wpdb->prefix}aioseo_posts", array( 'post_id' => $leg, 'keyphrases' => '{"focus":{"keyphrase":"old column"},"additional":[{"keyphrase":"x"}]}', 'robots_noindex' => 1 ) );
$run( 'aioseo' );
$got = $get( $aio );
test( 'AIOSEO', '%%title%% %%sep%% #1 farm %%sitename%%' === $got['title'] && 'new column, more' === $got['focus'] && '1' === $got['noindex'] && (string) $hens === $got['primary_term'], $got );
test( 'AIOSEO: older data, and robots left on default', 'old column, x' === $get( $leg )['focus'] && ! isset( $get( $leg )['noindex'] ), $get( $leg ) );
$wpdb->query( "DROP TABLE {$wpdb->prefix}aioseo_posts" );
$wpdb->query( "CREATE TABLE {$wpdb->prefix}redirection_items ( id int(11) NOT NULL AUTO_INCREMENT, url mediumtext NOT NULL, regex int(11) NOT NULL DEFAULT 0, status varchar(20) NOT NULL DEFAULT 'enabled', action_type varchar(20) NOT NULL, action_code int(11) NOT NULL, action_data mediumtext, match_type varchar(20) NOT NULL, PRIMARY KEY (id) )" );
foreach ( array( array( '/rd-1', 'enabled', 'url', 301, '/story/', 'url' ), array( '/rd-2', 'disabled', 'url', 301, '/story/', 'url' ), array( '/rd-3', 'enabled', 'error', 410, '', 'url' ), array( '/rd-4', 'enabled', 'url', 301, 'a:1:{}', 'login' ) ) as $r ) {
	$wpdb->insert( "{$wpdb->prefix}redirection_items", array_combine( array( 'url', 'status', 'action_type', 'action_code', 'action_data', 'match_type' ), $r ) );
}
$run( 'redirection' );
test( 'Redirection: only active, plain rules', '/story/' === $to( '/rd-1' ) && 404 === fetch( '/rd-2' )->code && 410 === fetch( '/rd-3' )->code && 404 === fetch( '/rd-4' )->code );
$wpdb->query( "DROP TABLE {$wpdb->prefix}redirection_items" );
foreach ( array( $y, $kept, $m, $s, $old, $aio, $leg ) as $id ) {
	wp_delete_post( $id, true );
}
foreach ( array( 'wpseo_titles', 'wpseo_taxonomy_meta', 'wpseo-premium-redirects-base' ) as $o ) {
	delete_option( $o );
}

section( 'Add-ons' );
Settings::update( array( 'separator' => '-', 'org_name' => '', 'pt_post_title' => '%%title%% %%page%% %%sep%% %%sitename%%' ) );
test( 'add-ons are off by default', 404 === fetch( '/news-sitemap.xml' )->code && ! str_contains( fetch( '/raising-hens/' )->body, 'VideoObject' ) );
Settings::update( array( 'addon_local' => true, 'addon_news' => true, 'addon_video' => true ) );
fresh();
$news = fetch( '/news-sitemap.xml' );
$xml  = simplexml_load_string( $news->body );
test( 'news sitemap', $xml && str_contains( $news->body, '<news:title>Keeping Hens</news:title>' ) && str_contains( fetch( '/sitemap_index.xml' )->body, 'news-sitemap.xml' ) && ( $subfolder || str_contains( fetch( '/robots.txt' )->body, 'news-sitemap.xml' ) ), $news->body );
test( 'news articles', isset( $nodes( '/raising-hens/' )['NewsArticle'] ) );
$old_story = wp_insert_post( array( 'post_title' => 'Old story', 'post_status' => 'publish', 'post_date' => '2020-01-01 00:00:00', 'post_content' => 'https://www.youtube.com/watch?v=abcdefghijk' ) );
$media = wp_insert_post( array( 'post_title' => 'Clips', 'post_status' => 'publish', 'post_content' => wp_slash( '<!-- wp:embed {"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=3","type":"video","providerNameSlug":"youtube"} --><figure class="wp-block-embed"><div>https://www.youtube.com/watch?v=dQw4w9WgXcQ&amp;t=3</div></figure><!-- /wp:embed --><video controls poster="https://example.com/p.jpg" src="/clip.mp4"></video><video src="/no-picture.mp4"></video>' ) ) );
fresh();
test( 'old stories are not news', ! str_contains( fetch( '/news-sitemap.xml' )->body, 'Old story' ) );
$clips = fetch( '/clips/' )->body;
test( 'video schema: each once, none without a picture', 1 === substr_count( $clips, 'youtube.com/embed/dQw4w9WgXcQ","' ) && str_contains( $clips, home_url( '/clip.mp4' ) . '"' ) && ! preg_match( '/contentUrl":"[^"]*no-picture/', $clips ) );
$vmap = fetch( '/video-sitemap.xml' );
test( 'video sitemap', (bool) simplexml_load_string( $vmap->body ) && 3 === substr_count( $vmap->body, '<video:video>' ), $vmap->body );
$place = array( 'name' => 'Farm <b>Shop</b>', 'type' => 'GroceryStore', 'street' => '1 Hwy 26', 'city' => 'Elsie', 'region' => 'OR', 'zip' => '97138', 'country' => 'US', 'phone' => '(503) 555-0100', 'lat' => '45.86', 'lng' => 'x', 'hours' => array( 'Monday' => array( 'open' => '09:00', 'close' => '17:00' ), 'Tuesday' => array( 'open' => '09:00', 'close' => '17:00' ), 'Sunday' => array( 'open' => '99:00', 'close' => '1' ) ), 'page' => 0 );
// This process started without the add-on, so give its settings to it by hand.
add_filter( 'rustseo_settings', static fn( $s ) => class_exists( 'RustSEO\\Addons\\Local' ) ? array_merge( $s, ( new \RustSEO\Addons\Local() )->settings() ) : $s );
Settings::forget();
$saved = Settings::update( array( 'locations' => array( $place, array( 'name' => 'Second', 'city' => 'Seaside', 'type' => 'Bogus', 'page' => $child ), array( 'phone' => 'only a phone' ) ) ) )['locations'];
test( 'locations are cleaned', 2 === count( $saved ) && 'Farm Shop' === $saved[0]['name'] && '' === $saved[0]['lng'] && ! isset( $saved[0]['hours']['Sunday'] ) && 'LocalBusiness' === $saved[1]['type'], $saved );
$got = $nodes( '/raising-hens/' );
test( 'the business is described', 'Elsie' === ( $got['GroceryStore']['address']['addressLocality'] ?? '' ) && array( 'Monday', 'Tuesday' ) === $got['GroceryStore']['openingHoursSpecification'][0]['dayOfWeek'], $got );
test( 'a second location on its own page', 'Second' === ( $nodes( '/story/team/' )['LocalBusiness']['name'] ?? '' ) );
$where = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Where', 'post_status' => 'publish', 'post_content' => '<!-- wp:rustseo/locations /-->[rustseo_hours][rustseo_address number="2"][rustseo_address number="9"]' ) );
$html  = fetch( '/where/' )->body;
test( 'locations on the page', 3 === substr_count( $html, 'class="rustseo-address"' ) && str_contains( $html, 'tel:5035550100' ) && str_contains( $html, 'locations.js' ) && str_contains( $html, 'Closed' ) && str_contains( $html, '/story/team/' ) );
Settings::update( array( 'addon_local' => false, 'addon_news' => false, 'addon_video' => false, 'locations' => array() ) );
fresh();
test( 'turning them off removes everything', 404 === fetch( '/video-sitemap.xml' )->code && ! isset( $nodes( '/raising-hens/' )['NewsArticle'] ) );

if ( class_exists( 'WooCommerce' ) ) {
	section( 'WooCommerce' );
	Settings::update( array( 'addon_woo' => true ) );
	( new \RustSEO\Addons\Woo() )->hooks(); // This process started without the add-on.
	$product = new WC_Product_Simple();
	$product->set_props( array( 'name' => 'Dozen Eggs', 'status' => 'publish', 'regular_price' => '6.50', 'sku' => 'EGG-12', 'short_description' => 'Fresh.' ) );
	$pid = $product->save();
	if ( taxonomy_exists( 'product_brand' ) ) {
		wp_set_object_terms( $pid, 'Hen House', 'product_brand' );
	}
	Fields::save( 'post', $pid, array( 'title' => '%%title%% %%price%% %%sku%%' ) );
	fresh();
	$page = fetch( str_replace( home_url(), '', get_permalink( $pid ) ) );
	test( 'price and SKU tags', str_contains( (string) tag( $page, $TITLE ), '6.50 EGG-12' ), tag( $page, $TITLE ) );
	test( 'share card price', str_contains( $page->body, 'product:price:amount" content="6.50"' ) && str_contains( $page->body, 'og:type" content="product"' ) );
	test( 'one product, linked to our graph', 1 === preg_match_all( '/"@type":"Product"/', $page->body ) && str_contains( $page->body, 'Hen House' ) && 1 === substr_count( $page->body, '"BreadcrumbList"' ) );
	$product->set_regular_price( '7.25' );
	$product->save();
	fresh();
	test( 'a new price shows at once', str_contains( (string) tag( fetch( str_replace( home_url(), '', get_permalink( $pid ) ) ), $TITLE ), '7.25' ) );
	test( 'products are in the sitemap', str_contains( fetch( '/product-sitemap.xml' )->body, 'dozen-eggs' ) );
	test( 'the shop page is described', null !== tag( fetch( '/?post_type=product' ), $CANON ) && ! str_contains( (string) tag( fetch( '/?post_type=product' ), $ROBOT ), 'noindex' ) );
	$product->delete( true );
	Settings::update( array( 'addon_woo' => false ) );
}

if ( did_action( 'elementor/loaded' ) ) {
	section( 'Elementor' );
	$built = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Built', 'post_status' => 'publish', 'post_content' => 'Plain copy.' ) );
	update_post_meta( $built, '_elementor_edit_mode', 'builder' );
	update_post_meta( $built, '_elementor_version', ELEMENTOR_VERSION );
	update_post_meta( $built, '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'a1', 'elType' => 'container', 'settings' => array(), 'elements' => array( array( 'id' => 'b2', 'elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => array( 'editor' => '<p>Built words <a href="/raising-hens/">hens</a></p>' ), 'elements' => array() ) ) ) ) ) ) );
	$html = \RustSEO\Core\Source::html( get_post( $built ) );
	test( 'checks read the built page', str_contains( $html, 'Built words' ), $html );
	$document = \Elementor\Plugin::instance()->documents->get( $built, false );
	$controls = $document->get_controls();
	test( 'SEO fields in Page Settings', isset( $controls['rustseo_title'], $controls['rustseo_focus'] ) );
	$document->save( array( 'settings' => array( 'post_title' => 'Built', 'rustseo_title' => 'Elementor %%category%% title', 'rustseo_cornerstone' => 'yes' ) ) );
	test( 'and they save to ours', 'Elementor %%category%% title' === Fields::get( 'post', $built, 'title' ) && '1' === Fields::get( 'post', $built, 'cornerstone' ) && ! str_contains( wp_json_encode( get_post_meta( $built, '_elementor_page_settings', true ) ), 'rustseo' ), Fields::all( 'post', $built ) );
}

if ( function_exists( 'acf_add_local_field_group' ) ) {
	section( 'Advanced Custom Fields' );
	acf_add_local_field_group( array( 'key' => 'group_t', 'title' => 'T', 'fields' => array( array( 'key' => 'field_a', 'name' => 'body_text', 'label' => 'A', 'type' => 'wysiwyg' ), array( 'key' => 'field_g', 'name' => 'grp', 'label' => 'G', 'type' => 'group', 'sub_fields' => array( array( 'key' => 'field_b', 'name' => 'inner', 'label' => 'B', 'type' => 'text' ) ) ) ), 'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ) ) ) );
	update_field( 'field_a', '<p>Words in a field</p>', $article );
	update_field( 'field_g', array( 'field_b' => 'Nested & safe' ), $article );
	$html = \RustSEO\Core\Source::html( get_post( $article ) );
	test( 'field text counts', str_contains( $html, 'Words in a field' ) && str_contains( $html, 'Nested &amp; safe' ), substr( $html, -200 ) );
	Fields::save( 'post', $article, array( 'title' => '%%field:grp_inner%%' ) );
	test( '%%field:name%% tag', 'Nested & safe' === tag( fetch( '/raising-hens/' ), $TITLE ), tag( fetch( '/raising-hens/' ), $TITLE ) );
	Fields::save( 'post', $article, array( 'title' => '' ) );
}

section( 'Permissions' );
$ids = array();
foreach ( array( 'author', 'editor', 'rustseo_editor', 'rustseo_manager' ) as $role ) {
	$ids[ $role ] = username_exists( "t_$role" ) ?: wp_insert_user( array( 'user_login' => "t_$role", 'user_pass' => wp_generate_password(), 'role' => $role ) );
}
$can = static fn( $role, $method, $path, $data = array() ) => rest( $method, $path, $data, $ids[ $role ] ?? 0 )->code < 400;
test( 'settings: manager yes, others no', $can( 'rustseo_manager', 'GET', '/rustseo/v1/settings' ) && ! $can( 'rustseo_editor', 'GET', '/rustseo/v1/settings' ) && ! $can( 'editor', 'GET', '/rustseo/v1/settings' ) && ! $can( 'nobody', 'GET', '/rustseo/v1/settings' ) );
test( 'redirects: SEO Editor yes, Editor no', $can( 'rustseo_editor', 'GET', '/rustseo/v1/redirects' ) && ! $can( 'editor', 'GET', '/rustseo/v1/redirects' ) );
rest( 'POST', '/rustseo/v1/audit', array( 'scores' => array( array( 'id' => $article, 'score' => 1 ) ) ), $ids['author'] );
test( 'authors cannot score or list other posts', '81' === Fields::get( 'post', $article, 'score' ) && ! $can( 'author', 'GET', '/rustseo/v1/audit' ) && ! $can( 'author', 'GET', '/rustseo/v1/content' ) && ! $can( 'author', 'GET', '/rustseo/v1/images' ) );
test( '.htaccess: only administrators', ! $can( 'rustseo_manager', 'GET', '/rustseo/v1/htaccess' ) && 200 === rest( 'GET', '/rustseo/v1/htaccess' )->code );
$own = wp_insert_post( array( 'post_title' => 'Mine', 'post_status' => 'publish', 'post_author' => $ids['author'] ) );
rest( 'POST', "/wp/v2/posts/$own", array( 'rustseo' => array( 'title' => 'My title', 'canonical' => 'https://evil.test/' ) ), $ids['author'] );
test( 'authors set titles but not canonicals', 'My title' === Fields::get( 'post', $own, 'title' ) && '' === Fields::get( 'post', $own, 'canonical' ) );
rest( 'POST', "/wp/v2/posts/$article", array( 'rustseo' => array( 'title' => 'Hacked' ) ), $ids['author'] );
test( 'authors cannot touch other posts', 'Hacked' !== Fields::get( 'post', $article, 'title' ) );

section( 'Safe .htaccess editing' );
$file = sys_get_temp_dir() . '/rustseo-test-htaccess';
file_put_contents( $file, 'ORIGINAL' );
add_filter( 'rustseo_htaccess_path', static fn() => $file );
// Pretend to be a server that breaks when the file contains BROKEN.
add_filter( 'pre_http_request', static fn() => array( 'headers' => array(), 'body' => '', 'cookies' => array(), 'response' => array( 'code' => str_contains( file_get_contents( $file ), 'BROKEN' ) ? 500 : 200, 'message' => '' ) ) );
test( 'a good edit is kept', 200 === rest( 'POST', '/rustseo/v1/htaccess', array( 'content' => 'BETTER' ) )->code && 'BETTER' === file_get_contents( $file ) );
$bad = rest( 'POST', '/rustseo/v1/htaccess', array( 'content' => 'BROKEN' ) );
test( 'a bad edit is undone', 422 === $bad->code && 'BETTER' === file_get_contents( $file ), $bad );
unlink( $file );

section( 'Scale' );
$insert = static fn( $i ) => $wpdb->insert( $wpdb->posts, array( 'post_title' => "Bulk $i", 'post_name' => "bulk-$i", 'post_status' => 'publish', 'post_type' => 'post', 'post_author' => 1, 'post_content' => 'x', 'post_excerpt' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '', 'post_date' => '2026-01-01 00:00:00', 'post_date_gmt' => '2026-01-01 00:00:00', 'post_modified' => '2026-01-01 00:00:00', 'post_modified_gmt' => '2026-01-01 00:00:00' ) );
$wpdb->query( 'BEGIN' );
array_map( $insert, range( 1, 1100 ) );
$wpdb->query( 'COMMIT' );
( new \RustSEO\Modules\Sitemaps() )->expire();
fresh();
$one = substr_count( fetch( '/post-sitemap.xml' )->body, '<url>' );
$two = substr_count( fetch( '/post-sitemap2.xml' )->body, '<url>' );
test( 'big sitemaps split at 1,000', 1000 === $one && $two > 100 && 404 === fetch( '/post-sitemap3.xml' )->code, array( $one, $two ) );
$wpdb->query( "DELETE FROM $wpdb->posts WHERE post_name LIKE 'bulk-%'" );
( new \RustSEO\Modules\Sitemaps() )->expire();
fresh();

section( 'After switching from another plugin' );
$tag_out = static fn( $html ) => trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) ) );
$left = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Left over', 'post_name' => 'left-over', 'post_status' => 'publish', 'post_content' => '<!-- wp:yoast-seo/breadcrumbs /--><p>[wpseo_breadcrumb][old_thing id="4"] We sell eggs [fresh ones] daily.</p>' ) );
fresh();
$page = fetch( '/left-over/' );
test( 'old breadcrumb block and shortcode still work', 2 === substr_count( $page->body, 'class="rustseo-breadcrumbs"' ) && ! str_contains( $page->body, '[wpseo_breadcrumb]' ), substr_count( $page->body, 'class="rustseo-breadcrumbs"' ) );
test( 'shortcodes stay out of descriptions, brackets do not', 'We sell eggs [fresh ones] daily.' === tag( $page, '/<meta name="description" content="(.*?)"/' ), tag( $page, '/<meta name="description" content="(.*?)"/' ) );
$faq_of = static function ( $content ) use ( $left ) {
	wp_update_post( wp_slash( array( 'ID' => $left, 'post_content' => $content ) ) );
	return array( 'q' => RustSEO\Schema\Blocks::questions( get_post( $left ), false ), 'h' => RustSEO\Schema\Blocks::howtos( get_post( $left ) ) );
};
$q = $faq_of( '<!-- wp:yoast/faq-block {"questions":[{"id":"a","jsonQuestion":"Do hens fly?","jsonAnswer":"A \u003cstrong\u003elittle\u003c/strong\u003e."}]} --><div></div><!-- /wp:yoast/faq-block -->' )['q'];
test( 'Yoast FAQ block', 'Do hens fly?' === ( $q[0]['name'] ?? '' ) && 'A <strong>little</strong>.' === $q[0]['acceptedAnswer']['text'], $q );
$q = $faq_of( '<!-- wp:rank-math/faq-block {"questions":[{"title":"Q1","content":"A1","visible":true},{"title":"Q2","content":"A2","visible":false}]} /-->' )['q'];
fresh();
test( 'Rank Math FAQ block, with its text', 1 === count( $q ) && 'Q1' === $q[0]['name'] && str_contains( fetch( '/left-over/' )->body, '<h3>Q1</h3><p>A1</p>' ), $q );
$q = $faq_of( '<!-- wp:aioseo/faq --><div class="wp-block-aioseo-faq"><h3 class="aioseo-faq-block-question">Why eggs?</h3><div class="aioseo-faq-block-answer"><!-- wp:paragraph --><p>Breakfast.</p><!-- /wp:paragraph --></div></div><!-- /wp:aioseo/faq -->' )['q'];
test( 'AIOSEO FAQ block', 'Why eggs?' === ( $q[0]['name'] ?? '' ) && '<p>Breakfast.</p>' === $q[0]['acceptedAnswer']['text'], $q );
$how = $faq_of( '<!-- wp:yoast/how-to-block {"hasDuration":true,"days":"","hours":"1","minutes":"30","jsonDescription":"Build it.","steps":[{"id":"s","jsonName":"Cut","jsonText":"Cut wood."}]} --><div></div><!-- /wp:yoast/how-to-block -->' )['h'];
test( 'Yoast how-to block', 90 === ( $how[0]['minutes'] ?? 0 ) && 'Build it.' === $how[0]['description'] && 'Cut' === $how[0]['steps'][0]['name'], $how );
test( 'odd block data is survived', array( 'q' => array(), 'h' => array() ) === $faq_of( '<!-- wp:yoast/faq-block {"questions":"x"} /--><!-- wp:yoast/how-to-block {"steps":[["a"]]} /--><!-- wp:rank-math/faq-block {"questions":[{"title":["x"],"visible":true}]} /-->' ) );
wp_delete_post( $left, true );

section( 'Names, tags and addresses' );
$bird = get_term( $hens )->slug;
$spot = get_post( $parent )->post_name;
Settings::update( array( 'pt_post_title' => '%%categories%% %%type%% %%types%% %%tags%% %%terms:category%%' ) );
fresh();
test( 'lists and type names', str_contains( (string) tag( fetch( '/raising-hens/' ), '/<title>(.*?)<\/title>/' ), get_term( $hens )->name . ' Post Posts' ), tag( fetch( '/raising-hens/' ), '/<title>(.*?)<\/title>/' ) );
Settings::update( array( 'pt_post_title' => '%%title%% %%today%%' ) );
fresh();
fetch( '/raising-hens/' );
test( 'pages showing today\'s date are kept for one day', str_ends_with( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT version FROM ' . Database::table( 'indexables' ) . " WHERE object_type = 'post' AND object_id = %d", $article ) ), wp_date( '.md' ) ) );
delete_option( 'rustseo' );
wp_insert_term( 'Ducks', 'category' );
fresh();
$mixed = fetch( "/category/$bird,ducks/" );
test( 'a mix of categories is hidden, with no canonical', str_contains( $mixed->body, 'noindex' ) && ! str_contains( $mixed->body, 'rel="canonical"' ) );
test( 'and does not disturb the real one', str_contains( fetch( "/category/animals/$bird/" )->body, 'rel="canonical"' ) );
test( 'a page number that does not exist falls back', home_url( '/raising-hens/' ) === tag( fetch( '/raising-hens/99/' ), '/rel="canonical" href="(.*?)"/' ) || 200 !== fetch( '/raising-hens/99/' )->code, tag( fetch( '/raising-hens/99/' ), '/rel="canonical" href="(.*?)"/' ) );

Settings::update( array( 'category_base_off' => true ) );
wp_insert_term( 'Same spot', 'category', array( 'slug' => $spot ) );
fresh();
fetch( '/' ); // Rebuilds the rules.
fresh();
test( 'short category address works', 200 === fetch( "/animals/$bird/" )->code && home_url( "/animals/$bird/" ) === tag( fetch( "/animals/$bird/" ), '/rel="canonical" href="(.*?)"/' ), fetch( "/animals/$bird/" )->code );
test( 'the long one redirects', home_url( "/animals/$bird/" ) === fetch( "/category/animals/$bird/" )->location && str_ends_with( fetch( "/category/animals/$bird/" . '?a=b' )->location, "/animals/$bird/" . '?a=b' ), fetch( "/category/animals/$bird/" )->location );
test( 'its feed too', str_ends_with( fetch( '/category/animals/feed/' )->location, '/animals/feed/' ) && 200 === fetch( '/animals/feed/' )->code, fetch( '/category/animals/feed/' )->location );
test( 'a page with the same address wins', str_contains( fetch( "/$spot/" )->body, 'About us.' ) && str_contains( get_term_link( $spot, 'category' ), "/category/$spot" ), get_term_link( $spot, 'category' ) );
$odd = array();
foreach ( array( 'category', 'feed', '2026', 'page', '東京' ) as $name ) {
	$odd[ $name ] = wp_insert_term( $name, 'category' )['term_id'];
}
fresh();
fetch( '/' );
fresh();
$long = static fn( $name ) => str_contains( get_term_link( (int) $odd[ $name ], 'category' ), '/category/' );
test( 'addresses WordPress needs are left alone', $long( 'category' ) && $long( 'feed' ) && $long( '2026' ) && $long( 'page' ) && ! $long( '東京' ) );
test( 'no category redirects to itself', 200 === fetch( get_term_link( (int) $odd['category'], 'category' ) )->code && str_contains( fetch( '/feed/' )->body, '<rss' ) );
$tokyo = get_term_link( (int) $odd['東京'], 'category' );
test( 'names in any script work', 200 === fetch( $tokyo )->code && 200 === fetch( preg_replace_callback( '/%[0-9a-f]{2}/', static fn( $m ) => strtoupper( $m[0] ), $tokyo ) )->code, $tokyo );
$rules = array_filter( get_option( 'rewrite_rules' ), static fn( $q ) => ! str_starts_with( $q, 'index.php?category_name=$matches[1]' ) );
delete_transient( 'rustseo_rules_repaired' );
update_option( 'rewrite_rules', $rules );
fetch( '/' );
test( 'lost rules come back by themselves', 200 === fetch( $tokyo )->code );
$draft = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Animals', 'post_name' => 'animals', 'post_status' => 'draft' ) );
fresh();
test( 'a draft does not take an address', ! str_contains( get_term_link( 'animals', 'category' ), '/category/' ) );
wp_publish_post( $draft );
fresh();
test( 'a published page does', str_contains( get_term_link( 'animals', 'category' ), '/category/' ) );
wp_trash_post( $draft );
fresh();
test( 'and gives it back', ! str_contains( get_term_link( 'animals', 'category' ), '/category/' ) );
wp_delete_post( $draft, true );
foreach ( $odd as $id ) {
	wp_delete_term( $id, 'category' );
}
fresh();
fetch( '/' );
fresh();
test( 'the sitemap follows', str_contains( fetch( '/category-sitemap.xml' )->body, home_url( '/animals/' ) ) );
Settings::update( array( 'category_base_off' => false ) );
fresh();
fetch( '/' );
fresh();
test( 'and it can be undone', 200 === fetch( "/category/animals/$bird/" )->code );
wp_delete_term( get_term_by( 'slug', $spot, 'category' )->term_id, 'category' );
wp_delete_term( get_term_by( 'slug', 'ducks', 'category' )->term_id, 'category' );

section( 'Tidying and people' );
Settings::update( array( 'clean_search' => true, 'date_off' => true ) );
fresh();
test( 'spam searches are refused', 404 === fetch( '/?s=' . rawurlencode( 'buy【www.spam.test】' ) )->code && 200 === fetch( '/?s=brown+hens' )->code && 200 === fetch( '/?s=' . rawurlencode( 'café 2:30 "eggs"' ) )->code );
$cookie = static function () {
	$until = time() + 600;
	$token = WP_Session_Tokens::get_instance( 1 )->create( $until );
	return array( 'Cookie: ' . LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie( 1, $until, 'logged_in', $token ) . '; ' . AUTH_COOKIE . '=' . wp_generate_auth_cookie( 1, $until, 'auth', $token ) );
};
$ch = curl_init( admin_url( 'edit.php?s=' . rawurlencode( 'https://nothing.example/' ) ) );
curl_setopt_array( $ch, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_HTTPHEADER => $cookie() ) );
curl_exec( $ch ); // The first visit after activation goes to the welcome screen.
$list = (string) curl_exec( $ch );
test( 'but searching in wp-admin still works', str_contains( $list, 'nothing.example' ) && str_contains( $list, 'no-items' ), substr( wp_strip_all_tags( $list ), 0, 200 ) );
test( 'date archives can be turned off', home_url( '/' ) === fetch( '/' . wp_date( 'Y' ) . '/' )->location );
test( 'feeds are not for listing', str_contains( strtolower( fetch( '/feed/' )->headers ), 'x-robots-tag: noindex' ) );
Settings::update( array( 'author_off' => true ) );
fresh();
test( 'author pages can be turned off, sitemap included', home_url( '/' ) === fetch( get_author_posts_url( 1 ) )->location && 404 === fetch( '/author-sitemap.xml' )->code );
Settings::update( array( 'clean_search' => false, 'date_off' => false, 'author_off' => false, 'org_size' => '10-50', 'org_email' => 'a@b.test', 'policy_ethics' => array( $parent ), 'site_alt_name' => 'TJF' ) );
fresh();
$quiet = wp_insert_user( array( 'user_login' => 'quiet', 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
$graph = json_decode( (string) preg_replace( '#.*<script type="application/ld\+json">(.*?)</script>.*#s', '$1', fetch( '/' )->body ), true )['@graph'];
$org   = array_values( array_filter( $graph, static fn( $n ) => 'Organization' === $n['@type'] ) )[0];
$site  = array_values( array_filter( $graph, static fn( $n ) => 'WebSite' === $n['@type'] ) )[0];
test( 'organization facts and policies', 50 === ( $org['numberOfEmployees']['maxValue'] ?? 0 ) && get_permalink( $parent ) === ( $org['ethicsPolicy'] ?? '' ) && 'TJF' === $site['alternateName'], $org );
test( 'policies nobody chose are left out', ! isset( $org['correctionsPolicy'] ) );
test( 'an author with nothing published is hidden', true === RustSEO\Indexables\Repository::get( RustSEO\Core\Context::make( 'author', get_userdata( $quiet ) ) )['robots']['noindex'] );
$given = wp_insert_post( array( 'post_title' => 'Given away', 'post_status' => 'publish', 'post_author' => 1 ) );
wp_update_post( array( 'ID' => $given, 'post_author' => $quiet ) );
$shown = static fn() => ! RustSEO\Indexables\Repository::get( RustSEO\Core\Context::make( 'author', get_userdata( $quiet ) ) )['robots']['noindex'];
test( 'until a post is theirs', $shown() );
wp_delete_post( $given, true );
test( 'and again when it is gone', ! $shown() );
remove_user( $quiet );

section( 'Sitemaps and links' );
test( 'categories and authors have dates', 1 === preg_match( "#/category/animals/$bird/</loc><lastmod>#", fetch( '/category-sitemap.xml' )->body ) && str_contains( fetch( '/author-sitemap.xml' )->body, '<lastmod>' ) );
test( 'every listed sitemap has a date', ! preg_match( '#</loc></sitemap>#', fetch( '/sitemap_index.xml' )->body ), fetch( '/sitemap_index.xml' )->body );
$list = html_entity_decode( do_shortcode( '[rustseo_sitemap]' ) );
test( 'the readable sitemap', str_contains( $list, '/raising-hens/' ) && strpos( $list, '<h2>Pages' ) < strpos( $list, '<h2>Posts' ), $list );
$early = wp_insert_post( array( 'post_title' => 'Early', 'post_status' => 'publish', 'post_content' => '<a href="' . home_url( '/later-page/' ) . '">x</a> <a href="' . str_replace( '://', '://www.', home_url( '/later-page/?a' ) ) . '">y</a>' ) );
$later = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Later page', 'post_status' => 'publish', 'post_content' => 'Hi' ) );
test( 'links count once their target is published', 1 === RustSEO\Modules\Links::inbound( array( $later ) )[ $later ], $wpdb->get_results( 'SELECT * FROM ' . Database::table( 'links' ) . " WHERE post_id = $early" ) );
test( 'www is the same site', 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::table( 'links' ) . " WHERE post_id = $early AND type = 'external'" ) );
wp_delete_post( $early, true );
wp_delete_post( $later, true );

section( 'Saving without a new date' );
$wpdb->update( $wpdb->posts, array( 'post_modified' => '2020-01-02 03:04:05', 'post_modified_gmt' => '2020-01-02 03:04:05' ), array( 'ID' => $article ) );
clean_post_cache( $article );
rest( 'POST', "/wp/v2/posts/$article", array( 'title' => 'Raising Hens & Chicks!', 'rustseo' => array( 'keep_date' => '1' ) ) );
test( 'the date is kept when asked', '2020-01-02 03:04:05' === get_post( $article )->post_modified && 'Raising Hens & Chicks!' === html_entity_decode( get_post( $article )->post_title ), get_post( $article )->post_modified );
rest( 'POST', "/wp/v2/posts/$article", array( 'title' => 'Raising Hens & Chicks', 'rustseo' => array( 'crumb' => '' ) ) );
test( 'only for that save', '2020-01-02 03:04:05' !== get_post( $article )->post_modified );

section( 'AI drafts and abilities' );
remove_all_filters( 'rustseo_ai_ideas' );
test( 'drafts need a provider', 400 === rest( 'POST', '/rustseo/v1/ai/draft', array( 'id' => $article ) )->code );
$asked = array();
$stub  = static function ( $null, $ask ) use ( &$asked ) {
	$asked = $ask;
	return array( '"A <b>draft</b>"', 'Second' );
};
add_filter( 'rustseo_ai_ideas', $stub, 10, 2 );
test( 'one clean draft per page', array( 'ideas' => array( 'A draft' ) ) === rest( 'POST', '/rustseo/v1/ai/draft', array( 'id' => $article ) )->data && str_contains( $asked['content'], 'Hens are easy' ), $asked );
$png = wp_upload_bits( 'dot.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );
$dot = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'dot', 'post_status' => 'inherit' ), $png['file'] );
$pic = wp_insert_post( array( 'post_title' => 'With picture', 'post_status' => 'publish', 'post_content' => "<p>Before it.</p><img class=\"wp-image-$dot\" src=\"x\"><p>After it.</p>" ) );
rest( 'POST', '/rustseo/v1/ai/alt', array( 'id' => $dot ) );
test( 'alt text gets the words around the image', 'alt' === $asked['kind'] && 'With picture' === $asked['heading'] && str_contains( $asked['content'], "Before it.\n[the image is here]\nAfter it." ), $asked );
test( 'nothing is saved by asking', '' === get_post_meta( $dot, '_wp_attachment_image_alt', true ) );
remove_filter( 'rustseo_ai_ideas', $stub );
wp_delete_attachment( $dot, true );
wp_delete_post( $pic, true );
if ( function_exists( 'wp_get_ability' ) ) {
	$do  = static fn( $name, $input = array() ) => wp_get_ability( "rustseo/$name" )->execute( $input );
	$set = $do( 'update-page', array( 'id' => $article, 'description' => 'Set by an assistant.' ) );
	test( 'an assistant can read and write', ! is_wp_error( $set ) && 'Set by an assistant.' === $set['live']['description'] && 'Set by an assistant.' === $do( 'get-page', array( 'id' => $article ) )['written']['description'], $set );
	test( 'and find work', ! is_wp_error( $do( 'find-pages' ) ) && isset( $do( 'find-pages', array( 'problem' => 'orphan' ) )['pages'] ) && isset( $do( 'broken-addresses' )['addresses'] ), $do( 'find-pages' ) );
	$do( 'update-page', array( 'id' => $article, 'description' => '' ) );
	wp_set_current_user( 0 );
	test( 'strangers cannot', is_wp_error( $do( 'update-page', array( 'id' => $article, 'title' => 'x' ) ) ) && is_wp_error( $do( 'broken-addresses' ) ) );
	wp_set_current_user( 1 );
}
delete_option( 'rustseo' );
Repository::expire_all();
fresh();

section( 'Every template tag of other plugins' );
$tags = static function ( $source, $text ) {
	$importer = new RustSEO\Modules\Importer();
	( new ReflectionProperty( $importer, 'source' ) )->setValue( $importer, $source );
	return ( new ReflectionMethod( $importer, 'tags' ) )->invoke( $importer, $text );
};
test( 'AIOSEO', '%%excerpt%% %%field:color%% %%terms:genre%%  #1 #eggs' === $tags( 'aioseo', '#post_content #custom_field-color #tax_name-genre #author_url #1 #eggs' ), $tags( 'aioseo', '#post_content #custom_field-color #tax_name-genre #author_url #1 #eggs' ) );
test( 'Rank Math', '%%field:color%% %%terms:genre%% %%date%%  100%' === $tags( 'rankmath', '%customfield(color)% %customterm(genre)% %date(F Y)% %count(comments)% 100%' ), $tags( 'rankmath', '%customfield(color)% %customterm(genre)% %date(F Y)% %count(comments)% 100%' ) );
test( 'SEOPress', '%%field:my_key2%% %%terms:genre%% %%excerpt%% ' === $tags( 'seopress', '%%_cf_my_key2%% %%_ct_genre%% %%post_content%% %%siteurl%%' ), $tags( 'seopress', '%%_cf_my_key2%% %%_ct_genre%% %%post_content%% %%siteurl%%' ) );
test( 'Yoast', '%%field:x%% %%categories%% ' === $tags( 'yoast', '%%cf_x%% %%category%% %%ct_desc_x%%' ) );

test( 'SEOPress: first tag only', '%%tag%%' === $tags( 'seopress', '%%post_tag%%' ) );

section( 'Something new at an old address' );
$old = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Barn', 'post_name' => 'barn', 'post_status' => 'publish' ) );
wp_update_post( array( 'ID' => $old, 'post_name' => 'big-barn' ) );
fresh();
test( 'renaming leaves a redirect', home_url( '/big-barn/' ) === fetch( '/barn/' )->location );
$new_barn = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'New barn', 'post_name' => 'barn', 'post_status' => 'draft' ) );
fresh();
test( 'a draft does not disturb it', home_url( '/big-barn/' ) === fetch( '/barn/' )->location );
wp_publish_post( $new_barn );
fresh();
test( 'a new page there can be seen', str_contains( fetch( '/barn/' )->body, 'New barn' ), fetch( '/barn/' )->location );
test( 'and the redirect is only switched off', '0' === (string) $wpdb->get_var( 'SELECT enabled FROM ' . Database::table( 'redirects' ) . " WHERE source = '/barn'" ) );
$first = wp_insert_term( 'Silo', 'category' )['term_id'];
wp_update_term( $first, 'category', array( 'slug' => 'tall-silo' ) );
$second = wp_insert_term( 'Silo again', 'category', array( 'slug' => 'silo' ) )['term_id'];
fresh();
test( 'the same for categories', 200 === fetch( get_term_link( $second, 'category' ) )->code );
wp_delete_term( $first, 'category' );
wp_delete_term( $second, 'category' );
wp_delete_post( $old, true );
wp_delete_post( $new_barn, true );
$wpdb->query( 'DELETE FROM ' . Database::table( 'redirects' ) . " WHERE source LIKE '%barn' OR source LIKE '%silo'" );

section( 'Updating from an older version' );
Settings::update( array( 'pt_page_desc' => '#post_content', 'pt_post_desc' => 'Love #eggs' ) );
Fields::save( 'post', $article, array( 'description' => 'About #custom_field-color "now"' ) );
update_option( 'rustseo_db', '2' );
Database::maybe_upgrade();
test( 'untranslated AIOSEO tags are repaired', '%%excerpt%%' === Settings::get( 'pt_page_desc' ) && 'Love #eggs' === Settings::get( 'pt_post_desc' ) && 'About %%field:color%% "now"' === Fields::get( 'post', $article, 'description' ), Fields::get( 'post', $article, 'description' ) );
Fields::save( 'post', $article, array( 'description' => '' ) );
Settings::update( array( 'pt_page_desc' => '', 'pt_post_desc' => '' ) );

section( 'Clearing up after another SEO plugin' );
update_option( 'rustseo_standby', 'Some SEO' );
update_option( 'rewrite_rules', array( '([^/]+?)-sitemap\.xml$' => 'index.php?old_seo=$matches[1]' ) + get_option( 'rewrite_rules' ) );
fetch( '/' );
fresh();
test( 'its leftover rules go', ! isset( get_option( 'rewrite_rules' )['([^/]+?)-sitemap\.xml$'] ) && false === get_option( 'rustseo_standby' ) );
test( 'its sitemap address leads to ours', home_url( '/sitemap_index.xml' ) === fetch( '/sitemaps.xml' )->location );
test( 'AI replies are asked for in a shape every provider accepts', 'object' === RustSEO\Modules\Ai::REPLY['type'] && false === RustSEO\Modules\Ai::REPLY['additionalProperties'] && array_keys( RustSEO\Modules\Ai::REPLY['properties'] ) === RustSEO\Modules\Ai::REPLY['required'] );

section( 'Hostile input' );
$bad   = '"><script>alert(1)</script>';
$names = array( 'title', 'description', 'og_title', 'og_image', 'x_title', 'canonical', 'crumb', 'focus' );
Fields::save( 'post', $article, array_fill_keys( $names, $bad ) );
wp_set_current_user( 1 );
Settings::update( array( 'org_name' => $bad, 'crumbs_home' => $bad, 'crumbs_sep' => $bad, 'verify_google' => $bad, 'crumbs_auto' => true ) );
fresh();
foreach ( array( '/raising-hens/', '/' ) as $path ) {
	test( "no script gets out on $path", ! str_contains( fetch( $path )->body, '<script>alert(1)' ) );
}
// WordPress lets administrators put markup in titles, and themes print it. Only the head is ours.
$mark = wp_insert_post( array( 'post_title' => 'Hen</title><script>alert(1)</script>', 'post_name' => 'hostile', 'post_status' => 'publish', 'post_content' => 'a"b<script>alert(1)</script> </script> ]]>' ) );
$head = explode( '</head>', fetch( '/hostile/' )->body )[0];
test( 'nor from a post title in the head', ! str_contains( $head, '<script>alert(1)' ) );
test( 'sitemaps stay valid', (bool) simplexml_load_string( fetch( '/post-sitemap.xml' )->body ) );
rest( 'GET', '/rustseo/v1/content', array( 'search' => "' OR 1=1 -- ", 'type' => "post' OR '1'='1", 'page' => '-5' ) );
rest( 'GET', '/rustseo/v1/redirects', array( 'search' => "%' OR 1=1 -- " ) );
rest( 'GET', '/rustseo/v1/keyphrase', array( 'focus' => "x' OR '1'='1" ) );
test( 'odd searches cause no database errors', '' === $wpdb->last_error, $wpdb->last_error );
test( 'redirect targets cannot run script', ! str_contains( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT target FROM ' . Database::table( 'redirects' ) . ' WHERE id = %d', Redirects::save( array( 'source' => '/js', 'target' => 'javascript:alert(1)' ) ) ) ), 'javascript:' ) || str_starts_with( fetch( '/js' )->location, home_url() ) );
$open = array();
foreach ( rest_get_server()->get_routes( 'rustseo/v1' ) as $route => $handlers ) {
	foreach ( $handlers as $handler ) {
		foreach ( array_keys( $handler['methods'] ) as $method ) {
			if ( ! in_array( $route, array( '/rustseo/v1', '/rustseo/v1/head' ), true ) && 401 !== rest( $method, $route, array(), 0 )->code ) {
				$open[] = "$method $route";
			}
		}
	}
}
test( 'nothing private answers strangers', ! $open, $open );
wp_set_current_user( 1 );
Fields::save( 'post', $article, array_fill_keys( $names, '' ) );
wp_delete_post( $mark, true );
Settings::update( array( 'org_name' => '', 'crumbs_home' => 'Home', 'crumbs_sep' => '›', 'verify_google' => '', 'crumbs_auto' => false ) );

section( 'Settings' );
$saved = Settings::update( array( 'separator' => 'nonsense', 'pt_post_title' => '%%title%% <script>x</script> %%category%%', 'made_up' => 1 ) );
test( 'values are cleaned', '-' === $saved['separator'] && '%%title%% %%category%%' === $saved['pt_post_title'] && ! isset( $saved['made_up'] ), array( $saved['separator'], $saved['pt_post_title'] ) );

foreach ( $ids as $id ) {
	remove_user( $id );
}
delete_option( 'rustseo' );
Repository::expire_all();
echo "\n$pass passed, $fail failed\n";

if ( in_array( '--uninstall', $argv, true ) ) {
	// Leaves the test site without RustSEO data. Reactivate the plugin afterwards.
	define( 'WP_UNINSTALL_PLUGIN', 'rustseo/rustseo.php' );
	define( 'RUSTSEO_DELETE_DATA', true );
	include dirname( __DIR__ ) . '/uninstall.php';
	$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key LIKE '%rustseo%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->termmeta WHERE meta_key LIKE '%rustseo%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->options WHERE option_name LIKE '%rustseo%'" ) + count( $wpdb->get_col( "SHOW TABLES LIKE '%rustseo%'" ) );
	test( 'uninstalling removes everything', 0 === $left && ! get_role( 'rustseo_manager' ), $left );
	echo "uninstall: " . ( $left ? 'FAILED' : 'clean' ) . "\n";
}
exit( $fail ? 1 : 0 );
