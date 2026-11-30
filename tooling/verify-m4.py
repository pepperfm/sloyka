"""Current M4 gates plus archived historical regression, without duplicate runners."""
from pathlib import Path
import runpy
import sys
import os

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "research/spikes/m4"))
from gate_runner import run_gate, failure_summary

HERE = Path(__file__).resolve().parent
M1 = runpy.run_path(str(HERE / "verify-m1.py"))


def main():
    M1["run"](M1["ROOT"], [sys.executable, "-B", str(HERE / "test-verify-m4.py")], os.environ.copy(), verbose=True)
    for script in ("test-cluster.py", "test-gate-runner.py", "lifecycle/test-owned-server.py", "verify-cluster.py", "test-negative-gates.py"):
        result = run_gate([sys.executable, "-B", str(M1["ROOT"] / "research/spikes/m4" / script)], timeout=360, grace=120)
        if result.returncode:
            raise RuntimeError(f"Disposable regression failed: {script} (exit {result.returncode}): {failure_summary(result)}")
        print(result.stdout.strip())
        print(f"{script}: PASS", flush=True)
    runpy.run_path(str(HERE / "verify-m4-graphs.py"))["verify"](M1["ROOT"])
    runpy.run_path(str(HERE / "verify-database.py"))["main"]()
    types = run_gate([sys.executable, "-B", str(HERE / "verify-types.py")], timeout=360, grace=120)
    if types.returncode:
        raise RuntimeError(f"Current types gate failed (exit {types.returncode}): {failure_summary(types)}")
    print(types.stdout.strip(), flush=True)
    runpy.run_path(str(HERE / "verify-m2.py"))["verify_m2"]()
    runpy.run_path(str(HERE / "verify-historical-m3.py"))["main"]()
    for script, timeout in (("test-profile-a-integrity.py", 60), ("verify-profile-a.py", 600), ("replay-profile-a3.py", 600)):
        result = run_gate([sys.executable, "-B", str(HERE / script)], timeout=timeout, grace=120)
        if result.returncode:
            raise RuntimeError(f"Profile A gate failed: {script} (exit {result.returncode}): {failure_summary(result)}")
        if script == "replay-profile-a3.py":
            runpy.run_path(str(HERE / "profile-experiment-evidence.py"))["verify_output"](result.stdout)
        print(result.stdout.strip(), flush=True)
        print(f"{script}: PASS", flush=True)
    runpy.run_path(str(HERE / "verify-m4-graphs.py"))["verify"](M1["ROOT"])


if __name__ == "__main__":
    M1["run_cli"](main)
