"""Replay profile A experiments on disposable A2 copies."""
from pathlib import Path
import argparse
import errno
import hashlib
import os
import re
import socket
import json
import runpy
import shutil
import subprocess
import sys
import tempfile
import time

V = runpy.run_path(str(Path(__file__).with_name("verify-profile-a.py")))
S, ROOT, PROFILE = V["S"], V["ROOT"], V["PROFILE"]
check, run = V["check"], V["run"]
X = runpy.run_path(str(PROFILE / "experiments/changes.py"))
C = V["C"]
Client = C["Client"]
E = runpy.run_path(str(Path(__file__).with_name("profile-experiment-evidence.py")))

def copied_app(work, variant):
    source = ROOT / ("examples/tasks" if variant == "framework" else "research/controls/" + variant)
    if variant == "framework":
        copied = work / "project"
        copied.mkdir()
        V["M1"]["copy_source"](copied)
        return copied / "examples/tasks"
    app = work / variant
    entry = json.loads((PROFILE / "baselines/a2-manifest.json").read_text())[variant]
    for name in entry["files"]:
        path = source / name
        check(not path.is_symlink(), "Unexpected source symlink")
        target = app / name
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(path, target)
    return app

def source_state(variant, app):
    entry = json.loads((PROFILE / "baselines/a2-manifest.json").read_text())[variant]
    paths = set(entry["files"])
    # Discover new source paths, not just the previously known changed files.
    for directory, dirs, files in os.walk(app):
        relative = Path(directory).relative_to(app)
        dirs[:] = [d for d in dirs if d not in S["EXCLUDE"] and d not in {"storage", ".git"}]
        for file in files:
            path = relative / file
            name = path.as_posix()
            if file in {".env", "auth.json", ".DS_Store", "hot", ".phpunit.result.cache"} or (relative.parts[:2] == ("bootstrap", "cache") and file.endswith(".php")):
                continue
            if variant == "framework" and name in {"auto-imports.d.ts", "components.d.ts"}:
                continue
            check(not (app / path).is_symlink(), "Unexpected source symlink")
            paths.add(name)
    return {name: hashlib.sha256((app / name).read_bytes()).hexdigest() for name in sorted(paths) if (app / name).is_file()}


def evidence(variant, app, stage, before, start):
    after = source_state(variant, app)
    changed = sorted(name for name in set(before) | set(after) if before.get(name) != after.get(name))
    check(not any(name in ("composer.lock", "bun.lock") for name in changed), "Experiment lock changed")
    def generated(name):
        return name in ("auto-imports.d.ts", "components.d.ts") or name.startswith(("src/generated/", "resources/js/routes/", "resources/js/actions/", "resources/js/wayfinder/"))
    # Native Nuxt generated .nuxt types are transient and not counted as tracked source files.
    digest = lambda hashes: hashlib.sha256(json.dumps(hashes, sort_keys=True).encode()).hexdigest()
    print("EVIDENCE", json.dumps({"variant":variant,"stage":stage,"startDigest":digest(before),"finishDigest":digest(after),
        "manualFiles":[name for name in changed if not generated(name)],"generatedFiles":[name for name in changed if generated(name)],
        "replaySeconds":round(time.monotonic()-start,3)}, sort_keys=True), flush=True)
    return after

def generate(variant, app, env):
    if variant == "framework":
        run(app, ["php", "bin/types-generate"], env)
        run(app, ["php", "bin/types-generate", "--check"], env)
    elif variant == "laravel":
        run(app, ["php", "artisan", "wayfinder:generate", "--skip-database"], env)

def capture(app, command, env, timeout):
    with tempfile.TemporaryFile() as output:
        with V["M1"]["owned_group"](command, cwd=app, env=env, stdout=output, stderr=subprocess.STDOUT) as process:
            process.wait(timeout=timeout)
        output.seek(0)
        return process.returncode, output.read().decode(errors="replace")


def typecheck(app, env):
    return capture(app, ["bun", "run", "typecheck"], env, 120)


