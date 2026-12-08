<?php
/**
 * SnipVault Admin Studio v2 UI with Live Consent Banner Preview & 6 Presets.
 *
 * @package EositeSnipvaultSnippets
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Svault_Admin {

	/**
	 * Wire admin menu, assets, and plugin action link.
	 */
	public static function init() {
		add_filter( 'plugin_action_links_' . EOSITE_SVAULT_BASENAME, array( __CLASS__, 'action_links' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Add direct Studio link on Plugins screen.
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=eosite-snipvault-snippets' ) ),
				esc_html__( 'Snippets & Consent', 'eosite-snipvault-snippets' )
			)
		);
		return $links;
	}

	/**
	 * Register SnipVault top-level Studio menu.
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'EOSITE SnipVault', 'eosite-snipvault-snippets' ),
			__( 'SnipVault', 'eosite-snipvault-snippets' ),
			'manage_options',
			'eosite-snipvault-snippets',
			array( __CLASS__, 'render_page' ),
			'dashicons-editor-code',
			66
		);
	}

	/**
	 * Enqueue Studio assets strictly on SnipVault page.
	 *
	 * @param string $hook Current admin hook suffix.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'toplevel_page_eosite-snipvault-snippets' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'eosite-svault-admin', EOSITE_SVAULT_URL . 'assets/admin.css', array(), EOSITE_SVAULT_VERSION );
		wp_enqueue_script( 'eosite-svault-admin', EOSITE_SVAULT_URL . 'assets/admin.js', array(), EOSITE_SVAULT_VERSION, true );
		wp_localize_script(
			'eosite-svault-admin',
			'EOSITE_SVAULT_ADMIN',
			array(
				'restRoot' => esc_url_raw( rest_url( 'eosite-svault/v1/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'snippets' => array_values( eosite_svault_get_snippets() ),
				'i18n'     => array(
					'saved'  => __( 'Saved cleanly.', 'eosite-snipvault-snippets' ),
					'copied' => __( 'Copied to clipboard.', 'eosite-snipvault-snippets' ),
				),
			)
		);
	}

	/**
	 * Return 6 verified 1-click snippet presets.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_presets() {
		return array(
			'ga4'        => array(
				'name'     => 'GA4 Analytics Tag (Consent Gated)',
				'type'     => 'external_js',
				'location' => 'wp_head',
				'category' => 'analytics',
				'load_mode' => 'async',
				'code'     => 'https://www.googletagmanager.com/gtag/js?id=G-XXXXXXXXXX',
			),
			'gsc'        => array(
				'name'     => 'Search Console Verification Meta',
				'type'     => 'html',
				'location' => 'wp_head',
				'category' => 'essential',
				'load_mode' => 'defer',
				'code'     => '<meta name="google-site-verification" content="PASTE_TOKEN_HERE">',
			),
			'org_schema' => array(
				'name'     => 'Organization JSON-LD Schema',
				'type'     => 'jsonld',
				'location' => 'wp_head',
				'category' => 'essential',
				'load_mode' => 'defer',
				'code'     => wp_json_encode(
					array(
						'@context' => 'https://schema.org',
						'@type'    => 'Organization',
						'name'     => get_bloginfo( 'name' ),
						'url'      => home_url( '/' ),
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				),
			),
			'meta_pixel' => array(
				'name'     => 'Marketing Pixel Placeholder (Consent Gated)',
				'type'     => 'js',
				'location' => 'wp_head',
				'category' => 'marketing',
				'load_mode' => 'defer',
				'code'     => "// Runs only after visitor grants Marketing consent\nconsole.log('Marketing scripts unblocked');",
			),
			'smooth_css' => array(
				'name'     => 'Smooth Scroll & Focus Ring CSS',
				'type'     => 'css',
				'location' => 'wp_head',
				'category' => 'essential',
				'load_mode' => 'defer',
				'code'     => "html { scroll-behavior: smooth; }\n:focus-visible { outline: 2px solid #4f46e5; outline-offset: 2px; }",
			),
			'cta_banner' => array(
				'name'     => 'Post Footer Disclosure Notice',
				'type'     => 'html',
				'location' => 'after_content',
				'category' => 'essential',
				'load_mode' => 'defer',
				'code'     => '<div class="eosite-post-note"><p>Questions? Reach out via our contact page.</p></div>',
			),
		);
	}

	/**
	 * Render Studio v2 Admin Screen.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$snippets    = eosite_svault_get_snippets();
		$consent     = eosite_svault_get_consent_settings();
		$paused      = Eosite_Svault_Runner::is_globally_paused();
		$presets     = self::get_presets();
		$revisions   = get_option( 'eosite_svault_revisions', array() );
		$revisions   = is_array( $revisions ) ? $revisions : array();
		$active_cnt  = 0;
		$gated_cnt   = 0;
		foreach ( $snippets as $s ) {
			if ( ! empty( $s['active'] ) ) {
				++$active_cnt;
			}
			if ( 'essential' !== ( $s['category'] ?? 'essential' ) ) {
				++$gated_cnt;
			}
		}
		$safe_url = add_query_arg( 'eosite_svault_safe', '1', home_url( '/' ) );
		$json_exp = wp_json_encode( Eosite_Svault_Rest::get_bundle_payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		?>
		<div class="wrap eosite-svault-studio">
			<div class="eosite-svault-toast" id="eosite-svault-toast" role="status" aria-live="polite"></div>

			<div class="eosite-svault-hero">
				<div>
					<div class="eosite-svault-kicker">
						<span class="eosite-svault-dot" aria-hidden="true"></span>
						<?php esc_html_e( 'ZERO-BLOAT SNIPPETS & GOOGLE CONSENT MODE V2', 'eosite-snipvault-snippets' ); ?>
						<span class="eosite-svault-ver">v<?php echo esc_html( EOSITE_SVAULT_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'EOSITE SnipVault Studio', 'eosite-snipvault-snippets' ); ?></h1>
					<p><?php esc_html_e( 'Deploy scoped JS, external scripts, CSS, HTML meta, and JSON-LD Schema across conditional URLs and post types—with native Consent Mode v2 script gating and instant panic pause.', 'eosite-snipvault-snippets' ); ?></p>
				</div>
				<div class="eosite-svault-hero-actions">
					<button type="button" class="eosite-svault-btn eosite-svault-btn-ghost" id="eosite-svault-pause-btn" data-paused="<?php echo $paused ? '1' : '0'; ?>">
						<?php echo $paused ? esc_html__( 'Resume All Snippets', 'eosite-snipvault-snippets' ) : esc_html__( 'Global Panic Pause', 'eosite-snipvault-snippets' ); ?>
					</button>
					<a href="<?php echo esc_url( $safe_url ); ?>" target="_blank" rel="noopener noreferrer" class="eosite-svault-btn eosite-svault-btn-primary">
						<?php esc_html_e( 'Open Safe Mode', 'eosite-snipvault-snippets' ); ?> &nearr;
					</a>
				</div>
			</div>

			<div class="eosite-svault-checklist">
				<div class="eosite-svault-step <?php echo ! $paused ? 'is-done' : ''; ?>">
					<span class="eosite-svault-step-num">1</span>
					<div>
						<strong><?php esc_html_e( 'Snippet Engine State', 'eosite-snipvault-snippets' ); ?></strong>
						<span><?php echo $paused ? esc_html__( 'Paused via Global Panic Switch', 'eosite-snipvault-snippets' ) : esc_html__( 'Live conditional execution active', 'eosite-snipvault-snippets' ); ?></span>
					</div>
				</div>
				<div class="eosite-svault-step <?php echo ! empty( $consent['enabled'] ) ? 'is-done' : ''; ?>">
					<span class="eosite-svault-step-num">2</span>
					<div>
						<strong><?php esc_html_e( 'Google Consent Mode v2', 'eosite-snipvault-snippets' ); ?></strong>
						<span><?php echo ! empty( $consent['enabled'] ) ? esc_html__( 'GDPR Banner & script gating active', 'eosite-snipvault-snippets' ) : esc_html__( 'Optional banner ready to enable', 'eosite-snipvault-snippets' ); ?></span>
					</div>
				</div>
				<div class="eosite-svault-step is-done">
					<span class="eosite-svault-step-num">3</span>
					<div>
						<strong><?php esc_html_e( 'Admin Safe Recovery', 'eosite-snipvault-snippets' ); ?></strong>
						<span><code>?eosite_svault_safe=1</code> <?php esc_html_e( 'bypasses all snippets cleanly', 'eosite-snipvault-snippets' ); ?></span>
					</div>
				</div>
			</div>

			<div class="eosite-svault-kpi-grid">
				<div class="eosite-svault-card">
					<div class="eosite-svault-kpi-lbl"><?php esc_html_e( 'Active Snippets', 'eosite-snipvault-snippets' ); ?></div>
					<div class="eosite-svault-kpi-val"><?php echo esc_html( (string) $active_cnt ); ?> <span>/ <?php echo esc_html( (string) count( $snippets ) ); ?></span></div>
					<div class="eosite-svault-kpi-sub"><?php esc_html_e( 'Zero frontend overhead when idle', 'eosite-snipvault-snippets' ); ?></div>
				</div>
				<div class="eosite-svault-card">
					<div class="eosite-svault-kpi-lbl"><?php esc_html_e( 'Consent-Gated Scripts', 'eosite-snipvault-snippets' ); ?></div>
					<div class="eosite-svault-kpi-val"><?php echo esc_html( (string) $gated_cnt ); ?></div>
					<div class="eosite-svault-kpi-sub"><?php esc_html_e( 'Held until visitor consent signal', 'eosite-snipvault-snippets' ); ?></div>
				</div>
				<div class="eosite-svault-card">
					<div class="eosite-svault-kpi-lbl"><?php esc_html_e( 'GDPR Banner Status', 'eosite-snipvault-snippets' ); ?></div>
					<div class="eosite-svault-kpi-val"><?php echo ! empty( $consent['enabled'] ) ? esc_html__( 'LIVE', 'eosite-snipvault-snippets' ) : esc_html__( 'OFF', 'eosite-snipvault-snippets' ); ?></div>
					<div class="eosite-svault-kpi-sub"><?php echo esc_html( (string) $consent['banner_theme'] . ' • ' . (string) $consent['banner_position'] ); ?></div>
				</div>
				<div class="eosite-svault-card">
					<div class="eosite-svault-kpi-lbl"><?php esc_html_e( 'Revisit Shortcode', 'eosite-snipvault-snippets' ); ?></div>
					<div class="eosite-svault-kpi-val" style="font-size:15px;"><code>[eosite_svault_consent_button]</code></div>
					<div class="eosite-svault-kpi-sub"><?php esc_html_e( 'Embed inside footer or Privacy page', 'eosite-snipvault-snippets' ); ?></div>
				</div>
			</div>

			<div class="eosite-svault-tabs" role="tablist" aria-label="<?php esc_attr_e( 'SnipVault Sections', 'eosite-snipvault-snippets' ); ?>">
				<button type="button" role="tab" aria-selected="true" class="eosite-svault-tab is-active" data-tab="library"><?php esc_html_e( 'Snippets Library', 'eosite-snipvault-snippets' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-svault-tab" data-tab="editor"><?php esc_html_e( 'Add / Edit Snippet', 'eosite-snipvault-snippets' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-svault-tab" data-tab="consent"><?php esc_html_e( 'Consent Mode v2 & Live Preview', 'eosite-snipvault-snippets' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="eosite-svault-tab" data-tab="import"><?php esc_html_e( 'Import / Export JSON', 'eosite-snipvault-snippets' ); ?></button>
			</div>

			<div class="eosite-svault-tab-pane is-active" role="tabpanel" data-pane="library">
				<div class="eosite-svault-panel">
					<div class="eosite-svault-panel-head">
						<h2><?php esc_html_e( 'Managed Snippets', 'eosite-snipvault-snippets' ); ?></h2>
						<input type="search" id="eosite-svault-search" class="eosite-svault-search" placeholder="<?php esc_attr_e( 'Filter snippets by name or type...', 'eosite-snipvault-snippets' ); ?>">
					</div>
					<table class="eosite-svault-table" id="eosite-svault-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Snippet Name', 'eosite-snipvault-snippets' ); ?></th>
								<th><?php esc_html_e( 'Type & Location', 'eosite-snipvault-snippets' ); ?></th>
								<th><?php esc_html_e( 'Scope & Consent', 'eosite-snipvault-snippets' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'eosite-snipvault-snippets' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $snippets ) ) : ?>
								<tr><td colspan="4"><?php esc_html_e( 'No snippets added yet. Open the "Add / Edit Snippet" tab to start from a 1-click preset or custom code.', 'eosite-snipvault-snippets' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $snippets as $sid => $snip ) : ?>
									<tr data-search="<?php echo esc_attr( strtolower( $snip['name'] . ' ' . $snip['type'] . ' ' . $snip['location'] ) ); ?>">
										<td><strong><?php echo esc_html( $snip['name'] ); ?></strong></td>
										<td><span class="eosite-svault-pill"><?php echo esc_html( strtoupper( $snip['type'] ) ); ?></span> <code><?php echo esc_html( $snip['location'] ); ?></code></td>
										<td><span class="eosite-svault-pill"><?php echo esc_html( $snip['scope'] ); ?></span> <span class="eosite-svault-pill"><?php echo esc_html( $snip['category'] ); ?></span></td>
										<td class="eosite-svault-row-actions">
											<button type="button" class="eosite-svault-btn-sm eosite-svault-edit-btn" data-id="<?php echo esc_attr( $sid ); ?>"><?php esc_html_e( 'Edit', 'eosite-snipvault-snippets' ); ?></button>
											<button type="button" class="eosite-svault-btn-sm eosite-svault-toggle-btn" data-id="<?php echo esc_attr( $sid ); ?>"><?php echo ! empty( $snip['active'] ) ? esc_html__( 'Pause', 'eosite-snipvault-snippets' ) : esc_html__( 'Activate', 'eosite-snipvault-snippets' ); ?></button>
											<button type="button" class="eosite-svault-btn-sm eosite-svault-btn-danger eosite-svault-del-btn" data-id="<?php echo esc_attr( $sid ); ?>"><?php esc_html_e( 'Delete', 'eosite-snipvault-snippets' ); ?></button>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>

				<div class="eosite-svault-panel" style="margin-top:16px;">
					<div class="eosite-svault-panel-head">
						<h2><?php esc_html_e( 'Snippet Revision History & 1-Click Rollback', 'eosite-snipvault-snippets' ); ?></h2>
						<span class="eosite-svault-muted"><?php esc_html_e( 'Last 10 automatic snapshots captured before each snippet edit.', 'eosite-snipvault-snippets' ); ?></span>
					</div>
					<table class="eosite-svault-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Snapshot Time', 'eosite-snipvault-snippets' ); ?></th>
								<th><?php esc_html_e( 'Snippet Name', 'eosite-snipvault-snippets' ); ?></th>
								<th><?php esc_html_e( 'Type', 'eosite-snipvault-snippets' ); ?></th>
								<th><?php esc_html_e( 'Rollback', 'eosite-snipvault-snippets' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $revisions ) ) : ?>
								<tr><td colspan="4"><?php esc_html_e( 'No revisions stored yet. Editing any existing snippet automatically saves a restorable snapshot here.', 'eosite-snipvault-snippets' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $revisions as $rev ) : ?>
									<?php $rsnip = isset( $rev['snippet'] ) && is_array( $rev['snippet'] ) ? $rev['snippet'] : array(); ?>
									<tr>
										<td><code><?php echo esc_html( (string) ( $rev['saved_at'] ?? '' ) ); ?></code></td>
										<td><strong><?php echo esc_html( (string) ( $rsnip['name'] ?? '' ) ); ?></strong></td>
										<td><span class="eosite-svault-pill"><?php echo esc_html( strtoupper( (string) ( $rsnip['type'] ?? 'html' ) ) ); ?></span></td>
										<td>
											<button type="button" class="eosite-svault-btn-sm eosite-svault-restore-rev-btn" data-rev="<?php echo esc_attr( (string) ( $rev['rev_id'] ?? '' ) ); ?>">
												<?php esc_html_e( 'Restore Revision', 'eosite-snipvault-snippets' ); ?>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>

			<div class="eosite-svault-tab-pane" role="tabpanel" data-pane="editor">
				<div class="eosite-svault-panel">
					<div class="eosite-svault-panel-head">
						<h2><?php esc_html_e( 'Snippet Editor & 1-Click Presets', 'eosite-snipvault-snippets' ); ?></h2>
						<div class="eosite-svault-preset-row">
							<?php foreach ( $presets as $pk => $p ) : ?>
								<button type="button" class="eosite-svault-btn-sm eosite-svault-preset-btn" data-preset="<?php echo esc_attr( (string) wp_json_encode( $p ) ); ?>"><?php echo esc_html( $p['name'] ); ?></button>
							<?php endforeach; ?>
						</div>
					</div>
					<form id="eosite-svault-form" class="eosite-svault-form-grid">
						<input type="hidden" name="id" id="eosite-svault-f-id" value="">
						<div class="eosite-svault-two-col">
							<label><?php esc_html_e( 'Snippet Title', 'eosite-snipvault-snippets' ); ?><input type="text" name="name" id="eosite-svault-f-name" required placeholder="GA4 Analytics Tag"></label>
							<label><?php esc_html_e( 'Type', 'eosite-snipvault-snippets' ); ?>
								<select name="type" id="eosite-svault-f-type">
									<option value="html">HTML / Meta / Link</option>
									<option value="js">Inline JavaScript</option>
									<option value="external_js">External Script URL (async/defer + Gated)</option>
									<option value="css">Custom CSS (wp_add_inline_style)</option>
									<option value="jsonld">JSON-LD Schema</option>
								</select>
							</label>
							<label><?php esc_html_e( 'Hook Location', 'eosite-snipvault-snippets' ); ?>
								<select name="location" id="eosite-svault-f-location">
									<option value="wp_head">wp_head (&lt;head&gt;)</option>
									<option value="wp_body_open">wp_body_open (&lt;body&gt; start)</option>
									<option value="wp_footer">wp_footer (before &lt;/body&gt;)</option>
									<option value="before_content">before_content (Posts/Pages)</option>
									<option value="after_content">after_content (Posts/Pages)</option>
								</select>
							</label>
							<label><?php esc_html_e( 'Consent Category', 'eosite-snipvault-snippets' ); ?>
								<select name="category" id="eosite-svault-f-category">
									<option value="essential">Essential (Always Runs)</option>
									<option value="analytics">Analytics (Holds Until Consent)</option>
									<option value="marketing">Marketing (Holds Until Consent)</option>
								</select>
							</label>
							<label><?php esc_html_e( 'Target Scope', 'eosite-snipvault-snippets' ); ?>
								<select name="scope" id="eosite-svault-f-scope">
									<option value="sitewide">Entire Site</option>
									<option value="front_page">Homepage Only</option>
									<option value="post_types">Specific Post Types</option>
									<option value="url_match">Matching URL Paths</option>
								</select>
							</label>
							<label><?php esc_html_e( 'Script Load Mode (External JS)', 'eosite-snipvault-snippets' ); ?>
								<select name="load_mode" id="eosite-svault-f-load">
									<option value="defer">Defer</option>
									<option value="async">Async</option>
									<option value="sync">Blocking (Sync)</option>
								</select>
							</label>
							<label><?php esc_html_e( 'Post Types (comma-separated)', 'eosite-snipvault-snippets' ); ?><input type="text" name="post_types" id="eosite-svault-f-pt" value="post,page"></label>
							<label><?php esc_html_e( 'URL Path Substrings (comma-separated)', 'eosite-snipvault-snippets' ); ?><input type="text" name="url_slugs" id="eosite-svault-f-urls" placeholder="/pricing, /checkout"></label>
							<label><?php esc_html_e( 'Visitor State', 'eosite-snipvault-snippets' ); ?>
								<select name="auth" id="eosite-svault-f-auth">
									<option value="all">All Visitors</option>
									<option value="logged_out">Logged-Out Only</option>
									<option value="logged_in">Logged-In Only</option>
								</select>
							</label>
							<label><?php esc_html_e( 'Device Target', 'eosite-snipvault-snippets' ); ?>
								<select name="device" id="eosite-svault-f-device">
									<option value="all">All Devices</option>
									<option value="desktop">Desktop Only</option>
									<option value="mobile">Mobile Only</option>
								</select>
							</label>
						</div>
						<label class="eosite-svault-inline-check"><input type="checkbox" name="active" id="eosite-svault-f-active" value="1" checked> <?php esc_html_e( 'Snippet Active', 'eosite-snipvault-snippets' ); ?></label>
						<label><?php esc_html_e( 'Snippet Code (or HTTPS Script URL for External Script type)', 'eosite-snipvault-snippets' ); ?>
							<textarea name="code" id="eosite-svault-f-code" rows="8" class="eosite-svault-code-input" required></textarea>
						</label>
						<div id="eosite-svault-code-lint" class="eosite-svault-lint-box" role="status" aria-live="polite"></div>
						<p><button type="submit" class="eosite-svault-btn eosite-svault-btn-primary"><?php esc_html_e( 'Save Snippet', 'eosite-snipvault-snippets' ); ?></button></p>
					</form>
				</div>
			</div>

			<div class="eosite-svault-tab-pane" role="tabpanel" data-pane="consent">
				<div class="eosite-svault-two-col">
					<div class="eosite-svault-panel">
						<h2><?php esc_html_e( 'GDPR / CCPA Banner & Google Consent Mode v2', 'eosite-snipvault-snippets' ); ?></h2>
						<form id="eosite-svault-consent-form" class="eosite-svault-form-grid">
							<label class="eosite-svault-inline-check"><input type="checkbox" name="enabled" value="1" <?php checked( 1, (int) $consent['enabled'] ); ?>> <?php esc_html_e( 'Enable Frontend Consent Banner & Script Gating', 'eosite-snipvault-snippets' ); ?></label>
							<label class="eosite-svault-inline-check"><input type="checkbox" name="consent_mode_v2" value="1" <?php checked( 1, (int) $consent['consent_mode_v2'] ); ?>> <?php esc_html_e( 'Emit Google Consent Mode v2 Default/Update Signals', 'eosite-snipvault-snippets' ); ?></label>
							<label><?php esc_html_e( 'Banner Theme', 'eosite-snipvault-snippets' ); ?>
								<select name="banner_theme" id="eosite-svault-c-theme">
									<option value="dark-violet" <?php selected( 'dark-violet', $consent['banner_theme'] ); ?>>Dark Violet</option>
									<option value="light-clean" <?php selected( 'light-clean', $consent['banner_theme'] ); ?>>Light Clean</option>
									<option value="slate-minimal" <?php selected( 'slate-minimal', $consent['banner_theme'] ); ?>>Slate Minimal</option>
								</select>
							</label>
							<label><?php esc_html_e( 'Banner Position', 'eosite-snipvault-snippets' ); ?>
								<select name="banner_position" id="eosite-svault-c-pos">
									<option value="bottom-left" <?php selected( 'bottom-left', $consent['banner_position'] ); ?>>Bottom Left</option>
									<option value="bottom-right" <?php selected( 'bottom-right', $consent['banner_position'] ); ?>>Bottom Right</option>
									<option value="bottom-bar" <?php selected( 'bottom-bar', $consent['banner_position'] ); ?>>Full Bottom Bar</option>
								</select>
							</label>
							<label><?php esc_html_e( 'Banner Heading', 'eosite-snipvault-snippets' ); ?><input type="text" name="banner_heading" id="eosite-svault-c-head" value="<?php echo esc_attr( (string) $consent['banner_heading'] ); ?>"></label>
							<label><?php esc_html_e( 'Banner Message', 'eosite-snipvault-snippets' ); ?><textarea name="banner_message" id="eosite-svault-c-msg" rows="3"><?php echo esc_textarea( (string) $consent['banner_message'] ); ?></textarea></label>
							<label><?php esc_html_e( 'Accept Button Label', 'eosite-snipvault-snippets' ); ?><input type="text" name="btn_accept" id="eosite-svault-c-acc" value="<?php echo esc_attr( (string) $consent['btn_accept'] ); ?>"></label>
							<label><?php esc_html_e( 'Essential Only Button Label', 'eosite-snipvault-snippets' ); ?><input type="text" name="btn_essential" id="eosite-svault-c-ess" value="<?php echo esc_attr( (string) $consent['btn_essential'] ); ?>"></label>
							<label><?php esc_html_e( 'Privacy Policy URL', 'eosite-snipvault-snippets' ); ?><input type="url" name="policy_url" value="<?php echo esc_attr( (string) $consent['policy_url'] ); ?>"></label>
							<label class="eosite-svault-inline-check"><input type="checkbox" name="floating_revisit" value="1" <?php checked( 1, (int) $consent['floating_revisit'] ); ?>> <?php esc_html_e( 'Show Floating Revisit "Cookies" Button', 'eosite-snipvault-snippets' ); ?></label>
							<button type="submit" class="eosite-svault-btn eosite-svault-btn-primary"><?php esc_html_e( 'Save Consent Settings', 'eosite-snipvault-snippets' ); ?></button>
						</form>
					</div>
					<div class="eosite-svault-panel">
						<h2><?php esc_html_e( 'Live Consent Banner Preview', 'eosite-snipvault-snippets' ); ?></h2>
						<p class="eosite-svault-muted"><?php esc_html_e( 'Updates instantaneously as you customize theme, copy, and buttons.', 'eosite-snipvault-snippets' ); ?></p>
						<div class="eosite-svault-preview-stage">
							<div id="eosite-svault-preview-box" class="eosite-svault-preview-box is-<?php echo esc_attr( (string) $consent['banner_theme'] ); ?>">
								<div class="eosite-svault-prev-head"><strong id="eosite-svault-prev-h"><?php echo esc_html( (string) $consent['banner_heading'] ); ?></strong><span><?php esc_html_e( 'Customize', 'eosite-snipvault-snippets' ); ?></span></div>
								<p id="eosite-svault-prev-m"><?php echo esc_html( (string) $consent['banner_message'] ); ?></p>
								<div class="eosite-svault-prev-btns">
									<span class="eosite-svault-prev-btn-sec" id="eosite-svault-prev-ess"><?php echo esc_html( (string) $consent['btn_essential'] ); ?></span>
									<span class="eosite-svault-prev-btn-pri" id="eosite-svault-prev-acc"><?php echo esc_html( (string) $consent['btn_accept'] ); ?></span>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<div class="eosite-svault-tab-pane" role="tabpanel" data-pane="import">
				<div class="eosite-svault-two-col">
					<div class="eosite-svault-panel">
						<div class="eosite-svault-panel-head">
							<h2><?php esc_html_e( 'Export Full Snippets + Consent Bundle', 'eosite-snipvault-snippets' ); ?></h2>
							<div class="eosite-svault-row-actions">
								<button type="button" class="eosite-svault-btn-sm" id="eosite-svault-download-bundle-btn"><?php esc_html_e( 'Download Bundle .json', 'eosite-snipvault-snippets' ); ?></button>
								<button type="button" class="eosite-svault-btn-sm eosite-svault-copy-btn" data-copy-target="eosite-svault-export-pre"><?php esc_html_e( 'Copy JSON', 'eosite-snipvault-snippets' ); ?></button>
							</div>
						</div>
						<pre class="eosite-svault-code-pre" id="eosite-svault-export-pre"><?php echo esc_html( (string) $json_exp ); ?></pre>
					</div>
					<div class="eosite-svault-panel">
						<h2><?php esc_html_e( 'Import Snippets + Consent Bundle', 'eosite-snipvault-snippets' ); ?></h2>
						<form id="eosite-svault-import-form" class="eosite-svault-form-grid">
							<label><?php esc_html_e( 'Upload Bundle .json File (Optional)', 'eosite-snipvault-snippets' ); ?>
								<input type="file" id="eosite-svault-bundle-file" accept=".json,application/json">
							</label>
							<label><?php esc_html_e( 'Duplicate-ID Collision Handling', 'eosite-snipvault-snippets' ); ?>
								<select name="collision_mode" id="eosite-svault-collision-mode">
									<option value="rename"><?php esc_html_e( 'Rename Duplicate IDs (Keep Existing)', 'eosite-snipvault-snippets' ); ?></option>
									<option value="overwrite"><?php esc_html_e( 'Overwrite Matching IDs', 'eosite-snipvault-snippets' ); ?></option>
									<option value="skip"><?php esc_html_e( 'Skip Duplicate IDs', 'eosite-snipvault-snippets' ); ?></option>
								</select>
							</label>
							<label><?php esc_html_e( 'Bundle JSON Payload', 'eosite-snipvault-snippets' ); ?>
								<textarea name="payload" id="eosite-svault-bundle-payload" rows="10" placeholder="{&quot;plugin&quot;:&quot;eosite-snipvault-snippets&quot;,&quot;snippets&quot;:[...],&quot;consent&quot;:{...}}" required></textarea>
							</label>
							<button type="submit" class="eosite-svault-btn eosite-svault-btn-primary"><?php esc_html_e( 'Import Bundle JSON', 'eosite-snipvault-snippets' ); ?></button>
						</form>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
