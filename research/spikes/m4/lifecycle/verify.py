from pathlib import Path
import tempfile
import shutil
import subprocess
import sys
from owned_server import owned_server, ShutdownUnconfirmed

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[3]
sys.path.insert(0, str(REPO / "research/spikes/m4"))
from cluster import disposable, clean_env

ROUTES = """<?php
use Example\\Tasks\\TaskCsrf;
use Framework\\Routing\\Router;
use Framework\\Tests\\Fixtures\\Database\\ProbeController;

return static function (Router $router): void {
    (require __DIR__ . '/task-routes.php')($router);
    $router->get('/probe/open', [ProbeController::class, 'open'])->name('probe.open');
    $router->get('/probe/fail', [ProbeController::class, 'fail'])->name('probe.fail');
    $router->get('/probe/ping', [ProbeController::class, 'ping'])->name('probe.ping');
    $router->post('/probe/csrf', [ProbeController::class, 'ping'])->name('probe.csrf')->middleware(TaskCsrf::class);
};
"""

def sapi(root, env, has_database, dbal):
    import http.client
    import socket
    import time
    import json

    (root / "vendor").mkdir(exist_ok=True)
    (root / "vendor/autoload.php").write_text("<?php\n" + "\n".join(
        "require_once " + json.dumps(str(path)) + ";"
        for path in (REPO / "vendor/autoload.php",
                     dbal / "vendor/autoload.php",
                     REPO / "research/spikes/m4/connection.php",
                     HERE / "Probe.php")))
    shutil.copy2(REPO / "examples/tasks/router.php", root / "router.php")
    shutil.copy2(HERE / "bootstrap.php", root / "bootstrap.php")
    shutil.copy2(HERE / "index.php", root / "public/index.php")
    (root / "public/build/assets/probe.js").write_text("/* probe static */")
    with socket.socket() as reservation:
        reservation.bind(("127.0.0.1", 0))
        port = reservation.getsockname()[1]
    argv = ["php", "-d", "display_errors=0", "-S", f"127.0.0.1:{port}",
            "-t", "public", "router.php"]

    def request(method, path, host="localhost"):
        conn = http.client.HTTPConnection("127.0.0.1", port, timeout=3)
        try:
            conn.request(method, path, headers={"Host": host})
            response = conn.getresponse()
            return response.status, response.read()
        finally:
            conn.close()

    with owned_server(argv, cwd=root, env=env) as server:
        deadline = time.monotonic() + 10
        while True:
            if server.poll() is not None:
                raise RuntimeError("Owned SAPI exited")
            try:
                status, body = request("GET", "/build/assets/probe.js")
                break
            except OSError:
                if time.monotonic() > deadline:
                    raise RuntimeError("Owned SAPI readiness timeout")
                time.sleep(.1)
        if (status, body) != (200, b"/* probe static */"):
            raise RuntimeError(f"Static asset contract failed: {status}")
        if request("GET", "/build/assets/probe.js", "invalid.example")[0] != 400:
            raise RuntimeError("Static host fallback failed")
        if request("POST", "/probe/csrf") != (403, b"Forbidden"):
            raise RuntimeError("SAPI CSRF contract failed")
        if has_database:
            if request("GET", "/probe/open") != (200, b"open"):
                raise RuntimeError("SAPI success contract failed")
            if request("GET", "/probe/fail") != (500, b"Internal Server Error"):
                raise RuntimeError("SAPI failure contract failed")
        elif request("GET", "/probe/ping") != (500, b"Internal Server Error"):
            raise RuntimeError("Missing DB config must fail safely")
        print(f"SAPI static / host fallback / CSRF / {'DB success + failure' if has_database else 'no DB credentials'}: PASS")


root = Path(tempfile.mkdtemp(prefix="m4-lifecycle-"))
retain = False
try:
    source = REPO / "examples/tasks"
    dbal = root / "dbal"
    dbal.mkdir()
    for name in ("composer.json", "composer.lock"):
        shutil.copy2(REPO / "research/spikes/m4/dbal" / name, dbal / name)
    install = subprocess.run(["composer", "install", "--no-dev", "--no-interaction", "--no-progress"], cwd=dbal, env=clean_env(), capture_output=True, timeout=90)
    if install.returncode:
        raise RuntimeError("Lifecycle DBAL fixture install failed")
    print("lifecycle isolated DBAL install: PASS")
    cold, http, types = (root / n for n in ("cold", "http", "types"))
    for d in (cold, http, types):
        (d / "public/build/assets").mkdir(parents=True)
        (d / "storage/sessions").mkdir(parents=True)
        shutil.copy2(source / "routes.php", d / "routes.php")
        shutil.copy2(source / "pages.php", d / "pages.php")
    shutil.copy2(http / "routes.php", http / "task-routes.php")
    (http / "routes.php").write_text(ROUTES)
    cold_result = subprocess.run(["php", "-d", "display_errors=0", str(HERE / "verify.php"), str(cold), str(http), str(types), str(dbal / "vendor/autoload.php"), "--cold-only"], env=clean_env(), capture_output=True, text=True, timeout=60)
    if cold_result.returncode:
        raise RuntimeError("Cold declaration without DB credentials failed")
    print("cold declarations without credentials/manifest: PASS")
    sapi(http, clean_env(), False, dbal)
    with disposable() as cluster:
        cluster.sql("CREATE TABLE lifecycle_probe (id bigint PRIMARY KEY);", "framework", "framework_owner")
        env = cluster.probe_env("framework", "framework_runtime")
        other = cluster.probe_env("laravel", "laravel_runtime")
        env.update({k.replace("M4_DB_", "M4_OTHER_"):v for k,v in other.items() if k.startswith("M4_DB_")})
        result = subprocess.run(["php", "-d", "display_errors=0", str(HERE / "verify.php"), str(cold), str(http), str(types), str(dbal / "vendor/autoload.php")], env=env, capture_output=True, text=True, timeout=60)
        # Never print raw output if the configured secret is present.
        if any(e["M4_DB_PASSWORD"] in result.stdout + result.stderr for e in (env, other)):
            raise RuntimeError("Credential leak")
        print(result.stdout, end="")
        print(result.stderr, end="")
        if result.returncode:
            raise RuntimeError(f"Lifecycle probe failed: {result.returncode}")

        sapi(http, env, True, dbal)
        if cluster.sql("SELECT count(*) FROM lifecycle_probe;", "framework", "framework_runtime").stdout.strip() != "0":
            raise RuntimeError("SAPI rollback failed")
        print("SAPI rollback verified in PostgreSQL: PASS")

except ShutdownUnconfirmed:
    retain = True
    raise RuntimeError(f"SAPI shutdown unconfirmed; retained owned directory: {root}") from None
finally:
    if not retain:
        shutil.rmtree(root)
