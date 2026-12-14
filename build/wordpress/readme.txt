=== Dark Mode for YOOtheme Pro ===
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

Dark Mode adds a second color scheme to a YOOtheme Pro site and lets visitors switch between light, dark and "auto" (follow the operating system):

* **Design the dark style in the customizer**, as any YOOtheme style, and capture it with one click. Or click **Generate automatically**: the opposite scheme is derived from your main style, keeping every color's contrast against the page background.
* **No flash on page load.** Both stylesheets are linked with `prefers-color-scheme` media queries, and a tiny inline script applies the visitor's saved choice before the page is painted.
* **Color Scheme Toggle** builder element (icon button or three buttons, keyboard accessible), and a **Color Scheme Toggle** setting in *Layout → Header* and *Layout → Mobile* to put the toggle in the header without a widget.
* **Dark images per element:** every builder element with an image gets a *Dark Mode Image* field, shown while the dark scheme is active.
* **Smooth switch:** changing the scheme cross-fades where the browser supports it; visitors who ask for reduced motion get an instant switch.
* **Contrast check:** lists the text colors that are harder to read in the alternate scheme than in your main style.
* **Lightweight mode:** load only the color changes instead of the full second stylesheet.
* Works with page caches and static export: the HTML is the same for every visitor.

Requires YOOtheme Pro 5.0.53 or newer (older versions have a critical security flaw in their image handling). Also available for Joomla.

YOOtheme and YOOtheme Pro are trademarks of YOOtheme GmbH. This plugin is not affiliated with or endorsed by YOOtheme GmbH; it only uses YOOtheme Pro's public extension points and ships no YOOtheme code.

Source code, issue tracker and Joomla package: https://github.com/lvl99pro/dark-mode-for-yootheme-pro

= Privacy =

The plugin sets no cookies and sends nothing about visitors anywhere. The visitor's choice is stored in the browser (`localStorage`, key `darkmode`) and never sent to the server.

When you capture a style that uses Google Fonts, the plugin downloads those fonts to your server once, the same way YOOtheme Pro does for your main style, so visitors load them from your site. If that download fails, the captured style keeps YOOtheme's link to Google Fonts and visitors' browsers then fetch the fonts from Google, as they would for the main style.

== Installation ==

1. Make sure YOOtheme Pro 5.0.53 or newer is the active theme.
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

= I installed an earlier version from GitHub (folder "darkmode"). =

Up to 0.9.0 the plugin installed into `wp-content/plugins/darkmode`. This version uses the folder `dark-mode-for-yootheme-pro`, so WordPress lists both. Activate the new copy first (it waits and says so while the older copy is active), then deactivate the older copy and delete it: your schemes and settings are kept.

Delete the older copy only while the new one is active: an inactive plugin does not run, so it cannot keep the data that the older copy's uninstaller removes. Deleting the new copy while the older one is still installed removes nothing.

== Changelog ==

The full history is in CHANGELOG.md: https://github.com/lvl99pro/dark-mode-for-yootheme-pro/blob/main/CHANGELOG.md

== Upgrade Notice ==

= {{VERSION}} =
The plugin folder is now dark-mode-for-yootheme-pro. If you installed 0.9.0 or earlier from GitHub: activate this copy first, then deactivate and delete the older "darkmode" copy; your settings are kept.
