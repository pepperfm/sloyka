"""M5 strict acceptance: clean committed source, M4.2 gates and real auth probes."""
import io
import os
from pathlib import Path
import runpy
import subprocess
import sys
import tarfile
import tempfile

ROOT = Path(__file__).resolve().parents[1]
M1 = runpy.run_path(str(ROOT / "tooling/verify-m1.py"))


def clean():
    return not subprocess.check_output(["git", "status", "--porcelain"], cwd=ROOT).strip()


def verify_auth_probes(commit, env):
    with tempfile.TemporaryDirectory(prefix="sloyka-m5-strict-") as directory:
        work = Path(directory).resolve()
        source = work / "source"
        source.mkdir()
        archive = subprocess.check_output(["git", "archive", "--format=tar", commit], cwd=ROOT, timeout=60)
        with tarfile.open(fileobj=io.BytesIO(archive)) as tar:
            tar.extractall(source, filter="data")
        M1["check"](not (source / "vendor").exists(), "Snapshot contains vendor")
        isolated = dict(env)
        isolated["COMPOSER_CACHE_DIR"] = M1["run"](ROOT, ["composer", "config", "cache-dir", "--absolute"], env).strip()
        isolated["COMPOSER_HOME"] = str(work / "composer-home")
        M1["install"](source, isolated, source)
        for name, timeout in (("test-auth-limiter.py", 120), ("verify-auth-runtime.py", 180)):
            M1["run"](source, [sys.executable, "-B", str(source / "tooling" / name)],
                      isolated, timeout=timeout, verbose=True, cleanup_grace=60)


def main():
    M1["check"](clean(), "Use a clean committed source snapshot")
    commit = subprocess.check_output(["git", "rev-parse", "HEAD"], cwd=ROOT).decode().strip()
    env = {k: v for k, v in os.environ.items()
           if not k.startswith(("COMPOSER", "SLOYKA_", "TASKS_", "M4_DB_", "AUTH_FIXTURE_", "PHP_CLI_SERVER_WORKERS"))}
    print("M5 source", commit, flush=True)
    def unchanged():
        M1["check"](clean(), "Verification modified source")
        M1["check"](subprocess.check_output(["git", "rev-parse", "HEAD"], cwd=ROOT).decode().strip() == commit,
                    "Source commit changed during M5 verification")

    M1["run"](ROOT, [sys.executable, "-B", str(ROOT / "tooling/verify-m4-2.py")],
              env, timeout=3600, verbose=True, cleanup_grace=60)
    unchanged()
    verify_auth_probes(commit, env)
    unchanged()
    M1["run"](ROOT, [sys.executable, "-B", str(ROOT / "tooling/verify-auth-starter.py"), "--committed-dist"],
              env, timeout=300, verbose=True, cleanup_grace=60)
    unchanged()
    print("PASS strict M5: previous gates and independent auth acceptance", flush=True)


if __name__ == "__main__":
    M1["run_cli"](main)
