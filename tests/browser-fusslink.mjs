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
// Was eine Person sehen kann: sichtbar für den Browser und nicht neben das Bild geschoben oder zugeklappt.
async function zahl( page, wo = '' ) {
	let n = 0;
	for ( const l of await page.locator( ( wo ? wo + ' ' : '' ) + LINK ).filter( { visible: true } ).all() ) {
		n += await l.evaluate( ( el ) => {
			const r = el.getBoundingClientRect();
			for ( let e = el; e; e = e.parentElement ) {
				const c = getComputedStyle( e );
				if ( '0' === c.opacity || ( 'hidden' === c.overflowY && e.getBoundingClientRect().height < 1 ) ) {
					return 0;
				}
			}
			return r.right > 0 && r.left < innerWidth ? 1 : 0;
		} );
	}
	return n;
}

const FUSS = [ 'standard', 'oxygen', 'shortcode', 'oxygen-shortcode', 'block', 'navigation', 'menue', 'menue-seite', 'fussmenue-fremd', 'fuss-doppelt', 'schiebemenue', 'schiebemenue-fuss', 'zugeklappt', 'versteckt', 'verworfen' ];

// ---------------------------------------------------------------- Mit JavaScript: immer genau ein Link, in der Fußzeile
for ( const breite of [ 390, 1280 ] ) {
	const ctx = await browser.newContext( { viewport: { width: breite, height: 800 } } );
	const page = await ctx.newPage();
	page.on( 'console', ( m ) => 'error' === m.type() && ! /favicon|404/.test( m.text() ) && konsole.push( m.text() ) );
	page.on( 'pageerror', ( e ) => konsole.push( e.message ) );
	for ( const fall of FUSS ) {
		await page.goto( url( fall ) );
		const n = await zahl( page );
		const f = await zahl( page, 'footer' ) + await zahl( page, '#div_block-12-34' );
		pruef( 1 === n && 1 === f, fall + ' bei ' + breite + ': genau ein Link in der Fußzeile', n + '/' + f );
		if ( ! f ) {
			continue;
		}
		const der = page.locator( 'footer ' + LINK + ', #div_block-12-34 ' + LINK ).filter( { visible: true } ).last();
		const href = await der.getAttribute( 'href' );
		pruef( /vertrag-widerrufen/.test( href || '' ), fall + ' bei ' + breite + ': führt zur Seite', href );
		const h = ( await der.boundingBox() ).height;
		pruef( h >= 44, fall + ' bei ' + breite + ': Tippfläche', String( h ) );
		const sw = await page.evaluate( () => [ document.documentElement.scrollWidth, document.documentElement.clientWidth ] );
		pruef( sw[ 0 ] <= sw[ 1 ], fall + ' bei ' + breite + ': kein waagrechtes Scrollen', sw.join( '>' ) );
	}
	await page.goto( url( 'hauptmenue' ) );
	pruef( 1 === await zahl( page, 'header' ) && 1 === await zahl( page, 'footer' ), 'Hauptmenü: Der Link in der Fußzeile bleibt bei ' + breite );
	// Links in Text und Kopf fasst das Skript nie an.
	await page.goto( url( 'text-kopf' ) );
	pruef( 2 === await zahl( page, 'header' ) && 2 === await zahl( page, 'main' ) && 1 === await zahl( page, 'footer' ), 'Text und Kopf: alle Links bleiben, einer in der Fußzeile bei ' + breite, [ await zahl( page, 'header' ), await zahl( page, 'main' ), await zahl( page, 'footer' ) ].join( '/' ) );
	pruef( 0 === await page.locator( 'header a[style*="inline-flex"]:not(.ffwb-link)' ).count(), 'Hauptmenü bekommt keine neue Gestaltung bei ' + breite );
	await page.goto( url( 'doppelt' ) );
	pruef( 1 === await zahl( page, 'main' ) && 1 === await zahl( page, 'footer' ) && 2 === await zahl( page ), 'Link im Text und in der Fußzeile: beide bleiben bei ' + breite );
	await page.goto( url( 'schiebemenue' ) );
	pruef( 'none' !== await page.locator( '.schieber a' ).evaluate( ( el ) => getComputedStyle( el ).display ), 'Handymenü behält seinen Punkt bei ' + breite );
	await page.goto( url( 'einblenden' ) );
	await page.evaluate( () => window.scrollTo( 0, 99999 ) );
	await page.waitForTimeout( 700 );
	pruef( 1 === await zahl( page ) && 1 === await zahl( page, 'footer .spaet' ), 'Beim Scrollen eingeblendete Fußzeile: genau ein Link bei ' + breite, String( await zahl( page ) ) );
	await page.goto( url( 'einblenden-auto' ) );
	await page.evaluate( () => window.scrollTo( 0, 99999 ) );
	await page.waitForTimeout( 700 );
	pruef( 1 === await zahl( page ) && 1 === await zahl( page, 'footer' ), 'Automatischer Link rückt in die eingeblendete Fußzeile bei ' + breite );
	await page.locator( '#ffwb-fuss-link' ).focus();
	await page.evaluate( () => window.dispatchEvent( new Event( 'resize' ) ) );
	await page.waitForTimeout( 400 );
	pruef( 'ffwb-fuss-link' === await page.evaluate( () => document.activeElement.id ), 'Fokus bleibt beim Größenwechsel bei ' + breite );
	await page.goto( url( 'handy' ) );
	pruef( 1 === await zahl( page ), 'Am Handy ausgeblendeter Link: genau einer bei ' + breite, String( await zahl( page ) ) );
	await page.goto( url( 'shortcode' ) );
	const r = await new AxeBuilder( { page } ).include( 'footer a.ffwb-link' ).analyze();
	pruef( 0 === r.violations.length, 'axe Link bei ' + breite, r.violations.map( ( v ) => v.id ).join( ',' ) );
	await ctx.close();
}

