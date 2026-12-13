// Native header option (fixtures header mode): the icon toggle in the desktop and mobile headers.
// Each scenario uses a fresh browser context (own storage, own viewport).
async page => {
  const base = 'BASE_URL';
  const cms = 'CMS';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });
  const browser = page.context().browser();

  async function scenario(options, fn) {
    const ctx = await browser.newContext({ reducedMotion: 'reduce', ...options });
    const p = await ctx.newPage();
    try { await fn(p); } finally { await ctx.close(); }
  }

  const header = (p, root) => p.evaluate(root => {
    const all = [...document.querySelectorAll('.darkmode-toggle--header')];
    const el = document.querySelector(root + ' .darkmode-toggle--header');
    return {
      count: all.length,
      found: !!el,
      wrap: el ? el.parentElement.className : null,
      visible: el ? !el.hidden && el.getBoundingClientRect().width > 0 : false,
      auto: el ? !!el.querySelector('.darkmode-toggle__icon--auto') : null,
    };
  }, root);

  const clicks = async (p, root, n) => {
    const seq = [];
    for (let i = 0; i < n; i++) {
      await p.click(root + ' .darkmode-toggle--header button');
      seq.push(await p.evaluate(() => document.documentElement.getAttribute('data-color-scheme-pref')));
    }
    return seq.join('>');
  };

  await scenario({ colorScheme: 'light', viewport: { width: 1280, height: 800 } }, async p => {
    await p.goto(base + '/');
    const h = await header(p, '.tm-header');
    check(`${cms} desktop: one toggle per header (desktop + mobile) in the page`, h.count === 2, JSON.stringify(h));
    check(`${cms} desktop: toggle in the header, laid out as a navbar item`, h.found && /\buk-navbar-item\b/.test(h.wrap), JSON.stringify(h));
    check(`${cms} desktop: visible once toggle.js runs, Auto offered`, h.visible && h.auto, JSON.stringify(h));
    const seq = await clicks(p, '.tm-header', 3);
    check(`${cms} desktop: clicks cycle light > dark > auto`, seq === 'light>dark>auto', seq);
  });

  await scenario({ colorScheme: 'light', viewport: { width: 390, height: 800 } }, async p => {
    await p.goto(base + '/');
    const h = await header(p, '.tm-header-mobile');
    check(`${cms} mobile: toggle in the mobile header, laid out as a navbar item`, h.found && /\buk-navbar-item\b/.test(h.wrap), JSON.stringify(h));
    check(`${cms} mobile: visible`, h.visible, JSON.stringify(h));
    const seq = await clicks(p, '.tm-header-mobile', 2);
    check(`${cms} mobile: clicks switch the scheme`, seq === 'light>dark', seq);
  });

  // With motion allowed: the switch cross-fades (view transition), and the DOM follows when it ends.
  await scenario({ colorScheme: 'light', reducedMotion: 'no-preference', viewport: { width: 1280, height: 800 } }, async p => {
    await p.goto(base + '/');
    await p.click('.tm-header .darkmode-toggle--header button'); // auto (light) -> light: same scheme, no fade
    const fade = await p.evaluate(async () => {
      if (!document.startViewTransition) return { supported: false };
      let started = 0;
      const original = document.startViewTransition.bind(document);
      document.startViewTransition = fn => { started++; return original(fn); };
      const changed = new Promise(r => document.addEventListener('darkmode:change', e => r(e.detail.scheme), { once: true }));
      document.querySelector('.tm-header .darkmode-toggle--header button').click();
      const event = await changed;
      return { supported: true, started, event, dom: document.documentElement.getAttribute('data-color-scheme') };
    });
    check(`${cms} fade: the switch runs through a view transition`, !fade.supported || fade.started === 1, JSON.stringify(fade));
    check(`${cms} fade: darkmode:change fires with the DOM already switched`, !fade.supported || (fade.event === 'dark' && fade.dom === 'dark'), JSON.stringify(fade));
  });

  return JSON.stringify(results);
}
