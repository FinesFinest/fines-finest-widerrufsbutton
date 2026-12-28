/**
 * Fines Finest Widerrufsbutton: Link „Vertrag widerrufen“ in die Fußzeile neben das Impressum setzen
 * und dessen Aussehen übernehmen. Ohne Skript bleibt der Link unter der Fußzeile stehen.
 *
 * In der Fußzeile soll genau ein Link zu sehen sein: Steht dort ein selbst gesetzter (Block, Shortcode,
 * Menüpunkt) und ist er zu sehen, tritt der automatische zurück. Links im Text, im Kopf und im
 * Hauptmenü fasst das Skript nie an.
 */
( function () {
	'use strict';

	// Ist das Element wirklich zu sehen? Nicht ausgeblendet, nicht aus dem Bild geschoben (Handymenüs
	// stecken oft per transform neben der Seite), nicht in einem zugeklappten Bereich.
	function sichtbar( el ) {
		var r = [].filter.call( el.getClientRects(), function ( x ) {
			return x.width > 1 && x.height > 1;
		} )[ 0 ];
		if ( ! r || 'visible' !== window.getComputedStyle( el ).visibility ) {
			return false;
		}
		var k = { l: r.left, r: r.right, o: r.top, u: r.bottom };
		var fest = false;
		for ( var e = el; e && e !== document.body && e !== document.documentElement; e = e.parentElement ) {
			var c = window.getComputedStyle( e );
			if ( 0 === parseFloat( c.opacity ) ) {
				return false;
			}
			fest = fest || 'fixed' === c.position;
			if ( e !== el && 'inline' !== c.display ) {
				var b = e.getBoundingClientRect();
				if ( /hidden|clip/.test( c.overflowX ) ) {
					k.l = Math.max( k.l, b.left );
					k.r = Math.min( k.r, b.right );
				}
				if ( /hidden|clip/.test( c.overflowY ) ) {
					k.o = Math.max( k.o, b.top );
					k.u = Math.min( k.u, b.bottom );
				}
			}
		}
		if ( k.r - k.l < 2 || k.u - k.o < 2 ) {
			return false;
		}
		var breite = document.documentElement.clientWidth;
		if ( fest ) {
			return k.r > 0 && k.l < breite && k.u > 0 && k.o < window.innerHeight;
		}
		return k.r + window.pageXOffset > 0 && k.l + window.pageXOffset < breite && k.u + window.pageYOffset > 0;
	}

	function adresse( url ) {
		return String( url ).replace( /#.*$/, '' ).replace( /^https?:/i, '' ).replace( /\/$/, '' ).toLowerCase();
	}

	function start() {
		var cfg = window.ffwbFuss || {};
		var box = document.getElementById( 'ffwb-fuss' );
		var a = document.getElementById( 'ffwb-fuss-link' );
		if ( ! box || ! a ) {
			return;
		}
		var stil = a.getAttribute( 'style' ) || '';
		var ziel = null;
		if ( cfg.ziel ) {
			try {
				ziel = document.querySelector( cfg.ziel );
			} catch ( e ) {
				ziel = null;
			}
		}

		// Fußzeile der Website. Die Fußzeile eines einzelnen Beitrags zählt nicht.
		function imFuss( el ) {
			if ( ziel && ziel.contains( el ) ) {
				return true;
			}
			var f = el.closest( 'footer, [role="contentinfo"], #colophon, #footer, .site-footer' );
			return !! f && ! f.closest( 'article, blockquote, header' );
		}

		// Selbst gesetzte Links in der Fußzeile, auch normale Links zur selben Seite, etwa aus einem Menü.
		function eigene() {
			return [].filter.call( document.querySelectorAll( 'a[href]' ), function ( el ) {
				return el !== a && imFuss( el ) && adresse( el.href ) === adresse( a.href ) && ( el.matches( '.ffwb-link, .ffwb-link-menue > a' ) || /vertrag\s+widerrufen/i.test( el.textContent ) );
			} );
		}

		var verborgen = [];
		function verbergen( el ) {
			verborgen.push( [ el, el.getAttribute( 'style' ) ] );
			el.style.setProperty( 'display', 'none', 'important' );
		}
		function huelle( el ) {
			var h = el.closest( '.ffwb-link-block, .ffwb-link-menue, .wp-block-navigation-item, li' );
			return h && 1 === h.querySelectorAll( 'a' ).length ? h : el;
		}
		function gross( el ) {
			el.style.fontWeight = '700';
			el.style.display = 'inline-flex';
			el.style.alignItems = 'center';
			el.style.minHeight = '44px';
		}

		// Erste Textzeile, unabhängig von der Tippfläche darum.
		function textzeile( el ) {
			var b = document.createRange();
			b.selectNodeContents( el );
			return [].filter.call( b.getClientRects(), function ( x ) {
				return x.width > 1 && x.height > 1;
			} )[ 0 ] || el.getBoundingClientRect();
		}
		function textmitte( el ) {
			var r = textzeile( el );
			return ( r.top + r.bottom ) / 2;
		}

		// In Menüs steckt jeder Link in einem eigenen Listenpunkt. Der zusätzliche Link stünde dort ohne
		// Abstand am Impressum. Steht er nach dem Umbruch in einer eigenen Zeile, braucht er keinen.
		function abruecken( el, nachbar ) {
			function luecke() {
				var x = textzeile( el );
				var y = textzeile( nachbar );
				var k = el.getBoundingClientRect();
				var m = ( y.top + y.bottom ) / 2;
				return m > k.top && m < k.bottom ? Math.max( x.left - y.right, y.left - x.right ) : null;
			}
			var l = luecke();
			if ( null !== l && l < 12 ) {
				el.style.marginInlineStart = '16px';
				if ( null === luecke() ) {
					el.style.marginInlineStart = '';
				}
			}
		}

		// Die Tippfläche ist höher als eine Textzeile. Der Text soll trotzdem auf einer Höhe mit den Links
		// daneben stehen. Die Tippfläche wächst dafür nach unten oder oben, ohne andere Links zu überdecken.
		function ausrichten( el, eltern ) {
			var bereich = eltern.closest( 'ul, ol, nav' ) || eltern;
			var links = [].filter.call( bereich.querySelectorAll( 'a[href]' ), function ( x ) {
				// Bilder und Icons sind höher als Text und zählen nicht.
				return x !== el && x.textContent.trim() && sichtbar( x );
			} );
			function abstand() {
				var k = el.getBoundingClientRect();
				var m = textmitte( el );
				return links.reduce( function ( summe, x ) {
					var r = x.getBoundingClientRect();
					var daneben = r.bottom > k.top + 1 && r.top < k.bottom - 1 && ( r.right <= k.left + 1 || r.left >= k.right - 1 );
					return summe + ( daneben ? Math.abs( textmitte( x ) - m ) : 0 );
				}, 0 );
			}
			var beste = 'center';
			var wert = abstand();
			[ 'flex-start', 'flex-end' ].forEach( function ( lage ) {
				if ( wert <= 1 ) {
					return;
				}
				el.style.alignItems = lage;
				var neu = abstand();
				if ( neu < wert - 1 ) {
					wert = neu;
					beste = lage;
				}
			} );
			el.style.alignItems = beste;
		}

		// Automatischen Link neben das Impressum setzen. Ist er dort nicht zu sehen, bleibt er unter der Fußzeile.
		function setzen() {
			var ort = ziel;
			if ( ! ort || ! ort.getClientRects().length ) {
				var imp = [].filter.call( document.querySelectorAll( 'a[href*="impressum"]' ), function ( el ) {
					return imFuss( el ) && sichtbar( el );
				} )[ 0 ];
				ort = imp ? imp.parentNode : null;
			}
			if ( ort ) {
				var v = ort.querySelector( 'a:not(#ffwb-fuss-link)' );
				if ( v ) {
					a.className = v.className;
					a.removeAttribute( 'style' );
					var c = window.getComputedStyle( v );
					[ 'color', 'fontSize', 'fontWeight', 'fontFamily', 'textDecoration', 'letterSpacing', 'lineHeight' ].forEach( function ( k ) {
						a.style[ k ] = c[ k ];
					} );
				}
				if ( cfg.fett ) {
					gross( a );
				}
				if ( a.parentNode !== ort ) {
					ort.appendChild( a );
				}
				if ( /flex/.test( window.getComputedStyle( ort ).display ) ) {
					// Der Link ist ein zusätzliches Element: umbrechen statt aus der Zeile laufen.
					ort.style.flexWrap = 'wrap';
					ort.style.rowGap = '4px';
				}
				if ( sichtbar( a ) ) {
					verbergen( box );
					var davor = [].filter.call( ort.querySelectorAll( 'a[href]' ), function ( x ) {
						return x !== a && sichtbar( x );
					} ).pop();
					if ( davor ) {
						a.style.marginInlineStart = '';
						abruecken( a, davor );
					}
					if ( cfg.fett ) {
						ausrichten( a, ort );
					}
					return;
				}
			}
			a.className = '';
			a.setAttribute( 'style', stil );
			if ( a.parentNode !== box ) {
				box.appendChild( a );
			}
		}

		function ordnen() {
			if ( document.activeElement === a ) {
				// Umhängen nähme dem Link den Fokus der Tastatur.
				return;
			}
			verborgen.reverse().forEach( function ( x ) {
				if ( null === x[ 1 ] ) {
					x[ 0 ].removeAttribute( 'style' );
				} else {
					x[ 0 ].setAttribute( 'style', x[ 1 ] );
				}
			} );
			verborgen = [];
			var da = eigene().filter( sichtbar );
			if ( ! da.length ) {
				setzen();
				return;
			}
			verbergen( a );
			verbergen( box );
			da.slice( 1 ).forEach( function ( el ) {
				verbergen( huelle( el ) );
			} );
			if ( cfg.fett ) {
				gross( da[ 0 ] );
				ausrichten( da[ 0 ], huelle( da[ 0 ] ).parentNode );
			}
		}

		var warten = 0;
		function spaeter() {
			window.clearTimeout( warten );
			warten = window.setTimeout( ordnen, 200 );
		}
		ordnen();
		window.addEventListener( 'load', spaeter );
		window.addEventListener( 'resize', spaeter );
		// Manche Themes blenden die Fußzeile erst beim Scrollen ein.
		window.addEventListener( 'scroll', spaeter, { passive: true } );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
