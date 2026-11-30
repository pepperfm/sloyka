from pathlib import Path
import shutil
import sys
import tempfile

from gate_runner import run_gate, RunnerShutdownUnconfirmed, failure_summary

source = Path(__file__).resolve().parent
root = Path(tempfile.mkdtemp(prefix="m4-review-"))
retain = False
try:
    shutil.copy2(source / "cluster.py", root / "cluster.py")
    shutil.copy2(source / "connection.php", root / "connection.php")
    for name in ("dbal", "migrations"):
        shutil.copytree(source / name, root / name,
                        ignore=shutil.ignore_patterns("vendor", "__pycache__"))
    p = root / "connection.php"
    original = p.read_text()
    old = "if ($identity !== [$db, $user, $marker]) {"
    if old not in original:
        raise RuntimeError('Identity mutation target not found')
    p.write_text(original.replace(old, "if (false) {", 1))
    r = run_gate([sys.executable, "-B", str(root / "dbal/verify.py")])
    if r.returncode != 1 or not r.stderr.rstrip().endswith("RuntimeError: php -d exited 0, expected 2"):
        raise RuntimeError("Identity mutant not rejected as intended: " + failure_summary(r))
    print("Identity mutant rejected for accepting wrong identity: PASS")
    p.write_text(original)
    p = root / "migrations/cli.php"
    s = p.read_text()
    old = "if (getenv('M4_FAIL_MIGRATION') === '1') {"
    if old not in s:
        raise RuntimeError('Migration mutation target not found')
    p.write_text(s.replace(old, old + "\n        throw new RuntimeException('unrelated failure before migration');", 1))
    r = run_gate([sys.executable, "-B", str(root / "migrations/verify.py")])
    if r.returncode != 1 or not r.stderr.rstrip().endswith("RuntimeError: Failure did not reach intended constraint violation"):
        raise RuntimeError("Early failure mutant not rejected as intended: " + failure_summary(r))
    print("Early migration failure mutant rejected for missing SQLSTATE: PASS")
except RunnerShutdownUnconfirmed:
    retain = True
    raise RuntimeError(f"Nested gate shutdown unconfirmed; retained mutation directory: {root}") from None
finally:
    if not retain:
        shutil.rmtree(root)
