"""Focused verification-runner regressions (temporary fixtures only)."""
from pathlib import Path
import runpy
import socket
import subprocess
import tempfile
import time
import unittest

runner = runpy.run_path(str(Path(__file__).with_name("verify-clean.py")))

class RunnerTest(unittest.TestCase):
    def test_copy_excludes_local_state_and_symlinks(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            source = root / "source"
            nested = source / "nested"
            nested.mkdir(parents=True)
            outside = root / "outside"
            outside.mkdir()
            (outside / "sentinel").write_text("fixture only")
            (source / "source-link").symlink_to(outside, target_is_directory=True)
            (nested / "file-link").symlink_to(outside / "sentinel")
            for name in (".env", ".env.local", "auth.json", "x.tmp", "x.draft"):
                (nested / name).write_text("dummy")
            (nested / "keep.php").write_text("<?php")
            dest = root / "copy"
            runner["copy_fixtures"](source, dest)
            self.assertEqual(["nested", "nested/keep.php"],
                             sorted(str(p.relative_to(dest)) for p in dest.rglob("*")))

    def test_timeout_stops_owned_php_server(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            # A deliberately stalled SAPI driver; PHP belongs to this test's
            # process group. Its port is published only after it accepts TCP.
            (root / "verify-sapi.py").write_text(
                "import socket, subprocess, time\n"
                "from pathlib import Path\n"
                "with socket.socket() as s:\n"
                "    s.bind(('127.0.0.1', 0)); port = s.getsockname()[1]\n"
                "p = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}'], "
                "stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)\n"
                "for _ in range(100):\n"
                "    try:\n"
                "        with socket.create_connection(('127.0.0.1', port), timeout=.05): pass\n"
                "        break\n"
                "    except OSError: time.sleep(.02)\n"
                "else: raise RuntimeError('server not ready')\n"
                "Path('ready').write_text(str(port))\n"
                "time.sleep(60)\n"
            )
            with self.assertRaises(subprocess.TimeoutExpired):
                runner["run_sapi"](root, timeout=3)
            self.assertTrue((root / "ready").exists(), "PHP did not start before timeout")
            port = int((root / "ready").read_text())
            for _ in range(30):
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=.1):
                        pass
                except OSError:
                    break
                time.sleep(.05)
            else:
                self.fail("Owned PHP server still accepts connections after timeout")

if __name__ == "__main__":
    unittest.main()
