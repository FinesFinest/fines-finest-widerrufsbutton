<?php
/**
 * Logiktests für die Prüfung der Rechtstexte (Teil B).
 *
 * Aufruf (nur lokale Testseite):  wp eval-file tests/pruefung-test.php
 * Sichert alle ffwb_*-Optionen vorher und stellt sie danach wieder her. Eigene Einträge und Seiten
 * aus dem Test werden gelöscht. Mails werden abgefangen (pre_wp_mail), nichts geht nach außen.
 *
 * @package FinesFinestWiderrufsbutton
 */

// phpcs:ignoreFile -- Testskript.

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'FFWB_Pruefung' ) ) {
	echo "Plugin nicht geladen.\n";
	return;
}

class FFWB_PT {
	public static $ok = 0;
	public static $fehler = 0;
	public static $mails = array();
	public static $optionen = array();
	public static $start_id = 0;
	public static $seiten = array();

	public static function pruef( $bed, $name, $info = '' ) {
		if ( $bed ) {
			++self::$ok;
		} else {
			++self::$fehler;
			echo "FEHLER: $name" . ( '' !== $info ? " ($info)" : '' ) . "\n";
		}
	}

	public static function gleich( $ist, $soll, $name ) {
		self::pruef( $ist === $soll, $name, 'ist ' . var_export( $ist, true ) . ', soll ' . var_export( $soll, true ) );
	}

	public static function fehler_code( $r, $code, $name ) {
		self::pruef( is_wp_error( $r ) && $code === $r->get_error_code(), $name, is_wp_error( $r ) ? $r->get_error_code() . ': ' . $r->get_error_message() : 'kein Fehler: ' . var_export( $r, true ) );
	}

	public static function sichern() {
		global $wpdb;
		foreach ( $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE 'ffwb\\_%' OR option_name LIKE '\\_transient\\_ffwb\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ffwb\\_%'", ARRAY_A ) as $r ) {
			self::$optionen[ $r['option_name'] ] = $r;
		}
		self::$start_id = (int) $wpdb->get_var( "SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}ffwb_eintraege" );
	}

	public static function wiederherstellen() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ffwb\\_%' OR option_name LIKE '\\_transient\\_ffwb\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ffwb\\_%'" );
		foreach ( self::$optionen as $v ) {
			$wpdb->insert( $wpdb->options, $v );
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}ffwb_eintraege WHERE id > %d", self::$start_id ) );
		foreach ( self::$seiten as $id ) {
			wp_delete_post( $id, true );
		}
		wp_clear_scheduled_hook( 'ffwb_sammelbericht' );
		wp_cache_flush();
		FFWB_Settings::reset();
	}

	public static function einrichten( $extra = array() ) {
		$roh = array_merge(
			FFWB_Settings::all(),
			array(
				'formular'          => 'eigen',
				'formular_id'       => 0,
				'postfach'          => 'kontakt@test-widerruf.example',
				'absender_name'     => 'Testfirma Widerruf',
				'firma'             => 'Testfirma',
				'gruss_name'        => 'Fine',
				'vertragspartnerin' => 'Fine Test, Testfirma',
				'anschrift'         => 'Testfirma · Teststraße 5 · 10115 Berlin',
				'ansprache'         => 'du',
				'absender'          => 'ich',
				'angebot'           => array( 'dienstleistung' ),
			),
			$extra
		);
		unset( $roh['_fehler'] );
		FFWB_Settings::speichern( FFWB_Settings::pruefen( $roh )['werte'] );
		FFWB_Settings::reset();
	}

	public static function eingang( $mail, $vertrag ) {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 10, 250 );
		$ts                     = (string) ( FFWB_Kern::now() - 60 );
		return FFWB_Formular::annehmen(
			array(
				'ffwb_vorname'  => 'Zacharias',
				'ffwb_nachname' => 'Quellenhuber',
				'ffwb_email'    => $mail,
				'ffwb_vertrag'  => $vertrag,
				'ffwb_datum'    => '02.02.2026',
				'ffwb_zusatz'   => '',
				'ffwb_ts'       => $ts,
				'ffwb_tsig'     => FFWB_Formular::signatur( 'ts|' . $ts ),
			)
		);
	}

	public static function bremse_leeren() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ffwb\\_rl\\_%' OR option_name LIKE '\\_transient\\_%ffwb\\_doppelt\\_%'" );
		wp_cache_flush();
	}

	/** Ergebnis für alle Bausteine in der aktuellen Fassung. */
	public static function ergebnis_alle( $von = 'Kanzlei Test', $datum = null ) {
		$d     = FFWB_Pruefung::abgleichen();
		$liste = array();
		foreach ( array_keys( FFWB_Texte::bausteine() ) as $id ) {
			$l       = FFWB_Pruefung::letzte( $d, $id );
			$liste[] = array( 'id' => $id, 'fassung' => (int) $l['nr'], 'pruefsumme' => $l['hash'], 'hinweise' => 'Alles in Ordnung.' );
		}
		return array( 'geprueft_von' => $von, 'datum' => $datum ? $datum : gmdate( 'Y-m-d' ), 'bausteine' => $liste );
	}
}

/**
 * Fake-Kanzlei für Tests. Verhalten über statische Werte steuerbar.
 */
class FFWB_PT_Kanzlei implements FFWB_Pruefstelle {
	public static $aufrufe = 0;
	public static $letztes_paket = null;
	public static $antwort = null;
	public static $status_antwort = null;
	public static $ergebnis = array();
	public static $werfen = false;
	public static $name = 'Testkanzlei';
	public static $name_werfen = false;
	public $kennung = 'testkanzlei';

	public function id(): string {
		return $this->kennung;
	}
	public function name(): string {
		if ( self::$name_werfen ) {
			throw new RuntimeException( 'Name kaputt' );
		}
		return self::$name;
	}
	public function beschreibung(): string {
		if ( self::$name_werfen ) {
			throw new RuntimeException( 'Beschreibung kaputt' );
		}
		return 'Nur für Tests.';
	}
	public function einstellungen_felder() {
		return array(
			'token'    => array( 'label' => 'Token', 'typ' => 'passwort' ),
			'endpunkt' => array( 'label' => 'Adresse', 'typ' => 'url' ),
		);
	}
	public function einreichen( array $paket ): array {
		++self::$aufrufe;
		self::$letztes_paket = $paket;
		if ( self::$werfen ) {
			throw new RuntimeException( 'Netz weg ' . FFWB_Pruefung::zugang( 'testkanzlei', 'token' ) );
		}
		return null !== self::$antwort ? self::$antwort : array( 'vorgang' => 'TK-2027-001', 'status' => 'eingegangen', 'meldung' => 'Danke' );
	}
	public function status( string $vorgang ): array {
		++self::$aufrufe;
		return null !== self::$status_antwort ? self::$status_antwort : array( 'status' => 'in_pruefung' );
	}
	public function ergebnis( string $vorgang ): array {
		++self::$aufrufe;
		return self::$ergebnis;
	}
}

add_filter(
	'pre_wp_mail',
	function ( $pre, $atts ) {
		FFWB_PT::$mails[] = $atts;
		return $pre;
	},
	1,
	2
);
add_filter( 'pre_wp_mail', function () { return true; }, 99 );

