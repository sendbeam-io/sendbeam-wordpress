<?php
/**
 * Email new posts to subscribers: one SendBeam RSS feed for this site's posts.
 *
 * The site never sends anything itself. It asks SendBeam to watch the site's
 * own feed and email new posts — as each one is published, or as a daily or
 * weekly round-up — to everyone or to one list. SendBeam keeps the schedule,
 * so nothing here depends on WP-Cron or on someone visiting the site.
 *
 * The key needs the `posts:email` permission, which the owner ticks when
 * connecting ("Email this site's new posts to your subscribers"). That
 * permission reaches only feeds on this site's own address: it cannot read or
 * change any other feed or campaign in the workspace.
 *
 * Switching it on never emails old posts: the feed starts from the newest
 * post that exists now, and the first email is the next post published.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

const SENDBEAM_POSTS_EMAIL_OPTION = 'sendbeam_posts_email';
const SENDBEAM_POSTS_EMAIL_CACHE  = 'sendbeam_posts_email_feed';

add_action( 'admin_post_sendbeam_posts_email', 'sendbeam_handle_posts_email' );

/**
 * A PATCH or DELETE on the SendBeam API with the saved key.
 *
 * @param string     $method PATCH or DELETE.
 * @param string     $path   Path beginning with a slash.
 * @param array|null $body   Payload, for PATCH.
 * @return array{ok:bool,status:int,data:array<mixed>,error:string}
 */
function sendbeam_api_call( $method, $path, $body = null ) {
	$key = sendbeam_api_key();
	if ( '' === $key || ! in_array( $method, array( 'PATCH', 'DELETE' ), true ) ) {
		return array(
			'ok'     => false,
			'status' => 0,
			'data'   => array(),
			'error'  => __( 'No API key saved.', 'sendbeam' ),
		);
	}
	$args = array(
		'method'  => $method,
		'timeout' => 12,
		'headers' => array(
			'x-api-key' => $key,
			'Accept'    => 'application/json',
		),
	);
	if ( null !== $body ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body']                    = wp_json_encode( $body );
	}
	$response = wp_remote_request( sendbeam_app_url() . $path, $args );
	if ( is_wp_error( $response ) ) {
		return array(
			'ok'     => false,
			'status' => 0,
			'data'   => array(),
			'error'  => $response->get_error_message(),
		);
	}
	$status = (int) wp_remote_retrieve_response_code( $response );
	$parsed = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	$data   = is_array( $parsed ) ? $parsed : array();
	return array(
		'ok'     => $status >= 200 && $status < 300,
		'status' => $status,
		'data'   => $data,
		'error'  => isset( $data['error'] ) ? (string) $data['error'] : '',
	);
}

/**
 * May this site set up post emails?
 *
 * A site connected with the button needs the permission ticked; a key pasted
 * by hand is tried as it is, and SendBeam says no if it cannot.
 *
 * @return bool
 */
function sendbeam_posts_email_allowed() {
	// The permission first: it is read from the settings, so a refusal costs no request.
	if ( sendbeam_connected_via_connect() && ! sendbeam_connect_granted( 'posts:email' ) ) {
		return false;
	}
	return sendbeam_is_connected();
}

/**
 * This site's posts feed. Always the site's own address: SendBeam refuses any other.
 *
 * @return string
 */
function sendbeam_posts_feed_url() {
	return (string) get_feed_link( 'rss2' );
}

/**
 * The saved feed ID, or ''.
 *
 * @return string
 */
function sendbeam_posts_email_id() {
	$saved = get_option( SENDBEAM_POSTS_EMAIL_OPTION, array() );
	$id    = is_array( $saved ) && isset( $saved['feed'] ) ? strtolower( (string) $saved['feed'] ) : '';
	return sendbeam_is_form_id( $id ) ? $id : ''; // A UUID, like a form ID.
}

