# e2e checks

The browser checks run with `playwright-cli run-code` against the local sandbox
(`../page-builder/sandbox`): WordPress on http://localhost:8080 and Joomla on http://localhost:8090.
The checks:
- headless, in their own session `darkmode-e2e`;
- scoped to this repository by `.playwright/`.

`run.sh` resets the plugin's state before the run. At the end it also removes the toggle test page, so
the shared sandbox is left clean.

```bash
# 0. Dev dependencies (axe-core, pinned in package-lock.json; .npmrc refuses releases < 7 days old).
npm ci

# 1. Build the plugin, copy it into the sandbox, and activate it.
bin/build.sh all 0.8.0
cid=$(docker compose -p yootheme-lab -f ../page-builder/sandbox/docker-compose.yml ps -q wordpress)
docker cp dist/wordpress/yoolab-dark-mode-for-yootheme-pro "$cid":/var/www/html/wp-content/plugins/yoolab-dark-mode-for-yootheme-pro
docker exec "$cid" chown -R www-data:www-data /var/www/html/wp-content/plugins/yoolab-dark-mode-for-yootheme-pro
docker compose -p yootheme-lab -f ../page-builder/sandbox/docker-compose.yml --profile tools \
  run --rm -T wp-cli wp plugin activate yoolab-dark-mode-for-yootheme-pro

# Joomla: copy dist/joomla/darkmode to plugins/system/darkmode, then
#   php cli/joomla.php extension:discover && php cli/joomla.php extension:discover:install --eid=<id>
# and enable it (the plugin order does not matter).

# 2. Run the checks. Fixtures are loaded by the script.
tests/e2e/run.sh [wordpress|joomla|all]
```

**A WordPress of its own (:8081):** when the shared sandbox on :8080 is busy, `compose.wp-alt.yml`
starts a second WordPress with separate volumes (project `darkmode-wp`) and `run.sh` targets it
through environment variables:

```bash
C=(docker compose -p darkmode-wp -f ../page-builder/sandbox/docker-compose.yml -f tests/e2e/compose.wp-alt.yml)
"${C[@]}" up -d wp-db wordpress
"${C[@]}" --profile tools run --rm -T wp-cli wp core install --url=http://localhost:8081 \
  --title="Dark Mode e2e" --admin_user=admin --admin_password=yootheme-local-123 \
  --admin_email=admin@example.test --skip-email
"${C[@]}" --profile tools run --rm -T wp-cli wp theme install /pkg/yootheme_wp.zip --force --activate
"${C[@]}" --profile tools run --rm -T wp-cli wp rewrite structure '/%postname%/' --hard
# copy dist/wordpress/yoolab-dark-mode-for-yootheme-pro into wp-content/plugins and activate it, then:
DARKMODE_E2E_WP_PROJECT=darkmode-wp DARKMODE_E2E_WP_URL=http://localhost:8081 \
  DARKMODE_E2E_WP_FILES=tests/e2e/compose.wp-alt.yml tests/e2e/run.sh wordpress
```

**Joomla 5.4 on PHP 8.3 (:8093):** the oldest Joomla and PHP the plugin supports.
`compose.joomla54.yml` runs `joomla:5.4.12-php8.3-apache` with separate volumes (project
`darkmode-j54`) and YOOtheme Pro 5.0.58:

```bash
C=(docker compose -p darkmode-j54 -f ../page-builder/sandbox/docker-compose.yml -f tests/e2e/compose.joomla54.yml)
"${C[@]}" up -d joomla-db joomla
docker exec -u www-data darkmode-j54-joomla-1 cp /pkg/yootheme_j.zip tmp/yootheme_j.zip
docker exec -u www-data darkmode-j54-joomla-1 php cli/joomla.php extension:install --path=tmp/yootheme_j.zip
# SQL, as page-builder/sandbox/setup.sh: make the YOOtheme style the default (home = 1) and give it a
# title; disable the plugins System - Joomla Statistics and System - Guided Tours (their banners cover the
# admin on a fresh site); copy templates/yootheme/css/theme.css to theme.<style id>.css (what YOOtheme
# serves until the style is first saved in the customizer).
# If the plugin install fails with 'Attempted to load class "YOOtheme"', delete
# administrator/cache/autoload_psr4.php and install again. Then enable the plugin, and:
DARKMODE_E2E_JOOMLA_PROJECT=darkmode-j54 DARKMODE_E2E_JOOMLA_URL=http://localhost:8093 \
  DARKMODE_E2E_JOOMLA_FILES=tests/e2e/compose.joomla54.yml tests/e2e/run.sh joomla
```

