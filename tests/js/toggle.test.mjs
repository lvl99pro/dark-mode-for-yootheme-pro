// Unit tests for modules/darkmode/assets/toggle.js with a minimal fake DOM.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../modules/darkmode/assets/toggle.js', import.meta.url), 'utf8');

function el(attrs = {}) {
  const listeners = {};
  const classes = new Set();
  return {
    attrs: { ...attrs }, hidden: true, focused: false,
    getAttribute(k) { return k in this.attrs ? this.attrs[k] : null; },
    setAttribute(k, v) { this.attrs[k] = String(v); },
    addEventListener(t, fn) { (listeners[t] ||= []).push(fn); },
    fire(t, e = {}) { (listeners[t] || []).forEach((fn) => fn({ preventDefault() {}, ...e })); },
    classList: { toggle: (c, on) => (on ? classes.add(c) : classes.delete(c)), has: (c) => classes.has(c) },
    focus() { this.focused = true; },
  };
}

function setup(variant, { api = true, pref = 'auto' } = {}) {
  let current = pref;
  const docListeners = {};
  const cycle = el({ 'data-label-group': 'Color scheme', 'data-label-light': 'Light', 'data-label-dark': 'Dark', 'data-label-auto': 'Auto' });
  const options = ['light', 'dark', 'auto'].map((p) => el({ 'data-darkmode-pref': p }));
  const toggle = el();
  toggle.querySelector = (s) => (s === '[data-darkmode-cycle]' && variant === 'icon' ? cycle : null);
  toggle.querySelectorAll = () => (variant === 'icon' ? [] : options);
  const document = {
    querySelectorAll: () => [toggle],
    addEventListener: (t, fn) => { (docListeners[t] ||= []).push(fn); },
  };
  const window = {};
  if (api) {
    window.darkmode = {
      get: () => current,
      set: (p) => { current = p; (docListeners['darkmode:change'] || []).forEach((fn) => fn()); return p; },
    };
  }
  vm.runInNewContext(source, { window, document });
  return { toggle, cycle, options, pref: () => current };
}

test('stays hidden without the head script (nothing captured, or customizer)', () => {
  const r = setup('icon', { api: false });
  assert.equal(r.toggle.hidden, true);
});

test('icon button: revealed, labelled with the current preference, cycles light → dark → auto', () => {
  const r = setup('icon');
  assert.equal(r.toggle.hidden, false);
  assert.equal(r.cycle.attrs['aria-label'], 'Color scheme: Auto');
  r.cycle.fire('click');
  assert.equal(r.pref(), 'light');
  assert.equal(r.cycle.attrs['aria-label'], 'Color scheme: Light');
  r.cycle.fire('click');
  assert.equal(r.pref(), 'dark');
  r.cycle.fire('click');
  assert.equal(r.pref(), 'auto');
});

test('three buttons: checked state and roving tabindex follow the preference', () => {
  const r = setup('segmented', { pref: 'dark' });
  assert.deepEqual(r.options.map((o) => o.attrs['aria-checked']), ['false', 'true', 'false']);
  assert.deepEqual(r.options.map((o) => o.attrs.tabindex), ['-1', '0', '-1']);
  assert.equal(r.options[1].classList.has('uk-active'), true);
  r.options[0].fire('click');
  assert.equal(r.pref(), 'light');
  assert.deepEqual(r.options.map((o) => o.attrs['aria-checked']), ['true', 'false', 'false']);
});

test('three buttons: arrow keys select and focus the next option, wrapping around', () => {
  const r = setup('segmented', { pref: 'light' });
  r.options[0].fire('keydown', { key: 'ArrowLeft' });
  assert.equal(r.pref(), 'auto');
  assert.equal(r.options[2].focused, true);
  r.options[2].fire('keydown', { key: 'ArrowRight' });
  assert.equal(r.pref(), 'light');
  r.options[0].fire('keydown', { key: 'Enter' });
  assert.equal(r.pref(), 'light');
});
