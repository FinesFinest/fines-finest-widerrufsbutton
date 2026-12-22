<?php
/**
 * Start: Hooks verbinden.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin.
 */
class FFWB_Plugin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( 'FFWB_Install', 'version_pruefen' ), 20 );
		add_action( 'plugins_loaded', array( __CLASS__, 'geladen' ), 25 );
		add_action( 'init', array( __CLASS__, 'auf_init' ) );
		add_action( 'ffwb_sammelbericht', array( 'FFWB_Kern', 'sammelbericht_senden' ) );
		add_action( 'ffwb_spam_aufraeumen', array( 'FFWB_Install', 'aufraeumen' ) );
		add_action( 'update_option_' . FFWB_Settings::OPTION, array( 'FFWB_Settings', 'reset' ) );

		// Snippet erkennen: wp_loaded läuft nach plugins_loaded und init, also nach WPCode.
		add_action( 'wp_loaded', array( 'FFWB_Snippet', 'erkennen' ) );
		add_action( 'admin_init', array( 'FFWB_Snippet', 'erkennen' ) );

		FFWB_Fluent::init();
		FFWB_Fuss::init();
		FFWB_Privacy::init();
		FFWB_Pruefung::init();
		if ( is_admin() ) {
			FFWB_Admin::init();
			FFWB_Pruefung_Admin::init();
		}
		if ( class_exists( 'FFWB_Updater' ) ) {
			FFWB_Updater::init();
		}
	}

	/**
	 * Startpunkt für Add-ons: Ab hier sind alle Klassen da und die Datenbank ist auf dem Stand der Version.
	 */
	public static function geladen() {
		FFWB_Hooks::sicher(
			'ffwb_geladen',
			function () {
				do_action( 'ffwb_geladen', FFWB_VERSION );
			}
		);
	}

	/**
	 * Auf init: Shortcodes, Blöcke, REST, Formular.
	 */
	public static function auf_init() {
		FFWB_Formular::init();
		FFWB_Fuss::registrieren();
	}

	/**
	 * Antwortvorlagen für Antworten auf Widerrufe. Ohne Add-on leer. Unvollständige fallen weg.
	 *
	 * @return array id => array( 'titel' => …, 'text' => … ).
	 */
	public static function antwortvorlagen() {
		$v   = FFWB_Hooks::sicher( 'ffwb_antwortvorlagen', fn() => apply_filters( 'ffwb_antwortvorlagen', array() ), array() );
		$out = array();
		foreach ( is_array( $v ) ? $v : array() as $id => $x ) {
			if ( is_array( $x ) && isset( $x['titel'], $x['text'] ) && is_string( $x['titel'] ) && is_string( $x['text'] ) ) {
				$out[ $id ] = $x;
			}
		}
		return $out;
	}

	/**
	 * Aufbewahrungsfrist der Einträge in Jahren (Filter ffwb_loeschfrist_jahre, Standard 3).
	 * Noch ohne automatisches Löschen: Das kommt später über die Aktion ffwb_eintraege_aufraeumen.
	 *
	 * @return int
	 */
	public static function loeschfrist_jahre() {
		$j = FFWB_Hooks::sicher( 'ffwb_loeschfrist_jahre', fn() => apply_filters( 'ffwb_loeschfrist_jahre', 3 ), 3 );
		return is_numeric( $j ) ? max( 1, (int) $j ) : 3;
	}

	/**
	 * Bleibt das Plugin still? Ja, solange das WPCode-Snippet in diesem Aufruf läuft.
	 * Geprüft zum Zeitpunkt jeder Aktion, nie doppelt Mails.
	 *
	 * @return bool
	 */
	public static function still() {
		$aktiv = FFWB_Snippet::aktiv();
		return (bool) FFWB_Hooks::sicher( 'ffwb_still', fn() => apply_filters( 'ffwb_still', $aktiv ), $aktiv );
	}
}
