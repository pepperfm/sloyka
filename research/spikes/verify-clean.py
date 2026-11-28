"""Reproduce the M0 checks in a temporary copy, never update a lockfile."""
from pathlib import Path
import concurrent.futures
import hashlib
import json
import os
import shutil
import signal
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parent
VARIANTS = ("di/php-di", "di/symfony-di", "http/thin", "http/kernel")
COMMANDS = (
    ("composer", "install", "--no-interaction", "--no-plugins", "--no-scripts", "--no-progress", "--prefer-dist"),
    ("composer", "validate", "--strict", "--no-check-publish", "--no-interaction", "--no-plugins", "--no-scripts"),
    ("composer", "check-platform-reqs"),
    ("composer", "audit", "--locked", "--no-interaction"),
    ("php", "vendor/bin/phpunit", "--configuration", "phpunit.xml"),
    ("php", "vendor/bin/phpstan", "analyse", "--configuration=phpstan.neon", "--no-progress", "--memory-limit=256M"),
)

def check(condition, message):
    if not condition:
        raise AssertionError(message)

def verify(root, slug):
    cwd = root / slug
    lockfile = cwd / "composer.lock"
    digest = hashlib.sha256(lockfile.read_bytes()).hexdigest()
    check(not (cwd / "vendor").exists(), f"{slug}: vendor not clean")
    for args in COMMANDS:
        result = subprocess.run(args, cwd=cwd, stdout=subprocess.PIPE,
                                stderr=subprocess.STDOUT, text=True, timeout=140)
        print(f"{slug} | {' '.join(args)} | exit {result.returncode}\n{result.stdout}", flush=True)
        result.check_returncode()
    check(digest == hashlib.sha256(lockfile.read_bytes()).hexdigest(), f"{slug}: lock drift")
    lock = json.loads(lockfile.read_text())
    graph = {p["name"]: p["version"] for p in lock["packages"] + lock["packages-dev"]}
    check(not ({"laravel/framework", "symfony/framework-bundle", "monolog/monolog"} & graph.keys()),
          f"{slug}: forbidden package")
    return graph

def copy_fixtures(source, destination):
    excluded = shutil.ignore_patterns(
        "vendor", "node_modules", ".phpunit.cache", ".phpstan.cache",
        ".phpunit.result.cache", ".cache", "var", ".DS_Store", "__pycache__",
        ".env", ".env.*", "auth.json", "*.tmp", "*.draft",
    )

    def ignore(directory, names):
        return set(excluded(directory, names)) | {
            name for name in names if (Path(directory) / name).is_symlink()
        }

    shutil.copytree(source, destination, ignore=ignore, symlinks=True)

def run_sapi(root, timeout=45):
    # On POSIX, the driver and its PHP child share a dedicated process group.
    process = subprocess.Popen(
        [sys.executable, "verify-sapi.py"], cwd=root, start_new_session=True,
    )
    try:
        result = process.wait(timeout=timeout)
    except BaseException:
        # Killing only the driver (subprocess.run timeout) can orphan PHP.
        try:
            os.killpg(process.pid, signal.SIGKILL)
        except ProcessLookupError:
            pass
        finally:
            process.wait()
        raise
    if result:
        raise subprocess.CalledProcessError(result, process.args)

def main():
    with tempfile.TemporaryDirectory(prefix="framework-m0-") as directory:
        root = Path(directory) / "spikes"
        copy_fixtures(ROOT, root)
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            graphs = dict(zip(VARIANTS, pool.map(lambda slug: verify(root, slug), VARIANTS)))
        for a, b in ((VARIANTS[0], VARIANTS[1]), (VARIANTS[2], VARIANTS[3])):
            diff = {k: (graphs[a][k], graphs[b][k]) for k in graphs[a].keys() & graphs[b].keys()
                    if graphs[a][k] != graphs[b][k]}
            check(not diff, (a, b, diff))
            print(f"{a} / {b}: common package versions identical")
        env = {"PATH": os.environ["PATH"]}
        metadata = []
        for slug in ("thin", "kernel"):
            result = subprocess.run(["php", "http/metadata-probe.php", slug], cwd=root,
                                    env=env, capture_output=True, text=True, timeout=15, check=True)
            metadata.append(json.loads(result.stdout))
        check(metadata[0] == metadata[1], "Metadata differs")
        print(f"Metadata: {len(metadata[0])} routes identical, guarded autoload")
        run_sapi(root)
    print("PASS: clean installs, lock hashes unchanged, metadata and SAPI; temporary copy removed")

if __name__ == "__main__":
    main()
