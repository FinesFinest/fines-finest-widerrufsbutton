// Funde aus der Prüfrunde zu 1.1.0 im Browser (nur lokale Testseite). Jeder Punkt war vor der Reparatur rot.
// Aufruf: node tests/browser-pruefrunde.mjs <basis-url> <eigen|fluent> <playwright-ordner>
// Vorher: wp eval-file tests/browser-vorbereiten.php angebote (oder fluent-angebote)
import { createRequire } from 'module';

const [ , , BASIS, ART, PWDIR ] = process.argv;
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
const SEITE = BASIS + '/?pagename=vertrag-widerrufen';
const stempel = Date.now().toString( 36 );
const E = 'eigen' === ART;
const S = E
	? { wahl: 'select[name="ffwb_wahl"]', text: '[name="ffwb_vertrag"]', vor: '[name="ffwb_vorname"]', nach: '[name="ffwb_nachname"]', mail: '[name="ffwb_email"]', weiter: '.ffwb-weiter', ab: '.ffwb-bestaetigen', kasten: '.ffwb-fehlerkasten', danke: '#ffwb-danke' }
	: { wahl: '#ffw-vertrag-wahl', text: '[name="vertrag"]', vor: '[name="names[first_name]"]', nach: '[name="names[last_name]"]', mail: '[name="email"]', weiter: '.ffw-weiter', ab: '.ff_submit_btn_wrapper button[type=submit]', kasten: '.ffw-fehlschlag', danke: '.ffw-danke' };
const ZIEL = E ? /ffwb\/v1|fines-finest-widerrufsbutton\/v1|widerruf($|\?)/ : /admin-ajax\.php/;
const UNKLAR = 'Wir konnten nicht prüfen, ob dein Widerruf angekommen ist. Sieh in dein Postfach';
const SICHER = 'Dein Widerruf ist noch nicht angekommen';
const browser = await chromium.launch();

async function seite( opt = {} ) {
	const ctx = await browser.newContext( { viewport: { width: 1000, height: 900 }, ...opt } );
	const page = await ctx.newPage();
	page.on( 'pageerror', ( e ) => konsole.push( e.message ) );
	return page;
}
async function ausfuellen( page, mail ) {
	await page.fill( S.vor, 'Erika' );
	await page.fill( S.nach, 'Muster' );
	await page.fill( S.mail, mail );
}
const wahl = ( page ) => page.inputValue( S.wahl );

// ---------------------------------------------------------------- A2. Vorauswahl aus einem Cache ohne Query-String
{
	const page = await seite();
	const holen = async ( k ) => ( await page.context().request.get( SEITE + ( k ? '&vertrag=' + k : '' ) ) ).text();
	const fruehling = await holen( 'Fruehling' );
	const neutral = await holen( '' );
	// Der Cache liefert immer dieselbe Fassung, egal was in der Adresse steht.
	let cache = fruehling;
	await page.route( ( u ) => u.href.startsWith( SEITE ), ( r ) => r.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: cache } ) );
	for ( const [ k, soll ] of [ [ 'Beratung', 'Beratung' ], [ 'beratung', 'Beratung' ], [ 'gibtsnicht', '' ], [ '_anderes', '' ], [ 'Fruehling', 'Fruehling' ], [ '', '' ] ] ) {
		await page.goto( SEITE + '&vertrag=' + k );
		pruef( soll === await wahl( page ), 'A2 Cache mit fremder Vorauswahl, Link ' + ( k || 'leer' ), await wahl( page ) );
	}
	// Eigene Wahl der Person bleibt: neu laden, weggehen und zurück. Auch die Wahl, die der Cache vorgibt.
	for ( const [ name, fassung ] of [ [ 'fremd', fruehling ], [ 'neutral', neutral ] ] ) {
		cache = fassung;
		for ( const eigen of [ 'Fruehling', 'Lang' ] ) {
			await page.goto( SEITE + '&vertrag=Beratung&x=' + name + eigen );
			pruef( 'Beratung' === await wahl( page ), 'A2 Start ' + name + ' ' + eigen, await wahl( page ) );
			await page.selectOption( S.wahl, eigen );
			await page.reload();
			await page.waitForTimeout( 200 );
			pruef( eigen === await wahl( page ), 'A2 eigene Wahl nach Neuladen, ' + name + ' ' + eigen, await wahl( page ) );
			await page.goto( BASIS + '/?weg=1' );
			await page.goBack();
			await page.waitForTimeout( 300 );
			pruef( eigen === await wahl( page ), 'A2 eigene Wahl nach Browser-Zurück, ' + name + ' ' + eigen, await wahl( page ) );
		}
	}
	// Auch nach Schritt 2, weg und zurück.
	cache = fruehling;
	await page.goto( SEITE + '&vertrag=Beratung&x=schritt2' );
	await page.selectOption( S.wahl, 'Fruehling' );
	await ausfuellen( page, 'a2@beispiel-kundin.example' );
	await page.click( S.weiter );
	await page.goto( BASIS + '/?weg=2' );
	await page.goBack();
	await page.waitForTimeout( 300 );
	pruef( 'Fruehling' === await wahl( page ), 'A2 eigene Wahl nach Schritt 2 und Zurück', await wahl( page ) );
	await page.context().close();
}

