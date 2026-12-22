// Browsertests für die Vertrags-Auswahl (nur lokale Testseite).
// Aufruf: node tests/browser-angebote.mjs <basis-url> <eigen|fluent> <playwright-ordner>
// Vorher: wp eval-file tests/browser-vorbereiten.php angebote (oder fluent-angebote, fluent-alt)
import { createRequire } from 'module';

const [ , , BASIS, ART, PWDIR ] = process.argv;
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
		if ( 'error' === m.type() ) {
			konsole.push( wo + ': ' + m.text() );
		}
	} );
	page.on( 'pageerror', ( e ) => konsole.push( wo + ': pageerror: ' + e.message ) );
}
const SEITE = BASIS + '/?pagename=vertrag-widerrufen';
const stempel = Date.now().toString( 36 );
const browser = await chromium.launch();
const E = 'eigen' === ART;
const S = E
	? { wahl: 'select[name="ffwb_wahl"]', text: '[name="ffwb_vertrag"]', vor: '[name="ffwb_vorname"]', nach: '[name="ffwb_nachname"]', mail: '[name="ffwb_email"]', weiter: '.ffwb-weiter', zurueck: '.ffwb-zurueck', feld: '[data-ffwb-feld="vertrag"]', ab: '.ffwb-bestaetigen', danke: '#ffwb-danke', form: '.ffwb' }
	: { wahl: '#ffw-vertrag-wahl', text: '[name="vertrag"]', vor: '[name="names[first_name]"]', nach: '[name="names[last_name]"]', mail: '[name="email"]', weiter: '.ffw-weiter', zurueck: '.ffw-zurueck', feld: '[data-ffw="vertrag"], [data-gbw="vertrag"]', ab: '.ff_submit_btn_wrapper button[type=submit]', danke: '.ffw-danke, .gbw-danke', form: 'form.frm-fluent-form' };

async function ausfuellen( page, mail ) {
	await page.fill( S.vor, 'Erika' );
	await page.fill( S.nach, 'Muster' );
	await page.fill( S.mail, mail );
}
async function axe( page, name ) {
	const r = await new AxeBuilder( { page } ).include( S.form ).withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] ).analyze();
	pruef( 0 === r.violations.length, 'axe ' + name, r.violations.map( ( v ) => v.id + ':' + v.nodes.map( ( n ) => n.target.join( ' ' ) ).join( ',' ) ).join( ' | ' ) );
}

