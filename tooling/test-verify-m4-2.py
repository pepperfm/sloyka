"""Negative controls for current strict verification; only disposable fixtures."""
import json
import os
from pathlib import Path
import runpy
import shutil
import signal
import socket
import subprocess
import sys
import tempfile
import time
import unittest

ROOT = Path(__file__).resolve().parents[1]
HERE = ROOT / "tooling"
M1 = runpy.run_path(str(HERE / "verify-m1.py"))


class VerificationTest(unittest.TestCase):
    def test_committed_frozen_drift_is_rejected_by_real_guard_cli(self):
        with tempfile.TemporaryDirectory(prefix="m42-frozen-test-") as directory:
            work = Path(directory).resolve()
            profile = work / "research/profile-a"
            (profile / "baselines").mkdir(parents=True)
            (work / "tooling").mkdir()
            script = work / "tooling/profile-a-integrity.py"
            shutil.copy2(HERE / script.name, script)
            # Use actual committed baseline bytes, not a rehashed mutant baseline.
            for name in ("manifest.json", "starter-sources.json", "baselines/a2-manifest.json",
                         "baselines/laravel-a1.json", "baselines/nuxt-a1.json"):
                shutil.copy2(ROOT / "research/profile-a" / name, profile / name)
            baseline = json.loads((profile / "baselines/a2-manifest.json").read_text())
            for variant, entry in baseline.items():
                prefix = "examples/tasks/" if variant == "framework" else "research/controls/" + variant + "/"
                for name in entry["files"]:
                    relative = prefix + name
                    target = work / relative
                    target.parent.mkdir(parents=True, exist_ok=True)
                    shutil.copy2(ROOT / relative, target)

            def git(*args):
                return subprocess.check_output(["git", *args], cwd=work, text=True)

            def commit():
                git("add", "-f", "--", ".")
                git("-c", "user.name=Fixture", "-c", "user.email=fixture@example.invalid",
                    "-c", "commit.gpgsign=false", "commit", "-qm", "Disposable integrity fixture")

            git("init", "-q")
            commit()
            clean = subprocess.run([sys.executable, "-B", str(script)], cwd=work,
                                   capture_output=True, text=True, timeout=15)
            self.assertEqual(0, clean.returncode)
            target = work / "examples/tasks/README.md"
            target.write_bytes(target.read_bytes() + b"\nFrozen documentation mutation.\n")
            commit()
            self.assertEqual("", git("status", "--porcelain"))
            bad = subprocess.run([sys.executable, "-B", str(script)], cwd=work,
                                 capture_output=True, text=True, timeout=15)
            self.assertNotEqual(0, bad.returncode, "Committed drift accepted by mandatory source guard")
            self.assertIn("A2 source file drift: framework", bad.stderr)

    def test_cancellation_unwinds_actual_runner_entrypoints(self):
        # Replace only the expensive main body in memory, retaining the actual
        # entrypoint, imports and server helpers. Real loopback PHP, no DB/network.
        for runner, mode in (("verify-sloyka-installer.py", "bake"),
                             ("verify-sloyka-release.py", "bake"),
                             ("verify-sloyka-release.py", "serve")):
            for sig in (signal.SIGTERM, signal.SIGINT):
                with self.subTest(runner=runner, mode=mode, signal=sig):
                    self.cancel_probe(runner, mode, sig)

    def cancel_probe(self, runner, mode, sig):
        with tempfile.TemporaryDirectory(prefix="m42-cancel-test-") as directory:
            work = Path(directory).resolve()
            app = work / "app"
            (app / "public").mkdir(parents=True)
            (app / "router.php").write_text("""<?php
file_put_contents(__DIR__ . '/owned-pid', (string) getmypid());
echo '{"app":"Sloyka"}';
""")
            (app / "bake").write_text("""<?php
$port = substr($argv[2], strlen('--port='));
pcntl_exec(PHP_BINARY, ['-S', '127.0.0.1:' . $port, '-t', __DIR__, __DIR__ . '/router.php']);
""")
            probe = r'''
import os,sys,time
from pathlib import Path
path=Path(sys.argv[1])
app=Path(sys.argv[2])
mode=sys.argv[3]
source=path.read_text()
marker=source.rindex('if __name__')
body="""
def main():
    def ready(origin):
        (app / 'ready').write_text(origin)
        time.sleep(20)
    if mode == 'serve':
        with serve(app, os.environ.copy(), 'php') as origin:
            ready(origin)
    else:
        helper = bake_server if 'bake_server' in globals() else V['bake_server']
        helper(app, os.environ.copy(), False, on_ready=ready)
"""
exec(compile(source[:marker]+body+source[marker:], str(path), 'exec'),
     {'__file__':str(path),'__name__':'__main__','app':app,'mode':mode})
'''
            # Use an isolated verifier group, as the outer strict runner does.
            child = None
            try:
                with M1["owned_group"](
                    [sys.executable, "-B", "-c", probe, str(HERE / runner), str(app), mode],
                    cwd=ROOT, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                    cleanup_grace=15,
                ) as proc:
                    deadline = time.monotonic() + 10
                    while not (app / "ready").is_file() and time.monotonic() < deadline:
                        self.assertIsNone(proc.poll(), "Probe exited before readiness")
                        time.sleep(.05)
                    self.assertTrue((app / "ready").is_file())
                    child = int((app / "owned-pid").read_text())
                    origin = (app / "ready").read_text()
                    self.assertEqual(child, os.getpgid(child))
                    os.killpg(proc.pid, sig)
                    proc.wait(timeout=10)
                    with socket.socket() as sock:
                        sock.settimeout(.5)
                        self.assertNotEqual(0, sock.connect_ex(("127.0.0.1", int(origin.rsplit(":", 1)[1]))),
                                            "Owned PHP listener survived cancellation")
                    self.assertEqual(128 + sig, proc.returncode)
            finally:
                # A deliberately broken verifier may leave its test server.
                # This marker is written only by our disposable PHP fixture.
                if child is None and (app / "owned-pid").exists():
                    child = int((app / "owned-pid").read_text())
                if child is not None:
                    try:
                        if os.getpgid(child) == child and os.getsid(child) == child:
                            os.killpg(child, signal.SIGKILL)
                    except ProcessLookupError:
                        pass



if __name__ == "__main__":
    M1["run_cli"](unittest.main)
