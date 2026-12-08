<?php
/**
 * Bring subscribers over from another newsletter plugin on this site.
 *
 * Read from MailPoet, The Newsletter Plugin and Email Subscribers & Newsletters,
 * in their own tables, and sent to SendBeam's contact import — the same
 * importer the SendBeam app uses, with its rules:
 *
 *  - Only people who confirmed are brought in as subscribers, with when and
 *    where they signed up (their consent record) carried across. Anyone still
 *    unconfirmed is left behind: there is no consent to email them.
 *  - People who unsubscribed or bounced there are brought in as unsubscribed,
 *    so moving to SendBeam can never email someone who already said no.
 *  - The owner confirms, once per import, that these people signed up to
 *    hear from this site; SendBeam records that basis on each contact.
 *  - An import emails nobody and starts no automation.
 *
 * Large lists go in steps of SENDBEAM_IMPORT_BATCH, one per WP-Cron run, so
 * no page load waits on it.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

const SENDBEAM_IMPORT_OPTION = 'sendbeam_import';
const SENDBEAM_IMPORT_BATCH  = 2000;

add_action( 'admin_post_sendbeam_import', 'sendbeam_handle_import' );
add_action( 'sendbeam_import_tick', 'sendbeam_import_tick' );

/**
 * The plugins this can read, when their table is there.
 *
 * Each source names its table, and the SQL for "who confirmed" and "who said
 * no". Every value comes from the database the plugin itself keeps; nothing
 * is taken from a request.
 *
 * @return array<string,array<string,string>>
 */
function sendbeam_import_sources() {
	global $wpdb;
	$p = $wpdb->prefix;
	return array(
		'mailpoet'   => array(
			'label' => 'MailPoet',
			'table' => $p . 'mailpoet_subscribers',
			'yes'   => "SELECT email, first_name, last_name, COALESCE(confirmed_at, created_at) AS consent_at, COALESCE(confirmed_ip, subscribed_ip, '') AS consent_ip, created_at AS subscribed_at FROM `{$p}mailpoet_subscribers` WHERE status = 'subscribed' AND deleted_at IS NULL ORDER BY id",
			'no'    => "SELECT email, first_name, last_name, '' AS consent_at, '' AS consent_ip, created_at AS subscribed_at FROM `{$p}mailpoet_subscribers` WHERE status IN ('unsubscribed','bounced') AND deleted_at IS NULL ORDER BY id",
		),
		'newsletter' => array(
			'label' => 'The Newsletter Plugin',
			'table' => $p . 'newsletter',
			'yes'   => "SELECT email, name AS first_name, surname AS last_name, created AS consent_at, ip AS consent_ip, created AS subscribed_at FROM `{$p}newsletter` WHERE status = 'C' ORDER BY id",
			'no'    => "SELECT email, name AS first_name, surname AS last_name, '' AS consent_at, '' AS consent_ip, created AS subscribed_at FROM `{$p}newsletter` WHERE status IN ('U','B') ORDER BY id",
		),
		'icegram'    => array(
			'label' => 'Email Subscribers & Newsletters',
			'table' => $p . 'ig_contacts',
			'yes'   => "SELECT c.email, c.first_name, c.last_name, MIN(l.subscribed_at) AS consent_at, MAX(COALESCE(l.subscribed_ip, '')) AS consent_ip, c.created_at AS subscribed_at FROM `{$p}ig_contacts` c JOIN `{$p}ig_lists_contacts` l ON l.contact_id = c.id WHERE l.status = 'subscribed' GROUP BY c.id ORDER BY c.id",
			'no'    => "SELECT c.email, c.first_name, c.last_name, '' AS consent_at, '' AS consent_ip, c.created_at AS subscribed_at FROM `{$p}ig_contacts` c WHERE EXISTS (SELECT 1 FROM `{$p}ig_lists_contacts` l WHERE l.contact_id = c.id AND l.status = 'unsubscribed') AND NOT EXISTS (SELECT 1 FROM `{$p}ig_lists_contacts` l2 WHERE l2.contact_id = c.id AND l2.status = 'subscribed') ORDER BY c.id",
		),
	);
}

/**
 * Is this table on the site?
 *
 * @param string $table Full table name.
 * @return bool
 */
function sendbeam_import_table_exists( $table ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-off schema check, nothing to cache.
	return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
}

/**
 * The sources on this site, with how many people each would bring.
 *
 * @return array<string,array{label:string,yes:int,no:int}>
 */
