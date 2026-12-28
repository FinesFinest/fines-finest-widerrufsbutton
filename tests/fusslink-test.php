<?php
/**
 * Link „Vertrag widerrufen“: automatisch, Shortcode, Block, Menüpunkt und Prüfung am ausgelieferten HTML.
 *
 * Aufruf (nur lokale Testseite):  wp eval-file tests/fusslink-test.php
 *
 * @package FinesFinestWiderrufsbutton
 */

// phpcs:ignoreFile -- Testskript.

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'FFWB_Plugin' ) ) {
	echo "Plugin nicht geladen.\n";
	return;
}
require_once __DIR__ . '/helfer.php';

global $wpdb;
FFWB_Test::sichern();
$ffwb_ft_seite = get_option( 'ffwb_seite_id' );

/** Zähler wie bei einem neuen Seitenaufruf. */
function ffwb_ft_neu() {
	$p = new ReflectionProperty( 'FFWB_Fuss', 'fertig' );
	$p->setAccessible( true );
	$p->setValue( null, false );
}
/** Automatischer Link. */
function ffwb_ft_auto() {
	ob_start();
	FFWB_Fuss::ausgabe();
	return ob_get_clean();
}
function ffwb_ft_punkt( $url, $titel = 'Vertrag widerrufen' ) {
	return (object) array( 'ID' => 1, 'title' => $titel, 'url' => $url, 'classes' => array() );
}

