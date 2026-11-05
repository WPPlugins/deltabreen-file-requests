<?php
/**
 * The connection to a Share workspace: a one-time code made in Share, traded
 * here for tokens whose only scope is `website`. With them the site lists the
 * workspace's file requests, counts what nobody has opened yet, and lets itself
 * (never another site) show a request. The tokens stay on this server, in one
 * option that is not autoloaded, and never reach a browser.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/** Where the connection is kept. */
const DELTABREEN_SHARE_OPTION = 'deltabreen_share_connection';
/** Held while one request refreshes the tokens, so two cannot race a refresh token that works once. */
const DELTABREEN_SHARE_LOCK = 'deltabreen_share_refresh_lock';
/** The counts the dashboard shows, kept for five minutes. */
const DELTABREEN_SHARE_SUMMARY = 'deltabreen_share_summary';

/**
 * Where this server reaches Share. The same as the browser's address, except on
 * a local test site whose server cannot see the browser's localhost
 * (DELTABREEN_SHARE_API_URL in wp-config.php).
 *
 * @return string
 */
function deltabreen_share_api_url() {
	if ( defined( 'DELTABREEN_SHARE_API_URL' ) && is_string( DELTABREEN_SHARE_API_URL ) && '' !== DELTABREEN_SHARE_API_URL ) {
		return untrailingslashit( DELTABREEN_SHARE_API_URL );
	}
	return deltabreen_share_base_url();
}

/**
 * The stored connection, or null when the site is not connected.
 *
 * @return array<string, mixed>|null
 */
function deltabreen_share_connection() {
	$c = get_option( DELTABREEN_SHARE_OPTION );
	return is_array( $c ) && ! empty( $c['refresh'] ) ? $c : null;
}

/**
 * Share's answer to a request, decoded, or a WP_Error that says what went wrong
 * in the words Share gave.
 *
 * @param array|WP_Error $response What wp_remote_request returned.
 * @return array{status: int, body: array<string, mixed>}|WP_Error
 */
function deltabreen_share_decode( $response ) {
	deltabreen_share_note_response( $response );
	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'deltabreen_share_unreachable', __( 'Share could not be reached. Try again in a moment.', 'deltabreen-file-requests' ) );
	}
	$status = (int) wp_remote_retrieve_response_code( $response );
	$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	$body   = is_array( $body ) ? $body : array();
	if ( $status >= 400 ) {
		$message = isset( $body['message'] ) && is_string( $body['message'] ) ? $body['message'] : __( 'Share refused the request.', 'deltabreen-file-requests' );
		$code    = isset( $body['error'] ) && is_string( $body['error'] ) ? $body['error'] : 'error';
		return new WP_Error( 'deltabreen_share_' . sanitize_key( $code ), $message, array( 'status' => $status ) );
	}
	return array(
		'status' => $status,
		'body'   => $body,
	);
}

/**
 * Trades a connection code for tokens, naming this site's address.
 *
 * @param string $code The code copied from Share.
 * @return true|WP_Error
 */
function deltabreen_share_connect( $code ) {
	$result = deltabreen_share_decode(
		wp_remote_post(
			deltabreen_share_api_url() . '/oauth/site-pair',
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'code' => trim( (string) $code ),
						'site' => deltabreen_share_site_origin(),
					)
				),
			)
		)
	);
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	$b = $result['body'];
	if ( empty( $b['access_token'] ) || empty( $b['refresh_token'] ) || empty( $b['client_id'] ) ) {
		return new WP_Error( 'deltabreen_share_bad_answer', __( 'Share answered in a way this plugin does not understand. Update the plugin and try again.', 'deltabreen-file-requests' ) );
	}
	update_option(
		DELTABREEN_SHARE_OPTION,
		array(
			'client_id'       => (string) $b['client_id'],
			'access'          => (string) $b['access_token'],
			'access_expires'  => time() + (int) $b['expires_in'],
			'refresh'         => (string) $b['refresh_token'],
			'workspace'       => isset( $b['workspace'] ) ? (string) $b['workspace'] : '',
			'site'            => isset( $b['site'] ) ? (string) $b['site'] : deltabreen_share_site_origin(),
			'connected_at'    => time(),
			'needs_reconnect' => false,
		),
		false
	);
	delete_transient( DELTABREEN_SHARE_SUMMARY );
	if ( ! wp_next_scheduled( 'deltabreen_share_refresh' ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'deltabreen_share_refresh' );
	}
	deltabreen_share_problems_schedule();
	return true;
}

/**
 * Ends the connection here, and asks Share to end it too.
 */
function deltabreen_share_disconnect() {
	$c = deltabreen_share_connection();
	if ( null !== $c ) {
		wp_remote_post(
			deltabreen_share_api_url() . '/oauth/revoke',
			array(
				'timeout' => 10,
				'body'    => array( 'token' => $c['refresh'] ),
			)
		);
	}
	delete_option( DELTABREEN_SHARE_OPTION );
	delete_option( DELTABREEN_SHARE_LOCK );
	delete_transient( DELTABREEN_SHARE_SUMMARY );
	wp_clear_scheduled_hook( 'deltabreen_share_refresh' );
	deltabreen_share_problems_forget();
	// Members' codes stop working in Share with the connection, so none is kept here either.
	delete_metadata( 'user', 0, deltabreen_share_member_meta_key(), '', true );
}

