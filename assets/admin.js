/**
 * Orbitstem Accessibility — admin screens.
 */
( function () {
	'use strict';

	var D = window.oa11yAdmin;
	if ( ! D ) {
		return;
	}
	var T = D.i18n;

	function fmt( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i    = 0;
		return text.replace( /%(\d+\$)?[sd]/g, function ( m, pos ) {
			var v = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
			return undefined === v ? '' : String( v );
		} );
	}

	function api( method, path, body ) {
		return window.fetch( D.rest + path, {
			method: method,
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': D.nonce },
			body: body ? JSON.stringify( body ) : undefined,
		} ).then( function ( r ) {
			if ( ! r.ok ) {
				throw new Error( 'HTTP ' + r.status );
			}
			return r.json();
		} );
	}

	/* ---------------------------------------------------------------
	 * Site check
	 * ------------------------------------------------------------- */

	var scan = document.querySelector( '.oa11y-scan' );
	if ( scan ) {
		var startBtn  = document.getElementById( 'oa11y-scan-start' );
		var visualBtn = document.getElementById( 'oa11y-visual-start' );
		var cancelBtn = document.getElementById( 'oa11y-scan-cancel' );
		var box       = scan.querySelector( '.oa11y-progress' );
		var bar       = box.querySelector( 'progress' );
		var text      = box.querySelector( '#oa11y-progress-text' );
		var stopped   = false;

		var setProgress = function ( done, total, label ) {
			box.hidden = false;
			bar.max    = Math.max( 1, total );
			bar.value  = done;
			text.textContent = label;
		};
		var busy = function ( on ) {
			startBtn.disabled  = on;
			visualBtn.disabled = on;
			cancelBtn.hidden   = ! on;
		};

		var step = function () {
			if ( stopped ) {
				return;
			}
			api( 'POST', 'scan', { action: 'step' } ).then( function ( s ) {
				setProgress( s.done, s.total, fmt( T.progress, s.done, s.total ) );
				if ( s.running ) {
					window.setTimeout( step, s.busy ? 2000 : 50 );
				} else {
					text.textContent = T.finished;
					window.location.reload();
				}
			} ).catch( function () {
				busy( false );
				text.textContent = T.failed;
			} );
		};

		startBtn.addEventListener( 'click', function () {
			stopped = false;
			busy( true );
			setProgress( 0, 1, T.starting );
			var running = '1' === scan.getAttribute( 'data-running' );
			( running ? Promise.resolve( null ) : api( 'POST', 'scan', { action: 'start' } ) ).then( step ).catch( function () {
				busy( false );
				text.textContent = T.failed;
			} );
		} );

		cancelBtn.addEventListener( 'click', function () {
			stopped = true;
			api( 'POST', 'scan', { action: 'cancel' } ).finally( function () {
				busy( false );
				scan.setAttribute( 'data-running', '0' );
				startBtn.textContent = startBtn.textContent;
				text.textContent = T.cancelled;
			} );
		} );

		/* Browser checks: each page in a hidden same-origin frame. */
		var host = scan.querySelector( '.oa11y-frame-host' );
		var loadFrame = function ( url ) {
			return new Promise( function ( resolve, reject ) {
				var frame = document.createElement( 'iframe' );
				frame.setAttribute( 'title', T.frameTitle );
				frame.setAttribute( 'tabindex', '-1' );
				frame.setAttribute( 'aria-hidden', 'true' );
				frame.className = 'oa11y-frame';
				var timer = window.setTimeout( function () {
					frame.remove();
					reject( new Error( 'timeout' ) );
				}, 30000 );
				frame.addEventListener( 'load', function () {
					window.clearTimeout( timer );
					// Fonts and late layout.
					window.setTimeout( function () {
						resolve( frame );
					}, 700 );
				} );
				var sep = url.indexOf( '?' ) > -1 ? '&' : '?';
				frame.src = url + sep + 'oa11y_visual=1';
				host.appendChild( frame );
			} );
		};

		visualBtn.addEventListener( 'click', function () {
			stopped = false;
			busy( true );
			setProgress( 0, 1, T.starting );
			var errors = 0;
			api( 'GET', 'pages' ).then( function ( pages ) {
				if ( ! pages.length ) {
					busy( false );
					text.textContent = T.visualNone;
					return;
				}
				var i = 0;
				var next = function () {
					if ( stopped ) {
						return;
					}
					if ( i >= pages.length ) {
						text.textContent = T.finished + ( errors ? ' ' + fmt( T.visualErrors, errors ) : '' );
						window.setTimeout( function () {
							window.location.reload();
						}, errors ? 2500 : 300 );
						return;
					}
					var page = pages[ i++ ];
					setProgress( i - 1, pages.length, fmt( T.visual, i, pages.length, page.title || page.url ) );
					loadFrame( page.url ).then( function ( frame ) {
						var issues = [];
						try {
							issues = window.OA11Y.visual( frame.contentWindow, { focus: true } ).map( function ( v ) {
								return { rule: v.rule, selector: v.selector, snippet: v.snippet, detail: v.detail };
							} );
						} catch ( e ) {
							frame.remove();
							throw e;
						}
						frame.remove();
						return api( 'POST', 'visual', { page_id: page.id, issues: issues } );
					} ).catch( function () {
						errors++;
					} ).then( next );
				};
				next();
			} ).catch( function () {
				busy( false );
				text.textContent = T.failed;
			} );
		} );

		if ( '1' === scan.getAttribute( 'data-running' ) ) {
			setProgress( +scan.getAttribute( 'data-done' ), +scan.getAttribute( 'data-total' ), fmt( T.progress, scan.getAttribute( 'data-done' ), scan.getAttribute( 'data-total' ) ) );
		}
	}

	/* ---------------------------------------------------------------
	 * Not a problem / report again
	 * ------------------------------------------------------------- */

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.oa11y-ignore' );
		if ( btn ) {
			btn.disabled = true;
			api( 'POST', 'ignore', {
				fingerprint: btn.getAttribute( 'data-fingerprint' ),
				rule: btn.getAttribute( 'data-rule' ),
				scope: btn.getAttribute( 'data-scope' ),
				url: btn.getAttribute( 'data-url' ) || '',
				snippet: btn.getAttribute( 'data-snippet' ) || '',
			} ).then( function () {
				var row = btn.closest( 'tr' );
				var cell = btn.parentNode;
				cell.querySelectorAll( '.oa11y-ignore' ).forEach( function ( b ) {
					b.remove();
				} );
				var note = document.createElement( 'span' );
				note.setAttribute( 'role', 'status' );
				note.textContent = T.ignored;
				cell.appendChild( note );
				if ( row ) {
					row.classList.add( 'oa11y-is-ignored' );
				}
			} ).catch( function () {
				btn.disabled = false;
				window.alert( T.failed );
			} );
			return;
		}
		var un = e.target.closest( '.oa11y-unignore' );
		if ( un ) {
			un.disabled = true;
			api( 'DELETE', 'ignore/' + un.getAttribute( 'data-id' ) ).then( function () {
				var note = document.createElement( 'span' );
				note.setAttribute( 'role', 'status' );
				note.textContent = T.restored;
				un.replaceWith( note );
			} ).catch( function () {
				un.disabled = false;
				window.alert( T.failed );
			} );
		}
	} );

	/* ---------------------------------------------------------------
	 * Image text
	 * ------------------------------------------------------------- */

	document.querySelectorAll( '.oa11y-alt-row' ).forEach( function ( row ) {
		var input  = row.querySelector( '.oa11y-alt-input' );
		var deco   = row.querySelector( '.oa11y-alt-decorative' );
		var save   = row.querySelector( '.oa11y-alt-save' );
		var status = row.querySelector( '.oa11y-alt-status' );
		var sug    = row.querySelector( '.oa11y-alt-suggest' );
		deco.addEventListener( 'change', function () {
			input.disabled = deco.checked;
		} );
		if ( sug ) {
			sug.addEventListener( 'click', function () {
				input.value = sug.getAttribute( 'data-text' );
				input.focus();
			} );
		}
		var submit = function () {
			save.disabled = true;
			status.textContent = '';
			api( 'POST', 'alt', { id: +row.getAttribute( 'data-id' ), alt: input.value, decorative: deco.checked } ).then( function () {
				status.textContent = T.saved;
				save.disabled = false;
			} ).catch( function () {
				status.textContent = T.failed;
				save.disabled = false;
			} );
		};
		save.addEventListener( 'click', submit );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				submit();
			}
		} );
	} );

	/* ---------------------------------------------------------------
	 * Small helpers
	 * ------------------------------------------------------------- */

	var all = document.getElementById( 'oa11y-fixes-all' );
	if ( all ) {
		all.addEventListener( 'click', function () {
			document.querySelectorAll( '.oa11y-fixes input[type="checkbox"]' ).forEach( function ( c ) {
				c.checked = true;
			} );
		} );
	}
	document.querySelectorAll( 'form.oa11y-confirm' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );
}() );
