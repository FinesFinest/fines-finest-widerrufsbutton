# Hooks und Schnittstellen

Stand: Version 1.1.0. Präfix aller eigenen Namen: `ffwb_`.

Die Namen und Werte auf dieser Seite bleiben stabil. Neue Schlüssel können dazukommen, vorhandene ändern ihre Bedeutung nicht. Was hier nicht steht, ist intern und kann sich jederzeit ändern.

## Ein Add-on anfangen

```php
add_action( 'ffwb_geladen', function ( $version ) {
	if ( version_compare( $version, '1.1.0', '<' ) ) {
		return;
	}
	add_action( 'ffwb_nach_widerruf', 'mein_addon_eingang', 10, 2 );
} );
```

`ffwb_geladen` läuft auf `plugins_loaded` (Priorität 25), sobald alle Klassen da sind. Das Add-on meldet sich also vorher an, direkt beim Laden seiner Datei. Ist das Widerrufsbutton-Plugin aus, passiert nichts.

| Vorhaben | Andocken über |
| --- | --- |
| Newsletter-Dienst wie Brevo | `ffwb_nach_widerruf`, `ffwb_eintrag_geloescht`, `ffwb_status_pruefungen` |
| Buchungs-Plugin | `ffwb_angebote`, `FFWB_Angebote::link()`, Schlüssel `angebot` und `angebot_teil` in `ffwb_nach_widerruf` |
| Antwortvorlagen | `ffwb_antwortvorlagen`, `ffwb_eintrag_detail`, `ffwb_admin_tabs` |
| Selbsttest | `FFWB_Status::pruefungen( true )`, `ffwb_status_pruefungen` |
| Übersicht für Agenturen | `FFWB_Status::bericht()` |

### Fehler in Add-ons

Ein Widerruf darf nie an einem Add-on scheitern. Das Plugin fängt Fehler (`Throwable`) in allen Hooks auf dieser Seite ab und arbeitet mit seinem eigenen Wert weiter. Im Reiter Status steht dann 30 Tage lang, an welchem Hook es passiert ist. Zwei Dinge kann das Plugin nicht abfangen:

- `exit`, `die` oder ein Abbruch wegen Zeit oder Speicher. Der Widerruf ist dann gespeichert und bestätigt, die Person sieht aber eine Fehlermeldung. Langsames wie einen Aufruf an einen anderen Dienst deshalb nie direkt in `ffwb_nach_widerruf` erledigen, sondern mit `wp_schedule_single_event()` danach.
- Hängen mehrere Add-ons am selben Hook und eins wirft einen Fehler, kommen die nach ihm nicht mehr dran. Fang Fehler im Add-on selbst ab.

## Aktionen

### `ffwb_geladen`

Startpunkt für Add-ons, siehe oben. Wert: Version des Plugins.

### `ffwb_nach_widerruf`

Läuft nach jedem echten Widerruf, egal aus welchem Formular. Der Eintrag ist dann gespeichert und die Bestätigung verschickt. Nicht bei Spam, nicht beim doppelten Absenden, nicht, solange das alte WPCode-Snippet läuft. Was das Add-on ausgibt, wird verworfen.

```php
add_action( 'ffwb_nach_widerruf', function ( $eintrag, $quelle ) {
	// Den Aufruf an den Dienst erst nach der Antwort an die Person erledigen. Nur Nummer und Quelle
	// übergeben: Termine von WP-Cron stehen im Klartext in der Datenbank, dort gehört keine E-Mail-Adresse hin.
	wp_schedule_single_event( time(), 'mein_addon_melden', array( $eintrag['id'], $quelle ) );
}, 10, 2 );

add_action( 'mein_addon_melden', function ( $id, $quelle ) {
	$eintrag = FFWB_Eintraege::holen( $id );
	if ( ! $eintrag ) {
		return; // Inzwischen gelöscht, oder das Speichern ist gescheitert (id 0).
	}
	// 'eigen': Name, E-Mail und Vertrag stehen in $eintrag.
	// 'fluent': Die Angaben liegen in Fluent Forms unter $eintrag['fluent_entry_id'].
}, 10, 2 );
```

**Die Angaben sind nicht geprüft.** Das Formular ist öffentlich, jede*r kann dort einen fremden Namen, eine fremde Adresse und jedes Angebot eintragen. Storniere, erstatte oder kündige deshalb nie automatisch, sondern leg den Fall einem Menschen vor.

