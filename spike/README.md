# Dark mode feasibility spike

Question: can a dark style designed in YOOtheme's customizer be applied on top of the light style,
faithfully and cheaply? Results and recommendation: `docs/research/2026-12-11-dark-mode.md`
("Spike results").

## Files

- `compile.mjs` — compiles a YOOtheme style offline, using YOOtheme's own browser worker
  (`assets/admin/js/worker.js`) under Node.
  `node compile.mjs <yootheme-dir> <theme-id> <internal-style> <out.css>`
- `diff.mjs` — keeps the colour declarations that differ between two compiled styles and scopes
  them under `html[data-color-scheme="dark"]`.
  `node diff.mjs <light.css> <dark.css> <out.css> [<report.json>]`
- `fixture.html` — a page of UIkit components; placeholders `__BASE_CSS__`, `__SCHEME__`, `<!--DIFF-->`.
- `compare.py` — pixel diff and heat map (rejects blank captures).
  `python3 -I compare.py <expected.png> <actual.png> <heatmap.png>`
- `out/` — generated (gitignored): CSS, pages, captures.

## Rerun

1. Compile each style of a pair, for example `gt`: `light-blue` and `dark-blue`.
2. Run `diff.mjs` on the pair.
3. Build three pages from `fixture.html`:
   - `ref`: the dark CSS;
   - `synth`: the light CSS + the diff, with `data-color-scheme="dark"`;
   - `light`: the light CSS.
4. Serve `out/` with `python3 -I -m http.server 8471 --bind 127.0.0.1`. playwright-cli blocks
   `file:` URLs.
5. Take full-page captures at 1280 px wide with playwright-cli, run from this directory, which
   holds `.playwright/`.
6. Run `compare.py` on `ref` against `synth`.

`out/gt-swap.html` tests the alternative: both full stylesheets are linked, and an inline head
script picks the active one by setting the `media` attribute.
