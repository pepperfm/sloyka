"""M1 verification: fresh consumers and dev harness in a temporary copy (POSIX)."""
from pathlib import Path
import hashlib
import http.client
import json
import os
import platform
import re
import shutil
import signal
import socket
import subprocess
import tempfile
import sys
import time

ROOT = Path(__file__).resolve().parents[1]
CORE = Path("tests/Fixtures/Distribution/core-only")
HTTP = Path("examples/minimal-http")
TASKS = Path("examples/tasks")
PACKAGES = ("core", "http", "routing", "frontend", "session")
CORE_GRAPH = {
    "pepperfm/framework-core", "php-di/php-di", "php-di/invoker",
    "psr/container", "laravel/serializable-closure",
}
HTTP_GRAPH = CORE_GRAPH | {
    "pepperfm/framework-http", "pepperfm/framework-routing",
    "symfony/http-foundation", "symfony/http-kernel", "symfony/routing",
    "symfony/event-dispatcher", "symfony/event-dispatcher-contracts",
    "symfony/deprecation-contracts", "symfony/error-handler", "symfony/var-dumper",
    "symfony/polyfill-ctype", "symfony/polyfill-deepclone",
    "symfony/polyfill-mbstring", "symfony/polyfill-php85", "psr/event-dispatcher", "psr/log",
}
TASKS_GRAPH = HTTP_GRAPH | {
    "pepperfm/framework-frontend", "pepperfm/framework-session",
    "symfony/password-hasher", "symfony/security-core", "symfony/security-csrf",
    "symfony/service-contracts", "symfony/translation-contracts", "symfony/validator",
}
EXCLUDED = shutil.ignore_patterns(
    "vendor", "node_modules", ".git", ".env", ".env.*", "auth.json",
    ".cache", ".phpstan.cache", ".phpunit.cache", ".phpunit.result.cache",
    ".DS_Store", "__pycache__", "*.tmp", "*.draft",
)


def check(condition, message):
    if not condition:
        raise AssertionError(message)


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def run(cwd, args, env, timeout=180, verbose=False):
    process = subprocess.Popen(args, cwd=cwd, env=env, stdout=subprocess.PIPE,
                               stderr=subprocess.STDOUT, text=True, start_new_session=True)
    try:
        output, _ = process.communicate(timeout=timeout)
    except BaseException:
        try:
            os.killpg(process.pid, signal.SIGKILL)
        except ProcessLookupError:
            pass
        process.communicate()
        raise
    label = "php -r (autoload probe)" if args[:2] == ["php", "-r"] else " ".join(args)
    print(f"{cwd.name} | {label} | exit {process.returncode}", flush=True)
    if verbose or process.returncode:
        print(output, end="" if output.endswith("\n") else "\n", flush=True)
    if process.returncode:
        raise subprocess.CalledProcessError(process.returncode, args, output=output)
    return output


def copy_source(destination):
    def ignore(directory, names):
        excluded = set(EXCLUDED(directory, names)) | {
            name for name in names if (Path(directory) / name).is_symlink()
        }
        if Path(directory) == ROOT / TASKS:
            excluded.add("storage")
        if Path(directory) == ROOT / TASKS / "public":
            excluded.add("build")
        return excluded

    for name in ("composer.json", "composer.lock", "phpunit.xml", "phpstan.neon", ".php-cs-fixer.dist.php"):
        source = ROOT / name
        check(not source.is_symlink(), f"Unexpected source symlink: {name}")
        shutil.copy2(source, destination / name)
    for name in ("packages", "tests", "examples/minimal-http", "examples/tasks"):
        shutil.copytree(ROOT / name, destination / name, ignore=ignore)
    check(not any(p.is_symlink() for p in destination.rglob("*")), "Source copy contains symlinks")


def lock_graph(cwd):
    lock = json.loads((cwd / "composer.lock").read_text())
    return {p["name"]: p["version"] for p in lock["packages"] + lock["packages-dev"]}


