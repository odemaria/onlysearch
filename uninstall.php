<?php
/**
 * Removes everything OnlySearch stored: options, scheduled events and the index file.
 *
 * @package OnlySearch
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'onlysearch_settings' );
delete_option( 'onlysearch_index_meta' );
delete_option( 'onlysearch_index_dirty' );
delete_transient( 'onlysearch_index_lock' );
delete_transient( 'onlysearch_index_cache' );
wp_clear_scheduled_hook( 'onlysearch_rebuild' );
wp_clear_scheduled_hook( 'onlysearch_rebuild_deferred' );

$onlysearch_uploads = wp_upload_dir( null, false );
$onlysearch_dir     = trailingslashit( $onlysearch_uploads['basedir'] ) . 'onlysearch';
if ( is_dir( $onlysearch_dir ) ) {
	foreach ( (array) glob( $onlysearch_dir . '/*' ) as $onlysearch_file ) {
		wp_delete_file( $onlysearch_file );
	}
	@rmdir( $onlysearch_dir ); // phpcs:ignore
}
