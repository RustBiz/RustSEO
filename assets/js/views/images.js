/** Images: find weak alt text across the media library and fix it in place. */
( function ( wp ) {
	const { createElement: h, useState, useEffect, useMemo, Fragment } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { api, Notice, Toggle, Pager } = window.RustSEO.ui;
	const { judgeAlts, ALT_CHECKS } = window.RustSEO.analysis;
	const PER_PAGE = 30;
	const hasAi = window.rustseoAdmin.ai;

	function Row( { image, issues, fill, draft, onSaved } ) {
		const [ alt, setAlt ] = useState( image.alt );
		const [ note, setNote ] = useState( null );
		const suggest = () => {
			setNote( { kind: 'ok', text: __( 'Looking at the image…', 'rustseo' ) } );
			return api( '/ai/alt', { id: image.id } ).then( ( r ) => { setAlt( r.ideas[ 0 ] ); setNote( { kind: 'ok', text: __( 'A draft. Check it, then save.', 'rustseo' ) } ); }, ( err ) => setNote( { kind: 'poor', text: err.message } ) );
		};
		useEffect( () => { draft && ! alt && draft( suggest ); }, [ draft ] );
		const save = ( e ) => {
			e.preventDefault();
			api( '/images', { id: image.id, alt, fill } ).then( ( r ) => { setNote( { kind: 'good', text: r.pages ? sprintf( __( 'Saved. Pages filled in: %d.', 'rustseo' ), r.pages ) : __( 'Saved.', 'rustseo' ) } ); onSaved( image.id, r.alt ); }, ( err ) => setNote( { kind: 'poor', text: err.message } ) );
		};
		return h( 'li', { className: 'rseo-row' }, h( 'form', { className: 'rseo-alt', onSubmit: save },
			h( 'img', { src: image.thumb, alt: '', loading: 'lazy' } ),
			h( 'div', { className: 'rseo-field' },
				h( 'label', { htmlFor: 'alt-' + image.id }, image.name ),
				h( 'input', { id: 'alt-' + image.id, type: 'text', value: alt, placeholder: __( 'What does it show?', 'rustseo' ), onChange: ( e ) => { setAlt( e.target.value ); setNote( null ); } } ),
				h( 'p', { className: 'rseo-help' }, issues.map( ( i ) => h( 'span', { key: i, className: 'rseo-tag is-ok' }, ALT_CHECKS[ i ].label ) ) ),
				hasAi && h( 'button', { type: 'button', className: 'rseo-link', onClick: suggest }, __( 'Suggest with AI', 'rustseo' ) ),
				note && h( Notice, { kind: note.kind }, note.text ) ),
			h( 'button', { className: 'rseo-btn', disabled: alt === image.alt }, __( 'Save', 'rustseo' ) ) ) );
	}

	function Images() {
		const [ rows, setRows ] = useState( [] );
		const [ state, setState ] = useState( { busy: true } );
		const [ filter, setFilter ] = useState( 'any' );
		const [ fill, setFill ] = useState( false );
		const [ page, setPage ] = useState( 1 );
		const [ draft, setDraft ] = useState( null );
		// One at a time, so a full page of images doesn't trip the provider's limits.
		const draftAll = () => { let line = Promise.resolve(); setDraft( () => ( job ) => { line = line.then( job ); } ); };
		const [ kept, setKept ] = useState( [] ); // Just-saved rows stay put until the filter changes.

		useEffect( () => {
			let on = true;
			( async () => {
				let list = [];
				let total = 1;
				while ( on && list.length < total ) {
					const batch = await api( '/images?offset=' + list.length );
					if ( ! batch.rows.length ) { break; }
					list = [ ...list, ...batch.rows ];
					total = batch.total;
					on && setRows( list );
					on && setState( { busy: true, text: sprintf( __( 'Read %1$d of %2$d images…', 'rustseo' ), list.length, total ) } );
				}
				on && setState( {} );
			} )().catch( ( e ) => on && setState( { error: e.message } ) );
			return () => { on = false; };
		}, [] );

		const issues = useMemo( () => judgeAlts( rows.map( ( r ) => ( { alt: r.alt, key: r.id } ) ) ), [ rows ] );
		const all = rows.map( ( image, i ) => ( { image, issues: issues[ i ] } ) );
		const count = ( id ) => all.filter( ( r ) => id === 'all' || ( id === 'any' ? r.issues.length : r.issues.includes( id ) ) ).length;
		const shown = all.filter( ( r ) => kept.includes( r.image.id ) || filter === 'all' || ( filter === 'any' ? r.issues.length : r.issues.includes( filter ) ) );
		const pick = ( id ) => { setFilter( id ); setPage( 1 ); setDraft( null ); setKept( [] ); };
		const options = { any: __( 'Any problem', 'rustseo' ), ...Object.fromEntries( Object.entries( ALT_CHECKS ).map( ( [ id, c ] ) => [ id, c.label ] ) ), all: __( 'All images', 'rustseo' ) };

		if ( state.error ) { return h( Notice, { kind: 'poor' }, state.error ); }
		return h( Fragment, null,
			h( 'div', { className: 'rseo-subnav', role: 'group', 'aria-label': __( 'Show', 'rustseo' ) }, Object.entries( options ).map( ( [ id, label ] ) => h( 'button', { key: id, type: 'button', 'aria-pressed': filter === id, onClick: () => pick( id ) }, label, ' ', count( id ) ) ) ),
			h( Toggle, { label: __( 'Also fill in pages that show the image with no alt text', 'rustseo' ), help: __( 'WordPress copies alt text into a page when you insert an image, so changing it here does not reach pages by itself. Text already on a page is never replaced.', 'rustseo' ), checked: fill, onChange: setFill } ),
			hasAi && ! state.busy && [ 'any', 'missing' ].includes( filter ) && shown.length > 0 && h( 'p', { className: 'rseo-actions' }, h( 'button', { type: 'button', className: 'rseo-btn', onClick: draftAll }, __( 'Draft missing text on this page', 'rustseo' ) ), h( 'span', { className: 'rseo-help' }, __( 'Sends each image to the AI provider connected in WordPress. Nothing is saved until you press Save.', 'rustseo' ) ) ),
			state.busy && h( 'p', { className: 'rseo-loading' }, state.text || __( 'Loading…', 'rustseo' ) ),
			! state.busy && ! shown.length && h( 'p', { className: 'rseo-empty' }, rows.length ? __( 'No images with that problem.', 'rustseo' ) : __( 'Your media library has no images yet.', 'rustseo' ) ),
			h( 'ul', { className: 'rseo-rows' }, shown.slice( ( page - 1 ) * PER_PAGE, page * PER_PAGE ).map( ( r ) => h( Row, { key: r.image.id, ...r, fill, draft, onSaved: ( id, alt ) => { setKept( ( k ) => [ ...k, id ] ); setRows( ( list ) => list.map( ( i ) => ( i.id === id ? { ...i, alt } : i ) ) ); } } ) ) ),
			h( Pager, { page, pages: Math.ceil( shown.length / PER_PAGE ), onChange: ( n ) => { setPage( n ); setDraft( null ); } } ) );
	}

	window.RustSEO.registerView( { id: 'images', label: __( 'Images', 'rustseo' ), order: 16, render: Images } );
} )( window.wp );
