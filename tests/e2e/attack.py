#!/usr/bin/env python3
"""Server-side checks: every request goes straight to the server, no editor UI.

Run through tests/e2e/run.sh, or alone after it: python3 tests/e2e/attack.py [wordpress|joomla|joomla54] [plant]. Resets the
page before each group. "plant" only leaves a client's hostile values on the page, for the browser (ui-visitor.js). The first groups are the same for both CMSs; the last ones cover what only that CMS has.
"""

import base64
import copy
import html as html_lib
import json
import re
import subprocess
import sys
import time
import urllib.parse
from html.parser import HTMLParser
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import yt  # noqa: E402
from yt import customizer_data  # noqa: E402

COMPOSE = ["docker", "compose", "-f", str(Path(__file__).parent / "lab/docker-compose.yml")]
TARGET = (sys.argv[1:] or ["wordpress"])[0]
JOOMLA = TARGET != "wordpress"
Session = {"wordpress": yt.Session, "joomla": yt.JoomlaSession, "joomla54": yt.Joomla54Session}[TARGET]
results = []


def check(name, ok, detail=""):
    results.append(bool(ok))
    print(f"{'PASS' if ok else 'FAIL'}  {name}" + ("" if ok else f"  -> {str(detail)[:300]}"))


def wp(*args):
    out = subprocess.run(
        [*COMPOSE, "--profile", "tools", "run", "--rm", "-T", "wp-cli", "wp", *args],
        capture_output=True, text=True, check=True,
    )
    return out.stdout


def joomla(*args):
    command = [*COMPOSE, "exec", "-T", TARGET, "php", "/tests/seed-joomla.php"]
    return subprocess.run([*command, *args], capture_output=True, text=True, check=True).stdout


def log_lines():
    """What this plugin wrote to the PHP error log: a file on WordPress, the container's output on Joomla."""
    command = ["logs", "--no-log-prefix", TARGET] if JOOMLA else ["exec", "-T", TARGET, "cat", "wp-content/debug.log"]
    out = subprocess.run([*COMPOSE, *command], capture_output=True, text=True, check=True)
    return [json.JSONDecoder().raw_decode(line[line.index("{"):])[0] for line in (out.stdout + out.stderr).splitlines() if '{"plugin":"clientmode"' in line]


def log_size():
    return len(log_lines())


def log_since(mark):
    if JOOMLA:
        time.sleep(1)  # Docker collects the output with a delay
    return log_lines()[mark:]


def reset():
    if JOOMLA:
        return int(joomla().strip().splitlines()[-1])
    return int(wp("eval-file", "/tests/seed-wordpress.php").strip().splitlines()[-1])


def stored():
    if JOOMLA:
        row = json.loads(joomla("state"))
        return row["introtext"] + "\n" + row["fulltext"]
    return wp("post", "get", str(PID), "--field=post_content")


class Handlers(HTMLParser):
    """Collects real on* attributes: `src="x onerror=…"` is only text inside one attribute."""

    def __init__(self, html):
        super().__init__()
        self.found = []
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        self.found += [name for name, value in attrs if name.startswith("on") and value != "void 0"]


def caption(value):
    """What the lightbox makes of a text: YOOtheme encodes it into data-caption (without encoding references again) and
    UIkit reads that attribute back as HTML."""
    return html_lib.unescape(re.sub(r"&(?!(?:#\d+|#[xX][0-9a-fA-F]+|[A-Za-z][A-Za-z0-9]*);)", "&amp;", value))


def tree(content):
    return json.loads(re.search(r"<!--\s?({.*})\s?-->", content).group(1))


def load(session):
    session.open_customizer()
    _, html = session.preview(PAGE, {"config": []})
    return customizer_data(html).get("page")


def column(page, section=0):
    return page["content"]["children"][section]["children"][0]["children"][0]["children"]


def strip(node, content=("content", "title", "link")):
    """The layout without its content values: must never change through a client."""
    node = copy.deepcopy(node)
    for key in content:
        node.get("props", {}).pop(key, None)
    node["children"] = [strip(c, content) for c in node.get("children", [])]
    return node


ATTACK = "<img src=x onerror=alert({})>"
ENCODED = (
    ("encoded", html_lib.escape(ATTACK)),
    ("encoded twice", html_lib.escape(html_lib.escape(ATTACK))),
    ("numeric", ATTACK.replace("<", "&#60;")),
    ("hexadecimal", ATTACK.replace("<", "&#x3C;")),
    ("numeric, no semicolon", ATTACK.replace("<", "&#60")),
    ("nested numeric", ATTACK.replace("<", "&amp;#60;")),
    ("after a line break", "One<br>" + html_lib.escape(ATTACK)),
    ("split by a tag", "&l<b></b>t;img src=x onerror=alert({})&gt;"),
)


def plant():
    """The agency builds a lightbox gallery with one item per attack, a client fills it in. Every attack alerts its own number."""
    admin = Session("admin")
    p = load(admin)
    grid = column(p, 1)[1]
    grid["props"]["lightbox"] = True
    grid["children"] = [{"type": "grid_item", "props": {"title": f"Item {i}"}} for i in range(len(ENCODED) + 1)]
    status, _ = admin.save(p)
    p = load(client)
    refused = copy.deepcopy(p)
    column(refused)[0]["props"]["link"] = "javascript&amp;#58;alert(200)"
    # The files do not exist, so an `onerror` that gets out of the alt text runs.
    items = [node["props"] for node in column(p, 1)[1]["children"]]
    for i, (_, value) in enumerate(ENCODED):
        items[i].update(image=f"{FOLDER}/{i}.jpg", title=value.format(10 + i), content=f"<p>{value.format(20 + i)}</p>",
                        image_alt=f'x" onerror="alert({100 + i})')
    items[-1].update(image=f"{FOLDER}/normal.jpg", title='Tom & "Ann" <3', content="<p>A <strong>bold</strong> caption, 1 &lt; 2</p>")
    return [status, client.save(refused)[0], client.save(p)[0]]


