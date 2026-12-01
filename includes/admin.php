<?php
/**
 * The plugin's page under Settings, and the text it suggests for the site's
 * privacy policy.
 *
 * @package ShareByDeltabreen
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds Settings → Share.
 */
function deltabreen_share_admin_menu() {
	add_options_page(
		__( 'Share by DeltaBreen', 'deltabreen-file-requests' ),
		__( 'Share', 'deltabreen-file-requests' ),
		'manage_options',
		'deltabreen-file-requests',
		'deltabreen_share_admin_page'
	);
}

/**
 * The script for Settings, Share's Copy buttons, on that page alone.
 *
 * @param string $hook The admin page being drawn.
 */
function deltabreen_share_admin_scripts( $hook ) {
	if ( 'settings_page_deltabreen-file-requests' === $hook ) {
		wp_enqueue_script( 'deltabreen-share-admin' );
	}
}

/**
 * A Copy button for a shortcode or address beside it, hidden until the script shows it (without the script the text
 * can still be selected).
 *
 * @param string $text What the button copies.
 * @return string
 */
function deltabreen_share_copy_button( $text ) {
	return ' <button type="button" class="button button-small deltabreen-share-copy" data-copy="' . esc_attr( $text ) . '" data-done="' . esc_attr__( 'Copied', 'deltabreen-file-requests' ) . '" hidden>' . esc_html__( 'Copy', 'deltabreen-file-requests' ) . '</button>';
}

/**
 * Settings → Share: how to put a file request on this site.
 */
function deltabreen_share_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$base = deltabreen_share_base_url();
	$site = deltabreen_share_site_origin();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Share by DeltaBreen', 'deltabreen-file-requests' ); ?></h1>
		<p><?php esc_html_e( 'Put a Share file request on this site. Visitors send you files or answers that are encrypted in their browser, inside a frame served by Share, so this site never sees what they send.', 'deltabreen-file-requests' ); ?></p>
		<h2><?php esc_html_e( 'Get started', 'deltabreen-file-requests' ); ?></h2>
		<ol>
			<li>
				<?php
				printf(
					/* translators: %s: link to Share */
					esc_html__( 'Sign in to %s. The free plan includes one file request.', 'deltabreen-file-requests' ),
					'<a href="' . esc_url( $base . '/login?ref=wordpress-plugin' ) . '" target="_blank" rel="noopener">Share</a>'
				);
				?>
			</li>
			<li><?php esc_html_e( 'Set up encryption in Share (Settings, Encryption): choose your encryption password and save your encryption recovery code.', 'deltabreen-file-requests' ); ?></li>
			<li><?php esc_html_e( 'Under Requests, make a file request that is open to anyone with the link, and copy its link.', 'deltabreen-file-requests' ); ?></li>
			<li>
				<?php
				printf(
					/* translators: %s: this site's address, e.g. https://www.example.com */
					esc_html__( 'On the request, press Add to your website and add this site\'s address: %s', 'deltabreen-file-requests' ),
					'<code>' . esc_html( $site ) . '</code>' . deltabreen_share_copy_button( $site ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
				);
				?>
			</li>
			<li><?php esc_html_e( 'Edit the page where people should send files, add the Share file request block and paste the link. In the classic editor, use the shortcode below.', 'deltabreen-file-requests' ); ?></li>
		</ol>
		<p><code>[deltabreen_file_request link="<?php echo esc_html( $base ); ?>/r/…"]</code></p>
		<p><?php esc_html_e( 'Whoever made the request gets an email when files or answers arrive. Open them in the Share inbox: only you and the people you give access can decrypt them.', 'deltabreen-file-requests' ); ?></p>
		<?php deltabreen_share_connection_section( $base, $site ); ?>
		<?php deltabreen_share_member_section(); ?>
	</div>
	<?php
}

/**
 * Who gets their own place on a file request through the Share client's file request block, once the site is
 * connected and Share allows the block for it.
 */
