<?php
/**
 * A signed-in member's own place on a file request: the Share client's file
 * request block. The page itself holds nothing about the member, so a page
 * cache can never hand one member's code to the next: the block draws the same
 * empty frame for everyone, and the member's browser asks this site's REST
 * route for the frame's address. This server gets the member's access code from
 * Share with the connection's token, and keeps it in their user profile until a
 * few days before it lapses.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/** The roles whose members get a place; none listed means every signed-in user. */
const DELTABREEN_SHARE_ROLES_OPTION = 'deltabreen_share_member_roles';
/** A kept code is asked for again this long before it lapses. */
const DELTABREEN_SHARE_RENEW_BEFORE = 3 * DAY_IN_SECONDS;

/**
 * The roles allowed a place, as role slugs; empty means every signed-in user.
 *
 * @return string[]
 */
function deltabreen_share_member_roles() {
	$roles = get_option( DELTABREEN_SHARE_ROLES_OPTION, array() );
	return is_array( $roles ) ? array_values( array_filter( $roles, 'is_string' ) ) : array();
}

/**
 * Whether this person gets their own place on a request: signed in, and in a role the administrator chose.
 *
 * @param WP_User|null $user The person, or null when nobody is signed in.
 * @return bool
 */
function deltabreen_share_member_allowed( $user ) {
	if ( ! $user || empty( $user->ID ) || '' === (string) $user->user_email ) {
		return false;
	}
	$roles = deltabreen_share_member_roles();
	return empty( $roles ) || array() !== array_intersect( $roles, (array) $user->roles );
}

/**
 * The member's code for a request: the kept one while it has more than a few days left and their address has not
 * changed, else a new one from Share. A code kept for an address they no longer have is stopped in Share first.
 *
 * @param WP_User $user       The signed-in member.
 * @param string  $request_id The file request's id in Share.
 * @return array{email: string, code: string, link: string, expires: int}|WP_Error
 */
function deltabreen_share_member_code( $user, $request_id ) {
	$email = strtolower( trim( (string) $user->user_email ) );
	$kept  = get_user_meta( $user->ID, deltabreen_share_member_meta_key(), true );
	$kept  = is_array( $kept ) ? $kept : array();
	$k     = isset( $kept[ $request_id ] ) && is_array( $kept[ $request_id ] ) ? $kept[ $request_id ] : null;
	if ( null !== $k && $k['email'] === $email && (int) $k['expires'] > time() + DELTABREEN_SHARE_RENEW_BEFORE ) {
		return $k;
	}
	if ( null !== $k && $k['email'] !== $email ) {
		deltabreen_share_api( 'POST', '/website/requests/' . rawurlencode( $request_id ) . '/people/forget', array( 'email' => $k['email'] ) );
	}
	$answer = deltabreen_share_api( 'POST', '/website/requests/' . rawurlencode( $request_id ) . '/people', array( 'email' => $email ) );
	if ( is_wp_error( $answer ) ) {
		return $answer;
	}
	$expires = isset( $answer['expires_at'] ) ? strtotime( (string) $answer['expires_at'] ) : false;
	if ( empty( $answer['code'] ) || empty( $answer['link'] ) || false === $expires ) {
		return new WP_Error( 'deltabreen_share_bad_answer', __( 'Share answered in a way this plugin does not understand. Update the plugin and try again.', 'deltabreen-file-requests' ) );
	}
	$k                   = array(
		'email'   => $email,
		'code'    => (string) $answer['code'],
		'link'    => (string) $answer['link'],
		'expires' => (int) $expires,
	);
	$kept[ $request_id ] = $k;
	update_user_meta( $user->ID, deltabreen_share_member_meta_key(), $kept );
	return $k;
}

/**
 * The frame's address and the request's own page for a member: the request's link with their code after its key.
 *
 * @param array{link: string, code: string} $member A member's code, as deltabreen_share_member_code gives it.
 * @param string                            $theme  light, dark or auto.
 * @return array{src: string, page: string, origin: string}|null Null when the link is not a file request's.
 */
