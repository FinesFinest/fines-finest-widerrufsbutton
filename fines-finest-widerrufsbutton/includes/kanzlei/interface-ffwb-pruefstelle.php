<?php
/**
 * Schnittstelle für Prüfstellen (Kanzleien, Rechtstexte-Dienste).
 *
 * Eine Prüfstelle bekommt das Prüfpaket (nur Rechtstexte und Einstellungen, keine Daten von Personen),
 * meldet einen Vorgang zurück und liefert später das Ergebnis. Registrierung über den Filter
 * ffwb_pruefstellen (id => Instanz). Alle Rückgaben prüft FFWB_Pruefung, bevor sie gespeichert werden.
 *
 * Optional: Methode einstellungen_felder() für Zugangsdaten. Rückgabe: Schlüssel => array(
 * 'label' => …, 'typ' => 'text'|'passwort'|'url', 'hilfe' => … ). Die Werte liegen in der Option
 * ffwb_pruefung_zugang und kommen über FFWB_Pruefung::zugang( $stelle, $schluessel ) zurück.
 *
 * Format der Rückgaben: docs/kanzlei-schnittstelle.md.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prüfstelle.
 */
interface FFWB_Pruefstelle {

	/**
	 * Kennung: Kleinbuchstaben, Ziffern, Binde- und Unterstrich, höchstens 40 Zeichen.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Name für die Auswahl im Backend.
	 *
	 * @return string
	 */
	public function name(): string;

	/**
	 * Ein, zwei Sätze, was die Prüfstelle tut und wie die Übertragung läuft.
	 *
	 * @return string
	 */
	public function beschreibung(): string;

	/**
	 * Prüfpaket übergeben.
	 *
	 * @param array $paket Prüfpaket (Aufbau wie der JSON-Export).
	 * @return array vorgang (string), status (eingegangen|in_pruefung|fertig|abgelehnt), meldung (optional).
	 */
	public function einreichen( array $paket ): array;

	/**
	 * Stand eines Vorgangs.
	 *
	 * @param string $vorgang Vorgangsnummer aus einreichen().
	 * @return array status, meldung (optional).
	 */
	public function status( string $vorgang ): array;

	/**
	 * Ergebnis eines Vorgangs.
	 *
	 * @param string $vorgang Vorgangsnummer.
	 * @return array geprueft_von, datum (JJJJ-MM-TT), bausteine (Liste mit id, fassung, pruefsumme, hinweise, freigegebener_text).
	 */
	public function ergebnis( string $vorgang ): array;
}
