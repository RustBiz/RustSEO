/**
 * The SEO panel. One Panel component, three homes: the block editor sidebar,
 * the classic editor and term screens. Each home supplies an "adapter" hook
 * returning { live, fields, set }:
 *   live    what is being edited right now: { title, excerpt, content, url, image, terms }
 *   fields  the saved SEO fields, as strings
 *   set     ( name, value ) => void
 *
 * The panel also keeps window.RustSEO.scores up to date, which each home saves
 * in its own way.
 *
 * TO ADD A SECTION: write a component taking the same props as SearchFields and
 * add it to SECTIONS. From another plugin: RustSEO.editorSections.push( ... )
 * before this panel opens.
 */
( function ( wp ) {
	'use strict';
	const { createElement: h, useState, useEffect, useRef, createRoot } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const { analysis } = window.RustSEO;
	const { fill, clip, pixels, TITLE_MAX, DESC_MAX, Text, Select, Toggle, Template, ImageInput, SearchPreview, SocialPreview, Section, Notice, Score, CheckList, CopyButton, api } = window.RustSEO.ui;
	const cfg = window.rustseoEditor;

	const TAGS = {
		title: __( 'Title', 'rustseo' ), sitename: __( 'Site name', 'rustseo' ), sep: __( 'Separator', 'rustseo' ), tagline: __( 'Tagline', 'rustseo' ), year: __( 'Year', 'rustseo' ),
		...( cfg.kind === 'term' ? { term_description: __( 'Term description', 'rustseo' ) } : { excerpt: __( 'Excerpt', 'rustseo' ), category: __( 'Main category', 'rustseo' ), author: __( 'Author', 'rustseo' ), focus: __( 'Keyphrase', 'rustseo' ) } ),
	};

	Object.assign( TAGS, cfg.moreTags );

	const plain = ( html ) => {
		const doc = new DOMParser().parseFromString( String( html || '' ).replace( /<!--[\s\S]*?-->/g, '' ).replace( /<(h[1-6]|figcaption|script|style)\b[\s\S]*?<\/\1>/gi, ' ' ).replace( /<\/(p|li|div)>|<br\s*\/?>/gi, ' $&' ).replace( /\[\/?[a-z][\w-]*(?:\s+[\w-]+\s*=[^\]]*)?\s*\/?\]/gi, ' ' ), 'text/html' );
		return doc.body.textContent.replace( /\s+/g, ' ' ).trim();
	};

	/* ---------- Sections ---------- */

	function SearchFields( { fields, set, live, vars, title, description } ) {
		return h( wp.element.Fragment, null,
			h( SearchPreview, { title, description, url: live.url || cfg.url, siteName: cfg.siteName, siteIcon: cfg.siteIcon } ),
			h( Text, { label: __( 'Focus keyphrase', 'rustseo' ), help: __( 'What would someone search for to find this? Separate extra phrases with commas.', 'rustseo' ), value: fields.focus, onChange: ( v ) => set( 'focus', v ) } ),
			h( Template, { label: __( 'Title in search results', 'rustseo' ), tags: TAGS, value: fields.title, placeholder: fill( cfg.templates.title, vars ), onChange: ( v ) => set( 'title', v ), meter: { value: pixels( title ), min: 200, max: TITLE_MAX, over: __( 'Too long: the end will be cut off.', 'rustseo' ) } } ),
			h( Ideas, { kind: 'title', live, focus: vars.focus, onPick: ( v ) => set( 'title', v ) } ),
			h( Template, { label: __( 'Description', 'rustseo' ), long: true, tags: TAGS, value: fields.description, placeholder: fill( cfg.templates.description, vars ), onChange: ( v ) => set( 'description', v ), meter: { value: description.length, min: 100, max: DESC_MAX, over: __( 'Over 160 characters: the end will be cut off.', 'rustseo' ) } } ),
			h( Ideas, { kind: 'description', live, focus: vars.focus, onPick: ( v ) => set( 'description', v ) } ),
			cfg.kind === 'post' && h( Toggle, { label: __( 'Cornerstone page', 'rustseo' ), help: __( 'One of the few pages you most want people to find.', 'rustseo' ), checked: fields.cornerstone === '1', onChange: ( v ) => set( 'cornerstone', v ? '1' : '' ) } )
		);
	}

	function SocialFields( { fields, set, live, vars, title, description } ) {
		const [ network, setNetwork ] = useState( 'facebook' );
		const onX = network === 'x';
		const auto = live.image || cfg.fallback;
		const ogTitle = fill( fields.og_title, vars ) || title;
		const ogDesc = fill( fields.og_description, vars ) || description;
		const ogImage = fields.og_image || auto;
		return h( wp.element.Fragment, null,
			h( 'div', { className: 'rseo-seg', role: 'group', 'aria-label': __( 'Network', 'rustseo' ) },
				[ [ 'facebook', 'Facebook' ], [ 'x', 'X' ], [ 'slack', 'Slack' ] ].map( ( [ id, name ] ) => h( 'button', { type: 'button', key: id, 'aria-pressed': network === id, onClick: () => setNetwork( id ) }, name ) ) ),
			h( SocialPreview, { network, home: cfg.home, siteName: cfg.siteName, small: onX && cfg.xCard === 'summary',
				title: ( onX && fill( fields.x_title, vars ) ) || ogTitle, description: ( onX && fill( fields.x_description, vars ) ) || ogDesc, image: ( onX && fields.x_image ) || ogImage } ),
			onX
				? h( wp.element.Fragment, { key: 'x' },
					h( Template, { label: __( 'Title on X', 'rustseo' ), tags: TAGS, value: fields.x_title, placeholder: ogTitle, onChange: ( v ) => set( 'x_title', v ) } ),
					h( Template, { label: __( 'Description on X', 'rustseo' ), long: true, tags: TAGS, value: fields.x_description, placeholder: ogDesc, onChange: ( v ) => set( 'x_description', v ) } ),
					h( ImageInput, { label: __( 'Image on X', 'rustseo' ), value: fields.x_image, placeholder: ogImage, onChange: ( v ) => set( 'x_image', v ) } ) )
				: h( wp.element.Fragment, { key: 'og' },
					h( Template, { label: __( 'Share title', 'rustseo' ), tags: TAGS, value: fields.og_title, placeholder: title, onChange: ( v ) => set( 'og_title', v ) } ),
					h( Template, { label: __( 'Share description', 'rustseo' ), long: true, tags: TAGS, value: fields.og_description, placeholder: description, onChange: ( v ) => set( 'og_description', v ) } ),
					h( ImageInput, { label: __( 'Share image', 'rustseo' ), help: __( 'Also used by LinkedIn and most messaging apps.', 'rustseo' ), value: fields.og_image, placeholder: auto, onChange: ( v ) => set( 'og_image', v ) } ) )
		);
	}

	function SchemaJson( { value, onChange } ) {
		let error = '';
		if ( value ) {
			try { JSON.parse( value ); } catch ( e ) { error = __( 'This is not valid JSON yet, so it won’t be saved.', 'rustseo' ); }
		}
		return h( wp.element.Fragment, null,
			h( Text, { label: __( 'Extra schema (JSON-LD)', 'rustseo' ), help: __( 'For types like Event or Recipe. Added to this page’s schema.', 'rustseo' ), rows: 4, mono: true, spellCheck: false, value, onChange } ),
			error && h( Notice, { kind: 'poor' }, error ) );
	}

	/** Asks the site's own AI provider for ideas. Hidden when none is connected. */
	function Ideas( { kind, live, focus, onPick } ) {
		const [ state, set ] = useState( {} );
		if ( ! cfg.ai || cfg.kind !== 'post' ) { return null; }
		const ask = () => {
			set( { busy: true } );
			api( '/ai/suggest', { kind, focus, heading: live.title, content: plain( live.content ) } ).then( ( r ) => set( { ideas: r.ideas } ), ( e ) => set( { error: e.message } ) );
		};
		return h( 'div', { className: 'rseo-ideas' },
			h( 'button', { type: 'button', className: 'rseo-link', disabled: state.busy, onClick: ask }, state.busy ? __( 'Thinking…', 'rustseo' ) : kind === 'title' ? __( 'Suggest titles with AI', 'rustseo' ) : __( 'Suggest descriptions with AI', 'rustseo' ) ),
			state.error && h( Notice, { kind: 'poor' }, state.error ),
			state.ideas && h( 'ul', null, state.ideas.map( ( idea, i ) => h( 'li', { key: i }, h( 'button', { type: 'button', onClick: () => { onPick( idea ); set( {} ); } }, idea ) ) ) ) );
	}

	/** One thing the page is about. The form comes from Schema\\Types in PHP. */
	function Thing( { entry, live, onChange, onRemove } ) {
		const type = cfg.things[ entry.type ];
		const values = entry.values || {};
		const set = ( path, v ) => onChange( { ...entry, values: { ...values, [ path ]: v } } );
		const missing = Object.entries( type.fields ).filter( ( [ path, f ] ) => f[ 2 ] && ! String( values[ path ] || '' ).trim() ).map( ( [ , f ] ) => f[ 0 ] );
		const control = ( [ path, [ label, kind, need ] ] ) => {
			const p = { key: path, label: need ? label + ' *' : label, value: values[ path ] || '', onChange: ( v ) => set( path, v ) };
			if ( typeof kind === 'object' ) { return h( Select, { ...p, options: kind } ); }
			if ( kind === 'image' ) { return h( ImageInput, p ); }
			if ( [ 'lines', 'steps', 'long' ].includes( kind ) ) { return h( Text, { ...p, rows: 4 } ); }
			return h( Text, { ...p, type: { date: 'date', datetime: 'datetime-local', number: 'number', minutes: 'number', url: 'url' }[ kind ] || 'text', step: kind === 'number' ? 'any' : undefined } );
		};
		return h( 'fieldset', { className: 'rseo-thing' },
			h( 'legend', null, type.label ),
			type.kinds && h( Select, { label: __( 'More exactly', 'rustseo' ), value: entry.kind, onChange: ( kind ) => onChange( { ...entry, kind } ), options: { '': type.label, ...Object.fromEntries( type.kinds.map( ( k ) => [ k, k.replace( /([a-z])([A-Z])/g, '$1 $2' ) ] ) ) } } ),
			entry.type !== 'JobPosting' && h( Text, { label: __( 'Name', 'rustseo' ), placeholder: live.title, value: entry.name, onChange: ( name ) => onChange( { ...entry, name } ) } ),
			Object.entries( type.fields ).map( control ),
			missing.length > 0 && h( Notice, { kind: 'ok' }, __( 'Not added to the page yet. Still needed:', 'rustseo' ) + ' ' + missing.join( ', ' ) ),
			h( 'button', { type: 'button', className: 'rseo-link is-danger', onClick: onRemove }, __( 'Remove', 'rustseo' ) ) );
	}

	function SchemaFields( { fields, set, live } ) {
		if ( ! cfg.advanced ) { return h( 'p', { className: 'rseo-help' }, __( 'Ask an editor if this page needs special schema.', 'rustseo' ) ); }
		let things = [];
		try { things = JSON.parse( fields.things || '[]' ); } catch ( e ) { /* Start fresh. */ }
		things = things.filter( ( t ) => cfg.things[ t.type ] );
		const store = ( list ) => set( 'things', list.length ? JSON.stringify( list ) : '' );
		const usual = ( name ) => __( 'Usual', 'rustseo' ) + ` (${ name })`;
		return h( wp.element.Fragment, null,
			h( Select, { label: __( 'Page type', 'rustseo' ), value: fields.schema_page, onChange: ( v ) => set( 'schema_page', v ), options: { '': usual( cfg.pageTypes[ cfg.defaults.schema_page ] ), ...cfg.pageTypes } } ),
			h( Select, { label: __( 'Article type', 'rustseo' ), value: fields.schema_article, onChange: ( v ) => set( 'schema_article', v ), options: { '': usual( cfg.articleTypes[ cfg.defaults.schema_article ] ), ...cfg.articleTypes } } ),
			things.map( ( entry, i ) => h( Thing, { key: i + entry.type, entry, live, onChange: ( next ) => store( things.map( ( t, j ) => ( j === i ? next : t ) ) ), onRemove: () => store( things.filter( ( t, j ) => j !== i ) ) } ) ),
			things.length < 10 && h( Select, { label: things.length ? __( 'Add another', 'rustseo' ) : __( 'What is this page about?', 'rustseo' ), help: __( 'Adds details search engines can show, such as event dates or recipe times. Only describe what visitors can see on the page.', 'rustseo' ), value: '', onChange: ( type ) => type && store( [ ...things, { type, kind: '', name: '', values: Object.fromEntries( Object.entries( cfg.things[ type ].fields ).filter( ( [ , f ] ) => typeof f[ 1 ] === 'object' && ! ( '' in f[ 1 ] ) ).map( ( [ path, f ] ) => [ path, Object.keys( f[ 1 ] )[ 0 ] ] ) ) } ] ), options: { '': __( 'Choose…', 'rustseo' ), ...Object.fromEntries( Object.entries( cfg.things ).map( ( [ id, t ] ) => [ id, t.label ] ) ) } } ),
			h( SchemaJson, { value: fields.schema_custom, onChange: ( v ) => set( 'schema_custom', v ) } ) );
	}

	function AdvancedFields( { fields, set, live } ) {
		const robots = ( fields.robots || '' ).split( ',' ).filter( Boolean );
		const flip = ( name, on ) => set( 'robots', ( on ? [ ...robots, name ] : robots.filter( ( r ) => r !== name ) ).join( ',' ) );
		const usual = cfg.defaults.noindex ? __( 'Usual setting (hidden)', 'rustseo' ) : __( 'Usual setting (shown)', 'rustseo' );
		const isPost = cfg.kind === 'post';
		return h( wp.element.Fragment, null,
			isPost && cfg.published && h( Toggle, { label: __( 'Keep the current “updated” date', 'rustseo' ), help: __( 'For small fixes. Applies to your next save only.', 'rustseo' ), checked: fields.keep_date === '1', onChange: ( v ) => set( 'keep_date', v ? '1' : '' ) } ),
			isPost && live.terms && live.terms.length > 1 && h( Select, { label: cfg.mainTax.label + ': ' + __( 'main one for breadcrumbs', 'rustseo' ), value: fields.primary_term, onChange: ( v ) => set( 'primary_term', v ), options: { '': __( 'Automatic', 'rustseo' ), ...Object.fromEntries( live.terms.map( ( t ) => [ t.id, t.name ] ) ) } } ),
			h( Text, { label: __( 'Name in breadcrumbs', 'rustseo' ), value: fields.crumb, placeholder: live.title, onChange: ( v ) => set( 'crumb', v ) } ),
			cfg.advanced && h( wp.element.Fragment, null,
				h( Select, { label: __( 'Show in search results?', 'rustseo' ), value: fields.noindex, onChange: ( v ) => set( 'noindex', v ), options: { '': usual, 0: __( 'Yes, show it', 'rustseo' ), 1: __( 'No, hide it', 'rustseo' ) } } ),
				h( Toggle, { label: __( 'Ask search engines not to follow its links', 'rustseo' ), checked: fields.nofollow === '1', onChange: ( v ) => set( 'nofollow', v ? '1' : '' ) } ),
				h( Toggle, { label: __( 'No saved copy', 'rustseo' ), checked: robots.includes( 'noarchive' ), onChange: ( v ) => flip( 'noarchive', v ) } ),
				h( Toggle, { label: __( 'No text snippet', 'rustseo' ), checked: robots.includes( 'nosnippet' ), onChange: ( v ) => flip( 'nosnippet', v ) } ),
				h( Toggle, { label: __( 'Keep its images out of image search', 'rustseo' ), checked: robots.includes( 'noimageindex' ), onChange: ( v ) => flip( 'noimageindex', v ) } ),
				h( Text, { label: __( 'Canonical address', 'rustseo' ), type: 'url', help: __( 'Only if this repeats another page. Enter that page’s address.', 'rustseo' ), value: fields.canonical, placeholder: live.url || cfg.url, onChange: ( v ) => set( 'canonical', v ) } ),
				! isPost && h( SchemaJson, { value: fields.schema_custom, onChange: ( v ) => set( 'schema_custom', v ) } )
			)
		);
	}

	/** SEO and readability results, worst first, then wording suggestions. */
	function ContentChecks( { report, words, duplicates } ) {
		if ( ! report ) { return null; }
		const { seo, readability, extra, stats } = report;
		return h( wp.element.Fragment, null,
			h( 'p', { className: 'rseo-help' }, sprintf( _n( '%d word', '%d words', stats.words, 'rustseo' ), stats.words ), ' · ', sprintf( _n( '%d minute to read', '%d minutes to read', stats.minutes, 'rustseo' ), stats.minutes ) ),
			h( 'h4', null, h( Score, { value: seo.score, label: __( 'SEO', 'rustseo' ) } ) ),
			h( CheckList, { items: seo.items } ),
			duplicates.length > 0 && h( 'p', null, duplicates.map( ( d ) => d.edit && h( 'a', { key: d.id, href: d.edit, target: '_blank', rel: 'noreferrer' }, sprintf( __( 'Open “%s”', 'rustseo' ), d.title ) ) ) ),
			extra.map( ( e ) => h( 'div', { key: e.phrase }, h( 'h4', null, h( Score, { value: e.score, label: e.phrase } ) ), h( CheckList, { items: e.items } ) ) ),
			cfg.checks.readability && cfg.kind === 'post' && h( wp.element.Fragment, null,
				h( 'h4', null, h( Score, { value: readability.score, label: __( 'Readability', 'rustseo' ) } ) ),
				readability.score === null ? h( 'p', { className: 'rseo-help' }, __( 'Write a few sentences and this will start scoring.', 'rustseo' ) ) : h( CheckList, { items: readability.items } ) ),
			cfg.checks.inclusive && h( wp.element.Fragment, null,
				h( 'h4', null, __( 'Inclusive language', 'rustseo' ) ),
				words.length ? h( 'ul', { className: 'rseo-checks is-tight' }, words.map( ( w ) => h( 'li', { key: w.phrase, className: 'ok' }, h( 'span', null, '“' + w.phrase + '” ', w.count > 1 && `(${ w.count }) `, __( 'Consider:', 'rustseo' ) + ' ' + w.instead ) ) ) ) : h( 'p', { className: 'rseo-help' }, __( 'Nothing to point out.', 'rustseo' ) ) )
		);
	}

	/** Pages worth linking to, refreshed when the text settles. */
	function LinkIdeas( { live, fields } ) {
		const [ ideas, setIdeas ] = useState( null );
		const [ error, setError ] = useState( '' );
		const text = `${ live.title } ${ fields.focus } ${ plain( live.content ) }`;
		useEffect( () => {
			let on = true;
			const timer = setTimeout( () => api( '/links/suggest', { post_id: cfg.id, text } ).then( ( r ) => { on && setIdeas( r ); on && setError( '' ); }, ( e ) => on && setError( e.message ) ), ideas ? 2500 : 0 );
			return () => { on = false; clearTimeout( timer ); };
		}, [ text ] );
		if ( error ) { return h( Notice, { kind: 'poor' }, error ); }
		if ( ! ideas ) { return h( 'p', { className: 'rseo-help' }, __( 'Looking for related pages…', 'rustseo' ) ); }
		const content = live.content || '';
		const linked = ( url ) => [ url, url.replace( cfg.home, '' ) ].some( ( u ) => u.length > 1 && ( content.includes( `href="${ u }"` ) || content.includes( `href="${ u.replace( /\/$/, '' ) }"` ) ) );
		const fresh = ideas.filter( ( i ) => ! linked( i.url ) );
		if ( ! fresh.length ) { return h( 'p', { className: 'rseo-help' }, __( 'No related pages to suggest yet. Suggestions come from your published pages.', 'rustseo' ) ); }
		return h( 'ul', { className: 'rseo-links' }, fresh.map( ( i ) => h( 'li', { key: i.id },
			h( 'a', { href: i.url, target: '_blank', rel: 'noreferrer' }, i.title ), i.cornerstone && h( 'span', { className: 'rseo-tag' }, __( 'Cornerstone', 'rustseo' ) ), i.inbound === 0 && h( 'span', { className: 'rseo-tag' }, __( 'Nothing links here', 'rustseo' ) ),
			h( CopyButton, { text: i.url } ) ) ) );
	}

	/** [ title, component, open at first, posts only ] */
	const SECTIONS = ( window.RustSEO.editorSections = [
		[ __( 'Search results', 'rustseo' ), SearchFields, true ],
		[ __( 'Content checks', 'rustseo' ), ContentChecks, true ],
		[ __( 'Link ideas', 'rustseo' ), LinkIdeas, false, true ],
		[ __( 'Sharing', 'rustseo' ), SocialFields, false ],
		[ __( 'Schema', 'rustseo' ), SchemaFields, false, true ],
		[ __( 'Advanced', 'rustseo' ), AdvancedFields, false ],
	] );

	function Panel( { live, fields, set } ) {
		// Text from page builders and custom fields, as last saved.
		const whole = cfg.extra ? ( live.content || '' ) + cfg.extra : live.content;
		const vars = {
			...cfg.vars,
			title: live.title || '',
			term: cfg.kind === 'term' ? live.title : cfg.vars.term,
			term_description: cfg.kind === 'term' ? clip( plain( live.content ) ) : '',
			excerpt: clip( plain( live.excerpt ) || plain( live.content ) ),
			focus: ( fields.focus || '' ).split( ',' )[ 0 ].trim(),
			page: '',
		};
		const props = {
			live, fields, set, vars,
			title: fill( fields.title || cfg.templates.title, vars ),
			description: fill( fields.description || cfg.templates.description, vars ),
		};
		const main = vars.focus;
		const [ duplicates, setDuplicates ] = useState( [] );
		useEffect( () => {
			setDuplicates( [] );
			if ( ! main || cfg.kind !== 'post' ) { return; }
			let on = true;
			const timer = setTimeout( () => api( `/keyphrase?id=${ cfg.id }&focus=${ encodeURIComponent( main ) }` ).then( ( r ) => on && setDuplicates( r ), () => {} ), 600 );
			return () => { on = false; clearTimeout( timer ); };
		}, [ main ] );

		const paper = {
			title: props.title, titleWidth: pixels( props.title ), description: fill( fields.description, vars ), heading: live.title, slug: live.slug || '', content: whole, focus: fields.focus,
			cornerstone: fields.cornerstone === '1', home: cfg.home, image: !! live.image, locale: cfg.locale, duplicates, isTerm: cfg.kind === 'term',
		};
		// Scoring waits for a pause, so typing never stutters.
		const [ result, setResult ] = useState( {} );
		const key = JSON.stringify( paper );
		const first = useRef( true );
		useEffect( () => {
			const timer = setTimeout( () => {
				first.current = false;
				const report = analysis.analyze( paper );
				window.RustSEO.scores = { score: report.seo.score, readability: report.readability.score ?? '' };
				setResult( { report, words: cfg.checks.inclusive ? analysis.inclusive( paper ) : [] } );
			}, first.current ? 0 : 400 );
			return () => clearTimeout( timer );
		}, [ key ] );
		Object.assign( props, result, { duplicates } );

		return h( 'div', { className: 'rseo-panel' },
			result.report && h( 'div', { className: 'rseo-scores' }, h( Score, { value: result.report.seo.score, label: __( 'SEO', 'rustseo' ) } ), cfg.checks.readability && cfg.kind === 'post' && h( Score, { value: result.report.readability.score, label: __( 'Readability', 'rustseo' ) } ) ),
			cfg.conflict && h( Notice, { kind: 'ok' }, cfg.conflict + ' ' + __( 'is still active, so RustSEO is not changing this page.', 'rustseo' ) ),
			SECTIONS.filter( ( s ) => ! s[ 3 ] || cfg.kind === 'post' ).map( ( [ title, component, open ] ) => h( Section, { key: title, title, open }, h( component, props ) ) ) );
	}

	/* ---------- Block editor ---------- */

	function blockEditor() {
		const { useSelect, useDispatch, select } = wp.data;
		function useBlocks() {
			const { editPost } = useDispatch( 'core/editor' );
			const data = useSelect( ( sel ) => {
				const e = sel( 'core/editor' );
				const get = e.getEditedPostAttribute;
				const media = get( 'featured_media' );
				const tax = cfg.mainTax;
				const ids = ( tax && get( tax.rest ) ) || [];
				const terms = ids.length > 1 ? sel( 'core' ).getEntityRecords( 'taxonomy', tax.name, { include: ids, per_page: 100, _fields: 'id,name' } ) : null;
				return {
					title: get( 'title' ), excerpt: get( 'excerpt' ), url: e.getPermalink(), slug: e.getEditedPostSlug(), saving: e.isSavingPost() && ! e.isAutosavingPost(), failed: e.didPostSaveRequestFail(), fields: get( 'rustseo' ) || cfg.fields, blocks: e.getEditorBlocks(), terms,
					image: media ? ( sel( 'core' ).getMedia( media, { context: 'view' } ) || {} ).source_url : '',
				};
			}, [] );
			// Turning blocks into HTML is slow, so wait for a pause in typing.
			const [ content, setContent ] = useState( '' );
			useEffect( () => {
				const timer = setTimeout( () => setContent( select( 'core/editor' ).getEditedPostContent() ), content ? 500 : 0 );
				return () => clearTimeout( timer );
			}, [ data.blocks ] );
			// Scores are stored after a save. Storing them as an edit would mark every opened post as changed.
			const was = useRef( false );
			useEffect( () => {
				if ( was.current && ! data.saving && ! data.failed && window.RustSEO.scores ) {
					api( '/audit', { scores: [ { id: cfg.id, ...window.RustSEO.scores } ] } ).catch( () => {} );
				}
				was.current = data.saving;
			}, [ data.saving ] );
			const image = data.image || ( /<img[^>]+src="([^"]+)"/.exec( content ) || [] )[ 1 ] || '';
			return { live: { ...data, content, image }, fields: data.fields, set: ( name, value ) => editPost( { rustseo: { ...( select( 'core/editor' ).getEditedPostAttribute( 'rustseo' ) || cfg.fields ), [ name ]: value } } ) };
		}
		const Sidebar = () => h( Panel, useBlocks() );
		const { PluginSidebar, PluginSidebarMoreMenuItem } = wp.editor;
		const icon = h( 'svg', { viewBox: '0 0 20 20', width: 20, height: 20 }, h( 'path', { d: 'M8.5 2a6.5 6.5 0 1 0 3.9 11.7l4 4 1.4-1.4-4-4A6.5 6.5 0 0 0 8.5 2Zm0 2a4.5 4.5 0 1 1 0 9 4.5 4.5 0 0 1 0-9Z' } ) );
		wp.plugins.registerPlugin( 'rustseo', { icon, render: () => h( wp.element.Fragment, null,
			h( PluginSidebarMoreMenuItem, { target: 'rustseo' }, 'RustSEO' ),
			h( PluginSidebar, { name: 'rustseo', title: 'RustSEO', className: 'rseo' }, h( Sidebar ) ) ) } );
	}

	/* ---------- Classic editor and terms: values travel in a hidden input. ---------- */

	function classic() {
		const value = ( id ) => ( document.getElementById( id ) || {} ).value || '';
		const isTerm = cfg.mode === 'term';
		const read = () => {
			if ( isTerm ) {
				return { title: value( 'name' ), content: value( 'description' ), excerpt: '', image: '', url: cfg.url, slug: value( 'slug' ) };
			}
			const mce = window.tinymce && window.tinymce.get( 'content' );
			const thumb = document.querySelector( '#set-post-thumbnail img' );
			const content = mce && ! mce.isHidden() ? mce.getContent() : value( 'content' );
			const terms = cfg.mainTax ? [ ...document.querySelectorAll( `#${ cfg.mainTax.name }checklist input:checked` ) ].map( ( i ) => ( { id: i.value, name: i.parentElement.textContent.trim() } ) ) : [];
			const link = document.querySelector( '#sample-permalink' );
			return { title: value( 'title' ), excerpt: value( 'excerpt' ), content, terms, image: thumb ? thumb.src : ( /<img[^>]+src="([^"]+)"/.exec( content ) || [] )[ 1 ] || '', url: link ? link.textContent.trim() : cfg.url, slug: value( 'post_name' ) };
		};
		function Classic() {
			const [ fields, setFields ] = useState( cfg.fields );
			const [ live, setLive ] = useState( read );
			useEffect( () => {
				// The classic editor has no single change event, so compare once a second.
				let last = JSON.stringify( live );
				const timer = setInterval( () => {
					const next = read();
					const text = JSON.stringify( next );
					if ( text !== last ) { last = text; setLive( next ); }
				}, 1000 );
				return () => clearInterval( timer );
			}, [] );
			useEffect( () => {
				const store = () => { document.getElementById( 'rustseo-fields' ).value = JSON.stringify( { ...fields, ...window.RustSEO.scores } ); };
				store();
				const form = document.getElementById( 'rustseo-fields' ).form;
				form.addEventListener( 'submit', store ); // Picks up the latest scores.
				return () => form.removeEventListener( 'submit', store );
			}, [ fields ] );
			return h( Panel, { live, fields, set: ( name, v ) => setFields( ( f ) => ( { ...f, [ name ]: v } ) ) } );
		}
		createRoot( document.getElementById( 'rustseo-panel' ) ).render( h( Classic ) );
	}

	wp.domReady ? wp.domReady( start ) : document.addEventListener( 'DOMContentLoaded', start );
	function start() {
		cfg.mode === 'block' ? blockEditor() : classic();
	}
} )( window.wp );
