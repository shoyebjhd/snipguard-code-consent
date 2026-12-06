<?php
/**
 * SnipGuard GDPR / CCPA Banner & Google Consent Mode v2 Controller
 *
 * @package SnipGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SnipGuard_Consent {

	/**
	 * Initialize Consent Mode v2 head defaults & zero-bloat UI bar.
	 */
	public static function init() {
		add_shortcode( 'snipguard_consent_button', array( __CLASS__, 'render_revisit_shortcode' ) );
		if ( is_admin() ) {
			return;
		}
		$cfg = snipguard_get_consent_settings();
		if ( empty( $cfg['enabled'] ) ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_consent_assets' ) );
		if ( ! empty( $cfg['consent_mode_v2'] ) ) {
			add_action( 'wp_head', array( __CLASS__, 'emit_consent_mode_defaults' ), 1 );
		}
		add_action( 'wp_footer', array( __CLASS__, 'render_banner' ), 95 );
	}

	/**
	 * Enqueue tiny Consent UI CSS + unblocking JS.
	 */
	public static function enqueue_consent_assets() {
		wp_enqueue_style( 'snipguard-front', SNIPGUARD_URL . 'assets/front.css', array(), SNIPGUARD_VERSION );
		wp_enqueue_script( 'snipguard-front', SNIPGUARD_URL . 'assets/front.js', array(), SNIPGUARD_VERSION, true );
	}

	/**
	 * Emit Google Consent Mode v2 default denied state cleanly via wp_print_inline_script_tag.
	 */
	public static function emit_consent_mode_defaults() {
		if ( ! function_exists( 'wp_print_inline_script_tag' ) ) {
			return;
		}
		$js = "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}try{var c=localStorage.getItem('sg_consent_v2');var p=c?JSON.parse(c):{};gtag('consent','default',{ad_storage:p.marketing?'granted':'denied',ad_user_data:p.marketing?'granted':'denied',ad_personalization:p.marketing?'granted':'denied',analytics_storage:p.analytics?'granted':'denied',wait_for_update:500});}catch(e){}";
		wp_print_inline_script_tag( $js, array( 'id' => 'snipguard-gcm-default' ) );
	}

	/**
	 * Render `[snipguard_consent_button]` shortcode anywhere (e.g. Privacy Policy or footer).
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_revisit_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'label' => __( 'Manage Cookie Preferences', 'snipguard' ),
			),
			$atts,
			'snipguard_consent_button'
		);
		return '<button type="button" class="sg-revisit-btn" data-sg-open-prefs="1">' . esc_html( (string) $atts['label'] ) . '</button>';
	}

	/**
	 * Output accessible bottom GDPR/CCPA consent dialog + preferences toggle.
	 */
	public static function render_banner() {
		$cfg   = snipguard_get_consent_settings();
		$pos   = ( 'bottom-right' === $cfg['banner_position'] ) ? 'sg-pos-right' : 'sg-pos-left';
		$theme = 'sg-theme-' . sanitize_html_class( (string) ( $cfg['banner_theme'] ?? 'dark-violet' ) );
		?>
		<div id="sg-consent-banner" class="sg-consent-banner <?php echo esc_attr( $pos . ' ' . $theme ); ?>" role="dialog" aria-modal="false" aria-label="<?php echo esc_attr( (string) $cfg['banner_heading'] ); ?>" hidden>
			<div class="sg-consent-head">
				<strong><?php echo esc_html( (string) $cfg['banner_heading'] ); ?></strong>
				<button type="button" class="sg-pref-toggle" id="sg-customize-toggle"><?php esc_html_e( 'Customize', 'snipguard' ); ?></button>
			</div>
			<p class="sg-consent-msg">
				<?php echo esc_html( (string) $cfg['banner_message'] ); ?>
				<?php if ( '' !== trim( (string) $cfg['policy_url'] ) ) : ?>
					<a href="<?php echo esc_url( (string) $cfg['policy_url'] ); ?>"><?php esc_html_e( 'Privacy Policy', 'snipguard' ); ?></a>
				<?php endif; ?>
			</p>
			<div id="sg-pref-panel" class="sg-pref-panel" hidden>
				<label><input type="checkbox" checked disabled> <?php esc_html_e( 'Essential (Always Active)', 'snipguard' ); ?></label>
				<label><input type="checkbox" id="sg-chk-analytics"> <?php esc_html_e( 'Analytics & Performance', 'snipguard' ); ?></label>
				<label><input type="checkbox" id="sg-chk-marketing"> <?php esc_html_e( 'Marketing & Attribution', 'snipguard' ); ?></label>
			</div>
			<div class="sg-consent-actions">
				<button type="button" class="sg-btn sg-btn-sec" id="sg-btn-essential"><?php echo esc_html( (string) $cfg['btn_essential'] ); ?></button>
				<button type="button" class="sg-btn sg-btn-save" id="sg-btn-save" hidden><?php esc_html_e( 'Save Choices', 'snipguard' ); ?></button>
				<button type="button" class="sg-btn sg-btn-pri" id="sg-btn-accept"><?php echo esc_html( (string) $cfg['btn_accept'] ); ?></button>
			</div>
		</div>
		<?php if ( ! empty( $cfg['floating_revisit'] ) ) : ?>
			<button type="button" id="sg-floating-revisit" class="sg-floating-revisit <?php echo esc_attr( $pos . ' ' . $theme ); ?>" data-sg-open-prefs="1" aria-label="<?php esc_attr_e( 'Cookie Preferences', 'snipguard' ); ?>" hidden><?php esc_html_e( 'Cookies', 'snipguard' ); ?></button>
		<?php endif; ?>
		<?php
	}
}
