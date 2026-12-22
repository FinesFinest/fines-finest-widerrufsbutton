<?php
/**
 * Alle Texte, die Besucher*innen und Kundinnen lesen: Seite, Formular, Zusammenfassung,
 * Danke-Meldung, Eingangsbestätigung, Warnungen, Rechtstext-Bausteine.
 *
 * Deutsch direkt im Quelltext (rechtlicher deutscher Inhalt), du/Sie und ich/wir aus den
 * Einstellungen. Jede Methode liefert für dieselben Einstellungen immer denselben Text.
 * Darauf baut die Prüfung der Rechtstexte (includes/kanzlei) auf: bausteine() listet die
 * Bausteine, text( $id ) liefert den Text eines Bausteins.
 *
 * Wortlaut aus dem Snippet ffw-widerrufsbutton.php und ffw-textbausteine.md (Paket 1.0).
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Textbausteine.
 */
class FFWB_Texte {

	/**
	 * Gesiezt?
	 *
	 * @return bool
	 */
	protected static function sie() {
		return 'sie' === FFWB_Settings::get( 'ansprache' );
	}

	/**
	 * Absender „wir“?
	 *
	 * @return bool
	 */
	protected static function wir() {
		return 'wir' === FFWB_Settings::get( 'absender' );
	}

	/**
	 * Registry der Bausteine für die Prüfung der Rechtstexte: id => titel, callback.
	 *
	 * Jeder Callback liefert für dieselben Einstellungen immer denselben Text. Die Texte, die das Plugin
	 * ausgibt, kommen aus denselben Methoden. Ändert sich ein Wortlaut, ändert sich die Prüfsumme.
	 *
	 * @return array
	 */
	public static function bausteine() {
		return array(
			'belehrung_absatz'  => array(
				'titel'    => 'Absatz für die Widerrufsbelehrung (Online-Funktion)',
				'callback' => array( __CLASS__, 'belehrung_absatz' ),
			),
			'seite'             => array(
				'titel'    => 'Seite „Vertrag widerrufen“',
				'callback' => array( __CLASS__, 'seite' ),
			),
			'formular'          => array(
				'titel'    => 'Formulartexte (Beschriftungen, Hilfen, Fehlermeldungen)',
				'callback' => array( __CLASS__, 'formular_text' ),
			),
			'zusammenfassung'   => array(
				'titel'    => 'Zusammenfassung (Schritt 2)',
				'callback' => array( __CLASS__, 'zusammenfassung' ),
			),
			'danke'             => array(
				'titel'    => 'Meldung nach dem Absenden',
				'callback' => array( __CLASS__, 'danke_baustein' ),
			),
			'bestaetigung_mail' => array(
				'titel'    => 'Eingangsbestätigung (Betreff und Text der E-Mail)',
				'callback' => array( __CLASS__, 'bestaetigung_baustein' ),
			),
			'muster_formular'   => array(
				'titel'    => 'Muster-Widerrufsformular',
				'callback' => array( __CLASS__, 'muster_formular' ),
			),
			'datenschutz'       => array(
				'titel'    => 'Absatz für die Datenschutzerklärung',
				'callback' => array( __CLASS__, 'datenschutz' ),
			),
		);
	}

	/**
	 * Text eines Bausteins für die aktuellen Einstellungen. Unbekannte id: leer.
	 *
	 * @param string $id Baustein.
	 * @return string
	 */
	public static function text( $id ) {
		$b = self::bausteine();
		if ( ! isset( $b[ $id ] ) || ! is_callable( $b[ $id ]['callback'] ) ) {
			return '';
		}
		return (string) call_user_func( $b[ $id ]['callback'] );
	}

	/**
	 * Formulartexte als ein Text, Zeile für Zeile „Schlüssel: Text“.
	 *
	 * @return string
	 */
	public static function formular_text() {
		$zeilen = array();
		foreach ( self::formular() as $k => $v ) {
			$zeilen[] = $k . ': ' . $v;
		}
		return implode( "\n", $zeilen );
	}

	/**
	 * Danke-Meldung, wie sie das gewählte Formular zeigt (eigenes Formular oder Fluent Forms).
	 *
	 * @return string
	 */
	public static function danke_baustein() {
		if ( 'fluent' === FFWB_Settings::get( 'formular' ) ) {
			$f = self::fluent();
			return $f['danke'];
		}
		return self::danke( '' );
	}

	/**
	 * Eingangsbestätigung mit Betreff und Text, Platzhalter statt Angaben.
	 *
	 * @return string
	 */
	public static function bestaetigung_baustein() {
		return 'Betreff: ' . self::bestaetigung_betreff() . "\n\n" . self::bestaetigung_text();
	}