/**
 * The feed as SendBeam has it: an array, false when it is gone, null when SendBeam could not be asked.
 *
 * @param bool $force Skip the five-minute cache.
 * @return array|false|null
 */
function sendbeam_posts_email_feed( $force = false ) {
	$id = sendbeam_posts_email_id();
	if ( '' === $id ) {
		return false;
	}
	if ( ! $force ) {
		$cached = get_transient( SENDBEAM_POSTS_EMAIL_CACHE );
		if ( is_array( $cached ) && isset( $cached['id'] ) && $cached['id'] === $id ) {
			return $cached;
		}
	}
	$got = sendbeam_api_get( '/api/v1/rss-feeds/' . rawurlencode( $id ), array( 'timeout' => 4 ) );
	if ( 404 === $got['status'] ) {
		delete_option( SENDBEAM_POSTS_EMAIL_OPTION ); // Deleted in SendBeam: start again here.
		delete_transient( SENDBEAM_POSTS_EMAIL_CACHE );
		return false;
	}
	if ( ! $got['ok'] || ! isset( $got['data']['feed'] ) || ! is_array( $got['data']['feed'] ) ) {
		return null;
	}
	$feed = $got['data']['feed'];
	set_transient( SENDBEAM_POSTS_EMAIL_CACHE, $feed, SENDBEAM_CACHE_TTL );
	return $feed;
}

/**
 * Site-time hour and weekday → the UTC hour and weekday SendBeam schedules in.
 *
 * Worked out for the coming week, so a site east or west of UTC whose
 * morning falls on the day before or after in UTC still gets it on the
 * weekday the owner chose. A clock change later in the year moves it by an
 * hour; saving the card again puts it back.
 *
 * @param int $hour    0–23 in the site's time zone.
 * @param int $weekday 0 (Sunday) – 6.
 * @return array{0:int,1:int}
 */
function sendbeam_posts_email_to_utc( $hour, $weekday ) {
	$tz   = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$days = array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' );
	$at   = new DateTime( 'next ' . $days[ max( 0, min( 6, $weekday ) ) ], $tz );
	$at->setTime( max( 0, min( 23, $hour ) ), 0 );
	$at->setTimezone( new DateTimeZone( 'UTC' ) );
	return array( (int) $at->format( 'G' ), (int) $at->format( 'w' ) );
}

/**
 * The reverse, for showing a saved schedule in site time.
 *
 * @param int $hour    UTC hour.
 * @param int $weekday UTC weekday.
 * @return array{0:int,1:int}
 */
function sendbeam_posts_email_from_utc( $hour, $weekday ) {
	$days = array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' );
	$at   = new DateTime( 'next ' . $days[ max( 0, min( 6, $weekday ) ) ], new DateTimeZone( 'UTC' ) );
	$at->setTime( max( 0, min( 23, $hour ) ), 0 );
	$at->setTimezone( function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
	return array( (int) $at->format( 'G' ), (int) $at->format( 'w' ) );
}

/**
 * The fields the card posts, cleaned into the API's shape.
 *
 * @param array $raw Unslashed input.
 * @return array<string,mixed>
 */
function sendbeam_posts_email_body( $raw ) {
	$frequency                  = isset( $raw['frequency'] ) ? sanitize_key( $raw['frequency'] ) : 'immediate';
	$frequency                  = in_array( $frequency, array( 'immediate', 'daily', 'weekly' ), true ) ? $frequency : 'immediate';
	$hour                       = isset( $raw['hour'] ) ? max( 0, min( 23, (int) $raw['hour'] ) ) : 9;
	$weekday                    = isset( $raw['weekday'] ) ? max( 0, min( 6, (int) $raw['weekday'] ) ) : 1;
	list( $utc_hour, $utc_day ) = sendbeam_posts_email_to_utc( $hour, $weekday );

	$list = isset( $raw['list'] ) ? strtolower( sanitize_text_field( $raw['list'] ) ) : '';
	$site = trim( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) );
	$site = '' !== $site ? $site : sendbeam_connect_site_host();

	return array(
		/* translators: %s: the site name */
		'name'             => sprintf( __( '%s: new posts', 'sendbeam' ), $site ),
		'feed_url'         => sendbeam_posts_feed_url(),
		'send_to_type'     => sendbeam_is_form_id( $list ) ? 'list' : 'all',
		'send_to_id'       => sendbeam_is_form_id( $list ) ? $list : null,
		'frequency'        => $frequency,
		'send_hour'        => $utc_hour,
		'send_weekday'     => $utc_day,
		'max_items'        => 'immediate' === $frequency ? 1 : 5,
		'subject_template' => 'immediate' === $frequency ? '{{item_title}}' : '{{feed_title}}: {{item_count}} new posts',
	);
}

