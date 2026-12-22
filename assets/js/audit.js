/**
 * Checks every published page: fetches text in batches, scores it here with
 * analysis.js, and sends the scores back. Also refreshes link and keyphrase
 * records on the server as it goes.
 */
( function ( wp ) {
	'use strict';
	const { createElement: h, useState } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { api, pixels, Notice } = window.RustSEO.ui;

	async function audit( onProgress ) {
		let offset = 0;
		let total = 1;
		while ( offset < total ) {
			const batch = await api( '/audit?offset=' + offset );
			if ( ! batch.rows.length ) { break; }
			await api( '/audit', { scores: batch.rows.map( ( paper ) => {
				const r = window.RustSEO.analysis.analyze( { ...paper, titleWidth: pixels( paper.title ) } );
				return { id: paper.id, score: r.seo.score, readability: r.readability.score ?? '' };
			} ) } );
			offset += batch.rows.length;
			total = batch.total;
			onProgress( Math.min( offset, total ), total );
		}
	}

	function AuditButton( { onDone, main } ) {
		const [ state, set ] = useState( {} );
		const run = () => {
			set( { busy: true, text: __( 'Starting…', 'rustseo' ) } );
			audit( ( n, total ) => set( { busy: true, text: sprintf( __( 'Checked %1$d of %2$d pages…', 'rustseo' ), n, total ) } ) )
				.then( () => { set( { kind: 'good', text: __( 'Every page is checked.', 'rustseo' ) } ); onDone && onDone(); }, ( e ) => set( { kind: 'poor', text: e.message } ) );
		};
		return h( 'div', null,
			h( 'button', { type: 'button', className: 'rseo-btn' + ( main ? ' is-main' : '' ), disabled: state.busy, onClick: run }, __( 'Check all pages', 'rustseo' ) ),
			state.text && h( Notice, { kind: state.kind }, state.text ) );
	}

	window.RustSEO.AuditButton = AuditButton;
} )( window.wp );
