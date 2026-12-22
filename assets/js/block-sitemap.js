/**
 * Sitemap block. The list is made by PHP when the page is viewed.
 */
( function ( blocks, element, blockEditor, i18n ) {
	const h = element.createElement;
	blocks.registerBlockType( 'rustseo/sitemap', {
		edit: () => h( 'div', blockEditor.useBlockProps(), i18n.__( 'Sitemap: your pages, posts and other content are listed here.', 'rustseo' ) ),
		save: () => null,
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n );
