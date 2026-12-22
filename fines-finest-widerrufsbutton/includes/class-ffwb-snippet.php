<?php
/**
 * Übernahme aus dem WPCode-Snippet (ffw-widerrufsbutton.php).
 *
 * Es gibt zwei Fassungen des Snippets: die allgemeine (Konstante FFW_CFG, Funktion ffw_c) und eine
 * ältere (Funktion gbw_clean, Werte in GBW_FORM_ID, GBW_SLUG und GBW_INFO).
 *
 * Läuft eine davon, bleibt das Plugin still: keine eigenen
 * Mails, kein Fußzeilen-Link, keine Formularausgabe. Geprüft wird zum Zeitpunkt jeder Aktion, nicht
 * einmal beim Laden. So ist es egal, wann WPCode das Snippet ausführt. Läuft es in diesem Aufruf,
 * hat es seine Hooks registriert. Dann tritt das Plugin zurück. Nie doppelt Mails.
 *
 * Die Werte des Snippets übernimmt das Plugin einmal in ffwb_settings, aber nur Werte, die keine
 * Beispielwerte sind und im Plugin noch leer oder Beispielwert sind.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Erkennung und Übernahme.
 */
class FFWB_Snippet {

	/**
	 * Läuft das Snippet in diesem Aufruf? Es zählt nur die Funktion: Jede Fassung mit FFW_CFG legt auch
	 * ffw_c() an. Eine übrig gebliebene Konstante allein verschickt keine Mails, das Plugin muss dann arbeiten.
	 *
	 * @return bool
	 */
	public static function aktiv() {
		return function_exists( 'ffw_c' ) || self::aelter();
	}

	/**
	 * Läuft die ältere Fassung? Es zählt die Funktion: Mit ihr registriert die Fassung ihre Hooks.
	 * Die Konstanten allein reichen nicht. Stehen sie noch in der wp-config.php, obwohl das Snippet
	 * aus ist, muss das Plugin arbeiten, sonst nimmt niemand Widerrufe an.
	 *
	 * @return bool
	 */
	protected static function aelter() {
		return function_exists( 'gbw_clean' );
	}

	/**
	 * Erkennung merken und Werte einmal übernehmen. Läuft auf wp_loaded und admin_init.
	 */
	public static function erkennen() {
		if ( ! self::aktiv() ) {
			return;
		}
		$jetzt = time();
		$alt   = (int) get_option( 'ffwb_snippet_gesehen', 0 );
		if ( $jetzt - $alt > 300 ) {
			update_option( 'ffwb_snippet_gesehen', $jetzt, false );
			update_option( 'ffwb_snippet_art', self::aelter() ? 'aelter' : 'neu', false );
		}
		if ( ! get_option( 'ffwb_snippet_uebernommen' ) ) {
			self::uebernehmen();
		}
	}

	/**
	 * Wurde das Snippet in letzter Zeit gesehen (auch in einem anderen Aufruf)?
	 *
	 * @return bool
	 */
	public static function kuerzlich() {
		return self::aktiv() || ( time() - (int) get_option( 'ffwb_snippet_gesehen', 0 ) ) < DAY_IN_SECONDS;
	}

	/**
	 * Wann lief das Snippet zuletzt? Auf fünf Minuten genau.
	 *
	 * @return int Zeitstempel, 0 wenn nie.
	 */
	public static function gesehen() {
		return (int) get_option( 'ffwb_snippet_gesehen', 0 );
	}

	/**
	 * War es zuletzt die ältere Fassung? Läuft das Snippet nur auf der Website, sieht das Backend es nicht
	 * selbst. Deshalb steht die Art in einer Option.
	 *
	 * @return bool
	 */
	public static function ist_aelter() {
		return self::aelter() || ( ! self::aktiv() && 'aelter' === get_option( 'ffwb_snippet_art' ) );
	}

	/**
	 * Einen Wert des Snippets lesen, geprüft wie dort.
	 *
	 * @param string $k Schlüssel.
	 * @return mixed
	 */
	protected static function wert( $k ) {
		if ( function_exists( 'ffw_c' ) ) {
			return ffw_c( $k );
		}
		if ( self::aelter() ) {
			// Nur diese drei Werte stehen dort lesbar. Name, Anschrift, Farben und Angebote stehen fest im
			// Mailtext und im Skript, die trägst du in den Einstellungen selbst ein.
			$namen = array(
				'formular_id' => 'GBW_FORM_ID',
				'seite_slug'  => 'GBW_SLUG',
				'postfach'    => 'GBW_INFO',
			);
			if ( isset( $namen[ $k ] ) && defined( $namen[ $k ] ) && is_scalar( constant( $namen[ $k ] ) ) ) {
				return constant( $namen[ $k ] );
			}
		}
		return null;
	}

