// Agency flow: the checkbox is in the Advanced tab, is saved, and releases the element for the client.
async page => {
  const joomla = 'CMS' !== 'wordpress'; // CMS, LAB_BASE, PID, PLAIN, STYLE and SHOTS are filled in by run.sh
  const base = 'LAB_BASE';
  const site = joomla ? `${base}/index.php?option=com_content&view=article&id=PID` : `${base}/client-page/`;
  const login = joomla ? { url: '/administrator/index.php', user: '#mod-login-username', pass: '#mod-login-password', send: '#btn-login-submit' }
    : { url: '/wp-login.php', user: '#user_login', pass: '#user_pass', send: '#wp-submit' };
  const customizer = (joomla ? '/administrator/index.php?option=com_ajax&p=customizer&templateStyle=STYLE&format=html' : '/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer')
    + `&site=${encodeURIComponent(site)}`;
  const results = [], errs = [];
  const check = (name, pass, detail = '') => results.push(`${pass ? 'PASS' : 'FAIL'}  ${name}${pass ? '' : '  -> ' + String(detail).slice(0, 300)}`);
  // Joomla's code editor (CodeMirror) causes this notice in WebKit; browsers go on after it. This plugin observes no sizes.
  // AbortError: YOOtheme's own request, cut off when we leave the page (see ui-client.js).
  const onError = e => { if (!/ResizeObserver loop completed|AbortError: The operation was aborted/.test(String(e))) errs.push(String(e).slice(0, 200)); }; page.on('pageerror', onError);
  page.on('dialog', d => d.accept().catch(() => {}));
  const wait = ms => page.waitForTimeout(ms);
  await page.context().clearCookies();
  await page.goto(base + login.url);
  // WordPress puts the focus into the user field a moment after its login page was read. A fill that is under way then types
  // into that field, and the form goes without a password. So: fill until both fields hold their text.
  for (let filled = false, tries = 0; !filled && tries < 5; tries++) {
    await page.fill(login.user, 'admin'); await page.fill(login.pass, 'yootheme-local-123');
    filled = await page.evaluate(([user, name, pass, text]) => document.querySelector(user).value === name && document.querySelector(pass).value === text, [login.user, 'admin', login.pass, 'yootheme-local-123']);
  }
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
  const hint = page.getByText('Already released: "Client can edit" is ticked on the Section around it.').locator('visible=true');
  check('no word about a release from above where there is none', await hint.count() === 0);
  const keep = page.getByText('Keep locked', { exact: true }).locator('visible=true').locator('xpath=ancestor-or-self::label').locator('input');
  check('nothing to keep locked outside a release', await keep.count() === 0, await keep.count());
  await box.check(); await wait(1200);
  await page.locator('.yo-sidebar-breadcrumb a').first().click(); await wait(800);
  const icons = await page.locator('.yo-builder .yoolab-client-icon:not(.yoolab-client-icon-locked)').count();
  // Two marked elements and the one just marked; a released section with two elements that inherit from it, one with six.
  check('the pencil shows what is released, at once', icons === 13 && await page.locator('[data-id="page#0-0-0-1"] .yoolab-client-icon').count() === 1, icons);
  check('no dimming for the agency', await page.locator('.yo-builder-element-status-yoolab-locked').count() === 0);
  await page.screenshot({ path: 'SHOTS/agency-tree.png' });
  await page.locator('[data-id="page#1-0-0-0"] > a[aria-label=Edit]').click({ force: true }); await wait(1200);
  await page.getByText('Advanced', { exact: true }).locator('visible=true').last().click(); await wait(800);
  check('an element released by its section says so', await hint.count() === 1);
  check('and can be kept locked', await keep.count() === 1 && !await keep.isChecked(), await keep.count());
  await page.screenshot({ path: 'SHOTS/agency-inherited.png' });
  await keep.check(); await wait(1200);
  const lock = id => page.locator(`[data-id="page#${id}"] .yoolab-client-icon-locked`);
  await page.locator('.yo-sidebar-breadcrumb a').first().click(); await wait(800);
  check('the lock shows at once, in place of the pencil', await lock('1-0-0-0').count() === 1 && await page.locator('[data-id="page#1-0-0-0"] .yoolab-client-icon').count() === 1
    && await lock('1-0-0-0').getAttribute('aria-label') === 'Kept locked for clients', await lock('1-0-0-0').count());
  check('locks stored earlier show too, and only those', await lock('1-0-0-2').count() === 1 && await lock('1-0-0-3').count() === 1 && await page.locator('.yo-builder .yoolab-client-icon-locked').count() === 3);
  await page.screenshot({ path: 'SHOTS/agency-kept.png' });
  await page.locator('[data-id="page#1-0-0-3"] > a[aria-label=Edit]').click({ force: true }); await wait(1200);
  await page.locator('.yo-sidebar-section:visible').getByText('Kept item').first().click(); await wait(1200);
  await page.getByText('Advanced', { exact: true }).locator('visible=true').last().click(); await wait(800);
  check('an item inside something locked says that its mark has no effect', await page.getByText('No effect here: "Keep locked" is ticked on the Grid around it.').locator('visible=true').count() === 1 && await keep.count() === 0, await keep.count());
  await page.screenshot({ path: 'SHOTS/agency-kept-item.png' });
  await page.locator('.yo-sidebar-breadcrumb a').first().click(); await wait(800);
  await page.locator('.yo-savebar .uk-button-primary').locator('visible=true').click(); await wait(2500);
  const plain = joomla ? `${base}/index.php?option=com_content&view=article&id=PLAIN` : `${base}/?page_id=PLAIN`;
  await page.goto(`${base}${customizer.replace(/&site=.*/, '')}&section=builder&site=${encodeURIComponent(plain)}`); await wait(4000);
  check('a page without a layout: the agency can create one', await page.getByRole('button', { name: 'New Layout' }).locator('visible=true').count() === 1
    && await page.getByRole('button', { name: 'Library' }).locator('visible=true').count() === 1 && await page.getByText('nothing you can edit').count() === 0);
  // Clients never get to the footer, so there is nothing to release.
  await page.goto(base + customizer); await wait(4000);
  await page.getByText('Layout', { exact: true }).first().click(); await wait(800);
  await page.getByText('Footer', { exact: true }).locator('visible=true').last().click(); await wait(1200);
  await page.locator('.yo-builder-section').locator('visible=true').first().hover();
  await page.locator('.yo-builder-nav-section .yo-builder-icon-edit').locator('visible=true').first().click(); await wait(1200);
  await page.getByText('Advanced', { exact: true }).locator('visible=true').last().click(); await wait(800);
  check('the footer has no "Client can edit"', await page.getByText('Name', { exact: true }).locator('visible=true').count() > 0 && await page.getByText('Client can edit').locator('visible=true').count() === 0 && await keep.count() === 0);
  await page.screenshot({ path: 'SHOTS/agency-footer.png' });
  const broken = unexplained(errs); // run.sh
  check('no script errors', broken.length === 0, broken.join(' | '));
  page.off('pageerror', onError);
  return results.join('\n');
}
