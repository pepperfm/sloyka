"""M1 verification: fresh consumers and dev harness in a temporary copy (POSIX)."""
from contextlib import contextmanager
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
TASKS = Path("examples/tasks-current")
PACKAGES = ("core", "http", "routing", "frontend", "session", "types", "database")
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
    "pepperfm/framework-database", "doctrine/dbal", "doctrine/deprecations", "psr/cache",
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


class Cancelled(KeyboardInterrupt):
    def __init__(self, signum):
        self.signum = signum


def install_cancel_handlers():
    """Unwind owned processes and temporary directories on interactive/CI cancellation."""
    def cancel(signum, _frame):
        # A second signal must not interrupt the bounded cleanup already in progress.
        signal.signal(signal.SIGINT, signal.SIG_IGN)
        signal.signal(signal.SIGTERM, signal.SIG_IGN)
        raise Cancelled(signum)

    signal.signal(signal.SIGINT, cancel)
    signal.signal(signal.SIGTERM, cancel)


def run_cli(action):
    install_cancel_handlers()
    try:
        action()
    except Cancelled as error:
        raise SystemExit(128 + error.signum) from None


def signal_group(process, signum):
    # Only groups created by our start_new_session=True calls are addressed.
    try:
        os.killpg(process.pid, signum)
    except ProcessLookupError:
        pass


@contextmanager
def defer_cancellation():
    """Defer managed cancellation until child acquisition/cleanup is safe."""
    deferred = []
    handlers = {}

    def defer(signum, frame):
        deferred.append((signum, frame))

    try:
        for signum in (signal.SIGINT, signal.SIGTERM):
            previous = signal.getsignal(signum)
            if callable(previous):
                handlers[signum] = previous
                signal.signal(signum, defer)
        yield
    finally:
        for signum, previous in handlers.items():
            signal.signal(signum, previous)
        if deferred:
            signum, frame = deferred[0]
            handlers[signum](signum, frame)


def stop_group(process, grace=5):
    """Give nested managed runners time to unwind, then bound forced termination."""
    with defer_cancellation():
        try:
            signal_group(process, signal.SIGTERM)
            try:
                process.wait(timeout=grace)
            except subprocess.TimeoutExpired:
                pass
        finally:
            signal_group(process, signal.SIGKILL)
            process.wait(timeout=3)


@contextmanager
def owned_group(args, *, cleanup_grace=5, **kwargs):
    """Acquire the child handle before delivering a pending cancellation."""
    process = None
    try:
        with defer_cancellation():
            process = subprocess.Popen(args, start_new_session=True, **kwargs)
        yield process
    finally:
        if process is not None:
            stop_group(process, grace=cleanup_grace)


def run(cwd, args, env, timeout=180, verbose=False, cleanup_grace=5):
    # A regular temporary file cannot keep communicate() blocked if a descendant
    # inherits stdout and outlives the direct process.
    with tempfile.TemporaryFile() as output_file:
        with owned_group(args, cwd=cwd, env=env, stdout=output_file,
                         stderr=subprocess.STDOUT, cleanup_grace=cleanup_grace) as process:
            process.wait(timeout=timeout)
        output_file.seek(0)
        output = output_file.read().decode(errors="replace")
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
            excluded.update({"storage", "auto-imports.d.ts", "components.d.ts", "test-results", "playwright-report"})
        if Path(directory) == ROOT / TASKS / "public":
            excluded.add("build")
        if (ROOT / "installer") in (Path(directory), *Path(directory).parents):
            excluded.update({"database.local.php", "storage", "build", "dist", "test-results", "playwright-report"})
        return excluded

    for name in ("composer.json", "composer.lock", "phpunit.xml", "phpstan.neon", ".php-cs-fixer.dist.php"):
        source = ROOT / name
        check(not source.is_symlink(), f"Unexpected source symlink: {name}")
        shutil.copy2(source, destination / name)
    for name in ("packages", "tests", "examples/minimal-http", "examples/tasks-current", "installer", "tooling/php-style"):
        source = ROOT / name
        check(source.is_dir() and not source.is_symlink(), f"Unexpected source directory: {name}")
        shutil.copytree(source, destination / name, ignore=ignore)
    profile = destination / "research/profile-a"
    profile.mkdir(parents=True)
    for name in ("validation-cases.json", "schema.sql", "fixtures.sql"):
        shutil.copy2(ROOT / "research/profile-a" / name, profile / name)
    check(not any(p.is_symlink() for p in destination.rglob("*")), "Source copy contains symlinks")


