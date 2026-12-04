<?php
/**
 * Make forms, lists and a sign-up page without leaving WordPress.
 *
 * Every button here needs the `forms:manage` permission, which the owner
 * ticks when connecting ("Create forms, lists and pop-ups from WordPress").
 * The key that comes with it can CREATE a form or a list and nothing more —
 * it cannot change, rename or delete one that exists — so a site that was
 * never given it, or a stolen copy of its key, cannot rearrange the
 * workspace.
 *
 * Each handler: administrators only, a nonce, a POST, and a redirect back
 * with one of a fixed list of outcomes (notices.php). Nothing from the
 * request is echoed.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_sendbeam_create_form', 'sendbeam_handle_create_form' );
add_action( 'admin_post_sendbeam_create_page', 'sendbeam_handle_create_page' );

/**
 * May this site create forms and lists?
 *
 * @return bool
 */
function sendbeam_can_create() {
	return sendbeam_is_connected() && sendbeam_connect_granted( 'forms:manage' );
}

/**
 * The settings a new form may be put straight into.
 *
 * @return string[]
 */
function sendbeam_create_targets() {
	return array( 'default_form', 'contact_form' );
}

/**
 * The button that makes a form, for inside an existing settings form (it
 * submits a form of its own, printed in the footer, so the surrounding form
 * is not saved), or as a form of its own.
 *
 * @param string $kind   'signup' or 'contact'.
 * @param string $target A setting from sendbeam_create_targets(), or ''.
 * @param string $back   Page slug to come back to.
 * @param bool   $nested True when drawn inside another <form>.
 */
function sendbeam_create_form_button( $kind, $target = '', $back = '', $nested = true ) {
	if ( ! sendbeam_is_connected() ) {
		return;
	}
	if ( ! sendbeam_can_create() ) {
		if ( sendbeam_connected_via_connect() ) {
			printf(
				'<p class="description"><a href="%1$s">%2$s</a></p>',
				esc_url( sendbeam_connect_start_url( true ) ),
				esc_html__( 'Reconnect and tick "Create forms, lists and pop-ups" to make forms from here.', 'sendbeam' )
			);
		}
		return;
	}

	$label = 'contact' === $kind ? __( 'Create a contact form', 'sendbeam' ) : __( 'Create a sign-up form', 'sendbeam' );
	$url   = wp_nonce_url(
		add_query_arg(
			array(
				'action'        => 'sendbeam_create_form',
				'kind'          => 'contact' === $kind ? 'contact' : 'signup',
				'target'        => in_array( $target, sendbeam_create_targets(), true ) ? $target : '',
				'sendbeam_back' => sanitize_key( $back ),
			),
			admin_url( 'admin-post.php' )
		),
		'sendbeam_create_form'
	);

	if ( $nested ) {
		/*
		 * Not formaction: the surrounding settings form carries its own
		 * action=update field, and admin-post.php reads the POSTed action
		 * over the one in the URL, so the click never reached this handler.
		 * The button names a form of its own, printed after the page.
		 */
		$form_id = 'sb-create-' . ( 'contact' === $kind ? 'contact' : 'signup' ) . '-' . sanitize_key( $target );
		printf(
			'<p><button type="submit" class="sb-btn sb-btn--small sb-btn--ghost" form="%1$s">%2$s</button></p>',
			esc_attr( $form_id ),
			esc_html( $label )
		);
		$GLOBALS['sendbeam_create_forms'][ $form_id ] = $url;
		if ( ! has_action( 'admin_footer', 'sendbeam_print_create_forms' ) ) {
			add_action( 'admin_footer', 'sendbeam_print_create_forms' );
		}
		return;
	}
	printf(
		'<form method="post" action="%1$s" class="sb-inline-form"><button type="submit" class="sb-btn sb-btn--small sb-btn--ghost">%2$s</button></form>',
		esc_url( $url ),
		esc_html( $label )
	);
}

/**
 * The forms the nested create buttons submit, outside every other form.
 */
function sendbeam_print_create_forms() {
	$forms = isset( $GLOBALS['sendbeam_create_forms'] ) && is_array( $GLOBALS['sendbeam_create_forms'] ) ? $GLOBALS['sendbeam_create_forms'] : array();
	foreach ( $forms as $form_id => $url ) {
		printf( '<form id="%1$s" method="post" action="%2$s" hidden></form>', esc_attr( $form_id ), esc_url( $url ) );
	}
	$GLOBALS['sendbeam_create_forms'] = array();
}

/**
 * Where a create button should land afterwards.
 *
 * @return string
 */
function sendbeam_create_back_url() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the caller checks the nonce first.
	$back  = isset( $_REQUEST['sendbeam_back'] ) ? sanitize_key( wp_unslash( $_REQUEST['sendbeam_back'] ) ) : '';
	$pages = sendbeam_pages();
	return '' !== $back && isset( $pages[ $back ] ) ? sendbeam_page_url( $back ) : sendbeam_tab_url( 'overview' );
}

/**
 * Create a sign-up or contact form in the connected workspace.
 */
