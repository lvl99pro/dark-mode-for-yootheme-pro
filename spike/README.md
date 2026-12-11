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
- `auto/` — automatic dark variant spike (2026-12-11), see "Automatic variant" below:
  `colors.mjs` (sRGB/OKLCH/WCAG maths), `transform.mjs` (remaps colours in a compiled sheet),
  `globals.mjs` (Less-variable approach), `measure.js` (axe colour-contrast + captures, playwright-cli).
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

## Automatic variant (2026-12-11)

Question: can a usable dark variant be generated from the light style alone, with no designer?

Approaches, on three real light styles (Gravity Tower Light Blue, Dennis Miller White Green, Kojiro
White Red) and the sandbox's Fuse, compared with the designer's own dark variant on `fixture.html`:

- **A, remap the compiled CSS** (`transform.mjs`): every colour in declaration values, including the
  URL-encoded colours of inline SVG icons (select arrows, checkboxes), selectors and other URLs left
  alone. Policies:
  - `invert`: OKLCH lightness flipped linearly. Text comes out washed (a 13:1 grey becomes ~6:1).
  - `hybrid`: neutrals flipped, accents only lifted.
  - `contrast`: each colour keeps its WCAG contrast ratio against the page background, now against a
    dark surface (OKLCH L 0.18); hue and chroma kept, found by bisection on L.
- **B, override the global Less variables** (`globals.mjs` + `LESS_VARS` in `compile.mjs`): rejected.
  Component colours set in the style's own variables do not follow; worst contrast 1.01 (invisible).

axe `color-contrast` failures (lower is better; Dennis Miller is "incomplete" for every variant):

| Style | light | designer dark | A invert | A hybrid | A contrast | B invert | B hybrid |
|---|---|---|---|---|---|---|---|
| Gravity Tower | 8 | 10 | 19 | 9 | 8 | 26 | 17 |
| Kojiro | 17 | 14 | 23 | 7 | 17 | 31 | 21 |
| Fuse (real sheet) | 8 | — | — | — | 8 | — | — |

Result: **A `contrast` is the candidate.** By construction it keeps the light style's own contrast
(same failures as light), and visually it is the closest to the designers' variants (white headings,
accents keep their strength). It cannot invent a new accent (Dennis Miller's designer swaps olive for
lime). Size is unchanged (Gravity Tower 54.2 KB gzip both).

Found on the way: real YOOtheme sheets inline 18 SVG icons with URL-encoded colours (`%23303033`); the
offline compile links them as files instead, so only the real sheet showed it. Data URIs also contain
`;`, so `url()` is masked before declarations are split.

Not covered: real pages beyond the fixture (images, backgrounds, gradients with stops, box-shadow
colours other than dark translucent ones), Firefox/Safari, and a PHP port (the plugin is PHP).

Fixed in 0.6.1: dark translucent colours were kept everywhere, so `.uk-overlay-primary` kept its dark
background while its white text was remapped to near black (Fuse: 4.83:1 -> 1.24:1). They are now
kept only in `box-shadow`, `text-shadow` and `filter`. Found by the contrast report spike; axe
results on the fixture are unchanged (8 / 17 / 8).
