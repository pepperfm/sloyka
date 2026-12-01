#!/usr/bin/env python3
"""Exercise the actual installer binary against a disposable local dist registry."""
import json
import os
import re
from pathlib import Path
import runpy
import socket
import signal
import subprocess
import tempfile
import time
import urllib.request
import urllib.error
import zipfile

ROOT = Path(__file__).resolve().parents[1]
M1 = runpy.run_path(str(ROOT / "tooling/verify-m1.py"))
DIST = runpy.run_path(str(ROOT / "tooling/verify-sloyka-dist.py"))
DB = runpy.run_path(str(ROOT / "tooling/tasks-db.py"))
ST = runpy.run_path(str(ROOT / "tooling/installed-starter.py"))
CONSOLE_VERSION = "0.2.12"
INSTALLER_VERSION = "0.2.12"


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def run(args, cwd, env, expected=0, timeout=120):
    # The installer can own a separate dependency-install group. Let it unwind
    # its SIGTERM handler before escalating; a regular file cannot hold a pipe open.
    with tempfile.TemporaryFile() as output:
        with M1["owned_group"](args, cwd=cwd, env=env, stdin=subprocess.DEVNULL,
                               stdout=output, stderr=subprocess.STDOUT, cleanup_grace=10) as process:
            process.wait(timeout=timeout)
        output.seek(0)
        text = output.read().decode(errors="replace")
    if process.returncode != expected:
        # Only disposable fixture output; no DB commands are printed here.
        print(text[-2500:], flush=True)
        raise RuntimeError(f"{Path(args[0]).name} exit {process.returncode}, expected {expected}")
    return text


def verify_app_graph(lock, expected, preset):
    desired = {n: v for section in ("runtime", "dev")
               for n, v in expected[section].items()}
    desired["pepperfm/sloyka-console"] = CONSOLE_VERSION
    resolved = DIST["graph"](lock, "packages")
    require(not lock["packages-dev"], "Functional dependencies must be in require")
    require(all(resolved.get(n) == v for n, v in desired.items()), "M4 package versions differ")
    allowed = {"symfony/console", "symfony/string", "symfony/service-contracts",
               "symfony/polyfill-mbstring", "symfony/polyfill-intl-grapheme",
               "symfony/polyfill-intl-normalizer", "symfony/polyfill-ctype",
               "symfony/deprecation-contracts", "psr/container", "symfony/polyfill-php85"}
    require(set(resolved) - set(desired) <= allowed and "symfony/console" in resolved,
            "Unexpected console dependency")
    require(("pepperfm/sloyka-types" in resolved) == (preset == "vue"), "Types leaked or missing")
    require(("doctrine/migrations" in resolved) == (preset == "vue"), "Migrations leaked or missing")


def add_console(path, index, commit, license):
    files = DIST["DIST"]["module_files"](ROOT, commit, "console")
    files["LICENSE"] = license.read_bytes()
    console_manifest = json.loads(files["composer.json"])
    console_manifest["version"] = CONSOLE_VERSION
    console_zip = path / "console.zip"
    DIST["DIST"]["write_zip"](console_zip, files)
    console_manifest["dist"] = {"type":"zip","url":console_zip.as_uri()}
    index["packages"][console_manifest["name"]] = {CONSOLE_VERSION:console_manifest}


def registry(work):
    commit = DIST["DIST"]["snapshot"](ROOT)
    fixtures = work / "fixtures"
    DIST["extract_fixtures"](ROOT, commit, fixtures,
                             ["composer.lock", DIST["GRAPH"], *DIST["PROFILES"].values(), "sloyka-installer", "packages/sloyka-console", "LICENSE", ST["FIXTURES"]])
    path = DIST["prepare_registry"](work, commit, fixtures)
    index = json.loads((path / "packages.json").read_text())
    source = fixtures / "sloyka-installer"
    manifest = json.loads((source / "composer.json").read_text())
    archive = path / "installer.zip"
    # Verify the same explicit allowlist used by the installer, not a recursive working-tree copy.
    packer = runpy.run_path(str(ROOT / "tooling/sloyka-installer-dist.py"))
    paths = packer["build"](source, archive)
    with zipfile.ZipFile(archive) as z:
        require(sorted(z.namelist()) == paths, "Installer archive differs from distribution manifest")
    add_console(path, index, commit, fixtures / "LICENSE")
    manifest["version"] = INSTALLER_VERSION
    manifest["dist"] = {"type": "zip", "url": archive.as_uri()}
    index["packages"][manifest["name"]] = {INSTALLER_VERSION: manifest}
    lock = json.loads((source / "composer.lock").read_text())
    for item in lock["packages"]:
        index["packages"].setdefault(item["name"], {})[item["version"]] = item
    (path / "packages.json").write_text(json.dumps(index))
    return path


