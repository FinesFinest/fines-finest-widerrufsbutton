/**
 * Fines Finest Widerrufsbutton: zwei Schritte für das Fluent-Forms-Formular.
 * Portiert aus dem WPCode-Snippet, Konfiguration kommt aus window.ffwbFluent.
 */
( function () {
	'use strict';
	function start() {
		var T = window.ffwbFluent;
		if ( ! T ) {
			return;
		}
		var f = document.querySelector( 'form[data-form_id="' + T.formId + '"]' );
		if ( ! f || f.getAttribute( 'data-ffw' ) ) {
			return;
		}
		var sumBox = f.querySelector( '.ffw-pruefen' );
		var sum = sumBox ? sumBox.closest( '.ff-el-group' ) : null;
		var sub = f.querySelector( '.ff_submit_btn_wrapper' );
		if ( ! sum || ! sub ) {
			return;
		}
		f.setAttribute( 'data-ffw', '1' );
		var ruhigScroll = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		var box = sum.parentNode;
		var felder = [].filter.call( box.children, function ( c ) {
			return c !== sum && c !== sub && ( c.classList.contains( 'ff-el-group' ) || c.classList.contains( 'ff-field_container' ) ) && ! c.classList.contains( 'ff-hpsf-container' ) && ! c.classList.contains( 'ffw-nav' );
		} );
		function feld( n ) {
			return f.querySelector( '[name="' + n + '"]' );
		}
		function v( n ) {
			var el = feld( n );
			return el ? el.value.trim() : '';
		}
		function fill() {
			var map = {
				name: ( v( 'names[first_name]' ) + ' ' + v( 'names[last_name]' ) ).trim(),
				email: v( 'email' ),
				vertrag: v( 'vertrag' ),
				buchungsdatum: v( 'buchungsdatum' ) || T.keine
			};
			sum.querySelectorAll( '[data-ffw]' ).forEach( function ( dd ) {
				dd.textContent = map[ dd.getAttribute( 'data-ffw' ) ] || T.keine;
			} );
		}
		var nav1 = document.createElement( 'div' );
		nav1.className = 'ffw-nav ff-el-group';
		var weiterKnopf = document.createElement( 'button' );
		weiterKnopf.type = 'button';
		weiterKnopf.className = 'ff-btn ff-btn-md ffw-weiter';
		weiterKnopf.textContent = T.weiter;
		nav1.appendChild( weiterKnopf );
		var fehlschlag = document.createElement( 'div' );
		fehlschlag.className = 'ffw-fehlschlag';
		fehlschlag.setAttribute( 'role', 'alert' );
		fehlschlag.style.display = 'none';
		f.insertBefore( fehlschlag, f.firstChild );
		var zur = document.createElement( 'button' );
		zur.type = 'button';
		zur.className = 'ff-btn ff-btn-md ffw-zurueck';
		zur.textContent = T.zurueck;
		box.insertBefore( nav1, sum );
		sub.insertBefore( zur, sub.firstChild );
		sumBox.setAttribute( 'tabindex', '-1' );
		function an( el, ja ) {
			el.style.display = ja ? '' : 'none';
		}
		function scroll( el ) {
			el.scrollIntoView( { behavior: ruhigScroll ? 'auto' : 'smooth', block: 'start' } );
		}
		function zeige( schritt, ruhig ) {
			var zwei = ( 2 === schritt );
			felder.forEach( function ( el ) {
				an( el, ! zwei );
			} );
			an( nav1, ! zwei );
			an( sum, zwei );
			an( sub, zwei );
			f.setAttribute( 'data-ffw-schritt', schritt );
			if ( ruhig ) {
				return;
			}
			if ( zwei ) {
				scroll( sum );
				sumBox.focus( { preventScroll: true } );
			} else {
				scroll( f );
				var x = f.querySelector( '[aria-invalid="true"]' ) || feld( 'names[first_name]' );
				if ( x ) {
					x.focus( { preventScroll: true } );
				}
			}
		}
		var mailMuster = /^[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}$/;
		function schl( el ) {
			return 'ffw-f-' + ( el.id || String( el.name ).replace( /[^A-Za-z0-9_-]/g, '_' ) );
		}
		function fehlerWeg( el ) {
			if ( ! el ) {
				return;
			}
			el.removeAttribute( 'aria-invalid' );
			var alt = el.getAttribute( 'data-ffw-desc' );
			if ( null !== alt ) {
				if ( alt ) {
					el.setAttribute( 'aria-describedby', alt );
				} else {
					el.removeAttribute( 'aria-describedby' );
				}
				el.removeAttribute( 'data-ffw-desc' );
			}
			var m = document.getElementById( schl( el ) );
			if ( m ) {
				m.parentNode.removeChild( m );
			}
		}
		function fehlerZeigen( el, text ) {
			var ort = el.closest( '.ff-el-input--content' ) || el.parentNode;
			var m = document.createElement( 'div' );
			m.className = 'ffw-feldfehler';
			m.id = schl( el );
			m.textContent = text;
			ort.appendChild( m );
			el.setAttribute( 'aria-invalid', 'true' );
			var alt = el.getAttribute( 'aria-describedby' ) || '';
			el.setAttribute( 'data-ffw-desc', alt );
			el.setAttribute( 'aria-describedby', ( alt ? alt + ' ' : '' ) + m.id );
		}
		function pruefe() {
			var erster = null;
			T.regeln.forEach( function ( r ) {
				var el = feld( r[ 0 ] );
				if ( ! el ) {
					return;
				}
				fehlerWeg( el );
				var text = '';
				if ( ! el.value.trim() ) {
					text = r[ 1 ];
				} else if ( 'email' === r[ 0 ] && ( ! mailMuster.test( el.value.trim() ) || el.value.indexOf( '..' ) > -1 ) ) {
					text = T.mailform;
				}
				if ( text ) {
					fehlerZeigen( el, text );
					if ( ! erster ) {
						erster = el;
					}
				}
			} );
			return erster;
		}
		var gesendet = false;
		function weiter() {
			an( fehlschlag, false );
			[].forEach.call( f.querySelectorAll( '.ff-el-is-error' ), function ( x ) {
				x.classList.remove( 'ff-el-is-error' );
			} );
			[].forEach.call( f.querySelectorAll( '.error.text-danger' ), function ( x ) {
				if ( x.parentNode ) {
					x.parentNode.removeChild( x );
				}
			} );
			var p = pruefe();
			if ( p ) {
				p.focus();
				return;
			}
			fill();
			zeige( 2 );
			try {
				history.pushState( { ffw: 2 }, '' );
			} catch ( e ) {}
		}
		weiterKnopf.addEventListener( 'click', weiter );
		zur.addEventListener( 'click', function () {
			if ( history.state && 2 === history.state.ffw ) {
				history.back();
			} else {
				zeige( 1 );
			}
		} );
		window.addEventListener( 'popstate', function () {
			if ( '2' === f.getAttribute( 'data-ffw-schritt' ) ) {
				zeige( 1 );
			}
		} );
		f.addEventListener( 'keydown', function ( e ) {
			if ( ( 'Enter' === e.key || 13 === e.keyCode ) && '2' !== f.getAttribute( 'data-ffw-schritt' ) && 'INPUT' === e.target.tagName ) {
				e.preventDefault();
				weiter();
			}
		} );
		f.addEventListener( 'submit', function ( e ) {
			if ( '2' !== f.getAttribute( 'data-ffw-schritt' ) ) {
				e.preventDefault();
				e.stopImmediatePropagation();
				weiter();
				return;
			}
			gesendet = true;
		}, true );
		f.addEventListener( 'input', function ( e ) {
			fill();
			if ( e.target && e.target.getAttribute( 'aria-invalid' ) ) {
				fehlerWeg( e.target );
			}
		} );
		function zurueckMitHinweis() {
			if ( ! gesendet || '2' !== f.getAttribute( 'data-ffw-schritt' ) ) {
				return;
			}
			gesendet = false;
			fehlschlag.textContent = T.server + ' ';
			var ml = document.createElement( 'a' );
			ml.href = 'mailto:' + T.postfach;
			ml.textContent = T.postfach;
			fehlschlag.appendChild( ml );
			fehlschlag.appendChild( document.createTextNode( '. ' + T.server2 ) );
			an( fehlschlag, true );
			zeige( 1, true );
			scroll( fehlschlag );
			var x = f.querySelector( '[aria-invalid="true"]' );
			if ( x ) {
				x.focus( { preventScroll: true } );
			}
		}
		if ( window.jQuery ) {
			window.jQuery( f ).on( 'fluentform_submission_failed', function () {
				setTimeout( zurueckMitHinweis, 50 );
			} );
			window.jQuery( f ).on( 'fluentform_submission_success', function () {
				setTimeout( function () {
					var d = document.querySelector( '.ffw-danke' );
					if ( d ) {
						d.setAttribute( 'tabindex', '-1' );
						d.focus();
					}
				}, 80 );
			} );
		}
		if ( window.MutationObserver ) {
			new MutationObserver( function () {
				if ( gesendet && '2' === f.getAttribute( 'data-ffw-schritt' ) && f.querySelector( '.ff-el-is-error, .error.text-danger' ) ) {
					zurueckMitHinweis();
				}
			} ).observe( f, { subtree: true, childList: true, attributes: true, attributeFilter: [ 'class' ] } );
		}
		zeige( 1, true );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
