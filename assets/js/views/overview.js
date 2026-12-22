/** Overview: what needs attention, worst first. */
( function ( wp ) {
	const { createElement: h } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const { useApi, Notice } = window.RustSEO.ui;
	const { AuditButton } = window.RustSEO;
	const GRADES = [ [ 'good', __( 'Good', 'rustseo' ) ], [ 'ok', __( 'Needs work', 'rustseo' ) ], [ 'poor', __( 'Poor', 'rustseo' ) ], [ 'none', __( 'Not checked', 'rustseo' ) ] ];

	/** One bar for the whole site, split by score. */
	function Scores( { data, onDone } ) {
		const total = data.counts.published;
		if ( ! total ) { return null; }
		return h( 'section', { className: 'rseo-box' },
			h( 'h3', null, __( 'How your pages score', 'rustseo' ) ),
			h( 'div', { className: 'rseo-split', 'aria-hidden': true }, GRADES.map( ( [ g ] ) => data.scores[ g ] > 0 && h( 'span', { key: g, className: g, style: { flexGrow: data.scores[ g ] } } ) ) ),
			h( 'ul', { className: 'rseo-legend' }, GRADES.map( ( [ g, label ] ) => h( 'li', { key: g, className: g }, h( 'a', { href: '#/content/' + ( g === 'none' ? 'unscored' : g ) }, label ), ' ', h( 'b', null, data.scores[ g ] ) ) ) ),
			h( AuditButton, { onDone } ) );
	}
	const cfg = window.rustseoAdmin;

	/** Shown until setup is finished or put aside. */
	function SetupPrompt() {
		const [ hide, setHide ] = wp.element.useState( cfg.setupDone );
		if ( hide || ! cfg.canManage ) { return null; }
		const skip = () => { window.RustSEO.ui.api( '/setup', {} ).then( () => { cfg.setupDone = true; setHide( true ); } ); };
		return h( 'section', { className: 'rseo-box' }, h( 'h3', null, __( 'Finish setting up', 'rustseo' ) ), h( 'p', { className: 'rseo-help' }, __( 'Four short steps: your site, your old SEO data, sharing and add-ons.', 'rustseo' ) ),
			h( 'p', { className: 'rseo-actions' }, h( 'a', { className: 'rseo-btn is-main', href: '#/setup' }, __( 'Set up', 'rustseo' ) ), h( 'button', { type: 'button', className: 'rseo-btn', onClick: skip }, __( 'Don’t show this again', 'rustseo' ) ) ) );
	}

	function Overview() {
		const [ data, error, reload ] = useApi( '/overview' );
		if ( error ) { return h( Notice, { kind: 'poor' }, error ); }
		if ( ! data ) { return h( 'p', { className: 'rseo-loading' }, __( 'Checking your site…', 'rustseo' ) ); }
		const todo = data.checks.filter( ( c ) => c.status !== 'good' );
		const done = data.checks.filter( ( c ) => c.status === 'good' );
		const c = data.counts;
		const facts = [
			[ c.published, __( 'published pages', 'rustseo' ) ],
			[ c.description, __( 'with a written description', 'rustseo' ) ],
			[ c.hidden, __( 'hidden from search', 'rustseo' ) ],
			...( data.unread ? [] : [ [ c.orphans, __( 'with no links to them', 'rustseo' ), '#/links' ] ] ),
			[ c.redirects, __( 'redirects', 'rustseo' ), '#/redirects' ],
			[ c.notfound, __( 'broken addresses logged', 'rustseo' ), '#/redirects/404' ],
		];
		return h( wp.element.Fragment, null,
			h( SetupPrompt ),
			h( 'h2', { className: 'rseo-lead' }, todo.length ? sprintf( _n( '%d thing to fix', '%d things to fix', todo.length, 'rustseo' ), todo.length ) : __( 'The basics are all in place.', 'rustseo' ) ),
			todo.length > 0 && h( 'ul', { className: 'rseo-checks' }, todo.map( ( t, i ) => h( 'li', { key: i, className: t.status === 'bad' ? 'poor' : 'ok' }, h( 'span', null, t.text ), t.link && h( 'a', { className: 'rseo-btn', href: t.link }, t.action ) ) ) ),
			h( Scores, { data, onDone: reload } ),
			h( 'dl', { className: 'rseo-facts' }, facts.map( ( [ n, label, link ] ) => h( 'div', { key: label }, h( 'dt', null, link ? h( 'a', { href: link }, label ) : label ), h( 'dd', null, n.toLocaleString() ) ) ) ),
			done.length > 0 && h( wp.element.Fragment, null, h( 'h3', null, __( 'Already right', 'rustseo' ) ), h( 'ul', { className: 'rseo-checks' }, done.map( ( t, i ) => h( 'li', { key: i, className: 'good' }, t.text ) ) ) ),
			cfg.sitemap && h( 'p', null, __( 'Your sitemap:', 'rustseo' ), ' ', h( 'a', { href: cfg.sitemap, target: '_blank', rel: 'noreferrer' }, cfg.sitemap ) ) );
	}

	window.RustSEO.registerView( { id: 'overview', label: __( 'Overview', 'rustseo' ), order: 10, render: Overview } );
} )( window.wp );
