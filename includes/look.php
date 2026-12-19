<?php
/**
 * The plugin's front room: plan usage, the Overview tiles and quick action
 * cards, the welcome screen before a site is connected, and the app card.
 *
 * Pricing and plan limits never appear before sign-up (owner, 8 Dec 2026):
 * the welcome screen sells SendBeam; usage, the warning near a limit and the
 * Upgrade button appear only once a site is connected.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

const SENDBEAM_CACHE_PLAN = 'sendbeam_plan_usage';

/** The share of a limit from which the warning and Upgrade show. */
const SENDBEAM_USAGE_WARN = 80;

/**
 * The plan and its meters, from SendBeam, cached for five minutes.
 *
 * @param bool $force Skip the cache.
 * @return array|null Null when it cannot be read (an older SendBeam, no key).
 */
function sendbeam_plan_usage( $force = false ) {
	if ( ! sendbeam_is_connected() ) {
		return null;
	}
	if ( ! $force ) {
		$cached = get_transient( SENDBEAM_CACHE_PLAN );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		if ( 'missing' === $cached ) {
			return null;
		}
	}
	$result = sendbeam_api_get( '/api/v1/plan' );
	if ( ! $result['ok'] || empty( $result['data']['meters'] ) || ! is_array( $result['data']['meters'] ) ) {
		set_transient( SENDBEAM_CACHE_PLAN, 'missing', SENDBEAM_CACHE_TTL );
		return null;
	}
	set_transient( SENDBEAM_CACHE_PLAN, $result['data'], SENDBEAM_CACHE_TTL );
	return $result['data'];
}

/**
 * The meters worth showing: the ones with a limit, the monthly emails first.
 *
 * @param array $usage From sendbeam_plan_usage().
 * @return array<int,array>
 */
function sendbeam_usage_meters( $usage ) {
	$meters = array();
	foreach ( (array) $usage['meters'] as $m ) {
		if ( is_array( $m ) && isset( $m['key'], $m['limit'], $m['used'], $m['label'] ) && in_array( $m['key'], array( 'emails', 'contacts', 'domains', 'automations' ), true ) && (int) $m['limit'] > 0 ) {
			$meters[] = $m;
		}
	}
	usort(
		$meters,
		static function ( $a, $b ) {
			$order = array( 'emails', 'contacts', 'domains', 'automations' );
			return array_search( $a['key'], $order, true ) <=> array_search( $b['key'], $order, true );
		}
	);
	return array_slice( $meters, 0, 4 );
}

/**
 * A meter's name in the site's language. SendBeam sends an English label;
 * the four meters shown here are named by the plugin, anything else keeps it.
 *
 * @param array $m A meter.
 * @return string
 */
function sendbeam_meter_label( $m ) {
	switch ( isset( $m['key'] ) ? $m['key'] : '' ) {
		case 'emails':
			return __( 'Emails this month', 'sendbeam' );
		case 'contacts':
			return __( 'Contacts', 'sendbeam' );
		case 'domains':
			return __( 'Sending domains', 'sendbeam' );
		case 'automations':
			return __( 'Live automations', 'sendbeam' );
	}
	return isset( $m['label'] ) ? (string) $m['label'] : '';
}

/**
 * A meter's share of its limit, 0–100.
 *
 * @param array $m A meter.
 * @return int
 */
function sendbeam_meter_share( $m ) {
	return (int) min( 100, round( (int) $m['used'] / max( 1, (int) $m['limit'] ) * 100 ) );
}

/**
 * The fullest meter at or past the warning line, or null.
 *
 * @param array|null $usage From sendbeam_plan_usage().
 * @return array|null
 */
function sendbeam_usage_pressing( $usage ) {
	if ( ! $usage ) {
		return null;
	}
	$top = null;
	foreach ( sendbeam_usage_meters( $usage ) as $m ) {
		$share = sendbeam_meter_share( $m );
		// Only what grows by itself: a one-person account is always at 1 of 1 seat or domain, which is no reason to warn.
		if ( in_array( $m['key'], array( 'emails', 'contacts' ), true ) && $share >= SENDBEAM_USAGE_WARN && ( null === $top || $share > sendbeam_meter_share( $top ) ) ) {
			$top = $m;
		}
	}
	return $top;
}

/**
 * Where Upgrade goes: SendBeam's pricing page.
 *
 * @param array|null $usage From sendbeam_plan_usage().
 * @return string
 */
