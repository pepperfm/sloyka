"""Regression tests for the nested mutation runner; no database required."""
import os
from pathlib import Path
import signal
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import Mock, patch

from gate_runner import run_gate, RunnerShutdownUnconfirmed, failure_summary


CHILD = """
import pathlib, signal, sys, time
root = pathlib.Path(sys.argv[1])
def cancel(*args):
    raise KeyboardInterrupt
signal.signal(signal.SIGTERM, cancel)
try:
    (root / 'ready').touch()
    time.sleep(60)
finally:
    time.sleep(.1)
    (root / 'cleaned').touch()
"""


class GateRunnerTest(unittest.TestCase):
    def test_timeout_executes_real_child_cleanup(self):
        before = {s: signal.getsignal(s) for s in (signal.SIGTERM, signal.SIGINT)}
        with tempfile.TemporaryDirectory() as root:
            with self.assertRaises(subprocess.TimeoutExpired):
                run_gate([sys.executable, "-c", CHILD, root], timeout=2, grace=5)
            self.assertTrue(Path(root, "ready").exists())
            self.assertTrue(Path(root, "cleaned").exists())
        self.assertEqual(before, {s: signal.getsignal(s) for s in before})

    def test_cancel_during_spawn_is_forwarded_after_ownership(self):
        proc = Mock()
        proc.poll.side_effect = [None, 0]
        proc.communicate.return_value = ("", "")
        def spawn(*args, **kwargs):
            self.assertTrue(kwargs["start_new_session"])
            os.kill(os.getpid(), signal.SIGTERM)
            return proc
        with patch("gate_runner.subprocess.Popen", side_effect=spawn):
            with self.assertRaises(KeyboardInterrupt):
                run_gate(["runner"])
        proc.terminate.assert_called_once()
        proc.communicate.assert_called_once_with(timeout=60)
        proc.kill.assert_not_called()

    def test_repeated_cancel_does_not_interrupt_grace_period(self):
        proc = Mock()
        proc.poll.side_effect = [None, 0]
        def communicate(timeout):
            os.kill(os.getpid(), signal.SIGTERM)
            os.kill(os.getpid(), signal.SIGINT)
            return ("", "")
        proc.communicate.side_effect = communicate
        with patch("gate_runner.subprocess.Popen", return_value=proc):
            with self.assertRaises(subprocess.TimeoutExpired):
                run_gate(["runner"], timeout=0)
        proc.terminate.assert_called_once()
        proc.communicate.assert_called_once_with(timeout=60)
        proc.kill.assert_not_called()

    def test_unconfirmed_shutdown_never_kills_runner(self):
        proc = Mock()
        proc.poll.return_value = None
        proc.communicate.side_effect = subprocess.TimeoutExpired("runner", 5)
        with patch("gate_runner.subprocess.Popen", return_value=proc):
            with self.assertRaises(RunnerShutdownUnconfirmed):
                run_gate(["runner"], timeout=0, grace=5)
        proc.terminate.assert_called_once()
        proc.kill.assert_not_called()

    def test_child_reports_unconfirmed_postgres_shutdown(self):
        message = "RuntimeError: Postgres shutdown not confirmed; retained owned directory: example"
        with self.assertRaises(RunnerShutdownUnconfirmed):
            run_gate([sys.executable, "-c", "import sys; print(sys.argv[1], file=sys.stderr); sys.exit(1)", message])

    def test_failure_summary_never_copies_private_output(self):
        result = subprocess.CompletedProcess([], 1, "tasks | composer --no-cache audit --locked | exit 100\ncurl error 28 private-value", "Traceback secret-value")
        self.assertEqual(failure_summary(result), "registry/network failure; last failing command composer --no-cache audit, exit 100")
        self.assertNotIn("private-value", failure_summary(result))
        result = subprocess.CompletedProcess([], 1, "", "RuntimeError: composer audit exited 100, expected 0")
        self.assertEqual(failure_summary(result), "child failure; composer audit exit 100, expected 0")

    def test_normal_exit_preserves_captured_result(self):
        result = run_gate([sys.executable, "-c", "import sys; print('out'); print('err', file=sys.stderr); sys.exit(3)"])
        self.assertEqual((result.returncode, result.stdout.strip(), result.stderr.strip()), (3, "out", "err"))


if __name__ == "__main__":
    unittest.main()
