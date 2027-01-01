// What the plugin shows, for the keyboard and for assistive technology. A visitor gets nothing from it. The agency gets,
// in YOOtheme's builder, a sign on what is released and one checkbox. A client gets the same builder with less in it: what
// is not released is grey with a lock, what the server refuses anyway is hidden. Both get their ways in on the CMS's screens.
// run.sh runs this twice on the same page: with the plugin off (the measure: what is wrong there is YOOtheme's, the theme's
// or the content's, and is only told), then with it on. With it on:
//   - the visitor's page and the agency's builder must add nothing for axe and leave the walk with the Tab key as it is; the
//     agency's signs are stops in between, because they have a tooltip like YOOtheme's own icons;
//   - the client's builder is held against the agency's builder without the plugin: nothing more for axe, Tab reaches only
//     what is in sight and only what YOOtheme's builder has too, and the focus shows as it does there;
//   - the plugin's own controls are used with the keyboard alone: the agency releases an element and saves, the client
//     edits it and saves, a locked element says why, and each way in takes the focus and shows it.
// run.sh fills the words in capitals below; axe-core comes with `npm ci`.
async main => {
  const site = 'SITE_NAME', joomla = 'CMS_KIND' !== 'wordpress', base = 'LAB_BASE', mode = 'RUN_MODE', before = BEFORE_JSON;
  const target = joomla ? `${base}/index.php?option=com_content&view=article&id=PAGE_ID` : `${base}/client-page/`;
  const builder = base + (joomla ? '/administrator/index.php?option=com_ajax&p=customizer&templateStyle=STYLE_ID&format=html' : '/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer')
    + `&site=${encodeURIComponent(target)}&section=builder`;
  const login = joomla ? { url: '/administrator/index.php', user: '#mod-login-username', pass: '#mod-login-password', send: '#btn-login-submit' }
    : { url: '/wp-login.php', user: '#user_login', pass: '#user_pass', send: '#wp-submit' };
  const signs = '.yoolab-client-icon'; // the plugin's own elements in the builder: a pencil or a lock, each with its name
  const locked = '.yo-builder-element-status-yoolab-locked'; // what a client cannot edit
  // Known defects: a selector for their elements. What is wrong with those is told in every run and not counted.
  // None today: `:not(*)` matches nothing. Take an element out of the list when the plugin has dealt with it.
  const known = ':not(*)';
  const sizes = { desktop: { width: 1280, height: 800 }, mobile: { width: 390, height: 800 } };
  const limit = 400; // the agency's builder has some 200 stops for the Tab key on the test page
  const results = [], notes = [], seen = {};
  const check = (name, pass, detail = '') => results.push({ name: `${site} ${name}`, pass: !!pass, detail: pass ? '' : JSON.stringify(detail).slice(0, 900) });
  const browser = main.context().browser();
  // A runner that quietly falls back to Chrome would record a test that never ran.
  const agent = await main.evaluate(() => navigator.userAgent);
  check('runs in WANTED_BROWSER', (/Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit') === 'WANTED_BROWSER', agent);
  const until = (page, timeout, test, value) => page.waitForFunction(test, value, { timeout, polling: 50 }).then(() => true, () => false);
  // The CMSs' and YOOtheme's own, with the plugin off too (see ui-client.js and ui-agency.js).
  const theirs = /ResizeObserver loop completed|AbortError: The operation was aborted|ViewTransition opt-in disabled|The Google Maps JavaScript API could not load/;

  // WordPress puts the focus into the user field a moment after its login page was read; a fill under way then types into
  // that field and the form goes without a password. So: fill until both fields hold their text.
  async function signIn(page, user) {
    await page.goto(base + login.url);
    for (let filled = false, tries = 0; !filled && tries < 5; tries++) {
      await page.fill(login.user, user); await page.fill(login.pass, 'yootheme-local-123');
      filled = await page.evaluate(([field, name, secret, text]) => document.querySelector(field).value === name && document.querySelector(secret).value === text, [login.user, user, login.pass, 'yootheme-local-123']);
    }
    // Not with the mouse: its pointer would stay there, over the builder that opens next, whose icons wait for a pointer.
    await page.press(login.pass, 'Enter');
    await page.waitForFunction(button => !document.querySelector(button) && document.readyState !== 'loading', login.send);
  }

  // Nothing has changed on the page for 300 ms: the builder draws its list and its preview over some frames.
  const settled = page => page.evaluate(() => new Promise(done => {
    const finish = () => { observer.disconnect(); done(); };
    const observer = new MutationObserver(() => { clearTimeout(quiet); quiet = setTimeout(finish, 300); });
    let quiet = setTimeout(finish, 300);
    observer.observe(document.documentElement, { subtree: true, childList: true, attributes: true });
    setTimeout(finish, 5000);
  }));

  // A new browser profile with axe-core in every page and frame; signed in when a user is named.
  async function open(viewport, user, url) {
    const context = await browser.newContext({ viewport });
    await context.addInitScript({ path: 'node_modules/axe-core/axe.min.js' });
    // The element that has the focus, also when it is inside a frame of the same site (the preview).
    await context.addInitScript(() => {
      window.e2eDeep = () => {
        let el = document.activeElement;
        for (let inner; el?.localName === 'iframe' && (inner = el.contentDocument) && inner.activeElement && inner.activeElement !== inner.body;) el = inner.activeElement;
        return el;
      };
      // A border that changes its colour over some frames, or icons that fade in, are looked at when they have: the end of the
      // change, not a moment of it. The change may be one of an element around it.
      window.e2eStill = el => Promise.all(document.getAnimations().filter(a => a instanceof CSSTransition && a.effect?.target?.contains(el)).map(a => a.finished.catch(() => {})));
    });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', e => { if (!theirs.test(String(e))) errors.push(String(e.message).slice(0, 200)); });
    page.on('dialog', d => d.accept().catch(() => {}));
    // run.sh wraps this file and counts the requests Chrome dropped (`lost`): a run that lost one is void and is repeated. It
    // also knows the requests that were cut off when a page was left (`unexplained`).
    context.on('requestfailed', lost);
    if (user) await signIn(page, user);
    let there = true;
    if (url) {
      await page.goto(url);
      if (url === builder) {
        there = await page.waitForSelector('[data-id="page#0-0-0-0"]', { state: 'visible', timeout: 20000 }).then(() => true, () => false);
        // The preview is a page of the site in a frame: the walk goes through it, so it must be there.
        await until(page, 15000, () => [...document.querySelectorAll('iframe[name^="preview"]')].some(f => f.contentDocument?.readyState === 'complete' && f.contentDocument.body?.children.length > 0));
      }
      // YOOtheme draws a map when it comes into sight, which a walk does halfway: here it has come into sight before.
      await page.evaluate(async () => {
        for (const view of [window, ...[...document.querySelectorAll('iframe[name^="preview"]')].map(f => f.contentWindow)]) {
          const frame = () => new Promise(done => { requestAnimationFrame(done); setTimeout(done, 100); });
          for (let y = 0; y < view.document.documentElement.scrollHeight; y += view.innerHeight / 2 || 400) { view.scrollTo({ top: y, behavior: 'instant' }); await frame(); await frame(); }
          await Promise.all([...view.document.querySelectorAll('[uk-map], [data-uk-map]')].map(async map => { for (let n = 0; n < 100 && !map.children.length; n++) await new Promise(done => setTimeout(done, 50)); }));
          view.scrollTo({ top: 0, behavior: 'instant' });
        }
      });
      await settled(page);
    }
    return { context, page, errors, there };
  }

  // One key, then wait until another element has the focus than before and keeps it: Firefox moves the focus a moment
  // after the key, and a look after a fixed time sees the old element on a busy machine. A key that moves nothing costs
  // the whole second; the walk then meets the same element again and says so.
  async function press(page, key = 'Tab') {
    await page.evaluate(() => { window.e2eWas = window.e2eDeep(); window.e2eNow = undefined; });
    await page.keyboard.press(key);
    await page.waitForFunction(() => {
      const now = window.e2eDeep(), moved = now !== window.e2eWas && now === window.e2eNow;
      window.e2eNow = now;
      return moved;
    }, null, { timeout: 1000, polling: 25 }).catch(() => {});
  }

  // The element that has the focus in a document: its number there, what it is, how it looks right now.
  const told = async ([known, signs]) => {
    const el = document.activeElement;
    if (!el || el === document.body || el === document.documentElement) return null;
    await window.e2eStill(el);
    const stops = window.e2eStops ??= [];
    const n = stops.includes(el) ? stops.indexOf(el) : stops.push(el) - 1;
    const box = el.getBoundingClientRect();
    // YOOtheme shows its icons in the list to the pointer only, never to the focus. A window on a screen has the pointer of whoever
    // sits there, so whether such an icon is in sight says nothing: null.
    const waits = !!el.closest('.uk-builder-element-hover, .uk-builder-grid-hover, .uk-builder-section-hover');
    window.e2eLook ??= e => { const s = getComputedStyle(e); return [s.outlineStyle, s.outlineWidth, s.outlineColor, s.outlineOffset, s.boxShadow, s.borderTopColor, s.backgroundColor, s.color, s.textDecorationLine].join(' '); };
    const text = (el.getAttribute('aria-label') || el.textContent || el.getAttribute('title') || el.getAttribute('placeholder') || '').trim().replace(/\s+/g, ' ').slice(0, 40);
    return {
      n, frame: el.localName === 'iframe', known: el.matches(known), sign: el.matches(signs), tool: !!el.closest('[class*="yo-builder-"]'), tag: el.localName, name: text,
      // An address of the lab differs from site to site and from run to run: what kind of target it is stays.
      href: el.hasAttribute('href') ? (el.getAttribute('href').replace(/[?#].*/, '').replace(/^https?:\/\/[^/]+/, '') || '(this page)') : '',
      focused: window.e2eLook(el), inSight: waits ? null : box.width > 0 && box.height > 0 && el.checkVisibility({ opacityProperty: true, visibilityProperty: true }),
    };
  };
  // After the walk, with the focus elsewhere: how each stop looks without it. A focus shows when the look changes with it
  // (an outline, a shadow, a border or a background colour).
  const plain = async () => { const stops = window.e2eStops ?? []; await Promise.all(stops.map(el => window.e2eStill(el))); return stops.map(el => window.e2eLook(el)); };
  const what = s => `${s.where ? `${s.where}: ` : ''}${s.tag} "${s.name}"${s.href && ` ${s.href}`}`;

  // Tab, on a page that was just loaded, until the focus leaves the page or is back at the first element. The preview is a
  // frame: inside it the stops are those of the site's page. Once per page: a second walk does not start at the top again
  // in every browser.
  async function walk(page) {
    const stops = [];
    let end = `no end after ${limit} elements`, inside = null, inPlayer = 0, nowhere = 0, tools = 0;
    while (stops.length < limit) {
      await press(page);
      let stop = await page.evaluate(told, [known, signs]);
      if (stop?.frame) {
        const frame = await (await page.evaluateHandle(() => document.activeElement)).contentFrame();
        const within = frame ? await frame.evaluate(told, [known, signs]).catch(() => null) : null;
        if (frame && within) inside = frame;
        stop = within ? { ...within, where: 'preview', id: `preview ${within.n}` } : { ...stop, id: `page ${stop.n}`, name: stop.name || 'frame' };
        // Back on the frame itself, after its elements: the walk through it is over, and it is the last thing on the page.
        if (!within && stops.at(-1)?.where) stop = null;
      } else if (stop) stop.id = `page ${stop.n}`;
      // Chrome drops the focus of a player whose film does not come. The next Tab goes on from there.
      if (!stop && /^(video|audio)$/.test(stops.at(-1)?.tag) && nowhere++ < 3) continue;
      nowhere = 0;
      if (!stop || stop.id === stops[0]?.id) { end = ''; break; }
      // YOOtheme's own tools over an element of the preview come and go with the pointer too: in one walk, not in the next.
      if (stop.where && stop.tool && tools++ < 100) continue;
      // A player has buttons of its own that the page cannot see: Tab goes through them while the player keeps the focus.
      if (stop.id === stops.at(-1)?.id && /^(video|audio)$/.test(stop.tag) && inPlayer++ < 15) continue;
      inPlayer = 0;
      if (stops.some(s => s.id === stop.id)) { end = `after ${what(stops.at(-1))} the focus is on ${what(stop)} again`; break; }
      stops.push(stop);
    }
    // The focus is elsewhere now, or on the last stop only.
    if (end === '') await page.evaluate(() => document.activeElement?.blur?.()).catch(() => {});
    const looks = { page: await page.evaluate(plain), preview: inside ? await inside.evaluate(plain).catch(() => []) : [] };
    for (const s of stops) s.shown = s.inSight === null ? null : s.inSight && s.focused !== looks[s.where ?? 'page'][s.n];
    return { stops: stops.map(({ where = '', tag, name, href, known, sign, focused, inSight, shown }) => ({ where, tag, name, href, known, sign, focused, inSight, shown })), end };
  }

  // axe-core, every rule, the preview's page included. A finding is named by its rule and by the HTML of its element, without
  // the two class names the plugin puts on YOOtheme's own elements: what is wrong with those elements anyway is not new.
  const audit = page => page.evaluate(async known => {
    const found = await window.axe.run(document, { resultTypes: ['violations'], elementRef: true });
    const html = text => text.replace(/\s*\b(yo-builder-element-status-yoolab-locked|yoolab-client(?![-\w]))/g, '').replace(/\sclass="\s*"/g, '').replace(/\s+/g, ' ').slice(0, 160);
    return {
      rules: found.passes.length + found.violations.length,
      violations: found.violations.flatMap(v => v.nodes.map(node => ({
        rule: v.id, impact: v.impact, help: v.help, html: html(node.html),
        known: !!node.element?.matches(known),
      }))),
    };
  }, known);
  // `region` is about the page: YOOtheme's builder has no landmarks, so axe names whatever stands in it, another element each
  // time. Where the page has the finding without the plugin, more elements in it are not one more.
  const added = (now, was) => now.filter(v => !v.known && !was.some(w => w.rule === v.rule && (w.html === v.html || v.rule === 'region')));
  const listed = list => list.map(v => `${v.rule} (${v.impact}): ${v.html}`);
  const same = (a, b) => a.where === b.where && a.tag === b.tag && a.href === b.href && (a.known || a.name === b.name);
  const look = s => `${s.shown === null ? 'waits for the pointer' : s.shown ? 'shown' : 'not shown'}, ${s.focused}`;
  // The plugin's signs: an image for assistive technology, each with a name, none a stop of its own.
  const marks = page => page.evaluate(([signs, locked]) => ({
    client: document.documentElement.classList.contains('yoolab-client'),
    signs: [...document.querySelectorAll(signs)].map(el => ({ role: el.getAttribute('role'), name: el.getAttribute('aria-label') ?? '', stop: el.tabIndex >= 0 })),
    locked: [...document.querySelectorAll(locked)].map(el => el.querySelector(`${signs}[aria-label]`)?.getAttribute('aria-label') ?? ''),
    any: document.querySelectorAll('[class*="yoolab-client"]').length,
  }), [signs, locked]);

  const views = mode === 'with' ? ['visitor', 'agency', 'client'] : ['visitor', 'agency'];
  for (const [size, viewport] of Object.entries(sizes)) {
    seen[size] = {};
    for (const view of views) {
      const name = `${mode} the plugin, ${size}, ${view === 'visitor' ? 'the page of a visitor' : `the builder of ${view === 'agency' ? 'the agency' : 'a client'}`}`;
      const was = before?.[size]?.[view === 'client' ? 'agency' : view]; // a client's builder is held against the agency's without the plugin
      const { context, page, errors, there } = await open(viewport, view === 'visitor' ? '' : view === 'agency' ? 'admin' : 'client', view === 'visitor' ? target : builder);
      check(`${name}: it opens`, there, page.url());
      if (!there) { await context.close(); continue; }
      const carried = await marks(page);
      const found = await audit(page);
      const { stops, end } = await walk(page);
      check(`${name}: axe looked at the page`, found.rules > 0, found.rules);
      check(`${name}: the walk with Tab has an end, nothing holds the focus`, end === '' && stops.length > 0, end || 'no element takes the focus');
      check(`${name}: no script error`, unexplained(errors).length === 0, errors);
      if (mode === 'without' || view === 'visitor') check(`${name}: it carries nothing of the plugin`, carried.any === 0, carried.any);
      if (mode === 'with' && view !== 'visitor') {
        check(`${name}: it carries the plugin's signs`, carried.signs.length > 0 && carried.client === (view === 'client'), carried);
        check(`${name}: every sign is an image with a name`, carried.signs.every(s => s.role === 'img' && s.name.trim() !== ''), carried.signs.filter(s => s.role !== 'img' || s.name.trim() === ''));
        // The agency's signs have a tooltip, as YOOtheme's own status icons have, and UIkit lets the keyboard reach whatever has one.
        // A client's sign has none: its text is in the element's panel.
        check(`${name}: ${view === 'agency' ? 'the keyboard reaches the tooltip of every sign' : 'no sign is a stop of its own'}`, carried.signs.every(s => s.stop === (view === 'agency')), carried.signs.filter(s => s.stop !== (view === 'agency')));
      }
      if (mode === 'with' && view === 'client') {
        check(`${name}: what is locked says so in words, not by its colour alone`, carried.locked.length > 0 && carried.locked.every(text => text === 'Managed by your agency'), carried.locked);
        // axe cannot tell here: YOOtheme's "Edit" link lies over the whole element. So the plugin's grey on its grey is measured.
        const pale = await page.evaluate(locked => {
          const light = colour => { const [r, g, b] = colour.match(/[\d.]+/g).map(v => v / 255).map(v => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
          return [...document.querySelectorAll(locked)].map(el => {
            const { color, backgroundColor } = getComputedStyle(el), [low, high] = [light(color), light(backgroundColor)].sort((a, b) => a - b);
            return { color, backgroundColor, ratio: Math.round((high + 0.05) / (low + 0.05) * 100) / 100 };
          }).filter(({ backgroundColor, ratio }) => !backgroundColor.startsWith('rgb(') || ratio < 4.5);
        }, locked);
        check(`${name}: what is locked can be read, 4.5:1 at least (WCAG AA)`, carried.locked.length > 0 && pale.length === 0, pale);
      }
      if (mode === 'without') {
        const rules = {};
        for (const v of found.violations) rules[v.rule] = { ...v, times: (rules[v.rule]?.times ?? 0) + 1 };
        for (const v of Object.values(rules)) notes.push(`${name}: axe, ${v.rule} (${v.impact}), ${v.times} times: ${v.help}`);
        const dark = stops.filter(s => s.shown === false), pointer = stops.filter(s => s.shown === null);
        if (pointer.length) notes.push(`${name}: ${pointer.length} of ${stops.length} stops are icons that YOOtheme shows to the pointer only, not to the focus`);
        if (dark.length) notes.push(`${name}: the focus does not show on ${dark.length} of ${stops.length} stops, the first ${what(dark[0])}`);
        seen[size][view] = { stops, violations: found.violations.map(({ rule, html }) => ({ rule, html })) };
      } else if (view !== 'client') {
        const signed = stops.filter(s => s.sign), theirs = stops.filter(s => !s.sign);
        const alike = theirs.length === was.stops.length && theirs.every((s, n) => same(s, was.stops[n]));
        const other = alike ? theirs.filter((s, n) => look(s) !== look(was.stops[n])) : [];
        const first = theirs.findIndex((s, n) => !was.stops[n] || !same(s, was.stops[n]));
        check(`${name}: Tab reaches the same elements in the same order as without the plugin${view === 'agency' ? ', and the signs' : ''}`, alike && signed.length === (view === 'agency' ? carried.signs.length : 0), { stops: theirs.length, without: was.stops.length, signs: signed.length, 'first other one': first < 0 ? `none, but without the plugin: ${what(was.stops[theirs.length] ?? {})}` : `${what(theirs[first])}, without the plugin: ${was.stops[first] ? what(was.stops[first]) : 'nothing'}` });
        if (view === 'agency') check(`${name}: the focus shows on every sign`, signed.every(s => s.shown), signed.filter(s => !s.shown).map(what));
        check(`${name}: the focus shows on each element as without the plugin`, other.length === 0, other.slice(0, 5).map(s => `${what(s)}: ${look(s)}`));
        check(`${name}: nothing more for axe than without the plugin`, added(found.violations, was.violations).length === 0, listed(added(found.violations, was.violations)).slice(0, 8));
      } else {
        // Each stop of the client is a stop of YOOtheme's builder, in its order: the plugin takes stops away and adds none.
        const pairs = [];
        let from = 0;
        for (const s of stops) {
          const at = was.stops.findIndex((w, n) => n >= from && same(s, w));
          pairs.push(at < 0 ? null : was.stops[at]);
          if (at >= 0) from = at + 1;
        }
        const extra = stops.filter((s, n) => !pairs[n]), hidden = stops.filter((s, n) => s.inSight === false && pairs[n]?.inSight !== false);
        const other = stops.filter((s, n) => pairs[n] && !s.known && look(s) !== look(pairs[n]));
        check(`${name}: Tab reaches only what is in sight, or out of sight in YOOtheme's builder too`, hidden.length === 0, hidden.map(what));
        check(`${name}: Tab reaches only what YOOtheme's builder has too, in its order`, extra.length === 0, extra.map(what));
        check(`${name}: Tab reaches less than in the agency's builder, the hidden controls are no stops`, stops.length < was.stops.length, { client: stops.length, agency: was.stops.length });
        check(`${name}: the focus shows on each element as in YOOtheme's builder`, other.length === 0, other.slice(0, 5).map(s => `${what(s)}: ${look(s)}`));
        check(`${name}: nothing more for axe than in YOOtheme's builder`, added(found.violations, was.violations).length === 0, listed(added(found.violations, was.violations)).slice(0, 8));
      }
      const told = found.violations.filter(v => v.known);
      if (told.length) notes.push(`${name}: known, ${[...new Set(told.map(v => `${v.rule} (${v.impact})`))].join(', ')}`);
      await context.close();
    }
  }

  if (mode === 'with') {
    // The plugin's controls, with the keyboard alone, each on a page of its own.
    const here = page => page.evaluate(() => {
      const el = document.activeElement;
      if (!el || el === document.body) return 'nothing (the page itself)';
      return `${el.localName} "${(el.getAttribute('aria-label') || el.textContent || el.getAttribute('title') || '').trim().replace(/\s+/g, ' ').slice(0, 40)}"`;
    });
    // Tab (or Shift+Tab) until the focus is on what the test names; false when it never gets there.
    const reach = async (page, test, value, key = 'Tab', most = 300) => {
      for (let n = 0; n < most; n++) {
        await press(page, key);
        if (await page.evaluate(test, value)) return true;
      }
      return false;
    };
    const edit = (page, id) => reach(page, id => document.activeElement?.matches(`[data-id="page#${id}"] > a[aria-label=Edit]`), id);
    const named = (page, text, key) => reach(page, text => (document.activeElement?.textContent ?? '').trim() === text, text, key, 120);
    // Backwards: it stands on top of the panel, and Firefox without a window of its own does not go from the end of the page to its start.
    const back = page => reach(page, () => document.activeElement?.matches('.yo-sidebar-breadcrumb a'), null, 'Shift+Tab', 60);
    const saves = page => { const got = []; page.on('response', r => { if (/(yootheme|[?&]p)=page(&|$)/.test(r.url()) && r.request().method() === 'POST') got.push(r.status()); }); return got; };
    // axe-core on one element: the one with the focus, or the one in the open panel that holds this text and nothing else.
    const axeOn = (page, text = '') => page.evaluate(async text => {
      const el = text === '' ? document.activeElement : [...document.querySelectorAll('.yo-sidebar-section *')].filter(e => e.offsetParent && !e.children.length && e.textContent.includes(text)).pop();
      if (!el || el === document.body) return ['the element is not there'];
      el.setAttribute('data-e2e-axe', '');
      const found = await window.axe.run({ include: [['[data-e2e-axe]']] }, { resultTypes: ['violations'] });
      el.removeAttribute('data-e2e-axe');
      return found.violations.map(v => `${v.id} (${v.impact}): ${v.nodes[0].html.replace(/\s+/g, ' ').slice(0, 160)}`);
    }, text);
    const focusLook = page => page.evaluate(async () => { await window.e2eStill(document.activeElement); const s = getComputedStyle(document.activeElement); return [s.outlineStyle, s.outlineWidth, s.outlineColor, s.boxShadow, s.borderTopColor, s.backgroundColor].join(' '); });

    // The agency: "Client can edit" on an element that is not released, then Save.
    {
      const name = 'with the plugin, keyboard alone, the agency';
      const { context, page, there } = await open(sizes.desktop, 'admin', builder);
      const sent = saves(page);
      check(`${name}: the builder opens`, there, page.url());
      if (there) {
        check(`${name}: Tab reaches the element`, await edit(page, '0-0-0-1'), await here(page));
        await page.keyboard.press('Enter'); await settled(page);
        check(`${name}: Tab reaches the Advanced tab`, await named(page, 'Advanced'), await here(page));
        await page.keyboard.press('Enter'); await settled(page);
        const box = await reach(page, () => document.activeElement?.matches('input[type=checkbox]') && /^\s*Client can edit\s*$/.test(document.activeElement.closest('label')?.textContent ?? ''), null, 'Tab', 60);
        check(`${name}: Tab reaches the checkbox, and its name is "Client can edit"`, box && await page.evaluate(() => (document.activeElement.getAttribute('aria-label') ?? document.activeElement.closest('label').textContent).trim()) === 'Client can edit', await here(page));
        if (box) {
          const wrong = await axeOn(page);
          check(`${name}: nothing for axe on the checkbox`, wrong.length === 0, wrong);
          const focused = await focusLook(page);
          await page.keyboard.press('Space'); await settled(page);
          check(`${name}: Space ticks it, and the focus stays on it`, await page.evaluate(() => document.activeElement?.matches('input[type=checkbox]') && document.activeElement.checked === true), await here(page));
          const handle = await page.evaluateHandle(() => document.activeElement);
          check(`${name}: Shift+Tab reaches "Save Layout"`, await named(page, 'Save Layout', 'Shift+Tab'), await here(page));
          const unfocused = await handle.evaluate(async el => { await window.e2eStill(el); const s = getComputedStyle(el); return [s.outlineStyle, s.outlineWidth, s.outlineColor, s.boxShadow, s.borderTopColor, s.backgroundColor].join(' '); });
          check(`${name}: the focus shows on the checkbox`, focused !== unfocused, focused);
          await page.keyboard.press('Enter');
          await until(page, 15000, () => getComputedStyle(document.querySelector('.yo-savebar')).display === 'none');
          check(`${name}: Enter saves`, sent.length === 1 && sent[0] === 200, sent);
          notes.push(`${name}: after the save the focus is on ${await here(page)} (YOOtheme hides its Save button)`);
          check(`${name}: Shift+Tab reaches the way back to the list`, await back(page), await here(page));
          await page.keyboard.press('Enter'); await settled(page);
          const sign = await page.evaluate(signs => document.querySelector(`[data-id="page#0-0-0-1"] ${signs}`)?.getAttribute('aria-label') ?? '', signs);
          check(`${name}: the element now carries the sign "Clients can edit this"`, sign === 'Clients can edit this', sign);
        }
      }
      await context.close();
    }

    // A client: a new link on the released headline, then Save; then an element that is locked.
    {
      const name = 'with the plugin, keyboard alone, a client';
      const { context, page, there } = await open(sizes.desktop, 'client', builder);
      const sent = saves(page);
      check(`${name}: the builder opens`, there, page.url());
      if (there) {
        const lock = await page.evaluate(locked => document.querySelector(`${locked}[data-id], [data-id]:has(> ${locked}), ${locked}`)?.closest('[data-id]')?.dataset.id.replace('page#', '') ?? '', locked);
        check(`${name}: Tab reaches the released headline`, await edit(page, '0-0-0-0'), await here(page));
        await page.keyboard.press('Enter'); await settled(page);
        notes.push(`${name}: after Enter on an element the focus is on ${await here(page)} (YOOtheme replaces the list by the element's panel)`);
        const field = await reach(page, () => document.activeElement?.matches('input.uk-input[type=text]'), null, 'Tab', 60);
        check(`${name}: Tab reaches a field of the element`, field, await here(page));
        if (field) {
          await page.keyboard.press('ControlOrMeta+a');
          await page.keyboard.type('/reached-by-keyboard');
          check(`${name}: Tab or Shift+Tab reaches "Save Layout"`, await named(page, 'Save Layout', 'Shift+Tab'), await here(page));
          await page.keyboard.press('Enter');
          await until(page, 15000, () => getComputedStyle(document.querySelector('.yo-savebar')).display === 'none');
          check(`${name}: Enter saves`, sent.length === 1 && sent[0] === 200, sent);
          const html = await (await page.request.get(target)).text();
          check(`${name}: the visitor's page has what was typed`, html.includes('/reached-by-keyboard'), html.length);
          notes.push(`${name}: after the save the focus is on ${await here(page)} (YOOtheme hides its Save button)`);
        }
        check(`${name}: Shift+Tab reaches the way back to the list`, await back(page), await here(page));
        await page.keyboard.press('Enter'); await settled(page);
        check(`${name}: the list has a locked element`, lock !== '', lock);
        if (lock !== '') {
          check(`${name}: Tab reaches the locked element`, await edit(page, lock), await here(page));
          await page.keyboard.press('Enter'); await settled(page);
          const panel = await page.evaluate(() => [...document.querySelectorAll('.yo-sidebar-section')].filter(e => e.offsetParent).pop()?.innerText ?? '');
          check(`${name}: Enter on it says why nothing can be changed`, /managed by your agency/i.test(panel), panel.slice(0, 200));
          const wrong = await axeOn(page, 'managed by your agency');
          check(`${name}: nothing for axe on that sentence`, wrong.length === 0, wrong);
          await back(page);
          await page.keyboard.press('Enter'); await settled(page);
        }
        check(`${name}: Tab reaches an element with a text that dynamic content fills`, await edit(page, '0-0-0-3'), await here(page));
        await page.keyboard.press('Enter'); await settled(page);
        const wrong = await axeOn(page, 'Filled in automatically from your site.');
        check(`${name}: its panel says that the text is filled in automatically, and axe finds nothing on that sentence`, wrong.length === 0, wrong);
      }
      await context.close();
    }

    // The ways in that the plugin puts on the CMS's own screens: each takes the focus from the keyboard, shows it, has a
    // name, and axe finds nothing on it.
    const way = async (page, name, selector) => {
      const el = page.locator(selector).first();
      if (await el.count() === 0) { check(`${name}: it is there`, false, selector); return; }
      await el.focus();
      // From the keyboard, so that the browser shows the focus as it does for a person who uses Tab.
      await press(page, 'Shift+Tab'); await press(page);
      await el.evaluate(node => window.e2eStill(node));
      const state = await el.evaluate(node => {
        const s = getComputedStyle(node), box = node.getBoundingClientRect();
        return { has: document.activeElement === node, look: [s.outlineStyle, s.outlineWidth, s.outlineColor, s.boxShadow, s.borderTopColor, s.backgroundColor, s.color, s.textDecorationLine].join(' '),
          inSight: box.width > 0 && box.height > 0 && box.right > 0 && box.bottom > 0 && node.checkVisibility({ opacityProperty: true, visibilityProperty: true }),
          text: (node.getAttribute('aria-label') || node.textContent || node.closest('label')?.textContent || '').trim().replace(/\s+/g, ' ') };
      });
      await press(page);
      await el.evaluate(node => window.e2eStill(node));
      const without = await el.evaluate(node => { const s = getComputedStyle(node); return [s.outlineStyle, s.outlineWidth, s.outlineColor, s.boxShadow, s.borderTopColor, s.backgroundColor, s.color, s.textDecorationLine].join(' '); });
      const found = await page.evaluate(async selector => (await window.axe.run({ include: [[selector]] }, { resultTypes: ['violations'] })).violations.map(v => `${v.id} (${v.impact}): ${v.nodes[0].html.replace(/\s+/g, ' ').slice(0, 120)}`), selector);
      check(`${name}: Tab gets to it, and it is in sight then`, state.has && state.inSight, state);
      check(`${name}: the focus shows on it`, state.look !== without, state.look);
      check(`${name}: it has a name`, state.text !== '', state);
      check(`${name}: nothing for axe`, found.length === 0, found);
    };
    {
      const name = 'with the plugin, ways in';
      const { context, page } = await open(sizes.desktop, 'client', '');
      const admin = joomla ? '/administrator/index.php' : '/wp-admin/';
      await page.goto(base + admin); await settled(page);
      if (joomla) {
        await way(page, `${name}, the dashboard icon "Edit content"`, 'a[href*="section=builder-pages"]');
        await page.goto(`${base}/administrator/index.php?option=com_content&task=article.edit&id=PAGE_ID`); await settled(page);
        await way(page, `${name}, the button on the article form`, 'a[href*="p=customizer"]');
      } else {
        await way(page, `${name}, the menu item "Edit content"`, '#adminmenu a[href*="section=builder-pages"]');
        await page.goto(`${base}/wp-admin/edit.php?post_type=page`); await settled(page);
        await way(page, `${name}, "Edit content" in the list of pages`, '#post-PAGE_ID .row-actions .yoolab-client-mode a');
        await page.goto(target); await settled(page);
        await way(page, `${name}, "Edit content" in the admin bar`, '#wp-admin-bar-yoolab-client-mode a');
      }
      await context.close();
      if (!joomla) {
        // The agency's side: the checkbox that makes a user a client.
        const { context, page } = await open(sizes.desktop, 'admin', '');
        await page.goto(`${base}/wp-admin/users.php?s=client`); await settled(page);
        const profile = await page.evaluate(() => [...document.querySelectorAll('#the-list .username a[href*="user-edit.php"]')].find(a => a.textContent.trim() === 'client')?.href ?? '');
        check(`${name}, the user screen of the client: it is there`, profile !== '', page.url());
        if (profile !== '') {
          await page.goto(profile); await settled(page);
          await way(page, `${name}, the checkbox that makes a user a client`, 'input[type=checkbox][name*="client" i]');
        }
        await context.close();
      }
    }
  }
  return JSON.stringify({ results, notes, seen });
}
