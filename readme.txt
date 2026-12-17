=== Orbitstem Accessibility ===
Contributors: pratik2198, prizoraitech
Tags: accessibility, wcag, a11y, contrast, ada
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find and fix accessibility problems across your whole site (WCAG 2.2), with real colour contrast checks, safe fixes and no paid upgrade.

== Description ==

Orbitstem Accessibility checks every page of your site against WCAG 2.2, explains each problem in plain words, shows you exactly where it is, and fixes the problems that can be fixed safely. Everything runs on your own server and in your own browser: **no account, no API key, no tracking and no Premium version.**

= Three promises =

1. **Everything is free.** Full-site checks, real contrast checks, fixes, the image text manager, the statement and the toolbar are all in this plugin. No page limits, no upsell banners.
2. **Nothing leaves your site.** Pages are checked by your own server and your own browser. The plugin makes no calls to outside services.
3. **Honest about what software can do.** Automatic checks find many problems but not all of them. The plugin tells you which items need a human to look, and it never claims to make your site "compliant" by itself.

= Check your whole site =

* **One score from 0 to 100** for the site and for every page, weighted by how much each problem hurts real people.
* **Full-site check** of posts, pages, products, archives and the home page. It runs in small steps, so it works on cheap hosting, and it can repeat weekly or monthly and email you the result.
* **Browser checks** add what only a browser can see: real colour contrast (including text over images and semi-transparent colours), links that differ from text only by colour, tap targets smaller than 24 × 24 px (WCAG 2.5.8), focus that cannot be seen, and very small text.
* **Grouped problems:** an issue that comes from your theme's header or footer appears once, labelled "In your theme", instead of on every page.
* **"Not a problem"** lets you dismiss a finding on one page or the whole site. Your choices are kept between checks.
* **Export to CSV** for your developer or client.

= Check the page you are looking at =

* **Live check** in the admin bar: open any page while logged in, click "Accessibility", and see every problem with a box drawn around the exact element.
* **While you write:** a sidebar in the block editor lists problems in your content, selects the block that has the problem, and shows a reminder before you publish.
* **Score column** in the Posts and Pages lists.

= 58 checks, each explained =

Missing or poor alt text, empty links and buttons, vague link text ("read more", "click here"), the same link text going to different pages, visible labels that do not match the spoken name (WCAG 2.5.3), form fields without labels, password fields that block pasting, in the HTML or by a script (WCAG 3.3.8), wrong autocomplete values, skipped heading levels, empty table headers, unnamed dialogs, menus and other landmarks that cannot be told apart, missing page language and title, zoom blocked, duplicate IDs, broken ARIA references, roles used outside their required parent, aria-label on elements where screen readers ignore it, keyboard traps from positive tabindex, auto-playing media, videos without captions, iframes without titles, tables without headers, and more. Every check shows why it matters, how to fix it, its WCAG criterion and level, and a link to the W3C explanation.

The checks understand modern WordPress: buttons and labels that the Interactivity API or Alpine.js fill in at runtime are not reported as empty. On PHP 8.4 and later, pages are read with PHP's HTML5 parser, which builds the page exactly as a browser does.

= Pages behind a login =

The site check runs as a logged-out visitor. To check My Account, cart, checkout, member or course pages, open them while logged in and choose Accessibility › Check this page in the top bar. Tick "This page is for logged-in people only" in the check panel and the result is saved as the "logged-in view": the site check never overwrites or removes it, and the choice is remembered for that address. WooCommerce account, cart and checkout pages, private and password-protected posts, LearnDash lessons and courses, and MemberPress-protected content are recognised automatically.

= Safe fixes you can switch off =

