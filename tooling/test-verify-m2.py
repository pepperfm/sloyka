"""M2-specific negative controls. All mutations stay in temporary copies."""
from contextlib import contextmanager
import json
import os
import signal
import socket
import subprocess
import sys
import time
from pathlib import Path
import runpy
import tempfile
import unittest

GATE = runpy.run_path(str(Path(__file__).with_name("verify-m2.py")))
M1 = GATE["M1"]


class GateTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory(prefix="m2-negative-")
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)

    def test_runner_ports_are_distinct_and_not_already_bound(self):
        with socket.socket() as occupied:
            occupied.bind(("127.0.0.1", 0))
            php, vite = GATE["select_ports"]()
            self.assertNotEqual(php, vite)
            self.assertNotIn(occupied.getsockname()[1], (php, vite))
            for port in (php, vite):
                self.assertGreater(port, 1023)
                GATE["port_free"](port)

    def test_frontend_local_manifest_drift(self):
        M1["copy_source"](self.root)
        for consumer in (GATE["FRONTEND"], M1["TASKS"]):
            M1["verify_manifest_paths"](self.root / consumer, self.root)
        path = self.root / "packages/sloyka-frontend/composer.json"
        data = json.loads(path.read_text())
        data["require"]["symfony/console"] = "^8.2"
        path.write_text(json.dumps(data))
        for consumer in (GATE["FRONTEND"], M1["TASKS"]):
            with self.subTest(consumer=consumer), self.assertRaisesRegex(AssertionError, "sloyka-frontend.*require"):
                M1["verify_manifest_paths"](self.root / consumer, self.root)

    def test_forbidden_frontend_session_import(self):
        M1["copy_source"](self.root)
        path = self.root / "packages/sloyka-frontend/src/Page.php"
        path.write_text(path.read_text() + "\nuse Sloyka\\Session\\SessionModule;\n")
        with self.assertRaisesRegex(AssertionError, "Forbidden import"):
            M1["verify_architecture"](self.root)

    def assets(self):
        public = self.root / "public"
        build = public / "build"
        (build / ".vite").mkdir(parents=True)
        (build / "assets").mkdir()
        (public / "index.php").write_text("<?php")
        entry = build / "assets/app.js"
        entry.write_text("export default 1")
        (build / ".vite/manifest.json").write_text(json.dumps({
            "src/app.ts": {"isEntry": True, "file": "assets/app.js"}
        }))
        expected = GATE["snapshot_assets"](build)
        GATE["verify_public"](self.root, expected)
        return build, entry, expected

    def test_missing_asset(self):
        build, entry, _ = self.assets()
        entry.unlink()
        with self.assertRaisesRegex(AssertionError, "Missing production asset"):
            GATE["snapshot_assets"](build)

    def test_stale_asset(self):
        _, entry, expected = self.assets()
        entry.write_text("export default 2")
        with self.assertRaisesRegex(AssertionError, "Stale or changed"):
            GATE["verify_public"](self.root, expected)

    def test_private_public_file(self):
        _, _, expected = self.assets()
        (self.root / "public/sess_fixture").write_text("not a real session")
        with self.assertRaisesRegex(AssertionError, "Unexpected public/session file"):
            GATE["verify_public"](self.root, expected)

    def test_zero_skipped_browser_report(self):
        report = self.root / "report.json"
        for counts in ((0, 0), (0, 1)):
            report.write_text(json.dumps({
                "stats": {"expected": counts[0], "unexpected": 0, "flaky": 0, "skipped": counts[1]},
                "errors": [], "suites": []
            }))
            with self.assertRaisesRegex(AssertionError, "Mandatory browser test result mismatch"):
                GATE["report_contract"](report, {"mandatory"})

def fixture_command(mode, root, port=0):
    return [sys.executable, "-B", str(Path(__file__).resolve()), "--fixture", mode, str(root), str(port)]


