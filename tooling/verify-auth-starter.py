"""M5 standalone Vue starter, isolated Composer and owned PostgreSQL/Chromium."""
from contextlib import contextmanager
import hashlib
import json
import os
from pathlib import Path
import runpy
import shutil
import socket
import subprocess
import tempfile
import time
import sys
import zipfile
from urllib.parse import urlsplit
from urllib.request import url2pathname

ROOT = Path(__file__).resolve().parents[1]
M1 = runpy.run_path(str(ROOT / "tooling/verify-m1.py"))
STARTER = runpy.run_path(str(ROOT / "tooling/installed-starter.py"))
run = M1["run"]
check = STARTER["check"]


def install(app, source, env, auth_dist=None):
    manifest = json.loads((app / "composer.json").read_text())
    manifest["require"]["pepperfm/sloyka-auth"] = "0.2.14"
    repos = []
    for name, version in manifest["require"].items():
        if name == "pepperfm/sloyka-auth" and auth_dist is not None:
            repos.append({"type": "package", "package": auth_dist})
        elif name.startswith("pepperfm/sloyka-"):
            repos.append({"type": "path", "url": str(source / name.removeprefix("pepperfm/")),
                          "options": {"symlink": False, "versions": {name: version}}})
    lock = json.loads((ROOT / "composer.lock").read_text())
    external = [p for p in lock["packages"] + lock["packages-dev"]
                if not p["name"].startswith("pepperfm/sloyka-")]
    repos.extend([{"type": "package", "package": external}, {"packagist.org": False}])
    manifest["repositories"] = repos
    (app / "composer.json").write_text(json.dumps(manifest, indent=4) + "\n")
    run(app, ["composer", "update", "--no-dev", "--no-interaction", "--no-scripts", "--no-plugins", "--prefer-dist", "--no-progress"], env)
    run(app, ["composer", "validate", "--strict", "--no-interaction"], env)
    run(app, ["composer", "check-platform-reqs", "--no-dev"], env)
    run(app, ["composer", "audit", "--locked", "--no-interaction"], env)
    installed = json.loads((app / "vendor/composer/installed.json").read_text())["packages"]
    lock = json.loads((app / "composer.lock").read_text())
    check(not lock["packages-dev"], "Standalone consumer has dev dependencies")
    check({p["name"]: p["version"] for p in installed} == {p["name"]: p["version"] for p in lock["packages"]}, "Installed graph drift")
    for package in installed:
        if package["name"].startswith("pepperfm/sloyka-"):
            target = app / "vendor" / package["name"]
            check(target.is_dir() and not target.is_symlink(), "Consumer reused source link")
            if package["name"] == "pepperfm/sloyka-auth" and auth_dist is not None:
                check(package["dist"]["type"] == "zip", "Auth was not installed from ZIP")
                with zipfile.ZipFile(Path(url2pathname(urlsplit(auth_dist["dist"]["url"]).path))) as archive:
                    for member in archive.namelist():
                        check((target / member).read_bytes() == archive.read(member), "Installed auth ZIP differs")
    run(app, ["bun", "install", "--frozen-lockfile"], env)


@contextmanager
def serve(app, env):
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    command = STARTER["server_command"](app, "php", port)
    with M1["owned_group"](command, cwd=app, env=env, stdout=subprocess.DEVNULL,
                           stderr=subprocess.DEVNULL) as process:
        deadline = time.monotonic() + 10
        while time.monotonic() < deadline:
            check(process.poll() is None, "Auth starter exited")
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=.2):
                    break
            except OSError:
                time.sleep(.05)
        else:
            raise RuntimeError("Auth starter did not start")
        yield f"http://127.0.0.1:{port}"
        check(process.poll() is None, "Auth starter exited during verification")
    with socket.socket() as sock:
        check(sock.connect_ex(("127.0.0.1", port)) != 0, "Auth starter left a listener")


def seed(cluster, app):
    for name in ("alice", "bob"):
        digest = subprocess.check_output(
            ["php", "-r", r"require 'vendor/autoload.php'; echo (new Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher())->hash($argv[1]);",
             "fixture-" + name], cwd=app, text=True).strip()
        check("'" not in digest and digest.startswith("$2"), "Unexpected fixture hash")
        STARTER["sql"](cluster, f"INSERT INTO users VALUES ('{name}', '{name}', '{digest}');")
    STARTER["sql"](cluster, "INSERT INTO tasks(owner_id,title) VALUES ('alice','Alice original'),('bob','Bob original');")


