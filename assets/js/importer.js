/** Import from another SEO plugin. Used in setup and on the Tools screen. */
( function ( wp ) {
	'use strict';
	const { createElement: h, useState } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { api, useApi, Notice } = window.RustSEO.ui;

	function Importer( { boxed, onDone } ) {
		const [ data, error ] = useApi( '/import' );
		const [ state, set ] = useState( {} );
		const run = async ( id, name ) => {
			let after = 0;
			let posts = 0;
			let redirects = 0;
			set( { busy: true, text: __( 'Starting…', 'rustseo' ) } );
			try {
				for ( ;; ) {
					const step = await api( '/import', { source: id, after } );
					posts += step.posts;
					redirects += step.redirects;
					after = step.after;
					if ( step.done ) { break; }
					set( { busy: true, text: sprintf( __( 'Read %d pages…', 'rustseo' ), posts ) } );
				}
				set( { kind: 'good', done: name, text: sprintf( __( 'Finished. Pages read: %1$d. Redirects added: %2$d. Anything you had already filled in here was kept.', 'rustseo' ), posts, redirects ) } );
				onDone && onDone();
			} catch ( e ) {
				set( { kind: 'poor', text: e.message + ' ' + __( 'You can safely run it again.', 'rustseo' ) } );
			}
		};
		if ( error ) { return h( Notice, { kind: 'poor' }, error ); }
		if ( ! data ) { return h( 'p', { className: 'rseo-loading' }, __( 'Looking for data from other plugins…', 'rustseo' ) ); }
		const sources = Object.entries( data.sources );
		return h( 'section', { className: boxed ? 'rseo-box' : undefined },
			boxed && h( 'h3', null, __( 'Import from another SEO plugin', 'rustseo' ) ),
			h( 'p', { className: 'rseo-help' }, sources.length
				? __( 'Brings over titles, descriptions, keyphrases, robots and canonical choices, share cards, main categories, settings and redirects. The other plugin’s data is not changed.', 'rustseo' )
				: __( 'No data from Yoast SEO, Rank Math, All in One SEO, SEOPress or Redirection was found on this site.', 'rustseo' ) ),
			sources.length > 0 && h( 'p', { className: 'rseo-actions' }, sources.map( ( [ id, s ] ) => h( 'button', { key: id, type: 'button', className: 'rseo-btn', disabled: state.busy, onClick: () => run( id, s.name ) }, sprintf( __( 'Import from %s', 'rustseo' ), s.name ) ) ) ),
			state.text && h( Notice, { kind: state.kind }, state.text ),
			state.done && state.done === window.rustseoAdmin.conflict && h( 'p', null, h( 'a', { href: window.rustseoAdmin.plugins }, sprintf( __( 'Next, deactivate %s so your pages switch over to RustSEO.', 'rustseo' ), state.done ) ) ) );
	}

	window.RustSEO.Importer = Importer;
} )( window.wp );
