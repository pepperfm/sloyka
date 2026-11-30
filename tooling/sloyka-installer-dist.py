#!/usr/bin/env python3
"""Installer dist allowlist, shared with the PHP template copier."""
import json
import re
import stat
import zipfile


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError(f"Duplicate distribution manifest key: {key}")
        result[key] = value
    return result


def regular_file(root, relative):
    if not isinstance(relative, str) or not relative:
        raise ValueError("Invalid distribution path")
    parts = relative.split("/")
    if any(not re.fullmatch(r"[A-Za-z0-9._-]+", part) or part in (".", "..") for part in parts):
        raise ValueError("Unsafe distribution path")
    path = root
    if not stat.S_ISDIR(path.lstat().st_mode):
        raise ValueError("Invalid distribution root")
    for index, part in enumerate(parts):
        path = path / part
        mode = path.lstat().st_mode
        if not (stat.S_ISDIR(mode) if index < len(parts) - 1 else stat.S_ISREG(mode)):
            raise ValueError(f"Non-regular distribution entry: {relative}")
    return path


def entries(root):
    data = json.loads(regular_file(root, "distribution.json").read_text(),
                      object_pairs_hook=unique_object)
    if set(data) != {"package", "templates"} or set(data["templates"]) != {"http", "vue"}:
        raise ValueError("Invalid distribution manifest")
    paths = []
    sections = [("", data["package"])] + [
        (f"templates/{preset}/", data["templates"][preset]) for preset in ("http", "vue")
    ]
    for prefix, section in sections:
        if not isinstance(section, list) or not section or any(not isinstance(path, str) for path in section):
            raise ValueError("Invalid distribution entries")
        for relative in section:
            # Validate relative paths before prefixing; never permit traversal.
            if any(part in ("", ".", "..") for part in relative.split("/")):
                raise ValueError("Unsafe distribution path")
            path = prefix + relative
            if path in paths:
                raise ValueError("Duplicate distribution path")
            regular_file(root, path)
            paths.append(path)
    if not {"composer.json", "distribution.json", "bin/sloyka"} <= set(paths):
        raise ValueError("Incomplete installer package")
    return sorted(paths)


def build(root, archive):
    paths = entries(root)
    with zipfile.ZipFile(archive, "x", zipfile.ZIP_DEFLATED) as out:
        for relative in paths:
            source = regular_file(root, relative)
            info = zipfile.ZipInfo(relative, (1980, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.external_attr = (stat.S_IFREG | (0o755 if source.stat().st_mode & 0o111 else 0o644)) << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            out.writestr(info, source.read_bytes())
    return paths
