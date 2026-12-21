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

Ohne Argumente. Läuft am Ende der Statusbox im Reiter Status. Der Updater hängt sich hier an. Ausgabe direkt mit `echo`, selbst escapen.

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

## Tabelle `{prefix}ffwb_eintraege`

`id`, `eingang_gmt`, `vorname`, `nachname`, `email`, `vertrag`, `datum`, `status` (`eingang` oder `spam`), `bestaetigung` (0/1), `gebremst`, `quelle` (`eigen` oder `fluent`), `fluent_entry_id`. Bei Fluent stehen nur Verweiszeilen ohne Personendaten drin, die Angaben liegen in Fluent Forms.

## Optionen

`ffwb_settings`, `ffwb_version`, `ffwb_db_version`, `ffwb_geheimnis`, `ffwb_install_fehler`, `ffwb_last`, `ffwb_offen`, `ffwb_sammelbericht_zuletzt`, `ffwb_test`, `ffwb_seite_id`, `ffwb_snippet_gesehen`, `ffwb_snippet_uebernommen`, `ffwb_auto_update_an`. Alle beginnen mit `ffwb_` und verschwinden beim Löschen des Plugins.
