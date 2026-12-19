<?php
/**
 * Never make an admin page wait on SendBeam.
 *
 * The workspace's figures (forms, lists, subscribers, plan usage, the
 * connection) are cached for SENDBEAM_CACHE_TTL. When that copy runs out, the
 * page is drawn from the last good copy straight away and the figures are
 * fetched again once the page has been sent: stale-while-revalidate. A
 * deliberate flush, after the site has changed something in SendBeam, drops
 * the last good copy as well, so the next read is a fresh one.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

const SENDBEAM_LAST_GOOD_PREFIX = 'sendbeam_last_';
const SENDBEAM_REFRESH_LOCK     = 'sendbeam_refreshing';
const SENDBEAM_REFRESH_EVENT    = 'sendbeam_refresh_caches';

/**
 * Set for an hour each time SendBeam answers about the connection and forms.
 *
 * Public pages read both to check that a form still exists. While this is set
 * a visitor's page uses the kept copy and asks for nothing, so a busy site
 * asks once an hour rather than every five minutes. wp-admin does not wait.
 */
const SENDBEAM_PUBLIC_FRESH = 'sendbeam_public_fresh';

/**
 * Each cache that can be served stale, and what fills it again.
 *
 * @return array<string,callable>
 */
function sendbeam_refreshable_caches() {
	return array(
		SENDBEAM_CACHE_CONN  => 'sendbeam_connection',
		SENDBEAM_CACHE_FORMS => 'sendbeam_connection', // The same request answers both.
		SENDBEAM_CACHE_LISTS => 'sendbeam_lists',
		SENDBEAM_CACHE_SUBS  => 'sendbeam_subscriber_count',
		SENDBEAM_CACHE_PLAN  => 'sendbeam_plan_usage',
		'connect_status'     => 'sendbeam_connect_status_refresh',
	);
}

foreach ( array_keys( sendbeam_refreshable_caches() ) as $sendbeam_cache_name ) {
	add_action( 'set_transient_' . $sendbeam_cache_name, 'sendbeam_keep_last_good', 10, 3 );
	add_filter( 'transient_' . $sendbeam_cache_name, 'sendbeam_serve_last_good', 10, 2 );
	add_action( 'delete_transient_' . $sendbeam_cache_name, 'sendbeam_forget_last_good' );
}
unset( $sendbeam_cache_name );
add_action( SENDBEAM_REFRESH_EVENT, 'sendbeam_run_refresh' );
// Before the header, which shows the plan and the connection, is drawn.
add_action( 'load-toplevel_page_' . SENDBEAM_MENU_SLUG, 'sendbeam_overview_prefetch' );

/**
 * Is a background refresh running in this request? Reads made by it must
 * fetch, not be handed the stale copy again.
 *
 * @param bool|null $set Pass a bool to set it.
 * @return bool
 */
function sendbeam_refreshing( $set = null ) {
	static $on = false;
	if ( null !== $set ) {
		$on = (bool) $set;
	}
	return $on;
}

/**
 * The caches waiting to be refreshed once this page has been sent.
 *
 * @param string|null $add A cache name to add.
 * @return array<string,bool>
 */
function sendbeam_refresh_queue( $add = null ) {
	static $queue = array();
	if ( null !== $add ) {
		$queue[ $add ] = true;
	}
	return $queue;
}

/**
 * Keep a copy of every good answer, with no expiry, not autoloaded.
 *
 * @param mixed  $value      The value cached.
 * @param int    $expiration Unused.
 * @param string $transient  The cache name.
 */
function sendbeam_keep_last_good( $value, $expiration, $transient ) {
	unset( $expiration );
	update_option( SENDBEAM_LAST_GOOD_PREFIX . $transient, $value, false );
	if ( SENDBEAM_CACHE_CONN !== $transient ) {
		return;
	}
	// An answer is good for an hour on public pages. No answer is not: the
	// site should notice within minutes that SendBeam is back.
	if ( is_array( $value ) && isset( $value['state'] ) && 'unreachable' !== $value['state'] ) {
		set_transient( SENDBEAM_PUBLIC_FRESH, 1, HOUR_IN_SECONDS );
	} else {
		delete_transient( SENDBEAM_PUBLIC_FRESH );
	}
}

/**
 * A deliberate flush means "this changed": the next read must be fresh.
 *
 * @param string $transient The cache name.
 */
function sendbeam_forget_last_good( $transient ) {
	delete_option( SENDBEAM_LAST_GOOD_PREFIX . $transient );
	if ( SENDBEAM_CACHE_CONN === $transient || SENDBEAM_CACHE_FORMS === $transient ) {
		delete_transient( SENDBEAM_PUBLIC_FRESH );
	}
}

