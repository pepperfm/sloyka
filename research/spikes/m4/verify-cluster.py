from pathlib import Path
import os
import re
import signal
from cluster import VARIANTS, disposable

SPEC = Path(__file__).resolve().parents[2] / "profile-a"


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def require_denied(result, label):
    require(result.returncode != 0 and re.search(r"(?m)^(?:psql: .*? )?(?:ERROR|FATAL):\s+42501:", result.stderr), label)


def require_connect_denied(cluster, db, role, target):
    # libpq rejects startup before psql can apply VERBOSITY. Verify the ACL
    # from an authenticated connection, then require the exact startup denial.
    acl = cluster.sql(f"SELECT has_database_privilege(current_user, '{target}', 'CONNECT');", db, role)
    require(acl.stdout.strip() == "f", "unexpected CONNECT privilege")
    result = cluster.sql("SELECT 1;", target, role, check=False)
    require(
        result.returncode == 2
        and f'FATAL:  permission denied for database "{target}"' in result.stderr
        and "User does not have CONNECT privilege." in result.stderr,
        "expected CONNECT privilege denial",
    )


os.environ.update(PGHOST="/nonexistent/m4", PGPORT="1", PGDATABASE="wrong",
                  DATABASE_URL="postgresql://invalid.invalid/never")
with disposable() as cluster:
    root = cluster.root
    for db in VARIANTS:
        owner, runtime = db + "_owner", db + "_runtime"
        cluster.sql((SPEC / "schema.sql").read_text(), db, owner)
        cluster.sql((SPEC / "fixtures.sql").read_text(), db, owner)
        require(cluster.sql("SELECT count(*), min(id), max(id), count(*) FILTER (WHERE completed) FROM tasks;", db, runtime).stdout.strip() == "20|1|20|6", "fixture mismatch")
        require(cluster.sql("INSERT INTO tasks(title) VALUES ('probe') RETURNING id;", db, runtime).stdout.strip() == "21", "sequence grant")
        cluster.sql("UPDATE tasks SET completed=true WHERE id=21; DELETE FROM tasks WHERE id=21;", db, runtime)
        for sql in ("CREATE TABLE forbidden(id int);", "DROP TABLE tasks;", "UPDATE runner_guard.identity SET marker='bad';", "CREATE ROLE forbidden;"):
            require_denied(cluster.sql(sql, db, runtime, check=False), "expected SQLSTATE 42501 for forbidden operation")
        for other in VARIANTS:
            if other != db:
                for role in (owner, runtime):
                    require_connect_denied(cluster, db, role, other)
        for role in (owner, runtime):
            require(cluster.sql("SELECT rolcreatedb, rolcreaterole, rolsuper, rolreplication FROM pg_roles WHERE rolname=current_user;", db, role).stdout.strip() == "f|f|f|f", "elevated role attributes")
            for admin_db in ("postgres", "template1"):
                require_connect_denied(cluster, db, role, admin_db)
        try:
            cluster.verify(db, "admin")
        except RuntimeError:
            pass
        else:
            raise RuntimeError("wrong identity accepted")
        print(f"{db}: fixtures, DML, privilege isolation, identity PASS")
    require(cluster.proc is not None and cluster.proc.poll() is None, "postgres not running")
require(not root.exists(), "owned directory leaked")
print("cleanup PASS")

try:
    with disposable() as cluster:
        failed_root = cluster.root
        cluster.marker = "incorrect"
        cluster.verify("framework", "framework_runtime")
except RuntimeError as error:
    require(str(error) == "Database marker mismatch", "unexpected failure")
else:
    raise RuntimeError("incorrect marker accepted")
require(not failed_root.exists(), "failure cleanup leaked")
print("wrong marker and failure cleanup PASS")

try:
    with disposable() as cluster:
        cancelled_root = cluster.root
        cancelled_proc = cluster.proc
        os.kill(os.getpid(), signal.SIGTERM)
except KeyboardInterrupt:
    pass
else:
    raise RuntimeError("cancel not propagated")
require(cancelled_proc.poll() is not None, "cancel left server alive")
require(not cancelled_root.exists(), "cancel left directory")
print("real SIGTERM cancellation cleanup PASS")
