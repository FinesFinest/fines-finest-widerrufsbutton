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
		add_action( 'admin_post_ffwb_export', array( __CLASS__, 'export' ) );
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
		$tabs = apply_filters( 'ffwb_admin_tabs', $tabs );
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
			'test_an'        => array( 'success', __( 'Test copy is on for two hours.', 'fines-finest-widerrufsbutton' ) ),
			'test_aus'       => array( 'success', __( 'Test copy is off.', 'fines-finest-widerrufsbutton' ) ),
			'test_ungueltig' => array( 'error', __( 'Test copy is off: the email address is not valid.', 'fines-finest-widerrufsbutton' ) ),
			'eingerichtet'   => array( 'success', __( 'Setup finished. Details below.', 'fines-finest-widerrufsbutton' ) ),
		);
		if ( ! isset( $texte[ $m ] ) ) {
			return;
		}
		echo '<div class="notice notice-' . esc_attr( $texte[ $m ][0] ) . '" id="ffwb-meldung-' . esc_attr( $m ) . '"><p>' . esc_html( $texte[ $m ][1] ) . '</p></div>';
		if ( 'gespeichert' === $m ) {
			$warn = get_transient( 'ffwb_warnungen_' . get_current_user_id() );
			if ( is_array( $warn ) && isset( $warn['postfach'] ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Note: the mailbox is not on the domain of this website. Confirmation emails may then land in spam. Use an address on your own domain if you can.', 'fines-finest-widerrufsbutton' ) . '</p></div>';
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
	 * Hinweise im ganzen Backend.
	 */
	public static function hinweise() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$eigene = isset( $_GET['page'] ) && self::SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( FFWB_Snippet::kuerzlich() ) {
			echo '<div class="notice notice-warning ffwb-hinweis-snippet"><p><strong>' . esc_html__( 'Withdrawal button:', 'fines-finest-widerrufsbutton' ) . '</strong> ';
			echo esc_html__( 'The old WPCode snippet "Widerrufsbutton" is still running. As long as it runs, the plugin stays quiet: no emails, no footer link, no form of its own. The plugin has copied the snippet values once. Switch the snippet off, then the plugin takes over.', 'fines-finest-widerrufsbutton' );
			echo ' <a href="' . esc_url( admin_url( 'admin.php?page=wpcode' ) ) . '">' . esc_html__( 'Open WPCode', 'fines-finest-widerrufsbutton' ) . '</a></p></div>';
		}

		$fehler = get_option( FFWB_Install::FEHLER_OPTION );
		if ( is_array( $fehler ) ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Withdrawal button:', 'fines-finest-widerrufsbutton' ) . '</strong> ';
			echo esc_html(
				sprintf(
					/* translators: 1: table name, 2: database message */
					__( 'The table %1$s could not be created. Database message: %2$s. The plugin tries again on the next page load. Withdrawals still get the confirmation email, but they are not stored on the website.', 'fines-finest-widerrufsbutton' ),
					isset( $fehler['tabelle'] ) ? $fehler['tabelle'] : '',
					! empty( $fehler['meldung'] ) ? $fehler['meldung'] : __( 'none', 'fines-finest-widerrufsbutton' )
				)
			);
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

		if ( 'fluent' === FFWB_Settings::get( 'formular' ) && ! FFWB_Fluent::aktiv() && ! FFWB_Snippet::kuerzlich() ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Withdrawal button:', 'fines-finest-widerrufsbutton' ) . '</strong> ';
			echo esc_html__( 'The form is set to Fluent Forms, but Fluent Forms is not active. Activate Fluent Forms or switch to the built-in form.', 'fines-finest-widerrufsbutton' );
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

		echo '<div class="ffwb-karte"><h2>' . esc_html__( 'Create page and form', 'fines-finest-widerrufsbutton' ) . '</h2>';
		echo '<p>' . esc_html__( 'Creates the page "Vertrag widerrufen" as a draft with the page text and the form. With Fluent Forms it also creates the form. Nothing is created twice: an existing page or form stays as it is.', 'fines-finest-widerrufsbutton' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ffwb_einrichten' );
		echo '<input type="hidden" name="action" value="ffwb_einrichten">';
		submit_button( __( 'Create page', 'fines-finest-widerrufsbutton' ), 'primary', 'ffwb-einrichten', false );
		echo '</form>';
		echo '<h3>' . esc_html__( 'Then', 'fines-finest-widerrufsbutton' ) . '</h3><ol>';
		echo '<li>' . esc_html__( 'Open the page, check it and publish it.', 'fines-finest-widerrufsbutton' ) . '</li>';
		echo '<li>' . esc_html__( 'Exclude the page from page caching and from delaying JavaScript in cache plugins.', 'fines-finest-widerrufsbutton' ) . '</li>';
		echo '<li>' . esc_html__( 'Add the paragraph below to the withdrawal policy and the privacy policy.', 'fines-finest-widerrufsbutton' ) . '</li>';
		echo '<li>' . esc_html__( 'Send one test withdrawal with the test copy switched on (Settings tab).', 'fines-finest-widerrufsbutton' ) . '</li>';
		echo '</ol></div>';

		echo '<div class="ffwb-karte"><h2>' . esc_html__( 'Texts for your legal pages', 'fines-finest-widerrufsbutton' ) . '</h2>';
		echo '<p class="ffwb-formulierungshilfe">' . esc_html__( 'Drafting aid, to be approved by you. This is not legal advice. Have the texts checked before you use them.', 'fines-finest-widerrufsbutton' ) . '</p>';
		foreach ( array(
			'belehrung_absatz' => __( 'Paragraph for the withdrawal policy', 'fines-finest-widerrufsbutton' ),
			'datenschutz'      => __( 'Paragraph for the privacy policy', 'fines-finest-widerrufsbutton' ),
			'muster_formular'  => __( 'Model withdrawal form', 'fines-finest-widerrufsbutton' ),
		) as $id => $titel ) {
			echo '<p><label for="ffwb-text-' . esc_attr( $id ) . '"><strong>' . esc_html( $titel ) . '</strong></label></p>';
			echo '<textarea id="ffwb-text-' . esc_attr( $id ) . '" class="large-text" rows="6" readonly>' . esc_textarea( FFWB_Texte::text( $id ) ) . '</textarea>';
		}
		echo '</div>';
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
				return sprintf( esc_html__( 'The page already exists (status: %1$s). Nothing changed. %2$s', 'fines-finest-widerrufsbutton' ), esc_html( isset( $t['status'] ) ? $t['status'] : '' ), '<a href="' . esc_url( (string) get_edit_post_link( $id, 'url' ) ) . '">' . esc_html__( 'Open page', 'fines-finest-widerrufsbutton' ) . '</a>' );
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
						'typ'   => 'email',
						'label' => __( 'Mailbox', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Sender, reply address, blind copy and warnings. Use an address on the domain of this website.', 'fines-finest-widerrufsbutton' ),
					),
					'absender_name'     => array(
						'typ'   => 'text',
						'label' => __( 'Sender name', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'How the sender appears in the inbox of the person who withdraws.', 'fines-finest-widerrufsbutton' ),
					),
					'firma'             => array(
						'typ'   => 'text',
						'label' => __( 'Company', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Small line above the email heading and in the page text.', 'fines-finest-widerrufsbutton' ),
					),
					'vertragspartnerin' => array(
						'typ'   => 'text',
						'label' => __( 'Contracting party', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Who receives the withdrawal. Appears in step 2: "you send this statement to …".', 'fines-finest-widerrufsbutton' ),
					),
					'gruss_name'        => array(
						'typ'   => 'text',
						'label' => __( 'Sign-off name', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Signature under the email, for example a first name or "Dein Team von …".', 'fines-finest-widerrufsbutton' ),
					),
					'anschrift'         => array(
						'typ'   => 'text',
						'label' => __( 'Address line', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Footer of the email, parts separated by ·.', 'fines-finest-widerrufsbutton' ),
					),
					'brief_anschrift'   => array(
						'typ'   => 'text',
						'label' => __( 'Postal address', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'For the sentence "or by letter to …" on the page. Leave empty to use the address line.', 'fines-finest-widerrufsbutton' ),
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
						'hilfe' => __( 'Feminine German nouns only: Buchung, Bestellung or Anmeldung.', 'fines-finest-widerrufsbutton' ),
					),
					'folge'            => array(
						'typ'   => 'text',
						'label' => __( 'What happens next', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Completes "how things continue with your booking and …". Services: einer Rückzahlung. Shop: der Rücksendung und der Rückzahlung.', 'fines-finest-widerrufsbutton' ),
					),
					'datum_label'      => array(
						'typ'   => 'text',
						'label' => __( 'Label for the date', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'For example Gebucht am, Bestellt am or Angemeldet am.', 'fines-finest-widerrufsbutton' ),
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
					),
					'fuss_ziel'     => array(
						'typ'   => 'text',
						'label' => __( 'Footer target', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Leave empty if the footer is a footer element with a legal notice link. With Oxygen enter the ID of the footer area, for example #div_block-328-20.', 'fines-finest-widerrufsbutton' ),
					),
					'fuss_stil'     => array(
						'typ'   => 'radio',
						'label' => __( 'Footer link style', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Bold stands out and has a large tap area (recommended). Like neighbours looks the same as the other links.', 'fines-finest-widerrufsbutton' ),
						'wahl'  => array(
							'fett'         => __( 'Bold (recommended)', 'fines-finest-widerrufsbutton' ),
							'wie_nachbarn' => __( 'Like neighbouring links', 'fines-finest-widerrufsbutton' ),
						),
					),
				),
			),
			array(
				'titel'  => __( 'Protection against misuse', 'fines-finest-widerrufsbutton' ),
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
				),
			),
			array(
				'titel'  => __( 'Uninstall', 'fines-finest-widerrufsbutton' ),
				'felder' => array(
					'eintraege_loeschen' => array(
						'typ'   => 'haken',
						'label' => __( 'Delete entries when the plugin is deleted', 'fines-finest-widerrufsbutton' ),
						'hilfe' => __( 'Off by default. The entries are the proof of withdrawals. Settings are always removed when the plugin is deleted.', 'fines-finest-widerrufsbutton' ),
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
		return isset( $t[ $code ] ) ? $t[ $code ] : $code;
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

		foreach ( self::felder() as $abschnitt ) {
			echo '<div class="ffwb-karte"><h2>' . esc_html( $abschnitt['titel'] ) . '</h2>';
			if ( ! empty( $abschnitt['hilfe'] ) ) {
				echo '<p class="description">' . esc_html( $abschnitt['hilfe'] ) . '</p>';
			}
			echo '<table class="form-table" role="presentation"><tbody>';
			foreach ( $abschnitt['felder'] as $k => $f ) {
				self::feld( $k, $f, $werte, isset( $fehler[ $k ] ) ? $fehler[ $k ] : '' );
			}
			echo '</tbody></table></div>';
		}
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
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . '</label>';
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
			echo '<p class="ffwb-fehlertext" id="' . esc_attr( $id ) . '-fehler">' . esc_html( self::fehler_text( $fehler ) ) . '</p>';
		}
		echo '</td></tr>';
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
			wp_safe_redirect( self::url( 'einstellungen', array( 'ffwb_meldung' => 'fehler' ) ) );
			exit;
		}
		FFWB_Settings::speichern( $erg['werte'] );
		set_transient( 'ffwb_warnungen_' . get_current_user_id(), $erg['warnungen'], 600 );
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

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ffwb-export">';
		wp_nonce_field( 'ffwb_export' );
		echo '<input type="hidden" name="action" value="ffwb_export"><input type="hidden" name="status" value="' . esc_attr( $status ) . '">';
		submit_button( __( 'Export as CSV', 'fines-finest-widerrufsbutton' ), 'secondary', 'ffwb-export', false );
		echo '</form>';

		$liste = FFWB_Eintraege::liste( $status, $seite, $pro );
		if ( ! $liste ) {
			echo '<p>' . esc_html__( 'No entries yet.', 'fines-finest-widerrufsbutton' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped ffwb-tabelle"><thead><tr>';
		foreach ( array(
			__( 'No.', 'fines-finest-widerrufsbutton' ),
			__( 'Received', 'fines-finest-widerrufsbutton' ),
			__( 'Name', 'fines-finest-widerrufsbutton' ),
			__( 'Email', 'fines-finest-widerrufsbutton' ),
			__( 'Contract', 'fines-finest-widerrufsbutton' ),
			__( 'Confirmation', 'fines-finest-widerrufsbutton' ),
			__( 'Source', 'fines-finest-widerrufsbutton' ),
		) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $liste as $z ) {
			$name = trim( $z['vorname'] . ' ' . $z['nachname'] );
			echo '<tr><td><a href="' . esc_url( self::url( 'eintraege', array( 'eintrag' => (int) $z['id'] ) ) ) . '">#' . (int) $z['id'] . '</a>' . ( 'spam' === $z['status'] ? ' <span class="ffwb-marke">' . esc_html__( 'Spam', 'fines-finest-widerrufsbutton' ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( FFWB_Eintraege::zeit_lokal( $z['eingang_gmt'] ) ) . '</td>';
			if ( 'fluent' === $z['quelle'] ) {
				echo '<td colspan="3">' . self::fluent_link( (int) $z['fluent_entry_id'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fluent_link() escapt.
			} else {
				echo '<td>' . esc_html( $name ) . '</td><td>' . esc_html( $z['email'] ) . '</td><td>' . esc_html( $z['vertrag'] ) . '</td>';
			}
			echo '<td>' . esc_html( self::bestaetigung_text( $z ) ) . '</td>';
			echo '<td>' . esc_html( 'fluent' === $z['quelle'] ? 'Fluent Forms' : __( 'Built-in form', 'fines-finest-widerrufsbutton' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';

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
				'vertrag' => FFWB_Kern::frei( $z['vertrag'], 100 ),
				'datum'   => FFWB_Kern::datum( $z['datum'] ),
				'zeit'    => FFWB_Eintraege::zeit_lokal( $z['eingang_gmt'] ),
			);
			echo '<textarea class="large-text" rows="14" readonly aria-label="' . esc_attr__( 'Confirmation text', 'fines-finest-widerrufsbutton' ) . '">' . esc_textarea( FFWB_Texte::bestaetigung_betreff() . "\n\n" . FFWB_Texte::bestaetigung_text( $d ) ) . '</textarea></div>';
		}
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
			fputcsv( $out, $z, ';', '"', '\\' );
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
		do_action( 'ffwb_status_extra' );
		echo '</div>';
	}

	/**
	 * Statusbox. Kurz: nur die wichtigsten Zeilen.
	 *
	 * @param bool $kurz Kurzfassung (Einrichtung).
	 */
	public static function status_box( $kurz ) {
		$p = FFWB_Status::pruefungen();
		echo '<div class="ffwb-karte ffwb-status"><h2>' . esc_html__( 'Status', 'fines-finest-widerrufsbutton' ) . '</h2><ul class="ffwb-status-liste">';
		$keys = $kurz ? array( 'seite', 'formular', 'smtp', 'fuss' ) : array( 'einstellungen', 'seite', 'formular', 'smtp', 'fuss', 'last', 'offen', 'test' );
		foreach ( $keys as $k ) {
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
				return esc_html__( 'No SMTP plugin found. Without SMTP the confirmation often does not reach Gmail. Set up FluentSMTP or WP Mail SMTP with the mailbox.', 'fines-finest-widerrufsbutton' );
			case 'einstellungen_ok':
				return esc_html__( 'Settings are complete.', 'fines-finest-widerrufsbutton' );
			case 'einstellungen_fehlen':
				/* translators: %s: list */
				return esc_html( sprintf( __( 'Settings: still missing %s.', 'fines-finest-widerrufsbutton' ), implode( ', ', self::fehlt_texte( $z['fehlt'] ) ) ) );
			case 'fuss_live':
				return esc_html__( 'The footer link "Vertrag widerrufen" is visible to everyone.', 'fines-finest-widerrufsbutton' );
			case 'fuss_redaktion':
				return esc_html__( 'The footer link is only visible to editors so far, with the reason in brackets.', 'fines-finest-widerrufsbutton' );
			case 'fuss_keine_seite':
				return esc_html__( 'No footer link yet: the page is missing.', 'fines-finest-widerrufsbutton' );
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
		}
		return '';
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
		} elseif ( ! empty( $l['gebremst'] ) ) {
			$g = __( 'limit against misuse reached', 'fines-finest-widerrufsbutton' );
		} else {
			$g = __( 'settings incomplete or email sending failed', 'fines-finest-widerrufsbutton' );
		}
		/* translators: 1: time, 2: entry number, 3: reason */
		return esc_html( sprintf( __( 'Last withdrawal %1$s (entry #%2$d): no confirmation sent (%3$s). A warning or the summary report goes to the mailbox.', 'fines-finest-widerrufsbutton' ), $zeit, $nr, $g ) );
	}
}
