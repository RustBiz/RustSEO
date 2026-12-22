<?php
namespace RustSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Base class for features. Override only what the feature needs.
 */
abstract class Module {

	/** Attach hooks. Always runs, on every request. */
	public function hooks() {}

	/**
	 * Attach hooks that print SEO output on the public site.
	 * Skipped while another SEO plugin is active, so tags are never doubled.
	 */
	public function front_hooks() {}

	/** Register REST routes under Plugin::REST. */
	public function routes() {}

	/**
	 * Declare settings. Returns a list of sections:
	 * [ 'tab' => 'content', 'title' => '', 'desc' => '', 'fields' => [ [ 'id', 'type', 'label', 'help', 'default', 'options' ] ] ]
	 * Field types: text, textarea, template, toggle, select, checks, image, number, posts, locations.
	 * 'show_if' => [ other id, [ values ] ] hides a field until another has one of those values.
	 */
	public function settings() {
		return array();
	}

	/** Shorthand for registering a route. $cap is a capability or a callback ('__return_true' makes it public). */
	protected function route( $path, $methods, $callback, $cap = 'rustseo_manage', $args = array() ) {
		register_rest_route(
			Plugin::REST,
			$path,
			array(
				'methods'             => $methods,
				'callback'            => $callback,
				'permission_callback' => is_string( $cap ) && ! function_exists( $cap ) ? static fn() => current_user_can( $cap ) : $cap,
				'args'                => $args,
			)
		);
	}
}
