<?php
/**
 * Aufräumen beim Löschen des Plugins.
 *
 * Entfernt Einstellungen, Zwischenspeicher und geplante Aufgaben. Die Tabelle mit den Einträgen und
 * die Menüpunkte mit der Adresse #ffwb-widerruf bleiben stehen, außer in den Einstellungen ist „Einträge
 * beim Löschen entfernen“ angehakt: Die Einträge sind der Nachweis der Widerrufe.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Eine Website aufräumen.
 */
function ffwb_uninstall_site() {
	global $wpdb;

	$einstellungen = get_option( 'ffwb_settings', array() );
	$tabelle_weg   = is_array( $einstellungen ) && ! empty( $einstellungen['eintraege_loeschen'] );

	wp_clear_scheduled_hook( 'ffwb_sammelbericht' );
	wp_clear_scheduled_hook( 'ffwb_eintraege_aufraeumen' );
	wp_clear_scheduled_hook( 'ffwb_spam_aufraeumen' );

	// Transienten mit Präfix ffwb_ (Bremse, Danke-Schlüssel, Hinweise) samt Ablaufzeit.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_ffwb_' ) . '%', $wpdb->esc_like( '_transient_timeout_ffwb_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// Alle Optionen ffwb_* (Einstellungen, Geheimnis, letzter Lauf, offene Liste, Test-Schalter, Versionen).
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'ffwb_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( $tabelle_weg ) {
		// Ohne Plugin führt ein Menüpunkt mit dieser Adresse nirgendwohin.
		$punkte = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type = 'nav_menu_item' AND m.meta_key = '_menu_item_url' AND m.meta_value LIKE %s", '%' . $wpdb->esc_like( '#ffwb-widerruf' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $punkte as $punkt ) {
			wp_delete_post( (int) $punkt, true );
		}
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ffwb_eintraege" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
	}
	wp_cache_flush();
}

if ( is_multisite() ) {
	$ffwb_seiten = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $ffwb_seiten as $ffwb_seite ) {
		switch_to_blog( (int) $ffwb_seite );
		ffwb_uninstall_site();
		restore_current_blog();
	}
	global $wpdb;
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $wpdb->esc_like( '_site_transient_ffwb_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_ffwb_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
} else {
	ffwb_uninstall_site();
	global $wpdb;
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_site_transient_ffwb_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_ffwb_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}