function deltabreen_share_member_frame( $member, $theme ) {
	$request = deltabreen_share_parse_link( $member['link'], deltabreen_share_allows_http() );
	if ( null === $request || ! preg_match( '/^[A-Z0-9-]{8,9}$/', $member['code'] ) ) {
		return null;
	}
	return array(
		'src'    => deltabreen_share_embed_src( $request, $theme ) . '.' . $member['code'],
		'page'   => deltabreen_share_page_url( $request ) . '.' . $member['code'],
		'origin' => $request['origin'],
	);
}

/**
 * Stops in Share every code this site kept for one of a member's addresses, or for all of them, and forgets them here.
 *
 * @param int         $user_id The member.
 * @param string|null $email   The address the codes were for; null for every code kept for the member.
 * @return bool Whether Share took back every one (a code it could not be told about lapses in its own time).
 */
function deltabreen_share_member_forget( $user_id, $email ) {
	$kept = get_user_meta( $user_id, deltabreen_share_member_meta_key(), true );
	if ( ! is_array( $kept ) || array() === $kept ) {
		return true;
	}
	$email   = null === $email ? null : strtolower( trim( (string) $email ) );
	$stopped = true;
	foreach ( $kept as $request_id => $k ) {
		if ( ! is_array( $k ) || ! isset( $k['email'] ) || ( null !== $email && $k['email'] !== $email ) ) {
			continue;
		}
		$answer  = deltabreen_share_api( 'POST', '/website/requests/' . rawurlencode( (string) $request_id ) . '/people/forget', array( 'email' => $k['email'] ) );
		$stopped = $stopped && ! is_wp_error( $answer );
		unset( $kept[ $request_id ] );
	}
	if ( array() === $kept ) {
		delete_user_meta( $user_id, deltabreen_share_member_meta_key() );
	} else {
		update_user_meta( $user_id, deltabreen_share_member_meta_key(), $kept );
	}
	return $stopped;
}

/**
 * A member is taken off one site of a network, or off the whole network: that site's codes for them stop. Their user
 * account, and so delete_user, stays with the network.
 *
 * @param int $user_id The member.
 * @param int $blog_id The site they were taken off.
 */
function deltabreen_share_member_removed( $user_id, $blog_id ) {
	$switched = function_exists( 'get_current_blog_id' ) && (int) $blog_id !== get_current_blog_id() && switch_to_blog( (int) $blog_id );
	$user     = get_userdata( $user_id );
	if ( $user ) {
		deltabreen_share_member_forget( $user_id, (string) $user->user_email );
	}
	if ( $switched ) {
		restore_current_blog();
	}
}

/**
 * A member's address changed: the codes for the old one stop.
 *
 * @param int     $user_id       The member.
 * @param WP_User $old_user_data Who they were before the change.
 */
function deltabreen_share_member_profile_update( $user_id, $old_user_data ) {
	$now = get_userdata( $user_id );
	if ( $now && $old_user_data && strtolower( (string) $old_user_data->user_email ) !== strtolower( (string) $now->user_email ) ) {
		deltabreen_share_member_forget( $user_id, (string) $old_user_data->user_email );
	}
}

/**
 * A member's account is being deleted: their codes stop.
 *
 * @param int $user_id The member.
 */
function deltabreen_share_member_deleted( $user_id ) {
	$user = get_userdata( $user_id );
	if ( $user ) {
		deltabreen_share_member_forget( $user_id, (string) $user->user_email );
	}
}

/**
 * The block's markup.
 *
 * @param array<string, mixed> $attributes requestId, theme, height.
 * @return string
 */
function deltabreen_share_render_member_block( $attributes ) {
	return deltabreen_share_member_markup( $attributes, true );
}

/**
 * The shortcode's markup, for the classic editor and page builders: [deltabreen_client_request id="…" theme="light"
 * height="640" redirect="/thank-you/"], with the request's id as Settings, Share lists it.
 *
 * @param array<string, string>|string $atts The shortcode's attributes.
 * @return string
 */
