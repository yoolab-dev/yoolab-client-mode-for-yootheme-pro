# End-to-end tests

They run against real WordPress and Joomla sites with YOOtheme Pro, so they are local only: YOOtheme Pro is commercial and
its zips are read from `../yootheme/`, never committed.

```bash
npm ci                                          # once: axe-core, for the browser suite only
bin/build.sh all 0.0.0-dev                      # the tests install the built zips
tests/e2e/lab/setup.sh                          # start and prepare the five sites
tests/e2e/run.sh [--no-ui] [site ...]           # without a name all five, at the same time
tests/e2e/upgrade.sh [site|all]                 # the last release -> this build -> a later one, through each CMS's updater
tests/e2e/lab/compose.sh down -v                # remove the lab
```

| Site | Address | PHP |
|---|---|---|
| `wordpress`: WordPress 7.2 | http://localhost:8850 | 8.4 |
| `joomla`: Joomla 6.2 | http://localhost:8851 | 8.4 |
| `joomla54`: Joomla 5.4 | http://localhost:8852 | 8.4 |
| `wordpress-php86`: WordPress 7.2 | http://localhost:8853 | 8.6, reports everything |
| `joomla-php85`: Joomla 6.2 | http://localhost:8854 | 8.5, reports everything |

The last two run the newest PHP of the official images. There PHP reports deprecations and notices too, and a run fails
when PHP says anything about this plugin (`silent` in `lib.sh`); what it says about other code is printed as a note.

**Several suites at the same time.** `LANE=<1 to 9>` before any of these commands uses a copy of the whole lab, with its own
containers, databases and address: `LANE=2` is on `127.0.0.3`, same ports. So each browser and the upgrade test can have one.
Build once before they start (`bin/build.sh all 0.0.0-dev`), because they share `dist/`, and give `upgrade.sh` that version
(`VERSION=0.0.0-dev`), or it builds again. `LANE=2 tests/e2e/lab/compose.sh down -v` removes a copy.

- `attack.py` sends requests straight to the server, as a client and as others: released changes must go live, everything else
  must be dropped or refused.
- `faults.py` takes each file of the installed plugin away, cuts it short or lets a function throw: visitors and the agency go
  on, a client gets nothing that was not released.
- `ui-client.js` and `ui-agency.js` drive a real browser through `playwright-cli` (variable `PW` or `PLAYWRIGHT_CLI`). `ui-visitor.js` opens a page
  that a hostile client filled in: no script may run, in the page, its lightbox or a list of articles. `SHOTS=<dir>` keeps the screenshots.
- `a11y.e2e.js` looks at what the plugin shows with the Tab key and with axe-core, on a desktop and on a phone. It runs with
  the plugin off first: what is wrong there is YOOtheme's, the theme's or the content's, and is printed as a note. With the
  plugin on, the page of a visitor and the builder of the agency must add nothing to that and keep the order of the Tab key
  (the agency's signs are stops in between: they have a tooltip, like YOOtheme's own icons); the builder of a client must add
  nothing either, and Tab must reach nothing that YOOtheme's builder does not have or show. Then the keyboard alone releases
  an element, edits it as a client, opens a locked one, and gets to every link and checkbox the plugin puts on the CMS's own
  screens. `A11Y=only` runs this part alone, `A11Y=0` leaves it out.
- `seed-*.php` recreate the test page and users before every part.
- `works.py <site> prepare` and `works.py <site> address` serve a load test: the test page and users again, and the two pages it
  asks for. They stop with a message on a site where the plugin is not installed, because such a test would compare a page
  with itself.
- `works.py <site> targets` prints signed-in requests for a load test: the plugin changes nothing on a visitor's page, so a load
  test of those pages alone would compare each with itself.

**A void run.** Chrome gives up every request that still waits for a connection when a network address appears or disappears on
the machine, and one does whenever a container starts or stops. A flow that lost a request to the lab this way proves nothing:
`run.sh` says `void, run again` and repeats that flow, three times at most. No other failure is repeated.

**A request that is cut off.** Firefox and WebKit report a script error when a flow leaves a page whose own request still waits
for its answer (YOOtheme's list of pages, Joomla's scheduler), on a busy machine more often. Such an error does not count; one
for a request that failed for any other reason does (`unexplained` in `run.sh`).

Firefox and WebKit run the browser flows through the stand-in for `playwright-cli` of the skill `yootheme-plugin-repo`
(`BROWSER=firefox PW=<skill>/scripts/browser-cli.sh tests/e2e/run.sh`); the server checks and the faults need no browser and
run with Chrome only.

Not covered: a screen reader (axe-core finds only what a program can find), uploading a file in the media picker, elements of
other plugins, multisite, multilingual sites, Joomla's front-end article form, Safari itself (WebKit is its engine).
