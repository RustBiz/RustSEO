<?php
namespace RustSEO\Addons;

use RustSEO\Core\{Context, Fields, Module};
use RustSEO\Modules\Sitemaps;

defined( 'ABSPATH' ) || exit;

/** Video SEO: finds videos in pages, then adds schema and a video sitemap. */
class Video extends Module {

	public function front_hooks() {
		add_filter( 'rustseo_sitemap_index', array( $this, 'index' ) );
		add_filter( 'rustseo_sitemap_xml', array( $this, 'xml' ), 10, 3 );
	}

	public function hooks() {
		add_filter( 'rustseo_schema_graph', array( $this, 'schema' ), 10, 2 );
	}

	/**
	 * Videos in a page. YouTube, Vimeo, and files uploaded here or linked.
	 * One without a picture to show is left out, since search engines need it.
	 *
	 * @return array[] [ embed, file, thumb, minutes_iso ]
	 */
	public static function find( $post ) {
		if ( '' !== $post->post_password ) {
			return array();
		}
		$html  = $post->post_content;
		$cover = (string) get_the_post_thumbnail_url( $post, 'full' );
		$found = array();
		preg_match_all( '#(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^\s"\'<]*?(?:&|&amp;|\\\\u0026))?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})#i', $html, $m );
		foreach ( array_unique( $m[1] ) as $id ) {
			$found[] = array( 'embed' => "https://www.youtube.com/embed/$id", 'file' => '', 'thumb' => "https://i.ytimg.com/vi/$id/hqdefault.jpg", 'length' => '' );
		}
		preg_match_all( '#vimeo\.com/(?:video/)?(\d{6,})#i', $html, $m );
		foreach ( array_unique( $m[1] ) as $id ) {
			$found[] = array( 'embed' => "https://player.vimeo.com/video/$id", 'file' => '', 'thumb' => $cover, 'length' => '' );
		}
		preg_match_all( '#<video\b[^>]*>.*?</video>|<video\b[^>]*/>#is', $html, $m );
		foreach ( $m[0] as $tag ) {
			if ( ! preg_match( '/\ssrc=["\']([^"\']+)/i', $tag, $src ) ) {
				continue;
			}
			$file   = html_entity_decode( $src[1] );
			$file   = str_starts_with( $file, '/' ) && ! str_starts_with( $file, '//' ) ? home_url( $file ) : $file;
			$id     = attachment_url_to_postid( $file );
			$meta   = $id ? wp_get_attachment_metadata( $id ) : array();
			$length = (int) ( $meta['length'] ?? 0 );
			$thumb  = preg_match( '/\sposter=["\']([^"\']+)/i', $tag, $poster ) ? html_entity_decode( $poster[1] ) : ( $id ? (string) get_the_post_thumbnail_url( $id, 'full' ) : '' );
			$found[] = array( 'embed' => '', 'file' => $file, 'thumb' => $thumb ?: $cover, 'length' => $length ? 'PT' . $length . 'S' : '', 'seconds' => $length );
		}
		return array_slice( array_values( array_filter( apply_filters( 'rustseo_videos', $found, $post ), static fn( $v ) => '' !== $v['thumb'] ) ), 0, 20 );
	}

	public function schema( $graph, Context $ctx ) {
		if ( 'post' !== $ctx->kind ) {
			return $graph;
		}
		$url = $ctx->canonical() ?: $ctx->url();
		foreach ( self::find( $ctx->object ) as $i => $video ) {
			$graph[] = array(
				'@type'            => 'VideoObject',
				'@id'              => $url . '#video' . ( $i ? '-' . ( $i + 1 ) : '' ),
				'name'             => $ctx->name() . ( $i ? ' (' . ( $i + 1 ) . ')' : '' ),
				'description'      => $ctx->description() ?: $ctx->name(),
				'thumbnailUrl'     => $video['thumb'],
				'uploadDate'       => get_post_time( DATE_W3C, true, $ctx->object ),
				'embedUrl'         => $video['embed'],
				'contentUrl'       => $video['file'],
				'duration'         => $video['length'],
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
			);
		}
		return $graph;
	}

	/** Posts whose content might hold a video. find() makes sure. */
	private static function posts() {
		global $wpdb;
		$types = Sitemaps::post_types();
		if ( ! $types ) {
			return array();
		}
		$types = "'" . implode( "','", array_map( 'esc_sql', $types ) ) . "'";
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ($types) AND ( m.meta_value IS NULL OR m.meta_value <> '1' ) AND ( p.post_content LIKE %s OR p.post_content LIKE %s OR p.post_content LIKE %s ) ORDER BY p.post_modified_gmt DESC LIMIT 1000", Fields::PREFIX . 'noindex', '%youtu%', '%vimeo.com%', '%<video%' ) ); // phpcs:ignore WordPress.DB -- escaped type names.
		return array_filter( array_map( 'get_post', $ids ) );
	}

	public function index( $items ) {
		foreach ( self::posts() as $post ) {
			if ( self::find( $post ) ) {
				$items[] = array( 'video-sitemap', get_lastpostmodified( 'gmt' ) );
				break;
			}
		}
		return $items;
	}

	public function xml( $xml, $name, $page ) {
		if ( 'video' !== $name || 1 !== $page ) {
			return $xml;
		}
		$rows = '';
		foreach ( self::posts() as $post ) {
			$videos = self::find( $post );
			if ( ! $videos ) {
				continue;
			}
			$ctx   = Context::for_post( $post );
			$rows .= '<url><loc>' . esc_url( get_permalink( $post ) ) . '</loc>';
			foreach ( $videos as $i => $video ) {
				$rows .= '<video:video><video:thumbnail_loc>' . esc_url( $video['thumb'] ) . '</video:thumbnail_loc><video:title>' . esc_xml( $ctx->name() . ( $i ? ' (' . ( $i + 1 ) . ')' : '' ) ) . '</video:title><video:description>' . esc_xml( $ctx->description() ?: $ctx->name() ) . '</video:description>'
					. ( $video['file'] ? '<video:content_loc>' . esc_url( $video['file'] ) . '</video:content_loc>' : '<video:player_loc>' . esc_url( $video['embed'] ) . '</video:player_loc>' )
					. ( ! empty( $video['seconds'] ) ? '<video:duration>' . min( 28800, (int) $video['seconds'] ) . '</video:duration>' : '' )
					. '<video:publication_date>' . get_post_time( DATE_W3C, true, $post ) . '</video:publication_date></video:video>';
			}
			$rows .= "</url>\n";
		}
		return $rows ? Sitemaps::header( '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' ) . $rows . '</urlset>' : '';
	}
}
