<?php
/**
 * Plugin Name:       TroopPress
 * Plugin URI:        https://www.troop55.org/troop-press
 * Description:       Custom features for Scout troop websites.
 * Version:           0.4.62
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Thomas Thompson
 * Author URI:        https://github.com/tctt55
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       troop_press
 * Domain Path:       /languages
 * Update URI:        https://github.com/tctt55/troop-press
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Keep in step with "Version:" in the header above.
define( 'TRP_VERSION', '0.4.62' );
define( 'TRP_PATH', plugin_dir_path( __FILE__ ) );
define( 'TRP_URL', plugin_dir_url( __FILE__ ) );

/*
 * Updates: WordPress checks GitHub releases of tctt55/troop-press and offers
 * "Update now" on the Plugins screen when a release has a higher version.
 * Each release needs the plugin zip (made by build.ps1) attached to it.
 */
if ( is_readable( TRP_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php' ) ) {
	require_once TRP_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php';
	$trp_update_checker = YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
		'https://github.com/tctt55/troop-press/',
		__FILE__,
		'troop-press'
	);
	$trp_update_checker->getVcsApi()->enableReleaseAssets( '/troop-press.*\.zip($|[?&#])/i' );
}

// TODO: re-enable once these files exist.
// require_once TRP_PATH . 'includes/helpers.php';
// require_once TRP_PATH . 'includes/post-types.php';
// require_once TRP_PATH . 'includes/shortcodes.php';
require_once TRP_PATH . 'includes/install/install.php';
require_once TRP_PATH . 'includes/settings.php';
require_once TRP_PATH . 'includes/permissions.php';
require_once TRP_PATH . 'includes/invites.php';
require_once TRP_PATH . 'includes/terms.php';
require_once TRP_PATH . 'includes/ongoing.php';
require_once TRP_PATH . 'includes/term-locks.php';
require_once TRP_PATH . 'includes/applications.php';
require_once TRP_PATH . 'includes/elections.php';
require_once TRP_PATH . 'includes/events.php';
require_once TRP_PATH . 'includes/locations.php';
require_once TRP_PATH . 'includes/event-roles.php';
require_once TRP_PATH . 'includes/event-patrols.php'; // Weekend patrols (0.4.42).
require_once TRP_PATH . 'includes/training.php'; // Training and YPT (0.4.43).
require_once TRP_PATH . 'includes/awards.php'; // Awards: Texas Award first (0.4.44).
require_once TRP_PATH . 'includes/merit-badges.php'; // Merit badges and counselors, finder page (0.4.47).
require_once TRP_PATH . 'includes/mbc-survey.php'; // Merit badge counselor survey (0.4.53).
require_once TRP_PATH . 'includes/gmail-links.php'; // Email links open in Gmail, per user (0.4.51).
require_once TRP_PATH . 'includes/registration.php';
require_once TRP_PATH . 'includes/registration-form.php';
require_once TRP_PATH . 'includes/registration-cart.php';
require_once TRP_PATH . 'includes/registration-people.php';
require_once TRP_PATH . 'includes/registration-family.php';
require_once TRP_PATH . 'includes/registration-product.php';
require_once TRP_PATH . 'includes/registration-page.php';
require_once TRP_PATH . 'includes/woo-shared-login.php';
require_once TRP_PATH . 'includes/weather.php';
require_once TRP_PATH . 'includes/eagles.php';
require_once TRP_PATH . 'includes/new-scouts.php';
require_once TRP_PATH . 'includes/dues.php'; // Troop dues from the renewal form (0.4.54).
require_once TRP_PATH . 'includes/schools.php'; // Schools, filled from renewals (0.4.58).
require_once TRP_PATH . 'includes/scout-badges.php'; // Merit badges earned (Scoutbook import), Eagle progress chips (0.4.62).
require_once TRP_PATH . 'includes/rest.php';
require_once TRP_PATH . 'includes/emails.php';
require_once TRP_PATH . 'includes/activity.php';
require_once TRP_PATH . 'includes/unit-email.php';
require_once TRP_PATH . 'includes/contacts.php';
require_once TRP_PATH . 'includes/families.php';
require_once TRP_PATH . 'includes/sign-in.php';
require_once TRP_PATH . 'includes/expenses.php';
require_once TRP_PATH . 'includes/ical.php';
require_once TRP_PATH . 'includes/join.php';
require_once TRP_PATH . 'includes/planner.php';
require_once TRP_PATH . 'includes/notify.php';
require_once TRP_PATH . 'includes/history.php';
require_once TRP_PATH . 'includes/patrol-picks.php';
require_once TRP_PATH . 'includes/patrol-terms.php';
require_once TRP_PATH . 'modules/por-roster/por-roster.php';
require_once TRP_PATH . 'modules/applications/form.php';
require_once TRP_PATH . 'modules/patrols/patrols.php';
require_once TRP_PATH . 'modules/positions/positions.php'; // 0.4.61: [trp_positions] public Positions of Responsibility page.
require_once TRP_PATH . 'modules/timeline/timeline.php';
require_once TRP_PATH . 'modules/campouts/campouts.php';
require_once TRP_PATH . 'modules/campouts/checkin.php';
require_once TRP_PATH . 'modules/eagles/eagles.php';
require_once TRP_PATH . 'modules/join/join.php';
require_once TRP_PATH . 'modules/planner/planner.php';
require_once TRP_PATH . 'modules/history/history.php';

if ( is_admin() ) {
	require_once TRP_PATH . 'admin/admin.php';
	require_once TRP_PATH . 'admin/settings-page.php';
	require_once TRP_PATH . 'admin/shortcodes.php';
	require_once TRP_PATH . 'admin/permissions.php';
	require_once TRP_PATH . 'admin/join.php';
	require_once TRP_PATH . 'admin/history.php';
}

register_activation_hook( __FILE__, 'trp_activate' );
register_deactivation_hook( __FILE__, 'trp_deactivate' );

function trp_activate() {
	// Register post types first, then flush rewrite rules.
	// trp_register_post_types(); // TODO: define in includes/post-types.php.
	// trp_por_register_post_type(); // Retired: terms now come from Settings.
	trp_install();
	flush_rewrite_rules();
}

function trp_deactivate() {
	wp_clear_scheduled_hook( 'trp_ns_sync_hourly' ); // includes/new-scouts.php
	flush_rewrite_rules();
}