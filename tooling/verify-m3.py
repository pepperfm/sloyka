"""Strict M3: one entrypoint, reuse the full M2 and types gates (POSIX)."""
from pathlib import Path
import json
import os
import runpy
import sys

M2 = runpy.run_path(str(Path(__file__).with_name("verify-m2.py")))
M1 = M2["M1"]
ROOT = M1["ROOT"]
check = M1["check"]
run = M1["run"]
GRAPH_FILE = Path("tests/Fixtures/Distribution/m3-graphs.json")
LOCKS = (
    Path("composer.lock"), M1["CORE"] / "composer.lock", M1["HTTP"] / "composer.lock",
    M2["FRONTEND"] / "composer.lock", M1["TASKS"] / "composer.lock",
)
GENERATED = tuple(M1["TASKS"] / "src/generated" / name for name in ("contracts.ts", "pages.ts", "routes.ts"))
ARTIFACTS = (*LOCKS, M1["TASKS"] / "bun.lock", *GENERATED, GRAPH_FILE)


def verify_frozen_graphs(root):
    baseline = json.loads((root / GRAPH_FILE).read_text())
    check(baseline["runtime_baseline"] == "afbf7a0" and baseline["dev_baseline"] == "50255ca",
          "Unexpected M3 graph provenance")
    check(set(baseline["locks"]) == {p.as_posix() for p in LOCKS}, "Incomplete frozen graph baseline")
    expected = (0, 5, 21, 22, 29)
    for lock, runtime_count in zip(LOCKS, expected):
        source = json.loads((root / lock).read_text())
        frozen = baseline["locks"][lock.as_posix()]
        for key, group in (("runtime", "packages"), ("dev", "packages-dev")):
            packages = source[group]
            graph = {p["name"]: p["version"] for p in packages}
            check(len(graph) == len(packages) and graph == frozen[key],
                  f"Frozen {key} graph drift: {lock}")
        check(len(frozen["runtime"]) == runtime_count, f"Unexpected runtime count: {lock}")
        check(not set(frozen["runtime"]) & set(frozen["dev"]), f"Duplicate runtime/dev name: {lock}")
    counts = [len(baseline["locks"][p.as_posix()]["dev"]) for p in LOCKS]
    check(counts == [97, 0, 0, 0, 18], "Unexpected dev graph count")
    print("Frozen graphs: runtime 5/21/22/29, root dev 97, Tasks dev 18 (47 total) PASS", flush=True)


def snapshot(root):
    result = {}
    for path in ARTIFACTS:
        file = root / path
        check(file.is_file() and not file.is_symlink(), f"Missing or linked source artifact: {path}")
        result[path] = M1["digest"](file)
    directory = root / M1["TASKS"] / "src/generated"
    check({p.name for p in directory.iterdir()} == {p.name for p in GENERATED}, "Unexpected generated source file")
    return result


def verify_snapshot(root, expected):
    actual = snapshot(root)
    check(actual == expected, "Source artifact drift: " + ", ".join(str(p) for p in expected if actual.get(p) != expected[p]))


def main():
    before = snapshot(ROOT)
    try:
        verify_frozen_graphs(ROOT)
        run(ROOT, [sys.executable, "-B", str(ROOT / "tooling/test-verify-m3.py")],
            os.environ.copy(), verbose=True)
        # Committed TS must pass --check and independent generation before the
        # production/browser build consumes it. No generator is needed by M2.
        run(ROOT, [sys.executable, "-B", str(ROOT / "tooling/verify-types.py")],
            os.environ.copy(), timeout=300, verbose=True, cleanup_grace=30)
        verify_snapshot(ROOT, before)
        M2["verify_m2"]()
        verify_frozen_graphs(ROOT)
    finally:
        verify_snapshot(ROOT, before)
    for path, digest in before.items():
        print(f"SHA256 {digest}  {path}", flush=True)
    print("PASS strict M3: frozen graphs, generated contracts, negative controls, strict M2, source hashes unchanged", flush=True)


if __name__ == "__main__":
    # The unchanged strict implementation runs from the verified M3 archive.
    historical = runpy.run_path(str(Path(__file__).with_name("verify-historical-m3.py")))
    M1["run_cli"](historical["main"])
