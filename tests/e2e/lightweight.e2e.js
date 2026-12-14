// Lightweight mode (M2), end to end through the real admin screen, after fixtures synthetic:
// pairing on the first admin view (no false "saved again" warning), "Use lightweight mode", the
// front end with the colour diff over the base sheet, then "Use the full sheet".
// Placeholders filled by run.sh: CMS (wordpress|joomla), BASE_URL, THEME_ID, EXTENSION_ID, TOGGLE_URL.
async main => {
  const cms = 'CMS';
  const base = 'BASE_URL';
  const toggleUrl = base + 'TOGGLE_URL';
  const DARK = 'rgb(16, 18, 20)'; // html background in the synthetic alternate sheet
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const browser = main.context().browser();
  const page = await main.context().newPage();

  const wp = cms === 'wordpress';
  const adminPage = wp
    ? `${base}/wp-admin/themes.php?page=yoolab-darkmode`
    : `${base}/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=EXTENSION_ID`;
  const statusText = () => (wp ? page.locator('.wrap') : page.locator('[data-darkmode-styles] tr[data-style="THEME_ID"]')).innerText();
  const button = mode => (wp ? page.locator(`button[name="mode"][value="${mode}"]`) : page.locator(`button[value="${mode === 'diff' ? 'lightweight' : 'full'}:THEME_ID"]`));
  const altLink = html => (html.match(/<link[^>]*id="darkmode-alt"[^>]*>/) || [''])[0];

  const probe = p => p.evaluate(() => ({
    scheme: document.documentElement.getAttribute('data-color-scheme'),
    base: document.getElementById('darkmode-base')?.media,
    alt: document.getElementById('darkmode-alt')?.media,
    bg: getComputedStyle(document.documentElement).backgroundColor,
  }));

  async function scenario(options, fn) {
    // Reduced motion: switches apply synchronously (no cross-fade); header.e2e.js covers the fade.
    const ctx = await browser.newContext({ reducedMotion: 'reduce', ...options });
    const p = await ctx.newPage();
    try { await fn(p); } finally { await ctx.close(); }
  }

  try {
    const [adminUrl, user, pass, submit] = wp
      ? [`${base}/wp-admin/`, '#user_login', '#user_pass', '#wp-submit']
      : [`${base}/administrator/index.php`, '#mod-login-username', '#mod-login-password', '#btn-login-submit'];
    await page.goto(adminUrl);
    if (await page.locator(user).count()) {
      await page.fill(user, 'admin');
      await page.fill(pass, 'yootheme-local-123');
      await page.click(submit);
      await page.locator(user).waitFor({ state: 'detached', timeout: 30000 });
    }

    // First admin view after the switch-back: the capture is paired with the current main style.
    await page.goto(adminPage);
    let text = await statusText();
    check('admin: no false "saved again" warning right after the switch-back', !text.includes('saved again'), text.slice(0, 300));
    check('admin: "Use lightweight mode" offered once the main style is back', await button('diff').count() === 1, 'button missing');

    await Promise.all([page.waitForNavigation(), button('diff').click()]);
    text = wp ? await statusText() : await page.locator('#system-message-container').innerText();
    check('admin: lightweight mode turned on', text.includes('Lightweight mode is on'), text.slice(0, 300));

    const html = await (await page.request.get(toggleUrl)).text();
    const link = altLink(html);
    check('front: the diff sheet is linked with data-mode="diff"', /\.alt\.diff\.css/.test(link) && link.includes('data-mode="diff"'), link);
    const href = (link.match(/href="([^"]+)"/) || [])[1]?.replace(/&amp;/g, '&');
    // run-code has no URL global: hrefs are absolute or root-relative here.
    const diff = href ? await (await page.request.get(/^https?:/.test(href) ? href : base + href)).text() : '';
    check('front: the diff holds only changed colours, scoped to the alternate scheme',
      diff.includes('html:not([data-color-scheme="light"]){background:#101214') && !/font-family|padding|margin/.test(diff),
      diff.slice(0, 300));

    await scenario({ colorScheme: 'dark' }, async p => {
      await p.goto(toggleUrl);
      const s = await probe(p);
      check('auto + OS dark: diff on, base sheet stays on', s.scheme === 'dark' && s.alt === 'all' && s.base === 'all' && s.bg === DARK, JSON.stringify(s));
      await p.evaluate(() => window.darkmode.set('light'));
      const s2 = await probe(p);
      check('explicit light over OS dark: diff off', s2.alt === 'not all' && s2.base === 'all' && s2.bg !== DARK, JSON.stringify(s2));
    });

    await scenario({ colorScheme: 'light' }, async p => {
      await p.goto(toggleUrl);
      const s = await probe(p);
      check('auto + OS light: diff off', s.scheme === 'light' && s.alt === 'not all' && s.bg !== DARK, JSON.stringify(s));
      await p.locator('#e2e-icon [data-darkmode-cycle]').click(); // auto -> light
      await p.locator('#e2e-icon [data-darkmode-cycle]').click(); // light -> dark
      const s2 = await probe(p);
      check('toggle: dark turns the diff on', s2.scheme === 'dark' && s2.alt === 'all' && s2.base === 'all' && s2.bg === DARK, JSON.stringify(s2));
    });

    await scenario({ colorScheme: 'dark', javaScriptEnabled: false }, async p => {
      await p.goto(toggleUrl);
      const s = await probe(p);
      check('no JavaScript + OS dark: the media query alone applies the diff', s.bg === DARK && s.scheme === null, JSON.stringify(s));
    });

    await scenario({ colorScheme: 'light', javaScriptEnabled: false }, async p => {
      await p.goto(toggleUrl);
      const s = await probe(p);
      check('no JavaScript + OS light: base only', s.bg !== DARK, JSON.stringify(s));
    });

    // Back to the full alternate sheet.
    await page.goto(adminPage);
    await Promise.all([page.waitForNavigation(), button('full').click()]);
    const after = altLink(await (await page.request.get(toggleUrl)).text());
    check('admin: "Use the full sheet" links the full alternate sheet again', /\.alt\.css/.test(after) && !after.includes('data-mode'), after);
  } catch (error) {
    check('lightweight: flow completed', false, String(error.message || error).split('\n')[0]);
  } finally {
    await page.close().catch(() => {});
  }

  return JSON.stringify(results);
}
