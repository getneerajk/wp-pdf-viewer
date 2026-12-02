<?php
/**
 * Plugin Name:       WP PDF Viewer
 * Plugin URI:        https://github.com/getneerajk/wp-pdf-viewer
 * Description:       Self-hosted Mozilla PDF.js viewer with Media Library support and deep linking by page and section.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            getneerajk
 * Author URI:        https://github.com/getneerajk
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-pdf-viewer
 * Domain Path:       /languages
 *
 * @package WP_PDF_Viewer
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SPV_VERSION', '1.0.1' );
define( 'SPV_PLUGIN_FILE', __FILE__ );
define( 'SPV_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SPV_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SPV_PDFJS_VERSION', '6.5.438' );

require_once SPV_PLUGIN_DIR . 'includes/class-spv-document.php';
require_once SPV_PLUGIN_DIR . 'includes/class-spv-assets.php';
require_once SPV_PLUGIN_DIR . 'includes/class-spv-shortcode.php';
require_once SPV_PLUGIN_DIR . 'includes/class-spv-viewer-page.php';
require_once SPV_PLUGIN_DIR . 'includes/class-spv-admin-url-generator.php';
require_once SPV_PLUGIN_DIR . 'includes/class-spv-settings.php';
require_once SPV_PLUGIN_DIR . 'includes/class-spv-plugin.php';

/**
 * Bootstrap the plugin.
 *
 * @return SPV_Plugin
 */
function spv(): SPV_Plugin {
	return SPV_Plugin::instance();
}

spv();

register_activation_hook(
	__FILE__,
	static function (): void {
		SPV_Viewer_Page::ensure_page();
	}
);
