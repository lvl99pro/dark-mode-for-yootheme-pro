// Recall of the static report against axe: share of the distinct colour pairs axe flags on the
// fixture page that the static report of the same sheet also flags (colours within ±4 per channel).
// Usage: node validate.mjs <axe.json>   (run from spike/)
import { readFileSync } from 'node:fs';
import { report } from './report.mjs';

const sheet = {
  'gt-light-blue.light': 'out/gt-light-blue.css', 'gt-light-blue.designer': 'out/gt-dark-blue.css', 'gt-light-blue.contrast': 'out/auto/gt-light-blue.contrast.css',
  'kj-white-red.light': 'out/kj-white-red.css', 'kj-white-red.designer': 'out/kj-dark-red.css', 'kj-white-red.contrast': 'out/auto/kj-white-red.contrast.css',
  'fuse-light.light': 'out/fuse-light.css', 'fuse-light.contrast': 'out/auto/fuse-light.contrast.css',
};
const rgb = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
const near = (a, b) => rgb(a).every((v, i) => Math.abs(v - rgb(b)[i]) <= 4);

let rows = JSON.parse(readFileSync(process.argv[2], 'utf8'));
if (typeof rows === 'string') rows = JSON.parse(rows);
for (const row of rows) {
  if (!sheet[row.page]) continue;
  const r = report(readFileSync(sheet[row.page], 'utf8'));
  const failing = r.pairs.filter((p) => !p.pass);
  const distinct = new Set(failing.map((p) => `${p.fg}/${p.bg}`));
  const axe = [...new Map(row.violations.map((v) => [`${v.fg}/${v.bg}`, v])).values()];
  const found = axe.filter((v) => failing.some((p) => near(p.fg, v.fg) && near(p.bg, v.bg)));
  const missed = axe.filter((v) => !found.includes(v)).map((v) => `${v.fg}/${v.bg} ${v.ratio} ${v.target}`);
  console.log(`${row.page.padEnd(24)} axe pairs ${found.length}/${axe.length} found · static: ${distinct.size} failing colour pairs`);
  for (const m of missed) console.log(`   missed ${m}`);
}
