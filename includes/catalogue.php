<?php
/**
 * The WooCommerce product catalogue, kept in step with SendBeam.
 *
 * SendBeam's product and category triggers, its "bought / not bought"
 * segments and the product block in emails all choose from the workspace's
 * catalogue (POST /api/v1/ecommerce/products). This file sends it there:
 *
 *  - a product created, changed, trashed, restored or deleted in WooCommerce
 *    is noted, and a background job sends the changes a moment later, many to
 *    a request — saving a product in wp-admin never waits on SendBeam;
 *  - a backfill pages through the whole shop, one hundred products a request,
 *    when the site connects and when "Sync products now" is pressed.
 *
 * The jobs run on Action Scheduler, which WooCommerce ships with, and fall
 * back to WP-Cron if it is somehow missing. Only published products are in
 * the catalogue: a draft, a private or a trashed product is removed from it.
 *
 * Robustness: SendBeam meters API writes per workspace per hour, so batches
 * are as large as the API allows (100), the backfill leaves a short gap
 * between pages, and a 429 waits as long as its Retry-After says. A network
 * failure or a 5xx is retried with a growing delay, a few times. Any other
 * 4xx is not retried: the same request would be refused the same way.
 *
 * Nothing at all happens while WooCommerce is inactive, the switch on the
 * E-commerce screen is off, or no key is saved.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

const SENDBEAM_CATALOGUE_STATE    = 'sendbeam_catalogue_state';
const SENDBEAM_CATALOGUE_PENDING  = 'sendbeam_catalogue_pending';
const SENDBEAM_CATALOGUE_FLUSH    = 'sendbeam_catalogue_flush';
const SENDBEAM_CATALOGUE_BACKFILL = 'sendbeam_catalogue_backfill';
const SENDBEAM_CATALOGUE_GROUP    = 'sendbeam';
/** The most products SendBeam takes in one request. */
const SENDBEAM_CATALOGUE_BATCH = 100;
/** Removals per run: each is a lookup and a delete. */
const SENDBEAM_CATALOGUE_REMOVALS = 20;
/** Seconds to wait after a change, so a save that fires several hooks is one request. */
const SENDBEAM_CATALOGUE_DELAY = 5;
/** Seconds between backfill pages. */
const SENDBEAM_CATALOGUE_GAP = 2;
/** Tries for a request that failed for a reason that may pass. */
const SENDBEAM_CATALOGUE_TRIES = 5;

add_action( SENDBEAM_CATALOGUE_FLUSH, 'sendbeam_catalogue_run_flush' );
add_action( SENDBEAM_CATALOGUE_BACKFILL, 'sendbeam_catalogue_run_backfill', 10, 1 );
add_action( 'admin_post_sendbeam_catalogue_sync', 'sendbeam_handle_catalogue_sync' );
add_action( 'wp_ajax_sendbeam_catalogue_status', 'sendbeam_catalogue_status_json' );

add_action( 'woocommerce_new_product', 'sendbeam_catalogue_on_product_saved', 20, 1 );
add_action( 'woocommerce_update_product', 'sendbeam_catalogue_on_product_saved', 20, 1 );
add_action( 'woocommerce_new_product_variation', 'sendbeam_catalogue_on_variation_saved', 20, 1 );
add_action( 'woocommerce_update_product_variation', 'sendbeam_catalogue_on_variation_saved', 20, 1 );
add_action( 'trashed_post', 'sendbeam_catalogue_on_post_changed', 20, 1 );
add_action( 'untrashed_post', 'sendbeam_catalogue_on_post_changed', 20, 1 );
add_action( 'deleted_post', 'sendbeam_catalogue_on_post_deleted', 20, 2 );

register_deactivation_hook( SENDBEAM_FILE, 'sendbeam_catalogue_clear_scheduled' );

/* ------------------------------------------------------------- the switch */

/**
 * Whether the catalogue is being kept in step: WooCommerce active, a key
 * saved, and the switch on.
 *
 * @return bool
 */
function sendbeam_catalogue_active() {
	return function_exists( 'sendbeam_ecommerce_active' ) && sendbeam_ecommerce_active( 'catalogue' ) && function_exists( 'wc_get_product' );
}

/**
 * Whether the key is known to lack the e-commerce permission. A pasted key's
 * permissions are unknown, so this is only ever true for a Connect key whose
 * grant left `ecommerce` out — or once SendBeam has said 403.
 *
 * @return bool
 */
function sendbeam_catalogue_scope_missing() {
	if ( function_exists( 'sendbeam_connect_permissions_known' ) && sendbeam_connect_permissions_known() && ! sendbeam_connect_granted( 'ecommerce' ) ) {
		return true;
	}
	$state = sendbeam_catalogue_state();
	return 'scope' === $state['error_kind'];
}

/* --------------------------------------------------------------- the state */

/**
 * What the settings screen shows: the last backfill and the last change sent.
 *
 * @return array<string,mixed>
 */
