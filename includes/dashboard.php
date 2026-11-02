<?php
/**
 * The dashboard widget: for each file request, how much nobody has opened yet
 * and when something last arrived. Counts only; who sent what stays in Share.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/**
 * Who sees the widget. Administrators by default.
 *
 * @return string
 */
function deltabreen_share_dashboard_capability() {
	/**
	 * Filters the capability needed to see the Share dashboard widget.
	 *
	 * @param string $capability Default manage_options.
	 */
	return (string) apply_filters( 'deltabreen_share_dashboard_capability', 'manage_options' );
}

/**
 * Adds the widget for people who may see it, once the site is connected.
 */
function deltabreen_share_dashboard_setup() {
	if ( null === deltabreen_share_connection() || ! current_user_can( deltabreen_share_dashboard_capability() ) ) {
		return;
	}
	wp_add_dashboard_widget( 'deltabreen_share', __( 'Share: file requests', 'deltabreen-file-requests' ), 'deltabreen_share_dashboard_widget' );
}

/**
 * The widget's content.
 */
function deltabreen_share_dashboard_widget() {
	$summary = deltabreen_share_summary();
	if ( is_wp_error( $summary ) ) {
		echo '<p>' . esc_html( $summary->get_error_message() ) . '</p>';
		return;
	}
	$requests = (array) ( $summary['requests'] ?? array() );
	if ( array() === $requests ) {
		echo '<p>' . esc_html__( 'This workspace has no file requests yet.', 'deltabreen-file-requests' ) . '</p>';
	} else {
		echo '<ul>';
		foreach ( $requests as $r ) {
			$waiting = (int) ( $r['waiting'] ?? 0 );
			echo '<li><strong>' . esc_html( (string) ( $r['title'] ?? '' ) ) . '</strong>: ';
			/* translators: %d: how many files or answers nobody has opened yet */
			echo esc_html( sprintf( _n( '%d not opened yet', '%d not opened yet', $waiting, 'deltabreen-file-requests' ), $waiting ) );
			if ( ! empty( $r['last_arrival_at'] ) ) {
				$at = strtotime( (string) $r['last_arrival_at'] );
				if ( false !== $at ) {
					/* translators: %s: how long ago, e.g. "2 hours" */
					echo ' · ' . esc_html( sprintf( __( 'last arrived %s ago', 'deltabreen-file-requests' ), human_time_diff( $at ) ) );
				}
			}
			echo '</li>';
		}
		echo '</ul>';
	}
	$inbox = isset( $summary['inbox_url'] ) ? (string) $summary['inbox_url'] : deltabreen_share_base_url() . '/app/inbox';
	echo '<p><a class="button" href="' . esc_url( $inbox ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the inbox in Share', 'deltabreen-file-requests' ) . '</a></p>';
}
