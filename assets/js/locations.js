/**
 * Locations block on the public site: filter by text, sort by distance.
 * The visitor's position stays in their browser.
 */
document.querySelectorAll( '.rustseo-locations' ).forEach( ( box ) => {
	const list = box.querySelector( 'ul' );
	const items = [ ...list.children ];
	const status = box.querySelector( '.rustseo-locations-status' );
	const button = box.querySelector( 'button' );
	const words = items.map( ( li ) => li.querySelector( 'address' ).textContent.toLowerCase() );

	box.querySelector( 'input' ).addEventListener( 'input', ( e ) => {
		const wanted = e.target.value.toLowerCase().split( /[\s,]+/ ).filter( Boolean );
		let shown = 0;
		items.forEach( ( li, i ) => { li.hidden = ! wanted.every( ( w ) => words[ i ].includes( w ) ); shown += ! li.hidden; } );
		status.textContent = shown ? '' : box.dataset.none;
	} );

	// Browsers only share a position with secure pages.
	if ( ! navigator.geolocation || ! window.isSecureContext || ! items.some( ( li ) => li.dataset.lat ) ) {
		return;
	}
	button.hidden = false;
	button.addEventListener( 'click', () => navigator.geolocation.getCurrentPosition( ( { coords } ) => {
		const rad = Math.PI / 180;
		const miles = /-(US|GB|LR|MM)\b/i.test( navigator.language );
		const distance = ( li ) => {
			if ( ! li.dataset.lat || ! li.dataset.lng ) { return Infinity; }
			const lat = li.dataset.lat * rad;
			const here = coords.latitude * rad;
			const a = Math.sin( ( lat - here ) / 2 ) ** 2 + Math.cos( here ) * Math.cos( lat ) * Math.sin( ( li.dataset.lng - coords.longitude ) * rad / 2 ) ** 2;
			return ( miles ? 3959 : 6371 ) * 2 * Math.asin( Math.sqrt( a ) );
		};
		items.map( ( li ) => [ distance( li ), li ] ).sort( ( a, b ) => a[ 0 ] - b[ 0 ] ).forEach( ( [ d, li ] ) => {
			const text = li.querySelector( '.rustseo-distance' );
			text.hidden = d === Infinity;
			text.textContent = box.dataset[ miles ? 'mi' : 'km' ].replace( '%s', d.toFixed( 1 ) );
			list.append( li );
		} );
		status.textContent = '';
	}, () => { status.textContent = box.dataset.denied; } ) );
} );
