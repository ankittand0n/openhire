<?php
/**
 * Plugin Name:       OpenHire – Recruitment & Resume Manager
 * Plugin URI:        https://github.com/ankittand0n/openhire
 * Description:       Open-source, white-label WordPress recruitment plugin: vacancy management, customizable careers board, private resume uploads, inbuilt PDF/DOCX/DOC viewer, and local zero-AI bulk CV parsing.
 * Version:           1.0.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            OpenHire Contributors
 * License:           MIT
 * Text Domain:       openhire
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OPENHIRE_VERSION', '1.0.2' );
define( 'OPENHIRE_SCHEMA_VERSION', '1.0.2' );
define( 'OPENHIRE_GITHUB_REPO', 'ankittand0n/openhire' );
define( 'OPENHIRE_PLUGIN_FILE', __FILE__ );
define( 'OPENHIRE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OPENHIRE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'OPENHIRE_MAX_UPLOAD_BYTES', 5 * 1024 * 1024 ); // 5 MB

require_once OPENHIRE_PLUGIN_DIR . 'includes/class-branding.php';
require_once OPENHIRE_PLUGIN_DIR . 'includes/class-db.php';
require_once OPENHIRE_PLUGIN_DIR . 'includes/class-security.php';
require_once OPENHIRE_PLUGIN_DIR . 'includes/class-appearance.php';
require_once OPENHIRE_PLUGIN_DIR . 'includes/class-viewer.php';
require_once OPENHIRE_PLUGIN_DIR . 'includes/class-parser.php';
require_once OPENHIRE_PLUGIN_DIR . 'includes/class-matcher.php';
require_once OPENHIRE_PLUGIN_DIR . 'includes/class-updater.php';
require_once OPENHIRE_PLUGIN_DIR . 'includes/class-ajax.php';
require_once OPENHIRE_PLUGIN_DIR . 'includes/class-admin.php';
require_once OPENHIRE_PLUGIN_DIR . 'includes/class-frontend.php';

/**
 * Activation routine: create/migrate DB tables, private uploads folder, and HR capability.
 */
function openhire_activate() {
	OpenHire_DB::create_tables();
	OpenHire_Security::ensure_private_upload_dir();

	$admin_role = get_role( 'administrator' );
	if ( $admin_role && ! $admin_role->has_cap( 'openhire_manage' ) ) {
		$admin_role->add_cap( 'openhire_manage' );
	}

	update_option( 'openhire_schema_version', OPENHIRE_SCHEMA_VERSION );
	update_option( 'openhire_db_version', OPENHIRE_VERSION );
}
register_activation_hook( __FILE__, 'openhire_activate' );

/**
 * Only run dbDelta() when schema actually changes (keeps patch updates extra safe).
 */
function openhire_maybe_upgrade() {
	if ( get_option( 'openhire_schema_version' ) !== OPENHIRE_SCHEMA_VERSION ) {
		OpenHire_DB::create_tables();
		OpenHire_Security::ensure_private_upload_dir();
		update_option( 'openhire_schema_version', OPENHIRE_SCHEMA_VERSION );
	}
	if ( get_option( 'openhire_db_version' ) !== OPENHIRE_VERSION ) {
		$admin_role = get_role( 'administrator' );
		if ( $admin_role && ! $admin_role->has_cap( 'openhire_manage' ) ) {
			$admin_role->add_cap( 'openhire_manage' );
		}
		update_option( 'openhire_db_version', OPENHIRE_VERSION );
	}
}
add_action( 'plugins_loaded', 'openhire_maybe_upgrade' );

/**
 * Bootstrap plugin components.
 */
function openhire_init() {
	OpenHire_Updater::init();
	OpenHire_Ajax::init();
	OpenHire_Admin::init();
	OpenHire_Frontend::init();
}
add_action( 'init', 'openhire_init' );