try {
	$admin = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
	foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'numberposts' => -1, 'name' => 'vertrag-widerrufen' ) ) as $p ) {
		wp_delete_post( $p->ID, true );
	}
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Vertrag widerrufen', 'post_name' => 'vertrag-widerrufen', 'post_content' => '[fines_finest_widerrufsbutton]' ) );
	FFWB_Test::$seiten[] = $id;
	update_option( 'ffwb_seite_id', $id, false );
	FFWB_Test::einrichten( array( 'fuss_ziel' => '#fuss-kasten' ) );
	wp_set_current_user( 0 );
	$sc    = '[fines_finest_widerrufslink]';
	$block = '<!-- wp:fines-finest/widerrufslink /-->';
	$menue = (object) array( 'theme_location' => 'footer', 'menu' => '' );

	// ------------------------------------------------------------------ 1. Entwurf
	ffwb_ft_neu();
	FFWB_Test::gleich( do_shortcode( $sc ) . do_blocks( $block ) . ffwb_ft_auto(), '', 'Entwurf: Besucher*innen sehen nichts' );
	FFWB_Test::gleich( FFWB_Fuss::menue( array( ffwb_ft_punkt( '#ffwb-widerruf' ) ), $menue ), array(), 'Entwurf: Menüpunkt fehlt' );
	FFWB_Test::gleich( FFWB_Fuss::navigation( '<li><a href="#ffwb-widerruf">Vertrag widerrufen</a></li>', array( 'attrs' => array( 'url' => '#ffwb-widerruf' ) ) ), '', 'Entwurf: Navigation ohne Punkt' );
	FFWB_Test::pruef( ! isset( FFWB_Status::pruefungen( true )['fuss_html'] ), 'Entwurf: keine Prüfung am HTML' );
	wp_set_current_user( $admin );
	FFWB_Test::pruef( false !== strpos( do_shortcode( $sc ), 'nur für dich sichtbar' ), 'Entwurf: Redaktion sieht den Grund' );
	wp_set_current_user( 0 );

	// ------------------------------------------------------------------ 2. Live
	wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	$url = get_permalink( $id );
	ffwb_ft_neu();
	$a = ffwb_ft_auto();
	FFWB_Test::pruef( false !== strpos( $a, 'id="ffwb-fuss-link"' ) && false === strpos( $a, '<template' ), 'Live: automatischer Link' );
	FFWB_Test::gleich( ffwb_ft_auto(), '', 'Live: nur einmal' );
	foreach ( array( 'Shortcode' => $sc, 'Block' => $block ) as $name => $code ) {
		ffwb_ft_neu();
		$h = 'Block' === $name ? do_blocks( $code ) : do_shortcode( $code );
		FFWB_Test::gleich( substr_count( $h, '<a ' ), 1, "$name: ein Link" );
		FFWB_Test::pruef( false !== strpos( $h, 'href="' . esc_url( $url ) . '"' ) && false !== strpos( $h, '>Vertrag widerrufen</a>' ), "$name: Adresse und Text" );
		FFWB_Test::pruef( 0 === strpos( ffwb_ft_auto(), '<div id="ffwb-fuss"' ), "$name: automatischer Link steht trotzdem im HTML" );
	}
	ffwb_ft_neu();
	$m = FFWB_Fuss::menue( array( ffwb_ft_punkt( '#ffwb-widerruf' ), ffwb_ft_punkt( '/kontakt/', 'Kontakt' ) ), $menue );
	FFWB_Test::pruef( 2 === count( $m ) && $url === $m[0]->url && '/kontakt/' === $m[1]->url, 'Menüpunkt bekommt die Adresse, andere bleiben' );
	FFWB_Test::pruef( 0 === strpos( ffwb_ft_auto(), '<div id="ffwb-fuss"' ), 'Menüpunkt: automatischer Link steht trotzdem im HTML' );
	FFWB_Test::gleich( (array) FFWB_Fuss::menue( array( ffwb_ft_punkt( $url ) ), $menue )[0], (array) ffwb_ft_punkt( $url ), 'Normaler Menüpunkt zur Seite bleibt, wie er ist' );
	ffwb_ft_neu();
	$n = FFWB_Fuss::navigation( '<li><a class="x" href="#ffwb-widerruf"><span>Vertrag widerrufen</span></a></li>', array( 'attrs' => array( 'url' => '#ffwb-widerruf' ) ) );
	FFWB_Test::pruef( false !== strpos( $n, 'href="' . esc_url( $url ) . '"' ) && false !== strpos( $n, 'ffwb-link' ), 'Navigations-Block' );
	FFWB_Test::gleich( FFWB_Fuss::navigation( '<li>x</li>', array( 'attrs' => array( 'url' => '/x/' ) ) ), '<li>x</li>', 'Navigations-Block: andere Links bleiben' );

	// Live, aber mit einem Hinweis nur für die Redaktion: Der Zusatz sagt, dass alle den Link sehen.
	$voll = get_option( 'ffwb_settings' );
	update_option( 'ffwb_settings', array_merge( $voll, array( 'farbe_haupt' => 'kaputt' ) ) );
	FFWB_Settings::reset();
	wp_set_current_user( $admin );
	FFWB_Test::pruef( false !== strpos( do_shortcode( $sc ), '(für alle sichtbar, diesen Hinweis siehst nur du: ' ), 'Zusatz am live geschalteten Link', do_shortcode( $sc ) );
	wp_set_current_user( 0 );
	FFWB_Test::pruef( false !== strpos( do_shortcode( $sc ), '>Vertrag widerrufen</a>' ), 'Besucher*innen sehen den Zusatz nicht' );
	update_option( 'ffwb_settings', $voll );
	FFWB_Settings::reset();

	// Einstellungen unvollständig: nichts für Besucher*innen, wie beim automatischen Link.
	FFWB_Test::einrichten( array( 'postfach' => '' ) );
	ffwb_ft_neu();
	FFWB_Test::gleich( do_shortcode( $sc ) . ffwb_ft_auto(), '', 'Unvollständige Einstellungen: kein Link' );
	FFWB_Test::einrichten( array( 'fuss_ziel' => '#fuss-kasten' ) );

	// Plugin still: kein zweiter Link neben dem Snippet.
	add_filter( 'ffwb_still', '__return_true' );
	ffwb_ft_neu();
	FFWB_Test::gleich( do_shortcode( $sc ) . do_blocks( $block ) . ffwb_ft_auto(), '', 'Still: kein Link' );
	FFWB_Test::gleich( FFWB_Fuss::menue( array( ffwb_ft_punkt( '#ffwb-widerruf' ) ), $menue ), array(), 'Still: kein Menüpunkt' );
	remove_filter( 'ffwb_still', '__return_true' );

	// ------------------------------------------------------------------ 3. Zählen im HTML
	$l = '<a href="' . esc_url( $url ) . '">Vertrag widerrufen</a>';
	// Zuerst, denn PHP merkt sich übersetzte Ausdrücke. PHP gibt bei schwierigem HTML auf: unklar statt „fehlt“.
	$grenze = ini_set( 'pcre.backtrack_limit', '50' );
	$jit    = ini_set( 'pcre.jit', '0' );
	$z      = FFWB_Fuss::zaehlen( '<body>' . '<a href="/x/">' . str_repeat( 'lang ', 500 ) . '</a>' . $l . '</body>' );
	ini_set( 'pcre.backtrack_limit', $grenze );
	ini_set( 'pcre.jit', $jit );
	FFWB_Test::gleich( array( $z['anzahl'], isset( $z['grund'] ) ? $z['grund'] : '' ), array( null, 'html' ), 'Abbruch beim Durchsuchen: unklar' );
	foreach ( array(
		'kein Link'             => array( '<p>Vertrag widerrufen</p>', 0 ),
		'ein Link'              => array( $l, 1 ),
		'mit Element im Link'   => array( '<a class="x" href=\'' . esc_url( $url ) . "'><span>Vertrag\n widerrufen</span></a>", 1 ),
		'relative Adresse'      => array( '<a href="' . wp_make_link_relative( $url ) . '">Vertrag widerrufen</a>', 1 ),
		'zwei Links'            => array( $l . $l, 2 ),
		'Ersatz zählt nicht'    => array( $l . '<template id="ffwb-fuss-ersatz">' . $l . '</template>', 1 ),
		'Kommentar und Skript'  => array( '<!-- ' . $l . ' --><script>var x=\'' . $l . '\';</script>', 0 ),
		'anderer Text'          => array( '<a href="' . esc_url( $url ) . '">Mehr</a>', 0 ),
		'andere Adresse'        => array( '<a href="https://anderswo.example/vertrag-widerrufen/">Vertrag widerrufen</a>', 0 ),
	) as $name => $x ) {
		FFWB_Test::gleich( FFWB_Fuss::zaehlen( '<html><body>' . $x[0] . '</body></html>' )['anzahl'], $x[1], 'Zählen: ' . $name );
	}
	$auto = '<a id="ffwb-fuss-link" href="' . esc_url( $url ) . '">Vertrag widerrufen</a>';
	foreach ( array(
		'nur automatisch'           => array( $auto, array( 1, true, 0 ) ),
		'im Text und automatisch'   => array( "<main>$l</main>$auto", array( 2, true, 0 ) ),
		'in der Fußzeile'           => array( "<footer class=\"x\">$l</footer>$auto", array( 2, true, 1 ) ),
		'doppelt in der Fußzeile'   => array( "<footer>$l$l</footer>$auto", array( 3, true, 2 ) ),
		'nur im Text'               => array( "<main>$l</main><footer></footer>", array( 1, false, 0 ) ),
	) as $name => $x ) {
		$z = FFWB_Fuss::zaehlen( '<body>' . $x[0] . '</body>' );
		FFWB_Test::gleich( array( $z['anzahl'], $z['auto'], $z['fuss'] ), $x[1], 'Zählen genau: ' . $name );
	}
	FFWB_Test::gleich( FFWB_Fuss::zaehlen( '<div id="fuss-kasten">' )['ziel'], true, 'Ziel gefunden' );
	FFWB_Test::gleich( FFWB_Fuss::zaehlen( '<div id="fuss-kasten-2">' )['ziel'], false, 'Ziel fehlt' );

	// ------------------------------------------------------------------ 4. Statusprüfung mit vorgetäuschter Startseite
	$antwort = null;
	add_filter( 'pre_http_request', function ( $v, $args, $ziel ) use ( &$antwort ) {
		$GLOBALS['ffwb_ft_abrufe'][] = $ziel;
		if ( is_callable( $antwort ) ) {
			return $antwort( $ziel, $args );
		}
		return 0 === strpos( $ziel, home_url( '/' ) ) ? $antwort : new WP_Error( 'gesperrt', 'Test' );
	}, 10, 3 );
	$seite = function ( $body, $code = 200 ) {
		return array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	};
	foreach ( array(
		'fuss_html_ok'      => array( $seite( '<body id="fuss-kasten"><footer>' . $l . '</footer>' . $auto . '</body>' ), true ),
		'fuss_html_ausserhalb' => array( $seite( "<body><main>$l</main><footer></footer></body>" ), null ),
		'fuss_html_fehlt'   => array( $seite( '<body></body>' ), false ),
		'fuss_html_mehrere' => array( $seite( "<body><footer>$l$l</footer></body>" ), null ),
	) as $code => $x ) {
		$antwort = $x[0];
		FFWB_Fuss::auslieferung( true );
		$z = FFWB_Status::pruefungen()['fuss_html'];
		FFWB_Test::pruef( $code === $z['code'] && $x[1] === $z['ok'], 'Status: ' . $code, $z['code'] );
		FFWB_Test::pruef( '' !== FFWB_Admin::status_text( $z ), 'Statustext: ' . $code );
		$f = FFWB_Status::pruefungen()['fuss'];
		FFWB_Test::pruef( 'fuss_live' === $f['code'] && ( in_array( $code, array( 'fuss_html_fehlt', 'fuss_html_ausserhalb' ), true ) ? null : true ) === $f['ok'], "Zeile daneben bei $code", var_export( $f['ok'], true ) );
		ob_start();
		FFWB_Admin::status_box( true );
		$h = ob_get_clean();
		FFWB_Test::pruef( false !== strpos( $h, 'ffwb-status-fuss_html' ) && ( 'fuss_html_fehlt' !== $code || ! preg_match( '/ffwb-status-fuss(_html)?"><span class="ffwb-ok/', $h ) ), "Reiter Einrichtung bei $code" );
	}
	FFWB_Test::gleich( FFWB_Status::pruefungen()['fuss_ziel']['code'], 'fuss_ziel_fehlt', 'Status: Ziel fehlt auf der Startseite' );
	foreach ( array( new WP_Error( 'x', 'Zeitlimit' ), $seite( 'Anmeldung nötig', 401 ), $seite( 'Wartung', 503 ), $seite( '<body>abgeschnitten' ) ) as $i => $x ) {
		$antwort = $x;
		FFWB_Fuss::auslieferung( true );
		$z = FFWB_Status::pruefungen()['fuss_html'];
		FFWB_Test::pruef( 'fuss_html_unklar' === $z['code'] && null === $z['ok'], "Nicht prüfbar $i: unklar statt Fehler" );
	}

	// ------------------------------------------------------------------ 5. Weiterleitungen, Sperre, Gründe
	$haus = wp_parse_url( home_url() );
	$host = $haus['host'] . ( isset( $haus['port'] ) ? ':' . $haus['port'] : '' );
	$um   = function ( $ort ) use ( $seite, $auto ) {
		return function ( $ziel ) use ( $ort, $seite, $auto ) {
			if ( home_url( '/' ) === $ziel ) {
				return array_merge( $seite( '', 301 ), array( 'headers' => array( 'location' => $ort ) ) );
			}
			return $seite( "<body>$auto</body>" );
		};
	};
	foreach ( array(
		'eigene Unterseite'      => array( home_url( '/start/' ), '' ),
		'relativ'                => array( '/start/', '' ),
		'mit www'                => array( 'http://www.' . $host . '/', '' ),
		'http zu https'          => array( 'https://' . $host . '/', '' ),
		'fremder Host'           => array( 'http://anderswo.example/', 'umleitung' ),
		'internes Netz'          => array( 'http://169.254.169.254/latest/', 'umleitung' ),
		'eigener Name am Anfang' => array( 'http://' . $haus['host'] . '.anderswo.example/', 'umleitung' ),
		'eigener Name als Nutzer' => array( 'http://' . $haus['host'] . '@anderswo.example/', 'umleitung' ),
		'anderer Port'           => array( 'http://' . $haus['host'] . ':22/', 'umleitung' ),
		'kein Web'               => array( 'file:///etc/passwd', 'umleitung' ),
		'im Kreis'               => array( home_url( '/' ), 'umleitung' ),
	) as $name => $x ) {
		$antwort                   = $um( $x[0] );
		$GLOBALS['ffwb_ft_abrufe'] = array();
		$z                         = FFWB_Fuss::auslieferung( true );
		FFWB_Test::gleich( array( $z['grund'], $z['anzahl'] ), array( $x[1], '' === $x[1] ? 1 : null ), "Weiterleitung $name" );
		FFWB_Test::pruef( count( $GLOBALS['ffwb_ft_abrufe'] ) <= 4 && ! preg_grep( '/anderswo|169\.254|:22|^file/', $GLOBALS['ffwb_ft_abrufe'] ), "Weiterleitung $name: kein fremder Abruf", implode( ' ', $GLOBALS['ffwb_ft_abrufe'] ) );
	}
	// Von https zurück auf http geht das Plugin nicht mit.
	$antwort = function ( $ziel ) use ( $seite, $auto, $host ) {
		if ( home_url( '/' ) === $ziel ) {
			return array_merge( $seite( '', 301 ), array( 'headers' => array( 'location' => 'https://' . $host . '/' ) ) );
		}
		return 0 === strpos( $ziel, 'https:' ) ? array_merge( $seite( '', 301 ), array( 'headers' => array( 'location' => 'http://' . $host . '/x/' ) ) ) : $seite( "<body>$auto</body>" );
	};
	FFWB_Test::gleich( FFWB_Fuss::auslieferung( true )['grund'], 'umleitung', 'Weiterleitung von https auf http' );
	// Die Startseite fragt selbst den Status ab: Der zweite Abruf unterbleibt.
	$GLOBALS['ffwb_ft_abrufe'] = array();
	$innen                     = null;
	$antwort                   = function () use ( $seite, $auto, &$innen ) {
		if ( count( $GLOBALS['ffwb_ft_abrufe'] ) < 5 ) {
			$innen = FFWB_Fuss::auslieferung( true );
		}
		return $seite( "<body>$auto</body>" );
	};
	$z = FFWB_Fuss::auslieferung( true );
	FFWB_Test::gleich( array( count( $GLOBALS['ffwb_ft_abrufe'] ), $innen['grund'], $z['anzahl'] ), array( 1, 'laeuft', 1 ), 'Verschachtelter Abruf gesperrt' );
	FFWB_Test::pruef( ! get_transient( FFWB_Fuss::SPERRE ) && 1 === FFWB_Fuss::auslieferung()['anzahl'], 'Sperre wieder weg, gutes Ergebnis bleibt' );
	foreach ( array( 'abruf', 'umleitung', 'laeuft', 'html', 'unvollstaendig', 'http 401', 'http 403', 'http 500', 'http 503' ) as $g ) {
		$x = FFWB_Admin::status_text( array( 'code' => 'fuss_html_unklar', 'grund' => $g, 'zeit' => time() ) );
		FFWB_Test::pruef( ! preg_match( '/\b(abruf|umleitung|laeuft|unvollstaendig|http \d+|privates Fenster)\b/', wp_strip_all_tags( $x ) ), "Grund in Worten: $g", $x );
	}
	delete_transient( FFWB_Fuss::HTML_TRANSIENT );
	FFWB_Test::pruef( null === FFWB_Status::pruefungen()['fuss']['ok'], 'Ohne Prüfung nicht grün' );
	FFWB_Test::pruef( ! isset( FFWB_Status::pruefungen()['fuss_html'] ), 'Ohne Auftrag kein Abruf' );

	// ------------------------------------------------------------------ 6. Deinstallation: Menüpunkte nur mit Haken
	$roh = file_get_contents( FFWB_DIR . 'uninstall.php' );
	FFWB_Test::pruef( 1 === preg_match( '/function ffwb_uninstall_site\(\).*?\n}\n/s', $roh, $fn ), 'Funktion der Deinstallation gefunden' );
	eval( str_replace( 'DROP TABLE IF EXISTS', 'SELECT 1 FROM', $fn[0] ) );
	$mid  = wp_create_nav_menu( 'Fuss ' . wp_rand() );
	$punkt = function ( $u ) use ( $mid ) {
		return wp_update_nav_menu_item( $mid, 0, array( 'menu-item-title' => 'Vertrag widerrufen', 'menu-item-url' => $u, 'menu-item-type' => 'custom', 'menu-item-status' => 'publish' ) );
	};
	$p1  = $punkt( '#ffwb-widerruf' );
	$p2  = $punkt( home_url( '/#ffwb-widerruf' ) );
	$p3  = $punkt( home_url( '/kontakt/' ) );
	$opt = $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE 'ffwb\\_%'", ARRAY_A );
	foreach ( array( 0 => array( true, true, true ), 1 => array( false, false, true ) ) as $haken => $soll ) {
		update_option( 'ffwb_settings', array( 'eintraege_loeschen' => $haken ) );
		ffwb_uninstall_site();
		clean_post_cache( $p1 );
		clean_post_cache( $p2 );
		FFWB_Test::gleich( array( (bool) get_post( $p1 ), (bool) get_post( $p2 ), (bool) get_post( $p3 ) ), $soll, 'Deinstallation, Menüpunkte, Haken ' . $haken );
	}
	wp_delete_nav_menu( $mid );
	wp_cache_flush();
} catch ( \Throwable $t ) {
	++FFWB_Test::$fehler;
	echo 'AUSNAHME: ' . $t->getMessage() . ' in ' . $t->getFile() . ':' . $t->getLine() . "\n";
}

FFWB_Test::wiederherstellen();
echo 'Fußlinktests: ' . FFWB_Test::$ok . ' bestanden, ' . FFWB_Test::$fehler . " fehlgeschlagen.\n";
