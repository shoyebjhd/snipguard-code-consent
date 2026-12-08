<?php
/**
 * Uninstall cleanup for EOSITE SnipVault – Code Snippets & Consent Mode.
 *
 * @package EositeSnipvaultSnippets
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_svault_snippets' );
delete_option( 'eosite_svault_consent' );
delete_option( 'eosite_svault_global_pause' );
delete_option( 'eosite_svault_revisions' );
