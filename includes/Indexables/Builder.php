<?php
namespace RustSEO\Indexables;

use RustSEO\Core\Context;
use RustSEO\Modules\{Breadcrumbs, Schema, Social};

defined( 'ABSPATH' ) || exit;

/**
 * Computes everything a page's head needs, as one plain array.
 *
 * To store something new for every page, add it here and bump
 * Repository::FORMAT. The front end, REST and headless output all read this.
 */
final class Builder {

	public static function build( Context $ctx ) {
		$noindex = $ctx->is_noindex();
		$data    = array(
			'title'       => $ctx->title(),
			'description' => $ctx->description(),
			// A canonical on a noindexed page sends mixed signals, so leave it out.
			'canonical'   => $noindex ? '' : $ctx->canonical(),
			'robots'      => array(
				'noindex'  => $noindex,
				'nofollow' => '1' === $ctx->field( 'nofollow' ),
				'extra'    => array_values( array_filter( explode( ',', $ctx->field( 'robots' ) ) ) ),
			),
			'crumbs'      => Breadcrumbs::trail( $ctx ),
			'og'          => Social::og( $ctx ),
			'x'           => Social::x( $ctx ),
			'schema'      => Schema::graph( $ctx ),
			'author'      => Social::is_article( $ctx ) ? get_the_author_meta( 'display_name', $ctx->object->post_author ) : '',
		);
		return apply_filters( 'rustseo_indexable_data', $data, $ctx );
	}
}
