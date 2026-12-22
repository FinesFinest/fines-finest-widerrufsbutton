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
	 * Auf init: Shortcodes, Blöcke, REST, Formular.
	 */
	public static function auf_init() {
		FFWB_Formular::init();
		FFWB_Fuss::registrieren();
	}

	/**
	 * Antwortvorlagen für Antworten auf Widerrufe. Platzhalter für Teil B: Ohne Erweiterung leer.
	 *
	 * @return array id => array( 'titel' => …, 'text' => … ).
	 */
	public static function antwortvorlagen() {
		$v = apply_filters( 'ffwb_antwortvorlagen', array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Aufbewahrungsfrist der Einträge in Jahren (Filter ffwb_loeschfrist_jahre, Standard 3).
	 * Noch ohne automatisches Löschen: Das kommt später über die Aktion ffwb_eintraege_aufraeumen.
	 *
	 * @return int
	 */
	public static function loeschfrist_jahre() {
		return max( 1, (int) apply_filters( 'ffwb_loeschfrist_jahre', 3 ) );
	}

	/**
	 * Bleibt das Plugin still? Ja, solange das WPCode-Snippet in diesem Aufruf läuft.
	 * Geprüft zum Zeitpunkt jeder Aktion, nie doppelt Mails.
	 *
	 * @return bool
	 */
	public static function still() {
		return (bool) apply_filters( 'ffwb_still', FFWB_Snippet::aktiv() );
	}
}
