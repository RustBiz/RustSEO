/** Locations block. PHP renders it; the editor shows the same output. */
( function ( wp ) {
	const h = wp.element.createElement;
	wp.blocks.registerBlockType( 'rustseo/locations', {
		edit: () => h( 'div', wp.blockEditor.useBlockProps(), h( 'div', { inert: 'true' }, h( wp.serverSideRender, { block: 'rustseo/locations' } ) ) ),
		save: () => null,
	} );
} )( window.wp );
