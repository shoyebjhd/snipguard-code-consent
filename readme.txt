=== SnipGuard ===
Contributors: abdullahalshoyeb
Tags: code snippets, header footer, gdpr consent, consent mode, insert headers
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight header, body and footer code snippets manager, JSON-LD schema injector, conditional logic & Google Consent Mode v2 GDPR script blocker.

== Description ==

**SnipGuard** is a fast, zero-bloat **Header & Footer Code Snippets + GDPR Consent Mode v2** plugin built to replace heavy multi-megabyte snippet suites like WPCode and Header Footer Code Manager (HFCM) alongside standalone cookie blockers.

### Key Capabilities

* **Scoped Snippet Engine:** Deploy JavaScript, CSS stylesheets, HTML verification meta tags, and Schema JSON-LD cleanly into `wp_head`, `wp_body_open`, `wp_footer`, `before_content`, or `after_content`.
* **Conditional Page Targeting:** Target snippets Entire Site, Homepage Only, Specific Post Types, or matching URL path slugs (`/pricing`, `/checkout`, `/tools/`) plus logged-in/logged-out visibility.
* **Built-In Google Consent Mode v2 & Script Blocking:** Classify analytics and marketing scripts under `Analytics` or `Marketing` categories so they automatically hold until visitor consent and emit compliant `gtag('consent', 'default')` and `update` signals.
* **1-Click Snippet Presets & Safe Mode:** Start immediately with templates for GA4 Analytics, Google Search Console Verification Meta, Organization JSON-LD Schema, and Smooth Scroll CSS — protected by an admin-only `?snipguard_safe=1` bypass URL.

== Frequently Asked Questions ==

= How does SnipGuard prevent broken snippets from locking me out? =
Logged-in administrators can append `?snipguard_safe=1` to any URL to temporarily bypass all active snippets and pause any problematic entry cleanly.

= Does SnipGuard support Google Consent Mode v2 without another cookie plugin? =
Yes. Enable the lightweight Consent Banner tab to emit default Consent Mode v2 signals at `wp_head` priority 1 and unblock `Analytics` or `Marketing` snippets live on acceptance.

== Screenshots ==

1. SnipGuard Studio dashboard with Inline Payload Performance Budget ring and active snippet KPIs.
2. Snippet Manager with 1-Click Presets, hook selection, and conditional URL targeting.
3. Built-in GDPR & Google Consent Mode v2 configuration panel.

== Changelog ==

= 1.2.1 =
* Standardized direct check_ajax_referer verification across AJAX handlers and sanitized ?snipguard_safe=1 query inspection.

= 1.2.0 =
* Added Device Visibility conditional selector (All Devices, Desktop Only, Mobile/Tablet Only).
* Added Bulk JSON Snippets Importer to migrate snippets between staging and production cleanly.
* Added studio KPI card hover transitions and zebra table highlight polish.

= 1.1.0 =
* Added Banner Theme Variants (Dark Violet, Midnight Slate, Clean Light) for GDPR & Consent Mode v2 bar.
* Added live snippet search/filter bar inside Deployed Snippets panel.
* Added responsive mobile & tablet WP-Admin layout rules (`<= 782px`).

= 1.0.0 =
* Initial release with scoped Header/Body/Footer snippet engine, JSON-LD injector, Consent Mode v2 script gating, presets library, JSON export, and admin Safe Mode.