function deltabreen_share_member_section() {
	if ( null === deltabreen_share_connection() ) {
		return;
	}
	$chosen = deltabreen_share_member_roles();
	deltabreen_share_publish_key();
	?>
	<h2><?php esc_html_e( 'Blocks for signed-in clients', 'deltabreen-file-requests' ); ?></h2>
	<p><?php esc_html_e( 'The Share client\'s file request block gives each person signed in to this site their own access code on a file request, so they never type one. The Share ID check block lets them start an ID check and see where it stands. Turn each on for this site in Share, under Requests, then choose here who may use them.', 'deltabreen-file-requests' ); ?></p>
	<p><?php esc_html_e( 'If anyone can register on this site, anyone can send you files or start an ID check this way. Share limits how many new people and ID checks this site asks for a day.', 'deltabreen-file-requests' ); ?></p>
	<p><?php esc_html_e( 'The Share documents block lists the files you sent each client to show here. Before you turn that on in Share, compare this site\'s security code with the one Share shows:', 'deltabreen-file-requests' ); ?></p>
	<p><code style="font-size:1.2em"><?php echo esc_html( deltabreen_share_site_code() ); ?></code></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="deltabreen_share_member_roles">
		<?php wp_nonce_field( 'deltabreen_share_member_roles' ); ?>
		<fieldset>
			<legend><?php esc_html_e( 'Roles that may use them (none ticked: everyone signed in)', 'deltabreen-file-requests' ); ?></legend>
			<?php foreach ( wp_roles()->get_names() as $slug => $name ) : ?>
				<label style="display:block"><input type="checkbox" name="roles[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $chosen, true ) ); ?>> <?php echo esc_html( translate_user_role( $name ) ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<?php submit_button( __( 'Save', 'deltabreen-file-requests' ), 'secondary', 'submit', false ); ?>
	</form>
	<?php deltabreen_share_shortcode_section(); ?>
	<?php
}

/**
 * The portal blocks' shortcodes, for the classic editor and page builders, with each request's id filled in.
 */
function deltabreen_share_shortcode_section() {
	$requests = deltabreen_share_member_shortcodes( deltabreen_share_summary() );
	?>
	<h3><?php esc_html_e( 'Without the block editor', 'deltabreen-file-requests' ); ?></h3>
	<p><?php esc_html_e( 'In the classic editor or a page builder, paste a shortcode instead of the block.', 'deltabreen-file-requests' ); ?></p>
	<ul>
		<?php if ( array() === $requests ) : ?>
			<li><?php esc_html_e( 'Share client\'s file request: make a file request for people you invite in Share, and its shortcode shows here.', 'deltabreen-file-requests' ); ?></li>
		<?php endif; ?>
		<?php foreach ( $requests as $r ) : ?>
			<li>
				<?php
				printf(
					/* translators: %s: the file request's title */
					esc_html__( 'Share client\'s file request, %s:', 'deltabreen-file-requests' ),
					'<strong>' . esc_html( $r['title'] ) . '</strong>'
				);
				?>
				<code><?php echo esc_html( $r['shortcode'] ); ?></code><?php echo deltabreen_share_copy_button( $r['shortcode'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
			</li>
		<?php endforeach; ?>
		<li><?php esc_html_e( 'Share ID check:', 'deltabreen-file-requests' ); ?> <code>[deltabreen_id_check]</code><?php echo deltabreen_share_copy_button( '[deltabreen_id_check]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></li>
		<li><?php esc_html_e( 'Share documents for a client:', 'deltabreen-file-requests' ); ?> <code>[deltabreen_documents]</code><?php echo deltabreen_share_copy_button( '[deltabreen_documents]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?></li>
	</ul>
	<p class="screen-reader-text" role="status" id="deltabreen-share-copied"></p>
	<?php
}

/**
 * Settings → Share's roles form.
 */
function deltabreen_share_handle_member_roles() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'deltabreen-file-requests' ), 403 );
	}
	check_admin_referer( 'deltabreen_share_member_roles' );
	$known = array_keys( wp_roles()->get_names() );
	$given = isset( $_POST['roles'] ) && is_array( $_POST['roles'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['roles'] ) ) : array();
	update_option( DELTABREEN_SHARE_ROLES_OPTION, array_values( array_intersect( $given, $known ) ), false );
	deltabreen_share_flash( __( 'Saved.', 'deltabreen-file-requests' ), 'success' );
	wp_safe_redirect( admin_url( 'options-general.php?page=deltabreen-file-requests' ) );
	exit;
}

