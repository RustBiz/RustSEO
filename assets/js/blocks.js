/**
 * FAQ and How-to blocks. Names, icons and attributes are registered in PHP
 * (Modules/Blocks.php); this file only edits and saves them.
 *
 * Changing what save() prints breaks existing posts unless the old version is
 * added under `deprecated`.
 */
( function ( wp ) {
	'use strict';
	const { createElement: h, Fragment } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const { registerBlockType } = wp.blocks;
	const { useBlockProps, useInnerBlocksProps, InspectorControls, RichText, InnerBlocks } = wp.blockEditor;
	const { PanelBody, TextControl, TextareaControl } = wp.components;

	/* ---------- FAQ: a wrapper around WordPress's own Details block. ---------- */

	registerBlockType( 'rustseo/faq', {
		edit: () => h( 'div', useInnerBlocksProps( useBlockProps(), {
			allowedBlocks: [ 'core/details' ],
			template: [ [ 'core/details', {}, [ [ 'core/paragraph', { placeholder: __( 'Write the answer', 'rustseo' ) } ] ] ] ],
			renderAppender: InnerBlocks.ButtonBlockAppender,
		} ) ),
		save: () => h( 'div', useInnerBlocksProps.save( useBlockProps.save() ) ),
	} );

	/* ---------- How-to ---------- */

	const lines = ( text ) => ( text || '' ).split( '\n' ).map( ( s ) => s.trim() ).filter( Boolean );

	/** The parts above the steps. The same in the editor and on the page. */
	const Intro = ( { minutes, supplies } ) => h( Fragment, null,
		minutes > 0 && h( 'p', { className: 'rustseo-howto-time' }, sprintf( _n( 'Time needed: %d minute', 'Time needed: %d minutes', minutes, 'rustseo' ), minutes ) ),
		lines( supplies ).length > 0 && h( Fragment, null,
			h( 'p', { className: 'rustseo-howto-supplies' }, __( 'You will need:', 'rustseo' ) ),
			h( 'ul', null, lines( supplies ).map( ( s, i ) => h( 'li', { key: i }, s ) ) ) ) );

	registerBlockType( 'rustseo/howto', {
		edit( { attributes, setAttributes } ) {
			const steps = useInnerBlocksProps( {}, { allowedBlocks: [ 'rustseo/howto-step' ], template: [ [ 'rustseo/howto-step' ], [ 'rustseo/howto-step' ] ], renderAppender: InnerBlocks.ButtonBlockAppender } );
			return h( 'div', useBlockProps(),
				h( InspectorControls, null, h( PanelBody, { title: __( 'How-to details', 'rustseo' ) },
					h( TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true, label: __( 'What this explains', 'rustseo' ), help: __( 'For search engines. Empty uses the page title.', 'rustseo' ), value: attributes.name, onChange: ( name ) => setAttributes( { name } ) } ),
					h( TextControl, { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true, type: 'number', min: 0, label: __( 'Minutes needed', 'rustseo' ), value: attributes.minutes || '', onChange: ( v ) => setAttributes( { minutes: Math.max( 0, parseInt( v, 10 ) || 0 ) } ) } ),
					h( TextareaControl, { __nextHasNoMarginBottom: true, label: __( 'What you need, one per line', 'rustseo' ), value: attributes.supplies, onChange: ( supplies ) => setAttributes( { supplies } ) } ) ) ),
				h( Intro, attributes ),
				h( 'ol', steps ) );
		},
		save: ( { attributes } ) => h( 'div', useBlockProps.save(), h( Intro, attributes ), h( 'ol', useInnerBlocksProps.save() ) ),
	} );

	registerBlockType( 'rustseo/howto-step', {
		edit( { attributes, setAttributes } ) {
			const inner = useInnerBlocksProps( {}, { allowedBlocks: [ 'core/paragraph', 'core/image', 'core/list', 'core/video', 'core/gallery' ], template: [ [ 'core/paragraph', { placeholder: __( 'Explain the step', 'rustseo' ) } ] ] } );
			return h( 'li', useBlockProps(),
				h( RichText, { tagName: 'strong', className: 'rustseo-step-name', style: { display: 'block' }, allowedFormats: [], placeholder: __( 'Name this step', 'rustseo' ), value: attributes.title, onChange: ( title ) => setAttributes( { title } ) } ),
				h( 'div', inner ) );
		},
		save: ( { attributes } ) => h( 'li', useBlockProps.save(),
			h( RichText.Content, { tagName: 'strong', className: 'rustseo-step-name', value: attributes.title } ),
			h( 'div', useInnerBlocksProps.save() ) ),
	} );
} )( window.wp );