function sendbeam_upgrade_url( $usage ) {
	$url = is_array( $usage ) && ! empty( $usage['upgrade_url'] ) ? (string) $usage['upgrade_url'] : 'https://sendbeam.io/pricing';
	return 0 === strpos( $url, 'https://sendbeam.io/' ) ? $url : 'https://sendbeam.io/pricing';
}

/**
 * The plan pill and, near a limit, Upgrade: for the header's right side.
 */
function sendbeam_header_plan() {
	$usage = sendbeam_plan_usage();
	if ( ! $usage || empty( $usage['plan']['name'] ) ) {
		return;
	}
	/* translators: %s: the plan's name, e.g. Free */
	echo '<span class="sb-plan">' . esc_html( sprintf( __( '%s plan', 'sendbeam' ), $usage['plan']['name'] ) ) . '</span>';
	if ( sendbeam_usage_pressing( $usage ) ) {
		printf(
			'<a class="sb-btn sb-btn--upgrade" href="%s" target="_blank" rel="noopener">%s</a>',
			esc_url( sendbeam_upgrade_url( $usage ) ),
			esc_html__( 'Upgrade', 'sendbeam' )
		);
	}
}

/**
 * The warning near a limit, then the usage bars.
 */
function sendbeam_usage_section() {
	$usage = sendbeam_plan_usage();
	if ( ! $usage ) {
		return;
	}
	$meters = sendbeam_usage_meters( $usage );
	if ( ! $meters ) {
		return;
	}
	$resets = ! empty( $usage['period']['resets_at'] ) ? strtotime( (string) $usage['period']['resets_at'] ) : false;
	/* translators: Day and month, e.g. 13 December. See https://www.php.net/manual/datetime.format.php */
	$when  = $resets ? wp_date( __( 'j F', 'sendbeam' ), $resets ) : '';
	$press = sendbeam_usage_pressing( $usage );

	if ( $press ) {
		$share = sendbeam_meter_share( $press );
		echo '<section class="sb-usage-warn" aria-label="' . esc_attr__( 'Plan usage warning', 'sendbeam' ) . '">';
		echo '<svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3 2 21h20L12 3zM12 10v5M12 18v.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
		$limit = sendbeam_number( (int) $press['limit'] );
		if ( 'emails' === $press['key'] ) {
			/* translators: 1: percentage used, 2: the monthly email limit, a number */
			$used = sprintf( __( 'You have used %1$d%% of your %2$s emails this month.', 'sendbeam' ), $share, $limit );
		} else {
			/* translators: 1: percentage used, 2: the contact limit, a number */
			$used = sprintf( __( 'You have used %1$d%% of your %2$s contacts.', 'sendbeam' ), $share, $limit );
		}
		echo '<p><b>' . esc_html( $used ) . '</b> ';
		if ( '' !== $when && 'emails' === $press['key'] ) {
			/* translators: %s: the date the monthly count starts again */
			echo '<span>' . esc_html( sprintf( __( 'At the limit, sending waits until %s. Upgrade for more, with nothing to set up again.', 'sendbeam' ), $when ) ) . '</span>';
		} else {
			echo '<span>' . esc_html__( 'Upgrade for more, with nothing to set up again.', 'sendbeam' ) . '</span>';
		}
		echo '</p>';
		printf( '<a class="sb-btn sb-btn--upgrade" href="%s" target="_blank" rel="noopener">%s</a>', esc_url( sendbeam_upgrade_url( $usage ) ), esc_html__( 'See plans', 'sendbeam' ) );
		echo '</section>';
	}

	$name = ! empty( $usage['plan']['name'] ) ? (string) $usage['plan']['name'] : '';
	/* translators: %s: the plan's name */
	$title = '' !== $name ? sprintf( __( 'Your %s plan', 'sendbeam' ), $name ) : __( 'Your plan', 'sendbeam' );
	/* translators: %s: the date the monthly counts start again */
	$note = '' !== $when ? sprintf( __( 'Monthly counts start again on %s', 'sendbeam' ), $when ) : '';
	sendbeam_card_open( $title, $note );
	echo '<div class="sb-meters">';
	foreach ( $meters as $m ) {
		$share = sendbeam_meter_share( $m );
		// Amber and red only for what runs out by itself; a domain or automation in use is ink, not an alarm.
		$level = in_array( $m['key'], array( 'emails', 'contacts' ), true )
			? ( $share >= 95 ? 'full' : ( $share >= SENDBEAM_USAGE_WARN ? 'warn' : 'ok' ) )
			: 'set';
		printf(
			'<div class="sb-meter"><div class="sb-meter__top"><span>%1$s</span><span>%2$s</span></div>' .
			'<div class="sb-meter__bar" role="meter" aria-valuemin="0" aria-valuemax="%3$d" aria-valuenow="%4$d" aria-label="%1$s">' .
			'<span class="sb-meter__fill sb-meter__fill--%5$s" style="width:%6$d%%"></span></div></div>',
			esc_html( sendbeam_meter_label( $m ) ),
			wp_kses(
				sprintf(
					/* translators: 1: amount used, 2: the limit */
					__( '<b>%1$s</b> of %2$s', 'sendbeam' ),
					sendbeam_number( (int) $m['used'] ),
					sendbeam_number( (int) $m['limit'] )
				),
				array( 'b' => array() )
			),
			(int) $m['limit'],
			(int) $m['used'],
			esc_attr( $level ),
			(int) $share
		);
	}
	echo '</div>';
	sendbeam_card_close();
}

