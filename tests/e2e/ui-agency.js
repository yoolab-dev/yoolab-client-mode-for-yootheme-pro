// Agency flow: the checkbox is in the Advanced tab, is saved, and releases the element for the client.
async page => {
  const joomla = 'CMS' !== 'wordpress'; // CMS, PORT, PID, PLAIN, STYLE and SHOTS are filled in by run.sh
  const base = 'http://localhost:PORT';
  const site = joomla ? `${base}/index.php?option=com_content&view=article&id=PID` : `${base}/client-page/`;
  const login = joomla ? { url: '/administrator/index.php', user: '#mod-login-username', pass: '#mod-login-password', send: '#btn-login-submit' }
    : { url: '/wp-login.php', user: '#user_login', pass: '#user_pass', send: '#wp-submit' };
  const customizer = (joomla ? '/administrator/index.php?option=com_ajax&p=customizer&templateStyle=STYLE&format=html' : '/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer')
    + `&site=${encodeURIComponent(site)}`;
  const results = [], errs = [];
  const check = (name, pass, detail = '') => results.push(`${pass ? 'PASS' : 'FAIL'}  ${name}${pass ? '' : '  -> ' + String(detail).slice(0, 300)}`);
  const onError = e => errs.push(String(e).slice(0, 200)); page.on('pageerror', onError);
  page.on('dialog', d => d.accept().catch(() => {}));
  const wait = ms => page.waitForTimeout(ms);
  await page.context().clearCookies();
  await page.goto(base + login.url);
  await page.fill(login.user, 'admin'); await page.fill(login.pass, 'yootheme-local-123');
  await Promise.all([page.waitForNavigation(), page.click(login.send)]);
  await page.goto(base + customizer);
  await wait(5000);
  for (const m of await page.locator('.uk-modal.uk-open .uk-modal-close, .uk-modal.uk-open .uk-modal-close-default, .uk-modal.uk-open .uk-modal-close-full').all()) await m.click().catch(() => {});
  await wait(500);
  await page.getByText('Pages', { exact: true }).first().click(); await wait(1500);
  await page.getByRole('button', { name: 'Builder', exact: true }).click(); await wait(1500);
  check('agency keeps the structure buttons', await page.locator('.yo-builder-icon-delete').count() > 0);
  // The buttons YOOtheme shows on an element of the preview, a page inside an iframe.
  const previewButtons = async () => {
    for (const f of page.frames().slice(1)) {
      const element = f.locator('[data-id="page#0-0-0-0"][data-element]');
      if (await element.count().catch(() => 0) !== 1) continue;
      await page.mouse.move(2, 2); await element.hover(); await wait(1000);
      return f.locator('.yo-iconnav a, a:has(> [class*=yo-builder-button])').evaluateAll(els => els.filter(e => e.offsetParent).map(e => e.title).sort().join());
    }
    return 'no preview';
  };
  const buttons = await previewButtons();
  check('and all buttons of the preview', buttons === 'Add,Copy,Delete,Edit,Save in Library,Scroll into view', buttons);
  await page.locator('[data-id="page#0-0-0-1"] > a[aria-label=Edit]').click({ force: true }); await wait(1200);
  await page.getByText('Advanced', { exact: true }).locator('visible=true').last().click(); await wait(800);
  const box = page.getByText('Client can edit').locator('visible=true').locator('xpath=ancestor-or-self::label').locator('input');
  check('checkbox in the Advanced tab', await box.count() === 1, await box.count());
  await page.screenshot({ path: 'SHOTS/agency.png' });
  await box.check(); await wait(1200);
  await page.locator('.yo-sidebar-breadcrumb a').first().click(); await wait(800);
  const icons = await page.locator('.yo-builder .yoolab-client-icon').count();
  // Two marked elements and the one just marked, the released section, and the two elements that inherit from it.
  check('the pencil shows what is released, at once', icons === 6 && await page.locator('[data-id="page#0-0-0-1"] .yoolab-client-icon').count() === 1, icons);
  check('no dimming for the agency', await page.locator('.yo-builder-element-status-yoolab-locked').count() === 0);
  await page.screenshot({ path: 'SHOTS/agency-tree.png' });
  await page.locator('.yo-savebar .uk-button-primary').locator('visible=true').click(); await wait(2500);
  const plain = joomla ? `${base}/index.php?option=com_content&view=article&id=PLAIN` : `${base}/?page_id=PLAIN`;
  await page.goto(`${base}${customizer.replace(/&site=.*/, '')}&section=builder&site=${encodeURIComponent(plain)}`); await wait(4000);
  check('a page without a layout: the agency can create one', await page.getByRole('button', { name: 'New Layout' }).locator('visible=true').count() === 1
    && await page.getByRole('button', { name: 'Library' }).locator('visible=true').count() === 1 && await page.getByText('nothing you can edit').count() === 0);
  check('no script errors', errs.length === 0, errs.join(' | '));
  page.off('pageerror', onError);
  return results.join('\n');
}
