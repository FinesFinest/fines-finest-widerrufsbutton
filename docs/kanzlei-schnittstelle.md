# Schnittstelle für die Prüfung durch eine Kanzlei

Stand: 21.12.2026 · Plugin-Version 1.0.0 · Schema 1

Dieses Dokument beschreibt, wie eine Kanzlei die Rechtstexte rund um den Widerrufsbutton prüfen kann. Teil 1 ist für alle lesbar. Teil 2 ist für die Person, die eine Anbindung programmiert.

Wichtig vorab: Zurzeit gibt es keine angebundene Kanzlei. Das Plugin sendet von sich aus nichts. Der Weg, der heute funktioniert, ist „Manuell“: Paket herunterladen, selbst an die Kanzlei geben, Ergebnis von Hand eintragen.

---

## Teil 1: Für alle

### Was ist das Plugin?

„Fines Finest Widerrufsbutton“ ist ein WordPress-Plugin für Websites in Deutschland. Es setzt den Button „Vertrag widerrufen“ nach § 356a BGB um:

- eine Seite mit einem Formular in zwei Schritten,
- eine sofortige Eingangsbestätigung per E-Mail an die Person, die widerruft,
- einen Link „Vertrag widerrufen“ in der Fußzeile jeder Seite,
- eine Liste der Eingänge im Backend.

Die Texte dafür bringt das Plugin mit. Sie sind eine Formulierungshilfe. Die Betreiberin der Website gibt sie frei. Das Plugin ersetzt keine Rechtsberatung.

### Welche Texte werden geprüft?

Acht Bausteine. Jeder hat eine feste Kennung.

| Kennung | Baustein | Wo er erscheint |
|---|---|---|
| `belehrung_absatz` | Absatz für die Widerrufsbelehrung | zum Kopieren in die eigene Belehrung |
| `seite` | Text der Seite „Vertrag widerrufen“ | Vorlage für die Seite, die das Plugin anlegt |
| `formular` | Formular: Überschriften, Feldnamen, Knöpfe, Hinweise | im Formular |
| `zusammenfassung` | Zusammenfassung vor dem Absenden | Schritt 2 des Formulars |
| `danke` | Bestätigung auf der Seite | nach dem Absenden |
| `bestaetigung_mail` | Eingangsbestätigung per E-Mail, mit Betreff | Mail an die Person, die widerruft |
| `muster_formular` | Muster-Widerrufsformular | zum Kopieren |
| `datenschutz` | Absatz für die Datenschutzerklärung | zum Kopieren |

Die Texte hängen von den Einstellungen ab: du oder Sie, ich oder wir, Art des Angebots (Waren, Dienstleistung, digitale Inhalte und so weiter), Formular des Plugins oder Fluent Forms. Geprüft wird immer der Text, wie er auf dieser einen Website gerade aussieht.

### Fassungen und Prüfsummen

Jeder Baustein bekommt eine laufende Nummer, die Fassung. Ändert sich der Wortlaut, entsteht eine neue Fassung. Das passiert zum Beispiel, wenn die Betreiberin von du auf Sie umstellt oder wenn ein Update des Plugins einen Satz ändert.

Zu jeder Fassung gehört eine Prüfsumme. Sie ist ein Fingerabdruck des Textes. Schon ein geändertes Komma ergibt eine andere Prüfsumme. So ist eindeutig, welchen Text die Kanzlei geprüft hat.

### Status je Baustein

| Status | Bedeutung |
|---|---|
| Entwurf | noch nicht zur Prüfung gegeben |
| Zur Prüfung übergeben | Paket ist bei der Kanzlei |
| Geprüft | die Kanzlei hat genau diese Fassung geprüft |
| Nach Prüfung geändert | der Text auf der Website weicht von der geprüften Fassung ab |

Bei „Nach Prüfung geändert“ zeigt das Plugin im Backend einen deutlichen Hinweis. Der Widerrufsbutton selbst funktioniert immer weiter, egal welcher Status gilt.

### Ablauf heute (manuell)

1. Im Backend den Reiter „Rechtstexte und Prüfung“ öffnen.
2. Das Prüfpaket herunterladen: als HTML zum Ausdrucken oder als JSON-Datei.
3. Das Paket selbst an die Kanzlei schicken. Im Plugin „Als übergeben vermerken“ klicken.
4. Die Kanzlei prüft und meldet das Ergebnis.
5. Im Plugin „Ergebnis eintragen“: wer geprüft hat, Datum, Hinweise. Hat die Kanzlei einen Text umformuliert, kommt der freigegebene Wortlaut in die Einzelansicht des Bausteins.