	/**
	 * Kurze Texte nach Ansprache und Absender (wie ffw_t() im Snippet).
	 *
	 * @param string $k Schlüssel.
	 * @return string
	 */
	public static function t( $k ) {
		$sie = self::sie();
		$wir = self::wir();
		$w   = FFWB_Settings::get( 'wort_vertrag' );
		$t   = array(
			'betreff'    => $sie ? 'Eingangsbestätigung Ihres Widerrufs' : 'Eingangsbestätigung deines Widerrufs',
			'vorschau'   => $sie ? 'Ihr Widerruf ist eingegangen. Hier ist Ihre Bestätigung mit Datum und Uhrzeit.' : 'Dein Widerruf ist eingegangen. Hier ist deine Bestätigung mit Datum und Uhrzeit.',
			'hallo'      => $sie ? 'Guten Tag,' : 'Hallo,',
			'eingang'    => ( $sie ? 'Ihr' : 'dein' ) . ' Widerruf ist bei ' . ( $wir ? 'uns' : 'mir' ) . ' eingegangen. Diese E-Mail ist ' . ( $sie ? 'Ihre' : 'deine' ) . ' Eingangsbestätigung.',
			'erklaerung' => $sie ? 'Ihre Erklärung:' : 'Deine Erklärung:',
			'weiter'     => 'Diese E-Mail bestätigt den Eingang ' . ( $sie ? 'Ihrer' : 'deiner' ) . ' Erklärung. Wie es mit ' . ( $sie ? 'Ihrer' : 'deiner' ) . ' ' . $w . ' und ' . FFWB_Settings::get( 'folge' ) . ' weitergeht, ' . ( $wir ? 'schreiben wir' : 'schreibe ich' ) . ' ' . ( $sie ? 'Ihnen' : 'dir' ) . ' in den nächsten Tagen persönlich.',
			'fragen'     => $sie ? 'Haben Sie Fragen, antworten Sie einfach auf diese E-Mail.' : 'Hast du Fragen, antworte einfach auf diese E-Mail.',
			'gruss'      => $sie ? 'Freundliche Grüße' : 'Herzliche Grüße',
			'f_vorname'  => $sie ? 'Bitte tragen Sie Ihren Vornamen ein.' : 'Bitte trag deinen Vornamen ein.',
			'f_nachname' => $sie ? 'Bitte tragen Sie Ihren Nachnamen ein.' : 'Bitte trag deinen Nachnamen ein.',
			'f_email'    => $sie ? 'Bitte tragen Sie Ihre E-Mail-Adresse ein.' : 'Bitte trag deine E-Mail-Adresse ein.',
			'f_vertrag'  => $sie ? 'Bitte tragen Sie ein, welchen Vertrag Sie widerrufen.' : 'Bitte trag ein, welchen Vertrag du widerrufst.',
			'f_mailform' => $sie ? 'Bitte prüfen Sie die E-Mail-Adresse. So ist sie richtig aufgebaut: name@beispiel.de' : 'Bitte prüf die E-Mail-Adresse. So ist sie richtig aufgebaut: name@beispiel.de',
			'f_server'   => $sie
				? 'Ihr Widerruf ist noch nicht angekommen. Bitte prüfen Sie Ihre Angaben und klicken Sie noch einmal auf „Weiter“ und „Widerruf bestätigen“. Klappt es wieder nicht, schreiben Sie eine E-Mail an'
				: 'Dein Widerruf ist noch nicht angekommen. Bitte prüf deine Angaben und klick noch einmal auf „Weiter“ und „Widerruf bestätigen“. Klappt es wieder nicht, schreib eine E-Mail an',
			'f_server_neu' => $sie
				? 'Ihr Widerruf ist noch nicht angekommen. Bitte tragen Sie Ihre Angaben noch einmal ein und klicken Sie auf „Weiter“ und „Widerruf bestätigen“. Klappt es wieder nicht, schreiben Sie eine E-Mail an'
				: 'Dein Widerruf ist noch nicht angekommen. Bitte trag deine Angaben noch einmal ein und klick auf „Weiter“ und „Widerruf bestätigen“. Klappt es wieder nicht, schreib eine E-Mail an',
			'f_unklar'   => $sie
				? 'Wir konnten nicht prüfen, ob Ihr Widerruf angekommen ist. Sehen Sie in Ihr Postfach: Haben Sie eine Bestätigung bekommen, ist alles erledigt. Sonst klicken Sie noch einmal auf „Widerruf bestätigen“. Klappt es wieder nicht, schreiben Sie eine E-Mail an'
				: 'Wir konnten nicht prüfen, ob dein Widerruf angekommen ist. Sieh in dein Postfach: Hast du eine Bestätigung bekommen, ist alles erledigt. Sonst klick noch einmal auf „Widerruf bestätigen“. Klappt es wieder nicht, schreib eine E-Mail an',
			'f_server2'  => 'Auch eine E-Mail reicht als Widerruf.',
			'f_flut'     => $sie
				? 'Von Ihrem Anschluss kamen gerade sehr viele Widerrufe. Darum nimmt das Formular im Moment keinen weiteren an. Bitte schicken Sie Ihren Widerruf per E-Mail an'
				: 'Von deinem Anschluss kamen gerade sehr viele Widerrufe. Darum nimmt das Formular im Moment keinen weiteren an. Bitte schick deinen Widerruf per E-Mail an',
			'f_mail_idn' => $sie
				? 'Diese E-Mail-Adresse enthält Umlaute im Teil nach dem @. Das kann das Formular hier nicht verarbeiten. Bitte nehmen Sie eine andere Adresse oder schreiben Sie Ihren Widerruf per E-Mail.'
				: 'Diese E-Mail-Adresse enthält Umlaute im Teil nach dem @. Das kann das Formular hier nicht verarbeiten. Bitte nimm eine andere Adresse oder schreib deinen Widerruf per E-Mail.',
			'f_felder'   => $sie ? 'Bitte prüfen Sie die markierten Felder.' : 'Bitte prüf die markierten Felder.',
		);
		return isset( $t[ $k ] ) ? $t[ $k ] : '';
	}

	/**
	 * Texte des eigenen Formulars (Schritt 1 und 2). Schlüssel => Text, alles reiner Text.
	 *
	 * @return array
	 */
	public static function formular() {
		$sie = self::sie();
		$bsp = (string) FFWB_Settings::get( 'vertrag_beispiel' );
		$t   = array(
			'schritt1'     => 'Schritt 1 von 2: ' . ( $sie ? 'Ihre' : 'Deine' ) . ' Angaben',
			'hinweis'      => $sie ? 'Pflicht sind nur Ihr Name, Ihre E-Mail-Adresse und welchen Vertrag Sie widerrufen. Einen Grund müssen Sie nicht nennen.' : 'Pflicht sind nur dein Name, deine E-Mail-Adresse und welchen Vertrag du widerrufst. Einen Grund musst du nicht nennen.',
			'l_vorname'    => 'Vorname',
			'l_nachname'   => 'Nachname',
			'l_email'      => 'E-Mail-Adresse für die Eingangsbestätigung',
			'h_email'      => $sie ? 'An diese Adresse geht sofort Ihre Eingangsbestätigung mit Datum und Uhrzeit.' : 'An diese Adresse geht sofort deine Eingangsbestätigung mit Datum und Uhrzeit.',
			'l_vertrag'    => $sie ? 'Welchen Vertrag widerrufen Sie?' : 'Welchen Vertrag widerrufst du?',
			'h_vertrag'    => $sie
				? 'Am besten Name oder Nummer aus der Bestätigung, die Sie bei der Buchung oder Bestellung bekommen haben. Wissen Sie es nicht, beschreiben Sie kurz, was Sie gebucht oder bestellt haben. Nur ein Teil? Schreiben Sie dazu, welcher.'
				: 'Am besten Name oder Nummer aus der Bestätigung, die du bei der Buchung oder Bestellung bekommen hast. Weißt du es nicht, beschreib kurz, was du gebucht oder bestellt hast. Nur ein Teil? Schreib dazu, welcher.',
			'p_vertrag'    => '' !== $bsp ? 'z. B. ' . $bsp : '',
			'l_datum'      => FFWB_Settings::get( 'datum_label' ) . ( $sie ? ' (falls Sie es wissen)' : ' (falls du es weißt)' ),
			'h_datum'      => 'Hilft beim Zuordnen, ist aber freiwillig.',
			'p_datum'      => 'TT.MM.JJJJ',
			'weiter'       => 'Weiter',
			'zurueck'      => 'Zurück',
			'bestaetigen'  => 'Widerruf bestätigen',
			'schritt2'     => 'Schritt 2 von 2: ' . ( $sie ? 'Bitte prüfen Sie Ihre Angaben' : 'Bitte prüf deine Angaben' ),
			's2_intro'     => 'Mit dem Knopf „Widerruf bestätigen“ ' . ( $sie ? 'schicken Sie' : 'schickst du' ) . ' diese Erklärung an ' . FFWB_Settings::get( 'vertragspartnerin' ) . ':',
			'erklaerung'   => 'Hiermit widerrufe ich den von mir abgeschlossenen Vertrag.',
			's2_aendern'   => $sie ? 'Stimmt etwas nicht, gehen Sie mit „Zurück“ zu Ihren Angaben und ändern Sie sie.' : 'Stimmt etwas nicht, geh mit „Zurück“ zu deinen Angaben und ändere sie.',
			'z_name'       => 'Name',
			'z_email'      => 'E-Mail-Adresse',
			'z_vertrag'    => 'Vertrag',
			'z_datum'      => FFWB_Settings::get( 'datum_label' ),
			'keine_angabe' => 'keine Angabe',
			'f_vorname'    => self::t( 'f_vorname' ),
			'f_nachname'   => self::t( 'f_nachname' ),
			'f_email'      => self::t( 'f_email' ),
			'f_vertrag'    => self::t( 'f_vertrag' ),
			'f_mailform'   => self::t( 'f_mailform' ),
			'f_felder'     => self::t( 'f_felder' ),
			'f_server'     => self::t( 'f_server' ),
			'f_server2'    => self::t( 'f_server2' ),
			'f_server_neu' => self::t( 'f_server_neu' ),
			'f_unklar'     => self::t( 'f_unklar' ),
			'f_flut'       => self::t( 'f_flut' ),
			'f_mail_idn'   => self::t( 'f_mail_idn' ),
			'senden'       => 'Wird gesendet …',
		);
		// Texte der Auswahl nur, wenn Angebote eingetragen sind. Sonst bleibt die Prüfsumme der Formulartexte gleich.
		return FFWB_Angebote::liste() ? array_merge( $t, self::auswahl() ) : $t;
	}

