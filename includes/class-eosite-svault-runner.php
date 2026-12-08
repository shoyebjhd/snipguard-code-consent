<?php
/**
 * SnipVault Frontend Snippet Runner with Safe Mode, Global Pause & Consent Gating.
 *
 * @package EositeSnipvaultSnippets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Svault_Runner {

	/**
	 * Wire frontend hooks cleanly unless paused or in admin safe mode.
	 */
	public static function init() {
		if ( is_admin() || self::is_safe_mode() || self::is_globally_paused() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_css_snippets' ), 99 );
		add_action( 'wp_head', array( __CLASS__, 'render_head' ), 25 );
		add_action( 'wp_body_open', array( __CLASS__, 'render_body_open' ), 15 );
		add_action( 'wp_footer', array( __CLASS__, 'render_footer' ), 85 );
		add_filter( 'the_content', array( __CLASS__, 'inject_content_snippets' ), 25 );
	}

	/**
	 * Check whether logged-in administrator requested safe recovery bypass (?eosite_svault_safe=1).
	 *
	 * @return bool
	 */
	public static function is_safe_mode() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Explicit admin diagnostic query flag.
		return isset( $_GET['eosite_svault_safe'] ) && '1' === sanitize_key( wp_unslash( $_GET['eosite_svault_safe'] ) ) && current_user_can( 'manage_options' );
	}

	/**
	 * Check whether Global Panic Pause is active.
	 *
	 * @return bool
	 */
	public static function is_globally_paused() {
		return (bool) get_option( EOSITE_SVAULT_OPT_PAUSE, 0 );
	}

	/**
	 * Check whether a snippet matches active auth, device, post type, and URL path targets.
	 *
	 * @param array<string, mixed> $snip Normalized snippet definition.
	 * @return bool
	 */
	public static function matches_context( $snip ) {
		if ( empty( $snip['active'] ) || '' === trim( (string) $snip['code'] ) ) {
			return false;
		}

		if ( 'logged_out' === $snip['auth'] && is_user_logged_in() ) {
			return false;
		}
		if ( 'logged_in' === $snip['auth'] && ! is_user_logged_in() ) {
			return false;
		}
		if ( 'mobile' === ( $snip['device'] ?? 'all' ) && ! wp_is_mobile() ) {
			return false;
		}
		if ( 'desktop' === ( $snip['device'] ?? 'all' ) && wp_is_mobile() ) {
			return false;
		}

		switch ( $snip['scope'] ) {
			case 'front_page':
				return is_front_page();

			case 'post_types':
				$types = array_filter( array_map( 'sanitize_key', explode( ',', (string) $snip['post_types'] ) ) );
				return ! empty( $types ) && is_singular( $types );

			case 'url_match':
				$needles = array_filter( array_map( 'trim', explode( ',', (string) $snip['url_slugs'] ) ) );
				if ( empty( $needles ) ) {
					return false;
				}
				$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '/';
				foreach ( $needles as $needle ) {
					if ( false !== stripos( $req_uri, $needle ) ) {
						return true;
					}
				}
				return false;

			case 'sitewide':
			default:
				return true;
		}
	}

	/**
	 * Enqueue matching CSS snippets cleanly via wp_add_inline_style.
	 */
	public static function enqueue_css_snippets() {
		$snippets = eosite_svault_get_snippets();
		$css_buf  = array();
		foreach ( $snippets as $snip ) {
			if ( 'css' === $snip['type'] && self::matches_context( $snip ) ) {
				$css_buf[] = wp_strip_all_tags( (string) $snip['code'] );
			}
		}
		if ( ! empty( $css_buf ) ) {
			wp_register_style( 'eosite-svault-custom', false, array(), EOSITE_SVAULT_VERSION );
			wp_enqueue_style( 'eosite-svault-custom' );
			wp_add_inline_style( 'eosite-svault-custom', implode( "\n", $css_buf ) );
		}
	}

	/**
	 * Output snippets targeted for a specific hook location.
	 *
	 * @param string $location Target hook location.
	 */
	private static function emit_location( $location ) {
		$snippets = eosite_svault_get_snippets();
		usort(
			$snippets,
			static function ( $a, $b ) {
				return (int) ( $a['priority'] ?? 20 ) <=> (int) ( $b['priority'] ?? 20 );
			}
		);

		$consent_cfg = eosite_svault_get_consent_settings();
		$gate_active = ! empty( $consent_cfg['enabled'] );

		foreach ( $snippets as $snip ) {
			if ( $location !== $snip['location'] || 'css' === $snip['type'] || ! self::matches_context( $snip ) ) {
				continue;
			}
			self::emit_single( $snip, $gate_active );
		}
	}

	/**
	 * Print single JS, external JS, JSON-LD, or sanitized HTML snippet safely.
	 *
	 * @param array<string, mixed> $snip        Normalized snippet.
	 * @param bool                 $gate_active Whether Consent Mode gating is enabled.
	 */
	public static function emit_single( $snip, $gate_active ) {
		$code = trim( (string) $snip['code'] );
		if ( '' === $code ) {
			return;
		}

		if ( 'jsonld' === $snip['type'] && function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag(
				$code,
				array(
					'type'                  => 'application/ld+json',
					'data-eosite-svault-id' => esc_attr( $snip['id'] ),
				)
			);
			return;
		}

		if ( 'external_js' === $snip['type'] ) {
			$src = esc_url( $code );
			if ( '' === $src ) {
				return;
			}
			$load_mode = in_array( $snip['load_mode'] ?? '', array( 'defer', 'async', 'sync' ), true ) ? $snip['load_mode'] : 'defer';
			if ( $gate_active && 'essential' !== $snip['category'] && function_exists( 'wp_print_inline_script_tag' ) ) {
				$attrs = array(
					'type'                    => 'text/plain',
					'data-eosite-svault-id'   => esc_attr( $snip['id'] ),
					'data-eosite-svault-cat'  => esc_attr( $snip['category'] ),
					'data-eosite-svault-src'  => $src,
					'data-eosite-svault-load' => esc_attr( $load_mode ),
				);
				wp_print_inline_script_tag( '', $attrs );
				return;
			}
			if ( function_exists( 'wp_print_script_tag' ) ) {
				$attrs = array(
					'src'                   => $src,
					'data-eosite-svault-id' => esc_attr( $snip['id'] ),
				);
				if ( 'defer' === $load_mode ) {
					$attrs['defer'] = true;
				} elseif ( 'async' === $load_mode ) {
					$attrs['async'] = true;
				}
				wp_print_script_tag( $attrs );
			}
			return;
		}

		if ( 'js' === $snip['type'] && function_exists( 'wp_print_inline_script_tag' ) ) {
			$attrs = array( 'data-eosite-svault-id' => esc_attr( $snip['id'] ) );
			if ( $gate_active && 'essential' !== $snip['category'] ) {
				$attrs['type']                   = 'text/plain';
				$attrs['data-eosite-svault-cat'] = esc_attr( $snip['category'] );
			}
			wp_print_inline_script_tag( $code, $attrs );
			return;
		}

		$allowed = array_merge(
			wp_kses_allowed_html( 'post' ),
			array(
				'meta' => array(
					'name'       => true,
					'property'   => true,
					'content'    => true,
					'charset'    => true,
					'http-equiv' => true,
				),
				'link' => array(
					'rel'         => true,
					'href'        => true,
					'as'          => true,
					'type'        => true,
					'crossorigin' => true,
				),
			)
		);
		echo wp_kses( $code, $allowed ) . "\n";
	}

	/**
	 * Output wp_head snippets.
	 */
	public static function render_head() {
		self::emit_location( 'wp_head' );
	}

	/**
	 * Output wp_body_open snippets.
	 */
	public static function render_body_open() {
		self::emit_location( 'wp_body_open' );
	}

	/**
	 * Output wp_footer snippets.
	 */
	public static function render_footer() {
		self::emit_location( 'wp_footer' );
	}

	/**
	 * Wrap singular post content with before_content / after_content snippets.
	 *
	 * @param string $content Post content HTML.
	 * @return string
	 */
	public static function inject_content_snippets( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		ob_start();
		self::emit_location( 'before_content' );
		$before = (string) ob_get_clean();

		ob_start();
		self::emit_location( 'after_content' );
		$after = (string) ob_get_clean();

		return $before . $content . $after;
	}
}
