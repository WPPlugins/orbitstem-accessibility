/**
 * Orbitstem Accessibility — visitor toolbar.
 */
( function () {
	'use strict';

	var D    = window.oa11yToolbar || { key: 'oa11yPrefs', i18n: {} };
	var root = document.getElementById( 'oa11y-toolbar' );
	if ( ! root ) {
		return;
	}
	var html   = document.documentElement;
	var toggle = root.querySelector( '.oa11y-tb__toggle' );
	var panel  = root.querySelector( '.oa11y-tb__panel' );
	var status = root.querySelector( '.oa11y-tb__status' );
	var guide  = document.querySelector( '.oa11y-guide' );
	var SIZES  = [ 100, 115, 130, 150, 175 ];
	var prefs  = load();

	function load() {
		try {
			var p = JSON.parse( window.localStorage.getItem( D.key ) || '{}' );
			return p && 'object' === typeof p ? p : {};
		} catch ( e ) {
			return {};
		}
	}

	function save() {
		try {
			window.localStorage.setItem( D.key, JSON.stringify( prefs ) );
		} catch ( e ) {}
	}

	function apply() {
		var classes = html.className.split( /\s+/ ).filter( function ( c ) {
			return c && 0 !== c.indexOf( 'oa11y-t-' );
		} );
		Object.keys( prefs ).forEach( function ( k ) {
			if ( 'rem' === k ) {
				return;
			}
			if ( true === prefs[ k ] ) {
				classes.push( 'oa11y-t-' + k );
			} else if ( 'number' === typeof prefs[ k ] && prefs[ k ] > 0 ) {
				classes.push( 'oa11y-t-' + k + '-' + prefs[ k ] );
			}
		} );
		html.className = classes.join( ' ' );
		textSize();

		root.querySelectorAll( '[data-oa11y-pref]' ).forEach( function ( b ) {
			b.setAttribute( 'aria-pressed', prefs[ b.getAttribute( 'data-oa11y-pref' ) ] ? 'true' : 'false' );
		} );
		var out = root.querySelector( '.oa11y-tb__value' );
		if ( out ) {
			out.textContent = SIZES[ prefs.size || 0 ] + '%';
			root.querySelector( '[data-oa11y-size="-1"]' ).disabled = ! prefs.size;
			root.querySelector( '[data-oa11y-size="1"]' ).disabled  = ( prefs.size || 0 ) >= SIZES.length - 1;
		}
		if ( guide ) {
			guide.hidden = ! prefs.guide;
		}
		if ( prefs.motion ) {
			document.querySelectorAll( 'video[autoplay]' ).forEach( function ( v ) {
				try {
					v.pause();
				} catch ( e ) {}
			} );
		}
	}

	/*
	 * Bigger text. The best way is a larger root font size: the page reflows
	 * and nothing is cut off. That only works when the theme sizes its text
	 * in rem/em/%, so it is measured on this site's own paragraphs; themes
	 * that use fixed pixel sizes get CSS zoom instead.
	 */
	function fontSize( el ) {
		return parseFloat( window.getComputedStyle( el ).fontSize ) || 0;
	}

	function remWorks() {
		var els = Array.prototype.slice.call( document.querySelectorAll( 'main p, article p, .entry-content p, body p' ) ).filter( function ( el ) {
			return ! root.contains( el ) && el.textContent.trim().length > 20;
		} ).slice( 0, 5 );
		if ( ! els.length ) {
			els = [ document.body ];
		}
		var base   = fontSize( html );
		var before = els.map( fontSize );
		html.style.setProperty( 'font-size', ( base * 2 ) + 'px', 'important' );
		var grew = els.filter( function ( el, i ) {
			return fontSize( el ) > before[ i ] * 1.3;
		} ).length;
		html.style.removeProperty( 'font-size' );
		return grew * 2 >= els.length ? base : 0;
	}

	function textSize() {
		html.style.removeProperty( 'font-size' );
		if ( ! prefs.size ) {
			if ( prefs.rem ) {
				delete prefs.rem;
				save();
			}
			return;
		}
		var base = remWorks();
		if ( base ) {
			html.classList.add( 'oa11y-t-rem' );
			html.style.setProperty( 'font-size', ( base * SIZES[ prefs.size ] / 100 ) + 'px', 'important' );
		} else {
			html.classList.remove( 'oa11y-t-rem' );
		}
		if ( ( prefs.rem || 0 ) !== base ) {
			if ( base ) {
				prefs.rem = base;
			} else {
				delete prefs.rem;
			}
			save();
		}
	}

	function moveGuide( y ) {
		if ( guide && prefs.guide ) {
			guide.style.top = Math.round( y ) - 6 + 'px';
		}
	}

	function setOpen( open ) {
		toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		panel.hidden = ! open;
		if ( open ) {
			var first = panel.querySelector( 'button:not([disabled])' );
			if ( first ) {
				first.focus();
			}
		}
	}

	toggle.addEventListener( 'click', function () {
		setOpen( panel.hidden );
	} );
	root.querySelector( '.oa11y-tb__close' ).addEventListener( 'click', function () {
		setOpen( false );
		toggle.focus();
	} );
	root.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key && ! panel.hidden ) {
			setOpen( false );
			toggle.focus();
		}
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( ! panel.hidden && ! root.contains( e.target ) ) {
			setOpen( false );
		}
	} );

	root.querySelectorAll( '[data-oa11y-pref]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var key = b.getAttribute( 'data-oa11y-pref' );
			prefs[ key ] = ! prefs[ key ];
			if ( ! prefs[ key ] ) {
				delete prefs[ key ];
			}
			save();
			apply();
		} );
	} );
	root.querySelectorAll( '[data-oa11y-size]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var next = Math.max( 0, Math.min( SIZES.length - 1, ( prefs.size || 0 ) + parseInt( b.getAttribute( 'data-oa11y-size' ), 10 ) ) );
			if ( next ) {
				prefs.size = next;
			} else {
				delete prefs.size;
			}
			save();
			apply();
			if ( b.disabled ) {
				var other = root.querySelector( '[data-oa11y-size]:not([disabled])' );
				if ( other ) {
					other.focus();
				}
			}
		} );
	} );
	root.querySelector( '.oa11y-tb__reset' ).addEventListener( 'click', function () {
		prefs = {};
		save();
		apply();
		status.textContent = D.i18n.reset || '';
	} );

	// The reading guide follows the mouse, a finger, and keyboard focus.
	if ( guide ) {
		document.addEventListener( 'mousemove', function ( e ) {
			moveGuide( e.clientY );
		}, { passive: true } );
		[ 'touchstart', 'touchmove' ].forEach( function ( type ) {
			document.addEventListener( type, function ( e ) {
				if ( e.touches && e.touches[ 0 ] ) {
					moveGuide( e.touches[ 0 ].clientY );
				}
			}, { passive: true } );
		} );
		document.addEventListener( 'focusin', function ( e ) {
			if ( e.target && e.target.getBoundingClientRect && ! root.contains( e.target ) ) {
				var r = e.target.getBoundingClientRect();
				moveGuide( r.top + Math.min( r.height, 40 ) / 2 );
			}
		} );
		window.addEventListener( 'scroll', function () {
			var el = document.activeElement;
			if ( prefs.guide && el && el !== document.body && ! root.contains( el ) && el.matches( ':focus-visible' ) ) {
				var r = el.getBoundingClientRect();
				moveGuide( r.top + Math.min( r.height, 40 ) / 2 );
			}
		}, { passive: true } );
	}

	root.hidden = false;
	apply();
}() );
