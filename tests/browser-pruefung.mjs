// Browsertests für den Reiter „Rechtstexte und Prüfung“ (Teil B, nur lokale Testseite).
// Aufruf: node tests/browser-pruefung.mjs <basis-url> <cookie-json-datei> <playwright-ordner>
// Voraussetzung: Einstellungen und veröffentlichte Seite (eigenes Formular), ein Eintrag mit
// markanten Werten, Testkopie an markante Adresse, tests/mu-test-pruefstelle.php als mu-plugin.
import { createRequire } from 'module';
import fs from 'fs';
import crypto from 'crypto';

const [ , , BASIS, COOKIEDATEI, PWDIR ] = process.argv;
const require = createRequire( PWDIR + '/package.json' );
const { chromium } = require( 'playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

let ok = 0;
let fehler = 0;
const konsole = [];
let erwartet403 = false; // Absichtlich falscher Nonce: 403 ist dann richtig.
function pruef( bed, name, info = '' ) {
	if ( bed ) {
		ok++;
	} else {
		fehler++;
		console.log( 'FEHLER: ' + name + ( info ? ' (' + info + ')' : '' ) );
	}
}
const warte = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );
const REITER = BASIS + '/wp-admin/admin.php?page=ffwb&tab=rechtstexte';
const SEITE = BASIS + '/?pagename=vertrag-widerrufen';
const MARKANT = [ 'markant.person-9q7', 'personen-test.example', 'GEHEIMVERTRAG-Q7X9', 'Quellenhuber', 'Zacharias', 'testkopie-x5k', 'kopie-test.example', 'TOKEN-BROWSER-GEHEIM-81' ];

const browser = await chromium.launch();
const cookies = JSON.parse( fs.readFileSync( COOKIEDATEI, 'utf8' ) );
const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 }, acceptDownloads: true } );
await ctx.grantPermissions( [ 'clipboard-read', 'clipboard-write' ], { origin: BASIS } );
await ctx.addCookies( cookies );
const page = await ctx.newPage();
page.on( 'console', ( m ) => {
	if ( erwartet403 && m.text().includes( '403' ) ) {
		return;
	}
	if ( 'error' === m.type() || 'warning' === m.type() ) {
		konsole.push( m.type() + ': ' + m.text() + ' @ ' + page.url() );
	}
} );
page.on( 'pageerror', ( e ) => konsole.push( 'pageerror: ' + e.message ) );

async function axe( name ) {
	const r = await new AxeBuilder( { page } ).include( '.ffwb-admin' ).withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] ).analyze();
	pruef( 0 === r.violations.length, 'axe ' + name, r.violations.map( ( v ) => v.id + ':' + v.nodes.length + ' ' + v.nodes.map( ( n ) => n.target.join( ' ' ) ).slice( 0, 3 ).join( ' | ' ) ).join( ', ' ) );
}
async function breite( w, name ) {
	// Neu laden wie ein echter Aufruf in dieser Breite (die WordPress-Admin-Leiste passt sich sonst nicht an).
	await page.setViewportSize( { width: w, height: 900 } );
	await page.reload( { waitUntil: "load" } );
	// Maus weg von der Admin-Leiste, sonst klappt das Benutzermenü per Hover auf.
	await page.mouse.move( Math.round( w / 2 ), 850 );
	await warte( 200 );
	const r = await page.evaluate( () => {
		const cw = document.documentElement.clientWidth;
		// Die WordPress-Admin-Leiste versteckt den Benutzernamen am rechten Rand (Core, nicht Plugin), daher ohne #wpadminbar.
		const raus = [ ...document.querySelectorAll( "body *" ) ].filter( ( el ) => ! el.closest( "#wpadminbar" ) && el.getBoundingClientRect().right > cw + 1 && el.getBoundingClientRect().width > 0 ).slice( 0, 3 ).map( ( el ) => el.tagName + "." + el.className + "#" + el.id );
		return [ raus.length, cw, raus.join( " " ) ];
	} );
	pruef( 0 === r[ 0 ], "Kein waagrechtes Scrollen " + name + " bei " + w, r.join( " > " ) );
}
async function absenden( selektor ) {
	await Promise.all( [ page.waitForNavigation( { waitUntil: 'domcontentloaded' } ), page.click( selektor ) ] );
}
async function badges( code ) {
	return page.locator( '.ffwb-bausteine .ffwb-pstatus--' + code ).count();
}
async function laden( url, ziel ) {
	const [ dl ] = await Promise.all( [ page.waitForEvent( 'download' ), page.click( ziel ) ] );
	return { name: dl.suggestedFilename(), text: fs.readFileSync( await dl.path(), 'utf8' ) };
}
// Formular mit Nonce aus der Seite per fetch abschicken (für die Prüfung auf dem Server).
async function posten( felder ) {
	return page.evaluate( async ( f ) => {
		const fd = new FormData();
		Object.keys( f ).forEach( ( k ) => fd.append( k, f[ k ] ) );
		const r = await fetch( '/wp-admin/admin-post.php', { method: 'POST', body: fd, credentials: 'same-origin' } );
		return { url: r.url, status: r.status };
	}, felder );
}

