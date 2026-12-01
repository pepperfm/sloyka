#!/usr/bin/env python3
"""Verify the split and eager aggregate hypotheses in disposable dist consumers."""
import io
import json
from pathlib import Path
import runpy
import shutil
import subprocess
import tarfile
import tempfile
import time

DIST = runpy.run_path(str(Path(__file__).with_name("build-sloyka-dist.py")))
ROOT = DIST["ROOT"]
M1 = runpy.run_path(str(ROOT / "tooling/verify-m1.py"))
VERSION = "0.2.0"
GRAPH = "tests/Fixtures/Distribution/sloyka-0.2-graphs.json"
PROFILES = {
    "core": "tests/Fixtures/Distribution/core-only",
    "http": "examples/minimal-http",
    "frontend": "tests/Fixtures/Distribution/frontend-only",
    "database": "tests/Fixtures/Distribution/database-only",
    "tasks": "examples/tasks-current",
}


def run(args, cwd, env, timeout=90):
    with tempfile.TemporaryFile() as output:
        with M1["owned_group"](args, cwd=cwd, env=env, stdout=output,
                               stderr=subprocess.STDOUT) as process:
            process.wait(timeout=timeout)
        output.seek(0)
        text = output.read().decode(errors="replace")
    if process.returncode:
        # Only known executable and return status; do not dump credential-bearing output.
        raise RuntimeError(f"{args[0]} {args[1]} failed: {process.returncode}")
    return text


def graph(lock, key):
    return {p["name"]: p["version"] for p in lock[key]}


def app_manifest(path, registry):
    data = json.loads(path.read_text())
    for key in ("require", "require-dev"):
        if key in data:
            data[key] = {DIST["branded"](name): version for name, version in data[key].items()}
    data["repositories"] = [{"type": "composer", "url": registry.as_uri()}, {"packagist.org": False}]
    data["config"]["cache-read-only"] = True
    return data


def extract_fixtures(root, commit, target, paths):
    """Materialize verification inputs from the same immutable commit as the ZIPs."""
    archive = DIST["git"](root, "archive", "--format=tar", commit, "--", *paths)
    target.mkdir()
    with tarfile.open(fileobj=io.BytesIO(archive)) as tar:
        members = tar.getmembers()
        if any(not (member.isfile() or member.isdir()) for member in members):
            raise ValueError("Non-regular verification fixture")
        tar.extractall(target, members=members, filter="data")


def prepare_registry(work, commit, fixtures):
    index = DIST["build"](ROOT, work / "registry", VERSION, commit)
    hashes = json.loads((work / "registry/sha256.json").read_text())
    second = work / "repeat"
    DIST["build"](ROOT, second, VERSION, commit)
    if json.loads((second / "sha256.json").read_text()) != hashes:
        raise RuntimeError("Distribution archives are nondeterministic")
    # Freeze external package metadata to the verified M4 locks. This is a local
    # fixture, not a simulation of a live Packagist resolution.
    for path in (fixtures / "composer.lock", fixtures / "examples/tasks-current/composer.lock"):
        data = json.loads(path.read_text())
        for package in data["packages"] + data["packages-dev"]:
            if package["name"].startswith(DIST["OLD"]):
                continue
            index.setdefault(package["name"], {})[package["version"]] = package
    # Hypothesis B: single root library with every module's mandatory external
    # requirements and autoload namespaces. All modules then ship in all consumers.
    aggregate = {"name": "pepperfm/sloyka", "version": VERSION, "type": "library",
                 "description": "Eager aggregate distribution hypothesis",
                 "license": "proprietary", "require": {}, "autoload": {"psr-4": {}}}
    files = {}
    for module in DIST["MODULES"]:
        module_data = DIST["module_files"](ROOT, commit, module)
        manifest = json.loads(module_data.pop("composer.json"))
        for dep, requirement in manifest["require"].items():
            if not dep.startswith(DIST["NEW"]):
                old = aggregate["require"].setdefault(dep, requirement)
                if old != requirement:
                    raise RuntimeError(f"Aggregate constraint mismatch: {dep}")
        for ns, path in manifest["autoload"]["psr-4"].items():
            aggregate["autoload"]["psr-4"][ns] = module + "/" + path
        files.update({module + "/" + name: value for name, value in module_data.items()})
    files["composer.json"] = json.dumps(aggregate).encode()
    archive = work / "registry/aggregate.zip"
    DIST["write_zip"](archive, files)
    aggregate["dist"] = {"type": "zip", "url": archive.as_uri()}
    index[aggregate["name"]] = {VERSION: aggregate}
    (work / "registry/packages.json").write_text(json.dumps({"packages": index}, indent=2))
    print("Deterministic split archive digests PASS (7 modules)", flush=True)
    return work / "registry"


