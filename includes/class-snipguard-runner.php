<?php
/**
 * SnipGuard Frontend Snippet Execution Engine with Safe Mode & Conditional Scoping
 *
 * @package SnipGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SnipGuard_Runner {

	/**
	 * Wire frontend hooks cleanly.
	 */
	public static function init() {
		if ( is_admin() || self::is_safe_mode() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_css_snippets' ), 99 );
		add_action( 'wp_head', array( __CLASS__, 'render_head' ), 25 );
		add_action( 'wp_body_open', array( __CLASS__, 'render_body_open' ), 15 );
		add_action( 'wp_footer', array( __CLASS__, 'render_footer' ), 85 );
		add_filter( 'the_content', array( __CLASS__, 'inject_content_snippets' ), 25 );
	}

	/**
	 * Check whether logged-in administrator requested safe recovery bypass (?snipguard_safe=1).
	 *
	 * @return bool
	 */
	public static function is_safe_mode() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Explicit admin diagnostic query flag.
		return isset( $_GET['snipguard_safe'] ) && '1' === sanitize_key( wp_unslash( $_GET['snipguard_safe'] ) ) && current_user_can( 'manage_options' );
	}

	/**
	 * Check whether a snippet matches active auth, post type, and URL path targets.
	 *
	 * @param array<string, mixed> $snip Normalized snippet definition.
	 * @return bool
	 */
	private static function matches_context( $snip ) {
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
	 * Enqueue matching CSS snippets cleanly via wp_add_inline_style (zero raw style tags).
	 */
	public static function enqueue_css_snippets() {
		$snippets = snipguard_get_snippets();
		$css_buf  = array();
		foreach ( $snippets as $snip ) {
			if ( 'css' === $snip['type'] && self::matches_context( $snip ) ) {
				$css_buf[] = wp_strip_all_tags( (string) $snip['code'] );
			}
		}
		if ( ! empty( $css_buf ) ) {
			wp_register_style( 'snipguard-custom', false, array(), SNIPGUARD_VERSION );
			wp_enqueue_style( 'snipguard-custom' );
			wp_add_inline_style( 'snipguard-custom', implode( "\n", $css_buf ) );
		}
	}

	/**
	 * Output snippets targeted for a specific WordPress hook location.
	 *
	 * @param string $location Target hook location.
	 */
	private static function emit_location( $location ) {
		$snippets = snipguard_get_snippets();
		usort(
			$snippets,
			function ( $a, $b ) {
				return (int) ( $a['priority'] ?? 20 ) <=> (int) ( $b['priority'] ?? 20 );
			}
		);

		$consent_cfg = snipguard_get_consent_settings();
		$gate_active = ! empty( $consent_cfg['enabled'] );

		foreach ( $snippets as $snip ) {
			if ( $location !== $snip['location'] || 'css' === $snip['type'] || ! self::matches_context( $snip ) ) {
				continue;
			}
			self::emit_single( $snip, $gate_active );
		}
	}

	/**
	 * Print single JS, JSON-LD, or sanitized HTML snippet safely.
	 *
	 * @param array<string, mixed> $snip        Normalized snippet.
	 * @param bool                 $gate_active Whether Consent Mode gating is enabled.
	 */
	private static function emit_single( $snip, $gate_active ) {
		$code = trim( (string) $snip['code'] );
		if ( '' === $code ) {
			return;
		}

		if ( 'jsonld' === $snip['type'] && function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag(
				$code,
				array(
					'type'       => 'application/ld+json',
					'data-sg-id' => esc_attr( $snip['id'] ),
				)
			);
			return;
		}

		if ( 'js' === $snip['type'] && function_exists( 'wp_print_inline_script_tag' ) ) {
			$attrs = array( 'data-sg-id' => esc_attr( $snip['id'] ) );
			if ( $gate_active && 'essential' !== $snip['category'] ) {
				$attrs['type']        = 'text/plain';
				$attrs['data-sg-cat'] = esc_attr( $snip['category'] );
			}
			wp_print_inline_script_tag( $code, $attrs );
			return;
		}

		// HTML / Verification tags filtered strictly via safe meta/link/div whitelist.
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
	 * Output `wp_head` snippets.
	 */
	public static function render_head() {
		self::emit_location( 'wp_head' );
	}

	/**
	 * Output `wp_body_open` snippets.
	 */
	public static function render_body_open() {
		self::emit_location( 'wp_body_open' );
	}

	/**
	 * Output `wp_footer` snippets.
	 */
	public static function render_footer() {
		self::emit_location( 'wp_footer' );
	}

	/**
	 * Wrap post content with `before_content` / `after_content` HTML/JSON-LD snippets when matched.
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
