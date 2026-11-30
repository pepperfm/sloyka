"""Protocol adapters only: native Inertia (two PHP variants) and Nitro JSON."""
from html.parser import HTMLParser
from http.client import HTTPConnection
from http.cookies import SimpleCookie
from urllib.parse import unquote, urlsplit
import json

class PageParser(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.page = None
        self.meta = None
        self.capture = False
        self.chunks = []

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if tag == "meta" and values.get("name") == "csrf-token":
            self.meta = values.get("content")
        if "data-page" in values:
            data = values["data-page"]
            if data and data.startswith("{"):
                self.page = json.loads(data)
            elif tag == "script":
                self.capture = True
                self.chunks = []

    def handle_data(self, data):
        if self.capture:
            self.chunks.append(data)

    def handle_endtag(self, tag):
        if tag == "script" and self.capture:
            self.capture = False
            self.page = json.loads("".join(self.chunks))


class Client:
    def __init__(self, base, variant):
        self.base, self.variant = base, variant
        self.cookies = {}
        self.token = None
        self.version = None
        self.last = None

    def request(self, method, path, *, headers=None, raw=None, data=None):
        target = urlsplit(self.base)
        h = dict(headers or {})
        if self.cookies:
            h["Cookie"] = "; ".join(k + "=" + v for k,v in self.cookies.items())
        if data is not None:
            raw = json.dumps(data, ensure_ascii=True).encode()
            h.setdefault("Content-Type", "application/json")
        conn = HTTPConnection(target.hostname, target.port, timeout=8)
        try:
            conn.request(method, path, headers=h, body=raw)
            r = conn.getresponse()
            body = r.read()
            out = {k.lower():v for k,v in r.getheaders()}
            for k,v in r.getheaders():
                if k.lower() == "set-cookie":
                    cookie = SimpleCookie()
                    cookie.load(v)
                    for name, item in cookie.items():
                        self.cookies[name] = item.value
            self.last = (r.status, out, body)
            return self.last
        finally:
            conn.close()

    def initialize(self):
        status, _, body = self.request("GET", "/tasks")
        if status != 200: raise AssertionError("Initial page failed")
        parser = PageParser()
        parser.feed(body.decode())
        if self.variant == "nuxt":
            self.token = parser.meta
        else:
            if not parser.page: raise AssertionError("Missing native Inertia page")
            self.version = parser.page.get("version")
            if self.variant == "framework":
                self.token = parser.page["props"]["csrf"]
            else:
                self.token = unquote(self.cookies.get("XSRF-TOKEN", ""))
        if not self.token: raise AssertionError("Missing native CSRF token")

    def get(self, id=None):
        path = "/tasks" + ("/" + str(id) if id is not None else "")
        if self.variant == "nuxt":
            status, _, body = self.request("GET", "/api" + path, headers={"Accept":"application/json"})
            return status, json.loads(body) if status == 200 else None
        h = {"X-Inertia":"true", "Accept":"text/html, application/xhtml+xml"}
        if self.version is not None: h["X-Inertia-Version"] = self.version
        status, _, body = self.request("GET", path, headers=h)
        if status != 200: return status, None
        page = json.loads(body)
        self.version = page.get("version")
        props = page["props"]
        if self.variant == "framework" and props.get("csrf"):
            self.token = props["csrf"]
        return status, props["task" if id is not None else "tasks"]

    def mutation(self, id=None, *, data=None, raw=None, token=True, origin=None):
        path = "/tasks" if id is None else "/tasks/" + str(id) + "/complete"
        if self.variant == "nuxt": path = "/api" + path
        headers = {"Accept":"application/json", "Content-Type":"application/json", "Referer":self.base+"/tasks"}
        if token is not False:
            name = {"nuxt":"csrf-token","laravel":"X-XSRF-TOKEN","framework":"X-CSRF-Token"}[self.variant]
            headers[name] = self.token if token is True else token
        if origin is not None: headers["Origin"] = origin
        return self.request("POST", path, headers=headers, data=data, raw=raw or (b"{}" if data is None else None))

    def error_title(self, result):
        status, _, body = result
        if status == 422:
            errors = json.loads(body)
            errors = errors.get("data", errors).get("errors", {})
            return bool(errors.get("title"))
        if status == 303 and self.variant == "framework":
            self.get()
            status, _, body = self.last
            return status == 200 and bool(json.loads(body)["props"]["errors"].get("title"))
        return False

    def success_id(self, result, expected, *, creating=False):
        status, headers, body = result
        if self.variant == "nuxt":
            return status in (200, 201) and json.loads(body).get("id") == expected
        if status != 303: return False
        target = urlsplit(headers.get("location",""))
        return (not target.netloc or target.netloc == urlsplit(self.base).netloc) and target.path == ("/tasks" if creating and self.variant=="framework" else "/tasks/" + str(expected))
