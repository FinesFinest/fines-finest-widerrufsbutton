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

FFWB_Test::sichern();
$ffwb_ft_seite = get_option( 'ffwb_seite_id' );

/** Zähler wie bei einem neuen Seitenaufruf. */
function ffwb_ft_neu() {
	foreach ( array( 'selbst' => 0, 'fertig' => false ) as $k => $v ) {
		$p = new ReflectionProperty( 'FFWB_Fuss', $k );
		$p->setAccessible( true );
		$p->setValue( null, $v );
	}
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
		FFWB_Test::pruef( 0 === strpos( ffwb_ft_auto(), '<template id="ffwb-fuss-ersatz">' ), "$name: automatischer Link tritt zurück" );
	}
	ffwb_ft_neu();
	$m = FFWB_Fuss::menue( array( ffwb_ft_punkt( '#ffwb-widerruf' ), ffwb_ft_punkt( '/kontakt/', 'Kontakt' ) ), $menue );
	FFWB_Test::pruef( 2 === count( $m ) && $url === $m[0]->url && '/kontakt/' === $m[1]->url, 'Menüpunkt bekommt die Adresse, andere bleiben' );
	FFWB_Test::pruef( 0 === strpos( ffwb_ft_auto(), '<template' ), 'Menüpunkt: automatischer Link tritt zurück' );
	foreach ( array( array( 'footer', $url, 'Vertrag widerrufen', true ), array( 'footer', untrailingslashit( $url ), ' Vertrag&nbsp;widerrufen ', true ), array( 'primary', $url, 'Vertrag widerrufen', false ), array( 'footer', $url, 'Widerruf', false ), array( 'footer', home_url( '/agb/' ), 'Vertrag widerrufen', false ) ) as $i => $f ) {
		ffwb_ft_neu();
		FFWB_Fuss::menue( array( ffwb_ft_punkt( $f[1], $f[2] ) ), (object) array( 'theme_location' => $f[0], 'menu' => '' ) );
		FFWB_Test::gleich( 0 === strpos( ffwb_ft_auto(), '<template' ), $f[3], "Normaler Menüpunkt $i" );
	}
	ffwb_ft_neu();
	$n = FFWB_Fuss::navigation( '<li><a class="x" href="#ffwb-widerruf"><span>Vertrag widerrufen</span></a></li>', array( 'attrs' => array( 'url' => '#ffwb-widerruf' ) ) );
	FFWB_Test::pruef( false !== strpos( $n, 'href="' . esc_url( $url ) . '"' ) && false !== strpos( $n, 'ffwb-link' ), 'Navigations-Block' );
	FFWB_Test::gleich( FFWB_Fuss::navigation( '<li>x</li>', array( 'attrs' => array( 'url' => '/x/' ) ) ), '<li>x</li>', 'Navigations-Block: andere Links bleiben' );

	// Rendern ohne Anzeige (Seitenkopf, Vorschautext) lässt den automatischen Link stehen.
	ffwb_ft_neu();
	$f = function () use ( $sc ) { do_shortcode( $sc ); };
	add_action( 'wp_head', $f, 1 );
	ob_start();
	@do_action( 'wp_head' );
	ob_end_clean();
	remove_action( 'wp_head', $f, 1 );
	FFWB_Test::pruef( false === strpos( ffwb_ft_auto(), '<template' ), 'Rendern im Seitenkopf zählt nicht' );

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
	FFWB_Test::gleich( FFWB_Fuss::zaehlen( '<div id="fuss-kasten">' )['ziel'], true, 'Ziel gefunden' );
	FFWB_Test::gleich( FFWB_Fuss::zaehlen( '<div id="fuss-kasten-2">' )['ziel'], false, 'Ziel fehlt' );

	// ------------------------------------------------------------------ 4. Statusprüfung mit vorgetäuschter Startseite
	$antwort = null;
	add_filter( 'pre_http_request', function ( $v, $args, $ziel ) use ( &$antwort ) {
		return 0 === strpos( $ziel, home_url( '/' ) ) ? $antwort : new WP_Error( 'gesperrt', 'Test' );
	}, 10, 3 );
	$seite = function ( $body, $code = 200 ) {
		return array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	};
	foreach ( array(
		'fuss_html_ok'      => array( $seite( '<body id="fuss-kasten">' . $l . '</body>' ), true ),
		'fuss_html_fehlt'   => array( $seite( '<body></body>' ), false ),
		'fuss_html_mehrere' => array( $seite( "<body>$l$l</body>" ), null ),
	) as $code => $x ) {
		$antwort = $x[0];
		FFWB_Fuss::auslieferung( true );
		$z = FFWB_Status::pruefungen()['fuss_html'];
		FFWB_Test::pruef( $code === $z['code'] && $x[1] === $z['ok'], 'Status: ' . $code, $z['code'] );
		FFWB_Test::pruef( '' !== FFWB_Admin::status_text( $z ), 'Statustext: ' . $code );
	}
	FFWB_Test::gleich( FFWB_Status::pruefungen()['fuss_ziel']['code'], 'fuss_ziel_fehlt', 'Status: Ziel fehlt auf der Startseite' );
	foreach ( array( new WP_Error( 'x', 'Zeitlimit' ), $seite( 'Anmeldung nötig', 401 ), $seite( 'Wartung', 503 ), $seite( '<body>abgeschnitten' ) ) as $i => $x ) {
		$antwort = $x;
		FFWB_Fuss::auslieferung( true );
		$z = FFWB_Status::pruefungen()['fuss_html'];
		FFWB_Test::pruef( 'fuss_html_unklar' === $z['code'] && null === $z['ok'], "Nicht prüfbar $i: unklar statt Fehler" );
	}
	delete_transient( FFWB_Fuss::HTML_TRANSIENT );
	FFWB_Test::pruef( ! isset( FFWB_Status::pruefungen()['fuss_html'] ), 'Ohne Auftrag kein Abruf' );
} catch ( \Throwable $t ) {
	++FFWB_Test::$fehler;
	echo 'AUSNAHME: ' . $t->getMessage() . ' in ' . $t->getFile() . ':' . $t->getLine() . "\n";
}

FFWB_Test::wiederherstellen();
echo 'Fußlinktests: ' . FFWB_Test::$ok . ' bestanden, ' . FFWB_Test::$fehler . " fehlgeschlagen.\n";