def verify_manifest_paths(cwd, root):
    manifest = json.loads((cwd / "composer.json").read_text())
    lockfile = cwd / "composer.lock"
    repositories = {}
    for repo in manifest.get("repositories", []):
        if repo["type"] != "path":
            continue
        url = repo["url"]
        check(not Path(url).is_absolute(), f"Absolute repository path: {cwd}")
        check(repo["options"]["reference"] == "config", f"Non-deterministic reference: {cwd}")
        path = (cwd / url).resolve()
        sources = {(root / "packages" / name).resolve() for name in PACKAGES}
        check(path in sources, f"Unexpected path repository: {url} in {cwd}")
        source = json.loads((path / "composer.json").read_text())
        name = source["name"]
        check(name == "pepperfm/framework-" + path.name, f"Unexpected local package name: {name}")
        check(name not in repositories, f"Duplicate path repository: {name}")
        repositories[name] = (repo, source)

    if not lockfile.exists():
        check(not repositories, f"Missing consumer lock: {cwd}")
        return
    lock = json.loads(lockfile.read_text())
    local = set()
    for package in lock["packages"] + lock["packages-dev"]:
        name = package["name"]
        dist = package.get("dist", {})
        if dist.get("type") != "path":
            check(name not in repositories, f"{name}: expected local path package in {cwd}")
            continue
        check(not Path(dist["url"]).is_absolute(), f"Absolute locked path: {cwd}")
        check(name in repositories, f"Unregistered locked path package: {name}")
        check(name not in local, f"Duplicate locked path package: {name}")
        local.add(name)
        repo, source = repositories[name]
        check(dist["url"] == repo["url"], f"{name}: path repository drift in {cwd}")
        check(package["version"] == repo["options"]["versions"][name], f"{name}: version drift in {cwd}")
        check(package.get("transport-options", {}).get("symlink") is repo["options"]["symlink"],
              f"{name}: mirror policy drift in {cwd}")
        # Composer install trusts the locked package metadata, even if a path
        # repository now contains a different manifest. Compare runtime-relevant
        # fields directly, rather than duplicating Composer's reference hash.
        for field in ("require", "conflict", "replace", "provide", "autoload", "extra"):
            check(package.get(field, {}) == source.get(field, {}),
                  f"{name}: local manifest drift ({field}) in {cwd}; refresh lock explicitly")
        for field in ("type", "bin", "include-path", "target-dir"):
            check(package.get(field) == source.get(field),
                  f"{name}: local manifest drift ({field}) in {cwd}; refresh lock explicitly")
    check(local == set(repositories), f"Missing locked local packages in {cwd}: {set(repositories) - local}")


def install(cwd, env, root, expected=None):
    verify_manifest_paths(cwd, root)
    lock = cwd / "composer.lock"
    before = digest(lock)
    check(not (cwd / "vendor").exists(), f"{cwd}: vendor not clean")
    flags = ["--no-dev"] if expected is not None else []
    run(cwd, ["composer", "validate", "--strict", "--no-interaction"], env)
    run(cwd, ["composer", "install", *flags, "--no-interaction", "--no-plugins",
              "--no-scripts", "--no-progress", "--prefer-dist"], env)
    run(cwd, ["composer", "check-platform-reqs", *flags], env)
    run(cwd, ["composer", "audit", "--locked", *flags, "--no-interaction"], env, verbose=True)
    check(digest(lock) == before, f"{cwd}: lock changed during install")
    graph = lock_graph(cwd)
    installed = json.loads((cwd / "vendor/composer/installed.json").read_text())
    actual = {p["name"]: p["version"] for p in installed["packages"]}
    check(actual == graph, f"{cwd}: installed graph != lock graph")
    if expected is not None:
        check(set(graph) == expected, f"{cwd}: unexpected runtime graph: {set(graph) ^ expected}")
        check(not installed["dev"], f"{cwd}: dev dependencies installed")
        check(not any(p.is_symlink() for p in (cwd / "vendor").rglob("*")), f"{cwd}: vendor symlink")
        for package in installed["packages"]:
            if package["name"].startswith("pepperfm/framework-"):
                check(package["dist"]["type"] == "path", "Expected local package")
                check(package.get("transport-options", {}).get("symlink") is False,
                      "Expected mirrored package")
                name = package["name"].removeprefix("pepperfm/framework-")
                source = next(p for p in (cwd / "vendor/pepperfm" / f"framework-{name}" / "src").glob("*.php"))
                check(source.is_file(), f"Missing mirrored source: {name}")
        print(f"{cwd.name}: {len(actual)} runtime packages, dev=0, mirror PASS", flush=True)
    return graph


