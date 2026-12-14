// Automatic variant, end to end, after fixtures reset (no capture yet):
// "Generate automatically" on the admin page, then "Generate again" from the customizer panel.
// The generated sheet must give a dark page with readable text, and the main style must stay untouched.
// Placeholders filled by run.sh: CMS (wordpress|joomla), BASE_URL, THEME_ID, EXTENSION_ID, TOGGLE_URL.
async main => {
  const cms = 'CMS';
  const base = 'BASE_URL';
  const toggleUrl = base + 'TOGGLE_URL';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const browser = main.context().browser();
  const wp = cms === 'wordpress';
  const page = await main.context().newPage();

  const adminPage = wp
    ? `${base}/wp-admin/themes.php?page=yoolab-darkmode`
    : `${base}/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=EXTENSION_ID`;
  const link = (html, id) => (html.match(new RegExp(`<link[^>]*id="${id}"[^>]*>`)) || [''])[0];
  const href = tag => (tag.match(/href="([^"]+)"/) || [, ''])[1].replace(/&amp;/g, '&');
  const label = loc => loc.evaluate(el => (el.tagName === 'INPUT' ? el.value : el.textContent));
  const resolve = url => (url.startsWith('http') ? url : base.replace(/(https?:\/\/[^/]+).*/, '$1') + url);

  // WCAG relative luminance and contrast of "rgb(a)(r, g, b…)" strings.
  const lum = c => {
    const [r, g, b] = (c.match(/[\d.]+/g) || [0, 0, 0]).slice(0, 3).map(v => {
      const s = Number(v) / 255;
      return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  };
  const contrast = (a, b) => (Math.max(lum(a), lum(b)) + 0.05) / (Math.min(lum(a), lum(b)) + 0.05);

  async function colours(colorScheme) {
    const ctx = await browser.newContext({ colorScheme });
    try {
      const p = await ctx.newPage();
      await p.goto(toggleUrl);
      return await p.evaluate(() => {
        const bg = [document.body, document.documentElement]
          .map(el => getComputedStyle(el).backgroundColor)
          .find(c => c && c !== 'rgba(0, 0, 0, 0)' && c !== 'transparent') ?? 'rgb(255, 255, 255)';
        return { bg, text: getComputedStyle(document.body).color };
      });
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

    // 1. Admin page: one click, no second style.
    await page.goto(adminPage);
    const button = wp
      ? page.locator('[data-darkmode-generate]')
      : page.locator('[data-darkmode-styles] tr[data-style="THEME_ID"] button[value="generate:THEME_ID"]');
    check('admin: "Generate automatically" offered before any capture', (await button.count()) === 1 && (await label(button)).includes('Generate automatically'),
      `count ${await button.count()}`);
    await Promise.all([page.waitForNavigation(), button.click()]);
    const notice = await page.locator(wp ? '.wrap' : '#system-message-container').innerText();
    check('admin: success message after generating', /generated from (your main style|")/i.test(notice), notice.slice(0, 300));

    const html = await (await main.context().request.get(toggleUrl)).text();
    const alt = link(html, 'darkmode-alt');
    check('front: the generated sheet is linked for the dark scheme', alt.includes('media="(prefers-color-scheme: dark)"'), alt || 'no darkmode-alt link');

    const [light, dark] = [await colours('light'), await colours('dark')];
    check('front: dark scheme has a dark background', lum(dark.bg) < 0.05 && lum(light.bg) > 0.18, `light ${light.bg} / dark ${dark.bg}`);
    check('front: body text contrast kept (>= 4.5:1 or as in light)',
      contrast(dark.text, dark.bg) >= Math.min(4.5, contrast(light.text, light.bg) - 0.1),
      `light ${contrast(light.text, light.bg).toFixed(2)} / dark ${contrast(dark.text, dark.bg).toFixed(2)}`);

    const baseAfter = await (await main.context().request.get(baseHref)).text();
    check('the main style on disk is untouched', baseAfter === baseCss, `${baseCss.length} -> ${baseAfter.length} bytes`);

    await page.goto(adminPage);
    const row = await (wp ? page.locator('.wrap') : page.locator('[data-darkmode-styles] tr[data-style="THEME_ID"]')).innerText();
    const again = await label(button);
    check('admin: status says generated, button says "Generate again"', /generated/i.test(row) && again.includes('Generate again') && !row.includes('still the captured one'), `${again} | ${row.slice(0, 300)}`);

    // 2. Customizer: Settings > Dark Mode > Generate again.
    const site = encodeURIComponent(toggleUrl);
    await page.setViewportSize({ width: 1400, height: 900 });
    await page.goto(wp
      ? `${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&site=${site}`
      : `${base}/administrator/index.php?option=com_ajax&p=customizer&templateStyle=THEME_ID&format=html&site=${site}`);
    await page.getByText('Settings', { exact: true }).first().click({ timeout: 60000 });
    await page.getByText('Dark Mode', { exact: true }).last().click({ timeout: 15000 });

    const generate = page.locator('[data-darkmode-generate]');
    // textContent: the customizer uppercases button labels with CSS.
    check('customizer: generate button says "Generate again"', (await label(generate)).includes('Generate again'), await label(generate));
    let generateRequest = null;
    page.on('request', r => { if (/darkmode(%2F|\/)generate/.test(r.url())) generateRequest = r.url(); });
    await generate.click();
    await page.waitForSelector('[data-darkmode-done], [data-darkmode-error]', { timeout: 60000 });
    const panel = await generate.locator('xpath=..').innerText();
    check('customizer: generate succeeds and shows the generated status', panel.includes('Generated from your saved main style') && /generated automatically/i.test(panel), panel.slice(0, 400));
    await page.close({ runBeforeUnload: false });

    const altCss = await (await main.context().request.get(resolve(href(link(await (await main.context().request.get(toggleUrl)).text(), 'darkmode-alt'))))).text();
    check('alt sheet: generated from the main sheet (same size order, no relative url())',
      altCss.length > baseCss.length * 0.9 && altCss.length < baseCss.length * 1.1 && !/url\((?!\s*["']?(?:data:|https?:|\/|#))/.test(altCss),
      `${baseCss.length} -> ${altCss.length} bytes`);

    // The route refuses a post without the customizer's CSRF token.
    if (generateRequest) {
      const res = await main.context().request.post(generateRequest);
      check('route: refused without the CSRF token', res.status() >= 400, `status ${res.status()}`);
    } else {
      check('route: refused without the CSRF token', false, 'generate request not seen');
    }
  } catch (e) {
    check('scenario completed', false, e.message);
  } finally {
    if (!page.isClosed()) await page.close({ runBeforeUnload: false });
  }

  return JSON.stringify(results);
}