// ---------------------------------------------------------------- Mit JavaScript
{
	const ctx = await browser.newContext( { viewport: { width: 360, height: 900 } } );
	const page = await ctx.newPage();
	beobachten( page, 'js' );
	await page.goto( SEITE );
	pruef( 1 === await page.locator( S.wahl ).count(), 'Auswahl vorhanden' );
	pruef( 5 === await page.locator( S.wahl + ' option' ).count(), 'Drei Angebote, Leereintrag und Anderes' );
	pruef( ! await page.locator( S.text ).isVisible(), 'Freitext zuerst verborgen' );
	for ( const w of [ 360, 390, 768, 1280 ] ) {
		await page.setViewportSize( { width: w, height: 900 } );
		const r = await page.evaluate( () => [ document.documentElement.scrollWidth, document.documentElement.clientWidth ] );
		pruef( r[ 0 ] <= r[ 1 ], 'Kein waagrechtes Scrollen bei ' + w, r.join( '>' ) );
	}
	await page.setViewportSize( { width: 390, height: 900 } );
	pruef( ( await page.locator( S.wahl ).boundingBox() ).height >= 44, 'Auswahl mindestens 44 px hoch' );
	await axe( page, 'Auswahl' );

	await page.click( S.weiter );
	pruef( 'true' === await page.getAttribute( S.wahl, 'aria-invalid' ), 'Ohne Auswahl: Fehler an der Auswahl' );
	await axe( page, 'Fehler' );
	await page.selectOption( S.wahl, '_anderes' );
	pruef( await page.locator( S.text ).isVisible(), 'Anderes öffnet das Freitextfeld' );
	pruef( 'true' !== await page.getAttribute( S.wahl, 'aria-invalid' ), 'Fehler verschwindet bei Auswahl' );
	await ausfuellen( page, 'wahl-' + stempel + '@beispiel-kundin.example' );
	await page.click( S.weiter );
	pruef( 'true' === await page.getAttribute( S.text, 'aria-invalid' ), 'Anderes ohne Text: Fehler am Freitext' );
	await axe( page, 'Anderes' );
	await page.fill( S.text, 'Rechnung 17' );
	await page.click( S.weiter );
	pruef( 'Rechnung 17' === ( await page.textContent( S.feld ) ).trim(), 'Zusammenfassung zeigt den Freitext' );
	await page.goBack();
	await page.waitForTimeout( 300 );
	await page.selectOption( S.wahl, 'Beratung' );
	pruef( ! await page.locator( S.text ).isVisible(), 'Freitext wieder verborgen' );
	await page.click( S.weiter );
	pruef( 'Beratung: Paket 3.0' === ( await page.textContent( S.feld ) ).trim(), 'Zusammenfassung zeigt den Namen', await page.textContent( S.feld ) );
	await page.waitForTimeout( 3200 );
	const anfrage = page.waitForRequest( ( r ) => 'POST' === r.method() && /widerruf|admin-ajax/.test( r.url() ) );
	await page.click( S.ab );
	const post = decodeURIComponent( ( ( await anfrage ).postData() || '' ).replace( /\+/g, ' ' ) );
	const klar = decodeURIComponent( post );
	pruef( klar.includes( 'Beratung: Paket 3.0' ) && ! klar.includes( 'Rechnung 17' ), 'Gesendet wird der Name, nicht der alte Freitext' );
	await page.waitForSelector( S.danke, { timeout: 15000 } ).catch( () => {} );
	pruef( 1 === await page.locator( S.danke ).count(), 'Danke-Meldung' );
	await ctx.close();
}

// ---------------------------------------------------------------- Link mit Vorauswahl
{
	const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	const page = await ctx.newPage();
	beobachten( page, 'link' );
	page.on( 'dialog', ( d ) => {
		pruef( false, 'Kein Skript aus der Adresse' );
		d.dismiss();
	} );
	for ( const k of [ 'Fruehling', 'fruehling' ] ) {
		await page.goto( SEITE + '&vertrag=' + k );
		pruef( 'Fruehling' === await page.inputValue( S.wahl ), 'Link wählt vor: ' + k );
	}
	await ausfuellen( page, 'link-' + stempel + '@beispiel-kundin.example' );
	await page.click( S.weiter );
	pruef( 'Kurs Frühling #Start' === ( await page.textContent( S.feld ) ).trim(), 'Vorauswahl kommt in der Zusammenfassung an' );
	for ( const k of [ 'gibtsnicht', '_anderes', encodeURIComponent( '"><img src=x onerror=alert(1)>' ), '%E0%A4%A', '' ] ) {
		await page.goto( SEITE + '&vertrag=' + k );
		pruef( '' === await page.inputValue( S.wahl ), 'Unbekannte Kennung wählt nichts: ' + k );
		pruef( 0 === await page.locator( S.form + ' img[src="x"]' ).count(), 'Unbekannte Kennung wird nicht ausgegeben: ' + k );
	}
	// Seite mit fremder Vorauswahl aus einem Cache: Ohne Kennung in der Adresse gilt sie nicht.
	if ( E ) {
		const fremd = await ( await ctx.request.get( SEITE + '&vertrag=Fruehling' ) ).text();
		await page.route( SEITE, ( r ) => r.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: fremd } ) );
		await page.goto( SEITE );
		pruef( '' === await page.inputValue( S.wahl ), 'Fremde Vorauswahl aus dem Cache wird zurückgesetzt' );
		await page.unroute( SEITE );
		const neutral = await ( await ctx.request.get( SEITE ) ).text();
		await page.route( SEITE + '&vertrag=Beratung', ( r ) => r.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: neutral } ) );
		await page.goto( SEITE + '&vertrag=Beratung' );
		pruef( 'Beratung' === await page.inputValue( S.wahl ), 'Vorauswahl klappt auch mit einer Seite aus dem Cache' );
	}
	await ctx.close();
}