def positive(variant, app, env):
    generate(variant, app, env)
    code, output = typecheck(app, env)
    check(code == 0, "Positive typecheck failed: " + output[-5000:])
    run(app, ["bun", "run", "build"], env, timeout=180)

def migration(variant, app, owner, down=False):
    if variant == "framework":
        target = "prev" if down else "latest"
        command = ["php", "bin/migrate", "migrations:migrate", target, "--no-interaction"]
    elif variant == "laravel":
        command = ["php", "artisan", "migrate:rollback", "--step=1", "--force", "--no-interaction"] if down else ["php", "artisan", "migrate", "--force", "--no-interaction"]
    else:
        command = ["node", "bin/migrate.mjs", "down" if down else "up"]
    run(app, command, owner)

def priority_snapshot(cluster, variant):
    return json.loads(cluster.sql("SELECT json_agg(to_jsonb(tasks) ORDER BY id) FROM tasks", variant, variant+"_runtime").stdout)

def negative_priority(client, result):
    status, _, body = result
    if status == 422:
        value = json.loads(body)
        return bool(value.get("data", value).get("errors", {}).get("priority"))
    if status == 303 and client.variant == "framework":
        client.get()
        return bool(json.loads(client.last[2])["props"]["errors"].get("priority"))
    return False

def verify_a3_http(variant, app, env, cluster):
    with S["serve"](variant, app, env):
        a = Client(S["BASE"], variant)
        a.initialize()
        status, rows = a.get()
        check(status == 200 and rows == [dict(row, priority="normal") for row in C["expected_rows"]()], "A3 legacy wire drift")
        initial = priority_snapshot(cluster, variant)
        for value in ({}, {"priority": None}, {"priority": ""}, {"priority": "urgent"}, {"priority": ["low"]}, {"priority": 1}):
            check(negative_priority(a, a.mutation(data={"title": "Rejected", **value})), "A3 invalid priority accepted: " + repr(value))
            check(priority_snapshot(cluster, variant) == initial, "A3 invalid write changed DB")
        for index, value in enumerate(("low", "normal", "high"), 21):
            before = priority_snapshot(cluster, variant)
            check(a.success_id(a.mutation(data={"title": "Priority " + value, "priority": value}), index, creating=True), "A3 create response")
            status, row = a.get(index)
            check(status == 200 and row["priority"] == value and row["title"] == "Priority " + value, "A3 detail drift")
            after = priority_snapshot(cluster, variant)
            check(after[:-1] == before and after[-1]["priority"] == value, "A3 persisted data drift")
        before = priority_snapshot(cluster, variant)
        check(a.success_id(a.mutation(id=23), 23), "A3 completion failed")
        check(priority_snapshot(cluster, variant) == [dict(r, completed=True) if r["id"] == 23 else r for r in before], "A3 completion changed priority")
    with S["serve"](variant, app, env):
        a = Client(S["BASE"], variant)
        a.initialize()
        check(a.get(23)[1]["priority"] == "high" and a.get(23)[1]["completed"] is True, "A3 restart drift")
    with S["serve"](variant, app, env):
        run(app, ["node", str(PROFILE / "experiments/browser.mjs"), str(app), S["BASE"], "a3"], env, timeout=90, verbose=True)
    after = priority_snapshot(cluster, variant)
    check(after[-1]["priority"] == "high" and after[-1]["title"] == "Browser priority", "A3 browser DB drift")
    print("PASS A3 HTTP legacy/required/invalid/create/complete/restart", flush=True)

