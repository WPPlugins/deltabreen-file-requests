<?php
/**
 * Deleting the plugin removes what it kept: the connection to Share, which it
 * ends in Share too, the counts it had fetched, members' access codes, this
 * site's key pair, and the problems it had not yet told Share of. File requests and what arrived stay in Share. On a multisite
 * network, every site's.
 *
 * @package ShareByDeltabreen
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/site.php';
require_once __DIR__ . '/includes/connection.php';
require_once __DIR__ . '/includes/problems.php';

// What the plugin kept on the current site, ended in Share and removed.
$deltabreen_share_uninstall_site = function () {
	// As Disconnect does, so the codes this site gave its members stop working in Share as well.
	deltabreen_share_disconnect();
	delete_option( 'deltabreen_share_member_roles' );
	delete_option( 'deltabreen_share_site_key' );
	delete_option( 'deltabreen_share_key_sent' );
	deltabreen_share_problems_forget();
};

if ( function_exists( 'is_multisite' ) && is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $deltabreen_share_blog ) {
		switch_to_blog( (int) $deltabreen_share_blog );
		$deltabreen_share_uninstall_site();
		restore_current_blog();
	}
} else {
	$deltabreen_share_uninstall_site();
}
