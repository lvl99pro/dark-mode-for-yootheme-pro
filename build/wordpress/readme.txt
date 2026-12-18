=== Yoolab Dark Mode for YOOtheme Pro ===
Contributors: lucascouts
Tags: dark mode, color scheme, yootheme, accessibility, theme switcher
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: {{VERSION}}
License: MIT
License URI: https://opensource.org/license/mit

Flash-free light/dark switch for YOOtheme Pro: a second style designed in the customizer, or one generated from your main style.

== Description ==

**This plugin requires the YOOtheme Pro theme** (a commercial theme by YOOtheme GmbH, sold separately). Without YOOtheme Pro as the active theme it does nothing.

Yoolab Dark Mode adds a second color scheme to a YOOtheme Pro site and lets visitors switch between light, dark and "auto" (follow the operating system):

* **Design the dark style in the customizer**, as any YOOtheme style, and capture it with one click. Or click **Generate automatically**: the opposite scheme is derived from your main style, keeping every color's contrast against the page background.
* **No flash on page load.** Both stylesheets are linked with `prefers-color-scheme` media queries, and a tiny inline script applies the visitor's saved choice before the page is painted.
* **Color Scheme Toggle** builder element (icon button or three buttons, keyboard accessible), and a **Color Scheme Toggle** setting in *Layout → Header* and *Layout → Mobile* to put the toggle in the header without a widget.
* **Dark images per element:** every builder element with an image gets a *Dark Mode Image* field, shown while the dark scheme is active.
* **Smooth switch:** changing the scheme cross-fades where the browser supports it; visitors who ask for reduced motion get an instant switch.
* **Contrast check:** lists the text colors that are harder to read in the alternate scheme than in your main style.
* **Lightweight mode:** load only the color changes instead of the full second stylesheet.
* Works with page caches and static export: the HTML is the same for every visitor.

Requires YOOtheme Pro 5.0.59 or newer (older versions have known security flaws). Also available for Joomla.

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This plugin is not affiliated with or endorsed by YOOtheme GmbH; it only uses YOOtheme Pro's public extension points and ships no YOOtheme code.

Source code, issue tracker and Joomla package: https://github.com/yoolab-dev/yoolab-dark-mode-for-yootheme-pro

= Privacy =

The plugin sets no cookies and sends nothing about visitors anywhere: it never makes a visitor's browser contact a third party. The visitor's choice is stored in the browser (`localStorage`, key `darkmode`) and never sent to the server.

== External services ==

This plugin connects to one external service, from your server, only when an administrator captures a style. Visitors' browsers never contact it because of this plugin.

**Google Fonts** (Google LLC). When the style you capture in the customizer uses Google Fonts, the plugin downloads those font files to your server once (through YOOtheme Pro's own font loader, the same way YOOtheme Pro does when you save your main style), so visitors load them from your site.

* What is sent: a request for the font CSS and files the style names (font families and weights), from your server to fonts.googleapis.com and fonts.gstatic.com, with your server's IP address. Nothing about your visitors or your content is sent.
* When: only when an administrator clicks Capture for a style that uses Google Fonts.
* If the download fails, nothing is captured: the administrator sees an error and can try again. The plugin never stores a link to Google Fonts in the captured style.
* Terms of service: https://developers.google.com/fonts/terms
* Privacy policy: https://policies.google.com/privacy

== Installation ==

1. Make sure YOOtheme Pro 5.0.59 or newer is the active theme.
2. Install and activate the plugin.
3. Open the YOOtheme customizer, go to *Settings → Dark Mode* and either capture a dark style you designed or click **Generate automatically**.
4. Add the toggle: the **Color Scheme Toggle** element in the builder (group *Yoolab*), or *Layout → Header → Color Scheme Toggle*.

== Frequently Asked Questions ==

= Does it work without YOOtheme Pro? =

No. It extends YOOtheme Pro's customizer and builder, and stays inactive with any other theme.

= Is my main style changed? =

No. The alternate scheme is a separate copy in `wp-content/uploads/darkmode/`. Removing it, or uninstalling the plugin, leaves your main style as it was.

= My site was dark already. =

Choose "Your main style is: dark" when capturing; the captured style then becomes the light mode.

= I installed an earlier version from GitHub. =

Earlier versions installed into `wp-content/plugins/darkmode` (0.9.0 and earlier) or `wp-content/plugins/dark-mode-for-yootheme-pro` (0.10.x). This version uses the folder `yoolab-dark-mode-for-yootheme-pro`, so WordPress lists both. Activate the new copy first (it waits and says so while the older copy is active), then deactivate the older copy and delete it: your schemes and settings are kept.

Delete the older copy only while the new one is active: an inactive plugin does not run, so it cannot keep the data that the older copy's uninstaller removes. Deleting the new copy while the older one is still installed removes nothing.

== Changelog ==

= 0.11.2 =
* Changed: release files are named after the project (yoolab-dark-mode-for-yootheme-pro-…). No code change.

= 0.11.1 =
* Changed: the project is now called Yoolab Dark Mode for YOOtheme Pro everywhere; the source moved to https://github.com/yoolab-dev/yoolab-dark-mode-for-yootheme-pro. No code change.

= 0.11.0 =
* Changed: the plugin is now called Yoolab Dark Mode for YOOtheme Pro; folder and text domain `yoolab-dark-mode-for-yootheme-pro`. Copies installed from GitHub are detected and their settings kept.
* Changed: requires YOOtheme Pro 5.0.59 or newer (the newest release with a security fix); dark images stay off below it.
* Changed: when the Google Fonts of a captured style cannot be downloaded, the capture fails instead of keeping a link to Google Fonts, so visitors' browsers never contact Google because of this plugin.

= 0.10.3 =
* Changed: Joomla package only (now GPL-2.0-or-later for the Joomla Extensions Directory). No change for WordPress.

= 0.10.2 =
* Security: Joomla needs 5.4.12 or 6.2.2 or newer; the inline script carries a Content-Security-Policy nonce; posted customizer CSS is validated before the header is added; WordPress option and admin names use the `yoolab_darkmode` prefix (moved automatically).
* Fixed: a choice made in one tab reaches the other open tabs; Joomla: two administrators saving at once no longer lose each other's settings.
* Changed: INFO log events only while WP_DEBUG is on (or `YOOLAB_DARKMODE_LOG_LEVEL`).

= 0.10.1 =
* Fixed: no unstyled first paint when the saved choice differs from the system setting; safer migration from the old "darkmode" folder; multisite uninstall cleans every site; header toggle placement; lightweight mode refused when it would not be smaller.

= 0.10.0 =
* Changed: plugin folder and text domain are now `dark-mode-for-yootheme-pro`; readme for WordPress.org; Plugin Check passes.

The full history is in CHANGELOG.md: https://github.com/yoolab-dev/yoolab-dark-mode-for-yootheme-pro/blob/main/CHANGELOG.md

== Upgrade Notice ==

= {{VERSION}} =
The plugin folder is now yoolab-dark-mode-for-yootheme-pro. If you installed an earlier version from GitHub: activate this copy first, then deactivate and delete the older copy; your settings are kept.