def http(app, env, path, check):
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    command = ST["server_command"](app, "php", port)
    with M1["owned_group"](command, cwd=app, env=env, stdout=subprocess.DEVNULL,
                           stderr=subprocess.DEVNULL) as proc:
        deadline = time.monotonic() + 10
        while time.monotonic() < deadline:
            try:
                with urllib.request.urlopen(f"http://127.0.0.1:{port}{path}", timeout=1) as response:
                    require(response.status == 200 and check(response.read()), "Unexpected starter response")
                break
            except (ConnectionError, urllib.error.URLError) as err:
                if isinstance(err, urllib.error.HTTPError):
                    raise RuntimeError(f"Starter HTTP status {err.code}") from None
                if proc.poll() is not None:
                    raise RuntimeError("Starter server exited")
                time.sleep(.1)
        else:
            raise RuntimeError("Starter server did not start")
        try:
            urllib.request.urlopen(f"http://127.0.0.1:{port}/missing-review-route", timeout=2)
        except urllib.error.HTTPError as error:
            require(error.code == 404, "Missing route is not 404")
        else:
            raise RuntimeError("Missing route was accepted")
        try:
            urllib.request.urlopen(urllib.request.Request(f"http://127.0.0.1:{port}/", method="POST"), timeout=2)
        except urllib.error.HTTPError as error:
            require(error.code == 405 and "GET" in (error.headers.get("Allow") or ""), "Wrong method contract")
        else:
            raise RuntimeError("POST on root was accepted")



def bake_server(app, env, vue, *, welcome=False, on_ready=None, composer_script=False, debug=False):
    """Test the actual CLI, from outside the application, with owned process cleanup."""
    with socket.socket() as php, socket.socket() as vite:
        php.bind(("127.0.0.1", 0))
        vite.bind(("127.0.0.1", 0))
        ports = [vite.getsockname()[1], php.getsockname()[1]] if vue else [php.getsockname()[1]]
    command = ["php", str(app / "bake"), "dev", "--port=" + str(ports[-1]),
               "--vite-port=" + str(ports[0])] if vue else [
        "php", str(app / "bake"), "serve", "--port=" + str(ports[0])]
    if composer_script:
        require(not vue, "Expected HTTP composer script probe")
        command = ["composer", "--working-dir=" + str(app), "run-script", "serve", "--", "--port=" + str(ports[0])]
    if debug:
        command.append("--debug")
    clean = {k:v for k,v in env.items() if k not in ("TASKS_VITE_ORIGIN", "SLOYKA_VITE_ORIGIN")}
    def ready(url):
        try:
            with urllib.request.urlopen(url, timeout=1) as response:
                return response.read()
        except (OSError, urllib.error.URLError):
            return None
    with M1["owned_group"](command, cwd=app.parent, env=clean,
                           stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                           stdin=subprocess.DEVNULL) as proc:
        until = time.monotonic() + 30
        while time.monotonic() < until:
            require(proc.poll() is None, "Bake exited before readiness")
            origin = "http://127.0.0.1:" + str(ports[-1])
            body = ready(origin + ("/tasks" if vue and not welcome else "/"))
            vite = ready("http://127.0.0.1:" + str(ports[0]) + "/build/@vite/client") if vue else b""
            if body is not None and vite is not None:
                if vue:
                    page_ok = b'"component":"Welcome"' in body if welcome else inertia_page(body)
                    require(page_ok and ("127.0.0.1:" + str(ports[0])).encode() in body, "Bake dev did not select Vite")
                else:
                    require(json.loads(body)["app"] == "Sloyka", "Bake serve response differs")
                break
            time.sleep(.1)
        else:
            raise RuntimeError("Bake failed to reach readiness")
        if on_ready is not None:
            on_ready(origin)
        os.killpg(proc.pid, signal.SIGINT)
        proc.wait(timeout=10)
        require(proc.returncode in (0, 130, -signal.SIGINT), "Unexpected Bake shutdown code")
        for port in ports:
            with socket.socket() as sock:
                sock.settimeout(.3)
                require(sock.connect_ex(("127.0.0.1", port)) != 0, "Bake left a listener")
        print(("Vue bake dev" if vue else "HTTP composer serve" if composer_script else "HTTP bake serve") + " readiness and Ctrl+C PASS", flush=True)


