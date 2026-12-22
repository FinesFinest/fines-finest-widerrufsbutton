<?php
/**
 * Gemeinsamer Kern: Bereinigung, Bremse, Eingangsbestätigung, Warnungen, Sammelbericht.
 *
 * Portiert aus dem Snippet ffw-widerrufsbutton.php (Paket 1.0, geprüft am 21.12.2026). Die Logik ist
 * gleich geblieben, nur Struktur und Präfix sind neu. Beide Wege (eigenes Formular, Fluent Forms)
 * rufen nach einem Eingang verarbeiten() auf.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kernlogik.
 */
class FFWB_Kern {

	/**
	 * Höchstens so viele Notfall-Mails (Widerruf nicht gespeichert) pro Stunde.
	 */
	const NOTFALL_STUNDE = 30;

	/**
	 * Merker: Ein Zähler der Bremse ließ sich in dieser Anfrage gar nicht speichern.
	 *
	 * @var bool
	 */
	protected static $zaehler_fehler = false;

	/**
	 * Jetzt als Zeitstempel. Tests verschieben die Zeit über den Filter ffwb_now.
	 * Nicht über FFWB_Hooks::sicher(): Das braucht selbst die Uhrzeit.
	 *
	 * @return int
	 */
	public static function now() {
		try {
			$jetzt = (int) apply_filters( 'ffwb_now', time() );
		} catch ( \Throwable $t ) {
			$jetzt = 0;
		}
		return $jetzt > 0 ? $jetzt : time();
	}

	/**
	 * Eingangszeit in deutscher Zeit mit MEZ/MESZ (wie ffw_zeit()).
	 *
	 * @param int|null $ts Zeitstempel, sonst jetzt.
	 * @return string
	 */
	public static function zeit( $ts = null ) {
		$ts = null === $ts ? self::now() : (int) $ts;
		$d  = new DateTime( '@' . $ts );
		$d->setTimezone( new DateTimeZone( 'Europe/Berlin' ) );
		return $d->format( 'd.m.Y, H:i:s' ) . ' Uhr (deutsche Zeit, ' . ( '1' === $d->format( 'I' ) ? 'MESZ' : 'MEZ' ) . ')';
	}

	/**
	 * Freitext: Steuerzeichen raus, Links entschärft, gekürzt (wie ffw_clean()).
	 *
	 * @param mixed $v   Wert.
	 * @param int   $max Höchstlänge.
	 * @return string
	 */
	public static function clean( $v, $max ) {
		$v = is_scalar( $v ) ? (string) $v : '';
		$v = wp_strip_all_tags( wp_check_invalid_utf8( $v, true ) );
		$v = (string) preg_replace( '/[\p{C}\x{2028}\x{2029}]+/u', ' ', $v );
		$v = (string) preg_replace( '~[:/@\\\\]+~u', ' ', $v );
		$v = (string) preg_replace( '/(?<=[\p{L}\p{N}])\.(?=[\p{L}\p{N}])/u', ' ', $v );
		$v = trim( (string) preg_replace( '/\s+/u', ' ', $v ) );
		return mb_substr( $v, 0, $max );
	}

	/**
	 * sanitize_text_field() macht aus einem einzelnen „<“ die Zeichenfolge „&lt;“. Zurück zum Zeichen,
	 * bevor gefiltert wird. Sonst bliebe „&lt“ im Text stehen. Die Filter danach nehmen < und > heraus.
	 *
	 * @param string $v Wert.
	 * @return string
	 */
	protected static function zeichen( $v ) {
		return wp_specialchars_decode( $v, ENT_QUOTES );
	}

	/**
	 * Namen: nur Buchstaben, Leerzeichen, Bindestrich, Apostroph, Punkt am Wortende (wie ffw_name()).
	 *
	 * @param mixed $v Wert.
	 * @return string
	 */
	public static function name( $v ) {
		$v = is_scalar( $v ) ? self::zeichen( wp_check_invalid_utf8( (string) $v, true ) ) : '';
		$v = (string) preg_replace( '/[^\p{L}\p{M} .\'\x{2019}-]/u', '', $v );
		$v = (string) preg_replace( '/\.(?=\S)/u', ' ', $v );
		$w = preg_split( '/\s+/u', trim( $v ), -1, PREG_SPLIT_NO_EMPTY );
		return mb_substr( implode( ' ', array_slice( (array) $w, 0, 8 ) ), 0, 50 );
	}