// ---------------------------------------------------------------- A3. Keine oder unlesbare Antwort
{
	const faelle = [
		[ 'Netz weg, Server hat gespeichert', async ( r ) => {
			await r.fetch();
			await r.abort();
		}, true ],
		[ 'Netz sofort weg', ( r ) => r.abort(), true ],
		[ 'Fehler 500 ohne lesbare Antwort', ( r ) => r.fulfill( { status: 500, contentType: 'text/html', body: '<h1>Kritischer Fehler</h1>' } ), true ],
		// Nur beim eigenen Formular: Das Skript von Fluent Forms verschluckt sich an dieser Antwort.
		...( E ? [ [ 'Fehler 500 als JSON', ( r ) => r.fulfill( { status: 500, contentType: 'application/json', body: '{"code":"internal_server_error","message":"x","data":{"status":500}}' } ), true ] ] : [] ),
		E
			? [ 'Server lehnt sicher ab', ( r ) => r.fulfill( { status: 400, contentType: 'application/json', body: '{"ok":false,"fehler":[]}' } ), false ]
			: [ 'Server lehnt sicher ab', ( r ) => r.fulfill( { status: 422, contentType: 'application/json', body: '{"errors":{"email":{"email":"Ungültig"}}}' } ), false ],
	];
	let nr = 0;
	for ( const [ name, antwort, unklar ] of faelle ) {
		nr++;
		const page = await seite();
		await page.goto( SEITE );
		await ausfuellen( page, 'a3-' + nr + '-' + stempel + '@beispiel-kundin.example' );
		await page.selectOption( S.wahl, 'Beratung' );
		await page.click( S.weiter );
		await page.waitForTimeout( 3200 );
		await page.route( ( u ) => ZIEL.test( u.href ), ( r ) => 'POST' === r.request().method() ? antwort( r ) : r.continue() );
		await page.click( S.ab );
		await page.waitForFunction( ( k ) => {
			const el = document.querySelector( k );
			return el && el.offsetParent && el.textContent.trim();
		}, S.kasten, { timeout: 15000 } ).catch( () => {} );
		await page.waitForTimeout( 200 );
		const text = await page.textContent( S.kasten );
		pruef( text.includes( unklar ? UNKLAR : SICHER ) && ! text.includes( unklar ? SICHER : UNKLAR ), 'A3 ' + name, text );
		pruef( text.includes( 'kontakt@test-widerruf.example' ), 'A3 Postfach steht dabei: ' + name );
		if ( unklar ) {
			pruef( await page.locator( S.ab ).isVisible() && await page.locator( S.ab ).isEnabled(), 'A3 Knopf „Widerruf bestätigen“ steht bereit: ' + name );
		}
		if ( nr <= 2 ) {
			// Noch einmal klicken führt zum Ziel, auch gleich nach der Meldung.
			await page.unrouteAll( { behavior: 'ignoreErrors' } );
			await page.click( S.ab, { timeout: 5000 } ).catch( () => {} );
			await page.waitForSelector( S.danke, { timeout: 15000 } ).catch( () => {} );
			pruef( 1 === await page.locator( S.danke ).count(), 'A3 zweiter Klick: Danke-Meldung, ' + name );
			pruef( 0 === await page.locator( S.kasten ).filter( { visible: true } ).count(), 'A3 zweiter Klick: Fehlermeldung ist weg, ' + name );
		}
		await page.context().close();
	}
	if ( E ) {
		// Alte Fehlermarke in der Adresse behauptet nach dem Erfolg nichts Falsches mehr.
		const page = await seite();
		await page.goto( SEITE + '&ffwb_fehler=1' );
		await ausfuellen( page, 'a3-marke-' + stempel + '@beispiel-kundin.example' );
		await page.selectOption( S.wahl, 'Beratung' );
		await page.click( S.weiter );
		await page.waitForTimeout( 3200 );
		await page.click( S.ab );
		await page.waitForSelector( S.danke, { timeout: 15000 } );
		pruef( ! page.url().includes( 'ffwb_fehler' ), 'A3 Fehlermarke ist nach dem Erfolg weg', page.url() );
		await page.context().close();
	}
}

