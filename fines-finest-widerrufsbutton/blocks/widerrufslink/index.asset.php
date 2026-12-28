<?php
/**
 * Abhängigkeiten des Editor-Skripts.
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-block-editor', 'wp-components' ),
	'version'      => '1.1.1',
);
