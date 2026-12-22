/**
 * Tests for the content analysis. Run: node tests/analysis.js
 * TO ADD ONE: call check( 'what should be true', condition ).
 */
const a = require( '../assets/js/analysis.js' );
let failed = 0;
let passed = 0;
const check = ( name, ok, got ) => { ok ? passed++ : ( failed++, console.log( 'FAIL', name, got === undefined ? '' : JSON.stringify( got ) ) ); };
const seo = ( paper, id ) => ( a.analyze( { home: 'https://farm.test', locale: 'en-US', ...paper } ).seo.items.find( ( i ) => i.id === id ) || {} ).status;
const reads = ( content, id, more ) => ( a.analyze( { content, locale: 'en-US', ...more } ).readability.items.find( ( i ) => i.id === id ) || {} ).status;
const p = ( text, n = 1 ) => `<p>${ text }</p>`.repeat( n );

// Matching
check( 'word forms and order are free', a.matcher( 'gardening tips' ).count( 'Tips for your garden' ) === 1 );
check( 'quotes mean exact', a.matcher( '"red barn"' ).count( 'The red barn. Barn red.' ) === 1 );
check( 'odd words are safe', a.matcher( 'constructor' ).count( 'nothing here' ) === 0 );
check( 'tomatoes match tomato', a.stem( 'tomatoes' ) === a.stem( 'tomato' ) );
check( 'accents and other scripts work', a.matcher( 'café móvil' ).count( 'Un café móvil' ) === 1 && a.matcher( 'Кофе' ).count( 'Горячий кофе' ) === 1 );
check( 'abbreviations do not end sentences', a.sentencesOf( 'Dr. Smith left. He ran.' ).length === 2 );

// SEO
const hens = { focus: 'backyard hens', title: 'Backyard Hens for Beginners: A Guide', slug: 'backyard-hens', description: 'Backyard hens are easy to keep. '.repeat( 4 ), content: p( 'Backyard hens need water and a <a href="/coop">coop</a>.' ) };
check( 'title', seo( hens, 'title-phrase' ) === 'good' && seo( { ...hens, title: 'Something else' }, 'title-phrase' ) === 'poor' );
check( 'slug', seo( hens, 'slug' ) === 'good' && seo( { ...hens, slug: 'post-1' }, 'slug' ) === 'poor' );
check( 'intro', seo( hens, 'intro' ) === 'good' && seo( { ...hens, content: p( 'Nothing.' ) }, 'intro' ) === 'poor' );
check( 'internal and outbound links', seo( hens, 'internal' ) === 'good' && seo( { ...hens, content: '<a href="https://other.test">x</a>' }, 'outbound' ) === 'good' );
check( 'stuffing', seo( { ...hens, content: p( 'Backyard hens love backyard hens.', 60 ) }, 'density' ) === 'poor' );
check( 'rivals', seo( { ...hens, duplicates: [ { title: 'X' } ] }, 'duplicate' ) === 'poor' );
check( 'cornerstone needs more words', seo( { ...hens, content: p( 'word word word word word', 80 ) }, 'length' ) === 'good' && seo( { ...hens, cornerstone: true, content: p( 'word word word word word', 80 ) }, 'length' ) !== 'good' );
check( 'terms are not asked for links', seo( { isTerm: true, content: 'Hens.' }, 'internal' ) === undefined );
check( 'related keyphrases, five at most', a.analyze( { focus: 'a1,b,c,d,e,f,g,h' } ).extra.length === 5 );
check( 'an empty page does not crash', a.analyze( {} ).seo.score >= 0 && a.analyze( {} ).readability.score === null );