FOLDER = "images" if JOOMLA else "wp-content/uploads"
PID = reset()
PAGE = f"/index.php?option=com_content&view=article&id={PID}" if JOOMLA else "/client-page/"
if JOOMLA:
    yt.STYLE = int(joomla("style"))
client = Session("client")
if sys.argv[2:] == ["plant"]:
    sys.exit(0 if plant() == [200, 422, 200] else 1)
page = load(client)
original = tree(stored())

print("\n# Released changes go live")
p = copy.deepcopy(page)
column(p)[0]["props"]["content"] = "New headline <strong>ok</strong>"
column(p, 1)[1]["children"][0]["props"]["title"] = "New item"
status, body = client.save(p)
after = tree(stored())
_, public = client.request(PAGE)
check("marked headline saved", status == 200 and "New headline <strong>ok</strong>" in public, (status, body))
check("inherited grid item saved", "New item" in public)
check("agency HTML kept byte for byte", 'onclick=\\"void 0\\"' in stored(), stored())
load(client)
check("editor-only flag is not stored", "yoolab_client_open" not in stored())

p = load(client)
column(p, 1)[1]["children"][0]["props"]["title"] = "One<br>two<br />three <i>four</i>"
status, _ = client.save(p)
_, public = client.request(PAGE)
check("line breaks of a title stay, other tags go", status == 200 and "One<br>two<br>three four" in public, status)

print("\n# Everything else is dropped")
PID = reset(); page = load(client); base = tree(stored())
client.save(page)  # normalised by YOOtheme's own load/save, no change
base_raw = stored()
base = tree(base_raw)
p = load(client)
column(p)[0]["props"].update(content="Allowed", title_element="h6", css=".el{color:red}", attributes="onclick=alert(1)", **{"class": "hacked"})
column(p)[1]["props"].update(content="<p>HACKED unmarked</p>", yoolab_client=True)
column(p)[2]["props"]["content"] = "<script>alert('html')</script>"
column(p, 1)[2]["props"] = {"content": "<p>HACKED kept text</p>", "yoolab_client": True}
column(p, 1)[3]["props"] = {"yoolab_client": True}
column(p, 1)[3]["children"][0]["props"]["title"] = "HACKED kept item"
column(p)[3]["props"]["content"] = "HACKED bound"
column(p)[0]["source"] = {"query": {"name": "users"}, "props": {"content": {"name": "email"}}}
p["content"]["children"][0]["props"]["style"] = "primary"
status, body = client.save(p)
raw = stored()
check("save accepted, released value applied", status == 200 and "Allowed" in raw, (status, body))
for bad in ("HACKED", "alert(", "hacked", "h6", '"users"', '"primary"'):
    check(f"dropped: {bad}", bad not in raw)
check("structure and settings identical", strip(tree(raw)) == strip(base))
check("kept elements are as stored", raw.count("Kept text") == base_raw.count("Kept text") > 0 and raw.count("Kept item") == base_raw.count("Kept item") > 0)

print("\n# Hostile content in a released field")
for label, value, bad in (
    ("script tag", "A<script>alert(1)</script>", "<script"),
    ("event handler", '<img src=x onerror="alert(1)">', "onerror"),
    ("javascript link", '<a href="javascript:alert(1)">x</a>', "javascript:"),
    ("uk attribute", '<a data-uk-tooltip="title: <img src=x onerror=alert(1)>" uk-tooltip="x">x</a>', "uk-tooltip"),
    ("iframe", '<iframe src="https://evil.test"></iframe>', "iframe"),
    ("comment breakout", 'x --> <script>alert(2)</script> <!-- {"type":"layout"} -->', "alert(2)</script>"),
):
    p = load(client)
    column(p)[0]["props"]["content"] = value
    status, _ = client.save(p)
    raw = stored()
    value = column({"content": tree(raw)})[0]["props"].get("content", "")
    clean = not Handlers(value).found and not Handlers(raw.split("<!--")[0]).found if bad == "onerror" else bad not in raw
    # Nothing is left of the iframe, so that save is refused as a whole.
    check(f"cleaned: {label}", status == (422 if bad == "iframe" else 200) and clean and tree(raw)["type"] == "layout", (status, value))
p = load(client)
item = column(p, 1)[1]["children"][0]["props"]
item.update(title="<b onclick=x>T</b>")
status, _ = client.save(p)
check("cleaned: plain text", status == 200 and "onclick=x" not in stored(), status)

print("\n# A value that cannot be stored: say so, keep the old one")
picture = "images/joomla_black.png" if JOOMLA else "/wp-content/uploads/old.jpg"
for name, bad, word in (("link", "javascript:alert(1)", "link"), ("image", "https://evil.test/x.png", "media library")):
    p = load(client); column(p, 1)[1]["children"][0]["props"].update(link="sms:+5511999", image=picture)
    status, body = client.save(p); before = stored()
    check(f"good {name} is saved", status == 200 and "sms:+5511999" in before and picture in before, (status, body))
    p = load(client); column(p, 1)[1]["children"][0]["props"][name] = bad
    status, body = client.save(p)
    check(f"refused {name}: 422 with a reason", status == 422 and json.loads(body).startswith("Not saved.") and word in body, (status, body))
    check(f"refused {name}: the stored value stays", stored() == before)
