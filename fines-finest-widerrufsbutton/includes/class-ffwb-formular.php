<?php
/**
 * Eigenes Formular „Vertrag widerrufen“: Shortcode, Block, Absenden per REST oder admin-post.
 *
 * Zwei echte Schritte:
 * - Mit JavaScript im Browser (Zusammenfassung, Zurück, Zurück-Geste), Absenden per fetch an REST.
 * - Ohne JavaScript schickt Schritt 1 an die Seite selbst. Der Server zeigt die Zusammenfassung mit
 *   den Angaben in versteckten Feldern und einer Signatur mit eigenem Geheimnis. Erst „Widerruf
 *   bestätigen“ (admin-post.php) speichert. Danach Weiterleitung auf die Seite (PRG), ohne
 *   personenbezogene Daten in der Adresse.
 *
 * Kein WP-Nonce als Pflicht: Die Seite ist öffentlich und liegt oft im Seitencache. Schutz über ein
 * unsichtbares Fallenfeld, einen signierten Zeitstempel, die Bremse im Kern und eine Sperre bei einer
 * Flut von derselben Verbindung. Spam ist nur ein gefülltes Fallenfeld: stiller Erfolg ohne Mail,
 * Eintrag als Spam markiert, er kommt in den Sammelbericht. Zu schnell abgeschickt oder ohne gültigen
 * Zeitstempel: normaler Eintrag, die Bestätigung kommt aber von Hand (Sammelbericht).
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eigenes Formular.
 */
class FFWB_Formular {

	const SHORTCODE = 'fines_finest_widerrufsbutton';
	const REST_NS   = 'fines-finest-widerrufsbutton/v1';

	/**
	 * Name des Fallenfelds. Bewusst ohne Wort, das Browser automatisch ausfüllen.
	 */
	const FALLE = 'ffwb_zusatz';

	/**
	 * Höchstes Alter eines Zeitstempels in Sekunden. Älter: neuer Zeitstempel (Seite lag im Cache).
	 */
	const TS_MAX = DAY_IN_SECONDS;

	/**
	 * Zähler für eindeutige IDs.
	 *
	 * @var int
	 */
	protected static $nr = 0;

	/**
	 * Danke-Angaben nach der Weiterleitung (einmal gelesen, dann gelöscht).
	 *
	 * @var array|null
	 */
	protected static $danke = null;

	/**
	 * Welches Formular läuft wirklich? Fluent Forms nur, wenn es aktiv ist und das Formular
	 * veröffentlicht ist. Sonst springt das eigene Formular ein, damit Besucher*innen immer
	 * widerrufen können.
	 *
	 * @return string eigen oder fluent.
	 */
	public static function art() {
		if ( 'fluent' === FFWB_Settings::get( 'formular' ) && (int) FFWB_Settings::get( 'formular_id' ) > 0 && FFWB_Fluent::formular_ok() ) {
			return 'fluent';
		}
		return 'eigen';
	}

	/**
	 * Ist Fluent Forms gewählt, läuft aber nicht (eigenes Formular als Ersatz)?
	 *
	 * @return bool
	 */
	public static function ersatz() {
		return 'fluent' === FFWB_Settings::get( 'formular' ) && 'eigen' === self::art();
	}

	/**
	 * Felder: Name => Höchstlänge der Eingabe.
	 *
	 * @return array
	 */
	public static function felder() {
		return array(
			'vorname'  => 100,
			'nachname' => 100,
			'email'    => 190,
			'vertrag'  => 255,
			'datum'    => 50,
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		self::block_registrieren();
		add_action( 'rest_api_init', array( __CLASS__, 'rest_registrieren' ) );
		add_action( 'admin_post_ffwb_widerruf', array( __CLASS__, 'admin_post' ) );
		add_action( 'admin_post_nopriv_ffwb_widerruf', array( __CLASS__, 'admin_post' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets_frueh' ) );
		add_action( 'template_redirect', array( __CLASS__, 'danke_laden' ), 1 );
		add_filter( 'the_content', array( __CLASS__, 'fluent_ersetzen' ), 9 );
	}

	/**
	 * Fluent Forms aus oder Formular weg: Den Shortcode des Widerrufsformulars im Seiteninhalt durch
	 * das eigene Formular ersetzen, damit niemand vor einer leeren Seite steht. Läuft vor do_shortcode.
	 *
	 * @param string $c Inhalt.
	 * @return string
	 */
	public static function fluent_ersetzen( $c ) {
		if ( ! is_string( $c ) || false === strpos( $c, '[fluentform' ) || ! self::ersatz() ) {
			return $c;
		}
		$fid = (int) FFWB_Settings::get( 'formular_id' );
		return (string) preg_replace( '/\[fluentform\b[^\]]*\bid=["\']?' . $fid . '\b["\']?[^\]]*\]/', '[' . self::SHORTCODE . ']', $c );
	}

	/**
	 * Nach der Weiterleitung ohne JavaScript: Schlüssel einmal einlösen, Seite nicht cachen,
	 * Schlüssel nicht als Referrer weitergeben.
	 */
	public static function danke_laden() {
		$ok = isset( $_GET['ffwb_ok'] ) ? sanitize_key( wp_unslash( $_GET['ffwb_ok'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $ok ) {
			return;
		}
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Referrer-Policy: no-referrer' );
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard-Konstante der Cache-Plugins.
		}
		$d = get_transient( 'ffwb_danke_' . $ok );
		delete_transient( 'ffwb_danke_' . $ok );
		self::$danke = array(
			'gueltig'  => is_array( $d ) || ( is_string( $d ) && '' !== $d ),
			'email'    => is_array( $d ) && isset( $d['email'] ) ? (string) $d['email'] : ( is_string( $d ) ? $d : '' ),
			'gesendet' => is_array( $d ) ? ! empty( $d['gesendet'] ) : true,
		);
	}

	/**
	 * Block registrieren (serverseitig, gleiche Ausgabe wie der Shortcode).
	 */
	public static function block_registrieren() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			FFWB_DIR . 'blocks/widerrufsbutton',
			array(
				'render_callback' => array( __CLASS__, 'block' ),
			)
		);
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'fines-finest-widerrufsbutton-editor-script', 'fines-finest-widerrufsbutton', FFWB_DIR . 'languages' );
		}
	}

	/**
	 * Block-Ausgabe.
	 *
	 * @return string
	 */
	public static function block() {
		return self::shortcode( array() );
	}

