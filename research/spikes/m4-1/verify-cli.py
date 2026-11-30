#!/usr/bin/env python3
"""Real PTY, dumb terminal and noninteractive installer CLI spike."""
import errno
import fcntl
import json
import os
from pathlib import Path
import pty
import re
import runpy
import select
import shutil
import signal
import struct
import subprocess
import tempfile
import termios
import time

ROOT = Path(__file__).resolve().parents[3]
SOURCE = Path(__file__).with_name("cli")


def require(ok, message):
    if not ok:
        raise RuntimeError(message)


def execute(args, cwd, env, expected=0, timeout=30):
    p = subprocess.run(args, cwd=cwd, env=env, stdin=subprocess.DEVNULL,
                       stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=timeout)
    require(p.returncode == expected, f"{args[0]} {args[1]} expected={expected} actual={p.returncode}\n{p.stdout.decode(errors='replace')[-1000:]}")
    return p.stdout.decode(errors="replace")


def terminal(app, env, args, actions, expected=0, term="xterm-256color", columns=80, php="php", program="probe.php"):
    pid, fd = pty.fork()
    if pid == 0:
        os.chdir(app)
        os.execvpe(php, [php, program, *args], {**env, "TERM": term, "COLUMNS": str(columns)})
    data = b""
    step = 0
    cursor = 0
    status = None
    try:
        fcntl.ioctl(fd, termios.TIOCSWINSZ, struct.pack("HHHH", 24, columns, 0, 0))
        deadline = time.monotonic() + 12
        while time.monotonic() < deadline:
            if select.select([fd], [], [], 0.1)[0]:
                try:
                    chunk = os.read(fd, 8192)
                except OSError as error:
                    if error.errno == errno.EIO:
                        chunk = b""
                    else:
                        raise
                data += chunk
            if step < len(actions):
                marker, action = actions[step]
                if re.search(marker, data[cursor:]):
                    if action in ("SIGINT", "SIGTERM"):
                        os.kill(pid, getattr(signal, action))
                    else:
                        os.write(fd, action)
                    cursor = len(data)
                    step += 1
            done, raw = os.waitpid(pid, os.WNOHANG)
            if done:
                status = os.waitstatus_to_exitcode(raw)
                break
        require(status == expected and step == len(actions),
                f"PTY status={status}, expected={expected}, steps={step}/{len(actions)}, tail={data[-700:]!r}")
        return data
    finally:
        if status is None:
            # The controlled probe prints its own isolated child group after handshake.
            match = re.search(rb"CHILD (\d+)", data)
            if match:
                group = int(match.group(1))
                try:
                    if os.getpgid(group) == group and os.getsid(group) == group:
                        os.killpg(group, signal.SIGKILL)
                except ProcessLookupError:
                    pass
            try:
                os.killpg(pid, signal.SIGKILL)
            except ProcessLookupError:
                pass
            os.waitpid(pid, 0)
        os.close(fd)


