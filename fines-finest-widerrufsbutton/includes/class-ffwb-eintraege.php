<?php
/**
 * Einträge in der Tabelle {prefix}ffwb_eintraege.
 *
 * Alle Methoden fragen die Tabelle nur, wenn FFWB_Install::ready() sie bestätigt hat.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datenzugriff.
 */
class FFWB_Eintraege {

	/**
	 * Neuer Eintrag. Speichert die Angaben so, wie die Person sie eingegeben hat (ohne HTML und
	 * Steuerzeichen, gekürzt). Die Mail nimmt die bereinigte Fassung.
	 *
	 * @param array $d vorname, nachname, email, vertrag, datum, status, quelle, fluent_entry_id.
	 * @return int Neue ID oder 0.
	 */
	public static function anlegen( $d ) {
		global $wpdb;
		if ( ! FFWB_Install::ready() ) {
			return 0;
		}
		$zeile = array(
			'eingang_gmt'     => gmdate( 'Y-m-d H:i:s', FFWB_Kern::now() ),
			'vorname'         => self::feld( isset( $d['vorname'] ) ? $d['vorname'] : '', 100 ),
			'nachname'        => self::feld( isset( $d['nachname'] ) ? $d['nachname'] : '', 100 ),
			'email'           => self::feld( isset( $d['email'] ) ? $d['email'] : '', 190 ),
			'vertrag'         => self::feld( isset( $d['vertrag'] ) ? $d['vertrag'] : '', 255 ),
			'datum'           => self::feld( isset( $d['datum'] ) ? $d['datum'] : '', 50 ),
			'status'          => isset( $d['status'] ) && 'spam' === $d['status'] ? 'spam' : 'eingang',
			'quelle'          => isset( $d['quelle'] ) && 'fluent' === $d['quelle'] ? 'fluent' : 'eigen',
			'fluent_entry_id' => isset( $d['fluent_entry_id'] ) ? absint( $d['fluent_entry_id'] ) : 0,
		);
		$ok    = $wpdb->insert( FFWB_Install::tabelle(), $zeile, array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $ok && ! FFWB_Install::tabelle_da() ) {
			// Tabelle fehlt (Umzug, Backup): einmal reparieren und neu versuchen.
			delete_option( 'ffwb_db_version' );
			if ( FFWB_Install::maybe_upgrade( true ) ) {
				$ok = $wpdb->insert( FFWB_Install::tabelle(), $zeile, array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Feldwert: ohne Tags und Steuerzeichen, gekürzt.
	 *
	 * @param mixed $v   Wert.
	 * @param int   $max Länge.
	 * @return string
	 */
	public static function feld( $v, $max ) {
		$v = is_scalar( $v ) ? (string) $v : '';
		$v = sanitize_text_field( wp_check_invalid_utf8( $v, true ) );
		return mb_substr( $v, 0, $max );
	}

	/**
	 * Ergebnis der Verarbeitung nachtragen.
	 *
	 * @param int    $id           Eintrag.
	 * @param bool   $bestaetigung Bestätigung verschickt.
	 * @param string $gebremst     Stufe der Bremse.
	 */
	public static function ergebnis( $id, $bestaetigung, $gebremst ) {
		global $wpdb;
		if ( $id < 1 || ! FFWB_Install::ready() ) {
			return;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			FFWB_Install::tabelle(),
			array(
				'bestaetigung' => $bestaetigung ? 1 : 0,
				'gebremst'     => substr( (string) $gebremst, 0, 20 ),
			),
			array( 'id' => (int) $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Ein Eintrag.
	 *
	 * @param int $id ID.
	 * @return array|null
	 */
	public static function holen( $id ) {
		global $wpdb;
		if ( ! FFWB_Install::ready() ) {
			return null;
		}
		$z = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ffwb_eintraege WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return is_array( $z ) ? $z : null;
	}

	/**
	 * Liste, neueste zuerst.
	 *
	 * @param string $status eingang, spam oder leer für alle.
	 * @param int    $seite  Seite ab 1.
	 * @param int    $pro    Einträge je Seite.
	 * @return array
	 */
	public static function liste( $status, $seite = 1, $pro = 50 ) {
		global $wpdb;
		if ( ! FFWB_Install::ready() ) {
			return array();
		}
		$von = max( 0, ( (int) $seite - 1 ) * (int) $pro );
		if ( in_array( $status, array( 'eingang', 'spam' ), true ) ) {
			$r = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ffwb_eintraege WHERE status = %s ORDER BY id DESC LIMIT %d, %d", $status, $von, (int) $pro ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$r = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ffwb_eintraege ORDER BY id DESC LIMIT %d, %d", $von, (int) $pro ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return is_array( $r ) ? $r : array();
	}

	/**
	 * Anzahl.
	 *
	 * @param string $status eingang, spam oder leer.
	 * @return int
	 */
	public static function anzahl( $status = '' ) {
		global $wpdb;
		if ( ! FFWB_Install::ready() ) {
			return 0;
		}
		if ( in_array( $status, array( 'eingang', 'spam' ), true ) ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege WHERE status = %s", $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ffwb_eintraege" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Einträge einer Adresse (Datenschutz-Werkzeuge).
	 *
	 * @param string $email Adresse.
	 * @param int    $seite Seite ab 1.
	 * @param int    $pro   Je Seite.
	 * @return array
	 */
	public static function nach_email( $email, $seite = 1, $pro = 100 ) {
		global $wpdb;
		if ( ! FFWB_Install::ready() || '' === (string) $email ) {
			return array();
		}
		$von = max( 0, ( (int) $seite - 1 ) * (int) $pro );
		$r   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ffwb_eintraege WHERE email = %s ORDER BY id ASC LIMIT %d, %d", $email, $von, (int) $pro ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return is_array( $r ) ? $r : array();
	}

	/**
	 * Zelle für CSV gegen Formel-Einschleusung entschärfen: Zellen, die mit = + - @ Tab oder CR beginnen,
	 * bekommen ein Hochkomma vorn.
	 *
	 * @param mixed $v Wert.
	 * @return string
	 */
	public static function csv_zelle( $v ) {
		$v = (string) $v;
		// Tabellenprogramme überspringen führende Leerzeichen. Deshalb auch das erste Zeichen danach prüfen.
		$l = ltrim( $v, " \t\r\n\0\x0B" );
		$g = array( '=', '+', '-', '@', "\t", "\r", "\n" );
		if ( '' !== $v && ( in_array( $v[0], $g, true ) || ( '' !== $l && in_array( $l[0], $g, true ) ) ) ) {
			$v = "'" . $v;
		}
		return $v;
	}

	/**
	 * Einen Eintrag löschen.
	 *
	 * @param int $id ID.
	 * @return int Anzahl gelöschter Einträge (0 oder 1).
	 */
	public static function loeschen( $id ) {
		global $wpdb;
		if ( ! FFWB_Install::ready() || (int) $id < 1 ) {
			return 0;
		}
		$z = self::holen( (int) $id );
		$n = (int) $wpdb->delete( $wpdb->prefix . 'ffwb_eintraege', array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $n && $z ) {
			FFWB_Hooks::still_ausfuehren(
				'ffwb_eintrag_geloescht',
				function () use ( $z ) {
					do_action( 'ffwb_eintrag_geloescht', $z );
				}
			);
		}
		return $n;
	}

	/**
	 * Spam-Einträge löschen: alle, nur die einer Adresse oder nur die älteren als N Tage.
	 *
	 * @param string $email Adresse oder leer für alle.
	 * @param int    $tage  Nur ältere als so viele Tage, 0 für alle.
	 * @return int Anzahl gelöschter Einträge.
	 */
	public static function spam_loeschen( $email = '', $tage = 0 ) {
		global $wpdb;
		if ( ! FFWB_Install::ready() ) {
			return 0;
		}
		if ( '' !== (string) $email ) {
			$n = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}ffwb_eintraege WHERE status = 'spam' AND email = %s", (string) $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} elseif ( $tage > 0 ) {
			$grenze = gmdate( 'Y-m-d H:i:s', time() - (int) $tage * DAY_IN_SECONDS );
			$n      = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}ffwb_eintraege WHERE status = 'spam' AND eingang_gmt < %s", $grenze ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$n = $wpdb->query( "DELETE FROM {$wpdb->prefix}ffwb_eintraege WHERE status = 'spam'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return (int) $n;
	}

	/**
	 * Alle Einträge als CSV-Zeilen (Kopf zuerst).
	 *
	 * @param string $status eingang, spam oder leer.
	 * @return array Liste von Zeilen (Arrays).
	 */
	public static function csv_zeilen( $status = '' ) {
		$zeilen = array( array( 'ID', 'Eingang (deutsche Zeit)', 'Vorname', 'Nachname', 'E-Mail', 'Vertrag', 'Datum', 'Status', 'Bestätigung', 'Gebremst', 'Quelle', 'Fluent-Eintrag' ) );
		$seite  = 1;
		do {
			$r = self::liste( $status, $seite, 500 );
			foreach ( $r as $z ) {
				$zeilen[] = array_map(
					array( __CLASS__, 'csv_zelle' ),
					array(
						$z['id'],
						self::zeit_lokal( $z['eingang_gmt'] ),
						$z['vorname'],
						$z['nachname'],
						$z['email'],
						$z['vertrag'],
						$z['datum'],
						$z['status'],
						$z['bestaetigung'] ? 'ja' : 'nein',
						$z['gebremst'],
						$z['quelle'],
						$z['fluent_entry_id'] ? $z['fluent_entry_id'] : '',
					)
				);
			}
			++$seite;
		} while ( count( $r ) === 500 );
		return $zeilen;
	}

	/**
	 * GMT-Zeit der Tabelle als deutsche Zeit.
	 *
	 * @param string $gmt Y-m-d H:i:s.
	 * @return string
	 */
	public static function zeit_lokal( $gmt ) {
		$ts = strtotime( $gmt . ' UTC' );
		return $ts ? FFWB_Kern::zeit( $ts ) : '';
	}
}