/**
 * Connecting is optional: it lets the block offer the workspace's file requests
 * by name, lets this site allow itself in one click, and puts a count of what is
 * waiting on the dashboard.
 *
 * @param string $base Share's address.
 * @param string $site This site's address.
 */
function deltabreen_share_connection_section( $base, $site ) {
	$c = deltabreen_share_connection();
	?>
	<h2><?php esc_html_e( 'Connect this site (optional)', 'deltabreen-file-requests' ); ?></h2>
	<p><?php esc_html_e( 'Connected, the block lists your file requests by name, this site can allow itself to show one, and the dashboard counts what nobody has opened yet. This site never sees files, answers or who sent them.', 'deltabreen-file-requests' ); ?></p>
	<?php if ( null !== $c ) : ?>
		<p>
			<?php
			printf(
				/* translators: 1: the Share workspace's name, 2: a date */
				esc_html__( 'Connected to %1$s since %2$s.', 'deltabreen-file-requests' ),
				'<strong>' . esc_html( deltabreen_share_workspace_name( $c, deltabreen_share_summary() ) ) . '</strong>',
				esc_html( wp_date( get_option( 'date_format' ), (int) $c['connected_at'] ) )
			);
			?>
		</p>
		<?php if ( ! empty( $c['needs_reconnect'] ) ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Share no longer accepts this connection. Disconnect, then connect again with a new code.', 'deltabreen-file-requests' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="deltabreen_share_disconnect">
			<?php wp_nonce_field( 'deltabreen_share_disconnect' ); ?>
			<?php submit_button( __( 'Disconnect', 'deltabreen-file-requests' ), 'secondary', 'submit', false ); ?>
		</form>
	<?php else : ?>
		<ol>
			<li>
				<?php
				printf(
					/* translators: %s: a link that opens Share */
					esc_html__( '%s. You need to be the workspace\'s owner or an admin.', 'deltabreen-file-requests' ),
					'<a href="' . esc_url( $base . '/app/requests?connect=' . rawurlencode( $site ) . '&ref=wordpress-plugin' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get a connection code in Share', 'deltabreen-file-requests' ) . '</a>'
				);
				?>
			</li>
			<li><?php esc_html_e( 'Paste it here within 10 minutes. It works once, and only for this site.', 'deltabreen-file-requests' ); ?></li>
		</ol>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="deltabreen_share_connect">
			<?php wp_nonce_field( 'deltabreen_share_connect' ); ?>
			<label for="deltabreen-share-code"><?php esc_html_e( 'Connection code', 'deltabreen-file-requests' ); ?></label>
			<input type="text" id="deltabreen-share-code" name="code" class="regular-text code" autocomplete="off" spellcheck="false" required>
			<?php submit_button( __( 'Connect', 'deltabreen-file-requests' ), 'primary', 'submit', false ); ?>
		</form>
	<?php endif; ?>
	<?php
}

/**
 * Settings → Share's connect form.
 */
function deltabreen_share_handle_connect() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'deltabreen-file-requests' ), 403 );
	}
	check_admin_referer( 'deltabreen_share_connect' );
	$code   = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
	$result = deltabreen_share_connect( $code );
	deltabreen_share_flash( is_wp_error( $result ) ? $result->get_error_message() : __( 'Connected to Share.', 'deltabreen-file-requests' ), is_wp_error( $result ) ? 'error' : 'success' );
	wp_safe_redirect( admin_url( 'options-general.php?page=deltabreen-file-requests' ) );
	exit;
}

/**
 * Settings → Share's disconnect button.
 */
