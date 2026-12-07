<?php
/**
 * WordPress's privacy tools: export and erase what this plugin keeps about a
 * person on this site, and a suggested paragraph for the privacy policy.
 *
 * What is kept here: the site email log (who each message went to), and the
 * last twenty sign-ups and store events sent to SendBeam (the address and
 * whether it worked). Everything else about a subscriber is in SendBeam, not
 * in WordPress, and the eraser says so rather than claiming more than it did.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

const SENDBEAM_PRIVACY_PAGE = 100;

add_filter( 'wp_privacy_personal_data_exporters', 'sendbeam_register_privacy_exporter' );
add_filter( 'wp_privacy_personal_data_erasers', 'sendbeam_register_privacy_eraser' );
add_action( 'admin_init', 'sendbeam_privacy_policy_content' );

/**
 * Register the exporter.
 *
 * @param array $exporters Exporters.
 * @return array
 */
function sendbeam_register_privacy_exporter( $exporters ) {
	$exporters['sendbeam'] = array(
		'exporter_friendly_name' => __( 'SendBeam', 'sendbeam' ),
		'callback'               => 'sendbeam_privacy_export',
	);
	return $exporters;
}

/**
 * Register the eraser.
 *
 * @param array $erasers Erasers.
 * @return array
 */
function sendbeam_register_privacy_eraser( $erasers ) {
	$erasers['sendbeam'] = array(
		'eraser_friendly_name' => __( 'SendBeam', 'sendbeam' ),
		'callback'             => 'sendbeam_privacy_erase',
	);
	return $erasers;
}

/**
 * Is this address one of the recipients in a To field ("a@x.com, b@y.com")?
 *
 * @param string $to    The stored To field.
 * @param string $email Address, lower case.
 * @return bool
 */
function sendbeam_privacy_to_has( $to, $email ) {
	foreach ( preg_split( '/[,;]/', strtolower( (string) $to ) ) as $one ) {
		$one = trim( $one );
		if ( preg_match( '/<([^>]+)>/', $one, $m ) ) {
			$one = trim( $m[1] );
		}
		if ( $one === $email ) {
			return true;
		}
	}
	return false;
}

/**
 * One page of site email log rows sent to this address. Only whole-address
 * matches: the LIKE narrows the search, the check after it decides.
 *
 * @param string $email Address, lower case.
 * @param int    $page  1-based.
 * @return array{rows:array,more:bool}
 */
function sendbeam_privacy_mail_rows( $email, $page ) {
	global $wpdb;
	if ( ! function_exists( 'sendbeam_mail_log_ready' ) || ! sendbeam_mail_log_ready() ) {
		return array(
			'rows' => array(),
			'more' => false,
		);
	}
	$table = esc_sql( sendbeam_mail_log_table() );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- the table name is the plugin's own, escaped; the values are prepared.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, sent_at, to_addr, subject, result FROM `{$table}` WHERE to_addr LIKE %s ORDER BY id ASC LIMIT %d OFFSET %d",
			'%' . $wpdb->esc_like( $email ) . '%',
			SENDBEAM_PRIVACY_PAGE + 1,
			( max( 1, (int) $page ) - 1 ) * SENDBEAM_PRIVACY_PAGE
		),
		ARRAY_A
	);
	// phpcs:enable
	$rows = is_array( $rows ) ? $rows : array();
	$more = count( $rows ) > SENDBEAM_PRIVACY_PAGE;
	$rows = array_slice( $rows, 0, SENDBEAM_PRIVACY_PAGE );
	return array(
		'rows' => array_values(
			array_filter(
				$rows,
				static function ( $r ) use ( $email ) {
					return sendbeam_privacy_to_has( $r['to_addr'], $email );
				}
			)
		),
		'more' => $more,
	);
}

/**
 * The entries of a short option log (sync, e-commerce) for this address.
 *
 * @param string $option Option name.
 * @param string $email  Address, lower case.
 * @return array
 */
function sendbeam_privacy_option_rows( $option, $email ) {
	$log = get_option( $option, array() );
	$out = array();
	foreach ( is_array( $log ) ? $log : array() as $entry ) {
		if ( is_array( $entry ) && isset( $entry['email'] ) && strtolower( trim( (string) $entry['email'] ) ) === $email ) {
			$out[] = $entry;
		}
	}
	return $out;
}

/**
 * Exporter.
 *
 * @param string $email_address Address.
 * @param int    $page          Page.
 * @return array
 */
