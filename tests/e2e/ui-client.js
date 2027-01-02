// Client flow in YOOtheme's editor: edit a released headline and a grid item, save, try to drag.
async page => {
  const joomla = 'CMS' !== 'wordpress'; // CMS, LAB_BASE, PID, PLAIN, STYLE and SHOTS are filled in by run.sh
  const base = 'LAB_BASE';
  const site = joomla ? `${base}/index.php?option=com_content&view=article&id=PID` : `${base}/client-page/`;
  const login = joomla ? { url: '/administrator/index.php', user: '#mod-login-username', pass: '#mod-login-password', send: '#btn-login-submit' }
    : { url: '/wp-login.php', user: '#user_login', pass: '#user_pass', send: '#wp-submit' };
  const results = [], errs = [], saves = [];
  const check = (name, pass, detail = '') => results.push(`${pass ? 'PASS' : 'FAIL'}  ${name}${pass ? '' : '  -> ' + String(detail).slice(0, 300)}`);
  // Joomla 6's admin stylesheet turns on view transitions; Chrome reports each one cut short, with this plugin off too.
  // Firefox reports YOOtheme's own request (its customizer.js uses AbortController, this plugin none) when we leave the page.
  const onError = e => { if (!/ViewTransition opt-in disabled|AbortError: The operation was aborted/.test(String(e))) errs.push(`${page.url().slice(0, 90)} ${String(e.stack ?? e).slice(0, 200)}`); };
  const onResponse = r => { if (/(yootheme|[?&]p)=page(&|$)/.test(r.url())) saves.push(r.status()); };
  page.on('pageerror', onError); page.on('response', onResponse);
  page.on('dialog', d => d.accept().catch(() => {}));
  const wait = ms => page.waitForTimeout(ms);
  const panel = () => page.evaluate(() => [...document.querySelectorAll('.yo-sidebar-section')].filter(e => e.offsetParent).pop().innerText);
  // The save is counted when YOOtheme answers, which takes longer on a busy machine. The check after it says what came.
  const answered = async number => { for (let tries = 0; tries < 80 && saves.length < number; tries++) await wait(250); await wait(1000); };
  const back = async () => { await page.locator('.yo-sidebar-breadcrumb a').first().click(); await wait(800); };
  // YOOtheme fetches the list after the panel is open, which takes longer on a busy machine.
  const listed = () => page.getByText('Client page', { exact: true }).locator('visible=true').first().waitFor({ timeout: 20000 }).then(() => true, () => false);
  const edit = async id => { await page.locator(`[data-id="page#${id}"] > a[aria-label=Edit]`).click({ force: true }); await wait(1200); };

  await page.context().clearCookies();
  await page.goto(base + login.url);
  // WordPress puts the focus into the user field a moment after its login page was read. A fill that is under way then types
  // into that field, and the form goes without a password. So: fill until both fields hold their text.
  for (let filled = false, tries = 0; !filled && tries < 5; tries++) {
    await page.fill(login.user, 'client'); await page.fill(login.pass, 'yootheme-local-123');
    filled = await page.evaluate(([user, name, pass, text]) => document.querySelector(user).value === name && document.querySelector(pass).value === text, [login.user, 'client', login.pass, 'yootheme-local-123']);
  }
  await Promise.all([page.waitForNavigation(), page.click(login.send)]);
  let opener = ''; // the address that opens the builder of the page
  // The way a client comes in: "Edit content" in the page list (WordPress) or in the article form (Joomla).
  if (joomla) {
    await page.goto(`${base}/administrator/index.php`);
    const icon = page.getByRole('link', { name: 'Edit content' });
    check('dashboard icon', await icon.count() === 1, await icon.count());
    await icon.click(); await wait(4000);
    check('it opens the page list', await listed(), await panel());
    await page.goto(`${base}/administrator/index.php?option=com_content&task=article.edit&id=PID`); await wait(2500);
    const link = page.locator('a[href*="p=customizer"]').locator('visible=true').first();
    opener = await link.evaluate(a => a.href);
    await link.click();
  } else {
    await page.goto(`${base}/wp-admin/`);
    await page.locator('#adminmenu').getByText('Edit content', { exact: true }).click(); await wait(4000);
    check('the menu item opens the page list', await listed(), await panel());
    await page.goto(`${base}/wp-admin/post.php?post=PID&action=edit`); await wait(4000);
    await page.keyboard.press('Escape'); // the block editor's welcome window
    // The block editor always sends the content along, so a new title must pass and another content must not.
    const store = edits => page.evaluate(async edits => {
      const { dispatch, select } = window.wp.data;
      dispatch('core/editor').editPost(edits);
      await dispatch('core/editor').savePost();
      const saved = select('core/editor').didPostSaveRequestSucceed();
      await new Promise(done => setTimeout(done, 800));
      return [saved, select('core/notices').getNotices().map(n => n.content).join(' | '), select('core/editor').isEditedPostDirty()];
    }, edits);
    const [titleSaved, titleNotice] = await store({ title: 'Client page' });
    check('block editor: a title can be saved', titleSaved === true, titleNotice);
    const refused = await store({ content: '<p>Typed over</p>' });
    check('block editor: other content is refused with a reason', refused[0] === false && /^Not saved.*can only be changed with/.test(refused[1]), refused);
    await page.screenshot({ path: 'SHOTS/block-editor.png' });
    const again = await store({ title: 'Client page' });
    check('block editor: a title can still be saved after that', again[0] === true && again[2] === false, again);
    // The classic editor: same rules, and WordPress would say "Page updated." after a refused text.
    await page.context().addCookies([{ name: 'lab_classic', value: '1', url: base }]);
    const classic = async change => {
      await page.goto(`${base}/wp-admin/post.php?post=PID&action=edit`); await wait(1500);
      await page.evaluate(change);
      await Promise.all([page.waitForNavigation(), page.locator('#publish').click()]); await wait(800);
      return (await page.locator('#wpbody .notice, #wpbody #message').locator('visible=true').allInnerTexts()).join(' | ');
    };
    const titled = await classic(() => { document.querySelector('#title').value = 'Client page'; });
    check('classic editor: a title can be saved', /Page updated/.test(titled) && !/Not saved/.test(titled), titled);
    const typed = await classic(() => { document.querySelector('#content').value = '<p>Typed over</p>'; });
    check('classic editor: other content is refused with a reason', /Not saved.*can only be changed with/.test(typed) && !/Page updated/.test(typed), typed);
    check('and the reason is gone after a reload', !/refused/.test(page.url()), page.url());
    await page.screenshot({ path: 'SHOTS/classic-editor.png' });
    await page.context().clearCookies({ name: 'lab_classic' });
    // Compares the layouts as data: the same layout is stored with different escapes.
    const readLayout = `(raw) => { const m = /<!--\\s*(\\{[\\s\\S]*\\})\\s*-->/.exec(raw); try { return m && JSON.stringify(JSON.parse(m[1])); } catch { return null; } }`;
    const pageLayout = () => page.evaluate(async (read) => (0, eval)(read)((await window.wp.apiFetch({ path: '/wp/v2/pages/PID?context=edit&_fields=content' })).content.raw), readLayout);
    const before = await pageLayout();
    const old = await page.evaluate(async ([read, current]) => {
      const layout = (0, eval)(read);
      const found = await window.wp.apiFetch({ path: '/wp/v2/pages/PID/revisions?context=edit&per_page=100&_fields=id,content' });
      return found.find(r => layout(r.content.raw) && layout(r.content.raw) !== current)?.id;
    }, [readLayout, before]);
    check('an older version exists', old > 0, old);
    await page.goto(`${base}/wp-admin/post.php?post=PID&action=edit&revision=${old}`); await wait(4000);
    await page.getByRole('button', { name: 'Restore', exact: true }).click();
    const notices = page.locator('.editor-notices, .components-snackbar').locator('visible=true');
    await notices.first().waitFor({ timeout: 20000 }).catch(() => {});
    await wait(1000); // the editor's own notices come first, if any
    const seen = (await notices.allInnerTexts()).join(' | ');
    check('restoring a version on screen is refused with a reason', /Not saved.*ask your agency/s.test(seen) && !/Restored to|Save the post/.test(seen), seen);
    await page.screenshot({ path: 'SHOTS/restore.png' });
    const after = await pageLayout();
    check('and the page keeps its content', before !== null && after === before, after?.slice(0, 200));
    await page.goto(`${base}/wp-admin/post.php?post=PID&action=edit`); await wait(4000);
    // YOOtheme puts its box inside the block editor's iframe.
    const button = page.frameLocator('iframe[name=editor-canvas]').locator('.tm-button', { hasText: 'Edit content' }).locator('visible=true');
    check('the post editor has the button', await button.count() === 1, await button.count());
    await button.click();
    await page.waitForSelector('[data-id="page#0-0-0-0"]', { state: 'visible', timeout: 20000 }).catch(() => {});
    check('and it leads to the builder', await page.locator('[data-id="page#0-0-0-0"]').isVisible(), page.url());
    await page.goto(`${base}/wp-admin/edit.php?post_type=page`);
    await page.locator('#post-PID').hover(); // row actions are off screen until then
    const link = page.locator('#post-PID .row-actions .yoolab-client-mode a');
    opener = await link.evaluate(a => a.href);
    await link.click();
  }
  await page.waitForSelector('[data-id="page#0-0-0-0"]', { state: 'visible', timeout: 20000 }).catch(() => {});
  await wait(1500);
  check('the link opens the builder of that page', await page.locator('[data-id="page#0-0-0-0"]').isVisible(), page.url());

  const pencil = id => page.locator(`[data-id="page#${id}"] .yoolab-client-icon:not(.yoolab-client-icon-locked)`).count();
  const locked = id => page.locator(`[data-id="page#${id}"].yo-builder-element-status-yoolab-locked`).count();
  const signs = async ids => (await Promise.all(ids.map(async id => `${await pencil(id)}${await locked(id)}`))).join();
  check('released elements have the pencil, the others are dimmed', await signs(['0-0-0-0', '0-0-0-1', '0-0-0-2', '1-0-0-0', '1-0-0-1']) === '10,01,01,10,10',
    await signs(['0-0-0-0', '0-0-0-1', '0-0-0-2', '1-0-0-0', '1-0-0-1']));
  check('what the agency keeps locked is locked inside a released section, a marked item in it too', await signs(['1-0-0-2', '1-0-0-3']) === '01,01', await signs(['1-0-0-2', '1-0-0-3']));
  await page.screenshot({ path: 'SHOTS/tree.png' });

  // Locked must not be told by a paler tone alone: a lock with a name, and text that can still be read.
  const lock = page.locator('[data-id="page#0-0-0-1"] .yoolab-client-icon-locked');
  check('locked elements have a named lock', await lock.count() === 1 && await lock.getAttribute('role') === 'img' && /managed by your agency/i.test(await lock.getAttribute('aria-label'))
    && await page.locator('[data-id="page#0-0-0-0"] .yoolab-client-icon-locked').count() === 0, await lock.count());
  // WCAG contrast of a text on the backgrounds below it, with every opacity on the way applied.
  const contrast = target => target.evaluate(el => {
    const rgba = c => { const n = c.match(/[\d.]+/g).map(Number); return [n[0], n[1], n[2], n[3] ?? 1]; };
    const over = (top, below, a) => top.map((v, i) => v * a + below[i] * (1 - a));
    const chain = []; for (let n = el; n; n = n.parentElement) chain.unshift(getComputedStyle(n));
    let ground = [255, 255, 255], opacity = 1;
    for (const s of chain) { const c = rgba(s.backgroundColor); opacity *= Number(s.opacity); ground = over(c.slice(0, 3), ground, c[3] * opacity); }
    const text = rgba(getComputedStyle(el).color);
    const light = c => c.map(v => v / 255).map(v => v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4).reduce((sum, v, i) => sum + v * [0.2126, 0.7152, 0.0722][i], 0);
    const [a, b] = [light(over(text.slice(0, 3), ground, text[3] * opacity)), light(ground)].sort((x, y) => y - x);
    return Math.round((a + 0.05) / (b + 0.05) * 100) / 100;
  });
  const nameContrast = await contrast(page.locator('[data-id="page#0-0-0-1"] .uk-text-truncate'));
  check('the name of a locked element can be read (4.5:1)', nameContrast >= 4.5, nameContrast);

  // A finger on an element must scroll the list; YOOtheme keeps that gesture for its drag and drop.
  const gesture = await page.locator('[data-id="page#0-0-0-0"]').evaluate(e => { while (e && !e.style.touchAction) e = e.parentElement; return e ? getComputedStyle(e).touchAction : 'none set'; });
  check('the list leaves the finger to the browser', gesture === 'auto', gesture);
  // Only Chrome can be given a real finger from a test.
  if (await page.evaluate(() => 'chrome' in window)) {
    const size = page.viewportSize() ?? { width: 1280, height: 720 };
    await page.setViewportSize({ width: size.width, height: 360 }); await wait(500);
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Emulation.setTouchEmulationEnabled', { enabled: true });
    const scrolled = () => page.evaluate(() => { let n = document.querySelector('[data-id="page#0-0-0-0"]'); while (n && !(n.scrollHeight > n.clientHeight && /auto|scroll/.test(getComputedStyle(n).overflowY))) n = n.parentElement; return n ? n.scrollTop : -1; });
    const finger = await page.locator('[data-id="page#0-0-0-0"]').boundingBox();
    const top = await scrolled();
    const touch = (type, y) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: y === undefined ? [] : [{ x: Math.round(finger.x + 60), y }] });
    const startY = Math.round(finger.y + 20);
    await touch('touchStart', startY);
    for (let step = 1; step <= 12; step++) { await touch('touchMove', startY - step * 10); await wait(30); }
    await touch('touchEnd'); await wait(800);
    check('a finger on an element scrolls the list', top === 0 && await scrolled() > 50, [top, await scrolled()]);
    await cdp.send('Emulation.setTouchEmulationEnabled', { enabled: false }); await cdp.detach();
    await page.setViewportSize(size); await wait(500);
  }

  const visible = sel => page.locator(sel).evaluateAll(els => els.filter(e => e.offsetParent && getComputedStyle(e).display !== 'none').length);
  check('no add, copy, save or delete buttons', await visible('[class*=yo-builder-icon-add], .yo-builder-icon-copy, .yo-builder-icon-save, .yo-builder-icon-delete') === 0);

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
  check('the preview offers only what a client can do', buttons === 'Edit,Scroll into view', buttons);
  await page.screenshot({ path: 'SHOTS/preview-buttons.png' });

  const box = await page.locator('[data-id="page#0-0-0-0"] .yoolab-client-icon').boundingBox();
  await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2); await wait(1200);
  check('a click on the pencil opens the element', /Link/i.test(await panel()), await panel());
  await back();
  await page.emulateMedia({ forcedColors: 'active' });
  for (const [name, id] of [['pencil', '0-0-0-0'], ['lock', '0-0-0-1']]) {
    const colours = await page.locator(`[data-id="page#${id}"] .yoolab-client-icon`).evaluate(e => [getComputedStyle(e).backgroundColor, getComputedStyle(document.body).backgroundColor]);
    check(`the ${name} stays visible in high contrast`, colours[0] !== colours[1], colours);
  }
  await page.emulateMedia({ forcedColors: null });

  await edit('0-0-0-1');
  check('unreleased element is locked', /managed by your agency/.test(await panel()) && await page.locator('.yo-sidebar-section:visible textarea, .yo-sidebar-section:visible input').evaluateAll(e => e.filter(x => x.offsetParent).length) === 0, await panel());
  const heading = async () => (await page.locator('.yo-sidebar-heading').locator('visible=true').allInnerTexts()).join('|').trim();
  check('the panel of a locked element has its title', /^text$/i.test(await heading()), await heading());
  const messageContrast = await contrast(page.locator('.yo-sidebar-section').getByText('managed by your agency').locator('visible=true').last());
  check('the message can be read (4.5:1)', messageContrast >= 4.5, messageContrast);
  await page.screenshot({ path: 'SHOTS/locked.png' });
  await back();
  await edit('0-0-0-2');
  check('HTML element is locked even when marked', /managed by your agency/.test(await panel()), await panel());
  await back();

  await edit('0-0-0-3');
  check('a text from dynamic content is explained, the rest can be edited', /CONTENT\s+Filled in automatically/i.test(await panel()) && /LINK\s+Enter or pick/i.test(await panel())
    && await page.locator('.yo-sidebar-section .yo-editor').locator('visible=true').count() === 0, await panel());
  await page.screenshot({ path: 'SHOTS/bound.png' });
  await back();

  await edit('0-0-0-0');
  check('nothing is said to be automatic where it is not', !/Filled in automatically/.test(await panel()), await panel());
  check('the panel of a released element has its title', /^headline$/i.test(await heading()), await heading());
  await page.getByText('Code', { exact: true }).last().click(); await wait(500);
  await page.locator('.CodeMirror, .cm-content, .yo-sidebar-section textarea').locator('visible=true').first().click();
  await page.keyboard.press('Control+A'); await page.keyboard.type('Client headline'); await wait(1500);
  const previewText = async () => { for (const f of page.frames().slice(1)) { const t = await f.evaluate(() => document.body ? document.body.innerText : '').catch(() => ''); if (t.includes('Item two')) return t; } return ''; };
  await wait(2000);
  check('preview shows the change', (await previewText()).includes('Client headline'), await previewText());
  await page.screenshot({ path: 'SHOTS/edited.png' });
  await page.locator('.yo-savebar .uk-button-primary').locator('visible=true').click(); await answered(1);
  check('saved', saves.length === 1 && saves[0] === 200, saves);
  await back();

  await edit('1-0-0-1');
  check('grid items can be opened', /Item one/.test(await panel()), await panel());
  await page.screenshot({ path: 'SHOTS/grid.png' });
  await page.getByText('Item two', { exact: true }).last().click(); await wait(1200);
  const title = page.locator('.yo-sidebar-section input[type=text]:visible').first();
  await title.fill('Client item'); await wait(1500);
  await page.locator('.yo-savebar .uk-button-primary').locator('visible=true').click(); await answered(2);
  check('grid item saved', saves.length === 2 && saves[1] === 200, saves);
  await back(); await back();

  // Videos, dates and places, and the layout inside a Sublayout.
  check('these elements have the pencil', await signs(['2-0-0-0', '2-0-0-1', '2-0-0-2', '2-0-0-3', '2-0-0-4', '2-0-0-5']) === '10,10,10,10,10,10', await signs(['2-0-0-0', '2-0-0-1', '2-0-0-2', '2-0-0-3', '2-0-0-4', '2-0-0-5']));
  for (const [id, name, words] of [['2-0-0-0', 'video', /VIDEO[\s\S]*POSTER IMAGE/i], ['2-0-0-1', 'table', /TITLE[\s\S]*LINK/i], ['2-0-0-2', 'countdown', /DATE[\s\S]*LABELS[\s\S]*HOURS/i], ['2-0-0-3', 'newsletter', /EMAIL[\s\S]*BUTTON/i]]) {
    await edit(id);
    check(`the ${name} can be edited`, words.test(await panel()) && !/managed by your agency/.test(await panel()), await panel());
    await page.screenshot({ path: `SHOTS/more-${name}.png` });
    if (name === 'countdown') {
      await page.locator('.yo-sidebar-section input[type=datetime-local]:visible').fill('2031-02-28T09:30'); await wait(1200);
      await page.locator('.yo-savebar .uk-button-primary').locator('visible=true').click(); await answered(3);
      check('a date picked in the browser is saved', saves.length === 3 && saves[2] === 200, saves);
    }
    await back();
  }
  await edit('2-0-0-4');
  await page.getByText('Old place', { exact: true }).last().click(); await wait(2500);
  check('the place on a map can be edited', /LOCATION/i.test(await panel()), await panel());
  await page.screenshot({ path: 'SHOTS/more-map.png' });
  await back(); await back();
  await edit('2-0-0-5'); await wait(500);
  const inside = page.locator('.yo-sidebar-section:visible .yo-builder');
  check('a sublayout shows its elements', await inside.locator('.yo-builder-element').locator('visible=true').count() === 2 && !/managed by your agency/.test(await panel()), await panel());
  check('with a pencil and a lock', await inside.locator('.yoolab-client-icon:not(.yoolab-client-icon-locked)').locator('visible=true').count() === 1 && await inside.locator('.yoolab-client-icon-locked').locator('visible=true').count() === 1);
  const inButtons = (await page.locator('.yo-sidebar-section:visible button, .yo-sidebar-section:visible .yo-builder a').evaluateAll(els => els.filter(e => e.offsetParent).map(e => (e.title || e.ariaLabel || e.innerText).trim()))).sort().join();
  check('and nothing to add, copy or delete', !/add|copy|delete|save|library|new/i.test(inButtons), inButtons);
  await page.screenshot({ path: 'SHOTS/more-sublayout.png' });
  await inside.locator('.yo-builder-element a[aria-label=Edit]').first().click({ force: true }); await wait(1200);
  check('its elements open', /CONTENT/i.test(await panel()) && /^headline$/i.test(await heading()), [await heading(), await panel()]);
  await page.screenshot({ path: 'SHOTS/more-sublayout-element.png' });
  await back(); await back();
  await edit('2-0-0-6');
  const made = await page.locator('.yo-sidebar-section:visible button').evaluateAll(els => els.filter(e => e.offsetParent).map(e => e.innerText.trim()).filter(Boolean));
  check('nothing to create in an empty sublayout', !/library|new/i.test(made.join()) && /There is nothing you can edit here/.test(await panel()), [made, await panel()]);
  await page.screenshot({ path: 'SHOTS/more-sublayout-empty.png' });
  await back();

  // A refused value: YOOtheme's editor says nothing, so the plugin must.
  const save = async () => { await page.locator('.yo-savebar .uk-button-primary').locator('visible=true').click(); await wait(2500); };
  const link = page.locator('.yo-sidebar-section input[placeholder="http://"]').locator('visible=true').first();
  const notice = async () => (await page.locator('.uk-notification-message').allInnerTexts()).join(' | ');
  await edit('0-0-0-0');
  await link.fill('ftp://example.test'); await wait(1500); await save();
  check('a refused link is explained', saves.at(-1) === 422 && /This link cannot be used: ftp:/.test(await notice()), [saves, await notice()]);
  await page.screenshot({ path: 'SHOTS/refused.png' });
  await link.fill('sms:+5511999'); await wait(1500); await save();
  check('the corrected link is saved and the message goes away', saves.at(-1) === 200 && await notice() === '', [saves, await notice()]);

  // Somebody else saved in between: the "Save" button of YOOtheme's dialog must work.
  await page.evaluate(() => {
    const send = window.fetch;
    window.fetch = (url, init) => {
      if (init?.method === 'POST' && /[?&](yootheme|p)=page(&|$)/.test(String(url)) && !window.stale) {
        window.stale = true;
        const body = JSON.parse(init.body), page = JSON.parse(decodeURIComponent(escape(atob(body.page))));
        page.collision.contentHash = 'older';
        body.page = btoa(unescape(encodeURIComponent(JSON.stringify(page))));
        init = { ...init, body: JSON.stringify(body) };
      }
      return send(url, init);
    };
  });
  await link.fill('tel:+5511888'); await wait(1500); await save();
  const dialog = page.locator('.uk-modal.uk-open');
  check('the dialog about a newer version opens', await dialog.count() === 1, saves);
  await page.screenshot({ path: 'SHOTS/collision.png' });
  await dialog.locator('.uk-button-primary').click().catch(() => {}); await wait(2500);
  check('its Save button saves', await dialog.count() === 0 && saves.at(-1) === 200, saves);
  await back();

  const order = () => page.evaluate(() => [...document.querySelectorAll('.yo-builder-element')].map(e => e.innerText.trim()).join());
  const before = await order();
  const from = await page.locator('[data-id="page#0-0-0-0"]').boundingBox(), to = await page.locator('[data-id="page#0-0-0-2"]').boundingBox();
  await page.mouse.move(from.x + 40, from.y + 20); await page.mouse.down(); await page.mouse.move(to.x + 40, to.y + 40, { steps: 15 }); await page.mouse.up(); await wait(1000);
  check('drag does nothing', await order() === before, await order());

  // A page without a layout, reached from the preview: no button that creates one, and a text that fits a client.
  const plain = joomla ? `${base}/index.php?option=com_content&view=article&id=PLAIN` : `${base}/?page_id=PLAIN`;
  for (const [name, address] of [['a page without a layout', plain], ['the home page', `${base}/`]]) {
    await page.goto(opener.replace(/([?&]site=)[^&]*/, `$1${encodeURIComponent(address)}`)); await wait(4000);
    const texts = await panel();
    const told = /There is nothing you can edit here/.test(texts) && !/layout/i.test(texts);
    check(`${name}: says that there is nothing to edit`, told, texts);
    check(`${name}: no button to create one`, told && await page.locator('.yo-sidebar-section .uk-button-default').evaluateAll(els => els.filter(e => e.offsetParent).length) === 0, texts);
    await page.screenshot({ path: 'SHOTS/nothing-here.png' });
  }

  const live = await page.request.get(site).then(r => r.text());
  check('both changes are public', live.includes('Client headline') && live.includes('Client item') && live.includes('Item one') && live.includes('tel:+5511888'));
  const broken = unexplained(errs); // run.sh
  check('no script errors', broken.length === 0, broken.join(' | '));
  page.off('pageerror', onError); page.off('response', onResponse);
  return results.join('\n');
}
