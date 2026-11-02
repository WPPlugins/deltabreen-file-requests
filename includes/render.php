<?php
/**
 * The file request on a page: a frame served by Share, so what visitors send is
 * encrypted there and never passes through this site. Shared by the block and
 * the [deltabreen_file_request] shortcode.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/**
 * The block's markup.
 *
 * @param array<string, mixed> $attributes The block's settings.
 * @return string
 */
function deltabreen_share_render_block( $attributes ) {
	return deltabreen_share_render( $attributes, true );
}

/**
 * The block's thank-you page as an address to go to once everything is sent: http or https, or a path on this site;
 * empty for anything else.
 *
 * @param mixed $raw What the block or shortcode was given.
 * @return string
 */
function deltabreen_share_redirect_url( $raw ) {
	$raw = trim( is_string( $raw ) ? $raw : '' );
	if ( '' === $raw || ( ! preg_match( '#^https?://#i', $raw ) && 0 !== strpos( $raw, '/' ) ) || 0 === strpos( $raw, '//' ) ) {
		return '';
	}
	return esc_url_raw( $raw, array( 'http', 'https' ) );
}

/**
 * The shortcode's markup: [deltabreen_file_request link="…" theme="light" height="640" load="visible" redirect="/thank-you/"].
 *
 * @param array<string, string>|string $atts The shortcode's attributes.
 * @return string
 */
function deltabreen_share_render_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'link'     => '',
			'theme'    => 'light',
			'height'   => '640',
			'load'     => 'visible',
			'redirect' => '',
		),
		$atts,
		'deltabreen_file_request'
	);
	return deltabreen_share_render( $atts, false );
}

/**
 * The frame, a way in for visitors who asked to load it on a click, and a link
 * to the request's own page for browsers that cannot show the frame.
 *
 * @param array<string, mixed> $atts     link, theme, height, load, redirect.
 * @param bool                 $in_block Whether the block editor's wrapper attributes apply.
 * @return string
 */
function deltabreen_share_render( $atts, $in_block ) {
	$link    = isset( $atts['link'] ) ? (string) $atts['link'] : '';
	$request = deltabreen_share_parse_link( $link, deltabreen_share_allows_http() );
	if ( null === $request ) {
		// Visitors see nothing; people who can edit the page see why.
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		return '<p class="deltabreen-share-note">' . esc_html__( 'This Share block needs a file request link. Copy it from Requests in Share.', 'deltabreen-file-requests' ) . '</p>';
	}
	$theme  = ( isset( $atts['theme'] ) && in_array( $atts['theme'], array( 'light', 'dark', 'auto' ), true ) ) ? $atts['theme'] : 'light';
	$height = isset( $atts['height'] ) ? max( 200, min( 4000, (int) $atts['height'] ) ) : 640;
	$click  = isset( $atts['load'] ) && 'click' === $atts['load'];
	$page   = deltabreen_share_page_url( $request );
	$title  = __( 'Send files securely', 'deltabreen-file-requests' );

	if ( is_feed() ) {
		// Feed readers and the emails made from a feed drop frames: a link to the request's own page still works.
		return '<p><a href="' . esc_url( $page ) . '">' . esc_html( $title ) . '</a></p>';
	}

	wp_enqueue_script( 'deltabreen-share-view' );
	wp_enqueue_style( 'deltabreen-share-view' );

	$host = (string) wp_parse_url( $request['origin'], PHP_URL_HOST );
	$html = '';
	if ( $click ) {
		// A link first, so the request still opens (in a new tab) where scripts do not run.
		$html .= '<p class="deltabreen-share-start"><a class="wp-element-button deltabreen-share-load" href="' . esc_url( $page ) . '" target="_blank" rel="noopener">' . esc_html( $title ) . '</a> ';
		/* translators: %s: the host name the form loads from, e.g. share.deltabreen.eu */
		$html .= '<span class="deltabreen-share-from">' . esc_html( sprintf( __( 'Opens a secure form from %s.', 'deltabreen-file-requests' ), $host ) ) . '</span></p>';
	}
	$html .= sprintf(
		'<iframe class="deltabreen-share-frame" %1$s="%2$s" title="%3$s" style="height:%4$dpx" loading="lazy" referrerpolicy="strict-origin"%5$s></iframe>',
		$click ? 'data-src' : 'src',
		esc_url( deltabreen_share_embed_src( $request, $theme ) ),
		esc_attr( $title ),
		$height,
		$click ? ' hidden' : ''
	);
	$html .= '<p class="deltabreen-share-fallback" hidden><a href="' . esc_url( $page ) . '" target="_blank" rel="noopener">' . esc_html__( 'Cannot see the form? Open it in a new tab.', 'deltabreen-file-requests' ) . '</a></p>';

	$wrapper  = array(
		'class'       => 'deltabreen-share',
		'data-origin' => $request['origin'],
	);
	$redirect = deltabreen_share_redirect_url( $atts['redirect'] ?? '' );
	if ( '' !== $redirect ) {
		$wrapper['data-redirect'] = $redirect;
	}
	return '<div ' . deltabreen_share_wrapper( $wrapper, $in_block ) . '>' . $html . '</div>';
}
