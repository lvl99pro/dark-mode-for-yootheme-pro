// Compiles a YOOtheme Pro style offline with the Less compiler YOOtheme ships in
// assets/admin/js/worker.js (the same one the style customizer runs in the browser).
//
// Usage: node compile.mjs <yootheme-dir> <theme-id> <internal-style> <out.css>
//   e.g. node compile.mjs /tmp/yt-src/yootheme gravity-tower dark-blue out/gt-dark.css
//
// The worker expects a browser worker scope (self, location, postMessage); this file
// provides a minimal shim and talks to it through the same message protocol.

import { readFileSync, writeFileSync, mkdirSync, readdirSync, statSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';
import vm from 'node:vm';

// The worker bundle replaces globalThis.process with a browser shim; keep Node's.
const nodeProcess = process;
const [root, themeId, internalStyle, outFile] = nodeProcess.argv.slice(2);

if (!root || !themeId || internalStyle === undefined || !outFile) {
  console.error('usage: node compile.mjs <yootheme-dir> <theme-id> <internal-style> <out.css>');
  nodeProcess.exit(2);
}

const BASE = 'http://yootheme.local/theme/';

// Every .less file under the theme, keyed by the URL the worker's file manager resolves.
const imports = {};
const walk = (dir) => {
  for (const name of readdirSync(dir)) {
    const path = join(dir, name);
    if (statSync(path).isDirectory()) {
      if (name !== 'node_modules') walk(path);
    } else if (name.endsWith('.less')) {
      imports[BASE + relative(root, path)] = readFileSync(path, 'utf8');
    }
  }
};
walk(resolve(root, 'less'));
walk(resolve(root, 'vendor/assets'));

const filename = `${BASE}less/theme.${themeId}.less`;
if (!(filename in imports)) {
  console.error(`event=compile_error reason=theme_not_found theme=${themeId}`);
  nodeProcess.exit(1);
}

// Minimal worker scope.
const listeners = [];
let reply;
const done = new Promise((r) => (reply = r));
globalThis.self = globalThis;
globalThis.location = { href: BASE };
globalThis.addEventListener = (type, fn) => type === 'message' && listeners.push(fn);
globalThis.postMessage = (msg) => reply(msg);

vm.runInThisContext(readFileSync(resolve(root, 'assets/admin/js/worker.js'), 'utf8'), {
  filename: 'worker.js',
});

const request = {
  cmd: 'css',
  data: {
    style: { filename, filepath: dirname(filename) + '/', imports, vars: {} },
    // Extra Less variables (JSON) override the style's own, like the customizer's edits do.
    vars: { '@internal-style': internalStyle, ...JSON.parse(nodeProcess.env.LESS_VARS || '{}') },
  },
};
for (const fn of listeners) fn({ data: [1, request] });

const { result, error } = await done;
if (error || !result?.css) {
  console.error('event=compile_error', JSON.stringify(error ?? result?.errors ?? 'no css'));
  nodeProcess.exit(1);
}
if (result.errors?.length) console.error('event=compile_warnings', JSON.stringify(result.errors));

mkdirSync(dirname(outFile), { recursive: true });
writeFileSync(outFile, result.css);
console.log(`event=compiled theme=${themeId} style=${internalStyle || 'default'} bytes=${result.css.length} out=${outFile}`);
