<?php
/**
 * SnipGuard Admin Studio & AJAX Handlers
 *
 * @package SnipGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SnipGuard_Admin {

	/**
	 * Wire admin page, assets, and AJAX endpoints.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_snipguard_save_snippet', array( __CLASS__, 'ajax_save_snippet' ) );
		add_action( 'wp_ajax_snipguard_import_json', array( __CLASS__, 'ajax_import_json' ) );
		add_action( 'wp_ajax_snipguard_toggle_snippet', array( __CLASS__, 'ajax_toggle_snippet' ) );
		add_action( 'wp_ajax_snipguard_delete_snippet', array( __CLASS__, 'ajax_delete_snippet' ) );
		add_action( 'wp_ajax_snipguard_save_consent', array( __CLASS__, 'ajax_save_consent' ) );
	}

	/**
	 * Register SnipGuard top-level Studio page.
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'SnipGuard', 'snipguard' ),
			__( 'SnipGuard', 'snipguard' ),
			'manage_options',
			'snipguard',
			array( __CLASS__, 'render_page' ),
			'dashicons-editor-code',
			66
		);
	}

	/**
	 * Enqueue Studio assets cleanly on SnipGuard page only.
	 *
	 * @param string $hook Admin page hook suffix.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'toplevel_page_snipguard' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'snipguard-admin', SNIPGUARD_URL . 'assets/admin.css', array(), SNIPGUARD_VERSION );
		wp_enqueue_script( 'snipguard-admin', SNIPGUARD_URL . 'assets/admin.js', array(), SNIPGUARD_VERSION, true );
		wp_localize_script(
			'snipguard-admin',
			'SnipGuardAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'snipguard_nonce' ),
				'snippets' => array_values( snipguard_get_snippets() ),
			)
		);
	}

	/**
	 * AJAX: Save/update snippet cleanly.
	 */
	public static function ajax_save_snippet() {
		check_ajax_referer( 'snipguard_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'snipguard' ) ), 403 );
		}
		$raw      = wp_unslash( $_POST );
		$sid      = sanitize_key( (string) ( $raw['id'] ?? '' ) );
		$snippets = snipguard_get_snippets();
		$snip     = snipguard_normalize_snippet( $raw, $sid );

		if ( '' === trim( (string) $snip['code'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Snippet code cannot be empty.', 'snipguard' ) ), 400 );
		}

		$snippets[ $snip['id'] ] = $snip;
		update_option( SNIPGUARD_OPT_SNIPPETS, $snippets, false );
		wp_send_json_success( array( 'message' => __( 'Snippet saved.', 'snipguard' ) ) );
	}

	/**
	 * AJAX: Import snippets array from JSON export payload cleanly.
	 */
	public static function ajax_import_json() {
		check_ajax_referer( 'snipguard_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'snipguard' ) ), 403 );
		}
		$raw_json = (string) wp_unslash( $_POST['payload'] ?? '' );
		$decoded  = json_decode( $raw_json, true );
		if ( ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid JSON payload. Expected an array of snippets.', 'snipguard' ) ), 400 );
		}
		$snippets = snipguard_get_snippets();
		$added    = 0;
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) || '' === trim( (string) ( $row['code'] ?? '' ) ) ) {
				continue;
			}
			$norm                    = snipguard_normalize_snippet( $row );
			$snippets[ $norm['id'] ] = $norm;
			++$added;
		}
		if ( 0 === $added ) {
			wp_send_json_error( array( 'message' => __( 'No valid snippets found inside JSON.', 'snipguard' ) ), 400 );
		}
		update_option( SNIPGUARD_OPT_SNIPPETS, $snippets, false );
		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %d: number of snippets imported. */
					__( 'Imported %d snippet(s) cleanly.', 'snipguard' ),
					$added
				),
			)
		);
	}

	/**
	 * AJAX: Toggle snippet active state.
	 */
	public static function ajax_toggle_snippet() {
		check_ajax_referer( 'snipguard_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'snipguard' ) ), 403 );
		}
		$sid      = sanitize_key( (string) wp_unslash( $_POST['id'] ?? '' ) );
		$snippets = snipguard_get_snippets();
		if ( ! isset( $snippets[ $sid ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Snippet not found.', 'snipguard' ) ), 404 );
		}
		$snippets[ $sid ]['active'] = empty( $snippets[ $sid ]['active'] ) ? 1 : 0;
		update_option( SNIPGUARD_OPT_SNIPPETS, $snippets, false );
		wp_send_json_success(
			array(
				'active'  => $snippets[ $sid ]['active'],
				'message' => $snippets[ $sid ]['active'] ? __( 'Snippet activated.', 'snipguard' ) : __( 'Snippet paused.', 'snipguard' ),
			)
		);
	}

	/**
	 * AJAX: Delete snippet by ID.
	 */
	public static function ajax_delete_snippet() {
		check_ajax_referer( 'snipguard_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'snipguard' ) ), 403 );
		}
		$sid      = sanitize_key( (string) wp_unslash( $_POST['id'] ?? '' ) );
		$snippets = snipguard_get_snippets();
		unset( $snippets[ $sid ] );
		update_option( SNIPGUARD_OPT_SNIPPETS, $snippets, false );
		wp_send_json_success( array( 'message' => __( 'Snippet deleted.', 'snipguard' ) ) );
	}

	/**
	 * AJAX: Save Google Consent Mode v2 & Banner configuration.
	 */
	public static function ajax_save_consent() {
		check_ajax_referer( 'snipguard_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'snipguard' ) ), 403 );
		}
		$raw   = wp_unslash( $_POST );
		$pos   = in_array( $raw['banner_position'] ?? '', array( 'bottom-left', 'bottom-right' ), true ) ? $raw['banner_position'] : 'bottom-left';
		$theme = in_array( $raw['banner_theme'] ?? '', array( 'dark-violet', 'midnight-slate', 'clean-light' ), true ) ? $raw['banner_theme'] : 'dark-violet';
		$clean = array(
			'enabled'          => ! empty( $raw['enabled'] ) ? 1 : 0,
			'consent_mode_v2'  => ! empty( $raw['consent_mode_v2'] ) ? 1 : 0,
			'banner_position'  => $pos,
			'banner_theme'     => $theme,
			'banner_heading'   => sanitize_text_field( (string) ( $raw['banner_heading'] ?? '' ) ),
			'banner_message'   => sanitize_text_field( (string) ( $raw['banner_message'] ?? '' ) ),
			'btn_accept'       => sanitize_text_field( (string) ( $raw['btn_accept'] ?? 'Accept All' ) ),
			'btn_essential'    => sanitize_text_field( (string) ( $raw['btn_essential'] ?? 'Essential Only' ) ),
			'floating_revisit' => ! empty( $raw['floating_revisit'] ) ? 1 : 0,
			'policy_url'       => esc_url_raw( (string) ( $raw['policy_url'] ?? '' ) ),
		);
		update_option( SNIPGUARD_OPT_CONSENT, $clean, false );
		wp_send_json_success( array( 'message' => __( 'Consent Mode & banner settings saved.', 'snipguard' ) ) );
	}

	/**
	 * Render SnipGuard Admin Studio screen.
	 */
	public static function render_page() {
		$snippets = snipguard_get_snippets();
		$consent  = snipguard_get_consent_settings();
		$active_n = 0;
		$gated_n  = 0;
		$bytes    = 0;
		foreach ( $snippets as $row ) {
			if ( ! empty( $row['active'] ) ) {
				++$active_n;
				$bytes += strlen( (string) $row['code'] );
				if ( 'essential' !== $row['category'] ) {
					++$gated_n;
				}
			}
		}
		$budget_pct = max( 0, min( 100, 100 - (int) floor( $bytes / 2048 ) ) );
		$dash_off   = 175.9 - ( 175.9 * $budget_pct / 100 );
		$safe_url   = add_query_arg( 'snipguard_safe', '1', home_url( '/' ) );
		?>
		<div class="wrap sg-studio">
			<div class="sg-hero">
				<div>
					<div class="sg-kicker">
						<span class="sg-dot"></span>
						<span><?php esc_html_e( 'Code Snippets & Consent Mode v2 Studio', 'snipguard' ); ?></span>
						<span class="sg-ver"><?php echo esc_html( 'v' . SNIPGUARD_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'SnipGuard Injector & Compliance Engine', 'snipguard' ); ?></h1>
					<p><?php esc_html_e( 'Replace heavy snippet & cookie-blocker plugins with scoped header/body/footer HTML, CSS, JS, JSON-LD snippets and Consent Mode v2 gating.', 'snipguard' ); ?></p>
				</div>
				<div class="sg-hero-actions">
					<a class="sg-btn sg-btn-ghost" href="<?php echo esc_url( $safe_url ); ?>" target="_blank"><?php esc_html_e( 'Test Safe Mode (?snipguard_safe=1)', 'snipguard' ); ?></a>
					<button type="button" class="sg-btn sg-btn-primary" id="sg-export-btn"><?php esc_html_e( 'Export Snippets JSON', 'snipguard' ); ?></button>
				</div>
			</div>

			<div class="sg-kpi-grid">
				<div class="sg-card sg-gauge-card">
					<svg class="sg-ring" viewBox="0 0 68 68" aria-hidden="true">
						<circle class="sg-ring-bg" cx="34" cy="34" r="28"></circle>
						<circle class="sg-ring-fg" cx="34" cy="34" r="28" stroke-dasharray="175.9" stroke-dashoffset="<?php echo esc_attr( number_format( $dash_off, 1 ) ); ?>"></circle>
					</svg>
					<div>
						<div class="sg-kpi-lbl"><?php esc_html_e( 'Performance Budget', 'snipguard' ); ?></div>
						<div class="sg-kpi-val"><?php echo esc_html( (string) $budget_pct ); ?><span>%</span></div>
						<div class="sg-kpi-sub"><?php echo esc_html( number_format( $bytes / 1024, 2 ) . ' KB inline payload' ); ?></div>
					</div>
				</div>
				<div class="sg-card">
					<div class="sg-kpi-lbl"><?php esc_html_e( 'Active Snippets', 'snipguard' ); ?></div>
					<div class="sg-kpi-val"><?php echo esc_html( (string) $active_n ); ?> <span>/ <?php echo esc_html( (string) count( $snippets ) ); ?></span></div>
					<div class="sg-kpi-sub"><?php esc_html_e( 'Head, body, footer & content hooks', 'snipguard' ); ?></div>
				</div>
				<div class="sg-card">
					<div class="sg-kpi-lbl"><?php esc_html_e( 'Consent Mode v2', 'snipguard' ); ?></div>
					<div class="sg-kpi-val"><?php echo ! empty( $consent['enabled'] ) ? esc_html__( 'Active', 'snipguard' ) : esc_html__( 'Off', 'snipguard' ); ?></div>
					<div class="sg-kpi-sub">
						<?php
						/* translators: %d: count of active analytics/marketing gated snippets. */
						echo esc_html( sprintf( __( '%d script(s) held until consent', 'snipguard' ), $gated_n ) );
						?>
					</div>
				</div>
				<div class="sg-card">
					<div class="sg-kpi-lbl"><?php esc_html_e( 'Recovery Safe Mode', 'snipguard' ); ?></div>
					<div class="sg-kpi-val"><?php esc_html_e( 'Ready', 'snipguard' ); ?></div>
					<div class="sg-kpi-sub"><?php esc_html_e( 'Append ?snipguard_safe=1 anytime', 'snipguard' ); ?></div>
				</div>
			</div>

			<div class="sg-tabs">
				<button type="button" class="sg-tab is-active" data-tab="snippets"><?php esc_html_e( 'Snippet Manager & Presets', 'snipguard' ); ?></button>
				<button type="button" class="sg-tab" data-tab="consent"><?php esc_html_e( 'GDPR & Consent Mode v2', 'snipguard' ); ?></button>
			</div>

			<section class="sg-pane is-active" data-pane="snippets">
				<div class="sg-two-col">
					<form id="sg-snippet-form" class="sg-panel">
						<div class="sg-panel-head">
							<h2><?php esc_html_e( 'Create or Edit Snippet', 'snipguard' ); ?></h2>
							<button type="button" class="sg-btn-sm" id="sg-reset-btn"><?php esc_html_e( 'New Blank Snippet', 'snipguard' ); ?></button>
						</div>
						<div class="sg-preset-row">
							<span><?php esc_html_e( '1-Click Presets:', 'snipguard' ); ?></span>
							<button type="button" class="sg-btn-sm sg-preset-btn" data-preset="ga4"><?php esc_html_e( 'GA4 Analytics', 'snipguard' ); ?></button>
							<button type="button" class="sg-btn-sm sg-preset-btn" data-preset="gsc"><?php esc_html_e( 'Google Verification Meta', 'snipguard' ); ?></button>
							<button type="button" class="sg-btn-sm sg-preset-btn" data-preset="org"><?php esc_html_e( 'Organization JSON-LD', 'snipguard' ); ?></button>
							<button type="button" class="sg-btn-sm sg-preset-btn" data-preset="smooth"><?php esc_html_e( 'Smooth Scroll CSS', 'snipguard' ); ?></button>
						</div>
						<input type="hidden" name="id" value="">
						<div class="sg-form-grid">
							<label class="sg-col-span-2">
								<span><?php esc_html_e( 'Snippet Name*', 'snipguard' ); ?></span>
								<input type="text" name="name" required placeholder="Google Analytics 4">
							</label>
							<label>
								<span><?php esc_html_e( 'Code Type', 'snipguard' ); ?></span>
								<select name="type">
									<option value="js"><?php esc_html_e( 'JavaScript', 'snipguard' ); ?></option>
									<option value="css"><?php esc_html_e( 'CSS Stylesheet', 'snipguard' ); ?></option>
									<option value="html"><?php esc_html_e( 'HTML / Meta Verification', 'snipguard' ); ?></option>
									<option value="jsonld"><?php esc_html_e( 'JSON-LD Schema', 'snipguard' ); ?></option>
								</select>
							</label>
							<label>
								<span><?php esc_html_e( 'Injection Hook', 'snipguard' ); ?></span>
								<select name="location">
									<option value="wp_head"><?php esc_html_e( 'Header (wp_head)', 'snipguard' ); ?></option>
									<option value="wp_body_open"><?php esc_html_e( 'Body Open (wp_body_open)', 'snipguard' ); ?></option>
									<option value="wp_footer"><?php esc_html_e( 'Footer (wp_footer)', 'snipguard' ); ?></option>
									<option value="before_content"><?php esc_html_e( 'Before Post Content', 'snipguard' ); ?></option>
									<option value="after_content"><?php esc_html_e( 'After Post Content', 'snipguard' ); ?></option>
								</select>
							</label>
							<label>
								<span><?php esc_html_e( 'Consent Category', 'snipguard' ); ?></span>
								<select name="category">
									<option value="essential"><?php esc_html_e( 'Essential (Always Runs)', 'snipguard' ); ?></option>
									<option value="analytics"><?php esc_html_e( 'Analytics (Held until consent)', 'snipguard' ); ?></option>
									<option value="marketing"><?php esc_html_e( 'Marketing / Pixels (Held until consent)', 'snipguard' ); ?></option>
								</select>
							</label>
							<label>
								<span><?php esc_html_e( 'Route Targeting Scope', 'snipguard' ); ?></span>
								<select name="scope">
									<option value="sitewide"><?php esc_html_e( 'Entire Site', 'snipguard' ); ?></option>
									<option value="front_page"><?php esc_html_e( 'Homepage Only', 'snipguard' ); ?></option>
									<option value="post_types"><?php esc_html_e( 'Specific Post Types', 'snipguard' ); ?></option>
									<option value="url_match"><?php esc_html_e( 'URL Slug Contains', 'snipguard' ); ?></option>
								</select>
							</label>
							<label>
								<span><?php esc_html_e( 'Post Types / URL Slugs (comma-separated)', 'snipguard' ); ?></span>
								<input type="text" name="url_slugs" placeholder="pricing, checkout, /tools/">
							</label>
							<label>
								<span><?php esc_html_e( 'Priority (1–99)', 'snipguard' ); ?></span>
								<input type="number" name="priority" min="1" max="99" value="20">
							</label>
							<label>
								<span><?php esc_html_e( 'Device Visibility', 'snipguard' ); ?></span>
								<select name="device">
									<option value="all"><?php esc_html_e( 'All Devices (Desktop & Mobile)', 'snipguard' ); ?></option>
									<option value="desktop"><?php esc_html_e( 'Desktop Only', 'snipguard' ); ?></option>
									<option value="mobile"><?php esc_html_e( 'Mobile & Tablet Only', 'snipguard' ); ?></option>
								</select>
							</label>
							<input type="hidden" name="post_types" value="post,page">
							<label class="sg-col-span-2">
								<span><?php esc_html_e( 'Snippet Code*', 'snipguard' ); ?></span>
								<textarea name="code" rows="8" required placeholder="// Paste JS, CSS, JSON-LD, or <meta> tag without wrapper tags for JS/CSS"></textarea>
							</label>
							<label class="sg-inline-check">
								<input type="checkbox" name="active" value="1" checked>
								<span><?php esc_html_e( 'Activate snippet immediately', 'snipguard' ); ?></span>
							</label>
						</div>
						<button type="submit" class="sg-btn sg-btn-primary"><?php esc_html_e( 'Save Snippet', 'snipguard' ); ?></button>
					</form>

					<div class="sg-panel">
						<div class="sg-panel-head">
							<h2><?php esc_html_e( 'Deployed Snippets', 'snipguard' ); ?></h2>
							<button type="button" class="sg-btn-sm" id="sg-import-toggle-btn"><?php esc_html_e( 'Import JSON', 'snipguard' ); ?></button>
						</div>
						<div id="sg-import-box" class="sg-import-box" hidden>
							<label for="sg-import-txt"><strong><?php esc_html_e( 'Paste SnipGuard Export JSON Array:', 'snipguard' ); ?></strong></label>
							<textarea id="sg-import-txt" rows="4" placeholder='[{"name":"Custom Footer Metric","type":"js","location":"wp_footer","category":"essential","code":"console.log(1);"}]'></textarea>
							<div><button type="button" class="sg-btn-sm" id="sg-import-run-btn"><?php esc_html_e( 'Import Snippets', 'snipguard' ); ?></button></div>
						</div>
						<?php if ( empty( $snippets ) ) : ?>
							<p class="sg-kpi-sub"><?php esc_html_e( 'No snippets deployed yet. Pick a 1-Click Preset on the left or author your own snippet.', 'snipguard' ); ?></p>
						<?php else : ?>
							<div class="sg-search-bar">
								<input type="search" id="sg-snippet-search" placeholder="<?php esc_attr_e( 'Filter snippets by name, hook, type, or category...', 'snipguard' ); ?>" aria-label="<?php esc_attr_e( 'Filter deployed snippets', 'snipguard' ); ?>">
							</div>
							<div class="sg-table-wrap">
								<table class="sg-table" id="sg-snippet-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Snippet', 'snipguard' ); ?></th>
											<th><?php esc_html_e( 'Hook / Type', 'snipguard' ); ?></th>
											<th><?php esc_html_e( 'Consent', 'snipguard' ); ?></th>
											<th><?php esc_html_e( 'Manage', 'snipguard' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $snippets as $sid => $row ) : ?>
											<tr data-sg-row="<?php echo esc_attr( strtolower( $row['name'] . ' ' . $row['type'] . ' ' . $row['location'] . ' ' . $row['category'] ) ); ?>">
												<td>
													<strong><?php echo esc_html( $row['name'] ); ?></strong>
													<div class="sg-kpi-sub"><?php echo ! empty( $row['active'] ) ? esc_html__( 'Active', 'snipguard' ) : esc_html__( 'Paused', 'snipguard' ); ?> · <?php echo esc_html( $row['scope'] ); ?></div>
												</td>
												<td><code><?php echo esc_html( strtoupper( $row['type'] ) . ' @ ' . $row['location'] ); ?></code></td>
												<td><span class="sg-pill"><?php echo esc_html( ucfirst( $row['category'] ) ); ?></span></td>
												<td>
													<div class="sg-row-actions">
														<button type="button" class="sg-btn-sm sg-toggle-btn" data-id="<?php echo esc_attr( $sid ); ?>"><?php echo ! empty( $row['active'] ) ? esc_html__( 'Pause', 'snipguard' ) : esc_html__( 'Enable', 'snipguard' ); ?></button>
														<button type="button" class="sg-btn-sm sg-edit-btn" data-id="<?php echo esc_attr( $sid ); ?>"><?php esc_html_e( 'Edit', 'snipguard' ); ?></button>
														<button type="button" class="sg-btn-sm sg-btn-danger sg-del-btn" data-id="<?php echo esc_attr( $sid ); ?>"><?php esc_html_e( 'Delete', 'snipguard' ); ?></button>
													</div>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</div>
				</div>
			</section>

			<section class="sg-pane" data-pane="consent">
				<form id="sg-consent-form" class="sg-panel">
					<div class="sg-panel-head">
						<h2><?php esc_html_e( 'Zero-Bloat Consent Bar & Google Consent Mode v2', 'snipguard' ); ?></h2>
					</div>
					<div class="sg-toggle-grid">
						<label class="sg-toggle-card">
							<input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $consent['enabled'] ) ); ?>>
							<div>
								<strong><?php esc_html_e( 'Enable Consent Banner & Script Gating', 'snipguard' ); ?></strong>
								<span><?php esc_html_e( 'Holds Analytics & Marketing snippets until visitor grants explicit consent.', 'snipguard' ); ?></span>
							</div>
						</label>
						<label class="sg-toggle-card">
							<input type="checkbox" name="consent_mode_v2" value="1" <?php checked( ! empty( $consent['consent_mode_v2'] ) ); ?>>
							<div>
								<strong><?php esc_html_e( 'Google Consent Mode v2 Signals', 'snipguard' ); ?></strong>
								<span><?php esc_html_e( 'Outputs denied defaults cleanly in wp_head priority 1 and pushes consent updates live.', 'snipguard' ); ?></span>
							</div>
						</label>
						<label class="sg-toggle-card">
							<input type="checkbox" name="floating_revisit" value="1" <?php checked( ! empty( $consent['floating_revisit'] ) ); ?>>
							<div>
								<strong><?php esc_html_e( 'Floating Revisit Cookie Button', 'snipguard' ); ?></strong>
								<span><?php esc_html_e( 'Shows compact bottom corner button OR embed [snipguard_consent_button] in footer.', 'snipguard' ); ?></span>
							</div>
						</label>
					</div>
					<div class="sg-form-grid">
						<label>
							<span><?php esc_html_e( 'Banner Position', 'snipguard' ); ?></span>
							<select name="banner_position">
								<option value="bottom-left" <?php selected( $consent['banner_position'], 'bottom-left' ); ?>><?php esc_html_e( 'Bottom Left Floating Card', 'snipguard' ); ?></option>
								<option value="bottom-right" <?php selected( $consent['banner_position'], 'bottom-right' ); ?>><?php esc_html_e( 'Bottom Right Floating Card', 'snipguard' ); ?></option>
							</select>
						</label>
						<label>
							<span><?php esc_html_e( 'Banner Theme Variant', 'snipguard' ); ?></span>
							<select name="banner_theme">
								<option value="dark-violet" <?php selected( $consent['banner_theme'] ?? 'dark-violet', 'dark-violet' ); ?>><?php esc_html_e( 'Dark Violet Glass', 'snipguard' ); ?></option>
								<option value="midnight-slate" <?php selected( $consent['banner_theme'] ?? 'dark-violet', 'midnight-slate' ); ?>><?php esc_html_e( 'Midnight Slate High-Contrast', 'snipguard' ); ?></option>
								<option value="clean-light" <?php selected( $consent['banner_theme'] ?? 'dark-violet', 'clean-light' ); ?>><?php esc_html_e( 'Clean Light Minimal', 'snipguard' ); ?></option>
							</select>
						</label>
						<label>
							<span><?php esc_html_e( 'Privacy Policy URL', 'snipguard' ); ?></span>
							<input type="url" name="policy_url" value="<?php echo esc_attr( (string) $consent['policy_url'] ); ?>" placeholder="/privacy-policy/">
						</label>
						<label class="sg-col-span-2">
							<span><?php esc_html_e( 'Banner Heading', 'snipguard' ); ?></span>
							<input type="text" name="banner_heading" value="<?php echo esc_attr( (string) $consent['banner_heading'] ); ?>">
						</label>
						<label class="sg-col-span-2">
							<span><?php esc_html_e( 'Banner Message', 'snipguard' ); ?></span>
							<input type="text" name="banner_message" value="<?php echo esc_attr( (string) $consent['banner_message'] ); ?>">
						</label>
						<label>
							<span><?php esc_html_e( 'Accept Button Label', 'snipguard' ); ?></span>
							<input type="text" name="btn_accept" value="<?php echo esc_attr( (string) $consent['btn_accept'] ); ?>">
						</label>
						<label>
							<span><?php esc_html_e( 'Essential Only Label', 'snipguard' ); ?></span>
							<input type="text" name="btn_essential" value="<?php echo esc_attr( (string) $consent['btn_essential'] ); ?>">
						</label>
					</div>
					<button type="submit" class="sg-btn sg-btn-primary"><?php esc_html_e( 'Save Consent Settings', 'snipguard' ); ?></button>
				</form>
			</section>
			<div class="sg-toast" id="sg-toast" role="status" aria-live="polite"></div>
		</div>
		<?php
	}
}