	/**
	 * Geheimnis-Signatur.
	 *
	 * @param string $daten Daten.
	 * @return string
	 */
	public static function signatur( $daten ) {
		return hash_hmac( 'sha256', $daten, FFWB_Install::geheimnis() );
	}

	/**
	 * Signatur über die Angaben für Schritt 2 ohne JavaScript.
	 *
	 * @param array  $w  Werte.
	 * @param string $ts Zeitstempel.
	 * @return string
	 */
	public static function signatur_angaben( $w, $ts ) {
		$teile = array();
		foreach ( array_keys( self::felder() ) as $k ) {
			$teile[] = isset( $w[ $k ] ) ? (string) $w[ $k ] : '';
		}
		$teile[] = (string) $ts;
		return self::signatur( 'z|' . implode( "\x1f", $teile ) );
	}

	/**
	 * Mindestzeit zwischen Laden des Formulars und Absenden in Sekunden.
	 *
	 * @return int
	 */
	public static function mindestzeit() {
		$s = FFWB_Hooks::sicher( 'ffwb_mindestzeit', fn() => apply_filters( 'ffwb_mindestzeit', 3 ), 3 );
		return is_numeric( $s ) ? max( 0, (int) $s ) : 3;
	}

	/**
	 * Werte aus einer Anfrage holen (ohne Slashes, gekürzt, ohne Steuerzeichen außer bei Prüfung).
	 *
	 * @param array $q Rohdaten (POST oder REST).
	 * @return array
	 */
	public static function werte( $q ) {
		$w = array();
		foreach ( self::felder() as $k => $max ) {
			$v       = isset( $q[ 'ffwb_' . $k ] ) && is_scalar( $q[ 'ffwb_' . $k ] ) ? (string) $q[ 'ffwb_' . $k ] : '';
			$w[ $k ] = mb_substr( trim( sanitize_text_field( $v ) ), 0, $max );
		}
		$w['email'] = self::email_ascii( $w['email'] );
		// Auswahl aus der Liste und Freitext zusammenführen. Fehlt die Auswahl (Seite aus dem Cache,
		// Schritt 2, Liste leer), zählt der Freitext wie bisher.
		$w['vertrag'] = trim( mb_substr( FFWB_Angebote::zusammen( self::wahl( $q ), $w['vertrag'] ), 0, 255 ) );
		return $w;
	}

	/**
	 * Gewählter Wert der Vertrags-Auswahl aus einer Anfrage.
	 *
	 * @param array $q Rohdaten.
	 * @return string Kennung aus der Liste, „_anderes“ oder leer (nichts oder Unbekanntes gewählt).
	 */
	public static function wahl( $q ) {
		$v = isset( $q['ffwb_wahl'] ) && is_scalar( $q['ffwb_wahl'] ) ? (string) $q['ffwb_wahl'] : '';
		return FFWB_Angebote::ANDERES === $v ? $v : FFWB_Angebote::finden( $v );
	}

	/**
	 * Domain mit Umlauten (müller.de) in die ASCII-Form umwandeln, wenn der Server das kann.
	 * Sonst bleibt die Adresse unverändert und pruefen() meldet sie verständlich.
	 *
	 * @param string $mail Adresse.
	 * @return string
	 */
	public static function email_ascii( $mail ) {
		$at = strrpos( $mail, '@' );
		if ( false === $at || ! preg_match( '/[^\x00-\x7F]/', substr( $mail, $at + 1 ) ) || ! function_exists( 'idn_to_ascii' ) ) {
			return $mail;
		}
		$dom = defined( 'INTL_IDNA_VARIANT_UTS46' ) ? idn_to_ascii( substr( $mail, $at + 1 ), IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 ) : idn_to_ascii( substr( $mail, $at + 1 ) );
		return is_string( $dom ) && '' !== $dom ? substr( $mail, 0, $at + 1 ) . $dom : $mail;
	}

	/**
	 * Pflichtfelder und E-Mail prüfen.
	 *
	 * @param array  $w    Werte.
	 * @param string $wahl Wert der Vertrags-Auswahl, für die passende Meldung.
	 * @return array Feld => Meldung.
	 */
	public static function pruefen( $w, $wahl = '' ) {
		$t = FFWB_Texte::formular();
		$f = array();
		foreach ( array( 'vorname', 'nachname', 'email', 'vertrag' ) as $k ) {
			if ( '' === $w[ $k ] ) {
				$f[ $k ] = $t[ 'f_' . $k ];
			}
		}
		// Nur Emojis oder Punkte: In der Bestätigung stünde kein Vertrag. Namen aus deiner Liste bleiben immer.
		if ( ! isset( $f['vertrag'] ) && '' === FFWB_Angebote::kennung( $w['vertrag'] ) && ! preg_match( '/[\p{L}\p{N}]/u', FFWB_Angebote::bereinigen( $w['vertrag'] ) ) ) {
			$f['vertrag'] = $t['f_vertrag'];
		}
		if ( isset( $f['vertrag'], $t['f_wahl'] ) ) {
			$f['vertrag'] = FFWB_Angebote::ANDERES === $wahl ? $t['f_anderes'] : $t['f_wahl'];
		}
		if ( ! isset( $f['email'] ) ) {
			$at = strrpos( $w['email'], '@' );
			if ( false !== $at && preg_match( '/[^\x00-\x7F]/', substr( $w['email'], $at + 1 ) ) ) {
				$f['email'] = $t['f_mail_idn'];
			} elseif ( '' === FFWB_Kern::email( $w['email'] ) || false !== strpos( $w['email'], '..' ) || ! preg_match( '/\.[A-Za-z0-9\-]{2,}$/D', $w['email'] ) ) {
				// Wie WordPress (is_email und sanitize_email), dazu eine Domain mit Punkt. o'brien@beispiel.de ist gültig.
				$f['email'] = $t['f_mailform'];
			}
		}
		if ( ! isset( $f['vorname'] ) && ! preg_match( '/\p{L}/u', FFWB_Kern::name( $w['vorname'] ) ) ) {
			$f['vorname'] = $t['f_vorname'];
		}
		if ( ! isset( $f['nachname'] ) && ! preg_match( '/\p{L}/u', FFWB_Kern::name( $w['nachname'] ) ) ) {
			$f['nachname'] = $t['f_nachname'];
		}
		return $f;
	}

