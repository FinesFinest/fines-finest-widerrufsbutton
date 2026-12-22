<?php
/**
 * Schnittstellen für Add-ons: Namen, Werte und vor allem Fehler in Add-ons.
 *
 * Aufruf (nur lokale Testseite):  wp eval-file tests/hooks-test.php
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

/** Filter oder Aktion nur für einen Aufruf. */
function ffwb_ht_mit( $hook, $cb, $tun, $n = 3 ) {
	add_filter( $hook, $cb, 10, $n );
	try {
		return $tun();
	} finally {
		remove_filter( $hook, $cb, 10 );
	}
}
function ffwb_ht_anzahl() {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege" );
}
function ffwb_ht_fluent( $nr, $daten ) {
	FFWB_Fluent::eingang( $nr, $daten, (object) array( 'id' => 77 ) );
}
$wirft = function () {
	throw new RuntimeException( 'geheim: erika@test-widerruf.example' );
};

try {
	delete_option( 'ffwb_hinweis_addon' );
	FFWB_Test::pruef( did_action( 'ffwb_geladen' ) > 0, 'ffwb_geladen lief beim Start' );
	FFWB_Test::einrichten( array( 'angebote' => "Kurs | Kurs Frühling\nBeratung | Beratung" ) );
	FFWB_Test::bremse_leeren();

	// ------------------------------------------------------------------ 1. ffwb_nach_widerruf, eigenes Formular
	$da = array();
	$r  = ffwb_ht_mit(
		'ffwb_nach_widerruf',
		function ( $e, $q ) use ( &$da ) {
			$da[] = array( $e, $q );
		},
		function () {
			return FFWB_Test::eingang( 'a1@test-widerruf.example', '203.0.113.21', array( 'ffwb_wahl' => 'Kurs', 'ffwb_vertrag' => '' ) );
		}
	);
	FFWB_Test::gleich( count( $da ), 1, 'Aktion läuft einmal' );
	FFWB_Test::gleich( $da[0][1], 'eigen', 'Quelle eigen' );
	FFWB_Test::gleich( $da[0][0]['angebot'], 'Kurs', 'Kennung des Angebots dabei' );
	foreach ( array( 'id', 'eingang_gmt', 'status', 'quelle', 'vorname', 'nachname', 'email', 'vertrag', 'datum', 'bestaetigung', 'gebremst', 'angebot', 'angebot_teil' ) as $k ) {
		FFWB_Test::pruef( array_key_exists( $k, $da[0][0] ), "eigen: Schlüssel $k" );
	}

	// Fehler und Ausgabe im Add-on: Widerruf bleibt gespeichert, Antwort bleibt Erfolg, nichts wird ausgegeben.
	foreach ( array(
		'Ausnahme'     => $wirft,
		'PHP-Fehler'   => function () { ffwb_gibt_es_nicht(); },
		'Ausgabe'      => function () { echo 'Müll'; },
		'Puffer offen' => function () { ob_start(); echo 'Müll'; ob_start(); },
	) as $name => $cb ) {
		FFWB_Test::bremse_leeren();
		$vor   = ffwb_ht_anzahl();
		$ebene = ob_get_level();
		ob_start();
		$r = ffwb_ht_mit(
			'ffwb_nach_widerruf',
			$cb,
			function () use ( $name ) {
				return FFWB_Test::eingang( 'b' . md5( $name ) . '@test-widerruf.example', '203.0.113.22' );
			}
		);
		$aus = ob_get_clean();
		FFWB_Test::pruef( true === $r['ok'] && $r['id'] > 0 && $vor + 1 === ffwb_ht_anzahl(), "$name im Add-on: Widerruf gespeichert und als Erfolg gemeldet" );
		FFWB_Test::pruef( true === $r['gesendet'], "$name im Add-on: Bestätigung ging raus" );
		FFWB_Test::gleich( $aus, '', "$name im Add-on: keine Ausgabe" );
		FFWB_Test::gleich( ob_get_level(), $ebene, "$name im Add-on: Puffer sauber" );
		FFWB_Test::pruef( ! doing_action( 'ffwb_nach_widerruf' ), "$name im Add-on: Hook-Stapel sauber" );
	}
	$f = get_option( 'ffwb_hinweis_addon' );
	FFWB_Test::pruef( is_array( $f ) && 'ffwb_nach_widerruf' === $f['hook'], 'Fehler gemerkt' );
	FFWB_Test::pruef( false === strpos( (string) wp_json_encode( $f ), 'erika' ), 'Gemerkter Fehler ohne Personendaten' );
	$z = FFWB_Status::pruefungen()['addon_fehler'];
	FFWB_Test::pruef( false === $z['ok'] && false !== strpos( FFWB_Admin::status_text( $z ), 'ffwb_nach_widerruf' ), 'Fehler steht im Status' );

	// ------------------------------------------------------------------ 2. Fluent-Weg
	FFWB_Test::einrichten( array( 'formular' => 'fluent', 'formular_id' => 77, 'angebote' => "Kurs | Kurs Frühling" ) );
	FFWB_Test::bremse_leeren();
	$daten = array( 'names' => array( 'first_name' => 'Erika', 'last_name' => 'Mustermann' ), 'email' => 'f1@test-widerruf.example', 'vertrag' => 'Kurs Frühling: Rechnung 5', 'buchungsdatum' => '01.03.2026' );
	$da    = array();
	ffwb_ht_mit( 'ffwb_nach_widerruf', function ( $e, $q ) use ( &$da ) { $da[] = array( $e, $q ); }, function () use ( $daten ) { ffwb_ht_fluent( 900001, $daten ); } );
	FFWB_Test::pruef( 1 === count( $da ) && 'fluent' === $da[0][1] && 900001 === $da[0][0]['fluent_entry_id'], 'Fluent: Aktion mit Nummer' );
	FFWB_Test::gleich( array( $da[0][0]['angebot'], $da[0][0]['angebot_teil'] ), array( '', 'Kurs' ), 'Fluent: mit Zusatz nur angebot_teil' );
	foreach ( array( 'id', 'eingang_gmt', 'status', 'quelle', 'vorname', 'nachname', 'email', 'vertrag', 'datum', 'bestaetigung', 'gebremst', 'angebot', 'angebot_teil' ) as $k ) {
		FFWB_Test::pruef( array_key_exists( $k, $da[0][0] ), "fluent: Schlüssel $k" );
	}
	$vor = count( FFWB_Test::bestaetigungen() );
	$gut = true;
	try {
		ffwb_ht_mit( 'ffwb_nach_widerruf', $wirft, function () use ( $daten ) { ffwb_ht_fluent( 900002, array_merge( $daten, array( 'email' => 'f2@test-widerruf.example' ) ) ); } );
	} catch ( \Throwable $t ) {
		$gut = false;
	}
	FFWB_Test::pruef( $gut, 'Fluent: Fehler im Add-on stört Fluent nicht' );
	FFWB_Test::gleich( count( FFWB_Test::bestaetigungen() ), $vor + 1, 'Fluent: Bestätigung ging trotzdem raus' );
	FFWB_Test::einrichten( array( 'angebote' => "Kurs | Kurs Frühling\nBeratung | Beratung" ) );

	// ------------------------------------------------------------------ 3. Kein Filter kann einen Widerruf verhindern
	foreach ( array( 'ffwb_mindestzeit', 'ffwb_client_ip', 'ffwb_hinter_proxy', 'ffwb_still', 'ffwb_now', 'ffwb_angebote', 'ffwb_pruefstellen', 'ffwb_loeschfrist_jahre', 'ffwb_antwortvorlagen', 'ffwb_status_pruefungen', 'ffwb_admin_tabs' ) as $i => $hook ) {
		foreach ( array( 'wirft' => $wirft, 'liefert Unsinn' => function () { return array( 'x' => null ); } ) as $art => $cb ) {
			if ( 'ffwb_still' === $hook && 'wirft' !== $art ) {
				continue; // Wahr heißt still, das ist so gewollt.
			}
			FFWB_Test::bremse_leeren();
			$r = ffwb_ht_mit(
				$hook,
				$cb,
				function () use ( $hook, $art ) {
					FFWB_Status::pruefungen();
					FFWB_Admin::tabs();
					FFWB_Plugin::loeschfrist_jahre();
					FFWB_Plugin::antwortvorlagen();
					FFWB_Pruefung::stellen();
					return FFWB_Test::eingang( md5( $hook . $art ) . '@test-widerruf.example', '203.0.113.23' );
				}
			);
			FFWB_Test::pruef( true === $r['ok'] && $r['id'] > 0, "$hook $art: Widerruf gespeichert" );
		}
	}
	FFWB_Test::gleich( array_keys( ffwb_ht_mit( 'ffwb_admin_tabs', '__return_null', array( 'FFWB_Admin', 'tabs' ) ) ), array_keys( FFWB_Admin::tabs() ), 'Reiter bleiben, wenn ein Add-on nichts zurückgibt' );
	FFWB_Test::gleich( ffwb_ht_mit( 'ffwb_loeschfrist_jahre', $wirft, array( 'FFWB_Plugin', 'loeschfrist_jahre' ) ), 3, 'Löschfrist bleibt bei einem Fehler' );
	FFWB_Test::gleich( ffwb_ht_mit( 'ffwb_loeschfrist_jahre', function () { return 10; }, array( 'FFWB_Plugin', 'loeschfrist_jahre' ) ), 10, 'Löschfrist änderbar' );

	// ------------------------------------------------------------------ 4. Status: Zeilen aus Add-ons
	$zeilen = function ( $p, $abruf ) {
		$p['mein_test'] = array( 'ok' => true, 'text' => 'Selbsttest <strong>bestanden</strong><script>alert(1)</script>' );
		$p['seite']     = array( 'ok' => true, 'text' => 'überschrieben' );
		$p['ohne']      = array( 'ok' => true );
		$p['Falsch !']  = array( 'ok' => true, 'text' => 'x' );
		$p['seltsam']   = array( 'ok' => 'ja', 'text' => 'unklar' );
		return $p;
	};
	$p = ffwb_ht_mit( 'ffwb_status_pruefungen', $zeilen, array( 'FFWB_Status', 'pruefungen' ) );
	FFWB_Test::pruef( isset( $p['mein_test'] ) && true === $p['mein_test']['ok'], 'Statuszeile eines Add-ons' );
	FFWB_Test::pruef( ! isset( $p['seite']['text'] ), 'Eigene Prüfung nicht überschreibbar' );
	FFWB_Test::pruef( ! isset( $p['ohne'] ) && ! isset( $p['Falsch !'] ), 'Unvollständige Zeilen fallen weg' );
	FFWB_Test::gleich( $p['seltsam']['ok'], null, 'Unklares ok wird zum Hinweis' );
	$kasten = function ( $kurz ) use ( $zeilen ) {
		return ffwb_ht_mit(
			'ffwb_status_pruefungen',
			$zeilen,
			function () use ( $kurz ) {
				ob_start();
				FFWB_Admin::status_box( $kurz );
				return ob_get_clean();
			}
		);
	};
	add_filter( 'pre_http_request', function () { return new WP_Error( 'gesperrt', 'Test' ); } );
	$h = $kasten( false );
	FFWB_Test::pruef( false !== strpos( $h, 'Selbsttest <strong>bestanden</strong>' ) && false === strpos( $h, '<script' ), 'Statuszeile angezeigt und bereinigt' );
	FFWB_Test::pruef( false === strpos( $kasten( true ), 'Selbsttest' ), 'Kurzer Status ohne Add-on-Zeilen' );

	// ------------------------------------------------------------------ 5. Bericht für eine Übersicht
	$b = ffwb_ht_mit( 'ffwb_status_pruefungen', $zeilen, array( 'FFWB_Status', 'bericht' ) );
	$j = (string) wp_json_encode( $b );
	FFWB_Test::pruef( 1 === $b['schema'] && FFWB_VERSION === $b['version'] && is_array( $b['pruefungen']['smtp'] ), 'Bericht: Aufbau' );
	FFWB_Test::gleich( json_decode( $j, true ), $b, 'Bericht: verlustfrei als JSON' );
	FFWB_Test::pruef( false === strpos( $j, '@' ) && false === strpos( $j, 'Mustermann' ) && false === strpos( $j, 'Selbsttest' ), 'Bericht: keine Personendaten, keine Texte' );
	FFWB_Test::pruef( in_array( 'addon_fehler', $b['probleme'], true ), 'Bericht: Problem gelistet' );

	// ------------------------------------------------------------------ 6. Detailansicht, Löschen, Vorlagen
	$id     = FFWB_Eintraege::anlegen( array( 'vorname' => 'Erika', 'nachname' => 'Mustermann', 'email' => 'd@test-widerruf.example', 'vertrag' => 'Beratung', 'status' => 'eingang', 'quelle' => 'eigen' ) );
	$detail = new ReflectionMethod( 'FFWB_Admin', 'eintrag_detail' );
	$detail->setAccessible( true );
	$zeigen = function () use ( $detail, $id ) {
		ob_start();
		$detail->invoke( null, $id );
		return ob_get_clean();
	};
	$h = ffwb_ht_mit( 'ffwb_eintrag_detail', function ( $z ) { echo '<p>Vorlage für ' . esc_html( $z['angebot'] . ' ' . $z['email'] ) . '</p>'; }, $zeigen );
	FFWB_Test::pruef( false !== strpos( $h, 'Vorlage für Beratung d@test-widerruf.example' ), 'Detailansicht erweiterbar' );
	FFWB_Test::pruef( false !== strpos( ffwb_ht_mit( 'ffwb_eintrag_detail', $wirft, $zeigen ), 'Mustermann' ), 'Detailansicht bleibt bei Fehler im Add-on' );
	$weg = array();
	$n   = ffwb_ht_mit( 'ffwb_eintrag_geloescht', function ( $z ) use ( &$weg ) { $weg[] = $z['email']; }, function () use ( $id ) { return FFWB_Eintraege::loeschen( $id ) + FFWB_Eintraege::loeschen( $id ); } );
	FFWB_Test::pruef( 1 === $n && array( 'd@test-widerruf.example' ) === $weg, 'Löschen meldet genau einmal' );
	$v = ffwb_ht_mit( 'ffwb_antwortvorlagen', function () { return array( 'a' => array( 'titel' => 'Danke', 'text' => 'Hallo' ), 'b' => array( 'titel' => 'ohne Text' ), 'c' => 'x' ); }, array( 'FFWB_Plugin', 'antwortvorlagen' ) );
	FFWB_Test::gleich( array_keys( $v ), array( 'a' ), 'Nur vollständige Vorlagen' );

	// ------------------------------------------------------------------ 7. Link mit Vorauswahl
	foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'numberposts' => -1, 'name' => 'vertrag-widerrufen' ) ) as $p ) {
		wp_delete_post( $p->ID, true );
	}
	$seite = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Vertrag widerrufen', 'post_name' => 'vertrag-widerrufen', 'post_content' => '[fines_finest_widerrufsbutton]' ) );
	FFWB_Test::$seiten[] = $seite;
	update_option( 'ffwb_seite_id', $seite, false );
	FFWB_Test::gleich( FFWB_Angebote::link( 'Kurs' ), '', 'Link leer, solange die Seite Entwurf ist' );
	wp_update_post( array( 'ID' => $seite, 'post_status' => 'publish' ) );
	FFWB_Test::gleich( FFWB_Angebote::link( 'kurs' ), add_query_arg( 'vertrag', 'Kurs', get_permalink( $seite ) ), 'Link mit Vorauswahl' );
	FFWB_Test::gleich( FFWB_Angebote::link( '"><script>' ), get_permalink( $seite ), 'Unbekannte Kennung: Link ohne Vorauswahl' );

	// ------------------------------------------------------------------ 8. Alle Hooks aus dem Code stehen in der Doku
	$code = '';
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( FFWB_DIR, FilesystemIterator::SKIP_DOTS ) ) as $d ) {
		if ( 'php' === $d->getExtension() ) {
			$code .= file_get_contents( $d->getPathname() );
		}
	}
	$doku = (string) file_get_contents( dirname( __DIR__ ) . '/docs/hooks.md' );
	preg_match_all( "/(?:apply_filters|do_action)\(\s*'(ffwb_\w+)'/", $code, $m );
	foreach ( array_unique( $m[1] ) as $hook ) {
		FFWB_Test::pruef( false !== strpos( $doku, '`' . $hook . '`' ), "Doku nennt $hook" );
	}
	FFWB_Test::pruef( count( array_unique( $m[1] ) ) >= 16, 'Hooks im Code gefunden', (string) count( array_unique( $m[1] ) ) );
} catch ( \Throwable $t ) {
	++FFWB_Test::$fehler;
	echo 'AUSNAHME: ' . $t->getMessage() . ' in ' . $t->getFile() . ':' . $t->getLine() . "\n";
}

FFWB_Test::wiederherstellen();
echo 'Hooktests: ' . FFWB_Test::$ok . ' bestanden, ' . FFWB_Test::$fehler . " fehlgeschlagen.\n";
