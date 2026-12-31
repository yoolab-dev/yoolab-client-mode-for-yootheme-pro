# End-to-end tests

They run against real WordPress and Joomla sites with YOOtheme Pro, so they are local only: YOOtheme Pro is commercial and
its zips are read from `../yootheme/`, never committed.

```bash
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

- `attack.py` sends requests straight to the server, as a client and as others: released changes must go live, everything else
  must be dropped or refused.
- `faults.py` takes each file of the installed plugin away, cuts it short or lets a function throw: visitors and the agency go
  on, a client gets nothing that was not released.
- `ui-client.js` and `ui-agency.js` drive a real browser through `playwright-cli` (variable `PW`). `ui-visitor.js` opens a page
  that a hostile client filled in: no script may run, in the page, its lightbox or a list of articles. `SHOTS=<dir>` keeps the screenshots.
- `seed-*.php` recreate the test page and users before every part.

Firefox and WebKit run the browser flows through the stand-in for `playwright-cli` of the skill `yootheme-plugin-repo`
(`BROWSER=firefox PW=<skill>/scripts/browser-cli.sh tests/e2e/run.sh`); the server checks and the faults need no browser and
run with Chrome only.

Not covered: uploading a file in the media picker, elements of other plugins, multisite, multilingual sites, Joomla's front-end
article form, Safari itself (WebKit is its engine).