function sendbeam_import_found() {
	global $wpdb;
	$out = array();
	foreach ( sendbeam_import_sources() as $key => $src ) {
		if ( ! sendbeam_import_table_exists( $src['table'] ) ) {
			continue;
		}
		$wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed SQL from sendbeam_import_sources(), no input of any kind.
		$yes = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM (' . $src['yes'] . ') t' );
		$no  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM (' . $src['no'] . ') t' );
		// phpcs:enable
		$wpdb->suppress_errors( false );
		if ( $yes + $no > 0 ) {
			$out[ $key ] = array(
				'label' => $src['label'],
				'yes'   => $yes,
				'no'    => $no,
			);
		}
	}
	return $out;
}

/**
 * One batch of rows.
 *
 * @param string $source Source key.
 * @param string $part   yes|no.
 * @param int    $offset Rows to skip.
 * @return array<int,array<string,string>>
 */
function sendbeam_import_rows( $source, $part, $offset ) {
	global $wpdb;
	$sources = sendbeam_import_sources();
	if ( ! isset( $sources[ $source ][ $part ] ) ) {
		return array();
	}
	// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed SQL from sendbeam_import_sources(); the paging is prepared.
	$rows = $wpdb->get_results( $wpdb->prepare( $sources[ $source ][ $part ] . ' LIMIT %d OFFSET %d', SENDBEAM_IMPORT_BATCH, max( 0, (int) $offset ) ), ARRAY_A );
	// phpcs:enable
	return is_array( $rows ) ? $rows : array();
}

/**
 * Rows as the CSV SendBeam's importer reads.
 *
 * Cells that a spreadsheet would treat as a formula are not a concern here
 * (the file is read by SendBeam, never opened), but every cell is quoted so
 * a comma or a quote in a name cannot shift a column.
 *
 * @param array  $rows   Rows from sendbeam_import_rows().
 * @param string $status subscribed|unsubscribed.
 * @param string $source Label for consent_source.
 * @return string
 */
function sendbeam_import_csv( $rows, $status, $source ) {
	$cols = array( 'email', 'first_name', 'last_name', 'status', 'subscribed_at', 'consent_at', 'consent_ip', 'consent_source' );
	$out  = implode( ',', $cols ) . "\n";
	foreach ( $rows as $row ) {
		$email = sanitize_email( (string) ( $row['email'] ?? '' ) );
		if ( '' === $email || ! is_email( $email ) ) {
			continue;
		}
		$ip     = (string) ( $row['consent_ip'] ?? '' );
		$values = array(
			$email,
			(string) ( $row['first_name'] ?? '' ),
			(string) ( $row['last_name'] ?? '' ),
			$status,
			(string) ( $row['subscribed_at'] ?? '' ),
			'subscribed' === $status ? (string) ( $row['consent_at'] ?? '' ) : '',
			'subscribed' === $status && filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '',
			'subscribed' === $status ? $source : '',
		);
		$cells  = array();
		foreach ( $values as $v ) {
			$v       = str_replace( array( "\r", "\n" ), ' ', $v );
			$cells[] = '"' . str_replace( '"', '""', $v ) . '"';
		}
		$out .= implode( ',', $cells ) . "\n";
	}
	return $out;
}

/**
 * Send one CSV to SendBeam's importer.
 *
 * @param string $csv    CSV text.
 * @param array  $fields Other form fields.
 * @return array{ok:bool,status:int,data:array<mixed>,error:string}
 */
function sendbeam_import_send( $csv, $fields ) {
	$key = sendbeam_api_key();
	if ( '' === $key ) {
		return array(
			'ok'     => false,
			'status' => 0,
			'data'   => array(),
			'error'  => __( 'No API key saved.', 'sendbeam' ),
		);
	}
	$boundary = 'sendbeam' . wp_generate_password( 24, false );
	$body     = '';
	foreach ( $fields as $name => $value ) {
		$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
	}
	$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"WordPress.csv\"\r\nContent-Type: text/csv\r\n\r\n{$csv}\r\n--{$boundary}--\r\n";

	$response = wp_remote_post(
		sendbeam_app_url() . '/api/v1/contacts/import',
		array(
			'timeout' => 60,
			'headers' => array(
				'x-api-key'    => $key,
				'Accept'       => 'application/json',
				'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
			),
			'body'    => $body,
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
	$parsed = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	$data   = is_array( $parsed ) ? $parsed : array();
	return array(
		'ok'     => $status >= 200 && $status < 300,
		'status' => $status,
		'data'   => $data,
		'error'  => isset( $data['error'] ) ? (string) $data['error'] : '',
	);
}

/** Start an import. Administrators only, nonce, the consent box ticked. */
function sendbeam_handle_import() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'sendbeam' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'sendbeam_import' );
	$back = sendbeam_page_url( 'sendbeam-audience' ) . '#sendbeam-import';

	if ( sendbeam_connected_via_connect() && ! sendbeam_connect_granted( 'contacts:write' ) ) {
		wp_safe_redirect( add_query_arg( 'sendbeam_import', 'noscope', $back ) );
		exit;
	}
	$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
	$found  = sendbeam_import_found();
	if ( ! isset( $found[ $source ] ) ) {
		wp_safe_redirect( add_query_arg( 'sendbeam_import', 'nosource', $back ) );
		exit;
	}
	if ( empty( $_POST['consent'] ) ) {
		wp_safe_redirect( add_query_arg( 'sendbeam_import', 'noconsent', $back ) );
		exit;
	}
	$list = isset( $_POST['list'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['list'] ) ) ) : '';

	sendbeam_import_start( $source, $list );
	wp_safe_redirect( add_query_arg( 'sendbeam_import', 'started', $back ) );
	exit;
}

