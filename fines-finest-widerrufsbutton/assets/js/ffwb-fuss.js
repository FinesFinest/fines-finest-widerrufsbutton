/**
 * Fines Finest Widerrufsbutton: Link „Vertrag widerrufen“ in die Fußzeile neben das Impressum setzen
 * und dessen Aussehen übernehmen. Ohne Skript bleibt der Link unter der Fußzeile stehen.
 */
( function () {
	'use strict';
	function start() {
		var cfg = window.ffwbFuss || {};
		var box = document.getElementById( 'ffwb-fuss' );
		var a = document.getElementById( 'ffwb-fuss-link' );
		var ziel = null;
		if ( cfg.ziel ) {
			try {
				ziel = document.querySelector( cfg.ziel );
			} catch ( e ) {
				ziel = null;
			}
		}
		if ( ! ziel ) {
			var imp = document.querySelector( 'footer a[href*="impressum"], [role="contentinfo"] a[href*="impressum"]' );
			ziel = imp ? imp.parentNode : null;
		}
		if ( ! box || ! a || ! ziel ) {
			return;
		}
		var v = ziel.querySelector( 'a:not(#ffwb-fuss-link)' );
		if ( v ) {
			a.className = v.className;
			a.removeAttribute( 'style' );
			var c = window.getComputedStyle( v );
			[ 'color', 'fontSize', 'fontWeight', 'fontFamily', 'textDecoration', 'letterSpacing', 'lineHeight' ].forEach( function ( k ) {
				a.style[ k ] = c[ k ];
			} );
		}
		if ( cfg.fett ) {
			a.style.fontWeight = '700';
			a.style.display = 'inline-flex';
			a.style.alignItems = 'center';
			a.style.minHeight = '44px';
		}
		ziel.appendChild( a );
		box.parentNode.removeChild( box );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
