// Unit tests for modules/darkmode/assets/head.js with a minimal fake DOM (no browser needed).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../modules/darkmode/assets/head.js', import.meta.url), 'utf8');

function run({ base = 'light', stored = null, osDark = false, storageThrows = false, links = true, diff = false, viewTransitions = false, reducedMotion = false, blocking = true, loaded = false } = {}) {
  const attrs = {};
  const events = [];
  const listeners = [];
  const store = new Map(stored ? [['darkmode', stored]] : []);
  const head = [];
  const parent = {
    insertBefore: (el) => { el.parentNode = parent; head.push(el); },
    removeChild: (el) => { el.parentNode = null; head.splice(head.indexOf(el), 1); },
  };
  const link = (scheme, mode = null) => {
    const el = {
      media: `(prefers-color-scheme: ${scheme})`,
      sheet: loaded ? {} : null,
      parentNode: parent,
      attributes: { id: `link-${scheme}` },
      getAttribute: (name) => (name === 'data-mode' ? mode : scheme),
      setAttribute(name, value) { this.attributes[name] = value; },
      removeAttribute(name) { delete this.attributes[name]; },
      cloneNode() {
        const copy = { ...el, attributes: { ...el.attributes }, parentNode: null };
        copy.setAttribute = el.setAttribute; copy.removeAttribute = el.removeAttribute;
        copy.blocking = blocking ? { supports: (t) => t === 'render' } : undefined;
        return copy;
      },
    };
    return el;
  };
  const els = links ? { 'darkmode-base': link(base), 'darkmode-alt': link(base === 'light' ? 'dark' : 'light', diff ? 'diff' : null) } : {};
  if (links && diff) els['darkmode-base'].media = 'all'; // HeadTags: the base stays on in lightweight mode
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
  const transitions = [];
  if (viewTransitions) document.startViewTransition = (fn) => { transitions.push(fn); };
  class CustomEvent { constructor(type, init) { this.type = type; this.detail = init.detail; } }
  const timers = [];
  const matchMedia = (q) => {
    if (q.includes('reduced-motion')) return { matches: reducedMotion };
    if (q === '(prefers-color-scheme: dark)') return mq;
    if (q === '(prefers-color-scheme: light)') return { matches: !mq.matches };
    return { matches: q === 'all' };
  };
  const winListeners = {};
  const window = { localStorage, matchMedia, addEventListener: (type, fn) => { winListeners[type] = fn; } };
  window.window = window;
  const setTimeout = (fn) => { timers.push(fn); return timers.length; };
  vm.runInNewContext(source, { window, document, CustomEvent, setTimeout, clearTimeout: () => {} });
  return { window, attrs, els, events, store, mq, transitions, head, timers, winListeners, root: document.documentElement, fire: () => listeners.forEach((fn) => fn()) };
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

// Dark images: a tiny element double with attributes, and a root that can query them.
function imgEl(attrs) {
  const a = { ...attrs };
  return {
    nodeType: 1,
    a,
    getAttribute: (k) => (k in a ? a[k] : null),
    setAttribute: (k, v) => { a[k] = String(v); },
    hasAttribute: (k) => k in a,
    removeAttribute: (k) => { delete a[k]; },
    matches: () => 'data-darkmode-src' in a || 'data-darkmode-srcset' in a,
  };
}

function runImages({ osDark, stored = null, nodes }) {
  const attrs = {};
  const store = new Map(stored ? [['darkmode', stored]] : []);
  const link = (scheme) => ({ media: '', getAttribute: (n) => (n === 'data-mode' ? null : scheme) });
  const els = { 'darkmode-base': link('light'), 'darkmode-alt': link('dark') };
  let observer;
  const state = { disconnected: false, ready: null };
  const root = {
    style: {},
    setAttribute: (k, v) => { attrs[k] = v; },
    getAttribute: (k) => attrs[k],
    querySelectorAll: () => nodes.filter((n) => n.matches()),
  };
  const document = {
    documentElement: root,
    getElementById: (id) => els[id],
    dispatchEvent: () => {},
    addEventListener: (type, fn) => { if (type === 'DOMContentLoaded') state.ready = fn; },
    querySelector: () => nodes.find((n) => n.matches()) ?? null,
  };
  class MutationObserver { constructor(fn) { observer = fn; } observe() {} disconnect() { state.disconnected = true; } }
  const localStorage = { getItem: (k) => store.get(k) ?? null, setItem: (k, v) => store.set(k, v), removeItem: (k) => store.delete(k) };
  const window = { localStorage, matchMedia: () => ({ matches: osDark, addEventListener() {} }), MutationObserver };
  window.window = window;
  vm.runInNewContext(source, { window, document, CustomEvent: class { constructor(t, i) { this.detail = i.detail; } } });
  return { window, state, add: (node) => observer([{ addedNodes: [node] }]) };
}

test('dark images: nodes parsed after the head script are swapped while dark', () => {
  const r = runImages({ osDark: true, nodes: [] });
  const img = imgEl({ src: '/a.jpg', 'data-darkmode-src': '/a-dark.jpg' });
  const source = imgEl({ srcset: '/a.webp 768w', 'data-darkmode-srcset': '' });
  r.add(img);
  r.add(source);
  assert.equal(img.a.src, '/a-dark.jpg');
  assert.equal(img.a['data-darkmode-light-src'], '/a.jpg');
  assert.equal(source.a.srcset, '', 'empty dark srcset makes the browser skip the light <source>');
});

test('dark images: light scheme leaves parsed nodes alone, switching swaps both ways', () => {
  const img = imgEl({ src: '/a.jpg', srcset: '/a.jpg 768w', 'data-darkmode-src': '/a-dark.jpg', 'data-darkmode-srcset': '/a-dark.jpg 768w' });
  const plain = imgEl({ src: '/p.jpg' });
  const r = runImages({ osDark: false, nodes: [img, plain] });
  r.add(img);
  assert.equal(img.a.src, '/a.jpg');

  r.window.darkmode.set('dark');
  assert.equal(img.a.src, '/a-dark.jpg');
  assert.equal(img.a.srcset, '/a-dark.jpg 768w');
  assert.equal(plain.a.src, '/p.jpg');

  r.window.darkmode.set('light');
  assert.equal(img.a.src, '/a.jpg');
  assert.equal(img.a.srcset, '/a.jpg 768w');
  assert.equal('data-darkmode-light-src' in img.a, false);
});

test('dark images: a light <img> without srcset gets it removed again on the way back', () => {
  const img = imgEl({ src: '/a.svg', 'data-darkmode-src': '/a-dark.jpg', 'data-darkmode-srcset': '/a-dark.jpg 768w' });
  const r = runImages({ osDark: true, nodes: [img] });
  assert.equal(img.a.srcset, '/a-dark.jpg 768w');
  r.window.darkmode.set('light');
  assert.equal('srcset' in img.a, false);
  assert.equal(img.a.src, '/a.svg');
});

test('a switch cross-fades through a view transition; the first paint does not', () => {
  const r = run({ viewTransitions: true });
  assert.equal(r.transitions.length, 0);
  assert.equal(r.attrs['data-color-scheme'], 'light');

  assert.equal(r.window.darkmode.set('dark'), 'dark');
  assert.equal(r.transitions.length, 1);
  // The DOM changes inside the transition callback; the API already reports the target.
  const before = r.events.length;
  assert.equal(r.attrs['data-color-scheme'], 'light');
  assert.equal(r.window.darkmode.scheme(), 'dark');
  assert.equal(r.events.length, before);

  r.transitions[0]();
  assert.equal(r.attrs['data-color-scheme'], 'dark');
  assert.equal(r.events.at(-1).detail.scheme, 'dark'); // fired with the DOM change
  assert.equal(r.els['darkmode-alt'].media, 'all');
});

test('no transition with reduced motion, without browser support, or when the scheme does not change', () => {
  const still = run({ viewTransitions: true, reducedMotion: true });
  still.window.darkmode.set('dark');
  assert.equal(still.transitions.length, 0);
  assert.equal(still.attrs['data-color-scheme'], 'dark');

  const old = run();
  old.window.darkmode.set('dark');
  assert.equal(old.attrs['data-color-scheme'], 'dark');

  const same = run({ viewTransitions: true, osDark: false });
  same.window.darkmode.set('light'); // auto (light) -> light: same scheme, nothing to fade
  assert.equal(same.transitions.length, 0);
  assert.equal(same.attrs['data-color-scheme-pref'], 'light');
});

test('a newer choice wins over a pending transition (quick double click)', () => {
  const r = run({ stored: 'light', viewTransitions: true });
  r.window.darkmode.set('dark'); /* starts a cross-fade; the DOM is still light */
  r.window.darkmode.set('auto'); /* OS light: must not apply now and then lose to the stale callback */
  r.transitions.forEach((fn) => fn()); /* the browser runs every pending (or skipped) update callback */
  assert.equal(r.attrs['data-color-scheme'], 'light');
  assert.equal(r.attrs['data-color-scheme-pref'], 'auto');
  assert.equal(r.window.darkmode.scheme(), 'light');
  const changes = r.events.filter((e) => e.type === 'darkmode:change');
  assert.equal(changes.length, 1, 'one event, for the choice that stuck');
  assert.deepEqual({ ...changes[0].detail }, { pref: 'auto', scheme: 'light' });
});

test('first paint: a saved choice against the OS holds the paint with a render-blocking copy', () => {
  const r = run({ stored: 'dark', osDark: false });
  assert.equal(r.head.length, 1);
  const copy = r.head[0];
  assert.equal(copy.attributes.blocking, 'render');
  assert.equal(copy.attributes.id, undefined);
  assert.equal(copy.media, 'all');
  assert.equal(r.root.style.visibility, undefined);
  copy.onload();
  assert.equal(r.head.length, 0);
});

test('first paint: the mirror case (OS dark, saved light) holds the main sheet', () => {
  const r = run({ stored: 'light', osDark: true });
  assert.equal(r.head.length, 1);
  assert.equal(r.head[0].attributes.id, undefined);
  assert.equal(r.head[0].getAttribute('data-scheme'), 'light');
});

test('first paint: without blocking="render" <html> stays hidden until the sheet loads, 3 s at most', () => {
  const r = run({ stored: 'dark', osDark: false, blocking: false });
  assert.equal(r.root.style.visibility, 'hidden');
  assert.equal(r.head[0].attributes.blocking, undefined);
  r.head[0].onerror();
  assert.equal(r.root.style.visibility, '');
  const r2 = run({ stored: 'dark', osDark: false, blocking: false });
  r2.timers[0]();
  assert.equal(r2.root.style.visibility, '');
  assert.equal(r2.head.length, 0);
});

test('no hold when the media already matched, the sheet is loaded, in lightweight base, or on a later switch', () => {
  assert.equal(run({ osDark: true }).head.length, 0);
  assert.equal(run({ stored: 'dark', osDark: false, loaded: true }).head.length, 0);
  const diff = run({ stored: 'light', osDark: true, diff: true });
  assert.equal(diff.head.length, 0);
  const later = run({ osDark: false });
  later.window.darkmode.set('dark');
  assert.equal(later.head.length, 0);
});

test('another tab: a stored change is shown here without writing storage again', () => {
  const r = run();
  r.store.set('darkmode', 'dark');
  r.winListeners.storage({ key: 'darkmode' });
  assert.equal(r.attrs['data-color-scheme'], 'dark');
  assert.equal(r.events.at(-1).type, 'darkmode:change');
  r.store.delete('darkmode');
  r.winListeners.storage({ key: null }); // localStorage.clear() in the other tab
  assert.equal(r.attrs['data-color-scheme-pref'], 'auto');
  const before = r.events.length;
  r.winListeners.storage({ key: 'other' });
  assert.equal(r.events.length, before);
});

test('dark images: the observer stops after parsing when the page has none, and keeps watching otherwise', () => {
  const none = runImages({ osDark: true, nodes: [] });
  none.state.ready();
  assert.equal(none.state.disconnected, true);
  const some = runImages({ osDark: true, nodes: [imgEl({ 'data-darkmode-src': 'd.jpg', src: 'l.jpg' })] });
  some.state.ready();
  assert.equal(some.state.disconnected, false);
});
