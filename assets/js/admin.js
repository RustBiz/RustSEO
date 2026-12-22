/**
 * RustSEO admin app: header, navigation and the view registry.
 *
 * A view file calls RustSEO.registerView( { id, label, order, render } ).
 * hidden: true keeps it out of the navigation.
 * render is a component; it receives { path }, the part of the address after
 * the view's id: "#/settings/social" gives path "social".
 */
( function ( wp ) {
	'use strict';
	const { createElement: h, useState, useEffect, createRoot } = wp.element;
	const { __ } = wp.i18n;
	const RustSEO = window.RustSEO;
	const views = [];

	RustSEO.registerView = ( view ) => views.push( view );
	RustSEO.go = ( path ) => { window.location.hash = '/' + path; };

	/* Views are listed by `order`; leave gaps so others can slot in. */
	const parse = () => {
		const [ id, ...rest ] = window.location.hash.replace( /^#\/?/, '' ).split( '/' );
		return { id: id || 'overview', path: rest.join( '/' ) };
	};

	function App() {
		const [ route, setRoute ] = useState( parse );
		useEffect( () => {
			const change = () => { setRoute( parse() ); window.scrollTo( 0, 0 ); };
			window.addEventListener( 'hashchange', change );
			return () => window.removeEventListener( 'hashchange', change );
		}, [] );
		const view = views.find( ( v ) => v.id === route.id ) || views[ 0 ];
		return h( 'div', { className: 'rseo-app' },
			h( 'header', { className: 'rseo-top' },
				h( 'h1', null, 'Rust', h( 'span', null, 'SEO' ) ),
				h( 'nav', { 'aria-label': 'RustSEO' }, views.filter( ( v ) => ! v.hidden ).map( ( v ) => h( 'a', { key: v.id, href: '#/' + v.id, 'aria-current': v === view ? 'page' : undefined }, v.label ) ) ) ),
			h( 'main', null, view ? h( view.render, { path: route.path, key: view.id } ) : __( 'Nothing to show.', 'rustseo' ) ) );
	}

	document.addEventListener( 'DOMContentLoaded', () => {
		views.sort( ( a, b ) => a.order - b.order );
		createRoot( document.getElementById( 'rustseo-app' ) ).render( h( App ) );
	} );
} )( window.wp );
