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
- `contrast/` — static contrast report spike (2026-12-11), see "Contrast report" below:
  `report.mjs` (pairs text and background colours of a compiled sheet; `regressions(main, alt)`),
  `axe-pairs.js` (axe colour pairs per fixture page, playwright-cli), `validate.mjs`,
  `validate-regressions.mjs`.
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

## Contrast report (2026-12-11)

Question: can the plugin tell the site owner, on the server and without a browser, which text in the
alternate scheme becomes hard to read?

`contrast/report.mjs` reads a compiled sheet and pairs each text colour with the background it most
likely sits on:

- the rule's own background (buttons, badges, labels), composited over the surface behind it;
- else the nearest selector compound with a known background (`.uk-card-primary.uk-card-body` sits on
  `.uk-card-primary`; `:where()`/`:is()` unwrapped);
- else the page background, unless the selector depends on an inverse context (`.uk-light`,
  overlays) whose background is not in the sheet;
- inheritance: inside each container surface (section, card, tile, navbar, dropdown, offcanvas,
  striped table rows…), every global text colour the surface does not redefine.

It skips interaction states, print media, icons, SVG fills, form controls and lightbox captions. The
minimum is 4.5:1, or 3:1 for headings.

Validation against axe `color-contrast` on `fixture.html` (Dennis Miller is axe "incomplete", so it is
left out):

| Sheet | axe colour pairs found | static failing colour pairs |
|---|---|---|
| Gravity Tower light / designer dark / generated | 5/5 · 7/7 · 5/5 | 43 · 40 · 45 |
| Kojiro light / designer dark / generated | 8/8 · 10/10 · 8/8 | 66 · 38 · 68 |
| Fuse light / generated | 3/3 · 3/3 | 39 · 42 |

Absolute reports are too noisy for a site owner: most failing pairs are the theme's own design (for
example, muted links on primary sections at 2.3:1), and many are for components the site may not use.

**Relative mode** (`regressions(main, alt)`) reports only the pairs below the minimum in the
alternate sheet that pass in the main one (or do not exist there), or that lose more than 0.5 of
ratio. Checked against the elements axe flags with the alternate sheet but not with the main one:

| Alternate | axe regressions found | reported colour pairs |
|---|---|---|
| Gravity Tower designer dark | 6/6 | 32 |
| Gravity Tower generated | 0/0 | 3 (1 after the 0.6.1 fix) |
| Kojiro designer dark | 9/9 | 30 |
| Kojiro generated | 0/0 | 4 |
| Fuse generated | 0/0 | 6 (3 after the 0.6.1 fix) |

Speed: about 50 ms for two 320 KB sheets in Node.

Result: **relative mode is the candidate.** It finds every regression axe finds on the fixture, and
for generated sheets it stays short. It also found a real defect of the 0.6.0 generator that the
fixture does not show: `.uk-overlay-primary` keeps its dark translucent background (dark translucent
colours are kept as shadows), but the white text on it is remapped to `#121212`, so overlay text
becomes unreadable (Fuse: 4.83:1 -> 1.24:1). Fixed in 0.6.1.

Not covered: precision (whether each reported pair is on a real page); backgrounds given by images,
gradients or `var()`; colours set inline by the builder; nested inverse contexts.
