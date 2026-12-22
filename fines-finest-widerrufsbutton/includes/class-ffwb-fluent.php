<?php
/**
 * Fluent-Forms-Weg (optional): Eingangsbestätigung nach dem Absenden, zwei Schritte im Browser,
 * Anlegen des Formulars beim Einrichten.
 *
 * Die Einträge bleiben in Fluent Forms. In der eigenen Tabelle steht nur eine Zeile ohne
 * Personendaten (Nummer des Fluent-Eintrags, Bestätigung, Bremse), damit Status und Liste
 * alle Widerrufe zeigen.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fluent Forms.
 */
class FFWB_Fluent {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'fluentform/submission_inserted', array( __CLASS__, 'eingang' ), 20, 3 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
	}

	/**
	 * Ist Fluent Forms aktiv?
	 *
	 * @return bool
	 */
	public static function aktiv() {
		return defined( 'FLUENTFORM' ) || defined( 'FLUENTFORM_VERSION' ) || function_exists( 'wpFluentForm' ) || shortcode_exists( 'fluentform' );
	}

	/**
	 * Gibt es die Tabellen von Fluent Forms?
	 *
	 * @return bool
	 */
	protected static function tabellen_da() {
		global $wpdb;
		$t = $wpdb->prefix . 'fluentform_forms';
		return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Status eines Formulars: published, unpublished oder leer (gibt es nicht).
	 *
	 * @param int $id Formular.
	 * @return string
	 */
	public static function formular_status( $id ) {
		global $wpdb;
		if ( $id < 1 || ! self::aktiv() || ! self::tabellen_da() ) {
			return '';
		}
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}fluentform_forms WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Läuft das Formular (Fluent aktiv, Formular veröffentlicht)?
	 *
	 * @return bool
	 */
	public static function formular_ok() {
		static $ok = array();
		$fid = (int) FFWB_Settings::get( 'formular_id' );
		if ( ! isset( $ok[ $fid ] ) ) {
			$ok[ $fid ] = 'published' === self::formular_status( $fid ) && shortcode_exists( 'fluentform' );
		}
		return $ok[ $fid ];
	}

	/**
	 * Speichert Fluent Forms keine IP-Adressen? Ja, wenn das Speichern in den globalen
	 * Einstellungen von Fluent Forms ausgeschaltet ist, per Konstante oder per Filter.
	 *
	 * @return bool
	 */
	public static function ip_aus() {
		if ( defined( 'FLUENTFROM_DISABLE_IP_LOGGING' ) && FLUENTFROM_DISABLE_IP_LOGGING ) {
			return true;
		}
		$s = get_option( '_fluentform_global_form_settings', false );
		if ( is_array( $s ) && ! empty( $s['misc']['isIpLogingDisabled'] ) ) {
			return true;
		}
		$fid = (int) FFWB_Settings::get( 'formular_id' );
		return (bool) apply_filters( 'fluentform/disable_ip_logging', false, $fid ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter von Fluent Forms, nur gelesen.
	}

	/**
	 * Nach dem Absenden (wie der Hook im Snippet).
	 *
	 * @param int    $entry_id  Fluent-Eintrag.
	 * @param array  $form_data Angaben.
	 * @param object $form      Formular.
	 */
	public static function eingang( $entry_id, $form_data, $form ) {
		if ( FFWB_Plugin::still() || 'fluent' !== FFWB_Settings::get( 'formular' ) ) {
			return;
		}
		$fid = (int) FFWB_Settings::get( 'formular_id' );
		if ( ! is_object( $form ) || $fid < 1 || (int) $form->id !== $fid ) {
			return;
		}
		global $wpdb;
		$form_data = is_array( $form_data ) ? $form_data : array();
		$names     = ( isset( $form_data['names'] ) && is_array( $form_data['names'] ) ) ? $form_data['names'] : array();
		// Spam-Markierung von Fluent (Akismet, CleanTalk): keine Bestätigung, Eintrag kommt in den Sammelbericht.
		$spam = ( 'spam' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}fluentform_submissions WHERE id = %d", (int) $entry_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$id = FFWB_Eintraege::anlegen(
			array(
				'status'          => $spam ? 'spam' : 'eingang',
				'quelle'          => 'fluent',
				'fluent_entry_id' => (int) $entry_id,
			)
		);
		$erg = FFWB_Kern::verarbeiten(
			array(
				'quelle'   => 'fluent',
				'nr'       => (int) $entry_id,
				'vorname'  => isset( $names['first_name'] ) ? $names['first_name'] : '',
				'nachname' => isset( $names['last_name'] ) ? $names['last_name'] : '',
				'email'    => isset( $form_data['email'] ) ? $form_data['email'] : '',
				'vertrag'  => isset( $form_data['vertrag'] ) ? $form_data['vertrag'] : '',
				'datum'    => isset( $form_data['buchungsdatum'] ) ? $form_data['buchungsdatum'] : '',
				'spam'     => $spam,
			)
		);
		FFWB_Eintraege::ergebnis( $id, $erg['gesendet'], $erg['gebremst'] );
		if ( ! $spam ) {
			$d       = $erg['daten'];
			$eintrag = array(
				'id'              => $id,
				'eingang_gmt'     => gmdate( 'Y-m-d H:i:s', FFWB_Kern::now() ),
				'status'          => 'eingang',
				'quelle'          => 'fluent',
				'fluent_entry_id' => (int) $entry_id,
				'vorname'         => isset( $names['first_name'] ) && is_scalar( $names['first_name'] ) ? FFWB_Eintraege::feld( $names['first_name'], 100 ) : '',
				'nachname'        => isset( $names['last_name'] ) && is_scalar( $names['last_name'] ) ? FFWB_Eintraege::feld( $names['last_name'], 100 ) : '',
				'email'           => $d['email'],
				'vertrag'         => isset( $form_data['vertrag'] ) && is_scalar( $form_data['vertrag'] ) ? FFWB_Eintraege::feld( $form_data['vertrag'], 255 ) : '',
				'datum'           => isset( $form_data['buchungsdatum'] ) && is_scalar( $form_data['buchungsdatum'] ) ? FFWB_Eintraege::feld( $form_data['buchungsdatum'], 50 ) : '',
				'bestaetigung'    => $erg['gesendet'] ? 1 : 0,
				'gebremst'        => $erg['gebremst'],
			);
			$eintrag['angebot']      = FFWB_Angebote::kennung( $eintrag['vertrag'] );
			$eintrag['angebot_teil'] = FFWB_Angebote::teil( $eintrag['vertrag'] );
			FFWB_Hooks::still_ausfuehren(
				'ffwb_nach_widerruf',
				function () use ( $eintrag ) {
					do_action( 'ffwb_nach_widerruf', $eintrag, 'fluent' );
				}
			);
		}
	}

	/**
	 * Zwei Schritte und Gestaltung, nur auf der Formularseite.
	 */
	public static function assets() {
		if ( FFWB_Plugin::still() || 'fluent' !== FFWB_Formular::art() ) {
			return;
		}
		$fid = (int) FFWB_Settings::get( 'formular_id' );
		if ( $fid < 1 || ! FFWB_Fuss::ist_seite() ) {
			return;
		}
		$c   = FFWB_Settings::all();
		$sel = 'form[data-form_id="' . $fid . '"]';
		wp_enqueue_style( 'ffwb-fluent', FFWB_URL . 'assets/css/ffwb-fluent.css', array(), FFWB_VERSION );
		$css = ':root{--ffwb-haupt:' . $c['farbe_haupt'] . ';--ffwb-flaeche:' . $c['farbe_flaeche'] . ';}'
			. $sel . ':not([data-ffw]) .ffw-pruefen,' . $sel . ':not([data-ffw]) .gbw-pruefen{display:none}'
			. $sel . ' .ff-btn{min-height:44px}'
			. $sel . ' .ff_submit_btn_wrapper{display:flex;flex-wrap:wrap;gap:12px}'
			. $sel . ' .ffw-weiter{background:var(--ffwb-haupt);color:#fff;border:1px solid var(--ffwb-haupt)}'
			. $sel . ' .ffw-zurueck{background:transparent;color:var(--ffwb-haupt);border:1px solid var(--ffwb-haupt)}'
			. $sel . ' .ffw-wahl{width:100%;min-height:44px}'
			. $sel . ' button:focus-visible,' . $sel . ' input:focus-visible,' . $sel . ' select:focus-visible{outline:3px solid var(--ffwb-haupt);outline-offset:3px}';
		wp_add_inline_style( 'ffwb-fluent', $css );

		$t   = FFWB_Texte::formular();
		$cfg = array(
			'formId'   => $fid,
			'regeln'   => array(
				array( 'names[first_name]', $t['f_vorname'] ),
				array( 'names[last_name]', $t['f_nachname'] ),
				array( 'email', $t['f_email'] ),
				array( 'vertrag', $t['f_vertrag'] ),
			),
			'mailform' => $t['f_mailform'],
			'server'   => $t['f_server'],
			'unklar'   => $t['f_unklar'],
			'server2'  => $t['f_server2'],
			'postfach' => $c['postfach'],
			'weiter'   => $t['weiter'],
			'zurueck'  => $t['zurueck'],
			'keine'    => $t['keine_angabe'],
		);
		$angebote = FFWB_Angebote::liste();
		if ( $angebote ) {
			// Vertrags-Auswahl: Das Skript baut sie vor das Textfeld „vertrag“. Abgeschickt wird das Textfeld.
			$cfg['angebote'] = array();
			foreach ( $angebote as $k => $name ) {
				$cfg['angebote'][] = array( (string) $k, $name );
			}
			foreach ( array( 'o_leer', 'o_anderes', 'h_wahl', 'l_anderes', 'f_wahl', 'f_anderes' ) as $k ) {
				$cfg[ $k ] = $t[ $k ];
			}
		}
		wp_enqueue_script( 'ffwb-fluent', FFWB_URL . 'assets/js/ffwb-fluent.js', array(), FFWB_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script( 'ffwb-fluent', 'window.ffwbFluent=' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}

	/**
	 * Formular-Aufbau wie ffw_bauen.py (Import-Format von Fluent Forms).
	 *
	 * @return array title, form_fields, metas.
	 */
	public static function formular_daten() {
		$c = FFWB_Settings::all();
		$t = FFWB_Texte::formular();
		$h = FFWB_Texte::fluent();

		$text_feld = function ( $name, $label, $hilfe, $pflicht, $fehlertext, $maxlen, $platzhalter, $admin ) {
			return array(
				'element'        => 'input_text',
				'attributes'     => array(
					'type'        => 'text',
					'name'        => $name,
					'value'       => '',
					'id'          => '',
					'class'       => '',
					'placeholder' => $platzhalter,
					'maxlength'   => $maxlen,
				),
				'settings'       => array(
					'container_class'   => '',
					'label'             => $label,
					'label_placement'   => '',
					'admin_field_label' => $admin,
					'help_message'      => $hilfe,
					'validation_rules'  => array(
						'required' => array(
							'value'   => $pflicht,
							'message' => $fehlertext,
						),
					),
					'conditional_logics' => array(),
				),
				'editor_options' => array(
					'title'      => 'Simple Text',
					'icon_class' => 'ff-edit-text',
					'template'   => 'inputText',
				),
				'uniqElKey'      => 'el_ffw_' . $name,
			);
		};
		$name_teil = function ( $name, $label, $fehlertext, $pflicht, $sichtbar, $auto ) {
			$attrs = array(
				'type'        => 'text',
				'name'        => $name,
				'value'       => '',
				'id'          => '',
				'class'       => '',
				'placeholder' => '',
				'required'    => $pflicht,
			);
			if ( $pflicht ) {
				$attrs['maxlength'] = 60;
			}
			if ( $auto ) {
				$attrs['autocomplete'] = $auto;
			}
			return array(
				'element'        => 'input_text',
				'attributes'     => $attrs,
				'settings'       => array(
					'container_class'    => '',
					'label'              => $label,
					'help_message'       => '',
					'error_message'      => '',
					'visible'            => $sichtbar,
					'validation_rules'   => array(
						'required' => array(
							'value'   => $pflicht,
							'message' => $fehlertext,
						),
					),
					'conditional_logics' => array(),
				),
				'editor_options' => array( 'template' => 'inputText' ),
			);
		};
		$html_feld = function ( $code, $key ) {
			return array(
				'element'        => 'custom_html',
				'attributes'     => array(),
				'settings'       => array(
					'html_codes'         => $code,
					'conditional_logics' => array(),
					'container_class'    => '',
				),
				'editor_options' => array(
					'title'      => 'Custom HTML',
					'icon_class' => 'ff-edit-html',
					'template'   => 'customHTML',
				),
				'uniqElKey'      => $key,
			);
		};

		$felder = array(
			'fields'       => array(
				$html_feld( $h['intro'], 'el_ffw_intro' ),
				array(
					'element'        => 'input_name',
					'attributes'     => array(
						'name'      => 'names',
						'data-type' => 'name-element',
					),
					'settings'       => array(
						'container_class'    => '',
						'admin_field_label'  => 'Name',
						'conditional_logics' => array(),
					),
					'fields'         => array(
						'first_name'  => $name_teil( 'first_name', $t['l_vorname'], $t['f_vorname'], true, true, 'given-name' ),
						'middle_name' => $name_teil( 'middle_name', 'Middle Name', '', false, false, '' ),
						'last_name'   => $name_teil( 'last_name', $t['l_nachname'], $t['f_nachname'], true, true, 'family-name' ),
					),
					'editor_options' => array(
						'title'      => 'Name Fields',
						'element'    => 'name-fields',
						'icon_class' => 'ff-edit-name',
						'template'   => 'nameFields',
					),
					'uniqElKey'      => 'el_ffw_name',
				),
				array(
					'element'        => 'input_email',
					'attributes'     => array(
						'type'         => 'email',
						'name'         => 'email',
						'value'        => '',
						'id'           => '',
						'class'        => '',
						'placeholder'  => '',
						'maxlength'    => 120,
						'autocomplete' => 'email',
					),
					'settings'       => array(
						'container_class'    => '',
						'label'              => $t['l_email'],
						'label_placement'    => '',
						'help_message'       => $t['h_email'],
						'admin_field_label'  => 'E-Mail',
						'validation_rules'   => array(
							'required' => array(
								'value'   => true,
								'message' => $t['f_email'],
							),
							'email'    => array(
								'value'   => true,
								'message' => $t['f_mailform'],
							),
						),
						'conditional_logics' => array(),
					),
					'editor_options' => array(
						'title'      => 'Email Address',
						'icon_class' => 'ff-edit-email',
						'template'   => 'inputText',
					),
					'uniqElKey'      => 'el_ffw_email',
				),
				$text_feld( 'vertrag', $t['l_vertrag'], $t['h_vertrag'], true, $t['f_vertrag'], 100, $t['p_vertrag'], 'Vertrag' ),
				$text_feld( 'buchungsdatum', $t['l_datum'], $t['h_datum'], false, '', 30, $t['p_datum'], $c['datum_label'] ),
				$html_feld( $h['summary'], 'el_ffw_summary' ),
			),
			'submitButton' => array(
				'uniqElKey'      => 'el_ffw_submit',
				'element'        => 'button',
				'attributes'     => array(
					'type'  => 'submit',
					'class' => '',
				),
				'settings'       => array(
					'align'            => 'left',
					'button_style'     => 'default',
					'container_class'  => '',
					'help_message'     => '',
					'background_color' => $c['farbe_haupt'],
					'button_size'      => 'md',
					'color'            => '#ffffff',
					'button_ui'        => array(
						'type'    => 'default',
						'text'    => $t['bestaetigen'],
						'img_url' => '',
					),
				),
				'editor_options' => array( 'title' => 'Submit Button' ),
			),
		);
		$settings = array(
			'confirmation'               => array(
				'redirectTo'           => 'samePage',
				'messageToShow'        => $h['danke'],
				'customPage'           => null,
				'samePageFormBehavior' => 'hide_form',
				'customUrl'            => null,
			),
			'restrictions'               => array(
				'limitNumberOfEntries' => array(
					'enabled'         => false,
					'numberOfEntries' => null,
					'period'          => 'total',
					'limitReachedMsg' => '',
				),
				'scheduleForm'         => array(
					'enabled'      => false,
					'start'        => null,
					'end'          => null,
					'selectedDays' => array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ),
					'pendingMsg'   => '',
					'expiredMsg'   => '',
				),
				'requireLogin'         => array(
					'enabled'         => false,
					'requireLoginMsg' => '',
				),
				'denyEmptySubmission'  => array(
					'enabled' => false,
					'message' => '',
				),
			),
			'layout'                     => array(
				'labelPlacement'        => 'top',
				'helpMessagePlacement'  => 'under_input',
				'errorMessagePlacement' => 'inline',
				'cssClassName'          => 'ffw-form',
				'asteriskPlacement'     => 'asterisk-right',
			),
			'delete_entry_on_submission' => 'no',
			'appendSurveyResult'         => array(
				'enabled'   => false,
				'showLabel' => false,
				'showCount' => false,
			),
		);
		$meldung  = array(
			'name'             => 'Widerruf eingegangen (Meldung ans Postfach)',
			'sendTo'           => array(
				'type'    => 'email',
				'email'   => $c['postfach'],
				'field'   => 'email',
				'routing' => array(
					array(
						'input_value' => '',
						'field'       => null,
						'operator'    => '=',
						'email'       => null,
					),
				),
			),
			'fromName'         => 'Website ' . $c['firma'],
			'fromEmail'        => $c['postfach'],
			'replyTo'          => '{inputs.email}',
			'bcc'              => '',
			'subject'          => 'Widerruf eingegangen: {inputs.names} ({inputs.vertrag})',
			'message'          => $h['meldung'],
			'conditionals'     => array(
				'status'     => false,
				'type'       => 'all',
				'conditions' => array(
					array(
						'field'    => null,
						'value'    => null,
						'operator' => '=',
					),
				),
			),
			'enabled'          => true,
			'email_template'   => '',
			'attachments'      => array(),
			'pdf_attachments'  => array(),
			'media_attachments' => array(),
		);
		$valid    = array(
			'status'          => false,
			'type'            => 'all',
			'conditions'      => array(
				array(
					'field'    => '',
					'operator' => '=',
					'value'    => '',
				),
			),
			'error_message'   => '',
			'validation_type' => 'fail_on_condition_met',
		);
		return array(
			'title'       => 'Vertrag widerrufen',
			'form_fields' => $felder,
			'metas'       => array(
				'formSettings'               => wp_json_encode( $settings ),
				'notifications'              => wp_json_encode( $meldung ),
				'advancedValidationSettings' => wp_json_encode( $valid ),
				'_primary_email_field'       => 'email',
				'template_name'              => 'basic_contact_form',
			),
		);
	}

	/**
	 * Formular nach Titel suchen.
	 *
	 * @param string $titel Titel.
	 * @return int ID oder 0.
	 */
	public static function nach_titel( $titel ) {
		global $wpdb;
		if ( ! self::aktiv() || ! self::tabellen_da() ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}fluentform_forms WHERE title = %s ORDER BY id ASC LIMIT 1", $titel ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Formular anlegen, so wie der Import von Fluent Forms (TransferService::importForms) es tut.
	 *
	 * @return int|WP_Error Neue ID.
	 */
	public static function anlegen() {
		global $wpdb;
		if ( ! self::aktiv() || ! self::tabellen_da() ) {
			return new WP_Error( 'ffwb_fluent_aus', 'fluent_inactive' );
		}
		$d     = self::formular_daten();
		$jetzt = current_time( 'mysql' );
		$ok    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'fluentform_forms',
			array(
				'title'       => $d['title'],
				'form_fields' => wp_json_encode( $d['form_fields'] ),
				'status'      => 'published',
				'has_payment' => 0,
				'type'        => 'form',
				'created_by'  => get_current_user_id(),
				'created_at'  => $jetzt,
				'updated_at'  => $jetzt,
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'ffwb_fluent_db', (string) $wpdb->last_error );
		}
		$id = (int) $wpdb->insert_id;
		foreach ( $d['metas'] as $k => $v ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prefix . 'fluentform_form_meta',
				array(
					'form_id'  => $id,
					'meta_key' => $k, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'value'    => $v,
				)
			);
		}
		do_action( 'fluentform/form_imported', $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook von Fluent Forms, wie beim Import.
		return $id;
	}
}
