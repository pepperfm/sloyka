"""Regression: private, durable, bounded login limiter, independent PHP workers."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import os
import sqlite3
import subprocess
import tempfile
import time

ROOT = Path(__file__).resolve().parents[1]
PROBE = ROOT / "tests/Fixtures/Auth/limiter-probe.php"


def probe(work, operation="consume", login="fixture", address_limit=100):
    return subprocess.check_output(["php", str(PROBE), str(work), operation, login, str(address_limit)],
                                   cwd=ROOT, text=True, timeout=15).strip()


def check(condition, message):
    if not condition:
        raise AssertionError(message)


def main():
    with tempfile.TemporaryDirectory(prefix="sloyka-limiter-") as directory:
        work = Path(directory)
        (work / "public").mkdir()
        limits = work / "limits"
        limits.mkdir(mode=0o700)
        limits.chmod(0o777)
        check(probe(work, "config") == "rejected", "World-writable storage accepted")
        limits.chmod(0o700)
        check(probe(work, "config") == "accepted", "Private storage rejected")
        check(probe(work) == "accepted", "Initial attempt rejected")
        with ThreadPoolExecutor(max_workers=8) as pool:
            outcomes = list(pool.map(lambda _: probe(work), range(12)))
        check(outcomes.count("accepted") == 2 and outcomes.count("throttled") == 10,
              f"Cross-process limit incorrect: {outcomes}")
        other = work / "other"
        other.mkdir(mode=0o700)
        (other / "public").mkdir()
        (other / "limits").mkdir(mode=0o700)
        with ThreadPoolExecutor(max_workers=8) as pool:
            outcomes = list(pool.map(lambda _: probe(other), range(12)))
        check(outcomes.count("accepted") == 3 and outcomes.count("throttled") == 9,
              f"Initial concurrent app isolation failed: {outcomes}")
        address = work / "address"
        address.mkdir(mode=0o700)
        (address / "public").mkdir()
        (address / "limits").mkdir(mode=0o700)
        for i in range(4):
            check(probe(address, login=str(i), address_limit=4) == "accepted", "Unexpected address rejection")
        check(probe(address, login="fifth", address_limit=4) == "throttled", "Address limit bypass across logins")
        db = limits / "login-limiter.sqlite"
        check(db.is_file() and not db.is_symlink(), "Missing dedicated database")
        check(probe(work) == "throttled", "Limit not persistent")
        with sqlite3.connect(db) as connection:
            connection.execute("UPDATE attempts SET expires_at = ?", (int(time.time()) - 1,))
        check(probe(work, login="next") == "accepted", "Expired entries not reclaimed")
        with sqlite3.connect(db) as connection:
            check(connection.execute("SELECT COUNT(*) FROM attempts").fetchone()[0] == 1, "Expired entries accumulated")
            connection.executemany("INSERT INTO attempts(address,login,expires_at) VALUES (?,?,?)",
                                   [("expired", "expired", int(time.time()) - 1)] * 300)
        check(probe(work, login="cleanup") == "accepted", "Cleanup request rejected")
        with sqlite3.connect(db) as connection:
            remaining = connection.execute("SELECT COUNT(*) FROM attempts WHERE address='expired'").fetchone()[0]
            check(remaining == 172, "Cleanup is not bounded to 128 entries")
        for i in range(2):
            check(probe(work, login="cleanup-" + str(i)) == "accepted", "Cleanup request rejected")
        with sqlite3.connect(db) as connection:
            check(connection.execute("SELECT COUNT(*) FROM attempts WHERE address='expired'").fetchone()[0] == 0,
                  "Expired entries did not drain")
            connection.execute("CREATE TRIGGER reject_write BEFORE INSERT ON attempts BEGIN SELECT RAISE(ABORT, 'fixture'); END")
        check(probe(work, login="failure") == "rejected", "Write failure accepted")
        db.write_bytes(b"not a database")
        check(probe(work) == "rejected", "Corrupt state accepted")
        db.write_bytes(b"")
        check(probe(work) == "rejected", "Truncated existing database accepted as first run")
        db.unlink()
        check(probe(work) == "rejected", "Missing initialized database recreated")
        (work / "outside").write_text("untouched")
        db.symlink_to(work / "outside")
        check(probe(work) == "rejected" and (work / "outside").read_text() == "untouched", "Symlink accepted")
    print("Private storage, concurrent initialization and requests, application isolation, address/login limits, bounded expiry cleanup, write/read failure and symlink PASS")


if __name__ == "__main__":
    main()
