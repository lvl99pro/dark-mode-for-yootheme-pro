// Front-end checks with the synthetic alternate sheet captured (fixtures.php synthetic).
// Each scenario uses a fresh browser context (own storage, own OS colour scheme).
async page => {
  const base = 'http://localhost:8080';
  const DARK = 'rgb(16, 18, 20)'; // html background in the synthetic alternate sheet
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const browser = page.context().browser();

  const probe = p => p.evaluate(() => ({
    scheme: document.documentElement.getAttribute('data-color-scheme'),
    pref: document.documentElement.getAttribute('data-color-scheme-pref'),
    colorScheme: document.documentElement.style.colorScheme,
    base: document.getElementById('darkmode-base')?.media,
    alt: document.getElementById('darkmode-alt')?.media,
    bg: getComputedStyle(document.documentElement).backgroundColor,
  }));

  async function scenario(options, fn) {
    // Reduced motion: switches apply synchronously (no cross-fade); header.e2e.js covers the fade.
    const ctx = await browser.newContext({ reducedMotion: 'reduce', ...options });
    const p = await ctx.newPage();
    try { await fn(p, ctx); } finally { await ctx.close(); }
  }

  await scenario({ colorScheme: 'light' }, async p => {
    await p.goto(base + '/');
    const s = await probe(p);
    check('auto + OS light: base sheet active', s.scheme === 'light' && s.base === 'all' && s.alt === 'not all' && s.bg !== DARK, JSON.stringify(s));
    check('auto + OS light: html color-scheme is light', s.colorScheme === 'light' && s.pref === 'auto', JSON.stringify(s));

    // Live OS change while the preference is auto.
    const changed = p.evaluate(() => new Promise(r => document.addEventListener('darkmode:change', e => r(e.detail), { once: true })));
    await p.emulateMedia({ colorScheme: 'dark' });
    const detail = await changed;
    const s2 = await probe(p);
    check('auto: follows a live OS switch to dark', s2.scheme === 'dark' && s2.bg === DARK, JSON.stringify(s2));
    check('darkmode:change carries pref and scheme', detail.pref === 'auto' && detail.scheme === 'dark', JSON.stringify(detail));
  });

  await scenario({ colorScheme: 'dark' }, async p => {
    await p.goto(base + '/');
    const s = await probe(p);
    check('auto + OS dark: alternate sheet active', s.scheme === 'dark' && s.alt === 'all' && s.base === 'not all' && s.bg === DARK, JSON.stringify(s));

    await p.evaluate(() => window.darkmode.set('light'));
    await p.reload();
    const s2 = await probe(p);
    check('explicit light overrides OS dark and survives reload', s2.scheme === 'light' && s2.pref === 'light' && s2.bg !== DARK, JSON.stringify(s2));
  });

  await scenario({ colorScheme: 'light' }, async p => {
    await p.goto(base + '/');
    await p.evaluate(() => window.darkmode.set('dark'));
    await p.reload();
    const s = await probe(p);
    check('explicit dark overrides OS light and survives reload', s.scheme === 'dark' && s.bg === DARK, JSON.stringify(s));

    await p.emulateMedia({ colorScheme: 'light' });
    const s2 = await probe(p);
    check('explicit choice ignores OS changes', s2.scheme === 'dark', JSON.stringify(s2));

    // No flash: record the state at the moment <body> is inserted by the parser.
    await p.addInitScript(() => {
      new MutationObserver((_, obs) => {
        if (!document.body) return;
        obs.disconnect();
        window.__atBody = {
          scheme: document.documentElement.getAttribute('data-color-scheme'),
          alt: document.getElementById('darkmode-alt')?.media,
        };
      }).observe(document, { childList: true, subtree: true });
    });
    await p.reload();
    const atBody = await p.evaluate(() => window.__atBody);
    check('no flash: scheme applied before <body> is parsed', atBody && atBody.scheme === 'dark' && atBody.alt === 'all', JSON.stringify(atBody));
  });

  // No unstyled paint: saved "dark" on an OS in light mode, alternate sheet not cached and slow.
  // The parser did not make that link render-blocking (its media did not match), so head.js must.
  await scenario({ colorScheme: 'light' }, async (p, ctx) => {
    await ctx.route(/\/darkmode\/theme\.\d+\.alt[^/]*\.css/, async route => {
      await p.waitForTimeout(1500); // run-code has no setTimeout
      await route.continue();
    });
    await p.addInitScript(() => window.localStorage.setItem('darkmode', 'dark'));
    await p.goto(base + '/', { waitUntil: 'load' });
    await p.waitForFunction(() => performance.getEntriesByName('first-contentful-paint').length > 0, null, { timeout: 10000 }).catch(() => {});
    const t = await p.evaluate(() => {
      const fcp = performance.getEntriesByName('first-contentful-paint')[0];
      const alt = performance.getEntriesByType('resource').filter(e => /\/darkmode\/theme\.\d+\.alt/.test(e.name));
      return { fcp: fcp ? Math.round(fcp.startTime) : null, alt: alt.map(e => Math.round(e.responseEnd)), copies: document.querySelectorAll('link[blocking]').length, hidden: document.documentElement.style.visibility };
    });
    check('no unstyled paint: first paint waits for a slow alternate sheet', t.fcp !== null && t.alt.length > 0 && t.fcp >= Math.min(...t.alt) && t.copies === 0 && t.hidden === '', JSON.stringify(t));
  });

  await scenario({ colorScheme: 'dark', javaScriptEnabled: false }, async p => {
    await p.goto(base + '/');
    const s = await probe(p);
    check('no JavaScript + OS dark: media queries alone select the alternate sheet', s.bg === DARK && s.scheme === null, JSON.stringify(s));
  });

  await scenario({ colorScheme: 'light', javaScriptEnabled: false }, async p => {
    await p.goto(base + '/');
    const s = await probe(p);
    check('no JavaScript + OS light: base sheet', s.bg !== DARK, JSON.stringify(s));
  });

  // Blocked storage (e.g. strict privacy mode) must not break the page.
  await scenario({ colorScheme: 'dark' }, async p => {
    await p.addInitScript(() => {
      Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('blocked', 'SecurityError'); } });
    });
    const errors = [];
    p.on('pageerror', e => errors.push(e.message));
    await p.goto(base + '/');
    const s = await probe(p);
    check('storage blocked: behaves as auto, no page error', s.scheme === 'dark' && s.pref === 'auto' && errors.length === 0, JSON.stringify({ s, errors }));
  });

  // ---- M1: toggle element ----
  const TOGGLE = base + 'TOGGLE_URL'; // filled by run.sh per CMS

  await scenario({ colorScheme: 'light' }, async p => {
    await p.goto(base + '/');
    const home = await p.evaluate(() => !!document.querySelector('script[src*="toggle.js"]'));
    check('toggle assets load only on pages with a toggle', !home, 'toggle.js on the home page');

    await p.goto(TOGGLE);
    const icon = p.locator('#e2e-icon [data-darkmode-cycle]');
    await icon.waitFor({ state: 'visible' });
    check('icon toggle: revealed and labelled with the current preference', (await icon.getAttribute('aria-label')) === 'Color scheme: Auto', await icon.getAttribute('aria-label'));

    await icon.click();
    let s = await probe(p);
    check('icon toggle: click 1 → light', s.pref === 'light' && s.scheme === 'light' && (await icon.getAttribute('aria-label')) === 'Color scheme: Light', JSON.stringify(s));
    await icon.click();
    s = await probe(p);
    check('icon toggle: click 2 → dark (alternate sheet active)', s.pref === 'dark' && s.bg === DARK, JSON.stringify(s));
    const shown = await p.evaluate(() => [...document.querySelectorAll('#e2e-icon .darkmode-toggle__icon')].filter(e => getComputedStyle(e).display !== 'none').map(e => e.className));
    check('icon toggle: shows only the icon of the current preference', shown.length === 1 && shown[0].includes('--dark'), JSON.stringify(shown));

    // The three-button toggle on the same page follows the change made by the icon toggle.
    const radios = p.locator('#e2e-segmented [role="radio"]');
    const checked = await radios.evaluateAll(rs => rs.map(r => r.getAttribute('aria-checked') + '/' + r.tabIndex));
    check('three buttons: stay in sync with other toggles (dark checked, roving tabindex)', JSON.stringify(checked) === JSON.stringify(['false/-1', 'true/0', 'false/-1']), JSON.stringify(checked));
    check('three buttons: owner label used', (await radios.first().innerText()).trim() === 'Claro', await radios.first().innerText());
    // Joomla loads toggle.css before the theme sheet; .uk-button must not win on order alone.
    const display = await radios.first().evaluate(el => getComputedStyle(el).display);
    check('three buttons: icon and label on one line (beats .uk-button in any sheet order)', display === 'inline-flex', display);

    await radios.nth(1).focus();
    await p.keyboard.press('ArrowRight');
    s = await probe(p);
    const focused = await p.evaluate(() => document.activeElement?.getAttribute('data-darkmode-pref'));
    check('three buttons: ArrowRight selects and focuses auto', s.pref === 'auto' && focused === 'auto' && s.scheme === 'light', JSON.stringify({ s, focused }));
    await p.keyboard.press('ArrowRight');
    s = await probe(p);
    check('three buttons: arrows wrap around (auto → light)', s.pref === 'light', JSON.stringify(s));
    await p.keyboard.press('ArrowLeft');
    await p.reload();
    s = await probe(p);
    check('three buttons: choice survives reload', s.pref === 'auto', JSON.stringify(s));
  });

  await scenario({ colorScheme: 'dark', javaScriptEnabled: false }, async p => {
    await p.goto(TOGGLE);
    const visible = await p.evaluate(() => [...document.querySelectorAll('[data-darkmode-toggle]')].map(e => getComputedStyle(e).display));
    check('no JavaScript: toggles stay hidden', visible.length === 2 && visible.every(d => d === 'none'), JSON.stringify(visible));
  });

  // ---- Accessibility: axe-core (WCAG 2.0/2.1/2.2 A + AA) on both toggles ----
  // Light uses the real YOOtheme style, so every rule runs. Dark uses the synthetic e2e sheet (no
  // UIkit styling), so colour contrast is skipped there: in production it depends on the owner's
  // designed dark style.
  const axe = async (p, disableContrast) => p.evaluate(async off => {
    const r = await window.axe.run({ include: [['#e2e-icon'], ['#e2e-segmented']] }, {
      runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] },
      rules: off ? { 'color-contrast': { enabled: false } } : {},
    });
    return { violations: r.violations.map(v => `${v.id} (${v.nodes.length})`), passes: r.passes.length };
  }, disableContrast);

  for (const scheme of ['light', 'dark']) {
    await scenario({ colorScheme: scheme }, async p => {
      await p.goto(TOGGLE);
      await p.locator('#e2e-icon [data-darkmode-cycle]').waitFor({ state: 'visible' });
      await p.addScriptTag({ path: 'AXE_PATH' });
      const r = await axe(p, scheme === 'dark');
      check(`axe ${scheme}: no WCAG A/AA violations on the toggles`, r.violations.length === 0 && r.passes > 0, JSON.stringify(r));
    });
  }

  // ---- M1: inverse logo ----
  // YOOtheme's header-logo markup (both images present, the inverse one with .uk-logo-inverse),
  // injected so the shared sandbox's theme config is never changed.
  const logo = p => p.evaluate(() => {
    let a = document.getElementById('e2e-logo');
    if (!a) {
      a = document.createElement('a');
      a.id = 'e2e-logo';
      a.className = 'uk-logo';
      a.innerHTML = '<img id="e2e-logo-main" width="10" height="10" alt=""><img id="e2e-logo-inv" class="uk-logo-inverse" width="10" height="10" alt="">';
      document.body.prepend(a);
    }
    const d = id => getComputedStyle(document.getElementById(id)).display;
    return { main: d('e2e-logo-main'), inverse: d('e2e-logo-inv') };
  });

  await scenario({ colorScheme: 'light' }, async p => {
    await p.goto(base + '/');
    let l = await logo(p);
    check('logo: light scheme shows the main logo', l.main !== 'none' && l.inverse === 'none', JSON.stringify(l));
    await p.evaluate(() => window.darkmode.set('dark'));
    l = await logo(p);
    check('logo: dark scheme shows the inverse logo', l.main === 'none' && l.inverse !== 'none', JSON.stringify(l));
  });

  await scenario({ colorScheme: 'dark', javaScriptEnabled: false }, async p => {
    await p.goto(base + '/');
    const l = await logo(p);
    check('logo: no JavaScript + OS dark shows the inverse logo', l.main === 'none' && l.inverse !== 'none', JSON.stringify(l));
  });

  return JSON.stringify(results);
}