function sendbeam_catalogue_state() {
	$saved = get_option( SENDBEAM_CATALOGUE_STATE, array() );
	return array_merge(
		array(
			'status'      => 'idle', // idle | running | done | failed.
			'total'       => 0,
			'sent'        => 0,
			'skipped'     => 0,
			'page'        => 1,
			'tries'       => 0,
			'started_at'  => 0,
			'finished_at' => 0,
			'last_sent'   => 0,
			'error'       => '',
			'error_kind'  => '', // '' | scope | refused | unreachable.
			'wait_until'  => 0,
		),
		is_array( $saved ) ? $saved : array()
	);
}

/**
 * Change some of the state.
 *
 * @param array $patch Keys to set.
 */
function sendbeam_catalogue_set_state( $patch ) {
	update_option( SENDBEAM_CATALOGUE_STATE, array_merge( sendbeam_catalogue_state(), $patch ), false );
}

/* ---------------------------------------------------------- the scheduler */

/**
 * Run a hook in the background, once.
 *
 * @param string $hook  Hook name.
 * @param array  $args  Arguments.
 * @param int    $delay Seconds from now.
 */
function sendbeam_catalogue_schedule( $hook, $args = array(), $delay = 0 ) {
	$when = time() + max( 0, (int) $delay );
	if ( function_exists( 'as_schedule_single_action' ) ) {
		// Only a job still waiting makes another one unnecessary. One that is
		// running now (as_next_scheduled_action() answers true) may already
		// have read the queue, so a change noted meanwhile needs its own run.
		$next = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( $hook, $args, SENDBEAM_CATALOGUE_GROUP ) : false;
		if ( is_int( $next ) ) {
			return;
		}
		as_schedule_single_action( $when, $hook, $args, SENDBEAM_CATALOGUE_GROUP );
		return;
	}
	if ( ! wp_next_scheduled( $hook, $args ) ) {
		wp_schedule_single_event( $when, $hook, $args );
	}
}

/** Drop every job this file scheduled. */
function sendbeam_catalogue_clear_scheduled() {
	foreach ( array( SENDBEAM_CATALOGUE_FLUSH, SENDBEAM_CATALOGUE_BACKFILL ) as $hook ) {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, array(), SENDBEAM_CATALOGUE_GROUP );
		}
		wp_unschedule_hook( $hook );
	}
}

/**
 * How long to wait before try number $tries: 1, 2, 4, 8 minutes, at most an hour.
 *
 * @param int $tries Tries so far.
 * @return int Seconds.
 */
function sendbeam_catalogue_backoff( $tries ) {
	return (int) min( HOUR_IN_SECONDS, MINUTE_IN_SECONDS * pow( 2, max( 0, (int) $tries - 1 ) ) );
}

/**
 * The seconds a 429 asks us to wait, bounded to a sane range.
 *
 * @param array $result From sendbeam_api_request().
 * @return int
 */
function sendbeam_catalogue_rate_wait( $result ) {
	$wait = isset( $result['retry_after'] ) ? (int) $result['retry_after'] : 0;
	return max( MINUTE_IN_SECONDS, min( HOUR_IN_SECONDS + MINUTE_IN_SECONDS, $wait > 0 ? $wait : 15 * MINUTE_IN_SECONDS ) );
}

/* ---------------------------------------------------------- the products */

/**
 * Text, trimmed and cut to SendBeam's length limit.
 *
 * @param mixed $value Value.
 * @param int   $max   Most characters.
 * @return string
 */
function sendbeam_catalogue_text( $value, $max ) {
	$text = trim( wp_strip_all_tags( html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
}

/**
 * An http(s) address, or ''. SendBeam refuses anything else.
 *
 * @param mixed $url Address.
 * @return string
 */
function sendbeam_catalogue_url( $url ) {
	$url = is_string( $url ) ? trim( $url ) : '';
	if ( '' === $url || strlen( $url ) > 2000 ) {
		return '';
	}
	$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
	return in_array( $scheme, array( 'http', 'https' ), true ) ? $url : '';
}

/**
 * A price SendBeam takes: a number of at least zero, or null for none.
 *
 * @param mixed $price Price.
 * @return float|null
 */
function sendbeam_catalogue_price( $price ) {
	if ( '' === $price || null === $price || ! is_numeric( $price ) ) {
		return null;
	}
	return max( 0.0, round( (float) $price, 2 ) );
}

/**
 * A product's category names, its main category first.
 *
 * The main one is what an SEO plugin marks as primary (Yoast SEO, Rank Math),
 * else WooCommerce's own order. WooCommerce's default "Uncategorized" is not
 * a category anyone buys from, and is left out. At most twenty, as SendBeam
 * keeps.
 *
 * @param int $product_id Product ID (the parent, for a variation).
 * @return string[]
 */
function sendbeam_catalogue_categories( $product_id ) {
	$terms = get_the_terms( (int) $product_id, 'product_cat' );
	if ( ! is_array( $terms ) || empty( $terms ) ) {
		return array();
	}
	$default = (int) get_option( 'default_product_cat', 0 );
	$primary = 0;
	foreach ( array( '_yoast_wpseo_primary_product_cat', 'rank_math_primary_product_cat' ) as $key ) {
		$id = (int) get_post_meta( (int) $product_id, $key, true );
		if ( $id > 0 ) {
			$primary = $id;
			break;
		}
	}
	$first = array();
	$rest  = array();
	foreach ( $terms as $term ) {
		if ( ! is_object( $term ) || (int) $term->term_id === $default ) {
			continue;
		}
		$name = sendbeam_catalogue_text( $term->name, 100 );
		if ( '' === $name ) {
			continue;
		}
		if ( (int) $term->term_id === $primary ) {
			$first[] = $name;
		} else {
			$rest[] = $name;
		}
	}
	return array_slice( array_values( array_unique( array_merge( $first, $rest ) ) ), 0, 20 );
}

/**
 * Whether a product belongs in the catalogue: it exists, is published and is
 * not a variation on its own (those travel inside their parent).
 *
 * @param mixed $product WC_Product or false.
 * @return bool
 */
function sendbeam_catalogue_listed( $product ) {
	if ( ! is_object( $product ) || ! method_exists( $product, 'get_status' ) ) {
		return false;
	}
	if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) ) {
		return false;
	}
	return 'publish' === $product->get_status();
}