Auf dem Weg über Fluent Forms bekommt der Hook Name und E-Mail-Adresse, obwohl die Tabelle des Plugins sie dort nicht speichert. Speichert dein Add-on sie, gehört das in die Datenschutzerklärung, und das Löschen übernimmst du selbst (`ffwb_eintrag_geloescht`).

`$eintrag` ist ein Array:

| Schlüssel | Inhalt |
| --- | --- |
| `id` | Nummer in `{prefix}ffwb_eintraege`, 0 wenn das Speichern gescheitert ist (die Angaben gingen dann per Notfall-Mail ans Postfach) |
| `eingang_gmt` | Zeitpunkt in UTC, `Y-m-d H:i:s` |
| `status` | immer `eingang` |
| `quelle` | `eigen` oder `fluent` |
| `vorname`, `nachname`, `email`, `vertrag`, `datum` | Angaben der Person, bereinigt. Vor jeder Ausgabe trotzdem escapen |
| `angebot` | Kennung aus der Liste der Angebote, nur wenn die Angabe genau der Name des Angebots ist. Leer bei freiem Text und bei einem Teil (seit 1.1.0) |
| `angebot_teil` | Kennung, wenn die Person das Angebot gewählt und etwas dazugeschrieben hat, zum Beispiel „Coaching: nur Modul 2“. `angebot` ist dann leer. Was genau sie widerruft, steht in `vertrag` (seit 1.1.0) |
| `bestaetigung` | 1, wenn die Eingangsbestätigung rausging |
| `gebremst` | leer, `ip`, `adresse` oder `gesamt`, wenn die Bremse gegriffen hat, `zeit`, wenn das Formular zu schnell oder ohne gültigen Zeitstempel kam, `zaehler`, wenn die Bremse nicht zählen konnte |
| `fluent_entry_id` | nur bei Fluent: Nummer des Fluent-Eintrags |

### `ffwb_eintrag_detail`

Läuft unter der Ansicht eines einzelnen Eintrags im Reiter Einträge. Wert: die Zeile aus der Tabelle, dazu `angebot` und `angebot_teil`. Ausgabe direkt mit `echo`, selbst escapen. Bei `quelle` = `fluent` sind die Angaben zur Person leer, sie liegen in Fluent Forms unter `fluent_entry_id`.

```php
add_action( 'ffwb_eintrag_detail', function ( $eintrag ) {
	foreach ( FFWB_Plugin::antwortvorlagen() as $vorlage ) {
		echo '<h3>' . esc_html( $vorlage['titel'] ) . '</h3>';
		echo '<textarea class="large-text" rows="8" readonly>' . esc_textarea( $vorlage['text'] ) . '</textarea>';
	}
} );
```

### `ffwb_eintrag_geloescht`

Läuft, nachdem ein einzelner Eintrag gelöscht wurde. Wert: die gelöschte Zeile. Hat dein Add-on Angaben kopiert, lösch sie hier auch. „Alle Spam-Einträge löschen“ und das tägliche Aufräumen von Spam lösen die Aktion nicht aus, Spam kommt auch nie in `ffwb_nach_widerruf` an.

### `ffwb_status_extra`

Ohne Argumente. Läuft am Ende der Statusbox im Reiter Status. Der Updater hängt sich hier an, die Prüfung der Rechtstexte auch (Zeile `.ffwb-pruefung-status`). Ausgabe direkt mit `echo`, selbst escapen. Für eine einzelne Zeile im Status nimm `ffwb_status_pruefungen`.

### `ffwb_eintraege_aufraeumen`

Reserviert für das spätere automatische Löschen echter Widerrufe nach der Frist. Bisher nicht geplant und ohne Callback. `uninstall.php` räumt einen geplanten Termin trotzdem ab.

### `ffwb_spam_aufraeumen`

Interner Cron-Termin, täglich. Löscht Einträge mit Status `spam` älter als 30 Tage sowie abgelaufene Zähler der Bremse (`ffwb_rl_*`). Echte Widerrufe bleiben. Wird bei der Aktivierung und beim Versionswechsel geplant, beim Deaktivieren und Löschen abgeräumt.

