"""Restore frozen text/binary source snapshot to a new directory, without installs."""
from pathlib import Path, PurePosixPath
import argparse
import base64
import hashlib
import json

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("snapshot",type=Path)
    parser.add_argument("destination",type=Path)
    args=parser.parse_args()
    files=json.loads(args.snapshot.read_text())
    if not isinstance(files,dict) or not files:raise ValueError("Invalid snapshot")
    entries=[]
    for name,value in files.items():
        relative=PurePosixPath(name)
        if relative.is_absolute() or any(part in ("..",".git","vendor","node_modules",".env","auth.json") for part in relative.parts) or name in ("","."):
            raise ValueError("Unsafe snapshot entry")
        raw=value["text"].encode("utf-8") if "text" in value else base64.b64decode(value["base64"],validate=True)
        if hashlib.sha256(raw).hexdigest()!=value["sha256"]:raise ValueError("Snapshot digest mismatch")
        if value["mode"] not in (0o644,0o755,0o600):raise ValueError("Unsafe snapshot mode")
        entries.append((relative,raw,value["mode"]))
    args.destination.mkdir(parents=False,exist_ok=False)
    for relative,raw,mode in entries:
        path=args.destination/relative
        path.parent.mkdir(parents=True,exist_ok=True)
        path.write_bytes(raw)
        path.chmod(mode)
    print("Restored",len(entries),"files")

if __name__=="__main__":main()