check( 'bracketed words count, shortcodes do not', a.wordsOf( a.plain( 'Eggs [the brown ones] here [gallery ids="1,2"] [x]' ) ).length === 5, a.plain( 'Eggs [the brown ones] here [gallery ids="1,2"] [x]' ) );
check( 'list markers split points', a.sentencesOf( '✔ Fresh eggs ✔ Fast delivery ✔ Fair prices' ).length === 3 );
check( 'a keyphrase of common words', seo( { ...hens, focus: 'how to' }, 'keyphrase' ) === 'poor' );
check( 'links that give the topic away', seo( { ...hens, content: p( '<a href="/x">Backyard hens</a>' ) }, 'competing' ) === 'poor' && seo( { ...hens, content: p( '<a href="/x">Feeding backyard hens in winter</a>' ) }, 'competing' ) === undefined );

// Alt text
const alts = ( ...list ) => a.judgeAlts( list.map( ( alt, key ) => ( { alt, key } ) ) );
check( 'missing', alts( '', null, '  ' ).every( ( i ) => i[ 0 ] === 'missing' ) );
check( 'length', alts( 'x'.repeat( 126 ) )[ 0 ].includes( 'length' ) && alts( 'hen' )[ 0 ].includes( 'length' ) );
check( 'repeated on different images', alts( 'A red hen', 'a red hen' ).every( ( i ) => i.includes( 'duplicate' ) ) );
check( 'the same picture twice is fine', ! a.judgeAlts( [ { alt: 'A red hen', key: 1 }, { alt: 'A red hen', key: 1 } ] )[ 0 ].length );
check( 'stuffed', alts( 'hens hens for sale hens cheap' )[ 0 ].includes( 'stuffing' ) );
check( 'filler', alts( 'Image of a barn' )[ 0 ].includes( 'prefix' ) && alts( 'IMG_2031.jpg' )[ 0 ].includes( 'prefix' ) );
check( 'good text passes', ! alts( 'Two brown hens eating corn beside a red barn' )[ 0 ].length );

// Readability
check( 'long sentences', reads( p( 'word '.repeat( 30 ) + 'end.', 5 ), 'sentences' ) === 'poor' && reads( p( 'The hens eat corn. They like it a lot. Then they sleep all night in the coop until morning.', 4 ), 'sentences' ) === 'good' );
check( 'passive voice', reads( p( 'The eggs were collected by Tom. The door was closed by Ann. The coop was built by Sam last year.', 4 ), 'passive' ) === 'poor' );
check( 'passive with a word between, and contractions', reads( p( 'The eggs are now trusted by all. It’s collected by Tom each day. The coop is also cleaned by Ann.', 4 ), 'passive' ) === 'poor' );
check( 'adjectives are not passive', reads( p( 'We are tired today. The hens are excited now. She got married in May last year.', 4 ), 'passive' ) === 'good' );
check( 'same openings', reads( p( 'Hens eat corn all day. Hens drink water often. Hens sleep at night in the warm coop.', 4 ), 'starts' ) === 'poor' );
check( 'English-only checks stay quiet elsewhere', reads( p( 'Las gallinas comen maíz todos los días. Beben agua fresca. Duermen de noche en el gallinero.', 5 ), 'flesch', { locale: 'es-ES' } ) === undefined );

// Inclusive language
const words = ( content, more ) => a.inclusive( { content, ...more } ).map( ( w ) => w.phrase.toLowerCase() );
check( 'finds phrases', words( 'We need manpower. The chairman spoke.' ).join() === 'manpower,chairman' );
check( 'whole words only', words( 'The bedridden psychology student in Manpowerville' ).length === 0, words( 'The bedridden psychology student in Manpowerville' ) );
check( 'service names are left alone', words( 'We run the homeless shelter.' ).length === 0 && words( 'We help the homeless find beds.' ).length === 1 );
check( 'English only', words( 'manpower', { locale: 'de-DE' } ).length === 0 );
check( 'every suggestion avoids the flagged list', a.PHRASES.every( ( x ) => a.inclusive( { content: x.instead } ).length === 0 ), a.PHRASES.filter( ( x ) => a.inclusive( { content: x.instead } ).length ).map( ( x ) => x.instead ) );

console.log( `${ passed } passed, ${ failed } failed` );
process.exit( failed ? 1 : 0 );