function sendbeam_privacy_export( $email_address, $page = 1 ) {
	$email = strtolower( trim( (string) $email_address ) );
	$data  = array();
	$mail  = sendbeam_privacy_mail_rows( $email, $page );

	foreach ( $mail['rows'] as $row ) {
		$data[] = array(
			'group_id'    => 'sendbeam-site-email',
			'group_label' => __( 'Site email sent through SendBeam', 'sendbeam' ),
			'item_id'     => 'sendbeam-mail-' . (int) $row['id'],
			'data'        => array(
				array(
					'name'  => __( 'Sent', 'sendbeam' ),
					'value' => (string) $row['sent_at'],
				),
				array(
					'name'  => __( 'Subject', 'sendbeam' ),
					'value' => (string) $row['subject'],
				),
				array(
					'name'  => __( 'Result', 'sendbeam' ),
					'value' => (string) $row['result'],
				),
			),
		);
	}

	// The short logs are tiny: exported whole on the first page.
	if ( 1 === (int) $page ) {
		$logs = array(
			SENDBEAM_SYNC_LOG      => __( 'Sign-ups sent to SendBeam', 'sendbeam' ),
			SENDBEAM_ECOMMERCE_LOG => __( 'Store events sent to SendBeam', 'sendbeam' ),
		);
		foreach ( $logs as $option => $label ) {
			foreach ( sendbeam_privacy_option_rows( $option, $email ) as $i => $entry ) {
				$what   = isset( $entry['source'] ) ? (string) $entry['source'] : ( isset( $entry['type'] ) ? (string) $entry['type'] : '' );
				$data[] = array(
					'group_id'    => 'sendbeam-' . $option,
					'group_label' => $label,
					'item_id'     => $option . '-' . $i,
					'data'        => array(
						array(
							'name'  => __( 'When', 'sendbeam' ),
							'value' => isset( $entry['at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $entry['at'] ) : '',
						),
						array(
							'name'  => __( 'What', 'sendbeam' ),
							'value' => $what,
						),
					),
				);
			}
		}
	}

	return array(
		'data' => $data,
		'done' => ! $mail['more'],
	);
}

/**
 * Eraser: deletes this plugin's local records of the address.
 *
 * @param string $email_address Address.
 * @param int    $page          Page.
 * @return array
 */
function sendbeam_privacy_erase( $email_address, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes the page; each pass starts at the top because the last one deleted what it found.
	global $wpdb;
	$email   = strtolower( trim( (string) $email_address ) );
	$removed = 0;

	// Always page 1: each pass deletes what it found, so the next rows move up.
	$mail = sendbeam_privacy_mail_rows( $email, 1 );
	if ( $mail['rows'] ) {
		$ids   = array_map( 'intval', array_column( $mail['rows'], 'id' ) );
		$table = esc_sql( sendbeam_mail_log_table() );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders -- the table name is the plugin's own, escaped; one %d per ID.
		$removed += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids ) );
		// phpcs:enable
	}
	// Rows matched by LIKE but not the whole address stay, and are skipped next pass.
	$more = $mail['more'] && $removed > 0;

	foreach ( array( SENDBEAM_SYNC_LOG, SENDBEAM_ECOMMERCE_LOG ) as $option ) {
		$log = get_option( $option, array() );
		if ( ! is_array( $log ) ) {
			continue;
		}
		$keep = array();
		foreach ( $log as $entry ) {
			if ( is_array( $entry ) && isset( $entry['email'] ) && strtolower( trim( (string) $entry['email'] ) ) === $email ) {
				++$removed;
				continue;
			}
			$keep[] = $entry;
		}
		if ( count( $keep ) !== count( $log ) ) {
			update_option( $option, $keep, false );
		}
	}

	return array(
		'items_removed'  => $removed,
		'items_retained' => false,
		'messages'       => array( __( 'SendBeam: records on this site were removed. A subscriber held in your SendBeam workspace is not deleted from here; delete the contact in SendBeam.', 'sendbeam' ) ),
		'done'           => ! $more,
	);
}

/** The suggested privacy policy paragraph (Settings → Privacy → Policy Guide). */
function sendbeam_privacy_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$text = '<p class="privacy-policy-tutorial">' . esc_html__( 'Edit this to say which of these you use.', 'sendbeam' ) . '</p>'
		. '<p>' . esc_html__( 'Our newsletter and sign-up forms are provided by SendBeam. When you sign up, the details you enter are sent to SendBeam, which stores them and sends our emails on our behalf. Every email has a link to unsubscribe.', 'sendbeam' ) . '</p>'
		. '<p>' . esc_html__( 'If you tick the box to hear from us when you register, comment or place an order, your email address and name are sent to SendBeam to add you to our list.', 'sendbeam' ) . '</p>'
		. '<p>' . esc_html__( 'Emails this site sends you, such as password resets and order emails, may be delivered through SendBeam. We keep a log of who each one was sent to and whether it was delivered.', 'sendbeam' ) . '</p>';
	wp_add_privacy_policy_content( 'SendBeam', wp_kses_post( $text ) );
}
