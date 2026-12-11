// playwright-cli run-code: axe colour-contrast and a full-page capture for every variant page.
// Placeholder AXE_PATH is filled by the caller.
async main => {
  const styles = ['gt-light-blue', 'dm-white-green', 'kj-white-red'];
  const variants = ['light', 'designer', 'invert', 'hybrid', 'contrast', 'vars-invert', 'vars-hybrid'];
  const ctx = await main.context().browser().newContext({ viewport: { width: 1280, height: 900 } });
  const page = await ctx.newPage();
  const rows = [];
  for (const s of styles) {
    for (const v of variants) {
      await page.goto(`http://127.0.0.1:8471/auto/${s}.${v}.html`);
      await page.waitForLoadState('networkidle');
      await page.addScriptTag({ path: 'AXE_PATH' });
      const r = await page.evaluate(async () => {
        const res = await window.axe.run(document, { runOnly: ['color-contrast'] });
        const nodes = (k) => res[k].reduce((n, x) => n + x.nodes.length, 0);
        const bg = getComputedStyle(document.documentElement).backgroundColor;
        const body = getComputedStyle(document.body);
        return { fail: nodes('violations'), pass: nodes('passes'), unsure: nodes('incomplete'), htmlBg: bg, bodyColor: body.color,
          worst: res.violations.flatMap(x => x.nodes).map(n => n.any[0]?.data?.contrastRatio).filter(Boolean).sort((a, b) => a - b).slice(0, 3) };
      });
      await page.screenshot({ path: `out/auto/${s}.${v}.png`, fullPage: true });
      rows.push({ style: s, variant: v, ...r });
    }
  }
  await ctx.close();
  return JSON.stringify(rows);
}