Each fix is applied while the page is sent to the visitor. Nothing is written into your posts, so switching a fix off removes it completely. Fixes that change the page's HTML use WordPress's own shared page buffer, so they need WordPress 6.9 or later and work alongside caching and optimisation plugins (tested with LiteSpeed Cache's page optimisation and with Autoptimize). The checks, the style fixes and the "Read more" fix also work on WordPress 6.5 to 6.8.

* Add a "Skip to content" link
* Make keyboard focus always visible (by default only once the browser check finds focus that cannot be seen, so a theme with good focus styles keeps them)
* Use the Media Library alt text for images that have none (found by image class or address, including resized copies and Jetpack's image CDN)
* Tell screen reader users when a link opens a new tab
* Name icon-only social, email and phone links (Facebook, Instagram, YouTube, WhatsApp and 20 more)
* Make "Read more" links say which post they open
* Allow pinch-zoom on phones
* Add the missing page language
* Remove positive tabindex values that break keyboard order
* Give embedded frames a title
* Stop audio and video from playing by themselves
* Underline links in your content
* Respect the visitor's "reduce motion" setting

= Image text manager =

All images without alt text in one list, with a suggestion from the file name, inline editing, and a "decorative" switch for images that need no description.

= Accessibility statement =

Fill in a short form and the plugin writes an accessibility statement page with your commitment, known limits and contact details. It can show your latest check date and score, kept up to date automatically. Shortcode: `[orbitstem_accessibility_statement]`.

= Optional visitor toolbar =

Off by default. When switched on, visitors can choose larger text, more spacing, a readable font, higher contrast, underlined links, less motion, a stronger focus outline, a bigger cursor and a reading guide that follows the mouse, a finger or keyboard focus. Larger text raises the page's base font size when the theme allows it, so the page reflows instead of being cut off; themes with fixed pixel sizes are zoomed instead. Choices are saved in the visitor's own browser. The toolbar is fully keyboard and screen reader friendly.

The toolbar is a convenience for visitors. It does not fix the problems the checks find, and the plugin never presents it as a way to become compliant.

= For developers =

* WP-CLI: `wp orbitstem-a11y scan`, `wp orbitstem-a11y summary`, `wp orbitstem-a11y check <url>`.
* Capability `orbitstem_a11y_manage`: given to everyone who can manage options. Grant it to another role (for example editors) with a role editor, or set it to false to take it away.
* Filters: `orbitstem_a11y_rules`, `orbitstem_a11y_check_issues`, `orbitstem_a11y_scan_targets`, `orbitstem_a11y_scan_post_types`, `orbitstem_a11y_apply_fixes`,`orbitstem_a11y_alt_lookups`, `orbitstem_a11y_cdn_hosts`, `orbitstem_a11y_member_page`, `orbitstem_a11y_html5_parser`, `orbitstem_a11y_show_toolbar`, `orbitstem_a11y_generic_link_text`.
* REST API under `orbitstem-a11y/v1`, protected by capabilities and nonces.
* Multisite ready. Translation ready.

= More free plugins from the same developer =

* [Orbitstem SEO](https://wordpress.org/plugins/orbitstem-seo/): titles, descriptions, schema, XML sitemap, redirects and broken link fixes.
* [Media Rename – OrbitStem](https://wordpress.org/plugins/orbitstem-media-rename/): renames media files safely, with every link updated and every rename undoable.

Each plugin is free and works on its own.

== Installation ==

1. Install from Plugins > Add New, or upload the `orbitstem-accessibility` folder to `/wp-content/plugins/`.
2. Activate the plugin.
3. Go to **Accessibility** in the admin menu and click **Check whole site**.
4. Then click **Run browser checks** for colour contrast and other visual checks. Keep the tab open while it runs.
5. Turn on the fixes you want under **Accessibility > Fixes**.

== Frequently Asked Questions ==

= Will this plugin make my site WCAG or ADA compliant? =

No plugin can do that on its own. Automatic tools find many common problems, but some things need a person to judge, such as whether alt text describes the image well or whether a page makes sense with a keyboard. This plugin finds what software can find, fixes what can be fixed safely, and marks the rest "Needs review" so you know what to check by hand.

= Does it send my pages anywhere? =

No. Your server reads your pages, and the deep check runs in your own browser. The plugin does not contact any outside service.

= Will the fixes change my content? =

No. Fixes are applied while the page is sent to the visitor and are never saved into your posts. Switch a fix off and it is gone.

= Why do I need the browser checks? =

Colour contrast, tap target size and focus visibility depend on your theme's styles, which only a browser can work out. The server check covers everything else. The browser check opens each page in a hidden frame in your browser tab, so keep the tab open while it runs.

= My site is large. Will the check slow it down? =

The check runs in short steps with a time limit, one page at a time, and stops if you leave. Visitors are not affected. Very large sites can use WP-CLI instead.

= Does the toolbar slow down my site? =

The toolbar is off by default. When on, it adds one small stylesheet and one small script, with no external fonts or libraries.

= What happens when I delete the plugin? =

Check results are removed. Your settings and "not a problem" choices are kept in case you reinstall, unless you tick "Also delete settings, "not a problem" choices and decorative image marks" under Accessibility > Settings. Alt text you wrote is part of your Media Library and always stays.

= Does it work with page builders? =

Yes. The site check reads the final page as visitors see it, so it works with any theme or builder.

== Screenshots ==

1. Overview with the site score and the problems to fix first.
2. Problems grouped by type, with theme problems shown once.
3. Live check on the page, with the problem element outlined.
4. Accessibility sidebar in the block editor.
5. Fixes you can switch on and off.
6. Optional visitor toolbar.

== Changelog ==

= 1.0.0 =
First public version on WordPress.org.

* New: full-site check of posts, pages, products, archives and the home page, in small steps that work on shared hosting, with weekly or monthly repeats and an email summary.
* New: 58 checks against WCAG 2.2 (51 on the server, 7 in the browser), each with why it matters, how to fix it, its success criterion and a W3C link.
* New: browser checks for real colour contrast (including text over images and semi-transparent colours), links told apart only by colour, tap targets under 24 × 24 px, hidden focus, very small text and password fields where a script blocks pasting.
* New: live check from the admin bar with a box around each problem, and a block editor sidebar that selects the block with the problem.
* New: "logged-in view" for account, cart, checkout, member and course pages. WooCommerce, LearnDash, MemberPress, private and password-protected pages are recognised automatically, and the site check never overwrites these results.
* New: 13 safe fixes applied while the page is sent, never saved into posts. The HTML fixes use the WordPress 6.9+ core page buffer (no output buffer of the plugin's own), so they work with caching and optimisation plugins (tested with LiteSpeed Cache and Autoptimize).
* New: image text manager, accessibility statement generator with shortcode, optional keyboard-friendly visitor toolbar (off by default), CSV export, WP-CLI commands and the `orbitstem_a11y_manage` capability.
* Improved: on PHP 8.4+ pages are read with PHP's HTML5 parser, so the checks see the same page structure as a browser.
* Improved: fewer false alarms. Unnamed regions, the same menu repeated for mobile, buttons inside a select, and labels filled in by the Interactivity API or Alpine.js are no longer reported.
* Improved: the focus outline fix by default only switches on once the browser check finds focus that cannot be seen, and ignores findings you marked "Not a problem".
* Improved: "Read more" links get one accessible name (aria-label) instead of extra hidden text, so screen readers do not read the title twice.
* Improved: Media Library alt text is found with one database query per page and a stored lookup list, including resized copies and Jetpack image CDN addresses.
* Tested on WordPress 6.5 to 7.2 and PHP 7.4 to 8.4.

== Upgrade Notice ==

= 1.0.0 =
First public version: site-wide WCAG 2.2 checks, browser contrast checks, safe switchable fixes and pages behind a login.
