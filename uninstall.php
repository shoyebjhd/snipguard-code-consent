<?php
/**
 * Uninstall cleanup for SnipGuard.
 *
 * @package SnipGuard
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'snipguard_snippets' );
delete_option( 'snipguard_consent_settings' );