def a3_negatives(variant, app, env, cluster):
    spec = {
        "framework": ("src/TaskData.php", "public string $priority", "public int $priority", "src/Pages/Tasks/Index.vue"),
        "laravel": ("app/Http/Controllers/TaskController.php", "'priority' => $row->priority", "'priority' => 42", "resources/js/Pages/Tasks/Index.vue"),
        "nuxt": ("server/utils/database.ts", "priority: row.priority", "priority: 42", "app/pages/tasks/index.vue"),
    }[variant]
    filename, old, new, formfile = spec
    path = app / filename
    original = path.read_text()
    try:
        X["replace"](app, filename, old, new)
        generate(variant, app, env)
        code, output = typecheck(app, env)
        if variant == "laravel":
            check(code == 0, "Laravel page negative unexpected diagnostic: " + output[-3000:])
            with S["serve"](variant, app, env):
                a = Client(S["BASE"], variant)
                a.initialize()
                status, row = a.get(1)
                check(status == 200 and row["priority"] == 42, "Laravel page mutation did not reach actual wire")
            print("A3 page static FAIL (exit 0); runtime mismatch detected: priority=42", flush=True)
        else:
            filename = E["STATIC"][variant][0][1]
            E["require_diag"](code, output, filename, {"2339"}, "trim")
            print("A3 page static PASS", code, output.strip()[-1800:], flush=True)
    finally:
        path.write_text(original)
        generate(variant, app, env)
    path = app / formfile
    original = path.read_text()
    try:
        X["replace"](app, formfile, "{ title: '', priority: '' }", "{ title: '' }")
        code, output = typecheck(app, env)
        E["require_diag"](code, output, formfile, {"2345", "2741"}, "priority")
        check("missing" in output or "required" in output, "Wrong form diagnostic")
        print("A3 form static PASS", code, output.strip()[-1800:], flush=True)
    finally:
        path.write_text(original)
    positive(variant, app, env)

def a3(variant, app, env, through):
    with V["disposable"]() as cluster:
        V["migrate"](variant, app, cluster, env)
        V["seed"](cluster, variant)
        owner = V["endpoint"](cluster, variant, "owner", env)
        runtime = V["endpoint"](cluster, variant, "runtime", env)
        cluster.verify(variant, variant+"_owner")
        cluster.verify(variant, variant+"_runtime")
        stage_start = time.monotonic()
        before = source_state(variant, app)
        X["A3"][variant](app)
        migration(variant, app, owner)
        rows = priority_snapshot(cluster, variant)
        check(len(rows) == 20 and all(row["priority"] == "normal" for row in rows), "A3 migration backfill")
        migration(variant, app, owner, down=True)
        check("priority" not in priority_snapshot(cluster, variant)[0], "A3 migration down")
        migration(variant, app, owner)
        check(priority_snapshot(cluster, variant) == rows, "A3 migration up/down drift")
        for sql, state in (
            ("INSERT INTO tasks(title) VALUES ('missing')", "23502"),
            ("INSERT INTO tasks(title,priority) VALUES ('invalid','urgent')", "23514"),
            ("BEGIN; INSERT INTO tasks(title,priority) VALUES ('rolled back','low'); INSERT INTO tasks(title,priority) VALUES ('failure','urgent'); COMMIT;", "23514"),
        ):
            result = cluster.sql(sql, variant, variant+"_runtime", check=False)
            check(result.returncode != 0 and state in result.stderr, "A3 SQL constraint expected " + state)
            check(priority_snapshot(cluster, variant) == rows, "A3 failed transaction changed rows")
        # PostgreSQL sequences are not transactional; reset only the owned disposable fixture sequence.
        cluster.sql("SELECT setval(pg_get_serial_sequence('tasks','id'),20,true)", variant, variant+"_owner")
        positive(variant, app, env)
        a3_negatives(variant, app, runtime, cluster)
        verify_a3_http(variant, app, runtime, cluster)
        print("PASS A3 schema/migration/rollback", flush=True)
        after = evidence(variant, app, "a3", before, stage_start)
        if through == "a5":
            stage_start = time.monotonic()
            a4(variant, app, env, cluster, runtime)
            after = evidence(variant, app, "a4", after, stage_start)
            stage_start = time.monotonic()
            a5(variant, app, env, cluster, runtime, owner)
            evidence(variant, app, "a5", after, stage_start)


