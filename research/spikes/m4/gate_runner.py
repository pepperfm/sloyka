"""Run nested gates without killing their disposable-resource cleanup."""
import signal
import subprocess
import time


class RunnerShutdownUnconfirmed(RuntimeError):
    """The child did not confirm exit; never escalate to SIGKILL."""


def confirm_report(stderr):
    # The disposable cluster deliberately retains its data on unconfirmed stop.
    # Do not mistake exit of the Python parent for successful cluster cleanup.
    if any(line.startswith((
        "RuntimeError: Postgres shutdown not confirmed;",
        "RuntimeError: Postgres still running;",
    )) for line in stderr.splitlines()):
        raise RunnerShutdownUnconfirmed("Nested gate reported unconfirmed PostgreSQL shutdown")


def run_gate(argv, *, timeout=120, grace=60):
    signals = (signal.SIGTERM, signal.SIGINT)
    previous = {sig: signal.getsignal(sig) for sig in signals}
    cancelled = False
    child = None
    collected = False

    def cancel(_signum, _frame):
        nonlocal cancelled
        cancelled = True

    try:
        # Flag-only cancellation: no exception between spawn and ownership,
        # or while waiting for the child's own resource cleanup.
        for sig in signals:
            signal.signal(sig, cancel)
        if cancelled:
            raise KeyboardInterrupt("Nested gate cancelled before launch")
        child = subprocess.Popen(
            argv, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
            text=True, start_new_session=True,
        )
        deadline = time.monotonic() + timeout
        while True:
            if cancelled:
                raise KeyboardInterrupt("Nested gate cancelled")
            remaining = deadline - time.monotonic()
            if remaining <= 0:
                raise subprocess.TimeoutExpired(argv, timeout)
            try:
                stdout, stderr = child.communicate(timeout=min(remaining, 0.2))
            except subprocess.TimeoutExpired:
                continue
            collected = True
            confirm_report(stderr)
            if cancelled:
                raise KeyboardInterrupt("Nested gate cancelled")
            return subprocess.CompletedProcess(argv, child.returncode, stdout, stderr)
    finally:
        try:
            if child is not None and not collected:
                try:
                    if child.poll() is None:
                        child.terminate()
                    _, stderr = child.communicate(timeout=grace)
                    confirm_report(stderr)
                    if child.poll() is None:
                        raise RuntimeError("Nested gate still running")
                except RunnerShutdownUnconfirmed:
                    raise
                except BaseException:
                    # Killing the runner could strand the separately owned PostgreSQL.
                    raise RunnerShutdownUnconfirmed(
                        "Nested gate shutdown not confirmed; inspect owned resources"
                    ) from None
        finally:
            for sig, handler in previous.items():
                signal.signal(sig, handler)
