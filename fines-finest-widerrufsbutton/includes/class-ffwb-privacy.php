<?php
/**
 * Anbindung an die Datenschutz-Werkzeuge von WordPress.
 *
 * Export: alle Einträge zur Adresse. Löschen: nichts wird gelöscht, die Einträge sind der Nachweis
 * des Widerrufs. WordPress meldet sie als aufbewahrt, mit Grund.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datenschutz.
 */
class FFWB_Privacy {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'vorschlag' ) );
	}

	/**
	 * Exporter registrieren.
	 *
	 * @param array $e Exporter.
	 * @return array
	 */
	public static function exporter( $e ) {
		$e['fines-finest-widerrufsbutton'] = array(
			'exporter_friendly_name' => __( 'Withdrawals (Widerrufsbutton)', 'fines-finest-widerrufsbutton' ),
			'callback'               => array( __CLASS__, 'exportieren' ),
		);
		return $e;
	}

	/**
	 * Eraser registrieren.
	 *
	 * @param array $e Eraser.
	 * @return array
	 */
	public static function eraser( $e ) {
		$e['fines-finest-widerrufsbutton'] = array(
			'eraser_friendly_name' => __( 'Withdrawals (Widerrufsbutton)', 'fines-finest-widerrufsbutton' ),
			'callback'             => array( __CLASS__, 'loeschen' ),
		);
		return $e;
	}

	/**
	 * Export.
	 *
	 * @param string $email Adresse.
	 * @param int    $page  Seite.
	 * @return array
	 */
	public static function exportieren( $email, $page = 1 ) {
		$pro    = 100;
		$zeilen = FFWB_Eintraege::nach_email( (string) $email, (int) $page, $pro );
		$daten  = array();
		foreach ( $zeilen as $z ) {
			$daten[] = array(
				'group_id'    => 'ffwb-widerrufe',
				'group_label' => __( 'Withdrawals', 'fines-finest-widerrufsbutton' ),
				'item_id'     => 'ffwb-' . (int) $z['id'],
				'data'        => array(
					array(
						'name'  => __( 'Received', 'fines-finest-widerrufsbutton' ),
						'value' => FFWB_Eintraege::zeit_lokal( $z['eingang_gmt'] ),
					),
					array(
						'name'  => __( 'First name', 'fines-finest-widerrufsbutton' ),
						'value' => $z['vorname'],
					),
					array(
						'name'  => __( 'Last name', 'fines-finest-widerrufsbutton' ),
						'value' => $z['nachname'],
					),
					array(
						'name'  => __( 'Email', 'fines-finest-widerrufsbutton' ),
						'value' => $z['email'],
					),
					array(
						'name'  => __( 'Contract', 'fines-finest-widerrufsbutton' ),
						'value' => $z['vertrag'],
					),
					array(
						'name'  => __( 'Date', 'fines-finest-widerrufsbutton' ),
						'value' => $z['datum'],
					),
				),
			);
		}
		return array(
			'data' => $daten,
			'done' => count( $zeilen ) < $pro,
		);
	}

	/**
	 * Löschen: Spam-Einträge der Adresse löschen, echte Widerrufe als aufbewahrt melden.
	 *
	 * @param string $email Adresse.
	 * @param int    $page  Seite.
	 * @return array
	 */
	public static function loeschen( $email, $page = 1 ) {
		unset( $page );
		// Spam ist kein Nachweis eines Widerrufs: Diese Einträge werden gelöscht.
		$weg = FFWB_Eintraege::spam_loeschen( (string) $email );
		$n   = count( FFWB_Eintraege::nach_email( (string) $email, 1, 1000 ) );
		return array(
			'items_removed'  => $weg > 0,
			'items_retained' => $n > 0,
			'messages'       => $n > 0 ? array( __( 'Withdrawals were kept: they are the proof of the withdrawal (Nachweis des Widerrufs). Delete them by hand once the retention period is over.', 'fines-finest-widerrufsbutton' ) ) : array(),
			'done'           => true,
		);
	}

	/**
	 * Vorschlag für die Datenschutzerklärung.
	 */
	public static function vorschlag() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'Fines Finest Widerrufsbutton', wpautop( esc_html( FFWB_Texte::datenschutz() ) ) );
		}
	}
}
