<?php
/**
 * Files the firm sent a signed-in client, shown on this site (the Share
 * documents block). Share never holds a file's key, so it cannot give this site
 * a link: this site keeps a key pair of its own, gives Share the public half,
 * and the firm's browser seals each person's personal link to it. Share keeps
 * the sealed copies and can open none of them; this server opens a member's and
 * shows them only to that member. Each link still asks the member to confirm
 * their email with a code before anything opens.
 *
 * Before the firm sends anything here, someone compares this site's security
 * code (shown under Settings, Share) with the one Share shows.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/** This site's key pair, base64, kept across reconnects so what was sealed to it still opens. */
const DELTABREEN_SHARE_SITE_KEY = 'deltabreen_share_site_key';
/** The connection this site last gave its public key to. */
const DELTABREEN_SHARE_KEY_SENT = 'deltabreen_share_key_sent';

/**
 * This site's key pair, made the first time it is needed and never sent anywhere but its public half.
 *
 * @return array{secret: string, public: string}
 */
function deltabreen_share_site_keypair() {
	$k = get_option( DELTABREEN_SHARE_SITE_KEY );
	if ( is_array( $k ) && ! empty( $k['secret'] ) && ! empty( $k['public'] ) ) {
		return $k;
	}
	$pair = sodium_crypto_box_keypair();
	$k    = array(
		'secret' => base64_encode( sodium_crypto_box_secretkey( $pair ) ),
		'public' => base64_encode( sodium_crypto_box_publickey( $pair ) ),
	);
	// Two requests at once keep whichever was stored first.
	if ( ! add_option( DELTABREEN_SHARE_SITE_KEY, $k, '', false ) ) {
		$stored = get_option( DELTABREEN_SHARE_SITE_KEY );
		return is_array( $stored ) ? $stored : $k;
	}
	return $k;
}

/**
 * The code people compare, out loud or side by side, before the firm sends files here: 100 bits of SHA-256 over the
 * public key in four groups of five Crockford letters, as Share works it out (web/src/crypto/keyring.ts).
 *
 * @param string $public_key The raw 32-byte public key.
 * @return string
 */
function deltabreen_share_security_code( $public_key ) {
	$h    = hash( 'sha256', 'SBD1-key-fingerprint' . $public_key, true );
	$bits = '';
	for ( $i = 0; $i < 13; $i++ ) {
		$bits .= str_pad( decbin( ord( $h[ $i ] ) ), 8, '0', STR_PAD_LEFT );
	}
	$alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
	$out      = '';
	for ( $i = 0; $i < 100; $i += 5 ) {
		$out .= $alphabet[ bindec( substr( $bits, $i, 5 ) ) ];
	}
	return implode( '-', str_split( $out, 5 ) );
}

/**
 * This site's security code, for Settings, Share.
 *
 * @return string
 */
function deltabreen_share_site_code() {
	$k = deltabreen_share_site_keypair();
	return deltabreen_share_security_code( (string) base64_decode( $k['public'], true ) );
}

/**
 * Gives Share this site's public key, once for each connection; Share takes the same key again as no change. Called
 * from Settings, Share, where connecting lands and where the security code is read.
 */
function deltabreen_share_publish_key() {
	$c = deltabreen_share_connection();
	if ( null === $c || get_option( DELTABREEN_SHARE_KEY_SENT ) === $c['client_id'] ) {
		return;
	}
	$k      = deltabreen_share_site_keypair();
	$result = deltabreen_share_api( 'PUT', '/website/key', array( 'public_key' => $k['public'] ) );
	if ( ! is_wp_error( $result ) ) {
		update_option( DELTABREEN_SHARE_KEY_SENT, $c['client_id'], false );
	}
}

/**
 * The origins a delivered link may point at: Share's, and the workspace's own Share address the request links use.
 *
 * WHY THIS EXISTS: anyone holding this site's public key can seal something to it, Share included, so what opens is
 * not proof the firm sent it. A link that leads anywhere but Share is never shown.
 *
 * @return string[]
 */
function deltabreen_share_link_origins() {
	$origins = array( strtolower( deltabreen_share_base_url() ) );
	$summary = deltabreen_share_summary();
	if ( ! is_wp_error( $summary ) ) {
		foreach ( (array) ( $summary['requests'] ?? array() ) as $r ) {
			$parsed = deltabreen_share_parse_link( (string) ( $r['link'] ?? '' ), deltabreen_share_allows_http() );
			if ( null !== $parsed ) {
				$origins[] = strtolower( $parsed['origin'] );
			}
		}
	}
	return array_values( array_unique( $origins ) );
}

/**
 * One delivery opened and checked: for this member, this share, a link to Share; null for anything else.
 *
 * @param array<string, mixed> $row     What Share listed: id, share_id, sealed, created_at, expires_at.
 * @param string               $pair    This site's key pair, as sodium takes it.
 * @param string               $email   The signed-in member's address.
 * @param string[]             $origins Where a link may lead.
 * @return array<string, mixed>|null
 */