### Ablauf später (mit angebundener Kanzlei)

```
Betreiberin stimmt zu ──► Plugin sendet Prüfpaket ──► Kanzlei vergibt Vorgangsnummer
                                                              │
Plugin zeigt „Geprüft“ ◄── Plugin holt Ergebnis ab ◄── Kanzlei prüft
```

1. Die Betreiberin wählt die Kanzlei als Prüfstelle und trägt die Zugangsdaten ein, die sie von der Kanzlei bekommt.
2. Sie stimmt der Übertragung ausdrücklich zu. Ohne Zustimmung sperrt das Plugin das Senden.
3. Sie klickt „Prüfpaket jetzt senden“. Die Kanzlei antwortet mit einer Vorgangsnummer.
4. Mit „Stand abfragen“ und „Ergebnis abholen“ holt das Plugin den Stand.
5. Das Plugin übernimmt das Ergebnis nur, wenn Fassung und Prüfsumme zu einer bekannten Fassung passen.

### Datenschutz

- Das Prüfpaket enthält keine personenbezogenen Daten von Personen, die widerrufen haben. Keine Einträge, keine Namen, keine E-Mail-Adressen von Kundinnen*Kunden.
- Es enthält keine Zugangsdaten und keine internen Schlüssel.
- Es enthält die Angaben, die rechtlich zählen: Name und Adresse der Website, Vertragspartnerin, Anschrift, Postfach für Widerrufe, Art des Angebots, Einstellungen zum Formular.
- Übertragen wird erst nach ausdrücklicher Zustimmung. Das Plugin speichert Datum und Benutzer*in der Zustimmung. Die Zustimmung lässt sich jederzeit widerrufen.
- Der Text der Zustimmung nennt einen Vertrag oder einen Vertrag zur Auftragsverarbeitung (AVV) mit der Kanzlei. Den schließt die Betreiberin selbst. Das Plugin prüft das nicht.

### Öffentlicher Prüfvermerk

Auf Wunsch zeigt das Plugin unter dem Formular eine kleine Zeile: „Texte geprüft von X, Stand TT.MM.JJJJ.“ Der Schalter ist standardmäßig aus. Die Zeile erscheint nur, solange jeder Baustein, der auf der Seite sichtbar ist (Seite, Formular, Zusammenfassung, Bestätigung), in der aktuellen Fassung geprüft ist. Ändert sich ein Text, verschwindet die Zeile von selbst.

### Was die Kanzlei bereitstellen muss

Für eine Anbindung braucht es eins von beiden:

- **Einen HTTPS-Endpunkt mit Token.** Drei Aufrufe: Paket annehmen, Stand melden, Ergebnis liefern. Das Token gibt die Kanzlei der Betreiberin. Es wird nur in der Datenbank der Website gespeichert.
- **Einen Mail-Weg.** Eine feste Adresse, an die das Paket als JSON-Anhang geht. Das Ergebnis kommt als JSON-Datei zurück und wird im Plugin eingetragen.

Dazu kommen: ein Vertrag oder AVV mit der Betreiberin, eine Aussage, wie lange die Kanzlei die Pakete aufbewahrt, und eine Ansprechperson für Rückfragen.

---

## Teil 2: Technik

### Prüfpaket (Schema 1)

Das Paket ist ein JSON-Objekt. Dieselben Daten stecken in der HTML-Datei in `<script type="application/json" id="ffwb-pruefpaket">`. Dort sind `<`, `>` und `&` als `\u003C`, `\u003E` und `\u0026` maskiert.

Schema (JSON Schema, Entwurf 2020-12, gekürzt):

```json
{
  "$schema": "https://json-schema.org/draft/2020-12/schema",
  "$id": "ffwb-pruefpaket-1",
  "type": "object",
  "required": ["schema", "format", "erstellt", "plugin", "website", "angebot", "ansprache", "absender", "einstellungen", "normalisierung", "bausteine"],
  "properties": {
    "schema":   { "const": 1 },
    "format":   { "const": "ffwb-pruefpaket" },
    "erstellt": { "type": "string", "format": "date-time" },
    "plugin":   { "type": "object", "required": ["name", "version"] },
    "website":  { "type": "object", "required": ["name", "url"] },
    "angebot":  { "type": "array", "items": { "type": "object", "required": ["id", "name"] } },
    "ansprache": { "enum": ["du", "sie"] },
    "absender":  { "enum": ["ich", "wir"] },
    "einstellungen": { "type": "object" },
    "normalisierung": { "type": "string" },
    "bausteine": {
      "type": "array",
      "items": {
        "type": "object",
        "required": ["id", "titel", "fassung", "pruefsumme", "status", "text"],
        "properties": {
          "id":         { "type": "string", "pattern": "^[a-z_]+$" },
          "titel":      { "type": "string" },
          "fassung":    { "type": "integer", "minimum": 1 },
          "pruefsumme": { "type": "string", "pattern": "^[0-9a-f]{64}$" },
          "status":     { "enum": ["entwurf", "uebergeben", "geprueft", "geaendert"] },
          "text":       { "type": "string" }
        }
      }
    }
  }
}
```