	/**
	 * Vertrag und Datum: wenige Zeichen, Punkte nur zwischen Ziffern, keine IP-Adressen (wie ffw_frei()).
	 *
	 * @param mixed $v   Wert.
	 * @param int   $max Höchstlänge.
	 * @return string
	 */
	public static function frei( $v, $max ) {
		$v = is_scalar( $v ) ? self::zeichen( wp_check_invalid_utf8( (string) $v, true ) ) : '';
		if ( class_exists( 'Normalizer' ) ) {
			$n = Normalizer::normalize( $v, Normalizer::FORM_KC );
			if ( is_string( $n ) ) {
				$v = $n;
			}
		}
		$v = (string) preg_replace( '/\[\.\]|[\x{3002}\x{FF0E}\x{FF61}\x{2024}\x{2027}\x{00B7}\x{2219}]/u', ' ', $v );
		$v = (string) preg_replace( '/(?<!\d)\.|\.(?!\d)/u', ' ', $v );
		$v = (string) preg_replace( '/[^\p{L}\p{M}\p{N} .#&+,()!?\'\x{2019}\/-]/u', ' ', $v );
		$v = (string) preg_replace( '~/{2,}~', ' ', $v );
		$v = (string) preg_replace_callback(
			'/\d+(?:\.\d+){3,}/',
			function ( $m ) {
				return str_replace( '.', ' ', $m[0] );
			},
			$v
		);
		$v = trim( (string) preg_replace( '/\s+/u', ' ', $v ) );
		return mb_substr( $v, 0, $max );
	}

	/**
	 * Datum (freiwillig).
	 *
	 * @param mixed $v Wert.
	 * @return string
	 */
	public static function datum( $v ) {
		return self::frei( $v, 20 );
	}

	/**
	 * Gültige E-Mail-Adresse oder leer (wie im Snippet: is_email und unverändert durch sanitize_email).
	 *
	 * @param mixed $roh Eingabe.
	 * @return string
	 */
	public static function email( $roh ) {
		$roh = is_scalar( $roh ) ? trim( (string) $roh ) : '';
		return ( '' !== $roh && mb_strlen( $roh ) <= 190 && is_email( $roh ) && sanitize_email( $roh ) === $roh ) ? $roh : '';
	}

	/**
	 * Echte Besucher-IP? Leer, privat oder reserviert (Website hinter Proxy) = keine IP-Stufe.
	 *
	 * @return bool
	 */
	public static function ip_echt() {
		$ip = self::ip();
		return '' !== $ip && false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Adresse der Verbindung. Standard ist REMOTE_ADDR. Steht die Website hinter einem Proxy, dem du
	 * vertraust, kann der Filter ffwb_client_ip die echte Adresse liefern. Ungültige Werte zählen nicht.
	 *
	 * @return string
	 */
	public static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$f  = FFWB_Hooks::sicher( 'ffwb_client_ip', fn() => apply_filters( 'ffwb_client_ip', $ip ), $ip );
		if ( is_string( $f ) && false !== filter_var( trim( $f ), FILTER_VALIDATE_IP ) ) {
			$ip = trim( $f );
		}
		return $ip;
	}

