"""Shared Profile A runner primitives. Only owned processes/DBs, no inherited credentials."""
from pathlib import Path
from contextlib import contextmanager
import base64
import hashlib
import json
import os
import runpy
import secrets
import shutil
import subprocess
import sys
import time

ROOT = Path(__file__).resolve().parents[1]
PROFILE = ROOT / "research/profile-a"
M1 = runpy.run_path(str(ROOT / "tooling/verify-m1.py"))
M2 = runpy.run_path(str(ROOT / "tooling/verify-m2.py"))
check = M1["check"]
run = M1["run"]
server = M2["server"]
PORT = 45180
BASE = f"http://127.0.0.1:{PORT}"
EXCLUDE = {"vendor", "node_modules", ".git", ".nuxt", ".output", ".cache", "build", "test-results", "playwright-report", "__pycache__", ".phpunit.cache", ".phpunit.result.cache"}


def environment(work):
    env = {k: os.environ[k] for k in ("PATH", "HOME", "SSL_CERT_FILE", "SSL_CERT_DIR", "PLAYWRIGHT_BROWSERS_PATH") if k in os.environ}
    env["PLAYWRIGHT_BROWSERS_PATH"] = env.get("PLAYWRIGHT_BROWSERS_PATH", str(ROOT / "examples/tasks/.cache/playwright"))
    env.update(APP_ENV="production", APP_DEBUG="false", APP_URL=BASE,
               APP_KEY="base64:" + base64.b64encode(secrets.token_bytes(32)).decode(),
               SESSION_DRIVER="file", CACHE_STORE="array", QUEUE_CONNECTION="sync", LOG_CHANNEL="null",
               NITRO_HOST="127.0.0.1", NITRO_PORT=str(PORT), NITRO_CSURF_HTTPS="false", NITRO_CSURF_COOKIE_KEY="csrf",
               PROFILE_ORIGIN=BASE, DB_CONNECTION="pgsql")
    cache = subprocess.run(["composer","config","cache-dir","--absolute"],env=env,capture_output=True,text=True,check=True,timeout=15).stdout.strip()
    env["COMPOSER_HOME"] = str(work / "composer-home")
    env["COMPOSER_CACHE_DIR"] = cache
    env["TASKS_SESSION_DIR"] = str(work / "sessions")
    (work / "sessions").mkdir(mode=0o700, exist_ok=True)
    return env


def browser(app, env, mode="a2", expect_failure=False):
    command = ["node", str(PROFILE / "acceptance/browser.mjs"), str(app), BASE, mode]
    result = subprocess.run(command, cwd=app, env=env, capture_output=True, text=True, timeout=90)
    if expect_failure:
        check(result.returncode != 0, "Negative browser scenario unexpectedly accepted")
        return result
    expected = {"a1":["list-detail"],"restart":["browser-restart"],"a2":["list-detail","browser-invalid-title","browser-create-complete"]}[mode]
    found = [line[5:] for line in result.stdout.splitlines() if line.startswith("PASS ")]
    check(result.returncode == 0 and found == expected, f"Browser failed, exit {result.returncode}, scenarios {found}")
    print("Browser:", ", ".join(found), flush=True)
    return found


@contextmanager
def serve(variant, app, env, *, unavailable=False):
    cwd = app
    if variant == "nuxt":
        command = ["node", ".output/server/index.mjs"]
    elif variant == "laravel":
        cwd = app / "public"
        command = ["php", "-d", "display_errors=0", "-S", f"127.0.0.1:{PORT}", "-t", ".",
                   str(app / "vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php")]
    elif variant == "framework":
        command = ["php", "-S", f"127.0.0.1:{PORT}", "-t", "public", "router.php"]
    else:
        raise ValueError("Unknown variant")
    readiness = "/tasks"
    if unavailable and variant=="laravel": readiness="/robots.txt"
    if unavailable and variant=="framework":
        manifest=json.loads((app/"public/build/.vite/manifest.json").read_text())
        readiness="/build/"+manifest["src/app.ts"]["file"]
    with server(cwd, command, env, PORT, readiness):
        yield


def snapshot(app, destination):
    files = {}
    for path in sorted(app.rglob("*")):
        relative = path.relative_to(app)
        if any(part in EXCLUDE or part == "storage" and len(relative.parts) > 2 and relative.parts[-1] != ".gitignore" for part in relative.parts):
            continue
        if not path.is_file() or path.name in (".env", "auth.json", ".DS_Store", "hot") or (relative.parts[:2] == ("bootstrap","cache") and path.suffix==".php"):
            continue
        if path.is_symlink():
            raise RuntimeError("Unexpected source symlink")
        raw = path.read_bytes()
        try:
            content = {"text": raw.decode("utf-8")}
        except UnicodeDecodeError:
            content = {"base64": base64.b64encode(raw).decode()}
        files[relative.as_posix()] = dict(content, sha256=hashlib.sha256(raw).hexdigest(), mode=path.stat().st_mode & 0o777)
    destination.parent.mkdir(parents=True, exist_ok=True)
    destination.write_text(json.dumps(files, ensure_ascii=False, indent=2) + "\n")
    return hashlib.sha256(destination.read_bytes()).hexdigest()
