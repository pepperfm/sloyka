"""M5 DBAL/ownership spike. Never connect to application or global PostgreSQL."""
from pathlib import Path
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / "research/spikes/m4"))
from cluster import disposable


def main():
    with disposable() as cluster:
        cluster.sql("""
            CREATE TABLE m5_users (id text PRIMARY KEY, login text UNIQUE NOT NULL, password_hash text NOT NULL);
            CREATE TABLE m5_tasks (id int PRIMARY KEY, owner_id text NOT NULL REFERENCES m5_users(id), completed boolean NOT NULL DEFAULT false);
        """, "framework", "framework_owner")
        env = cluster.probe_env("framework", "framework_runtime")
        result = subprocess.run(["php", str(Path(__file__).with_name("identity-probe.php"))],
                                env=env, cwd=ROOT, capture_output=True, text=True, timeout=30)
        if result.returncode:
            raise RuntimeError("Owned identity probe failed: " + result.stderr[-1000:])
        print(result.stdout.strip(), flush=True)


if __name__ == "__main__":
    main()