### `ffwb_sammelbericht`

Interner Cron-Termin (einmalig geplant). Schickt gesammelte Fälle ohne Bestätigung an das Postfach. Nicht von außen auslösen.

### `admin_post_ffwb_loeschen`

Löschen im Reiter Einträge: einen Eintrag (Feld `eintrag`) oder alle Spam-Einträge (Feld `alle_spam`). Mit Nonce `ffwb_loeschen` und Recht `manage_options`.

## Filter

| Filter | Standard | Zweck |
| --- | --- | --- |
| `ffwb_admin_tabs` | Einrichtung, Einstellungen, Einträge, Status | Reiter der Einstellungsseite, siehe unten |
| `ffwb_angebote` | Liste aus den Einstellungen | Angebote für die Auswahl im Feld „Vertrag“, siehe unten |
| `ffwb_status_pruefungen` | `array()` | Eigene Zeilen im Reiter Status, siehe unten |
| `ffwb_antwortvorlagen` | `array()` | Antwortvorlagen, `id => array( 'titel' => …, 'text' => … )`, abrufbar über `FFWB_Plugin::antwortvorlagen()`. Das Plugin zeigt sie selbst nicht an |
| `ffwb_loeschfrist_jahre` | `3` | Aufbewahrungsfrist in Jahren. Steht im Datenschutz-Absatz. Abrufbar über `FFWB_Plugin::loeschfrist_jahre()` |
| `ffwb_mindestzeit` | `3` | Sekunden zwischen Aufruf und Absenden. Darunter, ohne gültigen Zeitstempel oder mit gefälschter Signatur nimmt das Plugin den Widerruf an, schickt die Bestätigung aber nicht automatisch (`gebremst` = `zeit`, Sammelbericht). Ein gültig signierter Zeitstempel älter als 24 Stunden (Seite aus dem Cache) gilt ebenso: gespeichert, Bestätigung von Hand. Spam ist nur ein ausgefülltes Fallenfeld (`ffwb_zusatz`) |
| `ffwb_client_ip` | `$_SERVER['REMOTE_ADDR']` | Adresse der Verbindung für die Bremse. Nur setzen, wenn die Website hinter einem Proxy steht, dem du vertraust (zum Beispiel Cloudflare). Dann nur den Wert aus dessen Kopfzeile nehmen. Sonst kann jede*r die eigene Adresse fälschen. Ungültige Werte zählen nicht. Sieht der Status-Reiter beim Aufruf Proxy-Kopfzeilen und fehlt dieser Filter, zeigt er einen Prüfhinweis |
| `ffwb_hinter_proxy` | Einstellung „Website läuft hinter einem Proxy oder CDN“ (Standard aus) | Nur wenn `true`: Flut einer Verbindung über dem Dreifachen der Grenze wird gespeichert, Bestätigung von Hand. Über dem 20-Fachen gilt trotzdem die Sperre (429, Hinweis per E-Mail zu widerrufen). Kopfzeilen der Anfrage entscheiden nie |
| `ffwb_still` | `FFWB_Snippet::aktiv()` | `true` hält das Plugin still (keine Mails, kein Fußlink, kein Formular). Für Tests |
| `ffwb_now` | `time()` | Uhrzeit für Bremse, Testkopie und Sammelbericht. Nur für Tests |
| `ffwb_pruefstellen` | `array( 'manuell' => FFWB_Pruefstelle_Manuell )` | Prüfstellen für die Rechtstexte (Kanzleien), siehe unten |

### `ffwb_angebote`

```php
add_filter( 'ffwb_angebote', function ( $angebote ) {
	$angebote[] = array(
		'kennung' => 'coaching-paket',
		'name'    => 'Coaching-Paket',
	);
	return $angebote;
} );
```

Jeder Eintrag braucht `kennung` und `name`. Die Kennung besteht aus Buchstaben ohne Umlaute, Ziffern, Binde- und Unterstrich, höchstens 60 Zeichen. Keine doppelten Kennungen oder Namen, höchstens 100 Angebote. Ein Name darf nicht mit einem anderen Namen und „: “ beginnen, so schreibt das Formular einen Teil auf. Einzelne ungültige Einträge fallen weg. Hat das Ergebnis die falsche Form oder ist kein Eintrag brauchbar, bleibt es bei der Liste aus den Einstellungen und der Status weist darauf hin. Eine leere Liste ist erlaubt, dann gilt das Freitextfeld. Der Filter läuft bei jedem Aufruf der Seite und beim Absenden, er muss schnell sein und jedes Mal dieselbe Liste liefern. Verschwindet ein Angebot, während jemand das Formular ausfüllt, zählt der Freitext und die Person kann trotzdem widerrufen.

