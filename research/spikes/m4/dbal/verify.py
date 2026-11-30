from pathlib import Path
import sys
import subprocess
import hashlib
import tempfile
import shutil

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
        raise RuntimeError(f"{argv[0]} {argv[1]} exited {result.returncode}, expected {expected}")
    if argv[0] == "php":
        print(result.stdout, end="")
    else:
        print(f"{' '.join(argv[:2])}: PASS")
    return result


with tempfile.TemporaryDirectory(prefix="m4-dbal-") as tmp:
    root = Path(tmp)
    target = root / "dbal"
    target.mkdir()
    for name in ("composer.json", "composer.lock", "probe.php"):
        shutil.copy2(HERE / name, target / name)
    shutil.copy2(HERE.parent / "connection.php", root / "connection.php")
    digest = hashlib.sha256((target / "composer.lock").read_bytes()).digest()
    run(["composer", "validate", "--strict", "--no-check-publish"], target)
    run(["composer", "install", "--no-dev", "--no-interaction", "--no-progress"], target)
    run(["composer", "check-platform-reqs", "--no-dev"], target)
    run(["composer", "audit", "--locked", "--no-interaction"], target)
    if digest != hashlib.sha256((target / "composer.lock").read_bytes()).digest():
        raise RuntimeError("Lock drift")
    command = ["php", "-d", "display_errors=0", "probe.php"]
    def rejection(env, reason, original=None):
        result = run(command + ["--connection-only"], target, env, expected=2)
        if original and any(original[k] in result.stdout + result.stderr for k in ("M4_DB_PASSWORD", "M4_DB_MARKER")):
            raise RuntimeError("Original credential or identity marker leaked")
        if result.stdout or result.stderr.strip() != f"Owned connection rejected: {reason}":
            raise RuntimeError(f"Incorrect connection rejection: {reason}")
        print(f"Connection rejection {reason}: PASS")

    rejection(None, "configuration")
    with disposable() as cluster:
        cluster.sql("CREATE TABLE dbal_probe (id bigint PRIMARY KEY, title text NOT NULL CHECK (char_length(title)>0), completed boolean NOT NULL);", "framework", "framework_owner")
        env = cluster.probe_env("framework", "framework_runtime")
        run(command + ["--connection-only"], target, env)
        rejection(dict(env, M4_DB_MARKER="0" * 32), "identity", env)
        rejection(dict(env, M4_DB_PASSWORD="0" * 64), "connection", env)
        run(command, target, env)
    print("DBAL clean fixture / owned database / negative configuration PASS")
