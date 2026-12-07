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
 * The site's name as forms and lists are named after it: its title, else its host.
 *
 * @return string
 */
function sendbeam_create_site_name() {
	$site = trim( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) );
	return '' !== $site ? $site : sendbeam_connect_site_host();
}

/**
 * Make a list in the connected workspace.
 *
 * @param string $name The list's name.
 * @return array{ok:bool,id:string,error:string}
 */
function sendbeam_create_list( $name ) {
	$list = sendbeam_api_post( '/api/v1/lists', array( 'name' => (string) $name ) );
	$id   = isset( $list['data']['list']['id'] ) ? (string) $list['data']['list']['id'] : ( isset( $list['data']['id'] ) ? (string) $list['data']['id'] : '' );
	if ( ! $list['ok'] || '' === $id ) {
		return array(
			'ok'    => false,
			'id'    => '',
			'error' => ! empty( $list['error'] ) ? (string) $list['error'] : sprintf( 'HTTP %d', (int) $list['status'] ),
		);
	}
	sendbeam_flush_cache();
	return array(
		'ok'    => true,
		'id'    => $id,
		'error' => '',
	);
}

/**
 * Who a new contact form may send its messages to, best first.
 *
 * SendBeam only takes a workspace member's address or one on a verified
 * sending domain. First the address the owner signed in to SendBeam with
 * from these screens, then the person pressing the button, then the site's
 * admin address.
 *
 * @return string[]
 */
function sendbeam_contact_notify_candidates() {
	$user = wp_get_current_user();
	return array_values(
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
}

/**
 * Make a sign-up or contact form in the connected workspace.
 *
 * @param string $kind    'signup' or 'contact'.
 * @param string $name    The form's name.
 * @param string $list_id For a sign-up form, the list it adds people to.
 * @param string $notify  For a contact form, the address to send messages to; '' tries the usual ones in turn.
 * @return array{ok:bool,id:string,notify:string,error:string}
 */
function sendbeam_create_remote_form( $kind, $name, $list_id = '', $notify = '' ) {
	$body = array(
		'kind' => 'contact' === $kind ? 'contact' : 'signup',
		'name' => (string) $name,
	);
	$made = array(
		'ok'     => false,
		'status' => 0,
		'error'  => '',
	);
	$used = '';

	if ( 'contact' === $body['kind'] ) {
		$candidates = '' !== $notify ? array( strtolower( (string) $notify ) ) : sendbeam_contact_notify_candidates();
		foreach ( $candidates as $address ) {
			$body['notify_email'] = $address;
			$made                 = sendbeam_api_post( '/api/v1/forms', $body );
			if ( $made['ok'] ) {
				$used = $address;
				break;
			}
		}
	} else {
		$body['list_id'] = (string) $list_id;
		// The post's category becomes a tag (placement.php: the page topic).
		$body['tag_rules'] = array(
			array(
				'field'    => 'page_topic',
				'template' => '{value}',
				'case'     => 'as_is',
			),
		);
		$made              = sendbeam_api_post( '/api/v1/forms', $body );
	}

	$form_id = isset( $made['data']['form']['id'] ) ? strtolower( (string) $made['data']['form']['id'] ) : '';
	if ( ! $made['ok'] || ! sendbeam_is_form_id( $form_id ) ) {
		return array(
			'ok'     => false,
			'id'     => '',
			'notify' => '',
			'error'  => ! empty( $made['error'] ) ? (string) $made['error'] : sprintf( 'HTTP %d', (int) $made['status'] ),
		);
	}

	sendbeam_flush_cache();
	sendbeam_remote_forms( true );
	return array(
		'ok'     => true,
		'id'     => $form_id,
		'notify' => $used,
		'error'  => '',
	);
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

	$site = sendbeam_create_site_name();
	if ( 'contact' === $kind ) {
		/* translators: %s: the site name */
		$made = sendbeam_create_remote_form( 'contact', sprintf( __( '%s contact form', 'sendbeam' ), $site ) );
	} else {
		// A list of its own, named after the site, so the confirmation email
		// reads "…your subscription to Harbour Lane newsletter".
		/* translators: %s: the site name */
		$list = sendbeam_create_list( sprintf( __( '%s newsletter', 'sendbeam' ), $site ) );
		/* translators: %s: the site name */
		$made = $list['ok'] ? sendbeam_create_remote_form( 'signup', sprintf( __( '%s sign-up', 'sendbeam' ), $site ), $list['id'] ) : $list;
	}
	if ( ! $made['ok'] ) {
		wp_safe_redirect( add_query_arg( 'sendbeam_created', 'failed', $back ) );
		exit;
	}
	$form_id = $made['id'];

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
