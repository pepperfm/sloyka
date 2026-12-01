"""M2 verification: clean consumers, prebuilt SAPI and real browser contracts."""
from contextlib import contextmanager, ExitStack
from pathlib import Path
import argparse
import hashlib
from http.client import HTTPConnection
import json
import os
import re
import runpy
import shutil
import socket
import subprocess
import sys
import tempfile
import time
from http.cookies import SimpleCookie

M1 = runpy.run_path(str(Path(__file__).with_name("verify-m1.py")))
ROOT, TASKS = M1["ROOT"], M1["TASKS"]
DB = runpy.run_path(str(Path(__file__).with_name("tasks-db.py")))
tasks_database, verify_tasks_target = DB["tasks_database"], DB["verify_tasks_target"]
from gate_runner import run_gate
FRONTEND = Path("tests/Fixtures/Distribution/frontend-only")
FRONTEND_GRAPH = M1["HTTP_GRAPH"] | {"pepperfm/sloyka-frontend"}
check, digest, run = (M1[k] for k in ("check", "digest", "run"))
PHP_PORT, VITE_PORT = 45174, 45173


def select_ports():
    # Hold both sockets until the pair has been selected; only loopback is used.
    with socket.socket() as php, socket.socket() as vite:
        php.bind(("127.0.0.1", 0))
        vite.bind(("127.0.0.1", 0))
        return php.getsockname()[1], vite.getsockname()[1]
PRODUCTION = {
    "case-sensitive PHP registry and Vue pages agree",
    "form, SPA navigation, history, private data and production assets",
    "XSS remains literal in navigation and initial HTML",
    "stale POST preserves errors then GET reloads",
    "stale POST mutates once then GET reloads",
    "HTTP flash, CSRF, invalid media and private asset boundaries",
    "replaced session rejects old CSRF and upstream handles non-Inertia 404",
}
DEV = {"Vue HMR keeps document identity", "dev server does not serve private PHP, storage or vendor files"}
NEGATIVE = "mandatory browser assertion negative control"


def port_free(port):
    with socket.socket() as sock:
        sock.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        try:
            sock.bind(("127.0.0.1", port))
        except OSError as error:
            raise AssertionError(f"Required loopback port {port} is unavailable") from error


def http(port, path, method="GET", headers=None, body=None):
    connection = HTTPConnection("127.0.0.1", port, timeout=5)
    try:
        connection.request(method, path, body=body, headers=headers or {})
        response = connection.getresponse()
        return response.status, {k.lower(): v for k, v in response.getheaders()}, response.read()
    finally:
        connection.close()


@contextmanager
def server(cwd, args, env, port, path):
    port_free(port)
    with M1["owned_group"](args, cwd=cwd, env=env, stdout=subprocess.DEVNULL,
                           stderr=subprocess.DEVNULL) as process:
        deadline = time.monotonic() + 30
        while time.monotonic() < deadline:
            check(process.poll() is None, f"Owned server exited: {args[0]}")
            try:
                status, _, _ = http(port, path)
                if status == 200:
                    check(process.poll() is None, "Owned server exited during readiness")
                    break
            except OSError:
                pass
            time.sleep(.1)
        else:
            raise AssertionError(f"Owned server not ready on {port}")
        yield
        check(process.poll() is None, f"Owned server exited unexpectedly: {args[0]}")


def snapshot_assets(build):
    check(build.is_dir() and not build.is_symlink(), "Missing production build")
    result = {}
    for path in build.rglob("*"):
        check(not path.is_symlink(), "Symlink in production build")
        if not path.is_file():
            continue
        name = path.relative_to(build).as_posix()
        check(name == ".vite/manifest.json" or
              re.fullmatch(r"assets/(?:[A-Za-z0-9_@-]+/)*[A-Za-z0-9_@-][A-Za-z0-9_@.-]*\.(?:js|mjs|css|woff2?|ttf|svg|png|jpe?g|webp)", name),
              f"Unexpected public build file: {name}")
        result[name] = digest(path)
    check(".vite/manifest.json" in result, "Missing production manifest")
    manifest = json.loads((build / ".vite/manifest.json").read_text())
    check(manifest.get("src/app.ts", {}).get("isEntry") is True, "Missing production entry")
    for chunk in manifest.values():
        for name in [chunk["file"], *chunk.get("css", []), *chunk.get("assets", [])]:
            check(name in result, f"Missing production asset: {name}")
        for key in [*chunk.get("imports", []), *chunk.get("dynamicImports", [])]:
            check(key in manifest, "Missing production manifest dependency")
    return result


