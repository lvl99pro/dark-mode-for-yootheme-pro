// Approach B, step 1: read the resolved global colours of a compiled light style, and map them to
// a dark palette (same policy as transform.mjs). Prints the Less variables as JSON, for
// `LESS_VARS='<json>' node ../compile.mjs …`.
//
// Usage: node globals.mjs <policy> <light.css>

import { readFileSync } from 'node:fs';
import { parse, format, toOklch, fromOklch } from './colors.mjs';
import { POLICIES } from './transform.mjs';

const [policyName, inFile] = process.argv.slice(2);
const policy = POLICIES[policyName];
if (!policy || !inFile) {
  console.error('usage: node globals.mjs <invert|hybrid> <light.css>');
  process.exit(2);
}

// First declaration block per selector list, comments and whitespace collapsed.
const css = readFileSync(inFile, 'utf8').replace(/\/\*[\s\S]*?\*\//g, '').replace(/\s+/g, ' ');
const rules = new Map();
for (const m of css.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
  const sel = m[1].trim();
  if (!rules.has(sel)) rules.set(sel, m[2]);
}
const value = (selStart, prop) => {
  for (const [sel, decls] of rules) {
    if (!sel.split(',').some((s) => s.trim() === selStart)) continue;
    const d = decls.match(new RegExp(`(?:^|;)\\s*${prop}\\s*:\\s*([^;!]+)`));
    if (d) return d[1].trim();
  }
  return null;
};

// Less variable -> where its resolved value shows in UIkit's compiled CSS.
const SOURCES = {
  '@global-background': ['html', 'background'],
  '@global-color': ['html', 'color'],
  '@global-emphasis-color': ['.uk-text-emphasis', 'color'],
  '@global-muted-color': ['.uk-text-muted', 'color'],
  '@global-link-color': ['.uk-link', 'color'],
  '@global-muted-background': ['.uk-background-muted', 'background-color'],
  '@global-primary-background': ['.uk-background-primary', 'background-color'],
  '@global-secondary-background': ['.uk-background-secondary', 'background-color'],
  '@global-border': ['.uk-hr', 'border-top'],
};

const vars = {}, found = {};
for (const [name, [sel, prop]] of Object.entries(SOURCES)) {
  let raw = value(sel, prop);
  if (raw && prop === 'border-top') raw = raw.split(' ').slice(2).join(' ');
  const rgba = raw && parse(raw);
  if (!rgba) continue;
  found[name] = raw;
  const out = policy(toOklch(rgba));
  vars[name] = out ? format(fromOklch(out)) : raw;
}
// The global "inverse" colour (text on primary/secondary backgrounds) follows the new background.
if (vars['@global-background']) vars['@global-inverse-color'] = vars['@global-background'];

console.error(`event=globals policy=${policyName} in=${inFile} found=${Object.keys(found).length}/${Object.keys(SOURCES).length}`);
console.log(JSON.stringify(vars));
