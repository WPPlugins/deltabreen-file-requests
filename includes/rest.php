<?php
/**
 * What the block editor asks this site for once it is connected: the workspace's
 * file requests to choose from, and letting this site show one. The editor talks
 * to this site only; the tokens for Share stay on the server. A signed-in
 * member's browser asks it for their own frame on a request.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the routes under /wp-json/deltabreen-share/v1.
 */
function deltabreen_share_rest_routes() {
	register_rest_route(
		'deltabreen-share/v1',
		'/requests',
		array(
			'methods'             => 'GET',
			'callback'            => 'deltabreen_share_rest_requests',
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
		)
	);
	register_rest_route(
		'deltabreen-share/v1',
		'/requests/(?P<id>[0-9a-f-]{36})/allow',
		array(
			'methods'             => 'POST',
			'callback'            => 'deltabreen_share_rest_allow',
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
			'args'                => array(
				'id' => array(
					'type'    => 'string',
					'pattern' => '^[0-9a-f-]{36}$',
				),
			),
		)
	);
	$member = function () {
		return deltabreen_share_member_allowed( wp_get_current_user() );
	};
	register_rest_route(
		'deltabreen-share/v1',
		'/member/id-check',
		array(
			'methods'             => 'POST',
			'callback'            => 'deltabreen_share_rest_id_status',
			'permission_callback' => $member,
		)
	);
	register_rest_route(
		'deltabreen-share/v1',
		'/member/deliveries',
		array(
			'methods'             => 'POST',
			'callback'            => 'deltabreen_share_rest_deliveries',
			'permission_callback' => $member,
		)
	);
	register_rest_route(
		'deltabreen-share/v1',
		'/member/id-check/start',
		array(
			'methods'             => 'POST',
			'callback'            => 'deltabreen_share_rest_id_start',
			'permission_callback' => $member,
		)
	);
	register_rest_route(
		'deltabreen-share/v1',
		'/member/requests/(?P<id>[0-9a-f-]{36})',
		array(
			'methods'             => 'POST',
			'callback'            => 'deltabreen_share_rest_member',
			'permission_callback' => $member,
			'args'                => array(
				'id'    => array(
					'type'    => 'string',
					'pattern' => '^[0-9a-f-]{36}$',
				),
				'theme' => array(
					'type'    => 'string',
					'enum'    => array( 'light', 'dark', 'auto' ),
					'default' => 'light',
				),
			),
		)
	);
}

/**
 * The file requests to choose from: title, link, who can send and whether this
 * site may show each, and which blocks for signed-in members Share allows this
 * site. Always asked fresh, since someone editing a page may just have changed
 * the request in Share; counts stay on the dashboard.
 *
 * @return WP_REST_Response|WP_Error
 */
function deltabreen_share_rest_requests() {
	$summary = deltabreen_share_summary( true );
	if ( is_wp_error( $summary ) ) {
		return $summary;
	}
	$out = array();
	foreach ( (array) ( $summary['requests'] ?? array() ) as $r ) {
		$out[] = array(
			'id'           => (string) ( $r['id'] ?? '' ),
			'title'        => (string) ( $r['title'] ?? '' ),
			'status'       => (string) ( $r['status'] ?? '' ),
			'link'         => (string) ( $r['link'] ?? '' ),
			'visibility'   => (string) ( $r['visibility'] ?? '' ),
			'allowed_here' => ! empty( $r['allowed_here'] ),
		);
	}
	$blocks = isset( $summary['blocks'] ) && is_array( $summary['blocks'] ) ? $summary['blocks'] : array();
	return rest_ensure_response(
		array(
			'requests' => $out,
			'blocks'   => array(
				'member_requests' => ! empty( $blocks['member_requests'] ),
				'id_checks'       => ! empty( $blocks['id_checks'] ),
				'deliveries'      => ! empty( $blocks['deliveries'] ),
			),
		)
	);
}

/**
 * The signed-in member's own frame on a request. Never cached: it carries their code.
 *
 * @param WP_REST_Request $request The request.
 * @return WP_REST_Response|WP_Error
 */
function deltabreen_share_rest_member( $request ) {
	$member = deltabreen_share_member_code( wp_get_current_user(), (string) $request['id'] );
	if ( is_wp_error( $member ) ) {
		return deltabreen_share_member_error( $member );
	}
	$frame = deltabreen_share_member_frame( $member, (string) $request['theme'] );
	if ( null === $frame ) {
		return new WP_Error( 'deltabreen_share_bad_answer', __( 'Share answered in a way this plugin does not understand. Update the plugin and try again.', 'deltabreen-file-requests' ), array( 'status' => 502 ) );
	}
	$response = new WP_REST_Response( $frame );
	$response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}

/**
 * Lets this site show a request, through Share.
 *
 * @param WP_REST_Request $request The request.
 * @return WP_REST_Response|WP_Error
 */
function deltabreen_share_rest_allow( $request ) {
	$result = deltabreen_share_api( 'POST', '/website/requests/' . rawurlencode( (string) $request['id'] ) . '/allow' );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	delete_transient( DELTABREEN_SHARE_SUMMARY );
	return rest_ensure_response( array( 'allowed' => true ) );
}