Beispiel (gekürzt, Texte abgeschnitten):

```json
{
  "schema": 1,
  "format": "ffwb-pruefpaket",
  "erstellt": "2026-12-21T20:15:00Z",
  "plugin": { "name": "Fines Finest Widerrufsbutton", "version": "1.0.0" },
  "website": { "name": "Beispiel Coaching", "url": "https://beispiel-coaching.example/" },
  "angebot": [ { "id": "dienstleistung", "name": "Dienstleistungen" } ],
  "ansprache": "du",
  "absender": "ich",
  "einstellungen": {
    "seite_adresse": "https://beispiel-coaching.example/vertrag-widerrufen/",
    "seite_veroeffentlicht": true,
    "formular": "eigen",
    "pflichtfelder": ["vorname", "nachname", "email", "vertrag"],
    "freiwillige_felder": ["datum"],
    "empfaenger_erklaerung": "kontakt@beispiel-coaching.example",
    "vertragspartnerin": "Erika Beispiel, Beispiel Coaching",
    "anschrift": "Beispiel Coaching · Musterweg 1 · 10115 Berlin",
    "fusszeilen_link_aktiv": true,
    "aufbewahrung_jahre": 3
  },
  "normalisierung": "Zeilenenden als LF, …",
  "bausteine": [
    {
      "id": "belehrung_absatz",
      "titel": "Absatz für die Widerrufsbelehrung",
      "fassung": 1,
      "pruefsumme": "3f1c…64 Zeichen…",
      "status": "entwurf",
      "text": "Sie können Ihr Widerrufsrecht auch online ausüben …"
    }
  ]
}
```

**Prüfsumme nachrechnen:** SHA-256 über das Feld `text` in UTF-8, hexadezimal in Kleinbuchstaben. Der Text im Paket ist schon normalisiert: Zeilenenden LF, Leerraum innerhalb einer Zeile als ein Leerzeichen, kein Leerzeichen am Zeilenrand, höchstens eine Leerzeile, vorn und hinten nichts.

### Rückgabe der Kanzlei

**Beim Einreichen** und **beim Abfragen des Stands**:

```json
{ "vorgang": "KZ-2027-0042", "status": "eingegangen", "meldung": "Danke, wir melden uns." }
```

- `vorgang`: Pflicht beim Einreichen. Nur `A-Z a-z 0-9 . _ : -`, 1 bis 64 Zeichen.
- `status`: `eingegangen`, `in_pruefung`, `fertig` oder `abgelehnt`.
- `meldung`: freiwillig, höchstens 500 Zeichen, nur Text.

**Ergebnis** (Schema 1):

```json
{
  "schema": 1,
  "geprueft_von": "Kanzlei Beispiel, RAin Muster",
  "datum": "2027-01-15",
  "bausteine": [
    {
      "id": "belehrung_absatz",
      "fassung": 1,
      "pruefsumme": "3f1c…",
      "hinweise": "Keine Einwände."
    },
    {
      "id": "bestaetigung_mail",
      "fassung": 2,
      "pruefsumme": "9ab0…",
      "hinweise": "Satz 2 angepasst.",
      "freigegebener_text": "Betreff: …"
    }
  ]
}
```

Regeln, die das Plugin durchsetzt. Verstößt ein Teil dagegen, verwirft es das **ganze** Ergebnis und speichert nichts:

- `geprueft_von`: Pflicht, höchstens 120 Zeichen, nur Text.
- `datum`: `JJJJ-MM-TT`, gültig, ab 2000, nicht in der Zukunft.
- `bausteine`: mindestens einer. Jede `id` muss bekannt sein. `fassung` und `pruefsumme` müssen zu einer gespeicherten Fassung dieses Bausteins passen.
- `hinweise`: freiwillig, höchstens 5000 Zeichen.
- `freigegebener_text`: freiwillig, höchstens 50000 Zeichen, einfaches HTML erlaubt.

Das Plugin speichert höchstens 20 Fassungen je Baustein. Die geprüfte und die übergebene Fassung bleiben immer erhalten.

