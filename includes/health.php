<?php
/**
 * Tools, Site Health: whether a connected site can still reach Share and Share still accepts it, and, under Info,
 * what support needs to know about the plugin (never a token, a code or a key).
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the connection test.
 *
 * @param array<string, array<string, mixed>> $tests The tests Site Health runs.
 * @return array<string, array<string, mixed>>
 */
function deltabreen_share_health_tests( $tests ) {
	$tests['direct']['deltabreen_share_connection'] = array(
		'label' => __( 'Share by DeltaBreen connection', 'deltabreen-file-requests' ),
		'test'  => 'deltabreen_share_health_connection',
	);
	return $tests;
}

/**
 * The connection test: not connected is fine (the file request block needs no connection), a connection Share no
 * longer accepts or cannot be reached is worth fixing, since the blocks for signed-in clients stop working.
 *
 * @return array<string, mixed>
 */
function deltabreen_share_health_connection() {
	$settings = '<a href="' . esc_url( admin_url( 'options-general.php?page=deltabreen-file-requests' ) ) . '">' . esc_html__( 'Settings, Share', 'deltabreen-file-requests' ) . '</a>';
	$result   = array(
		'label'       => __( 'This site is connected to Share', 'deltabreen-file-requests' ),
		'status'      => 'good',
		'badge'       => array(
			'label' => __( 'Share by DeltaBreen', 'deltabreen-file-requests' ),
			'color' => 'blue',
		),
		'description' => '',
		'actions'     => '',
		'test'        => 'deltabreen_share_connection',
	);
	$c        = deltabreen_share_connection();
	if ( null === $c ) {
		$result['label']       = __( 'This site is not connected to Share', 'deltabreen-file-requests' );
		$result['description'] = '<p>' . esc_html__( 'The Share file request block works without a connection. Connect the site for the blocks for signed-in clients, and to choose file requests by name.', 'deltabreen-file-requests' ) . '</p>';
		return $result;
	}
	if ( ! empty( $c['needs_reconnect'] ) ) {
		$result['status']      = 'recommended';
		$result['label']       = __( 'Share no longer accepts this site\'s connection', 'deltabreen-file-requests' );
		$result['description'] = '<p>' . esc_html__( 'The blocks for signed-in clients show nothing until the site is connected again. File request blocks still work.', 'deltabreen-file-requests' ) . '</p>';
		$result['actions']     = '<p>' . $settings . '</p>';
		return $result;
	}
	$summary = deltabreen_share_summary();
	if ( is_wp_error( $summary ) ) {
		$result['status']      = 'recommended';
		$result['label']       = __( 'This site could not reach Share', 'deltabreen-file-requests' );
		$result['description'] = '<p>' . esc_html__( 'The blocks for signed-in clients need this site\'s server to reach Share. Some hosts and firewalls block requests to other servers; ask your host to allow requests to Share\'s address.', 'deltabreen-file-requests' ) . '</p><p>' . esc_html( $summary->get_error_message() ) . '</p>';
		$result['actions']     = '<p>' . $settings . '</p>';
		return $result;
	}
	/* translators: %s: the Share workspace's name */
	$result['description'] = '<p>' . esc_html( sprintf( __( 'Connected to %s.', 'deltabreen-file-requests' ), deltabreen_share_workspace_name( $c, $summary ) ) ) . '</p>';
	return $result;
}

/**
 * Site Health's Info: the plugin's version, which Share it talks to, and how the connection stands.
 *
 * @param array<string, array<string, mixed>> $info The sections Site Health shows.
 * @return array<string, array<string, mixed>>
 */
function deltabreen_share_health_info( $info ) {
	$c     = deltabreen_share_connection();
	$roles = deltabreen_share_member_roles();
	$yes   = __( 'Yes', 'deltabreen-file-requests' );
	$no    = __( 'No', 'deltabreen-file-requests' );

	$info['deltabreen-file-requests'] = array(
		'label'  => __( 'Share by DeltaBreen', 'deltabreen-file-requests' ),
		'fields' => array(
			'version'         => array(
				'label' => __( 'Version', 'deltabreen-file-requests' ),
				'value' => DELTABREEN_SHARE_VERSION,
			),
			'share'           => array(
				'label' => __( 'Share address', 'deltabreen-file-requests' ),
				'value' => deltabreen_share_base_url(),
			),
			'api'             => array(
				'label' => __( 'Address this server calls', 'deltabreen-file-requests' ),
				'value' => deltabreen_share_api_url(),
			),
			'site'            => array(
				'label' => __( 'This site as Share sees it', 'deltabreen-file-requests' ),
				'value' => deltabreen_share_site_origin(),
			),
			'connected'       => array(
				'label' => __( 'Connected', 'deltabreen-file-requests' ),
				'value' => null === $c ? $no : $yes,
				'debug' => null === $c ? 'no' : 'yes',
			),
			'needs_reconnect' => array(
				'label' => __( 'Needs connecting again', 'deltabreen-file-requests' ),
				'value' => null !== $c && ! empty( $c['needs_reconnect'] ) ? $yes : $no,
				'debug' => null !== $c && ! empty( $c['needs_reconnect'] ) ? 'yes' : 'no',
			),
			'roles'           => array(
				'label' => __( 'Roles for the client blocks', 'deltabreen-file-requests' ),
				'value' => array() === $roles ? __( 'Everyone signed in', 'deltabreen-file-requests' ) : implode( ', ', $roles ),
			),
		),
	);
	return $info;
}
