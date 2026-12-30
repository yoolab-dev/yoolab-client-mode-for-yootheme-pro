// Visitor flow: a page a hostile client filled in (attack.py plant). Every attack calls alert() with its own number.
async page => {
  const joomla = 'CMS' !== 'wordpress'; // CMS, PORT and PID are filled in by run.sh
  const base = 'http://localhost:PORT';
  const site = joomla ? `${base}/index.php?option=com_content&view=article&id=PID` : `${base}/client-page/`;
  // Places that show the saved HTML instead of the builder's page.
  const lists = joomla ? ['/index.php?option=com_content&view=category&layout=blog&id=2'] : ['/?s=headline', '/feed/?post_type=page'];
  const results = [];
  const check = (name, pass, detail = '') => results.push(`${pass ? 'PASS' : 'FAIL'}  ${name}${pass ? '' : '  -> ' + String(detail).slice(0, 300)}`);
  const wait = ms => page.waitForTimeout(ms);
  // A real dialog would end playwright-cli's run-code, so alert() only takes notes.
  await page.addInitScript(() => { window.ran = []; window.alert = number => window.ran.push(number); });
  const ran = () => page.evaluate(() => (window.ran ?? []).splice(0).join());
  await page.context().clearCookies();
  await page.goto(site); await wait(1000);
  let found = await ran();
  check('no script runs in the page', found === '', found);
  const scripts = () => page.locator('a[href]').evaluateAll(links => links.filter(a => ['javascript:', 'data:', 'vbscript:'].includes(a.protocol)).map(a => a.outerHTML));
  const links = await scripts();
  check('no script link in the page', links.length === 0, links);

  const items = page.locator('.el-item a[data-caption]');
  const count = await items.count();
  check('the gallery is there', count === 9, count);
  for (let i = 0; i < count; i++) {
    await items.nth(i).click(); await wait(900);
    const caption = page.locator('.uk-lightbox.uk-open .uk-lightbox-caption');
    const text = await caption.evaluate(e => e.textContent).catch(() => '');
    const live = await caption.locator('img, [onerror]').count();
    found = await ran();
    const last = i === count - 1;
    check(last ? 'a normal caption shows as typed' : `caption ${i} is only text`, found === '' && live === 0
      && (last ? text.includes('Tom & "Ann" <3') && text.includes('A bold caption, 1 < 2') : text.includes('onerror=alert')), `ran: ${found}, tags: ${live}, text: ${text}`);
    await page.keyboard.press('Escape'); await wait(500);
  }

  for (const list of lists) {
    await page.goto(base + list).catch(() => {}); await wait(1000);
    found = await ran();
    const bad = await scripts();
    check(`no script and no script link in a list: ${list}`, found === '' && bad.length === 0, `ran: ${found}, links: ${bad}`);
  }
  return results.join('\n');
}
