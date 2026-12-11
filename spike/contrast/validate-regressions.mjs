// Relative mode against axe: on the same fixture, the elements axe flags with the alternate sheet
// but not with the main one are the regressions; does regressions(main, alt) name their colour pair?
// Usage: node validate-regressions.mjs <axe.json>   (run from spike/)
import { readFileSync } from 'node:fs';
import { regressions } from './report.mjs';

const cases = [
  ['gt-light-blue', 'out/gt-light-blue.css', 'designer', 'out/gt-dark-blue.css'],
  ['gt-light-blue', 'out/gt-light-blue.css', 'contrast', 'out/auto/gt-light-blue.contrast.css'],
  ['kj-white-red', 'out/kj-white-red.css', 'designer', 'out/kj-dark-red.css'],
  ['kj-white-red', 'out/kj-white-red.css', 'contrast', 'out/auto/kj-white-red.contrast.css'],
  ['fuse-light', 'out/fuse-light.css', 'contrast', 'out/auto/fuse-light.contrast.css'],
];
const rgb = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
const near = (a, b) => rgb(a).every((v, i) => Math.abs(v - rgb(b)[i]) <= 4);

let rows = JSON.parse(readFileSync(process.argv[2], 'utf8'));
if (typeof rows === 'string') rows = JSON.parse(rows);
const axe = Object.fromEntries(rows.map((r) => [r.page, r.violations]));
for (const [style, mainCss, variant, altCss] of cases) {
  const before = new Set(axe[`${style}.light`].map((v) => v.target));
  const newly = axe[`${style}.${variant}`].filter((v) => !before.has(v.target));
  const reg = regressions(readFileSync(mainCss, 'utf8'), readFileSync(altCss, 'utf8'));
  const distinct = new Set(reg.map((p) => `${p.fg}/${p.bg}`));
  const found = newly.filter((v) => reg.some((p) => near(p.fg, v.fg) && near(p.bg, v.bg)));
  console.log(`${`${style} ${variant}`.padEnd(24)} axe regressions ${found.length}/${newly.length} found · static: ${distinct.size} colour pairs (${reg.length} selectors)`);
  for (const v of newly.filter((x) => !found.includes(x))) console.log(`   missed ${v.fg}/${v.bg} ${v.ratio} ${v.target}`);
  for (const p of [...new Map(reg.map((x) => [`${x.fg}/${x.bg}`, x])).values()].slice(0, 6)) console.log(`   ${p.kind} ${p.ratio} (main ${p.main}) ${p.fg} on ${p.bg} ${p.selector}`);
}
