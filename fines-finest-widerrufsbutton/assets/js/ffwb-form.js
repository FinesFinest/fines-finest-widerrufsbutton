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

		// Vertrags-Auswahl, wenn in den Einstellungen Angebote stehen. Abgeschickt wird immer der Name.
		var ANDERES = '_anderes';
		var wahl = form.querySelector( 'select[name="ffwb_wahl"]' );
		var anderes = form.querySelector( '.ffwb-anderes' );
		function vertragFeld() {
			return wahl && ANDERES !== wahl.value ? wahl : feld( 'vertrag' );
		}
		function vertragWert() {
			if ( ! wahl || ANDERES === wahl.value ) {
				return wert( 'vertrag' );
			}
			var o = wahl.value ? wahl.options[ wahl.selectedIndex ] : null;
			return o ? o.text : '';
		}
		function anderesZeigen() {
			if ( ! wahl || ! anderes ) {
				return;
			}
			var an = ANDERES === wahl.value;
			anderes.hidden = ! an;
			if ( an ) {
				feld( 'vertrag' ).setAttribute( 'aria-required', 'true' );
			} else {
				feld( 'vertrag' ).removeAttribute( 'aria-required' );
			}
		}
		// Was die Person selbst gewählt hat, merkt sich der Verlauf des Browsers. So überschreibt der Link es
		// auch nach „Zurück“ oder Neuladen nicht.
		function zustand( mehr ) {
			var s = {};
			var alt = history.state;
			if ( alt && 'object' === typeof alt ) {
				Object.keys( alt ).forEach( function ( k ) {
					s[ k ] = alt[ k ];
				} );
			}
			Object.keys( mehr ).forEach( function ( k ) {
				s[ k ] = mehr[ k ];
			} );
			return s;
		}
		function setzen( k ) {
			return [].some.call( wahl.options, function ( o, i ) {
				if ( o.value.toLowerCase() === k.toLowerCase() ) {
					wahl.selectedIndex = i;
					return true;
				}
				return false;
			} );
		}
		// Link mit ?vertrag=Kennung. Der Server wählt schon vor. Das Skript hilft, wenn die Seite aus dem
		// Cache kommt, auch mit der Vorauswahl eines anderen Links. Der Wert aus der Adresse wird nur
		// verglichen, nie ausgegeben.
		function linkWahl() {
			var eigene = history.state && 'object' === typeof history.state ? history.state.ffwbWahl : undefined;
			if ( 'string' === typeof eigene && setzen( eigene ) ) {
				return;
			}
			var k = '';
			try {
				k = ( new URLSearchParams( window.location.search ).get( 'vertrag' ) || '' ).trim().toLowerCase();
			} catch ( e ) {}
			if ( wahl.getAttribute( 'data-ffwb-link' ) ) {
				// Vorauswahl vom Server. Steht etwas anderes da, hat es der Browser für die Person wiederhergestellt.
				if ( ! wahl.options[ wahl.selectedIndex ] || ! wahl.options[ wahl.selectedIndex ].defaultSelected ) {
					return;
				}
				wahl.value = '';
			}
			if ( k && ANDERES !== k && ! wahl.value && ! wert( 'vertrag' ) ) {
				setzen( k );
			}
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

		// unklar: keine oder keine lesbare Antwort. Der Widerruf kann trotzdem gespeichert sein.
		function kastenServer( unklar ) {
			kasten.textContent = '';
			var p = document.createElement( 'p' );
			p.appendChild( document.createTextNode( ( ( unklar ? T.f_unklar : T.f_server ) || '' ) + ' ' ) );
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
			[ 'vorname', 'nachname', 'email' ].forEach( function ( n ) {
				if ( ! wert( n ) ) {
					fehler[ n ] = T[ 'f_' + n ];
				}
			} );
			if ( ! vertragWert() ) {
				fehler.vertrag = ! wahl ? T.f_vertrag : ( ANDERES === wahl.value ? T.f_anderes : T.f_wahl );
			}
			var mail = wert( 'email' );
			if ( mail && ( ! mailMuster.test( mail ) || mail.indexOf( '..' ) > -1 ) ) {
				fehler.email = T.f_mailform;
			}
			return fehler;
		}

		function fehlerAnzeigen( fehler ) {
			var erster = null;
			[ 'vorname', 'nachname', 'email', 'vertrag', 'datum' ].forEach( function ( n ) {
				var el = 'vertrag' === n ? vertragFeld() : feld( n );
				if ( ! el ) {
					return;
				}
				if ( 'vertrag' === n && wahl ) {
					fehlerWeg( wahl );
					fehlerWeg( feld( n ) );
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
				vertrag: vertragWert(),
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
				history.pushState( zustand( { ffwb: 2 } ), '' );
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
		if ( wahl ) {
			linkWahl();
			anderesZeigen();
			wahl.addEventListener( 'change', function () {
				fehlerWeg( wahl );
				fehlerWeg( feld( 'vertrag' ) );
				anderesZeigen();
				try {
					history.replaceState( zustand( { ffwbWahl: wahl.value } ), '' );
				} catch ( e ) {}
			} );
			// Der Browser stellt Eingaben nach „Zurück“ oder Neuladen erst spät wieder her.
			window.addEventListener( 'pageshow', function () {
				wahl.disabled = false;
				anderesZeigen();
			} );
		}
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
			if ( wahl ) {
				feld( 'vertrag' ).value = vertragWert();
				wahl.disabled = true;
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
					daten.append( el.name, 'ffwb_vertrag' === el.name ? vertragWert() : el.value );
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
						// Ein altes ffwb_fehler in der Adresse würde beim Neuladen behaupten, es sei nichts angekommen.
						var adresse = new URL( window.location.href );
						adresse.searchParams.delete( 'ffwb_fehler' );
						history.replaceState( null, '', adresse.href );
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
				kastenServer( ! j || false !== j.ok );
				scroll( kasten );
				kasten.focus( { preventScroll: true } );
			} ).catch( function () {
				beschaeftigt( false );
				kastenServer( true );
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
