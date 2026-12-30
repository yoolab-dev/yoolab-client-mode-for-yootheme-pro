#!/usr/bin/env python3
"""One client's visit: a released text is saved, another one is not. Exit 0 = Client Mode does its work.

Usage: python3 tests/e2e/works.py <wordpress|joomla|joomla54> <id of the page> [id of the template style]
"""

import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import yt  # noqa: E402

target, page_id, yt.STYLE = sys.argv[1], sys.argv[2], (sys.argv[3:] or ["0"])[0]
address = "/client-page/" if target == "wordpress" else f"/index.php?option=com_content&view=article&id={page_id}"
client = {"wordpress": yt.Session, "joomla": yt.JoomlaSession, "joomla54": yt.Joomla54Session}[target]("client")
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
