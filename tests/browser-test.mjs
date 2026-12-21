// Browsertests für das eigene Formular (nur lokale Testseite).
// Aufruf: node tests/browser-test.mjs <basis-url> <cookie-json-datei> <playwright-ordner>
// Die Cookie-Datei enthält die Anmeldung als Admin (von wp eval erzeugt), kein Passwort.
import { createRequire } from 'module';
import fs from 'fs';

const [ , , BASIS, COOKIEDATEI, PWDIR ] = process.argv;
const require = createRequire( PWDIR + '/package.json' );
const { chromium } = require( 'playwright' );
const AxeBuilder = require( '@axe-core/playwright' ).default;

let ok = 0;
let fehler = 0;
const konsole = [];
function pruef( bed, name, info = '' ) {
	if ( bed ) {
		ok++;
	} else {
		fehler++;
		console.log( 'FEHLER: ' + name + ( info ? ' (' + info + ')' : '' ) );
	}
}
function beobachten( page, wo ) {
	page.on( 'console', ( m ) => {
		if ( 'error' === m.type() || 'warning' === m.type() ) {
			konsole.push( wo + ': ' + m.type() + ': ' + m.text() );
		}
	} );
	page.on( 'pageerror', ( e ) => konsole.push( wo + ': pageerror: ' + e.message ) );
}
const SEITE = BASIS + '/?pagename=vertrag-widerrufen';
const warte = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

async function axe( page, name, bereich = '.ffwb' ) {
	const alt = page.viewportSize();
	for ( const w of [ 390, 1280 ] ) {
		await page.setViewportSize( { width: w, height: 900 } );
		await warte( 100 );
		const r = await new AxeBuilder( { page } ).include( bereich ).withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] ).analyze();
		pruef( 0 === r.violations.length, 'axe ' + name + ' bei ' + w, r.violations.map( ( v ) => v.id + ':' + v.nodes.length ).join( ', ' ) );
	}
	if ( alt ) {
		await page.setViewportSize( alt );
	}
}

async function breiten( page, name ) {
	for ( const w of [ 360, 390, 768, 1280 ] ) {
		await page.setViewportSize( { width: w, height: 900 } );
		await warte( 150 );
		const r = await page.evaluate( () => [ document.documentElement.scrollWidth, document.documentElement.clientWidth ] );
		pruef( r[ 0 ] <= r[ 1 ], 'Kein waagrechtes Scrollen ' + name + ' bei ' + w, r.join( '>' ) );
		const knopf = await page.evaluate( () => {
			const k = [ ...document.querySelectorAll( '.ffwb-knopf' ) ].filter( ( b ) => b.offsetParent );
			return k.map( ( b ) => Math.round( b.getBoundingClientRect().height ) );
		} );
		pruef( knopf.every( ( h ) => h >= 44 ), 'Knöpfe mindestens 44 px ' + name + ' bei ' + w, knopf.join( ',' ) );
	}
	await page.setViewportSize( { width: 1280, height: 900 } );
}

const browser = await chromium.launch();
const cookies = JSON.parse( fs.readFileSync( COOKIEDATEI, 'utf8' ) );
const stempel = Date.now().toString( 36 );

