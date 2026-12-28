// Client flow in YOOtheme's editor: edit a released headline and a grid item, save, try to drag.
async page => {
  const joomla = 'CMS' !== 'wordpress'; // CMS, PORT, PID, STYLE and SHOTS are filled in by run.sh
  const base = 'http://localhost:PORT';
  const site = joomla ? `${base}/index.php?option=com_content&view=article&id=PID` : `${base}/client-page/`;
  const login = joomla ? { url: '/administrator/index.php', user: '#mod-login-username', pass: '#mod-login-password', send: '#btn-login-submit' }
    : { url: '/wp-login.php', user: '#user_login', pass: '#user_pass', send: '#wp-submit' };
  const results = [], errs = [], saves = [];
  const check = (name, pass, detail = '') => results.push(`${pass ? 'PASS' : 'FAIL'}  ${name}${pass ? '' : '  -> ' + String(detail).slice(0, 300)}`);
  // Joomla 6's admin stylesheet turns on view transitions; Chrome reports each one cut short, with this plugin off too.
  const onError = e => { if (!/ViewTransition opt-in disabled/.test(String(e))) errs.push(`${page.url().slice(0, 90)} ${String(e.stack ?? e).slice(0, 200)}`); };
  const onResponse = r => { if (/(yootheme|[?&]p)=page(&|$)/.test(r.url())) saves.push(r.status()); };
  page.on('pageerror', onError); page.on('response', onResponse);
  page.on('dialog', d => d.accept().catch(() => {}));
  const wait = ms => page.waitForTimeout(ms);
  const panel = () => page.evaluate(() => [...document.querySelectorAll('.yo-sidebar-section')].filter(e => e.offsetParent).pop().innerText);
  const back = async () => { await page.locator('.yo-sidebar-breadcrumb a').first().click(); await wait(800); };
  const edit = async id => { await page.locator(`[data-id="page#${id}"] > a[aria-label=Edit]`).click({ force: true }); await wait(1200); };

  await page.context().clearCookies();
  await page.goto(base + login.url);
  await page.fill(login.user, 'client'); await page.fill(login.pass, 'yootheme-local-123');
  await Promise.all([page.waitForNavigation(), page.click(login.send)]);
  // The way a client comes in: "Edit content" in the page list (WordPress) or in the article form (Joomla).
  if (joomla) {
    await page.goto(`${base}/administrator/index.php`);
    const icon = page.getByRole('link', { name: 'Edit content' });
    check('dashboard icon', await icon.count() === 1, await icon.count());
    await icon.click(); await wait(4000);
    check('it opens the page list', await page.getByText('Client page', { exact: true }).locator('visible=true').count() > 0, await panel());
    await page.goto(`${base}/administrator/index.php?option=com_content&task=article.edit&id=PID`); await wait(2500);
    await page.locator('a[href*="p=customizer"]').locator('visible=true').first().click();
  } else {
    await page.goto(`${base}/wp-admin/`);
    await page.locator('#adminmenu').getByText('Edit content', { exact: true }).click(); await wait(4000);
    check('the menu item opens the page list', await page.getByText('Client page', { exact: true }).locator('visible=true').count() > 0, await panel());
    await page.goto(`${base}/wp-admin/post.php?post=PID&action=edit`); await wait(4000);
    await page.keyboard.press('Escape'); // the block editor's welcome window
    // YOOtheme puts its box inside the block editor's iframe.
    const button = page.frameLocator('iframe[name=editor-canvas]').locator('.tm-button', { hasText: 'Edit content' }).locator('visible=true');
    check('the post editor has the button', await button.count() === 1, await button.count());
    await button.click();
    await page.waitForSelector('[data-id="page#0-0-0-0"]', { state: 'visible', timeout: 20000 }).catch(() => {});
    check('and it leads to the builder', await page.locator('[data-id="page#0-0-0-0"]').isVisible(), page.url());
    await page.goto(`${base}/wp-admin/edit.php?post_type=page`);
    await page.locator('#post-PID').hover(); // row actions are off screen until then
    await page.locator('#post-PID .row-actions .yoolab-client-mode a').click();
  }
  await page.waitForSelector('[data-id="page#0-0-0-0"]', { state: 'visible', timeout: 20000 }).catch(() => {});
  await wait(1500);
  check('the link opens the builder of that page', await page.locator('[data-id="page#0-0-0-0"]').isVisible(), page.url());

  const pencil = id => page.locator(`[data-id="page#${id}"] .yoolab-client-icon`).count();
  const locked = id => page.locator(`[data-id="page#${id}"].yo-builder-element-status-yoolab-locked`).count();
  const signs = async ids => (await Promise.all(ids.map(async id => `${await pencil(id)}${await locked(id)}`))).join();
  check('released elements have the pencil, the others are dimmed', await signs(['0-0-0-0', '0-0-0-1', '0-0-0-2', '1-0-0-0', '1-0-0-1']) === '10,01,01,10,10',
    await signs(['0-0-0-0', '0-0-0-1', '0-0-0-2', '1-0-0-0', '1-0-0-1']));
  await page.screenshot({ path: 'SHOTS/tree.png' });

  const visible = sel => page.locator(sel).evaluateAll(els => els.filter(e => e.offsetParent && getComputedStyle(e).display !== 'none').length);
  check('no add, copy, save or delete buttons', await visible('[class*=yo-builder-icon-add], .yo-builder-icon-copy, .yo-builder-icon-save, .yo-builder-icon-delete') === 0);

  await edit('0-0-0-1');
  check('unreleased element is locked', /managed by your agency/.test(await panel()) && await page.locator('.yo-sidebar-section:visible textarea, .yo-sidebar-section:visible input').evaluateAll(e => e.filter(x => x.offsetParent).length) === 0, await panel());
  await back();
  await edit('0-0-0-2');
  check('HTML element is locked even when marked', /managed by your agency/.test(await panel()), await panel());
  await back();

  await edit('0-0-0-0');
  await page.getByText('Code', { exact: true }).last().click(); await wait(500);
  await page.locator('.CodeMirror, .cm-content, .yo-sidebar-section textarea').locator('visible=true').first().click();
  await page.keyboard.press('Control+A'); await page.keyboard.type('Client headline'); await wait(1500);
  const previewText = async () => { for (const f of page.frames().slice(1)) { const t = await f.evaluate(() => document.body ? document.body.innerText : '').catch(() => ''); if (t.includes('Item two')) return t; } return ''; };
  await wait(2000);
  check('preview shows the change', (await previewText()).includes('Client headline'), await previewText());
  await page.screenshot({ path: 'SHOTS/edited.png' });
  await page.locator('.yo-savebar .uk-button-primary').locator('visible=true').click(); await wait(2500);
  check('saved', saves.length === 1 && saves[0] === 200, saves);
  await back();

  await edit('1-0-0-1');
  check('grid items can be opened', /Item one/.test(await panel()), await panel());
  await page.screenshot({ path: 'SHOTS/grid.png' });
  await page.getByText('Item two', { exact: true }).last().click(); await wait(1200);
  const title = page.locator('.yo-sidebar-section input[type=text]:visible').first();
  await title.fill('Client item'); await wait(1500);
  await page.locator('.yo-savebar .uk-button-primary').locator('visible=true').click(); await wait(2500);
  check('grid item saved', saves.length === 2 && saves[1] === 200, saves);
  await back(); await back();

  const order = () => page.evaluate(() => [...document.querySelectorAll('.yo-builder-element')].map(e => e.innerText.trim()).join());
  const before = await order();
  const from = await page.locator('[data-id="page#0-0-0-0"]').boundingBox(), to = await page.locator('[data-id="page#0-0-0-2"]').boundingBox();
  await page.mouse.move(from.x + 40, from.y + 20); await page.mouse.down(); await page.mouse.move(to.x + 40, to.y + 40, { steps: 15 }); await page.mouse.up(); await wait(1000);
  check('drag does nothing', await order() === before, await order());

  const live = await page.request.get(site).then(r => r.text());
  check('both changes are public', live.includes('Client headline') && live.includes('Client item') && live.includes('Item one'));
  check('no script errors', errs.length === 0, errs.join(' | '));
  page.off('pageerror', onError); page.off('response', onResponse);
  return results.join('\n');
}