def verify_public(app, expected):
    public = app / "public"
    files = set()
    for path in public.rglob("*"):
        check(not path.is_symlink(), "Unexpected public symlink")
        if path.is_file():
            files.add(path.relative_to(public).as_posix())
    check(files == {"index.php"} | {"build/" + name for name in expected}, "Unexpected public/session file")
    check(snapshot_assets(public / "build") == expected, "Stale or changed production assets")


def report_contract(report, expected, failure=False):
    data = json.loads(report.read_text())
    stats = data["stats"]
    check(not data["errors"], "Browser runner global errors")
    counts = (stats["expected"], stats["unexpected"], stats["flaky"], stats["skipped"])
    check(counts == ((0, 1, 0, 0) if failure else (len(expected), 0, 0, 0)),
          f"Mandatory browser test result mismatch: {counts}")
    seen = []
    def visit(suite):
        for spec in suite.get("specs", []):
            seen.append(spec["title"])
            check(len(spec["tests"]) == 1, "Unexpected browser projects")
            test = spec["tests"][0]
            check(test["expectedStatus"] == "passed" and len(test["results"]) == 1,
                  "Browser test skip/expected failure/retry")
            result = test["results"][0]
            check(result["status"] == ("failed" if failure else "passed"), "Browser test did not execute")
            if failure:
                check("negative control assertion" in json.dumps(result.get("errors", [])),
                      "Browser negative control failed for unrelated reason")
        for child in suite.get("suites", []):
            visit(child)
    for suite in data["suites"]:
        visit(suite)
    check(len(seen) == len(expected) and set(seen) == expected, "Mandatory browser scenarios missing")


def browser(app, env, report, dev=False, negative=False):
    # Every browser test owns a fresh empty database, independent of order.
    names = {NEGATIVE} if negative else DEV if dev else PRODUCTION
    completed = set()
    for name in sorted(names):
        with tasks_database(env) as (cluster, endpoint):
            local = dict(endpoint, M2_DEV="1" if dev else "0", PLAYWRIGHT_JSON_OUTPUT_FILE=str(report))
            if dev:
                local["TASKS_VITE_ORIGIN"] = f"http://127.0.0.1:{VITE_PORT}"
            else:
                local.pop("TASKS_VITE_ORIGIN", None)
            verify_tasks_target(app, local, ROOT / "tests/Fixtures/Database/owned-tasks.php")
            args = ["bun", "run", "test", "--reporter=json", "--grep", re.escape(name) + "$"]
            with ExitStack() as stack:
                if dev:
                    stack.enter_context(server(app, ["bun", "run", "dev"], local, VITE_PORT, "/build/@vite/client"))
                stack.enter_context(server(app, ["php", "-S", f"127.0.0.1:{PHP_PORT}", "-t", "public", "router.php"],
                                           local, PHP_PORT, "/tasks"))
                run(app, args, local, timeout=180)
            report_contract(report, {name})
            completed.add(name)
            if name in {"form, SPA navigation, history, private data and production assets", "stale POST mutates once then GET reloads", "XSS remains literal in navigation and initial HTML", "replaced session rejects old CSRF and upstream handles non-Inertia 404"}:
                count = "1"
            else:
                count = "0"
            check(cluster.sql("SELECT count(*) FROM tasks;", "framework", "framework_runtime").stdout.strip() == count, "Browser DB writes drift: " + name)
            if name == "form, SPA navigation, history, private data and production assets":
                check(cluster.sql("SELECT completed FROM tasks;", "framework", "framework_runtime").stdout.strip() == "t", "Browser completion not persisted")
    check(completed == names, "Missing browser cases")