	/**
	 * Texte der Vertrags-Auswahl.
	 *
	 * @return array
	 */
	protected static function auswahl() {
		$sie = self::sie();
		return array(
			'o_leer'    => 'Bitte auswählen',
			'o_anderes' => 'Anderes oder ich weiß es nicht',
			'h_wahl'    => $sie
				? 'Der Name steht in Ihrer Buchungs- oder Bestellbestätigung. Sie finden ihn nicht, widerrufen mehrere Verträge oder nur einen Teil? Dann wählen Sie „Anderes oder ich weiß es nicht“ und beschreiben Sie es kurz.'
				: 'Der Name steht in deiner Buchungs- oder Bestellbestätigung. Du findest ihn nicht, widerrufst mehrere Verträge oder nur einen Teil? Dann wähl „Anderes oder ich weiß es nicht“ und beschreib es kurz.',
			'l_anderes' => $sie ? 'Vertrag in Ihren Worten' : 'Vertrag in deinen Worten',
			'h_anderes' => $sie
				? 'Füllen Sie das Feld aus, wenn Sie „Anderes oder ich weiß es nicht“ gewählt haben. Es reicht der Name, eine Nummer oder eine kurze Beschreibung.'
				: 'Füll das Feld aus, wenn du „Anderes oder ich weiß es nicht“ gewählt hast. Es reicht der Name, eine Nummer oder eine kurze Beschreibung.',
			'f_wahl'    => $sie ? 'Bitte wählen Sie aus, welchen Vertrag Sie widerrufen.' : 'Bitte wähl aus, welchen Vertrag du widerrufst.',
			'f_anderes' => $sie ? 'Bitte beschreiben Sie kurz, welchen Vertrag Sie widerrufen.' : 'Bitte beschreib kurz, welchen Vertrag du widerrufst.',
		);
	}

	/**
	 * Zusammenfassung in Schritt 2 als Text (Vorschau für die Prüfung).
	 *
	 * @return string
	 */
	public static function zusammenfassung() {
		$f = self::formular();
		return $f['schritt2'] . "\n" . $f['s2_intro'] . "\n" . $f['erklaerung'] . "\n" . $f['z_name'] . ', ' . $f['z_email'] . ', ' . $f['z_vertrag'] . ', ' . $f['z_datum'] . "\n" . $f['s2_aendern'];
	}

	/**
	 * Meldung nach dem Absenden (HTML). Ohne Adresse heißt es „an die angegebene Adresse“.
	 *
	 * @param string $email    Adresse der Person oder leer.
	 * @param bool   $gesendet Ging die Eingangsbestätigung automatisch raus.
	 * @return string
	 */
	public static function danke( $email, $gesendet = true ) {
		$sie = self::sie();
		$wir = self::wir();
		$pf  = (string) FFWB_Settings::get( 'postfach' );
		$an  = '' !== $email ? esc_html( $email ) : 'die angegebene Adresse';
		$ml  = '' !== $pf ? '<a href="mailto:' . esc_attr( $pf ) . '">' . esc_html( $pf ) . '</a>' : 'die E-Mail-Adresse im Impressum';
		if ( ! $gesendet ) {
			// Keine automatische Bestätigung (Bremse, Versandfehler, Prüfung): Sie kommt von Hand.
			return '<p><strong>' . ( $sie ? 'Ihr' : 'Dein' ) . ' Widerruf ist angekommen.</strong></p><p>'
				. 'Die Eingangsbestätigung mit Datum und Uhrzeit ' . ( $wir ? 'schicken wir' : 'schicke ich' ) . ' ' . ( $sie ? 'Ihnen' : 'dir' ) . ' von Hand an ' . $an . '. Das kann etwas dauern. '
				. ( $sie
					? 'Sie müssen nichts noch einmal abschicken. Haben Sie Fragen, schreiben Sie an ' . $ml . '.'
					: 'Du musst nichts noch einmal abschicken. Hast du Fragen, schreib an ' . $ml . '.' )
				. '</p>';
		}
		return '<p><strong>' . ( $sie ? 'Ihr' : 'Dein' ) . ' Widerruf ist eingegangen.</strong></p><p>'
			. 'Die Eingangsbestätigung mit Datum und Uhrzeit geht an ' . $an . '. Sie kommt meist innerhalb weniger Minuten. '
			. ( $sie
				? 'Sehen Sie keine E-Mail, schauen Sie bitte auch im Spam-Ordner nach. Ist sie nach einer Stunde noch nicht da, schreiben Sie an ' . $ml . '. Ihr Widerruf ist trotzdem angekommen, Sie müssen nichts noch einmal abschicken.'
				: 'Siehst du keine E-Mail, schau bitte auch im Spam-Ordner nach. Ist sie nach einer Stunde noch nicht da, schreib an ' . $ml . '. Dein Widerruf ist trotzdem angekommen, du musst nichts noch einmal abschicken.' )
			. '</p>';
	}

