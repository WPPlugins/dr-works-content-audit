<?php
/**
 * Plugin Name:       Dr. Works Content Audit
 * Description:       Find orphan pages with no internal links, stale posts and thin content, then fix them from one clean report.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Dr. Works
 * Author URI:        https://profiles.wordpress.org/chrisestradaworks/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dr-works-content-audit
 *
 * @package DrWorks
 */

/*
 * Dr. Works Content Audit is free software: you can redistribute it and/or
 * modify it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or any later
 * version.
 *
 * This plugin is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
 * FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
 * more details.
 */

defined( 'ABSPATH' ) || exit;

define( 'DRWORKS_VERSION', '1.0.0' );
define( 'DRWORKS_FILE', __FILE__ );
define( 'DRWORKS_DIR', plugin_dir_path( __FILE__ ) );
define( 'DRWORKS_URL', plugin_dir_url( __FILE__ ) );

require_once DRWORKS_DIR . 'includes/class-drworks-db.php';
require_once DRWORKS_DIR . 'includes/class-drworks-settings.php';
require_once DRWORKS_DIR . 'includes/class-drworks-scanner.php';
require_once DRWORKS_DIR . 'includes/class-drworks-admin.php';
require_once DRWORKS_DIR . 'includes/class-drworks-plugin.php';

register_activation_hook( __FILE__, array( 'DrWorks_Plugin', 'activate' ) );

add_action( 'plugins_loaded', array( 'DrWorks_Plugin', 'init' ) );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once DRWORKS_DIR . 'includes/class-drworks-cli.php';
	WP_CLI::add_command( 'drworks', 'DrWorks_CLI' );
}