def lock_graph(cwd, include_dev=True):
    lock = json.loads((cwd / "composer.lock").read_text())
    packages = lock["packages"] + (lock["packages-dev"] if include_dev else [])
    graph = {p["name"]: p["version"] for p in packages}
    check(len(graph) == len(packages), f"{cwd}: duplicate locked package")
    return graph


def verify_installed_graph(cwd, expected=None):
    graph = lock_graph(cwd, include_dev=expected is None)
    installed = json.loads((cwd / "vendor/composer/installed.json").read_text())
    actual = {p["name"]: p["version"] for p in installed["packages"]}
    check(len(actual) == len(installed["packages"]) and actual == graph, f"{cwd}: installed graph != lock graph")
    if expected is not None:
        check(set(graph) == expected, f"{cwd}: unexpected runtime graph: {set(graph) ^ expected}")
        check(not installed["dev"], f"{cwd}: dev dependencies installed")
    return graph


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
    runtime = {p["name"] for p in lock["packages"]}
    check(not {"pepperfm/framework-types", "spatie/typescript-transformer", "doctrine/migrations"} & runtime,
          f"Dev-only types in runtime lock: {cwd}")
    check(local == set(repositories), f"Missing locked local packages in {cwd}: {set(repositories) - local}")


def verify_no_dev_autoload(cwd, env):
    code = r"""
require 'vendor/autoload.php';
foreach ([Sloyka\Types\ContractGenerator::class,
          Spatie\TypeScriptTransformer\TypeScriptTransformer::class,
          Doctrine\Migrations\DependencyFactory::class] as $class) {
    if (class_exists($class)) {
        fwrite(STDERR, 'Dev generator autoloadable: ' . $class . PHP_EOL);
        exit(1);
    }
}
foreach (['pepperfm/framework-types', 'spatie/typescript-transformer', 'doctrine/migrations'] as $name) {
    if (Composer\InstalledVersions::isInstalled($name)) {
        fwrite(STDERR, 'Dev generator installed: ' . $name . PHP_EOL);
        exit(1);
    }
}
"""
    run(cwd, ["php", "-r", code], env)


def verify_consumer_versions(root_graph, *consumers):
    for consumer in consumers:
        check(all(root_graph.get(k) == v for k, v in consumer.items()), "Consumer/root version drift")


def verify_audit_output(output):
    unavailable = re.search(r"(?i)could not be fully loaded|may be out of date|loaded from the local cache|curl error|network (?:is )?disabled|failed to (?:download|fetch)|could not (?:download|fetch)|advisory[^\n]*unavailable", output)
    check(not unavailable and "No security vulnerability advisories found." in output,
          "Cannot confirm fresh Composer audit")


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
    audit = run(cwd, ["composer", "--no-cache", "audit", "--locked", *flags, "--no-interaction"], env, verbose=True)
    verify_audit_output(audit)
    check(digest(lock) == before, f"{cwd}: lock changed during install")
    graph = verify_installed_graph(cwd, expected)
    installed = json.loads((cwd / "vendor/composer/installed.json").read_text())
    if expected is not None:
        check(not any(p.is_symlink() for p in (cwd / "vendor").rglob("*")), f"{cwd}: vendor symlink")
        for package in installed["packages"]:
            if package["name"].startswith("pepperfm/framework-"):
                check(package["dist"]["type"] == "path", "Expected local package")
                check(package.get("transport-options", {}).get("symlink") is False,
                      "Expected mirrored package")
                name = package["name"].removeprefix("pepperfm/framework-")
                source = next(p for p in (cwd / "vendor/pepperfm" / f"framework-{name}" / "src").glob("*.php"))
                check(source.is_file(), f"Missing mirrored source: {name}")
        verify_no_dev_autoload(cwd, env)
        print(f"{cwd.name}: {len(graph)} runtime packages, dev=0, mirror PASS", flush=True)
    return graph