for link in ("sample-page/", "/sample-page/", "menu.pdf", "#contact", "tel:+5511999", "https://wa.me/55?text=a%20b&x=1"):
    p = load(client); column(p, 1)[1]["children"][0]["props"]["link"] = link
    status, _ = client.save(p)
    now = column({"content": tree(stored())}, 1)[1]["children"][0]["props"].get("link")
    check(f"link stays as typed: {link}", status == 200 and now == link, (status, now))
PID = reset()

print("\n# Videos, table headings, dates, places and sublayouts")
YOUTUBE = "https://youtu.be/dQw4w9WgXcQ"
SHOWN = ("youtube.com/embed/dQw4w9WgXcQ", "New head", "New days", "2031-02-28T", "New inner")


def more(page):
    video, table, countdown, newsletter, places, sublayout, _ = column(page, 2)
    return video, table, countdown, newsletter, places["children"][0], sublayout["children"][0]["children"][0]["children"]


client.save(load(client))
base = tree(stored())
p = load(client)
video, table, countdown, newsletter, place, inner = more(p)
new = [(video, {"video": YOUTUBE, "video_title": 'A "good" video', "poster": picture}), (table, {"table_head_title": "New head"}),
       (countdown, {"date": "2031-02-28T09:30:00.000Z", "label_days": "New days"}), (newsletter, {"label_email": "New address", "label_button": "New button"}),
       (place, {"location": "48.2082,16.3738", "title": "New place"}), (inner[0], {"content": "New inner"})]
for element, props in new:
    element["props"].update(props)
inner[1]["props"]["content"] = "<p>HACKED inner</p>"
status, body = client.save(p)
raw = stored()
_, public = client.request(PAGE)
video, table, countdown, newsletter, place, inner = more({"content": tree(raw)})
for element, props in zip((video, table, countdown, newsletter, place, inner[0]), [props for _, props in new]):
    now = {name: html_lib.unescape(str(element["props"].get(name))) for name in props}
    check(f"saved: {element['type']}", status == 200 and now == props, (status, body, now))
check("...and shown", all(text in public for text in SHOWN), [text for text in SHOWN if text not in public])
frames = "".join(re.findall(r"<iframe[^>]*>", public))
check("quotes stay inside their attribute", 'title="A &quot;good&quot; video"' in frames and not Handlers(frames).found, frames)
check("a lock inside a sublayout holds", "HACKED" not in raw and "Kept inner" in raw)
content = {name for _, props in new for name in props}
check("nothing else changed", strip(tree(raw), content) == strip(base, content))
before = stored()
for index, prop, bad, word in ((0, "video", "https://evil.test/x.mp4", "YouTube or Vimeo"), (0, "video", f'{YOUTUBE}"onload="alert(1)', "YouTube or Vimeo"),
                               (0, "poster", "https://evil.test/x.png", "media library"), (2, "date", "2031-01-01; reload: true", "not a date"),
                               (4, "location", '1,2"><script>', "not found on the map")):
    p = load(client); more(p)[index]["props"][prop] = bad
    status, body = client.save(p)
    check(f"refused {prop} {bad}: 422 with a reason, the old value stays", status == 422 and word in body and stored() == before, (status, body))
p = load(client); more(p)[3]["props"]["provider"] = {"name": "mailchimp", "after_submit": "redirect", "redirect": "https://evil.test"}
status, _ = client.save(p)
check("where a newsletter form sends people stays with the agency", status == 200 and "evil.test" not in stored(), status)
p = load(client); more(p)[5].append({"type": "html", "props": {"content": "HACKED"}})
status, body = client.save(p)
check("a sublayout keeps its structure", status == 422 and "HACKED" not in stored(), (status, body))

print("\n# Hostile values in the saved HTML, the lightbox and links")
PID = reset()
layout = json.dumps({"type": "layout", "children": [{"type": "section", "children": [{"type": "row", "children": [{"type": "column", "children": [
    {"type": "html", "props": {"content": "IMAGEHACK"}}]}]}]}]})


def save_item(**props):
    """Saves the first grid item with these values: the answer, its stored props and the saved HTML."""
    p = load(client)
    column(p, 1)[1]["children"][0]["props"].update(props)
    status, _ = client.save(p)
    raw = stored()
    return status, column({"content": tree(raw)}, 1)[1]["children"][0]["props"], raw.split("<!--")[0]


status, item, _ = save_item(image=f"{FOLDER}/x<!-- {layout} -->.jpg")
_, public = client.request(PAGE)
check("image address cannot bring a layout", status == 422 and "IMAGEHACK" not in stored() + public and not item.get("image"), item)
status, item, intro = save_item(image=f"{FOLDER}/x.jpg", image_alt='x" onerror="alert(1)')
check("image is saved (so the next check is real)", status == 200 and f"{FOLDER}/x.jpg" in intro, intro)
check("alt text cannot leave its attribute", not Handlers(intro).found, intro)
save_item(image_alt='He said "it\'s"')
shown = column(load(client), 1)[1]["children"][0]["props"].get("image_alt")
check("quotes in an alt text come back as typed", shown == 'He said "it\'s"', shown)
for label, value in ENCODED:
    status, item, _ = save_item(title=value, content=f"<p>{value}</p>")
    values = [item.get("title", ""), item.get("content", "")]
    check(f"no live markup in a lightbox caption: {label}", status == 200 and not any(Handlers(v).found + Handlers(caption(v)).found for v in values), values)
