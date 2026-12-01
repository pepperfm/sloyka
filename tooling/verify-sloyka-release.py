#!/usr/bin/env python3
"""Strict local acceptance of committed Sloyka dist artifacts; no publication."""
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
import urllib.request
import zipfile

ROOT = Path(__file__).resolve().parents[1]
V = runpy.run_path(str(ROOT / "tooling/verify-sloyka-installer.py"))
M1 = V["M1"]
D = V["DIST"]
DB = V["DB"]
ST = V["ST"]
PACK = runpy.run_path(str(ROOT / "tooling/sloyka-installer-dist.py"))
require = V["require"]
run = V["run"]


def registry(work, commit):
    fixtures = work / "fixtures"
    D["extract_fixtures"](ROOT, commit, fixtures,
        ["composer.lock", D["GRAPH"], *D["PROFILES"].values(), "sloyka-installer", "packages/sloyka-console", "LICENSE", ST["FIXTURES"]])
    path = D["prepare_registry"](work, commit, fixtures)
    index = json.loads((path / "packages.json").read_text())
    source = fixtures / "sloyka-installer"
    manifest = json.loads((source / "composer.json").read_text())
    archive = path / "installer.zip"
    entries = PACK["build"](source, archive)
    second = work / "repeat-installer.zip"
    PACK["build"](source, second)
    require(archive.read_bytes() == second.read_bytes(), "Installer ZIP not reproducible")
    with zipfile.ZipFile(archive) as z:
        require(sorted(z.namelist()) == entries, "Installer dist allowlist drift")
    digest = hashlib.sha256(archive.read_bytes()).hexdigest()
    manifest.update(version=V["INSTALLER_VERSION"], dist={"type": "zip", "url": archive.as_uri(),
        "shasum": hashlib.sha1(archive.read_bytes()).hexdigest()})
    V["add_console"](path, index, commit, fixtures / "LICENSE")
    index["packages"][manifest["name"]] = {V["INSTALLER_VERSION"]: manifest}
    for item in json.loads((source / "composer.lock").read_text())["packages"]:
        index["packages"].setdefault(item["name"], {})[item["version"]] = item
    (path / "packages.json").write_text(json.dumps(index))
    print("Committed installer snapshot", commit, "SHA256", digest, flush=True)
    return path, fixtures


@contextmanager
def serve(app, env, php, *, path="/"):
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    origin = f"http://127.0.0.1:{port}"
    with M1["owned_group"](ST["server_command"](app, php, port),
                           cwd=app, env=env, stdout=subprocess.DEVNULL,
                           stderr=subprocess.DEVNULL) as proc:
        until = time.monotonic() + 10
        while time.monotonic() < until:
            if proc.poll() is not None:
                raise RuntimeError("Owned PHP server exited")
            try:
                with urllib.request.urlopen(origin + path, timeout=1) as response:
                    require(response.status == 200, "Unexpected starter HTTP status")
                break
            except ConnectionError:
                time.sleep(.1)
            except urllib.error.URLError as error:
                if isinstance(error, urllib.error.HTTPError):
                    raise RuntimeError(f"Starter status {error.code}") from None
                time.sleep(.1)
        else:
            raise RuntimeError("Starter did not start")
        yield origin



