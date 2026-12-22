<?php
/**
 * Einstellungen: Standardwerte, Lesen, Prüfen.
 *
 * Alle Werte stehen in einer Option ffwb_settings. Gelesen wird immer geprüft und mit sicheren
 * Ersatzwerten (wie ffw_c() im Snippet). Beim Speichern prüft dieselbe Funktion streng und meldet
 * Fehler je Feld.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Zugriff auf die Einstellungen.
 */
class FFWB_Settings {

	const OPTION = 'ffwb_settings';

	/**
	 * Zwischenspeicher der geprüften Werte in diesem Aufruf.
	 *
	 * @var array|null
	 */
	protected static $cache = null;

	/**
	 * Standardwerte. Die Beispielwerte gelten als nicht eingerichtet.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'formular'           => 'eigen',
			'formular_id'        => 0,
			'seite_slug'         => 'vertrag-widerrufen',
			'postfach'           => 'info@beispiel.de',
			'absender_name'      => 'Vorname Nachname, Firma',
			'firma'              => 'Firma',
			'vertragspartnerin'  => 'Vorname Nachname, Firma',
			'gruss_name'         => 'Vorname',
			'anschrift'          => 'Vorname Nachname · Firma · Straße 1 · 12345 Ort',
			'brief_anschrift'    => '',
			'impressum'          => '/impressum/',
			'datenschutz'        => '/datenschutzerklaerung/',
			'belehrung'          => '/widerrufsbelehrung/',
			'ansprache'          => 'du',
			'absender'           => 'ich',
			'angebot'            => array( 'dienstleistung' ),
			'wort_vertrag'       => 'Buchung',
			'folge'              => 'einer Rückzahlung',
			'datum_label'        => 'Gebucht am',
			'vertrag_beispiel'   => '',
			'angebote'           => array(),
			'zu_tun'             => '',
			'farbe_haupt'        => '#103F46',
			'farbe_flaeche'      => '#F4EDE1',
			'farbe_akzent'       => '#B79A61',
			'farbe_text'         => '#1F2A2C',
			'schrift_titel'      => 'Georgia, serif',
			'gestaltung'         => 'voll',
			'css_klasse'         => '',
			'fuss_ziel'          => '',
			'fuss_stil'          => 'fett',
			'bremse'             => self::bremse_defaults(),
			'hinter_proxy'       => 0,
			'eintraege_loeschen' => 0,
		);
	}

	/**
	 * Grenzen der Bremse (wie im Snippet).
	 *
	 * @return array
	 */
	public static function bremse_defaults() {
		return array(
			'ip_stunde'        => 5,
			'ip_tag'           => 8,
			'adresse_tag'      => 3,
			'gesamt_stunde'    => 20,
			'gesamt_tag'       => 60,
			'warnungen_stunde' => 10,
		);
	}

	/**
	 * Höchstlängen der Textfelder.
	 *
	 * @return array
	 */
	public static function text_felder() {
		return array(
			'absender_name'     => 80,
			'firma'             => 80,
			'vertragspartnerin' => 120,
			'gruss_name'        => 80,
			'anschrift'         => 200,
			'brief_anschrift'   => 200,
			'wort_vertrag'      => 30,
			'folge'             => 60,
			'datum_label'       => 30,
			'vertrag_beispiel'  => 60,
			'zu_tun'            => 300,
		);
	}

	/**
	 * Arten des Angebots.
	 *
	 * @return string[]
	 */
	public static function angebot_arten() {
		return array( 'dienstleistung', 'waren', 'digital', 'kurs' );
	}

	/**
	 * Alle geprüften Werte.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$roh = get_option( self::OPTION, array() );
			$erg = self::pruefen( is_array( $roh ) ? $roh : array() );

			self::$cache            = $erg['werte'];
			self::$cache['_fehler'] = array_keys( $erg['fehler'] );
		}
		return self::$cache;
	}

	/**
	 * Ein Wert.
	 *
	 * @param string $k Schlüssel.
	 * @return mixed
	 */
	public static function get( $k ) {
		$all = self::all();
		return isset( $all[ $k ] ) ? $all[ $k ] : null;
	}

	/**
	 * Zwischenspeicher leeren (nach dem Speichern, in Tests).
	 */
	public static function reset() {
		self::$cache = null;
	}