Den passenden Link liefert `FFWB_Angebote::link( 'coaching-paket' )`. Er ist leer, solange die Widerrufsseite nicht live ist. Vor der Ausgabe mit `esc_url()` behandeln.

### `ffwb_status_pruefungen`

```php
add_filter( 'ffwb_status_pruefungen', function ( $zeilen, $abruf ) {
	$zeilen['mein_addon'] = array(
		'ok'   => true, // true: in Ordnung, false: zu tun, null: Hinweis
		'text' => 'Der Selbsttest von heute Nacht ist bestanden.',
	);
	return $zeilen;
}, 10, 2 );
```

`$abruf` ist `true`, wenn der Reiter Status offen ist. Nur dann darf eine Prüfung länger dauern. Die Prüfungen des Plugins lassen sich nicht überschreiben. Im Text ist einfaches HTML erlaubt.

### `ffwb_admin_tabs`

```php
add_filter( 'ffwb_admin_tabs', function ( $tabs ) {
	$tabs['vorlagen'] = array(
		'title'    => __( 'Reply templates', 'fines-finest-widerrufsbutton' ),
		'callback' => 'meine_vorlagen_ausgeben',
	);
	return $tabs;
} );
```

Schlüssel ist der Slug in `admin.php?page=ffwb&tab=<slug>`. Einträge ohne `title` oder ohne aufrufbaren `callback` werden übersprungen. Gibt der Filter kein Array zurück, bleiben die Reiter des Plugins. Die Rechteprüfung (`manage_options`) macht die Seite selbst. Eigene Formulare im Reiter brauchen eigene Nonces.

## Klassen für Erweiterungen

- `FFWB_Status::bericht( $abruf )`: Status als einfaches Array, gut für JSON (seit 1.1.0). Schlüssel: `schema` (1), `version`, `zeit`, `still`, `formular`, `probleme` (Schlüssel aller Prüfungen mit `ok` = `false`), `pruefungen` (je `ok` und `code`), `widerrufe` (Anzahl), `offen` (Fälle ohne Bestätigung), `letzter_eingang` (Zeitstempel). Ohne Angaben von Personen und ohne Texte aus Add-ons. Mit `$abruf` = `true` ruft das Plugin die Startseite ab und sucht den Link. Ohne ein Ergebnis dieser Suche steht `fuss` auf `null`, erst ein gefundener Link macht daraus `true`. Fehlt der Link auf der Startseite, steht das seit 1.1.1 nur noch in `fuss_html` (`false`), `fuss` bleibt dann auf `null`. Eine REST-Route dafür gibt es bewusst nicht, die Übersicht regelt den Zugang selbst.
- `FFWB_Status::pruefungen( $abruf )`: dieselben Prüfungen mit allen Werten, auch mit Adressen. Nur fürs Backend.
- `FFWB_Angebote::liste()`, `link( $kennung )`, `kennung( $vertrag )`, `teil( $vertrag )`: Angebote, Link mit Vorauswahl, Kennung zu einer gespeicherten Angabe (ganzes Angebot oder nur ein Teil).
- `FFWB_Fuss::link()`: der Link „Vertrag widerrufen“ als HTML, wie im Block und im Shortcode `[fines_finest_widerrufslink]`. Steht er sichtbar in der Fußzeile, blendet das Skript den automatischen Link dort aus. Ohne JavaScript stehen beide da.
- `FFWB_Settings::all()`, `FFWB_Settings::get( $schluessel )`: alle Einstellungen aus der Option `ffwb_settings`, mit Standardwerten ergänzt. `FFWB_Settings::eingerichtet()` sagt, ob alles für den Versand da ist. Schreiben nur über `FFWB_Settings::pruefen()` und `FFWB_Settings::speichern()`.
- `FFWB_Texte`: alle Texte für Besucher*innen und Mails, auf Deutsch, in du oder Sie und ich oder wir je nach Einstellung. `FFWB_Texte::t( $schluessel )` für einzelne Textbausteine, `FFWB_Texte::bestaetigung_text( $daten )` für den Text der Eingangsbestätigung.
- `FFWB_Eintraege`: Lesen der Tabelle (`holen`, `liste`, `anzahl`, `nach_email`, `csv_zeilen`). Löschen: `loeschen( $id )`, `spam_loeschen( $email, $tage )`.
- `FFWB_Plugin::still()`: vor jeder eigenen Aktion prüfen, damit nichts doppelt läuft, solange das Snippet aktiv ist.
- `FFWB_Texte::bausteine()`: Verzeichnis der acht prüfbaren Bausteine, `id => array( 'titel' => …, 'callback' => … )`. `FFWB_Texte::text( $id )` liefert den Text als Klartext. Die Callbacks sind dieselben Methoden, die das Formular, die Seite und die Mail ausgeben. Ein neuer Text, der geprüft werden soll, gehört hier hinein.

