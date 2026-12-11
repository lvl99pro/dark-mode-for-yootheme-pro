// Static contrast report of a compiled YOOtheme sheet, without a browser.
//
// Pairs every text colour with the background it most likely sits on:
//   - the rule sets both `color` and an opaque background (buttons, badges, labels);
//   - else the nearest compound of the selector (subject first, then ancestors) whose own rule
//     sets a background (cards, sections, navbar…);
//   - else the page background (`html`), unless the selector depends on an inverse context
//     (`.uk-light`, `.uk-dark`, overlays) whose background is not in the sheet.
// Surfaces that set a background but no text colour are paired with the base text colour.
// Interaction states (:hover, :focus…), print media and generated content are skipped, and so is
// text whose own rule paints a background the sheet cannot tell (gradient, image, var()).
//
// Usage: node report.mjs <sheet.css> [--json]

import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { parse, contrast, luminance } from '../auto/colors.mjs';

const COLOR = /#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?)\([^)]*\)|\b(?:white|black|transparent)\b/i;
// Not text, or text over an image: SVG fills, icons, list markers, form controls, lightbox captions.
const SKIP = /\.uk-svg-|\.uk-icon(?:-link|-button)?\b|::marker|\bsvg\b|\boption\b|\.uk-(?:checkbox|radio|range|lightbox)\b/;
const STATE = /:(?:hover|focus|focus-visible|focus-within|active|disabled|checked|indeterminate|invalid|visited|target)\b|::(?:placeholder|selection|-webkit-|-moz-)|::?(?:before|after)\b/;
const INVERSE = /\.uk-(?:light|dark)\b|\.uk-overlay|\.uk-inverse|\[class\*=/;
const HEADING = /(?:^|[\s>+~,])(?:h[1-6]|\.uk-h[1-6]|\.uk-heading-[\w-]+|\.uk-article-title|\.uk-logo)\b/;

/** Rules with their media context: [{ selectors: string[], decls: Map, media: string }]. */
export function rules(css) {
  const out = [];
  const src = css.replace(/\/\*[\s\S]*?\*\//g, '').replace(/url\([^)]*\)/g, 'url()');
  const stack = [];
  let buf = '';
  for (const ch of src) {
    if (ch === '{') {
      stack.push(buf.trim());
      buf = '';
    } else if (ch === '}') {
      const prelude = stack.pop() ?? '';
      if (buf.trim() && !prelude.startsWith('@')) {
        const ctx = stack.filter((p) => p.startsWith('@'));
        if (!ctx.some((p) => /^@(?:keyframes|-webkit-keyframes|font-face|page|media\s+print)/.test(p))) {
          const decls = new Map();
          for (const d of buf.split(';')) {
            const i = d.indexOf(':');
            if (i > 0) decls.set(d.slice(0, i).trim().toLowerCase(), d.slice(i + 1).replace(/!important/, '').trim());
          }
          out.push({ selectors: splitTop(prelude), decls, media: ctx.join(' ') });
        }
      }
      buf = '';
    } else {
      buf += ch;
    }
  }
  return out;
}

function splitTop(list) {
  const parts = [];
  let depth = 0, cur = '';
  for (const ch of list) {
    if (ch === '(') depth++;
    if (ch === ')') depth--;
    if (ch === ',' && depth === 0) { parts.push(cur.trim()); cur = ''; } else cur += ch;
  }
  if (cur.trim()) parts.push(cur.trim());
  return parts;
}

/** Opaque-or-translucent colour of a `color`/`background(-color)` value; null for images, gradients, var(). */
function colourOf(value) {
  if (!value || /gradient|url\(|var\(|inherit|initial|currentcolor/i.test(value)) return null;
  const m = value.match(COLOR);
  if (!m) return null;
  const c = parse(m[0]);
  return c && c.every((n) => Number.isFinite(n)) ? c : null;
}

/** The rule paints its own background with something that is not a plain colour (gradient, image, var()). */
const unknownBg = (decls) => [decls.get('background'), decls.get('background-color'), decls.get('background-image')].some((v) => v && /gradient|url\(|var\(/i.test(v));

const over = ([r, g, b, a], [R, G, B]) => [r * a + R * (1 - a), g * a + G * (1 - a), b * a + B * (1 - a), 1];
const hex = (c) => '#' + c.slice(0, 3).map((n) => Math.round(n).toString(16).padStart(2, '0')).join('');

/** ":where(.a:not(.b)) > *" -> ".a:not(.b) > *" (one level of :where/:is, nested parentheses kept). */
function unwrap(selector) {
  let out = selector;
  for (let i; (i = out.search(/:(?:where|is)\(/)) >= 0;) {
    const open = out.indexOf('(', i);
    let depth = 0, j = open;
    for (; j < out.length; j++) {
      if (out[j] === '(') depth++;
      if (out[j] === ')' && --depth === 0) break;
    }
    out = out.slice(0, i) + out.slice(open + 1, j) + out.slice(j + 1);
  }
  return out;
}

/** Compounds of a selector, subject first, pseudo-classes stripped: ".a .b > .c:not(.d)" -> [".c", ".b", ".a"]. */
function compounds(selector) {
  return unwrap(selector)
    .replace(/:not\([^)]*\)|::?[\w-]+(?:\([^)]*\))?/g, '')
    .split(/\s*[\s>+~]\s*/)
    .filter(Boolean)
    .reverse();
}

export function report(css) {
  const all = rules(css);
  const plain = all.filter((r) => !r.media);
  const decl = (sel, prop) => {
    for (let i = plain.length - 1; i >= 0; i--) {
      if (plain[i].selectors.includes(sel) && plain[i].decls.has(prop)) return plain[i].decls.get(prop);
    }
    return null;
  };
  const white = [255, 255, 255, 1];
  const pageBg = colourOf(decl('html', 'background') ?? decl('html', 'background-color')) ?? white;
  const baseText = over(colourOf(decl('html', 'color')) ?? [0, 0, 0, 1], pageBg);

  // Backgrounds of simple compounds (".uk-card-primary", ".uk-navbar-container:not(…)" -> stripped).
  const surfaces = new Map();
  for (const r of plain) {
    const bg = colourOf(r.decls.get('background-color') ?? r.decls.get('background'));
    if (!bg || bg[3] === 0) continue;
    for (const s of r.selectors) {
      const c = compounds(s);
      if (c.length === 1 && !STATE.test(s)) surfaces.set(c[0], over(bg, pageBg));
    }
  }

  // A compound sits on a surface when it holds all of the surface's classes/tags
  // (".uk-card-primary.uk-card-body" is on ".uk-card-primary"); the most specific one wins.
  const parts = (x) => x.match(/[.#]?[\w-]+|\[[^\]]*\]/g) ?? [];
  const known = [...surfaces.keys()].map((k) => [k, parts(k)]).sort((a, b) => b[1].length - a[1].length);
  const surfaceOf = (chain) => {
    for (const c of chain) {
      const have = new Set(parts(c));
      const hit = known.find(([, need]) => need.every((n) => have.has(n)));
      if (hit) return hit[0];
    }
    return null;
  };

  const pairs = [];
  const seen = new Set();
  const add = (selector, fg, bg, source) => {
    const ratio = contrast(over(fg, bg), bg);
    const min = HEADING.test(selector) ? 3 : 4.5;
    const key = `${selector}|${hex(over(fg, bg))}|${hex(bg)}`;
    if (seen.has(key)) return;
    seen.add(key);
    pairs.push({ selector, fg: hex(over(fg, bg)), bg: hex(bg), ratio: Math.round(ratio * 100) / 100, min, pass: ratio >= min, source });
  };

  for (const r of all) {
    const fg = colourOf(r.decls.get('color'));
    const ownBg = colourOf(r.decls.get('background-color') ?? r.decls.get('background'));
    if (unknownBg(r.decls)) continue;
    for (const s of r.selectors) {
      if (STATE.test(s) || SKIP.test(s)) continue;
      if (fg && ownBg && ownBg[3] > 0) {
        // A translucent background shows the surface behind it: the context's, else the page's.
        const ctx = surfaceOf(compounds(s).slice(1));
        if (ownBg[3] < 1 && !ctx && INVERSE.test(s)) continue;
        add(s, fg, over(ownBg, ctx ? surfaces.get(ctx) : pageBg), ctx ? `rule on ${ctx}` : 'rule');
        continue;
      }
      if (fg) {
        const ctx = surfaceOf(compounds(s));
        if (ctx) add(s, fg, surfaces.get(ctx), `on ${ctx}`);
        else if (!INVERSE.test(s) && !/\bhtml\b/.test(s)) add(s, fg, pageBg, 'on page');
        continue;
      }
    }
  }

  // Inheritance: inside a container surface, every global text colour the surface does not
  // redefine (links, headings, muted text, table cells…) sits on the surface's background.
  const CONTAINER = /\.uk-(?:section|card|tile|navbar-container|dropdown|navbar-dropdown|modal-dialog|offcanvas-bar|background|table-striped|table-hover|overlay-default)\b/;
  const roles = new Map([['html', baseText]]);
  const scoped = new Map();
  for (const r of plain) {
    const fg = colourOf(r.decls.get('color'));
    const bg = colourOf(r.decls.get('background-color') ?? r.decls.get('background'));
    if (!fg || (bg && bg[3] > 0) || unknownBg(r.decls)) continue;
    for (const s of r.selectors) {
      if (STATE.test(s) || SKIP.test(s)) continue;
      const chain = compounds(s);
      if (!chain.length) continue;
      const ctx = surfaceOf(chain);
      if (ctx) (scoped.get(ctx) ?? scoped.set(ctx, new Set()).get(ctx)).add(chain[0]);
      else if (!INVERSE.test(s) && !/^(?:html|body|\*)$/.test(chain[0])) roles.set(chain[0], fg);
    }
  }
  const containers = [];
  for (const r of plain) {
    const bg = colourOf(r.decls.get('background-color') ?? r.decls.get('background'));
    if (!bg || bg[3] === 0 || r.decls.has('color')) continue;
    for (const s of r.selectors) {
      if (CONTAINER.test(compounds(s)[0] ?? '') && !INVERSE.test(s) && !/:(?:hover|focus|active)/.test(s)) {
        const ctx = surfaceOf(compounds(s).slice(1));
        containers.push([s, over(bg, ctx ? surfaces.get(ctx) : pageBg), surfaceOf(compounds(s))]);
      }
    }
  }
  for (const [s, bg, key] of containers) {
    const own = scoped.get(key) ?? new Set();
    const text = own.has(key) ? null : roles.get('html');
    if (text) add(`${s} (text)`, text, bg, 'inherits');
    for (const [role, fg] of roles) {
      if (role === 'html' || own.has(role) || own.has(key)) continue;
      add(`${s} ${role}`, fg, bg, 'inherits');
    }
  }

  return { pageBg: hex(pageBg), baseText: hex(baseText), dark: luminance(pageBg) <= 0.18, pairs };
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const r = report(readFileSync(process.argv[2], 'utf8'));
  const fail = r.pairs.filter((p) => !p.pass).sort((a, b) => a.ratio - b.ratio);
  if (process.argv.includes('--json')) {
    console.log(JSON.stringify({ ...r, failing: fail.length }));
  } else {
    console.log(`page ${r.pageBg} text ${r.baseText} · ${r.pairs.length} pairs, ${fail.length} below minimum`);
    for (const p of fail.slice(0, 25)) console.log(`${p.ratio.toFixed(2)} < ${p.min}  ${p.fg} on ${p.bg}  ${p.selector}  (${p.source})`);
  }
}

/**
 * What the alternate scheme makes worse than the main style: pairs below the minimum in the
 * alternate sheet that pass in the main one (or do not exist there), or lose more than 0.5 of ratio.
 * Contrast the site already had in its main style is not reported.
 */
export function regressions(mainCss, altCss) {
  const main = new Map(report(mainCss).pairs.map((p) => [p.selector, p]));
  const out = [];
  for (const p of report(altCss).pairs) {
    if (p.pass) continue;
    const m = main.get(p.selector);
    if (!m || m.pass) out.push({ ...p, main: m?.ratio ?? null, kind: 'new' });
    else if (p.ratio < m.ratio - 0.5) out.push({ ...p, main: m.ratio, kind: 'worse' });
  }
  return out.sort((a, b) => a.ratio - b.ratio);
}