def verify_diagnostics(app, preset, env, php):
    routes = app / "routes/web.php"
    original = routes.read_text()
    vite = app / "vite.config.ts"
    vite_original = vite.read_text() if preset == "vue" else None
    db = app / "config/database.php"
    db_original = db.read_bytes() if preset == "vue" else None
    insertion = r"""
    $router->get('/diagnostic-error', static fn (): never => throw new \RuntimeException('MESSAGE_PRIVATE_CANARY <script>bad</script>'))->name('diagnostic.error');
    $router->get('/diagnostic-input', static fn (): never => throw new \Sloyka\Http\Errors\InputError('INPUT_PRIVATE_CANARY'))->name('diagnostic.input');
"""
    if preset == "vue":
        insertion += r"""
    $router->get('/diagnostic-renderer', static fn (): \Sloyka\Frontend\Pages\PageResult => \Sloyka\Frontend\Page::render('MissingDiagnosticPage'))->name('diagnostic.renderer');
    $router->get('/diagnostic-db', static fn (\Doctrine\DBAL\Connection $db): never => throw new \LogicException('UNREACHABLE_DB_CANARY'))->name('diagnostic.db');
"""
    source = original.replace("return static function (Router $router): void {",
        "if (($_SERVER['REQUEST_URI'] ?? '') === '/diagnostic-bootstrap') { throw new \\RuntimeException('BOOTSTRAP_PRIVATE_CANARY'); }\nreturn static function (Router $router): void {")
    require(source != original and source.rstrip().endswith("};"), "Unexpected diagnostic fixture routes")
    routes.write_text(source.rstrip()[:-2] + insertion + "};\n")
    clean = {k:v for k,v in env.items() if k != "SLOYKA_APP_DEBUG"}
    def request(origin, path, status, *, debug=False, method="GET", proxy=False):
        headers = {"Accept":"application/json","X-Inertia":"true","Cookie":"private=COOKIE_PRIVATE_CANARY",
                   "Authorization":"Bearer AUTH_PRIVATE_CANARY"}
        if proxy:
            headers["X-Forwarded-For"] = "127.0.0.1"
        try:
            urllib.request.urlopen(urllib.request.Request(origin + path, headers=headers, method=method), timeout=5)
        except urllib.error.HTTPError as error:
            body = error.read().decode()
            require(error.code == status, "Unexpected diagnostic HTTP status")
            require("PRIVATE_CANARY" not in body and str(app) not in body and "<script>" not in body,
                    "Diagnostic disclosed private data")
            require(not error.headers.get("X-Inertia"), "Error emitted Inertia")
            if status == 500:
                require(not error.headers.get("Set-Cookie"), "Server error emitted session cookie")
            if method == "HEAD":
                require(body == "", "HEAD emitted diagnostic body")
            elif debug:
                require("Local diagnostics" in body and "Exception" in body and len(body.encode()) <= 8192,
                        "Missing local diagnostic")
            else:
                require(body == {400:"Bad Request",500:"Internal Server Error"}[status], "Expected neutral error")
            if debug:
                require("no-store" in error.headers.get("Cache-Control", "") and
                        error.headers.get("Content-Type","").startswith("text/html"), "Diagnostic headers invalid")
        else:
            raise RuntimeError("Expected HTTP diagnostic failure")

    def matrix(origin, debug):
        for path in ["/diagnostic-error", "/diagnostic-bootstrap"] + (
                ["/diagnostic-renderer", "/diagnostic-db"] if preset == "vue" else []):
            request(origin, path, 500, debug=debug)
        request(origin, "/diagnostic-error", 500, proxy=True)
        request(origin, "/diagnostic-error", 500, debug=debug, method="HEAD")
        request(origin, "/diagnostic-input", 400)

    try:
        if vite_original is not None:
            # Vite must not inherit the actual application debug flag.
            vite.write_text("if (process.env.SLOYKA_APP_DEBUG !== undefined) throw new Error('Unexpected app debug env')\n" + vite_original)
        if db_original is not None:
            db.write_text("<?php throw new LogicException('DATABASE_PRIVATE_CANARY');\n")
        with serve(app, clean, php) as origin:
            matrix(origin, False)
        with serve(app, dict(clean, SLOYKA_APP_DEBUG="1"), php) as origin:
            matrix(origin, True)
        V["bake_server"](app, clean, preset == "vue", welcome=preset == "vue",
                         on_ready=lambda origin: matrix(origin, False))
        V["bake_server"](app, dict(clean, SLOYKA_APP_DEBUG="0"), preset == "vue", welcome=preset == "vue",
                         on_ready=lambda origin: matrix(origin, True), debug=True)
        V["bake_server"](app, dict(clean, SLOYKA_APP_DEBUG="1"), preset == "vue", welcome=preset == "vue",
                         on_ready=lambda origin: matrix(origin, True))
        invalid = subprocess.run([php, "bake", "serve", "--debug"], cwd=app,
                                 env=dict(clean, SLOYKA_APP_DEBUG="invalid"), capture_output=True, timeout=10)
        require(invalid.returncode != 0, "Invalid debug env accepted by Bake")
    finally:
        routes.write_text(original)
        if vite_original is not None:
            vite.write_text(vite_original)
        if db_original is not None:
            db.write_bytes(db_original)
    print(preset + " installed diagnostics: direct SAPI/default, explicit config, Bake opt-in, proxy/HEAD/Inertia, no secrets PASS", flush=True)


def audit(app, env, composer):
    # Resolve advisory data from public Packagist, never the offline fixture registry.
    # This is upstream package auditing only: the experimental Sloyka names
    # are not yet published or covered by an advisory index.
    with tempfile.TemporaryDirectory(prefix="sloyka-audit-") as directory:
        home = Path(directory)
        (home / "config.json").write_text(json.dumps({"config":{"allow-plugins":False}}))
        online = {k:v for k,v in env.items() if not k.startswith("COMPOSER")}
        online["COMPOSER_HOME"] = str(home)
        output = run([composer, "audit", "--locked", "--format=json", "--no-interaction", "--no-cache"], app, online, timeout=60)
        data = json.loads(output)
        require(not data.get("advisories") and not data.get("abandoned"), "Composer audit findings")
    print("Public upstream Composer audit PASS", app.name, flush=True)


