#!/usr/bin/env python3
"""Build local, reproducible module distribution archives from a Git commit."""
import argparse
import hashlib
import json
from pathlib import Path, PurePosixPath
import re
import stat
import subprocess
import zipfile

ROOT = Path(__file__).resolve().parents[1]
MODULES = ("core", "http", "routing", "frontend", "session", "database", "types")
OPTIONAL_MODULES = ("console",)
ALL_MODULES = MODULES + OPTIONAL_MODULES
OLD = "pepperfm/framework-"
NEW = "pepperfm/sloyka-"


def branded(name):
    if name.startswith(OLD):
        suffix = name.removeprefix(OLD)
        if suffix not in ALL_MODULES:
            raise ValueError(f"Unknown internal dependency: {name}")
        return NEW + suffix
    return name


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError(f"Duplicate manifest key: {key}")
        result[key] = value
    return result


def manifest(content, module):
    data = json.loads(content, object_pairs_hook=unique_object)
    if data["name"] != OLD + module or module not in ALL_MODULES or "version" in data:
        raise ValueError(f"Unexpected module identity: {module}")
    data["name"] = branded(data["name"])
    for section in ("require", "require-dev", "conflict", "replace", "provide", "suggest"):
        if section not in data:
            continue
        renamed = {}
        for key, value in data[section].items():
            name = branded(key)
            if name in renamed:
                raise ValueError(f"Conflicting package names in {module}/{section}: {name}")
            renamed[name] = value
        data[section] = renamed
    if data.get("repositories") or data.get("scripts") or data.get("bin"):
        raise ValueError(f"Unexpected module manifest configuration: {module}")
    return data


def git(root, *args):
    return subprocess.check_output(["git", "-C", str(root), *args], timeout=30)


def snapshot(root, revision="HEAD"):
    commit = git(root, "rev-parse", "--verify", "--end-of-options", revision + "^{commit}").decode().strip()
    if not re.fullmatch(r"[a-f0-9]{40}|[a-f0-9]{64}", commit):
        raise ValueError("Invalid snapshot commit")
    return commit


def write_zip(path, files):
    with zipfile.ZipFile(path, "x", compression=zipfile.ZIP_DEFLATED) as archive:
        for name, content in sorted(files.items()):
            member = PurePosixPath(name)
            if member.is_absolute() or ".." in member.parts or member.as_posix() != name or "\\" in name:
                raise ValueError("Unsafe ZIP member")
            info = zipfile.ZipInfo(name, (1980, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.external_attr = (stat.S_IFREG | 0o644) << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            archive.writestr(info, content)


def module_files(root, commit, module):
    if module not in ALL_MODULES:
        raise ValueError("Unknown module")
    prefix = f"packages/{module}/"
    entries = git(root, "ls-tree", "-rz", "--full-tree", commit, "--", prefix)
    files = {}
    for item in entries.split(b"\0"):
        if not item:
            continue
        metadata, raw_path = item.split(b"\t", 1)
        mode, kind, oid = metadata.decode("ascii").split()
        path = raw_path.decode("utf-8")
        if not path.startswith(prefix):
            raise ValueError("Invalid tree member")
        relative = path.removeprefix(prefix)
        if relative != "composer.json" and not relative.startswith("src/"):
            continue
        if mode not in ("100644", "100755") or kind != "blob":
            raise ValueError(f"Non-regular snapshot member: {module}/{relative}")
        type_helper = module == "types" and relative == "src/route-helper.ts"
        if relative != "composer.json" and not (relative.endswith(".php") or type_helper):
            raise ValueError(f"Unexpected distribution file: {module}/{relative}")
        files[relative] = git(root, "cat-file", "blob", oid)
    if "composer.json" not in files or len(files) < 2:
        raise ValueError(f"Empty or incomplete module: {module}")
    files["composer.json"] = (json.dumps(manifest(files["composer.json"], module), indent=4) + "\n").encode()
    return files


def build(root, out, version, revision="HEAD", include_console=False):
    if not re.fullmatch(r"0\.\d+\.\d+", version):
        raise ValueError("Expected experimental 0.x.y version")
    commit = snapshot(root, revision)
    modules = {module: module_files(root, commit, module) for module in (ALL_MODULES if include_console else MODULES)}
    out.mkdir(parents=False, exist_ok=False)
    index = {}
    hashes = {}
    for module, files in modules.items():
        path = out / f"sloyka-{module}-{version}.zip"
        write_zip(path, files)
        data = json.loads(files["composer.json"])
        data["version"] = version
        raw = path.read_bytes()
        data["dist"] = {"type": "zip", "url": path.resolve().as_uri(),
                        "shasum": hashlib.sha1(raw).hexdigest()}
        index[data["name"]] = {version: data}
        hashes[data["name"]] = hashlib.sha256(raw).hexdigest()
    (out / "packages.json").write_text(json.dumps({"packages": index}, indent=2) + "\n")
    (out / "sha256.json").write_text(json.dumps(hashes, indent=2) + "\n")
    (out / "snapshot.json").write_text(json.dumps({"commit": commit, "version": version}, indent=2) + "\n")
    return index


if __name__ == "__main__":
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("output", type=Path, help="New directory for local archives and Composer repository index")
    cli.add_argument("--version", default="0.1.0")
    cli.add_argument("--revision", default="HEAD")
    cli.add_argument("--include-console", action="store_true", help="Include the application console module")
    args = cli.parse_args()
    build(ROOT, args.output, args.version, args.revision, args.include_console)
