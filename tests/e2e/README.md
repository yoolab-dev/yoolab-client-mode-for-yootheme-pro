# End-to-end tests

They run against real WordPress and Joomla sites with YOOtheme Pro, so they are local only: YOOtheme Pro is commercial and
its zips are read from `../yootheme/`, never committed.

```bash
bin/build.sh all 0.0.0-dev                      # the tests install the built zips
tests/e2e/lab/setup.sh                          # start and prepare the three sites
tests/e2e/run.sh [--no-ui] [wordpress|joomla|joomla54]   # without a name all three, at the same time
docker compose -f tests/e2e/lab/docker-compose.yml down -v   # remove the lab
```

| Site | Address | PHP |
|---|---|---|
| WordPress 7.2 | http://localhost:8680 | 8.4 |
| Joomla 6.2 | http://localhost:8690 | 8.4 |
| Joomla 5.4 | http://localhost:8691 | 8.3 |

- `attack.py` sends requests straight to the server, as a client and as others: released changes must go live, everything else
  must be dropped or refused.
- `ui-client.js` and `ui-agency.js` drive a real browser through `playwright-cli` (variable `PW`). `ui-visitor.js` opens a page
  that a hostile client filled in: no script may run, in the page, its lightbox or a list of articles. `SHOTS=<dir>` keeps the screenshots.
- `seed-*.php` recreate the test page and users before every part.

Not covered: uploading a file in the media picker, elements of other plugins, multisite, multilingual sites, Joomla's front-end
article form, Firefox and Safari.
