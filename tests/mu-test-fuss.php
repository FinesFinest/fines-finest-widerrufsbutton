<?php
/**
 * Plugin Name: FFWB Test-Fußzeilen (nur lokale Testseite)
 * Description: Zeigt mit ?ffwb_fuss_test=<fall> eine kleine Seite mit einer bestimmten Fußzeile, für tests/browser-fusslink.mjs. Nach dem Test wieder entfernen.
 *
 * Zum Test nach wp-content/mu-plugins/ kopieren, danach löschen.
 *
 * @package FinesFinestWiderrufsbutton
 */

// phpcs:ignoreFile -- Testhilfe.

// Der eingebaute PHP-Server unter Windows beantwortet nur eine Anfrage gleichzeitig, das Plugin kann die
// eigene Startseite damit nicht abrufen. Mit FFWB_ABRUF_PORT geht der Abruf an einen zweiten Server.
add_filter(
	'pre_http_request',
	function ( $v, $args, $url ) {
		$port = (int) getenv( 'FFWB_ABRUF_PORT' );
		$haus = wp_parse_url( home_url() );
		if ( ! $port || 'localhost' !== $haus['host'] || 0 !== strpos( $url, home_url( '/' ) ) ) {
			return $v;
		}
		$args['headers']         = (array) $args['headers'];
		$args['headers']['Host'] = $haus['host'] . ':' . $haus['port'];
		return wp_remote_get( str_replace( ':' . $haus['port'], ':' . $port, $url ), $args );
	},
	10,
	3
);

