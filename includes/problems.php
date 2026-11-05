<?php
/**
 * What went wrong in the plugin, told to Share so its support can see it: calls to Share that got no answer or a
 * server error, and PHP errors in the plugin's own files. Counted here by name, code and place (file and line), and
 * sent once an hour while the site is connected. Never a message, an address, a page or anything a visitor sent.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/** Where the counts wait for the next hour. */
const DELTABREEN_SHARE_PROBLEMS = 'deltabreen_share_problems';
/** The hourly job that sends them. */
const DELTABREEN_SHARE_PROBLEMS_JOB = 'deltabreen_share_problems_send';
/** The most kinds of problem kept between sends. */
const DELTABREEN_SHARE_PROBLEMS_MOST = 50;

/**
 * Counts one problem.
 *
 * @param string $name One word for what happened, such as NoAnswer.
 * @param string $code Our own code, such as http_503.
 * @param string $at   Where in the plugin, as file:line.
 */
function deltabreen_share_problem( $name, $code, $at ) {
	$kept = get_option( DELTABREEN_SHARE_PROBLEMS );
	$kept = is_array( $kept ) ? $kept : array();
	$key  = $name . '|' . $code . '|' . $at;
	if ( ! isset( $kept[ $key ] ) && count( $kept ) >= DELTABREEN_SHARE_PROBLEMS_MOST ) {
		return;
	}
	$kept[ $key ] = ( isset( $kept[ $key ] ) ? (int) $kept[ $key ] : 0 ) + 1;
	update_option( DELTABREEN_SHARE_PROBLEMS, $kept, false );
}

/**
 * Counts a call to Share that got no answer or a server error; refusals are Share's own answers and are not counted.
 *
 * @param array|WP_Error $response What wp_remote_request returned.
 */
function deltabreen_share_note_response( $response ) {
	if ( is_wp_error( $response ) ) {
		deltabreen_share_problem( 'NoAnswer', 'no_answer', 'connection.php' );
		return;
	}
	$status = (int) wp_remote_retrieve_response_code( $response );
	if ( $status >= 500 ) {
		deltabreen_share_problem( 'ServerError', 'http_' . $status, 'connection.php' );
	}
}

/**
 * At the end of a request: a fatal PHP error in one of the plugin's own files is counted by file and line.
 *
 * @param array<string, mixed>|null $e The last error; PHP's own when left out.
 */
function deltabreen_share_note_fatal( $e = null ) {
	$e = null === $e ? error_get_last() : $e;
	if ( ! is_array( $e ) || ! in_array( (int) $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
		return;
	}
	$file = (string) $e['file'];
	if ( 0 !== strpos( $file, DELTABREEN_SHARE_DIR ) ) {
		return;
	}
	try {
		deltabreen_share_problem( 'Fatal', 'php_fatal', basename( $file ) . ':' . (int) $e['line'] );
	} catch ( Throwable $unused ) {
		// Counting never adds a failure of its own.
		unset( $unused );
	}
}

/**
 * While connected, the hourly send is scheduled; sites connected before this version get it on their next visit.
 */
function deltabreen_share_problems_schedule() {
	if ( null !== deltabreen_share_connection() && ! wp_next_scheduled( DELTABREEN_SHARE_PROBLEMS_JOB ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', DELTABREEN_SHARE_PROBLEMS_JOB );
	}
}

/**
 * What the next send says: the plugin's version, WordPress's and PHP's, and each problem with its count.
 *
 * @param array<string, int> $kept The counts.
 * @return array<string, mixed>
 */
function deltabreen_share_problems_report( $kept ) {
	$problems = array();
	foreach ( $kept as $key => $count ) {
		list( $name, $code, $at ) = array_pad( explode( '|', (string) $key, 3 ), 3, '' );
		$problems[]               = array(
			'name'  => $name,
			'code'  => $code,
			'at'    => $at,
			'count' => (int) $count,
		);
	}
	return array(
		'version'  => DELTABREEN_SHARE_VERSION,
		'platform' => 'wp ' . get_bloginfo( 'version' ) . ' php ' . PHP_VERSION,
		'problems' => $problems,
	);
}

/**
 * The hourly job: sends what was counted, and forgets it once Share has it.
 */
function deltabreen_share_problems_send() {
	$kept = get_option( DELTABREEN_SHARE_PROBLEMS );
	if ( ! is_array( $kept ) || array() === $kept || null === deltabreen_share_connection() ) {
		return;
	}
	$sent = deltabreen_share_api( 'POST', '/wordpress/problems', deltabreen_share_problems_report( $kept ) );
	if ( ! is_wp_error( $sent ) ) {
		delete_option( DELTABREEN_SHARE_PROBLEMS );
	}
}

/**
 * What disconnecting and uninstalling remove: the counts and the hourly send.
 */
function deltabreen_share_problems_forget() {
	delete_option( DELTABREEN_SHARE_PROBLEMS );
	wp_clear_scheduled_hook( DELTABREEN_SHARE_PROBLEMS_JOB );
}
