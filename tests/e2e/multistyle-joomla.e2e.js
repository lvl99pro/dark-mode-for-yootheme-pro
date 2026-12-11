// Joomla, two YOOtheme template styles (fixtures multistyle: the second style has the synthetic
// capture, the default one has none). Every action on one style must leave the other untouched.
// The site renders a given style with ?templateStyle=<id> (Joomla SiteApplication).
// Placeholders filled by run.sh: THEME_ID (default style), SECOND_ID, EXTENSION_ID, TOGGLE_URL.
async main => {
  const base = 'http://localhost:8090';
  const admin = base + '/administrator/index.php';
  const options = `${admin}?option=com_plugins&task=plugin.edit&extension_id=EXTENSION_ID`;
  const first = 'THEME_ID';
  const second = 'SECOND_ID';
  const pageUrl = id => `${base}TOGGLE_URL&templateStyle=${id}`;
  const DARK = 'rgb(16, 18, 20)';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const browser = main.context().browser();
  const page = await main.context().newPage();

  const row = id => page.locator(`[data-darkmode-styles] tr[data-style="${id}"]`).innerText();
  const press = async value => {
    await Promise.all([page.waitForNavigation(), page.locator(`button[value="${value}"]`).click()]);
    return page.locator('#system-message-container').innerText().catch(() => '');
  };
  const altHref = async id => {
    const html = await (await page.request.get(pageUrl(id))).text();
    const link = (html.match(/<link[^>]*id="darkmode-alt"[^>]*>/) || [''])[0];
    return (link.match(/href="([^"]+)"/) || [])[1] || '';
  };

  try {
    await page.goto(admin);
    if (await page.locator('#mod-login-username').count()) {
      await page.fill('#mod-login-username', 'admin');
      await page.fill('#mod-login-password', 'yootheme-local-123');
      await page.click('#btn-login-submit');
      await page.locator('#mod-login-username').waitFor({ state: 'detached', timeout: 30000 });
    }

    await page.goto(options);
    let [r1, r2] = [await row(first), await row(second)];
    check('options: one row per YOOtheme style, each with its own status',
      r1.includes('No alternate scheme captured') && r2.includes('Dark scheme captured'), JSON.stringify([r1, r2]));
    check('options: lightweight offered only for the captured, switched-back style',
      await page.locator(`button[value="lightweight:${second}"]`).count() === 1
        && await page.locator(`button[value="lightweight:${first}"]`).count() === 0, 'buttons');

    let [h1, h2] = [await altHref(first), await altHref(second)];
    check('front: each style links only its own capture', h1 === '' && h2.includes(`/theme.${second}.alt.css`), JSON.stringify([h1, h2]));

    // Lightweight mode for the second style only.
    let msg = await press(`lightweight:${second}`);
    check('lightweight on for the second style', msg.includes('Lightweight mode is on'), msg.slice(0, 200));
    [h1, h2] = [await altHref(first), await altHref(second)];
    check('front: second style serves its diff, default style still inert', h1 === '' && h2.includes(`/theme.${second}.alt.diff.css`), JSON.stringify([h1, h2]));
    const diff = h2 ? await (await page.request.get(/^https?:/.test(h2) ? h2 : base + h2)).text() : '';
    check('diff: built against the second style\'s own base sheet', diff.includes('.uk-section-default{background:#101214}'), diff.slice(0, 300));

    const ctx = await browser.newContext({ colorScheme: 'dark' });
    const p = await ctx.newPage();
    await p.goto(pageUrl(second));
    const bg = await p.evaluate(() => getComputedStyle(document.documentElement).backgroundColor);
    await p.goto(pageUrl(first));
    const bgFirst = await p.evaluate(() => getComputedStyle(document.documentElement).backgroundColor);
    await ctx.close();
    check('OS dark: second style dark, default style unchanged', bg === DARK && bgFirst !== DARK, JSON.stringify({ bg, bgFirst }));

    // Capture for the default style: the second keeps its own state.
    msg = await press(`capture:${first}`);
    [r1, r2] = [await row(first), await row(second)];
    check('capture for the default style leaves the second style\'s lightweight mode on',
      msg.includes('captured') && r1.includes('Dark scheme captured') && r2.includes('Lightweight mode: on'), JSON.stringify([msg.slice(0, 120), r1, r2]));
    [h1, h2] = [await altHref(first), await altHref(second)];
    check('front: both styles active, each with its own sheet',
      h1.includes(`/theme.${first}.alt.css`) && h2.includes(`/theme.${second}.alt.diff.css`), JSON.stringify([h1, h2]));

    // Remove the second style's capture: the default style keeps its own.
    msg = await press(`remove:${second}`);
    [r1, r2] = [await row(first), await row(second)];
    check('remove for the second style keeps the default style\'s capture',
      r2.includes('No alternate scheme captured') && r1.includes('Dark scheme captured'), JSON.stringify([r1, r2]));
    [h1, h2] = [await altHref(first), await altHref(second)];
    const gone = (await page.request.get(`${base}/images/darkmode/theme.${second}.alt.diff.css`)).status();
    check('front: second style inert and its files deleted, default style still active',
      h2 === '' && gone === 404 && h1.includes(`/theme.${first}.alt.css`), JSON.stringify({ h1, h2, gone }));
  } catch (error) {
    check('multistyle: flow completed', false, String(error.message || error).split('\n')[0]);
  } finally {
    await page.close().catch(() => {});
  }

  return JSON.stringify(results);
}
