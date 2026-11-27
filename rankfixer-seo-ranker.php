<?php
/**
 * Plugin Name:       Rankfixer SEO Ranker
 * Plugin URI:        https://seorankfixer.com/wordpress
 * Description:       The official plugin for SEO Rank Fixer. Apply the fixes SEO Rank Fixer writes (titles, meta descriptions, structured data, FAQ blocks and image alt text) to your pages in one click, and publish its AI-written articles as posts, so Google and Bing see them. Every change can be undone.
 * Version:           1.2.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            SEO Rank Fixer
 * Author URI:        https://seorankfixer.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rankfixer-seo-ranker
 *
 * @package SeoRankFixer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SEORAFI_VERSION', '1.2.1' );
define( 'SEORAFI_PLUGIN_FILE', __FILE__ );
define( 'SEORAFI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once SEORAFI_PLUGIN_DIR . 'includes/class-seorafi-migrate.php';
require_once SEORAFI_PLUGIN_DIR . 'includes/class-seorafi-auth.php';
require_once SEORAFI_PLUGIN_DIR . 'includes/class-seorafi-store.php';
require_once SEORAFI_PLUGIN_DIR . 'includes/class-seorafi-changes.php';
require_once SEORAFI_PLUGIN_DIR . 'includes/class-seorafi-publish.php';
require_once SEORAFI_PLUGIN_DIR . 'includes/class-seorafi-rest.php';
require_once SEORAFI_PLUGIN_DIR . 'includes/class-seorafi-output.php';
require_once SEORAFI_PLUGIN_DIR . 'includes/class-seorafi-admin.php';

add_action( 'plugins_loaded', array( 'SEORAFI_Migrate', 'run' ) );
add_action( 'rest_api_init', array( 'SEORAFI_Rest', 'register_routes' ) );
SEORAFI_Output::init();
if ( is_admin() ) {
	SEORAFI_Admin::init();
}
