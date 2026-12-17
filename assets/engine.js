/**
 * Orbitstem Accessibility — browser checks.
 *
 * Measures what only a browser can: real colours (contrast, links shown only
 * by colour), sizes (tap targets), keyboard focus visibility and tiny text.
 * Works on any same-origin window (the live page or a hidden frame), never
 * changes the page except a temporary style while focus is measured.
 *
 * Exposes window.OA11Y = { visual, cssPath, snippet, score, isOurs }.
 */
( function () {
	'use strict';

	var OA11Y = window.OA11Y || {};

	var SKIP = '#wpadminbar, [data-oa11y-ui], #query-monitor-main, #qm';

	function isOurs( el ) {
		return !! ( el && el.closest && el.closest( SKIP ) );
	}

	/* ---------------------------------------------------------------
	 * Selectors and snippets (same format as the PHP checker)
	 * ------------------------------------------------------------- */

	function cssEscape( win, value ) {
		return win.CSS && win.CSS.escape ? win.CSS.escape( value ) : value.replace( /[^\w-]/g, '\\$&' );
	}

	function cssPath( el ) {
		var doc   = el.ownerDocument;
		var win   = doc.defaultView || window;
		var parts = [];
		for ( var n = el; n && n.nodeType === 1; n = n.parentElement ) {
			var tag = n.tagName.toLowerCase();
			if ( 'html' === tag ) {
				break;
			}
			if ( n.id && /^[A-Za-z][\w-]*$/.test( n.id ) && 1 === doc.querySelectorAll( '#' + cssEscape( win, n.id ) ).length ) {
				parts.unshift( '#' + n.id );
				break;
			}
			if ( 'body' === tag ) {
				parts.unshift( 'body' );
				break;
			}
			var index = 1;
			for ( var s = n.previousElementSibling; s; s = s.previousElementSibling ) {
				if ( s.tagName === n.tagName ) {
					index++;
				}
			}
			parts.unshift( /^[a-z][a-z0-9-]*$/.test( tag ) ? tag + ':nth-of-type(' + index + ')' : '*' );
		}
		return parts.join( ' > ' );
	}

	function snippet( el ) {
		var html = ( el.outerHTML || '' ).replace( /\sdata-oa11y-idx="\d*"/g, '' ).replace( /[\s ​]+/g, ' ' ).trim();
		if ( html.length > 300 ) {
			var end = html.indexOf( '>' );
			html = ( end > -1 && end < 290 ? html.slice( 0, end + 1 ) : html.slice( 0, 290 ) ) + '…';
		}
		return html;
	}

	/* ---------------------------------------------------------------
	 * Colour maths
	 * ------------------------------------------------------------- */

	function parseColor( value ) {
		if ( ! value ) {
			return null;
		}
		var m = value.match( /rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:[\s,\/]+([\d.]+%?))?\s*\)/ );
		if ( m ) {
			var a = undefined === m[4] ? 1 : ( '%' === m[4].slice( -1 ) ? parseFloat( m[4] ) / 100 : parseFloat( m[4] ) );
			return [ +m[1], +m[2], +m[3], a ];
		}
		m = value.match( /color\(srgb\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)(?:\s*\/\s*([\d.]+))?\)/ );
		if ( m ) {
			return [ 255 * m[1], 255 * m[2], 255 * m[3], undefined === m[4] ? 1 : +m[4] ];
		}
		return null;
	}

	function blend( top, bottom ) {
		var a = top[3];
		return [ top[0] * a + bottom[0] * ( 1 - a ), top[1] * a + bottom[1] * ( 1 - a ), top[2] * a + bottom[2] * ( 1 - a ), 1 ];
	}

	function luminance( c ) {
		var l = [ 0, 1, 2 ].map( function ( i ) {
			var s = c[ i ] / 255;
			return s <= 0.04045 ? s / 12.92 : Math.pow( ( s + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * l[0] + 0.7152 * l[1] + 0.0722 * l[2];
	}

	function ratio( a, b ) {
		var la = luminance( a );
		var lb = luminance( b );
		return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
	}

	function hex( c ) {
		return '#' + c.slice( 0, 3 ).map( function ( v ) {
			var h = Math.round( v ).toString( 16 );
			return 1 === h.length ? '0' + h : h;
		} ).join( '' );
	}

	/* ---------------------------------------------------------------
	 * Visibility
	 * ------------------------------------------------------------- */

	function visible( win, el, style ) {
		style = style || win.getComputedStyle( el );
		if ( 'none' === style.display || 'hidden' === style.visibility || 'collapse' === style.visibility ) {
			return false;
		}
		var rect = el.getBoundingClientRect();
		if ( rect.width <= 1 || rect.height <= 1 ) {
			return false;
		}
		if ( 'hidden' === style.overflow && ( rect.width < 3 || rect.height < 3 ) ) {
			return false;
		}
		var clip = style.clip || '';
		if ( /rect\(\s*0(px)?[\s,]+0(px)?[\s,]+0(px)?[\s,]+0(px)?\s*\)/.test( clip ) || 'inset(50%)' === style.clipPath ) {
			return false;
		}
		// Moved far off screen (common "screen reader only" and hidden menus).
		var doc = el.ownerDocument;
		if ( rect.right < -50 || rect.bottom < -50 - ( win.scrollY || 0 ) || rect.left > Math.max( doc.documentElement.scrollWidth, win.innerWidth ) + 50 ) {
			return false;
		}
		return true;
	}

	function opacityChain( win, el ) {
		var o = 1;
		for ( var n = el; n && n.nodeType === 1; n = n.parentElement ) {
			o *= parseFloat( win.getComputedStyle( n ).opacity );
		}
		return o;
	}

	function ownText( el ) {
		var text = '';
		for ( var i = 0; i < el.childNodes.length; i++ ) {
			if ( 3 === el.childNodes[ i ].nodeType ) {
				text += el.childNodes[ i ].nodeValue;
			}
		}
		return text.replace( /[\s ​]+/g, ' ' ).trim();
	}

	/**
	 * Background behind an element: an opaque colour, or { image: el } when
	 * text sits on a picture or gradient.
	 */
	function background( win, el ) {
		var layers = [];
		for ( var n = el; n && n.nodeType === 1; n = n.parentElement ) {
			var s = win.getComputedStyle( n );
			if ( s.backgroundImage && 'none' !== s.backgroundImage ) {
				return { image: n };
			}
			var c = parseColor( s.backgroundColor );
			if ( c && c[3] > 0 ) {
				layers.push( c );
				if ( c[3] >= 1 ) {
					break;
				}
			}
		}
		var base = [ 255, 255, 255, 1 ];
		if ( ! layers.length || layers[ layers.length - 1 ][3] < 1 ) {
			// Canvas: html background if set, else white.
			var root = parseColor( win.getComputedStyle( el.ownerDocument.documentElement ).backgroundColor );
			if ( root && root[3] >= 1 ) {
				base = root;
			}
		} else {
			base = layers.pop();
		}
		for ( var i = layers.length - 1; i >= 0; i-- ) {
			base = blend( layers[ i ], base );
		}
		return { color: base };
	}

	/* ---------------------------------------------------------------
	 * Checks
	 * ------------------------------------------------------------- */

	function textElements( win, doc ) {
		var out = [];
		var all = doc.body ? doc.body.getElementsByTagName( '*' ) : [];
		for ( var i = 0; i < all.length && out.length < 6000; i++ ) {
			var el  = all[ i ];
			var tag = el.tagName.toLowerCase();
			if ( /^(script|style|noscript|template|svg|path|option|title|iframe|canvas|video|audio|img)$/.test( tag ) || el.closest( 'svg' ) ) {
				continue;
			}
			if ( ownText( el ).length < 1 || isOurs( el ) ) {
				continue;
			}
			out.push( el );
		}
		return out;
	}

	function checkContrast( win, doc, add ) {
		var images = [];
		textElements( win, doc ).forEach( function ( el ) {
			var s = win.getComputedStyle( el );
			if ( ! visible( win, el, s ) || el.closest( ':disabled, [aria-disabled="true"]' ) ) {
				return;
			}
			var fg = parseColor( s.color );
			if ( ! fg ) {
				return;
			}
			var opacity = opacityChain( win, el );
			if ( opacity < 0.1 ) {
				return;
			}
			var bg = background( win, el );
			if ( bg.image ) {
				if ( images.indexOf( bg.image ) < 0 && images.length < 30 ) {
					images.push( bg.image );
					add( 'text_over_image', el, '' );
				}
				return;
			}
			fg = [ fg[0], fg[1], fg[2], fg[3] * opacity ];
			if ( fg[3] < 1 ) {
				fg = blend( fg, bg.color );
			}
			var size  = parseFloat( s.fontSize );
			var bold  = parseInt( s.fontWeight, 10 ) >= 700;
			var large = size >= 24 || ( bold && size >= 18.66 );
			var need  = large ? 3 : 4.5;
			var r     = ratio( fg, bg.color );
			if ( r + 0.005 < need ) {
				add( 'contrast', el, r.toFixed( 2 ) + ':1 (' + hex( fg ) + ' on ' + hex( bg.color ) + ', needs ' + need + ':1)' );
			}
			if ( size < 12 && ownText( el ).length > 3 ) {
				add( 'text_small', el, Math.round( size * 10 ) / 10 + 'px' );
			}
		} );
	}

	/** Whether a link sits inside running text (a sentence), not alone. */
	function inSentence( win, el ) {
		var block = el.parentElement;
		while ( block && 'inline' === win.getComputedStyle( block ).display.split( ' ' )[0] ) {
			block = block.parentElement;
		}
		if ( ! block || ! /^(p|li|td|dd|blockquote|figcaption|span|div|label|small)$/i.test( block.tagName ) ) {
			return false;
		}
		var all  = ( block.textContent || '' ).replace( /\s+/g, ' ' ).trim();
		var mine = ( el.textContent || '' ).replace( /\s+/g, ' ' ).trim();
		return mine.length > 0 && all.length - mine.length > 15;
	}

	function checkLinkColor( win, doc, add ) {
		var links = doc.querySelectorAll( 'a[href]' );
		for ( var i = 0; i < links.length && i < 3000; i++ ) {
			var a = links[ i ];
			if ( isOurs( a ) ) {
				continue;
			}
			var s = win.getComputedStyle( a );
			if ( ! visible( win, a, s ) || ! inSentence( win, a ) ) {
				continue;
			}
			var decorated = /underline|overline|line-through/.test( s.textDecorationLine || s.textDecoration ) ||
				( 'none' !== s.borderBottomStyle && parseFloat( s.borderBottomWidth ) > 0 ) ||
				( s.backgroundImage && 'none' !== s.backgroundImage ) ||
				( s.boxShadow && 'none' !== s.boxShadow );
			if ( ! decorated ) {
				var child = a.querySelector( '*' );
				if ( child ) {
					var cs = win.getComputedStyle( child );
					decorated = /underline/.test( cs.textDecorationLine || '' );
				}
			}
			if ( decorated ) {
				continue;
			}
			var parent = a.parentElement;
			var ps     = win.getComputedStyle( parent );
			if ( Math.abs( parseInt( s.fontWeight, 10 ) - parseInt( ps.fontWeight, 10 ) ) >= 300 || s.fontStyle !== ps.fontStyle ) {
				continue; // Bold or italic links stand out without colour.
			}
			var lc = parseColor( s.color );
			var tc = parseColor( ps.color );
			if ( ! lc || ! tc ) {
				continue;
			}
			var r = ratio( lc, tc );
			if ( r < 3 ) {
				add( 'link_color_only', a, r.toFixed( 2 ) + ':1 against the text around it (needs 3:1 or an underline)' );
			}
		}
	}

	var TARGETS = 'a[href], button, input:not([type="hidden"]), select, textarea, summary, [role="button"], [role="link"], [role="checkbox"], [role="radio"], [role="tab"], [role="switch"], [role="menuitem"], [tabindex]:not([tabindex="-1"])';

	function checkTargets( win, doc, add ) {
		var list = [];
		var els  = doc.querySelectorAll( TARGETS );
		for ( var i = 0; i < els.length && list.length < 2000; i++ ) {
			var el = els[ i ];
			if ( isOurs( el ) ) {
				continue;
			}
			var s = win.getComputedStyle( el );
			if ( ! visible( win, el, s ) || el.disabled ) {
				continue;
			}
			var r = el.getBoundingClientRect();
			list.push( { el: el, r: r, s: s, small: r.width < 23.5 || r.height < 23.5 } );
		}
		list.forEach( function ( t ) {
			if ( ! t.small ) {
				return;
			}
			var el   = t.el;
			var type = ( el.getAttribute( 'type' ) || '' ).toLowerCase();
			// Exceptions: links inside sentences; unstyled browser controls.
			if ( 'a' === el.tagName.toLowerCase() && inSentence( win, el ) ) {
				return;
			}
			if ( ( 'checkbox' === type || 'radio' === type ) && 'none' !== t.s.appearance ) {
				return;
			}
			// Spacing exception: a 24px circle centred on the target touches nothing else.
			var cx = t.r.left + t.r.width / 2;
			var cy = t.r.top + t.r.height / 2;
			var clash = list.some( function ( o ) {
				if ( o === t || o.el.contains( el ) || el.contains( o.el ) ) {
					return false;
				}
				if ( o.small ) {
					var ox = o.r.left + o.r.width / 2;
					var oy = o.r.top + o.r.height / 2;
					return Math.hypot( cx - ox, cy - oy ) < 24;
				}
				var dx = Math.max( o.r.left - cx, 0, cx - o.r.right );
				var dy = Math.max( o.r.top - cy, 0, cy - o.r.bottom );
				return Math.hypot( dx, dy ) < 12;
			} );
			if ( clash ) {
				add( 'target_small', el, Math.round( t.r.width ) + ' × ' + Math.round( t.r.height ) + ' px' );
			}
		} );
	}

	var FOCUS_PROPS = [ 'outlineStyle', 'outlineWidth', 'outlineColor', 'boxShadow', 'backgroundColor', 'color', 'borderTopColor', 'borderBottomColor', 'borderBottomWidth', 'textDecorationLine', 'transform', 'opacity', 'filter' ];

	function snapshot( win, el ) {
		var s   = win.getComputedStyle( el );
		var out = FOCUS_PROPS.map( function ( p ) {
			return s[ p ];
		} );
		var before = win.getComputedStyle( el, '::before' );
		var after  = win.getComputedStyle( el, '::after' );
		out.push( before.content + before.backgroundColor + before.opacity + before.transform, after.content + after.backgroundColor + after.opacity + after.transform + after.width );
		var parent = el.parentElement;
		if ( parent ) {
			var ps = win.getComputedStyle( parent );
			out.push( ps.outlineStyle + ps.boxShadow + ps.backgroundColor + ps.borderTopColor );
		}
		var child = el.firstElementChild;
		if ( child ) {
			var cs = win.getComputedStyle( child );
			out.push( cs.outlineStyle + cs.boxShadow + cs.backgroundColor + cs.color + cs.textDecorationLine + cs.borderBottomColor );
		}
		return out.join( '|' );
	}

	function checkFocus( win, doc, add ) {
		var els = doc.querySelectorAll( 'a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), summary, [tabindex="0"]' );
		if ( ! els.length ) {
			return;
		}
		var freeze = doc.createElement( 'style' );
		freeze.setAttribute( 'data-oa11y-ui', '' );
		freeze.textContent = '*,*::before,*::after{transition:none!important;animation:none!important}';
		( doc.head || doc.documentElement ).appendChild( freeze );
		var previous = doc.activeElement;
		var topPrev  = window.document.activeElement;
		var x        = win.scrollX;
		var y        = win.scrollY;
		var checked  = 0;
		var seen     = {};
		var usable   = true;
		try {
			for ( var i = 0; i < els.length && checked < 150; i++ ) {
				var el = els[ i ];
				if ( isOurs( el ) || ! visible( win, el ) ) {
					continue;
				}
				// One check per look: same tag and classes behave the same.
				var key = el.tagName + '.' + ( el.getAttribute( 'class' ) || '' ) + '.' + ( el.parentElement ? el.parentElement.getAttribute( 'class' ) : '' );
				if ( seen[ key ] ) {
					continue;
				}
				seen[ key ] = true;
				var before = snapshot( win, el );
				try {
					el.focus( { preventScroll: true, focusVisible: true } );
				} catch ( e ) {
					el.focus();
				}
				if ( doc.activeElement !== el ) {
					continue;
				}
				var fv = true;
				try {
					fv = el.matches( ':focus-visible' );
				} catch ( e ) {
					fv = true;
				}
				if ( ! fv ) {
					// The browser is in "mouse" mode: focus styles for keyboards cannot be measured now.
					usable = false;
					el.blur();
					break;
				}
				var after = snapshot( win, el );
				el.blur();
				checked++;
				if ( before === after ) {
					add( 'focus_not_visible', el, '' );
				}
			}
		} finally {
			freeze.remove();
			if ( previous && previous.focus && previous !== doc.body ) {
				try {
					previous.focus( { preventScroll: true } );
				} catch ( e ) {}
			}
			if ( topPrev && topPrev !== window.document.body && topPrev.focus && win !== window ) {
				try {
					topPrev.focus( { preventScroll: true } );
				} catch ( e ) {}
			}
			win.scrollTo( x, y );
		}
		return usable;
	}

	/*
	 * Password fields whose paste is cancelled by a script (WCAG 3.3.8).
	 * Inline onpaste="" is found by the server check, so it is skipped here.
	 * An empty test paste is sent; nothing is typed into the field.
	 */
	function checkPaste( win, doc, add ) {
		var fields = Array.prototype.slice.call( doc.querySelectorAll( 'input[type="password"], input[autocomplete="one-time-code"]' ) ).slice( 0, 20 );
		fields.forEach( function ( el ) {
			if ( isOurs( el ) || el.hasAttribute( 'onpaste' ) || el.disabled || ! visible( win, el, win.getComputedStyle( el ) ) ) {
				return;
			}
			var ev;
			try {
				ev = new win.ClipboardEvent( 'paste', { bubbles: true, cancelable: true, clipboardData: new win.DataTransfer() } );
			} catch ( e ) {
				ev = new win.Event( 'paste', { bubbles: true, cancelable: true } );
			}
			var before = el.value;
			try {
				el.dispatchEvent( ev );
			} catch ( e ) {
				return;
			}
			if ( el.value !== before ) {
				el.value = before;
			}
			if ( ev.defaultPrevented ) {
				add( 'paste_blocked_script', el, '' );
			}
		} );
	}

	/**
	 * Runs every browser check on a window.
	 *
	 * @param {Window} win     Window (same origin).
	 * @param {Object} options { focus: bool }.
	 * @return {Array} Issues: { rule, selector, snippet, detail, el }.
	 */
	function visual( win, options ) {
		options = options || {};
		win     = win || window;
		var doc    = win.document;
		var issues = [];
		var seen   = typeof Map === 'function' ? new Map() : null;
		var counts = {};
		function add( rule, el, detail ) {
			counts[ rule ] = ( counts[ rule ] || 0 ) + 1;
			if ( counts[ rule ] > 300 ) {
				return;
			}
			if ( seen ) {
				var key = rule;
				if ( ! seen.has( el ) ) {
					seen.set( el, {} );
				}
				if ( seen.get( el )[ key ] ) {
					return;
				}
				seen.get( el )[ key ] = true;
			}
			issues.push( { rule: rule, selector: cssPath( el ), snippet: snippet( el ), detail: detail || '', el: el } );
		}
		checkContrast( win, doc, add );
		checkLinkColor( win, doc, add );
		checkTargets( win, doc, add );
		checkPaste( win, doc, add );
		var focusMeasured = false;
		if ( false !== options.focus ) {
			focusMeasured = checkFocus( win, doc, add );
		}
		issues.focusMeasured = !! focusMeasured;
		return issues;
	}

	/**
	 * Score (same maths as Score::calculate in PHP).
	 *
	 * @param {Array}  ruleIds Rule ids of open issues.
	 * @param {Object} rules   Rule data (weight, type, source).
	 * @param {bool}   withVisual Include browser rules in the pool.
	 * @return {number}
	 */
	function score( ruleIds, rules, withVisual ) {
		var found = {};
		ruleIds.forEach( function ( id ) {
			found[ id ] = true;
		} );
		var total = 0;
		var lost  = 0;
		Object.keys( rules ).forEach( function ( id ) {
			var r = rules[ id ];
			if ( r.weight <= 0 || 'review' === r.type || ( ! withVisual && 'visual' === r.source && ! found[ id ] ) ) {
				return;
			}
			total += r.weight;
			if ( found[ id ] ) {
				lost += 'problem' === r.type ? r.weight : r.weight / 2;
			}
		} );
		return total ? Math.max( 0, Math.min( 100, Math.round( 100 * ( total - lost ) / total ) ) ) : 100;
	}

	OA11Y.visual   = visual;
	OA11Y.cssPath  = cssPath;
	OA11Y.snippet  = snippet;
	OA11Y.score    = score;
	OA11Y.isOurs   = isOurs;
	OA11Y.ratio    = function ( a, b ) {
		return ratio( parseColor( a ), parseColor( b ) );
	};
	window.OA11Y = OA11Y;
}() );
