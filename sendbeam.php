<?php
/**
 * Plugin Name:       SendBeam
 * Plugin URI:        https://sendbeam.io/docs/wordpress
 * Description:       Newsletter signup forms, pop-ups, opt-ins at registration and checkout, and your site's own email, from your SendBeam account.
 * Version:           1.8.6
 * Requires at least: 6.1
 * Requires PHP:      7.4
 * Author:            SendBeam
 * Author URI:        https://sendbeam.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sendbeam
 *
 * @package SendBeam
 */

defined( 'ABSPATH' ) || exit;

define( 'SENDBEAM_VERSION', '1.8.6' );
define( 'SENDBEAM_FILE', __FILE__ );
define( 'SENDBEAM_DIR', plugin_dir_path( __FILE__ ) );

require SENDBEAM_DIR . 'includes/helpers.php';
require SENDBEAM_DIR . 'includes/api.php';
require SENDBEAM_DIR . 'includes/popups.php';
require SENDBEAM_DIR . 'includes/sync.php';
require SENDBEAM_DIR . 'includes/ecommerce.php';
require SENDBEAM_DIR . 'includes/catalogue.php';
require SENDBEAM_DIR . 'includes/bridges.php';
require SENDBEAM_DIR . 'includes/admin-ui.php';
require SENDBEAM_DIR . 'includes/list-tables.php';
require SENDBEAM_DIR . 'includes/menu.php';
require SENDBEAM_DIR . 'includes/screens.php';
require SENDBEAM_DIR . 'includes/look.php';
require SENDBEAM_DIR . 'includes/settings.php';
require SENDBEAM_DIR . 'includes/render.php';
require SENDBEAM_DIR . 'includes/mail-log.php';
require SENDBEAM_DIR . 'includes/mail.php';
require SENDBEAM_DIR . 'includes/notices.php';
require SENDBEAM_DIR . 'includes/onboarding.php';
require SENDBEAM_DIR . 'includes/wizard.php';
require SENDBEAM_DIR . 'includes/site-health.php';
require SENDBEAM_DIR . 'includes/connect.php';
require SENDBEAM_DIR . 'includes/connect-native.php';
require SENDBEAM_DIR . 'includes/create.php';
require SENDBEAM_DIR . 'includes/placement.php';
require SENDBEAM_DIR . 'includes/placement-screen.php';
require SENDBEAM_DIR . 'includes/posts-email.php';
require SENDBEAM_DIR . 'includes/form-stats.php';
require SENDBEAM_DIR . 'includes/privacy.php';
require SENDBEAM_DIR . 'includes/import.php';
require SENDBEAM_DIR . 'includes/quick-actions.php';
require SENDBEAM_DIR . 'includes/footer.php';
require SENDBEAM_DIR . 'includes/connect-status.php';
require SENDBEAM_DIR . 'includes/cache-refresh.php';