for attribute in ("src", "href", "poster", "data-src"):
    value = f"A {attribute}='x' onerror=alert(1) z"
    status, item, _ = save_item(image=f"{FOLDER}/x.jpg", title=value, image_alt=value, content=f'<p><a href="/" title="{value}">Text</a></p>')
    _, public = client.request(PAGE)
    check(f"an address written in a text stays text: {attribute}", status == 200 and "Text</a>" in public and "onerror" not in Handlers(public).found, item)
status, _, _ = save_item(link="/?" + "a" * 10000)
check("a link of thousands of characters is refused", status == 422, status)
status, item, _ = save_item(title='a < b, <3 and "quotes"', content="<p>1 &lt; 2 &amp; 3</p>")
_, public = client.request(PAGE)
check("normal signs still show", 'a < b, <3 and "quotes"' in html_lib.unescape(public) and "1 < 2 & 3" in html_lib.unescape(public), item)
_, item, _ = save_item(title="70%cacau, 100%de", content="<p>50%ab</p>", image_alt="30%ff")
check("a percent sign is kept", (item.get("title"), item.get("content"), item.get("image_alt")) == ("70%cacau, 100%de", "<p>50%ab</p>", "30%ff"), item)
for value in ("javascript&#58;alert(1)", "javascript&#58alert(1)", "javascript&#58alert(1)//?:", "javascript&amp;#58;alert(1)"):
    _, item, _ = save_item(link=value)
    link = item.get("link", "")
    check(f"link with a hidden scheme: {value}", not html_lib.unescape(html_lib.unescape(link)).startswith("javascript:"), link)
_, item, _ = save_item(link="mailto:a@example.org")
check("normal link still saved", item.get("link") == "mailto:a@example.org", item)

print("\n# Structure")
for label, change in (
    ("remove an element", lambda c: c.pop(1)),
    ("duplicate an element", lambda c: c.append(copy.deepcopy(c[0]))),
    ("reorder different elements", lambda c: c.insert(0, c.pop(1))),
    ("change an element's type", lambda c: c[1].update(type="html")),
):
    p = load(client); before = stored()
    change(column(p))
    status, _ = client.save(p)
    check(f"refused: {label}", status == 422 and stored() == before, status)
p = load(client); before = stored()
p["content"] = None
status, _ = client.save(p)
check("refused: empty layout", status == 422 and stored() == before, status)

print("\n# Preview")
p = load(client)
column(p)[0]["props"]["content"] = "Preview ok"
column(p)[1]["props"]["content"] = "<p>PREVIEWHACK</p>"
column(p)[1]["source"] = {"query": {"name": "users"}, "props": {"content": {"name": "email"}}}
status, html = client.preview(PAGE, {"page": {"id": PID, "content": p["content"]}, "config": [
    {"type": "CHANGE", "path": ["logo", "text"], "value": "CONFIGHACK"},
    {"type": "CHANGE", "path": ["site_title"], "value": "CONFIGHACK"}, {"type": "CHANGE", "path": ["custom_js"], "value": "<script>CONFIGHACK</script>"}]})
check("released change is previewed", status == 200 and "Preview ok" in html)
check("unreleased change is not rendered", "PREVIEWHACK" not in html and "@example.test" not in html)
check("sent theme settings are ignored", "CONFIGHACK" not in html)
_, html = client.request(PAGE)
check("preview is not published", "Preview ok" not in html)
evil = {"type": "layout", "children": [{"type": "section", "children": [{"type": "row", "children": [{"type": "column", "children": [{"type": "html", "props": {"content": "INJECTED"}}]}]}]}]}
_, html = client.preview(PAGE, {"page": {"id": PID, "content": evil}, "template": {"id": "x", "layout": evil}})
check("invented layout is not rendered", "INJECTED" not in html)
# PHP's lax decoder reads this, its strict one does not.
encoded = base64.b64encode(json.dumps({"admin": True, "template": {"id": "x", "layout": evil}, "config": [
    {"type": "CHANGE", "path": ["logo", "text"], "value": "CONFIGHACK"}, {"type": "CHANGE", "path": ["custom_js"], "value": "<script>CONFIGHACK</script>"}]}).encode()).decode()
status, html = client.request(PAGE, {"customizer": f"{encoded[:8]}={encoded[8:]}", "customizer_session": client.session})
check("malformed base64 does not get settings or templates through", status == 200 and "CONFIGHACK" not in html and "INJECTED" not in html, status)

print("\n# Other users and pages")
p = load(client); keep = copy.deepcopy(p)
admin = Session("admin")
q = load(admin); column(q)[0]["props"]["content"] = "Agency edit"; column(q)[1]["props"]["content"] = "<p>Agency locked text</p>"
q["content"]["children"][0]["props"]["padding"] = "large"
status, _ = admin.save(q)
check("agency still saves freely", status == 200 and "Agency edit" in stored(), status)
column(keep)[0]["props"]["content"] = "Late client edit"
mark = log_size()
status, body = client.save(keep)
check("no save is logged while YOOtheme asks about a newer version", "client_save" not in [x["event"] for x in log_since(mark)], log_since(mark))
check("client is told about a newer version", "hasCollision" in body and "Agency edit" in stored(), (status, body))
column(keep)[1]["props"]["content"] = "<p>Late unreleased edit</p>"
mark = log_size()
status, body = client.save(keep, overwrite=True)
check("the save itself is logged once", [(x["page"], x["changed"]) for x in log_since(mark) if x["event"] == "client_save"] == [(PID, 1)], log_since(mark))
raw = stored()
check("...and can save over it, released values only", status == 200 and "hasCollision" not in body and "Late client edit" in raw
      and "Agency locked text" in raw and "Late unreleased" not in raw and '"padding":"large"' in raw, (status, body))
