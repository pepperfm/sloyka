"""M5 real native-session/DBAL HTTP security matrix in an owned temporary environment."""
from concurrent.futures import ThreadPoolExecutor
from contextlib import contextmanager
from http.client import HTTPConnection
from http.cookies import SimpleCookie
from pathlib import Path
import json
import os
import runpy
import shutil
import socket
import subprocess
import sys
import tempfile
import time

ROOT = Path(__file__).resolve().parents[1]
FIXTURE = ROOT / "tests/Fixtures/Auth"
M1 = runpy.run_path(str(ROOT / "tooling/verify-m1.py"))
sys.path.insert(0, str(ROOT / "research/spikes/m4"))
from cluster import disposable


def check(condition, message):
    if not condition:
        raise AssertionError(message)


@contextmanager
def serve(work, env):
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    command = ["php", "-d", "display_errors=0", "-S", f"127.0.0.1:{port}",
               "-t", str(work / "public"), str(work / "public/index.php")]
    with M1["owned_group"](command, cwd=work, env=env, stdout=subprocess.DEVNULL,
                           stderr=subprocess.DEVNULL) as process:
        deadline = time.monotonic() + 10
        while time.monotonic() < deadline:
            check(process.poll() is None, "Owned auth server exited")
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=.1):
                    break
            except OSError:
                time.sleep(.05)
        else:
            raise RuntimeError("Owned auth server not ready")
        yield port
        check(process.poll() is None, "Owned auth server exited during matrix")


def request(port, path, status, *, jar=None, method="GET", csrf=None, data=None, headers=None):
    outgoing = dict(headers or {})
    if jar is not None and jar.get("id"):
        outgoing["Cookie"] = "AUTHFIXTURE=" + jar["id"]
    if csrf is not None:
        outgoing["X-CSRF-Token"] = csrf
    if data is not None:
        outgoing["Content-Type"] = "application/json"
    connection = HTTPConnection("127.0.0.1", port, timeout=10)
    try:
        connection.request(method, path, body=None if data is None else json.dumps(data), headers=outgoing)
        response = connection.getresponse()
        body = response.read()
        result = {k.lower(): v for k, v in response.getheaders()}
        if response.status != status and "--diagnose" in sys.argv:
            print(body[:4000].decode(errors="replace"), flush=True)
        check(response.status == status, f"{method} {path}: expected {status}, got {response.status}")
        check(b"PRIVATE_FAILURE_CANARY" not in body and b"password_hash" not in body, "Sensitive response data")
        if status >= 500:
            check(body == b"Internal Server Error" and "set-cookie" not in result, "Failure response leaked state")
        if "set-cookie" in result:
            cookie = SimpleCookie(result["set-cookie"])["AUTHFIXTURE"]
            check(cookie["httponly"] and cookie["samesite"].lower() == "lax", "Session cookie flags")
            check("no-store" in result["cache-control"], "Session response cacheable")
            if jar is not None:
                jar["id"] = cookie.value
        return result, body
    finally:
        connection.close()


def login_token(port, jar):
    return json.loads(request(port, "/login", 200, jar=jar)[1])["csrf"]


def login(port, jar, name, status=303, *, csrf=None, password=None):
    csrf = login_token(port, jar) if csrf is None else csrf
    return request(port, "/login", status, jar=jar, method="POST", csrf=csrf,
                   data={"login": name, "password": password or "fixture-" + name})


def private(port, jar):
    return json.loads(request(port, "/private", 200, jar=jar)[1])


