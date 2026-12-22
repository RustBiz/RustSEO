/**
 * RustSEO shared interface pieces, used by the editor panel and the admin app.
 *
 * Plain JavaScript on WordPress's bundled React: h( tag, props, ...children )
 * is JSX without the build step. Everything is published on window.RustSEO.ui.
 */
( function ( wp ) {
	'use strict';
	const { createElement: h, useState, useEffect, useRef, useId } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const RustSEO = ( window.RustSEO = window.RustSEO || {} );

	/** REST call under rustseo/v1. */
	const api = ( path, data ) => wp.apiFetch( { path: '/rustseo/v1' + path, ...( data ? { method: 'POST', data } : {} ) } );

	/* ---------- Templates. Mirrors Variables::replace() in PHP. ---------- */

	const escapeRegex = ( s ) => s.replace( /[.*+?^${}()|[\]\\/-]/g, '\\$&' );
	function fill( template, vars ) {
		const sep = escapeRegex( vars.sep || '-' );
		return String( template || '' )
			.replace( /%%([a-z_]+)(?::[\w-]+)?%%/gi, ( m, tag ) => vars[ tag ] ?? '' )
			.replace( /\s+/g, ' ' )
			.replace( new RegExp( `(\\s${ sep })+(?=\\s${ sep }(\\s|$))`, 'g' ), '' )
			.replace( new RegExp( `^\\s*${ sep }\\s+|\\s+${ sep }\\s*$`, 'g' ), '' )
			.trim();
	}

	function clip( text, max = 155 ) {
		if ( text.length <= max ) { return text; }
		return text.slice( 0, max - 1 ).replace( /\s+\S*$/, '' ).replace( /[ ,;:–—-]+$/, '' ) + '…';
	}

	/** Width in Google's title font. Titles are cut by pixels, not characters. */
	let canvas;
	function pixels( text, font = '20px Arial' ) {
		canvas = canvas || document.createElement( 'canvas' ).getContext( '2d' );
		canvas.font = font;
		return Math.round( canvas.measureText( text ).width );
	}
	const TITLE_MAX = 580;
	const DESC_MAX = 160;

	/* ---------- Form fields ---------- */

	function Field( { label, help, children, id } ) {
		return h( 'div', { className: 'rseo-field' },
			label && h( 'label', { htmlFor: id }, label ),
			children,
			help && h( 'p', { className: 'rseo-help', id: id + '-help' }, help )
		);
	}

	function Text( { label, help, value, onChange, rows, mono, ...rest } ) {
		const id = useId();
		return h( Field, { label, help, id }, h( rows ? 'textarea' : 'input', {
			id, rows, value: value || '', className: mono ? 'rseo-mono' : undefined,
			type: rows ? undefined : 'text',
			'aria-describedby': help ? id + '-help' : undefined,
			onChange: ( e ) => onChange( e.target.value ), ...rest,
		} ) );
	}

	function Select( { label, help, value, onChange, options } ) {
		const id = useId();
		return h( Field, { label, help, id }, h( 'select', { id, value: value ?? '', onChange: ( e ) => onChange( e.target.value ) },
			Object.entries( options ).map( ( [ key, text ] ) => h( 'option', { key, value: key }, text ) ) ) );
	}

	function Toggle( { label, help, checked, onChange } ) {
		const id = useId();
		return h( 'div', { className: 'rseo-toggle' },
			h( 'input', { type: 'checkbox', role: 'switch', id, checked: !! checked, 'aria-describedby': help ? id + '-help' : undefined, onChange: ( e ) => onChange( e.target.checked ) } ),
			h( 'div', null, h( 'label', { htmlFor: id }, label ), help && h( 'p', { className: 'rseo-help', id: id + '-help' }, help ) )
		);
	}

	/** Text input that accepts %%tags%%, with a menu to insert them and an optional length bar. */
	function Template( { label, help, value, onChange, tags, long, placeholder, meter } ) {
		const id = useId();
		const ref = useRef();
		const [ open, setOpen ] = useState( false );
		const insert = ( tag ) => {
			const el = ref.current;
			const at = el.selectionStart ?? el.value.length;
			const text = `%%${ tag }%%`;
			onChange( el.value.slice( 0, at ) + text + el.value.slice( el.selectionEnd ?? at ) );
			setOpen( false );
			setTimeout( () => { el.focus(); el.setSelectionRange( at + text.length, at + text.length ); } );
		};
		return h( 'div', { className: 'rseo-field' },
			h( 'div', { className: 'rseo-label-row' },
				h( 'label', { htmlFor: id }, label ),
				h( 'button', { type: 'button', className: 'rseo-link', 'aria-expanded': open, onClick: () => setOpen( ! open ) }, __( 'Insert tag', 'rustseo' ) )
			),
			open && h( 'div', { className: 'rseo-tags' }, Object.entries( tags ).map( ( [ tag, name ] ) => h( 'button', { type: 'button', key: tag, onClick: () => insert( tag ), title: `%%${ tag }%%` }, name ) ) ),
			h( long ? 'textarea' : 'input', { id, ref, rows: long ? 3 : undefined, type: long ? undefined : 'text', value: value || '', placeholder, onChange: ( e ) => onChange( e.target.value ) } ),
			meter && h( Meter, meter ),
			help && h( 'p', { className: 'rseo-help' }, help )
		);
	}

	function Meter( { value, min, max, over } ) {
		const state = ! value ? 'none' : value > max ? 'poor' : value < min ? 'ok' : 'good';
		return h( 'div', { className: 'rseo-meter ' + state },
			h( 'span', { style: { width: Math.min( 100, ( value / max ) * 100 ) + '%' } } ),
			value > max && h( 'p', null, over )
		);
	}

	function ImageInput( { label, help, value, placeholder, onChange } ) {
		const id = useId();
		const pick = () => {
			const frame = wp.media( { title: label, library: { type: 'image' }, multiple: false } );
			frame.on( 'select', () => onChange( frame.state().get( 'selection' ).first().toJSON().url ) );
			frame.open();
		};
		return h( Field, { label, help, id }, h( 'div', { className: 'rseo-image' },
			( value || placeholder ) && h( 'img', { src: value || placeholder, alt: '', className: value ? '' : 'is-auto' } ),
			h( 'input', { id, type: 'url', value: value || '', placeholder: __( 'Image address', 'rustseo' ), onChange: ( e ) => onChange( e.target.value ) } ),
			h( 'button', { type: 'button', className: 'rseo-btn', onClick: pick }, __( 'Choose', 'rustseo' ) )
		) );
	}

	/* ---------- Previews ---------- */

	function SearchPreview( { title, description, url, siteName, siteIcon } ) {
		const [ mobile, setMobile ] = useState( true );
		const parts = ( url || '' ).replace( /^https?:\/\//, '' ).split( '/' ).filter( Boolean );
		let shown = title || '';
		if ( ! mobile && pixels( shown ) > TITLE_MAX ) {
			while ( shown && pixels( shown + ' ...' ) > TITLE_MAX ) { shown = shown.slice( 0, -1 ); }
			shown = shown.trim() + ' ...';
		}
		return h( 'div', { className: 'rseo-preview' },
			h( 'div', { className: 'rseo-seg', role: 'group', 'aria-label': __( 'Preview size', 'rustseo' ) },
				[ [ true, __( 'Mobile', 'rustseo' ) ], [ false, __( 'Desktop', 'rustseo' ) ] ].map( ( [ v, text ] ) => h( 'button', { type: 'button', key: text, 'aria-pressed': mobile === v, onClick: () => setMobile( v ) }, text ) ) ),
			h( 'div', { className: 'rseo-serp' + ( mobile ? ' is-mobile' : '' ) },
				h( 'div', { className: 'rseo-serp-site' },
					siteIcon ? h( 'img', { src: siteIcon, alt: '' } ) : h( 'span', { className: 'rseo-serp-icon' }, ( siteName || '?' ).slice( 0, 1 ) ),
					h( 'div', null, h( 'b', null, siteName ), h( 'span', null, parts.join( ' › ' ) ) ) ),
				h( 'div', { className: 'rseo-serp-title' }, shown || __( '(no title)', 'rustseo' ) ),
				h( 'div', { className: 'rseo-serp-desc' }, clip( description || __( 'Search engines will pick a passage from the page.', 'rustseo' ), mobile ? 130 : DESC_MAX ) ) )
		);
	}

	/** network: "facebook" | "x" | "slack" */
	function SocialPreview( { network, title, description, image, home, siteName, small } ) {
		const host = ( home || '' ).replace( /^https?:\/\//, '' ).split( '/' )[ 0 ];
		return h( 'div', { className: `rseo-card is-${ network }` + ( small ? ' is-small' : '' ) },
			network === 'slack' && h( 'b', { className: 'rseo-card-site' }, siteName ),
			image ? h( 'img', { src: image, alt: '' } ) : h( 'div', { className: 'rseo-card-empty' }, __( 'No image yet', 'rustseo' ) ),
			h( 'div', { className: 'rseo-card-text' },
				h( 'span', null, host ),
				h( 'strong', null, title ),
				h( 'p', null, clip( description || '', 110 ) ) )
		);
	}

	/* ---------- Bits ---------- */

	function Section( { title, open: start, children } ) {
		const [ open, setOpen ] = useState( !! start );
		return h( 'section', { className: 'rseo-section' },
			h( 'h3', null, h( 'button', { type: 'button', 'aria-expanded': open, onClick: () => setOpen( ! open ) }, title ) ),
			open && h( 'div', { className: 'rseo-section-body' }, children ) );
	}

	const { grade } = RustSEO.analysis;
	const GRADES = { good: __( 'Good', 'rustseo' ), ok: __( 'Needs work', 'rustseo' ), poor: __( 'Poor', 'rustseo' ), none: __( 'Not checked', 'rustseo' ) };

	/** Traffic light with a shape and a word too, so it never relies on colour alone. */
	function Score( { value, label } ) {
		const g = grade( value );
		return h( 'span', { className: 'rseo-score ' + g }, label && h( 'span', { className: 'rseo-score-label' }, label ), g === 'none' ? GRADES.none : h( 'b', null, value ), g !== 'none' && h( 'span', null, GRADES[ g ] ) );
	}

	/** Problems first; what is already fine folds away. */
	function CheckList( { items } ) {
		const [ all, setAll ] = useState( false );
		const todo = items.filter( ( i ) => i.status !== 'good' );
		const done = items.filter( ( i ) => i.status === 'good' );
		const list = ( rows ) => h( 'ul', { className: 'rseo-checks is-tight' }, rows.map( ( i ) => h( 'li', { key: i.id, className: i.status }, h( 'span', null, i.text ) ) ) );
		return h( 'div', null,
			todo.length > 0 && list( todo ),
			done.length > 0 && h( 'button', { type: 'button', className: 'rseo-link', 'aria-expanded': all, onClick: () => setAll( ! all ) }, all ? __( 'Hide what’s fine', 'rustseo' ) : sprintf( _n( 'Show %d that’s fine', 'Show %d that are fine', done.length, 'rustseo' ), done.length ) ),
			all && list( done ) );
	}

	/** Copies text, then says so. */
	function CopyButton( { text } ) {
		const [ done, setDone ] = useState( false );
		const copy = () => {
			const ok = () => { setDone( true ); setTimeout( () => setDone( false ), 1500 ); };
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( text ).then( ok, () => {} );
				return;
			}
			// Sites without HTTPS have no clipboard API.
			const area = document.body.appendChild( Object.assign( document.createElement( 'textarea' ), { value: text } ) );
			area.select();
			document.execCommand( 'copy' ) && ok();
			area.remove();
		};
		return h( 'button', { type: 'button', className: 'rseo-link', onClick: copy }, done ? __( 'Copied', 'rustseo' ) : __( 'Copy link', 'rustseo' ) );
	}

	const Notice = ( { kind = 'info', children } ) => h( 'div', { className: 'rseo-notice ' + kind, role: kind === 'poor' ? 'alert' : 'status' }, children );

	/** Load data once. Returns [ data, error, reload ]. Old data stays up while reloading. */
	function useApi( path ) {
		const [ state, set ] = useState( {} );
		const [ tick, setTick ] = useState( 0 );
		useEffect( () => {
			let live = true;
			api( path ).then( ( data ) => live && set( { data } ), ( error ) => live && set( { error: error.message || __( 'Something went wrong. Try again.', 'rustseo' ) } ) );
			return () => { live = false; };
		}, [ path, tick ] );
		return [ state.data, state.error, () => setTick( ( t ) => t + 1 ) ];
	}

	function Pager( { page, pages, onChange } ) {
		return pages > 1 ? h( 'nav', { className: 'rseo-pager', 'aria-label': __( 'Pages', 'rustseo' ) },
			h( 'button', { type: 'button', className: 'rseo-btn', disabled: page < 2, onClick: () => onChange( page - 1 ) }, __( 'Previous', 'rustseo' ) ),
			h( 'span', null, sprintf( __( '%1$d of %2$d', 'rustseo' ), page, pages ) ),
			h( 'button', { type: 'button', className: 'rseo-btn', disabled: page >= pages, onClick: () => onChange( page + 1 ) }, __( 'Next', 'rustseo' ) ) ) : null;
	}

	/** Save text as a file on the person's computer. */
	function download( name, text, type = 'text/plain' ) {
		const a = document.createElement( 'a' );
		a.href = URL.createObjectURL( new Blob( [ text ], { type } ) );
		a.download = name;
		a.click();
		setTimeout( () => URL.revokeObjectURL( a.href ), 1000 );
	}

	RustSEO.ui = { api, fill, clip, pixels, TITLE_MAX, DESC_MAX, Text, Select, Toggle, Template, ImageInput, SearchPreview, SocialPreview, Section, Notice, Score, CheckList, CopyButton, Pager, useApi, download };
} )( window.wp );