def fixture(mode, root, port):
    if mode.startswith("http-"):
        if mode == "http-ignore":
            signal.signal(signal.SIGTERM, signal.SIG_IGN)
        elif mode == "http-stubborn":
            signal.signal(signal.SIGTERM, lambda *_: (root / "cleanup-started").touch())
        from http.server import BaseHTTPRequestHandler, HTTPServer

        class Handler(BaseHTTPRequestHandler):
            def do_GET(self):
                self.send_response(200)
                self.end_headers()

            def log_message(self, *_):
                pass

        with HTTPServer(("127.0.0.1", port), Handler) as server:
            marker = root / (mode + ".json")
            temporary = marker.with_suffix(".tmp")
            temporary.write_text(json.dumps({"pid": os.getpid(), "port": server.server_port}))
            temporary.replace(marker)
            server.serve_forever()
        return

    if mode in ("timeout", "cancel-cleanup"):
        try:
            nested = "nested-stubborn" if mode == "cancel-cleanup" else "nested"
            M1["run"](root, fixture_command(nested, root), os.environ.copy(),
                      timeout=3, cleanup_grace=15)
        except subprocess.TimeoutExpired:
            raise SystemExit(124) from None
        raise AssertionError("Expected nested timeout")

    with tempfile.TemporaryDirectory(dir=root, prefix="owned-") as directory:
        (root / "workspace").write_text(directory)
        work = Path(directory)
        if mode == "force-timeout":
            try:
                M1["run"](work, fixture_command("http-ignore", root), os.environ.copy(),
                          timeout=2, cleanup_grace=.2)
            except subprocess.TimeoutExpired:
                raise SystemExit(124) from None
            raise AssertionError("Expected forced timeout")
        elif mode == "spawn-cancel":
            # Deliver a real signal after fork/exec, before Popen returns to
            # owned_group. The acquired process must still be cleaned up.
            original = subprocess.Popen

            def spawn(*args, **kwargs):
                proc = original(*args, **kwargs)
                deadline = time.monotonic() + 5
                while not (root / "http-spawn.json").exists():
                    if proc.poll() is not None or time.monotonic() >= deadline:
                        proc.kill()
                        proc.wait(timeout=3)
                        raise RuntimeError("Spawn fixture not ready")
                    time.sleep(.025)
                os.kill(os.getpid(), signal.SIGTERM)
                return proc

            subprocess.Popen = spawn
            try:
                M1["run"](work, fixture_command("http-spawn", root), os.environ.copy())
            finally:
                subprocess.Popen = original
        elif mode in ("nested", "nested-stubborn"):
            name = "http-stubborn" if mode == "nested-stubborn" else "http-nested"
            M1["run"](work, fixture_command(name, root), os.environ.copy(), timeout=60, cleanup_grace=1.5)
        elif mode == "cancel":
            with GATE["server"](work, fixture_command("http-server", root, port),
                                os.environ.copy(), port, "/"):
                M1["run"](work, fixture_command("http-command", root), os.environ.copy(), timeout=60)
        else:
            raise AssertionError("Unknown fixture mode")


def listening(port):
    with socket.socket() as sock:
        sock.settimeout(.2)
        return sock.connect_ex(("127.0.0.1", port)) == 0


