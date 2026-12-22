<?php
/**
 * Link „Vertrag widerrufen“ in der Fußzeile jeder Seite (wie im Snippet).
 *
 * Sichtbar für alle, sobald die Seite veröffentlicht ist, das Formular läuft und die Einstellungen
 * vollständig sind. Vorher nur für Redakteur*innen, mit dem Grund in Klammern. Ohne JavaScript steht
 * der Link unter der Fußzeile.
 *
 * Wer den Link selbst setzen will: Block „Link zum Widerruf“, Shortcode [fines_finest_widerrufslink] oder
 * Menüpunkt. Der automatische Link steht trotzdem immer im HTML, denn der Server weiß nicht, wo auf der
 * Seite der eigene landet und ob er zu sehen ist. Steht er sichtbar in der Fußzeile, blendet das Skript den
 * automatischen aus. Ohne JavaScript stehen dann beide da, aber nie keiner.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fußzeilen-Link.
 */
class FFWB_Fuss {

	/**
	 * Shortcode für den Link.
	 */
	const SHORTCODE = 'fines_finest_widerrufslink';

	/**
	 * Feste Adresse für Menüpunkte. Das Plugin setzt beim Anzeigen die echte Adresse ein.
	 */
	const ANKER = '#ffwb-widerruf';

	/**
	 * Ergebnis der Prüfung am ausgelieferten HTML.
	 */
	const HTML_TRANSIENT = 'ffwb_fuss_html';

	/**
	 * Sperre, solange das Plugin die Startseite abruft.
	 */
	const SPERRE = 'ffwb_fuss_abruf';

	/**
	 * Hervorgehoben, mit großer Tippfläche.
	 */
	const STIL_FETT = 'display:inline-flex;align-items:center;min-height:44px;font-weight:700;';