	/**
	 * Werte speichern. Die Werte müssen vorher durch pruefen() gelaufen sein.
	 *
	 * @param array $werte Geprüfte Werte.
	 */
	public static function speichern( $werte ) {
		unset( $werte['_fehler'] );
		update_option( self::OPTION, $werte, false );
		self::reset();
	}

	/**
	 * Text wie im Snippet: Zeilenumbrüche, spitze Klammern, Anführungszeichen und Steuerzeichen raus, gekürzt.
	 *
	 * @param mixed $v   Wert.
	 * @param int   $max Höchstlänge.
	 * @return string
	 */
	public static function text( $v, $max ) {
		$v = is_scalar( $v ) ? (string) $v : '';
		$v = (string) preg_replace( '/[\r\n<>"\x00-\x1F\x7F]+/u', ' ', wp_check_invalid_utf8( $v, true ) );
		return mb_substr( trim( $v ), 0, $max );
	}

	/**
	 * Pfad oder Adresse: leer, Pfad ab / (nicht //) oder http(s)://. Alles andere ist ungültig.
	 *
	 * @param string $v Wert.
	 * @return bool
	 */
	public static function link_ok( $v ) {
		if ( '' === $v ) {
			return true;
		}
		if ( 0 === strpos( $v, '/' ) && 0 !== strpos( $v, '//' ) ) {
			return (bool) preg_match( '~^/[^\s\\\\]*$~D', $v );
		}
		if ( preg_match( '~^https?://[^\s/\\\\]+(/[^\s\\\\]*)?$~iD', $v ) ) {
			return '' !== esc_url_raw( $v, array( 'http', 'https' ) );
		}
		return false;
	}