Unit tests on PHP 8.3: `bin/test-floor.sh` (it needs a PHP 8.3 binary and Composer; the CI job
"Unit tests on the PHP 8.3 floor" runs it).

`DARKMODE_E2E_HEADED=1` shows the browser window. On a freshly installed site the first run can time
out on the first login or the first customizer load; run it again.

## What runs

1. `fixtures.php reset`: no state, plus a test page `darkmode-e2e-toggle` holding both toggle variants.
2. `admin.e2e.js` (10 checks), which uses the real admin screen and captures the sandbox's current
   style:
   - before any capture, the toggle is not rendered;
   - empty state;
   - a POST without a nonce is refused;
   - capture, and the "still the captured one" warning;
   - the alternate link appears on the front end;
   - the captured copy of the sandbox's real sheet has no relative `url()` left, and one of its fonts
     loads (the copy is served from another directory than YOOtheme's);
   - remove, after which the front end is inert.
3. `fixtures.php synthetic`, which captures a small synthetic alternate sheet through `SheetStore`,
   so the active style of the shared sandbox is never changed.
4. `front.e2e.js` (30 checks), each in a fresh browser context:
   - auto with OS light and with OS dark;
   - live OS switch, and the `darkmode:change` detail;
   - an explicit choice overrides the OS and survives a reload;
   - no unstyled first paint: a saved "dark" on an OS in light mode, with the alternate sheet slowed
     down by 1.5 s, still paints only after that sheet has loaded;
   - an explicit choice ignores later OS changes;
   - **no flash**: the scheme and the active sheet are already set when the parser inserts `<body>`;
   - JavaScript disabled, with OS dark and with OS light: the media queries alone select the sheet;
   - blocked `localStorage`;
   - toggle assets load only on pages that contain a toggle;
   - icon button: aria-label follows the preference, clicks cycle light → dark → auto, one icon
     is visible at a time;
   - three buttons: stay in sync with the other toggle, aria-checked and roving tabindex, the
     owner's label, icon and label on one line whatever the stylesheet order, ArrowRight/ArrowLeft select and focus the option and wrap around, the choice
     survives a reload;
   - JavaScript disabled: the toggles stay hidden;
   - **axe-core** (WCAG 2.x A/AA) on both toggles, in light and in dark. In dark, `color-contrast`
     is off because the synthetic sheet only swaps a few colours;
   - inverse logo, in light, dark, and no JavaScript with OS dark. The test injects YOOtheme's
     header-logo markup instead of changing the sandbox's logo settings.
5. `builder.e2e.js` (8 checks), in the real YOOtheme customizer, in its own tab:
   - the customizer preview carries none of the scheme-switching head tags;
   - the element library lists "Color Scheme Toggle" with its icon;
   - "Add Element" inserts it (builder tree and live preview);
   - "Show labels" is disabled for the icon button and enabled for three buttons;
   - an edited label reaches the live preview before saving;
   - "Save Layout" persists, and the public page then renders one more toggle, as three buttons,
     with the edited label.
6. `fixtures lightweight` (the synthetic colours on top of the site's real main sheet, as a captured
   style is: a diff of a few-rule sheet never transfers less, and the plugin refuses it), then
   `lightweight.e2e.js` (12 checks), through the real settings page:
   - the first admin view pairs the capture with the main style: no false "saved again" warning;
   - "Use lightweight mode" is offered, and turns the mode on;
   - the front end links the diff (`data-mode="diff"`), which holds only changed colours, scoped to
     the alternate scheme;
   - auto with OS dark and OS light, explicit light over OS dark, the toggle: the base sheet stays on
     and only the diff switches;
   - JavaScript disabled, with OS dark and with OS light;
   - "Use the full sheet" links the full alternate sheet again.
7. `fixtures reset` again, then `customizer.e2e.js` (9 checks): capture from inside the customizer
   (v2), in its own tab, through the real UI:
   - in *Style*, another variant of the current style is picked (not saved);
   - *Settings* lists "Dark Mode"; its Capture button succeeds and names the picked style;
   - the tab is closed without saving;
   - the front end links the captured sheet for the dark scheme; the sheet has YOOtheme's header,
     local Google Fonts (no `@import` of fonts.googleapis.com) and no relative `url()`, and one of
     its fonts loads;
   - the main style on disk is byte-identical to before (nothing was saved);
   - the dark scheme renders the captured style (body colour differs from light);
   - the admin page shows the capture paired at once (no "still the captured one" warning);
   - the same route, replayed without the customizer's CSRF token, is refused and the capture stays.
8. `fixtures reset` again, then `generate.e2e.js` (11 checks): the automatic variant, with no
   second style:
   - the admin page offers "Generate automatically" before any capture, and shows a success message;
   - the front end links the generated sheet for the dark scheme;
   - in dark, the page background is dark (luminance < 0.05) and the body text keeps its contrast;
   - the main style on disk is byte-identical to before;
   - the admin page says "generated" and offers "Generate again";
   - in the customizer, *Settings → Dark Mode → Generate again* succeeds and shows the generated
     status; the sheet has about the main sheet's size and no relative `url()`;
   - the route, replayed without the customizer's CSRF token, is refused.
9. `fixtures lowcontrast` (the synthetic sheet plus `.uk-text-emphasis` and `.uk-text-muted` near
   black on its near-black page), then `contrast.e2e.js` (6 checks):
   - the admin page offers "Check contrast" and computes nothing until asked;
   - the report lists both pairs (`#151515` and `#202020` on `#101214`), with their selectors and
     the main style's ratio;
   - *Settings → Dark Mode → Check contrast* in the customizer gives the same total and pairs;
   - the check changes nothing (the alternate sheet is byte-identical);
   - the route, replayed without the customizer's CSRF token, is refused.
10. `fixtures darkimages` (the synthetic sheet, plus generated solid-colour images and, on the test
    page, an Image with a dark JPEG, an Image with the same light JPEG and a dark SVG, a Panel with a
    dark JPEG and an Image without a dark image), then `darkimages.e2e.js` (16 checks):
    - markup: each element carries its own dark image, resized by YOOtheme, with the dark WebP
      `srcset` on the `<source>`; next to a dark SVG the light `<source>`s get an empty dark `srcset`;
      the image without a dark image is untouched;
    - saved choice "dark" and auto + OS dark: the dark images are shown and loaded, the plain one
      stays; the light files of swapped (lazy) images are never downloaded;
    - auto + OS light: no dark file is downloaded; switching to dark and back swaps live;
    - builder: editing the Image element shows *Dark Mode Image* right after *Image*, with its value.
11. `fixtures header` (the synthetic sheet, plus the native header option set to *Navbar End* in
    *Layout → Header* and *Layout → Mobile*), then `header.e2e.js` (9 checks):
    - one toggle per header in the page; on desktop and at 390 px each sits in its header, laid out
      as a navbar item, visible, with Auto offered; clicks cycle light > dark > auto (mobile: switch);
    - with motion allowed, the switch runs through a view transition and `darkmode:change` fires
      with the DOM already switched.
    Every other fixture mode removes the header option again.

WordPress total: 110 checks.

Browser contexts in `front`, `lightweight`, `darkimages` and `header` use reduced motion, so a
switch applies synchronously and the checks can read the result right after a click.

### Joomla (120 checks)

- `joomla-fixtures.php`: plain PHP with prepared `mysqli` inside the container. It uses the site's
  default YOOtheme style and a test article holding both toggles.
- `admin-joomla.e2e.js` (9 checks):
  - before any capture, the toggle is not rendered;
  - the options page lists the style;
  - a POST to `com_ajax` without the form token is refused;
  - capture redirects back to the options page with a message;
  - the "still the captured one" warning;
  - the alternate link appears on the front end;
  - the captured copy has no relative `url()` left, and one of its fonts loads;
  - remove, after which the front end is inert.
- `front.e2e.js` (30 checks), `builder.e2e.js` (8 checks) and `lightweight.e2e.js` (12 checks): the
  same files as on WordPress, with the URLs, the template style and the extension id filled in by
  `run.sh`.
- `joomla-fixtures.php multistyle` adds a second YOOtheme style (a copy of the default one, with its
  own compiled sheet) and captures the synthetic colours on top of that sheet, for it only. Then `multistyle-joomla.e2e.js`
  (11 checks) renders each style with `?templateStyle=<id>` and checks, through the options page:
  - one row per style, each with its own status and buttons;
  - each style links only its own capture;
  - lightweight mode for one style builds its diff against that style's own base sheet;
  - capturing or removing for one style leaves the other one's state and files untouched.
  `cleanup` deletes the second style, its sheets and its captured files.
- `customizer.e2e.js` (9 checks), `generate.e2e.js` (11 checks), `contrast.e2e.js` (6 checks) and
  `darkimages.e2e.js` (16 checks): the same files as on WordPress, on the default template style (the
  contrast report is shown under the styles table; the test images go to `images/darkmode-e2e/`).
- `joomla-fixtures.php header` + `header.e2e.js` (9 checks): the same file as on WordPress; the option
  is written to the style's `config` param.

## Gaps

- **Dark images:** covered on the Image and Panel elements with local JPEG/SVG files. Other elements
  with an *Image* field, remote images, images bound to dynamic content and an image set to load
  immediately (where both versions may download) are not exercised.

- **Builder UI:** the element is inserted with "Add Element", not dragged from the library. Drag
  and drop goes through the same insert code in YOOtheme, but it is not exercised.
- **axe in dark:** `color-contrast` is skipped on the synthetic sheet. Real-style contrast is the
  site owner's palette, measured in `../../spike/`.
- **Visual fidelity on real styles:** this suite uses a synthetic sheet. Fidelity was measured in
  `../../spike/` with three real style pairs: 0.0 % pixel difference for the full-sheet swap.
- **RTL:** covered by the `SheetStore` unit tests only (capture, generate and the lightweight diff).
- **Contrast check precision:** the e2e checks two known pairs on a synthetic sheet. Recall against
  axe on real styles was measured in `../../spike/` (every axe regression found); whether each
  reported pair appears on a real page is not checked.
- **Generated colours:** the e2e checks the page background and body text only. The colour remap
  is checked by unit tests (byte-identical to the spike's JavaScript reference, contrast kept) and
  was measured with axe on three real styles in `../../spike/`.
- **Customizer capture with a style compiler rename:** if a YOOtheme update renames its internal
  Styler store, the panel shows an error and points to the admin page. That branch is not run.
- **Real styles:** most of the suite uses the synthetic sheet; `customizer.e2e.js` captures a real
  style variant. A manual smoke test on 2026-12-11 captured Fuse
  Dark Yellow over Fuse on WordPress through the customizer. Full sheet vs lightweight: 0.00 % pixel
  difference on the home page and a post. It found the relative-URL bug fixed in 0.4.1. The same
  test on Joomla (style 13) gave 0.00 % too, at 51.8 KB vs 14.6 KB gzip, with fonts loading.
  An inverse-section page (Default, Muted, Primary, Secondary) gave 0.26 %, all in the Secondary
  section: in lightweight mode its text, links and primary button stay white instead of the dark
  style's accent. This is the documented lightweight limit; see the spec.
- **Firefox** and **Safari**: only Chromium runs here.
- **"No flash":** it is checked through the DOM state at `<body>` insertion, not through paint timing.