def matrix(port, cluster):
    api = {"Accept": "application/json"}
    headers, _ = request(port, "/private", 302)
    check(headers["location"] == "/login", "Guest redirect")
    request(port, "/private", 401, headers=api)
    hostile = {"Referer": "https://evil.invalid/", "X-Forwarded-Host": "evil.invalid",
               "X-Inertia": "true", "Accept": "text/html, application/xhtml+xml"}
    headers, _ = request(port, "/private?next=https%3A%2F%2Fevil.invalid%2F", 302, headers=hostile)
    check(headers["location"] == "/login", "Guest redirect trusted user-controlled destination")
    headers, body = request(port, "/private", 302, method="HEAD", headers=hostile)
    check(headers["location"] == "/login" and not body, "Guest HEAD response")
    headers, _ = request(port, "/tasks/1/complete", 303, method="POST", headers=hostile)
    check(headers["location"] == "/login", "Inertia mutation guest redirect")
    request(port, "/tasks/1/complete", 401, method="POST", headers=api)
    a, b = {}, {}
    token = login_token(port, a)
    old = a["id"]
    login(port, a, "alice", 403, csrf="invalid")
    check(a["id"] == old, "Invalid CSRF rotated session")
    _, wrong = login(port, a, "alice", 401, csrf=token, password="wrong")
    _, missing = login(port, a, "missing", 401, csrf=token)
    check(wrong == missing, "Credential enumeration via response")
    login(port, a, "alice", csrf=token)
    check(a["id"] != old, "Login session fixation")
    request(port, "/private", 401, jar={"id": old}, headers=api)
    info_a = private(port, a)
    check(info_a["lookups"] == 1, "Request identity resolved more than once")
    check(info_a["user"] == "alice" and not info_a["guestMarker"], "Login did not clear guest state")
    authenticated_id = a["id"]
    _, body = request(port, "/private", 200, jar=a, method="HEAD")
    check(not body and a["id"] == authenticated_id, "Authenticated HEAD changed session")
    request(port, "/logout", 405, jar=a)
    request(port, "/logout", 405, jar=a, method="HEAD")
    check(private(port, a)["user"] == "alice", "Safe method changed authentication")
    request(port, "/logout", 403, jar=a, method="POST", csrf=token)
    request(port, "/tasks/1/complete", 403, jar=a, method="POST", csrf=token)

    login(port, b, "bob")
    info_b = private(port, b)
    check(info_b["user"] == "bob" and private(port, a)["user"] == "alice", "Identity crossed requests")
    for jar, own, foreign, info in [(a, 1, 2, info_a), (b, 2, 1, info_b)]:
        request(port, f"/tasks/{own}", 200, jar=jar)
        request(port, f"/tasks/{foreign}", 404, jar=jar)
        request(port, "/tasks/999", 404, jar=jar)
        request(port, f"/tasks/{foreign}/complete", 404, jar=jar, method="POST", csrf=info["mutation"])
    request(port, "/tasks/1/complete", 204, jar=a, method="POST", csrf=info_a["mutation"])
    check(cluster.sql("SELECT id FROM m5_tasks WHERE completed ORDER BY id;", "framework", "framework_runtime").stdout.strip() == "1",
          "Atomic ownership drift")

    old = a["id"]
    request(port, "/logout", 303, jar=a, method="POST", csrf=info_a["logout"])
    check(a["id"] != old, "Logout fixation")
    request(port, "/private", 401, jar={"id": old}, headers=api)
    request(port, "/private", 401, jar=a, headers=api)

    old = b["id"]
    request(port, "/fixture/invalid", 204, jar=b, method="POST")
    request(port, "/private", 401, jar=b, headers=api)
    check(b["id"] != old, "Malformed identity did not reset")
    login(port, b, "bob")
    old = b["id"]
    request(port, "/fixture/expire", 204, jar=b, method="POST")
    request(port, "/private", 401, jar=b, headers=api)
    check(b["id"] != old, "Idle identity did not reset")
    login(port, b, "bob")
    cluster.sql("DELETE FROM m5_tasks WHERE owner_id='bob'; DELETE FROM m5_users WHERE id='bob';", "framework", "framework_runtime")
    old = b["id"]
    request(port, "/private", 401, jar=b, headers=api)
    check(b["id"] != old, "Deleted identity did not reset")

    for _ in range(3):
        login(port, {}, "throttle-fixture", 401)
    headers, _ = login(port, {}, "throttle-fixture", 429)
    check(int(headers["retry-after"]) >= 1, "Missing Retry-After")
    guest = {}
    token = login_token(port, guest)
    old = guest["id"]
    request(port, "/fixture/fail", 500, jar=guest, method="POST", csrf=token)
    request(port, "/private", 401, jar={"id": old}, headers=api)
    _, body = request(port, "/fixture/transport", 200, headers={"X-Forwarded-For": "203.0.113.8", "X-Forwarded-Proto": "https"})
    check(json.loads(body)["ip"] == "127.0.0.1" and not json.loads(body)["secure"], "Untrusted forwarding accepted")
    print("Auth HTTP matrix: guest, two users, fixation, CSRF, ownership, logout, malformed/deleted/expired identity, throttling, failure cleanup PASS", flush=True)