def main():
    with tempfile.TemporaryDirectory(prefix="sloyka-m5-starter-") as directory:
        work = Path(directory).resolve()
        source = work / "packages"
        app = work / "app"
        shutil.copytree(ROOT / "packages", source, ignore=shutil.ignore_patterns("vendor", ".git", "node_modules"))
        shutil.copytree(ROOT / "sloyka-installer/templates/vue", app)
        for name in ("sessions", "limits"):
            (app / "storage" / name).mkdir(parents=True, mode=0o700)
        env = {k: v for k, v in os.environ.items()
               if not k.startswith(("COMPOSER", "SLOYKA_", "TASKS_DB_", "PHP_CLI_SERVER_WORKERS"))}
        env["COMPOSER_CACHE_DIR"] = run(ROOT, ["composer", "config", "cache-dir", "--absolute"], env).strip()
        env["COMPOSER_HOME"] = str(work / "composer-home")
        browser_cache = Path(os.environ.get("PLAYWRIGHT_BROWSERS_PATH", ROOT / "examples/tasks/.cache/playwright")).resolve()
        check(browser_cache.is_dir(), "Install Chromium or set PLAYWRIGHT_BROWSERS_PATH")
        env["PLAYWRIGHT_BROWSERS_PATH"] = str(browser_cache)
        browser = work / "browser"
        browser.mkdir()
        for name in ("package.json", "bun.lock"):
            shutil.copyfile(ROOT / "examples/tasks-current" / name, browser / name)
        shutil.copyfile(ROOT / "tooling/auth-browser.mjs", browser / "scenario.mjs")
        run(browser, ["bun", "install", "--frozen-lockfile"], env)
        auth_dist = None
        if "--committed-dist" in sys.argv:
            dist = runpy.run_path(str(ROOT / "tooling/build-sloyka-dist.py"))
            check(not subprocess.check_output(["git", "status", "--porcelain"], cwd=ROOT).strip(),
                  "Auth ZIP requires clean committed source")
            commit = dist["snapshot"](ROOT)
            files = dist["module_files"](ROOT, commit, "auth")
            archive = work / "auth.zip"
            repeat = work / "auth-repeat.zip"
            dist["write_zip"](archive, files)
            dist["write_zip"](repeat, files)
            check(archive.read_bytes() == repeat.read_bytes(), "Auth ZIP not reproducible")
            auth_dist = json.loads(files["composer.json"])
            auth_dist.update(version="0.2.14", dist={"type": "zip", "url": archive.as_uri(),
                             "shasum": hashlib.sha1(archive.read_bytes()).hexdigest()})
            print("Committed auth ZIP reproducible", commit, flush=True)
        env["SLOYKA_SESSION_DIR"] = str(app / "storage/sessions")
        install(app, source, env, auth_dist)
        overlay = ROOT / STARTER["FIXTURES"] / "AuthTasks"
        entries = json.loads((overlay.parent / "manifest.json").read_text())["AuthTasks"]
        check(len(entries) == len(set(entries)), "Duplicate auth fixture entry")
        check(set(entries) == {p.relative_to(overlay).as_posix() for p in overlay.rglob("*") if p.is_file()},
              "Auth fixture allowlist drift")
        for entry in entries:
            src = STARTER["PACK"]["regular_file"](overlay, entry)
            dest = app / entry
            dest.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(src, dest)
        for command in (["php", "bake", "types:generate"], ["php", "bake", "types:generate", "--check"],
                        ["bun", "run", "typecheck"], ["bun", "run", "build"]):
            run(app, command, env)
        print("Auth overlay typegen without DB and independent build PASS", flush=True)
        with STARTER["disposable"]() as cluster:
            owner = STARTER["profile"](cluster, env, "framework_owner")
            runtime = STARTER["profile"](cluster, env, "framework_runtime")
            STARTER["initialize_metadata"](app, cluster, owner)
            STARTER["migration"](app, owner, "migrate", "latest")
            seed(cluster, app)
            with serve(app, runtime) as origin:
                run(browser, ["bun", "run", "scenario.mjs", origin,
                          str(app / "public/build/.vite/manifest.json")], runtime, timeout=120)
            check(STARTER["sql"](cluster, "SELECT count(*) FROM tasks WHERE owner_id='bob' AND completed;") == "0",
                  "Foreign completion persisted")
    print("M5 independent installed Vue auth consumer PASS", flush=True)


if __name__ == "__main__":
    M1["run_cli"](main)
