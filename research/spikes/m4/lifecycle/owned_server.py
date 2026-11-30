"""Own a single SAPI subprocess; defer cancellation across spawn and cleanup."""
from contextlib import contextmanager
import signal
import subprocess


class ShutdownUnconfirmed(RuntimeError):
    pass


@contextmanager
def owned_server(argv, *, cwd, env):
    signals = (signal.SIGTERM, signal.SIGINT)
    previous = {sig: signal.getsignal(sig) for sig in signals}
    proc = None
    deferred = True
    cancelled = False
    completed = False

    def cancel(_signum, _frame):
        nonlocal cancelled
        cancelled = True
        if not deferred:
            raise KeyboardInterrupt("SAPI cancelled")

    try:
        for sig in signals:
            signal.signal(sig, cancel)
        # No worker children: the foreground PHP process is the owned resource.
        environment = dict(env)
        environment.pop("PHP_CLI_SERVER_WORKERS", None)
        proc = subprocess.Popen(
            argv, cwd=cwd, env=environment, stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL, start_new_session=True,
        )
        deferred = False
        if cancelled:
            raise KeyboardInterrupt("SAPI cancelled during launch")
        yield proc
        completed = True
    finally:
        deferred = True
        try:
            if proc is not None:
                try:
                    if proc.poll() is None:
                        proc.terminate()
                        try:
                            proc.wait(timeout=5)
                        except subprocess.TimeoutExpired:
                            proc.kill()
                            proc.wait(timeout=5)
                    if proc.poll() is None:
                        raise RuntimeError("Owned SAPI still running")
                except BaseException as error:
                    raise ShutdownUnconfirmed("SAPI shutdown not confirmed") from error
        finally:
            for sig, handler in previous.items():
                signal.signal(sig, handler)
        if completed and cancelled:
            raise KeyboardInterrupt("SAPI cancelled during cleanup")
