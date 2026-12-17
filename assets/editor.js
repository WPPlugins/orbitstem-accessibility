/**
 * Orbitstem Accessibility — block editor checks (plain ES5, no build step).
 */
( function ( wp ) {
	'use strict';

	var D = window.oa11yEditor;
	if ( ! wp || ! wp.plugins || ! D ) {
		return;
	}
	var el        = wp.element.createElement;
	var Fragment  = wp.element.Fragment;
	var useState  = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef    = wp.element.useRef;
	var useSelect = wp.data.useSelect;
	var C         = wp.components;
	var T         = D.i18n;
	var editorNs  = wp.editor && wp.editor.PluginSidebar ? wp.editor : ( wp.editPost || {} );
	var Sidebar   = editorNs.PluginSidebar;
	var MenuItem  = editorNs.PluginSidebarMoreMenuItem;
	var PrePub    = editorNs.PluginPrePublishPanel || ( wp.editPost && wp.editPost.PluginPrePublishPanel );
	var NAME      = 'oa11y-sidebar';
	var ORDER     = { problem: 0, warning: 1, review: 2 };

	if ( ! Sidebar ) {
		return;
	}

	function fmt( text, n ) {
		return text.replace( '%d', String( n ) );
	}

	function flatten( blocks, out ) {
		( blocks || [] ).forEach( function ( b ) {
			out.push( b );
			flatten( b.innerBlocks, out );
		} );
		return out;
	}

	/** Finds the block an issue belongs to, by an address or text from its HTML. */
	function findBlock( issue ) {
		var snippet = issue.snippet || '';
		var m       = snippet.match( /\s(?:src|href|id)="([^"]{4,})"/ );
		var token   = m ? m[1] : '';
		if ( ! token ) {
			var text = snippet.replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).trim();
			token    = text.length >= 6 ? text.slice( 0, 30 ) : '';
		}
		if ( ! token ) {
			return null;
		}
		var blocks = flatten( wp.data.select( 'core/block-editor' ).getBlocks(), [] );
		for ( var i = blocks.length - 1; i >= 0; i-- ) {
			var html = '';
			try {
				html = wp.blocks.getBlockContent( blocks[ i ] );
			} catch ( e ) {
				html = '';
			}
			if ( html && html.indexOf( token ) > -1 ) {
				return blocks[ i ].clientId;
			}
		}
		return null;
	}

	function openSidebar() {
		var target = 'orbitstem-a11y/' + NAME;
		try {
			if ( wp.data.dispatch( 'core/interface' ) ) {
				wp.data.dispatch( 'core/interface' ).enableComplementaryArea( 'core', target );
				return;
			}
		} catch ( e ) {}
		try {
			wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar( target );
		} catch ( e ) {}
	}

	/** Runs the check when the content settles. */
	function useChecks() {
		var data = useSelect( function ( select ) {
			var ed = select( 'core/editor' );
			return { content: ed.getEditedPostContent(), postId: ed.getCurrentPostId() };
		}, [] );
		var state    = useState( { loading: true, issues: [], score: null, error: false } );
		var result   = state[0];
		var setState = state[1];
		var timer    = useRef( null );
		var seq      = useRef( 0 );

		useEffect( function () {
			window.clearTimeout( timer.current );
			timer.current = window.setTimeout( function () {
				var mine = ++seq.current;
				setState( function ( s ) {
					return { loading: true, issues: s.issues, score: s.score, error: false };
				} );
				wp.apiFetch( {
					path: '/orbitstem-a11y/v1/content',
					method: 'POST',
					data: { post_id: data.postId, content: data.content },
				} ).then( function ( res ) {
					if ( mine === seq.current ) {
						setState( { loading: false, issues: res.issues || [], score: res.score, error: false } );
					}
				} ).catch( function () {
					if ( mine === seq.current ) {
						setState( { loading: false, issues: [], score: null, error: true } );
					}
				} );
			}, 1200 );
			return function () {
				window.clearTimeout( timer.current );
			};
		}, [ data.content, data.postId ] );
		return result;
	}

	function counts( issues ) {
		var c = { problem: 0, warning: 0, review: 0 };
		issues.forEach( function ( i ) {
			var r = D.rules[ i.rule ];
			if ( r && ! i.autofixed ) {
				c[ r.type ]++;
			}
		} );
		return c;
	}

	function IssueItem( props ) {
		var issue = props.issue;
		return el( 'li', { className: 'oa11y-ed-item' },
			issue.detail ? el( 'p', { className: 'oa11y-ed-detail' }, issue.detail ) : null,
			issue.snippet ? el( 'code', { className: 'oa11y-ed-code' }, issue.snippet ) : null,
			issue.autofixed ? el( 'p', { className: 'oa11y-ed-fixed' }, T.autofixed ) : null,
			el( C.Button, {
				variant: 'secondary',
				size: 'small',
				onClick: function () {
					var id = findBlock( issue );
					if ( id ) {
						wp.data.dispatch( 'core/block-editor' ).selectBlock( id );
					}
				},
			}, T.select )
		);
	}

	function Panel( props ) {
		var r      = props.result;
		var groups = {};
		r.issues.forEach( function ( i ) {
			if ( D.rules[ i.rule ] ) {
				( groups[ i.rule ] = groups[ i.rule ] || [] ).push( i );
			}
		} );
		var ids = Object.keys( groups ).sort( function ( a, b ) {
			return ORDER[ D.rules[ a ].type ] - ORDER[ D.rules[ b ].type ] || D.rules[ b ].weight - D.rules[ a ].weight;
		} );
		var band = null === r.score ? 'none' : ( r.score >= 90 ? 'good' : ( r.score >= 70 ? 'fair' : 'poor' ) );
		return el( Fragment, null,
			el( C.PanelBody, { className: 'oa11y-ed-summary' },
				el( 'div', { className: 'oa11y-ed-score oa11y-ed-score--' + band },
					el( 'span', { className: 'oa11y-ed-score__num' }, null === r.score ? '–' : String( r.score ) ),
					el( 'span', null, T.score, el( 'span', { className: 'screen-reader-text' }, ' ' + T.outOf ) )
				),
				el( 'p', { role: 'status', className: 'oa11y-ed-status' }, r.loading ? T.checking : ( r.error ? T.failed : '' ) ),
				! r.loading && ! r.error && ! ids.length ? el( 'p', { className: 'oa11y-ed-ok' }, T.none ) : null,
				el( 'p', { className: 'oa11y-ed-note' }, T.note )
			),
			ids.map( function ( id ) {
				var rule = D.rules[ id ];
				return el( C.PanelBody, {
					key: id,
					initialOpen: false,
					className: 'oa11y-ed-rule oa11y-ed-rule--' + rule.type,
					title: D.types[ rule.type ] + ': ' + rule.title + ' (' + groups[ id ].length + ')',
				},
					el( 'p', null, el( 'strong', null, T.why + ' ' ), rule.why ),
					el( 'p', null, el( 'strong', null, T.fix + ' ' ), rule.fix ),
					rule.url ? el( 'p', null, el( C.ExternalLink, { href: rule.url }, 'WCAG ' + rule.wcag + ( rule.level ? ' (' + rule.level + ')' : '' ) ) ) : null,
					el( 'ul', { className: 'oa11y-ed-items' }, groups[ id ].map( function ( issue, n ) {
						return el( IssueItem, { key: n, issue: issue } );
					} ) )
				);
			} )
		);
	}

	function Root() {
		var result = useChecks();
		var c      = counts( result.issues );
		var label  = T.title + ( c.problem ? ' (' + c.problem + ')' : '' );
		return el( Fragment, null,
			MenuItem ? el( MenuItem, { target: NAME, icon: 'universal-access-alt' }, T.title ) : null,
			el( Sidebar, { name: NAME, title: label, icon: 'universal-access-alt' }, el( Panel, { result: result } ) ),
			PrePub ? el( PrePub, { title: T.title, initialOpen: c.problem > 0, icon: 'universal-access-alt' },
				el( 'p', null, c.problem ? fmt( T.prepub, c.problem ) : T.prepubOk ),
				c.problem ? el( C.Button, { variant: 'secondary', onClick: openSidebar }, T.open ) : null
			) : null
		);
	}

	wp.plugins.registerPlugin( 'orbitstem-a11y', { render: Root, icon: 'universal-access-alt' } );
}( window.wp ) );