/**
 * One product, as POST /api/v1/ecommerce/products takes it.
 *
 * @param WC_Product $product Product.
 * @return array<string,mixed>
 */
function sendbeam_catalogue_payload( $product ) {
	$id    = (int) $product->get_id();
	$image = (int) $product->get_image_id();
	$out   = array(
		'external_id' => (string) $id,
		'name'        => sendbeam_catalogue_text( $product->get_name(), 300 ),
		'sku'         => sendbeam_catalogue_text( $product->get_sku(), 200 ),
		'price'       => sendbeam_catalogue_price( $product->get_price() ),
		'currency'    => function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '',
		'url'         => sendbeam_catalogue_url( get_permalink( $id ) ),
		'image_url'   => $image > 0 ? sendbeam_catalogue_url( wp_get_attachment_image_url( $image, 'woocommerce_single' ) ) : '',
		'categories'  => sendbeam_catalogue_categories( $id ),
		'variants'    => array(),
	);
	if ( '' === $out['name'] ) {
		/* translators: %d: the product's ID */
		$out['name'] = sprintf( __( 'Product %d', 'sendbeam' ), $id );
	}
	if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) ) {
		foreach ( array_slice( (array) $product->get_children(), 0, 100 ) as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! $variation || ( method_exists( $variation, 'get_status' ) && 'publish' !== $variation->get_status() ) ) {
				continue;
			}
			$name  = sendbeam_catalogue_text( $variation->get_name(), 300 );
			$entry = array(
				'id'    => (string) (int) $child_id,
				'name'  => '' === $name ? (string) (int) $child_id : $name,
				'price' => sendbeam_catalogue_price( $variation->get_price() ),
			);
			$sku   = sendbeam_catalogue_text( $variation->get_sku(), 200 );
			if ( '' !== $sku ) {
				$entry['sku'] = $sku;
			}
			$out['variants'][] = $entry;
		}
	}
	// Empty optional fields are left out rather than sent blank.
	foreach ( array( 'sku', 'currency', 'url', 'image_url' ) as $key ) {
		if ( '' === $out[ $key ] ) {
			unset( $out[ $key ] );
		}
	}
	if ( null === $out['price'] ) {
		unset( $out['price'] );
	}
	return $out;
}

/* ------------------------------------------------------------ the changes */

/**
 * The queue of changes not yet sent: product IDs to send, and to remove.
 *
 * @return array{send:int[],remove:int[]}
 */
function sendbeam_catalogue_pending() {
	$saved = get_option( SENDBEAM_CATALOGUE_PENDING, array() );
	$out   = array(
		'send'   => array(),
		'remove' => array(),
	);
	foreach ( array_keys( $out ) as $key ) {
		if ( is_array( $saved ) && isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ) {
			$out[ $key ] = array_values( array_unique( array_filter( array_map( 'intval', $saved[ $key ] ) ) ) );
		}
	}
	return $out;
}

/**
 * Note a product to send (or remove: which is decided when the job runs, from
 * what the product is then) and make sure the job is coming.
 *
 * @param int $product_id Product ID.
 */
function sendbeam_catalogue_note( $product_id ) {
	$product_id = (int) $product_id;
	if ( $product_id <= 0 || ! sendbeam_catalogue_active() ) {
		return;
	}
	$pending = sendbeam_catalogue_pending();
	if ( ! in_array( $product_id, $pending['send'], true ) ) {
		$pending['send'][] = $product_id;
	}
	$pending['remove'] = array_values( array_diff( $pending['remove'], array( $product_id ) ) );
	update_option( SENDBEAM_CATALOGUE_PENDING, $pending, false );
	sendbeam_catalogue_schedule( SENDBEAM_CATALOGUE_FLUSH, array(), SENDBEAM_CATALOGUE_DELAY );
}

/**
 * Note a product to remove, by ID: used once it no longer exists to ask.
 *
 * @param int $product_id Product ID.
 */
function sendbeam_catalogue_note_removal( $product_id ) {
	$product_id = (int) $product_id;
	if ( $product_id <= 0 || ! sendbeam_catalogue_active() ) {
		return;
	}
	$pending         = sendbeam_catalogue_pending();
	$pending['send'] = array_values( array_diff( $pending['send'], array( $product_id ) ) );
	if ( ! in_array( $product_id, $pending['remove'], true ) ) {
		$pending['remove'][] = $product_id;
	}
	update_option( SENDBEAM_CATALOGUE_PENDING, $pending, false );
	sendbeam_catalogue_schedule( SENDBEAM_CATALOGUE_FLUSH, array(), SENDBEAM_CATALOGUE_DELAY );
}

