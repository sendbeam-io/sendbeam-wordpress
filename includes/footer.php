<?php
/**
 * The foot of SendBeam's own admin pages: a rating ask on the left, the plugin
 * line with Help, Docs and Support in the middle, and the plugin's version on
 * the right, in place of WordPress's "Thank you for creating with WordPress"
 * and its version. Only on this plugin's pages (sendbeam_is_our_screen()),
 * never across the rest of the admin.
 *
 * The ask goes once someone has followed it: the link runs through
 * admin-post, which notes it for that person and goes on to the review form.
 *
 * @package SendBeam
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** User meta set when this person followed the rating link. */
const SENDBEAM_RATED_META = 'sendbeam_rated';

/**
 * The plugin's reviews page on WordPress.org, at the form for a new review.
 *
 * @return string
 */
function sendbeam_reviews_url() {
	return 'https://wordpress.org/support/plugin/sendbeam/reviews/#new-post';
}

/**
 * Whether the current person has already followed the rating link.
 *
 * @return bool
 */
function sendbeam_has_rated() {
	return (bool) get_user_meta( get_current_user_id(), SENDBEAM_RATED_META, true );
}

add_filter( 'admin_footer_text', 'sendbeam_footer_left', 20 );
/**
 * Left: the rating ask, or a thank-you once it was followed.
 *
 * @param string $text WordPress's own footer text.
 * @return string
 */
function sendbeam_footer_left( $text ) {
	if ( ! sendbeam_is_our_screen() ) {
		return $text;
	}
	if ( sendbeam_has_rated() ) {
		return '<span class="sb-foot__left">' . esc_html__( 'Thank you for using SendBeam.', 'sendbeam' ) . '</span>';
	}
	$url = wp_nonce_url( admin_url( 'admin-post.php?action=sendbeam_rate' ), 'sendbeam_rate' );
	return '<span class="sb-foot__left">' . sprintf(
		/* translators: 1: opening link tag, 2: the stars, 3: closing link tag. */
		esc_html__( 'Enjoying SendBeam? Please rate it %1$s%2$s%3$s on WordPress.org.', 'sendbeam' ),
		'<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener" class="sb-foot__stars" data-sendbeam-rate>',
		'<span aria-hidden="true">&#9733;&#9733;&#9733;&#9733;&#9733;</span><span class="screen-reader-text">' . esc_html__( 'five stars (opens in a new tab)', 'sendbeam' ) . '</span>',
		'</a>'
	) . '</span>';
}

add_filter( 'update_footer', 'sendbeam_footer_right', 20 );
/**
 * Right: this plugin's version, which is what support asks for first.
 *
 * @param string $text WordPress's own version line.
 * @return string
 */
function sendbeam_footer_right( $text ) {
	if ( ! sendbeam_is_our_screen() ) {
		return $text;
	}
	/* translators: %s: the plugin version. */
	return '<span class="sb-foot__version">' . esc_html( sprintf( __( 'SendBeam %s', 'sendbeam' ), SENDBEAM_VERSION ) ) . '</span>';
}

add_action( 'in_admin_footer', 'sendbeam_footer_centre' );
/**
 * Middle: who made it and where to get help.
 */
function sendbeam_footer_centre() {
	if ( ! sendbeam_is_our_screen() ) {
		return;
	}
	$links = array(
		array( admin_url( 'admin.php?page=sendbeam-help' ), __( 'Help', 'sendbeam' ), false ),
		array( sendbeam_docs_url(), __( 'Docs', 'sendbeam' ), true ),
		array( 'https://wordpress.org/support/plugin/sendbeam/', __( 'Support forum', 'sendbeam' ), true ),
		array( sendbeam_app_link( '/' ), __( 'sendbeam.io', 'sendbeam' ), true ),
	);
	echo '<div class="sb-foot" data-sendbeam-foot><p class="sb-foot__line">';
	echo esc_html__( 'Made by the SendBeam team', 'sendbeam' );
	echo '</p><nav class="sb-foot__links" aria-label="' . esc_attr__( 'SendBeam help', 'sendbeam' ) . '">';
	$parts = array();
	foreach ( $links as $link ) {
		$parts[] = '<a href="' . esc_url( $link[0] ) . '"' . ( $link[2] ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $link[1] ) . '</a>';
	}
	echo implode( '<span class="sb-foot__sep" aria-hidden="true">/</span>', $parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	echo '</nav></div>';
}

add_action( 'admin_post_sendbeam_rate', 'sendbeam_handle_rate' );
/**
 * The rating link: note that this person followed it, then go to the review form.
 */
function sendbeam_handle_rate() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'sendbeam' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'sendbeam_rate' );
	update_user_meta( get_current_user_id(), SENDBEAM_RATED_META, time() );
	wp_redirect( sendbeam_reviews_url() ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- WordPress.org, a fixed address.
	exit;
}
