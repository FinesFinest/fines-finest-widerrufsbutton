# Hooks und Schnittstellen

Stand: Version 1.0.0. Präfix aller eigenen Namen: `ffwb_`.

## Aktionen

### `ffwb_nach_widerruf`

Läuft nach jedem echten Widerruf, egal aus welchem Formular. Nicht bei Spam. Nicht, solange das alte WPCode-Snippet läuft.

```php
add_action( 'ffwb_nach_widerruf', function ( $eintrag, $quelle ) {
	// $quelle: 'eigen' oder 'fluent'
}, 10, 2 );
```

`$eintrag` ist ein Array:

| Schlüssel | Inhalt |
| --- | --- |
| `id` | Nummer in `{prefix}ffwb_eintraege`, 0 wenn die Tabelle fehlt |
| `quelle` | `eigen` oder `fluent` |
| `vorname`, `nachname`, `email`, `vertrag`, `datum` | Angaben der Person, bereinigt |
| `bestaetigung` | 1, wenn die Eingangsbestätigung rausging |
| `gebremst` | leer, `ip`, `adresse` oder `gesamt`, wenn die Bremse gegriffen hat |
| `fluent_entry_id` | nur bei Fluent: Nummer des Fluent-Eintrags |

Beim eigenen Formular kommt die Zeile aus der Tabelle (`FFWB_Eintraege::holen()`), dann sind zusätzlich `eingang_gmt` und `status` dabei.

### `ffwb_status_extra`

Ohne Argumente. Läuft am Ende der Statusbox im Reiter Status. Der Updater hängt sich hier an, die Prüfung der Rechtstexte auch (Zeile `.ffwb-pruefung-status`). Ausgabe direkt mit `echo`, selbst escapen.

### `ffwb_eintraege_aufraeumen`

Reserviert für das spätere automatische Löschen alter Einträge. In 1.0.0 nicht geplant und ohne Callback. `uninstall.php` räumt einen geplanten Termin trotzdem ab.

### `ffwb_sammelbericht`

Interner Cron-Termin (einmalig geplant). Schickt gesammelte Fälle ohne Bestätigung an das Postfach. Nicht von außen auslösen.

## Filter

| Filter | Standard | Zweck |
| --- | --- | --- |
| `ffwb_admin_tabs` | Einrichtung, Einstellungen, Einträge, Status | Reiter der Einstellungsseite, siehe unten |
| `ffwb_antwortvorlagen` | `array()` | Antwortvorlagen für Teil B, abrufbar über `FFWB_Plugin::antwortvorlagen()` |
| `ffwb_loeschfrist_jahre` | `3` | Aufbewahrungsfrist in Jahren. Steht im Datenschutz-Absatz. Abrufbar über `FFWB_Plugin::loeschfrist_jahre()` |
| `ffwb_mindestzeit` | `3` | Sekunden zwischen Aufruf und Absenden, darunter gilt der Eingang als Spam |
| `ffwb_still` | `FFWB_Snippet::aktiv()` | `true` hält das Plugin still (keine Mails, kein Fußlink, kein Formular). Für Tests |
| `ffwb_now` | `time()` | Uhrzeit für Bremse, Testkopie und Sammelbericht. Nur für Tests |
| `ffwb_pruefstellen` | `array( 'manuell' => FFWB_Pruefstelle_Manuell )` | Prüfstellen für die Rechtstexte (Kanzleien), siehe unten |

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

Schlüssel ist der Slug in `admin.php?page=ffwb&tab=<slug>`. Einträge ohne `title` oder ohne aufrufbaren `callback` werden übersprungen. Die Rechteprüfung (`manage_options`) macht die Seite selbst. Eigene Formulare im Reiter brauchen eigene Nonces.

## Klassen für Erweiterungen

- `FFWB_Settings::all()`, `FFWB_Settings::get( $schluessel )`: alle Einstellungen aus der Option `ffwb_settings`, mit Standardwerten ergänzt. `FFWB_Settings::eingerichtet()` sagt, ob alles für den Versand da ist. Schreiben nur über `FFWB_Settings::pruefen()` und `FFWB_Settings::speichern()`.
- `FFWB_Texte`: alle Texte für Besucher*innen und Mails, auf Deutsch, in du oder Sie und ich oder wir je nach Einstellung. `FFWB_Texte::t( $schluessel )` für einzelne Textbausteine, `FFWB_Texte::bestaetigung_text( $daten )` für den Text der Eingangsbestätigung.
- `FFWB_Eintraege`: Lesen der Tabelle (`holen`, `liste`, `anzahl`, `nach_email`, `csv_zeilen`).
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

`ffwb_settings`, `ffwb_version`, `ffwb_db_version`, `ffwb_geheimnis`, `ffwb_install_fehler`, `ffwb_last`, `ffwb_offen`, `ffwb_sammelbericht_zuletzt`, `ffwb_test`, `ffwb_seite_id`, `ffwb_snippet_gesehen`, `ffwb_snippet_uebernommen`, `ffwb_auto_update_an`, dazu für die Prüfung `ffwb_bausteine` (Fassungen und Status), `ffwb_pruefung_zustimmung`, `ffwb_pruefung_stelle`, `ffwb_pruefung_zugang` (Zugangsdaten) und `ffwb_pruefung_vermerk`. Alle außer dem Vermerk-Schalter ohne Autoload. Alle beginnen mit `ffwb_` und verschwinden beim Löschen des Plugins.
