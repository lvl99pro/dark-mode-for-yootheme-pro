// Unit tests for modules/darkmode/assets/head.js with a minimal fake DOM (no browser needed).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../modules/darkmode/assets/head.js', import.meta.url), 'utf8');

function run({ base = 'light', stored = null, osDark = false, storageThrows = false, links = true, diff = false } = {}) {
  const attrs = {};
  const events = [];
  const listeners = [];
  const store = new Map(stored ? [['darkmode', stored]] : []);
  const link = (scheme, mode = null) => ({
    media: `(prefers-color-scheme: ${scheme})`,
    getAttribute: (name) => (name === 'data-mode' ? mode : scheme),
  });
  const els = links ? { 'darkmode-base': link(base), 'darkmode-alt': link(base === 'light' ? 'dark' : 'light', diff ? 'diff' : null) } : {};
  const mq = { matches: osDark, addEventListener: (_, fn) => listeners.push(fn) };
  const localStorage = {
    getItem: (k) => { if (storageThrows) throw new Error('blocked'); return store.has(k) ? store.get(k) : null; },
    setItem: (k, v) => { if (storageThrows) throw new Error('blocked'); store.set(k, v); },
    removeItem: (k) => { if (storageThrows) throw new Error('blocked'); store.delete(k); },
  };
  const document = {
    documentElement: { style: {}, setAttribute: (k, v) => { attrs[k] = v; }, getAttribute: (k) => attrs[k] },
    getElementById: (id) => els[id] ?? null,
    dispatchEvent: (e) => events.push(e),
  };
  class CustomEvent { constructor(type, init) { this.type = type; this.detail = init.detail; } }
  const window = { localStorage, matchMedia: () => mq };
  window.window = window;
  vm.runInNewContext(source, { window, document, CustomEvent });
  return { window, attrs, els, events, store, mq, root: document.documentElement, fire: () => listeners.forEach((fn) => fn()) };
}

test('auto follows the OS (light base, OS dark -> alt sheet active)', () => {
  const r = run({ osDark: true });
  assert.equal(r.attrs['data-color-scheme'], 'dark');
  assert.equal(r.attrs['data-color-scheme-pref'], 'auto');
  assert.equal(r.els['darkmode-alt'].media, 'all');
  assert.equal(r.els['darkmode-base'].media, 'not all');
  assert.equal(r.root.style.colorScheme, 'dark');
});

test('a stored choice overrides the OS', () => {
  const r = run({ stored: 'light', osDark: true });
  assert.equal(r.attrs['data-color-scheme'], 'light');
  assert.equal(r.els['darkmode-base'].media, 'all');
  assert.equal(r.els['darkmode-alt'].media, 'not all');
});

test('dark base: the captured sheet is the light mode', () => {
  const r = run({ base: 'dark', osDark: false });
  assert.equal(r.attrs['data-color-scheme'], 'light');
  assert.equal(r.els['darkmode-alt'].media, 'all');
});

test('lightweight mode: the base sheet stays on, only the diff switches', () => {
  const r = run({ diff: true, osDark: true });
  assert.equal(r.attrs['data-color-scheme'], 'dark');
  assert.equal(r.els['darkmode-alt'].media, 'all');
  assert.equal(r.els['darkmode-base'].media, 'all');
  r.window.darkmode.set('light');
  assert.equal(r.els['darkmode-alt'].media, 'not all');
  assert.equal(r.els['darkmode-base'].media, 'all');
});

test('set() persists, applies and dispatches darkmode:change; auto clears storage', () => {
  const r = run();
  assert.equal(r.window.darkmode.set('dark'), 'dark');
  assert.equal(r.store.get('darkmode'), 'dark');
  assert.equal(r.events.at(-1).type, 'darkmode:change');
  assert.deepEqual({ ...r.events.at(-1).detail }, { pref: 'dark', scheme: 'dark' });
  r.window.darkmode.set('bogus');
  assert.equal(r.store.has('darkmode'), false);
  assert.equal(r.window.darkmode.get(), 'auto');
});

test('OS change is followed only while the preference is auto', () => {
  const r = run();
  r.mq.matches = true; r.fire();
  assert.equal(r.attrs['data-color-scheme'], 'dark');
  r.window.darkmode.set('light');
  r.fire();
  assert.equal(r.attrs['data-color-scheme'], 'light');
});

test('blocked storage behaves as auto and set() still applies', () => {
  const r = run({ storageThrows: true, osDark: true });
  assert.equal(r.attrs['data-color-scheme'], 'dark');
  assert.equal(r.window.darkmode.set('light'), 'light');
  assert.equal(r.els['darkmode-base'].media, 'all');
});

test('inert without the two links', () => {
  const r = run({ links: false });
  assert.equal(r.window.darkmode, undefined);
  assert.equal(r.attrs['data-color-scheme'], undefined);
});