	/**
	 * Prüft Rohwerte. Ungültiges bekommt den Standardwert und landet in fehler (Feld => Code).
	 * Warnungen (Feld => Code) verhindern das Speichern nicht.
	 *
	 * @param array $roh Rohwerte (Option oder Formular).
	 * @return array werte, fehler, warnungen.
	 */
	public static function pruefen( $roh ) {
		$std    = self::defaults();
		$w      = array();
		$fehler = array();
		$warn   = array();

		foreach ( self::text_felder() as $k => $max ) {
			$w[ $k ] = array_key_exists( $k, $roh ) ? self::text( $roh[ $k ], $max ) : $std[ $k ];
		}

		$formular        = isset( $roh['formular'] ) ? (string) $roh['formular'] : $std['formular'];
		$w['formular']   = in_array( $formular, array( 'eigen', 'fluent' ), true ) ? $formular : 'eigen';
		$w['formular_id'] = isset( $roh['formular_id'] ) && is_scalar( $roh['formular_id'] ) ? absint( $roh['formular_id'] ) : 0;

		$slug = isset( $roh['seite_slug'] ) && is_scalar( $roh['seite_slug'] ) ? sanitize_title( (string) $roh['seite_slug'] ) : $std['seite_slug'];
		if ( '' === $slug || ! preg_match( '/^[a-z0-9-]{1,190}$/D', $slug ) ) {
			$fehler['seite_slug'] = 'slug';
			$slug                 = $std['seite_slug'];
		}
		$w['seite_slug'] = $slug;

		$pf = isset( $roh['postfach'] ) && is_string( $roh['postfach'] ) ? trim( $roh['postfach'] ) : $std['postfach'];
		if ( '' === $pf || ! is_email( $pf ) || sanitize_email( $pf ) !== $pf ) {
			$fehler['postfach'] = 'email';
			$pf                 = '';
		} else {
			$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$host = preg_replace( '/^www\./', '', $host );
			$dom  = strtolower( substr( $pf, strrpos( $pf, '@' ) + 1 ) );
			if ( $host && $dom !== $host && ! preg_match( '/\.' . preg_quote( $dom, '/' ) . '$/D', $host ) ) {
				$warn['postfach'] = 'domain';
			}
		}
		$w['postfach'] = $pf;

		foreach ( array( 'impressum', 'datenschutz', 'belehrung' ) as $k ) {
			$v = array_key_exists( $k, $roh ) ? self::text( $roh[ $k ], 200 ) : $std[ $k ];
			if ( ! self::link_ok( $v ) ) {
				$fehler[ $k ] = 'link';
				$v            = $std[ $k ];
			}
			$w[ $k ] = $v;
		}

		foreach ( array(
			'ansprache'  => array( 'du', 'sie' ),
			'absender'   => array( 'ich', 'wir' ),
			'fuss_stil'  => array( 'fett', 'wie_nachbarn' ),
			'gestaltung' => array( 'voll', 'layout', 'keine' ),
		) as $k => $erlaubt ) {
			$v = isset( $roh[ $k ] ) && is_scalar( $roh[ $k ] ) ? strtolower( trim( (string) $roh[ $k ] ) ) : $std[ $k ];
			if ( ! in_array( $v, $erlaubt, true ) ) {
				$fehler[ $k ] = 'wahl';
				$v            = $std[ $k ];
			}
			$w[ $k ] = $v;
		}

		foreach ( array( 'farbe_haupt', 'farbe_flaeche', 'farbe_akzent', 'farbe_text' ) as $k ) {
			$v = isset( $roh[ $k ] ) && is_string( $roh[ $k ] ) ? trim( $roh[ $k ] ) : $std[ $k ];
			if ( ! preg_match( '/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/D', $v ) ) {
				$fehler[ $k ] = 'farbe';
				$v            = $std[ $k ];
			}
			$w[ $k ] = $v;
		}

		$v = isset( $roh['schrift_titel'] ) && is_string( $roh['schrift_titel'] ) ? trim( $roh['schrift_titel'] ) : $std['schrift_titel'];
		if ( ! preg_match( '/^[A-Za-z0-9 ,\-]{1,80}$/D', $v ) ) {
			$fehler['schrift_titel'] = 'schrift';
			$v                       = $std['schrift_titel'];
		}
		$w['schrift_titel'] = $v;

		$v = isset( $roh['fuss_ziel'] ) && is_string( $roh['fuss_ziel'] ) ? trim( $roh['fuss_ziel'] ) : '';
		if ( ! preg_match( '/^[A-Za-z0-9 #.\-_>\[\]="\':*()]{0,120}$/D', $v ) ) {
			$fehler['fuss_ziel'] = 'selektor';
			$v                   = '';
		}
		$w['fuss_ziel'] = $v;

		$v = isset( $roh['css_klasse'] ) && is_string( $roh['css_klasse'] ) ? trim( $roh['css_klasse'] ) : '';
		if ( ! preg_match( '/^[A-Za-z0-9 _\-]{0,100}$/D', $v ) ) {
			$fehler['css_klasse'] = 'klasse';
			$v                    = '';
		}
		$w['css_klasse'] = $v;

		$angebot = array();
		if ( isset( $roh['angebot'] ) && is_array( $roh['angebot'] ) ) {
			foreach ( $roh['angebot'] as $a ) {
				if ( is_string( $a ) && in_array( $a, self::angebot_arten(), true ) ) {
					$angebot[] = $a;
				}
			}
		} elseif ( ! array_key_exists( 'angebot', $roh ) ) {
			$angebot = $std['angebot'];
		}
		$w['angebot'] = array_values( array_unique( $angebot ) );

		// Liste für die Auswahl im Formular: Text aus dem Formularfeld oder gespeicherte Liste.
		$ang           = FFWB_Angebote::einlesen( isset( $roh['angebote'] ) ? $roh['angebote'] : array() );
		$w['angebote'] = $ang['liste'];
		if ( '' !== $ang['fehler'] ) {
			$fehler['angebote'] = $ang['fehler'];
		} elseif ( $ang['zeichen'] ) {
			$warn['angebote_zeichen'] = $ang['zeichen'];
		}

		$b    = isset( $roh['bremse'] ) && is_array( $roh['bremse'] ) ? $roh['bremse'] : array();
		$bstd = self::bremse_defaults();
		foreach ( $bstd as $k => $d ) {
			if ( ! array_key_exists( $k, $b ) ) {
				$w['bremse'][ $k ] = $d;
				continue;
			}
			$zahl = is_scalar( $b[ $k ] ) && preg_match( '/^\s*\d{1,5}\s*$/D', (string) $b[ $k ] ) ? (int) $b[ $k ] : 0;
			if ( $zahl < 1 ) {
				$fehler[ 'bremse_' . $k ] = 'zahl';
				$zahl                     = $d;
			}
			$w['bremse'][ $k ] = $zahl;
		}

		$w['hinter_proxy']       = ! empty( $roh['hinter_proxy'] ) ? 1 : 0;
		$w['eintraege_loeschen'] = ! empty( $roh['eintraege_loeschen'] ) ? 1 : 0;

		if ( '' === $w['absender_name'] ) {
			$w['absender_name'] = $w['firma'];
		}
		if ( '' === $w['folge'] ) {
			$w['folge'] = $std['folge'];
		}
		if ( '' === $w['wort_vertrag'] ) {
			$w['wort_vertrag'] = $std['wort_vertrag'];
		}
		if ( '' === $w['datum_label'] ) {
			$w['datum_label'] = $std['datum_label'];
		}
		if ( '' === $w['vertragspartnerin'] ) {
			$w['vertragspartnerin'] = $w['absender_name'];
		}

		// Kontrast (WCAG AA, 4,5 zu 1): nur warnen, nicht sperren.
		if ( self::kontrast( '#FFFFFF', $w['farbe_haupt'] ) < 4.5 ) {
			$warn['kontrast_haupt'] = round( self::kontrast( '#FFFFFF', $w['farbe_haupt'] ), 1 );
		}
		if ( self::kontrast( $w['farbe_text'], $w['farbe_flaeche'] ) < 4.5 ) {
			$warn['kontrast_text'] = round( self::kontrast( $w['farbe_text'], $w['farbe_flaeche'] ), 1 );
		}

		return array(
			'werte'     => $w,
			'fehler'    => $fehler,
			'warnungen' => $warn,
		);
	}

