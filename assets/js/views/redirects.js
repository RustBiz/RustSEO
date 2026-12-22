/** Redirects and the 404 log. */
( function ( wp ) {
	const { createElement: h, useState, useRef, Fragment } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { api, useApi, Notice, Text, Select, Toggle, Pager, download } = window.RustSEO.ui;

	const CODES = {
		301: __( 'Moved for good (301)', 'rustseo' ), 302: __( 'Moved for now (302)', 'rustseo' ), 307: __( 'Moved for now, strict (307)', 'rustseo' ),
		308: __( 'Moved for good, strict (308)', 'rustseo' ), 410: __( 'Gone, no replacement (410)', 'rustseo' ), 451: __( 'Removed for legal reasons (451)', 'rustseo' ),
	};
	const BLANK = { source: '', target: '', code: 301, is_regex: false, enabled: true };

	function Form( { start, onDone, onCancel } ) {
		const [ row, setRow ] = useState( { ...BLANK, ...start } );
		const [ error, setError ] = useState( '' );
		const set = ( k ) => ( v ) => setRow( { ...row, [ k ]: v } );
		const gone = +row.code >= 400;
		const submit = ( e ) => {
			e.preventDefault();
			api( '/redirects', row ).then( () => { setError( '' ); onDone(); }, ( err ) => setError( err.message ) );
		};
		return h( 'form', { className: 'rseo-box', onSubmit: submit },
			h( 'h2', null, row.id ? __( 'Edit redirect', 'rustseo' ) : __( 'Add a redirect', 'rustseo' ) ),
			error && h( Notice, { kind: 'poor' }, error ),
			h( 'div', { className: 'rseo-cols' },
				h( Text, { label: row.is_regex ? __( 'Pattern', 'rustseo' ) : __( 'Old address', 'rustseo' ), placeholder: row.is_regex ? '^/shop/(.*)$' : '/old-page', value: row.source, onChange: set( 'source' ) } ),
				! gone && h( Text, { label: __( 'Send visitors to', 'rustseo' ), placeholder: row.is_regex ? '/store/$1' : '/new-page', value: row.target, onChange: set( 'target' ) } ),
				h( Select, { label: __( 'Type', 'rustseo' ), value: row.code, options: CODES, onChange: set( 'code' ) } ) ),
			h( Toggle, { label: __( 'The old address is a pattern (regular expression)', 'rustseo' ), checked: row.is_regex, onChange: set( 'is_regex' ) } ),
			h( 'p', { className: 'rseo-actions' },
				h( 'button', { className: 'rseo-btn is-main' }, row.id ? __( 'Save redirect', 'rustseo' ) : __( 'Add redirect', 'rustseo' ) ),
				onCancel && h( 'button', { type: 'button', className: 'rseo-btn', onClick: onCancel }, __( 'Cancel', 'rustseo' ) ) ) );
	}

	const csvCell = ( v ) => {
		v = String( v ?? '' );
		return /[",\n]/.test( v ) ? '"' + v.replace( /"/g, '""' ) + '"' : v;
	};

	function List( { start } ) {
		const [ page, setPage ] = useState( 1 );
		const [ search, setSearch ] = useState( '' );
		const [ editing, setEditing ] = useState( start || null );
		const [ note, setNote ] = useState( null );
		const [ formKey, setFormKey ] = useState( 0 );
		const file = useRef();
		const [ data, error, reload ] = useApi( `/redirects?page=${ page }&search=${ encodeURIComponent( search ) }` );
		const done = () => { setEditing( null ); setFormKey( ( k ) => k + 1 ); reload(); };
		const fail = ( e ) => setNote( { kind: 'poor', text: e.message } );

		const exportCsv = () => api( '/redirects?per_page=5000' ).then( ( all ) => download( 'redirects.csv',
			[ 'source,target,code,type', ...all.rows.map( ( r ) => [ r.source, r.target, r.code, +r.is_regex ? 'regex' : '' ].map( csvCell ).join( ',' ) ) ].join( '\n' ), 'text/csv' ), fail );
		const importCsv = ( e ) => {
			const f = e.target.files[ 0 ];
			e.target.value = '';
			f && f.text().then( ( csv ) => api( '/redirects/import', { csv } ) ).then( ( r ) => {
				setNote( { kind: r.failed.length ? 'ok' : 'good', text: sprintf( __( '%d redirects imported.', 'rustseo' ), r.added ) + ( r.failed.length ? ' ' + sprintf( __( 'Lines that could not be read: %s.', 'rustseo' ), r.failed.join( ', ' ) ) : '' ) } );
				reload();
			}, fail );
		};
		const remove = ( r ) => window.confirm( sprintf( __( 'Delete the redirect from %s?', 'rustseo' ), r.source ) ) && api( '/redirects/delete', { ids: [ r.id ] } ).then( reload, fail );
		const flip = ( r ) => api( '/redirects', { ...r, is_regex: !! +r.is_regex, enabled: ! +r.enabled } ).then( reload, fail );

		return h( Fragment, null,
			data && data.removed.length > 0 && h( 'div', { className: 'rseo-box' },
				h( 'h2', null, __( 'Recently removed pages', 'rustseo' ) ),
				h( 'ul', { className: 'rseo-checks' }, data.removed.map( ( r ) => h( 'li', { key: r.id, className: 'ok' }, h( 'span', null, r.title, ' ', h( 'code', null, r.path ) ),
					h( 'button', { className: 'rseo-btn', onClick: () => { setEditing( { source: r.path } ); setFormKey( formKey + 1 ); } }, __( 'Redirect', 'rustseo' ) ),
					h( 'button', { className: 'rseo-btn', onClick: () => api( '/redirects/dismiss', { id: r.id } ).then( reload, fail ) }, __( 'Ignore', 'rustseo' ) ) ) ) ) ),
			h( Form, { key: ( editing ? editing.id || editing.source : 'new' ) + formKey, start: editing, onDone: done, onCancel: editing ? () => setEditing( null ) : null } ),
			note && h( Notice, { kind: note.kind }, note.text ),
			h( 'div', { className: 'rseo-bar' },
				h( 'input', { type: 'search', 'aria-label': __( 'Search redirects', 'rustseo' ), placeholder: __( 'Search redirects', 'rustseo' ), value: search, onChange: ( e ) => { setSearch( e.target.value ); setPage( 1 ); } } ),
				h( 'button', { className: 'rseo-btn', onClick: () => file.current.click() }, __( 'Import CSV', 'rustseo' ) ),
				h( 'button', { className: 'rseo-btn', onClick: exportCsv }, __( 'Export CSV', 'rustseo' ) ),
				h( 'input', { type: 'file', accept: '.csv,text/csv', ref: file, hidden: true, onChange: importCsv } ) ),
			error && h( Notice, { kind: 'poor' }, error ),
			data && ( data.rows.length ? h( 'div', { className: 'rseo-scroll' }, h( 'table', { className: 'rseo-table' },
				h( 'thead', null, h( 'tr', null, [ __( 'From', 'rustseo' ), __( 'To', 'rustseo' ), __( 'Type', 'rustseo' ), __( 'Used', 'rustseo' ), '' ].map( ( t, i ) => h( 'th', { key: i, scope: 'col' }, t ) ) ) ),
				h( 'tbody', null, data.rows.map( ( r ) => h( 'tr', { key: r.id, className: +r.enabled ? '' : 'is-off' },
					h( 'td', null, h( 'code', null, r.source ), +r.is_regex ? ' ' + __( '(pattern)', 'rustseo' ) : '' ),
					h( 'td', null, r.target ? h( 'code', null, r.target ) : '–' ),
					h( 'td', null, r.code ),
					h( 'td', null, r.hits ),
					h( 'td', { className: 'rseo-row-actions' },
						h( 'button', { className: 'rseo-link', onClick: () => { setEditing( { ...r, is_regex: !! +r.is_regex, enabled: !! +r.enabled } ); window.scrollTo( 0, 0 ); } }, __( 'Edit', 'rustseo' ) ),
						h( 'button', { className: 'rseo-link', onClick: () => flip( r ) }, +r.enabled ? __( 'Turn off', 'rustseo' ) : __( 'Turn on', 'rustseo' ) ),
						h( 'button', { className: 'rseo-link is-danger', onClick: () => remove( r ) }, __( 'Delete', 'rustseo' ) ) ) ) ) ) ) )
				: h( 'p', { className: 'rseo-empty' }, search ? __( 'No redirects match that.', 'rustseo' ) : __( 'No redirects yet. When you change a page’s address, one is added here for you.', 'rustseo' ) ) ),
			data && h( Pager, { page, pages: Math.ceil( data.total / 50 ), onChange: setPage } ) );
	}

	function NotFound( { onRedirect } ) {
		const [ page, setPage ] = useState( 1 );
		const [ data, error, reload ] = useApi( `/notfound?page=${ page }` );
		if ( error ) { return h( Notice, { kind: 'poor' }, error ); }
		if ( ! data ) { return h( 'p', { className: 'rseo-loading' }, __( 'Loading…', 'rustseo' ) ); }
		if ( ! data.rows.length ) { return h( 'p', { className: 'rseo-empty' }, __( 'No broken addresses so far. They show up here when a visitor hits one.', 'rustseo' ) ); }
		return h( Fragment, null,
			h( 'div', { className: 'rseo-bar' }, h( 'button', { className: 'rseo-btn', onClick: () => window.confirm( __( 'Clear the whole log?', 'rustseo' ) ) && api( '/notfound/delete', { all: true } ).then( reload ) }, __( 'Clear log', 'rustseo' ) ) ),
			h( 'div', { className: 'rseo-scroll' }, h( 'table', { className: 'rseo-table' },
				h( 'thead', null, h( 'tr', null, [ __( 'Address', 'rustseo' ), __( 'Linked from', 'rustseo' ), __( 'Visits', 'rustseo' ), __( 'Last seen', 'rustseo' ), '' ].map( ( t, i ) => h( 'th', { key: i, scope: 'col' }, t ) ) ) ),
				h( 'tbody', null, data.rows.map( ( r ) => h( 'tr', { key: r.id },
					h( 'td', null, h( 'code', null, r.url ) ), h( 'td', null, r.referrer || '–' ), h( 'td', null, r.hits ), h( 'td', null, new Date( r.last_seen.replace( ' ', 'T' ) + 'Z' ).toLocaleDateString() ),
					h( 'td', { className: 'rseo-row-actions' },
						h( 'button', { className: 'rseo-link', onClick: () => onRedirect( r.url ) }, __( 'Redirect', 'rustseo' ) ),
						h( 'button', { className: 'rseo-link is-danger', onClick: () => api( '/notfound/delete', { ids: [ r.id ] } ).then( reload ) }, __( 'Remove', 'rustseo' ) ) ) ) ) ) ) ),
			h( Pager, { page, pages: Math.ceil( data.total / 50 ), onChange: setPage } ) );
	}

	function Redirects( { path } ) {
		const [ start, setStart ] = useState( null );
		const log = path === '404';
		return h( Fragment, null,
			h( 'nav', { className: 'rseo-subnav', 'aria-label': __( 'Redirects', 'rustseo' ) },
				h( 'a', { href: '#/redirects', 'aria-current': log ? undefined : 'page' }, __( 'Redirects', 'rustseo' ) ),
				h( 'a', { href: '#/redirects/404', 'aria-current': log ? 'page' : undefined }, __( 'Broken addresses', 'rustseo' ) ) ),
			log ? h( NotFound, { onRedirect: ( source ) => { setStart( { source } ); window.RustSEO.go( 'redirects' ); } } ) : h( List, { start } ) );
	}

	window.RustSEO.registerView( { id: 'redirects', label: __( 'Redirects', 'rustseo' ), order: 20, render: Redirects } );
} )( window.wp );
