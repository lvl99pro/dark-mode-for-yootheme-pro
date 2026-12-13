// Per-element dark images on the front end (fixtures darkimages: synthetic sheet + test page with
// image/panel elements; see darkImageNodes in fixtures.php). Fresh context per scenario.
// Placeholders filled by run.sh: CMS (wordpress|joomla), BASE_URL, THEME_ID, TOGGLE_URL.
async page => {
  const cms = 'CMS';
  const base = 'BASE_URL';
  const url = base + 'TOGGLE_URL';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const browser = page.context().browser();

  async function scenario(options, init, fn) {
    // Reduced motion: switches apply synchronously (no cross-fade); header.e2e.js covers the fade.
    const ctx = await browser.newContext({ reducedMotion: 'reduce', ...options });
    if (init) await ctx.addInitScript(init);
    const p = await ctx.newPage();
    try { await fn(p); } finally { await ctx.close(); }
  }

  // Scrolls every test image into view (they are lazy), waits for them, reports what is shown.
  const probe = p => p.evaluate(async () => {
    const imgs = [...document.querySelectorAll('img')].filter(i => /^e2e-/.test(i.alt));
    for (const i of imgs) {
      i.scrollIntoView();
      await new Promise(r => (i.complete && i.naturalWidth ? r() : (i.addEventListener('load', r, { once: true }), setTimeout(r, 3000))));
    }
    const kind = u => (/logo-dark\.svg/.test(u) ? 'svg' : /hero-dark/.test(u) ? 'dark' : /hero-light/.test(u) ? 'light' : '?');
    return {
      scheme: document.documentElement.getAttribute('data-color-scheme'),
      shown: Object.fromEntries(imgs.map(i => [i.alt, kind(i.currentSrc)])),
      loaded: imgs.every(i => i.naturalWidth > 0),
      fetched: performance.getEntriesByType('resource').map(e => e.name),
    };
  });

  // 1. Markup, straight from the server.
  await scenario({ colorScheme: 'light' }, null, async p => {
    await p.goto(url);
    const m = await p.evaluate(() => Object.fromEntries([...document.querySelectorAll('img')].filter(i => /^e2e-/.test(i.alt)).map(i => [i.alt, {
      src: i.getAttribute('data-darkmode-src'),
      sources: [...(i.parentElement.tagName === 'PICTURE' ? i.parentElement.querySelectorAll('source') : [])].map(s => s.getAttribute('data-darkmode-srcset')),
    }])));
    check('markup: four test images rendered', Object.keys(m).length === 4, JSON.stringify(Object.keys(m)));
    check('markup: image element carries its dark JPEG (resized by YOOtheme)', /hero-dark/.test(m['e2e-jpg']?.src) && /thumbnail=800,400/.test(m['e2e-jpg']?.src), JSON.stringify(m['e2e-jpg']));
    check('markup: WebP <source> carries the dark srcset', (m['e2e-jpg']?.sources || []).some(s => /hero-dark.*webp/.test(s || '')), JSON.stringify(m['e2e-jpg']));
    check('markup: same light image, other element, own dark SVG', /logo-dark\.svg$/.test(m['e2e-svg']?.src || ''), JSON.stringify(m['e2e-svg']));
    check('markup: light <source>s get an empty dark srcset next to a dark SVG', (m['e2e-svg']?.sources || []).length > 0 && m['e2e-svg'].sources.every(s => s === ''), JSON.stringify(m['e2e-svg']));
    check('markup: panel image carries its dark image', /hero-dark/.test(m['e2e-panel']?.src || ''), JSON.stringify(m['e2e-panel']));
    check('markup: image without a dark image is untouched', m['e2e-plain'] && m['e2e-plain'].src === null && m['e2e-plain'].sources.every(s => s === null), JSON.stringify(m['e2e-plain']));
  });

  const expectDark = { 'e2e-jpg': 'dark', 'e2e-svg': 'svg', 'e2e-panel': 'dark', 'e2e-plain': 'light' };
  const expectLight = { 'e2e-jpg': 'light', 'e2e-svg': 'light', 'e2e-panel': 'light', 'e2e-plain': 'light' };
  const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

  // 2. Saved choice "dark" (set before any script runs, as a returning visitor has it).
  await scenario({ colorScheme: 'light' }, () => localStorage.setItem('darkmode', 'dark'), async p => {
    await p.goto(url);
    const s = await probe(p);
    check('pref dark: dark images shown, plain image unchanged', s.scheme === 'dark' && same(s.shown, expectDark), JSON.stringify(s.shown));
    check('pref dark: every image loaded (no broken swap)', s.loaded);
    // The 800px element's light files must never be requested (lazy images are swapped before fetch).
    const light800 = s.fetched.filter(u => /hero-light/.test(u) && /thumbnail=(800,400|1024,512|1366,683)|hero-light\.jpg&type=webp/.test(u));
    check('pref dark: light files of swapped images not downloaded', light800.length === 0, light800.join(' | '));
  });

  // 3. Auto + OS dark.
  await scenario({ colorScheme: 'dark' }, null, async p => {
    await p.goto(url);
    const s = await probe(p);
    check('auto + OS dark: dark images shown', s.scheme === 'dark' && same(s.shown, expectDark), JSON.stringify(s.shown));
  });

  // 4. Light, then the visitor switches to dark and back.
  await scenario({ colorScheme: 'light' }, null, async p => {
    await p.goto(url);
    const s = await probe(p);
    check('auto + OS light: light images shown, no dark file downloaded', same(s.shown, expectLight) && !s.fetched.some(u => /hero-dark|logo-dark/.test(u)), JSON.stringify(s.shown));
    await p.evaluate(() => window.darkmode.set('dark'));
    const d = await probe(p);
    check('switch to dark: images swap live', same(d.shown, expectDark) && d.loaded, JSON.stringify(d.shown));
    await p.evaluate(() => window.darkmode.set('light'));
    const l = await probe(p);
    check('switch back to light: original images return', same(l.shown, expectLight) && l.loaded, JSON.stringify(l.shown));
  });

  // 5. Builder: editing an Image element shows the new field right after "Image" (nothing saved).
  const tab = await page.context().newPage();
  try {
    const [adminUrl, user, pass, submit] = cms === 'wordpress'
      ? [`${base}/wp-admin/`, '#user_login', '#user_pass', '#wp-submit']
      : [`${base}/administrator/index.php`, '#mod-login-username', '#mod-login-password', '#btn-login-submit'];
    await tab.goto(adminUrl);
    if (await tab.locator(user).count()) {
      await tab.fill(user, 'admin');
      await tab.fill(pass, 'yootheme-local-123');
      await tab.click(submit);
      await tab.locator(user).waitFor({ state: 'detached', timeout: 30000 });
    }
    const site = encodeURIComponent(url);
    await tab.setViewportSize({ width: 1400, height: 900 });
    await tab.goto(cms === 'wordpress'
      ? `${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&section=builder&site=${site}`
      : `${base}/administrator/index.php?option=com_ajax&p=customizer&templateStyle=THEME_ID&format=html&section=builder&site=${site}`);
    await tab.getByRole('link', { name: 'Add Element', exact: true }).last().waitFor({ timeout: 30000 });
    await tab.locator('.yo-builder-element').filter({ hasText: /^\s*Image\s*$/ }).first().locator(':scope > a[aria-label="Edit"]').click();
    const field = tab.locator('.yo-sidebar .yo-sidebar-subheading').filter({ hasText: /^\s*Dark Mode Image\s*$/i });
    await field.first().waitFor({ timeout: 15000 });
    const labels = (await tab.locator('.yo-sidebar .yo-sidebar-subheading').allTextContents()).map(t => t.trim().toLowerCase()).filter(Boolean);
    const i = labels.indexOf('image');
    check('builder: "Dark Mode Image" field right after "Image"', i >= 0 && labels[i + 1] === 'dark mode image', JSON.stringify(labels.slice(0, 6)));
    const value = await tab.locator('.yo-sidebar input[type="text"], .yo-sidebar input:not([type])').evaluateAll(els => els.map(e => e.value));
    check('builder: field shows the stored dark image path', value.some(v => /hero-dark\.jpg$/.test(v)), JSON.stringify(value));
  } catch (e) {
    check('builder: Image element settings open', false, e.message.split('\n')[0]);
  } finally {
    await tab.close({ runBeforeUnload: false });
  }

  return JSON.stringify(results);
}
