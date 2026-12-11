// playwright-cli run-code: the colour pairs axe flags (color-contrast violations) on each variant page,
// to validate the static report. Placeholder AXE_PATH is filled by the caller.
async main => {
  const pages = [];
  for (const s of ['gt-light-blue', 'dm-white-green', 'kj-white-red']) {
    for (const v of ['light', 'designer', 'contrast']) pages.push(`${s}.${v}`);
  }
  pages.push('fuse-light.light', 'fuse-light.contrast');
  const ctx = await main.context().browser().newContext({ viewport: { width: 1280, height: 900 } });
  const page = await ctx.newPage();
  const rows = [];
  for (const name of pages) {
    await page.goto(`http://127.0.0.1:8471/auto/${name}.html`);
    await page.waitForLoadState('networkidle');
    await page.addScriptTag({ path: 'AXE_PATH' });
    const r = await page.evaluate(async () => {
      const res = await window.axe.run(document, { runOnly: ['color-contrast'] });
      const pair = (n) => {
        const d = n.any[0]?.data ?? {};
        return { fg: d.fgColor, bg: d.bgColor, ratio: d.contrastRatio, target: String(n.target[0]) };
      };
      return {
        violations: res.violations.flatMap((x) => x.nodes).map(pair),
        incomplete: res.incomplete.flatMap((x) => x.nodes).length,
      };
    });
    rows.push({ page: name, ...r });
  }
  await ctx.close();
  return JSON.stringify(rows);
}
