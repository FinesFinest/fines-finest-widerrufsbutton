<?php
/**
 * Vertrags-Auswahl: Liste, Link, Formular ohne JavaScript, Mails, Fluent-Weg.
 *
 * Aufruf (nur lokale Testseite):  wp eval-file tests/angebote-test.php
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

/** Letzter Eintrag aus der Tabelle. */
function ffwb_at_letzter() {
	global $wpdb;
	return $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}ffwb_eintraege ORDER BY id DESC LIMIT 1", ARRAY_A );
}
/** Formular ausgeben, wahlweise mit POST-Daten. */
function ffwb_at_seite( $post = array(), $get = array() ) {
	$_POST                     = wp_slash( $post );
	$_GET                      = $get;
	$_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
	$html                      = do_shortcode( '[fines_finest_widerrufsbutton]' );
	$_POST                     = array();
	$_GET                      = array();
	$_SERVER['REQUEST_METHOD'] = 'GET';
	return $html;
}
/** Text der Bestätigung an eine Adresse. */
function ffwb_at_mail( $an ) {
	foreach ( array_reverse( FFWB_Test::$mails ) as $m ) {
		if ( in_array( $an, (array) $m['to'], true ) ) {
			return html_entity_decode( (string) $m['message'], ENT_QUOTES, 'UTF-8' );
		}
	}
	return '';
}

