<?php
/**
 * Create a SendBeam account, or sign in, without leaving wp-admin.
 *
 * The Connect pop-up (connect.php) took people out to sendbeam.io to sign up,
 * answer the set-up questions and approve the site. This draws those screens
 * here instead; the pop-up stays as the fallback for anything this cannot do
 * (a passkey or single sign-on, a site SendBeam cannot reach, the path being
 * switched off).
 *
 * What keeps it safe, on this side:
 *
 *  - Only an administrator (manage_options), with a nonce, can start or finish.
 *  - SendBeam checks this site is real before showing any screen: the server
 *    opens a session, and SendBeam calls back to /wp-json/sendbeam/v1/connect-proof
 *    for a one-time answer only this site holds. The answer is random, lives
 *    five minutes, is handed over once and then deleted; the request never
 *    carried it, only its SHA-256.
 *  - The `state` that binds the connection is minted and kept here, per user,
 *    exactly as for the pop-up, and the grant is swapped for the key by THIS
 *    server (sendbeam_connect_exchange). The key never reaches the browser.
 *  - The browser holds only SendBeam's sealed, short-lived tokens, which work
 *    from this site's own address and nowhere else.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'sendbeam_native_register_routes' );
add_action( 'wp_ajax_sendbeam_native_begin', 'sendbeam_native_begin' );
add_action( 'wp_ajax_sendbeam_native_finish', 'sendbeam_native_finish' );

/** How long the one-time answer to SendBeam's check is kept. */
const SENDBEAM_NATIVE_PROOF_TTL = 5 * MINUTE_IN_SECONDS;

/**
 * The transient holding the answer for one connection, keyed by the hash of its state.
 *
 * @param string $state_hash SHA-256 of the state, lowercase hex.
 * @return string
 */
function sendbeam_native_proof_key( $state_hash ) {
	return 'sendbeam_nproof_' . $state_hash;
}

/**
 * The check address SendBeam calls. Public, because SendBeam is not signed in
 * to this site; it reveals nothing without the hash of a live state, and
 * each answer is given once.
 */
function sendbeam_native_register_routes() {
	register_rest_route(
		'sendbeam/v1',
		'/connect-proof',
		array(
			'methods'             => 'GET',
			'callback'            => 'sendbeam_native_proof',
			'permission_callback' => '__return_true',
			'args'                => array(
				'sendbeam_state_hash' => array(
					'type'     => 'string',
					'required' => true,
				),
			),
		)
	);
}

/**
 * Answer SendBeam's check, once.
 *
 * @param WP_REST_Request $request The request.
 * @return WP_REST_Response
 */
function sendbeam_native_proof( $request ) {
	$hash = strtolower( (string) $request->get_param( 'sendbeam_state_hash' ) );
	$none = new WP_REST_Response( array( 'proof' => null ), 404 );
	$none->header( 'Cache-Control', 'no-store' );
	if ( ! preg_match( '/^[a-f0-9]{64}$/', $hash ) ) {
		return $none;
	}
	$key   = sendbeam_native_proof_key( $hash );
	$proof = get_transient( $key );
	delete_transient( $key );
	if ( ! is_string( $proof ) || '' === $proof ) {
		return $none;
	}
	$response = new WP_REST_Response( array( 'proof' => $proof ), 200 );
	$response->header( 'Cache-Control', 'no-store' );
	$response->header( 'X-Robots-Tag', 'noindex' );
	return $response;
}

/**
 * Refuse anyone who may not connect this site. Ends the request.
 */
function sendbeam_native_guard() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do that.', 'sendbeam' ) ), 403 );
	}
	check_ajax_referer( 'sendbeam_native', 'nonce' );
	if ( sendbeam_key_in_config() ) {
		wp_send_json_error( array( 'message' => __( 'This site uses the key in wp-config.php.', 'sendbeam' ) ), 409 );
	}
}

/**
 * Step one, from the panel's script: open a session with SendBeam.
 *
 * Answers { native: true, session_token, check_url, api } when the screens
 * here can be used, or { native: false, message } when the pop-up must be.
 */
