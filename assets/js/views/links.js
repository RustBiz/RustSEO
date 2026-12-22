/** Links: published pages nothing links to, with pages that could. */
( function ( wp ) {
	const { createElement: h, Fragment } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const { useApi, Notice, CopyButton } = window.RustSEO.ui;
	const { AuditButton } = window.RustSEO;

	function Links() {
		const [ data, error, reload ] = useApi( '/links/orphans' );
		if ( error ) { return h( Notice, { kind: 'poor' }, error ); }
		if ( ! data ) { return h( 'p', { className: 'rseo-loading' }, __( 'Loading…', 'rustseo' ) ); }
		if ( data.unread ) {
			return h( Fragment, null,
				h( 'h2', { className: 'rseo-lead' }, __( 'Find pages nothing links to', 'rustseo' ) ),
				h( 'p', null, sprintf( _n( '%d page has not been read yet. Check all pages first, so the list is right.', '%d pages have not been read yet. Check all pages first, so the list is right.', data.unread, 'rustseo' ), data.unread ) ),
				h( AuditButton, { main: true, onDone: reload } ) );
		}
		return h( Fragment, null,
			h( 'h2', { className: 'rseo-lead' }, data.total ? sprintf( _n( '%d page has no links to it', '%d pages have no links to them', data.total, 'rustseo' ), data.total ) : __( 'Every page has a link to it', 'rustseo' ) ),
			data.total > 0 && h( 'p', null, __( 'Visitors and search engines rarely find these. Add a link from one of the pages suggested. Links in menus and footers are not counted.', 'rustseo' ) ),
			h( 'ul', { className: 'rseo-rows' }, data.rows.map( ( row ) => h( 'li', { className: 'rseo-row', key: row.id },
				h( 'div', { className: 'rseo-row-top' }, h( 'div', null, h( 'strong', null, row.title ), h( 'p', { className: 'rseo-help' }, row.url ) ), h( CopyButton, { text: row.url } ) ),
				row.from.length > 0 && h( 'p', null, __( 'Could link from:', 'rustseo' ), ' ', row.from.map( ( f, i ) => h( Fragment, { key: f.id }, i > 0 && ', ', f.edit ? h( 'a', { href: f.edit }, f.title ) : f.title ) ) ) ) ) ),
			data.total > data.rows.length && h( 'p', { className: 'rseo-help' }, sprintf( __( 'Showing the newest %d.', 'rustseo' ), data.rows.length ) ) );
	}

	window.RustSEO.registerView( { id: 'links', label: __( 'Links', 'rustseo' ), order: 14, render: Links } );
} )( window.wp );