def prebuilt_sapi(runtime, env, expected):
    check(not (runtime / "node_modules").exists() and not (runtime / "package.json").exists(), "JS build runtime leaked")
    verify_public(runtime, expected)
    version = expected[".vite/manifest.json"]
    local = dict(env)
    local.pop("TASKS_VITE_ORIGIN", None)
    with server(runtime, ["php", "-S", f"127.0.0.1:{PHP_PORT}", "-t", "public", "router.php"],
                local, PHP_PORT, "/tasks"):
        status, headers, body = http(PHP_PORT, "/tasks")
        check(status == 200 and b'data-page="app"' in body and b"/build/@vite/client" not in body,
              "Prebuilt HTML contract")
        cookie = SimpleCookie(headers["set-cookie"])
        h = {"Cookie": "TASKSID=" + cookie["TASKSID"].value, "X-Inertia": "true", "X-Inertia-Version": version}
        status, _, body = http(PHP_PORT, "/tasks", headers=h)
        check(status == 200, "Prebuilt JSON contract")
        props = json.loads(body)["props"]
        check(props["tasks"] == [], "Prebuilt session not isolated")
        check(set(props) == {"tasks", "csrf", "errors"} and props["errors"] == {}, "Prebuilt index shape")
        status, headers, _ = http(PHP_PORT, "/tasks", "POST",
            h | {"Content-Type": "application/json", "X-CSRF-Token": props["csrf"]},
            json.dumps({"title": "Prebuilt only"}))
        check(status == 303 and headers["location"] == "/tasks", "Prebuilt form redirect")
        status, _, body = http(PHP_PORT, "/tasks", headers=h)
        check(status == 200 and len(json.loads(body)["props"]["tasks"]) == 1, "Prebuilt mutation")
        row = json.loads(body)["props"]["tasks"][0]
        check(set(row) == {"id", "title", "completed", "created_at"} and row["id"] == 1 and row["title"] == "Prebuilt only" and row["completed"] is False, "Prebuilt typed task shape")
        status, _, body = http(PHP_PORT, "/tasks/1", headers=h)
        props = json.loads(body)["props"]
        check(status == 200 and set(props) == {"task", "errors", "csrf"} and props["task"] == row and props["errors"] == {} and props["csrf"], "Prebuilt typed show shape")
        for name, hashed in expected.items():
            if name == ".vite/manifest.json":
                continue
            status, headers, body = http(PHP_PORT, "/build/" + name)
            check(status == 200 and hashlib.sha256(body).hexdigest() == hashed,
                  f"Prebuilt asset bytes mismatch: {name}")
            check("set-cookie" not in headers, "Asset unexpectedly started session")
        status, _, _ = http(PHP_PORT, "/build/.vite/manifest.json")
        check(status == 404, "Manifest exposed")
        status, headers, _ = http(PHP_PORT, "/tasks", headers=h | {"X-Inertia-Version": "stale"})
        check(status == 409 and headers["x-inertia-version"] == version, "Prebuilt stale version contract")
    verify_public(runtime, expected)
    print("Prebuilt-only SAPI: HTML/JSON, session form, all compiled bytes, stale version PASS", flush=True)


def environment(work):
    env = {key: os.environ[key] for key in ("PATH", "HOME", "SSL_CERT_FILE", "SSL_CERT_DIR", "TMPDIR") if key in os.environ}
    cache = run(ROOT, ["composer", "config", "cache-dir", "--absolute"], env).strip()
    browser_path = Path(os.environ.get("PLAYWRIGHT_BROWSERS_PATH", str(ROOT / "examples/tasks/.cache/playwright"))).resolve()
    env.update(COMPOSER_HOME=str(work / "composer-home"), COMPOSER_CACHE_DIR=cache,
               PLAYWRIGHT_BROWSERS_PATH=str(browser_path), M2_DISPOSABLE="1",
               M2_HTTP_PORT=str(PHP_PORT), M2_VITE_PORT=str(VITE_PORT),
               TASKS_SESSION_DIR=str(work / "sessions"))
    return env


def verify_browser_source(app):
    for path in (app / "tests").glob("*.spec.ts"):
        check(not re.search(r"\b(?:test|describe)\s*\.\s*(?:skip|fixme|only|fail)\b", path.read_text()),
              f"Disabled mandatory browser test: {path.name}")


