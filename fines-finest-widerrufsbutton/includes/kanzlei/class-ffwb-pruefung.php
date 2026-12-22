<?php
/**
 * Prüfung der Rechtstexte: Fassungen, Prüfsummen, Status, Prüfpaket, Prüfstellen, Zustimmung, Prüfvermerk.
 *
 * Grundsatz: Der Widerrufsbutton läuft immer, egal wie der Prüfstand ist. Nichts hier sperrt das
 * Formular, die Mail oder den Fußzeilen-Link. Der öffentliche Prüfvermerk ist ein Zusatz, der bei
 * jedem Fehler einfach wegfällt.
 *
 * Fassungen: Jeder Baustein aus FFWB_Texte::bausteine() wird normalisiert (Zeilenenden, Leerraum)
 * und mit SHA-256 gehasht. Weicht der Hash von der letzten Fassung ab, entsteht eine neue Fassung mit
 * fortlaufender Nummer. Das passiert beim Aufruf des Reiters und nach dem Speichern der Einstellungen.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prüfung der Rechtstexte.
 */
class FFWB_Pruefung {

	const OPTION            = 'ffwb_bausteine';
	const OPTION_ZUSTIMMUNG = 'ffwb_pruefung_zustimmung';
	const OPTION_STELLE     = 'ffwb_pruefung_stelle';
	const OPTION_ZUGANG     = 'ffwb_pruefung_zugang';
	const OPTION_VERMERK    = 'ffwb_pruefung_vermerk';

	/**
	 * Version des Prüfpakets und des Ergebnisformats.
	 */
	const SCHEMA = 1;

	/**
	 * Höchstzahl gespeicherter Fassungen je Baustein (die geprüfte und die übergebene bleiben immer).
	 */
	const MAX_FASSUNGEN = 20;

	/**
	 * Status, die eine Prüfstelle melden darf.
	 */
	const VORGANG_STATUS = array( 'eingegangen', 'in_pruefung', 'fertig', 'abgelehnt' );

	/**
	 * Bausteine, die Besucher*innen auf der Seite sehen. Nur wenn alle geprüft sind, gibt es den Prüfvermerk.
	 */
	const ANGEZEIGT = array( 'seite', 'formular', 'zusammenfassung', 'danke' );

