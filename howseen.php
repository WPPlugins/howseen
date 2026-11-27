<?php
/**
 * Plugin Name:       Howseen
 * Plugin URI:        https://howseen.ai/integrations/wordpress
 * Description:       Publishes your Howseen articles on this site (paste your Howseen token once: title, meta description, FAQ structured data, featured image, category and author) and shows Howseen which AI assistants read your pages.
 * Version:           1.2.1
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            Howseen
 * Author URI:        https://howseen.ai
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       howseen
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HOWSEEN_VERSION', '1.2.1' );
define( 'HOWSEEN_NAMESPACE', 'howseen/v1' );
// Pairing route on Howseen (same string signed on both sides: src/lib/wp-plugin-core.ts WP_PLUGIN_REGISTER_ROUTE).
define( 'HOWSEEN_REGISTER_ROUTE', '/api/connections/wordpress/plugin' );
// Hourly send of the AI assistants' visits (src/lib/wp-plugin-core.ts WP_PLUGIN_READS_ROUTE).
define( 'HOWSEEN_READS_ROUTE', '/api/connections/wordpress/plugin/reads' );
if ( ! defined( 'HOWSEEN_APP_URL' ) ) {
	define( 'HOWSEEN_APP_URL', 'https://app.howseen.ai' );
}
// Clock window of a signed request, in seconds.
define( 'HOWSEEN_SKEW', 300 );

require_once __DIR__ . '/includes/i18n.php';
require_once __DIR__ . '/includes/signature.php';
require_once __DIR__ . '/includes/rest.php';
require_once __DIR__ . '/includes/front.php';
require_once __DIR__ . '/includes/reads.php';
if ( is_admin() ) {
	require_once __DIR__ . '/includes/admin.php';
}

add_action( 'rest_api_init', 'howseen_register_routes' );
add_action( 'wp_head', 'howseen_head_output', 5 );
add_action( 'wp_head', 'howseen_verification_output', 1 );
add_filter( 'aioseo_description', 'howseen_aioseo_description' );
add_action( 'template_redirect', 'howseen_count_ai_visit', 99 );
add_action( 'howseen_send_reads', 'howseen_send_reads' );
add_action( 'init', 'howseen_schedule_reads' );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'howseen_send_reads' );
	}
);
