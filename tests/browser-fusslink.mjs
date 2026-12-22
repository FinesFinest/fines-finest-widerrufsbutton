// Browsertests für den Link „Vertrag widerrufen“: automatisch, Shortcode, Block, Menüpunkt (nur lokale Testseite).
// Aufruf: node tests/browser-fusslink.mjs <basis-url> <cookie-json-datei> <playwright-ordner>
// Vorher: wp eval-file tests/browser-vorbereiten.php fuss <cookie-json-datei>, tests/mu-test-fuss.php als mu-plugin.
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
const browser = await chromium.launch();
const url = ( fall ) => BASIS + '/?ffwb_fuss_test=' + fall;
const LINK = 'a:has-text("Vertrag widerrufen")';
async function zahl( page, wo = '' ) {
	return page.locator( ( wo ? wo + ' ' : '' ) + LINK ).filter( { visible: true } ).count();
}

const FUSS = [ 'standard', 'oxygen', 'shortcode', 'oxygen-shortcode', 'block', 'navigation', 'menue', 'menue-seite', 'fussmenue-fremd', 'doppelt', 'versteckt', 'verworfen' ];

// ---------------------------------------------------------------- Mit JavaScript: immer genau ein Link, in der Fußzeile
for ( const breite of [ 390, 1280 ] ) {
	const ctx = await browser.newContext( { viewport: { width: breite, height: 800 } } );
	const page = await ctx.newPage();
	page.on( 'console', ( m ) => 'error' === m.type() && ! /favicon|404/.test( m.text() ) && konsole.push( m.text() ) );
	page.on( 'pageerror', ( e ) => konsole.push( e.message ) );
	for ( const fall of FUSS ) {
		await page.goto( url( fall ) );
		const n = await zahl( page );
		const f = await zahl( page, 'footer' ) + await zahl( page, '#div_block-328-20' );
		pruef( 1 === n && 1 === f, fall + ' bei ' + breite + ': genau ein Link in der Fußzeile', n + '/' + f );
		const href = await page.locator( LINK ).filter( { visible: true } ).first().getAttribute( 'href' );
		pruef( /vertrag-widerrufen/.test( href || '' ), fall + ' bei ' + breite + ': führt zur Seite', href );
		const h = ( await page.locator( LINK ).filter( { visible: true } ).first().boundingBox() ).height;
		pruef( [ 'navigation', 'menue', 'menue-seite', 'fussmenue-fremd' ].includes( fall ) || h >= 44, fall + ' bei ' + breite + ': Tippfläche', String( h ) );
		const sw = await page.evaluate( () => [ document.documentElement.scrollWidth, document.documentElement.clientWidth ] );
		pruef( sw[ 0 ] <= sw[ 1 ], fall + ' bei ' + breite + ': kein waagrechtes Scrollen', sw.join( '>' ) );
	}
	await page.goto( url( 'hauptmenue' ) );
	pruef( 1 === await zahl( page, 'header' ) && 1 === await zahl( page, 'footer' ), 'Hauptmenü: Der Link in der Fußzeile bleibt bei ' + breite );
	await page.goto( url( 'handy' ) );
	pruef( 1 === await zahl( page ), 'Am Handy ausgeblendeter Link: genau einer bei ' + breite, String( await zahl( page ) ) );
	await page.goto( url( 'shortcode' ) );
	const r = await new AxeBuilder( { page } ).include( 'footer a.ffwb-link' ).analyze();
	pruef( 0 === r.violations.length, 'axe Link bei ' + breite, r.violations.map( ( v ) => v.id ).join( ',' ) );
	await ctx.close();
}

// ---------------------------------------------------------------- Ohne JavaScript: nie null, selbst gesetzt nur einer
{
	const ctx = await browser.newContext( { javaScriptEnabled: false } );
	const page = await ctx.newPage();
	for ( const fall of [ 'standard', 'oxygen', 'shortcode', 'oxygen-shortcode', 'block', 'navigation', 'menue', 'menue-seite' ] ) {
		await page.goto( url( fall ) );
		pruef( 1 === await zahl( page ), 'Ohne JS ' + fall + ': genau ein Link', String( await zahl( page ) ) );
	}
	await ctx.close();
}

// ---------------------------------------------------------------- Backend: Status und Menü-Kasten
{
	const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	await ctx.addCookies( JSON.parse( fs.readFileSync( COOKIEDATEI, 'utf8' ) ) );
	const page = await ctx.newPage();
	page.on( 'pageerror', ( e ) => konsole.push( 'admin: ' + e.message ) );
	await page.goto( BASIS + '/wp-admin/admin.php?page=ffwb&tab=status' );
	// Je nach Theme listet auch das Hauptmenü die Seite auf: gefunden heißt „genau einer“ oder „mehrere“, nie „fehlt“ oder „unklar“.
	const gefunden = async () => {
		const t = await page.locator( '.ffwb-status-fuss_html' ).textContent().catch( () => 'fehlt' );
		return [ /the way visitors get it\. Check|contains \d+ links|so wie Besucher\*innen sie bekommen\. Noch|stehen \d+ Links/.test( t ), t ];
	};
	let g = await gefunden();
	pruef( g[ 0 ], 'Status: Link steht auf der Startseite', g[ 1 ] );
	await page.click( '.ffwb-status-fuss_html a' );
	await page.waitForLoadState();
	g = await gefunden();
	pruef( page.url().includes( 'tab=status' ) && g[ 0 ], 'Status: noch einmal prüfen', g[ 1 ] );

	// Block im Editor einfügbar.
	await page.goto( BASIS + '/wp-admin/post-new.php?post_type=page' );
	await page.waitForFunction( () => window.wp && window.wp.blocks && window.wp.blocks.getBlockType( 'fines-finest/widerrufslink' ), null, { timeout: 30000 } );
	const b = await page.evaluate( () => {
		const t = window.wp.blocks.getBlockType( 'fines-finest/widerrufslink' );
		window.wp.data.dispatch( 'core/block-editor' ).insertBlocks( window.wp.blocks.createBlock( 'fines-finest/widerrufslink' ) );
		return [ t.title, window.wp.blocks.serialize( window.wp.blocks.createBlock( 'fines-finest/widerrufslink' ) ) ];
	} );
	pruef( '<!-- wp:fines-finest/widerrufslink /-->' === b[ 1 ], 'Block im Editor', b.join( ' | ' ) );
	let zeigt = 0;
	for ( let i = 0; i < 20 && ! zeigt; i++ ) {
		await page.waitForTimeout( 500 );
		for ( const f of page.frames() ) {
			zeigt += await f.locator( '[data-type="fines-finest/widerrufslink"]:has-text("Vertrag widerrufen")' ).count().catch( () => 0 );
		}
	}
	pruef( zeigt > 0, 'Block zeigt den Link im Editor' );
	console.log( 'Blocktitel: ' + b[ 0 ] );
	await ctx.close();
}

await browser.close();
console.log( 'Konsole: ' + ( konsole.length ? konsole.join( ' | ' ) : 'sauber' ) );
console.log( 'Browsertests Fußlink: ' + ok + ' bestanden, ' + fehler + ' fehlgeschlagen.' );
