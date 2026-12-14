// Admin checks: capture through Appearance → Dark Mode, nonce guard, remove.
// Run by tests/e2e/run.sh with `playwright-cli run-code`; returns a JSON list of {name, pass, detail}.
async page => {
  const base = 'http://localhost:8080';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const wrap = () => page.locator('.wrap').innerText();

  await page.goto(`${base}/wp-login.php`);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'yootheme-local-123');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);

  const inactive = await (await page.request.get(base + 'TOGGLE_URL')).text();
  check('front: toggle element not rendered before any capture', !inactive.includes('data-darkmode-toggle') && !inactive.includes('toggle.js'), 'toggle markup or script present');

  await page.goto(`${base}/wp-admin/themes.php?page=yoolab-darkmode`);
  let text = await wrap();
  check('admin: page lists "no alternate scheme" after reset', text.includes('No alternate scheme captured yet'), text.slice(0, 120));

  // A POST without a nonce must be refused (CSRF guard).
  const forged = await page.request.post(`${base}/wp-admin/admin-post.php`, { form: { action: 'yoolab_darkmode_capture', base: 'light' } });
  const forgedBody = await forged.text();
  check('admin: capture without nonce is refused', forged.status() >= 400 || /link you followed has expired|not allowed/i.test(forgedBody), `status ${forged.status()}`);

  await Promise.all([page.waitForNavigation(), page.click('input[value="Capture current style"]')]);
  text = await wrap();
  check('admin: capture succeeds', text.includes('Alternate scheme captured'), text.slice(0, 160));
  check('admin: warns while the main style is still the captured one', text.includes('still the captured one'), text.slice(0, 300));
  check('admin: reports dark as the captured scheme for a light base', /Dark scheme captured from style/.test(text), text.slice(0, 300));

  const home = await (await page.request.get(`${base}/`)).text();
  check('front: alternate link printed after capture', /<link[^>]+id="darkmode-alt"[^>]+media="\(prefers-color-scheme: dark\)"/.test(home));

  // The copy is served from another directory than YOOtheme's: relative font/image URLs must be rewritten.
  const altHref = ((home.match(/<link[^>]*id="darkmode-alt"[^>]*>/) || [''])[0].match(/href="([^"]+)"/) || [])[1]?.replace(/&amp;/g, '&');
  const copy = altHref ? await (await page.request.get(/^https?:/.test(altHref) ? altHref : base + altHref)).text() : '';
  const font = (copy.match(/url\((\/[^)'"]+\.woff2)/) || [])[1];
  const fontStatus = font ? (await page.request.get(base + font)).status() : 0;
  check('capture: no relative url() left, and a font from the copy loads', copy.length > 0 && !/url\(\s*['"]?\.\.\//.test(copy) && fontStatus === 200, JSON.stringify({ font, fontStatus }));

  await Promise.all([page.waitForNavigation(), page.click('input[value="Remove alternate scheme"]')]);
  text = await wrap();
  check('admin: remove succeeds', text.includes('Alternate scheme removed') && text.includes('No alternate scheme captured yet'), text.slice(0, 160));

  const after = await (await page.request.get(`${base}/`)).text();
  check('front: inert after remove (no darkmode markup)', !after.includes('darkmode-'), 'darkmode markup still present');

  return JSON.stringify(results);
}
