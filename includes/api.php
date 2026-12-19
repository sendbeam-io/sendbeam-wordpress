<?php
/**
 * Talking to the SendBeam API from the admin screen.
 *
 * Only ever used to *help the user configure the plugin*: to tell them whether
 * their key works and to list their forms so they never have to copy a UUID by
 * hand. The public-facing form embed does not need a key and does not go
 * through here, so a missing or wrong key degrades the settings page and
 * nothing else.
 *
 * Results are cached in transients because these run on every page load of the
 * settings screen, and a slow API should never make wp-admin feel slow.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

const SENDBEAM_CACHE_CONN  = 'sendbeam_connection';
const SENDBEAM_CACHE_FORMS = 'sendbeam_remote_forms';
const SENDBEAM_CACHE_TTL   = 300; // 5 minutes.

/**
 * GET a path on the SendBeam API with the saved key.
 *
 * @param string $path Path beginning with a slash, e.g. '/api/v1/forms'.
 * @param array  $args Optional. `timeout` in seconds. Ten is right for a
 *                     request somebody pressed a button for; a screen that
 *                     renders one on every load wants far less, because the
 *                     alternative is wp-admin sitting there for ten seconds
 *                     over a panel nobody was reading.
 * @return array{ok:bool,status:int,data:array<mixed>,error:string}
 */