try {
	$text = "Fruehling | Kurs Frühling #Start\r\n\nBeratung-1 | Beratung Paket 3.0\nBeratung-2 | Beratung\n Mappe |  Mappe & \"Mehr\" ";

	// ------------------------------------------------------------------ 1. Liste einlesen
	$e = FFWB_Angebote::einlesen( $text );
	FFWB_Test::gleich( $e['fehler'], '', 'Liste ohne Fehler' );
	FFWB_Test::gleich( array_column( $e['liste'], 'kennung' ), array( 'Fruehling', 'Beratung-1', 'Beratung-2', 'Mappe' ), 'Kennungen, Leerzeilen und Leerraum' );
	FFWB_Test::gleich( $e['liste'][0]['name'], 'Kurs Frühling #Start', 'Name bleibt erhalten' );
	FFWB_Test::gleich( $e['liste'][3]['name'], 'Mappe & Mehr', 'Anführungszeichen raus, & bleibt' );
	FFWB_Test::gleich( FFWB_Angebote::einlesen( FFWB_Angebote::als_text( $e['liste'] ) )['liste'], $e['liste'], 'Text und zurück ist gleich' );
	FFWB_Test::gleich( FFWB_Angebote::einlesen( 'Großes Paket' )['liste'], array( array( 'kennung' => sanitize_title( 'Großes Paket' ), 'name' => 'Großes Paket' ) ), 'Nur Name: Kennung entsteht daraus' );
	FFWB_Test::gleich( FFWB_Angebote::einlesen( '' )['liste'], array(), 'Leer bleibt leer' );
	foreach ( array(
		"ok | Gut\nmit leer | X"             => '',
		'_anderes | X'                       => '',
		'<b> | X'                            => '',
		"\n\nabc |  "                        => 'angebote_name|3',
		'abc | ' . str_repeat( 'x', 101 )    => 'angebote_lang|1',
		"abc | Eins\nABC | Zwei"             => 'angebote_kennung_doppelt|2',
		"abc | Eins\nzwei | Eins: Teil"      => 'angebote_anfang|2',
		"abc | Eins\ndef | eins"             => 'angebote_doppelt|2',
		implode( "\n", array_map( function ( $i ) { return "k$i | Name $i"; }, range( 1, 101 ) ) ) => 'angebote_viele|101',
	) as $roh => $soll ) {
		FFWB_Test::gleich( FFWB_Angebote::einlesen( $roh )['fehler'], $soll, 'Fehler erkannt: ' . substr( $roh, 0, 20 ) );
	}
	$z = FFWB_Angebote::einlesen( "a | <script>alert(1)</script>Kurs" );
	FFWB_Test::pruef( false === strpos( $z['liste'][0]['name'], '<' ), 'Kein HTML im Namen' );

	// ------------------------------------------------------------------ 2. Leere Liste: alles wie in 1.0.0
	FFWB_Test::einrichten( array( 'angebote' => '' ) );
	$html = ffwb_at_seite( array(), array( 'vertrag' => 'Fruehling' ) );
	FFWB_Test::pruef( false === strpos( $html, 'ffwb_wahl' ) && false !== strpos( $html, 'name="ffwb_vertrag"' ), 'Leere Liste: Freitextfeld' );
	FFWB_Test::pruef( false === strpos( $html, 'Fruehling' ), 'Leere Liste: Link ändert nichts' );
	FFWB_Test::pruef( ! isset( FFWB_Texte::formular()['h_wahl'] ), 'Leere Liste: Prüfbaustein unverändert' );
	$r = FFWB_Test::eingang( 'frei@beispiel-kundin.example', '203.0.113.20', array( 'ffwb_wahl' => 'Fruehling' ) );
	FFWB_Test::pruef( true === $r['ok'], 'Leere Liste: alte Auswahl aus dem Cache schadet nicht' );
	FFWB_Test::gleich( ffwb_at_letzter()['vertrag'], 'Kurs Frühling', 'Leere Liste: Freitext zählt' );

	// ------------------------------------------------------------------ 3. Einstellungen
	$e = FFWB_Test::einrichten( array( 'angebote' => $text ) );
	FFWB_Test::pruef( empty( $e['fehler']['angebote'] ), 'Einstellungen nehmen die Liste an' );
	FFWB_Test::gleich( FFWB_Angebote::liste(), array( 'Fruehling' => 'Kurs Frühling #Start', 'Beratung-1' => 'Beratung Paket 3.0', 'Beratung-2' => 'Beratung', 'Mappe' => 'Mappe & Mehr' ), 'Liste gespeichert' );
	$e = FFWB_Settings::pruefen( array( 'angebote' => "ab | X\nzwei | " ) );
	FFWB_Test::gleich( $e['fehler']['angebote'], 'angebote_name|2', 'Fehler kommt in den Einstellungen an' );
	$m = new ReflectionMethod( 'FFWB_Admin', 'fehler_text' );
	$m->setAccessible( true );
	FFWB_Test::pruef( false !== strpos( $m->invoke( null, 'angebote_name|7' ), '7' ), 'Fehlertext nennt die Zeile' );
	wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	$_GET['tab'] = 'einstellungen';
	ob_start();
	FFWB_Admin::seite();
	$html = ob_get_clean();
	unset( $_GET['tab'] );
	FFWB_Test::pruef( (bool) preg_match( '/<textarea[^>]+angebote[^>]*>Fruehling \| Kurs Frühling #Start/u', $html ), 'Feld in den Einstellungen zeigt die Liste' );
	wp_set_current_user( 0 );

	// ------------------------------------------------------------------ 4. Link
	foreach ( array( 'Fruehling', 'fruehling', 'FRUEHLING' ) as $k ) {
		$html = ffwb_at_seite( array(), array( 'vertrag' => $k ) );
		FFWB_Test::pruef( (bool) preg_match( '/<option value="Fruehling"[^>]*selected/', $html ), 'Link wählt vor: ' . $k );
	}
	FFWB_Test::pruef( defined( 'DONOTCACHEPAGE' ), 'Seite mit Vorauswahl kommt nicht in den Cache' );
	foreach ( array( 'Unbekannt-XY', '"><script>alert(1)</script>', '_anderes', '', array( 'x' => 'Fruehling' ), str_repeat( 'A', 5000 ) ) as $k ) {
		$html = ffwb_at_seite( array(), array( 'vertrag' => $k ) );
		FFWB_Test::pruef( (bool) preg_match( '/<option value=""[^>]*selected/', $html ) && 1 === preg_match_all( '/ selected=/', $html ), 'Unbekannter Link: nichts vorgewählt' );
		FFWB_Test::pruef( false === strpos( $html, 'Unbekannt-XY' ) && false === strpos( $html, 'alert(1)' ) && false === strpos( $html, 'AAAAAAAA' ), 'Unbekannter Link: nichts ausgegeben' );
	}

	// ------------------------------------------------------------------ 5. Zusammenführen und Zerlegen
	foreach ( array(
		array( 'Fruehling', '', 'Kurs Frühling #Start' ),
		array( 'Fruehling', 'Kurs Frühling #Start', 'Kurs Frühling #Start' ),
		array( 'Fruehling', 'nur Teil 2', 'Kurs Frühling #Start: nur Teil 2' ),
		array( 'Fruehling', 'Kurs Frühling #Start: nur Teil 2', 'Kurs Frühling #Start: nur Teil 2' ),
		array( '_anderes', 'Rechnung 17', 'Rechnung 17' ),
		array( '', 'Rechnung 17', 'Rechnung 17' ),
		array( 'gibtsnicht', 'Rechnung 17', 'Rechnung 17' ),
		array( '_anderes', '', '' ),
		array( 'gibtsnicht', '', '' ),
		array( array( 'x' ), 'Rechnung 17', 'Rechnung 17' ),
	) as $f ) {
		FFWB_Test::gleich( FFWB_Angebote::zusammen( $f[0], $f[1] ), $f[2], 'Zusammen: ' . wp_json_encode( $f ) );
	}
	FFWB_Test::gleich( FFWB_Angebote::zerlegen( 'Beratung Paket 3.0' ), array( 'Beratung-1', '' ), 'Zerlegen: längster Name gewinnt' );
	FFWB_Test::gleich( FFWB_Angebote::zerlegen( 'Beratung: Mai' ), array( 'Beratung-2', 'Mai' ), 'Zerlegen: Name und Zusatz' );
	FFWB_Test::gleich( FFWB_Angebote::zerlegen( 'Kurs Herbst' ), array( '_anderes', 'Kurs Herbst' ), 'Zerlegen: Freitext' );
	FFWB_Test::gleich( FFWB_Angebote::zerlegen( '' ), array( '', '' ), 'Zerlegen: leer' );
	FFWB_Test::gleich( FFWB_Angebote::bereinigen( 'Beratung Paket 3.0' ), 'Beratung Paket 3.0', 'Bereinigen: Name bleibt' );
	FFWB_Test::gleich( FFWB_Angebote::bereinigen( 'Kurs Frühling #Start: www.evil.com' ), 'Kurs Frühling #Start: www evil com', 'Bereinigen: Zusatz ohne Link' );
	FFWB_Test::gleich( FFWB_Angebote::bereinigen( 'www.evil.com' ), 'www evil com', 'Bereinigen: Freitext ohne Link' );

	// ------------------------------------------------------------------ 6. Absenden bis zur Mail
	$faelle = array(
		array( 'Fruehling', '', 'Kurs Frühling #Start' ),
		array( 'fruehling', '', 'Kurs Frühling #Start' ),
		array( 'Beratung-1', '', 'Beratung Paket 3.0' ),
		array( 'Mappe', '', 'Mappe & Mehr' ),
		array( 'Fruehling', 'nur Teil 2', 'Kurs Frühling #Start: nur Teil 2' ),
		array( '_anderes', 'Rechnung 17', 'Rechnung 17' ),
		array( 'gibtsnicht', 'Rechnung 18', 'Rechnung 18' ),
		array( null, 'Kurs Herbst', 'Kurs Herbst' ),
	);
	foreach ( $faelle as $i => $f ) {
		FFWB_Test::bremse_leeren();
		$an    = "wahl$i@beispiel-kundin.example";
		$extra = array( 'ffwb_vertrag' => $f[1] );
		if ( null !== $f[0] ) {
			$extra['ffwb_wahl'] = $f[0];
		}
		$r = FFWB_Test::eingang( $an, '203.0.113.' . ( 30 + $i ), $extra );
		FFWB_Test::gleich( $r['ok'], true, "Absenden $i: angenommen" );
		$z = ffwb_at_letzter();
		FFWB_Test::pruef( $an === $z['email'] && $f[2] === $z['vertrag'], "Absenden $i: gespeichert", $z['email'] . ' / ' . $z['vertrag'] );
		FFWB_Test::pruef( false !== strpos( ffwb_at_mail( $an ), $f[2] ), "Absenden $i: Name in der Bestätigung" );
	}
	foreach ( array( '', '_anderes', 'gibtsnicht' ) as $i => $wahl ) {
		$vorher = ffwb_at_letzter()['id'];
		$n      = count( FFWB_Test::$mails );
		$r      = FFWB_Test::eingang( "leer$i@beispiel-kundin.example", '203.0.113.50', array( 'ffwb_wahl' => $wahl, 'ffwb_vertrag' => '' ) );
		FFWB_Test::pruef( false === $r['ok'] && ! empty( $r['fehler']['vertrag'] ), 'Ohne Vertrag kein Erfolg: „' . $wahl . '“' );
		FFWB_Test::pruef( $vorher === ffwb_at_letzter()['id'] && count( FFWB_Test::$mails ) === $n, 'Ohne Vertrag nichts gespeichert: „' . $wahl . '“' );
	}
	// Zu lange Angaben gehen gekürzt durch, nie verloren.
	FFWB_Test::bremse_leeren();
	$r = FFWB_Test::eingang( 'lang@beispiel-kundin.example', '203.0.113.60', array( 'ffwb_wahl' => 'Fruehling', 'ffwb_vertrag' => str_repeat( 'ä', 400 ) ) );
	FFWB_Test::pruef( true === $r['ok'] && 0 === strpos( ffwb_at_letzter()['vertrag'], 'Kurs Frühling #Start: ää' ), 'Sehr langer Zusatz wird gekürzt, nicht abgelehnt' );

	// ------------------------------------------------------------------ 7. Weg ohne JavaScript
	$basis = array( 'ffwb_schritt' => '1', 'ffwb_vorname' => 'Erika', 'ffwb_nachname' => 'Muster', 'ffwb_email' => 'nojs@beispiel-kundin.example', 'ffwb_datum' => '' );
	$html  = ffwb_at_seite( $basis + array( 'ffwb_wahl' => 'Beratung-1', 'ffwb_vertrag' => '' ) );
	FFWB_Test::pruef( (bool) preg_match( '/type="hidden"[^>]*name="ffwb_vertrag"[^>]*value="Beratung Paket 3\.0"/', $html ), 'Ohne JS: Schritt 2 trägt den Namen' );
	FFWB_Test::pruef( false === strpos( $html, 'name="ffwb_wahl"' ), 'Ohne JS: Schritt 2 ohne Auswahl' );
	$html = ffwb_at_seite( $basis + array( 'ffwb_wahl' => '', 'ffwb_vertrag' => '' ) );
	FFWB_Test::pruef( (bool) preg_match( '/<select[^>]+aria-invalid="true"/', $html ) && false !== strpos( $html, FFWB_Texte::formular()['f_wahl'] ), 'Ohne JS: Fehler an der Auswahl' );
	$html = ffwb_at_seite( $basis + array( 'ffwb_wahl' => '_anderes', 'ffwb_vertrag' => '' ) );
	FFWB_Test::pruef( ! preg_match( '/<select[^>]+aria-invalid="true"/', $html ) && false !== strpos( $html, FFWB_Texte::formular()['f_anderes'] ), 'Ohne JS: Fehler am Freitext' );
	$html = ffwb_at_seite( array( 'ffwb_vorname' => '' ) + $basis + array( 'ffwb_wahl' => 'Mappe', 'ffwb_vertrag' => 'Rest <b>' ) );
	FFWB_Test::pruef( (bool) preg_match( '/<option value="Mappe"[^>]*selected/', $html ) && false !== strpos( $html, 'value="Rest' ) && false === strpos( $html, '<b>' ), 'Ohne JS: Eingaben bleiben nach Fehler' );
	$html = ffwb_at_seite( array( 'ffwb_schritt' => 'zurueck', 'ffwb_vertrag' => 'Beratung: Mai' ) + $basis );
	FFWB_Test::pruef( (bool) preg_match( '/<option value="Beratung-2"[^>]*selected/', $html ) && false !== strpos( $html, 'value="Mai"' ), 'Ohne JS: Zurück stellt die Auswahl her' );

	// ------------------------------------------------------------------ 8. Filter für Add-ons
	$f = function ( $l ) { $l[] = array( 'kennung' => 'extra', 'name' => 'Aus Add-on' ); $l[] = array( 'kennung' => 'bö se', 'name' => 'Falsch' ); return $l; };
	add_filter( 'ffwb_angebote', $f );
	FFWB_Test::gleich( array_slice( FFWB_Angebote::liste(), -1, 1, true ), array( 'extra' => 'Aus Add-on' ), 'Filter ergänzt, Ungültiges fällt weg' );
	remove_filter( 'ffwb_angebote', $f );
	foreach ( array( function () { throw new Exception( 'kaputt' ); }, function () { return null; }, function () { return 'x'; } ) as $i => $f ) {
		add_filter( 'ffwb_angebote', $f );
		FFWB_Test::gleich( count( FFWB_Angebote::liste() ), 4, "Kaputter Filter $i ändert nichts" );
		remove_filter( 'ffwb_angebote', $f );
	}
	FFWB_Test::gleich( FFWB_Hooks::letzter_fehler()['hook'], 'ffwb_angebote', 'Fehler im Filter ist gemerkt' );

	// ------------------------------------------------------------------ 9. Sie-Form
	FFWB_Test::einrichten( array( 'angebote' => $text, 'ansprache' => 'sie' ) );
	$html = ffwb_at_seite();
	FFWB_Test::pruef( false !== strpos( $html, 'wählen Sie „Anderes oder ich weiß es nicht“' ) && false !== strpos( $html, 'in Ihren Worten' ), 'Sie-Form' );
} catch ( \Throwable $t ) {
	++FFWB_Test::$fehler;
	echo 'AUSNAHME: ' . $t->getMessage() . ' in ' . $t->getFile() . ':' . $t->getLine() . "\n";
}

FFWB_Test::wiederherstellen();
echo 'Angebotstests: ' . FFWB_Test::$ok . ' bestanden, ' . FFWB_Test::$fehler . " fehlgeschlagen.\n";