def a4(variant, app, env, cluster, runtime):
    X["a4_server"](variant, app)
    generate(variant, app, env)
    code, output = typecheck(app, env)
    expected = {"framework": "tasks.show", "laravel": "show", "nuxt": "tasks-id"}[variant]
    E["require_diag"](code, output, E["STATIC"][variant][2][1], E["STATIC"][variant][2][2], expected)
    print("A4 stale route static PASS", code, output.strip()[-1800:], flush=True)
    X["a4_repair"](variant, app)
    positive(variant, app, env)
    filename, old, new = X["A4_MISSING"][variant]
    path = app / filename
    original = path.read_text()
    try:
        X["replace"](app, filename, old, new)
        code, output = typecheck(app, env)
        if code == 0:
            check(variant != "framework", "Framework missing route parameter was accepted")
            run(app, ["bun", "run", "build"], env, timeout=180)
            with S["serve"](variant, app, runtime):
                run(app, ["node", str(PROFILE / "experiments/browser.mjs"), str(app), S["BASE"], "a4-missing", variant], runtime, timeout=90, verbose=True)
            print("A4 missing parameter static FAIL (exit 0); runtime diagnostic PASS", flush=True)
        else:
            E["require_diag"](code, output, filename, {"2345", "2554", "2322", "2741", "2769"}, {"framework":"work.show", "laravel":"argument", "nuxt":"id"}[variant])
            print("A4 missing parameter static PASS", code, output.strip()[-1800:], flush=True)
    finally:
        path.write_text(original)
    positive(variant, app, env)
    before = priority_snapshot(cluster, variant)
    with S["serve"](variant, app, runtime):
        run(app, ["node", str(PROFILE / "experiments/browser.mjs"), str(app), S["BASE"], "a4"], runtime, timeout=90, verbose=True)
    after = priority_snapshot(cluster, variant)
    check(after[:-1] == [dict(row, completed=True) if row["id"] == 1 else row for row in before], "A4 completion changed unrelated rows")
    check(len(after) == len(before)+1 and after[-1]["id"] == 25 and after[-1]["title"] == "Route rename create" and after[-1]["priority"] == "low" and after[-1]["completed"] is False, "A4 create redirect/persistence drift")
    with S["serve"](variant, app, runtime):
        run(app, ["node", str(PROFILE / "experiments/browser.mjs"), str(app), S["BASE"], "a4-restart"], runtime, timeout=90, verbose=True)
    check(priority_snapshot(cluster, variant) == after, "A4 restart changed rows")
    print("PASS A4 rename/redirect/old 404/restart", flush=True)

