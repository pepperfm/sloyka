import http.client
import json
import os
import pathlib
import socket
import subprocess
import tempfile
import time

root = pathlib.Path(__file__).resolve().parent

with tempfile.TemporaryDirectory() as directory:
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    env = dict(os.environ, M2_SESSION_PATH=directory)
    with tempfile.TemporaryFile() as logs:
        server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", "public", "public/index.php"], cwd=root, env=env, stdout=logs, stderr=logs)
        try:
            for _ in range(100):
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=.1):
                        break
                except OSError:
                    if server.poll() is not None:
                        raise RuntimeError("Server exited")
                    time.sleep(.05)
            else:
                raise RuntimeError("Server not ready")

            def request(method="GET", path="/tasks", jar=None, csrf=None, data=None, expected=200, accept=None, extra_headers=None, raw=None):
                connection = http.client.HTTPConnection("127.0.0.1", port, timeout=3)
                headers = {}
                if jar and "cookie" in jar:
                    headers["Cookie"] = jar["cookie"]
                if csrf is not None:
                    headers["X-CSRF-Token"] = csrf
                if data is not None:
                    headers["Content-Type"] = "application/json"
                if accept:
                    headers["Accept"] = accept
                headers.update(extra_headers or {})
                connection.request(method, path, body=raw if raw is not None else (json.dumps(data) if data is not None else None), headers=headers)
                response = connection.getresponse()
                body = response.read()
                assert response.status == expected, (method, path, response.status, expected)
                if expected == 500:
                    assert body == b"Internal Server Error"
                    assert not response.getheader("Set-Cookie")
                if expected == 303:
                    assert response.getheader("Location") == "/tasks"
                cookie = response.getheader("Set-Cookie")
                if jar is not None and cookie:
                    assert "httponly" in cookie.lower() and "samesite=lax" in cookie.lower()
                    jar["cookie"] = cookie.split(";",1)[0]
                if expected in (200, 303, 403, 422):
                    assert "no-store" in response.getheader("Cache-Control", "")
                if method == "HEAD":
                    assert body == b""
                connection.close()
                return json.loads(body) if body.startswith(b"{") else None

            a, b = {}, {}
            first = request(jar=a)
            second = request(jar=b)
            assert "cookie" in a and "cookie" in b
            assert a != b and first["token"] != second["token"]
            assert first["tasks"] == second["tasks"] == []
            request("POST", jar=a, data={"title":"x"}, expected=403)
            request("POST", jar=a, csrf=second["token"], data={"title":"x"}, expected=403)
            request("POST", jar=a, csrf="bad.invalid.value", data={"title":"x"}, expected=403)
            for raw in [None, [], 42, False, "", "   ", "a"*81]:
                request("POST", jar=a, csrf=first["token"], data={"title":raw}, expected=303)
                request("HEAD", jar=a)
                request(jar=a, extra_headers={"Purpose": "prefetch"})
                request(jar=a, extra_headers={"Sec-Purpose": "prefetch"})
                page = request(jar=a)
                assert page["errors"]["title"] and page["tasks"] == []
                assert request(jar=a)["errors"] == {}
            request("POST", jar=a, csrf=first["token"], data={"title": ""}, expected=303)
            request(path="/prepare-fail", jar=a, expected=500)
            request(path="/sapi-fail", jar=a, expected=500)
            page = request(jar=a)
            assert page["errors"].get("title"), "Flash lost during failed response preparation"
            assert page["tasks"] == [], "Failed response preparation persisted mutation"
            assert request(jar=a)["errors"] == {}
            error = request("POST", jar=a, csrf=first["token"], data={}, expected=422, accept="application/json")
            assert error["errors"]["title"]
            assert request(jar=a)["errors"] == {}
            for accept in ["application/json, text/plain, */*", "application/json;q=1, text/html;q=0.1"]:
                error = request("POST", jar=a, csrf=first["token"], data={}, expected=422, accept=accept)
                assert error["errors"]["title"]
                assert request(jar=a)["errors"] == {}
            request("POST", jar=a, csrf=first["token"], raw="title=%FF", expected=303,
                    extra_headers={"Content-Type": "application/x-www-form-urlencoded"})
            assert request(jar=a)["errors"]["title"]
            request("POST", jar=a, csrf=first["token"], raw=b'{"title":"\xff"}', expected=400,
                    extra_headers={"Content-Type": "application/json"})
            assert request(jar=a)["tasks"] == []
            request("POST", jar=a, csrf=first["token"], data={"title":""}, expected=303)
            request("POST", jar=a, csrf=first["token"], data={"title":"  Привет  "}, expected=303)
            page = request(jar=a)
            assert page["tasks"] == [{"title":"Привет"}] and page["errors"] == {}
            assert request(jar=b)["tasks"] == []
            assert request(path="/tasks?" + a["cookie"])["tasks"] == []
            malformed = {"cookie": "M2SID[]=x"}
            assert request(jar=malformed)["tasks"] == [] and malformed["cookie"] != "M2SID[]=x"
            request("POST", "/fail", jar=a, csrf=first["token"], data={}, expected=500)
            assert request(jar=a)["tasks"] == [{"title":"Привет"}]
            # Remove the storage directory briefly to exercise real SAPI storage failure.
            unavailable = directory + ".unavailable"
            os.rename(directory, unavailable)
            try:
                request(jar=a, expected=500)
            finally:
                os.rename(unavailable, directory)
            assert request(jar=a)["tasks"] == [{"title":"Привет"}]
            request("POST", "/expire", jar=a, csrf=first["token"], data={}, expected=204)
            old_cookie = a["cookie"]
            page = request(jar=a)
            assert a["cookie"] != old_cookie and page["tasks"] == []
            request("POST", jar=a, csrf=first["token"], data={"title":"x"}, expected=403)
            foreign = {"cookie":"M2SID=" + "a"*32}
            injected = foreign["cookie"]
            assert request(jar=foreign)["tasks"] == [] and foreign["cookie"] != injected
            print("PASS: real M1 SAPI, two sessions, CSRF, validation, HEAD/prefetch, redirect, expiration, fixation, exception cleanup")
        finally:
            server.terminate()
            server.wait(timeout=5)
