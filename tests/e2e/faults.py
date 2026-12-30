#!/usr/bin/env python3
"""What happens when the plugin breaks. Each file of the installed copy is taken away or cut short, as an update that stopped
halfway does, and some of its functions throw. Every time: visitors get the page, the agency can edit, and a client
cannot store or read anything the agency did not release. All of it is undone again, also when the script stops.

Usage: python3 tests/e2e/faults.py <wordpress|joomla|joomla54>   (after run.sh, which installs the plugin and the users)
"""

import copy
import json
import re
import signal
import subprocess
import sys
import time
from datetime import datetime, timezone
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import yt  # noqa: E402

TARGET = sys.argv[1]
JOOMLA = TARGET != "wordpress"
COMPOSE = [str(Path(__file__).parent / "lab/compose.sh")]
SLUG = "yoolab-client-mode-for-yootheme-pro"
PLUGIN = "plugins/system/clientmode" if JOOMLA else f"wp-content/plugins/{SLUG}"
ENTRY = "src/Extension/ClientMode.php" if JOOMLA else f"{SLUG}.php"
passed = failed = 0


def check(name, ok, detail=""):
    global passed, failed
    if ok:
        passed += 1
    else:
        failed += 1
        print(f"FAIL  {TARGET} {name}  -> {str(detail)[:400]}", flush=True)


def run(*args, **options):
    return subprocess.run([*COMPOSE, *args], capture_output=True, text=True, check=True, **options).stdout


def shell(script, *args):
    return run("exec", "-T", TARGET, "sh", "-c", script, "sh", *args)


def seed(*args):
    if JOOMLA:
        return run("exec", "-T", TARGET, "php", "/tests/seed-joomla.php", *args)
    return run("run", "--rm", "-T", "wp-cli", "wp", "eval-file", "/tests/seed-wordpress.php")


def stored():
    if JOOMLA:
        return json.loads(seed("state"))["fulltext"]
    return run("exec", "-T", "db", "mariadb", "-uroot", "-plab-local", "wordpress", "-N", "--raw", "-e", f"SELECT post_content FROM wp_posts WHERE ID = {PID}").strip()


def php_log(since):
    if JOOMLA:
        time.sleep(1)  # Docker collects the output with a delay
        return run("logs", "--no-log-prefix", "--since", since, TARGET) + ""
    return shell(f"tail -c +{since} wp-content/debug.log 2>/dev/null || true")


def log_mark():
    if JOOMLA:
        return datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    return str(int(shell("wc -c <wp-content/debug.log 2>/dev/null || echo 0")) + 1)


def texts(node, found=None):
    """Every element with a text, in order: the first is released, the second is not (seed-*.php)."""
    found = [] if found is None else found
    if "content" in node.get("props", {}):
        found.append(node["props"])
    for child in node.get("children", []):
        texts(child, found)
    return found


def repair():
    shell(f"find {PLUGIN} -depth -name '*.fault' | while read -r f; do rm -rf \"${{f%.fault}}\"; mv \"$f\" \"${{f%.fault}}\"; done")


def hide(file):
    shell(f'mv "{PLUGIN}/$1" "{PLUGIN}/$1.fault"', file)


def cut_short(file):
    shell(f'mv "{PLUGIN}/$1" "{PLUGIN}/$1.fault" && head -c $(($(wc -c <"{PLUGIN}/$1.fault") / 2)) "{PLUGIN}/$1.fault" >"{PLUGIN}/$1"', file)


def inject(file, function):
    code = r"""[, $file, $function] = $argv;
        $code = preg_replace("/(function {$function}\([^{;]*\{)/", "$1 throw new \\Error('injected fault');", file_get_contents($file), 1, $n);
        $n === 1 || exit(1);
        rename($file, "$file.fault"); file_put_contents($file, $code);"""
    run("exec", "-T", TARGET, "php", "-r", code, f"{PLUGIN}/{file}", function)