add_action(
	'template_redirect',
	function () {
		$fall = isset( $_GET['ffwb_fuss_test'] ) ? sanitize_key( $_GET['ffwb_fuss_test'] ) : '';
		if ( '' === $fall || 'localhost' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return;
		}
		$imp    = '<a class="nachbar" style="color:#123456;font-size:15px" href="/impressum/">Impressum</a>';
		$sc     = '[fines_finest_widerrufslink]';
		$menue  = function ( $url, $ort ) {
			// Menü ohne Datenbank: wp_nav_menu_objects bekommt dieselben Objekte wie bei einem echten Menü.
			$punkt  = (object) array( 'ID' => 1, 'db_id' => 1, 'title' => 'Vertrag widerrufen', 'url' => $url, 'classes' => array(), 'menu_item_parent' => 0, 'object_id' => 1, 'object' => 'custom', 'type' => 'custom', 'target' => '', 'attr_title' => '', 'description' => '', 'xfn' => '', 'current' => false );
			$args   = (object) array( 'theme_location' => $ort, 'menu' => '', 'before' => '', 'after' => '', 'link_before' => '', 'link_after' => '', 'walker' => '' );
			$punkte = apply_filters( 'wp_nav_menu_objects', array( 1 => $punkt ), $args );
			return '<ul>' . walk_nav_menu_tree( $punkte, 1, $args ) . '</ul>';
		};
		$seite = FFWB_Fuss::seite();
		$link  = $seite ? get_permalink( $seite ) : '';
		$fuss  = '<footer>' . $imp . '</footer>';
		$kopf  = '';
		$inhalt = '<p>Inhalt</p>';
		switch ( $fall ) {
			case 'oxygen':
				$fuss = '<div id="div_block-12-34" style="display:flex;gap:20px;width:200px">' . $imp . '</div>';
				break;
			case 'reihe-oben':
			case 'reihe-mitte':
			case 'reihe-unten':
			case 'reihe-umbruch':
				// Fußzeile als Flex-Reihe mit mehreren Links, je nach Fall anders ausgerichtet.
				$lage = array( 'reihe-oben' => 'flex-start', 'reihe-mitte' => 'center', 'reihe-unten' => 'flex-end', 'reihe-umbruch' => 'flex-start' )[ $fall ];
				$fuss = '<footer><div style="display:flex;flex-wrap:wrap;gap:4px 20px;align-items:' . $lage . ( 'reihe-umbruch' === $fall ? ';width:230px' : '' ) . '"><a class="nachbar" href="/kontakt/">Kontakt</a>' . $imp . '<a class="nachbar" href="/datenschutz/">Datenschutz</a></div></footer>';
				break;
			case 'reihe-liste':
				$fuss = '<footer><ul style="display:flex;gap:20px;list-style:none;align-items:flex-start"><li><a class="nachbar" href="/kontakt/">Kontakt</a></li><li>' . $imp . '</li><li><a class="nachbar" href="/datenschutz/">Datenschutz</a></li></ul></footer>';
				break;
			case 'reihe-menue':
			case 'reihe-untereinander':
				// Wie ein WordPress-Menü: Der Abstand steckt in den Listenpunkten.
				$fuss = '<footer><ul style="list-style:none;' . ( 'reihe-menue' === $fall ? 'display:flex;gap:20px' : '' ) . '"><li><a class="nachbar" href="/kontakt/">Kontakt</a></li><li>' . $imp . '</li></ul></footer>';
				break;
			case 'reihe-icons':
				$icon = '<a class="nachbar" href="/profil/" aria-label="Profil"><svg width="44" height="44" style="display:block"></svg></a>';
				$fuss = '<footer><div style="display:flex;gap:20px;align-items:flex-start">' . $imp . $icon . $icon . '</div></footer>';
				break;
			case 'reihe-text':
				$fuss = '<footer><a class="nachbar" href="/kontakt/">Kontakt</a> ' . $imp . ' ' . do_shortcode( $sc ) . '</footer>';
				break;
			case 'reihe-eigen':
				$fuss = '<footer><div style="display:flex;gap:20px;align-items:flex-start">' . $imp . do_shortcode( $sc ) . '</div></footer>';
				break;
			case 'shortcode':
				$fuss = '<footer>' . $imp . do_shortcode( $sc ) . '</footer>';
				break;
			case 'oxygen-shortcode':
				$fuss = '<div id="div_block-12-34" style="display:flex;gap:20px">' . $imp . do_shortcode( $sc ) . '</div>';
				break;
			case 'block':
				$fuss = '<footer>' . $imp . do_blocks( '<!-- wp:fines-finest/widerrufslink /-->' ) . '</footer>';
				break;
			case 'navigation':
				$fuss = '<footer>' . $imp . '<ul>' . do_blocks( '<!-- wp:navigation-link {"label":"Vertrag widerrufen","url":"#ffwb-widerruf","kind":"custom"} /-->' ) . '</ul></footer>';
				break;
			case 'menue':
				$fuss = '<footer>' . $imp . $menue( '#ffwb-widerruf', 'footer' ) . '</footer>';
				break;
			case 'menue-seite':
				$fuss = '<footer>' . $imp . $menue( $link, 'footer-1' ) . '</footer>';
				break;
			case 'fussmenue-fremd':
				// Ein Menü, dessen Name nichts verrät: Nur das Skript sieht, dass es in der Fußzeile steht.
				$fuss = '<footer>' . $imp . $menue( $link, 'rechtliches' ) . '</footer>';
				break;
			case 'hauptmenue':
				$kopf = '<header>' . $menue( $link, 'primary' ) . '</header>';
				break;
			case 'doppelt':
				$inhalt = do_shortcode( $sc );
				$fuss   = '<footer>' . $imp . do_blocks( '<!-- wp:fines-finest/widerrufslink /-->' ) . '</footer>';
				break;
			case 'text-kopf':
				// Links im Text, im Kopf und im Hauptmenü, keiner in der Fußzeile.
				$kopf   = '<header>' . do_shortcode( $sc ) . '<nav>' . $menue( '#ffwb-widerruf', 'primary' ) . '</nav></header>';
				$inhalt = '<p>' . do_shortcode( $sc ) . '</p><p><a class="im-text" href="' . esc_url( $link ) . '">Vertrag widerrufen</a></p>';
				break;
			case 'fuss-doppelt':
				$fuss = '<footer>' . $imp . do_shortcode( $sc ) . do_blocks( '<!-- wp:fines-finest/widerrufslink /-->' ) . $menue( '#ffwb-widerruf', 'footer' ) . '</footer>';
				break;
			case 'schiebemenue':
				// Handymenü neben dem Bild. Das Theme nutzt dort dasselbe Menü wie in der Fußzeile.
				$kopf = '<style>body{overflow-x:hidden}.schieber{position:fixed;top:0;left:0;width:280px;height:100%;transform:translateX(-100%)}</style><div class="schieber">' . $menue( '#ffwb-widerruf', 'footer' ) . '</div>';
				break;
			case 'schiebemenue-fuss':
				$kopf = '<style>body{overflow-x:hidden}.schieber{position:fixed;top:0;left:0;width:280px;height:100%;transform:translateX(-100%)}</style>';
				$fuss = '<footer>' . $imp . '<div class="schieber">' . $menue( '#ffwb-widerruf', 'footer' ) . '</div></footer>';
				break;
			case 'zugeklappt':
				$fuss = '<footer>' . $imp . '<div style="height:0;overflow:hidden">' . do_shortcode( $sc ) . '</div></footer>';
				break;
			case 'einblenden-auto':
				$inhalt = '<div style="height:3000px">Lang</div><script>addEventListener("scroll",function(){document.querySelector("footer").style.opacity=1;});</script>';
				$fuss   = '<footer style="opacity:0">' . $imp . '</footer>';
				break;
			case 'einblenden':
				$inhalt = '<div style="height:3000px">Lang</div><script>addEventListener("scroll",function(){document.querySelector(".spaet").style.opacity=1;});</script>';
				$fuss   = '<footer>' . $imp . '<div class="spaet" style="opacity:0">' . do_shortcode( $sc ) . '</div></footer>';
				break;
			case 'versteckt':
				$fuss = '<footer>' . $imp . '<div style="display:none">' . do_shortcode( $sc ) . '</div></footer>';
				break;
			case 'verworfen':
				// Ein anderes Plugin rendert die Fußzeile und wirft das Ergebnis weg.
				do_shortcode( $sc );
				break;
			case 'handy':
				$kopf = '<style>.nur-breit{display:none}@media(min-width:800px){.nur-breit{display:block}}</style>';
				$fuss = '<footer>' . $imp . '<div class="nur-breit">' . do_shortcode( $sc ) . '</div></footer>';
				break;
		}
		if ( 0 === strpos( $fall, 'reihe-' ) ) {
			// Alle Links gleich groß, sonst stehen schon die Nachbarn nicht auf einer Höhe.
			$kopf = '<style>footer a{font-size:15px !important;line-height:1.5 !important}</style>';
		}
		status_header( 200 );
		echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Test</title>';
		wp_head();
		echo '</head><body>' . $kopf . '<main>' . $inhalt . '</main>' . $fuss;
		wp_footer();
		echo '</body></html>';
		exit;
	}
);
