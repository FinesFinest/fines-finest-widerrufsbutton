// Backend für Laiinnen: fertige Links, Fehlermeldungen zur Angebotsliste, Hinweise (nur lokale Testseite).
// Aufruf: node tests/browser-backend.mjs <basis-url> <cookie-json-datei> <playwright-ordner>
// Vorher: wp eval-file tests/browser-vorbereiten.php eigen <cookie-datei>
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
		console.log( 'FEHLER: ' + name + ( info ? ' (' + String( info ).slice( 0, 300 ) + ')' : '' ) );
	}
}
const TAB = BASIS + '/wp-admin/admin.php?page=ffwb&tab=einstellungen';
const FELD = 'textarea[name="ffwb[angebote]"]';
const KASTEN = '.ffwb-angebote-links';

const browser = await chromium.launch();
const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 }, locale: 'de-DE' } );
await ctx.grantPermissions( [ 'clipboard-read', 'clipboard-write' ], { origin: BASIS } );
await ctx.addCookies( JSON.parse( fs.readFileSync( COOKIEDATEI, 'utf8' ) ) );
const page = await ctx.newPage();
page.on( 'pageerror', ( e ) => konsole.push( e.message ) );
page.on( 'console', ( m ) => 'error' === m.type() && konsole.push( m.text() ) );
async function speichern( text ) {
	await page.fill( FELD, text );
	await Promise.all( [ page.waitForNavigation(), page.locator( '.ffwb-einstellungen [type=submit]' ).last().click() ] );
}

// Vor dem Speichern: Erklärung statt Links, Beispiel im leeren Feld.
await page.goto( TAB );
pruef( /Speichere die Liste, dann stehen hier die fertigen Links|Save the list/.test( await page.locator( KASTEN ).innerText() ), 'Ohne Liste: Hinweis aufs Speichern' );
const muster = ( await page.getAttribute( FELD, 'placeholder' ) ) || '';
pruef( 2 === muster.split( '\n' ).length, 'Platzhalter mit zwei Zeilen', muster );

// Nur Namen eintragen, Links erscheinen und führen zur Auswahl.
await speichern( 'Yoga ♥ Frauen\nYoga 🧘\nKurs² intensiv\nfrühling | Kurs' );
const roh = await page.inputValue( FELD );
pruef( 4 === roh.trim().split( '\n' ).length && roh.split( '\n' ).every( ( z ) => /^[A-Za-z0-9][A-Za-z0-9_-]* \| ./.test( z ) ), 'Namen mit Sonderzeichen lassen sich speichern', roh );
const felder = page.locator( KASTEN + ' input[readonly]' );
pruef( 4 === await felder.count(), 'Vier fertige Links', String( await felder.count() ) );
const links = await felder.evaluateAll( ( l ) => l.map( ( x ) => x.value ) );
const besuch = await ( await browser.newContext() ).newPage();
for ( const [ i, l ] of links.entries() ) {
	await besuch.goto( l );
	const name = await besuch.locator( 'select[name="ffwb_wahl"] option:checked' ).textContent();
	pruef( roh.split( '\n' )[ i ].endsWith( '| ' + name.trim() ), 'Link wählt das Angebot vor: ' + l, name );
}

// Kopieren mit der Tastatur, mit Ansage.
const knopf = page.locator( KASTEN + ' .ffwb-kopieren' ).nth( 1 );
pruef( ( await knopf.getAttribute( 'aria-label' ) ).includes( 'Yoga 🧘' ), 'Knopf nennt das Angebot' );
await knopf.focus();
await page.keyboard.press( 'Enter' );
await page.waitForTimeout( 300 );
pruef( links[ 1 ] === await page.evaluate( () => navigator.clipboard.readText() ), 'Link in der Zwischenablage' );
const ansage = page.locator( KASTEN + ' li' ).nth( 1 ).locator( '[role=status]' );
pruef( '' !== ( await ansage.innerText() ).trim(), 'Ansage nach dem Kopieren' );
pruef( '' === ( await page.locator( KASTEN + ' li' ).nth( 0 ).locator( '[role=status]' ).innerText() ).trim(), 'Ansage nur am eigenen Knopf' );

for ( const breite of [ 390, 1280 ] ) {
	await page.setViewportSize( { width: breite, height: 900 } );
	pruef( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'Kein Querscrollen bei ' + breite );
	const r = await new AxeBuilder( { page } ).include( '.ffwb-einstellungen' ).withTags( [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ] ).analyze();
	pruef( 0 === r.violations.length, 'axe bei ' + breite, r.violations.map( ( v ) => v.id + ' ' + v.nodes[ 0 ].target ).join( ', ' ) );
}

// Alle Fehler auf einmal, rot, mit Sprung ins Feld. Die Eingabe bleibt stehen.
const falsch = 'abc | Eins\nABC | Zwei\nd |\nEins';
await speichern( falsch );
pruef( falsch === ( await page.inputValue( FELD ) ).replace( /\r/g, '' ).trim(), 'Eingabe bleibt nach dem Fehler stehen', await page.inputValue( FELD ) );
pruef( 'true' === await page.getAttribute( FELD, 'aria-invalid' ), 'aria-invalid gesetzt' );
const text = await page.locator( '#' + ( await page.getAttribute( FELD, 'aria-describedby' ) ).split( ' ' ).join( ', #' ) ).allInnerTexts().then( ( t ) => t.join( '\n' ) );
pruef( [ 2, 3, 4 ].every( ( n ) => new RegExp( '(Zeile|Line) ' + n + ':' ).test( text ) ), 'Alle fehlerhaften Zeilen genannt, mit dem Feld verbunden', text );
await page.waitForTimeout( 300 );
const lage = await page.evaluate( ( f ) => {
	const e = document.querySelector( f );
	const r = e.getBoundingClientRect();
	const [ rot, g, b ] = getComputedStyle( e ).borderTopColor.match( /\d+/g ).map( Number );
	return { fokus: document.activeElement === e, sicht: r.top >= 32 && r.top < innerHeight, rot: rot > 150 && g < 90 && b < 90 };
}, FELD );
pruef( lage.fokus && lage.sicht && lage.rot, 'Sprung zum Feld, Feld rot', JSON.stringify( lage ) );
await page.goto( TAB );
pruef( ( await page.inputValue( FELD ) ).includes( 'Yoga' ), 'Alte Liste bleibt gespeichert' );

// Weggefallene Zeichen werden gemeldet.
await speichern( 'Kurs <A>\nCoaching' );
pruef( /spitze Klammern|removed characters/i.test( await page.locator( '.wrap' ).innerText() ), 'Hinweis auf weggefallene Zeichen' );

// Einrichtung: Weg zum eigenen Link und zu den Angeboten.
await page.goto( BASIS + '/wp-admin/admin.php?page=ffwb' );
const ein = await page.locator( '.wrap' ).innerText();
pruef( ein.includes( '#ffwb-widerruf' ) && /Den Link selbst in die Fußzeile setzen|Place the link in the footer yourself/.test( ein ), 'Einrichtung erklärt den eigenen Link' );
pruef( /Angebote eintragen|Enter offers/.test( ein ), 'Einrichtung nennt die Angebote' );

await browser.close();
console.log( 'Konsole: ' + ( konsole.length ? konsole.join( ' | ' ) : 'sauber' ) );
console.log( 'Browsertests Backend: ' + ok + ' bestanden, ' + fehler + ' fehlgeschlagen.' );