## Prüfung der Rechtstexte (Teil B)

Ausführlich mit Paketformat, Rückgabeformat und Beispiel-Adapter: `docs/kanzlei-schnittstelle.md`.

### Interface `FFWB_Pruefstelle`

```php
interface FFWB_Pruefstelle {
	public function id(): string;            // a-z, 0-9, _ und -, höchstens 40 Zeichen, gleich dem Schlüssel im Filter
	public function name(): string;
	public function beschreibung(): string;
	public function einreichen( array $paket ): array;  // array( 'vorgang', 'status', 'meldung'? )
	public function status( string $vorgang ): array;   // array( 'status', 'meldung'? )
	public function ergebnis( string $vorgang ): array;  // leer oder Ergebnis nach Schema 1
	// Freiwillig: public function einstellungen_felder(); // array( schluessel => array( 'label', 'typ' => text|passwort|url, 'hilfe'? ) )
}
```

Anmelden über `ffwb_pruefstellen`. `manuell` ist immer da und lässt sich nicht ersetzen. Einträge mit falscher Kennung oder ohne Interface werden übergangen.

### `FFWB_Pruefung`

- `aktuell()`: aktuelle Texte aller Bausteine mit Titel und Prüfsumme, ohne zu speichern.
- `abgleichen()`: legt neue Fassungen an, wenn sich ein Text geändert hat. Läuft beim Öffnen des Reiters, beim Export und nach dem Speichern der Einstellungen.
- `normalisieren( $text )`, `pruefsumme( $text )`: SHA-256 über den normalisierten Text.
- `status( $id )`: `array( 'code' => entwurf|uebergeben|geprueft|geaendert, … )`. „geaendert“ wird live berechnet: geprüfte Prüfsumme ungleich aktueller.
- `zaehlen()`: Anzahl je Status.
- `paket()`, `paket_json( $paket, $im_html )`, `paket_html( $paket )`: Prüfpaket ohne Personendaten und ohne Zugangsdaten.
- `stellen()`, `stelle( $id )`, `zugang( $stelle, $feld )`: Prüfstellen und ihre Zugangsdaten.
- `zustimmung( $stelle )`, `zustimmung_setzen( $stelle, $an )`: Zustimmung mit Zeit und Benutzer*in.
- `einreichen( $stelle, $name )`, `status_abfragen()`, `ergebnis_abholen()`: ohne Zustimmung `WP_Error` mit Code `ffwb_zustimmung`, der Adapter wird dann nicht aufgerufen. Ungültige Rückgaben ergeben `ffwb_antwort`.
- `ergebnis_uebernehmen( $ergebnis, $stelle )`: prüft alles, speichert alles oder nichts. Fehler mit Code `ffwb_ergebnis`.

### Prüfvermerk

Hängt sich an die Core-Filter `do_shortcode_tag` (eigener Shortcode und `fluentform` mit der eingestellten ID) und `render_block` (`fines-finest/widerrufsbutton`). Nur wenn `ffwb_pruefung_vermerk` an ist und Seite, Formular, Zusammenfassung und Danke in der aktuellen Fassung geprüft sind. Einmal je Aufruf, CSS-Klasse `.ffwb-pruefvermerk`. Fehler im Vermerk brechen das Formular nie ab.

## Tabelle `{prefix}ffwb_eintraege`