def verify_architecture(root):
    allowed = {
        "core": ("Core",),
        "http": ("Core", "Http"),
        "routing": ("Core", "Http", "Routing"),
        "frontend": ("Core", "Http", "Routing", "Frontend"),
        "session": ("Core", "Http", "Session"),
        "types": ("Core", "Frontend", "Types"),
        "database": ("Core", "Database"),
    }
    # Reject imports of the unqualified Sloyka root (including alias/group
    # forms), and any qualified Sloyka namespace outside allowed directions.
    root_import = r"(?:\buse\s+(?:(?:function|const)\s+)?|,\s*)\\?Sloyka\b(?!\\)"
    for package in PACKAGES:
        manifest = root / "packages" / package / "composer.json"
        verify_manifest_paths(manifest.parent, root)
        requires = json.loads(manifest.read_text())["require"]
        if package != "types":
            check("spatie/typescript-transformer" not in requires, f"Dev transformer in runtime package: {package}")
        if package == "core":
            check(set(requires) == {"php", "php-di/php-di"}, "Core direct dependency boundary")
        if package == "database":
            check(set(requires) == {"php", "ext-pdo_pgsql", "doctrine/dbal", "pepperfm/framework-core", "php-di/php-di"}, "Database direct dependency boundary")
        else:
            check(not {"doctrine/dbal", "ext-pdo_pgsql", "doctrine/migrations"} & set(requires), f"Database dependency leaked: {package}")
        framework_requires = {name for name in requires if name.startswith("pepperfm/framework-")}
        allowed_requires = {"pepperfm/framework-" + name.lower() for name in allowed[package] if name.lower() != package}
        check(framework_requires <= allowed_requires, f"Forbidden package dependency: {package}")
        prefixes = "|".join(allowed[package])
        forbidden = rf"(?<![\w\\])\\?Sloyka\\(?!(?:{prefixes})\b)"
        for path in manifest.parent.joinpath("src").rglob("*.php"):
            source = path.read_text()
            check(not re.search(forbidden, source, re.I) and not re.search(root_import, source, re.I),
                  f"Forbidden import: {path.name}")
            if package != "types":
                check(not re.search(r"Spatie\\TypeScriptTransformer", source, re.I), f"Dev transformer import: {path.name}")
            if package == "core":
                check(not re.search(r"\bSymfony\\", source, re.I)
                      and not re.search(root_import.replace("Sloyka", "Symfony"), source, re.I),
                      f"Forbidden import: {path.name}")
            check(not re.search(r"\b(?:error_log|var_dump|print_r|dd|dump)\s*\(|Psr\\Log\\|Monolog\\|LOG_LEVEL", source, re.I),
                  f"Runtime logging/debug: {path.name}")
            check(not re.search(r"\b(?:TODO|FIXME|NotImplemented)\b", source), f"Placeholder: {path.name}")
    print("Architecture imports, dependencies, no runtime logging/placeholders PASS", flush=True)