	/**
	 * Werte einmal übernehmen. Das Formular steht danach auf Fluent mit der Nummer aus dem Snippet.
	 *
	 * @return bool
	 */
	public static function uebernehmen() {
		if ( ! self::aktiv() ) {
			return false;
		}
		$roh = get_option( FFWB_Settings::OPTION, array() );
		$roh = is_array( $roh ) ? $roh : array();
		$std = FFWB_Settings::defaults();
		foreach ( array( 'formular_id', 'seite_slug', 'postfach', 'absender_name', 'firma', 'gruss_name', 'anschrift', 'impressum', 'datenschutz', 'ansprache', 'absender', 'wort_vertrag', 'folge', 'datum_label', 'farbe_haupt', 'farbe_flaeche', 'farbe_akzent', 'farbe_text', 'schrift_titel', 'fuss_ziel', 'fuss_stil', 'bremse' ) as $k ) {
			$v = self::wert( $k );
			if ( 'bremse' === $k ) {
				if ( is_array( $v ) ) {
					$alt = isset( $roh['bremse'] ) && is_array( $roh['bremse'] ) ? $roh['bremse'] : array();
					foreach ( $v as $bk => $bv ) {
						if ( isset( $std['bremse'][ $bk ] ) ) {
							$jetzt = isset( $alt[ $bk ] ) ? $alt[ $bk ] : null;
							if ( self::nehmen( $bv, $jetzt, $std['bremse'][ $bk ] ) ) {
								$alt[ $bk ] = $bv;
							}
						}
					}
					$roh['bremse'] = $alt;
				}
				continue;
			}
			$jetzt = isset( $roh[ $k ] ) ? $roh[ $k ] : null;
			if ( self::nehmen( $v, $jetzt, isset( $std[ $k ] ) ? $std[ $k ] : null ) ) {
				$roh[ $k ] = $v;
			}
		}
		// Fluent nur, wenn eine Formularnummer feststeht. Sonst bleibt das eigene Formular.
		if ( isset( $roh['formular_id'] ) && (int) $roh['formular_id'] > 0 ) {
			$roh['formular'] = 'fluent';
		}
		if ( empty( $roh['vertragspartnerin'] ) || 'Vorname Nachname, Firma' === $roh['vertragspartnerin'] ) {
			$roh['vertragspartnerin'] = isset( $roh['absender_name'] ) ? $roh['absender_name'] : '';
		}
		$erg = FFWB_Settings::pruefen( $roh );
		FFWB_Settings::speichern( $erg['werte'] );
		update_option( 'ffwb_snippet_uebernommen', time(), false );
		return true;
	}

	/**
	 * Einen Wert aus dem Snippet nehmen? Nur wenn er kein Beispielwert ist und im Plugin noch nichts
	 * Eigenes steht (leer oder Beispielwert). So überschreibt das Snippet keine Angaben aus dem Plugin.
	 *
	 * @param mixed $snippet  Wert im Snippet.
	 * @param mixed $plugin   Wert im Plugin.
	 * @param mixed $beispiel Beispielwert.
	 * @return bool
	 */
	protected static function nehmen( $snippet, $plugin, $beispiel ) {
		if ( null === $snippet || '' === $snippet || is_array( $snippet ) || is_array( $plugin ) || ( null !== $beispiel && (string) $snippet === (string) $beispiel ) ) {
			return false;
		}
		return null === $plugin || '' === $plugin || 0 === $plugin || ( null !== $beispiel && (string) $plugin === (string) $beispiel );
	}

	/**
	 * Stand des Snippets nur lesend (ffw_last, ffw_offen, bei der älteren Fassung gbw_last), für die Statusseite.
	 *
	 * @return array last, offen.
	 */
	public static function info() {
		$last  = get_option( 'ffw_last' );
		$last  = is_array( $last ) ? $last : get_option( 'gbw_last' );
		$offen = get_option( 'ffw_offen' );
		return array(
			'last'  => is_array( $last ) ? $last : null,
			'offen' => is_array( $offen ) ? count( $offen ) : 0,
		);
	}
}
