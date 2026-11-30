"""M3 generator checkpoint: independent dev consumers and no-dev runtime (POSIX)."""
from pathlib import Path
import json
import os
import runpy
import shutil
import subprocess
import tempfile

M1 = runpy.run_path(str(Path(__file__).with_name("verify-m1.py")))
ROOT = M1["ROOT"]
TASKS = M1["TASKS"]
check = M1["check"]
run = M1["run"]
OWNED = ("contracts.ts", "pages.ts", "routes.ts")


def files(app):
    directory = app / "src/generated"
    check({path.name for path in directory.iterdir()} == set(OWNED), "Unexpected owned output")
    return {name: (directory / name).read_bytes() for name in OWNED}


def failure(app, env, args, expected):
    try:
        run(app, args, env)
    except subprocess.CalledProcessError as error:
        check(error.returncode == 1 and expected in error.output, "Unexpected failure: " + error.output)
    else:
        raise AssertionError("Expected failure: " + expected)


def cli(app, env, check_only=False):
    run(app, ["php", "bin/types-generate", *(["--check"] if check_only else [])], env)


def verify_cli(app, env):
    original = files(app)
    directory = app / "src/generated"
    mtimes = {name: (directory / name).stat().st_mtime_ns for name in OWNED}
    cli(app, env, True)
    check(files(app) == original and mtimes == {name: (directory / name).stat().st_mtime_ns for name in OWNED},
          "--check mutated generated files")
    target = directory / "contracts.ts"
    target.write_bytes(original["contracts.ts"] + b"\n// stale\n")
    stale = target.read_bytes()
    failure(app, env, ["php", "bin/types-generate", "--check"], "Missing or stale generated files")
    check(target.read_bytes() == stale, "--check replaced stale file")
    cli(app, env)
    check(files(app) == original, "Regeneration differs")
    target.unlink()
    failure(app, env, ["php", "bin/types-generate", "--check"], "Missing or stale generated files")
    check(not target.exists(), "--check created missing file")
    cli(app, env)
    extra = directory / "unrelated.ts"
    extra.write_text("unowned")
    for args in (["--check"], []):
        failure(app, env, ["php", "bin/types-generate", *args], "Unexpected or unsafe generated file")
    check(extra.read_text() == "unowned", "Unowned file changed")
    extra.unlink()
    check(files(app) == original, "CLI changed unrelated owned files")
    failure(app, env, ["php", "bin/types-generate", "--unknown"], "Usage:")
    return original


def typecheck_includes(app, env, required):
    output = run(app, ["bun", "run", "typecheck", "--listFiles"], env)
    listed = set(output.splitlines())
    missing = [name for name in required if str((app / name).resolve()) not in listed]
    check(not missing, "Missing mandatory typecheck source: " + ", ".join(missing))


def negative_typecheck_inclusion(app, env, required):
    config = app / "tsconfig.json"
    original = config.read_text()
    try:
        data = json.loads(original)
        data["exclude"] = ["src/typed-fixture/verify-variants.ts"]
        config.write_text(json.dumps(data))
        try:
            typecheck_includes(app, env, required)
        except AssertionError as error:
            check(str(error) == "Missing mandatory typecheck source: src/typed-fixture/verify-variants.ts",
                  "Unrelated missing typecheck failure")
        else:
            raise AssertionError("Missing mandatory typecheck accepted")
    finally:
        config.write_text(original)


def negative_route_cli(app, env, original):
    path = app / "routes.php"
    source = path.read_text()
    check(source.count("'[1-9][0-9]*'") == 2, "Route mutation target drift")
    try:
        path.write_text(source.replace("'[1-9][0-9]*'", "'[0-9]+'", 1))
        for args in (["--check"], []):
            failure(app, env, ["php", "bin/types-generate", *args], "Unsupported constraint/type: tasks.show:id")
            check(files(app) == original, "Unsupported route wrote generated files")
    finally:
        path.write_text(source)
    cli(app, env, True)


def negative_parity(app, env):
    path = app / "src/typed-fixture/generated/routes.ts"
    original = path.read_text()
    needle = '"path": "/tasks/{id}"'
    check(original.count(needle) == 1, "Parity mutation target drift")
    try:
        path.write_text(original.replace(needle, '"path": "/wrong/{id}"'))
        # Still valid TypeScript: the native oracle must catch the semantic mismatch.
        run(app, ["bun", "run", "typecheck"], env)
        failure(app, env, ["bun", "src/typed-fixture/verify.ts"], "PHP/TS route mismatch: tasks.show")
    finally:
        path.write_text(original)
    run(app, ["bun", "src/typed-fixture/verify.ts"], env)


