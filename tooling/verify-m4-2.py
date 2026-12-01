"""M4.2 mandatory orchestration. Run on a committed, clean source snapshot.

Two independent release runs; current M1/M2 (including frozen Tasks), M3
types, M4 database, distribution and installer contracts. No audit bypass.
Historical M4 replay is a separately labelled supplementary gate.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import runpy
import subprocess
import sys
import time

ROOT = Path(__file__).resolve().parents[1]
M1 = runpy.run_path(str(ROOT / "tooling/verify-m1.py"))
check = M1["check"]
run = M1["run"]
HERE = ROOT / "tooling"


def source_fingerprint():
    entries = subprocess.check_output(["git", "ls-files", "-z"], cwd=ROOT).split(b"\0")
    result = {}
    for entry in entries:
        if not entry:
            continue
        name = os.fsdecode(entry)
        path = ROOT / name
        check(path.is_file() and not path.is_symlink(), "Invalid tracked source: " + name)
        result[name] = hashlib.sha256(path.read_bytes()).hexdigest()
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--historical-m4", action="store_true",
                        help="Also replay immutable M4 commit using a disposable local clone")
    args = parser.parse_args()
    check(not subprocess.check_output(["git", "status", "--porcelain"], cwd=ROOT).strip(),
          "Use a clean committed source snapshot")
    commit = subprocess.check_output(["git", "rev-parse", "HEAD"], cwd=ROOT, text=True).strip()
    before = source_fingerprint()
    # Restrict inherited application configuration; preserve necessary platform tools.
    env = {k:v for k,v in os.environ.items()
           if not k.startswith(("SLOYKA_", "TASKS_", "M4_DB_", "M4_OTHER_", "COMPOSER"))}
    style = Path(env.get("PHP_CS_FIXER_PHP_DIR", "")).resolve()
    check("PHP_CS_FIXER_PHP_DIR" in env and (style/"php").is_file(), "PHP 8.5 formatter directory required")
    check(run(ROOT, ["php","-r","echo PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;"], env).strip() == "8.6",
          "PHP 8.6 required for new starters")
    old_env = dict(env, PATH=str(style)+os.pathsep+env["PATH"])
    check(run(ROOT, ["php","-r","echo PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;"], old_env).strip() == "8.5",
          "PHP 8.5 required for low-level verification")
    print("M4.2 source", commit, flush=True)
    for command, use_env in ((["php","-v"],env),(["php","-v"],old_env),
                             (["composer","--version"],env),(["bun","--version"],env),
                             (["pg_config","--version"],env)):
        run(ROOT,command,use_env,verbose=True)
    results = {}
    def stage(name, command, use_env=env, timeout=600):
        print("START",name,flush=True)
        started = time.monotonic()
        try:
            run(ROOT,command,use_env,timeout=timeout,verbose=True,cleanup_grace=60)
        except subprocess.CalledProcessError as e:
            results[name] = {"status":"FAIL","exit":e.returncode}
        except subprocess.TimeoutExpired:
            results[name] = {"status":"TIMEOUT","exit":None}
        else:
            results[name] = {"status":"PASS","exit":0}
        results[name]["seconds"] = round(time.monotonic()-started,2)
        print(name,json.dumps(results[name]),flush=True)
    def script(name, filename, use_env=env, timeout=600):
        stage(name,[sys.executable,"-B",str(HERE/filename)],use_env,timeout)
    try:
        # Real immutable source verification is not interchangeable with unit tests.
        script("frozen-source-integrity","profile-a-integrity.py",env,60)
        check(results["frozen-source-integrity"]["status"] == "PASS",
              "M4.2 BLOCKED: frozen source integrity failed")
        script("verification-negative-controls","test-verify-m4-2.py",env,90)
        check(results["verification-negative-controls"]["status"] == "PASS",
              "M4.2 BLOCKED: verification negative controls failed")
        # M2 invokes strict M1, including fresh root composer test/analyse/style.
        # The installed release gates run on 8.6; M2/M1 also prove low-level 8.5.
        script("current-m1-m2-php85","verify-m2.py",old_env,800)
        script("current-m3-types","verify-types.py",env,500)
        script("current-m4-graphs","verify-m4-graphs.py",env,60)
        script("current-m4-database","verify-database.py",env,500)
        script("installer-allowlist-tests","test-sloyka-installer-dist.py",env,60)
        script("distribution-tests","test-sloyka-dist.py",env,60)
        script("distribution","verify-sloyka-dist.py",env,300)
        script("installer","verify-sloyka-installer.py",env,400)
        for iteration in (1,2):
            script(f"release-{iteration}","verify-sloyka-release.py",env,600)
        # M1 above runs on PHP 8.5; also verify an independent PHP 8.6 harness.
        script("root-php86-and-lint","verify-m4-2-root.py",env,400)
        script("frozen-integrity-tests","test-profile-a-integrity.py",env,60)
    finally:
        check(source_fingerprint() == before, "Tracked source drift")
        check(not subprocess.check_output(["git","status","--porcelain"],cwd=ROOT).strip(),
              "Verification left untracked source files")
        print("MANDATORY RESULTS",json.dumps(results,sort_keys=True),flush=True)
    if args.historical_m4:
        import tempfile
        with tempfile.TemporaryDirectory(prefix="sloyka-historical-m4-") as directory:
            archive = Path(directory)/"repo"
            try:
                run(ROOT,["git","clone","--quiet","--no-hardlinks","--local",str(ROOT),str(archive)],env,timeout=60)
                run(archive,["git","checkout","--quiet","--detach","53efe09"],env)
                run(archive,[sys.executable,"-B","tooling/verify-m4.py"],env,timeout=900,verbose=True,cleanup_grace=120)
            except (subprocess.CalledProcessError,subprocess.TimeoutExpired):
                print("SUPPLEMENTARY historical M4: NOT PASS",flush=True)
            else:
                print("SUPPLEMENTARY historical M4: PASS",flush=True)
    else:
        print("SUPPLEMENTARY historical M4: SKIP (not requested; frozen evidence retained)",flush=True)
    check(results and all(v["status"]=="PASS" for v in results.values()),
          "M4.2 BLOCKED: mandatory gate not passed")
    print("PASS strict M4.2: all mandatory stages",flush=True)


if __name__ == "__main__":
    M1["run_cli"](main)