/**
 * WooCommerce created or saved a product.
 *
 * @param int $product_id Product ID.
 */
function sendbeam_catalogue_on_product_saved( $product_id ) {
	sendbeam_catalogue_note( $product_id );
}

/**
 * A variation changed: its parent is what SendBeam holds.
 *
 * @param int $variation_id Variation ID.
 */
function sendbeam_catalogue_on_variation_saved( $variation_id ) {
	if ( ! sendbeam_catalogue_active() ) {
		return;
	}
	$parent = (int) wp_get_post_parent_id( (int) $variation_id );
	if ( $parent > 0 ) {
		sendbeam_catalogue_note( $parent );
	}
}

/**
 * A post was trashed or restored. Only products matter; a variation changes
 * its parent. Whether it is then sent or removed is decided by its status
 * when the job runs.
 *
 * @param int $post_id Post ID.
 */
function sendbeam_catalogue_on_post_changed( $post_id ) {
	if ( ! sendbeam_catalogue_active() ) {
		return;
	}
	$type = get_post_type( (int) $post_id );
	if ( 'product_variation' === $type ) {
		sendbeam_catalogue_on_variation_saved( $post_id );
	} elseif ( 'product' === $type ) {
		sendbeam_catalogue_note( $post_id );
	}
}

/**
 * A post was deleted for good. The post object is passed in, because by now
 * it is gone from the database.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    The post as it was.
 */
function sendbeam_catalogue_on_post_deleted( $post_id, $post = null ) {
	if ( ! sendbeam_catalogue_active() || ! is_object( $post ) || ! isset( $post->post_type ) ) {
		return;
	}
	if ( 'product' === $post->post_type ) {
		sendbeam_catalogue_note_removal( $post_id );
	} elseif ( 'product_variation' === $post->post_type && ! empty( $post->post_parent ) ) {
		sendbeam_catalogue_note( (int) $post->post_parent );
	}
}

/* --------------------------------------------------------------- sending */

/**
 * Send up to a batch of products. The answer decides what happens next.
 *
 * A 400 that names one product (`products[3].url must be ...`) drops that
 * product and sends the rest again straight away, so one odd product never
 * holds up the shop.
 *
 * @param array $payloads Product payloads.
 * @return array{outcome:string,sent:int,skipped:int,result:array}
 *   outcome: sent | retry | rate | refused | scope.
 */
function sendbeam_catalogue_send( $payloads ) {
	$payloads = array_values( $payloads );
	$skipped  = 0;
	$result   = array();
	while ( ! empty( $payloads ) ) {
		$result = sendbeam_api_request(
			'POST',
			'/api/v1/ecommerce/products',
			array(
				'source'   => 'woocommerce',
				'products' => array_slice( $payloads, 0, SENDBEAM_CATALOGUE_BATCH ),
			),
			30
		);
		if ( $result['ok'] ) {
			return array(
				'outcome' => 'sent',
				'sent'    => count( $payloads ),
				'skipped' => $skipped,
				'result'  => $result,
			);
		}
		if ( 400 === $result['status'] && preg_match( '/^products\[(\d+)\]/', $result['error'], $m ) && isset( $payloads[ (int) $m[1] ] ) ) {
			array_splice( $payloads, (int) $m[1], 1 );
			++$skipped;
			continue;
		}
		break;
	}
	if ( empty( $payloads ) ) {
		return array(
			'outcome' => 'sent',
			'sent'    => 0,
			'skipped' => $skipped,
			'result'  => $result,
		);
	}
	return array(
		'outcome' => sendbeam_catalogue_classify( $result ),
		'sent'    => 0,
		'skipped' => $skipped,
		'result'  => $result,
	);
}

/**
 * What a failed answer means for the next step.
 *
 * @param array $result From sendbeam_api_request().
 * @return string retry | rate | refused | scope
 */
function sendbeam_catalogue_classify( $result ) {
	$status = (int) $result['status'];
	if ( 429 === $status ) {
		return 'rate';
	}
	if ( 401 === $status || 403 === $status ) {
		return 'scope';
	}
	if ( 0 === $status || $status >= 500 || 408 === $status ) {
		return 'retry';
	}
	return 'refused';
}

/**
 * Words for the screen, for a request that did not go through.
 *
 * @param string $outcome From sendbeam_catalogue_classify().
 * @param array  $result  The answer.
 * @return string
 */
function sendbeam_catalogue_describe( $outcome, $result ) {
	$detail = '' !== $result['error'] ? $result['error'] : 'HTTP ' . (int) $result['status'];
	switch ( $outcome ) {
		case 'scope':
			return __( 'SendBeam refused the key. It needs the e-commerce permission: reconnect and tick "Send WooCommerce order, cart and product events".', 'sendbeam' );
		case 'rate':
			return __( 'SendBeam\'s hourly limit on API writes was reached. The sync carries on by itself when it refills.', 'sendbeam' );
		case 'retry':
			/* translators: %s: the error, e.g. "cURL error 28: timed out" */
			return sprintf( __( 'SendBeam could not be reached (%s). Trying again shortly.', 'sendbeam' ), $detail );
		default:
			/* translators: %s: the error SendBeam gave */
			return sprintf( __( 'SendBeam refused the products: %s', 'sendbeam' ), $detail );
	}
}