	/**
	 * Schlüssel der Verbindung. IPv6 auf /64 gekürzt, IPv4-in-IPv6 als IPv4.
	 *
	 * @return string
	 */
	public static function ip_schluessel() {
		$ip = self::ip();
		if ( false !== strpos( $ip, ':' ) ) {
			$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false !== $bin && 16 === strlen( $bin ) ) {
				$ip = ( str_repeat( "\0", 10 ) . "\xff\xff" === substr( $bin, 0, 12 ) ) ? inet_ntop( substr( $bin, 12 ) ) : bin2hex( substr( $bin, 0, 8 ) ) . '::/64';
			}
		}
		return $ip;
	}

	/**
	 * Empfänger zusammenführen: Teil ab „+“ weg, bei Gmail Punkte weg.
	 *
	 * @param string $mail Adresse.
	 * @return string
	 */
	public static function adress_schluessel( $mail ) {
		$mail = strtolower( $mail );
		$at   = strrpos( $mail, '@' );
		if ( false === $at ) {
			return $mail;
		}
		$lok = substr( $mail, 0, $at );
		$dom = substr( $mail, $at + 1 );
		$lok = preg_replace( '/\+.*$/', '', $lok );
		if ( in_array( $dom, array( 'gmail.com', 'googlemail.com' ), true ) ) {
			$lok = str_replace( '.', '', $lok );
			$dom = 'gmail.com';
		}
		return $lok . '@' . $dom;
	}

	/**
	 * Zähler für die Bremse. true = Grenze überschritten. Die Laufzeit wird nicht verlängert.
	 *
	 * @param string $schluessel Schlüssel.
	 * @param int    $max        Grenze.
	 * @param int    $sekunden   Zeitfenster.
	 * @return bool
	 */
	public static function bremse( $schluessel, $max, $sekunden ) {
		return self::zaehlen( $schluessel, $sekunden ) > $max;
	}

	/**
	 * Zähler in einer eigenen Optionszeile „n|bis“, ohne Autoload. Die Datenbank zählt in einem
	 * Schritt hoch (INSERT … ON DUPLICATE KEY UPDATE). So gehen auch bei gleichzeitigen Anfragen
	 * keine Zählungen verloren. Ist das Zeitfenster abgelaufen, beginnt der Zähler neu bei 1.
	 *
	 * Den eigenen Stand liefert dieselbe Abfrage: Legt sie die Zeile neu an, ist er 1. Ändert sie
	 * eine bestehende Zeile, merkt sich die Datenbank den neuen Stand über LAST_INSERT_ID(). So
	 * bekommt jede von zwei gleichzeitigen Anfragen einen eigenen Stand.
	 *
	 * @param string $schluessel Schlüssel.
	 * @param int    $sekunden   Zeitfenster.
	 * @return int Stand nach dem Hochzählen.
	 */
	public static function zaehlen( $schluessel, $sekunden ) {
		global $wpdb;
		$hash     = substr( wp_hash( $schluessel ), 0, 24 );
		$k        = 'ffwb_rl_' . $hash;
		$jetzt    = self::now();
		$sekunden = max( 1, (int) $sekunden );
		$bis      = $jetzt + $sekunden;
		$zeilen   = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')
				ON DUPLICATE KEY UPDATE option_value = IF( CAST( SUBSTRING_INDEX( option_value, '|', -1 ) AS UNSIGNED ) <= %d,
				CONCAT( LAST_INSERT_ID( 1 ), '|', %d ),
				CONCAT( LAST_INSERT_ID( CAST( SUBSTRING_INDEX( option_value, '|', 1 ) AS UNSIGNED ) + 1 ), '|', SUBSTRING_INDEX( option_value, '|', -1 ) ) )",
				$k,
				'1|' . $bis,
				$jetzt,
				$bis
			)
		);
		if ( '' !== $wpdb->last_error || false === $zeilen ) {
			// Datenbankfehler: nicht offen lassen, sondern über einen Transient weiterzählen.
			return self::zaehlen_ersatz( $hash, $sekunden );
		}
		if ( 1 === (int) $zeilen ) {
			return 1;
		}
		// Geänderte Zeile: insert_id ist der Wert aus LAST_INSERT_ID( … ) derselben Abfrage.
		$n = (int) $wpdb->insert_id;
		if ( $n < 1 ) {
			return self::zaehlen_ersatz( $hash, $sekunden );
		}
		return $n;
	}

	/**
	 * Ersatz für zaehlen() bei einem Datenbankfehler: Zähler im Transient. Nicht ganz genau bei
	 * gleichzeitigen Anfragen, aber die Bremse bleibt wirksam. Merkt sich den Fehler für den Status.
	 *
	 * @param string $hash     Gekürzter Schlüssel.
	 * @param int    $sekunden Zeitfenster.
	 * @return int Stand nach dem Hochzählen.
	 */
	protected static function zaehlen_ersatz( $hash, $sekunden ) {
		$jetzt = self::now();
		$k     = 'ffwb_rlt_' . $hash;
		$v     = get_transient( $k );
		if ( is_array( $v ) && isset( $v['n'], $v['bis'] ) && (int) $v['bis'] > $jetzt ) {
			$v['n'] = (int) $v['n'] + 1;
		} else {
			$v = array(
				'n'   => 1,
				'bis' => $jetzt + $sekunden,
			);
		}
		set_transient( $k, $v, max( 1, (int) $v['bis'] - $jetzt ) );
		// Zurücklesen: Ließ sich auch der Transient nicht speichern, zählt die Bremse nicht mehr
		// verlässlich. Dann geht keine automatische Eingangsbestätigung raus (siehe verarbeiten()).
		$zurueck = get_transient( $k );
		if ( ! is_array( $zurueck ) || ! isset( $zurueck['n'] ) || (int) $zurueck['n'] !== (int) $v['n'] ) {
			self::$zaehler_fehler = true;
		}
		self::hinweis_merken( 'ffwb_hinweis_bremse_db' );
		return (int) $v['n'];
	}

	/**
	 * Ließ sich in dieser Anfrage ein Zähler der Bremse gar nicht speichern?
	 *
	 * @param bool $zuruecksetzen Merker danach löschen (vor einem neuen Eingang).
	 * @return bool
	 */
	public static function zaehler_fehler( $zuruecksetzen = false ) {
		$f = self::$zaehler_fehler;
		if ( $zuruecksetzen ) {
			self::$zaehler_fehler = false;
		}
		return $f;
	}

	/**
	 * Hinweis für den Status-Reiter merken (Zeitpunkt). Schreibt höchstens einmal pro Stunde.
	 *
	 * @param string $name Name der Option.
	 * @param int    $nr   Eintragsnummer für den Hinweistext (Option „$name_nr“), 0 = keine.
	 */
	public static function hinweis_merken( $name, $nr = 0 ) {
		$alt = (int) get_option( $name, 0 );
		if ( self::now() - $alt > HOUR_IN_SECONDS ) {
			update_option( $name, self::now(), false );
			if ( (int) $nr > 0 ) {
				update_option( $name . '_nr', (int) $nr, false );
			}
		}
	}

	/**
	 * Hinweis aus den letzten 30 Tagen? Ältere Hinweise werden gelöscht.
	 *
	 * @param string $name Name der Option.
	 * @return int Zeitpunkt oder 0.
	 */
	public static function hinweis( $name ) {
		$t = (int) get_option( $name, 0 );
		if ( $t && self::now() - $t > 30 * DAY_IN_SECONDS ) {
			delete_option( $name );
			delete_option( $name . '_nr' );
			return 0;
		}
		return $t;
	}

	/**
	 * Läuft die Website hinter einem Proxy oder CDN? Nur die Einstellung „hinter_proxy“ oder der
	 * Filter ffwb_hinter_proxy entscheiden. Kopfzeilen der Anfrage zählen hier nicht, die kann
	 * jede*r mitschicken.
	 *
	 * @return bool
	 */
	public static function hinter_proxy() {
		$an = ! empty( FFWB_Settings::get( 'hinter_proxy' ) );
		return (bool) FFWB_Hooks::sicher( 'ffwb_hinter_proxy', fn() => apply_filters( 'ffwb_hinter_proxy', $an ), $an );
	}

	/**
	 * Hat die aktuelle Anfrage Kopfzeilen eines Proxys (Cloudflare, Load Balancer)? Nur für einen
	 * Hinweis im Status-Reiter, geprüft beim Aufruf des Reiters selbst. Keine Entscheidung im Formular.
	 *
	 * @return bool
	 */
	public static function proxy_kopfzeilen() {
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ) as $h ) {
			if ( isset( $_SERVER[ $h ] ) && '' !== trim( sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Abgelaufene Zähler der Bremse löschen.
	 */
	public static function zaehler_aufraeumen() {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST( SUBSTRING_INDEX( option_value, '|', -1 ) AS UNSIGNED ) < %d",
				$wpdb->esc_like( 'ffwb_rl_' ) . '%',
				self::now()
			)
		);
	}

	/**
	 * Flut von einer Verbindung: mindestens dreimal so viele Widerrufe wie die Bremse für eine
	 * Verbindung erlaubt. Solche Anfragen speichert das Formular gar nicht mehr.
	 *
	 * @return bool
	 */
	public static function flut() {
		return 'sperre' === self::flut_stufe();
	}

	/**
	 * Flut prüfen und zählen. Ergebnis: leer (alles gut), „sperre“ (nichts speichern) oder „hand“.
	 * „hand“ gilt nur, wenn die Website laut Einstellung hinter einem Proxy läuft (hinter_proxy()):
	 * Dort teilen sich viele Besucher*innen eine Adresse. Der Widerruf wird gespeichert, die
	 * Bestätigung kommt von Hand. Ab dem 20-Fachen der Grenze je Verbindung gilt auch dort „sperre“.
	 *
	 * @return string
	 */
	public static function flut_stufe() {
		if ( ! self::ip_echt() ) {
			return '';
		}
		$b   = FFWB_Settings::get( 'bremse' );
		$ipk = self::ip_schluessel();
		$h   = self::zaehlen( 'flut|' . $ipk, HOUR_IN_SECONDS );
		$t   = self::zaehlen( 'fluttag|' . $ipk, DAY_IN_SECONDS );
		if ( $h <= 3 * (int) $b['ip_stunde'] && $t <= 3 * (int) $b['ip_tag'] ) {
			return '';
		}
		if ( ! self::hinter_proxy() ) {
			return 'sperre';
		}
		// Harte Obergrenze auch hinter einem Proxy.
		return ( $h > 20 * (int) $b['ip_stunde'] || $t > 20 * (int) $b['ip_tag'] ) ? 'sperre' : 'hand';
	}

	/**
	 * Test-Schalter: Adresse für eine zusätzliche Blindkopie, gültig höchstens zwei Stunden.
	 * Ein Schalter mit längerer oder fehlender Laufzeit wird gelöscht.
	 *
	 * @return string Adresse oder leer.
	 */
	public static function test_adresse() {
		$t = get_option( 'ffwb_test', array() );
		if ( ! is_array( $t ) || empty( $t['adresse'] ) ) {
			return '';
		}
		$bis   = isset( $t['bis'] ) ? (int) $t['bis'] : 0;
		$jetzt = self::now();
		if ( $bis <= $jetzt || $bis > $jetzt + 2 * HOUR_IN_SECONDS + 60 ) {
			delete_option( 'ffwb_test' );
			return '';
		}
		$a = (string) $t['adresse'];
		return ( is_email( $a ) && sanitize_email( $a ) === $a ) ? $a : '';
	}

	/**
	 * Test-Schalter setzen (höchstens zwei Stunden) oder ausschalten.
	 *
	 * @param string $adresse  Adresse, leer = aus.
	 * @param int    $sekunden Laufzeit.
	 * @return bool Ob der Schalter jetzt an ist.
	 */
	public static function test_setzen( $adresse, $sekunden = 7200 ) {
		$adresse  = trim( (string) $adresse );
		$sekunden = min( 2 * HOUR_IN_SECONDS, max( 60, (int) $sekunden ) );
		if ( '' === $adresse || ! is_email( $adresse ) || sanitize_email( $adresse ) !== $adresse ) {
			delete_option( 'ffwb_test' );
			return false;
		}
		update_option(
			'ffwb_test',
			array(
				'adresse' => $adresse,
				'bis'     => self::now() + $sekunden,
			),
			false
		);
		return true;
	}

	/**
	 * Empfänger aller Warnungen: Postfach, solange nicht eingerichtet die Admin-Adresse.
	 *
	 * @return string
	 */
	public static function warn_an() {
		$pf = (string) FFWB_Settings::get( 'postfach' );
		return ( FFWB_Settings::eingerichtet() && '' !== $pf ) ? $pf : (string) get_option( 'admin_email' );
	}

	/**
	 * Einzelwarnung. Ist das Stundenbudget voll, kommt der Eintrag in den Sammelbericht.
	 *
	 * @param array  $w      betreff, text.
	 * @param int    $nr     Eintragsnummer.
	 * @param string $quelle eigen oder fluent.
	 */
	public static function warnung( $w, $nr, $quelle ) {
		try {
			$b = FFWB_Settings::get( 'bremse' );
			if ( self::bremse( 'warnung|stunde', $b['warnungen_stunde'], HOUR_IN_SECONDS ) ) {
				self::offen_merken( $nr, $quelle, 'Warnung gebremst' );
				return;
			}
			if ( ! wp_mail( self::warn_an(), $w['betreff'], $w['text'], array( 'Content-Type: text/plain; charset=UTF-8' ) ) ) {
				self::log( 'Warnmail nicht verschickt: ' . $w['betreff'] );
				self::offen_merken( $nr, $quelle, 'Warnmail fehlgeschlagen' );
			}
		} catch ( \Throwable $t ) {
			self::log( 'Warnung nicht verschickt: ' . $w['betreff'] . ' / ' . $t->getMessage() );
			self::offen_merken( $nr, $quelle, 'Warnmail fehlgeschlagen' );
		}
	}

	/**
	 * Eintrag für den Sammelbericht merken. Der Bericht geht spätestens nach einer Stunde raus.
	 *
	 * @param int    $nr     Eintragsnummer.
	 * @param string $quelle eigen oder fluent.
	 * @param string $grund  Grund.
	 */
	public static function offen_merken( $nr, $quelle, $grund ) {
		$liste = get_option( 'ffwb_offen', array() );
		if ( ! is_array( $liste ) ) {
			$liste = array();
		}
		if ( count( $liste ) < 500 ) {
			$liste[] = array(
				'e' => (int) $nr,
				'q' => 'fluent' === $quelle ? 'fluent' : 'eigen',
				'z' => self::now(),
				'g' => (string) $grund,
			);
		} else {
			// Mehr als 500 offen: die Liste wächst nicht weiter, der Bericht nennt aber die Zahl der übrigen.
			update_option( 'ffwb_offen_mehr', (int) get_option( 'ffwb_offen_mehr', 0 ) + 1, false );
		}
		update_option( 'ffwb_offen', $liste, false );
		if ( ! wp_next_scheduled( 'ffwb_sammelbericht' ) ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'ffwb_sammelbericht' );
		}
	}

	/**
	 * Sammelbericht senden. Die Liste wird erst nach erfolgreichem Versand geleert.
	 */
	public static function sammelbericht_senden() {
		if ( FFWB_Plugin::still() ) {
			return;
		}
		$liste = get_option( 'ffwb_offen', array() );
		if ( ! is_array( $liste ) || ! $liste ) {
			return;
		}
		$zeilen = array();
		$fluent = false;
		$eigen  = false;
		$tz     = new DateTimeZone( 'Europe/Berlin' );
		foreach ( $liste as $x ) {
			$q = isset( $x['q'] ) && 'fluent' === $x['q'] ? 'fluent' : 'eigen';
			if ( 'fluent' === $q ) {
				$fluent = true;
			} else {
				$eigen = true;
			}
			$zeilen[] = '- ' . ( 'fluent' === $q ? 'Fluent-Eintrag' : 'Eintrag' ) . ' #' . (int) ( isset( $x['e'] ) ? $x['e'] : 0 ) . ', ' . wp_date( 'd.m.Y H:i', (int) ( isset( $x['z'] ) ? $x['z'] : 0 ), $tz ) . ' Uhr: ' . ( isset( $x['g'] ) ? $x['g'] : '' );
		}
		$m  = FFWB_Texte::sammelbericht( $zeilen, $fluent, $eigen, (int) get_option( 'ffwb_offen_mehr', 0 ) );
		$ok = false;
		try {
			$ok = wp_mail( self::warn_an(), $m['betreff'], $m['text'], array( 'Content-Type: text/plain; charset=UTF-8' ) );
		} catch ( \Throwable $t ) {
			$ok = false;
		}
		if ( $ok ) {
			delete_option( 'ffwb_offen' );
			delete_option( 'ffwb_offen_mehr' );
			update_option( 'ffwb_sammelbericht_zuletzt', self::now(), false );
		} elseif ( ! wp_next_scheduled( 'ffwb_sammelbericht' ) ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'ffwb_sammelbericht' );
		}
	}

	/**
	 * Verarbeitet einen Eingang: Bremse, Eingangsbestätigung, ffwb_last, Warnung oder Sammelbericht.
	 *
	 * @param array $e quelle (eigen|fluent), nr (Eintragsnummer), vorname, nachname, email (roh),
	 *                 vertrag (roh), datum (roh), spam (bool), pruefen (bool: Bestätigung von Hand).
	 * @return array gesendet (bool), gebremst (Stufe), spam (bool), zeit, daten, notfall (null bei
	 *               gespeichertem Eintrag, sonst ob die Notfall-Mail rausging).
	 */
	public static function verarbeiten( $e ) {
		$quelle = isset( $e['quelle'] ) && 'fluent' === $e['quelle'] ? 'fluent' : 'eigen';
		$nr     = isset( $e['nr'] ) ? (int) $e['nr'] : 0;
		$zeit   = '';
		$stufe  = '';
		$spam   = ! empty( $e['spam'] );
		$ok      = false;
		$notfall = null;
		$roh     = '';
		$d       = array(
			'name'    => '',
			'email'   => '',
			'vertrag' => '',
			'datum'   => '',
			'zeit'    => '',
		);

		// Liegt ein Sammelbericht seit über einer Stunde, ohne dass WP-Cron lief: jetzt nachschieben.
		$liste = get_option( 'ffwb_offen', array() );
		if ( is_array( $liste ) && $liste && ( self::now() - (int) ( isset( $liste[0]['z'] ) ? $liste[0]['z'] : self::now() ) ) > HOUR_IN_SECONDS ) {
			self::sammelbericht_senden();
		}

		try {
			$zeit = self::zeit();
			$roh  = isset( $e['email'] ) && is_scalar( $e['email'] ) ? trim( (string) $e['email'] ) : '';
			$mail = self::email( $roh );
			$d    = array(
				'name'    => trim( self::name( isset( $e['vorname'] ) ? $e['vorname'] : '' ) . ' ' . self::name( isset( $e['nachname'] ) ? $e['nachname'] : '' ) ),
				'email'   => $mail,
				'vertrag' => FFWB_Angebote::bereinigen( isset( $e['vertrag'] ) ? $e['vertrag'] : '' ),
				'datum'   => self::datum( isset( $e['datum'] ) ? $e['datum'] : '' ),
				'zeit'    => $zeit,
			);

			// Bremse stufenweise: Wer schon an einer Stufe hängt, verbraucht die nächsten Zähler nicht.
			$b   = FFWB_Settings::get( 'bremse' );
			$ipk = self::ip_schluessel();
			if ( self::ip_echt() && ( self::bremse( 'ip|' . $ipk, $b['ip_stunde'], HOUR_IN_SECONDS ) || self::bremse( 'iptag|' . $ipk, $b['ip_tag'], DAY_IN_SECONDS ) ) ) {
				$stufe = 'ip';
			} elseif ( $mail && self::bremse( 'an|' . self::adress_schluessel( $mail ), $b['adresse_tag'], DAY_IN_SECONDS ) ) {
				$stufe = 'adresse';
			} elseif ( $mail && ! $spam && ( self::bremse( 'gesamt|stunde', $b['gesamt_stunde'], HOUR_IN_SECONDS ) || self::bremse( 'gesamt|tag', $b['gesamt_tag'], DAY_IN_SECONDS ) ) ) {
				$stufe = 'gesamt';
			}
			// Zu schnell abgeschickt oder ohne gültigen Zeitstempel: kein Spam, aber die Bestätigung kommt von Hand.
			if ( '' === $stufe && ! $spam && ! empty( $e['pruefen'] ) ) {
				$stufe = 'zeit';
			}
			// Die Bremse konnte gar nicht zählen (Datenbank und Transient fehlgeschlagen): keine
			// automatische Bestätigung, sie kommt von Hand.
			if ( '' === $stufe && ! $spam && self::zaehler_fehler() ) {
				$stufe = 'zaehler';
			}
			$zu_viel = ( '' !== $stufe );
			$pf      = (string) FFWB_Settings::get( 'postfach' );
			$kopien  = $pf ? array( $pf ) : array();
			$test    = self::test_adresse();
			if ( '' !== $test ) {
				$kopien[] = $test;
			}
			$bereit = FFWB_Settings::eingerichtet();
			if ( $mail && ! $zu_viel && ! $spam && $pf && $bereit ) {
				$alt = function ( $phpmailer ) use ( $d ) {
					$phpmailer->AltBody = FFWB_Texte::bestaetigung_text( $d ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				};
				add_action( 'phpmailer_init', $alt );
				try {
					$ok = wp_mail(
						$mail,
						FFWB_Texte::bestaetigung_betreff(),
						FFWB_Texte::bestaetigung_mail( $d ),
						array(
							'Content-Type: text/html; charset=UTF-8',
							'From: ' . FFWB_Settings::get( 'absender_name' ) . ' <' . $pf . '>',
							'Reply-To: ' . $pf,
							'Bcc: ' . implode( ', ', $kopien ),
						)
					);
				} finally {
					remove_action( 'phpmailer_init', $alt );
				}
			}
			update_option(
				'ffwb_last',
				array(
					'zeit'                  => $zeit,
					'ts'                    => self::now(),
					'entry'                 => $nr,
					'quelle'                => $quelle,
					'bestaetigung_gesendet' => (bool) $ok,
					'gebremst'              => $stufe,
					'spam'                  => $spam,
					'testkopie'             => ( count( $kopien ) > 1 ),
				),
				false
			);

			// Einzelwarnung nur für wahrscheinlich echte Fälle. Flut (Verbindung, gesamt) und Spam: höchstens eine Warnung
			// je Verbindung bzw. gesamt pro Stunde, alle übrigen Einträge kommen in den Sammelbericht. Nichts geht still verloren.
			$warnen = ! $ok;
			if ( 0 === $nr ) {
				// Nicht gespeichert: Die Angaben stehen nirgends. Sofort eine Mail mit allen Angaben ans
				// Postfach, unabhängig vom Deckel für Warnungen. Eigener Deckel: NOTFALL_STUNDE pro Stunde.
				$notfall = self::notfall( $zeit, $d, $roh, $ok, $e );
				$warnen  = false;
			} elseif ( ! $ok && $spam ) {
				self::offen_merken( $nr, $quelle, 'als Spam markiert' );
				$warnen = false;
			} elseif ( ! $ok && 'zeit' === $stufe ) {
				self::offen_merken( $nr, $quelle, 'ungewöhnlich schnell oder ohne gültigen Zeitstempel abgeschickt, bitte von Hand bestätigen' );
				$warnen = false;
			} elseif ( ! $ok && 'zaehler' === $stufe ) {
				self::offen_merken( $nr, $quelle, 'Schutz vor Missbrauch konnte nicht zählen (Datenbank), bitte von Hand bestätigen' );
				$warnen = false;
			} elseif ( ! $ok && 'ip' === $stufe && self::bremse( 'ipwarn|' . $ipk, 1, HOUR_IN_SECONDS ) ) {
				self::offen_merken( $nr, $quelle, 'zu viele von derselben Verbindung' );
				$warnen = false;
			} elseif ( ! $ok && 'gesamt' === $stufe && self::bremse( 'gesamtwarn', 1, HOUR_IN_SECONDS ) ) {
				self::offen_merken( $nr, $quelle, 'zu viele insgesamt' );
				$warnen = false;
			}
			if ( $warnen ) {
				if ( ! $pf || ! $bereit ) {
					$grund = FFWB_Texte::warn_grund( 'einrichtung', FFWB_Texte::fehlt_text( FFWB_Settings::fehlt() ) );
				} elseif ( ! $mail ) {
					$grund = FFWB_Texte::warn_grund( 'adresse', self::clean( $roh, 120 ) );
				} elseif ( $zu_viel ) {
					$grund = FFWB_Texte::warn_grund( 'ip' === $stufe ? 'ip' : ( 'adresse' === $stufe ? 'adresse_tag' : 'gesamt' ) );
				} else {
					$grund = FFWB_Texte::warn_grund( 'versand' );
				}
				self::warnung( FFWB_Texte::warnung( $nr, $quelle, $zeit, $grund, $d ), $nr, $quelle );
			}
		} catch ( \Throwable $t ) {
			update_option(
				'ffwb_last',
				array(
					'zeit'                  => $zeit,
					'ts'                    => self::now(),
					'entry'                 => $nr,
					'quelle'                => $quelle,
					'bestaetigung_gesendet' => false,
					'fehler'                => mb_substr( $t->getMessage(), 0, 200 ),
				),
				false
			);
			if ( 0 === $nr && null === $notfall ) {
				$notfall = self::notfall( $zeit, $d, $roh, $ok, $e );
			} else {
				self::warnung( FFWB_Texte::fehler_warnung( $nr, $quelle, $zeit, $t->getMessage() ), $nr, $quelle );
			}
		}

		return array(
			'gesendet' => (bool) $ok,
			'gebremst' => $stufe,
			'spam'     => $spam,
			'zeit'     => $zeit,
			'daten'    => $d,
			'notfall'  => $notfall,
		);
	}

	/**
	 * Notfall-Mail ans Postfach, wenn ein Widerruf nicht gespeichert werden konnte.
	 *
	 * @param string $zeit     Eingangszeit.
	 * @param array  $d        Daten.
	 * @param string $roh      Eingegebene Adresse.
	 * @param bool   $gesendet Ging die Eingangsbestätigung raus.
	 * @param array  $e        Rohwerte des Eingangs (vorname, nachname, email, vertrag, datum, spam).
	 *                         Gehen ungekürzt bis 255 Zeichen mit, wie sie auch in der Tabelle stünden.
	 * @return bool Ob die Mail rausging. false auch, wenn der Deckel pro Stunde voll ist.
	 */
	protected static function notfall( $zeit, $d, $roh, $gesendet, $e = array() ) {
		$ok = false;
		try {
			$n = self::zaehlen( 'notfall|stunde', HOUR_IN_SECONDS );
			if ( self::zaehler_fehler() ) {
				// Ohne funktionierenden Zähler wirkt kein Deckel. Dann lieber keine Mail und der Besucherin den Fehler zeigen.
				self::log( 'Notfall-Mail nicht verschickt: Zähler lässt sich nicht speichern.' );
			} elseif ( $n > self::NOTFALL_STUNDE ) {
				self::log( 'Notfall-Mail gebremst: mehr als ' . self::NOTFALL_STUNDE . ' in einer Stunde.' );
			} else {
				$werte = array();
				foreach ( array( 'vorname', 'nachname', 'email', 'vertrag', 'datum' ) as $k ) {
					$v           = isset( $e[ $k ] ) && is_scalar( $e[ $k ] ) ? (string) $e[ $k ] : '';
					$v           = preg_replace( '/[\x00-\x1F\x7F]/', '', self::zeichen( wp_check_invalid_utf8( $v, true ) ) );
					$werte[ $k ] = trim( function_exists( 'mb_substr' ) ? mb_substr( $v, 0, 255 ) : substr( $v, 0, 255 ) );
				}
				$w  = FFWB_Texte::notfall_warnung( '' !== $zeit ? $zeit : gmdate( 'd.m.Y H:i' ) . ' UTC', $d, self::clean( $roh, 190 ), $gesendet, $werte, ! empty( $e['spam'] ) );
				$ok = (bool) wp_mail( self::warn_an(), $w['betreff'], $w['text'], array( 'Content-Type: text/plain; charset=UTF-8' ) );
			}
		} catch ( \Throwable $t ) {
			$ok = false;
		}
		if ( ! $ok ) {
			self::log( 'Notfall-Mail für einen nicht gespeicherten Widerruf ging nicht raus.' );
			// Für den Status-Reiter: Speichern fehlgeschlagen, auch die Notfall-Mail fehlt.
			self::hinweis_merken( 'ffwb_hinweis_speichern' );
		}
		return $ok;
	}

	/**
	 * Fehlerprotokoll, nur mit WP_DEBUG_LOG.
	 *
	 * @param string $m Meldung.
	 */
	public static function log( $m ) {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'FFWB Widerruf: ' . $m ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
