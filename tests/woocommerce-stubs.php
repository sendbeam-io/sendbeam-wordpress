<?php
/**
 * The parts of WooCommerce includes/ecommerce.php touches, shaped like the
 * real classes and functions. Loaded part-way through the smoke test, after
 * checking that every e-commerce hook is a no-op while WooCommerce is
 * absent — the same pattern tests/host-stubs.php uses for the form-plugin
 * bridges.
 */

class WooCommerce {}

/**
 * A product. The first argument is the name, as the product-viewed tests use
 * it; the second the rest of what the catalogue reads (id, sku, price,
 * status, type, image, children).
 */
class WC_Product {
	private $name;
	private $data;
	public function __construct( $name = 'Test product', $data = array() ) { $this->name = $name; $this->data = $data; }
	public function get_name() { return $this->name; }
	public function get_id() { return $this->data['id'] ?? 0; }
	public function get_sku() { return $this->data['sku'] ?? ''; }
	public function get_price() { return $this->data['price'] ?? ''; }
	public function get_status() { return $this->data['status'] ?? 'publish'; }
	public function get_image_id() { return $this->data['image'] ?? 0; }
	public function get_children() { return $this->data['children'] ?? array(); }
	public function is_type( $type ) { return in_array( $this->data['type'] ?? 'simple', (array) $type, true ); }
}
/** Products by id in $GLOBALS['stub']['wc_products']; otherwise the one product page's product. */
function wc_get_product( $id ) {
	if ( isset( $GLOBALS['stub']['wc_products'][ (int) $id ] ) ) {
		return $GLOBALS['stub']['wc_products'][ (int) $id ];
	}
	return isset( $GLOBALS['stub']['wc_product'] ) ? $GLOBALS['stub']['wc_product'] : null;
}
function wc_get_product_types() { return array( 'simple' => 'Simple', 'grouped' => 'Grouped', 'external' => 'External', 'variable' => 'Variable' ); }
function get_woocommerce_currency() { return 'GBP'; }

/** One line of an order. */
class WC_Order_Item_Product {
	private $d;
	public function __construct( $d ) { $this->d = $d; }
	public function get_product_id() { return $this->d['product_id'] ?? 0; }
	public function get_variation_id() { return $this->d['variation_id'] ?? 0; }
	public function get_name() { return $this->d['name'] ?? ''; }
	public function get_quantity() { return $this->d['qty'] ?? 1; }
	public function get_total() { return $this->d['total'] ?? 0; }
	public function get_total_tax() { return $this->d['tax'] ?? 0; }
	public function get_product() { return wc_get_product( $this->get_variation_id() ? $this->get_variation_id() : $this->get_product_id() ) ?: false; }
}

/*
 * Action Scheduler, as WooCommerce bundles it: jobs are recorded in
 * $GLOBALS['stub']['as'] as array( time, hook, args, group ).
 */
function as_schedule_single_action( $ts, $hook, $args = array(), $group = '' ) { $GLOBALS['stub']['as'][] = array( 'time' => $ts, 'hook' => $hook, 'args' => $args, 'group' => $group ); return count( $GLOBALS['stub']['as'] ); }
function as_next_scheduled_action( $hook, $args = null, $group = '' ) {
	if ( ! empty( $GLOBALS['stub']['as_running'][ $hook ] ) ) { return true; }
	foreach ( (array) ( $GLOBALS['stub']['as'] ?? array() ) as $a ) {
		if ( $a['hook'] === $hook && ( null === $args || $a['args'] === $args ) && ( '' === $group || $a['group'] === $group ) ) { return (int) $a['time']; }
	}
	return false;
}
function as_unschedule_all_actions( $hook, $args = array(), $group = '' ) {
	$GLOBALS['stub']['as'] = array_values( array_filter( (array) ( $GLOBALS['stub']['as'] ?? array() ), function ( $a ) use ( $hook ) { return $a['hook'] !== $hook; } ) );
}

/**
 * The shop for the backfill: $GLOBALS['stub']['wc_shop'] is the list of
 * published product ids. Paginated asks for the total; otherwise a page of ids.
 */
function wc_get_products( $args ) {
	$ids = (array) ( $GLOBALS['stub']['wc_shop'] ?? array() );
	sort( $ids );
	if ( ! empty( $args['paginate'] ) ) {
		return (object) array( 'products' => array_slice( $ids, 0, (int) $args['limit'] ), 'total' => count( $ids ), 'max_num_pages' => (int) ceil( count( $ids ) / max( 1, (int) $args['limit'] ) ) );
	}
	$limit = (int) $args['limit'];
	$page  = max( 1, (int) ( $args['page'] ?? 1 ) );
	return array_slice( $ids, ( $page - 1 ) * $limit, $limit );
}

