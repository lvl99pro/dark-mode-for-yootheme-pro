// Approach A: derive a dark sheet from a compiled light sheet by remapping every colour in
// declaration values (selectors, at-rule preludes and url() are left alone).
//
// Usage: node transform.mjs <policy> <light.css> <out.css> [<report.json>]
//   policies: invert | hybrid | contrast

import { readFileSync, writeFileSync } from 'node:fs';
import { parse, format, toOklch, fromOklch, luminance } from './colors.mjs';

const LO = 0.18; // OKLCH lightness of the darkest surface (white maps here)
const HI = 0.93; // lightness of the lightest text (black maps here)
const flip = (L) => LO + (HI - LO) * (1 - L);

export const POLICIES = {
  // Every colour: lightness inverted into [LO, HI]; hue and chroma kept. Dark translucent
  // colours (shadows, overlays on images) are kept.
  invert([L, C, H, a], rgba, shadow) {
    if (shadow && a < 1 && L < 0.35) return null;
    return [flip(L), C, H, a];
  },
  // Neutrals and pale tints inverted; saturated accents kept, only lifted to stay legible on
  // the dark surface.
  hybrid([L, C, H, a], rgba, shadow) {
    if (shadow && a < 1 && L < 0.35) return null;
    if (C < 0.04 || L > 0.8) return [flip(L), Math.min(C, 0.06), H, a];
    return [Math.max(L, 0.68), C, H, a];
  },
};

const DARK_BG_Y = luminance(fromOklch([LO, 0, 0, 1]));

/** OKLCH colour with hue and chroma (gamut-reduced) of $lch and WCAG luminance $y, by bisection on L. */
function withLuminance([, C, H, a], y) {
  let lo = 0, hi = 1;
  for (let i = 0; i < 30; i++) {
    const mid = (lo + hi) / 2;
    if (luminance(fromOklch([mid, C, H, 1])) < y) lo = mid; else hi = mid;
  }
  return [(lo + hi) / 2, C, H, a];
}

/**
 * Contrast-preserving: each colour keeps its WCAG contrast ratio against the source page
 * background, now measured against the target surface, on the opposite side (dark text on a light
 * page becomes light text on a dark one, and the reverse). Hue and chroma kept; dark translucent
 * colours (shadows) kept.
 */
export function contrastPolicy(sourceBgY, targetBgY) {
  const sourceLight = sourceBgY > targetBgY;
  return (lch, rgba, shadow) => {
    const [L, , , a] = lch;
    if (shadow && a < 1 && L < 0.35) return null;
    const y = luminance(rgba);
    const ratio = (Math.max(y, sourceBgY) + 0.05) / (Math.min(y, sourceBgY) + 0.05);
    // Contrast side: darker than a light page, or lighter than a dark one. It flips on the target.
    const contrastSide = sourceLight ? y <= sourceBgY : y >= sourceBgY;
    const lighter = contrastSide === sourceLight;
    const target = lighter ? Math.min(1, ratio * (targetBgY + 0.05) - 0.05) : Math.max(0, (targetBgY + 0.05) / ratio - 0.05);
    return withLuminance(lch, target);
  };
}

/** Target surface: OKLCH L 0.18 grey for a dark scheme, white for a light one. */
export const surface = (dark) => (dark ? DARK_BG_Y : 1);

// Shadows keep their dark translucent colours: a shadow stays a shadow on a dark page.
const SHADOW = /^(?:-webkit-)?(?:box-shadow|text-shadow|filter)$/;
const COLOR = /#[0-9a-fA-F]{3,8}\b|rgba?\([^)]*\)|hsla?\([^)]*\)|\b(?:white|black)\b/g;

export function transform(css, policy) {
  const stats = { colors: 0, changed: 0, kept: 0 };
  const map = (token, shadow = false) => {
    const rgba = parse(token);
    if (!rgba) return token;
    stats.colors++;
    const out = policy(toOklch(rgba), rgba, shadow);
    if (!out) {
      stats.kept++;
      return token;
    }
    stats.changed++;
    return format(fromOklch(out));
  };
  // url(...) is masked before declarations are split: data URIs contain ';' (";charset=UTF-8").
  // Inline SVG icons carry their colours URL-encoded (%23rrggbb): those are remapped; other URLs untouched.
  const svgColours = (u) => u.replace(/(%23|#)([0-9a-fA-F]{6}|[0-9a-fA-F]{3})(?![0-9a-fA-F])/g, (_, pre, hex) => pre + map('#' + hex).slice(1));
  const values = (block) => {
    const urls = [];
    const masked = block.replace(/url\((?:"[^"]*"|'[^']*'|[^)]*)\)/g, (u) => `\u0000${urls.push(/data:image\/svg\+xml/i.test(u) ? svgColours(u) : u) - 1}\u0000`);
    return masked
      .replace(/([;\s]*)([a-zA-Z-]+)(\s*:)([^;]*)/g, (all, pre, prop, colon, value) =>
        prop.startsWith('--') || /^(src|font-family|content|(-webkit-)?mask(-.*)?)$/.test(prop) ? all : pre + prop + colon + value.replace(COLOR, (c) => map(c, SHADOW.test(prop))))
      .replace(/\u0000(\d+)\u0000/g, (_, i) => urls[i]);
  };

  // Text before '{' is a prelude (selector or at-rule); text before '}' holds declarations.
  let out = '', buf = '';
  for (const ch of css) {
    if (ch === '{') { out += buf + ch; buf = ''; }
    else if (ch === '}') { out += values(buf) + ch; buf = ''; }
    else buf += ch;
  }
  return { css: out + buf, stats };
}

/** The light page background: first `html { … background: … }` colour, else white. */
export function pageBackground(css) {
  const flat = css.replace(/\/\*[\s\S]*?\*\//g, '').replace(/\s+/g, ' ');
  for (const m of flat.matchAll(/(?:^|})\s*html\s*\{([^}]*)\}/g)) {
    const bg = m[1].match(/background(?:-color)?\s*:\s*([^;]+)/);
    const rgba = bg && parse(bg[1].trim());
    if (rgba) return rgba;
  }
  return [255, 255, 255, 1];
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const [policyName, inFile, outFile, reportFile] = process.argv.slice(2);
  const source = inFile ? readFileSync(inFile, 'utf8') : '';
  const bgY = luminance(pageBackground(source));
  const policy = policyName === 'contrast' ? contrastPolicy(bgY, surface(bgY > 0.18)) : POLICIES[policyName];
  if (!policy || !inFile || !outFile) {
    console.error('usage: node transform.mjs <invert|hybrid|contrast> <light.css> <out.css> [<report.json>]');
    process.exit(2);
  }
  const { css, stats } = transform(source, policy);
  writeFileSync(outFile, css);
  if (reportFile) writeFileSync(reportFile, JSON.stringify(stats, null, 1));
  console.log(`event=transformed policy=${policyName} in=${inFile} out=${outFile} colors=${stats.colors} changed=${stats.changed} kept=${stats.kept}`);
}