def verify_http_autoload(cwd, env):
    code = r'''
require 'vendor/autoload.php';
$vendor = realpath('vendor');
foreach ([Sloyka\Core\Application::class, Sloyka\Http\HttpEntrypoint::class,
          Sloyka\Routing\Router::class, Symfony\Component\HttpFoundation\Request::class,
          DI\Container::class, Example\GreetingController::class] as $class) {
    $file = (new ReflectionClass($class))->getFileName();
    $base = str_starts_with($class, 'Example\\') ? realpath('src') : $vendor;
    if ($file === false || $base === false || !str_starts_with($file, $base . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Unexpected autoload source: ' . $class);
    }
}
foreach (['PHPUnit\Framework\TestCase', 'PhpCsFixer\FixerInterface', 'Sloyka\Tests\Fixtures\Core\TestModule'] as $class) {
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
    with owned_group(
        ["php", "-d", "display_errors=0", "-S", f"127.0.0.1:{port}", "-t", "public", str(router)],
        cwd=example, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
    ) as server:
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
    print(f"SAPI: {len(cases) + len(head_cases)} requests; owned PHP process stopped", flush=True)


def main():
    run(ROOT, [sys.executable, "-B", str(ROOT / "tooling/test-verify-m1.py")], os.environ.copy(), verbose=True)
    original_locks = {p: digest(ROOT / p) for p in (Path("composer.lock"), CORE / "composer.lock", HTTP / "composer.lock", TASKS / "composer.lock")}
    with tempfile.TemporaryDirectory(prefix="sloyka-m1-") as directory:
        root = Path(directory) / "project"
        root.mkdir()
        copy_source(root)
        # Reuse the normal Composer download cache, not global config/auth/plugins.
        env = {key: os.environ[key] for key in ("PATH", "HOME", "SSL_CERT_FILE", "SSL_CERT_DIR") if key in os.environ}
        cache = run(ROOT, ["composer", "config", "cache-dir", "--absolute"], env).strip()
        env["COMPOSER_HOME"] = str(Path(directory) / "composer-home")
        env["COMPOSER_CACHE_DIR"] = cache
        env["TMPDIR"] = directory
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
        db_context = __import__("runpy").run_path(str(ROOT / "tooling/tasks-db.py"))["tasks_database"]
        with db_context(env) as (cluster, db_env):
            script = str(root / "tests/Integration/Tasks/verify.py")
            for flags in ([], ["-O"]):
                try:
                    run(root, [sys.executable, *flags, "-B", script, str(root / TASKS)],
                        dict(db_env, TASKS_DB_MARKER="0" * 32), cleanup_grace=20)
                except subprocess.CalledProcessError as error:
                    check(error.returncode == 1 and error.output.rstrip().endswith("AssertionError: Expected owned Tasks DB"),
                          "Ownership negative control failed for unrelated reason")
                else:
                    raise AssertionError("Wrong Tasks database marker accepted")
                check(cluster.sql("SELECT count(*) FROM tasks;", "framework", "framework_runtime").stdout.strip() == "0",
                      "Rejected Tasks endpoint mutated data")
            run(root, [sys.executable, "-O", "-B", script, str(root / TASKS)], db_env, verbose=True, cleanup_grace=20)
            check(cluster.sql("SELECT count(*) FROM tasks;", "framework", "framework_runtime").stdout.strip() == "2", "SAPI writes drift")
        check(not (root / "vendor").exists(), "Root vendor participated in consumer execution")
        graphs.append(install(root, env, root))
        for graph in graphs[:-1]:
            check(all(graph[p] == graphs[-1].get(p) for p in graph), "Consumer/root version drift")
        session_dir = Path(directory) / "native-session-state"
        session_dir.mkdir(mode=0o700)
        run(root, ["php", "tests/Fixtures/Session/state.php", str(session_dir)], env, verbose=True)
        for path in ("packages", "tests", "examples/minimal-http", "examples/tasks-current"):
            for source in sorted((root / path).rglob("*.php")):
                if "vendor" not in source.relative_to(root).parts:
                    run(root, ["php", "-l", str(source.relative_to(root))], env)
        run(root, ["php", "-l", "examples/tasks-current/bin/types-generate"], env)
        run(root, ["php", "-l", "examples/tasks-current/bin/migrate"], env)
        run(root, ["composer", "test"], env, verbose=True)
        run(root, ["composer", "analyse"], env, verbose=True)
        style_env = env.copy()
        if style_php_dir := os.environ.get("PHP_CS_FIXER_PHP_DIR"):
            php_dir = Path(style_php_dir)
            check(php_dir.is_absolute() and (php_dir / "php").is_file()
                  and os.access(php_dir / "php", os.X_OK), "PHP_CS_FIXER_PHP_DIR must contain an executable php")
            style_env["PATH"] = str(php_dir) + os.pathsep + env["PATH"]
            run(root, ["php", "-v"], style_env, verbose=True)
        run(root, ["composer", "style:check"], style_env, verbose=True)
        for p, original in original_locks.items():
            check(digest(root / p) == original and digest(ROOT / p) == original, f"Lock drift: {p}")
    print("PASS M1: clean consumer installs, architecture, raw SAPI, dev checks, lock hashes unchanged; temporary copy removed", flush=True)


if __name__ == "__main__":
    run_cli(main)
