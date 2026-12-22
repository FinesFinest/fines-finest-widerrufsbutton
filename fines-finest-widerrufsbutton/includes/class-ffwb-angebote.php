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
	 * Liste lesen: Text aus den Einstellungen („Kennung | Name“ je Zeile, die Kennung ist freiwillig)
	 * oder Liste mit kennung und name (gespeichert oder aus einem Add-on).
	 *
	 * Im Text macht das Plugin aus jeder Kennung eine gültige und bildet fehlende aus dem Namen. In einer
	 * Liste müssen die Kennungen stimmen, weil das Add-on mit ihnen weiterarbeitet.
	 * Ungültige Zeilen kommen nicht in die Liste und landen in fehler.
	 *
	 * @param mixed $v Text oder Liste mit kennung und name.
	 * @return array liste (kennung, name), fehler (Codes „grund|Zeile“, mit Komma getrennt, oder leer),
	 *               zeichen (Zeilen, in denen Zeichen wie < > " aus dem Namen weggefallen sind).
	 */
	public static function einlesen( $v ) {
		$text   = is_string( $v );
		$zeilen = array();
		if ( $text ) {
			foreach ( preg_split( '/\r\n|\r|\n/', $v ) as $nr => $zeile ) {
				if ( '' !== trim( $zeile ) ) {
					$teile             = explode( '|', $zeile, 2 );
					$zeilen[ $nr + 1 ] = 1 === count( $teile ) ? array( '', $teile[0] ) : array( self::kennung_sauber( $teile[0] ), $teile[1] );
				}
			}
		} elseif ( is_array( $v ) ) {
			$nr = 0;
			foreach ( $v as $x ) {
				++$nr;
				if ( is_array( $x ) ) {
					$k             = isset( $x['kennung'] ) && is_scalar( $x['kennung'] ) ? trim( (string) $x['kennung'] ) : '';
					$zeilen[ $nr ] = array( $k, isset( $x['name'] ) ? $x['name'] : '' );
				}
			}
		}

		$gut       = array();
		$kennungen = array();
		$namen     = array();
		$fehler    = array();
		$zeichen   = array();
		foreach ( $zeilen as $nr => $teile ) {
			$k     = $teile[0];
			$n     = self::name_sauber( $teile[1] );
			$klein = mb_strtolower( $n );
			if ( ! $text && ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]{0,59}$/D', $k ) ) {
				$fehler[ $nr ] = 'angebote_kennung';
			} elseif ( '' === $n ) {
				$fehler[ $nr ] = 'angebote_name';
			} elseif ( mb_strlen( $n ) > self::NAME_MAX ) {
				$fehler[ $nr ] = 'angebote_lang';
			} elseif ( isset( $namen[ $klein ] ) ) {
				$fehler[ $nr ] = 'angebote_doppelt';
			} elseif ( '' !== $k && isset( $kennungen[ strtolower( $k ) ] ) ) {
				$fehler[ $nr ] = 'angebote_kennung_doppelt';
			} elseif ( count( $gut ) >= self::MAX ) {
				$fehler[ $nr ] = 'angebote_viele';
				break;
			} else {
				if ( '' !== $k ) {
					$kennungen[ strtolower( $k ) ] = 1;
				}
				$namen[ $klein ] = $nr;
				$gut[ $nr ]      = array(
					'kennung' => $k,
					'name'    => $n,
				);
				if ( $text && preg_match( '/[<>"]/', $teile[1] ) ) {
					$zeichen[] = $nr;
				}
			}
		}
		// „Coaching: Modul 2“ neben „Coaching“: So schreibt das Formular auch einen Teil von „Coaching“ auf.
		foreach ( $namen as $klein => $nr ) {
			foreach ( array_keys( $namen ) as $anderer ) {
				if ( 0 === strpos( (string) $klein, $anderer . ': ' ) ) {
					$fehler[ $nr ] = 'angebote_anfang';
					unset( $gut[ $nr ] );
					break;
				}
			}
		}
		// Fehlende Kennungen erst jetzt bilden, damit sie keiner selbst eingetragenen in die Quere kommen.
		foreach ( $gut as $nr => $x ) {
			if ( '' === $x['kennung'] ) {
				$gut[ $nr ]['kennung']              = self::kennung_bilden( $x['name'], $kennungen );
				$kennungen[ $gut[ $nr ]['kennung'] ] = 1;
			}
		}
		ksort( $fehler );
		$codes = array();
		foreach ( $fehler as $nr => $grund ) {
			$codes[] = $grund . '|' . $nr;
		}
		return array(
			'liste'   => array_values( $gut ),
			'fehler'  => implode( ',', $codes ),
			'zeichen' => $zeichen,
		);
	}

	/**
	 * Eingetragene Kennung in eine gültige umwandeln: „frühling“ wird fruehling, „mit leer“ wird mit-leer.
	 *
	 * @param string $k Eingabe.
	 * @return string Kennung oder leer, wenn nichts übrig bleibt.
	 */
	protected static function kennung_sauber( $k ) {
		$k = remove_accents( wp_check_invalid_utf8( $k, true ), 'de_DE' );
		$k = trim( (string) preg_replace( '/[^A-Za-z0-9_-]+/', '-', $k ), '-_' );
		return rtrim( substr( $k, 0, 60 ), '-_' );
	}

	/**
	 * Kennung aus einem Namen bilden. Bleibt vom Namen nichts übrig (nur Emojis), heißt sie angebot-1,
	 * angebot-2 und so weiter. Gibt es sie schon, zählt das Plugin hoch.
	 *
	 * @param string $name     Name.
	 * @param array  $vergeben Vergebene Kennungen, kleingeschrieben, als Schlüssel.
	 * @return string
	 */
	protected static function kennung_bilden( $name, $vergeben ) {
		$basis = strtolower( str_replace( '_', '-', self::kennung_sauber( $name ) ) );
		$nr    = 2;
		$k     = $basis;
		if ( '' === $basis ) {
			$basis = 'angebot';
			$nr    = 1;
			$k     = 'angebot-' . $nr++;
		}
		while ( isset( $vergeben[ $k ] ) ) {
			$k = rtrim( substr( $basis, 0, 55 ), '-' ) . '-' . $nr++;
		}
		return $k;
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
		if ( $neu !== $roh ) {
			$erg = self::form_ok( $neu ) ? self::einlesen( $neu ) : null;
			if ( null === $erg || ( $neu && ! $erg['liste'] ) ) {
				// Falsche Form oder kein einziges brauchbares Angebot: Es bleibt bei deiner Liste.
				FFWB_Hooks::falsche_form( 'ffwb_angebote' );
			} else {
				$roh = $erg['liste'];
			}
		}
		$out = array();
		foreach ( $roh as $x ) {
			$out[ $x['kennung'] ] = $x['name'];
		}
		return $out;
	}

	/**
	 * Hat das Ergebnis des Filters die richtige Form: eine Liste, jeder Eintrag mit kennung und name?
	 * Eine leere Liste ist erlaubt, dann gilt das Freitextfeld.
	 *
	 * @param mixed $v Ergebnis des Filters.
	 * @return bool
	 */
	protected static function form_ok( $v ) {
		if ( ! is_array( $v ) ) {
			return false;
		}
		foreach ( $v as $x ) {
			if ( ! is_array( $x ) || ! isset( $x['kennung'], $x['name'] ) || ! is_scalar( $x['kennung'] ) || ! is_scalar( $x['name'] ) ) {
				return false;
			}
		}
		return true;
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
	 * Nur wenn die Angabe genau der Name ist. Hat die Person etwas dazugeschrieben, zum Beispiel
	 * „nur Modul 2“, geht es nicht um das ganze Angebot. Dafür gibt es teil().
	 *
	 * @param mixed $vertrag Angabe aus einem Eintrag.
	 * @return string Kennung oder leer.
	 */
	public static function kennung( $vertrag ) {
		$v       = is_scalar( $vertrag ) ? trim( (string) $vertrag ) : '';
		$treffer = self::treffer( $v );
		return $treffer && $treffer[1] === $v ? $treffer[0] : '';
	}

	/**
	 * Kennung des Angebots, wenn die Person es gewählt und etwas dazugeschrieben hat („Coaching: nur Modul 2“).
	 *
	 * @param mixed $vertrag Angabe aus einem Eintrag.
	 * @return string Kennung oder leer.
	 */
	public static function teil( $vertrag ) {
		$v       = is_scalar( $vertrag ) ? trim( (string) $vertrag ) : '';
		$treffer = self::treffer( $v );
		return $treffer && $treffer[1] !== $v ? $treffer[0] : '';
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