/** One order, as wc_get_order() would return it. */
class WC_Order {
	private $data;
	public function __construct( $data ) { $this->data = $data; }
	public function get_billing_email() { return isset( $this->data['email'] ) ? $this->data['email'] : ''; }
	public function get_billing_first_name() { return isset( $this->data['first_name'] ) ? $this->data['first_name'] : ''; }
	public function get_billing_last_name() { return isset( $this->data['last_name'] ) ? $this->data['last_name'] : ''; }
	public function get_total() { return isset( $this->data['total'] ) ? $this->data['total'] : 0; }
	public function get_currency() { return isset( $this->data['currency'] ) ? $this->data['currency'] : 'USD'; }
	public function get_id() { return isset( $this->data['id'] ) ? $this->data['id'] : 0; }
	public function get_date_created() { return new DateTime( '2026-09-25T08:00:00+00:00' ); }
	public function get_items( $type = 'line_item' ) { return array_map( function ( $d ) { return new WC_Order_Item_Product( $d ); }, $this->data['items'] ?? array() ); }
	/** As WooCommerce: the line's total (after discounts) over its quantity, with tax when asked. */
	public function get_item_total( $item, $inc_tax = false, $round = true ) {
		$qty   = max( 1, $item->get_quantity() );
		$total = ( $item->get_total() + ( $inc_tax ? $item->get_total_tax() : 0 ) ) / $qty;
		return $round ? round( $total, 2 ) : $total;
	}
	// Order meta lives in the shared stub store, keyed by order id, so a
	// second WC_Order for the same id sees what the first one saved.
	public function get_meta( $key ) { $id = $this->get_id(); return isset( $GLOBALS['stub']['wc_order_meta'][ $id ][ $key ] ) ? $GLOBALS['stub']['wc_order_meta'][ $id ][ $key ] : ''; }
	public function update_meta_data( $key, $value ) { $this->pending[ $key ] = $value; }
	public function save() { foreach ( $this->pending as $k => $v ) { $GLOBALS['stub']['wc_order_meta'][ $this->get_id() ][ $k ] = $v; } $this->pending = array(); $GLOBALS['stub']['wc_saves'][] = $this->get_id(); }
	private $pending = array();
}
function is_cart() { return ! empty( $GLOBALS['stub']['query']['cart'] ); }
function is_checkout() { return ! empty( $GLOBALS['stub']['query']['checkout'] ); }
function is_account_page() { return ! empty( $GLOBALS['stub']['query']['account'] ); }
function is_wc_endpoint_url() { return ! empty( $GLOBALS['stub']['query']['wc_endpoint'] ); }
function woocommerce_register_additional_checkout_field( $options ) { $GLOBALS['stub']['wc_checkout_fields'][] = $options; }
/** A refund, as wc_get_order() returns one: an order-shaped object with an amount. */
class WC_Order_Refund extends WC_Order {
	private $amount;
	public function __construct( $data ) { parent::__construct( $data ); $this->amount = isset( $data['amount'] ) ? $data['amount'] : 0; }
	public function get_amount() { return $this->amount; }
}
function wc_get_order( $id ) {
	if ( isset( $GLOBALS['stub']['wc_refunds'][ $id ] ) ) {
		return new WC_Order_Refund( $GLOBALS['stub']['wc_refunds'][ $id ] + array( 'id' => $id ) );
	}
	return isset( $GLOBALS['stub']['wc_orders'][ $id ] ) ? new WC_Order( $GLOBALS['stub']['wc_orders'][ $id ] + array( 'id' => $id ) ) : false;
}

/**
 * Whether an order exists for an email created after a timestamp — enough
 * of WC_Order_Query's real shape (billing_email, date_created => '>N',
 * return => 'ids') to test the abandonment check without a database.
 */
function wc_get_orders( $args ) {
	$out = array();
	foreach ( ( isset( $GLOBALS['stub']['wc_completed_orders'] ) ? $GLOBALS['stub']['wc_completed_orders'] : array() ) as $o ) {
		if ( isset( $args['billing_email'] ) && $args['billing_email'] !== $o['email'] ) {
			continue;
		}
		$cutoff = null;
		if ( isset( $args['date_created'] ) && 0 === strpos( (string) $args['date_created'], '>' ) ) {
			$cutoff = (int) substr( $args['date_created'], 1 );
		}
		if ( null !== $cutoff && $o['created_at'] <= $cutoff ) {
			continue;
		}
		$out[] = $o['id'];
	}
	return $out;
}

/** WC()->session and WC()->customer, just enough for the cart-tracking code. */
class WC_Session {
	public $customer_id = '';
	public function get_customer_id() { return $this->customer_id; }
}
class WC_Customer {
	public $billing_email = '';
	public function get_billing_email() { return $this->billing_email; }
}
class Sendbeam_Test_WC_Store {
	public $session;
	public $customer;
	public function __construct() {
		$this->session  = new WC_Session();
		$this->customer = new WC_Customer();
	}
}
function WC() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- matching WooCommerce's own WC().
	if ( ! isset( $GLOBALS['stub']['wc'] ) ) {
		$GLOBALS['stub']['wc'] = new Sendbeam_Test_WC_Store();
	}
	return $GLOBALS['stub']['wc'];
}