/** Start, save, pause, resume or stop. Administrators only, nonce, POST. */
function sendbeam_handle_posts_email() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'sendbeam' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'sendbeam_posts_email' );
	$back = sendbeam_page_url( 'sendbeam-audience' ) . '#sendbeam-posts-email';
	if ( ! sendbeam_posts_email_allowed() ) {
		wp_safe_redirect( add_query_arg( 'sendbeam_posts', 'noscope', $back ) );
		exit;
	}

	$op  = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
	$id  = sendbeam_posts_email_id();
	$raw = isset( $_POST['sendbeam_posts'] ) && is_array( $_POST['sendbeam_posts'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['sendbeam_posts'] ) ) : array();

	if ( 'save' === $op && '' === $id ) {
		$body          = sendbeam_posts_email_body( $raw );
		$body['start'] = 'now';
		$r             = sendbeam_api_post( '/api/v1/rss-feeds', $body, 20 );
		$new           = isset( $r['data']['feed']['id'] ) ? strtolower( (string) $r['data']['feed']['id'] ) : '';
		if ( $r['ok'] && sendbeam_is_form_id( $new ) ) {
			update_option( SENDBEAM_POSTS_EMAIL_OPTION, array( 'feed' => $new ), false );
			$outcome = 'started';
		} else {
			$outcome = 'failed';
		}
	} elseif ( '' === $id ) {
		$outcome = 'failed';
		$r       = array( 'error' => '' );
	} elseif ( 'save' === $op ) {
		$body = sendbeam_posts_email_body( $raw );
		unset( $body['feed_url'] ); // Never moved: it is this site's feed.
		$r       = sendbeam_api_call( 'PATCH', '/api/v1/rss-feeds/' . rawurlencode( $id ), $body );
		$outcome = $r['ok'] ? 'saved' : 'failed';
	} elseif ( 'pause' === $op || 'resume' === $op ) {
		$r       = sendbeam_api_call( 'PATCH', '/api/v1/rss-feeds/' . rawurlencode( $id ), array( 'status' => 'pause' === $op ? 'paused' : 'active' ) );
		$outcome = $r['ok'] ? ( 'pause' === $op ? 'paused' : 'resumed' ) : 'failed';
	} elseif ( 'stop' === $op ) {
		$r = sendbeam_api_call( 'DELETE', '/api/v1/rss-feeds/' . rawurlencode( $id ) );
		if ( $r['ok'] || 404 === $r['status'] ) {
			delete_option( SENDBEAM_POSTS_EMAIL_OPTION );
			$outcome = 'stopped';
		} else {
			$outcome = 'failed';
		}
	} else {
		$outcome = 'failed';
		$r       = array( 'error' => '' );
	}

	delete_transient( SENDBEAM_POSTS_EMAIL_CACHE );
	if ( 'failed' === $outcome && ! empty( $r['error'] ) ) {
		// SendBeam's own reason (a feed it could not read, a list that is gone), shown once, escaped.
		set_transient( 'sendbeam_posts_error_' . get_current_user_id(), substr( (string) $r['error'], 0, 300 ), 120 );
	}
	wp_safe_redirect( add_query_arg( 'sendbeam_posts', $outcome, $back ) );
	exit;
}

