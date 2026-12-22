/** Tools: import, rebuild the index, move settings between sites, edit .htaccess. */
( function ( wp ) {
	const { createElement: h, useState, useEffect, useRef, Fragment } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { api, useApi, Notice, Text, download } = window.RustSEO.ui;

	function Index() {
		const [ state, set ] = useState( null );
		const run = async () => {
			try {
				let step = { next: 0, done: false };
				while ( ! step.done ) {
					set( { text: step.total ? sprintf( __( '%1$d of %2$d…', 'rustseo' ), Math.min( step.next, step.total ), step.total ) : __( 'Starting…', 'rustseo' ), busy: true } );
					step = await api( '/indexables', { offset: step.next } );
				}
				set( { text: __( 'Every page is ready.', 'rustseo' ), kind: 'good' } );
			} catch ( e ) {
				set( { text: e.message, kind: 'poor' } );
			}
		};
		return h( 'section', { className: 'rseo-box' },
			h( 'h3', null, __( 'Prepare all pages', 'rustseo' ) ),
			h( 'p', { className: 'rseo-help' }, __( 'SEO data is worked out once and stored, the first time each page is visited. Run this to do them all now, for example after changing title templates on a large site.', 'rustseo' ) ),
			h( 'p', { className: 'rseo-actions' }, h( 'button', { className: 'rseo-btn', disabled: state && state.busy, onClick: run }, __( 'Prepare pages', 'rustseo' ) ) ),
			state && h( Notice, { kind: state.kind }, state.text ) );
	}

	function Transfer() {
		const file = useRef();
		const [ note, setNote ] = useState( null );
		const save = () => api( '/settings' ).then( ( r ) => download( 'rustseo-settings.json', JSON.stringify( { plugin: 'rustseo', settings: r.values }, null, 2 ), 'application/json' ) );
		const load = ( e ) => {
			const f = e.target.files[ 0 ];
			e.target.value = '';
			f && f.text().then( ( text ) => {
				const data = JSON.parse( text );
				if ( data.plugin !== 'rustseo' ) { throw new Error(); }
				return data.settings;
			} ).then( ( settings ) => api( '/settings', settings ).then( () => setNote( { kind: 'good', text: __( 'Settings imported.', 'rustseo' ) } ), ( err ) => setNote( { kind: 'poor', text: err.message } ) ),
				() => setNote( { kind: 'poor', text: __( 'That is not a RustSEO settings file.', 'rustseo' ) } ) );
		};
		return h( 'section', { className: 'rseo-box' },
			h( 'h3', null, __( 'Copy settings to another site', 'rustseo' ) ),
			h( 'p', { className: 'rseo-help' }, __( 'Importing replaces the settings on this site.', 'rustseo' ) ),
			h( 'p', { className: 'rseo-actions' }, h( 'button', { className: 'rseo-btn', onClick: save }, __( 'Export settings', 'rustseo' ) ), h( 'button', { className: 'rseo-btn', onClick: () => file.current.click() }, __( 'Import settings', 'rustseo' ) ) ),
			h( 'input', { type: 'file', accept: '.json,application/json', ref: file, hidden: true, onChange: load } ),
			note && h( Notice, { kind: note.kind }, note.text ) );
	}

	function Htaccess() {
		const [ data, error ] = useApi( '/htaccess' );
		const [ text, setText ] = useState( '' );
		const [ note, setNote ] = useState( null );
		const [ busy, setBusy ] = useState( false );
		useEffect( () => { data && setText( data.content ); }, [ data ] );
		if ( error || ! data ) { return error ? h( Notice, { kind: 'poor' }, error ) : null; }
		const send = ( body ) => {
			setBusy( true );
			setNote( null );
			api( '/htaccess', body ).then( ( r ) => { setText( r.content ); setNote( { kind: 'good', text: __( 'Saved, and the site still loads.', 'rustseo' ) } ); }, ( e ) => setNote( { kind: 'poor', text: e.message } ) ).finally( () => setBusy( false ) );
		};
		return h( 'section', { className: 'rseo-box' },
			h( 'h3', null, '.htaccess' ),
			h( 'p', { className: 'rseo-help' }, __( 'After saving, RustSEO loads your homepage. If it fails, the old version is put back right away.', 'rustseo' ) ),
			! data.used && h( Notice, { kind: 'ok' }, __( 'Your server does not look like Apache or LiteSpeed, so it probably ignores this file.', 'rustseo' ) ),
			! data.writable && h( Notice, { kind: 'ok' }, __( 'WordPress is not allowed to write to this file on your server.', 'rustseo' ) ),
			h( Text, { label: __( 'File contents', 'rustseo' ), rows: 12, mono: true, spellCheck: false, value: text, onChange: setText } ),
			h( 'p', { className: 'rseo-actions' },
				h( 'button', { className: 'rseo-btn is-main', disabled: busy || ! data.writable, onClick: () => send( { content: text } ) }, busy ? __( 'Checking…', 'rustseo' ) : __( 'Save and test', 'rustseo' ) ),
				data.backup && h( 'button', { className: 'rseo-btn', disabled: busy, onClick: () => window.confirm( __( 'Go back to the version before the last save?', 'rustseo' ) ) && send( { restore: true } ) }, __( 'Restore previous version', 'rustseo' ) ) ),
			note && h( Notice, { kind: note.kind }, note.text ) );
	}

	const Tools = () => h( Fragment, null, h( window.RustSEO.Importer, { boxed: true } ), h( Index ), h( Transfer ), window.rustseoAdmin.canEditFiles && h( Htaccess ) );
	window.RustSEO.registerView( { id: 'tools', label: __( 'Tools', 'rustseo' ), order: 90, render: Tools } );
} )( window.wp );
