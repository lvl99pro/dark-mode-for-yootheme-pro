# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [0.11.2] - 2026-12-17

Release file names only; no code change.

Tested with WordPress 7.2 and Joomla 6.2.2 (e2e, upgrade from 0.11.1), YOOtheme Pro 5.0.59.

### Changed

- Release files are named after the project: `yoolab-dark-mode-for-yootheme-pro-wordpress-<version>.zip`,
  `yoolab-dark-mode-for-yootheme-pro-joomla-<version>.zip` and the Joomla update feed
  `yoolab-dark-mode-for-yootheme-pro-joomla-update.xml`, which the manifest now reads. Every release
  also attaches the feed as `darkmode-joomla-update.xml`, so sites installed up to 0.11.1 keep
  receiving updates.

## [0.11.1] - 2026-12-17

Name and address change only; no code change. Upgrading keeps every setting and captured sheet.

Tested with WordPress 7.2 and Joomla 6.2.2 (e2e, upgrade from 0.11.0), YOOtheme Pro 5.0.59.

### Changed

- The project is now called *Yoolab Dark Mode for YOOtheme Pro* everywhere: the Joomla plugin is
  *System - Yoolab Dark Mode for YOOtheme Pro* (same element `darkmode`, so updates and settings are
  unaffected), and the repository moves to `yoolab-dev/yoolab-dark-mode-for-yootheme-pro`. GitHub
  redirects the old address, so the Joomla update feed of installed sites keeps working.

## [0.11.0] - 2026-12-17

Fixes from the wordpress.org review of 0.10.2, and YOOtheme Pro 5.0.59 as the new minimum. Upgrading
keeps every stored setting, the captured or generated sheets and the per-element dark images; on
WordPress the new folder takes over the settings of a copy installed from GitHub (see below).

Tested with WordPress 7.2 (e2e 111/111, Plugin Check 2.2.0 clean) and Joomla 6.2.2 (e2e 121/121,
upgrade from 0.10.3), YOOtheme Pro 5.0.59, PHP 8.4 and 8.3 (unit tests).

### Changed

- WordPress: the plugin is now called *Yoolab Dark Mode for YOOtheme Pro*, with the folder and text
  domain `yoolab-dark-mode-for-yootheme-pro`, as wordpress.org asks for a distinctive first word. A copy
  installed from GitHub in the `dark-mode-for-yootheme-pro` (0.10.x) or `darkmode` (0.9.0 and earlier)
  folder is detected: the new copy waits while it is active, and deleting it keeps every setting and
  captured sheet.
- When the Google Fonts of a style cannot be downloaded to the server, the capture (or the automatic
  generation) now fails with a message, instead of keeping YOOtheme's link to Google Fonts in the
  alternate sheet. Visitors' browsers never contact Google because of this plugin.
- WordPress package: PHP files that run code when loaded start with the plain
  `defined('ABSPATH') || exit;` guard (the shared CMS-neutral guard is rewritten by `bin/build.sh`);
  the toggle element's `content.php` template gains a guard.

- Minimum YOOtheme Pro is now 5.0.59, the newest release with a security fix (CVE-2026-149343).
  Below it, per-element dark images stay off (previously below 5.0.53).

### Fixed

- WordPress readme: the Privacy and External services sections no longer contradict each other.

## [0.10.3] - 2026-12-14

Packaging release for the Joomla Extensions Directory. No code change; the WordPress package only
changes its version.

Tested with Joomla 5.4.12 (e2e 121/121 on the GPL package), JED Checker 3.3.0.

### Changed

- The Joomla package is now distributed under GPL-2.0-or-later, as the Joomla Extensions Directory
  requires: GPL text (`LICENSE.txt`) and a GPL notice in every PHP file, added by `bin/build.sh`. The
  source code and the WordPress package stay MIT.
- Joomla package: every PHP file starts with a `_JEXEC` guard (JED rule PH2), and the manifest gains a
  `<copyright>` tag. Verified with JED Checker 3.3.0: no errors.

## [0.10.2] - 2026-12-14

Security, stability and performance follow-ups. Upgrading keeps every stored setting, the captured or
generated sheets and the per-element dark images (the WordPress option moves to its new name by itself).

