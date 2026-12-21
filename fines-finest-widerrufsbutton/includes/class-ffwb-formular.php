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
 * unsichtbares Fallenfeld, eine Mindestzeit (signierter Zeitstempel) und die Bremse im Kern. Im
 * Spam-Fall stiller Erfolg ohne Mail, Eintrag als Spam markiert, er kommt in den Sammelbericht.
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
	 * Zähler für eindeutige IDs.
	 *
	 * @var int
	 */
	protected static $nr = 0;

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
		return max( 0, (int) apply_filters( 'ffwb_mindestzeit', 3 ) );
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
		return $w;
	}

	/**
	 * Pflichtfelder und E-Mail prüfen.
	 *
	 * @param array $w Werte.
	 * @return array Feld => Meldung.
	 */
	public static function pruefen( $w ) {
		$t = FFWB_Texte::formular();
		$f = array();
		foreach ( array( 'vorname', 'nachname', 'email', 'vertrag' ) as $k ) {
			if ( '' === $w[ $k ] ) {
				$f[ $k ] = $t[ 'f_' . $k ];
			}
		}
		if ( ! isset( $f['email'] ) && ( '' === FFWB_Kern::email( $w['email'] ) || ! preg_match( '/^[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}$/D', $w['email'] ) || false !== strpos( $w['email'], '..' ) ) ) {
			$f['email'] = $t['f_mailform'];
		}
		if ( ! isset( $f['vorname'] ) && '' === FFWB_Kern::name( $w['vorname'] ) ) {
			$f['vorname'] = $t['f_vorname'];
		}
		if ( ! isset( $f['nachname'] ) && '' === FFWB_Kern::name( $w['nachname'] ) ) {
			$f['nachname'] = $t['f_nachname'];
		}
		return $f;
	}

	/**
	 * Spam? Fallenfeld gefüllt, Zeitstempel ungültig oder zu schnell.
	 *
	 * @param array $q Rohdaten.
	 * @return bool
	 */
	public static function ist_spam( $q ) {
		$hp = isset( $q['ffwb_website'] ) && is_scalar( $q['ffwb_website'] ) ? trim( (string) $q['ffwb_website'] ) : '';
		if ( '' !== $hp ) {
			return true;
		}
		$ts  = isset( $q['ffwb_ts'] ) && is_scalar( $q['ffwb_ts'] ) ? (string) $q['ffwb_ts'] : '';
		$sig = isset( $q['ffwb_tsig'] ) && is_scalar( $q['ffwb_tsig'] ) ? (string) $q['ffwb_tsig'] : '';
		if ( ! preg_match( '/^\d{1,12}$/D', $ts ) || ! hash_equals( self::signatur( 'ts|' . $ts ), $sig ) ) {
			return true;
		}
		return ( FFWB_Kern::now() - (int) $ts ) < self::mindestzeit();
	}

	/**
	 * Widerruf annehmen: prüfen, speichern, Kern, Action.
	 *
	 * @param array $q Rohdaten.
	 * @return array ok (bool), fehler (Feld => Meldung), email, id.
	 */
	public static function annehmen( $q ) {
		if ( FFWB_Plugin::still() || 'eigen' !== FFWB_Settings::get( 'formular' ) ) {
			return array(
				'ok'     => false,
				'fehler' => array(),
				'email'  => '',
				'id'     => 0,
			);
		}
		$w      = self::werte( $q );
		$fehler = self::pruefen( $w );
		if ( $fehler ) {
			return array(
				'ok'     => false,
				'fehler' => $fehler,
				'email'  => '',
				'id'     => 0,
			);
		}
		$spam = self::ist_spam( $q );
		$id   = FFWB_Eintraege::anlegen(
			array_merge(
				$w,
				array(
					'status' => $spam ? 'spam' : 'eingang',
					'quelle' => 'eigen',
				)
			)
		);
		$erg  = FFWB_Kern::verarbeiten(
			array(
				'quelle'   => 'eigen',
				'nr'       => $id,
				'vorname'  => $w['vorname'],
				'nachname' => $w['nachname'],
				'email'    => $w['email'],
				'vertrag'  => $w['vertrag'],
				'datum'    => $w['datum'],
				'spam'     => $spam,
			)
		);
		FFWB_Eintraege::ergebnis( $id, $erg['gesendet'], $erg['gebremst'] );
		if ( ! $spam ) {
			$eintrag = $id ? FFWB_Eintraege::holen( $id ) : null;
			if ( ! $eintrag ) {
				$eintrag = array_merge(
					$w,
					array(
						'id'           => 0,
						'quelle'       => 'eigen',
						'bestaetigung' => $erg['gesendet'] ? 1 : 0,
						'gebremst'     => $erg['gebremst'],
					)
				);
			}
			do_action( 'ffwb_nach_widerruf', $eintrag, 'eigen' );
		}
		return array(
			'ok'     => true,
			'fehler' => array(),
			'email'  => $w['email'],
			'id'     => $id,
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
		if ( FFWB_Plugin::still() || 'eigen' !== FFWB_Settings::get( 'formular' ) || empty( $q['ffwb_zwei_schritte'] ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}
		$erg = self::annehmen( is_array( $q ) ? $q : array() );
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
				'danke' => FFWB_Texte::danke( $erg['email'] ),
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
		// aus Schritt 2, Fallenfeld, Mindestzeit, Bremse.
		$q      = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$q      = is_array( $q ) ? $q : array();
		$zurueck = isset( $q['ffwb_zurueck'] ) && is_string( $q['ffwb_zurueck'] ) ? esc_url_raw( $q['ffwb_zurueck'] ) : '';
		$zurueck = wp_validate_redirect( $zurueck, home_url( '/' ) );
		$zurueck = remove_query_arg( array( 'ffwb_ok', 'ffwb_fehler' ), $zurueck );

		$w   = self::werte( $q );
		$ts  = isset( $q['ffwb_ts'] ) && is_scalar( $q['ffwb_ts'] ) ? (string) $q['ffwb_ts'] : '';
		$sig = isset( $q['ffwb_sig'] ) && is_scalar( $q['ffwb_sig'] ) ? (string) $q['ffwb_sig'] : '';
		if ( ! hash_equals( self::signatur_angaben( $w, $ts ), $sig ) ) {
			wp_safe_redirect( add_query_arg( 'ffwb_fehler', '1', $zurueck ) . '#ffwb-formular', 303 );
			exit;
		}
		$erg = self::annehmen( $q );
		if ( ! $erg['ok'] ) {
			wp_safe_redirect( add_query_arg( 'ffwb_fehler', '1', $zurueck ) . '#ffwb-formular', 303 );
			exit;
		}
		$token = strtolower( wp_generate_password( 20, false, false ) );
		set_transient( 'ffwb_danke_' . $token, $erg['email'], 15 * MINUTE_IN_SECONDS );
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
		if ( FFWB_Plugin::still() || 'eigen' !== FFWB_Settings::get( 'formular' ) || ! is_singular() ) {
			return;
		}
		$p = get_post();
		if ( $p && ( has_shortcode( $p->post_content, self::SHORTCODE ) || ( function_exists( 'has_block' ) && has_block( 'fines-finest/widerrufsbutton', $p ) ) || is_page( FFWB_Settings::get( 'seite_slug' ) ) ) ) {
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
		if ( 'fluent' === FFWB_Settings::get( 'formular' ) ) {
			$fid = (int) FFWB_Settings::get( 'formular_id' );
			if ( $fid > 0 && shortcode_exists( 'fluentform' ) ) {
				return do_shortcode( '[fluentform id="' . $fid . '"]' );
			}
			return self::hinweis_redaktion( __( 'Widerrufsbutton: The form is set to Fluent Forms, but Fluent Forms is not active or no form number is set.', 'fines-finest-widerrufsbutton' ) );
		}

		self::assets();
		++self::$nr;
		$p = 'ffwb-' . self::$nr;

		if ( ! FFWB_Install::ready() ) {
			return self::huelle( '<div class="ffwb-fehlerkasten" role="alert">' . self::server_fehler_html() . '</div>' . self::hinweis_redaktion( __( 'Widerrufsbutton: The database table is missing. Open the plugin settings for details.', 'fines-finest-widerrufsbutton' ) ) );
		}

		// Ergebnis nach der Weiterleitung (ohne JavaScript). Der Schlüssel in der Adresse enthält keine Personendaten.
		$ok = isset( $_GET['ffwb_ok'] ) ? sanitize_key( wp_unslash( $_GET['ffwb_ok'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $ok ) {
			$mail = get_transient( 'ffwb_danke_' . $ok );
			return self::huelle( self::danke_html( is_string( $mail ) ? $mail : '' ) );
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
			$fehler = self::pruefen( $w );
			if ( ! $fehler ) {
				return self::huelle( self::schritt2_html( $p, $w, $q ) );
			}
		}
		$server = isset( $_GET['ffwb_fehler'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return self::huelle( self::schritt1_html( $p, $w, $fehler, $server, $q ) );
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
			'postfach' => $c['postfach'],
			'texte'    => array(
				'f_vorname'    => $t['f_vorname'],
				'f_nachname'   => $t['f_nachname'],
				'f_email'      => $t['f_email'],
				'f_vertrag'    => $t['f_vertrag'],
				'f_mailform'   => $t['f_mailform'],
				'f_felder'     => $t['f_felder'],
				'f_server'     => $t['f_server'],
				'f_server2'    => $t['f_server2'],
				'keine_angabe' => $t['keine_angabe'],
			),
		);
		return '<div class="' . esc_attr( $klasse ) . '" id="ffwb-formular"' . ( $stil ? ' style="' . esc_attr( $stil ) . '"' : '' ) . ' data-ffwb="' . esc_attr( wp_json_encode( $cfg ) ) . '">' . $inhalt . '</div>';
	}

	/**
	 * Fehlermeldung bei Serverfehler mit Mail-Link.
	 *
	 * @return string
	 */
	protected static function server_fehler_html() {
		$pf = (string) FFWB_Settings::get( 'postfach' );
		return '<p>' . esc_html( FFWB_Texte::t( 'f_server' ) ) . ' <a href="mailto:' . esc_attr( $pf ) . '">' . esc_html( $pf ) . '</a>. ' . esc_html( FFWB_Texte::t( 'f_server2' ) ) . '</p>';
	}

	/**
	 * Danke-Meldung.
	 *
	 * @param string $email Adresse oder leer.
	 * @return string
	 */
	public static function danke_html( $email ) {
		return '<div class="ffwb-danke" id="ffwb-danke" role="status" tabindex="-1">' . wp_kses_post( FFWB_Texte::danke( $email ) ) . '</div>';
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
	 * Unsichtbares Fallenfeld und signierter Zeitstempel.
	 *
	 * @param string $p  Präfix.
	 * @param array  $q  Rohdaten (Zeitstempel aus Schritt 1 übernehmen).
	 * @return string
	 */
	protected static function schutzfelder( $p, $q ) {
		$ts = isset( $q['ffwb_ts'] ) && is_scalar( $q['ffwb_ts'] ) && preg_match( '/^\d{1,12}$/D', (string) $q['ffwb_ts'] ) ? (string) $q['ffwb_ts'] : (string) FFWB_Kern::now();
		return '<div class="ffwb-falle" aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden;">'
			. '<label for="' . esc_attr( $p ) . '-website">Website</label>'
			. '<input type="text" id="' . esc_attr( $p ) . '-website" name="ffwb_website" value="" tabindex="-1" autocomplete="off">'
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
	 * @param bool   $server Serverfehler aus der Weiterleitung.
	 * @param array  $q      Rohdaten.
	 * @return string
	 */
	protected static function schritt1_html( $p, $w, $fehler, $server, $q ) {
		$t     = FFWB_Texte::formular();
		$kasten = '';
		if ( $server ) {
			$kasten = self::server_fehler_html();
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
		$ts   = isset( $q['ffwb_ts'] ) && is_scalar( $q['ffwb_ts'] ) && preg_match( '/^\d{1,12}$/D', (string) $q['ffwb_ts'] ) ? (string) $q['ffwb_ts'] : (string) FFWB_Kern::now();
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
		$hp   = isset( $q['ffwb_website'] ) && is_scalar( $q['ffwb_website'] ) ? (string) $q['ffwb_website'] : '';
		$out .= '<input type="hidden" name="ffwb_website" value="' . esc_attr( $hp ) . '">';
		$out .= '<input type="hidden" name="ffwb_ts" value="' . esc_attr( $ts ) . '">';
		$out .= '<input type="hidden" name="ffwb_tsig" value="' . esc_attr( isset( $q['ffwb_tsig'] ) && is_scalar( $q['ffwb_tsig'] ) ? (string) $q['ffwb_tsig'] : '' ) . '">';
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
