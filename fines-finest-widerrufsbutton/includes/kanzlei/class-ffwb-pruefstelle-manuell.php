<?php
/**
 * Standard-Prüfstelle „Manuell“: nichts wird übertragen.
 *
 * Die Kundin lädt das Prüfpaket herunter, gibt es selbst an ihre Kanzlei und trägt das Ergebnis
 * im Backend von Hand ein. Darum braucht dieser Weg keine Zustimmung zur Übertragung.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manuelle Prüfung.
 */
class FFWB_Pruefstelle_Manuell implements FFWB_Pruefstelle {

	/**
	 * Kennung.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'manuell';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name(): string {
		return __( 'Manual (download and enter the result by hand)', 'fines-finest-widerrufsbutton' );
	}

	/**
	 * Beschreibung.
	 *
	 * @return string
	 */
	public function beschreibung(): string {
		return __( 'You download the review package and pass it on to your law firm yourself. Nothing is sent from this website. When the review is done, you enter the result here.', 'fines-finest-widerrufsbutton' );
	}

	/**
	 * Übergabe vermerken. Es wird nichts gesendet.
	 *
	 * @param array $paket Prüfpaket (unbenutzt).
	 * @return array
	 */
	public function einreichen( array $paket ): array {
		unset( $paket );
		return array(
			'vorgang' => 'manuell-' . gmdate( 'Ymd-His' ),
			'status'  => 'eingegangen',
			'meldung' => '',
		);
	}

	/**
	 * Stand: Das weiß nur die Kundin.
	 *
	 * @param string $vorgang Vorgang.
	 * @return array
	 */
	public function status( string $vorgang ): array {
		unset( $vorgang );
		return array(
			'status'  => 'in_pruefung',
			'meldung' => '',
		);
	}

	/**
	 * Ergebnis: kommt beim manuellen Weg aus dem Formular im Backend.
	 *
	 * @param string $vorgang Vorgang.
	 * @return array
	 */
	public function ergebnis( string $vorgang ): array {
		unset( $vorgang );
		return array();
	}
}