// ---------------------------------------------------------------- Ohne JavaScript und Rückfall
if ( E ) {
	const ctx = await browser.newContext( { javaScriptEnabled: false, viewport: { width: 390, height: 900 } } );
	const page = await ctx.newPage();
	await page.goto( SEITE + '&vertrag=Lang' );
	pruef( await page.locator( S.text ).isVisible() && 'Lang' === await page.inputValue( S.wahl ), 'Ohne JS: beide Felder sichtbar, Link wählt vor' );
	await page.selectOption( S.wahl, 'Fruehling' );
	await ausfuellen( page, 'wahlnojs-' + stempel + '@beispiel-kundin.example' );
	await page.fill( S.text, 'nur Teil 2' );
	await page.click( S.weiter );
	pruef( 'Kurs Frühling #Start: nur Teil 2' === ( await page.textContent( S.feld ) ).trim(), 'Ohne JS: Auswahl und Text zusammen', await page.textContent( S.feld ) );
	await page.click( 'button[value="zurueck"]' );
	pruef( 'Fruehling' === await page.inputValue( S.wahl ) && 'nur Teil 2' === await page.inputValue( S.text ), 'Ohne JS: Zurück stellt beides her' );
	await page.click( S.weiter );
	await page.waitForTimeout( 3200 );
	await page.click( 'button[value="2"]' );
	await page.waitForSelector( S.danke );
	pruef( ( await page.textContent( S.danke ) ).includes( 'wahlnojs-' + stempel ), 'Ohne JS: Danke' );
	await ctx.close();

	// Schnittstelle gesperrt: Das Formular schickt sich selbst ab, mit dem Namen.
	const c2 = await browser.newContext();
	const p2 = await c2.newPage();
	await p2.route( /wp-json|rest_route=/, ( r ) => r.fulfill( { status: 403, contentType: 'application/json', body: '{}' } ) );
	await p2.goto( SEITE );
	await ausfuellen( p2, 'wahlrest-' + stempel + '@beispiel-kundin.example' );
	await p2.selectOption( S.wahl, 'Beratung' );
	await p2.click( S.weiter );
	await p2.waitForTimeout( 3200 );
	const anfrage = p2.waitForRequest( ( r ) => 'POST' === r.method() && r.url().includes( 'admin-post' ) );
	await p2.click( S.ab );
	const daten = decodeURIComponent( ( ( await anfrage ).postData() || '' ).replace( /\+/g, ' ' ) );
	pruef( daten.includes( 'ffwb_vertrag=Beratung: Paket 3.0' ), 'Rückfall ohne REST schickt den Namen' );
	await p2.waitForSelector( S.danke, { timeout: 15000 } );
	pruef( ( await p2.textContent( S.danke ) ).includes( 'wahlrest-' + stempel ), 'Rückfall ohne REST: Danke' );
	await c2.close();
} else {
	const ctx = await browser.newContext( { javaScriptEnabled: false } );
	const page = await ctx.newPage();
	await page.goto( SEITE );
	pruef( await page.locator( S.text ).isVisible(), 'Fluent ohne JS: Textfeld bleibt' );
	await ctx.close();
}

await browser.close();
console.log( 'Stempel: ' + stempel );
console.log( 'Konsole: ' + ( konsole.length ? konsole.join( ' | ' ) : 'sauber' ) );
console.log( 'Browsertests Auswahl (' + ART + '): ' + ok + ' bestanden, ' + fehler + ' fehlgeschlagen.' );
