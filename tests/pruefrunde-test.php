<?php
/**
 * Funde aus der Prüfrunde zu 1.1.0. Jeder Punkt war vor der Reparatur rot.
 *
 * Aufruf (nur lokale Testseite):  wp eval-file tests/pruefrunde-test.php
 *
 * @package FinesFinestWiderrufsbutton
 */

// phpcs:ignoreFile -- Testskript.

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'FFWB_Plugin' ) ) {
	echo "Plugin nicht geladen.\n";
	return;
}
require_once __DIR__ . '/helfer.php';

FFWB_Test::sichern();
$ffwb_pt_eintrag = null;
add_action( 'ffwb_nach_widerruf', function ( $e ) use ( &$ffwb_pt_eintrag ) {
	$ffwb_pt_eintrag = $e;
} );

/** Text der letzten Bestätigung an eine Adresse. */
function ffwb_pt_mail( $an ) {
	foreach ( array_reverse( FFWB_Test::$mails ) as $m ) {
		if ( in_array( $an, (array) $m['to'], true ) ) {
			return html_entity_decode( (string) $m['message'], ENT_QUOTES, 'UTF-8' );
		}
	}
	return '';
}

try {
	// ------------------------------------------------------------------ A1. angebot nur beim ganzen Angebot
	FFWB_Test::einrichten( array( 'angebote' => "coaching | Coaching\nkurs | Kurs Frühling" ) );
	foreach ( array(
		array( 'coaching', '', 'coaching', '' ),
		array( 'coaching', 'nur Modul 2', '', 'coaching' ),
		array( '_anderes', 'Coaching', 'coaching', '' ),
		array( '_anderes', 'Coaching und mehr', '', '' ),
		array( '_anderes', 'Rechnung 17', '', '' ),
	) as $i => $f ) {
		FFWB_Test::bremse_leeren();
		$ffwb_pt_eintrag = null;
		$r               = FFWB_Test::eingang( "a1-$i@beispiel-kundin.example", '203.0.113.' . ( 10 + $i ), array( 'ffwb_wahl' => $f[0], 'ffwb_vertrag' => $f[1] ) );
		FFWB_Test::gleich( array( $r['ok'], $ffwb_pt_eintrag['angebot'], isset( $ffwb_pt_eintrag['angebot_teil'] ) ? $ffwb_pt_eintrag['angebot_teil'] : null ), array( true, $f[2], $f[3] ), "A1 eigenes Formular $i" );
	}
	FFWB_Test::gleich( FFWB_Angebote::zerlegen( 'Coaching: nur Modul 2' ), array( 'coaching', 'nur Modul 2' ), 'A1: Zerlegen klappt weiter' );
	$html = '';
	$fid  = 777;
	FFWB_Test::einrichten( array( 'angebote' => 'coaching | Coaching', 'formular' => 'fluent', 'formular_id' => $fid ) );
	foreach ( array( 'Coaching' => array( 'coaching', '' ), 'Coaching: nur Modul 2' => array( '', 'coaching' ) ) as $v => $soll ) {
		FFWB_Test::bremse_leeren();
		$ffwb_pt_eintrag = null;
		FFWB_Fluent::eingang( 777100, array( 'names' => array( 'first_name' => 'A', 'last_name' => 'B' ), 'email' => 'a1f@beispiel-kundin.example', 'vertrag' => $v ), (object) array( 'id' => $fid ) );
		FFWB_Test::gleich( array( $ffwb_pt_eintrag['angebot'], isset( $ffwb_pt_eintrag['angebot_teil'] ) ? $ffwb_pt_eintrag['angebot_teil'] : null ), $soll, "A1 Fluent: $v" );
	}

	// ------------------------------------------------------------------ A3. Eigene Meldung bei Netzabbruch
	foreach ( array( 'du' => 'ob dein Widerruf angekommen ist. Sieh in dein Postfach', 'sie' => 'ob Ihr Widerruf angekommen ist. Sehen Sie in Ihr Postfach' ) as $anrede => $teil ) {
		FFWB_Test::einrichten( array( 'angebote' => '', 'ansprache' => $anrede, 'formular' => 'eigen' ) );
		$html = do_shortcode( '[fines_finest_widerrufsbutton]' );
		preg_match( '/data-ffwb="([^"]+)"/', $html, $m );
		$cfg = json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
		FFWB_Test::pruef( isset( $cfg['texte']['f_unklar'] ) && false !== strpos( $cfg['texte']['f_unklar'], $teil ), "A3 Meldung ($anrede)" );
	}

	// ------------------------------------------------------------------ A4. Vertrag ohne lesbares Zeichen
	foreach ( array( '' => 'f_vertrag', 'coaching | Coaching' => 'f_anderes' ) as $liste => $meldung ) {
		FFWB_Test::einrichten( array( 'angebote' => $liste ) );
		foreach ( array( '🧘', '...', '· · ·', '🧘🏽‍♀️ …', '!!!' ) as $v ) {
			FFWB_Test::bremse_leeren();
			$n = count( FFWB_Test::$mails );
			$r = FFWB_Test::eingang( 'a4@beispiel-kundin.example', '203.0.113.21', array( 'ffwb_wahl' => '_anderes', 'ffwb_vertrag' => $v ) );
			FFWB_Test::pruef( false === $r['ok'] && FFWB_Texte::formular()[ $meldung ] === ( isset( $r['fehler']['vertrag'] ) ? $r['fehler']['vertrag'] : '' ) && count( FFWB_Test::$mails ) === $n, "A4 abgelehnt mit Meldung: $v" );
		}
		FFWB_Test::bremse_leeren();
		$r = FFWB_Test::eingang( 'a4name@beispiel-kundin.example', '203.0.113.21', array( 'ffwb_wahl' => '_anderes', 'ffwb_vertrag' => 'Kurs', 'ffwb_vorname' => '🧘🏽‍♀️' ) );
		FFWB_Test::pruef( false === $r['ok'] && isset( $r['fehler']['vorname'] ), 'A4: Name nur aus einem Emoji mit unsichtbaren Zeichen' );
		FFWB_Test::bremse_leeren();
		$r = FFWB_Test::eingang( 'a4ok@beispiel-kundin.example', '203.0.113.22', array( 'ffwb_wahl' => '_anderes', 'ffwb_vertrag' => 'Yoga 🧘' ) );
		FFWB_Test::pruef( true === $r['ok'], 'A4: Text mit Emoji geht' );
	}
	FFWB_Test::einrichten( array( 'angebote' => array( array( 'kennung' => 'herz', 'name' => '🧘' ) ) ) );
	FFWB_Test::bremse_leeren();
	$r = FFWB_Test::eingang( 'a4liste@beispiel-kundin.example', '203.0.113.23', array( 'ffwb_wahl' => 'herz', 'ffwb_vertrag' => '' ) );
	FFWB_Test::pruef( true === $r['ok'] && false !== strpos( ffwb_pt_mail( 'a4liste@beispiel-kundin.example' ), '🧘' ), 'A4: Name aus der Liste nicht betroffen' );

	// ------------------------------------------------------------------ A5. Kleiner-Zeichen im Freitext
	FFWB_Test::einrichten( array( 'angebote' => '' ) );
	foreach ( array(
		'Kurs < 3 Monate & mehr'                 => 'Kurs 3 Monate & mehr',
		'Kurs <3'                                => 'Kurs 3',
		'Teil 1 < Teil 2 < Teil 3'               => 'Teil 1 Teil 2 Teil 3',
		'Kurs <a href="http://evil.com">x</a> <' => 'Kurs x',
		'Kurs &lt;b&gt; www.evil.com'            => 'Kurs b www evil com',
	) as $ein => $aus ) {
		FFWB_Test::bremse_leeren();
		$an = 'a5' . md5( $ein ) . '@beispiel-kundin.example';
		$r  = FFWB_Test::eingang( $an, '203.0.113.24', array( 'ffwb_vertrag' => $ein ) );
		FFWB_Test::pruef( true === $r['ok'] && false !== strpos( ffwb_pt_mail( $an ), $aus ), "A5 in der Mail: $ein", FFWB_Kern::frei( sanitize_text_field( $ein ), 100 ) );
		foreach ( array_reverse( FFWB_Test::$mails ) as $m ) {
			if ( in_array( $an, (array) $m['to'], true ) ) {
				FFWB_Test::pruef( false === strpos( (string) $m['message'], '&amp;lt' ) && false === strpos( (string) $m['message'], '&lt;b' ) && false === strpos( (string) $m['message'], 'evil.com' ), "A5 weder &lt noch Link: $ein" );
				break;
			}
		}
	}
	FFWB_Test::gleich( FFWB_Kern::name( sanitize_text_field( 'Erika <' ) ), 'Erika', 'A5: auch im Namen kein „lt“' );

	// ------------------------------------------------------------------ A6. Lange Namen
	FFWB_Test::gleich( FFWB_Kern::name( 'Maria del Carmen de la Cruz Gómez' ), 'Maria del Carmen de la Cruz Gómez', 'A6: sieben Wörter bleiben' );
	FFWB_Test::gleich( FFWB_Kern::name( 'a b c d e f g h i j' ), 'a b c d e f g h', 'A6: nach acht Wörtern ist Schluss' );
	FFWB_Test::gleich( mb_strlen( FFWB_Kern::name( str_repeat( 'Abcdefghi ', 8 ) ) ), 50, 'A6: 50 Zeichen bleiben die Grenze' );

	// ------------------------------------------------------------------ A7. „Anderes oder ich weiß es nicht“
	foreach ( array(
		'du'  => array( 'Der Name steht in deiner Buchungs- oder Bestellbestätigung. Du findest ihn nicht, widerrufst mehrere Verträge oder nur einen Teil? Dann wähl „Anderes oder ich weiß es nicht“ und beschreib es kurz.', 'Bitte beschreib kurz' ),
		'sie' => array( 'Der Name steht in Ihrer Buchungs- oder Bestellbestätigung. Sie finden ihn nicht, widerrufen mehrere Verträge oder nur einen Teil? Dann wählen Sie „Anderes oder ich weiß es nicht“ und beschreiben Sie es kurz.', 'Bitte beschreiben Sie kurz' ),
	) as $anrede => $soll ) {
		FFWB_Test::einrichten( array( 'angebote' => 'coaching | Coaching', 'ansprache' => $anrede ) );
		$t = FFWB_Texte::formular();
		FFWB_Test::gleich( array( $t['o_anderes'], $t['h_wahl'] ), array( 'Anderes oder ich weiß es nicht', $soll[0] ), "A7 Texte ($anrede)" );
		FFWB_Test::pruef( 0 === strpos( $t['f_anderes'], $soll[1] ) && false !== strpos( $t['h_anderes'], '„Anderes oder ich weiß es nicht“' ), "A7 Hilfe und Fehler ($anrede)" );
	}

	// ------------------------------------------------------------------ C16. Kennungen
	FFWB_Test::gleich(
		FFWB_Angebote::einlesen( "Yoga ♥ Frauen\nYoga 🧘\nKurs² intensiv\nfrühling | Kurs\n🧘\n♥ | ♥\nYoga!\nYourRealDeal | Paket" ),
		array(
			'liste'   => array(
				array( 'kennung' => 'yoga-frauen', 'name' => 'Yoga ♥ Frauen' ),
				array( 'kennung' => 'yoga', 'name' => 'Yoga 🧘' ),
				array( 'kennung' => 'kurs-intensiv', 'name' => 'Kurs² intensiv' ),
				array( 'kennung' => 'fruehling', 'name' => 'Kurs' ),
				array( 'kennung' => 'angebot-1', 'name' => '🧘' ),
				array( 'kennung' => 'angebot-2', 'name' => '♥' ),
				array( 'kennung' => 'yoga-2', 'name' => 'Yoga!' ),
				array( 'kennung' => 'YourRealDeal', 'name' => 'Paket' ),
			),
			'fehler'  => '',
			'zeichen' => array(),
		),
		'C16: Kennungen entstehen von selbst'
	);
	$e = FFWB_Angebote::einlesen( "Kurs\nkurs | Anderer Kurs" );
	FFWB_Test::gleich( array_column( $e['liste'], 'kennung' ), array( 'kurs-2', 'kurs' ), 'C16: eingetragene Kennung hat Vorrang' );
	$e = FFWB_Angebote::einlesen( "abc | Eins\nABC | Zwei\n\nd |\nEins\nEins: Teil\nGut \"<b>\"" );
	FFWB_Test::gleich( $e['fehler'], 'angebote_kennung_doppelt|2,angebote_name|4,angebote_doppelt|5,angebote_anfang|6', 'C16: alle Fehler auf einmal' );
	FFWB_Test::gleich( $e['zeichen'], array( 7 ), 'C16: weggefallene Zeichen gemeldet' );
	$lang = str_repeat( 'abcdefghij', 8 );
	$e    = FFWB_Angebote::einlesen( "{$lang}\n{$lang} 2\n{$lang} 3" );
	FFWB_Test::pruef( '' === $e['fehler'] && 3 === count( array_unique( array_column( $e['liste'], 'kennung' ) ) ) && FFWB_Angebote::einlesen( $e['liste'] )['liste'] === $e['liste'], 'C16: lange Namen, gekürzte Kennungen bleiben eindeutig und gültig' );

	// ------------------------------------------------------------------ C17. Falsche Form aus einem Add-on
	FFWB_Test::einrichten( array( 'angebote' => 'coaching | Coaching' ) );
	foreach ( array( 'Texte' => array( 'a', 'b' ), 'Kennung als Schlüssel' => array( 'a' => 'A' ), 'ohne Namen' => array( array( 'kennung' => 'a' ) ), 'null' => null, 'nur Ungültiges' => array( array( 'kennung' => 'ä ö', 'name' => 'X' ) ) ) as $name => $wert ) {
		delete_option( 'ffwb_hinweis_addon' );
		$f = function () use ( $wert ) { return $wert; };
		add_filter( 'ffwb_angebote', $f );
		FFWB_Test::gleich( FFWB_Angebote::liste(), array( 'coaching' => 'Coaching' ), "C17 Liste bleibt: $name" );
		FFWB_Test::pruef( isset( FFWB_Status::pruefungen()['addon_fehler'] ), "C17 Hinweis im Status: $name" );
		remove_filter( 'ffwb_angebote', $f );
	}
	delete_option( 'ffwb_hinweis_addon' );
	add_filter( 'ffwb_angebote', '__return_empty_array' );
	FFWB_Test::gleich( FFWB_Angebote::liste(), array(), 'C17: bewusst leere Liste bleibt erlaubt' );
	FFWB_Test::pruef( ! isset( FFWB_Status::pruefungen()['addon_fehler'] ), 'C17: leere Liste ist kein Fehler' );
	remove_filter( 'ffwb_angebote', '__return_empty_array' );

	// ------------------------------------------------------------------ C14. Links erst, wenn die Seite live ist
	$links = new ReflectionMethod( 'FFWB_Admin', 'angebote_links' );
	$links->setAccessible( true );
	$zeigen = function () use ( $links ) {
		ob_start();
		$links->invoke( null );
		return ob_get_clean();
	};
	$sid                 = (int) FFWB_Einrichtung::ausfuehren()['seite']['id'];
	FFWB_Test::$seiten[] = $sid;
	wp_update_post( array( 'ID' => $sid, 'post_status' => 'publish' ) );
	FFWB_Test::pruef( 1 === substr_count( $zeigen(), 'ffwb-kopieren' ), 'C14: live, Link mit Knopf', $zeigen() );
	wp_update_post( array( 'ID' => $sid, 'post_status' => 'draft' ) );
	FFWB_Test::pruef( 0 === substr_count( $zeigen(), 'ffwb-kopieren' ) && 1 === preg_match( '/visible to everyone|für alle sichtbar/', $zeigen() ), 'C14: Entwurf, kein Link', $zeigen() );
	wp_update_post( array( 'ID' => $sid, 'post_status' => 'publish' ) );

	// ------------------------------------------------------------------ D29. „vertrag“ schon vergeben
	FFWB_Test::pruef( ! isset( FFWB_Status::pruefungen()['parameter'] ), 'D29: frei, keine Warnung' );
	$f = function ( $v ) { $v[] = 'vertrag'; return $v; };
	add_filter( 'query_vars', $f );
	$z = FFWB_Status::pruefungen();
	FFWB_Test::pruef( isset( $z['parameter'] ) && false === $z['parameter']['ok'] && '' !== FFWB_Admin::status_text( $z['parameter'] ), 'D29: vergeben, Warnung' );
	remove_filter( 'query_vars', $f );
	register_post_type( 'vertrag', array( 'public' => true, 'query_var' => true ) );
	FFWB_Test::pruef( isset( FFWB_Status::pruefungen()['parameter'] ), 'D29: Inhaltstyp „vertrag“, Warnung' );
	unregister_post_type( 'vertrag' );
} catch ( \Throwable $t ) {
	++FFWB_Test::$fehler;
	echo 'AUSNAHME: ' . $t->getMessage() . ' in ' . $t->getFile() . ':' . $t->getLine() . "\n";
}

FFWB_Test::wiederherstellen();
echo 'Tests Prüfrunde: ' . FFWB_Test::$ok . ' bestanden, ' . FFWB_Test::$fehler . " fehlgeschlagen.\n";