/**
 * Remove one product from SendBeam's catalogue, by the shop's own ID.
 *
 * @param int $product_id Product ID.
 * @return string done | retry | rate | refused | scope
 */
function sendbeam_catalogue_remove( $product_id ) {
	$found = sendbeam_api_request( 'GET', '/api/v1/ecommerce/products?limit=1&external_id=' . rawurlencode( (string) (int) $product_id ), null, 15 );
	if ( ! $found['ok'] ) {
		return sendbeam_catalogue_classify( $found );
	}
	$rows = isset( $found['data']['products'] ) && is_array( $found['data']['products'] ) ? $found['data']['products'] : array();
	foreach ( $rows as $row ) {
		if ( ! isset( $row['id'], $row['external_id'] ) || (string) (int) $product_id !== (string) $row['external_id'] ) {
			continue;
		}
		$gone = sendbeam_api_request( 'DELETE', '/api/v1/ecommerce/products/' . rawurlencode( (string) $row['id'] ), null, 15 );
		if ( ! $gone['ok'] && 404 !== $gone['status'] ) {
			return sendbeam_catalogue_classify( $gone );
		}
	}
	return 'done';
}

/**
 * The change job: send what was noted, remove what went, then come back if
 * there is more.
 */
function sendbeam_catalogue_run_flush() {
	if ( ! sendbeam_catalogue_active() ) {
		return;
	}
	$state   = sendbeam_catalogue_state();
	$pending = sendbeam_catalogue_pending();

	// Products to send: those still published go; the rest are removals.
	$batch    = array_slice( $pending['send'], 0, SENDBEAM_CATALOGUE_BATCH );
	$payloads = array();
	foreach ( $batch as $product_id ) {
		$product = wc_get_product( $product_id );
		if ( sendbeam_catalogue_listed( $product ) ) {
			$payloads[] = sendbeam_catalogue_payload( $product );
		} elseif ( ! in_array( $product_id, $pending['remove'], true ) ) {
			$pending['remove'][] = $product_id;
		}
	}

	$done_send   = array();
	$done_remove = array();
	$outcome     = 'sent';
	$result      = array();
	if ( ! empty( $payloads ) ) {
		$sent    = sendbeam_catalogue_send( $payloads );
		$outcome = $sent['outcome'];
		$result  = $sent['result'];
	}

	if ( 'sent' === $outcome || 'refused' === $outcome ) {
		// Refused is not tried again: the same products would be refused the same way.
		$done_send = $batch;

		$removed = 0;
		foreach ( $pending['remove'] as $product_id ) {
			if ( $removed >= SENDBEAM_CATALOGUE_REMOVALS ) {
				break;
			}
			$gone = sendbeam_catalogue_remove( $product_id );
			if ( 'done' !== $gone && 'refused' !== $gone ) {
				$outcome = $gone;
				$result  = array(
					'status' => 'rate' === $gone ? 429 : 0,
					'error'  => '',
				);
				break;
			}
			$done_remove[] = $product_id;
			++$removed;
		}
	}

	// Written back against the queue as it is NOW: a product saved while this
	// ran was noted in the meantime, and must not be lost.
	$now        = sendbeam_catalogue_pending();
	$still_send = array_values( array_diff( $now['send'], $done_send ) );
	$pending    = array(
		'send'   => $still_send,
		'remove' => array_values( array_diff( array_unique( array_merge( $now['remove'], array_diff( $pending['remove'], $still_send ) ) ), $done_remove ) ),
	);
	update_option( SENDBEAM_CATALOGUE_PENDING, $pending, false );

	if ( 'sent' === $outcome ) {
		sendbeam_catalogue_set_state(
			array(
				'last_sent'  => time(),
				'tries'      => 0,
				'error'      => '',
				'error_kind' => '',
				'wait_until' => 0,
			)
		);
		if ( ! empty( $pending['send'] ) || ! empty( $pending['remove'] ) ) {
			sendbeam_catalogue_schedule( SENDBEAM_CATALOGUE_FLUSH, array(), SENDBEAM_CATALOGUE_GAP );
		}
		return;
	}

	$result = array_merge(
		array(
			'status'      => 0,
			'error'       => '',
			'retry_after' => 0,
		),
		$result
	);
	if ( 'refused' === $outcome || 'scope' === $outcome ) {
		sendbeam_catalogue_set_state(
			array(
				'error'      => sendbeam_catalogue_describe( $outcome, $result ),
				'error_kind' => 'scope' === $outcome ? 'scope' : 'refused',
			)
		);
		if ( 'scope' === $outcome ) {
			// Nothing will get through with this key; keep nothing queued against it.
			delete_option( SENDBEAM_CATALOGUE_PENDING );
		} elseif ( ! empty( $pending['send'] ) || ! empty( $pending['remove'] ) ) {
			sendbeam_catalogue_schedule( SENDBEAM_CATALOGUE_FLUSH, array(), SENDBEAM_CATALOGUE_GAP );
		}
		return;
	}

	$tries = (int) $state['tries'] + 1;
	if ( 'retry' === $outcome && $tries > SENDBEAM_CATALOGUE_TRIES ) {
		// Given up for now: the changes stay noted and go with the next one.
		sendbeam_catalogue_set_state(
			array(
				'tries'      => 0,
				'error'      => sendbeam_catalogue_describe( 'retry', $result ),
				'error_kind' => 'unreachable',
			)
		);
		return;
	}
	$wait = 'rate' === $outcome ? sendbeam_catalogue_rate_wait( $result ) : sendbeam_catalogue_backoff( $tries );
	sendbeam_catalogue_set_state(
		array(
			'tries'      => 'rate' === $outcome ? (int) $state['tries'] : $tries,
			'error'      => sendbeam_catalogue_describe( $outcome, $result ),
			'error_kind' => 'rate' === $outcome ? 'rate' : 'unreachable',
			'wait_until' => time() + $wait,
		)
	);
	sendbeam_catalogue_schedule( SENDBEAM_CATALOGUE_FLUSH, array(), $wait );
}