function sendbeam_api_get( $path, $args = array() ) {
	$key = sendbeam_api_key();
	if ( '' === $key ) {
		return array(
			'ok'     => false,
			'status' => 0,
			'data'   => array(),
			'error'  => __( 'No API key saved.', 'sendbeam' ),
		);
	}

	$early = sendbeam_prefetched( $path );
	if ( null !== $early ) {
		return $early;
	}

	$timeout = isset( $args['timeout'] ) ? max( 1, (int) $args['timeout'] ) : 10;

	$response = wp_remote_get(
		sendbeam_app_url() . $path,
		array(
			'timeout' => $timeout,
			'headers' => array(
				'x-api-key' => $key,
				'Accept'    => 'application/json',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return array(
			'ok'     => false,
			'status' => 0,
			'data'   => array(),
			'error'  => $response->get_error_message(),
		);
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	$body   = json_decode( wp_remote_retrieve_body( $response ), true );
	$data   = is_array( $body ) ? $body : array();
	$error  = isset( $data['error'] ) ? (string) $data['error'] : '';

	return array(
		'ok'     => $status >= 200 && $status < 300,
		'status' => $status,
		'data'   => $data,
		'error'  => $error,
	);
}

/**
 * What state is the connection in?
 *
 * The distinction between "wrong key" and "right key, missing permission"
 * matters: they need completely different fixes, and a plugin that says only
 * "connection failed" sends people to reissue a key that was fine.
 *
 * @param bool $force Skip the cache.
 * @return array{state:string,message:string,count:int}
 */
function sendbeam_connection( $force = false ) {
	if ( '' === sendbeam_api_key() ) {
		return array(
			'state'   => 'none',
			'message' => '',
			'count'   => 0,
		);
	}

	if ( ! $force ) {
		$cached = get_transient( SENDBEAM_CACHE_CONN );
		if ( is_array( $cached ) ) {
			return $cached;
		}
	}

	$result = sendbeam_api_get( '/api/v1/forms' );

	if ( $result['ok'] ) {
		$forms  = isset( $result['data']['forms'] ) && is_array( $result['data']['forms'] ) ? $result['data']['forms'] : array();
		$status = array(
			'state'   => 'ok',
			'message' => '',
			'count'   => count( $forms ),
		);
		set_transient( SENDBEAM_CACHE_FORMS, $forms, SENDBEAM_CACHE_TTL );
	} elseif ( 401 === $result['status'] ) {
		$status = array(
			'state'   => 'rejected',
			'message' => __( 'SendBeam rejected this key. Check you copied all of it, and that it belongs to the workspace you meant.', 'sendbeam' ),
			'count'   => 0,
		);
	} elseif ( 403 === $result['status'] ) {
		$status = array(
			'state'   => 'no_scope',
			'message' => __( 'The key works, but it cannot read your forms, so they cannot be listed here. Either add the Forms (read) permission to it in SendBeam, or enter form IDs by hand below — both work.', 'sendbeam' ),
			'count'   => 0,
		);
	} elseif ( 429 === $result['status'] ) {
		$status = array(
			'state'   => 'unreachable',
			'message' => __( 'SendBeam is rate-limiting this site. Wait a minute and refresh.', 'sendbeam' ),
			'count'   => 0,
		);
	} else {
		$status = array(
			'state'   => 'unreachable',
			'message' => $result['error'] ? $result['error'] : __( 'Could not reach sendbeam.io from this server.', 'sendbeam' ),
			'count'   => 0,
		);
	}

	set_transient( SENDBEAM_CACHE_CONN, $status, SENDBEAM_CACHE_TTL );
	return $status;
}

/**
 * The workspace's forms, or null when they cannot be listed.
 *
 * Null is meaningful and is not the same as an empty array: null means "we
 * could not ask", empty means "you have no forms yet". The settings page says
 * something different in each case.
 *
 * @param bool $force Skip the cache.
 * @return array<int,array<string,mixed>>|null
 */
function sendbeam_remote_forms( $force = false ) {
	if ( ! $force ) {
		$cached = get_transient( SENDBEAM_CACHE_FORMS );
		if ( is_array( $cached ) ) {
			return $cached;
		}
	}

	$connection = sendbeam_connection( $force );
	if ( 'ok' !== $connection['state'] ) {
		return null;
	}

	$cached = get_transient( SENDBEAM_CACHE_FORMS );
	return is_array( $cached ) ? $cached : array();
}

/**
 * Is this form known NOT to be in the connected workspace any more?
 *
 * Read from the cached list only, so a visitor's page never waits for it. An
 * old list is refreshed after the page is sent (cache-refresh.php). True only when the list is known and the form is not on
 * it: a form this site cannot check (no cache yet, SendBeam unreachable) is
 * given the benefit of the doubt, as before.
 *
 * @param string $id Form ID.
 * @return bool
 */
function sendbeam_form_gone( $id ) {
	$id = strtolower( trim( (string) $id ) );
	if ( '' === $id ) {
		return false;
	}
	$cached = get_transient( SENDBEAM_CACHE_FORMS );
	if ( ! is_array( $cached ) || ! sendbeam_is_connected() ) {
		return false;
	}
	foreach ( $cached as $form ) {
		if ( isset( $form['id'] ) && strtolower( (string) $form['id'] ) === $id ) {
			return false;
		}
	}
	sendbeam_refresh_held_forms();
	return true;
}

/**
 * Forms of one kind, as id => label, ready for a <select>.
 *
 * @param string $kind 'signup' or 'contact'. Empty for all.
 * @return array<string,string>|null
 */
function sendbeam_form_choices( $kind = '' ) {
	$forms = sendbeam_remote_forms();
	if ( null === $forms ) {
		return null;
	}

	$out = array();
	foreach ( $forms as $form ) {
		if ( ! isset( $form['id'] ) ) {
			continue;
		}
		$form_kind = isset( $form['kind'] ) ? (string) $form['kind'] : 'signup';
		if ( '' !== $kind && $form_kind !== $kind ) {
			continue;
		}
		$name               = isset( $form['name'] ) && '' !== $form['name'] ? (string) $form['name'] : __( '(untitled form)', 'sendbeam' );
		$out[ $form['id'] ] = $name;
	}
	return $out;
}

/**
 * Forget everything cached about the account.
 */
function sendbeam_flush_cache() {
	sendbeam_prefetched( '', null, true );
	delete_transient( SENDBEAM_CACHE_CONN );
	// The Connect status belongs to one key: the workspace, the sending
	// domain and the sender all change with it.
	sendbeam_connect_forget_status();
	delete_transient( SENDBEAM_CACHE_FORMS );
	delete_transient( SENDBEAM_CACHE_LISTS );
	delete_transient( SENDBEAM_CACHE_SUBS );
}

const SENDBEAM_CACHE_LISTS = 'sendbeam_remote_lists';

/**
 * The workspace's lists, each with its subscriber count.
 *
 * The lists endpoint does not carry counts, so one extra call per list asks
 * for a single contact and reads the total out of the pagination block. That
 * is a handful of requests for a handful of lists, cached for five minutes,
 * and it is the difference between a screen that says "you have 3 lists" and
 * one that tells you which of them anyone is actually on.
 *
 * Null means we could not ask (no key, or the key lacks lists:read).
 *
 * @param bool $force Skip the cache.
 * @return array<int,array{id:string,name:string,double_optin:bool,count:?int}>|null
 */
function sendbeam_lists( $force = false ) {
	if ( ! $force ) {
		$cached = get_transient( SENDBEAM_CACHE_LISTS );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		if ( 'missing' === $cached ) {
			return null;
		}
	}

	$result = sendbeam_api_get( '/api/v1/lists' );
	if ( ! $result['ok'] ) {
		set_transient( SENDBEAM_CACHE_LISTS, 'missing', SENDBEAM_CACHE_TTL );
		return null;
	}

	$rows = isset( $result['data']['lists'] ) && is_array( $result['data']['lists'] ) ? $result['data']['lists'] : array();
	$out  = array();

	// Members come from the list's own endpoint. /contacts has no list_id
	// filter — it accepts page, limit, q, status and tag only — so passing
	// one was silently ignored and every list reported the whole workspace's
	// contact count instead of its own. One request per list, all at once.
	$paths = array();
	foreach ( $rows as $row ) {
		// SendBeam sends each list's member_count with the list (lists:read); ask the list only when it did not.
		if ( isset( $row['id'] ) && ! ( isset( $row['member_count'] ) && is_numeric( $row['member_count'] ) ) ) {
			$paths[ (string) $row['id'] ] = '/api/v1/lists/' . rawurlencode( (string) $row['id'] ) . '/contacts?limit=1';
		}
	}
	$counts = sendbeam_api_get_many( $paths );

	foreach ( $rows as $row ) {
		if ( ! isset( $row['id'] ) ) {
			continue;
		}
		$count = null;
		if ( isset( $row['member_count'] ) && is_numeric( $row['member_count'] ) ) {
			$count = (int) $row['member_count'];
		} elseif ( isset( $counts[ (string) $row['id'] ] ) ) {
			$counted = $counts[ (string) $row['id'] ];
			if ( $counted['ok'] && isset( $counted['data']['pagination']['total'] ) ) {
				$count = (int) $counted['data']['pagination']['total'];
			}
		}
		$out[] = array(
			'id'           => (string) $row['id'],
			'name'         => isset( $row['name'] ) && '' !== $row['name'] ? (string) $row['name'] : __( '(untitled list)', 'sendbeam' ),
			'double_optin' => ! empty( $row['double_optin'] ),
			'count'        => $count,
		);
	}

	set_transient( SENDBEAM_CACHE_LISTS, $out, SENDBEAM_CACHE_TTL );
	return $out;
}

add_action( 'rest_api_init', 'sendbeam_register_rest' );

/**
 * A read-only route so the block editor can offer the same form picker the
 * settings page has. Editors, not just admins: the people placing forms on
 * pages are usually not the people holding the API key.
 */
function sendbeam_register_rest() {
	register_rest_route(
		'sendbeam/v1',
		'/forms',
		array(
			'methods'             => 'GET',
			'callback'            => 'sendbeam_rest_forms',
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
		)
	);
}

/**
 * Forms for the block picker: id, name and kind only. The API key never
 * leaves the server, and nothing else about a form is exposed.
 *
 * @return WP_REST_Response
 */
function sendbeam_rest_forms() {
	$forms = sendbeam_remote_forms();
	if ( null === $forms ) {
		return rest_ensure_response(
			array(
				'available' => false,
				'forms'     => array(),
			)
		);
	}
	$out = array();
	foreach ( $forms as $form ) {
		if ( ! isset( $form['id'] ) ) {
			continue;
		}
		$out[] = array(
			'id'   => (string) $form['id'],
			'name' => isset( $form['name'] ) && '' !== $form['name'] ? (string) $form['name'] : __( '(untitled form)', 'sendbeam' ),
			'kind' => isset( $form['kind'] ) ? (string) $form['kind'] : 'signup',
		);
	}
	return rest_ensure_response(
		array(
			'available' => true,
			'forms'     => $out,
		)
	);
}

/**
 * POST JSON to the SendBeam API with the saved key.
 *
 * @param string $path    Path beginning with a slash.
 * @param array  $body    Payload.
 * @param int    $timeout Seconds to wait. Disconnect uses a shorter one: it
 *                        is best-effort, and a site owner pressing the button
 *                        should not sit on a spinner because sendbeam.io is
 *                        slow — the key is forgotten here either way.
 * @return array{ok:bool,status:int,data:array<mixed>,error:string}
 */
function sendbeam_api_post( $path, $body, $timeout = 12 ) {
	$key = sendbeam_api_key();
	if ( '' === $key ) {
		return array(
			'ok'     => false,
			'status' => 0,
			'data'   => array(),
			'error'  => __( 'No API key saved.', 'sendbeam' ),
		);
	}

	$response = wp_remote_post(
		sendbeam_app_url() . $path,
		array(
			'timeout' => max( 1, (int) $timeout ),
			'headers' => array(
				'x-api-key'    => $key,
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
			'body'    => wp_json_encode( $body ),
		)
	);

	if ( is_wp_error( $response ) ) {
		return array(
			'ok'     => false,
			'status' => 0,
			'data'   => array(),
			'error'  => $response->get_error_message(),
		);
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	$parsed = json_decode( wp_remote_retrieve_body( $response ), true );
	$data   = is_array( $parsed ) ? $parsed : array();

	return array(
		'ok'     => $status >= 200 && $status < 300,
		'status' => $status,
		'data'   => $data,
		'error'  => isset( $data['error'] ) ? (string) $data['error'] : '',
	);
}

const SENDBEAM_CACHE_SUBS = 'sendbeam_subscriber_count';

/**
 * How many people this workspace can actually email.
 *
 * Not the sum of the list counts: somebody on three lists is one subscriber,
 * and adding the lists up would report them three times. The API can answer
 * this directly, so ask it rather than deriving it.
 *
 * @param bool $force Skip the cache.
 * @return int|null Null when it cannot be read.
 */
function sendbeam_subscriber_count( $force = false ) {
	if ( ! $force ) {
		$cached = get_transient( SENDBEAM_CACHE_SUBS );
		if ( is_numeric( $cached ) ) {
			return (int) $cached;
		}
		if ( 'missing' === $cached ) {
			return null;
		}
	}

	// GET /lists carries the workspace's distinct subscribed total, a count with no contact details, so a site
	// that only shows forms can read it. Older SendBeam answers without it: then ask /contacts, as before.
	$lists = sendbeam_api_get( '/api/v1/lists' );
	if ( $lists['ok'] && isset( $lists['data']['total_subscribers'] ) && is_numeric( $lists['data']['total_subscribers'] ) ) {
		$total = (int) $lists['data']['total_subscribers'];
		set_transient( SENDBEAM_CACHE_SUBS, $total, SENDBEAM_CACHE_TTL );
		return $total;
	}

	$result = sendbeam_api_get( '/api/v1/contacts?limit=1&status=subscribed' );
	if ( ! $result['ok'] || ! isset( $result['data']['pagination']['total'] ) ) {
		set_transient( SENDBEAM_CACHE_SUBS, 'missing', SENDBEAM_CACHE_TTL );
		return null;
	}

	$total = (int) $result['data']['pagination']['total'];
	set_transient( SENDBEAM_CACHE_SUBS, $total, SENDBEAM_CACHE_TTL );
	return $total;
}

/**
 * Answers fetched ahead, in parallel, for the rest of this request.
 *
 * @param string     $path   The GET path; '' with $forget to empty the store.
 * @param array|null $result Pass to store an answer.
 * @param bool       $forget Drop everything stored: the site just changed something.
 * @return array|null The stored answer, or null.
 */
function sendbeam_prefetched( $path, $result = null, $forget = false ) {
	static $store = array();
	if ( $forget ) {
		$store = array();
	}
	if ( null !== $result ) {
		$store[ $path ] = $result;
	}
	return isset( $store[ $path ] ) ? $store[ $path ] : null;
}

/**
 * A screen that would otherwise ask SendBeam several things one after
 * another (right after connecting, or after the site changed something) asks
 * them all at once instead. Only what is not cached is asked.
 *
 * @param array<int,string> $paths GET paths the screen is about to read.
 */
function sendbeam_prefetch( $paths ) {
	$paths = array_values( array_unique( array_filter( $paths ) ) );
	$paths = array_values(
		array_filter(
			$paths,
			static function ( $path ) {
				return null === sendbeam_prefetched( $path );
			}
		)
	);
	if ( count( $paths ) < 2 ) {
		return;
	}
	foreach ( sendbeam_api_get_many( array_combine( $paths, $paths ), 10 ) as $path => $result ) {
		sendbeam_prefetched( $path, $result );
	}
}

/**
 * What the Overview reads, fetched together when none of it is cached.
 */
function sendbeam_overview_prefetch() {
	if ( '' === sendbeam_api_key() ) {
		return;
	}
	$want = array(
		'/api/v1/forms'          => false === get_transient( SENDBEAM_CACHE_CONN ) || false === get_transient( SENDBEAM_CACHE_FORMS ),
		'/api/v1/lists'          => false === get_transient( SENDBEAM_CACHE_LISTS ) || false === get_transient( SENDBEAM_CACHE_SUBS ),
		'/api/v1/plan'           => false === get_transient( SENDBEAM_CACHE_PLAN ),
		'/api/v1/connect/status' => false === get_transient( sendbeam_connect_status_key() ),
	);
	sendbeam_prefetch( array_keys( array_filter( $want ) ) );
}

/**
 * Several GETs at once, for pages that need one answer per list.
 *
 * Runs them in parallel through WordPress's own HTTP library where it can, so
 * twenty lists cost about as long as one. Falls back to one at a time.
 *
 * @param array<string,string> $paths Keyed however the caller likes.
 * @param int                  $timeout Seconds to wait.
 * @return array<string,array{ok:bool,status:int,data:array<mixed>,error:string,retry_after:int}>
 */
function sendbeam_api_get_many( $paths, $timeout = 20 ) {
	$key   = sendbeam_api_key();
	$class = class_exists( '\\WpOrg\\Requests\\Requests' ) ? '\\WpOrg\\Requests\\Requests' : ( class_exists( '\\Requests' ) ? '\\Requests' : '' );
	if ( '' === $key || '' === $class || count( $paths ) < 2 || ! apply_filters( 'sendbeam_parallel_requests', true ) ) {
		$out = array();
		foreach ( $paths as $id => $path ) {
			$out[ $id ] = sendbeam_api_request( 'GET', $path, null, $timeout );
		}
		return $out;
	}

	$requests = array();
	foreach ( $paths as $id => $path ) {
		$requests[ $id ] = array(
			'url'     => sendbeam_app_url() . $path,
			'headers' => array(
				'x-api-key'  => $key,
				'Accept'     => 'application/json',
				'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url( '/' ),
			),
			'type'    => 'GET',
		);
	}
	$responses = call_user_func(
		array( $class, 'request_multiple' ),
		$requests,
		array(
			'timeout' => max( 1, (int) $timeout ),
			'verify'  => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
		)
	);

	$out = array();
	foreach ( $paths as $id => $path ) {
		$res = isset( $responses[ $id ] ) ? $responses[ $id ] : null;
		if ( ! is_object( $res ) || ! isset( $res->status_code ) ) {
			$out[ $id ] = array(
				'ok'          => false,
				'status'      => 0,
				'data'        => array(),
				'error'       => is_object( $res ) && method_exists( $res, 'getMessage' ) ? $res->getMessage() : '',
				'retry_after' => 0,
			);
			continue;
		}
		$parsed     = json_decode( (string) $res->body, true );
		$data       = is_array( $parsed ) ? $parsed : array();
		$out[ $id ] = array(
			'ok'          => $res->status_code >= 200 && $res->status_code < 300,
			'status'      => (int) $res->status_code,
			'data'        => $data,
			'error'       => isset( $data['error'] ) ? (string) $data['error'] : '',
			'retry_after' => 0,
		);
	}
	return $out;
}

/**
 * Any method, with the saved key, saying how long SendBeam asked us to wait.
 *
 * The catalogue sync needs what the two helpers above leave out: DELETE, and
 * the Retry-After that comes with a 429 when the workspace has spent its hour
 * of API writes.
 *
 * @param string     $method  GET, POST or DELETE.
 * @param string     $path    Path beginning with a slash.
 * @param array|null $body    JSON payload, or null for none.
 * @param int        $timeout Seconds to wait.
 * @return array{ok:bool,status:int,data:array<mixed>,error:string,retry_after:int}
 */
function sendbeam_api_request( $method, $path, $body = null, $timeout = 20 ) {
	$key = sendbeam_api_key();
	if ( '' === $key ) {
		return array(
			'ok'          => false,
			'status'      => 0,
			'data'        => array(),
			'error'       => __( 'No API key saved.', 'sendbeam' ),
			'retry_after' => 0,
		);
	}

	$args = array(
		'method'  => strtoupper( (string) $method ),
		'timeout' => max( 1, (int) $timeout ),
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
			'ok'          => false,
			'status'      => 0,
			'data'        => array(),
			'error'       => $response->get_error_message(),
			'retry_after' => 0,
		);
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	$parsed = json_decode( wp_remote_retrieve_body( $response ), true );
	$data   = is_array( $parsed ) ? $parsed : array();
	$wait   = wp_remote_retrieve_header( $response, 'retry-after' );

	return array(
		'ok'          => $status >= 200 && $status < 300,
		'status'      => $status,
		'data'        => $data,
		'error'       => isset( $data['error'] ) ? (string) $data['error'] : '',
		'retry_after' => is_numeric( $wait ) ? max( 0, (int) $wait ) : 0,
	);
}
