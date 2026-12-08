<?php
/**
 * Authenticated REST API Endpoints for EOSITE SnipVault.
 *
 * @package EositeSnipvaultSnippets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Svault_Rest {

	/**
	 * Register REST routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Capability check for all admin snippet actions.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register SnipVault REST endpoints.
	 */
	public static function register_routes() {
		$routes = array(
			'/save-snippet'     => 'handle_save_snippet',
			'/toggle-snippet'   => 'handle_toggle_snippet',
			'/delete-snippet'   => 'handle_delete_snippet',
			'/toggle-pause'     => 'handle_toggle_pause',
			'/import-json'      => 'handle_import_json',
			'/save-consent'     => 'handle_save_consent',
			'/restore-revision' => 'handle_restore_revision',
		);

		foreach ( $routes as $route => $method ) {
			register_rest_route(
				'eosite-svault/v1',
				$route,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, $method ),
				)
			);
		}
	}

	/**
	 * Save or update snippet safely.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_save_snippet( WP_REST_Request $req ) {
		$raw      = (array) $req->get_json_params();
		$sid      = sanitize_key( (string) ( $raw['id'] ?? '' ) );
		$snippets = eosite_svault_get_snippets();
		$snip     = eosite_svault_normalize_snippet( $raw, $sid );

		if ( '' === trim( (string) $snip['code'] ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Snippet code or URL cannot be empty.', 'eosite-snipvault-snippets' ) ), 400 );
		}

		if ( isset( $snippets[ $snip['id'] ] ) ) {
			$revs = get_option( 'eosite_svault_revisions', array() );
			if ( ! is_array( $revs ) ) {
				$revs = array();
			}
			array_unshift(
				$revs,
				array(
					'rev_id'   => 'r_' . wp_generate_password( 6, false, false ),
					'saved_at' => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
					'snippet'  => $snippets[ $snip['id'] ],
				)
			);
			update_option( 'eosite_svault_revisions', array_slice( $revs, 0, 10 ), false );
		}

		$snippets[ $snip['id'] ] = $snip;
		update_option( EOSITE_SVAULT_OPT_SNIPPETS, $snippets, false );
		return rest_ensure_response(
			array(
				'snippet' => $snip,
				'message' => __( 'Snippet saved cleanly.', 'eosite-snipvault-snippets' ),
			)
		);
	}

	/**
	 * Toggle single snippet active status.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_toggle_snippet( WP_REST_Request $req ) {
		$b        = (array) $req->get_json_params();
		$sid      = sanitize_key( (string) ( $b['id'] ?? '' ) );
		$snippets = eosite_svault_get_snippets();
		if ( ! isset( $snippets[ $sid ] ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Snippet not found.', 'eosite-snipvault-snippets' ) ), 404 );
		}
		$snippets[ $sid ]['active'] = empty( $snippets[ $sid ]['active'] ) ? 1 : 0;
		update_option( EOSITE_SVAULT_OPT_SNIPPETS, $snippets, false );

		return rest_ensure_response(
			array(
				'active'  => $snippets[ $sid ]['active'],
				'message' => $snippets[ $sid ]['active']
					? __( 'Snippet activated.', 'eosite-snipvault-snippets' )
					: __( 'Snippet paused.', 'eosite-snipvault-snippets' ),
			)
		);
	}

	/**
	 * Delete snippet by ID.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_delete_snippet( WP_REST_Request $req ) {
		$b        = (array) $req->get_json_params();
		$sid      = sanitize_key( (string) ( $b['id'] ?? '' ) );
		$snippets = eosite_svault_get_snippets();
		unset( $snippets[ $sid ] );
		update_option( EOSITE_SVAULT_OPT_SNIPPETS, $snippets, false );
		return rest_ensure_response( array( 'message' => __( 'Snippet deleted.', 'eosite-snipvault-snippets' ) ) );
	}

	/**
	 * Toggle global panic pause for all frontend snippets.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_toggle_pause( WP_REST_Request $req ) {
		$b      = (array) $req->get_json_params();
		$paused = ! empty( $b['paused'] ) ? 1 : 0;
		update_option( EOSITE_SVAULT_OPT_PAUSE, $paused, false );

		return rest_ensure_response(
			array(
				'paused'  => (bool) $paused,
				'message' => $paused
					? __( 'Global Panic Pause enabled — all frontend snippets suspended.', 'eosite-snipvault-snippets' )
					: __( 'Global Panic Pause disabled — active snippets resumed.', 'eosite-snipvault-snippets' ),
			)
		);
	}

	/**
	 * Import snippets array from JSON export payload safely.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_import_json( WP_REST_Request $req ) {
		$b        = (array) $req->get_json_params();
		$raw_json = (string) ( $b['payload'] ?? '' );
		$decoded  = json_decode( $raw_json, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Invalid JSON payload. Expected an array of snippets.', 'eosite-snipvault-snippets' ) ), 400 );
		}
		$snippets = eosite_svault_get_snippets();
		$added    = 0;
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) || '' === trim( (string) ( $row['code'] ?? '' ) ) ) {
				continue;
			}
			$norm                    = eosite_svault_normalize_snippet( $row );
			$snippets[ $norm['id'] ] = $norm;
			++$added;
		}
		if ( 0 === $added ) {
			return new WP_REST_Response( array( 'message' => __( 'No valid snippets found inside JSON.', 'eosite-snipvault-snippets' ) ), 400 );
		}
		update_option( EOSITE_SVAULT_OPT_SNIPPETS, $snippets, false );
		return rest_ensure_response(
			array(
				'imported' => $added,
				'message'  => sprintf(
					/* translators: %d: number of snippets imported. */
					__( 'Imported %d snippet(s) cleanly.', 'eosite-snipvault-snippets' ),
					$added
				),
			)
		);
	}

	/**
	 * Save Consent Mode v2 & GDPR Banner settings safely.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_save_consent( WP_REST_Request $req ) {
		$b    = (array) $req->get_json_params();
		$pos  = in_array( $b['banner_position'] ?? '', array( 'bottom-left', 'bottom-right', 'bottom-bar' ), true ) ? $b['banner_position'] : 'bottom-left';
		$thm  = in_array( $b['banner_theme'] ?? '', array( 'dark-violet', 'light-clean', 'slate-minimal' ), true ) ? $b['banner_theme'] : 'dark-violet';
		$data = array(
			'enabled'          => ! empty( $b['enabled'] ) ? 1 : 0,
			'consent_mode_v2'  => ! empty( $b['consent_mode_v2'] ) ? 1 : 0,
			'banner_position'  => $pos,
			'banner_theme'     => $thm,
			'banner_heading'   => sanitize_text_field( (string) ( $b['banner_heading'] ?? 'Privacy & Cookie Preferences' ) ),
			'banner_message'   => sanitize_textarea_field( (string) ( $b['banner_message'] ?? '' ) ),
			'btn_accept'       => sanitize_text_field( (string) ( $b['btn_accept'] ?? 'Accept All' ) ),
			'btn_essential'    => sanitize_text_field( (string) ( $b['btn_essential'] ?? 'Essential Only' ) ),
			'floating_revisit' => ! empty( $b['floating_revisit'] ) ? 1 : 0,
			'policy_url'       => esc_url_raw( (string) ( $b['policy_url'] ?? '' ) ),
		);
		update_option( EOSITE_SVAULT_OPT_CONSENT, $data, false );
		return rest_ensure_response( array( 'message' => __( 'Consent Mode v2 and banner settings saved.', 'eosite-snipvault-snippets' ) ) );
	}

	/**
	 * Restore a previously snapshotted snippet revision cleanly.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_restore_revision( WP_REST_Request $req ) {
		$b      = (array) $req->get_json_params();
		$rev_id = sanitize_key( (string) ( $b['rev_id'] ?? '' ) );
		$revs   = get_option( 'eosite_svault_revisions', array() );
		if ( ! is_array( $revs ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Revision not found.', 'eosite-snipvault-snippets' ) ), 404 );
		}
		foreach ( $revs as $rev ) {
			if ( isset( $rev['rev_id'] ) && $rev['rev_id'] === $rev_id && ! empty( $rev['snippet'] ) && is_array( $rev['snippet'] ) ) {
				$snippets              = eosite_svault_get_snippets();
				$restored              = eosite_svault_normalize_snippet( $rev['snippet'], (string) ( $rev['snippet']['id'] ?? '' ) );
				$snippets[ $restored['id'] ] = $restored;
				update_option( EOSITE_SVAULT_OPT_SNIPPETS, $snippets, false );
				return rest_ensure_response(
					array(
						'restored' => true,
						'snippet'  => $restored,
						'message'  => __( 'Snippet revision restored cleanly.', 'eosite-snipvault-snippets' ),
					)
				);
			}
		}
		return new WP_REST_Response( array( 'message' => __( 'Revision ID not found.', 'eosite-snipvault-snippets' ) ), 404 );
	}
}
