"""Regression tests for disposable cluster cleanup (no real PostgreSQL in mock cases)."""
import os
from pathlib import Path
import shutil
import signal
import subprocess
import unittest
from unittest.mock import Mock, patch

from cluster import Cluster, disposable


class CleanupTest(unittest.TestCase):
    def test_shutdown_timeout_preserves_owned_directory(self):
        proc = Mock()
        proc.poll.return_value = None
        proc.wait.side_effect = subprocess.TimeoutExpired("postgres", 10)
        root = None
        try:
            with patch.object(Cluster, "start", lambda c: setattr(c, "proc", proc)), patch.object(Cluster, "provision"):
                with self.assertRaises((RuntimeError, subprocess.TimeoutExpired)):
                    with disposable() as cluster:
                        root = cluster.root
            self.assertIsNotNone(root)
            self.assertTrue(root.exists())
        finally:
            # The mocked process never existed, so this test owns and can remove its directory.
            if root is not None and root.exists():
                shutil.rmtree(root)

    def test_repeat_cancel_cannot_interrupt_cleanup(self):
        proc = Mock()
        proc.poll.side_effect = [None, 0, 0, 0]
        def wait(timeout):
            os.kill(os.getpid(), signal.SIGTERM)
            os.kill(os.getpid(), signal.SIGINT)
            return 0
        proc.wait.side_effect = wait
        previous = (signal.getsignal(signal.SIGTERM), signal.getsignal(signal.SIGINT))
        with patch.object(Cluster, "start", lambda c: setattr(c, "proc", proc)), patch.object(Cluster, "provision"):
            with disposable() as cluster:
                root = cluster.root
        self.assertFalse(root.exists())
        self.assertEqual(previous, (signal.getsignal(signal.SIGTERM), signal.getsignal(signal.SIGINT)))


if __name__ == "__main__":
    unittest.main()