def verify_architecture(root):
    allowed = {
        "core": ("Core",),
        "http": ("Core", "Http"),
        "routing": ("Core", "Http", "Routing"),
        "frontend": ("Core", "Http", "Routing", "Frontend"),
        "session": ("Core", "Http", "Session"),
    }
    # Reject imports of the unqualified Framework root (including alias/group
    # forms), and any qualified Framework namespace outside allowed directions.
    root_import = r"(?:\buse\s+(?:(?:function|const)\s+)?|,\s*)\\?Framework\b(?!\\)"
    for package in PACKAGES:
        manifest = root / "packages" / package / "composer.json"
        verify_manifest_paths(manifest.parent, root)
        requires = json.loads(manifest.read_text())["require"]
        if package == "core":
            check(set(requires) == {"php", "php-di/php-di"}, "Core direct dependency boundary")
        framework_requires = {name for name in requires if name.startswith("pepperfm/framework-")}
        allowed_requires = {"pepperfm/framework-" + name.lower() for name in allowed[package] if name.lower() != package}
        check(framework_requires <= allowed_requires, f"Forbidden package dependency: {package}")
        prefixes = "|".join(allowed[package])
        forbidden = rf"(?<![\w\\])\\?Framework\\(?!(?:{prefixes})\b)"
        for path in manifest.parent.joinpath("src").rglob("*.php"):
            source = path.read_text()
            check(not re.search(forbidden, source, re.I) and not re.search(root_import, source, re.I),
                  f"Forbidden import: {path.name}")
            if package == "core":
                check(not re.search(r"\bSymfony\\", source, re.I)
                      and not re.search(root_import.replace("Framework", "Symfony"), source, re.I),
                      f"Forbidden import: {path.name}")
            check(not re.search(r"\b(?:error_log|var_dump|print_r|dd|dump)\s*\(|Psr\\Log\\|Monolog\\|LOG_LEVEL", source, re.I),
                  f"Runtime logging/debug: {path.name}")
            check(not re.search(r"\b(?:TODO|FIXME|NotImplemented)\b", source), f"Placeholder: {path.name}")
    print("Architecture imports, dependencies, no runtime logging/placeholders PASS", flush=True)


def verify_http_autoload(cwd, env):
    code = r'''
require 'vendor/autoload.php';
$vendor = realpath('vendor');
foreach ([Framework\Core\Application::class, Framework\Http\HttpEntrypoint::class,
          Framework\Routing\Router::class, Symfony\Component\HttpFoundation\Request::class,
          DI\Container::class, Example\GreetingController::class] as $class) {
    $file = (new ReflectionClass($class))->getFileName();
    $base = str_starts_with($class, 'Example\\') ? realpath('src') : $vendor;
    if ($file === false || $base === false || !str_starts_with($file, $base . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Unexpected autoload source: ' . $class);
    }
}
foreach (['PHPUnit\Framework\TestCase', 'PhpCsFixer\FixerInterface', 'Framework\Tests\Fixtures\Core\TestModule'] as $class) {
    if (class_exists($class) || interface_exists($class)) {
        throw new RuntimeException('Unexpected dev symbol: ' . $class);
    }
}
echo "HTTP consumer autoload PASS\n";
'''
    run(cwd, ["php", "-r", code], env, verbose=True)


def verify_sapi(root, env):
    example = root / HTTP
    router = root / "tests/Fixtures/Http/distribution-sapi.php"
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    server = subprocess.Popen(
        ["php", "-d", "display_errors=0", "-S", f"127.0.0.1:{port}", "-t", "public", str(router)],
        cwd=example, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
    )
    try:
        for _ in range(60):
            check(server.poll() is None, "PHP server exited")
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=.2):
                    break
            except OSError:
                time.sleep(.05)
        else:
            raise RuntimeError("PHP server did not start")

        cases = [
            ("GET", "/health", 200, {"status": "ok"}, {}, {}),
            ("GET", "/hello/Ada%20Lovelace", 200, {"message": "Hello, Ada Lovelace", "url": "/hello/Ada%20Lovelace"}, {}, {"X-Example": "minimal-http"}),
            ("GET", "/number/42?id=99", 200, "42", {}, {}),
            ("GET", "/number/no", 400, "Bad Request", {}, {}),
            ("GET", "/number/9999999999999999999999", 400, "Bad Request", {}, {}),
            ("GET", "/short", 403, "Forbidden", {}, {"X-Short": "yes"}),
            ("GET", "/failure", 500, "Internal Server Error", {}, {}),
            ("GET", "/__test/bootstrap", 500, "Internal Server Error", {}, {}),
            ("GET", "/missing", 404, "Not Found", {}, {}),
            ("POST", "/health", 405, "Method Not Allowed", {}, {"Allow": "GET, HEAD"}),
            ("GET", "/create", 405, "Method Not Allowed", {}, {"Allow": "POST"}),
            ("POST", "/create", 201, "created", {}, {}),
            ("GET", "/health", 400, "Bad Request", {"Host": "evil.test"}, {}),
            ("POST", "/health", 400, "Bad Request", {"X-HTTP-METHOD-OVERRIDE": "GET"}, {}),
            ("GET", "/health", 200, {"status": "ok"}, {}, {}),
        ]
        for method, path, status, expected, extra, headers in cases:
            check(server.poll() is None, "PHP server exited")
            conn = http.client.HTTPConnection("127.0.0.1", port, timeout=3)
            try:
                conn.request(method, path, headers={"Host": "localhost", **extra})
                response = conn.getresponse()
                body = response.read().decode()
                actual = json.loads(body) if isinstance(expected, dict) else body
                check(response.status == status and actual == expected, (method, path, response.status, actual))
                for name, value in headers.items():
                    check(response.getheader(name) == value, (path, name, response.getheader(name)))
            finally:
                conn.close()
            print(f"{method} {path} {status} PASS", flush=True)

        # Read the wire directly; http.client hides body for HEAD.
        head_cases = [("/health", 200), ("/hello/Ada", 200), ("/short", 403),
                      ("/missing", 404), ("/failure", 500), ("/__test/bootstrap", 500)]
        for path, status in head_cases:
            with socket.create_connection(("127.0.0.1", port), timeout=3) as sock:
                sock.sendall(f"HEAD {path} HTTP/1.0\r\nHost: localhost\r\nConnection: close\r\n\r\n".encode())
                chunks = []
                while chunk := sock.recv(8192):
                    chunks.append(chunk)
            head, sep, body = b"".join(chunks).partition(b"\r\n\r\n")
            check(bool(sep) and head.splitlines()[0].split()[1] == str(status).encode(), (path, head))
            check(body == b"", f"HEAD sent body: {path}")
            print(f"HEAD {path} {status} empty wire body PASS", flush=True)
    finally:
        if server.poll() is None:
            server.terminate()
            try:
                server.wait(timeout=3)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait(timeout=3)
    print(f"SAPI: {len(cases) + len(head_cases)} requests; owned PHP process stopped", flush=True)