// ---------------------------------------------------------------- Auf einer Höhe mit den Links daneben
for ( const breite of [ 390, 1280 ] ) {
	const page = await browser.newPage( { viewport: { width: breite, height: 800 } } );
	for ( const fall of [ 'reihe-oben', 'reihe-mitte', 'reihe-unten', 'reihe-liste', 'reihe-eigen', 'reihe-umbruch', 'reihe-text', 'reihe-menue', 'reihe-untereinander', 'reihe-icons' ] ) {
		await page.goto( url( fall ) );
		await page.waitForTimeout( 400 );
		const m = await page.evaluate( () => {
			const mitte = ( el ) => {
				const b = document.createRange();
				b.selectNodeContents( el );
				const r = b.getBoundingClientRect();
				return ( r.top + r.bottom ) / 2;
			};
			const alle = [ ...document.querySelectorAll( 'footer a' ) ].filter( ( e ) => e.getClientRects().length );
			const der = alle.find( ( e ) => /Vertrag widerrufen/.test( e.textContent ) );
			const k = der.getBoundingClientRect();
			const andere = alle.filter( ( e ) => e !== der );
			const daneben = andere.filter( ( e ) => {
				const r = e.getBoundingClientRect();
				return e.textContent.trim() && r.bottom > k.top + 1 && r.top < k.bottom - 1;
			} );
			return {
				hoehe: k.height,
				reihe: daneben.length,
				luecke: Math.min( 99, ...daneben.map( ( e ) => {
					const r = e.getBoundingClientRect();
					return Math.max( k.left - r.right, r.left - k.right );
				} ) ),
				ab: Math.max( 0, ...daneben.map( ( e ) => Math.abs( mitte( e ) - mitte( der ) ) ) ),
				// Jeder Link muss an seiner Mitte selbst antippbar sein.
				frei: alle.every( ( e ) => {
					const r = e.getBoundingClientRect();
					e.scrollIntoView();
					const q = e.getBoundingClientRect();
					return r.width > 0 && e.contains( document.elementFromPoint( q.left + q.width / 2, q.top + q.height / 2 ) );
				} ),
			};
		} );
		pruef( m.ab <= 1.5, fall + ' bei ' + breite + ': Text auf einer Höhe', JSON.stringify( m ) );
		pruef( m.luecke >= 3, fall + ' bei ' + breite + ': Abstand zum Nachbarn', JSON.stringify( m ) );
		pruef( m.hoehe >= 44 && m.frei, fall + ' bei ' + breite + ': Tippfläche groß, nichts überdeckt', JSON.stringify( m ) );
		pruef( m.reihe > 0 || 'reihe-umbruch' === fall || 390 === breite, fall + ' bei ' + breite + ': Vergleich hatte Nachbarn', JSON.stringify( m ) );
	}
	await page.close();
}

