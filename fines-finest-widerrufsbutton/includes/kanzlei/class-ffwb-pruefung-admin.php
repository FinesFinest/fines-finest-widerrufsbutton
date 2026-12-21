<?php
/**
 * Backend: Reiter „Rechtstexte und Prüfung“, Hinweis bei geänderten Texten, Export, Formulare.
 *
 * Alle Aktionen nur mit manage_options und eigenem Nonce. Die Logik steckt in FFWB_Pruefung.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Backend der Prüfung.
 */
class FFWB_Pruefung_Admin {

	const TAB = 'rechtstexte';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'ffwb_admin_tabs', array( __CLASS__, 'tab_anmelden' ) );
		add_action( 'admin_notices', array( __CLASS__, 'hinweis' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'export', 'stelle', 'zustimmung', 'einreichen', 'abfragen', 'ergebnis', 'vermerk' ) as $a ) {
			add_action( 'admin_post_ffwb_pruefung_' . $a, array( __CLASS__, 'aktion_' . $a ) );
		}
	}

	/**
	 * Reiter anmelden.
	 *
	 * @param array $tabs Reiter.
	 * @return array
	 */
	public static function tab_anmelden( $tabs ) {
		$tabs[ self::TAB ] = array(
			'title'    => __( 'Legal texts and review', 'fines-finest-widerrufsbutton' ),
			'callback' => array( __CLASS__, 'tab' ),
		);
		return $tabs;
	}

	/**
	 * Skript zum Kopieren, nur auf diesem Reiter.
	 *
	 * @param string $hook Seite.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . FFWB_Admin::SLUG !== $hook ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::TAB !== $tab ) {
			return;
		}
		wp_enqueue_script( 'ffwb-pruefung', FFWB_URL . 'assets/js/ffwb-pruefung.js', array(), FFWB_VERSION, true );
		wp_localize_script(
			'ffwb-pruefung',
			'ffwbPruefung',
			array(
				'kopiert' => __( 'Copied.', 'fines-finest-widerrufsbutton' ),
				'fehler'  => __( 'Copying did not work. Select the text and copy it with Ctrl+C.', 'fines-finest-widerrufsbutton' ),
			)
		);
	}

	/**
	 * Adresse des Reiters.
	 *
	 * @param array $args Parameter.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return FFWB_Admin::url( self::TAB, $args );
	}

	/**
	 * Zurück zum Reiter mit Meldung. Fehlertexte über einen kurzen Zwischenspeicher je Nutzer*in.
	 *
	 * @param string          $code   Meldung.
	 * @param WP_Error|null   $fehler Fehler.
	 * @param array           $args   Weitere Parameter.
	 */
	protected static function zurueck( $code, $fehler = null, $args = array() ) {
		if ( is_wp_error( $fehler ) ) {
			set_transient( 'ffwb_pm_fehler_' . get_current_user_id(), $fehler->get_error_message(), 300 );
			$code = 'fehler';
		}
		wp_safe_redirect( self::url( array_merge( $args, array( 'ffwb_pm' => $code ) ) ) . '#ffwb-pm' );
		exit;
	}

	/**
	 * Status-Namen.
	 *
	 * @return array
	 */
	public static function status_namen() {
		return array(
			'entwurf'    => __( 'Draft', 'fines-finest-widerrufsbutton' ),
			'uebergeben' => __( 'Sent for review', 'fines-finest-widerrufsbutton' ),
			'geprueft'   => __( 'Checked', 'fines-finest-widerrufsbutton' ),
			'geaendert'  => __( 'Changed after review', 'fines-finest-widerrufsbutton' ),
		);
	}

	/**
	 * Namen der Vorgangs-Status.
	 *
	 * @param string $s Status.
	 * @return string
	 */
	protected static function vorgang_status( $s ) {
		$n = array(
			'eingegangen' => __( 'received', 'fines-finest-widerrufsbutton' ),
			'in_pruefung' => __( 'in review', 'fines-finest-widerrufsbutton' ),
			'fertig'      => __( 'finished', 'fines-finest-widerrufsbutton' ),
			'abgelehnt'   => __( 'rejected', 'fines-finest-widerrufsbutton' ),
		);
		return isset( $n[ $s ] ) ? $n[ $s ] : (string) $s;
	}

	/**
	 * Zeit (Unix) in der Zeitzone der Website.
	 *
	 * @param int $t Zeit.
	 * @return string
	 */
	protected static function zeit( $t ) {
		return (string) wp_date( 'd.m.Y, H:i', (int) $t );
	}

	/**
	 * Hinweis auf allen Seiten des Plugins, wenn ein geprüfter Text sich geändert hat.
	 */
	public static function hinweis() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! FFWB_Admin::is_plugin_page() ) {
			return;
		}
		$n = FFWB_Pruefung::zaehlen();
		if ( $n['geaendert'] < 1 ) {
			return;
		}
		echo '<div class="notice notice-error ffwb-hinweis-geaendert"><p><strong>' . esc_html__( 'Withdrawal button:', 'fines-finest-widerrufsbutton' ) . '</strong> ';
		echo esc_html(
			sprintf(
				/* translators: %d: number of text blocks */
				_n(
					'%d legal text has changed since it was checked. The checked version no longer matches the text on your website. Have the new version checked.',
					'%d legal texts have changed since they were checked. The checked versions no longer match the texts on your website. Have the new versions checked.',
					$n['geaendert'],
					'fines-finest-widerrufsbutton'
				),
				$n['geaendert']
			)
		);
		echo ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Legal texts and review', 'fines-finest-widerrufsbutton' ) . '</a></p></div>';
	}

	/**
	 * Meldung nach einer Aktion.
	 */
	protected static function meldung() {
		$m = isset( $_GET['ffwb_pm'] ) ? sanitize_key( wp_unslash( $_GET['ffwb_pm'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $m ) {
			return;
		}
		$texte = array(
			'stelle'         => __( 'Review service saved.', 'fines-finest-widerrufsbutton' ),
			'zustimmung_an'  => __( 'Consent saved.', 'fines-finest-widerrufsbutton' ),
			'zustimmung_aus' => __( 'Consent withdrawn. Nothing will be sent to this review service.', 'fines-finest-widerrufsbutton' ),
			'zustimmung_ohne' => __( 'Not saved: please tick the box first.', 'fines-finest-widerrufsbutton' ),
			'eingereicht'    => __( 'All texts are marked as sent for review.', 'fines-finest-widerrufsbutton' ),
			'abgefragt'      => __( 'Status updated.', 'fines-finest-widerrufsbutton' ),
			'ergebnis'       => __( 'Result saved.', 'fines-finest-widerrufsbutton' ),
			'vermerk'        => __( 'Setting saved.', 'fines-finest-widerrufsbutton' ),
		);
		if ( 'fehler' === $m ) {
			$t = get_transient( 'ffwb_pm_fehler_' . get_current_user_id() );
			delete_transient( 'ffwb_pm_fehler_' . get_current_user_id() );
			$t = is_string( $t ) && '' !== $t ? $t : __( 'That did not work.', 'fines-finest-widerrufsbutton' );
			echo '<div class="notice notice-error inline" id="ffwb-pm" role="alert"><p>' . esc_html( $t ) . '</p></div>';
			return;
		}
		if ( isset( $texte[ $m ] ) ) {
			echo '<div class="notice notice-success inline" id="ffwb-pm" role="status"><p>' . esc_html( $texte[ $m ] ) . '</p></div>';
		}
	}

	/**
	 * Statusmarke mit Farbe und Text.
	 *
	 * @param array $s Status.
	 * @return string HTML.
	 */
	protected static function marke( $s ) {
		$n    = self::status_namen();
		$html = '<span class="ffwb-pstatus ffwb-pstatus--' . esc_attr( $s['code'] ) . '">' . esc_html( $n[ $s['code'] ] ) . '</span>';
		if ( ! empty( $s['veraltet'] ) ) {
			$html .= ' <span class="ffwb-pstatus-zusatz">' . esc_html__( 'changed since it was sent', 'fines-finest-widerrufsbutton' ) . '</span>';
		}
		return $html;
	}

	/* ------------------------------------------------------------------ Reiter */

	/**
	 * Reiter ausgeben.
	 */
	public static function tab() {
		$d = FFWB_Pruefung::abgleichen();
		self::meldung();
		$id = isset( $_GET['baustein'] ) ? sanitize_key( wp_unslash( $_GET['baustein'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $id && isset( $d['bausteine'][ $id ] ) && isset( FFWB_Texte::bausteine()[ $id ] ) ) {
			self::detail( $d, $id );
			return;
		}

		echo '<p class="ffwb-formulierungshilfe">' . esc_html__( 'These texts are a drafting aid. You approve them. The plugin does not replace legal advice.', 'fines-finest-widerrufsbutton' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'The withdrawal button always works, whatever the review status. Each text gets a new version as soon as its wording changes, for example after you change the settings or after a plugin update.', 'fines-finest-widerrufsbutton' ) . '</p>';

		self::tabelle( $d );
		self::karte_export();
		self::karte_stelle( $d );
		self::karte_ergebnis( $d );
		self::karte_vermerk();
	}

	/**
	 * Tabelle der Bausteine.
	 *
	 * @param array $d Daten.
	 */
	protected static function tabelle( $d ) {
		$akt = FFWB_Pruefung::aktuell();
		echo '<div class="ffwb-karte"><h2>' . esc_html__( 'Text blocks', 'fines-finest-widerrufsbutton' ) . '</h2>';
		echo '<table class="widefat striped ffwb-tabelle ffwb-bausteine"><thead><tr>';
		foreach ( array(
			__( 'Text block', 'fines-finest-widerrufsbutton' ),
			__( 'Version', 'fines-finest-widerrufsbutton' ),
			__( 'Status', 'fines-finest-widerrufsbutton' ),
			__( 'Checksum', 'fines-finest-widerrufsbutton' ),
		) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $akt as $id => $a ) {
			$l = FFWB_Pruefung::letzte( $d, $id );
			$s = FFWB_Pruefung::status( $id, $d, $akt );
			$b = $d['bausteine'][ $id ];
			echo '<tr data-baustein="' . esc_attr( $id ) . '"><th scope="row"><a href="' . esc_url( self::url( array( 'baustein' => $id ) ) ) . '">' . esc_html( $a['titel'] ) . '</a></th>';
			echo '<td data-label="' . esc_attr__( 'Version', 'fines-finest-widerrufsbutton' ) . '">' . (int) ( $l ? $l['nr'] : 0 ) . '</td>';
			echo '<td data-label="' . esc_attr__( 'Status', 'fines-finest-widerrufsbutton' ) . '">' . wp_kses_post( self::marke( $s ) );
			if ( 'geprueft' === $s['code'] || 'geaendert' === $s['code'] ) {
				/* translators: 1: who checked, 2: date, 3: version */
				echo '<br><span class="description">' . esc_html( sprintf( __( 'Checked by %1$s on %2$s (version %3$d)', 'fines-finest-widerrufsbutton' ), $b['geprueft']['von'], FFWB_Pruefung::datum_de( $b['geprueft']['datum'] ), (int) $b['geprueft']['fassung'] ) ) . '</span>';
			} elseif ( 'uebergeben' === $s['code'] ) {
				/* translators: 1: date, 2: version */
				echo '<br><span class="description">' . esc_html( sprintf( __( 'Sent on %1$s (version %2$d)', 'fines-finest-widerrufsbutton' ), self::zeit( $b['uebergeben']['zeit'] ), (int) $b['uebergeben']['fassung'] ) ) . '</span>';
			}
			echo '</td>';
			echo '<td data-label="' . esc_attr__( 'Checksum', 'fines-finest-widerrufsbutton' ) . '"><code title="' . esc_attr( $a['hash'] ) . '">' . esc_html( substr( $a['hash'], 0, 12 ) ) . '</code></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Click a text block to view the text, copy it and see all versions.', 'fines-finest-widerrufsbutton' ) . '</p>';
		echo '<p class="description ffwb-pruefsumme-hilfe">' . esc_html__( 'Checksum: a kind of fingerprint of the text. If a single letter changes, the checksum changes too.', 'fines-finest-widerrufsbutton' ) . '</p></div>';
	}

	/**
	 * Karte Export.
	 */
	protected static function karte_export() {
		echo '<div class="ffwb-karte" id="ffwb-export"><h2>' . esc_html__( 'Review package', 'fines-finest-widerrufsbutton' ) . '</h2>';
		echo '<p>' . esc_html__( 'All text blocks in their current version with number and checksum, plus the settings that matter legally. Without data of people who withdrew, without entries and without access data.', 'fines-finest-widerrufsbutton' ) . '</p>';
		echo '<div class="ffwb-knopfzeile">';
		foreach ( array(
			'html' => __( 'Download for printing (HTML)', 'fines-finest-widerrufsbutton' ),
			'json' => __( 'Download as data file (JSON)', 'fines-finest-widerrufsbutton' ),
		) as $format => $label ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'ffwb_pruefung_export' );
			echo '<input type="hidden" name="action" value="ffwb_pruefung_export"><input type="hidden" name="format" value="' . esc_attr( $format ) . '">';
			submit_button( $label, 'html' === $format ? 'primary' : 'secondary', 'ffwb-export-' . $format, false );
			echo '</form>';
		}
		echo '</div></div>';
	}

	/**
	 * Karte Prüfstelle: Auswahl, Zugangsdaten, Zustimmung, Übergabe, Vorgang.
	 *
	 * @param array $d Daten.
	 */
	protected static function karte_stelle( $d ) {
		$stellen = FFWB_Pruefung::stellen();
		$wahl    = FFWB_Pruefung::gewaehlt();
		$s       = $stellen[ $wahl ];

		echo '<div class="ffwb-karte" id="ffwb-stelle"><h2>' . esc_html__( 'Review service', 'fines-finest-widerrufsbutton' ) . '</h2>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ffwb_pruefung_stelle' );
		echo '<input type="hidden" name="action" value="ffwb_pruefung_stelle">';
		echo '<p><label for="ffwb-stelle-wahl"><strong>' . esc_html__( 'Who checks the texts?', 'fines-finest-widerrufsbutton' ) . '</strong></label><br>';
		echo '<select id="ffwb-stelle-wahl" name="ffwb_stelle">';
		foreach ( $stellen as $id => $st ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $id, $wahl, false ) . '>' . esc_html( FFWB_Pruefung::stelle_name( $st ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="description">' . esc_html( FFWB_Pruefung::stelle_beschreibung( $s ) ) . '</p>';

		$felder = FFWB_Pruefung::felder( $s );
		if ( $felder ) {
			echo '<fieldset class="ffwb-zugang"><legend>' . esc_html__( 'Access data', 'fines-finest-widerrufsbutton' ) . '</legend>';
			echo '<p class="description">' . esc_html__( 'Stored only in the database of this website. Never in the review package, never in notes.', 'fines-finest-widerrufsbutton' ) . '</p>';
			foreach ( $felder as $k => $f ) {
				$fid = 'ffwb-zugang-' . $k;
				$hat = '' !== FFWB_Pruefung::zugang( $wahl, $k );
				echo '<p><label for="' . esc_attr( $fid ) . '">' . esc_html( $f['label'] ) . '</label><br>';
				if ( 'passwort' === $f['typ'] ) {
					echo '<input type="password" class="regular-text" id="' . esc_attr( $fid ) . '" name="ffwb_zugang[' . esc_attr( $k ) . ']" value="" autocomplete="new-password"' . ( $hat ? ' placeholder="' . esc_attr__( 'saved, leave empty to keep', 'fines-finest-widerrufsbutton' ) . '"' : '' ) . '>';
					if ( $hat ) {
						echo ' <label><input type="checkbox" name="ffwb_zugang_loeschen[]" value="' . esc_attr( $k ) . '"> ' . esc_html__( 'Remove', 'fines-finest-widerrufsbutton' ) . '</label>';
					}
				} else {
					echo '<input type="' . ( 'url' === $f['typ'] ? 'url' : 'text' ) . '" class="regular-text" id="' . esc_attr( $fid ) . '" name="ffwb_zugang[' . esc_attr( $k ) . ']" value="' . esc_attr( FFWB_Pruefung::zugang( $wahl, $k ) ) . '">';
				}
				if ( '' !== $f['hilfe'] ) {
					echo '<br><span class="description">' . esc_html( $f['hilfe'] ) . '</span>';
				}
				echo '</p>';
			}
			echo '</fieldset>';
		}
		submit_button( __( 'Save review service', 'fines-finest-widerrufsbutton' ), 'secondary', 'ffwb-stelle-speichern', false );
		echo '</form>';

		if ( 'manuell' === $wahl ) {
			echo '<h3>' . esc_html__( 'Mark as sent', 'fines-finest-widerrufsbutton' ) . '</h3>';
			echo '<p>' . esc_html__( 'Did you send the review package to your law firm? Mark it here. Nothing is sent from this website.', 'fines-finest-widerrufsbutton' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'ffwb_pruefung_einreichen' );
			echo '<input type="hidden" name="action" value="ffwb_pruefung_einreichen"><input type="hidden" name="ffwb_stelle" value="manuell">';
			echo '<p><label for="ffwb-stelle-name">' . esc_html__( 'Name of the law firm (optional)', 'fines-finest-widerrufsbutton' ) . '</label><br><input type="text" class="regular-text" id="ffwb-stelle-name" name="ffwb_stelle_name" maxlength="120"></p>';
			submit_button( __( 'Mark all texts as sent for review', 'fines-finest-widerrufsbutton' ), 'secondary', 'ffwb-uebergeben', false );
			echo '</form>';
		} else {
			$z = FFWB_Pruefung::zustimmung( $wahl );
			echo '<h3 id="ffwb-zustimmung">' . esc_html__( 'Consent to the transfer', 'fines-finest-widerrufsbutton' ) . '</h3>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'ffwb_pruefung_zustimmung' );
			echo '<input type="hidden" name="action" value="ffwb_pruefung_zustimmung"><input type="hidden" name="ffwb_stelle" value="' . esc_attr( $wahl ) . '">';
			if ( $z ) {
				/* translators: 1: date and time, 2: user name */
				echo '<p>' . esc_html( sprintf( __( 'Consent given on %1$s by %2$s.', 'fines-finest-widerrufsbutton' ), self::zeit( $z['zeit'] ), $z['name'] ) ) . '</p>';
				echo '<input type="hidden" name="ffwb_zustimmung" value="aus">';
				submit_button( __( 'Withdraw consent', 'fines-finest-widerrufsbutton' ), 'secondary', 'ffwb-zustimmung-aus', false );
			} else {
				echo '<p><label><input type="checkbox" name="ffwb_zustimmung_ok" value="1" required> ';
				/* translators: %s: name of the review service */
				echo esc_html( sprintf( __( 'I agree that this website sends the review package to %s: the legal texts and the settings listed in it. I have a contract or a data processing agreement with the law firm that covers this transfer. The package contains no data of people who withdrew.', 'fines-finest-widerrufsbutton' ), FFWB_Pruefung::stelle_name( $s ) ) );
				echo '</label></p><input type="hidden" name="ffwb_zustimmung" value="an">';
				submit_button( __( 'Give consent', 'fines-finest-widerrufsbutton' ), 'secondary', 'ffwb-zustimmung-an', false );
			}
			echo '</form>';

			echo '<h3>' . esc_html__( 'Send for review', 'fines-finest-widerrufsbutton' ) . '</h3>';
			if ( $z ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'ffwb_pruefung_einreichen' );
				echo '<input type="hidden" name="action" value="ffwb_pruefung_einreichen"><input type="hidden" name="ffwb_stelle" value="' . esc_attr( $wahl ) . '">';
				submit_button( __( 'Send review package now', 'fines-finest-widerrufsbutton' ), 'primary', 'ffwb-einreichen', false );
				echo '</form>';
			} else {
				echo '<p>' . esc_html__( 'Sending is locked until you give your consent above.', 'fines-finest-widerrufsbutton' ) . '</p>';
			}
		}

		$v = $d['vorgang'];
		if ( is_array( $v ) && ! empty( $v['vorgang'] ) ) {
			echo '<h3>' . esc_html__( 'Last case', 'fines-finest-widerrufsbutton' ) . '</h3><ul>';
			/* translators: %s: name */
			echo '<li>' . esc_html( sprintf( __( 'Review service: %s', 'fines-finest-widerrufsbutton' ), '' !== (string) $v['name'] ? $v['name'] : $v['stelle'] ) ) . '</li>';
			/* translators: %s: case number */
			echo '<li>' . esc_html( sprintf( __( 'Case number: %s', 'fines-finest-widerrufsbutton' ), $v['vorgang'] ) ) . '</li>';
			/* translators: %s: date and time */
			echo '<li>' . esc_html( sprintf( __( 'Sent on: %s', 'fines-finest-widerrufsbutton' ), self::zeit( $v['zeit'] ) ) ) . '</li>';
			/* translators: %s: status */
			echo '<li>' . esc_html( sprintf( __( 'Status: %s', 'fines-finest-widerrufsbutton' ), self::vorgang_status( $v['status'] ) ) ) . '</li>';
			if ( '' !== (string) $v['meldung'] ) {
				/* translators: %s: message from the review service */
				echo '<li>' . esc_html( sprintf( __( 'Message: %s', 'fines-finest-widerrufsbutton' ), $v['meldung'] ) ) . '</li>';
			}
			echo '</ul>';
			if ( 'manuell' !== $v['stelle'] && isset( $stellen[ $v['stelle'] ] ) ) {
				echo '<div class="ffwb-knopfzeile">';
				foreach ( array(
					'status'   => __( 'Check status', 'fines-finest-widerrufsbutton' ),
					'ergebnis' => __( 'Fetch result', 'fines-finest-widerrufsbutton' ),
				) as $was => $label ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
					wp_nonce_field( 'ffwb_pruefung_abfragen' );
					echo '<input type="hidden" name="action" value="ffwb_pruefung_abfragen"><input type="hidden" name="ffwb_was" value="' . esc_attr( $was ) . '">';
					submit_button( $label, 'secondary', 'ffwb-abfragen-' . $was, false );
					echo '</form>';
				}
				echo '</div>';
			}
		}
		echo '</div>';
	}

	/**
	 * Felder für das Ergebnis (geprüft von, Datum, Hinweise).
	 *
	 * @param string $p Präfix der IDs.
	 */
	protected static function ergebnis_felder( $p ) {
		echo '<p><label for="' . esc_attr( $p ) . '-von">' . esc_html__( 'Checked by (law firm or person)', 'fines-finest-widerrufsbutton' ) . '</label><br><input type="text" class="regular-text" id="' . esc_attr( $p ) . '-von" name="ffwb_von" maxlength="120" required></p>';
		echo '<p><label for="' . esc_attr( $p ) . '-datum">' . esc_html__( 'Date of the review', 'fines-finest-widerrufsbutton' ) . '</label><br><input type="date" id="' . esc_attr( $p ) . '-datum" name="ffwb_datum" max="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" required></p>';
		echo '<p><label for="' . esc_attr( $p ) . '-hinweise">' . esc_html__( 'Notes from the review (optional)', 'fines-finest-widerrufsbutton' ) . '</label><br><textarea class="large-text" rows="3" id="' . esc_attr( $p ) . '-hinweise" name="ffwb_hinweise" maxlength="5000"></textarea></p>';
	}

	/**
	 * Karte Ergebnis von Hand eintragen (alle Bausteine in der aktuellen Fassung).
	 *
	 * @param array $d Daten.
	 */
	protected static function karte_ergebnis( $d ) {
		echo '<div class="ffwb-karte" id="ffwb-ergebnis-form"><h2>' . esc_html__( 'Enter the result', 'fines-finest-widerrufsbutton' ) . '</h2>';
		echo '<p>' . esc_html__( 'Has your law firm checked the texts? Tick the texts that were checked in their current version. For an older version or an approved wording, open the text block.', 'fines-finest-widerrufsbutton' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ffwb_pruefung_ergebnis' );
		echo '<input type="hidden" name="action" value="ffwb_pruefung_ergebnis">';
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Checked texts', 'fines-finest-widerrufsbutton' ) . '</legend>';
		foreach ( FFWB_Texte::bausteine() as $id => $b ) {
			$l = FFWB_Pruefung::letzte( $d, $id );
			if ( ! $l ) {
				continue;
			}
			/* translators: 1: text block title, 2: version */
			echo '<label class="ffwb-wahl"><input type="checkbox" name="ffwb_bausteine[' . esc_attr( $id ) . ']" value="' . (int) $l['nr'] . '" checked> ' . esc_html( sprintf( __( '%1$s, version %2$d', 'fines-finest-widerrufsbutton' ), $b['titel'], (int) $l['nr'] ) ) . '</label>';
		}
		echo '</fieldset>';
		self::ergebnis_felder( 'ffwb-erg' );
		submit_button( __( 'Save result', 'fines-finest-widerrufsbutton' ), 'primary', 'ffwb-ergebnis-speichern', false );
		echo '</form></div>';
	}

	/**
	 * Karte Prüfvermerk.
	 */
	protected static function karte_vermerk() {
		$an = (bool) get_option( FFWB_Pruefung::OPTION_VERMERK );
		echo '<div class="ffwb-karte" id="ffwb-vermerk"><h2>' . esc_html__( 'Public review note', 'fines-finest-widerrufsbutton' ) . '</h2>';
		echo '<p>' . esc_html__( 'Off by default. When on, a small line below the form says who checked the texts and when. It only shows while every text visible on the page is checked in its current version.', 'fines-finest-widerrufsbutton' ) . '</p>';
		$v = FFWB_Pruefung::vermerk_html();
		if ( $an && '' === $v ) {
			echo '<p><strong>' . esc_html__( 'Currently not shown: not all texts on the page are checked in their current version.', 'fines-finest-widerrufsbutton' ) . '</strong></p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ffwb_pruefung_vermerk' );
		echo '<input type="hidden" name="action" value="ffwb_pruefung_vermerk">';
		echo '<p><label><input type="checkbox" name="ffwb_vermerk" value="1"' . checked( $an, true, false ) . '> ' . esc_html__( 'Show the review note below the form', 'fines-finest-widerrufsbutton' ) . '</label></p>';
		submit_button( __( 'Save', 'fines-finest-widerrufsbutton' ), 'secondary', 'ffwb-vermerk-speichern', false );
		echo '</form></div>';
	}

	/**
	 * Einzelansicht eines Bausteins: Text, Kopieren, Verlauf, Ergebnis für eine Fassung.
	 *
	 * @param array  $d  Daten.
	 * @param string $id Baustein.
	 */
	protected static function detail( $d, $id ) {
		$titel = FFWB_Texte::bausteine()[ $id ]['titel'];
		$b     = $d['bausteine'][ $id ];
		$l     = FFWB_Pruefung::letzte( $d, $id );
		$nr    = isset( $_GET['fassung'] ) ? absint( $_GET['fassung'] ) : (int) $l['nr']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$f     = FFWB_Pruefung::fassung( $d, $id, $nr );
		$f     = $f ? $f : $l;
		$s     = FFWB_Pruefung::status( $id, $d );

		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to all texts', 'fines-finest-widerrufsbutton' ) . '</a></p>';
		echo '<h2>' . esc_html( $titel ) . '</h2>';
		echo '<p class="ffwb-formulierungshilfe">' . esc_html__( 'These texts are a drafting aid. You approve them. The plugin does not replace legal advice.', 'fines-finest-widerrufsbutton' ) . '</p>';
		echo '<p>' . wp_kses_post( self::marke( $s ) ) . '</p>';

		echo '<div class="ffwb-karte">';
		/* translators: 1: version, 2: date */
		echo '<h3><label for="ffwb-baustein-text">' . esc_html( sprintf( __( 'Version %1$d from %2$s', 'fines-finest-widerrufsbutton' ), (int) $f['nr'], self::zeit( $f['zeit'] ) ) ) . '</label></h3>';
		echo '<textarea id="ffwb-baustein-text" class="large-text code" rows="12" readonly>' . esc_textarea( $f['text'] ) . '</textarea>';
		echo '<p><button type="button" class="button ffwb-kopieren" data-ffwb-ziel="ffwb-baustein-text">' . esc_html__( 'Copy text', 'fines-finest-widerrufsbutton' ) . '</button> <span class="ffwb-kopiert" role="status" aria-live="polite"></span></p>';
		/* translators: %s: checksum */
		echo '<p class="description">' . esc_html( sprintf( __( 'Checksum (SHA-256): %s', 'fines-finest-widerrufsbutton' ), $f['hash'] ) ) . '</p>';
		if ( is_array( $b['geprueft'] ) && (int) $b['geprueft']['fassung'] === (int) $f['nr'] ) {
			if ( '' !== $b['geprueft']['hinweise'] ) {
				echo '<h4>' . esc_html__( 'Notes from the review', 'fines-finest-widerrufsbutton' ) . '</h4><p>' . nl2br( esc_html( $b['geprueft']['hinweise'] ) ) . '</p>';
			}
			if ( '' !== $b['geprueft']['frei'] ) {
				echo '<h4><label for="ffwb-frei">' . esc_html__( 'Approved wording', 'fines-finest-widerrufsbutton' ) . '</label></h4><textarea id="ffwb-frei" class="large-text" rows="8" readonly>' . esc_textarea( $b['geprueft']['frei'] ) . '</textarea>';
				echo '<p><button type="button" class="button ffwb-kopieren" data-ffwb-ziel="ffwb-frei">' . esc_html__( 'Copy approved wording', 'fines-finest-widerrufsbutton' ) . '</button> <span class="ffwb-kopiert" role="status" aria-live="polite"></span></p>';
			}
		}
		echo '</div>';

		echo '<div class="ffwb-karte"><h3>' . esc_html__( 'Versions', 'fines-finest-widerrufsbutton' ) . '</h3>';
		echo '<table class="widefat striped ffwb-tabelle"><thead><tr><th scope="col">' . esc_html__( 'Version', 'fines-finest-widerrufsbutton' ) . '</th><th scope="col">' . esc_html__( 'Created', 'fines-finest-widerrufsbutton' ) . '</th><th scope="col">' . esc_html__( 'Checksum', 'fines-finest-widerrufsbutton' ) . '</th><th scope="col">' . esc_html__( 'Note', 'fines-finest-widerrufsbutton' ) . '</th></tr></thead><tbody>';
		foreach ( array_reverse( $b['fassungen'] ) as $v ) {
			$notiz = array();
			if ( is_array( $b['geprueft'] ) && (int) $b['geprueft']['fassung'] === (int) $v['nr'] ) {
				$notiz[] = __( 'checked', 'fines-finest-widerrufsbutton' );
			}
			if ( is_array( $b['uebergeben'] ) && (int) $b['uebergeben']['fassung'] === (int) $v['nr'] ) {
				$notiz[] = __( 'sent for review', 'fines-finest-widerrufsbutton' );
			}
			if ( (int) $v['nr'] === (int) $l['nr'] ) {
				$notiz[] = __( 'current', 'fines-finest-widerrufsbutton' );
			}
			echo '<tr><td><a href="' . esc_url( self::url( array( 'baustein' => $id, 'fassung' => (int) $v['nr'] ) ) ) . '"' . ( (int) $v['nr'] === (int) $f['nr'] ? ' aria-current="true"' : '' ) . '>' . (int) $v['nr'] . '</a></td>';
			echo '<td>' . esc_html( self::zeit( $v['zeit'] ) ) . '</td><td><code title="' . esc_attr( $v['hash'] ) . '">' . esc_html( substr( $v['hash'], 0, 12 ) ) . '</code></td><td>' . esc_html( implode( ', ', $notiz ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';

		echo '<div class="ffwb-karte"><h3>' . esc_html__( 'Enter the result for this text', 'fines-finest-widerrufsbutton' ) . '</h3>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ffwb_pruefung_ergebnis' );
		echo '<input type="hidden" name="action" value="ffwb_pruefung_ergebnis"><input type="hidden" name="ffwb_zurueck" value="' . esc_attr( $id ) . '">';
		echo '<p><label for="ffwb-det-fassung">' . esc_html__( 'Checked version', 'fines-finest-widerrufsbutton' ) . '</label><br><select id="ffwb-det-fassung" name="ffwb_bausteine[' . esc_attr( $id ) . ']">';
		foreach ( array_reverse( $b['fassungen'] ) as $v ) {
			/* translators: 1: version, 2: date */
			echo '<option value="' . (int) $v['nr'] . '"' . selected( (int) $v['nr'], (int) $f['nr'], false ) . '>' . esc_html( sprintf( __( 'Version %1$d from %2$s', 'fines-finest-widerrufsbutton' ), (int) $v['nr'], self::zeit( $v['zeit'] ) ) ) . '</option>';
		}
		echo '</select></p>';
		self::ergebnis_felder( 'ffwb-det' );
		echo '<p><label for="ffwb-det-frei">' . esc_html__( 'Approved wording (optional, if the law firm changed the text)', 'fines-finest-widerrufsbutton' ) . '</label><br><textarea class="large-text" rows="6" id="ffwb-det-frei" name="ffwb_frei" maxlength="50000"></textarea></p>';
		submit_button( __( 'Save result', 'fines-finest-widerrufsbutton' ), 'primary', 'ffwb-det-speichern', false );
		echo '</form></div>';
	}

	/* ------------------------------------------------------------------ Aktionen */

	/**
	 * Prüfpaket herunterladen (HTML oder JSON).
	 */
	public static function aktion_export() {
		check_admin_referer( 'ffwb_pruefung_export' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		$format = isset( $_POST['format'] ) && 'json' === sanitize_key( wp_unslash( $_POST['format'] ) ) ? 'json' : 'html';
		$paket  = FFWB_Pruefung::paket();
		$inhalt = 'json' === $format ? FFWB_Pruefung::paket_json( $paket ) : FFWB_Pruefung::paket_html( $paket );
		nocache_headers();
		header( 'Content-Type: ' . ( 'json' === $format ? 'application/json' : 'text/html' ) . '; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . FFWB_Pruefung::dateiname( $format ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, $inhalt ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Prüfstelle wählen und Zugangsdaten speichern.
	 */
	public static function aktion_stelle() {
		check_admin_referer( 'ffwb_pruefung_stelle' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		$neu = isset( $_POST['ffwb_stelle'] ) ? sanitize_key( wp_unslash( $_POST['ffwb_stelle'] ) ) : 'manuell';
		if ( ! FFWB_Pruefung::stelle( $neu ) ) {
			self::zurueck( '', new WP_Error( 'ffwb_stelle', __( 'This review service is not registered.', 'fines-finest-widerrufsbutton' ) ) );
		}
		$alt = FFWB_Pruefung::gewaehlt();
		update_option( FFWB_Pruefung::OPTION_STELLE, $neu, false );
		// Zugangsdaten gehören zu der Prüfstelle, deren Felder im Formular standen.
		if ( $alt === $neu && isset( $_POST['ffwb_zugang'] ) && is_array( $_POST['ffwb_zugang'] ) ) {
			$werte    = map_deep( wp_unslash( $_POST['ffwb_zugang'] ), 'sanitize_text_field' );
			$loeschen = isset( $_POST['ffwb_zugang_loeschen'] ) && is_array( $_POST['ffwb_zugang_loeschen'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['ffwb_zugang_loeschen'] ) ) : array();
			FFWB_Pruefung::zugang_speichern( $neu, $werte, $loeschen );
		}
		self::zurueck( 'stelle' );
	}

	/**
	 * Zustimmung erteilen oder widerrufen.
	 */
	public static function aktion_zustimmung() {
		check_admin_referer( 'ffwb_pruefung_zustimmung' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		$stelle = isset( $_POST['ffwb_stelle'] ) ? sanitize_key( wp_unslash( $_POST['ffwb_stelle'] ) ) : '';
		$was    = isset( $_POST['ffwb_zustimmung'] ) ? sanitize_key( wp_unslash( $_POST['ffwb_zustimmung'] ) ) : '';
		if ( 'an' === $was ) {
			if ( empty( $_POST['ffwb_zustimmung_ok'] ) ) {
				self::zurueck( 'zustimmung_ohne' );
			}
			$ok = FFWB_Pruefung::zustimmung_setzen( $stelle, true );
			self::zurueck( $ok ? 'zustimmung_an' : '', $ok ? null : new WP_Error( 'ffwb_stelle', __( 'This review service is not registered.', 'fines-finest-widerrufsbutton' ) ) );
		}
		FFWB_Pruefung::zustimmung_setzen( $stelle, false );
		self::zurueck( 'zustimmung_aus' );
	}

	/**
	 * Prüfpaket übergeben (manuell: nur vermerken). Die Zustimmung prüft FFWB_Pruefung::einreichen().
	 */
	public static function aktion_einreichen() {
		check_admin_referer( 'ffwb_pruefung_einreichen' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		$stelle = isset( $_POST['ffwb_stelle'] ) ? sanitize_key( wp_unslash( $_POST['ffwb_stelle'] ) ) : '';
		$name   = isset( $_POST['ffwb_stelle_name'] ) ? sanitize_text_field( wp_unslash( $_POST['ffwb_stelle_name'] ) ) : '';
		$r      = FFWB_Pruefung::einreichen( $stelle, $name );
		self::zurueck( 'eingereicht', is_wp_error( $r ) ? $r : null );
	}

	/**
	 * Stand abfragen oder Ergebnis abholen.
	 */
	public static function aktion_abfragen() {
		check_admin_referer( 'ffwb_pruefung_abfragen' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		$was = isset( $_POST['ffwb_was'] ) ? sanitize_key( wp_unslash( $_POST['ffwb_was'] ) ) : 'status';
		if ( 'ergebnis' === $was ) {
			$r = FFWB_Pruefung::ergebnis_abholen();
			self::zurueck( 'ergebnis', is_wp_error( $r ) ? $r : null );
		}
		$r = FFWB_Pruefung::status_abfragen();
		self::zurueck( 'abgefragt', is_wp_error( $r ) ? $r : null );
	}

	/**
	 * Ergebnis von Hand eintragen. Baut dasselbe Format wie ein Adapter und prüft es genauso.
	 */
	public static function aktion_ergebnis() {
		check_admin_referer( 'ffwb_pruefung_ergebnis' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		$zurueck = isset( $_POST['ffwb_zurueck'] ) ? sanitize_key( wp_unslash( $_POST['ffwb_zurueck'] ) ) : '';
		$args    = '' !== $zurueck ? array( 'baustein' => $zurueck ) : array();
		$wahl    = isset( $_POST['ffwb_bausteine'] ) && is_array( $_POST['ffwb_bausteine'] ) ? array_map( 'absint', wp_unslash( $_POST['ffwb_bausteine'] ) ) : array();
		$frei    = isset( $_POST['ffwb_frei'] ) ? wp_kses_post( wp_unslash( $_POST['ffwb_frei'] ) ) : '';
		$hinw    = isset( $_POST['ffwb_hinweise'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ffwb_hinweise'] ) ) : '';
		$d       = FFWB_Pruefung::daten();
		$liste   = array();
		foreach ( $wahl as $id => $nr ) {
			$id = sanitize_key( $id );
			$f  = FFWB_Pruefung::fassung( $d, $id, $nr );
			$e  = array(
				'id'         => $id,
				'fassung'    => $nr,
				'pruefsumme' => $f ? $f['hash'] : '',
				'hinweise'   => $hinw,
			);
			if ( '' !== $frei && '' !== $zurueck ) {
				$e['freigegebener_text'] = $frei;
			}
			$liste[] = $e;
		}
		if ( ! $liste ) {
			self::zurueck( '', new WP_Error( 'ffwb_ergebnis', __( 'Please tick at least one text.', 'fines-finest-widerrufsbutton' ) ), $args );
		}
		$r = FFWB_Pruefung::ergebnis_uebernehmen(
			array(
				'geprueft_von' => isset( $_POST['ffwb_von'] ) ? sanitize_text_field( wp_unslash( $_POST['ffwb_von'] ) ) : '',
				'datum'        => isset( $_POST['ffwb_datum'] ) ? sanitize_text_field( wp_unslash( $_POST['ffwb_datum'] ) ) : '',
				'bausteine'    => $liste,
			),
			'manuell'
		);
		self::zurueck( 'ergebnis', is_wp_error( $r ) ? $r : null, $args );
	}

	/**
	 * Schalter Prüfvermerk.
	 */
	public static function aktion_vermerk() {
		check_admin_referer( 'ffwb_pruefung_vermerk' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		update_option( FFWB_Pruefung::OPTION_VERMERK, empty( $_POST['ffwb_vermerk'] ) ? 0 : 1, true );
		self::zurueck( 'vermerk' );
	}
}