// ---------------------------------------------------------------- Mit JavaScript
{
	const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	const page = await ctx.newPage();
	beobachten( page, 'js' );
	const res = await page.goto( SEITE );
	pruef( 200 === res.status(), 'Seite erreichbar (veröffentlicht)', String( res.status() ) );
	pruef( await page.locator( '#ffwb-fuss-link, footer a:has-text("Vertrag widerrufen")' ).count() > 0, 'Fußlink für Besucher*innen' );
	await axe( page, 'Schritt 1' );
	await breiten( page, 'Schritt 1' );

	await page.click( '.ffwb-weiter' );
	const ungueltig = await page.locator( '.ffwb [aria-invalid="true"]' ).count();
	pruef( 4 === ungueltig, 'Alle vier Pflichtfehler auf einmal', String( ungueltig ) );
	pruef( await page.locator( '.ffwb-fehlerkasten:not([hidden])' ).count() === 1, 'Fehlerkasten oben' );
	pruef( 'ffwb_vorname' === await page.evaluate( () => document.activeElement && document.activeElement.name ), 'Fokus auf erstem Fehlerfeld' );
	const desc = await page.getAttribute( '[name="ffwb_vorname"]', 'aria-describedby' );
	pruef( desc && desc.includes( '-fehler' ), 'aria-describedby verweist auf Fehler', desc );
	await axe( page, 'Fehler' );

	await page.fill( '[name="ffwb_vorname"]', 'Erika' );
	pruef( null === await page.getAttribute( '[name="ffwb_vorname"]', 'aria-invalid' ), 'Fehler verschwindet beim Tippen' );
	await page.fill( '[name="ffwb_nachname"]', 'Mustermann' );
	await page.fill( '[name="ffwb_email"]', 'falsch@x' );
	await page.fill( '[name="ffwb_vertrag"]', 'Kurs Frühling' );
	await page.click( '.ffwb-weiter' );
	pruef( 1 === await page.locator( '[name="ffwb_email"][aria-invalid="true"]' ).count(), 'E-Mail-Format geprüft' );
	await page.fill( '[name="ffwb_email"]', 'js-' + stempel + '@beispiel-kundin.example' );
	await page.click( '.ffwb-weiter' );
	pruef( await page.locator( '.ffwb-schritt2' ).isVisible(), 'Schritt 2 sichtbar' );
	pruef( ! await page.locator( '.ffwb-schritt1' ).isVisible(), 'Schritt 1 verborgen' );
	pruef( await page.evaluate( () => document.activeElement && document.activeElement.classList.contains( 'ffwb-schritt2' ) ), 'Fokus auf Schritt 2' );
	pruef( 'Erika Mustermann' === ( await page.textContent( '[data-ffwb-feld="name"]' ) ).trim(), 'Zusammenfassung Name' );
	pruef( 'keine Angabe' === ( await page.textContent( '[data-ffwb-feld="datum"]' ) ).trim(), 'Zusammenfassung Datum leer' );
	await axe( page, 'Schritt 2' );
	await breiten( page, 'Schritt 2' );

	await page.click( '.ffwb-zurueck' );
	pruef( await page.locator( '.ffwb-schritt1' ).isVisible(), 'Zurück-Knopf zeigt Schritt 1' );
	pruef( 'Erika' === await page.inputValue( '[name="ffwb_vorname"]' ), 'Angaben bleiben erhalten' );
	await page.click( '.ffwb-weiter' );
	await page.goBack();
	await warte( 300 );
	pruef( await page.locator( '.ffwb-schritt1' ).isVisible(), 'Zurück-Geste zeigt Schritt 1' );
	pruef( page.url().includes( 'vertrag-widerrufen' ), 'Zurück-Geste bleibt auf der Seite' );
	await page.click( '.ffwb-weiter' );
	await warte( 3200 );
	await page.click( '.ffwb-bestaetigen' );
	await page.waitForSelector( '#ffwb-danke', { timeout: 10000 } );
	pruef( await page.evaluate( () => document.activeElement && 'ffwb-danke' === document.activeElement.id ), 'Fokus auf Danke' );
	const danke = await page.textContent( '#ffwb-danke' );
	pruef( danke.includes( 'js-' + stempel ), 'Danke nennt die Adresse' );
	await axe( page, 'Danke' );
	await breiten( page, 'Danke' );
	await ctx.close();
}

