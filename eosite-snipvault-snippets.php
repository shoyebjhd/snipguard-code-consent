<?php
/**
 * Plugin Name:       EOSITE SnipVault – Code Snippets & Consent Mode
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Lightweight header, body, footer, and content code snippets manager (JS, external scripts, CSS, HTML meta, JSON-LD Schema) with URL/post-type/device targeting, admin safe mode, global panic pause, and Google Consent Mode v2 script gating.
 * Version:           2.6.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eosite-snipvault-snippets
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_SVAULT_VERSION', '2.6.0' );
define( 'EOSITE_SVAULT_PATH', plugin_dir_path( __FILE__ ) );
define( 'EOSITE_SVAULT_URL', plugin_dir_url( __FILE__ ) );
define( 'EOSITE_SVAULT_BASENAME', plugin_basename( __FILE__ ) );
define( 'EOSITE_SVAULT_OPT_SNIPPETS', 'eosite_svault_snippets' );
define( 'EOSITE_SVAULT_OPT_CONSENT', 'eosite_svault_consent' );
define( 'EOSITE_SVAULT_OPT_PAUSE', 'eosite_svault_global_pause' );

require_once EOSITE_SVAULT_PATH . 'includes/class-eosite-svault-runner.php';
require_once EOSITE_SVAULT_PATH . 'includes/class-eosite-svault-consent.php';
require_once EOSITE_SVAULT_PATH . 'includes/class-eosite-svault-rest.php';
require_once EOSITE_SVAULT_PATH . 'includes/class-eosite-svault-admin.php';

/**
 * Retrieve consent & compliance settings merged with defaults.
 *
 * @return array<string, mixed>
 */
function eosite_svault_get_consent_settings() {
	$defaults = array(
		'enabled'          => 0,
		'consent_mode_v2'  => 1,
		'banner_position'  => 'bottom-left',
		'banner_theme'     => 'dark-violet',
		'banner_heading'   => 'Privacy & Cookie Preferences',
		'banner_message'   => 'We use essential storage for site functionality and optional analytics or marketing scripts with your permission.',
		'btn_accept'       => 'Accept All',
		'btn_essential'    => 'Essential Only',
		'floating_revisit' => 1,
		'policy_url'       => '',
	);
	$saved = get_option( EOSITE_SVAULT_OPT_CONSENT, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, $defaults );
}

/**
 * Retrieve saved snippets normalized safely.
 *
 * @return array<string, array<string, mixed>>
 */
function eosite_svault_get_snippets() {
	$raw = get_option( EOSITE_SVAULT_OPT_SNIPPETS, array() );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$clean = array();
	foreach ( $raw as $id => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$sid = sanitize_key( (string) ( $row['id'] ?? $id ) );
		if ( '' === $sid ) {
			continue;
		}
		$clean[ $sid ] = eosite_svault_normalize_snippet( $row, $sid );
	}
	return $clean;
}

/**
 * Normalize single snippet payload.
 *
 * @param array<string, mixed> $row Raw snippet values.
 * @param string               $sid Sanitized ID override.
 * @return array<string, mixed>
 */
function eosite_svault_normalize_snippet( $row, $sid = '' ) {
	$allowed_types     = array( 'js', 'external_js', 'css', 'html', 'jsonld' );
	$allowed_locations = array( 'wp_head', 'wp_body_open', 'wp_footer', 'before_content', 'after_content' );
	$allowed_cats      = array( 'essential', 'analytics', 'marketing' );
	$allowed_scopes    = array( 'sitewide', 'front_page', 'post_types', 'url_match' );
	$allowed_auth      = array( 'all', 'logged_out', 'logged_in' );
	$allowed_device    = array( 'all', 'desktop', 'mobile' );
	$allowed_load      = array( 'defer', 'async', 'sync' );

	$type     = in_array( $row['type'] ?? '', $allowed_types, true ) ? $row['type'] : 'html';
	$location = in_array( $row['location'] ?? '', $allowed_locations, true ) ? $row['location'] : 'wp_head';
	$category = in_array( $row['category'] ?? '', $allowed_cats, true ) ? $row['category'] : 'essential';
	$scope    = in_array( $row['scope'] ?? '', $allowed_scopes, true ) ? $row['scope'] : 'sitewide';
	$auth     = in_array( $row['auth'] ?? '', $allowed_auth, true ) ? $row['auth'] : 'all';
	$device   = in_array( $row['device'] ?? '', $allowed_device, true ) ? $row['device'] : 'all';
	$load     = in_array( $row['load_mode'] ?? '', $allowed_load, true ) ? $row['load_mode'] : 'defer';

	return array(
		'id'         => '' !== $sid ? $sid : sanitize_key( (string) ( $row['id'] ?? ( 'sv_' . wp_generate_password( 6, false, false ) ) ) ),
		'name'       => sanitize_text_field( (string) ( $row['name'] ?? 'Untitled Snippet' ) ),
		'active'     => ! empty( $row['active'] ) ? 1 : 0,
		'type'       => $type,
		'location'   => $location,
		'category'   => $category,
		'scope'      => $scope,
		'device'     => $device,
		'load_mode'  => $load,
		'post_types' => sanitize_text_field( (string) ( $row['post_types'] ?? 'post,page' ) ),
		'url_slugs'  => sanitize_text_field( (string) ( $row['url_slugs'] ?? '' ) ),
		'auth'       => $auth,
		'priority'   => max( 1, min( 99, (int) ( $row['priority'] ?? 20 ) ) ),
		'code'       => 'external_js' === $type ? esc_url_raw( trim( (string) ( $row['code'] ?? '' ) ) ) : (string) ( $row['code'] ?? '' ),
		'updated'    => sanitize_text_field( (string) ( $row['updated'] ?? gmdate( 'Y-m-d H:i' ) ) ),
	);
}

/**
 * Activation hook: seed non-autoloaded option defaults.
 */
function eosite_svault_activate() {
	if ( false === get_option( EOSITE_SVAULT_OPT_CONSENT, false ) ) {
		add_option( EOSITE_SVAULT_OPT_CONSENT, eosite_svault_get_consent_settings(), '', false );
	}
	if ( false === get_option( EOSITE_SVAULT_OPT_SNIPPETS, false ) ) {
		add_option( EOSITE_SVAULT_OPT_SNIPPETS, array(), '', false );
	}
	if ( false === get_option( EOSITE_SVAULT_OPT_PAUSE, false ) ) {
		add_option( EOSITE_SVAULT_OPT_PAUSE, 0, '', false );
	}
}
register_activation_hook( __FILE__, 'eosite_svault_activate' );

/**
 * Boot all SnipVault modules.
 */
function eosite_svault_boot() {
	Eosite_Svault_Consent::init();
	Eosite_Svault_Runner::init();
	Eosite_Svault_Rest::init();
	if ( is_admin() ) {
		Eosite_Svault_Admin::init();
	}
}
add_action( 'plugins_loaded', 'eosite_svault_boot' );
