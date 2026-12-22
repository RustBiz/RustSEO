/** Content: edit titles, descriptions and keyphrases for many pages at once. */
( function ( wp ) {
	const { createElement: h, useState, useEffect, Fragment } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const { api, useApi, pixels, Notice, Text, Toggle, Pager, Score, TITLE_MAX, DESC_MAX } = window.RustSEO.ui;
	const cfg = window.rustseoAdmin;

	const FILTERS = {
		'': __( 'Everything', 'rustseo' ), nofocus: __( 'No keyphrase', 'rustseo' ), nodesc: __( 'No written description', 'rustseo' ),
		good: __( 'Good score', 'rustseo' ), ok: __( 'Needs work', 'rustseo' ), poor: __( 'Poor score', 'rustseo' ), unscored: __( 'Not checked', 'rustseo' ),
		star: __( 'Cornerstone', 'rustseo' ), noindex: __( 'Hidden from search', 'rustseo' ),
	};
	const EDITABLE = [ 'title', 'description', 'focus', 'cornerstone', 'noindex' ];

	function Row( { row, draft } ) {
		const [ open, setOpen ] = useState( false );
		const [ saved, setSaved ] = useState( row.fields );
		const [ fields, setFields ] = useState( row.fields );
		const [ auto, setAuto ] = useState( row.auto );
		const [ note, setNote ] = useState( null );
		const set = ( k ) => ( v ) => { setNote( null ); setFields( { ...fields, [ k ]: v } ); };
		const suggest = () => {
			setOpen( true );
			setNote( { kind: 'ok', text: __( 'Reading the page…', 'rustseo' ) } );
			return api( '/ai/draft', { id: row.id, kind: 'description' } ).then( ( r ) => { setFields( ( f ) => ( { ...f, description: r.ideas[ 0 ] } ) ); setNote( { kind: 'ok', text: __( 'A draft. Check it, then save.', 'rustseo' ) } ); }, ( err ) => setNote( { kind: 'poor', text: err.message } ) );
		};
		useEffect( () => { draft && row.can_edit && ! fields.description && draft( suggest ); }, [ draft ] );
		const changed = Object.fromEntries( EDITABLE.filter( ( k ) => fields[ k ] !== saved[ k ] ).map( ( k ) => [ k, fields[ k ] ] ) );
		const dirty = Object.keys( changed ).length > 0;
		const save = ( e ) => {
			e.preventDefault();
			api( '/content', { id: row.id, fields: changed } ).then( ( r ) => { setFields( r.fields ); setSaved( r.fields ); setAuto( r.auto ); setNote( { kind: 'good', text: __( 'Saved.', 'rustseo' ) } ); }, ( err ) => setNote( { kind: 'poor', text: err.message } ) );
		};
		return h( 'li', { className: 'rseo-row' },
			h( 'div', { className: 'rseo-row-top' },
				h( 'div', null,
					h( 'strong', null, row.name ),
					h( 'p', null, auto.title ),
					h( 'p', { className: 'rseo-help' }, row.type, ' · ', saved.focus ? saved.focus.split( ',' )[ 0 ] : __( 'no keyphrase', 'rustseo' ), ' · ', sprintf( _n( '%d link to it', '%d links to it', row.inbound, 'rustseo' ), row.inbound ) ) ),
				h( Score, { value: saved.score } ),
				h( 'div', { className: 'rseo-row-actions' },
					row.can_edit && h( 'button', { type: 'button', className: 'rseo-link', 'aria-expanded': open, onClick: () => setOpen( ! open ) }, open ? __( 'Close', 'rustseo' ) : __( 'Quick edit', 'rustseo' ) ),
					row.edit && h( 'a', { className: 'rseo-link', href: row.edit }, __( 'Open editor', 'rustseo' ) ) ) ),
			open && h( 'form', { className: 'rseo-row-form', onSubmit: save },
				h( Text, { label: __( 'Focus keyphrase', 'rustseo' ), value: fields.focus, onChange: set( 'focus' ) } ),
				h( Text, { label: __( 'Title in search results', 'rustseo' ), value: fields.title, placeholder: auto.title, onChange: set( 'title' ), help: pixels( fields.title ) > TITLE_MAX ? __( 'Too long: the end will be cut off.', 'rustseo' ) : undefined } ),
				h( Text, { label: __( 'Description', 'rustseo' ), rows: 2, value: fields.description, placeholder: auto.description, onChange: set( 'description' ), help: sprintf( __( '%1$d of about %2$d characters', 'rustseo' ), fields.description.length, DESC_MAX ) } ),
				cfg.ai && h( 'button', { type: 'button', className: 'rseo-link', onClick: suggest }, __( 'Suggest a description with AI', 'rustseo' ) ),
				h( Toggle, { label: __( 'Cornerstone page', 'rustseo' ), checked: fields.cornerstone === '1', onChange: ( v ) => set( 'cornerstone' )( v ? '1' : '' ) } ),
				h( Toggle, { label: __( 'Hide from search engines', 'rustseo' ), checked: fields.noindex === '1', onChange: ( v ) => set( 'noindex' )( v ? '1' : '' ) } ),
				h( 'p', { className: 'rseo-actions' }, h( 'button', { className: 'rseo-btn is-main', disabled: ! dirty }, __( 'Save', 'rustseo' ) ) ),
				note && h( Notice, { kind: note.kind }, note.text, note.kind === 'good' && ' ' + __( 'The score updates the next time the page is checked.', 'rustseo' ) ) ) );
	}

	function Content( { path } ) {
		const [ type, setType ] = useState( '' );
		const [ search, setSearch ] = useState( '' );
		const [ page, setPage ] = useState( 1 );
		const [ draft, setDraft ] = useState( null );
		// One at a time, so a full page doesn't trip the provider's limits.
		const draftAll = () => { let line = Promise.resolve(); setDraft( () => ( job ) => { line = line.then( job ); } ); };
		const filter = FILTERS[ path ] ? path : '';
		useEffect( () => setPage( 1 ), [ filter ] );
		useEffect( () => setDraft( null ), [ filter, page, type, search ] );
		const [ data, error ] = useApi( `/content?page=${ page }&type=${ type }&filter=${ filter }&search=${ encodeURIComponent( search ) }` );
		return h( Fragment, null,
			h( 'div', { className: 'rseo-bar' },
				h( 'input', { type: 'search', placeholder: __( 'Search pages', 'rustseo' ), 'aria-label': __( 'Search pages', 'rustseo' ), value: search, onChange: ( e ) => { setSearch( e.target.value ); setPage( 1 ); } } ),
				h( 'select', { 'aria-label': __( 'Type', 'rustseo' ), value: type, onChange: ( e ) => { setType( e.target.value ); setPage( 1 ); } }, h( 'option', { value: '' }, __( 'All types', 'rustseo' ) ), Object.entries( cfg.types ).map( ( [ id, label ] ) => h( 'option', { key: id, value: id }, label ) ) ),
				h( 'select', { 'aria-label': __( 'Show', 'rustseo' ), value: filter, onChange: ( e ) => window.RustSEO.go( 'content/' + e.target.value ) }, Object.entries( FILTERS ).map( ( [ id, label ] ) => h( 'option', { key: id, value: id }, label ) ) ) ),
			cfg.ai && filter === 'nodesc' && data && data.rows.length > 0 && h( 'p', { className: 'rseo-actions' }, h( 'button', { type: 'button', className: 'rseo-btn', onClick: draftAll }, __( 'Draft descriptions for these pages', 'rustseo' ) ), h( 'span', { className: 'rseo-help' }, __( 'Sends their text to the AI provider connected in WordPress. Nothing is saved until you press Save.', 'rustseo' ) ) ),
			error && h( Notice, { kind: 'poor' }, error ),
			! data && ! error && h( 'p', { className: 'rseo-loading' }, __( 'Loading…', 'rustseo' ) ),
			data && ( data.rows.length
				? h( 'ul', { className: 'rseo-rows' }, data.rows.map( ( row ) => h( Row, { key: row.id, row, draft } ) ) )
				: h( 'p', { className: 'rseo-empty' }, __( 'No pages match that.', 'rustseo' ) ) ),
			data && h( Pager, { page, pages: data.pages, onChange: setPage } ) );
	}

	window.RustSEO.registerView( { id: 'content', label: __( 'Content', 'rustseo' ), order: 12, render: Content } );
} )( window.wp );
