<?php
/**
 * Hilfe für tests/parallel-test.sh: zählt 25-mal denselben Zähler der Bremse hoch.
 *
 * Aufruf nur über parallel-test.sh. Mit dem Argument „ergebnis“ gibt es den Stand aus und löscht den Zähler.
 *
 * @package FinesFinestWiderrufsbutton
 */

// phpcs:ignoreFile -- Testskript.

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'FFWB_Kern' ) ) {
	echo "Plugin nicht geladen.\n";
	return;
}

global $wpdb;
$ffwb_pz_name = 'ffwb_rl_' . substr( wp_hash( 'paralleltest|zaehler' ), 0, 24 );

if ( isset( $args[0] ) && 'ergebnis' === $args[0] ) {
	$v = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $ffwb_pz_name ) );
	$wpdb->delete( $wpdb->options, array( 'option_name' => $ffwb_pz_name ) );
	echo (int) strtok( (string) $v, '|' ) . "\n";
	return;
}

// Jeder Aufruf gibt seinen eigenen Stand aus, eine Zahl pro Zeile. Über alle Prozesse müssen
// die Stände genau 1 bis 200 sein, jeder einmal (Nachprüfung 1).
for ( $i = 0; $i < 25; $i++ ) {
	echo (int) FFWB_Kern::zaehlen( 'paralleltest|zaehler', HOUR_IN_SECONDS ) . "\n";
}
