<?php
/**
 * Plugin Name:       Iron Skillet Menu
 * Plugin URI:        https://github.com/RhinoWaffles/iron-skillet-menu
 * Description:       A restaurant menu management plugin for WordPress. Manage menu items, categories, dietary flags, and more.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            RhinoWaffles
 * Text Domain:       iron-skillet-menu
 * Domain Path:       /languages
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

defined( 'ISM_VERSION' )     || define( 'ISM_VERSION',     '1.0.0' );
defined( 'ISM_PLUGIN_DIR' )  || define( 'ISM_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
defined( 'ISM_PLUGIN_URL' )  || define( 'ISM_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
defined( 'ISM_PLUGIN_FILE' ) || define( 'ISM_PLUGIN_FILE', __FILE__ );

require_once ISM_PLUGIN_DIR . 'includes/cpt.php';
require_once ISM_PLUGIN_DIR . 'includes/meta-fields.php';
require_once ISM_PLUGIN_DIR . 'includes/meta-box.php';
require_once ISM_PLUGIN_DIR . 'includes/shortcode.php';
require_once ISM_PLUGIN_DIR . 'includes/schema.php';
require_once ISM_PLUGIN_DIR . 'includes/csv-handler.php';

if ( is_admin() ) {
	require_once ISM_PLUGIN_DIR . 'admin/import-export.php';
}

// Plugin Update Checker (YahnisElsts/plugin-update-checker v5.x)
// TODO: Replace RhinoWaffles with your actual GitHub username.
// The library lives in vendor/plugin-update-checker/ — if it is ever missing,
// an admin notice will be shown to site administrators.
$ism_puc_path = ISM_PLUGIN_DIR . 'vendor/plugin-update-checker/plugin-update-checker.php';
if ( file_exists( $ism_puc_path ) ) {
	require_once $ism_puc_path;
	// Guard against a partial/corrupt library install that didn't register the class.
	if ( class_exists( '\YahnisElsts\PluginUpdateChecker\v5\PucFactory' ) ) {
		$ism_update_checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
			'https://github.com/RhinoWaffles/iron-skillet-menu',
			ISM_PLUGIN_FILE,
			'iron-skillet-menu'
		);
		$ism_update_checker->setBranch( 'main' );
	}
} else {
	// Library not present — surface a notice so administrators know updates won't work.
	add_action( 'admin_notices', 'ism_puc_missing_notice' );
}

/**
 * Admin notice shown when the Plugin Update Checker library is not installed.
 * Only visible to administrators.
 */
function ism_puc_missing_notice(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Build a human-readable relative path for the notice.
	$relative_path = str_replace( ABSPATH, '', ISM_PLUGIN_DIR ) . 'vendor/plugin-update-checker/';

	$message = sprintf(
		/* translators: 1: download URL, 2: relative server path */
		wp_kses(
			__( 'The <strong>Plugin Update Checker</strong> library is not installed. Automatic updates for <strong>Iron Skillet Menu</strong> will not work until you <a href="%1$s" target="_blank" rel="noopener noreferrer">download the library</a> and extract it into <code>%2$s</code>.', 'iron-skillet-menu' ),
			[
				'strong' => [],
				'a'      => [ 'href' => [], 'target' => [], 'rel' => [] ],
				'code'   => [],
			]
		),
		'https://github.com/YahnisElsts/plugin-update-checker/releases',
		esc_html( $relative_path )
	);

	printf(
		'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
		$message // Already passed through wp_kses() above.
	);
}