function deltabreen_share_member_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'id'       => '',
			'theme'    => 'light',
			'height'   => '640',
			'redirect' => '',
		),
		$atts,
		'deltabreen_client_request'
	);
	return deltabreen_share_member_markup(
		array(
			'requestId' => strtolower( trim( (string) $atts['id'] ) ),
			'theme'     => $atts['theme'],
			'height'    => $atts['height'],
			'redirect'  => $atts['redirect'],
		),
		false
	);
}

/**
 * The client's file request: the same for every visitor, signed in or not, so a page cache can keep it. The script
 * asks this site for the member's frame, or shows the sign-in link.
 *
 * @param array<string, mixed> $attributes requestId, theme, height, redirect.
 * @param bool                 $in_block   Whether it is drawn as a block, rather than by the shortcode.
 * @return string
 */
function deltabreen_share_member_markup( $attributes, $in_block ) {
	if ( is_feed() ) {
		// A client's place needs them signed in to this site, which a feed reader never is.
		return '';
	}
	$id = isset( $attributes['requestId'] ) ? (string) $attributes['requestId'] : '';
	if ( ! preg_match( '/^[0-9a-f-]{36}$/', $id ) ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		$note = $in_block ? __( 'This block needs a file request. Choose one in the block\'s settings.', 'deltabreen-file-requests' ) : __( 'This shortcode needs a file request\'s id. Copy the shortcode from Settings, Share.', 'deltabreen-file-requests' );
		return '<p class="deltabreen-share-note">' . esc_html( $note ) . '</p>';
	}
	$theme  = ( isset( $attributes['theme'] ) && in_array( $attributes['theme'], array( 'light', 'dark', 'auto' ), true ) ) ? $attributes['theme'] : 'light';
	$height = isset( $attributes['height'] ) ? max( 200, min( 4000, (int) $attributes['height'] ) ) : 640;

	wp_enqueue_script( 'deltabreen-share-view' );
	wp_enqueue_style( 'deltabreen-share-view' );

	$title   = __( 'Send your documents securely', 'deltabreen-file-requests' );
	$wrapper = array(
		'class'        => 'deltabreen-share deltabreen-share-member',
		'data-request' => $id,
		'data-theme'   => $theme,
		'data-rest'    => esc_url_raw( rest_url( 'deltabreen-share/v1/member/requests/' . $id ) ),
		'data-nonce'   => esc_url_raw( admin_url( 'admin-ajax.php?action=deltabreen_share_nonce' ) ),
	);
	$redirect = deltabreen_share_redirect_url( $attributes['redirect'] ?? '' );
	if ( '' !== $redirect ) {
		$wrapper['data-redirect'] = $redirect;
	}
	$html    = '<p class="deltabreen-share-signin" hidden>';
	$html   .= esc_html__( 'Sign in to send your documents.', 'deltabreen-file-requests' ) . ' ';
	$html   .= '<a class="wp-element-button" href="' . esc_url( wp_login_url( (string) get_permalink() ) ) . '">' . esc_html__( 'Sign in', 'deltabreen-file-requests' ) . '</a></p>';
	$html   .= '<p class="deltabreen-share-error" role="alert" hidden>' . esc_html__( 'The form could not be loaded. Reload the page to try again.', 'deltabreen-file-requests' ) . '</p>';
	$html   .= sprintf( '<iframe class="deltabreen-share-frame" title="%1$s" style="height:%2$dpx" referrerpolicy="strict-origin" hidden></iframe>', esc_attr( $title ), $height );
	$html   .= '<p class="deltabreen-share-fallback" hidden><a href="#" target="_blank" rel="noopener">' . esc_html__( 'Cannot see the form? Open it in a new tab.', 'deltabreen-file-requests' ) . '</a></p>';
	return '<div ' . deltabreen_share_wrapper( $wrapper, $in_block ) . '>' . $html . '</div>';
}

/**
 * The shortcodes Settings, Share offers for the client's file request: one for each request for people you invite.
 *
 * @param array<string, mixed>|WP_Error $summary What Share listed (deltabreen_share_summary).
 * @return array<int, array{title: string, shortcode: string}>
 */