Tested with WordPress 7.2 and 6.4.7, Joomla 6.2.2 and 5.4.12, YOOtheme Pro 5.0.58, PHP 8.4 and 8.3.

### Security

- Joomla: the installer refuses Joomla below 5.4.12 (5.x) or 6.2.2 (6.x), the releases that fixed the
  critical 2026 core advisories (CVE-2026-123214, -127297, -129393, -133347).
- The inline head script now carries a Content-Security-Policy nonce on WordPress (printed with
  `wp_print_inline_script_tag()`, so CSP plugins that hook `wp_inline_script_attributes` add theirs);
  Joomla already added its own through the Web Asset Manager.
- Sheets posted from the customizer are validated before the server adds YOOtheme's header comment, so
  that header no longer vouches for posted CSS; a posted body that already carries it is refused.
- WordPress: generic names prefixed. The option is now `yoolab_darkmode` (moved from `darkmode` on first
  use, only when it holds this plugin's state; another plugin's `darkmode` option is left alone), and the
  settings page (`themes.php?page=yoolab-darkmode`), admin-post actions, nonces and transient use the
  `yoolab_darkmode` prefix. The JavaScript API, the `darkmode:change` event and the visitor's
  `localStorage` choice are unchanged.
- Error texts shown to administrators no longer include the absolute upload path.
- Composer refuses releases newer than 7 days (`config.policy.cooldown`).

### Fixed

- Joomla: two administrators capturing or removing at the same time no longer lose each other's state
  (compare-and-swap write of `custom_data`, retried after a concurrent change).
- A scheme chosen in one tab is shown in the site's other open tabs (`storage` event).
- Dark images: the page-wide observer stops once the page is parsed when the page has no dark image.

### Changed

- WordPress logs: ERROR and WARN always, INFO only with `WP_DEBUG`; `YOOLAB_DARKMODE_LOG_LEVEL`
  (`ERROR`, `WARN`, `INFO`, `OFF`) overrides it. One log writer instead of three copies (Joomla too).
- CI also runs the unit suite on the PHP 8.3 floor (`bin/test-floor.sh`: the test tools resolved for 8.3
  in a temporary copy; the lockfile stays on 8.4).

### Added

