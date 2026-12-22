<?php
/**
 * Backend: Menü „Widerrufsbutton“ mit Reitern Einrichtung, Einstellungen, Einträge, Status.
 *
 * Weitere Reiter hängen sich über den Filter ffwb_admin_tabs an (Teil B: Rechtstexte und Prüfung).
 * Backend-Texte englisch im Quelltext, deutsch über languages/ (Du-Form).
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Backend.
 */
class FFWB_Admin {

	const SLUG = 'ffwb';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_ffwb_speichern', array( __CLASS__, 'speichern' ) );
		add_action( 'admin_post_ffwb_einrichten', array( __CLASS__, 'einrichten' ) );
		add_action( 'admin_post_ffwb_test', array( __CLASS__, 'test' ) );
		add_action( 'admin_post_ffwb_fuss_pruefen', array( __CLASS__, 'fuss_pruefen' ) );
		add_action( 'admin_post_ffwb_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_ffwb_loeschen', array( __CLASS__, 'loeschen' ) );
		add_action( 'admin_notices', array( __CLASS__, 'hinweise' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FFWB_FILE ), array( __CLASS__, 'links' ) );
	}

	/**
	 * Adresse eines Reiters.
	 *
	 * @param string $tab  Reiter.
	 * @param array  $args Weitere Parameter.
	 * @return string
	 */
	public static function url( $tab = 'einrichtung', $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Link „Einstellungen“ in der Pluginliste.
	 *
	 * @param array $l Links.
	 * @return array
	 */
	public static function links( $l ) {
		array_unshift( $l, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'fines-finest-widerrufsbutton' ) . '</a>' );
		return $l;
	}

	/**
	 * Menü.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Withdrawal button', 'fines-finest-widerrufsbutton' ),
			__( 'Withdrawal button', 'fines-finest-widerrufsbutton' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'seite' ),
			'dashicons-undo',
			81
		);
	}

	/**
	 * CSS nur auf der eigenen Seite.
	 *
	 * @param string $hook Seite.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'ffwb-admin', FFWB_URL . 'assets/css/ffwb-admin.css', array(), FFWB_VERSION );
		// Kopierknöpfe für Rechtstexte und Links zu Angeboten (gleiches Skript wie im Reiter Rechtstexte).
		if ( in_array( self::aktueller_tab(), array( 'einrichtung', 'einstellungen' ), true ) ) {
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
	}

	/**
	 * Reiter. Filter ffwb_admin_tabs: slug => array( 'title' => …, 'callback' => callable ).
	 *
	 * @return array
	 */
	public static function tabs() {
		$tabs = array(
			'einrichtung'   => array(
				'title'    => __( 'Setup', 'fines-finest-widerrufsbutton' ),
				'callback' => array( __CLASS__, 'tab_einrichtung' ),
			),
			'einstellungen' => array(
				'title'    => __( 'Settings', 'fines-finest-widerrufsbutton' ),
				'callback' => array( __CLASS__, 'tab_einstellungen' ),
			),
			'eintraege'     => array(
				'title'    => __( 'Entries', 'fines-finest-widerrufsbutton' ),
				'callback' => array( __CLASS__, 'tab_eintraege' ),
			),
			'status'        => array(
				'title'    => __( 'Status', 'fines-finest-widerrufsbutton' ),
				'callback' => array( __CLASS__, 'tab_status' ),
			),
		);
		$neu = FFWB_Hooks::sicher( 'ffwb_admin_tabs', fn() => apply_filters( 'ffwb_admin_tabs', $tabs ), $tabs );
		// Unbrauchbares Ergebnis eines Add-ons: Deine eigenen Reiter bleiben.
		$tabs = is_array( $neu ) ? $neu : $tabs;
		foreach ( $tabs as $k => $t ) {
			if ( ! is_array( $t ) || empty( $t['title'] ) || empty( $t['callback'] ) || ! is_callable( $t['callback'] ) ) {
				unset( $tabs[ $k ] );
			}
		}
		return $tabs;
	}

	/**
	 * Aktueller Reiter.
	 *
	 * @return string
	 */
	protected static function aktueller_tab() {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'einrichtung'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = self::tabs();
		return isset( $tabs[ $tab ] ) ? $tab : 'einrichtung';
	}

	/**
	 * Seite.
	 */
	public static function seite() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		FFWB_Install::maybe_upgrade( true );
		$tab  = self::aktueller_tab();
		$tabs = self::tabs();
		echo '<div class="wrap ffwb-admin">';
		echo '<h1>' . esc_html__( 'Withdrawal button', 'fines-finest-widerrufsbutton' ) . '</h1>';
		self::meldung();
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Sections', 'fines-finest-widerrufsbutton' ) . '">';
		foreach ( $tabs as $k => $t ) {
			echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $k ) ) . '"' . ( $k === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $t['title'] ) . '</a>';
		}
		echo '</nav><div class="ffwb-tab">';
		call_user_func( $tabs[ $tab ]['callback'] );
		echo '</div></div>';
	}

	/**
	 * Meldung nach einer Aktion.
	 */
	protected static function meldung() {
		$m = isset( $_GET['ffwb_meldung'] ) ? sanitize_key( wp_unslash( $_GET['ffwb_meldung'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $m ) {
			return;
		}
		$texte = array(
			'gespeichert'    => array( 'success', __( 'Settings saved.', 'fines-finest-widerrufsbutton' ) ),
			'fehler'         => array( 'error', __( 'Not saved. Please check the fields marked in red.', 'fines-finest-widerrufsbutton' ) ),
			'fuss_geprueft'  => array( 'success', __( 'Homepage checked again.', 'fines-finest-widerrufsbutton' ) ),
			'test_an'        => array( 'success', __( 'Test copy is on for two hours.', 'fines-finest-widerrufsbutton' ) ),
			'test_aus'       => array( 'success', __( 'Test copy is off.', 'fines-finest-widerrufsbutton' ) ),
			'test_ungueltig' => array( 'error', __( 'Test copy is off: the email address is not valid.', 'fines-finest-widerrufsbutton' ) ),
			'eingerichtet'   => array( 'success', __( 'Setup finished. Details below.', 'fines-finest-widerrufsbutton' ) ),
			'nicht_bereit'   => array( 'error', __( 'Fill in the settings first. Only then can the plugin create the page with your details.', 'fines-finest-widerrufsbutton' ) ),
		);
		$anzahl = isset( $_GET['ffwb_anzahl'] ) ? absint( $_GET['ffwb_anzahl'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		/* translators: %d: number of deleted entries */
		$texte['geloescht'] = array( 'success', sprintf( _n( '%d entry deleted.', '%d entries deleted.', $anzahl, 'fines-finest-widerrufsbutton' ), $anzahl ) );
		if ( ! isset( $texte[ $m ] ) ) {
			return;
		}
		echo '<div class="notice notice-' . esc_attr( $texte[ $m ][0] ) . '" id="ffwb-meldung-' . esc_attr( $m ) . '"><p>' . esc_html( $texte[ $m ][1] ) . '</p></div>';
		if ( 'gespeichert' === $m ) {
			$warn = get_transient( 'ffwb_warnungen_' . get_current_user_id() );
			if ( is_array( $warn ) && isset( $warn['postfach'] ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Note: the mailbox is not on the domain of this website. Confirmation emails may then land in spam. Use an address on your own domain if you can.', 'fines-finest-widerrufsbutton' ) . '</p></div>';
			}
			if ( is_array( $warn ) && isset( $warn['kontrast_haupt'] ) ) {
				/* translators: %s: contrast ratio, for example 3.2 */
				echo '<div class="notice notice-warning ffwb-warnung-kontrast"><p>' . esc_html( sprintf( __( 'Note: white text on the main colour is hard to read (contrast %s to 1, at least 4.5 to 1 is needed). Choose a darker main colour.', 'fines-finest-widerrufsbutton' ), number_format_i18n( (float) $warn['kontrast_haupt'], 1 ) ) ) . '</p></div>';
			}
			if ( is_array( $warn ) && isset( $warn['kontrast_text'] ) ) {
				/* translators: %s: contrast ratio, for example 3.2 */
				echo '<div class="notice notice-warning ffwb-warnung-kontrast"><p>' . esc_html( sprintf( __( 'Note: the text colour on the background colour is hard to read (contrast %s to 1, at least 4.5 to 1 is needed). Choose a darker text colour or a lighter background.', 'fines-finest-widerrufsbutton' ), number_format_i18n( (float) $warn['kontrast_text'], 1 ) ) ) . '</p></div>';
			}
			if ( is_array( $warn ) && ! empty( $warn['angebote_zeichen'] ) && is_array( $warn['angebote_zeichen'] ) ) {
				/* translators: %s: line numbers, for example 2, 5 */
				echo '<div class="notice notice-warning ffwb-warnung-zeichen"><p>' . esc_html( sprintf( __( 'Note: the plugin removed characters from the names of your offers, because < > and straight quotation marks are not possible there. Please check line %s.', 'fines-finest-widerrufsbutton' ), implode( ', ', array_map( 'intval', $warn['angebote_zeichen'] ) ) ) ) . '</p></div>';
			}
			if ( is_array( $warn ) && isset( $warn['seite_alt'] ) ) {
				echo '<div class="notice notice-warning ffwb-warnung-seite"><p>' . esc_html__( 'Your page "Vertrag widerrufen" still shows the old details. Open the page and adjust the text, or delete it and click "Create page" again.', 'fines-finest-widerrufsbutton' );
				$s = FFWB_Fuss::seite();
				if ( $s ) {
					echo ' <a href="' . esc_url( (string) get_edit_post_link( $s->ID, 'url' ) ) . '">' . esc_html__( 'Open page', 'fines-finest-widerrufsbutton' ) . '</a>';
				}
				echo '</p></div>';
			}
			delete_transient( 'ffwb_warnungen_' . get_current_user_id() );
		}
	}

	/**
	 * Fehlende Einstellungen als Text.
	 *
	 * @param string[] $codes Codes.
	 * @return string[]
	 */
	public static function fehlt_texte( $codes ) {
		$namen = array(
			'formular_id'       => __( 'Number of the Fluent form', 'fines-finest-widerrufsbutton' ),
			'postfach'          => __( 'Mailbox (still the example address)', 'fines-finest-widerrufsbutton' ),
			'absender'          => __( 'Sender name, company or sign-off (still example values)', 'fines-finest-widerrufsbutton' ),
			'vertragspartnerin' => __( 'Contracting party (still the example value)', 'fines-finest-widerrufsbutton' ),
			'anschrift'         => __( 'Address line (still the example address)', 'fines-finest-widerrufsbutton' ),
		);
		$out = array();
		foreach ( (array) $codes as $c ) {
			$out[] = isset( $namen[ $c ] ) ? $namen[ $c ] : $c;
		}
		return $out;
	}

	/**
	 * Ist die eigene Plugin-Seite offen (Menü „Widerrufsbutton“, alle Reiter)?
	 *
	 * @return bool
	 */
	public static function is_plugin_page() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && isset( $screen->id ) ) {
			return 'toplevel_page_' . self::SLUG === $screen->id;
		}
		return isset( $_GET['page'] ) && self::SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Darf das Plugin hier Hinweise zeigen? Nur auf der eigenen Seite und in der Plugin-Liste
	 * (Richtlinie 11 von wordpress.org: keine Hinweise auf fremden Backend-Seiten oder im Dashboard).
	 *
	 * @return bool
	 */
	public static function is_own_screen() {
		if ( self::is_plugin_page() ) {
			return true;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && isset( $screen->id ) && in_array( $screen->id, array( 'plugins', 'plugins-network' ), true );
	}

	/**
	 * Hinweise, nur auf der eigenen Seite und in der Plugin-Liste.
	 */
	public static function hinweise() {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_own_screen() ) {
			return;
		}
		$eigene = self::is_plugin_page();

		if ( FFWB_Snippet::kuerzlich() ) {
			echo '<div class="notice notice-warning ffwb-hinweis-snippet"><p><strong>' . esc_html__( 'Withdrawal button:', 'fines-finest-widerrufsbutton' ) . '</strong> ';
			if ( FFWB_Snippet::aktiv() ) {
				echo esc_html__( 'The old withdrawal button is still running on your website. It is a piece of code (snippet) in the plugin WPCode. As long as it is on, this plugin does nothing: it sends no emails and shows neither form nor link. How to switch over: open WPCode, find the entry and set the switch to off.', 'fines-finest-widerrufsbutton' );
			} else {
				// Läuft das Snippet nur auf der Website, sieht das Backend es nicht. Deshalb nur sagen, was feststeht.
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'The old withdrawal button last ran on %s. If you have switched it off since then, everything is done. If it is still on, switch it off in WPCode. This notice disappears 24 hours after the last run.', 'fines-finest-widerrufsbutton' ), wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), FFWB_Snippet::gesehen() ) ) );
			}
			if ( FFWB_Snippet::ist_aelter() ) {
				echo ' ' . esc_html__( 'The plugin has copied the form number, page address and mailbox. Enter your offers and colours in the settings yourself before you switch over.', 'fines-finest-widerrufsbutton' );
			}
			$fehlt = FFWB_Settings::fehlt();
			if ( $fehlt ) {
				/* translators: %s: list of missing settings */
				echo ' <strong>' . esc_html( sprintf( __( 'Before you do that, complete the settings, otherwise no confirmation goes out. Still missing: %s.', 'fines-finest-widerrufsbutton' ), implode( ', ', self::fehlt_texte( $fehlt ) ) ) ) . '</strong>';
				echo ' <a href="' . esc_url( self::url( 'einstellungen' ) ) . '">' . esc_html__( 'Complete the settings', 'fines-finest-widerrufsbutton' ) . '</a>';
			}
			if ( function_exists( 'WPCode' ) ) {
				echo ' <a href="' . esc_url( admin_url( 'admin.php?page=wpcode' ) ) . '">' . esc_html__( 'Open WPCode', 'fines-finest-widerrufsbutton' ) . '</a>';
			}
			echo '</p></div>';
		}

		$fehler = get_option( FFWB_Install::FEHLER_OPTION );
		if ( is_array( $fehler ) ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Withdrawal button:', 'fines-finest-widerrufsbutton' ) . '</strong> ';
			$tab_name = isset( $fehler['tabelle'] ) ? $fehler['tabelle'] : '';
			$tab_text = ! empty( $fehler['meldung'] ) ? $fehler['meldung'] : __( 'none', 'fines-finest-widerrufsbutton' );
			if ( 'eigen' === FFWB_Formular::art() ) {
				/* translators: 1: table name, 2: database message */
				$tab_satz = __( 'The table %1$s could not be created (message: %2$s). As long as it is missing, your page shows no form, only the note to withdraw by email. Pass this message on to your online marketer or your host.', 'fines-finest-widerrufsbutton' );
			} else {
				/* translators: 1: table name, 2: database message */
				$tab_satz = __( 'The table %1$s could not be created. Database message: %2$s. The plugin tries again on the next page load. Withdrawals still get the confirmation email, but they are not stored on the website.', 'fines-finest-widerrufsbutton' );
			}
			echo esc_html( sprintf( $tab_satz, $tab_name, $tab_text ) );
			echo '</p></div>';
		}

		if ( ! FFWB_Snippet::kuerzlich() && ! $eigene ) {
			$fehlt = FFWB_Settings::fehlt();
			if ( $fehlt ) {
				echo '<div class="notice notice-warning ffwb-hinweis-fehlt"><p><strong>' . esc_html__( 'Withdrawal button:', 'fines-finest-widerrufsbutton' ) . '</strong> ';
				/* translators: %s: list of missing settings */
				echo esc_html( sprintf( __( 'Still missing: %s.', 'fines-finest-widerrufsbutton' ), implode( ', ', self::fehlt_texte( $fehlt ) ) ) );
				echo ' <a href="' . esc_url( self::url( 'einstellungen' ) ) . '">' . esc_html__( 'Complete the settings', 'fines-finest-widerrufsbutton' ) . '</a></p></div>';
			}
		}

		if ( FFWB_Formular::ersatz() && ! FFWB_Snippet::kuerzlich() ) {
			echo '<div class="notice notice-error ffwb-hinweis-ersatz"><p><strong>' . esc_html__( 'Withdrawal button:', 'fines-finest-widerrufsbutton' ) . '</strong> ';
			echo esc_html__( 'Fluent Forms is switched off or the withdrawal form in Fluent Forms is missing. So that visitors can still withdraw, your page now shows the plugin\'s own form. The footer link stays. Switch Fluent Forms back on or choose the built-in form in the settings.', 'fines-finest-widerrufsbutton' );
			echo ' <a href="' . esc_url( self::url( 'einstellungen' ) ) . '">' . esc_html__( 'Settings', 'fines-finest-widerrufsbutton' ) . '</a></p></div>';
		}

		if ( get_transient( 'ffwb_aktiviert' ) && ! $eigene ) {
			delete_transient( 'ffwb_aktiviert' );
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Withdrawal button is active. First steps: fill in the settings, then click "Create page" on the Setup tab.', 'fines-finest-widerrufsbutton' );
			echo ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open setup', 'fines-finest-widerrufsbutton' ) . '</a></p></div>';
		}
	}

	/* ------------------------------------------------------------------ Einrichtung */

	/**
	 * Reiter Einrichtung.
	 */
	public static function tab_einrichtung() {
		$fehlt = FFWB_Settings::fehlt();
		echo '<div class="ffwb-karte ffwb-fehlt">';
		if ( $fehlt ) {
			echo '<h2>' . esc_html__( 'What is still missing', 'fines-finest-widerrufsbutton' ) . '</h2><ul>';
			foreach ( self::fehlt_texte( $fehlt ) as $f ) {
				echo '<li>' . esc_html( $f ) . '</li>';
			}
			echo '</ul><p><a class="button button-primary" href="' . esc_url( self::url( 'einstellungen' ) ) . '">' . esc_html__( 'Complete the settings', 'fines-finest-widerrufsbutton' ) . '</a></p>';
			echo '<p class="description">' . esc_html__( 'As long as something is missing, no confirmation email goes out. Withdrawals then trigger a warning to the admin email address.', 'fines-finest-widerrufsbutton' ) . '</p>';
		} else {
			echo '<h2>' . esc_html__( 'Settings are complete', 'fines-finest-widerrufsbutton' ) . '</h2>';
		}
		echo '</div>';

		self::status_box( true );

		$erg = get_transient( 'ffwb_einrichtung_' . get_current_user_id() );
		if ( is_array( $erg ) ) {
			delete_transient( 'ffwb_einrichtung_' . get_current_user_id() );
			echo '<div class="ffwb-karte ffwb-ergebnis" id="ffwb-ergebnis"><h2>' . esc_html__( 'Result of the setup', 'fines-finest-widerrufsbutton' ) . '</h2><ul>';
			foreach ( $erg as $teil ) {
				echo '<li>' . wp_kses_post( self::einrichtung_text( $teil ) ) . '</li>';
			}
			echo '</ul></div>';
		}

		$seite = FFWB_Fuss::seite();
		echo '<div class="ffwb-karte"><h2>' . esc_html__( 'Create page and form', 'fines-finest-widerrufsbutton' ) . '</h2>';
		if ( $seite ) {
			// Seite gibt es schon: öffnen statt neu anlegen.
			/* translators: %s: page status, for example published or draft */
			echo '<p>' . esc_html( sprintf( __( 'Your page "Vertrag widerrufen" exists (status: %s).', 'fines-finest-widerrufsbutton' ), self::seiten_status( $seite->post_status ) ) ) . '</p>';
			echo '<p><a class="button button-primary" id="ffwb-seite-oeffnen" href="' . esc_url( (string) get_edit_post_link( $seite->ID, 'url' ) ) . '">' . esc_html__( 'Open page', 'fines-finest-widerrufsbutton' ) . '</a></p>';
			if ( 'fluent' === FFWB_Settings::get( 'formular' ) && FFWB_Fluent::aktiv() && ! FFWB_Fluent::formular_ok() ) {
				// Fluent-Formular fehlt noch: Der Knopf legt nur das Formular an, die Seite bleibt.
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'ffwb_einrichten' );
				echo '<input type="hidden" name="action" value="ffwb_einrichten">';
				submit_button( __( 'Create Fluent form', 'fines-finest-widerrufsbutton' ), 'secondary', 'ffwb-einrichten', false );
				echo '</form>';
			}
		} else {
			echo '<p>' . esc_html__( 'Creates the page "Vertrag widerrufen" as a draft with the page text and the form. With Fluent Forms it also creates the form. Nothing is created twice: an existing page or form stays as it is.', 'fines-finest-widerrufsbutton' ) . '</p>';
			if ( self::gesperrt() ) {
				// Ohne vollständige Einstellungen stünden Beispielwerte im Seitentext.
				echo '<p class="ffwb-fehlertext" id="ffwb-einrichten-gesperrt">' . esc_html__( 'Fill in the settings first. Only then can the plugin create the page with your details.', 'fines-finest-widerrufsbutton' ) . '</p>';
				echo '<p><button type="button" class="button button-primary" disabled aria-describedby="ffwb-einrichten-gesperrt">' . esc_html__( 'Create page', 'fines-finest-widerrufsbutton' ) . '</button></p>';
			} else {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'ffwb_einrichten' );
				echo '<input type="hidden" name="action" value="ffwb_einrichten">';
				submit_button( __( 'Create page', 'fines-finest-widerrufsbutton' ), 'primary', 'ffwb-einrichten', false );
				echo '</form>';
			}
		}
		echo '<h3>' . esc_html__( 'Then', 'fines-finest-widerrufsbutton' ) . '</h3><ol>';
		echo '<li>' . esc_html__( 'Open the page, check it and publish it.', 'fines-finest-widerrufsbutton' ) . '</li>';
		echo '<li>' . esc_html__( 'If your website uses a cache plugin (for example WP Rocket, LiteSpeed Cache or WP Fastest Cache): the page "Vertrag widerrufen" must not be cached, and its JavaScript must not be delayed. If you are not sure how to set this, ask your online marketer.', 'fines-finest-widerrufsbutton' ) . '</li>';
		echo '<li>' . esc_html__( 'Add the paragraph below to the withdrawal policy and the privacy policy.', 'fines-finest-widerrufsbutton' ) . '</li>';
		echo '<li>' . esc_html__( 'Send one test withdrawal with the test copy switched on (Settings tab).', 'fines-finest-widerrufsbutton' ) . '</li>';
		echo '<li>' . esc_html__( 'Optional: enter your offers in the settings. People then choose their contract from a list, and you get finished links for your booking confirmations.', 'fines-finest-widerrufsbutton' ) . ' <a href="' . esc_url( self::url( 'einstellungen' ) . '#ffwb-angebote' ) . '">' . esc_html__( 'Enter offers', 'fines-finest-widerrufsbutton' ) . '</a></li>';
		echo '</ol></div>';

		echo '<div class="ffwb-karte ffwb-link-selbst"><h2>' . esc_html__( 'Place the link in the footer yourself', 'fines-finest-widerrufsbutton' ) . '</h2>';
		echo '<p>' . esc_html__( 'Optional. The plugin puts the link "Vertrag widerrufen" into your footer by itself. If you prefer a different spot in the footer, you have three ways. The automatic link then steps back.', 'fines-finest-widerrufsbutton' ) . '</p><ul>';
		echo '<li>' . esc_html__( 'Block: open your footer in the editor and add the block "Withdrawal link".', 'fines-finest-widerrufsbutton' ) . '</li>';
		echo '<li>' . esc_html__( 'Menu: under Appearance, Menus tick "Vertrag widerrufen" in the box "Withdrawal button" and add it to your footer menu.', 'fines-finest-widerrufsbutton' ) . '</li>';
		echo '<li>' . esc_html__( 'Navigation block: add a custom link with the address #ffwb-widerruf and the text "Vertrag widerrufen".', 'fines-finest-widerrufsbutton' ) . ' ' . esc_html__( 'Leave the address #ffwb-widerruf as it is. The plugin puts in the right one.', 'fines-finest-widerrufsbutton' ) . '</li>';
		echo '</ul></div>';

		echo '<div class="ffwb-karte"><h2>' . esc_html__( 'Texts for your legal pages', 'fines-finest-widerrufsbutton' ) . '</h2>';
		echo '<p class="ffwb-formulierungshilfe">' . esc_html__( 'Drafting aid, to be approved by you. This is not legal advice. Have the texts checked before you use them.', 'fines-finest-widerrufsbutton' ) . '</p>';
		foreach ( array(
			'belehrung_absatz' => __( 'Paragraph for the withdrawal policy', 'fines-finest-widerrufsbutton' ),
			'datenschutz'      => __( 'Paragraph for the privacy policy', 'fines-finest-widerrufsbutton' ),
			'muster_formular'  => __( 'Model withdrawal form', 'fines-finest-widerrufsbutton' ),
		) as $id => $titel ) {
			echo '<p><label for="ffwb-text-' . esc_attr( $id ) . '"><strong>' . esc_html( $titel ) . '</strong></label></p>';
			echo '<textarea id="ffwb-text-' . esc_attr( $id ) . '" class="large-text" rows="6" readonly>' . esc_textarea( FFWB_Texte::text( $id ) ) . '</textarea>';
			echo '<p class="ffwb-kopieren-zeile"><button type="button" class="button ffwb-kopieren" data-ffwb-ziel="ffwb-text-' . esc_attr( $id ) . '">' . esc_html__( 'Copy text', 'fines-finest-widerrufsbutton' ) . '</button> <span class="ffwb-kopiert" role="status"></span></p>';
		}
		echo '</div>';
	}

	/**
	 * Ist „Seite anlegen“ gesperrt? Ja, solange Angaben für den Seitentext fehlen. Die Nummer des
	 * Fluent-Formulars zählt nicht: Die legt der Knopf selbst an.
	 *
	 * @return bool
	 */
	public static function gesperrt() {
		return (bool) array_diff( FFWB_Settings::fehlt(), array( 'formular_id' ) );
	}

	/**
	 * Status einer Seite verständlich.
	 *
	 * @param string $status post_status.
	 * @return string
	 */
	public static function seiten_status( $status ) {
		$t = array(
			'publish' => __( 'published', 'fines-finest-widerrufsbutton' ),
			'draft'   => __( 'draft', 'fines-finest-widerrufsbutton' ),
			'pending' => __( 'waiting for review', 'fines-finest-widerrufsbutton' ),
			'private' => __( 'private', 'fines-finest-widerrufsbutton' ),
			'future'  => __( 'scheduled', 'fines-finest-widerrufsbutton' ),
		);
		return isset( $t[ $status ] ) ? $t[ $status ] : (string) $status;
	}

	/**
	 * Ergebnis eines Teils der Einrichtung als Text.
	 *
	 * @param array $t code, id, status, meldung.
	 * @return string HTML.
	 */
	protected static function einrichtung_text( $t ) {
		$id = isset( $t['id'] ) ? (int) $t['id'] : 0;
		switch ( isset( $t['code'] ) ? $t['code'] : '' ) {
			case 'seite_neu':
				/* translators: %s: link to edit the page */
				return sprintf( esc_html__( 'Page created as a draft: %s', 'fines-finest-widerrufsbutton' ), '<a href="' . esc_url( (string) get_edit_post_link( $id, 'url' ) ) . '">' . esc_html__( 'Open page', 'fines-finest-widerrufsbutton' ) . '</a>' );
			case 'seite_da':
				/* translators: 1: page status, 2: link to edit the page */
				return sprintf( esc_html__( 'The page already exists (status: %1$s). Nothing changed. %2$s', 'fines-finest-widerrufsbutton' ), esc_html( self::seiten_status( isset( $t['status'] ) ? $t['status'] : '' ) ), '<a href="' . esc_url( (string) get_edit_post_link( $id, 'url' ) ) . '">' . esc_html__( 'Open page', 'fines-finest-widerrufsbutton' ) . '</a>' );
			case 'seite_wartet':
				return esc_html__( 'Page not created: there is no Fluent form yet.', 'fines-finest-widerrufsbutton' );
			case 'seite_fehler':
				/* translators: %s: error message */
				return sprintf( esc_html__( 'The page could not be created: %s', 'fines-finest-widerrufsbutton' ), esc_html( isset( $t['meldung'] ) ? $t['meldung'] : '' ) );
			case 'eigen_ok':
				return esc_html__( 'Built-in form is ready.', 'fines-finest-widerrufsbutton' );
			case 'eigen_tabelle':
				return esc_html__( 'Built-in form: the database table is missing. See the note at the top.', 'fines-finest-widerrufsbutton' );
			case 'fluent_aus':
				return esc_html__( 'Fluent Forms is not active. Activate it or switch to the built-in form.', 'fines-finest-widerrufsbutton' );
			case 'formular_da':
				/* translators: %d: form number */
				return sprintf( esc_html__( 'Fluent form %d already exists. Nothing changed.', 'fines-finest-widerrufsbutton' ), $id );
			case 'formular_gefunden':
				/* translators: %d: form number */
				return sprintf( esc_html__( 'Found the existing Fluent form "Vertrag widerrufen" (number %d) and saved its number.', 'fines-finest-widerrufsbutton' ), $id );
			case 'formular_neu':
				/* translators: %s: link to the form */
				return sprintf( esc_html__( 'Fluent form created: %s', 'fines-finest-widerrufsbutton' ), '<a href="' . esc_url( admin_url( 'admin.php?page=fluent_forms&route=editor&form_id=' . $id ) ) . '">' . esc_html( sprintf( '#%d', $id ) ) . '</a>' );
			case 'formular_fehler':
				/* translators: %s: error message */
				return sprintf( esc_html__( 'The Fluent form could not be created: %s', 'fines-finest-widerrufsbutton' ), esc_html( isset( $t['meldung'] ) ? $t['meldung'] : '' ) );
		}
		return '';
	}

	/**
	 * Einrichtungsknopf.
	 */
	public static function einrichten() {
		check_admin_referer( 'ffwb_einrichten' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		if ( self::gesperrt() && ! FFWB_Fuss::seite() ) {
			wp_safe_redirect( self::url( 'einrichtung', array( 'ffwb_meldung' => 'nicht_bereit' ) ) );
			exit;
		}
		$erg = FFWB_Einrichtung::ausfuehren();
		set_transient( 'ffwb_einrichtung_' . get_current_user_id(), $erg, 300 );
		wp_safe_redirect( self::url( 'einrichtung', array( 'ffwb_meldung' => 'eingerichtet' ) ) . '#ffwb-ergebnis' );
		exit;
	}

	/* ------------------------------------------------------------------ Einstellungen */

	/**
	 * Felder der Einstellungsseite.
	 *
	 * @return array Abschnitte mit Feldern.
	 */
	public static function felder() {
		return array(
			array(
				'titel'  => __( 'Form', 'fines-finest-widerrufsbutton' ),
				'felder' => array(
					'formular'    => array(
						'typ'   => 'radio',
						'label' => __( 'Which form', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Built-in form: no other plugin needed, entries are stored here. Fluent Forms: for an existing Fluent form.', 'fines-finest-widerrufsbutton' ),
						'wahl'  => array(
							'eigen'  => __( 'Built-in form (recommended)', 'fines-finest-widerrufsbutton' ),
							'fluent' => __( 'Fluent Forms', 'fines-finest-widerrufsbutton' ),
						),
					),
					'formular_id' => array(
						'typ'   => 'zahl',
						'label' => __( 'Number of the Fluent form', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Only for Fluent Forms. The number is in the list of forms. Leave 0 and the Setup tab creates the form.', 'fines-finest-widerrufsbutton' ),
					),
					'seite_slug'  => array(
						'typ'   => 'text',
						'label' => __( 'Address of the page', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'The last part of the page address, top level only, for example vertrag-widerrufen.', 'fines-finest-widerrufsbutton' ),
					),
				),
			),
			array(
				'titel'  => __( 'Sender and email', 'fines-finest-widerrufsbutton' ),
				'felder' => array(
					'postfach'          => array(
						'typ'     => 'email',
						'pflicht' => true,
						'label'   => __( 'Mailbox', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Sender, reply address, blind copy and warnings. Use an address on the domain of this website.', 'fines-finest-widerrufsbutton' ),
					),
					'absender_name'     => array(
						'typ'     => 'text',
						'pflicht' => true,
						'label'   => __( 'Sender name', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'How the sender appears in the inbox of the person who withdraws.', 'fines-finest-widerrufsbutton' ),
					),
					'firma'             => array(
						'typ'     => 'text',
						'pflicht' => true,
						'label'   => __( 'Company', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Small line above the email heading and in the page text.', 'fines-finest-widerrufsbutton' ),
					),
					'vertragspartnerin' => array(
						'typ'     => 'text',
						'pflicht' => true,
						'label'   => __( 'Contracting party', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Who receives the withdrawal. Appears in step 2: "you send this statement to …".', 'fines-finest-widerrufsbutton' ),
					),
					'gruss_name'        => array(
						'typ'     => 'text',
						'pflicht' => true,
						'label'   => __( 'Sign-off name', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Signature under the email, for example a first name or "Dein Team von …".', 'fines-finest-widerrufsbutton' ),
					),
					'anschrift'         => array(
						'typ'     => 'text',
						'pflicht' => true,
						'label'   => __( 'Address line', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Footer of the email, parts separated by ·.', 'fines-finest-widerrufsbutton' ),
					),
					'brief_anschrift'   => array(
						'typ'   => 'text',
						'label' => __( 'Postal address', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'For the sentence "or by letter to …" on the page and for the model withdrawal form. Street, postcode and town only, without names. Leave empty to use the address line.', 'fines-finest-widerrufsbutton' ),
					),
				),
			),
			array(
				'titel'  => __( 'Tone', 'fines-finest-widerrufsbutton' ),
				'felder' => array(
					'ansprache' => array(
						'typ'   => 'radio',
						'label' => __( 'Form of address', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'As on the rest of the website.', 'fines-finest-widerrufsbutton' ),
						'wahl'  => array(
							'du'  => __( 'Informal (du)', 'fines-finest-widerrufsbutton' ),
							'sie' => __( 'Formal (Sie)', 'fines-finest-widerrufsbutton' ),
						),
					),
					'absender'  => array(
						'typ'   => 'radio',
						'label' => __( 'Speaking as', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'As on the rest of the website.', 'fines-finest-widerrufsbutton' ),
						'wahl'  => array(
							'ich' => __( 'I (ich)', 'fines-finest-widerrufsbutton' ),
							'wir' => __( 'We (wir)', 'fines-finest-widerrufsbutton' ),
						),
					),
				),
			),
			array(
				'titel'  => __( 'Offer', 'fines-finest-widerrufsbutton' ),
				'felder' => array(
					'angebot'          => array(
						'typ'   => 'mehrfach',
						'label' => __( 'Type of offer', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'What is sold online. Shapes the model withdrawal form and the privacy paragraph.', 'fines-finest-widerrufsbutton' ),
						'wahl'  => array(
							'dienstleistung' => __( 'Services', 'fines-finest-widerrufsbutton' ),
							'waren'          => __( 'Goods', 'fines-finest-widerrufsbutton' ),
							'digital'        => __( 'Digital content', 'fines-finest-widerrufsbutton' ),
							'kurs'           => __( 'Course', 'fines-finest-widerrufsbutton' ),
						),
					),
					'wort_vertrag'     => array(
						'typ'   => 'text',
						'label' => __( 'Word for the contract', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'The confirmation email says "deiner …" before this word. So only words with "die" in front fit, for example Buchung, Bestellung or Anmeldung.', 'fines-finest-widerrufsbutton' ),
					),
					'folge'            => array(
						'typ'   => 'text',
						'label' => __( 'What happens next', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'The confirmation email says: "How things continue with your booking and … I will tell you personally in the next few days." Your text fills the gap. For services, for example: einer Rückzahlung. For a shop: der Rücksendung und der Rückzahlung.', 'fines-finest-widerrufsbutton' ),
					),
					'datum_label'      => array(
						'typ'   => 'text',
						'label' => __( 'Label for the date', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'For example Gebucht am, Bestellt am or Angemeldet am.', 'fines-finest-widerrufsbutton' ),
					),
					'angebote'         => array(
						'typ'   => 'zeilen',
						'label' => __( 'Your offers to choose from', 'fines-finest-widerrufsbutton' ),
						/* translators: The vertical bar separates short code and name. */
						'hilfe' => __( 'Optional. Write each offer on its own line, the name is enough: Coaching package. In the form people then choose from this list. Whoever does not find their offer takes "Anderes oder ich weiß es nicht" and describes it. If the field stays empty, everyone types the contract themselves. When you save, the plugin puts a short code in front of each name. It is a short name for the link to the offer. You can change it: coaching | Coaching package. If you have already sent out a link, leave the short code as it is. If you have already had the texts checked, the form texts count as changed afterwards.', 'fines-finest-widerrufsbutton' ),
						'platzhalter' => __( 'Coaching package', 'fines-finest-widerrufsbutton' ) . "\n" . __( 'Online course spring', 'fines-finest-widerrufsbutton' ),
					),
					'vertrag_beispiel' => array(
						'typ'   => 'text',
						'label' => __( 'Example in the contract field', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Placeholder in the field, for example the name of an offer or an order number.', 'fines-finest-widerrufsbutton' ),
					),
					'zu_tun'           => array(
						'typ'   => 'text',
						'label' => __( 'To do after a withdrawal', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Only for Fluent Forms: appears in the notification to your mailbox.', 'fines-finest-widerrufsbutton' ),
					),
				),
			),
			array(
				'titel'  => __( 'Links', 'fines-finest-widerrufsbutton' ),
				'felder' => array(
					'impressum'   => array(
						'typ'   => 'text',
						'label' => __( 'Legal notice', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Path like /impressum/ or a full address starting with https://.', 'fines-finest-widerrufsbutton' ),
					),
					'datenschutz' => array(
						'typ'   => 'text',
						'label' => __( 'Privacy policy', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Path like /datenschutzerklaerung/ or a full address starting with https://.', 'fines-finest-widerrufsbutton' ),
					),
					'belehrung'   => array(
						'typ'   => 'text',
						'label' => __( 'Withdrawal policy', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Path like /widerrufsbelehrung/ or a full address starting with https://.', 'fines-finest-widerrufsbutton' ),
					),
				),
			),
			array(
				'titel'  => __( 'Design', 'fines-finest-widerrufsbutton' ),
				'felder' => array(
					'farbe_haupt'   => array(
						'typ'   => 'farbe',
						'label' => __( 'Main colour', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Headings, buttons, borders. Use a dark colour: white text on it must be easy to read.', 'fines-finest-widerrufsbutton' ),
					),
					'farbe_flaeche' => array(
						'typ'   => 'farbe',
						'label' => __( 'Background colour', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Background of the boxes and of the email.', 'fines-finest-widerrufsbutton' ),
					),
					'farbe_akzent'  => array(
						'typ'   => 'farbe',
						'label' => __( 'Accent colour', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Line at the top of the email.', 'fines-finest-widerrufsbutton' ),
					),
					'farbe_text'    => array(
						'typ'   => 'farbe',
						'label' => __( 'Text colour', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Body text of the form and the email.', 'fines-finest-widerrufsbutton' ),
					),
					'schrift_titel' => array(
						'typ'   => 'text',
						'label' => __( 'Font of the email heading', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Letters, digits, comma, space and hyphen only, for example Georgia, serif.', 'fines-finest-widerrufsbutton' ),
						'experte' => true,
					),
					'gestaltung'    => array(
						'typ'   => 'radio',
						'label' => __( 'Form styling', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Full: layout and colours. Layout only: your theme sets colours and fonts. None: your theme does everything.', 'fines-finest-widerrufsbutton' ),
						'wahl'  => array(
							'voll'   => __( 'Full', 'fines-finest-widerrufsbutton' ),
							'layout' => __( 'Layout only', 'fines-finest-widerrufsbutton' ),
							'keine'  => __( 'None', 'fines-finest-widerrufsbutton' ),
						),
					),
					'css_klasse'    => array(
						'typ'   => 'text',
						'label' => __( 'Extra CSS classes', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Optional. Classes for the form container, separated by spaces.', 'fines-finest-widerrufsbutton' ),
						'experte' => true,
					),
					'fuss_ziel'     => array(
						'typ'   => 'text',
						'label' => __( 'Footer target', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Leave empty if the footer is a footer element with a legal notice link. With Oxygen enter the ID of the footer area, for example #div_block-12-34. You can also place the link yourself: with the block "Withdrawal link", the shortcode [fines_finest_widerrufslink] or as a menu item under Appearance, Menus. The automatic link then steps back.', 'fines-finest-widerrufsbutton' ),
						'experte' => true,
					),
					'fuss_stil'     => array(
						'typ'   => 'radio',
						'label' => __( 'Footer link style', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Bold stands out and has a large tap area (recommended). Like neighbours looks the same as the other links.', 'fines-finest-widerrufsbutton' ),
						'experte' => true,
						'wahl'  => array(
							'fett'         => __( 'Bold (recommended)', 'fines-finest-widerrufsbutton' ),
							'wie_nachbarn' => __( 'Like neighbouring links', 'fines-finest-widerrufsbutton' ),
						),
					),
				),
			),
			array(
				'experte' => true,
				'titel'   => __( 'Protection against misuse', 'fines-finest-widerrufsbutton' ),
				'hilfe'  => __( 'Limits for automatic confirmations. Only change them if real withdrawals are being held back.', 'fines-finest-widerrufsbutton' ),
				'felder' => array(
					'bremse_ip_stunde'        => array(
						'typ'   => 'zahl',
						'label' => __( 'Per connection and hour', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Confirmations for submissions from the same internet connection within one hour.', 'fines-finest-widerrufsbutton' ),
					),
					'bremse_ip_tag'           => array(
						'typ'   => 'zahl',
						'label' => __( 'Per connection and day', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'The same within one day.', 'fines-finest-widerrufsbutton' ),
					),
					'bremse_adresse_tag'      => array(
						'typ'   => 'zahl',
						'label' => __( 'Per email address and day', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Confirmations to the same address within one day.', 'fines-finest-widerrufsbutton' ),
					),
					'bremse_gesamt_stunde'    => array(
						'typ'   => 'zahl',
						'label' => __( 'In total per hour', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'All confirmations within one hour.', 'fines-finest-widerrufsbutton' ),
					),
					'bremse_gesamt_tag'       => array(
						'typ'   => 'zahl',
						'label' => __( 'In total per day', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'All confirmations within one day.', 'fines-finest-widerrufsbutton' ),
					),
					'bremse_warnungen_stunde' => array(
						'typ'   => 'zahl',
						'label' => __( 'Warnings per hour', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Single warnings to your mailbox. Anything above comes in a summary report.', 'fines-finest-widerrufsbutton' ),
					),
					'hinter_proxy'            => array(
						'typ'   => 'haken',
						'label' => __( 'Website runs behind a proxy or CDN (for example Cloudflare)', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Off by default. Only switch it on if your website really runs behind such a service. Then many visitors share one address. The form then no longer turns visitors away when many withdrawals arrive from one address. It saves them, and you confirm them by hand. Above a hard limit it still asks visitors to withdraw by email. Better: have the filter ffwb_client_ip set up.', 'fines-finest-widerrufsbutton' ),
					),
				),
			),
			array(
				'titel'  => __( 'Uninstall', 'fines-finest-widerrufsbutton' ),
				'felder' => array(
					'eintraege_loeschen' => array(
						'typ'   => 'haken',
						'label' => __( 'Delete entries when the plugin is deleted', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Off by default. The entries are the proof of withdrawals. With the tick the menu items "Vertrag widerrufen" that you added through the plugin go as well. Settings are always removed when the plugin is deleted.', 'fines-finest-widerrufsbutton' ),
					),
				),
			),
		);
	}

	/**
	 * Fehlertext je Code.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	protected static function fehler_text( $code ) {
		if ( false !== strpos( (string) $code, ',' ) ) {
			// Mehrere fehlerhafte Zeilen in der Liste der Angebote.
			return implode( "\n", array_map( array( __CLASS__, 'fehler_text' ), explode( ',', (string) $code ) ) );
		}
		$t = array(
			'email'    => __( 'Please enter a valid email address.', 'fines-finest-widerrufsbutton' ),
			'link'     => __( 'Please enter a path starting with / or an address starting with https://.', 'fines-finest-widerrufsbutton' ),
			'slug'     => __( 'Lowercase letters, digits and hyphens only.', 'fines-finest-widerrufsbutton' ),
			'farbe'    => __( 'Please enter a hex colour like #103F46.', 'fines-finest-widerrufsbutton' ),
			'schrift'  => __( 'Letters, digits, comma, space and hyphen only.', 'fines-finest-widerrufsbutton' ),
			'selektor' => __( 'This is not a valid CSS selector for the footer.', 'fines-finest-widerrufsbutton' ),
			'klasse'   => __( 'Letters, digits, hyphen, underscore and spaces only.', 'fines-finest-widerrufsbutton' ),
			'zahl'     => __( 'Please enter a whole number of 1 or more.', 'fines-finest-widerrufsbutton' ),
			'wahl'     => __( 'Please choose one of the options.', 'fines-finest-widerrufsbutton' ),
		);
		if ( isset( $t[ $code ] ) ) {
			return $t[ $code ];
		}
		// Fehler in einer Zeile der Angebote: „grund|Zeile“.
		$teile = explode( '|', (string) $code, 2 );
		$zeile = isset( $teile[1] ) ? (int) $teile[1] : 0;
		switch ( $teile[0] ) {
			case 'angebote_kennung':
				/* translators: %d: line number */
				return sprintf( __( 'Line %d: The short code may only contain letters without umlauts, digits, hyphen and underscore, at most 60 characters. It starts with a letter or digit.', 'fines-finest-widerrufsbutton' ), $zeile );
			case 'angebote_name':
				/* translators: %d: line number */
				return sprintf( __( 'Line %d: The name of the offer is missing.', 'fines-finest-widerrufsbutton' ), $zeile );
			case 'angebote_lang':
				/* translators: %d: line number */
				return sprintf( __( 'Line %d: The name is too long. At most 100 characters are possible.', 'fines-finest-widerrufsbutton' ), $zeile );
			case 'angebote_doppelt':
				/* translators: %d: line number */
				return sprintf( __( 'Line %d: This offer is already further up in the list.', 'fines-finest-widerrufsbutton' ), $zeile );
			case 'angebote_kennung_doppelt':
				/* translators: %d: line number */
				return sprintf( __( 'Line %d: This short code (the part before the bar) is already used further up. Choose another one.', 'fines-finest-widerrufsbutton' ), $zeile );
			case 'angebote_anfang':
				/* translators: %d: line number */
				return sprintf( __( 'Line %d: The name starts with another offer and a colon. The form could mix up the two. Use a comma instead of the colon, for example.', 'fines-finest-widerrufsbutton' ), $zeile );
			case 'angebote_viele':
				/* translators: %d: line number */
				return sprintf( __( 'Line %d: Too many offers, at most 100 are possible.', 'fines-finest-widerrufsbutton' ), $zeile );
		}
		return (string) $code;
	}

	/**
	 * Reiter Einstellungen.
	 */
	public static function tab_einstellungen() {
		$entwurf = get_transient( 'ffwb_formular_' . get_current_user_id() );
		delete_transient( 'ffwb_formular_' . get_current_user_id() );
		$werte  = FFWB_Settings::all();
		$fehler = array();
		if ( is_array( $entwurf ) && isset( $entwurf['werte'], $entwurf['fehler'] ) ) {
			$werte  = array_merge( $werte, (array) $entwurf['werte'] );
			$fehler = (array) $entwurf['fehler'];
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ffwb-einstellungen" novalidate>';
		wp_nonce_field( 'ffwb_speichern' );
		echo '<input type="hidden" name="action" value="ffwb_speichern">';
		echo '<input type="hidden" name="ffwb[angebot][]" value="">';

		// Felder für Fachleute kommen gesammelt in einen zugeklappten Bereich.
		$experten = array();
		foreach ( self::felder() as $abschnitt ) {
			if ( ! empty( $abschnitt['experte'] ) ) {
				$experten[] = $abschnitt;
				continue;
			}
			$normal = array();
			$fach   = array();
			foreach ( $abschnitt['felder'] as $k => $f ) {
				if ( empty( $f['experte'] ) ) {
					$normal[ $k ] = $f;
				} else {
					$fach[ $k ] = $f;
				}
			}
			if ( $fach ) {
				$experten[] = array(
					'titel'  => $abschnitt['titel'],
					'felder' => $fach,
				);
			}
			self::abschnitt( $abschnitt['titel'], isset( $abschnitt['hilfe'] ) ? $abschnitt['hilfe'] : '', $normal, $werte, $fehler );
		}
		$offen = false;
		foreach ( $experten as $abschnitt ) {
			if ( array_intersect_key( $fehler, $abschnitt['felder'] ) || ( isset( $abschnitt['felder']['bremse_ip_stunde'] ) && preg_grep( '/^bremse_/', array_keys( $fehler ) ) ) ) {
				$offen = true;
			}
		}
		echo '<details class="ffwb-experten"' . ( $offen ? ' open' : '' ) . '><summary>' . esc_html__( 'For your online marketer', 'fines-finest-widerrufsbutton' ) . '</summary>';
		echo '<p class="description">' . esc_html__( 'You normally do not need to change these fields.', 'fines-finest-widerrufsbutton' ) . '</p>';
		foreach ( $experten as $abschnitt ) {
			self::abschnitt( $abschnitt['titel'], isset( $abschnitt['hilfe'] ) ? $abschnitt['hilfe'] : '', $abschnitt['felder'], $werte, $fehler );
		}
		echo '</details>';
		submit_button( __( 'Save settings', 'fines-finest-widerrufsbutton' ), 'primary', 'ffwb-speichern' );
		echo '</form>';

		// Test-Schalter.
		$test = FFWB_Kern::test_adresse();
		$t    = get_option( 'ffwb_test' );
		echo '<div class="ffwb-karte" id="ffwb-test"><h2>' . esc_html__( 'Test copy', 'fines-finest-widerrufsbutton' ) . '</h2>';
		echo '<p>' . esc_html__( 'Sends an extra blind copy of every confirmation to the address below. It switches itself off after two hours at the latest.', 'fines-finest-widerrufsbutton' ) . '</p>';
		if ( '' !== $test && is_array( $t ) ) {
			/* translators: 1: email address, 2: time */
			echo '<p><strong>' . esc_html( sprintf( __( 'On: copy goes to %1$s until %2$s.', 'fines-finest-widerrufsbutton' ), $test, wp_date( 'd.m.Y H:i', (int) $t['bis'] ) ) ) . '</strong></p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ffwb_test' );
		echo '<input type="hidden" name="action" value="ffwb_test">';
		echo '<p><label for="ffwb-test-adresse">' . esc_html__( 'Address for the test copy', 'fines-finest-widerrufsbutton' ) . '</label><br>';
		echo '<input type="email" class="regular-text" id="ffwb-test-adresse" name="ffwb_test_adresse" value="' . esc_attr( $test ) . '"></p>';
		echo '<p>';
		submit_button( __( 'Switch on for two hours', 'fines-finest-widerrufsbutton' ), 'secondary', 'ffwb-test-an', false );
		echo ' ';
		submit_button( __( 'Switch off', 'fines-finest-widerrufsbutton' ), 'secondary', 'ffwb-test-aus', false );
		echo '</p></form></div>';
	}

	/**
	 * Ein Abschnitt mit Feldern als Karte.
	 *
	 * @param string $titel  Überschrift.
	 * @param string $hilfe  Hilfetext.
	 * @param array  $felder Felder.
	 * @param array  $werte  Werte.
	 * @param array  $fehler Fehler je Feld.
	 */
	protected static function abschnitt( $titel, $hilfe, $felder, $werte, $fehler ) {
		echo '<div class="ffwb-karte"><h2>' . esc_html( $titel ) . '</h2>';
		if ( '' !== $hilfe ) {
			echo '<p class="description">' . esc_html( $hilfe ) . '</p>';
		}
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $felder as $k => $f ) {
			$fk = 0 === strpos( $k, 'bremse_' ) ? 'bremse_' . substr( $k, 7 ) : $k;
			self::feld( $k, $f, $werte, isset( $fehler[ $fk ] ) ? $fehler[ $fk ] : '' );
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Ein Feld.
	 *
	 * @param string $k      Schlüssel.
	 * @param array  $f      Feld.
	 * @param array  $werte  Werte.
	 * @param string $fehler Fehlercode.
	 */
	protected static function feld( $k, $f, $werte, $fehler ) {
		$id   = 'ffwb-' . str_replace( '_', '-', $k );
		$name = 'ffwb[' . $k . ']';
		$wert = isset( $werte[ $k ] ) ? $werte[ $k ] : '';
		if ( 0 === strpos( $k, 'bremse_' ) ) {
			$bk   = substr( $k, 7 );
			$name = 'ffwb[bremse][' . $bk . ']';
			$wert = isset( $werte['bremse'][ $bk ] ) ? $werte['bremse'][ $bk ] : '';
		}
		$besch = $id . '-hilfe' . ( $fehler ? ' ' . $id . '-fehler' : '' );
		$inv   = $fehler ? ' aria-invalid="true"' : '';

		echo '<tr class="' . ( $fehler ? 'ffwb-feld-fehler' : '' ) . '"><th scope="row">';
		if ( in_array( $f['typ'], array( 'radio', 'mehrfach' ), true ) ) {
			echo esc_html( $f['label'] );
		} else {
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] );
			if ( ! empty( $f['pflicht'] ) ) {
				echo ' <span class="ffwb-pflicht">' . esc_html__( '(required)', 'fines-finest-widerrufsbutton' ) . '</span>';
			}
			echo '</label>';
		}
		echo '</th><td>';
		switch ( $f['typ'] ) {
			case 'radio':
				echo '<fieldset aria-describedby="' . esc_attr( $besch ) . '"><legend class="screen-reader-text">' . esc_html( $f['label'] ) . '</legend>';
				foreach ( $f['wahl'] as $wk => $wl ) {
					echo '<label class="ffwb-wahl"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $wk ) . '"' . checked( (string) $wert, (string) $wk, false ) . '> ' . esc_html( $wl ) . '</label>';
				}
				echo '</fieldset>';
				break;
			case 'mehrfach':
				echo '<fieldset aria-describedby="' . esc_attr( $besch ) . '"><legend class="screen-reader-text">' . esc_html( $f['label'] ) . '</legend>';
				foreach ( $f['wahl'] as $wk => $wl ) {
					echo '<label class="ffwb-wahl"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $wk ) . '"' . checked( in_array( $wk, (array) $wert, true ), true, false ) . '> ' . esc_html( $wl ) . '</label>';
				}
				echo '</fieldset>';
				break;
			case 'haken':
				echo '<label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $wert ), true, false ) . ' aria-describedby="' . esc_attr( $besch ) . '"> ' . esc_html__( 'Yes', 'fines-finest-widerrufsbutton' ) . '</label>';
				break;
			case 'zeilen':
				echo '<textarea class="large-text ffwb-zeilen" rows="6" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( isset( $f['platzhalter'] ) ? $f['platzhalter'] : '' ) . '" aria-describedby="' . esc_attr( $besch ) . '"' . $inv . '>' . esc_textarea( FFWB_Angebote::als_text( $wert ) ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inv ist ein fester String.
				break;
			case 'zahl':
				echo '<input type="number" min="0" step="1" class="small-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $wert ) . '" aria-describedby="' . esc_attr( $besch ) . '"' . $inv . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inv ist ein fester String.
				break;
			case 'farbe':
				echo '<input type="text" class="ffwb-farbe" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $wert ) . '" maxlength="7" aria-describedby="' . esc_attr( $besch ) . '"' . $inv . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inv ist ein fester String.
				if ( preg_match( '/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/D', (string) $wert ) ) {
					echo ' <span class="ffwb-farbprobe" style="background:' . esc_attr( (string) $wert ) . ';"></span>';
				}
				break;
			default:
				echo '<input type="' . ( 'email' === $f['typ'] ? 'email' : 'text' ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $wert ) . '" aria-describedby="' . esc_attr( $besch ) . '"' . $inv . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inv ist ein fester String.
		}
		echo '<p class="description" id="' . esc_attr( $id ) . '-hilfe">' . esc_html( $f['hilfe'] ) . '</p>';
		if ( $fehler ) {
			echo '<p class="ffwb-fehlertext" id="' . esc_attr( $id ) . '-fehler">' . nl2br( esc_html( self::fehler_text( $fehler ) ) ) . '</p>';
		}
		if ( 'angebote' === $k ) {
			self::angebote_links();
		}
		echo '</td></tr>';
	}

	/**
	 * Fertige Links zu den gespeicherten Angeboten.
	 */
	protected static function angebote_links() {
		$liste = FFWB_Angebote::liste();
		$live  = '' !== FFWB_Angebote::link();
		echo '<div class="ffwb-angebote-links"><h3>' . esc_html__( 'Finished links to your offers', 'fines-finest-widerrufsbutton' ) . '</h3>';
		if ( ! $liste ) {
			echo '<p>' . esc_html__( 'Save the list, then the finished links appear here.', 'fines-finest-widerrufsbutton' ) . '</p></div>';
			return;
		}
		if ( ! $live ) {
			echo '<p>' . ( FFWB_Plugin::still() ? esc_html__( 'The links appear here as soon as the old withdrawal button is switched off.', 'fines-finest-widerrufsbutton' ) : esc_html__( 'The links appear here as soon as your page "Vertrag widerrufen" is visible to everyone.', 'fines-finest-widerrufsbutton' ) ) . '</p></div>';
			return;
		}
		echo '<p class="description">' . esc_html__( 'Put such a link into your booking confirmation, for example. The offer is then already selected in the form.', 'fines-finest-widerrufsbutton' ) . '</p><ul>';
		$i = 0;
		foreach ( $liste as $kennung => $name ) {
			++$i;
			$id = 'ffwb-angebot-link-' . $i;
			/* translators: %s: name of the offer */
			$ansage = sprintf( __( 'Copy link to %s', 'fines-finest-widerrufsbutton' ), $name );
			echo '<li><label for="' . esc_attr( $id ) . '">' . esc_html( $name ) . '</label>';
			echo '<input type="text" readonly class="large-text code" id="' . esc_attr( $id ) . '" value="' . esc_url( FFWB_Angebote::link( (string) $kennung ) ) . '">';
			echo '<button type="button" class="button ffwb-kopieren" data-ffwb-ziel="' . esc_attr( $id ) . '" aria-label="' . esc_attr( $ansage ) . '">' . esc_html__( 'Copy link', 'fines-finest-widerrufsbutton' ) . '</button> <span class="ffwb-kopiert" role="status"></span></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Speichern der Einstellungen.
	 */
	public static function speichern() {
		check_admin_referer( 'ffwb_speichern' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		$roh = isset( $_POST['ffwb'] ) && is_array( $_POST['ffwb'] ) ? map_deep( wp_unslash( $_POST['ffwb'] ), array( __CLASS__, 'roh_wert' ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- roh_wert() bereinigt, pruefen() prüft jedes Feld.
		if ( isset( $roh['angebot'] ) && is_array( $roh['angebot'] ) ) {
			$roh['angebot'] = array_values( array_filter( $roh['angebot'], 'strlen' ) );
		}
		$erg    = FFWB_Settings::pruefen( $roh );
		$fehler = array();
		foreach ( $erg['fehler'] as $k => $code ) {
			$fehler[ $k ] = $code;
		}
		if ( $fehler ) {
			$werte = $roh;
			if ( isset( $roh['bremse'] ) && is_array( $roh['bremse'] ) ) {
				$werte['bremse'] = $roh['bremse'];
			}
			set_transient(
				'ffwb_formular_' . get_current_user_id(),
				array(
					'werte'  => $werte,
					'fehler' => $fehler,
				),
				600
			);
			wp_safe_redirect( self::url( 'einstellungen', array( 'ffwb_meldung' => 'fehler' ) ) . '#ffwb-' . str_replace( '_', '-', (string) key( $fehler ) ) );
			exit;
		}
		$text_vorher = FFWB_Texte::seite();
		FFWB_Settings::speichern( $erg['werte'] );
		delete_transient( FFWB_Fuss::HTML_TRANSIENT );
		$warn = (array) $erg['warnungen'];
		// Der Seitentext steht fest in der Seite. Ändern ihn die neuen Angaben, bleibt die Seite beim alten Stand.
		$seite = FFWB_Fuss::seite();
		if ( $seite && FFWB_Texte::seite() !== $text_vorher ) {
			$warn['seite_alt'] = 1;
		}
		set_transient( 'ffwb_warnungen_' . get_current_user_id(), $warn, 600 );
		wp_safe_redirect( self::url( 'einstellungen', array( 'ffwb_meldung' => 'gespeichert' ) ) );
		exit;
	}

	/**
	 * Rohwert: nur Steuerzeichen raus (die genaue Prüfung macht FFWB_Settings::pruefen()).
	 *
	 * @param mixed $v Wert.
	 * @return string
	 */
	public static function roh_wert( $v ) {
		$v = is_scalar( $v ) ? (string) $v : '';
		return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_check_invalid_utf8( $v, true ) );
	}

	/**
	 * Test-Schalter.
	 */
	public static function test() {
		check_admin_referer( 'ffwb_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		if ( isset( $_POST['ffwb-test-aus'] ) ) {
			FFWB_Kern::test_setzen( '' );
			$m = 'test_aus';
		} else {
			$a = isset( $_POST['ffwb_test_adresse'] ) ? sanitize_text_field( wp_unslash( $_POST['ffwb_test_adresse'] ) ) : '';
			$m = FFWB_Kern::test_setzen( $a, 2 * HOUR_IN_SECONDS ) ? 'test_an' : 'test_ungueltig';
		}
		wp_safe_redirect( self::url( 'einstellungen', array( 'ffwb_meldung' => $m ) ) . '#ffwb-test' );
		exit;
	}

	/* ------------------------------------------------------------------ Einträge */

	/**
	 * Reiter Einträge.
	 */
	public static function tab_eintraege() {
		if ( ! FFWB_Install::ready() ) {
			echo '<p>' . esc_html__( 'The database table is missing. See the note at the top.', 'fines-finest-widerrufsbutton' ) . '</p>';
			return;
		}
		$id = isset( $_GET['eintrag'] ) ? absint( $_GET['eintrag'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $id ) {
			self::eintrag_detail( $id );
			return;
		}
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = in_array( $status, array( 'eingang', 'spam' ), true ) ? $status : '';
		$seite  = isset( $_GET['seite'] ) ? max( 1, absint( $_GET['seite'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pro    = 50;

		echo '<ul class="subsubsub">';
		$filter = array(
			''        => __( 'All', 'fines-finest-widerrufsbutton' ),
			'eingang' => __( 'Withdrawals', 'fines-finest-widerrufsbutton' ),
			'spam'    => __( 'Spam', 'fines-finest-widerrufsbutton' ),
		);
		$i      = 0;
		foreach ( $filter as $k => $label ) {
			echo '<li>' . ( $i ? ' | ' : '' ) . '<a href="' . esc_url( self::url( 'eintraege', $k ? array( 'status' => $k ) : array() ) ) . '"' . ( $k === $status ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . (int) FFWB_Eintraege::anzahl( $k ) . ')</span></a></li>';
			++$i;
		}
		echo '</ul><div class="clear"></div>';

		$liste = FFWB_Eintraege::liste( $status, $seite, $pro );
		if ( ! $liste ) {
			if ( '' === $status ) {
				self::eintraege_leer();
			} else {
				echo '<p>' . esc_html__( 'No entries yet.', 'fines-finest-widerrufsbutton' ) . '</p>';
			}
			return;
		}

		echo '<div class="ffwb-eintraege-knoepfe">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ffwb-export">';
		wp_nonce_field( 'ffwb_export' );
		echo '<input type="hidden" name="action" value="ffwb_export"><input type="hidden" name="status" value="' . esc_attr( $status ) . '">';
		submit_button( __( 'Export as CSV', 'fines-finest-widerrufsbutton' ), 'secondary', 'ffwb-export', false );
		echo '</form>';
		$spam = FFWB_Eintraege::anzahl( 'spam' );
		if ( $spam > 0 ) {
			/* translators: %d: number of spam entries */
			$frage = sprintf( _n( 'Delete %d spam entry for good? This cannot be undone.', 'Delete all %d spam entries for good? This cannot be undone.', $spam, 'fines-finest-widerrufsbutton' ), $spam );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ffwb-spam-loeschen" onsubmit="return window.confirm(' . esc_attr( wp_json_encode( $frage ) ) . ');">';
			wp_nonce_field( 'ffwb_loeschen' );
			echo '<input type="hidden" name="action" value="ffwb_loeschen"><input type="hidden" name="alle_spam" value="1">';
			submit_button( __( 'Delete all spam entries', 'fines-finest-widerrufsbutton' ), 'delete', 'ffwb-spam-loeschen', false );
			echo '</form>';
		}
		echo '</div>';
		echo '<p class="description">' . esc_html__( 'Spam entries are deleted automatically after 30 days. Real withdrawals stay: they are the proof of the withdrawal.', 'fines-finest-widerrufsbutton' ) . '</p>';

		echo '<div class="ffwb-tabelle-huelle"><table class="widefat striped ffwb-tabelle ffwb-eintraege"><thead><tr>';
		foreach ( array(
			__( 'No.', 'fines-finest-widerrufsbutton' ),
			__( 'Received', 'fines-finest-widerrufsbutton' ),
			__( 'Name', 'fines-finest-widerrufsbutton' ),
			__( 'Email', 'fines-finest-widerrufsbutton' ),
			__( 'Contract', 'fines-finest-widerrufsbutton' ),
			__( 'Confirmation', 'fines-finest-widerrufsbutton' ),
			__( 'Source', 'fines-finest-widerrufsbutton' ),
			__( 'Actions', 'fines-finest-widerrufsbutton' ),
		) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $liste as $z ) {
			$name = trim( $z['vorname'] . ' ' . $z['nachname'] );
			$link = self::url( 'eintraege', array( 'eintrag' => (int) $z['id'] ) );
			echo '<tr><td><a href="' . esc_url( $link ) . '">#' . (int) $z['id'] . '</a>' . ( 'spam' === $z['status'] ? ' <span class="ffwb-marke">' . esc_html__( 'Spam', 'fines-finest-widerrufsbutton' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( FFWB_Eintraege::zeit_lokal( $z['eingang_gmt'] ) ) . '</td>';
			if ( 'fluent' === $z['quelle'] ) {
				echo '<td colspan="3">' . self::fluent_link( (int) $z['fluent_entry_id'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fluent_link() escapt.
			} else {
				echo '<td><a href="' . esc_url( $link ) . '">' . esc_html( '' !== $name ? $name : '#' . (int) $z['id'] ) . '</a></td><td>' . esc_html( $z['email'] ) . '</td><td>' . esc_html( $z['vertrag'] ) . '</td>';
			}
			echo '<td>' . esc_html( self::bestaetigung_text( $z ) ) . '</td>';
			echo '<td>' . esc_html( 'fluent' === $z['quelle'] ? 'Fluent Forms' : __( 'Built-in form', 'fines-finest-widerrufsbutton' ) ) . '</td>';
			echo '<td>' . self::loeschen_knopf( $z ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- loeschen_knopf() escapt.
		}
		echo '</tbody></table></div>';

		$gesamt = FFWB_Eintraege::anzahl( $status );
		if ( $gesamt > $pro ) {
			echo '<p class="ffwb-seiten">';
			$seiten = (int) ceil( $gesamt / $pro );
			for ( $s = 1; $s <= $seiten; $s++ ) {
				$args = array( 'seite' => $s );
				if ( $status ) {
					$args['status'] = $status;
				}
				echo $s === $seite ? '<strong aria-current="page">' . (int) $s . '</strong> ' : '<a href="' . esc_url( self::url( 'eintraege', $args ) ) . '">' . (int) $s . '</a> ';
			}
			echo '</p>';
		}
	}

	/**
	 * Hinweis, solange es keinen Eintrag gibt.
	 */
	protected static function eintraege_leer() {
		echo '<div class="ffwb-karte ffwb-leer">';
		echo '<p><strong>' . esc_html__( 'No withdrawal received yet. As soon as someone sends the form on your page "Vertrag widerrufen", the withdrawal appears here.', 'fines-finest-widerrufsbutton' ) . '</strong></p>';
		if ( 'fluent' === FFWB_Formular::art() ) {
			echo '<p>' . esc_html__( 'You use Fluent Forms. Withdrawals sent with it are also in Fluent Forms under Entries.', 'fines-finest-widerrufsbutton' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=fluent_forms&route=entries&form_id=' . (int) FFWB_Settings::get( 'formular_id' ) ) ) . '">' . esc_html__( 'Open Fluent Forms entries', 'fines-finest-widerrufsbutton' ) . '</a></p>';
		}
		echo '<p>' . esc_html__( 'Want to try it? Switch on the test copy in the Settings tab and send one withdrawal with your own email address.', 'fines-finest-widerrufsbutton' ) . ' <a href="' . esc_url( self::url( 'einstellungen' ) . '#ffwb-test' ) . '">' . esc_html__( 'Test copy', 'fines-finest-widerrufsbutton' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Knopf „Löschen“ für einen Eintrag (mit Rückfrage).
	 *
	 * @param array $z Zeile.
	 * @return string HTML.
	 */
	protected static function loeschen_knopf( $z ) {
		if ( 'spam' === $z['status'] ) {
			/* translators: %d: entry number */
			$frage = sprintf( __( 'Delete spam entry #%d for good? This cannot be undone.', 'fines-finest-widerrufsbutton' ), (int) $z['id'] );
		} else {
			/* translators: %d: entry number */
			$frage = sprintf( __( 'Delete entry #%d for good? It is the proof of a withdrawal. Only delete it once you no longer need it as proof. This cannot be undone.', 'fines-finest-widerrufsbutton' ), (int) $z['id'] );
		}
		/* translators: %d: entry number */
		$label = sprintf( __( 'Delete entry #%d', 'fines-finest-widerrufsbutton' ), (int) $z['id'] );
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ffwb-loeschen" onsubmit="return window.confirm(' . esc_attr( wp_json_encode( $frage ) ) . ');">'
			. wp_nonce_field( 'ffwb_loeschen', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="ffwb_loeschen"><input type="hidden" name="eintrag" value="' . (int) $z['id'] . '">'
			. '<button type="submit" class="button-link button-link-delete" aria-label="' . esc_attr( $label ) . '">' . esc_html__( 'Delete', 'fines-finest-widerrufsbutton' ) . '</button></form>';
	}

	/**
	 * Löschen eines Eintrags oder aller Spam-Einträge.
	 */
	public static function loeschen() {
		check_admin_referer( 'ffwb_loeschen' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		if ( ! empty( $_POST['alle_spam'] ) ) {
			$n = FFWB_Eintraege::spam_loeschen();
		} else {
			$n = FFWB_Eintraege::loeschen( isset( $_POST['eintrag'] ) ? absint( $_POST['eintrag'] ) : 0 );
		}
		wp_safe_redirect(
			self::url(
				'eintraege',
				array(
					'ffwb_meldung' => 'geloescht',
					'ffwb_anzahl'  => (int) $n,
				)
			)
		);
		exit;
	}

	/**
	 * Link zum Fluent-Eintrag.
	 *
	 * @param int $fe Fluent-Eintrag.
	 * @return string HTML.
	 */
	protected static function fluent_link( $fe ) {
		$fid = (int) FFWB_Settings::get( 'formular_id' );
		/* translators: %d: entry number in Fluent Forms */
		$text = sprintf( __( 'Fluent entry #%d (details in Fluent Forms)', 'fines-finest-widerrufsbutton' ), $fe );
		return '<a href="' . esc_url( admin_url( 'admin.php?page=fluent_forms&route=entries&form_id=' . $fid . '#/entries/' . $fe ) ) . '">' . esc_html( $text ) . '</a>';
	}

	/**
	 * Bestätigung als Text.
	 *
	 * @param array $z Zeile.
	 * @return string
	 */
	protected static function bestaetigung_text( $z ) {
		if ( (int) $z['bestaetigung'] ) {
			return __( 'sent', 'fines-finest-widerrufsbutton' );
		}
		if ( 'spam' === $z['status'] ) {
			return __( 'not sent (spam)', 'fines-finest-widerrufsbutton' );
		}
		if ( 'zeit' === $z['gebremst'] ) {
			return __( 'not sent (sent unusually fast or without a valid time stamp), please confirm by hand', 'fines-finest-widerrufsbutton' );
		}
		if ( 'zaehler' === $z['gebremst'] ) {
			return __( 'not sent (the protection against misuse could not count), please confirm by hand', 'fines-finest-widerrufsbutton' );
		}
		if ( '' !== $z['gebremst'] ) {
			return __( 'not sent (limit reached), please confirm by hand', 'fines-finest-widerrufsbutton' );
		}
		return __( 'not sent, please confirm by hand', 'fines-finest-widerrufsbutton' );
	}

	/**
	 * Detailansicht.
	 *
	 * @param int $id Eintrag.
	 */
	protected static function eintrag_detail( $id ) {
		$z = FFWB_Eintraege::holen( $id );
		echo '<p><a href="' . esc_url( self::url( 'eintraege' ) ) . '">' . esc_html__( 'Back to the list', 'fines-finest-widerrufsbutton' ) . '</a></p>';
		if ( ! $z ) {
			echo '<p>' . esc_html__( 'Entry not found.', 'fines-finest-widerrufsbutton' ) . '</p>';
			return;
		}
		/* translators: %d: entry number */
		echo '<h2>' . esc_html( sprintf( __( 'Entry #%d', 'fines-finest-widerrufsbutton' ), (int) $z['id'] ) ) . '</h2>';
		echo '<table class="form-table ffwb-detail" role="presentation"><tbody>';
		$zeilen = array(
			__( 'Received', 'fines-finest-widerrufsbutton' )     => FFWB_Eintraege::zeit_lokal( $z['eingang_gmt'] ),
			__( 'First name', 'fines-finest-widerrufsbutton' )   => $z['vorname'],
			__( 'Last name', 'fines-finest-widerrufsbutton' )    => $z['nachname'],
			__( 'Email', 'fines-finest-widerrufsbutton' )        => $z['email'],
			__( 'Contract', 'fines-finest-widerrufsbutton' )     => $z['vertrag'],
			__( 'Date', 'fines-finest-widerrufsbutton' )         => $z['datum'],
			__( 'Status', 'fines-finest-widerrufsbutton' )       => 'spam' === $z['status'] ? __( 'Spam', 'fines-finest-widerrufsbutton' ) : __( 'Withdrawal', 'fines-finest-widerrufsbutton' ),
			__( 'Confirmation', 'fines-finest-widerrufsbutton' ) => self::bestaetigung_text( $z ),
			__( 'Source', 'fines-finest-widerrufsbutton' )       => 'fluent' === $z['quelle'] ? 'Fluent Forms' : __( 'Built-in form', 'fines-finest-widerrufsbutton' ),
		);
		foreach ( $zeilen as $k => $v ) {
			echo '<tr><th scope="row">' . esc_html( $k ) . '</th><td>' . esc_html( (string) $v ) . '</td></tr>';
		}
		if ( 'fluent' === $z['quelle'] ) {
			echo '<tr><th scope="row">' . esc_html__( 'Fluent Forms', 'fines-finest-widerrufsbutton' ) . '</th><td>' . self::fluent_link( (int) $z['fluent_entry_id'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fluent_link() escapt.
		}
		echo '</tbody></table>';
		if ( ! (int) $z['bestaetigung'] && 'eigen' === $z['quelle'] ) {
			echo '<div class="ffwb-karte"><h3>' . esc_html__( 'Confirmation to send by hand', 'fines-finest-widerrufsbutton' ) . '</h3>';
			echo '<p class="description">' . esc_html__( 'If this is a real person, send them this text by email today.', 'fines-finest-widerrufsbutton' ) . '</p>';
			$d = array(
				'name'    => trim( FFWB_Kern::name( $z['vorname'] ) . ' ' . FFWB_Kern::name( $z['nachname'] ) ),
				'email'   => FFWB_Kern::email( $z['email'] ),
				'vertrag' => FFWB_Angebote::bereinigen( $z['vertrag'] ),
				'datum'   => FFWB_Kern::datum( $z['datum'] ),
				'zeit'    => FFWB_Eintraege::zeit_lokal( $z['eingang_gmt'] ),
			);
			echo '<textarea class="large-text" rows="14" readonly aria-label="' . esc_attr__( 'Confirmation text', 'fines-finest-widerrufsbutton' ) . '">' . esc_textarea( FFWB_Texte::bestaetigung_betreff() . "\n\n" . FFWB_Texte::bestaetigung_text( $d ) ) . '</textarea></div>';
		}
		$z['angebot']      = FFWB_Angebote::kennung( $z['vertrag'] );
		$z['angebot_teil'] = FFWB_Angebote::teil( $z['vertrag'] );
		FFWB_Hooks::sicher(
			'ffwb_eintrag_detail',
			function () use ( $z ) {
				do_action( 'ffwb_eintrag_detail', $z );
			}
		);
	}

	/**
	 * CSV-Export.
	 */
	public static function export() {
		check_admin_referer( 'ffwb_export' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$zeilen = FFWB_Eintraege::csv_zeilen( $status );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="widerrufe-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		foreach ( $zeilen as $z ) {
			fputcsv( $out, $z, ';', '"', '' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/* ------------------------------------------------------------------ Status */

	/**
	 * Reiter Status.
	 */
	public static function tab_status() {
		self::status_box( false );

		$s = FFWB_Snippet::info();
		if ( FFWB_Snippet::kuerzlich() || $s['last'] || $s['offen'] ) {
			echo '<div class="ffwb-karte"><h2>' . esc_html__( 'Old WPCode snippet (read only)', 'fines-finest-widerrufsbutton' ) . '</h2>';
			if ( $s['last'] ) {
				/* translators: 1: time, 2: yes or no */
				echo '<p>' . esc_html( sprintf( __( 'Last run of the snippet: %1$s. Confirmation sent: %2$s.', 'fines-finest-widerrufsbutton' ), isset( $s['last']['zeit'] ) ? (string) $s['last']['zeit'] : '', ! empty( $s['last']['bestaetigung_gesendet'] ) ? __( 'yes', 'fines-finest-widerrufsbutton' ) : __( 'no', 'fines-finest-widerrufsbutton' ) ) ) . '</p>';
			}
			/* translators: %d: number of entries */
			echo '<p>' . esc_html( sprintf( __( 'Entries waiting for the snippet summary report: %d.', 'fines-finest-widerrufsbutton' ), (int) $s['offen'] ) ) . '</p></div>';
		}

		echo '<div class="ffwb-karte"><h2>' . esc_html__( 'Updates', 'fines-finest-widerrufsbutton' ) . '</h2>';
		/* translators: %s: version */
		echo '<p>' . esc_html( sprintf( __( 'Installed version: %s.', 'fines-finest-widerrufsbutton' ), FFWB_VERSION ) ) . '</p>';
		FFWB_Hooks::sicher(
			'ffwb_status_extra',
			function () {
				do_action( 'ffwb_status_extra' );
			}
		);
		echo '</div>';
	}

	/**
	 * Statusbox. Kurz: nur die wichtigsten Zeilen.
	 *
	 * @param bool $kurz Kurzfassung (Einrichtung).
	 */
	public static function status_box( $kurz ) {
		$p = FFWB_Status::pruefungen( ! $kurz );
		echo '<div class="ffwb-karte ffwb-status"><h2>' . esc_html__( 'Status', 'fines-finest-widerrufsbutton' ) . '</h2><ul class="ffwb-status-liste">';
		$keys = $kurz ? array( 'seite', 'formular', 'smtp', 'fuss', 'fuss_html' ) : array( 'einstellungen', 'seite', 'formular', 'smtp', 'fuss', 'fuss_html', 'fuss_ziel', 'parameter', 'last', 'offen', 'test', 'proxy', 'speichern', 'cache', 'bremse_db', 'addon_fehler' );
		if ( ! $kurz ) {
			// Zeilen aus Add-ons stehen am Ende.
			$keys = array_merge( $keys, array_diff( array_keys( wp_list_filter( $p, array( 'code' => 'addon' ) ) ), $keys ) );
		}
		foreach ( $keys as $k ) {
			if ( ! isset( $p[ $k ] ) ) {
				continue;
			}
			$z = $p[ $k ];
			if ( true === $z['ok'] ) {
				$zeichen = '<span class="ffwb-ok" aria-hidden="true">&#10003;</span><span class="screen-reader-text">' . esc_html__( 'OK:', 'fines-finest-widerrufsbutton' ) . '</span>';
			} elseif ( false === $z['ok'] ) {
				$zeichen = '<span class="ffwb-nein" aria-hidden="true">!</span><span class="screen-reader-text">' . esc_html__( 'To do:', 'fines-finest-widerrufsbutton' ) . '</span>';
			} else {
				$zeichen = '<span class="ffwb-info" aria-hidden="true">i</span><span class="screen-reader-text">' . esc_html__( 'Note:', 'fines-finest-widerrufsbutton' ) . '</span>';
			}
			echo '<li class="ffwb-status-' . esc_attr( $k ) . '">' . $zeichen . ' ' . wp_kses_post( self::status_text( $z ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $zeichen besteht aus festen, escapten Teilen.
		}
		echo '</ul>';
		if ( $kurz ) {
			echo '<p><a href="' . esc_url( self::url( 'status' ) ) . '">' . esc_html__( 'Full status', 'fines-finest-widerrufsbutton' ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * Text einer Statuszeile (HTML, escapt).
	 *
	 * @param array $z Prüfung.
	 * @return string
	 */
	public static function status_text( $z ) {
		switch ( $z['code'] ) {
			case 'seite_live':
				/* translators: %s: link */
				return sprintf( esc_html__( 'The page is published: %s', 'fines-finest-widerrufsbutton' ), '<a href="' . esc_url( get_permalink( $z['seite'] ) ) . '">' . esc_html( get_permalink( $z['seite'] ) ) . '</a>' );
			case 'seite_entwurf':
				/* translators: %s: link */
				return sprintf( esc_html__( 'The page exists but is not published yet. %s', 'fines-finest-widerrufsbutton' ), '<a href="' . esc_url( (string) get_edit_post_link( $z['seite']->ID, 'url' ) ) . '">' . esc_html__( 'Open page', 'fines-finest-widerrufsbutton' ) . '</a>' );
			case 'seite_fehlt':
				/* translators: %s: page address part */
				return sprintf( esc_html__( 'There is no page with the address %s yet. Use "Create page" on the Setup tab.', 'fines-finest-widerrufsbutton' ), '<code>' . esc_html( FFWB_Settings::get( 'seite_slug' ) ) . '</code>' );
			case 'eigen_ok':
				return esc_html__( 'The built-in form is ready.', 'fines-finest-widerrufsbutton' );
			case 'eigen_tabelle':
				return esc_html__( 'The built-in form cannot store entries: the database table is missing.', 'fines-finest-widerrufsbutton' );
			case 'formular_nicht_auf_seite':
				return esc_html__( 'The form was not found on the page. Add the block "Withdrawal button" or the shortcode [fines_finest_widerrufsbutton]. With page builders this check may be wrong.', 'fines-finest-widerrufsbutton' );
			case 'formular_unklar':
				return esc_html__( 'Your page seems to be built with a page builder. The plugin cannot check whether the form is on it. Open the page and look for yourself.', 'fines-finest-widerrufsbutton' );
			case 'fluent_ersatz':
				$grund = isset( $z['grund'] ) ? self::status_text(
					array(
						'code' => $z['grund'],
					)
				) : '';
				return $grund . ' ' . esc_html__( 'So that visitors can still withdraw, your page shows the plugin\'s own form instead.', 'fines-finest-widerrufsbutton' );
			case 'fluent_aus':
				return esc_html__( 'Fluent Forms is not active.', 'fines-finest-widerrufsbutton' );
			case 'fluent_keine_id':
				return esc_html__( 'No Fluent form number is set.', 'fines-finest-widerrufsbutton' );
			case 'fluent_fehlt':
				return esc_html__( 'The Fluent form with this number does not exist.', 'fines-finest-widerrufsbutton' );
			case 'fluent_entwurf':
				return esc_html__( 'The Fluent form is not published.', 'fines-finest-widerrufsbutton' );
			case 'fluent_ok':
				/* translators: %d: form number */
				return esc_html( sprintf( __( 'Fluent form %d is active.', 'fines-finest-widerrufsbutton' ), (int) FFWB_Settings::get( 'formular_id' ) ) );
			case 'smtp_plugin':
				/* translators: %s: plugin name */
				return esc_html( sprintf( __( 'Email sending probably runs via SMTP (%s is active). Send a test to a Gmail address to be sure.', 'fines-finest-widerrufsbutton' ), $z['name'] ) );
			case 'smtp_hook':
				return esc_html__( 'Another plugin changes the email sending. This is probably an SMTP setup. Send a test to a Gmail address to be sure.', 'fines-finest-widerrufsbutton' );
			case 'smtp_keins':
				return esc_html__( 'No mail plugin found. Without one, many confirmation emails land in spam or never arrive, especially at Gmail. A mail plugin such as FluentSMTP or WP Mail SMTP sends the emails through your real mailbox. If you are not sure how to set it up, ask your online marketer.', 'fines-finest-widerrufsbutton' );
			case 'einstellungen_ok':
				return esc_html__( 'Settings are complete.', 'fines-finest-widerrufsbutton' );
			case 'einstellungen_fehlen':
				/* translators: %s: list */
				return esc_html( sprintf( __( 'Settings: still missing %s.', 'fines-finest-widerrufsbutton' ), implode( ', ', self::fehlt_texte( $z['fehlt'] ) ) ) );
			case 'fuss_live':
				return esc_html__( 'The link "Vertrag widerrufen" is switched on.', 'fines-finest-widerrufsbutton' );
			case 'fuss_snippet':
				return esc_html__( 'The link still comes from the old withdrawal button.', 'fines-finest-widerrufsbutton' );
			case 'parameter':
				return esc_html__( 'Your website already uses the word "vertrag" in its own addresses. Links to a preselected offer may therefore open a different page. Click such a link once before you pass it on, and ask your online marketer if it leads to the wrong place.', 'fines-finest-widerrufsbutton' );
			case 'fuss_redaktion':
				return esc_html__( 'Visitors do not see the footer link "Vertrag widerrufen" yet. You see it while logged in: scroll to the very bottom of your website. Behind the link it says in brackets what is still missing. Once that is fixed, everyone sees the link.', 'fines-finest-widerrufsbutton' );
			case 'fuss_keine_seite':
				return esc_html__( 'No footer link yet: the page is missing.', 'fines-finest-widerrufsbutton' );
			case 'addon':
				return wp_kses_post( $z['text'] );
			case 'addon_fehler':
				if ( FFWB_Hooks::FORM === $z['ort'] ) {
					/* translators: 1: name of a hook, 2: date and time */
					return esc_html( sprintf( __( 'An add-on or snippet delivered something the plugin cannot use at the interface %1$s (%2$s). The values from your settings stay in place. Pass this line on to whoever set up the add-on. The notice disappears after 30 days.', 'fines-finest-widerrufsbutton' ), $z['hook'], FFWB_Eintraege::zeit_lokal( gmdate( 'Y-m-d H:i:s', (int) $z['zeit'] ) ) ) );
				}
				/* translators: 1: name of a hook, 2: file and line, 3: date and time */
				return esc_html( sprintf( __( 'An add-on or snippet caused an error at the interface %1$s (%2$s, %3$s). Withdrawals are still stored. Pass this line on to whoever set up the add-on. The notice disappears after 30 days.', 'fines-finest-widerrufsbutton' ), $z['hook'], $z['ort'], FFWB_Eintraege::zeit_lokal( gmdate( 'Y-m-d H:i:s', (int) $z['zeit'] ) ) ) );
			case 'fuss_html_ok':
				return esc_html__( 'The link is on your homepage the way visitors get it.', 'fines-finest-widerrufsbutton' ) . ' ' . self::fuss_neu_link( $z );
			case 'fuss_html_fehlt':
				return esc_html__( 'The link "Vertrag widerrufen" is missing on your homepage. The plugin opened it the way visitors see it. Usually the website still shows an old, stored copy: clear the cache and check again. If your website is in maintenance mode, check again after the launch. If the link is still missing, place it in the footer yourself: with the block "Withdrawal link", as a menu item or with the shortcode [fines_finest_widerrufslink].', 'fines-finest-widerrufsbutton' ) . ' ' . self::fuss_neu_link( $z );
			case 'fuss_html_snippet':
				return esc_html__( 'The link on your homepage does not come from this plugin. It probably still comes from the old withdrawal button. Once that is switched off, check again.', 'fines-finest-widerrufsbutton' ) . ' ' . self::fuss_neu_link( $z );
			case 'fuss_html_ausserhalb':
				return esc_html__( 'The link is on your homepage, but the plugin did not find it in the footer. Scroll to the very bottom of your website and have a look. If it is missing there, clear the cache and check again, or place the link in the footer yourself.', 'fines-finest-widerrufsbutton' ) . ' ' . self::fuss_neu_link( $z );
			case 'fuss_html_mehrere':
				/* translators: %d: number of links */
				return esc_html( sprintf( __( 'You have placed the link "Vertrag widerrufen" %d times in the footer. The plugin hides all but one. Remove the others so that it stays tidy.', 'fines-finest-widerrufsbutton' ), (int) $z['anzahl'] ) ) . ' ' . self::fuss_neu_link( $z );
			case 'fuss_html_unklar':
				return esc_html__( 'The plugin could not check whether the link is on your homepage.', 'fines-finest-widerrufsbutton' ) . ' ' . esc_html( self::abruf_grund( (string) $z['grund'] ) ) . ' ' . esc_html__( 'Open your website in an incognito tab and look at the very bottom yourself.', 'fines-finest-widerrufsbutton' ) . ' ' . self::fuss_neu_link( $z );
			case 'fuss_ziel_fehlt':
				/* translators: %s: footer target from the settings */
				return esc_html( sprintf( __( 'The footer target %s is not on your homepage. The link then stands next to the legal notice link or below the footer.', 'fines-finest-widerrufsbutton' ), FFWB_Settings::get( 'fuss_ziel' ) ) );
			case 'last_keiner':
				return esc_html__( 'No withdrawal received yet.', 'fines-finest-widerrufsbutton' );
			case 'last':
				return self::last_text( $z['last'] );
			case 'offen_keine':
				return esc_html__( 'No entries waiting for the summary report.', 'fines-finest-widerrufsbutton' );
			case 'offen':
				$n = count( $z['liste'] );
				/* translators: %d: number */
				$t     = esc_html( sprintf( _n( '%d entry has no confirmation yet and waits for the summary report. Please confirm by hand:', '%d entries have no confirmation yet and wait for the summary report. Please confirm by hand:', $n, 'fines-finest-widerrufsbutton' ), $n ) );
				$links = array();
				foreach ( array_slice( $z['liste'], 0, 20 ) as $x ) {
					$nr = (int) ( isset( $x['e'] ) ? $x['e'] : 0 );
					if ( isset( $x['q'] ) && 'fluent' === $x['q'] ) {
						$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=fluent_forms&route=entries&form_id=' . (int) FFWB_Settings::get( 'formular_id' ) . '#/entries/' . $nr ) ) . '">Fluent #' . $nr . '</a>';
					} elseif ( $nr ) {
						$links[] = '<a href="' . esc_url( self::url( 'eintraege', array( 'eintrag' => $nr ) ) ) . '">#' . $nr . '</a>';
					}
				}
				return $t . ' ' . implode( ', ', $links );
			case 'test_aus':
				return esc_html__( 'Test copy is off.', 'fines-finest-widerrufsbutton' );
			case 'test_an':
				/* translators: %s: email address */
				return esc_html( sprintf( __( 'Test copy is on and goes to %s.', 'fines-finest-widerrufsbutton' ), $z['adresse'] ) );
			case 'proxy':
				return esc_html__( 'Please check: your website may run behind a proxy or CDN, for example Cloudflare. Then many visitors share one address. The plugin cannot tell them apart. If this is the case, ask your online marketer to set up the filter ffwb_client_ip, or switch on "Website runs behind a proxy or CDN" under Settings, For your online marketer.', 'fines-finest-widerrufsbutton' );
			case 'cache_alt':
				/* translators: 1: date and time, 2: entry number */
				return esc_html( sprintf( __( 'On %1$s a withdrawal (entry #%2$d) came from a page that was older than 24 hours. It was saved, but the confirmation was not sent automatically. Please confirm it by hand. Your website probably keeps pages in its cache for too long. Ask your online marketer to exclude the page "Vertrag widerrufen" from the cache.', 'fines-finest-widerrufsbutton' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $z['zeit'] ), isset( $z['nr'] ) ? (int) $z['nr'] : 0 ) );
			case 'speichern':
				/* translators: %s: date and time */
				return esc_html( sprintf( __( 'Saving failed on %s: a withdrawal could not be saved, and the email with all details to your mailbox did not go out either. Please check your mailbox and the confirmations sent on that day. Ask your hosting company or your online marketer to check the database and the email sending.', 'fines-finest-widerrufsbutton' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $z['zeit'] ) ) );
			case 'bremse_db':
				/* translators: %s: date and time */
				return esc_html( sprintf( __( 'On %s the brake against too many withdrawals could not write to the database. It counted in another way instead. If this happens more often, ask your hosting company or your online marketer to check the database.', 'fines-finest-widerrufsbutton' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $z['zeit'] ) ) );
		}
		return '';
	}

	/**
	 * Warum sich die Startseite nicht prüfen ließ, in Alltagssprache.
	 *
	 * @param string $grund Code aus FFWB_Fuss::auslieferung().
	 * @return string
	 */
	protected static function abruf_grund( $grund ) {
		switch ( $grund ) {
			case 'abruf':
				return __( 'Your website did not answer or took too long.', 'fines-finest-widerrufsbutton' );
			case 'umleitung':
				return __( 'Your homepage redirects to a different address.', 'fines-finest-widerrufsbutton' );
			case 'laeuft':
				return __( 'Another check is still running. Try again in a minute.', 'fines-finest-widerrufsbutton' );
			case 'html':
				return __( 'Your homepage is too large or built in an unusual way.', 'fines-finest-widerrufsbutton' );
			case 'unvollstaendig':
				return __( 'Only part of your homepage arrived.', 'fines-finest-widerrufsbutton' );
			case 'http 401':
			case 'http 403':
				return __( 'Your website is protected, for example by a password or a security plugin.', 'fines-finest-widerrufsbutton' );
			case 'http 503':
				return __( 'Your website is probably in maintenance mode.', 'fines-finest-widerrufsbutton' );
		}
		/* translators: %s: number, for example 500 */
		return sprintf( __( 'Your website answered with an error (number %s).', 'fines-finest-widerrufsbutton' ), preg_replace( '/\D/', '', $grund ) );
	}

	/**
	 * Zeit der letzten Prüfung und Link „Noch einmal prüfen“ für die Startseite.
	 *
	 * @param array $z Prüfung.
	 * @return string HTML.
	 */
	protected static function fuss_neu_link( $z ) {
		$zeit = '';
		if ( ! empty( $z['zeit'] ) && 'laeuft' !== $z['grund'] ) {
			/* translators: %s: time, for example 14:05 */
			$zeit = esc_html( sprintf( __( 'Last checked: %s.', 'fines-finest-widerrufsbutton' ), wp_date( get_option( 'time_format' ), (int) $z['zeit'] ) ) ) . ' ';
		}
		return $zeit . '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ffwb_fuss_pruefen' ), 'ffwb_fuss_pruefen' ) ) . '">' . esc_html__( 'Check again', 'fines-finest-widerrufsbutton' ) . '</a>';
	}

	/**
	 * Startseite sofort neu prüfen.
	 */
	public static function fuss_pruefen() {
		check_admin_referer( 'ffwb_fuss_pruefen' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		FFWB_Fuss::auslieferung( true );
		wp_safe_redirect( self::url( 'status', array( 'ffwb_meldung' => 'fuss_geprueft' ) ) );
		exit;
	}

	/**
	 * Letzter Lauf verständlich.
	 *
	 * @param array $l ffwb_last.
	 * @return string HTML.
	 */
	protected static function last_text( $l ) {
		$zeit = isset( $l['zeit'] ) ? (string) $l['zeit'] : '';
		$nr   = isset( $l['entry'] ) ? (int) $l['entry'] : 0;
		if ( ! empty( $l['fehler'] ) ) {
			/* translators: 1: time, 2: error */
			return esc_html( sprintf( __( 'Last withdrawal %1$s: an error occurred (%2$s). Please confirm by hand.', 'fines-finest-widerrufsbutton' ), $zeit, $l['fehler'] ) );
		}
		if ( ! empty( $l['bestaetigung_gesendet'] ) ) {
			/* translators: 1: time, 2: entry number */
			$t = sprintf( __( 'Last withdrawal %1$s (entry #%2$d): confirmation sent.', 'fines-finest-widerrufsbutton' ), $zeit, $nr );
			if ( ! empty( $l['testkopie'] ) ) {
				$t .= ' ' . __( 'A test copy went out as well.', 'fines-finest-widerrufsbutton' );
			}
			return esc_html( $t );
		}
		if ( ! empty( $l['spam'] ) ) {
			$g = __( 'marked as spam', 'fines-finest-widerrufsbutton' );
		} elseif ( isset( $l['gebremst'] ) && 'zeit' === $l['gebremst'] ) {
			$g = __( 'sent unusually fast or without a valid time stamp', 'fines-finest-widerrufsbutton' );
		} elseif ( isset( $l['gebremst'] ) && 'zaehler' === $l['gebremst'] ) {
			$g = __( 'the protection against misuse could not count', 'fines-finest-widerrufsbutton' );
		} elseif ( ! empty( $l['gebremst'] ) ) {
			$g = __( 'limit against misuse reached', 'fines-finest-widerrufsbutton' );
		} else {
			$g = __( 'settings incomplete or email sending failed', 'fines-finest-widerrufsbutton' );
		}
		/* translators: 1: time, 2: entry number, 3: reason */
		return esc_html( sprintf( __( 'Last withdrawal %1$s (entry #%2$d): no confirmation sent (%3$s). A warning or the summary report goes to the mailbox.', 'fines-finest-widerrufsbutton' ), $zeit, $nr, $g ) );
	}
}
