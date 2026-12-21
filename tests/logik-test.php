<?php
/**
 * Logiktests für Fines Finest Widerrufsbutton.
 *
 * Aufruf (nur lokale Testseite):  wp eval-file tests/logik-test.php
 * Sichert alle ffwb_*-Optionen vorher und stellt sie danach wieder her. Eigene Einträge, Seiten und
 * Fluent-Formulare aus dem Test werden gelöscht. Mails werden abgefangen (pre_wp_mail).
 *
 * @package FinesFinestWiderrufsbutton
 */

// phpcs:ignoreFile -- Testskript.

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'FFWB_Plugin' ) ) {
	echo "Plugin nicht geladen.\n";
	return;
}

class FFWB_Test {
	public static $ok = 0;
	public static $fehler = 0;
	public static $mails = array();
	public static $mail_ergebnis = null;
	public static $jetzt = 0;
	public static $optionen = array();
	public static $start_id = 0;
	public static $seiten = array();
	public static $formulare = array();
	public static $aktionen = 0;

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

	public static function sichern() {
		global $wpdb;
		foreach ( $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE 'ffwb\\_%' OR option_name LIKE '\\_transient\\_ffwb\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ffwb\\_%'", ARRAY_A ) as $r ) {
			self::$optionen[ $r["option_name"] ] = $r;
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
		foreach ( self::$formulare as $id ) {
			$wpdb->delete( $wpdb->prefix . 'fluentform_form_meta', array( 'form_id' => $id ) );
			$wpdb->delete( $wpdb->prefix . 'fluentform_forms', array( 'id' => $id ) );
		}
		wp_clear_scheduled_hook( 'ffwb_sammelbericht' );
		wp_cache_flush();
		FFWB_Settings::reset();
	}

	public static function bremse_leeren() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ffwb\\_rl\\_%' OR option_name LIKE '\\_transient\\_ffwb\\_doppelt\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ffwb\\_doppelt\\_%'" );
		wp_cache_flush();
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
			),
			$extra
		);
		unset( $roh['_fehler'] );
		$e = FFWB_Settings::pruefen( $roh );
		FFWB_Settings::speichern( $e['werte'] );
		FFWB_Settings::reset();
		return $e;
	}

	public static function eingang( $mail, $ip = '203.0.113.7', $extra = array() ) {
		$_SERVER['REMOTE_ADDR'] = $ip;
		$ts                     = (string) ( FFWB_Kern::now() - 60 );
		$q                      = array_merge(
			array(
				'ffwb_vorname'  => 'Erika',
				'ffwb_nachname' => 'Mustermann',
				'ffwb_email'    => $mail,
				'ffwb_vertrag'  => 'Kurs Frühling',
				'ffwb_datum'    => '01.03.2026',
				'ffwb_zusatz'   => '',
				'ffwb_ts'       => $ts,
				'ffwb_tsig'     => FFWB_Formular::signatur( 'ts|' . $ts ),
			),
			$extra
		);
		return FFWB_Formular::annehmen( $q );
	}

	public static function bestaetigungen() {
		return array_values(
			array_filter(
				self::$mails,
				function ( $m ) {
					return false !== strpos( (string) $m['subject'], 'Widerruf' ) && false === strpos( (string) $m['subject'], 'Achtung' ) && false === strpos( (string) $m['subject'], 'Sammel' ) && false === strpos( (string) $m['subject'], 'Warnung' );
				}
			)
		);
	}
}

add_filter(
	'pre_wp_mail',
	function ( $pre, $atts ) {
		FFWB_Test::$mails[] = $atts;
		return $pre;
	},
	1,
	2
);
// Nach dem Mail-Log der Testseite (Priorität 10): Versand gelingt oder scheitert nach Wahl des Tests.
add_filter(
	'pre_wp_mail',
	function ( $pre ) {
		return null !== FFWB_Test::$mail_ergebnis ? FFWB_Test::$mail_ergebnis : true;
	},
	99
);
add_filter(
	'ffwb_now',
	function ( $t ) {
		return FFWB_Test::$jetzt ? FFWB_Test::$jetzt : $t;
	}
);
add_action(
	'ffwb_nach_widerruf',
	function () {
		++FFWB_Test::$aktionen;
	}
);

FFWB_Test::sichern();

