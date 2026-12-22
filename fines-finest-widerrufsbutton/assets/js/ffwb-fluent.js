/**
 * Fines Finest Widerrufsbutton: zwei Schritte für das Fluent-Forms-Formular.
 * Portiert aus dem WPCode-Snippet, Konfiguration kommt aus window.ffwbFluent.
 * Formulare aus der älteren Fassung des Snippets (Klassen und Attribute gbw-*) laufen unverändert weiter.
 */
( function () {
	'use strict';
	function start() {
		var T = window.ffwbFluent;
		if ( ! T ) {
			return;
		}
		var f = document.querySelector( 'form[data-form_id="' + T.formId + '"]' );
		// data-gbw am Formular: Das Skript der älteren Fassung läuft schon (Seite aus dem Cache).
		if ( ! f || f.getAttribute( 'data-ffw' ) || f.getAttribute( 'data-gbw' ) ) {
			return;
		}
		var sumBox = f.querySelector( '.ffw-pruefen, .gbw-pruefen' );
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
		// Vertrags-Auswahl aus den Einstellungen des Plugins. Sie steht über dem Textfeld „vertrag“ und
		// füllt es. Fluent Forms bekommt nur das Textfeld, ohne Skript bleibt es wie es ist.
		var ANDERES = '_anderes';
		var vt = feld( 'vertrag' );
		var wahl = null;
		var freiLabel = null;
		var frei = '';
		function wahlName() {
			var o = wahl && wahl.value && ANDERES !== wahl.value ? wahl.options[ wahl.selectedIndex ] : null;
			return o ? o.text : '';
		}
		function wahlSetzen() {
			var an = ANDERES === wahl.value;
			vt.style.display = an ? '' : 'none';
			freiLabel.hidden = ! an;
			vt.value = an ? frei : wahlName();
		}
		// Was die Person selbst gewählt hat, merkt sich der Verlauf des Browsers. So überschreibt der Link es
		// auch nach „Zurück“ oder Neuladen nicht.
		function zustand( mehr ) {
			var s = {};
			[ history.state, mehr ].forEach( function ( von ) {
				if ( von && 'object' === typeof von ) {
					Object.keys( von ).forEach( function ( k ) {
						s[ k ] = von[ k ];
					} );
				}
			} );
			return s;
		}
		function wahlAusFeld() {
			var text = vt.value.trim();
			var eigene = history.state && 'object' === typeof history.state ? history.state.ffwWahl : undefined;
			var i;
			if ( 'string' === typeof eigene ) {
				for ( i = 0; i < wahl.options.length; i++ ) {
					if ( wahl.options[ i ].value === eigene ) {
						wahl.selectedIndex = i;
						frei = ANDERES === eigene ? text : frei;
						return;
					}
				}
			}
			if ( text ) {
				for ( i = 0; i < wahl.options.length; i++ ) {
					if ( wahl.options[ i ].value && ANDERES !== wahl.options[ i ].value && wahl.options[ i ].text === text ) {
						wahl.selectedIndex = i;
						return;
					}
				}
				wahl.value = ANDERES;
				frei = text;
				return;
			}
			// Link mit ?vertrag=Kennung: nur vergleichen, nie ausgeben.
			var k = '';
			try {
				k = ( new URLSearchParams( window.location.search ).get( 'vertrag' ) || '' ).trim().toLowerCase();
			} catch ( e ) {}
			for ( i = 0; k && ! wahl.value && i < wahl.options.length; i++ ) {
				if ( ANDERES !== wahl.options[ i ].value && wahl.options[ i ].value.toLowerCase() === k ) {
					wahl.selectedIndex = i;
				}
			}
		}
		if ( T.angebote && T.angebote.length && vt && 'INPUT' === vt.tagName ) {
			wahl = document.createElement( 'select' );
			wahl.id = 'ffw-vertrag-wahl';
			wahl.className = 'ff-el-form-control ffw-wahl';
			wahl.setAttribute( 'aria-required', 'true' );
			[ [ '', T.o_leer ] ].concat( T.angebote, [ [ ANDERES, T.o_anderes ] ] ).forEach( function ( a ) {
				var o = document.createElement( 'option' );
				o.value = a[ 0 ];
				o.textContent = a[ 1 ];
				wahl.appendChild( o );
			} );
			vt.parentNode.insertBefore( wahl, vt );
			var gruppe = vt.closest( '.ff-el-group' );
			var beschriftung = gruppe ? gruppe.querySelector( 'label' ) : null;
			if ( beschriftung ) {
				beschriftung.setAttribute( 'for', wahl.id );
			} else {
				wahl.setAttribute( 'aria-label', 'Vertrag' );
			}
			var hilfe = gruppe ? gruppe.querySelector( '.ff-el-help-message' ) : null;
			if ( hilfe ) {
				hilfe.textContent = T.h_wahl;
				hilfe.id = hilfe.id || 'ffw-vertrag-hilfe';
				wahl.setAttribute( 'aria-describedby', hilfe.id );
			}
			vt.id = vt.id || 'ffw-vertrag-text';
			freiLabel = document.createElement( 'label' );
			freiLabel.className = 'ffw-anderes-label';
			freiLabel.setAttribute( 'for', vt.id );
			freiLabel.textContent = T.l_anderes;
			vt.parentNode.insertBefore( freiLabel, vt );
			vt.removeAttribute( 'aria-label' );
			vt.style.marginTop = '8px';
			wahlAusFeld();
			wahlSetzen();
			vt.addEventListener( 'input', function () {
				frei = vt.value;
			} );
			wahl.addEventListener( 'change', function () {
				fehlerWeg( wahl );
				fehlerWeg( vt );
				wahlSetzen();
				fill();
				try {
					history.replaceState( zustand( { ffwWahl: wahl.value } ), '' );
				} catch ( e ) {}
			} );
			// Der Browser stellt Eingaben nach „Zurück“ oder Neuladen erst spät wieder her.
			window.addEventListener( 'pageshow', function () {
				if ( vt.value.trim() && vt.value !== wahlName() ) {
					wahlAusFeld();
				}
				wahlSetzen();
				fill();
			} );
		}
		function eingabe( n ) {
			return 'vertrag' === n && wahl && ANDERES !== wahl.value ? wahl : feld( n );
		}
		function fill() {
			var map = {
				name: ( v( 'names[first_name]' ) + ' ' + v( 'names[last_name]' ) ).trim(),
				email: v( 'email' ),
				vertrag: v( 'vertrag' ),
				buchungsdatum: v( 'buchungsdatum' ) || T.keine
			};
			sum.querySelectorAll( '[data-ffw], [data-gbw]' ).forEach( function ( dd ) {
				dd.textContent = map[ dd.getAttribute( 'data-ffw' ) || dd.getAttribute( 'data-gbw' ) ] || T.keine;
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
				var el = eingabe( r[ 0 ] );
				if ( ! el ) {
					return;
				}
				if ( 'vertrag' === r[ 0 ] && wahl ) {
					fehlerWeg( wahl );
					fehlerWeg( vt );
				}
				fehlerWeg( el );
				var text = '';
				if ( ! el.value.trim() ) {
					text = 'vertrag' === r[ 0 ] && wahl ? ( ANDERES === wahl.value ? T.f_anderes : T.f_wahl ) : r[ 1 ];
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
				history.pushState( wahl ? zustand( { ffw: 2 } ) : { ffw: 2 }, '' );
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
		// unklar: keine oder keine lesbare Antwort von Fluent Forms. Der Widerruf kann trotzdem gespeichert
		// sein. Dann bleibt Schritt 2 offen, damit der Knopf „Widerruf bestätigen“ zu sehen ist.
		function zurueckMitHinweis( unklar ) {
			if ( ! gesendet || '2' !== f.getAttribute( 'data-ffw-schritt' ) ) {
				return;
			}
			gesendet = false;
			// Fluent Forms verschluckt nach jedem Absenden 1,5 Sekunden lang weitere Klicks, ohne etwas zu
			// sagen. Der Versuch ist vorbei, ein neuer Klick auf „Widerruf bestätigen“ muss sofort wirken.
			if ( window.ff_sumitting_form ) {
				window.ff_sumitting_form = false;
			}
			fehlschlag.textContent = ( unklar ? T.unklar : T.server ) + ' ';
			var ml = document.createElement( 'a' );
			ml.href = 'mailto:' + T.postfach;
			ml.textContent = T.postfach;
			fehlschlag.appendChild( ml );
			fehlschlag.appendChild( document.createTextNode( '. ' + T.server2 ) );
			an( fehlschlag, true );
			if ( unklar ) {
				scroll( fehlschlag );
				return;
			}
			zeige( 1, true );
			scroll( fehlschlag );
			var x = f.querySelector( '[aria-invalid="true"]' );
			if ( x ) {
				x.focus( { preventScroll: true } );
			}
		}
		if ( window.jQuery ) {
			window.jQuery( f ).on( 'fluentform_submission_failed', function ( e, daten ) {
				var r = ( daten && daten.response ) || {};
				var j = r.responseJSON;
				var sicher = r.status >= 400 && r.status < 500 && !! j && !! ( j.errors || j.data );
				setTimeout( function () {
					zurueckMitHinweis( ! sicher );
				}, 50 );
			} );
			window.jQuery( f ).on( 'fluentform_submission_success', function () {
				setTimeout( function () {
					var d = document.querySelector( '.ffw-danke, .gbw-danke' );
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
