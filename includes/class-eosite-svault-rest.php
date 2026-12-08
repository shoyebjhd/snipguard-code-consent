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

		register_rest_route(
			'eosite-svault/v1',
			'/bundle',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, 'handle_export_bundle' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'callback'            => array( __CLASS__, 'handle_import_bundle' ),
				),
			)
		);
	}

	/**
	 * Validate snippet code before saving (hard-fail invalid JSON-LD or unclosed <script>/<style> tags; warn on bracket imbalances).
	 *
	 * @param string $type Snippet type (`js`, `external_js`, `css`, `html`, `jsonld`).
	 * @param string $code Raw snippet code or URL.
	 * @return array<string, mixed>
	 */
	public static function validate_snippet_code( $type, $code ) {
		$errors   = array();
		$warnings = array();
		$trimmed  = trim( (string) $code );

		if ( '' === $trimmed ) {
			$errors[] = __( 'Line 1: Snippet code or URL cannot be empty.', 'eosite-snipvault-snippets' );
			return array(
				'ok'       => false,
				'errors'   => $errors,
				'warnings' => $warnings,
			);
		}

		if ( 'external_js' === $type ) {
			if ( ! wp_http_validate_url( $trimmed ) ) {
				$errors[] = __( 'Line 1: External script must be a valid HTTP/HTTPS URL.', 'eosite-snipvault-snippets' );
			}
			return array(
				'ok'       => empty( $errors ),
				'errors'   => $errors,
				'warnings' => $warnings,
			);
		}

		if ( 'jsonld' === $type ) {
			json_decode( $trimmed, true );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				$errors[] = sprintf(
					/* translators: %s: json_last_error_msg output. */
					__( 'JSON-LD syntax error: %s.', 'eosite-snipvault-snippets' ),
					json_last_error_msg()
				);
			}
		}

		// Tag balance check for <script> and <style> across html/js/css/jsonld.
		foreach ( array( 'script', 'style' ) as $tag ) {
			if ( preg_match_all( '#<(/?)' . $tag . '\b[^>]*>#i', $code, $matches, PREG_OFFSET_CAPTURE ) ) {
				$open_stack = array();
				foreach ( $matches[1] as $idx => $slash_match ) {
					$is_close = '' !== $slash_match[0];
					$offset   = (int) $matches[0][ $idx ][1];
					$line     = substr_count( substr( $code, 0, $offset ), "\n" ) + 1;
					if ( ! $is_close ) {
						$open_stack[] = $line;
					} elseif ( empty( $open_stack ) ) {
						$errors[] = sprintf(
							/* translators: 1: line number, 2: tag name. */
							__( 'Line %1$d: Unexpected closing </%2$s> tag with no matching opening tag.', 'eosite-snipvault-snippets' ),
							$line,
							$tag
						);
					} else {
						array_pop( $open_stack );
					}
				}
				foreach ( $open_stack as $open_line ) {
					$errors[] = sprintf(
						/* translators: 1: line number, 2: tag name. */
						__( 'Line %1$d: Unclosed <%2$s> tag detected.', 'eosite-snipvault-snippets' ),
						$open_line,
						$tag
					);
				}
			}
		}

		// Non-blocking bracket/brace balance warnings for js, css, and jsonld.
		if ( in_array( $type, array( 'js', 'css', 'jsonld' ), true ) ) {
			$warnings = self::scan_bracket_warnings( $code );
		}

		return array(
			'ok'       => empty( $errors ),
			'errors'   => $errors,
			'warnings' => $warnings,
		);
	}

	/**
	 * Scan code for unbalanced (), {}, [] outside quoted strings and comments (advisory warnings).
	 *
	 * @param string $code Source text.
	 * @return array<int, string>
	 */
	private static function scan_bracket_warnings( $code ) {
		$warnings = array();
		$stack    = array();
		$pairs    = array(
			'(' => ')',
			'{' => '}',
			'[' => ']',
		);
		$closing  = array_flip( $pairs );
		$len      = strlen( $code );
		$line     = 1;
		$in_str   = '';
		$in_lc    = false;
		$in_bc    = false;

		for ( $i = 0; $i < $len; $i++ ) {
			$ch   = $code[ $i ];
			$next = ( $i + 1 < $len ) ? $code[ $i + 1 ] : '';

			if ( "\n" === $ch ) {
				++$line;
				$in_lc = false;
				continue;
			}
			if ( $in_lc ) {
				continue;
			}
			if ( $in_bc ) {
				if ( '*' === $ch && '/' === $next ) {
					$in_bc = false;
					++$i;
				}
				continue;
			}
			if ( '' !== $in_str ) {
				if ( '\\' === $ch ) {
					++$i;
					continue;
				}
				if ( $ch === $in_str ) {
					$in_str = '';
				}
				continue;
			}
			if ( '/' === $ch && '/' === $next ) {
				$in_lc = true;
				++$i;
				continue;
			}
			if ( '/' === $ch && '*' === $next ) {
				$in_bc = true;
				++$i;
				continue;
			}
			if ( '"' === $ch || "'" === $ch || '`' === $ch ) {
				$in_str = $ch;
				continue;
			}
			if ( isset( $pairs[ $ch ] ) ) {
				$stack[] = array(
					'char' => $ch,
					'line' => $line,
				);
			} elseif ( isset( $closing[ $ch ] ) ) {
				if ( empty( $stack ) ) {
					$warnings[] = sprintf(
						/* translators: 1: line number, 2: bracket character. */
						__( 'Line %1$d: Unmatched closing "%2$s".', 'eosite-snipvault-snippets' ),
						$line,
						$ch
					);
				} else {
					$top = array_pop( $stack );
					if ( $pairs[ $top['char'] ] !== $ch ) {
						$warnings[] = sprintf(
							/* translators: 1: line number, 2: expected char, 3: found char. */
							__( 'Line %1$d: Expected "%2$s" before "%3$s".', 'eosite-snipvault-snippets' ),
							$line,
							$pairs[ $top['char'] ],
							$ch
						);
					}
				}
			}
		}

		foreach ( array_slice( $stack, 0, 5 ) as $unclosed ) {
			$warnings[] = sprintf(
				/* translators: 1: line number, 2: opening bracket char. */
				__( 'Line %1$d: Potentially unclosed "%2$s".', 'eosite-snipvault-snippets' ),
				$unclosed['line'],
				$unclosed['char']
			);
		}

		return array_slice( $warnings, 0, 5 );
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

		$validation = self::validate_snippet_code( (string) $snip['type'], (string) $snip['code'] );
		if ( empty( $validation['ok'] ) ) {
			return new WP_REST_Response(
				array(
					'message'  => implode( ' ', $validation['errors'] ),
					'errors'   => $validation['errors'],
					'warnings' => $validation['warnings'],
				),
				400
			);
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
		$msg = __( 'Snippet saved cleanly.', 'eosite-snipvault-snippets' );
		if ( ! empty( $validation['warnings'] ) ) {
			$msg = sprintf(
				/* translators: %s: warning summary. */
				__( 'Snippet saved with warning: %s', 'eosite-snipvault-snippets' ),
				implode( ' ', $validation['warnings'] )
			);
		}
		return rest_ensure_response(
			array(
				'snippet'  => $snip,
				'warnings' => $validation['warnings'],
				'message'  => $msg,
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
	 * Build sanitized Consent settings array from request payload.
	 *
	 * @param array<string, mixed> $b Raw settings input.
	 * @return array<string, mixed>
	 */
	private static function sanitize_consent_payload( array $b ) {
		$pos = in_array( $b['banner_position'] ?? '', array( 'bottom-left', 'bottom-right', 'bottom-bar' ), true ) ? $b['banner_position'] : 'bottom-left';
		$thm = in_array( $b['banner_theme'] ?? '', array( 'dark-violet', 'light-clean', 'slate-minimal' ), true ) ? $b['banner_theme'] : 'dark-violet';
		return array(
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
	}

	/**
	 * Save Consent Mode v2 & GDPR Banner settings safely.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_save_consent( WP_REST_Request $req ) {
		$data = self::sanitize_consent_payload( (array) $req->get_json_params() );
		update_option( EOSITE_SVAULT_OPT_CONSENT, $data, false );
		return rest_ensure_response( array( 'message' => __( 'Consent Mode v2 and banner settings saved.', 'eosite-snipvault-snippets' ) ) );
	}

	/**
	 * Build full snippets + Consent Mode v2 settings bundle payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_bundle_payload() {
		return array(
			'plugin'      => 'eosite-snipvault-snippets',
			'version'     => EOSITE_SVAULT_VERSION,
			'exported_at' => gmdate( 'c' ),
			'snippets'    => array_values( eosite_svault_get_snippets() ),
			'consent'     => eosite_svault_get_consent_settings(),
		);
	}

	/**
	 * Export full snippets + Consent Mode v2 settings bundle.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_export_bundle() {
		return rest_ensure_response( self::get_bundle_payload() );
	}

	/**
	 * Import full snippets + Consent Mode v2 bundle with duplicate-ID collision handling.
	 *
	 * @param WP_REST_Request $req Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_import_bundle( WP_REST_Request $req ) {
		$b              = (array) $req->get_json_params();
		$collision_mode = in_array( $b['collision_mode'] ?? '', array( 'rename', 'overwrite', 'skip' ), true ) ? $b['collision_mode'] : 'rename';
		$bundle         = isset( $b['payload'] ) && is_string( $b['payload'] ) ? json_decode( $b['payload'], true ) : $b;
		if ( ! is_array( $bundle ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Invalid JSON bundle payload.', 'eosite-snipvault-snippets' ) ), 400 );
		}

		$raw_snippets    = isset( $bundle['snippets'] ) && is_array( $bundle['snippets'] ) ? $bundle['snippets'] : ( wp_is_numeric_array( $bundle ) ? $bundle : array() );
		$snippets        = eosite_svault_get_snippets();
		$added           = 0;
		$renamed         = 0;
		$skipped         = 0;
		$consent_updated = false;

		foreach ( $raw_snippets as $row ) {
			if ( ! is_array( $row ) || '' === trim( (string) ( $row['code'] ?? '' ) ) ) {
				++$skipped;
				continue;
			}
			$norm = eosite_svault_normalize_snippet( $row );
			$val  = self::validate_snippet_code( (string) $norm['type'], (string) $norm['code'] );
			if ( empty( $val['ok'] ) ) {
				++$skipped;
				continue;
			}

			$sid = (string) $norm['id'];
			if ( isset( $snippets[ $sid ] ) ) {
				if ( 'skip' === $collision_mode ) {
					++$skipped;
					continue;
				}
				if ( 'rename' === $collision_mode ) {
					$base = $sid;
					$n    = 2;
					while ( isset( $snippets[ $base . '_' . $n ] ) ) {
						++$n;
					}
					$sid        = $base . '_' . $n;
					$norm['id'] = $sid;
					++$renamed;
				}
			}

			$snippets[ $sid ] = $norm;
			++$added;
		}

		if ( $added > 0 ) {
			update_option( EOSITE_SVAULT_OPT_SNIPPETS, $snippets, false );
		}

		if ( isset( $bundle['consent'] ) && is_array( $bundle['consent'] ) ) {
			update_option( EOSITE_SVAULT_OPT_CONSENT, self::sanitize_consent_payload( $bundle['consent'] ), false );
			$consent_updated = true;
		}

		if ( 0 === $added && ! $consent_updated ) {
			return new WP_REST_Response( array( 'message' => __( 'No valid snippets or consent settings imported from bundle.', 'eosite-snipvault-snippets' ) ), 400 );
		}

		return rest_ensure_response(
			array(
				'imported'        => $added,
				'renamed'         => $renamed,
				'skipped'         => $skipped,
				'consent_updated' => $consent_updated,
				'message'         => sprintf(
					/* translators: 1: imported count, 2: renamed collision count, 3: skipped count. */
					__( 'Bundle imported: %1$d snippet(s) (%2$d renamed on ID collision, %3$d skipped).', 'eosite-snipvault-snippets' ),
					$added,
					$renamed,
					$skipped
				),
			)
		);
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
