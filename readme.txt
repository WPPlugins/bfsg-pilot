=== BFSG-Pilot ===
Contributors: mahesi
Tags: accessibility, wcag, bfsg, a11y, barrierefreiheit
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check your WordPress site for WCAG 2.1 AA & BFSG / EAA accessibility in 30 seconds – with opt-in fixes, alt-text assistant, and statement generator.

== Description ==

Under the European Accessibility Act (EAA) and the German Accessibility Strengthening Act (BFSG / Barrierefreiheitsstärkungsgesetz), online shops, booking portals, and digital consumer services must meet WCAG 2.1 Level AA / EN 301 549 standards.

**BFSG-Pilot** scans your WordPress website or WooCommerce store on desktop and mobile viewports and helps you fix real accessibility barriers – **without intrusive overlay widgets** and with **zero frontend JavaScript bloat**.

### Key Features
* **1-Click Accessibility Scan inside WP-Admin:** Run a free WCAG 2.1 AA scan directly under *Tools → BFSG-Pilot* and get your accessibility score (0–100) plus grouped top issues.
* **Dashboard Widget:** Keep your current accessibility score visible right on the WordPress Dashboard.
* **Opt-In WordPress Auto-Fixes:** Enable safe, native accessibility improvements only when you explicitly approve them (skip-to-content link, visible `:focus-visible` keyboard focus outline, underlined body links, and mobile viewport zoom unlock).
* **Media Library Alt-Text Assistant:** Automatically lists WordPress Media Library images missing alt text, lets you jump straight to the media item, or save descriptive alt texts inline with one click.
* **1-Click Accessibility Statement Draft (`/barrierefreiheit`):** Generates a structured accessibility statement draft page pre-filled with your real scan status.
* **Live Status Badge Shortcode:** Embed a lightweight SVG status badge in your footer using `[bfsg_pilot_badge]`.
* **Optional Full Audit & Monitoring on bfsg-pilot.de:** Unlock up to 200 subpages, a grouped agency PDF report, AI coding prompts, and weekly automated monitoring.

== External Services ==

This plugin connects to the external accessibility scanning service **BFSG-Pilot** (`https://bfsg-pilot.de`) to analyze your publicly accessible website against WCAG 2.1 AA criteria and to serve the optional status badge:

* **When is data sent?** Only when a WordPress administrator explicitly clicks *"Website jetzt prüfen"* (Start Scan), your public site URL (`home_url('/')`) is sent to `https://bfsg-pilot.de/api/v1/scan` and the scan status is polled from `https://bfsg-pilot.de/api/v1/scans/{id}`. No personal data of your site visitors is transmitted.
* **Shortcode `[bfsg_pilot_badge]`:** When embedded on a page or footer, loads a static SVG status image from `https://bfsg-pilot.de/badges/{domain}.svg`.
* **Service Provider:** komputerkidz GmbH, Neuer Wall 1, 20354 Hamburg, Germany.
* **Privacy Policy:** https://bfsg-pilot.de/datenschutz
* **Terms of Service:** https://bfsg-pilot.de/agb

== Installation ==

1. Upload the `bfsg-pilot` folder (or `bfsg-pilot.zip`) via *Plugins → Add New → Upload Plugin*.
2. Activate the plugin.
3. Navigate to *Tools → BFSG-Pilot* and click the scan button.

== Frequently Asked Questions ==

= Does this plugin add a JavaScript overlay widget to my frontend? =
No. BFSG-Pilot never injects third-party overlay widgets. All WordPress Auto-Fixes are opt-in and use lightweight native HTML/CSS only.

= Do I need an account on bfsg-pilot.de? =
No account is required for the free homepage scan, Dashboard widget, Media Library alt-text assistant, opt-in auto-fixes, `/barrierefreiheit` draft generator, or status badge.

== Screenshots ==

1. Overview & Scan tab with SVG accessibility score gauge, severity breakdown, and grouped top barriers.
2. Opt-in WordPress Auto-Fixes tab (skip-to-content link, visible keyboard focus outline, underlined body links, mobile zoom unlock).
3. Media Library Alt-Text Assistant listing images without alt attributes with 1-click inline saving.
4. Accessibility Statement (`/barrierefreiheit`) 1-click draft generator and `[bfsg_pilot_badge]` live status badge preview.

== Changelog ==

= 1.4.0 =
* Added tailored manual verification checklist (BFSG / WCAG 2.1 AA) inside scan results.

= 1.3.0 =
* Added AI Deep-Check summary integration for Pro audits.
* Refined active BFSG & Playwright check reporting and review hints.

= 1.2.0 =
* Enqueued all admin and frontend styles and scripts via WordPress wp_enqueue_* APIs.
* Improved security and localization of admin JavaScript interactions.

= 1.1.0 =
* Modern tabbed admin interface with SVG score gauge.
* Added opt-in native WordPress auto-fixes (skip link, focus outline, link underlines, mobile viewport zoom).
* Added WordPress Media Library alt-text assistant.
* Added automatic Pro unlock sync with bfsg-pilot.de including inline code fixes and Master AI prompt.

= 1.0.0 =
* Initial release: 1-click WCAG 2.1 AA / BFSG scan, Dashboard widget, `/barrierefreiheit` draft generator, and `[bfsg_pilot_badge]` shortcode.
