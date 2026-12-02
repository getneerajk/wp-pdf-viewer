<?php
/**
 * Uninstall cleanup for WP PDF Viewer.
 *
 * @package WP_PDF_Viewer
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

delete_option( 'spv_viewer_page_id' );
delete_option( 'spv_viewer_ui' );

// Remove cached text-index transients.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_spv_idx_%' OR option_name LIKE '_transient_timeout_spv_idx_%'"
);

// The WordPress page created on activation is left in place so content is not
// deleted unexpectedly. Trash or delete it manually if it is no longer needed.