	/**
	 * Automatischer Link schon ausgegeben?
	 *
	 * @var bool
	 */
	protected static $fertig = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_footer', array( __CLASS__, 'ausgabe' ), 5 );
		add_filter( 'wp_nav_menu_objects', array( __CLASS__, 'menue' ), 20 );
		add_filter( 'render_block_core/navigation-link', array( __CLASS__, 'navigation' ), 10, 2 );
		add_action( 'admin_head-nav-menus.php', array( __CLASS__, 'menue_kasten' ) );
	}

	/**
	 * Seite „Vertrag widerrufen“ (auch Entwurf). Zuerst die beim Einrichten gemerkte Seite, damit eine
	 * geänderte Titelform nichts kaputt macht. Sonst die Seite mit der Titelform aus den Einstellungen.
	 *
	 * @return WP_Post|null
	 */
	public static function seite() {
		$id = (int) get_option( 'ffwb_seite_id', 0 );
		if ( $id > 0 ) {
			$p = get_post( $id );
			if ( $p instanceof WP_Post && 'page' === $p->post_type && 'trash' !== $p->post_status ) {
				return $p;
			}
		}
		$p = get_page_by_path( FFWB_Settings::get( 'seite_slug' ) );
		return ( $p instanceof WP_Post && 'trash' !== $p->post_status ) ? $p : null;
	}

	/**
	 * Wird gerade die Seite „Vertrag widerrufen“ angezeigt?
	 *
	 * @return bool
	 */
	public static function ist_seite() {
		if ( ! is_page() ) {
			return false;
		}
		$p = self::seite();
		return ( $p && (int) get_queried_object_id() === (int) $p->ID ) || is_page( FFWB_Settings::get( 'seite_slug' ) );
	}

	/**
	 * Läuft das Formular? Ist Fluent Forms gewählt, aber aus oder ohne Formular, springt das eigene
	 * Formular ein (FFWB_Formular::art()).
	 *
	 * @return bool
	 */
	public static function formular_ok() {
		if ( 'fluent' === FFWB_Formular::art() ) {
			return true;
		}
		return FFWB_Install::ready();
	}

	/**
	 * Zustand des Links: url, live (bool), grund (für Redakteur*innen, deutsch), oder null ohne Seite.
	 *
	 * @return array|null
	 */
	public static function zustand() {
		$p = self::seite();
		if ( ! $p ) {
			return null;
		}
		$bereit = FFWB_Settings::eingerichtet() && self::formular_ok();
		$live   = ( 'publish' === $p->post_status && $bereit );
		$fehler = FFWB_Settings::get( '_fehler' );
		if ( $live ) {
			$grund = $fehler ? 'Tippfehler in den Einstellungen bei ' . implode( ', ', $fehler ) . ', Ersatzwert aktiv' : '';
		} elseif ( ! FFWB_Settings::eingerichtet() ) {
			$grund = 'in den Einstellungen fehlt ' . FFWB_Texte::fehlt_text( FFWB_Settings::fehlt() );
		} elseif ( ! self::formular_ok() ) {
			$grund = 'Datenbanktabelle fehlt';
		} else {
			$grund = 'Seite ist noch Entwurf';
		}
		return array(
			'seite' => $p,
			'url'   => 'publish' === $p->post_status ? get_permalink( $p ) : add_query_arg(
				array(
					'page_id' => $p->ID,
					'preview' => 'true',
				),
				home_url( '/' )
			),
			'live'  => $live,
			'grund' => $grund,
		);
	}

	/* ------------------------------------------------------------------ Link selbst setzen */

	/**
	 * Shortcode, Block und Menüpunkt anmelden (auf init).
	 */
	public static function registrieren() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		register_block_type(
			FFWB_DIR . 'blocks/widerrufslink',
			array(
				'render_callback' => array( __CLASS__, 'block' ),
			)
		);
		wp_set_script_translations( 'fines-finest-widerrufslink-editor-script', 'fines-finest-widerrufsbutton', FFWB_DIR . 'languages' );
	}

	/**
	 * Was darf diese Person sehen? Null: nichts (Snippet läuft, keine Seite, noch nicht live).
	 *
	 * @return array|null url, zusatz (Grund in Klammern, nur für die Redaktion).
	 */
	protected static function sichtbar() {
		if ( FFWB_Plugin::still() ) {
			return null;
		}
		$z = self::zustand();
		if ( ! $z ) {
			return null;
		}
		$redaktion = current_user_can( 'edit_pages' );
		if ( ! $z['live'] && ! $redaktion ) {
			return null;
		}
		$grund = $redaktion ? $z['grund'] : '';
		if ( '' !== $grund && ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard-Konstante der Cache-Plugins.
		}
		return array(
			'url'    => $z['url'],
			'zusatz' => '' !== $grund ? ( $z['live'] ? ' (für alle sichtbar, diesen Hinweis siehst nur du: ' : ' (nur für dich sichtbar: ' ) . $grund . ')' : '',
		);
	}

	/**
	 * Selbst gesetzter Link für Shortcode und Block.
	 *
	 * @return string HTML oder leer.
	 */
	public static function link() {
		$s = self::sichtbar();
		if ( ! $s ) {
			return '';
		}
		return '<a class="ffwb-link" href="' . esc_url( $s['url'] ) . '"' . ( 'fett' === FFWB_Settings::get( 'fuss_stil' ) ? ' style="' . esc_attr( self::STIL_FETT ) . '"' : '' ) . '>' . esc_html( 'Vertrag widerrufen' . $s['zusatz'] ) . '</a>';
	}

	/**
	 * Shortcode [fines_finest_widerrufslink].
	 *
	 * @return string
	 */
	public static function shortcode() {
		return self::link();
	}

	/**
	 * Block „Link zum Widerruf“.
	 *
	 * @return string
	 */
	public static function block() {
		$link = self::link();
		return '' === $link ? '' : '<div ' . get_block_wrapper_attributes( array( 'class' => 'ffwb-link-block' ) ) . '>' . $link . '</div>';
	}

	/**
	 * Hat ein Menüpunkt die feste Adresse #ffwb-widerruf (Kasten unter Design, Menüs, oder von Hand)?
	 *
	 * @param string $url Adresse des Menüpunkts.
	 * @return bool
	 */
	protected static function ist_anker( $url ) {
		return is_string( $url ) && (bool) preg_match( '/' . preg_quote( self::ANKER, '/' ) . '$/D', $url );
	}

	/**
	 * Klassische Menüs: Adresse einsetzen. Solange der Link nicht live ist, fehlt der Punkt für Besucher*innen.
	 *
	 * @param array $punkte Menüpunkte.
	 * @return array
	 */
	public static function menue( $punkte ) {
		if ( ! is_array( $punkte ) ) {
			return $punkte;
		}
		foreach ( $punkte as $i => $p ) {
			if ( ! self::ist_anker( isset( $p->url ) ? $p->url : '' ) ) {
				continue;
			}
			$s = self::sichtbar();
			if ( ! $s ) {
				unset( $punkte[ $i ] );
				continue;
			}
			$p->url       = $s['url'];
			$p->title    .= $s['zusatz'];
			$p->classes   = isset( $p->classes ) ? (array) $p->classes : array();
			$p->classes[] = 'ffwb-link-menue';
		}
		return $punkte;
	}

	/**
	 * Führt dieser Link zur Widerrufsseite und heißt er auch so?
	 *
	 * @param string $url  Adresse.
	 * @param string $text Linktext.
	 * @return bool
	 */
	public static function ist_widerruf( $url, $text ) {
		$z = self::zustand();
		if ( ! $z || ! $z['live'] || ! is_string( $url ) || ! is_string( $text ) ) {
			return false;
		}
		$text = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) );
		return self::adresse( $url ) === self::adresse( $z['url'] ) && false !== mb_stripos( $text, 'Vertrag widerrufen' );
	}

	/**
	 * Adresse zum Vergleichen: ohne Protokoll, Sprungmarke und Schrägstrich am Ende.
	 *
	 * @param string $url Adresse.
	 * @return string
	 */
	protected static function adresse( $url ) {
		$url = html_entity_decode( trim( $url ), ENT_QUOTES, 'UTF-8' );
		if ( '' !== $url && '/' === $url[0] && 0 !== strpos( $url, '//' ) ) {
			$teile = wp_parse_url( home_url() );
			$url   = '//' . ( isset( $teile['host'] ) ? $teile['host'] : '' ) . ( isset( $teile['port'] ) ? ':' . $teile['port'] : '' ) . $url;
		}
		$url = (string) preg_replace( array( '/#.*$/s', '/^https?:/i' ), '', $url );
		return strtolower( untrailingslashit( $url ) );
	}

	/**
	 * Navigations-Block: ein eigener Link mit der Adresse #ffwb-widerruf.
	 *
	 * @param string $html  Ausgabe des Blocks.
	 * @param array  $block Block.
	 * @return string
	 */
	public static function navigation( $html, $block ) {
		if ( ! isset( $block['attrs']['url'] ) || ! self::ist_anker( $block['attrs']['url'] ) ) {
			return $html;
		}
		$s = self::sichtbar();
		$t = new WP_HTML_Tag_Processor( (string) $html );
		if ( ! $s || ! $t->next_tag( 'a' ) ) {
			return '';
		}
		$t->set_attribute( 'href', $s['url'] );
		$t->add_class( 'ffwb-link' );
		if ( '' !== $s['zusatz'] ) {
			$t->set_attribute( 'title', trim( $s['zusatz'], ' ()' ) );
		}
		return $t->get_updated_html();
	}

	/**
	 * Kasten „Vertrag widerrufen“ unter Design, Menüs.
	 */
	public static function menue_kasten() {
		add_meta_box( 'ffwb-menue', __( 'Withdrawal button', 'fines-finest-widerrufsbutton' ), array( __CLASS__, 'menue_kasten_html' ), 'nav-menus', 'side', 'low' );
	}

	/**
	 * Inhalt des Kastens. Aufbau wie die Kästen von WordPress, damit „Zum Menü hinzufügen“ funktioniert.
	 */
	public static function menue_kasten_html() {
		echo '<div id="posttype-ffwb" class="posttypediv"><div id="tabs-panel-ffwb" class="tabs-panel tabs-panel-active"><ul class="categorychecklist form-no-clear"><li>';
		echo '<label class="menu-item-title"><input type="checkbox" class="menu-item-checkbox" name="menu-item[-1][menu-item-object-id]" value="-1"> Vertrag widerrufen</label>';
		echo '<input type="hidden" class="menu-item-type" name="menu-item[-1][menu-item-type]" value="custom">';
		echo '<input type="hidden" class="menu-item-title" name="menu-item[-1][menu-item-title]" value="Vertrag widerrufen">';
		echo '<input type="hidden" class="menu-item-url" name="menu-item[-1][menu-item-url]" value="' . esc_attr( self::ANKER ) . '">';
		echo '</li></ul></div><p class="description">' . esc_html__( 'Best in the footer menu. Visitors see the menu item as soon as the page is published and the settings are complete. The automatic footer link then steps back.', 'fines-finest-widerrufsbutton' ) . ' ' . esc_html__( 'Leave the address #ffwb-widerruf as it is. The plugin puts in the right one.', 'fines-finest-widerrufsbutton' ) . '</p>';
		echo '<p class="button-controls"><span class="add-to-menu"><button type="submit" class="button submit-add-to-menu right" name="add-post-type-menu-item" id="submit-posttype-ffwb" value="1">' . esc_html__( 'Add to menu', 'fines-finest-widerrufsbutton' ) . '</button><span class="spinner"></span></span></p></div>';
	}

	/* ------------------------------------------------------------------ Automatischer Link */

	/**
	 * Läuft gerade die Vorschau im Oxygen-Builder? Nur für Angemeldete, Besucher*innen bekommen den Link immer.
	 *
	 * @return bool
	 */
	protected static function im_builder() {
		return ( isset( $_GET['ct_builder'] ) || isset( $_GET['oxygen_iframe'] ) || isset( $_GET['ct_inner'] ) ) && current_user_can( 'edit_pages' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Automatischer Link in der Fußzeile. Ob ein selbst gesetzter ihn ersetzt, entscheidet das Skript im
	 * Browser, nur dort ist zu sehen, was die Person sieht.
	 */
	public static function ausgabe() {
		if ( self::$fertig || is_admin() || self::im_builder() ) {
			return;
		}
		$s = self::sichtbar();
		if ( ! $s ) {
			return;
		}
		self::$fertig = true;
		// Ersatzplatz unter der Fußzeile: gut sichtbar und mindestens 44 Pixel hoch, auch ohne Skript.
		$stil = 'display:inline-flex;align-items:center;min-height:44px;padding:0 4px;' . ( 'fett' === FFWB_Settings::get( 'fuss_stil' ) ? 'font-weight:700;' : '' );
		echo '<div id="ffwb-fuss" style="text-align:center;padding:10px 16px 14px;font-size:14px;"><a id="ffwb-fuss-link" style="' . esc_attr( $stil ) . '" href="' . esc_url( $s['url'] ) . '">' . esc_html( 'Vertrag widerrufen' . $s['zusatz'] ) . '</a></div>';

		wp_enqueue_script( 'ffwb-fuss', FFWB_URL . 'assets/js/ffwb-fuss.js', array(), FFWB_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			'ffwb-fuss',
			'window.ffwbFuss=' . wp_json_encode(
				array(
					'ziel' => FFWB_Settings::get( 'fuss_ziel' ),
					'fett' => 'fett' === FFWB_Settings::get( 'fuss_stil' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}

	/* ------------------------------------------------------------------ Prüfung am ausgelieferten HTML */

	/**
	 * Steht der Link wirklich in der Startseite, so wie Besucher*innen sie bekommen? Das Plugin ruft die
	 * Startseite ohne Anmeldung ab und merkt sich das Ergebnis zehn Minuten.
	 *
	 * @param bool $neu Zwischenspeicher übergehen.
	 * @return array anzahl (int oder null, wenn nicht prüfbar), auto (bool), fuss (int), ziel (bool oder null), grund, zeit.
	 */
	public static function auslieferung( $neu = false ) {
		$alt = $neu ? false : get_transient( self::HTML_TRANSIENT );
		if ( is_array( $alt ) && array_key_exists( 'anzahl', $alt ) && isset( $alt['auto'] ) ) {
			return $alt;
		}
		$erg = array(
			'anzahl' => null,
			'auto'   => false,
			'fuss'   => 0,
			'ziel'   => null,
			'grund'  => '',
			'zeit'   => time(),
		);
		// Fragt ein Add-on den Status auf der Startseite selbst ab, riefe sich die Seite sonst endlos selbst auf.
		if ( get_transient( self::SPERRE ) ) {
			$erg['grund'] = 'laeuft';
			return $erg;
		}
		set_transient( self::SPERRE, 1, MINUTE_IN_SECONDS );
		$html = self::abrufen();
		delete_transient( self::SPERRE );
		if ( is_wp_error( $html ) ) {
			$erg['grund'] = $html->get_error_code();
		} elseif ( false === stripos( $html, '</body>' ) ) {
			$erg['grund'] = 'unvollstaendig';
		} else {
			$erg = array_merge( $erg, self::zaehlen( $html ) );
		}
		set_transient( self::HTML_TRANSIENT, $erg, 10 * MINUTE_IN_SECONDS );
		return $erg;
	}

	/**
	 * Startseite abrufen. Weiterleitungen folgt das Plugin nur auf der eigenen Website.
	 *
	 * @return string|WP_Error HTML oder Fehler mit dem Grund als Code: abruf, umleitung, http NNN.
	 */
	protected static function abrufen() {
		$url = home_url( '/' );
		for ( $i = 0; $i <= 3; $i++ ) {
			$r = wp_remote_get(
				$url,
				array(
					'timeout'             => 6,
					'redirection'         => 0,
					'limit_response_size' => 3 * MB_IN_BYTES,
					'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter von WordPress für Abrufe der eigenen Seite.
				)
			);
			if ( is_wp_error( $r ) ) {
				return new WP_Error( 'abruf' );
			}
			$code = (int) wp_remote_retrieve_response_code( $r );
			if ( 200 === $code ) {
				return (string) wp_remote_retrieve_body( $r );
			}
			$ort = wp_remote_retrieve_header( $r, 'location' );
			$ort = is_array( $ort ) ? end( $ort ) : $ort;
			if ( ! in_array( $code, array( 301, 302, 303, 307, 308 ), true ) || ! is_string( $ort ) || '' === $ort ) {
				return new WP_Error( 'http ' . $code );
			}
			$sicher = 'https' === wp_parse_url( $url, PHP_URL_SCHEME );
			$url    = WP_Http::make_absolute_url( $ort, $url );
			if ( ! self::eigener_host( $url ) || ( $sicher && 'https' !== strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) ) ) {
				return new WP_Error( 'umleitung' );
			}
		}
		return new WP_Error( 'umleitung' );
	}

	/**
	 * Gehört eine Adresse zur eigenen Website? Mit und ohne www, http und https.
	 *
	 * @param string $url Adresse.
	 * @return bool
	 */
	protected static function eigener_host( $url ) {
		$teile = array();
		foreach ( array( home_url( '/' ), $url ) as $u ) {
			$p = wp_parse_url( $u );
			if ( ! is_array( $p ) || empty( $p['host'] ) || empty( $p['scheme'] ) || ! in_array( strtolower( $p['scheme'] ), array( 'http', 'https' ), true ) || isset( $p['user'] ) || isset( $p['pass'] ) ) {
				return false;
			}
			$port    = isset( $p['port'] ) ? (int) $p['port'] : 0;
			$teile[] = preg_replace( '/^www\./', '', strtolower( $p['host'] ) ) . ':' . ( in_array( $port, array( 0, 80, 443 ), true ) ? '' : $port );
		}
		return $teile[0] === $teile[1];
	}

	/**
	 * Links zum Widerruf in einem HTML zählen und das Ziel in der Fußzeile suchen.
	 *
	 * @param string $html Seite.
	 * @return array anzahl (alle, null: HTML nicht lesbar), auto (automatischer Link dabei), fuss (selbst
	 *               gesetzte in einem footer-Element), ziel (null: kein Ziel eingetragen oder kein einfacher #id-Selektor).
	 */
	public static function zaehlen( $html ) {
		$unklar = array(
			'anzahl' => null,
			'auto'   => false,
			'fuss'   => 0,
			'ziel'   => null,
			'grund'  => 'html',
		);
		$html = preg_replace( array( '/<!--.*?-->/s', '#<(script|style|template|noscript)\b.*?</\1>#is' ), '', $html );
		if ( null === $html || false === preg_match_all( '#<footer\b.*?</footer>#is', $html, $fuss ) ) {
			return $unklar;
		}
		$alle = self::links( $html );
		$da   = self::links( implode( "\n", $fuss[0] ) );
		if ( null === $alle || null === $da ) {
			return $unklar;
		}
		$ziel = null;
		if ( preg_match( '/^#([A-Za-z][\w-]*)$/D', trim( (string) FFWB_Settings::get( 'fuss_ziel' ) ), $z ) ) {
			$ziel = (bool) preg_match( '/\bid=["\']?' . preg_quote( $z[1], '/' ) . '["\'\s>]/', $html );
		}
		return array(
			'anzahl' => $alle[0],
			'auto'   => $alle[1],
			'fuss'   => $da[0] - ( $da[1] ? 1 : 0 ),
			'ziel'   => $ziel,
		);
	}

	/**
	 * Links zum Widerruf in einem Stück HTML.
	 *
	 * @param string $html HTML.
	 * @return array|null Anzahl und ob der automatische dabei ist. Null: PHP konnte das HTML nicht durchsuchen.
	 */
	protected static function links( $html ) {
		$n    = 0;
		$auto = false;
		if ( false === preg_match_all( '#<a\b([^>]*)>(.*?)</a>#is', $html, $m, PREG_SET_ORDER ) ) {
			return null;
		}
		foreach ( $m as $a ) {
			if ( preg_match( '/\bhref=(?:"([^"]*)"|\'([^\']*)\')/i', $a[1], $h ) && self::ist_widerruf( '' !== $h[1] ? $h[1] : ( isset( $h[2] ) ? $h[2] : '' ), $a[2] ) ) {
				++$n;
				$auto = $auto || false !== strpos( $a[1], 'ffwb-fuss-link' );
			}
		}
		return array( $n, $auto );
	}
}
