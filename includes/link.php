<?php
/**
 * A Share file request link, taken apart. Nothing but a request's own link is
 * accepted, so the only thing this plugin ever puts on a page is that request's
 * frame, served from Share (or the workspace's own Share domain).
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/**
 * The origin, slug and key of a file request link, or null for anything else.
 *
 * The key after the # is the public key the sender's browser encrypts to; it
 * is not a secret, and it stays in the frame's address so the frame can check
 * the key Share hands it.
 *
 * @param string $link       The link as copied from Share: https://share.deltabreen.eu/r/<slug>#<key>.
 * @param bool   $allow_http Whether plain http on this machine is allowed (local development only).
 * @return array{origin: string, slug: string, key: string}|null
 */
function deltabreen_share_parse_link( $link, $allow_http = false ) {
	$link = trim( (string) $link );
	if ( '' === $link || strlen( $link ) > 400 ) {
		return null;
	}
	$pattern = '~^(https?)://([A-Za-z0-9.-]+|\[[0-9A-Fa-f:]+\])(?::([0-9]{1,5}))?/(?:embed/)?r/([A-Za-z0-9_-]{16})#([A-Za-z0-9_-]{43})$~';
	if ( ! preg_match( $pattern, $link, $m ) ) {
		return null;
	}
	$scheme = strtolower( $m[1] );
	$host   = strtolower( $m[2] );
	$local  = in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true );
	if ( 'http' === $scheme && ! ( $allow_http && $local ) ) {
		return null;
	}
	// A website's name, never a bare word or an address outside this machine.
	if ( ! $local && ( false === strpos( $host, '.' ) || preg_match( '/^[0-9.]+$/', $host ) || '[' === $host[0] ) ) {
		return null;
	}
	$port = ( isset( $m[3] ) && '' !== $m[3] ) ? ':' . $m[3] : '';
	if ( ( 'https' === $scheme && ':443' === $port ) || ( 'http' === $scheme && ':80' === $port ) ) {
		$port = '';
	}
	return array(
		'origin' => $scheme . '://' . $host . $port,
		'slug'   => $m[4],
		'key'    => $m[5],
	);
}

/**
 * The frame's address for a parsed request: the embed page, the look, the key.
 *
 * @param array{origin: string, slug: string, key: string} $request A parsed request.
 * @param string                                          $theme   light, dark or auto.
 * @return string
 */
function deltabreen_share_embed_src( $request, $theme ) {
	$query = in_array( $theme, array( 'light', 'dark' ), true ) ? '?theme=' . $theme : '';
	return $request['origin'] . '/embed/r/' . $request['slug'] . $query . '#' . $request['key'];
}

/**
 * The request's own page, for visitors whose browser cannot show the frame.
 *
 * @param array{origin: string, slug: string, key: string} $request A parsed request.
 * @return string
 */
function deltabreen_share_page_url( $request ) {
	return $request['origin'] . '/r/' . $request['slug'] . '#' . $request['key'];
}