	/**
	 * Meldung, wenn die Adresse mit dem Danke-Schlüssel abgelaufen ist oder schon geöffnet wurde.
	 * Sagt nicht, dass eine Bestätigung verschickt wurde.
	 *
	 * @param string $formular Adresse des Formulars ohne Schlüssel.
	 * @return string HTML.
	 */
	public static function abgelaufen( $formular ) {
		$sie = self::sie();
		$pf  = (string) FFWB_Settings::get( 'postfach' );
		$ml  = '' !== $pf ? '<a href="mailto:' . esc_attr( $pf ) . '">' . esc_html( $pf ) . '</a>' : 'die E-Mail-Adresse im Impressum';
		return '<p><strong>Diese Seite ist abgelaufen.</strong></p><p>'
			. ( $sie
				? 'Ob Ihr Widerruf angekommen ist, sehen Sie an der Eingangsbestätigung per E-Mail. Haben Sie keine bekommen, schreiben Sie an ' . $ml . '.'
				: 'Ob dein Widerruf angekommen ist, siehst du an der Eingangsbestätigung per E-Mail. Hast du keine bekommen, schreib an ' . $ml . '.' )
			. '</p><p><a href="' . esc_url( $formular ) . '">Zum Formular</a></p>';
	}

	/**
	 * Text der Seite „Vertrag widerrufen“ ohne Formular (HTML, drei Absätze: vor dem Formular zwei, danach einer).
	 *
	 * @return array vorher (HTML), nachher (HTML).
	 */
	public static function seite_teile() {
		$sie = self::sie();
		$wir = self::wir();
		$pf  = (string) FFWB_Settings::get( 'postfach' );
		$ml  = '<a href="mailto:' . esc_attr( $pf ) . '">' . esc_html( $pf ) . '</a>';
		$bel = FFWB_Settings::url( FFWB_Settings::get( 'belehrung' ) );
		$ds  = FFWB_Settings::url( FFWB_Settings::get( 'datenschutz' ) );
		$f   = esc_html( FFWB_Settings::get( 'firma' ) );

		$p1 = ( $sie ? 'Sie möchten einen Vertrag mit ' : 'Du möchtest einen Vertrag mit ' ) . $f . ' widerrufen? '
			. ( $sie
				? 'Tragen Sie hier Ihre Angaben ein, prüfen Sie sie im zweiten Schritt und schicken Sie den Widerruf mit „Widerruf bestätigen“ ab. Danach bekommen Sie eine Eingangsbestätigung per E-Mail mit Datum und Uhrzeit.'
				: 'Trag hier deine Angaben ein, prüf sie im zweiten Schritt und schick den Widerruf mit „Widerruf bestätigen“ ab. Danach bekommst du eine Eingangsbestätigung per E-Mail mit Datum und Uhrzeit.' );
		$p2 = ( $sie ? 'Sie können auch formlos per E-Mail an ' : 'Du kannst auch formlos per E-Mail an ' ) . $ml
			. ' widerrufen oder per Brief an ' . esc_html( FFWB_Settings::brief_anschrift() ) . '.'
			. ( $bel ? ' Frist und Folgen stehen in der <a href="' . esc_url( $bel ) . '">Widerrufsbelehrung</a>.' : '' );
		$p3 = ( $sie ? 'Ihre' : 'Deine' ) . ' Angaben ' . ( $wir ? 'nutzen wir' : 'nutzt ' . $f ) . ' nur, um '
			. ( $sie ? 'Ihren' : 'deinen' ) . ' Widerruf zu bearbeiten und ' . ( $sie ? 'Ihnen' : 'dir' ) . ' den Eingang zu bestätigen.'
			. ( $ds ? ' Mehr dazu in der <a href="' . esc_url( $ds ) . '">Datenschutzerklärung</a>.' : '' );

		return array(
			'vorher'  => '<p>' . $p1 . '</p><p>' . $p2 . '</p>',
			'nachher' => '<p class="ffwb-seite-datenschutz">' . $p3 . '</p>',
		);
	}

	/**
	 * Seitentext als Ganzes (Platzhalter [Formular] an der Stelle des Formulars).
	 *
	 * @return string
	 */
	public static function seite() {
		$t = self::seite_teile();
		return $t['vorher'] . "\n[Formular]\n" . $t['nachher'];
	}

	/**
	 * Inhalt der Seite für den Einrichtungsknopf, als Blöcke.
	 *
	 * @param string $formular Block- oder Shortcode-Markup für das Formular.
	 * @return string
	 */
	public static function seite_inhalt( $formular ) {
		$t   = self::seite_teile();
		$out = '';
		foreach ( preg_split( '~(?<=</p>)~', $t['vorher'], -1, PREG_SPLIT_NO_EMPTY ) as $p ) {
			$out .= "<!-- wp:paragraph -->\n" . $p . "\n<!-- /wp:paragraph -->\n\n";
		}
		$out .= $formular . "\n\n";
		$out .= "<!-- wp:paragraph {\"className\":\"ffwb-seite-datenschutz\"} -->\n" . $t['nachher'] . "\n<!-- /wp:paragraph -->\n";
		return $out;
	}

	/**
	 * Platzhalter-Daten für Vorschauen der Mail.
	 *
	 * @return array
	 */
	protected static function beispiel_daten() {
		return array(
			'name'    => '[Name]',
			'email'   => '[E-Mail-Adresse]',
			'vertrag' => '[Vertrag]',
			'datum'   => '[Datum]',
			'zeit'    => '[Datum, Uhrzeit] Uhr (deutsche Zeit, MEZ oder MESZ)',
		);
	}

	/**
	 * Betreff der Eingangsbestätigung.
	 *
	 * @return string
	 */
	public static function bestaetigung_betreff() {
		return self::t( 'betreff' );
	}