function deltabreen_share_handle_disconnect() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'deltabreen-file-requests' ), 403 );
	}
	check_admin_referer( 'deltabreen_share_disconnect' );
	deltabreen_share_disconnect();
	deltabreen_share_flash( __( 'Disconnected from Share.', 'deltabreen-file-requests' ), 'success' );
	wp_safe_redirect( admin_url( 'options-general.php?page=deltabreen-file-requests' ) );
	exit;
}

/**
 * A message for the next page this person sees.
 *
 * @param string $message What happened.
 * @param string $type    success or error.
 */
function deltabreen_share_flash( $message, $type ) {
	set_transient(
		'deltabreen_share_flash_' . get_current_user_id(),
		array(
			'message' => $message,
			'type'    => $type,
		),
		MINUTE_IN_SECONDS
	);
}

/**
 * Shows the last message, and asks for a new connection where it matters: on
 * this plugin's page and the dashboard, nowhere else.
 */
function deltabreen_share_admin_notices() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( null === $screen || ! in_array( $screen->id, array( 'dashboard', 'settings_page_deltabreen-file-requests' ), true ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$key   = 'deltabreen_share_flash_' . get_current_user_id();
	$flash = get_transient( $key );
	if ( is_array( $flash ) ) {
		delete_transient( $key );
		$class = 'error' === $flash['type'] ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( (string) $flash['message'] ) . '</p></div>';
	}
	$c = deltabreen_share_connection();
	if ( null !== $c && ! empty( $c['needs_reconnect'] ) && 'dashboard' === $screen->id ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Share no longer accepts this site\'s connection.', 'deltabreen-file-requests' ) . ' <a href="' . esc_url( admin_url( 'options-general.php?page=deltabreen-file-requests' ) ) . '">' . esc_html__( 'Connect it again', 'deltabreen-file-requests' ) . '</a></p></div>';
	}
}

/**
 * Suggests what the site's privacy policy should say about the form.
 */
function deltabreen_share_privacy_text() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'This text describes the Share file request form this plugin adds to your pages. Adjust it to how you use the form.', 'deltabreen-file-requests' ) . '</p>';
	$text .= '<p>' . esc_html__( 'Some pages on this site show a form from Share by DeltaBreen (DeltaBreen Limited, Ireland) for sending us files or answers. What you send is encrypted in your browser before it leaves your device; Share cannot read it, and neither can this website. To confirm who is sending, Share asks for your email address and emails you a code. Share also receives your IP address and browser details, as any website does, and may check that you are not an automated program (Cloudflare Turnstile).', 'deltabreen-file-requests' ) . '</p>';
	$text .= '<p>' . esc_html__( 'If you have an account on this site, a page may also list documents we sent you through Share by DeltaBreen. This site then sends your email address to Share to get them, sealed so that only this site can open their links; each opens at Share after you confirm your email address with a code.', 'deltabreen-file-requests' ) . '</p>';
	$text .= '<p>' . esc_html__( 'If you have an account on this site, a page may also let you start an ID check through Share by DeltaBreen. This site then sends your email address to Share, which emails you a code to confirm it; you photograph your ID document and take a selfie on Share\'s page, and Didit checks them. This site learns only whether the check passed, is being looked at or did not, and when.', 'deltabreen-file-requests' ) . '</p>';
	$text .= '<p>' . esc_html__( 'If you have an account on this site, a page may give you your own place on such a form. This site then sends your email address to Share to get an access code for you alone, and keeps that code in your account here until shortly before it expires. When your email address changes, your account is deleted, or you ask us to erase your personal data, this site tells Share to stop the code.', 'deltabreen-file-requests' ) . '</p>';
	$text .= '<p>' . sprintf(
		/* translators: %s: link to Share's privacy policy */
		esc_html__( 'Share\'s privacy policy: %s', 'deltabreen-file-requests' ),
		'<a href="https://share.deltabreen.eu/legal/privacy">https://share.deltabreen.eu/legal/privacy</a>'
	) . '</p>';
	wp_add_privacy_policy_content( __( 'Share by DeltaBreen', 'deltabreen-file-requests' ), wp_kses_post( $text ) );
}