### Adapter in PHP

Eine Kanzlei wird über eine PHP-Klasse angebunden. Sie gehört in ein eigenes kleines Plugin, nicht in dieses Plugin.

```php
<?php
/**
 * Plugin Name: Prüfstelle Kanzlei Beispiel
 */

add_action( 'plugins_loaded', function () {
	if ( ! interface_exists( 'FFWB_Pruefstelle' ) ) {
		return; // Widerrufsbutton nicht aktiv.
	}

	class Kanzlei_Beispiel_Pruefstelle implements FFWB_Pruefstelle {

		public function id(): string {
			return 'kanzlei_beispiel'; // a-z, 0-9, _ und -, höchstens 40 Zeichen.
		}

		public function name(): string {
			return 'Kanzlei Beispiel';
		}

		public function beschreibung(): string {
			return 'Prüft die Texte innerhalb von fünf Werktagen.';
		}

		// Freiwillig: Felder für Zugangsdaten. Das Plugin speichert sie in einer eigenen Option.
		public function einstellungen_felder() {
			return array(
				'token' => array( 'label' => 'Zugangsschlüssel', 'typ' => 'passwort', 'hilfe' => 'Bekommst du von der Kanzlei.' ),
			);
		}

		public function einreichen( array $paket ): array {
			$antwort = $this->senden( 'POST', '/pruefungen', $paket );
			return array(
				'vorgang' => (string) $antwort['id'],
				'status'  => 'eingegangen',
			);
		}

		public function status( string $vorgang ): array {
			$antwort = $this->senden( 'GET', '/pruefungen/' . rawurlencode( $vorgang ) );
			return array( 'status' => (string) $antwort['status'] );
		}

		public function ergebnis( string $vorgang ): array {
			$antwort = $this->senden( 'GET', '/pruefungen/' . rawurlencode( $vorgang ) . '/ergebnis' );
			return is_array( $antwort ) ? $antwort : array(); // Leer = noch kein Ergebnis.
		}

		private function senden( $methode, $pfad, $daten = null ) {
			$r = wp_remote_request(
				'https://api.kanzlei-beispiel.example/v1' . $pfad,
				array(
					'method'  => $methode,
					'timeout' => 15,
					'headers' => array(
						'Authorization' => 'Bearer ' . FFWB_Pruefung::zugang( $this->id(), 'token' ),
						'Content-Type'  => 'application/json',
					),
					'body'    => null === $daten ? null : wp_json_encode( $daten ),
				)
			);
			if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) ) {
				throw new RuntimeException( 'Kanzlei nicht erreichbar.' );
			}
			return json_decode( wp_remote_retrieve_body( $r ), true );
		}
	}

	add_filter( 'ffwb_pruefstellen', function ( $stellen ) {
		$stellen['kanzlei_beispiel'] = new Kanzlei_Beispiel_Pruefstelle();
		return $stellen;
	} );
} );
```

Was das Plugin um den Adapter herum erledigt:

- Es ruft `einreichen()`, `status()` und `ergebnis()` nur auf, wenn eine Zustimmung für diese Prüfstelle gespeichert ist. Die Sperre liegt auf dem Server, nicht nur in der Oberfläche.
- Es fängt Ausnahmen ab und zeigt eine allgemeine Fehlermeldung. Der Text der Ausnahme erscheint nicht.
- Es prüft jede Rückgabe nach den Regeln oben. Gespeicherte Zugangsdaten, die in einer Meldung auftauchen, werden geschwärzt.
- Der Schlüssel im Filter muss gleich `id()` sein. Einträge, die das Interface nicht erfüllen, werden übergangen. Die Prüfstelle `manuell` lässt sich nicht ersetzen.
- Zugangsdaten liegen nur in der Option `ffwb_pruefung_zugang` (ohne Autoload). Sie stehen nie im Code, im Paket, in Hinweisen oder im Protokoll. Passwortfelder werden im Backend nie angezeigt. Adressfelder (`typ: url`) nehmen nur `https://` an.
- Bei der Deinstallation löscht das Plugin alle eigenen Optionen, auch die Zugangsdaten.

### Grenzen

- Das Plugin ruft von sich aus keine fremden Server auf. Netzverkehr entsteht nur durch einen Adapter, den jemand installiert.
- Es gibt keinen Rückkanal von der Kanzlei zur Website (kein Webhook). Das Plugin fragt auf Knopfdruck nach.
- Die Zustimmung ersetzt keinen Vertrag. Den Vertrag oder AVV schließt die Betreiberin selbst mit der Kanzlei.
