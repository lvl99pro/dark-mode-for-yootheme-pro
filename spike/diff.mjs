// Diffs two compiled YOOtheme styles (light vs dark) and emits a dark override stylesheet
// that only carries colour-related declarations, scoped to html[data-color-scheme="dark"].
//
// Usage: node diff.mjs <light.css> <dark.css> <out-dark.css> [<report.json>]
//
// The parser targets Less' formatted output (one declaration per line, nested at-rules).
// It is a spike: no comments inside values, no nested braces inside strings.

import { readFileSync, writeFileSync } from 'node:fs';

const [lightFile, darkFile, outFile, reportFile] = process.argv.slice(2);
if (!lightFile || !darkFile || !outFile) {
  console.error('usage: node diff.mjs <light.css> <dark.css> <out.css> [<report.json>]');
  process.exit(2);
}

const SCOPE = 'html[data-color-scheme="dark"]';

const COLOUR_PROPS = new Set([
  'color', 'background', 'background-color', 'background-image', 'border-color',
  'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color',
  'border', 'border-top', 'border-right', 'border-bottom', 'border-left',
  'box-shadow', 'text-shadow', 'outline-color', 'outline', 'fill', 'stroke',
  'text-decoration-color', 'caret-color', 'column-rule-color', 'accent-color',
  '-webkit-text-fill-color', '-webkit-text-stroke-color', '--uk-inverse',
]);

// Contexts whose content is not selector rules: copy only if they differ entirely.
// Split on a separator only at top level: not inside (), [] or quotes.
// A naive split breaks `:not(a, b)` and `url(data:...;base64,...)`.
const splitTop = (text, sep) => {
  const parts = [];
  let depth = 0, quote = null, start = 0;
  for (let k = 0; k < text.length; k++) {
    const ch = text[k];
    if (quote) { if (ch === '\\') k++; else if (ch === quote) quote = null; continue; }
    if (ch === '"' || ch === "'") quote = ch;
    else if (ch === '(' || ch === '[') depth++;
    else if (ch === ')' || ch === ']') depth--;
    else if (ch === sep && depth === 0) { parts.push(text.slice(start, k)); start = k + 1; }
  }
  parts.push(text.slice(start));
  return parts;
};

const OPAQUE_AT = /^@(keyframes|-webkit-keyframes|font-face|charset|import)/;

/** @returns {Map<string, string>} key "ctx\u0001selector\u0001prop" -> value */
function parse(css) {
  const out = new Map();
  css = css.replace(/\/\*[\s\S]*?\*\//g, '');
  let i = 0;
  const ctx = [];

  const readUntil = (chars) => {
    const start = i;
    while (i < css.length && !chars.includes(css[i])) i++;
    return css.slice(start, i);
  };

  while (i < css.length) {
    const head = readUntil('{};').trim();
    const ch = css[i++];
    if (ch === undefined) break;
    if (ch === ';') continue; // @charset/@import
    if (ch === '}') { ctx.pop(); continue; }
    // ch === '{'
    if (head.startsWith('@')) {
      if (OPAQUE_AT.test(head)) {
        // skip the whole block, depth-aware
        let depth = 1;
        while (i < css.length && depth) { if (css[i] === '{') depth++; else if (css[i] === '}') depth--; i++; }
        continue;
      }
      ctx.push(head.replace(/\s+/g, ' '));
      continue;
    }
    const body = readUntil('}');
    i++;
    const selectors = splitTop(head, ',').map((s) => s.trim().replace(/\s+/g, ' ')).filter(Boolean);
    for (const decl of splitTop(body, ';')) {
      const c = decl.indexOf(':');
      if (c < 0) continue;
      const prop = decl.slice(0, c).trim().toLowerCase();
      const value = decl.slice(c + 1).trim();
      if (!prop || !value) continue;
      for (const sel of selectors) out.set(`${ctx.join(' ')}\u0001${sel}\u0001${prop}`, value);
    }
  }
  return out;
}

const scopeSelector = (sel) => {
  if (sel === 'html' || sel.startsWith('html ') || sel.startsWith('html:') || sel.startsWith('html.')) {
    return SCOPE + sel.slice(4);
  }
  if (sel === ':root') return SCOPE;
  return `${SCOPE} ${sel}`;
};

const light = parse(readFileSync(lightFile, 'utf8'));
const dark = parse(readFileSync(darkFile, 'utf8'));

const emit = new Map(); // ctx -> selector -> [prop, value][]
const stats = { lightDecls: light.size, darkDecls: dark.size, changed: 0, darkOnly: 0, lightOnlyColour: 0 };
const lightOnlyExamples = [];

for (const [key, value] of dark) {
  const [ctx, sel, prop] = key.split('\u0001');
  if (!COLOUR_PROPS.has(prop)) continue;
  const before = light.get(key);
  if (before === value) continue;
  before === undefined ? stats.darkOnly++ : stats.changed++;
  if (!emit.has(ctx)) emit.set(ctx, new Map());
  const bySel = emit.get(ctx);
  if (!bySel.has(sel)) bySel.set(sel, []);
  bySel.get(sel).push([prop, value]);
}

for (const [key, value] of light) {
  const [, sel, prop] = key.split('\u0001');
  if (!COLOUR_PROPS.has(prop) || dark.has(key)) continue;
  stats.lightOnlyColour++;
  if (lightOnlyExamples.length < 15) lightOnlyExamples.push(`${sel} { ${prop}: ${value} }`);
}

// Serialise, grouping identical declaration blocks to keep the output small.
let css = '';
let rules = 0;
for (const [ctx, bySel] of emit) {
  const groups = new Map();
  for (const [sel, decls] of bySel) {
    const body = decls.map(([p, v]) => `${p}:${v}`).join(';');
    // A selector list is dropped whole if one member is unknown to the browser
    // (e.g. ::-moz-range-track in Chrome), so vendor-prefixed selectors get their own rule.
    const key = /:-(?:moz|ms|webkit|o)-/.test(sel) ? `${body}\u0001${sel}` : body;
    if (!groups.has(key)) groups.set(key, { body, sels: [] });
    groups.get(key).sels.push(scopeSelector(sel));
  }
  let block = '';
  for (const { body, sels } of groups.values()) { block += `${sels.join(',')}{${body}}\n`; rules++; }
  css += ctx ? `${ctx}{\n${block}}\n` : block;
}

writeFileSync(outFile, css);
const report = {
  ...stats,
  emittedRules: rules,
  outBytes: Buffer.byteLength(css),
  lightOnlyExamples,
};
if (reportFile) writeFileSync(reportFile, JSON.stringify(report, null, 2));
console.log(JSON.stringify(report, (k, v) => (k === 'lightOnlyExamples' ? undefined : v)));