def look(name, locked):
    """locked: the plugin could not start, so a client gets nothing at all; otherwise only what is guarded."""
    print(f"{passed} passed, {failed} failed; next: {name}", file=sys.stderr, flush=True)
    time.sleep(3)  # OPcache looks at files again every 2 s
    mark, before = log_mark(), stored()

    status, html = yt.Session.request(visitor, PAGE)
    check(f"{name}: visitors get the page", status == 200 and "</html>" in html and "Unmarked text" in html and "injected fault" not in html, (status, html[-200:]))

    status, html, data = admin.open_customizer()
    check(f"{name}: the agency opens the builder", status == 200 and data.get("config"), status)
    page = yt.customizer_data(admin.preview(PAGE, {"config": []})[1]).get("page")
    if page:
        texts(page["content"])[1]["content"] = "<p>Unmarked text</p>"
        status, body = admin.save(page)
        check(f"{name}: the agency saves", status == 200, (status, body))
        before = stored()
    else:
        # Joomla: nobody knows whose preview it is after that fault, so it shows what is stored and sends the editor nothing.
        check(f"{name}: the agency sees the page", "keepClientPage" in name, data.keys())

    status, html, data = client.open_customizer()
    check(f"{name}: no theme settings for a client", "SENTINEL-API-KEY" not in html + json.dumps(data), status)
    if locked:
        check(f"{name}: no builder for a client", status in (403, 500) and not data, status)
    client.csrf, client.session = client.csrf or token[0], client.session or token[1]  # an editor that is still open
    hostile = copy.deepcopy(PAGE_DATA)
    texts(hostile["content"])[1]["content"] = "<p>HACKED</p>"
    status, body = client.save(hostile)
    check(f"{name}: a client cannot change what is not released", "HACKED" not in stored(), (status, body))
    if locked:
        check(f"{name}: a client's save is refused", status in (403, 500) and stored() == before, (status, body))
    side_door(name, before)

    log = php_log(mark)
    if locked:
        check(f"{name}: the log says so", '"where":"boot"' in log, log[-300:])
    check(f"{name}: no fatal error for the visitor or the agency", "PHP Fatal" not in log or not locked, re.findall("PHP Fatal.*", log)[:1])


def side_door(name, before):
    """The CMS's own way to store a page."""
    layout = '<!-- {"type":"layout","children":[]} -->HACKED'
    if JOOMLA:
        status, body = client.api(f"content/articles/{PID}", {"articletext": f"<p>x</p><hr id=\"system-readmore\" />{layout}"}, "PATCH")
    else:
        status, body = client.rest(f"pages/{PID}", {"content": layout}, "POST")
    check(f"{name}: a client cannot replace the page elsewhere", stored() == before, (status, body))


PID = int(seed().strip().splitlines()[-1])
PAGE = f"/index.php?option=com_content&view=article&id={PID}" if JOOMLA else "/client-page/"
Session = {"wordpress": yt.Session, "joomla": yt.JoomlaSession, "joomla54": yt.Joomla54Session}[TARGET]
if JOOMLA:
    yt.STYLE = int(seed("style"))
repair()
admin, client = Session("admin"), Session("client")
visitor = object.__new__(Session)
visitor.opener = yt.urllib.request.build_opener()
client.open_customizer()
token = (client.csrf, client.session)
PAGE_DATA = yt.customizer_data(client.preview(PAGE, {"config": []})[1])["page"]

FAULTS = (
    ("modules/clientmode/src/ElementType.php", "filter"), ("modules/clientmode/src/ElementType.php", "boxes"),
    ("modules/clientmode/src/Content.php", "fields"), ("modules/clientmode/src/Listener/EditorAssets.php", "editor"),
    ("modules/clientmode/src/Listener/EditorAssets.php", "previewStyle"), ("modules/clientmode/src/LayoutGuard.php", "rebuild"),
    ("modules/clientmode/src/LayoutMerger.php", "merge"), ("modules/clientmode/src/LayoutMerger.php", "annotate"),
    ("modules/clientmode/src/EditorData.php", "scrub"), ("modules/clientmode/src/Markup.php", "prepare"),
    *((("modules/clientmode-joomla/src/PreviewGuard.php", "keepClientPage"), ("modules/clientmode-joomla/src/PreviewGuard.php", "rebuildFor"),
       ("modules/clientmode-joomla/src/Entry.php", "icons"), ("modules/clientmode-joomla/src/Entry.php", "button"),
       ("modules/clientmode-joomla/src/RouteGuard.php", "guardSave"))
      if JOOMLA else
      (("modules/clientmode-wordpress/src/PreviewGuard.php", "rebuildPage"), ("modules/clientmode-wordpress/src/Entry.php", "addMenu"),
       ("modules/clientmode-wordpress/src/Entry.php", "editable"), ("modules/clientmode-wordpress/src/Entry.php", "link"),
       ("modules/clientmode-wordpress/src/RouteGuard.php", "guardSave"))),
)
signal.signal(signal.SIGTERM, lambda *_: sys.exit(1))  # so that a stopped run repairs the site too
try:
    look("healthy", locked=False)
    for file, function in FAULTS:
        inject(file, function)
        look(f"fault in {Path(file).stem}::{function}", locked=False)
        repair()
    # Updates.php is WordPress's update notice alone: without it the plugin works as before.
    files = [f for f in shell(f"cd {PLUGIN} && find modules -name '*.php' | sort").split() if not f.endswith("/Updates.php")]
    for file in [*files, *([ENTRY] if JOOMLA else []), "modules"]:
        hide(file)
        look(f"without {file}", locked=True)
        repair()
    for file in [*files, *([ENTRY] if JOOMLA else [])]:
        cut_short(file)
        look(f"with half of {file}", locked=True)
        repair()
    look("repaired", locked=False)
finally:
    repair()
print(f"{TARGET} faults: {passed} passed, {failed} failed")
sys.exit(1 if failed else 0)