/**
 * A line icon, by name.
 *
 * @param string $name  user, form, list, cart, mail, bolt, pop, phone.
 * @param int    $size  Pixels.
 * @return string Safe SVG markup.
 */
function sendbeam_look_icon( $name, $size = 20 ) {
	$paths = array(
		'user'  => 'M16 20v-1a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v1M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM20 8v6M23 11h-6',
		'form'  => 'M4 4h16v16H4zM8 9h8M8 13h8M8 17h5',
		'list'  => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
		'cart'  => 'M3 4h2l2 12h11l2-8H6M9 20h.01M17 20h.01',
		'mail'  => 'M3 6h18v12H3zM3 7l9 6 9-6',
		'bolt'  => 'M13 2 4 14h7l-1 8 9-12h-7l1-8z',
		'pop'   => 'M4 5h16v11H8l-4 4V5z',
		'check' => 'M5 12l5 5L20 7',
	);
	$d     = isset( $paths[ $name ] ) ? $paths[ $name ] : $paths['mail'];
	$size  = (int) $size;
	return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . esc_attr( $d ) . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

/**
 * Why a tile has no figure, and the one action that fixes it: this site's key
 * was not given read access to it. Escaped HTML.
 *
 * @return string
 */
function sendbeam_tile_missing_note() {
	if ( function_exists( 'sendbeam_connected_via_connect' ) && sendbeam_connected_via_connect() && function_exists( 'sendbeam_connect_start_url' ) ) {
		return sprintf(
			'<a href="%s">%s</a>',
			esc_url( sendbeam_connect_start_url( true ) ),
			esc_html__( 'Reconnect to show it', 'sendbeam' )
		);
	}
	return esc_html__( 'This site\'s key cannot read it', 'sendbeam' );
}

/**
 * The figures across the top of the Overview, each with its icon.
 *
 * @param array<int,mixed>|null $forms       The workspace's forms.
 * @param array<int,mixed>|null $lists       The workspace's lists.
 * @param int|null              $subscribers How many people.
 */
function sendbeam_overview_tiles( $forms, $lists, $subscribers ) {
	$sent  = 0;
	$since = time() - 30 * DAY_IN_SECONDS;
	foreach ( (array) sendbeam_mail_log_recent( 200 ) as $row ) {
		if ( 'sent' === $row['result'] && sendbeam_mail_log_stamp( $row ) >= $since ) {
			++$sent;
		}
	}
	$tiles = array(
		array( 'user', 'red', __( 'Subscribers', 'sendbeam' ), $subscribers, __( 'People, not list memberships', 'sendbeam' ) ),
		array( 'form', 'blue', __( 'Forms', 'sendbeam' ), is_array( $forms ) ? count( $forms ) : null, __( 'In this workspace', 'sendbeam' ) ),
		array( 'list', 'green', __( 'Lists', 'sendbeam' ), is_array( $lists ) ? count( $lists ) : null, __( 'People can join', 'sendbeam' ) ),
		array( 'mail', 'purple', __( 'Site email sent', 'sendbeam' ), $sent, __( 'Last 30 days, from this site', 'sendbeam' ) ),
	);
	echo '<section class="sb-tiles" aria-label="' . esc_attr__( 'This workspace', 'sendbeam' ) . '">';
	foreach ( $tiles as $t ) {
		// A figure the key cannot read says so, with the one action that fixes it, never a bare dash (#10).
		$missing = null === $t[3];
		$note    = $missing ? sendbeam_tile_missing_note() : esc_html( $t[4] );
		printf(
			'<div class="sb-tile"><div class="sb-tile__head"><span class="sb-badge-icon sb-badge-icon--%1$s">%2$s</span><span>%3$s</span></div>' .
			'<span class="sb-tile__fig%6$s">%4$s</span><span class="sb-note">%5$s</span></div>',
			esc_attr( $t[1] ),
			sendbeam_look_icon( $t[0], 18 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG, attribute escaped inside.
			esc_html( $t[2] ),
			$missing ? esc_html__( 'Not shared', 'sendbeam' ) : esc_html( sendbeam_number( (int) $t[3] ) ),
			$note, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
			$missing ? ' sb-tile__fig--missing' : ''
		);
	}
	echo '</section>';
}

/**
 * Four quick actions as cards, each opening its goal on the Quick actions screen.
 */
function sendbeam_overview_quick_cards() {
	$cards = array(
		array( 'form', 'red', __( 'Grow your list', 'sendbeam' ), __( 'A sign-up form on any page, ready in a minute.', 'sendbeam' ) ),
		array( 'bolt', 'amber', __( 'Welcome new subscribers', 'sendbeam' ), __( 'A welcome email that sends itself.', 'sendbeam' ) ),
		array( 'cart', 'green', __( 'Win back abandoned carts', 'sendbeam' ), __( 'Remind shoppers who left items behind.', 'sendbeam' ) ),
		array( 'pop', 'blue', __( 'Show a pop-up', 'sendbeam' ), __( 'Offer something for signing up.', 'sendbeam' ) ),
	);
	echo '<section class="sb-quick-cards" aria-labelledby="sb-quick-h"><h2 id="sb-quick-h">' . esc_html__( 'Quick actions', 'sendbeam' ) . '</h2><div>';
	foreach ( $cards as $c ) {
		printf(
			'<a class="sb-qcard" href="%1$s"><span class="sb-badge-icon sb-badge-icon--lg sb-badge-icon--%2$s">%3$s</span><b>%4$s</b><span class="sb-note">%5$s</span></a>',
			esc_url( sendbeam_page_url( 'sendbeam-quick' ) ),
			esc_attr( $c[1] ),
			sendbeam_look_icon( $c[0], 22 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG, attribute escaped inside.
			esc_html( $c[2] ),
			esc_html( $c[3] )
		);
	}
	echo '</div></section>';
}

/**
 * An image shipped with the plugin.
 *
 * @param string $file File name under assets/images.
 * @return string URL.
 */
function sendbeam_image_url( $file ) {
	return plugins_url( 'assets/images/' . $file, SENDBEAM_FILE );
}

/**
 * The SendBeam app: what it does, the store badges, and a code to scan from a computer.
 */
function sendbeam_app_card() {
	$points = array(
		__( 'Reply to customers from your inbox', 'sendbeam' ),
		__( 'Approve campaigns before they go out', 'sendbeam' ),
		__( 'See new subscribers the moment they join', 'sendbeam' ),
	);
	echo '<div class="sb-app">';
	echo '<div class="sb-app__text"><span class="sb-app__kicker">' . esc_html__( 'The SendBeam app', 'sendbeam' ) . '</span>';
	echo '<b class="sb-app__title">' . esc_html__( 'Your email business, in your pocket', 'sendbeam' ) . '</b><ul>';
	foreach ( $points as $p ) {
		echo '<li>' . sendbeam_look_icon( 'check', 18 ) . esc_html( $p ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
	}
	echo '</ul><div class="sb-app__badges">';
	printf(
		'<a href="%1$s" target="_blank" rel="noopener"><img src="%2$s" alt="%3$s" height="44" /></a>',
		esc_url( 'https://apps.apple.com/app/id6819024099' ),
		esc_url( sendbeam_image_url( 'app-store-badge.svg' ) ),
		esc_attr__( 'Download on the App Store', 'sendbeam' )
	);
	printf(
		'<a href="%1$s" target="_blank" rel="noopener"><img src="%2$s" alt="%3$s" height="44" /></a>',
		esc_url( 'https://play.google.com/store/apps/details?id=io.sendbeam.mapp' ),
		esc_url( sendbeam_image_url( 'google-play-badge.png' ) ),
		esc_attr__( 'Get it on Google Play', 'sendbeam' )
	);
	echo '</div><div class="sb-app__qr">';
	printf( '<img src="%1$s" alt="%2$s" width="84" height="84" />', esc_url( sendbeam_image_url( 'app-qr.svg' ) ), esc_attr__( 'QR code to get the SendBeam app', 'sendbeam' ) );
	echo '<span><b>' . esc_html__( 'On a computer?', 'sendbeam' ) . '</b> ' . esc_html__( 'Point your phone\'s camera here to get the app.', 'sendbeam' ) . '</span></div></div>';
	printf(
		'<div class="sb-app__phone"><img src="%1$s" alt="%2$s" width="200" /></div>',
		esc_url( sendbeam_image_url( 'app-activity.png' ) ),
		esc_attr__( 'The SendBeam app: replies and campaigns waiting for review, and new subscribers', 'sendbeam' )
	);
	echo '</div>';
}

/**
 * Before a site is connected: what SendBeam is, the way in, and the app.
 * No prices or plan limits here, by design.
 */
function sendbeam_welcome() {
	echo '<section class="sb-hero" aria-labelledby="sb-hero-h"><div class="sb-hero__main">';
	echo '<h2 id="sb-hero-h">' . esc_html__( 'Email for your WordPress site.', 'sendbeam' ) . ' <span>' . esc_html__( 'Free to start, free to keep.', 'sendbeam' ) . '</span></h2>';
	echo '<p class="sb-hero__lead">' . esc_html__( 'Sign-up forms, pop-ups, newsletters, shop emails and your site\'s own mail, all from one account.', 'sendbeam' ) . '</p>';
	printf( '<a class="sb-btn sb-btn--hero" href="#sendbeam-connect">%s</a>', esc_html__( 'Create your free account', 'sendbeam' ) );
	echo '</div>';
	sendbeam_app_card();
	echo '</section>';

	echo '<section class="sb-card sb-join" aria-label="' . esc_attr__( 'Connect this site', 'sendbeam' ) . '"><div class="sb-card__body sb-join__grid"><div class="sb-join__form">';
	sendbeam_connect_panel();
	echo '</div>';
	$steps = array(
		array( __( 'Create your free account', 'sendbeam' ), __( 'A name, an email and a password, in a window over this one.', 'sendbeam' ) ),
		array( __( 'Connect this site', 'sendbeam' ), __( 'Approve it once; this page picks it up.', 'sendbeam' ) ),
		array( __( 'Pick a quick action', 'sendbeam' ), __( 'A sign-up form, a welcome email or cart reminders.', 'sendbeam' ) ),
	);
	echo '<div class="sb-howto"><h2 id="sb-steps-h">' . esc_html__( 'Up and running in three steps', 'sendbeam' ) . '</h2><ol>';
	foreach ( $steps as $s ) {
		echo '<li><b>' . esc_html( $s[0] ) . '</b><span class="sb-note">' . esc_html( $s[1] ) . '</span></li>';
	}
	echo '</ol></div>';
	echo '</div></section>';

	$feats = array(
		array( 'form', 'red', __( 'Grow your list', 'sendbeam' ), __( 'Forms and pop-ups that add people straight to SendBeam.', 'sendbeam' ) ),
		array( 'bolt', 'amber', __( 'Email that sends itself', 'sendbeam' ), __( 'Welcome series, cart reminders, thank-yous after an order.', 'sendbeam' ) ),
		array( 'cart', 'green', __( 'Know what sells', 'sendbeam' ), __( 'Orders, products and revenue from email, side by side.', 'sendbeam' ) ),
		array( 'mail', 'blue', __( 'Site mail that arrives', 'sendbeam' ), __( 'Password resets and order emails sent from your domain.', 'sendbeam' ) ),
	);
	echo '<section class="sb-quick-cards" aria-labelledby="sb-feat-h"><h2 id="sb-feat-h">' . esc_html__( 'What it does on this site', 'sendbeam' ) . '</h2><div>';
	foreach ( $feats as $c ) {
		printf(
			'<div class="sb-qcard"><span class="sb-badge-icon sb-badge-icon--lg sb-badge-icon--%1$s">%2$s</span><b>%3$s</b><span class="sb-note">%4$s</span></div>',
			esc_attr( $c[1] ),
			sendbeam_look_icon( $c[0], 22 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG, attribute escaped inside.
			esc_html( $c[2] ),
			esc_html( $c[3] )
		);
	}
	echo '</div></section>';

	sendbeam_card_open( __( 'Have an API key?', 'sendbeam' ) );
	sendbeam_connect_paste_disclosure();
	sendbeam_card_close();
}