/** The card, at the top of the Audience screen. */
function sendbeam_posts_email_card() {
	if ( ! sendbeam_is_connected() ) {
		return;
	}
	echo '<div id="sendbeam-posts-email"></div>';
	sendbeam_card_open( __( 'Email new posts', 'sendbeam' ), __( 'Your subscribers hear about each new post without you writing an email.', 'sendbeam' ) );

	if ( ! sendbeam_posts_email_allowed() ) {
		printf(
			'<p><a href="%1$s">%2$s</a></p>',
			esc_url( sendbeam_connect_start_url( true ) ),
			esc_html__( 'Reconnect and tick "Email this site\'s new posts" to switch this on.', 'sendbeam' )
		);
		sendbeam_card_close();
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a fixed outcome word, compared, never echoed.
	$outcome  = isset( $_GET['sendbeam_posts'] ) ? sanitize_key( wp_unslash( $_GET['sendbeam_posts'] ) ) : '';
	$messages = array(
		'started' => __( 'Done. The next post you publish will be emailed. Posts already on the site will not be.', 'sendbeam' ),
		'saved'   => __( 'Saved.', 'sendbeam' ),
		'paused'  => __( 'Paused. Nothing is emailed until you resume.', 'sendbeam' ),
		'resumed' => __( 'Resumed.', 'sendbeam' ),
		'stopped' => __( 'Stopped. New posts are no longer emailed.', 'sendbeam' ),
		'noscope' => __( 'This connection is not allowed to do that. Reconnect and tick "Email this site\'s new posts".', 'sendbeam' ),
		'failed'  => __( 'That did not work.', 'sendbeam' ),
	);
	if ( isset( $messages[ $outcome ] ) ) {
		$why = 'failed' === $outcome ? (string) get_transient( 'sendbeam_posts_error_' . get_current_user_id() ) : '';
		delete_transient( 'sendbeam_posts_error_' . get_current_user_id() );
		printf(
			'<p class="sb-msg %1$s" role="status">%2$s</p>',
			in_array( $outcome, array( 'failed', 'noscope' ), true ) ? 'sb-msg--warn' : 'sb-msg--ok',
			esc_html( trim( $messages[ $outcome ] . ' ' . $why ) )
		);
	}

	$feed = sendbeam_posts_email_feed();
	if ( null === $feed ) {
		echo '<p class="sb-note">' . esc_html__( 'SendBeam could not be reached just now. Reload the page to try again.', 'sendbeam' ) . '</p>';
		sendbeam_card_close();
		return;
	}

	$on                     = is_array( $feed );
	$frequency              = $on && isset( $feed['frequency'] ) ? (string) $feed['frequency'] : 'immediate';
	list( $hour, $weekday ) = $on ? sendbeam_posts_email_from_utc( (int) ( $feed['send_hour'] ?? 9 ), (int) ( $feed['send_weekday'] ?? 1 ) ) : array( 9, 1 );
	$list                   = $on && 'list' === ( $feed['send_to_type'] ?? '' ) ? (string) $feed['send_to_id'] : '';
	$paused                 = $on && 'paused' === ( $feed['status'] ?? '' );
	$lists                  = sendbeam_lists();

	if ( $on ) {
		$state = $paused ? __( 'Paused', 'sendbeam' ) : __( 'On', 'sendbeam' );
		$last  = ! empty( $feed['last_error'] ) ? ' ' . sprintf( /* translators: %s: the reason SendBeam gave */ __( 'Last check failed: %s', 'sendbeam' ), (string) $feed['last_error'] ) : '';
		printf( '<p><strong>%1$s</strong>%2$s</p>', esc_html( $state ), esc_html( $last ) );
	}

	echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
	echo '<input type="hidden" name="action" value="sendbeam_posts_email" />';
	wp_nonce_field( 'sendbeam_posts_email' );
	echo '<div class="sb-rule__grid">';

	echo '<label><span class="sb-label">' . esc_html__( 'When', 'sendbeam' ) . '</span><select name="sendbeam_posts[frequency]" class="sb-posts-freq">';
	foreach ( array(
		'immediate' => __( 'As each post is published', 'sendbeam' ),
		'daily'     => __( 'A daily round-up', 'sendbeam' ),
		'weekly'    => __( 'A weekly round-up', 'sendbeam' ),
	) as $k => $v ) {
		printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $k ), selected( $frequency, $k, false ), esc_html( $v ) );
	}
	echo '</select></label>';

	$days = array( __( 'Sunday', 'sendbeam' ), __( 'Monday', 'sendbeam' ), __( 'Tuesday', 'sendbeam' ), __( 'Wednesday', 'sendbeam' ), __( 'Thursday', 'sendbeam' ), __( 'Friday', 'sendbeam' ), __( 'Saturday', 'sendbeam' ) );
	echo '<label class="sb-posts-weekly"' . ( 'weekly' === $frequency ? '' : ' hidden' ) . '><span class="sb-label">' . esc_html__( 'On', 'sendbeam' ) . '</span><select name="sendbeam_posts[weekday]">';
	foreach ( $days as $i => $d ) {
		printf( '<option value="%1$d" %2$s>%3$s</option>', (int) $i, selected( $weekday, $i, false ), esc_html( $d ) );
	}
	echo '</select></label>';

	echo '<label class="sb-posts-roundup"' . ( 'immediate' === $frequency ? ' hidden' : '' ) . '><span class="sb-label">' . esc_html__( 'At', 'sendbeam' ) . '</span><select name="sendbeam_posts[hour]">';
	for ( $h = 0; $h < 24; $h++ ) {
		printf( '<option value="%1$d" %2$s>%3$s</option>', (int) $h, selected( $hour, $h, false ), esc_html( sprintf( '%02d:00', $h ) ) );
	}
	echo '</select><span class="sb-note">' . esc_html__( 'In this site\'s time zone.', 'sendbeam' ) . '</span></label>';

	echo '<label><span class="sb-label">' . esc_html__( 'To', 'sendbeam' ) . '</span><select name="sendbeam_posts[list]">';
	printf( '<option value="" %1$s>%2$s</option>', selected( $list, '', false ), esc_html__( 'Everyone subscribed', 'sendbeam' ) );
	foreach ( is_array( $lists ) ? $lists : array() as $l ) {
		printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $l['id'] ), selected( $list, $l['id'], false ), esc_html( $l['name'] ) );
	}
	echo '</select></label>';
	echo '</div>';

	echo '<p class="sb-actions">';
	printf( '<button type="submit" name="op" value="save" class="sb-btn sb-btn--primary">%s</button> ', esc_html( $on ? __( 'Save', 'sendbeam' ) : __( 'Start emailing new posts', 'sendbeam' ) ) );
	if ( $on ) {
		printf( '<button type="submit" name="op" value="%1$s" class="sb-btn sb-btn--ghost">%2$s</button> ', $paused ? 'resume' : 'pause', esc_html( $paused ? __( 'Resume', 'sendbeam' ) : __( 'Pause', 'sendbeam' ) ) );
		printf( '<button type="submit" name="op" value="stop" class="sb-btn sb-btn--ghost">%s</button>', esc_html__( 'Stop', 'sendbeam' ) );
	}
	echo '</p>';
	if ( ! $on ) {
		echo '<p class="sb-note">' . esc_html__( 'Posts already on the site are not emailed: it starts with the next one you publish. The email shows each post\'s title and opening lines, with a link to read the rest on your site.', 'sendbeam' ) . '</p>';
	}
	echo '</form>';
	sendbeam_card_close();
}