// ---------------------------------------------------------------- Reiter, Tabelle, Barrierefreiheit
let r = await page.goto( REITER );
pruef( 200 === r.status(), 'Reiter erreichbar' );
const satz = 'Diese Texte sind eine Formulierungshilfe. Du gibst sie frei. Das Plugin ersetzt keine Rechtsberatung.';
const tabtext = await page.locator( '.ffwb-tab' ).first().textContent();
pruef( tabtext.includes( satz ), 'Satz oben (deutsch)', tabtext.slice( 0, 200 ) );
pruef( 8 === await page.locator( '.ffwb-bausteine tbody tr' ).count(), 'Acht Bausteine in der Tabelle' );
pruef( 8 === await badges( 'entwurf' ), 'Alle Entwurf' );
const badge = ( await page.locator( '.ffwb-bausteine .ffwb-pstatus' ).first().textContent() ).trim();
pruef( 'Entwurf' === badge, 'Status als Text', badge );
const farbe = await page.evaluate( () => getComputedStyle( document.querySelector( '.ffwb-pstatus--entwurf' ) ).backgroundColor );
pruef( 'rgb(80, 87, 94)' === farbe, 'Status mit Farbe', farbe );
pruef( 12 === ( await page.textContent( '.ffwb-bausteine tbody tr:first-child code' ) ).trim().length, 'Prüfsumme gekürzt' );
const aktiv = await page.locator( '.nav-tab-active' ).allTextContents();
pruef( 1 === aktiv.length && 'Rechtstexte und Prüfung' === aktiv[ 0 ].trim(), 'Reiter aktiv', aktiv.join( '|' ) );
await axe( 'Reiter 1280' );
await breite( 390, 'Reiter' );
await axe( 'Reiter 390' );
await breite( 1280, 'Reiter' );

// ---------------------------------------------------------------- Zugangsdaten der Fake-Kanzlei speichern
await page.selectOption( '#ffwb-stelle-wahl', 'testkanzlei' );
await absenden( '#ffwb-stelle-speichern' );
pruef( page.url().includes( 'ffwb_pm=stelle' ), 'Prüfstelle gewählt' );
pruef( await page.locator( '#ffwb-zugang-token' ).count() === 1, 'Feld für Zugangsdaten' );
await page.fill( '#ffwb-zugang-token', 'TOKEN-BROWSER-GEHEIM-81' );
await absenden( '#ffwb-stelle-speichern' );
pruef( '' === await page.inputValue( '#ffwb-zugang-token' ), 'Passwortfeld zeigt den Wert nicht' );
pruef( ! ( await page.content() ).includes( 'TOKEN-BROWSER-GEHEIM-81' ), 'Token nicht im HTML' );
pruef( await page.locator( '#ffwb-einreichen' ).count() === 0, 'Ohne Zustimmung kein Knopf zum Senden' );
await axe( 'Prüfstelle mit Zustimmung' );

// Nonce aus dem Formular „manuell“ holen, dann ohne Zustimmung direkt an den Server senden.
await page.selectOption( '#ffwb-stelle-wahl', 'manuell' );
await absenden( '#ffwb-stelle-speichern' );
const nonce = await page.inputValue( 'form:has(input[value="ffwb_pruefung_einreichen"]) input[name="_wpnonce"]' );
await page.selectOption( '#ffwb-stelle-wahl', 'testkanzlei' );
await absenden( '#ffwb-stelle-speichern' );
let p = await posten( { action: 'ffwb_pruefung_einreichen', _wpnonce: nonce, ffwb_stelle: 'testkanzlei' } );
pruef( p.url.includes( 'ffwb_pm=fehler' ), 'Server sperrt Senden ohne Zustimmung', p.url );
await page.goto( REITER );
pruef( ! ( await page.textContent( '.ffwb-tab' ) ).includes( 'FAKE-' ), 'Kein Vorgang ohne Zustimmung' );