$ffwb_pt_filter = function ( $s ) {
	$s['testkanzlei'] = new FFWB_PT_Kanzlei();
	// Ungültige Einträge: falsche Kennung, keine Instanz, Ersatz für manuell.
	$falsch          = new FFWB_PT_Kanzlei();
	$falsch->kennung = 'andere';
	$s['falsch']     = $falsch;
	$s['kein']       = new stdClass();
	$s['manuell']    = new FFWB_PT_Kanzlei();
	$boese           = new FFWB_PT_Kanzlei();
	$boese->kennung  = 'Böse Kennung';
	$s['Böse Kennung'] = $boese;
	return $s;
};

FFWB_PT::sichern();

try {
	wp_set_current_user( (int) get_user_by( 'login', 'testadmin' )->ID );
	foreach ( array( 'ffwb_bausteine', 'ffwb_pruefung_zustimmung', 'ffwb_pruefung_stelle', 'ffwb_pruefung_zugang', 'ffwb_pruefung_vermerk' ) as $o ) {
		delete_option( $o );
	}
	FFWB_PT::einrichten();

	// ------------------------------------------------------------------ 1. Normalisierung und Prüfsumme
	FFWB_PT::gleich( FFWB_Pruefung::pruefsumme( "Satz eins.\r\nSatz  zwei.  \n\n\n\nEnde\t" ), FFWB_Pruefung::pruefsumme( "Satz eins.\nSatz zwei.\n\nEnde" ), 'Normalisierung: Zeilenenden und Leerraum' );
	FFWB_PT::gleich( FFWB_Pruefung::pruefsumme( "a\u{00A0}b" ), FFWB_Pruefung::pruefsumme( 'a b' ), 'Normalisierung: geschütztes Leerzeichen' );
	FFWB_PT::pruef( FFWB_Pruefung::pruefsumme( 'Text A' ) !== FFWB_Pruefung::pruefsumme( 'Text B' ), 'Andere Texte, andere Prüfsumme' );
	FFWB_PT::gleich( strlen( FFWB_Pruefung::pruefsumme( 'x' ) ), 64, 'SHA-256 hex' );
	$a1 = FFWB_Pruefung::aktuell();
	$a2 = FFWB_Pruefung::aktuell();
	FFWB_PT::gleich( wp_list_pluck( $a1, 'hash' ), wp_list_pluck( $a2, 'hash' ), 'Prüfsummen stabil bei gleichen Einstellungen' );
	FFWB_PT::gleich( count( $a1 ), 8, 'Acht Bausteine' );

	// ------------------------------------------------------------------ 2. Registry = Ausgabe
	$reg = FFWB_Texte::bausteine();
	$ok  = true;
	foreach ( $reg as $id => $b ) {
		$ok = $ok && is_string( $b['titel'] ) && '' !== $b['titel'] && is_callable( $b['callback'] ) && '' !== FFWB_Texte::text( $id );
	}
	FFWB_PT::pruef( $ok, 'Registry: Titel und Callback je Baustein, Text nicht leer' );
	FFWB_PT::gleich( FFWB_Texte::text( 'danke' ), FFWB_Texte::danke( '' ), 'Danke-Baustein = Ausgabe danke()' );
	FFWB_PT::pruef( false !== strpos( FFWB_Texte::text( 'bestaetigung_mail' ), FFWB_Texte::bestaetigung_text() ), 'Eingangsbestätigung-Baustein enthält den Mailtext' );
	FFWB_PT::pruef( false !== strpos( FFWB_Texte::text( 'bestaetigung_mail' ), 'Betreff: ' . FFWB_Texte::bestaetigung_betreff() ), 'Eingangsbestätigung-Baustein enthält den Betreff' );
	$html = do_shortcode( '[fines_finest_widerrufsbutton]' );
	$fo   = FFWB_Texte::formular();
	FFWB_PT::pruef( false !== strpos( $html, esc_html( $fo['hinweis'] ) ) && false !== strpos( FFWB_Texte::text( 'formular' ), 'hinweis: ' . $fo['hinweis'] ), 'Formular-Baustein und Formular nutzen dieselben Texte' );
	FFWB_PT::gleich( FFWB_Texte::text( 'unbekannt' ), '', 'Unbekannter Baustein leer' );
	FFWB_PT::einrichten( array( 'formular' => 'fluent', 'formular_id' => 999 ) );
	FFWB_PT::gleich( FFWB_Texte::text( 'danke' ), FFWB_Texte::fluent()['danke'], 'Danke-Baustein bei Fluent = Fluent-Text' );
	FFWB_PT::pruef( false !== strpos( FFWB_Texte::text( 'datenschutz' ), 'Fluent Forms' ), 'DSE-Absatz bei Fluent nennt Fluent Forms' );
	FFWB_PT::einrichten();
	FFWB_PT::einrichten( array( 'angebot' => array( 'waren' ) ) );
	FFWB_PT::pruef( false !== strpos( FFWB_Texte::text( 'muster_formular' ), 'Kauf der folgenden Waren' ), 'Muster-Formular bei Waren' );
	FFWB_PT::einrichten( array( 'angebot' => array( 'dienstleistung' ) ) );
	FFWB_PT::pruef( false === strpos( FFWB_Texte::text( 'muster_formular' ), 'Waren' ), 'Muster-Formular nur Dienstleistung ohne Waren' );
	FFWB_PT::einrichten( array( 'absender' => 'wir' ) );
	FFWB_PT::pruef( false !== strpos( FFWB_Texte::text( 'belehrung_absatz' ), 'übermitteln wir' ), 'Belehrungsabsatz wir' );
	FFWB_PT::einrichten();
	FFWB_PT::pruef( false !== strpos( FFWB_Texte::text( 'belehrung_absatz' ), 'übermittle ich' ), 'Belehrungsabsatz ich' );
	$alles = '';
	foreach ( array_keys( $reg ) as $id ) {
		$alles .= wp_strip_all_tags( FFWB_Texte::text( $id ) ) . ' ' . $reg[ $id ]['titel'] . ' ';
	}
	FFWB_PT::pruef( false === strpos( $alles, '–' ) && false === strpos( $alles, '—' ), 'Keine Gedankenstriche in Bausteinen und Titeln' );

	// ------------------------------------------------------------------ 3. Fassungen
	delete_option( 'ffwb_bausteine' );
	$d = FFWB_Pruefung::abgleichen();
	FFWB_PT::gleich( (int) FFWB_Pruefung::letzte( $d, 'formular' )['nr'], 1, 'Erste Fassung Nummer 1' );
	FFWB_PT::gleich( count( $d['bausteine'] ), 8, 'Alle Bausteine angelegt' );
	$d = FFWB_Pruefung::abgleichen();
	FFWB_PT::gleich( count( $d['bausteine']['formular']['fassungen'] ), 1, 'Gleicher Text: keine neue Fassung' );
	global $wpdb;
	FFWB_PT::gleich( $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'ffwb_bausteine'" ), 'off', 'Option ffwb_bausteine ohne Autoload' );
	$h1 = FFWB_Pruefung::letzte( $d, 'formular' )['hash'];
	$b1 = FFWB_Pruefung::letzte( $d, 'belehrung_absatz' )['hash'];
	FFWB_PT::einrichten( array( 'ansprache' => 'sie' ) ); // Speichern löst den Abgleich aus.
	$d = FFWB_Pruefung::daten();
	FFWB_PT::gleich( (int) FFWB_Pruefung::letzte( $d, 'formular' )['nr'], 2, 'du→Sie: neue Fassung 2 nach dem Speichern' );
	FFWB_PT::pruef( FFWB_Pruefung::letzte( $d, 'formular' )['hash'] !== $h1, 'du→Sie: andere Prüfsumme' );
	FFWB_PT::gleich( count( $d['bausteine']['belehrung_absatz']['fassungen'] ), 1, 'Belehrungsabsatz (immer Sie-Form) bleibt bei Fassung 1' );
	FFWB_PT::gleich( FFWB_Pruefung::letzte( $d, 'belehrung_absatz' )['hash'], $b1, 'Belehrungsabsatz Prüfsumme gleich' );
	FFWB_PT::gleich( hash( 'sha256', FFWB_Pruefung::letzte( $d, 'formular' )['text'] ), FFWB_Pruefung::letzte( $d, 'formular' )['hash'], 'Prüfsumme = SHA-256 des gespeicherten Textes' );
	FFWB_PT::gleich( FFWB_Pruefung::letzte( $d, 'formular' )['version'], FFWB_VERSION, 'Fassung merkt Plugin-Version' );

	// Wortlaut ändert sich ohne Einstellung (wie bei einem Update): Filter auf die Frist.
	$frist = function () { return 5; };
	add_filter( 'ffwb_loeschfrist_jahre', $frist );
	$d = FFWB_Pruefung::abgleichen();
	FFWB_PT::gleich( count( $d['bausteine']['datenschutz']['fassungen'] ), 2, 'Geänderter Wortlaut ohne Speichern: neue Fassung beim Abgleich' );
	remove_filter( 'ffwb_loeschfrist_jahre', $frist );

	// ------------------------------------------------------------------ 4. Status-Übergänge (manuell)
	FFWB_PT::einrichten();
	delete_option( 'ffwb_bausteine' );
	FFWB_Pruefung::abgleichen();
	FFWB_PT::gleich( FFWB_Pruefung::status( 'formular' )['code'], 'entwurf', 'Status Entwurf' );
	$v = FFWB_Pruefung::einreichen( 'manuell', 'Kanzlei Muster' );
	FFWB_PT::pruef( is_array( $v ) && 0 === strpos( $v['vorgang'], 'manuell-' ), 'Manuell: übergeben ohne Zustimmung' );
	FFWB_PT::gleich( FFWB_Pruefung::status( 'formular' )['code'], 'uebergeben', 'Status zur Prüfung übergeben' );
	$d = FFWB_Pruefung::daten();
	FFWB_PT::gleich( $d['bausteine']['formular']['uebergeben']['name'], 'Kanzlei Muster', 'Übergabe merkt Prüfstelle' );
	FFWB_PT::pruef( $d['bausteine']['formular']['uebergeben']['zeit'] > 0, 'Übergabe merkt Datum' );
	$r = FFWB_Pruefung::ergebnis_uebernehmen( FFWB_PT::ergebnis_alle( 'RAin Test, Kanzlei Muster', '2026-12-20' ), 'manuell' );
	FFWB_PT::gleich( $r, 8, 'Ergebnis für alle acht übernommen' );
	FFWB_PT::gleich( FFWB_Pruefung::status( 'formular' )['code'], 'geprueft', 'Status geprüft' );
	$d = FFWB_Pruefung::daten();
	FFWB_PT::pruef( 'RAin Test, Kanzlei Muster' === $d['bausteine']['formular']['geprueft']['von'] && '2026-12-20' === $d['bausteine']['formular']['geprueft']['datum'] && 1 === (int) $d['bausteine']['formular']['geprueft']['fassung'] && 'Alles in Ordnung.' === $d['bausteine']['formular']['geprueft']['hinweise'], 'Geprüft: wer, Datum, Fassung, Hinweise gespeichert' );
	FFWB_PT::gleich( FFWB_Pruefung::zaehlen()['geprueft'], 8, 'Zählung geprüft' );
	FFWB_PT::einrichten( array( 'ansprache' => 'sie' ) );
	FFWB_PT::gleich( FFWB_Pruefung::status( 'formular' )['code'], 'geaendert', 'Nach Prüfung geändert erkannt' );
	FFWB_PT::gleich( FFWB_Pruefung::status( 'belehrung_absatz' )['code'], 'geprueft', 'Unveränderter Baustein bleibt geprüft' );
	$n = FFWB_Pruefung::zaehlen();
	FFWB_PT::pruef( $n['geaendert'] > 0 && $n['geaendert'] + $n['geprueft'] === 8, 'Zählung geändert', wp_json_encode( $n ) );
	// Hinweis nur auf den Seiten des Plugins.
	$_GET['page'] = 'ffwb';
	ob_start();
	FFWB_Pruefung_Admin::hinweis();
	$hw = ob_get_clean();
	FFWB_PT::pruef( false !== strpos( $hw, 'ffwb-hinweis-geaendert' ), 'Admin-Hinweis auf Plugin-Seite' );
	$_GET['page'] = 'andere-seite';
	ob_start();
	FFWB_Pruefung_Admin::hinweis();
	FFWB_PT::gleich( ob_get_clean(), '', 'Kein Hinweis auf fremden Seiten' );
	unset( $_GET['page'] );
	// Zurück auf du: Text wieder wie geprüft, Status wieder geprüft.
	FFWB_PT::einrichten( array( 'ansprache' => 'du' ) );
	FFWB_PT::gleich( FFWB_Pruefung::status( 'formular' )['code'], 'geprueft', 'Text wieder wie geprüft: Status geprüft' );
	FFWB_PT::gleich( (int) FFWB_Pruefung::letzte( FFWB_Pruefung::daten(), 'formular' )['nr'], 3, 'Rückkehr zum alten Text bekommt trotzdem eine neue Nummer' );
	// Ergebnis für eine ältere Fassung: zulässig, aber Status geändert, weil der aktuelle Text abweicht.
	FFWB_PT::einrichten( array( 'ansprache' => 'sie' ) );
	$d = FFWB_Pruefung::daten();
	$f2 = FFWB_Pruefung::fassung( $d, 'formular', 2 );
	$r  = FFWB_Pruefung::ergebnis_uebernehmen( array( 'geprueft_von' => 'X', 'datum' => '2026-12-21', 'bausteine' => array( array( 'id' => 'formular', 'fassung' => 2, 'pruefsumme' => $f2['hash'], 'freigegebener_text' => "Freigegeben <script>alert(1)</script>\r\nZeile" ) ) ), 'manuell' );
	FFWB_PT::gleich( $r, 1, 'Ergebnis für ältere bekannte Fassung angenommen' );
	FFWB_PT::gleich( FFWB_Pruefung::status( 'formular' )['code'], 'geprueft', 'Fassung 2 (Sie) = aktueller Text: geprüft' );
	$d = FFWB_Pruefung::daten();
	FFWB_PT::pruef( false === strpos( $d['bausteine']['formular']['geprueft']['frei'], '<script' ) && false !== strpos( $d['bausteine']['formular']['geprueft']['frei'], "Freigegeben" ), 'Freigegebener Text bereinigt gespeichert' );

	// Kürzen: höchstens 20 Fassungen, geprüfte bleibt.
	$geprueft_nr = (int) $d['bausteine']['datenschutz']['geprueft']['fassung'];
	for ( $i = 1; $i <= 25; $i++ ) {
		$fn = function () use ( $i ) { return 10 + $i; };
		add_filter( 'ffwb_loeschfrist_jahre', $fn );
		FFWB_Pruefung::abgleichen();
		remove_filter( 'ffwb_loeschfrist_jahre', $fn );
	}
	$d   = FFWB_Pruefung::daten();
	$nrs = wp_list_pluck( $d['bausteine']['datenschutz']['fassungen'], 'nr' );
	FFWB_PT::pruef( count( $nrs ) <= 20, 'Höchstens 20 Fassungen', (string) count( $nrs ) );
	FFWB_PT::pruef( in_array( $geprueft_nr, array_map( 'intval', $nrs ), true ), 'Geprüfte Fassung bleibt beim Kürzen erhalten' );
	FFWB_PT::pruef( null !== FFWB_Pruefung::fassung( $d, 'datenschutz', $geprueft_nr ) && '' !== FFWB_Pruefung::fassung( $d, 'datenschutz', $geprueft_nr )['text'], 'Text der geprüften Fassung vorhanden' );
	FFWB_Pruefung::abgleichen();

	// ------------------------------------------------------------------ 5. Ergebnis-Prüfung (abgelehnte Eingaben)
	FFWB_PT::einrichten();
	delete_option( 'ffwb_bausteine' );
	$gut = FFWB_PT::ergebnis_alle();
	$vor = get_option( 'ffwb_bausteine' );
	$e   = $gut;
	$e['bausteine'][0]['pruefsumme'] = str_repeat( 'a', 64 );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_uebernehmen( $e, 'manuell' ), 'ffwb_ergebnis', 'Falsche Prüfsumme abgelehnt' );
	FFWB_PT::gleich( get_option( 'ffwb_bausteine' ), $vor, 'Abgelehntes Ergebnis speichert nichts' );
	$e = $gut;
	$e['bausteine'][1]['fassung'] = 99;
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_uebernehmen( $e, 'manuell' ), 'ffwb_ergebnis', 'Unbekannte Fassung abgelehnt' );
	$e = $gut;
	$e['bausteine'][] = array( 'id' => 'agb', 'fassung' => 1, 'pruefsumme' => str_repeat( 'b', 64 ) );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_uebernehmen( $e, 'manuell' ), 'ffwb_ergebnis', 'Unbekannter Baustein abgelehnt' );
	$e = $gut;
	$e['datum'] = gmdate( 'Y-m-d', time() + 5 * DAY_IN_SECONDS );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_uebernehmen( $e, 'manuell' ), 'ffwb_ergebnis', 'Datum in der Zukunft abgelehnt' );
	$e = $gut;
	$e['datum'] = '2026-02-30';
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_uebernehmen( $e, 'manuell' ), 'ffwb_ergebnis', 'Ungültiges Datum abgelehnt' );
	$e = $gut;
	$e['geprueft_von'] = str_repeat( 'x', 121 );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_uebernehmen( $e, 'manuell' ), 'ffwb_ergebnis', 'Zu langer Name abgelehnt' );
	$e = $gut;
	$e['geprueft_von'] = '';
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_uebernehmen( $e, 'manuell' ), 'ffwb_ergebnis', 'Leerer Name abgelehnt' );
	$e = $gut;
	$e['bausteine'][0]['hinweise'] = str_repeat( 'h', 5001 );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_uebernehmen( $e, 'manuell' ), 'ffwb_ergebnis', 'Zu lange Hinweise abgelehnt' );
	$e = $gut;
	$e['bausteine'][0]['hinweise'] = array( 'kein Text' );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_uebernehmen( $e, 'manuell' ), 'ffwb_ergebnis', 'Hinweise kein Text abgelehnt' );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_uebernehmen( 'Kein Array', 'manuell' ), 'ffwb_ergebnis', 'Ergebnis kein Array abgelehnt' );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_uebernehmen( array( 'geprueft_von' => 'X', 'datum' => '2026-12-01', 'bausteine' => array() ), 'manuell' ), 'ffwb_ergebnis', 'Ergebnis ohne Bausteine abgelehnt' );
	$e = $gut;
	$e['geprueft_von'] = '<b>Kanzlei</b> Test';
	FFWB_PT::gleich( FFWB_Pruefung::ergebnis_uebernehmen( $e, 'manuell' ), 8, 'Gültiges Ergebnis angenommen' );
	FFWB_PT::gleich( FFWB_Pruefung::daten()['bausteine']['seite']['geprueft']['von'], 'Kanzlei Test', 'Name bereinigt (ohne HTML)' );

	// ------------------------------------------------------------------ 6. Adapter über Filter, Zustimmung, Rückgaben
	add_filter( 'ffwb_pruefstellen', $ffwb_pt_filter );
	$st = FFWB_Pruefung::stellen();
	FFWB_PT::pruef( isset( $st['testkanzlei'] ) && $st['testkanzlei'] instanceof FFWB_PT_Kanzlei, 'Fake-Adapter über Filter registriert' );
	FFWB_PT::pruef( ! isset( $st['falsch'] ) && ! isset( $st['kein'] ) && ! isset( $st['Böse Kennung'] ), 'Ungültige Adapter übersprungen' );
	FFWB_PT::pruef( $st['manuell'] instanceof FFWB_Pruefstelle_Manuell, 'Manuell lässt sich nicht ersetzen' );
	FFWB_PT::gleich( array_keys( FFWB_Pruefung::felder( $st['testkanzlei'] ) ), array( 'token', 'endpunkt' ), 'Felder für Zugangsdaten' );
	FFWB_Pruefung::zugang_speichern( 'testkanzlei', array( 'token' => 'TOKEN-SEHR-GEHEIM-4711', 'endpunkt' => 'javascript:alert(1)' ) );
	FFWB_PT::gleich( FFWB_Pruefung::zugang( 'testkanzlei', 'token' ), 'TOKEN-SEHR-GEHEIM-4711', 'Zugangsdaten gespeichert' );
	FFWB_PT::gleich( FFWB_Pruefung::zugang( 'testkanzlei', 'endpunkt' ), '', 'Nur https als Adresse' );
	FFWB_Pruefung::zugang_speichern( 'testkanzlei', array( 'token' => '', 'endpunkt' => 'https://kanzlei.example/api' ) );
	FFWB_PT::gleich( FFWB_Pruefung::zugang( 'testkanzlei', 'token' ), 'TOKEN-SEHR-GEHEIM-4711', 'Leeres Passwortfeld behält den Wert' );
	FFWB_PT::gleich( FFWB_Pruefung::zugang( 'testkanzlei', 'endpunkt' ), 'https://kanzlei.example/api', 'https-Adresse gespeichert' );
	FFWB_PT::gleich( $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'ffwb_pruefung_zugang'" ), 'off', 'Zugangsdaten ohne Autoload' );
	// S9: Passwörter bleiben, wie sie sind. Steuerzeichen, kaputtes UTF-8 und Überlänge behalten den alten Wert.
	FFWB_Pruefung::zugang_speichern( 'testkanzlei', array( 'token' => 'Ab<c>%20 "x"&y', 'endpunkt' => 'https://kanzlei.example/api' ) );
	FFWB_PT::gleich( FFWB_Pruefung::zugang( 'testkanzlei', 'token' ), 'Ab<c>%20 "x"&y', 'S9: Passwort mit Sonderzeichen unverändert' );
	FFWB_Pruefung::zugang_speichern( 'testkanzlei', array( 'token' => "Ab\ncd", 'endpunkt' => 'https://kanzlei.example/api' ) );
	FFWB_PT::gleich( FFWB_Pruefung::zugang( 'testkanzlei', 'token' ), 'Ab<c>%20 "x"&y', 'S9: Passwort mit Steuerzeichen abgelehnt' );
	FFWB_Pruefung::zugang_speichern( 'testkanzlei', array( 'token' => "Ab\xC3\x28", 'endpunkt' => 'https://kanzlei.example/api' ) );
	FFWB_PT::gleich( FFWB_Pruefung::zugang( 'testkanzlei', 'token' ), 'Ab<c>%20 "x"&y', 'S9: Passwort mit kaputtem UTF-8 abgelehnt' );
	FFWB_Pruefung::zugang_speichern( 'testkanzlei', array( 'token' => str_repeat( 'x', 501 ), 'endpunkt' => 'https://kanzlei.example/api' ) );
	FFWB_PT::gleich( FFWB_Pruefung::zugang( 'testkanzlei', 'token' ), 'Ab<c>%20 "x"&y', 'S9: Passwort über 500 Zeichen abgelehnt' );
	FFWB_Pruefung::zugang_speichern( 'testkanzlei', array( 'token' => 'TOKEN-SEHR-GEHEIM-4711', 'endpunkt' => 'https://kanzlei.example/api' ) );
	// S9: Fehler in name() oder beschreibung() eines Adapters brechen nichts ab.
	FFWB_PT_Kanzlei::$name_werfen = true;
	FFWB_PT::pruef( '' === FFWB_Pruefung::stelle_name( $st['testkanzlei'] ) && '' === FFWB_Pruefung::stelle_beschreibung( $st['testkanzlei'] ), 'S9: Ausnahme in name() und beschreibung() abgefangen' );
	FFWB_PT_Kanzlei::$name_werfen = false;
	FFWB_PT_Kanzlei::$name        = '<b>Testkanzlei</b>';
	FFWB_PT::gleich( FFWB_Pruefung::stelle_name( $st['testkanzlei'] ), 'Testkanzlei', 'S9: Name des Adapters bereinigt' );
	FFWB_PT_Kanzlei::$name = 'Testkanzlei';

	delete_option( 'ffwb_pruefung_zustimmung' );
	FFWB_PT_Kanzlei::$aufrufe = 0;
	FFWB_PT::fehler_code( FFWB_Pruefung::einreichen( 'testkanzlei' ), 'ffwb_zustimmung', 'Einreichen ohne Zustimmung gesperrt' );
	FFWB_PT::gleich( FFWB_PT_Kanzlei::$aufrufe, 0, 'Ohne Zustimmung wird der Adapter nicht aufgerufen' );
	FFWB_PT::fehler_code( FFWB_Pruefung::einreichen( 'gibtsnicht' ), 'ffwb_stelle', 'Unbekannte Prüfstelle abgelehnt' );
	FFWB_PT::gleich( FFWB_Pruefung::zustimmung_setzen( 'manuell', true ), false, 'Für manuell keine Zustimmung nötig' );
	FFWB_Pruefung::zustimmung_setzen( 'testkanzlei', true );
	$z = FFWB_Pruefung::zustimmung( 'testkanzlei' );
	FFWB_PT::pruef( $z && $z['zeit'] > 0 && (int) $z['nutzer'] === get_current_user_id(), 'Zustimmung mit Datum und Benutzer' );
	// S9: Die Zustimmung gilt nur für diesen Namen und diese Adressen.
	FFWB_PT_Kanzlei::$name = 'Andere Kanzlei';
	FFWB_PT::gleich( FFWB_Pruefung::zustimmung( 'testkanzlei' ), null, 'S9: anderer Name der Prüfstelle, Zustimmung ungültig' );
	FFWB_PT_Kanzlei::$name = 'Testkanzlei';
	FFWB_PT::pruef( null !== FFWB_Pruefung::zustimmung( 'testkanzlei' ), 'S9: gleicher Name, Zustimmung gilt wieder' );
	FFWB_Pruefung::zugang_speichern( 'testkanzlei', array( 'token' => '', 'endpunkt' => 'https://andere.example/api' ) );
	FFWB_PT_Kanzlei::$aufrufe = 0;
	FFWB_PT::gleich( FFWB_Pruefung::zustimmung( 'testkanzlei' ), null, 'S9: andere Adresse, Zustimmung ungültig' );
	FFWB_PT::fehler_code( FFWB_Pruefung::einreichen( 'testkanzlei' ), 'ffwb_zustimmung', 'S9: nach Adressänderung kein Einreichen' );
	FFWB_PT::gleich( FFWB_PT_Kanzlei::$aufrufe, 0, 'S9: nach Adressänderung kein Aufruf des Adapters' );
	FFWB_Pruefung::zugang_speichern( 'testkanzlei', array( 'token' => '', 'endpunkt' => 'https://kanzlei.example/api' ) );
	FFWB_Pruefung::zustimmung_setzen( 'testkanzlei', true );

	// Ungültige Rückgaben.
	$fall = array(
		'kein Array'          => 'Text',
		'Vorgang fehlt'       => array( 'status' => 'eingegangen' ),
		'Vorgang mit Leerzeichen' => array( 'vorgang' => 'A B', 'status' => 'eingegangen' ),
		'Vorgang zu lang'     => array( 'vorgang' => str_repeat( 'x', 65 ), 'status' => 'eingegangen' ),
		'Status unbekannt'    => array( 'vorgang' => 'A1', 'status' => 'erledigt' ),
		'Meldung zu lang'     => array( 'vorgang' => 'A1', 'status' => 'eingegangen', 'meldung' => str_repeat( 'm', 501 ) ),
		'Meldung kein Text'   => array( 'vorgang' => 'A1', 'status' => 'eingegangen', 'meldung' => array( 1 ) ),
	);
	$vor = get_option( 'ffwb_bausteine' );
	foreach ( $fall as $name => $antwort ) {
		FFWB_PT_Kanzlei::$antwort = $antwort;
		FFWB_PT::fehler_code( FFWB_Pruefung::einreichen( 'testkanzlei' ), 'ffwb_antwort', 'Rückgabe abgelehnt: ' . $name );
	}
	FFWB_PT::gleich( get_option( 'ffwb_bausteine' ), $vor, 'Abgelehnte Rückgaben ändern nichts' );
	FFWB_PT_Kanzlei::$antwort = null;
	FFWB_PT_Kanzlei::$werfen  = true;
	$r = FFWB_Pruefung::einreichen( 'testkanzlei' );
	FFWB_PT::fehler_code( $r, 'ffwb_antwort', 'Ausnahme im Adapter abgefangen' );
	FFWB_PT::pruef( false === strpos( $r->get_error_message(), 'TOKEN-SEHR-GEHEIM' ), 'Fehlermeldung ohne Zugangsdaten' );
	FFWB_PT_Kanzlei::$werfen  = false;
	FFWB_PT_Kanzlei::$antwort = array( 'vorgang' => 'TK-2027-001', 'status' => 'eingegangen', 'meldung' => 'Token TOKEN-SEHR-GEHEIM-4711 <b>ok</b>' );
	$v = FFWB_Pruefung::einreichen( 'testkanzlei' );
	FFWB_PT::pruef( is_array( $v ) && 'TK-2027-001' === $v['vorgang'], 'Einreichen mit Zustimmung' );
	FFWB_PT::pruef( is_array( $v ) && false === strpos( $v['meldung'], 'TOKEN-SEHR-GEHEIM' ) && false === strpos( $v['meldung'], '<b>' ), 'Meldung geschwärzt und bereinigt', is_array( $v ) ? $v['meldung'] : '' );
	FFWB_PT::gleich( FFWB_Pruefung::status( 'seite' )['code'], 'uebergeben', 'Nach Einreichen: übergeben' );
	$paket = FFWB_PT_Kanzlei::$letztes_paket;
	FFWB_PT::pruef( is_array( $paket ) && 1 === $paket['schema'] && 8 === count( $paket['bausteine'] ), 'Adapter bekommt Prüfpaket mit Schema und acht Bausteinen' );
	FFWB_PT::pruef( false === strpos( wp_json_encode( $paket ), 'TOKEN-SEHR-GEHEIM' ), 'Prüfpaket an Adapter ohne Zugangsdaten' );

	FFWB_PT_Kanzlei::$status_antwort = array( 'status' => 'kaputt' );
	FFWB_PT::fehler_code( FFWB_Pruefung::status_abfragen(), 'ffwb_antwort', 'Ungültiger Status abgelehnt' );
	FFWB_PT_Kanzlei::$status_antwort = array( 'status' => 'in_pruefung', 'meldung' => 'Läuft' );
	$v = FFWB_Pruefung::status_abfragen();
	FFWB_PT::pruef( is_array( $v ) && 'in_pruefung' === $v['status'] && 'Läuft' === $v['meldung'], 'Status abgefragt' );

	FFWB_PT_Kanzlei::$ergebnis = array( 'geprueft_von' => 'Testkanzlei', 'datum' => '2026-12-21', 'bausteine' => array( array( 'id' => 'seite', 'fassung' => 1, 'pruefsumme' => str_repeat( 'c', 64 ) ) ) );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_abholen(), 'ffwb_ergebnis', 'Ergebnis mit falscher Prüfsumme vom Adapter abgelehnt' );
	FFWB_PT::gleich( FFWB_Pruefung::status( 'seite' )['code'], 'uebergeben', 'Nach Ablehnung bleibt Status übergeben' );
	// S9: Name des Prüfers vom Adapter nur mit einfachen Zeichen.
	FFWB_PT_Kanzlei::$ergebnis = FFWB_PT::ergebnis_alle( 'Testkanzlei "geprüft" <b>' );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_abholen(), 'ffwb_ergebnis', 'S9: Prüfername mit Sonderzeichen vom Adapter abgelehnt' );
	FFWB_PT_Kanzlei::$ergebnis = FFWB_PT::ergebnis_alle( 'Testkanzlei https://evil.example' );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_abholen(), 'ffwb_ergebnis', 'S9: Prüfername mit Link vom Adapter abgelehnt' );
	// S9: Zugangsdaten im Prüfernamen und im freigegebenen Text werden geschwärzt.
	$e = FFWB_PT::ergebnis_alle( 'Kanzlei TOKEN-SEHR-GEHEIM-4711' );
	FFWB_PT_Kanzlei::$ergebnis = $e;
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_abholen(), 'ffwb_ergebnis', 'S9: Prüfername mit Zugangsdaten abgelehnt (geschwärzt, dann ungültig)' );
	// Nachprüfung 5: Ein Passwort im freigegebenen Text wird nicht still geschwärzt, das Ergebnis wird abgelehnt.
	$e = FFWB_PT::ergebnis_alle( 'Testkanzlei (Dr. Muster & Partner)' );
	$e['bausteine'][0]['freigegebener_text'] = 'Text mit TOKEN-SEHR-GEHEIM-4711 darin';
	FFWB_PT_Kanzlei::$ergebnis = $e;
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_abholen(), 'ffwb_ergebnis', 'S9: Passwort im freigegebenen Text, Ergebnis abgelehnt' );
	FFWB_PT::pruef( false === strpos( wp_json_encode( FFWB_Pruefung::daten() ), 'TOKEN-SEHR-GEHEIM' ), 'S9: abgelehntes Ergebnis nicht gespeichert' );
	// Andere Zugangsfelder (Adresse) bleiben im freigegebenen Text unverändert.
	$e['bausteine'][0]['freigegebener_text'] = 'Text mit https://kanzlei.example/api darin';
	FFWB_PT_Kanzlei::$ergebnis = $e;
	FFWB_PT::gleich( FFWB_Pruefung::ergebnis_abholen(), 8, 'S9: Prüfername mit . , - ( ) & erlaubt' );
	$frei = wp_json_encode( FFWB_Pruefung::daten() );
	FFWB_PT::pruef( false !== strpos( $frei, 'Dr. Muster & Partner' ) && false !== strpos( $frei, 'kanzlei.example\/api darin' ), 'S9: freigegebener Text ohne Passwort unverändert gespeichert' );
	// Runde 3, F5: alle gespeicherten Zugangswerte außer Adressen, auch von nicht mehr aktiven Adaptern, ab 8 Zeichen, roh und bereinigt.
	$zg_alt                   = get_option( 'ffwb_pruefung_zugang', array() );
	$zg                       = is_array( $zg_alt ) ? $zg_alt : array();
	$zg['alter_adapter']      = array(
		'nutzer' => 'kanzlei-nutzer-77',
		'kurz'   => 'abc1234',
		'adr'    => 'https://alt.example/geheim-pfad',
		'pw'     => 'Geheim<b>Wort1</b>',
		'pw2'    => 'SuperGeheim99',
	);
	update_option( 'ffwb_pruefung_zugang', $zg, false );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Text mit kanzlei-nutzer-77 darin' ), true, 'F5: Textfeld eines nicht aktiven Adapters erkannt' );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Text mit abc1234 darin' ), false, 'F5: Werte unter 8 Zeichen zählen nicht' );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Siehe https://alt.example/geheim-pfad' ), false, 'F5: Adressen zählen nicht' );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Text GeheimWort1 Ende' ), true, 'F5: Wert nach Bereinigung erkannt' );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( '<p>Geheim<b>Wort1</b></p>' ), true, 'F5: Wert roh erkannt' );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Super<i></i>Geheim99' ), true, 'F5: bereinigter Text erkannt' );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Ganz normaler Text ohne Zugangsdaten' ), false, 'F5: normaler Text bleibt erlaubt' );
	// Runde 4, N3: Passwortfelder einer bekannten Prüfstelle ab 4 Zeichen, Teile von Adressen einzeln ab 8.
	$zg['testkanzlei'] = array(
		'token'    => 'Pw7x',
		'endpunkt' => 'https://adr-nutzer9:AdrPass2024@kanzlei.example/api?key=AbfrageWert55&k=kurz',
	);
	update_option( 'ffwb_pruefung_zugang', $zg, false );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Text mit Pw7x darin' ), true, 'N3: Passwortfeld ab 4 Zeichen erkannt' );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Text mit abc1234 darin' ), false, 'N3: Textfeld unter 8 Zeichen zählt weiter nicht' );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Text mit AdrPass2024 darin' ), true, 'N3: Passwort aus nutzer:passwort@ erkannt' );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Text mit adr-nutzer9 darin' ), true, 'N3: Nutzer aus nutzer:passwort@ erkannt' );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Text mit AbfrageWert55 darin' ), true, 'N3: Wert aus der Abfrage erkannt' );
	FFWB_PT::gleich( FFWB_Pruefung::enthaelt_passwort( 'Text mit kurz und kanzlei.example/api darin' ), false, 'N3: kurze Abfragewerte und die Adresse selbst zählen nicht' );
	update_option( 'ffwb_pruefung_zugang', $zg_alt, false );

	FFWB_Pruefung::einreichen( 'testkanzlei' );
	FFWB_PT_Kanzlei::$ergebnis = FFWB_PT::ergebnis_alle( 'Testkanzlei' );
	FFWB_PT::gleich( FFWB_Pruefung::ergebnis_abholen(), 8, 'Gültiges Ergebnis vom Adapter übernommen' );
	FFWB_PT::gleich( FFWB_Pruefung::daten()['vorgang']['status'], 'fertig', 'Vorgang fertig' );

	FFWB_Pruefung::zustimmung_setzen( 'testkanzlei', false );
	FFWB_PT::gleich( FFWB_Pruefung::zustimmung( 'testkanzlei' ), null, 'Zustimmung widerrufen' );
	FFWB_PT_Kanzlei::$aufrufe = 0;
	FFWB_PT::fehler_code( FFWB_Pruefung::einreichen( 'testkanzlei' ), 'ffwb_zustimmung', 'Nach Widerruf wieder gesperrt' );
	FFWB_PT::fehler_code( FFWB_Pruefung::status_abfragen(), 'ffwb_zustimmung', 'Status abfragen ohne Zustimmung gesperrt' );
	FFWB_PT::fehler_code( FFWB_Pruefung::ergebnis_abholen(), 'ffwb_zustimmung', 'Ergebnis abholen ohne Zustimmung gesperrt' );
	FFWB_PT::gleich( FFWB_PT_Kanzlei::$aufrufe, 0, 'Nach Widerruf kein Aufruf des Adapters' );

	// ------------------------------------------------------------------ 7. Export ohne Personendaten und Zugangsdaten
	FFWB_PT::bremse_leeren();
	FFWB_PT::eingang( 'markant.person-9q7@personen-test.example', 'GEHEIMVERTRAG-Q7X9' );
	FFWB_Kern::test_setzen( 'testkopie-x5k@kopie-test.example', 3600 );
	$paket = FFWB_Pruefung::paket();
	$json  = FFWB_Pruefung::paket_json( $paket );
	$html  = FFWB_Pruefung::paket_html( $paket );
	foreach ( array( 'markant.person-9q7', 'personen-test.example', 'GEHEIMVERTRAG-Q7X9', 'Quellenhuber', 'Zacharias', 'testkopie-x5k', 'TOKEN-SEHR-GEHEIM', FFWB_Install::geheimnis() ) as $wert ) {
		FFWB_PT::pruef( false === strpos( $json, $wert ) && false === strpos( $html, $wert ), 'Export ohne: ' . substr( $wert, 0, 18 ) );
	}
	FFWB_PT::pruef( ! preg_match( '/@personen-test|@kopie-test/', $json . $html ), 'Export ohne fremde Adressen' );
	$daten = json_decode( $json, true );
	FFWB_PT::pruef( is_array( $daten ) && 1 === $daten['schema'] && 'ffwb-pruefpaket' === $daten['format'], 'JSON gültig mit Schema' );
	$ok = true;
	foreach ( $daten['bausteine'] as $b ) {
		$ok = $ok && hash( 'sha256', $b['text'] ) === $b['pruefsumme'] && $b['fassung'] > 0;
	}
	FFWB_PT::pruef( $ok, 'Jede Prüfsumme im Paket nachrechenbar' );
	FFWB_PT::pruef( isset( $daten['einstellungen']['empfaenger_erklaerung'], $daten['einstellungen']['fusszeilen_link_aktiv'], $daten['einstellungen']['bremse']['ip_stunde'], $daten['website']['url'], $daten['plugin']['version'], $daten['angebot'][0]['name'] ) && 'du' === $daten['ansprache'] && 'ich' === $daten['absender'] && 'eigen' === $daten['einstellungen']['formular'], 'Paket enthält die rechtlich wichtigen Einstellungen' );
	FFWB_PT::pruef( 1 === preg_match( '~<script type="application/json" id="ffwb-pruefpaket">(.*?)</script>~s', $html, $m ), 'HTML enthält JSON-Block' );
	$eingebettet = isset( $m[1] ) ? json_decode( $m[1], true ) : null;
	FFWB_PT::gleich( $eingebettet, $daten, 'Eingebettetes JSON = JSON-Datei' );
	FFWB_PT::pruef( false === stripos( $m[1], '</' ) && false === strpos( $m[1], '<' ), 'Eingebettetes JSON ohne spitze Klammern' );
	FFWB_PT::pruef( false === stripos( $html, '<link' ) && false === stripos( $html, ' src=' ) && false === stripos( $html, 'http://fonts' ) && false === stripos( $html, '@import' ), 'HTML ohne externe Dateien' );
	FFWB_PT::pruef( false !== strpos( $html, 'Formulierungshilfe' ) && false !== strpos( $html, 'Prüfsumme' ), 'HTML mit Hinweis und Prüfsummen' );
	// Ausbruch über Website-Namen.
	$alt_name = get_option( 'blogname' );
	update_option( 'blogname', 'Test</script><script>alert(1)</script>' );
	$h2 = FFWB_Pruefung::paket_html( FFWB_Pruefung::paket() );
	update_option( 'blogname', $alt_name );
	FFWB_PT::gleich( substr_count( $h2, '<script' ), 1, 'Name mit </script> bricht nicht aus' );
	FFWB_PT::pruef( 0 === strpos( FFWB_Pruefung::dateiname( 'html' ), 'pruefpaket-' ) && '.json' === substr( FFWB_Pruefung::dateiname( 'json' ), -5 ), 'Dateinamen' );

	// ------------------------------------------------------------------ 8. Prüfvermerk
	remove_filter( 'ffwb_pruefstellen', $ffwb_pt_filter );
	FFWB_PT::einrichten();
	delete_option( 'ffwb_bausteine' );
	delete_option( 'ffwb_pruefung_vermerk' );
	FFWB_Pruefung::ergebnis_uebernehmen( FFWB_PT::ergebnis_alle( 'Kanzlei Vermerk', '2026-12-19' ), 'manuell' );
	FFWB_Pruefung::vermerk_reset();
	FFWB_PT::pruef( false === strpos( do_shortcode( '[fines_finest_widerrufsbutton]' ), 'ffwb-pruefvermerk' ), 'Ohne Schalter kein Vermerk' );
	update_option( 'ffwb_pruefung_vermerk', 1 );
	FFWB_Pruefung::vermerk_reset();
	$html = do_shortcode( '[fines_finest_widerrufsbutton]' );
	FFWB_PT::pruef( false !== strpos( $html, 'Texte geprüft von Kanzlei Vermerk, Stand 19.12.2026.' ), 'Mit Schalter und geprüft: Vermerk unter dem Formular' );
	FFWB_Pruefung::vermerk_reset();
	$html = do_blocks( '<!-- wp:fines-finest/widerrufsbutton /-->' );
	FFWB_PT::gleich( substr_count( $html, 'ffwb-pruefvermerk' ), 1, 'Vermerk auch beim Block, genau einmal' );
	FFWB_PT::einrichten( array( 'ansprache' => 'sie' ) );
	FFWB_Pruefung::vermerk_reset();
	FFWB_PT::pruef( false === strpos( do_shortcode( '[fines_finest_widerrufsbutton]' ), 'ffwb-pruefvermerk' ), 'Nach Änderung kein Vermerk' );
	FFWB_PT::einrichten();
	$d  = FFWB_Pruefung::daten();
	$dd = $d;
	$dd['bausteine']['danke']['status'] = 'uebergeben';
	$dd['bausteine']['danke']['uebergeben'] = array( 'zeit' => time(), 'fassung' => 1, 'hash' => 'x' );
	update_option( 'ffwb_bausteine', $dd, false );
	FFWB_Pruefung::vermerk_reset();
	FFWB_PT::pruef( false === strpos( do_shortcode( '[fines_finest_widerrufsbutton]' ), 'ffwb-pruefvermerk' ), 'Ein angezeigter Baustein nicht geprüft: kein Vermerk' );
	update_option( 'ffwb_bausteine', $d, false );
	$dd = $d;
	$dd['bausteine']['muster_formular']['status'] = 'entwurf';
	update_option( 'ffwb_bausteine', $dd, false );
	FFWB_Pruefung::vermerk_reset();
	FFWB_PT::pruef( false !== strpos( do_shortcode( '[fines_finest_widerrufsbutton]' ), 'ffwb-pruefvermerk' ), 'Nicht angezeigter Baustein (Muster-Formular) zählt nicht für den Vermerk' );
	update_option( 'ffwb_bausteine', $d, false );
	update_option( 'ffwb_pruefung_vermerk', 0 );

	// ------------------------------------------------------------------ 9. Widerrufsbutton läuft unabhängig vom Prüfstand
	FFWB_PT::einrichten();
	$e = FFWB_Einrichtung::ausfuehren();
	if ( ! empty( $e['seite']['id'] ) && 'seite_neu' === $e['seite']['code'] ) {
		FFWB_PT::$seiten[] = (int) $e['seite']['id'];
	}
	wp_publish_post( (int) $e['seite']['id'] );
	FFWB_PT::einrichten( array( 'ansprache' => 'sie' ) ); // Geprüft war du: jetzt „nach Prüfung geändert“.
	delete_option( 'ffwb_pruefung_zustimmung' );
	update_option( 'ffwb_pruefung_vermerk', 1 );
	FFWB_PT::pruef( FFWB_Pruefung::zaehlen()['geaendert'] > 0 && null === FFWB_Pruefung::zustimmung( 'testkanzlei' ), 'Ausgangslage: geändert und ohne Zustimmung' );
	FFWB_PT::bremse_leeren();
	FFWB_PT::$mails = array();
	$r = FFWB_PT::eingang( 'person@unabhaengig-test.example', 'Kurs Winter' );
	FFWB_PT::gleich( $r['ok'], true, 'Widerruf angenommen trotz Prüfstand' );
	$best = array_filter( FFWB_PT::$mails, function ( $m ) { return 'person@unabhaengig-test.example' === $m['to']; } );
	FFWB_PT::gleich( count( $best ), 1, 'Eingangsbestätigung verschickt trotz Prüfstand' );
	FFWB_Pruefung::vermerk_reset();
	$html = do_shortcode( '[fines_finest_widerrufsbutton]' );
	FFWB_PT::pruef( false !== strpos( $html, 'ffwb-weiter' ) && false === strpos( $html, 'ffwb-pruefvermerk' ), 'Formular wird ausgegeben (ohne Vermerk)' );
	$fz = FFWB_Fuss::zustand();
	FFWB_PT::pruef( $fz && $fz['live'], 'Fußzeilen-Link live trotz Prüfstand' );
	ob_start();
	FFWB_Fuss::ausgabe();
	FFWB_PT::pruef( false !== strpos( ob_get_clean(), 'Vertrag widerrufen' ), 'Fußzeilen-Link wird ausgegeben' );
	// Kaputte Daten in der Option: Formular läuft trotzdem.
	update_option( 'ffwb_bausteine', 'kaputt', false );
	FFWB_Pruefung::vermerk_reset();
	FFWB_PT::pruef( false !== strpos( do_shortcode( '[fines_finest_widerrufsbutton]' ), 'ffwb-weiter' ), 'Formular läuft mit kaputter Prüf-Option' );
	FFWB_PT::gleich( FFWB_Pruefung::status( 'seite' )['code'], 'entwurf', 'Kaputte Option gilt als Entwurf' );
	update_option( 'ffwb_pruefung_vermerk', 0 );

	// ------------------------------------------------------------------ 10. Backend-Ausgabe
	delete_option( 'ffwb_bausteine' );
	$_GET['page'] = 'ffwb';
	$_GET['tab']  = 'rechtstexte';
	if ( ! has_filter( 'ffwb_admin_tabs', array( 'FFWB_Pruefung_Admin', 'tab_anmelden' ) ) ) {
		add_filter( 'ffwb_admin_tabs', array( 'FFWB_Pruefung_Admin', 'tab_anmelden' ) ); // In WP-CLI ist is_admin() falsch.
	}
	ob_start();
	FFWB_Admin::seite();
	$t = ob_get_clean();
	FFWB_PT::pruef( false !== strpos( $t, 'ffwb-bausteine' ) && 8 === substr_count( $t, 'data-baustein=' ), 'Reiter mit Tabelle der acht Bausteine' );
	FFWB_PT::pruef( false !== strpos( $t, 'ffwb-pstatus--entwurf' ), 'Status mit Farbklasse' );
	FFWB_PT::pruef( false !== strpos( $t, 'ffwb_pruefung_export' ) && false !== strpos( $t, 'ffwb_pruefung_ergebnis' ) && false !== strpos( $t, 'ffwb_pruefung_vermerk' ), 'Formulare für Export, Ergebnis, Vermerk' );
	$_GET['baustein'] = 'datenschutz';
	ob_start();
	FFWB_Admin::seite();
	$t = ob_get_clean();
	FFWB_PT::pruef( false !== strpos( $t, 'ffwb-baustein-text' ) && false !== strpos( $t, 'ffwb-kopieren' ), 'Einzelansicht mit Text und Kopierknopf' );
	unset( $_GET['baustein'] );
	$_GET['tab'] = 'status';
	ob_start();
	FFWB_Admin::seite();
	FFWB_PT::pruef( false !== strpos( ob_get_clean(), 'ffwb-pruefung-status' ), 'Statuszeile in der Statusbox' );
	unset( $_GET['tab'], $_GET['page'] );
} catch ( \Throwable $t ) {
	++FFWB_PT::$fehler;
	echo 'AUSNAHME: ' . $t->getMessage() . ' in ' . $t->getFile() . ':' . $t->getLine() . "\n";
}

FFWB_PT::wiederherstellen();
wp_set_current_user( 0 );
echo 'Prüfungstests: ' . FFWB_PT::$ok . ' bestanden, ' . FFWB_PT::$fehler . " fehlgeschlagen.\n";
