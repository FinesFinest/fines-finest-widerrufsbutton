<?php
/**
 * Einrichtungsknopf: Seite „Vertrag widerrufen“ als Entwurf und bei Fluent das Formular anlegen,
 * beides nur, wenn es noch nicht existiert.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Einrichtung.
 */
class FFWB_Einrichtung {

	/**
	 * Formular-Markup für die Seite.
	 *
	 * @return string
	 */
	public static function formular_markup() {
		if ( 'fluent' === FFWB_Settings::get( 'formular' ) ) {
			return "<!-- wp:shortcode -->\n[fluentform id=\"" . (int) FFWB_Settings::get( 'formular_id' ) . "\"]\n<!-- /wp:shortcode -->";
		}
		return '<!-- wp:fines-finest/widerrufsbutton /-->';
	}

	/**
	 * Alles anlegen, was fehlt. Ergebnis je Teil: code und id.
	 *
	 * @return array formular, seite.
	 */
	public static function ausfuehren() {
		$erg = array();

		if ( 'fluent' === FFWB_Settings::get( 'formular' ) ) {
			$erg['formular'] = self::fluent_formular();
		} else {
			$erg['formular'] = array(
				'code' => FFWB_Install::maybe_upgrade( true ) ? 'eigen_ok' : 'eigen_tabelle',
				'id'   => 0,
			);
		}

		// Ohne Fluent-Formular keine Seite mit leerem Shortcode.
		if ( 'fluent' === FFWB_Settings::get( 'formular' ) && (int) FFWB_Settings::get( 'formular_id' ) < 1 ) {
			$erg['seite'] = array(
				'code' => 'seite_wartet',
				'id'   => 0,
			);
			return $erg;
		}
		$erg['seite'] = self::seite();
		return $erg;
	}

	/**
	 * Seite anlegen, wenn es unter der Titelform noch keine gibt (auch keinen Entwurf).
	 *
	 * @return array code, id, status.
	 */
	public static function seite() {
		$slug = FFWB_Settings::get( 'seite_slug' );
		$p    = get_page_by_path( $slug );
		if ( ! $p ) {
			$alt = (int) get_option( 'ffwb_seite_id', 0 );
			$p   = $alt ? get_post( $alt ) : null;
			if ( $p && ( 'page' !== $p->post_type || 'trash' === $p->post_status ) ) {
				$p = null;
			}
		}
		if ( $p instanceof WP_Post && 'trash' !== $p->post_status ) {
			return array(
				'code'   => 'seite_da',
				'id'     => (int) $p->ID,
				'status' => $p->post_status,
			);
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => 'Vertrag widerrufen',
				'post_name'    => $slug,
				'post_content' => FFWB_Texte::seite_inhalt( self::formular_markup() ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return array(
				'code'    => 'seite_fehler',
				'id'      => 0,
				'meldung' => $id->get_error_message(),
			);
		}
		update_option( 'ffwb_seite_id', (int) $id, false );
		$neu = get_post( $id );
		return array(
			'code'   => 'seite_neu',
			'id'     => (int) $id,
			'status' => 'draft',
			'slug'   => $neu ? $neu->post_name : '',
		);
	}

	/**
	 * Fluent-Formular anlegen, wenn es weder unter der gespeicherten Nummer noch unter dem Titel eines gibt.
	 *
	 * @return array code, id.
	 */
	public static function fluent_formular() {
		if ( ! FFWB_Fluent::aktiv() ) {
			return array(
				'code' => 'fluent_aus',
				'id'   => 0,
			);
		}
		$fid = (int) FFWB_Settings::get( 'formular_id' );
		if ( $fid > 0 && '' !== FFWB_Fluent::formular_status( $fid ) ) {
			return array(
				'code' => 'formular_da',
				'id'   => $fid,
			);
		}
		$gefunden = FFWB_Fluent::nach_titel( 'Vertrag widerrufen' );
		if ( $gefunden > 0 ) {
			self::formular_id_setzen( $gefunden );
			return array(
				'code' => 'formular_gefunden',
				'id'   => $gefunden,
			);
		}
		$id = FFWB_Fluent::anlegen();
		if ( is_wp_error( $id ) ) {
			return array(
				'code'    => 'formular_fehler',
				'id'      => 0,
				'meldung' => $id->get_error_message(),
			);
		}
		self::formular_id_setzen( $id );
		return array(
			'code' => 'formular_neu',
			'id'   => (int) $id,
		);
	}

	/**
	 * Formular-Nummer in den Einstellungen speichern.
	 *
	 * @param int $id Nummer.
	 */
	protected static function formular_id_setzen( $id ) {
		$roh                = get_option( FFWB_Settings::OPTION, array() );
		$roh                = is_array( $roh ) ? $roh : array();
		$roh['formular_id'] = (int) $id;
		$erg                = FFWB_Settings::pruefen( array_merge( FFWB_Settings::all(), $roh ) );
		FFWB_Settings::speichern( $erg['werte'] );
	}
}