function sendbeam_native_begin() {
	sendbeam_native_guard();

	$origin = sendbeam_connect_site_origin();
	if ( '' === $origin || ! sendbeam_connect_origin_ok( $origin ) ) {
		wp_send_json_success( array( 'native' => false ) );
	}

	$raw = array();
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in sendbeam_native_guard().
	if ( isset( $_POST['scopes'] ) && is_array( $_POST['scopes'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in sendbeam_native_guard().
		$raw = array_map( 'sanitize_text_field', wp_unslash( $_POST['scopes'] ) );
	}
	$scopes = sendbeam_connect_clean_scopes( $raw );

	$state = wp_generate_password( 43, false, false );
	$proof = wp_generate_password( 43, false, false );
	$hash  = hash( 'sha256', $state );

	// The same pending connection the pop-up keeps, marked as this kind, so
	// the pop-up's return can never finish it and this can never finish that.
	set_transient(
		sendbeam_connect_transient_key( get_current_user_id() ),
		array(
			'state'  => $state,
			'scopes' => $scopes,
			'popup'  => 0,
			'native' => 1,
		),
		SENDBEAM_CONNECT_TTL
	);
	set_transient( sendbeam_native_proof_key( $hash ), $proof, SENDBEAM_NATIVE_PROOF_TTL );

	$user = wp_get_current_user();
	$name = trim( (string) get_bloginfo( 'name' ) );
	$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 80 ) : substr( $name, 0, 80 );

	$response = wp_remote_post(
		sendbeam_app_url() . '/api/v1/connect/wordpress/session',
		array(
			'timeout' => 20,
			'headers' => array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
				'User-Agent'   => 'SendBeam-WordPress/' . SENDBEAM_VERSION . ' (' . $origin . ')',
			),
			'body'    => wp_json_encode(
				array(
					'site_url'     => $origin,
					'site_name'    => $name,
					'email'        => isset( $user->user_email ) ? (string) $user->user_email : '',
					'state'        => $state,
					'scopes'       => $scopes,
					'sending_host' => sendbeam_connect_current_sending_host(),
					'proof_url'    => rest_url( 'sendbeam/v1/connect-proof' ),
					'proof_hash'   => hash( 'sha256', $proof ),
				)
			),
		)
	);
	// Spent or not, the answer is no use after this request.
	delete_transient( sendbeam_native_proof_key( $hash ) );

	$data = is_wp_error( $response ) ? array() : json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) || empty( $data['session_token'] ) || ! is_string( $data['session_token'] ) ) {
		/*
		 * Take back only the pending connection this request made. The owner
		 * may already have pressed Connect while SendBeam was answering, and
		 * the pop-up's pending connection is the one that must now survive.
		 */
		$pending_key = sendbeam_connect_transient_key( get_current_user_id() );
		$pending     = get_transient( $pending_key );
		if ( is_array( $pending ) && ! empty( $pending['native'] ) && isset( $pending['state'] ) && hash_equals( (string) $pending['state'], $state ) ) {
			delete_transient( $pending_key );
		}
		wp_send_json_success(
			array(
				'native'  => false,
				'message' => is_array( $data ) && ! empty( $data['message'] ) ? sanitize_text_field( (string) $data['message'] ) : '',
			)
		);
	}

	$app   = sendbeam_app_url();
	$check = isset( $data['check_url'] ) && is_string( $data['check_url'] ) && 0 === strpos( $data['check_url'], $app . '/' ) ? $data['check_url'] : $app . '/connect/wordpress/check';

	wp_send_json_success(
		array(
			'native'        => true,
			'session_token' => $data['session_token'],
			'check_url'     => esc_url_raw( $check ),
			'api'           => $app,
		)
	);
}

/**
 * Step two: the screens got a grant. Swap it for the key, server to server,
 * against the state this server kept. Single use either way.
 */