def no_dev(app, env, composer, lock):
    shutil.rmtree(app / "vendor")
    run([composer, "install", "--no-dev", "--no-interaction", "--no-plugins", "--no-scripts", "--prefer-dist"], app, env)
    installed = json.loads((app / "vendor/composer/installed.json").read_text())["packages"]
    actual = {p["name"]:p["version"] for p in installed}
    require(actual == D["graph"](lock, "packages"), "No-dev graph differs")
    for package in installed:
        if package["name"].startswith("pepperfm/sloyka-"):
            require(package.get("dist", {}).get("type") == "zip", "Framework not installed from ZIP")
    require("pepperfm/sloyka-console" in actual and "laravel/prompts" not in actual, "Console missing or installer leaked into runtime")
    run(["php", "bake", "list", "--raw"], app, env)
    return actual


def main():
    commit = D["DIST"]["snapshot"](ROOT)
    with tempfile.TemporaryDirectory(prefix="sloyka-strict-") as directory:
        work = Path(directory).resolve()
        repo, fixtures = registry(work, commit)
        env = runpy.run_path(str(ROOT / "tooling/sloyka-composer-env.py"))["isolated_composer"](ROOT, work / "home")
        config = Path(env["COMPOSER_HOME"]) / "config.json"
        data = json.loads(config.read_text())
        data["repositories"] = [{"type":"composer", "url":repo.as_uri()}, {"packagist.org":False}]
        config.write_text(json.dumps(data))
        # Test tooling stays outside the generated project.
        browser = work / "browser"
        browser.mkdir()
        for name in ("package.json", "bun.lock"):
            shutil.copyfile(fixtures / "examples/tasks-current" / name, browser / name)
        shutil.copyfile(ROOT / "tooling/sloyka-browser.mjs", browser / "scenario.mjs")
        run(["bun","install","--frozen-lockfile"], browser, env, timeout=120)
        browser_cache = Path(os.environ.get("PLAYWRIGHT_BROWSERS_PATH", ROOT / "examples/tasks/.cache/playwright")).resolve()
        require(browser_cache.is_dir(), "Explicit Chromium cache required")
        env["PLAYWRIGHT_BROWSERS_PATH"] = str(browser_cache)
        php86 = shutil.which("php")
        require(php86 is not None, "PHP 8.6 required")
        for version, php in (("86", php86),):
            require(run([php,"-r","echo PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;"],work,env) == "8."+version[-1], "Wrong PHP version")
            local = dict(env, PATH=str(Path(php).parent)+os.pathsep+env["PATH"])
            composer = shutil.which("composer", path=local["PATH"])
            require(composer is not None, "Composer missing")
            run([composer,"global","require","pepperfm/sloyka-installer:"+V["INSTALLER_VERSION"],"--no-plugins","--no-scripts","--no-interaction","--no-audit"],work,local)
            binary = Path(local["COMPOSER_HOME"]) / "vendor/bin/sloyka"
            require(binary.is_file(),"Composer proxy missing")
            for preset in ("http","vue"):
                name = preset+"-"+version
                run([php,str(binary),"new",name,"--preset="+preset,"--yes","--no-interaction"],work,local,timeout=240)
                app=work/name
                ST["verify_clean"](app, preset)
                require("repositories" not in json.loads((app/"composer.json").read_text()),"Local repository leaked into manifest")
                lock=json.loads((app/"composer.lock").read_text())
                expected=json.loads((fixtures/D["GRAPH"]).read_text())["locks"][D["PROFILES"]["tasks" if preset=="vue" else "http"]+"/composer.lock"]
                V["verify_app_graph"](lock, expected, preset)
                audit(app, local, composer)
                if preset=="http":
                    actual=no_dev(app,local,composer,lock)
                    # Explicit binary via PATH; no DB or frontend packages.
                    V["http"](app,local,"/",lambda body:json.loads(body)["app"]=="Sloyka")
                    require("doctrine/dbal" not in actual and not (app/"node_modules").exists(),"HTTP dependency leak")
                    ST["verify_generators"](app, preset, local)
                    verify_diagnostics(app, preset, local, php)
                else:
                    run([php,"bake","types:generate","--check"],app,local)
                    run(["bun","audit"],app,{k:v for k,v in local.items() if k!="COMPOSER_DISABLE_NETWORK"},timeout=60)
                    hmr_env = {k:v for k,v in local.items() if not k.startswith(("TASKS_DB_", "SLOYKA_DB_"))
                               and k not in ("TASKS_SESSION_DIR", "SLOYKA_SESSION_DIR", "TASKS_VITE_ORIGIN", "SLOYKA_VITE_ORIGIN")}
                    V["bake_server"](app, hmr_env, True, welcome=True,
                        on_ready=lambda origin: run(["bun","run","scenario.mjs",origin,"welcome-hmr",
                            str(app/"resources/js/Pages/Welcome.vue")],browser,hmr_env,timeout=60))
                    with serve(app, hmr_env, php) as origin:
                        run(["bun","run","scenario.mjs",origin,"welcome",
                            str(app/"public/build/.vite/manifest.json")],browser,hmr_env,timeout=60)
                    print("Fresh Vue production browser, no DB PASS", flush=True)
                    ST["verify_typegen_without_database"](app, hmr_env,
                        lambda: V["http"](app, hmr_env, "/", lambda body: b"Welcome" in body))
                    verify_diagnostics(app, preset, hmr_env, php)
                    ST["verify_generators"](app, preset, hmr_env)
                    generated = app / "resources/js/Pages/Admin/Generated.vue"
                    original_generated = generated.read_bytes()
                    ST["apply_overlay"](app, fixtures, "GeneratedPage", hmr_env)
                    require(generated.read_bytes() == original_generated, "Generated page modified by registration")
                    require("const routeData = {} as const;" in (app/"resources/js/generated/routes.ts").read_text(),
                            "Literal page unexpectedly exported")
                    db_config = app / "config/database.php"
                    original_config = db_config.read_bytes()
                    try:
                        db_config.write_text("<?php throw new LogicException('Database must stay unresolved.');")
                        with serve(app, hmr_env, php) as origin:
                            run(["bun","run","scenario.mjs",origin,"generated-navigation",
                                str(app/"public/build/.vite/manifest.json")],browser,hmr_env,timeout=60)
                    finally:
                        db_config.write_bytes(original_config)
                    print("Installed make:controller + make:page explicit registration and browser navigation PASS", flush=True)
                    ST["apply_overlay"](app, fixtures, "TypedPage", hmr_env)
                    with serve(app, hmr_env, php) as origin:
                        run(["bun","run","scenario.mjs",origin,"typed-navigation",
                            str(app/"public/build/.vite/manifest.json")],browser,hmr_env,timeout=60)
                    print("Installed typed page navigation without DB PASS", flush=True)
                    # A second clean installation hosts the independent Tasks feature.
                    task_name = "tasks-fixture-" + version
                    run([php,str(binary),"new",task_name,"--preset=vue","--yes","--no-interaction"],work,local,timeout=240)
                    app = work / task_name
                    ST["verify_clean"](app, "vue")
                    lock = json.loads((app/"composer.lock").read_text())
                    V["verify_app_graph"](lock, expected, "vue")
                    ST["apply_overlay"](app, fixtures, "Tasks", local)
                    with ST["installed_tasks_database"](local, app) as (cluster, db_env):
                        DB["verify_tasks_target"](app,db_env,ROOT/"tests/Fixtures/Database/owned-tasks.php")
                        no_dev(app,local,composer,lock)
                        run([php,"bake","types:generate","--check"],app,local)
                        # Runtime clone contains only PHP and prebuilt assets.
                        runtime=work/("runtime-"+version)
                        runtime.mkdir()
                        for n in ("bootstrap","routes","vendor","public","app"):
                            src=app/n
                            if src.is_dir():
                                shutil.copytree(src,runtime/n)
                            else:
                                shutil.copy2(src,runtime/n)
                        (runtime/"config").mkdir()
                        for file in ("app.php", "frontend.php", "database.php"):
                            shutil.copy2(app/"config"/file, runtime/"config"/file)
                        (runtime/"storage").mkdir(mode=0o700)
                        (runtime/"storage/sessions").mkdir(mode=0o700)
                        clean={k:v for k,v in db_env.items() if k not in ("TASKS_VITE_ORIGIN","TASKS_SESSION_DIR","SLOYKA_VITE_ORIGIN","SLOYKA_SESSION_DIR")}
                        require(not any((runtime/n).exists() for n in ("node_modules","bin","resources","database")),"Dev artifacts leaked")
                        DB["verify_tasks_target"](runtime,clean,ROOT/"tests/Fixtures/Database/owned-tasks.php")
                        for mode in ("create","restart"):
                            with serve(runtime,clean,php,path="/tasks") as origin:
                                run(["bun","run","scenario.mjs",origin,mode,str(runtime/"public/build/.vite/manifest.json")],browser,clean,timeout=60)
                            print("PHP",version,"browser",mode,"PASS",flush=True)
                        require(cluster.sql("SELECT count(*) FROM tasks WHERE completed;", "framework", "framework_runtime").stdout.strip()=="1","Browser persistence mismatch")
                        require(cluster.sql("SELECT count(*) FROM tasks;", "framework", "framework_runtime").stdout.strip()=="1","Unexpected browser mutations")
                print("PHP",version,preset,"ZIP/no-dev/audit PASS",flush=True)
        print("Strict local installed application matrix PASS; local registry only.",flush=True)


if __name__=="__main__":
    M1["run_cli"](main)
