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


def failure_summary(result):
    """Bounded diagnostic without copying child output or private endpoints."""
    import re
    combined = result.stdout + "\n" + result.stderr
    if re.search(r"curl error|could not be fully loaded|may be out of date|Could not resolve host|connection timed out|failed to download", combined, re.I):
        category = "registry/network failure"
    elif "No space left on device" in combined:
        category = "disk space"
    elif re.search(r"security vulnerabilit(?:y|ies)|security advisor(?:y|ies)", combined, re.I) and not re.search(r"No security vulnerability advisories found", combined):
        category = "security audit failure"
    else:
        category = "child failure"
    commands = re.findall(r"^.*? \| (composer (?:--no-cache )?(?:validate|install|check-platform-reqs|audit)|bun (?:install|audit|run (?:build|typecheck))|php bin/types-generate)(?: [^\n]*?)? \| exit ([1-9]\d*)$", combined, re.M)
    final = result.stderr.rstrip().splitlines()[-1:] or [""]
    spike = re.fullmatch(r"RuntimeError: (composer (?:validate|install|check-platform-reqs|audit)(?: [a-z-]+)?)(?: exited |: exit )(\d+), expected (\d+)", final[0])
    nested = re.fullmatch(r"RuntimeError: (Identity mutant not rejected as intended|Early failure mutant not rejected as intended): (registry/network failure|disk space|security audit failure|child failure)(; composer (?:validate|install|check-platform-reqs|audit)(?: [a-z-]+)? exit [0-9]+, expected [0-9]+)?", final[0])
    if nested:
        return nested[1] + ": " + nested[2] + (nested[3] or "")
    if spike:
        return f"{category}; {spike[1]} exit {spike[2]}, expected {spike[3]}"
    if commands:
        command, code = commands[-1]
        return f"{category}; last failing command {command}, exit {code}"
    return category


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
