<?php
/**
 * WordPress's personal data tools (Tools, Export Personal Data and Erase Personal Data): what this site keeps about a
 * person for Share is the access codes it got for them on file requests, by address and by when each lapses.
 * Exporting lists them without the codes; erasing stops them in Share and forgets them here. What the person sent
 * through Share stays in the firm's Share workspace, which this site cannot read or remove.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the exporter.
 *
 * @param array<string, array<string, mixed>> $exporters The exporters WordPress knows.
 * @return array<string, array<string, mixed>>
 */
function deltabreen_share_privacy_exporters( $exporters ) {
	$exporters['deltabreen-file-requests'] = array(
		'exporter_friendly_name' => __( 'Share by DeltaBreen', 'deltabreen-file-requests' ),
		'callback'               => 'deltabreen_share_privacy_export',
	);
	return $exporters;
}

/**
 * Adds the eraser.
 *
 * @param array<string, array<string, mixed>> $erasers The erasers WordPress knows.
 * @return array<string, array<string, mixed>>
 */
function deltabreen_share_privacy_erasers( $erasers ) {
	$erasers['deltabreen-file-requests'] = array(
		'eraser_friendly_name' => __( 'Share by DeltaBreen', 'deltabreen-file-requests' ),
		'callback'             => 'deltabreen_share_privacy_erase',
	);
	return $erasers;
}

/**
 * The access codes this site keeps for the person with this address, one item each.
 *
 * WHY THE CODE ITSELF IS LEFT OUT: it works like a password on the file request, and an export is a file that gets
 * emailed and downloaded.
 *
 * @param string $email The address the export is for.
 * @return array{data: array<int, array<string, mixed>>, done: bool}
 */
function deltabreen_share_privacy_export( $email ) {
	$user = get_user_by( 'email', $email );
	$kept = $user ? get_user_meta( $user->ID, deltabreen_share_member_meta_key(), true ) : array();
	$data = array();
	foreach ( is_array( $kept ) ? $kept : array() as $request_id => $k ) {
		if ( ! is_array( $k ) ) {
			continue;
		}
		$data[] = array(
			'group_id'          => 'deltabreen-share',
			'group_label'       => __( 'Share file requests', 'deltabreen-file-requests' ),
			'group_description' => __( 'The access codes this site keeps for you on Share file requests, so you never type one. The codes themselves are left out, because each works like a password.', 'deltabreen-file-requests' ),
			'item_id'           => 'deltabreen-share-' . $request_id,
			'data'              => array(
				array(
					'name'  => __( 'File request', 'deltabreen-file-requests' ),
					'value' => (string) $request_id,
				),
				array(
					'name'  => __( 'Email address', 'deltabreen-file-requests' ),
					'value' => (string) ( $k['email'] ?? '' ),
				),
				array(
					'name'  => __( 'Kept until', 'deltabreen-file-requests' ),
					'value' => isset( $k['expires'] ) ? gmdate( 'Y-m-d', (int) $k['expires'] ) : '',
				),
			),
		);
	}
	return array(
		'data' => $data,
		'done' => true,
	);
}

/**
 * Stops in Share every access code this site kept for the person with this address, and forgets them here.
 *
 * @param string $email The address to erase.
 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
 */
function deltabreen_share_privacy_erase( $email ) {
	$user = get_user_by( 'email', $email );
	$kept = $user ? get_user_meta( $user->ID, deltabreen_share_member_meta_key(), true ) : array();
	if ( ! $user || ! is_array( $kept ) || array() === $kept ) {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
	$stopped  = deltabreen_share_member_forget( $user->ID, null );
	$messages = array( __( 'What this person sent through Share stays in your Share workspace. Delete it there if you need to.', 'deltabreen-file-requests' ) );
	if ( ! $stopped ) {
		$messages[] = __( 'Share could not be reached, so the access codes this site kept stop working only when they lapse, within 30 days.', 'deltabreen-file-requests' );
	}
	return array(
		'items_removed'  => true,
		'items_retained' => false,
		'messages'       => $messages,
		'done'           => true,
	);
}