	/**
	 * Eingangsbestätigung als HTML (wie ffw_mail_html()).
	 *
	 * @param array|null $d name, email, vertrag, datum, zeit. Null: Platzhalter.
	 * @return string
	 */
	public static function bestaetigung_mail( $d = null ) {
		$d     = is_array( $d ) ? $d : self::beispiel_daten();
		$c     = FFWB_Settings::all();
		$e     = function ( $s ) {
			return esc_html( $s );
		};
		$haupt = esc_attr( $c['farbe_haupt'] );
		$fl    = esc_attr( $c['farbe_flaeche'] );
		$ak    = esc_attr( $c['farbe_akzent'] );
		$tx    = esc_attr( $c['farbe_text'] );
		$row   = function ( $label, $value ) use ( $e, $haupt ) {
			return '<tr><td style="padding:4px 12px 4px 0;vertical-align:top;color:' . $haupt . ';font-weight:600;white-space:nowrap;">' . $e( $label ) . '</td><td style="padding:4px 0;vertical-align:top;">' . $e( $value ) . '</td></tr>';
		};
		$rows  = $row( 'Name', $d['name'] ) . $row( 'E-Mail-Adresse', $d['email'] ) . $row( 'Vertrag', $d['vertrag'] );
		$rows .= $row( $c['datum_label'], '' !== $d['datum'] ? $d['datum'] : 'keine Angabe' );
		$pf    = $c['postfach'];
		$links = '<a href="mailto:' . esc_attr( $pf ) . '" style="color:' . $fl . ';">' . esc_html( $pf ) . '</a>';
		foreach ( array(
			'Impressum'   => FFWB_Settings::url( $c['impressum'] ),
			'Datenschutz' => FFWB_Settings::url( $c['datenschutz'] ),
		) as $label => $u ) {
			if ( $u ) {
				$links .= ' · <a href="' . esc_url( $u ) . '" style="color:' . $fl . ';">' . $label . '</a>';
			}
		}
		return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $e( self::t( 'betreff' ) ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:' . $fl . ';">'
			. '<div style="display:none;max-height:0;overflow:hidden;">' . $e( self::t( 'vorschau' ) ) . '</div>'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $fl . ';"><tr><td align="center" style="padding:28px 12px;">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-top:4px solid ' . $ak . ';">'
			. '<tr><td style="padding:32px 32px 8px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:' . $tx . ';">'
			. ( '' !== $c['firma'] ? '<p style="margin:0 0 4px;font-size:12px;letter-spacing:2px;text-transform:uppercase;color:' . $haupt . ';">' . $e( $c['firma'] ) . '</p>' : '' )
			. '<h1 style="margin:0 0 20px;font-family:' . esc_attr( $c['schrift_titel'] ) . ';font-size:26px;line-height:1.25;font-weight:normal;color:' . $haupt . ';">' . $e( self::t( 'betreff' ) ) . '</h1>'
			. '<p style="margin:0 0 14px;">' . $e( self::t( 'hallo' ) ) . '</p>'
			. '<p style="margin:0 0 20px;">' . $e( self::t( 'eingang' ) ) . '</p>'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $fl . ';border-left:3px solid ' . $haupt . ';"><tr><td style="padding:16px 18px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.55;color:' . $tx . ';">'
			. '<p style="margin:0 0 10px;"><strong style="color:' . $haupt . ';">Eingegangen am:</strong> ' . $e( $d['zeit'] ) . '</p>'
			. '<p style="margin:0 0 8px;"><strong style="color:' . $haupt . ';">' . $e( self::t( 'erklaerung' ) ) . '</strong><br>Hiermit widerrufe ich den von mir abgeschlossenen Vertrag.</p>'
			. '<table role="presentation" cellpadding="0" cellspacing="0" style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:' . $tx . ';">' . $rows . '</table>'
			. '</td></tr></table>'
			. '<p style="margin:20px 0 14px;">' . $e( self::t( 'weiter' ) ) . '</p>'
			. '<p style="margin:0 0 20px;">' . $e( self::t( 'fragen' ) ) . '</p>'
			. '<p style="margin:0 0 28px;">' . $e( self::t( 'gruss' ) ) . '<br>' . $e( $c['gruss_name'] ) . '</p>'
			. '</td></tr>'
			. '<tr><td style="padding:18px 32px;background:' . $haupt . ';font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:' . $fl . ';">'
			. $e( $c['anschrift'] ) . '<br>' . $links
			. '</td></tr></table></td></tr></table></body></html>';
	}

	/**
	 * Eingangsbestätigung als Text (wie ffw_mail_text()).
	 *
	 * @param array|null $d name, email, vertrag, datum, zeit. Null: Platzhalter.
	 * @return string
	 */
	public static function bestaetigung_text( $d = null ) {
		$d  = is_array( $d ) ? $d : self::beispiel_daten();
		$c  = FFWB_Settings::all();
		$t  = self::t( 'betreff' ) . "\n\n" . self::t( 'hallo' ) . "\n\n" . self::t( 'eingang' ) . "\n\n";
		$t .= 'Eingegangen am: ' . $d['zeit'] . "\n\n" . self::t( 'erklaerung' ) . "\nHiermit widerrufe ich den von mir abgeschlossenen Vertrag.\n";
		$t .= 'Name: ' . $d['name'] . "\nE-Mail-Adresse: " . $d['email'] . "\nVertrag: " . $d['vertrag'] . "\n" . $c['datum_label'] . ': ' . ( '' !== $d['datum'] ? $d['datum'] : 'keine Angabe' ) . "\n\n";
		$t .= self::t( 'weiter' ) . "\n\n" . self::t( 'fragen' ) . "\n\n" . self::t( 'gruss' ) . "\n" . $c['gruss_name'] . "\n\n";
		$t .= $c['anschrift'] . ' · ' . $c['postfach'] . "\n";
		return $t;
	}

	/**
	 * Wo die Kundin einen Eintrag findet (für Warnungen und Sammelbericht).
	 *
	 * @param string $quelle eigen oder fluent.
	 * @return string
	 */
	public static function wo_eintraege( $quelle ) {
		if ( 'fluent' === $quelle ) {
			return 'In WordPress links auf Fluent Forms > Einträge';
		}
		return 'In WordPress links auf Widerrufsbutton > Einträge (' . admin_url( 'admin.php?page=ffwb&tab=eintraege' ) . ')';
	}

	/**
	 * Warnung, wenn keine Eingangsbestätigung rausging.
	 *
	 * @param int    $nr     Eintragsnummer.
	 * @param string $quelle eigen oder fluent.
	 * @param string $zeit   Eingangszeit.
	 * @param string $grund  Grund.
	 * @param array  $d      Daten für den Mailtext.
	 * @return array betreff, text.
	 */
	public static function warnung( $nr, $quelle, $zeit, $grund, $d ) {
		return array(
			'betreff' => 'Achtung: Eingangsbestätigung Widerruf nicht verschickt (Eintrag #' . (int) $nr . ')',
			'text'    => 'Über „Vertrag widerrufen“ ist ein Widerruf eingegangen (' . $zeit . "), die automatische Eingangsbestätigung ist aber nicht rausgegangen.\nGrund: " . $grund
				. "\n\nBitte noch heute erledigen: " . self::wo_eintraege( $quelle ) . ', Eintrag #' . (int) $nr . ' öffnen. Ist es eine echte Person, schick ihr den Text unten als E-Mail an die angegebene Adresse. Das Gesetz verlangt die Bestätigung unverzüglich.' . "\n\n" . self::bestaetigung_text( $d ),
		);
	}

	/**
	 * Fehlende Einstellungen als deutscher Text für Mails.
	 *
	 * @param string[] $codes Codes aus FFWB_Settings::fehlt().
	 * @return string
	 */
	public static function fehlt_text( $codes ) {
		$namen = array(
			'formular_id'       => 'Nummer des Fluent-Formulars',
			'postfach'          => 'Postfach',
			'absender'          => 'Absender, Firma oder Gruß',
			'vertragspartnerin' => 'Vertragspartnerin',
			'anschrift'         => 'Anschrift',
		);
		$out = array();
		foreach ( (array) $codes as $c ) {
			$out[] = isset( $namen[ $c ] ) ? $namen[ $c ] : $c;
		}
		return implode( ', ', $out );
	}

	/**
	 * Grund für die Warnung.
	 *
	 * @param string $code  Code: einrichtung, adresse, spam, ip, adresse_tag, gesamt, versand.
	 * @param string $extra Zusatz (fehlende Einstellung, bereinigte Adresse).
	 * @return string
	 */
	public static function warn_grund( $code, $extra = '' ) {
		switch ( $code ) {
			case 'einrichtung':
				return 'Das Plugin ist nicht fertig eingerichtet (fehlt: ' . $extra . '). Darum ging keine Bestätigung raus.';
			case 'adresse':
				return 'Die E-Mail-Adresse war ungültig: ' . $extra;
			case 'spam':
				return 'Der Eintrag wurde als Spam markiert.';
			case 'ip':
				return 'Zu viele Widerrufe von derselben Verbindung in kurzer Zeit (Schutz gegen Missbrauch). Weitere Absendungen dieser Verbindung kommen gesammelt in einem Bericht.';
			case 'adresse_tag':
				return 'Zu viele Widerrufe an dieselbe Adresse an einem Tag (Schutz gegen Missbrauch).';
			case 'gesamt':
				return 'Zu viele Widerrufe insgesamt in kurzer Zeit (Schutz gegen Missbrauch). Weitere kommen gesammelt in einem Bericht.';
		}
		return 'Der Mailversand der Website ist fehlgeschlagen.';
	}

	/**
	 * Notfall-Warnung: Widerruf eingegangen, aber nicht gespeichert. Mit allen Angaben.
	 *
	 * @param string $zeit      Eingangszeit.
	 * @param array  $d         Daten (name, email, vertrag, datum, zeit).
	 * @param string $email_roh Eingegebene Adresse (falls sie ungültig war).
	 * @param bool   $gesendet  Ging die Eingangsbestätigung raus.
	 * @param array  $werte     Angaben wie eingegeben, je bis 255 Zeichen (vorname, nachname, email, vertrag, datum).
	 * @param bool   $spam      Als Spam markiert (Fallenfeld gefüllt).
	 * @return array betreff, text.
	 */
	public static function notfall_warnung( $zeit, $d, $email_roh, $gesendet, $werte = array(), $spam = false ) {
		$c  = FFWB_Settings::all();
		$d  = array_merge(
			array(
				'name'    => '',
				'email'   => '',
				'vertrag' => '',
				'datum'   => '',
				'zeit'    => $zeit,
			),
			is_array( $d ) ? $d : array()
		);
		$t  = 'Über „Vertrag widerrufen“ ist ein Widerruf eingegangen (' . $zeit . '). Die Website konnte ihn aber nicht speichern. Diese E-Mail ist darum der einzige Nachweis. Bitte heb sie auf.' . "\n\n";
		if ( $spam ) {
			$t .= 'Hinweis: Der Eingang ist als Spam markiert (Fallenfeld gefüllt). Bitte prüf, ob eine echte Person dahintersteht.' . "\n\n";
		}
		$t .= 'Name: ' . $d['name'] . "\nE-Mail-Adresse: " . ( '' !== $d['email'] ? $d['email'] : $email_roh ) . "\nVertrag: " . $d['vertrag'] . "\n" . $c['datum_label'] . ': ' . ( '' !== $d['datum'] ? $d['datum'] : 'keine Angabe' ) . "\nEingegangen am: " . $zeit . "\n\n";
		if ( is_array( $werte ) && '' !== implode( '', $werte ) ) {
			$t .= 'Angaben wie eingegeben (ungekürzt bis 255 Zeichen):' . "\n";
			$namen = array(
				'vorname'  => 'Vorname',
				'nachname' => 'Nachname',
				'email'    => 'E-Mail-Adresse',
				'vertrag'  => 'Vertrag',
				'datum'    => $c['datum_label'],
			);
			foreach ( $namen as $k => $n ) {
				$t .= $n . ': ' . ( isset( $werte[ $k ] ) ? (string) $werte[ $k ] : '' ) . "\n";
			}
			$t .= "\n";
		}
		if ( $spam ) {
			$t .= 'Die automatische Eingangsbestätigung geht bei Spam nicht raus. Ist es eine echte Person, bestätig ihr den Eingang bitte noch heute von Hand.' . "\n";
		} elseif ( $gesendet ) {
			$t .= 'Die automatische Eingangsbestätigung ist rausgegangen.' . "\n";
		} else {
			$t .= 'Die automatische Eingangsbestätigung ist nicht rausgegangen. Bitte noch heute erledigen: Schick der Person den Text unten als E-Mail an die angegebene Adresse. Das Gesetz verlangt die Bestätigung unverzüglich.' . "\n\n" . self::bestaetigung_text( $d );
		}
		$t .= "\nBitte lass auch prüfen, warum die Website nicht speichern konnte (Datenbank, Speicherplatz).";
		return array(
			'betreff' => 'Achtung: Widerruf eingegangen, aber nicht gespeichert',
			'text'    => $t,
		);
	}

	/**
	 * Warnung bei einem Fehler im Ablauf.
	 *
	 * @param int    $nr     Eintragsnummer.
	 * @param string $quelle eigen oder fluent.
	 * @param string $zeit   Eingangszeit.
	 * @param string $fehler Meldung.
	 * @return array betreff, text.
	 */
	public static function fehler_warnung( $nr, $quelle, $zeit, $fehler ) {
		return array(
			'betreff' => 'Achtung: Fehler bei Widerruf (Eintrag #' . (int) $nr . ')',
			'text'    => 'Beim Verarbeiten eines Widerrufs (' . $zeit . ') ist ein Fehler aufgetreten: ' . $fehler . "\nDie Eingangsbestätigung ist vermutlich nicht verschickt. Bitte noch heute erledigen: " . self::wo_eintraege( $quelle ) . ', den Eintrag öffnen und der Person den Eingang von Hand bestätigen.',
		);
	}

	/**
	 * Sammelbericht.
	 *
	 * @param array $zeilen Zeilen „- Eintrag #…“.
	 * @param bool  $fluent Gibt es Einträge aus Fluent Forms.
	 * @param bool  $eigen  Gibt es Einträge aus dem eigenen Formular.
	 * @param int   $mehr   Weitere offene Einträge über der Grenze von 500.
	 * @return array betreff, text.
	 */
	public static function sammelbericht( $zeilen, $fluent, $eigen, $mehr = 0 ) {
		$n   = count( $zeilen );
		if ( $mehr > 0 ) {
			$zeilen[] = '';
			$zeilen[] = 'Mehr als 500 Widerrufe sind offen. ' . (int) $mehr . ' weitere stehen nicht in dieser Liste. Du findest sie in den Einträgen.';
		}
		$wo  = array();
		if ( $eigen ) {
			$wo[] = self::wo_eintraege( 'eigen' );
		}
		if ( $fluent ) {
			$wo[] = self::wo_eintraege( 'fluent' );
		}
		return array(
			'betreff' => 'Achtung: ' . $n . ' Widerrufe ohne Eingangsbestätigung (Sammelbericht)',
			'text'    => 'Diese ' . $n . " Widerrufe haben keine automatische Eingangsbestätigung bekommen und wurden nicht einzeln gemeldet (zu viele in kurzer Zeit, ungewöhnlich schnell abgeschickt oder als Spam markiert):\n\n" . implode( "\n", $zeilen )
				. "\n\nBitte noch heute jeden Eintrag ansehen und echten Personen den Eingang von Hand bestätigen (Inhalt der Erklärung, Datum und Uhrzeit des Eingangs). " . implode( '. ', $wo ) . '.',
		);
	}

	/**
	 * Adresse der Seite „Vertrag widerrufen“ für Rechtstexte.
	 *
	 * @return string
	 */
	public static function seiten_adresse() {
		// Die echte Adresse der Seite, falls es sie schon gibt (auch nach einer Umbenennung).
		$p = FFWB_Fuss::seite();
		if ( $p && 'publish' === $p->post_status ) {
			$l = get_permalink( $p );
			if ( is_string( $l ) && '' !== $l ) {
				return $l;
			}
		}
		return home_url( '/' . FFWB_Settings::get( 'seite_slug' ) . '/' );
	}

	/**
	 * Absatz für die Widerrufsbelehrung (Sie-Form, wie die gesetzliche Belehrung).
	 *
	 * @return string
	 */
	public static function belehrung_absatz() {
		$wir = self::wir();
		return 'Sie können Ihr Widerrufsrecht auch online unter ' . self::seiten_adresse() . ' über die Schaltfläche „Vertrag widerrufen“ ausüben, die auf jeder Seite ' . ( $wir ? 'unserer' : 'meiner' ) . ' Website unten verlinkt ist. Wenn Sie diese Online-Funktion nutzen, ' . ( $wir ? 'übermitteln wir' : 'übermittle ich' ) . ' Ihnen unverzüglich auf einem dauerhaften Datenträger (z. B. per E-Mail) eine Eingangsbestätigung mit Informationen zum Inhalt der Widerrufserklärung sowie dem Datum und der Uhrzeit ihres Eingangs.';
	}

	/**
	 * Muster-Widerrufsformular. Bei reinen Dienstleistungen ohne „Kauf der folgenden Waren“ und „erhalten am“.
	 *
	 * @return string
	 */
	public static function muster_formular() {
		$angebot = (array) FFWB_Settings::get( 'angebot' );
		$waren   = in_array( 'waren', $angebot, true );
		$an      = self::an_zeile();
		$ueber   = $waren ? 'über den Kauf der folgenden Waren (*)/die Erbringung der folgenden Dienstleistung (*)' : 'über die Erbringung der folgenden Dienstleistung (*)';
		$datum   = $waren ? 'Bestellt am (*)/erhalten am (*)' : 'Bestellt am (*)';
		return "Muster-Widerrufsformular\n"
			. "(Wenn Sie den Vertrag widerrufen wollen, dann füllen Sie bitte dieses Formular aus und senden Sie es zurück.)\n"
			. 'An: ' . $an . "\n"
			. 'Hiermit widerrufe(n) ich/wir (*) den von mir/uns (*) abgeschlossenen Vertrag ' . $ueber . ": ______\n"
			. $datum . ": ______\n"
			. "Name des/der Verbraucher(s): ______\n"
			. "Anschrift des/der Verbraucher(s): ______\n"
			. "Unterschrift des/der Verbraucher(s) (nur bei Mitteilung auf Papier): ______\n"
			. "Datum: ______\n"
			. '(*) Unzutreffendes streichen.';
	}

	/**
	 * Empfängerzeile „An:“ im Muster-Widerrufsformular: Vertragspartnerin, Anschrift, Postfach.
	 * Teile der Anschrift, die schon in der Vertragspartnerin stehen (Name, Firma), kommen nur einmal vor.
	 *
	 * @return string
	 */
	public static function an_zeile() {
		$vp    = trim( (string) FFWB_Settings::get( 'vertragspartnerin' ) );
		$teile = '' !== $vp ? array( $vp ) : array();
		$schon = array_map( 'mb_strtolower', array_map( 'trim', explode( ',', $vp ) ) );
		foreach ( explode( ',', FFWB_Settings::brief_anschrift() ) as $t ) {
			$t = trim( $t );
			if ( '' === $t || in_array( mb_strtolower( $t ), $schon, true ) || false !== mb_stripos( $vp, $t ) ) {
				continue;
			}
			$teile[] = $t;
			$schon[] = mb_strtolower( $t );
		}
		$pf = trim( (string) FFWB_Settings::get( 'postfach' ) );
		if ( '' !== $pf ) {
			$teile[] = $pf;
		}
		return implode( ', ', $teile );
	}

	/**
	 * Absatz für die Datenschutzerklärung (Sie-Form).
	 *
	 * @return string
	 */
	public static function datenschutz() {
		$wir    = self::wir();
		$fluent = 'fluent' === FFWB_Settings::get( 'formular' );
		$jahre  = FFWB_Plugin::loeschfrist_jahre();
		$jahre  = $jahre > 0 ? $jahre : 3;
		$uns    = $wir ? 'uns' : 'mich';
		$bei    = $wir ? 'uns' : 'mir';
		// Ob Fluent Forms die IP-Adresse speichert, hängt von dessen Einstellung ab. Der Satz folgt ihr.
		$ip       = FFWB_Fluent::ip_aus() ? 'ohne Ihre IP-Adresse' : 'mit Ihrer IP-Adresse';
		$speicher = $fluent
			? 'Die Angaben werden in der Datenbank ' . ( $wir ? 'unserer' : 'meiner' ) . ' Website gespeichert (Formular-Plugin Fluent Forms, ' . $ip . ', mit Browser und Gerätetyp sowie der Seite, von der das Formular gesendet wurde) und per E-Mail an ' . $uns . ' weitergeleitet.'
			: 'Die Angaben werden in der Datenbank ' . ( $wir ? 'unserer' : 'meiner' ) . ' Website gespeichert, ohne Ihre IP-Adresse. Eine Kopie der Eingangsbestätigung geht per E-Mail an ' . $uns . '.';
		return 'Widerruf über ' . ( $wir ? 'unsere' : 'meine' ) . ' Widerrufsfunktion. Haben Sie bei ' . $bei . ' online einen Vertrag geschlossen, können Sie ihn über die Seite „Vertrag widerrufen“ widerrufen. Dabei ' . ( $wir ? 'verarbeiten wir' : 'verarbeite ich' ) . ' Ihren Namen, Ihre E-Mail-Adresse, Ihre Angabe zum Vertrag, freiwillig das Datum ' . ( in_array( 'waren', (array) FFWB_Settings::get( 'angebot' ), true ) ? 'der Bestellung' : 'der Buchung' ) . ' sowie Datum und Uhrzeit des Eingangs. Zweck ist die Bearbeitung Ihres Widerrufs und die gesetzlich vorgeschriebene Eingangsbestätigung per E-Mail (§ 356a BGB). Rechtsgrundlage ist Art. 6 Abs. 1 lit. c DSGVO, für die Rückabwicklung des Vertrags Art. 6 Abs. 1 lit. b DSGVO. '
			. $speicher . ' Die Eingangsbestätigung ' . ( $wir ? 'versenden wir' : 'versende ich' ) . ' über ' . ( $wir ? 'unser' : 'mein' ) . ' E-Mail-Postfach. Zum Schutz vor Missbrauch des Formulars ' . ( $wir ? 'zählen wir' : 'zähle ich' ) . ' die Absendungen kurzzeitig anhand eines pseudonymisierten Prüfwerts (Hash) Ihrer IP-Adresse und Ihrer E-Mail-Adresse, aus dem sich die Adressen nicht zurückrechnen lassen (höchstens zwei Tage); Rechtsgrundlage ist ' . ( $wir ? 'unser' : 'mein' ) . ' berechtigtes Interesse an einem sicheren Betrieb (Art. 6 Abs. 1 lit. f DSGVO). Die Angaben zum Widerruf ' . ( $wir ? 'speichern wir' : 'speichere ich' ) . ', solange sie für die Abwicklung und als Nachweis gebraucht werden. Danach ' . ( $wir ? 'löschen wir' : 'lösche ich' ) . ' sie, spätestens ' . self::zahlwort( $jahre ) . ' nach Ende des Jahres, in dem der Widerruf eingegangen ist. Einträge, die das Formular als Spam erkennt, ' . ( $wir ? 'löschen wir' : 'lösche ich' ) . ' nach 30 Tagen.';
	}

	/**
	 * „drei Jahre“ und so weiter.
	 *
	 * @param int $n Jahre.
	 * @return string
	 */
	protected static function zahlwort( $n ) {
		$w = array( 1 => 'ein Jahr', 2 => 'zwei Jahre', 3 => 'drei Jahre', 4 => 'vier Jahre', 5 => 'fünf Jahre', 6 => 'sechs Jahre', 10 => 'zehn Jahre' );
		return isset( $w[ $n ] ) ? $w[ $n ] : $n . ' Jahre';
	}

	/**
	 * Texte für das Fluent-Formular, das der Einrichtungsknopf anlegt (wie ffw_bauen.py).
	 *
	 * @return array
	 */
	public static function fluent() {
		$sie = self::sie();
		$f   = self::formular();
		$e   = function ( $s ) {
			return esc_html( $s );
		};
		$pf  = (string) FFWB_Settings::get( 'postfach' );
		$an  = $e( FFWB_Settings::get( 'vertragspartnerin' ) );
		$ml  = '<a href="mailto:' . esc_attr( $pf ) . '">' . esc_html( $pf ) . '</a>';
		return array(
			'intro'     => '<h2 class="ffw-schritt" style="margin:0 0 10px">' . $e( $f['schritt1'] ) . '</h2><p class="ffw-hinweis">' . $e( $f['hinweis'] ) . '</p>',
			'summary'   => '<div class="ffw-pruefen" role="region" aria-label="Schritt 2 von 2: Angaben prüfen">'
				. '<h2 class="ffw-schritt" style="margin:0 0 10px">' . $e( $f['schritt2'] ) . '</h2>'
				. '<p>Mit dem Knopf „Widerruf bestätigen“ ' . ( $sie ? 'schicken Sie' : 'schickst du' ) . ' diese Erklärung an ' . $an . ':</p>'
				. '<p class="ffw-erklaerung">Hiermit widerrufe ich den von mir abgeschlossenen Vertrag.</p>'
				. '<dl class="ffw-liste"><dt>Name</dt><dd data-ffw="name"></dd><dt>E-Mail-Adresse</dt><dd data-ffw="email"></dd>'
				. '<dt>Vertrag</dt><dd data-ffw="vertrag"></dd><dt>' . $e( FFWB_Settings::get( 'datum_label' ) ) . '</dt><dd data-ffw="buchungsdatum"></dd></dl>'
				. '<p>' . $e( $f['s2_aendern'] ) . '</p></div>',
			'danke'     => '<div class="ffw-danke" role="status"><p><strong>' . ( $sie ? 'Ihr' : 'Dein' ) . ' Widerruf ist eingegangen.</strong></p><p>'
				. 'Die Eingangsbestätigung mit Datum und Uhrzeit geht an {inputs.email}. Sie kommt meist innerhalb weniger Minuten. '
				. ( $sie
					? 'Sehen Sie keine E-Mail, schauen Sie bitte auch im Spam-Ordner nach. Ist sie nach einer Stunde noch nicht da, schreiben Sie an ' . $ml . '. Ihr Widerruf ist trotzdem angekommen, Sie müssen nichts noch einmal abschicken.'
					: 'Siehst du keine E-Mail, schau bitte auch im Spam-Ordner nach. Ist sie nach einer Stunde noch nicht da, schreib an ' . $ml . '. Dein Widerruf ist trotzdem angekommen, du musst nichts noch einmal abschicken.' )
				. '</p></div>',
			'meldung'   => '<p>Über „Vertrag widerrufen“ ist ein Widerruf eingegangen. Die Person bekommt automatisch eine Eingangsbestätigung (eine Kopie davon kommt separat an ' . $e( $pf ) . ').</p><p>{all_data}</p>'
				. ( '' !== (string) FFWB_Settings::get( 'zu_tun' ) ? '<p>Zu tun: ' . $e( FFWB_Settings::get( 'zu_tun' ) ) . '</p>' : '' )
				. '<p>Eintrag Nr. {submission.serial_number} in Fluent Forms, Formular „Vertrag widerrufen“.</p>',
		);
	}
}
