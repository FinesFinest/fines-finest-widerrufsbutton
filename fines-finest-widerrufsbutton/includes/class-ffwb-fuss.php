<?php
/**
 * Link „Vertrag widerrufen“ in der Fußzeile jeder Seite (wie im Snippet).
 *
 * Sichtbar für alle, sobald die Seite veröffentlicht ist, das Formular läuft und die Einstellungen
 * vollständig sind. Vorher nur für Redakteur*innen, mit dem Grund in Klammern. Ohne JavaScript steht
 * der Link unter der Fußzeile.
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
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_footer', array( __CLASS__, 'ausgabe' ), 5 );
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

	/**
	 * Ausgabe in der Fußzeile.
	 */
	public static function ausgabe() {
		static $fertig = false;
		if ( $fertig || is_admin() || FFWB_Plugin::still() ) {
			return;
		}
		$z = self::zustand();
		if ( ! $z ) {
			return;
		}
		$redaktion = current_user_can( 'edit_pages' );
		if ( ! $z['live'] && ! $redaktion ) {
			return;
		}
		$fertig = true;
		$titel  = $redaktion ? $z['grund'] : '';
		if ( $titel && ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard-Konstante der Cache-Plugins.
		}
		$text = 'Vertrag widerrufen' . ( $titel ? ' (nur für dich sichtbar: ' . $titel . ')' : '' );
		// Ersatzplatz unter der Fußzeile: gut sichtbar und mindestens 44 Pixel hoch, auch ohne Skript.
		$stil = 'display:inline-flex;align-items:center;min-height:44px;padding:0 4px;' . ( 'fett' === FFWB_Settings::get( 'fuss_stil' ) ? 'font-weight:700;' : '' );
		echo '<div id="ffwb-fuss" style="text-align:center;padding:10px 16px 14px;font-size:14px;"><a id="ffwb-fuss-link" style="' . esc_attr( $stil ) . '" href="' . esc_url( $z['url'] ) . '">' . esc_html( $text ) . '</a></div>';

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
}
