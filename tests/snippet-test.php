<?php
/**
 * Snippet-Erkennung: Läuft das WPCode-Snippet (Funktion ffw_c), bleibt das Plugin still.
 *
 * Aufruf in einem eigenen Prozess:  wp eval-file tests/snippet-test.php
 * Simuliert das Snippet mit FFW_CFG und ffw_c(), übernimmt die Werte einmal und prüft,
 * dass das Plugin weder Mails schickt noch Fußlink oder Formular ausgibt. Stellt danach alles wieder her.
 *
 * @package FinesFinestWiderrufsbutton
 */

// phpcs:ignoreFile -- Testskript.

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'FFWB_Plugin' ) ) {
	echo "Plugin nicht geladen.\n";
	return;
}

$GLOBALS['ffwb_st'] = array( 'ok' => 0, 'fehler' => 0, 'mails' => 0, 'aktionen' => 0 );

function ffwb_st_pruef( $bed, $name ) {
	if ( $bed ) {
		++$GLOBALS['ffwb_st']['ok'];
	} else {
		++$GLOBALS['ffwb_st']['fehler'];
		echo "FEHLER: $name\n";
	}
}

global $wpdb;
$ffwb_st_opt = $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE 'ffwb\\_%'", ARRAY_A );
$ffwb_st_max = (int) $wpdb->get_var( "SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}ffwb_eintraege" );

add_filter( 'pre_wp_mail', function () { ++$GLOBALS['ffwb_st']['mails']; return true; }, 1 );
add_action( 'ffwb_nach_widerruf', function () { ++$GLOBALS['ffwb_st']['aktionen']; } );