// Drehen oder Fenster ziehen: immer genau einer, auch hin und zurück.
{
	const page = await browser.newPage( { viewport: { width: 1280, height: 800 } } );
	await page.goto( url( 'handy' ) );
	for ( const breite of [ 390, 1280, 390, 1280 ] ) {
		await page.setViewportSize( { width: breite, height: 800 } );
		await page.waitForTimeout( 500 );
		pruef( 1 === await zahl( page ) && 1 === await zahl( page, 'footer' ), 'Nach Größenwechsel auf ' + breite, String( await zahl( page ) ) );
	}
	await page.close();
}

// ---------------------------------------------------------------- Ohne JavaScript: am Seitenende nie null
for ( const breite of [ 390, 1280 ] ) {
	const ctx = await browser.newContext( { javaScriptEnabled: false, viewport: { width: breite, height: 800 } } );
	const page = await ctx.newPage();
	for ( const fall of [ ...FUSS, 'text-kopf', 'hauptmenue', 'doppelt', 'handy' ] ) {
		await page.goto( url( fall ) );
		// Der automatische Link steht dann unter der Fußzeile, deshalb zählt alles nach dem Inhalt.
		const n = await zahl( page ) - await zahl( page, 'main' ) - await zahl( page, 'header' );
		pruef( n >= 1, 'Ohne JS ' + fall + ' bei ' + breite + ': mindestens ein Link', String( n ) );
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
		return [ /the way visitors get it\. Last|so wie Besucher\*innen sie bekommen\. Zuletzt/.test( t ), t ];
	};
	let g = await gefunden();
	pruef( g[ 0 ], 'Status: Link steht auf der Startseite', g[ 1 ] );
	await page.click( '.ffwb-status-fuss_html a' );
	await page.waitForLoadState();
	g = await gefunden();
	pruef( page.url().includes( 'tab=status' ) && g[ 0 ], 'Status: noch einmal prüfen', g[ 1 ] );
	pruef( 1 === await page.locator( '#ffwb-meldung-fuss_geprueft' ).count(), 'Status: Rückmeldung nach der Prüfung' );
	pruef( 1 === await page.locator( '.ffwb-status-fuss .ffwb-ok' ).count(), 'Status: grün nach gefundenem Link' );
	const kasten = await page.request.get( BASIS + '/wp-admin/nav-menus.php' ).then( ( r ) => r.text() );
	pruef( ! kasten.includes( 'id="ffwb-menue"' ) || /#ffwb-widerruf (lass|as it is)/.test( kasten ), 'Menü-Kasten erklärt die Adresse' );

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
	// Hinweis steht in der Seitenleiste, nicht nur als Tooltip.
	await page.evaluate( () => {
		const e = window.wp.data.select( 'core/block-editor' );
		window.wp.data.dispatch( 'core/block-editor' ).selectBlock( e.getBlocks().find( ( x ) => 'fines-finest/widerrufslink' === x.name ).clientId );
		const p = window.wp.data.dispatch( 'core/preferences' );
		p.set( 'core/edit-post', 'welcomeGuide', false );
		window.wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/block' );
	} );
	const seitenleiste = page.locator( '.block-editor-block-inspector', { hasText: /Besucher\*innen sehen diesen Link, sobald|Visitors see this link as soon/ } );
	await seitenleiste.waitFor( { timeout: 10000 } ).catch( () => {} );
	pruef( 1 === await seitenleiste.count(), 'Block: Hinweis in der Seitenleiste' );
	console.log( 'Blocktitel: ' + b[ 0 ] );
	await ctx.close();
}

await browser.close();
console.log( 'Konsole: ' + ( konsole.length ? konsole.join( ' | ' ) : 'sauber' ) );
console.log( 'Browsertests Fußlink: ' + ok + ' bestanden, ' + fehler + ' fehlgeschlagen.' );
