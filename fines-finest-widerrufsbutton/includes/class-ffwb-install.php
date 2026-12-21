<?php
/**
 * Aktivierung, Tabelle, Upgrade, Geheimnis.
 *
 * Muster wie FFBooking_Install: Nach dbDelta() wird die Tabelle mit SHOW TABLES geprüft. Erst dann
 * steht ffwb_db_version. Fehlt sie, steht der Grund als Hinweis im Backend. Der nächste Aufruf
 * versucht es erneut. Bis dahin fragt das Plugin die Tabelle nirgends ab.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installation.
 */
class FFWB_Install {

	const FEHLER_OPTION = 'ffwb_install_fehler';

	/**
	 * Ergebnis in diesem Aufruf. Null: noch nicht geprüft.
	 *
	 * @var bool|null
	 */
	protected static $ready = null;

	/**
	 * Tabellenname.
	 *
	 * @return string
	 */
	public static function tabelle() {
		global $wpdb;
		return $wpdb->prefix . 'ffwb_eintraege';
	}

	/**
	 * Aktivierung. Gibt nichts aus.
	 */
	public static function activate() {
		self::geheimnis();
		if ( ! is_array( get_option( FFWB_Settings::OPTION ) ) ) {
			add_option( FFWB_Settings::OPTION, FFWB_Settings::defaults(), '', false );
		}
		self::maybe_upgrade( true );
		update_option( 'ffwb_version', FFWB_VERSION, false );
		set_transient( 'ffwb_aktiviert', 1, 300 );
		self::aufraeumen_planen();
		if ( class_exists( 'FFWB_Updater' ) ) {
			FFWB_Updater::enable_auto_update_once( true );
		}
	}

	/**
	 * Deaktivierung: geplante Ereignisse weg. Eine offene Liste für den Sammelbericht bleibt,
	 * nach der Aktivierung wird sie mit dem nächsten Eingang verschickt.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'ffwb_sammelbericht' );
		wp_clear_scheduled_hook( 'ffwb_spam_aufraeumen' );
	}

	/**
	 * Täglichen Lauf planen, der Spam nach 30 Tagen und abgelaufene Zähler löscht.
	 */
	public static function aufraeumen_planen() {
		if ( ! wp_next_scheduled( 'ffwb_spam_aufraeumen' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ffwb_spam_aufraeumen' );
		}
	}

	/**
	 * Der tägliche Lauf. Echte Widerrufe bleiben immer stehen.
	 */
	public static function aufraeumen() {
		FFWB_Eintraege::spam_loeschen( '', 30 );
		FFWB_Kern::zaehler_aufraeumen();
	}

	/**
	 * Version bei jedem Laden vergleichen (Updates lösen keine Aktivierung aus).
	 */
	public static function version_pruefen() {
		if ( get_option( 'ffwb_version' ) !== FFWB_VERSION ) {
			self::geheimnis();
			self::maybe_upgrade( true );
			update_option( 'ffwb_version', FFWB_VERSION, false );
		}
		// Steht der Sammelbericht noch aus, aber kein Ereignis (zum Beispiel nach Deaktivierung), neu planen.
		$offen = get_option( 'ffwb_offen', array() );
		if ( is_array( $offen ) && $offen && ! wp_next_scheduled( 'ffwb_sammelbericht' ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'ffwb_sammelbericht' );
		}
		self::aufraeumen_planen();
	}

	/**
	 * Eigenes Geheimnis für Signaturen (nicht wp_salt()).
	 *
	 * @return string
	 */
	public static function geheimnis() {
		$g = get_option( 'ffwb_geheimnis' );
		if ( ! is_string( $g ) || strlen( $g ) < 32 ) {
			$g = wp_generate_password( 64, true, true );
			update_option( 'ffwb_geheimnis', $g, false );
		}
		return $g;
	}

	/**
	 * Tabelle prüfen, bei Bedarf anlegen.
	 *
	 * @param bool $force Neu prüfen.
	 * @return bool Ob die Tabelle steht.
	 */
	public static function maybe_upgrade( $force = false ) {
		if ( null === self::$ready || $force ) {
			self::$ready = self::upgrade( $force );
		}
		return self::$ready;
	}

	/**
	 * Steht die Tabelle? Nur dann greift das Plugin auf sie zu.
	 *
	 * @return bool
	 */
	public static function ready() {
		return self::maybe_upgrade();
	}

	/**
	 * Gibt es die Tabelle wirklich?
	 *
	 * @return bool
	 */
	public static function tabelle_da() {
		global $wpdb;
		$t = self::tabelle();
		return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Anlegen und prüfen.
	 *
	 * @param bool $pruefen Auch bei aktueller Schemaversion nachsehen, ob die Tabelle da ist.
	 * @return bool
	 */
	protected static function upgrade( $pruefen ) {
		global $wpdb;

		if ( FFWB_DB_VERSION === (int) get_option( 'ffwb_db_version', 0 ) && ! $pruefen ) {
			return true;
		}
		if ( FFWB_DB_VERSION === (int) get_option( 'ffwb_db_version', 0 ) && self::tabelle_da() ) {
			return true;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$t       = self::tabelle();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			eingang_gmt datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			vorname varchar(100) NOT NULL DEFAULT '',
			nachname varchar(100) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			vertrag varchar(255) NOT NULL DEFAULT '',
			datum varchar(50) NOT NULL DEFAULT '',
			status varchar(10) NOT NULL DEFAULT 'eingang',
			bestaetigung tinyint(1) NOT NULL DEFAULT 0,
			gebremst varchar(20) NOT NULL DEFAULT '',
			quelle varchar(10) NOT NULL DEFAULT 'eigen',
			fluent_entry_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY eingang_gmt (eingang_gmt),
			KEY email (email),
			KEY status (status)
		) {$charset};";

		$unterdruecken = $wpdb->suppress_errors();
		dbDelta( $sql );
		$meldung = (string) $wpdb->last_error;
		$wpdb->suppress_errors( $unterdruecken );

		if ( ! self::tabelle_da() ) {
			update_option(
				self::FEHLER_OPTION,
				array(
					'tabelle' => $t,
					'meldung' => mb_substr( $meldung, 0, 300 ),
					'zeit'    => time(),
				),
				false
			);
			delete_option( 'ffwb_db_version' );
			return false;
		}

		update_option( 'ffwb_db_version', FFWB_DB_VERSION, false );
		delete_option( self::FEHLER_OPTION );
		return true;
	}

	/**
	 * Für Tests: Zwischenspeicher zurücksetzen.
	 */
	public static function reset() {
		self::$ready = null;
	}
}