function deltabreen_share_member_shortcodes( $summary ) {
	if ( is_wp_error( $summary ) ) {
		return array();
	}
	$out = array();
	foreach ( (array) ( $summary['requests'] ?? array() ) as $r ) {
		$id = (string) ( $r['id'] ?? '' );
		// A closed request takes nothing more, so it gets no shortcode.
		if ( 'private' === ( $r['visibility'] ?? '' ) && 'closed' !== ( $r['status'] ?? '' ) && preg_match( '/^[0-9a-f-]{36}$/', $id ) ) {
			$out[] = array(
				'title'     => (string) ( $r['title'] ?? '' ),
				'shortcode' => '[deltabreen_client_request id="' . $id . '"]',
			);
		}
	}
	return $out;
}

/**
 * What a member's page says when Share refuses, in the words of the block that asked. Share's reasons are written for
 * the firm, so a client is told only that it is busy today or not available; someone who can edit the page sees
 * Share's reason.
 *
 * WHY NOT SHARE'S STATUS AS IT IS: a 401 from Share means this site's connection failed, and passed on it would make
 * the member's page ask them to sign in again.
 *
 * @param WP_Error $error What Share, or the connection, answered.
 * @param string   $block form (the client's file request), id (the ID check) or documents.
 * @return WP_Error
 */
function deltabreen_share_member_error( $error, $block = 'form' ) {
	$data   = $error->get_error_data();
	$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 502;
	$status = 401 === $status ? 502 : $status;
	if ( current_user_can( 'edit_posts' ) ) {
		return new WP_Error( $error->get_error_code(), $error->get_error_message(), array( 'status' => $status ) );
	}
	if ( 'id' === $block ) {
		$message = 429 === $status ? __( 'This site has started as many ID checks as it can today. Try again tomorrow.', 'deltabreen-file-requests' ) : __( 'ID checks are not available right now. Try again later.', 'deltabreen-file-requests' );
	} elseif ( 'documents' === $block ) {
		$message = 429 === $status ? __( 'Too many people asked for their documents today. Try again tomorrow.', 'deltabreen-file-requests' ) : __( 'Your documents cannot be shown right now. Try again later.', 'deltabreen-file-requests' );
	} else {
		$message = 429 === $status ? __( 'Too many people asked for this form today. Try again tomorrow.', 'deltabreen-file-requests' ) : __( 'This form is not available right now. Try again later.', 'deltabreen-file-requests' );
	}
	return new WP_Error( 'deltabreen_share_unavailable', $message, array( 'status' => $status ) );
}

/**
 * This browser's REST nonce, or null when nobody is signed in. Asked for by the block's script, since the page it
 * runs on may have come from a cache.
 *
 * WHY NOT WORDPRESS'S OWN rest-nonce ACTION: it answers 400 to anyone not signed in, which every signed-out
 * visitor's browser then reports as an error in its console.
 */
function deltabreen_share_ajax_nonce() {
	nocache_headers();
	wp_send_json( array( 'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : null ) );
}

/**
 * A block's wrapper attributes as HTML: WordPress's own inside a block, which adds the block's classes and alignment,
 * else these alone.
 *
 * WHY NOT ALWAYS WORDPRESS'S: a shortcode is drawn outside any block, where get_block_wrapper_attributes reads the
 * block being drawn, finds none, and PHP 8 warns on every page that shows it.
 *
 * @param array<string, string> $attrs    Name => value.
 * @param bool                  $in_block Whether a block is being drawn.
 * @return string
 */
function deltabreen_share_wrapper( $attrs, $in_block ) {
	return $in_block && function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes( $attrs ) : deltabreen_share_attrs( $attrs );
}

/**
 * Attributes as HTML, for when WordPress's block wrapper is not there.
 *
 * @param array<string, string> $attrs Name => value.
 * @return string
 */
function deltabreen_share_attrs( $attrs ) {
	$out = array();
	foreach ( $attrs as $name => $value ) {
		$out[] = $name . '="' . esc_attr( $value ) . '"';
	}
	return implode( ' ', $out );
}