def main():
    run(ROOT, [sys.executable, "-B", str(ROOT / "tooling/test-verify-m1.py")], os.environ.copy(), verbose=True)
    original_locks = {p: digest(ROOT / p) for p in (Path("composer.lock"), CORE / "composer.lock", HTTP / "composer.lock", TASKS / "composer.lock")}
    with tempfile.TemporaryDirectory(prefix="framework-m1-") as directory:
        root = Path(directory) / "project"
        root.mkdir()
        copy_source(root)
        # Reuse the normal Composer download cache, not global config/auth/plugins.
        env = {key: os.environ[key] for key in ("PATH", "HOME", "SSL_CERT_FILE", "SSL_CERT_DIR") if key in os.environ}
        cache = run(ROOT, ["composer", "config", "cache-dir", "--absolute"], env).strip()
        env["COMPOSER_HOME"] = str(Path(directory) / "composer-home")
        env["COMPOSER_CACHE_DIR"] = cache
        print(f"Environment: {platform.system()} {platform.machine()}", flush=True)
        run(root, ["php", "-v"], env, verbose=True)
        run(root, ["composer", "--version"], env, verbose=True)
        verify_architecture(root)
        for consumer in (root, root / CORE, root / HTTP, root / TASKS):
            verify_manifest_paths(consumer, root)
        for package in PACKAGES:
            run(root / "packages" / package, ["composer", "validate", "--strict", "--no-interaction"], env)
        graphs = [install(root / CORE, env, root, CORE_GRAPH), install(root / HTTP, env, root, HTTP_GRAPH)]
        graphs.append(install(root / TASKS, env, root, TASKS_GRAPH))
        check(not (root / "vendor").exists(), "Root vendor participated in consumer install")
        run(root / CORE, ["php", "probe.php"], env, verbose=True)
        verify_http_autoload(root / HTTP, env)
        verify_sapi(root, env)
        run(root, [sys.executable, "-B", str(root / "tests/Integration/Tasks/verify.py"), str(root / TASKS)], env, verbose=True)
        check(not (root / "vendor").exists(), "Root vendor participated in consumer execution")
        graphs.append(install(root, env, root))
        for graph in graphs[:-1]:
            check(all(graph[p] == graphs[-1].get(p) for p in graph), "Consumer/root version drift")
        session_dir = Path(directory) / "native-session-state"
        session_dir.mkdir(mode=0o700)
        run(root, ["php", "tests/Fixtures/Session/state.php", str(session_dir)], env, verbose=True)
        for path in ("packages", "tests", "examples/minimal-http", "examples/tasks"):
            for source in sorted((root / path).rglob("*.php")):
                if "vendor" not in source.relative_to(root).parts:
                    run(root, ["php", "-l", str(source.relative_to(root))], env)
        run(root, ["composer", "test"], env, verbose=True)
        run(root, ["composer", "analyse"], env, verbose=True)
        run(root, ["composer", "style:check"], env, verbose=True)
        for p, original in original_locks.items():
            check(digest(root / p) == original and digest(ROOT / p) == original, f"Lock drift: {p}")
    print("PASS M1: clean consumer installs, architecture, raw SAPI, dev checks, lock hashes unchanged; temporary copy removed", flush=True)


if __name__ == "__main__":
    main()