function sendbeam_handle_create_form() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'sendbeam' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'sendbeam_create_form' );
	if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '' ) ) {
		wp_die( esc_html__( 'Use the button.', 'sendbeam' ), '', array( 'response' => 405 ) );
	}

	$back = sendbeam_create_back_url();
	if ( ! sendbeam_can_create() ) {
		wp_safe_redirect( add_query_arg( 'sendbeam_created', 'noscope', $back ) );
		exit;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked above.
	$kind   = isset( $_REQUEST['kind'] ) && 'contact' === sanitize_key( wp_unslash( $_REQUEST['kind'] ) ) ? 'contact' : 'signup';
	$target = isset( $_REQUEST['target'] ) ? sanitize_key( wp_unslash( $_REQUEST['target'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( ! in_array( $target, sendbeam_create_targets(), true ) ) {
		$target = '';
	}

	$site = trim( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) );
	$site = '' !== $site ? $site : sendbeam_connect_site_host();
	$body = array( 'kind' => $kind );

	if ( 'contact' === $kind ) {
		/* translators: %s: the site name */
		$body['name'] = sprintf( __( '%s contact form', 'sendbeam' ), $site );
	} else {
		// A list of its own, named after the site, so the confirmation email
		// reads "…your subscription to Harbour Lane newsletter".
		$list    = sendbeam_api_post(
			'/api/v1/lists',
			array(
				/* translators: %s: the site name */
				'name' => sprintf( __( '%s newsletter', 'sendbeam' ), $site ),
			)
		);
		$list_id = isset( $list['data']['list']['id'] ) ? (string) $list['data']['list']['id'] : ( isset( $list['data']['id'] ) ? (string) $list['data']['id'] : '' );
		if ( ! $list['ok'] || '' === $list_id ) {
			wp_safe_redirect( add_query_arg( 'sendbeam_created', 'failed', $back ) );
			exit;
		}
		/* translators: %s: the site name */
		$body['name']    = sprintf( __( '%s sign-up', 'sendbeam' ), $site );
		$body['list_id'] = $list_id;
		// The post's category becomes a tag (placement.php: the page topic).
		$body['tag_rules'] = array(
			array(
				'field'    => 'page_topic',
				'template' => '{value}',
				'case'     => 'as_is',
			),
		);
	}

	if ( 'contact' === $kind ) {
		/*
		 * A contact form must say who gets its messages, and SendBeam only
		 * takes a workspace member's address or one on a verified sending
		 * domain. First the address the owner signed in to SendBeam with from
		 * these screens, then the person pressing the button, then the
		 * site's admin address.
		 */
		$user       = wp_get_current_user();
		$candidates = array_values(
			array_unique(
				array_filter(
					array(
						strtolower( (string) get_option( 'sendbeam_account_email', '' ) ),
						isset( $user->user_email ) ? strtolower( (string) $user->user_email ) : '',
						strtolower( (string) get_option( 'admin_email' ) ),
					),
					'is_email'
				)
			)
		);
		$made       = array( 'ok' => false );
		foreach ( $candidates as $notify ) {
			$body['notify_email'] = $notify;
			$made                 = sendbeam_api_post( '/api/v1/forms', $body );
			if ( $made['ok'] ) {
				break;
			}
		}
	} else {
		$made = sendbeam_api_post( '/api/v1/forms', $body );
	}
	$form_id = isset( $made['data']['form']['id'] ) ? strtolower( (string) $made['data']['form']['id'] ) : '';
	if ( ! $made['ok'] || ! sendbeam_is_form_id( $form_id ) ) {
		wp_safe_redirect( add_query_arg( 'sendbeam_created', 'failed', $back ) );
		exit;
	}

	sendbeam_flush_cache();
	sendbeam_remote_forms( true );

	// Put straight to use where the button was, but never over a choice already made.
	if ( '' !== $target ) {
		$settings = sendbeam_settings();
		if ( '' === trim( (string) $settings[ $target ] ) || sendbeam_form_gone( $settings[ $target ] ) ) {
			$settings[ $target ] = $form_id;
			sendbeam_write_settings( $settings );
		}
	}

	wp_safe_redirect( add_query_arg( 'sendbeam_created', 'contact' === $kind ? 'contact' : 'signup', $back ) );
	exit;
}

/**
 * Create a page with the sign-up form on it, as a draft, and open it in the
 * editor: the owner sees it, and publishes it when they are happy.
 */
function sendbeam_handle_create_page() {
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'sendbeam' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'sendbeam_create_page' );

	$settings = sendbeam_settings();
	$form     = strtolower( trim( (string) $settings['default_form'] ) );
	if ( ! sendbeam_is_form_id( $form ) ) {
		wp_safe_redirect( add_query_arg( 'sendbeam_created', 'noform', sendbeam_tab_url( 'overview' ) ) );
		exit;
	}

	$page = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'draft',
			'post_title'   => __( 'Join our newsletter', 'sendbeam' ),
			'post_content' => "<!-- wp:paragraph -->\n<p>" . esc_html__( 'Get our latest news by email. You can unsubscribe at any time.', 'sendbeam' ) . "</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[sendbeam_form]\n<!-- /wp:shortcode -->",
		),
		true
	);
	if ( is_wp_error( $page ) ) {
		wp_safe_redirect( add_query_arg( 'sendbeam_created', 'failed', sendbeam_tab_url( 'overview' ) ) );
		exit;
	}
	delete_transient( 'sendbeam_form_placed' );
	wp_safe_redirect( get_edit_post_link( $page, 'url' ) );
	exit;
}

/**
 * The "Create a sign-up page" button.
 */
function sendbeam_create_page_button() {
	if ( ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	printf( '<form method="post" action="%s" class="sb-inline-form">', esc_url( admin_url( 'admin-post.php' ) ) );
	wp_nonce_field( 'sendbeam_create_page' );
	echo '<input type="hidden" name="action" value="sendbeam_create_page" />';
	printf( '<button type="submit" class="sb-btn sb-btn--small">%s</button></form>', esc_html__( 'Create a sign-up page', 'sendbeam' ) );
}