def inertia_page(body):
    match = re.search(rb'<script type="application/json" data-page="app">(.*?)</script>', body, re.S)
    if not match:
        return False
    data = json.loads(match.group(1))
    return data["component"] == "Tasks/Index" and data["props"]["tasks"] == [] and bool(data["props"]["csrf"])


def main():
    with tempfile.TemporaryDirectory(prefix="sloyka-installer-") as directory:
        work = Path(directory).resolve()
        repo = registry(work)
        env = runpy.run_path(str(ROOT / "tooling/sloyka-composer-env.py"))["isolated_composer"](ROOT, work / "home")
        config = Path(env["COMPOSER_HOME"]) / "config.json"
        data = json.loads(config.read_text())
        data["repositories"] = [{"type": "composer", "url": repo.as_uri()}, {"packagist.org": False}]
        config.write_text(json.dumps(data))
        run(["composer", "global", "require", "pepperfm/sloyka-installer:" + INSTALLER_VERSION,
             "--no-plugins", "--no-scripts", "--no-interaction", "--no-audit"], work, env)
        binary = Path(env["COMPOSER_HOME"]) / "vendor/bin/sloyka"
        require(binary.is_file(), "Missing Composer proxy")
        run([str(binary), "--version"], work, env)
        run([str(binary), "new", "--no-interaction"], work, env, 2)
        run([str(binary), "new", "Bad!", "--preset=http", "--yes", "--no-interaction"], work, env, 2)
        occupied = work / "occupied"
        occupied.mkdir()
        (occupied / "keep").write_text("unchanged")
        run([str(binary), "new", "occupied", "--preset=http", "--yes", "--no-install"], work, env, 1)
        require((occupied / "keep").read_text() == "unchanged", "Existing directory modified")
        print("Isolated global Composer binary and invalid/existing target PASS", flush=True)
        link = work / "linked"
        link.symlink_to(work / "absent")
        run([str(binary), "new", "linked", "--preset=http", "--yes", "--no-install"], work, env, 1)
        require(link.is_symlink() and not (work / "absent").exists(), "Destination symlink followed")
        parent = work / "projects space тест"
        parent.mkdir()
        run([str(binary), "new", "copy-only", "--preset=vue", "--yes", "--no-install", "--database=skip"], parent, env)
        copy = parent / "copy-only"
        require(not (copy / "vendor").exists() and not (copy / "node_modules").exists()
                and not (copy / "config/database.local.php").exists() and (copy / "config/database.local.example.php").is_file(), "No-install/skip violated")
        print("Dangling symlink, Unicode/space parent, no-install and DB skip PASS", flush=True)
        # User-level settings must not redirect installs or git initialization.
        external = work / "outside"
        external.mkdir()
        (external / "composer.json").write_text('{"name":"fixture/outside","require":{}}')
        original = (external / "composer.json").read_bytes()
        outside_git = external / "outside.git"
        run(["git", "init", "--bare", str(outside_git)], work, env)
        git_before = (outside_git / "config").read_bytes()
        data = json.loads(config.read_text())
        data.setdefault("config", {}).update({
            "vendor-dir": str(external / "global-vendor"),
            "bin-dir": str(external / "global-bin"),
        })
        config.write_text(json.dumps(data))
        hostile = {**env, "COMPOSER": str(external / "composer.json"),
                   "COMPOSER_VENDOR_DIR": str(external / "env-vendor"),
                   "COMPOSER_BIN_DIR": str(external / "env-bin"),
                   "GIT_DIR": str(outside_git), "GIT_WORK_TREE": str(external)}
        for preset in ("http", "vue"):
            name = "demo-" + preset
            args = [str(binary), "new", name, "--preset=" + preset, "--yes", "--no-interaction", "--git"]
            run(args, work, hostile, timeout=240)
            app = work / name
            ST["verify_clean"](app, preset)
            manifest = json.loads((app / "composer.json").read_text())
            require("repositories" not in manifest and (app / ".git").is_dir()
                    and not (app / ".sloyka-incomplete").exists(), "Project publication incorrect")
            require(not (app / "vendor/pepperfm/sloyka-core").is_symlink(), "Symlinked framework")
            require((app / "vendor/autoload.php").is_file() and (app / "composer.lock").is_file(), "Local Composer install/lock missing")
            lock = json.loads((app / "composer.lock").read_text())
            source = DIST["PROFILES"]["tasks" if preset == "vue" else "http"]
            expected = json.loads((work / "fixtures" / DIST["GRAPH"]).read_text())["locks"][source + "/composer.lock"]
            verify_app_graph(lock, expected, preset)
            require((external / "composer.json").read_bytes() == original
                    and (outside_git / "config").read_bytes() == git_before
                    and not any((external / name).exists() for name in
                                ("composer.lock", "global-vendor", "global-bin", "env-vendor", "env-bin")),
                    "External Composer/Git path modified")
            require(not any(work.glob(".sloyka-*")), "Unexpected successful staging residue")
            no_dev_env = {**env, "COMPOSER_VENDOR_DIR": str(app / "vendor"),
                          "COMPOSER_BIN_DIR": str(app / "vendor/bin")}
            run(["composer", "install", "--no-dev", "--no-interaction", "--no-plugins", "--no-scripts"], app, no_dev_env)
            version = run(["php", str(app / "bake"), "--version"], work, env)
            require(CONSOLE_VERSION in version, "Incorrect Bake package version")
            commands = run(["php", str(app / "bake"), "list", "--raw"], work, env)
            require("serve" in commands and "dev" in commands, "Bake commands missing")
            require(("types:generate" in commands) == (preset == "vue"), "Wrong preset commands")
            require("ai:install" in commands and "ai:update" in commands, "AI skill commands missing")
            run(["php", "bake", "ai:install"], app, env)
            skills = app / ".agents/skills"
            expected_skills = {"sloyka-development", "sloyka-testing", "sloyka-http", "sloyka-routing", "sloyka-console"}
            if preset == "vue":
                expected_skills.update({"sloyka-inertia", "sloyka-session", "sloyka-database", "sloyka-contracts"})
            require({p.parent.name for p in skills.glob("*/SKILL.md")} == expected_skills, "Wrong installed skills for preset")
            preserved = skills / "sloyka-development/SKILL.md"
            preserved.write_text("User customizations")
            run(["php", "bake", "ai:update"], app, env)
            require(preserved.read_text() == "User customizations", "User skill overwritten")
            print(preset, "installed versioned AI skills and preserved user changes PASS", flush=True)
            if preset == "http":
                require(not (app / "node_modules").exists() and not (app / "vendor/doctrine/dbal").exists(), "HTTP dependency leak")
                http(app, env, "/", lambda body: json.loads(body)["app"] == "Sloyka")
                bake_server(app, env, False)
                bake_server(app, env, False, composer_script=True)
            else:
                require((app / "public/build/.vite/manifest.json").is_file(), "Missing built frontend")
                run(["php", "bake", "types:generate", "--check"], app, env)
                require((app / "config/database.local.php").is_file(), "Local configuration absent")
                # A freshly generated starter must be reachable before configuring a database.
                clean = {k:v for k,v in env.items() if not k.startswith(("TASKS_DB_", "SLOYKA_DB_"))}
                http(app, clean, "/", lambda body: b'"component":"Welcome"' in body)
                bake_server(app, clean, True, welcome=True)
                ST["verify_empty_migrations"](app, clean)
                print("Fresh Vue welcome page without database PASS", flush=True)
                # Independent consumer, never mutate the untouched starter for Tasks verification.
                run([str(binary), "new", "tasks-fixture", "--preset=vue", "--yes", "--no-interaction", "--git"],
                    work, hostile, timeout=240)
                app = work / "tasks-fixture"
                ST["verify_clean"](app, "vue")
                ST["apply_overlay"](app, work / "fixtures", "Tasks", env)
                with ST["installed_tasks_database"](env, app) as (_, db_env):
                    DB["verify_tasks_target"](app, db_env, ROOT / "tests/Fixtures/Database/owned-tasks.php")
                    http(app, db_env, "/tasks", inertia_page)
                    run(["php", str(app / "bake"), "types:generate", "--check"], work, env)
                    bake_server(app, db_env, True)
                    # Fill the isolated local runtime profile without emitting credentials.
                    mapping = {"name":"NAME", "user":"USER", "password":"PASSWORD", "port":"PORT",
                               "host":"HOST", "socket":"SOCKET"}
                    prefix = DB["profile_prefix"](app)
                    values = {key: db_env.get(prefix + suffix) for key, suffix in mapping.items()}
                    code = "return " + subprocess.check_output(
                        ["php", "-r", "echo var_export(json_decode(stream_get_contents(STDIN), true), true);"],
                        input=json.dumps(values), text=True) + ";"
                    local = app / "config/database.local.php"
                    local.write_text("<?php\n" + code + "\n")
                    local.chmod(0o600)
                    clean = {k:v for k,v in db_env.items() if not k.startswith(("TASKS_DB_", "SLOYKA_DB_"))}
                    http(app, clean, "/tasks", inertia_page)
                    # Partial explicit env must never merge with local runtime credentials.
                    partial = {**clean, prefix + "NAME": values["name"]}
                    result = subprocess.run(["php", "-r",
                        "require 'vendor/autoload.php'; try {(require 'config/database.php')(); exit(3);} catch (InvalidArgumentException $e) {exit(0);}"],
                        cwd=app, env=partial, capture_output=True, timeout=15)
                    require(result.returncode == 0, "Partial environment mixed with local config")
                    # The runtime profile is valid, but the migration CLI must
                    # reject absent or partial explicit env before touching it.
                    for migration_env in (clean, partial):
                        out = run(["php", "bake", "migrate:status", "--no-interaction"],
                                  app, migration_env, 2)
                        require("Invalid database configuration:" in out, "Migration did not reject missing explicit profile")
                    # An executable local file must not even be evaluated by migrations.
                    original_local = local.read_bytes()
                    try:
                        local.write_text("<?php throw new RuntimeException('Unexpected local config evaluation');")
                        out = run(["php", "bake", "migrate:status", "--no-interaction"],
                                  app, clean, 2)
                        require("Migrations require an explicit database environment profile." in out,
                                "Migration CLI evaluated local configuration")
                    finally:
                        local.write_bytes(original_local)
                    print("Migration CLI rejects absent/partial explicit environment PASS", flush=True)
                    require(subprocess.run(["git", "check-ignore", "config/database.local.php"], cwd=app,
                        env=clean, capture_output=True).returncode == 0, "Local credentials file not ignored")
                    print("Local database config, explicit profile isolation and gitignore PASS", flush=True)
            print(preset + " actual installer, build and HTTP 200/404 PASS", flush=True)
        print("External Composer/Git overrides ignored; exact local dependency graphs PASS", flush=True)
        for executable, preset in (("composer", "http"), ("bun", "vue")):
            fake = work / ("fake-" + executable)
            fake.mkdir()
            command = fake / executable
            command.write_text("#!/bin/sh\nexit 17\n")
            command.chmod(0o700)
            failed = "failure-" + executable
            failure_env = {**env, "PATH": str(fake) + os.pathsep + env["PATH"]}
            out = run([str(binary), "new", failed, "--preset=" + preset, "--yes", "--no-interaction"],
                      work, failure_env, 1)
            stages = list(work.glob(".sloyka-" + failed + "-*"))
            require(not (work / failed).exists() and len(stages) == 1
                    and (stages[0] / ".sloyka-incomplete").is_file()
                    and "exit 17" in out, "Failed install did not preserve incomplete staging")
            print(executable + " failure preserves staging and destination PASS", flush=True)
        shared = work / "shared"
        shared.mkdir()
        shared.chmod(0o777)
        run([str(binary), "new", "unsafe", "--preset=http", "--yes", "--no-install"], shared, env, 1)
        require(not (shared / "unsafe").exists(), "Shared writable parent accepted")
        shared.chmod(0o700)

        race_bin = work / "race-bin"
        race_bin.mkdir()
        (race_bin / "composer").write_text("#!/bin/sh\nmkdir ../race-target && printf keep > ../race-target/keep\n")
        (race_bin / "composer").chmod(0o700)
        race_env = {**env, "PATH": str(race_bin) + os.pathsep + env["PATH"]}
        run([str(binary), "new", "race-target", "--preset=http", "--yes", "--no-interaction"],
            work, race_env, 1)
        require(list((work / "race-target").iterdir()) == [work / "race-target/keep"]
                and (work / "race-target/keep").read_text() == "keep",
                "Concurrent destination overwritten")
        print("Shared parent rejected and concurrent target preserved PASS", flush=True)

        cli = runpy.run_path(str(ROOT / "research/spikes/m4-1/verify-cli.py"))
        # The frozen PTY helper already has bounded cleanup. Defer external
        # cancellation through the fork/handle-acquisition window and its cleanup.
        def terminal(*args, **kwargs):
            with M1["defer_cancellation"]():
                return cli["terminal"](*args, **kwargs)
        out = terminal(work, env, ["new", "--no-install", "--git", "--database=skip"],
                       [(b"Project name", b"rich-app\r"), (b"Choose a preset", b"\x1b[B"),
                        (b"Choose a preset", b"\r"), (b"Create project", b"\r")],
                       program=str(binary), columns=60)
        require(b"Created rich-app." in out and (work / "rich-app/.git").is_dir()
                and (work / "rich-app/package.json").is_file()
                and not (work / "rich-app/vendor").exists()
                and b"Deprecated:" not in out and b"ReflectionMethod::invoke" not in out,
                "PHP 8.6 rich TUI arrow selection failed")
        out = terminal(work, env, ["new", "--no-install"],
                       [(b"Project name", b"fallback-app\n"), (b"Choose a preset", b"vue\n"),
                        (b"Initialize Git", b"no\n"), (b"Database setup", b"configure\n"),
                        (b"Create project", b"yes\n")], program=str(binary), term="dumb")
        require(b"Created fallback-app." in out and not (work / "fallback-app/.git").exists()
                and (work / "fallback-app/config/database.local.php").is_file(), "Actual fallback failed")
        for term in ("xterm-256color", "dumb"):
            out = terminal(work, env, ["new"], [(b"Project name", b"\x03")],
                           expected=130, term=term, program=str(binary))
            require(b"Cancelled" in out and b"ReflectionMethod::invoke" not in out,
                    "Actual installer prompt cancellation failed")
        print("Actual PHP 8.6 rich arrow selection, dumb fallback and Ctrl+C PASS", flush=True)

        slow = work / "slow-bin"
        slow.mkdir()
        executable = slow / "composer"
        executable.write_text("""#!/usr/bin/env php
<?php
$pid = pcntl_fork();
if ($pid < 0) { exit(9); }
if ($pid === 0) {
    pcntl_signal(SIGTERM, SIG_IGN);
    echo 'DESCENDANT ' . getmypid() . PHP_EOL;
    fflush(STDOUT);
    sleep(60);
    exit(0);
}
echo 'CHILD ' . getmypid() . PHP_EOL;
fflush(STDOUT);
pcntl_waitpid($pid, $status);
""")
        executable.chmod(0o700)
        cancel_env = {**env, "PATH": str(slow) + os.pathsep + env["PATH"]}
        for signal_name, action in [("interrupt", b"\x03"), ("terminate", "SIGTERM")]:
            name = "cancel-" + signal_name
            out = terminal(work, cancel_env,
                           ["new", name, "--preset=http", "--yes", "--no-interaction"],
                           [(rb"DESCENDANT \d+", action)], expected=130, program=str(binary))
            match = re.search(rb"CHILD (\d+)", out)
            require(match is not None, "Missing controlled child group marker")
            group = int(match.group(1))
            try:
                os.killpg(group, 0)
            except ProcessLookupError:
                pass
            else:
                raise RuntimeError("Installer process group still alive")
            stages = list(work.glob(".sloyka-" + name + "-*"))
            require(not (work / name).exists() and len(stages) == 1
                    and (stages[0] / ".sloyka-incomplete").is_file(), "Cancellation lost staging")
        print("Actual installer Ctrl+C/SIGTERM during dependency install PASS", flush=True)
        print("Local registry only; no publication.", flush=True)


if __name__ == "__main__":
    M1["run_cli"](main)
