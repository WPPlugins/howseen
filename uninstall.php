<?php
/**
 * Removes the plugin's settings. Posts already published stay on the site.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
foreach ( array( 'howseen_token', 'howseen_author', 'howseen_category', 'howseen_featured', 'howseen_status', 'howseen_reads', 'howseen_reads_last', 'howseen_paired', 'howseen_verify_bing', 'howseen_verify_google' ) as $howseen_option ) {
	delete_option( $howseen_option );
}
wp_clear_scheduled_hook( 'howseen_send_reads' );
