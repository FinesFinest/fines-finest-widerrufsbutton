/* Fines Finest Widerrufsbutton: Text eines Bausteins kopieren (Reiter Rechtstexte und Prüfung). */
( function () {
	'use strict';
	var t = window.ffwbPruefung || { kopiert: 'Copied.', fehler: 'Copying did not work.' };

	function melden( knopf, text ) {
		var s = knopf.parentNode && knopf.parentNode.querySelector( '.ffwb-kopiert' );
		if ( s ) {
			s.textContent = '';
			window.setTimeout( function () {
				s.textContent = text;
			}, 50 );
		}
	}

	function alt( feld ) {
		feld.focus();
		feld.select();
		try {
			return document.execCommand( 'copy' );
		} catch ( e ) {
			return false;
		}
	}

	// Nicht gespeichert: zum ersten fehlerhaften Feld springen.
	var falsch = document.querySelector( '.ffwb-einstellungen [aria-invalid="true"]' );
	if ( falsch ) {
		falsch.focus();
	}

	document.addEventListener( 'click', function ( e ) {
		var knopf = e.target.closest ? e.target.closest( '.ffwb-kopieren' ) : null;
		if ( ! knopf ) {
			return;
		}
		var feld = document.getElementById( knopf.getAttribute( 'data-ffwb-ziel' ) );
		if ( ! feld ) {
			return;
		}
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( feld.value ).then(
				function () {
					melden( knopf, t.kopiert );
				},
				function () {
					melden( knopf, alt( feld ) ? t.kopiert : t.fehler );
				}
			);
			return;
		}
		melden( knopf, alt( feld ) ? t.kopiert : t.fehler );
	} );
}() );
