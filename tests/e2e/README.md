# e2e checks

The browser checks run with `playwright-cli run-code` against the local sandbox
(`../page-builder/sandbox`): WordPress on http://localhost:8080 and Joomla on http://localhost:8090.
The checks:
- headless, in their own session `darkmode-e2e`;
- scoped to this repository by `.playwright/`.

`run.sh` resets the plugin's state before the run. At the end it also removes the toggle test page, so
the shared sandbox is left clean.

```bash
# 1. Build the plugin, copy it into the sandbox, and activate it.
bin/build.sh all 0.3.0-dev
cid=$(docker compose -p yootheme-lab -f ../page-builder/sandbox/docker-compose.yml ps -q wordpress)
docker cp dist/wordpress/darkmode "$cid":/var/www/html/wp-content/plugins/darkmode
docker exec "$cid" chown -R www-data:www-data /var/www/html/wp-content/plugins/darkmode
docker compose -p yootheme-lab -f ../page-builder/sandbox/docker-compose.yml --profile tools \
  run --rm -T wp-cli wp plugin activate darkmode

# Joomla: copy dist/joomla/darkmode to plugins/system/darkmode, then
#   php cli/joomla.php extension:discover && php cli/joomla.php extension:discover:install --eid=<id>
# enable it, and order it after "System - YOOtheme".

# 2. Run the checks. Fixtures are loaded by the script.
tests/e2e/run.sh [wordpress|joomla|all]
```

## What runs

1. `fixtures.php reset`: no state, plus a test page `darkmode-e2e-toggle` holding both toggle variants.
2. `admin.e2e.js` (9 checks), which uses the real admin screen and captures the sandbox's current
   style:
   - before any capture, the toggle is not rendered;
   - empty state;
   - a POST without a nonce is refused;
   - capture, and the "still the captured one" warning;
   - the alternate link appears on the front end;
   - remove, after which the front end is inert.
3. `fixtures.php synthetic`, which captures a small synthetic alternate sheet through `SheetStore`,
   so the active style of the shared sandbox is never changed.
4. `front.e2e.js` (26 checks), each in a fresh browser context:
   - auto with OS light and with OS dark;
   - live OS switch, and the `darkmode:change` detail;
   - an explicit choice overrides the OS and survives a reload;
   - an explicit choice ignores later OS changes;
   - **no flash**: the scheme and the active sheet are already set when the parser inserts `<body>`;
   - JavaScript disabled, with OS dark and with OS light: the media queries alone select the sheet;
   - blocked `localStorage`;
   - toggle assets load only on pages that contain a toggle;
   - icon button: aria-label follows the preference, clicks cycle light → dark → auto, one icon
     is visible at a time;
   - three buttons: stay in sync with the other toggle, aria-checked and roving tabindex, the
     owner's label, ArrowRight/ArrowLeft select and focus the option and wrap around, the choice
     survives a reload;
   - JavaScript disabled: the toggles stay hidden;
   - inverse logo, in light, dark, and no JavaScript with OS dark. The test injects YOOtheme's
     header-logo markup instead of changing the sandbox's logo settings.

### Joomla (34 checks)

- `joomla-fixtures.php`: plain PHP with prepared `mysqli` inside the container. It uses the site's
  default YOOtheme style and a test article holding both toggles.
- `admin-joomla.e2e.js` (8 checks):
  - before any capture, the toggle is not rendered;
  - the options page lists the style;
  - a POST to `com_ajax` without the form token is refused;
  - capture redirects back to the options page with a message;
  - the "still the captured one" warning;
  - the alternate link appears on the front end;
  - remove, after which the front end is inert.
- `front.e2e.js` (26 checks): the same file as on WordPress, with the URLs filled in by `run.sh`.

## Gaps

- **Builder UI:** a manual probe confirmed that the element is registered in the customizer data
  (title, group, icon). Dragging it into a layout and editing its fields were not automated.
- **axe:** no axe-core run, because it is not installed here. Roles, labels, focus and the keyboard
  are checked above.
- **Customizer preview:** the listener skips the customizer (`app.isCustomizer`), but no test checks it.
- **Visual fidelity on real styles:** this suite uses a synthetic sheet. Fidelity was measured in
  `../../spike/` with three real style pairs: 0.0 % pixel difference for the full-sheet swap.
- **RTL:** covered by the `SheetStore` unit tests only.
- **Firefox** and **Safari**: only Chromium runs here.
- **Joomla, several YOOtheme styles:** the sandbox has one style (id 13). The per-style state is
  exercised only for that id.
- **Joomla builder UI:** not probed. The element uses the same core registration as on WordPress.
- **"No flash":** it is checked through the DOM state at `<body>` insertion, not through paint timing.
