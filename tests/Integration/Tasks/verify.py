#!/usr/bin/env python3
"""Real SAPI server contract; production fixture assets live only in a disposable copy."""
import http.client
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.parse
from http.cookies import SimpleCookie

APP = Path(sys.argv[1]).resolve()

with tempfile.TemporaryDirectory(prefix="tasks-sapi-") as directory:
    work = Path(directory)
    storage = work / "sessions"
    storage.mkdir(mode=0o700)
    # Copy the already installed consumer, never mutate its build or source.
    app = work / "app"
    shutil.copytree(APP, app, ignore=shutil.ignore_patterns("storage", "build", "node_modules", ".cache"))
    build = app / "public/build"
    (build / ".vite").mkdir(parents=True)
    (build / "app.js").write_text("// server-only fixture\n")
    manifest = build / ".vite/manifest.json"
    initial_manifest = json.dumps({"src/app.ts": {"isEntry": True, "file": "app.js"}})
    manifest.write_text(initial_manifest)
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    env = dict(os.environ, TASKS_SESSION_DIR=str(storage))
    env.pop("TASKS_VITE_ORIGIN", None)
    server = subprocess.Popen(
        ["php", "-S", f"127.0.0.1:{port}", "-t", str(app / "public")],
        cwd=app, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
    )
    try:
        for _ in range(100):
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=.1):
                    break
            except OSError:
                time.sleep(.05)
        else:
            raise RuntimeError("Server did not start")

        def request(method="GET", path="/tasks", jar=None, headers=None, raw=None, data=None, expected=200):
            headers = dict(headers or {})
            if jar is not None and jar.get("TASKSID"):
                headers["Cookie"] = "TASKSID=" + jar["TASKSID"]
            if data is not None:
                raw = json.dumps(data)
                headers.setdefault("Content-Type", "application/json")
            c = http.client.HTTPConnection("127.0.0.1", port, timeout=5)
            try:
                c.request(method, path, body=raw, headers=headers)
                r = c.getresponse()
                body = r.read()
                result = dict((k.lower(), v) for k, v in r.getheaders())
                assert r.status == expected, (method, path, r.status, expected)
                if "set-cookie" in result and jar is not None:
                    parsed = SimpleCookie()
                    parsed.load(result["set-cookie"])
                    cookie = parsed["TASKSID"]
                    jar["TASKSID"] = cookie.value
                    assert cookie["httponly"] and cookie["samesite"].lower() == "lax"
                    assert cookie["path"] == "/" and not cookie["secure"]
                    assert "no-store" in result["cache-control"]
                if expected >= 500:
                    assert body == b"Internal Server Error" and "set-cookie" not in result
                return result, body
            finally:
                c.close()

        a, b = {}, {}
        html, body = request(jar=a)
        assert b'data-page="app"' in body and b'div id="app"' in body
        import hashlib
        version = hashlib.sha256(initial_manifest.encode()).hexdigest()
        def page(jar, path="/tasks", extra=None, v=None):
            h, body = request(path=path, jar=jar, headers={"X-Inertia": "true", "X-Inertia-Version": v or version, **(extra or {})})
            assert h["x-inertia"] == "true" and "x-inertia" in h["vary"].lower()
            assert "no-store" in h["cache-control"]
            return json.loads(body)["props"]
        first = page(a)
        second = page(b)
        assert a != b and first["tasks"] == second["tasks"] == [] and first["errors"] == {}
        csrf = first["csrf"]
        token = {"X-CSRF-Token": csrf}
        for h in [{}, {"X-CSRF-Token": "invalid"}, {"X-CSRF-Token": csrf + ", " + csrf}]:
            request("POST", jar=a, headers=h, data={"title": "not saved"}, expected=403)
        request("POST", jar=b, headers=token, data={"title": "foreign"}, expected=403)
        assert page(a)["tasks"] == page(b)["tasks"] == []
        for value in [None, [], 42, False, "", "   ", "я" * 201]:
            h, _ = request("POST", jar=a, headers=token, data={"title": value}, expected=303)
            assert h["location"] == "/tasks"
            assert page(a)["errors"]["title"]
            assert page(a)["errors"] == {}
        request("POST", jar=a, headers=token, data={}, expected=303)
        assert page(a)["errors"]["title"]
        request("POST", jar=a, headers=token | {"Content-Type": "application/x-www-form-urlencoded"}, raw="title=%FF", expected=303)
        assert page(a)["errors"]["title"]
        for raw in ["[1]", "null", "{", '"x"']:
            request("POST", jar=a, headers=token | {"Content-Type": "application/json"}, raw=raw, expected=400)
        request("POST", jar=a, headers=token | {"Content-Type": "text/plain"}, raw="title=x", expected=415)
        request("POST", jar=a, headers=token, data={"title": ""}, expected=303)
        request("POST", jar=a, headers=token, data={"title": "  Привет  ", "completed": True, "id": 55}, expected=303)
        saved = page(a)
        assert saved["errors"] == {}
        assert set(saved) == {"tasks", "csrf", "errors"}
        assert saved["tasks"] == [{"id": 1, "title": "Привет", "completed": False}]
        assert page(a, "/tasks/1") == {"task": {"id": 1, "title": "Привет", "completed": False}, "errors": {}}
        assert set(first) == {"tasks", "csrf", "errors"}
        request(path="/tasks/1", jar=b, expected=404)
        request("POST", jar=a, headers=token, data={"title": ""}, expected=303)
        assert request("HEAD", jar=a)[1] == b""
        assert page(a, extra={"Purpose": "prefetch"})["errors"]["title"]
        assert page(a, extra={"Sec-Purpose": "prefetch"})["errors"]["title"]
        page(a, "/tasks/1")
        manifest.unlink()
        request(jar=a, expected=500)
        manifest.write_text(initial_manifest + " ")
        new_version = hashlib.sha256((initial_manifest + " ").encode()).hexdigest()
        mismatch, body = request(jar=a, headers={"X-Inertia": "true", "X-Inertia-Version": version}, expected=409)
        assert body == b"" and "x-inertia" not in mismatch
        assert mismatch["x-inertia-location"] == f"http://127.0.0.1:{port}/tasks"
        assert mismatch["x-inertia-version"] == new_version
        assert page(a, v=new_version)["errors"]["title"]
        assert page(a, v=new_version)["errors"] == {}
        # Old-version POST is never replayed; exactly one mutation before redirected GET.
        request("POST", jar=a, headers=token | {"X-Inertia": "true", "X-Inertia-Version": version}, data={"title": "second"}, expected=303)
        request(jar=a, headers={"X-Inertia": "true", "X-Inertia-Version": version}, expected=409)
        assert [x["id"] for x in page(a, v=new_version)["tasks"]] == [1, 2]
        assert page(b, v=new_version)["tasks"] == []
        request("GET", jar=a, headers={"Host": "invalid.example"}, expected=400)
        request("PUT", jar=a, expected=405)
        request("GET", path="/tasks?TASKSID=" + a["TASKSID"], jar={}, expected=200)
        # Storage failure aborts before response; recovery preserves committed records.
        unavailable = work / "unavailable"
        storage.rename(unavailable)
        try:
            request(jar=a, expected=500)
        finally:
            unavailable.rename(storage)
        assert len(page(a, v=new_version)["tasks"]) == 2
        forged = {"TASKSID": "a" * 32}
        assert page(forged, v=new_version)["tasks"] == [] and forged["TASKSID"] != "a" * 32
        print("PASS tasks SAPI: validation, CSRF, two cookie jars, flash, redirects, version reload, isolation and storage failure")
    finally:
        server.terminate()
        server.wait(timeout=5)
