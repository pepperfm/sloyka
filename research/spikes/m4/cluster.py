"""Disposable PostgreSQL, private Unix socket, no inherited connection settings."""
import contextlib
import os
from pathlib import Path
import secrets
import shutil
import signal
import socket
import subprocess
import tempfile
import time

VARIANTS = ("framework", "laravel", "nuxt")


def clean_env():
    return {k: v for k, v in os.environ.items()
            if not k.startswith(("PG", "M4_DB_", "M4_OTHER_", "M4_FAIL_MIGRATION")) and k not in
            ("DATABASE_URL", "DB_URL", "DB_HOST", "DB_PORT", "DB_DATABASE", "DB_USERNAME", "DB_PASSWORD")}


def run(argv, *, env=None, data=None, check=True, timeout=30):
    result = subprocess.run(argv, env=clean_env() if env is None else env,
                            input=data, text=True, capture_output=True, timeout=timeout)
    if check and result.returncode:
        raise RuntimeError(f"{Path(argv[0]).name} failed ({result.returncode})")
    return result


class Cluster:
    def __init__(self, root):
        self.root = root.resolve()
        self.data = self.root / "data"
        self.sock = self.root / "sock"
        self.sock.mkdir(mode=0o700)
        self.marker = secrets.token_hex(16)
        self.passwords = {"admin": secrets.token_hex(32)}
        for variant in VARIANTS:
            for role in ("owner", "runtime"):
                self.passwords[f"{variant}_{role}"] = secrets.token_hex(32)
        with socket.socket() as reservation:
            reservation.bind(("127.0.0.1", 0))
            self.port = reservation.getsockname()[1]
        self.proc = None
        self.verified = False
        self.launching = False
        self.cancelled = False

    def env(self, db="postgres", role="admin"):
        return dict(clean_env(), PGHOST=str(self.sock), PGPORT=str(self.port),
                    PGDATABASE=db, PGUSER=role, PGPASSWORD=self.passwords[role],
                    PGCONNECT_TIMEOUT="3", PGOPTIONS="-c timezone=UTC",
                    PGSSLMODE="disable")

    def sql(self, sql, db="postgres", role="admin", check=True):
        return run(["psql", "-X", "-qAt", "-w", "-v", "ON_ERROR_STOP=1", "-v", "VERBOSITY=verbose"],
                   env=self.env(db, role), data=sql, check=check)

    def verify_admin(self):
        value = self.sql("SELECT current_database(), current_user, current_setting('data_directory');").stdout.strip()
        if value != f"postgres|admin|{self.data}":
            raise RuntimeError("Unexpected cluster identity")
        self.verified = True

    def start(self):
        pw = self.root / "pw"
        fd = os.open(pw, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
        with os.fdopen(fd, "w") as stream:
            stream.write(self.passwords["admin"] + "\n")
        try:
            run(["initdb", "-D", str(self.data), "-U", "admin", "--auth=scram-sha-256",
                 "--pwfile=" + str(pw), "--encoding=UTF8", "--locale=C"], timeout=60)
        finally:
            pw.unlink()
        self.launching = True
        try:
            self.proc = subprocess.Popen(
                ["postgres", "-D", str(self.data), "-h", "", "-k", str(self.sock),
                 "-p", str(self.port), "-c", "timezone=UTC", "-c", "unix_socket_permissions=0700",
                 "-c", "password_encryption=scram-sha-256"],
                env=clean_env(), stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                start_new_session=True)
        finally:
            self.launching = False
        if self.cancelled:
            raise KeyboardInterrupt("Cancelled during postgres launch")
        deadline = time.monotonic() + 20
        while time.monotonic() < deadline:
            if self.proc.poll() is not None:
                raise RuntimeError(f"Owned postgres exited during startup (exit {self.proc.returncode}, private socket ready: {self.sock.joinpath(f'.s.PGSQL.{self.port}').exists()})")
            if self.sql("SELECT 1;", check=False).returncode == 0:
                self.verify_admin()
                return
            time.sleep(.2)
        raise RuntimeError(f"Owned postgres startup timeout (private socket ready: {self.sock.joinpath(f'.s.PGSQL.{self.port}').exists()}; readiness query failed)")

    def provision(self):
        self.verify_admin()
        self.sql("REVOKE CONNECT ON DATABASE postgres FROM PUBLIC; REVOKE CONNECT ON DATABASE template1 FROM PUBLIC;")
        for db in VARIANTS:
            owner, runtime = db + "_owner", db + "_runtime"
            for role in (owner, runtime):
                self.sql(f"CREATE ROLE {role} LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION PASSWORD '{self.passwords[role]}';")
            self.sql(f"CREATE DATABASE {db} OWNER {owner};")
            self.sql(f"REVOKE ALL ON DATABASE {db} FROM PUBLIC; GRANT CONNECT ON DATABASE {db} TO {runtime};")
            self.sql(f"""REVOKE ALL ON SCHEMA public FROM PUBLIC;
                GRANT USAGE ON SCHEMA public TO {runtime};
                CREATE SCHEMA runner_guard AUTHORIZATION admin;
                CREATE TABLE runner_guard.identity (marker text NOT NULL);
                INSERT INTO runner_guard.identity VALUES ('{self.marker}');
                GRANT USAGE ON SCHEMA runner_guard TO {owner}, {runtime};
                GRANT SELECT ON runner_guard.identity TO {owner}, {runtime};""", db)
            self.sql(f"""ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {runtime};
                ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO {runtime};""", db, owner)
            for role in (owner, runtime):
                self.verify(db, role)

    def verify(self, db, role):
        if not self.verified or db not in VARIANTS or role not in (db + "_owner", db + "_runtime"):
            raise RuntimeError("Invalid owned database or role")
        result = self.sql("SELECT current_database(), current_user, marker FROM runner_guard.identity;", db, role)
        if result.stdout.strip() != f"{db}|{role}|{self.marker}":
            raise RuntimeError("Database marker mismatch")

    def probe_env(self, db, role):
        self.verify(db, role)
        return dict(clean_env(), M4_DB_HOST=str(self.sock), M4_DB_PORT=str(self.port),
                    M4_DB_NAME=db, M4_DB_USER=role, M4_DB_PASSWORD=self.passwords[role],
                    M4_DB_MARKER=self.marker)

    def stop(self):
        # Only the actual foreground child we started, never a PID read from disk.
        if self.proc is not None and self.proc.poll() is None:
            self.proc.send_signal(signal.SIGINT)
            try:
                self.proc.wait(timeout=20)
            except subprocess.TimeoutExpired:
                self.proc.send_signal(signal.SIGQUIT)
                self.proc.wait(timeout=10)


@contextlib.contextmanager
def disposable():
    root = Path(tempfile.mkdtemp(prefix="m4-pg-", dir="/tmp")).resolve()
    cluster = None
    signals = (signal.SIGTERM, signal.SIGINT)
    previous = {sig: signal.getsignal(sig) for sig in signals}

    def cancel(_signum, _frame):
        if cluster is not None and cluster.launching:
            cluster.cancelled = True
            return
        raise KeyboardInterrupt("Cancelled")

    try:
        for sig in signals:
            signal.signal(sig, cancel)
        cluster = Cluster(root)
        cluster.start()
        cluster.provision()
        yield cluster
    finally:
        # Cleanup must not be interrupted by repeated cancellation. Never let
        # an automatic TemporaryDirectory finalizer delete a live cluster.
        for sig in signals:
            signal.signal(sig, signal.SIG_IGN)
        try:
            if cluster is not None:
                try:
                    cluster.stop()
                except BaseException as error:
                    raise RuntimeError(f"Postgres shutdown not confirmed; retained owned directory: {root}") from error
                if cluster.proc is not None and cluster.proc.poll() is None:
                    raise RuntimeError(f"Postgres still running; retained owned directory: {root}")
            shutil.rmtree(root)
        finally:
            for sig, handler in previous.items():
                signal.signal(sig, handler)