def wait_barrier(directory, name):
    deadline = time.monotonic() + 4
    while time.monotonic() < deadline:
        if (directory / (name + ".ready")).is_file():
            return
        time.sleep(.01)
    raise AssertionError(f"Worker did not reach {name} barrier")


def release_barrier(directory, name):
    (directory / (name + ".release")).touch()


def races(port, cluster, directory):
    api = {"Accept": "application/json", "X-Fixture-Race": "reader"}
    guest = {}
    csrf = login_token(port, guest)
    old = guest["id"]
    with ThreadPoolExecutor(max_workers=2) as pool:
        login_future = pool.submit(request, port, "/fixture/race/login", 204,
                                   jar=guest, method="POST", csrf=csrf)
        try:
            wait_barrier(directory, "login")
            reader = pool.submit(request, port, "/private", 401,
                                 jar={"id": old}, headers=api)
            wait_barrier(directory, "reader")
            time.sleep(.15)
            check(not reader.done(), "Reader did not wait for locked session")
        finally:
            release_barrier(directory, "login")
        login_future.result()
        reader.result()
    check(guest["id"] != old, "Concurrent login did not rotate ID")
    (directory / "reader.ready").unlink()
    info = private(port, guest)
    check(info["user"] == "alice" and info["lookups"] == 1, "Request identity was not resolved once")
    with ThreadPoolExecutor(max_workers=2) as pool:
        mutation = pool.submit(request, port, "/tasks/1/complete", 404,
                               jar=guest, method="POST", csrf=info["mutation"],
                               headers={"X-Fixture-Race": "ownership"})
        try:
            wait_barrier(directory, "ownership")
            cluster.sql("UPDATE m5_tasks SET owner_id='bob' WHERE id=1;", "framework", "framework_runtime")
        finally:
            release_barrier(directory, "ownership")
        mutation.result()
    check(cluster.sql("SELECT completed FROM m5_tasks WHERE id=1;", "framework", "framework_runtime").stdout.strip() == "f",
          "Concurrent ownership transfer allowed mutation")
    cluster.sql("UPDATE m5_tasks SET owner_id='alice' WHERE id=1;", "framework", "framework_runtime")
    old = guest["id"]
    with ThreadPoolExecutor(max_workers=2) as pool:
        logout_future = pool.submit(request, port, "/fixture/race/logout", 204,
                                    jar=guest, method="POST", csrf=info["logout"])
        try:
            wait_barrier(directory, "logout")
            reader = pool.submit(request, port, "/private", 401,
                                 jar={"id": old}, headers=api)
            wait_barrier(directory, "reader")
            time.sleep(.15)
            check(not reader.done(), "Reader did not wait for locked session")
        finally:
            release_barrier(directory, "logout")
        logout_future.result()
        reader.result()
    check(guest["id"] != old, "Concurrent logout did not rotate ID")
    request(port, "/private", 401, jar={"id": old}, headers={"Accept": "application/json"})
    print("Concurrent login/logout, request identity cache and atomic ownership transfer PASS", flush=True)