	/**
	 * Prüfvermerk in diesem Aufruf schon ausgegeben.
	 *
	 * @var bool
	 */
	protected static $vermerk_da = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		// Nach Priorität 10: dort leert FFWB_Plugin den Zwischenspeicher der Einstellungen.
		add_action( 'update_option_' . FFWB_Settings::OPTION, array( __CLASS__, 'nach_speichern' ), 20 );
		add_action( 'add_option_' . FFWB_Settings::OPTION, array( __CLASS__, 'nach_speichern' ), 20 );
		add_filter( 'do_shortcode_tag', array( __CLASS__, 'vermerk_shortcode' ), 10, 3 );
		add_filter( 'render_block', array( __CLASS__, 'vermerk_block' ), 10, 2 );
		add_action( 'ffwb_status_extra', array( __CLASS__, 'status_zeile' ) );
	}

	/* ------------------------------------------------------------------ Fassungen */

	/**
	 * Text normalisieren: Zeilenenden auf \n, Leerraum innerhalb der Zeile zu einem Leerzeichen,
	 * Leerzeichen am Zeilenrand weg, höchstens eine Leerzeile, vorn und hinten nichts.
	 *
	 * @param string $t Text.
	 * @return string
	 */
	public static function normalisieren( $t ) {
		$t = str_replace( array( "\r\n", "\r" ), "\n", (string) $t );
		$t = (string) preg_replace( '/[ \t\f\v\x{00A0}\x{2007}\x{202F}]+/u', ' ', $t );
		$t = (string) preg_replace( '/ *\n */', "\n", $t );
		$t = (string) preg_replace( '/\n{3,}/', "\n\n", $t );
		return trim( $t );
	}

	/**
	 * Prüfsumme (SHA-256 über den normalisierten Text, UTF-8).
	 *
	 * @param string $t Text.
	 * @return string 64 Zeichen hex.
	 */
	public static function pruefsumme( $t ) {
		return hash( 'sha256', self::normalisieren( $t ) );
	}

	/**
	 * Aktuelle Texte aller Bausteine für die aktuellen Einstellungen.
	 *
	 * @return array id => titel, text (normalisiert), hash.
	 */
	public static function aktuell() {
		$out = array();
		foreach ( FFWB_Texte::bausteine() as $id => $b ) {
			$text       = self::normalisieren( FFWB_Texte::text( $id ) );
			$out[ $id ] = array(
				'titel' => $b['titel'],
				'text'  => $text,
				'hash'  => hash( 'sha256', $text ),
			);
		}
		return $out;
	}

	/**
	 * Leerer Eintrag eines Bausteins.
	 *
	 * @return array
	 */
	protected static function leer() {
		return array(
			'fassungen'  => array(),
			'naechste'   => 1,
			'status'     => 'entwurf',
			'uebergeben' => null,
			'geprueft'   => null,
		);
	}

	/**
	 * Gespeicherte Daten, in sicherer Form.
	 *
	 * @return array schema, bausteine (id => …), vorgang (array|null).
	 */
	public static function daten() {
		$d   = get_option( self::OPTION, array() );
		$d   = is_array( $d ) ? $d : array();
		$out = array(
			'schema'    => self::SCHEMA,
			'bausteine' => array(),
			'vorgang'   => isset( $d['vorgang'] ) && is_array( $d['vorgang'] ) ? $d['vorgang'] : null,
		);
		if ( isset( $d['bausteine'] ) && is_array( $d['bausteine'] ) ) {
			foreach ( $d['bausteine'] as $id => $b ) {
				if ( ! is_array( $b ) ) {
					continue;
				}
				$out['bausteine'][ $id ] = array_merge( self::leer(), $b );
				if ( ! is_array( $out['bausteine'][ $id ]['fassungen'] ) ) {
					$out['bausteine'][ $id ]['fassungen'] = array();
				}
			}
		}
		return $out;
	}

	/**
	 * Daten speichern (autoload aus).
	 *
	 * @param array $d Daten.
	 */
	protected static function speichern( $d ) {
		update_option( self::OPTION, $d, false );
	}

	/**
	 * Neue Fassungen anlegen, wo sich ein Text geändert hat.
	 *
	 * @return array Daten nach dem Abgleich.
	 */
	public static function abgleichen() {
		$d   = self::daten();
		$neu = false;
		foreach ( self::aktuell() as $id => $a ) {
			$b      = isset( $d['bausteine'][ $id ] ) ? $d['bausteine'][ $id ] : self::leer();
			$letzte = $b['fassungen'] ? end( $b['fassungen'] ) : null;
			if ( ! $letzte || ! isset( $letzte['hash'] ) || $letzte['hash'] !== $a['hash'] ) {
				$b['fassungen'][] = array(
					'nr'      => (int) $b['naechste'],
					'hash'    => $a['hash'],
					'zeit'    => time(),
					'text'    => $a['text'],
					'version' => FFWB_VERSION,
				);
				$b['naechste']    = (int) $b['naechste'] + 1;
				$b['fassungen']   = self::kuerzen( $b );
				$neu              = true;
			}
			$d['bausteine'][ $id ] = $b;
		}
		if ( $neu ) {
			self::speichern( $d );
		}
		return $d;
	}

	/**
	 * Verlauf kürzen: höchstens MAX_FASSUNGEN, die geprüfte und die übergebene Fassung bleiben immer.
	 *
	 * @param array $b Baustein.
	 * @return array Fassungen.
	 */
	protected static function kuerzen( $b ) {
		$f      = array_values( $b['fassungen'] );
		$halten = array();
		foreach ( array( 'geprueft', 'uebergeben' ) as $k ) {
			if ( is_array( $b[ $k ] ) && isset( $b[ $k ]['fassung'] ) ) {
				$halten[] = (int) $b[ $k ]['fassung'];
			}
		}
		$i = 0;
		while ( count( $f ) > self::MAX_FASSUNGEN && $i < count( $f ) - 1 ) {
			if ( in_array( (int) $f[ $i ]['nr'], $halten, true ) ) {
				++$i;
				continue;
			}
			array_splice( $f, $i, 1 );
		}
		return $f;
	}

	/**
	 * Eine Fassung eines Bausteins.
	 *
	 * @param array  $d  Daten.
	 * @param string $id Baustein.
	 * @param int    $nr Nummer.
	 * @return array|null
	 */
	public static function fassung( $d, $id, $nr ) {
		if ( empty( $d['bausteine'][ $id ]['fassungen'] ) ) {
			return null;
		}
		foreach ( $d['bausteine'][ $id ]['fassungen'] as $f ) {
			if ( (int) $f['nr'] === (int) $nr ) {
				return $f;
			}
		}
		return null;
	}

	/**
	 * Letzte Fassung eines Bausteins.
	 *
	 * @param array  $d  Daten.
	 * @param string $id Baustein.
	 * @return array|null
	 */
	public static function letzte( $d, $id ) {
		if ( empty( $d['bausteine'][ $id ]['fassungen'] ) ) {
			return null;
		}
		$f = $d['bausteine'][ $id ]['fassungen'];
		return end( $f );
	}

	/**
	 * Wirksamer Status eines Bausteins. Vergleicht die Prüfsumme des aktuellen Textes mit der geprüften.
	 * Schreibt nichts.
	 *
	 * @param string     $id    Baustein.
	 * @param array|null $d     Daten (sonst gelesen).
	 * @param array|null $akt   Ergebnis von aktuell() (sonst berechnet).
	 * @return array code (entwurf|uebergeben|geprueft|geaendert), hash, veraltet (bool, nur bei uebergeben).
	 */
	public static function status( $id, $d = null, $akt = null ) {
		$d    = is_array( $d ) ? $d : self::daten();
		$akt  = is_array( $akt ) ? $akt : self::aktuell();
		$hash = isset( $akt[ $id ] ) ? $akt[ $id ]['hash'] : '';
		$b    = isset( $d['bausteine'][ $id ] ) ? $d['bausteine'][ $id ] : self::leer();
		$out  = array(
			'code'     => 'entwurf',
			'hash'     => $hash,
			'veraltet' => false,
		);
		if ( 'uebergeben' === $b['status'] && is_array( $b['uebergeben'] ) ) {
			$out['code']     = 'uebergeben';
			$out['veraltet'] = ! isset( $b['uebergeben']['hash'] ) || $b['uebergeben']['hash'] !== $hash;
		} elseif ( 'geprueft' === $b['status'] && is_array( $b['geprueft'] ) ) {
			$out['code'] = isset( $b['geprueft']['hash'] ) && hash_equals( (string) $b['geprueft']['hash'], $hash ) ? 'geprueft' : 'geaendert';
		}
		return $out;
	}

	/**
	 * Status aller Bausteine.
	 *
	 * @return array id => status().
	 */
	public static function status_alle() {
		$d   = self::daten();
		$akt = self::aktuell();
		$out = array();
		foreach ( array_keys( $akt ) as $id ) {
			$out[ $id ] = self::status( $id, $d, $akt );
		}
		return $out;
	}

	/**
	 * Zählt Status.
	 *
	 * @return array code => Anzahl.
	 */
	public static function zaehlen() {
		$n = array(
			'entwurf'    => 0,
			'uebergeben' => 0,
			'geprueft'   => 0,
			'geaendert'  => 0,
		);
		foreach ( self::status_alle() as $s ) {
			++$n[ $s['code'] ];
		}
		return $n;
	}

	/**
	 * Nach dem Speichern der Einstellungen: Fassungen nachziehen.
	 */
	public static function nach_speichern() {
		FFWB_Settings::reset();
		self::abgleichen();
	}

	/* ------------------------------------------------------------------ Prüfpaket */

	/**
	 * Namen der Angebotsarten.
	 *
	 * @return array
	 */
	public static function angebot_namen() {
		return array(
			'dienstleistung' => 'Dienstleistung',
			'waren'          => 'Waren',
			'digital'        => 'Digitale Inhalte',
			'kurs'           => 'Kurs',
		);
	}

	/**
	 * Prüfpaket. Nur Rechtstexte und Einstellungen, die rechtlich zählen. Keine Einträge, keine Daten
	 * von Personen, die widerrufen haben, keine Zugangsdaten, keine Testadresse. Feste Liste, nichts
	 * wird aus Optionen durchgereicht.
	 *
	 * @return array
	 */
	public static function paket() {
		$d     = self::abgleichen();
		$akt   = self::aktuell();
		$c     = FFWB_Settings::all();
		$namen = self::angebot_namen();
		$fuss  = FFWB_Fuss::zustand();

		$angebot = array();
		foreach ( (array) $c['angebot'] as $a ) {
			$angebot[] = array(
				'id'   => (string) $a,
				'name' => isset( $namen[ $a ] ) ? $namen[ $a ] : (string) $a,
			);
		}

		$bausteine = array();
		foreach ( $akt as $id => $a ) {
			$l           = self::letzte( $d, $id );
			$s           = self::status( $id, $d, $akt );
			$bausteine[] = array(
				'id'         => $id,
				'titel'      => $a['titel'],
				'fassung'    => $l ? (int) $l['nr'] : 0,
				'pruefsumme' => $a['hash'],
				'status'     => $s['code'],
				'text'       => $a['text'],
			);
		}

		return array(
			'schema'        => self::SCHEMA,
			'format'        => 'ffwb-pruefpaket',
			'erstellt'      => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'plugin'        => array(
				'name'    => 'Fines Finest Widerrufsbutton',
				'version' => FFWB_VERSION,
			),
			'website'       => array(
				'name' => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'url'  => home_url( '/' ),
			),
			'angebot'       => $angebot,
			'ansprache'     => $c['ansprache'],
			'absender'      => $c['absender'],
			'einstellungen' => array(
				'seite_adresse'          => FFWB_Texte::seiten_adresse(),
				'seite_veroeffentlicht'  => $fuss && 'publish' === $fuss['seite']->post_status,
				'formular'               => $c['formular'],
				'pflichtfelder'          => array( 'vorname', 'nachname', 'email', 'vertrag' ),
				'freiwillige_felder'     => array( 'datum' ),
				'datum_bezeichnung'      => $c['datum_label'],
				'wort_vertrag'           => $c['wort_vertrag'],
				'folge'                  => $c['folge'],
				'belehrung_adresse'      => FFWB_Settings::url( $c['belehrung'] ),
				'datenschutz_adresse'    => FFWB_Settings::url( $c['datenschutz'] ),
				'impressum_adresse'      => FFWB_Settings::url( $c['impressum'] ),
				'empfaenger_erklaerung'  => $c['postfach'],
				'vertragspartnerin'      => $c['vertragspartnerin'],
				'anschrift'              => FFWB_Settings::brief_anschrift(),
				'fusszeilen_link_aktiv'  => $fuss ? (bool) $fuss['live'] : false,
				'bremse'                 => array_map( 'intval', (array) $c['bremse'] ),
				'aufbewahrung_jahre'     => FFWB_Plugin::loeschfrist_jahre(),
				'eingangsbestaetigung'   => 'E-Mail an die angegebene Adresse, sofort nach dem Absenden, Kopie an das Postfach',
			),
			'normalisierung' => 'Zeilenenden als LF, Leerraum innerhalb einer Zeile als ein Leerzeichen, keine Leerzeichen am Zeilenrand, höchstens eine Leerzeile, vorn und hinten nichts. Prüfsumme: SHA-256 über den Text in UTF-8.',
			'bausteine'     => $bausteine,
		);
	}

	/**
	 * Prüfpaket als JSON.
	 *
	 * @param array $paket  Paket.
	 * @param bool  $im_html Für <script type="application/json">: spitze Klammern und & maskieren.
	 * @return string
	 */
	public static function paket_json( $paket, $im_html = false ) {
		$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
		if ( $im_html ) {
			$flags |= JSON_HEX_TAG | JSON_HEX_AMP;
		}
		return (string) wp_json_encode( $paket, $flags );
	}

	/**
	 * Text eines Bausteins als Lesefassung (ohne HTML).
	 *
	 * @param string $t Text.
	 * @return string
	 */
	protected static function lesefassung( $t ) {
		$t = (string) preg_replace( '~</p>\s*~i', "\n\n", $t );
		$t = wp_strip_all_tags( $t );
		return self::normalisieren( html_entity_decode( $t, ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Prüfpaket als eigenständige HTML-Datei zum Ausdrucken, mit eingebettetem JSON.
	 * Alles inline, keine externen Dateien.
	 *
	 * @param array $paket Paket.
	 * @return string
	 */
	public static function paket_html( $paket ) {
		$e   = function ( $s ) {
			return esc_html( (string) $s );
		};
		$ein = $paket['einstellungen'];
		$ja  = function ( $b ) {
			return $b ? 'ja' : 'nein';
		};
		$ang = array();
		foreach ( $paket['angebot'] as $a ) {
			$ang[] = $a['name'];
		}
		$bremse = array();
		foreach ( $ein['bremse'] as $k => $v ) {
			$bremse[] = $k . ' ' . (int) $v;
		}
		$zeilen = array(
			'Website'                         => $paket['website']['name'] . ', ' . $paket['website']['url'],
			'Art des Angebots'                => implode( ', ', $ang ),
			'Ansprache'                       => 'sie' === $paket['ansprache'] ? 'Sie' : 'du',
			'Absender'                        => $paket['absender'],
			'Seite „Vertrag widerrufen“'      => $ein['seite_adresse'] . ( $ein['seite_veroeffentlicht'] ? ' (veröffentlicht)' : ' (noch nicht veröffentlicht)' ),
			'Formular'                        => 'fluent' === $ein['formular'] ? 'Fluent Forms' : 'eigenes Formular des Plugins',
			'Pflichtfelder'                   => 'Vorname, Nachname, E-Mail-Adresse, Angabe zum Vertrag',
			'Freiwillig'                      => $ein['datum_bezeichnung'],
			'Widerrufsbelehrung'              => '' !== $ein['belehrung_adresse'] ? $ein['belehrung_adresse'] : 'nicht eingetragen',
			'Datenschutzerklärung'            => '' !== $ein['datenschutz_adresse'] ? $ein['datenschutz_adresse'] : 'nicht eingetragen',
			'Impressum'                       => '' !== $ein['impressum_adresse'] ? $ein['impressum_adresse'] : 'nicht eingetragen',
			'Empfänger der Erklärung'         => $ein['empfaenger_erklaerung'],
			'Vertragspartnerin'               => $ein['vertragspartnerin'],
			'Anschrift'                       => $ein['anschrift'],
			'Link „Vertrag widerrufen“ in der Fußzeile' => $ja( $ein['fusszeilen_link_aktiv'] ),
			'Eingangsbestätigung'             => $ein['eingangsbestaetigung'],
			'Missbrauchsbremse'               => implode( ', ', $bremse ),
			'Aufbewahrung der Einträge'       => (int) $ein['aufbewahrung_jahre'] . ' Jahre nach Ende des Eingangsjahres',
			'Plugin'                          => $paket['plugin']['name'] . ' ' . $paket['plugin']['version'],
			'Schema des Pakets'               => (string) $paket['schema'],
			'Erstellt'                        => $paket['erstellt'],
		);

		$h  = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
		$h .= '<title>' . $e( 'Prüfpaket Rechtstexte: ' . $paket['website']['name'] ) . '</title>';
		$h .= '<style>body{font:15px/1.55 Georgia,serif;color:#1f2a2c;max-width:820px;margin:24px auto;padding:0 16px}h1{font-size:24px}h2{font-size:19px;margin-top:32px;border-bottom:1px solid #999}h3{font-size:16px;margin:24px 0 4px}table{border-collapse:collapse;width:100%}th,td{text-align:left;vertical-align:top;padding:4px 8px;border-bottom:1px solid #ddd}th{width:34%}pre{white-space:pre-wrap;word-wrap:break-word;font:14px/1.5 Georgia,serif;margin:6px 0;padding:10px;border:1px solid #ccc;background:#fafafa}pre.quelle{font:12px/1.4 monospace;background:#fff}.meta{font:12px/1.4 monospace;color:#444;margin:0}.hinweis{border-left:4px solid #b79a61;padding:6px 12px;background:#f4ede1}article{page-break-inside:avoid}@media print{body{margin:0;max-width:none}a{color:inherit}}</style></head><body>';
		$h .= '<h1>Prüfpaket Rechtstexte zum Widerrufsbutton</h1>';
		$h .= '<p class="hinweis">Diese Texte sind eine Formulierungshilfe. Die Websitebetreiberin gibt sie frei. Das Plugin ersetzt keine Rechtsberatung. Das Paket enthält keine Daten von Personen, die widerrufen haben.</p>';
		$h .= '<h2>Angaben zur Website</h2><table><tbody>';
		foreach ( $zeilen as $k => $v ) {
			$h .= '<tr><th scope="row">' . $e( $k ) . '</th><td>' . $e( $v ) . '</td></tr>';
		}
		$h .= '</tbody></table>';
		$h .= '<h2>Bausteine</h2>';
		$h .= '<p>Je Baustein: Kennung, Fassung und Prüfsumme. Die Prüfsumme ist SHA-256 über den Wortlaut im JSON-Teil am Ende der Datei. Bei Bausteinen mit HTML steht unter der Lesefassung der genaue Wortlaut.</p>';
		$i  = 0;
		foreach ( $paket['bausteine'] as $b ) {
			++$i;
			$h .= '<article><h3>' . $e( $i . '. ' . $b['titel'] ) . '</h3>';
			$h .= '<p class="meta">' . $e( 'Kennung ' . $b['id'] . ' · Fassung ' . (int) $b['fassung'] . ' · Prüfsumme ' . $b['pruefsumme'] ) . '</p>';
			$h .= '<pre>' . $e( self::lesefassung( $b['text'] ) ) . '</pre>';
			if ( false !== strpos( $b['text'], '<' ) ) {
				$h .= '<pre class="quelle">' . $e( $b['text'] ) . '</pre>';
			}
			$h .= '</article>';
		}
		$h .= '<script type="application/json" id="ffwb-pruefpaket">' . self::paket_json( $paket, true ) . '</script>';
		$h .= '</body></html>';
		return $h;
	}

	/**
	 * Dateiname des Exports.
	 *
	 * @param string $endung html oder json.
	 * @return string
	 */
	public static function dateiname( $endung ) {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host = sanitize_file_name( '' !== $host ? $host : 'website' );
		return 'pruefpaket-' . $host . '-' . gmdate( 'Y-m-d' ) . '.' . ( 'json' === $endung ? 'json' : 'html' );
	}

	/* ------------------------------------------------------------------ Prüfstellen */

	/**
	 * Registrierte Prüfstellen. Filter ffwb_pruefstellen: id => Instanz von FFWB_Pruefstelle.
	 * „manuell“ ist immer da und lässt sich nicht ersetzen.
	 *
	 * @return FFWB_Pruefstelle[]
	 */
	public static function stellen() {
		$manuell = new FFWB_Pruefstelle_Manuell();
		$roh     = FFWB_Hooks::sicher( 'ffwb_pruefstellen', fn() => apply_filters( 'ffwb_pruefstellen', array( 'manuell' => $manuell ) ), array() );
		$out     = array( 'manuell' => $manuell );
		if ( ! is_array( $roh ) ) {
			return $out;
		}
		foreach ( $roh as $id => $s ) {
			if ( 'manuell' === $id || ! is_string( $id ) || ! ( $s instanceof FFWB_Pruefstelle ) ) {
				continue;
			}
			try {
				$sid = $s->id();
			} catch ( \Throwable $t ) {
				continue;
			}
			if ( $sid !== $id || ! preg_match( '/^[a-z0-9_-]{1,40}$/D', $id ) ) {
				continue;
			}
			$out[ $id ] = $s;
		}
		return $out;
	}

	/**
	 * Eine Prüfstelle.
	 *
	 * @param string $id Kennung.
	 * @return FFWB_Pruefstelle|null
	 */
	public static function stelle( $id ) {
		$s = self::stellen();
		return isset( $s[ $id ] ) ? $s[ $id ] : null;
	}

	/**
	 * Name einer Prüfstelle, abgesichert (ein fehlerhafter Adapter bricht die Seite nicht ab).
	 *
	 * @param FFWB_Pruefstelle|null $s Prüfstelle.
	 * @return string
	 */
	public static function stelle_name( $s ) {
		if ( ! $s instanceof FFWB_Pruefstelle ) {
			return '';
		}
		try {
			$n = $s->name();
		} catch ( \Throwable $t ) {
			return '';
		}
		return is_string( $n ) ? mb_substr( sanitize_text_field( $n ), 0, 120 ) : '';
	}

	/**
	 * Beschreibung einer Prüfstelle, abgesichert.
	 *
	 * @param FFWB_Pruefstelle|null $s Prüfstelle.
	 * @return string
	 */
	public static function stelle_beschreibung( $s ) {
		if ( ! $s instanceof FFWB_Pruefstelle ) {
			return '';
		}
		try {
			$b = $s->beschreibung();
		} catch ( \Throwable $t ) {
			return '';
		}
		return is_string( $b ) ? mb_substr( sanitize_text_field( $b ), 0, 500 ) : '';
	}

	/**
	 * Prüfwert der Adressfelder einer Prüfstelle. Ändert sich eine Adresse, gilt die Zustimmung nicht mehr.
	 *
	 * @param string $stelle Prüfstelle.
	 * @return string
	 */
	public static function adressen_hash( $stelle ) {
		$s = self::stelle( $stelle );
		$a = array();
		if ( $s ) {
			foreach ( self::felder( $s ) as $k => $f ) {
				if ( 'url' === $f['typ'] ) {
					$a[ $k ] = self::zugang( $stelle, $k );
				}
			}
		}
		ksort( $a );
		return hash( 'sha256', (string) wp_json_encode( $a ) );
	}

	/**
	 * Gewählte Prüfstelle (Kennung). Fehlt sie, gilt „manuell“.
	 *
	 * @return string
	 */
	public static function gewaehlt() {
		$id = (string) get_option( self::OPTION_STELLE, 'manuell' );
		return self::stelle( $id ) ? $id : 'manuell';
	}

	/**
	 * Felder für Zugangsdaten einer Prüfstelle, geprüft.
	 *
	 * @param FFWB_Pruefstelle $s Prüfstelle.
	 * @return array schluessel => label, typ, hilfe.
	 */
	public static function felder( $s ) {
		if ( ! method_exists( $s, 'einstellungen_felder' ) ) {
			return array();
		}
		try {
			$roh = $s->einstellungen_felder();
		} catch ( \Throwable $t ) {
			return array();
		}
		$out = array();
		foreach ( is_array( $roh ) ? $roh : array() as $k => $f ) {
			if ( ! is_string( $k ) || ! preg_match( '/^[a-z0-9_]{1,40}$/D', $k ) || ! is_array( $f ) ) {
				continue;
			}
			$out[ $k ] = array(
				'label' => isset( $f['label'] ) && is_string( $f['label'] ) ? mb_substr( sanitize_text_field( $f['label'] ), 0, 80 ) : $k,
				'typ'   => isset( $f['typ'] ) && in_array( $f['typ'], array( 'text', 'passwort', 'url' ), true ) ? $f['typ'] : 'text',
				'hilfe' => isset( $f['hilfe'] ) && is_string( $f['hilfe'] ) ? mb_substr( sanitize_text_field( $f['hilfe'] ), 0, 300 ) : '',
			);
		}
		return $out;
	}

	/**
	 * Zugangsdatum einer Prüfstelle. Nur für Adapter, nie für Ausgaben.
	 *
	 * @param string $stelle     Prüfstelle.
	 * @param string $schluessel Feld.
	 * @return string
	 */
	public static function zugang( $stelle, $schluessel ) {
		$z = get_option( self::OPTION_ZUGANG, array() );
		return isset( $z[ $stelle ][ $schluessel ] ) && is_string( $z[ $stelle ][ $schluessel ] ) ? $z[ $stelle ][ $schluessel ] : '';
	}

	/**
	 * Zugangsdaten speichern. Leere Passwörter behalten den alten Wert.
	 *
	 * @param string $stelle  Prüfstelle.
	 * @param array  $werte   Rohwerte (schon ohne Slashes).
	 * @param array  $loeschen Felder, die geleert werden.
	 */
	public static function zugang_speichern( $stelle, $werte, $loeschen = array() ) {
		$s = self::stelle( $stelle );
		if ( ! $s ) {
			return;
		}
		$z   = get_option( self::OPTION_ZUGANG, array() );
		$z   = is_array( $z ) ? $z : array();
		$alt = isset( $z[ $stelle ] ) && is_array( $z[ $stelle ] ) ? $z[ $stelle ] : array();
		$neu = array();
		foreach ( self::felder( $s ) as $k => $f ) {
			$v = isset( $werte[ $k ] ) && is_scalar( $werte[ $k ] ) ? trim( (string) $werte[ $k ] ) : '';
			if ( 'url' === $f['typ'] ) {
				$v = '' !== $v && 0 === strpos( $v, 'https://' ) ? esc_url_raw( $v, array( 'https' ) ) : '';
			} elseif ( 'passwort' === $f['typ'] ) {
				// Passwörter nicht umschreiben (sanitize_text_field nähme etwa „<“ oder „%20“ heraus), nur prüfen.
				$v = isset( $werte[ $k ] ) && is_scalar( $werte[ $k ] ) ? (string) $werte[ $k ] : '';
				if ( strlen( $v ) > 500 || preg_match( '/[\x00-\x1F\x7F]/', $v ) || ! wp_check_invalid_utf8( $v ) ) {
					$v = '';
				}
			} else {
				$v = mb_substr( sanitize_text_field( $v ), 0, 500 );
			}
			if ( '' === $v && 'passwort' === $f['typ'] && isset( $alt[ $k ] ) && ! in_array( $k, (array) $loeschen, true ) ) {
				$v = $alt[ $k ];
			}
			$neu[ $k ] = $v;
		}
		$z[ $stelle ] = $neu;
		update_option( self::OPTION_ZUGANG, $z, false );
	}

	/**
	 * Zugangsdaten aus einem Text entfernen (für Meldungen von Adaptern).
	 *
	 * @param string $t Text.
	 * @return string
	 */
	public static function schwaerzen( $t ) {
		$z = get_option( self::OPTION_ZUGANG, array() );
		foreach ( is_array( $z ) ? $z : array() as $werte ) {
			foreach ( is_array( $werte ) ? $werte : array() as $v ) {
				if ( is_string( $v ) && strlen( $v ) >= 4 ) {
					$t = str_replace( $v, '***', $t );
				}
			}
		}
		return $t;
	}

	/**
	 * Steht ein gespeicherter Zugangswert einer Prüfstelle im Text? Für den freigegebenen Text: Der
	 * wird nicht still geändert. Steckt ein Zugangswert darin, lehnt das Plugin das Ergebnis ab.
	 * Geprüft werden alle gespeicherten Werte aller Prüfstellen (auch von Adaptern, die nicht mehr
	 * aktiv sind). Felder vom Typ „passwort“ einer bekannten Prüfstelle ab 4 Zeichen, alle anderen
	 * Werte ab 8 Zeichen. Bei Adressen (https://…) zählen nicht die ganze Adresse, sondern einzeln
	 * Nutzer und Passwort (nutzer:passwort@) und die Werte der Abfrage (?schluessel=wert), ab 8 Zeichen.
	 * Text und Wert werden roh und bereinigt verglichen, damit auch eine Bereinigung den Wert nicht
	 * unkenntlich durchrutschen lässt.
	 *
	 * @param string $t Text.
	 * @return bool
	 */
	public static function enthaelt_passwort( $t ) {
		$t       = (string) $t;
		$texte   = array_unique( array( $t, self::normalisieren( wp_kses_post( wp_check_invalid_utf8( $t, true ) ) ), wp_strip_all_tags( $t ) ) );
		$z       = get_option( self::OPTION_ZUGANG, array() );
		$stellen = self::stellen();
		$pruefen = array();
		foreach ( is_array( $z ) ? $z : array() as $sid => $werte ) {
			$felder = isset( $stellen[ $sid ] ) ? self::felder( $stellen[ $sid ] ) : array();
			foreach ( is_array( $werte ) ? $werte : array() as $k => $v ) {
				if ( ! is_string( $v ) ) {
					continue;
				}
				if ( preg_match( '#^https?://#i', trim( $v ) ) ) {
					foreach ( self::url_teile( trim( $v ) ) as $teil ) {
						$pruefen[] = array( $teil, 8 );
					}
					continue;
				}
				$pw        = isset( $felder[ $k ]['typ'] ) && 'passwort' === $felder[ $k ]['typ'];
				$pruefen[] = array( $v, $pw ? 4 : 8 );
			}
		}
		foreach ( $pruefen as $p ) {
			list( $v, $min ) = $p;
			$formen          = array_unique( array( $v, trim( $v ), wp_kses_post( $v ), wp_strip_all_tags( $v ), sanitize_text_field( $v ) ) );
			foreach ( $formen as $f ) {
				if ( strlen( $f ) < $min ) {
					continue;
				}
				foreach ( $texte as $tx ) {
					if ( false !== strpos( $tx, $f ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Geheime Teile einer Adresse: Nutzer, Passwort und die Werte der Abfrage, roh und dekodiert.
	 *
	 * @param string $url Adresse.
	 * @return string[]
	 */
	protected static function url_teile( $url ) {
		$teile = wp_parse_url( $url );
		if ( ! is_array( $teile ) ) {
			return array();
		}
		$out = array();
		foreach ( array( 'user', 'pass' ) as $k ) {
			if ( isset( $teile[ $k ] ) && '' !== $teile[ $k ] ) {
				$out[] = $teile[ $k ];
				$out[] = rawurldecode( $teile[ $k ] );
			}
		}
		if ( isset( $teile['query'] ) && '' !== $teile['query'] ) {
			foreach ( explode( '&', $teile['query'] ) as $paar ) {
				$stuecke = explode( '=', $paar, 2 );
				if ( isset( $stuecke[1] ) && '' !== $stuecke[1] ) {
					$out[] = $stuecke[1];
					$out[] = urldecode( $stuecke[1] );
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/* ------------------------------------------------------------------ Zustimmung */

	/**
	 * Zustimmung zur Übertragung an eine Prüfstelle.
	 *
	 * @param string $stelle Prüfstelle.
	 * @return array|null zeit, nutzer, name.
	 */
	public static function zustimmung( $stelle ) {
		$z = get_option( self::OPTION_ZUSTIMMUNG, array() );
		if ( ! isset( $z[ $stelle ] ) || ! is_array( $z[ $stelle ] ) || empty( $z[ $stelle ]['zeit'] ) ) {
			return null;
		}
		// Die Zustimmung gilt nur für diese Prüfstelle mit diesem Namen und diesen Adressen.
		$s = self::stelle( $stelle );
		if ( ! $s
			|| ! isset( $z[ $stelle ]['stelle_name'], $z[ $stelle ]['adressen'] )
			|| self::stelle_name( $s ) !== $z[ $stelle ]['stelle_name']
			|| ! hash_equals( (string) $z[ $stelle ]['adressen'], self::adressen_hash( $stelle ) ) ) {
			return null;
		}
		return $z[ $stelle ];
	}

	/**
	 * Zustimmung erteilen oder widerrufen. Für „manuell“ nicht nötig.
	 *
	 * @param string $stelle Prüfstelle.
	 * @param bool   $an     Erteilen (true) oder widerrufen (false).
	 * @return bool
	 */
	public static function zustimmung_setzen( $stelle, $an ) {
		if ( 'manuell' === $stelle || ! self::stelle( $stelle ) ) {
			return false;
		}
		$z = get_option( self::OPTION_ZUSTIMMUNG, array() );
		$z = is_array( $z ) ? $z : array();
		if ( $an ) {
			$u            = wp_get_current_user();
			$z[ $stelle ] = array(
				'zeit'        => time(),
				'nutzer'      => (int) $u->ID,
				'name'        => (string) $u->display_name,
				'stelle_name' => self::stelle_name( self::stelle( $stelle ) ),
				'adressen'    => self::adressen_hash( $stelle ),
			);
		} else {
			unset( $z[ $stelle ] );
		}
		update_option( self::OPTION_ZUSTIMMUNG, $z, false );
		return true;
	}

	/* ------------------------------------------------------------------ Vorgang */

	/**
	 * Rückgabe von einreichen() oder status() prüfen.
	 *
	 * @param mixed $r            Rückgabe.
	 * @param bool  $mit_vorgang  Vorgangsnummer erforderlich.
	 * @return array|WP_Error vorgang, status, meldung.
	 */
	public static function antwort_pruefen( $r, $mit_vorgang ) {
		if ( ! is_array( $r ) ) {
			return new WP_Error( 'ffwb_antwort', __( 'The review service sent an answer in an unknown format.', 'fines-finest-widerrufsbutton' ) );
		}
		$out = array(
			'vorgang' => '',
			'status'  => '',
			'meldung' => '',
		);
		if ( $mit_vorgang ) {
			if ( ! isset( $r['vorgang'] ) || ! is_string( $r['vorgang'] ) || ! preg_match( '/^[A-Za-z0-9._:-]{1,64}$/D', $r['vorgang'] ) ) {
				return new WP_Error( 'ffwb_antwort', __( 'The review service sent no valid case number.', 'fines-finest-widerrufsbutton' ) );
			}
			$out['vorgang'] = $r['vorgang'];
		}
		if ( ! isset( $r['status'] ) || ! is_string( $r['status'] ) || ! in_array( $r['status'], self::VORGANG_STATUS, true ) ) {
			return new WP_Error( 'ffwb_antwort', __( 'The review service sent an unknown status.', 'fines-finest-widerrufsbutton' ) );
		}
		$out['status'] = $r['status'];
		if ( isset( $r['meldung'] ) ) {
			if ( ! is_string( $r['meldung'] ) || mb_strlen( $r['meldung'] ) > 500 ) {
				return new WP_Error( 'ffwb_antwort', __( 'The message from the review service is too long or not text.', 'fines-finest-widerrufsbutton' ) );
			}
			$out['meldung'] = self::schwaerzen( sanitize_text_field( $r['meldung'] ) );
		}
		return $out;
	}

	/**
	 * Prüfpaket an eine Prüfstelle übergeben. Außer bei „manuell“ nur mit Zustimmung (geprüft hier,
	 * auf dem Server, nicht nur in der Oberfläche).
	 *
	 * @param string $stelle_id  Prüfstelle.
	 * @param string $stelle_name Name der Kanzlei beim manuellen Weg (optional).
	 * @return array|WP_Error Vorgang.
	 */
	public static function einreichen( $stelle_id, $stelle_name = '' ) {
		$s = self::stelle( $stelle_id );
		if ( ! $s ) {
			return new WP_Error( 'ffwb_stelle', __( 'This review service is not registered.', 'fines-finest-widerrufsbutton' ) );
		}
		if ( 'manuell' !== $stelle_id && ! self::zustimmung( $stelle_id ) ) {
			return new WP_Error( 'ffwb_zustimmung', __( 'Not sent: first give your consent to the transfer.', 'fines-finest-widerrufsbutton' ) );
		}
		$paket = self::paket();
		try {
			$r = $s->einreichen( $paket );
		} catch ( \Throwable $t ) {
			return new WP_Error( 'ffwb_antwort', __( 'The review service reported an error. Nothing was marked as sent.', 'fines-finest-widerrufsbutton' ) );
		}
		$r = self::antwort_pruefen( $r, true );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$name = 'manuell' === $stelle_id ? mb_substr( sanitize_text_field( (string) $stelle_name ), 0, 120 ) : self::stelle_name( $s );
		$d    = self::daten();
		foreach ( $paket['bausteine'] as $b ) {
			if ( ! isset( $d['bausteine'][ $b['id'] ] ) ) {
				continue;
			}
			$d['bausteine'][ $b['id'] ]['status']     = 'uebergeben';
			$d['bausteine'][ $b['id'] ]['uebergeben'] = array(
				'zeit'    => time(),
				'stelle'  => $stelle_id,
				'name'    => $name,
				'vorgang' => $r['vorgang'],
				'fassung' => (int) $b['fassung'],
				'hash'    => $b['pruefsumme'],
			);
		}
		$d['vorgang'] = array(
			'stelle'  => $stelle_id,
			'name'    => $name,
			'vorgang' => $r['vorgang'],
			'zeit'    => time(),
			'status'  => $r['status'],
			'meldung' => $r['meldung'],
		);
		self::speichern( $d );
		return $d['vorgang'];
	}

	/**
	 * Stand des offenen Vorgangs abfragen.
	 *
	 * @return array|WP_Error
	 */
	public static function status_abfragen() {
		$d = self::daten();
		$v = $d['vorgang'];
		if ( ! $v || empty( $v['stelle'] ) || 'manuell' === $v['stelle'] ) {
			return new WP_Error( 'ffwb_vorgang', __( 'There is no open case with a review service.', 'fines-finest-widerrufsbutton' ) );
		}
		$s = self::stelle( $v['stelle'] );
		if ( ! $s ) {
			return new WP_Error( 'ffwb_stelle', __( 'This review service is not registered.', 'fines-finest-widerrufsbutton' ) );
		}
		if ( ! self::zustimmung( $v['stelle'] ) ) {
			return new WP_Error( 'ffwb_zustimmung', __( 'Not sent: first give your consent to the transfer.', 'fines-finest-widerrufsbutton' ) );
		}
		try {
			$r = $s->status( (string) $v['vorgang'] );
		} catch ( \Throwable $t ) {
			return new WP_Error( 'ffwb_antwort', __( 'The review service reported an error.', 'fines-finest-widerrufsbutton' ) );
		}
		$r = self::antwort_pruefen( $r, false );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$d['vorgang']['status']  = $r['status'];
		$d['vorgang']['meldung'] = $r['meldung'];
		self::speichern( $d );
		return $d['vorgang'];
	}

	/**
	 * Ergebnis des offenen Vorgangs abholen und übernehmen.
	 *
	 * @return int|WP_Error Anzahl übernommener Bausteine.
	 */
	public static function ergebnis_abholen() {
		$d = self::daten();
		$v = $d['vorgang'];
		if ( ! $v || empty( $v['stelle'] ) || 'manuell' === $v['stelle'] ) {
			return new WP_Error( 'ffwb_vorgang', __( 'There is no open case with a review service.', 'fines-finest-widerrufsbutton' ) );
		}
		$s = self::stelle( $v['stelle'] );
		if ( ! $s ) {
			return new WP_Error( 'ffwb_stelle', __( 'This review service is not registered.', 'fines-finest-widerrufsbutton' ) );
		}
		if ( ! self::zustimmung( $v['stelle'] ) ) {
			return new WP_Error( 'ffwb_zustimmung', __( 'Not sent: first give your consent to the transfer.', 'fines-finest-widerrufsbutton' ) );
		}
		try {
			$r = $s->ergebnis( (string) $v['vorgang'] );
		} catch ( \Throwable $t ) {
			return new WP_Error( 'ffwb_antwort', __( 'The review service reported an error.', 'fines-finest-widerrufsbutton' ) );
		}
		return self::ergebnis_uebernehmen( $r, $v['stelle'] );
	}

	/**
	 * Ergebnis prüfen und übernehmen. Gilt für Adapter und für das Formular „Manuell“.
	 * Jeder Baustein muss eine bekannte Fassung mit passender Prüfsumme nennen, sonst wird das ganze
	 * Ergebnis abgelehnt.
	 *
	 * @param mixed  $r      Ergebnis.
	 * @param string $stelle Prüfstelle.
	 * @return int|WP_Error Anzahl übernommener Bausteine.
	 */
	public static function ergebnis_uebernehmen( $r, $stelle ) {
		if ( ! is_array( $r ) || empty( $r['bausteine'] ) || ! is_array( $r['bausteine'] ) ) {
			return new WP_Error( 'ffwb_ergebnis', __( 'There is no result yet.', 'fines-finest-widerrufsbutton' ) );
		}
		$von = isset( $r['geprueft_von'] ) && is_string( $r['geprueft_von'] ) ? trim( self::schwaerzen( sanitize_text_field( $r['geprueft_von'] ) ) ) : '';
		if ( '' === $von || mb_strlen( $von ) > 120 ) {
			return new WP_Error( 'ffwb_ergebnis', __( 'Please enter who checked the texts (at most 120 characters).', 'fines-finest-widerrufsbutton' ) );
		}
		// Von einem Adapter nur ein schlichter Name: Buchstaben, Ziffern, Leerzeichen und . , - ( ) &.
		if ( 'manuell' !== $stelle && ! preg_match( '/^[\p{L}\p{N} .,\-()&]+$/uD', $von ) ) {
			return new WP_Error( 'ffwb_ergebnis', __( 'The name of the reviewer contains characters that are not allowed. Nothing was saved.', 'fines-finest-widerrufsbutton' ) );
		}
		$datum = isset( $r['datum'] ) && is_string( $r['datum'] ) ? $r['datum'] : '';
		if ( ! self::datum_ok( $datum ) ) {
			return new WP_Error( 'ffwb_ergebnis', __( 'Please enter a valid review date that is not in the future.', 'fines-finest-widerrufsbutton' ) );
		}
		$d      = self::daten();
		$titel  = FFWB_Texte::bausteine();
		$neu    = array();
		foreach ( $r['bausteine'] as $b ) {
			if ( ! is_array( $b ) || ! isset( $b['id'] ) || ! is_string( $b['id'] ) || ! isset( $titel[ $b['id'] ] ) ) {
				return new WP_Error( 'ffwb_ergebnis', __( 'The result names a text block this plugin does not know. Nothing was saved.', 'fines-finest-widerrufsbutton' ) );
			}
			$id  = $b['id'];
			$nr  = isset( $b['fassung'] ) && is_numeric( $b['fassung'] ) ? (int) $b['fassung'] : 0;
			$sum = isset( $b['pruefsumme'] ) && is_string( $b['pruefsumme'] ) ? strtolower( $b['pruefsumme'] ) : '';
			$f   = self::fassung( $d, $id, $nr );
			if ( ! $f || ! preg_match( '/^[0-9a-f]{64}$/D', $sum ) || ! hash_equals( (string) $f['hash'], $sum ) ) {
				return new WP_Error(
					'ffwb_ergebnis',
					sprintf(
						/* translators: 1: text block title, 2: version number */
						__( 'The result for "%1$s" (version %2$d) does not match any known version of this text. Nothing was saved. Please check the version and checksum.', 'fines-finest-widerrufsbutton' ),
						$titel[ $id ]['titel'],
						$nr
					)
				);
			}
			$hinweise = '';
			if ( isset( $b['hinweise'] ) ) {
				if ( ! is_string( $b['hinweise'] ) || mb_strlen( $b['hinweise'] ) > 5000 ) {
					return new WP_Error( 'ffwb_ergebnis', __( 'The notes are too long (at most 5000 characters). Nothing was saved.', 'fines-finest-widerrufsbutton' ) );
				}
				$hinweise = self::schwaerzen( sanitize_textarea_field( $b['hinweise'] ) );
			}
			$frei = '';
			if ( isset( $b['freigegebener_text'] ) ) {
				if ( ! is_string( $b['freigegebener_text'] ) || mb_strlen( $b['freigegebener_text'] ) > 50000 ) {
					return new WP_Error( 'ffwb_ergebnis', __( 'The approved text is too long (at most 50000 characters). Nothing was saved.', 'fines-finest-widerrufsbutton' ) );
				}
				if ( self::enthaelt_passwort( $b['freigegebener_text'] ) ) {
					return new WP_Error( 'ffwb_ergebnis', __( 'The approved text contains stored access data of a review service, for example a password. Nothing was saved. Please check the result with the review service.', 'fines-finest-widerrufsbutton' ) );
				}
				$frei = self::normalisieren( wp_kses_post( wp_check_invalid_utf8( $b['freigegebener_text'], true ) ) );
			}
			$neu[ $id ] = array(
				'von'      => $von,
				'datum'    => $datum,
				'fassung'  => $nr,
				'hash'     => $sum,
				'hinweise' => $hinweise,
				'frei'     => $frei,
				'stelle'   => (string) $stelle,
				'nutzer'   => get_current_user_id(),
				'zeit'     => time(),
			);
		}
		foreach ( $neu as $id => $g ) {
			if ( ! isset( $d['bausteine'][ $id ] ) ) {
				$d['bausteine'][ $id ] = self::leer();
			}
			$d['bausteine'][ $id ]['status']     = 'geprueft';
			$d['bausteine'][ $id ]['geprueft']   = $g;
			$d['bausteine'][ $id ]['uebergeben'] = null;
		}
		if ( is_array( $d['vorgang'] ) && isset( $d['vorgang']['stelle'] ) && $d['vorgang']['stelle'] === $stelle ) {
			$d['vorgang']['status'] = 'fertig';
		}
		self::speichern( $d );
		return count( $neu );
	}

	/**
	 * Datum JJJJ-MM-TT, gültig, nicht in der Zukunft (ein Tag Spielraum für Zeitzonen).
	 *
	 * @param string $datum Datum.
	 * @return bool
	 */
	public static function datum_ok( $datum ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', (string) $datum, $m ) ) {
			return false;
		}
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[1] < 2000 ) {
			return false;
		}
		return $datum <= gmdate( 'Y-m-d', time() + DAY_IN_SECONDS );
	}

	/**
	 * Datum JJJJ-MM-TT als TT.MM.JJJJ.
	 *
	 * @param string $datum Datum.
	 * @return string
	 */
	public static function datum_de( $datum ) {
		return preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', (string) $datum, $m ) ? $m[3] . '.' . $m[2] . '.' . $m[1] : (string) $datum;
	}

	/* ------------------------------------------------------------------ Prüfvermerk */

	/**
	 * Öffentlicher Prüfvermerk: nur mit Schalter und nur, wenn alle angezeigten Bausteine in der
	 * aktuellen Fassung geprüft sind. Sonst leer.
	 *
	 * @return string HTML.
	 */
	public static function vermerk_html() {
		if ( ! get_option( self::OPTION_VERMERK ) ) {
			return '';
		}
		$d     = self::daten();
		$akt   = self::aktuell();
		$namen = array();
		$datum = '';
		foreach ( self::ANGEZEIGT as $id ) {
			if ( 'geprueft' !== self::status( $id, $d, $akt )['code'] ) {
				return '';
			}
			$g       = $d['bausteine'][ $id ]['geprueft'];
			$namen[] = $g['von'];
			$datum   = $g['datum'] > $datum ? $g['datum'] : $datum;
		}
		return '<p class="ffwb-pruefvermerk">' . esc_html( 'Texte geprüft von ' . implode( ', ', array_unique( $namen ) ) . ', Stand ' . self::datum_de( $datum ) . '.' ) . '</p>';
	}

	/**
	 * Vermerk an das Formular hängen, einmal je Aufruf. Fehler lassen den Vermerk weg, das Formular bleibt.
	 *
	 * @param string $html Ausgabe.
	 * @return string
	 */
	protected static function vermerk_anhaengen( $html ) {
		if ( self::$vermerk_da || is_admin() || FFWB_Plugin::still() ) {
			return $html;
		}
		try {
			$v = self::vermerk_html();
		} catch ( \Throwable $t ) {
			$v = '';
		}
		if ( '' !== $v ) {
			self::$vermerk_da = true;
			return $html . $v;
		}
		return $html;
	}

	/**
	 * Filter do_shortcode_tag: eigener Shortcode und das Fluent-Formular aus den Einstellungen.
	 *
	 * @param string       $out  Ausgabe.
	 * @param string       $tag  Shortcode.
	 * @param array|string $attr Attribute.
	 * @return string
	 */
	public static function vermerk_shortcode( $out, $tag, $attr ) {
		if ( ! is_string( $out ) ) {
			return $out;
		}
		if ( FFWB_Formular::SHORTCODE === $tag ) {
			return self::vermerk_anhaengen( $out );
		}
		if ( 'fluentform' === $tag && 'fluent' === FFWB_Settings::get( 'formular' ) && is_array( $attr ) && isset( $attr['id'] ) && (int) $attr['id'] === (int) FFWB_Settings::get( 'formular_id' ) ) {
			return self::vermerk_anhaengen( $out );
		}
		return $out;
	}

	/**
	 * Filter render_block: Block des Plugins.
	 *
	 * @param string $out   Ausgabe.
	 * @param array  $block Block.
	 * @return string
	 */
	public static function vermerk_block( $out, $block ) {
		if ( is_string( $out ) && is_array( $block ) && isset( $block['blockName'] ) && 'fines-finest/widerrufsbutton' === $block['blockName'] ) {
			return self::vermerk_anhaengen( $out );
		}
		return $out;
	}

	/**
	 * Nur für Tests: Merker für den Vermerk zurücksetzen.
	 */
	public static function vermerk_reset() {
		self::$vermerk_da = false;
	}

	/* ------------------------------------------------------------------ Statusbox */

	/**
	 * Zeile in der Statusbox (Hook ffwb_status_extra).
	 */
	public static function status_zeile() {
		$n = self::zaehlen();
		echo '<p class="ffwb-pruefung-status">';
		echo esc_html(
			sprintf(
				/* translators: 1: number checked, 2: total, 3: number changed after review */
				__( 'Legal texts: %1$d of %2$d checked, %3$d changed after review.', 'fines-finest-widerrufsbutton' ),
				$n['geprueft'],
				array_sum( $n ),
				$n['geaendert']
			)
		);
		echo ' <a href="' . esc_url( FFWB_Admin::url( 'rechtstexte' ) ) . '">' . esc_html__( 'Legal texts and review', 'fines-finest-widerrufsbutton' ) . '</a></p>';
	}
}