// Zustimmung ohne Häkchen (Pflichtfeld im Browser umgangen): Server lehnt ab.
const znonce = await page.inputValue( 'form:has(input[value="ffwb_pruefung_zustimmung"]) input[name="_wpnonce"]' );
p = await posten( { action: 'ffwb_pruefung_zustimmung', _wpnonce: znonce, ffwb_stelle: 'testkanzlei', ffwb_zustimmung: 'an' } );
pruef( p.url.includes( 'ffwb_pm=zustimmung_ohne' ), 'Zustimmung ohne Häkchen abgelehnt', p.url );

// Zustimmung erteilen, senden, widerrufen.
await page.goto( REITER );
pruef( ( await page.textContent( '#ffwb-stelle' ) ).includes( 'Auftragsverarbeitung (AVV)' ), 'Zustimmungstext nennt AVV' );
await page.check( 'input[name="ffwb_zustimmung_ok"]' );
await absenden( '#ffwb-zustimmung-an' );
pruef( ( await page.textContent( '#ffwb-stelle' ) ).includes( 'Zustimmung erteilt am' ), 'Zustimmung mit Datum und Benutzer' );
await absenden( '#ffwb-einreichen' );
pruef( page.url().includes( 'ffwb_pm=eingereicht' ), 'Mit Zustimmung gesendet', page.url() );
pruef( ( await page.textContent( '#ffwb-stelle' ) ).includes( 'Vorgangsnummer: FAKE-1' ), 'Vorgang angezeigt' );
pruef( 8 === await badges( 'uebergeben' ), 'Alle zur Prüfung übergeben' );
await absenden( '#ffwb-abfragen-status' );
pruef( ( await page.textContent( '#ffwb-stelle' ) ).includes( 'in Prüfung' ), 'Stand abgefragt' );
await absenden( '#ffwb-abfragen-ergebnis' );
pruef( page.url().includes( 'ffwb_pm=fehler' ) && ( await page.textContent( '#ffwb-pm' ) ).includes( 'noch kein Ergebnis' ), 'Leeres Ergebnis sauber gemeldet' );
await absenden( '#ffwb-zustimmung-aus' );
pruef( page.url().includes( 'ffwb_pm=zustimmung_aus' ), 'Zustimmung widerrufen' );
const enonce = nonce;
p = await posten( { action: 'ffwb_pruefung_einreichen', _wpnonce: enonce, ffwb_stelle: 'testkanzlei' } );
pruef( p.url.includes( 'ffwb_pm=fehler' ), 'Nach Widerruf wieder gesperrt', p.url );
await page.selectOption( '#ffwb-stelle-wahl', 'manuell' );
await absenden( '#ffwb-stelle-speichern' );