// ---------------------------------------------------------------- Ohne JavaScript
{
	const ctx = await browser.newContext( { javaScriptEnabled: false, viewport: { width: 390, height: 900 } } );
	const page = await ctx.newPage();
	beobachten( page, 'nojs' );
	await page.goto( SEITE );
	await page.click( '.ffwb-weiter' );
	pruef( 4 === await page.locator( '.ffwb [aria-invalid="true"]' ).count(), 'Ohne JS: Pflichtfehler vom Server' );
	pruef( 1 === await page.locator( '.ffwb-fehlerkasten:not([hidden])' ).count(), 'Ohne JS: Fehlerkasten' );
	await page.fill( '[name="ffwb_vorname"]', 'Otto' );
	await page.fill( '[name="ffwb_nachname"]', 'Normal' );
	await page.fill( '[name="ffwb_email"]', 'nojs-' + stempel + '@beispiel-kundin.example' );
	await page.fill( '[name="ffwb_vertrag"]', 'Bestellung 4711' );
	await page.fill( '[name="ffwb_datum"]', '02.03.2026' );
	await page.click( '.ffwb-weiter' );
	pruef( await page.locator( '.ffwb-schritt2' ).isVisible(), 'Ohne JS: Schritt 2 vom Server' );
	pruef( 'Otto Normal' === ( await page.textContent( '[data-ffwb-feld="name"]' ) ).trim(), 'Ohne JS: Zusammenfassung' );
	await page.click( 'button[value="zurueck"]' );
	pruef( 'Otto' === await page.inputValue( '[name="ffwb_vorname"]' ) && 'Bestellung 4711' === await page.inputValue( '[name="ffwb_vertrag"]' ), 'Ohne JS: Zurück behält Angaben' );
	await page.click( '.ffwb-weiter' );
	await warte( 3200 );
	await page.click( 'button[value="2"]' );
	await page.waitForSelector( '#ffwb-danke' );
	const url = page.url();
	pruef( url.includes( 'ffwb_ok=' ) && ! url.includes( 'beispiel-kundin' ) && ! url.includes( 'Otto' ), 'Ohne JS: Weiterleitung ohne Personendaten', url );
	pruef( ( await page.textContent( '#ffwb-danke' ) ).includes( 'nojs-' + stempel ), 'Ohne JS: Danke' );
	await breiten( page, 'Ohne JS Danke' );
	// S7: Der Schlüssel in der Adresse gilt nur einmal, die Seite geht in keinen Cache und gibt keine Herkunft weiter.
	const zweit = await ctx.request.get( url );
	const kopf = zweit.headers();
	const text2 = await zweit.text();
	pruef( ! text2.includes( 'nojs-' + stempel ), 'S7: zweiter Aufruf zeigt die Adresse nicht mehr' );
	// Nachprüfung 6: zweiter Aufruf neutral, ohne „ist eingegangen“.
	const danke2 = ( text2.split( 'id="ffwb-danke"' )[ 1 ] || '' ).split( '</div>' )[ 0 ];
	pruef( danke2.includes( 'abgelaufen' ) && ! danke2.includes( 'ist eingegangen' ) && ! danke2.includes( 'ist angekommen' ), 'N6: eingelöster Schlüssel zeigt eine neutrale Meldung', danke2.slice( 0, 200 ) );
	pruef( 'no-referrer' === kopf[ 'referrer-policy' ] && /no-cache|no-store/.test( kopf[ 'cache-control' ] || '' ), 'S7: Kopfzeilen ohne Cache und ohne Referrer', JSON.stringify( [ kopf[ 'referrer-policy' ], kopf[ 'cache-control' ] ] ) );
	await ctx.close();
}