/**
 * Start an import: opt-outs first, then the first batch straight away, so
 * small lists are done by the time the page loads.
 *
 * @param string $source  Source key from sendbeam_import_found().
 * @param string $list_id List id, or '' for none.
 */
function sendbeam_import_start( $source, $list_id ) {
	$list_id = strtolower( (string) $list_id );
	update_option(
		SENDBEAM_IMPORT_OPTION,
		array(
			'source'  => $source,
			'list'    => sendbeam_is_form_id( $list_id ) ? $list_id : '',
			'part'    => 'no', // Opt-outs first: nobody who said no can be mailed in between.
			'offset'  => 0,
			'state'   => 'running',
			'started' => time(),
			'by'      => get_current_user_id(),
			'counts'  => array(
				'imported' => 0,
				'updated'  => 0,
				'optout'   => 0,
				'skipped'  => 0,
			),
			'error'   => '',
		),
		false
	);
	sendbeam_import_tick();
}

/** One step of the import; schedules the next until done. */
function sendbeam_import_tick() {
	$job = get_option( SENDBEAM_IMPORT_OPTION, array() );
	if ( ! is_array( $job ) || 'running' !== ( $job['state'] ?? '' ) ) {
		return;
	}
	$found = sendbeam_import_sources();
	$label = isset( $found[ $job['source'] ] ) ? $found[ $job['source'] ]['label'] : 'WordPress';
	$rows  = sendbeam_import_rows( $job['source'], $job['part'], (int) $job['offset'] );

	if ( $rows ) {
		$yes    = 'yes' === $job['part'];
		$fields = array(
			'permission'           => $yes ? 'opt_in' : 'opt_outs',
			// The owner ticked "these people signed up to hear from this site" to start the import.
			'permission_confirmed' => 'true',
			'source'               => 'wordpress-' . $job['source'],
			'run_automations'      => 'false',
			'skip_duplicates'      => 'true',
		);
		if ( $yes && '' !== $job['list'] ) {
			$fields['list_id'] = $job['list'];
		}
		$r = sendbeam_import_send( sendbeam_import_csv( $rows, $yes ? 'subscribed' : 'unsubscribed', $label ), $fields );
		if ( ! $r['ok'] ) {
			$job['state'] = 'failed';
			$job['error'] = substr( '' !== $r['error'] ? $r['error'] : sprintf( 'HTTP %d', $r['status'] ), 0, 300 );
			update_option( SENDBEAM_IMPORT_OPTION, $job, false );
			return;
		}
		$d = $r['data'];
		if ( $yes ) {
			$job['counts']['imported'] += (int) ( $d['imported'] ?? 0 );
			$job['counts']['updated']  += (int) ( $d['updated'] ?? 0 );
		} else {
			$job['counts']['optout'] += (int) ( $d['imported'] ?? 0 ) + (int) ( $d['updated'] ?? 0 );
		}
		$job['counts']['skipped'] += (int) ( $d['invalid'] ?? 0 ) + (int) ( $d['skipped_undeliverable'] ?? 0 ) + (int) ( $d['skipped_placeholder'] ?? 0 ) + (int) ( $d['suppressed'] ?? 0 );
		$job['offset']            += count( $rows );
	}

	if ( count( $rows ) < SENDBEAM_IMPORT_BATCH ) {
		if ( 'no' === $job['part'] ) {
			$job['part']   = 'yes';
			$job['offset'] = 0;
		} else {
			$job['state'] = 'done';
		}
	}
	update_option( SENDBEAM_IMPORT_OPTION, $job, false );
	if ( 'running' === $job['state'] && ! wp_next_scheduled( 'sendbeam_import_tick' ) ) {
		wp_schedule_single_event( time() + 5, 'sendbeam_import_tick' );
	}
}