class ProcessTest(unittest.TestCase):
    def setUp(self):
        directory = tempfile.TemporaryDirectory(prefix="m2-process-test-")
        self.addCleanup(directory.cleanup)
        self.root = Path(directory.name)

    @contextmanager
    def launch(self, mode, port=0):
        # unittest can bypass addCleanup on KeyboardInterrupt. Lexical ownership
        # keeps the fixture alive only for the duration of this test.
        try:
            with M1["owned_group"](fixture_command(mode, self.root, port),
                                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                                   cleanup_grace=20) as proc:
                yield proc
        finally:
            # Fallback for a deliberately broken nested runner; marker files
            # identify only the HTTP fixtures created by this test.
            with M1["defer_cancellation"]():
                for marker in self.root.glob("http-*.json"):
                    data = json.loads(marker.read_text())
                    if listening(data["port"]):
                        try:
                            os.killpg(data["pid"], signal.SIGKILL)
                        except ProcessLookupError:
                            pass

    def ready(self, proc, name):
        marker = self.root / (name + ".json")
        deadline = time.monotonic() + 8
        while time.monotonic() < deadline:
            self.assertIsNone(proc.poll(), "Fixture exited before readiness")
            if marker.exists():
                data = json.loads(marker.read_text())
                if listening(data["port"]):
                    return data["port"]
            time.sleep(.025)
        self.fail("Fixture readiness timeout: " + name)

    def assert_clean(self, ports):
        for port in ports:
            self.assertFalse(listening(port), f"Owned listener leaked on {port}")
        workspace = Path((self.root / "workspace").read_text())
        self.assertFalse(workspace.exists(), "Owned temporary workspace leaked")

    def test_nested_runner_timeout(self):
        with self.launch("timeout") as proc:
            port = self.ready(proc, "http-nested")
            self.assertEqual(proc.wait(timeout=18), 124)
            self.assert_clean([port])

    def test_cancel_during_nested_timeout_cleanup(self):
        with self.launch("cancel-cleanup") as proc:
            port = self.ready(proc, "http-stubborn")
            deadline = time.monotonic() + 8
            while not (self.root / "cleanup-started").exists():
                self.assertIsNone(proc.poll(), "Fixture exited before cleanup")
                self.assertLess(time.monotonic(), deadline, "Cleanup readiness timeout")
                time.sleep(.025)
            proc.terminate()
            self.assertEqual(proc.wait(timeout=15), 143)
            self.assert_clean([port])

    def test_timeout_forces_uncooperative_child(self):
        with self.launch("force-timeout") as proc:
            port = self.ready(proc, "http-ignore")
            self.assertEqual(proc.wait(timeout=10), 124)
            self.assert_clean([port])

    def test_cancel_during_spawn(self):
        with self.launch("spawn-cancel") as proc:
            self.assertEqual(proc.wait(timeout=10), 143)
            marker = json.loads((self.root / "http-spawn.json").read_text())
            self.assert_clean([marker["port"]])


    def test_cancel_unittest_runner(self):
        # Exercise the actual CLI/unittest boundary, not just fixture().
        args = [sys.executable, "-B", str(Path(__file__).resolve()),
                "ProcessTest.test_nested_runner_timeout"]
        data = None
        try:
            with M1["owned_group"](args, env=dict(os.environ, TMPDIR=str(self.root)),
                                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                                   cleanup_grace=25) as proc:
                deadline = time.monotonic() + 8
                while time.monotonic() < deadline:
                    self.assertIsNone(proc.poll(), "Test runner exited before readiness")
                    markers = list(self.root.glob("m2-process-test-*/http-nested.json"))
                    if markers:
                        data = json.loads(markers[0].read_text())
                        if listening(data["port"]):
                            break
                    time.sleep(.025)
                else:
                    self.fail("Nested unittest listener readiness timeout")
                proc.terminate()
                self.assertEqual(proc.wait(timeout=25), 143)
                self.assertFalse(listening(data["port"]), "Cancelled unittest leaked listener")
                self.assertFalse(markers[0].parent.exists(), "Cancelled unittest leaked workspace")
        finally:
            # Retain fixture identity even if a broken unittest deletes its marker.
            if data is not None and listening(data["port"]):
                try:
                    os.killpg(data["pid"], signal.SIGKILL)
                except ProcessLookupError:
                    pass


    def test_cancel_active_command_and_server(self):
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        with self.launch("cancel", port) as proc:
            server_port = self.ready(proc, "http-server")
            command_port = self.ready(proc, "http-command")
            proc.terminate()
            self.assertEqual(proc.wait(timeout=15), 143)
            self.assert_clean([server_port, command_port])


if __name__ == "__main__":
    if len(sys.argv) == 5 and sys.argv[1] == "--fixture":
        M1["run_cli"](lambda: fixture(sys.argv[2], Path(sys.argv[3]), int(sys.argv[4])))
    else:
        M1["run_cli"](unittest.main)
