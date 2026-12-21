// Browsertest für den Fluent-Weg (zwei Schritte im Fluent-Formular). Nur lokale Testseite.
// Aufruf: node tests/browser-fluent.mjs <basis-url> <playwright-ordner>
import { createRequire } from 'module';

const [ , , BASIS, PWDIR ] = process.argv;
const require = createRequire( PWDIR + '/package.json' );
const { chromium } = require( 'playwright' );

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
const stempel = Date.now().toString( 36 );
const browser = await chromium.launch();
const page = await browser.newPage( { viewport: { width: 390, height: 900 } } );
page.on( 'console', ( m ) => {
	if ( 'error' === m.type() ) {
		konsole.push( m.text() );
	}
} );
page.on( 'pageerror', ( e ) => konsole.push( 'pageerror: ' + e.message ) );

await page.goto( BASIS + '/?pagename=vertrag-widerrufen' );
const form = page.locator( 'form.frm-fluent-form' );
pruef( 1 === await form.count(), 'Fluent-Formular auf der Seite' );
pruef( '1' === await form.getAttribute( 'data-ffw' ), 'Zwei-Schritte-Skript aktiv' );
pruef( ! await page.locator( '.ffw-pruefen' ).isVisible(), 'Zusammenfassung zuerst verborgen' );
pruef( ! await page.locator( '.ff_submit_btn_wrapper' ).isVisible(), 'Absenden zuerst verborgen' );
await page.click( '.ffw-weiter' );
pruef( 4 === await page.locator( 'form [aria-invalid="true"]' ).count(), 'Fluent: alle Pflichtfehler' );
await page.fill( '[name="names[first_name]"]', 'Flu' );
await page.fill( '[name="names[last_name]"]', 'Ent' );
await page.fill( '[name="email"]', 'fluent-' + stempel + '@beispiel-kundin.example' );
await page.fill( '[name="vertrag"]', 'Kurs Herbst' );
await page.click( '.ffw-weiter' );
pruef( await page.locator( '.ffw-pruefen' ).isVisible(), 'Fluent: Schritt 2' );
pruef( 'Flu Ent' === ( await page.textContent( '[data-ffw="name"]' ) ).trim(), 'Fluent: Zusammenfassung' );
await page.goBack();
await page.waitForTimeout( 300 );
pruef( await page.locator( '[name="vertrag"]' ).isVisible(), 'Fluent: Zurück-Geste' );
await page.click( '.ffw-weiter' );
const sw = await page.evaluate( () => [ document.documentElement.scrollWidth, document.documentElement.clientWidth ] );
pruef( sw[ 0 ] <= sw[ 1 ], 'Fluent: kein waagrechtes Scrollen bei 390', sw.join( '>' ) );
await page.waitForTimeout( 3000 );
await page.click( '.ff_submit_btn_wrapper button[type=submit]' );
await page.waitForSelector( '.ffw-danke', { timeout: 15000 } ).catch( () => {} );
const danke = await page.locator( '.ffw-danke' ).count();
pruef( 1 === danke, 'Fluent: Danke-Meldung' );
await browser.close();
console.log( 'Stempel: ' + stempel );
console.log( 'Konsole: ' + ( konsole.length ? konsole.join( ' | ' ) : 'sauber' ) );
console.log( 'Fluent-Browsertests: ' + ok + ' bestanden, ' + fehler + ' fehlgeschlagen.' );