def consumer(work, registry, name, source, env, fixtures):
    app = work / name
    app.mkdir()
    data = app_manifest(fixtures / source / "composer.json", registry)
    if name == "aggregate":
        data["require"] = {"php": "^8.5", "pepperfm/sloyka": VERSION}
        data.pop("require-dev", None)
    (app / "composer.json").write_text(json.dumps(data, indent=2))
    start = time.monotonic()
    run(["composer", "update", "--no-install", "--no-scripts", "--no-plugins", "--no-interaction",
         "--no-progress", "--no-audit"], app, env)
    run(["composer", "validate", "--strict", "--no-interaction"], app, env)
    run(["composer", "install", "--no-dev", "--no-scripts", "--no-plugins", "--no-interaction",
         "--no-progress", "--prefer-dist"], app, env)
    elapsed = time.monotonic() - start
    lock = json.loads((app / "composer.lock").read_text())
    runtime, dev = graph(lock, "packages"), graph(lock, "packages-dev")
    installed = json.loads((app / "vendor/composer/installed.json").read_text())["packages"]
    if {p["name"]: p["version"] for p in installed} != runtime:
        raise RuntimeError(f"{name}: no-dev installed graph mismatch")
    for package in installed:
        if package["name"].startswith(DIST["NEW"]) or package["name"] == "pepperfm/sloyka":
            if package.get("dist", {}).get("type") != "zip":
                raise RuntimeError(f"{name}: package not installed from dist")
    if name != "aggregate":
        expected = json.loads((fixtures / GRAPH).read_text())["locks"][source + "/composer.lock"]
        for actual, key in ((runtime, "runtime"), (dev, "dev")):
            desired = {DIST["branded"](n): v for n, v in expected[key].items()}
            if actual != desired:
                raise RuntimeError(f"{name} {key} graph differs: {sorted(set(actual) ^ set(desired))}")
        if (app / "vendor/pepperfm/sloyka-types").exists():
            raise RuntimeError("Dev-only types installed in no-dev consumer")
        if name == "tasks":
            run(["composer", "install", "--no-scripts", "--no-plugins", "--no-interaction",
                 "--no-progress", "--prefer-dist"], app, env)
            if not (app / "vendor/pepperfm/sloyka-types/src/ContractGenerator.php").is_file():
                raise RuntimeError("Missing types in development install")
            # Use frozen application sources, not root vendor or a source symlink.
            for path in ("src", "bin"):
                shutil.copytree(fixtures / source / path, app / path)
            for path in ("routes.php", "pages.php", "type-exports.php"):
                shutil.copyfile(fixtures / source / path, app / path)
            out = run(["php", "bin/types-generate", "--check"], app, env)
            if "Generated contracts are current." not in out:
                raise RuntimeError("Standalone generated types not verified")

    else:
        if not {"doctrine/dbal", "spatie/typescript-transformer", "symfony/security-csrf"} <= set(runtime):
            raise RuntimeError("Aggregate did not exercise eager graph")
    print(f"{name}: runtime={len(runtime)} dev={len(dev)} no-dev dist install PASS ({elapsed:.3f}s)", flush=True)
    return {"runtime": runtime, "dev": dev, "elapsed": round(elapsed, 3)}


def main():
    with tempfile.TemporaryDirectory(prefix="sloyka-dist-") as directory:
        work = Path(directory).resolve()
        commit = DIST["snapshot"](ROOT)
        fixtures = work / "fixtures"
        extract_fixtures(ROOT, commit, fixtures, ["composer.lock", GRAPH, *PROFILES.values()])
        print(f"Verification snapshot: {commit}", flush=True)
        registry = prepare_registry(work, commit, fixtures)
        # Reuse pre-existing Composer download cache read-only, with an isolated home.
        env = runpy.run_path(str(ROOT / "tooling/sloyka-composer-env.py"))["isolated_composer"](ROOT, work / "home")
        for name, source in PROFILES.items():
            consumer(work, registry, name, source, env, fixtures)
        consumer(work, registry, "aggregate", PROFILES["core"], env, fixtures)
        print("Split graph preserves M4 module boundaries; eager aggregate violates them.", flush=True)


if __name__ == "__main__":
    M1["run_cli"](main)