// Geänderte Angaben in Schritt 2 (ohne Plugin-Skript, Feld per Testskript geändert) werden abgewiesen.
{
	const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	const page = await ctx.newPage();
	await page.route( '**/*ffwb-form.js*', ( r ) => r.abort() );
	await page.goto( SEITE );
	await page.fill( '[name="ffwb_vorname"]', 'Max' );
	await page.fill( '[name="ffwb_nachname"]', 'Probe' );
	await page.fill( '[name="ffwb_email"]', 'manip-' + stempel + '@beispiel-kundin.example' );
	await page.fill( '[name="ffwb_vertrag"]', 'Kurs' );
	await page.click( '.ffwb-weiter' );
	await page.waitForSelector( 'input[type=hidden][name="ffwb_email"]', { state: 'attached' } );
	await page.evaluate( () => {
		document.querySelector( 'input[type=hidden][name="ffwb_email"]' ).value = 'andere@beispiel-kundin.example';
	} );
	await warte( 3200 );
	await page.click( 'button[value="2"]' );
	await page.waitForLoadState();
	pruef( page.url().includes( 'ffwb_fehler=1' ) && 0 === await page.locator( '#ffwb-danke' ).count(), 'Geänderte Angaben (Signatur) abgewiesen', page.url() );
	pruef( 1 === await page.locator( '.ffwb-fehlerkasten:not([hidden]) a[href^="mailto:"]' ).count(), 'Fehlerkasten mit Mail-Link' );
	await ctx.close();
}

// ---------------------------------------------------------------- F7: REST gesperrt, Formular schickt über admin-post.php
{
	const ctx = await browser.newContext( { viewport: { width: 390, height: 900 } } );
	const page = await ctx.newPage();
	// Keine Konsolenbeobachtung: Die 403 ist hier gewollt.
	await page.route( /wp-json|rest_route=/, ( r ) => r.fulfill( { status: 403, contentType: 'application/json', body: '{"code":"rest_forbidden"}' } ) );
	await page.goto( SEITE );
	await page.fill( '[name="ffwb_vorname"]', 'Rita' );
	await page.fill( '[name="ffwb_nachname"]', 'Rest' );
	await page.fill( '[name="ffwb_email"]', 'rest-' + stempel + '@beispiel-kundin.example' );
	await page.fill( '[name="ffwb_vertrag"]', 'Kurs Herbst' );
	await page.click( '.ffwb-weiter' );
	await warte( 3200 );
	await page.click( '.ffwb-bestaetigen' );
	// U13: Während des Sendens meldet das Formular „Wird gesendet …“ (aria-busy).
	const busy = await page.evaluate( () => {
		const h = document.querySelector( '.ffwb' );
		return h && 'true' === h.getAttribute( 'aria-busy' );
	} ).catch( () => true );
	pruef( busy, 'U13: aria-busy beim Senden' );
	await page.waitForSelector( '#ffwb-danke', { timeout: 15000 } );
	pruef( ( await page.textContent( '#ffwb-danke' ) ).includes( 'rest-' + stempel ) && page.url().includes( 'ffwb_ok=' ), 'F7: REST gesperrt, Widerruf kommt trotzdem an', page.url() );
	await ctx.close();
}

