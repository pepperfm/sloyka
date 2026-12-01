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
import re
from http.cookies import SimpleCookie

def check(condition, message):
    if not condition:
        raise AssertionError(message)


APP = Path(sys.argv[1]).resolve()

with tempfile.TemporaryDirectory(prefix="tasks-sapi-") as directory:
    work = Path(directory)
    storage = work / "sessions"
    storage.mkdir(mode=0o700)
    # Copy the already installed consumer, never mutate its build or source.
    app = work / "app"
    shutil.copytree(APP, app, ignore=shutil.ignore_patterns("storage", "build", "node_modules", ".cache", ".env", ".env.*", "auth.json"))
    build = app / "public/build"
    (build / ".vite").mkdir(parents=True)
    (build / "assets").mkdir()
    (build / "assets/app.js").write_text("// server-only fixture\n")
    manifest = build / ".vite/manifest.json"
    initial_manifest = json.dumps({"src/app.ts": {"isEntry": True, "file": "assets/app.js"}})
    manifest.write_text(initial_manifest)
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    env = dict(os.environ, TASKS_SESSION_DIR=str(storage))
    env.pop("TASKS_VITE_ORIGIN", None)
    # Confirm the target through the actual app connection before HTTP writes.
    guard = APP.parents[1] / "tests/Fixtures/Database/owned-tasks.php"
    code = "require 'vendor/autoload.php'; require $argv[1]; $app = require 'bootstrap.php'; try { verifyOwnedTasks($app->get(Doctrine\\DBAL\\Connection::class)); } finally { $app->get(Sloyka\\Database\\Connection\\ConnectionLifecycle::class)->close(); }"
    result = subprocess.run(["php", "-d", "display_errors=0", "-r", code, str(guard)], cwd=app, env=env, capture_output=True, timeout=15)
    check(result.returncode == 0, "Expected owned Tasks DB")
    def start(local):
        return subprocess.Popen(
            ["php", "-S", f"127.0.0.1:{port}", "-t", str(app / "public"), "router.php"],
            cwd=app, env=local, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
        )
    def ready():
        for _ in range(100):
            check(server.poll() is None, "Owned SAPI exited")
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=.1):
                    break
            except OSError:
                time.sleep(.05)
        else:
            raise RuntimeError("Server did not start")

    server = start(env)
    try:
        ready()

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
                check(r.status == expected, (method, path, r.status, expected))
                if "set-cookie" in result and jar is not None:
                    parsed = SimpleCookie()
                    parsed.load(result["set-cookie"])
                    cookie = parsed["TASKSID"]
                    jar["TASKSID"] = cookie.value
                    check(cookie["httponly"] and cookie["samesite"].lower() == "lax", 'SAPI contract at original line 82')
                    check(cookie["path"] == "/" and not cookie["secure"], 'SAPI contract at original line 83')
                    check("no-store" in result["cache-control"], 'SAPI contract at original line 84')
                if expected >= 500:
                    check(body == b"Internal Server Error" and "set-cookie" not in result, 'SAPI contract at original line 86')
                return result, body
            finally:
                c.close()

        # Observe the actual graph after serve(), before PHP tears down the request.
        # The observer and mutation exist solely in the disposable SAPI copy.
        entry = app / "public/index.php"
        original = entry.read_text()
        close = "$bootstrap()->get(ConnectionLifecycle::class)->close();"
        observation = work / "lifecycle-result"
        observer = r"""
$db = $bootstrap()->get(Doctrine\DBAL\Connection::class);
$lifecycle = $bootstrap()->get(ConnectionLifecycle::class);
$state = $db->isConnected() ? 'open' : 'closed';
try {
    $lifecycle->connection();
    $state .= '/open';
} catch (LogicException) {
    $state .= '/closed';
}
$path = dirname(__DIR__, 2) . '/lifecycle-result';
file_put_contents($path . '.tmp', $state);
rename($path . '.tmp', $path);
"""
        def observe(source):
            observation.unlink(missing_ok=True)
            entry.write_text(source + "\n" + observer)
            request()
            deadline = time.monotonic() + 5
            while not observation.exists() and time.monotonic() < deadline:
                time.sleep(.02)
            check(observation.exists(), "Missing explicit lifecycle observation")
            return observation.read_text()

        check(original.count(close) == 1, "Lifecycle mutation target drift")
        try:
            check(observe(original) == "closed/closed", "Native connection not explicitly closed")
            mutant = original.replace(close, "// Test-only omission of explicit cleanup.", 1)
            check(observe(mutant) == "open/open", "Lifecycle mutation did not reach expected open state")
        finally:
            entry.write_text(original)
            observation.unlink(missing_ok=True)
        print("Explicit SAPI lifecycle and omitted-cleanup negative control PASS")

        a, b = {}, {}
        html, body = request(jar=a)
        check(b'data-page="app"' in body and b'div id="app"' in body, 'SAPI contract at original line 93')
        import hashlib
        version = hashlib.sha256(initial_manifest.encode()).hexdigest()
        def page(jar, path="/tasks", extra=None, v=None):
            h, body = request(path=path, jar=jar, headers={"X-Inertia": "true", "X-Inertia-Version": v or version, **(extra or {})})
            check(h["x-inertia"] == "true" and "x-inertia" in h["vary"].lower(), 'SAPI contract at original line 98')
            check("no-store" in h["cache-control"], 'SAPI contract at original line 99')
            return json.loads(body)["props"]
        first = page(a)
        second = page(b)
        check(a != b and first["tasks"] == second["tasks"] == [] and first["errors"] == {}, 'SAPI contract at original line 103')
        csrf = first["csrf"]
        token = {"X-CSRF-Token": csrf}
        for h in [{}, {"X-CSRF-Token": "invalid"}, {"X-CSRF-Token": csrf + ", " + csrf}]:
            request("POST", jar=a, headers=h, data={"title": "not saved"}, expected=403)
        request("POST", jar=b, headers=token, data={"title": "foreign"}, expected=403)
        check(page(a)["tasks"] == page(b)["tasks"] == [], 'SAPI contract at original line 109')
        for value in [None, [], 42, False, "", "   ", "я" * 121, "😀" * 121, "a\x00b", "\u00a0\u2003"]:
            h, _ = request("POST", jar=a, headers=token, data={"title": value}, expected=303)
            check(h["location"] == "/tasks", 'SAPI contract at original line 112')
            check(page(b)["errors"] == {}, 'SAPI contract at original line 113')
            check(page(a)["errors"]["title"], 'SAPI contract at original line 114')
            check(page(a)["errors"] == {}, 'SAPI contract at original line 115')
        request("POST", jar=a, headers=token, data={}, expected=303)
        check(page(a)["errors"]["title"], 'SAPI contract at original line 117')
        request("POST", jar=a, headers=token | {"Content-Type": "application/x-www-form-urlencoded"}, raw="title=%FF", expected=303)
        check(page(a)["errors"]["title"], 'SAPI contract at original line 119')
        for raw in ["[1]", "null", "{", '"x"', r'{"title":"\ud800"}', r'{"title":"\udc00"}']:
            request("POST", jar=a, headers=token | {"Content-Type": "application/json"}, raw=raw, expected=400)
        request("POST", jar=a, headers=token | {"Content-Type": "text/plain"}, raw="title=x", expected=415)
        request("POST", jar=a, headers=token, data={"title": ""}, expected=303)
        request("POST", jar=a, headers=token, data={"title": "  Привет  ", "completed": True, "id": 55}, expected=303)
        _, body = request(jar=b, headers={"X-Inertia": "true", "X-Inertia-Version": version})
        check("flash" not in json.loads(body), "Flash leaked to another session")
        _, body = request(jar=a, headers={"X-Inertia": "true", "X-Inertia-Version": version})
        saved_page = json.loads(body)
        check(saved_page.get("flash") == {"message": "Task created."}, "Missing creation flash")
        saved = saved_page["props"]
        _, body = request(jar=a, headers={"X-Inertia": "true", "X-Inertia-Version": version})
        check("flash" not in json.loads(body), "Flash was delivered more than once")
        check(saved["errors"] == {}, 'SAPI contract at original line 126')
        check(set(saved) == {"tasks", "csrf", "errors"}, 'SAPI contract at original line 127')
        check(len(saved["tasks"]) == 1, 'SAPI contract at original line 128')
        row = saved["tasks"][0]
        check(set(row) == {"id", "title", "completed", "created_at"} and row["id"] == 1 and row["title"] == "Привет" and row["completed"] is False, 'SAPI contract at original line 130')
        check(re.fullmatch(r"\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z", row["created_at"]), 'SAPI contract at original line 131')
        show = page(a, "/tasks/1")
        check(set(show) == {"task", "errors", "csrf"} and show["task"] == row and show["errors"] == {} and show["csrf"], 'SAPI contract at original line 133')
        check(page(b, "/tasks/1")["task"] == row, 'SAPI contract at original line 134')
        for invalid in ("0", "-1", "01", "1.0", "9007199254740992", "9223372036854775807", "9223372036854775808", "999"):
            request(path="/tasks/" + invalid, jar=a, expected=404)
            request("POST", path="/tasks/" + invalid + "/complete", jar=a, headers=token, expected=404)
        request("GET", path="/tasks/1/complete", jar=a, expected=405)
        request("POST", path="/tasks/1/complete", jar=a, expected=403)
        request("POST", path="/tasks/1/complete", jar=a, headers={"X-CSRF-Token": "bad"}, expected=403)
        request("POST", path="/tasks/1/complete", jar=b, headers=token, expected=403)
        check(page(a, "/tasks/1")["task"]["completed"] is False, 'SAPI contract at original line 142')
        for mutation_token in ({"X-CSRF-Token": show["csrf"]}, token):
            h, _ = request("POST", path="/tasks/1/complete", jar=a, headers=mutation_token, expected=303)
            check(h["location"] == "/tasks/1", 'SAPI contract at original line 145')
        check(page(b, "/tasks/1")["task"] == dict(row, completed=True), 'SAPI contract at original line 146')
        check(set(first) == {"tasks", "csrf", "errors"}, 'SAPI contract at original line 147')
        request("POST", jar=a, headers=token, data={"title": ""}, expected=303)
        check(request("HEAD", jar=a)[1] == b"", 'SAPI contract at original line 149')
        check(page(a, extra={"Purpose": "prefetch"})["errors"]["title"], 'SAPI contract at original line 150')
        check(page(a, extra={"Sec-Purpose": "prefetch"})["errors"]["title"], 'SAPI contract at original line 151')
        page(a, "/tasks/1")
        manifest.unlink()
        request(jar=a, expected=500)
        manifest.write_text(initial_manifest + " ")
        new_version = hashlib.sha256((initial_manifest + " ").encode()).hexdigest()
        mismatch, body = request(jar=a, headers={"X-Inertia": "true", "X-Inertia-Version": version}, expected=409)
        check(body == b"" and "x-inertia" not in mismatch, 'SAPI contract at original line 158')
        check(mismatch["x-inertia-location"] == f"http://127.0.0.1:{port}/tasks", 'SAPI contract at original line 159')
        check(mismatch["x-inertia-version"] == new_version, 'SAPI contract at original line 160')
        check(page(a, v=new_version)["errors"]["title"], 'SAPI contract at original line 161')
        check(page(a, v=new_version)["errors"] == {}, 'SAPI contract at original line 162')
        # Old-version POST is never replayed; exactly one mutation before redirected GET.
        request("POST", jar=a, headers=token | {"X-Inertia": "true", "X-Inertia-Version": version}, data={"title": "second"}, expected=303)
        request(jar=a, headers={"X-Inertia": "true", "X-Inertia-Version": version}, expected=409)
        check([x["id"] for x in page(a, v=new_version)["tasks"]] == [1, 2], 'SAPI contract at original line 166')
        check(page(b, v=new_version)["tasks"] == page(a, v=new_version)["tasks"], 'SAPI contract at original line 167')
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
        check(len(page(a, v=new_version)["tasks"]) == 2, 'SAPI contract at original line 178')
        forged = {"TASKSID": "a" * 32}
        check(len(page(forged, v=new_version)["tasks"]) == 2 and forged["TASKSID"] != "a" * 32, 'SAPI contract at original line 180')
        # Restart the exact same DB, then prove a missing DB fails safely while static/host/CSRF remain cold.
        server.terminate()
        server.wait(timeout=5)
        server = start(env)
        ready()
        check(len(page(a, v=new_version)["tasks"]) == 2 and page(a, "/tasks/1", v=new_version)["task"]["completed"] is True, 'SAPI contract at original line 186')
        server.terminate()
        server.wait(timeout=5)
        server = start(dict(env, TASKS_DB_SOCKET="/tmp/m4-absent-socket"))
        ready()
        request(jar=a, expected=500)
        check(request(path="/build/assets/app.js")[1] == b"// server-only fixture\n", 'SAPI contract at original line 192')
        request(path="/build/assets/app.js", headers={"Host": "invalid.example"}, expected=400)
        request(jar=a, headers={"Host": "invalid.example"}, expected=400)
        request("POST", jar=a, data={"title": "not saved"}, expected=403)
        request("GET", path="/tasks/9223372036854775808", jar=a, expected=404)
        print("PASS tasks SAPI: validation, CSRF, shared DB / isolated sessions, completion, restart, version reload and safe unavailable DB")
    finally:
        server.terminate()
        server.wait(timeout=5)
