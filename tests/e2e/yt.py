"""Minimal HTTP clients for the labs: one logged-in session talking to YOOtheme's routes."""

import base64
import html as html_lib
import http.cookiejar
import json
import os
import re
import urllib.error
import urllib.parse
import urllib.request

STYLE = 0  # id of the YOOtheme template style on Joomla, set by the test
HOST = f"http://127.0.0.{int(os.environ['LANE']) + 1}" if os.environ.get("LANE") else "http://localhost"  # a copy of the lab, see lab/compose.sh


class Session:
    BASE = f"{HOST}:8850"

    def __init__(self, user: str, password: str = "yootheme-local-123") -> None:
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.user, self.password = user, password
        self.login(user, password)
        self.csrf = self.session = ""

    def login(self, user, password):
        self.request("/wp-login.php")
        self.request("/wp-login.php", {"log": user, "pwd": password, "testcookie": "1"})
        if not any(c.name.startswith("wordpress_logged_in") for c in self.jar):
            raise RuntimeError(f"login failed for {user}")

    def request(self, path, data=None, headers=None, method=None):
        body = urllib.parse.urlencode(data).encode() if isinstance(data, dict) else data
        req = urllib.request.Request(self.BASE + path, data=body, headers=headers or {}, method=method)
        try:
            with self.opener.open(req, timeout=60) as res:
                return res.status, res.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as err:
            return err.code, err.read().decode("utf-8", "replace")

    def route(self, route, data=None, method=None, query=None):
        url = self.route_url(route, query or {})
        headers = {"X-XSRF-Token": self.csrf}
        body = None
        if data is not None:
            headers["Content-Type"] = "application/json"
            body = json.dumps(data).encode()
        return self.request(url, body, headers, method)

    def route_url(self, route, query):
        return "/wp-admin/admin-ajax.php?" + urllib.parse.urlencode({"action": "yootheme", "yootheme": route, **query})

    def open_customizer(self):
        status, html = self.request(self.route_url("customizer", {}))
        data = customizer_data(html) if status == 200 else {}
        self.session = data.get("session", "")
        token = re.search(r'"token"\s*:\s*"(\w+)"', html) or re.search(r'"csrf"\s*:\s*"(\w+)"', html)
        self.csrf = token.group(1) if token else ""
        return status, html, data

    def rest(self, path, data=None, method=None):
        """WordPress REST API with cookie auth, as the block editor uses it."""
        _, nonce = self.request("/wp-admin/admin-ajax.php?action=rest-nonce")
        headers = {"X-WP-Nonce": nonce.strip(), "Content-Type": "application/json"}
        return self.request("/wp-json/wp/v2/" + path, None if data is None else json.dumps(data).encode(), headers, method)

    def preview(self, path, params):
        encoded = base64.b64encode(json.dumps(params).encode()).decode()
        return self.request(path, {"customizer": encoded, "customizer_session": self.session})

    def save(self, page, **extra):
        encoded = base64.b64encode(json.dumps(page).encode()).decode()
        return self.route("page", {"page": encoded, **extra})


class JoomlaSession(Session):
    BASE = f"{HOST}:8851"
    ADMIN = "/administrator/index.php"

    def login(self, user, password):
        _, html = self.request(self.ADMIN)
        self.request(self.ADMIN, {"username": user, "passwd": password, "option": "com_login", "task": "login", **form_token(html)})
        _, html = self.request(self.ADMIN)
        if 'name="passwd"' in html:
            raise RuntimeError(f"login failed for {user}")

    def route_url(self, route, query):
        kind = "html" if route == "customizer" else "raw"
        return f"{self.ADMIN}?" + urllib.parse.urlencode({"option": "com_ajax", "p": route, "templateStyle": STYLE, "format": kind, **query})

    def preview(self, path, params):
        # `admin` is what the editor sends first: YOOtheme then renders the article as the token's user.
        return super().preview(path, {"admin": True, **params})

    def article_form(self, article_id, fields, task="article.apply"):
        """Joomla's own article form: open it (check-out), change fields, submit."""
        _, html = self.request(f"{self.ADMIN}?option=com_content&task=article.edit&id={article_id}")
        data = {**form_token(html), "task": task}
        for tag in re.findall(r"<input[^>]+>", html):
            name, value = re.search(r'name="(jform\[[^"]+)"', tag), re.search(r'value="([^"]*)"', tag)
            if name and value and not (re.search(r'type="(radio|checkbox)"', tag) and "checked" not in tag):
                data[name.group(1)] = html_lib.unescape(value.group(1))
        for name, options in re.findall(r'<select[^>]+name="(jform\[[^"]+)"[^>]*>(.*?)</select>', html, re.S):
            chosen = re.search(r'<option value="([^"]*)"[^>]*selected', options)
            if chosen and not name.endswith("[]"):
                data[name] = html_lib.unescape(chosen.group(1))
        data.update(fields)
        opened = 'name="jform[title]"' in html
        result = self.request(f"{self.ADMIN}?option=com_content&layout=edit&id={article_id}", data)
        return opened, result

    def api(self, path, data=None, method=None):
        """Joomla Web Services API with HTTP Basic."""
        auth = base64.b64encode(f"{self.user}:{self.password}".encode()).decode()
        headers = {"Authorization": f"Basic {auth}", "Content-Type": "application/json", "Accept": "application/vnd.api+json"}
        return self.request("/api/index.php/v1/" + path, None if data is None else json.dumps(data).encode(), headers, method)


BASES = {"wordpress": 8850, "joomla": 8851, "joomla54": 8852, "wordpress-php86": 8853, "joomla-php85": 8854}  # the lab's sites


def session_for(target):
    """The session class of one lab site: a name that starts with "wordpress" is a WordPress site, any other a Joomla site."""
    kind = Session if target.startswith("wordpress") else JoomlaSession
    return type(kind.__name__, (kind,), {"BASE": f"{HOST}:{BASES[target]}"})


def form_token(html):
    """Joomla's CSRF field: a random name with the value 1."""
    return {name: "1" for name in re.findall(r'<input type="hidden" name="([0-9a-f]{32})" value="1"', html)}


def customizer_data(html):
    found = re.search(r'yootheme\.customizer = JSON\.parse\(atob\("([^"]+)"\)\)', html)
    return json.loads(base64.b64decode(found.group(1))) if found else {}