def main():
    with tempfile.TemporaryDirectory(prefix="sloyka-cli-") as directory:
        app = Path(directory).resolve()
        for filename in ("composer.json", "composer.lock", "probe.php", "OwnedProcess.php"):
            shutil.copyfile(SOURCE / filename, app / filename)
        env = runpy.run_path(str(ROOT / "tooling/sloyka-composer-env.py"))["isolated_composer"](ROOT, app / "home")
        execute(["composer", "install", "--no-interaction", "--no-plugins", "--no-scripts",
                 "--no-progress", "--prefer-dist"], app, env)
        execute(["composer", "validate", "--strict", "--no-interaction"], app, env)
        print("CLI standalone lock install PASS", flush=True)
        for args, code, marker in [
            (["--help"], 0, "Usage:"),
            (["--version"], 0, "0.1.0"),
            (["new", "--no-interaction"], 2, "Non-interactive mode requires"),
            (["new", "my-app", "--preset=vue", "--yes", "--no-interaction"], 0, "PROBE_OK"),
            (["new", "Bad!", "--preset=vue", "--yes", "--no-interaction"], 2, "Non-interactive mode requires"),
            (["new", "my-app", "--preset=http", "--yes", "--no-interaction", "--probe=fail"], 1, "CHILD_FAILED 7"),
        ]:
            out = execute(["php", "probe.php", *args], app, env, code)
            require(marker in out, f"Missing marker: {marker}")
        print("Help/version, explicit no-TTY choices, invalid input and child exit PASS", flush=True)
        php85 = os.environ.get("SLOYKA_PHP85", "/opt/homebrew/opt/php@8.5/bin/php")
        require(Path(php85).is_file(), "Set SLOYKA_PHP85 to a PHP 8.5 binary")
        out = terminal(app, env, ["new"], [(b"Project name", b"my-app\r"),
            (b"Choose a preset", b"\x1b[B"), (rb"Vue \+ Nuxt UI", b"\r"),
            (b"Create project", b"\r")], columns=44, php=php85)
        require(b"SELECTED my-app vue" in out and b"PROBE_OK" in out and "🥐".encode() in out, "Rich PTY choice/UTF-8 failed")
        require(b"Deprecated" not in out, "Rich PTY emitted deprecation")
        print("PHP 8.5 rich PTY (44 columns), UTF-8, text/select/confirm and progress PASS", flush=True)
        out = terminal(app, env, ["new"], [(b"Project name", b"\x03")], expected=130, php=php85)
        require(b"Cancelled" in out, "Missing cancellation message")
        print("Prompt Ctrl+C PASS", flush=True)
        out = terminal(app, env, ["new"], [(b"Project name", b"my-app\n"),
            (b"Choose a preset", b"vue\n"), (b"Create project", b"yes\n")])
        require(b"SELECTED my-app vue" in out and b"PROBE_OK" in out and b"Deprecated" not in out, "PHP 8.6 fallback failed")
        print("PHP 8.6 ANSI terminal fallback PASS (no deprecation)", flush=True)
        for term in ("xterm-256color", "dumb"):
            out = terminal(app, env, ["new"], [(b"Project name", b"\x03")],
                           expected=130, term=term)
            require(b"Cancelled." in out and b"CHILD " not in out, "Fallback Ctrl+C failed")
        print("PHP 8.6 and TERM=dumb prompt Ctrl+C PASS", flush=True)
        for cancellation, probe, expected, marker in [
            ("SIGINT", "slow", 130, rb"CHILD \d+"),
            ("SIGINT", "tree", 130, rb"DESCENDANT \d+"),
            ("SIGTERM", "tree", 130, rb"DESCENDANT \d+"),
            (None, "timeout", 124, None),
        ]:
            actions = [(marker, cancellation)] if cancellation else []
            out = terminal(app, env, ["new", "my-app", "--preset=http", "--yes", "--probe=" + probe],
                           actions, expected=expected)
            require(b"CHILD_TIMEOUT" in out if expected == 124 else b"Cancelled." in out, "Wrong failure marker")
            child = int(re.search(rb"CHILD (\d+)", out).group(1))
            require(probe == "slow" or re.search(rb"DESCENDANT \d+", out), "Missing descendant fixture")
            try:
                os.killpg(child, 0)
            except ProcessLookupError:
                pass
            else:
                raise RuntimeError("Owned process group survived cancellation/timeout")
            print(f"{probe} {cancellation or 'timeout'} group cleanup PASS", flush=True)
        out = terminal(app, env, ["new"], [(b"Project name", b"my-app\n"),
            (b"Choose a preset", b"vue\n"), (b"Create project", b"yes\n")], term="dumb")
        require(b"SELECTED my-app vue" in out and b"PROBE_OK" in out, "Dumb fallback choice failed")
        print("TERM=dumb fallback PASS", flush=True)
        env.pop("COMPOSER_DISABLE_NETWORK", None)
        audit = execute(["composer", "audit", "--locked", "--format=json", "--no-interaction"], app, env, timeout=45)
        data = json.loads(audit)
        require(not data.get("advisories") and not data.get("abandoned"), "CLI advisories/abandoned dependencies")
        print("Fresh CLI Composer audit PASS", flush=True)


if __name__ == "__main__":
    main()