// ---------------------------------------------------------------- A8. Sichtbares Label am Freitext
{
	const page = await seite();
	await page.goto( SEITE );
	const label = page.locator( 'label', { hasText: 'Vertrag in deinen Worten' } );
	pruef( 1 === await label.count() && ! await label.isVisible(), 'A8 Label zuerst verborgen' );
	await page.selectOption( S.wahl, '_anderes' );
	pruef( 1 === await label.count() && await label.isVisible(), 'A8 Label sichtbar bei „Anderes“' );
	pruef( await label.count() > 0 && await label.getAttribute( 'for' ) === await page.getAttribute( S.text, 'id' ), 'A8 Label gehört zum Feld' );
	pruef( 1 === await page.getByLabel( 'Vertrag in deinen Worten' ).count(), 'A8 Name für Screenreader' );
	await page.selectOption( S.wahl, 'Beratung' );
	pruef( ! await label.isVisible().catch( () => true ), 'A8 Label wieder verborgen' );
	pruef( 'Anderes oder ich weiß es nicht' === await page.locator( S.wahl + ' option[value="_anderes"]' ).textContent(), 'A7 Text der Option' );
	await page.context().close();
}

// ---------------------------------------------------------------- A9. Dunkles Theme mit weißer Schrift
if ( E ) {
	const page = await seite();
	await page.goto( SEITE );
	// „Nur Aufbau“: ohne die Farben des Plugins, das Theme gibt Weiß auf Dunkel vor.
	await page.evaluate( () => {
		document.querySelectorAll( 'link[href*="ffwb-farben"]' ).forEach( ( l ) => l.remove() );
		document.querySelector( '.ffwb' ).removeAttribute( 'style' );
	} );
	await page.addStyleTag( { content: 'body{background:#111;color:#fff}' } );
	await page.selectOption( S.wahl, '_anderes' );
	const farben = await page.evaluate( ( auswahl ) => auswahl.map( ( s ) => {
		const c = getComputedStyle( document.querySelector( s ) );
		const hell = ( f ) => {
			const [ r, g, b ] = f.match( /[\d.]+/g ).map( ( x ) => {
				x = x / 255;
				return x <= 0.03928 ? x / 12.92 : ( ( x + 0.055 ) / 1.055 ) ** 2.4;
			} );
			return 0.2126 * r + 0.7152 * g + 0.0722 * b;
		};
		const [ a, b ] = [ hell( c.color ), hell( c.backgroundColor ) ].sort( ( x, y ) => y - x );
		return [ s, ( a + 0.05 ) / ( b + 0.05 ) ];
	} ), [ S.vor, S.text, S.wahl, S.wahl + ' option' ] );
	for ( const [ s, k ] of farben ) {
		pruef( k >= 4.5, 'A9 Kontrast im dunklen Theme: ' + s, k.toFixed( 1 ) );
	}
	await page.context().close();
}

await browser.close();
console.log( 'Konsole: ' + ( konsole.length ? konsole.join( ' | ' ) : 'sauber' ) );
console.log( 'Browsertests Prüfrunde (' + ART + '): ' + ok + ' bestanden, ' + fehler + ' fehlgeschlagen.' );