/* -------------------------------------------------------------- backfill */

/**
 * Start sending the whole shop, from the first page.
 *
 * @return bool False when there is nothing to start (inactive).
 */
function sendbeam_catalogue_start_backfill() {
	if ( ! sendbeam_catalogue_active() || ! function_exists( 'wc_get_products' ) ) {
		return false;
	}
	$found = wc_get_products(
		array(
			'status'   => 'publish',
			'type'     => array_keys( wc_get_product_types() ),
			'limit'    => 1,
			'paginate' => true,
			'return'   => 'ids',
		)
	);
	$total = is_object( $found ) && isset( $found->total ) ? (int) $found->total : 0;

	foreach ( array( SENDBEAM_CATALOGUE_BACKFILL ) as $hook ) {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, array(), SENDBEAM_CATALOGUE_GROUP );
		}
		wp_unschedule_hook( $hook );
	}
	sendbeam_catalogue_set_state(
		array(
			'status'      => 'running',
			'total'       => $total,
			'sent'        => 0,
			'skipped'     => 0,
			'page'        => 1,
			'tries'       => 0,
			'started_at'  => time(),
			'finished_at' => 0,
			'error'       => '',
			'error_kind'  => '',
			'wait_until'  => 0,
		)
	);
	sendbeam_catalogue_schedule( SENDBEAM_CATALOGUE_BACKFILL, array( 1 ), 0 );
	return true;
}

/**
 * One page of the backfill: up to a hundred published products, oldest first.
 *
 * @param int $page Page number, from 1.
 */
function sendbeam_catalogue_run_backfill( $page = 1 ) {
	$page  = max( 1, (int) $page );
	$state = sendbeam_catalogue_state();
	if ( 'running' !== $state['status'] || (int) $state['page'] !== $page ) {
		return; // A stale job from a backfill that was restarted or stopped.
	}
	if ( ! sendbeam_catalogue_active() || ! function_exists( 'wc_get_products' ) ) {
		sendbeam_catalogue_set_state(
			array(
				'status' => 'failed',
				'error'  => __( 'Stopped: WooCommerce, the key or the catalogue switch went away part-way through.', 'sendbeam' ),
			)
		);
		return;
	}

	$ids      = wc_get_products(
		array(
			'status'  => 'publish',
			'type'    => array_keys( wc_get_product_types() ),
			'limit'   => SENDBEAM_CATALOGUE_BATCH,
			'page'    => $page,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'return'  => 'ids',
		)
	);
	$payloads = array();
	foreach ( (array) $ids as $id ) {
		$product = wc_get_product( $id );
		if ( sendbeam_catalogue_listed( $product ) ) {
			$payloads[] = sendbeam_catalogue_payload( $product );
		}
	}

	if ( empty( $payloads ) ) {
		sendbeam_catalogue_finish_backfill( $state );
		return;
	}

	$sent    = sendbeam_catalogue_send( $payloads );
	$outcome = $sent['outcome'];
	$result  = array_merge(
		array(
			'status'      => 0,
			'error'       => '',
			'retry_after' => 0,
		),
		$sent['result']
	);

	if ( 'sent' === $outcome ) {
		$state['sent']    = (int) $state['sent'] + $sent['sent'];
		$state['skipped'] = (int) $state['skipped'] + $sent['skipped'];
		if ( count( (array) $ids ) < SENDBEAM_CATALOGUE_BATCH ) {
			sendbeam_catalogue_finish_backfill( $state );
			return;
		}
		sendbeam_catalogue_set_state(
			array(
				'sent'       => $state['sent'],
				'skipped'    => $state['skipped'],
				'page'       => $page + 1,
				'tries'      => 0,
				'last_sent'  => time(),
				'error'      => '',
				'error_kind' => '',
				'wait_until' => 0,
			)
		);
		sendbeam_catalogue_schedule( SENDBEAM_CATALOGUE_BACKFILL, array( $page + 1 ), SENDBEAM_CATALOGUE_GAP );
		return;
	}

	if ( 'refused' === $outcome || 'scope' === $outcome ) {
		sendbeam_catalogue_set_state(
			array(
				'status'      => 'failed',
				'finished_at' => time(),
				'error'       => sendbeam_catalogue_describe( $outcome, $result ),
				'error_kind'  => 'scope' === $outcome ? 'scope' : 'refused',
			)
		);
		return;
	}

	$tries = (int) $state['tries'] + 1;
	if ( 'retry' === $outcome && $tries > SENDBEAM_CATALOGUE_TRIES ) {
		sendbeam_catalogue_set_state(
			array(
				'status'      => 'failed',
				'finished_at' => time(),
				'error'       => sendbeam_catalogue_describe( 'retry', $result ),
				'error_kind'  => 'unreachable',
			)
		);
		return;
	}
	$wait = 'rate' === $outcome ? sendbeam_catalogue_rate_wait( $result ) : sendbeam_catalogue_backoff( $tries );
	sendbeam_catalogue_set_state(
		array(
			'tries'      => 'rate' === $outcome ? (int) $state['tries'] : $tries,
			'error'      => sendbeam_catalogue_describe( $outcome, $result ),
			'error_kind' => 'rate' === $outcome ? 'rate' : 'unreachable',
			'wait_until' => time() + $wait,
		)
	);
	sendbeam_catalogue_schedule( SENDBEAM_CATALOGUE_BACKFILL, array( $page ), $wait );
}

