<?php
namespace RustSEO\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Capabilities and the two SEO roles.
 *
 *   rustseo_manage     Settings and tools
 *   rustseo_redirects  Redirects and the 404 log
 *   rustseo_advanced   Canonical, robots and schema on a post
 *
 * Administrators and editors get theirs worked out on the fly rather than
 * stored, so they can never be lost or left behind after uninstalling.
 */
final class Roles {

	const CAPS = array( 'rustseo_manage', 'rustseo_redirects', 'rustseo_advanced' );

	/** Extra capabilities on top of a normal Editor. */
	const ROLES = array(
		'rustseo_manager' => array( 'SEO Manager', array( 'rustseo_manage', 'rustseo_redirects', 'rustseo_advanced' ) ),
		'rustseo_editor'  => array( 'SEO Editor', array( 'rustseo_redirects', 'rustseo_advanced' ) ),
	);

	public static function hooks() {
		add_filter( 'user_has_cap', array( self::class, 'grant' ) );
	}

	public static function grant( $caps ) {
		if ( ! empty( $caps['manage_options'] ) ) {
			return array_merge( $caps, array_fill_keys( self::CAPS, true ) );
		}
		if ( ! empty( $caps['edit_others_posts'] ) ) {
			$caps['rustseo_advanced'] = true;
		}
		return $caps;
	}

	public static function install() {
		$editor = get_role( 'editor' );
		foreach ( self::ROLES as $id => list( $name, $extra ) ) {
			if ( ! get_role( $id ) ) {
				add_role( $id, $name, array_merge( $editor ? $editor->capabilities : array( 'read' => true ), array_fill_keys( $extra, true ) ) );
			}
		}
	}

	public static function uninstall() {
		array_map( 'remove_role', array_keys( self::ROLES ) );
	}
}
