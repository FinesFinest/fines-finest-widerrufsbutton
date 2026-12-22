<?php
/**
 * Gemeinsame Hilfen der Logiktests: Zähler, abgefangene Mails, Einrichten, Aufräumen.
 *
 * Wird von den Dateien *-test.php geladen, allein tut diese Datei nichts.
 *
 * @package FinesFinestWiderrufsbutton
 */

// phpcs:ignoreFile -- Testskript.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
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