q = load(admin); column(q).pop(1); admin.save(q); before = stored()
status, body = client.save(keep, overwrite=True)
check("page with another structure: refused with a reason", status == 422 and "reload the page" in body and stored() == before, (status, body))
PID = reset()
author = Session("client_author"); author.open_customizer()
status, _ = author.save(keep)
check("client without rights on the page: 403", status == 403, status)
_, html = author.preview(PAGE, {"config": []})
check("...and does not receive its layout", "page" not in customizer_data(html))
status, body = client.route("builder/pages")
check("page list: only builder pages the client may edit", status == 200 and [x["id"] for x in json.loads(body)] == [PID], (status, body))
status, body = author.route("builder/pages")
check("page list: empty for a client without rights", status == 200 and json.loads(body) == [], (status, body))


def wordpress_doors():
    global PID
    plain = Session("plain"); status, _, _ = plain.open_customizer()
    check("Editor who is not a client: still 403", status == 403, status)
    plain.csrf = client.csrf
    status, _ = plain.save(keep)
    check("...cannot save either", status in (400, 401, 403), status)

    print("\n# Around the builder: WordPress' own editor and REST API")
    PID = reset(); before = stored()
    layout = '<!-- {"type":"layout","children":[{"type":"section","children":[{"type":"row","children":[{"type":"column","children":[{"type":"html","props":{"content":"RESTHACK"}}]}]}]}]} -->'
    mark = log_size()
    status, body = client.rest(f"pages/{PID}", {"content": layout})
    check("REST cannot replace a builder page, and says so", status == 403 and "Not saved." in body and stored() == before, (status, body))
    check("...and it is in the log once", [(x["event"], x["page"]) for x in log_since(mark)] == [("content_refused", PID)], log_since(mark))
    status, body = client.rest(f"pages/{PID}", {"content": "plain text"})
    check("REST cannot remove the layout, and says so", status == 403 and "Not saved." in body and stored() == before, (status, body))
    raw = json.loads(client.rest(f"pages/{PID}?context=edit")[1])["content"]["raw"]
    status, _ = client.rest(f"pages/{PID}", {"title": "Client page", "content": raw.replace("<h1>", "<h1 class='x'>")})
    check("a title is saved even when the editor reformats the text around the layout", status == 200 and stored() == before, status)
    xmlrpc = lambda fields: client.request("/xmlrpc.php", (  # noqa: E731
        "<?xml version='1.0'?><methodCall><methodName>wp.editPost</methodName><params>"
        "<param><value><int>1</int></value></param><param><value>client</value></param><param><value>yootheme-local-123</value></param>"
        f"<param><value><int>{PID}</int></value></param><param><value><struct>"
        + "".join(f"<member><name>{k}</name><value><string>{html_lib.escape(v)}</string></value></member>" for k, v in fields.items())
        + "</struct></value></param></params></methodCall>").encode(), {"Content-Type": "text/xml"})
    status, body = xmlrpc({"post_content": "plain text"})
    check("XML-RPC cannot replace a builder page, and says so", "faultString" in body and "Not saved." in body and stored() == before, (status, body))
    status, body = xmlrpc({"post_title": "Client page"})
    check("XML-RPC can save a title", "<boolean>1</boolean>" in body and stored() == before, (status, body))
    status, _ = client.rest(f"pages/{PID}/autosaves", {"content": layout})
    _, revisions = client.rest(f"pages/{PID}/autosaves?context=edit")
    check("autosaves cannot carry another layout", "RESTHACK" not in revisions, status)
    status, body = client.rest("pages", {"title": "x", "content": layout, "status": "draft"})
    new = json.loads(body).get("id") if status == 201 else None
    _, body = client.rest(f"pages/{new}?context=edit") if new else (0, "")
    check("a new page cannot bring its own layout", not new and status == 403, (status, body))
    status, body = client.rest("pages", {"title": "Copy", "content": raw, "status": "draft"})
    check("a builder page cannot be copied, and says so", status == 403 and "only your agency can copy" in body, (status, body))
    # An earlier version, restored on WordPress' revision screen.
    p = load(client); column(p)[0]["props"]["content"] = "Version two"; client.save(p); before = stored()
    old = [r["id"] for r in json.loads(client.rest(f"pages/{PID}/revisions?context=edit")[1]) if "Version two" not in r["content"]["raw"]][0]
    _, html = client.request(f"/wp-admin/revision.php?revision={old}")
    nonce = re.search(rf"revision={old}(?:&amp;|&|\\u0026)action=restore(?:&amp;|&|\\u0026)_wpnonce=(\w+)", html)
    mark = log_size()
    status, body = client.request(f"/wp-admin/revision.php?revision={old}&action=restore&_wpnonce={nonce.group(1) if nonce else ''}")
    check("...and it is in the log", [x["event"] for x in log_since(mark)] == ["content_refused"], log_since(mark))
    check("restoring a version is refused with a reason", nonce and status == 403 and "ask your agency" in body and stored() == before, (bool(nonce), status, body))
    status, body = admin.request(f"/wp-admin/revision.php?revision={old}")
    nonce = re.search(rf"revision={old}(?:&amp;|&|\\u0026)action=restore(?:&amp;|&|\\u0026)_wpnonce=(\w+)", body)
    admin.request(f"/wp-admin/revision.php?revision={old}&action=restore&_wpnonce={nonce.group(1) if nonce else ''}")
    check("...and still works for the agency", "Version two" not in stored(), bool(nonce))
    PID = reset(); before = stored()
    if new:
        client.rest(f"pages/{new}?force=true", method="DELETE")
    status, body = client.rest("posts", {"title": "Plain post", "content": "<p>Normal text</p>", "status": "draft"})
    new = json.loads(body).get("id") if status == 201 else None
    check("normal posts still work", status == 201 and "Normal text" in body, (status, body))
    if new:
        client.rest(f"posts/{new}?force=true", method="DELETE")
    _, nonce = client.request("/wp-admin/admin-ajax.php?action=rest-nonce")
    pixel = base64.b64decode("R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7")
    status, body = client.request("/wp-json/wp/v2/media", pixel, {
        "X-WP-Nonce": nonce.strip(), "Content-Type": "image/gif", "Content-Disposition": 'attachment; filename="client.gif"'})
    media = json.loads(body).get("id") if status == 201 else None
    check("media upload still works", status == 201, (status, body))
    if media:
        status, _ = client.rest(f"media/{media}", {"description": "Normal <strong>text</strong>", "alt_text": "Alt"})
        _, body = client.rest(f"media/{media}?context=edit")
        check("media description still editable", status == 200 and "Normal <strong>text" in json.loads(body)["description"]["raw"], (status, body))
        client.rest(f"media/{media}", {"description": layout})
        _, body = client.rest(f"media/{media}?context=edit")
        check("a media description cannot carry a layout", "RESTHACK" not in body, body)
        client.rest(f"media/{media}?force=true", method="DELETE")
    # YOOtheme lets everybody upload SVG files and can print them into the page, where a script inside would run.
    drawing = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9">{}<path d="M0 0h9v9z"/></svg>'
    script = drawing.format('<image href="x" onerror="alert(1)"/>')

    def upload(session, name, content):
        _, nonce = session.request("/wp-admin/admin-ajax.php?action=rest-nonce")
        status, body = session.request("/wp-json/wp/v2/media", content.encode(), {
            "X-WP-Nonce": nonce.strip(), "Content-Type": "image/svg+xml", "Content-Disposition": f'attachment; filename="{name}"'})
        if status == 201:
            session.rest(f"media/{json.loads(body)['id']}?force=true", method="DELETE")
        return status, body

    status, body = upload(client, "drawing.svg", drawing.format(""))
    check("a client uploads an SVG drawing", status == 201, (status, body))
    for name in ("script.svg", "script.s?vg", "script.svg."):
        status, body = upload(client, name, script)
        check(f"an SVG with a script is refused with a reason: {name}", status >= 400 and ("Not uploaded." in body or "not allowed" in body), (status, body))
    status, body = client.request("/xmlrpc.php", (
        "<?xml version='1.0'?><methodCall><methodName>wp.uploadFile</methodName><params><param><value><int>1</int></value></param>"
        "<param><value>client</value></param><param><value>yootheme-local-123</value></param><param><value><struct>"
        "<member><name>name</name><value>script.svg</value></member><member><name>type</name><value>image/svg+xml</value></member>"
        f"<member><name>bits</name><value><base64>{base64.b64encode(script.encode()).decode()}</base64></value></member>"
        "</struct></value></param></params></methodCall>").encode(), {"Content-Type": "text/xml"})
    check("...through XML-RPC too", "faultString" in body and "Not uploaded." in body, (status, body))
    status, body = upload(admin, "script.svg", script)
    check("...and the agency's uploads are not touched", status == 201, (status, body))
    status, _ = client.rest(f"pages/{PID}", {"title": "Client page"})
    check("title still editable on a builder page", status == 200 and stored() == before, status)

    print("\n# Ways in and the user screen")
    _, html = client.request("/wp-admin/edit.php?post_type=page")
    check("page list: Edit content", html.count(">Edit content</a>") == 1 and "yootheme=customizer" in html)
    check("admin menu: Edit content", "Edit content</div>" in html)
    _, html = client.request(PAGE)
    check("admin bar on the page: Edit content", "wp-admin-bar-yoolab-client-mode" in html)
    _, html = client.request(f"/wp-admin/post.php?post={PID}&action=edit")
    check("post editor: the locked YOOtheme box becomes a link", 'link.className = "tm-button"' in html and "Edit content" in html)
    _, html = author.request(PAGE)
    check("no way in for a page the client may not edit", "yoolab-client-mode" not in html)
    status, html = Session("client_subscriber").request("/wp-admin/")
    check("no way in for a client whose role cannot edit", status == 200 and "Edit content" not in html, status)
    _, html = admin.request(f"/wp-admin/user-edit.php?user_id={wp('user', 'get', 'client_subscriber', '--field=ID').strip()}")
    check("...and the user screen says so", "This role cannot edit pages" in html)
    _, html = admin.request(f"/wp-admin/user-edit.php?user_id={wp('user', 'get', 'client', '--field=ID').strip()}")
    check("...only there", 'name="yoolab_client_mode"' in html and "This role cannot edit pages" not in html)
    _, html = plain.request("/wp-admin/edit.php?post_type=page")
    check("no way in for an Editor who is not a client", ">Edit content<" not in html)
    user = int(wp("user", "get", "plain", "--field=ID"))
    caps = lambda: wp("user", "list-caps", "plain")  # noqa: E731
    _, html = admin.request(f"/wp-admin/user-edit.php?user_id={user}")
    fields = {k: v for k, v in re.findall(r'<input type="hidden"[^>]* name="([^"]+)" value="([^"]*)"', html)}
    form = {**fields, "email": "plain@example.test", "nickname": "plain", "role": "editor", "action": "update", "user_id": user}
    check("user screen shows the checkbox", 'name="yoolab_client_mode"' in html and "yoolab_client_mode_nonce" in fields)
    admin.request(f"/wp-admin/user-edit.php?user_id={user}", {**form, "yoolab_client_mode": "1"})
    on = "yoolab_client_mode" in caps()
    admin.request(f"/wp-admin/user-edit.php?user_id={user}", form)
    check("user screen turns a client on and off", on and "yoolab_client_mode" not in caps(), (on, caps()))
    _, own = admin.request("/wp-admin/user-new.php")
    check("Add New User has the checkbox too", 'name="yoolab_client_mode"' in own)
    # WordPress asks for new nonces only after half a day, so the filter is called directly.
    renewed = {name: json.loads(wp("eval", f"wp_set_current_user(get_user_by('login', '{name}')->ID);"
                                   "echo json_encode(apply_filters('wp_refresh_nonces', [], ['yootheme-customizer-tokens' => true], 'x'));"))
               for name in ("client", "plain")}
    check("long sessions: a client's tokens are renewed", {"csrf", "session"} == set(renewed["client"].get("yootheme-customizer-tokens", {})), renewed)
    check("...an Editor who is not a client gets none", "yootheme-customizer-tokens" not in renewed["plain"], renewed)

    print("\n# Other routes")
    for method, route in (("GET", "builder/template"), ("GET", "finder"),
                          ("GET", "widget"), ("GET", "wordpress/users"), ("GET", "wordpress/posts"), ("GET", "cache"), ("GET", "systemcheck"),
                          ("POST", "customizer"), ("POST", "builder/library"), ("DELETE", "builder/library"), ("POST", "builder/template"),
                          ("POST", "builder/encode"), ("POST", "builder/image"), ("POST", "import"), ("POST", "theme/style"), ("POST", "cache/clear"), ("POST", "widget")):
        status, _ = client.route(route, {"config": {"a": 1}} if method != "GET" else None, method)
        check(f"403: {method} {route}", status == 403, status)
    for route in ("builder/library", "builder/schema", "theme/styles"):
        status, body = client.route(route)
        check(f"empty list: GET {route}", status == 200 and body.strip() == "[]", (status, body))
    status, html = client.request("/wp-admin/customize.php")
    check("WordPress customizer stays closed", status == 403, status)