	/**
	 * Kontrastverhältnis zweier Hex-Farben nach WCAG (1 bis 21).
	 *
	 * @param string $a Farbe.
	 * @param string $b Farbe.
	 * @return float
	 */
	public static function kontrast( $a, $b ) {
		$hell = function ( $hex ) {
			$hex = ltrim( (string) $hex, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			if ( ! preg_match( '/^[0-9a-fA-F]{6}$/D', $hex ) ) {
				return 0.0;
			}
			$l = array();
			foreach ( array( 0, 2, 4 ) as $i ) {
				$c   = hexdec( substr( $hex, $i, 2 ) ) / 255;
				$l[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			}
			return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
		};
		$x = $hell( $a );
		$y = $hell( $b );
		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	/**
	 * Was fehlt noch? Leere Liste = alles da. Beispielwerte zählen als fehlend.
	 * Rohe Codes, die Oberfläche übersetzt sie (FFWB_Admin::fehlt_text()).
	 *
	 * @return string[]
	 */
	public static function fehlt() {
		$c     = self::all();
		$fehlt = array();
		if ( 'fluent' === $c['formular'] && $c['formular_id'] < 1 ) {
			$fehlt[] = 'formular_id';
		}
		$pf = (string) $c['postfach'];
		if ( '' === $pf || preg_match( '/@beispiel\.de$/iD', $pf ) ) {
			$fehlt[] = 'postfach';
		}
		if ( in_array( $c['absender_name'], array( '', 'Vorname Nachname, Firma' ), true ) || in_array( $c['firma'], array( '', 'Firma' ), true ) || in_array( $c['gruss_name'], array( '', 'Vorname' ), true ) ) {
			$fehlt[] = 'absender';
		}
		if ( in_array( $c['vertragspartnerin'], array( '', 'Vorname Nachname, Firma' ), true ) ) {
			$fehlt[] = 'vertragspartnerin';
		}
		if ( '' === $c['anschrift'] || false !== strpos( (string) $c['anschrift'], 'Straße 1 · 12345' ) ) {
			$fehlt[] = 'anschrift';
		}
		return $fehlt;
	}

	/**
	 * Alles eingerichtet?
	 *
	 * @return bool
	 */
	public static function eingerichtet() {
		return array() === self::fehlt();
	}

	/**
	 * Anschrift für den Brief: eigene Angabe oder aus der Anschrift-Zeile.
	 *
	 * @return string
	 */
	public static function brief_anschrift() {
		$b = (string) self::get( 'brief_anschrift' );
		return '' !== $b ? $b : str_replace( ' · ', ', ', (string) self::get( 'anschrift' ) );
	}

	/**
	 * Pfad oder Adresse zu voller Adresse dieser Website (wie ffw_url()).
	 *
	 * @param string $v Wert.
	 * @return string
	 */
	public static function url( $v ) {
		$v = (string) $v;
		if ( '' === $v ) {
			return '';
		}
		if ( 0 === strpos( $v, '/' ) && 0 !== strpos( $v, '//' ) ) {
			return home_url( $v );
		}
		return ( 0 === strpos( $v, 'https://' ) || 0 === strpos( $v, 'http://' ) ) ? $v : '';
	}
}
