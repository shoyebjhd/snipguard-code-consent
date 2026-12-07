<?php
/**
 * Plugin Name:       SnipGuard
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Lightweight WPCode & HFCM alternative: manage header, body, footer, and content code snippets (HTML meta, CSS, JavaScript, JSON-LD Schema) with URL/post-type conditional rules, admin safe mode, and native Google Consent Mode v2 script gating.
 * Version:           1.2.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       snipguard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SNIPGUARD_VERSION', '1.2.0' );
define( 'SNIPGUARD_PATH', plugin_dir_path( __FILE__ ) );
define( 'SNIPGUARD_URL', plugin_dir_url( __FILE__ ) );
define( 'SNIPGUARD_BASENAME', plugin_basename( __FILE__ ) );
define( 'SNIPGUARD_OPT_SNIPPETS', 'snipguard_snippets' );
define( 'SNIPGUARD_OPT_CONSENT', 'snipguard_consent_settings' );

require_once SNIPGUARD_PATH . 'includes/class-snipguard-runner.php';
require_once SNIPGUARD_PATH . 'includes/class-snipguard-consent.php';
require_once SNIPGUARD_PATH . 'includes/class-snipguard-admin.php';

/**
 * Retrieve consent & compliance settings merged with defaults.
 *
 * @return array<string, mixed>
 */
function snipguard_get_consent_settings() {
	$defaults = array(
		'enabled'           => 0,
		'consent_mode_v2'   => 1,
		'banner_position'   => 'bottom-left',
		'banner_theme'      => 'dark-violet',
		'banner_heading'    => 'Privacy & Cookie Preferences',
		'banner_message'    => 'We use essential storage for site functionality and optional analytics/marketing scripts with your permission.',
		'btn_accept'        => 'Accept All',
		'btn_essential'     => 'Essential Only',
		'floating_revisit'  => 1,
		'policy_url'        => '',
	);
	$saved = get_option( SNIPGUARD_OPT_CONSENT, array() );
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
function snipguard_get_snippets() {
	$raw = get_option( SNIPGUARD_OPT_SNIPPETS, array() );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$clean = array();
	foreach ( $raw as $id => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$sid           = sanitize_key( (string) ( $row['id'] ?? $id ) );
		if ( '' === $sid ) {
			continue;
		}
		$clean[ $sid ] = snipguard_normalize_snippet( $row, $sid );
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
function snipguard_normalize_snippet( $row, $sid = '' ) {
	$allowed_types     = array( 'js', 'css', 'html', 'jsonld' );
	$allowed_locations = array( 'wp_head', 'wp_body_open', 'wp_footer', 'before_content', 'after_content' );
	$allowed_cats      = array( 'essential', 'analytics', 'marketing' );
	$allowed_scopes    = array( 'sitewide', 'front_page', 'post_types', 'url_match' );
	$allowed_auth      = array( 'all', 'logged_out', 'logged_in' );
	$allowed_device    = array( 'all', 'desktop', 'mobile' );

	$type     = in_array( $row['type'] ?? '', $allowed_types, true ) ? $row['type'] : 'html';
	$location = in_array( $row['location'] ?? '', $allowed_locations, true ) ? $row['location'] : 'wp_head';
	$category = in_array( $row['category'] ?? '', $allowed_cats, true ) ? $row['category'] : 'essential';
	$scope    = in_array( $row['scope'] ?? '', $allowed_scopes, true ) ? $row['scope'] : 'sitewide';
	$auth     = in_array( $row['auth'] ?? '', $allowed_auth, true ) ? $row['auth'] : 'all';
	$device   = in_array( $row['device'] ?? '', $allowed_device, true ) ? $row['device'] : 'all';

	return array(
		'id'         => '' !== $sid ? $sid : sanitize_key( (string) ( $row['id'] ?? ( 'sg_' . wp_generate_password( 6, false, false ) ) ) ),
		'name'       => sanitize_text_field( (string) ( $row['name'] ?? 'Untitled Snippet' ) ),
		'active'     => ! empty( $row['active'] ) ? 1 : 0,
		'type'       => $type,
		'location'   => $location,
		'category'   => $category,
		'scope'      => $scope,
		'device'     => $device,
		'post_types' => sanitize_text_field( (string) ( $row['post_types'] ?? 'post,page' ) ),
		'url_slugs'  => sanitize_text_field( (string) ( $row['url_slugs'] ?? '' ) ),
		'auth'       => $auth,
		'priority'   => max( 1, min( 99, (int) ( $row['priority'] ?? 20 ) ) ),
		'code'       => (string) ( $row['code'] ?? '' ),
		'updated'    => sanitize_text_field( (string) ( $row['updated'] ?? gmdate( 'Y-m-d H:i' ) ) ),
	);
}

/**
 * Initialize default option entries safely with autoload off.
 */
function snipguard_activate() {
	if ( false === get_option( SNIPGUARD_OPT_CONSENT, false ) ) {
		add_option( SNIPGUARD_OPT_CONSENT, snipguard_get_consent_settings(), '', 'no' );
	}
	if ( false === get_option( SNIPGUARD_OPT_SNIPPETS, false ) ) {
		add_option( SNIPGUARD_OPT_SNIPPETS, array(), '', 'no' );
	}
}
register_activation_hook( __FILE__, 'snipguard_activate' );

/**
 * Add direct Studio link inside Plugins screen.
 *
 * @param array<int, string> $links Existing plugin action links.
 * @return array<int, string>
 */
function snipguard_action_links( $links ) {
	array_unshift(
		$links,
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=snipguard' ) ),
			esc_html__( 'Snippets & Consent', 'snipguard' )
		)
	);
	return $links;
}
add_filter( 'plugin_action_links_' . SNIPGUARD_BASENAME, 'snipguard_action_links' );

SnipGuard_Consent::init();
SnipGuard_Runner::init();
if ( is_admin() ) {
	SnipGuard_Admin::init();
}