/**
 * A working access token, refreshed when it is about to lapse (or when asked,
 * as the daily job does so the connection never idles out). Null when the site
 * is not connected or Share no longer accepts the connection.
 *
 * @param bool $force Refresh even though the access token still works.
 * @return string|null
 */
function deltabreen_share_access_token( $force = false ) {
	$c = deltabreen_share_connection();
	if ( null === $c || ! empty( $c['needs_reconnect'] ) ) {
		return null;
	}
	if ( ! $force && (int) $c['access_expires'] > time() + 60 ) {
		return (string) $c['access'];
	}
	// One refresh at a time: the refresh token works once, so a second request
	// refreshing at the same moment would lose the connection.
	if ( ! add_option( DELTABREEN_SHARE_LOCK, time(), '', false ) ) {
		$held = (int) get_option( DELTABREEN_SHARE_LOCK );
		if ( $held > time() - 30 ) {
			/**
			 * Filters how long to wait, in microseconds, between looks at what another request's refresh stored.
			 *
			 * @param int $microseconds Default half a second; six looks in all.
			 */
			$wait = (int) apply_filters( 'deltabreen_share_lock_wait_us', 500000 );
			// Another request is refreshing; use what it stores.
			for ( $i = 0; $i < 6; $i++ ) {
				usleep( $wait );
				wp_cache_delete( DELTABREEN_SHARE_OPTION, 'options' );
				$now = deltabreen_share_connection();
				if ( null !== $now && (int) $now['access_expires'] > time() + 60 && $now['access'] !== $c['access'] ) {
					return (string) $now['access'];
				}
			}
			return null;
		}
		update_option( DELTABREEN_SHARE_LOCK, time(), false );
	}
	$result = deltabreen_share_decode(
		wp_remote_post(
			deltabreen_share_api_url() . '/oauth/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $c['refresh'],
					'client_id'     => $c['client_id'],
				),
			)
		)
	);
	if ( is_wp_error( $result ) ) {
		$data   = $result->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		if ( $status >= 400 && $status < 500 ) {
			// Share no longer accepts the connection (disconnected there, or the person left): ask for a new one.
			$c['needs_reconnect'] = true;
			update_option( DELTABREEN_SHARE_OPTION, $c, false );
		}
		delete_option( DELTABREEN_SHARE_LOCK );
		return null;
	}
	$b                   = $result['body'];
	$c['access']         = (string) $b['access_token'];
	$c['access_expires'] = time() + (int) $b['expires_in'];
	$c['refresh']        = (string) $b['refresh_token'];
	update_option( DELTABREEN_SHARE_OPTION, $c, false );
	delete_option( DELTABREEN_SHARE_LOCK );
	return $c['access'];
}

/**
 * A request to Share's API as the connected website.
 *
 * @param string                    $method GET, POST or DELETE.
 * @param string                    $path   The path under /api/v1, e.g. /website.
 * @param array<string, mixed>|null $body   Sent as JSON, when there is one.
 * @return array<string, mixed>|WP_Error The decoded body.
 */
function deltabreen_share_api( $method, $path, $body = null ) {
	$token = deltabreen_share_access_token();
	if ( null === $token ) {
		return new WP_Error( 'deltabreen_share_not_connected', __( 'This site is not connected to Share, or the connection has ended. Connect it again under Settings, Share.', 'deltabreen-file-requests' ) );
	}
	$args = array(
		'method'  => $method,
		'timeout' => 10,
		'headers' => array( 'Authorization' => 'Bearer ' . $token ),
	);
	if ( null !== $body ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body']                    = wp_json_encode( $body );
	}
	$result = deltabreen_share_decode( wp_remote_request( deltabreen_share_api_url() . '/api/v1' . $path, $args ) );
	return is_wp_error( $result ) ? $result : $result['body'];
}

/**
 * What the workspace's file requests look like from this site, kept five minutes.
 *
 * @param bool $fresh Ask Share again even if a copy is kept.
 * @return array<string, mixed>|WP_Error
 */
function deltabreen_share_summary( $fresh = false ) {
	$kept = get_transient( DELTABREEN_SHARE_SUMMARY );
	if ( ! $fresh && is_array( $kept ) ) {
		return $kept;
	}
	$summary = deltabreen_share_api( 'GET', '/website' );
	if ( ! is_wp_error( $summary ) ) {
		set_transient( DELTABREEN_SHARE_SUMMARY, $summary, 5 * MINUTE_IN_SECONDS );
	}
	return $summary;
}

/**
 * The workspace's name to show: as Share last listed it, since it follows the workspace's brand, else as it was when
 * the site connected.
 *
 * @param array<string, mixed>          $connection The stored connection.
 * @param array<string, mixed>|WP_Error $summary    What Share last listed (deltabreen_share_summary).
 * @return string
 */
function deltabreen_share_workspace_name( $connection, $summary ) {
	if ( ! is_wp_error( $summary ) && isset( $summary['workspace'] ) && is_string( $summary['workspace'] ) && '' !== $summary['workspace'] ) {
		return $summary['workspace'];
	}
	return (string) ( $connection['workspace'] ?? '' );
}

/**
 * The daily job: refresh the tokens so a quiet site keeps its connection.
 */
function deltabreen_share_refresh_job() {
	deltabreen_share_access_token( true );
}