def main():
    before = {p: M1["digest"](ROOT / p) for p in (Path("composer.lock"), TASKS / "composer.lock", TASKS / "bun.lock",
              *(TASKS / "src/generated" / name for name in OWNED))}
    original_source = files(ROOT / TASKS)
    with tempfile.TemporaryDirectory(prefix="framework-types-") as directory:
        base = Path(directory).resolve()
        env = {key: os.environ[key] for key in ("PATH", "HOME", "SSL_CERT_FILE", "SSL_CERT_DIR") if key in os.environ}
        cache = run(ROOT, ["composer", "config", "cache-dir", "--absolute"], env).strip()
        env.update(COMPOSER_HOME=str(base / "composer-home"), COMPOSER_CACHE_DIR=cache, TMPDIR=str(base))
        roots = [base / name for name in ("dev-one", "dev-two", "runtime")]
        for root in roots:
            root.mkdir()
            M1["copy_source"](root)
        first, second, runtime = roots
        graph = M1["install"](first / TASKS, env, first)
        other = M1["install"](second / TASKS, env, second)
        check(graph == other and "pepperfm/framework-types" in graph and "spatie/typescript-transformer" in graph, "Dev graph mismatch")
        check(not (first / "vendor").exists() and not (second / "vendor").exists(), "Root vendor participated")
        # Both independent installations must accept committed output before any regeneration.
        cli(first / TASKS, env, True)
        cli(second / TASKS, env, True)
        original = verify_cli(first / TASKS, env)
        check(original == original_source, "Committed artifact drift")
        negative_route_cli(first / TASKS, env, original)
        shutil.rmtree(second / TASKS / "src/generated")
        cli(second / TASKS, env)
        check(files(second / TASKS) == original, "Independent absolute roots differ")
        try:
            M1["verify_no_dev_autoload"](first / TASKS, env)
        except subprocess.CalledProcessError as error:
            check(error.returncode == 1 and "Dev generator autoloadable: Framework" in error.output,
                  "Dev leak control failed for unrelated reason")
        else:
            raise AssertionError("Dev generator leak accepted")
        print("Independent dev consumers, stale/missing/extra checks PASS", flush=True)
        M1["install"](runtime / TASKS, env, runtime, M1["TASKS_GRAPH"])
        failure(runtime / TASKS, env, ["php", "bin/types-generate", "--check"], "dev-only framework-types package is not installed")
        check(files(runtime / TASKS) == original and not (runtime / "vendor").exists(), "No-dev consumer mutated output")
        print("No-dev consumer rejects CLI; runtime graph unchanged PASS", flush=True)

        root_graph = M1["install"](first, env, first)
        check(all(root_graph.get(k) == v for k, v in graph.items()), "Dev consumer/root version drift")
        fixture = base / "typed"
        (fixture / "src").mkdir(parents=True)
        run(first, ["php", "tests/Fixtures/Types/generate.php", str(fixture)], env)
        app = first / TASKS
        destination = app / "src/typed-fixture"
        shutil.copytree(fixture / "src", destination)
        shutil.copy2(first / "tests/Fixtures/Types/verify.ts", destination / "verify.ts")
        shutil.copy2(first / "tests/Fixtures/Types/verify-variants.ts", destination / "verify-variants.ts")
        probe = app / "src/Pages/Tasks/Probe.vue"
        shutil.copy2(first / "tests/Fixtures/Types/Probe.vue", probe)
        run(app, ["bun", "install", "--frozen-lockfile"], env, timeout=120)
        run(app, ["bun", "run", "build"], env, timeout=120)
        required = [
            "src/app.ts", "src/Pages/Tasks/Index.vue", "src/Pages/Tasks/Show.vue", "src/Pages/Tasks/Probe.vue",
            *("src/generated/" + name for name in OWNED),
            *("src/typed-fixture/" + name for name in ("oracle.ts", "verify.ts", "verify-variants.ts",
                "routes-empty.ts", "routes-static.ts", "routes-dynamic.ts", "routes-mixed.ts")),
            *("src/typed-fixture/generated/" + name for name in OWNED),
        ]
        typecheck_includes(app, env, required)
        negative_typecheck_inclusion(app, env, required)
        run(app, ["bun", "src/typed-fixture/verify.ts"], env, verbose=True)
        run(app, ["bun", "src/typed-fixture/verify-variants.ts"], env, verbose=True)
        negative_parity(app, env)
        original_probe = probe.read_text()
        probe.write_text(probe.read_text().replace("{{ task.title }}", "{{ task.nonexistent }}"))
        try:
            run(app, ["bun", "run", "typecheck"], env)
        except subprocess.CalledProcessError as error:
            check("Probe.vue" in error.output and "TS2339" in error.output and "nonexistent" in error.output,
                  "SFC diagnostic mismatch")
        else:
            raise AssertionError("Generated SFC did not reject missing field")
        print("Generated page/form/SFC and PHP/native/TS route parity PASS", flush=True)
        probe.write_text(original_probe)
        mutations = runpy.run_path(str(Path(__file__).with_name("types-mutations.py")))
        mutations["verify_changes"](first, app, env, run, check, files, failure, cli)
        typecheck_includes(app, env, required)
        for root in roots:
            for path, digest in before.items():
                check(M1["digest"](root / path) == digest and M1["digest"](ROOT / path) == digest, f"Lock drift: {path}")
    print("PASS M3 generator checkpoint", flush=True)


if __name__ == "__main__":
    M1["run_cli"](main)
