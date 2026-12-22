/**
 * Settings. Controls are drawn from the schema PHP sends (Module::settings()),
 * so a new setting never needs a change here. A new field type does: add it to
 * CONTROLS. A new tab: add it to TABS.
 */
( function ( wp ) {
	const { createElement: h, useState, useEffect, Fragment } = wp.element;
	const { __ } = wp.i18n;
	const { api, fill, useApi, Notice, Text, Select, Toggle, Template, ImageInput, Section } = window.RustSEO.ui;
	const cfg = window.rustseoAdmin;

	const TABS = {
		search: __( 'Search results', 'rustseo' ),
		site: __( 'Site', 'rustseo' ),
		social: __( 'Sharing', 'rustseo' ),
		sitemaps: __( 'Sitemap', 'rustseo' ),
		crawlers: __( 'Crawlers', 'rustseo' ),
	};

	function Checks( { field, value, onChange } ) {
		const picked = value || [];
		return h( 'fieldset', { className: 'rseo-field' }, h( 'legend', null, field.label ),
			Object.entries( field.options ).map( ( [ id, label ] ) => h( 'label', { key: id, className: 'rseo-check' },
				h( 'input', { type: 'checkbox', checked: picked.includes( id ), onChange: ( e ) => onChange( e.target.checked ? [ ...picked, id ] : picked.filter( ( p ) => p !== id ) ) } ), ' ', label ) ) );
	}

	const sampleTitle = __( 'Sample page', 'rustseo' );
	const sample = ( sep ) => ( {
		...cfg.sample, sep, title: sampleTitle, term: __( 'Sample category', 'rustseo' ), archive: __( 'Archive', 'rustseo' ), author: __( 'Author name', 'rustseo' ), search: __( 'words', 'rustseo' ),
		excerpt: __( 'The opening lines of the page.', 'rustseo' ), term_description: __( 'The category’s description.', 'rustseo' ), category: __( 'Category', 'rustseo' ), year: new Date().getFullYear(),
	} );

	const CONTROLS = {
		text: ( p ) => h( Text, p ),
		number: ( p ) => h( Text, { ...p, type: 'number', min: 0 } ),
		textarea: ( { field, ...p } ) => h( Text, { ...p, rows: 5, mono: field.mono } ),
		template: ( { field, values, ...p } ) => {
			const shown = fill( p.value, sample( values.separator ) );
			return h( Template, { ...p, long: field.long, tags: cfg.variables, help: shown && shown !== p.value ? __( 'Example:', 'rustseo' ) + ' ' + shown : p.help } );
		},
		toggle: ( p ) => h( Toggle, { ...p, checked: p.value } ),
		select: ( { field, ...p } ) => h( Select, { ...p, options: field.options } ),
		checks: ( p ) => h( Checks, p ),
		image: ( p ) => h( ImageInput, p ),
	};

	function Settings( { path } ) {
		const [ data, error ] = useApi( '/settings' );
		const [ values, setValues ] = useState( null );
		const [ saved, setSaved ] = useState( null );
		const [ note, setNote ] = useState( null );
		const [ busy, setBusy ] = useState( false );
		useEffect( () => { if ( data ) { setValues( data.values ); setSaved( data.values ); } }, [ data ] );

		const changed = values && saved ? Object.fromEntries( Object.entries( values ).filter( ( [ k, v ] ) => JSON.stringify( v ) !== JSON.stringify( saved[ k ] ) ) ) : {};
		const dirty = Object.keys( changed ).length > 0;
		useEffect( () => {
			const warn = ( e ) => { if ( dirty ) { e.preventDefault(); } };
			window.addEventListener( 'beforeunload', warn );
			return () => window.removeEventListener( 'beforeunload', warn );
		}, [ dirty ] );

		if ( error ) { return h( Notice, { kind: 'poor' }, error ); }
		if ( ! values ) { return h( 'p', { className: 'rseo-loading' }, __( 'Loading…', 'rustseo' ) ); }

		const tab = TABS[ path ] ? path : 'search';
		const save = () => {
			setBusy( true );
			api( '/settings', changed ).then( ( r ) => { setValues( r.values ); setSaved( r.values ); setNote( { kind: 'good', text: __( 'Settings saved.', 'rustseo' ) } ); }, ( e ) => setNote( { kind: 'poor', text: e.message } ) ).finally( () => setBusy( false ) );
		};
		const control = ( field ) => {
			const draw = CONTROLS[ field.type ];
			return draw ? h( 'div', { key: field.id, className: field.half ? 'is-half' : undefined }, draw( { field, values, label: field.label, help: field.help, value: values[ field.id ], onChange: ( v ) => { setNote( null ); setValues( ( now ) => ( { ...now, [ field.id ]: v } ) ); } } ) ) : null;
		};
		return h( Fragment, null,
			h( 'nav', { className: 'rseo-subnav', 'aria-label': __( 'Settings', 'rustseo' ) }, Object.entries( TABS ).map( ( [ id, label ] ) => h( 'a', { key: id, href: '#/settings/' + id, 'aria-current': id === tab ? 'page' : undefined }, label ) ) ),
			data.sections.filter( ( s ) => s.tab === tab ).map( ( s ) => s.collapsed
				? h( 'div', { className: 'rseo-box is-fold', key: s.title }, h( Section, { title: s.title }, h( 'div', { className: 'rseo-grid' }, s.fields.map( control ) ) ) )
				: h( 'section', { className: 'rseo-box', key: s.title }, h( 'h3', null, s.title ), s.desc && h( 'p', { className: 'rseo-help' }, s.desc ), h( 'div', { className: 'rseo-grid' }, s.fields.map( control ) ) ) ),
			h( 'div', { className: 'rseo-save' + ( dirty || note ? ' is-up' : '' ) },
				h( 'button', { className: 'rseo-btn is-main', disabled: ! dirty || busy, onClick: save }, __( 'Save settings', 'rustseo' ) ),
				dirty && h( 'button', { className: 'rseo-btn', onClick: () => setValues( saved ) }, __( 'Undo changes', 'rustseo' ) ),
				note && ! dirty && h( Notice, { kind: note.kind }, note.text ),
				note && dirty && note.kind === 'poor' && h( Notice, { kind: 'poor' }, note.text ) ) );
	}

	window.RustSEO.registerView( { id: 'settings', label: __( 'Settings', 'rustseo' ), order: 80, render: Settings } );
} )( window.wp );