try {
	// Vorher: Plugin aktiv, eigenes Formular, eingerichtet.
	delete_option( 'ffwb_snippet_uebernommen' );
	delete_option( 'ffwb_snippet_gesehen' );
	$roh = array_merge(
		FFWB_Settings::all(),
		array(
			'formular'          => 'eigen',
			'postfach'          => 'kontakt@test-widerruf.example',
			'absender_name'     => 'Testfirma Widerruf',
			'firma'             => 'Testfirma',
			'gruss_name'        => 'Fine',
			'vertragspartnerin' => 'Fine Test',
			'anschrift'         => 'Testfirma · Teststraße 5 · 10115 Berlin',
		)
	);
	unset( $roh['_fehler'] );
	FFWB_Settings::speichern( FFWB_Settings::pruefen( $roh )['werte'] );
	FFWB_Settings::reset();
	ffwb_st_pruef( ! FFWB_Plugin::still(), 'Ohne Snippet nicht still' );

	// Snippet „startet“ in diesem Aufruf.
	define(
		'FFW_CFG',
		array(
			'formular_id'   => 3,
			'seite_slug'    => 'vertrag-widerrufen',
			'postfach'      => 'post@snippet-kundin.example',
			'absender_name' => 'Snippet Kundin',
			'firma'         => 'Snippet GmbH',
			'gruss_name'    => 'Kim',
			'anschrift'     => 'Snippet GmbH · Weg 1 · 20095 Hamburg',
			'ansprache'     => 'sie',
			'absender'      => 'wir',
			'farbe_haupt'   => '#224466',
			'bremse'        => array( 'ip_stunde' => 7 ),
		)
	);
	// Eine übrig gebliebene Konstante schaltet das Plugin nicht stumm.
	ffwb_st_pruef( ! FFWB_Plugin::still(), 'FFW_CFG allein: nicht still' );
	FFWB_Snippet::erkennen();
	ffwb_st_pruef( ! get_option( 'ffwb_snippet_uebernommen' ) && ! FFWB_Snippet::kuerzlich(), 'FFW_CFG allein: keine Übernahme' );

	// Snippet läuft nur auf der Website: Das Backend weiß nur, wann es zuletzt lief.
	$ffwb_st_hinweis = function () {
		$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
		wp_set_current_user( $admin[0]->ID );
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'plugins' );
		ob_start();
		FFWB_Admin::hinweise();
		$GLOBALS['current_screen'] = null;
		return ob_get_clean();
	};
	$ffwb_st_lauf = time() - 3 * HOUR_IN_SECONDS;
	update_option( 'ffwb_snippet_gesehen', $ffwb_st_lauf, false );
	$h = $ffwb_st_hinweis();
	ffwb_st_pruef( 1 === preg_match( '/last ran on|lief zuletzt am/', $h ) && false !== strpos( $h, wp_date( get_option( 'time_format' ), $ffwb_st_lauf ) ), 'Kürzlich gesehen: Hinweis mit Uhrzeit' );
	ffwb_st_pruef( ! preg_match( '/is still running|läuft noch der alte/', $h ), 'Kürzlich gesehen: behauptet nicht, dass es noch läuft' );
	ffwb_st_pruef( ! preg_match( '/form number|Formularnummer/', $h ), 'Kein Zusatz zur älteren Fassung' );
	update_option( 'ffwb_snippet_art', 'aelter', false );
	ffwb_st_pruef( 1 === preg_match( '/form number|Formularnummer/', $ffwb_st_hinweis() ), 'Ältere Fassung zuletzt gesehen: Zusatz da' );
	delete_option( 'ffwb_snippet_art' );
	delete_option( 'ffwb_snippet_gesehen' );
	wp_set_current_user( 0 );

	function ffw_c( $k ) {
		return isset( FFW_CFG[ $k ] ) ? FFW_CFG[ $k ] : null;
	}
	ffwb_st_pruef( FFWB_Plugin::still(), 'Mit ffw_c still' );
	$h = $ffwb_st_hinweis();
	ffwb_st_pruef( 1 === preg_match( '/is still running|läuft noch der alte/', $h ) && false === strpos( $h, 'page=wpcode' ), 'Läuft: klarer Hinweis, ohne WPCode kein Link dorthin' );
	ffwb_st_pruef( 'fuss_snippet' === FFWB_Status::pruefungen()['fuss']['code'] && null === FFWB_Status::pruefungen()['fuss']['ok'], 'Status: Link kommt vom alten Widerrufsbutton' );
	function WPCode() {}
	wp_set_current_user( 0 );

	FFWB_Snippet::erkennen();
	FFWB_Settings::reset();
	ffwb_st_pruef( 'fluent' === FFWB_Settings::get( 'formular' ) && 3 === (int) FFWB_Settings::get( 'formular_id' ), 'Übernahme: Fluent mit Nummer 3' );
	ffwb_st_pruef( 'sie' === FFWB_Settings::get( 'ansprache' ) && '#224466' === FFWB_Settings::get( 'farbe_haupt' ), 'Übernahme: Werte' );
	// F4: Eigene Angaben im Plugin bleiben, das Snippet füllt nur leere Felder und Beispielwerte.
	ffwb_st_pruef( 'kontakt@test-widerruf.example' === FFWB_Settings::get( 'postfach' ) && 'Testfirma' === FFWB_Settings::get( 'firma' ) && 'Fine' === FFWB_Settings::get( 'gruss_name' ), 'F4: eigene Angaben im Plugin bleiben' );
	$ffwb_st_n = new ReflectionMethod( 'FFWB_Snippet', 'nehmen' );
	$ffwb_st_n->setAccessible( true );
	ffwb_st_pruef( ! $ffwb_st_n->invoke( null, 'Buchung', '', 'Buchung' ), 'F4: Beispielwert aus dem Snippet wird nicht übernommen' );
	ffwb_st_pruef( $ffwb_st_n->invoke( null, 'Kurs', 'Buchung', 'Buchung' ), 'F4: Snippet ersetzt Beispielwert im Plugin' );
	ffwb_st_pruef( $ffwb_st_n->invoke( null, 'Kurs', '', 'Buchung' ), 'F4: Snippet füllt leeres Feld' );
	ffwb_st_pruef( ! $ffwb_st_n->invoke( null, 'Kurs', 'Termin', 'Buchung' ), 'F4: Snippet überschreibt keine eigene Angabe' );
	ffwb_st_pruef( 7 === (int) FFWB_Settings::get( 'bremse' )['ip_stunde'], 'Übernahme: Bremse' );
	ffwb_st_pruef( 'Fine Test' === FFWB_Settings::get( 'vertragspartnerin' ), 'Übernahme: vorhandene Vertragspartnerin bleibt' );
	ffwb_st_pruef( (bool) get_option( 'ffwb_snippet_uebernommen' ), 'Übernahme gemerkt' );

	// Nur einmal: Änderungen danach bleiben.
	$roh              = FFWB_Settings::all();
	$roh['postfach']  = 'neu@snippet-kundin.example';
	unset( $roh['_fehler'] );
	FFWB_Settings::speichern( FFWB_Settings::pruefen( $roh )['werte'] );
	FFWB_Settings::reset();
	FFWB_Snippet::erkennen();
	FFWB_Settings::reset();
	ffwb_st_pruef( 'neu@snippet-kundin.example' === FFWB_Settings::get( 'postfach' ), 'Keine zweite Übernahme' );
	ffwb_st_pruef( FFWB_Snippet::kuerzlich(), 'Snippet kürzlich gesehen' );

	// Keine Mails, keine Einträge, keine Ausgabe.
	$_SERVER['REMOTE_ADDR'] = '203.0.113.200';
	$ts                     = (string) ( time() - 60 );
	$r                      = FFWB_Formular::annehmen( array( 'ffwb_vorname' => 'A', 'ffwb_nachname' => 'B', 'ffwb_email' => 'a@beispiel-kundin.example', 'ffwb_vertrag' => 'K', 'ffwb_ts' => $ts, 'ffwb_tsig' => FFWB_Formular::signatur( 'ts|' . $ts ) ) );
	ffwb_st_pruef( ! $r['ok'], 'Eigenes Formular nimmt nicht an' );
	FFWB_Fluent::eingang( 777001, array( 'names' => array( 'first_name' => 'A', 'last_name' => 'B' ), 'email' => 'a@beispiel-kundin.example', 'vertrag' => 'K' ), (object) array( 'id' => 3 ) );
	update_option( 'ffwb_offen', array( array( 'e' => 1, 'q' => 'eigen', 'z' => time() - 7200, 'g' => 'x' ) ), false );
	FFWB_Kern::sammelbericht_senden();
	ffwb_st_pruef( 0 === $GLOBALS['ffwb_st']['mails'], 'Keine Mail vom Plugin' );
	ffwb_st_pruef( 0 === $GLOBALS['ffwb_st']['aktionen'], 'Keine Action vom Plugin' );
	ffwb_st_pruef( is_array( get_option( 'ffwb_offen' ) ), 'Sammelbericht wartet' );
	ffwb_st_pruef( $ffwb_st_max === (int) $wpdb->get_var( "SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}ffwb_eintraege" ), 'Kein Eintrag gespeichert' );

	wp_set_current_user( 0 );
	ob_start();
	FFWB_Fuss::ausgabe();
	ffwb_st_pruef( '' === ob_get_clean(), 'Kein Fußlink' );
	ffwb_st_pruef( '' === do_shortcode( '[fines_finest_widerrufsbutton]' ), 'Shortcode leer für Besucher*innen' );

	$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
	wp_set_current_user( $admin[0]->ID );
	require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
	require_once ABSPATH . 'wp-admin/includes/screen.php';
	// Richtlinie 11: Hinweise nur auf der eigenen Seite und in der Plugin-Liste.
	foreach ( array( 'dashboard', 'edit-post', 'options-general', 'toplevel_page_wpcode' ) as $fremd ) {
		set_current_screen( $fremd );
		ob_start();
		FFWB_Admin::hinweise();
		ffwb_st_pruef( '' === ob_get_clean(), 'Kein Hinweis auf fremder Seite: ' . $fremd );
	}
	foreach ( array( 'plugins', 'toplevel_page_ffwb' ) as $eigen ) {
		set_current_screen( $eigen );
		ob_start();
		FFWB_Admin::hinweise();
		$h = ob_get_clean();
		ffwb_st_pruef( false !== strpos( $h, 'admin.php?page=wpcode' ) && false !== strpos( $h, 'ffwb-hinweis-snippet' ), 'Hinweis mit WPCode-Link auf ' . $eigen );
	}
	$GLOBALS['current_screen'] = null;
	ffwb_st_pruef( false !== strpos( do_shortcode( '[fines_finest_widerrufsbutton]' ), 'ffwb-redaktion' ), 'Shortcode-Hinweis für Redaktion' );
} catch ( \Throwable $t ) {
	++$GLOBALS['ffwb_st']['fehler'];
	echo 'AUSNAHME: ' . $t->getMessage() . ' in ' . $t->getFile() . ':' . $t->getLine() . "\n";
}

// Wiederherstellen.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ffwb\\_%'" );
foreach ( $ffwb_st_opt as $o ) {
	$wpdb->insert( $wpdb->options, $o );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}ffwb_eintraege WHERE id > %d", $ffwb_st_max ) );
wp_clear_scheduled_hook( 'ffwb_sammelbericht' );
wp_cache_flush();

echo 'Snippet-Tests: ' . $GLOBALS['ffwb_st']['ok'] . ' bestanden, ' . $GLOBALS['ffwb_st']['fehler'] . " fehlgeschlagen.\n";
