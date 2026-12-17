/**
 * Orbitstem Accessibility — live page check (admin bar).
 */
( function () {
	'use strict';

	var D = window.oa11yLive;
	if ( ! D || ! window.OA11Y ) {
		return;
	}
	var OA11Y   = window.OA11Y;
	var T       = D.i18n;
	var issues  = [];
	var panel   = null;
	var filter  = 'all';
	var box     = null;
	var trigger = null;
	var ORDER   = { problem: 0, warning: 1, review: 2 };
	var member  = !! D.member;

	function el( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( 'class' === k ) {
				node.className = attrs[ k ];
			} else {
				node.setAttribute( k, attrs[ k ] );
			}
		} );
		if ( undefined !== text && null !== text ) {
			node.textContent = text;
		}
		return node;
	}

	function api( path, body ) {
		return window.fetch( D.rest + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': D.nonce },
			body: JSON.stringify( body ),
		} ).then( function ( r ) {
			if ( ! r.ok ) {
				throw new Error( 'HTTP ' + r.status );
			}
			return r.json();
		} );
	}

	/* ---------------------------------------------------------------
	 * Running the check
	 * ------------------------------------------------------------- */

	function serialize() {
		var all   = document.getElementsByTagName( '*' );
		var index = [];
		for ( var i = 0; i < all.length; i++ ) {
			all[ i ].setAttribute( 'data-oa11y-idx', String( i ) );
			index.push( all[ i ] );
		}
		var doctype = document.doctype ? '<!DOCTYPE ' + document.doctype.name + '>' : '';
		var html    = doctype + document.documentElement.outerHTML;
		for ( var j = 0; j < index.length; j++ ) {
			index[ j ].removeAttribute( 'data-oa11y-idx' );
		}
		return { html: html, index: index };
	}

	function run() {
		openPanel();
		setStatus( T.checking, true );
		// Let the panel paint before the heavier work.
		window.setTimeout( function () {
			var visual;
			try {
				visual = OA11Y.visual( window, { focus: true } );
			} catch ( e ) {
				visual = [];
			}
			var focusMeasured = !! visual.focusMeasured;
			var page          = serialize();
			api( 'check', {
				html: page.html,
				url: window.location.href,
				title: document.title,
				post_id: D.postId,
				save: !! D.canSave,
				member: member,
				visual: visual.map( function ( v ) {
					return { rule: v.rule, selector: v.selector, snippet: v.snippet, detail: v.detail };
				} ),
			} ).then( function ( res ) {
				issues = [];
				( res.issues || [] ).forEach( function ( i ) {
					i.el = '' !== i.ref && page.index[ +i.ref ] ? page.index[ +i.ref ] : safeQuery( i.selector );
					issues.push( i );
				} );
				visual.forEach( function ( v ) {
					v.fingerprint = '';
					v.ignored     = false;
					issues.push( v );
				} );
				issues = issues.filter( function ( i ) {
					return D.rules[ i.rule ];
				} );
				render( res.page_id, focusMeasured );
			} ).catch( function () {
				setStatus( T.failed, false );
			} );
		}, 30 );
	}

	function safeQuery( selector ) {
		if ( ! selector || 'html' === selector ) {
			return null;
		}
		try {
			return document.querySelector( selector );
		} catch ( e ) {
			return null;
		}
	}

	/* ---------------------------------------------------------------
	 * Panel
	 * ------------------------------------------------------------- */

	function openPanel() {
		if ( panel ) {
			panel.hidden = false;
			return;
		}
		panel = el( 'section', { id: 'oa11y-panel', 'data-oa11y-ui': '', 'aria-labelledby': 'oa11y-panel-title', tabindex: '-1' } );
		var head = el( 'div', { class: 'oa11y-p-head' } );
		head.appendChild( el( 'h2', { id: 'oa11y-panel-title' }, T.title ) );
		var close = el( 'button', { type: 'button', class: 'oa11y-p-close' } );
		close.appendChild( el( 'span', { 'aria-hidden': 'true' }, '×' ) );
		close.appendChild( el( 'span', { class: 'oa11y-sr' }, T.close ) );
		close.addEventListener( 'click', closePanel );
		head.appendChild( close );
		panel.appendChild( head );
		panel.appendChild( el( 'p', { class: 'oa11y-p-status', role: 'status', 'aria-live': 'polite' } ) );
		panel.appendChild( el( 'div', { class: 'oa11y-p-body' } ) );
		panel.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				closePanel();
			}
		} );
		document.body.appendChild( panel );
		panel.focus();
	}

	function closePanel() {
		if ( panel ) {
			panel.hidden = true;
		}
		clearBox();
		if ( trigger ) {
			trigger.focus();
		}
	}

	function setStatus( text, busy ) {
		var s = panel.querySelector( '.oa11y-p-status' );
		s.textContent = text;
		panel.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
	}

	function open( list ) {
		return list.filter( function ( i ) {
			return ! i.ignored;
		} );
	}

	function render( pageId, focusMeasured ) {
		var body = panel.querySelector( '.oa11y-p-body' );
		body.textContent = '';
		var live  = open( issues );
		var score = OA11Y.score( live.map( function ( i ) {
			return i.rule;
		} ), D.rules, true );
		var band  = score >= 90 ? 'good' : ( score >= 70 ? 'fair' : 'poor' );

		var summary = el( 'div', { class: 'oa11y-p-summary' } );
		var ring    = el( 'div', { class: 'oa11y-ring oa11y-ring--' + band } );
		ring.appendChild( el( 'span', { class: 'oa11y-ring__num' }, String( score ) ) );
		ring.appendChild( el( 'span', { class: 'oa11y-sr' }, ' ' + T.outOf ) );
		summary.appendChild( ring );
		var counts = { problem: 0, warning: 0, review: 0 };
		live.forEach( function ( i ) {
			counts[ D.rules[ i.rule ].type ]++;
		} );
		var tabs = el( 'div', { class: 'oa11y-p-filters', role: 'group', 'aria-label': T.title } );
		[ 'all', 'problem', 'warning', 'review' ].forEach( function ( key ) {
			var n   = 'all' === key ? live.length : counts[ key ];
			var btn = el( 'button', { type: 'button', class: 'oa11y-chip oa11y-chip--' + key, 'aria-pressed': filter === key ? 'true' : 'false' }, ( 'all' === key ? T.all : D.types[ key ] ) + ' (' + n + ')' );
			btn.addEventListener( 'click', function () {
				filter = key;
				render( pageId, focusMeasured );
				panel.querySelector( '.oa11y-chip--' + key ).focus();
			} );
			tabs.appendChild( btn );
		} );
		summary.appendChild( tabs );
		body.appendChild( summary );

		// Pages only logged-in people see (member, course, account pages) are
		// saved apart, so the logged-out site check does not overwrite them.
		if ( D.canSave ) {
			var view = el( 'p', { class: 'oa11y-p-member' } );
			var memberBox = el( 'input', { type: 'checkbox', id: 'oa11y-member' } );
			memberBox.checked = member;
			memberBox.addEventListener( 'change', function () {
				member = memberBox.checked;
				run();
			} );
			view.appendChild( memberBox );
			view.appendChild( el( 'label', { for: 'oa11y-member' }, T.member ) );
			view.appendChild( el( 'span', { class: 'oa11y-p-note' }, member ? T.memberOn : T.memberOff ) );
			body.appendChild( view );
		}

		if ( ! focusMeasured ) {
			body.appendChild( el( 'p', { class: 'oa11y-p-note' }, T.focusSkip ) );
		}

		var groups = {};
		live.forEach( function ( i ) {
			if ( 'all' !== filter && D.rules[ i.rule ].type !== filter ) {
				return;
			}
			( groups[ i.rule ] = groups[ i.rule ] || [] ).push( i );
		} );
		var ids = Object.keys( groups ).sort( function ( a, b ) {
			var ta = ORDER[ D.rules[ a ].type ];
			var tb = ORDER[ D.rules[ b ].type ];
			return ta !== tb ? ta - tb : D.rules[ b ].weight - D.rules[ a ].weight;
		} );

		if ( ! ids.length ) {
			body.appendChild( el( 'p', { class: 'oa11y-p-empty' }, T.none ) );
		}
		var list = el( 'ul', { class: 'oa11y-p-list' } );
		ids.forEach( function ( id ) {
			var rule = D.rules[ id ];
			var li   = el( 'li', { class: 'oa11y-rule oa11y-rule--' + rule.type } );
			var det  = el( 'details', { 'data-rule': id } );
			var sum  = el( 'summary' );
			sum.appendChild( el( 'span', { class: 'oa11y-badge oa11y-badge--' + rule.type }, D.types[ rule.type ] ) );
			sum.appendChild( el( 'span', { class: 'oa11y-rule__title' }, rule.title ) );
			sum.appendChild( el( 'span', { class: 'oa11y-rule__count' }, '×' + groups[ id ].length ) );
			det.appendChild( sum );
			var info = el( 'div', { class: 'oa11y-rule__info' } );
			var why  = el( 'p' );
			why.appendChild( el( 'strong', {}, T.why + ' ' ) );
			why.appendChild( document.createTextNode( rule.why ) );
			info.appendChild( why );
			var fix = el( 'p' );
			fix.appendChild( el( 'strong', {}, T.fix + ' ' ) );
			fix.appendChild( document.createTextNode( rule.fix ) );
			info.appendChild( fix );
			if ( rule.url ) {
				var more = el( 'a', { href: rule.url, target: '_blank', rel: 'noopener' }, T.wcag + ' ' + rule.wcag + ( rule.level ? ' (' + rule.level + ')' : '' ) );
				var p = el( 'p' );
				p.appendChild( more );
				info.appendChild( p );
			}
			det.appendChild( info );
			var items = el( 'ol', { class: 'oa11y-items' } );
			groups[ id ].forEach( function ( issue ) {
				items.appendChild( item( issue ) );
			} );
			det.appendChild( items );
			li.appendChild( det );
			list.appendChild( li );
		} );
		body.appendChild( list );

		if ( pageId ) {
			var saved = el( 'p', { class: 'oa11y-p-foot' }, T.saved + ' ' );
			saved.appendChild( el( 'a', { href: D.admin }, T.siteResult ) );
			body.appendChild( saved );
		}
		setStatus( T.done + ' ' + T.score + ': ' + score + ' ' + T.outOf + '.', false );

		if ( D.find ) {
			var match = issues.filter( function ( i ) {
				return i.fingerprint === D.find;
			} )[0];
			D.find = '';
			if ( match ) {
				var d = panel.querySelector( 'details[data-rule="' + match.rule + '"]' );
				if ( d ) {
					d.open = true;
				}
				show( match );
			}
		}
	}

	function item( issue ) {
		var li = el( 'li', { class: 'oa11y-item' } );
		if ( issue.detail ) {
			li.appendChild( el( 'p', { class: 'oa11y-item__detail' }, issue.detail ) );
		}
		if ( issue.snippet ) {
			li.appendChild( el( 'code', { class: 'oa11y-item__code' }, issue.snippet ) );
		}
		var actions = el( 'div', { class: 'oa11y-item__actions' } );
		if ( issue.el ) {
			var show_btn = el( 'button', { type: 'button', class: 'oa11y-btn' }, T.show );
			show_btn.addEventListener( 'click', function () {
				show( issue );
			} );
			actions.appendChild( show_btn );
		}
		if ( D.canIgnore && issue.fingerprint ) {
			var ign = el( 'button', { type: 'button', class: 'oa11y-btn oa11y-btn--quiet' }, T.ignore );
			ign.addEventListener( 'click', function () {
				ign.disabled = true;
				api( 'ignore', { fingerprint: issue.fingerprint, rule: issue.rule, scope: 'site', url: window.location.href, snippet: issue.snippet || '' } ).then( function () {
					issue.ignored = true;
					setStatus( T.ignored, false );
					render( 0, true );
				} ).catch( function () {
					ign.disabled = false;
					setStatus( T.failed, false );
				} );
			} );
			actions.appendChild( ign );
		}
		if ( actions.childNodes.length ) {
			li.appendChild( actions );
		}
		return li;
	}

	function clearBox() {
		if ( box ) {
			box.remove();
			box = null;
		}
	}

	function show( issue ) {
		clearBox();
		var target = issue.el;
		if ( ! target || ! target.getBoundingClientRect ) {
			return;
		}
		var rect = target.getBoundingClientRect();
		if ( rect.width < 1 && rect.height < 1 ) {
			setStatus( T.hiddenEl, false );
			return;
		}
		target.scrollIntoView( { block: 'center', inline: 'nearest' } );
		rect = target.getBoundingClientRect();
		box  = el( 'div', { class: 'oa11y-box oa11y-box--' + D.rules[ issue.rule ].type, 'data-oa11y-ui': '', 'aria-hidden': 'true' } );
		box.style.top    = rect.top + window.scrollY - 4 + 'px';
		box.style.left   = rect.left + window.scrollX - 4 + 'px';
		box.style.width  = rect.width + 8 + 'px';
		box.style.height = rect.height + 8 + 'px';
		document.body.appendChild( box );
		setStatus( T.shown, false );
	}

	/* ---------------------------------------------------------------
	 * Wiring
	 * ------------------------------------------------------------- */

	function init() {
		var link = document.querySelector( '#wp-admin-bar-oa11y-check > a' );
		var top  = document.querySelector( '#wp-admin-bar-oa11y > a' );
		[ link, top ].forEach( function ( a ) {
			if ( ! a ) {
				return;
			}
			a.setAttribute( 'role', 'button' );
			a.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				trigger = a;
				run();
			} );
		} );
		window.addEventListener( 'resize', clearBox );
		if ( D.auto ) {
			trigger = link;
			run();
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
