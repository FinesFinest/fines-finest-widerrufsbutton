<?php
/**
 * Updates über GitHub-Releases (wie bei Fines Finest Booking).
 *
 * WordPress fragt für Plugins mit „Update URI“ im Kopf nicht das Verzeichnis, sondern den Filter
 * update_plugins_{host}. Hier liefern wir das neueste Release aus dem öffentlichen GitHub-Repository.
 * Herunterladen, Entpacken und automatische Aktualisierung macht WordPress selbst.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GitHub-Updates.
 */
class FFWB_Updater {

	const REPO       = 'FinesFinest/fines-finest-widerrufsbutton';
	const SLUG       = 'fines-finest-widerrufsbutton';
	const ASSET      = 'fines-finest-widerrufsbutton.zip';
	const CACHE      = 'ffwb_github_release';
	const CACHE_TIME = 21600;
	const FEHLER     = 'ffwb_github_fehler';
	const PAKET      = 'https://github.com/FinesFinest/fines-finest-widerrufsbutton/releases/download/';

	/**
	 * Sind die Daten eines Releases glaubwürdig? Paket nur aus den Releases des eigenen Repositorys,
	 * Version nur in der Form 1.2.3.
	 *
	 * @param mixed $r Release.
	 * @return bool
	 */
	public static function gueltig( $r ) {
		return is_array( $r )
			&& isset( $r['version'], $r['package'] )
			&& is_string( $r['version'] ) && is_string( $r['package'] )
			&& 1 === preg_match( '/^\d+\.\d+\.\d+$/D', $r['version'] )
			&& 0 === strpos( $r['package'], self::PAKET )
			&& false === strpos( substr( $r['package'], strlen( self::PAKET ) ), '..' );
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_folder_name' ), 10, 4 );
		add_action( 'admin_init', array( __CLASS__, 'enable_auto_update_once' ) );
		add_action( 'load-update-core.php', array( __CLASS__, 'maybe_clear_cache' ), 1 );
		add_action( 'admin_post_ffwb_update_pruefen', array( __CLASS__, 'pruefen_knopf' ) );
		add_action( 'ffwb_status_extra', array( __CLASS__, 'status_zeile' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 20, 2 );
	}

	/**
	 * Basename.
	 *
	 * @return string
	 */
	public static function basename() {
		return plugin_basename( FFWB_FILE );
	}

	/**
	 * Repository-Adresse.
	 *
	 * @return string
	 */
	public static function repo_url() {
		return 'https://github.com/' . self::REPO;
	}

	/**
	 * Link in der Pluginliste.
	 *
	 * @param array  $links Links.
	 * @param string $file  Plugin.
	 * @return array
	 */
	public static function row_meta( $links, $file ) {
		if ( self::basename() !== $file || ! current_user_can( 'update_plugins' ) ) {
			return $links;
		}
		$links   = (array) $links;
		$links[] = '<a href="' . esc_url( self::knopf_url() ) . '">' . esc_html__( 'Check for updates', 'fines-finest-widerrufsbutton' ) . '</a>';
		return $links;
	}

	/**
	 * Adresse des Prüfknopfs.
	 *
	 * @return string
	 */
	protected static function knopf_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=ffwb_update_pruefen' ), 'ffwb_update_pruefen' );
	}

