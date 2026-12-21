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
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_ffwb\\_rl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ffwb\\_rl\\_%'" );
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
				'ffwb_website'  => '',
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
	$r = FFWB_Test::eingang( 'spam1@beispiel-kundin.example', '203.0.113.20', array( 'ffwb_website' => 'http://spam' ) );
	FFWB_Test::gleich( $r['ok'], true, 'Spam Fallenfeld: stiller Erfolg' );
	$e = FFWB_Eintraege::holen( $r['id'] );
	FFWB_Test::pruef( $e && 'spam' === $e['status'] && 0 === (int) $e['bestaetigung'], 'Spam markiert' );
	FFWB_Test::gleich( count( FFWB_Test::$mails ), 0, 'Spam: keine Mail' );
	FFWB_Test::gleich( FFWB_Test::$aktionen, 0, 'Spam: keine Action' );
	$off = get_option( 'ffwb_offen' );
	FFWB_Test::pruef( is_array( $off ) && 1 === count( $off ), 'Spam im Sammelbericht' );
	$ts = (string) FFWB_Kern::now();
	$r  = FFWB_Test::eingang( 'spam2@beispiel-kundin.example', '203.0.113.21', array( 'ffwb_ts' => $ts, 'ffwb_tsig' => FFWB_Formular::signatur( 'ts|' . $ts ) ) );
	$e  = FFWB_Eintraege::holen( $r['id'] );
	FFWB_Test::pruef( $r['ok'] && $e && 'spam' === $e['status'], 'Spam zu schnell' );
	$r = FFWB_Test::eingang( 'spam3@beispiel-kundin.example', '203.0.113.22', array( 'ffwb_tsig' => 'falsch' ) );
	$e = FFWB_Eintraege::holen( $r['id'] );
	FFWB_Test::pruef( $r['ok'] && $e && 'spam' === $e['status'], 'Spam falsche Signatur' );
	FFWB_Test::gleich( count( FFWB_Test::$mails ), 0, 'Spam gesamt: keine Mail' );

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

	// ------------------------------------------------------------------ 12. Datenschutz-Werkzeuge
	$ex = FFWB_Privacy::exportieren( 'kundin@beispiel-kundin.example', 1 );
	FFWB_Test::pruef( count( $ex['data'] ) >= 1 && $ex['done'], 'Export findet Einträge' );
	$er = FFWB_Privacy::loeschen( 'kundin@beispiel-kundin.example', 1 );
	FFWB_Test::pruef( false === $er['items_removed'] && true === $er['items_retained'] && $er['messages'], 'Eraser löscht nicht, meldet aufbewahrt' );
	FFWB_Test::pruef( null !== FFWB_Eintraege::holen( $id ), 'Eintrag nach Eraser noch da' );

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

	// Fluent gewählt, Fluent aus: kein Fehler.
	FFWB_Test::einrichten( array( 'formular' => 'fluent', 'formular_id' => 424242 ) );
	$s = FFWB_Status::pruefungen();
	FFWB_Test::pruef( in_array( $s['formular']['code'], array( 'fluent_fehlt', 'fluent_aus', 'formular_nicht_auf_seite' ), true ), 'Fluent fehlendes Formular erkannt', $s['formular']['code'] );
	$r = FFWB_Test::eingang( 'z@beispiel-kundin.example', '203.0.113.130' );
	FFWB_Test::gleich( $r['ok'], false, 'Eigenes Formular nimmt nicht an, wenn Fluent gewählt' );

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
	FFWB_Test::pruef( false !== strpos( $html, 'name="ffwb_website"' ) && false !== strpos( $html, 'aria-describedby' ) && false !== strpos( $html, 'ffwb-schritt2' ), 'Shortcode gibt Formular aus' );
	FFWB_Test::pruef( false === strpos( $html, '_wpnonce' ), 'Kein Nonce im Formular' );
	FFWB_Test::gleich( apply_filters( 'ffwb_antwortvorlagen', array() ), array(), 'Filter ffwb_antwortvorlagen leer' );
	FFWB_Test::gleich( (int) apply_filters( 'ffwb_loeschfrist_jahre', 3 ), 3, 'Filter ffwb_loeschfrist_jahre' );
} catch ( \Throwable $t ) {
	++FFWB_Test::$fehler;
	echo 'AUSNAHME: ' . $t->getMessage() . ' in ' . $t->getFile() . ':' . $t->getLine() . "\n";
}

FFWB_Test::wiederherstellen();
echo 'Logiktests: ' . FFWB_Test::$ok . ' bestanden, ' . FFWB_Test::$fehler . " fehlgeschlagen.\n";