function deltabreen_share_open_delivery( $row, $pair, $email, $origins ) {
	$sealed = base64_decode( (string) ( $row['sealed'] ?? '' ), true );
	if ( false === $sealed || strlen( $sealed ) < 49 ) {
		return null;
	}
	$plain = sodium_crypto_box_seal_open( $sealed, $pair );
	$c     = false === $plain ? null : json_decode( $plain, true );
	if ( ! is_array( $c ) || 'SBD1-site-delivery' !== ( $c['kind'] ?? null ) || 1 !== ( $c['v'] ?? null ) ) {
		return null;
	}
	// Named for this share and this person, so a copy moved to another row or member shows nowhere.
	if ( ( $c['share_id'] ?? null ) !== ( $row['share_id'] ?? '' ) || strtolower( (string) ( $c['email'] ?? '' ) ) !== $email ) {
		return null;
	}
	$link = (string) ( $c['link'] ?? '' );
	if ( ! preg_match( '~^(https?://[A-Za-z0-9.-]+(?::[0-9]{1,5})?)/s/[A-Za-z0-9_-]{16}\?r=[A-Za-z0-9_%-]{1,64}#[A-Za-z0-9_.-]{20,200}$~', $link, $m ) || ! in_array( strtolower( $m[1] ), $origins, true ) ) {
		return null;
	}
	$files = array();
	foreach ( (array) ( $c['files'] ?? array() ) as $f ) {
		if ( is_array( $f ) && isset( $f['name'] ) && is_string( $f['name'] ) ) {
			$files[] = array(
				'name' => mb_substr( $f['name'], 0, 255 ),
				'size' => isset( $f['size'] ) ? (int) $f['size'] : 0,
			);
		}
	}
	return array(
		'files'      => $files,
		'more'       => max( 0, (int) ( $c['more'] ?? 0 ) ),
		'link'       => $link,
		'sent_at'    => isset( $c['sent_at'] ) && is_string( $c['sent_at'] ) ? $c['sent_at'] : null,
		'expires_at' => (string) ( $row['expires_at'] ?? '' ),
	);
}

/**
 * What the firm sent the signed-in member through this site, opened here. Never cached: it holds their links.
 *
 * @return WP_REST_Response|WP_Error
 */
function deltabreen_share_rest_deliveries() {
	$email  = deltabreen_share_member_email();
	$answer = deltabreen_share_api( 'POST', '/website/deliveries', array( 'email' => $email ) );
	if ( is_wp_error( $answer ) ) {
		return deltabreen_share_member_error( $answer, 'documents' );
	}
	$k       = deltabreen_share_site_keypair();
	$pair    = sodium_crypto_box_keypair_from_secretkey_and_publickey( (string) base64_decode( $k['secret'], true ), (string) base64_decode( $k['public'], true ) );
	$origins = deltabreen_share_link_origins();
	$out     = array();
	foreach ( (array) ( $answer['deliveries'] ?? array() ) as $row ) {
		$opened = is_array( $row ) ? deltabreen_share_open_delivery( $row, $pair, $email, $origins ) : null;
		if ( null !== $opened ) {
			$out[] = $opened;
		}
	}
	return deltabreen_share_no_store( array( 'deliveries' => $out ) );
}

/**
 * The block's markup.
 *
 * @return string
 */
function deltabreen_share_render_deliveries_block() {
	return deltabreen_share_deliveries_markup( true );
}

/**
 * The shortcode's markup, for the classic editor and page builders: [deltabreen_documents].
 *
 * @return string
 */
function deltabreen_share_deliveries_shortcode() {
	return deltabreen_share_deliveries_markup( false );
}

/**
 * The documents: the same for every visitor; the list is filled in for the signed-in member by the script.
 *
 * @param bool $in_block Whether it is drawn as a block, rather than by the shortcode.
 * @return string
 */
function deltabreen_share_deliveries_markup( $in_block ) {
	if ( is_feed() ) {
		// It shows a signed-in client their own, and a feed reader is never signed in.
		return '';
	}
	wp_enqueue_script( 'deltabreen-share-view' );
	wp_enqueue_style( 'deltabreen-share-view' );
	$wrapper = array(
		'class'      => 'deltabreen-share deltabreen-share-deliveries',
		'data-rest'  => esc_url_raw( rest_url( 'deltabreen-share/v1/member/deliveries' ) ),
		'data-nonce' => esc_url_raw( admin_url( 'admin-ajax.php?action=deltabreen_share_nonce' ) ),
		/* translators: %d: how many more files the delivery holds */
		'data-more'  => __( 'and %d more', 'deltabreen-file-requests' ),
		/* translators: %s: a date */
		'data-until' => __( 'Open until %s', 'deltabreen-file-requests' ),
		/* translators: %s: the date the firm sent the files */
		'data-sent'  => __( 'Sent %s', 'deltabreen-file-requests' ),
	);
	$html    = '<p class="deltabreen-share-signin" hidden>' . esc_html__( 'Sign in to see the documents sent to you.', 'deltabreen-file-requests' ) . ' ';
	$html   .= '<a class="wp-element-button" href="' . esc_url( wp_login_url( (string) get_permalink() ) ) . '">' . esc_html__( 'Sign in', 'deltabreen-file-requests' ) . '</a></p>';
	$html   .= '<ul class="deltabreen-share-list" hidden></ul>';
	$html   .= '<p class="deltabreen-share-empty" hidden>' . esc_html__( 'Nothing has been sent to you here yet.', 'deltabreen-file-requests' ) . '</p>';
	$html   .= '<p class="deltabreen-share-note-open" hidden>' . esc_html__( 'Each opens on a secure page from Share by DeltaBreen, after you confirm your email address with a code.', 'deltabreen-file-requests' ) . '</p>';
	$html   .= '<p class="deltabreen-share-error" role="alert" hidden>' . esc_html__( 'Your documents could not be loaded. Reload the page to try again.', 'deltabreen-file-requests' ) . '</p>';
	return '<div ' . deltabreen_share_wrapper( $wrapper, $in_block ) . '>' . $html . '</div>';
}
