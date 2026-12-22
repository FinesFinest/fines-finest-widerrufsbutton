<?php
/**
 * Schutz für die Schnittstellen: Ein Fehler in einem Add-on darf nie verhindern, dass ein Widerruf
 * gespeichert, bestätigt und der Person richtig gemeldet wird.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hooks abgesichert aufrufen.
 */
class FFWB_Hooks {

	/**
	 * Option mit dem letzten Fehler eines Add-ons (Hook, Meldung, Zeit) für den Status-Reiter.
	 */
	const FEHLER_OPTION = 'ffwb_hinweis_addon';

	/**
	 * Ort des Fehlers, wenn ein Filter die falsche Form geliefert hat.
	 */
	const FORM = 'form';

	/**
	 * Einen Hook aufrufen und Fehler darin abfangen.
	 *
	 * @param string   $name   Name des Hooks, für das Protokoll.
	 * @param callable $aufruf Funktion mit dem apply_filters() oder do_action().
	 * @param mixed    $ersatz Ergebnis bei einem Fehler.
	 * @return mixed
	 */
	public static function sicher( $name, $aufruf, $ersatz = null ) {
		global $wp_current_filter;
		$stapel = is_array( $wp_current_filter ) ? $wp_current_filter : array();
		try {
			return call_user_func( $aufruf );
		} catch ( \Throwable $t ) {
			// WordPress räumt seinen Merker für den laufenden Hook nach einem Fehler nicht selbst auf.
			$wp_current_filter = $stapel; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			self::merken( $name, $t );
			return $ersatz;
		}
	}

	/**
	 * Wie sicher(), dazu ohne Ausgabe: Was ein Add-on dabei ausgibt, würde die Antwort an die Person
	 * zerstören. Das Formular zeigte dann einen Fehler, obwohl der Widerruf angekommen ist.
	 *
	 * @param string   $name   Name des Hooks.
	 * @param callable $aufruf Funktion mit dem do_action().
	 */
	public static function still_ausfuehren( $name, $aufruf ) {
		$ebene = ob_get_level();
		ob_start();
		self::sicher( $name, $aufruf );
		// Einen Puffer, den das Add-on gegen Schließen gesperrt hat, bekommt niemand zu. Dann aufhören statt endlos laufen.
		while ( ob_get_level() > $ebene && @ob_end_clean() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Generic.CodeAnalysis.EmptyStatement.DetectedWhile
			continue;
		}
	}

	/**
	 * Fehler protokollieren und für den Status merken, höchstens einmal pro Stunde.
	 * In der Option steht nur der Ort des Fehlers, nicht die Meldung: Die könnte Angaben von
	 * Besucher*innen enthalten.
	 *
	 * @param string     $name Hook.
	 * @param \Throwable $t    Fehler.
	 */
	protected static function merken( $name, $t ) {
		FFWB_Kern::log( 'Fehler in einem Add-on am Hook ' . $name . ': ' . get_class( $t ) . ' in ' . basename( $t->getFile() ) . ' Zeile ' . $t->getLine() );
		self::speichern( $name, basename( $t->getFile() ) . ':' . $t->getLine() );
	}

	/**
	 * Ein Filter hat etwas geliefert, mit dem das Plugin nichts anfangen kann. Es arbeitet mit seinem
	 * eigenen Wert weiter, der Status weist darauf hin.
	 *
	 * @param string $name Hook.
	 */
	public static function falsche_form( $name ) {
		self::speichern( $name, self::FORM );
	}

	/**
	 * Fehler für den Status ablegen.
	 *
	 * @param string $name Hook.
	 * @param string $ort  Datei und Zeile oder FORM.
	 */
	protected static function speichern( $name, $ort ) {
		$alt = get_option( self::FEHLER_OPTION );
		if ( is_array( $alt ) && isset( $alt['zeit'], $alt['hook'] ) && $alt['hook'] === $name && FFWB_Kern::now() - (int) $alt['zeit'] < HOUR_IN_SECONDS ) {
			return;
		}
		update_option(
			self::FEHLER_OPTION,
			array(
				'hook' => $name,
				'ort'  => $ort,
				'zeit' => FFWB_Kern::now(),
			),
			false
		);
	}

	/**
	 * Letzter Fehler eines Add-ons aus den letzten 30 Tagen.
	 *
	 * @return array|null hook, ort, zeit.
	 */
	public static function letzter_fehler() {
		$f = get_option( self::FEHLER_OPTION );
		if ( ! is_array( $f ) || empty( $f['zeit'] ) || empty( $f['hook'] ) ) {
			return null;
		}
		if ( FFWB_Kern::now() - (int) $f['zeit'] > 30 * DAY_IN_SECONDS ) {
			delete_option( self::FEHLER_OPTION );
			return null;
		}
		return $f;
	}
}
