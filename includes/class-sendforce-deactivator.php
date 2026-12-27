<?php
/**
 * Plugin deactivator.
 *
 * @package SendForce
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SendForce_Deactivator
 *
 * Handles plugin deactivation tasks.
 */
class SendForce_Deactivator {

	/**
	 * Run deactivation tasks.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'sendforce_process_queue' );
		wp_clear_scheduled_hook( 'sendforce_cleanup_logs' );
		wp_clear_scheduled_hook( 'sendforce_send_daily_summary' );

		// Forget that this site is set up, so the next activation (or, on a
		// network, the site's next request) schedules those events again.
		// Network Activate only runs the activation hook on the main site;
		// without this the other sites kept "already set up" and never got
		// their daily log clean-up and summary back.
		delete_option( 'sendforce_db_version' );
	}
}
