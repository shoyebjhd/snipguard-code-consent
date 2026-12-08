=== EOSITE SnipVault – Code Snippets & Consent Mode ===
Contributors: abdullahalshoyeb
Tags: code snippets, header footer, consent mode, gdpr banner, schema
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-bloat header, body & footer snippets manager (JS, external scripts, CSS, HTML meta, JSON-LD) with revision rollback & Google Consent Mode v2.

== Description ==

**EOSITE SnipVault – Code Snippets & Consent Mode** is a lightweight, zero-bloat header, body, and footer code manager paired with a native **Google Consent Mode v2 GDPR/CCPA script blocker and live banner customizer**. Deploy verified HTML `<meta>` tags, inline CSS, JavaScript, `async`/`defer` external scripts, and JSON-LD Schema without editing theme files or installing bloated third-party consent suites.

Designed around strict WordPress security standards, SnipVault never evaluates arbitrary PHP strings (`eval()`-free), protects every update with automatic **10-step Snippet Revision History & 1-Click Rollback**, and gives administrators both a **Global Panic Pause** switch and an admin-only `?eosite_svault_safe=1` bypass URL.

### Ideal Use Cases

* **Analytics & Tag Deployment with GDPR Compliance:** Load GA4, ad pixels, or third-party tracking scripts strictly after visitors accept Analytics or Marketing cookies while signaling `gtag('consent', 'default')` and `update` to Google Consent Mode v2.
* **Site Verification & Custom Structured Data:** Insert Search Console, Bing, Pinterest, or custom JSON-LD Organization/FAQ schemas into `<head>` safely without risking child-theme overwrites during updates.
* **Scoped Conversion & UI Tweaks:** Inject CSS or JavaScript strictly on `/pricing`, `/checkout`, the Homepage, specific post types, mobile visitors, or logged-out users so unrelated pages stay fast.
* **Agencies Managing Multi-Site Snippet Libraries:** Export verified snippet stacks as JSON and import them cleanly onto staging or new client launches in seconds.

### Key Capabilities

* **Automatic Snippet Revision History & 1-Click Rollback (New in 2.5.0):** Every edit to an existing snippet automatically captures a timestamped snapshot (retaining the latest 10 revisions) inside **Snippets Library -> Snippet Revision History** so broken markup or script typos can be restored in one click via `POST /eosite-svault/v1/restore-revision`.
* **5 Safe Snippet Formats & 5 Hook Locations:** Deploy `HTML / Meta / Link` (strictly `wp_kses`-allowlisted), `Inline JavaScript`, `External Script URL` (`defer`, `async`, or `sync`), `Custom CSS` (enqueued via `wp_add_inline_style()`), and `JSON-LD Schema` into `wp_head`, `wp_body_open`, `wp_footer`, `before_content`, or `after_content`.
* **Granular Conditional Targeting:** Restrict any snippet to Entire Site, Homepage Only, Specific Post Types (`post,page,product`), or URL Path Substrings (`/pricing`, `/checkout`), plus visitor login state (`all`, `logged_out`, `logged_in`) and device type (`all`, `desktop`, `mobile`).
* **Native Google Consent Mode v2 & External Script Gating:** Tag analytics or marketing snippets so both inline JS and external `<script src>` tags stay inert until consent is granted, then unblock seamlessly with preserved `async`/`defer` attributes while firing standard Consent Mode v2 signals.
* **Live Interactive Consent Banner Customizer & Shortcode:** Preview banner copy, button text, theme (`Dark Violet`, `Light Clean`, `Slate Minimal`), and placement (`Bottom Left`, `Bottom Right`, `Full Bottom Bar`) live inside WP-Admin, and place `[eosite_svault_consent_button]` in your footer or Privacy Policy page for 1-click preference changes.
* **6 Ready-to-Use Presets, Global Panic Pause & JSON Portability:** Start in seconds with verified templates (GA4 Consent-Gated Tag, Search Console Meta, Organization JSON-LD, Marketing Pixel Placeholder, Smooth Scroll CSS, Post Disclosure Notice), pause all frontend execution instantly with one click, or export/import snippet libraries via JSON.

### REST API & Shortcode Reference

Embed a privacy preference trigger anywhere on your site:

`[eosite_svault_consent_button]`

Bypass all snippets cleanly while troubleshooting as a logged-in administrator:

`https://yoursite.com/?eosite_svault_safe=1`

Authenticated admin REST routes live under `eosite-svault/v1` (`/save-snippet`, `/toggle-snippet`, `/delete-snippet`, `/toggle-pause`, `/import-json`, `/bundle`, `/save-consent`, `/restore-revision`).

### Privacy & External Services

This plugin executes **100% locally** inside WordPress and makes **zero outbound HTTP requests**. Visitor consent preferences are stored solely in the visitor's own browser `localStorage` (`eosite_svault_consent`) with no third-party SaaS cookies or tracking calls.

== Installation ==