def verify_m2(browser_only=False):
    global PHP_PORT, VITE_PORT
    PHP_PORT, VITE_PORT = select_ports()
    print(f"M2 loopback ports: PHP={PHP_PORT}, Vite={VITE_PORT}", flush=True)
    lockfiles = [Path("composer.lock"), M1["CORE"] / "composer.lock", M1["HTTP"] / "composer.lock",
                 FRONTEND / "composer.lock", TASKS / "composer.lock", TASKS / "bun.lock"]
    before = {path: digest(ROOT / path) for path in lockfiles}
    if not browser_only:
        run(ROOT, [sys.executable, "-B", str(ROOT / "tooling/test-verify-m2.py")], os.environ.copy(), verbose=True, cleanup_grace=30)
        m1 = run_gate([sys.executable, "-B", str(ROOT / "tooling/verify-m1.py")], timeout=360, grace=120)
        if m1.returncode:
            raise RuntimeError(f"Current M1 gate failed (exit {m1.returncode})")
        print(m1.stdout.strip(), flush=True)
    for port in (PHP_PORT, VITE_PORT):
        port_free(port)
    with tempfile.TemporaryDirectory(prefix="framework-m2.") as directory:
        work = Path(directory).resolve()
        M1["copy_source"](work)
        (work / "sessions").mkdir(mode=0o700)
        (work / ".m2-disposable").touch()
        env = environment(work)
        app = work / TASKS
        check(not (app / "public/build").exists() and not (app / "node_modules").exists()
              and not (app / "vendor").exists() and not (work / "vendor").exists(), "Dirty consumer source")
        M1["verify_architecture"](work)
        root_graph = M1["lock_graph"](work)
        tasks_dev_graph = M1["install"](app, env, work)
        frontend_graph = M1["install"](work / FRONTEND, env, work, FRONTEND_GRAPH)
        for graph in (tasks_dev_graph, frontend_graph):
            check(all(root_graph.get(k) == v for k, v in graph.items()), "Consumer/root version drift")
        run(app, ["bun", "--version"], env, verbose=True)
        run(app, ["bun", "install", "--frozen-lockfile"], env, timeout=120)
        run(app, ["bun", "run", "build"], env, timeout=120)
        run(app, ["bun", "run", "typecheck"], env)
        run(app, ["bun", "audit"], env, verbose=True)
        build = app / "public/build"
        expected = snapshot_assets(build)
        verify_public(app, expected)
        run(work / FRONTEND, ["php", "probe.php", str(build)], env, verbose=True)
        check(not (work / "vendor").exists(), "Root vendor participated in consumers")
        with tasks_database(env, migration_app=app) as (cluster, db_env):
            shutil.rmtree(app / "vendor")
            tasks_graph = M1["install"](app, env, work, M1["TASKS_GRAPH"])
            M1["verify_consumer_versions"](root_graph, tasks_graph)
            runtime = work / "prebuilt"
            runtime.mkdir()
            for name in ("bootstrap.php", "routes.php", "pages.php", "router.php", "vendor", "public"):
                source = app / name
                if source.is_dir():
                    shutil.copytree(source, runtime / name)
                else:
                    shutil.copy2(source, runtime / name)
            (runtime / "src").mkdir()
            for source in (app / "src").glob("*.php"):
                shutil.copy2(source, runtime / "src" / source.name)
            (runtime / "config").mkdir()
            shutil.copy2(app / "config/database.php", runtime / "config/database.php")
            guard = ROOT / "tests/Fixtures/Database/owned-tasks.php"
            try:
                verify_tasks_target(runtime, dict(db_env, TASKS_DB_MARKER="0" * 32), guard)
            except AssertionError as error:
                check(str(error) == "Expected owned Tasks DB", "Wrong marker rejected for unrelated reason")
            else:
                raise AssertionError("Prebuilt accepted wrong database marker")
            check(cluster.sql("SELECT count(*) FROM tasks;", "framework", "framework_runtime").stdout.strip() == "0",
                  "Rejected prebuilt target mutated data")
            verify_tasks_target(runtime, db_env, guard)
            prebuilt_sapi(runtime, db_env, expected)
            check(cluster.sql("SELECT count(*) FROM tasks;", "framework", "framework_runtime").stdout.strip() == "1", "Prebuilt mutation drift")
        verify_browser_source(app)
        wrong = work / "wrong-sessions"
        wrong.mkdir(mode=0o700)
        try:
            run(app, ["bun", "run", "test", "--list"], dict(env, TASKS_SESSION_DIR=str(wrong)), timeout=30)
        except subprocess.CalledProcessError as error:
            check("Expected private session storage in the runner-owned temporary copy" in error.output,
                  "Wrong storage rejected for unrelated reason")
        else:
            raise AssertionError("Wrong session storage accepted")
        browser(app, env, work / "production.json")
        verify_public(app, expected)
        browser(app, env, work / "dev.json", dev=True)
        verify_public(app, expected)
        source = app / "tests/hmr.spec.ts"
        original = source.read_text()
        try:
            source.write_text(original + '\ntest("' + NEGATIVE + '", async ({ page }) => { await page.goto("/tasks"); expect(false, "negative control assertion").toBe(true) })\n')
            try:
                browser(app, env, work / "negative.json", dev=True, negative=True)
            except subprocess.CalledProcessError as error:
                check(error.returncode == 1, "Unexpected browser failure exit")
                report_contract(work / "negative.json", {NEGATIVE}, failure=True)
            else:
                raise AssertionError("Mandatory browser assertion did not fail gate")
        finally:
            source.write_text(original)
        for port in (PHP_PORT, VITE_PORT):
            with socket.socket() as sock:
                sock.settimeout(.2)
                check(sock.connect_ex(("127.0.0.1", port)) != 0, "Owned server still listening")
        verify_public(app, expected)
        for path, hashed in before.items():
            check(digest(work / path) == hashed and digest(ROOT / path) == hashed, f"Lock drift: {path}")
        check(not (work / "vendor").exists(), "Root vendor participated in M2")
    check(not work.exists(), "Temporary workspace not removed")
    print("PASS M2: frontend 22 / tasks 33 runtime packages, prebuilt-only SAPI, 7 production + 2 dev Chromium, negative browser failure and cleanup, locks unchanged", flush=True)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--browser-only", action="store_true", help="Run M2 consumer/browser gates without repeating strict M1")
    args = parser.parse_args()
    M1["run_cli"](lambda: verify_m2(args.browser_only))
