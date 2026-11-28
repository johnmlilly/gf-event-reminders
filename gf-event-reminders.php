<?php
/**
 * Plugin Name:       GF Event Reminders
 * Description:       Send a Gravity Forms notification to every registrant N days before admin-defined event dates.
 * Version:           1.0.2
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            GF Event Reminders
 * License:           GPL-2.0-or-later
 * Text Domain:       gf-event-reminders
 */

defined( 'ABSPATH' ) || exit;

define( 'GFER_VERSION', '1.0.2' );
define( 'GFER_FILE', __FILE__ );
define( 'GFER_DIR', plugin_dir_path( __FILE__ ) );
define( 'GFER_URL', plugin_dir_url( __FILE__ ) );

/** Notification event key. */
const GFER_EVENT = 'gfer_scheduled';
/** WP-Cron hook name. */
const GFER_CRON_HOOK = 'gfer_hourly_reminders';

require_once GFER_DIR . 'includes/class-gfer-schedule.php';

register_activation_hook( __FILE__, 'gfer_activate' );
register_deactivation_hook( __FILE__, 'gfer_deactivate' );

function gfer_activate(): void {
	if ( ! wp_next_scheduled( GFER_CRON_HOOK ) ) {
		wp_schedule_event( time() + 60, 'hourly', GFER_CRON_HOOK );
	}
}

function gfer_deactivate(): void {
	wp_clear_scheduled_hook( GFER_CRON_HOOK );
	delete_transient( 'gfer_run_lock' );
}

add_action( 'gform_loaded', 'gfer_bootstrap', 5 );

function gfer_bootstrap(): void {
	if ( ! method_exists( 'GFForms', 'include_addon_framework' ) ) {
		return;
	}
	GFForms::include_addon_framework();

	require_once GFER_DIR . 'includes/class-gfer-recipients.php';
	require_once GFER_DIR . 'includes/class-gfer-scheduler.php';
	require_once GFER_DIR . 'includes/class-gfer-notification-settings.php';
	require_once GFER_DIR . 'includes/class-gfer-merge-tags.php';
	require_once GFER_DIR . 'includes/class-gfer-entry-sidebar.php';
	require_once GFER_DIR . 'includes/class-gfer-admin-notice.php';
	require_once GFER_DIR . 'includes/class-gfer-addon.php';

	GFAddOn::register( 'GFER_AddOn' );

	GFER_Notification_Settings::init();
	GFER_Merge_Tags::init();
	GFER_Entry_Sidebar::init();
	GFER_Admin_Notice::init();

	add_action( GFER_CRON_HOOK, array( 'GFER_Scheduler', 'cron_run' ) );

	// Self-heal: re-schedule if the event went missing (e.g. cron table reset, migration).
	add_action( 'init', static function () {
		if ( ! wp_next_scheduled( GFER_CRON_HOOK ) ) {
			wp_schedule_event( time() + 60, 'hourly', GFER_CRON_HOOK );
		}
	} );
}

/**
 * Admin notice if Gravity Forms is missing.
 */
add_action( 'admin_notices', static function () {
	if ( class_exists( 'GFForms' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'GF Event Reminders requires Gravity Forms 2.7 or later.', 'gf-event-reminders' ) . '</p></div>';
} );