1. Upload the `eosite-snipvault-snippets` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin and open **SnipVault** in the WordPress admin sidebar.
3. Open **Add / Edit Snippet**, pick one of the 6 verified presets (or enter your own code/script URL), set scope and consent category, and click **Save Snippet**.
4. Open **Consent Mode v2 & Live Preview** if you want to enable the GDPR/CCPA banner and live script gating.

== Frequently Asked Questions ==

= How does Snippet Revision History rollback work? =
Whenever you edit and save an existing snippet, SnipVault stores the previous version automatically (keeping up to 10 recent snapshots). Open **SnipVault -> Snippets Library**, locate the timestamped snapshot under **Snippet Revision History & 1-Click Rollback**, and click **Restore Revision** to revert immediately.

= How does external script consent gating work? =
When an `External Script URL` snippet is assigned to `Analytics` or `Marketing` and the Consent Banner is enabled, SnipVault outputs a non-executing `<script type="text/plain" data-eosite-svault-cat="..." data-src="...">` placeholder. Once the visitor grants consent, SnipVault promotes it into an executable script preserving `async` or `defer`.

= How can I recover if a custom JavaScript snippet conflicts with my theme? =
Click **Global Panic Pause** in the top header of SnipVault to suspend all snippets immediately, or append `?eosite_svault_safe=1` to any frontend URL while logged in as an administrator to bypass snippet output cleanly.

= Does SnipVault add frontend CSS or JavaScript when the Consent Banner is disabled? =
No. Frontend banner styles and scripts (`front.css` / `front.js`) are enqueued strictly when the Consent Banner is enabled.

= Why does SnipVault focus on HTML, CSS, JS, External Scripts, and JSON-LD instead of arbitrary PHP `eval()`? =
Executing stored PHP via `eval()` creates severe security risks and violates WordPress plugin safety best practices. Focusing on structured frontend assets, meta tags, JSON-LD, and consent-gated scripts keeps sites fast, auditable, and safe.

= Does SnipVault support Google Consent Mode v2 parameters? =
Yes. When **Emit Google Consent Mode v2 Default/Update Signals** is checked, SnipVault defaults `analytics_storage`, `ad_storage`, `ad_user_data`, and `ad_personalization` to `denied` until the visitor updates preferences, then dispatches `gtag('consent', 'update', ...)` cleanly.

= Can I migrate my snippets between staging and production? =
Yes. Open the **Import / Export JSON** tab to copy your full snippet library as formatted JSON and paste it into any other WordPress site running SnipVault.

= Are visitors allowed to revisit and change their cookie choice later? =
Yes. Enable **Show Floating Revisit "Cookies" Button** in Consent settings or place the `[eosite_svault_consent_button]` shortcode inside your footer menu or Privacy Policy page.

== Screenshots ==

1. EOSITE SnipVault Studio showing Snippets Library, Global Panic Pause, and Safe Mode status.
2. Snippet Editor with 6 verified presets, external script async/defer control, and conditional targeting.
3. Consent Mode v2 settings paired with the Live Consent Banner Preview customizer.
4. Import / Export JSON portability panel.

== Changelog ==

= 2.6.0 =
* Added **Pre-Save Syntax & Tag Balance Validator** in both `POST /eosite-svault/v1/save-snippet` and the Studio Snippet Editor (hard-fails invalid JSON-LD and unclosed/mismatched `<script>`/`<style>` tags with line numbers, plus non-blocking bracket/brace balance warnings).
* Upgraded JSON portability to full **Snippets + Consent Mode v2 Bundle Export/Import** via `GET/POST /eosite-svault/v1/bundle` with duplicate-ID collision handling (`rename`, `overwrite`, `skip`) and `.json` file download/upload controls.

= 2.5.0 =
* Added automatic **10-Entry Snippet Revision History & 1-Click Rollback** UI in the Snippets Library backed by `POST /eosite-svault/v1/restore-revision` and clean uninstall cleanup.
* Expanded WordPress.org technical documentation, FAQs, and verified full WordPress 7.1 + PHP 8.3 Plugin Check compliance.

= 2.4.0 =
* Re-architected as **EOSITE SnipVault** (`eosite-snipvault-snippets`) with unified `eosite_svault_` prefixing and authenticated REST endpoints.
* Added `external_js` snippet type (`async`/`defer` support) and fixed Consent Mode v2 unblocking to restore `src`, `async`, and `defer` attributes cleanly.
* Added Global Panic Pause toggle, `bottom-bar` banner placement, Live Consent Banner Preview inside WP-Admin, and 2 additional presets.

= 1.2.1 =
* Hardened HTML snippet output with explicit `wp_kses` tag allowlists and admin safe-mode checks.

== Upgrade Notice ==

= 2.6.0 =
Adds pre-save JSON-LD/tag/bracket validation and full Snippets + Consent Mode v2 bundle export/import with duplicate-ID collision handling.

= 2.5.0 =
Adds automatic 10-entry Snippet Revision History with 1-click rollback right inside SnipVault Studio and full WordPress 7.1 compatibility.
