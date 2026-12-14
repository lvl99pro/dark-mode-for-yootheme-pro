// Capture from inside the customizer (v2), end to end, after fixtures reset (no capture yet):
// pick another style in Style without saving, "Settings > Dark Mode > Capture", leave without saving.
// The main style on disk must stay untouched and the capture must be paired at once.
// Placeholders filled by run.sh: CMS (wordpress|joomla), BASE_URL, THEME_ID, EXTENSION_ID, TOGGLE_URL.
async main => {
  const cms = 'CMS';
  const base = 'BASE_URL';
  const toggleUrl = base + 'TOGGLE_URL';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const browser = main.context().browser();
  const wp = cms === 'wordpress';
  // Own tab: closing it skips the customizer's "leave page?" prompt (beforeunload).
  const page = await main.context().newPage();

  const adminPage = wp
    ? `${base}/wp-admin/themes.php?page=yoolab-darkmode`
    : `${base}/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=EXTENSION_ID`;
  const link = (html, id) => (html.match(new RegExp(`<link[^>]*id="${id}"[^>]*>`)) || [''])[0];
  const href = tag => (tag.match(/href="([^"]+)"/) || [, ''])[1].replace(/&amp;/g, '&');
  const resolve = url => (url.startsWith('http') ? url : base.replace(/(https?:\/\/[^/]+).*/, '$1') + url);

  async function bodyColor(colorScheme) {
    const ctx = await browser.newContext({ colorScheme });
    try {
      const p = await ctx.newPage();
      await p.goto(toggleUrl);
      return await p.evaluate(() => getComputedStyle(document.body).color);
    } finally {
      await ctx.close();
    }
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

    const before = await (await page.request.get(toggleUrl)).text();
    const baseHref = resolve(href(link(before, 'darkmode-base') || (before.match(/<link[^>]*theme\.[0-9]+\.css[^>]*>/) || [''])[0]));
    const baseCss = await (await page.request.get(baseHref)).text();

    const site = encodeURIComponent(toggleUrl);
    await page.setViewportSize({ width: 1400, height: 900 });
    await page.goto(wp
      ? `${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&section=styler&site=${site}`
      : `${base}/administrator/index.php?option=com_ajax&p=customizer&templateStyle=THEME_ID&format=html&section=styler&site=${site}`);
    // The style list loads after the current style: wait for both before picking another one.
    await page.waitForFunction(() => {
      const s = window.yootheme?.store?.defineStore?.('Styler')();
      return s?.style?.id && s.styles?.length > 1;
    }, null, { timeout: 60000 });

    // Another variant of the current style (a dark background when there is one), picked in the UI.
    const pick = await page.evaluate(() => {
      const s = window.yootheme.store.defineStore('Styler')();
      const current = s.styles.find(x => x.id === s.style.id);
      const others = s.styles.filter(x => x.id !== s.style.id);
      const target = others.find(x => x.style === current?.style && String(x.background).includes('dark'))
        ?? others.find(x => x.style === current?.style) ?? others[0];
      return { current: current?.name ?? s.style.id, target: target.name, id: target.id };
    });
    await page.getByText(pick.current, { exact: true }).first().click();
    await page.getByText(pick.target, { exact: true }).first().click();
    await page.waitForFunction(id => window.yootheme.store.defineStore('Styler')().style.id === id, pick.id, { timeout: 30000 });
    await page.waitForFunction(() => document.querySelector('iframe')?.contentDocument?.getElementById('theme-style')?.tagName === 'STYLE', null, { timeout: 60000 });

    await page.getByText('Back', { exact: true }).first().click();
    await page.getByText('Settings', { exact: true }).first().click();
    const item = page.getByText('Dark Mode', { exact: true }).last();
    await item.waitFor({ timeout: 15000 });
    check('customizer: "Dark Mode" listed under Settings', await item.isVisible(), 'menu item missing');
    await item.click();

    let captureRequest = null;
    page.on('request', r => { if (/darkmode(%2F|\/)capture/.test(r.url())) captureRequest = { url: r.url(), method: r.method() }; });
    await page.locator('[data-darkmode-capture]').click();
    await page.waitForSelector('[data-darkmode-done], [data-darkmode-error]', { timeout: 60000 });
    const panel = await page.locator('[data-darkmode-capture]').locator('xpath=..').innerText();
    check('customizer: capture succeeds and names the picked style', panel.includes('Captured.') && panel.includes(pick.target), panel.slice(0, 400));
    await page.close({ runBeforeUnload: false }); // leave without saving

    const html = await (await main.context().request.get(toggleUrl)).text();
    const alt = link(html, 'darkmode-alt');
    check('front: the captured sheet is linked for the dark scheme', alt.includes('media="(prefers-color-scheme: dark)"'), alt || 'no darkmode-alt link');

    const altCss = alt ? await (await main.context().request.get(resolve(href(alt)))).text() : '';
    const relative = (altCss.match(/url\((?!\s*["']?(?:data:|https?:|\/|#))[^)]*\)/g) || []);
    check('alt sheet: YOOtheme header, Google Fonts made local, no relative url()',
      altCss.startsWith('/* YOOtheme Pro v') && altCss.includes('(captured by Dark Mode)') && !/@import[^;]*fonts\.googleapis/.test(altCss) && relative.length === 0,
      `${altCss.slice(0, 90)} relative=${relative.slice(0, 2)}`);
    const font = (altCss.match(/url\(([^)]+\.woff2)\)/) || [, ''])[1];
    const fontStatus = font ? (await main.context().request.get(resolve(font))).status() : 0;
    check('alt sheet: a font it references loads', !font || fontStatus === 200, `${font} -> ${fontStatus}`);

    const baseAfter = await (await main.context().request.get(baseHref)).text();
    check('the main style on disk is untouched (nothing saved)', baseAfter === baseCss, `${baseCss.length} -> ${baseAfter.length} bytes`);

    const [light, dark] = [await bodyColor('light'), await bodyColor('dark')];
    check('front: the dark scheme renders the captured style', light !== dark, `light ${light} / dark ${dark}`);

    const admin = await main.context().newPage();
    try {
      await admin.goto(adminPage);
      const text = await (wp ? admin.locator('.wrap') : admin.locator('[data-darkmode-styles] tr[data-style="THEME_ID"]')).innerText();
      check('admin: paired at once, no switch-back step', !text.includes('still the captured one') && text.includes(pick.target), text.slice(0, 300));
    } finally {
      await admin.close();
    }

    // The route refuses a post without the customizer's CSRF token, and keeps the capture.
    if (captureRequest) {
      const res = await main.context().request.post(captureRequest.url, { multipart: { base: 'light', style: 'forged' } });
      const altAfter = await (await main.context().request.get(resolve(href(alt)))).text();
      check('route: refused without the CSRF token, capture unchanged', res.status() >= 400 && altAfter === altCss, `status ${res.status()}`);
    } else {
      check('route: refused without the CSRF token, capture unchanged', false, 'capture request not seen');
    }
  } catch (e) {
    check('scenario completed', false, e.message);
  } finally {
    if (!page.isClosed()) await page.close({ runBeforeUnload: false });
  }

  return JSON.stringify(results);
}
