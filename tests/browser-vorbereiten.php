<?php
/**
 * Testseite für einen Browsertest vorbereiten. Nur auf localhost, ändert Einstellungen und Seiten.
 *
 * Aufruf:  wp eval-file tests/browser-vorbereiten.php <modus> <cookie-datei>
 *   eigen            eigenes Formular, Freitext        (browser-test.mjs, browser-backend.mjs)
 *   angebote         eigenes Formular, Auswahl         (browser-angebote.mjs)
 *   fluent           Fluent Forms, Freitext            (browser-fluent.mjs)
 *   fluent-angebote  Fluent Forms, Auswahl             (browser-angebote.mjs)
 *   fluent-alt       wie fluent-angebote, aber mit dem Markup der älteren Fassung des Snippets (gbw-*)
 *   fuss             eigenes Formular, Ziel für den Fußlink wie bei Oxygen (browser-fusslink.mjs)
 *   pruefung         Eintrag mit markanten Werten      (browser-pruefung.mjs)
 *
 * Die Cookie-Datei bekommt eine Anmeldung als Admin für die Testseite.
 *
 * @package FinesFinestWiderrufsbutton
 */

// phpcs:ignoreFile -- Testskript.

if ( ! defined( 'ABSPATH' ) || 'localhost' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	echo "Nur auf localhost.\n";
	exit( 1 );
}
$modus  = isset( $args[0] ) ? $args[0] : 'eigen';
$datei  = isset( $args[1] ) ? $args[1] : '';
$fluent = 0 === strpos( $modus, 'fluent' );

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ffwb\\_rl\\_%' OR option_name LIKE '\\_transient%ffwb\\_%'" );
foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'numberposts' => -1, 'name' => 'vertrag-widerrufen' ) ) as $p ) {
	wp_delete_post( $p->ID, true );
}
delete_option( 'ffwb_seite_id' );
wp_cache_flush();

$roh = array_merge(
	FFWB_Settings::defaults(),
	array(
		'formular'          => $fluent ? 'fluent' : 'eigen',
		'formular_id'       => 0,
		'postfach'          => 'kontakt@test-widerruf.example',
		'absender_name'     => 'Testfirma Widerruf',
		'firma'             => 'Testfirma',
		'gruss_name'        => 'Fine',
		'vertragspartnerin' => 'Fine Test, Testfirma',
		'anschrift'         => 'Testfirma · Teststraße 5 · 10115 Berlin',
		'angebote'          => false !== strpos( $modus, 'angebote' ) || 'fluent-alt' === $modus ? "Fruehling | Kurs Frühling #Start\nBeratung | Beratung Paket 3.0\nLang | Ein Angebot mit einem ziemlich langen Namen für schmale Bildschirme und kleine Telefone" : '',
	)
);
if ( 'fuss' === $modus ) {
	$roh['fuss_ziel'] = '#div_block-12-34';
}
if ( 'pruefung' === $modus ) {
	$roh['testkopie'] = 'testkopie-x5k@kopie-test.example';
}
$e = FFWB_Settings::pruefen( $roh );
if ( $e['fehler'] ) {
	echo 'Einstellungen: ' . wp_json_encode( $e['fehler'] ) . "\n";
	exit( 1 );
}
FFWB_Settings::speichern( $e['werte'] );
FFWB_Settings::reset();
$erg = FFWB_Einrichtung::ausfuehren();
wp_update_post( array( 'ID' => $erg['seite']['id'], 'post_status' => 'publish' ) );

if ( $fluent ) {
	// Das Formular kann von einem früheren Lauf stammen: Markup auf die gewünschte Fassung bringen.
	$fid = (int) FFWB_Settings::get( 'formular_id' );
	$f   = $wpdb->prefix . 'fluentform_forms';
	$j   = $wpdb->get_var( $wpdb->prepare( "SELECT form_fields FROM $f WHERE id = %d", $fid ) );
	$j   = 'fluent-alt' === $modus
		? str_replace( array( 'ffw-', 'data-ffw=' ), array( 'gbw-', 'data-gbw=' ), $j )
		: str_replace( array( 'gbw-', 'data-gbw=' ), array( 'ffw-', 'data-ffw=' ), $j );
	$wpdb->update( $f, array( 'form_fields' => $j ), array( 'id' => $fid ) );
	$m = $wpdb->prefix . 'fluentform_form_meta';
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, value FROM $m WHERE form_id = %d AND meta_key = 'formSettings'", $fid ) ) as $r ) {
		$v = 'fluent-alt' === $modus ? str_replace( 'ffw-', 'gbw-', $r->value ) : str_replace( 'gbw-', 'ffw-', $r->value );
		$wpdb->update( $m, array( 'value' => $v ), array( 'id' => $r->id ) );
	}
}
if ( 'pruefung' === $modus ) {
	$_SERVER['REMOTE_ADDR'] = '203.0.113.99';
	$ts                     = (string) ( time() - 60 );
	$r                      = FFWB_Formular::annehmen( array( 'ffwb_vorname' => 'Zacharias', 'ffwb_nachname' => 'Quellenhuber', 'ffwb_email' => 'markant.person-9q7@personen-test.example', 'ffwb_vertrag' => 'GEHEIMVERTRAG-Q7X9', 'ffwb_datum' => '', 'ffwb_zusatz' => '', 'ffwb_ts' => $ts, 'ffwb_tsig' => FFWB_Formular::signatur( 'ts|' . $ts ) ) );
	echo 'Eintrag: ' . ( $r['ok'] ? 'ok' : 'fehlt' ) . "\n";
	foreach ( array( 'ffwb_bausteine', 'ffwb_pruefung_zustimmung', 'ffwb_pruefung_stelle', 'ffwb_pruefung_zugang', 'ffwb_pruefung_vermerk', 'ffwb_testlauf_fake_aufrufe', 'ffwb_testlauf_fake_paket' ) as $o ) {
		delete_option( $o );
	}
}

if ( '' !== $datei ) {
	$admin = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
	$bis   = time() + DAY_IN_SECONDS;
	$token = WP_Session_Tokens::get_instance( $admin )->create( $bis );
	$c     = array();
	foreach ( array( AUTH_COOKIE => 'auth', LOGGED_IN_COOKIE => 'logged_in' ) as $name => $art ) {
		$c[] = array( 'name' => $name, 'value' => wp_generate_auth_cookie( $admin, $bis, $art, $token ), 'domain' => 'localhost', 'path' => '/' );
	}
	file_put_contents( $datei, wp_json_encode( $c ) );
}
echo 'Bereit: ' . $modus . ', Seite ' . $erg['seite']['id'] . ', Formular ' . (int) FFWB_Settings::get( 'formular_id' ) . "\n";
