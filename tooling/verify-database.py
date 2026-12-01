"""M4 independent PostgreSQL consumers and integration tests; no global database."""
from pathlib import Path
import runpy
import sys
import os
import shutil
import tempfile
import subprocess

M1 = runpy.run_path(str(Path(__file__).with_name("verify-m1.py")))
ROOT = M1["ROOT"]
check = M1["check"]
DB = Path("tests/Fixtures/Distribution/database-only")
TASKS = M1["TASKS"]
DB_GRAPH = M1["CORE_GRAPH"] | {"pepperfm/framework-database", "doctrine/dbal", "doctrine/deprecations", "psr/cache", "psr/log"}
sys.path.insert(0, str(ROOT / "research/spikes/m4"))
from cluster import disposable, clean_env


def php(cwd, args, env, expected=0, message=None):
    result = subprocess.run(["php", "-d", "display_errors=0", *args], cwd=cwd,
                            env=env, capture_output=True, text=True, timeout=60)
    secrets = [v for k, v in env.items() if k.endswith(("_PASSWORD", "_MARKER")) and v]
    if any(secret in result.stdout + result.stderr for secret in secrets):
        raise RuntimeError("Credential leak")
    if result.returncode != expected or (message is not None and result.stderr.strip() != message):
        # Only safe fixture output; never print connection diagnostics.
        raise RuntimeError(f"Unexpected PHP exit {result.returncode} (expected {expected}): {args[0]}")
    if expected == 0:
        print(result.stdout.strip(), flush=True)
    return result


def migration_env(cluster, role, base):
    env = cluster.probe_env("framework", role)
    return dict(base, **{
        "TASKS_DB_SOCKET": env["M4_DB_HOST"], "TASKS_DB_PORT": env["M4_DB_PORT"],
        "TASKS_DB_NAME": env["M4_DB_NAME"], "TASKS_DB_USER": env["M4_DB_USER"],
        "TASKS_DB_PASSWORD": env["M4_DB_PASSWORD"],
    })


def migrations(root, cluster, env):
    app = root / TASKS
    owner = "framework_owner"
    runtime = "framework_runtime"
    db = "framework"
    cli_env = migration_env(cluster, owner, env)
    cluster.sql("CREATE SCHEMA task_migrations; REVOKE ALL ON SCHEMA task_migrations FROM PUBLIC;", db, owner)
    def cli(*args, expected=0, message=None, role_env=None):
        return php(app, ["bin/migrate", *args, "--no-interaction"], cli_env if role_env is None else role_env, expected, message)
    def query(sql, result, role=owner):
        check(cluster.sql(sql, db, role).stdout.strip() == result, "Unexpected schema/fixture state")
    query("SELECT to_regclass('tasks') IS NULL;", "t")
    cli("migrations:sync-metadata-storage")
    status = cli("migrations:status")
    check("Executed: 0" in status.stdout and "New: 1" in status.stdout, "Missing status counters")
    dry = cli("migrations:migrate", "latest", "--dry-run")
    check("CREATE TABLE tasks" in dry.stdout, "Missing dry-run SQL")
    query("SELECT to_regclass('tasks') IS NULL;", "t")
    query("SELECT count(*) FROM task_migrations.versions;", "0")
    cli("migrations:migrate", "latest")
    status = cli("migrations:status")
    check("Executed: 1" in status.stdout and "New: 0" in status.stdout, "Missing applied migration status")
    query("SELECT count(*) FROM task_migrations.versions;", "1")
    cli("migrations:migrate", "latest")
    query("SELECT count(*) FROM task_migrations.versions;", "1")
    cli("migrations:migrate", "0")
    query("SELECT to_regclass('tasks') IS NULL;", "t")
    query("SELECT count(*) FROM task_migrations.versions;", "0")
    cli("migrations:migrate", "latest")
    cluster.sql((ROOT / "research/profile-a/fixtures.sql").read_text(), db, owner)
    query("SELECT count(*), min(id), max(id), count(*) FILTER (WHERE completed) FROM tasks;", "20|1|20|6", runtime)
    fail = app / "migrations/Version20261130000200.php"
    shutil.copy2(root / "tests/Fixtures/Database/Version20261130000200.php", fail)
    try:
        cli("migrations:migrate", "latest", expected=1, message="Migration command failed (SQLSTATE 23514).")
        query("SELECT to_regclass('rollback_probe') IS NULL;", "t")
        query("SELECT count(*) FROM tasks;", "20", runtime)
        query("SELECT count(*) FROM task_migrations.versions;", "1")
    finally:
        fail.unlink()
    query("SELECT has_schema_privilege(current_user, 'task_migrations', 'USAGE');", "f", runtime)
    cli("migrations:migrate", "0", expected=1, message="Migration command failed (SQLSTATE 42501).", role_env=migration_env(cluster, runtime, env))
    for sql in ("INSERT INTO tasks(title) VALUES ('');", "INSERT INTO tasks(id,title) VALUES (9007199254740992,'bad');", "INSERT INTO tasks(title) VALUES (repeat('x',121));"):
        result = cluster.sql(sql, db, runtime, check=False)
        check(result.returncode != 0 and "23514:" in result.stderr, "Wrong constraint failure")
    query("SELECT count(*) FROM tasks;", "20", runtime)
    print("Schema, fixtures, SQLSTATE rollback and metadata isolation PASS", flush=True)


