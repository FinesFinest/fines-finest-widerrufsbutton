<?php
/**
 * Plugin Name:       Fines Finest Widerrufsbutton
 * Plugin URI:        https://github.com/FinesFinest/fines-finest-widerrufsbutton
 * Description:       Withdrawal button "Vertrag widerrufen" for German websites (§ 356a BGB): two-step form, instant confirmation email, footer link, entries and status.
 * Version:           1.0.0
 * Requires at least: 6.8
 * Requires PHP:      7.4
 * Author:            Fines Finest
 * Author URI:        https://fines-finest.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fines-finest-widerrufsbutton
 * Domain Path:       /languages
 * Update URI:        https://github.com/FinesFinest/fines-finest-widerrufsbutton
 *
 * @package FinesFinestWiderrufsbutton
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FFWB_VERSION', '1.0.0' );
define( 'FFWB_DB_VERSION', 1 );
define( 'FFWB_FILE', __FILE__ );
define( 'FFWB_DIR', plugin_dir_path( __FILE__ ) );
define( 'FFWB_URL', plugin_dir_url( __FILE__ ) );

require_once FFWB_DIR . 'includes/class-ffwb-hooks.php';
require_once FFWB_DIR . 'includes/class-ffwb-settings.php';
require_once FFWB_DIR . 'includes/class-ffwb-angebote.php';
require_once FFWB_DIR . 'includes/class-ffwb-texte.php';
require_once FFWB_DIR . 'includes/class-ffwb-kern.php';
require_once FFWB_DIR . 'includes/class-ffwb-install.php';
require_once FFWB_DIR . 'includes/class-ffwb-eintraege.php';
require_once FFWB_DIR . 'includes/class-ffwb-snippet.php';
require_once FFWB_DIR . 'includes/class-ffwb-formular.php';
require_once FFWB_DIR . 'includes/class-ffwb-fluent.php';
require_once FFWB_DIR . 'includes/class-ffwb-fuss.php';
require_once FFWB_DIR . 'includes/class-ffwb-status.php';
require_once FFWB_DIR . 'includes/class-ffwb-einrichtung.php';
require_once FFWB_DIR . 'includes/class-ffwb-privacy.php';
require_once FFWB_DIR . 'includes/class-ffwb-admin.php';
require_once FFWB_DIR . 'includes/kanzlei/interface-ffwb-pruefstelle.php';
require_once FFWB_DIR . 'includes/kanzlei/class-ffwb-pruefstelle-manuell.php';
require_once FFWB_DIR . 'includes/kanzlei/class-ffwb-pruefung.php';
require_once FFWB_DIR . 'includes/kanzlei/class-ffwb-pruefung-admin.php';
require_once FFWB_DIR . 'includes/class-ffwb-plugin.php';

if ( file_exists( FFWB_DIR . 'includes/class-ffwb-updater.php' ) ) {
	require_once FFWB_DIR . 'includes/class-ffwb-updater.php';
}

register_activation_hook( __FILE__, array( 'FFWB_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'FFWB_Install', 'deactivate' ) );

FFWB_Plugin::init();