	/**
	 * Spam? Nur wenn das Fallenfeld gefüllt ist (auch der alte Name aus Seiten im Cache).
	 *
	 * @param array $q Rohdaten.
	 * @return bool
	 */
	public static function ist_spam( $q ) {
		foreach ( array( self::FALLE, 'ffwb_website' ) as $n ) {
			if ( isset( $q[ $n ] ) && is_scalar( $q[ $n ] ) && '' !== trim( (string) $q[ $n ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Zeitstempel aus der Anfrage, nur wenn die Signatur stimmt und er höchstens 24 Stunden alt ist.
	 *
	 * @param array $q Rohdaten.
	 * @return string Zeitstempel oder leer.
	 */
	public static function ts_gueltig( $q ) {
		$ts  = isset( $q['ffwb_ts'] ) && is_scalar( $q['ffwb_ts'] ) ? (string) $q['ffwb_ts'] : '';
		$sig = isset( $q['ffwb_tsig'] ) && is_scalar( $q['ffwb_tsig'] ) ? (string) $q['ffwb_tsig'] : '';
		if ( ! preg_match( '/^\d{1,12}$/D', $ts ) || ! hash_equals( self::signatur( 'ts|' . $ts ), $sig ) ) {
			return '';
		}
		$alter = FFWB_Kern::now() - (int) $ts;
		return ( $alter >= 0 && $alter <= self::TS_MAX ) ? $ts : '';
	}

	/**
	 * Bestätigung von Hand statt automatisch? Ja, wenn die Signatur fehlt oder falsch ist, wenn das
	 * Formular schneller als die Mindestzeit abgeschickt wurde oder wenn der Zeitstempel älter als
	 * 24 Stunden ist. Ein alter Zeitstempel kommt meist von einer Seite im Cache. Der Widerruf wird
	 * trotzdem gespeichert, nur die Eingangsbestätigung schickst du dann selbst.
	 *
	 * @param array $q Rohdaten.
	 * @return bool
	 */
	public static function zeit_pruefen( $q ) {
		return '' !== self::zeit_grund( $q );
	}

	/**
	 * Grund für die Bestätigung von Hand: leer (keiner), „signatur“, „schnell“ oder „alt“.
	 *
	 * @param array $q Rohdaten.
	 * @return string
	 */
	public static function zeit_grund( $q ) {
		$ts  = isset( $q['ffwb_ts'] ) && is_scalar( $q['ffwb_ts'] ) ? (string) $q['ffwb_ts'] : '';
		$sig = isset( $q['ffwb_tsig'] ) && is_scalar( $q['ffwb_tsig'] ) ? (string) $q['ffwb_tsig'] : '';
		if ( ! preg_match( '/^\d{1,12}$/D', $ts ) || ! hash_equals( self::signatur( 'ts|' . $ts ), $sig ) ) {
			return 'signatur';
		}
		$alter = FFWB_Kern::now() - (int) $ts;
		if ( $alter > self::TS_MAX ) {
			return 'alt';
		}
		return $alter < self::mindestzeit() ? 'schnell' : '';
	}

	/**
	 * Widerruf annehmen: prüfen, speichern, Kern, Action.
	 *
	 * @param array $q Rohdaten.
	 * @return array ok (bool), fehler (Feld => Meldung), email, id, gesendet (bool), flut (bool), doppelt (bool).
	 */
	public static function annehmen( $q ) {
		$nein = array(
			'ok'       => false,
			'fehler'   => array(),
			'email'    => '',
			'id'       => 0,
			'gesendet' => false,
			'flut'     => false,
			'doppelt'  => false,
		);
		if ( FFWB_Plugin::still() || 'eigen' !== self::art() ) {
			return $nein;
		}
		$w      = self::werte( $q );
		$fehler = self::pruefen( $w, self::wahl( $q ) );
		if ( $fehler ) {
			$nein['fehler'] = $fehler;
			return $nein;
		}
		// Flut von derselben Verbindung: nichts speichern, Besucher*in soll per E-Mail widerrufen.
		// Hinter einem Proxy (Einstellung): speichern, Bestätigung von Hand, bis zur harten Obergrenze.
		$flut = FFWB_Kern::flut_stufe();
		if ( 'sperre' === $flut ) {
			$nein['flut'] = true;
			return $nein;
		}
		$spam = self::ist_spam( $q );
		// Doppelt abgeschickt (Doppelklick, Neu laden): dieselben Angaben 15 Minuten lang nur einmal.
		// Spam zählt hier nicht mit, damit ein Spam-Eintrag keinen echten Widerruf sperrt.
		// Fehlt der Vorgänger noch (zwei Anfragen fast gleichzeitig), wird trotzdem gespeichert:
		// lieber ein doppelter Eintrag als keiner.
		$hash = hash( 'sha256', strtolower( implode( "\x1f", $w ) ) );
		if ( ! $spam && FFWB_Kern::zaehlen( 'doppelt|' . $hash, 15 * MINUTE_IN_SECONDS ) > 1 ) {
			$vorher = get_transient( 'ffwb_doppelt_' . substr( $hash, 0, 32 ) );
			if ( is_array( $vorher ) && ! empty( $vorher['id'] ) ) {
				return array(
					'ok'       => true,
					'fehler'   => array(),
					'email'    => $w['email'],
					'id'       => (int) $vorher['id'],
					'gesendet' => ! empty( $vorher['gesendet'] ),
					'flut'     => false,
					'doppelt'  => true,
				);
			}
		}
		$grund = self::zeit_grund( $q );
		$id    = FFWB_Eintraege::anlegen(
			array_merge(
				$w,
				array(
					'status' => $spam ? 'spam' : 'eingang',
					'quelle' => 'eigen',
				)
			)
		);
		if ( 'alt' === $grund && ! $spam && $id > 0 ) {
			// Seite älter als 24 Stunden: Der Seitencache hält sie zu lange. Hinweis im Status, mit
			// der Eintragsnummer. Nur wenn der Eintrag gespeichert ist, sonst gilt der Notfallweg.
			FFWB_Kern::hinweis_merken( 'ffwb_hinweis_cache', $id );
		}
		$erg = FFWB_Kern::verarbeiten(
			array(
				'quelle'   => 'eigen',
				'nr'       => $id,
				'vorname'  => $w['vorname'],
				'nachname' => $w['nachname'],
				'email'    => $w['email'],
				'vertrag'  => $w['vertrag'],
				'datum'    => $w['datum'],
				'spam'     => $spam,
				'pruefen'  => '' !== $grund || 'hand' === $flut,
			)
		);
		// Nicht gespeichert und auch die Notfall-Mail mit allen Angaben ging nicht raus: Dann ist der
		// Widerruf nirgends angekommen (auch bei Spam und wenn der Deckel für Notfall-Mails voll ist).
		// Besucher*in bekommt die Fehlermeldung mit dem Postfach.
		if ( ! $id && true !== $erg['notfall'] && ! $erg['gesendet'] ) {
			return $nein;
		}
		FFWB_Eintraege::ergebnis( $id, $erg['gesendet'], $erg['gebremst'] );
		if ( ! $spam ) {
			set_transient(
				'ffwb_doppelt_' . substr( $hash, 0, 32 ),
				array(
					'id'       => (int) $id,
					'gesendet' => (bool) $erg['gesendet'],
				),
				15 * MINUTE_IN_SECONDS
			);
			$eintrag = $id ? FFWB_Eintraege::holen( $id ) : null;
			if ( ! $eintrag ) {
				$eintrag = array_merge(
					$w,
					array(
						'id'           => 0,
						'eingang_gmt'  => gmdate( 'Y-m-d H:i:s', FFWB_Kern::now() ),
						'status'       => 'eingang',
						'quelle'       => 'eigen',
						'bestaetigung' => $erg['gesendet'] ? 1 : 0,
						'gebremst'     => $erg['gebremst'],
					)
				);
			}
			$eintrag['angebot']      = FFWB_Angebote::kennung( $eintrag['vertrag'] );
			$eintrag['angebot_teil'] = FFWB_Angebote::teil( $eintrag['vertrag'] );
			FFWB_Hooks::still_ausfuehren(
				'ffwb_nach_widerruf',
				function () use ( $eintrag ) {
					do_action( 'ffwb_nach_widerruf', $eintrag, 'eigen' );
				}
			);
		}
		return array(
			'ok'       => true,
			'fehler'   => array(),
			'email'    => $w['email'],
			'id'       => $id,
			'gesendet' => (bool) $erg['gesendet'],
			'flut'     => false,
			'doppelt'  => false,
		);
	}

	/**
	 * REST-Route.
	 */
	public static function rest_registrieren() {
		register_rest_route(
			self::REST_NS,
			'/widerruf',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Absenden mit JavaScript. Öffentlich, ohne Anmeldung (Seitencache), Schutz siehe Kopf der Datei.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 * @return WP_REST_Response
	 */
	public static function rest( $request ) {
		$q = $request->get_params();
		if ( FFWB_Plugin::still() || 'eigen' !== self::art() || empty( $q['ffwb_zwei_schritte'] ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}
		$erg = self::annehmen( is_array( $q ) ? $q : array() );
		if ( $erg['flut'] ) {
			$res = new WP_REST_Response(
				array(
					'ok'      => false,
					'flut'    => true,
					'meldung' => self::flut_html(),
				),
				429
			);
			$res->header( 'Retry-After', (string) HOUR_IN_SECONDS );
			$res->header( 'Cache-Control', 'no-store' );
			return $res;
		}
		if ( ! $erg['ok'] ) {
			return new WP_REST_Response(
				array(
					'ok'     => false,
					'fehler' => $erg['fehler'],
				),
				$erg['fehler'] ? 200 : 400
			);
		}
		$res = new WP_REST_Response(
			array(
				'ok'    => true,
				'danke' => FFWB_Texte::danke( $erg['email'], $erg['gesendet'] ),
			),
			200
		);
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * Absenden ohne JavaScript (Schritt 2, „Widerruf bestätigen“).
	 */
	public static function admin_post() {
		// Öffentliches Formular ohne Anmeldung, kein Nonce (Seitencache). Schutz: Signatur über die Angaben
		// aus Schritt 2 (ohne JavaScript) oder die Bestätigung im Browser (Skript, wenn REST gesperrt ist),
		// dazu Fallenfeld, Zeitstempel, Bremse und Flut-Sperre.
		$q       = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$q       = is_array( $q ) ? $q : array();
		$zurueck = isset( $q['ffwb_zurueck'] ) && is_string( $q['ffwb_zurueck'] ) ? esc_url_raw( $q['ffwb_zurueck'] ) : '';
		$zurueck = wp_validate_redirect( $zurueck, home_url( '/' ) );
		$zurueck = remove_query_arg( array( 'ffwb_ok', 'ffwb_fehler' ), $zurueck );
		if ( ! headers_sent() ) {
			header( 'Referrer-Policy: no-referrer' );
		}

		$w   = self::werte( $q );
		$ts  = isset( $q['ffwb_ts'] ) && is_scalar( $q['ffwb_ts'] ) ? (string) $q['ffwb_ts'] : '';
		$sig = isset( $q['ffwb_sig'] ) && is_scalar( $q['ffwb_sig'] ) ? (string) $q['ffwb_sig'] : '';
		$js  = ! empty( $q['ffwb_zwei_schritte'] );
		if ( ! $js && ! hash_equals( self::signatur_angaben( $w, $ts ), $sig ) ) {
			wp_safe_redirect( add_query_arg( 'ffwb_fehler', '1', $zurueck ) . '#ffwb-formular', 303 );
			exit;
		}
		$erg = self::annehmen( $q );
		if ( $erg['flut'] ) {
			wp_safe_redirect( add_query_arg( 'ffwb_fehler', 'flut', $zurueck ) . '#ffwb-formular', 303 );
			exit;
		}
		if ( ! $erg['ok'] ) {
			wp_safe_redirect( add_query_arg( 'ffwb_fehler', '1', $zurueck ) . '#ffwb-formular', 303 );
			exit;
		}
		$token = strtolower( wp_generate_password( 20, false, false ) );
		set_transient(
			'ffwb_danke_' . $token,
			array(
				'email'    => $erg['email'],
				'gesendet' => $erg['gesendet'],
			),
			15 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( add_query_arg( 'ffwb_ok', $token, $zurueck ) . '#ffwb-danke', 303 );
		exit;
	}

	/**
	 * Adresse der aktuellen Seite.
	 *
	 * @return string
	 */
	protected static function seiten_url() {
		$id = get_queried_object_id();
		$u  = $id ? get_permalink( $id ) : '';
		if ( ! $u && get_the_ID() ) {
			$u = get_permalink( get_the_ID() );
		}
		if ( ! $u ) {
			$u = home_url( '/' . FFWB_Settings::get( 'seite_slug' ) . '/' );
		}
		return remove_query_arg( array( 'ffwb_ok', 'ffwb_fehler' ), $u );
	}

	/**
	 * Stylesheets und Skript früh laden, wenn die Seite das Formular enthält.
	 */
	public static function assets_frueh() {
		if ( FFWB_Plugin::still() || 'eigen' !== self::art() || ! is_singular() ) {
			return;
		}
		$p = get_post();
		if ( $p && ( has_shortcode( $p->post_content, self::SHORTCODE ) || ( function_exists( 'has_block' ) && has_block( 'fines-finest/widerrufsbutton', $p ) ) || FFWB_Fuss::ist_seite() ) ) {
			self::assets();
		}
	}

	/**
	 * Stylesheets und Skript einreihen.
	 */
	public static function assets() {
		$g = FFWB_Settings::get( 'gestaltung' );
		if ( 'keine' !== $g ) {
			wp_enqueue_style( 'ffwb-layout', FFWB_URL . 'assets/css/ffwb-layout.css', array(), FFWB_VERSION );
		}
		if ( 'voll' === $g ) {
			wp_enqueue_style( 'ffwb-farben', FFWB_URL . 'assets/css/ffwb-farben.css', array( 'ffwb-layout' ), FFWB_VERSION );
		}
		wp_enqueue_script( 'ffwb-form', FFWB_URL . 'assets/js/ffwb-form.js', array(), FFWB_VERSION, array( 'in_footer' => true ) );
	}

	/**
	 * Hinweis nur für Redakteur*innen.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	protected static function hinweis_redaktion( $text ) {
		if ( ! current_user_can( 'edit_pages' ) ) {
			return '';
		}
		return '<p class="ffwb-redaktion">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Shortcode [fines_finest_widerrufsbutton].
	 *
	 * @param array|string $atts Attribute (keine).
	 * @return string
	 */
	public static function shortcode( $atts = array() ) {
		unset( $atts );
		if ( FFWB_Plugin::still() ) {
			return self::hinweis_redaktion( __( 'Widerrufsbutton: The WPCode snippet is still running. Switch it off, then the plugin takes over.', 'fines-finest-widerrufsbutton' ) );
		}
		if ( 'fluent' === self::art() ) {
			return do_shortcode( '[fluentform id="' . (int) FFWB_Settings::get( 'formular_id' ) . '"]' );
		}
		// Fluent Forms gewählt, läuft aber nicht: das eigene Formular springt ein.
		$ersatz = self::ersatz() ? self::hinweis_redaktion( __( 'Widerrufsbutton: Fluent Forms is switched off or the form is missing. Visitors see the plugin\'s own form instead, so they can still withdraw.', 'fines-finest-widerrufsbutton' ) ) : '';

		self::assets();
		++self::$nr;
		$p = 'ffwb-' . self::$nr;

		if ( ! FFWB_Install::ready() ) {
			return self::huelle( '<div class="ffwb-fehlerkasten" role="alert">' . self::server_fehler_html() . '</div>' . self::hinweis_redaktion( __( 'Widerrufsbutton: The database table is missing. Open the plugin settings for details.', 'fines-finest-widerrufsbutton' ) ) );
		}

		// Ergebnis nach der Weiterleitung (ohne JavaScript). Der Schlüssel in der Adresse enthält keine
		// Personendaten und gilt nur einmal (danke_laden() löscht ihn).
		$ok = isset( $_GET['ffwb_ok'] ) ? sanitize_key( wp_unslash( $_GET['ffwb_ok'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $ok ) {
			if ( null === self::$danke ) {
				self::danke_laden();
			}
			if ( empty( self::$danke['gueltig'] ) ) {
				// Schlüssel unbekannt, abgelaufen oder schon eingelöst: neutral, ohne „Bestätigung gesendet“.
				return self::huelle( '<div class="ffwb-danke" id="ffwb-danke" role="status" tabindex="-1">' . wp_kses_post( FFWB_Texte::abgelaufen( self::seiten_url() . '#ffwb-formular' ) ) . '</div>' );
			}
			return self::huelle( self::danke_html( (string) self::$danke['email'], ! empty( self::$danke['gesendet'] ) ) );
		}

		$schritt = isset( $_POST['ffwb_schritt'] ) ? sanitize_key( wp_unslash( $_POST['ffwb_schritt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$q       = array();
		if ( '' !== $schritt ) {
			// Schritt 1 ohne JavaScript schickt an die Seite selbst. Nichts wird gespeichert, kein Nonce nötig.
			$q = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$q = is_array( $q ) ? $q : array();
		}
		$w      = self::werte( $q );
		$fehler = array();
		if ( '1' === $schritt ) {
			$fehler = self::pruefen( $w, self::wahl( $q ) );
			if ( ! $fehler ) {
				return $ersatz . self::huelle( self::schritt2_html( $p, $w, $q ) );
			}
		}
		$server = isset( $_GET['ffwb_fehler'] ) ? sanitize_key( wp_unslash( $_GET['ffwb_fehler'] ) ) : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $ersatz . self::huelle( self::schritt1_html( $p, $w, $fehler, $server, $q ) );
	}

	/**
	 * Äußere Hülle mit Farben als CSS-Variablen und Konfiguration für das Skript.
	 *
	 * @param string $inhalt HTML.
	 * @return string
	 */
	protected static function huelle( $inhalt ) {
		$c      = FFWB_Settings::all();
		$klasse = 'ffwb' . ( '' !== $c['css_klasse'] ? ' ' . $c['css_klasse'] : '' );
		$stil   = '';
		if ( 'voll' === $c['gestaltung'] ) {
			$stil = '--ffwb-haupt:' . $c['farbe_haupt'] . ';--ffwb-flaeche:' . $c['farbe_flaeche'] . ';--ffwb-text:' . $c['farbe_text'] . ';';
		}
		$t   = FFWB_Texte::formular();
		$cfg = array(
			'rest'     => esc_url_raw( rest_url( self::REST_NS . '/widerruf' ) ),
			'post'     => esc_url_raw( admin_url( 'admin-post.php' ) ),
			'seite'    => esc_url_raw( self::seiten_url() ),
			'postfach' => $c['postfach'],
			'texte'    => array(
				'senden'       => $t['senden'],
				'f_flut'       => $t['f_flut'],
				'f_mail_idn'   => $t['f_mail_idn'],
				'f_vorname'    => $t['f_vorname'],
				'f_nachname'   => $t['f_nachname'],
				'f_email'      => $t['f_email'],
				'f_vertrag'    => $t['f_vertrag'],
				'f_mailform'   => $t['f_mailform'],
				'f_felder'     => $t['f_felder'],
				'f_server'     => $t['f_server'],
				'f_server2'    => $t['f_server2'],
				'f_unklar'     => $t['f_unklar'],
				'keine_angabe' => $t['keine_angabe'],
			),
		);
		if ( isset( $t['f_wahl'] ) ) {
			$cfg['texte']['f_wahl']    = $t['f_wahl'];
			$cfg['texte']['f_anderes'] = $t['f_anderes'];
		}
		return '<div class="' . esc_attr( $klasse ) . '" id="ffwb-formular"' . ( $stil ? ' style="' . esc_attr( $stil ) . '"' : '' ) . ' data-ffwb="' . esc_attr( wp_json_encode( $cfg ) ) . '">' . $inhalt . '</div>';
	}

	/**
	 * Fehlermeldung bei Serverfehler mit Mail-Link.
	 *
	 * @param string $schluessel Text: f_server (Angaben noch da) oder f_server_neu (nach der Weiterleitung).
	 * @return string
	 */
	protected static function server_fehler_html( $schluessel = 'f_server' ) {
		$pf = (string) FFWB_Settings::get( 'postfach' );
		return '<p>' . esc_html( FFWB_Texte::t( $schluessel ) ) . ' <a href="mailto:' . esc_attr( $pf ) . '">' . esc_html( $pf ) . '</a>. ' . esc_html( FFWB_Texte::t( 'f_server2' ) ) . '</p>';
	}

	/**
	 * Meldung bei einer Flut von derselben Verbindung, mit Mail-Link.
	 *
	 * @return string
	 */
	public static function flut_html() {
		$pf = (string) FFWB_Settings::get( 'postfach' );
		return '<p>' . esc_html( FFWB_Texte::t( 'f_flut' ) ) . ' <a href="mailto:' . esc_attr( $pf ) . '">' . esc_html( $pf ) . '</a>. ' . esc_html( FFWB_Texte::t( 'f_server2' ) ) . '</p>';
	}

	/**
	 * Danke-Meldung.
	 *
	 * @param string $email    Adresse oder leer.
	 * @param bool   $gesendet Ging die Bestätigung automatisch raus.
	 * @return string
	 */
	public static function danke_html( $email, $gesendet = true ) {
		return '<div class="ffwb-danke" id="ffwb-danke" role="status" tabindex="-1">' . wp_kses_post( FFWB_Texte::danke( $email, $gesendet ) ) . '</div>';
	}

	/**
	 * Ein Eingabefeld.
	 *
	 * @param string $p      Präfix der IDs.
	 * @param string $name   Feld.
	 * @param array  $o      label, typ, wert, hilfe, fehler, pflicht, auto, platzhalter, max.
	 * @return string
	 */
	protected static function feld( $p, $name, $o ) {
		$id     = $p . '-' . $name;
		$besch  = array();
		$hilfe  = '';
		$fehler = '';
		if ( ! empty( $o['hilfe'] ) ) {
			$hilfe   = '<p class="ffwb-hilfe" id="' . esc_attr( $id ) . '-hilfe">' . esc_html( $o['hilfe'] ) . '</p>';
			$besch[] = $id . '-hilfe';
		}
		if ( ! empty( $o['fehler'] ) ) {
			$fehler  = '<p class="ffwb-feldfehler" id="' . esc_attr( $id ) . '-fehler">' . esc_html( $o['fehler'] ) . '</p>';
			$besch[] = $id . '-fehler';
		}
		$attr = ' id="' . esc_attr( $id ) . '" name="ffwb_' . esc_attr( $name ) . '" type="' . esc_attr( $o['typ'] ) . '" value="' . esc_attr( $o['wert'] ) . '" maxlength="' . (int) $o['max'] . '"';
		if ( ! empty( $o['auto'] ) ) {
			$attr .= ' autocomplete="' . esc_attr( $o['auto'] ) . '"';
		}
		if ( ! empty( $o['platzhalter'] ) ) {
			$attr .= ' placeholder="' . esc_attr( $o['platzhalter'] ) . '"';
		}
		if ( ! empty( $o['pflicht'] ) ) {
			$attr .= ' aria-required="true"';
		}
		if ( $besch ) {
			$attr .= ' aria-describedby="' . esc_attr( implode( ' ', $besch ) ) . '"';
		}
		if ( ! empty( $o['fehler'] ) ) {
			$attr .= ' aria-invalid="true"';
		}
		return '<div class="ffwb-feld' . ( ! empty( $o['fehler'] ) ? ' ffwb-feld--fehler' : '' ) . '">'
			. '<label class="ffwb-label" for="' . esc_attr( $id ) . '">' . esc_html( $o['label'] ) . '</label>'
			. '<input class="ffwb-eingabe"' . $attr . '>'
			. $hilfe . $fehler . '</div>';
	}

	/**
	 * Vertrags-Auswahl mit „Anderes“ und Freitextfeld. Ohne JavaScript sind beide Felder sichtbar,
	 * mit Skript erscheint der Freitext erst bei „Anderes“.
	 *
	 * @param string $p      Präfix.
	 * @param array  $w      Werte.
	 * @param string $fehler Fehlermeldung oder leer.
	 * @param array  $q      Rohdaten.
	 * @return string
	 */
	protected static function vertrag_auswahl( $p, $w, $fehler, $q ) {
		$t    = FFWB_Texte::formular();
		$link = '';
		if ( isset( $q['ffwb_wahl'] ) ) {
			// Schritt 1 mit Fehlern zurück: genau das zeigen, was die Person eingegeben hat.
			$wahl = self::wahl( $q );
			$text = isset( $q['ffwb_vertrag'] ) && is_scalar( $q['ffwb_vertrag'] ) ? trim( sanitize_text_field( (string) $q['ffwb_vertrag'] ) ) : '';
		} else {
			list( $wahl, $text ) = FFWB_Angebote::zerlegen( $w['vertrag'] );
			if ( '' === $wahl ) {
				$link = FFWB_Angebote::vorauswahl();
				$wahl = $link;
			}
		}
		if ( '' !== $link && ! defined( 'DONOTCACHEPAGE' ) ) {
			// Die Vorauswahl gilt nur für diesen Link, nicht für andere Besucher*innen.
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard-Konstante der Cache-Plugins.
		}
		$am_text = '' !== $fehler && FFWB_Angebote::ANDERES === $wahl;
		$id      = $p . '-wahl';
		$besch   = $id . '-hilfe' . ( '' !== $fehler && ! $am_text ? ' ' . $id . '-fehler' : '' );
		$out     = '<div class="ffwb-feld' . ( '' !== $fehler && ! $am_text ? ' ffwb-feld--fehler' : '' ) . '">'
			. '<label class="ffwb-label" for="' . esc_attr( $id ) . '">' . esc_html( $t['l_vertrag'] ) . '</label>'
			. '<select class="ffwb-eingabe ffwb-auswahl" id="' . esc_attr( $id ) . '" name="ffwb_wahl" aria-required="true" aria-describedby="' . esc_attr( $besch ) . '"'
			. ( '' !== $fehler && ! $am_text ? ' aria-invalid="true"' : '' )
			. ( '' !== $link ? ' data-ffwb-link="1"' : '' ) . '>';
		$punkte  = array( '' => $t['o_leer'] ) + FFWB_Angebote::liste() + array( FFWB_Angebote::ANDERES => $t['o_anderes'] );
		foreach ( $punkte as $k => $name ) {
			$out .= '<option value="' . esc_attr( (string) $k ) . '"' . selected( (string) $k, $wahl, false ) . '>' . esc_html( $name ) . '</option>';
		}
		$out .= '</select><p class="ffwb-hilfe" id="' . esc_attr( $id ) . '-hilfe">' . esc_html( $t['h_wahl'] ) . '</p>'
			. ( '' !== $fehler && ! $am_text ? '<p class="ffwb-feldfehler" id="' . esc_attr( $id ) . '-fehler">' . esc_html( $fehler ) . '</p>' : '' )
			. '</div>';
		$out .= '<div class="ffwb-anderes">' . self::feld(
			$p,
			'vertrag',
			array(
				'label'       => $t['l_anderes'],
				'typ'         => 'text',
				'wert'        => $text,
				'hilfe'       => $t['h_anderes'],
				'fehler'      => $am_text ? $fehler : '',
				'platzhalter' => $t['p_vertrag'],
				'max'         => 100,
			)
		) . '</div>';
		return $out;
	}

	/**
	 * Unsichtbares Fallenfeld und signierter Zeitstempel.
	 *
	 * @param string $p  Präfix.
	 * @param array  $q  Rohdaten (Zeitstempel aus Schritt 1 übernehmen).
	 * @return string
	 */
	protected static function schutzfelder( $p, $q ) {
		// Zeitstempel aus Schritt 1 nur mit gültiger Signatur übernehmen, sonst neu setzen und neu signieren.
		$ts = self::ts_gueltig( $q );
		$ts = '' !== $ts ? $ts : (string) FFWB_Kern::now();
		return '<div class="ffwb-falle" aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden;">'
			. '<label for="' . esc_attr( $p ) . '-zusatz">Bitte leer lassen</label>'
			. '<input type="text" id="' . esc_attr( $p ) . '-zusatz" name="' . esc_attr( self::FALLE ) . '" value="" tabindex="-1" autocomplete="off">'
			. '</div>'
			. '<input type="hidden" name="ffwb_ts" value="' . esc_attr( $ts ) . '">'
			. '<input type="hidden" name="ffwb_tsig" value="' . esc_attr( self::signatur( 'ts|' . $ts ) ) . '">';
	}

	/**
	 * Zusammenfassung (Liste).
	 *
	 * @param array $w Werte oder null für leere Vorlage (Skript füllt sie).
	 * @return string
	 */
	protected static function liste_html( $w ) {
		$t   = FFWB_Texte::formular();
		$v   = function ( $k ) use ( $w, $t ) {
			if ( null === $w ) {
				return '';
			}
			if ( 'name' === $k ) {
				return trim( $w['vorname'] . ' ' . $w['nachname'] );
			}
			return '' !== $w[ $k ] ? $w[ $k ] : $t['keine_angabe'];
		};
		$out = '<dl class="ffwb-liste">';
		foreach ( array(
			'name'    => $t['z_name'],
			'email'   => $t['z_email'],
			'vertrag' => $t['z_vertrag'],
			'datum'   => $t['z_datum'],
		) as $k => $label ) {
			$out .= '<dt>' . esc_html( $label ) . '</dt><dd data-ffwb-feld="' . esc_attr( $k ) . '">' . esc_html( $v( $k ) ) . '</dd>';
		}
		return $out . '</dl>';
	}

	/**
	 * Schritt 1 (mit Vorlage für Schritt 2, die das Skript nutzt).
	 *
	 * @param string $p      Präfix.
	 * @param array  $w      Werte.
	 * @param array  $fehler Fehler je Feld.
	 * @param string|bool $server Fehler aus der Weiterleitung: flut, sonst Serverfehler. false: keiner.
	 * @param array       $q      Rohdaten.
	 * @return string
	 */
	protected static function schritt1_html( $p, $w, $fehler, $server, $q ) {
		$t      = FFWB_Texte::formular();
		$kasten = '';
		if ( 'flut' === $server ) {
			$kasten = self::flut_html();
		} elseif ( false !== $server ) {
			$kasten = self::server_fehler_html( 'f_server_neu' );
		} elseif ( $fehler ) {
			$kasten = '<p>' . esc_html( $t['f_felder'] ) . '</p>';
		}
		$out  = '<div class="ffwb-fehlerkasten" role="alert" tabindex="-1"' . ( '' === $kasten ? ' hidden' : '' ) . '>' . $kasten . '</div>';
		$out .= '<form class="ffwb-form" method="post" action="' . esc_url( self::seiten_url() ) . '#ffwb-formular" novalidate>';
		$out .= '<div class="ffwb-schritt1" id="' . esc_attr( $p ) . '-schritt1">';
		$out .= '<h2 class="ffwb-schritt-titel">' . esc_html( $t['schritt1'] ) . '</h2>';
		$out .= '<p class="ffwb-hinweis">' . esc_html( $t['hinweis'] ) . '</p>';
		$out .= '<div class="ffwb-namen">';
		$out .= self::feld(
			$p,
			'vorname',
			array(
				'label'   => $t['l_vorname'],
				'typ'     => 'text',
				'wert'    => $w['vorname'],
				'fehler'  => isset( $fehler['vorname'] ) ? $fehler['vorname'] : '',
				'pflicht' => true,
				'auto'    => 'given-name',
				'max'     => 60,
			)
		);
		$out .= self::feld(
			$p,
			'nachname',
			array(
				'label'   => $t['l_nachname'],
				'typ'     => 'text',
				'wert'    => $w['nachname'],
				'fehler'  => isset( $fehler['nachname'] ) ? $fehler['nachname'] : '',
				'pflicht' => true,
				'auto'    => 'family-name',
				'max'     => 60,
			)
		);
		$out .= '</div>';
		$out .= self::feld(
			$p,
			'email',
			array(
				'label'   => $t['l_email'],
				'typ'     => 'email',
				'wert'    => $w['email'],
				'hilfe'   => $t['h_email'],
				'fehler'  => isset( $fehler['email'] ) ? $fehler['email'] : '',
				'pflicht' => true,
				'auto'    => 'email',
				'max'     => 120,
			)
		);
		if ( FFWB_Angebote::liste() ) {
			$out .= self::vertrag_auswahl( $p, $w, isset( $fehler['vertrag'] ) ? $fehler['vertrag'] : '', $q );
		} else {
			$out .= self::feld(
				$p,
				'vertrag',
				array(
					'label'       => $t['l_vertrag'],
					'typ'         => 'text',
					'wert'        => $w['vertrag'],
					'hilfe'       => $t['h_vertrag'],
					'fehler'      => isset( $fehler['vertrag'] ) ? $fehler['vertrag'] : '',
					'pflicht'     => true,
					'platzhalter' => $t['p_vertrag'],
					'max'         => 100,
				)
			);
		}
		$out .= self::feld(
			$p,
			'datum',
			array(
				'label'       => $t['l_datum'],
				'typ'         => 'text',
				'wert'        => $w['datum'],
				'hilfe'       => $t['h_datum'],
				'platzhalter' => $t['p_datum'],
				'max'         => 30,
			)
		);
		$out .= self::schutzfelder( $p, $q );
		$out .= '<input type="hidden" name="ffwb_schritt" value="1">';
		$out .= '<div class="ffwb-knoepfe"><button type="submit" class="ffwb-knopf ffwb-weiter">' . esc_html( $t['weiter'] ) . '</button></div>';
		$out .= '</div>';

		// Vorlage für Schritt 2 im Browser. Ohne Skript bleibt sie verborgen.
		$out .= '<div class="ffwb-schritt2" id="' . esc_attr( $p ) . '-schritt2" role="region" aria-labelledby="' . esc_attr( $p ) . '-s2titel" tabindex="-1" hidden>';
		$out .= '<h2 class="ffwb-schritt-titel" id="' . esc_attr( $p ) . '-s2titel">' . esc_html( $t['schritt2'] ) . '</h2>';
		$out .= '<p>' . esc_html( $t['s2_intro'] ) . '</p>';
		$out .= '<p class="ffwb-erklaerung">' . esc_html( $t['erklaerung'] ) . '</p>';
		$out .= self::liste_html( null );
		$out .= '<p>' . esc_html( $t['s2_aendern'] ) . '</p>';
		$out .= '<div class="ffwb-knoepfe"><button type="button" class="ffwb-knopf ffwb-knopf--zweit ffwb-zurueck">' . esc_html( $t['zurueck'] ) . '</button>';
		$out .= '<button type="button" class="ffwb-knopf ffwb-bestaetigen">' . esc_html( $t['bestaetigen'] ) . '</button></div>';
		$out .= '</div>';
		$out .= '</form>';
		return $out;
	}

	/**
	 * Schritt 2 ohne JavaScript: Zusammenfassung, Angaben in versteckten Feldern, Signatur.
	 *
	 * @param string $p Präfix.
	 * @param array  $w Werte.
	 * @param array  $q Rohdaten.
	 * @return string
	 */
	protected static function schritt2_html( $p, $w, $q ) {
		$t    = FFWB_Texte::formular();
		$ts   = self::ts_gueltig( $q );
		$ts   = '' !== $ts ? $ts : (string) FFWB_Kern::now();
		$url  = self::seiten_url();
		$out  = '<form class="ffwb-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$out .= '<div class="ffwb-schritt2" id="' . esc_attr( $p ) . '-schritt2" role="region" aria-labelledby="' . esc_attr( $p ) . '-s2titel" tabindex="-1">';
		$out .= '<h2 class="ffwb-schritt-titel" id="' . esc_attr( $p ) . '-s2titel">' . esc_html( $t['schritt2'] ) . '</h2>';
		$out .= '<p>' . esc_html( $t['s2_intro'] ) . '</p>';
		$out .= '<p class="ffwb-erklaerung">' . esc_html( $t['erklaerung'] ) . '</p>';
		$out .= self::liste_html( $w );
		$out .= '<p>' . esc_html( $t['s2_aendern'] ) . '</p>';
		foreach ( $w as $k => $v ) {
			$out .= '<input type="hidden" name="ffwb_' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		$out .= '<input type="hidden" name="' . esc_attr( self::FALLE ) . '" value="' . esc_attr( self::ist_spam( $q ) ? '1' : '' ) . '">';
		$out .= '<input type="hidden" name="ffwb_ts" value="' . esc_attr( $ts ) . '">';
		$out .= '<input type="hidden" name="ffwb_tsig" value="' . esc_attr( self::signatur( 'ts|' . $ts ) ) . '">';
		$out .= '<input type="hidden" name="ffwb_sig" value="' . esc_attr( self::signatur_angaben( $w, $ts ) ) . '">';
		$out .= '<input type="hidden" name="ffwb_zurueck" value="' . esc_url( $url ) . '">';
		$out .= '<input type="hidden" name="action" value="ffwb_widerruf">';
		$out .= '<div class="ffwb-knoepfe">';
		$out .= '<button type="submit" class="ffwb-knopf ffwb-knopf--zweit" name="ffwb_schritt" value="zurueck" formaction="' . esc_url( $url ) . '#ffwb-formular">' . esc_html( $t['zurueck'] ) . '</button>';
		$out .= '<button type="submit" class="ffwb-knopf" name="ffwb_schritt" value="2">' . esc_html( $t['bestaetigen'] ) . '</button>';
		$out .= '</div></div></form>';
		return $out;
	}
}
