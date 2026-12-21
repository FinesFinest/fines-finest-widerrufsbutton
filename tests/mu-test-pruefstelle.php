<?php
/**
 * Plugin Name: FFWB Test-Prüfstelle (nur lokale Testseite)
 * Description: Registriert eine Fake-Kanzlei für tests/browser-pruefung.mjs. Sendet nichts, zählt nur Aufrufe in der Option ffwb_testlauf_fake_aufrufe. Nach dem Test wieder entfernen.
 *
 * Zum Test nach wp-content/mu-plugins/ kopieren, danach löschen.
 *
 * @package FinesFinestWiderrufsbutton
 */

// phpcs:ignoreFile -- Testhilfe.

add_action(
	'plugins_loaded',
	function () {
		if ( ! interface_exists( 'FFWB_Pruefstelle' ) ) {
			return;
		}

		class FFWB_Test_Fake_Kanzlei implements FFWB_Pruefstelle {
			public function id(): string {
				return 'testkanzlei';
			}
			public function name(): string {
				return 'Testkanzlei (Fake)';
			}
			public function beschreibung(): string {
				return 'Nur für Tests. Sendet nichts.';
			}
			public function einstellungen_felder() {
				return array(
					'token' => array( 'label' => 'Token', 'typ' => 'passwort', 'hilfe' => 'Kommt von der Kanzlei.' ),
				);
			}
			public function einreichen( array $paket ): array {
				$n = (int) get_option( 'ffwb_testlauf_fake_aufrufe', 0 ) + 1;
				update_option( 'ffwb_testlauf_fake_aufrufe', $n, false );
				update_option( 'ffwb_testlauf_fake_paket', wp_json_encode( $paket ), false );
				return array( 'vorgang' => 'FAKE-' . $n, 'status' => 'eingegangen', 'meldung' => 'Angekommen' );
			}
			public function status( string $vorgang ): array {
				return array( 'status' => 'in_pruefung' );
			}
			public function ergebnis( string $vorgang ): array {
				return array();
			}
		}

		add_filter(
			'ffwb_pruefstellen',
			function ( $s ) {
				$s['testkanzlei'] = new FFWB_Test_Fake_Kanzlei();
				return $s;
			}
		);
	}
);
