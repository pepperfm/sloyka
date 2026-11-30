"""Historical M3 gate: verify the exact immutable Git snapshot, not current locks."""
from pathlib import Path
import hashlib
import os
import runpy
import subprocess
import shutil
import shlex
import sys
import tarfile
import tempfile

M1 = runpy.run_path(str(Path(__file__).with_name("verify-m1.py")))
ROOT = M1["ROOT"]
check = M1["check"]
COMMIT = "5ae2ea43fa067db0c54055d19de2d52f7df28aed"


def tree(root):
    data = subprocess.check_output(["git", "ls-tree", "-rz", "--full-tree", COMMIT], cwd=ROOT)
    entries = {}
    for entry in data.split(b"\0"):
        if not entry:
            continue
        metadata, name = entry.split(b"\t", 1)
        mode, kind, oid = metadata.decode().split()
        check(kind == "blob" and mode in ("100644", "100755"), "Unsupported historical Git entry")
        entries[name.decode()] = (mode, oid)
    return entries


def verify_tree(root, expected):
    files = {path.relative_to(root).as_posix() for path in root.rglob("*") if path.is_file()}
    check(files == set(expected), "Historical archive path drift")
    for name, (mode, oid) in expected.items():
        path = root / name
        check(not path.is_symlink(), "Historical archive symlink")
        data = path.read_bytes()
        actual = hashlib.sha1(f"blob {len(data)}\0".encode() + data).hexdigest()
        check(actual == oid, "Historical archive blob drift: " + name)
        check(bool(path.stat().st_mode & 0o100) == (mode == "100755"), "Historical archive mode drift")
    print(f"Historical Git tree {COMMIT}: {len(files)} blobs verified", flush=True)


def extract(destination):
    expected = tree(ROOT)
    with tempfile.TemporaryDirectory(prefix="m3-git-archive-") as directory:
        archive = Path(directory) / "snapshot.tar"
        subprocess.run(["git", "archive", "--format=tar", "--output", str(archive), COMMIT], cwd=ROOT, check=True, timeout=30)
        with tarfile.open(archive, "r") as source:
            source.extractall(destination, filter="data")
    verify_tree(destination, expected)
    return expected


def main():
    with tempfile.TemporaryDirectory(prefix="framework-historical-m3-") as directory:
        root = Path(directory)
        expected = extract(root)
        if "--archive-only" in sys.argv:
            return
        env = os.environ.copy()
        env["PLAYWRIGHT_BROWSERS_PATH"] = str(Path(env.get("PLAYWRIGHT_BROWSERS_PATH", ROOT / "examples/tasks/.cache/playwright")).resolve())
        # The caller selects the compatible PHP executable, if different from PATH.
        check(Path(env["PLAYWRIGHT_BROWSERS_PATH"]).is_dir(), "Explicit historical browser cache is required")
        # The archive's runner must remain byte-identical. An external Composer
        # shim disables cache only for audit; clean installs retain download cache.
        composer = shutil.which("composer", path=env.get("PATH"))
        check(composer is not None, "Composer executable is required")
        try:
            with tempfile.TemporaryDirectory(prefix="m3-audit-shim-") as directory:
                shim = Path(directory) / "composer"
                executable = shlex.quote(composer)
                shim.write_text("#!/bin/sh\nif [ \"$1\" = audit ]; then\n    exec " + executable
                                + " --no-cache \"$@\"\nfi\nexec " + executable + " \"$@\"\n")
                shim.chmod(0o700)
                env["PATH"] = directory + os.pathsep + env["PATH"]
                output = M1["run"](root, [sys.executable, "-B", "tooling/verify-m3.py"], env, timeout=800, verbose=True, cleanup_grace=60)
                M1["verify_audit_output"](output)
        finally:
            verify_tree(root, expected)


if __name__ == "__main__":
    M1["run_cli"](main)
