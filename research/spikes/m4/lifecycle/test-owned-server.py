"""Regression checks for SAPI cancellation. Only owned child processes are touched."""
import os
import http.client
import time
from pathlib import Path
import signal
import socket
import subprocess
import tempfile
import unittest
from unittest.mock import Mock, patch

from owned_server import owned_server, ShutdownUnconfirmed


class ServerTest(unittest.TestCase):
    def test_real_sigterm_stops_php(self):
        before = {s: signal.getsignal(s) for s in (signal.SIGTERM, signal.SIGINT)}
        with tempfile.TemporaryDirectory() as root:
            with socket.socket() as reservation:
                reservation.bind(("127.0.0.1", 0))
                port = reservation.getsockname()[1]
            Path(root, 'probe.txt').write_text('owned probe')
            child = None
            try:
                with self.assertRaises(KeyboardInterrupt):
                    with owned_server(["php", "-S", f"127.0.0.1:{port}"], cwd=root, env=dict(os.environ)) as proc:
                        child = proc
                        deadline = time.monotonic() + 5
                        while True:
                            self.assertIsNone(child.poll(), "Owned PHP exited before readiness")
                            conn = http.client.HTTPConnection("127.0.0.1", port, timeout=1)
                            try:
                                conn.request("GET", "/probe.txt")
                                response = conn.getresponse()
                                self.assertEqual((response.status, response.read()), (200, b"owned probe"))
                                break
                            except OSError:
                                if time.monotonic() >= deadline:
                                    self.fail("Owned PHP did not start")
                                time.sleep(.05)
                            finally:
                                conn.close()
                        os.kill(os.getpid(), signal.SIGTERM)
                self.assertIsNotNone(child)
                self.assertIsNotNone(child.poll())
            finally:
                # Emergency teardown owned by this test, even on regression.
                if child is not None and child.poll() is None:
                    child.kill()
                    child.wait(timeout=5)
        self.assertEqual(before, {s: signal.getsignal(s) for s in before})

    def test_cancel_during_spawn(self):
        proc = Mock()
        proc.poll.side_effect = [None, 0]
        def spawn(*args, **kwargs):
            self.assertNotIn("PHP_CLI_SERVER_WORKERS", kwargs["env"])
            os.kill(os.getpid(), signal.SIGTERM)
            return proc
        with patch("owned_server.subprocess.Popen", side_effect=spawn):
            with self.assertRaises(KeyboardInterrupt):
                with owned_server(["php"], cwd=".", env={"PHP_CLI_SERVER_WORKERS": "4"}):
                    self.fail("Cancelled launch reached body")
        proc.terminate.assert_called_once()
        proc.wait.assert_called_once_with(timeout=5)

    def test_repeat_cancel_during_cleanup(self):
        proc = Mock()
        proc.poll.side_effect = [None, 0]
        def wait(timeout):
            os.kill(os.getpid(), signal.SIGTERM)
            os.kill(os.getpid(), signal.SIGINT)
            return 0
        proc.wait.side_effect = wait
        with patch("owned_server.subprocess.Popen", return_value=proc):
            with self.assertRaises(KeyboardInterrupt):
                with owned_server(["php"], cwd=".", env={}):
                    pass
        proc.terminate.assert_called_once()
        proc.wait.assert_called_once_with(timeout=5)

    def test_shutdown_timeout_escalates_and_reports(self):
        proc = Mock()
        proc.poll.return_value = None
        proc.wait.side_effect = subprocess.TimeoutExpired("php", 5)
        with patch("owned_server.subprocess.Popen", return_value=proc):
            with self.assertRaises(ShutdownUnconfirmed):
                with owned_server(["php"], cwd=".", env={}):
                    pass
        proc.terminate.assert_called_once()
        proc.kill.assert_called_once()


if __name__ == "__main__":
    unittest.main()