// ---------------------------------------------------------------- Redaktion
{
	const ctx = await browser.newContext();
	await ctx.addCookies( cookies );
	const page = await ctx.newPage();
	beobachten( page, 'admin' );
	await page.goto( BASIS + '/' );
	pruef( await page.locator( 'a:has-text("Vertrag widerrufen")' ).count() > 0, 'Redaktion sieht Fußlink' );
	for ( const tab of [ 'einrichtung', 'einstellungen', 'eintraege', 'status' ] ) {
		const r = await page.goto( BASIS + '/wp-admin/admin.php?page=ffwb&tab=' + tab );
		pruef( 200 === r.status() && await page.locator( '.ffwb-admin' ).count() === 1, 'Backend-Reiter ' + tab );
		await axe( page, 'Backend ' + tab, '.ffwb-tab' );
		await page.setViewportSize( { width: 390, height: 900 } );
		await warte( 100 );
		const r390 = await page.evaluate( () => {
			const t = document.querySelector( '.ffwb-tab' );
			return t ? [ t.scrollWidth, t.clientWidth ] : [ 0, 0 ];
		} );
		pruef( r390[ 0 ] <= r390[ 1 ] + 1, 'Backend ' + tab + ' ohne waagrechtes Scrollen bei 390', r390.join( '>' ) );
		await page.setViewportSize( { width: 1280, height: 900 } );
	}
	// U8/S2/U13: Einträge mit Löschknöpfen, Spam-Knopf und Link zur Detailansicht.
	await page.goto( BASIS + '/wp-admin/admin.php?page=ffwb&tab=eintraege' );
	pruef( await page.locator( '.ffwb-eintraege td a[href*="eintrag="]' ).count() > 0, 'U13: Namen verlinkt' );
	pruef( await page.locator( 'form input[name="action"][value="ffwb_loeschen"]' ).count() > 0, 'S2: Löschknöpfe vorhanden' );
	// U13: Seite öffnen im Reiter Einrichtung.
	await page.goto( BASIS + '/wp-admin/admin.php?page=ffwb&tab=einrichtung' );
	pruef( 1 === await page.locator( '#ffwb-seite-oeffnen' ).count(), 'U13: Knopf Seite öffnen' );
	const kopie = page.locator( '.ffwb-kopieren' ).first();
	if ( await kopie.count() ) {
		await ctx.grantPermissions( [ 'clipboard-read', 'clipboard-write' ] );
		await kopie.click();
		await warte( 300 );
		pruef( ( await page.locator( '.ffwb-kopiert' ).first().textContent() || '' ).trim().length > 0, 'U13: Kopierknopf meldet sich' );
	} else {
		pruef( false, 'U13: Kopierknopf vorhanden' );
	}
	// Einstellungen mit Fehler speichern: bleibt im Formular mit Hinweis.
	await page.goto( BASIS + '/wp-admin/admin.php?page=ffwb&tab=einstellungen' );
	await page.fill( '#ffwb-farbe-haupt', 'rot' );
	await page.fill( '#ffwb-impressum', 'javascript:alert(1)' );
	await page.click( '#ffwb-speichern' );
	await page.waitForLoadState();
	pruef( page.url().includes( 'ffwb_meldung=fehler' ), 'Speichern mit Fehler abgewiesen' );
	pruef( 'rot' === await page.inputValue( '#ffwb-farbe-haupt' ), 'Fehleingabe bleibt im Feld' );
	pruef( 1 === await page.locator( '#ffwb-farbe-haupt-fehler' ).count() && 1 === await page.locator( '#ffwb-impressum-fehler' ).count(), 'Hinweis je Feld' );
	await page.goto( BASIS + '/wp-admin/admin.php?page=ffwb&tab=einstellungen' );
	pruef( '#103F46' === ( await page.inputValue( '#ffwb-farbe-haupt' ) ).toUpperCase(), 'Gespeicherter Wert unverändert' );
	// CSV-Export.
	await page.goto( BASIS + '/wp-admin/admin.php?page=ffwb&tab=eintraege' );
	const [ dl ] = await Promise.all( [ page.waitForEvent( 'download' ), page.click( '#ffwb-export' ) ] );
	const csv = fs.readFileSync( await dl.path(), 'utf8' );
	pruef( csv.includes( 'js-' + stempel ) && csv.includes( 'nojs-' + stempel ), 'CSV enthält beide Einträge' );
	// S2: Eintrag einzeln löschen (mit Rückfrage).
	page.on( 'dialog', ( d ) => d.accept() );
	await page.goto( BASIS + '/wp-admin/admin.php?page=ffwb&tab=eintraege' );
	const vorher = await page.locator( '.ffwb-eintraege tbody tr' ).count();
	await page.locator( '.ffwb-eintraege tbody tr' ).last().locator( 'form button, form input[type=submit]' ).first().click();
	await page.waitForLoadState();
	pruef( page.url().includes( 'ffwb_meldung=geloescht' ) && await page.locator( '.ffwb-eintraege tbody tr' ).count() === vorher - 1, 'S2: Eintrag gelöscht mit Meldung', page.url() );
	await ctx.close();
}

await browser.close();
console.log( 'Konsole: ' + ( konsole.length ? '\n  ' + konsole.join( '\n  ' ) : 'sauber' ) );
console.log( 'Browsertests: ' + ok + ' bestanden, ' + fehler + ' fehlgeschlagen.' );