- Joomla: update notifications. The plugin now declares an update server, so Joomla lists new versions
  under System → Update → Extensions and installs them from the GitHub release (checked with the
  package's SHA-512). Sites on 0.10.1 or older install this version by hand once; later versions then
  show up in Joomla's update list.

## [0.10.1] - 2026-12-13

Fixes from the 0.10.0 technical and security review. Upgrading keeps every stored setting, the
captured or generated sheets and the per-element dark images.

Tested with WordPress 7.2 and 6.4.7, Joomla 6.2.2, YOOtheme Pro 5.0.58, PHP 8.4.

### Fixed

- **No unstyled first paint.** When a visitor's saved choice was the opposite of their system setting
  and the needed sheet was not cached yet, the page could paint without it, because the browser only
  waits for stylesheets whose `media` matches when the page is parsed. The head script now adds a
  render-blocking copy of that sheet until it has loaded (`blocking="render"`; where that is not
  supported, the page stays hidden until the sheet loads, 3 s at most).
- WordPress: deleting the new copy while the older `darkmode` folder is still installed no longer
  removes the settings and sheets that copy still uses.
- WordPress migration: the data set aside while the older copy is deleted is also put back when no
  deletion follows (`wp plugin uninstall --skip-delete`), writes are checked and atomic, and a failure
  is logged as an ERROR naming the files. The readme, upgrade notice and admin notice now say to
  activate the new copy before deleting the old one.
- WordPress: uninstalling on a multisite network cleans every site, not only the current one.
- Header option: "Start" and "End" place the toggle the same way on WordPress and Joomla (start: right
  after the position's menu; end: after its widgets or modules, before YOOtheme's own end items).
  WordPress: the header hooks no longer run in the admin or in cron.
- Lightweight mode is refused when the colour sheet would not transfer less than the full sheet, or
  would exceed the 2 MB sheet limit.
- Readme privacy note: captured Google Fonts are downloaded to the server, and visitors fetch them from
  Google only if that download failed.

### Changed

- Joomla: needs Joomla 5.4 or newer (5.0–5.3 are no longer supported upstream); the plugin uses the
  config-only constructor.

## [0.10.0] - 2026-12-13

Prepares the WordPress plugin for the WordPress.org directory. Upgrading keeps every stored setting,
the captured or generated sheets and the per-element dark images. Joomla behaves the same.

Tested with WordPress 7.2 and 6.4.7, Joomla 6.2.2, YOOtheme Pro 5.0.58, PHP 8.4.

### Changed

- WordPress: the plugin folder and text domain are now `dark-mode-for-yootheme-pro` (was `darkmode`),
  the WordPress.org slug. The zip names stay `darkmode-wordpress-<version>.zip`.
- WordPress: ships a `readme.txt` (description, privacy, FAQ, upgrade notice) and the `composer.json`
  that builds `vendor/`.

### Migration

- Install the new copy next to the old `darkmode` folder: while the old copy is active the new one stays
  inactive and shows a notice. Deactivate and delete the old copy; deleting it keeps the stored settings
  and the captured or generated sheets, which the new copy then uses.

### Fixed

- WordPress Plugin Check (2.2.0) passes with no errors: output escaped where it is printed, the
  contrast switch read through `sanitize_key()`, translator comments, `wp_delete_file()` and prefixed
  variables in the uninstaller, and a direct-access guard in every file YOOtheme loads.

## [0.9.0] - 2026-12-13

Upgrading keeps every stored setting, the captured or generated sheets and the per-element dark
images. The new header option starts hidden. Needs PHP 8.3 or newer (see Changed).

### Added

- Toggle element: **Offer Auto** setting (on by default). Off, the toggle offers light and dark only
  and shows the scheme in use; visitors who have not chosen yet still follow their system.
- **Header option:** *Layout → Header* and *Layout → Mobile* get a **Color Scheme Toggle** position
  setting (Toolbar, Navbar, Header, Dialog; start or end), so the icon toggle goes in the header without
  a widget or module, laid out like YOOtheme's own header items. A **Light and dark only** checkbox drops
  the Auto state. WordPress and Joomla.
- **Smooth switch:** changing the scheme (toggle, or the OS setting while on Auto) cross-fades over
  0.35 s through the View Transitions API. The first paint stays instant and flash-free; browsers
  without the API, and visitors who ask for reduced motion, keep the instant switch.

### Fixed

- A quick second click on the toggle while the cross-fade was still running could leave the page in the first choice's scheme until reload, with the toggle and `darkmode.scheme()` reporting the second one. Only the newest choice is applied and announced now.
- **Lightweight mode:** the generated diff now keeps the source order of the alternate sheet. It used
  to move plain rules ahead of `@media` blocks and merge distant selectors, so a later rule could
  lose to an earlier one (hover, state and breakpoint colours differed from the full sheet).
- **Joomla:** admin messages are escaped (they include the template style title); the header item is
  added only to HTML documents, like YOOtheme's own; the installer refuses an unsupported PHP or
  Joomla < 5.0 with a message instead of breaking the site with a parse error.

### Changed

- **Requires PHP 8.3 or newer** (was 8.1). PHP 8.1 is out of support and 8.2 ends on 2026-12-31. WordPress refuses to activate the plugin on older PHP (`Requires PHP`); on Joomla the installer now refuses to install or update it there.
- `darkmode:change` now fires once the new scheme is applied (after the cross-fade starts its update),
  so listeners always read a DOM in the new scheme.
- README: how to put the toggle in the header (the new setting, or a widget/module for other variants).
- **Element picker:** the Color Scheme Toggle element moved from "Basic" to its own **Yoolab** section, where
  all of our elements are grouped, with a blue icon (#4f5bf0) to tell it apart from YOOtheme's.
- **Author:** Lucas C.S. (https://github.com/lucascouts) in the WordPress plugin header and the
  Joomla manifest, which showed no author before.

## [0.8.0] - 2026-12-11

### Added

- Dark images: a **Dark Mode Image** field below the *Image* field of every builder element that has
  one. The dark image goes through YOOtheme's own image pipeline (resizing, `srcset`, WebP/AVIF
  sources) and replaces the main one while the dark scheme is active, before first paint and on
  every switch. Each element keeps its own dark image, even when several share the same main image.
  Off below YOOtheme Pro 5.0.53 (CVE-2026-102785).

### Changed

- The inline head script is printed without its comments and indentation.

## [0.7.1] - 2026-12-11

### Changed

- **Licence:** MIT instead of GPL-2.0-or-later, for the source and both packages. Releases up to
  0.7.0 keep their GPL-2.0-or-later grant. No code change.

## [0.7.0] - 2026-12-11

### Added

- Contrast check: *Check contrast* (WordPress settings page, Joomla plugin options, customizer panel)
  lists the text colours that are harder to read in the alternate scheme than in the main style,
  grouped by colour pair, lowest contrast first, with the CSS selectors that use them. It compares
  the two compiled sheets on the server, without a browser; contrast the main style already had is
  not reported. On three real styles it found every regression axe finds on the test page.

## [0.6.1] - 2026-12-11

### Fixed

- Automatic variant: text on dark translucent backgrounds (overlay "primary" on images, for example)
  was remapped while the background was kept, so it became unreadable (Fuse: 4.83:1 -> 1.24:1). Dark
  translucent colours are now kept only in shadows (`box-shadow`, `text-shadow`, `filter`); overlay
  backgrounds and translucent borders (dividers) are remapped with the text on them. Click
  *Generate again* to apply it.

## [0.6.0] - 2026-12-11

### Added

- Automatic variant: *Generate automatically* (customizer panel, WordPress settings page, Joomla
  plugin options) writes the opposite scheme from the saved main style, with no second style. Each
  colour keeps its WCAG contrast against the page background, on the opposite background, with its
  hue and chroma (OKLCH); colours inside inline SVG icons follow. A designed capture replaces it.

## [0.5.0] - 2026-12-11

### Added

- Capture from inside the customizer: *Settings → Dark Mode → Capture current style* takes the
  style being edited, compiled by YOOtheme's own Styler (LTR and RTL), without saving it as the site
  style. The capture is paired with the main style at once: no switch-back step, and lightweight
  mode is available straight away. Google Fonts are made local as YOOtheme does on save.

## [0.4.1] - 2026-12-11

### Fixed

- Fonts and images of the captured style were missing in the alternate scheme with the full sheet:
  YOOtheme's compiled sheet references them relatively (`url(../fonts/…)`), and the copy is served
  from another directory. Relative URLs are now rewritten against the theme's CSS URL at capture
  time. Re-capture to apply the fix to an existing capture. Found by a smoke test with a real style
  (Fuse → Fuse Dark Yellow).

## [0.4.0] - 2026-12-11

First release, for WordPress and Joomla (6.x) with YOOtheme Pro 5.0.

### Added

- Capture of a second YOOtheme style as the alternate colour scheme: the compiled stylesheet is
  copied, not recompiled. A dark main style gets a light mode the same way.
- Flash-free switching: both sheets are linked with `prefers-color-scheme` media queries, and a
  1.8 KB inline script applies the visitor's saved choice before the page body is parsed. Works
  without JavaScript, and with page caches and static export (no cookies, same HTML for everyone).
- "Color Scheme Toggle" builder element: an icon button (light → dark → auto) or three buttons
  (a radiogroup with arrow-key support), with editable labels. Its assets load only on pages that
  contain a toggle.
- YOOtheme's inverse logo is shown in the dark scheme of a light-base site.
- Lightweight mode (opt-in): serves only the colour changes, about 8–15 KB gzip instead of about
  45–50 KB. Inverse sections can differ slightly from the full sheet.
- Joomla: one capture per YOOtheme template style, from the plugin options page.
- JavaScript API: `window.darkmode.get/set/scheme`, the `darkmode:change` event, and the
  `html[data-color-scheme]` / `html[data-color-scheme-pref]` attributes.
- Uninstall removes the plugin's state and captured sheets.
