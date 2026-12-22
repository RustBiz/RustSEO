/**
 * RustSEO content analysis.
 *
 * Pure functions: a "paper" goes in, scored checks come out. No DOM and no
 * WordPress needed, so it runs in the editor, on the audit screen and in Node.
 *
 * paper = { title, description, heading, slug, content, focus, cornerstone,
 *           home, image, locale, duplicates, isTerm }
 *
 * TO ADD A CHECK: append { id, weight, run( ctx ) } to SEO_CHECKS or
 * READ_CHECKS. For wording, add a row to PHRASES; for alt text, ALT_CHECKS.
 * run() returns result( score, text ) with score 0 to 1, or null
 * when the check does not apply. Everything else (scoring, display) follows.
 * From another plugin: RustSEO.analysis.SEO_CHECKS.push( ... ).
 */
( function ( root, factory ) {
	const i18n = root.wp && root.wp.i18n ? root.wp.i18n : {
		__: ( s ) => s,
		_n: ( one, many, n ) => ( n === 1 ? one : many ),
		sprintf: ( f, ...args ) => { let i = 0; return f.replace( /%(?:(\d)\$)?[ds]/g, ( m, p ) => args[ p ? p - 1 : i++ ] ).replace( /%%/g, '%' ); },
	};
	const api = factory( i18n );
	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	} else {
		root.RustSEO = root.RustSEO || {};
		root.RustSEO.analysis = api;
	}
} )( typeof self !== 'undefined' ? self : this, function ( i18n ) {
	'use strict';

	const { __, _n, sprintf } = i18n;

	/* ---------- Text helpers ---------- */

	const STOP = new Set( 'a about above after again all also am an and any are as at be because been before being below between both but by can could did do does doing down during each few for from further had has have having he her here hers him his how i if in into is it its just me more most my no nor not now of off on once only or other our out over own same she should so some such than that the their them then there these they this those through to too under until up us very was we were what when where which while who whom why will with you your'.split( ' ' ) );

	const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ', ndash: '–', mdash: '—', rsquo: '’', lsquo: '‘', ldquo: '“', rdquo: '”', hellip: '…' };
	const decode = ( s ) => s
		.replace( /&#x([0-9a-f]+);/gi, ( m, n ) => String.fromCodePoint( Math.min( parseInt( n, 16 ), 0x10ffff ) ) )
		.replace( /&#(\d+);/g, ( m, n ) => String.fromCodePoint( Math.min( +n, 0x10ffff ) ) )
		.replace( /&([a-z]+);/gi, ( m, n ) => ENTITIES[ n.toLowerCase() ] || m );

	/** HTML to clean text; block elements become line breaks. */
	function plain( html ) {
		return decode(
			String( html || '' )
				.replace( /<(script|style|noscript|svg)\b[\s\S]*?<\/\1>/gi, ' ' )
				.replace( /<!--[\s\S]*?-->/g, '' )
				.replace( /\[\/?[a-z][\w-]*(?:\s+[\w-]+\s*=[^\]]*)?\s*\/?\]/gi, ' ' ) // Shortcodes, but not [ordinary words in brackets].
				.replace( /<\/?(p|div|h[1-6]|li|ul|ol|br|tr|td|th|figure|figcaption|blockquote|details|summary)\b[^>]*>/gi, '\n' )
				.replace( /<[^>]+>/g, '' )
		).replace( /[ \t\u00a0]+/g, ' ' ).replace( /\s*\n\s*/g, '\n' ).trim();
	}

	const wordsOf = ( text ) => String( text || '' ).toLowerCase().replace( /[’‘]/g, "'" ).match( /[\p{L}\p{N}]+(?:['-][\p{L}\p{N}]+)*/gu ) || [];

	const ABBR = /\b(mr|mrs|ms|dr|st|vs|etc|e\.g|i\.e|inc|ltd|co|no|approx|dept|est|jr|sr|a\.m|p\.m|u\.s)\.$/i;
	/** Hand-typed list markers start a new point even with no full stop before them. */
	const MARKER = /\s+(?=[\u2022\u25AA\u25BA\u2192\u2713\u2714\u2705\u2611\u279C\u27A1\u2B50])/;
	function sentencesOf( text ) {
		const out = [];
		for ( const line of text.split( '\n' ).flatMap( ( l ) => l.split( MARKER ) ) ) {
			let buffer = '';
			for ( const part of line.split( /(?<=[.!?。！？]["”’)]?)\s+/ ) ) {
				buffer += ( buffer ? ' ' : '' ) + part;
				if ( ! ABBR.test( buffer ) ) {
					out.push( buffer );
					buffer = '';
				}
			}
			if ( buffer ) {
				out.push( buffer );
			}
		}
		return out.filter( ( s ) => wordsOf( s ).length );
	}

	/** Light stemmer, so "gardening tips" matches "tips for your garden". */
	function stem( word ) {
		word = word.replace( /'.*$/, '' );
		for ( const end of [ 'ings', 'ing', 'ies', 'ied', 'es', 'ed', 's', 'ly' ] ) {
			if ( word.length - end.length >= 3 && word.endsWith( end ) && ! ( end === 's' && word.endsWith( 'ss' ) ) ) {
				word = word.slice( 0, -end.length ) + ( end === 'ies' || end === 'ied' ? 'y' : '' );
				break;
			}
		}
		if ( word.length > 3 ) {
			word = word.replace( /([bdfgmnprt])\1$/, '$1' ).replace( /(?<=..)e$/, '' );
		}
		return word;
	}
	const stemsOf = ( text ) => wordsOf( text ).flatMap( ( w ) => w.split( '-' ) ).map( stem );

	/** A keyphrase in "double quotes" must match exactly; otherwise word forms and order are free. */
	function matcher( phrase ) {
		phrase = phrase.trim();
		const exact = /^["“](.+)["”]$/.exec( phrase );
		if ( exact ) {
			const needle = ' ' + wordsOf( exact[ 1 ] ).join( ' ' ) + ' ';
			return { stems: stemsOf( exact[ 1 ] ), count: ( text ) => ( ' ' + wordsOf( text ).join( '  ' ) + ' ' ).split( needle.replace( /(?!^) (?!$)/g, '  ' ) ).length - 1 };
		}
		const all = stemsOf( phrase );
		const main = wordsOf( phrase ).flatMap( ( w ) => w.split( '-' ) ).filter( ( w ) => ! STOP.has( w ) ).map( stem );
		const stems = [ ...new Set( main.length ? main : all ) ];
		return {
			stems,
			count( text ) {
				if ( ! stems.length ) {
					return 0;
				}
				const seen = new Map(); // Not {}: a word like "constructor" would trip over it.
				stemsOf( text ).forEach( ( s ) => seen.set( s, ( seen.get( s ) || 0 ) + 1 ) );
				return Math.min( ...stems.map( ( s ) => seen.get( s ) || 0 ) );
			},
		};
	}

	const attr = ( tag, name ) => {
		const m = new RegExp( '\\s' + name + '\\s*=\\s*(?:"([^"]*)"|\'([^\']*)\')', 'i' ).exec( tag );
		return m ? decode( m[ 1 ] ?? m[ 2 ] ) : null;
	};

	/** Read a paper once; every check shares the result. */
	function read( paper ) {
		const html = String( paper.content || '' ).replace( /<!--[\s\S]*?-->/g, '' );
		const text = plain( html );
		const body = plain( html.replace( /<h[1-6]\b[\s\S]*?<\/h[1-6]>/gi, '\n' ) );
		const homeHost = ( /^https?:\/\/([^/]+)/i.exec( paper.home || '' ) || [] )[ 1 ];
		const links = ( html.match( /<a\s[^>]*>/gi ) || [] ).map( ( t ) => ( { href: attr( t, 'href' ) || '', rel: attr( t, 'rel' ) || '' } ) )
			.filter( ( l ) => l.href && ! /^(#|mailto:|tel:|sms:|javascript:)/i.test( l.href ) )
			.map( ( l ) => {
				const host = ( /^(?:https?:)?\/\/([^/?#]+)/i.exec( l.href ) || [] )[ 1 ];
				return { ...l, internal: ! host || host === homeHost };
			} );
		const anchors = [ ...html.matchAll( /<a\s[^>]*href=[^>]*>([\s\S]*?)<\/a>/gi ) ].map( ( m ) => plain( m[ 1 ] ) ).filter( Boolean );
		const paragraphs = ( html.match( /<p\b[^>]*>[\s\S]*?<\/p>/gi ) || [] ).map( plain ).filter( Boolean );
		const phrases = String( paper.focus || '' ).split( ',' ).map( ( s ) => s.trim() ).filter( Boolean );
		const images = ( html.match( /<img\b[^>]*>/gi ) || [] ).map( ( t ) => ( { alt: attr( t, 'alt' ), key: attr( t, 'src' ) } ) );
		const match = matcher( phrases[ 0 ] || '' );
		return {
			paper, html, text, body, links, anchors, phrases, match, images,
			phrase: phrases[ 0 ] || '',
			alts: judgeAlts( images, match ),
			words: wordsOf( text ),
			sentences: sentencesOf( body ),
			paragraphs: paragraphs.length ? paragraphs : body.split( '\n' ).filter( Boolean ),
			headings: [ ...html.matchAll( /<h([1-6])\b[^>]*>([\s\S]*?)<\/h\1>/gi ) ].map( ( m ) => ( { level: +m[ 1 ], text: plain( m[ 2 ] ) } ) ),
			english: /^en/i.test( paper.locale || 'en' ),
		};
	}

	/* ---------- Alt text: five checks, used by the editor and the Images screen. ---------- */

	const ALT_CHECKS = {
		missing: { label: __( 'Missing', 'rustseo' ), many: ( n ) => sprintf( _n( '%d image has no alt text. Describe it for people who can’t see it, unless it is only decoration.', '%d images have no alt text. Describe them for people who can’t see them, unless they are only decoration.', n, 'rustseo' ), n ) },
		length: { label: __( 'Too short or long', 'rustseo' ), many: ( n ) => sprintf( _n( '%d image has alt text that is very short or over 125 characters.', '%d images have alt text that is very short or over 125 characters.', n, 'rustseo' ), n ) },
		duplicate: { label: __( 'Repeated', 'rustseo' ), many: ( n ) => sprintf( _n( '%d image has the same alt text as another.', '%d images share alt text with another. Say what is different about each.', n, 'rustseo' ), n ) },
		stuffing: { label: __( 'Stuffed', 'rustseo' ), many: ( n ) => sprintf( _n( '%d image has alt text that repeats keywords.', '%d images have alt text that repeats keywords.', n, 'rustseo' ), n ) },
		prefix: { label: __( 'Filler', 'rustseo' ), many: ( n ) => sprintf( _n( '%d image has alt text that is a file name or starts with “Image of”.', '%d images have alt text that is a file name or starts with “Image of”.', n, 'rustseo' ), n ) },
	};
	const LAZY = /^(?:an?\s+|the\s+)?(?:image|picture|photo|photograph|graphic|icon|screenshot|illustration|pic)\s+(?:of|showing)\b|^(?:image|picture|photo|graphic|untitled|img)\s*\d*$/i;
	const FILENAME = /\.(?:jpe?g|png|gif|webp|avif|svg)$|^(?:img|dsc|dscn|pxl|screenshot)[-_ ]?\d+/i;

	/**
	 * Judge a set of images together, since repeats only show up side by side.
	 *
	 * @param {Array}  images [ { alt, key } ]. The same key twice is the same picture, so sharing text is fine.
	 * @param {Object} match  Optional keyphrase matcher.
	 * @return {Array} For each image, a list of ALT_CHECKS ids.
	 */
	function judgeAlts( images, match ) {
		const clean = images.map( ( i ) => ( i.alt || '' ).trim() );
		const owners = new Map();
		clean.forEach( ( alt, i ) => {
			const key = alt.toLowerCase();
			owners.has( key ) || owners.set( key, new Set() );
			owners.get( key ).add( images[ i ].key ?? i );
		} );
		const withPhrase = match && match.stems.length ? clean.map( ( alt ) => match.count( alt ) > 0 ) : [];
		const hits = withPhrase.filter( Boolean ).length;
		const overused = hits > 3 && hits > clean.length * 0.75;
		return clean.map( ( alt, i ) => {
			if ( ! alt ) { return [ 'missing' ]; }
			const issues = [];
			const size = [ ...alt ].length;
			const counts = new Map();
			stemsOf( alt ).filter( ( w ) => w.length > 2 && ! STOP.has( w ) ).forEach( ( w ) => counts.set( w, ( counts.get( w ) || 0 ) + 1 ) );
			if ( size > 125 || size < 5 ) { issues.push( 'length' ); }
			if ( owners.get( alt.toLowerCase() ).size > 1 ) { issues.push( 'duplicate' ); }
			if ( [ ...counts.values() ].some( ( n ) => n > 2 ) || ( overused && withPhrase[ i ] ) ) { issues.push( 'stuffing' ); }
			if ( LAZY.test( alt ) || FILENAME.test( alt ) ) { issues.push( 'prefix' ); }
			return issues;
		} );
	}

	/** Rough pixel width of a title in Google's 20px Arial. The editor measures exactly. */
	const WIDTHS = { narrow: /[ijl|'.,:;!tfrI()[\] ]/, wide: /[mwMW@%—]/, upper: /[A-Z0-9&]/ };
	const titleWidth = ( s ) => Math.round( [ ...s ].reduce( ( n, c ) => n + ( WIDTHS.narrow.test( c ) ? 5.8 : WIDTHS.wide.test( c ) ? 16 : WIDTHS.upper.test( c ) ? 13 : 10.6 ), 0 ) );
	const TITLE_MAX = 580;

	/* ---------- SEO checks ---------- */

	const result = ( score, text ) => ( { score, text } );

	const SEO_CHECKS = [
		{ id: 'keyphrase', weight: 10, run: ( c ) => c.phrase && wordsOf( c.phrase ).every( ( w ) => STOP.has( w ) )
			? result( 0.2, __( 'The keyphrase only has common words like “the” or “how”. Add what the page is about.', 'rustseo' ) )
			: c.phrase
			? ( c.match.stems.length > 6 ? result( 0.5, __( 'The keyphrase is long. Four words or fewer is easier to match to real searches.', 'rustseo' ) ) : result( 1, __( 'A focus keyphrase is set.', 'rustseo' ) ) )
			: result( 0, __( 'Add a focus keyphrase: the words someone would type to find this page.', 'rustseo' ) ) },

		{ id: 'title-phrase', weight: 9, run( c ) {
			if ( ! c.phrase ) { return null; }
			if ( ! c.match.count( c.paper.title ) ) {
				return result( 0, __( 'The keyphrase is not in the SEO title.', 'rustseo' ) );
			}
			const first = stemsOf( c.paper.title ).findIndex( ( s ) => c.match.stems.includes( s ) );
			return first <= 3 ? result( 1, __( 'The keyphrase is near the start of the SEO title.', 'rustseo' ) ) : result( 0.7, __( 'The keyphrase is in the SEO title. Nearer the start is easier to spot.', 'rustseo' ) );
		} },

		{ id: 'title-width', weight: 5, run( c ) {
			const title = ( c.paper.title || '' ).trim();
			const width = c.paper.titleWidth || titleWidth( title );
			if ( ! title ) { return result( 0, __( 'There is no SEO title.', 'rustseo' ) ); }
			if ( width > TITLE_MAX ) { return result( 0.4, __( 'The SEO title is too long and will be cut off in results.', 'rustseo' ) ); }
			return width < 200 ? result( 0.5, __( 'The SEO title is short. There is room to say more.', 'rustseo' ) ) : result( 1, __( 'The SEO title is a good length.', 'rustseo' ) );
		} },

		{ id: 'description', weight: 6, run( c ) {
			const n = [ ...( c.paper.description || '' ) ].length;
			if ( ! n ) { return result( 0.3, __( 'No description written. The opening of the page is used instead.', 'rustseo' ) ); }
			if ( n < 100 ) { return result( 0.6, __( 'The description is short. Around 120 to 155 characters fills the space.', 'rustseo' ) ); }
			return n > 160 ? result( 0.6, __( 'The description is over 160 characters and will be cut off.', 'rustseo' ) ) : result( 1, __( 'The description is a good length.', 'rustseo' ) );
		} },

		{ id: 'description-phrase', weight: 5, run: ( c ) => ! c.phrase || ! c.paper.description ? null
			: ( c.match.count( c.paper.description ) ? result( 1, __( 'The keyphrase is in the description.', 'rustseo' ) ) : result( 0.2, __( 'The keyphrase is not in the description. Search engines put matching words in bold.', 'rustseo' ) ) ) },

		{ id: 'intro', weight: 7, run( c ) {
			if ( ! c.phrase || ! c.words.length ) { return null; }
			const opening = c.body.split( /\s+/ ).slice( 0, 120 ).join( ' ' );
			return sentencesOf( opening ).some( ( s ) => c.match.count( s ) ) ? result( 1, __( 'The keyphrase appears early in the text.', 'rustseo' ) ) : result( 0, __( 'The opening does not mention the keyphrase. Say what the page is about right away.', 'rustseo' ) );
		} },

		{ id: 'density', weight: 7, run( c ) {
			if ( ! c.phrase || c.words.length < 100 ) { return null; }
			const count = sentencesOf( c.text ).reduce( ( n, s ) => n + c.match.count( s ), 0 );
			const min = Math.max( 2, Math.round( c.words.length / 300 ) );
			const rate = count * c.match.stems.length / c.words.length * 100;
			const times = sprintf( _n( 'The keyphrase appears %d time.', 'The keyphrase appears %d times.', count, 'rustseo' ), count );
			if ( count < min ) { return result( count ? 0.5 : 0, times + ' ' + sprintf( __( 'Aim for at least %d in a text this long.', 'rustseo' ), min ) ); }
			return rate > 6 && count > min * 3 ? result( 0.2, times + ' ' + __( 'That reads as stuffing. Use other words for it here and there.', 'rustseo' ) ) : result( 1, times );
		} },

		{ id: 'spread', weight: 3, run( c ) {
			if ( ! c.phrase || c.words.length < 400 || c.sentences.length < 15 ) { return null; }
			const third = Math.ceil( c.sentences.length / 3 );
			// Single keyphrase words count here; people naturally shorten a topic as they go.
			const covered = [ 0, 1, 2 ].filter( ( i ) => c.sentences.slice( i * third, ( i + 1 ) * third ).some( ( s ) => stemsOf( s ).some( ( w ) => c.match.stems.includes( w ) ) ) ).length;
			return covered === 3 ? result( 1, __( 'The topic runs through the whole text.', 'rustseo' ) ) : result( 0.4, __( 'Part of the text drifts from the keyphrase. Check that it still belongs.', 'rustseo' ) );
		} },

		{ id: 'subheadings', weight: 4, run( c ) {
			const subs = c.headings.filter( ( h ) => h.level > 1 && h.level < 4 );
			if ( ! c.phrase || ! subs.length ) { return null; }
			const half = Math.ceil( c.match.stems.length / 2 );
			const hits = subs.filter( ( h ) => { const s = stemsOf( h.text ); return c.match.stems.filter( ( w ) => s.includes( w ) ).length >= half; } ).length;
			return hits ? result( 1, __( 'At least one subheading reflects the keyphrase.', 'rustseo' ) ) : result( 0.3, __( 'No subheading reflects the keyphrase.', 'rustseo' ) );
		} },

		{ id: 'slug', weight: 4, run( c ) {
			if ( ! c.phrase || ! c.paper.slug ) { return null; }
			const slug = stemsOf( c.paper.slug.replace( /-/g, ' ' ) );
			const hits = c.match.stems.filter( ( s ) => slug.includes( s ) ).length;
			return hits >= Math.min( 2, c.match.stems.length ) ? result( 1, __( 'The page address reflects the keyphrase.', 'rustseo' ) ) : result( 0.3, __( 'The page address does not include the keyphrase.', 'rustseo' ) );
		} },

		{ id: 'length', weight: 6, run( c ) {
			const n = c.words.length;
			const goal = c.paper.isTerm ? 30 : c.paper.cornerstone ? 900 : 300;
			const text = sprintf( _n( 'The text has %d word.', 'The text has %d words.', n, 'rustseo' ), n );
			if ( n >= goal ) { return result( 1, text ); }
			return result( Math.min( 0.6, n / goal * 0.8 ), text + ' ' + ( c.paper.isTerm
				? __( 'A sentence or two saying what belongs here helps.', 'rustseo' )
				: c.paper.cornerstone
				? __( 'A cornerstone page usually needs 900 or more to cover its topic.', 'rustseo' )
				: __( 'Under 300 is often too thin to rank, unless the page is a simple one like Contact.', 'rustseo' ) ) );
		} },

		{ id: 'internal', weight: 6, run( c ) {
			if ( c.paper.isTerm ) { return null; }
			const inside = c.links.filter( ( l ) => l.internal );
			if ( ! inside.length ) { return result( 0, __( 'No links to your own pages. Add at least one.', 'rustseo' ) ); }
			return result( 1, sprintf( _n( '%d link to your own pages.', '%d links to your own pages.', inside.length, 'rustseo' ), inside.length ) );
		} },

		{ id: 'outbound', weight: 2, run: ( c ) => c.paper.isTerm ? null : c.links.some( ( l ) => ! l.internal ) ? result( 1, __( 'Links out to another site.', 'rustseo' ) ) : result( 0.4, __( 'No links to other sites. A good source helps readers and backs up what you say.', 'rustseo' ) ) },

		{ id: 'competing', weight: 2, run( c ) {
			// A link named exactly after this page's topic tells search engines the answer is over there.
			const size = c.match.stems.length;
			const rival = c.phrase && c.anchors.find( ( a ) => c.match.count( a ) && stemsOf( a ).filter( ( w ) => ! STOP.has( w ) ).length <= size );
			return rival ? result( 0.3, sprintf( __( 'The link “%s” uses this page’s keyphrase to point somewhere else. Word it differently.', 'rustseo' ), rival ) ) : null;
		} },

		{ id: 'images', weight: 1, run: ( c ) => c.paper.isTerm || c.images.length || c.paper.image ? null : result( 0.3, __( 'No images on the page.', 'rustseo' ) ) },
		...[ 'missing', 'length', 'duplicate', 'stuffing', 'prefix' ].map( ( id ) => ( {
			id: 'alt-' + id, weight: id === 'missing' ? 4 : 1, run( c ) {
				const hits = c.alts.filter( ( issues ) => issues.includes( id ) ).length;
				if ( hits ) { return result( id === 'missing' ? 0.2 : 0.45, ALT_CHECKS[ id ].many( hits ) ); }
				return id === 'missing' && c.images.length ? result( 1, __( 'Every image has alt text.', 'rustseo' ) ) : null;
			},
		} ) ),

		{ id: 'h1', weight: 3, run: ( c ) => c.headings.some( ( h ) => h.level === 1 ) ? result( 0.2, __( 'The text contains a level 1 heading. The page title already is one, so use level 2.', 'rustseo' ) ) : null },

		{ id: 'duplicate', weight: 5, run: ( c ) => c.phrase && c.paper.duplicates && c.paper.duplicates.length
			? result( 0.2, sprintf( __( '“%s” already targets this keyphrase, so the two will compete.', 'rustseo' ), c.paper.duplicates[ 0 ].title ) ) : null },
	];

	/* ---------- Readability checks ---------- */

	const TRANSITIONS = /\b(above all|accordingly|additionally|after all|after that|afterward|afterwards|along with|also|alternatively|although|another|apart from|as a result|as long as|as soon as|as well as|at first|at last|at least|at the same time|basically|because|before|besides|by comparison|but|by contrast|consequently|conversely|despite|due to|earlier|equally|especially|even if|even so|even though|even when|eventually|finally|first|firstly|for example|for instance|for this reason|further|furthermore|generally|hence|however|if|in addition|in case|in detail|including|in particular|in conclusion|in contrast|in fact|in other words|in short|in summary|indeed|instead|later|lastly|likewise|mainly|meanwhile|moreover|most importantly|nevertheless|next|nonetheless|not only|notably|note that|of course|on the contrary|on the other hand|once|otherwise|overall|particularly|previously|provided that|rather|second|secondly|similarly|since|so that|so|soon|specifically|still|such as|that is|then|therefore|third|thirdly|though|thus|to sum up|unless|unlike|until|usually|when|whenever|whereas|wherever|whether|while|yet)\b/i;
	const IRREGULAR = 'been|born|bought|brought|built|caught|chosen|cut|done|drawn|driven|eaten|fed|felt|found|forgotten|given|grown|held|hidden|kept|known|laid|led|left|lost|made|meant|met|paid|put|read|run|said|seen|sent|set|shown|sold|spent|spoken|stolen|taken|taught|thought|thrown|told|understood|won|worn|written';
	const PASSIVE = new RegExp( `(?:\\b(?:am|is|are|was|were|be|been|being|gets?|got)|\\b(?:it|that|they|we|you)['’](?:s|re))\\s+(?:(?:\\w+ly|not|never|also|often|now|still|always|already|just|then|even|well)\\s+){0,2}(?:\\w{2,}ed|${ IRREGULAR })\\b`, 'i' );
	const NOT_PASSIVE = /(?:\b(?:is|are|was|were|be|been|being|am|gets?|got)|['’](?:s|re))\s+(?:\w+ly\s+|not\s+|now\s+|also\s+)?(?:tired|excited|interested|need|indeed|bed|shed|seed|feed|speed|hundred|married|worried|scared|pleased|bored|limited|advanced|related|located|supposed|used to|based|required|stuck|packed|detailed|dedicated|experienced|allowed to|done|excluded|red)\b/i;

	function syllables( word ) {
		word = word.replace( /[^a-z]/g, '' );
		if ( word.length <= 3 ) { return 1; }
		const m = word.replace( /(?:[^laeiouy]es|[^dt]ed|[^laeiouy]e)$/, ( s ) => s[ 0 ] ).replace( /^y/, '' ).match( /[aeiouy]{1,2}/g );
		return m ? m.length : 1;
	}

	function flesch( c ) {
		const words = wordsOf( c.body );
		return Math.max( 0, Math.min( 100, Math.round( 206.835 - 1.015 * ( words.length / c.sentences.length ) - 84.6 * ( words.reduce( ( n, w ) => n + syllables( w ), 0 ) / words.length ) ) ) );
	}

	const share = ( list, test ) => list.length ? list.filter( test ).length / list.length : 0;
	const percent = ( n ) => Math.round( n * 100 );

	const READ_CHECKS = [
		{ id: 'flesch', weight: 6, run( c ) {
			if ( ! c.english ) { return null; }
			const score = flesch( c );
			const label = score >= 80 ? __( 'very easy to read', 'rustseo' ) : score >= 60 ? __( 'easy to read', 'rustseo' ) : score >= 50 ? __( 'fairly hard to read', 'rustseo' ) : score >= 30 ? __( 'hard to read', 'rustseo' ) : __( 'very hard to read', 'rustseo' );
			const text = sprintf( __( 'Reading ease is %1$d out of 100: %2$s.', 'rustseo' ), score, label );
			return score >= 60 ? result( 1, text ) : result( score >= 45 ? 0.6 : 0.2, text + ' ' + __( 'Shorter words and sentences help.', 'rustseo' ) );
		} },

		{ id: 'sentences', weight: 7, run( c ) {
			const part = share( c.sentences, ( s ) => wordsOf( s ).length > 20 );
			const text = sprintf( __( '%d%% of sentences are longer than 20 words.', 'rustseo' ), percent( part ) );
			const max = c.paper.cornerstone ? 0.2 : 0.25; // Cornerstone pages are held to more.
			return part <= max ? result( 1, text ) : result( part <= max + 0.1 ? 0.5 : 0.1, text + ' ' + sprintf( __( 'Keep it under %d%%.', 'rustseo' ), percent( max ) ) );
		} },

		{ id: 'paragraphs', weight: 5, run( c ) {
			const long = c.paragraphs.filter( ( p ) => wordsOf( p ).length > 150 ).length;
			return long ? result( long > 2 ? 0.1 : 0.4, sprintf( _n( '%d paragraph is longer than 150 words. Break it up.', '%d paragraphs are longer than 150 words. Break them up.', long, 'rustseo' ), long ) ) : result( 1, __( 'Paragraphs are a comfortable length.', 'rustseo' ) );
		} },

		{ id: 'sections', weight: 5, run( c ) {
			if ( c.words.length < 300 ) { return null; }
			const long = c.html.split( /<h[2-6]\b[\s\S]*?<\/h[2-6]>/i ).filter( ( part ) => wordsOf( plain( part ) ).length > 350 ).length;
			if ( ! long ) { return result( 1, __( 'Subheadings break up the text well.', 'rustseo' ) ); }
			return result( c.headings.length ? 0.5 : 0.1, c.headings.length ? sprintf( _n( '%d section runs past 350 words without a subheading.', '%d sections run past 350 words without a subheading.', long, 'rustseo' ), long ) : __( 'A long text with no subheadings. Add some so people can scan it.', 'rustseo' ) );
		} },

		{ id: 'transitions', weight: 4, run( c ) {
			if ( ! c.english || c.sentences.length < 8 ) { return null; }
			const part = share( c.sentences, ( s ) => TRANSITIONS.test( s ) );
			const text = sprintf( __( '%d%% of sentences use linking words such as “because” or “for example”.', 'rustseo' ), percent( part ) );
			return part >= 0.2 ? result( 1, text ) : result( part >= 0.12 ? 0.6 : 0.3, text + ' ' + __( 'More would help the text flow.', 'rustseo' ) );
		} },

		{ id: 'passive', weight: 4, run( c ) {
			if ( ! c.english || c.sentences.length < 5 ) { return null; }
			const part = share( c.sentences, ( s ) => PASSIVE.test( s ) && ! NOT_PASSIVE.test( s ) );
			const text = sprintf( __( '%d%% of sentences are passive.', 'rustseo' ), percent( part ) );
			return part <= 0.12 ? result( 1, text ) : result( part <= 0.2 ? 0.6 : 0.2, text + ' ' + __( 'Say who does what where you can.', 'rustseo' ) );
		} },

		{ id: 'starts', weight: 3, run( c ) {
			let run = 1;
			let worst = 1;
			c.sentences.forEach( ( s, i ) => {
				const word = wordsOf( s )[ 0 ];
				run = i && word === wordsOf( c.sentences[ i - 1 ] )[ 0 ] ? run + 1 : 1;
				worst = Math.max( worst, run );
			} );
			return worst >= 3 ? result( 0.3, sprintf( __( '%d sentences in a row start with the same word.', 'rustseo' ), worst ) ) : result( 1, __( 'Sentences start in varied ways.', 'rustseo' ) );
		} },
	];

	/* ---------- Inclusive language ---------- */

	/**
	 * [ pattern, what to write instead ]. Matched as whole words, any case.
	 * Keep this to phrases with a clear alternative, and skip words that are
	 * usually innocent ("master bedroom", "wild", "tribe").
	 */
	const PHRASES = [
		[ 'mankind', 'humanity, people' ], [ 'man-?made', 'artificial, manufactured' ], [ 'manpower', 'staff, workforce' ], [ 'man[- ]hours', 'work hours' ],
		[ 'chairm[ae]n', 'chair, chairperson' ], [ 'policem[ae]n', 'police officer' ], [ 'firem[ae]n', 'firefighter' ], [ 'mailm[ae]n', 'mail carrier' ], [ 'salesm[ae]n', 'salesperson' ],
		[ 'businessm[ae]n', 'business person' ], [ 'stewardess(?:es)?', 'flight attendant' ], [ 'housewi(?:fe|ves)', 'homemaker' ],
		[ 'blacklist(?:s|ed|ing)?', 'blocklist, block' ], [ 'whitelist(?:s|ed|ing)?', 'allowlist, allow' ], [ 'master[/ -]slave', 'primary/replica' ], [ 'grandfathered(?: in)?', 'exempt, legacy' ],
		[ 'the homeless(?! (?:shelters?|camps?|encampments?|populations?|community|communities|people|persons?|m[ae]n|wom[ae]n|veterans?|services?|parking|access|toilets?)\\b)', 'people experiencing homelessness' ], [ 'the disabled(?! (?:shelters?|camps?|encampments?|populations?|community|communities|people|persons?|m[ae]n|wom[ae]n|veterans?|services?|parking|access|toilets?)\\b)', 'disabled people' ], [ 'handicapped', 'disabled, accessible' ], [ 'wheelchair[- ]bound|confined to a wheelchair', 'uses a wheelchair' ],
		[ 'crippled', 'disabled, damaged' ], [ 'special needs', 'disabled, access needs' ], [ 'able-bodied', 'non-disabled' ], [ 'suffers from', 'has, lives with' ], [ 'deaf and dumb|deaf-mute', 'deaf' ],
		[ 'the mentally ill', 'people with a mental illness' ], [ 'psycho', 'unpredictable, alarming' ], [ 'sanity check', 'quick check' ], [ 'commit(?:ted|s)? suicide', 'died by suicide' ],
		[ '(?:drug )?addicts?', 'person with an addiction' ], [ 'ex-con(?:vict)?s?', 'formerly incarcerated person' ],
		[ 'the elderly|elderly', 'older people' ], [ 'senile', 'with dementia' ],
		[ 'illegal (?:immigrant|alien)s?|illegals', 'undocumented immigrants' ], [ 'third[- ]world', 'low-income countries, or name the place' ],
		[ 'eskimos?', 'Inuit, Yupik, or the nation’s name' ], [ 'gypp?ed', 'cheated' ], [ 'indian givers?', 'someone who takes back a gift' ], [ 'low man on the totem pole', 'the most junior person' ], [ 'spirit animal', 'inspiration, favorite' ],
		[ 'sexual preferences?', 'sexual orientation' ], [ 'transgendered', 'transgender' ], [ 'opposite (?:sex|gender)', 'another gender' ],
	].map( ( [ pattern, instead ] ) => ( { test: new RegExp( `(?<![\\p{L}\\p{N}-])(?:${ pattern })(?![\\p{L}\\p{N}-])`, 'giu' ), instead } ) );

	/** @return {Array} [ { phrase, instead, count } ] in order of appearance. English only. */
	function inclusive( paper ) {
		if ( ! /^en/i.test( paper.locale || 'en' ) ) { return []; }
		const text = [ paper.title, paper.description, plain( paper.content ) ].filter( Boolean ).join( '\n' );
		return PHRASES.map( ( { test, instead } ) => {
			const found = [ ...text.matchAll( test ) ];
			return found.length ? { phrase: found[ 0 ][ 0 ], instead, count: found.length, at: found[ 0 ].index } : null;
		} ).filter( Boolean ).sort( ( a, b ) => a.at - b.at );
	}

	/* ---------- Running ---------- */

	const status = ( score ) => ( score >= 0.7 ? 'good' : score >= 0.4 ? 'ok' : 'poor' );
	/** Overall colour for a 0-100 score. Matches the thresholds used in PHP. */
	const grade = ( n ) => ( n === '' || n === null || n === undefined ? 'none' : n >= 70 ? 'good' : n >= 40 ? 'ok' : 'poor' );

	function run( checks, ctx ) {
		const items = [];
		let sum = 0;
		let weight = 0;
		for ( const check of checks ) {
			const r = check.run( ctx );
			if ( r ) {
				sum += r.score * check.weight;
				weight += check.weight;
				items.push( { id: check.id, status: status( r.score ), text: r.text, lost: ( 1 - r.score ) * check.weight } );
			}
		}
		items.sort( ( a, b ) => b.lost - a.lost ); // Biggest win first.
		return { score: weight ? Math.round( sum / weight * 100 ) : 0, items };
	}

	/** @return {Object} { seo, readability, extra, stats }: extra holds one result per additional keyphrase. */
	function analyze( paper ) {
		const ctx = read( paper );
		const seo = run( SEO_CHECKS, ctx );
		const enough = ctx.words.length >= 40 && ctx.sentences.length >= 2;
		const PER_PHRASE = [ // Related keyphrases only need to be covered somewhere.
			'title-phrase', 'description-phrase', 'intro', 'density', 'subheadings',
		];
		return {
			seo,
			readability: enough ? run( READ_CHECKS, ctx ) : { score: null, items: [] },
			extra: ctx.phrases.slice( 1, 6 ).map( ( phrase ) => ( { phrase, ...run( SEO_CHECKS.filter( ( c ) => PER_PHRASE.includes( c.id ) ), { ...ctx, phrase, match: matcher( phrase ) } ) } ) ),
			stats: { words: ctx.words.length, minutes: Math.max( 1, Math.round( ctx.words.length / 220 ) ), internal: ctx.links.filter( ( l ) => l.internal ).length, external: ctx.links.filter( ( l ) => ! l.internal ).length },
		};
	}

	return { analyze, inclusive, judgeAlts, ALT_CHECKS, PHRASES, SEO_CHECKS, READ_CHECKS, result, grade, plain, wordsOf, sentencesOf, stem, matcher, titleWidth, TITLE_MAX };
} );
