<?php
/**
 * Ältere Fassung des Snippets (GBW_*, gbw_*): Das Plugin bleibt still und übernimmt die lesbaren Werte.
 *
 * Aufruf in einem eigenen Prozess:  wp eval-file tests/snippet-alt-test.php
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
$ffwb_sa_last = get_option( 'gbw_last' );

try {
	$admin = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
	delete_option( 'ffwb_snippet_uebernommen' );
	delete_option( 'ffwb_snippet_gesehen' );
	delete_option( FFWB_Settings::OPTION );
	FFWB_Settings::reset();

	// Nur Konstanten (zum Beispiel in der wp-config.php), Snippet aus: Das Plugin muss arbeiten.
	define( 'GBW_FORM_ID', 41 );
	define( 'GBW_SLUG', 'widerruf-alt' );
	define( 'GBW_INFO', 'post@alte-fassung.example' );
	FFWB_Test::pruef( ! FFWB_Plugin::still(), 'Konstanten allein schalten das Plugin nicht stumm' );
	FFWB_Snippet::erkennen();
	FFWB_Test::pruef( ! get_option( 'ffwb_snippet_uebernommen' ) && ! FFWB_Snippet::kuerzlich(), 'Konstanten allein: keine Übernahme' );

	// Snippet läuft.
	function gbw_clean( $v, $max ) {
		return substr( (string) $v, 0, $max );
	}
	FFWB_Test::pruef( FFWB_Plugin::still(), 'Ältere Fassung läuft: still' );
	FFWB_Snippet::erkennen();
	FFWB_Settings::reset();
	FFWB_Test::gleich( (int) FFWB_Settings::get( 'formular_id' ), 41, 'Übernahme: Formularnummer' );
	FFWB_Test::gleich( FFWB_Settings::get( 'formular' ), 'fluent', 'Übernahme: Fluent' );
	FFWB_Test::gleich( FFWB_Settings::get( 'seite_slug' ), 'widerruf-alt', 'Übernahme: Adresse der Seite' );
	FFWB_Test::gleich( FFWB_Settings::get( 'postfach' ), 'post@alte-fassung.example', 'Übernahme: Postfach' );
	FFWB_Test::pruef( FFWB_Snippet::kuerzlich(), 'Kürzlich gesehen' );
	FFWB_Test::pruef( count( FFWB_Settings::fehlt() ) > 0, 'Fehlende Angaben bleiben als fehlend gemeldet' );

	// Keine Mail, kein Eintrag, kein Fußlink, kein Formular.
	global $wpdb;
	$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege" );
	$r = FFWB_Test::eingang( 'alt@beispiel-kundin.example' );
	FFWB_Test::pruef( ! $r['ok'], 'Eigenes Formular nimmt nicht an' );
	FFWB_Fluent::eingang( 777002, array( 'names' => array( 'first_name' => 'A', 'last_name' => 'B' ), 'email' => 'a@beispiel-kundin.example', 'vertrag' => 'K' ), (object) array( 'id' => 41 ) );
	FFWB_Test::gleich( count( FFWB_Test::$mails ), 0, 'Keine zweite Mail' );
	FFWB_Test::gleich( FFWB_Test::$aktionen, 0, 'Keine Action' );
	FFWB_Test::gleich( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege" ), $n, 'Kein Eintrag' );
	wp_set_current_user( 0 );
	ob_start();
	FFWB_Fuss::ausgabe();
	FFWB_Test::gleich( ob_get_clean(), '', 'Kein zweiter Fußlink' );
	FFWB_Test::gleich( do_shortcode( '[fines_finest_widerrufsbutton]' ), '', 'Kein zweites Formular' );

	// Hinweis nennt, was vor dem Ausschalten fehlt. Status zeigt den letzten Lauf.
	wp_set_current_user( $admin );
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	set_current_screen( 'plugins' );
	ob_start();
	FFWB_Admin::hinweise();
	$h = ob_get_clean();
	FFWB_Test::pruef( false !== strpos( $h, 'ffwb-hinweis-snippet' ) && 1 === preg_match( '/form number|Formularnummer/', $h ), 'Hinweis zum Ausschalten mit Zusatz zur älteren Fassung' );
	FFWB_Test::pruef( false !== strpos( $h, 'tab=einstellungen' ), 'Hinweis: erst Einstellungen ergänzen' );
	update_option( 'gbw_last', array( 'zeit' => '20.12.2026, 10:00:00 Uhr', 'entry' => 5, 'bestaetigung_gesendet' => true ), false );
	FFWB_Test::gleich( FFWB_Snippet::info()['last']['entry'], 5, 'Status liest den letzten Lauf' );
	$GLOBALS['current_screen'] = null;
} catch ( \Throwable $t ) {
	++FFWB_Test::$fehler;
	echo 'AUSNAHME: ' . $t->getMessage() . ' in ' . $t->getFile() . ':' . $t->getLine() . "\n";
}

false === $ffwb_sa_last ? delete_option( 'gbw_last' ) : update_option( 'gbw_last', $ffwb_sa_last, false );
FFWB_Test::wiederherstellen();
echo 'Tests ältere Snippet-Fassung: ' . FFWB_Test::$ok . ' bestanden, ' . FFWB_Test::$fehler . " fehlgeschlagen.\n";
