// Joomla admin checks: capture through the plugin options page (one row per template style),
// token guard, remove. Placeholders filled by run.sh: THEME_ID, EXTENSION_ID, TOGGLE_URL.
async page => {
  const base = 'http://localhost:8090';
  const admin = base + '/administrator/index.php';
  const themeId = 'THEME_ID';
  const options = `${admin}?option=com_plugins&task=plugin.edit&extension_id=EXTENSION_ID`;
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const row = () => page.locator(`[data-darkmode-styles] tr[data-style="${themeId}"]`).innerText();
  const messages = () => page.locator('#system-message-container').innerText().catch(() => '');

  const inactive = await (await page.request.get(base + 'TOGGLE_URL')).text();
  check('front: toggle element not rendered before any capture', !inactive.includes('data-darkmode-toggle') && !inactive.includes('toggle.js'), 'toggle markup or script present');

  await page.goto(admin);
  await page.fill('#mod-login-username', 'admin');
  await page.fill('#mod-login-password', 'yootheme-local-123');
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);

  await page.goto(options);
  let text = await row();
  check('admin: options list the YOOtheme style with no capture', text.includes(`(id ${themeId})`) && text.includes('No alternate scheme captured'), text.slice(0, 160));

  const forged = await page.request.post(`${admin}?option=com_ajax&plugin=darkmode&group=system&format=raw`, {
    form: { darkmode_action: `capture:${themeId}` },
  });
  check('admin: capture without token is refused', forged.status() >= 400, `status ${forged.status()}`);

  await Promise.all([page.waitForNavigation(), page.locator(`button[value="capture:${themeId}"]`).click()]);
  text = await row();
  const msg = await messages();
  check('admin: capture succeeds and returns to the options page', msg.includes('Dark scheme captured') && page.url().includes('option=com_plugins'), `${page.url()} ${msg.slice(0, 160)}`);
  check('admin: warns while the main style is still the captured one', text.includes('still the captured one'), text.slice(0, 300));

  const home = await (await page.request.get(base + '/')).text();
  const altLink = (home.match(/<link[^>]*id="darkmode-alt"[^>]*>/) || [''])[0];
  check('front: alternate link printed after capture', altLink.includes('media="(prefers-color-scheme: dark)"'), altLink || 'no #darkmode-alt link');

  // The copy is served from another directory than YOOtheme's: relative font/image URLs must be rewritten.
  const altHref = ((home.match(/<link[^>]*id="darkmode-alt"[^>]*>/) || [''])[0].match(/href="([^"]+)"/) || [])[1]?.replace(/&amp;/g, '&');
  const copy = altHref ? await (await page.request.get(/^https?:/.test(altHref) ? altHref : base + altHref)).text() : '';
  const font = (copy.match(/url\((\/[^)'"]+\.woff2)/) || [])[1];
  const fontStatus = font ? (await page.request.get(base + font)).status() : 0;
  check('capture: no relative url() left, and a font from the copy loads', copy.length > 0 && !/url\(\s*['"]?\.\.\//.test(copy) && fontStatus === 200, JSON.stringify({ font, fontStatus }));

  await Promise.all([page.waitForNavigation(), page.locator(`button[value="remove:${themeId}"]`).click()]);
  text = await row();
  check('admin: remove succeeds', (await messages()).includes('Alternate scheme removed') && text.includes('No alternate scheme captured'), text.slice(0, 160));

  const after = await (await page.request.get(base + '/')).text();
  check('front: inert after remove (no darkmode markup)', !after.includes('darkmode-'), 'darkmode markup still present');

  return JSON.stringify(results);
}
