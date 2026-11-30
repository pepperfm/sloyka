from pathlib import Path
import sys
import subprocess
import hashlib
import tempfile
import shutil
import json

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from cluster import disposable, clean_env

HERE = Path(__file__).resolve().parent


def run(argv, cwd, env=None, expected=0):
    result = subprocess.run(argv, cwd=cwd, env=clean_env() if env is None else env,
                            capture_output=True, text=True, timeout=90)
    secrets = [v for k, v in (env or {}).items() if k.endswith(("_PASSWORD", "_MARKER")) and v]
    if any(v in result.stdout + result.stderr for v in secrets):
        raise RuntimeError("Credential or identity marker leaked")
    if result.returncode != expected:
        if argv[0] == "php":
            print(result.stdout)
            print(result.stderr)
        raise RuntimeError(f"{' '.join(argv[:3])}: exit {result.returncode}, expected {expected}")
    if argv[0] == "php":
        print(f"{' '.join(argv[3:])}: exit {result.returncode} PASS")
    else:
        print(f"{' '.join(argv[:2])}: PASS")
    return result


with tempfile.TemporaryDirectory(prefix="m4-migrations-") as tmp:
    root = Path(tmp)
    target = root / "migrations"
    shutil.copytree(HERE, target, ignore=shutil.ignore_patterns("vendor", "__pycache__"))
    shutil.copy2(HERE.parent / "connection.php", root / "connection.php")
    lock = target / "composer.lock"
    digest = hashlib.sha256(lock.read_bytes()).digest()
    run(["composer", "validate", "--strict", "--no-check-publish"], target)
    run(["composer", "install", "--no-interaction", "--no-progress"], target)
    run(["composer", "check-platform-reqs"], target)
    run(["composer", "audit", "--locked", "--no-interaction"], target)
    with disposable() as cluster:
        db, role = "framework", "framework_owner"
        env = cluster.probe_env(db, role)

        def cli(command, *args, expected=0, failure=False, runtime=False):
            e = cluster.probe_env(db, "framework_runtime") if runtime else env.copy()
            e["M4_FAIL_MIGRATION"] = "1" if failure else "0"
            return run(["php", "-d", "display_errors=0", "cli.php", command, *args, "--no-interaction"], target, e, expected)

        def query(sql, expected):
            actual = cluster.sql(sql, db, role).stdout.strip()
            if actual != expected:
                raise RuntimeError(f"Unexpected migration state: expected {expected}, got {actual}")

        query("SELECT to_regclass('m4_items') IS NULL;", "t")
        cli("migrations:sync-metadata-storage")
        cli("migrations:status")
        cli("migrations:migrate", "latest")
        query("SELECT count(*) FROM m4_items;", "1")
        query("SELECT count(*) FROM m4_migration_versions;", "1")
        cli("migrations:migrate", "latest")
        query("SELECT count(*) FROM m4_migration_versions;", "1")
        cli("migrations:migrate", "0")
        query("SELECT to_regclass('m4_items') IS NULL;", "t")
        query("SELECT count(*) FROM m4_migration_versions;", "0")
        cli("migrations:migrate", "latest")
        cli("migrations:status")
        failed = cli("migrations:migrate", "latest", failure=True, expected=1)
        if failed.stderr.strip() != "Migration command rejected: SQLSTATE 23514":
            raise RuntimeError("Failure did not reach intended constraint violation")
        query("SELECT to_regclass('m4_failed') IS NULL;", "t")
        query("SELECT count(*) FROM m4_items;", "1")
        query("SELECT count(*) FROM m4_migration_versions;", "1")
        rejected = cli("migrations:migrate", "0", runtime=True, expected=1)
        if rejected.stderr.strip() != "Migration command rejected: owner role required":
            raise RuntimeError("Runtime role was not explicitly rejected")
        query("SELECT count(*) FROM m4_items;", "1")
    run(["composer", "install", "--no-dev", "--no-interaction", "--no-progress"], target)
    installed = json.loads((target / "vendor/composer/installed.json").read_text())["packages"]
    names = {p["name"]:p["version"] for p in installed}
    dbal_lock = json.loads((HERE.parent / "dbal/composer.lock").read_text())
    if names != {p["name"]:p["version"] for p in dbal_lock["packages"]}:
        raise RuntimeError("Runtime graph differs from standalone DBAL")
    if digest != hashlib.sha256(lock.read_bytes()).digest():
        raise RuntimeError("Lock drift")
    print("Migrations up/down/up / failed DDL + data rollback / metadata / runtime graph PASS")
