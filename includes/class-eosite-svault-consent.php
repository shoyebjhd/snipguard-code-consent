<?php
/**
 * SnipVault GDPR / CCPA Banner & Google Consent Mode v2 Controller.
 *
 * @package EositeSnipvaultSnippets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Svault_Consent {

	/**
	 * Initialize Consent Mode v2 head defaults & zero-bloat UI bar.
	 */
	public static function init() {
		add_shortcode( 'eosite_svault_consent_button', array( __CLASS__, 'render_revisit_shortcode' ) );
		if ( is_admin() ) {
			return;
		}
		$cfg = eosite_svault_get_consent_settings();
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
		wp_enqueue_style( 'eosite-svault-front', EOSITE_SVAULT_URL . 'assets/front.css', array(), EOSITE_SVAULT_VERSION );
		wp_enqueue_script( 'eosite-svault-front', EOSITE_SVAULT_URL . 'assets/front.js', array(), EOSITE_SVAULT_VERSION, true );
	}

	/**
	 * Emit Google Consent Mode v2 default denied state cleanly via wp_print_inline_script_tag.
	 */
	public static function emit_consent_mode_defaults() {
		if ( ! function_exists( 'wp_print_inline_script_tag' ) ) {
			return;
		}
		$js = "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}try{var c=localStorage.getItem('eosite_svault_consent_v2');var p=c?JSON.parse(c):{};gtag('consent','default',{ad_storage:p.marketing?'granted':'denied',ad_user_data:p.marketing?'granted':'denied',ad_personalization:p.marketing?'granted':'denied',analytics_storage:p.analytics?'granted':'denied',wait_for_update:500});}catch(e){}";
		wp_print_inline_script_tag( $js, array( 'id' => 'eosite-svault-gcm-default' ) );
	}

	/**
	 * Render `[eosite_svault_consent_button]` shortcode anywhere.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_revisit_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'label' => __( 'Manage Cookie Preferences', 'eosite-snipvault-snippets' ),
			),
			$atts,
			'eosite_svault_consent_button'
		);
		return '<button type="button" class="eosite-svault-revisit-btn" data-eosite-svault-open="1">' . esc_html( (string) $atts['label'] ) . '</button>';
	}

	/**
	 * Output accessible GDPR/CCPA consent dialog + revisit pill.
	 */
	public static function render_banner() {
		$cfg   = eosite_svault_get_consent_settings();
		$pos   = in_array( $cfg['banner_position'], array( 'bottom-left', 'bottom-right', 'bottom-bar' ), true )
			? 'eosite-svault-pos-' . sanitize_html_class( $cfg['banner_position'] )
			: 'eosite-svault-pos-bottom-left';
		$theme = 'eosite-svault-theme-' . sanitize_html_class( (string) ( $cfg['banner_theme'] ?? 'dark-violet' ) );
		?>
		<div id="eosite-svault-banner" class="eosite-svault-banner <?php echo esc_attr( $pos . ' ' . $theme ); ?>" role="dialog" aria-modal="false" aria-label="<?php echo esc_attr( (string) $cfg['banner_heading'] ); ?>" hidden>
			<div class="eosite-svault-head">
				<strong><?php echo esc_html( (string) $cfg['banner_heading'] ); ?></strong>
				<button type="button" class="eosite-svault-pref-toggle" id="eosite-svault-customize-toggle"><?php esc_html_e( 'Customize', 'eosite-snipvault-snippets' ); ?></button>
			</div>
			<p class="eosite-svault-msg">
				<?php echo esc_html( (string) $cfg['banner_message'] ); ?>
				<?php if ( '' !== trim( (string) $cfg['policy_url'] ) ) : ?>
					<a href="<?php echo esc_url( (string) $cfg['policy_url'] ); ?>"><?php esc_html_e( 'Privacy Policy', 'eosite-snipvault-snippets' ); ?></a>
				<?php endif; ?>
			</p>
			<div id="eosite-svault-pref-panel" class="eosite-svault-pref-panel" hidden>
				<label><input type="checkbox" checked disabled> <?php esc_html_e( 'Essential (Always Active)', 'eosite-snipvault-snippets' ); ?></label>
				<label><input type="checkbox" id="eosite-svault-chk-analytics"> <?php esc_html_e( 'Analytics & Performance', 'eosite-snipvault-snippets' ); ?></label>
				<label><input type="checkbox" id="eosite-svault-chk-marketing"> <?php esc_html_e( 'Marketing & Attribution', 'eosite-snipvault-snippets' ); ?></label>
			</div>
			<div class="eosite-svault-actions">
				<button type="button" class="eosite-svault-btn eosite-svault-btn-sec" id="eosite-svault-btn-essential"><?php echo esc_html( (string) $cfg['btn_essential'] ); ?></button>
				<button type="button" class="eosite-svault-btn eosite-svault-btn-save" id="eosite-svault-btn-save" hidden><?php esc_html_e( 'Save Choices', 'eosite-snipvault-snippets' ); ?></button>
				<button type="button" class="eosite-svault-btn eosite-svault-btn-pri" id="eosite-svault-btn-accept"><?php echo esc_html( (string) $cfg['btn_accept'] ); ?></button>
			</div>
		</div>
		<?php if ( ! empty( $cfg['floating_revisit'] ) ) : ?>
			<button type="button" id="eosite-svault-revisit" class="eosite-svault-floating-revisit <?php echo esc_attr( $pos . ' ' . $theme ); ?>" data-eosite-svault-open="1" aria-label="<?php esc_attr_e( 'Cookie Preferences', 'eosite-snipvault-snippets' ); ?>" hidden><?php esc_html_e( 'Cookies', 'eosite-snipvault-snippets' ); ?></button>
		<?php endif; ?>
		<?php
	}
}
