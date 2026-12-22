<?php
/**
 * Vertrags-Auswahl: Liste der Angebote (Kennung und Name) aus den Einstellungen.
 *
 * Leere Liste heißt: ein Freitextfeld für den Vertrag. Mit Liste zeigt das Formular eine Auswahl
 * plus „Anderes“ mit Freitext. Ein Link mit ?vertrag=Kennung wählt ein Angebot vor.
 *
 * Gespeichert und verschickt wird immer der Name, nie die Kennung. Aus dem Link kommt nie Text in
 * die Seite: Die Kennung wird nur mit der Liste verglichen.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Angebote.
 */
class FFWB_Angebote {

	/**
	 * Wert der Auswahl „Anderes“. Beginnt mit einem Unterstrich, den eine Kennung nicht haben darf.
	 */
	const ANDERES = '_anderes';

	/**
	 * Höchstens so viele Angebote.
	 */
	const MAX = 100;

	/**
	 * Höchstlänge eines Namens. So lang darf auch der Freitext in der Bestätigung sein.
	 */
	const NAME_MAX = 100;

	/**
	 * Name des Parameters im Link.
	 */
	const PARAMETER = 'vertrag';

	/**
	 * Liste lesen: Text aus den Einstellungen („Kennung | Name“ je Zeile) oder gespeicherte Liste.
	 * Ungültige Zeilen kommen nicht in die Liste und landen in fehler.
	 *
	 * @param mixed $v Text oder Liste mit kennung und name.
	 * @return array liste (kennung, name), fehler (Code „grund|Zeile“ oder leer).
	 */
	public static function einlesen( $v ) {
		$zeilen = array();
		if ( is_string( $v ) ) {
			foreach ( preg_split( '/\r\n|\r|\n/', $v ) as $nr => $zeile ) {
				if ( '' === trim( $zeile ) ) {
					continue;
				}
				$teile = explode( '|', $zeile, 2 );
				if ( 1 === count( $teile ) ) {
					// Nur ein Name: Kennung daraus bilden, zum Beispiel „Coaching Paket“ wird coaching-paket.
					$teile = array( substr( sanitize_title( $teile[0] ), 0, 60 ), $teile[0] );
				}
				$zeilen[ $nr + 1 ] = $teile;
			}
		} elseif ( is_array( $v ) ) {
			$nr = 0;
			foreach ( $v as $x ) {
				++$nr;
				if ( is_array( $x ) ) {
					$zeilen[ $nr ] = array( isset( $x['kennung'] ) ? $x['kennung'] : '', isset( $x['name'] ) ? $x['name'] : '' );
				}
			}
		}

		$liste   = array();
		$kennung = array();
		$namen   = array();
		$fehler  = '';
		foreach ( $zeilen as $nr => $teile ) {
			$k     = is_scalar( $teile[0] ) ? trim( (string) $teile[0] ) : '';
			$n     = self::name_sauber( $teile[1] );
			$grund = '';
			if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]{0,59}$/D', $k ) ) {
				$grund = 'angebote_kennung';
			} elseif ( '' === $n || mb_strlen( $n ) > self::NAME_MAX ) {
				$grund = 'angebote_name';
			} elseif ( isset( $kennung[ strtolower( $k ) ] ) || isset( $namen[ mb_strtolower( $n ) ] ) ) {
				$grund = 'angebote_doppelt';
			} elseif ( count( $liste ) >= self::MAX ) {
				$grund = 'angebote_viele';
			}
			if ( '' !== $grund ) {
				$fehler = '' !== $fehler ? $fehler : $grund . '|' . $nr;
				continue;
			}
			$kennung[ strtolower( $k ) ]  = 1;
			$namen[ mb_strtolower( $n ) ] = 1;
			$liste[]                      = array(
				'kennung' => $k,
				'name'    => $n,
			);
		}
		return array(
			'liste'  => $liste,
			'fehler' => $fehler,
		);
	}

	/**
	 * Name bereinigen, genauso wie das Formular seine Eingaben bereinigt. Nur so ist der Name nach
	 * dem Absenden noch derselbe.
	 *
	 * @param mixed $n Name.
	 * @return string
	 */
	protected static function name_sauber( $n ) {
		return trim( sanitize_text_field( FFWB_Settings::text( $n, 1000 ) ) );
	}

	/**
	 * Liste als Text für das Feld in den Einstellungen.
	 *
	 * @param mixed $liste Liste oder Text (Entwurf nach einem Fehler).
	 * @return string
	 */
	public static function als_text( $liste ) {
		if ( is_string( $liste ) ) {
			return $liste;
		}
		$zeilen = array();
		foreach ( (array) $liste as $x ) {
			if ( isset( $x['kennung'], $x['name'] ) ) {
				$zeilen[] = $x['kennung'] . ' | ' . $x['name'];
			}
		}
		return implode( "\n", $zeilen );
	}

	/**
	 * Alle Angebote. Der Filter ffwb_angebote kann Angebote ergänzen, zum Beispiel aus einem
	 * Buchungs-Plugin. Das Ergebnis wird wie eine Eingabe geprüft, Ungültiges fällt weg.
	 *
	 * @return array Kennung => Name. Leer: Freitextfeld.
	 */
	public static function liste() {
		$roh = (array) FFWB_Settings::get( 'angebote' );
		$neu = FFWB_Hooks::sicher(
			'ffwb_angebote',
			function () use ( $roh ) {
				return apply_filters( 'ffwb_angebote', $roh );
			},
			$roh
		);
		if ( is_array( $neu ) && $neu !== $roh ) {
			$erg = self::einlesen( $neu );
			$roh = $erg['liste'];
		}
		$out = array();
		foreach ( $roh as $x ) {
			$out[ $x['kennung'] ] = $x['name'];
		}
		return $out;
	}

	/**
	 * Kennung in der Liste suchen. Groß- und Kleinschreibung ist egal, die Liste lässt keine zwei
	 * Kennungen zu, die sich nur darin unterscheiden.
	 *
	 * @param mixed $k Kennung aus Link oder Formular.
	 * @return string Kennung aus der Liste oder leer.
	 */
	public static function finden( $k ) {
		if ( ! is_scalar( $k ) || '' === (string) $k ) {
			return '';
		}
		foreach ( array_keys( self::liste() ) as $x ) {
			if ( strtolower( (string) $x ) === strtolower( (string) $k ) ) {
				return (string) $x;
			}
		}
		return '';
	}

	/**
	 * Vorauswahl aus dem Link (?vertrag=Kennung). Unbekanntes ergibt keine Vorauswahl.
	 *
	 * @return string Kennung aus der Liste oder leer.
	 */
	public static function vorauswahl() {
		// Nur Vergleich mit der Liste, der Wert selbst wird nie ausgegeben.
		return isset( $_GET[ self::PARAMETER ] ) && is_string( $_GET[ self::PARAMETER ] ) ? self::finden( sanitize_text_field( wp_unslash( $_GET[ self::PARAMETER ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Auswahl und Freitext zu einer Angabe zusammenführen. Es geht nie etwas verloren: Wer ohne
	 * JavaScript ein Angebot wählt und dazu schreibt, bekommt beides in die Erklärung.
	 *
	 * @param mixed  $wahl Kennung, „_anderes“, leer oder unbekannt.
	 * @param string $text Freitext.
	 * @return string
	 */
	public static function zusammen( $wahl, $text ) {
		$k = self::finden( $wahl );
		if ( '' === $k ) {
			// „Anderes“, nichts gewählt oder ein Angebot, das es nicht mehr gibt: Es zählt der Freitext.
			return $text;
		}
		$liste = self::liste();
		$name  = $liste[ $k ];
		if ( '' === $text || $text === $name || 0 === strpos( $text, $name . ': ' ) ) {
			return '' === $text ? $name : $text;
		}
		return $name . ': ' . $text;
	}

	/**
	 * Angabe wieder in Auswahl und Freitext zerlegen (Zurück ohne JavaScript).
	 *
	 * @param string $vertrag Angabe.
	 * @return array wahl, text.
	 */
	public static function zerlegen( $vertrag ) {
		$treffer = self::treffer( $vertrag );
		if ( '' === $vertrag ) {
			return array( '', '' );
		}
		if ( null === $treffer ) {
			return array( self::ANDERES, $vertrag );
		}
		return array( $treffer[0], (string) substr( $vertrag, strlen( $treffer[1] ) + 2 ) );
	}

	/**
	 * Beginnt die Angabe mit dem Namen eines Angebots (allein oder mit „: “ und Zusatz)?
	 * Der längste passende Name gewinnt.
	 *
	 * @param string $vertrag Angabe.
	 * @return array|null Kennung und Name.
	 */
	protected static function treffer( $vertrag ) {
		$bester = null;
		foreach ( self::liste() as $k => $n ) {
			if ( ( $vertrag === $n || 0 === strpos( $vertrag, $n . ': ' ) ) && ( null === $bester || strlen( $n ) > strlen( $bester[1] ) ) ) {
				$bester = array( (string) $k, $n );
			}
		}
		return $bester;
	}

	/**
	 * Kennung des Angebots zu einer Angabe, für Add-ons (zum Beispiel ein Buchungs-Plugin).
	 *
	 * @param mixed $vertrag Angabe aus einem Eintrag.
	 * @return string Kennung oder leer, wenn die Angabe zu keinem Angebot gehört.
	 */
	public static function kennung( $vertrag ) {
		$treffer = is_scalar( $vertrag ) ? self::treffer( trim( (string) $vertrag ) ) : null;
		return $treffer ? $treffer[0] : '';
	}

	/**
	 * Adresse der Widerrufsseite, auf Wunsch mit vorausgewähltem Angebot. Für Knöpfe und Mails in Add-ons.
	 *
	 * @param string $kennung Kennung. Eine unbekannte ergibt die Adresse ohne Vorauswahl.
	 * @return string Adresse (vor der Ausgabe mit esc_url() behandeln) oder leer, solange die Seite nicht live ist.
	 */
	public static function link( $kennung = '' ) {
		$z = FFWB_Fuss::zustand();
		if ( ! $z || ! $z['live'] || FFWB_Plugin::still() ) {
			return '';
		}
		$k = self::finden( $kennung );
		return '' === $k ? $z['url'] : add_query_arg( self::PARAMETER, rawurlencode( $k ), $z['url'] );
	}

	/**
	 * Vertrag für die Mail bereinigen. Namen aus deiner Liste bleiben, wie du sie eingetragen hast.
	 * Alles, was Besucher*innen selbst schreiben, geht durch FFWB_Kern::frei().
	 *
	 * @param mixed $vertrag Angabe.
	 * @return string
	 */
	public static function bereinigen( $vertrag ) {
		$v       = is_scalar( $vertrag ) ? trim( (string) $vertrag ) : '';
		$treffer = self::treffer( $v );
		if ( null === $treffer ) {
			return FFWB_Kern::frei( $v, 100 );
		}
		$rest = FFWB_Kern::frei( (string) substr( $v, strlen( $treffer[1] ) + 2 ), 100 );
		return $treffer[1] . ( '' !== $rest ? ': ' . $rest : '' );
	}
}