	/**
	 * Daten des neuesten Releases für WordPress.
	 *
	 * @param array|false $update      Bisher.
	 * @param array       $plugin_data Kopfdaten.
	 * @param string      $plugin_file Basename.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( self::basename() !== $plugin_file ) {
			return $update;
		}
		$r = self::latest_release();
		if ( is_wp_error( $r ) ) {
			return $update;
		}
		return array(
			'id'           => self::repo_url(),
			'slug'         => self::SLUG,
			'plugin'       => $plugin_file,
			'version'      => $r['version'],
			'url'          => $r['url'],
			'package'      => $r['package'],
			'requires_php' => '7.4',
			'icons'        => array(),
			'banners'      => array(),
		);
	}

	/**
	 * Bekanntes neueres Release in die Update-Liste eintragen, auch wenn api.wordpress.org nicht antwortet.
	 * Nutzt nur den Zwischenspeicher und fragt GitHub hier nie selbst.
	 *
	 * @param mixed $transient Update-Liste.
	 * @return mixed
	 */
	public static function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		$file = self::basename();
		if ( isset( $transient->response[ $file ]->new_version ) && ! version_compare( $transient->response[ $file ]->new_version, FFWB_VERSION, '>' ) ) {
			unset( $transient->response[ $file ] );
		}
		$r = get_site_transient( self::CACHE );
		if ( ! self::gueltig( $r ) || ! version_compare( $r['version'], FFWB_VERSION, '>' ) ) {
			return $transient;
		}
		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		if ( isset( $transient->response[ $file ]->new_version ) && version_compare( $transient->response[ $file ]->new_version, $r['version'], '>=' ) ) {
			return $transient;
		}
		$transient->response[ $file ] = (object) array(
			'id'           => self::repo_url(),
			'slug'         => self::SLUG,
			'plugin'       => $file,
			'new_version'  => $r['version'],
			'version'      => $r['version'],
			'url'          => $r['url'],
			'package'      => $r['package'],
			'requires_php' => '7.4',
			'icons'        => array(),
			'banners'      => array(),
		);
		if ( isset( $transient->no_update ) && is_array( $transient->no_update ) ) {
			unset( $transient->no_update[ $file ] );
		}
		return $transient;
	}

	/**
	 * Fenster „Details anzeigen“.
	 *
	 * @param false|object|array $result Bisher.
	 * @param string             $action Aktion.
	 * @param object             $args   Argumente.
	 * @return false|object
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$r = self::latest_release();
		if ( is_wp_error( $r ) ) {
			return $result;
		}
		$info                = new stdClass();
		$info->name          = 'Fines Finest Widerrufsbutton';
		$info->slug          = self::SLUG;
		$info->version       = $r['version'];
		$info->author        = '<a href="https://fines-finest.com/">Fines Finest</a>';
		$info->homepage      = self::repo_url();
		$info->requires      = '6.8';
		$info->requires_php  = '7.4';
		$info->last_updated  = $r['published'];
		$info->download_link = $r['package'];
		$info->sections      = array( 'changelog' => wpautop( esc_html( $r['notes'] ) ) );
		return $info;
	}

	/**
	 * Neuestes Release, sechs Stunden zwischengespeichert.
	 *
	 * @param bool $force Cache übergehen.
	 * @return array|WP_Error
	 */
	public static function latest_release( $force = false ) {
		$cached = get_site_transient( self::CACHE );
		if ( ! $force && self::gueltig( $cached ) ) {
			return $cached;
		}
		// Ging die letzte Abfrage schief, 30 Minuten nicht erneut fragen (GitHub-Grenze, langsame Seiten).
		$fehler = get_site_transient( self::FEHLER );
		if ( ! $force && is_string( $fehler ) && '' !== $fehler ) {
			return new WP_Error( 'ffwb_github_pause', $fehler );
		}
		$r = self::abfragen();
		if ( is_wp_error( $r ) ) {
			set_site_transient( self::FEHLER, $r->get_error_message(), 30 * MINUTE_IN_SECONDS );
			return $r;
		}
		delete_site_transient( self::FEHLER );
		set_site_transient( self::CACHE, $r, self::CACHE_TIME );
		return $r;
	}

	/**
	 * GitHub fragen und die Antwort prüfen.
	 *
	 * @return array|WP_Error
	 */
	protected static function abfragen() {
		$res = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'FinesFinestWiderrufsbutton/' . FFWB_VERSION,
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $body ) || empty( $body['tag_name'] ) ) {
			$m = is_array( $body ) && isset( $body['message'] ) ? (string) $body['message'] : (string) $code;
			/* translators: %s: error message or HTTP status from GitHub */
			return new WP_Error( 'ffwb_github_http', sprintf( __( 'GitHub did not deliver a release: %s', 'fines-finest-widerrufsbutton' ), $m ) );
		}
		$package = '';
		foreach ( (array) ( isset( $body['assets'] ) ? $body['assets'] : array() ) as $a ) {
			if ( isset( $a['name'], $a['browser_download_url'] ) && self::ASSET === $a['name'] ) {
				$package = (string) $a['browser_download_url'];
				break;
			}
		}
		if ( '' === $package ) {
			/* translators: 1: release tag, 2: file name */
			return new WP_Error( 'ffwb_github_asset', sprintf( __( 'Release %1$s has no %2$s attached.', 'fines-finest-widerrufsbutton' ), (string) $body['tag_name'], self::ASSET ) );
		}
		$r = array(
			'version'   => ltrim( (string) $body['tag_name'], 'vV' ),
			'package'   => $package,
			'url'       => isset( $body['html_url'] ) ? (string) $body['html_url'] : self::repo_url(),
			'notes'     => isset( $body['body'] ) ? (string) $body['body'] : '',
			'published' => isset( $body['published_at'] ) ? (string) $body['published_at'] : '',
		);
		if ( ! self::gueltig( $r ) ) {
			/* translators: %s: release tag */
			return new WP_Error( 'ffwb_github_ungueltig', sprintf( __( 'Release %s was ignored: the version number or the download address does not match the expected form.', 'fines-finest-widerrufsbutton' ), (string) $body['tag_name'] ) );
		}
		return $r;
	}

	/**
	 * Entpackter Ordner heißt immer fines-finest-widerrufsbutton.
	 *
	 * @param string      $source        Ordner.
	 * @param string      $remote_source Oberordner.
	 * @param WP_Upgrader $upgrader      Upgrader.
	 * @param array       $hook_extra    Kontext.
	 * @return string
	 */
	public static function fix_folder_name( $source, $remote_source, $upgrader, $hook_extra ) {
		global $wp_filesystem;
		if ( empty( $hook_extra['plugin'] ) || self::basename() !== $hook_extra['plugin'] ) {
			return $source;
		}
		$wanted = trailingslashit( $remote_source ) . self::SLUG . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $wanted ) ) {
			return $source;
		}
		if ( $wp_filesystem && $wp_filesystem->move( $source, $wanted ) ) {
			return $wanted;
		}
		return $source;
	}

	/**
	 * Automatische Updates einmalig einschalten. Nur bei der Aktivierung oder für Personen, die
	 * Plugins aktualisieren dürfen.
	 *
	 * @param bool $aktivierung Aufruf aus der Aktivierung.
	 */
	public static function enable_auto_update_once( $aktivierung = false ) {
		if ( get_option( 'ffwb_auto_update_an' ) ) {
			return;
		}
		if ( true !== $aktivierung && ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		$list = (array) get_site_option( 'auto_update_plugins', array() );
		if ( ! in_array( self::basename(), $list, true ) ) {
			$list[] = self::basename();
			update_site_option( 'auto_update_plugins', array_values( array_unique( $list ) ) );
		}
		update_option( 'ffwb_auto_update_an', 1, false );
	}

	/**
	 * „Erneut prüfen“ auf der Update-Seite leert auch unseren Cache.
	 */
	public static function maybe_clear_cache() {
		if ( isset( $_GET['force-check'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			delete_site_transient( self::CACHE );
		}
	}

	/**
	 * Knopf „Jetzt nach Updates suchen“.
	 */
	public static function pruefen_knopf() {
		check_admin_referer( 'ffwb_update_pruefen' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fines-finest-widerrufsbutton' ), 403 );
		}
		delete_site_transient( self::CACHE );
		delete_site_transient( self::FEHLER );
		$r = self::latest_release( true );
		if ( ! is_wp_error( $r ) ) {
			$current = get_site_transient( 'update_plugins' );
			if ( ! is_object( $current ) ) {
				$current = new stdClass();
			}
			$current->last_checked = 0;
			set_site_transient( 'update_plugins', $current );
			wp_update_plugins();
		}
		set_transient( 'ffwb_update_ergebnis_' . get_current_user_id(), is_wp_error( $r ) ? $r->get_error_message() : $r['version'], 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=ffwb&tab=status' ) );
		exit;
	}

	/**
	 * Zeile im Status-Reiter.
	 */
	public static function status_zeile() {
		$erg = get_transient( 'ffwb_update_ergebnis_' . get_current_user_id() );
		if ( false !== $erg ) {
			delete_transient( 'ffwb_update_ergebnis_' . get_current_user_id() );
		}
		$r    = self::latest_release();
		$auto = in_array( self::basename(), (array) get_site_option( 'auto_update_plugins', array() ), true ) ? __( 'on', 'fines-finest-widerrufsbutton' ) : __( 'off', 'fines-finest-widerrufsbutton' );
		echo '<p>';
		if ( is_wp_error( $r ) ) {
			echo esc_html__( 'Right now the plugin cannot check whether there is an update. The plugin keeps working as usual.', 'fines-finest-widerrufsbutton' ) . ' ';
			/* translators: %s: on or off */
			echo esc_html( sprintf( __( 'Automatic updates: %s.', 'fines-finest-widerrufsbutton' ), $auto ) ) . '</p>';
			/* translators: %s: technical error message */
			echo '<p class="description">' . esc_html( sprintf( __( 'Technical detail for your online marketer: %s', 'fines-finest-widerrufsbutton' ), $r->get_error_message() ) );
		} else {
			/* translators: 1: version, 2: on or off */
			echo esc_html( sprintf( __( 'Updates come from GitHub. Latest release: %1$s. Automatic updates: %2$s.', 'fines-finest-widerrufsbutton' ), $r['version'], $auto ) );
		}
		echo '</p>';
		if ( false !== $erg ) {
			/* translators: %s: version or error message */
			echo '<p><strong>' . esc_html( sprintf( __( 'Checked just now: %s', 'fines-finest-widerrufsbutton' ), (string) $erg ) ) . '</strong></p>';
		}
		if ( current_user_can( 'update_plugins' ) ) {
			echo '<p><a class="button" href="' . esc_url( self::knopf_url() ) . '">' . esc_html__( 'Check for updates now', 'fines-finest-widerrufsbutton' ) . '</a></p>';
		}
	}
}