/**
 * Can this read wait, because it is for a visitor's page and SendBeam
 * answered within the hour?
 *
 * @param string $transient The cache name.
 * @return bool
 */
function sendbeam_public_read_can_wait( $transient ) {
	if ( SENDBEAM_CACHE_CONN !== $transient && SENDBEAM_CACHE_FORMS !== $transient ) {
		return false;
	}
	if ( is_admin() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return false;
	}
	return (bool) get_transient( SENDBEAM_PUBLIC_FRESH );
}

/**
 * The kept copies this page was given without asking for a refresh.
 *
 * @param string|null $add A cache name to add.
 * @return array<string,bool>
 */
function sendbeam_reads_held( $add = null ) {
	static $held = array();
	if ( null !== $add ) {
		$held[ $add ] = true;
	}
	return $held;
}

/**
 * The kept forms list does not have a form this page wants, so it may be out
 * of date: refresh it after the page, if it has run out, without waiting for
 * the hour. A form made in SendBeam a moment ago then shows as soon as ever.
 */
function sendbeam_refresh_held_forms() {
	if ( isset( sendbeam_reads_held()[ SENDBEAM_CACHE_FORMS ] ) ) {
		sendbeam_queue_refresh( SENDBEAM_CACHE_FORMS );
	}
}

/**
 * When the cached copy has run out, hand back the last good one and refresh
 * after the page. The very first read, with nothing kept yet, still fetches.
 *
 * @param mixed  $value     The cached value, false when it has run out.
 * @param string $transient The cache name.
 * @return mixed
 */
function sendbeam_serve_last_good( $value, $transient ) {
	if ( false !== $value || sendbeam_refreshing() ) {
		return $value;
	}
	$last = get_option( SENDBEAM_LAST_GOOD_PREFIX . $transient, null );
	if ( null === $last ) {
		return $value;
	}
	if ( sendbeam_public_read_can_wait( $transient ) ) {
		sendbeam_reads_held( $transient );
		return $last;
	}
	sendbeam_queue_refresh( $transient );
	return $last;
}

/**
 * Refresh this cache once the page has been sent.
 *
 * @param string $name A cache name from sendbeam_refreshable_caches().
 */
function sendbeam_queue_refresh( $name ) {
	$first = array() === sendbeam_refresh_queue();
	sendbeam_refresh_queue( $name );
	if ( $first ) {
		add_action( 'shutdown', 'sendbeam_refresh_after_page', PHP_INT_MAX );
	}
}

/**
 * Send the page first, then refresh. Where the server cannot finish the
 * response early, WordPress's own cron does it in a separate request.
 */
function sendbeam_refresh_after_page() {
	$names = array_keys( sendbeam_refresh_queue() );
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request();
	} elseif ( function_exists( 'litespeed_finish_request' ) ) {
		litespeed_finish_request();
	} else {
		if ( ! wp_next_scheduled( SENDBEAM_REFRESH_EVENT, array( $names ) ) ) {
			wp_schedule_single_event( time(), SENDBEAM_REFRESH_EVENT, array( $names ) );
		}
		return;
	}
	sendbeam_run_refresh( $names );
}

/**
 * Fetch these caches again. One refresh at a time across the whole site.
 *
 * @param array<int,string> $names Cache names.
 */
function sendbeam_run_refresh( $names ) {
	if ( get_transient( SENDBEAM_REFRESH_LOCK ) ) {
		return;
	}
	set_transient( SENDBEAM_REFRESH_LOCK, 1, MINUTE_IN_SECONDS );
	sendbeam_refreshing( true );

	$map  = sendbeam_refreshable_caches();
	$done = array();
	$ran  = array(); // One request can fill more than one cache: make it once.
	foreach ( (array) $names as $name ) {
		sendbeam_refresh_queue( (string) $name );
	}
	// A refresh can find another cache out of date; refresh that too, once.
	$pending = array_diff_key( sendbeam_refresh_queue(), $done );
	while ( $pending ) {
		foreach ( array_keys( $pending ) as $name ) {
			$done[ $name ] = true;
			if ( isset( $map[ $name ] ) && is_callable( $map[ $name ] ) && ! in_array( $map[ $name ], $ran, true ) ) {
				$ran[] = $map[ $name ];
				call_user_func( $map[ $name ], true );
			}
		}
		$pending = array_diff_key( sendbeam_refresh_queue(), $done );
	}

	sendbeam_refreshing( false );
	delete_transient( SENDBEAM_REFRESH_LOCK );
}

/**
 * Read the connection status from SendBeam again, without the domain check
 * that only the Check now button asks for.
 */
function sendbeam_connect_status_refresh() {
	sendbeam_connect_status( false );
}