def a5(variant, app, env, cluster, runtime, owner):
    before = priority_snapshot(cluster, variant)
    with S["serve"](variant, app, runtime):
        client = Client(S["BASE"], variant)
        client.initialize()
        check(client.error_title(client.mutation(data={"title": "", "priority": "low"})), "A5 invalid title")
        path = "/api/tasks/999" if variant == "nuxt" else "/work/999"
        check(client.request("GET", path, headers={"Accept": "application/json"})[0] == 404, "A5 missing resource")
    check(priority_snapshot(cluster, variant) == before, "A5 invalid request changed DB")
    # Use an unreachable endpoint inside this cluster's owned temporary directory.
    host_key = {"framework":"TASKS_DB_SOCKET","laravel":"DB_HOST","nuxt":"PROFILE_DB_HOST"}[variant]
    missing = str(cluster.sock.parent / "absent-socket")
    check(not Path(missing).exists(), "A5 failure socket unexpectedly exists")
    bad = dict(runtime, **{host_key:missing})
    with S["serve"](variant, app, bad, unavailable=True):
        client = Client(S["BASE"], variant)
        status, _, body = client.request("GET", "/api/tasks" if variant == "nuxt" else "/tasks", headers={"Accept":"application/json"})
        check(status == 500, "A5 configuration did not return 500")
        forbidden = [b"sqlstate", b"stack trace", b"pdoexception", missing.encode()]
        for key in ("TASKS_DB_PASSWORD","DB_PASSWORD","PROFILE_DB_PASSWORD"):
            if runtime.get(key): forbidden.append(runtime[key].encode())
        check(not any(item.lower() in body.lower() for item in forbidden), "A5 leaked private config")
    commands = {"framework":["php","bin/migrate","migrations:status","--no-interaction"],
                "laravel":["php","artisan","migrate:status","--no-interaction"],
                "nuxt":["node","bin/migrate.mjs","up"]}
    command = commands[variant]
    # The migration role must be identical before, during and after injection.
    code, _ = capture(app, command, owner, 30)
    check(code == 0, "A5 healthy CLI failed before injection")
    with socket.socket(socket.AF_UNIX) as probe:
        probe.settimeout(3)
        try:
            probe.connect(str(Path(missing) / f".s.PGSQL.{cluster.port}"))
        except OSError as error:
            check(error.errno == errno.ENOENT, "A5 wrong endpoint failure")
        else:
            raise AssertionError("A5 endpoint unexpectedly reachable")
    broken_owner = dict(owner, **{host_key: missing})
    code, output = capture(app, command, broken_owner, 30)
    check(code == 1, "A5 wrong CLI exit")
    if variant == "laravel":
        check(re.search(r"SQLSTATE\[08[0-9A-Z]{3}\]", output) and "No such file or directory" in output and missing in output, "A5 unrelated Laravel CLI failure")
    else:
        prefix = "Migration command failed" if variant == "framework" else "Migration failed"
        check(re.fullmatch(re.escape(prefix) + r"(?: \(SQLSTATE (?:08[0-9A-Z]{3}|HY000)\))?\.\s*", output), "A5 unexpected native CLI diagnostic")
        check(missing not in output, "A5 native CLI leaked endpoint")
    for key in ("TASKS_DB_PASSWORD", "DB_PASSWORD", "PROFILE_DB_PASSWORD", "TASKS_DB_MARKER", "PROFILE_DB_MARKER"):
        if owner.get(key):
            check(owner[key] not in output, "A5 CLI exposed private credentials")
    # Laravel's native error contains the socket path; never emit it.
    code, _ = capture(app, command, owner, 30)
    check(code == 0, "A5 healthy CLI failed after restore")
    print(f"A5 CLI {' '.join(command)} before=0 failed=1 after=0 endpoint=ENOENT restore={host_key}", flush=True)
    V["probe"](variant, app, runtime)
    with S["serve"](variant, app, runtime):
        client = Client(S["BASE"], variant)
        client.initialize()
        check(client.get()[0] == 200 and len(client.get()[1]) == len(before), "A5 repair failed")
    check(priority_snapshot(cluster, variant) == before, "A5 config failure changed DB")
    print("PASS A5 validation/missing/diagnosis/repair", flush=True)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--variant", choices=V["VARIANTS"])
    parser.add_argument("--through", choices=("a3","a5"), default="a5")
    args = parser.parse_args()
    V["INTEGRITY"]["verify_sources"]()
    for variant in (args.variant,) if args.variant else V["VARIANTS"]:
        start = time.monotonic()
        with tempfile.TemporaryDirectory(prefix="profile-a3-") as directory:
            work = Path(directory)
            env = S["environment"](work)
            V["INTEGRITY"]["verify_tools"](env)
            app = copied_app(work, variant)
            print("A2 digest", variant, X["verify_base"](variant, app), flush=True)
            before = source_state(variant, app)
            prepared_at = time.monotonic()
            V["prepare"](variant, app, env)
            evidence(variant, app, "prepare", before, prepared_at)
            a3(variant, app, env, args.through)
            print(args.through.upper(), variant, "PASS; replay elapsed", round(time.monotonic()-start, 3), "s (not feature development time)", flush=True)
    V["INTEGRITY"]["verify_sources"]()

if __name__ == "__main__":
    V["M1"]["run_cli"](main)