`id`, `eingang_gmt`, `vorname`, `nachname`, `email`, `vertrag`, `datum`, `status` (`eingang` oder `spam`), `bestaetigung` (0/1), `gebremst`, `quelle` (`eigen` oder `fluent`), `fluent_entry_id`. Bei Fluent stehen nur Verweiszeilen ohne Personendaten drin, die Angaben liegen in Fluent Forms.

## Optionen

`ffwb_settings`, `ffwb_version`, `ffwb_db_version`, `ffwb_geheimnis`, `ffwb_install_fehler`, `ffwb_last`, `ffwb_offen`, `ffwb_offen_mehr` (Zahl der offenen Fälle über der Grenze von 500), `ffwb_sammelbericht_zuletzt`, `ffwb_test`, `ffwb_seite_id`, `ffwb_snippet_gesehen`, `ffwb_snippet_uebernommen`, `ffwb_auto_update_an`, `ffwb_hinweis_cache` (Eingang von einer Seite älter als 24 Stunden, nur wenn der Eintrag gespeichert ist, Nummer in `ffwb_hinweis_cache_nr`), `ffwb_hinweis_speichern` (Speichern und Notfall-Mail gescheitert), `ffwb_hinweis_addon` (letzter Fehler eines Add-ons: Hook, Datei mit Zeile, Zeit) und `ffwb_hinweis_bremse_db` (Zeitpunkt für einen Hinweis im Status, 30 Tage gültig), dazu für die Prüfung `ffwb_bausteine` (Fassungen und Status), `ffwb_pruefung_zustimmung` (mit Name der Prüfstelle und Prüfwert ihrer Adressen: ändert sich eins davon, gilt die Zustimmung nicht mehr), `ffwb_pruefung_stelle`, `ffwb_pruefung_zugang` (Zugangsdaten) und `ffwb_pruefung_vermerk`. Alle außer dem Vermerk-Schalter ohne Autoload. Alle beginnen mit `ffwb_` und verschwinden beim Löschen des Plugins.

Zähler der Bremse: Optionen `ffwb_rl_<hash>` mit dem Wert `anzahl|ablauf`, ohne Autoload. Das Hochzählen ist ein einziger SQL-Befehl (`INSERT … ON DUPLICATE KEY UPDATE`) und zählt auch bei gleichzeitigen Anfragen richtig. Den eigenen Stand liefert dieselbe Abfrage über `LAST_INSERT_ID()`. Bei einem Datenbankfehler zählt die Bremse ersatzweise im Transient `ffwb_rlt_<hash>` weiter und merkt sich `ffwb_hinweis_bremse_db`. Lässt sich auch der Transient nicht zurücklesen, geht keine automatische Eingangsbestätigung raus (`gebremst` = `zaehler`, Bestätigung von Hand). Notfall-Mails (Widerruf nicht gespeichert) haben einen eigenen Zähler `notfall|stunde`, höchstens 30 pro Stunde (`FFWB_Kern::NOTFALL_STUNDE`). Darüber laufen auch die Flutsperre (ab dem Dreifachen der Grenze je Verbindung: Antwort 429, nichts gespeichert. Mit `ffwb_hinter_proxy`: gespeichert, Bestätigung von Hand, bis zum 20-Fachen) und die Sperre gegen doppeltes Absenden (dieselben Angaben 15 Minuten lang nur einmal, Ergebnis im Transient `ffwb_doppelt_<hash>`. Spam zählt dabei nicht mit. Fehlt das Ergebnis des Vorgängers noch, wird trotzdem gespeichert).

Transients: `ffwb_danke_<schlüssel>` (Danke ohne Skript, wird beim ersten Lesen gelöscht. Danach oder ohne gültigen Schlüssel zeigt die Seite eine neutrale Meldung), `ffwb_doppelt_<hash>`, `ffwb_rlt_<hash>` (Ersatzzähler bei Datenbankfehler), `ffwb_update_ergebnis_<benutzer>`, `ffwb_fuss_html` (Ergebnis der Link-Prüfung auf der Startseite, zehn Minuten). Site-Transients des Updaters: `ffwb_github_release` (sechs Stunden, nur gültige Releases) und `ffwb_github_fehler` (30 Minuten Pause nach einer gescheiterten Abfrage).