def main():
    before = {p: M1["digest"](ROOT / p) for p in (Path("composer.lock"), DB / "composer.lock", TASKS / "composer.lock")}
    with tempfile.TemporaryDirectory(prefix="m4-consumers-") as directory:
        root = Path(directory) / "project"
        root.mkdir()
        M1["copy_source"](root)
        env = {k: os.environ[k] for k in ("PATH", "HOME", "SSL_CERT_FILE", "SSL_CERT_DIR") if k in os.environ}
        cache = M1["run"](ROOT, ["composer", "config", "cache-dir", "--absolute"], env).strip()
        env.update(COMPOSER_HOME=str(Path(directory) / "composer-home"), COMPOSER_CACHE_DIR=cache)
        M1["verify_architecture"](root)
        graph = M1["install"](root / DB, env, root, DB_GRAPH)
        dev = M1["install"](root / TASKS, env, root)
        check("doctrine/migrations" in dev and "pepperfm/framework-database" in dev, "Missing dev migration dependencies")
        php(root / TASKS, ["bin/migrate", "migrations:status", "--no-interaction"], env, 2,
            "Invalid database configuration: Missing environment variable: TASKS_DB_PORT")
        check(not (root / "vendor").exists(), "Root vendor participated")
        with disposable() as cluster:
            cluster.sql("CREATE TABLE consumer_probe (id bigint PRIMARY KEY);", "framework", "framework_owner")
            first = cluster.probe_env("framework", "framework_runtime")
            second = cluster.probe_env("laravel", "laravel_runtime")
            first.update({k.replace("M4_DB_", "M4_OTHER_"):v for k,v in second.items() if k.startswith("M4_DB_")})
            php(root / DB, ["probe.php"], dict(first, M4_DB_HOST="/tmp/m4-pg-invalid/not-a-socket"), 1, "Unexpected socket.")
            php(root / DB, ["probe.php"], dict(first, M4_DB_MARKER="0" * 32), 1, "Wrong owned database identity.")
            check(cluster.sql("SELECT count(*) FROM consumer_probe;", "framework", "framework_runtime").stdout.strip() == "0", "Rejected endpoint mutated data")
            php(root / DB, ["probe.php"], first)
            check(cluster.sql("SELECT count(*) FROM consumer_probe;", "framework", "framework_runtime").stdout.strip() == "0", "DB-only rollback failed")
            check(not (root / "vendor").exists(), "Root vendor participated in DB-only execution")
            migrations(root, cluster, env)
            # Dev migrations prepare this exact schema. Reset only the owned
            # fixtures/sequence after negative cases, then remove dev vendor.
            cluster.sql("TRUNCATE tasks RESTART IDENTITY;", "framework", "framework_owner")
            cluster.sql((ROOT / "research/profile-a/fixtures.sql").read_text(), "framework", "framework_owner")
            check(cluster.sql("SELECT count(*) FROM tasks;", "framework", "framework_runtime").stdout.strip() == "20", "Seed reset mismatch")
            shutil.rmtree(root / TASKS / "vendor")
            runtime = M1["install"](root / TASKS, env, root, M1["TASKS_GRAPH"])
            php(root / TASKS, ["bin/migrate", "migrations:status", "--no-interaction"], env, 1, "Migrations require the dev dependencies.")
            check("doctrine/dbal" in runtime and "doctrine/migrations" not in runtime, "Incorrect PostgreSQL runtime graph")
            endpoint = migration_env(cluster, "framework_runtime", env)
            endpoint["TASKS_DB_MARKER"] = cluster.marker
            php(root, ["tests/Integration/Tasks/probe.php", str(root / TASKS)], endpoint)
            check(cluster.sql("SELECT count(*) FROM tasks;", "framework", "framework_runtime").stdout.strip() == "23", "Profile A DB writes drift")
            check(not (root / "vendor").exists(), "Root vendor participated in Tasks runtime")
        root_graph = M1["install"](root, env, root)
        M1["verify_consumer_versions"](root_graph, graph, dev)
        routes = Path(directory) / "routes"
        routes.mkdir()
        (routes / "public").mkdir()
        (routes / "sessions").mkdir(mode=0o700)
        (routes / "routes.php").write_text("""<?php
return static function (Framework\\Routing\\Router $router): void {
    foreach (['open', 'fail', 'lost'] as $action) {
        $router->get('/' . $action, [DatabaseController::class, $action])->name('database.' . $action);
    }
};
""")
        with disposable() as cluster:
            cluster.sql("CREATE TABLE consumer_probe (id bigint PRIMARY KEY);", "framework", "framework_owner")
            endpoint = cluster.probe_env("framework", "framework_runtime")
            php(root, ["tests/Integration/Database/probe.php", str(routes)], endpoint)
            source = root / "tests/Integration/Database/probe.php"
            original = source.read_text()
            mutation = "$this->db->releaseSavepoint('DOCTRINE_2');"
            check(mutation in original, "Rollback mutation target not found")
            # Separate source file, identical relative autoload path, never edit the real probe.
            mutant = source.with_name("rollback-mutant.php")
            mutant.write_text(original.replace(mutation, "throw new LogicException('controller failed before cleanup');", 1))
            try:
                php(root, [str(mutant), str(routes)], endpoint, 1, "Expected native cleanup SQLSTATE 3B001 after successful controller.")
            finally:
                mutant.unlink()
            check(cluster.sql("SELECT count(*) FROM consumer_probe;", "framework", "framework_runtime").stdout.strip() == "0", "HTTP rollback failed")
        for p, digest in before.items():
            check(M1["digest"](root / p) == digest and M1["digest"](ROOT / p) == digest, f"Lock drift: {p}")
    print("Database-only + migration dev/no-dev + HTTP integration PASS", flush=True)


if __name__ == "__main__":
    M1["run_cli"](main)
