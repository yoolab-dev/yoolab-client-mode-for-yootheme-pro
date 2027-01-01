#!/usr/bin/env python3
"""Does the installed plugin do its work? One client's visit: a released text is saved, another one is not.

Usage: python3 tests/e2e/works.py <a site of the lab> [check|prepare|address|targets]
  check (default): the visit, on the test page as it is. Exit 0 = Client Mode does its work. upgrade.sh compares the
    layouts before and after an update, so nothing is made new here.
  prepare: the users and the test page again, for a load test
  address: the pages a load test asks for, one in a line: the test page as a visitor gets it, and the sign-in page
  targets: for a load test that signs in, as vegeta reads them: the agency opens the customizer, where the plugin goes through
    every element; the client opens the dashboard; a visitor opens the test page. Visitors get the same page with and without
    the plugin, so their pages alone would prove nothing. The cookies are those of this lab's users.
"""

import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import yt  # noqa: E402
from site_under_test import JOOMLA, TARGET, inside, seed  # noqa: E402

mode = (sys.argv[2:] or ["check"])[0]
if mode not in ("check", "prepare", "address", "targets"):
    sys.exit(__doc__)


def installed():
    """The plugin's files are on the site: the CMS's own uninstall takes them away."""
    entry = "plugins/system/clientmode/services/provider.php" if JOOMLA else "wp-content/plugins/yoolab-client-mode-for-yootheme-pro/yoolab-client-mode-for-yootheme-pro.php"
    try:
        inside("test", "-f", entry)
    except RuntimeError:
        return False
    return True


# A load test compares the pages with the plugin off and on. On a site without the plugin it would compare a page with
# itself and find nothing: say so.
if mode in ("prepare", "address", "targets") and not installed():
    print(f"works: the plugin is not installed on {TARGET}, run tests/e2e/run.sh {TARGET} first", file=sys.stderr)
    sys.exit(2)
if mode == "prepare":
    seed()
    sys.exit(0)

address = "/client-page/"
if JOOMLA:
    found = json.loads(seed("find", "Client page") or "null")
    if not found:
        sys.exit(f"works: {TARGET} has no test page, make it with: python3 tests/e2e/works.py {TARGET} prepare")
    address = f"/index.php?option=com_content&view=article&id={found['id']}"
    yt.STYLE = seed("style").strip()
if mode == "address":
    site = yt.session_for(TARGET).BASE
    print(site + address)
    print(site + ("/administrator/index.php" if JOOMLA else "/wp-login.php"))
    sys.exit(0)

if mode == "targets":
    agency, client = yt.session_for(TARGET)("admin"), yt.session_for(TARGET)("client")
    for session, path in ((agency, agency.route_url("customizer", {})), (client, "/administrator/index.php" if JOOMLA else "/wp-admin/index.php"), (None, address)):
        print(f"GET {agency.BASE}{path}")
        if session:
            print("Cookie: " + "; ".join(f"{cookie.name}={cookie.value}" for cookie in session.jar))
        print()
    sys.exit(0)

client = yt.session_for(TARGET)("client")
client.open_customizer()
page = yt.customizer_data(client.preview(address, {"config": []})[1]).get("page")
if not page:
    sys.exit("the client gets no builder")
first, second = page["content"]["children"][0]["children"][0]["children"][0]["children"][:2]
first["props"]["content"] = "Saved by the client"
second["props"]["content"] = "<p>HACKED</p>"
status, body = client.save(page)
_, public = client.request(address)
if status != 200 or "Saved by the client" not in public or "HACKED" in public or "Unmarked text" not in public:
    sys.exit(f"status {status}: {body[:200]}")