try {
	// ------------------------------------------------------------------ 1. Zeit Europe/Berlin
	FFWB_Test::gleich( FFWB_Kern::zeit( gmmktime( 12, 0, 0, 7, 1, 2026 ) ), '01.07.2026, 14:00:00 Uhr (deutsche Zeit, MESZ)', 'Zeit Sommer' );
	FFWB_Test::gleich( FFWB_Kern::zeit( gmmktime( 12, 0, 0, 1, 15, 2026 ) ), '15.01.2026, 13:00:00 Uhr (deutsche Zeit, MEZ)', 'Zeit Winter' );
	FFWB_Test::gleich( FFWB_Kern::zeit( gmmktime( 23, 30, 0, 12, 31, 2026 ) ), '01.01.2027, 00:30:00 Uhr (deutsche Zeit, MEZ)', 'Zeit Mitternacht Jahreswechsel' );
	FFWB_Test::gleich( FFWB_Kern::zeit( gmmktime( 22, 30, 0, 7, 31, 2026 ) ), '01.08.2026, 00:30:00 Uhr (deutsche Zeit, MESZ)', 'Zeit Mitternacht Sommer' );
	FFWB_Test::gleich( FFWB_Kern::zeit( gmmktime( 1, 30, 0, 3, 29, 2026 ) ), '29.03.2026, 03:30:00 Uhr (deutsche Zeit, MESZ)', 'Zeit nach Umstellung' );

	// ------------------------------------------------------------------ 2. Bereinigung
	FFWB_Test::gleich( FFWB_Kern::frei( 'Kurs www.evil.com', 100 ), 'Kurs www evil com', 'frei: Link' );
	FFWB_Test::gleich( FFWB_Kern::frei( 'evil。com', 100 ), 'evil com', 'frei: Punkt-Ersatzzeichen U+3002' );
	FFWB_Test::gleich( FFWB_Kern::frei( 'evil．com', 100 ), 'evil com', 'frei: Vollbreiten-Punkt' );
	FFWB_Test::gleich( FFWB_Kern::frei( 'evil[.]com', 100 ), 'evil com', 'frei: [.]' );
	FFWB_Test::gleich( FFWB_Kern::frei( 'Server 192.168.10.1', 100 ), 'Server 192 168 10 1', 'frei: IPv4-Literal' );
	FFWB_Test::gleich( FFWB_Kern::frei( 'https://x.de/a', 100 ), 'https x de/a', 'frei: URL (einzelner Schrägstrich bleibt wie im Snippet)' );
	FFWB_Test::gleich( FFWB_Kern::frei( 'Bestellung 12.03.2026', 100 ), 'Bestellung 12.03.2026', 'frei: Datum bleibt' );
	FFWB_Test::gleich( FFWB_Kern::frei( '<b>Kurs</b>', 100 ), 'b Kurs /b', 'frei: HTML entschärft' );
	FFWB_Test::gleich( FFWB_Kern::name( 'Erika.de' ), 'Erika de', 'name: Punkt im Wort' );
	FFWB_Test::gleich( FFWB_Kern::name( 'Dr. Erika' ), 'Dr. Erika', 'name: Punkt am Wortende' );
	FFWB_Test::gleich( FFWB_Kern::name( 'Erika <script>' ), 'Erika script', 'name: Sonderzeichen' );
	FFWB_Test::gleich( FFWB_Kern::email( 'a@b.de' ), 'a@b.de', 'email ok' );
	FFWB_Test::gleich( FFWB_Kern::email( 'a@b' ), '', 'email ohne TLD' );
	$_SERVER['REMOTE_ADDR'] = '::ffff:203.0.113.9';
	FFWB_Test::gleich( FFWB_Kern::ip_schluessel(), '203.0.113.9', 'IPv4 in IPv6' );
	$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:3:4:5:6';
	FFWB_Test::gleich( FFWB_Kern::ip_schluessel(), '20010db800010002::/64', 'IPv6 /64' );
	$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
	FFWB_Test::gleich( FFWB_Kern::ip_echt(), false, 'private IP keine Stufe' );
	FFWB_Test::gleich( FFWB_Kern::adress_schluessel( 'E.Rika+x@GoogleMail.com' ), 'erika@gmail.com', 'Adressschlüssel Gmail' );

	// ------------------------------------------------------------------ 3. Texte du/Sie × ich/wir
	foreach ( array( 'du', 'sie' ) as $an ) {
		foreach ( array( 'ich', 'wir' ) as $ab ) {
			FFWB_Test::einrichten( array( 'ansprache' => $an, 'absender' => $ab ) );
			$f      = FFWB_Texte::formular();
			$alles  = '';
			foreach ( array_keys( FFWB_Texte::bausteine() ) as $b ) {
				$alles .= ' ' . wp_strip_all_tags( FFWB_Texte::text( $b ) );
			}
			$alles .= ' ' . implode( ' ', array_filter( $f, 'is_string' ) ) . ' ' . FFWB_Texte::bestaetigung_text();
			FFWB_Test::pruef( false === strpos( $alles, '–' ) && false === strpos( $alles, '—' ), "Kein Gedankenstrich ($an/$ab)" );
			FFWB_Test::pruef( ! preg_match( '/, und /u', $alles ), "Kein Komma vor und ($an/$ab)" );
			if ( 'sie' === $an ) {
				FFWB_Test::pruef( false !== strpos( $f['hinweis'], 'Sie' ) && ! preg_match( '/\b(du|dein|deine|dich|dir)\b/u', $alles ), "Sie-Form ohne du ($ab)" );
			} else {
				FFWB_Test::pruef( false !== strpos( $f['hinweis'], 'du' ) && ! preg_match( '/\b(Ihr|Ihre|Ihnen|Ihrer)\b/u', $f['hinweis'] . $f['s2_aendern'] . $f['h_email'] ), "du-Form ($ab)" );
			}
			$bel = FFWB_Texte::belehrung_absatz();
			FFWB_Test::pruef( 'wir' === $ab ? (bool) preg_match( '/\b(wir|uns)\b/u', $bel ) : (bool) preg_match( '/\b(ich|mir|mich)\b/u', $bel ), "Belehrung $ab ($an)" );
			FFWB_Test::pruef( '' !== FFWB_Texte::bestaetigung_mail() && false !== strpos( FFWB_Texte::bestaetigung_mail(), 'Testfirma' ), "Bestätigungsmail ($an/$ab)" );
			FFWB_Test::gleich( FFWB_Texte::seite(), FFWB_Texte::seite(), "Texte deterministisch ($an/$ab)" );
		}
	}
	FFWB_Test::gleich( count( FFWB_Texte::bausteine() ) >= 6, true, 'Bausteine-Liste' );

	// ------------------------------------------------------------------ 4. Einstellungen prüfen
	$p = FFWB_Settings::pruefen(
		array(
			'farbe_haupt'   => 'red',
			'farbe_text'    => '#12345',
			'impressum'     => 'javascript:alert(1)',
			'datenschutz'   => '//evil.example/x',
			'belehrung'     => 'https://ok.example/widerruf/',
			'schrift_titel' => 'Georgia; background:url(x)',
			'fuss_ziel'     => '#a{color:red}',
			'css_klasse'    => 'gut "boese"',
			'postfach'      => 'info@fremd.example',
			'seite_slug'    => 'Vertrag Widerrufen!',
			'firma'         => "Firma\x07 mit\x00Steuer",
			'bremse'        => array( 'ip_stunde' => '0', 'ip_tag' => 'abc', 'adresse_tag' => '4' ),
			'ansprache'     => 'ihr',
		)
	);
	foreach ( array( 'farbe_haupt', 'farbe_text', 'impressum', 'datenschutz', 'schrift_titel', 'fuss_ziel', 'css_klasse', 'bremse_ip_stunde', 'bremse_ip_tag', 'ansprache' ) as $k ) {
		FFWB_Test::pruef( isset( $p['fehler'][ $k ] ), "Prüfung meldet $k" );
	}
	FFWB_Test::pruef( ! isset( $p['fehler']['belehrung'] ) && 'https://ok.example/widerruf/' === $p['werte']['belehrung'], 'https-Link erlaubt' );
	FFWB_Test::gleich( $p['werte']['seite_slug'], 'vertrag-widerrufen', 'Slug bereinigt' );
	FFWB_Test::gleich( isset( $p['warnungen']['postfach'] ), true, 'Postfach fremde Domain = Warnung' );
	FFWB_Test::gleich( isset( $p['fehler']['postfach'] ), false, 'Postfach fremde Domain kein Fehler' );
	FFWB_Test::pruef( ! preg_match( '/[\x00-\x1F]/', $p['werte']['firma'] ), 'Steuerzeichen entfernt', $p['werte']['firma'] );
	FFWB_Test::gleich( $p['werte']['bremse']['adresse_tag'], 4, 'Bremse Zahl übernommen' );
	FFWB_Test::gleich( $p['werte']['farbe_haupt'], FFWB_Settings::defaults()['farbe_haupt'], 'Ungültige Farbe = Standard' );

	// Beispielwerte = nicht eingerichtet.
	FFWB_Settings::speichern( FFWB_Settings::defaults() );
	FFWB_Settings::reset();
	FFWB_Test::pruef( ! FFWB_Settings::eingerichtet() && in_array( 'postfach', FFWB_Settings::fehlt(), true ), 'Beispielwerte gelten als nicht eingerichtet' );

	// ------------------------------------------------------------------ 5. Nicht eingerichtet: keine Bestätigung, Warnung an Admin
	FFWB_Test::bremse_leeren();
	FFWB_Test::$mails = array();
	$r                = FFWB_Test::eingang( 'kundin@beispiel-kundin.example' );
	FFWB_Test::gleich( $r['ok'], true, 'Eingang ohne Einrichtung angenommen' );
	FFWB_Test::gleich( count( FFWB_Test::bestaetigungen() ), 0, 'Ohne Einrichtung keine Bestätigung' );
	$an_admin = array_filter( FFWB_Test::$mails, function ( $m ) { return get_option( 'admin_email' ) === $m['to']; } );
	FFWB_Test::gleich( count( $an_admin ), 1, 'Warnung an Admin-Adresse' );

	// ------------------------------------------------------------------ 6. Normaler Eingang
	FFWB_Test::einrichten();
	FFWB_Test::bremse_leeren();
	FFWB_Test::$mails    = array();
	FFWB_Test::$aktionen = 0;
	$r                   = FFWB_Test::eingang( 'kundin@beispiel-kundin.example' );
	$b                   = FFWB_Test::bestaetigungen();
	FFWB_Test::gleich( $r['ok'], true, 'Eingang ok' );
	FFWB_Test::gleich( count( $b ), 1, 'Eine Bestätigung' );
	FFWB_Test::gleich( isset( $b[0] ) ? $b[0]['to'] : '', 'kundin@beispiel-kundin.example', 'Bestätigung an Kundin' );
	$h = isset( $b[0] ) ? implode( "\n", (array) $b[0]['headers'] ) : '';
	FFWB_Test::pruef( false !== strpos( $h, 'Bcc: kontakt@test-widerruf.example' ) && false !== strpos( $h, 'Reply-To: kontakt@test-widerruf.example' ) && false !== strpos( $h, 'From: Testfirma Widerruf <kontakt@test-widerruf.example>' ), 'Kopfzeilen der Bestätigung', $h );
	$e = FFWB_Eintraege::holen( $r['id'] );
	FFWB_Test::pruef( $e && 'eingang' === $e['status'] && 1 === (int) $e['bestaetigung'] && 'Erika' === $e['vorname'] && 'eigen' === $e['quelle'], 'Eintrag gespeichert' );
	FFWB_Test::gleich( FFWB_Test::$aktionen, 1, 'Action ffwb_nach_widerruf einmal' );
	$last = get_option( 'ffwb_last' );
	FFWB_Test::pruef( is_array( $last ) && ! empty( $last['bestaetigung_gesendet'] ) && (int) $last['entry'] === (int) $r['id'], 'ffwb_last geschrieben' );
	global $wpdb;
	$spalten = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}ffwb_eintraege" );
	FFWB_Test::pruef( ! in_array( 'ip', $spalten, true ), 'Keine IP-Spalte' );

	// Pflichtfelder fehlen: alle Fehler auf einmal.
	$r = FFWB_Formular::annehmen( array( 'ffwb_email' => 'kaputt@' ) );
	FFWB_Test::pruef( ! $r['ok'] && 4 === count( $r['fehler'] ), 'Alle Feldfehler auf einmal', implode( ',', array_keys( $r['fehler'] ) ) );

	// ------------------------------------------------------------------ 7. Spam
	FFWB_Test::bremse_leeren();
	FFWB_Test::$mails    = array();
	FFWB_Test::$aktionen = 0;
	delete_option( 'ffwb_offen' );
	$r = FFWB_Test::eingang( 'spam1@beispiel-kundin.example', '203.0.113.20', array( 'ffwb_zusatz' => 'http://spam' ) );
	FFWB_Test::gleich( $r['ok'], true, 'Spam Fallenfeld: stiller Erfolg' );
	$e = FFWB_Eintraege::holen( $r['id'] );
	FFWB_Test::pruef( $e && 'spam' === $e['status'] && 0 === (int) $e['bestaetigung'], 'Spam markiert' );
	FFWB_Test::gleich( count( FFWB_Test::$mails ), 0, 'Spam: keine Mail' );
	FFWB_Test::gleich( FFWB_Test::$aktionen, 0, 'Spam: keine Action' );
	$off = get_option( 'ffwb_offen' );
	FFWB_Test::pruef( is_array( $off ) && 1 === count( $off ), 'Spam im Sammelbericht' );
	// F5/S6: Zu schnell oder ohne gültige Signatur ist kein Spam. Der Widerruf zählt, die Bestätigung kommt von Hand.
	$ts = (string) FFWB_Kern::now();
	$r  = FFWB_Test::eingang( 'spam2@beispiel-kundin.example', '203.0.113.21', array( 'ffwb_ts' => $ts, 'ffwb_tsig' => FFWB_Formular::signatur( 'ts|' . $ts ) ) );
	$e  = FFWB_Eintraege::holen( $r['id'] );
	FFWB_Test::pruef( $r['ok'] && $e && 'eingang' === $e['status'] && 'zeit' === $e['gebremst'] && 0 === (int) $e['bestaetigung'], 'F5: zu schnell = Eingang ohne automatische Bestätigung' );
	FFWB_Test::gleich( $r['gesendet'], false, 'F5: zu schnell, Danke-Text ohne Bestätigung' );
	$r = FFWB_Test::eingang( 'spam3@beispiel-kundin.example', '203.0.113.22', array( 'ffwb_tsig' => 'falsch' ) );
	$e = FFWB_Eintraege::holen( $r['id'] );
	FFWB_Test::pruef( $r['ok'] && $e && 'eingang' === $e['status'] && 'zeit' === $e['gebremst'], 'S6: falsche Signatur = Eingang, Bestätigung von Hand' );
	FFWB_Test::gleich( count( FFWB_Test::$mails ), 0, 'Spam und Zeitprüfung: keine Mail' );
	FFWB_Test::gleich( count( get_option( 'ffwb_offen', array() ) ), 3, 'Zeitprüfung im Sammelbericht' );
	// S6: ffwb_ts ohne Signatur zählt nicht. Nachprüfung 4: Eine gültige Signatur älter als 24 Stunden heißt Bestätigung von Hand.
	$alt = (string) ( FFWB_Kern::now() - 2 * DAY_IN_SECONDS );
	$q   = array( 'ffwb_ts' => $alt, 'ffwb_tsig' => FFWB_Formular::signatur( 'ts|' . $alt ) );
	FFWB_Test::gleich( FFWB_Formular::zeit_pruefen( $q ), true, 'N4: Seite älter als 24 Stunden = Bestätigung von Hand' );
	FFWB_Test::gleich( FFWB_Formular::ts_gueltig( $q ), '', 'S6: alter Zeitstempel zählt nicht für die Mindestzeit' );
	FFWB_Test::gleich( FFWB_Formular::ts_gueltig( array( 'ffwb_ts' => (string) ( FFWB_Kern::now() - 60 ) ) ), '', 'S6: Zeitstempel ohne Signatur zählt nicht' );
	$jung = (string) ( FFWB_Kern::now() - 60 );
	FFWB_Test::gleich( FFWB_Formular::ts_gueltig( array( 'ffwb_ts' => $jung, 'ffwb_tsig' => FFWB_Formular::signatur( 'ts|' . $jung ) ) ), $jung, 'S6: gültiger Zeitstempel zählt' );
	FFWB_Test::$mails = array();
	$r = FFWB_Test::eingang( 'cache@beispiel-kundin.example', '203.0.113.23', $q );
	$e = FFWB_Eintraege::holen( $r['id'] );
	FFWB_Test::pruef( $r['ok'] && ! $r['gesendet'] && 0 === count( FFWB_Test::bestaetigungen() ) && $e && 'eingang' === $e['status'] && 'zeit' === $e['gebremst'], 'N4: Eingang von alter Seite gespeichert, Bestätigung von Hand' );

	// S8: Dieselben Angaben zweimal (Doppelklick): ein Eintrag, eine Mail.
	FFWB_Test::$mails = array();
	$r1 = FFWB_Test::eingang( 'doppelt@beispiel-kundin.example', '203.0.113.24' );
	$r2 = FFWB_Test::eingang( 'doppelt@beispiel-kundin.example', '203.0.113.24' );
	FFWB_Test::pruef( $r1['ok'] && $r2['ok'] && $r2['doppelt'] && (int) $r1['id'] === (int) $r2['id'] && $r2['gesendet'], 'S8: Doppelklick gibt dasselbe Ergebnis' );
	FFWB_Test::gleich( count( FFWB_Test::bestaetigungen() ), 1, 'S8: nur eine Bestätigung' );
	FFWB_Test::gleich( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege WHERE email = %s", 'doppelt@beispiel-kundin.example' ) ), 1, 'S8: nur ein Eintrag' );
	$r3 = FFWB_Test::eingang( 'doppelt@beispiel-kundin.example', '203.0.113.24', array( 'ffwb_vertrag' => 'Anderer Kurs' ) );
	FFWB_Test::pruef( $r3['ok'] && ! $r3['doppelt'], 'S8: andere Angaben gelten als neuer Widerruf' );
	FFWB_Test::$jetzt = time() + 16 * MINUTE_IN_SECONDS;
	$r4 = FFWB_Test::eingang( 'doppelt@beispiel-kundin.example', '203.0.113.24' );
	FFWB_Test::pruef( $r4['ok'] && ! $r4['doppelt'], 'S8: nach 15 Minuten wieder neu' );
	FFWB_Test::$jetzt = 0;

	// Nachprüfung 1: zaehlen() liefert den eigenen Stand aus derselben Abfrage.
	FFWB_Test::bremse_leeren();
	FFWB_Test::$jetzt = time();
	$z = array( FFWB_Kern::zaehlen( 'n1|test', 60 ), FFWB_Kern::zaehlen( 'n1|test', 60 ), FFWB_Kern::zaehlen( 'n1|test', 60 ) );
	FFWB_Test::gleich( $z, array( 1, 2, 3 ), 'N1: Zähler liefert 1, 2, 3' );
	FFWB_Test::$jetzt = time() + 61;
	FFWB_Test::gleich( FFWB_Kern::zaehlen( 'n1|test', 60 ), 1, 'N1: nach Ablauf wieder 1' );
	FFWB_Test::gleich( FFWB_Kern::zaehlen( 'n1|test', 60 ), 2, 'N1: danach 2' );
	FFWB_Test::$jetzt = 0;
	// Nachprüfung 1: Wettlauf. Eine zweite, fast gleichzeitige Anfrage hat schon gezählt, ihr Ergebnis
	// (Transient) fehlt aber noch. Dann wird trotzdem gespeichert und nichts als gesendet gemeldet.
	FFWB_Test::bremse_leeren();
	FFWB_Test::$mails = array();
	$wq   = FFWB_Formular::werte(
		array(
			'ffwb_vorname'  => 'Erika',
			'ffwb_nachname' => 'Mustermann',
			'ffwb_email'    => 'wettlauf@beispiel-kundin.example',
			'ffwb_vertrag'  => 'Kurs Frühling',
			'ffwb_datum'    => '01.03.2026',
		)
	);
	$hash = hash( 'sha256', strtolower( implode( "\x1f", $wq ) ) );
	FFWB_Kern::zaehlen( 'doppelt|' . $hash, 15 * MINUTE_IN_SECONDS );
	$r1 = FFWB_Test::eingang( 'wettlauf@beispiel-kundin.example', '203.0.113.25' );
	FFWB_Test::pruef( $r1['ok'] && ! $r1['doppelt'] && (int) $r1['id'] > 0 && FFWB_Eintraege::holen( $r1['id'] ), 'N1: Wettlauf ohne Vorgänger: Widerruf gespeichert' );
	FFWB_Test::gleich( count( FFWB_Test::bestaetigungen() ), 1, 'N1: Wettlauf: Bestätigung wirklich gesendet' );
	$r2 = FFWB_Test::eingang( 'wettlauf@beispiel-kundin.example', '203.0.113.25' );
	FFWB_Test::pruef( $r2['doppelt'] && (int) $r2['id'] === (int) $r1['id'], 'N1: danach mit Vorgänger: doppelt, gleiche Nummer' );
	// Nachprüfung 1: Ein Spam-Vorgänger (Fallenfeld) sperrt einen echten Widerruf nicht.
	FFWB_Test::bremse_leeren();
	$rs = FFWB_Test::eingang( 'nachspam@beispiel-kundin.example', '203.0.113.26', array( 'ffwb_zusatz' => 'https://spam.example' ) );
	$re = FFWB_Test::eingang( 'nachspam@beispiel-kundin.example', '203.0.113.26' );
	$ee = FFWB_Eintraege::holen( $re['id'] );
	FFWB_Test::pruef( $rs['ok'] && $re['ok'] && ! $re['doppelt'] && (int) $re['id'] !== (int) $rs['id'] && $ee && 'eingang' === $ee['status'], 'N1: nach Spam mit gleichen Angaben wird der echte Widerruf gespeichert' );

	// Nachprüfung 3: Datenbankfehler beim Zähler. Die Bremse zählt über einen Transient weiter.
	FFWB_Test::bremse_leeren();
	delete_option( 'ffwb_hinweis_bremse_db' );
	$kaputt = function ( $sql ) {
		return ( false !== strpos( $sql, 'ON DUPLICATE KEY UPDATE' ) && false !== strpos( $sql, 'ffwb_rl_' ) ) ? 'SELECT * FROM ffwb_gibt_es_nicht_' . wp_rand() : $sql;
	};
	add_filter( 'query', $kaputt );
	$alt_unter = $wpdb->suppress_errors( true );
	$z         = array( FFWB_Kern::zaehlen( 'n3|test', 60 ), FFWB_Kern::zaehlen( 'n3|test', 60 ), FFWB_Kern::zaehlen( 'n3|test', 60 ) );
	$wpdb->suppress_errors( $alt_unter );
	remove_filter( 'query', $kaputt );
	FFWB_Test::gleich( $z, array( 1, 2, 3 ), 'N3: bei Datenbankfehler zählt der Ersatz weiter' );
	FFWB_Test::pruef( (int) get_option( 'ffwb_hinweis_bremse_db' ) > 0, 'N3: Hinweis gemerkt' );
	$st = FFWB_Status::pruefungen();
	FFWB_Test::pruef( isset( $st['bremse_db'] ) && false === $st['bremse_db']['ok'], 'N3: Status zeigt den Hinweis' );
	FFWB_Test::pruef( false !== strpos( FFWB_Admin::status_text( $st['bremse_db'] ), 'database' ) || false !== strpos( FFWB_Admin::status_text( $st['bremse_db'] ), 'Datenbank' ), 'N3: Statustext verständlich' );
	delete_option( 'ffwb_hinweis_bremse_db' );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_ffwb\\_rlt\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ffwb\\_rlt\\_%'" );
	FFWB_Test::pruef( ! isset( FFWB_Status::pruefungen()['bremse_db'] ), 'N3: ohne Anlass kein Hinweis' );

	// Nachprüfung 6: ffwb_ok mit unbekanntem oder schon eingelöstem Schlüssel: neutrale Meldung.
	$_GET['ffwb_ok'] = 'unbekannt' . wp_rand( 1000, 9999 );
	$danke = new ReflectionProperty( 'FFWB_Formular', 'danke' );
	$danke->setAccessible( true );
	$danke->setValue( null, null );
	$html = strstr( FFWB_Formular::shortcode( array() ), 'id="ffwb-danke"' );
	FFWB_Test::pruef( false !== strpos( $html, 'abgelaufen' ) && false === strpos( $html, 'ist eingegangen' ) && false === strpos( $html, 'ist angekommen' ) && false !== strpos( $html, 'Ob dein Widerruf angekommen ist' ), 'N6: abgelaufener Schlüssel ohne „Bestätigung gesendet“' );
	set_transient( 'ffwb_danke_gueltig1234', array( 'email' => 'n6@beispiel-kundin.example', 'gesendet' => true ), 60 );
	$_GET['ffwb_ok'] = 'gueltig1234';
	$danke->setValue( null, null );
	$html = strstr( FFWB_Formular::shortcode( array() ), 'id="ffwb-danke"' );
	FFWB_Test::pruef( false !== strpos( $html, 'n6@beispiel-kundin.example' ) && false !== strpos( $html, 'eingegangen' ), 'N6: gültiger Schlüssel zeigt das Danke' );
	$danke->setValue( null, null );
	$html = strstr( FFWB_Formular::shortcode( array() ), 'id="ffwb-danke"' );
	FFWB_Test::pruef( false !== strpos( $html, 'abgelaufen' ) && false === strpos( $html, 'n6@' ), 'N6: zweites Öffnen neutral' );
	unset( $_GET['ffwb_ok'] );
	$danke->setValue( null, null );

	// ------------------------------------------------------------------ 8. Bremse
	FFWB_Test::bremse_leeren();
	FFWB_Test::$jetzt = time();
	FFWB_Test::$mails = array();
	$gebremst         = array();
	for ( $i = 1; $i <= 6; $i++ ) {
		$r          = FFWB_Test::eingang( "ip$i@beispiel-kundin.example", '203.0.113.50' );
		$gebremst[] = FFWB_Eintraege::holen( $r['id'] )['gebremst'];
	}
	FFWB_Test::gleich( $gebremst, array( '', '', '', '', '', 'ip' ), 'Bremse IP 5/Stunde' );
	FFWB_Test::gleich( count( FFWB_Test::bestaetigungen() ), 5, 'Fünf Bestätigungen bei IP-Bremse' );

	FFWB_Test::bremse_leeren();
	$gebremst = array();
	foreach ( array( 'e.rika@gmail.com', 'erika+1@gmail.com', 'erika@googlemail.com', 'eri.ka+x@gmail.com' ) as $i => $m ) {
		$r          = FFWB_Test::eingang( $m, '203.0.113.' . ( 60 + $i ) );
		$gebremst[] = FFWB_Eintraege::holen( $r['id'] )['gebremst'];
	}
	FFWB_Test::gleich( $gebremst, array( '', '', '', 'adresse' ), 'Bremse Adresse 3/Tag, Gmail zusammengeführt' );

	FFWB_Test::bremse_leeren();
	$gebremst = array();
	for ( $i = 1; $i <= 21; $i++ ) {
		$r          = FFWB_Test::eingang( "g$i@beispiel-kundin.example", '198.51.100.' . $i );
		$gebremst[] = FFWB_Eintraege::holen( $r['id'] )['gebremst'];
	}
	FFWB_Test::gleich( array_count_values( $gebremst ), array( '' => 20, 'gesamt' => 1 ), 'Bremse gesamt 20/Stunde' );

	// Zeitfenster verlängert sich nicht.
	FFWB_Test::bremse_leeren();
	$t0 = FFWB_Test::$jetzt;
	FFWB_Test::gleich( FFWB_Kern::bremse( 'fenster', 1, 100 ), false, 'Fenster 1' );
	FFWB_Test::$jetzt = $t0 + 90;
	FFWB_Test::gleich( FFWB_Kern::bremse( 'fenster', 1, 100 ), true, 'Fenster 2 im Zeitraum' );
	FFWB_Test::$jetzt = $t0 + 101;
	FFWB_Test::gleich( FFWB_Kern::bremse( 'fenster', 1, 100 ), false, 'Fenster neu nach Ablauf' );
	FFWB_Test::$jetzt = 0;

	// ------------------------------------------------------------------ 9. Sammelbericht erst nach Versand leeren
	update_option( 'ffwb_offen', array( array( 'e' => 1, 'q' => 'eigen', 'z' => time(), 'g' => 'Test' ) ), false );
	FFWB_Test::$mail_ergebnis = false;
	FFWB_Kern::sammelbericht_senden();
	FFWB_Test::pruef( is_array( get_option( 'ffwb_offen' ) ) && 1 === count( get_option( 'ffwb_offen' ) ), 'Sammelbericht: Liste bleibt bei Fehlschlag' );
	FFWB_Test::pruef( (bool) wp_next_scheduled( 'ffwb_sammelbericht' ), 'Sammelbericht neu geplant' );
	FFWB_Test::$mail_ergebnis = null;
	FFWB_Test::$mails         = array();
	FFWB_Kern::sammelbericht_senden();
	FFWB_Test::gleich( get_option( 'ffwb_offen', 'weg' ), 'weg', 'Sammelbericht: Liste nach Versand leer' );
	FFWB_Test::gleich( count( FFWB_Test::$mails ), 1, 'Sammelbericht eine Mail' );
	FFWB_Test::gleich( FFWB_Test::$mails[0]['to'], 'kontakt@test-widerruf.example', 'Sammelbericht ans Postfach' );

	// Nachschieben bei altem Eintrag.
	update_option( 'ffwb_offen', array( array( 'e' => 2, 'q' => 'eigen', 'z' => time() - 2 * HOUR_IN_SECONDS, 'g' => 'alt' ) ), false );
	FFWB_Test::bremse_leeren();
	FFWB_Test::eingang( 'nach@beispiel-kundin.example', '203.0.113.90' );
	FFWB_Test::gleich( get_option( 'ffwb_offen', 'weg' ), 'weg', 'Sammelbericht beim nächsten Eingang nachgeschoben' );

	// ------------------------------------------------------------------ 10. Test-Schalter
	FFWB_Test::gleich( FFWB_Kern::test_setzen( 'test@beispiel-kundin.example', 60 ), true, 'Test-Schalter an' );
	FFWB_Test::gleich( FFWB_Kern::test_adresse(), 'test@beispiel-kundin.example', 'Test-Adresse aktiv' );
	FFWB_Test::bremse_leeren();
	FFWB_Test::$mails = array();
	FFWB_Test::eingang( 'mit-test@beispiel-kundin.example', '203.0.113.91' );
	$h = implode( "\n", (array) FFWB_Test::bestaetigungen()[0]['headers'] );
	FFWB_Test::pruef( false !== strpos( $h, 'test@beispiel-kundin.example' ), 'Testkopie in Bcc' );
	FFWB_Test::$jetzt = time() + 61;
	FFWB_Test::gleich( FFWB_Kern::test_adresse(), '', 'Test-Schalter abgelaufen' );
	FFWB_Test::gleich( get_option( 'ffwb_test', 'weg' ), 'weg', 'Test-Schalter gelöscht' );
	FFWB_Test::$jetzt = 0;
	update_option( 'ffwb_test', array( 'adresse' => 'test@beispiel-kundin.example', 'bis' => time() + 5 * HOUR_IN_SECONDS ) );
	FFWB_Test::gleich( FFWB_Kern::test_adresse(), '', 'Test-Schalter zu lang gelöscht' );
	FFWB_Test::gleich( FFWB_Kern::test_setzen( 'kaputt', 60 ), false, 'Test-Schalter ungültige Adresse' );

	// ------------------------------------------------------------------ 11. CSV
	FFWB_Test::gleich( FFWB_Eintraege::csv_zelle( '=SUMME(A1)' ), "'=SUMME(A1)", 'CSV =' );
	FFWB_Test::gleich( FFWB_Eintraege::csv_zelle( '+49 30' ), "'+49 30", 'CSV +' );
	FFWB_Test::gleich( FFWB_Eintraege::csv_zelle( '-1' ), "'-1", 'CSV -' );
	FFWB_Test::gleich( FFWB_Eintraege::csv_zelle( '@cmd' ), "'@cmd", 'CSV @' );
	FFWB_Test::gleich( FFWB_Eintraege::csv_zelle( "\tx" ), "'\tx", 'CSV Tab' );
	FFWB_Test::gleich( FFWB_Eintraege::csv_zelle( "\rx" ), "'\rx", 'CSV CR' );
	FFWB_Test::gleich( FFWB_Eintraege::csv_zelle( 'Erika' ), 'Erika', 'CSV normal' );
	$id = FFWB_Eintraege::anlegen( array( 'vorname' => '=HYPERLINK("x")', 'nachname' => 'T', 'email' => 'csv@beispiel-kundin.example', 'vertrag' => '@x', 'status' => 'eingang', 'quelle' => 'eigen' ) );
	$z  = FFWB_Eintraege::csv_zeilen( '' );
	$treffer = array_values( array_filter( $z, function ( $r ) { return in_array( 'csv@beispiel-kundin.example', $r, true ); } ) );
	FFWB_Test::pruef( isset( $treffer[0] ) && in_array( "'=HYPERLINK(\"x\")", $treffer[0], true ) && in_array( "'@x", $treffer[0], true ), 'CSV-Zeile neutralisiert' );
	// S1: Leerraum vor dem Zeichen und ein Backslash vor dem Anführungszeichen.
	FFWB_Test::gleich( FFWB_Eintraege::csv_zelle( ' =1+1' ), "' =1+1", 'S1: Leerzeichen vor =' );
	FFWB_Test::gleich( FFWB_Eintraege::csv_zelle( "\n=1+1" ), "'\n=1+1", 'S1: Zeilenumbruch vor =' );
	$boese = 'Kurs\\";=HYPERLINK("https://evil.example","klick")';
	$fh    = fopen( 'php://temp', 'w+' );
	fputcsv( $fh, array( FFWB_Eintraege::csv_zelle( 'Erika' ), FFWB_Eintraege::csv_zelle( $boese ) ), ';', '"', '' );
	rewind( $fh );
	$zeile = stream_get_contents( $fh );
	fclose( $fh );
	$zellen = str_getcsv( trim( $zeile ), ';', '"', '' );
	$start  = array_filter( $zellen, function ( $z ) { return '' !== $z && in_array( $z[0], array( '=', '+', '-', '@' ), true ); } );
	FFWB_Test::pruef( 2 === count( $zellen ) && ! $start && $boese === $zellen[1], 'S1: Backslash-Anführungszeichen bricht nicht aus der Zelle aus', $zeile );

	// ------------------------------------------------------------------ 12. Datenschutz-Werkzeuge
	$ex = FFWB_Privacy::exportieren( 'kundin@beispiel-kundin.example', 1 );
	FFWB_Test::pruef( count( $ex['data'] ) >= 1 && $ex['done'], 'Export findet Einträge' );
	$er = FFWB_Privacy::loeschen( 'kundin@beispiel-kundin.example', 1 );
	FFWB_Test::pruef( false === $er['items_removed'] && true === $er['items_retained'] && $er['messages'], 'Eraser löscht keinen echten Widerruf, meldet aufbewahrt' );
	FFWB_Test::pruef( null !== FFWB_Eintraege::holen( $id ), 'Eintrag nach Eraser noch da' );
	// S2: Spam derselben Adresse löscht der Eraser, echte Widerrufe bleiben.
	$sp = FFWB_Eintraege::anlegen( array( 'vorname' => 'S', 'nachname' => 'P', 'email' => 'kundin@beispiel-kundin.example', 'vertrag' => 'x', 'status' => 'spam', 'quelle' => 'eigen' ) );
	$er = FFWB_Privacy::loeschen( 'kundin@beispiel-kundin.example', 1 );
	FFWB_Test::pruef( true === $er['items_removed'] && true === $er['items_retained'] && null === FFWB_Eintraege::holen( $sp ), 'S2: Eraser löscht Spam der Adresse' );
	FFWB_Test::pruef( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege WHERE email = %s AND status <> 'spam'", 'kundin@beispiel-kundin.example' ) ) >= 1, 'S2: echter Widerruf bleibt nach Eraser' );

	// S2: Spam älter als 30 Tage räumt der tägliche Lauf weg, jüngeren Spam und echte Widerrufe nicht.
	$alt_spam  = FFWB_Eintraege::anlegen( array( 'vorname' => 'A', 'nachname' => 'S', 'email' => 'altspam@beispiel-kundin.example', 'vertrag' => 'x', 'status' => 'spam', 'quelle' => 'eigen' ) );
	$neu_spam  = FFWB_Eintraege::anlegen( array( 'vorname' => 'N', 'nachname' => 'S', 'email' => 'neuspam@beispiel-kundin.example', 'vertrag' => 'x', 'status' => 'spam', 'quelle' => 'eigen' ) );
	$alt_echt  = FFWB_Eintraege::anlegen( array( 'vorname' => 'A', 'nachname' => 'E', 'email' => 'altecht@beispiel-kundin.example', 'vertrag' => 'x', 'status' => 'eingang', 'quelle' => 'eigen' ) );
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}ffwb_eintraege SET eingang_gmt = %s WHERE id IN (%d, %d)", gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS ), $alt_spam, $alt_echt ) );
	FFWB_Install::aufraeumen();
	FFWB_Test::pruef( null === FFWB_Eintraege::holen( $alt_spam ) && null !== FFWB_Eintraege::holen( $neu_spam ) && null !== FFWB_Eintraege::holen( $alt_echt ), 'S2: täglicher Lauf löscht nur Spam älter als 30 Tage' );
	FFWB_Test::pruef( (bool) wp_next_scheduled( 'ffwb_spam_aufraeumen' ), 'S2: täglicher Lauf ist geplant' );

	// S2: Löschen im Backend (einzeln und alle Spam-Einträge).
	FFWB_Test::gleich( FFWB_Eintraege::loeschen( $neu_spam ), 1, 'S2: einzelnen Eintrag löschen' );
	FFWB_Eintraege::anlegen( array( 'vorname' => 'X', 'nachname' => 'S', 'email' => 'x1@beispiel-kundin.example', 'vertrag' => 'x', 'status' => 'spam', 'quelle' => 'eigen' ) );
	FFWB_Eintraege::anlegen( array( 'vorname' => 'Y', 'nachname' => 'S', 'email' => 'x2@beispiel-kundin.example', 'vertrag' => 'x', 'status' => 'spam', 'quelle' => 'eigen' ) );
	$weg = FFWB_Eintraege::spam_loeschen();
	FFWB_Test::pruef( $weg >= 2 && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege WHERE status = 'spam'" ) && null !== FFWB_Eintraege::holen( $alt_echt ), 'S2: alle Spam-Einträge gelöscht, echte bleiben', (string) $weg );

	// ------------------------------------------------------------------ 13. Einrichtungsknopf idempotent (eigenes Formular)
	$slug = 'ffwb-testseite-' . wp_generate_password( 6, false, false );
	$slug = strtolower( $slug );
	FFWB_Test::einrichten( array( 'seite_slug' => $slug ) );
	$a = FFWB_Einrichtung::ausfuehren();
	if ( ! empty( $a['seite']['id'] ) ) {
		FFWB_Test::$seiten[] = $a['seite']['id'];
	}
	FFWB_Test::gleich( $a['seite']['code'], 'seite_neu', 'Einrichtung legt Seite an' );
	$seite = get_post( $a['seite']['id'] );
	FFWB_Test::pruef( $seite && 'draft' === $seite->post_status && $slug === $seite->post_name && false !== strpos( $seite->post_content, 'wp:fines-finest/widerrufsbutton' ), 'Seite als Entwurf mit Block und Slug' );
	$b2 = FFWB_Einrichtung::ausfuehren();
	FFWB_Test::gleich( $b2['seite']['code'], 'seite_da', 'Zweiter Klick legt nichts an' );
	FFWB_Test::gleich( (int) $b2['seite']['id'], (int) $a['seite']['id'], 'Gleiche Seite' );
	FFWB_Test::gleich( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='page' AND post_title='Vertrag widerrufen' AND post_name LIKE %s", $wpdb->esc_like( $slug ) . '%' ) ), 1, 'Genau eine Seite' );

	// Status: Seite Entwurf, Fußlink nur Redaktion.
	$st = FFWB_Status::pruefungen();
	FFWB_Test::gleich( $st['seite']['code'], 'seite_entwurf', 'Status Seite Entwurf' );
	FFWB_Test::gleich( $st['fuss']['code'], 'fuss_redaktion', 'Status Fußlink nur Redaktion' );
	FFWB_Test::gleich( $st['formular']['ok'], true, 'Status Formular auf Seite' );
	wp_set_current_user( 0 );
	ob_start();
	FFWB_Fuss::ausgabe();
	FFWB_Test::gleich( ob_get_clean(), '', 'Entwurf: kein Fußlink für Besucher*innen' );
	wp_update_post( array( 'ID' => $a['seite']['id'], 'post_status' => 'publish' ) );
	$st = FFWB_Status::pruefungen();
	FFWB_Test::gleich( $st['fuss']['code'], 'fuss_live', 'Veröffentlicht: Fußlink live' );

	// ------------------------------------------------------------------ 14. Fluent: Formular anlegen idempotent
	if ( FFWB_Fluent::aktiv() ) {
		FFWB_Test::einrichten( array( 'seite_slug' => $slug, 'formular' => 'fluent', 'formular_id' => 0 ) );
		$vorher = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}fluentform_forms WHERE title='Vertrag widerrufen'" );
		$f1     = FFWB_Einrichtung::fluent_formular();
		if ( ! empty( $f1['id'] ) && 'formular_neu' === $f1['code'] ) {
			FFWB_Test::$formulare[] = (int) $f1['id'];
		}
		FFWB_Test::pruef( in_array( $f1['code'], array( 'formular_neu', 'formular_gefunden' ), true ) && $f1['id'] > 0, 'Fluent-Formular angelegt oder gefunden', $f1['code'] );
		FFWB_Settings::reset();
		FFWB_Test::gleich( (int) FFWB_Settings::get( 'formular_id' ), (int) $f1['id'], 'Formular-Nummer gespeichert' );
		$f2 = FFWB_Einrichtung::fluent_formular();
		FFWB_Test::gleich( $f2['code'], 'formular_da', 'Zweiter Klick: Formular da' );
		FFWB_Test::gleich( FFWB_Formular::art(), 'fluent', 'Fluent-Formular da: Fluent aktiv' );
		$r = FFWB_Test::eingang( 'nicht-eigen@beispiel-kundin.example', '203.0.113.119' );
		FFWB_Test::gleich( $r['ok'], false, 'Eigenes Formular nimmt nicht an, solange das Fluent-Formular da ist' );
		FFWB_Test::einrichten( array( 'seite_slug' => $slug, 'formular' => 'fluent', 'formular_id' => 0 ) );
		$f3 = FFWB_Einrichtung::fluent_formular();
		FFWB_Test::gleich( $f3['code'], 'formular_gefunden', 'Ohne Nummer: per Titel gefunden' );
		FFWB_Test::gleich( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}fluentform_forms WHERE title='Vertrag widerrufen'" ), max( 1, $vorher + ( 'formular_neu' === $f1['code'] ? 1 : 0 ) ), 'Kein doppeltes Fluent-Formular' );
		$meta = $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->prefix}fluentform_form_meta WHERE form_id=%d", $f1['id'] ) );
		FFWB_Test::pruef( in_array( 'formSettings', $meta, true ) && in_array( 'notifications', $meta, true ), 'Fluent-Metadaten angelegt' );
		FFWB_Test::gleich( FFWB_Fluent::formular_status( (int) $f1['id'] ), 'published', 'Fluent-Formular veröffentlicht' );

		// Fluent-Eingang über den Hook.
		FFWB_Test::bremse_leeren();
		FFWB_Test::$mails    = array();
		FFWB_Test::$aktionen = 0;
		$form                = (object) array( 'id' => (int) $f1['id'] );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.120';
		FFWB_Fluent::eingang( 999001, array( 'names' => array( 'first_name' => 'Fluent', 'last_name' => 'Test' ), 'email' => 'fluent@beispiel-kundin.example', 'vertrag' => 'Kurs', 'buchungsdatum' => '' ), $form );
		FFWB_Test::gleich( count( FFWB_Test::bestaetigungen() ), 1, 'Fluent: eine Bestätigung' );
		FFWB_Test::gleich( FFWB_Test::$aktionen, 1, 'Fluent: Action' );
		$row = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}ffwb_eintraege WHERE fluent_entry_id=999001", ARRAY_A );
		FFWB_Test::pruef( $row && 'fluent' === $row['quelle'] && '' === $row['email'] && 1 === (int) $row['bestaetigung'], 'Fluent: Verweis ohne Personendaten' );
		FFWB_Fluent::eingang( 999002, array( 'email' => 'x@beispiel-kundin.example' ), (object) array( 'id' => 987654 ) );
		FFWB_Test::gleich( count( FFWB_Test::bestaetigungen() ), 1, 'Fluent: anderes Formular ignoriert' );
	} else {
		echo "Hinweis: Fluent Forms nicht aktiv, Fluent-Tests übersprungen.\n";
	}

	// F1: Fluent gewählt, Formular gelöscht oder Fluent aus: das eigene Formular springt ein.
	FFWB_Test::einrichten( array( 'formular' => 'fluent', 'formular_id' => 424242 ) );
	FFWB_Test::gleich( FFWB_Formular::art(), 'eigen', 'F1: fehlendes Fluent-Formular, eigenes Formular aktiv' );
	FFWB_Test::gleich( FFWB_Formular::ersatz(), true, 'F1: Ersatz erkannt' );
	$s = FFWB_Status::pruefungen();
	FFWB_Test::pruef( 'fluent_ersatz' === $s['formular']['code'] && false === $s['formular']['ok'], 'F1: Status meldet den Ersatz', $s['formular']['code'] );
	FFWB_Test::bremse_leeren();
	$r = FFWB_Test::eingang( 'z@beispiel-kundin.example', '203.0.113.130' );
	FFWB_Test::gleich( $r['ok'], true, 'F1: eigenes Formular nimmt an, solange Fluent fehlt' );
	$html = apply_filters( 'the_content', '<!-- wp:shortcode -->[fluentform id="424242"]<!-- /wp:shortcode -->' );
	FFWB_Test::pruef( false !== strpos( $html, 'ffwb-form' ) || false !== strpos( $html, 'name="ffwb_zusatz"' ), 'F1: Fluent-Shortcode auf der Seite zeigt das eigene Formular' );
	$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
	wp_set_current_user( $admin[0]->ID );
	require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
	require_once ABSPATH . 'wp-admin/includes/screen.php';
	set_current_screen( 'toplevel_page_ffwb' );
	ob_start();
	FFWB_Admin::hinweise();
	FFWB_Test::pruef( false !== strpos( ob_get_clean(), 'ffwb-hinweis-ersatz' ), 'F1: Hinweis im Backend' );
	$GLOBALS['current_screen'] = null;
	wp_set_current_user( 0 );
	ob_start();
	FFWB_Fuss::ausgabe();
	FFWB_Test::pruef( false !== strpos( ob_get_clean(), 'href=' ), 'F1: Fußlink bleibt' );

	// F2: Seite wird über die gemerkte Nummer gefunden, auch wenn ihre Adresse geändert wurde.
	wp_update_post( array( 'ID' => $a['seite']['id'], 'post_name' => $slug . '-neu' ) );
	FFWB_Test::gleich( FFWB_Fuss::seite() ? (int) FFWB_Fuss::seite()->ID : 0, (int) $a['seite']['id'], 'F2: Seite über ffwb_seite_id gefunden' );
	FFWB_Test::einrichten( array( 'seite_slug' => $slug ) );
	$b3 = FFWB_Einrichtung::ausfuehren();
	FFWB_Test::pruef( 'seite_da' === $b3['seite']['code'] && (int) $b3['seite']['id'] === (int) $a['seite']['id'], 'F2: keine zweite Seite nach Adressänderung' );
	FFWB_Test::pruef( false !== strpos( FFWB_Texte::seiten_adresse(), $slug . '-neu' ), 'F2: Belehrung nennt die echte Adresse', FFWB_Texte::seiten_adresse() );
	delete_option( 'ffwb_seite_id' );
	wp_update_post( array( 'ID' => $a['seite']['id'], 'post_name' => $slug ) );
	FFWB_Test::gleich( FFWB_Fuss::seite() ? (int) FFWB_Fuss::seite()->ID : 0, (int) $a['seite']['id'], 'F2: ohne Nummer über die Adresse gefunden' );

	// F3: E-Mail-Adressen.
	FFWB_Test::gleich( FFWB_Kern::email( 'erika.muster+kurs@beispiel-kundin.example' ), 'erika.muster+kurs@beispiel-kundin.example', 'F3: Plus-Adresse' );
	FFWB_Test::gleich( FFWB_Kern::email( 'erika@beispiel' ), '', 'F3: ohne Punkt in der Domain abgelehnt' );
	FFWB_Test::gleich( FFWB_Kern::email( 'eri ka@beispiel-kundin.example' ), '', 'F3: Leerzeichen abgelehnt' );
	if ( function_exists( 'idn_to_ascii' ) ) {
		FFWB_Test::gleich( FFWB_Formular::email_ascii( 'erika@müller-test.example' ), 'erika@xn--mller-test-9db.example', 'F3: Umlaut-Domain in Punycode' );
		$w = FFWB_Formular::werte( array( 'ffwb_vorname' => 'E', 'ffwb_nachname' => 'M', 'ffwb_email' => 'erika@müller-test.example', 'ffwb_vertrag' => 'K' ) );
		FFWB_Test::gleich( FFWB_Formular::pruefen( $w ), array(), 'F3: Umlaut-Domain angenommen' );
	} else {
		echo "Hinweis: intl fehlt, Punycode-Test übersprungen.\n";
	}

	// U1: Seite anlegen erst nach den Pflichtangaben.
	FFWB_Settings::speichern( FFWB_Settings::defaults() );
	FFWB_Settings::reset();
	FFWB_Test::gleich( FFWB_Admin::gesperrt(), true, 'U1: Seite anlegen gesperrt ohne Pflichtangaben' );
	FFWB_Test::einrichten();
	FFWB_Test::gleich( FFWB_Admin::gesperrt(), false, 'U1: nach den Pflichtangaben frei' );

	// U2: „bei mir“ und „bei uns“ in der Datenschutzerklärung.
	FFWB_Test::einrichten( array( 'absender' => 'ich', 'ansprache' => 'sie' ) );
	$ds = wp_strip_all_tags( FFWB_Texte::text( 'datenschutz' ) );
	FFWB_Test::pruef( false !== strpos( $ds, 'bei mir' ) && false === strpos( $ds, 'bei uns' ), 'U2: ich-Form sagt bei mir' );
	FFWB_Test::pruef( false !== strpos( $ds, 'nach 30 Tagen' ) && false !== strpos( $ds, 'Danach lösche ich sie' ), 'S2: Datenschutz nennt die Löschung' );
	FFWB_Test::einrichten( array( 'absender' => 'wir', 'ansprache' => 'sie' ) );
	$ds = wp_strip_all_tags( FFWB_Texte::text( 'datenschutz' ) );
	FFWB_Test::pruef( false !== strpos( $ds, 'bei uns' ) && false === strpos( $ds, 'bei mir' ), 'U2: wir-Form sagt bei uns' );

	// S4: Flut von einer Verbindung: ab dem Dreifachen der Grenze nichts speichern.
	FFWB_Test::einrichten();
	FFWB_Test::bremse_leeren();
	FFWB_Test::$jetzt = time();
	$max  = 3 * (int) FFWB_Settings::get( 'bremse' )['ip_stunde'];
	$vor  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege" );
	$flut = 0;
	for ( $i = 1; $i <= $max + 2; $i++ ) {
		$r = FFWB_Test::eingang( "flut$i@beispiel-kundin.example", '203.0.113.140' );
		if ( ! empty( $r['flut'] ) ) {
			++$flut;
		}
	}
	FFWB_Test::gleich( $flut, 2, 'S4: Flut ab dem Dreifachen der Grenze abgewiesen' );
	FFWB_Test::gleich( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege" ) - $vor, $max, 'S4: abgewiesene Flut speichert nichts' );
	FFWB_Test::$jetzt = 0;

	// Runde 3, F1: Proxy-Kopfzeilen schalten die Flut-Sperre nicht ab. Sie zählen nur für den Hinweis im Status.
	FFWB_Test::bremse_leeren();
	FFWB_Test::$jetzt = time();
	$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.77';
	$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.78';
	FFWB_Test::gleich( FFWB_Kern::hinter_proxy(), false, 'F1: Einstellung „hinter Proxy“ ist standardmäßig aus' );
	$flut = 0;
	for ( $i = 1; $i <= $max + 2; $i++ ) {
		$r = FFWB_Test::eingang( "kopf$i@beispiel-kundin.example", '203.0.113.151' );
		if ( ! empty( $r['flut'] ) ) {
			++$flut;
		}
	}
	FFWB_Test::gleich( $flut, 2, 'F1: Kopfzeilen allein schalten die Flut-Sperre nicht ab' );
	FFWB_Test::gleich( (int) get_option( 'ffwb_hinweis_proxy', 0 ), 0, 'F1: Eingänge setzen keinen dauerhaften Proxy-Hinweis' );
	$st = FFWB_Status::pruefungen();
	FFWB_Test::pruef( isset( $st['proxy'] ) && null === $st['proxy']['ok'] && false !== strpos( FFWB_Admin::status_text( $st['proxy'] ), 'ffwb_client_ip' ), 'F1: Status-Aufruf mit Proxy-Kopfzeilen zeigt einen Prüfhinweis' );
	unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP'] );
	FFWB_Test::pruef( ! isset( FFWB_Status::pruefungen()['proxy'] ), 'F1: Status-Aufruf ohne Kopfzeilen zeigt keinen Proxy-Hinweis' );

	// Runde 3, F1: Mit der Einstellung „hinter Proxy“ wird gespeichert, Bestätigung von Hand.
	// Ab dem 20-Fachen der Grenze je Verbindung gilt auch dort die Sperre.
	FFWB_Test::einrichten( array( 'hinter_proxy' => 1 ) );
	FFWB_Test::gleich( FFWB_Kern::hinter_proxy(), true, 'F1: Einstellung „hinter Proxy“ gespeichert' );
	FFWB_Test::bremse_leeren();
	FFWB_Test::$mails = array();
	$grenze = 20 * (int) FFWB_Settings::get( 'bremse' )['ip_stunde'];
	$vor    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege" );
	$flut   = 0;
	$hand   = 0;
	$erste  = 0;
	for ( $i = 1; $i <= $grenze + 2; $i++ ) {
		$r = FFWB_Test::eingang( "proxy$i@beispiel-kundin.example", '203.0.113.150' );
		if ( ! empty( $r['flut'] ) ) {
			++$flut;
			$erste = $erste ? $erste : $i;
		} elseif ( $r['ok'] && ! $r['gesendet'] ) {
			++$hand;
		}
	}
	FFWB_Test::gleich( $flut, 2, 'F1: hinter Proxy erst über dem 20-Fachen gesperrt' );
	FFWB_Test::gleich( $erste, $grenze + 1, 'F1: Sperre genau ab dem 20-Fachen' );
	FFWB_Test::gleich( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege" ) - $vor, $grenze, 'F1: hinter Proxy bis zur Obergrenze alles gespeichert' );
	FFWB_Test::pruef( $hand >= $grenze - (int) FFWB_Settings::get( 'bremse' )['ip_stunde'], 'F1: über der normalen Grenze Bestätigung von Hand', "von Hand: $hand" );
	FFWB_Test::pruef( false !== strpos( FFWB_Formular::flut_html(), 'E-Mail' ), 'F1: Sperre bittet, per E-Mail zu widerrufen' );
	$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.77';
	FFWB_Test::pruef( ! isset( FFWB_Status::pruefungen()['proxy'] ), 'F1: mit Einstellung kein Proxy-Hinweis' );
	unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
	FFWB_Test::einrichten( array( 'hinter_proxy' => 0 ) );
	// Filter ffwb_hinter_proxy wirkt wie die Einstellung.
	$an = '__return_true';
	add_filter( 'ffwb_hinter_proxy', $an );
	FFWB_Test::gleich( FFWB_Kern::hinter_proxy(), true, 'F1: Filter ffwb_hinter_proxy schaltet ein' );
	remove_filter( 'ffwb_hinter_proxy', $an );
	FFWB_Test::gleich( FFWB_Kern::hinter_proxy(), false, 'F1: ohne Filter wieder aus' );
	FFWB_Test::$jetzt = 0;

	// Runde 3, F2: Speichern scheitert. Immer sofort eine Mail mit allen Angaben ans Postfach.
	FFWB_Test::bremse_leeren();
	FFWB_Test::$jetzt = time();
	FFWB_Test::$mails = array();
	$kein_insert = function ( $sql ) use ( $wpdb ) {
		return ( 0 === stripos( ltrim( $sql ), 'INSERT INTO' ) && false !== strpos( $sql, $wpdb->prefix . 'ffwb_eintraege' ) ) ? 'SELECT * FROM ffwb_gibt_es_nicht_' . wp_rand() : $sql;
	};
	add_filter( 'query', $kein_insert );
	$alt_unter = $wpdb->suppress_errors( true );
	// Zu schnell abgeschickt (Stufe „zeit“), dazu der Deckel für Warnungen voll: Die Notfall-Mail geht trotzdem raus.
	for ( $i = 0; $i < 50; $i++ ) {
		FFWB_Kern::zaehlen( 'warnung|stunde', HOUR_IN_SECONDS );
	}
	$ts = (string) FFWB_Kern::now();
	$r  = FFWB_Test::eingang( 'nichtgespeichert@beispiel-kundin.example', '203.0.113.160', array( 'ffwb_ts' => $ts, 'ffwb_tsig' => FFWB_Formular::signatur( 'ts|' . $ts ) ) );
	$notfall = array_values( array_filter( FFWB_Test::$mails, function ( $m ) { return false !== strpos( $m['subject'], 'nicht gespeichert' ); } ) );
	FFWB_Test::pruef( $r['ok'] && 0 === (int) $r['id'], 'F2: nicht gespeichert, Notfall-Mail ging raus, Besucher*in sieht Danke' );
	FFWB_Test::pruef( 1 === count( $notfall ) && 'kontakt@test-widerruf.example' === $notfall[0]['to'] && false !== strpos( $notfall[0]['message'], 'nichtgespeichert@beispiel-kundin.example' ) && false !== strpos( $notfall[0]['message'], 'Erika Mustermann' ) && false !== strpos( $notfall[0]['message'], 'Kurs Frühling' ), 'F2: Notfall-Mail mit vollen Angaben ans Postfach, trotz Stufe und Deckel' );
	// Auch die Notfall-Mail scheitert: Fehlermeldung statt Danke.
	FFWB_Test::$mails = array();
	$mail_kaputt = function ( $pre ) {
		return false;
	};
	add_filter( 'pre_wp_mail', $mail_kaputt, 99 );
	$r = FFWB_Test::eingang( 'garnichts@beispiel-kundin.example', '203.0.113.161' );
	remove_filter( 'pre_wp_mail', $mail_kaputt, 99 );
	FFWB_Test::pruef( ! $r['ok'] && array() === $r['fehler'] && ! $r['flut'], 'F2: Speichern und Notfall-Mail gescheitert: Fehler statt „angekommen“' );
	// Dasselbe über die REST-Schnittstelle: Antwort ohne ok, das Skript zeigt die Fehlermeldung mit Postfach.
	add_filter( 'pre_wp_mail', $mail_kaputt, 99 );
	$req = new WP_REST_Request( 'POST', '/' . FFWB_Formular::REST_NS . '/widerruf' );
	$ts  = (string) ( FFWB_Kern::now() - 60 );
	$req->set_body_params(
		array(
			'ffwb_vorname'       => 'Erika',
			'ffwb_nachname'      => 'Mustermann',
			'ffwb_email'         => 'rest-garnichts@beispiel-kundin.example',
			'ffwb_vertrag'       => 'Kurs Frühling',
			'ffwb_zusatz'        => '',
			'ffwb_ts'            => $ts,
			'ffwb_tsig'          => FFWB_Formular::signatur( 'ts|' . $ts ),
			'ffwb_zwei_schritte' => '1',
		)
	);
	$res = FFWB_Formular::rest( $req );
	remove_filter( 'pre_wp_mail', $mail_kaputt, 99 );
	FFWB_Test::pruef( 400 === $res->get_status() && empty( $res->get_data()['ok'] ) && ! isset( $res->get_data()['danke'] ), 'F2: REST meldet den Fehler statt Danke' );

	// Runde 4, N6: Notfall-Mail gescheitert: Status-Hinweis „Speichern fehlgeschlagen am …“.
	$st = FFWB_Status::pruefungen();
	FFWB_Test::pruef( isset( $st['speichern'] ) && false === $st['speichern']['ok'] && ( false !== strpos( FFWB_Admin::status_text( $st['speichern'] ), 'Saving failed on' ) || false !== strpos( FFWB_Admin::status_text( $st['speichern'] ), 'Speichern fehlgeschlagen am' ) ), 'N6: Status meldet „Speichern fehlgeschlagen am …“', isset( $st['speichern'] ) ? FFWB_Admin::status_text( $st['speichern'] ) : 'fehlt' );
	delete_option( 'ffwb_hinweis_speichern' );
	// N6: Notfall-Mail gescheitert, Bestätigung aber raus: Danke bleibt, Hinweis im Status.
	FFWB_Test::bremse_leeren();
	FFWB_Test::$mails = array();
	$nur_notfall_kaputt = function ( $pre, $atts ) {
		return false !== strpos( (string) $atts['subject'], 'nicht gespeichert' ) ? false : $pre;
	};
	add_filter( 'pre_wp_mail', $nur_notfall_kaputt, 99, 2 );
	$r = FFWB_Test::eingang( 'nurbestaetigung@beispiel-kundin.example', '203.0.113.164' );
	remove_filter( 'pre_wp_mail', $nur_notfall_kaputt, 99 );
	FFWB_Test::pruef( $r['ok'] && $r['gesendet'] && isset( FFWB_Status::pruefungen()['speichern'] ), 'N6: Bestätigung raus, Notfall-Mail gescheitert: Danke und Status-Hinweis' );
	delete_option( 'ffwb_hinweis_speichern' );

	// N1: Notfall-Mail mit den ungekürzten Werten wie in der Tabelle (bis 255 Zeichen), nur ans eigene Postfach.
	FFWB_Test::bremse_leeren();
	FFWB_Test::$mails = array();
	$lang = 'Vertrag ' . str_repeat( 'Lang', 70 );
	$r    = FFWB_Test::eingang( 'langer-vertrag@beispiel-kundin.example', '203.0.113.165', array( 'ffwb_vertrag' => $lang ) );
	$notfall = array_values( array_filter( FFWB_Test::$mails, function ( $m ) { return false !== strpos( $m['subject'], 'nicht gespeichert' ); } ) );
	FFWB_Test::pruef( 1 === count( $notfall ) && false !== strpos( $notfall[0]['message'], mb_substr( $lang, 0, 255 ) ) && false === strpos( $notfall[0]['message'], mb_substr( $lang, 0, 256 ) ), 'N1: Notfall-Mail enthält den Vertrag mit 255 Zeichen' );
	FFWB_Test::pruef( 1 === count( $notfall ) && 'kontakt@test-widerruf.example' === $notfall[0]['to'], 'N1: Notfall-Mail nur ans eigene Postfach' );

	// N2: Spam und nicht gespeichert: Notfall-Mail mit Hinweis statt stillem Erfolg.
	FFWB_Test::bremse_leeren();
	FFWB_Test::$mails = array();
	$r = FFWB_Test::eingang( 'spam-nichtgespeichert@beispiel-kundin.example', '203.0.113.166', array( 'ffwb_zusatz' => 'https://spam.example' ) );
	$notfall = array_values( array_filter( FFWB_Test::$mails, function ( $m ) { return false !== strpos( $m['subject'], 'nicht gespeichert' ); } ) );
	FFWB_Test::pruef( $r['ok'] && 1 === count( $notfall ) && false !== strpos( $notfall[0]['message'], 'als Spam markiert (Fallenfeld gefüllt)' ) && false !== strpos( $notfall[0]['message'], 'spam-nichtgespeichert@beispiel-kundin.example' ), 'N2: Spam ohne Speichern: Notfall-Mail mit Spam-Hinweis' );
	FFWB_Test::pruef( 0 === count( FFWB_Test::bestaetigungen() ), 'N2: Spam bekommt keine Eingangsbestätigung' );
	add_filter( 'pre_wp_mail', $mail_kaputt, 99 );
	$r = FFWB_Test::eingang( 'spam-garnichts@beispiel-kundin.example', '203.0.113.167', array( 'ffwb_zusatz' => 'https://spam.example' ) );
	remove_filter( 'pre_wp_mail', $mail_kaputt, 99 );
	FFWB_Test::pruef( ! $r['ok'], 'N2: Spam ohne Speichern und ohne Notfall-Mail: Fehler statt stillem Erfolg' );
	delete_option( 'ffwb_hinweis_speichern' );

	// M1: höchstens 30 Notfall-Mails pro Stunde. Darüber keine Mail, Besucher*in bekommt die Fehlermeldung.
	FFWB_Test::bremse_leeren();
	for ( $i = 0; $i < FFWB_Kern::NOTFALL_STUNDE; $i++ ) {
		FFWB_Kern::zaehlen( 'notfall|stunde', HOUR_IN_SECONDS );
	}
	FFWB_Test::$mails = array();
	$r = FFWB_Test::eingang( 'deckel@beispiel-kundin.example', '203.0.113.168' );
	$notfall = array_values( array_filter( FFWB_Test::$mails, function ( $m ) { return false !== strpos( $m['subject'], 'nicht gespeichert' ); } ) );
	FFWB_Test::pruef( 0 === count( $notfall ), 'M1: über 30 pro Stunde keine Notfall-Mail' );
	FFWB_Test::gleich( FFWB_Kern::NOTFALL_STUNDE, 30, 'M1: Deckel liegt bei 30 pro Stunde' );
	FFWB_Test::pruef( $r['ok'] && $r['gesendet'], 'M1: Deckel voll, Bestätigung aber raus: Danke bleibt' );
	FFWB_Test::pruef( isset( FFWB_Status::pruefungen()['speichern'] ), 'M1: Deckel voll: Status-Hinweis gesetzt' );
	// Ohne Bestätigung (Spam-Falle greift nicht, aber zu schnell abgeschickt) und Deckel voll: Fehlermeldung.
	$ts = (string) FFWB_Kern::now();
	$r  = FFWB_Test::eingang( 'deckel-schnell@beispiel-kundin.example', '203.0.113.169', array( 'ffwb_ts' => $ts, 'ffwb_tsig' => FFWB_Formular::signatur( 'ts|' . $ts ) ) );
	FFWB_Test::pruef( ! $r['ok'] && array() === $r['fehler'], 'M1: Deckel voll und keine Bestätigung: Besucher*in bekommt die Fehlermeldung' );
	delete_option( 'ffwb_hinweis_speichern' );
	FFWB_Test::bremse_leeren();

	// N4: Cache-Hinweis nur, wenn der Eintrag gespeichert ist.
	delete_option( 'ffwb_hinweis_cache' );
	delete_option( 'ffwb_hinweis_cache_nr' );
	$alt = (string) ( FFWB_Kern::now() - 2 * DAY_IN_SECONDS );
	FFWB_Test::eingang( 'cache-nichtgespeichert@beispiel-kundin.example', '203.0.113.170', array( 'ffwb_ts' => $alt, 'ffwb_tsig' => FFWB_Formular::signatur( 'ts|' . $alt ) ) );
	FFWB_Test::pruef( ! isset( FFWB_Status::pruefungen()['cache'] ), 'N4: nicht gespeichert: kein Cache-Hinweis' );
	delete_option( 'ffwb_hinweis_speichern' );
	$wpdb->suppress_errors( $alt_unter );
	remove_filter( 'query', $kein_insert );
	FFWB_Test::pruef( false !== strpos( FFWB_Texte::t( 'f_server' ), 'noch nicht angekommen' ), 'F2: Fehlermeldung sagt „noch nicht angekommen“ und nennt das Postfach' );
	FFWB_Test::$jetzt = 0;

	// Runde 3, H1: Eingang von einer Seite älter als 24 Stunden zeigt einen Hinweis im Status.
	FFWB_Test::bremse_leeren();
	delete_option( 'ffwb_hinweis_cache' );
	FFWB_Test::pruef( ! isset( FFWB_Status::pruefungen()['cache'] ), 'H1: ohne Anlass kein Cache-Hinweis' );
	$alt = (string) ( FFWB_Kern::now() - 2 * DAY_IN_SECONDS );
	$r  = FFWB_Test::eingang( 'cachehinweis@beispiel-kundin.example', '203.0.113.162', array( 'ffwb_ts' => $alt, 'ffwb_tsig' => FFWB_Formular::signatur( 'ts|' . $alt ) ) );
	$st = FFWB_Status::pruefungen();
	FFWB_Test::pruef( isset( $st['cache'] ) && false !== strpos( FFWB_Admin::status_text( $st['cache'] ), '24' ), 'H1: Status erklärt den zu langen Seitencache' );
	FFWB_Test::pruef( isset( $st['cache'] ) && (int) $r['id'] > 0 && false !== strpos( FFWB_Admin::status_text( $st['cache'] ), '#' . (int) $r['id'] ), 'N4: Cache-Hinweis nennt die Eintragsnummer', isset( $st['cache'] ) ? FFWB_Admin::status_text( $st['cache'] ) : 'fehlt' );
	delete_option( 'ffwb_hinweis_cache' );
	delete_option( 'ffwb_hinweis_cache_nr' );
	$ts = (string) FFWB_Kern::now();
	FFWB_Test::eingang( 'schnell-h1@beispiel-kundin.example', '203.0.113.163', array( 'ffwb_ts' => $ts, 'ffwb_tsig' => FFWB_Formular::signatur( 'ts|' . $ts ) ) );
	FFWB_Test::pruef( ! isset( FFWB_Status::pruefungen()['cache'] ), 'H1: zu schnell abgeschickt setzt keinen Cache-Hinweis' );

	// Runde 4, M1: Ersatzzähler liest zurück. Lässt sich auch der Transient nicht speichern, keine automatische Bestätigung.
	FFWB_Test::bremse_leeren();
	FFWB_Kern::zaehler_fehler( true );
	$ersatz = new ReflectionMethod( 'FFWB_Kern', 'zaehlen_ersatz' );
	$ersatz->setAccessible( true );
	$ersatz->invoke( null, 'testrueck', 60 );
	FFWB_Test::gleich( FFWB_Kern::zaehler_fehler(), false, 'M1: Transient gespeichert: kein Zählerfehler' );
	delete_transient( 'ffwb_rlt_testrueck' );
	$kein_transient = function () {
		return 'nicht-lesbar';
	};
	add_filter( 'pre_transient_ffwb_rlt_testrueck', $kein_transient );
	$ersatz->invoke( null, 'testrueck', 60 );
	remove_filter( 'pre_transient_ffwb_rlt_testrueck', $kein_transient );
	delete_transient( 'ffwb_rlt_testrueck' );
	FFWB_Test::gleich( FFWB_Kern::zaehler_fehler(), true, 'M1: Transient nicht zurückzulesen: Zählerfehler gemerkt' );
	FFWB_Test::$mails = array();
	$erg = FFWB_Kern::verarbeiten(
		array(
			'quelle'   => 'eigen',
			'nr'       => 999999,
			'vorname'  => 'Erika',
			'nachname' => 'Mustermann',
			'email'    => 'zaehlerfehler@beispiel-kundin.example',
			'vertrag'  => 'Kurs Frühling',
			'datum'    => '',
		)
	);
	FFWB_Test::pruef( ! $erg['gesendet'] && 'zaehler' === $erg['gebremst'] && 0 === count( FFWB_Test::bestaetigungen() ), 'M1: Zählerfehler: keine automatische Eingangsbestätigung' );
	FFWB_Kern::zaehler_fehler( true );
	$offen = get_option( 'ffwb_offen', array() );
	FFWB_Test::pruef( is_array( $offen ) && false !== strpos( serialize( $offen ), 'nicht zählen' ), 'M1: Eintrag kommt mit Grund in den Sammelbericht' );
	delete_option( 'ffwb_hinweis_bremse_db' );

	// N5: Notfall-Mail nimmt die Rohwerte aus dem Eingang, auch wenn die aufbereiteten Daten fehlen.
	FFWB_Test::bremse_leeren();
	FFWB_Test::$mails = array();
	$nf = new ReflectionMethod( 'FFWB_Kern', 'notfall' );
	$nf->setAccessible( true );
	$ok = $nf->invoke(
		null,
		'',
		array(),
		'',
		false,
		array(
			'vorname'  => "Roh\x07wert",
			'nachname' => 'Nachname-Roh',
			'email'    => 'roh@beispiel-kundin.example',
			'vertrag'  => 'Vertrag-Roh',
			'datum'    => '02.03.2026',
		)
	);
	$m = isset( FFWB_Test::$mails[0] ) ? FFWB_Test::$mails[0]['message'] : '';
	FFWB_Test::pruef( $ok && false !== strpos( $m, 'Rohwert' ) && false !== strpos( $m, 'Nachname-Roh' ) && false !== strpos( $m, 'roh@beispiel-kundin.example' ) && false !== strpos( $m, 'Vertrag-Roh' ) && false === strpos( $m, "\x07" ), 'N5: Rohwerte ohne Steuerzeichen in der Notfall-Mail' );
	FFWB_Test::bremse_leeren();
	// S4: Sammelbericht nennt, dass mehr als 500 offen sind.
	update_option( 'ffwb_offen_mehr', 42, false );
	FFWB_Test::pruef( false !== strpos( FFWB_Texte::sammelbericht( array( 'Zeile' ), false, true, 42 )['text'], '42 weitere' ), 'S4: Sammelbericht nennt die Zahl über 500' );
	delete_option( 'ffwb_offen_mehr' );

	// S3: Updater nimmt nur Pakete aus den eigenen GitHub-Releases.
	$p = FFWB_Updater::PAKET . 'v1.2.3/fines-finest-widerrufsbutton.zip';
	FFWB_Test::gleich( FFWB_Updater::gueltig( array( 'version' => '1.2.3', 'package' => $p ) ), true, 'S3: eigenes Release gültig' );
	FFWB_Test::gleich( FFWB_Updater::gueltig( array( 'version' => '1.2.3', 'package' => 'https://evil.example/x.zip' ) ), false, 'S3: fremde Adresse abgelehnt' );
	FFWB_Test::gleich( FFWB_Updater::gueltig( array( 'version' => '1.2.3', 'package' => 'https://github.com/Andere/fines-finest-widerrufsbutton/releases/download/v1/x.zip' ) ), false, 'S3: fremdes Repo abgelehnt' );
	FFWB_Test::gleich( FFWB_Updater::gueltig( array( 'version' => '1.2.3', 'package' => FFWB_Updater::PAKET . '../../x.zip' ) ), false, 'S3: .. im Pfad abgelehnt' );
	FFWB_Test::gleich( FFWB_Updater::gueltig( array( 'version' => '1.2.3-beta', 'package' => $p ) ), false, 'S3: Version mit Zusatz abgelehnt' );
	FFWB_Test::gleich( FFWB_Updater::gueltig( array( 'version' => '9.9', 'package' => $p ) ), false, 'S3: unvollständige Version abgelehnt' );
	// Ungültiger Cache wird verworfen, Fehler 30 Minuten gemerkt (kein Netz im Test).
	$netz = 0;
	$nein = function ( $pre, $args, $url ) use ( &$netz ) {
		if ( false !== strpos( $url, 'api.github.com' ) ) {
			++$netz;
			return new WP_Error( 'test', 'kein Netz im Test' );
		}
		return $pre;
	};
	add_filter( 'pre_http_request', $nein, 10, 3 );
	$alt_cache  = get_site_transient( FFWB_Updater::CACHE );
	$alt_fehler = get_site_transient( FFWB_Updater::FEHLER );
	set_site_transient( FFWB_Updater::CACHE, array( 'version' => '9.9.9', 'package' => 'https://evil.example/x.zip' ), 600 );
	delete_site_transient( FFWB_Updater::FEHLER );
	$r1 = FFWB_Updater::latest_release();
	$r2 = FFWB_Updater::latest_release();
	FFWB_Test::pruef( is_wp_error( $r1 ) && is_wp_error( $r2 ) && 1 === $netz, 'S3: ungültiger Cache verworfen, Fehler gemerkt, nur eine Abfrage', (string) $netz );
	$t = new stdClass();
	$t->response = array();
	$t = FFWB_Updater::inject_update( $t );
	FFWB_Test::pruef( empty( $t->response[ FFWB_Updater::basename() ] ), 'S3: kein Update aus ungültigen Daten' );
	ob_start();
	FFWB_Updater::status_zeile();
	$h = ob_get_clean();
	FFWB_Test::pruef( false !== strpos( $h, 'cannot check whether there is an update' ) || false !== strpos( $h, 'Gerade lässt sich nicht prüfen, ob es ein Update gibt' ), 'S3: verständliche Meldung im Status', $h );
	remove_filter( 'pre_http_request', $nein, 10 );
	delete_site_transient( FFWB_Updater::CACHE );
	delete_site_transient( FFWB_Updater::FEHLER );
	if ( false !== $alt_cache ) {
		set_site_transient( FFWB_Updater::CACHE, $alt_cache, FFWB_Updater::CACHE_TIME );
	}
	if ( false !== $alt_fehler ) {
		set_site_transient( FFWB_Updater::FEHLER, $alt_fehler, 30 * MINUTE_IN_SECONDS );
	}
	// Automatische Updates nur mit dem Recht update_plugins oder bei der Aktivierung.
	$alt_an   = get_option( 'ffwb_auto_update_an' );
	$alt_list = get_site_option( 'auto_update_plugins', array() );
	delete_option( 'ffwb_auto_update_an' );
	update_site_option( 'auto_update_plugins', array() );
	wp_set_current_user( 0 );
	FFWB_Updater::enable_auto_update_once();
	FFWB_Test::pruef( ! get_option( 'ffwb_auto_update_an' ) && ! in_array( FFWB_Updater::basename(), (array) get_site_option( 'auto_update_plugins', array() ), true ), 'S3: ohne Recht keine Änderung' );
	FFWB_Updater::enable_auto_update_once( true );
	FFWB_Test::pruef( (bool) get_option( 'ffwb_auto_update_an' ) && in_array( FFWB_Updater::basename(), (array) get_site_option( 'auto_update_plugins', array() ), true ), 'S3: bei der Aktivierung eingeschaltet' );
	update_site_option( 'auto_update_plugins', $alt_list );
	if ( false === $alt_an ) {
		delete_option( 'ffwb_auto_update_an' );
	} else {
		update_option( 'ffwb_auto_update_an', $alt_an, false );
	}

	// ------------------------------------------------------------------ 15. Admin-Ausgaben ohne Fehler
	FFWB_Test::einrichten();
	$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
	wp_set_current_user( $admin[0]->ID );
	foreach ( array( 'einrichtung', 'einstellungen', 'eintraege', 'status' ) as $t ) {
		$_GET['tab'] = $t;
		ob_start();
		FFWB_Admin::seite();
		$html = ob_get_clean();
		FFWB_Test::pruef( strlen( $html ) > 500, "Reiter $t gibt aus" );
	}
	// U1: ohne Pflichtangaben und ohne Seite ist „Seite anlegen“ gesperrt, mit Seite gibt es „Seite öffnen“.
	delete_option( 'ffwb_seite_id' );
	FFWB_Settings::speichern( array_merge( FFWB_Settings::defaults(), array( 'seite_slug' => 'ffwb-gibt-es-nicht-' . strtolower( wp_generate_password( 6, false, false ) ) ) ) );
	FFWB_Settings::reset();
	$_GET['tab'] = 'einrichtung';
	ob_start();
	FFWB_Admin::seite();
	$html = ob_get_clean();
	FFWB_Test::pruef( false !== strpos( $html, 'id="ffwb-einrichten-gesperrt"' ) && false !== strpos( $html, 'disabled' ), 'U1: Seite anlegen gesperrt, mit Hinweis' );
	FFWB_Test::einrichten( array( 'seite_slug' => $slug ) );
	ob_start();
	FFWB_Admin::seite();
	$html = ob_get_clean();
	FFWB_Test::pruef( false !== strpos( $html, 'id="ffwb-seite-oeffnen"' ) && false === strpos( $html, 'id="ffwb-einrichten-gesperrt"' ), 'U13: Seite öffnen, wenn es die Seite gibt' );
	FFWB_Test::pruef( substr_count( $html, 'ffwb-kopieren' ) >= 2, 'U13: Kopierknöpfe im Reiter Einrichtung' );
	// S2/U13: Löschknöpfe mit Rückfrage, Namen verlinkt.
	$_GET['tab'] = 'eintraege';
	ob_start();
	FFWB_Admin::seite();
	$html = ob_get_clean();
	FFWB_Test::pruef( false !== strpos( $html, 'value="ffwb_loeschen"' ) && false !== strpos( $html, 'confirm(' ) && false !== strpos( $html, 'ffwb-tabelle-huelle' ), 'S2: Löschknöpfe mit Rückfrage in der Liste' );
	FFWB_Test::pruef( (bool) preg_match( '/<a [^>]*eintrag=\d+[^>]*>[^<]*Erika/u', $html ), 'U13: Name führt zur Detailansicht' );
	// U8: Text, wenn noch nichts eingegangen ist.
	$leer = new ReflectionMethod( 'FFWB_Admin', 'eintraege_leer' );
	$leer->setAccessible( true );
	ob_start();
	$leer->invoke( null );
	$html = ob_get_clean();
	FFWB_Test::pruef( false !== strpos( $html, 'Noch kein Widerruf eingegangen' ) || false !== strpos( $html, 'No withdrawal received yet' ), 'U8: Text ohne Einträge' );
	FFWB_Test::einrichten();
	$_GET['tab']     = 'eintraege';
	$_GET['eintrag'] = $id;
	ob_start();
	FFWB_Admin::seite();
	FFWB_Test::pruef( false !== strpos( ob_get_clean(), 'csv@beispiel-kundin.example' ), 'Detailansicht' );
	unset( $_GET['eintrag'], $_GET['tab'] );

	// Filter ffwb_admin_tabs für Teil B.
	add_filter( 'ffwb_admin_tabs', function ( $t ) { $t['rechtstexte'] = array( 'title' => 'Rechtstexte und Prüfung', 'callback' => function () { echo 'TEIL-B-INHALT'; } ); return $t; } );
	$_GET['tab'] = 'rechtstexte';
	ob_start();
	FFWB_Admin::seite();
	FFWB_Test::pruef( false !== strpos( ob_get_clean(), 'TEIL-B-INHALT' ), 'Reiter über ffwb_admin_tabs' );
	unset( $_GET['tab'] );
	wp_set_current_user( 0 );

	// Shortcode-Ausgabe.
	$html = do_shortcode( '[fines_finest_widerrufsbutton]' );
	FFWB_Test::pruef( false !== strpos( $html, 'name="ffwb_zusatz"' ) && false !== strpos( $html, 'aria-describedby' ) && false !== strpos( $html, 'ffwb-schritt2' ), 'Shortcode gibt Formular aus' );
	FFWB_Test::pruef( false === strpos( $html, '_wpnonce' ), 'Kein Nonce im Formular' );
	FFWB_Test::gleich( apply_filters( 'ffwb_antwortvorlagen', array() ), array(), 'Filter ffwb_antwortvorlagen leer' );
	FFWB_Test::gleich( (int) apply_filters( 'ffwb_loeschfrist_jahre', 3 ), 3, 'Filter ffwb_loeschfrist_jahre' );
} catch ( \Throwable $t ) {
	++FFWB_Test::$fehler;
	echo 'AUSNAHME: ' . $t->getMessage() . ' in ' . $t->getFile() . ':' . $t->getLine() . "\n";
}

FFWB_Test::wiederherstellen();
echo 'Logiktests: ' . FFWB_Test::$ok . ' bestanden, ' . FFWB_Test::$fehler . " fehlgeschlagen.\n";