def main():
    with tempfile.TemporaryDirectory(prefix="sloyka-m5-http-") as directory, disposable() as cluster:
        work = Path(directory)
        for name in ("public", "sessions", "limits"):
            (work / name).mkdir(mode=0o700)
        shutil.copy2(FIXTURE / "index.php", work / "public/index.php")
        cluster.sql("""
            CREATE TABLE m5_users (id text PRIMARY KEY, login text UNIQUE NOT NULL, password_hash text NOT NULL);
            CREATE TABLE m5_tasks (id int PRIMARY KEY, owner_id text NOT NULL REFERENCES m5_users(id), completed boolean NOT NULL DEFAULT false);
        """, "framework", "framework_owner")
        for name in ("alice", "bob"):
            hashed = subprocess.check_output(["php", "-r", r"require 'vendor/autoload.php'; echo (new Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher())->hash($argv[1]);",
                                               "fixture-" + name], cwd=ROOT, text=True).strip()
            check("'" not in hashed and hashed.startswith("$2"), "Unexpected fixture hash")
            cluster.sql(f"INSERT INTO m5_users VALUES ('{name}', '{name}', '{hashed}');", "framework", "framework_owner")
        cluster.sql("INSERT INTO m5_tasks(id,owner_id) VALUES (1,'alice'),(2,'bob');", "framework", "framework_owner")
        endpoint = cluster.probe_env("framework", "framework_runtime")
        env = {k: v for k, v in endpoint.items() if not k.startswith(("AUTH_FIXTURE_", "TASKS_DB_"))}
        env.update(AUTH_FIXTURE_AUTOLOAD=str(ROOT / "vendor/autoload.php"), AUTH_FIXTURE_GUARD=str(ROOT / "tests/Fixtures/Database/owned-tasks.php"),
                   AUTH_FIXTURE_ROUTES=str(FIXTURE / "routes.php"), AUTH_FIXTURE_SESSIONS=str(work / "sessions"), AUTH_FIXTURE_LIMITS=str(work / "limits"))
        for source, target in [("HOST", "SOCKET"), ("PORT", "PORT"), ("NAME", "NAME"), ("USER", "USER"), ("PASSWORD", "PASSWORD"), ("MARKER", "MARKER")]:
            env["TASKS_DB_" + target] = endpoint["M4_DB_" + source]
        env.pop("PHP_CLI_SERVER_WORKERS", None)
        if "--diagnose" in sys.argv:
            env["AUTH_FIXTURE_DEBUG"] = "1"
        for name in ("race", "race-sessions", "race-limits"):
            (work / name).mkdir(mode=0o700)
        with serve(work, dict(env, PHP_CLI_SERVER_WORKERS="4", AUTH_FIXTURE_RACE_DIR=str(work / "race"),
                              AUTH_FIXTURE_SESSIONS=str(work / "race-sessions"), AUTH_FIXTURE_LIMITS=str(work / "race-limits"))) as port:
            races(port, cluster, work / "race")
        with serve(work, env) as port:
            invalid = {"login": "fixture", "password": "fixture"}
            request(port, "/login", 403, method="POST", data=invalid)
            check(not list((work / "limits").iterdir()), "Invalid CSRF initialized limiter storage")
            (work / "limits").chmod(0o777)
            try:
                request(port, "/login", 403, method="POST", data=invalid)
            finally:
                (work / "limits").chmod(0o700)
            (work / "sessions").chmod(0o777)
            try:
                request(port, "/login", 500)
            finally:
                (work / "sessions").chmod(0o700)
            print("CSRF before limiter I/O and private session storage PASS", flush=True)
            matrix(port, cluster)
        with serve(work, dict(env, AUTH_FIXTURE_TRUST_PROXY="1")) as port:
            headers, body = request(port, "/fixture/transport", 200, headers={
                "X-Forwarded-For": "203.0.113.8, 198.51.100.12", "X-Forwarded-Proto": "https",
                "X-Forwarded-Port": "443", "X-Forwarded-Host": "evil.invalid"})
            data = json.loads(body)
            check(data == {"ip": "198.51.100.12", "secure": True, "host": "127.0.0.1"}, "Trusted forwarding or host policy")
            check(SimpleCookie(headers["set-cookie"])["AUTHFIXTURE"]["secure"], "Trusted TLS cookie not Secure")
            request(port, "/fixture/transport", 400, headers={"X-Forwarded-Proto": "https,http"})
            request(port, "/fixture/transport", 400, headers={"Host": "evil.invalid"})
            print("Trusted proxy, spoofed host, malformed proto and Secure cookie PASS", flush=True)
    print("M5 native auth runtime PASS", flush=True)


if __name__ == "__main__":
    M1["run_cli"](main)
