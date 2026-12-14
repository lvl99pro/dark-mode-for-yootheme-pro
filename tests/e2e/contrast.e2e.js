// Contrast check, end to end, after fixtures "lowcontrast" (a synthetic dark sheet whose
// .uk-text-emphasis and .uk-text-muted are near black on its near-black page):
// the admin page and the customizer panel must both list those pairs, read-only.
// Placeholders filled by run.sh: CMS (wordpress|joomla), BASE_URL, THEME_ID, EXTENSION_ID, TOGGLE_URL.
async main => {
  const cms = 'CMS';
  const base = 'BASE_URL';
  const toggleUrl = base + 'TOGGLE_URL';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const wp = cms === 'wordpress';
  const page = await main.context().newPage();

  const adminPage = wp
    ? `${base}/wp-admin/themes.php?page=yoolab-darkmode`
    : `${base}/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=EXTENSION_ID`;
  const link = (html, id) => (html.match(new RegExp(`<link[^>]*id="${id}"[^>]*>`)) || [''])[0];
  const href = tag => (tag.match(/href="([^"]+)"/) || [, ''])[1].replace(/&amp;/g, '&');
  const resolve = url => (url.startsWith('http') ? url : base.replace(/(https?:\/\/[^/]+).*/, '$1') + url);
  const pairs = async scope => scope.locator('[data-darkmode-contrast-pair]').evaluateAll(rows => rows.map(r => r.getAttribute('data-darkmode-contrast-pair')));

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

    const altHref = resolve(href(link(await (await page.request.get(toggleUrl)).text(), 'darkmode-alt')));
    const altBefore = await (await page.request.get(altHref)).text();

    // 1. Admin page: nothing computed until asked.
    await page.goto(adminPage);
    const run = wp ? page.locator('[data-darkmode-contrast-run]') : page.locator('tr[data-style="THEME_ID"] [data-darkmode-contrast-run]');
    check('admin: "Check contrast" offered, no report before it is asked', (await run.count()) === 1 && (await page.locator('[data-darkmode-contrast]').count()) === 0,
      `run ${await run.count()}, report ${await page.locator('[data-darkmode-contrast]').count()}`);

    await Promise.all([page.waitForNavigation(), run.click()]);
    const report = page.locator(wp ? '.wrap' : '#darkmode-contrast');
    const adminPairs = await pairs(report);
    const adminTotal = Number(await page.locator('[data-darkmode-contrast-total]').first().getAttribute('data-darkmode-contrast-total'));
    check('admin: report lists the unreadable emphasis and muted text', adminPairs.includes('#151515/#101214') && adminPairs.includes('#202020/#101214') && adminTotal >= 2,
      `total ${adminTotal}: ${adminPairs.slice(0, 6).join(', ')}`);
    const text = await report.innerText();
    check('admin: rows name the selectors and the main style ratio', text.includes('.uk-text-emphasis') && text.includes('.uk-text-muted') && /\d\.\d\d:1/.test(text),
      text.slice(0, 300));

    // 2. Customizer panel: the same pairs from the route.
    const site = encodeURIComponent(toggleUrl);
    await page.setViewportSize({ width: 1400, height: 900 });
    await page.goto(wp
      ? `${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&site=${site}`
      : `${base}/administrator/index.php?option=com_ajax&p=customizer&templateStyle=THEME_ID&format=html&site=${site}`);
    await page.getByText('Settings', { exact: true }).first().click({ timeout: 60000 });
    await page.getByText('Dark Mode', { exact: true }).last().click({ timeout: 15000 });

    let routeUrl = null;
    page.on('request', r => { if (/darkmode(%2F|\/)contrast/.test(r.url())) routeUrl = r.url(); });
    await page.locator('[data-darkmode-contrast-run]').click();
    await page.waitForSelector('[data-darkmode-contrast], [data-darkmode-error]', { timeout: 60000 });
    const panel = page.locator('[data-darkmode-contrast]');
    const panelTotal = Number(await panel.getAttribute('data-darkmode-contrast-total').catch(() => -1));
    const panelPairs = await pairs(panel);
    check('customizer: same total and pairs as the admin page', panelTotal === adminTotal && panelPairs.includes('#151515/#101214') && panelPairs.includes('#202020/#101214'),
      `admin ${adminTotal} / customizer ${panelTotal}: ${panelPairs.slice(0, 4).join(', ')}`);
    await page.close({ runBeforeUnload: false });

    // 3. Read-only: the alternate sheet is untouched; the route refuses a post without the CSRF token.
    const altAfter = await (await main.context().request.get(altHref)).text();
    check('the check changes nothing (alternate sheet byte-identical)', altAfter === altBefore, `${altBefore.length} -> ${altAfter.length} bytes`);
    if (routeUrl) {
      const res = await main.context().request.post(routeUrl);
      check('route: refused without the CSRF token', res.status() >= 400, `status ${res.status()}`);
    } else {
      check('route: refused without the CSRF token', false, 'contrast request not seen');
    }
  } catch (e) {
    check('scenario completed', false, e.message);
  } finally {
    if (!page.isClosed()) await page.close({ runBeforeUnload: false });
  }

  return JSON.stringify(results);
}