/** The card, on the Audience screen, only when there is something to bring. */
function sendbeam_import_card() {
	if ( ! sendbeam_is_connected() ) {
		return;
	}
	$found = sendbeam_import_found();
	$job   = get_option( SENDBEAM_IMPORT_OPTION, array() );
	$job   = is_array( $job ) ? $job : array();
	if ( ! $found && ! $job ) {
		return;
	}
	echo '<div id="sendbeam-import"></div>';
	sendbeam_card_open( __( 'Bring your subscribers', 'sendbeam' ), __( 'From another newsletter plugin on this site.', 'sendbeam' ) );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a fixed outcome word, compared, never echoed.
	$outcome  = isset( $_GET['sendbeam_import'] ) ? sanitize_key( wp_unslash( $_GET['sendbeam_import'] ) ) : '';
	$messages = array(
		'noscope'   => __( 'This connection cannot add people. Reconnect and tick "Add people who tick an opt-in box".', 'sendbeam' ),
		'nosource'  => __( 'Choose where to bring them from.', 'sendbeam' ),
		'noconsent' => __( 'Tick the box to confirm these people signed up to hear from you.', 'sendbeam' ),
	);
	if ( isset( $messages[ $outcome ] ) ) {
		printf( '<p class="sb-msg sb-msg--warn" role="status">%s</p>', esc_html( $messages[ $outcome ] ) );
	}

	if ( $job ) {
		$c = $job['counts'] ?? array();
		if ( 'running' === ( $job['state'] ?? '' ) ) {
			$state = __( 'Importing. This page shows the progress when you reload it.', 'sendbeam' );
		} elseif ( 'failed' === ( $job['state'] ?? '' ) ) {
			/* translators: %s: the reason SendBeam gave */
			$state = sprintf( __( 'The import stopped: %s', 'sendbeam' ), (string) ( $job['error'] ?? '' ) );
		} else {
			$state = __( 'Import finished.', 'sendbeam' );
		}
		printf(
			'<p><strong>%1$s</strong><br />%2$s</p>',
			esc_html( $state ),
			esc_html(
				sprintf(
					/* translators: 1: new subscribers, 2: already in SendBeam, 3: unsubscribed people, 4: skipped */
					__( '%1$d new subscribers, %2$d already in SendBeam, %3$d people who unsubscribed (kept unsubscribed), %4$d skipped.', 'sendbeam' ),
					(int) ( $c['imported'] ?? 0 ),
					(int) ( $c['updated'] ?? 0 ),
					(int) ( $c['optout'] ?? 0 ),
					(int) ( $c['skipped'] ?? 0 )
				)
			)
		);
		if ( 'running' === ( $job['state'] ?? '' ) || ! $found ) {
			sendbeam_card_close();
			return;
		}
	}

	echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
	echo '<input type="hidden" name="action" value="sendbeam_import" />';
	wp_nonce_field( 'sendbeam_import' );
	echo '<fieldset><legend class="sb-label">' . esc_html__( 'From', 'sendbeam' ) . '</legend>';
	$first = true;
	foreach ( $found as $key => $src ) {
		printf(
			'<label class="sb-cat"><input type="radio" name="source" value="%1$s" %2$s /> %3$s</label>',
			esc_attr( $key ),
			checked( $first, true, false ),
			esc_html(
				sprintf(
					/* translators: 1: plugin name, 2: confirmed subscribers, 3: people who unsubscribed */
					__( '%1$s: %2$d confirmed subscribers, %3$d who unsubscribed', 'sendbeam' ),
					$src['label'],
					$src['yes'],
					$src['no']
				)
			)
		);
		$first = false;
	}
	echo '</fieldset>';

	$lists = sendbeam_lists();
	echo '<p><label><span class="sb-label">' . esc_html__( 'Add them to', 'sendbeam' ) . '</span><select name="list"><option value="">' . esc_html__( 'No list (all subscribers)', 'sendbeam' ) . '</option>';
	foreach ( is_array( $lists ) ? $lists : array() as $l ) {
		printf( '<option value="%1$s">%2$s</option>', esc_attr( $l['id'] ), esc_html( $l['name'] ) );
	}
	echo '</select></label></p>';

	printf(
		'<p><label class="sb-inline"><input type="checkbox" name="consent" value="1" required /> %s</label></p>',
		esc_html__( 'These people signed up to hear from this site. I can show when and how each one did.', 'sendbeam' )
	);
	echo '<p class="sb-note">' . esc_html__( 'Only people who confirmed are brought in as subscribers, with when and where they signed up. People who unsubscribed come in unsubscribed, so they are never emailed. Anyone still unconfirmed is left out. Nobody is emailed by the import.', 'sendbeam' ) . '</p>';
	echo '<p><button type="submit" class="sb-btn sb-btn--primary">' . esc_html__( 'Import', 'sendbeam' ) . '</button></p>';
	echo '</form>';
	sendbeam_card_close();
}