/**
 * The last page went: say so.
 *
 * @param array $state State, with the final counts.
 */
function sendbeam_catalogue_finish_backfill( $state ) {
	sendbeam_catalogue_set_state(
		array(
			'status'      => 'done',
			'sent'        => (int) $state['sent'],
			'skipped'     => (int) $state['skipped'],
			'total'       => max( (int) $state['total'], (int) $state['sent'] + (int) $state['skipped'] ),
			'tries'       => 0,
			'finished_at' => time(),
			'last_sent'   => time(),
			'error'       => '',
			'error_kind'  => '',
			'wait_until'  => 0,
		)
	);
}

/** "Sync products now" on the E-commerce screen. */
function sendbeam_handle_catalogue_sync() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'sendbeam' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'sendbeam_catalogue_sync' );
	$started = sendbeam_catalogue_start_backfill();
	wp_safe_redirect( add_query_arg( 'sendbeam_catalogue', $started ? 'started' : 'off', sendbeam_tab_url( 'ecommerce' ) ) . '#sendbeam-catalogue' );
	exit;
}

/**
 * Where a running sync has got to, for the card's progress bar to follow without a reload.
 */
function sendbeam_catalogue_status_json() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( null, 403 );
	}
	check_ajax_referer( 'sendbeam_catalogue_status' );
	$state = sendbeam_catalogue_state();
	$total = max( (int) $state['total'], (int) $state['sent'] );
	wp_send_json_success(
		array(
			'status' => (string) $state['status'],
			'sent'   => (int) $state['sent'],
			'total'  => $total,
			'label'  => sprintf(
				/* translators: 1: products sent so far, 2: products in the shop */
				__( 'Syncing: %1$s of %2$s products sent.', 'sendbeam' ),
				number_format_i18n( (int) $state['sent'] ),
				number_format_i18n( $total )
			),
		)
	);
}

/**
 * While a sync runs, the bar asks every few seconds how far it has got, and the card is drawn afresh when it ends.
 * Bounded: it stops asking after half an hour; a reload carries on from there.
 */
function sendbeam_catalogue_poll_script() {
	$js = sprintf(
		'( function () {
			var bar = document.getElementById( "sb-catalogue-progress" );
			var label = document.querySelector( "label[for=sb-catalogue-progress]" );
			if ( ! bar || ! window.fetch ) { return; }
			var url = %1$s, nonce = %2$s, left = 600;
			function tick() {
				if ( left-- <= 0 ) { return; }
				var body = new URLSearchParams();
				body.append( "action", "sendbeam_catalogue_status" );
				body.append( "_ajax_nonce", nonce );
				fetch( url, { method: "POST", credentials: "same-origin", body: body } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( j ) {
						if ( ! j || ! j.success ) { return; }
						if ( "running" !== j.data.status ) { window.location.reload(); return; }
						bar.max = Math.max( 1, j.data.total );
						bar.value = j.data.sent;
						bar.textContent = String( j.data.sent );
						if ( label ) { label.textContent = j.data.label; }
						setTimeout( tick, 3000 );
					} )
					.catch( function () { setTimeout( tick, 10000 ); } );
			}
			setTimeout( tick, 3000 );
		}() );',
		wp_json_encode( admin_url( 'admin-ajax.php' ) ),
		wp_json_encode( wp_create_nonce( 'sendbeam_catalogue_status' ) )
	);
	wp_register_script( 'sendbeam-catalogue', '', array(), SENDBEAM_VERSION, true );
	wp_enqueue_script( 'sendbeam-catalogue' );
	wp_add_inline_script( 'sendbeam-catalogue', $js );
}

/* ---------------------------------------------------------------- screen */

/**
 * The "Product catalogue" card: where the last sync got to, and the button.
 */
