/**
 * Fines Finest Widerrufsbutton: eigenes Formular in zwei Schritten im Browser.
 * Ohne dieses Skript arbeitet das Formular über den Server (Zusammenfassung als eigene Seite).
 */
( function () {
	'use strict';

	// Nur der grobe Aufbau. Die genaue Prüfung macht der Server (wie WordPress, o'brien@beispiel.de ist gültig).
	var mailMuster = /^[^\s@]+@[^\s@]+\.[^\s@.]{2,}$/;
	var ruhig = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	function scroll( el ) {
		if ( el && el.scrollIntoView ) {
			el.scrollIntoView( { behavior: ruhig ? 'auto' : 'smooth', block: 'start' } );
		}
	}

	function einrichten( huelle ) {
		var cfg;
		try {
			cfg = JSON.parse( huelle.getAttribute( 'data-ffwb' ) || '{}' );
		} catch ( e ) {
			return;
		}
		var T = cfg.texte || {};
		var form = huelle.querySelector( 'form.ffwb-form' );
		var s1 = huelle.querySelector( '.ffwb-schritt1' );
		var s2 = huelle.querySelector( '.ffwb-schritt2[hidden]' );
		var kasten = huelle.querySelector( '.ffwb-fehlerkasten' );
		if ( ! form || ! s1 || ! s2 || ! cfg.rest || huelle.getAttribute( 'data-ffwb-js' ) ) {
			return;
		}
		huelle.setAttribute( 'data-ffwb-js', '1' );
		var bestaetigen = s2.querySelector( '.ffwb-bestaetigen' );
		var zurueck = s2.querySelector( '.ffwb-zurueck' );
		var schritt = 1;

		function feld( n ) {
			return form.querySelector( '[name="ffwb_' + n + '"]' );
		}
		function wert( n ) {
			var el = feld( n );
			return el ? el.value.trim() : '';
		}

		function fehlerWeg( el ) {
			if ( ! el ) {
				return;
			}
			el.removeAttribute( 'aria-invalid' );
			var m = document.getElementById( el.id + '-fehler' );
			if ( m ) {
				m.parentNode.removeChild( m );
			}
			var desc = ( el.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ).filter( function ( x ) {
				return x && x !== el.id + '-fehler';
			} );
			if ( desc.length ) {
				el.setAttribute( 'aria-describedby', desc.join( ' ' ) );
			} else {
				el.removeAttribute( 'aria-describedby' );
			}
			var gruppe = el.closest( '.ffwb-feld' );
			if ( gruppe ) {
				gruppe.classList.remove( 'ffwb-feld--fehler' );
			}
		}

		function fehlerZeigen( el, text ) {
			fehlerWeg( el );
			var m = document.createElement( 'p' );
			m.className = 'ffwb-feldfehler';
			m.id = el.id + '-fehler';
			m.textContent = text;
			el.parentNode.appendChild( m );
			el.setAttribute( 'aria-invalid', 'true' );
			var desc = el.getAttribute( 'aria-describedby' );
			el.setAttribute( 'aria-describedby', ( desc ? desc + ' ' : '' ) + m.id );
			var gruppe = el.closest( '.ffwb-feld' );
			if ( gruppe ) {
				gruppe.classList.add( 'ffwb-feld--fehler' );
			}
		}

		function kastenText( text ) {
			kasten.textContent = '';
			var p = document.createElement( 'p' );
			p.textContent = text;
			kasten.appendChild( p );
			kasten.hidden = false;
		}

		function kastenServer() {
			kasten.textContent = '';
			var p = document.createElement( 'p' );
			p.appendChild( document.createTextNode( ( T.f_server || '' ) + ' ' ) );
			var a = document.createElement( 'a' );
			a.href = 'mailto:' + cfg.postfach;
			a.textContent = cfg.postfach;
			p.appendChild( a );
			p.appendChild( document.createTextNode( '. ' + ( T.f_server2 || '' ) ) );
			kasten.appendChild( p );
			kasten.hidden = false;
		}

		function kastenWeg() {
			kasten.hidden = true;
			kasten.textContent = '';
		}

		function pruefen() {
			var fehler = {};
			[ 'vorname', 'nachname', 'email', 'vertrag' ].forEach( function ( n ) {
				if ( ! wert( n ) ) {
					fehler[ n ] = T[ 'f_' + n ];
				}
			} );
			var mail = wert( 'email' );
			if ( mail && ( ! mailMuster.test( mail ) || mail.indexOf( '..' ) > -1 ) ) {
				fehler.email = T.f_mailform;
			}
			return fehler;
		}

		function fehlerAnzeigen( fehler ) {
			var erster = null;
			[ 'vorname', 'nachname', 'email', 'vertrag', 'datum' ].forEach( function ( n ) {
				var el = feld( n );
				if ( ! el ) {
					return;
				}
				if ( fehler[ n ] ) {
					fehlerZeigen( el, fehler[ n ] );
					if ( ! erster ) {
						erster = el;
					}
				} else {
					fehlerWeg( el );
				}
			} );
			return erster;
		}

		function fuellen() {
			var map = {
				name: ( wert( 'vorname' ) + ' ' + wert( 'nachname' ) ).trim(),
				email: wert( 'email' ),
				vertrag: wert( 'vertrag' ),
				datum: wert( 'datum' ) || T.keine_angabe
			};
			[].forEach.call( s2.querySelectorAll( '[data-ffwb-feld]' ), function ( dd ) {
				dd.textContent = map[ dd.getAttribute( 'data-ffwb-feld' ) ] || T.keine_angabe;
			} );
		}

		function zeige( n, still ) {
			schritt = n;
			s1.hidden = ( 2 === n );
			s2.hidden = ( 1 === n );
			if ( still ) {
				return;
			}
			if ( 2 === n ) {
				scroll( huelle );
				s2.focus( { preventScroll: true } );
			} else {
				scroll( huelle );
				var x = form.querySelector( '[aria-invalid="true"]' ) || feld( 'vorname' );
				if ( x ) {
					x.focus( { preventScroll: true } );
				}
			}
		}

		function weiter() {
			kastenWeg();
			var fehler = pruefen();
			var erster = fehlerAnzeigen( fehler );
			if ( erster ) {
				kastenText( T.f_felder || '' );
				erster.focus();
				return;
			}
			fuellen();
			zeige( 2 );
			try {
				history.pushState( { ffwb: 2 }, '' );
			} catch ( e ) {}
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( 1 === schritt ) {
				weiter();
			}
		} );
		form.addEventListener( 'input', function ( e ) {
			if ( e.target && e.target.getAttribute( 'aria-invalid' ) ) {
				fehlerWeg( e.target );
			}
		} );
		zurueck.addEventListener( 'click', function () {
			if ( history.state && 2 === history.state.ffwb ) {
				history.back();
			} else {
				zeige( 1 );
			}
		} );
		window.addEventListener( 'popstate', function () {
			if ( 2 === schritt ) {
				zeige( 1 );
			}
		} );

		var laeuft = false;
		var knopfText = bestaetigen.textContent;

		function beschaeftigt( an ) {
			laeuft = an;
			bestaetigen.disabled = an;
			if ( an ) {
				bestaetigen.setAttribute( 'aria-disabled', 'true' );
				huelle.setAttribute( 'aria-busy', 'true' );
				bestaetigen.textContent = T.senden || knopfText;
			} else {
				bestaetigen.removeAttribute( 'aria-disabled' );
				huelle.removeAttribute( 'aria-busy' );
				bestaetigen.textContent = knopfText;
			}
		}

		// REST gesperrt (Sicherheits-Plugin, Firewall): ohne Skript-Weg über admin-post.php abschicken.
		function nativ() {
			function versteckt( n, v ) {
				var el = form.querySelector( 'input[name="' + n + '"]' );
				if ( ! el ) {
					el = document.createElement( 'input' );
					el.type = 'hidden';
					el.name = n;
					form.appendChild( el );
				}
				el.value = v;
			}
			var s = form.querySelector( 'input[name="ffwb_schritt"]' );
			if ( s ) {
				s.parentNode.removeChild( s );
			}
			versteckt( 'action', 'ffwb_widerruf' );
			versteckt( 'ffwb_zwei_schritte', '1' );
			versteckt( 'ffwb_zurueck', cfg.seite || window.location.href.split( '#' )[ 0 ] );
			form.action = cfg.post;
			HTMLFormElement.prototype.submit.call( form );
		}

		function kastenFlut( html ) {
			kasten.innerHTML = html;
			kasten.hidden = false;
			scroll( kasten );
			kasten.focus( { preventScroll: true } );
		}

		bestaetigen.addEventListener( 'click', function () {
			if ( laeuft ) {
				return;
			}
			beschaeftigt( true );
			var daten = new URLSearchParams();
			[].forEach.call( form.querySelectorAll( 'input' ), function ( el ) {
				if ( el.name && 'ffwb_schritt' !== el.name ) {
					daten.append( el.name, el.value );
				}
			} );
			daten.append( 'ffwb_zwei_schritte', '1' );
			fetch( cfg.rest, {
				method: 'POST',
				credentials: 'omit',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
				body: daten.toString()
			} ).then( function ( r ) {
				return r.json().then( function ( j ) {
					return { status: r.status, j: j };
				}, function () {
					return { status: r.status, j: null };
				} );
			} ).then( function ( a ) {
				var j = a.j;
				if ( cfg.post && ( 401 === a.status || 403 === a.status || 404 === a.status || ( null === j && a.status < 500 ) ) ) {
					nativ();
					return;
				}
				beschaeftigt( false );
				if ( j && j.flut && j.meldung ) {
					kastenFlut( j.meldung );
					return;
				}
				if ( j && j.ok && j.danke ) {
					var d = document.createElement( 'div' );
					d.className = 'ffwb-danke';
					d.id = 'ffwb-danke';
					d.setAttribute( 'role', 'status' );
					d.setAttribute( 'tabindex', '-1' );
					d.innerHTML = j.danke;
					huelle.textContent = '';
					huelle.appendChild( d );
					try {
						history.replaceState( null, '' );
					} catch ( e ) {}
					scroll( d );
					d.focus( { preventScroll: true } );
					return;
				}
				if ( j && j.fehler && Object.keys( j.fehler ).length ) {
					zeige( 1, true );
					var erster = fehlerAnzeigen( j.fehler );
					kastenText( T.f_felder || '' );
					scroll( huelle );
					if ( erster ) {
						erster.focus( { preventScroll: true } );
					}
					return;
				}
				kastenServer();
				scroll( kasten );
				kasten.focus( { preventScroll: true } );
			} ).catch( function () {
				beschaeftigt( false );
				kastenServer();
				scroll( kasten );
				kasten.focus( { preventScroll: true } );
			} );
		} );

		zeige( 1, true );
	}

	function start() {
		if ( ! window.fetch || ! window.URLSearchParams ) {
			return;
		}
		[].forEach.call( document.querySelectorAll( '.ffwb[data-ffwb]' ), einrichten );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
