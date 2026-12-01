"""Owned Profile A DB for each current Tasks scenario (never use global DB)."""
from contextlib import contextmanager
from pathlib import Path
import sys
import subprocess

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "research/spikes/m4"))
from cluster import disposable


def profile_prefix(app):
    return "SLOYKA_DB_" if (app / "bootstrap/app.php").is_file() else "TASKS_DB_"


@contextmanager
def tasks_database(base, *, seeded=False, migration_app=None):
    prefix = profile_prefix(migration_app) if migration_app is not None else "TASKS_DB_"
    with disposable() as cluster:
        def role_env(role):
            endpoint = cluster.probe_env("framework", role)
            env = {k:v for k,v in base.items() if not k.startswith(("TASKS_DB_", "SLOYKA_DB_"))}
            env.update({
                prefix + "SOCKET": endpoint["M4_DB_HOST"], prefix + "PORT": endpoint["M4_DB_PORT"],
                prefix + "NAME": endpoint["M4_DB_NAME"], prefix + "USER": endpoint["M4_DB_USER"],
                prefix + "PASSWORD": endpoint["M4_DB_PASSWORD"], "TASKS_DB_MARKER": endpoint["M4_DB_MARKER"],
            })
            return env
        if migration_app is None:
            cluster.sql((ROOT / "research/profile-a/schema.sql").read_text(), "framework", "framework_owner")
        else:
            cluster.sql("CREATE SCHEMA task_migrations; REVOKE ALL ON SCHEMA task_migrations FROM PUBLIC;", "framework", "framework_owner")
            owner = role_env("framework_owner")
            for command in (["migrations:sync-metadata-storage"], ["migrations:migrate", "latest"]):
                result = subprocess.run(["php", "bin/migrate", *command, "--no-interaction"],
                                        cwd=migration_app, env=owner, capture_output=True, timeout=60)
                if result.returncode != 0:
                    raise RuntimeError("Owned prebuilt migration failed")
            if cluster.sql("SELECT count(*) FROM task_migrations.versions;", "framework", "framework_owner").stdout.strip() != "1":
                raise RuntimeError("Prebuilt migration metadata mismatch")
        if seeded:
            cluster.sql((ROOT / "research/profile-a/fixtures.sql").read_text(), "framework", "framework_owner")
        env = role_env("framework_runtime")
        yield cluster, env


def verify_tasks_target(app, env, guard):
    # Resolve the real application's native Connection, check actual identity,
    # and explicitly close it before starting a mutating HTTP/browser scenario.
    code = r"""require 'vendor/autoload.php'; require $argv[1];
$modern = is_file('bootstrap/app.php');
$app = $modern ? (require 'bootstrap/app.php')->build() : require 'bootstrap.php';
try {
    $connection = $app->get(Doctrine\DBAL\Connection::class);
    if ($modern) {
        /* The frozen ownership guard consumes the old names; adapt only this isolated probe. */
        foreach (['SOCKET', 'PORT', 'NAME', 'USER'] as $name) {
            $value = getenv('SLOYKA_DB_' . $name);
            if ($value !== false) putenv('TASKS_DB_' . $name . '=' . $value);
        }
    }
    verifyOwnedTasks($connection);
} finally {
    $app->get(Sloyka\Database\Connection\ConnectionLifecycle::class)->close();
}"""
    result = subprocess.run(["php", "-d", "display_errors=0", "-r", code, str(guard)],
                            cwd=app, env=env, capture_output=True, timeout=15)
    if result.returncode != 0:
        raise AssertionError("Expected owned Tasks DB")