function sendbeam_catalogue_card() {
	$settings = sendbeam_ecommerce_settings();
	$state    = sendbeam_catalogue_state();

	echo '<div id="sendbeam-catalogue"></div>';
	sendbeam_card_open( __( 'Product catalogue', 'sendbeam' ), __( 'Your products in SendBeam, for product and category automations, segments and the product block.', 'sendbeam' ) );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: which notice to show after the redirect.
	$notice = isset( $_GET['sendbeam_catalogue'] ) ? sanitize_key( wp_unslash( $_GET['sendbeam_catalogue'] ) ) : '';
	if ( 'started' === $notice ) {
		echo '<p class="sb-msg sb-msg--ok" role="status">' . esc_html__( 'Sync started. Products are sent in the background, a hundred at a time.', 'sendbeam' ) . '</p>';
	} elseif ( 'off' === $notice ) {
		echo '<p class="sb-msg sb-msg--warn" role="status">' . esc_html__( 'Nothing to sync: switch on "Keep the product catalogue in SendBeam" and save first.', 'sendbeam' ) . '</p>';
	}

	if ( sendbeam_catalogue_scope_missing() ) {
		printf(
			'<p class="sb-msg sb-msg--warn">%1$s <a href="%2$s">%3$s</a></p>',
			esc_html__( 'This site\'s connection does not include the e-commerce permission, so SendBeam will refuse the products.', 'sendbeam' ),
			esc_url( function_exists( 'sendbeam_connect_start_url' ) ? sendbeam_connect_start_url( true ) : sendbeam_tab_url( 'overview' ) ),
			esc_html__( 'Reconnect with it', 'sendbeam' )
		);
	}

	if ( empty( $settings['catalogue'] ) ) {
		echo '<p class="sb-note" style="margin-top:0">' . esc_html__( 'Off. Switch it on above to send your products to SendBeam.', 'sendbeam' ) . '</p>';
		sendbeam_card_close();
		return;
	}

	$when = static function ( $ts ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $ts );
	};

	echo '<div role="status" aria-live="polite" class="sb-catalogue-status">';
	if ( 'running' === $state['status'] ) {
		$total = max( (int) $state['total'], (int) $state['sent'] );
		printf(
			'<p style="margin-top:0"><label for="sb-catalogue-progress">%1$s</label><br /><progress id="sb-catalogue-progress" max="%2$d" value="%3$d">%4$s</progress></p>',
			esc_html(
				sprintf(
					/* translators: 1: products sent so far, 2: products in the shop */
					__( 'Syncing: %1$s of %2$s products sent.', 'sendbeam' ),
					number_format_i18n( (int) $state['sent'] ),
					number_format_i18n( $total )
				)
			),
			(int) max( 1, $total ),
			(int) $state['sent'],
			esc_html( (string) (int) $state['sent'] )
		);
		sendbeam_catalogue_poll_script();
	} elseif ( 'done' === $state['status'] ) {
		echo '<p style="margin-top:0">' . esc_html(
			sprintf(
				/* translators: 1: number of products, 2: date and time */
				_n( 'Last full sync: %1$s product, finished %2$s.', 'Last full sync: %1$s products, finished %2$s.', (int) $state['sent'], 'sendbeam' ),
				number_format_i18n( (int) $state['sent'] ),
				$when( $state['finished_at'] )
			)
		) . '</p>';
	} elseif ( 'failed' === $state['status'] ) {
		echo '<p class="sb-msg sb-msg--warn" style="margin-top:0">' . esc_html(
			sprintf(
				/* translators: 1: products sent, 2: products in the shop */
				__( 'The last full sync stopped after %1$s of %2$s products.', 'sendbeam' ),
				number_format_i18n( (int) $state['sent'] ),
				number_format_i18n( (int) $state['total'] )
			)
		) . '</p>';
	} else {
		echo '<p style="margin-top:0">' . esc_html__( 'Not synced yet. New and changed products are sent as they are saved; send the rest with the button below.', 'sendbeam' ) . '</p>';
	}

	if ( (int) $state['skipped'] > 0 ) {
		echo '<p class="sb-note">' . esc_html(
			sprintf(
				/* translators: %s: number of products */
				_n( '%s product was refused by SendBeam and left out.', '%s products were refused by SendBeam and left out.', (int) $state['skipped'], 'sendbeam' ),
				number_format_i18n( (int) $state['skipped'] )
			)
		) . '</p>';
	}
	if ( '' !== $state['error'] ) {
		echo '<p class="sb-msg sb-msg--warn">' . esc_html( $state['error'] ) . '</p>';
	}
	if ( (int) $state['last_sent'] > 0 ) {
		/* translators: %s: date and time */
		echo '<p class="sb-note">' . esc_html( sprintf( __( 'Last sent to SendBeam: %s', 'sendbeam' ), $when( $state['last_sent'] ) ) ) . '</p>';
	}
	echo '</div>';

	echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post" style="margin-top:10px">';
	echo '<input type="hidden" name="action" value="sendbeam_catalogue_sync" />';
	wp_nonce_field( 'sendbeam_catalogue_sync' );
	printf(
		'<button type="submit" class="sb-btn sb-btn--ghost">%s</button>',
		'running' === $state['status'] ? esc_html__( 'Start the sync again', 'sendbeam' ) : esc_html__( 'Sync products now', 'sendbeam' )
	);
	echo '</form>';
	sendbeam_card_close();
}
