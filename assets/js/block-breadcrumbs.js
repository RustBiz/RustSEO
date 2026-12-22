/**
 * Breadcrumbs block. The real trail is rendered by PHP; the editor shows a sample.
 */
( function ( blocks, element, blockEditor, i18n ) {
	const h = element.createElement;
	blocks.registerBlockType( 'rustseo/breadcrumbs', {
		edit: () => h( 'div', blockEditor.useBlockProps(), i18n.__( 'Home › Section › This page', 'rustseo' ) ),
		save: () => null,
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n );
