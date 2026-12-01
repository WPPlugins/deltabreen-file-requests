<?php
/**
 * Plugin Name:       DeltaBreen File Requests
 * Plugin URI:        https://share.deltabreen.eu/docs/website
 * Description:       Put a Share file request on your site. Visitors send you files and answers encrypted in their browser, so this site never sees them.
 * Version:           1.1.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            DeltaBreen Limited
 * Author URI:        https://share.deltabreen.eu
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       deltabreen-file-requests
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

define( 'DELTABREEN_SHARE_VERSION', '1.1.1' );
define( 'DELTABREEN_SHARE_DIR', plugin_dir_path( __FILE__ ) );
define( 'DELTABREEN_SHARE_URL', plugin_dir_url( __FILE__ ) );

require_once DELTABREEN_SHARE_DIR . 'includes/link.php';
require_once DELTABREEN_SHARE_DIR . 'includes/site.php';
require_once DELTABREEN_SHARE_DIR . 'includes/render.php';
require_once DELTABREEN_SHARE_DIR . 'includes/connection.php';
require_once DELTABREEN_SHARE_DIR . 'includes/problems.php';
require_once DELTABREEN_SHARE_DIR . 'includes/rest.php';
require_once DELTABREEN_SHARE_DIR . 'includes/members.php';
require_once DELTABREEN_SHARE_DIR . 'includes/idcheck.php';
require_once DELTABREEN_SHARE_DIR . 'includes/deliveries.php';
require_once DELTABREEN_SHARE_DIR . 'includes/dashboard.php';
require_once DELTABREEN_SHARE_DIR . 'includes/admin.php';
require_once DELTABREEN_SHARE_DIR . 'includes/privacy.php';
require_once DELTABREEN_SHARE_DIR . 'includes/health.php';
require_once DELTABREEN_SHARE_DIR . 'includes/optimisers.php';

add_action( 'init', 'deltabreen_share_register' );
add_action( 'admin_init', 'deltabreen_share_privacy_text' );
add_action( 'admin_menu', 'deltabreen_share_admin_menu' );
add_action( 'admin_notices', 'deltabreen_share_admin_notices' );
add_action( 'admin_post_deltabreen_share_connect', 'deltabreen_share_handle_connect' );
add_action( 'admin_post_deltabreen_share_disconnect', 'deltabreen_share_handle_disconnect' );
add_action( 'admin_post_deltabreen_share_member_roles', 'deltabreen_share_handle_member_roles' );
add_action( 'profile_update', 'deltabreen_share_member_profile_update', 10, 2 );
add_action( 'delete_user', 'deltabreen_share_member_deleted' );
add_action( 'remove_user_from_blog', 'deltabreen_share_member_removed', 10, 2 );
add_action( 'wp_ajax_deltabreen_share_nonce', 'deltabreen_share_ajax_nonce' );
add_action( 'wp_ajax_nopriv_deltabreen_share_nonce', 'deltabreen_share_ajax_nonce' );
add_action( 'rest_api_init', 'deltabreen_share_rest_routes' );
add_action( 'wp_dashboard_setup', 'deltabreen_share_dashboard_setup' );
add_action( 'deltabreen_share_refresh', 'deltabreen_share_refresh_job' );
add_action( DELTABREEN_SHARE_PROBLEMS_JOB, 'deltabreen_share_problems_send' );
add_action( 'admin_init', 'deltabreen_share_problems_schedule' );
register_shutdown_function( 'deltabreen_share_note_fatal' );
add_action( 'admin_enqueue_scripts', 'deltabreen_share_admin_scripts' );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'deltabreen_share_action_links' );
add_filter( 'wp_privacy_personal_data_exporters', 'deltabreen_share_privacy_exporters' );
add_filter( 'wp_privacy_personal_data_erasers', 'deltabreen_share_privacy_erasers' );
add_filter( 'site_status_tests', 'deltabreen_share_health_tests' );
add_filter( 'debug_information', 'deltabreen_share_health_info' );

/**
 * Registers the blocks, their shortcodes and their scripts. The front-end script is
 * enqueued only on pages that show a file request.
 */
function deltabreen_share_register() {
	wp_register_script( 'deltabreen-share-view', DELTABREEN_SHARE_URL . 'build/view.js', array(), DELTABREEN_SHARE_VERSION, array( 'in_footer' => true ) );
	wp_register_style( 'deltabreen-share-view', DELTABREEN_SHARE_URL . 'assets/view.css', array(), DELTABREEN_SHARE_VERSION );
	wp_register_script( 'deltabreen-share-admin', DELTABREEN_SHARE_URL . 'build/admin.js', array(), DELTABREEN_SHARE_VERSION, array( 'in_footer' => true ) );
	wp_register_script(
		'deltabreen-share-editor',
		DELTABREEN_SHARE_URL . 'build/editor.js',
		array( 'react-jsx-runtime', 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-api-fetch' ),
		DELTABREEN_SHARE_VERSION,
		true
	);
	wp_set_script_translations( 'deltabreen-share-editor', 'deltabreen-file-requests' );
	wp_add_inline_script( 'deltabreen-share-editor', 'window.deltabreenShare = ' . wp_json_encode( deltabreen_share_editor_config() ) . ';', 'before' );
	register_block_type( DELTABREEN_SHARE_DIR . 'block', array( 'render_callback' => 'deltabreen_share_render_block' ) );
	register_block_type( DELTABREEN_SHARE_DIR . 'block-member', array( 'render_callback' => 'deltabreen_share_render_member_block' ) );
	register_block_type( DELTABREEN_SHARE_DIR . 'block-id-check', array( 'render_callback' => 'deltabreen_share_render_id_block' ) );
	register_block_type( DELTABREEN_SHARE_DIR . 'block-deliveries', array( 'render_callback' => 'deltabreen_share_render_deliveries_block' ) );
	add_shortcode( 'deltabreen_file_request', 'deltabreen_share_render_shortcode' );
	add_shortcode( 'deltabreen_client_request', 'deltabreen_share_member_shortcode' );
	add_shortcode( 'deltabreen_id_check', 'deltabreen_share_id_shortcode' );
	add_shortcode( 'deltabreen_documents', 'deltabreen_share_deliveries_shortcode' );
}

/**
 * What the block editor needs to know: where Share is, this site's address,
 * whether plain http links are allowed (local development only), and whether
 * the site is connected, so the block can list the workspace's requests.
 *
 * @return array<string, mixed>
 */
function deltabreen_share_editor_config() {
	return array(
		'base'      => deltabreen_share_base_url(),
		'site'      => deltabreen_share_site_origin(),
		'devHttp'   => deltabreen_share_allows_http(),
		'connected' => null !== deltabreen_share_connection(),
		'canManage' => current_user_can( 'manage_options' ),
	);
}

/**
 * A link to the plugin's page from the plugins list.
 *
 * @param array<int|string, string> $links The links WordPress already shows.
 * @return array<int|string, string>
 */
function deltabreen_share_action_links( $links ) {
	$links[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=deltabreen-file-requests' ) ) . '">' . esc_html__( 'Get started', 'deltabreen-file-requests' ) . '</a>';
	return $links;
}
