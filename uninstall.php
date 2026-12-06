<?php
/**
 * Uninstall routine for BFSG-Pilot.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'bfsg_pilot_last_scan' );
delete_option( 'bfsg_pilot_autofixes' );
