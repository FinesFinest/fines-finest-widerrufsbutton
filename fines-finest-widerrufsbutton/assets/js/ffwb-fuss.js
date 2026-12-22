/**
 * Fines Finest Widerrufsbutton: Link „Vertrag widerrufen“ in die Fußzeile neben das Impressum setzen
 * und dessen Aussehen übernehmen. Ohne Skript bleibt der Link unter der Fußzeile stehen.
 *
 * Es soll genau ein Link zu sehen sein: Steht schon ein selbst gesetzter Link da (Block, Shortcode,
 * Menüpunkt), bleibt der automatische weg. Ist der selbst gesetzte nicht zu sehen, springt er ein.
 */
( function () {
	'use strict';
	function sichtbar( el ) {
		return el.getClientRects().length > 0 && 'hidden' !== window.getComputedStyle( el ).visibility;
	}
	function imFuss( el, ziel ) {
		return !! el.closest( 'footer, [role="contentinfo"]' ) || !! ( ziel && ziel.contains( el ) );
	}
	function adresse( url ) {
		return String( url ).replace( /#.*$/, '' ).replace( /^https?:/i, '' ).replace( /\/$/, '' ).toLowerCase();
	}
	function start() {
		var cfg = window.ffwbFuss || {};
		var vorrat = document.getElementById( 'ffwb-fuss-ersatz' );
		var box = document.getElementById( 'ffwb-fuss' );
		var ziel = null;
		if ( cfg.ziel ) {
			try {
				ziel = document.querySelector( cfg.ziel );
			} catch ( e ) {
				ziel = null;
			}
		}
		// Selbst gesetzte Links. Sind mehrere zugleich zu sehen, bleibt der in der Fußzeile.
		var da = [].filter.call( document.querySelectorAll( 'a.ffwb-link, .ffwb-link-menue > a' ), sichtbar );
		if ( da.length > 1 ) {
			var bleibt = da.filter( function ( el ) {
				return imFuss( el, ziel );
			} ).pop() || da[ da.length - 1 ];
			da.forEach( function ( el ) {
				if ( el !== bleibt ) {
					( el.closest( '.ffwb-link-block, .ffwb-link-menue, .wp-block-navigation-item' ) || el ).style.display = 'none';
				}
			} );
		}
		if ( ! da.length && vorrat && vorrat.content ) {
			vorrat.parentNode.insertBefore( vorrat.content.cloneNode( true ), vorrat );
			box = document.getElementById( 'ffwb-fuss' );
		}
		var a = document.getElementById( 'ffwb-fuss-link' );
		if ( box && a && ! da.length ) {
			// Ein normaler Link zur selben Seite in der Fußzeile, etwa aus einem Menü.
			da = [].filter.call( document.querySelectorAll( 'a[href]' ), function ( el ) {
				return el !== a && imFuss( el, ziel ) && adresse( el.href ) === adresse( a.href ) && /vertrag\s+widerrufen/i.test( el.textContent ) && sichtbar( el );
			} );
		}
		if ( da.length ) {
			if ( box ) {
				box.parentNode.removeChild( box );
			}
			return;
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
		if ( /flex/.test( window.getComputedStyle( ziel ).display ) ) {
			// Der Link ist ein zusätzliches Element: umbrechen statt aus der Zeile laufen.
			ziel.style.flexWrap = 'wrap';
			ziel.style.rowGap = '4px';
		}
		box.parentNode.removeChild( box );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
