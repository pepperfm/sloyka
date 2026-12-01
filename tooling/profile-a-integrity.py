"""Fail closed on changed experimental starting points and tool versions."""
from pathlib import Path
import hashlib
import json
import re
import subprocess

ROOT=Path(__file__).resolve().parents[1]
PROFILE=ROOT/"research/profile-a"

def check(condition,message):
    if not condition:raise AssertionError(message)

def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()

def verify_snapshot(path,expected):
    check(sha(path)==expected,"Snapshot digest drift: "+path.name)

def verify_sources(root=ROOT,profile=PROFILE):
    manifest=json.loads((profile/"manifest.json").read_text())
    baseline=json.loads((profile/"baselines/a2-manifest.json").read_text())
    verify_snapshot(profile/"starter-sources.json",manifest["starterSourcesSha256"])
    check(set(baseline)=={"framework","laravel","nuxt"},"Baseline variants drift")
    def git(*args):
        return subprocess.check_output(["git",*args],cwd=root).decode().splitlines()
    paths=set(git("ls-files")) | set(git("ls-files","--others","--exclude-standard"))
    for variant,entry in baseline.items():
        prefix="examples/tasks/" if variant=="framework" else "research/controls/"+variant+"/"
        actual={x.removeprefix(prefix):sha(root/x) for x in sorted(paths) if x.startswith(prefix) and (root/x).is_file()}
        check(actual==entry["files"],"A2 source file drift: "+variant)
        digest=hashlib.sha256(json.dumps(actual,sort_keys=True).encode()).hexdigest()
        check(digest==entry["sourceDigest"],"A2 source digest drift: "+variant)
        if variant!="framework":
            verify_snapshot(profile/"baselines"/(variant+"-a1.json"),entry["a1SnapshotSha256"])
    print("Frozen starter and A1/A2 source digests PASS",flush=True)

def verify_tools(env,profile=PROFILE):
    manifest=json.loads((profile/"manifest.json").read_text())
    commands={
        "php":(["php","-r","echo PHP_VERSION;"],r"^(\d+\.\d+\.\d+)$"),
        "composer":(["composer","--version"],r"Composer version (\d+\.\d+\.\d+)"),
        "bun":(["bun","--version"],r"^(\d+\.\d+\.\d+)$"),
        "node":(["node","--version"],r"^v(\d+\.\d+\.\d+)$"),
        "postgresql":(["postgres","--version"],r"PostgreSQL\) (\d+\.\d+)(?:\s|$)"),
    }
    for key,(args,pattern) in commands.items():
        r=subprocess.run(args,env=env,capture_output=True,text=True,timeout=15,check=True)
        match=re.search(pattern,r.stdout.strip())
        check(match is not None and match[1]==manifest[key],"Tool version drift: "+key)
    for binary in ("initdb","pg_ctl","psql"):
        r=subprocess.run([binary,"--version"],env=env,capture_output=True,text=True,timeout=15,check=True)
        match=re.search(r"PostgreSQL\) (\d+\.\d+)(?:\s|$)",r.stdout.strip())
        check(match is not None and match[1]==manifest["postgresql"],"PostgreSQL tool drift: "+binary)
    print("Frozen tool versions PASS",flush=True)


if __name__ == "__main__":
    verify_sources()