// ---------------------------------------------------------------- Export
await page.goto( REITER );
const html = await laden( REITER, '#ffwb-export-html' );
pruef( /^pruefpaket-localhost-\d{4}-\d{2}-\d{2}\.html$/.test( html.name ), 'Dateiname HTML', html.name );
pruef( html.text.includes( 'Prüfpaket Rechtstexte zum Widerrufsbutton' ) && html.text.includes( 'Muster-Widerrufsformular' ), 'HTML mit Bausteinen' );
const block = html.text.match( /<script type="application\/json" id="ffwb-pruefpaket">([\s\S]*?)<\/script>/ );
pruef( !! block, 'HTML mit JSON-Block' );
const json = await laden( REITER, '#ffwb-export-json' );
pruef( /\.json$/.test( json.name ), 'Dateiname JSON', json.name );
const paket = JSON.parse( json.text );
const eingebettet = block ? JSON.parse( block[ 1 ] ) : null;
pruef( eingebettet && eingebettet.bausteine.length === paket.bausteine.length && eingebettet.schema === paket.schema, 'Eingebettetes JSON passt zur JSON-Datei' );
pruef( 1 === paket.schema && 8 === paket.bausteine.length, 'Schema und acht Bausteine' );
pruef( paket.bausteine.every( ( b ) => crypto.createHash( 'sha256' ).update( b.text, 'utf8' ).digest( 'hex' ) === b.pruefsumme ), 'Prüfsummen mit Node nachgerechnet' );
pruef( true === paket.einstellungen.fusszeilen_link_aktiv && 'kontakt@test-widerruf.example' === paket.einstellungen.empfaenger_erklaerung, 'Einstellungen im Paket' );
for ( const m of MARKANT ) {
	pruef( ! html.text.includes( m ) && ! json.text.includes( m ), 'Export ohne ' + m );
}
// Ausdruckbar, keine externen Dateien.
pruef( ! /<link|\ssrc=|@import|url\(/i.test( html.text ), 'HTML ohne externe Dateien' );
const druck = await ctx.newPage();
await druck.setContent( html.text );
pruef( 'Prüfpaket Rechtstexte zum Widerrufsbutton' === ( await druck.textContent( 'h1' ) ).trim(), 'HTML öffnet im Browser' );
await druck.pdf( { path: PWDIR + '/../pruefpaket-test.pdf' } ).then( () => pruef( true, 'HTML lässt sich als PDF drucken' ), ( e ) => pruef( false, 'Drucken', e.message ) );
await druck.close();

// ---------------------------------------------------------------- Manuell: übergeben, Ergebnis eintragen
await page.goto( REITER );
await page.fill( '#ffwb-stelle-name', 'Kanzlei Muster' );
await absenden( '#ffwb-uebergeben' );
pruef( 8 === await badges( 'uebergeben' ), 'Manuell als übergeben vermerkt' );
// Ohne Pflichtangaben: der Server prüft auch ohne Browser-Prüfung.
const rnonce = await page.inputValue( '#ffwb-ergebnis-form input[name="_wpnonce"]' );
p = await posten( { action: 'ffwb_pruefung_ergebnis', _wpnonce: rnonce, 'ffwb_bausteine[seite]': '1', ffwb_von: '', ffwb_datum: '2026-12-20' } );
pruef( p.url.includes( 'ffwb_pm=fehler' ), 'Ergebnis ohne Namen abgelehnt' );
p = await posten( { action: 'ffwb_pruefung_ergebnis', _wpnonce: rnonce, 'ffwb_bausteine[seite]': '7', ffwb_von: 'X', ffwb_datum: '2026-12-20' } );
pruef( p.url.includes( 'ffwb_pm=fehler' ), 'Ergebnis für unbekannte Fassung abgelehnt' );
erwartet403 = true;
p = await posten( { action: 'ffwb_pruefung_ergebnis', _wpnonce: 'falsch', 'ffwb_bausteine[seite]': '1', ffwb_von: 'X', ffwb_datum: '2026-12-20' } );
erwartet403 = false;
pruef( 403 === p.status || ! p.url.includes( 'ffwb_pm=ergebnis' ), 'Falscher Nonce abgewiesen', p.status + ' ' + p.url );
await page.goto( REITER );
const heute = new Date().toISOString().slice( 0, 10 );
await page.fill( '#ffwb-erg-von', 'RAin Muster, Kanzlei Muster' );
await page.fill( '#ffwb-erg-datum', heute );
await page.fill( '#ffwb-erg-hinweise', 'Keine Einwände.' );
await absenden( '#ffwb-ergebnis-speichern' );
pruef( page.url().includes( 'ffwb_pm=ergebnis' ), 'Ergebnis gespeichert', page.url() );
pruef( 8 === await badges( 'geprueft' ), 'Alle geprüft' );
pruef( ( await page.textContent( '.ffwb-bausteine' ) ).includes( 'Geprüft von RAin Muster, Kanzlei Muster' ), 'Wer geprüft hat steht in der Tabelle' );
pruef( 0 === await page.locator( '.ffwb-hinweis-geaendert' ).count(), 'Kein Änderungshinweis' );
await axe( 'Reiter nach Ergebnis' );

// Prüfvermerk an.
await page.check( 'input[name="ffwb_vermerk"]' );
await absenden( '#ffwb-vermerk-speichern' );
const besuch = await browser.newContext( { viewport: { width: 390, height: 900 } } );
const bp = await besuch.newPage();
await bp.goto( SEITE );
const vermerk = bp.locator( '.ffwb-pruefvermerk' );
pruef( 1 === await vermerk.count() && ( await vermerk.textContent() ).includes( 'Texte geprüft von RAin Muster, Kanzlei Muster' ), 'Prüfvermerk unter dem Formular' );

// ---------------------------------------------------------------- Einzelansicht, Kopieren, Verlauf
await page.goto( REITER );
await Promise.all( [ page.waitForNavigation(), page.click( '.ffwb-bausteine tr[data-baustein="belehrung_absatz"] a' ) ] );
pruef( ( await page.inputValue( '#ffwb-baustein-text' ) ).startsWith( 'Sie können Ihr Widerrufsrecht auch online' ), 'Text des Bausteins sichtbar' );
await page.click( '.ffwb-kopieren' );
await warte( 300 );
pruef( 'Kopiert.' === ( await page.textContent( '.ffwb-kopiert' ) ).trim(), 'Kopieren meldet Erfolg' );
const ablage = await page.evaluate( () => navigator.clipboard.readText() );
pruef( ablage === await page.inputValue( '#ffwb-baustein-text' ), 'Zwischenablage enthält den Text' );
await axe( 'Einzelansicht 1280' );
await breite( 390, 'Einzelansicht' );
await axe( 'Einzelansicht 390' );
await breite( 1280, 'Einzelansicht' );

// ---------------------------------------------------------------- Änderung nach Prüfung
await page.goto( BASIS + '/wp-admin/admin.php?page=ffwb&tab=einstellungen' );
await page.check( 'input[name="ffwb[ansprache]"][value="sie"]' );
await absenden( '#ffwb-speichern' );
pruef( page.url().includes( 'ffwb_meldung=gespeichert' ), 'Einstellungen gespeichert (Sie)' );
pruef( 1 === await page.locator( '.ffwb-hinweis-geaendert' ).count(), 'Hinweis auf anderem Reiter des Plugins' );
await page.goto( BASIS + '/wp-admin/index.php' );
pruef( 0 === await page.locator( '.ffwb-hinweis-geaendert' ).count(), 'Kein Hinweis auf dem Dashboard' );
await page.goto( REITER );
const geaendert = await badges( 'geaendert' );
pruef( geaendert > 0 && 1 === await page.locator( '.ffwb-hinweis-geaendert' ).count(), 'Nach Prüfung geändert erkannt', String( geaendert ) );
pruef( ( await page.textContent( '.ffwb-hinweis-geaendert' ) ).includes( 'nach der Prüfung geändert' ), 'Hinweis deutsch' );
await axe( 'Reiter mit Änderung' );
await page.click( '.ffwb-bausteine tr[data-baustein="formular"] a' );
await page.waitForLoadState( 'domcontentloaded' );
pruef( 2 <= await page.locator( '.ffwb-karte table tbody tr' ).count(), 'Verlauf mit zwei Fassungen' );
// Ergebnis für die neue Fassung mit freigegebenem Wortlaut.
await page.fill( '#ffwb-det-von', 'Kanzlei Muster' );
await page.fill( '#ffwb-det-datum', heute );
await page.fill( '#ffwb-det-frei', 'Freigegebener Wortlaut für das Formular.' );
await absenden( '#ffwb-det-speichern' );
pruef( page.url().includes( 'ffwb_pm=ergebnis' ) && page.url().includes( 'baustein=formular' ), 'Ergebnis in der Einzelansicht gespeichert' );
pruef( 'Freigegebener Wortlaut für das Formular.' === await page.inputValue( '#ffwb-frei' ), 'Freigegebener Wortlaut angezeigt' );

// ---------------------------------------------------------------- Widerrufsbutton läuft trotz Änderung
await bp.goto( SEITE );
pruef( 0 === await bp.locator( '.ffwb-pruefvermerk' ).count(), 'Kein Prüfvermerk mehr nach Änderung' );
pruef( await bp.locator( 'a:has-text("Vertrag widerrufen")' ).count() > 0, 'Fußzeilen-Link sichtbar' );
const stempel = Date.now().toString( 36 );
await bp.fill( '[name="ffwb_vorname"]', 'Erika' );
await bp.fill( '[name="ffwb_nachname"]', 'Mustermann' );
await bp.fill( '[name="ffwb_email"]', 'teilb-' + stempel + '@beispiel-kundin.example' );
await bp.fill( '[name="ffwb_vertrag"]', 'Kurs Winter' );
await bp.click( '.ffwb-weiter' );
await warte( 3200 );
await bp.click( '.ffwb-bestaetigen' );
await bp.waitForSelector( '#ffwb-danke', { timeout: 10000 } );
pruef( ( await bp.textContent( '#ffwb-danke' ) ).includes( 'teilb-' + stempel ), 'Widerruf geht durch, Danke mit Adresse' );
await besuch.close();

await page.goto( BASIS + '/wp-admin/admin.php?page=ffwb&tab=status' );
pruef( ( await page.textContent( '.ffwb-pruefung-status' ) ).includes( 'nach Prüfung geändert' ), 'Statuszeile in der Statusbox' );

await browser.close();
console.log( 'MAILPRUEFUNG teilb-' + stempel );
console.log( 'Konsole: ' + ( konsole.length ? '\n  ' + konsole.join( '\n  ' ) : 'sauber' ) );
console.log( 'Browsertests Prüfung: ' + ok + ' bestanden, ' + fehler + ' fehlgeschlagen.' );