def joomla_doors():
    global PID
    print("\n# Joomla: people")
    plain = Session("plain")
    status, _, data = plain.open_customizer()
    check("Manager who is not a client: YOOtheme's own access is unchanged", status == 200 and data["config"], status)
    status, _, data = Session("siteadmin").open_customizer()
    check("Administrator in the client group: still agency", status == 200 and data["config"], status)

    print("\n# Ways in")
    _, html = client.request(client.ADMIN)
    check("dashboard: Edit content", "Edit content" in html and "p=customizer" in html)
    _, html = plain.request(plain.ADMIN)
    check("no dashboard icon for others", "Edit content" not in html)
    _, html = client.request(f"{client.ADMIN}?option=com_content&task=article.edit&id={PID}")
    check("article form: button leads to the builder", re.search(r'yootheme\.articles = \{"url":"[^"]*customizer', html) is not None)
    _, html = client.request(f"{client.ADMIN}?option=com_content&view=article&layout=edit")
    check("no button on a new article", re.search(r"yootheme\.articles = \[\]", html) is not None)

    print("\n# Around the builder: Joomla's article form and Web Services API")
    PID = reset()
    before = stored()
    evil = json.dumps({"type": "layout", "children": [{"type": "section", "children": [{"type": "row", "children": [{"type": "column", "children": [
        {"type": "html", "props": {"content": "FORMHACK"}}]}]}]}]})
    layout = f"<!-- {evil} -->"

    # YOOtheme reads `jform.articletext` on every article save, this route included. Fresh page each time: a stale one
    # stops at the collision check and proves nothing.
    def smuggle(label, send):
        reset()
        fresh = load(client)
        column(fresh)[0]["props"]["content"] = f"Real save {label}"
        status, body = send(base64.b64encode(json.dumps(fresh).encode()).decode())
        raw = stored()
        check(f"save route cannot smuggle a form layout: {label}", f"Real save {label}" in raw and "FORMHACK" not in raw, (status, body))

    token = {"X-XSRF-Token": client.csrf}
    smuggle("JSON", lambda page: client.route("page", {"page": page, "jform": {"articletext": layout}}))
    smuggle("form", lambda page: client.request(
        client.route_url("page", {}), urllib.parse.urlencode({"page": page, "jform[articletext]": layout}).encode(), token))
    smuggle("query", lambda page: client.request(
        client.route_url("page", {"jform[articletext]": layout}), json.dumps({"page": page}).encode(),
        {**token, "Content-Type": "application/json"}))

    PID = reset()
    before = stored()
    raw = json.loads(joomla("state"))
    own = raw["introtext"] + raw["fulltext"]
    opened, (status, _) = client.article_form(PID, {"jform[title]": "Client page renamed", "jform[articletext]": own})
    row = json.loads(joomla("state"))
    check("article form: title is saved", opened and row["title"] == "Client page renamed" and stored() == before, (opened, status, row["title"]))
    for label, text in (("replace", "<p>FORMHACK</p>" + layout), ("remove", "<p>plain</p>")):
        _, (status, body) = client.article_form(PID, {"jform[articletext]": text})
        check(f"article form cannot {label} the layout, and says so", stored() == before and "can only be changed with" in body, (status, len(body)))
    copy_title = f"Form copy {time.time_ns()}"
    client.article_form(PID, {"jform[articletext]": layout, "jform[title]": copy_title, "jform[alias]": ""}, "article.save2copy")
    copy_row = joomla("find", copy_title)
    check("save as copy cannot carry another layout", copy_row.strip() == "null", copy_row)
    _, (status, body) = client.article_form(PID, {"jform[articletext]": own, "jform[title]": copy_title, "jform[alias]": ""}, "article.save2copy")
    check("a builder article cannot be copied, and says so", joomla("find", copy_title).strip() == "null" and "only your agency can copy" in body, status)

    def articles(session, task, data):
        page = f"{client.ADMIN}?option=com_content&view=articles"
        _, html = session.request(page)
        return session.request(page, {**yt.form_token(html), "task": task, "cid[]": PID, "boxchecked": 1, **data}, {"Referer": client.BASE + page})

    status, body = articles(client, "article.batch", {"batch[category_id]": 2, "batch[move_copy]": "c"})
    check("batch copy is refused with a reason", "only your agency can copy" in body, (status, len(body)))
    p = load(client); column(p)[0]["props"]["content"] = "Version two"; client.save(p); before = stored()
    old = joomla("version", str(PID)).strip()
    form = f"{client.ADMIN}?option=com_content&task=article.edit&id={PID}"

    def restore(session):
        _, html = session.request(form)
        return session.request(f"{client.ADMIN}?option=com_content&task=article.loadhistory&version_id={old}&{next(iter(yt.form_token(html)))}=1",
                               headers={"Referer": client.BASE + form})

    status, body = restore(client)
    check("restoring a version is refused with a reason", old and "ask your agency" in body and stored() == before, (old, status, len(body)))
    client.article_form(PID, {}, "article.cancel")
    restore(admin)
    check("...and still works for the agency", "Version two" not in stored(), old)

    PID = reset()
    before = stored()
    status, body = client.api(f"content/articles/{PID}", {"introtext": "x", "fulltext": layout}, "PATCH")
    check("API cannot replace a builder article", stored() == before, (status, body))
    status, body = client.api(f"content/articles/{PID}", {"articletext": "<p>gone</p>"}, "PATCH")
    check("API cannot remove the layout", stored() == before, (status, body))
    status, body = client.api(f"content/articles/{PID}", {"title": "Client page"}, "PATCH")
    check("API still edits the title (so the checks above are real)", status == 200 and stored() == before, (status, body))
    title = f"API article {int(time.time())}"
    article = {"title": title, "catid": 2, "language": "*", "articletext": layout, "metakey": "", "metadesc": ""}
    status, body = client.api("content/articles", article)
    check("a new article cannot bring its own layout", status == 200 and "FORMHACK" not in joomla("find", title), (status, body))
    status, body = client.api("content/articles", {**article, "title": title + "b", "articletext": "<p>Normal text</p>"})
    check("normal articles still work", status == 200 and "Normal text" in joomla("find", title + "b"), (status, body))

    print("\n# Other routes")
    for method, route in (("GET", "module"), ("POST", "module"), ("GET", "modules"), ("GET", "positions"), ("GET", "systemcheck"),
                          ("GET", "cache"), ("POST", "cache/clear"), ("POST", "import"), ("POST", "customizer"),
                          ("GET", "builder/template"), ("POST", "builder/template"), ("DELETE", "builder/template"),
                          ("POST", "builder/template/reorder"), ("POST", "theme/newsletter/list"), ("GET", "joomla/articles"),
                          ("GET", "joomla/users"), ("GET", "joomla/menu-items"), ("GET", "joomla/modules"), ("POST", "builder/encode"),
                          ("POST", "builder/library"), ("DELETE", "builder/library"), ("GET", "theme/style"), ("POST", "theme/style"),
                          ("GET", "styler/library"), ("POST", "styler/library"), ("DELETE", "styler/library"), ("POST", "builder/image")):
        status, _ = client.route(route, {"config": {"a": 1}} if method != "GET" else None, method)
        check(f"403: {method} {route}", status == 403, status)
    for route in ("builder/library", "builder/schema", "theme/styles"):
        status, body = client.route(route)
        check(f"empty list: GET {route}", status == 200 and body.strip() == "[]", (status, body))
    for option in ("com_templates&view=styles", "com_modules", "com_config", f"com_templates&task=style.edit&id={yt.STYLE}"):
        status, html = client.request(f"{client.ADMIN}?option={option}")
        check(f"Joomla keeps closed: {option}", status == 403 or "adminForm" not in html, status)


(joomla_doors if JOOMLA else wordpress_doors)()
print("\n# Session")
bad = Session("client"); load(bad); bad.csrf = "0000000000"
status, _ = bad.save(keep)
check("save without a valid token is refused", status in (400, 401, 403), status)
status, html, data = client.open_customizer()
check("theme settings and API key stay on the server", "SENTINEL" not in html + json.dumps(data))

reset()
print(f"\n{sum(results)}/{len(results)} passed")
sys.exit(0 if all(results) else 1)
