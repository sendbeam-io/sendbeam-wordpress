<?php
/**
 * Form numbers in WordPress: the rate helper, and a Dashboard widget.
 *
 * The numbers come with the forms list the plugin already reads (cached for
 * five minutes), so neither the Forms screen nor the Dashboard makes an extra
 * request for them. They are per form, all time: SendBeam counts a view when
 * the form is shown and a sign-up when it is sent.
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_dashboard_setup', 'sendbeam_register_dashboard_widget' );

/**
 * Sign-ups as a share of views, e.g. "4.2%", or a dash.
 *
 * @param array $form One form from the API.
 * @return string
 */
function sendbeam_form_rate( $form ) {
	if ( ! isset( $form['conversion_rate'] ) || null === $form['conversion_rate'] || ! is_numeric( $form['conversion_rate'] ) ) {
		return '—';
	}
	return number_format_i18n( 100 * (float) $form['conversion_rate'], 1 ) . '%';
}

/** Only for people who manage the site, and only once a key is saved. */
function sendbeam_register_dashboard_widget() {
	if ( ! current_user_can( 'manage_options' ) || '' === sendbeam_api_key() ) {
		return;
	}
	wp_add_dashboard_widget( 'sendbeam_forms', __( 'SendBeam forms', 'sendbeam' ), 'sendbeam_dashboard_widget' );
}

/** The busiest five forms, and the totals. */
function sendbeam_dashboard_widget() {
	$forms = sendbeam_remote_forms();
	if ( null === $forms ) {
		echo '<p>' . esc_html__( 'Your forms cannot be read just now.', 'sendbeam' ) . ' <a href="' . esc_url( sendbeam_tab_url( 'overview' ) ) . '">' . esc_html__( 'Check the connection', 'sendbeam' ) . '</a></p>';
		return;
	}
	if ( empty( $forms ) ) {
		echo '<p>' . esc_html__( 'No forms yet.', 'sendbeam' ) . ' <a href="' . esc_url( sendbeam_page_url( 'sendbeam-forms' ) ) . '">' . esc_html__( 'Add one', 'sendbeam' ) . '</a></p>';
		return;
	}
	$views   = 0;
	$signups = 0;
	foreach ( $forms as $form ) {
		$views   += isset( $form['views'] ) ? (int) $form['views'] : 0;
		$signups += isset( $form['submissions'] ) ? (int) $form['submissions'] : 0;
	}
	usort(
		$forms,
		static function ( $a, $b ) {
			return (int) ( $b['submissions'] ?? 0 ) <=> (int) ( $a['submissions'] ?? 0 );
		}
	);
	printf(
		'<p><strong>%1$s</strong> %2$s &middot; <strong>%3$s</strong> %4$s</p>',
		esc_html( number_format_i18n( $signups ) ),
		esc_html( _n( 'sign-up', 'sign-ups', $signups, 'sendbeam' ) ),
		esc_html( number_format_i18n( $views ) ),
		esc_html( _n( 'view', 'views', $views, 'sendbeam' ) )
	);
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Form', 'sendbeam' ) . '</th><th>' . esc_html__( 'Views', 'sendbeam' ) . '</th><th>' . esc_html__( 'Sign-ups', 'sendbeam' ) . '</th><th>' . esc_html__( 'Rate', 'sendbeam' ) . '</th></tr></thead><tbody>';
	foreach ( array_slice( $forms, 0, 5 ) as $form ) {
		printf(
			'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td><td>%4$s</td></tr>',
			esc_html( isset( $form['name'] ) && '' !== $form['name'] ? (string) $form['name'] : __( '(untitled form)', 'sendbeam' ) ),
			esc_html( number_format_i18n( (int) ( $form['views'] ?? 0 ) ) ),
			esc_html( number_format_i18n( (int) ( $form['submissions'] ?? 0 ) ) ),
			esc_html( sendbeam_form_rate( $form ) )
		);
	}
	echo '</tbody></table>';
	echo '<p style="margin-bottom:0"><a href="' . esc_url( sendbeam_page_url( 'sendbeam-forms' ) ) . '">' . esc_html__( 'All forms', 'sendbeam' ) . '</a></p>';
}
