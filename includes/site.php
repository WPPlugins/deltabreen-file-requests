<?php
/**
 * Where Share is, and this site's own address as browsers compare it.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/**
 * Share's address. DELTABREEN_SHARE_BASE_URL in wp-config.php points a test
 * site at another Share (a development server); there is no setting for it on
 * purpose, so nobody can be talked into pointing a live site elsewhere.
 *
 * @return string
 */
function deltabreen_share_base_url() {
	if ( defined( 'DELTABREEN_SHARE_BASE_URL' ) && is_string( DELTABREEN_SHARE_BASE_URL ) && '' !== DELTABREEN_SHARE_BASE_URL ) {
		return untrailingslashit( DELTABREEN_SHARE_BASE_URL );
	}
	return 'https://share.deltabreen.eu';
}

/**
 * Whether plain http request links are allowed: only when Share itself is a
 * local http server, and then only for links on this machine.
 *
 * @return bool
 */
function deltabreen_share_allows_http() {
	return 0 === strpos( deltabreen_share_base_url(), 'http://' );
}

/**
 * This site's origin (scheme, host and port), the address Share checks before
 * it lets the site show a file request.
 *
 * @return string
 */
function deltabreen_share_site_origin() {
	$parts = wp_parse_url( home_url() );
	if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}
	$port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
	return strtolower( $parts['scheme'] . '://' . $parts['host'] ) . $port;
}

/**
 * The user meta key that holds members' access codes on this site.
 *
 * WHY THE SITE'S PREFIX: user meta is shared by every site of a multisite network, so with one key a site that
 * disconnects, or a member whose address changes on one site, would forget the codes another site keeps; WordPress
 * keeps each site's roles apart the same way.
 *
 * @return string
 */
function deltabreen_share_member_meta_key() {
	global $wpdb;
	return $wpdb->get_blog_prefix() . 'deltabreen_share_member_codes';
}
