<?php
/**
 * Template functions of other SEO plugins, for themes that still call them.
 * Loaded by Modules\Leftovers on the public site, only when no other SEO plugin is active.
 */
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'yoast_breadcrumb' ) ) {
	function yoast_breadcrumb( $before = '', $after = '', $display = true ) {
		$html = \RustSEO\Modules\Breadcrumbs::render();
		$html = $html ? $before . $html . $after : '';
		if ( $display ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in render(); the wrappers come from the theme.
		}
		return $html;
	}
}
if ( ! function_exists( 'rank_math_the_breadcrumbs' ) ) {
	function rank_math_the_breadcrumbs() {
		rustseo_breadcrumbs();
	}
}
if ( ! function_exists( 'aioseo_breadcrumbs' ) ) {
	function aioseo_breadcrumbs( $display = true ) {
		return yoast_breadcrumb( '', '', $display );
	}
}
if ( ! function_exists( 'seopress_display_breadcrumbs' ) ) {
	function seopress_display_breadcrumbs( $display = true ) {
		return yoast_breadcrumb( '', '', $display );
	}
}
