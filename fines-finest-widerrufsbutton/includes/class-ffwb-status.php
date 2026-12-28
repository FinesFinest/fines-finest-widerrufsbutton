<?php
/**
 * Statusprüfungen für die Statusbox.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status.
 */
class FFWB_Status {

	/**
	 * SMTP-Plugins: Datei => Name.
	 *
	 * @return array
	 */
	public static function smtp_plugins() {
		return array(
			'fluent-smtp/fluent-smtp.php'           => 'FluentSMTP',
			'wp-mail-smtp/wp_mail_smtp.php'         => 'WP Mail SMTP',
			'wp-mail-smtp-pro/wp_mail_smtp.php'     => 'WP Mail SMTP Pro',
			'post-smtp/postman-smtp.php'            => 'Post SMTP',
			'easy-wp-smtp/easy-wp-smtp.php'         => 'Easy WP SMTP',
			'gosmtp/gosmtp.php'                     => 'GoSMTP',
			'smtp-mailer/main.php'                  => 'SMTP Mailer',
			'wp-smtp/wp-smtp.php'                   => 'WP SMTP',
		);
	}

	/**
	 * SMTP erkannt? Ehrlich als Vermutung: Ein aktives SMTP-Plugin oder fremde Funktionen an phpmailer_init.
	 *
	 * @return array art (plugin|hook|keins), name.
	 */
	public static function smtp() {
		$aktiv = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$aktiv = array_merge( $aktiv, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( self::smtp_plugins() as $datei => $name ) {
			if ( in_array( $datei, $aktiv, true ) ) {
				return array(
					'art'  => 'plugin',
					'name' => $name,
				);
			}
		}
		global $wp_filter;
		if ( isset( $wp_filter['phpmailer_init'] ) && $wp_filter['phpmailer_init'] instanceof WP_Hook ) {
			foreach ( $wp_filter['phpmailer_init']->callbacks as $cbs ) {
				foreach ( $cbs as $cb ) {
					$name = self::callback_name( $cb['function'] );
					if ( '' !== $name && 0 !== stripos( $name, 'FFWB_' ) && false === stripos( $name, 'ffb_test' ) ) {
						return array(
							'art'  => 'hook',
							'name' => $name,
						);
					}
				}
			}
		}
		return array(
			'art'  => 'keins',
			'name' => '',
		);
	}

	/**
	 * Name eines Callbacks.
	 *
	 * @param mixed $f Callback.
	 * @return string
	 */
	protected static function callback_name( $f ) {
		if ( is_string( $f ) ) {
			return $f;
		}
		if ( is_array( $f ) && isset( $f[0], $f[1] ) ) {
			return ( is_object( $f[0] ) ? get_class( $f[0] ) : (string) $f[0] ) . '::' . (string) $f[1];
		}
		if ( $f instanceof Closure ) {
			try {
				$r = new ReflectionFunction( $f );
				return 'closure@' . basename( (string) $r->getFileName() );
			} catch ( \Throwable $t ) {
				return 'closure';
			}
		}
		return is_object( $f ) ? get_class( $f ) : '';
	}

	/**
	 * Steht das Formular auf der Seite (Shortcode oder Block im Inhalt oder in Metadaten von Buildern)?
	 *
	 * @param WP_Post $p Seite.
	 * @return bool|null Null: nicht feststellbar.
	 */
	public static function formular_auf_seite( $p ) {
		if ( ! $p instanceof WP_Post ) {
			return false;
		}
		$c = (string) $p->post_content;
		if ( 'fluent' === FFWB_Settings::get( 'formular' ) ) {
			$fid = (int) FFWB_Settings::get( 'formular_id' );
			if ( preg_match( '/\[fluentform[^\]]*id=["\']?' . $fid . '["\'\s\]]/', $c ) || false !== strpos( $c, FFWB_Formular::SHORTCODE ) || false !== strpos( $c, 'wp:fines-finest/widerrufsbutton' ) ) {
				return true;
			}
		} elseif ( has_shortcode( $c, FFWB_Formular::SHORTCODE ) || false !== strpos( $c, 'wp:fines-finest/widerrufsbutton' ) ) {
			return true;
		}
		foreach ( array( 'ct_builder_shortcodes', '_ct_builder_json', '_elementor_data' ) as $k ) {
			$m = get_post_meta( $p->ID, $k, true );
			if ( is_string( $m ) && ( false !== strpos( $m, FFWB_Formular::SHORTCODE ) || false !== strpos( $m, 'fluentform' ) ) ) {
				return true;
			}
		}
		// Andere Builder speichern ihren Inhalt so, dass das Plugin ihn nicht sicher lesen kann: unklar statt falsch.
		$builder = array( '_fl_builder_data', '_bricks_page_content_2', '_breakdance_data', 'breakdance_data', '_et_pb_use_builder', '_themify_builder_settings_json', '_cornerstone_data', 'tve_updated_post', 'brizy', '_brizy_post_uid', '_kadence_blocks', 'ct_builder_json', '_oxygen_data' );
		foreach ( $builder as $k ) {
			if ( metadata_exists( 'post', $p->ID, $k ) ) {
				return null;
			}
		}
		return false;
	}

	/**
	 * Alle Prüfungen. Je Prüfung: ok (true, false oder null für „unklar“), code und Werte.
	 * Die Oberfläche übersetzt (FFWB_Admin::status_text()).
	 *
	 * @param bool $abruf Startseite abrufen und nachsehen, ob der Link darin steht. Sonst nur ein gemerktes Ergebnis.
	 * @return array
	 */
	public static function pruefungen( $abruf = false ) {
		$out   = array();
		$fuss  = FFWB_Fuss::zustand();
		$seite = $fuss ? $fuss['seite'] : null;

		$out['seite'] = array(
			'ok'    => $seite && 'publish' === $seite->post_status,
			'code'  => $seite ? ( 'publish' === $seite->post_status ? 'seite_live' : 'seite_entwurf' ) : 'seite_fehlt',
			'seite' => $seite,
		);

		if ( 'fluent' === FFWB_Settings::get( 'formular' ) ) {
			$fid = (int) FFWB_Settings::get( 'formular_id' );
			if ( ! FFWB_Fluent::aktiv() ) {
				$code = 'fluent_aus';
			} elseif ( $fid < 1 ) {
				$code = 'fluent_keine_id';
			} else {
				$st   = FFWB_Fluent::formular_status( $fid );
				$code = 'published' === $st ? 'fluent_ok' : ( '' === $st ? 'fluent_fehlt' : 'fluent_entwurf' );
			}
			$ok = 'fluent_ok' === $code;
		} else {
			$ok   = FFWB_Install::ready();
			$code = $ok ? 'eigen_ok' : 'eigen_tabelle';
		}
		$auf = $seite ? self::formular_auf_seite( $seite ) : false;
		if ( FFWB_Formular::ersatz() ) {
			// Fluent läuft nicht, das eigene Formular springt ein.
			$out['formular'] = array(
				'ok'    => false,
				'code'  => 'fluent_ersatz',
				'grund' => $code,
			);
		} elseif ( null === $auf && $ok ) {
			$out['formular'] = array(
				'ok'   => null,
				'code' => 'formular_unklar',
			);
		} else {
			// Fehlt nur die Seite, meldet das die Zeile zur Seite. Das Formular selbst ist in Ordnung.
			$out['formular'] = array(
				'ok'   => $ok && ( $auf || ! $seite ),
				'code' => ( $ok && $seite && ! $auf ) ? 'formular_nicht_auf_seite' : $code,
			);
		}

		$smtp        = self::smtp();
		$out['smtp'] = array(
			'ok'   => 'keins' === $smtp['art'] ? false : null,
			'code' => 'smtp_' . $smtp['art'],
			'name' => $smtp['name'],
		);

		$out['einstellungen'] = array(
			'ok'    => FFWB_Settings::eingerichtet(),
			'code'  => FFWB_Settings::eingerichtet() ? 'einstellungen_ok' : 'einstellungen_fehlen',
			'fehlt' => FFWB_Settings::fehlt(),
		);

		// Grün erst, wenn die Prüfung der Startseite den Link gefunden hat (weiter unten).
		$out['fuss'] = array(
			'ok'   => $fuss && $fuss['live'] ? null : false,
			'code' => $fuss ? ( $fuss['live'] ? 'fuss_live' : 'fuss_redaktion' ) : 'fuss_keine_seite',
		);
		if ( FFWB_Snippet::aktiv() ) {
			$out['fuss'] = array(
				'ok'   => null,
				'code' => 'fuss_snippet',
			);
		}

		// Nur wenn der Link für alle sichtbar sein soll. Sonst fehlt er im HTML zu Recht.
		if ( $fuss && $fuss['live'] && ! FFWB_Plugin::still() && ( $abruf || is_array( get_transient( FFWB_Fuss::HTML_TRANSIENT ) ) ) ) {
			$h = FFWB_Fuss::auslieferung();
			if ( null === $h['anzahl'] ) {
				$ok   = null;
				$code = 'fuss_html_unklar';
			} elseif ( $h['anzahl'] < 1 ) {
				$ok   = false;
				$code = 'fuss_html_fehlt';
			} elseif ( ! $h['auto'] && FFWB_Snippet::kuerzlich() ) {
				// Das Snippet läuft nur auf der Website, das Backend sieht es nicht selbst.
				$ok          = null;
				$code        = 'fuss_html_snippet';
				$out['fuss'] = array(
					'ok'   => null,
					'code' => 'fuss_snippet',
				);
			} elseif ( $h['fuss'] > 1 ) {
				$ok   = null;
				$code = 'fuss_html_mehrere';
			} elseif ( ! $h['auto'] && ! $h['fuss'] ) {
				// Nur ein Link im Text oder Menü. Ob er in der Fußzeile steht, ist hier nicht zu erkennen.
				$ok   = null;
				$code = 'fuss_html_ausserhalb';
			} else {
				$ok   = true;
				$code = 'fuss_html_ok';
			}
			$out['fuss_html'] = array(
				'ok'     => $ok,
				'code'   => $code,
				'anzahl' => $h['fuss'],
				'grund'  => $h['grund'],
				'zeit'   => $h['zeit'],
			);
			if ( 'fuss_live' === $out['fuss']['code'] ) {
				// Fehlt der Link auf der Startseite, steht das in der eigenen Zeile. Hier bleibt es ein Hinweis.
				$out['fuss']['ok'] = $h['auto'] || $h['fuss'] ? true : null;
			}
			if ( false === $h['ziel'] ) {
				$out['fuss_ziel'] = array(
					'ok'   => null,
					'code' => 'fuss_ziel_fehlt',
				);
			}
		}

		// Nutzt die Website ?vertrag= schon selbst, landet ein Link mit Vorauswahl auf einer anderen Seite.
		if ( FFWB_Angebote::liste() && self::parameter_vergeben() ) {
			$out['parameter'] = array(
				'ok'   => false,
				'code' => 'parameter',
			);
		}

		$last         = get_option( 'ffwb_last' );
		$out['last']  = array(
			'ok'   => is_array( $last ) ? ( ! empty( $last['bestaetigung_gesendet'] ) ? true : false ) : null,
			'code' => is_array( $last ) ? 'last' : 'last_keiner',
			'last' => is_array( $last ) ? $last : null,
		);

		$offen        = get_option( 'ffwb_offen', array() );
		$offen        = is_array( $offen ) ? $offen : array();
		$out['offen'] = array(
			'ok'    => array() === $offen,
			'code'  => array() === $offen ? 'offen_keine' : 'offen',
			'liste' => $offen,
		);

		$test         = FFWB_Kern::test_adresse();
		$out['test']  = array(
			'ok'      => null,
			'code'    => '' === $test ? 'test_aus' : 'test_an',
			'adresse' => $test,
		);

		// Hinweise nur, wenn es in den letzten 30 Tagen einen Anlass gab.
		// Proxy: nur die Anfrage, mit der du diesen Reiter gerade öffnest. Fremde können den Hinweis nicht setzen.
		if ( FFWB_Kern::proxy_kopfzeilen() && ! FFWB_Kern::hinter_proxy() && ! has_filter( 'ffwb_client_ip' ) ) {
			$out['proxy'] = array(
				'ok'   => null,
				'code' => 'proxy',
			);
		}
		$cache = FFWB_Kern::hinweis( 'ffwb_hinweis_cache' );
		if ( $cache ) {
			$out['cache'] = array(
				'ok'   => false,
				'code' => 'cache_alt',
				'zeit' => $cache,
				'nr'   => (int) get_option( 'ffwb_hinweis_cache_nr', 0 ),
			);
		}
		$speichern = FFWB_Kern::hinweis( 'ffwb_hinweis_speichern' );
		if ( $speichern ) {
			$out['speichern'] = array(
				'ok'   => false,
				'code' => 'speichern',
				'zeit' => $speichern,
			);
		}
		$db = FFWB_Kern::hinweis( 'ffwb_hinweis_bremse_db' );
		if ( $db ) {
			$out['bremse_db'] = array(
				'ok'   => false,
				'code' => 'bremse_db',
				'zeit' => $db,
			);
		}
		$addon = FFWB_Hooks::letzter_fehler();
		if ( $addon ) {
			$out['addon_fehler'] = array(
				'ok'   => false,
				'code' => 'addon_fehler',
				'hook' => $addon['hook'],
				'ort'  => isset( $addon['ort'] ) ? $addon['ort'] : '',
				'zeit' => $addon['zeit'],
			);
		}

		return $out + self::addons( $out, $abruf );
	}

	/**
	 * Ist der Parameter für die Vorauswahl bei WordPress schon als Abfrage-Variable angemeldet, zum Beispiel
	 * durch einen Inhaltstyp „vertrag“?
	 *
	 * @return bool
	 */
	protected static function parameter_vergeben() {
		global $wp;
		$vars = $wp instanceof WP ? $wp->public_query_vars : array();
		foreach ( get_post_types( array(), 'objects' ) as $typ ) {
			$vars[] = $typ->query_var;
		}
		foreach ( get_taxonomies( array(), 'objects' ) as $tax ) {
			$vars[] = $tax->query_var;
		}
		$vars = apply_filters( 'query_vars', $vars ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter von WordPress, hier nur gelesen.
		return is_array( $vars ) && in_array( FFWB_Angebote::PARAMETER, $vars, true );
	}

	/**
	 * Zeilen aus Add-ons (Filter ffwb_status_pruefungen). Sie kommen dazu, die eigenen Prüfungen des
	 * Plugins lassen sich nicht überschreiben.
	 *
	 * @param array $eigene Prüfungen des Plugins.
	 * @param bool  $abruf  Reiter Status ist offen, Prüfungen dürfen etwas dauern.
	 * @return array
	 */
	protected static function addons( $eigene, $abruf ) {
		$neu = FFWB_Hooks::sicher( 'ffwb_status_pruefungen', fn() => apply_filters( 'ffwb_status_pruefungen', array(), (bool) $abruf ), array() );
		$out = array();
		foreach ( is_array( $neu ) ? $neu : array() as $k => $z ) {
			if ( ! is_string( $k ) || isset( $eigene[ $k ] ) || ! preg_match( '/^[a-z0-9_-]{1,40}$/D', $k ) ) {
				continue;
			}
			if ( ! is_array( $z ) || empty( $z['text'] ) || ! is_string( $z['text'] ) ) {
				continue;
			}
			$out[ $k ] = array(
				'ok'   => isset( $z['ok'] ) && is_bool( $z['ok'] ) ? $z['ok'] : null,
				'code' => 'addon',
				'text' => $z['text'],
			);
		}
		return $out;
	}

	/**
	 * Status zum Weitergeben, zum Beispiel an eine Übersicht über mehrere Websites. Nur einfache Werte
	 * (gut für JSON), keine Angaben von Personen, keine Adressen und keine Texte aus Add-ons.
	 *
	 * @param bool $abruf Startseite abrufen und den Link suchen.
	 * @return array
	 */
	public static function bericht( $abruf = false ) {
		$pruefungen = array();
		$probleme   = array();
		foreach ( self::pruefungen( $abruf ) as $k => $z ) {
			$pruefungen[ $k ] = array(
				'ok'   => $z['ok'],
				'code' => $z['code'],
			);
			if ( false === $z['ok'] ) {
				$probleme[] = $k;
			}
		}
		$last = get_option( 'ffwb_last' );
		return array(
			'schema'          => 1,
			'version'         => FFWB_VERSION,
			'zeit'            => FFWB_Kern::now(),
			'still'           => FFWB_Plugin::still(),
			'formular'        => FFWB_Formular::art(),
			'probleme'        => $probleme,
			'pruefungen'      => $pruefungen,
			'widerrufe'       => FFWB_Eintraege::anzahl( 'eingang' ),
			'offen'           => count( (array) get_option( 'ffwb_offen', array() ) ) + (int) get_option( 'ffwb_offen_mehr', 0 ),
			'letzter_eingang' => is_array( $last ) && isset( $last['ts'] ) ? (int) $last['ts'] : 0,
		);
	}
}