function sendbeam_native_finish() {
	sendbeam_native_guard();

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in sendbeam_native_guard().
	$grant = isset( $_POST['grant'] ) ? sanitize_text_field( wp_unslash( $_POST['grant'] ) ) : '';

	$key    = sendbeam_connect_transient_key( get_current_user_id() );
	$stored = get_transient( $key );
	delete_transient( $key );

	if ( ! is_array( $stored ) || empty( $stored['native'] ) || empty( $stored['state'] ) ) {
		wp_send_json_error( array( 'message' => __( 'This connection was left too long, or was started somewhere else. Nothing was changed. Press Connect again.', 'sendbeam' ) ), 410 );
	}
	if ( ! preg_match( '/^[A-Za-z0-9_\-]{20,128}$/', $grant ) ) {
		wp_send_json_error( array( 'message' => __( 'SendBeam did not send anything this site could use. Nothing was changed.', 'sendbeam' ) ), 400 );
	}

	$result = sendbeam_connect_exchange( $grant, (string) $stored['state'] );
	if ( ! $result['ok'] ) {
		wp_send_json_error( array( 'message' => $result['error'] ), 502 );
	}

	/*
	 * The address the owner signed up or signed in with here. Not a secret,
	 * and only a suggestion: SendBeam still checks it belongs to a member
	 * before a contact form will send its messages there (create.php).
	 */
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in sendbeam_native_guard().
	$account_email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	if ( is_email( $account_email ) ) {
		update_option( 'sendbeam_account_email', strtolower( $account_email ), false );
	}

	/** This action is documented in includes/connect.php. */
	do_action( 'sendbeam_connect_result', true, '' );

	wp_send_json_success(
		array(
			'workspace' => $result['workspace'],
			'next'      => sendbeam_tab_url( 'overview' ),
		)
	);
}

/**
 * What the screens prefill, from this site. Nothing is sent until the owner presses Connect.
 *
 * @return array
 */
function sendbeam_native_prefill() {
	$user = wp_get_current_user();
	$name = trim( (string) get_bloginfo( 'name' ) );
	return array(
		'email'    => isset( $user->user_email ) ? (string) $user->user_email : '',
		'fullName' => isset( $user->display_name ) && ! preg_match( '/^[^@\s]+@/', (string) $user->display_name ) && (string) $user->display_name !== (string) $user->user_login ? (string) $user->display_name : '',
		'business' => $name,
		'website'  => home_url( '/' ),
		'shop'     => class_exists( 'WooCommerce' ),
		'host'     => sendbeam_connect_site_host(),
		'country'  => sendbeam_native_country(),
	);
}

/**
 * The shop's country when WooCommerce knows it, else the site language's.
 *
 * @return string Two-letter code, or ''.
 */
function sendbeam_native_country() {
	$base = (string) get_option( 'woocommerce_default_country', '' );
	if ( preg_match( '/^([A-Z]{2})/', $base, $m ) ) {
		return $m[1];
	}
	if ( preg_match( '/_([A-Z]{2})$/', (string) get_locale(), $m ) ) {
		return $m[1];
	}
	return '';
}

/**
 * The screens' container, drawn into the Connect panel. Without script the
 * pop-up form below it is all there is, as before.
 */
function sendbeam_native_panel() {
	printf(
		'<div id="sb-native" class="sb-native" hidden data-ajax="%1$s" data-nonce="%2$s" data-prefill="%3$s"></div>',
		esc_url( admin_url( 'admin-ajax.php' ) ),
		esc_attr( wp_create_nonce( 'sendbeam_native' ) ),
		esc_attr( wp_json_encode( sendbeam_native_prefill() ) )
	);
}

/**
 * Load the screens' script and style on the plugin's own pages.
 */
function sendbeam_native_enqueue() {
	wp_enqueue_script( 'sendbeam-connect-native', plugins_url( 'assets/connect-native.js', SENDBEAM_FILE ), array( 'wp-i18n' ), SENDBEAM_VERSION, true );
	wp_set_script_translations( 'sendbeam-connect-native', 'sendbeam', sendbeam_script_i18n_path() );
	wp_enqueue_style( 'sendbeam-connect-native', plugins_url( 'assets/connect-native.css', SENDBEAM_FILE ), array(), SENDBEAM_VERSION );
}
