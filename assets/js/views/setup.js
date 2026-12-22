/** First-run setup. Each step saves as you go, so leaving early loses nothing. */
( function ( wp ) {
	const { createElement: h, useState, useEffect, Fragment } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { api, useApi, Notice, Text, Select, Toggle, ImageInput } = window.RustSEO.ui;
	const cfg = window.rustseoAdmin;

	const STEPS = [
		[ __( 'Your site', 'rustseo' ), ( { v, set } ) => h( Fragment, null,
			h( Select, { label: __( 'This site belongs to', 'rustseo' ), value: v.org_type, onChange: set( 'org_type' ), options: { org: __( 'An organization or business', 'rustseo' ), person: __( 'A person', 'rustseo' ) } } ),
			h( Text, { label: __( 'Name', 'rustseo' ), placeholder: cfg.siteName, value: v.org_name, onChange: set( 'org_name' ) } ),
			h( ImageInput, { label: v.org_type === 'person' ? __( 'Photo', 'rustseo' ) : __( 'Logo', 'rustseo' ), help: __( 'Square works best. Search engines may show it beside your results.', 'rustseo' ), value: v.org_logo, onChange: set( 'org_logo' ) } ) ) ],
		[ __( 'Your old SEO data', 'rustseo' ), ( { refresh } ) => h( window.RustSEO.Importer, { onDone: refresh } ) ],
		[ __( 'Sharing', 'rustseo' ), ( { v, set } ) => h( Fragment, null,
			h( ImageInput, { label: __( 'Picture for pages that have none', 'rustseo' ), help: __( 'Used when someone shares a link. 1200 by 630 pixels works everywhere.', 'rustseo' ), value: v.og_image, onChange: set( 'og_image' ) } ),
			[ [ 'social_facebook', 'Facebook' ], [ 'social_x', 'X' ], [ 'social_instagram', 'Instagram' ], [ 'social_linkedin', 'LinkedIn' ], [ 'social_youtube', 'YouTube' ] ].map( ( [ id, label ] ) => h( Text, { key: id, label, value: v[ id ], placeholder: __( 'Profile address', 'rustseo' ), onChange: set( id ) } ) ) ) ],
		[ __( 'Add-ons', 'rustseo' ), ( { v, set, fields } ) => h( Fragment, null, h( 'p', { className: 'rseo-help' }, __( 'Turn on only what fits. You can change this later in Settings.', 'rustseo' ) ),
			fields.filter( ( f ) => f.id !== 'addon_woo' || cfg.woo ).map( ( f ) => h( Toggle, { key: f.id, label: f.label, help: f.help, checked: v[ f.id ], onChange: set( f.id ) } ) ) ) ],
	];

	function Setup() {
		const [ data, error, reload ] = useApi( '/settings' );
		const [ step, setStep ] = useState( 0 );
		const [ v, setV ] = useState( null );
		const [ fail, setFail ] = useState( '' );
		useEffect( () => { data && setV( data.values ); }, [ data ] );
		if ( error ) { return h( Notice, { kind: 'poor' }, error ); }
		if ( ! v ) { return h( 'p', { className: 'rseo-loading' }, __( 'Loading…', 'rustseo' ) ); }

		const last = step === STEPS.length - 1;
		const next = () => {
			const changed = Object.fromEntries( Object.entries( v ).filter( ( [ k, x ] ) => JSON.stringify( x ) !== JSON.stringify( data.values[ k ] ) ) );
			const save = Object.keys( changed ).length ? api( '/settings', changed ) : Promise.resolve();
			save.then( () => ( last ? api( '/setup', {} ) : null ) ).then( () => {
				setFail( '' );
				if ( last ) { cfg.setupDone = true; window.RustSEO.go( 'overview' ); } else { setStep( step + 1 ); reload(); }
			} ).catch( ( e ) => setFail( e.message ) );
		};
		const fields = ( data.sections.find( ( s ) => s.tab === 'addons' ) || { fields: [] } ).fields;
		return h( 'div', { className: 'rseo-setup' },
			h( 'p', { className: 'rseo-help' }, sprintf( __( 'Step %1$d of %2$d', 'rustseo' ), step + 1, STEPS.length ) ),
			h( 'h2', { className: 'rseo-lead' }, STEPS[ step ][ 0 ] ),
			h( 'div', { className: 'rseo-box', key: step }, h( STEPS[ step ][ 1 ], { v, fields, refresh: reload, set: ( k ) => ( x ) => setV( ( now ) => ( { ...now, [ k ]: x } ) ) } ) ),
			fail && h( Notice, { kind: 'poor' }, fail ),
			h( 'p', { className: 'rseo-actions' },
				h( 'button', { type: 'button', className: 'rseo-btn is-main', onClick: next }, last ? __( 'Finish', 'rustseo' ) : __( 'Continue', 'rustseo' ) ),
				step > 0 && h( 'button', { type: 'button', className: 'rseo-btn', onClick: () => setStep( step - 1 ) }, __( 'Back', 'rustseo' ) ) ) );
	}

	window.RustSEO.registerView( { id: 'setup', label: __( 'Setup', 'rustseo' ), order: 99, hidden: true, render: Setup } );
} )( window.wp );
