// Builder UI checks in the real YOOtheme customizer: find the element in the library, insert it,
// edit its fields, save the layout, and read the result back from the public page.
// Needs an active capture (run.sh loads the synthetic fixture first) and a test page holding two
// toggles. Placeholders filled by run.sh: CMS (wordpress|joomla), BASE_URL, THEME_ID, TOGGLE_URL.
async main => {
  const cms = 'CMS';
  const base = 'BASE_URL';
  const toggleUrl = base + 'TOGGLE_URL';
  const title = 'Color Scheme Toggle';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  // Own tab: closing it skips the customizer's "leave page?" prompt (beforeunload), which would
  // otherwise block playwright-cli as a modal state.
  const page = await main.context().newPage();

  try {
    // Log in only when the admin asks for it (the session may already hold a login cookie).
    const [adminUrl, user, pass, submit] = cms === 'wordpress'
      ? [`${base}/wp-admin/`, '#user_login', '#user_pass', '#wp-submit']
      : [`${base}/administrator/index.php`, '#mod-login-username', '#mod-login-password', '#btn-login-submit'];
    await page.goto(adminUrl);
    if (await page.locator(user).count()) {
      await page.fill(user, 'admin');
      await page.fill(pass, 'yootheme-local-123');
      await page.click(submit);
      await page.locator(user).waitFor({ state: 'detached', timeout: 30000 });
    }

    const count = (html, re) => (html.match(re) || []).length;
    const frontBefore = await (await page.request.get(toggleUrl)).text();
    const site = encodeURIComponent(toggleUrl);
    const customizer = cms === 'wordpress'
      ? `${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&section=builder&site=${site}`
      : `${base}/administrator/index.php?option=com_ajax&p=customizer&templateStyle=THEME_ID&format=html&section=builder&site=${site}`;
    await page.setViewportSize({ width: 1400, height: 900 });
    await page.goto(customizer);
    // Each card has an "Add Element" link that inserts right after it: the last one appends.
    const addElement = page.getByRole('link', { name: 'Add Element', exact: true }).last();
    await addElement.waitFor({ timeout: 30000 });
    const preview = page.frameLocator('iframe').first();
    await preview.locator('[data-darkmode-toggle]').first().waitFor({ timeout: 30000 });

    // The head tags stay out of the customizer preview (it renders the theme sheet as edited).
    const headInPreview = await preview.locator('#darkmode-alt, #darkmode-base').count();
    check('customizer preview: no scheme-switching head tags', headInPreview === 0, `${headInPreview} tag(s)`);

    const elements = `.yo-builder-element:has(:text-is("${title}"))`;
    const total = await page.locator(elements).count();
    const previewTotal = await preview.locator('[data-darkmode-toggle]').count();

    await addElement.click();
    await page.getByRole('searchbox').first().fill('Color Scheme');
    // UIkit inlines the library icon (uk-svg) only after fetching the SVG file.
    const icon = page.getByRole('img', { name: title });
    await icon.waitFor({ timeout: 10000 });
    const iconLoaded = await icon.evaluate(el => el.tagName.toLowerCase() === 'svg' && !!el.querySelector('path'));
    check('library: element listed with its icon', iconLoaded, 'icon not inlined');
    await icon.locator('xpath=..').locator('a').first().click();

    await page.locator(elements).nth(total).waitFor({ timeout: 10000 });
    await preview.locator('[data-darkmode-toggle]').nth(previewTotal).waitFor({ timeout: 10000 });
    check('builder: element inserted from the library (layout and preview)', true);
    await page.locator(elements).last().locator(':scope > a[aria-label="Edit"]').click();

    // Settings tab: style switch and the "Show labels" enable rule.
    const style = page.locator('select:has(option:text-is("Three buttons"))').first();
    await style.waitFor({ timeout: 10000 });
    const showLabels = page.getByRole('checkbox', { name: 'Show labels' });
    const disabledForIcon = await showLabels.isDisabled();
    await style.selectOption({ label: 'Three buttons' });
    const enabledForButtons = await showLabels.isEnabled();
    check('settings: "Show labels" only enabled for three buttons', disabledForIcon && enabledForButtons, JSON.stringify({ disabledForIcon, enabledForButtons }));

    // Labels tab: the edit reaches the live preview before saving.
    await page.getByRole('link', { name: 'Labels', exact: true }).click();
    await page.getByRole('textbox', { name: 'Dark label' }).fill('Night UI');
    await page.keyboard.press('Tab');
    const live = await preview.getByText('Night UI', { exact: true }).first().waitFor({ timeout: 15000 }).then(() => true, () => false);
    check('preview: edited label rendered live', live, 'label not in the preview');

    const save = page.getByRole('button', { name: 'Save Layout' });
    await save.click();
    const saved = await save.waitFor({ state: 'hidden', timeout: 15000 }).then(() => true, () => false);
    check('builder: layout saved', saved, 'Save Layout still visible');

    // Public page: the saved element renders as three buttons with the new label.
    const html = await (await page.request.get(toggleUrl)).text();
    const toggles = [count(frontBefore, /data-darkmode-toggle/g), count(html, /data-darkmode-toggle/g)];
    const groups = [count(frontBefore, /role="radiogroup"/g), count(html, /role="radiogroup"/g)];
    check('front: saved element rendered as three buttons (one more toggle, one more radiogroup)', toggles[1] === toggles[0] + 1 && groups[1] === groups[0] + 1, JSON.stringify({ toggles, groups }));
    check('front: edited label published', html.includes('Night UI') && !frontBefore.includes('Night UI'), 'label missing or already present');
  } catch (error) {
    check('builder: flow completed', false, String(error.message || error).split('\n')[0]);
  } finally {
    await page.close().catch(() => {});
  }

  return JSON.stringify(results);
}
