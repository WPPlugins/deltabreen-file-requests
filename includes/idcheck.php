<?php
/**
 * The Share ID check block: a signed-in client starts an ID check from this
 * site, and sees where it stands. As with the client's file request, the page
 * holds nothing about them, so a page cache can keep it: their browser asks this
 * site where their check stands, and on Start for a link to the check's own page
 * at Share. This site keeps nothing about the check and never sees what was
 * found; what a check covers is chosen in Share.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/** Where a check can stand, as Share says it. */
const DELTABREEN_SHARE_ID_STATES = array( 'none', 'waiting', 'in_progress', 'passed', 'review', 'failed', 'expired', 'cancelled' );

/**
 * The signed-in member's address, as Share is given it.
 *
 * @return string
 */
function deltabreen_share_member_email() {
	return strtolower( trim( (string) wp_get_current_user()->user_email ) );
}

/**
 * A REST answer no cache keeps.
 *
 * @param array<string, mixed> $data The answer.
 * @return WP_REST_Response
 */
function deltabreen_share_no_store( $data ) {
	$response = new WP_REST_Response( $data );
	$response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}

/**
 * Where the member's check stands: its state and when it ended, nothing more.
 *
 * @return WP_REST_Response|WP_Error
 */
function deltabreen_share_rest_id_status() {
	$answer = deltabreen_share_api( 'POST', '/website/id-checks/status', array( 'email' => deltabreen_share_member_email() ) );
	if ( is_wp_error( $answer ) ) {
		return deltabreen_share_member_error( $answer, 'id' );
	}
	$status   = isset( $answer['status'] ) && in_array( $answer['status'], DELTABREEN_SHARE_ID_STATES, true ) ? $answer['status'] : 'none';
	$finished = isset( $answer['finished_at'] ) && is_string( $answer['finished_at'] ) ? $answer['finished_at'] : null;
	return deltabreen_share_no_store(
		array(
			'status'      => $status,
			'finished_at' => $finished,
		)
	);
}

/**
 * The member pressed Start: the link to their check's page at Share, for their browser to go to, and nothing kept.
 *
 * @return WP_REST_Response|WP_Error
 */
function deltabreen_share_rest_id_start() {
	$answer = deltabreen_share_api( 'POST', '/website/id-checks', array( 'email' => deltabreen_share_member_email() ) );
	if ( is_wp_error( $answer ) ) {
		return deltabreen_share_member_error( $answer, 'id' );
	}
	$link = isset( $answer['link'] ) ? (string) $answer['link'] : '';
	if ( ! deltabreen_share_id_link_ok( $link ) ) {
		return new WP_Error( 'deltabreen_share_bad_answer', __( 'Share answered in a way this plugin does not understand. Update the plugin and try again.', 'deltabreen-file-requests' ), array( 'status' => 502 ) );
	}
	return deltabreen_share_no_store( array( 'link' => $link ) );
}

/**
 * Whether a link is an ID check's page at Share: https (http only on this machine, for local testing) and /id/ with
 * a token, nothing else.
 *
 * @param string $link The link Share gave.
 * @return bool
 */
function deltabreen_share_id_link_ok( $link ) {
	if ( ! preg_match( '~^(https?)://([A-Za-z0-9.-]+)(?::[0-9]{1,5})?/id/[A-Za-z0-9_-]{43}$~', $link, $m ) ) {
		return false;
	}
	return 'https' === $m[1] || in_array( strtolower( $m[2] ), array( 'localhost', '127.0.0.1' ), true );
}

/**
 * The block's markup.
 *
 * @return string
 */
function deltabreen_share_render_id_block() {
	return deltabreen_share_id_markup( true );
}

/**
 * The shortcode's markup, for the classic editor and page builders: [deltabreen_id_check].
 *
 * @return string
 */
function deltabreen_share_id_shortcode() {
	return deltabreen_share_id_markup( false );
}

/**
 * The ID check: the same for every visitor, each state's words ready and hidden until the script knows which one this
 * member is in.
 *
 * @param bool $in_block Whether it is drawn as a block, rather than by the shortcode.
 * @return string
 */
function deltabreen_share_id_markup( $in_block ) {
	if ( is_feed() ) {
		// It shows a signed-in client their own, and a feed reader is never signed in.
		return '';
	}
	wp_enqueue_script( 'deltabreen-share-view' );
	wp_enqueue_style( 'deltabreen-share-view' );
	$wrapper = array(
		'class'      => 'deltabreen-share deltabreen-share-id',
		'data-rest'  => esc_url_raw( rest_url( 'deltabreen-share/v1/member/id-check' ) ),
		'data-nonce' => esc_url_raw( admin_url( 'admin-ajax.php?action=deltabreen_share_nonce' ) ),
	);
	$button  = function ( $words ) {
		return '<p><button type="button" class="wp-element-button deltabreen-share-id-go">' . esc_html( $words ) . '</button></p>';
	};
	$html    = '<p class="deltabreen-share-signin" hidden>' . esc_html__( 'Sign in to check your ID.', 'deltabreen-file-requests' ) . ' ';
	$html   .= '<a class="wp-element-button" href="' . esc_url( wp_login_url( (string) get_permalink() ) ) . '">' . esc_html__( 'Sign in', 'deltabreen-file-requests' ) . '</a></p>';
	$html   .= '<div class="deltabreen-share-id-start" hidden><p>' . esc_html__( 'We need to confirm who you are. On a secure page from Share by DeltaBreen you photograph your ID document and take a selfie; Didit checks that they match.', 'deltabreen-file-requests' ) . '</p>' . $button( __( 'Check my ID', 'deltabreen-file-requests' ) ) . '</div>';
	$html   .= '<div class="deltabreen-share-id-continue" hidden><p>' . esc_html__( 'Your ID check is under way.', 'deltabreen-file-requests' ) . '</p>' . $button( __( 'Carry on with the check', 'deltabreen-file-requests' ) ) . '</div>';
	/* translators: %s: the date the ID check passed */
	$html   .= '<p class="deltabreen-share-id-passed" hidden>' . sprintf( esc_html__( 'Your ID was checked on %s. Thank you.', 'deltabreen-file-requests' ), '<time></time>' ) . '</p>';
	$html   .= '<p class="deltabreen-share-id-review" hidden>' . esc_html__( 'Your ID check is being looked at. We will be in touch.', 'deltabreen-file-requests' ) . '</p>';
	$html   .= '<p class="deltabreen-share-id-failed" hidden>' . esc_html__( 'Your ID check did not pass. Please get in touch with us.', 'deltabreen-file-requests' ) . '</p>';
	$html   .= '<p class="deltabreen-share-error" role="alert" hidden>' . esc_html__( 'The ID check could not be loaded. Reload the page to try again.', 'deltabreen-file-requests' ) . '</p>';
	return '<div ' . deltabreen_share_wrapper( $wrapper, $in_block ) . '>' . $html . '</div>';
}
